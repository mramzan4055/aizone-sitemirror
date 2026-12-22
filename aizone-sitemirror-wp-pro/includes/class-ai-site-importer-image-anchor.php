<?php
/**
 * AI Site Importer Pro - Image Position Lock & Synchronizer Engine
 *
 * Scans, indexes, sideloads, and locks all AI-generated images at their exact DOM positions.
 * Ensures zero missing, broken, or misplaced images during WordPress imports.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Image_Anchor' ) ) {
class AI_Site_Importer_Image_Anchor {

    private $media_cache = array();
    private $image_count = 0;
    private $sideloaded_count = 0;
    private $image_map = array();

    public function __construct() {
        if ( ! function_exists( 'media_handle_sideload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
    }

    /**
     * Process HTML content: scan images, assign position anchors, sideload into Media Library,
     * and lock exact visual positioning.
     *
     * @param string $html
     * @param string $source_base_url
     * @param string $local_dir_path
     * @return array
     */
    public function process_html( $html, $source_base_url = '', $local_dir_path = '' ) {
        $this->image_count = 0;
        $this->sideloaded_count = 0;
        $this->image_map = array();

        if ( empty( trim( $html ) ) ) {
            return array(
                'html'             => $html,
                'image_count'      => 0,
                'sideloaded_count' => 0,
                'image_map'        => array(),
                'position_css'     => '',
            );
        }

        libxml_use_internal_errors( true );
        $doc = new DOMDocument( '1.0', 'UTF-8' );
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;

        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body>' . $html . '</body></html>';
        @$doc->loadHTML( $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR );
        libxml_clear_errors();

        $xpath = new DOMXPath( $doc );

        // 1. Process <img> elements
        $img_nodes = $xpath->query( '//img' );
        if ( $img_nodes ) {
            foreach ( $img_nodes as $img ) {
                $this->process_image_element( $img, $source_base_url, $local_dir_path );
            }
        }

        // 2. Process <picture> / <source> elements
        $source_nodes = $xpath->query( '//source' );
        if ( $source_nodes ) {
            foreach ( $source_nodes as $source ) {
                $this->process_source_element( $source, $source_base_url, $local_dir_path );
            }
        }

        // 3. Process elements with inline background-image style attributes
        $bg_nodes = $xpath->query( '//*[contains(@style, "background")]' );
        if ( $bg_nodes ) {
            foreach ( $bg_nodes as $bg_node ) {
                $this->process_background_element( $bg_node, $source_base_url, $local_dir_path );
            }
        }

        // 4. Process video posters
        $video_nodes = $xpath->query( '//video[@poster]' );
        if ( $video_nodes ) {
            foreach ( $video_nodes as $video ) {
                $this->process_video_poster( $video, $source_base_url, $local_dir_path );
            }
        }

        // 5. Process the video/audio files themselves - <video src>,
        // <audio src> and the <source src> children they use. Without this
        // the clips stay pointing at the extracted folder and never become
        // Media Library items, so they break as soon as that folder is
        // missing or renamed on the live server.
        $media_nodes = $xpath->query( '//video[@src] | //audio[@src] | //video/source[@src] | //audio/source[@src]' );
        if ( $media_nodes ) {
            foreach ( $media_nodes as $media_node ) {
                $this->process_media_source( $media_node, $source_base_url, $local_dir_path );
            }
        }

        // Extract body inner HTML
        $body = $doc->getElementsByTagName( 'body' )->item( 0 );
        $processed_html = '';
        if ( $body ) {
            foreach ( $body->childNodes as $child ) {
                $processed_html .= $doc->saveHTML( $child );
            }
        } else {
            $processed_html = $doc->saveHTML();
        }

        $position_css = $this->generate_position_lock_css();

        return array(
            'html'             => $processed_html,
            'image_count'      => $this->image_count,
            'sideloaded_count' => $this->sideloaded_count,
            'image_map'        => $this->image_map,
            'position_css'     => $position_css,
        );
    }

    /**
     * Process <img> tag: assign position anchor, resolve URL, sideload into Media Library, preserve attributes.
     */
    private function process_image_element( DOMElement $img, $source_base_url, $local_dir_path ) {
        $this->image_count++;
        $anchor_id = 'ai-img-anchor-' . $this->image_count;
        $img->setAttribute( 'data-ai-img-anchor', $anchor_id );

        // Preserve existing classes or add anchor class
        $existing_class = $img->getAttribute( 'class' );
        $img->setAttribute( 'class', trim( $existing_class . ' ai-image-locked' ) );

        // Extract primary image source (support data-src / data-lazy-src)
        $src = $img->getAttribute( 'src' );
        $lazy_src = $img->getAttribute( 'data-src' ) ? $img->getAttribute( 'data-src' ) : $img->getAttribute( 'data-lazy-src' );

        $target_url = ! empty( $src ) ? $src : $lazy_src;

        if ( empty( $target_url ) ) {
            return;
        }

        $resolved = $this->resolve_and_sideload_url( $target_url, $source_base_url, $local_dir_path );
        if ( ! empty( $resolved['new_url'] ) ) {
            $img->setAttribute( 'src', $resolved['new_url'] );
            if ( $img->hasAttribute( 'data-src' ) ) {
                $img->setAttribute( 'data-src', $resolved['new_url'] );
            }
            if ( $img->hasAttribute( 'data-lazy-src' ) ) {
                $img->setAttribute( 'data-lazy-src', $resolved['new_url'] );
            }
            if ( ! empty( $resolved['attachment_id'] ) ) {
                $img->setAttribute( 'data-attachment-id', (string) $resolved['attachment_id'] );
            }
            $this->image_map[ $target_url ] = array(
                'anchor'        => $anchor_id,
                'original_url'  => $target_url,
                'new_url'       => $resolved['new_url'],
                'attachment_id' => $resolved['attachment_id'],
            );
        }

        // Process srcset attribute if present
        if ( $img->hasAttribute( 'srcset' ) ) {
            $srcset = $img->getAttribute( 'srcset' );
            $new_srcset = $this->process_srcset( $srcset, $source_base_url, $local_dir_path );
            if ( ! empty( $new_srcset ) ) {
                $img->setAttribute( 'srcset', $new_srcset );
            }
        }
    }

    /**
     * Process <source> tag inside <picture>
     */
    private function process_source_element( DOMElement $source, $source_base_url, $local_dir_path ) {
        if ( $source->hasAttribute( 'srcset' ) ) {
            $srcset = $source->getAttribute( 'srcset' );
            $new_srcset = $this->process_srcset( $srcset, $source_base_url, $local_dir_path );
            if ( ! empty( $new_srcset ) ) {
                $source->setAttribute( 'srcset', $new_srcset );
            }
        }
    }

    /**
     * Process elements with inline style background-image
     */
    private function process_background_element( DOMElement $node, $source_base_url, $local_dir_path ) {
        $style = $node->getAttribute( 'style' );
        if ( empty( $style ) || strpos( $style, 'url(' ) === false ) {
            return;
        }

        $self = $this;
        $new_style = preg_replace_callback(
            '/url\(\s*(["\']?)(.*?)\1\s*\)/i',
            function ( $matches ) use ( $source_base_url, $local_dir_path, $self, $node ) {
                $quote = $matches[1];
                $url   = trim( $matches[2] );
                if ( empty( $url ) || strpos( $url, 'data:' ) === 0 ) {
                    return $matches[0];
                }

                $self->image_count++;
                $anchor_id = 'ai-bg-anchor-' . $self->image_count;
                $node->setAttribute( 'data-ai-bg-anchor', $anchor_id );

                $resolved = $self->resolve_and_sideload_url( $url, $source_base_url, $local_dir_path );
                if ( ! empty( $resolved['new_url'] ) ) {
                    $self->image_map[ $url ] = array(
                        'anchor'        => $anchor_id,
                        'original_url'  => $url,
                        'new_url'       => $resolved['new_url'],
                        'attachment_id' => $resolved['attachment_id'],
                    );
                    return 'url(' . $quote . $resolved['new_url'] . $quote . ')';
                }
                return $matches[0];
            },
            $style
        );

        if ( $new_style !== $style ) {
            $node->setAttribute( 'style', $new_style );
        }
    }

    /**
     * Process video poster attribute
     */
    private function process_video_poster( DOMElement $video, $source_base_url, $local_dir_path ) {
        $poster = $video->getAttribute( 'poster' );
        if ( empty( $poster ) ) {
            return;
        }

        $resolved = $this->resolve_and_sideload_url( $poster, $source_base_url, $local_dir_path );
        if ( ! empty( $resolved['new_url'] ) ) {
            $video->setAttribute( 'poster', $resolved['new_url'] );
        }
    }

    /**
     * Resolve and sideload the src of a <video>, <audio> or their <source>.
     */
    private function process_media_source( DOMElement $node, $source_base_url, $local_dir_path ) {
        $src = trim( $node->getAttribute( 'src' ) );
        if ( '' === $src ) {
            return;
        }

        $resolved = $this->resolve_and_sideload_url( $src, $source_base_url, $local_dir_path );
        if ( empty( $resolved['new_url'] ) ) {
            return;
        }

        $node->setAttribute( 'src', $resolved['new_url'] );
        if ( ! empty( $resolved['attachment_id'] ) ) {
            $node->setAttribute( 'data-attachment-id', (string) $resolved['attachment_id'] );
        }
    }

    /**
     * Parse srcset string and sideload each candidate URL.
     */
    private function process_srcset( $srcset, $source_base_url, $local_dir_path ) {
        $parts = explode( ',', $srcset );
        $new_parts = array();

        foreach ( $parts as $part ) {
            $part = trim( $part );
            if ( empty( $part ) ) {
                continue;
            }

            $sub_parts = preg_split( '/\s+/', $part );
            if ( ! empty( $sub_parts[0] ) ) {
                $resolved = $this->resolve_and_sideload_url( $sub_parts[0], $source_base_url, $local_dir_path );
                if ( ! empty( $resolved['new_url'] ) ) {
                    $sub_parts[0] = $resolved['new_url'];
                }
            }
            $new_parts[] = implode( ' ', $sub_parts );
        }

        return implode( ', ', $new_parts );
    }

    /**
     * Resolve image URL (remote or local ZIP asset) and sideload into WordPress Media Library.
     *
     * @param string $url
     * @param string $source_base_url
     * @param string $local_dir_path
     * @return array
     */
    public function resolve_and_sideload_url( $url, $source_base_url = '', $local_dir_path = '' ) {
        $url = trim( $url );
        if ( empty( $url ) || $url === '#' || strpos( $url, 'data:' ) === 0 || strpos( $url, 'blob:' ) === 0 ) {
            return array( 'new_url' => $url, 'attachment_id' => 0 );
        }

        if ( isset( $this->media_cache[ $url ] ) ) {
            return $this->media_cache[ $url ];
        }

        // Next.js Image Optimizer URLs: /_next/image?url=%2Fimages%2Fphoto.jpg&w=1200&q=75
        if ( strpos( $url, '_next/image' ) !== false ) {
            $parsed_q = wp_parse_url( $url, PHP_URL_QUERY );
            if ( ! empty( $parsed_q ) ) {
                parse_str( $parsed_q, $query_args );
                if ( ! empty( $query_args['url'] ) ) {
                    return $this->resolve_and_sideload_url( urldecode( $query_args['url'] ), $source_base_url, $local_dir_path );
                }
            }
        }

        $absolute_url = $url;
        $local_file_path = '';

        // Strip query params or hash for local file checking
        $url_path = wp_parse_url( $url, PHP_URL_PATH );
        $clean_rel_url = ltrim( str_replace( '\\', '/', $url_path ? $url_path : $url ), '/' );

        // Check if $url points to a local file inside $local_dir_path
        if ( ! empty( $local_dir_path ) && is_dir( $local_dir_path ) ) {
            $basename = basename( $clean_rel_url );
            $candidates = array(
                trailingslashit( $local_dir_path ) . $clean_rel_url,
                trailingslashit( $local_dir_path ) . 'assets/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . '_next/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . '_next/static/media/' . $basename,
                trailingslashit( $local_dir_path ) . 'static/media/' . $basename,
                trailingslashit( $local_dir_path ) . '_nuxt/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . '_astro/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . 'images/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . 'images/' . $basename,
                trailingslashit( $local_dir_path ) . 'img/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . 'static/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . 'public/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . 'public/images/' . $basename,
                trailingslashit( $local_dir_path ) . 'media/' . $clean_rel_url,
                trailingslashit( $local_dir_path ) . 'lovable-uploads/' . $clean_rel_url,
            );

            // Also check parent directory if active dir is a subfolder (e.g. dist/ or out/)
            $parent_dir = dirname( rtrim( $local_dir_path, '/\\' ) );
            if ( ! empty( $parent_dir ) && is_dir( $parent_dir ) && $parent_dir !== $local_dir_path ) {
                $candidates[] = trailingslashit( $parent_dir ) . $clean_rel_url;
                $candidates[] = trailingslashit( $parent_dir ) . 'public/' . $clean_rel_url;
                $candidates[] = trailingslashit( $parent_dir ) . 'public/images/' . $basename;
                $candidates[] = trailingslashit( $parent_dir ) . '_next/' . $clean_rel_url;
                $candidates[] = trailingslashit( $parent_dir ) . '_next/static/media/' . $basename;
                $candidates[] = trailingslashit( $parent_dir ) . 'out/' . $clean_rel_url;
                $candidates[] = trailingslashit( $parent_dir ) . 'out/_next/static/media/' . $basename;
            }

            foreach ( array_unique( $candidates ) as $cand ) {
                if ( is_file( $cand ) ) {
                    $local_file_path = $cand;
                    break;
                }
            }

            if ( empty( $local_file_path ) ) {
                // Try finding by basename recursively
                $found = $this->find_local_file_by_basename( $local_dir_path, $basename );
                if ( $found ) {
                    $local_file_path = $found;
                } elseif ( ! empty( $parent_dir ) && is_dir( $parent_dir ) && $parent_dir !== $local_dir_path ) {
                    $found_parent = $this->find_local_file_by_basename( $parent_dir, $basename );
                    if ( $found_parent ) {
                        $local_file_path = $found_parent;
                    }
                }
            }
        }

        // Build absolute remote URL if it's relative and $source_base_url is supplied
        if ( empty( $local_file_path ) && ! preg_match( '#^https?://#i', $url ) ) {
            if ( ! empty( $source_base_url ) ) {
                $base = rtrim( $source_base_url, '/' );
                if ( strpos( $url, '/' ) === 0 ) {
                    $parsed = wp_parse_url( $base );
                    if ( isset( $parsed['scheme'] ) && isset( $parsed['host'] ) ) {
                        $absolute_url = $parsed['scheme'] . '://' . $parsed['host'] . $url;
                    } else {
                        $absolute_url = $base . $url;
                    }
                } else {
                    $absolute_url = $base . '/' . ltrim( $url, './' );
                }
            } else {
                $absolute_url = site_url( '/' . ltrim( $url, '/' ) );
            }
        }

        $attachment_id = 0;

        // A file that came in with the ZIP is registered where it already
        // sits, rather than copied into a second location. Copying produced a
        // duplicate of every picture and depended on media_handle_sideload()
        // accepting a temp copy - which is what failed silently and left the
        // Media Library empty.
        if ( ! empty( $local_file_path ) && is_file( $local_file_path ) ) {
            if ( class_exists( 'AI_Site_Importer_Media_Library' ) ) {
                $outcome       = AI_Site_Importer_Media_Library::register_file( $local_file_path );
                $attachment_id = $outcome['id'];
            } else {
                $attachment_id = $this->sideload_local_file( $local_file_path );
            }
        }

        // Or sideload remote HTTP URL
        if ( ! $attachment_id && preg_match( '#^https?://#i', $absolute_url ) ) {
            // First check if already exists in WP Media Library
            $existing_id = $this->find_existing_media_by_url( $absolute_url );
            if ( $existing_id ) {
                $attachment_id = $existing_id;
            } else {
                $attachment_id = $this->sideload_remote_url( $absolute_url );
            }
        }

        $final_url = $absolute_url;
        if ( $attachment_id && ! is_wp_error( $attachment_id ) ) {
            $wp_url = wp_get_attachment_url( $attachment_id );
            if ( $wp_url ) {
                // A file registered in place already resolves to this URL, so
                // this only rewrites references that were pulled in from
                // somewhere else.
                $final_url = $wp_url;
                $this->sideloaded_count++;
            }
        }

        $result = array(
            'new_url'       => $final_url,
            'attachment_id' => (int) $attachment_id,
        );

        $this->media_cache[ $url ] = $result;
        return $result;
    }

    /**
     * Sideload a local image file into WordPress Media Library.
     */
    private function sideload_local_file( $file_path ) {
        if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
            return 0;
        }

        $filename = basename( $file_path );
        $tmp = wp_tempnam( $filename );
        if ( ! $tmp || ! copy( $file_path, $tmp ) ) {
            return 0;
        }

        $file_array = array(
            'name'     => $filename,
            'tmp_name' => $tmp,
        );

        $attachment_id = media_handle_sideload( $file_array, 0, sprintf( __( 'AI Site Importer Asset: %s', 'ai-site-importer' ), $filename ) );

        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp );
            return 0;
        }

        return $attachment_id;
    }

    /**
     * Download and sideload a remote URL into WordPress Media Library.
     */
    private function sideload_remote_url( $url ) {
        $tmp = download_url( $url, 25 );
        if ( is_wp_error( $tmp ) ) {
            return 0;
        }

        $parsed_path = wp_parse_url( $url, PHP_URL_PATH );
        $filename    = $parsed_path ? basename( $parsed_path ) : 'ai-image.jpg';
        if ( ! pathinfo( $filename, PATHINFO_EXTENSION ) ) {
            $filename .= '.jpg';
        }

        $file_array = array(
            'name'     => sanitize_file_name( $filename ),
            'tmp_name' => $tmp,
        );

        $attachment_id = media_handle_sideload( $file_array, 0, sprintf( __( 'AI Imported Remote Image: %s', 'ai-site-importer' ), $filename ) );

        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp );
            return 0;
        }

        return $attachment_id;
    }

    /**
     * Search WordPress Media Library for an existing attachment by URL.
     */
    private function find_existing_media_by_url( $url ) {
        if ( function_exists( 'attachment_url_to_postid' ) ) {
            $found = attachment_url_to_postid( $url );
            if ( $found ) {
                return (int) $found;
            }
        }

        // Fall back to matching the stored upload path, so a file that is
        // already in the Media Library is reused instead of downloaded again.
        global $wpdb;
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( empty( $path ) ) {
            return 0;
        }

        $attachment = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attached_file'
             AND meta_value = %s
             LIMIT 1",
            ltrim( $path, '/' )
        ) );
        if ( $attachment ) {
            return (int) $attachment;
        }

        $attachment = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attached_file'
             AND meta_value LIKE %s
             LIMIT 1",
            '%' . $wpdb->esc_like( '/' . basename( $path ) )
        ) );

        return $attachment ? (int) $attachment : 0;
    }

    /**
     * Every file type this engine will pull into the Media Library.
     *
     * Images were the only accepted types before, which is why videos and
     * audio never reached the Media Library and never resolved when their
     * path had to be found by filename.
     */
    public static function is_media_extension( $ext ) {
        $ext = strtolower( ltrim( (string) $ext, '.' ) );
        return in_array( $ext, array(
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'ico', 'bmp',
            'mp4', 'm4v', 'webm', 'ogv', 'mov',
            'mp3', 'm4a', 'wav', 'ogg', 'oga',
        ), true );
    }

    /**
     * Find local file by basename recursively inside directory.
     */
    private function find_local_file_by_basename( $dir_path, $basename ) {
        if ( empty( $basename ) || ! is_dir( $dir_path ) ) {
            return '';
        }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( $file->isFile() && strcasecmp( $file->getFilename(), $basename ) === 0 ) {
                    if ( self::is_media_extension( $file->getExtension() ) ) {
                        return $file->getPathname();
                    }
                }
            }
        } catch ( Exception $e ) {}
        return '';
    }

    /**
     * Generate position locking CSS styles to enforce pixel-perfect image rendering.
     */
    private function generate_position_lock_css() {
        return "/* AI Image Position Lock Engine CSS */\n"
            . ".ai-image-locked {\n"
            . "  max-width: 100% !important;\n"
            . "  height: auto;\n"
            . "  vertical-align: middle;\n"
            . "  box-sizing: border-box;\n"
            . "}\n"
            . "[data-ai-img-anchor] {\n"
            . "  display: inline-block;\n"
            . "  position: relative;\n"
            . "}\n"
            . "[data-ai-bg-anchor] {\n"
            . "  background-size: cover;\n"
            . "  background-position: center center;\n"
            . "  background-repeat: no-repeat;\n"
            . "}\n";
    }

    /**
     * Fallback SVG Generator for missing or unreachable AI images.
     */
    public function generate_fallback_svg( $title = 'AI Image', $width = 600, $height = 400 ) {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . intval( $width ) . '" height="' . intval( $height ) . '" viewBox="0 0 ' . intval( $width ) . ' ' . intval( $height ) . '">'
            . '<rect width="100%" height="100%" fill="#1e293b"/>'
            . '<text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#94a3b8" font-family="sans-serif" font-size="16">' . esc_html( $title ) . '</text>'
            . '</svg>';
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }
}
}
