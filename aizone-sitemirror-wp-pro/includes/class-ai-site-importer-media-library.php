<?php
/**
 * Media Library registration for imported sites.
 *
 * Every image, video and audio file that comes in with a ZIP is registered as
 * a real Media Library item, carrying the alt text and title it had in the
 * HTML.
 *
 * The files are registered *in place*: the attachment points at the file that
 * already sits inside wp-content/uploads/imported-sites, so nothing is copied,
 * no URL changes, and a page that is already rendering correctly keeps
 * rendering exactly the same.
 *
 * This deliberately avoids media_handle_sideload(), which needs a temp copy
 * and a MIME sniff of that copy, and fails silently when either step is
 * refused - which is why imported media never reached the Media Library.
 *
 * @package AI_Site_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Media_Library' ) ) {

class AI_Site_Importer_Media_Library {

    /**
     * Register every media file inside a folder.
     *
     * @param string $dir_path  Absolute path, must be inside wp-content/uploads.
     * @param array  $meta_map  lowercase filename => array( 'alt' => .., 'title' => .. )
     * @param float  $budget    Seconds to spend before stopping (0 = no limit).
     * @return array {added, skipped, remaining, failed}
     */
    public static function register_folder( $dir_path, $meta_map = array(), $budget = 30.0 ) {
        $result = array(
            'added'     => 0,
            'skipped'   => 0,
            'remaining' => 0,
            'failed'    => 0,
        );

        if ( empty( $dir_path ) || ! is_dir( $dir_path ) ) {
            return $result;
        }

        $files   = self::find_media_files( $dir_path );
        $started = microtime( true );

        foreach ( $files as $file ) {
            if ( $budget > 0 && ( microtime( true ) - $started ) > $budget ) {
                // Thumbnail generation is the slow part. Stop before the host
                // kills the request; the caller reports what is left so the
                // job can be finished with another run.
                $result['remaining']++;
                continue;
            }

            $key  = strtolower( basename( $file ) );
            $meta = isset( $meta_map[ $key ] ) ? $meta_map[ $key ] : array();

            $outcome = self::register_file(
                $file,
                isset( $meta['alt'] ) ? $meta['alt'] : '',
                isset( $meta['title'] ) ? $meta['title'] : ''
            );

            if ( 'added' === $outcome['status'] ) {
                $result['added']++;
            } elseif ( 'exists' === $outcome['status'] ) {
                $result['skipped']++;
            } else {
                $result['failed']++;
            }
        }

        return $result;
    }

    /**
     * Register one file that already lives inside wp-content/uploads.
     *
     * @return array array( 'id' => attachment id or 0, 'status' => added|exists|failed )
     */
    public static function register_file( $abs_path, $alt = '', $title = '' ) {
        if ( ! is_file( $abs_path ) || ! is_readable( $abs_path ) ) {
            return array( 'id' => 0, 'status' => 'failed' );
        }

        $upload  = wp_upload_dir();
        $basedir = trailingslashit( str_replace( '\\', '/', $upload['basedir'] ) );
        $normal  = str_replace( '\\', '/', $abs_path );

        if ( 0 !== strpos( $normal, $basedir ) ) {
            return array( 'id' => 0, 'status' => 'failed' );
        }

        $relative = ltrim( substr( $normal, strlen( $basedir ) ), '/' );

        $existing = self::find_by_relative_path( $relative );
        if ( $existing ) {
            // Already known. Fill in alt/title if they were never set, so a
            // second run improves the record instead of doing nothing.
            self::apply_meta( $existing, $alt, $title, false );
            return array( 'id' => $existing, 'status' => 'exists' );
        }

        $filetype = wp_check_filetype( $abs_path );
        if ( empty( $filetype['type'] ) ) {
            return array( 'id' => 0, 'status' => 'failed' );
        }

        if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $post_title = $title;
        if ( '' === $post_title ) {
            $post_title = $alt;
        }
        if ( '' === $post_title ) {
            $post_title = self::title_from_filename( $abs_path );
        }

        $attachment_id = wp_insert_attachment( array(
            'guid'           => trailingslashit( $upload['baseurl'] ) . $relative,
            'post_mime_type' => $filetype['type'],
            'post_title'     => $post_title,
            'post_content'   => '',
            'post_status'    => 'inherit',
        ), $abs_path );

        if ( ! $attachment_id || is_wp_error( $attachment_id ) ) {
            return array( 'id' => 0, 'status' => 'failed' );
        }

        update_post_meta( $attachment_id, '_wp_attached_file', $relative );
        update_post_meta( $attachment_id, '_ai_site_importer_media', 1 );

        $metadata = wp_generate_attachment_metadata( $attachment_id, $abs_path );
        if ( ! empty( $metadata ) ) {
            wp_update_attachment_metadata( $attachment_id, $metadata );
        }

        self::apply_meta( $attachment_id, $alt, $title, true );

        return array( 'id' => (int) $attachment_id, 'status' => 'added' );
    }

    /**
     * Store alt text and title on an attachment.
     *
     * @param bool $overwrite Replace values that are already set.
     */
    private static function apply_meta( $attachment_id, $alt, $title, $overwrite ) {
        if ( '' !== $alt ) {
            $current = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
            if ( $overwrite || '' === $current ) {
                update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
            }
        }

        if ( '' !== $title && ! $overwrite ) {
            $post = get_post( $attachment_id );
            if ( $post && ( '' === $post->post_title || self::looks_like_filename( $post->post_title ) ) ) {
                wp_update_post( array(
                    'ID'         => $attachment_id,
                    'post_title' => $title,
                ) );
            }
        }
    }

    /**
     * Collect the alt text and title each media file was given in the markup.
     *
     * Keyed by lowercase filename, because the same picture can be referenced
     * through several different paths across a site.
     *
     * @return array filename => array( 'alt' => .., 'title' => .. )
     */
    public static function harvest_media_meta( $html, $map = array() ) {
        if ( empty( $html ) ) {
            return $map;
        }

        // <img>: alt is the one that matters for accessibility and SEO.
        if ( preg_match_all( '/<img\b[^>]*>/i', $html, $tags ) ) {
            foreach ( $tags[0] as $tag ) {
                $src = self::attr( $tag, 'src' );
                if ( '' === $src ) {
                    $src = self::attr( $tag, 'data-src' );
                }
                $map = self::remember( $map, $src, self::attr( $tag, 'alt' ), self::attr( $tag, 'title' ) );
            }
        }

        // <video> / <audio> / <source>: only a title is available.
        if ( preg_match_all( '/<(?:video|audio|source)\b[^>]*>/i', $html, $tags ) ) {
            foreach ( $tags[0] as $tag ) {
                $title = self::attr( $tag, 'title' );
                $map   = self::remember( $map, self::attr( $tag, 'src' ), '', $title );
                $map   = self::remember( $map, self::attr( $tag, 'poster' ), '', $title );
            }
        }

        return $map;
    }

    private static function remember( $map, $url, $alt, $title ) {
        $url   = trim( html_entity_decode( (string) $url, ENT_QUOTES ) );
        $alt   = trim( html_entity_decode( (string) $alt, ENT_QUOTES ) );
        $title = trim( html_entity_decode( (string) $title, ENT_QUOTES ) );

        if ( '' === $url || 0 === strpos( $url, 'data:' ) ) {
            return $map;
        }
        if ( '' === $alt && '' === $title ) {
            return $map;
        }

        $path = explode( '?', $url );
        $path = explode( '#', $path[0] );
        $key  = strtolower( basename( str_replace( '\\', '/', rawurldecode( $path[0] ) ) ) );

        if ( '' === $key ) {
            return $map;
        }

        if ( ! isset( $map[ $key ] ) ) {
            $map[ $key ] = array( 'alt' => '', 'title' => '' );
        }
        // First non-empty value wins, so the same image used twice keeps the
        // description it was given the first time.
        if ( '' === $map[ $key ]['alt'] && '' !== $alt ) {
            $map[ $key ]['alt'] = sanitize_text_field( $alt );
        }
        if ( '' === $map[ $key ]['title'] && '' !== $title ) {
            $map[ $key ]['title'] = sanitize_text_field( $title );
        }

        return $map;
    }

    private static function attr( $tag, $name ) {
        // (?<![-\w]) rather than \b, so asking for "src" never matches the
        // "src" inside data-src or data-lazy-src.
        if ( preg_match( '/(?<![-\w])' . preg_quote( $name, '/' ) . '\s*=\s*(["\'])(.*?)\1/is', $tag, $m ) ) {
            return $m[2];
        }
        return '';
    }

    /**
     * Every media file under a directory.
     */
    public static function find_media_files( $dir_path ) {
        $files = array();

        if ( ! class_exists( 'AI_Site_Importer_Image_Anchor' ) ) {
            return $files;
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( ! $file->isFile() ) {
                    continue;
                }
                if ( ! AI_Site_Importer_Image_Anchor::is_media_extension( $file->getExtension() ) ) {
                    continue;
                }
                // Skip the scaled copies WordPress itself generates, so a
                // second run does not register thumbnails as new items.
                // A name like clip-1920x1080.mp4 is a perfectly ordinary
                // filename, so it only counts as a generated size when the
                // original it would have come from is sitting beside it.
                if ( preg_match( '/-\d+x\d+(\.[a-z0-9]+)$/i', $file->getFilename() ) ) {
                    $original = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $file->getPathname() );
                    if ( $original !== $file->getPathname() && is_file( $original ) ) {
                        continue;
                    }
                }
                $files[] = $file->getPathname();
            }
        } catch ( Exception $e ) {}

        sort( $files );

        return $files;
    }

    public static function find_by_relative_path( $relative ) {
        global $wpdb;
        $found = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
            $relative
        ) );
        return $found ? (int) $found : 0;
    }

    private static function title_from_filename( $abs_path ) {
        $name = pathinfo( $abs_path, PATHINFO_FILENAME );
        $name = preg_replace( '/[-_]+/', ' ', $name );
        $name = preg_replace( '/\s+/', ' ', trim( $name ) );
        return $name ? ucfirst( $name ) : basename( $abs_path );
    }

    private static function looks_like_filename( $title ) {
        return (bool) preg_match( '/^[a-z0-9]+([-_][a-z0-9]+)*$/i', $title );
    }
}

}
