<?php
/**
 * v15.13.0: "Check my shop". What WordPress knows is answered here; the pages
 * themselves are opened by the owner's browser as a visitor would (golive.js).
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Golive {

    public static function register() {
        add_action( 'wp_ajax_smwp_golive', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_golive' ) );
        add_action( 'wp_footer', array( __CLASS__, 'stamp' ), 99 );
    }

    /** A page that belongs to one customer must be new every time. Two equal stamps mean that a cache keeps it. */
    public static function stamp() {
        if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
            echo '<!--smwp-made ' . esc_html( str_replace( '.', '-', sprintf( '%.6F', microtime( true ) ) ) ) . '-->';
        }
    }

    public static function ajax() {
        check_ajax_referer( 'smwp_golive', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        wp_send_json_success( array( 'list' => self::known(), 'pages' => self::pages() ) );
    }

    /** Pages every customer needs. The last value: it is made for one customer. */
    private static function pages() {
        $one   = wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'visibility' => 'catalog', 'stock_status' => 'instock' ) );
        $pages = array(
            array( __( 'Home page', 'ai-site-importer' ), home_url( '/' ), false ),
            array( __( 'Shop page', 'ai-site-importer' ), wc_get_page_permalink( 'shop' ), false ),
            array( __( 'Product page', 'ai-site-importer' ), $one ? $one[0]->get_permalink() : '', false ),
            array( __( 'Cart', 'ai-site-importer' ), wc_get_cart_url(), true ),
            array( __( 'Checkout', 'ai-site-importer' ), wc_get_checkout_url(), true ),
            array( __( 'Log in page', 'ai-site-importer' ), wc_get_page_permalink( 'myaccount' ), true ),
        );
        return array_values( array_filter( $pages, static fn( $p ) => (bool) $p[1] ) );
    }

    /** Each line: state (ok, warn or bad), what it is, what to do, where. */
    private static function known() {
        global $wpdb;
        $out = array();
        $add = static function ( $state, $name, $why = '', $to = '', $wrong = '' ) use ( &$out ) {
            $out[] = array( 'state' => $state, 'name' => 'ok' !== $state && $wrong ? $wrong : $name, 'why' => 'ok' === $state ? '' : $why, 'to' => 'ok' === $state ? '' : $to );
        };
        foreach ( AI_Site_Importer_Store_Setup::checks() as $c ) {
            $must = in_array( $c['id'], array( 'pay', 'delivery', 'products', 'visible' ), true );
            $add( $c['ok'] ? 'ok' : ( $must ? 'bad' : 'warn' ), $c['name'], $c['why'], $c['to'] );
        }
        $add( 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) ? 'ok' : 'bad', __( 'Secure address (https)', 'ai-site-importer' ), __( 'Browsers warn customers about this shop. Switch on the free SSL certificate at your host, then write https in both addresses under Settings, General.', 'ai-site-importer' ), admin_url( 'options-general.php' ), __( 'No secure address (https)', 'ai-site-importer' ) );
        $add( get_option( 'permalink_structure' ) ? 'ok' : 'warn', __( 'Readable addresses', 'ai-site-importer' ), __( 'Choose "Post name" and save.', 'ai-site-importer' ), admin_url( 'options-permalink.php' ), __( 'Addresses are hard to read', 'ai-site-importer' ) );
        $gone = array();
        foreach ( array( 'shop' => __( 'Shop page', 'ai-site-importer' ), 'cart' => __( 'Cart', 'ai-site-importer' ), 'checkout' => __( 'Checkout', 'ai-site-importer' ), 'myaccount' => __( 'Log in page', 'ai-site-importer' ) ) as $k => $n ) {
            if ( 'publish' !== get_post_status( wc_get_page_id( $k ) ) ) {
                $gone[] = $n;
            }
        }
        $add( $gone ? 'bad' : 'ok', __( 'All shop pages are there', 'ai-site-importer' ), /* translators: %s: names of pages */ sprintf( __( 'Missing or not published: %s. Choose or make them here.', 'ai-site-importer' ), implode( ', ', $gone ) ), admin_url( 'admin.php?page=wc-settings&tab=advanced' ), __( 'A shop page is missing', 'ai-site-importer' ) );
        // Variable products carry the price of their choices here, so an empty price means that nobody can buy.
        $free = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type='product' AND p.post_status='publish' AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_price' AND m.meta_value<>'' ) AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id=r.term_taxonomy_id AND x.taxonomy='product_type' JOIN {$wpdb->terms} t ON t.term_id=x.term_id AND t.slug IN ('grouped','external') WHERE r.object_id=p.ID )" ); // phpcs:ignore WordPress.DB
        $add( $free ? 'bad' : 'ok', __( 'Every product has a price', 'ai-site-importer' ), /* translators: %d: number of products */ sprintf( _n( '%d product has no price, so nobody can buy it.', '%d products have no price, so nobody can buy them.', $free, 'ai-site-importer' ), $free ), admin_url( 'admin.php?page=ai-site-products' ), __( 'Products without a price', 'ai-site-importer' ) );
        $bare = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type='product' AND p.post_status='publish' AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_thumbnail_id' AND m.meta_value>0 )" ); // phpcs:ignore WordPress.DB
        $add( $bare ? 'warn' : 'ok', __( 'Every product has a picture', 'ai-site-importer' ), /* translators: %d: number of products */ sprintf( _n( '%d product has no picture.', '%d products have no picture.', $bare, 'ai-site-importer' ), $bare ), admin_url( 'admin.php?page=ai-site-products' ), __( 'Products without a picture', 'ai-site-importer' ) );
        $from = strtolower( (string) substr( strrchr( (string) get_option( 'woocommerce_email_from_address' ), '@' ), 1 ) );
        $host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
        $same = '' !== $from && ( $from === $host || substr( $host, -strlen( $from ) - 1 ) === '.' . $from );
        $add( $same ? 'ok' : 'warn', __( 'Emails come from your own address', 'ai-site-importer' ), /* translators: 1: domain of the sender 2: domain of the site */ sprintf( __( 'They are sent as @%1$s, but the site is %2$s. Such emails often land in Spam. Use an address of your own domain.', 'ai-site-importer' ), $from ?: '?', $host ), admin_url( 'admin.php?page=wc-settings&tab=email' ), __( 'Emails come from another address', 'ai-site-importer' ) );
        // Ends of sales, stock that is kept for unpaid orders and more run on this clock.
        $late = 0;
        foreach ( (array) _get_cron_array() as $time => $jobs ) {
            if ( is_int( $time ) && $jobs ) {
                $late = max( 0, time() - $time );
                break;
            }
        }
        $add( $late > 2 * HOUR_IN_SECONDS ? 'warn' : 'ok', __( 'Planned work runs in time', 'ai-site-importer' ), __( 'Planned work of WordPress is hours late, for example the end of a sale. Ask your host to call wp-cron.php every 15 minutes.', 'ai-site-importer' ), '', __( 'Planned work is late', 'ai-site-importer' ) );
        $add( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ? 'warn' : 'ok', __( 'No technical messages for visitors', 'ai-site-importer' ), __( 'Test mode is on and visitors may see technical messages. Ask your host to set WP_DEBUG to false.', 'ai-site-importer' ), '', __( 'Visitors may see technical messages', 'ai-site-importer' ) );
        return $out;
    }

    public static function texts() {
        return array(
            'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'smwp_golive' ),
            'text' => array(
                'check' => __( 'Check my shop', 'ai-site-importer' ), 'again' => __( 'Check again', 'ai-site-importer' ), 'busy' => __( 'Checking…', 'ai-site-importer' ), 'hint' => __( 'Opens your pages like a customer and tells you what to fix. Changes nothing.', 'ai-site-importer' ), 'fix' => __( 'Fix it', 'ai-site-importer' ), 'look' => __( 'Open the page', 'ai-site-importer' ),
                'good' => __( 'Nothing to fix. Now order something yourself and see that the email arrives.', 'ai-site-importer' ), /* translators: %d: number */ 'mustn' => __( '%d to fix before you open', 'ai-site-importer' ), /* translators: %d: number */ 'coulds' => __( '%d worth a look', 'ai-site-importer' ), /* translators: %d: number */ 'fine' => __( '%d things are fine', 'ai-site-importer' ),
                /* translators: %s: name of a page */ 'opens' => __( '%s opens', 'ai-site-importer' ), /* translators: %s: name of a page */ 'shut' => __( '%s does not open', 'ai-site-importer' ), /* translators: %s: name of a page */ 'dunno' => __( '%s could not be checked', 'ai-site-importer' ), /* translators: %s: name of a page */ 'stale' => __( '%s is kept by a cache', 'ai-site-importer' ), 'slowname' => __( 'Home page is slow', 'ai-site-importer' ), /* translators: %d: a number such as 404 */ 'broken' => __( 'A visitor gets error %d.', 'ai-site-importer' ), 'noanswer' => __( 'It could not be opened from here. Open it yourself to see.', 'ai-site-importer' ), 'soon' => __( 'Visitors see "Coming soon" or a log in page here.', 'ai-site-importer' ),
                /* translators: %s: name of a page */ 'fresh' => __( '%s is not kept by a cache', 'ai-site-importer' ), 'kept' => __( 'A cache gives every customer the same copy. One customer could see the cart of another. Leave this page out in the settings of your cache plugin or host.', 'ai-site-importer' ),
                'speed' => __( 'Home page is fast', 'ai-site-importer' ), /* translators: %s: seconds */ 'slow' => __( 'The server needed %s seconds for it. A cache plugin helps here.', 'ai-site-importer' ), 'failed' => __( 'It did not work. Check that you are still logged in and try again.', 'ai-site-importer' ),
            ),
        );
    }
}
