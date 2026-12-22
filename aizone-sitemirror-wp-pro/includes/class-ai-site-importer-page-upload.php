<?php
/**
 * Incremental page upload
 *
 * Re-uploading the whole ZIP to change one page is the single biggest
 * complaint about static-site importing: the old import has to be deleted
 * first, every page gets a new ID, permalinks break, menu entries point at
 * nothing and any editing done inside WordPress is thrown away.
 *
 * This adds the missing half of the workflow. Drop in one HTML file - or a
 * small ZIP holding a page plus its new images - and it lands inside the
 * import folder that is already live. A file that was imported before
 * updates the page it produced, keeping that page's ID, URL and links; a
 * file that is new becomes a new page. Nothing else in the site is touched.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Page_Upload' ) ) {

class AI_Site_Importer_Page_Upload {

    /**
     * Imports a user can add pages to, newest first.
     *
     * @return array session_id => label
     */
    public static function session_choices() {
        $history = get_option( '_ai_site_importer_history', array() );
        if ( ! is_array( $history ) ) {
            return array();
        }

        uasort( $history, function ( $a, $b ) {
            $ta = isset( $a['import_date'] ) ? strtotime( $a['import_date'] ) : 0;
            $tb = isset( $b['import_date'] ) ? strtotime( $b['import_date'] ) : 0;
            return $tb - $ta;
        } );

        $choices = array();
        foreach ( $history as $session_id => $data ) {
            $folder = isset( $data['folder_name'] ) ? $data['folder_name'] : $session_id;
            $name   = ucwords( str_replace( '-', ' ', preg_replace( '/-[a-f0-9]{13}$/', '', $folder ) ) );
            $count  = isset( $data['pages'] ) ? count( (array) $data['pages'] ) : 0;

            $choices[ $session_id ] = sprintf(
                /* translators: 1: site name, 2: page count, 3: import date */
                _n( '%1$s (%2$d page, imported %3$s)', '%1$s (%2$d pages, imported %3$s)', $count, 'ai-site-importer' ),
                $name,
                $count,
                isset( $data['import_date'] ) ? mysql2date( get_option( 'date_format' ), $data['import_date'] ) : '?'
            );
        }

        return $choices;
    }

    /**
     * Where a session's pages actually live on disk.
     *
     * The extraction step walks into a wrapper folder when a ZIP has one, so
     * the recorded folder name is not always the folder the HTML sits in.
     * The source file of an already-imported page tells us which it is, and
     * the answer is cached back into the history entry.
     *
     * @return array|WP_Error {dir, url, root}
     */
    public static function session_location( $session_id ) {
        $upload = wp_upload_dir();
        if ( ! empty( $upload['error'] ) ) {
            return new WP_Error( 'ais_upload_dir', $upload['error'] );
        }

        $base_dir = trailingslashit( $upload['basedir'] ) . 'imported-sites/';
        $base_url = trailingslashit( $upload['baseurl'] ) . 'imported-sites/';

        $history = get_option( '_ai_site_importer_history', array() );
        if ( empty( $history[ $session_id ]['folder_name'] ) ) {
            return new WP_Error( 'ais_unknown_session', __( 'That import is no longer in the history.', 'ai-site-importer' ) );
        }

        $folder = $history[ $session_id ]['folder_name'];
        $root   = $base_dir . $folder;
        if ( ! is_dir( $root ) ) {
            return new WP_Error( 'ais_missing_folder', __( 'The folder for that import is missing from the uploads directory. Re-import the site once, then you can add pages to it.', 'ai-site-importer' ) );
        }

        $build = function ( $relative ) use ( $root, $base_url, $folder ) {
            $relative = trim( $relative, '/' );
            return array(
                'dir'  => $relative ? $root . '/' . $relative : $root,
                'url'  => set_url_scheme( trailingslashit( $base_url . $folder . ( $relative ? '/' . $relative : '' ) ), is_ssl() ? 'https' : 'http' ),
                'root' => $root,
            );
        };

        if ( isset( $history[ $session_id ]['active_rel'] ) ) {
            $cached = $build( $history[ $session_id ]['active_rel'] );
            if ( is_dir( $cached['dir'] ) ) {
                return $cached;
            }
        }

        $sample = '';
        if ( class_exists( 'AI_Site_Importer_Parser' ) ) {
            foreach ( AI_Site_Importer_Parser::session_pages( $session_id ) as $source_file => $unused_id ) {
                if ( '' !== $source_file && preg_match( '/\.html?$/i', $source_file ) ) {
                    $sample = $source_file;
                    break;
                }
            }
        }

        $relative = '';
        if ( $sample ) {
            $found = false;
            foreach ( self::directory_candidates( $root ) as $candidate ) {
                $probe = $candidate ? $root . '/' . $candidate . '/' . $sample : $root . '/' . $sample;
                if ( file_exists( $probe ) ) {
                    $relative = $candidate;
                    $found    = true;
                    break;
                }
            }
            if ( ! $found ) {
                // The page may have been renamed or hand-edited since. Fall
                // back to wherever the site's HTML actually is.
                foreach ( self::directory_candidates( $root ) as $candidate ) {
                    $probe_dir = $candidate ? $root . '/' . $candidate : $root;
                    // GLOB_BRACE is not available everywhere, so ask twice.
                    $html      = array_merge(
                        (array) glob( $probe_dir . '/*.html' ),
                        (array) glob( $probe_dir . '/*.htm' )
                    );
                    if ( ! empty( array_filter( $html ) ) ) {
                        $relative = $candidate;
                        break;
                    }
                }
            }
        }

        $history[ $session_id ]['active_rel'] = $relative;
        update_option( '_ai_site_importer_history', $history );

        return $build( $relative );
    }

    /**
     * The import root plus its subfolders, shallowest first, capped at the
     * two levels a wrapped ZIP can realistically add.
     */
    private static function directory_candidates( $root, $max_depth = 2 ) {
        $candidates = array( '' );
        $frontier   = array( '' );

        for ( $depth = 0; $depth < $max_depth; $depth++ ) {
            $next = array();
            foreach ( $frontier as $prefix ) {
                $dir     = $prefix ? $root . '/' . $prefix : $root;
                $entries = @scandir( $dir );
                if ( ! is_array( $entries ) ) {
                    continue;
                }
                foreach ( $entries as $entry ) {
                    if ( '.' === $entry || '..' === $entry || ! is_dir( $dir . '/' . $entry ) ) {
                        continue;
                    }
                    // Asset folders never hold the site's entry point.
                    if ( in_array( strtolower( $entry ), array( 'assets', 'images', 'img', 'css', 'js', 'fonts', 'media', 'static', '_next', 'node_modules' ), true ) ) {
                        continue;
                    }
                    $relative     = $prefix ? $prefix . '/' . $entry : $entry;
                    $candidates[] = $relative;
                    $next[]       = $relative;
                }
            }
            $frontier = $next;
        }

        return $candidates;
    }

    /* ======================================================================
       INGESTING FILES
       ====================================================================== */

    /**
     * Copies uploaded files into a live import folder.
     *
     * @param array  $files     Normalised [{tmp_name, name}] entries.
     * @param string $target_dir Where the site's HTML lives.
     * @return array|WP_Error {html_files, asset_count, css_added}
     */
    public static function ingest( $files, $target_dir ) {
        if ( ! is_dir( $target_dir ) && ! wp_mkdir_p( $target_dir ) ) {
            return new WP_Error( 'ais_target_dir', __( 'Could not write to the import folder.', 'ai-site-importer' ) );
        }

        $html_files  = array();
        $asset_count = 0;
        $css_added   = false;

        foreach ( $files as $file ) {
            $name = sanitize_file_name( wp_basename( $file['name'] ) );
            $ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

            if ( 'zip' === $ext ) {
                $result = self::ingest_zip( $file['tmp_name'], $name, $target_dir );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }
                $html_files  = array_merge( $html_files, $result['html_files'] );
                $asset_count += $result['asset_count'];
                $css_added   = $css_added || $result['css_added'];
                continue;
            }

            if ( ! in_array( $ext, array( 'html', 'htm' ), true ) ) {
                return new WP_Error(
                    'ais_bad_type',
                    sprintf(
                        /* translators: %s: file name */
                        __( '"%s" was skipped - only .html, .htm and .zip files can be added to an import.', 'ai-site-importer' ),
                        $name
                    )
                );
            }

            $destination = trailingslashit( $target_dir ) . $name;
            if ( ! @move_uploaded_file( $file['tmp_name'], $destination ) && ! @copy( $file['tmp_name'], $destination ) ) {
                return new WP_Error(
                    'ais_copy_failed',
                    sprintf(
                        /* translators: %s: file name */
                        __( 'Could not save "%s" into the import folder.', 'ai-site-importer' ),
                        $name
                    )
                );
            }

            $html_files[] = $name;
        }

        return array(
            'html_files'  => array_values( array_unique( $html_files ) ),
            'asset_count' => $asset_count,
            'css_added'   => $css_added,
        );
    }

    /**
     * Unpacks a ZIP through the normal extractor - so the same cleaning,
     * path repair and entry-point detection apply - then merges its contents
     * into the live import folder.
     */
    private static function ingest_zip( $tmp_name, $name, $target_dir ) {
        if ( ! class_exists( 'AI_Site_Importer_Extractor' ) ) {
            return new WP_Error( 'ais_no_extractor', __( 'The ZIP extractor is unavailable.', 'ai-site-importer' ) );
        }
        if ( ! function_exists( 'wp_tempnam' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $staging = wp_tempnam( $name );
        if ( ! $staging ) {
            return new WP_Error( 'ais_tempfile', __( 'Could not create a temporary file for the ZIP.', 'ai-site-importer' ) );
        }
        if ( ! @move_uploaded_file( $tmp_name, $staging ) && ! @copy( $tmp_name, $staging ) ) {
            @unlink( $staging );
            return new WP_Error( 'ais_tempfile', __( 'Could not read the uploaded ZIP.', 'ai-site-importer' ) );
        }

        $extractor  = new AI_Site_Importer_Extractor();
        $extraction = $extractor->extract_zip( $staging, $name );
        @unlink( $staging );

        if ( is_wp_error( $extraction ) ) {
            return $extraction;
        }

        $merged = self::merge_tree( $extraction['dir_path'], $target_dir );
        $extractor->delete_dir( $extraction['root_dir_path'] );

        return $merged;
    }

    /**
     * Copies a tree over another, overwriting matching files.
     *
     * @return array {html_files, asset_count, css_added}
     */
    private static function merge_tree( $source, $target, $prefix = '' ) {
        $html_files  = array();
        $asset_count = 0;
        $css_added   = false;

        $entries = @scandir( $source );
        if ( ! is_array( $entries ) ) {
            return array( 'html_files' => array(), 'asset_count' => 0, 'css_added' => false );
        }

        foreach ( $entries as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }

            $from     = $source . '/' . $entry;
            $to       = trailingslashit( $target ) . $entry;
            $relative = $prefix ? $prefix . '/' . $entry : $entry;

            if ( is_dir( $from ) ) {
                if ( ! is_dir( $to ) ) {
                    wp_mkdir_p( $to );
                }
                $nested      = self::merge_tree( $from, $to, $relative );
                $html_files  = array_merge( $html_files, $nested['html_files'] );
                $asset_count += $nested['asset_count'];
                $css_added   = $css_added || $nested['css_added'];
                continue;
            }

            // The extractor already drops server-executable files; this is
            // the same rule applied again at the point where something is
            // written into a folder that is already serving a live site.
            if ( method_exists( 'AI_Site_Importer_Extractor', 'is_executable_upload' ) && AI_Site_Importer_Extractor::is_executable_upload( $entry ) ) {
                continue;
            }

            if ( ! @copy( $from, $to ) ) {
                continue;
            }

            $ext = strtolower( pathinfo( $entry, PATHINFO_EXTENSION ) );
            if ( in_array( $ext, array( 'html', 'htm' ), true ) ) {
                $html_files[] = $relative;
            } else {
                $asset_count++;
                if ( 'css' === $ext ) {
                    $css_added = true;
                }
            }
        }

        return array(
            'html_files'  => $html_files,
            'asset_count' => $asset_count,
            'css_added'   => $css_added,
        );
    }

    /* ======================================================================
       THE IMPORT ITSELF
       ====================================================================== */

    /**
     * Adds or replaces pages inside an existing import.
     *
     * @param string $session_id
     * @param array  $files Normalised [{tmp_name, name}] entries.
     * @param array  $args  exact_mode, import_media, blog_as_posts, template_slot.
     * @return array|WP_Error {created, updated, pages, assets, slot}
     */
    public static function add_to_session( $session_id, $files, $args = array() ) {
        $args = array_merge( array(
            'exact_mode'    => true,
            'import_media'  => true,
            'blog_as_posts' => false,
            'template_slot' => '',
        ), $args );

        $location = self::session_location( $session_id );
        if ( is_wp_error( $location ) ) {
            return $location;
        }

        $known_before = class_exists( 'AI_Site_Importer_Parser' )
            ? AI_Site_Importer_Parser::session_pages( $session_id )
            : array();

        $ingested = self::ingest( $files, $location['dir'] );
        if ( is_wp_error( $ingested ) ) {
            return $ingested;
        }
        if ( empty( $ingested['html_files'] ) ) {
            return new WP_Error( 'ais_no_html', __( 'No HTML pages were found in what you uploaded.', 'ai-site-importer' ) );
        }

        $parser = new AI_Site_Importer_Parser();
        $pages  = $parser->import_pages(
            $location['dir'],
            $location['url'],
            $session_id,
            '',
            array(),
            (bool) $args['exact_mode'],
            (bool) $args['import_media'],
            (bool) $args['blog_as_posts'],
            array(
                'only_files'     => $ingested['html_files'],
                'reuse_existing' => true,
                'rewrite_css'    => (bool) $ingested['css_added'],
                'set_front_page' => false,
                'ensure_parts'   => false,
            )
        );

        if ( empty( $pages ) ) {
            return new WP_Error( 'ais_import_failed', __( 'The pages could not be imported. Check that the files contain real HTML.', 'ai-site-importer' ) );
        }

        $page_ids = array_keys( $pages );

        $created = array();
        $updated = array();
        foreach ( $page_ids as $page_id ) {
            if ( in_array( (int) $page_id, array_map( 'intval', $known_before ), true ) ) {
                $updated[] = $page_id;
            } else {
                $created[] = $page_id;
            }
        }

        // New pages join the shared header/footer; pages that already
        // existed keep whatever linkage they had.
        if ( class_exists( 'AI_Site_Importer_Parts' ) && ! empty( $created ) ) {
            if ( AI_Site_Importer_Parts::is_active( 'header' ) || AI_Site_Importer_Parts::is_active( 'footer' ) ) {
                foreach ( $created as $page_id ) {
                    AI_Site_Importer_Parts::link_page( $page_id );
                }
            }
        }

        if ( $args['import_media'] && class_exists( 'AI_Site_Importer_Media_Library' ) ) {
            self::register_media( $location['root'], $page_ids );
        }

        // Update the history entry so the dashboard count stays honest.
        $history = get_option( '_ai_site_importer_history', array() );
        if ( isset( $history[ $session_id ] ) ) {
            $existing_pages = isset( $history[ $session_id ]['pages'] ) ? (array) $history[ $session_id ]['pages'] : array();
            $history[ $session_id ]['pages'] = $existing_pages + $pages;
            update_option( '_ai_site_importer_history', $history );
        }

        $slot = '';
        if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
            if ( $args['template_slot'] && count( $page_ids ) === 1 ) {
                if ( AI_Site_Importer_Templates::set_slot_page( $args['template_slot'], (int) reset( $page_ids ) ) ) {
                    $slot = $args['template_slot'];
                }
            } else {
                $assigned = AI_Site_Importer_Templates::auto_assign( $page_ids );
                if ( ! empty( $assigned ) ) {
                    $slot = key( $assigned );
                }
            }
        }

        flush_rewrite_rules();

        return array(
            'created' => $created,
            'updated' => $updated,
            'pages'   => $pages,
            'assets'  => (int) $ingested['asset_count'],
            'slot'    => $slot,
        );
    }

    /**
     * Mirrors the full import's Media Library pass for the pages that were
     * just added, so their images are managed attachments like the rest.
     */
    private static function register_media( $root_dir, $page_ids, $budget = 20.0 ) {
        $meta_map = array();

        foreach ( (array) $page_ids as $page_id ) {
            $page = get_post( $page_id );
            if ( ! $page ) {
                continue;
            }
            $meta_map = AI_Site_Importer_Media_Library::harvest_media_meta( $page->post_content, $meta_map );
            $meta_map = AI_Site_Importer_Media_Library::harvest_media_meta(
                (string) get_post_meta( $page_id, '_ai_site_importer_head', true ),
                $meta_map
            );
        }

        return AI_Site_Importer_Media_Library::register_folder( $root_dir, $meta_map, $budget );
    }

    /**
     * Turns the $_FILES entry of a multi-file input into a flat list,
     * dropping the empty slots a browser sends for unused inputs.
     *
     * @return array [{tmp_name, name}]
     */
    public static function normalise_files( $field ) {
        if ( empty( $_FILES[ $field ] ) || empty( $_FILES[ $field ]['name'] ) ) {
            return array();
        }

        $raw   = $_FILES[ $field ];
        $names = (array) $raw['name'];
        $files = array();

        foreach ( $names as $index => $name ) {
            if ( '' === $name ) {
                continue;
            }
            $error = is_array( $raw['error'] ) ? $raw['error'][ $index ] : $raw['error'];
            if ( UPLOAD_ERR_OK !== (int) $error ) {
                continue;
            }
            $files[] = array(
                'name'     => $name,
                'tmp_name' => is_array( $raw['tmp_name'] ) ? $raw['tmp_name'][ $index ] : $raw['tmp_name'],
            );
        }

        return $files;
    }
}

}
