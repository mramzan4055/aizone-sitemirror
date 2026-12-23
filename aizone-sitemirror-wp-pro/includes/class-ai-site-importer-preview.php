<?php
/**
 * v15.11.0: see a design before it is applied.
 *
 * A store with sample products is shown from pages prepared in advance
 * (includes/previews), so nothing has to be made first and it works before
 * WooCommerce is there. Everything else is drawn live by the normal page
 * code from a page that exists only for this one request.
 * No preview ever writes to the website.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Preview {

    const BEFORE = 'smwp_before_apply';
    const FAKE   = 2100000001;

    private static $meta  = array();

    public static function register() {
        add_action( 'template_redirect', array( __CLASS__, 'show' ), 0 );
        add_action( 'wp_ajax_smwp_make_site', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_site' ), 'wp_ajax_smwp_make_site' ) );
        add_action( 'wp_ajax_smwp_go_back', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_back' ), 'wp_ajax_smwp_go_back' ) );
    }

    public static function link( array $args ) {
        return add_query_arg( array( 'smwp_preview' => wp_create_nonce( 'smwp_preview' ) ) + $args, home_url( '/' ) );
    }

    /** Everything a design changes. Kept, so one press brings the earlier design back. */
    private static function keep_names() {
        return array( 'page_on_front', 'show_on_front', 'blogname', 'smwp_site_profile', 'smwp_store_parts', AI_Site_Importer_Store_Kits::OPTION, AI_Site_Importer_Chrome::MODE, AI_Site_Importer_Builder::DESIGN, AI_Site_Importer_Parts::OPTION_SESSIONS, AI_Site_Importer_Templates::OPTION_KEY, 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' );
    }

    /* ---- Showing --------------------------------------------------------------------- */

    private static function word( $key, $else = '' ) {
        return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $else; // phpcs:ignore WordPress.Security.NonceVerification
    }

    public static function show() {
        if ( ! isset( $_GET['smwp_preview'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( self::word( 'smwp_preview' ), 'smwp_preview' ) ) {
            wp_die( esc_html__( 'This preview has ended. Please close it and open it again.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        foreach ( array( 'DONOTCACHEPAGE', 'DONOTCACHEOBJECT', 'DONOTMINIFY' ) as $no ) {
            defined( $no ) || define( $no, true );
        }
        nocache_headers();
        header( 'X-Robots-Tag: noindex' );
        add_filter( 'show_admin_bar', '__return_false', 9999 );
        remove_action( 'wp_head', '_admin_bar_bump_cb' );
        remove_action( 'wp_enqueue_scripts', 'wp_enqueue_admin_bar_bump_styles' );
        remove_action( 'wp_body_open', 'wp_admin_bar_render', 0 );
        remove_action( 'wp_footer', 'wp_admin_bar_render', 1000 );
        $type = self::word( 'type' );
        $id   = sanitize_key( self::word( 'id' ) );
        $view = sanitize_key( self::word( 'view', 'home' ) );
        if ( 'store' === $type && isset( AI_Site_Importer_Store_Kits::all()[ $id ] ) ) {
            $html = '0' !== self::word( 'samples', '1' ) || ! AI_Site_Importer_Shop::on() ? self::ready( $id, $view ) : self::store( $id, $view );
        } elseif ( 'site' === $type ) {
            $html = self::site( AI_Site_Importer_Builder::pick_kind( $id, self::word( 'offer' ) ), $view );
        } else {
            $html = self::page( $id );
        }
        $frame = '<script src="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/js/preview-frame.js?ver=' . AI_SITE_IMPORTER_VERSION ) . '"></script>';
        $at    = strripos( $html, '</body>' );
        echo false === $at ? $html . $frame : substr_replace( $html, $frame, $at, 0 ); // phpcs:ignore WordPress.Security.EscapeOutput
        exit;
    }

    /** A store with its sample products, as it was prepared for the plugin. */
    private static function ready( $kit, $view ) {
        $all  = json_decode( (string) file_get_contents( AI_SITE_IMPORTER_PATH . 'includes/previews/' . $kit . '.json' ), true );
        $html = $all['views'][ $view ] ?? $all['views']['home'];
        $html = preg_replace_callback( '/\{S:(\w+)\}/', static fn( $m ) => $all['css'][ $m[1] ] ?? '', $html );
        $url  = AI_SITE_IMPORTER_URL;
        $ver  = '?ver=' . AI_SITE_IMPORTER_VERSION;
        $css  = '';
        foreach ( array( 'preview-shop', 'store', 'store-more' ) as $f ) {
            $css .= '<link rel="stylesheet" href="' . esc_url( $url . 'assets/css/' . $f . '.css' . $ver ) . '">';
        }
        $on   = AI_Site_Importer_Shop::on();
        $sign = $on ? get_woocommerce_currency_symbol() : 'Rs';
        $n    = $on ? wc_get_price_decimals() : 0;
        $show = static fn( $v ) => $on ? number_format( (float) $v, $n, wc_get_price_decimal_separator(), wc_get_price_thousand_separator() ) : number_format( (float) $v );
        $own  = static fn( $v ) => $on ? (float) AI_Site_Importer_Store::money( (float) $v ) : (float) $v;
        $html = str_replace( '</head>', $css . '</head>', $html );
        $html = preg_replace_callback( '/SMXP([\d.]+)E/', static fn( $m ) => $show( $own( $m[1] ) ), $html );
        $html = preg_replace_callback( '/(data-price=")([\d.]+)"/', static fn( $m ) => $m[1] . $own( $m[2] ) . '"', $html );
        $html = preg_replace( '/data-until="\d+"/', 'data-until="' . ( time() + 2 * DAY_IN_SECONDS + 7 * HOUR_IN_SECONDS ) . '"', $html );
        $html = str_replace(
            array( 'SMXNAME', 'SMXCUR', '{P}', '{U}', '{J}' ),
            array( esc_html( get_bloginfo( 'name' ) ), $sign, esc_url( $url ), esc_url( home_url( '/' ) ), '<script src="' . esc_url( includes_url( 'js/jquery/jquery.min.js' ) ) . '"></script><script src="' . esc_url( $url . 'assets/js/store.js' . $ver ) . '"></script>' ),
            $html
        );
        return AI_Site_Importer_Chrome::logo( $html );
    }

    /** For this request only: other settings than the stored ones. */
    private static function pretend( array $options ) {
        foreach ( $options as $name => $value ) {
            add_filter( 'pre_option_' . $name, static fn() => $value, 999 );
        }
    }

    private static function parts( array $parts ) {
        $all = get_option( AI_Site_Importer_Parts::OPTION_SESSIONS, array() );
        $all = is_array( $all ) ? $all : array();
        foreach ( $parts as $which => $p ) {
            $all[ AI_Site_Importer_Chrome::SESSION ][ $which ] = array( 'html' => $p['html'], 'enabled' => true, 'css' => $p['css'] );
        }
        return $all;
    }

    /** Draws a page that is not in the database. */
    private static function draw( $title, $html, $css ) {
        $id         = self::FAKE;
        self::$meta = array( '_ai_site_importer_page' => 1, AI_Site_Importer_Builder::NATIVE => 1, '_smwp_keep_layout' => '1', '_ai_site_importer_head' => AI_Site_Importer_Builder::page_head( $css ) );
        add_filter( 'get_post_metadata', static function ( $value, $post, $key, $single ) use ( $id ) {
            if ( (int) $post !== $id ) {
                return $value;
            }
            if ( ! $key ) {
                return array_map( static fn( $v ) => array( $v ), self::$meta );
            }
            return array( self::$meta[ $key ] ?? '' );
        }, 999, 4 );
        $post = (object) array( 'ID' => $id, 'post_author' => get_current_user_id(), 'post_date' => current_time( 'mysql' ), 'post_date_gmt' => current_time( 'mysql', 1 ), 'post_content' => "<!-- wp:html -->\n" . $html . '<!-- /wp:html -->', 'post_title' => $title, 'post_excerpt' => '', 'post_status' => 'publish', 'comment_status' => 'closed', 'ping_status' => 'closed', 'post_password' => '', 'post_name' => 'smwp-preview', 'to_ping' => '', 'pinged' => '', 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', 1 ), 'post_content_filtered' => '', 'post_parent' => 0, 'guid' => '', 'menu_order' => 0, 'post_type' => 'page', 'post_mime_type' => '', 'comment_count' => 0, 'filter' => 'raw' );
        wp_cache_set( $id, $post, 'posts', 60 );
        ob_start();
        ai_site_importer_output_page_document( $id, array( 'exit' => false, 'title' => $title, 'noindex' => true ) );
        $out = (string) ob_get_clean();
        wp_cache_delete( $id, 'posts' );
        return $out;
    }

    /* ---- A store without sample products ---------------------------------------------- */

    private static function store( $kit, $view ) {
        $k     = AI_Site_Importer_Store_Kits::all()[ $kit ];
        $vars  = $k['vars'] ? ':root{' . $k['vars'] . "}\n" : '';
        self::hide_samples();
        $parts = array();
        foreach ( $k['parts'] as $which => $id ) {
            $s               = AI_Site_Importer_Sections::get( $id );
            $parts[ $which ] = array( 'html' => $s['html'], 'css' => $vars . $s['css'] );
        }
        self::pretend( array( AI_Site_Importer_Store_Kits::OPTION => $kit, AI_Site_Importer_Chrome::MODE => 'on', AI_Site_Importer_Builder::DESIGN => array_merge( AI_Site_Importer_Builder::design(), $k['design'] ), AI_Site_Importer_Parts::OPTION_SESSIONS => self::parts( $parts ) ) );
        $ids = 'product' === $view ? $k['pages']['product'] : ( 'list' === $view ? $k['pages']['list'] : ( 'contact' === $view ? array( 'store-contact' ) : AI_Site_Importer_Store::home_sections( $kit ) ) );
        list( $html, $css ) = AI_Site_Importer_Store::compose( $ids );
        if ( 'product' === $view ) {
            $own  = wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC' ) );
            $html = preg_replace( '~<div data-smx="shop"(?![^>]*data-product=)~', '<div data-smx="shop" data-product="' . ( $own ? $own[0]->get_id() : 0 ) . '"', $html );
        }
        return self::draw( $k['name'], $html, $vars . $css );
    }

    /** The untouched samples go away when a store is applied without them, so they are not shown either. */
    private static function hide_samples() {
        $ids  = AI_Site_Importer_Store::untouched();
        $cats = array();
        foreach ( (array) get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'meta_key' => AI_Site_Importer_Store::SAMPLE ) ) as $t ) {
            if ( $t instanceof WP_Term && ! get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 1, 'post__not_in' => $ids, 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'terms' => $t->term_id ) ) ) ) ) {
                $cats[] = $t->term_id;
            }
        }
        add_action( 'pre_get_posts', static function ( $q ) use ( $ids ) {
            if ( ! $ids || ! array_intersect( (array) $q->get( 'post_type' ), array( 'product', 'any' ) ) ) {
                return;
            }
            $in = array_filter( (array) $q->get( 'post__in' ) );
            $in ? $q->set( 'post__in', array_values( array_diff( $in, $ids ) ) ?: array( 0 ) ) : $q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), $ids ) );
        }, 999 );
        add_filter( 'get_terms', static fn( $terms ) => array_values( array_filter( (array) $terms, static fn( $t ) => ! ( $t instanceof WP_Term && in_array( $t->term_id, $cats, true ) ) ) ), 999 );
    }

    /* ---- A small website, one page ------------------------------------------------------ */

    private static function site( $kind, $view ) {
        $brand = self::word( 'brand' ) ?: get_bloginfo( 'name' );
        $offer = self::word( 'offer' );
        $city  = self::word( 'city' );
        $told  = AI_Site_Importer_Sites::clean_details( array( 'phone' => self::word( 'phone' ), 'email' => self::word( 'email' ), 'address' => self::word( 'address' ) ) );
        $new   = array( 'smwp_site_profile' => array( 'offer' => $offer, 'city' => $city, 'kind' => $kind, 'details' => $told ), 'blogname' => $brand, AI_Site_Importer_Chrome::MODE => 'on', AI_Site_Importer_Parts::OPTION_SESSIONS => self::parts( AI_Site_Importer_Builder::site_parts( $brand, $offer, $city, $kind, $told ) ) );
        if ( 'keep' !== self::word( 'look' ) ) {
            $new[ AI_Site_Importer_Builder::DESIGN ] = AI_Site_Importer_Builder::kind_design( $kind );
        }
        self::pretend( $new );
        $pages = AI_Site_Importer_Builder::site_pages( $kind );
        $view  = isset( $pages[ $view ] ) ? $view : 'home';
        list( $html, $css ) = AI_Site_Importer_Builder::compose( $pages[ $view ][0], $view, $brand, false );
        return self::draw( $pages[ $view ][0], $html, $css );
    }

    private static function page( $layout ) {
        $title = self::word( 'title' ) ?: __( 'New page', 'ai-site-importer' );
        list( $html, $css ) = AI_Site_Importer_Builder::compose( $title, isset( AI_Site_Importer_Builder::layouts()[ $layout ] ) ? $layout : 'blank', get_bloginfo( 'name' ), 'on' !== AI_Site_Importer_Chrome::mode() && '1' === self::word( 'frame', '1' ) );
        return self::draw( $title, $html, $css );
    }

    /* ---- Applying a website, and going back ------------------------------------------------ */

    /** Remembers the design in use, once per apply. */
    public static function keep( $name ) {
        if ( get_transient( 'smwp_applying' ) ) {
            return; // The same apply, going on after a pause.
        }
        set_transient( 'smwp_applying', 1, 10 * MINUTE_IN_SECONDS );
        update_option( self::BEFORE, array( 'time' => time(), 'name' => $name, 'was' => self::now(), 'trash' => array() ), false );
    }

    public static function applied( array $trash = array() ) {
        delete_transient( 'smwp_applying' );
        $b = get_option( self::BEFORE );
        if ( $trash && is_array( $b ) ) {
            $b['trash'] = array_map( 'intval', $trash );
            update_option( self::BEFORE, $b, false );
        }
    }

    private static function now() {
        $out = array();
        foreach ( self::keep_names() as $name ) {
            $v = get_option( $name, null );
            if ( null !== $v ) {
                $out[ $name ] = $v;
            }
        }
        return $out;
    }

    public static function before() {
        $b = get_option( self::BEFORE );
        return is_array( $b ) && ! empty( $b['was'] ) ? $b : null;
    }

    private static function allowed() {
        check_ajax_referer( 'smwp_preview', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
    }

    public static function ajax_back() {
        self::allowed();
        $b = self::before();
        if ( ! $b ) {
            wp_send_json_error( array( 'message' => __( 'There is no earlier design.', 'ai-site-importer' ) ) );
        }
        $now = self::now();
        foreach ( self::keep_names() as $name ) {
            array_key_exists( $name, $b['was'] ) ? update_option( $name, $b['was'][ $name ] ) : delete_option( $name );
        }
        foreach ( array_unique( array_merge( (array) $b['trash'], array( (int) get_option( 'page_on_front' ) ) ) ) as $id ) {
            if ( $id && 'trash' === get_post_status( $id ) ) {
                wp_untrash_post( $id );
                wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
            }
        }
        // The other way round now: pressing it again brings the newer design back.
        update_option( self::BEFORE, array( 'time' => time(), 'name' => '', 'was' => $now, 'trash' => array() ), false );
        AI_Site_Importer_Sections::fresh();
        flush_rewrite_rules( false );
        wp_send_json_success( array( 'open' => home_url( '/' ) ) );
    }

    public static function ajax_site() {
        self::allowed();
        $w    = static fn( $k ) => sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
        $kind = sanitize_key( $_POST['id'] ?? 'auto' );
        self::keep( AI_Site_Importer_Builder::kinds()[ $kind ]['label'] ?? '' );
        $trash = array();
        $note  = static function ( $id ) use ( &$trash ) {
            $trash[] = $id;
        };
        add_action( 'trashed_post', $note );
        $home = AI_Site_Importer_Builder::create_site( $w( 'brand' ) ?: get_bloginfo( 'name' ), $w( 'offer' ), $w( 'city' ), $kind, 'keep' === $w( 'look' ) ? 'keep' : 'match', array( 'phone' => $w( 'phone' ), 'email' => $w( 'email' ), 'address' => $w( 'address' ) ) );
        remove_action( 'trashed_post', $note );
        self::applied( $trash );
        $home
            ? wp_send_json_success( array( 'open' => get_permalink( $home ), 'edit' => admin_url( 'admin.php?page=ai-site-editor&post_id=' . $home ) ) )
            : wp_send_json_error( array( 'message' => __( 'The website could not be made. Please try again.', 'ai-site-importer' ) ) );
    }

    /* ---- The window --------------------------------------------------------------------------- */

    /** Prints the preview window and what it needs to know. Used on "Build a Page". */
    public static function window() {
        $on     = AI_Site_Importer_Shop::on();
        $stores = array();
        foreach ( AI_Site_Importer_Store_Kits::all() as $id => $k ) {
            $stores[] = array( 'id' => $id, 'name' => $k['name'], 'text' => $k['text'] );
        }
        $sites = array();
        foreach ( AI_Site_Importer_Builder::kinds() as $id => $k ) {
            $sites[] = array( 'id' => $id, 'name' => $k['label'], 'page' => $k['page'] );
        }
        $layouts = array();
        foreach ( AI_Site_Importer_Builder::layouts() as $id => $l ) {
            $layouts[] = array( 'id' => $id, 'name' => $l[0] );
        }
        $samples = $on ? count( AI_Site_Importer_Store::untouched() ) : 0;
        $own     = $on ? max( 0, (int) ( wp_count_posts( 'product' )->publish ?? 0 ) - $samples ) : 0;
        $data    = array(
            'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'smwp_preview' ), 'step' => wp_create_nonce( 'smwp_store' ), 'frame' => home_url( '/' ), 'woo' => $on, 'getwoo' => admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ), 'setup' => admin_url( 'admin.php?page=ai-site-store' ), 'products' => admin_url( 'admin.php?page=ai-site-products&new=1' ),
            'stores' => $stores, 'sites' => $sites, 'layouts' => $layouts, 'own' => $own, 'samples' => $samples, 'fresh' => ! get_option( 'page_on_front' ) || (bool) get_option( AI_Site_Importer_Store_Kits::OPTION ),
            'text' => array(
                'tabs' => array( 'smwp-store' => __( 'Online stores', 'ai-site-importer' ), 'smwp-sites' => __( 'Websites', 'ai-site-importer' ), 'smwp-one' => __( 'Add one page', 'ai-site-importer' ), 'smwp-look' => __( 'Colours and fonts', 'ai-site-importer' ) ),
                'close' => __( 'Close the preview', 'ai-site-importer' ), 'prev' => __( 'Design before', 'ai-site-importer' ), 'next' => __( 'Next design', 'ai-site-importer' ), 'computer' => __( 'Computer', 'ai-site-importer' ), 'tablet' => __( 'Tablet', 'ai-site-importer' ), 'phone' => __( 'Phone', 'ai-site-importer' ), 'wait' => __( 'Opening the preview', 'ai-site-importer' ), 'broken' => __( 'The preview did not open. Close it and try once more.', 'ai-site-importer' ),
                'home' => __( 'Home page', 'ai-site-importer' ), 'list' => __( 'All products', 'ai-site-importer' ), 'product' => __( 'One product', 'ai-site-importer' ), 'cart' => __( 'Cart', 'ai-site-importer' ), 'checkout' => __( 'Checkout', 'ai-site-importer' ), 'contact' => __( 'Contact', 'ai-site-importer' ), 'about' => __( 'About', 'ai-site-importer' ),
                'with' => __( 'With sample products', 'ai-site-importer' ), 'without' => __( 'Without', 'ai-site-importer' ), 'withlong' => __( 'You see at once how everything looks. Change or remove the samples later.', 'ai-site-importer' ), /* translators: %d: number of products */ 'withoutown' => __( 'Only your own products (%d).', 'ai-site-importer' ), 'withoutnone' => __( 'Your shop starts empty. Rows of products appear when you add some.', 'ai-site-importer' ), 'leave' => __( '%d sample products from before move to the Trash. Samples you changed stay.', 'ai-site-importer' ),
                'apply' => __( 'Apply this design', 'ai-site-importer' ), 'applypage' => __( 'Make this page', 'ai-site-importer' ), 'now' => __( 'Apply now', 'ai-site-importer' ), 'back' => __( 'Back to the preview', 'ai-site-importer' ), 'ask' => __( 'Apply "%s"?', 'ai-site-importer' ), 'products' => __( 'Products', 'ai-site-importer' ),
                'where' => __( 'Where', 'ai-site-importer' ), 'whole' => __( 'My whole website', 'ai-site-importer' ), 'wholelong' => __( 'New header, footer, colours and home page.', 'ai-site-importer' ), 'only' => __( 'Only the shop pages', 'ai-site-importer' ), 'onlylong' => __( 'My header, footer and home page stay as they are.', 'ai-site-importer' ),
                'safe' => __( 'Your own pages and products are not deleted, and you can go back to the design you have now.', 'ai-site-importer' ), 'safesite' => __( 'Pages with the address about, services or contact that were made here earlier move to the Trash. You can go back to the design you have now. The numbers and reviews in the design are examples: put in your own before people see them.', 'ai-site-importer' ),
                'needwoo' => __( 'A store needs the free WooCommerce plugin. Install and activate it, then come back here.', 'ai-site-importer' ), 'getwoo' => __( 'Get WooCommerce', 'ai-site-importer' ), 'working' => __( 'Working. Please leave this window open.', 'ai-site-importer' ), 'stopped' => __( 'It stopped. Press "Apply now" to go on where it stopped.', 'ai-site-importer' ),
                'done' => __( 'Done. Your website has its new design.', 'ai-site-importer' ), 'open' => __( 'Open my website', 'ai-site-importer' ), 'edit' => __( 'Change texts and pictures', 'ai-site-importer' ), 'setup' => __( 'Set name, delivery and payment', 'ai-site-importer' ), 'first' => __( 'Add my first product', 'ai-site-importer' ), 'later' => __( 'This works after you apply the design.', 'ai-site-importer' ), 'emptyrow' => __( 'Your shop has no products yet, so product rows are not shown.', 'ai-site-importer' ),
            ),
        );
        wp_enqueue_script( 'smwp-preview', AI_SITE_IMPORTER_URL . 'assets/js/preview.js', array( AI_Site_Importer_Trouble::script() ), AI_SITE_IMPORTER_VERSION, true );
        wp_localize_script( 'smwp-preview', 'smwpPreview', $data );
        echo '<link rel="stylesheet" href="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/css/preview.css?ver=' . AI_SITE_IMPORTER_VERSION ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources
    }

    /** "Go back to the design before", when there is one. */
    public static function back_card() {
        $b = self::before();
        if ( ! $b ) {
            return;
        }
        ?>
        <div class="importer-card smv-back" id="smwp-back"><p><strong><?php echo esc_html( $b['name'] ? sprintf( /* translators: 1: design, 2: date */ __( '"%1$s" was applied on %2$s.', 'ai-site-importer' ), $b['name'], wp_date( get_option( 'date_format' ), $b['time'] ) ) : __( 'You went back to the design before.', 'ai-site-importer' ) ); ?></strong> <?php echo esc_html( $b['name'] ? __( 'Not what you wanted?', 'ai-site-importer' ) : __( 'The newer one is still kept.', 'ai-site-importer' ) ); ?></p>
            <button type="button" class="button" data-back><?php echo esc_html( $b['name'] ? __( 'Go back to the design before', 'ai-site-importer' ) : __( 'Bring the newer design back', 'ai-site-importer' ) ); ?></button>
            <span hidden><?php esc_html_e( 'Header, footer, colours and home page change back. Products stay as they are.', 'ai-site-importer' ); ?> <button type="button" class="button button-primary" data-back-yes><?php esc_html_e( 'Yes, change it', 'ai-site-importer' ); ?></button> <button type="button" class="button" data-back-no><?php esc_html_e( 'Cancel', 'ai-site-importer' ); ?></button></span>
        </div>
        <?php
    }
}
