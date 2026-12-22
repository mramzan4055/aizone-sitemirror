<?php
/* ==========================================================================
   CLASS: AI_Site_Importer_Parser (ZIP pages import – FIXED overwrite bug)
   ========================================================================== */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Parser {
    // A paired import resolves final WordPress permalinks after hierarchy restoration.
    private $sm_source_files = array();
    private $sm_public_base = '';

    /**
     * v6.12.0: stats from the last download_import_media() run, so the AJAX
     * handlers can report how many files were saved to the Media Library.
     *
     * @var array
     */
    public $last_media_stats = array( 'downloaded' => 0, 'failed' => 0 );

    /**
     * Decides whether an imported HTML file should become a blog Post
     * rather than a Page, based on where it sits in the imported site.
     * A folder's own index file stays a Page (that's the blog archive).
     */
    public function looks_like_blog_post( $relative_path ) {
        $normalized = str_replace( '\\', '/', strtolower( ltrim( $relative_path, './' ) ) );
        $filename   = pathinfo( $normalized, PATHINFO_FILENAME );

        if ( 'index' === $filename ) {
            return false;
        }

        $segments = explode( '/', $normalized );
        array_pop( $segments );

        $blog_dirs = array( 'blog', 'blogs', 'post', 'posts', 'news', 'article', 'articles', 'insights' );
        foreach ( $segments as $segment ) {
            if ( in_array( $segment, $blog_dirs, true ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array $options Incremental-import controls:
     *                       only_files     - import just these relative paths.
     *                       reuse_existing - update the session's existing
     *                                        pages in place instead of
     *                                        inserting duplicates.
     *                       rewrite_css    - re-scan the folder's CSS files.
     *                       set_front_page - let index.html claim the front page.
     *                       ensure_parts   - rebuild the shared header/footer.
     */
    private function original_html_attributes( $html ) {
        $attrs = array();
        if ( ! class_exists( 'DOMDocument' ) || ! preg_match( '~<html\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*>~i', substr( $html, 0, 32768 ), $tag ) ) return $attrs;
        $dom = new DOMDocument();
        if ( ! $dom->loadHTML( '<?xml encoding="UTF-8">' . $tag[0] . '<body></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) return $attrs;
        foreach ( $dom->documentElement->attributes as $attr ) {
            if ( preg_match( '/^(?:class|id|lang|dir|style|data-[a-z0-9_.:-]+)$/D', $attr->name ) ) $attrs[ $attr->name ] = $attr->value;
        }
        return $attrs;
    }

    public function import_pages( $dir_path, $extracted_url, $session_id, $site_path_slug = '', $js_menu_data = array(), $exact_mode = true, $import_media = true, $blog_as_posts = true, $options = array() ) {
        $options = array_merge( array(
            'only_files'     => array(),
            'reuse_existing' => false,
            'rewrite_css'    => true,
            'set_front_page' => true,
            'ensure_parts'   => true,
        ), (array) $options );

        $this->sm_source_files = array();
        if ( class_exists( 'AI_Site_Importer_SiteMirror_Package' ) ) {
            $sm_manifest = AI_Site_Importer_SiteMirror_Package::load( $dir_path );
            $this->sm_public_base = rtrim( (string) ( ! empty( $sm_manifest['destination_hint'] ) ? $sm_manifest['destination_hint'] : ( $sm_manifest['source_site'] ?? '' ) ), '/' );
            foreach ( $sm_manifest['pages'] ?? array() as $sm_page ) {
                $sm_source = esc_url_raw( (string) ( $sm_page['source_url'] ?? '' ), array( 'http', 'https' ) );
                if ( $sm_source && ! empty( $sm_page['file'] ) ) {
                    $this->sm_source_files[ $sm_page['file'] ] = $sm_source;
                }
            }
            unset( $sm_manifest );
        }
        $html_files = $this->get_html_files( $dir_path );

        // Adding or replacing a handful of pages inside a site that is
        // already imported: everything else in the folder stays untouched.
        if ( ! empty( $options['only_files'] ) ) {
            $wanted = array();
            foreach ( (array) $options['only_files'] as $wanted_path ) {
                $wanted[] = ltrim( str_replace( '\\', '/', $wanted_path ), './' );
            }
            $filtered = array();
            foreach ( $html_files as $candidate ) {
                if ( in_array( ltrim( str_replace( '\\', '/', $candidate ), './' ), $wanted, true ) ) {
                    $filtered[] = $candidate;
                }
            }
            $html_files = $filtered;
        }

        if ( empty( $html_files ) ) {
            return array();
        }

        $extracted_url = ai_site_importer_asset_scheme( trailingslashit( $extracted_url ) );
        // SiteMirror emits relative URLs from each stylesheet. Retain the bytes,
        // nested imports and integrity hashes when the complete assets folder moves.
        if ( ! empty( $options['rewrite_css'] ) && ! $this->sm_source_files ) {
            $this->rewrite_css_files( $dir_path, $extracted_url );
        }

        $block_generator = null;
        if ( ! empty( $js_menu_data ) && is_array( $js_menu_data ) ) {
            $block_generator = new AI_Site_Importer_Block_Generator( $dir_path, $extracted_url );
        }

        $file_mapping = array();
        $pages_created = array();

        // Re-importing into a live site: seed the mapping with the pages
        // that already exist. New markup then links straight to their real
        // permalinks, and a file that was imported before updates the page
        // it produced rather than spawning "about-2".
        $existing_pages = array();
        if ( ! empty( $options['reuse_existing'] ) && $session_id ) {
            $existing_pages = self::session_pages( $session_id );
            foreach ( $existing_pages as $existing_file => $existing_id ) {
                $file_mapping[ $existing_file ] = $existing_id;
                $file_mapping[ ltrim( $existing_file, './' ) ] = $existing_id;
            }
        }

        $parent_page_id = 0;
        if ( ! empty( $site_path_slug ) ) {
            $index_key = false;
            foreach ( $html_files as $key => $file_path ) {
                if ( $file_path === 'index.html' || $file_path === 'index.htm' ) {
                    $index_key = $key;
                    break;
                }
            }

            if ( $index_key !== false ) {
                $relative_path = $html_files[ $index_key ];
                $file_absolute_path = $dir_path . '/' . $relative_path;
                $file_content = file_get_contents( $file_absolute_path );
                $page_title = $this->extract_title( $file_content, $relative_path );

                $inserted_id = wp_insert_post( array(
                    'post_title'  => $page_title,
                    'post_name'   => $site_path_slug,
                    'post_status' => 'publish',
                    'post_type'   => 'page',
                ) );

                if ( ! is_wp_error( $inserted_id ) && $inserted_id > 0 ) {
                    $parent_page_id = (int) $inserted_id;
                    $file_mapping[ $relative_path ] = $parent_page_id;
                    $pages_created[ $parent_page_id ] = $page_title;
                    update_post_meta( $parent_page_id, '_ai_site_importer_page', 1 );
                    update_post_meta( $parent_page_id, '_ai_site_importer_source_file', $relative_path );
                    update_post_meta( $parent_page_id, '_ai_site_importer_session', $session_id );
                }
            }

            if ( $parent_page_id === 0 ) {
                $inserted_id = wp_insert_post( array(
                    'post_title'  => ucwords( str_replace( '-', ' ', $site_path_slug ) ),
                    'post_name'   => $site_path_slug,
                    'post_status' => 'publish',
                    'post_type'   => 'page',
                ) );
                if ( ! is_wp_error( $inserted_id ) && $inserted_id > 0 ) {
                    $parent_page_id = (int) $inserted_id;
                    update_post_meta( $parent_page_id, '_ai_site_importer_page', 1 );
                    update_post_meta( $parent_page_id, '_ai_site_importer_session', $session_id );
                }
            }
        }

        $home_page_id = 0;
        foreach ( $html_files as $relative_path ) {
            if ( ! empty( $site_path_slug ) && ( $relative_path === 'index.html' || $relative_path === 'index.htm' ) ) {
                continue;
            }
            $file_absolute_path = $dir_path . '/' . $relative_path;
            $file_content = file_get_contents( $file_absolute_path );
            $page_title = $this->extract_title( $file_content, $relative_path );
            $filename = pathinfo( $relative_path, PATHINFO_FILENAME );

            // Next.js subfolder route handling: about/index.html -> slug: about (only root index.html is 'home')
            $is_root_index = ( $relative_path === 'index.html' || $relative_path === 'index.htm' );
            if ( $is_root_index ) {
                $post_name = 'home';
                if ( empty( $page_title ) ) {
                    $page_title = __( 'Home', 'ai-site-importer' );
                }
            } elseif ( strtolower( $filename ) === 'index' ) {
                $parent_dir = dirname( $relative_path );
                $post_name = sanitize_title( basename( $parent_dir ) );
                if ( empty( $page_title ) || $page_title === __( 'Home', 'ai-site-importer' ) ) {
                    $page_title = ucwords( str_replace( array( '-', '_' ), ' ', basename( $parent_dir ) ) );
                }
            } else {
                $post_name = sanitize_title( $filename );
                if ( empty( $page_title ) ) {
                    $page_title = ucwords( str_replace( array( '-', '_' ), ' ', $filename ) );
                }
            }

            // Files living under blog/ news/ articles/ become real Posts so
            // they show up under Posts, not buried in the Pages list.
            $is_blog_post = ( $blog_as_posts && $this->looks_like_blog_post( $relative_path ) );

            $insert_args = array(
                'post_title'  => $page_title,
                'post_name'   => $post_name,
                'post_status' => 'publish',
                'post_type'   => $is_blog_post ? 'post' : 'page',
            );
            // post_parent is only meaningful for hierarchical pages.
            if ( ! $is_blog_post ) {
                $insert_args['post_parent'] = $parent_page_id;
            }

            // An existing page for this exact source file keeps its ID, so
            // its URL, menu entries and inbound links all survive the update.
            $page_id = 0;
            $lookup_key = ltrim( str_replace( '\\', '/', $relative_path ), './' );
            if ( isset( $existing_pages[ $lookup_key ] ) ) {
                $page_id = (int) $existing_pages[ $lookup_key ];
                wp_update_post( array(
                    'ID'         => $page_id,
                    'post_title' => $page_title,
                ) );
            }

            if ( ! $page_id ) {
                $page_id = wp_insert_post( $insert_args );
            }

            if ( ! is_wp_error( $page_id ) && $page_id > 0 ) {
                $file_mapping[ $relative_path ] = $page_id;
                $file_mapping[ ltrim( $relative_path, './' ) ] = $page_id;
                $pages_created[ $page_id ] = $page_title;
                update_post_meta( $page_id, '_ai_site_importer_page', 1 );
                update_post_meta( $page_id, '_ai_site_importer_source_file', $relative_path );
                update_post_meta( $page_id, '_ai_site_importer_session', $session_id );
                if ( $is_blog_post ) {
                    update_post_meta( $page_id, '_ai_site_importer_is_post', 1 );
                }

                if ( $is_root_index && $home_page_id === 0 ) {
                    $home_page_id = $page_id;
                }
            }
        }

        // SiteMirror packages carry their own routes; plain HTML sites get theirs from the folders.
        $configure = ! $this->sm_source_files && empty( $site_path_slug ) && empty( $options['only_files'] ) && class_exists( 'AI_Site_Importer_Site_Setup' );
        if ( $configure ) {
            AI_Site_Importer_Site_Setup::prepare( $dir_path, $html_files, $file_mapping, $home_page_id, ! empty( $options['set_front_page'] ) );
        }

        foreach ( $html_files as $relative_path ) {
            if ( ! isset( $file_mapping[ $relative_path ] ) ) {
                continue;
            }
            $page_id = $file_mapping[ $relative_path ];
            $file_absolute_path = $dir_path . '/' . $relative_path;
            $file_content = file_get_contents( $file_absolute_path );

            $head_content = '';
            $body_attrs   = '';
            $body_content = $file_content;

            if ( preg_match( '/<head[^>]*>(.*?)<\/head>/is', $file_content, $head_matches ) ) {
                $head_content = $head_matches[1];
            } elseif ( preg_match( '/<head\b(.*?)>/is', $file_content, $head_tag_match ) ) {
                $head_content_start = strpos( $file_content, $head_tag_match[0] ) + strlen( $head_tag_match[0] );
                $head_content_end = stripos( $file_content, '</head>', $head_content_start );
                if ( $head_content_end !== false ) {
                    $head_content = substr( $file_content, $head_content_start, $head_content_end - $head_content_start );
                }
            }
            if ( preg_match( '/<body\b([^>]*)>/is', $file_content, $body_tag_matches ) ) {
                $body_attrs = trim( $body_tag_matches[1] );
            }
            if ( preg_match( '/<body\b[^>]*>(.*?)<\/body>/is', $file_content, $body_matches ) ) {
                $body_content = $body_matches[1];
            } else {
                $body_content = $file_content;
            }

            // Strip Next.js hydration scripts & payloads from both head & body
            $head_content = $this->strip_nextjs_payloads( $head_content );
            $body_content = $this->strip_nextjs_payloads( $body_content );

            $rewritten_head = $this->rewrite_urls( $head_content, $relative_path, $extracted_url, $file_mapping, $dir_path );
            $rewritten_body = $this->rewrite_urls( $body_content, $relative_path, $extracted_url, $file_mapping, $dir_path );
            $rewritten_body_attrs = $this->rewrite_urls( $body_attrs, $relative_path, $extracted_url, $file_mapping, $dir_path );

            $anchor_res = array( 'image_count' => 0, 'position_css' => '' );

            // Exact Copy Mode: keep the AI-generated markup pixel-perfect (header to footer).
            // Only asset URLs are rewritten so every image stays exactly where AI placed it.
            if ( ! $exact_mode ) {
                // AI Image Position Lock & Sideloading Engine
                $image_anchor = new AI_Site_Importer_Image_Anchor();
                $anchor_res   = $image_anchor->process_html( $rewritten_body, $extracted_url, $dir_path );
                $rewritten_body = $anchor_res['html'];

                if ( ! empty( $anchor_res['position_css'] ) ) {
                    $rewritten_head .= "\n<style>\n" . $anchor_res['position_css'] . "\n</style>\n";
                }

                // Convert dynamic breakfast hours section into clean static HTML and strip execution logic
                $rewritten_head = $this->strip_breakfast_scripts( $rewritten_head );
                $rewritten_body = $this->convert_breakfast_hours( $rewritten_body );

                if ( $block_generator !== null ) {
                    $rewritten_head = $this->strip_menu_scripts( $rewritten_head );
                    $rewritten_body = $this->strip_menu_scripts( $rewritten_body );
                    $rewritten_body = $this->strip_dynamic_menu_containers( $rewritten_body );
                }
            } else {
                // Exact Copy Mode never sideloads media page-by-page. The ZIP
                // already contains self-hosted assets, so keeping those URLs
                // intact is both faster and more faithful. When Media Library
                // sync is requested it runs once, folder-wide, after all pages
                // exist instead of repeating downloads for every document.
                preg_match_all( '/<img\b[^>]*>/i', $rewritten_body, $exact_img_matches );
                $anchor_res['image_count'] = count( $exact_img_matches[0] );
            }

            if ( ! $this->sm_source_files ) {
                $rewritten_head = $this->rewrite_inline_scripts( $rewritten_head, $dir_path, $extracted_url, $file_mapping );
                $rewritten_body = $this->rewrite_inline_scripts( $rewritten_body, $dir_path, $extracted_url, $file_mapping );
            }

            $wrapped_content = "<!-- wp:html -->\n" . $rewritten_body . "\n<!-- /wp:html -->";

            if ( ! $exact_mode && $block_generator !== null ) {
                $page_filename = strtolower( pathinfo( $relative_path, PATHINFO_FILENAME ) );
                $filter_cat = $this->match_page_to_category( $page_filename, $js_menu_data );
                $menu_blocks = $block_generator->generate_blocks( $js_menu_data, $filter_cat );

                if ( ! empty( $menu_blocks ) ) {
                    $body_text = trim( wp_strip_all_tags( $rewritten_body ) );
                    if ( strlen( $body_text ) > 50 ) {
                        $wrapped_content = "<!-- wp:html -->\n" . $rewritten_body . "\n<!-- /wp:html -->\n\n" . $menu_blocks;
                    } else {
                        $wrapped_content = $menu_blocks;
                    }
                }
            }

            // Global Human Spoken Language: Automatic RTL & LTR Detection
            // An exact copy brings all of its own styling: the active theme must not add to it.
            if ( $exact_mode ) update_post_meta( $page_id, '_smwp_keep_layout', '1' );
            else delete_post_meta( $page_id, '_smwp_keep_layout' );
            $root_attrs = $exact_mode ? $this->original_html_attributes( $file_content ) : array();
            if ( ! empty( $root_attrs['style'] ) ) {
                $root_attrs['style'] = $this->rewrite_urls( $root_attrs['style'], $relative_path, $extracted_url, $file_mapping, $dir_path );
            }
            if ( $exact_mode ) update_post_meta( $page_id, '_smwp_html_attributes', wp_slash( $root_attrs ) );
            else delete_post_meta( $page_id, '_smwp_html_attributes' );
            $is_rtl = false;
            if ( $exact_mode && ! empty( $root_attrs['dir'] ) ) {
                $is_rtl = strtolower( $root_attrs['dir'] ) === 'rtl';
            } elseif ( preg_match( '/\bdir=["\']rtl["\']/i', $file_content ) || preg_match( '/<html[^>]*\blang=["\'](ar|ur|fa|he|yi|ps|sd|ug|ku|ckb|arc|dv|ha|khw|ks|prs|syc|syr|uz-arab)/i', $file_content ) ) {
                $is_rtl = true;
            } elseif ( ! ( $exact_mode && ( ! empty( $root_attrs['lang'] ) || $this->sm_source_files ) ) && preg_match( '/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFD}\x{FE70}-\x{FEFC}]/u', $file_content ) ) {
                $is_rtl = true;
            }

            if ( ! $is_rtl ) delete_post_meta( $page_id, '_ai_site_importer_rtl' );
            if ( $is_rtl ) {
                update_post_meta( $page_id, '_ai_site_importer_rtl', 1 );
                if ( strpos( $rewritten_body_attrs, 'dir=' ) === false ) {
                    $rewritten_body_attrs = trim( $rewritten_body_attrs . ' dir="rtl"' );
                }
            }

            // wp_update_post() and update_post_meta() both unslash what they
            // are handed, so markup must be slashed on the way in. Without
            // this every backslash is eaten and a CSS escape such as
            // content:"\2713" becomes content:"2713" - the tick icon renders
            // as the literal digits.
            wp_update_post( array(
                'ID'           => $page_id,
                'post_content' => wp_slash( $wrapped_content ),
            ) );

            update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $rewritten_head ) );
            update_post_meta( $page_id, '_ai_site_importer_body_attrs', wp_slash( $rewritten_body_attrs ) );
            update_post_meta( $page_id, '_ai_site_importer_image_count', $anchor_res['image_count'] );
        }

        // Scripts that build the page in the browser carry their own relative
        // addresses. SiteMirror's own exports are already portable.
        if ( ! $this->sm_source_files && ! empty( $pages_created ) ) {
            foreach ( array( 'js', 'mjs' ) as $extension ) {
                foreach ( $this->find_files_by_extension( $dir_path, $extension ) as $script ) {
                    $file = trailingslashit( $dir_path ) . $script;
                    $code = file_get_contents( $file );
                    if ( false === $code ) continue;
                    $fixed = $this->rewrite_script_paths( $code, $dir_path, $extracted_url, $file_mapping );
                    if ( $fixed !== $code ) file_put_contents( $file, $fixed );
                }
            }
        }

        if ( $configure && ! empty( $pages_created ) ) {
            AI_Site_Importer_Site_Setup::finish( $dir_path, $file_mapping, $pages_created, $home_page_id, $session_id );
        }

        // Every imported site has one canonical header. Use the homepage as
        // its source, then replace each page's private copy with a shared
        // placeholder before the pages are ever opened in the visual editor.
        if ( class_exists( 'AI_Site_Importer_Parts' ) && ! empty( $pages_created ) && ! empty( $options['ensure_parts'] ) ) {
            $page_ids  = array_keys( $pages_created );
            $source_id = $home_page_id ? $home_page_id : (int) reset( $page_ids );
            AI_Site_Importer_Parts::ensure_global_header( $source_id );
        }

        // Set the imported homepage (index.html) as the static front page
        if ( $home_page_id > 0 && ! empty( $options['set_front_page'] ) ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $home_page_id );
        }

        // Flush rewrite rules after page creation so clean permalinks resolve without 404 errors
        flush_rewrite_rules();

        return $pages_created;
    }

    /**
     * Every page already imported under a session, keyed by the source file
     * it came from.
     *
     * @return array relative source file => post ID
     */
    public static function session_pages( $session_id ) {
        $posts = get_posts( array(
            'post_type'      => array( 'page', 'post' ),
            'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => array(
                array(
                    'key'   => '_ai_site_importer_session',
                    'value' => $session_id,
                ),
            ),
        ) );

        $map = array();
        foreach ( $posts as $post_id ) {
            $source = (string) get_post_meta( $post_id, '_ai_site_importer_source_file', true );
            if ( '' === $source ) {
                continue;
            }
            $map[ ltrim( str_replace( '\\', '/', $source ), './' ) ] = (int) $post_id;
        }

        return $map;
    }

    private function get_html_files( $dir_path, $base_path = '' ) {
        $html_files = array();
        $dir_path = trailingslashit( $dir_path );
        $current_dir = $base_path ? $dir_path . $base_path : $dir_path;
        if ( ! is_dir( $current_dir ) ) {
            return $html_files;
        }
        $files = array_diff( scandir( $current_dir ), array( '.', '..' ) );
        foreach ( $files as $file ) {
            $path = $current_dir . '/' . $file;
            $relative_subpath = $base_path ? $base_path . '/' . $file : $file;
            if ( is_dir( $path ) ) {
                $html_files = array_merge( $html_files, $this->get_html_files( $dir_path, $relative_subpath ) );
            } else {
                $ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
                if ( $ext === 'html' || $ext === 'htm' ) {
                    $html_files[] = $relative_subpath;
                }
            }
        }
        return $html_files;
    }

    private function extract_title( $html, $relative_path ) {
        if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $matches ) ) {
            $title = trim( strip_tags( $matches[1] ) );
            if ( ! empty( $title ) ) {
                return $title;
            }
        }
        $filename = pathinfo( $relative_path, PATHINFO_FILENAME );
        if ( $relative_path === 'index.html' || $relative_path === 'index.htm' ) {
            return __( 'Home', 'ai-site-importer' );
        }
        if ( strtolower( $filename ) === 'index' ) {
            $parent_dir = dirname( $relative_path );
            if ( $parent_dir !== '.' && ! empty( $parent_dir ) ) {
                return ucwords( str_replace( array( '-', '_' ), ' ', basename( $parent_dir ) ) );
            }
            return __( 'Home', 'ai-site-importer' );
        }
        return ucwords( str_replace( array( '-', '_' ), ' ', $filename ) );
    }

    /**
     * v6.10.0: exact-copy import of a single HTML document that did not come
     * from a ZIP - a fetched URL or an uploaded .html file.
     *
     * This is the same pixel-perfect pipeline the ZIP importer uses: the head
     * is kept verbatim (JavaScript included - only Next.js framework payloads
     * are stripped, those can never run without their React runtime), the body
     * is wrapped in a Custom HTML block, and asset URLs are rewritten against
     * $base_url so relative links keep working.
     *
     * @param string $html     Full HTML document (or fragment).
     * @param string $base_url Base URL relative assets resolve against. For URL
     *                         imports this is the source site, so stylesheets,
     *                         scripts, images and fonts hotlink to it. Empty
     *                         string skips URL rewriting (single-file uploads
     *                         have no asset folder to resolve against).
     * @param string $subpath  Page path inside the site, e.g. "blog/post" -
     *                         used to resolve document-relative asset URLs the
     *                         way a browser would.
     * @param array  $args     page_title, post_status, post_author, source_url.
     * @return int|WP_Error    The created page ID.
     */
    public function import_exact_copy_html( $html, $base_url, $subpath = 'index.html', $args = array() ) {
        $args = wp_parse_args( $args, array(
            'page_title'     => '',
            'post_status'    => 'draft',
            'post_author'    => get_current_user_id(),
            'source_url'     => '',
            'download_media' => false,
            'media_time_budget' => 40,
        ) );

        $html = (string) $html;
        if ( '' === trim( $html ) ) {
            return new WP_Error( 'empty_html', __( 'No HTML content to import.', 'ai-site-importer' ) );
        }

        $page_title = trim( (string) $args['page_title'] );
        if ( '' === $page_title ) {
            $page_title = $this->extract_title( $html, $subpath );
        }
        if ( '' === $page_title ) {
            $page_title = __( 'Imported Page', 'ai-site-importer' );
        }

        $valid_statuses = array( 'draft', 'publish', 'pending', 'private' );
        $post_status = in_array( $args['post_status'], $valid_statuses, true ) ? $args['post_status'] : 'draft';

        // Split head / body / body attributes, mirroring the ZIP importer.
        $head_content = '';
        $body_attrs   = '';
        $body_content = $html;

        if ( preg_match( '/<head[^>]*>(.*?)<\\/head>/is', $html, $head_matches ) ) {
            $head_content = $head_matches[1];
        }
        if ( preg_match( '/<body\\b([^>]*)>/is', $html, $body_tag_matches ) ) {
            $body_attrs = trim( $body_tag_matches[1] );
        }
        if ( preg_match( '/<body\\b[^>]*>(.*?)<\\/body>/is', $html, $body_matches ) ) {
            $body_content = $body_matches[1];
        }

        // Next.js / React framework payloads can never run without their
        // runtime - strip them, but keep every other script (vanilla JS,
        // jQuery, Tailwind Play CDN, sliders) exactly as the author wrote it.
        $head_content = $this->strip_nextjs_payloads( $head_content );
        $body_content = $this->strip_nextjs_payloads( $body_content );

        if ( '' !== trim( (string) $base_url ) ) {
            $extracted_url = set_url_scheme( trailingslashit( $base_url ), is_ssl() ? 'https' : 'http' );
            $head_content  = $this->rewrite_urls( $head_content, $subpath, $extracted_url, array(), '' );
            $body_content  = $this->rewrite_urls( $body_content, $subpath, $extracted_url, array(), '' );
            $body_attrs    = $this->rewrite_urls( $body_attrs, $subpath, $extracted_url, array(), '' );
        }

        // v6.12.0: optionally download the page's images / video / audio into
        // the local Media Library and repoint the HTML at the local copies,
        // so the imported page keeps working even if the source site dies.
        // Runs after rewrite_urls() so every asset URL is absolute.
        $this->last_media_stats = array( 'downloaded' => 0, 'failed' => 0 );
        if ( ! empty( $args['download_media'] ) && '' !== trim( (string) $base_url ) ) {
            // Batch imports handle several pages per request, so they pass a
            // smaller budget to stay inside the AJAX timeout.
            $media_budget = isset( $args['media_time_budget'] ) ? max( 5, (int) $args['media_time_budget'] ) : 40;
            $this->last_media_stats = $this->download_import_media( $head_content, $body_content, $media_budget );
        }

        $is_rtl = false;
        if ( preg_match( '/\\bdir=["\']rtl["\']/i', $html ) || preg_match( '/<html[^>]*\\blang=["\'](ar|ur|fa|he|yi|ps|sd|ug|ku|ckb|arc|dv|ha|khw|ks|prs|syc|syr|uz-arab)/i', $html ) ) {
            $is_rtl = true;
        } elseif ( preg_match( '/[\\x{0590}-\\x{08FF}\\x{FB1D}-\\x{FDFD}\\x{FE70}-\\x{FEFC}]/u', $html ) ) {
            $is_rtl = true;
        }

        $post_id = wp_insert_post( array(
            'post_title'   => $page_title,
            'post_status'  => $post_status,
            'post_type'    => 'page',
            'post_author'  => (int) $args['post_author'],
            'post_content' => wp_slash( "<!-- wp:html -->\n" . $body_content . "\n<!-- /wp:html -->" ),
        ) );

        if ( is_wp_error( $post_id ) || ! $post_id ) {
            return new WP_Error( 'create_failed', __( 'Could not create the page.', 'ai-site-importer' ) );
        }

        update_post_meta( $post_id, '_ai_site_importer_page', 1 );
        if ( '' !== trim( $head_content ) ) {
            update_post_meta( $post_id, '_ai_site_importer_head', wp_slash( $head_content ) );
        }
        if ( '' !== trim( $body_attrs ) ) {
            update_post_meta( $post_id, '_ai_site_importer_body_attrs', wp_slash( $body_attrs ) );
        }
        if ( '' !== trim( (string) $args['source_url'] ) ) {
            update_post_meta( $post_id, '_ai_site_importer_source_url', esc_url_raw( $args['source_url'] ) );
        }
        if ( $is_rtl ) {
            update_post_meta( $post_id, '_ai_site_importer_rtl', 1 );
        }
        // v6.5.1: no more isolated manual_* sessions. The page joins the
        // primary import's session, so the shared header/footer, Rebuild,
        // and effective_session() treat it as part of the site instead of
        // a one-page island nothing can borrow from.
        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            $primary_session = AI_Site_Importer_Parts::primary_session();
            if ( '' !== $primary_session ) {
                update_post_meta( $post_id, '_ai_site_importer_session', $primary_session );
            }
        }

        return (int) $post_id;
    }

    private function rewrite_urls( $content, $html_file_subpath, $extracted_url, $file_mapping, $dir_path = '' ) {
        if ( empty( $content ) ) { return $content; }
        $self = $this;

        // A static CDN path becomes an actual uploads URL on a WordPress restore.
        if ( $this->sm_public_base !== '' && $dir_path && $this->sm_source_files ) {
            $prefix = $this->sm_public_base . '/assets/';
            $content = preg_replace_callback(
                '~' . preg_quote( $prefix, '~' ) . '((?:css|js|media|fonts)/[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+)(?=[#?"\'\s<)]|$)~',
                static function( $m ) use ( $dir_path, $extracted_url ) {
                    $path = 'assets/' . $m[1];
                    return is_file( trailingslashit( $dir_path ) . $path ) ? trailingslashit( $extracted_url ) . $path : $m[0];
                }, $content
            );
            // Module specifiers and builder settings may store relative asset paths in JSON.
            $content = preg_replace_callback(
                '~(["\'])((?:\.\.?/)+assets/(?:css|js|media|fonts)/[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+)\1~',
                function( $m ) use ( $dir_path, $extracted_url, $html_file_subpath ) {
                    $path = $this->normalize_relative_path( $html_file_subpath, $m[2] );
                    if ( ! is_file( trailingslashit( $dir_path ) . $path ) ) return $m[0];
                    return $m[1] . trailingslashit( $extracted_url ) . $path . $m[1];
                }, $content
            );
        }

        // 1. URL-bearing tag attributes. Only known lazy-image data
        // attributes are URLs; generic data-* attributes also carry UI state
        // such as data-open="false" for mobile menus.
        $content = preg_replace_callback(
            '/(?<![\w:-])(href|src|srcset|imagesrcset|action|poster|xlink:href|data-(?:src|lazy-src|original|bg|bg-src|background-image|wood-src|wood-srcset|thumb|large_image|lazy-bg|lazyload|rocket-src|srcset|lazy-srcset|href|url|link|target-url))\s*=\s*(["\'])(.*?)\2/is',
            function ( $matches ) use ( $html_file_subpath, $extracted_url, $file_mapping, $dir_path, $self ) {
                $attr  = $matches[1];
                $quote = $matches[2];
                $url   = trim( $matches[3] );
                if ( $url === '' ) {
                    return $matches[0];
                }
                if ( in_array( strtolower( $attr ), array( 'data-href', 'data-url', 'data-link', 'data-target-url' ), true ) && ! preg_match( '~^(?:https?://|/|\.{1,2}/)~i', $url ) ) return $matches[0];
                if ( str_ends_with( strtolower( $attr ), 'srcset' ) ) {
                    $parts = class_exists( '\\SiteMirrorWP\\Exporter' ) ? array_map( static fn( $pair ) => trim( implode( ' ', $pair ) ), \SiteMirrorWP\Exporter::srcset( $url ) ) : explode( ',', $url );
                    $new_parts = array();
                    foreach ( $parts as $part ) {
                        $part = trim( $part );
                        $sub_parts = preg_split( '/\s+/', $part );
                        if ( ! empty( $sub_parts[0] ) ) {
                            $sub_parts[0] = $self->resolve_url( $sub_parts[0], $html_file_subpath, $extracted_url, $file_mapping, $dir_path );
                        }
                        $new_parts[] = implode( ' ', $sub_parts );
                    }
                    return $attr . '=' . $quote . implode( ', ', $new_parts ) . $quote;
                }
                $resolved_url = $self->resolve_url( $url, $html_file_subpath, $extracted_url, $file_mapping, $dir_path );
                return $attr . '=' . $quote . $resolved_url . $quote;
            },
            $content
        );

        // Social preview images are addresses too, but sit in "content".
        $content = preg_replace_callback(
            '#(<meta\b[^>]*\b(?:property|name)\s*=\s*["\'](?:og:image|twitter:image)["\'][^>]*\bcontent\s*=\s*)(["\'])(.*?)\2#is',
            function ( $m ) use ( $html_file_subpath, $extracted_url, $file_mapping, $dir_path, $self ) {
                return $m[1] . $m[2] . $self->resolve_url( $m[3], $html_file_subpath, $extracted_url, $file_mapping, $dir_path ) . $m[2];
            },
            $content
        );

        // 2. Inline style attributes containing url(...)
        $content = preg_replace_callback(
            '/style\s*=\s*(["\'])(.*?)\1/is',
            function ( $matches ) use ( $html_file_subpath, $extracted_url, $file_mapping, $dir_path, $self ) {
                $quote  = $matches[1];
                $style  = html_entity_decode( $matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $rewritten = preg_replace_callback(
                    '/url\(\s*(["\']?)(.*?)\1\s*\)/is',
                    function ( $m ) use ( $html_file_subpath, $extracted_url, $file_mapping, $dir_path, $self ) {
                        $uquote = $m[1];
                        $uurl   = trim( $m[2] );
                        if ( $uurl === '' || strpos( $uurl, 'data:' ) === 0 || strpos( $uurl, 'blob:' ) === 0 ) { return $m[0]; }
                        $resolved = $self->resolve_url( $uurl, $html_file_subpath, $extracted_url, $file_mapping, $dir_path );
                        return 'url(' . $uquote . $resolved . $uquote . ')';
                    },
                    $style
                );
                return 'style=' . $quote . esc_attr( $rewritten ) . $quote;
            },
            $content
        );

        // 3. Raw CSS url(...) declarations inside <style> blocks
        $content = preg_replace_callback(
            '/url\(\s*(["\']?)(.*?)\1\s*\)/is',
            function ( $matches ) use ( $html_file_subpath, $extracted_url, $file_mapping, $dir_path, $self ) {
                $quote = $matches[1];
                $url   = trim( $matches[2] );
                if ( $url === '' || str_starts_with( $url, '&quot;' ) || str_starts_with( $url, '&#039;' ) || strpos( $url, 'data:' ) === 0 || strpos( $url, 'blob:' ) === 0 ) {
                    return $matches[0];
                }
                $resolved = $self->resolve_url( $url, $html_file_subpath, $extracted_url, $file_mapping, $dir_path );
                return 'url(' . $quote . $resolved . $quote . ')';
            },
            $content
        );

        // 4. CSS @import declarations
        $content = preg_replace_callback(
            '/@import\s+(["\'])(.*?)\1/is',
            function ( $matches ) use ( $html_file_subpath, $extracted_url, $file_mapping, $dir_path, $self ) {
                $quote = $matches[1];
                $url   = trim( $matches[2] );
                if ( $url === '' ) {
                    return $matches[0];
                }
                $resolved = $self->resolve_url( $url, $html_file_subpath, $extracted_url, $file_mapping, $dir_path );
                return '@import ' . $quote . $resolved . $quote;
            },
            $content
        );

        return $content;
    }

    private function resolve_url( $url, $html_file_subpath, $extracted_url, $file_mapping, $dir_path = '' ) {
        $url = trim( $url );
        if ( $url === '' || $url === '#' ) {
            return $url;
        }
        if ( preg_match( '#^(data:|blob:|javascript:|mailto:|tel:)#i', $url ) ) {
            return $url;
        }
        if ( strpos( $url, '//' ) === 0 ) {
            $url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
        }

        $parsed = wp_parse_url( $url );
        if ( $parsed === false ) {
            return $url;
        }

        $scheme   = isset( $parsed['scheme'] ) ? $parsed['scheme'] : '';
        $host     = isset( $parsed['host'] ) ? $parsed['host'] : '';
        $path     = isset( $parsed['path'] ) ? $parsed['path'] : '';
        $query    = isset( $parsed['query'] ) ? '?' . $parsed['query'] : '';
        $fragment = isset( $parsed['fragment'] ) ? '#' . $parsed['fragment'] : '';

        if ( empty( $path ) ) {
            return $url;
        }

        // Handle Next.js Image Optimizer URLs (e.g. /_next/image?url=%2Fassets%2Fhero.png&w=1200&q=75)
        if ( strpos( $path, '_next/image' ) !== false && ! empty( $query ) ) {
            parse_str( ltrim( $query, '?' ), $query_args );
            if ( ! empty( $query_args['url'] ) ) {
                $raw_target = urldecode( $query_args['url'] );
                return $this->resolve_url( $raw_target, $html_file_subpath, $extracted_url, $file_mapping, $dir_path );
            }
        }

        $extracted_url = trailingslashit( set_url_scheme( $extracted_url, is_ssl() ? 'https' : 'http' ) );
        $ext           = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

        // Path identity comes first. Every subdirectory can have an index.html.
        if ( empty( $scheme ) && empty( $host ) && ! $this->is_asset_filename( basename( $path ) ) ) {
            $resolved = trim( $this->normalize_relative_path( $html_file_subpath, $path ), '/' );
            $decoded = rawurldecode( $resolved );
            $prefix = $decoded === '' ? '' : $decoded . '/';
            $candidates = array_unique( array( $resolved, $decoded, $prefix . 'index.html', $prefix . 'index.htm' ) );
            foreach ( $candidates as $candidate ) {
                if ( empty( $file_mapping[ $candidate ] ) ) continue;
                $target = $this->sm_source_files[ $candidate ] ?? get_permalink( $file_mapping[ $candidate ] );
                if ( ! $target ) continue;
                return $target . ( $query && str_contains( $target, '?' ) ? '&' . substr( $query, 1 ) : $query ) . $fragment;
            }
            // A unique, non-index legacy filename may have moved within an older ZIP.
            if ( in_array( $ext, array( 'html', 'htm' ), true ) && ! preg_match( '~^index\.html?$~i', basename( $path ) ) && empty( $this->sm_source_files ) ) {
                $matches = array();
                foreach ( $file_mapping as $file => $pid ) {
                    if ( strcasecmp( basename( $file ), basename( $path ) ) === 0 ) $matches[ $pid ] = true;
                }
                if ( count( $matches ) === 1 ) return get_permalink( array_key_first( $matches ) ) . $query . $fragment;
            }
        }
        if ( $host && ( ! empty( $this->sm_source_files ) || strtolower( $host ) !== strtolower( (string) wp_parse_url( $extracted_url, PHP_URL_HOST ) ) ) ) return $url;

        // 3. Static asset handling (images, CSS, JS, fonts, framework bundles Next.js / Nuxt / Vite / Webflow / SVGs)
        if ( ! empty( $dir_path ) ) {
            $local_relative = $this->find_local_asset_path( $dir_path, $path, $html_file_subpath );
            if ( $local_relative ) {
                return $this->make_public_asset_url( $extracted_url, $local_relative ) . $query . $fragment;
            }
        }

        if ( empty( $scheme ) && empty( $host ) ) {
            $resolved_path = $this->normalize_relative_path( $html_file_subpath, $path );
            return $this->make_public_asset_url( $extracted_url, $resolved_path ) . $query . $fragment;
        }

        return set_url_scheme( $url, is_ssl() ? 'https' : 'http' );
    }

    private function make_public_asset_url( $extracted_url, $relative_path ) {
        return trailingslashit( $extracted_url ) . ltrim( str_replace( '\\', '/', $relative_path ), '/' );
    }

    private function find_local_asset_path( $dir_path, $path, $context_subpath ) {
        $dir_path = trailingslashit( $dir_path );
        $candidates = array();

        $candidates[] = $this->normalize_relative_path( $context_subpath, $path );
        $candidates[] = ltrim( str_replace( '\\', '/', $path ), '/' );

        // Strip leading common framework roots from path
        $clean_p = ltrim( str_replace( '\\', '/', $path ), '/' );
        $candidates[] = $clean_p;

        // Check common asset subfolders across any tech stack
        $subfolders = array(
            'assets/', '_next/', '_nuxt/', '_astro/', 'static/', 'public/', 'images/', 'img/',
            'css/', 'js/', 'fonts/', 'media/', 'build/', 'dist/', 'lovable-uploads/'
        );
        foreach ( $subfolders as $sub ) {
            $candidates[] = $sub . $clean_p;
            $candidates[] = $sub . basename( $clean_p );
        }

        foreach ( array_unique( array_filter( $candidates ) ) as $candidate ) {
            if ( is_file( $dir_path . $candidate ) ) {
                return $candidate;
            }
        }

        // Search parent directory if active dir is a subfolder (e.g. out/ or dist/)
        $parent_dir = dirname( rtrim( $dir_path, '/\\' ) );
        if ( ! empty( $parent_dir ) && is_dir( $parent_dir ) && $parent_dir !== $dir_path ) {
            foreach ( array_unique( array_filter( $candidates ) ) as $candidate ) {
                if ( is_file( trailingslashit( $parent_dir ) . $candidate ) ) {
                    return $candidate;
                }
            }
        }

        $basename = basename( $path );
        if ( ! empty( $basename ) && $this->is_asset_filename( $basename ) ) {
            return $this->find_file_by_basename( $dir_path, $basename );
        }

        return '';
    }

    public function is_image_filename( $filename ) {
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        $image_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'ico', 'bmp' );
        return in_array( $ext, $image_exts, true );
    }

    public function is_asset_filename( $filename ) {
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        $asset_exts = array(
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'ico', 'bmp',
            'woff', 'woff2', 'ttf', 'eot', 'otf',
            'mp4', 'webm', 'ogv', 'mp3', 'wav', 'ogg',
            'css', 'js', 'mjs', 'json', 'map', 'wasm'
        );
        return in_array( $ext, $asset_exts, true );
    }

    private function find_file_by_basename( $dir_path, $basename ) {
        $dir_path = trailingslashit( $dir_path );

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( ! $file->isFile() ) {
                    continue;
                }
                if ( strcasecmp( $file->getFilename(), $basename ) !== 0 ) {
                    continue;
                }
                if ( ! $this->is_asset_filename( $file->getFilename() ) ) {
                    continue;
                }
                $relative = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir_path ) ) ), '/' );
                return $relative;
            }
        } catch ( Exception $e ) {}

        return '';
    }

    private function rewrite_css_files( $dir_path, $extracted_url ) {
        $css_files = $this->find_files_by_extension( $dir_path, 'css' );
        foreach ( $css_files as $relative_css_path ) {
            $absolute = trailingslashit( $dir_path ) . $relative_css_path;
            $content  = file_get_contents( $absolute );
            if ( $content === false ) {
                continue;
            }
            $rewritten = $this->rewrite_urls( $content, $relative_css_path, $extracted_url, array(), $dir_path );
            if ( $rewritten !== $content ) {
                file_put_contents( $absolute, $rewritten );
            }
        }
    }

    /**
     * Relative addresses written as strings in JavaScript: "assets/x.jpg"
     * points into the uploaded folder and "about.html" at the imported page.
     * Only quoted strings that start with a folder that really exists, or name
     * a page that really was imported, are touched.
     */
    private function rewrite_script_paths( $code, $dir_path, $extracted_url, $file_mapping ) {
        static $folders = array();
        if ( ! isset( $folders[ $dir_path ] ) ) {
            $found = array();
            foreach ( (array) glob( trailingslashit( $dir_path ) . '*', GLOB_ONLYDIR ) as $folder ) {
                $found[] = preg_quote( basename( $folder ), '~' );
            }
            $folders[ $dir_path ] = implode( '|', $found );
        }
        if ( $folders[ $dir_path ] !== '' ) {
            $base = trailingslashit( $extracted_url );
            $out  = preg_replace_callback(
                '~(["\'`])(?:\./|/)?((?:' . $folders[ $dir_path ] . ')/(?=[\w$.-]))~',
                static function ( $m ) use ( $base ) { return $m[1] . $base . $m[2]; },
                $code
            );
            // A lone regular-expression or path fragment must not be doubled or broken.
            $code = null === $out ? $code : $out;
        }
        $out = preg_replace_callback(
            '~(["\'])(?:\./|/)?([\w./-]+\.html?)((?:#[\w/-]*)?)\1~i',
            static function ( $m ) use ( $file_mapping ) {
                if ( empty( $file_mapping[ $m[2] ] ) ) return $m[0];
                $link = get_permalink( $file_mapping[ $m[2] ] );
                return $link ? $m[1] . $link . $m[3] . $m[1] : $m[0];
            },
            $code
        );
        return null === $out ? $code : $out;
    }

    private function rewrite_inline_scripts( $html, $dir_path, $extracted_url, $file_mapping ) {
        $out = preg_replace_callback(
            '#(<script\b([^>]*)>)(.*?)(</script\s*>)#is',
            function ( $m ) use ( $dir_path, $extracted_url, $file_mapping ) {
                if ( '' === trim( $m[3] ) || preg_match( '#\bsrc\s*=|json|template|importmap#i', $m[2] ) ) return $m[0];
                return $m[1] . $this->rewrite_script_paths( $m[3], $dir_path, $extracted_url, $file_mapping ) . $m[4];
            },
            $html
        );
        return null === $out ? $html : $out;
    }

    private function find_files_by_extension( $dir_path, $extension ) {
        $files    = array();
        $dir_path = trailingslashit( $dir_path );

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( ! $file->isFile() ) {
                    continue;
                }
                if ( strtolower( $file->getExtension() ) !== strtolower( $extension ) ) {
                    continue;
                }
                $relative = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir_path ) ) ), '/' );
                $files[]  = $relative;
            }
        } catch ( Exception $e ) {}

        return $files;
    }

    private function normalize_relative_path( $current_file_subpath, $relative_path ) {
        if ( strpos( $relative_path, '/' ) === 0 ) {
            return ltrim( $relative_path, '/' );
        }
        $dir = dirname( $current_file_subpath );
        if ( $dir === '.' || $dir === '/' ) { $dir = ''; }
        $combined = $dir ? $dir . '/' . $relative_path : $relative_path;
        $parts = explode( '/', $combined );
        $stack = array();
        foreach ( $parts as $part ) {
            if ( $part === '' || $part === '.' ) { continue; }
            if ( $part === '..' ) { array_pop( $stack ); }
            else { $stack[] = $part; }
        }
        return implode( '/', $stack );
    }

    private function match_page_to_category( $page_filename, $menu_items ) {
        $categories = array();
        foreach ( $menu_items as $item ) {
            $cat = '';
            if ( isset( $item['category'] ) && ! empty( $item['category'] ) ) {
                $cat = strtolower( sanitize_title( $item['category'] ) );
            } elseif ( isset( $item['type'] ) && ! empty( $item['type'] ) ) {
                $cat = strtolower( sanitize_title( $item['type'] ) );
            }
            if ( ! empty( $cat ) ) {
                $categories[] = $cat;
            }
        }
        $categories = array_unique( $categories );
        foreach ( $categories as $cat ) {
            if ( strpos( $page_filename, $cat ) !== false || $page_filename === $cat ) {
                return strtolower( $cat );
            }
        }
        return '';
    }

    private function strip_dynamic_menu_containers( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        libxml_use_internal_errors( true );
        $doc = new DOMDocument();
        $doc->loadHTML(
            mb_convert_encoding( '<html><body>' . $html . '</body></html>', 'HTML-ENTITIES', 'UTF-8' ),
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR
        );
        libxml_clear_errors();

        $body = $doc->getElementsByTagName( 'body' )->item( 0 );
        if ( ! $body ) {
            return $html;
        }

        $menu_keywords = array(
            'menu-grid', 'menu-items', 'menu-container', 'menu-list',
            'menu-body', 'menu-wrapper', 'menu-output', 'menu-cards',
            'menu-area', 'menu-content', 'menu-display', 'menu-section',
            'food-grid', 'food-items', 'food-list', 'food-container',
            'product-grid', 'product-items', 'product-list',
            'filter-buttons', 'filter-container', 'filter-bar',
            'category-filter', 'menu-filter',
        );

        $to_remove = array();
        $all_elements = $body->getElementsByTagName( '*' );

        for ( $i = 0; $i < $all_elements->length; $i++ ) {
            $el = $all_elements->item( $i );
            $el_id = strtolower( trim( $el->getAttribute( 'id' ) ) );
            $el_class = strtolower( ' ' . trim( $el->getAttribute( 'class' ) ) . ' ' );

            $should_remove = false;
            foreach ( $menu_keywords as $keyword ) {
                if ( $el_id === $keyword || $el_id === str_replace( '-', '', $keyword ) ) {
                    $should_remove = true;
                    break;
                }
                if ( strpos( $el_class, ' ' . $keyword . ' ' ) !== false ) {
                    $should_remove = true;
                    break;
                }
            }

            if ( $el->hasAttribute( 'data-filter' ) ) {
                $should_remove = true;
            }

            if ( $should_remove ) {
                $to_remove[] = $el;
            }
        }

        foreach ( $to_remove as $el ) {
            if ( $el->parentNode ) {
                try {
                    $el->parentNode->removeChild( $el );
                } catch ( Exception $e ) {}
            }
        }

        $cleaned = '';
        foreach ( $body->childNodes as $child ) {
            $cleaned .= $doc->saveHTML( $child );
        }

        return trim( $cleaned );
    }

    private function strip_menu_scripts( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        $html = preg_replace(
            '/<script[^>]*\bsrc\s*=\s*(["\'])[^"\']*(?:menu-data|app\.js|menu\.js|data\.js|filter\.js)[^"\']*\1[^>]*>\s*<\/script>/is',
            '',
            $html
        );

        $html = preg_replace(
            '/<script(?![^>]*\bsrc\b)[^>]*>[\s\S]*?(?:menuItems|menuData|menu_items|menu_data|initMenu|loadMenu|renderMenu|fetchMenu|displayMenu)[\s\S]*?<\/script>/is',
            '',
            $html
        );

        $html = preg_replace(
            '/<(?:p|div|span|h[1-6])[^>]*>\s*(?:No\s+(?:menu\s+)?items?\s+found|Menu\s+is\s+empty|No\s+results?\s+found|Nothing\s+found|No\s+matching\s+items?)\s*<\/(?:p|div|span|h[1-6])>/is',
            '',
            $html
        );

        return $html;
    }

    private function strip_breakfast_scripts( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        return preg_replace(
            '/<script[^>]*>.*?(breakfast|openTime|closeTime|STARTS FROM|CLOSES|NaN:NaN|sNaN).*?<\/script>/is',
            '',
            $html
        );
    }

    public function convert_breakfast_hours( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        $static_breakfast_html = '<!-- Breakfast Hours Section -->' . "\n" .
'<div class="breakfast-hours-container">' . "\n" .
'    <div class="hours-card">' . "\n" .
'        <span class="days-badge">7 Days</span>' . "\n" .
'        <span class="label">STARTS FROM</span>' . "\n" .
'        <span class="time-display">6:30 AM</span>' . "\n" .
'    </div>' . "\n" .
'    <div class="hours-card">' . "\n" .
'        <span class="label">CLOSES AT</span>' . "\n" .
'        <span class="time-display">10:30 AM</span>' . "\n" .
'    </div>' . "\n" .
'</div>';

        // 1. Strip any JavaScript execution logic related to breakfast hours calculation or time formatting
        $html = $this->strip_breakfast_scripts( $html );

        // 2. Patterns to identify breakfast hours containers
        $patterns = array(
            '/<(div|section|article|aside)\b[^>]*(?:class|id)=["\'][^"\']*(?:breakfast-hours|breakfast_hours|breakfast)[^"\']*["\'][^>]*>.*?<\/\1>/is',
            '/<(div|section|article|aside)\b[^>]*>.*?(?:NaN:NaN|sNaN|STARTS FROM|CLOSES AT).*?<\/\1>/is',
        );

        $replaced = false;
        foreach ( $patterns as $pattern ) {
            if ( preg_match( $pattern, $html ) ) {
                $html = preg_replace( $pattern, $static_breakfast_html, $html, 1 );
                $replaced = true;
                break;
            }
        }

        // Fallback: If corrupted text/elements exist without a matched main container
        if ( ! $replaced && ( strpos( $html, 'NaN:NaN' ) !== false || strpos( $html, 'sNaN' ) !== false || strpos( $html, 'breakfast-hours' ) !== false ) ) {
            $html = preg_replace( '/<[^>]+class=["\'][^"\']*breakfast[^"\']*["\'][^>]*>.*?<\/[^>]+>/is', $static_breakfast_html, $html );
        }

        return $html;
    }

    public function strip_nextjs_payloads( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        // 1. Next.js JSON Data payload & manifests
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_DATA__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_FONT_MANIFEST["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_PAGE__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_ROUTER_DATA__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_PREVIEW_DATA__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );

        // 2. Next.js Static Chunk scripts & hydration scripts
        $html = preg_replace( '/<script\b[^>]*\bsrc=["\'][^"\']*\/_next\/static\/[^"\']*["\'][^>]*>\s*<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bdata-nscript[^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bnomodule(?:=["\'][^"\']*["\'])?[^>]*>[\s\S]*?<\/script>/is', '', $html );

        // 3. Next.js & React link preloads for scripts & chunks
        $html = preg_replace( '/<link\b[^>]*(?:rel=["\'](?:preload|modulepreload|prefetch)["\'][^>]*as=["\']script["\']|as=["\']script["\'][^>]*rel=["\'](?:preload|modulepreload|prefetch)["\'])[^>]*>/is', '', $html );
        $html = preg_replace( '/<link\b[^>]*\bhref=["\'][^"\']*\/_next\/static\/chunks\/[^"\']*["\'][^>]*>/is', '', $html );
        $html = preg_replace( '/<link\b[^>]*\bdata-next-font[^>]*>/is', '', $html );

        // 4. Next.js Route Announcers, Build Watchers, and React Portal artifacts
        $html = preg_replace( '/<next-route-announcer\b[^>]*>[\s\S]*?<\/next-route-announcer>/is', '', $html );
        $html = preg_replace( '/<div\b[^>]*\bid=["\'](?:__next-build-watcher|__next-prerender-indicator)["\'][^>]*>[\s\S]*?<\/div>/is', '', $html );
        $html = preg_replace( '/<div\b[^>]*\bid=["\']headlessui-portal-root["\'][^>]*>\s*<\/div>/is', '', $html );
        $html = preg_replace( '/<template\b[^>]*\bid=["\']__next_error__["\'][^>]*>[\s\S]*?<\/template>/is', '', $html );
        $html = preg_replace( '/<template\b[^>]*\bdata-dgst[^>]*>[\s\S]*?<\/template>/is', '', $html );

        // 5. React SSR comment markers
        $html = preg_replace( '/<!--(?:\$|\/\$|\$\?|\/|\$!|\s*react-mount-point-unstable\s*)-->/is', '', $html );

        return $html;
    }

    /**
     * v6.12.0: download a page's images / video / audio into the local Media
     * Library and repoint the HTML at the local copies, so the imported page
     * keeps working even if the source site goes offline or deletes them.
     *
     * Runs on already-absolute URLs (after rewrite_urls()). Anything that
     * cannot be downloaded (blocked host, timeout, too big, wrong type) is
     * left pointing at the source URL, so the import never fails because of
     * one bad asset.
     *
     * @param string $head_content Head HTML, by reference.
     * @param string $body_content Body HTML, by reference.
     * @param int    $time_budget  Max seconds to spend downloading (rest stays hotlinked).
     * @return array array( 'downloaded' => int, 'failed' => int )
     */
    public function download_import_media( &$head_content, &$body_content, $time_budget = 40 ) {
        $stats = array( 'downloaded' => 0, 'failed' => 0 );

        $raw_urls = $this->collect_import_media_urls( $head_content );
        $raw_urls = array_merge( $raw_urls, $this->collect_import_media_urls( $body_content ) );
        if ( empty( $raw_urls ) ) {
            return $stats;
        }

        $home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        $seen      = array();
        $map       = array(); // raw HTML string => local attachment URL
        $started   = microtime( true );

        foreach ( $raw_urls as $raw ) {
            if ( isset( $seen[ $raw ] ) ) {
                continue;
            }
            $seen[ $raw ] = true;

            // Safety caps: at most 30 files and a time budget, so one import can
            // never blow the AJAX request's time budget. Leftovers stay hotlinked.
            if ( count( $map ) >= 30 || ( microtime( true ) - $started ) > $time_budget ) {
                break;
            }

            $download_url = trim( html_entity_decode( (string) $raw, ENT_QUOTES, 'UTF-8' ) );
            if ( ! preg_match( '#^https?://#i', $download_url ) ) {
                continue;
            }
            // Already on this site - nothing to download.
            if ( strtolower( (string) wp_parse_url( $download_url, PHP_URL_HOST ) ) === $home_host ) {
                continue;
            }
            // Only real media files. URLs with a non-media extension are skipped
            // outright; extensionless URLs (e.g. picsum.photos/seed/x/800/600)
            // still go through - the content-type check in the downloader
            // rejects anything that is not image/video/audio.
            $ext = strtolower( pathinfo( (string) wp_parse_url( $download_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
            if ( '' !== $ext && ! in_array( $ext, array(
                'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'svg',
                'bmp', 'ico', 'tif', 'tiff',
                'mp4', 'm4v', 'webm', 'ogv', 'mov',
                'mp3', 'wav', 'ogg', 'oga', 'm4a', 'aac', 'flac',
            ), true ) ) {
                continue;
            }

            $local = $this->sideload_import_media_url( $download_url );
            if ( false === $local ) {
                $stats['failed']++;
                continue;
            }
            $map[ $raw ] = $local;
            $stats['downloaded']++;
        }

        if ( empty( $map ) ) {
            return $stats;
        }

        // Longest first, so a short URL never corrupts a longer one that
        // starts with it (e.g. "a.jpg" inside "a.jpg?x=1").
        uksort( $map, function( $a, $b ) {
            return strlen( $b ) - strlen( $a );
        } );

        // v7.0.7: protect <style> blocks from blind str_replace. A raw
        // str_replace can corrupt CSS escape sequences (e.g. Tailwind's
        // .bg-\[\#0f172a\] loses its backslashes, invalidating the rule and
        // breaking footer/section styling). Style blocks are extracted,
        // the replacement runs on the rest, then URLs inside url(...) are
        // replaced surgically within each style block.
        $style_blocks = array();
        $head_protected = preg_replace_callback(
            '/<style\b[^>]*>.*?<\/style>/is',
            function( $m ) use ( &$style_blocks ) {
                $placeholder = "\x00AIS_STYLE_" . count( $style_blocks ) . "\x00";
                $style_blocks[ $placeholder ] = $m[0];
                return $placeholder;
            },
            $head_content
        );
        if ( null === $head_protected ) {
            $head_protected = $head_content;
            $style_blocks = array();
        }

        foreach ( $map as $raw => $local ) {
            $head_protected = str_replace( $raw, $local, $head_protected );
            $body_content = str_replace( $raw, $local, $body_content );
        }

        // Restore style blocks, replacing only url(...) occurrences.
        foreach ( $style_blocks as $placeholder => $style_tag ) {
            $restored = $style_tag;
            foreach ( $map as $raw => $local ) {
                $restored = preg_replace_callback(
                    '/url\(\s*([\"\']?)' . preg_quote( $raw, '/' ) . '\1\s*\)/i',
                    function( $m ) use ( $local ) {
                        return 'url(' . $m[1] . $local . $m[1] . ')';
                    },
                    $restored
                );
                if ( null === $restored ) {
                    break;
                }
            }
            if ( null !== $restored ) {
                $head_protected = str_replace( $placeholder, $restored, $head_protected );
            } else {
                // On regex failure, restore the original block untouched.
                $head_protected = str_replace( $placeholder, $style_tag, $head_protected );
            }
        }
        $head_content = $head_protected;

        return $stats;
    }

    /**
     * v6.12.0: collect every media URL out of an HTML chunk, exactly as it
     * appears in the markup (entity-encoded or not).
     *
     * @param string $html
     * @return array Raw URL strings.
     */
    private function collect_import_media_urls( $html ) {
        $urls = array();

        // <img|source|video|audio|track|embed|input src="..."> and <video poster="...">
        if ( preg_match_all( '/<(?:img|source|video|audio|track|embed|input)\b[^<>]*?\b(?:src|poster)\s*=\s*(["\'])(.*?)\1/is', $html, $m ) ) {
            foreach ( $m[2] as $u ) {
                $urls[] = $u;
            }
        }

        // srcset="url 300w, url2 600w" - take the URL part of each candidate.
        if ( preg_match_all( '/\bsrcset\s*=\s*(["\'])(.*?)\1/is', $html, $m ) ) {
            foreach ( $m[2] as $set ) {
                foreach ( explode( ',', $set ) as $candidate ) {
                    $parts = preg_split( '/\s+/', trim( $candidate ) );
                    if ( ! empty( $parts[0] ) ) {
                        $urls[] = $parts[0];
                    }
                }
            }
        }

        // <link rel="icon|apple-touch-icon|mask-icon" href="...">
        if ( preg_match_all( '/<link\b[^<>]*>/is', $html, $m ) ) {
            foreach ( $m[0] as $tag ) {
                if ( ! preg_match( '/\brel\s*=\s*(["\'])[^"\']*icon[^"\']*\1/is', $tag ) ) {
                    continue;
                }
                if ( preg_match( '/\bhref\s*=\s*(["\'])(.*?)\1/is', $tag, $hm ) ) {
                    $urls[] = $hm[2];
                }
            }
        }

        // CSS url(...) in <style> blocks and style attributes (backgrounds etc.)
        if ( preg_match_all( '/url\(\s*(["\']?)([^"\'()]*?)\1\s*\)/is', $html, $m ) ) {
            foreach ( $m[2] as $u ) {
                $u = trim( $u );
                if ( '' !== $u ) {
                    $urls[] = $u;
                }
            }
        }

        // Drop empties, fragments and data:/blob:/javascript: URLs.
        return array_values( array_unique( array_filter( $urls, function( $u ) {
            $u = trim( (string) $u );
            if ( '' === $u || '#' === $u[0] ) {
                return false;
            }
            return ! preg_match( '#^(data|blob|javascript):#i', $u );
        } ) ) );
    }

    /**
     * v6.12.0: download one remote file into the Media Library.
     *
     * Uses wp_safe_remote_get (refuses non-http(s) URLs and private IPs),
     * verifies the payload really is image/video/audio, and lets
     * media_handle_sideload() do the file-type validation + attachment.
     *
     * @param string $url Absolute http(s) URL.
     * @return string|false Local attachment URL, or false on any failure.
     */
    private function sideload_import_media_url( $url ) {
        if ( ! function_exists( 'media_handle_sideload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }
        if ( ! function_exists( 'wp_tempnam' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! function_exists( 'wp_read_image_metadata' ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $response = wp_safe_remote_get( $url, array(
            'timeout'     => 15,
            'redirection' => 3,
            'sslverify'  => true,
            'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'headers'     => array( 'Accept' => 'image/*,video/*,audio/*,*/*;q=0.8' ),
        ) );
        if ( is_wp_error( $response ) ) {
            return false;
        }
        if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return false;
        }
        // The payload must actually be image / video / audio.
        $content_type = strtolower( trim( (string) strtok( (string) wp_remote_retrieve_header( $response, 'content-type' ), ';' ) ) );
        if ( '' === $content_type || ! preg_match( '#^(image|video|audio)/#', $content_type ) ) {
            return false;
        }
        $body = wp_remote_retrieve_body( $response );
        unset( $response );
        if ( '' === $body || strlen( $body ) > 8 * 1048576 ) {
            return false;
        }

        $tmp = wp_tempnam( 'ais-import-media' );
        if ( ! $tmp || false === file_put_contents( $tmp, $body ) ) {
            if ( $tmp ) {
                @unlink( $tmp );
            }
            return false;
        }
        unset( $body );

        $name = sanitize_file_name( urldecode( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
        if ( '' === $name ) {
            $name = 'imported-media';
        }
        // WordPress rejects extensionless uploads, and many image URLs carry
        // no extension (e.g. picsum.photos/seed/x/800/600 ends in "/600").
        // Derive one from the already-verified content-type so the sideload
        // is accepted. Without this, every such file silently fails.
        if ( '' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
            $mime_to_ext = array(
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif',
                'image/webp' => 'webp', 'image/avif' => 'avif', 'image/bmp' => 'bmp',
                'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico',
                'image/tiff' => 'tif', 'image/svg+xml' => 'svg',
                'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/ogg' => 'ogv',
                'video/quicktime' => 'mov',
                'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav',
                'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac',
                'audio/flac' => 'flac',
            );
            if ( isset( $mime_to_ext[ $content_type ] ) ) {
                $name .= '.' . $mime_to_ext[ $content_type ];
            }
        }

        $attachment_id = media_handle_sideload(
            array( 'name' => $name, 'tmp_name' => $tmp ),
            0
        );
        // media_handle_sideload() moves the temp file on success; on failure
        // it can leave it behind.
        if ( file_exists( $tmp ) ) {
            @unlink( $tmp );
        }
        if ( is_wp_error( $attachment_id ) ) {
            return false;
        }

        $local_url = wp_get_attachment_url( $attachment_id );
        return $local_url ? $local_url : false;
    }

    /**
     * Convert an extracted ZIP directory or HTML file into native Gutenberg block content ready for wp_insert_post().
     *
     * @param string $dir_path
     * @param array $options
     * @return array
     */
    public function process_zip_to_gutenberg_blocks( $dir_path, $options = array() ) {
        if ( class_exists( 'AI_Site_Importer_Block_Parser' ) ) {
            $block_parser = new AI_Site_Importer_Block_Parser( $options );
            return $block_parser->process_directory_to_blocks( $dir_path, $options );
        }
        return array();
    }
}
