<?php
/**
 * Plugin Name: Sazavo – Website & Store Builder
 * Description: Build and edit your website, run your WooCommerce store from one simple place, and import, export or move complete sites. By AI Zone.
 * Version: 15.25.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: AI Zone
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'smwp_server_too_old' ) ) {
    /** This text and everything above it must stay readable for very old PHP versions. */
    function smwp_server_too_old() {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        $why = PHP_VERSION_ID < 70400
            /* translators: %s: PHP version of the server */
            ? sprintf( 'Your server uses PHP %s. Sazavo needs PHP 7.4 or newer (8.2 or newer is best). You can change the PHP version in your hosting panel, usually under “PHP version” or “Select PHP version”. Your website is not affected.', PHP_VERSION )
            : 'Sazavo needs the PHP extensions “dom” and “mbstring”. Your host can switch them on in the hosting panel under “PHP extensions”. Your website is not affected.';
        echo '<div class="notice notice-error"><p><strong>Sazavo is waiting.</strong> ' . esc_html( $why ) . '</p></div>';
    }
}

// One file for every server: what is missing on an older one is replaced where it is used.
// Only a server that is too old for the plugin's code gets this far and no further, and the website stays up.
if ( PHP_VERSION_ID < 70400 || ! class_exists( 'DOMDocument' ) || ! function_exists( 'mb_substr' ) ) {
    add_action( is_network_admin() ? 'network_admin_notices' : 'admin_notices', 'smwp_server_too_old' );
    return;
}

define( 'AI_SITE_IMPORTER_VERSION', '15.25.0' );
define( 'AI_SITE_IMPORTER_PATH', plugin_dir_path( __FILE__ ) );
define( 'AI_SITE_IMPORTER_URL', plugin_dir_url( __FILE__ ) );

// WordPress moves the messages of all plugins below the first heading. On our screens that heading is inside a card,
// so another plugin's message looked like a part of it. This marks their place above the screen.
add_action( 'all_admin_notices', static function () {
    $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? $_GET['page'] : ''; // phpcs:ignore WordPress.Security.NonceVerification
    if ( preg_match( '/^(?:ai-site|aizone-sitemirror|smwp)/', $page ) ) {
        echo '<hr class="wp-header-end">';
    }
}, 99999 );

// Classes load on demand: PHP only reads a file when something actually
// uses its class, so a visitor's page view no longer parses the admin screen,
// the ZIP importer or the other back-office tools.
spl_autoload_register( static function ( $class ) {
    static $map = array(
        'AI_Site_Importer_Admin'                => 'includes/classes/class-ai-site-importer-admin.php',
        'AI_Site_Importer_Article_Template'     => 'includes/class-ai-site-importer-article-template.php',
        'AI_Site_Importer_Auto_SEO'             => 'includes/class-ai-site-importer-auto-seo.php',
        'AI_Site_Importer_Site_Forms'           => 'includes/class-ai-site-importer-site-forms.php',
        'AI_Site_Importer_Builder'              => 'includes/class-ai-site-importer-builder.php',
        'AI_Site_Importer_Sections_Extra'       => 'includes/class-ai-site-importer-sections-extra.php',
        'AI_Site_Importer_Sections_Motion'      => 'includes/class-ai-site-importer-sections-motion.php',
        'AI_Site_Importer_Sections_Effects'     => 'includes/class-ai-site-importer-sections-effects.php',
        'AI_Site_Importer_Effects'              => 'includes/class-ai-site-importer-effects.php',
        'AI_Site_Importer_Sections_Interact'    => 'includes/class-ai-site-importer-sections-interact.php',
        'AI_Site_Importer_Interact'             => 'includes/class-ai-site-importer-interact.php',
        'AI_Site_Importer_Sections_More'        => 'includes/class-ai-site-importer-sections-more.php',
        'AI_Site_Importer_Sections_Tools'       => 'includes/class-ai-site-importer-sections-tools.php',
        'AI_Site_Importer_Sites'                => 'includes/class-ai-site-importer-sites.php',
        'AI_Site_Importer_Tools'                => 'includes/class-ai-site-importer-tools.php',
        'AI_Site_Importer_Screens'              => 'includes/class-ai-site-importer-screens.php',
        'AI_Site_Importer_Html'                 => 'includes/class-ai-site-importer-html.php',
        'AI_Site_Importer_Access'               => 'includes/class-ai-site-importer-access.php',
        'AI_Site_Importer_Live'                 => 'includes/class-ai-site-importer-live.php',
        'AI_Site_Importer_Together'                 => 'includes/class-ai-site-importer-together.php',
        'AI_Site_Importer_Site_Style'           => 'includes/class-ai-site-importer-site-style.php',
        'AI_Site_Importer_Shop'                 => 'includes/class-ai-site-importer-shop.php',
        'AI_Site_Importer_Store'                => 'includes/class-ai-site-importer-store.php',
        'AI_Site_Importer_Store_Product'                => 'includes/class-ai-site-importer-store-product.php',
        'AI_Site_Importer_Choices'                => 'includes/class-ai-site-importer-choices.php',
        'AI_Site_Importer_Store_Kits'                => 'includes/class-ai-site-importer-store-kits.php',
        'AI_Site_Importer_Own_Fonts'               => 'includes/class-ai-site-importer-own-fonts.php',
        'AI_Site_Importer_Blog'                    => 'includes/class-ai-site-importer-blog.php',
        'AI_Site_Importer_Products'                => 'includes/class-ai-site-importer-products.php',
        'AI_Site_Importer_Orders'                => 'includes/class-ai-site-importer-orders.php',
        'AI_Site_Importer_Store_Brands'          => 'includes/class-ai-site-importer-store-brands.php',
        'AI_Site_Importer_Golive'                => 'includes/class-ai-site-importer-golive.php',
        'AI_Site_Importer_Courier'               => 'includes/class-ai-site-importer-courier.php',
        'AI_Site_Importer_Emails'                => 'includes/class-ai-site-importer-emails.php',
        'AI_Site_Importer_Erase'                 => 'includes/class-ai-site-importer-erase.php',
        'AI_Site_Importer_Bulk'                  => 'includes/class-ai-site-importer-bulk.php',
        'AI_Site_Importer_Trouble'               => 'includes/class-ai-site-importer-trouble.php',
        'AI_Site_Importer_Brand'                 => 'includes/class-ai-site-importer-brand.php',
        'AI_Site_Importer_Mail'                  => 'includes/class-ai-site-importer-mail.php',
        'AI_Site_Importer_Guard'                 => 'includes/class-ai-site-importer-guard.php',
        'AI_Site_Importer_Messages'              => 'includes/class-ai-site-importer-messages.php',
        'AI_Site_Importer_Copier'                => 'includes/class-ai-site-importer-copier.php',
        'AI_Site_Importer_Living'                => 'includes/class-ai-site-importer-living.php',
        'AI_Site_Importer_Deals'                 => 'includes/class-ai-site-importer-deals.php',
        'AI_Site_Importer_Desk'                  => 'includes/class-ai-site-importer-desk.php',
        'AI_Site_Importer_Preview'               => 'includes/class-ai-site-importer-preview.php',
        'AI_Site_Importer_Quiet'                 => 'includes/class-ai-site-importer-quiet.php',
        'AI_Site_Importer_Store_Rules'           => 'includes/class-ai-site-importer-store-rules.php',
        'AI_Site_Importer_Store_Setup'           => 'includes/class-ai-site-importer-store-setup.php',
        'AI_Site_Importer_Texts'                => 'includes/class-ai-site-importer-texts.php',
        'AI_Site_Importer_Look'                 => 'includes/class-ai-site-importer-look.php',
        'AI_Site_Importer_Motion'               => 'includes/class-ai-site-importer-motion.php',
        'AI_Site_Importer_Site_Setup'           => 'includes/class-ai-site-importer-site-setup.php',
        'AI_Site_Importer_Block_Generator'      => 'includes/classes/class-ai-site-importer-block-generator.php',
        'AI_Site_Importer_Block_Parser'         => 'includes/class-ai-site-importer-block-parser.php',
        'AI_Site_Importer_Blog_Templates'       => 'includes/class-ai-site-importer-blog-templates.php',
        'AI_Site_Importer_CSS_Isolator'         => 'includes/class-ai-site-importer-css-isolator.php',
        'AI_Site_Importer_Cache'                => 'includes/class-ai-site-importer-cache.php',
        'AI_Site_Importer_Cloud'                => 'includes/class-ai-site-importer-cloud.php',
        'AI_Site_Importer_Default_Templates'    => 'includes/class-ai-site-importer-default-templates.php',
        'AI_Site_Importer_Extractor'            => 'includes/classes/class-ai-site-importer-extractor.php',
        'AI_Site_Importer_Design'               => 'includes/class-ai-site-importer-design.php',
        'AI_Site_Importer_Forms'                => 'includes/class-ai-site-importer-forms.php',
        'AI_Site_Importer_Globals'              => 'includes/class-ai-site-importer-globals.php',
        'AI_Site_Importer_History'              => 'includes/class-ai-site-importer-history.php',
        'AI_Site_Importer_Drafts'               => 'includes/class-ai-site-importer-drafts.php',
        'AI_Site_Importer_Image_Anchor'         => 'includes/class-ai-site-importer-image-anchor.php',
        'AI_Site_Importer_Import_Handler'       => 'includes/class-ai-site-importer-import-handler.php',
        'AI_Site_Importer_JS_Data_Parser'       => 'includes/classes/class-ai-site-importer-js-data-parser.php',
        'AI_Site_Importer_Loop'                 => 'includes/class-ai-site-importer-loop.php',
        'AI_Site_Importer_Chrome'                 => 'includes/class-ai-site-importer-chrome.php',
        'AI_Site_Importer_Canvas'                 => 'includes/class-ai-site-importer-canvas.php',
        'AI_Site_Importer_Toolbar'                => 'includes/class-ai-site-importer-toolbar.php',
        'AI_Site_Importer_Media_Library'        => 'includes/class-ai-site-importer-media-library.php',
        'AI_Site_Importer_Menus'                => 'includes/class-ai-site-importer-menus.php',
        'AI_Site_Importer_Page_Upload'          => 'includes/class-ai-site-importer-page-upload.php',
        'AI_Site_Importer_Parser'               => 'includes/classes/class-ai-site-importer-parser.php',
        'AI_Site_Importer_Part_Styles'          => 'includes/class-ai-site-importer-part-styles.php',
        'AI_Site_Importer_Parts'                => 'includes/class-ai-site-importer-parts.php',
        'AI_Site_Importer_Performance'          => 'includes/class-ai-site-importer-performance.php',
        'AI_Site_Importer_Popups'               => 'includes/class-ai-site-importer-popups.php',
        'AI_Site_Importer_Post_Templates'       => 'includes/class-ai-site-importer-post-templates.php',
        'AI_Site_Importer_Responsive_Optimizer' => 'includes/class-ai-site-importer-responsive-optimizer.php',
        'AI_Site_Importer_SEO'                  => 'includes/class-ai-site-importer-seo.php',
        'AI_Site_Importer_Sections'             => 'includes/class-ai-site-importer-sections.php',
        'AI_Site_Importer_Shortcodes'           => 'includes/class-ai-site-importer-shortcodes.php',
        'AI_Site_Importer_SiteMirror_Package'   => 'includes/class-ai-site-importer-sitemirror-package.php',
        'AI_Site_Importer_Style_Hoist'          => 'includes/class-ai-site-importer-style-hoist.php',
        'AI_Site_Importer_Templates'            => 'includes/class-ai-site-importer-templates.php',
    );
    if ( isset( $map[ $class ] ) && file_exists( AI_SITE_IMPORTER_PATH . $map[ $class ] ) ) {
        require_once AI_SITE_IMPORTER_PATH . $map[ $class ];
    }
} );

// Enqueue the external admin CSS & WordPress media modal
// WordPress loads its search box for commands (3 MB of scripts) on every screen. Ours open faster without it.
add_action( 'admin_enqueue_scripts', static function () {
    $page = sanitize_key( $_GET['page'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
    if ( 0 === strpos( $page, 'ai-site' ) || 0 === strpos( $page, 'aizone-' ) ) {
        remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
        remove_action( 'admin_bar_menu', 'wp_admin_bar_command_palette_menu', 55 );
        add_action( 'admin_enqueue_scripts', static function () {
            foreach ( array( 'wc-admin-command-palette', 'wc-admin-command-palette-analytics', 'wp-abilities', 'wc-entities' ) as $h ) {
                wp_dequeue_script( $h ); // The same box, as WooCommerce fills it.
            }
        }, 99999 );
    }
}, 0 );
add_action( 'admin_enqueue_scripts', 'ai_site_importer_pro_enqueue_admin_assets' );
function ai_site_importer_pro_enqueue_admin_assets( $hook ) {
    if ( 'toplevel_page_ai-site-importer' === $hook || str_contains( $hook, 'aizone-sitemirror-export' ) ) return;
    $is_plugin_screen = ( strpos( $hook, 'ai-site' ) !== false || ( isset( $_GET['page'] ) && strpos( sanitize_text_field( wp_unslash( $_GET['page'] ) ), 'ai-site' ) !== false ) );
    if ( ! $is_plugin_screen ) {
        return;
    }

    // Always ensure WordPress core media library modal scripts & styles are loaded without errors
    if ( function_exists( 'wp_enqueue_media' ) ) {
        wp_enqueue_media();
    }

    $relative_css = 'assets/css/ai-site-importer-admin.css';
    if ( file_exists( AI_SITE_IMPORTER_PATH . $relative_css ) ) {
        wp_enqueue_style( 'ai-site-importer-admin', AI_SITE_IMPORTER_URL . $relative_css, array(), AI_SITE_IMPORTER_VERSION );
    } elseif ( file_exists( AI_SITE_IMPORTER_PATH . 'ai-site-importer-pro/' . $relative_css ) ) {
        wp_enqueue_style( 'ai-site-importer-admin', AI_SITE_IMPORTER_URL . 'ai-site-importer-pro/' . $relative_css, array(), AI_SITE_IMPORTER_VERSION );
    }
}

/**
 * Keep the customer-facing WordPress menu focused on the migration workflow.
 * Advanced screens stay registered (and fully usable) but are reached from
 * the Advanced workspace instead of crowding the sidebar.
 */
add_action( 'admin_footer', 'aizone_sitemirror_simple_admin_menu' );
function aizone_sitemirror_simple_admin_menu() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $hidden = array( 'ai-site-guide', 'ai-site-pages', 'ai-site-menus', 'ai-site-templates', 'ai-site-popups' );
    ?>
    <script>
    (function(){
        var root=document.querySelector('#toplevel_page_ai-site-importer .wp-submenu');
        if(!root)return;
        var hidden=<?php echo wp_json_encode( $hidden ); ?>;
        root.querySelectorAll('a').forEach(function(a){
            try{
                var u=new URL(a.href,window.location.href), p=u.searchParams.get('page');
                if(hidden.indexOf(p)!==-1 && a.closest('li')) a.closest('li').style.display='none';
            }catch(e){}
        });
    })();
    </script>
    <?php
}

/** Scope the v8.3 theme to SiteMirror screens only. */
add_filter( 'admin_body_class', 'aizone_sitemirror_body_class' );
function aizone_sitemirror_body_class( $classes ) {
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    if ( 0 === strpos( $page, 'ai-site-' ) || 'ai-site-importer' === $page || 'aizone-sitemirror-export' === $page ) {
        $classes .= ' sm-ui';
        if ( in_array( $page, array( 'ai-site-importer', 'aizone-sitemirror-export' ), true ) ) $classes .= ' sm-workspace';
        if ( in_array( $page, array( 'ai-site-import', 'ai-site-clone' ), true ) ) $classes .= ' sm-transfer ' . ( 'ai-site-clone' === $page ? 'sm-clone' : 'sm-import' );
    }
    return $classes;
}

/** Keep the five everyday actions in the order a customer actually uses them. */
add_action( 'admin_menu', 'aizone_sitemirror_reorder_admin_menu', 99 );
function aizone_sitemirror_reorder_admin_menu() {
    global $submenu;
    $parent = 'ai-site-importer';
    if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) return;

    $wanted = array(
        'ai-site-importer',
        'aizone-sitemirror-export',
        'ai-site-import',
        'ai-site-clone',
        'ai-site-build',
        'ai-site-editor',
        'ai-site-tools',
    );
    $rank = array_flip( $wanted );
    usort( $submenu[ $parent ], static function( $a, $b ) use ( $rank ) {
        $ra = isset( $rank[ $a[2] ] ) ? $rank[ $a[2] ] : 100;
        $rb = isset( $rank[ $b[2] ] ) ? $rank[ $b[2] ] : 100;
        if ( $ra === $rb ) return 0;
        return $ra < $rb ? -1 : 1;
    } );
}

/* ==========================================================================
   ACTIVATION
   ========================================================================== */
register_activation_hook( __FILE__, 'ai_site_importer_activate' );
register_deactivation_hook( __FILE__, 'ai_site_importer_deactivate' );
function ai_site_importer_deactivate() { if ( class_exists( '\\SiteMirrorWP\\Plugin' ) ) { \SiteMirrorWP\Plugin::deactivate(); } }
function ai_site_importer_activate() {
    if ( class_exists( '\\SiteMirrorWP\\Plugin' ) ) { \SiteMirrorWP\Plugin::activate(); }
    $upload_dir = wp_upload_dir();
    $imported_sites_dir = $upload_dir['basedir'] . '/imported-sites';
    if ( ! file_exists( $imported_sites_dir ) ) {
        wp_mkdir_p( $imported_sites_dir );
    }
    $index_file = $imported_sites_dir . '/index.php';
    if ( ! file_exists( $index_file ) ) {
        file_put_contents( $index_file, '<?php // Silence is golden.' );
    }

    if ( false === get_option( 'ai_site_importer_global_styles', false ) ) {
        add_option( 'ai_site_importer_global_styles', ai_site_importer_default_global_styles(), '', false );
    }
}

/* ==========================================================================
   GLOBAL COLORS & FONTS (Feature 5) - a site-wide design-token system,
   stored once and shared by every imported/created page, independent of
   any single post's content.
   ========================================================================== */
function ai_site_importer_default_global_styles() {
    return array(
        'colors' => array(
            array( 'id' => 'primary', 'name' => 'Primary', 'hex' => '#F97316' ),
            array( 'id' => 'secondary', 'name' => 'Secondary', 'hex' => '#111827' ),
            array( 'id' => 'text', 'name' => 'Text', 'hex' => '#374151' ),
            array( 'id' => 'background', 'name' => 'Background', 'hex' => '#FFFFFF' ),
            array( 'id' => 'muted', 'name' => 'Muted', 'hex' => '#6B7280' ),
            array( 'id' => 'border', 'name' => 'Border', 'hex' => '#E5E7EB' ),
        ),
        'typography' => array(
            'body'   => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '', 'lineHeight' => '' ),
            'h1'     => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '', 'lineHeight' => '', 'letterSpacing' => '' ),
            'h2'     => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '', 'lineHeight' => '', 'letterSpacing' => '' ),
            'h3'     => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '', 'lineHeight' => '', 'letterSpacing' => '' ),
            'h4'     => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '', 'lineHeight' => '', 'letterSpacing' => '' ),
            'h5'     => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '', 'lineHeight' => '', 'letterSpacing' => '' ),
            'h6'     => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '', 'lineHeight' => '', 'letterSpacing' => '' ),
            'button' => array( 'fontFamily' => '', 'fontSize' => '', 'fontWeight' => '' ),
        ),
    );
}

function ai_site_importer_get_global_styles() {
    $stored   = get_option( 'ai_site_importer_global_styles', array() );
    $defaults = ai_site_importer_default_global_styles();

    if ( ! is_array( $stored ) || empty( $stored ) ) {
        return $defaults;
    }

    $stored['colors']     = ( isset( $stored['colors'] ) && is_array( $stored['colors'] ) ) ? $stored['colors'] : $defaults['colors'];
    $stored['typography'] = ( isset( $stored['typography'] ) && is_array( $stored['typography'] ) ) ? array_merge( $defaults['typography'], $stored['typography'] ) : $defaults['typography'];

    return $stored;
}

/**
 * Safe wrapper around the Responsive Optimizer's status check.
 *
 * The include files are loaded defensively (see the file_exists() loader at
 * the top of this file), so admin screens must never assume the class is
 * present - calling it directly took the whole dashboard down with a fatal
 * error when the class failed to load. The frontend renderer already
 * guarded this; the admin screens now do too.
 */
function ai_site_importer_is_page_responsive( $page_id ) {
    if ( ! class_exists( 'AI_Site_Importer_Responsive_Optimizer' ) ) {
        return false;
    }
    return AI_Site_Importer_Responsive_Optimizer::is_responsive_enabled( $page_id );
}

function ai_site_importer_sanitize_css_token( $value ) {
    $value = trim( (string) $value );
    if ( '' === $value || ! preg_match( '/^[a-zA-Z0-9.\-%]+$/', $value ) ) {
        return '';
    }
    return $value;
}

function ai_site_importer_sanitize_font_family( $value ) {
    $value = trim( (string) $value );
    if ( '' === $value || ! preg_match( '/^[a-zA-Z0-9\s,\'"\-]+$/', $value ) ) {
        return '';
    }
    return $value;
}

/**
 * Renders the current global colors/typography as CSS custom properties on
 * :root, plus a small set of low-specificity base rules (:where(...)) so
 * headings/body/buttons pick the typography up automatically without every
 * element needing an explicit override - element-level style-panel edits
 * still win by specificity/inline, matching Global -> Element -> Responsive.
 */
function ai_site_importer_render_global_styles_css( $styles ) {
    $var_lines  = array();
    $base_rules = array();

    if ( ! empty( $styles['colors'] ) && is_array( $styles['colors'] ) ) {
        foreach ( $styles['colors'] as $color ) {
            if ( empty( $color['id'] ) || empty( $color['hex'] ) ) {
                continue;
            }
            $id  = sanitize_html_class( $color['id'] );
            $hex = sanitize_hex_color( $color['hex'] );
            if ( ! $id || ! $hex ) {
                continue;
            }
            $var_lines[] = '--ais-color-' . $id . ':' . $hex . ';';
        }
    }

    if ( ! empty( $styles['typography'] ) && is_array( $styles['typography'] ) ) {
        foreach ( $styles['typography'] as $key => $t ) {
            $key = sanitize_html_class( $key );
            if ( ! $key || ! is_array( $t ) ) {
                continue;
            }

            $has_any = false;
            if ( ! empty( $t['fontFamily'] ) ) {
                $family = ai_site_importer_sanitize_font_family( $t['fontFamily'] );
                if ( $family ) {
                    $var_lines[] = '--ais-font-' . $key . ':' . $family . ';';
                    $has_any     = true;
                }
            }
            foreach ( array(
                'fontSize'      => 'size',
                'fontWeight'    => 'weight',
                'lineHeight'    => 'line-height',
                'letterSpacing' => 'letter-spacing',
            ) as $field => $var_suffix ) {
                if ( ! empty( $t[ $field ] ) ) {
                    $token = ai_site_importer_sanitize_css_token( $t[ $field ] );
                    if ( $token ) {
                        $var_lines[] = '--ais-' . $var_suffix . '-' . $key . ':' . $token . ';';
                        $has_any     = true;
                    }
                }
            }

            if ( ! $has_any ) {
                continue;
            }

            if ( 'body' === $key ) {
                $base_rules[] = 'body{font-family:var(--ais-font-body,inherit);font-size:var(--ais-size-body,inherit);font-weight:var(--ais-weight-body,inherit);line-height:var(--ais-line-height-body,inherit);}';
            } elseif ( in_array( $key, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
                $base_rules[] = ':where(body) ' . $key . '{font-family:var(--ais-font-' . $key . ',inherit);font-size:var(--ais-size-' . $key . ',inherit);font-weight:var(--ais-weight-' . $key . ',inherit);line-height:var(--ais-line-height-' . $key . ',inherit);letter-spacing:var(--ais-letter-spacing-' . $key . ',normal);}';
            } elseif ( 'button' === $key ) {
                $base_rules[] = ':where(body) button, :where(body) .btn{font-family:var(--ais-font-button,inherit);font-size:var(--ais-size-button,inherit);font-weight:var(--ais-weight-button,inherit);}';
            }
        }
    }

    if ( empty( $var_lines ) ) {
        return '';
    }

    return ':root{' . implode( '', $var_lines ) . '}' . implode( '', $base_rules );
}

/* ==========================================================================
   REDIRECT imported pages to visual editor
   ========================================================================== */
add_filter( 'get_edit_post_link', 'ai_site_importer_redirect_edit_link', 10, 2 );
function ai_site_importer_redirect_edit_link( $link, $post_id ) {
    $is_imported = get_post_meta( $post_id, '_ai_site_importer_page', true );
    if ( $is_imported ) {
        return admin_url( 'admin.php?page=ai-site-editor&post_id=' . $post_id );
    }
    return $link;
}

add_action( 'admin_init', 'ai_site_importer_redirect_block_editor' );
function ai_site_importer_redirect_block_editor() {
    global $pagenow;
    if ( $pagenow === 'post.php' && isset( $_GET['post'] ) && isset( $_GET['action'] ) && $_GET['action'] === 'edit' ) {
        // Rank Math, Yoast and the rest only load on WordPress's own post
        // screen: Rank Math reads the global $pagenow and offers no filter to
        // say otherwise. Sending every imported page to the visual editor is
        // therefore what stopped them working - so an explicit request for
        // the native screen is honoured and left completely alone.
        if ( ! empty( $_GET['ais_native'] ) ) {
            return;
        }

        $post_id = intval( $_GET['post'] );
        $is_imported = get_post_meta( $post_id, '_ai_site_importer_page', true );
        if ( $is_imported ) {
            wp_redirect( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $post_id ) );
            exit;
        }
    }
}

/* ==========================================================================
   PROTECT imported markup on WordPress's own editors
   ========================================================================== */

/**
 * Whether this request is one of WordPress's own post editors saving.
 *
 * Those are the only two routes that can carry a rewritten post_content for a
 * page this plugin imported:
 *
 *   - the classic screen, post.php with action=editpost
 *   - the block editor, which saves over the REST API
 *   - restoring an autosave from revision.php, which is the one way the
 *     block editor's serialisation can come back: an autosave revision is
 *     built from the incoming data, so it never passed through this filter
 *
 * Restoring an ordinary revision is deliberately NOT matched. Those were
 * written through this filter and hold the real imported markup, so restoring
 * one is a working recovery rather than a way to lose the page.
 *
 * Everything else - this plugin's own AJAX save, the importer, WP-CLI, cron,
 * a programmatic wp_update_post - is deliberately not matched, so none of it
 * is second-guessed.
 */
function ai_site_importer_is_native_editor_save() {
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        return ai_site_importer_is_block_editor_rest_save();
    }

    // Read only. Nothing in this plugin ever assigns to $pagenow.
    $screen_file = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';

    if ( 'revision.php' === $screen_file ) {
        $requested = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        if ( 'restore' !== $requested ) {
            return false;
        }

        $revision_id = isset( $_REQUEST['revision'] ) ? absint( $_REQUEST['revision'] ) : 0;

        return ( $revision_id && wp_is_post_autosave( $revision_id ) );
    }

    if ( 'post.php' !== $screen_file ) {
        return false;
    }

    $action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';

    return ( 'editpost' === $action );
}

/**
 * v6.5.1: is this REST request the block editor saving a post?
 *
 * The old check treated every REST request as a block-editor save, so a
 * programmatic PUT (an integration, a migration script, the user's own code)
 * had its post_content silently replaced with the stored markup while the
 * API reported 200. The block editor's save is a PUT/POST/PATCH to
 * /wp/v2/<type>/<id>; anything else - including other REST routes - is left
 * alone. A further serialisation check happens in
 * ai_site_importer_keep_imported_markup(), which can see the payload.
 */
function ai_site_importer_is_block_editor_rest_save() {
    $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '';
    if ( 'PUT' !== $method && 'POST' !== $method && 'PATCH' !== $method ) {
        return false;
    }

    $route = '';
    if ( isset( $_GET['rest_route'] ) ) {
        $route = (string) $_GET['rest_route'];
    } elseif ( isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
        $route = (string) $GLOBALS['wp']->query_vars['rest_route'];
    } else {
        $prefix = function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json';
        $uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
        $pos    = strpos( $uri, '/' . $prefix . '/' );
        if ( false !== $pos ) {
            $route = strtok( '/' . ltrim( substr( $uri, $pos + strlen( $prefix ) + 1 ), '/' ), '?#' );
        }
    }

    return (bool) preg_match( '#^/wp/v2/[^/]+/\d+/?$#', $route );
}

/**
 * Keep an imported page's markup exactly as it is when a native editor saves.
 *
 * WordPress's own editors are reachable so that Rank Math can run where it
 * expects to run. They are not the place an imported page's design is edited:
 * these pages are whole static documents, inline <style> and <script> and all,
 * and the block editor round-trips them into its own serialisation. Pressing
 * Update to set a focus keyword would rewrite the page.
 *
 * So on those two routes post_content is pinned to what is already stored.
 * Not a size heuristic - the stored markup is put back byte for byte. The
 * visual editor remains the only way to change an imported page's design.
 *
 * v6.5.1: the REST half of that detection is narrowed to genuine block
 * editor saves (a PUT/POST/PATCH to /wp/v2/<type>/<id> carrying block
 * serialisation). Programmatic REST updates are no longer silently
 * discarded, and code can bypass the pin explicitly with the
 * ai_site_importer_allow_rest_markup_update filter.
 *
 * This filter touches one field. It does not look at, and cannot affect, any
 * meta an SEO plugin saves: those are written on save_post, after this, by the
 * plugin that owns them.
 */
add_filter( 'wp_insert_post_data', 'ai_site_importer_keep_imported_markup', 999, 2 );
function ai_site_importer_keep_imported_markup( $data, $postarr ) {
    if ( ! ai_site_importer_is_native_editor_save() ) {
        return $data;
    }

    // Revisions and autosaves carry the parent's id separately; pinning them
    // would be pointless and would fight the revision system.
    if ( isset( $data['post_type'] ) && in_array( $data['post_type'], array( 'revision' ), true ) ) {
        return $data;
    }

    $post_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
    if ( ! $post_id ) {
        return $data;
    }

    if ( ! get_post_meta( $post_id, '_ai_site_importer_page', true ) ) {
        return $data;
    }

    $stored = (string) get_post_field( 'post_content', $post_id );
    if ( '' === $stored ) {
        return $data;
    }

    $incoming = isset( $data['post_content'] ) ? (string) $data['post_content'] : '';
    if ( $incoming === $stored ) {
        return $data;
    }

    // v6.5.1: even on a block-editor-shaped route, a payload with no block
    // serialisation is a programmatic update, not the block editor - the old
    // code silently discarded those while the API reported 200. Code can
    // also opt out explicitly via the filter below.
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        if ( false === strpos( $incoming, '<!-- wp:' ) ) {
            return $data;
        }
        if ( apply_filters( 'ai_site_importer_allow_rest_markup_update', false, $post_id ) ) {
            return $data;
        }
    }

    $data['post_content'] = $stored;

    set_transient(
        'ai_site_importer_markup_kept_' . get_current_user_id(),
        (int) $post_id,
        60
    );

    return $data;
}

/**
 * Say so before it happens, on the screen where it could.
 */
add_action( 'edit_form_top', 'ai_site_importer_native_editor_notice' );
function ai_site_importer_native_editor_notice( $post ) {
    if ( ! $post instanceof WP_Post || ! get_post_meta( $post->ID, '_ai_site_importer_page', true ) ) {
        return;
    }

    printf(
        '<div class="notice notice-info inline" style="margin:12px 0;"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
        esc_html__( 'This page was imported as a complete HTML document.', 'ai-site-importer' ),
        esc_html__( 'SEO settings here save normally. Changes to the page content do not: the design is kept exactly as it is and is edited in the visual editor.', 'ai-site-importer' ),
        esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $post->ID ) ),
        esc_html__( 'Open the visual editor', 'ai-site-importer' )
    );
}

/**
 * And say so afterwards, when a save actually was pinned.
 */
add_action( 'admin_notices', 'ai_site_importer_markup_kept_notice' );
function ai_site_importer_markup_kept_notice() {
    $user_id = get_current_user_id();
    $post_id = (int) get_transient( 'ai_site_importer_markup_kept_' . $user_id );
    if ( ! $post_id ) {
        return;
    }

    delete_transient( 'ai_site_importer_markup_kept_' . $user_id );

    printf(
        '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
        esc_html__( 'Saved. Your SEO settings were stored, and the imported page design was kept exactly as it was.', 'ai-site-importer' ),
        esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $post_id ) ),
        esc_html__( 'Edit the design in the visual editor', 'ai-site-importer' )
    );
}

/**
 * v6.6.0: proactive shared header/footer health warning.
 *
 * The Templates screen has always carried a diagnostics panel, but nobody
 * opens it until something visibly breaks. This surfaces the same
 * AI_Site_Importer_Parts::diagnostics() findings as an admin warning with a
 * direct link to the repair tools. The dismissal is keyed to the exact
 * issue set, so new problems re-surface the notice on their own.
 */
add_action( 'admin_notices', 'ai_site_importer_parts_health_notice' );
function ai_site_importer_parts_health_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
        return;
    }
    // Only warn while the shared parts are actually in use.
    if ( ! AI_Site_Importer_Parts::is_active( 'header' ) && ! AI_Site_Importer_Parts::is_active( 'footer' ) ) {
        return;
    }
    $issues = AI_Site_Importer_Parts::diagnostics();
    if ( empty( $issues ) ) {
        delete_option( 'ai_site_importer_parts_notice_dismissed' );
        return;
    }
    $hash = md5( wp_json_encode( $issues ) );
    if ( get_option( 'ai_site_importer_parts_notice_dismissed', '' ) === $hash ) {
        return;
    }
    ?>
    <div class="notice notice-warning">
        <p><strong><?php esc_html_e( 'SiteMirror: your shared header/footer needs attention.', 'ai-site-importer' ); ?></strong></p>
        <ul style="list-style:disc; margin-left:18px;">
            <?php foreach ( array_slice( $issues, 0, 3 ) as $issue ) : ?>
                <li><?php echo esc_html( $issue ); ?></li>
            <?php endforeach; ?>
            <?php if ( count( $issues ) > 3 ) : ?>
                <li><?php printf( esc_html__( '&hellip;and %d more.', 'ai-site-importer' ), count( $issues ) - 3 ); ?></li>
            <?php endif; ?>
        </ul>
        <p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-site-templates' ) ); ?>" class="button button-primary button-small"><?php esc_html_e( 'Open Templates & repair', 'ai-site-importer' ); ?></a>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ai_site_importer_dismiss_parts_notice' ), 'ai_site_importer_dismiss_parts_notice' ) ); ?>" class="button button-small" style="margin-left:6px;"><?php esc_html_e( 'Dismiss', 'ai-site-importer' ); ?></a>
        </p>
    </div>
    <?php
}

add_action( 'admin_post_ai_site_importer_dismiss_parts_notice', 'ai_site_importer_dismiss_parts_notice' );
function ai_site_importer_dismiss_parts_notice() {
    if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'ai_site_importer_dismiss_parts_notice' ) ) {
        wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
    }
    if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
        $issues = AI_Site_Importer_Parts::diagnostics();
        if ( ! empty( $issues ) ) {
            update_option( 'ai_site_importer_parts_notice_dismissed', md5( wp_json_encode( $issues ) ), false );
        }
    }
    wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
    exit;
}

/* ==========================================================================
   REDIRECT raw uploads static .html files to native WordPress Page permalinks
   ========================================================================== */
add_action( 'init', 'ai_site_importer_redirect_raw_uploads_html', 1 );
function ai_site_importer_redirect_raw_uploads_html() {
    if ( is_admin() ) {
        return;
    }
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
    if ( empty( $request_uri ) ) {
        return;
    }

    if ( strpos( $request_uri, 'imported-sites/' ) !== false && preg_match( '/\.html?($|\?|#)/i', $request_uri ) ) {
        $parsed_path = wp_parse_url( $request_uri, PHP_URL_PATH );
        $filename = pathinfo( $parsed_path, PATHINFO_FILENAME );

        if ( ! empty( $filename ) ) {
            $slug = ( strtolower( $filename ) === 'index' ) ? 'home' : sanitize_title( $filename );
            $page = get_page_by_path( $slug );

            if ( ! $page ) {
                $query = new WP_Query( array(
                    'post_type'      => 'page',
                    'post_status'    => 'publish',
                    'posts_per_page' => 1,
                    'meta_query'     => array(
                        array(
                            'key'     => '_ai_site_importer_page',
                            'value'   => '1',
                            'compare' => '=',
                        ),
                    ),
                ) );
                if ( $query->have_posts() ) {
                    foreach ( $query->posts as $p ) {
                        $source_file = get_post_meta( $p->ID, '_ai_site_importer_source_file', true );
                        if ( strtolower( pathinfo( $source_file, PATHINFO_FILENAME ) ) === strtolower( $filename ) ) {
                            $page = $p;
                            break;
                        }
                    }
                }
            }

            if ( $page && isset( $page->ID ) ) {
                $permalink = get_permalink( $page->ID );
                if ( $permalink ) {
                    wp_redirect( $permalink, 301 );
                    exit;
                }
            }
        }
    }
}

/* ==========================================================================
   AUTO-FIX existing imported page content links in DB
   ========================================================================== */
add_action( 'admin_init', 'ai_site_importer_fix_existing_page_links' );
function ai_site_importer_fix_existing_page_links() {
    $pages = get_posts( array(
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'meta_key'       => '_ai_site_importer_page',
        'meta_value'     => '1',
    ) );

    if ( empty( $pages ) ) {
        return;
    }

    $file_mapping = array();
    foreach ( $pages as $p ) {
        $source_file = get_post_meta( $p->ID, '_ai_site_importer_source_file', true );
        $filename    = strtolower( pathinfo( $source_file ? $source_file : $p->post_name, PATHINFO_FILENAME ) );
        $file_mapping[ $filename ] = get_permalink( $p->ID );
        $file_mapping[ $p->post_name ] = get_permalink( $p->ID );
    }

    foreach ( $pages as $p ) {
        $content = $p->post_content;
        $updated = false;

        $new_content = preg_replace_callback(
            '/href=["\']([^"\']*imported-sites\/[^"\']*\.html?(\?[^"\']*)?(#[^"\']*)?)["\']/i',
            function( $matches ) use ( $file_mapping, &$updated ) {
                $raw_url = $matches[1];
                $parsed  = wp_parse_url( $raw_url );
                $path    = isset( $parsed['path'] ) ? $parsed['path'] : '';
                $query   = isset( $parsed['query'] ) ? '?' . $parsed['query'] : '';
                $frag    = isset( $parsed['fragment'] ) ? '#' . $parsed['fragment'] : '';
                $fname   = strtolower( pathinfo( $path, PATHINFO_FILENAME ) );
                if ( isset( $file_mapping[ $fname ] ) ) {
                    $updated = true;
                    return 'href="' . esc_url( $file_mapping[ $fname ] . $query . $frag ) . '"';
                }
                return $matches[0];
            },
            $content
        );

        if ( $updated && $new_content !== $content ) {
            wp_update_post( array(
                'ID'           => $p->ID,
                'post_content' => wp_slash( $new_content ),
            ) );
        }
    }
}

/* ==========================================================================
   BLOG ARTICLE TEMPLATE - one consistent design for every post, whether it
   arrived with an imported site or was written later in WordPress.
   Runs at priority 0, ahead of the exact-copy renderer, because when
   "apply to imported posts" is enabled it has to be able to claim those
   posts too. should_render() declines imported posts unless that setting
   is on, so by default the exact-copy renderer still handles them.
   ========================================================================== */
add_action( 'template_redirect', 'ai_site_importer_maybe_render_article', 0 );
function ai_site_importer_maybe_render_article() {
    if ( ! class_exists( 'AI_Site_Importer_Article_Template' ) ) {
        return;
    }
    if ( AI_Site_Importer_Article_Template::should_render() ) {
        AI_Site_Importer_Article_Template::render();
    }
}

/* ==========================================================================
   FRONTEND RENDERING – exact copy for ZIP-imported sites
   ========================================================================== */
/**
 * Swap the global header/footer placeholders for the shared markup.
 *
 * Runs on the_content rather than inside the renderer, so every path that
 * prints an imported page - the standalone renderer, the blog article
 * template, the editor iframe - gets the shared parts without duplicating
 * the logic.
 */
add_filter( 'the_content', 'ai_site_importer_inject_parts', 9 );
function ai_site_importer_inject_parts( $content ) {
    if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
        return $content;
    }
    if ( false === strpos( $content, '<!--ais-part:' ) ) {
        return $content;
    }

    return AI_Site_Importer_Parts::inject( $content );
}

/**
 * Older editor saves may contain canvas-only attributes. Remove them at
 * render time so public visitors can never edit or drag imported page text.
 */
add_filter( 'the_content', 'ai_site_importer_strip_public_editor_state', 8 );
function ai_site_importer_strip_public_editor_state( $content ) {
    if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
        return $content;
    }

    $is_edit_mode = AI_Site_Importer_Access::canvas();
    if ( $is_edit_mode ) {
        return $content;
    }

    $page_id = ! empty( $GLOBALS['ai_site_importer_rendering_page_id'] )
        ? (int) $GLOBALS['ai_site_importer_rendering_page_id']
        : get_queried_object_id();
    if ( ! $page_id || ! get_post_meta( $page_id, '_ai_site_importer_page', true ) ) {
        return $content;
    }

    return AI_Site_Importer_Parts::strip_editor_attributes( $content );
}

/**
 * The editor assets are loaded by wp_head() only for an authorized editor
 * iframe. Remove old copies that were mistakenly saved in imported <head>s.
 */
function ai_site_importer_strip_saved_editor_assets( $head_content ) {
    $head_content = (string) $head_content;

    // Cheap check first: the expensive pattern below uses nested quantifiers,
    // which PCRE can abandon on a large head - and running it at all when
    // there is nothing to strip is pure risk for no benefit.
    if ( false === strpos( $head_content, 'editor-iframe' ) && false === strpos( $head_content, 'editor-elements-registry' ) ) {
        return $head_content;
    }

    return ai_site_importer_safe_replace(
        '#<script\b(?:(?!</script>).)*(?:editor-iframe|editor-elements-registry)(?:(?!</script>).)*</script\s*>|<link\b[^>]*(?:editor-iframe|editor-elements-registry)[^>]*>#is',
        '',
        $head_content
    );
}

/**
 * Upgrade existing imports once they are opened in wp-admin. New imports are
 * linked during import; this brings older sites into the same shared-header
 * model without requiring the user to open and save each page.
 */
add_action( 'admin_init', 'ai_site_importer_migrate_existing_global_header' );
function ai_site_importer_migrate_existing_global_header() {
    if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'AI_Site_Importer_Parts' ) ) {
        return;
    }

    // This rewrites stored page markup, so it runs once per released version
    // rather than on every single wp-admin request. Re-running it constantly
    // gave a transient failure unlimited chances to corrupt a page.
    // A workspace-only update must not run the same markup migration on imported pages again.
    if ( in_array( get_option( 'ai_site_importer_migrated' ), array( '8.4.0', '8.4.1', '8.5.0', AI_SITE_IMPORTER_VERSION ), true ) ) {
        return;
    }

    $source_id = (int) get_option( 'page_on_front' );
    if ( ! $source_id || ! get_post_meta( $source_id, '_ai_site_importer_page', true ) ) {
        $page_ids = AI_Site_Importer_Parts::imported_page_ids();
        $source_id = ! empty( $page_ids ) ? (int) reset( $page_ids ) : 0;
    }

    if ( $source_id ) {
        AI_Site_Importer_Parts::ensure_global_header( $source_id );
    }

    $parts = AI_Site_Importer_Parts::get_all();
    foreach ( AI_Site_Importer_Parts::names() as $which ) {
        $part_html = $parts[ $which ]['html'];
        $clean_part_html = AI_Site_Importer_Parts::restore_boolean_data_attributes( $part_html );
        if ( $clean_part_html !== $part_html && ai_site_importer_safe_to_replace( $part_html, $clean_part_html ) ) {
            AI_Site_Importer_Parts::save( $which, $clean_part_html, $parts[ $which ]['enabled'] );
        }
    }

    foreach ( AI_Site_Importer_Parts::imported_page_ids() as $page_id ) {
        $head = (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
        $clean_head = AI_Site_Importer_Parts::restore_boolean_data_attributes(
            ai_site_importer_strip_saved_editor_assets( $head )
        );
        if ( $clean_head !== $head && ai_site_importer_safe_to_replace( $head, $clean_head ) ) {
            update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $clean_head ) );
        }

        $content = (string) get_post_field( 'post_content', $page_id );
        $clean_content = AI_Site_Importer_Parts::restore_boolean_data_attributes(
            AI_Site_Importer_Parts::strip_editor_attributes( $content )
        );
        if ( $clean_content !== $content && ai_site_importer_safe_to_replace( $content, $clean_content ) ) {
            wp_update_post( array(
                'ID'           => $page_id,
                'post_content' => wp_slash( $clean_content ),
            ) );
        }
    }

    update_option( 'ai_site_importer_migrated', AI_SITE_IMPORTER_VERSION, false );
}

/**
 * v6.5.1 one-time data repairs. Runs once per install - these fix stored
 * data, and fixed data stays fixed.
 *
 * 1. Template slots that claimed "New Page from Code" pages (a page
 *    literally named "blog" auto-matched the archive slot) are cleared;
 *    those assignments noindexed the pages at their own URLs.
 * 2. Pages stranded in isolated manual_* sessions (every "New Page from
 *    Code" page used to get its own) join the primary session, so the
 *    shared header/footer, Rebuild, and the template routes see them.
 * 3. A stored shared header that is really a breadcrumb/pagination nav is
 *    backed up as the previous revision and dropped, so the next save can
 *    adopt a real header.
 */
add_action( 'admin_init', 'ai_site_importer_migrate_651' );
function ai_site_importer_migrate_651() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( get_option( 'ai_site_importer_migrated_651' ) ) {
        return;
    }

    if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
        foreach ( array_keys( AI_Site_Importer_Templates::slots() ) as $slot ) {
            $page_id = AI_Site_Importer_Templates::get_slot_page( $slot );
            if ( $page_id && 'created-from-code' === get_post_meta( $page_id, '_ai_site_importer_source_file', true ) ) {
                AI_Site_Importer_Templates::set_slot_page( $slot, 0 );
            }
        }
    }

    if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
        AI_Site_Importer_Parts::repair_isolated_sessions();

        $sessions = get_option( AI_Site_Importer_Parts::OPTION_SESSIONS, array() );
        if ( is_array( $sessions ) ) {
            $prev    = get_option( AI_Site_Importer_Parts::OPTION_PREVIOUS, array() );
            $changed = false;
            foreach ( $sessions as $session => $parts ) {
                if ( ! is_array( $parts ) || empty( $parts['header']['html'] ) ) {
                    continue;
                }
                if ( AI_Site_Importer_Parts::looks_like_page_furniture( (string) $parts['header']['html'] ) ) {
                    // Back it up first: a wrong guess here must be undoable.
                    if ( ! is_array( $prev ) ) {
                        $prev = array();
                    }
                    $prev[ $session ]['header'] = $parts['header'];
                    unset( $sessions[ $session ]['header'] );
                    $changed = true;
                }
            }
            if ( $changed ) {
                update_option( AI_Site_Importer_Parts::OPTION_PREVIOUS, $prev, false );
                update_option( AI_Site_Importer_Parts::OPTION_SESSIONS, $sessions, false );
            }
        }
    }

    update_option( 'ai_site_importer_migrated_651', 1, false );
}

/**
 * Guards a cleanup rewrite before it reaches the database.
 *
 * A cleanup pass is only ever meant to remove a few attributes. If the result
 * is empty, or has lost a serious share of the original, something upstream
 * failed rather than cleaned - and writing it would destroy the page's head
 * or its markup with no way back.
 *
 * @param string $original
 * @param string $cleaned
 * @return bool Whether the rewrite is safe to store.
 */
function ai_site_importer_safe_to_replace( $original, $cleaned ) {
    $original = (string) $original;
    $cleaned  = (string) $cleaned;

    if ( '' === trim( $original ) ) {
        return true;
    }
    if ( '' === trim( $cleaned ) ) {
        return false;
    }

    return strlen( $cleaned ) >= ( strlen( $original ) * 0.5 );
}

/**
 * preg_replace that hands the original back on failure.
 *
 * An imported <head> can be enormous - AI builders inline entire frameworks -
 * and PCRE gives up on a big subject by returning null, not by raising
 * anything. Assigning that null straight back is how a page silently loses
 * its whole stylesheet: the markup is still there, nothing is styled, and no
 * error is logged anywhere.
 *
 * @param string $pattern
 * @param string $replacement
 * @param string $subject
 * @param int    $limit
 * @param bool   $failed  Set to true when the pattern could not be applied.
 * @return string
 */
function ai_site_importer_safe_replace( $pattern, $replacement, $subject, $limit = -1, &$failed = null ) {
    $result = preg_replace( $pattern, $replacement, (string) $subject, $limit );

    if ( null === $result || PREG_NO_ERROR !== preg_last_error() ) {
        $failed = true;
        return (string) $subject;
    }

    $failed = false;
    return $result;
}

add_action( 'template_redirect', 'ai_site_importer_render_imported_page', 1 );
function ai_site_importer_render_imported_page() {
    if ( ! is_singular( array( 'page', 'post' ) ) ) {
        return;
    }

    $page_id = get_queried_object_id();
    if ( ! get_post_meta( $page_id, '_ai_site_importer_page', true ) ) {
        return;
    }

    // Cart, checkout and account pages have work to do first: log out, save an
    // address, load the payment methods. WooCommerce does that at 10.
    if ( function_exists( 'is_checkout' ) && 20 !== $GLOBALS['wp_filter']['template_redirect']->current_priority() && ( is_cart() || is_checkout() || is_account_page() ) ) {
        add_action( 'template_redirect', 'ai_site_importer_render_imported_page', 20 );
        return;
    }

    ai_site_importer_output_page_document( $page_id, array( 'use_loop' => true ) );
}

/**
 * Runs a page's content through the content filters.
 *
 * Split out of the renderer because the body now has to be built before the
 * head is printed: shortcodes enqueue their CSS and JavaScript while they
 * render, and nothing of that would reach a head that had already gone out.
 *
 * @return string
 */
/**
 * Before 15.9.0 a save could store scripts that WordPress prints at the end of
 * the page anyway, so they ran twice. Leaves out exactly those: same handle,
 * same file, and about to be printed by WordPress itself.
 */
function ai_site_importer_drop_saved_footer( $html ) {
    if ( ! preg_match( '~<script\b[^>]*\bid=["\'][^"\']+-js["\']~', $html ) ) {
        return $html;
    }
    $gone = array();
    $html = preg_replace_callback( '~<script\b([^>]*)>\s*</script\s*>\s*~i', static function ( $m ) use ( &$gone ) {
        $id  = (string) AI_Site_Importer_Html::attr( $m[1], 'id' );
        $src = (string) AI_Site_Importer_Html::attr( $m[1], 'src' );
        $h   = substr( $id, 0, -3 );
        if ( '-js' !== substr( $id, -3 ) || '' === $src || empty( wp_scripts()->registered[ $h ]->src ) || ! ( wp_script_is( $h, 'enqueued' ) || wp_script_is( $h, 'done' ) ) ) {
            return $m[0];
        }
        $path = static function ( $u ) { return (string) wp_parse_url( $u, PHP_URL_PATH ); };
        if ( $path( $src ) !== $path( wp_scripts()->registered[ $h ]->src ) ) {
            return $m[0];
        }
        $gone[ $h ] = 1;
        return '';
    }, $html ) ?? $html;
    foreach ( array_keys( $gone ) as $h ) {
        $html = preg_replace( '~<script\b[^>]*\bid=["\']' . preg_quote( $h, '~' ) . '-js-(?:extra|before|after|translations)["\'][^>]*>.*?</script\s*>\s*~is', '', $html ) ?? $html;
    }
    return $html;
}

/** Kept for code that called it before 15.9.0. */
function smwp_live_fields( $html, $id ) {
    return AI_Site_Importer_Live::fill( $html, $id );
}

function ai_site_importer_render_document_body( $page_id, $post, $args ) {
    if ( null !== $args['content'] ) {
        // A template borrowing this page's shell rather than its content.
        // Still filtered, so the shared header and footer placeholders in it
        // are replaced exactly as they are on any other page.
        return apply_filters( 'the_content', $args['content'] );
    }

    if ( ! empty( $args['use_loop'] ) ) {
        ob_start();
        while ( have_posts() ) {
            the_post();
            the_content();
        }
        return (string) ob_get_clean();
    }

    // No main-query post to loop over (404, search, maintenance...), so run
    // this page through the same content filters by hand.
    $original_post   = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
    $GLOBALS['post'] = $post;
    setup_postdata( $post );
    $body_html = apply_filters( 'the_content', $post->post_content );
    wp_reset_postdata();
    $GLOBALS['post'] = $original_post;

    return (string) $body_html;
}

/**
 * The robots meta tag for the plugin's noindex routes (404, search,
 * maintenance, coming soon). Matches the format Rank Math prints -
 * including max-image-preview - so crawler tooling and SEO audits see one
 * consistent tag shape across the site instead of two dialects.
 *
 * @return string
 */
function ai_site_importer_robots_noindex_tag() {
    return '<meta name="robots" content="noindex, follow, max-image-preview:large" />';
}

/**
 * Prints one imported page as a complete standalone HTML document.
 *
 * Pulled out of the singular renderer so every surface that has to show an
 * imported design can reuse it: the ordinary page view, and the template
 * slots (404, search, maintenance, ...) where WordPress has no matching
 * post in the main query at all.
 *
 * @param int   $page_id The imported page to print.
 * @param array $args    use_loop - the main query already holds this page.
 *                       status   - HTTP status header to send first.
 *                       tokens   - placeholder => replacement pairs applied
 *                                  to the rendered body.
 *                       content  - markup to print instead of the page's own,
 *                                  inside that page's exact head and body tag.
 *                       extra_head - markup appended to the head.
 *                       title    - replaces the page's own <title>.
 *                       about    - what the page is about when it only lends its
 *                                  design: url, title, description, image.
 *                       noindex  - add a noindex tag and drop the borrowed
 *                                  page's canonical and social meta.
 *                       exit     - stop the request afterwards (default true).
 */
function ai_site_importer_output_page_document( $page_id, $args = array() ) {
    $page_id = (int) $page_id;
    $post    = $page_id ? get_post( $page_id ) : null;
    if ( ! $post ) {
        return false;
    }

    $args = array_merge( array(
        'use_loop'   => false,
        'status'     => 0,
        'tokens'     => array(),
        'content'    => null,
        'extra_head' => '',
        'title'      => '',
        'about'      => null,
        'noindex'    => false,
        'exit'       => true,
        'cache'      => false,
    ), $args );

    // v6.5.1: an unpublished page must never reach the public document.
    // The singular path is normally protected by the main query, but
    // template routes render by page ID and bypass that check entirely -
    // which is how a Draft page kept answering 200 on its URL. Returning
    // false lets the caller fall through to WordPress's default handling
    // (or a built-in design). Editors keep their access: edit mode, the
    // template preview screen, and WordPress's own preview.
    $is_edit_mode_early = AI_Site_Importer_Access::canvas();
    $can_view_unpublished = $is_edit_mode_early
        || ( isset( $_GET['ais_preview_template'] ) && AI_Site_Importer_Access::full() )
        || ( ( is_preview() || isset( $_GET['preview'] ) ) && current_user_can( 'edit_post', $page_id ) );
    if ( 'publish' !== $post->post_status && ! $can_view_unpublished ) {
        unset( $GLOBALS['ai_site_importer_rendering_page_id'] );
        return false;
    }

    // Filters such as the public editor-state stripper key off the queried
    // object. On a 404 or search request there isn't one, so tell them which
    // page is actually being printed.
    $GLOBALS['ai_site_importer_rendering_page_id'] = $page_id;

    // The toolbar stays for signed-in users; only the editor canvas hides it.
    if ( $is_edit_mode_early ) {
        show_admin_bar( false );
    }

    if ( $args['status'] ) {
        status_header( (int) $args['status'] );
        nocache_headers();
    }

    // A cached 404 or maintenance page is indistinguishable from a broken
    // one: the fix ships, the visitor keeps getting yesterday's HTML. Every
    // major page cache honours these two constants.
    if ( ! $args['cache'] && ( $args['status'] || null !== $args['content'] ) ) {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
            define( 'DONOTCACHEOBJECT', true );
        }
    }

    // A copied page whose own program still runs is printed as it came.
    if ( null === $args['content'] && ! $args['tokens'] && ! $args['noindex'] && ! $args['about'] && AI_Site_Importer_Living::show( $page_id ) ) {
        if ( $args['exit'] ) {
            exit;
        }
        return true;
    }

    AI_Site_Importer_Quiet::begin( $page_id );
    $mirror_layout = '1' === get_post_meta( $page_id, '_smwp_keep_layout', true );
    $head_content = get_post_meta( $page_id, '_ai_site_importer_head', true );
    $body_attrs   = get_post_meta( $page_id, '_ai_site_importer_body_attrs', true );
    $is_rtl       = ( get_post_meta( $page_id, '_ai_site_importer_rtl', true ) === '1' || strpos( (string) $body_attrs, 'dir="rtl"' ) !== false );

    remove_filter( 'the_content', 'wpautop' );
    remove_filter( 'the_content', 'wptexturize' );

    $is_edit_mode = AI_Site_Importer_Access::canvas();

    // A page holding a shortcode needs the asset pipeline this renderer
    // otherwise skips, and the plugins behind those shortcodes enqueue on
    // wp_enqueue_scripts - before any content is rendered. So the decision
    // has to be made here, and the body has to be built before the head is
    // printed, or the queue would still be empty when the styles go out.
    $shortcode_mode = false;
    if ( ! $is_edit_mode && class_exists( 'AI_Site_Importer_Shortcodes' ) ) {
        $shortcode_mode = AI_Site_Importer_Shortcodes::page_has_shortcode( $page_id, (string) $args['content'] );
        if ( $shortcode_mode ) {
            AI_Site_Importer_Shortcodes::prime();
        }
    }

    $body_html = ai_site_importer_render_document_body( $page_id, $post, $args );
    $body_html = AI_Site_Importer_Chrome::apply( $body_html, $page_id );
    $body_html = AI_Site_Importer_Blog::fill( $body_html, $is_edit_mode || is_user_logged_in() && current_user_can( 'edit_post', $page_id ) );

    if ( ! $is_edit_mode ) {
        // v15.9.0: what this visitor may see, and the values of this page.
        $body_html = AI_Site_Importer_Live::conditions( $body_html );
        $body_html = AI_Site_Importer_Live::fill( $body_html, AI_Site_Importer_Live::context( $page_id ) );
        $body_html = AI_Site_Importer_Screens::pictures( $body_html );
    }

    $smx_features = null;
    if ($is_edit_mode || strpos($body_html, 'data-smx=') !== false || strpos($head_content,'smx-runtime')!==false || strpos($head_content,'smx-style')!==false) {
        // Recreate only the required styles and handlers after an import.
        $head_content = preg_replace('~<(style|script)\b[^>]*\bid=["\x27]smx-(?:runtime|style)["\x27][^>]*>.*?</\1\s*>~is','',$head_content) ?? $head_content;
        require_once AI_SITE_IMPORTER_PATH.'includes/studio-widgets.php';
        $smx_features = smx_prepare_document($body_html,$is_edit_mode);
    }

    $body_html = AI_Site_Importer_Shop::fill( $body_html, $is_edit_mode );

    // These documents keep their stylesheets in the body, beside the markup
    // each one dresses, so the browser paints the first content long before
    // the last rule has arrived - the flash of unstyled text. Lifting them
    // into the head means every rule is parsed before the first pixel.
    //
    // Not in edit mode: the visual editor addresses elements by their
    // position in the body, and there is no flash to fix on an admin screen.
    $hoisted_css = '';
    if ( ! $mirror_layout && ! $is_edit_mode && class_exists( 'AI_Site_Importer_Style_Hoist' ) ) {
        $hoisted = AI_Site_Importer_Style_Hoist::extract( $body_html );
        if ( '' !== $hoisted['css'] ) {
            $body_html   = $hoisted['body'];
            $hoisted_css = $hoisted['css'];
        }
    }

    $shortcode_head = $shortcode_mode ? AI_Site_Importer_Shortcodes::head_assets() : '';

    $safe_mode = AI_Site_Importer_Canvas::safe_mode( $is_edit_mode );
    if ( $safe_mode ) {
        $head_content = AI_Site_Importer_Canvas::pause( (string) $head_content );
        $body_html    = AI_Site_Importer_Canvas::pause( (string) $body_html );
    }

    $html_attrs = get_language_attributes();
    $original_root = get_post_meta( $page_id, '_smwp_html_attributes', true );
    if ( is_array( $original_root ) ) {
        $html_attrs = '';
        if ( empty( $original_root['lang'] ) ) $original_root['lang'] = get_bloginfo( 'language' );
        foreach ( $original_root as $name => $value ) {
            if ( ! is_string( $value ) || ! preg_match( '/^(?:class|id|lang|dir|style|data-[a-z0-9_.:-]+)$/D', $name ) ) continue;
            $html_attrs .= ' ' . $name . '="' . esc_attr( $value ) . '"';
        }
        $html_attrs = trim( $html_attrs );
    }
    if ( $is_rtl && ! preg_match( '/(?:^|\\s)dir=/', $html_attrs ) ) {
        $html_attrs .= ' dir="rtl"';
    }

    echo "<!DOCTYPE html>\n";
    echo "<html " . $html_attrs . ">\n";
    echo "<head>\n";
    $scaled = ! $is_edit_mode && AI_Site_Importer_Site_Style::active();
    if ( $scaled ) {
        ob_start();
    }
    echo "<meta charset=\"UTF-8\">\n";

    // Without this a phone renders the page at a notional 980px and scales
    // the result down, so every max-width media query in the imported CSS
    // stays unmatched and a fully responsive design still arrives as the
    // desktop layout. Only added when the page has not brought its own.
    if ( false === stripos( (string) $head_content, 'name="viewport"' )
        && false === stripos( (string) $head_content, "name='viewport'" ) ) {
        echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
    }
    // v6.6.0: the plugin's own stylesheets moved below, after wp_head() -
    // see the reordered tail of this function.
    $head_content = AI_Site_Importer_Parts::restore_boolean_data_attributes(
        ai_site_importer_strip_saved_editor_assets( $head_content )
    );
    if ( class_exists( 'AI_Site_Importer_Cache' ) ) {
        $head_content = AI_Site_Importer_Cache::version_assets( $head_content );
    }

    // When another page's head is borrowed wholesale - which is how a
    // template keeps the site's real stylesheets, fonts and scripts - the
    // tags that identify that page as itself have to come back out, or the
    // 404 claims to be the homepage to Google and to every share preview.
    if ( $args['noindex'] || $args['about'] ) {
        $head_content = ai_site_importer_safe_replace( '#<link\b[^>]*rel=["\']?(canonical|alternate|shortlink|prev|next)["\']?[^>]*>#is', '', $head_content );
        $head_content = ai_site_importer_safe_replace( '#<meta\b[^>]*(property=["\']og:|name=["\']twitter:|name=["\']description|name=["\']robots)[^>]*>#is', '', $head_content );
        $head_content = ai_site_importer_safe_replace( '#<script\b[^>]*application/ld\+json[^>]*>.*?</script\s*>#is', '', $head_content );
    }

    // v6.5.1: wp_head() now runs for visitors too (see below), so an active
    // SEO plugin prints its own tags live. The stale tags the imported file
    // brought are stripped and the stored-tags fallback is skipped, so
    // nothing prints twice. With no SEO plugin active the stored values
    // remain the only SEO the page gets, exactly as before.
    $seo_tags        = '';
    $live_seo_active = class_exists( 'AI_Site_Importer_SEO' ) && '' !== AI_Site_Importer_SEO::active()['key'];
    if ( class_exists( 'AI_Site_Importer_SEO' ) ) {
        if ( $live_seo_active ) {
            $head_content = AI_Site_Importer_SEO::strip_existing( $head_content );
        } elseif ( $args['about'] ) {
            // A product or article in a design of its own: its own address and name.
            remove_action( 'wp_head', 'rel_canonical' );
            $seo_tags = AI_Site_Importer_Templates::about_tags( $args['about'] );
        } elseif ( '' === $args['title'] && ! $args['noindex'] && AI_Site_Importer_SEO::has_data( $page_id ) ) {
            $head_content = AI_Site_Importer_SEO::strip_existing( $head_content );
            $seo_tags     = AI_Site_Importer_SEO::head_tags( $page_id );
        }
    }

    // v6.5.1: noindex applies only to special route rendering (404, search,
    // maintenance, coming soon) via the explicit 'noindex' arg those routes
    // pass. A template page at its own singular permalink is an ordinary
    // page and must not inherit the slot's noindex - that inheritance is
    // what noindexed user pages at their own URLs.
    $template_noindex = ! empty( $args['noindex'] );
    if ( $template_noindex && '' !== $seo_tags ) {
        // The stored fallback defers to the template decision: one robots
        // tag, never two, never conflicting.
        $seo_tags = ai_site_importer_safe_replace( '#<meta[^>]+name=["\']robots["\'][^>]*>#i', '', $seo_tags );
    }

    if ( '' !== $args['title'] ) {
        if ( $live_seo_active ) {
            // The live SEO plugin prints the title on wp_head(); keeping
            // the borrowed page's title here would print it twice.
            $head_content = ai_site_importer_safe_replace( '#<title\b[^>]*>.*?</title\s*>#is', '', $head_content );
        } else {
            $new_title = '<title>' . esc_html( $args['title'] ) . '</title>';
            $retitled  = ai_site_importer_safe_replace( '#<title\b[^>]*>.*?</title\s*>#is', $new_title, $head_content, 1, $title_failed );
            if ( ! $title_failed && $retitled !== $head_content ) {
                $head_content = $retitled;
            } else {
                $head_content = $new_title . "\n" . $head_content;
            }
        }
    }

    // The shared header and footer are markup only. On these templates the
    // rules that dress them sit in the same file as the markup, so a page
    // written without a header of its own has none of them - which is an
    // unstyled logo the height of the viewport. Printed before the page's own
    // stylesheet so that a page which does have the rules still wins.
    if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
        $part_styles = AI_Site_Importer_Parts::style_tags( $page_id );
        if ( '' !== $part_styles ) {
            echo $part_styles . "\n";
        }
    }

    $head_content = apply_filters( 'smwp_document_head', $head_content, $page_id, $args );
    echo $head_content . "\n";
    // v13.1.0: a page built here, or imported without a <title>, still needs
    // one for the browser tab and search results.
    if ( ! $live_seo_active && false === stripos( $head_content . $seo_tags, '<title' ) ) {
        remove_action( 'wp_head', '_wp_render_title_tag', 1 );
        remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
        $heading = get_the_title( $page_id );
        $site    = get_bloginfo( 'name' );
        echo '<title>' . esc_html( wp_strip_all_tags( $heading . ( '' !== $heading && '' !== $site ? ' – ' : '' ) . $site ) ) . "</title>\n";
    }
    // The 2 and 3 column rows carry inline column tracks, which no stylesheet can
    // collapse without !important. Zero specificity, so a layout chosen in the
    // editor's Phone view still wins.
    if ( false !== strpos( $body_html, 'ai-added-section' ) ) {
        echo '<style id="ais-row-stack">@media(max-width:640px){:where(.ai-added-section>.ai-container[style*="1fr 1fr"]){grid-template-columns:minmax(0,1fr)!important}}</style>' . "\n";
    }
    if ( '' !== $seo_tags ) {
        echo $seo_tags;
    }

    // v6.6.0: wp_head() moved up, right after the page's own head. The
    // document <title> and every SEO plugin's tags (Rank Math et al.) now
    // print before the plugin's own stylesheets - the order validators and
    // search engines expect. The plugin's styles come after, so they also
    // win the cascade over anything enqueued through wp_head().
    //
    // v6.5.1: wp_head() runs for visitors too, not just edit mode. SEO
    // plugins, Customizer "Additional CSS", and anything else that renders
    // through the hook finally work on these pages. The active theme's own
    // styles/scripts are stripped first (priority 7 runs after plugins
    // enqueue at 1 and before anything prints at 8) so the theme cannot
    // restyle the imported design; the plugin's own assets are untouched.
    if ( ! $is_edit_mode ) {
        add_action( 'wp_head', 'ai_site_importer_strip_theme_assets', 7 );
        // SiteMirror already captured the source theme's CSS, including its block styles.
        // Keep wp_head() for SEO and plugins, without adding a second theme to this document.
        if ( $mirror_layout ) {
            remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
            remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles_custom_css' );
            remove_action( 'wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles' );
            remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
            remove_action( 'wp_head', 'wp_print_font_faces', 50 );
            remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
            add_action( 'wp_head', static function () {
                foreach ( array( 'global-styles', 'classic-theme-styles', 'wp-block-library', 'wp-block-library-theme' ) as $handle ) wp_dequeue_style( $handle );
            }, 7 );
        }
    }
    if ( ! $is_edit_mode ) {
        AI_Site_Importer_Sites::light( $body_html );
    }
    $copied = ! $is_edit_mode && AI_Site_Importer_Copier::alone( $page_id ); // An exact copy brings every rule it needs.
    ob_start();
    wp_head();
    $wp_head_out = (string) ob_get_clean();
    if ( false === stripos( $wp_head_out . $head_content . $seo_tags, '<title' ) && ( $live_seo_active || '' !== $args['title'] ) ) {
        // With a block theme an SEO plugin leaves printing the title to the theme's
        // template, which these pages do not use. Its filters still give the title.
        $name = $live_seo_active ? trim( wp_get_document_title() ) : '';
        echo '<title>' . ( '' !== $name ? esc_html( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) : esc_html( wp_strip_all_tags( '' !== $args['title'] ? $args['title'] : get_the_title( $page_id ) . ' – ' . get_bloginfo( 'name' ) ) ) ) . "</title>\n";
    }
    echo $wp_head_out;

    // Global design tokens. Stylesheet order does not affect var()
    // resolution, so these sit with the rest of the plugin's overrides.
    $global_styles_css = ai_site_importer_render_global_styles_css( ai_site_importer_get_global_styles() );
    if ( ! empty( $global_styles_css ) && ! $copied ) {
        echo "<style id=\"ais-global-vars\">" . $global_styles_css . "</style>\n";
    }

    // After the page's own head and before the plugin's overrides below,
    // which is the order these rules were in when they sat in the body.
    if ( '' !== $hoisted_css ) {
        if ( class_exists( 'AI_Site_Importer_Performance' ) ) {
            $hoisted_css = AI_Site_Importer_Performance::maybe_minify( $hoisted_css );
        }
        echo '<style id="ais-page-styles">' . $hoisted_css . "</style>\n";
    }
    if ( $is_rtl && ! $mirror_layout ) {
        echo "<style id=\"ai-site-rtl-styles\">html[dir=\"rtl\"], body[dir=\"rtl\"] { direction: rtl; unicode-bidi: embed; text-align: right; }</style>\n";
    }
    if ( class_exists( 'AI_Site_Importer_Responsive_Optimizer' ) ) {
        $responsive_injection = AI_Site_Importer_Responsive_Optimizer::build_responsive_injection( $page_id );
        if ( ! empty( $responsive_injection ) ) {
            echo $responsive_injection . "\n";
        }
    }
    // Per-element responsive overrides from the visual editor's
    // Responsive Controls feature. Stored under its own key since v6.5.1,
    // separate from the auto-optimizer's CSS above, so the two can never
    // overwrite each other again. Emitted after the optimizer so deliberate
    // per-element styles win the cascade; the optimizer's own generic
    // rules additionally skip [data-ais-id] elements. Already strictly
    // sanitized on save.
    $element_responsive_css = get_post_meta( $page_id, '_ai_site_importer_responsive_css', true );
    if ( ! empty( $element_responsive_css ) ) {
        if ( class_exists( 'AI_Site_Importer_Performance' ) ) {
            $element_responsive_css = AI_Site_Importer_Performance::maybe_minify( $element_responsive_css );
        }
        echo "<style id=\"ais-responsive-styles\">" . AI_Site_Importer_Screens::css( $element_responsive_css, true ) . "</style>\n";
    }
    // v7.0.0: Google Fonts chosen in the Typography panel. One combined
    // stylesheet, display=swap, preconnected - exactly what the editor
    // previewed in the canvas.
    $used_fonts = get_post_meta( $page_id, '_ai_site_importer_used_fonts', true );
    if ( ! empty( $used_fonts ) && is_array( $used_fonts ) ) {
        $families = array();
        foreach ( $used_fonts as $font_name ) {
            $font_name = trim( (string) $font_name );
            if ( $font_name !== '' && preg_match( '/^[A-Za-z0-9 ]+$/', $font_name ) ) {
                $families[] = 'family=' . str_replace( ' ', '+', $font_name ) . ':ital,wght@0,100..900;1,100..900';
            }
        }
        $families = array_unique( $families );
        if ( ! empty( $families ) ) {
            echo "<link rel=\"preconnect\" href=\"https://fonts.googleapis.com\">\n";
            echo "<link rel=\"preconnect\" href=\"https://fonts.gstatic.com\" crossorigin>\n";
            echo "<link rel=\"stylesheet\" href=\"https://fonts.googleapis.com/css2?" . implode( '&', $families ) . "&display=swap\">\n";
        }
    }
    // v6.7.0: global (reusable) sections used on this page bring their own
    // stylesheet, rendered from the single stored copy. $body_html already
    // carries the rendered placeholders at this point.
    if ( class_exists( 'AI_Site_Importer_Globals' ) ) {
        $globals_css = AI_Site_Importer_Globals::css_for_content( $body_html );
        if ( '' !== $globals_css ) {
            if ( class_exists( 'AI_Site_Importer_Performance' ) ) {
                $globals_css = AI_Site_Importer_Performance::maybe_minify( $globals_css );
            }
            echo "<style id=\"ais-global-sections-css\">" . $globals_css . "</style>\n";
        }
    }
    if ( $template_noindex ) {
        echo ai_site_importer_robots_noindex_tag() . "\n";
    }
    if ( '' !== $args['extra_head'] ) {
        echo $args['extra_head'] . "\n";
    }
    // v7.0.0 entrance animations, extended in 15.0.0 into a small motion
    // layer (scroll reveals, split headlines, counters, parallax, pinned
    // scenes, marquee). Printed only when the page uses a motion attribute.
    if ( isset( $body_html ) && class_exists( 'AI_Site_Importer_Motion' ) ) {
        echo AI_Site_Importer_Motion::head( $body_html, ! empty( $is_edit_mode ) ) . AI_Site_Importer_Effects::head( $body_html, ! empty( $is_edit_mode ) ) . AI_Site_Importer_Interact::head( $body_html, ! empty( $is_edit_mode ) ) . AI_Site_Importer_Tools::head( $body_html, ! empty( $is_edit_mode ) ) . AI_Site_Importer_Sites::head( $body_html, ! empty( $is_edit_mode ) ) . AI_Site_Importer_Look::shared_part_styles( $body_html, $page_id ) . AI_Site_Importer_Screens::css( AI_Site_Importer_Look::head( $body_html, ! empty( $is_edit_mode ) ) ) . AI_Site_Importer_Screens::picture_css( $body_html ) . "\n";
    }
    if ( '' !== $shortcode_head ) {
        echo $shortcode_head . "\n";
    }
    if ($is_edit_mode) {
        // Hidden on this screen: still there to edit, but clearly faded.
        echo AI_Site_Importer_Screens::canvas_script().'<style id="sm-hidden-here">'.AI_Site_Importer_Screens::css(implode('',array_map(static function($q,$k){return '@media'.$q.'{[data-sm-hide~="'.$k.'"]{opacity:.35!important;outline:2px dashed #b45309!important;outline-offset:-2px!important}}';},array('(max-width:767px)','(min-width:768px) and (max-width:1024px)','(min-width:1025px)'),array('mobile','tablet','desktop')))).'</style>';
    }
    if (strpos($body_html,'data-sm-')!==false) {
        echo '<style id="smwp-behaviour">';
        if (!$is_edit_mode) {
            echo AI_Site_Importer_Screens::css('@media(max-width:767px){[data-sm-hide~="mobile"]{display:none!important}}@media(min-width:768px) and (max-width:1024px){[data-sm-hide~="tablet"]{display:none!important}}@media(min-width:1025px){[data-sm-hide~="desktop"]{display:none!important}}');
        }
        if (!$is_edit_mode && strpos($body_html,'data-sm-until=')!==false) {
            // YYYY-MM-DD in the site's timezone, inclusive. Only validated digits enter CSS.
            preg_match_all('~ data-sm-until="([0-9]{4}-[0-9]{2}-[0-9]{2})"~',$body_html,$dates);
            $today=wp_date('Y-m-d');
            foreach(array_unique($dates[1]) as $date) {
                if($date<$today) echo '[data-sm-until="'.$date.'"]{display:none!important}';
            }
        }
        echo '@media(hover:hover) and (prefers-reduced-motion:no-preference){[data-sm-hover]{transition:translate .18s,scale .18s,box-shadow .18s}[data-sm-hover="lift"]:hover{translate:0 -5px}[data-sm-hover="grow"]:hover{scale:1.04}[data-sm-hover="shadow"]:hover{box-shadow:0 10px 30px #10204024}}</style>';
    }
    if (isset($smx_features)) smx_assets($smx_features,$is_edit_mode);
    echo $copied ? '' : AI_Site_Importer_Shop::css( $body_html, $is_edit_mode );
    if ( $scaled ) {
        // v15.9.0: the site-wide sizes, once every stylesheet of the page is known.
        $printed = (string) ob_get_clean();
        echo $printed . AI_Site_Importer_Site_Style::head( $printed );
    } elseif ( $is_edit_mode ) {
        echo '<script id="smwp-scale" type="application/json">' . wp_json_encode( AI_Site_Importer_Site_Style::get() ) . '</script>';
    }
    echo "</head>\n";
    // v6.5.1: the Page node. The editor addresses page-level styles to
    // [data-ais-id="ais-page"]; the public <body> carries the same marker so
    // those rules match outside the editor too. A data attribute changes
    // nothing visually, including in exact-copy mode.
    if ( false === stripos( $body_attrs, 'data-ais-id' ) ) {
        $body_attrs = trim( $body_attrs . ' data-ais-id="ais-page"' );
    }
    echo "<body " . $body_attrs . ">\n";

    // v6.5.1: a <title> or <base> inside <body> is invalid HTML - it can
    // hijack the tab title or rewrite every relative URL on the page. These
    // arrive when a full document is pasted as page code; the head belongs
    // in the head channel, never in the body.
    $body_html = ai_site_importer_safe_replace( '#<(title|base)\b[^>]*>(?:.*?</\1\s*>)?#is', '', $body_html );

    if ( ! empty( $args['tokens'] ) ) {
        $body_html = strtr( $body_html, $args['tokens'] );
    }

    echo ai_site_importer_drop_saved_footer( $body_html );

    if ( class_exists( 'AI_Site_Importer_Popups' ) ) {
        // A template borrowing this page's shell is not that page, so a popup
        // targeted at the homepage must not fire on the 404 that borrowed it.
        AI_Site_Importer_Popups::render_for_request( null === $args['content'] ? $page_id : 0 );
    }

    if ( $is_edit_mode ) {
        // v15.9.0: marked, so that saving never stores another plugin's scripts in the page.
        echo '<i data-smwp-foot id="smwp-foot" hidden></i>';
        wp_footer();
        echo '<script data-smwp-foot>(function(n){while(n=n.nextSibling)if(n.nodeType===1&&!n.classList.contains("ai-editor-ui"))n.setAttribute("data-smwp-foot","")})(document.getElementById("smwp-foot"))</script>';
    } elseif ( $shortcode_mode ) {
        // wp_footer() rather than the scripts alone: form and review plugins
        // print templates and modals on that hook which their own JavaScript
        // then looks for.
        echo AI_Site_Importer_Shortcodes::footer_assets();
        if ( is_admin_bar_showing() ) {
            wp_admin_bar_render(); // Renders once; a no-op if wp_footer() already did.
        }
    } else {
        // v6.5.1: visitors get wp_footer() for the same reason they get
        // wp_head() - enqueued plugin scripts, schema output, footer hooks.
        wp_footer();
    }
    // A shared header is markup; the script that opens its menu lives in
    // the page it came from. Printed last so the markup it binds to exists.
    if ( class_exists( 'AI_Site_Importer_Parts' ) && ! $safe_mode ) {
        $part_scripts = AI_Site_Importer_Parts::script_tags( $page_id );
        if ( '' !== $part_scripts ) {
            echo "\n" . $part_scripts;
        }
    }

    echo "\n</body>\n";
    echo "</html>\n";

    unset( $GLOBALS['ai_site_importer_rendering_page_id'] );

    if ( $args['exit'] ) {
        exit;
    }

    return true;
}

add_action( 'wp', 'ai_site_importer_suppress_nav_on_imported' );
function ai_site_importer_suppress_nav_on_imported() {
    if ( ! is_singular( array( 'page', 'post' ) ) ) {
        return;
    }
    $page_id = get_queried_object_id();
    $is_imported = get_post_meta( $page_id, '_ai_site_importer_page', true );
    if ( ! $is_imported ) {
        return;
    }
    if ( isset( $_GET['ai_site_edit_mode'] ) ) {
        show_admin_bar( false );
    }
    add_filter( 'wp_nav_menu_args', function ( $args ) {
        $args['fallback_cb'] = '__return_false';
        $args['items_wrap']  = '';
        return $args;
    } );
    add_filter( 'wp_nav_menu', '__return_empty_string' );
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );
    remove_action( 'wp_head', 'wp_generator' );
    remove_action( 'wp_head', 'rsd_link' );
    remove_action( 'wp_head', 'wlwmanifest_link' );
    remove_action( 'wp_head', 'wp_shortlink_wp_head' );
    remove_action( 'wp_head', 'rest_output_link_wp_head' );
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
    remove_action( 'wp_head', 'wp_block_template_part_render' );
    remove_action( 'wp_footer', 'wp_enqueue_block_template_part' );
}

add_action( 'wp_enqueue_scripts', 'ai_site_importer_dequeue_theme_assets', 99999 );
function ai_site_importer_dequeue_theme_assets() {
    if ( ! is_singular( array( 'page', 'post' ) ) ) {
        return;
    }
    $page_id = get_queried_object_id();
    $is_imported = get_post_meta( $page_id, '_ai_site_importer_page', true );
    if ( ! $is_imported ) {
        return;
    }

    ai_site_importer_strip_theme_assets();
}

/**
 * Drops the active theme's handles out of the queue.
 *
 * Separate from the hook above because that hook only fires for a singular
 * page. Templates - a 404, maintenance, an archive - are not singular, and
 * they run the asset pipeline too now that shortcodes are supported. Without
 * this being callable on its own, a shortcode on a 404 page would drag the
 * whole theme stylesheet in behind it.
 */
function ai_site_importer_asset_scheme( $url ) {
    // HTTPS sites behind proxies can report HTTP on the import request.
    $secure = is_ssl() || wp_parse_url( $url, PHP_URL_SCHEME ) === 'https' || wp_parse_url( home_url(), PHP_URL_SCHEME ) === 'https';
    return set_url_scheme( $url, $secure ? 'https' : 'http' );
}

function ai_site_importer_strip_theme_assets() {
    global $wp_styles, $wp_scripts;
    $theme_uri = get_stylesheet_directory_uri();
    $parent_theme_uri = get_template_directory_uri();
    if ( ! empty( $wp_styles->queue ) ) {
        foreach ( $wp_styles->queue as $handle ) {
            if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
                continue;
            }
            $src = $wp_styles->registered[ $handle ]->src;
            if ( $src && ( strpos( $src, $theme_uri ) !== false || strpos( $src, $parent_theme_uri ) !== false || strpos( $src, '/themes/' ) !== false ) ) {
                wp_dequeue_style( $handle );
            }
        }
    }
    if ( ! empty( $wp_scripts->queue ) ) {
        foreach ( $wp_scripts->queue as $handle ) {
            if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
                continue;
            }
            $src = $wp_scripts->registered[ $handle ]->src;
            if ( $src && ( strpos( $src, $theme_uri ) !== false || strpos( $src, $parent_theme_uri ) !== false || strpos( $src, '/themes/' ) !== false ) ) {
                wp_dequeue_script( $handle );
            }
        }
    }
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );
    remove_action( 'wp_head', 'wp_generator' );
    remove_action( 'wp_head', 'rsd_link' );
    remove_action( 'wp_head', 'wlwmanifest_link' );
    remove_action( 'wp_head', 'wp_shortlink_wp_head' );
    remove_action( 'wp_head', 'rest_output_link_wp_head' );
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
}

add_action( 'wp_enqueue_scripts', 'ai_site_importer_enqueue_iframe_assets' );
function ai_site_importer_enqueue_iframe_assets() {
    if ( ! is_singular( array( 'page', 'post' ) ) ) {
        return;
    }
    $page_id = get_queried_object_id();
    $is_imported = get_post_meta( $page_id, '_ai_site_importer_page', true );
    if ( ! $is_imported ) {
        return;
    }

    // Interactive widgets (Tabs) need their behaviour on the live page for
    // real visitors, not only inside the editor.
    $widget_source = (string) get_post_field('post_content',$page_id,'raw');
    if (isset($_GET['ai_site_edit_mode']) || preg_match('~ais-el-(tabs|accordion)|data-ais-global|ais-part:|<!-- wp:block|\[ais_~', $widget_source)) wp_enqueue_script( 'ai-site-widgets', AI_SITE_IMPORTER_URL . 'assets/js/widgets.js', array(), AI_SITE_IMPORTER_VERSION, true );

    if ( AI_Site_Importer_Access::content_canvas() ) {
        wp_enqueue_script( 'smwp-words-frame', AI_SITE_IMPORTER_URL . 'assets/js/words-frame.js', array(), AI_SITE_IMPORTER_VERSION, true );
    } elseif ( AI_Site_Importer_Access::canvas() ) {
        wp_enqueue_style( 'ai-site-editor-iframe-css', AI_SITE_IMPORTER_URL . 'assets/css/editor-iframe.css', array(), AI_SITE_IMPORTER_VERSION );
        wp_enqueue_script( 'ai-site-editor-iframe-elements-registry', AI_SITE_IMPORTER_URL . 'assets/js/editor-elements-registry.js', array(), AI_SITE_IMPORTER_VERSION, true );
        wp_add_inline_script( 'ai-site-editor-iframe-elements-registry', 'window.smwpKit=' . wp_json_encode( AI_Site_Importer_Sections::added_rules() + array( 'shop' => AI_Site_Importer_Shop::on() ? AI_Site_Importer_Shop::editor_data() : null ) ) . ';', 'before' );
        wp_enqueue_script( 'ai-site-editor-iframe-live', AI_SITE_IMPORTER_URL . 'assets/js/editor-iframe-live.js', array( 'ai-site-editor-iframe-screens' ), AI_SITE_IMPORTER_VERSION, true );
        wp_enqueue_script( 'ai-site-editor-iframe-js', AI_SITE_IMPORTER_URL . 'assets/js/editor-iframe.js', array( 'ai-site-editor-iframe-elements-registry' ), AI_SITE_IMPORTER_VERSION, true );
        wp_enqueue_script( 'ai-site-editor-iframe-screens', AI_SITE_IMPORTER_URL . 'assets/js/editor-iframe-screens.js', array( 'ai-site-editor-iframe-section' ), AI_SITE_IMPORTER_VERSION, true );
        wp_enqueue_script( 'ai-site-editor-iframe-section', AI_SITE_IMPORTER_URL . 'assets/js/editor-iframe-section.js', array( 'ai-site-editor-iframe-js' ), AI_SITE_IMPORTER_VERSION, true );
    }
}

add_action( 'loop_start', 'ai_site_importer_remove_formatting_in_loops' );
function ai_site_importer_remove_formatting_in_loops( $query ) {
    if ( ! is_admin() && is_singular( array( 'page', 'post' ) ) && $query->is_main_query() ) {
        $page_id = get_queried_object_id();
        $is_imported = get_post_meta( $page_id, '_ai_site_importer_page', true );
        if ( $is_imported ) {
            remove_filter( 'the_content', 'wpautop' );
            remove_filter( 'the_content', 'wptexturize' );
        }
    }
}

add_action( 'plugins_loaded', 'ai_site_importer_init_admin' );
function ai_site_importer_init_admin() {
    if ( is_admin() && class_exists( 'AI_Site_Importer_Admin' ) ) {
        new AI_Site_Importer_Admin();
    }
}

/* ==========================================================================
   TEMPLATE SLOTS & POPUPS
   Registered on every request, not just wp-admin: their whole job is to
   change what a visitor sees.
   ========================================================================== */
add_action( 'init', 'ai_site_importer_init_front_end_features', 5 );
function ai_site_importer_init_front_end_features() {
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Brand' );
    AI_Site_Importer_Trouble::register();
    // v15.9.0: first, because the modules below ask who is editing while they start.
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Access' );
    if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
        AI_Site_Importer_Templates::init();
    }
    if ( class_exists( 'AI_Site_Importer_Popups' ) ) {
        AI_Site_Importer_Popups::init();
    }
    if ( class_exists( 'AI_Site_Importer_Shortcodes' ) ) {
        // Just before do_shortcode, which core registers at 11: the editor's
        // Shortcode element stores its tag as editable text, and that text
        // needs cleaning back into something the parser will match.
        add_filter( 'the_content', array( 'AI_Site_Importer_Shortcodes', 'normalise_elements' ), 10 );

        $editing = AI_Site_Importer_Access::canvas();
        if ( $editing ) {
            // A rendered contact form cannot be edited, and the shortcode the
            // user came to change would be nowhere on screen. Show the text.
            remove_filter( 'the_content', 'do_shortcode', 11 );
            add_filter( 'the_content', array( 'AI_Site_Importer_Shortcodes', 'placeholder_for_editor' ), 11 );
        }
    }

    // v6.7.0: globals, forms, history and performance all have frontend
    // jobs (rendering placeholders, form submission, snapshots via AJAX,
    // optimizations), so they register on every request - never only in
    // wp-admin, where their public hooks would silently never run.
    if ( class_exists( 'AI_Site_Importer_Globals' ) ) {
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Globals' );
    }
    if ( class_exists( 'AI_Site_Importer_Forms' ) ) {
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Forms' );
    }
    if ( class_exists( 'AI_Site_Importer_History' ) ) {
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_History' );
    }
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Drafts' );
    if ( class_exists( 'AI_Site_Importer_Performance' ) ) {
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Performance' );
    }
    // v12.0.0: shared classes print on every page that shows them.
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Live' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Together' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Site_Style' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Texts' );
    if ( AI_Site_Importer_Shop::on() ) {
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Shop' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Store' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Store_Product' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Choices' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Products' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Orders' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Store_Setup' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Store_Rules' );
        AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Quiet' );
    }
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Interact' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Design' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Screens' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Loop' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Blog' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Own_Fonts' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Chrome' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Canvas' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Toolbar' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Auto_SEO' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Site_Forms' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Builder' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Preview' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Desk' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Golive' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Emails' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Erase' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Bulk' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Deals' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Messages' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Mail' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Guard' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Sites' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Copier' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Living' );
    AI_Site_Importer_Trouble::start( 'AI_Site_Importer_Cache' );
}


/* ==========================================================================
   AI ZONE SITEMIRROR EXPORT MODULE
   ========================================================================== */
require_once AI_SITE_IMPORTER_PATH . 'sitemirror-export/module.php';
if ( class_exists( 'AI_Site_Importer_SiteMirror_Package' ) ) {
    add_action( 'template_redirect', array( 'AI_Site_Importer_SiteMirror_Package', 'maybe_redirect_legacy_route' ), 0 );
    add_action( 'template_redirect', array( 'AI_Site_Importer_SiteMirror_Package', 'maybe_output_llms' ), 1 );
    add_filter('wp_sitemaps_posts_query_args', static function($args) {
        $exclude=['key'=>'_smwp_exclude_sitemap','compare'=>'NOT EXISTS'];
        $args['meta_query']=empty($args['meta_query']) ? [$exclude] : ['relation'=>'AND',$args['meta_query'],$exclude];
        return $args;
    });
    add_action( 'template_redirect', array( 'AI_Site_Importer_SiteMirror_Package', 'maybe_output_sitemap' ), 1 );
    add_filter( 'robots_txt', array( 'AI_Site_Importer_SiteMirror_Package', 'filter_robots_txt' ), 20, 2 );
}

/* ==========================================================================
   BRANDING - author credit on the Plugins list row
   ========================================================================== */
add_filter( 'plugin_row_meta', 'ai_site_importer_plugin_row_meta', 10, 2 );
function ai_site_importer_plugin_row_meta( $links, $file ) {
    if ( plugin_basename( __FILE__ ) !== $file ) {
        return $links;
    }
    $links[] = esc_html__( 'Powered by AI Zone', 'ai-site-importer' );
    return $links;
}

add_filter( 'admin_footer_text', 'ai_site_importer_admin_footer_text' );
function ai_site_importer_admin_footer_text( $text ) {
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || strpos( (string) $screen->id, 'ai-site' ) === false ) {
        return $text;
    }
    return '<strong>' . esc_html__( 'SiteMirror', 'ai-site-importer' ) . '</strong> &mdash; ' . esc_html__( 'Powered by AI Zone', 'ai-site-importer' );
}

/**
 * Global helper function to convert HTML string, file, or extracted ZIP directory
 * into native WordPress Gutenberg block content ready for wp_insert_post().
 *
 * @param string $html_or_dir HTML string, path to HTML file, or path to extracted ZIP directory
 * @param array  $options Optional parser options
 * @return string|array Gutenberg block markup string or array of pages
 */
if ( ! function_exists( 'ai_site_importer_convert_to_gutenberg_blocks' ) ) {
    function ai_site_importer_convert_to_gutenberg_blocks( $html_or_dir, $options = array() ) {
        if ( is_dir( $html_or_dir ) ) {
            $parser = new AI_Site_Importer_Block_Parser( $options );
            return $parser->process_directory_to_blocks( $html_or_dir, $options );
        }
        if ( is_file( $html_or_dir ) ) {
            $html_content = file_get_contents( $html_or_dir );
            if ( $html_content !== false ) {
                if ( empty( $options['local_dir_path'] ) ) {
                    $options['local_dir_path'] = dirname( $html_or_dir );
                }
                $parser = new AI_Site_Importer_Block_Parser( $options );
                return $parser->parse_html_to_blocks( $html_content, $options );
            }
        }
        $parser = new AI_Site_Importer_Block_Parser( $options );
        return $parser->parse_html_to_blocks( $html_or_dir, $options );
    }
}


