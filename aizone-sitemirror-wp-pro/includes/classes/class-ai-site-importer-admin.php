<?php
/* ==========================================================================
   CLASS: AI_Site_Importer_Admin (merged menu – ZIP + Gutenberg tabs)
   ========================================================================== */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Admin {
    private $page_hook;

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_init', array( $this, 'handle_zip_upload' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor_assets' ) );
        add_action( 'wp_ajax_ai_site_importer_delete_import', array( $this, 'ajax_delete_import' ) );
        add_action( 'wp_ajax_ai_site_importer_import_url', array( $this, 'ajax_import_url' ) );
        add_action( 'wp_ajax_ai_site_importer_discover_site', array( $this, 'ajax_discover_site' ) );
        add_action( 'wp_ajax_ai_site_importer_import_site_pages', array( $this, 'ajax_import_site_pages' ) );
        add_action( 'wp_ajax_ai_site_importer_save_page', array( $this, 'ajax_save_page' ) );
        add_action( 'wp_ajax_ai_site_importer_purge_cache', array( $this, 'ajax_purge_cache' ) );
        add_action( 'wp_ajax_ai_site_importer_sync_images', array( $this, 'ajax_sync_images' ) );
        add_action( 'wp_ajax_ai_site_importer_toggle_responsive', array( $this, 'ajax_toggle_responsive' ) );
        add_action( 'wp_ajax_ai_site_importer_toggle_responsive_bulk', array( $this, 'ajax_toggle_responsive_bulk' ) );
        add_action( 'wp_ajax_ai_site_importer_upload_chunk', array( $this, 'ajax_upload_chunk' ) );
        add_action( 'wp_ajax_ai_site_importer_finalize_upload', array( $this, 'ajax_finalize_chunked_upload' ) );
        add_action( 'wp_ajax_ai_site_importer_save_global_styles', array( $this, 'ajax_save_global_styles' ) );
        add_action( 'wp_ajax_ai_site_importer_media_report', array( $this, 'ajax_media_report' ) );
        add_action( 'wp_ajax_ai_site_importer_fix_media', array( $this, 'ajax_fix_media' ) );
        add_action( 'wp_ajax_ai_site_importer_build_parts', array( $this, 'ajax_build_parts' ) );
        add_action( 'wp_ajax_ai_site_importer_detach_parts', array( $this, 'ajax_detach_parts' ) );
        add_action( 'wp_ajax_ai_site_importer_parts_repair_sessions', array( $this, 'ajax_parts_repair_sessions' ) );
        add_action( 'wp_ajax_ai_site_importer_parts_reset_linkage', array( $this, 'ajax_parts_reset_linkage' ) );
        add_action( 'wp_ajax_ai_site_importer_parts_restore_previous', array( $this, 'ajax_parts_restore_previous' ) );
        add_action( 'wp_ajax_ai_site_importer_repair_icons', array( $this, 'ajax_repair_icons' ) );
        add_action( 'wp_ajax_ai_site_importer_save_design', array( $this, 'ajax_save_design' ) );
        add_action( 'wp_ajax_ai_site_importer_get_designs', array( $this, 'ajax_get_designs' ) );
        add_action( 'wp_ajax_ai_site_importer_delete_design', array( $this, 'ajax_delete_design' ) );
        add_action( 'admin_init', array( $this, 'handle_blog_save' ) );
        add_action( 'admin_init', array( $this, 'handle_create_page_from_code' ) );
        add_action( 'admin_init', array( $this, 'handle_single_file_import' ) );
        add_action( 'admin_init', array( $this, 'handle_add_pages_upload' ) );
        add_action( 'admin_init', array( $this, 'handle_template_settings_save' ) );
        add_action( 'admin_init', array( $this, 'handle_popup_actions' ) );
        add_action( 'admin_init', array( $this, 'handle_repair_heads' ) );
        add_action( 'admin_init', array( $this, 'handle_repair_asset_links' ) );
        add_action( 'admin_init', array( $this, 'handle_menu_actions' ) );
        add_action( 'admin_init', array( $this, 'handle_cache_settings' ) );

        // v6.7.0: section library, globals, version history and cloud.
        add_action( 'wp_ajax_ais_get_section', array( $this, 'ajax_get_section' ) );
        add_action( 'wp_ajax_ais_section_preview', array( $this, 'ajax_section_preview' ) );        add_action( 'wp_ajax_ais_list_globals', array( 'AI_Site_Importer_Globals', 'ajax_list' ) );
        add_action( 'wp_ajax_ais_get_global', array( 'AI_Site_Importer_Globals', 'ajax_get' ) );
        add_action( 'wp_ajax_ais_save_global', array( 'AI_Site_Importer_Globals', 'ajax_save' ) );
        add_action( 'wp_ajax_ais_delete_global', array( 'AI_Site_Importer_Globals', 'ajax_delete' ) );
        add_action( 'wp_ajax_ais_cloud_save_settings', array( 'AI_Site_Importer_Cloud', 'ajax_save_settings' ) );
        add_action( 'wp_ajax_ais_cloud_catalog', array( 'AI_Site_Importer_Cloud', 'ajax_catalog' ) );
        add_action( 'wp_ajax_ais_cloud_template', array( 'AI_Site_Importer_Cloud', 'ajax_get_template' ) );
        add_action( 'wp_ajax_ais_list_versions', array( 'AI_Site_Importer_History', 'ajax_list' ) );
        add_action( 'wp_ajax_ais_preview_version', array( 'AI_Site_Importer_History', 'ajax_preview' ) );
        add_action( 'wp_ajax_ais_restore_version', array( 'AI_Site_Importer_History', 'ajax_restore' ) );
    }

    /**
     * Creates a brand new page straight from pasted HTML.
     *
     * This is the "I generated a page with AI, put it into WordPress"
     * shortcut: the markup is stored exactly like an imported page, so it
     * renders through the same standalone renderer and opens in the visual
     * editor with everything (styling, code editing, responsive) available.
     */
    public function handle_create_page_from_code() {
        if ( ! isset( $_POST['ai_site_create_page_submit'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ai_site_create_page_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ai_site_create_page_nonce'] ) ), 'ai_site_create_page' ) ) {
            return;
        }

        $title = isset( $_POST['ais_new_page_title'] ) ? sanitize_text_field( wp_unslash( $_POST['ais_new_page_title'] ) ) : '';
        $slug  = isset( $_POST['ais_new_page_slug'] ) ? sanitize_title( wp_unslash( $_POST['ais_new_page_slug'] ) ) : '';
        $html  = isset( $_POST['ais_new_page_html'] ) ? wp_unslash( $_POST['ais_new_page_html'] ) : '';
        $css   = isset( $_POST['ais_new_page_css'] ) ? wp_unslash( $_POST['ais_new_page_css'] ) : '';
        $js    = isset( $_POST['ais_new_page_js'] ) ? wp_unslash( $_POST['ais_new_page_js'] ) : '';
        $style_source = isset( $_POST['ais_new_page_style_source'] ) ? absint( $_POST['ais_new_page_style_source'] ) : 0;
        $create_as = isset( $_POST['ais_new_page_type'] ) ? sanitize_key( wp_unslash( $_POST['ais_new_page_type'] ) ) : 'page';
        $slot      = isset( $_POST['ais_new_page_slot'] ) ? sanitize_key( wp_unslash( $_POST['ais_new_page_slot'] ) ) : '';
        if ( ! in_array( $create_as, array( 'page', 'post', 'popup' ), true ) ) {
            $create_as = 'page';
        }
        $as_post = ( 'post' === $create_as );

        // Uploading the file is the same thing as pasting its contents, and
        // far less error-prone for a page of any real size - so if a file is
        // there, it is what the user meant.
        $uploaded = $this->read_uploaded_markup( 'ais_new_page_file' );
        if ( is_wp_error( $uploaded ) ) {
            $this->set_admin_notice( 'error', $uploaded->get_error_message() );
            return;
        }
        if ( '' !== $uploaded ) {
            $html = $uploaded;
        }

        if ( '' === trim( $title ) ) {
            $this->set_admin_notice( 'error', __( 'Please give the new page a title.', 'ai-site-importer' ) );
            return;
        }
        // No code given: make an empty page and open it in the editor, where
        // components are added from the library. Nobody has to own HTML to
        // start a page.
        if ( '' === trim( $html ) && '' === trim( $css ) && '' === trim( $js ) && 'popup' !== $create_as && class_exists( 'AI_Site_Importer_Builder' ) ) {
            $with_frame = ! empty( $_POST['ais_new_page_frame'] ) && 'on' !== AI_Site_Importer_Chrome::mode();
            $blank_id   = AI_Site_Importer_Builder::create_page( $title, $slug, 'empty', get_bloginfo( 'name' ), $with_frame, 'draft' );
            if ( $blank_id ) {
                if ( $as_post ) {
                    wp_update_post( array( 'ID' => $blank_id, 'post_type' => 'post' ) );
                }
                wp_safe_redirect( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $blank_id ) );
                exit;
            }
            $this->set_admin_notice( 'error', __( 'Could not create the page.', 'ai-site-importer' ) );
            return;
        }
        if ( '' === trim( $html ) ) {
            $this->set_admin_notice( 'error', __( 'Paste the HTML for the popup, or upload an .html file.', 'ai-site-importer' ) );
            return;
        }

        // Same trust boundary as saving a page from the editor.
        if ( ! current_user_can( 'unfiltered_html' ) ) {
            $html = wp_kses_post( $html );
        }

        // If the markup is a full document, keep only what belongs in <body>
        // and carry the document's own <style>/<link> tags into the head.
        $head_extra = '';
        if ( preg_match( '/<body[^>]*>(.*?)<\/body>/is', $html, $body_match ) ) {
            if ( preg_match( '/<head[^>]*>(.*?)<\/head>/is', $html, $head_match ) ) {
                $head_extra = $head_match[1];
            }
            $html = $body_match[1];
        }

        // The separate CSS and JS boxes exist because AI tools hand their
        // output over in three pieces far more often than as one document.
        if ( '' !== trim( $css ) ) {
            $head_extra .= "\n<style id=\"ais-page-css\">\n" . $css . "\n</style>\n";
        }
        if ( '' !== trim( $js ) ) {
            $html .= "\n<script id=\"ais-page-js\">\n" . $js . "\n</script>\n";
        }

        if ( 'popup' === $create_as && class_exists( 'AI_Site_Importer_Popups' ) ) {
            $popup_id = AI_Site_Importer_Popups::create( $title, $head_extra . $html, $style_source );
            if ( is_wp_error( $popup_id ) ) {
                $this->set_admin_notice( 'error', $popup_id->get_error_message() );
                return;
            }
            $this->set_admin_notice(
                'success',
                sprintf(
                    /* translators: 1: popup name, 2: edit URL */
                    __( 'Popup "%1$s" created. <a href="%2$s">Open it in the visual editor</a>, then set its trigger under Popups &amp; Modals.', 'ai-site-importer' ),
                    esc_html( $title ),
                    esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $popup_id ) )
                )
            );
            return;
        }

        $post_id = wp_insert_post( array(
            'post_title'   => $title,
            'post_name'    => $slug ? $slug : sanitize_title( $title ),
            // v6.5.1: created as a draft. Publishing is a separate, deliberate
            // step - the old default put unfinished pages (and their
            // auto-assigned template slots) on the live site.
            'post_status'  => 'draft',
            'post_type'    => $as_post ? 'post' : 'page',
            'post_content' => wp_slash( "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->" ),
        ) );

        if ( is_wp_error( $post_id ) || ! $post_id ) {
            $this->set_admin_notice( 'error', __( 'Could not create the page.', 'ai-site-importer' ) );
            return;
        }

        update_post_meta( $post_id, '_ai_site_importer_page', 1 );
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
        update_post_meta( $post_id, '_ai_site_importer_source_file', 'created-from-code' );

        // Inherit the stylesheets of an existing imported page so the new
        // page looks like the rest of the site rather than unstyled HTML.
        // v6.5.1: pasted markup sometimes drags copies of the editor's own
        // scripts along; strip those before anything is stored.
        $head = $head_extra;
        if ( $style_source ) {
            $source_head = (string) get_post_meta( $style_source, '_ai_site_importer_head', true );
            if ( $source_head ) {
                $head = $source_head . "\n" . $head_extra;
            }
        }
        $head = ai_site_importer_strip_saved_editor_assets( $head );
        if ( '' !== trim( $head ) ) {
            update_post_meta( $post_id, '_ai_site_importer_head', wp_slash( $head ) );
        }

        $slot_note = '';
        if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
            $slots = AI_Site_Importer_Templates::slots();
            if ( $slot && isset( $slots[ $slot ] ) && AI_Site_Importer_Templates::set_slot_page( $slot, $post_id ) ) {
                $slot_note = ' ' . sprintf(
                    /* translators: %s: template name */
                    __( 'It is now your %s template.', 'ai-site-importer' ),
                    $slots[ $slot ]['label']
                );
            } else {
                $assigned = AI_Site_Importer_Templates::auto_assign( array( $post_id ) );
                if ( ! empty( $assigned ) ) {
                    $auto_slot = key( $assigned );
                    $slot_note = ' ' . sprintf(
                        /* translators: %s: template name */
                        __( 'Its name matched a template slot, so it is now your %s template.', 'ai-site-importer' ),
                        $slots[ $auto_slot ]['label']
                    );
                }
            }
        }

        // v6.5.1: the page is a draft, so link a preview rather than a
        // public URL that doesn't resolve yet.
        $preview_url = get_preview_post_link( $post_id );
        if ( ! $preview_url ) {
            $preview_url = get_permalink( $post_id );
        }
        if ( '' !== $slot_note ) {
            $slot_note .= ' ' . __( 'Publish the page for the template to take effect on the live site.', 'ai-site-importer' );
        }
        $this->set_admin_notice(
            'success',
            sprintf(
                /* translators: 1: page title, 2: edit URL, 3: preview URL, 4: template note */
                __( '"%1$s" created as a draft. <a href="%2$s">Open in the visual editor</a> or <a href="%3$s" target="_blank">preview it</a>.%4$s', 'ai-site-importer' ),
                esc_html( $title ),
                esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $post_id ) ),
                esc_url( $preview_url ),
                $slot_note
            )
        );
    }

    /**
     * Saves the Blog Article Template settings from the dashboard form.
     */
    /**
     * v6.8.0: one save handler for the whole unified Blog card. The old
     * separate handlers (article settings, post design, blog/archive design)
     * posted from three different forms on the same screen; now everything
     * lives in a single form with a single submit button.
     */
    public function handle_blog_save() {
        if ( ! isset( $_POST['ai_site_blog_save_submit'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ai_site_blog_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ai_site_blog_nonce'] ) ), 'ai_site_blog' ) ) {
            return;
        }

        // 1. Blog listing (archive) design.
        if ( class_exists( 'AI_Site_Importer_Blog_Templates' ) && isset( $_POST['ais_blog_template'] ) ) {
            AI_Site_Importer_Blog_Templates::save_selected( sanitize_key( wp_unslash( $_POST['ais_blog_template'] ) ) );
        }

        // 2. Single post design.
        if ( class_exists( 'AI_Site_Importer_Post_Templates' ) && isset( $_POST['ais_post_template'] ) ) {
            AI_Site_Importer_Post_Templates::save_selected( sanitize_key( wp_unslash( $_POST['ais_post_template'] ) ) );
        }

        // 3. Article template master settings.
        if ( class_exists( 'AI_Site_Importer_Article_Template' ) ) {
            AI_Site_Importer_Article_Template::save_settings( array(
                'enabled'           => isset( $_POST['ais_at_enabled'] ) ? 1 : 0,
                'apply_to_imported' => isset( $_POST['ais_at_apply_imported'] ) ? 1 : 0,
                'chrome_source'     => isset( $_POST['ais_at_chrome_source'] ) ? absint( $_POST['ais_at_chrome_source'] ) : 0,
                'show_reading_time' => isset( $_POST['ais_at_reading_time'] ) ? 1 : 0,
                'show_progress'     => isset( $_POST['ais_at_progress'] ) ? 1 : 0,
                'show_toc'          => isset( $_POST['ais_at_toc'] ) ? 1 : 0,
                'show_author'       => isset( $_POST['ais_at_author'] ) ? 1 : 0,
                'show_share'        => isset( $_POST['ais_at_share'] ) ? 1 : 0,
            ) );
        }

        // 4. Custom-page overrides for the two blog slots. These live in the
        // template settings option; update just these two keys in place so
        // the other slot settings are left untouched.
        if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
            $tpl_settings = AI_Site_Importer_Templates::get_settings();
            if ( isset( $_POST['ais_blog_slot_archive'] ) ) {
                $tpl_settings['slot_archive'] = absint( $_POST['ais_blog_slot_archive'] );
            }
            if ( isset( $_POST['ais_blog_slot_single_post'] ) ) {
                $tpl_settings['slot_single_post'] = absint( $_POST['ais_blog_slot_single_post'] );
            }
            update_option( AI_Site_Importer_Templates::OPTION_KEY, $tpl_settings, false );
        }

        $this->set_admin_notice( 'success', __( 'Blog settings saved.', 'ai-site-importer' ) );
    }

    /** Two pages, one the mirror of the other. Filled shapes: WordPress colours them like its own icons. */
    private static function menu_icon() {
        return AI_Site_Importer_Brand::menu();
    }

    public function add_admin_menu() {
        $this->page_hook = add_menu_page(
            __( 'SiteMirror', 'ai-site-importer' ),
            __( 'SiteMirror', 'ai-site-importer' ),
            'manage_options',
            'ai-site-importer',
            array( $this, 'render_admin_page' ),
            self::menu_icon(),
            '55.3' // Right above WooCommerce, which stands at 55.5.
        );

        // One screen per job. Everything used to live on a single page, which
        // made the plugin read as a pile of unrelated boxes rather than a tool
        // - and buried the settings that actually change what visitors see.
        $screens = array(
            'ai-site-importer'  => array( __( 'Dashboard', 'ai-site-importer' ), 'render_admin_page' ),
            'ai-site-guide'     => array( __( 'Getting Started', 'ai-site-importer' ), 'render_guide_screen' ),
            'ai-site-build'     => array( __( 'Designs & Pages', 'ai-site-importer' ), 'render_build_screen' ),
            'ai-site-import'    => array( __( 'Import Website', 'ai-site-importer' ), 'render_import_screen' ),
            'ai-site-clone'     => array( __( 'Copy a Website', 'ai-site-importer' ), 'render_clone_screen' ),
            'ai-site-pages'     => array( __( 'Add Page', 'ai-site-importer' ), 'render_pages_screen' ),
            'ai-site-menus'     => array( __( 'Menus', 'ai-site-importer' ), 'render_menus_screen' ),
            'ai-site-templates' => array( __( 'Templates', 'ai-site-importer' ), 'render_templates_screen' ),
            'ai-site-popups'    => array( __( 'Popups', 'ai-site-importer' ), 'render_popups_screen' ),
            'ai-site-tools'     => array( __( 'More Tools', 'ai-site-importer' ), 'render_tools_screen' ),
        );

        $hooks = array();
        foreach ( $screens as $slug => $screen ) {
            $hook = add_submenu_page(
                'ai-site-importer',
                $screen[0],
                $screen[0],
                'manage_options',
                $slug,
                array( $this, $screen[1] )
            );
            if ( $hook && 'ai-site-importer' !== $slug ) {
                $hooks[] = $hook;
            }
        }

        // The editor stays a normal submenu entry. Hiding it with
        // remove_submenu_page() looks harmless and is not: WordPress works
        // out a plugin page's hook suffix by finding it in $submenu, so
        // taking the entry out changes the suffix to one that was never
        // registered - and every attempt to edit a page is answered with
        // "Sorry, you are not allowed to access this page".
        $editor_hook = add_submenu_page(
            'ai-site-importer',
            __( 'Edit Pages', 'ai-site-importer' ),
            __( 'Edit Pages', 'ai-site-importer' ),
            AI_Site_Importer_Access::any() ? 'read' : 'manage_options',
            'ai-site-editor',
            array( $this, 'render_editor_page' )
        );
        if ( $editor_hook ) {
            $hooks[] = $editor_hook;
        }

        foreach ( $hooks as $hook ) {
            add_action( "admin_print_styles-{$hook}", array( $this, 'print_admin_styles' ) );
            add_action( "admin_print_footer_scripts-{$hook}", array( $this, 'print_admin_scripts' ) );
            add_action( "admin_print_styles-{$hook}", static function () { wp_enqueue_script( AI_Site_Importer_Trouble::script() ); } );
        }
    }

    /**
     * What the site is actually doing right now.
     *
     * The single most expensive failure this plugin had was a setting that
     * looked switched on and was not: a 404 slot with nothing in it silently
     * handed the route back to the theme. Every row here answers "what will a
     * visitor see", not "what is configured".
     */
    private function card_status_overview() {
        $pages   = count( $this->imported_page_list( 500 ) );
        $has_tpl = class_exists( 'AI_Site_Importer_Templates' );

        $rows = array();

        $rows[] = array(
            'label' => __( 'Imported pages', 'ai-site-importer' ),
            'state' => $pages ? 'on' : 'off',
            'value' => $pages
                ? sprintf( _n( '%d page live', '%d pages live', $pages, 'ai-site-importer' ), $pages )
                : __( 'Nothing imported yet', 'ai-site-importer' ),
            'link'  => admin_url( 'admin.php?page=ai-site-import' ),
            'cta'   => $pages ? __( 'Add pages', 'ai-site-importer' ) : __( 'Import a site', 'ai-site-importer' ),
        );

        if ( $has_tpl ) {
            $custom_404 = AI_Site_Importer_Templates::get_slot_page( '404' );
            if ( $custom_404 ) {
                $state = 'on';
                $value = sprintf(
                    /* translators: %s: page title */
                    __( 'Your page: %s', 'ai-site-importer' ),
                    get_the_title( $custom_404 )
                );
            } elseif ( AI_Site_Importer_Templates::builtin_available( '404' ) ) {
                $state = 'on';
                $value = __( 'Built-in design, matched to your site', 'ai-site-importer' );
            } else {
                $state = 'warn';
                $value = __( 'Your theme handles it - visitors will see a different design', 'ai-site-importer' );
            }

            $rows[] = array(
                'label' => __( '404 page', 'ai-site-importer' ),
                'state' => $state,
                'value' => $value,
                'link'  => admin_url( 'admin.php?page=ai-site-templates' ),
                'cta'   => __( 'Templates', 'ai-site-importer' ),
            );

            $settings = AI_Site_Importer_Templates::get_settings();
            $locked   = '';
            if ( ! empty( $settings['maintenance_enabled'] ) ) {
                $locked = __( 'Maintenance mode is ON - visitors cannot see the site', 'ai-site-importer' );
            } elseif ( ! empty( $settings['coming_soon_enabled'] ) ) {
                $locked = __( 'Coming Soon is ON - visitors cannot see the site', 'ai-site-importer' );
            }
            if ( $locked ) {
                $rows[] = array(
                    'label' => __( 'Site lock', 'ai-site-importer' ),
                    'state' => 'warn',
                    'value' => $locked,
                    'link'  => admin_url( 'admin.php?page=ai-site-templates' ),
                    'cta'   => __( 'Turn it off', 'ai-site-importer' ),
                );
            }
        }

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            $parts_on = AI_Site_Importer_Parts::is_active( 'header' ) || AI_Site_Importer_Parts::is_active( 'footer' );
            $rows[]   = array(
                'label' => __( 'Shared header & footer', 'ai-site-importer' ),
                'state' => $parts_on ? 'on' : 'idle',
                'value' => $parts_on
                    ? sprintf(
                        /* translators: %d: number of pages */
                        _n( '%d page shares one header and footer', '%d pages share one header and footer', AI_Site_Importer_Parts::linked_count(), 'ai-site-importer' ),
                        AI_Site_Importer_Parts::linked_count()
                    )
                    : __( 'Each page still carries its own copy', 'ai-site-importer' ),
                'link'  => admin_url( 'admin.php?page=ai-site-chrome' ),
                'cta'   => $parts_on ? __( 'Manage', 'ai-site-importer' ) : __( 'Set up', 'ai-site-importer' ),
            );
        }

        if ( class_exists( 'AI_Site_Importer_Popups' ) ) {
            $live = count( AI_Site_Importer_Popups::all( true ) );
            $all  = count( AI_Site_Importer_Popups::all() );
            $rows[] = array(
                'label' => __( 'Popups', 'ai-site-importer' ),
                'state' => $live ? 'on' : 'idle',
                'value' => $all
                    ? sprintf(
                        /* translators: 1: live count, 2: total count */
                        __( '%1$d of %2$d live on the site', 'ai-site-importer' ),
                        $live,
                        $all
                    )
                    : __( 'None created yet', 'ai-site-importer' ),
                'link'  => admin_url( 'admin.php?page=ai-site-popups' ),
                'cta'   => $all ? __( 'Manage', 'ai-site-importer' ) : __( 'Create one', 'ai-site-importer' ),
            );
        }

        $dots = array(
            'on'   => '#10b981',
            'warn' => '#f59e0b',
            'off'  => '#ef4444',
            'idle' => '#d1d5db',
        );
        ?>
        <div class="importer-card" style="position: relative; z-index: 2;">
            <div class="card-header">
                <h2><?php _e( 'Site Status', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'What visitors see right now', 'ai-site-importer' ); ?></span>
            </div>
            <div style="display:grid; gap:1px; background:#e5e7eb; border:1px solid #e5e7eb; border-radius:10px; overflow:hidden;">
                <?php foreach ( $rows as $row ) : ?>
                    <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; padding:14px 16px; background:#fff;">
                        <span style="flex:0 0 8px; width:8px; height:8px; border-radius:50%; background:<?php echo esc_attr( $dots[ $row['state'] ] ); ?>;"></span>
                        <span style="flex:0 0 190px; font-size:13px; font-weight:700; color:#111827;"><?php echo esc_html( $row['label'] ); ?></span>
                        <span style="flex:1 1 220px; font-size:13px; color:<?php echo 'warn' === $row['state'] || 'off' === $row['state'] ? '#b45309' : '#4b5563'; ?>;"><?php echo esc_html( $row['value'] ); ?></span>
                        <a href="<?php echo esc_url( $row['link'] ); ?>" style="flex:0 0 auto; font-size:12px; font-weight:600; color:#0566d8; text-decoration:none;"><?php echo esc_html( $row['cta'] ); ?> &rarr;</a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    public function print_admin_styles() {
        echo '<link rel="stylesheet" id="sm-ui-css" href="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/css/sm-ui.css?ver=' . AI_SITE_IMPORTER_VERSION ) . '" media="all" />';
        ?>
        <style>
        .ai-site-importer-wrap {
            font-family: 'Outfit', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #111827;
            background: #ffffff;
            margin: 20px 20px 20px 0;
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(17, 24, 39, 0.06);
            border: 1px solid #e5e7eb;
            position: relative;
            overflow: hidden;
        }
        .ai-site-importer-wrap::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; height: 100%;
            background-image: linear-gradient(rgba(17, 24, 39, 0.025) 1px, transparent 1px), linear-gradient(90deg, rgba(17, 24, 39, 0.025) 1px, transparent 1px);
            background-size: 20px 20px;
            pointer-events: none;
            z-index: 1;
        }
        .importer-header {
            position: relative;
            z-index: 2;
            margin-bottom: 35px;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 25px;
        }
        .logo-area {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .header-byline {
            font-size: 13px;
            color: #6b7280;
            font-weight: 500;
        }
        .header-byline a {
            color: #0566d8;
            font-weight: 700;
            text-decoration: none;
        }
        .header-byline a:hover { text-decoration: underline; }
        .pulse-ring {
            width: 12px; height: 12px;
            background: #0566d8;
            border-radius: 50%;
            box-shadow: 0 0 0 0 rgba(249, 115, 22, 0.7);
            animation: pulse 1.8s infinite;
        }
        .importer-header h1 {
            font-size: 30px;
            font-weight: 800;
            margin: 0;
            color: #0f172a;
            letter-spacing: -0.03em;
        }
        .importer-header .subtitle {
            font-size: 15px;
            color: #6b7280;
            margin: 8px 0 0 0;
            font-weight: 300;
        }
        .importer-grid {
            display: grid;
            grid-template-columns: 1.1fr 0.9fr;
            gap: 30px;
        }
        @media (max-width: 960px) {
            .importer-grid { grid-template-columns: 1fr; }
        }
        .importer-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 25px;
            box-shadow: 0 4px 16px rgba(17, 24, 39, 0.05);
            transition: border-color 0.3s ease;
        }
        .importer-card:hover {
            border-color: rgba(249, 115, 22, 0.35);
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 15px;
        }
        .card-header h2 {
            font-size: 18px;
            font-weight: 600;
            color: #111827;
            margin: 0;
        }
        .badge {
            background: rgba(249, 115, 22, 0.12);
            color: #0550ae;
            border: 1px solid rgba(249, 115, 22, 0.35);
            font-size: 11px;
            padding: 4px 10px;
            border-radius: 20px;
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        .counter-badge {
            background: #f1f5f9;
            color: #111827;
            font-size: 12px;
            width: 24px; height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }
        .importer-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .drop-zone {
            border: 2px dashed rgba(249, 115, 22, 0.35);
            background: rgba(249, 115, 22, 0.03);
            border-radius: 12px;
            padding: 45px 20px;
            text-align: center;
            cursor: pointer;
            position: relative;
            transition: background 0.3s, border-color 0.3s;
        }
        .drop-zone:hover, .drop-zone.drag-over {
            background: rgba(249, 115, 22, 0.08);
            border-color: #0566d8;
        }
        .drop-zone-input {
            position: absolute;
            width: 100%; height: 100%; top: 0; left: 0;
            opacity: 0; cursor: pointer;
        }
        .icon-container {
            color: #0566d8;
            margin-bottom: 15px;
            transition: transform 0.3s;
        }
        .drop-zone:hover .icon-container { transform: translateY(-5px); }
        .drop-text {
            display: block;
            font-size: 15px;
            font-weight: 500;
            color: #374151;
        }
        .or-text {
            display: block;
            font-size: 13px;
            color: #6b7280;
            margin-top: 5px;
        }
        .file-name-indicator {
            display: none;
            margin-top: 15px;
            font-size: 13px;
            font-weight: 600;
            color: #059669;
            background: rgba(16, 185, 129, 0.1);
            padding: 6px 14px;
            border-radius: 30px;
            border: 1px solid rgba(16, 185, 129, 0.25);
            word-break: break-all;
        }
        .form-options { margin-top: 5px; }
        .toggle-control {
            display: inline-flex;
            align-items: center;
            cursor: pointer;
        }
        /* WordPress core's checkbox styles are printed after this block and
           match with equal specificity, so without !important the raw
           checkbox renders alongside the toggle switch. */
        .toggle-control input[type="checkbox"],
        .toggle-control input { display: none !important; }
        .control-indicator {
            width: 40px; height: 20px;
            background: #d1d5db;
            border-radius: 20px;
            position: relative;
            margin-right: 12px;
            transition: background 0.3s;
        }
        .control-indicator::after {
            content: '';
            position: absolute;
            width: 16px; height: 16px;
            border-radius: 50%;
            background: #ffffff;
            top: 2px; left: 2px;
            transition: transform 0.3s;
        }
        .toggle-control input:checked + .control-indicator { background: #0566d8; }
        .toggle-control input:checked + .control-indicator::after { transform: translateX(20px); }
        .control-label { font-size: 14px; color: #374151; }
        .submit-btn {
            background: linear-gradient(135deg, #0566d8 0%, #0550ae 100%);
            border: none; color: #ffffff;
            padding: 14px 24px;
            border-radius: 10px;
            font-size: 15px; font-weight: 600;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(249, 115, 22, 0.3);
            transition: all 0.3s;
            display: flex; align-items: center; justify-content: center;
            gap: 10px;
            font-family: inherit;
        }
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(249, 115, 22, 0.45);
        }
        .loader-spinner {
            width: 16px; height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.4);
            border-top-color: #ffffff;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        .empty-state { text-align: center; padding: 40px 10px; }
        .empty-icon { color: #d1d5db; margin-bottom: 15px; }
        .empty-state h3 { font-size: 16px; color: #374151; margin: 0; }
        .empty-state p { font-size: 13px; color: #6b7280; margin: 8px 0 0 0; }
        .history-list { display: flex; flex-direction: column; gap: 15px; }
        .history-item {
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 16px 20px;
            position: relative;
            transition: background 0.3s, border-color 0.3s;
        }
        .history-item:hover {
            background: #f1f5f9;
            border-color: rgba(249, 115, 22, 0.3);
        }
        .item-meta { margin-right: 70px; }
        .title-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .title-row h3 { font-size: 15px; font-weight: 600; color: #111827; margin: 0; text-transform: capitalize; }
        .home-badge {
            background: rgba(2, 132, 199, 0.12);
            color: #0369a1;
            border: 1px solid rgba(2, 132, 199, 0.3);
            font-size: 9px; padding: 2px 7px;
            border-radius: 10px; font-weight: 700;
            text-transform: uppercase;
        }
        .details-row { display: flex; gap: 15px; margin-top: 8px; }
        .details-row span {
            font-size: 12px; color: #6b7280;
            display: inline-flex; align-items: center; gap: 5px;
        }
        .item-actions {
            position: absolute;
            top: 16px; right: 20px;
            display: flex; gap: 8px;
        }
        .item-actions button {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            color: #6b7280;
            border-radius: 6px;
            width: 32px; height: 32px;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: all 0.3s;
        }
        .item-actions button:hover { background: #f1f5f9; color: #111827; }
        .item-actions .delete-btn:hover {
            background: rgba(239, 68, 68, 0.12);
            color: #ef4444; border-color: rgba(239, 68, 68, 0.35);
        }
        .responsive-btn {
            background: rgba(16, 185, 129, 0.08) !important;
            border: 1px solid rgba(16, 185, 129, 0.2) !important;
            color: #6b7280 !important;
            border-radius: 6px;
            width: 32px; height: 32px;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: all 0.3s;
        }
        .responsive-btn:hover {
            background: rgba(16, 185, 129, 0.15) !important;
            color: #059669 !important;
            border-color: rgba(16, 185, 129, 0.35) !important;
        }
        .responsive-btn.active {
            background: rgba(16, 185, 129, 0.15) !important;
            color: #059669 !important;
            border-color: rgba(16, 185, 129, 0.35) !important;
        }
        .item-actions .expand-btn.active svg { transform: rotate(180deg); }
        .item-actions svg { transition: transform 0.3s; }
        .item-pages-list { margin-top: 15px; border-top: 1px solid #e5e7eb; padding-top: 15px; }
        .item-pages-list ul { margin: 0; padding: 0; list-style: none; }
        .item-pages-list li {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 13px; padding: 6px 0; color: #374151;
        }
        .item-pages-list li:not(:last-child) { border-bottom: 1px solid #f1f5f9; }
        .item-pages-list .page-title { font-weight: 500; }
        .item-pages-list .links a { color: #0566d8; text-decoration: none; font-weight: 500; transition: color 0.3s; }
        .item-pages-list .links a:hover { color: #0550ae; }
        .item-pages-list .links .sep { color: #d1d5db; margin: 0 4px; }
        .importer-alert {
            display: flex; align-items: center; gap: 15px;
            padding: 16px 20px; border-radius: 10px;
            margin-bottom: 30px; border: 1px solid transparent;
        }
        .alert-success { background: rgba(16, 185, 129, 0.1); color: #059669; border-color: rgba(16, 185, 129, 0.25); }
        .alert-error { background: rgba(239, 68, 68, 0.1); color: #dc2626; border-color: rgba(239, 68, 68, 0.25); }
        .alert-content p { margin: 0; font-size: 14px; font-weight: 500; }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(249, 115, 22, 0.7); }
            70% { box-shadow: 0 0 0 8px rgba(249, 115, 22, 0); }
            100% { box-shadow: 0 0 0 0 rgba(249, 115, 22, 0); }
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .upload-progress {
            background: #f8fafc;
            border: 1px solid rgba(249, 115, 22, 0.25);
            border-radius: 10px;
            padding: 14px 18px;
        }
        .progress-track {
            background: #e5e7eb;
            border-radius: 20px;
            height: 10px;
            overflow: hidden;
        }
        .progress-fill {
            width: 0%;
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #0566d8, #5aa2f0);
            transition: width 0.3s ease;
        }
        .progress-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
            font-size: 13px;
        }
        .progress-status { color: #6b7280; font-weight: 500; }
        .progress-percent { color: #0550ae; font-weight: 700; }

        /* ==================================================================
           5.8 REFINEMENT LAYER
           Typography, spacing and behaviour at small widths. Written as an
           overlay on the rules above rather than a rewrite of them, so every
           existing class keeps working exactly as it did.
           ================================================================== */

        /* WordPress positions #wpfooter absolutely. A tall plugin screen was
           running underneath it, which is why the credit line appeared on top
           of the import toggles. */
        /* WordPress's own stylesheet loads after this block, so these need
           the weight to win: #wpfooter is position:absolute in common.css and
           a tall screen simply runs underneath it. */
        body.wp-admin #wpbody-content { padding-bottom: 30px !important; }
        body.wp-admin #wpfooter {
            position: relative !important;
            bottom: auto !important;
            margin-top: 26px;
            padding: 14px 20px;
            border-top: 1px solid #e9edf3;
            background: #fff;
            clear: both;
        }

        .ai-site-importer-wrap { margin-right: 20px; }
        @media (max-width: 782px) {
            .ai-site-importer-wrap { margin: 12px 10px; padding: 18px 16px; border-radius: 12px; }
        }

        /* ---- masthead ---- */
        /* The gradient fill above washed the title out to near-invisible on
           the left and made the letter shapes ragged. Solid ink reads. */
        .importer-header h1 {
            letter-spacing: -0.03em;
            line-height: 1.15;
            color: #0f172a !important;
            background: none !important;
            -webkit-text-fill-color: #0f172a !important;
        }
        .header-byline { font-size: 12px; font-weight: 600; color: #94a3b8; }
        .header-byline a { color: #64748b; font-weight: 700; }
        .header-byline a:hover { color: #0566d8; }
        .importer-header .subtitle { font-weight: 400; max-width: 68ch; line-height: 1.65; }
        @media (max-width: 782px) {
            .importer-header { margin-bottom: 24px; padding-bottom: 18px; }
            .importer-header h1 { font-size: 23px; }
            .logo-area { flex-wrap: wrap; gap: 10px; }
            .header-byline { width: 100%; }
        }

        /* ---- cards ---- */
        .importer-card { padding: 26px 28px; }
        .importer-card .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .importer-card h2 {
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #0f172a;
            margin: 0;
        }
        .importer-card h3 { font-weight: 800; letter-spacing: -0.01em; color: #0f172a; }
        .importer-card .badge {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            white-space: nowrap;
        }
        @media (max-width: 782px) {
            .importer-card { padding: 18px 16px; margin-top: 18px !important; }
            .importer-card h2 { font-size: 17px; }
            .importer-card .badge { white-space: normal; }
        }

        /* ---- form controls ---- */
        .ai-site-importer-wrap label { font-weight: 600; }
        .ai-site-importer-wrap input[type="text"],
        .ai-site-importer-wrap input[type="url"],
        .ai-site-importer-wrap input[type="number"],
        .ai-site-importer-wrap input[type="file"],
        .ai-site-importer-wrap select,
        .ai-site-importer-wrap textarea {
            max-width: 100%;
            font-family: inherit;
            font-size: 13px;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .ai-site-importer-wrap input[type="text"]:focus,
        .ai-site-importer-wrap input[type="url"]:focus,
        .ai-site-importer-wrap input[type="number"]:focus,
        .ai-site-importer-wrap select:focus,
        .ai-site-importer-wrap textarea:focus {
            outline: none;
            border-color: #0566d8 !important;
            box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.14);
        }
        .ai-site-importer-wrap .submit-btn { font-weight: 700; letter-spacing: -0.01em; }

        /* Every two-column form block in this plugin collapses on a phone.
           They are written as inline grid styles, so the override has to be
           specific enough to win. */
        @media (max-width: 782px) {
            .ai-site-importer-wrap [style*="grid-template-columns"] {
                grid-template-columns: 1fr !important;
            }
            .ai-site-importer-wrap .submit-btn { max-width: 100% !important; width: 100%; }
            .ai-site-importer-wrap form > div,
            .ai-site-importer-wrap select,
            .ai-site-importer-wrap input[type="text"],
            .ai-site-importer-wrap input[type="url"] { width: 100% !important; }
        }

        /* Nothing in an admin screen should scroll sideways. */
        .ai-site-importer-wrap { overflow-x: hidden; }
        .ai-site-importer-wrap pre,
        .ai-site-importer-wrap code { white-space: pre-wrap; word-break: break-word; }

        /* ---- the plain-language guide blocks ---- */
        .ais-hint {
            display: flex;
            gap: 11px;
            align-items: flex-start;
            padding: 13px 15px;
            margin: 0 0 18px;
            background: #f8fafc;
            border: 1px solid #e8edf5;
            border-left: 3px solid #0566d8;
            border-radius: 9px;
            font-size: 13px;
            line-height: 1.65;
            color: #475569;
        }
        .ais-hint strong { color: #0f172a; }
        .ais-hint-icon { flex: 0 0 auto; margin-top: 1px; color: #0566d8; }

        .ais-steps { counter-reset: ais-step; margin: 0; padding: 0; list-style: none; }
        .ais-steps > li {
            counter-increment: ais-step;
            position: relative;
            padding: 0 0 20px 44px;
            border-left: 2px solid #eef2f7;
            margin-left: 13px;
        }
        .ais-steps > li:last-child { border-left-color: transparent; padding-bottom: 0; }
        .ais-steps > li::before {
            content: counter(ais-step);
            position: absolute;
            left: -14px;
            top: -2px;
            width: 26px; height: 26px;
            display: flex; align-items: center; justify-content: center;
            background: #0566d8;
            color: #fff;
            border-radius: 50%;
            font-size: 12px;
            font-weight: 800;
        }
        .ais-steps h4 { margin: 0 0 4px; font-size: 14px; font-weight: 800; color: #0f172a; }
        .ais-steps p { margin: 0; font-size: 13px; line-height: 1.7; color: #64748b; }

        /* ---- the selected element's ancestor chain ---- */
        .ais-breadcrumbs {
            display: flex;
            align-items: center;
            flex-wrap: nowrap;
            overflow-x: auto;
            gap: 2px;
            padding: 7px 12px;
            background: #f8fafc;
            border-top: 1px solid #e5e7eb;
            font-size: 11px;
            line-height: 1.4;
            scrollbar-width: thin;
        }
        .ais-crumb {
            flex: 0 0 auto;
            padding: 3px 8px;
            border: 0;
            border-radius: 6px;
            background: #fff;
            color: #475569;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 11px;
            cursor: pointer;
            white-space: nowrap;
        }
        .ais-crumb:hover { background: #e2e8f0; color: #0f172a; }
        .ais-crumb.is-current {
            background: #0f172a;
            color: #fff;
            font-weight: 600;
            cursor: default;
        }
        .ais-crumb-sep {
            flex: 0 0 auto;
            color: #cbd5e1;
        }

        /* ---- pointer to the SEO plugin's own screen ---- */
        .ais-seo-lead {
            font-size: 13px;
            line-height: 1.75;
            color: #334155;
            margin: 0 0 14px;
        }
        .ais-seo-open {
            display: block;
            text-align: center;
            text-decoration: none;
            max-width: none;
        }
        .ais-seo-note {
            font-size: 12px;
            line-height: 1.7;
            color: #64748b;
            margin: 12px 0 0;
        }

        /* ---- menu rows ---- */
        .ais-menu-row {
            display: grid;
            grid-template-columns: 1.1fr 1.3fr 1.6fr auto;
            gap: 8px;
            align-items: center;
        }
        .ais-menu-row--plain { grid-template-columns: 1.2fr 2fr auto; }
        @media (max-width: 900px) {
            .ais-menu-row, .ais-menu-row--plain { grid-template-columns: 1fr !important; gap: 6px; }
            .ais-menu-row .ais-menu-actions { justify-content: flex-start; }
        }
        .ais-menu-actions { display: flex; gap: 4px; }
        .ais-menu-actions button {
            border: 1px solid #d8dee9;
            background: #fff;
            border-radius: 7px;
            width: 30px; height: 32px;
            cursor: pointer;
            color: #475569;
            font-size: 13px;
            transition: background .15s ease, border-color .15s ease;
        }
        .ais-menu-actions button:hover { background: #f1f5f9; border-color: #cbd5e1; }
        .ais-menu-actions button.is-danger { color: #b91c1c; border-color: #fecaca; }
        .ais-menu-actions button.is-danger:hover { background: #fef2f2; }

        details.ais-fold {
            border: 1px solid #e5e7eb;
            border-radius: 11px;
            background: #fcfcfd;
            margin-bottom: 10px;
            overflow: hidden;
        }
        details.ais-fold > summary {
            cursor: pointer;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            gap: 11px;
            flex-wrap: wrap;
            font-size: 13px;
            font-weight: 700;
            color: #0f172a;
            list-style: none;
        }
        details.ais-fold > summary::-webkit-details-marker { display: none; }
        details.ais-fold > summary::after {
            content: '⌄';
            margin-left: auto;
            font-size: 16px;
            color: #94a3b8;
            transition: transform .2s ease;
        }
        details.ais-fold[open] > summary::after { transform: rotate(180deg); }
        details.ais-fold[open] > summary { border-bottom: 1px solid #eef2f7; background: #fff; }
        .ais-fold-body { padding: 16px; }
        .ais-tag {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .05em;
            text-transform: uppercase;
            padding: 3px 8px;
            border-radius: 999px;
            background: #eef2ff;
            color: #4338ca;
        }
        .ais-tag--mobile { background: #ecfdf5; color: #047857; }
        .ais-tag--desktop { background: #eff6ff; color: #1d4ed8; }
        </style>
        <?php
    }

    public function print_admin_scripts() {
        ?>
        <script type="text/javascript">
        var aiSiteImporter = <?php echo json_encode( array(
            'ajax_url'         => admin_url( 'admin-ajax.php' ),
            'nonce'            => wp_create_nonce( 'ai_site_importer_delete' ),
            'upload_nonce'     => wp_create_nonce( 'ai_site_importer_upload' ),
            'url_import_nonce' => wp_create_nonce( 'ai_site_importer_url_import' ),
            'site_import_nonce' => wp_create_nonce( 'ai_site_importer_site_import' ),
            'confirm'  => __( 'Delete this import? All its pages and files are removed from this website. This cannot be undone.', 'ai-site-importer' ),
        ) ); ?>;
        var aiSiteEditorData = <?php echo json_encode( array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'post_id'  => isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0,
            'nonce'    => wp_create_nonce( 'ai_site_editor_save' ),
        ) ); ?>;

        jQuery(document).ready(function($) {
            // v15.19.0: after the page itself its files follow, a few at a time.
            function bringFiles(ids, say) {
                const d = $.Deferred(); let most = 0, tries = 0;
                (function next() {
                    $.ajax({ url: aiSiteImporter.ajax_url, method: 'POST', timeout: 170000, data: { action: 'smwp_copy_step', nonce: aiSiteImporter.site_import_nonce, ids: ids.join(',') } }).done(function (r) {
                        if (!r || !r.success) { d.resolve({ left: 0, have: 0, no: 0 }); return; }
                        tries = 0; most = Math.max(most, r.data.have); say(r.data.left);
                        if (r.data.left) next(); else d.resolve(r.data);
                    }).fail(function () { if (++tries < 4) setTimeout(next, 2500); else d.resolve({ left: 1, have: most, no: 0 }); });
                })();
                return d.promise();
            }

            // v15.25.0: pages that run their own program are opened once, as a visitor would: scrolled to the end, the
            // menu pressed. What the program asks for on the way comes here, and the finished page is kept to be edited.
            function tryPages(list, say) {
                const all = $.Deferred(), wait = ms => new Promise(r => setTimeout(r, ms));
                if (!list || !list.length) return all.resolve().promise();
                const $box = $('<div style="position:fixed;right:18px;bottom:18px;width:336px;background:#fff;border:1px solid #d5dae3;border-radius:14px;box-shadow:0 14px 40px #0f172a33;overflow:hidden;z-index:99999"><div style="padding:10px 14px;font-weight:600;font-size:13px"></div><div style="width:336px;height:210px;overflow:hidden;position:relative"></div></div>').appendTo('body');
                async function one(p) {
                    const f = document.createElement('iframe');
                    f.setAttribute('aria-hidden', 'true'); f.tabIndex = -1;
                    f.style.cssText = 'width:1344px;height:840px;border:0;transform:scale(.25);transform-origin:0 0;pointer-events:none;position:absolute;left:0;top:0';
                    $box.children().last().append(f);
                    try {
                        await new Promise(r => { f.onload = r; setTimeout(r, 25000); f.src = p.url; });
                        const w = f.contentWindow, d = w.document;   // Throws when the website shows itself under another address.
                        const calm = async most => { let n = -1, t = 0; for (const end = Date.now() + most; Date.now() < end && t < 3;) { await wait(300); const m = w.performance.getEntriesByType('resource').length; t = m === n ? t + 1 : 0; n = m; } };
                        await wait(1300);
                        for (let round = 0, y = 0; round < 60; round++) {
                            y += 620; w.scrollTo(0, y); await wait(170);
                            if (y > d.documentElement.scrollHeight) { await calm(4000); if (y > d.documentElement.scrollHeight) break; }
                        }
                        w.scrollTo(0, 0); await calm(3500);
                        const own = /^(?:smwp|ais|ai-site|wp-|admin-bar|dashicons|global-styles|classic-theme)/;
                        const css = [...d.styleSheets].filter(s => s.ownerNode && !s.disabled && !own.test(s.ownerNode.id || '') && !s.ownerNode.closest('body')).map(s => {
                            if (s.href) return { href: s.href };
                            let t = s.ownerNode.textContent; if (!t.trim()) try { t = [...s.cssRules].map(r => r.cssText).join('\n'); } catch (e) { t = ''; }
                            return { text: t };
                        });
                        const c = d.body.cloneNode(true);
                        c.querySelectorAll('script,noscript,iframe[aria-hidden=true],#wpadminbar').forEach(x => x.remove());
                        c.querySelectorAll('[id]').forEach(x => { if (own.test(x.id)) x.remove(); });
                        await $.post(aiSiteImporter.ajax_url, { action: 'smwp_copy_still', id: p.id, n: p.n, html: c.innerHTML, css: JSON.stringify(css) }).catch(() => 0);
                        // The parts behind the menu and the tabs.
                        const tabs = [...d.querySelectorAll('header button,nav button,[role=tab],[aria-expanded]')].filter(b => !b.closest('form') && b.getClientRects().length).slice(0, 14);
                        for (const b of tabs) { try { b.dispatchEvent(new w.MouseEvent('pointerover', { bubbles: true })); b.click(); } catch (e) { /* Not this one. */ } await wait(220); }
                        await calm(2500);
                    } catch (e) { /* It stays as the server gave it. */ }
                    f.remove();
                }
                (async () => {
                    let next = 0;
                    const lane = async () => {
                        while (next < list.length) {
                            const p = list[next++], t = 'Trying page ' + next + ' of ' + list.length + '\u2026';
                            say(t); $box.children().first().text(t + ' ' + p.title.slice(0, 26));
                            await one(p);
                        }
                    };
                    await Promise.all([lane(), wait(700).then(lane)]);   // Most of the time is waiting: two at once.
                    $box.remove(); all.resolve();
                })();
                return all.promise();
            }

            // v6.10.0: Import from URL - fetch a live page and import it
            // exact-copy through a single AJAX round trip.
            const $urlBtn = $('#ai-import-url-btn');
            if ($urlBtn.length) {
                $urlBtn.on('click', function() {
                    const url = $.trim($('#ai-import-url').val());
                    const $result = $('#ai-import-url-result');
                    $result.hide().removeClass('success error').empty();
                    if (!url || !/^https?:\/\//i.test(url)) {
                        $result.addClass('error').text('Please enter a valid http(s) URL.').show();
                        return;
                    }
                    const $btn = $(this);
                    const $spinner = $btn.find('.loader-spinner');
                    const $btnText = $btn.find('.btn-text');
                    $btn.prop('disabled', true);
                    $spinner.show();
                    // v6.12.0: media download flag for the Media Library checkbox.
                    const dlMedia = $('#ai-import-url-media').is(':checked');
                    $btnText.text('Fetching page...');
                    $.ajax({
                        url: aiSiteImporter.ajax_url,
                        method: 'POST',
                        timeout: 120000,
                        data: {
                            action: 'ai_site_importer_import_url',
                            nonce: aiSiteImporter.url_import_nonce,
                            url: url,
                            page_title: $.trim($('#ai-import-url-title').val()),
                            post_status: $('#ai-import-url-status').val() || 'draft',
                            download_media: dlMedia ? 1 : 0
                        }
                    }).then(function (res) {
                        if (!res || !res.success || !dlMedia) return res;
                        return bringFiles([res.data.post_id], function (left) { $btnText.text(left ? 'Bringing pictures, fonts and styles... ' + left + ' left' : 'Almost done...'); }).then(function (f) {
                            if (f.left) res.data.message += ' Some files could not be brought here and still come from the other website.';
                            return tryPages(f.live, function (t) { $btnText.text(t); }).then(function () { return res; });
                        });
                    }).done(function(res) {
                        if (res && res.success) {
                            let html = '<strong>' + $('<div>').text(res.data.message).html() + '</strong>';
                            if (res.data.view_url) {
                                html += '<br><a href="' + res.data.view_url + '" target="_blank" rel="noopener">View the page</a>';
                            }
                            if (res.data.edit_url) {
                                html += ' &nbsp;|&nbsp; <a href="' + res.data.edit_url + '">Open in the visual editor</a>';
                            }
                            $result.addClass('success').html(html).show();
                            $('#ai-import-url').val('');
                            $('#ai-import-url-title').val('');
                        } else {
                            const msg = (res && res.data && res.data.message) ? res.data.message : 'Import failed.';
                            $result.addClass('error').text(msg).show();
                        }
                    }).fail(function(xhr, status) {
                        $result.addClass('error').text(status === 'timeout'
                            ? 'The request timed out - the source site took too long to respond.'
                            : 'Import failed. Please try again.').show();
                    }).always(function() {
                        $btn.prop('disabled', false);
                        $spinner.hide();
                        $btnText.text('Fetch & Import Page');
                    });
                });
            }

            $(document).on('click', '#ai-site-front', function () {
                const $b = $(this).prop('disabled', true);
                $.post(aiSiteImporter.ajax_url, { action: 'smwp_copy_step', nonce: aiSiteImporter.site_import_nonce, ids: $b.data('id'), front: $b.data('id') }).done(function (r) { $b.replaceWith($('<strong>').text(r && r.success ? 'Done. It is your home page now.' : 'That did not work. Choose it under Settings, Reading.')); }).fail(function () { $b.prop('disabled', false).text('That did not work. Try again'); });
            });

            // v6.11.0: Import Entire Website - discover pages, tick the ones you
            // want, import them in small batches with a live progress log.
            const $discoverBtn = $('#ai-site-discover-btn');
            if ($discoverBtn.length) {
                let discoveredPages = [];

                function escHtml(s) {
                    return $('<div>').text(s == null ? '' : String(s)).html();
                }

                // v15.25.0: main pages first and ticked; articles and other languages stand below, folded and unticked.
                function renderPageList() {
                    const $list = $('#ai-site-page-list').empty(), groups = {};
                    discoveredPages.forEach(function (p, i) { (groups[p.group || ''] = groups[p.group || ''] || []).push([p, i]); });
                    const names = Object.keys(groups).sort(function (a, b) { return (a !== '') - (b !== '') || /^lang:/.test(a) - /^lang:/.test(b); });
                    const word = function (g) { if (!/^lang:/.test(g)) return '/' + g + '/'; try { return new Intl.DisplayNames(['en'], { type: 'language' }).of(g.slice(5).replace('_', '-')); } catch (e) { return g.slice(5); } };
                    names.forEach(function (g) {
                        let $to = $list;
                        const on = !g || !groups[''];
                        if (g) {
                            const $all = $('<input type="checkbox" class="ai-site-group-cb">').prop('checked', on).attr('aria-label', 'Tick all: ' + word(g));
                            const $d = $('<details class="ai-site-page-group"></details>').append($('<summary></summary>').append($all, $('<strong></strong>').text(word(g)), $('<span></span>').text(groups[g].length + (/^lang:/.test(g) ? ' pages in this language' : ' pages'))));
                            $to = $('<div></div>').appendTo($d); $list.append($d);
                        }
                        groups[g].forEach(function (x) {
                            const p = x[0], $row = $('<label class="ai-site-page-item"></label>'), $txt = $('<div></div>');
                            $txt.append($('<div class="ai-site-page-title"></div>').text(p.title), $('<div class="ai-site-page-url"></div>').text(p.url));
                            $row.append($('<input type="checkbox" class="ai-site-page-cb">').prop('checked', on && !(p.guess && !g)).val(x[1]), $txt);
                            if (p.depth === 0) $row.append($('<span class="ai-site-page-depth"></span>').text('start page'));
                            $to.append($row);
                        });
                    });
                    const all = discoveredPages.length, main = (groups[''] || []).length;
                    $('#ai-site-found-count').text(all + (all === 1 ? ' page found' : ' pages found') + (main && main < all ? ': ' + main + ' main pages, ' + (all - main) + ' articles and other languages below.' : '.'));
                    syncTicks();
                }

                function syncTicks() {
                    $('#ai-site-page-list .ai-site-page-group').each(function () {
                        const $c = $(this).find('.ai-site-page-cb'), n = $c.filter(':checked').length;
                        $(this).find('.ai-site-group-cb').prop('checked', n > 0 && n === $c.length).prop('indeterminate', n > 0 && n < $c.length);
                    });
                    const $c = $('#ai-site-page-list .ai-site-page-cb'), n = $c.filter(':checked').length;
                    $('#ai-site-select-all').prop('checked', n > 0 && n === $c.length).prop('indeterminate', n > 0 && n < $c.length);
                    updateImportBtn();
                }

                function selectedPages() {
                    const out = [];
                    $('#ai-site-page-list .ai-site-page-cb:checked').each(function() {
                        const p = discoveredPages[parseInt($(this).val(), 10)];
                        if (p) out.push(p);
                    });
                    return out;
                }

                function updateImportBtn() {
                    const n = selectedPages().length;
                    $('#ai-site-import-btn .btn-text').text('Import Selected' + (n ? ' (' + n + ')' : ''));
                }

                $discoverBtn.on('click', function() {
                    const url = $.trim($('#ai-site-url').val());
                    const $result = $('#ai-site-result');
                    $result.hide().removeClass('success error').empty();
                    $('#ai-site-step2').hide();
                    $('#ai-site-progress').hide();
                    $('#ai-site-log').empty();
                    if (!url || !/^https?:\/\//i.test(url)) {
                        $result.addClass('error').text('Please enter a valid http(s) URL.').show();
                        return;
                    }
                    const $btn = $(this);
                    const $spinner = $btn.find('.loader-spinner');
                    const $btnText = $btn.find('.btn-text');
                    $btn.prop('disabled', true);
                    $spinner.show();
                    $btnText.text('Crawling website...');
                    $.ajax({
                        url: aiSiteImporter.ajax_url,
                        method: 'POST',
                        timeout: 120000,
                        data: {
                            action: 'ai_site_importer_discover_site',
                            nonce: aiSiteImporter.site_import_nonce,
                            url: url,
                            max_pages: $('#ai-site-max-pages').val() || 50,
                            max_depth: $('#ai-site-max-depth').val() || 2
                        }
                    }).done(function(res) {
                        if (res && res.success && res.data && res.data.pages && res.data.pages.length) {
                            discoveredPages = res.data.pages;
                            $('#ai-site-truncated-note').toggle(!!res.data.truncated);
                            $('#ai-site-step2').show();
                            renderPageList();
                        } else {
                            const msg = (res && res.data && res.data.message) ? res.data.message : 'No pages found.';
                            $result.addClass('error').text(msg).show();
                        }
                    }).fail(function(xhr, status) {
                        $result.addClass('error').text(status === 'timeout'
                            ? 'The crawl timed out - the site took too long to respond. Try fewer pages.'
                            : 'Discovery failed. Please try again.').show();
                    }).always(function() {
                        $btn.prop('disabled', false);
                        $spinner.hide();
                        $btnText.text('Find Pages');
                    });
                });

                $(document).on('change', '#ai-site-select-all', function() {
                    $('#ai-site-page-list .ai-site-page-cb').prop('checked', $(this).is(':checked'));
                    syncTicks();
                });
                $(document).on('click', '#ai-site-page-list .ai-site-group-cb', function(e) {
                    e.stopPropagation();   // Ticking is not opening.
                    $(this).closest('details').find('.ai-site-page-cb').prop('checked', this.checked);
                    syncTicks();
                });
                $(document).on('change', '#ai-site-page-list .ai-site-page-cb', function() {
                    syncTicks();
                });

                $('#ai-site-import-btn').on('click', function() {
                    const queue = selectedPages();
                    const $result = $('#ai-site-result');
                    $result.hide().removeClass('success error').empty();
                    if (!queue.length) {
                        $result.addClass('error').text('Tick at least one page first.').show();
                        return;
                    }
                    const $btn = $(this);
                    const $spinner = $btn.find('.loader-spinner');
                    const $btnText = $btn.find('.btn-text');
                    $btn.prop('disabled', true);
                    $discoverBtn.prop('disabled', true);
                    $spinner.show();
                    $btnText.text('Importing...');

                    // v7.0.6: total is re-assignable so a retry run gets correct progress.
                    let total = queue.length;
                    let done = 0, okCount = 0, failCount = 0;
                    // v7.0.6: track failed pages so the user can retry just them.
                    const failedPages = [], copied = [];
                    const postStatus = $('#ai-site-status').val() || 'draft';
                    // v6.12.0: media download flag for the Media Library checkbox.
                    const downloadMedia = $('#ai-site-media').is(':checked') ? 1 : 0;
                    $('#ai-site-progress').show();
                    const $log = $('#ai-site-log');
                    $log.empty();

                    function setProgress() {
                        const pct = total ? Math.round((done / total) * 100) : 0;
                        $('#ai-site-progress-fill').css('width', pct + '%');
                        $('#ai-site-progress-text').text('Imported ' + done + ' of ' + total + ' pages...');
                    }
                    setProgress();

                    function importBatch() {
                        if (!queue.length) {
                            if (!downloadMedia || !copied.length) { finishImport(); return; }
                            $('#ai-site-progress-text').text('Bringing pictures, fonts and styles...');
                            bringFiles(copied, function (left) { $('#ai-site-progress-text').text(left ? 'Bringing pictures, fonts and styles... ' + left + ' left' : 'Almost done...'); }).then(function (f) { return tryPages(f.live, function (t) { $('#ai-site-progress-text').text(t); }); }).then(finishImport);
                            return;
                        }
                        const batch = queue.splice(0, 2);
                        $.ajax({
                            url: aiSiteImporter.ajax_url,
                            method: 'POST',
                            timeout: 180000,
                            data: {
                                action: 'ai_site_importer_import_site_pages',
                                nonce: aiSiteImporter.site_import_nonce,
                                pages: JSON.stringify(batch),
                                post_status: postStatus,
                                download_media: downloadMedia
                            }
                        }).done(function(res) {
                            const results = (res && res.success && res.data && res.data.results) ? res.data.results : [];
                            const byUrl = {};
                            batch.forEach(function(p) { byUrl[p.url] = p; });
                            results.forEach(function(r) {
                                done++;
                                const src = byUrl[r.url] || { title: r.url, url: r.url };
                                if (r.ok) {
                                    okCount++; copied.push(r.page_id);
                                    $log.append(
                                        $('<div class="ok"></div>').html(
                                            '\u2713 ' + escHtml(r.title || src.title) +
                                            ' &nbsp;<a href="' + escHtml(r.view_url) + '" target="_blank" rel="noopener">View</a>' +
                                            ' &nbsp;|&nbsp; <a href="' + escHtml(r.edit_url) + '">Edit</a>'
                                        )
                                    );
                                } else {
                                    failCount++;
                                    failedPages.push(src);
                                    $log.append($('<div class="fail"></div>').text('\u2717 ' + (src.title || r.url) + ' - ' + (r.message || 'failed')));
                                }
                            });
                            // Any batch page with no result line counts as failed.
                            batch.forEach(function(p) {
                                const seen = results.some(function(r) { return r.url === p.url; });
                                if (!seen) {
                                    done++;
                                    failCount++;
                                    failedPages.push(p);
                                    $log.append($('<div class="fail"></div>').text('\u2717 ' + (p.title || p.url) + ' - no response'));
                                }
                            });
                            setProgress();
                            importBatch();
                        }).fail(function(jqXHR, textStatus) {
                            // v7.0.6: surface the real cause instead of a bare "request failed".
                            let why = 'request failed';
                            if (textStatus === 'timeout') { why = 'request timed out (server took too long)'; }
                            else if (jqXHR && jqXHR.status) { why = 'server returned HTTP ' + jqXHR.status; }
                            batch.forEach(function(p) {
                                done++;
                                failCount++;
                                failedPages.push(p);
                                $log.append($('<div class="fail"></div>').text('\u2717 ' + (p.title || p.url) + ' - ' + why));
                            });
                            setProgress();
                            importBatch();
                        });
                    }

                    function finishImport() {
                        $btn.prop('disabled', false);
                        $discoverBtn.prop('disabled', false);
                        $spinner.hide();
                        $btnText.text('Import Selected');
                        updateImportBtn();
                        $('#ai-site-progress-text').text('Done: ' + okCount + ' imported, ' + failCount + ' failed.');
                        const plural = okCount === 1 ? 'page' : 'pages';
                        let html = '<strong>Import finished: ' + okCount + ' ' + plural + ' imported' + (failCount ? ', ' + failCount + ' failed' : '') + '.</strong>';
                        html += postStatus === 'publish' ? '<br>They are live now.' : '<br>They are drafts. Look at them, then publish them under Pages.';
                        if (postStatus === 'publish' && copied.length) html += '<br><button type="button" class="button" id="ai-site-front" data-id="' + copied[0] + '">Make the first page my home page</button>';
                        // v7.0.6: one-click retry for just the failed pages.
                        if (failedPages.length) {
                            html += '<br><br><button type="button" id="ai-site-retry-btn" class="button button-primary">Retry Failed (' + failedPages.length + ')</button>';
                        }
                        $result.addClass(failCount ? 'error' : 'success').html(html).show();
                        $log.scrollTop($log[0].scrollHeight);
                        $('#ai-site-retry-btn').off('click').on('click', function() {
                            // Re-queue only the failed pages and run again.
                            const retry = failedPages.slice();
                            failedPages.length = 0;
                            queue.length = 0;
                            Array.prototype.push.apply(queue, retry);
                            total = retry.length;
                            done = 0; okCount = 0; failCount = 0;
                            $result.hide().removeClass('success error').empty();
                            $btn.prop('disabled', true);
                            $discoverBtn.prop('disabled', true);
                            $spinner.show();
                            $btnText.text('Retrying...');
                            $('#ai-site-progress').show();
                            $log.empty();
                            setProgress();
                            importBatch();
                        });
                    }

                    importBatch();
                });
            }

            // Drag and Drop Zone
            const $dropZone = $('#drop-zone');
            const $fileInput = $('#site-zip');
            const $indicator = $('#file-name-indicator');

            if ($dropZone.length && $fileInput.length) {
                ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                    $dropZone.on(eventName, preventDefaults);
                });
                ['dragenter', 'dragover'].forEach(eventName => {
                    $dropZone.on(eventName, () => $dropZone.addClass('drag-over'));
                });
                ['dragleave', 'drop'].forEach(eventName => {
                    $dropZone.on(eventName, () => $dropZone.removeClass('drag-over'));
                });
                $dropZone.on('drop', function(e) {
                    const dt = e.originalEvent.dataTransfer;
                    const files = dt.files;
                    if (files.length) {
                        $fileInput[0].files = files;
                        updateFileNameIndicator(files[0].name);
                    }
                });
                $dropZone.on('click', function(e) {
                    if (e.target !== $fileInput[0]) { $fileInput.trigger('click'); }
                });
                $fileInput.on('change', function() {
                    if (this.files.length) { updateFileNameIndicator(this.files[0].name); }
                    else { $indicator.hide().text(''); }
                });
            }
            function preventDefaults(e) { e.preventDefault(); e.stopPropagation(); }
            function updateFileNameIndicator(name) { $indicator.text(name).fadeIn(200); }

            // Chunked ZIP upload (2MB chunks, base64 payloads – bypasses ModSecurity / upload_max_filesize / WAF limits).
            // Legacy form POST is kept as automatic fallback for browsers without File.slice().
            $('#importer-upload-form').on('submit', function(e) {
                if ($('#submit-btn').prop('disabled')) { e.preventDefault(); return false; }
                $('#sm-import-error').remove();
                if (!$fileInput.val() && !$fileInput[0].files.length) { return true; }
                const file = $fileInput[0].files[0];
                if (!file || !window.File || !file.slice) { return true; }
                e.preventDefault();

                const $btn = $('#submit-btn');
                const $progress = $('#upload-progress');
                const $fill = $('#progress-fill');
                const $status = $('#progress-status');
                const $percent = $('#progress-percent');

                const CHUNK_SIZE = 2 * 1024 * 1024; // 2MB per chunk
                const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
                const MAX_SESSION_RESTARTS = 1;
                const MAX_CHUNK_RETRIES = 2;
                let sessionRestarts = 0;
                let fileId = newUploadId();
                const chunkRetries = {};

                function newUploadId() {
                    return 'zip_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
                }

                $btn.prop('disabled',true).css('opacity', '0.6').css('pointer-events', 'none');
                $btn.find('.btn-text').text('Uploading ZIP...');
                $btn.find('.loader-spinner').show();
                $progress.show();

                function setProgress(pct, statusText) {
                    $fill.css('width', pct + '%');
                    $percent.text(Math.round(pct) + '%');
                    if (statusText) { $status.text(statusText); }
                }

                function failUpload(message) {
                    $btn.css('opacity', '1').css('pointer-events', 'auto');
                    $btn.prop('disabled',false);
                    $btn.find('.btn-text').text('<?php echo esc_js( __( 'Try again', 'ai-site-importer' ) ); ?>');
                    $btn.find('.loader-spinner').hide();
                    $progress.hide();
                    $('#sm-import-error').remove();
                    $('<p id="sm-import-error" class="notice notice-error inline" role="alert" style="padding:12px 14px;white-space:pre-line">').text(message || 'Upload failed. Please try again.').insertBefore($btn);
                }

                function restartUploadSession(reason) {
                    if (sessionRestarts >= MAX_SESSION_RESTARTS) {
                        failUpload((reason ? reason + '\n\n' : '') + 'The hosting server deletes parts of the upload before it is complete. Please check wp-content/uploads write permissions and hosting security rules, then try again.');
                        return;
                    }
                    sessionRestarts++;
                    fileId = newUploadId();
                    Object.keys(chunkRetries).forEach(function(key) { delete chunkRetries[key]; });
                    setProgress(0, 'Server reset the upload session. Retrying automatically...');
                    $btn.find('.btn-text').text('Retrying ZIP upload...');
                    window.setTimeout(function() { uploadChunk(0); }, 300);
                }

                function uploadChunk(index) {
                    const start = index * CHUNK_SIZE;
                    const end = Math.min(start + CHUNK_SIZE, file.size);
                    const reader = new FileReader();

                    reader.onload = function(ev) {
                        // Base64-encode the chunk payload to prevent WAF/ModSecurity rule triggers.
                        const base64 = String(ev.target.result).split(',')[1];
                        $.ajax({
                            url: aiSiteImporter.ajax_url,
                            type: 'POST',
                            timeout: 120000,
                            data: {
                                action: 'ai_site_importer_upload_chunk',
                                nonce: aiSiteImporter.upload_nonce,
                                file_id: fileId,
                                chunk_index: index,
                                total_chunks: totalChunks,
                                chunk_data: base64
                            },
                            success: function(res) {
                                if (!res || !res.success) {
                                    failUpload(res && res.data && res.data.message ? res.data.message : 'Chunk upload failed.');
                                    return;
                                }

                                // If an earlier chunk vanished between requests, do not wait
                                // until finalize to discover it. Restart the session once now.
                                const received = res.data && Number(res.data.received || 0);
                                if (index > 0 && received < (index + 1)) {
                                    restartUploadSession('The server cleared an earlier upload chunk.');
                                    return;
                                }

                                delete chunkRetries[index];
                                setProgress(((index + 1) / totalChunks) * 96, 'Uploading ZIP...');
                                if (index + 1 < totalChunks) { uploadChunk(index + 1); }
                                else { finalizeUpload(); }
                            },
                            error: function() {
                                chunkRetries[index] = (chunkRetries[index] || 0) + 1;
                                if (chunkRetries[index] <= MAX_CHUNK_RETRIES) {
                                    setProgress((index / totalChunks) * 96, 'Connection interrupted. Retrying chunk ' + (index + 1) + '...');
                                    window.setTimeout(function() { uploadChunk(index); }, 600 * chunkRetries[index]);
                                } else {
                                    failUpload('Connection error while uploading chunk ' + (index + 1) + ' of ' + totalChunks + '.');
                                }
                            }
                        });
                    };
                    reader.onerror = function() { failUpload('Could not read the selected file.'); };
                    reader.readAsDataURL(file.slice(start, end));
                }

                function finalizeUpload() {
                    setProgress(97, 'Merging ZIP & Generating Pages...');
                    $btn.find('.btn-text').text('Extracting & Generating Pages...');
                    $.ajax({
                        url: aiSiteImporter.ajax_url,
                        type: 'POST',
                        timeout: 0, // extraction can run long – no client timeout
                        data: {
                            action: 'ai_site_importer_finalize_upload',
                            nonce: aiSiteImporter.upload_nonce,
                            file_id: fileId,
                            file_name: file.name,
                            total_chunks: totalChunks,
                            exact_copy: $('#ai-site-exact-copy').prop('checked') ? '1' : '0',
                            import_media: $('#ai-site-import-media').prop('checked') ? '1' : '0',
                            blog_as_posts: $('#ai-site-blog-as-posts').prop('checked') ? '1' : '0'
                        },
                        success: function(res) {
                            if (!res || !res.success) {
                                const data = res && res.data ? res.data : {};
                                if (data.recoverable && (data.code === 'chunk_session_missing' || data.code === 'chunk_missing')) {
                                    restartUploadSession(data.message || 'The server reset the upload session.');
                                    return;
                                }
                                failUpload(data.message || 'Import failed.');
                                return;
                            }
                            setProgress(100, res.data.message || 'Import complete!');
                            $btn.find('.btn-text').text('Import Complete');
                            $btn.find('.loader-spinner').hide();
                            // What came in, and where to go from here.
                            const $done = $('<div class="sm-import-done" role="status" tabindex="-1">').append(
                                $('<h2>').text('<?php echo esc_js( __( 'Your website is here', 'ai-site-importer' ) ); ?>'),
                                $('<p>').text(res.data.message || ''),
                                $('<p>').append(
                                    $('<a class="button button-primary button-hero" target="_blank" rel="noopener">').attr('href', <?php echo wp_json_encode( home_url( '/' ) ); ?>).text('<?php echo esc_js( __( 'See the website', 'ai-site-importer' ) ); ?>'), ' ',
                                    $('<a class="button button-hero">').attr('href', <?php echo wp_json_encode( admin_url( 'admin.php?page=ai-site-edit-pages' ) ); ?>).text('<?php echo esc_js( __( 'Change its pages', 'ai-site-importer' ) ); ?>'), ' ',
                                    $('<a class="button-link">').attr('href', window.location.href).text('<?php echo esc_js( __( 'Import another ZIP', 'ai-site-importer' ) ); ?>')));
                            $('#importer-upload-form').replaceWith($done); $done.trigger('focus');
                        },
                        error: function() {
                            failUpload('Server error while processing the ZIP. The upload reached the server, but final processing failed.');
                        }
                    });
                }

                uploadChunk(0);
            });

            /* These used to sit inside the upload form's submit callback, so
               they were only wired up after a ZIP had been submitted on that
               same page load. On a screen with no upload form - which is now
               every screen they appear on - clicking them did nothing at all,
               and left no error behind to explain why. */
            // --- Media Check / Fix Media -------------------------------
            var mediaStatusLabels = {
                'ok': ['Working', '#059669'],
                'missing': ['File not on server', '#dc2626'],
                'local-path': ['Points to your PC', '#dc2626'],
                'unresolved': ['Path not rewritten', '#dc2626'],
                'external': ['External site', '#b45309'],
                'unknown': ['Unknown', '#6b7280']
            };

            function esc(text) { return $('<div>').text(text == null ? '' : text).html(); }

            function renderMediaReport(d) {
                var $out = $('#media-check-results');

                if (!d.total) {
                    $out.html('<p style="font-size:13px;color:#6b7280;">No images or videos found on this page.</p>');
                    return;
                }

                var html = '<p style="font-size:13px;margin:0 0 10px;">' +
                    '<strong>' + d.total + '</strong> media files referenced, ' +
                    '<strong style="color:' + (d.missing ? '#dc2626' : '#059669') + '">' + d.missing + '</strong> broken';

                if (d.missing) {
                    html += ', <strong style="color:#059669">' + d.repairable + '</strong> of those can be fixed automatically';
                }
                html += '.</p>';

                if (d.missing && d.repairable) {
                    html += '<p style="font-size:13px;margin:0 0 12px;color:#b45309;">Click <strong>Fix Media</strong> to reconnect them.</p>';
                } else if (d.missing && !d.repairable) {
                    html += '<p style="font-size:13px;margin:0 0 12px;color:#b45309;">None of the broken files exist in your import folder, which means they were never inside the ZIP. Re-export your site with the image and video files included, then import it again.</p>';
                }

                html += '<div style="max-height:340px;overflow:auto;border:1px solid #e5e7eb;border-radius:8px;">';
                html += '<table style="width:100%;border-collapse:collapse;font-size:12px;">';

                d.items.forEach(function (item) {
                    var meta = mediaStatusLabels[item.status] || mediaStatusLabels.unknown;
                    html += '<tr style="border-bottom:1px solid #f1f5f9;vertical-align:top;">' +
                        '<td style="padding:8px 10px;white-space:nowrap;color:' + meta[1] + ';font-weight:600;">' + meta[0] + '</td>' +
                        '<td style="padding:8px 10px;white-space:nowrap;color:#5b6474;">' + esc(item.kind) + '</td>' +
                        '<td style="padding:8px 10px;word-break:break-all;color:#374151;">' + esc(item.url) +
                        (item.note ? '<div style="color:#6b7280;margin-top:3px;">' + esc(item.note) + '</div>' : '') +
                        '</td></tr>';
                });

                html += '</table></div>';
                $out.html(html);
            }

            function runMediaAction(action, $btn, busyText, idleText, onDone) {
                var pageId = $('#media-check-page').val();
                var $out = $('#media-check-results');

                if (!pageId) {
                    $out.html('<p style="color:#dc2626;font-size:13px;">No imported pages found. Import a site first.</p>');
                    return;
                }

                $btn.prop('disabled', true).find('.btn-text').text(busyText);

                $.post(aiSiteImporter.ajax_url, {
                    action: action,
                    nonce: aiSiteImporter.nonce,
                    page_id: pageId
                }).done(function (res) {
                    $btn.prop('disabled', false).find('.btn-text').text(idleText);

                    if (!res || !res.success) {
                        $out.html('<p style="color:#dc2626;font-size:13px;">' + esc((res && res.data && res.data.message) || 'Request failed.') + '</p>');
                        return;
                    }
                    onDone(res.data);
                }).fail(function () {
                    $btn.prop('disabled', false).find('.btn-text').text(idleText);
                    $out.html('<p style="color:#dc2626;font-size:13px;">Connection error. The page may be very large - try again.</p>');
                });
            }

            $('#media-check-btn').on('click', function () {
                $('#media-check-results').html('<p style="color:#6b7280;font-size:13px;">Checking every image and video on this page...</p>');
                runMediaAction('ai_site_importer_media_report', $(this), 'Scanning...', 'Scan Page', renderMediaReport);
            });

            $('#media-fix-btn').on('click', function () {
                var $btn = $(this);
                $('#media-check-results').html('<p style="color:#6b7280;font-size:13px;">Reconnecting files and adding them to the Media Library...</p>');

                runMediaAction('ai_site_importer_fix_media', $btn, 'Fixing...', 'Fix Media', function (d) {
                    var html = '<p style="font-size:13px;margin:0 0 10px;color:#059669;"><strong>' + esc(d.message) + '</strong></p>';

                    if (d.remaining) {
                        html += '<p style="font-size:13px;margin:0 0 10px;color:#b45309;">' + d.remaining +
                            ' file(s) were left for the next run so the server would not time out - click <strong>Fix Media</strong> again to finish them.</p>';
                    }

                    if (d.unfixable && d.unfixable.length) {
                        html += '<p style="font-size:13px;margin:0 0 8px;color:#b45309;">' + d.unfixable.length +
                            ' file(s) could not be fixed because they are not in your import folder at all - they were never inside the ZIP:</p>' +
                            '<div style="max-height:200px;overflow:auto;border:1px solid #e5e7eb;border-radius:8px;padding:10px;font-size:12px;color:#374151;">';
                        d.unfixable.forEach(function (u) {
                            html += '<div style="word-break:break-all;margin-bottom:5px;">' + esc(u) + '</div>';
                        });
                        html += '</div>';
                    }

                    html += '<p style="font-size:12px;color:#6b7280;margin:12px 0 0;">Now reload the live page to see the result.</p>';
                    $('#media-check-results').html(html);
                });
            });

            // --- Clear caches (Tools) ----------------------------------
            $('#ais-cache-purge-btn').on('click', function () {
                var $btn = $(this);
                var idle = $btn.find('.btn-text').text();
                var $out = $('#ais-cache-result');

                $btn.prop('disabled', true).find('.btn-text').text('Clearing...');
                $out.css('color', '#6b7280').text('Clearing every cache on this site...');

                $.post(aiSiteImporter.ajax_url, {
                    action: 'ai_site_importer_purge_cache',
                    nonce: aiSiteImporter.nonce
                }).done(function (res) {
                    $btn.prop('disabled', false).find('.btn-text').text(idle);
                    if (!res || !res.success) {
                        $out.css('color', '#dc2626').text((res && res.data && res.data.message) || 'Could not clear the caches.');
                        return;
                    }
                    $out.css('color', '#059669').text(res.data.message);
                }).fail(function () {
                    $btn.prop('disabled', false).find('.btn-text').text(idle);
                    $out.css('color', '#dc2626').text('Connection error.');
                });
            });

            // --- Global Header & Footer --------------------------------
            $('#parts-build-btn').on('click', function () {
                var $btn = $(this);
                var idle = $btn.find('.btn-text').text();
                var $out = $('#parts-results');
                var wanted = [];

                if ($('#parts-want-header').prop('checked')) { wanted.push('header'); }
                if ($('#parts-want-footer').prop('checked')) { wanted.push('footer'); }

                if (!wanted.length) {
                    $out.html('<p style="color:#dc2626;font-size:13px;">Tick the header, the footer, or both.</p>');
                    return;
                }

                var sourceId = $('#parts-source-page').val();
                if (!sourceId) {
                    $out.html('<p style="color:#dc2626;font-size:13px;">No imported pages found. Import a site first.</p>');
                    return;
                }

                $btn.prop('disabled', true).find('.btn-text').text('Working...');
                $out.html('<p style="color:#6b7280;font-size:13px;">Reading the header and footer, then linking every page...</p>');

                $.post(aiSiteImporter.ajax_url, {
                    action: 'ai_site_importer_build_parts',
                    nonce: aiSiteImporter.nonce,
                    source_id: sourceId,
                    parts: wanted
                }).done(function (res) {
                    $btn.prop('disabled', false).find('.btn-text').text(idle);

                    if (!res || !res.success) {
                        $out.html('<p style="color:#dc2626;font-size:13px;">' + esc((res && res.data && res.data.message) || 'Could not create the shared parts.') + '</p>');
                        return;
                    }

                    $out.html('<p style="color:#059669;font-size:13px;"><strong>' + esc(res.data.message) + '</strong></p>' +
                        '<p style="font-size:12px;color:#6b7280;margin:8px 0 0;">Open any page in the visual editor to edit the shared header or footer.</p>');
                    setTimeout(function () { location.reload(); }, 2200);
                }).fail(function () {
                    $btn.prop('disabled', false).find('.btn-text').text(idle);
                    $out.html('<p style="color:#dc2626;font-size:13px;">Connection error.</p>');
                });
            });

            $('#parts-detach-btn').on('click', async function () {
                if (!await smwpSure('Every page gets its own header and footer back. They stop being shared.', 'Give each page its own')) return;

                var $btn = $(this);
                var $out = $('#parts-results');
                $btn.prop('disabled', true).text('Switching off...');

                $.post(aiSiteImporter.ajax_url, {
                    action: 'ai_site_importer_detach_parts',
                    nonce: aiSiteImporter.nonce
                }).done(function (res) {
                    if (!res || !res.success) {
                        $btn.prop('disabled', false).text('Switch off & give every page its own copy back');
                        $out.html('<p style="color:#dc2626;font-size:13px;">' + esc((res && res.data && res.data.message) || 'Could not switch off.') + '</p>');
                        return;
                    }
                    $out.html('<p style="color:#059669;font-size:13px;">' + esc(res.data.message) + '</p>');
                    setTimeout(function () { location.reload(); }, 1800);
                }).fail(function () {
                    $btn.prop('disabled', false).text('Switch off & give every page its own copy back');
                    $out.html('<p style="color:#dc2626;font-size:13px;">Connection error.</p>');
                });
            });


            // --- Parts repairs (v6.5.1) ----------------------------------
            async function partsRepair(actionName, confirmText) {
                var $out = $('#parts-repair-results');
                if (confirmText && !await smwpSure(confirmText)) {
                    return;
                }
                $out.html('<p style="color:#6b7280;font-size:13px;">Working...</p>');
                $.post(aiSiteImporter.ajax_url, {
                    action: actionName,
                    nonce: aiSiteImporter.nonce
                }).done(function (res) {
                    if (!res || !res.success) {
                        $out.html('<p style="color:#dc2626;font-size:13px;">' + esc((res && res.data && res.data.message) || 'Repair failed.') + '</p>');
                        return;
                    }
                    $out.html('<p style="color:#059669;font-size:13px;"><strong>' + esc(res.data.message) + '</strong></p>');
                    setTimeout(function () { location.reload(); }, 2200);
                }).fail(function () {
                    $out.html('<p style="color:#dc2626;font-size:13px;">Connection error.</p>');
                });
            }

            $('#parts-repair-sessions-btn').on('click', function () {
                partsRepair('ai_site_importer_parts_repair_sessions');
            });
            $('#parts-reset-linkage-btn').on('click', function () {
                partsRepair(
                    'ai_site_importer_parts_reset_linkage',
                    'Drop the stored shared header/footer and adopt fresh ones from your pages? The current copies are kept as a one-step undo.'
                );
            });
            $('#parts-restore-prev-btn').on('click', function () {
                partsRepair('ai_site_importer_parts_restore_previous');
            });


            // --- Repair icon codes -------------------------------------
            $('#repair-icons-btn').on('click', function () {
                var $btn = $(this);
                var $out = $('#repair-icons-results');

                $btn.prop('disabled', true).find('.btn-text').text('Repairing...');
                $out.html('<p style="color:#6b7280;font-size:13px;">Checking every imported page for icon codes that lost their backslash...</p>');

                $.post(aiSiteImporter.ajax_url, {
                    action: 'ai_site_importer_repair_icons',
                    nonce: aiSiteImporter.nonce
                }).done(function (res) {
                    $btn.prop('disabled', false).find('.btn-text').text('Repair All Pages');

                    if (!res || !res.success) {
                        $out.html('<p style="color:#dc2626;font-size:13px;">' + esc((res && res.data && res.data.message) || 'Repair failed.') + '</p>');
                        return;
                    }

                    $out.html('<p style="font-size:13px;color:' + (res.data.icons ? '#059669' : '#6b7280') + ';"><strong>' +
                        esc(res.data.message) + '</strong></p>');
                }).fail(function () {
                    $btn.prop('disabled', false).find('.btn-text').text('Repair All Pages');
                    $out.html('<p style="color:#dc2626;font-size:13px;">Connection error.</p>');
                });
            });


            // Expand history pages
            $('.history-list').on('click', '.expand-btn', function(e) {
                e.preventDefault();
                const $btn = $(this);
                $btn.toggleClass('active');
                $btn.closest('.history-item').find('.item-pages-list').slideToggle(300);
            });

            // Delete import row via AJAX
            $('.history-list').on('click', '.delete-btn', async function(e) {
                e.preventDefault();
                const $btn = $(this);
                const siteId = $btn.data('id');
                const $row = $('#import-row-' + siteId);
                if (!await smwpSure(aiSiteImporter.confirm, 'Delete')) { return; }
                $btn.prop('disabled', true).css('opacity', '0.5');
                $.ajax({
                    url: aiSiteImporter.ajax_url,
                    type: 'POST',
                    data: { action: 'ai_site_importer_delete_import', site_id: siteId, nonce: aiSiteImporter.nonce },
                    success: function(response) {
                        if (response.success) {
                            $row.css('background', 'rgba(239, 68, 68, 0.15)');
                            $row.fadeOut(500, function() { $(this).remove(); $('#sm-import-history .counter-badge').text($('.history-item').length); if ($('.history-item').length === 0) { window.location.reload(); } });
                        } else { smwpSay(response.data.message || 'Error occurred during deletion.'); $btn.prop('disabled', false).css('opacity', '1'); }
                    },
                    error: function() { smwpSay('No connection. Nothing was changed. Try again.'); $btn.prop('disabled', false).css('opacity', '1'); }
                });
            });

            // Responsive Toggle (Bulk - all pages in import)
            $('.history-list').on('click', '.responsive-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const $btn = $(this);
                const session = $btn.data('session');
                const pageIds = $btn.data('page-ids');
                const isCurrentlyActive = $btn.hasClass('active');
                const enableVal = isCurrentlyActive ? '0' : '1';

                $btn.css('opacity', '0.5');
                $.ajax({
                    url: aiSiteImporter.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'ai_site_importer_toggle_responsive_bulk',
                        session_id: session,
                        enable: enableVal,
                        nonce: aiSiteImporter.nonce
                    },
                    success: function(response) {
                        $btn.css('opacity', '1');
                        if (response.success) {
                            if (enableVal === '1') {
                                $btn.addClass('active');
                                $btn.css('color', '#10b981');
                                $btn.css('background', 'rgba(16, 185, 129, 0.15)');
                            } else {
                                $btn.removeClass('active');
                                $btn.css('color', '');
                                $btn.css('background', '');
                            }
                            if (pageIds && Array.isArray(pageIds)) {
                                pageIds.forEach(function(pid) {
                                    const $singleToggle = $('.responsive-toggle-single[data-page-id="' + pid + '"]');
                                    if ($singleToggle.length) {
                                        $singleToggle.data('enabled', enableVal);
                                        $singleToggle.find('span').css('color', enableVal === '1' ? '#10b981' : '#64748b');
                                        $singleToggle.find('span').text(enableVal === '1' ? '✓ Responsive' : '📱 Responsive');
                                    }
                                });
                            }
                        } else {
                            smwpSay(response.data.message || 'Error toggling responsive.');
                        }
                    },
                    error: function() {
                        $btn.css('opacity', '1');
                        smwpSay('No connection. Nothing was changed. Try again.');
                    }
                });
            });

            // Responsive Toggle (Single Page)
            $('.history-list').on('click', '.responsive-toggle-single', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const $btn = $(this);
                const pageId = $btn.data('page-id');
                const isEnabled = $btn.data('enabled');
                const enableVal = isEnabled ? '0' : '1';

                $btn.css('opacity', '0.5');
                $.ajax({
                    url: aiSiteImporter.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'ai_site_importer_toggle_responsive',
                        page_id: pageId,
                        enable: enableVal,
                        nonce: aiSiteImporter.nonce
                    },
                    success: function(response) {
                        $btn.css('opacity', '1');
                        if (response.success) {
                            $btn.data('enabled', enableVal);
                            $btn.find('span').css('color', enableVal === '1' ? '#10b981' : '#64748b');
                            $btn.find('span').text(enableVal === '1' ? '✓ Responsive' : '📱 Responsive');
                        } else {
                            smwpSay(response.data.message || 'Error toggling responsive.');
                        }
                    },
                    error: function() {
                        $btn.css('opacity', '1');
                        smwpSay('No connection. Nothing was changed. Try again.');
                    }
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Point freshly imported pages at the shared header/footer, if one is set
     * up. Without this a later import would quietly go back to carrying its
     * own private copies.
     *
     * @return int Pages linked.
     */
    private function link_new_pages_to_parts( $page_ids ) {
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return 0;
        }
        if ( ! AI_Site_Importer_Parts::is_active( 'header' ) && ! AI_Site_Importer_Parts::is_active( 'footer' ) ) {
            return 0;
        }

        $linked = 0;
        foreach ( (array) $page_ids as $pid ) {
            if ( ! empty( AI_Site_Importer_Parts::link_page( $pid ) ) ) {
                $linked++;
            }
        }

        return $linked;
    }

    /**
     * Put every media file of an import into the Media Library.
     *
     * Runs after the pages exist, so the alt text and titles written in the
     * HTML can be carried across to the attachments.
     *
     * @return array {added, skipped, remaining, failed}
     */
    private function register_import_media( $root_dir_path, $page_ids, $budget = 30.0 ) {
        if ( ! class_exists( 'AI_Site_Importer_Media_Library' ) ) {
            return array( 'added' => 0, 'skipped' => 0, 'remaining' => 0, 'failed' => 0 );
        }

        $meta_map = array();
        foreach ( (array) $page_ids as $pid ) {
            $page = get_post( $pid );
            if ( ! $page ) {
                continue;
            }
            $meta_map = AI_Site_Importer_Media_Library::harvest_media_meta( $page->post_content, $meta_map );
            $meta_map = AI_Site_Importer_Media_Library::harvest_media_meta(
                (string) get_post_meta( $pid, '_ai_site_importer_head', true ),
                $meta_map
            );
        }

        return AI_Site_Importer_Media_Library::register_folder( $root_dir_path, $meta_map, $budget );
    }

    /**
     * One sentence about what reached the Media Library, for the import notice.
     */
    private function media_library_notice( $stats ) {
        if ( empty( $stats['added'] ) && empty( $stats['remaining'] ) ) {
            return '';
        }

        $text = sprintf(
            /* translators: %d: number of files added to the Media Library */
            __( '%d media files were added to the Media Library with their alt text and titles.', 'ai-site-importer' ),
            (int) $stats['added']
        );

        if ( ! empty( $stats['remaining'] ) ) {
            $text .= ' ' . sprintf(
                /* translators: %d: number of files still to process */
                __( '%d more are still waiting - open Media Check on the dashboard and press Fix Media to finish them.', 'ai-site-importer' ),
                (int) $stats['remaining']
            );
        }

        return $text;
    }

    public function handle_zip_upload() {
        if ( ! isset( $_POST['ai_site_importer_nonce'] ) || empty( $_FILES['site_zip'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( $_POST['ai_site_importer_nonce'], 'ai_site_importer_upload' ) ) {
            wp_die( __( 'Security check failed.', 'ai-site-importer' ) );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'You do not have permission to upload sites.', 'ai-site-importer' ) );
        }
        if ( empty( $_FILES['site_zip']['name'] ) ) {
            $this->set_admin_notice( 'error', __( 'Please choose a valid ZIP file to upload.', 'ai-site-importer' ) );
            return;
        }
        $filename = $_FILES['site_zip']['name'];
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        if ( $ext !== 'zip' ) {
            $this->set_admin_notice( 'error', __( 'Only .zip files are allowed.', 'ai-site-importer' ) );
            return;
        }
        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $uploaded_file = wp_handle_upload( $_FILES['site_zip'], array( 'test_form' => false ) );
        if ( isset( $uploaded_file['error'] ) ) {
            $this->set_admin_notice( 'error', sprintf( __( 'Upload failed: %s', 'ai-site-importer' ), $uploaded_file['error'] ) );
            return;
        }
        $extractor = new AI_Site_Importer_Extractor();
        $parser = new AI_Site_Importer_Parser();
        $session_id = 'site_' . uniqid();
        $zip_path = $uploaded_file['file'];
        $extraction = $extractor->extract_zip( $zip_path, $filename, empty( $_POST['smwp_import_format'] ) ? null : sanitize_key( wp_unslash( $_POST['smwp_import_format'] ) ) );
        @unlink( $zip_path );
        if ( is_wp_error( $extraction ) ) {
            $this->set_admin_notice( 'error', $extraction->get_error_message() );
            return;
        }
        $exact_mode    = ( isset( $_POST['ai_site_exact_copy'] ) && $_POST['ai_site_exact_copy'] === '1' );
        $import_media  = ( isset( $_POST['ai_site_import_media'] ) && $_POST['ai_site_import_media'] === '1' );
        $blog_as_posts = ( isset( $_POST['ai_site_blog_as_posts'] ) && $_POST['ai_site_blog_as_posts'] === '1' );

        // v8.2.0: paired SiteMirror packages are manifest-first. The manifest
        // is the authority list, so framework shells, abandoned templates and
        // utility HTML do not become WordPress pages just because they exist
        // somewhere inside the ZIP.
        $import_plan = class_exists( 'AI_Site_Importer_SiteMirror_Package' )
            ? AI_Site_Importer_SiteMirror_Package::import_plan( $extraction['dir_path'] )
            : array( 'detected' => false, 'files' => array(), 'skipped' => array() );
        if ( ! empty( $import_plan['detected'] ) && empty( $import_plan['files'] ) ) {
            $extractor->delete_dir( $extraction['dir_path'] );
            $this->set_admin_notice( 'error', __( 'The SiteMirror package did not contain any authoritative, meaningful pages to import. Re-export the site after Discovery completes.', 'ai-site-importer' ) );
            return;
        }

        // Exact-copy imports do not need expensive JS menu inference. Real
        // WordPress navigation is restored from the SiteMirror manifest.
        $js_parser = null;
        $js_menu_data = array();
        if ( ! $exact_mode ) {
            $js_parser = new AI_Site_Importer_JS_Data_Parser();
            $js_menu_data = $js_parser->scan_and_parse( $extraction['dir_path'] );
        }
        $parser_options = array();
        if ( ! empty( $import_plan['detected'] ) ) {
            $parser_options['only_files'] = (array) $import_plan['files'];
        }
        if ( class_exists( 'AI_Site_Importer_Site_Setup' ) && empty( $import_plan['detected'] ) ) {
            $session_id = AI_Site_Importer_Site_Setup::session_for( $extraction['dir_path'], $session_id, $parser_options );
        }
        $pages_created = $parser->import_pages( $extraction['dir_path'], $extraction['url'], $session_id, '', $js_menu_data, $exact_mode, $import_media, $blog_as_posts, $parser_options );
        if ( empty( $pages_created ) ) {
            $extractor->delete_dir( $extraction['dir_path'] );
            $this->set_admin_notice( 'error', __( 'No HTML files were found inside the uploaded ZIP folder.', 'ai-site-importer' ) );
            return;
        }
        $sitemirror_package = class_exists( 'AI_Site_Importer_SiteMirror_Package' )
            ? AI_Site_Importer_SiteMirror_Package::apply( $extraction['dir_path'], $session_id, $pages_created )
            : array( 'detected' => false );
        $history = get_option( '_ai_site_importer_history', array() );
        $history[ $session_id ] = array(
            'folder_name'  => $extraction['folder_name'],
            'source_name'  => preg_replace( '/-[a-f0-9]{13}$/i', '', $extraction['folder_name'] ),
            'package_type' => ! empty( $sitemirror_package['detected'] ) ? 'migration' : 'html',
            'import_date'  => current_time( 'mysql' ),
            'pages'        => $pages_created,
            'homepage_set' => false,
        );
        update_option( '_ai_site_importer_history', $history );

        $media_stats = $import_media
            ? $this->register_import_media(
                isset( $extraction['root_dir_path'] ) ? $extraction['root_dir_path'] : $extraction['dir_path'],
                $pages_created
            )
            : array( 'added' => 0, 'skipped' => 0, 'remaining' => 0, 'failed' => 0 );

        $parts_linked = $this->link_new_pages_to_parts( array_keys( $pages_created ) );

        // A freshly imported "404" or "Coming Soon" page is only useful once
        // WordPress actually routes to it, so claim the empty slots now.
        $template_slots = class_exists( 'AI_Site_Importer_Templates' )
            ? AI_Site_Importer_Templates::auto_assign( array_keys( $pages_created ) )
            : array();

        // Three caches are now serving the previous site - the server's, the
        // caching plugin's and Cloudflare's. Clearing them by hand after
        // every import is not a workflow anybody keeps up.
        $purged = class_exists( 'AI_Site_Importer_Cache' ) ? AI_Site_Importer_Cache::purge_all() : array();

        $notice_msg = sprintf( __( 'Successfully imported %d pages! Check them in the Pages panel.', 'ai-site-importer' ), count( $pages_created ) );
        if ( ! empty( $sitemirror_package['detected'] ) ) {
            $notice_msg .= ' ' . sprintf( __( 'SiteMirror package detected: %d routes restored with SEO/AEO metadata and AI-readable page context.', 'ai-site-importer' ), (int) $sitemirror_package['updated'] );
            if ( ! empty( $sitemirror_package['route_mismatches'] ) ) {
                $notice_msg .= ' ' . sprintf( __( '%d route paths changed; automatic 301 fallbacks were created to protect old URLs.', 'ai-site-importer' ), (int) $sitemirror_package['route_mismatches'] );
            }
            if ( ! empty( $sitemirror_package['navigation_items'] ) ) {
                $notice_msg .= ' ' . sprintf( __( '%d navigation items were restored and internal links were remapped to the new site.', 'ai-site-importer' ), (int) $sitemirror_package['navigation_items'] );
            }
            if ( ! empty( $sitemirror_package['sitemap_url'] ) ) {
                $notice_msg .= ' ' . sprintf( __( 'Sitemap ready: %s', 'ai-site-importer' ), esc_url( $sitemirror_package['sitemap_url'] ) );
            }
            if ( ! empty( $sitemirror_package['superseded_pages'] ) ) {
                $notice_msg .= ' ' . sprintf( __( '%d older duplicate/obsolete SiteMirror pages from the same source were moved to Trash.', 'ai-site-importer' ), (int) $sitemirror_package['superseded_pages'] );
            }
            if ( ! empty( $import_plan['detected'] ) && ! empty( $import_plan['skipped'] ) ) {
                $notice_msg .= ' ' . sprintf( __( '%d blank, utility or non-authoritative HTML files were ignored.', 'ai-site-importer' ), count( $import_plan['skipped'] ) );
            }
        }
        if ( ! empty( $template_slots ) ) {
            $slot_labels = array();
            $all_slots   = AI_Site_Importer_Templates::slots();
            foreach ( array_keys( $template_slots ) as $slot_key ) {
                if ( isset( $all_slots[ $slot_key ]['label'] ) ) {
                    $slot_labels[] = $all_slots[ $slot_key ]['label'];
                }
            }
            if ( ! empty( $slot_labels ) ) {
                $notice_msg .= ' ' . sprintf(
                    /* translators: %s: comma separated template names */
                    __( 'Assigned automatically as site templates: %s.', 'ai-site-importer' ),
                    implode( ', ', $slot_labels )
                );
            }
        }

        if ( $parts_linked ) {
            $notice_msg .= ' ' . sprintf(
                /* translators: %d: number of pages */
                __( '%d of them now use your global header and footer.', 'ai-site-importer' ),
                $parts_linked
            );
        }
        $media_note = $this->media_library_notice( $media_stats );
        if ( $media_note ) {
            $notice_msg .= ' ' . $media_note;
        }
        if ( ! empty( $purged ) ) {
            $notice_msg .= ' ' . sprintf(
                /* translators: %s: comma separated cache names */
                __( 'Caches cleared: %s.', 'ai-site-importer' ),
                implode( ', ', $purged )
            );
        }
        if ( ! empty( $extraction['repaired_paths'] ) ) {
            $notice_msg .= ' ' . sprintf(
                /* translators: %d: number of files whose folder path was rebuilt */
                __( 'Note: your ZIP stored Windows-style paths, so %d asset files were moved back into their real folders.', 'ai-site-importer' ),
                (int) $extraction['repaired_paths']
            );
        }
        if ( ! empty( $extraction['skipped_server_files'] ) ) {
            $notice_msg .= ' ' . sprintf(
                /* translators: %d: number of unsafe/server-side files skipped */
                __( 'Security: %d server-side/executable files were skipped and were never extracted. Static HTML/CSS/JS/assets were imported normally.', 'ai-site-importer' ),
                (int) $extraction['skipped_server_files']
            );
        }
        if ( $js_parser && $js_parser->has_menu_data() && ! $exact_mode ) {
            $notice_msg .= ' ' . sprintf( __( '(%d menu items converted to native blocks)', 'ai-site-importer' ), count( $js_menu_data ) );
        }
        $this->set_admin_notice( 'success', $notice_msg );
    }

    /* ==========================================================================
       CHUNKED ZIP UPLOAD – AJAX (2MB chunks, base64 payloads)
       Bypasses ModSecurity / upload_max_filesize / execution-limit blocks.
       ========================================================================== */

    private function chunk_upload_limits() {
        @ini_set( 'memory_limit', '512M' );
        @ini_set( 'max_execution_time', '600' );
        @set_time_limit( 600 );
    }

    /**
     * Return the persistent SiteMirror upload staging directory.
     *
     * v8.1.2 deliberately avoids executable files inside wp-content/uploads.
     * Some managed-host security scanners quarantine an uploads subdirectory
     * when they see index.php beside temporary chunks. That can make the next
     * AJAX request report "Chunk folder not found" even though the previous
     * request succeeded.
     *
     * @param string $file_id Client upload session id.
     * @return string|WP_Error
     */
    private function chunk_upload_dir( $file_id = '' ) {
        $upload_dir = wp_upload_dir();
        if ( ! empty( $upload_dir['error'] ) ) {
            return new WP_Error( 'upload_dir_error', $upload_dir['error'] );
        }

        $base = trailingslashit( $upload_dir['basedir'] ) . 'ai-zone-sitemirror-staging/';
        if ( ! wp_mkdir_p( $base ) ) {
            return new WP_Error( 'chunk_root_error', __( 'Could not create the SiteMirror upload staging folder.', 'ai-site-importer' ) );
        }

        // Never create PHP/executable files in uploads. index.html protects
        // directory browsing on servers where .htaccess is ignored.
        if ( ! file_exists( $base . 'index.html' ) ) {
            @file_put_contents( $base . 'index.html', '<!doctype html><title></title>' );
        }
        if ( ! file_exists( $base . '.htaccess' ) ) {
            @file_put_contents( $base . '.htaccess', "Options -Indexes
<FilesMatch \"\.(smchunk|uploading|json)$\">
  Require all denied
</FilesMatch>
" );
        }

        if ( ! empty( $file_id ) ) {
            $base .= sanitize_key( $file_id ) . '/';
        }
        return $base;
    }

    private function delete_chunk_dir( $dir_path ) {
        if ( ! is_dir( $dir_path ) ) { return; }
        $items = array_diff( scandir( $dir_path ), array( '.', '..' ) );
        foreach ( $items as $item ) {
            $path = $dir_path . DIRECTORY_SEPARATOR . $item;
            if ( is_dir( $path ) ) {
                $this->delete_chunk_dir( $path );
            } else {
                @unlink( $path );
            }
        }
        @rmdir( $dir_path );
    }

    /**
     * v6.10.0: import a page straight from a live URL - the missing piece for
     * AI builders (Lovable, v0, Bolt) that publish to a URL instead of handing
     * over a ZIP of built HTML. One round trip: the server fetches the page
     * and runs it through the exact-copy pipeline, so what you see on the
     * source site is what lands in WordPress.
     *
     * Assets (stylesheets, scripts, images, fonts) hotlink to the source site,
     * which is what keeps a Next.js export pixel-identical without downloading
     * its whole /_next folder. For a fully self-hosted copy, use ZIP import.
     */
    public function ajax_import_url() {
        check_ajax_referer( 'ai_site_importer_url_import', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ai-site-importer' ) ) );
        }

        $url = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '';
        if ( empty( $url ) || ! preg_match( '#^https?://#i', $url ) ) {
            wp_send_json_error( array( 'message' => __( 'Please enter a valid http(s) URL.', 'ai-site-importer' ) ) );
        }

        $page_title = isset( $_POST['page_title'] ) ? sanitize_text_field( wp_unslash( $_POST['page_title'] ) ) : '';
        $post_status = isset( $_POST['post_status'] ) ? sanitize_text_field( wp_unslash( $_POST['post_status'] ) ) : 'draft';
        // v6.12.0: "Download images & media into my Media Library" checkbox.
        $download_media = ! empty( $_POST['download_media'] );

        $got = AI_Site_Importer_Copier::fetch( $url, 45 );
        if ( is_wp_error( $got ) ) {
            wp_send_json_error( array( 'message' => $got->get_error_message() ) );
        }
        $page_id = AI_Site_Importer_Copier::page( $got['html'], $got['url'], array( 'page_title' => $page_title, 'post_status' => $post_status ) );
        if ( is_wp_error( $page_id ) ) {
            wp_send_json_error( array( 'message' => $page_id->get_error_message() ) );
        }
        if ( ! $download_media ) {
            delete_post_meta( $page_id, AI_Site_Importer_Copier::TODO );
        }
        /* translators: %s: page title */
        $message = sprintf( __( '"%s" is copied.', 'ai-site-importer' ), html_entity_decode( get_the_title( $page_id ), ENT_QUOTES, 'UTF-8' ) );

        wp_send_json_success( array(
            'post_id'    => $page_id,
            'post_title' => get_the_title( $page_id ),
            'edit_url'   => admin_url( 'admin.php?page=ai-site-editor&post_id=' . $page_id ),
            'view_url'   => get_permalink( $page_id ),
            'message'    => $message,
        ) );
    }

    /**
     * v6.11.0: fetch a URL and return its HTML body, or a WP_Error.
     * Shared by single-URL import, site discovery and batch import.
     *
     * @param string $url     The URL to fetch.
     * @param int    $timeout Request timeout in seconds.
     * @return string|WP_Error
     */
    private function fetch_url_html( $url, $timeout = 45 ) {
        $response = ( apply_filters( 'ais_allow_private_fetch', false, $url ) ? 'wp_remote_get' : 'wp_safe_remote_get' )( $url, array(
            'timeout'     => (int) $timeout,
            'redirection' => 5,
            'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'sslverify'  => true,
            'headers'     => array(
                'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.5',
                'Accept-Encoding' => 'identity',
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'fetch_failed',
                sprintf(
                    /* translators: %s: fetch error message */
                    __( 'Could not fetch the URL: %s', 'ai-site-importer' ),
                    $response->get_error_message()
                )
            );
        }

        $status_code = (int) wp_remote_retrieve_response_code( $response );
        if ( $status_code < 200 || $status_code >= 400 ) {
            return new WP_Error(
                'bad_status',
                sprintf(
                    /* translators: %d: HTTP status code */
                    __( 'The URL returned HTTP %d.', 'ai-site-importer' ),
                    $status_code
                )
            );
        }

        $html = (string) wp_remote_retrieve_body( $response );
        if ( strlen( trim( $html ) ) < 100 || false === stripos( $html, '<' ) ) {
            return new WP_Error( 'not_html', __( 'The URL did not return an HTML page.', 'ai-site-importer' ) );
        }

        return $html;
    }

    /**
     * v6.11.0: AJAX - crawl one website (same origin only) and return the
     * pages it found, so the user can tick which ones to import.
     */
    public function ajax_discover_site() {
        check_ajax_referer( 'ai_site_importer_site_import', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ai-site-importer' ) ) );
        }

        $url = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : '';
        if ( empty( $url ) || ! preg_match( '#^https?://#i', $url ) ) {
            wp_send_json_error( array( 'message' => __( 'Please enter a valid http(s) URL.', 'ai-site-importer' ) ) );
        }
        if ( ! $this->is_crawl_url_safe( $url ) ) {
            wp_send_json_error( array( 'message' => __( 'That address is not allowed for security reasons.', 'ai-site-importer' ) ) );
        }

        $max_pages = isset( $_POST['max_pages'] ) ? (int) $_POST['max_pages'] : 50;
        $max_pages = max( 5, min( 100, $max_pages ) );
        $max_depth = isset( $_POST['max_depth'] ) ? (int) $_POST['max_depth'] : 2;
        $max_depth = max( 1, min( 3, $max_depth ) );

        $result = $this->discover_site_pages( $url, $max_pages, $max_depth );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( $result );
    }

    /**
     * v6.11.0: AJAX - import one small batch of discovered pages. The browser
     * calls this repeatedly until the selection is done, so no single request
     * runs long enough to hit a timeout.
     */
    public function ajax_import_site_pages() {
        check_ajax_referer( 'ai_site_importer_site_import', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ai-site-importer' ) ) );
        }

        // v7.0.6: batch imports download heavy media (15+ files per page).
        // Raise the execution cap so the server never kills a batch mid-way,
        // which the UI could only report as a vague "request failed".
        @ini_set( 'max_execution_time', '300' );
        @set_time_limit( 300 );
        @ini_set( 'memory_limit', '512M' );

        $raw_pages = isset( $_POST['pages'] ) ? wp_unslash( $_POST['pages'] ) : array();
        if ( is_string( $raw_pages ) ) {
            $decoded   = json_decode( $raw_pages, true );
            $raw_pages = is_array( $decoded ) ? $decoded : array();
        }
        if ( ! is_array( $raw_pages ) ) {
            $raw_pages = array();
        }

        $post_status = isset( $_POST['post_status'] ) ? sanitize_text_field( wp_unslash( $_POST['post_status'] ) ) : 'draft';
        if ( ! in_array( $post_status, array( 'draft', 'publish', 'pending', 'private' ), true ) ) {
            $post_status = 'draft';
        }
        // v6.12.0: "Download images & media into my Media Library" checkbox.
        $download_media = ! empty( $_POST['download_media'] );

        $results = array();

        foreach ( array_slice( $raw_pages, 0, 3 ) as $entry ) {
            $page_url   = isset( $entry['url'] ) ? esc_url_raw( trim( (string) $entry['url'] ) ) : '';
            $page_title = isset( $entry['title'] ) ? sanitize_text_field( (string) $entry['title'] ) : '';

            if ( '' === $page_url || ! preg_match( '#^https?://#i', $page_url ) || ! $this->is_crawl_url_safe( $page_url ) ) {
                $results[] = array(
                    'url'     => $page_url,
                    'ok'      => false,
                    'message' => __( 'Skipped: invalid or disallowed URL.', 'ai-site-importer' ),
                );
                continue;
            }

            $got = AI_Site_Importer_Copier::fetch( $page_url, 30 );
            if ( is_wp_error( $got ) ) {
                $results[] = array( 'url' => $page_url, 'ok' => false, 'message' => $got->get_error_message() );
                continue;
            }
            $page_id = AI_Site_Importer_Copier::page( $got['html'], $got['url'], array( 'page_title' => $page_title, 'post_status' => $post_status ) );
            if ( ! is_wp_error( $page_id ) && ! $download_media ) {
                delete_post_meta( $page_id, AI_Site_Importer_Copier::TODO );
            }

            if ( is_wp_error( $page_id ) ) {
                $results[] = array(
                    'url'     => $page_url,
                    'ok'      => false,
                    'message' => $page_id->get_error_message(),
                );
                continue;
            }

            $results[] = array(
                'url'      => $page_url,
                'ok'       => true,
                'page_id'  => $page_id,
                'title'    => html_entity_decode( get_the_title( $page_id ), ENT_QUOTES, 'UTF-8' ),
                'view_url' => get_permalink( $page_id ),
                'edit_url' => admin_url( 'admin.php?page=ai-site-editor&post_id=' . $page_id ),
            );
        }

        wp_send_json_success( array( 'results' => $results ) );
    }

    /**
     * v6.11.0: breadth-first crawl of one website (same host only).
     *
     * @param string $start_url
     * @param int    $max_pages
     * @param int    $max_depth
     * @return array|WP_Error array( 'pages' => array, 'truncated' => bool, 'total' => int )
     */
    private function discover_site_pages( $start_url, $max_pages, $max_depth ) {
        $start = $this->normalize_discovered_url( $start_url );
        if ( false === $start ) {
            return new WP_Error( 'bad_url', __( 'Please enter a valid http(s) URL.', 'ai-site-importer' ) );
        }

        $host = strtolower( (string) wp_parse_url( $start, PHP_URL_HOST ) );

        $seen      = array( $start => true );
        $pages     = array();
        $queue     = array( array( 'url' => $start, 'depth' => 0 ) );
        $truncated = false;
        $started   = microtime( true );

        // v15.25.0: several pages at once, and the website's own list. Many menus are only built in the browser, so
        // the pages behind them stand nowhere else.
        $listed = false;
        $main   = array();
        $later  = array(); // Articles, products and other languages: address => group. Known, but read after the main pages.
        $path0  = (string) wp_parse_url( $start, PHP_URL_PATH );
        while ( ! empty( $queue ) && count( $pages ) < $max_pages ) {
            // Time-box the whole discovery so the AJAX request never hangs.
            if ( microtime( true ) - $started > 50 ) {
                $truncated = true;
                break;
            }
            $batch = array_splice( $queue, 0, min( 6, $max_pages - count( $pages ) ) );
            $got   = $this->fetch_many( array_column( $batch, 'url' ) );
            foreach ( $batch as $item ) {
                $r = $got[ $item['url'] ] ?? array();
                if ( ! empty( $r['to'] ) ) {
                    // Moved: look there, unless we know it.
                    if ( ( $item['hops'] ?? 0 ) < 4 && ( strtolower( (string) wp_parse_url( $r['to'], PHP_URL_HOST ) ) === $host || 0 === $item['depth'] && $this->is_crawl_url_safe( $r['to'] ) ) && ! isset( $seen[ $r['to'] ] ) ) {
                        if ( 0 === $item['depth'] ) {
                            $host = strtolower( (string) wp_parse_url( $r['to'], PHP_URL_HOST ) );
                        }
                        $seen[ $r['to'] ] = true;
                        array_unshift( $queue, array( 'url' => $r['to'], 'depth' => $item['depth'], 'hops' => ( $item['hops'] ?? 0 ) + 1 ) );
                    }
                    continue;
                }
                $html = $r['html'] ?? '';
                if ( '' === $html ) {
                    continue;
                }
                $pages[] = array(
                    'url'   => $item['url'],
                    'title' => $this->discover_page_title( $html, $item['url'] ),
                    'depth' => (int) $item['depth'],
                );
                if ( $item['depth'] >= $max_depth ) {
                    continue;
                }
                foreach ( $this->extract_page_links( $html, $item['url'] ) as $link ) {
                    if ( strtolower( (string) wp_parse_url( $link, PHP_URL_HOST ) ) !== $host || isset( $seen[ $link ] ) || isset( $later[ $link ] ) ) {
                        continue; // same website only
                    }
                    $seen[ $link ] = true;
                    $queue[]       = array( 'url' => $link, 'depth' => $item['depth'] + 1 );
                }
            }
            if ( ! $listed && $pages ) {
                $listed = true;
                list( $all, $main ) = $this->listed_pages( $pages[0]['url'], $host );
                $groups = self::page_groups( array_merge( array_keys( $seen ), $all ), $path0, $main );
                $wait   = array();
                foreach ( $queue as $item ) {
                    $item['group'] = $groups[ $item['url'] ] ?? '';
                    '' === $item['group'] ? $wait[] = $item : $later[ $item['url'] ] = $item['group'];
                }
                $queue = $wait;
                foreach ( $all as $link ) {
                    if ( ! empty( $groups[ $link ] ) ) {
                        isset( $seen[ $link ] ) || $later[ $link ] = $groups[ $link ];
                    } elseif ( ! isset( $seen[ $link ] ) ) {
                        $queue[] = array( 'url' => $link, 'depth' => 1 );
                    }
                    $seen[ $link ] = true;
                }
            }
        }

        if ( ! empty( $queue ) && count( $pages ) >= $max_pages ) {
            $truncated = true;
        }
        // What was only linked or listed is shown too, by its address. Nothing that was found is kept quiet.
        foreach ( $queue as $item ) {
            $later[ $item['url'] ] = '';
        }
        $known = array_column( $pages, 'url' );
        foreach ( self::page_groups( array_merge( $known, array_keys( $later ) ), $path0, $main ) as $u => $g ) {
            '' !== ( $later[ $u ] ?? '' ) || isset( $later[ $u ] ) && $later[ $u ] = $g;
        }
        $more = array();
        foreach ( array_slice( $later, 0, 1500, true ) as $u => $g ) {
            $slug   = trim( str_replace( array( '-', '_', '+' ), ' ', rawurldecode( basename( (string) wp_parse_url( $u, PHP_URL_PATH ) ) ) ) );
            $more[] = array( 'url' => $u, 'title' => mb_substr( ucfirst( '' === $slug ? $u : $slug ), 0, 120 ), 'depth' => 1, 'group' => $g, 'guess' => 1 );
        }

        if ( empty( $pages ) ) {
            return new WP_Error( 'nothing_found', __( 'No pages could be read from that website. Check the URL and try again.', 'ai-site-importer' ) );
        }

        return array(
            'pages'     => array_merge( $pages, $more ),
            'truncated' => $truncated,
            'total'     => count( $pages ) + count( $more ),
        );
    }

    /** @return array address => array( html ) or array( to ) */
    private function fetch_many( array $urls ) {
        $ask = array();
        foreach ( $urls as $url ) {
            $ask[ $url ] = array( 'url' => $url, 'type' => 'GET', 'headers' => array( 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language' => 'en-US,en;q=0.8' ), 'options' => array( 'timeout' => 14, 'connect_timeout' => 8, 'follow_redirects' => false, 'max_bytes' => 12 * MB_IN_BYTES, 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt' ) );
        }
        $out  = array();
        $many = class_exists( '\\WpOrg\\Requests\\Requests' ) ? '\\WpOrg\\Requests\\Requests' : '\\Requests';
        foreach ( $ask ? $many::request_multiple( $ask ) : array() as $url => $r ) {
            if ( ! is_object( $r ) || ! isset( $r->status_code ) ) {
                continue;
            }
            $to = $r->headers['location'] ?? '';
            if ( $r->status_code >= 300 && $r->status_code < 400 && $to ) {
                $to = $this->resolve_url( $to, $url );
                if ( $to && $to !== $url ) {
                    $out[ $url ] = array( 'to' => $to );
                    continue;
                }
                // Only the slash at the end differs.
                $html = $this->fetch_url_html( $url, 12 );
                is_wp_error( $html ) || $out[ $url ] = array( 'html' => $html );
            } elseif ( 200 === (int) $r->status_code && strlen( trim( (string) $r->body ) ) >= 100 && false !== strpos( $r->body, '<' ) ) {
                $out[ $url ] = array( 'html' => (string) $r->body );
            }
        }
        return $out;
    }

    /**
     * Main pages stay without a group. Another language, or a dozen and more pages under one address (/blog/…), is one.
     *
     * @return array address => '' | 'lang:fr' | 'blog'
     */
    private static function page_groups( array $urls, $start_path = '/', array $main = array() ) {
        $main  = array_flip( $main );
        $first = array();
        $count = array();
        $own   = strtolower( explode( '/', trim( $start_path, '/' ) )[0] );
        foreach ( $urls as $u ) {
            $parts       = explode( '/', trim( (string) wp_parse_url( $u, PHP_URL_PATH ), '/' ) );
            $first[ $u ] = array( strtolower( $parts[0] ), count( $parts ) );
            $k           = strtolower( $parts[0] );
            $count[ $k ] = ( $count[ $k ] ?? 0 ) + 1;
        }
        $out = array();
        foreach ( $first as $u => $f ) {
            list( $k, $deep ) = $f;
            $out[ $u ]        = '';
            if ( '' === $k || $k === $own ) {
                continue;
            }
            if ( $count[ $k ] >= 3 && preg_match( '/^(?:ar|bg|bn|cs|da|de|el|en|es|et|fa|fi|fr|he|hi|hr|hu|id|it|ja|jp|ko|kr|lt|lv|ms|nb|nl|no|pl|pt|ro|ru|sk|sl|sr|sv|th|tr|uk|ur|vi|zh|cn)(?:[-_][a-z]{2,4})?$/', $k ) ) {
                $out[ $u ] = 'lang:' . $k;
            } elseif ( $deep > 1 && $count[ $k ] > 14 && ! isset( $main[ $u ] ) ) {
                $out[ $u ] = $k;
            }
        }
        return $out;
    }

    /** The pages a website names in its sitemap. */
    private function listed_pages( $start, $host ) {
        $p    = wp_parse_url( $start );
        $root = $p['scheme'] . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
        $todo = array( $root . '/sitemap.xml', $root . '/sitemap_index.xml', $root . '/wp-sitemap.xml' );
        $r    = wp_remote_get( $root . '/robots.txt', array( 'timeout' => 6, 'redirection' => 0 ) );
        if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) && preg_match_all( '/^\s*Sitemap:\s*(\S+)/mi', (string) wp_remote_retrieve_body( $r ), $m ) ) {
            $todo = array_merge( $m[1], $todo );
        }
        $out  = array();
        $done = array();
        $main = array(); // The list that names the first page, when a website has several: its main pages.
        $end  = microtime( true ) + 20;
        $same = static fn( $u ) => preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) ) === preg_replace( '/^www\./', '', $host );
        while ( $todo && count( $done ) < 60 && count( $out ) < 5000 && microtime( true ) < $end ) {
            $batch = array();
            while ( $todo && count( $batch ) < 6 ) {
                $u = array_shift( $todo );
                if ( ! isset( $done[ $u ] ) && $same( $u ) ) {
                    $done[ $u ] = true;
                    $batch[]    = $u;
                }
            }
            foreach ( $this->fetch_many( $batch ) as $u => $got ) {
                if ( ! empty( $got['to'] ) ) {
                    $todo[] = $got['to'];
                    continue;
                }
                if ( ! preg_match_all( '#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]]+)#i', $got['html'], $m ) ) {
                    continue;
                }
                $here = array();
                foreach ( $m[1] as $loc ) {
                    $loc = str_replace( ' ', '%20', trim( html_entity_decode( $loc, ENT_QUOTES | ENT_XML1, 'UTF-8' ) ) );
                    if ( ! $same( $loc ) ) {
                        continue;
                    }
                    if ( preg_match( '/\.xml(?:\?|$)/i', $loc ) ) {
                        $todo[] = $loc;
                        continue;
                    }
                    // Written with or without www: the page the owner typed decides.
                    $loc = $this->normalize_discovered_url( preg_replace( '#^https?://[^/]+#i', $root, $loc ) );
                    if ( $loc ) {
                        $out[ $loc ] = true;
                        $here[]      = $loc;
                    }
                }
                if ( ! $main && count( $here ) <= 150 && in_array( $this->normalize_discovered_url( $root . '/' ), $here, true ) ) {
                    $main = $here;
                }
            }
        }
        return array( array_keys( $out ), count( $main ) < count( $out ) ? $main : array() );
    }

    /**
     * v6.11.0: best-effort page title for the discovery checklist.
     *
     * @param string $html
     * @param string $url
     * @return string
     */
    private function discover_page_title( $html, $url ) {
        if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
            $title = trim( wp_strip_all_tags( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) );
            $title = preg_replace( '/\s+/', ' ', $title );
            if ( '' !== $title ) {
                return mb_substr( $title, 0, 120 );
            }
        }

        // Fallback: prettify the URL path.
        $path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
        if ( '' === $path ) {
            return __( 'Homepage', 'ai-site-importer' );
        }
        $base = basename( $path );
        $base = preg_replace( '/\.(html?|php|aspx?)$/i', '', $base );
        $base = trim( ucwords( str_replace( array( '-', '_', '+' ), ' ', $base ) ) );
        return '' !== $base ? mb_substr( $base, 0, 120 ) : $url;
    }

    /**
     * v6.11.0: collect every navigational link from a page and resolve it to
     * an absolute URL.
     *
     * @param string $html
     * @param string $page_url
     * @return string[]
     */
    private function extract_page_links( $html, $page_url ) {
        $hrefs = array();

        if ( class_exists( 'DOMDocument' ) ) {
            $previous = libxml_use_internal_errors( true );
            $dom      = new DOMDocument();
            // The XML prolog nudges loadHTML toward UTF-8.
            @$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
            libxml_clear_errors();
            libxml_use_internal_errors( $previous );

            foreach ( $dom->getElementsByTagName( 'a' ) as $anchor ) {
                $href = trim( (string) $anchor->getAttribute( 'href' ) );
                if ( '' !== $href ) {
                    $hrefs[] = $href;
                }
            }
        } elseif ( preg_match_all( '/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/is', $html, $matches ) ) {
            $hrefs = $matches[2];
        }

        $links = array();
        foreach ( $hrefs as $href ) {
            $absolute = $this->resolve_url( $href, $page_url );
            if ( false !== $absolute ) {
                $links[] = $absolute;
            }
        }

        return array_values( array_unique( $links ) );
    }

    /**
     * v6.11.0: resolve a (possibly relative) link against the page it was
     * found on, then normalize it. Returns false for anything that is not a
     * crawlable same-scheme page URL.
     *
     * @param string $relative
     * @param string $base
     * @return string|false
     */
    private function resolve_url( $relative, $base ) {
        $relative = trim( (string) $relative );
        if ( '' === $relative ) {
            return false;
        }
        if ( preg_match( '/^(javascript:|mailto:|tel:|sms:|callto:|data:|blob:|#)/i', $relative ) ) {
            return false;
        }

        $b = wp_parse_url( $base );
        if ( ! is_array( $b ) || empty( $b['scheme'] ) || empty( $b['host'] ) ) {
            return false;
        }

        // Already absolute.
        if ( preg_match( '/^[a-z][a-z0-9+.\-]*:/i', $relative ) ) {
            return $this->normalize_discovered_url( $relative );
        }

        $origin = $b['scheme'] . '://' . $b['host'];
        if ( ! empty( $b['port'] ) ) {
            $origin .= ':' . (int) $b['port'];
        }

        if ( 0 === strpos( $relative, '//' ) ) {
            return $this->normalize_discovered_url( $b['scheme'] . ':' . $relative );
        }

        if ( 0 === strpos( $relative, '/' ) ) {
            $path = $relative;
        } else {
            $base_path = isset( $b['path'] ) ? (string) $b['path'] : '/';
            if ( '/' !== substr( $base_path, -1 ) ) {
                // The base points at a file - resolve against its directory.
                $base_path = preg_replace( '#/[^/]*$#', '/', $base_path );
            }
            $path = $base_path . $relative;
        }

        // Collapse ./ and ../ segments the way a browser would.
        $segments = explode( '/', (string) $path );
        $stack    = array();
        foreach ( $segments as $segment ) {
            if ( '' === $segment || '.' === $segment ) {
                continue;
            }
            if ( '..' === $segment ) {
                array_pop( $stack );
                continue;
            }
            $stack[] = $segment;
        }
        $path = '/' . implode( '/', $stack );

        return $this->normalize_discovered_url( $origin . $path );
    }

    /**
     * v6.11.0: canonicalize a discovered URL for dedupe and crawling.
     * Returns false for non-page URLs (assets, WP internals, bad schemes).
     *
     * @param string $url
     * @return string|false
     */
    private function normalize_discovered_url( $url ) {
        $p = wp_parse_url( trim( (string) $url ) );
        if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) ) {
            return false;
        }

        $scheme = strtolower( $p['scheme'] );
        if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
            return false;
        }

        $host = strtolower( $p['host'] );
        $port = ! empty( $p['port'] ) ? ':' . (int) $p['port'] : '';
        $path = isset( $p['path'] ) ? (string) $p['path'] : '';

        // Skip obvious non-page assets.
        if ( preg_match( '/\.(pdf|zip|rar|7z|tar|gz|jpg|jpeg|png|gif|svg|webp|ico|bmp|avif|mp4|webm|mp3|wav|ogg|css|js|mjs|json|xml|txt|csv|doc|docx|xls|xlsx|ppt|pptx|exe|dmg)(\?|#|$)/i', $path ) ) {
            return false;
        }
        // Skip WordPress internals.
        if ( preg_match( '#/(wp-admin|wp-login\.php|wp-json|wp-cron\.php|xmlrpc\.php)(/|$|\?)#i', $path ) ) {
            return false;
        }

        if ( strlen( $path ) > 1 ) {
            $path = rtrim( $path, '/' );
        }
        if ( '' === $path ) {
            $path = '/';
        }

        $query = isset( $p['query'] ) && '' !== $p['query'] ? '?' . $p['query'] : '';

        // Fragments never change the page - drop them.
        return $scheme . '://' . $host . $port . $path . $query;
    }

    /**
     * v6.11.0: SSRF guard for the crawler - refuse private/reserved targets.
     *
     * @param string $url
     * @return bool
     */
    private function is_crawl_url_safe( $url ) {
        $host = (string) wp_parse_url( $url, PHP_URL_HOST );
        if ( '' === $host ) {
            return false;
        }
        if ( apply_filters( 'ais_allow_private_fetch', false, $url ) ) {
            return true;
        }
        if ( ! in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true ) ) {
            return false;
        }
        // v8.3: check every A and AAAA record, not just the first IPv4.
        $ips = array();
        if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
            $ips[] = $host;
        } else {
            foreach ( (array) @dns_get_record( $host, DNS_A | DNS_AAAA ) as $rec ) {
                if ( ! empty( $rec['ip'] ) )   { $ips[] = $rec['ip']; }
                if ( ! empty( $rec['ipv6'] ) ) { $ips[] = $rec['ipv6']; }
            }
            if ( empty( $ips ) ) {
                $v4 = gethostbyname( $host );
                if ( $v4 !== $host ) { $ips[] = $v4; }
            }
        }
        if ( empty( $ips ) ) {
            return false;
        }
        foreach ( $ips as $ip ) {
            if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
                return false;
            }
        }
        return true;
    }

    public function ajax_upload_chunk() {
        $this->chunk_upload_limits();

        check_ajax_referer( 'ai_site_importer_upload', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden: you do not have permission to upload files.', 'ai-site-importer' ) ) );
        }

        $file_id      = isset( $_POST['file_id'] ) ? sanitize_key( wp_unslash( $_POST['file_id'] ) ) : '';
        $chunk_index  = isset( $_POST['chunk_index'] ) ? intval( $_POST['chunk_index'] ) : -1;
        $total_chunks = isset( $_POST['total_chunks'] ) ? intval( $_POST['total_chunks'] ) : 0;
        $chunk_data   = isset( $_POST['chunk_data'] ) ? (string) wp_unslash( $_POST['chunk_data'] ) : '';

        if ( empty( $file_id ) || $chunk_index < 0 || $total_chunks < 1 || $total_chunks > 300 || $chunk_index >= $total_chunks ) {
            wp_send_json_error( array( 'message' => __( 'Invalid chunk parameters.', 'ai-site-importer' ) ) );
        }
        if ( empty( $chunk_data ) || strlen( $chunk_data ) > 5 * 1048576 ) {
            wp_send_json_error( array( 'message' => __( 'Invalid chunk payload.', 'ai-site-importer' ) ) );
        }

        $chunk_dir = $this->chunk_upload_dir( $file_id );
        if ( is_wp_error( $chunk_dir ) ) {
            wp_send_json_error( array( 'message' => $chunk_dir->get_error_message() ) );
        }
        if ( ! wp_mkdir_p( $chunk_dir ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not create the temporary chunk folder.', 'ai-site-importer' ) ) );
        }

        // Keep per-upload workspaces non-executable. Managed-host malware
        // scanners commonly quarantine PHP files created inside uploads.
        if ( ! file_exists( $chunk_dir . 'index.html' ) ) {
            @file_put_contents( $chunk_dir . 'index.html', '<!doctype html><title></title>' );
        }

        $binary = base64_decode( $chunk_data, true );
        if ( $binary === false ) {
            wp_send_json_error( array( 'message' => __( 'Invalid chunk encoding.', 'ai-site-importer' ) ) );
        }

        if ( file_put_contents( $chunk_dir . 'chunk-' . sprintf( '%06d', $chunk_index ) . '.smchunk', $binary, LOCK_EX ) === false ) {
            wp_send_json_error( array( 'message' => __( 'Could not write chunk to disk.', 'ai-site-importer' ) ) );
        }
        unset( $binary, $chunk_data );

        $parts    = glob( $chunk_dir . 'chunk-*.smchunk' );
        $received = $parts ? count( $parts ) : 0;
        $written  = $chunk_dir . 'chunk-' . sprintf( '%06d', $chunk_index ) . '.smchunk';
        if ( ! is_file( $written ) || filesize( $written ) < 1 ) {
            wp_send_json_error( array(
                'message' => __( 'The server did not persist the uploaded chunk. Check WordPress uploads permissions or hosting security rules.', 'ai-site-importer' ),
                'code'    => 'chunk_not_persisted',
            ) );
        }

        wp_send_json_success( array(
            'message'  => sprintf( __( 'Chunk %d of %d uploaded.', 'ai-site-importer' ), $chunk_index + 1, $total_chunks ),
            'received' => $received,
            'complete' => ( $received >= $total_chunks ),
        ) );
    }

    public function ajax_finalize_chunked_upload() {
        $this->chunk_upload_limits();

        check_ajax_referer( 'ai_site_importer_upload', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden: you do not have permission to upload files.', 'ai-site-importer' ) ) );
        }

        $file_id      = isset( $_POST['file_id'] ) ? sanitize_key( wp_unslash( $_POST['file_id'] ) ) : '';
        $file_name    = isset( $_POST['file_name'] ) ? sanitize_file_name( wp_unslash( $_POST['file_name'] ) ) : '';
        $total_chunks = isset( $_POST['total_chunks'] ) ? intval( $_POST['total_chunks'] ) : 0;

        if ( empty( $file_id ) || empty( $file_name ) || $total_chunks < 1 ) {
            wp_send_json_error( array( 'message' => __( 'Invalid upload parameters.', 'ai-site-importer' ) ) );
        }
        if ( strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) ) !== 'zip' ) {
            wp_send_json_error( array( 'message' => __( 'Only .zip files are allowed.', 'ai-site-importer' ) ) );
        }

        $chunk_dir = $this->chunk_upload_dir( $file_id );
        if ( is_wp_error( $chunk_dir ) ) {
            wp_send_json_error( array( 'message' => $chunk_dir->get_error_message() ) );
        }
        if ( ! is_dir( $chunk_dir ) ) {
            wp_send_json_error( array( 'message' => __( 'Upload session was reset by the server. SiteMirror will automatically retry the ZIP once.', 'ai-site-importer' ), 'code' => 'chunk_session_missing', 'recoverable' => true ) );
        }

        for ( $i = 0; $i < $total_chunks; $i++ ) {
            if ( ! file_exists( $chunk_dir . 'chunk-' . sprintf( '%06d', $i ) . '.smchunk' ) ) {
                wp_send_json_error( array( 'message' => sprintf( __( 'Upload session lost chunk %d of %d. SiteMirror will automatically retry the ZIP once.', 'ai-site-importer' ), $i + 1, $total_chunks ), 'code' => 'chunk_missing', 'recoverable' => true, 'missing_chunk' => $i ) );
            }
        }

        $upload_dir = wp_upload_dir();
        if ( ! empty( $upload_dir['error'] ) ) {
            wp_send_json_error( array( 'message' => $upload_dir['error'] ) );
        }

        // Merge all verified .smchunk files into the final ZIP inside uploads.
        $zip_path = trailingslashit( $upload_dir['basedir'] ) . 'chunked-' . $file_id . '-' . $file_name;

        $fp = @fopen( $zip_path, 'wb' );
        if ( ! $fp ) {
            wp_send_json_error( array( 'message' => __( 'Could not create the final ZIP file.', 'ai-site-importer' ) ) );
        }
        for ( $i = 0; $i < $total_chunks; $i++ ) {
            $chunk_file = $chunk_dir . 'chunk-' . sprintf( '%06d', $i ) . '.smchunk';
            $part_data = file_get_contents( $chunk_file );
            if ( $part_data === false ) {
                fclose( $fp );
                @unlink( $zip_path );
                wp_send_json_error( array( 'message' => __( 'Failed to read an uploaded chunk.', 'ai-site-importer' ) ) );
            }
            fwrite( $fp, $part_data );
            unset( $part_data );
            @unlink( $chunk_file );
        }
        fclose( $fp );

        // Clean up the temporary chunk folder.
        $this->delete_chunk_dir( $chunk_dir );

        if ( filesize( $zip_path ) < 22 ) {
            @unlink( $zip_path );
            wp_send_json_error( array( 'message' => __( 'Uploaded ZIP is empty or corrupted.', 'ai-site-importer' ) ) );
        }

        // Trigger the exact same extraction + Gutenberg generation flow as handle_zip_upload().
        $extractor  = new AI_Site_Importer_Extractor();
        $parser     = new AI_Site_Importer_Parser();
        $session_id = 'site_' . uniqid();

        $extraction = $extractor->extract_zip( $zip_path, $file_name, empty( $_POST['smwp_import_format'] ) ? null : sanitize_key( wp_unslash( $_POST['smwp_import_format'] ) ) );
        @unlink( $zip_path );

        if ( is_wp_error( $extraction ) ) {
            wp_send_json_error( array( 'message' => $extraction->get_error_message() ) );
        }

        $exact_mode    = ( isset( $_POST['exact_copy'] ) && $_POST['exact_copy'] === '1' );
        $import_media  = ( isset( $_POST['import_media'] ) && $_POST['import_media'] === '1' );
        $blog_as_posts = ( isset( $_POST['blog_as_posts'] ) && $_POST['blog_as_posts'] === '1' );

        $import_plan = class_exists( 'AI_Site_Importer_SiteMirror_Package' )
            ? AI_Site_Importer_SiteMirror_Package::import_plan( $extraction['dir_path'] )
            : array( 'detected' => false, 'files' => array(), 'skipped' => array() );
        if ( ! empty( $import_plan['detected'] ) && empty( $import_plan['files'] ) ) {
            $extractor->delete_dir( $extraction['dir_path'] );
            wp_send_json_error( array( 'message' => __( 'The SiteMirror package did not contain any authoritative, meaningful pages to import. Re-export the site after Discovery completes.', 'ai-site-importer' ) ) );
        }

        $js_parser = null;
        $js_menu_data = array();
        if ( ! $exact_mode ) {
            $js_parser = new AI_Site_Importer_JS_Data_Parser();
            $js_menu_data = $js_parser->scan_and_parse( $extraction['dir_path'] );
        }
        $parser_options = array();
        if ( ! empty( $import_plan['detected'] ) ) {
            $parser_options['only_files'] = (array) $import_plan['files'];
        }
        if ( class_exists( 'AI_Site_Importer_Site_Setup' ) && empty( $import_plan['detected'] ) ) {
            $session_id = AI_Site_Importer_Site_Setup::session_for( $extraction['dir_path'], $session_id, $parser_options );
        }
        $pages_created = $parser->import_pages( $extraction['dir_path'], $extraction['url'], $session_id, '', $js_menu_data, $exact_mode, $import_media, $blog_as_posts, $parser_options );

        if ( empty( $pages_created ) ) {
            $extractor->delete_dir( $extraction['dir_path'] );
            wp_send_json_error( array( 'message' => __( 'No HTML files were found inside the uploaded ZIP folder.', 'ai-site-importer' ) ) );
        }

        $sitemirror_package = class_exists( 'AI_Site_Importer_SiteMirror_Package' )
            ? AI_Site_Importer_SiteMirror_Package::apply( $extraction['dir_path'], $session_id, $pages_created )
            : array( 'detected' => false );

        $history = get_option( '_ai_site_importer_history', array() );
        $history[ $session_id ] = array(
            'folder_name'  => $extraction['folder_name'],
            'source_name'  => preg_replace( '/-[a-f0-9]{13}$/i', '', $extraction['folder_name'] ),
            'package_type' => ! empty( $sitemirror_package['detected'] ) ? 'migration' : 'html',
            'import_date'  => current_time( 'mysql' ),
            'pages'        => $pages_created,
            'homepage_set' => false,
        );
        update_option( '_ai_site_importer_history', $history );

        $media_stats = $import_media
            ? $this->register_import_media(
                isset( $extraction['root_dir_path'] ) ? $extraction['root_dir_path'] : $extraction['dir_path'],
                $pages_created
            )
            : array( 'added' => 0, 'skipped' => 0, 'remaining' => 0, 'failed' => 0 );

        $parts_linked = $this->link_new_pages_to_parts( array_keys( $pages_created ) );

        // A freshly imported "404" or "Coming Soon" page is only useful once
        // WordPress actually routes to it, so claim the empty slots now.
        $template_slots = class_exists( 'AI_Site_Importer_Templates' )
            ? AI_Site_Importer_Templates::auto_assign( array_keys( $pages_created ) )
            : array();

        // Three caches are now serving the previous site - the server's, the
        // caching plugin's and Cloudflare's. Clearing them by hand after
        // every import is not a workflow anybody keeps up.
        $purged = class_exists( 'AI_Site_Importer_Cache' ) ? AI_Site_Importer_Cache::purge_all() : array();

        /* translators: %d: number of pages */
        $message = sprintf( _n( '%d page came in, with its pictures and styles.', '%d pages came in, with their pictures and styles.', count( $pages_created ), 'ai-site-importer' ), count( $pages_created ) );
        if ( ! empty( $sitemirror_package['detected'] ) ) {
            if ( ! empty( $sitemirror_package['navigation_items'] ) ) {
                /* translators: %d: number of menu entries */
                $message .= ' ' . sprintf( __( 'The menu has %d entries.', 'ai-site-importer' ), (int) $sitemirror_package['navigation_items'] );
            }
            if ( ! empty( $sitemirror_package['route_mismatches'] ) ) {
                /* translators: %d: number of pages */
                $message .= ' ' . sprintf( __( '%d pages have a new address. The old one leads there.', 'ai-site-importer' ), (int) $sitemirror_package['route_mismatches'] );
            }
            if ( ! empty( $sitemirror_package['superseded_pages'] ) ) {
                /* translators: %d: number of pages */
                $message .= ' ' . sprintf( __( '%d older copies of the same pages are now in the bin.', 'ai-site-importer' ), (int) $sitemirror_package['superseded_pages'] );
            }
        }
        if ( ! empty( $template_slots ) ) {
            $slot_labels = array();
            $all_slots   = AI_Site_Importer_Templates::slots();
            foreach ( array_keys( $template_slots ) as $slot_key ) {
                if ( isset( $all_slots[ $slot_key ]['label'] ) ) {
                    $slot_labels[] = $all_slots[ $slot_key ]['label'];
                }
            }
            if ( ! empty( $slot_labels ) ) {
                $message .= ' ' . sprintf(
                    /* translators: %s: comma separated template names */
                    __( 'Assigned automatically as site templates: %s.', 'ai-site-importer' ),
                    implode( ', ', $slot_labels )
                );
            }
        }

        if ( $parts_linked ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of pages */
                __( '%d of them now use your global header and footer.', 'ai-site-importer' ),
                $parts_linked
            );
        }
        $media_note = $this->media_library_notice( $media_stats );
        if ( $media_note ) {
            $message .= ' ' . $media_note;
        }
        if ( ! empty( $extraction['repaired_paths'] ) ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of files whose folder path was rebuilt */
                __( 'Note: your ZIP stored Windows-style paths, so %d asset files were moved back into their real folders.', 'ai-site-importer' ),
                (int) $extraction['repaired_paths']
            );
        }
        if ( ! empty( $extraction['skipped_server_files'] ) ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of unsafe/server-side files skipped */
                __( 'Security: %d server-side/executable files were skipped and were never extracted. Static HTML/CSS/JS/assets were imported normally.', 'ai-site-importer' ),
                (int) $extraction['skipped_server_files']
            );
        }
        if ( $js_parser && $js_parser->has_menu_data() && ! $exact_mode ) {
            $message .= ' ' . sprintf( __( '(%d menu items converted to native blocks)', 'ai-site-importer' ), count( $js_menu_data ) );
        }

        wp_send_json_success( array(
            'message'     => $message,
            'pages'       => count( $pages_created ),
            'session_id'  => $session_id,
            'folder_name' => $extraction['folder_name'],
        ) );
    }

    public function ajax_delete_import() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        $site_id = isset( $_POST['site_id'] ) ? sanitize_text_field( $_POST['site_id'] ) : '';
        if ( empty( $site_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Missing Import ID.', 'ai-site-importer' ) ) );
        }
        $history = get_option( '_ai_site_importer_history', array() );
        if ( ! isset( $history[ $site_id ] ) ) {
            wp_send_json_error( array( 'message' => __( 'Import record not found.', 'ai-site-importer' ) ) );
        }
        $import_data = $history[ $site_id ];
        $removed     = array();
        if ( ! empty( $import_data['pages'] ) ) {
            foreach ( $import_data['pages'] as $page_id => $title ) {
                $removed[] = (int) $page_id;
                wp_delete_post( $page_id, true );
            }
        }

        // Everything else that pointed at this import has to go with it. Its
        // header is stored outside any page, so deleting the pages used to
        // leave that markup behind - and it then rendered on whatever site
        // was left, with its stylesheet and logo already deleted.
        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            AI_Site_Importer_Parts::forget_session( $site_id );
        }
        if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
            AI_Site_Importer_Templates::forget_pages( $removed );
        }
        foreach ( $removed as $gone ) {
            delete_transient( 'ais_palette_' . $gone );
            delete_transient( 'ais_accent_' . $gone );
        }
        $upload_dir = wp_upload_dir();
        $dir_path = trailingslashit( $upload_dir['basedir'] ) . 'imported-sites/' . $import_data['folder_name'];
        $extractor = new AI_Site_Importer_Extractor();
        $extractor->delete_dir( $dir_path );
        unset( $history[ $site_id ] );
        update_option( '_ai_site_importer_history', $history );
        wp_send_json_success( array( 'message' => __( 'Import successfully deleted.', 'ai-site-importer' ) ) );
    }

    private function set_admin_notice( $type, $message ) {
        set_transient( 'ai_site_importer_notice', array( 'type' => $type, 'message' => $message ), 45 );
    }

    /** The page the editor is opening, or 0 when the screen is only the picker. */
    private static function editor_target_id() {
        $post_id = isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0;
        if ( ! $post_id || ! in_array( get_post_type( $post_id ), array( 'page', 'post' ), true ) ) {
            return 0;
        }
        return get_post_meta( $post_id, '_ai_site_importer_page', true ) ? $post_id : 0;
    }

    /** What WooCommerce and other plugins add to the Add panel and the canvas. */
    public static function kit_data() {
        return AI_Site_Importer_Sections::added_rules() + array( 'shop' => AI_Site_Importer_Shop::on() ? AI_Site_Importer_Shop::editor_data() : null );
    }

    public function enqueue_editor_assets( $hook ) {
        // The editor shell locks the window (no scrolling, no admin menu), so its
        // assets load only when a page is really being edited. The page picker
        // and the "cannot edit this page" screen are ordinary admin screens.
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'ai-site-editor' && self::editor_target_id() ) {
            if ( AI_Site_Importer_Access::content_only() ) {
                AI_Site_Importer_Access::enqueue_words( self::editor_target_id() );
                return;
            }
            wp_enqueue_media();
            wp_enqueue_style( 'ai-site-editor-css', AI_SITE_IMPORTER_URL . 'assets/css/editor.css', array(), AI_SITE_IMPORTER_VERSION );
            wp_enqueue_style( 'ai-site-editor-sections-css', AI_SITE_IMPORTER_URL . 'assets/css/editor-sections.css', array(), AI_SITE_IMPORTER_VERSION );
            wp_enqueue_script( 'ai-site-editor-elements-registry', AI_SITE_IMPORTER_URL . 'assets/js/editor-elements-registry.js', array(), AI_SITE_IMPORTER_VERSION, true );
            wp_enqueue_script( 'ai-site-editor-ui', AI_SITE_IMPORTER_URL . 'assets/js/editor-ui.js', array(), AI_SITE_IMPORTER_VERSION, true );
            wp_enqueue_script( 'ai-site-editor-drafts', AI_SITE_IMPORTER_URL . 'assets/js/editor-drafts.js', array( 'ai-site-editor-ui' ), AI_SITE_IMPORTER_VERSION, true );
            wp_enqueue_script( 'ai-site-editor-js', AI_SITE_IMPORTER_URL . 'assets/js/editor-main.js', array( 'jquery', 'ai-site-editor-elements-registry', 'ai-site-editor-drafts' ), AI_SITE_IMPORTER_VERSION, true );
            wp_enqueue_script( 'ai-site-editor-design', AI_SITE_IMPORTER_URL . 'assets/js/editor-design.js', array( 'jquery', 'ai-site-editor-js' ), AI_SITE_IMPORTER_VERSION, true );
            wp_localize_script( 'ai-site-editor-design', 'aiSiteDesignData', array(
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'ai_site_editor_save' ),
                'design'   => AI_Site_Importer_Design::editor_data(),
                'types'    => AI_Site_Importer_Loop::editor_data(),
            ) );
            wp_enqueue_script( 'ai-site-editor-sections', AI_SITE_IMPORTER_URL . 'assets/js/editor-sections.js', array( 'jquery', 'ai-site-editor-js' ), AI_SITE_IMPORTER_VERSION, true );
            wp_enqueue_script( 'ai-site-editor-section-panel', AI_SITE_IMPORTER_URL . 'assets/js/editor-section-panel.js', array( 'jquery', 'ai-site-editor-ui', 'ai-site-editor-sections' ), AI_SITE_IMPORTER_VERSION, true );
            wp_enqueue_script( 'ai-site-editor-screens-panel', AI_SITE_IMPORTER_URL . 'assets/js/editor-screens-panel.js', array( 'jquery', 'ai-site-editor-js', 'ai-site-editor-section-panel' ), AI_SITE_IMPORTER_VERSION, true );
            // v7.0.0: prebuilt section library REMOVED per user request
            // (2026-09-30). The Sections tab now only shows the user's own
            // Global Sections. $section_summaries stays empty.
            // 15.0.0: the library is back, because pages are now built from
            // components. Only light summaries go to the browser; the full
            // HTML is loaded when a section is inserted or previewed.
            $section_summaries = class_exists( 'AI_Site_Importer_Sections' ) ? AI_Site_Importer_Sections::library_index() : array();
            wp_localize_script(
                'ai-site-editor-sections',
                'aiSiteSectionsData',
                array(
                    'ajax_url'       => admin_url( 'admin-ajax.php' ),
                    'admin_nonce'    => wp_create_nonce( 'ai_site_importer_admin' ),
                    'save_nonce'     => wp_create_nonce( 'ai_site_editor_save' ),
                    'sections'       => $section_summaries,
                    'category_order' => class_exists( 'AI_Site_Importer_Sections' ) ? AI_Site_Importer_Sections::groups() : array(),
                    'cloud_enabled'  => class_exists( 'AI_Site_Importer_Cloud' ) ? AI_Site_Importer_Cloud::enabled() : false,
                    'cloud_url'      => class_exists( 'AI_Site_Importer_Cloud' ) ? AI_Site_Importer_Cloud::endpoint() : '',
                    'i18n'           => array(
                        'insert'          => __( 'Insert', 'ai-site-importer' ),
                        'preview'         => __( 'Preview', 'ai-site-importer' ),
                        'search_sections' => __( 'Search sections...', 'ai-site-importer' ),
                    ),
                )
            );
            foreach ( array( 'live', 'site-style' ) as $file ) {
                wp_enqueue_script( 'ai-site-editor-' . $file, AI_SITE_IMPORTER_URL . 'assets/js/editor-' . $file . '.js', array( 'jquery', 'ai-site-editor-screens-panel' ), AI_SITE_IMPORTER_VERSION, true );
            }
            wp_add_inline_script( 'ai-site-editor-elements-registry', 'window.smwpKit=' . wp_json_encode( self::kit_data() ) . ';', 'before' );
            wp_localize_script( 'ai-site-editor-js', 'aiSiteEditorData', array(
                'conditions' => AI_Site_Importer_Live::editor_conditions(),
                'site_style' => AI_Site_Importer_Site_Style::editor_data(),
                'words_url'  => admin_url( 'admin.php?page=ai-site-editor&ais_words=1&post_id=' . absint( $_GET['post_id'] ?? 0 ) ),
                'fields' => AI_Site_Importer_Live::choices(absint($_GET["post_id"] ?? 0)),
                'today' => wp_date('Y-m-d'),
                'screens' => AI_Site_Importer_Screens::get(),
                'tools' => ['Form entries'=>admin_url('admin.php?page=ai-site-form-entries'),'Popups'=>admin_url('admin.php?page=ai-site-popups'),'Theme templates'=>admin_url('admin.php?page=ai-site-templates'),'Menus'=>admin_url('admin.php?page=ai-site-menus')],
                'ajax_url'      => admin_url( 'admin-ajax.php' ),
                'post_id'       => isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0,
                'nonce'         => wp_create_nonce( 'ai_site_editor_save' ),
                'saving_text'   => __( 'Saving...', 'ai-site-importer' ),
                'global_styles' => ai_site_importer_get_global_styles(),
                'safe_edit'     => AI_Site_Importer_Drafts::editor_data(),
            ) );
        }
    }

    /**
     * Swap the global header/footer placeholders for plain text that survives
     * wp_kses_post(), which removes HTML comments.
     */
    private static function shield_part_placeholders( $content ) {
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return $content;
        }

        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $content = str_replace(
                AI_Site_Importer_Parts::placeholder( $which ),
                '{{ais-part:' . $which . '}}',
                $content
            );
        }

        return $content;
    }

    private static function restore_part_placeholders( $content ) {
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return $content;
        }

        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $content = str_replace(
                '{{ais-part:' . $which . '}}',
                AI_Site_Importer_Parts::placeholder( $which ),
                $content
            );
        }

        return $content;
    }

    public function ajax_purge_cache() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        if ( ! class_exists( 'AI_Site_Importer_Cache' ) ) {
            wp_send_json_error( array( 'message' => __( 'Cache support is unavailable.', 'ai-site-importer' ) ) );
        }

        $cleared    = AI_Site_Importer_Cache::purge_all( true );
        $cloudflare = AI_Site_Importer_Cache::purge_cloudflare();

        if ( is_wp_error( $cloudflare ) ) {
            wp_send_json_error( array( 'message' => $cloudflare->get_error_message() ) );
        }

        wp_send_json_success( array(
            'message' => empty( $cleared )
                ? __( 'Nothing to clear - no caching layer was found on this site.', 'ai-site-importer' )
                : sprintf(
                    /* translators: %s: comma separated cache names */
                    __( 'Cleared: %s.', 'ai-site-importer' ),
                    implode( ', ', $cleared )
                ),
        ) );
    }

    /**
     * v6.7.0: return one section library entry's full markup + stylesheet.
     * The editor inserts it through the iframe so it becomes undoable and
     * editable like any other element.
     */
    public function ajax_get_section() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $id = isset( $_POST['section_id'] ) ? sanitize_key( wp_unslash( $_POST['section_id'] ) ) : '';
        if ( ! class_exists( 'AI_Site_Importer_Sections' ) ) {
            wp_send_json_error( array( 'message' => __( 'Section library unavailable.', 'ai-site-importer' ) ) );
        }
        $section = AI_Site_Importer_Sections::get( $id );
        if ( ! $section ) {
            wp_send_json_error( array( 'message' => __( 'Section not found.', 'ai-site-importer' ) ), 404 );
        }
        $all     = AI_Site_Importer_Sections::all();
        $summary = isset( $all[ $id ] ) ? $all[ $id ] : array();
        wp_send_json_success(
            array(
                'section' => array(
                    'id'          => $id,
                    'name'        => isset( $summary['name'] ) ? $summary['name'] : $id,
                    'category'    => isset( $summary['category'] ) ? $summary['category'] : '',
                    'description' => isset( $summary['description'] ) ? $summary['description'] : '',
                    'html'        => class_exists( 'AI_Site_Importer_Builder' ) ? AI_Site_Importer_Builder::localize( $section['html'] ) : $section['html'],
                    'css'         => $section['css'],
                ),
            )
        );
    }

    /**
     * v6.7.0: return a standalone preview document for one section.
     * Rendered in the editor's preview modal via srcdoc.
     */
    public function ajax_section_preview() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $id = isset( $_POST['section_id'] ) ? sanitize_key( wp_unslash( $_POST['section_id'] ) ) : '';
        if ( ! class_exists( 'AI_Site_Importer_Sections' ) ) {
            wp_send_json_error( array( 'message' => __( 'Section library unavailable.', 'ai-site-importer' ) ) );
        }
        $html = AI_Site_Importer_Sections::preview_html( $id );
        if ( '' === $html ) {
            wp_send_json_error( array( 'message' => __( 'Section not found.', 'ai-site-importer' ) ), 404 );
        }
        wp_send_json_success( array( 'preview' => $html ) );
    }

    public function ajax_save_page() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        $content = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';
        $content = AI_Site_Importer_Canvas::restore( (string) $content );
        if ( ! current_user_can( 'unfiltered_html' ) ) {
            // kses strips HTML comments, which would eat the global
            // header/footer placeholders and bake a private copy of them back
            // into the page. Park them as plain text across the sanitize pass.
            $content = self::shield_part_placeholders( $content );
            $content = wp_kses_post( $content );
            $content = self::restore_part_placeholders( $content );
        }
        if ( ! $post_id || ! in_array( get_post_type( $post_id ), array( 'page', 'post' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid page ID.', 'ai-site-importer' ) ) );
        }
        if ( ! AI_Site_Importer_Access::full( $post_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You cannot edit this page.', 'ai-site-importer' ) ), 403 );
        }
        // v15.6.0: never replace somebody else's work without asking.
        AI_Site_Importer_Drafts::guard( $post_id );
        // v6.5.1: defense in depth - editor assets must never be stored in
        // page markup, no matter which path the content arrived by. A saved
        // copy of editor-iframe.js would boot the editor on the public page.
        $content = (string) preg_replace( '#<script\b[^>]*\bsrc\s*=\s*["\'][^"\']*ai-site-importer-pro/assets/[^"\']*["\'][^>]*>.*?</script\s*>#is', '', $content );
        $content = (string) preg_replace( '#<link\b[^>]*\bhref\s*=\s*["\'][^"\']*ai-site-importer-pro/assets/[^"\']*["\'][^>]*>#i', '', $content );
        // v6.5.1: content that already carries block delimiters (a page the
        // block editor or an import wrote as real blocks) is saved as-is.
        // Wrapping it in another wp:html block would bury those blocks as
        // inert comment text inside one big HTML block.
        $wrapped_content = ( false !== strpos( $content, '<!-- wp:' ) )
            ? $content
            : "<!-- wp:html -->\n" . $content . "\n<!-- /wp:html -->";
        AI_Site_Importer_Chrome::remember_own( $post_id, $wrapped_content );
        $result = wp_update_post( array(
            'ID'           => $post_id,
            'post_content' => wp_slash( $wrapped_content ),
        ) );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        // Legacy imports may still contain one private header per page.
        // The first save promotes this page's header to the shared copy and
        // links the complete imported site before any local edit can diverge.
        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            AI_Site_Importer_Parts::ensure_global_header( $post_id );
        }

        // The editor sends the global header/footer separately, because the
        // page body only holds a placeholder for them. Editing the header on
        // any page updates the one shared copy every page renders.
        $parts_saved = array();
        if ( isset( $_POST['parts'] ) && class_exists( 'AI_Site_Importer_Parts' ) ) {
            $raw_parts = wp_unslash( $_POST['parts'] );
            $decoded   = json_decode( $raw_parts, true );

            if ( is_array( $decoded ) ) {
                foreach ( AI_Site_Importer_Parts::names() as $which ) {
                    if ( ! isset( $decoded[ $which ] ) || ! is_string( $decoded[ $which ] ) ) {
                        continue;
                    }
                    $markup = trim( AI_Site_Importer_Canvas::restore( $decoded[ $which ] ) );
                    if ( '' === $markup ) {
                        continue;
                    }
                    if ( AI_Site_Importer_Parts::save( $which, $markup, true, AI_Site_Importer_Parts::effective_session( $post_id ) ) ) {
                        $parts_saved[] = $which;
                    }
                }
            }
        }

        if ( isset( $_POST['responsive_css'] ) ) {
            $raw_responsive_css = wp_unslash( $_POST['responsive_css'] );
            $safe_responsive_css = self::sanitize_ais_responsive_css( $raw_responsive_css );
            if ( $safe_responsive_css !== '' ) {
                update_post_meta( $post_id, '_ai_site_importer_responsive_css', wp_slash( $safe_responsive_css ) );
            } else {
                delete_post_meta( $post_id, '_ai_site_importer_responsive_css' );
            }
        }

        // v7.0.0: Google Fonts picked in the Typography panel. Stored as a
        // plain array of family names; the public renderer turns them into
        // one combined Google Fonts stylesheet link.
        if ( isset( $_POST['used_fonts'] ) ) {
            $raw_fonts = wp_unslash( $_POST['used_fonts'] );
            $decoded   = json_decode( $raw_fonts, true );
            $fonts     = array();
            if ( is_array( $decoded ) ) {
                foreach ( $decoded as $font_name ) {
                    $font_name = trim( (string) $font_name );
                    // Family names only - no URLs, weights or CSS injections.
                    if ( $font_name !== '' && preg_match( '/^[A-Za-z0-9 ]+$/', $font_name ) && count( $fonts ) < 20 ) {
                        $fonts[] = $font_name;
                    }
                }
                $fonts = array_values( array_unique( $fonts ) );
            }
            if ( ! empty( $fonts ) ) {
                update_post_meta( $post_id, '_ai_site_importer_used_fonts', $fonts );
            } else {
                delete_post_meta( $post_id, '_ai_site_importer_used_fonts' );
            }
        }

        // v6.5.1: the head channel. Pasting a full document into the code tab
        // used to drop everything in <head> on the next save; the iframe now
        // sends it along and it is merged into the stored head below. A head
        // problem never fails the whole save - it is reported in the reply.
        $head_note = '';
        if ( isset( $_POST['page_head'] ) ) {
            $merged = self::merge_page_head( $post_id, wp_unslash( $_POST['page_head'] ) );
            if ( is_wp_error( $merged ) ) {
                $head_note = $merged->get_error_message();
            } elseif ( is_string( $merged ) && '' !== $merged ) {
                $head_note = $merged;
            }
        }

        $message = __( 'Page successfully saved.', 'ai-site-importer' );
        if ( ! empty( $parts_saved ) ) {
            $message = sprintf(
                /* translators: %s: header and/or footer */
                __( 'Page saved. The global %s now updated on every page.', 'ai-site-importer' ),
                implode( ' & ', $parts_saved )
            );
        }
        if ( '' !== $head_note ) {
            $message .= ' ' . $head_note;
        }

        // v6.7.0: version history. Snapshots the stored state AFTER all the
        // updates above, and silently skips when nothing changed.
        if ( class_exists( 'AI_Site_Importer_History' ) ) {
            AI_Site_Importer_History::snapshot( $post_id );
        }

        wp_send_json_success( array(
            'message'     => $message,
            'parts_saved' => $parts_saved,
            'head_note'   => $head_note,
            'token'       => AI_Site_Importer_Drafts::saved( $post_id ),
        ) );
    }

    /**
     * Tags a head-merge may carry for a user without unfiltered_html.
     */
    private static function head_kses_allowlist() {
        return array(
            'title' => array(),
            'meta'  => array(
                'name'       => true,
                'content'    => true,
                'property'   => true,
                'charset'    => true,
                'http-equiv' => true,
            ),
            'link'  => array(
                'rel'         => true,
                'href'        => true,
                'type'        => true,
                'media'       => true,
                'as'          => true,
                'crossorigin' => true,
            ),
            'style' => array(
                'id'    => true,
                'media' => true,
            ),
            'base'  => array(
                'href'   => true,
                'target' => true,
            ),
        );
    }

    /**
     * v6.5.1: merge editor-supplied <head> markup into the stored page head.
     *
     * The #ais-page-css block is replaced by id (never duplicated); the
     * singleton tags - title, robots, description, canonical - replace the
     * stored one; anything else is appended unless it is already stored.
     * Copies of the editor's own scripts are stripped. Returns '' on a clean
     * merge, a human-readable note when something was repaired, or WP_Error
     * when nothing usable arrived (the stored head is left untouched).
     */
    private static function merge_page_head( $post_id, $raw_head ) {
        $raw_head = trim( (string) $raw_head );
        if ( '' === $raw_head ) {
            return new WP_Error(
                'empty_head',
                __( 'The supplied head markup was empty; the stored head was left untouched.', 'ai-site-importer' )
            );
        }

        $notes = array();

        if ( ! current_user_can( 'unfiltered_html' ) ) {
            // Scripts are never merged for users without unfiltered_html;
            // the body save already applies the same trust boundary.
            $raw_head = (string) preg_replace( '#<script\b[^>]*>.*?</script\s*>#is', '', $raw_head );
            $raw_head = wp_kses( $raw_head, self::head_kses_allowlist() );
            $raw_head = trim( $raw_head );
            if ( '' === $raw_head ) {
                return new WP_Error(
                    'empty_head',
                    __( 'The supplied head markup held nothing permitted; the stored head was left untouched.', 'ai-site-importer' )
                );
            }
        }

        // Copies of the editor's own scripts sometimes ride along in pasted
        // markup; they must never be stored.
        $raw_head = ai_site_importer_strip_saved_editor_assets( $raw_head );

        $stored = (string) get_post_meta( $post_id, '_ai_site_importer_head', true );

        // 1. The page-CSS block, replaced by id.
        if ( preg_match( '#<style\b[^>]*\bid\s*=\s*(["\'])ais-page-css\1[^>]*>(.*?)</style\s*>#is', $raw_head, $m ) ) {
            list( $css, $repaired, $repair_notes ) = self::validate_page_css( $m[2] );
            $raw_head = str_replace( $m[0], '', $raw_head );
            $css_block = '<style id="ais-page-css">' . $css . '</style>';
            // Unchanged CSS used to be taken for "not found" and added again, so
            // a page grew with every save. The first block takes the new CSS and
            // any copies left by older versions go.
            $pattern = '#\s*<style\b[^>]*\bid\s*=\s*(["\'])ais-page-css\1[^>]*>.*?</style\s*>#is';
            $placed  = false;
            $merged  = preg_replace_callback(
                $pattern,
                static function () use ( $css_block, &$placed ) {
                    if ( $placed ) {
                        return '';
                    }
                    $placed = true;
                    return "\n" . $css_block;
                },
                $stored
            );
            if ( null !== $merged ) {
                $stored = $placed ? $merged : $stored . "\n" . $css_block;
            } elseif ( false === strpos( $stored, $css_block ) ) {
                $stored .= "\n" . $css_block;
            }
            if ( $repaired ) {
                $notes[] = sprintf(
                    /* translators: %s: comma-separated repair descriptions */
                    __( 'Page CSS repaired (%s).', 'ai-site-importer' ),
                    implode( ', ', $repair_notes )
                );
            }
        }

        // 2. Singleton tags replace the stored one; they must never double.
        $singletons = array(
            '#<title\b[^>]*>.*?</title\s*>#is',
            '#<meta\b[^>]*\bname\s*=\s*(["\'])robots\1[^>]*>#i',
            '#<meta\b[^>]*\bname\s*=\s*(["\'])description\1[^>]*>#i',
            '#<link\b[^>]*\brel\s*=\s*(["\'])canonical\1[^>]*>#i',
        );
        foreach ( $singletons as $pattern ) {
            if ( preg_match( $pattern, $raw_head, $m ) ) {
                $stored   = ai_site_importer_safe_replace( $pattern, '', $stored );
                $stored  .= "\n" . $m[0];
                $raw_head = str_replace( $m[0], '', $raw_head );
            }
        }

        // 3. Everything else is appended unless already stored.
        $remaining = trim( $raw_head );
        if ( '' !== $remaining ) {
            $norm_remaining = trim( (string) preg_replace( '/\s+/', ' ', $remaining ) );
            $norm_stored    = trim( (string) preg_replace( '/\s+/', ' ', $stored ) );
            if ( '' !== $norm_remaining && false === strpos( $norm_stored, $norm_remaining ) ) {
                $stored .= "\n" . $remaining;
            }
        }

        update_post_meta( $post_id, '_ai_site_importer_head', wp_slash( $stored ) );

        return implode( ' ', $notes );
    }

    /**
     * v6.5.1: validate a page-CSS block before it is stored.
     *
     * Returns array( $css, $repaired, $notes ). A stray </style> would end
     * the style element early and spill CSS as page text; an unclosed
     * comment would swallow the rest of the stylesheet. Both are repaired
     * rather than stored broken, and the repair is reported to the user.
     */
    private static function validate_page_css( $css ) {
        $css      = (string) $css;
        $repaired = false;
        $notes    = array();

        if ( false !== stripos( $css, '</style' ) ) {
            $css      = (string) preg_replace( '#</style\s*>#i', '', $css );
            $repaired = true;
            $notes[]  = __( 'stray </style> tag removed', 'ai-site-importer' );
        }
        if ( false !== stripos( $css, '<style' ) ) {
            $css      = (string) preg_replace( '#<style\b[^>]*>#i', '', $css );
            $repaired = true;
            $notes[]  = __( 'stray <style> tag removed', 'ai-site-importer' );
        }
        $open_comments  = substr_count( $css, '/*' );
        $close_comments = substr_count( $css, '*/' );
        if ( $open_comments > $close_comments ) {
            $css     .= str_repeat( '*/', $open_comments - $close_comments );
            $repaired = true;
            $notes[]  = __( 'unclosed CSS comment closed', 'ai-site-importer' );
        }

        return array( $css, $repaired, $notes );
    }

    /**
     * Strict allow-list sanitizer for the editor's managed element CSS.
     *
     * The editor produces one very specific, flat shape via the CSSOM:
     * base [data-ais-id="..."] rules for desktop, followed by two fixed
     * @media breakpoints containing the same kind of rules. Rather than
     * trying to generically sanitize arbitrary CSS, this rebuilds the
     * output from scratch using only pieces matching that allow-listed
     * grammar - anything else (a stray </style>, @import, expression(),
     * javascript:, url(), unexpected selectors) is dropped rather than
     * echoed back into every visitor's page.
     *
     * Output order is always base -> tablet -> mobile so the cascade
     * resolves correctly regardless of the order things were edited in.
     */
    private static function sanitize_ais_responsive_css( $css ) {
        if ( ! is_string( $css ) || $css === '' ) {
            return '';
        }

        $allowed_media_max_widths = array( 1024, 900, 767, 480 ); // v7.0.0: 1024/767 added, legacy 900/480 kept
        $output_blocks            = array();
        $base_source              = $css;

        // Pull the media blocks out first; whatever remains is base CSS.
        $media_sources = array();
        foreach ( $allowed_media_max_widths as $max_width ) {
            $pattern = '/@media\s*\(\s*max-width:\s*' . $max_width . 'px\s*\)\s*\{(.*?)\}\s*(?=(@media|$))/s';
            if ( preg_match( $pattern, $css, $media_match ) ) {
                $media_sources[ $max_width ] = $media_match[1];
            }
            $base_source = preg_replace( $pattern, '', $base_source );
        }

        // 1. Base (desktop) rules.
        $base_rules = self::sanitize_ais_rule_set( $base_source );
        if ( ! empty( $base_rules ) ) {
            $output_blocks[] = implode( "\n", $base_rules );
        }

        // 2. Breakpoint rules, tablet before mobile.
        foreach ( $allowed_media_max_widths as $max_width ) {
            if ( ! isset( $media_sources[ $max_width ] ) ) {
                continue;
            }
            $rules = self::sanitize_ais_rule_set( $media_sources[ $max_width ] );
            if ( ! empty( $rules ) ) {
                $output_blocks[] = '@media (max-width: ' . $max_width . 'px) { ' . implode( ' ', $rules ) . ' }';
            }
        }

        return implode( "\n", $output_blocks );
    }

    /**
     * Rebuilds every [data-ais-id="..."] rule found in a chunk of CSS,
     * keeping only declarations that pass the property/value allow-list.
     */
    private static function sanitize_ais_rule_set( $source ) {
        $rules = array();

        if ( ! preg_match_all( '/\[data-ais-id="([a-zA-Z0-9_-]+)"\](:hover)?\s*\{([^{}]*)\}/s', $source, $rule_matches, PREG_SET_ORDER ) ) { // v7.0.0: :hover support (hover is outside the brackets)
            return $rules;
        }

        foreach ( $rule_matches as $rule_match ) {
            $ais_id     = $rule_match[1];
            $is_hover   = isset( $rule_match[2] ) && $rule_match[2] === ':hover'; // v7.0.0
            $safe_decls = array();

            foreach ( explode( ';', $rule_match[3] ) as $decl ) { // v7.0.0: index shifted for :hover capture
                $decl = trim( $decl );
                if ( $decl === '' ) {
                    continue;
                }
                $parts = explode( ':', $decl, 2 );
                if ( count( $parts ) !== 2 ) {
                    continue;
                }
                $prop = trim( $parts[0] );
                $val  = trim( $parts[1] );

                if ( '' === $prop || '' === $val ) {
                    continue;
                }
                if ( ! preg_match( '/^-?[a-zA-Z-]+$/', $prop ) ) {
                    continue;
                }
                if ( preg_match( '/url\s*\(|expression\s*\(|javascript:|[<>]/i', $val ) ) {
                    continue;
                }
                if ( ! preg_match( '/^[a-zA-Z0-9#%.,()\-\s\/!\'"+*]*$/', $val ) ) {
                    continue;
                }

                $safe_decls[] = $prop . ': ' . $val . ';';
            }

            if ( ! empty( $safe_decls ) ) {
                $rules[] = '[data-ais-id="' . $ais_id . '"]' . ( $is_hover ? ':hover' : '' ) . ' { ' . implode( ' ', $safe_decls ) . ' }'; // v7.0.0: preserve :hover
            }
        }

        return $rules;
    }

    /**
     * Every image / video / audio reference inside a chunk of markup.
     *
     * Returns a list of array( 'raw' => as written in the markup,
     * 'url' => entity-decoded, 'kind' => image|video|audio|poster|background ).
     */
    private static function collect_media_refs( $html ) {
        $patterns = array(
            'image'      => '/<img\b[^>]*?\b(?:src|data-src|data-lazy-src)\s*=\s*["\']([^"\']+)["\']/i',
            'source'     => '/<source\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)["\']/i',
            'video'      => '/<video\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)["\']/i',
            'audio'      => '/<audio\b[^>]*?\bsrc\s*=\s*["\']([^"\']+)["\']/i',
            'poster'     => '/<video\b[^>]*?\bposter\s*=\s*["\']([^"\']+)["\']/i',
            'phone'      => '/<img\b[^>]*?\bdata-ais-phone\s*=\s*["\']([^"\']+)["\']/i',
            'background' => '/url\(\s*["\']?([^"\'()]+\.(?:png|jpe?g|gif|webp|avif|svg|ico|bmp|mp4|m4v|webm|ogv|mov|mp3|m4a|wav|ogg))["\']?\s*\)/i',
        );

        $refs = array();
        $seen = array();

        foreach ( $patterns as $kind => $pattern ) {
            if ( ! preg_match_all( $pattern, $html, $matches ) ) {
                continue;
            }
            foreach ( $matches[1] as $raw ) {
                $raw = trim( $raw );
                $url = trim( html_entity_decode( $raw, ENT_QUOTES ) );
                if ( '' === $url || '#' === $url || 0 === strpos( $url, 'data:' ) || 0 === strpos( $url, 'blob:' ) ) {
                    continue;
                }
                if ( isset( $seen[ $url ] ) ) {
                    continue;
                }
                $seen[ $url ] = true;
                $refs[]       = array(
                    'raw'  => $raw,
                    'url'  => $url,
                    'kind' => $kind,
                );
            }
        }

        return $refs;
    }

    /**
     * Absolute path of an imported asset, or '' when nothing matches.
     *
     * Handles the three shapes a broken reference can take: a correct uploads
     * URL whose file is gone, a path that was never rewritten, and a path that
     * still points at the designer's own computer. In every case the filename
     * is looked for inside the extracted import folders.
     */
    private static function locate_imported_file( $url ) {
        $upload = wp_upload_dir();
        $path   = explode( '?', $url );
        $path   = explode( '#', $path[0] );
        $path   = $path[0];

        if ( 0 === strpos( $path, $upload['baseurl'] ) ) {
            $candidate = str_replace( $upload['baseurl'], $upload['basedir'], $path );
            if ( is_file( $candidate ) ) {
                return $candidate;
            }
        }

        if ( ! class_exists( 'AI_Site_Importer_Image_Anchor' ) ) {
            return '';
        }

        $basename = basename( str_replace( '\\', '/', rawurldecode( $path ) ) );
        if ( '' === $basename ) {
            return '';
        }
        if ( ! AI_Site_Importer_Image_Anchor::is_media_extension( pathinfo( $basename, PATHINFO_EXTENSION ) ) ) {
            return '';
        }

        $index = self::imported_file_index();
        $key   = strtolower( $basename );

        return isset( $index[ $key ] ) ? $index[ $key ] : '';
    }

    /**
     * filename => absolute path for every media file in uploads/imported-sites.
     * Built once per request; the tree is walked only when it is first needed.
     */
    private static function imported_file_index() {
        static $index = null;
        if ( null !== $index ) {
            return $index;
        }

        $index  = array();
        $upload = wp_upload_dir();
        $base   = trailingslashit( $upload['basedir'] ) . 'imported-sites';

        if ( ! is_dir( $base ) ) {
            return $index;
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $base, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( ! $file->isFile() ) {
                    continue;
                }
                if ( ! AI_Site_Importer_Image_Anchor::is_media_extension( $file->getExtension() ) ) {
                    continue;
                }
                $key = strtolower( $file->getFilename() );
                if ( ! isset( $index[ $key ] ) ) {
                    $index[ $key ] = $file->getPathname();
                }
            }
        } catch ( Exception $e ) {}

        return $index;
    }

    /**
     * Register a file that already lives inside uploads as a Media Library
     * item. Thin wrapper so both the diagnostic and the repair tool go through
     * the same engine as the importer.
     *
     * @return int Attachment id, or 0.
     */
    private static function register_upload_in_library( $abs_path, $alt = '', $title = '' ) {
        if ( ! class_exists( 'AI_Site_Importer_Media_Library' ) ) {
            return 0;
        }

        $outcome = AI_Site_Importer_Media_Library::register_file( $abs_path, $alt, $title );

        return (int) $outcome['id'];
    }

    /**
     * The extracted folder an imported page came from.
     *
     * Read from the import history where possible; otherwise worked out from
     * a file the page actually uses, which also covers imports made before the
     * history recorded a folder name.
     */
    private static function import_root_for_page( $page_id, $sample_file = '' ) {
        $upload = wp_upload_dir();
        $base   = trailingslashit( $upload['basedir'] ) . 'imported-sites/';

        $session = get_post_meta( $page_id, '_ai_site_importer_session', true );
        if ( $session ) {
            $history = get_option( '_ai_site_importer_history', array() );
            if ( ! empty( $history[ $session ]['folder_name'] ) ) {
                $candidate = $base . $history[ $session ]['folder_name'];
                if ( is_dir( $candidate ) ) {
                    return $candidate;
                }
            }
        }

        if ( $sample_file ) {
            $normal = str_replace( '\\', '/', $sample_file );
            $marker = str_replace( '\\', '/', $base );
            if ( 0 === strpos( $normal, $marker ) ) {
                $rest    = substr( $normal, strlen( $marker ) );
                $segment = explode( '/', $rest );
                $folder  = $marker . $segment[0];
                if ( is_dir( $folder ) ) {
                    return $folder;
                }
            }
        }

        return '';
    }

    public function ajax_media_report() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }

        $page_id = isset( $_POST['page_id'] ) ? intval( $_POST['page_id'] ) : 0;
        $post    = $page_id ? get_post( $page_id ) : null;
        if ( ! $post ) {
            wp_send_json_error( array( 'message' => __( 'Page not found.', 'ai-site-importer' ) ) );
        }

        $html = $post->post_content . "\n" . (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
        $refs = self::collect_media_refs( $html );

        $upload     = wp_upload_dir();
        $results    = array();
        $missing    = 0;
        $repairable = 0;

        foreach ( $refs as $ref ) {
            $url    = $ref['url'];
            $status = 'unknown';
            $note   = '';
            $broken = false;

            if ( preg_match( '#^(?:file://|[a-zA-Z]:[\\\\/])#', $url ) ) {
                $status = 'local-path';
                $note   = __( 'Points at a folder on your own computer, so no visitor can ever load it.', 'ai-site-importer' );
                $broken = true;
            } elseif ( 0 === strpos( $url, $upload['baseurl'] ) ) {
                $path   = explode( '?', str_replace( $upload['baseurl'], $upload['basedir'], $url ) );
                $exists = is_file( $path[0] );
                $status = $exists ? 'ok' : 'missing';
                if ( ! $exists ) {
                    $note   = __( 'The page asks for this file in the right place, but it is not on the server.', 'ai-site-importer' );
                    $broken = true;
                }
            } elseif ( preg_match( '#^https?://#i', $url ) ) {
                $host      = wp_parse_url( $url, PHP_URL_HOST );
                $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
                if ( $host && $site_host && 0 === strcasecmp( $host, $site_host ) ) {
                    $local  = ABSPATH . ltrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
                    $exists = is_file( $local );
                    $status = $exists ? 'ok' : 'missing';
                    if ( ! $exists ) {
                        $note   = __( 'An address on this site that has no file behind it.', 'ai-site-importer' );
                        $broken = true;
                    }
                } else {
                    $status = 'external';
                    $note   = __( 'Loads from another website - it only works while that site keeps serving it.', 'ai-site-importer' );
                }
            } else {
                $candidate = untrailingslashit( ABSPATH ) . '/' . ltrim( explode( '?', $url )[0], '/' );
                if ( is_file( $candidate ) ) {
                    $status = 'ok';
                } else {
                    $status = 'unresolved';
                    $note   = __( 'A relative path that was never pointed at the imported files.', 'ai-site-importer' );
                    $broken = true;
                }
            }

            $can_fix = false;
            if ( $broken ) {
                $missing++;
                $can_fix = ( '' !== self::locate_imported_file( $url ) );
                if ( $can_fix ) {
                    $repairable++;
                    $note .= ' ' . __( 'The file itself was found in your import folder, so Fix Media can reconnect it.', 'ai-site-importer' );
                } else {
                    $note .= ' ' . __( 'This file is not anywhere in your import folder - it was never inside the ZIP.', 'ai-site-importer' );
                }
            }

            $results[] = array(
                'url'     => $url,
                'kind'    => $ref['kind'],
                'status'  => $status,
                'note'    => trim( $note ),
                'can_fix' => $can_fix,
            );
        }

        wp_send_json_success( array(
            'total'      => count( $results ),
            'missing'    => $missing,
            'repairable' => $repairable,
            'items'      => $results,
        ) );
    }

    /**
     * Reconnect broken media and pull everything this page uses into the
     * Media Library.
     *
     * Two separate jobs, both safe to run repeatedly:
     *   1. A reference whose file is missing is re-pointed at the real file,
     *      found by filename inside uploads/imported-sites.
     *   2. Every file the page uses is registered as a Media Library item in
     *      place, so images and videos appear under Media without being
     *      duplicated on disk.
     */
    public function ajax_fix_media() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }

        $page_id = isset( $_POST['page_id'] ) ? intval( $_POST['page_id'] ) : 0;
        $post    = $page_id ? get_post( $page_id ) : null;
        if ( ! $post ) {
            wp_send_json_error( array( 'message' => __( 'Page not found.', 'ai-site-importer' ) ) );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $content = $post->post_content;
        $head    = (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
        $refs    = self::collect_media_refs( $content . "\n" . $head );

        // Alt text and titles as written in the markup, so the attachments
        // carry the same description the page uses.
        $meta_map = array();
        if ( class_exists( 'AI_Site_Importer_Media_Library' ) ) {
            $meta_map = AI_Site_Importer_Media_Library::harvest_media_meta( $content );
            $meta_map = AI_Site_Importer_Media_Library::harvest_media_meta( $head, $meta_map );
        }

        $upload      = wp_upload_dir();
        $site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
        $reconnect   = array();
        $fixed       = 0;
        $registered  = 0;
        $unfixable   = array();
        $remaining   = 0;
        $sample_file = '';

        // Files the page actually uses come first, so a broken image is
        // reconnected even if the run has to stop early.
        $started = microtime( true );
        $budget  = 18.0;

        foreach ( $refs as $ref ) {
            $url = $ref['url'];

            if ( ( microtime( true ) - $started ) > $budget ) {
                $remaining++;
                continue;
            }

            $file = self::locate_imported_file( $url );

            if ( '' === $file ) {
                // Nothing on disk matches. Only report it when it is actually
                // broken - a file hosted on another site is left alone.
                $host       = wp_parse_url( $url, PHP_URL_HOST );
                $is_foreign = ( $host && $site_host && 0 !== strcasecmp( $host, $site_host ) );
                if ( ! $is_foreign ) {
                    $unfixable[] = $url;
                }
                continue;
            }

            if ( '' === $sample_file ) {
                $sample_file = $file;
            }

            $key  = strtolower( basename( $file ) );
            $meta = isset( $meta_map[ $key ] ) ? $meta_map[ $key ] : array();

            $attachment_id = self::register_upload_in_library(
                $file,
                isset( $meta['alt'] ) ? $meta['alt'] : '',
                isset( $meta['title'] ) ? $meta['title'] : ''
            );
            if ( $attachment_id ) {
                $registered++;
            }

            $new_url = $attachment_id ? wp_get_attachment_url( $attachment_id ) : '';
            if ( ! $new_url ) {
                // Could not become an attachment (an SVG on a site that blocks
                // them, for instance) - still rebuild a working direct URL.
                $basedir = trailingslashit( str_replace( '\\', '/', $upload['basedir'] ) );
                $normal  = str_replace( '\\', '/', $file );
                if ( 0 !== strpos( $normal, $basedir ) ) {
                    continue;
                }
                $new_url = trailingslashit( $upload['baseurl'] ) . ltrim( substr( $normal, strlen( $basedir ) ), '/' );
            }

            if ( $new_url && $new_url !== $url ) {
                $reconnect[ $ref['raw'] ] = $new_url;
                $fixed++;
            }
        }

        if ( ! empty( $reconnect ) ) {
            // Longest reference first: a short path must never be rewritten
            // while it is still part of a longer one.
            $keys = array_keys( $reconnect );
            usort( $keys, function ( $a, $b ) {
                return strlen( $b ) - strlen( $a );
            } );

            foreach ( $keys as $from ) {
                $to      = $reconnect[ $from ];
                $content = str_replace( $from, $to, $content );
                $head    = str_replace( $from, $to, $head );
            }

            wp_update_post( array(
                'ID'           => $page_id,
                'post_content' => wp_slash( $content ),
            ) );
            update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $head ) );
        }

        // Then sweep the rest of the import folder, so media that no page
        // happens to reference still lands in the Media Library.
        $swept = array( 'added' => 0, 'skipped' => 0, 'remaining' => 0, 'failed' => 0 );
        $root  = self::import_root_for_page( $page_id, $sample_file );

        if ( $root && class_exists( 'AI_Site_Importer_Media_Library' ) ) {
            $left = $budget + 8.0 - ( microtime( true ) - $started );
            if ( $left > 2.0 ) {
                $swept = AI_Site_Importer_Media_Library::register_folder( $root, $meta_map, $left );
                $registered += $swept['added'];
                $remaining  += $swept['remaining'];
            } else {
                $remaining++;
            }
        }

        $message = sprintf(
            /* translators: 1: number of reconnected files, 2: number added to the Media Library */
            __( 'Reconnected %1$d files and added %2$d to the Media Library with their alt text and titles.', 'ai-site-importer' ),
            $fixed,
            $registered
        );

        wp_send_json_success( array(
            'fixed'      => $fixed,
            'registered' => $registered,
            'remaining'  => $remaining,
            'unfixable'  => array_values( array_unique( $unfixable ) ),
            'message'    => $message,
        ) );
    }

    /**
     * Turn one page's header and footer into the site-wide shared copy, then
     * point every other imported page at it.
     *
     * Each page keeps its own placeholder where its own header used to be, so
     * a page whose header could not be detected is simply left alone rather
     * than being given someone else's markup.
     */
    public function ajax_build_parts() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Parts engine unavailable.', 'ai-site-importer' ) ) );
        }

        $source_id = isset( $_POST['source_id'] ) ? intval( $_POST['source_id'] ) : 0;
        $wanted    = isset( $_POST['parts'] ) ? (array) $_POST['parts'] : AI_Site_Importer_Parts::names();
        $wanted    = array_values( array_intersect(
            array_map( 'sanitize_key', $wanted ),
            AI_Site_Importer_Parts::names()
        ) );

        $source = $source_id ? get_post( $source_id ) : null;
        if ( ! $source ) {
            wp_send_json_error( array( 'message' => __( 'Pick the page to take the header and footer from.', 'ai-site-importer' ) ) );
        }
        if ( empty( $wanted ) ) {
            wp_send_json_error( array( 'message' => __( 'Choose the header, the footer, or both.', 'ai-site-importer' ) ) );
        }

        // The chosen page is tried first, then every other page of the same
        // import. One page carrying a header is the whole requirement: plenty
        // of templates put it on an inner page and leave the homepage a bare
        // hero, and answering "none found" there helped nobody.
        $session    = AI_Site_Importer_Parts::session_for_page( $source_id );
        $candidates = array_merge( array( $source_id ), AI_Site_Importer_Parts::imported_page_ids( $session ) );
        $candidates = array_values( array_unique( array_map( 'intval', $candidates ) ) );

        $created  = array();
        $borrowed = array();

        foreach ( $wanted as $which ) {
            foreach ( $candidates as $candidate ) {
                if ( ! AI_Site_Importer_Parts::adopt( $which, $candidate, $session ) ) {
                    continue;
                }

                $created[] = $which;
                if ( $candidate !== $source_id ) {
                    $borrowed[ $which ] = get_the_title( $candidate );
                }
                break;
            }
        }

        if ( empty( $created ) ) {
            wp_send_json_error( array(
                'message' => sprintf(
                    /* translators: %s: page title */
                    __( 'No header or footer could be found on "%s", or on any other page of that import. Open one of those pages and check it has a <header> or <footer> section.', 'ai-site-importer' ),
                    $source->post_title
                ),
            ) );
        }

        $linked  = 0;
        $skipped = 0;

        foreach ( AI_Site_Importer_Parts::imported_page_ids() as $pid ) {
            $result = AI_Site_Importer_Parts::link_page( $pid );
            if ( ! empty( $result ) ) {
                $linked++;
            } else {
                $skipped++;
            }
        }

        $message = sprintf(
            /* translators: 1: header and/or footer, 2: number of pages */
            __( 'Global %1$s created and now shared by %2$d pages.', 'ai-site-importer' ),
            implode( ' & ', $created ),
            $linked
        );

        foreach ( $borrowed as $which => $title ) {
            $message .= ' ' . sprintf(
                /* translators: 1: header or footer, 2: page title */
                __( 'The %1$s came from "%2$s", the page of this import that had one.', 'ai-site-importer' ),
                $which,
                $title
            );
        }

        if ( $skipped ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of pages left alone */
                __( '%d page(s) had nothing matching to replace and were left untouched.', 'ai-site-importer' ),
                $skipped
            );
        }

        if ( ! empty( $not_found ) ) {
            $message .= ' ' . sprintf(
                /* translators: %s: header or footer */
                __( 'No %s was found on the source page.', 'ai-site-importer' ),
                implode( ' & ', $not_found )
            );
        }

        wp_send_json_success( array(
            'message' => $message,
            'created' => $created,
            'linked'  => $linked,
        ) );
    }

    /**
     * Give every page its own copy back and switch the shared parts off.
     * Nothing is lost: the markup is written back into each page first.
     */
    public function ajax_detach_parts() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Parts engine unavailable.', 'ai-site-importer' ) ) );
        }

        $restored = 0;
        foreach ( AI_Site_Importer_Parts::imported_page_ids() as $pid ) {
            if ( AI_Site_Importer_Parts::unlink_page( $pid ) ) {
                $restored++;
            }
        }

        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $part = AI_Site_Importer_Parts::get( $which );
            AI_Site_Importer_Parts::save( $which, $part['html'], false );
        }

        wp_send_json_success( array(
            'message' => sprintf(
                /* translators: %d: number of pages */
                __( 'Shared header and footer switched off. %d pages now hold their own copy again.', 'ai-site-importer' ),
                $restored
            ),
        ) );
    }

    /**
     * v6.5.1: repair operations for the shared-parts linkage, from the
     * Repairs section of the Global Header & Footer card.
     */
    public function ajax_parts_repair_sessions() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Parts engine unavailable.', 'ai-site-importer' ) ) );
        }

        $result = AI_Site_Importer_Parts::repair_isolated_sessions();
        if ( isset( $result['error'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No primary import found to link the pages to.', 'ai-site-importer' ) ) );
        }

        wp_send_json_success( array(
            'message' => sprintf(
                /* translators: %d: number of pages */
                _n(
                    '%d page moved into the site session and relinked to the shared header/footer.',
                    '%d pages moved into the site session and relinked to the shared header/footer.',
                    (int) $result['pages_moved'],
                    'ai-site-importer'
                ),
                (int) $result['pages_moved']
            ),
        ) );
    }

    public function ajax_parts_reset_linkage() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Parts engine unavailable.', 'ai-site-importer' ) ) );
        }

        $result = AI_Site_Importer_Parts::reset_linkage();
        if ( empty( $result['reset'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No header or footer could be adopted from any page, so the previous copies were kept. Nothing changed.', 'ai-site-importer' ) ) );
        }

        wp_send_json_success( array(
            'message' => __( 'Parts linkage reset: fresh header/footer adopted from your pages. The old copies are kept as a one-step undo below.', 'ai-site-importer' ),
        ) );
    }

    public function ajax_parts_restore_previous() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Parts engine unavailable.', 'ai-site-importer' ) ) );
        }

        $restored = array();
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            if ( AI_Site_Importer_Parts::restore_previous( $which ) ) {
                $restored[] = $which;
            }
        }
        if ( empty( $restored ) ) {
            wp_send_json_error( array( 'message' => __( 'No previous copies found to restore.', 'ai-site-importer' ) ) );
        }

        wp_send_json_success( array(
            'message' => sprintf(
                /* translators: %s: header and/or footer */
                __( 'Previous %s restored.', 'ai-site-importer' ),
                implode( ' & ', $restored )
            ),
        ) );
    }

    /**
     * Put back the backslash on CSS escapes that lost one.
     *
     * A tick icon is written as content:"\2713". Earlier versions handed that
     * markup straight to update_post_meta(), which unslashes what it is given,
     * so the backslash was eaten and the page ended up with content:"2713" -
     * rendering the literal digits instead of the icon. The same happened to
     * every icon-font glyph (\f00c, \e908 and friends).
     *
     * Only a quoted value that is entirely hex digits AND contains at least
     * one digit is repaired, so real words made of a-f letters - "cafe",
     * "beef", "faded" - are never touched.
     *
     * @param int $count Filled with the number of escapes restored.
     */
    private static function restore_css_escapes( $css, &$count ) {
        $count = 0;

        if ( ! is_string( $css ) || '' === $css || false === stripos( $css, 'content' ) ) {
            return $css;
        }

        $repaired = preg_replace_callback(
            '/(content\s*:\s*)(["\'])([0-9a-fA-F]{2,6})\2/',
            function ( $m ) use ( &$count ) {
                // No digit means it is a word, not a stripped escape.
                if ( ! preg_match( '/[0-9]/', $m[3] ) ) {
                    return $m[0];
                }
                $count++;
                return $m[1] . $m[2] . '\\' . $m[3] . $m[2];
            },
            $css
        );

        return ( null === $repaired ) ? $css : $repaired;
    }

    public function ajax_repair_icons() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Engine unavailable.', 'ai-site-importer' ) ) );
        }

        $pages_fixed = 0;
        $icons_fixed = 0;

        foreach ( AI_Site_Importer_Parts::imported_page_ids() as $page_id ) {
            $post = get_post( $page_id );
            if ( ! $post ) {
                continue;
            }

            $head = (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
            $css  = (string) get_post_meta( $page_id, '_ai_site_importer_responsive_css', true );

            $new_content = self::restore_css_escapes( $post->post_content, $n_content );
            $new_head    = self::restore_css_escapes( $head, $n_head );
            $new_css     = self::restore_css_escapes( $css, $n_css );

            $total = $n_content + $n_head + $n_css;
            if ( ! $total ) {
                continue;
            }

            if ( $n_content ) {
                wp_update_post( array(
                    'ID'           => $page_id,
                    'post_content' => wp_slash( $new_content ),
                ) );
            }
            if ( $n_head ) {
                update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $new_head ) );
            }
            if ( $n_css ) {
                update_post_meta( $page_id, '_ai_site_importer_responsive_css', wp_slash( $new_css ) );
            }

            $pages_fixed++;
            $icons_fixed += $total;
        }

        $message = $icons_fixed
            ? sprintf(
                /* translators: 1: number of icons, 2: number of pages */
                __( 'Restored %1$d icon codes across %2$d pages. Reload the live page to see them.', 'ai-site-importer' ),
                $icons_fixed,
                $pages_fixed
            )
            : __( 'Nothing to repair - no damaged icon codes were found.', 'ai-site-importer' );

        wp_send_json_success( array(
            'message' => $message,
            'icons'   => $icons_fixed,
            'pages'   => $pages_fixed,
        ) );
    }

    /**
     * v7.0.0: My Designs - globally synced saved designs.
     * Stored in a single site option so every editor user sees the same
     * library, on every page. Each design keeps its HTML plus the managed
     * stylesheet rules that belonged to the saved element.
     */
    const AIS_DESIGNS_OPTION = 'ai_site_importer_saved_designs';

    private function ais_get_designs() {
        $designs = get_option( self::AIS_DESIGNS_OPTION, array() );
        return is_array( $designs ) ? $designs : array();
    }

    private function ais_set_designs( $designs ) {
        update_option( self::AIS_DESIGNS_OPTION, array_values( $designs ), false );
    }

    public function ajax_save_design() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        // Same trust boundary as saving a page from the editor: people who may
        // not post unfiltered HTML get the usual filter (which drops icons and
        // forms); everyone else keeps the section exactly as built.
        $html = isset( $_POST['html'] ) ? wp_unslash( $_POST['html'] ) : '';
        if ( ! current_user_can( 'unfiltered_html' ) ) {
            $html = wp_kses_post( $html );
        }
        // sanitize_textarea_field would eat the %XX in data: URLs, so strip
        // tags only and drop the few CSS features that can run code.
        $css = isset( $_POST['css'] ) ? wp_strip_all_tags( wp_unslash( $_POST['css'] ), false ) : '';
        $css = preg_replace( '/@import[^;]*;?|expression\s*\(|javascript\s*:|behavior\s*:|-moz-binding/i', '', $css );
        if ( $name === '' || $html === '' ) {
            wp_send_json_error( array( 'message' => __( 'A name and selected element are required.', 'ai-site-importer' ) ) );
        }
        // Strip editor-only attributes so saved designs are clean markup.
        $html = preg_replace( '/\sdata-ais-id="[^"]*"/', '', $html );
        $html = preg_replace( '/\sdata-ai-editor-temp-id="[^"]*"/', '', $html );

        $designs = $this->ais_get_designs();
        $designs[] = array(
            'id'      => 'dsg_' . wp_generate_password( 12, false ),
            'name'    => $name,
            'html'    => $html,
            'css'     => $css,
            'created' => current_time( 'mysql' ),
        );
        // Keep the library bounded - 200 designs max, oldest dropped first.
        if ( count( $designs ) > 200 ) {
            $designs = array_slice( $designs, -200 );
        }
        $this->ais_set_designs( $designs );
        wp_send_json_success( array(
            'message' => __( 'Template saved. Find it under Library, My templates.', 'ai-site-importer' ),
            'count'   => count( $designs ),
        ) );
    }

    public function ajax_get_designs() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        $designs = $this->ais_get_designs();
        // List view carries no markup - the full HTML is fetched on insert.
        $list = array_map( function( $d ) {
            return array(
                'id'      => isset( $d['id'] ) ? $d['id'] : '',
                'name'    => isset( $d['name'] ) ? $d['name'] : '',
                'created' => isset( $d['created'] ) ? $d['created'] : '',
            );
        }, $designs );
        wp_send_json_success( array( 'designs' => array_reverse( $list ) ) );
    }

    public function ajax_delete_design() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        $id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $designs = $this->ais_get_designs();
        $found = null;
        foreach ( $designs as $d ) {
            if ( isset( $d['id'] ) && $d['id'] === $id ) {
                $found = $d;
                break;
            }
        }
        if ( ! $found ) {
            wp_send_json_error( array( 'message' => __( 'Design not found.', 'ai-site-importer' ) ) );
        }
        // This endpoint doubles as the single-design fetcher: when the
        // editor inserts a design it asks for the full HTML+CSS by id.
        if ( isset( $_POST['fetch'] ) && $_POST['fetch'] === '1' ) {
            wp_send_json_success( array(
                'html' => isset( $found['html'] ) ? $found['html'] : '',
                'css'  => isset( $found['css'] ) ? $found['css'] : '',
                'name' => isset( $found['name'] ) ? $found['name'] : '',
            ) );
        }
        $designs = array_values( array_filter( $designs, function( $d ) use ( $id ) {
            return ! isset( $d['id'] ) || $d['id'] !== $id;
        } ) );
        $this->ais_set_designs( $designs );
        wp_send_json_success( array( 'message' => __( 'Design deleted.', 'ai-site-importer' ) ) );
    }

    public function ajax_save_global_styles() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }

        $raw     = isset( $_POST['global_styles'] ) ? wp_unslash( $_POST['global_styles'] ) : '';
        $decoded = json_decode( $raw, true );
        if ( ! is_array( $decoded ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid global styles payload.', 'ai-site-importer' ) ) );
        }

        $sanitized = array( 'colors' => array(), 'typography' => array() );

        if ( ! empty( $decoded['colors'] ) && is_array( $decoded['colors'] ) ) {
            foreach ( $decoded['colors'] as $color ) {
                if ( ! is_array( $color ) || empty( $color['id'] ) ) {
                    continue;
                }
                $id   = sanitize_html_class( $color['id'] );
                $hex  = isset( $color['hex'] ) ? sanitize_hex_color( $color['hex'] ) : '';
                $name = isset( $color['name'] ) ? sanitize_text_field( $color['name'] ) : '';
                if ( ! $id || ! $hex ) {
                    continue;
                }
                $sanitized['colors'][] = array(
                    'id'   => $id,
                    'name' => $name ? $name : $id,
                    'hex'  => $hex,
                );
            }
        }

        if ( ! empty( $decoded['typography'] ) && is_array( $decoded['typography'] ) ) {
            foreach ( array( 'body', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'button' ) as $key ) {
                if ( empty( $decoded['typography'][ $key ] ) || ! is_array( $decoded['typography'][ $key ] ) ) {
                    continue;
                }
                $t = $decoded['typography'][ $key ];
                $sanitized['typography'][ $key ] = array(
                    'fontFamily'    => isset( $t['fontFamily'] ) ? ai_site_importer_sanitize_font_family( $t['fontFamily'] ) : '',
                    'fontSize'      => isset( $t['fontSize'] ) ? ai_site_importer_sanitize_css_token( $t['fontSize'] ) : '',
                    'fontWeight'    => isset( $t['fontWeight'] ) ? ai_site_importer_sanitize_css_token( $t['fontWeight'] ) : '',
                    'lineHeight'    => isset( $t['lineHeight'] ) ? ai_site_importer_sanitize_css_token( $t['lineHeight'] ) : '',
                    'letterSpacing' => isset( $t['letterSpacing'] ) ? ai_site_importer_sanitize_css_token( $t['letterSpacing'] ) : '',
                );
            }
        }

        update_option( 'ai_site_importer_global_styles', $sanitized, false );
        if ( isset( $_POST['site_style'] ) ) {
            AI_Site_Importer_Site_Style::save( wp_unslash( $_POST['site_style'] ) );
        }

        wp_send_json_success( array(
            'message' => __( 'Global styles saved.', 'ai-site-importer' ),
            'css'     => ai_site_importer_render_global_styles_css( $sanitized ),
            'design'  => AI_Site_Importer_Builder::design_css(),
            'scale'   => AI_Site_Importer_Site_Style::get(),
        ) );
    }

    public function ajax_sync_images() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }

        $page_id = isset( $_POST['page_id'] ) ? intval( $_POST['page_id'] ) : 0;
        if ( ! $page_id ) {
            wp_send_json_error( array( 'message' => __( 'Invalid page ID.', 'ai-site-importer' ) ) );
        }

        $post = get_post( $page_id );
        if ( ! $post ) {
            wp_send_json_error( array( 'message' => __( 'Page not found.', 'ai-site-importer' ) ) );
        }

        $content = $post->post_content;
        $raw_body = preg_replace( '/^<!-- wp:html -->\s*|\s*<!-- \/wp:html -->$/s', '', $content );

        $image_anchor = new AI_Site_Importer_Image_Anchor();
        $result = $image_anchor->process_html( $raw_body );

        $wrapped_content = "<!-- wp:html -->\n" . $result['html'] . "\n<!-- /wp:html -->";
        wp_update_post( array(
            'ID'           => $page_id,
            'post_content' => wp_slash( $wrapped_content ),
        ) );

        $head_content = get_post_meta( $page_id, '_ai_site_importer_head', true );
        if ( ! empty( $result['position_css'] ) && strpos( $head_content, 'ai-image-locked' ) === false ) {
            $head_content .= "\n<style>\n" . $result['position_css'] . "\n</style>\n";
            update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $head_content ) );
        }

        update_post_meta( $page_id, '_ai_site_importer_image_count', $result['image_count'] );

        wp_send_json_success( array(
            'message'          => sprintf( __( 'Locked & Synced %d AI images on %s', 'ai-site-importer' ), $result['image_count'], $post->post_title ),
            'image_count'      => $result['image_count'],
            'sideloaded_count' => $result['sideloaded_count'],
        ) );
    }

    public function ajax_toggle_responsive() {
        $nonce_valid = false;
        if ( isset( $_POST['nonce'] ) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
            if ( wp_verify_nonce( $nonce, 'ai_site_importer_delete' ) || wp_verify_nonce( $nonce, 'ai_site_editor_save' ) ) {
                $nonce_valid = true;
            }
        }
        if ( ! $nonce_valid ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'ai-site-importer' ) ) );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        $page_id = isset( $_POST['page_id'] ) ? intval( $_POST['page_id'] ) : 0;
        if ( ! $page_id || ! in_array( get_post_type( $page_id ), array( 'page', 'post' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid page ID.', 'ai-site-importer' ) ) );
        }
        $enable = isset( $_POST['enable'] ) ? sanitize_text_field( $_POST['enable'] ) : '1';
        if ( $enable === '1' ) {
            $result = AI_Site_Importer_Responsive_Optimizer::enable_responsive_for_page( $page_id );
            if ( $result ) {
                wp_send_json_success( array(
                    'message' => __( 'Responsive optimization enabled for this page.', 'ai-site-importer' ),
                    'enabled' => true,
                ) );
            } else {
                wp_send_json_error( array( 'message' => __( 'Could not enable responsive optimization.', 'ai-site-importer' ) ) );
            }
        } else {
            AI_Site_Importer_Responsive_Optimizer::set_responsive_enabled( $page_id, false );
            wp_send_json_success( array(
                'message' => __( 'Responsive optimization disabled for this page.', 'ai-site-importer' ),
                'enabled' => false,
            ) );
        }
    }

    public function ajax_toggle_responsive_bulk() {
        check_ajax_referer( 'ai_site_importer_delete', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ) );
        }
        $session_id = isset( $_POST['session_id'] ) ? sanitize_text_field( $_POST['session_id'] ) : '';
        $enable     = isset( $_POST['enable'] ) ? sanitize_text_field( $_POST['enable'] ) : '1';
        if ( empty( $session_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Missing session ID.', 'ai-site-importer' ) ) );
        }
        if ( $enable === '1' ) {
            $result = AI_Site_Importer_Responsive_Optimizer::apply_responsive_to_all_pages( $session_id );
        } else {
            $result = AI_Site_Importer_Responsive_Optimizer::remove_responsive_from_all_pages( $session_id );
        }
        if ( $result ) {
            wp_send_json_success( array(
                'message' => $enable === '1'
                    ? __( 'Responsive optimization enabled for all pages in this import.', 'ai-site-importer' )
                    : __( 'Responsive optimization disabled for all pages in this import.', 'ai-site-importer' ),
                'enabled' => $enable === '1',
            ) );
        } else {
            wp_send_json_error( array( 'message' => __( 'Could not toggle responsive optimization.', 'ai-site-importer' ) ) );
        }
    }

    /* ==========================================================================
       ADD OR REPLACE PAGES INSIDE A LIVE IMPORT
       ========================================================================== */

    /**
     * Handles the "add pages to an existing site" form.
     *
     * The point of this form is that it never disturbs anything already
     * imported: only the files the user hands over are re-read.
     */
    /**
     * v6.10.0: single .html/.htm file upload from the Import screen. Chatbots
     * (ChatGPT, Claude, Gemini) hand over one self-contained HTML file far
     * more often than a ZIP - this runs it through the exact-copy pipeline:
     * scripts survive, the head is kept verbatim, Next.js payloads are
     * stripped. A lone file has no asset folder, so relative asset URLs are
     * left untouched and absolute (CDN / font) URLs keep working.
     */
    public function handle_single_file_import() {
        if ( ! isset( $_POST['ai_site_single_file_submit'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ai_site_single_file_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ai_site_single_file_nonce'] ) ), 'ai_site_importer_single_file' ) ) {
            return;
        }

        $redirect = admin_url( 'admin.php?page=ai-site-import' );

        if ( empty( $_FILES['ai_site_single_html'] ) || ! is_array( $_FILES['ai_site_single_html'] ) ) {
            $this->set_admin_notice( 'error', __( 'Please choose an HTML file to upload.', 'ai-site-importer' ) );
            wp_safe_redirect( $redirect );
            exit;
        }

        $file = $_FILES['ai_site_single_html'];
        if ( ! isset( $file['error'] ) || $file['error'] !== UPLOAD_ERR_OK ) {
            $this->set_admin_notice( 'error', __( 'The file could not be uploaded. Please try again.', 'ai-site-importer' ) );
            wp_safe_redirect( $redirect );
            exit;
        }

        $ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'html', 'htm' ), true ) ) {
            $this->set_admin_notice( 'error', __( 'Only .html and .htm files can be imported this way. For a full site with an asset folder, use the ZIP upload.', 'ai-site-importer' ) );
            wp_safe_redirect( $redirect );
            exit;
        }

        if ( $file['size'] > 10 * 1048576 ) {
            $this->set_admin_notice( 'error', __( 'The file is too large (10 MB max). Split it or use the ZIP upload.', 'ai-site-importer' ) );
            wp_safe_redirect( $redirect );
            exit;
        }

        $tmp = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';
        if ( empty( $tmp ) || ! is_readable( $tmp ) ) {
            $this->set_admin_notice( 'error', __( 'The uploaded file could not be read.', 'ai-site-importer' ) );
            wp_safe_redirect( $redirect );
            exit;
        }

        $html = file_get_contents( $tmp );
        if ( false === $html || '' === trim( $html ) ) {
            $this->set_admin_notice( 'error', __( 'The file appears to be empty.', 'ai-site-importer' ) );
            wp_safe_redirect( $redirect );
            exit;
        }

        $fallback = ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( (string) $file['name'], PATHINFO_FILENAME ) ) );
        $title = isset( $_POST['ai_site_single_file_title'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_site_single_file_title'] ) ) : '';
        if ( '' === $title ) {
            $title = $fallback;
        }
        $status = isset( $_POST['ai_site_single_file_status'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_site_single_file_status'] ) ) : 'draft';

        $parser   = new AI_Site_Importer_Parser();
        $page_id  = $parser->import_exact_copy_html( $html, '', pathinfo( (string) $file['name'], PATHINFO_BASENAME ), array(
            'page_title'  => $title,
            'post_status' => $status,
            'source_url'  => '',
        ) );

        if ( is_wp_error( $page_id ) ) {
            $this->set_admin_notice( 'error', $page_id->get_error_message() );
            wp_safe_redirect( $redirect );
            exit;
        }

        update_post_meta( $page_id, '_ai_site_importer_source_file', 'single-file-upload:' . sanitize_file_name( (string) $file['name'] ) );

        $this->set_admin_notice(
            'success',
            sprintf(
                /* translators: 1: page title, 2: edit URL, 3: view URL */
                __( 'Imported "%1$s". <a href="%2$s">Edit it in the visual editor</a> or <a href="%3$s" target="_blank" rel="noopener">view the page</a>.', 'ai-site-importer' ),
                esc_html( get_the_title( $page_id ) ),
                esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $page_id ) ),
                esc_url( get_permalink( $page_id ) )
            )
        );
        wp_safe_redirect( $redirect );
        exit;
    }

    public function handle_add_pages_upload() {
        if ( ! isset( $_POST['ais_add_pages_submit'] ) ) {
            return;
        }        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ais_add_pages_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_add_pages_nonce'] ) ), 'ais_add_pages' ) ) {
            return;
        }
        if ( ! class_exists( 'AI_Site_Importer_Page_Upload' ) ) {
            return;
        }

        $session_id = isset( $_POST['ais_target_session'] ) ? sanitize_text_field( wp_unslash( $_POST['ais_target_session'] ) ) : '';
        if ( '' === $session_id ) {
            $this->set_admin_notice( 'error', __( 'Choose which imported site these pages belong to.', 'ai-site-importer' ) );
            return;
        }

        $files = AI_Site_Importer_Page_Upload::normalise_files( 'ais_page_files' );
        if ( empty( $files ) ) {
            $this->set_admin_notice( 'error', __( 'Choose at least one .html file or a .zip to upload.', 'ai-site-importer' ) );
            return;
        }

        @set_time_limit( 300 );

        $result = AI_Site_Importer_Page_Upload::add_to_session( $session_id, $files, array(
            'exact_mode'    => ! isset( $_POST['ais_page_rebuild'] ),
            'import_media'  => isset( $_POST['ais_page_import_media'] ),
            'blog_as_posts' => isset( $_POST['ais_page_as_posts'] ),
            'template_slot' => isset( $_POST['ais_page_template_slot'] ) ? sanitize_key( wp_unslash( $_POST['ais_page_template_slot'] ) ) : '',
        ) );

        if ( is_wp_error( $result ) ) {
            $this->set_admin_notice( 'error', $result->get_error_message() );
            return;
        }

        $parts = array();

        if ( ! empty( $result['created'] ) ) {
            $parts[] = sprintf(
                /* translators: %d: number of pages */
                _n( '%d new page added', '%d new pages added', count( $result['created'] ), 'ai-site-importer' ),
                count( $result['created'] )
            );
        }
        if ( ! empty( $result['updated'] ) ) {
            $parts[] = sprintf(
                /* translators: %d: number of pages */
                _n( '%d existing page updated in place (its URL and links are unchanged)', '%d existing pages updated in place (their URLs and links are unchanged)', count( $result['updated'] ), 'ai-site-importer' ),
                count( $result['updated'] )
            );
        }
        if ( ! empty( $result['assets'] ) ) {
            $parts[] = sprintf(
                /* translators: %d: number of files */
                _n( '%d asset file copied in', '%d asset files copied in', $result['assets'], 'ai-site-importer' ),
                $result['assets']
            );
        }

        $message = empty( $parts ) ? __( 'Nothing changed.', 'ai-site-importer' ) : ucfirst( implode( ', ', $parts ) ) . '.';

        if ( ! empty( $result['slot'] ) && class_exists( 'AI_Site_Importer_Templates' ) ) {
            $slots = AI_Site_Importer_Templates::slots();
            if ( isset( $slots[ $result['slot'] ]['label'] ) ) {
                $message .= ' ' . sprintf(
                    /* translators: %s: template name */
                    __( 'It is now your %s template.', 'ai-site-importer' ),
                    $slots[ $result['slot'] ]['label']
                );
            }
        }

        $first_id = 0;
        if ( ! empty( $result['pages'] ) ) {
            $page_ids = array_keys( $result['pages'] );
            $first_id = (int) reset( $page_ids );
        }
        if ( $first_id ) {
            $message .= ' ' . sprintf(
                /* translators: 1: edit URL, 2: view URL */
                __( '<a href="%1$s">Open in the visual editor</a> or <a href="%2$s" target="_blank">view it</a>.', 'ai-site-importer' ),
                esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $first_id ) ),
                esc_url( get_permalink( $first_id ) )
            );
        }

        $this->set_admin_notice( 'success', $message );
    }

    /**
     * Puts a working &lt;head&gt; back on pages that lost theirs.
     *
     * Until 5.2.0 a cleanup pass ran on every wp-admin request and wrote its
     * result straight back to the database. When that pass failed - which a
     * large head could cause with no error raised - it stored an empty head
     * instead, and the page rendered with no CSS at all from then on. The
     * guard is in place now, but a site that already lost heads needs them
     * back, and they can be rebuilt from any page of the same import.
     */
    public function handle_repair_heads() {
        if ( ! isset( $_POST['ais_repair_heads_submit'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ais_repair_heads_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_repair_heads_nonce'] ) ), 'ais_repair_heads' ) ) {
            return;
        }
        if ( ! class_exists( 'AI_Site_Importer_Default_Templates' ) ) {
            return;
        }

        $broken = AI_Site_Importer_Default_Templates::pages_missing_styles();
        if ( empty( $broken ) ) {
            $this->set_admin_notice( 'success', __( 'Nothing to repair - every imported page still has its styles.', 'ai-site-importer' ) );
            return;
        }

        // A donor from the same import is the right one: two imports on one
        // site have different stylesheets, and lending across them would
        // dress a page in another site's design.
        $donors = array();
        foreach ( AI_Site_Importer_Parts::imported_page_ids() as $id ) {
            if ( ! AI_Site_Importer_Default_Templates::page_has_styles( $id ) ) {
                continue;
            }
            $session = (string) get_post_meta( $id, '_ai_site_importer_session', true );
            if ( ! isset( $donors[ $session ] ) ) {
                $donors[ $session ] = (int) $id;
            }
            if ( ! isset( $donors[''] ) ) {
                $donors[''] = (int) $id;
            }
        }

        if ( empty( $donors ) ) {
            $this->set_admin_notice(
                'error',
                __( 'Every imported page has lost its styles, so there is nothing left to copy from. Re-import the site - your pages keep their URLs if you use "Add or Replace Pages" with the original ZIP.', 'ai-site-importer' )
            );
            return;
        }

        $repaired = 0;
        foreach ( $broken as $page_id ) {
            $session = (string) get_post_meta( $page_id, '_ai_site_importer_session', true );
            $donor   = isset( $donors[ $session ] ) ? $donors[ $session ] : $donors[''];
            if ( ! $donor || $donor === $page_id ) {
                continue;
            }

            $head = (string) get_post_meta( $donor, '_ai_site_importer_head', true );
            if ( '' === trim( $head ) ) {
                continue;
            }

            update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $head ) );
            $repaired++;
        }

        delete_transient( 'ais_accent_' . AI_Site_Importer_Default_Templates::chrome_source_id() );

        if ( $repaired ) {
            $this->set_admin_notice(
                'success',
                sprintf(
                    /* translators: %d: number of pages */
                    _n( 'Styles restored on %d page.', 'Styles restored on %d pages.', $repaired, 'ai-site-importer' ),
                    $repaired
                )
            );
        } else {
            $this->set_admin_notice( 'error', __( 'Could not repair those pages automatically.', 'ai-site-importer' ) );
        }
    }

    /**
     * Repoints asset URLs that still name a deleted import folder.
     *
     * Re-importing a site extracts it into a new folder and removes the old
     * one, but the shared header and footer are stored once, outside any
     * page - so their image URLs keep naming the folder that has gone. The
     * file is usually still there under the same relative path in the new
     * folder, which is exactly what this looks for.
     *
     * @param string $html
     * @param int    $fixed Running count of rewritten URLs.
     * @return string
     */
    private function repoint_import_urls( $html, &$fixed = 0 ) {
        $upload = wp_upload_dir();
        if ( ! empty( $upload['error'] ) ) {
            return $html;
        }

        $base = trailingslashit( $upload['basedir'] ) . 'imported-sites/';
        if ( ! is_dir( $base ) ) {
            return $html;
        }

        $folders = array();
        foreach ( (array) @scandir( $base ) as $entry ) {
            if ( '.' !== $entry && '..' !== $entry && is_dir( $base . $entry ) ) {
                $folders[] = $entry;
            }
        }
        if ( empty( $folders ) ) {
            return $html;
        }

        $count  = 0;
        $result = preg_replace_callback(
            '#(/imported-sites/)([^/"\'\s]+)(/[^"\'\s\)>]+)#i',
            function ( $m ) use ( $base, $folders, &$count ) {
                $relative = ltrim( strtok( $m[3], '?#' ), '/' );
                $relative = rawurldecode( $relative );

                if ( '' === $relative || file_exists( $base . $m[2] . '/' . $relative ) ) {
                    return $m[0];
                }

                foreach ( $folders as $folder ) {
                    if ( $folder !== $m[2] && file_exists( $base . $folder . '/' . $relative ) ) {
                        $count++;
                        return $m[1] . $folder . $m[3];
                    }
                }

                return $m[0];
            },
            $html
        );

        if ( null === $result ) {
            return $html;
        }

        $fixed += $count;

        return $result;
    }

    /**
     * How many asset URLs across the site name a folder that is gone.
     */
    private function count_dead_asset_links() {
        $dead = 0;

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            foreach ( AI_Site_Importer_Parts::names() as $which ) {
                $part = AI_Site_Importer_Parts::get( $which );
                $this->repoint_import_urls( (string) $part['html'], $dead );
            }
        }

        return $dead;
    }

    public function handle_repair_asset_links() {
        if ( ! isset( $_POST['ais_repair_assets_submit'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ais_repair_assets_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_repair_assets_nonce'] ) ), 'ais_repair_assets' ) ) {
            return;
        }

        $fixed = 0;

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            foreach ( AI_Site_Importer_Parts::names() as $which ) {
                $part = AI_Site_Importer_Parts::get( $which );
                $html = (string) $part['html'];
                if ( '' === trim( $html ) ) {
                    continue;
                }
                $repointed = $this->repoint_import_urls( $html, $fixed );
                if ( $repointed !== $html ) {
                    AI_Site_Importer_Parts::save( $which, $repointed, $part['enabled'] );
                }
            }

            foreach ( AI_Site_Importer_Parts::imported_page_ids() as $page_id ) {
                $content   = (string) get_post_field( 'post_content', $page_id );
                $repointed = $this->repoint_import_urls( $content, $fixed );
                if ( $repointed !== $content ) {
                    wp_update_post( array(
                        'ID'           => $page_id,
                        'post_content' => wp_slash( $repointed ),
                    ) );
                }

                $head           = (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
                $repointed_head = $this->repoint_import_urls( $head, $fixed );
                if ( $repointed_head !== $head ) {
                    update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $repointed_head ) );
                }
            }
        }

        if ( $fixed ) {
            $this->set_admin_notice(
                'success',
                sprintf(
                    /* translators: %d: number of links */
                    _n( '%d broken asset link repointed at the file that still exists.', '%d broken asset links repointed at the files that still exist.', $fixed, 'ai-site-importer' ),
                    $fixed
                )
            );
        } else {
            $this->set_admin_notice( 'success', __( 'No broken asset links found - every image and stylesheet points at a file that is there.', 'ai-site-importer' ) );
        }
    }

    /* ==========================================================================
       MENUS
       ========================================================================== */

    public function handle_menu_actions() {
        if ( empty( $_POST['ais_menu_form'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ais_menu_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_menu_nonce'] ) ), 'ais_menu_actions' ) ) {
            return;
        }
        if ( ! class_exists( 'AI_Site_Importer_Menus' ) ) {
            return;
        }

        $form = sanitize_key( wp_unslash( $_POST['ais_menu_form'] ) );

        if ( 'restore' === $form ) {
            $index    = isset( $_POST['ais_menu_restore'] ) ? absint( $_POST['ais_menu_restore'] ) : 0;
            $restored = AI_Site_Importer_Menus::restore( $index );
            $this->set_admin_notice(
                $restored ? 'success' : 'error',
                $restored
                    ? __( 'Header and footer rolled back.', 'ai-site-importer' )
                    : __( 'That backup is no longer available.', 'ai-site-importer' )
            );
            return;
        }

        if ( 'code' === $form ) {
            $this->save_menu_code();
            return;
        }
        if ( 'add_page' === $form ) {
            $this->add_page_to_menus();
            return;
        }
        if ( 'group' === $form ) {
            $this->save_menu_group();
        }
    }

    /**
     * Everything one menu's form can do: save the text, clone a row, remove
     * one, move one, or copy the whole panel the menu sits in.
     */
    private function save_menu_group() {
        $part  = isset( $_POST['ais_menu_part'] ) ? sanitize_key( wp_unslash( $_POST['ais_menu_part'] ) ) : 'header';
        $group = isset( $_POST['ais_menu_group'] ) ? absint( $_POST['ais_menu_group'] ) : 0;

        $stored = AI_Site_Importer_Parts::get( $part );
        $html   = (string) $stored['html'];
        if ( '' === trim( $html ) ) {
            return;
        }

        $result  = $html;
        $message = '';

        if ( isset( $_POST['ais_menu_dup'] ) ) {
            $result  = AI_Site_Importer_Menus::duplicate_item( $html, $group, absint( $_POST['ais_menu_dup'] ) );
            $message = __( 'Item copied. Give the copy its own text and link, then save.', 'ai-site-importer' );
        } elseif ( isset( $_POST['ais_menu_del'] ) ) {
            $result  = AI_Site_Importer_Menus::delete_item( $html, $group, absint( $_POST['ais_menu_del'] ) );
            $message = __( 'Item removed.', 'ai-site-importer' );
        } elseif ( isset( $_POST['ais_menu_up'] ) ) {
            $result  = AI_Site_Importer_Menus::move_item( $html, $group, absint( $_POST['ais_menu_up'] ), 'up' );
            $message = __( 'Item moved.', 'ai-site-importer' );
        } elseif ( isset( $_POST['ais_menu_down'] ) ) {
            $result  = AI_Site_Importer_Menus::move_item( $html, $group, absint( $_POST['ais_menu_down'] ), 'down' );
            $message = __( 'Item moved.', 'ai-site-importer' );
        } elseif ( isset( $_POST['ais_menu_col'] ) ) {
            $name    = isset( $_POST['ais_menu_col_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ais_menu_col_name'] ) ) : '';
            $result  = AI_Site_Importer_Menus::duplicate_column( $html, $group, $name );
            $message = __( 'The whole panel was copied, layout and all. Edit the copy below.', 'ai-site-importer' );
        } else {
            $labels = isset( $_POST['ais_label'] ) ? (array) wp_unslash( $_POST['ais_label'] ) : array();
            $descs  = isset( $_POST['ais_desc'] ) ? (array) wp_unslash( $_POST['ais_desc'] ) : array();
            $hrefs  = isset( $_POST['ais_href'] ) ? (array) wp_unslash( $_POST['ais_href'] ) : array();

            $changed = 0;
            foreach ( array_keys( $labels ) as $index ) {
                $index   = (int) $index;
                $current = AI_Site_Importer_Menus::groups( $result );
                if ( ! isset( $current[ $group ]['items'][ $index ] ) ) {
                    continue;
                }
                $item   = $current[ $group ]['items'][ $index ];
                $fields = array();

                $label = sanitize_text_field( $labels[ $index ] );
                if ( '' !== $label && $label !== $item['label'] ) {
                    $fields['label'] = $label;
                }
                if ( isset( $descs[ $index ] ) ) {
                    $desc = sanitize_text_field( $descs[ $index ] );
                    if ( $desc !== $item['desc'] ) {
                        $fields['desc'] = $desc;
                    }
                }
                if ( isset( $hrefs[ $index ] ) ) {
                    $href = esc_url_raw( trim( $hrefs[ $index ] ) );
                    if ( $href && $href !== $item['href'] ) {
                        $fields['href'] = $href;
                    }
                }

                if ( empty( $fields ) ) {
                    continue;
                }

                $written = AI_Site_Importer_Menus::write_item( $result, $group, $index, $fields );
                if ( ! is_wp_error( $written ) ) {
                    $result = $written;
                    $changed++;
                }
            }

            $message = $changed
                ? sprintf(
                    /* translators: %d: number of items */
                    _n( '%d menu item updated.', '%d menu items updated.', $changed, 'ai-site-importer' ),
                    $changed
                )
                : __( 'Nothing to save - no item was changed.', 'ai-site-importer' );

            if ( ! $changed ) {
                $this->set_admin_notice( 'success', $message );
                return;
            }
        }

        if ( is_wp_error( $result ) ) {
            $this->set_admin_notice( 'error', $result->get_error_message() );
            return;
        }

        AI_Site_Importer_Menus::save_part( $part, $result, __( 'menu edit', 'ai-site-importer' ) );
        $this->set_admin_notice( 'success', $message );
    }

    /**
     * The job this screen exists for: one new page, into every menu that
     * should carry it, desktop and mobile together.
     */
    private function add_page_to_menus() {
        $page_id = isset( $_POST['ais_add_page_id'] ) ? absint( $_POST['ais_add_page_id'] ) : 0;
        $targets = isset( $_POST['ais_add_groups'] ) ? (array) wp_unslash( $_POST['ais_add_groups'] ) : array();

        $custom_url = isset( $_POST['ais_add_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['ais_add_url'] ) ) ) : '';
        $label      = isset( $_POST['ais_add_label'] ) ? sanitize_text_field( wp_unslash( $_POST['ais_add_label'] ) ) : '';
        $desc       = isset( $_POST['ais_add_desc'] ) ? sanitize_text_field( wp_unslash( $_POST['ais_add_desc'] ) ) : '';

        $url = $custom_url;
        if ( $page_id ) {
            $url   = get_permalink( $page_id );
            $label = '' !== $label ? $label : get_the_title( $page_id );
        }

        if ( ! $url || '' === $label ) {
            $this->set_admin_notice( 'error', __( 'Pick a page (or type a link) and give the menu entry a name.', 'ai-site-importer' ) );
            return;
        }
        if ( empty( $targets ) ) {
            $this->set_admin_notice( 'error', __( 'Tick at least one menu to add it to.', 'ai-site-importer' ) );
            return;
        }

        // Group by part, and work from the last menu back to the first: every
        // insert shifts the offsets of everything after it.
        $by_part = array();
        foreach ( $targets as $target ) {
            list( $part, $group ) = array_pad( explode( ':', sanitize_text_field( $target ), 2 ), 2, '' );
            if ( '' === $group ) {
                continue;
            }
            $by_part[ sanitize_key( $part ) ][] = (int) $group;
        }

        $added = 0;

        foreach ( $by_part as $part => $group_indexes ) {
            $stored = AI_Site_Importer_Parts::get( $part );
            $html   = (string) $stored['html'];
            if ( '' === trim( $html ) ) {
                continue;
            }

            rsort( $group_indexes );

            foreach ( $group_indexes as $group ) {
                $groups = AI_Site_Importer_Menus::groups( $html );
                if ( ! isset( $groups[ $group ] ) ) {
                    continue;
                }

                $last   = count( $groups[ $group ]['items'] ) - 1;
                $fields = array( 'label' => $label, 'href' => $url );
                if ( '' !== $desc ) {
                    $fields['desc'] = $desc;
                }

                $result = AI_Site_Importer_Menus::duplicate_item( $html, $group, $last, $fields );
                if ( ! is_wp_error( $result ) ) {
                    $html = $result;
                    $added++;
                }
            }

            AI_Site_Importer_Menus::save_part( $part, $html, __( 'page added to menu', 'ai-site-importer' ) );
        }

        $this->set_admin_notice(
            $added ? 'success' : 'error',
            $added
                ? sprintf(
                    /* translators: 1: page name, 2: number of menus */
                    _n( '"%1$s" added to %2$d menu.', '"%1$s" added to %2$d menus.', $added, 'ai-site-importer' ),
                    esc_html( $label ),
                    $added
                )
                : __( 'Could not add it to those menus.', 'ai-site-importer' )
        );
    }

    private function save_menu_code() {
        $part = isset( $_POST['ais_menu_part'] ) ? sanitize_key( wp_unslash( $_POST['ais_menu_part'] ) ) : 'header';
        $html = isset( $_POST['ais_menu_code'] ) ? wp_unslash( $_POST['ais_menu_code'] ) : '';

        if ( '' === trim( $html ) ) {
            $this->set_admin_notice( 'error', __( 'The code box was empty - nothing was saved.', 'ai-site-importer' ) );
            return;
        }

        AI_Site_Importer_Menus::save_part( $part, $html, __( 'code edit', 'ai-site-importer' ) );

        $groups = AI_Site_Importer_Menus::groups( $html );
        $this->set_admin_notice(
            'success',
            sprintf(
                /* translators: 1: header or footer, 2: number of menus found */
                __( 'Saved. The %1$s now has %2$d menus the manager can edit.', 'ai-site-importer' ),
                esc_html( $part ),
                count( $groups )
            )
        );
    }

    /* ---------------------------------------------------------------------
       SCREEN
       ------------------------------------------------------------------- */

    /**
     * Shown when the editor is opened without a page to edit.
     *
     * Reaching this used to be a dead end that said "Invalid Page ID", which
     * is why the menu entry was hidden in the first place - and hiding it is
     * what broke editing altogether. A list of pages is a better answer than
     * hiding the door.
     */
    /**
     * v6.5.1: shown when someone opens the visual editor on an ordinary
     * WordPress page. The editor only understands imported pages; the old
     * behaviour was a dead editor and a Save button that hung forever.
     */
    private function render_editor_unsupported_page( $post_id ) {
        $post     = get_post( $post_id );
        $title    = $post ? $post->post_title : '';
        $edit_url = $post ? get_edit_post_link( $post_id, 'raw' ) : admin_url( 'edit.php?post_type=page' );

        $this->screen_open( __( 'This page cannot be opened in the visual editor.', 'ai-site-importer' ) );
        ?>
        <div class="importer-card" style="position: relative; z-index: 2;">
            <div class="card-header">
                <h2><?php _e( 'Visual Editor', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Not an imported page', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size:13px; color:#374151; line-height:1.7; margin:0 0 12px;">
                <?php
                printf(
                    /* translators: %s: page title */
                    esc_html__( '"%s" was created in WordPress, not imported by this plugin, so the visual editor cannot edit it.', 'ai-site-importer' ),
                    esc_html( $title )
                );
                ?>
            </p>
            <p style="font-size:13px; color:#374151; line-height:1.7; margin:0 0 16px;">
                <?php _e( 'Edit it in WordPress itself, or recreate it with "New Page from Code" and edit the copy here.', 'ai-site-importer' ); ?>
            </p>
            <p style="margin:0; display:flex; gap:10px; flex-wrap:wrap;">
                <a href="<?php echo esc_url( $edit_url ); ?>" class="button button-primary"><?php _e( 'Open in WordPress editor', 'ai-site-importer' ); ?></a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-editor' ) ); ?>" class="button"><?php _e( 'Choose another page', 'ai-site-importer' ); ?></a>
            </p>
        </div>
        <?php
        $this->screen_close();
    }

    private function render_editor_picker() {
        $pages  = $this->imported_page_list( 300 );
        $popups = class_exists( 'AI_Site_Importer_Popups' ) ? AI_Site_Importer_Popups::all() : array();
        $front  = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
        $groups = array( 'home' => array( __( 'Home page', 'ai-site-importer' ), array() ), 'store' => array( __( 'Pages of your store', 'ai-site-importer' ), array() ), 'other' => array( __( 'Other pages', 'ai-site-importer' ), array() ), 'popup' => array( __( 'Popups', 'ai-site-importer' ), $popups ) );
        foreach ( $pages as $p ) {
            $groups[ $front === (int) $p->ID ? 'home' : ( get_post_meta( $p->ID, '_smwp_store_page', true ) ? 'store' : 'other' ) ][1][] = $p;
        }
        $this->screen_open( __( 'Choose a page to change its words, pictures and design.', 'ai-site-importer' ), __( 'Edit Pages', 'ai-site-importer' ) );
        if ( ! $pages && ! $popups ) {
            echo '<div class="smf-none"><h2>' . esc_html__( 'No pages to edit yet.', 'ai-site-importer' ) . '</h2><p>' . esc_html__( 'Choose a ready design, or bring in a website you have.', 'ai-site-importer' ) . '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ai-site-build' ) ) . '">' . esc_html__( 'See the designs', 'ai-site-importer' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=ai-site-import' ) ) . '">' . esc_html__( 'Import Website', 'ai-site-importer' ) . '</a></p></div>';
            $this->screen_close();
            return;
        }
        echo '<div class="smf-top"><input type="search" id="ais-editor-page-search" placeholder="' . esc_attr__( 'Search pages…', 'ai-site-importer' ) . '" aria-label="' . esc_attr__( 'Search pages…', 'ai-site-importer' ) . '" autocomplete="off"><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ai-site-build#smv-page' ) ) . '">' . esc_html__( 'Add a page', 'ai-site-importer' ) . '</a></div><div id="ais-editor-page-grid">';
        foreach ( $groups as $key => $g ) {
            if ( ! $g[1] ) {
                continue;
            }
            echo '<section class="smf-group"><h2>' . esc_html( $g[0] ) . ( count( $g[1] ) > 1 ? ' <i>' . count( $g[1] ) . '</i>' : '' ) . '</h2><div class="smf-pages-list">';
            foreach ( $g[1] as $p ) {
                $url  = get_permalink( $p->ID );
                $path = 'popup' === $key ? '' : rawurldecode( '/' . ltrim( str_replace( home_url( '/' ), '', $url ), '/' ) );
                echo '<article class="ais-editor-page-card" data-search="' . esc_attr( mb_strtolower( $p->post_title . ' ' . $path ) ) . '"><a href="' . esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $p->ID ) ) . '"><b>' . esc_html( $p->post_title ?: '#' . $p->ID ) . '</b><small>' . esc_html( $path ) . '</small><small>' . esc_html( sprintf( /* translators: %s: time, such as 3 days */ __( 'Changed %s ago', 'ai-site-importer' ), human_time_diff( (int) get_post_modified_time( 'U', true, $p ) ) ) ) . '</small></a>'
                    . ( 'popup' === $key ? '' : '<a class="smf-look" target="_blank" rel="noopener" href="' . esc_url( $url ) . '" title="' . esc_attr__( 'View', 'ai-site-importer' ) . '" aria-label="' . esc_attr( __( 'View', 'ai-site-importer' ) . ': ' . $p->post_title ) . '"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></a>' ) . '</article>';
            }
            echo '</div></section>';
        }
        echo '</div><p id="ais-editor-page-empty" class="smf-none" hidden>' . esc_html__( 'No editable pages match that search.', 'ai-site-importer' ) . '</p>';
        $this->screen_close();
    }

    /**
     * The shortcodes this site actually has.
     *
     * Nobody remembers a form's id. Listing what is registered, next to the
     * element that consumes it, turns "which shortcode was it again" into a
     * copy and paste.
     */
    private function card_shortcodes() {
        if ( ! class_exists( 'AI_Site_Importer_Shortcodes' ) ) {
            return;
        }

        $tags = AI_Site_Importer_Shortcodes::available();
        ?>
        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Shortcodes', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Forms, reviews, anything a plugin provides', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 16px;">
                <?php _e( 'Drop the <strong>Shortcode</strong> element into a page from Elements, then type the shortcode into it - a contact form, a reviews widget, a booking calendar. On the live page it runs, and the stylesheet and JavaScript that plugin needs are loaded with it. Inside the editor you keep seeing the shortcode as text, so it stays editable.', 'ai-site-importer' ); ?>
            </p>

            <?php if ( empty( $tags ) ) : ?>
                <p style="font-size:13px; color:#6b7280; background:#f9fafb; border:1px solid #e5e7eb; border-radius:8px; padding:12px 14px; margin:0;">
                    <?php _e( 'No plugin on this site registers a shortcode yet. Install a form or reviews plugin and its shortcodes will appear here.', 'ai-site-importer' ); ?>
                </p>
            <?php else : ?>
                <p style="font-size:12px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#6b7280; margin:0 0 10px;">
                    <?php
                    printf(
                        /* translators: %d: number of shortcodes */
                        esc_html( _n( '%d shortcode available', '%d shortcodes available', count( $tags ), 'ai-site-importer' ) ),
                        count( $tags )
                    );
                    ?>
                </p>
                <div style="display:flex; flex-wrap:wrap; gap:7px;">
                    <?php foreach ( $tags as $tag ) : ?>
                        <code style="font-size:12px; background:#f3f4f6; border:1px solid #e5e7eb; border-radius:6px; padding:5px 10px; color:#111827;">[<?php echo esc_html( $tag ); ?>]</code>
                    <?php endforeach; ?>
                </div>
                <p style="font-size:12px; color:#6b7280; margin:12px 0 0; line-height:1.7;">
                    <?php _e( 'Attributes go inside the brackets exactly as the plugin documents them, for example <code>[contact-form-7 id="123"]</code>. A shortcode typed into any other text on the page works too - the element just makes it obvious which box is code.', 'ai-site-importer' ); ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * The screen a new user should land on.
     *
     * This plugin does several unrelated jobs - importing, routing, menus,
     * popups - and none of them announce themselves. Somebody opening it for
     * the first time needs to know what the order is and what each screen is
     * for before any of the other screens make sense.
     */
    public function render_guide_screen() {
        $imported = count( $this->imported_page_list( 500 ) );
        $has_site = $imported > 0;

        $this->screen_open( __( 'What each part of this plugin does, and the order to use it in.', 'ai-site-importer' ), __( 'Getting Started', 'ai-site-importer' ) );
        ?>
        <div class="importer-card" style="position: relative; z-index: 2;">
            <div class="card-header">
                <h2><?php _e( 'Getting Started', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php echo $has_site ? esc_html__( 'Your site is imported', 'ai-site-importer' ) : esc_html__( 'Start here', 'ai-site-importer' ); ?></span>
            </div>

            <p style="font-size:14px; color:#475569; line-height:1.75; margin:0 0 22px; max-width:72ch;">
                <?php _e( 'This plugin takes a finished HTML website - the kind an AI writes or you download as a template - and turns it into a real WordPress site, without you rebuilding it in a page builder. Your design stays exactly as it is. What the plugin adds is everything a static folder of HTML cannot do on its own.', 'ai-site-importer' ); ?>
            </p>

            <ol class="ais-steps">
                <li>
                    <h4><?php _e( 'Import Site — bring the design in', 'ai-site-importer' ); ?></h4>
                    <p><?php _e( 'Drop in the ZIP of your HTML site. Every .html file becomes a real WordPress page at its own URL, images move into the Media Library, and the links between pages are rewritten to point at the new addresses. Leave "Exact Copy" on and nothing about the layout changes.', 'ai-site-importer' ); ?></p>
                </li>
                <li>
                    <h4><?php _e( 'Pages — add or replace one page later', 'ai-site-importer' ); ?></h4>
                    <p><?php _e( 'Made one new page, or changed one? Upload just that file instead of the whole site again. A file you have imported before updates the same page, so its address and every link to it survive. You can also paste HTML straight in, or drop a shortcode from a form or reviews plugin into any page.', 'ai-site-importer' ); ?></p>
                </li>
                <li>
                    <h4><?php _e( 'Menus — keep the header in step', 'ai-site-importer' ); ?></h4>
                    <p><?php _e( 'Your header lives in one shared copy, so editing it once changes every page. Most designs carry the same menu twice - desktop and mobile - and this is where you add a page to both at once, so the two never drift apart.', 'ai-site-importer' ); ?></p>
                </li>
                <li>
                    <h4><?php _e( 'Templates — the pages WordPress needs but your ZIP has no file for', 'ai-site-importer' ); ?></h4>
                    <p><?php _e( 'Somebody mistypes a URL, or searches, or opens a blog post. Those routes have no page behind them, so your theme would answer them - with its own header, footer and colours. Here you point each one at a design of yours, and anything you leave alone gets a built-in design that reads your site\'s own colours and fonts.', 'ai-site-importer' ); ?></p>
                </li>
                <li>
                    <h4><?php _e( 'Popups — the one thing static HTML cannot do', 'ai-site-importer' ); ?></h4>
                    <p><?php _e( 'Build a popup from your own design, then decide when it shows: after a few seconds, halfway down the page, or as the visitor moves to leave. It runs sealed off from the rest of the page, so its styling can never disturb the design around it.', 'ai-site-importer' ); ?></p>
                </li>
                <li>
                    <h4><?php _e( 'Tools — when something looks wrong', 'ai-site-importer' ); ?></h4>
                    <p><?php _e( 'Broken logo after re-importing, images that will not load, an icon showing as a number instead of a tick. Each has a one-click repair here. The Templates screen also carries a diagnostics panel that says, in plain terms, what a visitor is actually being served.', 'ai-site-importer' ); ?></p>
                </li>
            </ol>
        </div>

        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Questions People Ask First', 'ai-site-importer' ); ?></h2>
            </div>

            <?php
            $faqs = array(
                array(
                    __( 'Do I need to know HTML to use this?', 'ai-site-importer' ),
                    __( 'No. Importing, adding a page to a menu, setting a 404 and building a popup are all forms. The code boxes are there for when you want them, never because you have to. Every one of them keeps the previous version, so nothing you try is permanent.', 'ai-site-importer' ),
                ),
                array(
                    __( 'Will my design change?', 'ai-site-importer' ),
                    __( 'No. Your pages are served exactly as they were written, byte for byte, and your theme is kept off them entirely. That is also why a template you have not set would otherwise fall back to the theme - and why the plugin fills those in for you.', 'ai-site-importer' ),
                ),
                array(
                    __( 'I changed one page. Do I re-upload everything?', 'ai-site-importer' ),
                    __( 'No - use Pages, "Add or Replace Pages", and upload only that file. It updates the page you already have rather than creating a second copy, so its URL and its menu entries stay put.', 'ai-site-importer' ),
                ),
                array(
                    __( 'Can I import a second site onto the same WordPress?', 'ai-site-importer' ),
                    __( 'Yes. Each import keeps its own header, footer and pages, and deleting one leaves the other untouched.', 'ai-site-importer' ),
                ),
                array(
                    __( 'My contact form does not submit. Why?', 'ai-site-importer' ),
                    __( 'Put the form in with the Shortcode element rather than pasting the form HTML. The plugin then loads that plugin\'s own stylesheet and JavaScript with the page, which is what makes the form work rather than just appear.', 'ai-site-importer' ),
                ),
                array(
                    __( 'Something looks broken after I re-imported.', 'ai-site-importer' ),
                    __( 'Re-importing puts the files in a new folder. Anything stored outside a page - your shared header above all - can still be naming the old one. Tools has a one-click repair for exactly that.', 'ai-site-importer' ),
                ),
            );
            ?>

            <?php foreach ( $faqs as $faq ) : ?>
                <details class="ais-fold">
                    <summary><?php echo esc_html( $faq[0] ); ?></summary>
                    <div class="ais-fold-body" style="font-size:13px; line-height:1.75; color:#475569;">
                        <?php echo esc_html( $faq[1] ); ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>

        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Where To Go Next', 'ai-site-importer' ); ?></h2>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:10px;">
                <?php
                $links = array(
                    'ai-site-import'    => array( __( 'Import Site', 'ai-site-importer' ), __( 'Upload your ZIP', 'ai-site-importer' ) ),
                    'ai-site-pages'     => array( __( 'Pages', 'ai-site-importer' ), __( 'Add or replace one page', 'ai-site-importer' ) ),
                    'ai-site-menus'     => array( __( 'Menus', 'ai-site-importer' ), __( 'Put a page in the header', 'ai-site-importer' ) ),
                    'ai-site-templates' => array( __( 'Templates', 'ai-site-importer' ), __( '404, blog, search, locks', 'ai-site-importer' ) ),
                    'ai-site-popups'    => array( __( 'Popups', 'ai-site-importer' ), __( 'Offers and announcements', 'ai-site-importer' ) ),
                    'ai-site-tools'     => array( __( 'Tools', 'ai-site-importer' ), __( 'Repairs and checks', 'ai-site-importer' ) ),
                );
                foreach ( $links as $slug => $meta ) :
                    ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" style="display:block; padding:15px 16px; border:1px solid #e5e7eb; border-radius:10px; background:#fff; text-decoration:none;">
                        <span style="display:block; font-size:14px; font-weight:800; color:#0f172a;"><?php echo esc_html( $meta[0] ); ?></span>
                        <span style="display:block; font-size:12px; color:#5b6779; margin-top:3px;"><?php echo esc_html( $meta[1] ); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        $this->screen_close();
    }

    public function render_menus_screen() {
        $this->screen_open( __( 'Your header and footer menus, as lists you can edit - no HTML required.', 'ai-site-importer' ), __( 'Menus', 'ai-site-importer' ) );

        if ( ! class_exists( 'AI_Site_Importer_Menus' ) || ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            $this->screen_close();
            return;
        }

        $all = AI_Site_Importer_Menus::all_groups();

        if ( empty( $all ) ) {
            ?>
            <div class="importer-card" style="position: relative; z-index: 2;">
                <div class="card-header"><h2><?php _e( 'Menus', 'ai-site-importer' ); ?></h2></div>
                <p style="font-size:13px; color:#92400e; background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:12px 14px; margin:0;">
                    <?php _e( 'No menus found. Set up your shared header on the Templates screen first - the menus live inside it.', 'ai-site-importer' ); ?>
                </p>
            </div>
            <?php
            $this->screen_close();
            return;
        }

        $this->card_add_to_menu( $all );
        $this->card_menu_list( $all );
        $this->card_menu_code();
        $this->card_menu_backups();
        $this->screen_close();
    }

    private function card_add_to_menu( $all ) {
        $pages = $this->imported_page_list( 200 );
        ?>
        <div class="importer-card" style="position: relative; z-index: 2;">
            <div class="card-header">
                <h2><?php _e( 'Add a Page to Your Menus', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Desktop and mobile together', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 18px;">
                <?php _e( 'Most designs carry the same menu twice - once for desktop and once for mobile - so adding a page by hand means editing it in two places, and the two drift apart until a link quietly breaks. Tick every menu it belongs in and it is written into all of them at once, copied from an entry that already works so it inherits the exact styling.', 'ai-site-importer' ); ?>
            </p>

            <form method="post" class="importer-form">
                <?php wp_nonce_field( 'ais_menu_actions', 'ais_menu_nonce' ); ?>
                <input type="hidden" name="ais_menu_form" value="add_page" />

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Page', 'ai-site-importer' ); ?></label>
                        <select name="ais_add_page_id" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                            <option value="0"><?php _e( '— Use the link below instead —', 'ai-site-importer' ); ?></option>
                            <?php foreach ( $pages as $page ) : ?>
                                <option value="<?php echo esc_attr( $page->ID ); ?>"><?php echo esc_html( $page->post_title ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Or a link of your own', 'ai-site-importer' ); ?></label>
                        <input type="url" name="ais_add_url" placeholder="https://" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;" />
                    </div>
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Menu text', 'ai-site-importer' ); ?></label>
                        <input type="text" name="ais_add_label" placeholder="<?php esc_attr_e( 'Leave empty to use the page title', 'ai-site-importer' ); ?>" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;" />
                    </div>
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Short description (mega menus only)', 'ai-site-importer' ); ?></label>
                        <input type="text" name="ais_add_desc" placeholder="<?php esc_attr_e( 'Product-led growth', 'ai-site-importer' ); ?>" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;" />
                    </div>
                </div>

                <div>
                    <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:8px;"><?php _e( 'Add it to these menus', 'ai-site-importer' ); ?></label>
                    <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:8px;">
                        <?php foreach ( $all as $part => $groups ) : ?>
                            <?php foreach ( $groups as $index => $group ) : ?>
                                <label style="display:flex; align-items:center; gap:9px; padding:9px 12px; border:1px solid #e5e7eb; border-radius:8px; background:#fff; font-size:13px; cursor:pointer;">
                                    <input type="checkbox" name="ais_add_groups[]" value="<?php echo esc_attr( $part . ':' . $index ); ?>" />
                                    <span>
                                        <strong><?php echo esc_html( $group['label'] ); ?></strong>
                                        <span style="display:block; font-size:11px; color:#5b6474;">
                                            <?php
                                            printf(
                                                /* translators: 1: header or footer, 2: item count */
                                                esc_html__( 'in the %1$s · %2$d items', 'ai-site-importer' ),
                                                esc_html( $part ),
                                                count( $group['items'] )
                                            );
                                            ?>
                                        </span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="submit-btn" style="max-width:260px;">
                    <span class="btn-text"><?php _e( 'Add to Menus', 'ai-site-importer' ); ?></span>
                </button>
            </form>
        </div>
        <?php
    }

    /**
     * Every menu in one card, each folded away until it is wanted.
     *
     * A card per menu meant nine tall cards on a normal site, which reads as
     * a wall rather than a tool. Folded rows show the whole shape of the
     * header at a glance - and which of the two copies of "Services" is the
     * desktop one and which is the mobile one, the thing that is impossible
     * to tell from a list of identical names.
     */
    private function card_menu_list( $all ) {
        ?>
        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Your Menus', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Click one to edit it', 'ai-site-importer' ); ?></span>
            </div>

            <div class="ais-hint">
                <span class="ais-hint-icon">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path></svg>
                </span>
                <span>
                    <?php _e( '<strong>Most designs list the same menu twice</strong> - one for wide screens, one for phones. They are both here, tagged so you can tell them apart. Change a link in only one and it breaks on the other, which is why the box above writes to both at once.', 'ai-site-importer' ); ?>
                </span>
            </div>

            <?php foreach ( $all as $part => $groups ) : ?>
                <?php foreach ( $groups as $index => $group ) : ?>
                    <?php $this->card_menu_group( $part, $index, $group ); ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
        <?php
    }

    private function card_menu_group( $part, $index, $group ) {
        $has_desc = false;
        foreach ( $group['items'] as $item ) {
            if ( '' !== $item['desc'] ) {
                $has_desc = true;
                break;
            }
        }

        $context = isset( $group['context'] ) ? $group['context'] : '';
        $badges  = array(
            'desktop' => array( 'ais-tag--desktop', __( 'Desktop', 'ai-site-importer' ) ),
            'mobile'  => array( 'ais-tag--mobile', __( 'Mobile', 'ai-site-importer' ) ),
        );
        ?>
        <details class="ais-fold">
            <summary>
                <span><?php echo esc_html( $group['label'] ); ?></span>
                <?php if ( isset( $badges[ $context ] ) ) : ?>
                    <span class="ais-tag <?php echo esc_attr( $badges[ $context ][0] ); ?>"><?php echo esc_html( $badges[ $context ][1] ); ?></span>
                <?php endif; ?>
                <span style="font-weight:500; color:#5b6779; font-size:12px;">
                    <?php
                    printf(
                        /* translators: 1: item count, 2: header or footer */
                        esc_html( _n( '%1$d link · in the %2$s', '%1$d links · in the %2$s', count( $group['items'] ), 'ai-site-importer' ) ),
                        count( $group['items'] ),
                        esc_html( $part )
                    );
                    ?>
                </span>
            </summary>

            <div class="ais-fold-body">
                <form method="post" class="importer-form">
                    <?php wp_nonce_field( 'ais_menu_actions', 'ais_menu_nonce' ); ?>
                    <input type="hidden" name="ais_menu_form" value="group" />
                    <input type="hidden" name="ais_menu_part" value="<?php echo esc_attr( $part ); ?>" />
                    <input type="hidden" name="ais_menu_group" value="<?php echo esc_attr( $index ); ?>" />

                    <div style="display:grid; gap:8px;">
                        <?php foreach ( $group['items'] as $i => $item ) : ?>
                            <div class="ais-menu-row<?php echo $has_desc ? '' : ' ais-menu-row--plain'; ?>">
                                <input type="text" name="ais_label[<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $item['label'] ); ?>" aria-label="<?php esc_attr_e( 'Menu text', 'ai-site-importer' ); ?>" style="padding:9px 11px; border:1px solid #d8dee9; border-radius:8px; font-weight:600;" />
                                <?php if ( $has_desc ) : ?>
                                    <input type="text" name="ais_desc[<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $item['desc'] ); ?>" placeholder="<?php esc_attr_e( 'short description', 'ai-site-importer' ); ?>" style="padding:9px 11px; border:1px solid #d8dee9; border-radius:8px;" />
                                <?php endif; ?>
                                <input type="text" name="ais_href[<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $item['href'] ); ?>" aria-label="<?php esc_attr_e( 'Link', 'ai-site-importer' ); ?>" style="padding:9px 11px; border:1px solid #d8dee9; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px;" />
                                <span class="ais-menu-actions">
                                    <button type="submit" name="ais_menu_up" value="<?php echo esc_attr( $i ); ?>" title="<?php esc_attr_e( 'Move up', 'ai-site-importer' ); ?>">&uarr;</button>
                                    <button type="submit" name="ais_menu_down" value="<?php echo esc_attr( $i ); ?>" title="<?php esc_attr_e( 'Move down', 'ai-site-importer' ); ?>">&darr;</button>
                                    <button type="submit" name="ais_menu_dup" value="<?php echo esc_attr( $i ); ?>" title="<?php esc_attr_e( 'Make a copy of this link', 'ai-site-importer' ); ?>">&plus;</button>
                                    <button type="submit" name="ais_menu_del" value="<?php echo esc_attr( $i ); ?>" class="is-danger" title="<?php esc_attr_e( 'Remove this link', 'ai-site-importer' ); ?>" data-smwp-sure="<?php esc_attr_e( 'Remove this menu item?', 'ai-site-importer' ); ?>" data-yes="<?php esc_attr_e( 'Remove', 'ai-site-importer' ); ?>">&times;</button>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="submit-btn" style="max-width:200px; padding:11px 18px;">
                        <span class="btn-text"><?php _e( 'Save Changes', 'ai-site-importer' ); ?></span>
                    </button>

                    <details style="margin-top:4px;">
                        <summary style="cursor:pointer; font-size:12px; font-weight:600; color:#64748b;"><?php _e( 'Need a second column like this one?', 'ai-site-importer' ); ?></summary>
                        <p style="font-size:12px; color:#64748b; margin:8px 0 10px; line-height:1.7;">
                            <?php _e( 'This copies the whole dropdown - the button that opens it and everything inside - exactly as it looks now. You get a filled-in column to rename, not an empty one to design.', 'ai-site-importer' ); ?>
                        </p>
                        <span style="display:flex; gap:8px; flex-wrap:wrap;">
                            <input type="text" name="ais_menu_col_name" placeholder="<?php esc_attr_e( 'Name for the copy, e.g. Packages', 'ai-site-importer' ); ?>" style="flex:1; min-width:200px; padding:9px 11px; border:1px solid #d8dee9; border-radius:8px;" />
                            <button type="submit" name="ais_menu_col" value="1" style="white-space:nowrap; border:1px solid #d8dee9; background:#fff; border-radius:8px; padding:9px 16px; font-size:12px; font-weight:700; color:#334155; cursor:pointer;">
                                <?php _e( 'Duplicate it', 'ai-site-importer' ); ?>
                            </button>
                        </span>
                    </details>
                </form>
            </div>
        </details>
        <?php
    }


    private function card_menu_code() {
        ?>
        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Edit the Code', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'For anything the lists cannot do', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 16px;">
                <?php _e( 'Copy this out, change it however you like - by hand or by pasting it into an AI - and paste it back. The previous version is kept every time you save, so a bad paste is one click away from being undone.', 'ai-site-importer' ); ?>
            </p>

            <?php foreach ( AI_Site_Importer_Parts::names() as $which ) :
                $part = AI_Site_Importer_Parts::get( $which );
                if ( '' === trim( (string) $part['html'] ) ) {
                    continue;
                }
                ?>
                <form method="post" class="importer-form" style="margin-bottom:22px;">
                    <?php wp_nonce_field( 'ais_menu_actions', 'ais_menu_nonce' ); ?>
                    <input type="hidden" name="ais_menu_form" value="code" />
                    <input type="hidden" name="ais_menu_part" value="<?php echo esc_attr( $which ); ?>" />

                    <label style="display:block; font-size:13px; font-weight:700; color:#111827; margin-bottom:6px; text-transform:capitalize;"><?php echo esc_html( $which ); ?></label>
                    <textarea name="ais_menu_code" rows="12" spellcheck="false" style="width:100%; padding:12px; border:1px solid #d1d5db; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:11px; line-height:1.6; white-space:pre; overflow-x:auto;"><?php echo esc_textarea( $part['html'] ); ?></textarea>

                    <button type="submit" class="submit-btn" style="max-width:220px; padding:10px 18px; margin-top:8px;">
                        <span class="btn-text">
                            <?php
                            printf(
                                /* translators: %s: header or footer */
                                esc_html__( 'Save %s Code', 'ai-site-importer' ),
                                esc_html( ucfirst( $which ) )
                            );
                            ?>
                        </span>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>
        <?php
    }

    private function card_menu_backups() {
        $backups = AI_Site_Importer_Menus::backups();
        if ( empty( $backups ) ) {
            return;
        }
        ?>
        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Undo', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Every change is kept', 'ai-site-importer' ); ?></span>
            </div>
            <div style="display:grid; gap:1px; background:#e5e7eb; border:1px solid #e5e7eb; border-radius:10px; overflow:hidden;">
                <?php foreach ( $backups as $index => $backup ) : ?>
                    <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; padding:11px 15px; background:#fff;">
                        <span style="flex:0 0 160px; font-size:12px; color:#111827; font-weight:600;"><?php echo esc_html( mysql2date( 'j M Y, H:i', $backup['time'] ) ); ?></span>
                        <span style="flex:1 1 180px; font-size:12px; color:#6b7280;"><?php echo esc_html( $backup['note'] ); ?></span>
                        <form method="post" style="flex:0 0 auto;">
                            <?php wp_nonce_field( 'ais_menu_actions', 'ais_menu_nonce' ); ?>
                            <input type="hidden" name="ais_menu_form" value="restore" />
                            <button type="submit" name="ais_menu_restore" value="<?php echo esc_attr( $index ); ?>" style="border:1px solid #d1d5db; background:#fff; border-radius:7px; padding:6px 14px; font-size:12px; font-weight:600; color:#374151; cursor:pointer;">
                                <?php _e( 'Restore this', 'ai-site-importer' ); ?>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /* ==========================================================================
       TEMPLATE SLOTS
       ========================================================================== */

    public function handle_template_settings_save() {
        if ( ! isset( $_POST['ai_site_templates_submit'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ai_site_templates_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ai_site_templates_nonce'] ) ), 'ai_site_templates' ) ) {
            return;
        }
        if ( ! class_exists( 'AI_Site_Importer_Templates' ) ) {
            return;
        }

        $input = isset( $_POST['ais_tpl'] ) ? (array) wp_unslash( $_POST['ais_tpl'] ) : array();
        AI_Site_Importer_Templates::save_settings( $input );

        // v6.5.1: no more silent force-publishing. A template slot page that
        // isn't published simply doesn't render on its route (the renderer
        // falls back to the built-in design) - the admin is told, and
        // publishing stays their decision. Admin previews of the assigned
        // draft still work from the Templates screen.
        $unpublished_templates = array();
        foreach ( AI_Site_Importer_Templates::slots() as $slot => $slot_config ) {
            $page_id = AI_Site_Importer_Templates::get_slot_page( $slot );
            if ( $page_id && 'publish' !== get_post_status( $page_id ) ) {
                $unpublished_templates[] = $slot_config['label'];
            }
        }

        flush_rewrite_rules();

        $notice = __( 'Template settings saved. Your imported designs now cover 404s and the other routes you assigned.', 'ai-site-importer' );
        if ( ! empty( $unpublished_templates ) ) {
            $notice .= ' ' . sprintf(
                /* translators: %s: comma-separated template names */
                __( 'Note: %s not published yet - publish those pages for the templates to take effect on the live site.', 'ai-site-importer' ),
                esc_html( implode( ', ', $unpublished_templates ) )
            );
        }
        $this->set_admin_notice( 'success', $notice );
    }

    /**
     * v6.6.0: persist the selected blog template design.
     */
    /* ==========================================================================
       POPUPS
       ========================================================================== */

    public function handle_popup_actions() {
        if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'AI_Site_Importer_Popups' ) ) {
            return;
        }

        if ( isset( $_POST['ais_popup_create_submit'] ) ) {
            $this->handle_popup_create();
            return;
        }
        if ( isset( $_POST['ais_popup_settings_submit'] ) ) {
            $this->handle_popup_settings();
            return;
        }
        if ( isset( $_POST['ais_popup_delete_submit'] ) ) {
            $this->handle_popup_delete();
        }
    }

    private function handle_popup_create() {
        if ( ! isset( $_POST['ais_popup_create_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_popup_create_nonce'] ) ), 'ais_popup_create' ) ) {
            return;
        }

        $title = isset( $_POST['ais_popup_title'] ) ? sanitize_text_field( wp_unslash( $_POST['ais_popup_title'] ) ) : '';
        $html  = isset( $_POST['ais_popup_html'] ) ? wp_unslash( $_POST['ais_popup_html'] ) : '';

        // An uploaded file wins over the textarea: it is the more deliberate
        // of the two inputs.
        $uploaded = $this->read_uploaded_markup( 'ais_popup_file' );
        if ( is_wp_error( $uploaded ) ) {
            $this->set_admin_notice( 'error', $uploaded->get_error_message() );
            return;
        }
        if ( '' !== $uploaded ) {
            $html = $uploaded;
        }

        if ( '' === trim( $html ) ) {
            $this->set_admin_notice( 'error', __( 'Paste the popup HTML or upload an .html file.', 'ai-site-importer' ) );
            return;
        }

        if ( ! current_user_can( 'unfiltered_html' ) ) {
            $html = wp_kses_post( $html );
        }

        $settings = array();
        if ( isset( $_POST['ais_popup'] ) ) {
            $settings = (array) wp_unslash( $_POST['ais_popup'] );
        }

        $popup_id = AI_Site_Importer_Popups::create(
            $title,
            $html,
            isset( $_POST['ais_popup_style_source'] ) ? absint( $_POST['ais_popup_style_source'] ) : 0,
            $settings
        );

        if ( is_wp_error( $popup_id ) ) {
            $this->set_admin_notice( 'error', $popup_id->get_error_message() );
            return;
        }

        $this->set_admin_notice(
            'success',
            sprintf(
                /* translators: 1: popup name, 2: edit URL */
                __( 'Popup "%1$s" created and live. <a href="%2$s">Open it in the visual editor</a> to fine-tune the design.', 'ai-site-importer' ),
                esc_html( $title ),
                esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $popup_id ) )
            )
        );
    }

    private function handle_popup_settings() {
        $popup_id = isset( $_POST['ais_popup_id'] ) ? absint( $_POST['ais_popup_id'] ) : 0;
        if ( ! $popup_id || ! AI_Site_Importer_Popups::is_popup( $popup_id ) ) {
            return;
        }
        if ( ! isset( $_POST['ais_popup_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_popup_settings_nonce'] ) ), 'ais_popup_settings_' . $popup_id ) ) {
            return;
        }

        $input = isset( $_POST['ais_popup'] ) ? (array) wp_unslash( $_POST['ais_popup'] ) : array();
        AI_Site_Importer_Popups::save_settings( $popup_id, $input );

        if ( isset( $_POST['ais_popup_name'] ) ) {
            $name = sanitize_text_field( wp_unslash( $_POST['ais_popup_name'] ) );
            if ( '' !== $name ) {
                wp_update_post( array( 'ID' => $popup_id, 'post_title' => $name ) );
            }
        }

        $this->set_admin_notice( 'success', __( 'Popup settings saved.', 'ai-site-importer' ) );
    }

    private function handle_popup_delete() {
        $popup_id = isset( $_POST['ais_popup_id'] ) ? absint( $_POST['ais_popup_id'] ) : 0;
        if ( ! $popup_id ) {
            return;
        }
        if ( ! isset( $_POST['ais_popup_delete_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_popup_delete_nonce'] ) ), 'ais_popup_delete_' . $popup_id ) ) {
            return;
        }

        if ( AI_Site_Importer_Popups::delete( $popup_id ) ) {
            $this->set_admin_notice( 'success', __( 'Popup deleted.', 'ai-site-importer' ) );
        }
    }

    /**
     * Reads an uploaded .html file into a string.
     *
     * @return string|WP_Error '' when no file was sent.
     */
    private function read_uploaded_markup( $field ) {
        if ( empty( $_FILES[ $field ]['name'] ) ) {
            return '';
        }
        if ( UPLOAD_ERR_OK !== (int) $_FILES[ $field ]['error'] ) {
            return new WP_Error( 'ais_upload_error', __( 'The file did not upload correctly. Try again.', 'ai-site-importer' ) );
        }

        $name = sanitize_file_name( wp_basename( $_FILES[ $field ]['name'] ) );
        $ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'html', 'htm', 'txt' ), true ) ) {
            return new WP_Error( 'ais_upload_type', __( 'Only .html files can be uploaded here. For a page that brings its own images, use "Add or Replace Pages" with a small ZIP instead.', 'ai-site-importer' ) );
        }

        $contents = file_get_contents( $_FILES[ $field ]['tmp_name'] );
        if ( false === $contents ) {
            return new WP_Error( 'ais_upload_read', __( 'The uploaded file could not be read.', 'ai-site-importer' ) );
        }

        return $contents;
    }

    /* ==========================================================================
       DASHBOARD CARDS
       ========================================================================== */

    public function render_add_pages_card() {
        if ( ! class_exists( 'AI_Site_Importer_Page_Upload' ) ) {
            return;
        }

        $sessions = AI_Site_Importer_Page_Upload::session_choices();
        $slots    = class_exists( 'AI_Site_Importer_Templates' ) ? AI_Site_Importer_Templates::slots() : array();
        ?>
        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Add or Replace Pages', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'No full re-import', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 18px;">
                <?php _e( 'Made one new page, or changed one that is already live? Upload just that file. It drops straight into the site folder you pick, so it finds the stylesheets and images that are already there. A file you have imported before updates the same page - its URL, its menu entries and every link to it stay exactly as they are. Nothing else on the site is touched.', 'ai-site-importer' ); ?>
            </p>

            <?php if ( empty( $sessions ) ) : ?>
                <p style="font-size:13px; color:#92400e; background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:12px 14px; margin:0;">
                    <?php _e( 'Import a site with the ZIP uploader above first. After that you can keep adding single pages here instead of re-uploading everything.', 'ai-site-importer' ); ?>
                </p>
            <?php else : ?>
                <form method="post" enctype="multipart/form-data" class="importer-form">
                    <?php wp_nonce_field( 'ais_add_pages', 'ais_add_pages_nonce' ); ?>

                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Which imported site?', 'ai-site-importer' ); ?></label>
                        <select name="ais_target_session" required style="width:100%; max-width:520px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                            <?php foreach ( $sessions as $session_id => $label ) : ?>
                                <option value="<?php echo esc_attr( $session_id ); ?>"><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Pages to upload', 'ai-site-importer' ); ?></label>
                        <input type="file" name="ais_page_files[]" multiple accept=".html,.htm,.zip" required style="width:100%; max-width:520px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px; background:#fff;" />
                        <p style="font-size:12px; color:#6b7280; margin:6px 0 0;">
                            <?php _e( 'Pick as many .html files as you like. Use a small .zip when the page brings new images, fonts or CSS with it - those files are merged into the existing folder.', 'ai-site-importer' ); ?>
                        </p>
                    </div>

                    <?php if ( ! empty( $slots ) ) : ?>
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Use this page as a template', 'ai-site-importer' ); ?></label>
                        <select name="ais_page_template_slot" style="width:100%; max-width:420px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                            <option value=""><?php _e( '— Just a normal page —', 'ai-site-importer' ); ?></option>
                            <?php foreach ( $slots as $slot_key => $slot ) : ?>
                                <option value="<?php echo esc_attr( $slot_key ); ?>"><?php echo esc_html( $slot['label'] ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p style="font-size:12px; color:#6b7280; margin:6px 0 0;">
                            <?php _e( 'Only applies when you upload a single page. Leave it alone and a page named "404" or "Page Not Found" is still picked up automatically.', 'ai-site-importer' ); ?>
                        </p>
                    </div>
                    <?php endif; ?>

                    <label class="toggle-control">
                        <input type="checkbox" name="ais_page_import_media" value="1" checked />
                        <span class="control-indicator"></span>
                        <span class="control-label"><?php _e( 'Add the page\'s images to the Media Library', 'ai-site-importer' ); ?></span>
                    </label>

                    <label class="toggle-control">
                        <input type="checkbox" name="ais_page_as_posts" value="1" />
                        <span class="control-indicator"></span>
                        <span class="control-label"><?php _e( 'Treat blog/ news/ articles/ files as blog Posts', 'ai-site-importer' ); ?></span>
                    </label>

                    <button type="submit" name="ais_add_pages_submit" value="1" class="submit-btn" style="max-width:280px;">
                        <span class="btn-text"><?php _e( 'Upload Pages', 'ai-site-importer' ); ?></span>
                    </button>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * What the template engine is actually working with on THIS site.
     *
     * "It still looks the same" is unanswerable from the outside: the design
     * a template borrows depends on which page it borrowed from, what that
     * page stored in its head, and whether the shared header is switched on.
     * This prints all of it, and then renders a 404 into a buffer and checks
     * the result - so a broken template reports itself instead of needing a
     * round of guesses.
     */
    private function card_template_diagnostics() {
        if ( ! class_exists( 'AI_Site_Importer_Templates' ) || ! class_exists( 'AI_Site_Importer_Default_Templates' ) ) {
            return;
        }

        $rows      = array();
        $chrome_id = AI_Site_Importer_Default_Templates::chrome_source_id();

        $rows[] = array( __( 'Plugin version running', 'ai-site-importer' ), AI_SITE_IMPORTER_VERSION, 'info' );

        if ( ! $chrome_id ) {
            $rows[] = array(
                __( 'Design source', 'ai-site-importer' ),
                __( 'None found - no imported page to borrow a design from, so templates fall back to your theme.', 'ai-site-importer' ),
                'bad',
            );
        } else {
            $chrome = get_post( $chrome_id );
            $rows[] = array(
                __( 'Design source', 'ai-site-importer' ),
                sprintf( '#%d - %s', $chrome_id, $chrome ? $chrome->post_title : '?' ),
                'good',
            );

            $head = (string) get_post_meta( $chrome_id, '_ai_site_importer_head', true );
            $rows[] = array(
                __( 'Stored &lt;head&gt; size', 'ai-site-importer' ),
                size_format( strlen( $head ) ),
                strlen( $head ) > 0 ? 'good' : 'bad',
            );

            preg_match_all( '#<link\b[^>]*rel=["\']?stylesheet#i', $head, $sheets );
            preg_match_all( '#<style\b#i', $head, $inline );
            $sheet_count  = count( $sheets[0] );
            $inline_count = count( $inline[0] );

            $rows[] = array(
                __( 'Stylesheets in that head', 'ai-site-importer' ),
                sprintf(
                    /* translators: 1: linked stylesheet count, 2: inline style block count */
                    __( '%1$d linked, %2$d inline &lt;style&gt; blocks', 'ai-site-importer' ),
                    $sheet_count,
                    $inline_count
                ),
                ( $sheet_count + $inline_count ) > 0 ? 'good' : 'bad',
            );

            // A linked file that 404s looks exactly like no CSS at all.
            if ( $sheet_count && preg_match( '#<link\b[^>]*rel=["\']?stylesheet[^>]*href=["\']([^"\']+)["\']#i', $head, $href ) ) {
                $rows[] = array( __( 'First stylesheet URL', 'ai-site-importer' ), $href[1], 'info' );
                $local  = $this->local_path_for_url( $href[1] );
                if ( $local ) {
                    $rows[] = array(
                        __( 'That file on disk', 'ai-site-importer' ),
                        file_exists( $local )
                            ? sprintf( __( 'Found (%s)', 'ai-site-importer' ), size_format( (int) filesize( $local ) ) )
                            : __( 'MISSING - the link points at a file that is not there, so nothing is styled', 'ai-site-importer' ),
                        file_exists( $local ) ? 'good' : 'bad',
                    );
                }
            }
        }

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            foreach ( array( 'header', 'footer' ) as $which ) {
                $part = AI_Site_Importer_Parts::get( $which );
                $rows[] = array(
                    sprintf( __( 'Shared %s', 'ai-site-importer' ), $which ),
                    AI_Site_Importer_Parts::is_active( $which )
                        ? sprintf( __( 'On (%s of markup)', 'ai-site-importer' ), size_format( strlen( (string) $part['html'] ) ) )
                        : __( 'Off', 'ai-site-importer' ),
                    AI_Site_Importer_Parts::is_active( $which ) ? 'good' : 'info',
                );
            }
        }

        $broken = AI_Site_Importer_Default_Templates::pages_missing_styles();
        $rows[] = array(
            __( 'Pages that lost their styles', 'ai-site-importer' ),
            empty( $broken )
                ? __( 'None', 'ai-site-importer' )
                : sprintf(
                    /* translators: 1: count, 2: list of page titles */
                    __( '%1$d - %2$s', 'ai-site-importer' ),
                    count( $broken ),
                    implode( ', ', array_map( 'get_the_title', array_slice( $broken, 0, 8 ) ) )
                ),
            empty( $broken ) ? 'good' : 'bad',
        );

        $rows[] = array( __( 'PCRE backtrack limit', 'ai-site-importer' ), (string) ini_get( 'pcre.backtrack_limit' ), 'info' );
        $rows[] = array( __( 'Accent colour in use', 'ai-site-importer' ), AI_Site_Importer_Default_Templates::accent_color(), 'info' );

        /* ---- the actual self-test ---- */
        $probe = $this->probe_template( '404' );
        $rows[] = array( __( '404 render: path taken', 'ai-site-importer' ), $probe['path'], 'info' );
        $rows[] = array(
            __( '404 render: output size', 'ai-site-importer' ),
            size_format( $probe['length'] ),
            $probe['length'] > 500 ? 'good' : 'bad',
        );
        $rows[] = array(
            __( '404 render: site CSS present', 'ai-site-importer' ),
            $probe['has_css'] ? __( 'Yes', 'ai-site-importer' ) : __( 'NO - this is why the header looks unstyled', 'ai-site-importer' ),
            $probe['has_css'] ? 'good' : 'bad',
        );
        $rows[] = array(
            __( '404 render: shared header present', 'ai-site-importer' ),
            $probe['has_header'] ? __( 'Yes', 'ai-site-importer' ) : __( 'No', 'ai-site-importer' ),
            $probe['has_header'] ? 'good' : 'info',
        );

        $colours = array( 'good' => '#10b981', 'bad' => '#ef4444', 'info' => '#9ca3af' );
        // v6.8.0: diagnostics is a support tool, not a daily setting. Collapsed
        // by default; auto-opens when something is actually broken.
        $has_problems = ! empty( $broken ) || 'bad' === $rows[1][2];
        ?>
        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <details <?php echo $has_problems ? 'open' : ''; ?> style="margin:0;">
            <summary style="cursor:pointer; list-style:none;">
            <div class="card-header" style="margin-bottom:0;">
                <h2><?php _e( 'Template Diagnostics', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'For support &amp; troubleshooting', 'ai-site-importer' ); ?></span>
            </div>
            </summary>
            <div style="padding-top:16px;">
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 16px;">
                <?php _e( 'A template borrows its look from one of your imported pages. If a template comes out unstyled, the answer is almost always on this list: the wrong page was borrowed from, that page stored no CSS, or the stylesheet it points at is no longer on disk.', 'ai-site-importer' ); ?>
            </p>
            <div style="display:grid; gap:1px; background:#e5e7eb; border:1px solid #e5e7eb; border-radius:10px; overflow:hidden;">
                <?php foreach ( $rows as $row ) : ?>
                    <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; padding:11px 15px; background:#fff;">
                        <span style="flex:0 0 8px; width:8px; height:8px; border-radius:50%; background:<?php echo esc_attr( $colours[ $row[2] ] ); ?>;"></span>
                        <span style="flex:0 0 230px; font-size:12px; font-weight:700; color:#111827;"><?php echo wp_kses( $row[0], array() ); ?></span>
                        <span style="flex:1 1 260px; font-size:12px; color:<?php echo 'bad' === $row[2] ? '#b91c1c' : '#4b5563'; ?>; word-break:break-all; font-family:Consolas,Monaco,monospace;"><?php echo wp_kses( $row[1], array() ); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ( ! empty( $broken ) ) : ?>
                <div style="margin-top:16px; padding:14px 16px; background:#fef2f2; border:1px solid #fecaca; border-radius:10px;">
                    <p style="margin:0 0 10px; font-size:13px; color:#991b1b; line-height:1.7;">
                        <?php _e( 'These pages have no stylesheet stored, so they render with no design at all - and a template borrowing from one of them looks exactly the same. Versions before 5.2.0 could wipe a page\'s stored styles during a routine cleanup; that is fixed, but the pages already affected need their styles put back.', 'ai-site-importer' ); ?>
                    </p>
                    <form method="post">
                        <?php wp_nonce_field( 'ais_repair_heads', 'ais_repair_heads_nonce' ); ?>
                        <button type="submit" name="ais_repair_heads_submit" value="1" class="submit-btn" style="max-width:280px; padding:10px 18px;">
                            <span class="btn-text"><?php _e( 'Restore Styles On These Pages', 'ai-site-importer' ); ?></span>
                        </button>
                    </form>
                </div>
            <?php endif; ?>
            </details>
        </div>
        <?php
    }

    /**
     * Renders a template into a buffer and reports what came out.
     */
    private function probe_template( $slot ) {
        $result = array( 'path' => 'none', 'length' => 0, 'has_css' => false, 'has_header' => false );

        if ( ! AI_Site_Importer_Templates::builtin_available( $slot ) ) {
            $custom = AI_Site_Importer_Templates::get_slot_page( $slot );
            $result['path'] = $custom
                ? sprintf( 'custom page #%d', $custom )
                : 'not covered - your theme handles this route';
            if ( ! $custom ) {
                return $result;
            }
        }

        $chrome_id      = AI_Site_Importer_Default_Templates::chrome_source_id();
        $result['path'] = $chrome_id
            ? sprintf( 'built-in design inside page #%d', $chrome_id )
            : 'built-in design, standalone (no page to borrow from)';

        ob_start();
        AI_Site_Importer_Default_Templates::render( $slot, 0, false );
        $html = (string) ob_get_clean();

        $result['length']     = strlen( $html );
        $result['has_header'] = ( false !== strpos( $html, 'data-ais-part="header"' ) );

        // "Site CSS present" means a stylesheet that is not the plugin's own.
        $css_only = preg_replace( '#<style id="ais-(builtin-template|global-vars)".*?</style>#is', '', $html );
        $result['has_css'] = ( false !== stripos( (string) $css_only, '<style' ) )
            || (bool) preg_match( '#<link\b[^>]*rel=["\']?stylesheet#i', (string) $css_only );

        return $result;
    }

    /**
     * Maps an uploads URL back to its file, so a dead stylesheet link can be
     * spotted from the dashboard instead of the browser console.
     */
    private function local_path_for_url( $url ) {
        $upload = wp_upload_dir();
        if ( ! empty( $upload['error'] ) ) {
            return '';
        }

        $base_url = set_url_scheme( trailingslashit( $upload['baseurl'] ), 'https' );
        $url      = set_url_scheme( $url, 'https' );
        $url      = strtok( $url, '?' );

        if ( 0 !== strpos( $url, $base_url ) ) {
            return '';
        }

        return trailingslashit( $upload['basedir'] ) . substr( $url, strlen( $base_url ) );
    }
    public function render_templates_card( $imported_pages ) {
        if ( ! class_exists( 'AI_Site_Importer_Templates' ) ) {
            return;
        }

        $settings = AI_Site_Importer_Templates::get_settings();
        $slots    = AI_Site_Importer_Templates::slots();
        $states   = array(
            'custom'  => array( '#10b981', __( 'Custom page', 'ai-site-importer' ) ),
            'builtin' => array( '#10b981', __( 'Built-in', 'ai-site-importer' ) ),
            'theme'   => array( '#f59e0b', __( 'Theme', 'ai-site-importer' ) ),
        );
        ?>
        <div class="importer-card" style="position: relative; z-index: 2;">
            <div class="card-header">
                <h2><?php _e( 'Site Templates', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( '404, search &amp; site locks', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 18px;">
                <?php _e( 'Your pages are imported HTML, but WordPress still owns the routes with no page behind them. Mistype a URL and the active theme takes over: its header, its footer, its colours - a different website. The plugin covers those routes with its own design out of the box, and you can replace any of them with a page of your own.', 'ai-site-importer' ); ?>
            </p>

            <?php if ( empty( $imported_pages ) ) : ?>
                <p style="font-size:13px; color:#92400e; background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:12px 14px; margin:0;">
                    <?php _e( 'Nothing is imported yet, so there is no design to borrow - your theme still owns these routes. Import a site first and the built-in templates switch on by themselves.', 'ai-site-importer' ); ?>
                </p>
            </div>
            <?php
            return;
            endif;
            ?>

            <form method="post" class="importer-form" id="ais-templates-form">
                <?php wp_nonce_field( 'ai_site_templates', 'ai_site_templates_nonce' ); ?>

                <label class="toggle-control">
                    <input type="checkbox" name="ais_tpl[use_builtin]" value="1" <?php checked( ! empty( $settings['use_builtin'] ) ); ?> />
                    <span class="control-indicator"></span>
                    <span class="control-label">
                        <strong><?php _e( 'Use the built-in design wherever I have not set my own page', 'ai-site-importer' ); ?></strong><br />
                        <span style="color:#6b7280; font-size:12px;"><?php _e( 'It borrows your imported stylesheets, your shared header and footer, and your Global Colors &amp; Fonts - so it reads as part of the site. Switch this off and those routes fall back to your theme.', 'ai-site-importer' ); ?></span>
                    </span>
                </label>

                <?php
                $palette = AI_Site_Importer_Default_Templates::palette();
                $swatch_labels = array(
                    'accent'     => __( 'Accent', 'ai-site-importer' ),
                    'heading'    => __( 'Headings', 'ai-site-importer' ),
                    'text'       => __( 'Body text', 'ai-site-importer' ),
                    'muted'      => __( 'Muted', 'ai-site-importer' ),
                    'background' => __( 'Background', 'ai-site-importer' ),
                    'border'     => __( 'Lines', 'ai-site-importer' ),
                );
                ?>
                <div style="margin-top:6px; padding:14px 16px; border:1px solid #e5e7eb; border-radius:10px; background:#fcfcfd;">
                    <label style="display:block; font-size:13px; font-weight:700; color:#111827; margin-bottom:4px;">
                        <?php _e( 'Colours taken from your site', 'ai-site-importer' ); ?>
                    </label>
                    <p style="font-size:12px; color:#6b7280; margin:0 0 12px; line-height:1.6;">
                        <?php _e( 'The plugin reads the design tokens your imported CSS declares - accent, headings, text, background - and dresses every built-in template in them, so a 404 looks like the rest of your site rather than like a plugin.', 'ai-site-importer' ); ?>
                    </p>

                    <div style="display:flex; flex-wrap:wrap; gap:14px; margin-bottom:14px;">
                        <?php foreach ( $swatch_labels as $key => $label ) : ?>
                            <div style="text-align:center;">
                                <span style="display:block; width:46px; height:34px; border:1px solid #d1d5db; border-radius:7px; background:<?php echo esc_attr( $palette[ $key ] ); ?>;"></span>
                                <span style="display:block; font-size:10px; font-weight:700; color:#6b7280; margin-top:5px; text-transform:uppercase; letter-spacing:.05em;"><?php echo esc_html( $label ); ?></span>
                                <span style="display:block; font-size:10px; color:#5b6474; font-family:Consolas,Monaco,monospace;"><?php echo esc_html( $palette[ $key ] ); ?></span>
                            </div>
                        <?php endforeach; ?>
                        <div style="align-self:center;">
                            <span style="display:block; font-size:10px; font-weight:700; color:#6b7280; text-transform:uppercase; letter-spacing:.05em;"><?php _e( 'Typeface', 'ai-site-importer' ); ?></span>
                            <span style="display:block; font-size:13px; color:#111827; font-family:<?php echo esc_attr( $palette['font'] ); ?>;"><?php echo esc_html( strtok( str_replace( '"', '', $palette['font'] ), ',' ) ); ?></span>
                        </div>
                    </div>

                    <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Override the accent', 'ai-site-importer' ); ?></label>
                    <input type="text" name="ais_tpl[builtin_accent]" value="<?php echo esc_attr( $settings['builtin_accent'] ); ?>" placeholder="<?php echo esc_attr( $palette['accent'] ); ?>" style="width:140px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px; font-family:Consolas,Monaco,monospace;" />
                    <p style="font-size:12px; color:#6b7280; margin:6px 0 0;">
                        <?php _e( 'Leave it empty to keep using your site\'s own colour. Your Global Colors, where you have changed them, always win over what is detected here.', 'ai-site-importer' ); ?>
                    </p>
                </div>

                <div style="margin-top:6px;">
                    <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Built-in design borrows its look from', 'ai-site-importer' ); ?></label>
                    <select name="ais_tpl[builtin_chrome]" style="width:100%; max-width:420px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                        <option value="0"><?php _e( '— Pick automatically (your homepage) —', 'ai-site-importer' ); ?></option>
                        <?php foreach ( $imported_pages as $page ) : ?>
                            <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( (int) $settings['builtin_chrome'], (int) $page->ID ); ?>>
                                <?php echo esc_html( $page->post_title ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php foreach ( $slots as $slot_key => $slot ) :
                    // v6.8.0: the blog slots (single post, archive listing) live
                    // in the unified Blog card below - showing them here too
                    // is what made the screen read as duplicated.
                    if ( 'single_post' === $slot_key || 'archive' === $slot_key ) {
                        continue;
                    }
                    $current = (int) $settings[ 'slot_' . $slot_key ];
                    $active  = AI_Site_Importer_Templates::active_source( $slot_key );
                    $badge   = $states[ $active['state'] ];
                    $can_preview = ( 'theme' !== $active['state'] );
                    ?>
                    <div style="border:1px solid #e5e7eb; border-radius:10px; padding:14px 16px; margin-bottom:12px; background:#fcfcfd;">
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:4px;">
                            <span style="width:8px; height:8px; border-radius:50%; background:<?php echo esc_attr( $badge[0] ); ?>;"></span>
                            <span style="font-size:13px; font-weight:700; color:#111827;"><?php echo esc_html( $slot['label'] ); ?></span>
                            <span style="font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#6b7280;"><?php echo esc_html( $badge[1] ); ?></span>
                            <?php if ( $can_preview ) : ?>
                                <a href="<?php echo esc_url( AI_Site_Importer_Templates::preview_url( $slot_key ) ); ?>" target="_blank" rel="noopener noreferrer" style="margin-left:auto; font-size:12px; font-weight:600; color:#0566d8; text-decoration:none;">
                                    <?php _e( 'Preview', 'ai-site-importer' ); ?> &rarr;
                                </a>
                            <?php endif; ?>
                        </div>

                        <p style="font-size:12px; color:<?php echo 'theme' === $active['state'] ? '#b45309' : '#6b7280'; ?>; margin:0 0 4px; font-weight:600;">
                            <?php echo esc_html( $active['label'] ); ?>
                        </p>
                        <p style="font-size:12px; color:#6b7280; margin:0 0 10px; line-height:1.6;">
                            <?php echo esc_html( $slot['description'] ); ?>
                        </p>

                        <select name="ais_tpl[slot_<?php echo esc_attr( $slot_key ); ?>]" style="width:100%; max-width:420px; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                            <option value="0"><?php _e( '— Use the built-in design —', 'ai-site-importer' ); ?></option>
                            <?php foreach ( $imported_pages as $page ) : ?>
                                <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( $current, (int) $page->ID ); ?>>
                                    <?php echo esc_html( $page->post_title ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <?php if ( ! empty( $slot['toggle'] ) ) : ?>
                            <label class="toggle-control" style="margin-top:10px;">
                                <input type="checkbox" name="ais_tpl[<?php echo esc_attr( $slot['toggle'] ); ?>]" value="1" <?php checked( ! empty( $settings[ $slot['toggle'] ] ) ); ?> />
                                <span class="control-indicator"></span>
                                <span class="control-label"><strong><?php _e( 'Turn this on now', 'ai-site-importer' ); ?></strong> <?php _e( '(you will still see the real site while logged in)', 'ai-site-importer' ); ?></span>
                            </label>
                        <?php endif; ?>

                        <?php if ( ! empty( $slot['tokens'] ) ) : ?>
                            <p style="font-size:12px; color:#6b7280; margin:10px 0 0; line-height:1.8;">
                                <?php _e( 'Using your own page? Drop these anywhere in it and they fill themselves in:', 'ai-site-importer' ); ?><br />
                                <?php foreach ( $slot['tokens'] as $token ) : ?>
                                    <code style="background:#f3f4f6; border-radius:4px; padding:1px 5px; margin-right:6px; font-size:11px;">{{<?php echo esc_html( $token ); ?>}}</code>
                                <?php endforeach; ?>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <label class="toggle-control">
                    <input type="checkbox" name="ais_tpl[auto_detect]" value="1" <?php checked( ! empty( $settings['auto_detect'] ) ); ?> />
                    <span class="control-indicator"></span>
                    <span class="control-label"><?php _e( 'Claim empty slots automatically when a page called "404", "Coming Soon", "Thank You" and so on is imported', 'ai-site-importer' ); ?></span>
                </label>

                <button type="submit" name="ai_site_templates_submit" value="1" class="submit-btn" style="max-width:260px;">
                    <span class="btn-text"><?php _e( 'Save Templates', 'ai-site-importer' ); ?></span>
                </button>
            </form>
        </div>
        <?php
    }

    public function render_popups_card( $style_sources ) {
        if ( ! class_exists( 'AI_Site_Importer_Popups' ) ) {
            return;
        }

        $popups   = AI_Site_Importer_Popups::all();
        $triggers = AI_Site_Importer_Popups::triggers();
        ?>
        <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
            <div class="card-header">
                <h2><?php _e( 'Popups &amp; Modals', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Triggers, targeting &amp; frequency', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 18px;">
                <?php _e( 'A popup is just another one of your designs, so it opens in the same visual editor as every other page. What you set here is the part HTML cannot do on its own: when it appears, which pages it appears on, and how often one visitor sees it. Each popup runs inside its own shadow root, so its CSS can never leak into the page behind it.', 'ai-site-importer' ); ?>
            </p>

            <?php if ( ! empty( $popups ) ) : ?>
                <div style="margin-bottom: 26px;">
                    <?php foreach ( $popups as $popup ) :
                        $settings = AI_Site_Importer_Popups::get_settings( $popup->ID );
                        ?>
                        <details style="border:1px solid #e5e7eb; border-radius:10px; margin-bottom:10px; background:#fcfcfd;">
                            <summary style="cursor:pointer; padding:13px 16px; display:flex; align-items:center; gap:10px; font-size:13px; font-weight:600; color:#111827;">
                                <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:<?php echo empty( $settings['enabled'] ) ? '#d1d5db' : '#10b981'; ?>;"></span>
                                <span><?php echo esc_html( $popup->post_title ); ?></span>
                                <span style="font-weight:400; color:#6b7280; font-size:12px;">
                                    <?php echo esc_html( isset( $triggers[ $settings['trigger'] ] ) ? $triggers[ $settings['trigger'] ] : $settings['trigger'] ); ?>
                                </span>
                            </summary>

                            <div style="padding: 4px 16px 18px;">
                                <p style="margin:0 0 14px;">
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $popup->ID ) ); ?>" class="header-icon-btn" style="display:inline-block; padding:7px 13px; border:1px solid #d1d5db; border-radius:8px; text-decoration:none; font-size:12px; font-weight:600; color:#374151; background:#fff;">
                                        <?php _e( 'Edit the design', 'ai-site-importer' ); ?>
                                    </a>
                                </p>

                                <form method="post" class="importer-form" style="gap:12px;">
                                    <?php wp_nonce_field( 'ais_popup_settings_' . $popup->ID, 'ais_popup_settings_nonce' ); ?>
                                    <input type="hidden" name="ais_popup_id" value="<?php echo esc_attr( $popup->ID ); ?>" />

                                    <label class="toggle-control">
                                        <input type="checkbox" name="ais_popup[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
                                        <span class="control-indicator"></span>
                                        <span class="control-label"><strong><?php _e( 'Live on the site', 'ai-site-importer' ); ?></strong></span>
                                    </label>

                                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Name', 'ai-site-importer' ); ?></label>
                                            <input type="text" name="ais_popup_name" value="<?php echo esc_attr( $popup->post_title ); ?>" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;" />
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Show it', 'ai-site-importer' ); ?></label>
                                            <select name="ais_popup[trigger]" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                                                <?php foreach ( $triggers as $key => $label ) : ?>
                                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['trigger'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Delay (seconds)', 'ai-site-importer' ); ?></label>
                                            <input type="number" min="0" max="300" name="ais_popup[delay]" value="<?php echo esc_attr( $settings['delay'] ); ?>" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;" />
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Scroll trigger (% of page)', 'ai-site-importer' ); ?></label>
                                            <input type="number" min="1" max="100" name="ais_popup[scroll]" value="<?php echo esc_attr( $settings['scroll'] ); ?>" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;" />
                                        </div>
                                        <div style="grid-column:1 / -1;">
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Click trigger - CSS selector of the button that opens it', 'ai-site-importer' ); ?></label>
                                            <input type="text" name="ais_popup[selector]" value="<?php echo esc_attr( $settings['selector'] ); ?>" placeholder=".open-offer, #book-now" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px;" />
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'How often', 'ai-site-importer' ); ?></label>
                                            <select name="ais_popup[frequency]" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                                                <?php foreach ( AI_Site_Importer_Popups::frequencies() as $key => $label ) : ?>
                                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['frequency'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Where', 'ai-site-importer' ); ?></label>
                                            <select name="ais_popup[display]" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                                                <?php foreach ( AI_Site_Importer_Popups::display_rules() as $key => $label ) : ?>
                                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['display'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div style="grid-column:1 / -1;">
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'The pages that rule applies to', 'ai-site-importer' ); ?></label>
                                            <select name="ais_popup[pages][]" multiple size="5" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                                                <?php foreach ( $style_sources as $sp ) : ?>
                                                    <option value="<?php echo esc_attr( $sp->ID ); ?>" <?php echo in_array( (int) $sp->ID, array_map( 'intval', (array) $settings['pages'] ), true ) ? 'selected' : ''; ?>>
                                                        <?php echo esc_html( $sp->post_title ); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Position', 'ai-site-importer' ); ?></label>
                                            <select name="ais_popup[position]" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                                                <?php foreach ( AI_Site_Importer_Popups::positions() as $key => $label ) : ?>
                                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['position'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Width (px)', 'ai-site-importer' ); ?></label>
                                            <input type="number" min="200" max="2000" name="ais_popup[width]" value="<?php echo esc_attr( $settings['width'] ); ?>" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;" />
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Animation', 'ai-site-importer' ); ?></label>
                                            <select name="ais_popup[animation]" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                                                <?php foreach ( array( 'fade' => __( 'Fade', 'ai-site-importer' ), 'zoom' => __( 'Zoom', 'ai-site-importer' ), 'slide-up' => __( 'Slide up', 'ai-site-importer' ), 'slide-down' => __( 'Slide down', 'ai-site-importer' ), 'none' => __( 'None', 'ai-site-importer' ) ) as $key => $label ) : ?>
                                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['animation'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Devices', 'ai-site-importer' ); ?></label>
                                            <select name="ais_popup[devices]" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                                                <?php foreach ( array( 'all' => __( 'Every device', 'ai-site-importer' ), 'desktop' => __( 'Desktop only', 'ai-site-importer' ), 'mobile' => __( 'Mobile only', 'ai-site-importer' ) ) as $key => $label ) : ?>
                                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['devices'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Close by itself after (seconds, 0 = never)', 'ai-site-importer' ); ?></label>
                                            <input type="number" min="0" max="300" name="ais_popup[auto_close]" value="<?php echo esc_attr( $settings['auto_close'] ); ?>" style="width:100%; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;" />
                                        </div>
                                    </div>

                                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px 20px; margin-top:4px;">
                                        <label class="toggle-control">
                                            <input type="checkbox" name="ais_popup[overlay]" value="1" <?php checked( ! empty( $settings['overlay'] ) ); ?> />
                                            <span class="control-indicator"></span>
                                            <span class="control-label"><?php _e( 'Dim the page behind it', 'ai-site-importer' ); ?></span>
                                        </label>
                                        <label class="toggle-control">
                                            <input type="checkbox" name="ais_popup[overlay_close]" value="1" <?php checked( ! empty( $settings['overlay_close'] ) ); ?> />
                                            <span class="control-indicator"></span>
                                            <span class="control-label"><?php _e( 'Clicking outside closes it', 'ai-site-importer' ); ?></span>
                                        </label>
                                        <label class="toggle-control">
                                            <input type="checkbox" name="ais_popup[close_button]" value="1" <?php checked( ! empty( $settings['close_button'] ) ); ?> />
                                            <span class="control-indicator"></span>
                                            <span class="control-label"><?php _e( 'Add a close button', 'ai-site-importer' ); ?></span>
                                        </label>
                                        <label class="toggle-control">
                                            <input type="checkbox" name="ais_popup[esc_close]" value="1" <?php checked( ! empty( $settings['esc_close'] ) ); ?> />
                                            <span class="control-indicator"></span>
                                            <span class="control-label"><?php _e( 'Escape key closes it', 'ai-site-importer' ); ?></span>
                                        </label>
                                    </div>

                                    <button type="submit" name="ais_popup_settings_submit" value="1" class="submit-btn" style="max-width:220px;">
                                        <span class="btn-text"><?php _e( 'Save Popup', 'ai-site-importer' ); ?></span>
                                    </button>
                                </form>

                                <form method="post" style="margin-top:10px;">
                                    <?php wp_nonce_field( 'ais_popup_delete_' . $popup->ID, 'ais_popup_delete_nonce' ); ?>
                                    <input type="hidden" name="ais_popup_id" value="<?php echo esc_attr( $popup->ID ); ?>" />
                                    <button type="submit" name="ais_popup_delete_submit" value="1" data-smwp-sure="<?php esc_attr_e( 'Delete this popup for good?', 'ai-site-importer' ); ?>" data-yes="<?php esc_attr_e( 'Delete', 'ai-site-importer' ); ?>" style="background:none; border:0; color:#b91c1c; font-size:12px; cursor:pointer; padding:0; text-decoration:underline;">
                                        <?php _e( 'Delete this popup', 'ai-site-importer' ); ?>
                                    </button>
                                </form>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <h3 style="font-size:14px; font-weight:700; color:#111827; margin:0 0 12px;"><?php _e( 'New popup', 'ai-site-importer' ); ?></h3>
            <form method="post" enctype="multipart/form-data" class="importer-form">
                <?php wp_nonce_field( 'ais_popup_create', 'ais_popup_create_nonce' ); ?>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Name', 'ai-site-importer' ); ?></label>
                        <input type="text" name="ais_popup_title" required style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;" placeholder="<?php esc_attr_e( 'Newsletter offer', 'ai-site-importer' ); ?>" />
                    </div>
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Inherit styles from', 'ai-site-importer' ); ?></label>
                        <select name="ais_popup_style_source" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                            <option value="0"><?php _e( '— None (the code brings its own CSS) —', 'ai-site-importer' ); ?></option>
                            <?php foreach ( $style_sources as $sp ) : ?>
                                <option value="<?php echo esc_attr( $sp->ID ); ?>"><?php echo esc_html( $sp->post_title ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Upload an .html file', 'ai-site-importer' ); ?></label>
                    <input type="file" name="ais_popup_file" accept=".html,.htm" style="width:100%; max-width:420px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px; background:#fff;" />
                    <p style="font-size:12px; color:#6b7280; margin:6px 0 0;"><?php _e( 'Or paste the markup below. If you do both, the file wins.', 'ai-site-importer' ); ?></p>
                </div>

                <div>
                    <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Popup HTML', 'ai-site-importer' ); ?></label>
                    <textarea name="ais_popup_html" rows="8" spellcheck="false" style="width:100%; padding:12px; border:1px solid #d1d5db; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px; line-height:1.6; white-space:pre; overflow-x:auto;" placeholder="&lt;div class=&quot;offer&quot;&gt;&#10;  &lt;h2&gt;10% off your first order&lt;/h2&gt;&#10;  &lt;button data-ais-close&gt;No thanks&lt;/button&gt;&#10;&lt;/div&gt;"></textarea>
                    <p style="font-size:12px; color:#6b7280; margin:6px 0 0;">
                        <?php _e( 'Give any element a <code>data-ais-close</code> attribute and it closes the popup. Everything else about the design is yours.', 'ai-site-importer' ); ?>
                    </p>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Show it', 'ai-site-importer' ); ?></label>
                        <select name="ais_popup[trigger]" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                            <?php foreach ( $triggers as $key => $label ) : ?>
                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( 'delay', $key ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Delay (seconds)', 'ai-site-importer' ); ?></label>
                        <input type="number" min="0" max="300" name="ais_popup[delay]" value="3" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;" />
                    </div>
                </div>

                <button type="submit" name="ais_popup_create_submit" value="1" class="submit-btn" style="max-width:260px;">
                    <span class="btn-text"><?php _e( 'Create Popup', 'ai-site-importer' ); ?></span>
                </button>
            </form>
        </div>
        <?php
    }

    /* ==========================================================================
       SCREEN SHELL
       Each feature owns a screen in the sidebar now. The masthead, the notice
       and the credit line are identical on all of them, so they live here
       rather than being pasted into every screen.
       ========================================================================== */

    private function screen_open( $subtitle = '', $title = '', $desk = '' ) {
        $notice = get_transient( 'ai_site_importer_notice' );
        if ( $notice ) {
            delete_transient( 'ai_site_importer_notice' );
        }
        if ( '' === $subtitle ) {
            $subtitle = __( 'Convert static AI designs into fully functional WordPress pages with pixel-perfect accuracy.', 'ai-site-importer' );
        }
        AI_Site_Importer_Desk::looks();
        $small = in_array( sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ), array( 'ai-site-import', 'ai-site-clone' ), true );
        ?>
        <div class="wrap ai-site-importer-wrap smf">
            <?php $small || AI_Site_Importer_Desk::bar( $desk ?: '-' ); ?>
            <?php if ( $small ) : ?>
                <header class="sm-transfer-header">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-importer' ) ); ?>">&lsaquo; <?php echo esc_html( AI_Site_Importer_Brand::name() ); ?></a>
                    <h1><?php echo esc_html( $subtitle ); ?></h1>
                </header>
            <?php else : ?>
            <header class="importer-header">
                <div class="logo-area">
                    <span class="pulse-ring"></span>
                    <h1><?php echo esc_html( $title ?: __( 'SiteMirror', 'ai-site-importer' ) ); ?></h1>
                    <span class="header-byline"<?php echo $title ? ' hidden style="display:none"' : ''; ?>>
                        <?php _e( 'Powered by', 'ai-site-importer' ); ?>
                        <strong>AI Zone</strong>
                    </span>
                </div>
                <p class="subtitle"><?php echo esc_html( $subtitle ); ?></p>
            </header>
            <?php endif; ?>

            <?php if ( $notice ) : ?>
                <div class="importer-alert alert-<?php echo esc_attr( $notice['type'] ); ?>">
                    <div class="alert-icon">
                        <?php if ( $notice['type'] === 'success' ) : ?>
                            <svg viewBox="0 0 24 24" width="24" height="24"><path fill="currentColor" d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                        <?php else : ?>
                            <svg viewBox="0 0 24 24" width="24" height="24"><path fill="currentColor" d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
                        <?php endif; ?>
                    </div>
                    <div class="alert-content"><p><?php
                        // Notices are plugin-authored and may include a link
                        // to the new page; allow anchors only.
                        echo wp_kses( $notice['message'], array(
                            'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array() ),
                            'strong' => array(),
                            'em'     => array(),
                        ) );
                    ?></p></div>
                </div>
            <?php endif; ?>
        <?php
    }

    private function screen_close() {
        ?>
            <div class="ais-plugin-credit" style="position: relative; z-index: 2; margin-top: 30px; text-align: center; font-size: 12px; color: #566176;">
                <?php
                printf(
                    /* translators: 1: linked plugin author name, 2: plugin version */
                    esc_html__( 'SiteMirror &mdash; Powered by %1$s &middot; Version %2$s', 'ai-site-importer' ),
                    '<strong style="color:#0550ae;">AI Zone</strong>',
                    esc_html( AI_SITE_IMPORTER_VERSION )
                );
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Imported pages offered as a design source in the dropdowns.
     *
     * Popups are imported pages too, but they are never a sensible answer to
     * "which page should this borrow its look from", so they stay out.
     */
    private function imported_page_list( $limit = 100 ) {
        return get_posts( array(
            'post_type'      => 'page',
            'posts_per_page' => $limit,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
            'meta_query'     => array(
                array(
                    'key'   => '_ai_site_importer_page',
                    'value' => '1',
                ),
                array(
                    'key'     => '_ais_popup',
                    'compare' => 'NOT EXISTS',
                ),
            ),
        ) );
    }

    /* ==========================================================================
       CARDS
       ========================================================================== */

    private function card_import( $clone = false ) {
        $advanced = isset( $_GET['advanced'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['advanced'] ) );
        $history = $clone ? array() : array_filter( (array) get_option( '_ai_site_importer_history', array() ), 'is_array' );
        uasort( $history, static fn( $a, $b ) => strcmp( (string) ( $b['import_date'] ?? '' ), (string) ( $a['import_date'] ?? '' ) ) );
        ?>
            <div class="importer-grid">
                    <?php if ( ! $clone ) : ?>
                    <div class="importer-card card-main ais-c-zip">
                        <div class="card-header">
                            <h2><?php _e( 'Import Website ZIP', 'ai-site-importer' ); ?></h2>
                            <span class="badge"><?php _e( 'Smart Import', 'ai-site-importer' ); ?></span>
                        </div>
                        <form method="post" enctype="multipart/form-data" class="importer-form" id="importer-upload-form">
                            <?php wp_nonce_field( 'ai_site_importer_upload', 'ai_site_importer_nonce' ); ?>
                            <p class="sm-transfer-note" id="sm-import-help"><?php esc_html_e( 'A ZIP made with Export Site, or any website as a ZIP with its HTML pages, pictures and styles. SiteMirror sees by itself which one it is.', 'ai-site-importer' ); ?></p>
                            <div class="drop-zone" id="drop-zone">
                                <input type="file" name="site_zip" id="site-zip" required accept=".zip" class="drop-zone-input" />
                                <div class="drop-zone-prompt">
                                    <div class="icon-container">
                                        <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                                    </div>
                                    <span class="drop-text"><?php _e( 'Choose a website ZIP', 'ai-site-importer' ); ?></span>
                                    <span class="or-text"><?php _e( 'or drop it here', 'ai-site-importer' ); ?></span>
                                    <span class="file-name-indicator" id="file-name-indicator"></span>
                                </div>
                            </div>
                            <div class="upload-progress" id="upload-progress" style="display: none;">
                                <div class="progress-track">
                                    <div class="progress-fill" id="progress-fill"></div>
                                </div>
                                <div class="progress-meta">
                                    <span class="progress-status" id="progress-status"><?php _e( 'Uploading ZIP...', 'ai-site-importer' ); ?></span>
                                    <span class="progress-percent" id="progress-percent">0%</span>
                                </div>
                            </div>
                            <p class="sm-transfer-note"><?php esc_html_e( 'Use a trusted ZIP and back up first. Importing can replace pages and change your homepage.', 'ai-site-importer' ); ?></p>
                            <details class="form-options" <?php if ( $advanced ) echo 'open'; ?>>
                                <summary style="cursor:pointer; font-weight:600; padding:8px 0;"><?php _e( 'Advanced import options', 'ai-site-importer' ); ?></summary>
                                <div style="padding-top:8px;">
                                    <label class="toggle-control">
                                        <input type="checkbox" name="ai_site_exact_copy" id="ai-site-exact-copy" value="1" checked />
                                        <span class="control-indicator"></span>
                                        <span class="control-label"><?php _e( 'Keep the original layout', 'ai-site-importer' ); ?></span>
                                    </label>
                                    <label class="toggle-control" style="margin-top: 12px;">
                                        <input type="checkbox" name="ai_site_import_media" id="ai-site-import-media" value="1" />
                                        <span class="control-indicator"></span>
                                        <span class="control-label"><?php _e( 'Register files in the Media Library', 'ai-site-importer' ); ?></span>
                                    </label>
                                    <label class="toggle-control" style="margin-top: 12px;">
                                        <input type="checkbox" name="ai_site_blog_as_posts" id="ai-site-blog-as-posts" value="1" checked />
                                        <span class="control-indicator"></span>
                                        <span class="control-label"><?php _e( 'Keep blog articles as posts', 'ai-site-importer' ); ?></span>
                                    </label>
                                </div>
                            </details>
                            <button type="submit" name="ai_site_importer_submit" class="submit-btn" id="submit-btn">
                                <span class="btn-text"><?php _e( 'Import Website', 'ai-site-importer' ); ?></span>
                                <span class="loader-spinner" style="display: none;"></span>
                            </button>
                        </form>
                    </div>

                    <?php endif; ?>
                    <?php if ( $clone ) : ?>
                    <div class="importer-card sm-clone-card">
                        <fieldset class="sm-transfer-toggle">
                            <legend class="screen-reader-text">Import scope</legend>
                            <label><input type="radio" name="sm_clone_scope" value="site" checked><span>Website</span></label>
                            <label><input type="radio" name="sm_clone_scope" value="page"><span>One page</span></label>
                        </fieldset>
                        <div class="sm-transfer-methods">
                    <?php else : ?>
                    <details class="importer-card ais-other-imports">
                        <summary><?php esc_html_e( 'Other import methods', 'ai-site-importer' ); ?></summary>
                        <div class="sm-transfer-methods">
                    <?php endif; ?>
                    <div class="importer-card ais-c-url">
                        <div class="card-header">
                            <h2><?php _e( 'Import from URL', 'ai-site-importer' ); ?></h2>
                            <span class="badge"><?php _e( 'Exact Copy', 'ai-site-importer' ); ?></span>
                        </div>
                        <p class="ais-import-note"><?php _e( 'Use a public page you have permission to copy. Its own moving parts also run on your website, so copy only from an owner you trust.', 'ai-site-importer' ); ?></p>
                        <div class="ais-import-fields">
                            <input type="url" id="ai-import-url" aria-label="Page URL" placeholder="https://example.com/page/" autocomplete="off" spellcheck="false" />
                            <input type="text" id="ai-import-url-title" aria-label="Page title" placeholder="<?php esc_attr_e( 'Page title (optional)', 'ai-site-importer' ); ?>" autocomplete="off" />
                            <select id="ai-import-url-status" aria-label="Page status">
                                <option value="draft"><?php _e( 'Save as Draft', 'ai-site-importer' ); ?></option>
                                <option value="publish"><?php _e( 'Publish immediately', 'ai-site-importer' ); ?></option>
                            </select>
                            <button type="button" class="submit-btn" id="ai-import-url-btn">
                                <span class="btn-text"><?php _e( 'Import page', 'ai-site-importer' ); ?></span>
                                <span class="loader-spinner" style="display: none;"></span>
                            </button>
                        </div>
                        <label class="ais-import-check">
                            <input type="checkbox" id="ai-import-url-media" checked />
                            <?php _e( 'Keep everything here: pictures, videos, fonts and styles (recommended)', 'ai-site-importer' ); ?>
                        </label>
                        <div class="ais-import-result" id="ai-import-url-result" style="display: none;"></div>
                    </div>

                    <?php if ( ! $clone ) : ?>
                    <div class="importer-card ais-c-html">
                        <div class="card-header">
                            <h2><?php _e( 'Upload Single HTML File', 'ai-site-importer' ); ?></h2>
                            <span class="badge"><?php _e( 'Exact Copy', 'ai-site-importer' ); ?></span>
                        </div>
                        <p class="ais-import-note"><?php _e( 'Choose one self-contained HTML file.', 'ai-site-importer' ); ?></p>
                        <form method="post" enctype="multipart/form-data" class="ais-import-fields">
                            <?php wp_nonce_field( 'ai_site_importer_single_file', 'ai_site_single_file_nonce' ); ?>
                            <input type="file" name="ai_site_single_html" accept=".html,.htm" />
                            <input type="text" name="ai_site_single_file_title" placeholder="<?php esc_attr_e( 'Page title (optional - taken from the file)', 'ai-site-importer' ); ?>" autocomplete="off" />
                            <select name="ai_site_single_file_status">
                                <option value="draft"><?php _e( 'Save as Draft', 'ai-site-importer' ); ?></option>
                                <option value="publish"><?php _e( 'Publish immediately', 'ai-site-importer' ); ?></option>
                            </select>
                            <button type="submit" name="ai_site_single_file_submit" class="submit-btn">
                                <span class="btn-text"><?php _e( 'Import HTML File', 'ai-site-importer' ); ?></span>
                            </button>
                        </form>
                    </div>

                    <?php endif; ?>
                    <div class="importer-card ais-c-site">
                        <div class="card-header">
                            <h2><?php _e( 'Import Entire Website', 'ai-site-importer' ); ?></h2>
                            <span class="badge"><?php _e( 'Exact Copy', 'ai-site-importer' ); ?></span>
                        </div>
                        <p class="ais-import-note"><?php _e( 'Write the address of a website that is yours, or that you may copy. Then choose its pages. Its own moving parts also run on your website, so copy only from an owner you trust.', 'ai-site-importer' ); ?></p>
                        <div class="ais-import-fields" id="ai-site-step1">
                            <input type="url" id="ai-site-url" aria-label="Website URL" placeholder="https://example.com/" autocomplete="off" spellcheck="false" />
                            <details class="sm-scan-options"><summary>Scan options</summary><div class="ais-import-row">
                                <select id="ai-site-max-pages" aria-label="Maximum pages">
                                    <option value="25"><?php _e( 'Up to 25 pages', 'ai-site-importer' ); ?></option>
                                    <option value="50" selected><?php _e( 'Up to 50 pages', 'ai-site-importer' ); ?></option>
                                    <option value="100"><?php _e( 'Up to 100 pages', 'ai-site-importer' ); ?></option>
                                </select>
                                <select id="ai-site-max-depth" aria-label="Navigation depth">
                                    <option value="1"><?php _e( '1 level deep', 'ai-site-importer' ); ?></option>
                                    <option value="2" selected><?php _e( '2 levels deep', 'ai-site-importer' ); ?></option>
                                    <option value="3"><?php _e( '3 levels deep', 'ai-site-importer' ); ?></option>
                                </select>
                            </div>
                            </details>
                            <button type="button" class="submit-btn" id="ai-site-discover-btn">
                                <span class="btn-text"><?php _e( 'Find Pages', 'ai-site-importer' ); ?></span>
                                <span class="loader-spinner" style="display: none;"></span>
                            </button>
                        </div>
                        <div id="ai-site-step2" style="display: none;">
                            <p class="ais-import-note">
                                <strong id="ai-site-found-count"></strong>
                                <span id="ai-site-truncated-note" style="display: none;"><?php _e( '(stopped at the limit - the site has more pages)', 'ai-site-importer' ); ?></span>
                            </p>
                            <label class="ai-site-select-all">
                                <input type="checkbox" id="ai-site-select-all" checked />
                                <?php _e( 'Select all', 'ai-site-importer' ); ?>
                            </label>
                            <div id="ai-site-page-list" class="ai-site-page-list"></div>
                            <div class="ais-import-fields">
                                <select id="ai-site-status" aria-label="Page status">
                                    <option value="draft"><?php _e( 'Save as Draft', 'ai-site-importer' ); ?></option>
                                    <option value="publish"><?php _e( 'Publish immediately', 'ai-site-importer' ); ?></option>
                                </select>
                                <button type="button" class="submit-btn" id="ai-site-import-btn">
                                    <span class="btn-text"><?php _e( 'Import Selected', 'ai-site-importer' ); ?></span>
                                    <span class="loader-spinner" style="display: none;"></span>
                                </button>
                            </div>
                            <label class="ais-import-check">
                                <input type="checkbox" id="ai-site-media" checked />
                                <?php _e( 'Keep everything here: pictures, videos, fonts and styles (recommended)', 'ai-site-importer' ); ?>
                            </label>
                            <div id="ai-site-progress" style="display: none;">
                                <div class="ai-site-progress-bar"><div class="ai-site-progress-fill" id="ai-site-progress-fill"></div></div>
                                <div id="ai-site-progress-text" class="ais-import-note"></div>
                                <div id="ai-site-log" class="ai-site-log"></div>
                            </div>
                        </div>
                        <div class="ais-import-result" id="ai-site-result" style="display: none;"></div>
                    </div>

                        </div>
                    <?php if ( $clone ) : ?>
                    </div>
                    <?php else : ?>
                    </details>
                    <?php endif; ?>

                    <?php if ( ! $clone ) : ?>
                    <div class="importer-card card-history ais-c-history" id="sm-import-history">
                        <div class="card-header">
                            <h2><?php _e( 'Import History', 'ai-site-importer' ); ?></h2>
                            <span class="counter-badge"><?php echo count( $history ); ?></span>
                        </div>
                            <?php if ( ! $history ) : ?>
                                <p class="ais-import-note">No imports yet. Imported websites and their pages will appear here.</p>
                            <?php endif; ?>
                            <div class="history-list">
                                <?php foreach ( $history as $site_id => $data ) :
                                    $data['pages'] = (array) ( $data['pages'] ?? array() );
                                    $name = $data['source_name'] ?? preg_replace( '/-[a-f0-9]{13}$/i', '', (string) ( $data['folder_name'] ?? '' ) );
                                    ?>
                                    <div class="history-item" id="import-row-<?php echo esc_attr( $site_id ); ?>">
                                        <div class="item-meta">
                                            <div class="title-row">
                                                <h3><?php echo esc_html( $name ?: 'Website import' ); ?></h3>
                                                <?php if ( ( $data['package_type'] ?? '' ) === 'migration' ) : ?><span class="home-badge">WordPress</span><?php endif; ?>
                                                <?php if ( ! empty( $data['homepage_set'] ) ) : ?>
                                                    <span class="home-badge"><?php _e( 'Homepage', 'ai-site-importer' ); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="details-row">
                                                <span>
                                                    <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                                    <?php echo esc_html( ! empty( $data['import_date'] ) ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $data['import_date'] ) : '' ); ?>
                                                </span>
                                                <span>
                                                    <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                                                    <?php echo sprintf( _n( '%s page', '%s pages', count( $data['pages'] ), 'ai-site-importer' ), count( $data['pages'] ) ); ?>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="item-actions">
                                            <?php
                                            $all_responsive = true;
                                            foreach ( $data['pages'] as $pid => $ptitle ) {
                                                if ( ! ai_site_importer_is_page_responsive( $pid ) ) {
                                                    $all_responsive = false;
                                                    break;
                                                }
                                            }
                                            ?>
                                            <button class="responsive-btn<?php echo $all_responsive && ! empty( $data['pages'] ) ? ' active' : ''; ?>" data-session="<?php echo esc_attr( $site_id ); ?>" data-page-ids="<?php echo esc_attr( wp_json_encode( array_keys( $data['pages'] ) ) ); ?>" title="<?php esc_attr_e( 'Toggle Responsive for All Pages', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                                            </button>
                                            <button class="expand-btn" title="<?php esc_attr_e( 'View imported pages', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                            </button>
                                            <button class="delete-btn btn-trash" data-id="<?php echo esc_attr( $site_id ); ?>" title="<?php esc_attr_e( 'Delete import', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                                            </button>
                                        </div>
                                        <div class="item-pages-list" style="display: none;">
                                            <ul>
                                                <?php foreach ( $data['pages'] as $page_id => $title ) : ?>
                                                    <?php $is_responsive = ai_site_importer_is_page_responsive( $page_id ); ?>
                                                    <li>
                                                        <span class="page-title"><?php echo esc_html( $title ); ?></span>
                                                        <div class="links">
                                                            <button class="responsive-toggle-single" data-page-id="<?php echo esc_attr( $page_id ); ?>" data-enabled="<?php echo $is_responsive ? '1' : '0'; ?>" style="background: none; border: none; cursor: pointer; padding: 0; font-weight: 600; font-size: 13px; font-family: inherit;">
                                                                <span style="color: <?php echo $is_responsive ? '#10b981' : '#64748b'; ?>;"><?php echo $is_responsive ? '✓ Responsive' : '📱 Responsive'; ?></span>
                                                            </button>
                                                            <span class="sep">|</span>
                                                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $page_id ) ); ?>" style="color: #10b981; font-weight: 600;"><?php _e( 'Visual Edit', 'ai-site-importer' ); ?></a>
                                                            <span class="sep">|</span>
                                                            <a href="<?php echo esc_url( get_edit_post_link( $page_id ) ); ?>" target="_blank"><?php _e( 'Edit (WP)', 'ai-site-importer' ); ?></a>
                                                            <span class="sep">|</span>
                                                            <a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank"><?php _e( 'View', 'ai-site-importer' ); ?></a>
                                                        </div>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                    </div>
                    <?php endif; ?>
            </div>
        <?php
    }

    private function card_media_check() {
        ?>
            <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
                <div class="card-header">
                    <h2><?php _e( 'Media Check', 'ai-site-importer' ); ?></h2>
                    <span class="badge"><?php _e( 'Images, videos & Media Library', 'ai-site-importer' ); ?></span>
                </div>
                <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 16px;">
                    <?php _e( 'Scans a page for every image and video and tells you exactly why any of them fail - whether the file was missing from the ZIP, points at your own computer, or loads from another site.', 'ai-site-importer' ); ?>
                </p>
                <?php
                $media_check_targets = get_posts( array(
                    'post_type'      => array( 'page', 'post' ),
                    'posts_per_page' => 200,
                    'post_status'    => array( 'publish', 'draft', 'private' ),
                    'meta_key'       => '_ai_site_importer_page',
                    'meta_value'     => '1',
                    'orderby'        => 'title',
                    'order'          => 'ASC',
                ) );
                ?>
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <select id="media-check-page" style="flex:1; min-width:240px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                        <?php foreach ( $media_check_targets as $sp ) : ?>
                            <option value="<?php echo esc_attr( $sp->ID ); ?>"><?php echo esc_html( $sp->post_title ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="media-check-btn" class="submit-btn" style="max-width:160px; padding:10px 18px;">
                        <span class="btn-text"><?php _e( 'Scan Page', 'ai-site-importer' ); ?></span>
                    </button>
                    <button type="button" id="media-fix-btn" class="submit-btn" style="max-width:180px; padding:10px 18px; background:#111827;">
                        <span class="btn-text"><?php _e( 'Fix Media', 'ai-site-importer' ); ?></span>
                    </button>
                </div>
                <p style="font-size:12px; color:#6b7280; margin:12px 0 0;">
                    <?php _e( '<strong>Fix Media</strong> reconnects every broken image or video to the real file, then puts <em>all</em> the media from that import into the Media Library - carrying the alt text and title each file has in the page. Files are registered where they already sit, so nothing is duplicated and no working URL changes. Safe to run more than once.', 'ai-site-importer' ); ?>
                </p>
                <div id="media-check-results" style="margin-top:16px;"></div>
            </div>
        <?php
    }

    private function card_repair_icons() {
        ?>
            <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
                <div class="card-header">
                    <h2><?php _e( 'Repair Icon Codes', 'ai-site-importer' ); ?></h2>
                    <span class="badge"><?php _e( 'Ticks, arrows, icon fonts', 'ai-site-importer' ); ?></span>
                </div>
                <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 16px;">
                    <?php _e( 'If an icon shows up as a number - a tick appearing as <code>2713</code>, for instance - its CSS code lost a backslash on the way into the database. This puts it back on every imported page. Safe to run more than once; it only touches values that are clearly icon codes, never real words.', 'ai-site-importer' ); ?>
                </p>
                <button type="button" id="repair-icons-btn" class="submit-btn" style="max-width:220px; padding:10px 18px;">
                    <span class="btn-text"><?php _e( 'Repair All Pages', 'ai-site-importer' ); ?></span>
                </button>
                <div id="repair-icons-results" style="margin-top:16px;"></div>
            </div>
        <?php
    }

    private function card_parts() {
            // Its own list. This card and Media Check once lived in the same
            // method and shared one query; splitting them left this dropdown
            // looping over a variable that no longer existed, so it came out
            // empty and there was nothing to rebuild the header from.
            $media_check_targets = $this->imported_page_list( 200 );
            $parts_state  = class_exists( 'AI_Site_Importer_Parts' ) ? AI_Site_Importer_Parts::get_all() : array();
            $parts_on     = class_exists( 'AI_Site_Importer_Parts' )
                && ( AI_Site_Importer_Parts::is_active( 'header' ) || AI_Site_Importer_Parts::is_active( 'footer' ) );
            $parts_linked = $parts_on ? AI_Site_Importer_Parts::linked_count() : 0;
        ?>
            <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
                <div class="card-header">
                    <h2><?php _e( 'Global Header &amp; Footer', 'ai-site-importer' ); ?></h2>
                    <span class="badge"><?php echo $parts_on ? esc_html__( 'Active', 'ai-site-importer' ) : esc_html__( 'Not set up', 'ai-site-importer' ); ?></span>
                </div>

                <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 16px;">
                    <?php _e( 'An imported site carries its own copy of the header and footer inside every page, so a phone number or menu link has to be changed on each one. Turn them into one shared copy instead: edit the header on any page in the visual editor and every page updates.', 'ai-site-importer' ); ?>
                </p>

                <?php if ( $parts_on ) : ?>
                    <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:14px 16px; margin-bottom:18px;">
                        <p style="margin:0; font-size:13px; color:#166534;">
                            <strong><?php _e( 'Shared parts are live.', 'ai-site-importer' ); ?></strong>
                            <?php
                            $active_names = array();
                            foreach ( array( 'header', 'footer' ) as $which ) {
                                if ( AI_Site_Importer_Parts::is_active( $which ) ) {
                                    $active_names[] = $which;
                                }
                            }
                            printf(
                                /* translators: 1: header and/or footer, 2: number of pages */
                                esc_html__( 'The global %1$s is used by %2$d pages. Edit it on any page and the change applies everywhere.', 'ai-site-importer' ),
                                esc_html( implode( ' & ', $active_names ) ),
                                (int) $parts_linked
                            );
                            ?>
                        </p>
                    </div>
                <?php endif; ?>

                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <select id="parts-source-page" style="flex:1; min-width:240px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                        <?php foreach ( $media_check_targets as $sp ) : ?>
                            <option value="<?php echo esc_attr( $sp->ID ); ?>"><?php echo esc_html( $sp->post_title ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="parts-build-btn" class="submit-btn" style="max-width:230px; padding:10px 18px;">
                        <span class="btn-text"><?php echo $parts_on ? esc_html__( 'Rebuild From This Page', 'ai-site-importer' ) : esc_html__( 'Create Global Parts', 'ai-site-importer' ); ?></span>
                    </button>
                </div>

                <div style="display:flex; gap:18px; align-items:center; flex-wrap:wrap; margin-top:12px; font-size:13px; color:#374151;">
                    <label style="display:flex; align-items:center; gap:7px; cursor:pointer;">
                        <input type="checkbox" id="parts-want-header" checked />
                        <?php _e( 'Header', 'ai-site-importer' ); ?>
                    </label>
                    <label style="display:flex; align-items:center; gap:7px; cursor:pointer;">
                        <input type="checkbox" id="parts-want-footer" checked />
                        <?php _e( 'Footer', 'ai-site-importer' ); ?>
                    </label>
                    <?php if ( $parts_on ) : ?>
                        <button type="button" id="parts-detach-btn" style="background:none; border:none; color:#b45309; text-decoration:underline; cursor:pointer; padding:0; font-size:13px;">
                            <?php _e( 'Switch off &amp; give every page its own copy back', 'ai-site-importer' ); ?>
                        </button>
                    <?php endif; ?>
                </div>

                <p style="font-size:12px; color:#6b7280; margin:14px 0 0;">
                    <?php _e( 'The page you choose supplies the markup. Every other imported page then has its own header and footer replaced with a placeholder. A page where nothing matching is found is left exactly as it is, and switching off writes a real copy back into each page first - nothing is ever lost.', 'ai-site-importer' ); ?>
                </p>

                <div id="parts-results" style="margin-top:16px;"></div>

                <?php
                // v6.5.1: repairs for isolated sessions and bad adoptions.
                $parts_issues = class_exists( 'AI_Site_Importer_Parts' ) ? AI_Site_Importer_Parts::diagnostics() : array();
                $has_previous = class_exists( 'AI_Site_Importer_Parts' ) && AI_Site_Importer_Parts::has_previous();
                ?>
                <div style="margin-top:22px; padding-top:18px; border-top:1px solid #e5e7eb;">
                    <h3 style="font-size:13px; font-weight:700; color:#111827; margin:0 0 8px;"><?php _e( 'Repairs', 'ai-site-importer' ); ?></h3>
                    <?php if ( empty( $parts_issues ) ) : ?>
                        <p style="font-size:12px; color:#059669; margin:0 0 12px;"><?php _e( 'No problems found with the shared header/footer linkage.', 'ai-site-importer' ); ?></p>
                    <?php else : ?>
                        <ul style="font-size:12px; color:#92400e; margin:0 0 12px 18px; line-height:1.7; list-style:disc;">
                            <?php foreach ( $parts_issues as $issue ) : ?>
                                <li><?php echo esc_html( $issue ); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <button type="button" id="parts-repair-sessions-btn" class="button"><?php _e( 'Link isolated pages to the site', 'ai-site-importer' ); ?></button>
                        <button type="button" id="parts-reset-linkage-btn" class="button"><?php _e( 'Reset parts linkage', 'ai-site-importer' ); ?></button>
                        <?php if ( $has_previous ) : ?>
                            <button type="button" id="parts-restore-prev-btn" class="button"><?php _e( 'Restore previous header/footer', 'ai-site-importer' ); ?></button>
                        <?php endif; ?>
                    </div>
                    <p style="font-size:12px; color:#6b7280; margin:10px 0 0; line-height:1.6;">
                        <?php _e( 'Reset drops the stored shared parts and adopts fresh ones from your pages. The removed copies are kept as a one-step undo, and if nothing can be adopted the old copies stay put - a reset never leaves pages headerless.', 'ai-site-importer' ); ?>
                    </p>
                    <div id="parts-repair-results" style="margin-top:12px;"></div>
                </div>
            </div>
        <?php
    }

    /**
     * v6.6.0: pick one of four ready-made designs for the built-in
     * Blog / Archive template.
     */
    /**
     * v6.8.0: one Blog card replacing the three scattered blog controls
     * ("Blog Templates", "Blog Article Template", "Single Post Design").
     * Two clearly-labelled subsections - listing pages vs individual posts -
     * one form, one save button.
     */
    private function card_blog() {
        if ( ! class_exists( 'AI_Site_Importer_Blog_Templates' ) ) {
            return;
        }
        $templates     = AI_Site_Importer_Blog_Templates::templates();
        $selected      = AI_Site_Importer_Blog_Templates::get_selected();
        $post_templates = class_exists( 'AI_Site_Importer_Post_Templates' ) ? AI_Site_Importer_Post_Templates::templates() : array();
        $post_selected  = class_exists( 'AI_Site_Importer_Post_Templates' ) ? AI_Site_Importer_Post_Templates::get_selected() : '';
        $at             = class_exists( 'AI_Site_Importer_Article_Template' ) ? AI_Site_Importer_Article_Template::get_settings() : array();
        $tpl_settings   = class_exists( 'AI_Site_Importer_Templates' ) ? AI_Site_Importer_Templates::get_settings() : array();
        $imported_pages = $this->imported_page_list( 500 );
        $at_enabled     = ! empty( $at['enabled'] );
        ?>
            <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
                <div class="card-header">
                    <h2><?php _e( 'Blog', 'ai-site-importer' ); ?></h2>
                    <span class="badge"><?php _e( 'Listing pages + individual posts', 'ai-site-importer' ); ?></span>
                </div>
                <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 20px;">
                    <?php _e( 'Everything your blog looks like lives here, in two parts: the <strong>listing pages</strong> (your posts page, categories, tags, authors, date archives) and the <strong>individual posts</strong> themselves. Pick a design for each below. If you ever assign one of your own imported pages instead, your own design wins over the picked design.', 'ai-site-importer' ); ?>
                </p>
                <form method="post" class="importer-form">
                    <?php wp_nonce_field( 'ai_site_blog', 'ai_site_blog_nonce' ); ?>

                    <!-- ============ PART 1: listing pages ============ -->
                    <h3 style="font-size:14px; font-weight:800; color:#111827; margin:0 0 4px;"><?php _e( 'Blog listing pages', 'ai-site-importer' ); ?></h3>
                    <p style="font-size:12px; color:#6b7280; margin:0 0 16px; line-height:1.6;">
                        <?php _e( 'The pages that list many posts at once: your posts page, categories, tags, authors and date archives. Every design below lists your real posts - only the look changes.', 'ai-site-importer' ); ?>
                    </p>
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 18px; margin-bottom: 16px;">
                        <?php foreach ( $templates as $id => $tpl ) : ?>
                            <label style="display:block; cursor:pointer; border:2px solid <?php echo $id === $selected ? '#0566d8' : '#e5e7eb'; ?>; border-radius:12px; overflow:hidden; background:#fff; transition:border-color .15s ease;">
                                <input type="radio" name="ais_blog_template" value="<?php echo esc_attr( $id ); ?>" <?php checked( $selected, $id ); ?> style="position:absolute; opacity:0; pointer-events:none;" />
                                <?php echo AI_Site_Importer_Blog_Templates::preview_html( $id ); ?>
                                <div style="padding:14px 16px; border-top:1px solid #f3f4f6;">
                                    <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                                        <span style="font-size:14px; font-weight:700; color:#111827;"><?php echo esc_html( $tpl['name'] ); ?></span>
                                        <?php if ( $id === $selected ) : ?>
                                            <span style="font-size:11px; font-weight:700; color:#fff; background:#0566d8; border-radius:999px; padding:2px 10px;"><?php _e( 'Active', 'ai-site-importer' ); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <p style="font-size:12px; color:#6b7280; line-height:1.6; margin:0;"><?php echo esc_html( $tpl['description'] ); ?></p>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div style="margin-bottom:26px;">
                        <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Or use one of my own pages for the listing instead', 'ai-site-importer' ); ?></label>
                        <select name="ais_blog_slot_archive" style="width:100%; max-width:420px; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                            <option value="0"><?php _e( '— Use the design picked above —', 'ai-site-importer' ); ?></option>
                            <?php foreach ( $imported_pages as $page ) : ?>
                                <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( (int) $tpl_settings['slot_archive'], (int) $page->ID ); ?>>
                                    <?php echo esc_html( $page->post_title ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <hr style="border:0; border-top:1px solid #f1f5f9; margin:0 0 22px;" />

                    <!-- ============ PART 2: individual posts ============ -->
                    <h3 style="font-size:14px; font-weight:800; color:#111827; margin:0 0 4px;"><?php _e( 'Individual blog posts', 'ai-site-importer' ); ?></h3>
                    <p style="font-size:12px; color:#6b7280; margin:0 0 16px; line-height:1.6;">
                        <?php _e( 'The design a single post wears when opened. Switch the article template on and every post you write uses one modern, reading-optimised design that picks up your Global Colors &amp; Fonts automatically - instead of your theme\'s own post layout.', 'ai-site-importer' ); ?>
                    </p>

                    <label class="toggle-control">
                        <input type="checkbox" name="ais_at_enabled" value="1" <?php checked( $at_enabled ); ?> />
                        <span class="control-indicator"></span>
                        <span class="control-label"><strong><?php _e( 'Use the article template for blog posts', 'ai-site-importer' ); ?></strong></span>
                    </label>

                    <div id="ais-blog-post-designs" style="<?php echo $at_enabled ? '' : 'opacity:.45; pointer-events:none;'; ?>">
                        <?php if ( ! empty( $post_templates ) ) : ?>
                        <p style="font-size:12px; font-weight:600; color:#374151; margin:14px 0 10px;"><?php _e( 'Post design', 'ai-site-importer' ); ?></p>
                        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 18px; margin-bottom: 16px;">
                            <?php foreach ( $post_templates as $id => $tpl ) : ?>
                                <label style="display:block; cursor:pointer; border:2px solid <?php echo $id === $post_selected ? '#0566d8' : '#e5e7eb'; ?>; border-radius:12px; overflow:hidden; background:#fff; transition:border-color .15s ease;">
                                    <input type="radio" name="ais_post_template" value="<?php echo esc_attr( $id ); ?>" <?php checked( $post_selected, $id ); ?> style="position:absolute; opacity:0; pointer-events:none;" />
                                    <?php echo AI_Site_Importer_Post_Templates::preview_html( $id ); ?>
                                    <div style="padding:14px 16px; border-top:1px solid #f3f4f6;">
                                        <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                                            <span style="font-size:14px; font-weight:700; color:#111827;"><?php echo esc_html( $tpl['name'] ); ?></span>
                                            <?php if ( $id === $post_selected ) : ?>
                                                <span style="font-size:11px; font-weight:700; color:#fff; background:#0566d8; border-radius:999px; padding:2px 10px;"><?php _e( 'Active', 'ai-site-importer' ); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <p style="font-size:12px; color:#6b7280; line-height:1.6; margin:0;"><?php echo esc_html( $tpl['description'] ); ?></p>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px 20px; margin-top: 6px;">
                            <label class="toggle-control">
                                <input type="checkbox" name="ais_at_reading_time" value="1" <?php checked( ! empty( $at['show_reading_time'] ) ); ?> />
                                <span class="control-indicator"></span>
                                <span class="control-label"><?php _e( 'Reading time', 'ai-site-importer' ); ?></span>
                            </label>
                            <label class="toggle-control">
                                <input type="checkbox" name="ais_at_progress" value="1" <?php checked( ! empty( $at['show_progress'] ) ); ?> />
                                <span class="control-indicator"></span>
                                <span class="control-label"><?php _e( 'Reading progress bar', 'ai-site-importer' ); ?></span>
                            </label>
                            <label class="toggle-control">
                                <input type="checkbox" name="ais_at_toc" value="1" <?php checked( ! empty( $at['show_toc'] ) ); ?> />
                                <span class="control-indicator"></span>
                                <span class="control-label"><?php _e( 'Table of contents', 'ai-site-importer' ); ?></span>
                            </label>
                            <label class="toggle-control">
                                <input type="checkbox" name="ais_at_author" value="1" <?php checked( ! empty( $at['show_author'] ) ); ?> />
                                <span class="control-indicator"></span>
                                <span class="control-label"><?php _e( 'Author box', 'ai-site-importer' ); ?></span>
                            </label>
                            <label class="toggle-control">
                                <input type="checkbox" name="ais_at_share" value="1" <?php checked( ! empty( $at['show_share'] ) ); ?> />
                                <span class="control-indicator"></span>
                                <span class="control-label"><?php _e( 'Share buttons', 'ai-site-importer' ); ?></span>
                            </label>
                            <label class="toggle-control">
                                <input type="checkbox" name="ais_at_apply_imported" value="1" <?php checked( ! empty( $at['apply_to_imported'] ) ); ?> />
                                <span class="control-indicator"></span>
                                <span class="control-label"><?php _e( 'Also apply to imported posts', 'ai-site-importer' ); ?></span>
                            </label>
                        </div>

                        <?php
                        $chrome_pages = get_posts( array(
                            'post_type'      => 'page',
                            'posts_per_page' => 100,
                            'post_status'    => 'publish',
                            'meta_key'       => '_ai_site_importer_page',
                            'meta_value'     => '1',
                            'orderby'        => 'title',
                            'order'          => 'ASC',
                        ) );
                        ?>
                        <div style="margin: 14px 0 4px;">
                            <label style="display:block; font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 6px;">
                                <?php _e( 'Wrap posts in the header &amp; footer of', 'ai-site-importer' ); ?>
                            </label>
                            <select name="ais_at_chrome_source" style="width: 100%; max-width: 420px; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 8px;">
                                <option value="0"><?php _e( '— None (clean standalone article) —', 'ai-site-importer' ); ?></option>
                                <?php foreach ( $chrome_pages as $ip ) : ?>
                                    <option value="<?php echo esc_attr( $ip->ID ); ?>" <?php selected( (int) $at['chrome_source'], (int) $ip->ID ); ?>>
                                        <?php echo esc_html( $ip->post_title ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div style="margin-top:16px;">
                        <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Or use one of my own pages for individual posts instead', 'ai-site-importer' ); ?></label>
                        <select name="ais_blog_slot_single_post" style="width:100%; max-width:420px; padding:8px 10px; border:1px solid #d1d5db; border-radius:8px;">
                            <option value="0"><?php _e( '— Use the article template above —', 'ai-site-importer' ); ?></option>
                            <?php foreach ( $imported_pages as $page ) : ?>
                                <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( (int) $tpl_settings['slot_single_post'], (int) $page->ID ); ?>>
                                    <?php echo esc_html( $page->post_title ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p style="font-size:12px; color:#6b7280; margin:6px 0 0; line-height:1.6;">
                            <?php _e( 'Leave this on the article template unless your imported site shipped its own post page (often called "blog-single-post.html"). Your own page always wins when picked.', 'ai-site-importer' ); ?>
                        </p>
                    </div>

                    <button type="submit" name="ai_site_blog_save_submit" value="1" class="submit-btn" style="max-width: 260px; margin-top: 20px;">
                        <span class="btn-text"><?php _e( 'Save blog settings', 'ai-site-importer' ); ?></span>
                    </button>
                </form>
            </div>
            <script>
            (function(){
                var toggle = document.querySelector('input[name="ais_at_enabled"]');
                var designs = document.getElementById('ais-blog-post-designs');
                if (toggle && designs) {
                    toggle.addEventListener('change', function(){
                        designs.style.opacity = toggle.checked ? '' : '.45';
                        designs.style.pointerEvents = toggle.checked ? '' : 'none';
                    });
                }
            })();
            </script>
        <?php
    }

    private function card_new_page() {
        $style_sources = $this->imported_page_list();
        ?>
            <div class="importer-card" style="position: relative; z-index: 2; margin-top: 30px;">
                <div class="card-header">
                    <h2><?php _e( 'New page', 'ai-site-importer' ); ?></h2>
                    <span class="badge"><?php _e( 'Blank or from code', 'ai-site-importer' ); ?></span>
                </div>
                <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 18px;">
                    <?php _e( 'Give the page a name and press the button. It opens as an empty page in the visual editor, where you add ready-made components from the library and edit them. Only open "I already have HTML code" below if you really have code to paste.', 'ai-site-importer' ); ?>
                </p>
                <form method="post" enctype="multipart/form-data" class="importer-form">
                    <?php wp_nonce_field( 'ai_site_create_page', 'ai_site_create_page_nonce' ); ?>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                        <div>
                            <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Page Title', 'ai-site-importer' ); ?></label>
                            <input type="text" name="ais_new_page_title" required style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;" placeholder="<?php esc_attr_e( 'About Us', 'ai-site-importer' ); ?>" />
                        </div>
                        <div>
                            <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Slug (optional)', 'ai-site-importer' ); ?></label>
                            <input type="text" name="ais_new_page_slug" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;" placeholder="about-us" />
                        </div>
                    </div>

                    <details style="margin:14px 0;border:1px solid #e2e8f0;border-radius:10px;padding:12px 16px;background:#f8fafc;">
                        <summary style="cursor:pointer;font-weight:600;color:#334155;"><?php _e( 'I already have HTML code (optional)', 'ai-site-importer' ); ?></summary>
                        <div style="margin-top:14px;">
                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Inherit styles from', 'ai-site-importer' ); ?></label>
                        <select name="ais_new_page_style_source" style="width:100%; max-width:420px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                            <option value="0"><?php _e( '— None (the pasted code brings its own CSS) —', 'ai-site-importer' ); ?></option>
                            <?php foreach ( $style_sources as $sp ) : ?>
                                <option value="<?php echo esc_attr( $sp->ID ); ?>"><?php echo esc_html( $sp->post_title ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p style="font-size:12px; color:#6b7280; margin:6px 0 0;">
                            <?php _e( 'Reuses that page\'s stylesheets so the new page matches your existing design.', 'ai-site-importer' ); ?>
                        </p>
                    </div>

                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Upload an .html file', 'ai-site-importer' ); ?></label>
                        <input type="file" name="ais_new_page_file" accept=".html,.htm" style="width:100%; max-width:420px; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px; background:#fff;" />
                        <p style="font-size:12px; color:#6b7280; margin:6px 0 0;">
                            <?php _e( 'The file wins over the box below. If the page also needs new images or stylesheets, use "Add or Replace Pages" with a ZIP instead - that puts the assets in the right folder too.', 'ai-site-importer' ); ?>
                        </p>
                    </div>

                    <div>
                        <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'HTML Code', 'ai-site-importer' ); ?></label>
                        <textarea name="ais_new_page_html" rows="12" spellcheck="false" style="width:100%; padding:12px; border:1px solid #d1d5db; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px; line-height:1.6; white-space:pre; overflow-x:auto;" placeholder="&lt;section class=&quot;hero&quot;&gt;&#10;  &lt;h1&gt;Welcome&lt;/h1&gt;&#10;&lt;/section&gt;"></textarea>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                        <div>
                            <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'CSS (optional)', 'ai-site-importer' ); ?></label>
                            <textarea name="ais_new_page_css" rows="7" spellcheck="false" style="width:100%; padding:12px; border:1px solid #d1d5db; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px; line-height:1.6; white-space:pre; overflow-x:auto;" placeholder=".hero { padding: 80px 0; }"></textarea>
                        </div>
                        <div>
                            <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'JavaScript (optional)', 'ai-site-importer' ); ?></label>
                            <textarea name="ais_new_page_js" rows="7" spellcheck="false" style="width:100%; padding:12px; border:1px solid #d1d5db; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px; line-height:1.6; white-space:pre; overflow-x:auto;" placeholder="document.querySelector('.hero').classList.add('ready');"></textarea>
                        </div>
                    </div>

                        </div>
                    </details>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                        <div>
                            <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Create it as', 'ai-site-importer' ); ?></label>
                            <select name="ais_new_page_type" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                                <option value="page"><?php _e( 'A Page', 'ai-site-importer' ); ?></option>
                                <option value="post"><?php _e( 'A blog Post', 'ai-site-importer' ); ?></option>
                                <option value="popup"><?php _e( 'A popup', 'ai-site-importer' ); ?></option>
                            </select>
                        </div>
                        <?php if ( class_exists( 'AI_Site_Importer_Templates' ) ) : ?>
                        <div>
                            <label style="display:block; font-size:13px; font-weight:600; color:#374151; margin-bottom:6px;"><?php _e( 'Use it as a template', 'ai-site-importer' ); ?></label>
                            <select name="ais_new_page_slot" style="width:100%; padding:9px 11px; border:1px solid #d1d5db; border-radius:8px;">
                                <option value=""><?php _e( '— Just a normal page —', 'ai-site-importer' ); ?></option>
                                <?php foreach ( AI_Site_Importer_Templates::slots() as $slot_key => $slot ) : ?>
                                    <option value="<?php echo esc_attr( $slot_key ); ?>"><?php echo esc_html( $slot['label'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if ( class_exists( 'AI_Site_Importer_Chrome' ) && 'on' !== AI_Site_Importer_Chrome::mode() ) : ?>
                        <p style="margin:0 0 14px;"><label><input type="checkbox" name="ais_new_page_frame" value="1" checked> <?php _e( 'Add a header and footer to the new page', 'ai-site-importer' ); ?></label></p>
                    <?php endif; ?>
                    <button type="submit" name="ai_site_create_page_submit" value="1" class="submit-btn" style="max-width:320px;">
                        <span class="btn-text"><?php _e( 'Create page and open the editor', 'ai-site-importer' ); ?></span>
                    </button>
                </form>
            </div>
        <?php
    }


    /* ==========================================================================
       SCREENS
       ========================================================================== */

    private function card_sitemirror_migration_protection() {
        $migration = get_option( 'aizone_sitemirror_last_migration_map', array() );
        if ( empty( $migration['routes'] ) || ! is_array( $migration['routes'] ) ) return;
        $redirect_count = ! empty( $migration['redirects'] ) && is_array( $migration['redirects'] ) ? count( $migration['redirects'] ) : 0;
        $ai_index = get_option( 'aizone_sitemirror_ai_index', array() );
        $ai_count = ! empty( $ai_index['pages'] ) && is_array( $ai_index['pages'] ) ? count( $ai_index['pages'] ) : 0;
        ?>
        <div class="importer-card" style="margin-top:20px;">
            <div class="card-header"><h2><?php esc_html_e( 'Migration protection', 'ai-site-importer' ); ?></h2><span class="badge"><?php esc_html_e( 'Active', 'ai-site-importer' ); ?></span></div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;">
                <div style="padding:14px;border:1px solid #e2e8f0;border-radius:10px;"><strong style="display:block;font-size:20px;"><?php echo esc_html( count( $migration['routes'] ) ); ?></strong><span style="color:#64748b;"><?php esc_html_e( 'migrated routes tracked', 'ai-site-importer' ); ?></span></div>
                <div style="padding:14px;border:1px solid #e2e8f0;border-radius:10px;"><strong style="display:block;font-size:20px;"><?php echo esc_html( $redirect_count ); ?></strong><span style="color:#64748b;"><?php esc_html_e( '301 fallback redirects', 'ai-site-importer' ); ?></span></div>
                <div style="padding:14px;border:1px solid #e2e8f0;border-radius:10px;"><strong style="display:block;font-size:20px;"><?php echo esc_html( $ai_count ); ?></strong><span style="color:#64748b;"><?php esc_html_e( 'AI-readable page records', 'ai-site-importer' ); ?></span></div>
            </div>
            <p style="margin:14px 0 0;color:#64748b;">
                <?php esc_html_e( 'New WordPress permalinks are canonical. If an old route cannot be recreated exactly, SiteMirror redirects the old path to the imported page instead of leaving a 404.', 'ai-site-importer' ); ?>
                <a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open AI-readable index', 'ai-site-importer' ); ?></a>
            </p>
        </div>
        <?php
    }

    public function render_admin_page() {
        \SiteMirrorWP\Plugin::screen(true);
    }

    public function render_clone_screen() {
        $this->screen_open( __( 'Copy a Website', 'ai-site-importer' ) );
        $this->card_import( true );
        $this->screen_close();
    }

    public function render_build_screen() {
        $this->screen_open( __( 'Look at a design first. Nothing changes until you press Apply.', 'ai-site-importer' ), __( 'Designs & Pages', 'ai-site-importer' ), 'design' );
        AI_Site_Importer_Preview::window();
        AI_Site_Importer_Preview::back_card();
        AI_Site_Importer_Store::card();
        AI_Site_Importer_Builder::render();
        $this->screen_close();
    }

    public function render_import_screen() {
        $this->screen_open( __( 'Import a website', 'ai-site-importer' ) );
        $this->card_import();
        $this->screen_close();
    }

    public function render_pages_screen() {
        $this->screen_open( __( 'Add a single page, replace one that is already live, or build one from code.', 'ai-site-importer' ), __( 'Add Page', 'ai-site-importer' ) );
        $this->render_add_pages_card();
        $this->card_new_page();
        $this->card_shortcodes();
        $this->screen_close();
    }

    public function render_templates_screen() {
        // v6.8.0 order: site-wide template slots first, then the unified Blog
        // card (listing + posts), then shared header/footer, with diagnostics
        // last - it is a support tool, not a daily setting.
        $this->screen_open( __( 'What visitors see when a page has no design of its own: page not found, search, blog, coming soon.', 'ai-site-importer' ), __( 'Templates', 'ai-site-importer' ) );
        $this->render_templates_card( $this->imported_page_list() );
        if ( AI_Site_Importer_Shop::on() ) {
            AI_Site_Importer_Shop::card();
        }
        $this->card_blog();
        $this->card_parts();
        // This one builds a whole page to look at it. That page must not use up the scripts of this screen.
        $keep = array( wp_scripts(), wp_styles() );
        $GLOBALS['wp_scripts'] = clone $keep[0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
        $GLOBALS['wp_styles']  = clone $keep[1]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
        $this->card_template_diagnostics();
        list( $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] ) = $keep; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
        $this->screen_close();
    }

    public function render_popups_screen() {
        $this->screen_open( __( 'Popups and modals built from your own designs, with full control over when they appear.', 'ai-site-importer' ), __( 'Popups', 'ai-site-importer' ) );
        $this->render_popups_card( $this->imported_page_list() );
        $this->screen_close();
    }

    public function render_tools_screen() {
        $this->screen_open( __( 'Things you need now and then. Press a line to open it.', 'ai-site-importer' ), __( 'More Tools', 'ai-site-importer' ) );
        ?>
        <div class="importer-card is-open" style="margin-bottom:20px;">
            <div class="card-header"><h2><?php esc_html_e( 'More screens', 'ai-site-importer' ); ?></h2></div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;">
                <?php
                $advanced_links = array(
                    'ai-site-editor'    => __( 'Edit Pages', 'ai-site-importer' ),
                    'ai-site-pages'     => __( 'Add / Replace Page', 'ai-site-importer' ),
                    'ai-site-menus'     => __( 'Menus', 'ai-site-importer' ),
                    'ai-site-templates' => __( 'Templates', 'ai-site-importer' ),
                    'ai-site-popups'    => __( 'Popups', 'ai-site-importer' ),
                    'ai-site-guide'     => __( 'Getting Started', 'ai-site-importer' ),
                );
                foreach ( $advanced_links as $slug => $label ) : ?>
                    <a class="button" style="height:auto;padding:12px 14px;text-align:center;" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        AI_Site_Importer_Trouble::card();
        AI_Site_Importer_Access::card();
        $this->card_status_overview();
        $this->card_sitemirror_migration_protection();
        $this->card_cache();
        $this->card_repair_asset_links();
        $this->card_media_check();
        $this->card_repair_icons();
        AI_Site_Importer_Erase::card();
        $this->screen_close();
    }

    /**
     * Re-importing a site leaves the shared header pointing into a folder
     * that no longer exists, which shows up as a missing logo on every
     * single page - so this is the first thing the Tools screen offers.
     */
    public function handle_cache_settings() {
        if ( ! isset( $_POST['ais_cache_submit'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_POST['ais_cache_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ais_cache_nonce'] ) ), 'ais_cache_settings' ) ) {
            return;
        }
        if ( ! class_exists( 'AI_Site_Importer_Cache' ) ) {
            return;
        }

        AI_Site_Importer_Cache::save_settings( array(
            'auto_purge'       => isset( $_POST['ais_cache_auto'] ),
            'cloudflare_zone'  => isset( $_POST['ais_cf_zone'] ) ? wp_unslash( $_POST['ais_cf_zone'] ) : '',
            'cloudflare_token' => isset( $_POST['ais_cf_token'] ) ? wp_unslash( $_POST['ais_cf_token'] ) : '',
        ) );

        $this->set_admin_notice( 'success', __( 'Cache settings saved.', 'ai-site-importer' ) );
    }

    /**
     * Clearing caches, and the Cloudflare credentials needed to reach past
     * the server.
     *
     * An import changes every page at once. Three layers are then serving the
     * old one - the host's, the caching plugin's and the CDN's - and until all
     * three let go, the new site is invisible no matter how many times it is
     * re-imported.
     */
    private function card_cache() {
        if ( ! class_exists( 'AI_Site_Importer_Cache' ) ) {
            return;
        }

        $settings = AI_Site_Importer_Cache::get_settings();
        ?>
        <div class="importer-card" style="position: relative; z-index: 2;">
            <div class="card-header">
                <h2><?php _e( 'Caches', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Server, plugin and CDN', 'ai-site-importer' ); ?></span>
            </div>

            <div class="ais-hint">
                <span class="ais-hint-icon">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path></svg>
                </span>
                <span>
                    <?php _e( '<strong>Just imported and the old site is still showing?</strong> That is a cache, not the import. The plugin now clears them for you every time it changes something, and this button does it on demand.', 'ai-site-importer' ); ?>
                </span>
            </div>

            <button type="button" id="ais-cache-purge-btn" class="submit-btn" style="max-width:240px; padding:11px 18px;">
                <span class="btn-text"><?php _e( 'Clear All Caches Now', 'ai-site-importer' ); ?></span>
            </button>
            <p id="ais-cache-result" style="font-size:13px; margin:12px 0 0;"></p>

            <form method="post" class="importer-form" style="margin-top:24px; padding-top:22px; border-top:1px solid #eef2f7;">
                <?php wp_nonce_field( 'ais_cache_settings', 'ais_cache_nonce' ); ?>

                <label class="toggle-control">
                    <input type="checkbox" name="ais_cache_auto" value="1" <?php checked( ! empty( $settings['auto_purge'] ) ); ?> />
                    <span class="control-indicator"></span>
                    <span class="control-label">
                        <strong><?php _e( 'Clear caches automatically', 'ai-site-importer' ); ?></strong>
                        <span style="display:block; color:#6b7280; font-size:12px;"><?php _e( 'After every import, page save and SEO change.', 'ai-site-importer' ); ?></span>
                    </span>
                </label>

                <p style="font-size:13px; font-weight:700; color:#0f172a; margin:18px 0 4px;"><?php _e( 'Cloudflare', 'ai-site-importer' ); ?></p>
                <p style="font-size:12px; color:#6b7280; line-height:1.7; margin:0 0 12px;">
                    <?php _e( 'Cloudflare caches your pages before they ever reach your server, so clearing the server alone leaves the old site being served at the edge. Add a token and the plugin purges it too. In Cloudflare: <strong>My Profile → API Tokens → Create Token → Zone / Cache Purge</strong>. The Zone ID is on your domain\'s Overview page.', 'ai-site-importer' ); ?>
                </p>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                    <div>
                        <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'Zone ID', 'ai-site-importer' ); ?></label>
                        <input type="text" name="ais_cf_zone" value="<?php echo esc_attr( $settings['cloudflare_zone'] ); ?>" placeholder="0123456789abcdef0123456789abcdef" style="width:100%; padding:9px 11px; border:1px solid #d8dee9; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px;" />
                    </div>
                    <div>
                        <label style="display:block; font-size:12px; font-weight:600; color:#374151; margin-bottom:5px;"><?php _e( 'API token', 'ai-site-importer' ); ?></label>
                        <input type="password" name="ais_cf_token" value="<?php echo esc_attr( $settings['cloudflare_token'] ); ?>" autocomplete="new-password" style="width:100%; padding:9px 11px; border:1px solid #d8dee9; border-radius:8px; font-family:Consolas,Monaco,monospace; font-size:12px;" />
                    </div>
                </div>

                <button type="submit" name="ais_cache_submit" value="1" class="submit-btn" style="max-width:220px;">
                    <span class="btn-text"><?php _e( 'Save Cache Settings', 'ai-site-importer' ); ?></span>
                </button>
            </form>
        </div>
        <?php
    }

    private function card_repair_asset_links() {
        $dead = $this->count_dead_asset_links();
        ?>
        <div class="importer-card" style="position: relative; z-index: 2;">
            <div class="card-header">
                <h2><?php _e( 'Repair Broken Asset Links', 'ai-site-importer' ); ?></h2>
                <span class="badge"><?php _e( 'Missing logo, images, stylesheets', 'ai-site-importer' ); ?></span>
            </div>
            <p style="font-size: 13px; color: #6b7280; line-height: 1.7; margin: 0 0 16px;">
                <?php _e( 'Importing a site again puts its files in a new folder and removes the old one. Anything stored outside a page - your shared header and footer above all - keeps naming the folder that has gone, and its images stop loading site-wide. This finds every such link and repoints it at the file that is actually there.', 'ai-site-importer' ); ?>
            </p>

            <?php if ( $dead ) : ?>
                <p style="font-size:13px; color:#991b1b; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:12px 14px; margin:0 0 14px;">
                    <?php
                    printf(
                        /* translators: %d: number of links */
                        esc_html( _n( '%d link in your shared header or footer points at a file that is not there.', '%d links in your shared header or footer point at files that are not there.', $dead, 'ai-site-importer' ) ),
                        (int) $dead
                    );
                    ?>
                </p>
            <?php endif; ?>

            <form method="post">
                <?php wp_nonce_field( 'ais_repair_assets', 'ais_repair_assets_nonce' ); ?>
                <button type="submit" name="ais_repair_assets_submit" value="1" class="submit-btn" style="max-width:260px; padding:10px 18px;">
                    <span class="btn-text"><?php _e( 'Repair Asset Links', 'ai-site-importer' ); ?></span>
                </button>
            </form>
        </div>
        <?php
    }


    public function render_editor_page() {
        if ( ! AI_Site_Importer_Access::any() ) {
            wp_die( __( 'You do not have permission to access this page.', 'ai-site-importer' ) );
        }
        $post_id = isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0;
        if ( ! $post_id || ! in_array( get_post_type( $post_id ), array( 'page', 'post' ), true ) ) {
            $this->render_editor_picker();
            return;
        }
        // v6.5.1: the visual editor only understands imported pages. Opening
        // an ordinary WordPress page used to load a dead editor and hang on
        // Save with no message - refuse early, say why, and offer the way
        // forward instead.
        if ( ! get_post_meta( $post_id, '_ai_site_importer_page', true ) ) {
            $this->render_editor_unsupported_page( $post_id );
            return;
        }
        $post = get_post( $post_id );
        $editor_pages = get_posts( array(
            'post_type'      => array( 'page', 'post' ),
            'posts_per_page' => 500,
            'post_status'    => array( 'publish', 'draft', 'private' ),
            'orderby'        => 'title',
            'order'          => 'ASC',
            'meta_key'       => '_ai_site_importer_page',
            'meta_value'     => '1',
        ) );
        if ( AI_Site_Importer_Access::content_only() ) {
            AI_Site_Importer_Access::render_words( $post_id, $editor_pages );
            return;
        }
        $edit_url = add_query_arg( 'ai_site_edit_mode', '1', get_permalink( $post_id ) );
        $safe     = isset( $_GET['safe'] ) ? (string) (int) $_GET['safe'] : '';
        // A configured site animates itself; with scripts running, a save would keep
        // their temporary changes. Its pages read fine without them.
        if ( '' === $safe && class_exists( 'AI_Site_Importer_Auto_SEO' ) && AI_Site_Importer_Auto_SEO::managed( (int) $post_id ) ) {
            $safe = '1';
        }
        ?>
        <div class="ai-editor-container is-simple-mode" data-editor-mode="simple">
            <?php if ( $live_note = AI_Site_Importer_Living::notice( (int) $post_id ) ) : ?>
                <div role="status" style="position:fixed;left:50%;bottom:22px;transform:translateX(-50%);z-index:100000;display:flex;gap:16px;align-items:center;max-width:640px;padding:14px 18px;border-radius:14px;background:#14213d;color:#fff;font-size:14px;line-height:1.45;box-shadow:0 12px 34px #0f172a55"><span><?php echo esc_html( $live_note ); ?></span><button type="button" class="button" onclick="this.parentNode.remove()"><?php esc_html_e( 'OK', 'ai-site-importer' ); ?></button></div>
            <?php endif; ?>
            <header class="ai-editor-header">
                <div class="header-left">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-importer' ) ); ?>" class="back-btn">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <?php _e( 'Dashboard', 'ai-site-importer' ); ?>
                    </a>
                    <div class="page-info">
                        <label class="screen-reader-text" for="editor-page-switcher"><?php esc_html_e( 'Switch page', 'ai-site-importer' ); ?></label>
                        <select id="editor-page-switcher" class="editor-page-switcher" title="<?php esc_attr_e( 'Switch page without leaving the editor', 'ai-site-importer' ); ?>">
                            <?php foreach ( $editor_pages as $editor_page ) : ?>
                                <?php
                                $editor_page_kind = get_post_meta( $editor_page->ID, '_ais_popup', true ) ? __( 'Popup', 'ai-site-importer' ) : ( 'post' === $editor_page->post_type ? __( 'Post', 'ai-site-importer' ) : '' );
                                $editor_page_label = $editor_page->post_title . ( $editor_page_kind ? ' · ' . $editor_page_kind : '' );
                                ?>
                                <option value="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $editor_page->ID ) ); ?>" <?php selected( $editor_page->ID, $post_id ); ?>><?php echo esc_html( $editor_page_label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span><?php echo esc_html( get_permalink( $post_id ) ); ?></span>
                    </div>
                </div>
                <div class="header-center">
                    <!-- v6.9.0: device preview lives in the top bar now (the standard
                         spot), freeing the sidebar for the panels. -->
                    <div class="device-switcher-bar">
                        <button class="view-btn active" data-view="desktop" title="<?php esc_attr_e( 'Desktop', 'ai-site-importer' ); ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                            <span><?php _e( 'Desktop', 'ai-site-importer' ); ?></span>
                        </button>
                        <button class="view-btn" data-view="tablet" title="<?php esc_attr_e( 'Tablet', 'ai-site-importer' ); ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
                            <span><?php _e( 'Tablet', 'ai-site-importer' ); ?></span>
                        </button>
                        <button class="view-btn" data-view="mobile" title="<?php esc_attr_e( 'Mobile', 'ai-site-importer' ); ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="19" x2="12.01" y2="19"></line></svg>
                            <span><?php _e( 'Mobile', 'ai-site-importer' ); ?></span>
                        </button>
                    </div>
                </div>
                <div class="header-right">
                    <button id="undo-btn" class="header-icon-btn icon-only" disabled title="<?php esc_attr_e( 'Undo (Ctrl+Z)', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v6h6"></path><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"></path></svg>
                    </button>
                    <button id="redo-btn" class="header-icon-btn icon-only" disabled title="<?php esc_attr_e( 'Redo (Ctrl+Shift+Z)', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 7v6h-6"></path><path d="M3 17a9 9 0 0 1 9-9 9 9 0 0 1 6 2.3L21 13"></path></svg>
                    </button>
                    <!-- v6.7.0: persistent version history. -->
                    <button id="history-btn" class="header-icon-btn ais-pro-only" title="<?php esc_attr_e( 'Version history - every save is snapshotted, restore any version', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        <span><?php _e( 'History', 'ai-site-importer' ); ?></span>
                    </button>
                    <button id="preview-mode-btn" class="header-icon-btn" title="<?php esc_attr_e( 'Test mode - click accordions, tabs and links right here, without editing', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                        <span><?php _e( 'Test Mode', 'ai-site-importer' ); ?></span>
                    </button>
                    <button id="navigator-toggle-btn" class="header-icon-btn ais-pro-only" title="<?php esc_attr_e( 'Navigator (page structure)', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                        <span><?php _e( 'Navigator', 'ai-site-importer' ); ?></span>
                    </button>
                    <button id="spotlight-btn" class="header-icon-btn icon-only ais-pro-only" title="<?php esc_attr_e( 'Spotlight mode - dim everything except the selected element', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M19.1 4.9L17 7M7 17l-2.1 2.1"></path></svg>
                    </button>
                    <a href="<?php echo esc_url( AI_Site_Importer_SEO::native_editor_url( $post_id ) ); ?>" target="_blank" rel="noopener" class="header-icon-btn ais-pro-only" title="<?php esc_attr_e( 'Open this page in WordPress\'s own editor - for revisions, SEO and anything this editor does not cover', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                        <span><?php _e( 'WP Editor', 'ai-site-importer' ); ?></span>
                    </a>
                    <a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>" target="_blank" rel="noopener noreferrer" class="header-icon-btn" title="<?php esc_attr_e( 'Open the live page in a new tab', 'ai-site-importer' ); ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        <span><?php _e( 'View Live', 'ai-site-importer' ); ?></span>
                    </a>
                    <button id="editor-shortcuts-btn" class="header-icon-btn ais-pro-only" title="<?php esc_attr_e( 'Keyboard shortcuts', 'ai-site-importer' ); ?>">
                        <span><?php _e( 'Shortcuts', 'ai-site-importer' ); ?></span>
                        <strong>?</strong>
                    </button>
                    <button id="editor-mode-toggle" class="editor-mode-toggle" type="button" aria-pressed="false" title="<?php esc_attr_e( 'Show or hide advanced editing controls', 'ai-site-importer' ); ?>">
                        <span class="mode-simple-label"><?php _e( 'Simple', 'ai-site-importer' ); ?></span>
                        <span class="mode-pro-label"><?php _e( 'Pro', 'ai-site-importer' ); ?></span>
                    </button>
                    <a id="smwp-safe" class="smwp-safe<?php echo '1' === $safe ? ' is-on' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . (int) $post_id . '&safe=' . ( '1' === $safe ? '0' : '1' ) ) ); ?>" title="<?php esc_attr_e( 'Turn the page\'s own scripts off if the editor hangs or content stays hidden', 'ai-site-importer' ); ?>"><?php echo esc_html( '1' === $safe ? __( 'Safe mode on', 'ai-site-importer' ) : __( 'Safe mode', 'ai-site-importer' ) ); ?></a>
                    <span id="editor-save-status" class="editor-save-status" aria-live="polite"><?php _e( 'Saved', 'ai-site-importer' ); ?></span>
                    <button id="save-btn" class="save-btn">
                        <span class="save-spinner"></span>
                        <span class="btn-text"><?php _e( 'Save', 'ai-site-importer' ); ?></span>
                    </button>
                </div>
            </header>
            <div class="ai-editor-main">
                <main class="ai-editor-workspace">
                    <div class="frame-container frame-mode-desktop" id="frame-container">
                        <iframe id="ai-editor-iframe" class="ai-editor-iframe" data-src="<?php echo esc_url( $edit_url ); ?>"></iframe>
                        <?php AI_Site_Importer_Canvas::loader( (int) $post_id, $safe ); ?>
                    </div>
                    <div id="navigator-panel" class="navigator-panel" style="display:none;">
                        <div class="navigator-panel-header">
                            <span><?php _e( 'Navigator', 'ai-site-importer' ); ?></span>
                            <button type="button" id="navigator-panel-close" class="navigator-panel-close" title="<?php esc_attr_e( 'Close', 'ai-site-importer' ); ?>">&times;</button>
                        </div>
                        <div class="navigator-panel-body">
                            <div id="menu-panels-section" class="menu-panels-section" style="display:none;">
                                <div class="menu-panels-head">
                                    <span><?php _e( 'Dropdowns &amp; Mega Menus', 'ai-site-importer' ); ?></span>
                                    <button type="button" id="menu-open-all-btn" class="menu-open-all"><?php _e( 'Open all', 'ai-site-importer' ); ?></button>
                                </div>
                                <p class="menu-panels-hint">
                                    <?php _e( 'These panels only appear on hover, so open one here to edit its text, links and images.', 'ai-site-importer' ); ?>
                                </p>
                                <div id="menu-panels-list"></div>
                            </div>
                            <div id="navigator-tree" class="navigator-tree"></div>
                        </div>
                    </div>
                </main>
                <aside class="ai-editor-sidebar">
                    <div class="sidebar-tabs">
                        <button class="tab-btn active" data-tab="tab-styles"><?php _e( 'Edit', 'ai-site-importer' ); ?></button>
                        <button class="tab-btn" data-tab="tab-elements"><?php _e( 'Add', 'ai-site-importer' ); ?></button>
                        <button class="tab-btn" data-tab="tab-sections"><?php _e( 'Sections', 'ai-site-importer' ); ?></button>
                        <button class="tab-btn ais-pro-only" data-tab="tab-global"><?php _e( 'Site Styles', 'ai-site-importer' ); ?></button>
                        <?php $seo_tab_name = class_exists( 'AI_Site_Importer_SEO' ) ? AI_Site_Importer_SEO::plugin_label() : ''; ?>
                        <?php if ( '' !== $seo_tab_name ) : ?>
                            <button class="tab-btn ais-pro-only" data-tab="tab-seo"><?php _e( 'SEO', 'ai-site-importer' ); ?></button>
                        <?php endif; ?>
                    </div>
                    <div class="editor-simple-hint">
                        <strong><?php _e( 'Click anything to edit it', 'ai-site-importer' ); ?></strong>
                        <span><?php _e( 'Text, images, buttons and sections can be edited directly. Switch to Pro only when you need advanced layout or SEO controls.', 'ai-site-importer' ); ?></span>
                    </div>
                    <!-- The ancestor chain of whatever is selected. A click can
                         only ever land on the deepest element under the pointer,
                         so this is how a container gets selected at all. -->
                    <nav class="ais-breadcrumbs" id="ais-breadcrumbs" aria-label="<?php esc_attr_e( 'Selected element path', 'ai-site-importer' ); ?>" style="display:none;"></nav>
                    <div class="sidebar-brand">
                        <?php echo AI_Site_Importer_Brand::svg( 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                        <span><?php _e( 'SiteMirror', 'ai-site-importer' ); ?></span>
                        <span><?php _e( 'Powered by AI Zone', 'ai-site-importer' ); ?></span>
                    </div>
                    <div class="sidebar-content">
                        <div id="tab-styles" class="tab-pane active">
                            <div id="styles-no-selection" class="no-selection-placeholder">
                                <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"></circle><path d="M12 8v4"></path><path d="M12 16h.01"></path></svg>
                                <p><?php _e( 'Select any element on the page to customize its styling.', 'ai-site-importer' ); ?></p>
                            </div>
                            <div id="styles-editor-form" style="display:none;">
                                <div class="sub-tabs">
                                    <button class="sub-tab-btn active" data-subtab="subtab-content"><?php _e( 'Content', 'ai-site-importer' ); ?></button>
                                    <button class="sub-tab-btn" data-subtab="subtab-style"><?php _e( 'Style', 'ai-site-importer' ); ?></button>
                                    <button class="sub-tab-btn ais-pro-only" data-subtab="subtab-advanced"><?php _e( 'Advanced', 'ai-site-importer' ); ?></button>
                                </div>
                                <div class="panel-section-title"><?php _e( 'Editing: ', 'ai-site-importer' ); ?><span id="styles-selected-tag" style="color:#1464ee;"></span></div>

                                <div id="subtab-content" class="sub-tab-pane active">
                                <div class="style-group collapsible" id="content-controls-group">
                                    <div class="style-group-title"><span><?php _e( 'Content', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row stacked" id="content-text-row">
                                        <label><?php _e( 'Text', 'ai-site-importer' ); ?></label>
                                        <textarea id="content-text" class="style-control" rows="3" placeholder="<?php esc_attr_e( 'Type text here...', 'ai-site-importer' ); ?>"></textarea>
                                        <p class="style-hint" id="content-text-warning" style="display:none;"><?php _e( 'This element contains other elements. Editing the text here will replace them with plain text.', 'ai-site-importer' ); ?></p>
                                    </div>
                                    <div class="style-row" id="content-heading-row" style="display:none;">
                                        <label><?php _e( 'Heading Tag', 'ai-site-importer' ); ?></label>
                                        <select id="content-heading-level" class="style-control style-select">
                                            <option value="h1">H1</option>
                                            <option value="h2">H2</option>
                                            <option value="h3">H3</option>
                                            <option value="h4">H4</option>
                                            <option value="h5">H5</option>
                                            <option value="h6">H6</option>
                                        </select>
                                    </div>
                                    <div class="style-row stacked" id="content-link-row" style="display:none;">
                                        <label><?php _e( 'Link URL', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="content-link-url" class="style-control" placeholder="https://" />
                                        <p class="style-hint"><?php _e( 'Leave empty to remove the link. The element keeps its own tag and styling.', 'ai-site-importer' ); ?></p>
                                    </div>
                                    <div class="style-row" id="content-link-target-row" style="display:none;">
                                        <label><?php _e( 'Open in New Tab', 'ai-site-importer' ); ?></label>
                                        <label class="toggle-control">
                                            <input type="checkbox" id="content-link-newtab" />
                                            <span class="control-indicator"></span>
                                        </label>
                                    </div>
                                    <div class="style-row" id="content-link-nofollow-row" style="display:none;">
                                        <label><?php _e( 'Add nofollow', 'ai-site-importer' ); ?></label>
                                        <label class="toggle-control">
                                            <input type="checkbox" id="content-link-nofollow" />
                                            <span class="control-indicator"></span>
                                        </label>
                                    </div>
                                    <div class="style-row stacked" id="content-html-row" style="display:none;">
                                        <label><?php _e( 'Custom HTML', 'ai-site-importer' ); ?></label>
                                        <textarea id="content-custom-html" class="style-control code-control" rows="8" placeholder="&lt;div&gt;Your HTML here&lt;/div&gt;"></textarea>
                                        <p class="style-hint"><?php _e( 'Paste any HTML - it is applied live and saved with the page.', 'ai-site-importer' ); ?></p>
                                    </div>
                                </div>
                                <div id="section-head" class="sm-section-head" style="display:none;">
                                    <div><small><?php _e( 'Whole section', 'ai-site-importer' ); ?></small><strong id="section-head-name"></strong></div>
                                    <div class="sm-section-head__go">
                                        <button type="button" id="section-design-btn" class="code-btn"><?php _e( 'Change design', 'ai-site-importer' ); ?></button>
                                        <button type="button" id="section-reset-btn" class="code-btn" title="<?php esc_attr_e( 'Colors, spaces and settings go back to the design. Words and pictures stay.', 'ai-site-importer' ); ?>"><?php _e( 'Reset look', 'ai-site-importer' ); ?></button>
                                    </div>
                                </div>
                                <p id="section-shared-hint" class="style-hint" style="display:none;"><?php _e( 'This is a shared section. To change its look or items on this page only, detach it under Sections.', 'ai-site-importer' ); ?></p>
                                <div class="style-group collapsible" id="section-settings-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Settings', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div id="section-settings-body" class="sm-settings"></div>
                                </div>
                                <div class="style-group collapsible" id="section-items-group" style="display:none;">
                                    <div class="style-group-title"><span id="section-items-title"><?php _e( 'Items', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div id="section-items-list" class="sc-list"></div>
                                    <button type="button" id="section-item-add" class="code-btn is-primary sc-wide"><?php _e( '+ Add item', 'ai-site-importer' ); ?></button>
                                    <button type="button" id="section-items-pictures" class="code-btn sc-wide" style="display:none;"><?php _e( '+ Add several pictures at once', 'ai-site-importer' ); ?></button>
                                </div>
                                <div class="style-group collapsible" id="section-pictures-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Pictures in this section', 'ai-site-importer' ); ?> <em id="section-pictures-count"></em></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div id="section-pictures-list" class="sc-list"></div>
                                    <button type="button" id="section-picture-add" class="code-btn sc-wide"><?php _e( '+ Add a picture to this section', 'ai-site-importer' ); ?></button>
                                </div>
                                <div class="style-group collapsible" id="section-look-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Section look', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div id="section-look-body"></div>
                                </div>
                                <div class="style-group collapsible" id="collection-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Slides &amp; Images', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <p class="style-hint" style="margin-top:0;"><?php _e( 'Images inside this slider or gallery. Reorder, replace, remove, or add one - new slides copy an existing slide, so the slider keeps working whatever library it uses.', 'ai-site-importer' ); ?></p>
                                    <div id="collection-list"></div>
                                    <button type="button" id="collection-add-btn" class="code-btn is-primary" style="width:100%; margin-top:8px;"><?php _e( '+ Add Image / Slide', 'ai-site-importer' ); ?></button>
                                    <div id="collection-status" class="style-hint" style="display:none;"></div>
                                </div>
                                <div class="style-group collapsible" id="image-controls-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Image', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="image-preview-card">
                                        <div class="image-thumb-box">
                                            <img id="sidebar-image-preview" src="" alt="" style="width: 100%; height: 100%; object-fit: cover; display: block;" />
                                        </div>
                                        <div class="image-meta-info" style="flex: 1; min-width: 0;">
                                            <div id="sidebar-image-filename" style="font-size: 12px; font-weight: 600; color: #111827; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                                            <div id="sidebar-image-dims" style="font-size: 11px; color: #6b7280; margin-top: 3px;"></div>
                                        </div>
                                    </div>
                                    <div class="style-row" style="margin-bottom: 12px;">
                                        <button type="button" id="sidebar-replace-image-btn" class="submit-btn" style="width: 100%; padding: 10px 14px; font-size: 13px; display: flex; align-items: center; justify-content: center; gap: 8px; background: linear-gradient(135deg, #10b981 0%, #059669 100%); cursor: pointer; border: none; border-radius: 8px; color: #fff; font-weight: 600;">
                                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                            <?php _e( 'Replace from Media Library', 'ai-site-importer' ); ?>
                                        </button>
                                    </div>
                                    <div class="style-row" style="margin-bottom: 12px; gap:8px;">
                                        <button type="button" id="sidebar-upload-image-btn" class="code-btn is-primary" style="flex:1;"><?php _e( 'Upload new', 'ai-site-importer' ); ?></button>
                                        <button type="button" id="sidebar-remove-image-btn" class="code-btn" style="flex:1;"><?php _e( 'Remove image', 'ai-site-importer' ); ?></button>
                                    </div>
                                    <div class="style-row stacked">
                                        <label><?php _e( 'Image URL', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-image-url" class="style-control" placeholder="https://..." />
                                    </div>
                                    <div class="style-row stacked">
                                        <label><?php _e( 'Alt Text', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-image-alt" class="style-control" placeholder="<?php esc_attr_e( 'Describe image for SEO...', 'ai-site-importer' ); ?>" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Object Fit', 'ai-site-importer' ); ?></label>
                                        <select id="style-object-fit" class="style-control style-select">
                                            <option value="cover">Cover (Fill & Crop)</option>
                                            <option value="contain">Contain (Fit inside)</option>
                                            <option value="fill">Fill (Stretch)</option>
                                            <option value="scale-down">Scale Down</option>
                                            <option value="none">None (Natural size)</option>
                                        </select>
                                    </div>
                                    <div class="style-row stacked">
                                        <label><?php _e( 'Focus point (which part stays visible when cropped)', 'ai-site-importer' ); ?></label>
                                        <div id="image-focal-grid" role="group" aria-label="<?php esc_attr_e( 'Focus point', 'ai-site-importer' ); ?>" style="display:grid;grid-template-columns:repeat(3,34px);gap:4px;">
                                            <?php foreach ( array( 'left top', 'center top', 'right top', 'left center', 'center center', 'right center', 'left bottom', 'center bottom', 'right bottom' ) as $fp ) : ?>
                                                <button type="button" class="code-btn" data-pos="<?php echo esc_attr( $fp ); ?>" title="<?php echo esc_attr( $fp ); ?>" style="height:34px;padding:0;">&#9679;</button>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible" id="section-media-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Background picture or video', 'ai-site-importer' ); ?></span></div>
                                    <p class="style-hint" style="margin-top:0;"><?php _e( 'Put your own picture or video behind this section. Upload one, pick from your library, or remove it again.', 'ai-site-importer' ); ?></p>
                                    <div class="style-row stacked">
                                        <label><?php _e( 'Picture', 'ai-site-importer' ); ?></label>
                                        <img id="sm-bg-img-thumb" src="" alt="" style="display:none;width:100%;height:84px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;margin-bottom:6px;" />
                                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                            <button type="button" id="sm-bg-img-upload" class="code-btn is-primary" style="flex:1;"><?php _e( 'Upload', 'ai-site-importer' ); ?></button>
                                            <button type="button" id="sm-bg-img-pick" class="code-btn" style="flex:1;"><?php _e( 'Library', 'ai-site-importer' ); ?></button>
                                            <button type="button" id="sm-bg-img-remove" class="code-btn" style="flex:1;"><?php _e( 'Remove', 'ai-site-importer' ); ?></button>
                                        </div>
                                    </div>
                                    <div class="style-row stacked">
                                        <label><?php _e( 'Video (plays silently on a loop)', 'ai-site-importer' ); ?></label>
                                        <div id="sm-bg-vid-name" class="style-hint" style="display:none;margin:0 0 6px;"></div>
                                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                            <button type="button" id="sm-bg-vid-upload" class="code-btn is-primary" style="flex:1;"><?php _e( 'Upload', 'ai-site-importer' ); ?></button>
                                            <button type="button" id="sm-bg-vid-pick" class="code-btn" style="flex:1;"><?php _e( 'Library', 'ai-site-importer' ); ?></button>
                                            <button type="button" id="sm-bg-vid-remove" class="code-btn" style="flex:1;"><?php _e( 'Remove', 'ai-site-importer' ); ?></button>
                                        </div>
                                    </div>
                                    <div class="style-row stacked">
                                        <label><?php _e( 'Darken the picture so text is easy to read', 'ai-site-importer' ); ?></label>
                                        <input type="range" id="sm-bg-darken" min="0" max="85" value="0" class="style-range" />
                                    </div>
                                    <div class="style-row stacked">
                                        <label><?php _e( 'Focus point', 'ai-site-importer' ); ?></label>
                                        <select id="sm-bg-focus" class="style-control style-select">
                                            <option value="center center"><?php _e( 'Centre', 'ai-site-importer' ); ?></option>
                                            <option value="center top"><?php _e( 'Top', 'ai-site-importer' ); ?></option>
                                            <option value="center bottom"><?php _e( 'Bottom', 'ai-site-importer' ); ?></option>
                                            <option value="left center"><?php _e( 'Left', 'ai-site-importer' ); ?></option>
                                            <option value="right center"><?php _e( 'Right', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                </div>
                                </div><!-- /#subtab-content -->

                                <div id="subtab-advanced" class="sub-tab-pane">
                                <div class="style-group collapsible" id="effects-group">
                                    <div class="style-group-title"><span><?php _e( 'Motion Effects', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Entrance Animation', 'ai-site-importer' ); ?></label>
                                        <select id="anim-entrance" class="style-control style-select">
                                            <option value=""><?php _e( 'None', 'ai-site-importer' ); ?></option>
                                            <option value="fade-up"><?php _e( 'Fade Up', 'ai-site-importer' ); ?></option>
                                            <option value="fade-in"><?php _e( 'Fade In', 'ai-site-importer' ); ?></option>
                                            <option value="slide-left"><?php _e( 'Slide In from Right', 'ai-site-importer' ); ?></option>
                                            <option value="slide-right"><?php _e( 'Slide In from Left', 'ai-site-importer' ); ?></option>
                                            <option value="zoom-in"><?php _e( 'Zoom In', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                    <p class="style-hint"><?php _e( 'Plays once when the element scrolls into view on the live page. Respects reduced-motion settings.', 'ai-site-importer' ); ?></p>
                                    <div class="style-row">
                                        <label><?php _e( 'Sticky', 'ai-site-importer' ); ?></label>
                                        <div class="segmented-control" id="sticky-segmented">
                                            <button type="button" data-sticky="0" class="active"><?php _e( 'Off', 'ai-site-importer' ); ?></button>
                                            <button type="button" data-sticky="1"><?php _e( 'On', 'ai-site-importer' ); ?></button>
                                        </div>
                                    </div>
                                    <p class="style-hint"><?php _e( 'Pins this element to the top of the viewport while scrolling (great for headers).', 'ai-site-importer' ); ?></p>
                                </div>
                                <div class="style-group collapsible" id="code-editor-group">
                                    <div class="style-group-title"><span><?php _e( 'Edit via Code', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <p class="style-hint" style="margin-top:0;"><?php _e( 'The full HTML of the selected section or widget. Edit it, or copy it to reuse the block elsewhere.', 'ai-site-importer' ); ?></p>
                                    <div class="code-toolbar">
                                        <button type="button" id="code-load-btn" class="code-btn"><?php _e( 'Load Code', 'ai-site-importer' ); ?></button>
                                        <button type="button" id="code-copy-btn" class="code-btn"><?php _e( 'Copy', 'ai-site-importer' ); ?></button>
                                        <button type="button" id="code-apply-btn" class="code-btn is-primary"><?php _e( 'Apply', 'ai-site-importer' ); ?></button>
                                    </div>
                                    <textarea id="element-code" class="style-control code-control" rows="16" spellcheck="false" placeholder="<?php esc_attr_e( 'Click "Load Code" to view this element\'s HTML...', 'ai-site-importer' ); ?>"></textarea>
                                    <div id="code-status" class="style-hint" style="display:none;"></div>
                                </div>
                                <div class="style-group collapsible">
                                    <div class="style-group-title"><span><?php _e( 'Layout', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Display', 'ai-site-importer' ); ?></label>
                                        <select id="style-display" class="style-control style-select">
                                            <option value="">Default</option>
                                            <option value="block">Block</option>
                                            <option value="inline-block">Inline Block</option>
                                            <option value="flex">Flex</option>
                                            <option value="grid">Grid</option>
                                            <option value="none">None (Hide)</option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Width', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-width" class="style-control" placeholder="auto" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Height', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-height" class="style-control" placeholder="auto" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Max Width', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-max-width" class="style-control" placeholder="none" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Min Height', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-min-height" class="style-control" placeholder="none" />
                                    </div>
                                    <div class="style-row" id="style-flex-gap-row" style="display:none;">
                                        <label><?php _e( 'Gap (px)', 'ai-site-importer' ); ?></label>
                                        <input type="number" id="style-gap" class="style-control" placeholder="0" min="0" />
                                    </div>
                                    <div class="style-row" id="style-flex-direction-row" style="display:none;">
                                        <label><?php _e( 'Direction', 'ai-site-importer' ); ?></label>
                                        <select id="style-flex-direction" class="style-control style-select">
                                            <option value="">Default</option>
                                            <option value="row">Row</option>
                                            <option value="column">Column</option>
                                        </select>
                                    </div>
                                    <div class="style-row" id="style-justify-content-row" style="display:none;">
                                        <label><?php _e( 'Justify Content', 'ai-site-importer' ); ?></label>
                                        <select id="style-justify-content" class="style-control style-select">
                                            <option value="">Default</option>
                                            <option value="flex-start">Start</option>
                                            <option value="center">Center</option>
                                            <option value="flex-end">End</option>
                                            <option value="space-between">Space Between</option>
                                            <option value="space-around">Space Around</option>
                                        </select>
                                    </div>
                                    <div class="style-row" id="style-align-items-row" style="display:none;">
                                        <label><?php _e( 'Align Items', 'ai-site-importer' ); ?></label>
                                        <select id="style-align-items" class="style-control style-select">
                                            <option value="">Default</option>
                                            <option value="stretch">Stretch</option>
                                            <option value="flex-start">Start</option>
                                            <option value="center">Center</option>
                                            <option value="flex-end">End</option>
                                        </select>
                                    </div>
                                </div>
                                </div><!-- /#subtab-advanced -->

                                <div id="subtab-style" class="sub-tab-pane">
                                <div class="hover-state-bar">
                                    <span class="hover-state-label"><?php _e( 'Editing', 'ai-site-importer' ); ?></span>
                                    <div class="segmented-control" id="hover-state-segmented" style="max-width:200px;">
                                        <button type="button" data-hover="0" class="active"><?php _e( 'Normal', 'ai-site-importer' ); ?></button>
                                        <button type="button" data-hover="1"><?php _e( 'Hover', 'ai-site-importer' ); ?></button>
                                    </div>
                                </div>
                                <div class="hover-state-bar" id="sidebar-device-bar">
                                    <span class="hover-state-label"><?php _e( 'Device', 'ai-site-importer' ); ?></span>
                                    <div class="segmented-control" id="sidebar-device-segmented" style="max-width:200px;">
                                        <button type="button" data-device="desktop" class="active" title="<?php esc_attr_e( 'Desktop', 'ai-site-importer' ); ?>">
                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                                        </button>
                                        <button type="button" data-device="tablet" title="<?php esc_attr_e( 'Tablet', 'ai-site-importer' ); ?>">
                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
                                        </button>
                                        <button type="button" data-device="mobile" title="<?php esc_attr_e( 'Mobile', 'ai-site-importer' ); ?>">
                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
                                        </button>
                                    </div>
                                </div>
                                <div id="style-reset-all" class="sm-reset-all" hidden>
                                    <button type="button" class="code-btn"><?php _e( 'Reset all style changes on this part', 'ai-site-importer' ); ?></button>
                                    <p id="style-reset-note" class="style-hint" hidden></p>
                                </div>
                                <div class="style-group collapsible" id="colors-group">
                                    <div class="style-group-title"><span><?php _e( 'Colors', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row" id="text-color-row">
                                        <label><?php _e( 'Text Color', 'ai-site-importer' ); ?></label>
                                        <div class="color-picker-wrapper">
                                            <input type="text" id="style-color" class="style-control color-input-text" placeholder="Inherit" />
                                            <input type="color" id="style-color-picker" class="color-input-swatch" value="#000000" />
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible" id="background-group">
                                    <div class="style-group-title"><span><?php _e( 'Background', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Type', 'ai-site-importer' ); ?></label>
                                        <div class="segmented-control" id="bg-type-segmented">
                                            <button type="button" data-bg-type="color" class="active"><?php _e( 'Color', 'ai-site-importer' ); ?></button>
                                            <button type="button" data-bg-type="gradient"><?php _e( 'Gradient', 'ai-site-importer' ); ?></button>
                                            <button type="button" data-bg-type="image"><?php _e( 'Image', 'ai-site-importer' ); ?></button>
                                            <button type="button" data-bg-type="video"><?php _e( 'Video', 'ai-site-importer' ); ?></button>
                                        </div>
                                    </div>
                                    <div class="style-row" id="bg-type-color-row">
                                        <label><?php _e( 'Color', 'ai-site-importer' ); ?></label>
                                        <div class="color-picker-wrapper">
                                            <input type="text" id="style-bg-color-2" class="style-control color-input-text" placeholder="Transparent" />
                                            <input type="color" id="style-bg-picker-2" class="color-input-swatch" value="#ffffff" />
                                        </div>
                                    </div>
                                    <div id="bg-type-gradient-rows" style="display:none;">
                                        <div class="style-row">
                                            <label><?php _e( 'Color 1', 'ai-site-importer' ); ?></label>
                                            <div class="color-picker-wrapper">
                                                <input type="text" id="style-bg-gradient-1" class="style-control color-input-text" placeholder="#F97316" />
                                                <input type="color" id="style-bg-gradient-1-picker" class="color-input-swatch" value="#F97316" />
                                            </div>
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Color 2', 'ai-site-importer' ); ?></label>
                                            <div class="color-picker-wrapper">
                                                <input type="text" id="style-bg-gradient-2" class="style-control color-input-text" placeholder="#111827" />
                                                <input type="color" id="style-bg-gradient-2-picker" class="color-input-swatch" value="#111827" />
                                            </div>
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Angle', 'ai-site-importer' ); ?></label>
                                            <div class="slider-unit-wrapper">
                                                <input type="range" id="style-bg-gradient-angle-slider" min="0" max="360" value="135" class="style-range" />
                                                <input type="number" id="style-bg-gradient-angle" class="style-control unit-input" value="135" min="0" max="360" />
                                                <span class="unit-label">deg</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div id="bg-type-image-rows" style="display:none;">
                                        <div class="style-row">
                                            <label><?php _e( 'Image', 'ai-site-importer' ); ?></label>
                                            <div style="display:flex;gap:6px;">
                                                <button type="button" id="style-bg-image-btn" class="change-icon-btn" style="flex:1;"><?php _e( 'Choose Image', 'ai-site-importer' ); ?></button>
                                                <button type="button" id="style-bg-image-clear" class="change-icon-btn" title="<?php esc_attr_e( 'Remove image', 'ai-site-importer' ); ?>">&times;</button>
                                            </div>
                                        </div>
                                        <div class="style-row" id="bg-image-preview-row" style="display:none;">
                                            <label></label>
                                            <img id="style-bg-image-preview" src="" alt="" style="width:100%;height:70px;object-fit:cover;border-radius:6px;border:1px solid #e5e7eb;" />
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Overlay', 'ai-site-importer' ); ?></label>
                                            <div class="color-picker-wrapper">
                                                <input type="text" id="style-bg-overlay" class="style-control color-input-text" placeholder="None" />
                                                <input type="color" id="style-bg-overlay-picker" class="color-input-swatch" value="#000000" />
                                            </div>
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Overlay Opacity', 'ai-site-importer' ); ?></label>
                                            <div class="slider-unit-wrapper">
                                                <input type="range" id="style-bg-overlay-opacity-slider" min="0" max="100" value="50" class="style-range" />
                                                <input type="number" id="style-bg-overlay-opacity" class="style-control unit-input" value="50" min="0" max="100" />
                                                <span class="unit-label">%</span>
                                            </div>
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Size', 'ai-site-importer' ); ?></label>
                                            <select id="style-bg-size" class="style-control">
                                                <option value="cover">Cover</option>
                                                <option value="contain">Contain</option>
                                                <option value="auto">Auto</option>
                                            </select>
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Position', 'ai-site-importer' ); ?></label>
                                            <select id="style-bg-position" class="style-control">
                                                <option value="center center">Center</option>
                                                <option value="center top">Top</option>
                                                <option value="center bottom">Bottom</option>
                                                <option value="left center">Left</option>
                                                <option value="right center">Right</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div id="bg-type-video-rows" style="display:none;">
                                        <div class="style-row">
                                            <label><?php _e( 'Video', 'ai-site-importer' ); ?></label>
                                            <div style="display:flex;gap:6px;">
                                                <button type="button" id="style-bg-video-btn" class="change-icon-btn" style="flex:1;"><?php _e( 'Choose Video', 'ai-site-importer' ); ?></button>
                                                <button type="button" id="style-bg-video-clear" class="change-icon-btn" title="<?php esc_attr_e( 'Remove video', 'ai-site-importer' ); ?>">&times;</button>
                                            </div>
                                        </div>
                                        <div class="style-row" id="bg-video-preview-row" style="display:none;">
                                            <label></label>
                                            <video id="style-bg-video-preview" src="" style="width:100%;height:70px;object-fit:cover;border-radius:6px;border:1px solid #e5e7eb;" muted playsinline></video>
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Overlay', 'ai-site-importer' ); ?></label>
                                            <div class="color-picker-wrapper">
                                                <input type="text" id="style-bg-video-overlay" class="style-control color-input-text" placeholder="None" />
                                                <input type="color" id="style-bg-video-overlay-picker" class="color-input-swatch" value="#000000" />
                                            </div>
                                        </div>
                                        <div class="style-row">
                                            <label><?php _e( 'Overlay Opacity', 'ai-site-importer' ); ?></label>
                                            <div class="slider-unit-wrapper">
                                                <input type="range" id="style-bg-video-overlay-opacity-slider" min="0" max="100" value="50" class="style-range" />
                                                <input type="number" id="style-bg-video-overlay-opacity" class="style-control unit-input" value="50" min="0" max="100" />
                                                <span class="unit-label">%</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible" id="row-layout-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Row Layout', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row" id="row-columns-row">
                                        <label><?php _e( 'Columns', 'ai-site-importer' ); ?></label>
                                        <div class="column-presets">
                                            <button type="button" class="col-preset" data-cols="1" title="1 column"><span class="cp-bars"><i style="flex:1"></i></span></button>
                                            <button type="button" class="col-preset" data-cols="1fr 1fr" title="2 equal columns"><span class="cp-bars"><i style="flex:1"></i><i style="flex:1"></i></span></button>
                                            <button type="button" class="col-preset" data-cols="1fr 1fr 1fr" title="3 equal columns"><span class="cp-bars"><i style="flex:1"></i><i style="flex:1"></i><i style="flex:1"></i></span></button>
                                            <button type="button" class="col-preset" data-cols="1fr 1fr 1fr 1fr" title="4 equal columns"><span class="cp-bars"><i style="flex:1"></i><i style="flex:1"></i><i style="flex:1"></i><i style="flex:1"></i></span></button>
                                            <button type="button" class="col-preset" data-cols="1fr 2fr" title="1/3 + 2/3"><span class="cp-bars"><i style="flex:1"></i><i style="flex:2"></i></span></button>
                                            <button type="button" class="col-preset" data-cols="2fr 1fr" title="2/3 + 1/3"><span class="cp-bars"><i style="flex:2"></i><i style="flex:1"></i></span></button>
                                        </div>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Column Gap', 'ai-site-importer' ); ?></label>
                                        <div class="slider-unit-wrapper">
                                            <input type="range" id="style-row-gap-slider" min="0" max="100" value="20" class="style-range" />
                                            <input type="number" id="style-row-gap" class="style-control unit-input" placeholder="20" min="0" max="200" />
                                            <span class="unit-label">px</span>
                                        </div>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Vertical Align', 'ai-site-importer' ); ?></label>
                                        <select id="style-row-valign" class="style-control">
                                            <option value=""><?php _e( 'Default', 'ai-site-importer' ); ?></option>
                                            <option value="stretch"><?php _e( 'Stretch', 'ai-site-importer' ); ?></option>
                                            <option value="flex-start"><?php _e( 'Top', 'ai-site-importer' ); ?></option>
                                            <option value="center"><?php _e( 'Middle', 'ai-site-importer' ); ?></option>
                                            <option value="flex-end"><?php _e( 'Bottom', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Content Width', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-row-maxwidth" class="style-control" placeholder="e.g. 1200px" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Min Height', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-row-minheight" class="style-control" placeholder="e.g. 400px" />
                                    </div>
                                </div>
                                <div class="style-group collapsible" id="shape-divider-group">
                                    <div class="style-group-title"><span><?php _e( 'Shape Dividers', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Top Shape', 'ai-site-importer' ); ?></label>
                                        <select id="shape-divider-top" class="style-control style-select">
                                            <option value=""><?php _e( 'None', 'ai-site-importer' ); ?></option>
                                            <option value="wave"><?php _e( 'Wave', 'ai-site-importer' ); ?></option>
                                            <option value="curve"><?php _e( 'Curve', 'ai-site-importer' ); ?></option>
                                            <option value="triangle"><?php _e( 'Triangle', 'ai-site-importer' ); ?></option>
                                            <option value="tilt"><?php _e( 'Tilt', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Bottom Shape', 'ai-site-importer' ); ?></label>
                                        <select id="shape-divider-bottom" class="style-control style-select">
                                            <option value=""><?php _e( 'None', 'ai-site-importer' ); ?></option>
                                            <option value="wave"><?php _e( 'Wave', 'ai-site-importer' ); ?></option>
                                            <option value="curve"><?php _e( 'Curve', 'ai-site-importer' ); ?></option>
                                            <option value="triangle"><?php _e( 'Triangle', 'ai-site-importer' ); ?></option>
                                            <option value="tilt"><?php _e( 'Tilt', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Shape Color', 'ai-site-importer' ); ?></label>
                                        <div class="color-picker-wrapper">
                                            <input type="text" id="shape-divider-color" class="style-control color-input-text" placeholder="#ffffff" />
                                            <input type="color" id="shape-divider-color-picker" class="color-input-swatch" value="#ffffff" />
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible" id="typography-group">
                                    <div class="style-group-title"><span><?php _e( 'Typography', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Font Family', 'ai-site-importer' ); ?></label>
                                        <select id="style-font-family" class="style-control" style="max-width:170px;">
                                            <option value=""><?php _e( 'Default', 'ai-site-importer' ); ?></option>
                                            <optgroup label="<?php esc_attr_e( 'System Fonts', 'ai-site-importer' ); ?>">
                                                <option value="Arial, Helvetica, sans-serif">Arial</option>
                                                <option value="Georgia, serif">Georgia</option>
                                                <option value="'Times New Roman', Times, serif">Times New Roman</option>
                                                <option value="'Courier New', Courier, monospace">Courier New</option>
                                                <option value="Verdana, Geneva, sans-serif">Verdana</option>
                                                <option value="'Trebuchet MS', Helvetica, sans-serif">Trebuchet MS</option>
                                                <option value="'Segoe UI', Tahoma, sans-serif">Segoe UI</option>
                                            </optgroup>
                                            <optgroup label="<?php esc_attr_e( 'Google Fonts - Sans Serif', 'ai-site-importer' ); ?>">
                                                <option value="Inter">Inter</option>
                                                <option value="Roboto">Roboto</option>
                                                <option value="Open Sans">Open Sans</option>
                                                <option value="Lato">Lato</option>
                                                <option value="Montserrat">Montserrat</option>
                                                <option value="Poppins">Poppins</option>
                                                <option value="Raleway">Raleway</option>
                                                <option value="Nunito">Nunito</option>
                                                <option value="Nunito Sans">Nunito Sans</option>
                                                <option value="Work Sans">Work Sans</option>
                                                <option value="DM Sans">DM Sans</option>
                                                <option value="Manrope">Manrope</option>
                                                <option value="Plus Jakarta Sans">Plus Jakarta Sans</option>
                                                <option value="Outfit">Outfit</option>
                                                <option value="Space Grotesk">Space Grotesk</option>
                                                <option value="Sora">Sora</option>
                                                <option value="Figtree">Figtree</option>
                                                <option value="Rubik">Rubik</option>
                                                <option value="Karla">Karla</option>
                                                <option value="Heebo">Heebo</option>
                                                <option value="IBM Plex Sans">IBM Plex Sans</option>
                                                <option value="Archivo">Archivo</option>
                                            </optgroup>
                                            <optgroup label="<?php esc_attr_e( 'Google Fonts - Serif', 'ai-site-importer' ); ?>">
                                                <option value="Playfair Display">Playfair Display</option>
                                                <option value="Merriweather">Merriweather</option>
                                                <option value="Lora">Lora</option>
                                                <option value="PT Serif">PT Serif</option>
                                                <option value="Source Serif 4">Source Serif 4</option>
                                                <option value="Crimson Pro">Crimson Pro</option>
                                                <option value="Libre Baskerville">Libre Baskerville</option>
                                            </optgroup>
                                            <optgroup label="<?php esc_attr_e( 'Google Fonts - Display', 'ai-site-importer' ); ?>">
                                                <option value="Oswald">Oswald</option>
                                                <option value="Bebas Neue">Bebas Neue</option>
                                                <option value="Anton">Anton</option>
                                                <option value="Dancing Script">Dancing Script</option>
                                                <option value="Pacifico">Pacifico</option>
                                                <option value="Caveat">Caveat</option>
                                            </optgroup>
                                            <optgroup label="<?php esc_attr_e( 'Google Fonts - Monospace', 'ai-site-importer' ); ?>">
                                                <option value="JetBrains Mono">JetBrains Mono</option>
                                                <option value="Roboto Mono">Roboto Mono</option>
                                                <option value="Fira Code">Fira Code</option>
                                            </optgroup>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Font Size', 'ai-site-importer' ); ?></label>
                                        <div style="display:flex;gap:4px;align-items:center;">
                                            <input type="number" id="style-font-size" class="style-control" placeholder="Default" min="8" max="120" style="flex:1;" />
                                            <select id="style-font-size-unit" class="style-control" style="width:58px;flex:none;">
                                                <option value="px">px</option>
                                                <option value="rem">rem</option>
                                                <option value="em">em</option>
                                                <option value="%">%</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Font Weight', 'ai-site-importer' ); ?></label>
                                        <select id="style-font-weight" class="style-control">
                                            <option value=""><?php _e( 'Default', 'ai-site-importer' ); ?></option>
                                            <option value="100">100 - Thin</option>
                                            <option value="200">200 - Extra Light</option>
                                            <option value="300">300 - Light</option>
                                            <option value="400">400 - Normal</option>
                                            <option value="500">500 - Medium</option>
                                            <option value="600">600 - Semi Bold</option>
                                            <option value="700">700 - Bold</option>
                                            <option value="800">800 - Extra Bold</option>
                                            <option value="900">900 - Black</option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Line Height', 'ai-site-importer' ); ?></label>
                                        <input type="number" id="style-line-height" class="style-control" placeholder="Default" min="0" max="5" step="0.1" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Letter Spacing (px)', 'ai-site-importer' ); ?></label>
                                        <input type="number" id="style-letter-spacing" class="style-control" placeholder="Default" min="-10" max="50" step="0.5" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Text Transform', 'ai-site-importer' ); ?></label>
                                        <select id="style-text-transform" class="style-control">
                                            <option value=""><?php _e( 'Default', 'ai-site-importer' ); ?></option>
                                            <option value="none"><?php _e( 'None', 'ai-site-importer' ); ?></option>
                                            <option value="uppercase"><?php _e( 'UPPERCASE', 'ai-site-importer' ); ?></option>
                                            <option value="lowercase"><?php _e( 'lowercase', 'ai-site-importer' ); ?></option>
                                            <option value="capitalize"><?php _e( 'Capitalize', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Font Style', 'ai-site-importer' ); ?></label>
                                        <select id="style-font-style" class="style-control">
                                            <option value=""><?php _e( 'Default', 'ai-site-importer' ); ?></option>
                                            <option value="normal"><?php _e( 'Normal', 'ai-site-importer' ); ?></option>
                                            <option value="italic"><?php _e( 'Italic', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Text Align', 'ai-site-importer' ); ?></label>
                                        <div class="align-selector">
                                            <button class="align-btn" data-align="left" title="<?php esc_attr_e( 'Align Left', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><line x1="17" y1="10" x2="3" y2="10"></line><line x1="21" y1="6" x2="3" y2="6"></line><line x1="21" y1="14" x2="3" y2="14"></line><line x1="17" y1="18" x2="3" y2="18"></line></svg>
                                            </button>
                                            <button class="align-btn" data-align="center" title="<?php esc_attr_e( 'Align Center', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="10" x2="6" y2="10"></line><line x1="21" y1="6" x2="3" y2="6"></line><line x1="21" y1="14" x2="3" y2="14"></line><line x1="18" y1="18" x2="6" y2="18"></line></svg>
                                            </button>
                                            <button class="align-btn" data-align="right" title="<?php esc_attr_e( 'Align Right', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><line x1="21" y1="10" x2="7" y2="10"></line><line x1="21" y1="6" x2="3" y2="6"></line><line x1="21" y1="14" x2="3" y2="14"></line><line x1="21" y1="18" x2="7" y2="18"></line></svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible">
                                    <div class="style-group-header">
                                        <div class="style-group-title"><?php _e( 'Margin (px)', 'ai-site-importer' ); ?></div>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <button type="button" class="link-sides-btn" id="toggle-margin-link" title="<?php esc_attr_e( 'Link / Unlink all sides', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                            </button>
                                            <svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                        </div>
                                    </div>
                                    <div class="four-sides-grid">
                                        <div class="side-item">
                                            <input type="number" id="style-margin-top" class="style-control side-input" placeholder="Top" />
                                            <span>TOP</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-margin-right" class="style-control side-input" placeholder="Right" />
                                            <span>RIGHT</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-margin-bottom" class="style-control side-input" placeholder="Bottom" />
                                            <span>BOTTOM</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-margin-left" class="style-control side-input" placeholder="Left" />
                                            <span>LEFT</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible">
                                    <div class="style-group-header">
                                        <div class="style-group-title"><?php _e( 'Padding (px)', 'ai-site-importer' ); ?></div>
                                        <div style="display:flex;align-items:center;gap:4px;">
                                            <button type="button" class="link-sides-btn" id="toggle-padding-link" title="<?php esc_attr_e( 'Link / Unlink all sides', 'ai-site-importer' ); ?>">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                            </button>
                                            <svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                        </div>
                                    </div>
                                    <div class="four-sides-grid">
                                        <div class="side-item">
                                            <input type="number" id="style-padding-top" class="style-control side-input" placeholder="Top" />
                                            <span>TOP</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-padding-right" class="style-control side-input" placeholder="Right" />
                                            <span>RIGHT</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-padding-bottom" class="style-control side-input" placeholder="Bottom" />
                                            <span>BOTTOM</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-padding-left" class="style-control side-input" placeholder="Left" />
                                            <span>LEFT</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible">
                                    <div class="style-group-title"><span><?php _e( 'Border & Radius', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Border Radius', 'ai-site-importer' ); ?></label>
                                        <div class="slider-unit-wrapper">
                                            <input type="range" id="style-border-radius-slider" min="0" max="100" value="0" class="style-range" />
                                            <input type="number" id="style-border-radius" class="style-control unit-input" placeholder="0" min="0" />
                                            <select id="style-radius-unit" class="style-control unit-select">
                                                <option value="px">px</option>
                                                <option value="%">%</option>
                                                <option value="rem">rem</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="corner-header-row">
                                        <span><?php _e( 'Individual Corners', 'ai-site-importer' ); ?></span>
                                        <button type="button" class="link-sides-btn" id="toggle-radius-link" title="<?php esc_attr_e( 'Link / Unlink all corners', 'ai-site-importer' ); ?>">
                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                        </button>
                                    </div>
                                    <div class="four-sides-grid">
                                        <div class="side-item">
                                            <input type="number" id="style-radius-tl" class="style-control side-input" placeholder="0" />
                                            <span>TL</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-radius-tr" class="style-control side-input" placeholder="0" />
                                            <span>TR</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-radius-br" class="style-control side-input" placeholder="0" />
                                            <span>BR</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-radius-bl" class="style-control side-input" placeholder="0" />
                                            <span>BL</span>
                                        </div>
                                    </div>
                                    <div class="style-row" style="margin-top: 12px;">
                                        <label><?php _e( 'Border Width (px)', 'ai-site-importer' ); ?></label>
                                        <input type="number" id="style-border-width" class="style-control" placeholder="0" min="0" max="50" />
                                    </div>
                                    <div class="corner-header-row">
                                        <span><?php _e( 'Width Per Side', 'ai-site-importer' ); ?></span>
                                        <button type="button" class="link-sides-btn" id="toggle-border-width-link" title="<?php esc_attr_e( 'Link / Unlink all sides', 'ai-site-importer' ); ?>">
                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                        </button>
                                    </div>
                                    <div class="four-sides-grid">
                                        <div class="side-item">
                                            <input type="number" id="style-border-width-top" class="style-control side-input" placeholder="Top" min="0" max="50" />
                                            <span>TOP</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-border-width-right" class="style-control side-input" placeholder="Right" min="0" max="50" />
                                            <span>RIGHT</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-border-width-bottom" class="style-control side-input" placeholder="Bottom" min="0" max="50" />
                                            <span>BOTTOM</span>
                                        </div>
                                        <div class="side-item">
                                            <input type="number" id="style-border-width-left" class="style-control side-input" placeholder="Left" min="0" max="50" />
                                            <span>LEFT</span>
                                        </div>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Border Style', 'ai-site-importer' ); ?></label>
                                        <select id="style-border-style" class="style-control style-select">
                                            <option value="none">None</option>
                                            <option value="solid">Solid</option>
                                            <option value="dashed">Dashed</option>
                                            <option value="dotted">Dotted</option>
                                            <option value="double">Double</option>
                                        </select>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Border Color', 'ai-site-importer' ); ?></label>
                                        <div class="color-picker-wrapper">
                                            <input type="text" id="style-border-color" class="style-control color-input-text" placeholder="Inherit" />
                                            <input type="color" id="style-border-color-picker" class="color-input-swatch" value="#000000" />
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible collapsed" id="box-shadow-group">
                                    <div class="style-group-title"><span><?php _e( 'Box Shadow', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Shadow', 'ai-site-importer' ); ?></label>
                                        <select id="style-box-shadow-preset" class="style-control">
                                            <option value=""><?php _e( 'None', 'ai-site-importer' ); ?></option>
                                            <option value="0 1px 3px 0 rgba(0,0,0,0.12)"><?php _e( 'Subtle', 'ai-site-importer' ); ?></option>
                                            <option value="0 4px 12px 0 rgba(0,0,0,0.15)"><?php _e( 'Soft', 'ai-site-importer' ); ?></option>
                                            <option value="0 10px 25px 0 rgba(0,0,0,0.18)"><?php _e( 'Medium', 'ai-site-importer' ); ?></option>
                                            <option value="0 20px 45px 0 rgba(0,0,0,0.22)"><?php _e( 'Large', 'ai-site-importer' ); ?></option>
                                            <option value="custom"><?php _e( 'Custom...', 'ai-site-importer' ); ?></option>
                                        </select>
                                    </div>
                                    <div id="box-shadow-custom-rows" style="display:none;">
                                        <div class="four-sides-grid">
                                            <div class="side-item">
                                                <input type="number" id="style-shadow-x" class="style-control side-input" placeholder="0" />
                                                <span>X</span>
                                            </div>
                                            <div class="side-item">
                                                <input type="number" id="style-shadow-y" class="style-control side-input" placeholder="0" />
                                                <span>Y</span>
                                            </div>
                                            <div class="side-item">
                                                <input type="number" id="style-shadow-blur" class="style-control side-input" placeholder="0" min="0" />
                                                <span>BLUR</span>
                                            </div>
                                            <div class="side-item">
                                                <input type="number" id="style-shadow-spread" class="style-control side-input" placeholder="0" />
                                                <span>SPREAD</span>
                                            </div>
                                        </div>
                                        <div class="style-row" style="margin-top:10px;">
                                            <label><?php _e( 'Shadow Color', 'ai-site-importer' ); ?></label>
                                            <div class="color-picker-wrapper">
                                                <input type="text" id="style-shadow-color" class="style-control color-input-text" placeholder="rgba(0,0,0,0.15)" />
                                                <input type="color" id="style-shadow-color-picker" class="color-input-swatch" value="#000000" />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="style-group collapsible" id="icon-controls-group" style="display:none;">
                                    <div class="style-group-title"><span><?php _e( 'Icon Badge Settings', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                    <div class="style-row">
                                        <label><?php _e( 'Icon Graphic', 'ai-site-importer' ); ?></label>
                                        <button type="button" id="open-icon-picker-btn" class="change-icon-btn">
                                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M12 8v8"></path><path d="M8 12h8"></path></svg>
                                            <?php _e( 'Choose Icon', 'ai-site-importer' ); ?>
                                        </button>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Icon Size (px)', 'ai-site-importer' ); ?></label>
                                        <input type="number" id="style-icon-size" class="style-control" placeholder="24" min="8" max="200" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Icon Color', 'ai-site-importer' ); ?></label>
                                        <div class="color-picker-wrapper">
                                            <input type="text" id="style-icon-color" class="style-control color-input-text" placeholder="#f97316" />
                                            <input type="color" id="style-icon-color-picker" class="color-input-swatch" value="#f97316" />
                                        </div>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Badge Background', 'ai-site-importer' ); ?></label>
                                        <div class="color-picker-wrapper">
                                            <input type="text" id="style-icon-bg" class="style-control color-input-text" placeholder="Transparent" />
                                            <input type="color" id="style-icon-bg-picker" class="color-input-swatch" value="#ffffff" />
                                        </div>
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Badge Padding (px)', 'ai-site-importer' ); ?></label>
                                        <input type="number" id="style-icon-padding" class="style-control" placeholder="10" min="0" max="100" />
                                    </div>
                                    <div class="style-row">
                                        <label><?php _e( 'Badge Radius', 'ai-site-importer' ); ?></label>
                                        <input type="text" id="style-icon-radius" class="style-control" placeholder="50%" />
                                    </div>
                                </div>
                                </div><!-- /#subtab-style -->
                            </div>
                        </div>
                        <div id="tab-elements" class="tab-pane">
                            <p class="tab-hint"><?php _e( 'Single building blocks - click one to drop it into the page.', 'ai-site-importer' ); ?></p>
                            <div class="ai-icon-search-bar" style="margin-bottom: 18px;">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                <input type="text" id="add-elements-search" placeholder="<?php esc_attr_e( 'Search elements...', 'ai-site-importer' ); ?>" />
                            </div>
                            <div id="add-elements-panel"></div>

                            <div class="style-group" id="my-designs-group" style="margin-top: 24px;">
                                <div class="style-group-title">
                                    <span><?php _e( 'My templates', 'ai-site-importer' ); ?></span>
                                    <span class="designs-count" id="my-designs-count"></span>
                                </div>
                                <p class="style-hint" style="margin-top:0;"><?php _e( 'Save any section you have finished, such as a pricing block or a hero, and add a copy of it to any page later. Click a section on the page, then press the button.', 'ai-site-importer' ); ?></p>
                                <button type="button" id="save-selected-template-btn" class="code-btn is-primary" style="width:100%;margin-bottom:12px;"><?php _e( 'Save selected section as template', 'ai-site-importer' ); ?></button>
                                <div class="ai-icon-search-bar" style="margin-bottom: 12px;">
                                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                    <input type="text" id="my-designs-search" placeholder="<?php esc_attr_e( 'Search templates by name...', 'ai-site-importer' ); ?>" />
                                </div>
                                <div id="my-designs-grid" class="designs-grid"></div>
                                <div id="my-designs-empty" class="designs-empty" style="display:none;">
                                    <?php _e( 'No templates yet. Click any section on the page, then press "Save selected section as template".', 'ai-site-importer' ); ?>
                                </div>
                            </div>

                            <div id="save-design-modal" class="ais-modal" style="display:none;">
                                <div class="ais-modal-box">
                                    <h3><?php _e( 'Save as template', 'ai-site-importer' ); ?></h3>
                                    <p class="style-hint"><?php _e( 'Give this template a name. It appears under Library, My templates, and you can insert it into any page with one click.', 'ai-site-importer' ); ?></p>
                                    <input type="text" id="save-design-name" class="style-control" placeholder="<?php esc_attr_e( 'e.g. Hero - Dark with CTA', 'ai-site-importer' ); ?>" maxlength="80" />
                                    <div class="code-toolbar" style="margin-top: 12px;">
                                        <button type="button" id="save-design-confirm" class="code-btn is-primary"><?php _e( 'Save template', 'ai-site-importer' ); ?></button>
                                        <button type="button" id="save-design-cancel" class="code-btn"><?php _e( 'Cancel', 'ai-site-importer' ); ?></button>
                                    </div>
                                </div>
                            </div>

                            <div class="style-group collapsible collapsed" id="insert-code-group" style="margin-top: 24px;">
                                <div class="style-group-title"><span><?php _e( 'Add HTML Section', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                <p class="style-hint" style="margin-top:0;"><?php _e( 'Paste any HTML section. It is inserted into the page and becomes fully editable - visually and through Edit via Code.', 'ai-site-importer' ); ?></p>
                                <div class="style-row">
                                    <label><?php _e( 'Insert', 'ai-site-importer' ); ?></label>
                                    <select id="insert-code-position" class="style-control style-select">
                                        <option value="after"><?php _e( 'After selected', 'ai-site-importer' ); ?></option>
                                        <option value="before"><?php _e( 'Before selected', 'ai-site-importer' ); ?></option>
                                        <option value="inside"><?php _e( 'Inside selected', 'ai-site-importer' ); ?></option>
                                        <option value="end"><?php _e( 'End of page', 'ai-site-importer' ); ?></option>
                                    </select>
                                </div>
                                <textarea id="insert-code-html" class="style-control code-control" rows="10" spellcheck="false" placeholder="&lt;section class=&quot;my-section&quot;&gt; ... &lt;/section&gt;"></textarea>
                                <div class="code-toolbar" style="margin-top: 8px;">
                                    <button type="button" id="insert-code-btn" class="code-btn is-primary"><?php _e( 'Insert Section', 'ai-site-importer' ); ?></button>
                                </div>
                                <div id="insert-code-status" class="style-hint" style="display:none;"></div>
                            </div>

                            <div class="style-group collapsible collapsed" id="page-code-group" style="margin-top: 18px;">
                                <div class="style-group-title"><span><?php _e( 'Edit Page HTML', 'ai-site-importer' ); ?></span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                                <p class="style-hint" style="margin-top:0;"><?php _e( 'The complete HTML of this page. Replace it wholesale to rebuild the page from AI-generated code.', 'ai-site-importer' ); ?></p>
                                <div class="code-toolbar">
                                    <button type="button" id="page-code-load-btn" class="code-btn"><?php _e( 'Load Page', 'ai-site-importer' ); ?></button>
                                    <button type="button" id="page-code-copy-btn" class="code-btn"><?php _e( 'Copy', 'ai-site-importer' ); ?></button>
                                    <button type="button" id="page-code-apply-btn" class="code-btn is-primary"><?php _e( 'Replace Page', 'ai-site-importer' ); ?></button>
                                </div>
                                <textarea id="page-code-html" class="style-control code-control" rows="14" spellcheck="false"></textarea>
                                <div id="page-code-status" class="style-hint" style="display:none;"></div>
                            </div>
                        </div>
                        <!-- v6.7.0: the Section Library panel is rendered by
                             assets/js/editor-sections.js into #sections-panel. -->
                        <div id="tab-sections" class="tab-pane">
                            <div id="sections-panel"></div>
                        </div>
                        <div id="tab-global" class="tab-pane">
                            <div class="panel-section-title"><?php _e( 'Global Colors', 'ai-site-importer' ); ?></div>
                            <div id="global-colors-list"></div>
                            <button type="button" id="add-global-color-btn" class="add-global-color-btn">+ <?php _e( 'Add Color', 'ai-site-importer' ); ?></button>

                            <div class="panel-section-title" style="margin-top: 28px;"><?php _e( 'Global Typography', 'ai-site-importer' ); ?></div>
                            <div id="global-typography-list"></div>

                            <button type="button" id="save-global-styles-btn" class="save-global-styles-btn"><?php _e( 'Save Site Styles', 'ai-site-importer' ); ?></button>
                            <div id="global-styles-save-status" style="font-size: 12px; margin-top: 8px; display: none;"></div>
                        </div>
                        <?php if ( '' !== $seo_tab_name ) : ?>
                        <div id="tab-seo" class="tab-pane">
                            <div class="sidebar-section">
                                <div class="panel-section-title"><?php echo esc_html( $seo_tab_name ); ?></div>
                                <p class="ais-seo-lead">
                                    <?php
                                    printf(
                                        /* translators: %s: SEO plugin name, e.g. Rank Math SEO */
                                        esc_html__( 'Your SEO settings are managed by %s.', 'ai-site-importer' ),
                                        esc_html( $seo_tab_name )
                                    );
                                    ?>
                                </p>
                                <p class="ais-seo-note">
                                    <?php
                                    printf(
                                        /* translators: %s: SEO plugin name */
                                        esc_html__( 'Open %s in the WordPress editor to edit the SEO settings for this page.', 'ai-site-importer' ),
                                        esc_html( $seo_tab_name )
                                    );
                                    ?>
                                </p>
                                <a class="submit-btn ais-seo-open"
                                   href="<?php echo esc_url( AI_Site_Importer_SEO::native_editor_url( $post_id ) ); ?>"
                                   target="_blank" rel="noopener">
                                    <?php
                                    printf(
                                        /* translators: %s: SEO plugin name */
                                        esc_html__( 'Open %s', 'ai-site-importer' ),
                                        esc_html( $seo_tab_name )
                                    );
                                    ?>
                                </a>
                                <p class="ais-seo-note">
                                    <?php esc_html_e( 'It opens this same page, so there is only ever one copy of your SEO data. Your design stays here in the visual editor.', 'ai-site-importer' ); ?>
                                </p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
            <!-- Searchable Icon Picker Modal -->
            <div id="ai-icon-picker-modal" class="ai-modal-overlay" style="display:none;">
                <div class="ai-modal-content">
                    <div class="ai-modal-header">
                        <h3><?php _e( 'Select Icon', 'ai-site-importer' ); ?></h3>
                        <button type="button" class="ai-modal-close" id="ai-icon-picker-close">&times;</button>
                    </div>
                    <div class="ai-modal-body">
                        <div class="ai-icon-search-bar">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="text" id="ai-icon-search" placeholder="<?php esc_attr_e( 'Search icons (e.g., star, check, heart, user)...', 'ai-site-importer' ); ?>" />
                        </div>
                        <div id="ai-icon-library-grid" class="ai-icon-library-grid">
                            <!-- Populated dynamically via JS -->
                        </div>
                    </div>
                </div>
            </div>
            <div id="editor-shortcuts-modal" class="ais-editor-modal" style="display:none;">
                <div class="ais-editor-modal-backdrop" data-close-shortcuts="1"></div>
                <div class="ais-editor-modal-card ais-shortcuts-card" role="dialog" aria-modal="true" aria-labelledby="editor-shortcuts-title">
                    <button type="button" class="ais-editor-modal-close" data-close-shortcuts="1" aria-label="<?php esc_attr_e( 'Close', 'ai-site-importer' ); ?>">&times;</button>
                    <h2 id="editor-shortcuts-title"><?php _e( 'Editor shortcuts', 'ai-site-importer' ); ?></h2>
                    <div class="ais-shortcuts-grid">
                        <span><?php _e( 'Save', 'ai-site-importer' ); ?></span><kbd>Ctrl / Cmd + S</kbd>
                        <span><?php _e( 'Undo', 'ai-site-importer' ); ?></span><kbd>Ctrl / Cmd + Z</kbd>
                        <span><?php _e( 'Redo', 'ai-site-importer' ); ?></span><kbd>Ctrl / Cmd + Shift + Z</kbd>
                        <span><?php _e( 'Duplicate selected', 'ai-site-importer' ); ?></span><kbd>Ctrl / Cmd + D</kbd>
                        <span><?php _e( 'Delete selected', 'ai-site-importer' ); ?></span><kbd>Delete</kbd>
                        <span><?php _e( 'Close panels / deselect', 'ai-site-importer' ); ?></span><kbd>Esc</kbd>
                    </div>
                </div>
            </div>

            <!-- v6.7.0: version history modal. Populated by editor-sections.js. -->
            <div id="ai-history-modal" class="ai-modal-overlay" style="display:none;">
                <div class="ai-modal-content" style="max-width:720px;">
                    <div class="ai-modal-header">
                        <h3><?php _e( 'Version History', 'ai-site-importer' ); ?></h3>
                        <button type="button" class="ai-modal-close" id="ai-history-close">&times;</button>
                    </div>
                    <div class="ai-modal-body">
                        <p class="style-hint" style="margin-top:0;"><?php _e( 'Each time you press Save, that version is kept here. Going back to one keeps the page as it was last saved in this list, so you can return to it.', 'ai-site-importer' ); ?></p>
                        <div id="ai-history-list"></div>
                    </div>
                </div>
            </div>
            <!-- v6.7.0: section preview modal. Populated by editor-sections.js. -->
            <div id="ai-section-preview-modal" class="ai-modal-overlay" style="display:none;">
                <div class="ai-modal-content" style="max-width:1100px;width:94%;">
                    <div class="ai-modal-header">
                        <h3 id="ai-section-preview-title"><?php _e( 'Section Preview', 'ai-site-importer' ); ?></h3>
                        <button type="button" class="ai-modal-close" id="ai-section-preview-close">&times;</button>
                    </div>
                    <div class="ais-zoom-bar">
                        <div id="ai-zoom-devices" class="ais-zoom-devices" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'ai-site-importer' ); ?>">
                            <button type="button" class="is-on" data-w="100%"><?php _e( 'Desktop', 'ai-site-importer' ); ?></button>
                            <button type="button" data-w="820px"><?php _e( 'Tablet', 'ai-site-importer' ); ?></button>
                            <button type="button" data-w="390px"><?php _e( 'Phone', 'ai-site-importer' ); ?></button>
                        </div>
                        <button type="button" id="ai-zoom-insert" class="code-btn is-primary"><?php _e( 'Add this section to my page', 'ai-site-importer' ); ?></button>
                    </div>
                    <div class="ai-modal-body" style="padding:0;background:#e5e7eb;">
                        <iframe id="ai-section-preview-frame" style="display:block;width:100%;max-width:100%;margin:0 auto;height:68vh;border:0;background:#fff;transition:max-width .2s;" sandbox="allow-scripts" title="<?php esc_attr_e( 'Section preview', 'ai-site-importer' ); ?>"></iframe>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
