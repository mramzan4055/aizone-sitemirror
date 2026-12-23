<?php
/**
 * v15.11.0: a page made here looks the same whatever theme is active.
 *
 * Themes switch off WooCommerce's styles, bring their own cart templates and
 * print panels at the end of every page. On our pages that work is undone for
 * this one request. Nothing is saved, and snippets in a functions.php stay.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Quiet {

    private static $on = false;

    /** What WooCommerce does itself and a theme may have taken away. */
    const NEEDED = array(
        array( 'woocommerce_before_cart', 'woocommerce_output_all_notices', 10 ),
        array( 'woocommerce_cart_collaterals', 'woocommerce_cart_totals', 10 ),
        array( 'woocommerce_proceed_to_checkout', 'woocommerce_button_proceed_to_checkout', 20 ),
        array( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', 10 ),
        array( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 ),
        array( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 ),
        array( 'woocommerce_before_checkout_form', 'woocommerce_output_all_notices', 10 ),
        array( 'woocommerce_checkout_order_review', 'woocommerce_order_review', 10 ),
        array( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 ),
        array( 'woocommerce_account_navigation', 'woocommerce_account_navigation', 10 ),
        array( 'woocommerce_account_content', 'woocommerce_account_content', 10 ),
        array( 'woocommerce_before_customer_login_form', 'woocommerce_output_all_notices', 10 ),
        array( 'woocommerce_simple_add_to_cart', 'woocommerce_simple_add_to_cart', 30 ),
        array( 'woocommerce_grouped_add_to_cart', 'woocommerce_grouped_add_to_cart', 30 ),
        array( 'woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart', 30 ),
        array( 'woocommerce_external_add_to_cart', 'woocommerce_external_add_to_cart', 30 ),
        array( 'woocommerce_single_variation', 'woocommerce_single_variation', 10 ),
        array( 'woocommerce_single_variation', 'woocommerce_single_variation_add_to_cart_button', 20 ),
    );

    public static function register() {
        // The order summary and the side cart are fetched by themselves later on.
        add_action( 'wc_ajax_update_order_review', array( __CLASS__, 'fetched' ), 1 );
        add_action( 'wc_ajax_get_refreshed_fragments', array( __CLASS__, 'fetched' ), 1 );
        add_action( 'wc_ajax_add_to_cart', array( __CLASS__, 'fetched' ), 1 );
        add_action( 'wc_ajax_remove_from_cart', array( __CLASS__, 'fetched' ), 1 );
    }

    public static function fetched() {
        if ( AI_Site_Importer_Shop::on() && get_post_meta( (int) get_option( 'woocommerce_checkout_page_id' ), '_smwp_store_page', true ) && ( doing_action( 'wc_ajax_update_order_review' ) || 'on' === AI_Site_Importer_Chrome::mode() ) ) {
            self::shop();
        }
    }

    public static function begin( $page_id ) {
        if ( self::$on || ! get_post_meta( $page_id, AI_Site_Importer_Builder::NATIVE, true ) ) {
            return;
        }
        self::$on = true;
        // Styles of a block theme. Our pages bring their own.
        remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
        remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles_custom_css' );
        remove_action( 'wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles' );
        remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
        remove_action( 'wp_head', 'wp_print_font_faces', 50 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ), 9999 );
        add_action( 'wp_print_footer_scripts', array( __CLASS__, 'late' ), 1 );
        foreach ( array( 'wp_head', 'wp_footer', 'wp_body_open' ) as $hook ) {
            self::calls( $hook, static function ( $call ) {
                return static function ( ...$args ) use ( $call ) {
                    ob_start();
                    $call( ...$args );
                    // Scripts such as a visitor counter stay; panels and styles of the theme go.
                    preg_match_all( '~<script\b[^>]*>.*?</script\s*>|<noscript\b[^>]*>.*?</noscript\s*>|<meta\b[^>]*>|<link\b(?![^>]*stylesheet)[^>]*>~is', (string) ob_get_clean(), $m );
                    echo implode( "\n", $m[0] ); // phpcs:ignore WordPress.Security.EscapeOutput
                };
            } );
        }
        foreach ( array( 'wp_get_attachment_image_attributes', 'post_thumbnail_html', 'wp_content_img_tag', 'the_content', 'the_title', 'get_search_form', 'body_class', 'post_class' ) as $hook ) {
            self::calls( $hook );
        }
        if ( AI_Site_Importer_Shop::on() ) {
            self::shop();
        }
    }

    private static function shop() {
        global $wp_filter;
        foreach ( array_keys( $wp_filter ) as $hook ) {
            if ( 0 === strpos( $hook, 'woocommerce_' ) || in_array( $hook, array( 'wc_get_template', 'wc_get_template_part', 'loop_shop_columns', 'loop_shop_per_page' ), true ) ) {
                self::calls( $hook );
                // Themes also move this list around. The store has a list of its own there.
                while ( false !== ( $at = has_action( $hook, 'woocommerce_cross_sell_display' ) ) && remove_action( $hook, 'woocommerce_cross_sell_display', $at ) ) {
                    continue;
                }
            }
        }
        foreach ( self::NEEDED as $n ) {
            if ( function_exists( $n[1] ) && false === has_action( $n[0], $n[1] ) ) {
                add_action( $n[0], $n[1], $n[2] );
            }
        }
        $own = static function ( $path, $name ) {
            $plain = WC()->plugin_path() . '/templates/' . ltrim( (string) $name, '/' );
            return self::of_theme( $path ) && file_exists( $plain ) ? $plain : $path;
        };
        add_filter( 'wc_get_template', $own, 9999, 2 );
        add_filter( 'wc_get_template_part', static function ( $path, $slug, $name ) {
            $plain = WC()->plugin_path() . '/templates/' . $slug . ( $name ? '-' . $name : '' ) . '.php';
            return $path && self::of_theme( $path ) && file_exists( $plain ) ? $plain : $path;
        }, 9999, 3 );
    }

    public static function styles() {
        ai_site_importer_strip_theme_assets();
        foreach ( array( 'global-styles', 'classic-theme-styles', 'wp-block-library', 'wp-block-library-theme' ) as $handle ) {
            wp_dequeue_style( $handle );
        }
        if ( ! AI_Site_Importer_Shop::on() ) {
            return;
        }
        foreach ( array( 'layout' => array( 'woocommerce-layout', 'all' ), 'smallscreen' => array( 'woocommerce-smallscreen', 'only screen and (max-width: 768px)' ), 'general' => array( 'woocommerce', 'all' ) ) as $key => $f ) {
            $handle = 'woocommerce-' . $key;
            // WooCommerce itself uses another file for some of WordPress's yearly themes.
            $src = wp_styles()->registered[ $handle ]->src ?? '';
            if ( ! wp_style_is( $handle, 'enqueued' ) || false === strpos( (string) $src, '/' . $f[0] . '.' ) ) {
                wp_deregister_style( $handle );
                wp_enqueue_style( $handle, WC()->plugin_url() . '/assets/css/' . $f[0] . '.css', array(), WC_VERSION, $f[1] );
                wp_style_add_data( $handle, 'rtl', 'replace' );
            }
        }
    }

    /** Some themes add their files only at the end of the page. */
    public static function late() {
        ai_site_importer_strip_theme_assets();
    }

    /* ---- Which code belongs to the theme ------------------------------------------ */

    private static function of_theme( $file ) {
        static $roots = null;
        if ( null === $roots ) {
            $roots = array();
            foreach ( array_unique( array( get_template_directory(), get_stylesheet_directory() ) ) as $dir ) {
                $roots[] = trailingslashit( wp_normalize_path( $dir ) );
                if ( realpath( $dir ) ) {
                    $roots[] = trailingslashit( wp_normalize_path( realpath( $dir ) ) );
                }
            }
            $roots = array_unique( $roots );
        }
        $file = wp_normalize_path( (string) $file );
        foreach ( $roots as $r ) {
            if ( 0 === strpos( $file, $r ) ) {
                return substr( $file, strlen( $r ) );
            }
        }
        return '';
    }

    /** Takes the theme's own functions off a hook, or puts another in their place. */
    private static function calls( $hook, $instead = null ) {
        global $wp_filter;
        if ( empty( $wp_filter[ $hook ] ) ) {
            return;
        }
        foreach ( $wp_filter[ $hook ]->callbacks as $priority => $list ) {
            foreach ( $list as $c ) {
                try {
                    $f    = $c['function'];
                    $f    = is_string( $f ) && strpos( $f, '::' ) ? explode( '::', $f ) : $f;
                    $r    = is_array( $f ) ? new ReflectionMethod( $f[0], $f[1] ) : ( is_object( $f ) && ! $f instanceof Closure ? new ReflectionMethod( $f, '__invoke' ) : new ReflectionFunction( $f ) );
                    $file = self::of_theme( $r->getFileName() );
                } catch ( ReflectionException $e ) {
                    continue;
                }
                // People put their own snippets in functions.php. Those keep working;
                // the methods of a class there are the theme itself.
                if ( '' === $file || ( 'functions.php' === $file && ! $r instanceof ReflectionMethod ) ) {
                    continue;
                }
                remove_filter( $hook, $c['function'], $priority );
                if ( $instead ) {
                    add_filter( $hook, $instead( $c['function'] ), $priority, $c['accepted_args'] );
                }
            }
        }
    }
}
