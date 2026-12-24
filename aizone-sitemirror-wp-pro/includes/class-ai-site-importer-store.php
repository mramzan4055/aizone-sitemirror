<?php
/**
 * v15.9.0: a whole shop, ready to use.
 *
 * Adds marketplace-style parts to the shop parts (search, category strip,
 * sliding rows, filters, Buy now, side cart) and makes a complete store with
 * sample products in one go. Loaded only while WooCommerce is active; its
 * stylesheet and script are sent only on pages that hold one of these parts.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Store {

    const SAMPLE = '_smwp_sample';

    public static function register() {
        add_filter( 'smwp_sections', array( __CLASS__, 'sections' ), 6 );
        add_filter( 'smwp_sections', array( 'AI_Site_Importer_Store_Kits', 'sections' ), 7 );
        add_filter( 'smwp_sections', array( 'AI_Site_Importer_Store_Brands', 'sections' ), 8 );
        add_action( 'wp_ajax_smwp_store_step', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_step' ), 'wp_ajax_smwp_store_step' ) );
        add_action( 'wp', array( __CLASS__, 'pages_ready' ) );
        // WordPress lets browsers fetch pages ahead. A cart or account fetched before logging in would be shown after it.
        add_filter( 'wp_speculation_rules_href_exclude_paths', static function ( $paths ) {
            foreach ( array( 'cart', 'checkout', 'myaccount' ) as $k ) {
                $path = wp_parse_url( wc_get_page_permalink( $k ), PHP_URL_PATH );
                if ( $path && '/' !== $path ) {
                    $paths[] = untrailingslashit( $path ) . '*';
                }
            }
            return $paths;
        } );
        // WordPress makes a privacy page as a draft and WooCommerce links to it at once: visitors got a 404. Words without a link until it is published.
        $live = static fn( $id ) => $id && ! is_admin() && 'publish' !== get_post_status( $id ) ? 0 : $id;
        add_filter( 'woocommerce_privacy_policy_page_id', $live );
        add_filter( 'woocommerce_terms_and_conditions_page_id', $live );
        add_action( 'woocommerce_product_query', array( __CLASS__, 'query' ) );
        // An empty address in the account starts with the country of the shop, as the checkout does.
        add_filter( 'woocommerce_my_account_edit_address_field_value', static fn( $v, $key ) => '' === (string) $v && preg_match( '/_country$/', (string) $key ) && AI_Site_Importer_Store_Kits::now() ? WC()->countries->get_base_country() : $v, 10, 2 );
        add_filter( 'woocommerce_add_to_cart_redirect', array( __CLASS__, 'buy_now' ) );
        add_filter( 'loop_shop_per_page', static fn( $n ) => AI_Site_Importer_Templates::get_slot_page( 'product_archive' ) ? 24 : $n, 20 );
    }

    /** Our own words and products on the pages that WooCommerce leaves bare. Only where a store page is shown. */
    public static function pages_ready() {
        $page = is_page() ? get_queried_object_id() : (int) AI_Site_Importer_Templates::get_slot_page( 'product_archive' );
        if ( ! $page || ! get_post_meta( $page, '_smwp_store_page', true ) && ! preg_match( '~smx-(?:cp|lp)\b~', (string) get_post_field( 'post_content', $page ) ) ) {
            return;
        }
        if ( is_account_page() ) {
            nocache_headers(); // Otherwise a browser may show the logged-out page again right after logging in.
        }
        remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
        add_action( 'woocommerce_after_cart', static function () {
            $list = array_filter( array_map( 'wc_get_product', array_slice( WC()->cart->get_cross_sells(), 0, 10 ) ), 'wc_products_array_filter_visible' );
            echo self::shelf( __( 'Goes well with your cart', 'ai-site-importer' ), $list ); // phpcs:ignore WordPress.Security.EscapeOutput
        } );
        remove_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', 10 );
        add_action( 'woocommerce_cart_is_empty', static function () {
            echo '<div class="smx-empty"><svg viewBox="0 0 24 24" width="64" height="64" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1.2 13H4.8L6 7Z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/></svg><h2>' . esc_html__( 'Your cart is empty', 'ai-site-importer' ) . '</h2><p>' . esc_html__( 'Things you add appear here.', 'ai-site-importer' ) . '</p></div>';
        } );
        $popular = static function () {
            echo self::shelf( __( 'Popular in the shop', 'ai-site-importer' ), wc_get_products( array( 'limit' => 10, 'status' => 'publish', 'visibility' => 'catalog', 'stock_status' => 'instock', 'orderby' => 'meta_value_num', 'meta_key' => 'total_sales', 'order' => 'DESC' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
        };
        add_action( 'woocommerce_no_products_found', $popular, 20 );
        add_filter( 'do_shortcode_tag', static function ( $out, $tag ) use ( $popular ) {
            if ( 'woocommerce_cart' === $tag && WC()->cart && WC()->cart->is_empty() ) {
                ob_start();
                $popular();
                $out .= ob_get_clean();
            }
            return $out;
        }, 10, 2 );
        add_filter( 'do_shortcode_tag', static fn( $out, $tag ) => 'woocommerce_my_account' === $tag && ! is_user_logged_in() ? self::door( $out ) : $out, 10, 2 );
        add_action( 'woocommerce_account_dashboard', static function () {
            $icon = array( 'orders' => 'M5 4h14v16l-3-2-2 2-2-2-2 2-2-2-3 2zM9 9h6M9 13h6', 'edit-address' => 'M12 21s7-6.2 7-11.500A7 7 0 0 0 5 9.500C5 14.800 12 21 12 21zM12 12a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5z', 'edit-account' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.500 20a7.500 7.500 0 0 1 15 0' );
            echo '<div class="smx-tiles">';
            foreach ( array_intersect_key( wc_get_account_menu_items(), $icon ) as $key => $label ) {
                echo '<a href="' . esc_url( wc_get_account_endpoint_url( $key ) ) . '"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . esc_attr( $icon[ $key ] ) . '"/></svg><b>' . esc_html( $label ) . '</b></a>';
            }
            echo '</div>';
        } );
    }

    /** Log in and create account in one card with two tabs. The forms stay WooCommerce's own. */
    private static function door( $out ) {
        if ( false === strpos( $out, 'woocommerce-form-login' ) || false !== strpos( $out, 'lost_reset_password' ) ) {
            return $out;
        }
        $two  = false !== strpos( $out, 'woocommerce-form-register' );
        $new  = $two && ( isset( $_POST['register'] ) || isset( $_GET['new'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
        $head = static fn( $h, $p ) => '<div class="smx-in__hi"><h2>' . esc_html( $h ) . '</h2><p>' . esc_html( $p ) . '</p></div>';
        $hi   = $head( __( 'Welcome back', 'ai-site-importer' ), __( 'Log in to see your orders and check out faster.', 'ai-site-importer' ) );
        $out  = $two
            ? preg_replace( array( '~(<div class="u-column1 col-1">\s*)<h2>.*?</h2>~s', '~(<div class="u-column2 col-2">\s*)<h2>.*?</h2>~s' ), array( '$1' . $hi, '$1' . $head( __( 'Create your account', 'ai-site-importer' ), __( 'It takes one minute. Only an email and a password.', 'ai-site-importer' ) ) ), $out )
            : preg_replace( '~<h2>.*?</h2>~s', $hi, $out, 1 );
        $kit  = AI_Site_Importer_Store_Kits::all()[ AI_Site_Importer_Store_Kits::now() ];
        $list = '';
        foreach ( array( __( 'Follow your orders', 'ai-site-importer' ), __( 'Your address is filled in next time', 'ai-site-importer' ), __( 'Pay faster at checkout', 'ai-site-importer' ) ) as $x ) {
            $list .= '<li><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.500 4.500 4.500L19 7.500"/></svg>' . esc_html( $x ) . '</li>';
        }
        $tabs = $two ? '<input type="radio" name="smx-in" id="smx-in-a" class="smx-in__r"' . checked( ! $new, true, false ) . '><input type="radio" name="smx-in" id="smx-in-b" class="smx-in__r"' . checked( $new, true, false ) . '><div class="smx-in__tabs"><label for="smx-in-a">' . esc_html__( 'Log in', 'ai-site-importer' ) . '</label><label for="smx-in-b">' . esc_html__( 'Create account', 'ai-site-importer' ) . '</label></div>' : '';
        return '<div class="smx-in"><div class="smx-in__pic"><ul>' . $list . '</ul>' . self::pic( empty( $kit['lost'] ) ? 'backpack-green-cut' : $kit['lost'] ) . '</div><div class="smx-in__card">' . $tabs . $out . '</div></div>';
    }

    private static function shelf( $title, array $products ) {
        if ( ! $products ) {
            return '';
        }
        $keep                          = AI_Site_Importer_Shop::$hearts;
        AI_Site_Importer_Shop::$hearts = true;
        $cards                         = AI_Site_Importer_Shop::cards( $products, array( 'cols' => 6 ) );
        AI_Site_Importer_Shop::$hearts = $keep;
        return '<div class="smx-shelf smx-shop"><h2>' . esc_html( $title ) . '</h2><div class="smx-row" role="group" tabindex="0" aria-label="' . esc_attr( $title ) . '">' . $cards . '</div></div>';
    }

    /** part => name; merged into AI_Site_Importer_Shop::parts(). */
    public static function parts() {
        return array(
            'search'  => array( __( 'Product search', 'ai-site-importer' ), '' ),
            'strip'   => array( __( 'Category strip', 'ai-site-importer' ), '' ),
            'cats'    => array( __( 'Category tiles', 'ai-site-importer' ), '' ),
            'row'     => array( __( 'Sliding row of products', 'ai-site-importer' ), '' ),
            'quad'    => array( __( 'Box with four products', 'ai-site-importer' ), '' ),
            'filters' => array( __( 'Shop: filters', 'ai-site-importer' ), '' ),
            'account' => array( __( 'Account link', 'ai-site-importer' ), '' ),
            'saved'   => array( __( 'Saved items', 'ai-site-importer' ), '' ),
            'recent'  => array( __( 'Recently viewed', 'ai-site-importer' ), '' ),
            'catlist' => array( __( 'Category list', 'ai-site-importer' ), '' ),
            'menu'    => array( __( 'Menu with all categories', 'ai-site-importer' ), '' ),
            'links'   => array( __( 'Category names as links', 'ai-site-importer' ), '' ),
            'find'    => array( __( 'Search button', 'ai-site-importer' ), '' ),
            'until'   => array( __( 'Countdown to the end of the sale', 'ai-site-importer' ), '' ),
            'grid'    => array( __( 'Products with "Show more"', 'ai-site-importer' ), '' ),
            'packages' => array( __( 'Package deals', 'ai-site-importer' ), '' ),
        ) + AI_Site_Importer_Store_Product::parts() + AI_Site_Importer_Orders::parts() + AI_Site_Importer_Store_Setup::parts() + AI_Site_Importer_Store_Brands::parts();
    }

    public static function uses( $html ) {
        return (bool) preg_match( '~data-part="(?:search|strip|cats|row|quad|filters|saved|recent|catlist|menu|links|find|until|grid|packages|track|talk|rules|spot|look|colours|budget|compare|highlights|specs|desc|reviews|together|share)"|ais-s-(?:store|bazaar|studio|wardrobe|pocket|voltage|solo)-~', (string) $html );
    }

    /** The product somebody is looking at; WordPress no longer knows it at the end of a page made here. */
    public static $seen = 0;

    public static function assets( $editing = false ) {
        self::$seen = is_product() ? get_queried_object_id() : self::$seen;
        wp_enqueue_style( 'smwp-store', AI_SITE_IMPORTER_URL . 'assets/css/store.css', array(), AI_SITE_IMPORTER_VERSION );
        ( $own = self::name_css() ) && wp_add_inline_style( 'smwp-store', $own );
        if ( $editing ) {
            return; // The script adds arrows and dots; in the editor they would be saved with the page.
        }
        wp_enqueue_script( 'smwp-store', AI_SITE_IMPORTER_URL . 'assets/js/store.js', array( 'jquery' ), AI_SITE_IMPORTER_VERSION, true );
        wp_enqueue_script( 'wc-cart-fragments' );
        wp_enqueue_script( 'wc-add-to-cart-variation' ); // Choices, also in the quick view of a card.
        wp_localize_script( 'smwp-store', 'smwpStore', array(
            'api'      => esc_url_raw( rest_url( 'wc/store/v1/products' ) ),
            'shop'     => self::search_url(),
            'cart'     => wc_get_cart_url(),
            'checkout' => wc_get_checkout_url(),
            'view'     => is_product() ? self::mini( wc_get_product( get_queried_object_id() ) ) : null,
            'ajax'     => WC_AJAX::get_endpoint( 'add_to_cart' ),
            'money'    => array( 'f' => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ), 's' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ), 'n' => wc_get_price_decimals(), 'd' => wc_get_price_decimal_separator(), 't' => wc_get_price_thousand_separator() ),
            'text'     => array(
                'choose' => __( 'Choose', 'ai-site-importer' ), 'search' => __( 'Search', 'ai-site-importer' ), 'd' => __( 'days', 'ai-site-importer' ), 'h' => __( 'hours', 'ai-site-importer' ), 'm' => __( 'min', 'ai-site-importer' ), 's' => __( 'sec', 'ai-site-importer' ), 'minus' => __( 'One less', 'ai-site-importer' ), 'plus' => __( 'One more', 'ai-site-importer' ), 'copied' => __( 'Link copied', 'ai-site-importer' ), 'from' => __( 'From', 'ai-site-importer' ), 'login' => __( 'Log in', 'ai-site-importer' ), 'signup' => __( 'Create account', 'ai-site-importer' ), 'less' => __( 'Show less', 'ai-site-importer' ), 'more' => __( 'Show all', 'ai-site-importer' ), 'full' => __( 'Open the product page', 'ai-site-importer' ), 'off' => sprintf( /* translators: %s: percent */ __( '%s%% off', 'ai-site-importer' ), '{n}' ),
                'cart' => __( 'Your cart', 'ai-site-importer' ), 'close' => __( 'Close', 'ai-site-importer' ), 'saved' => __( 'Saved items', 'ai-site-importer' ),
                'none' => __( 'Nothing saved yet. Press the heart on a product.', 'ai-site-importer' ), 'save' => __( 'Save for later', 'ai-site-importer' ), 'unsave' => __( 'Remove from saved', 'ai-site-importer' ),
                'all' => __( 'See all results', 'ai-site-importer' ), 'nothing' => __( 'No product found. Try another word.', 'ai-site-importer' ), 'added' => __( 'Added to your cart', 'ai-site-importer' ),
                'filters' => __( 'Filters', 'ai-site-importer' ), 'show' => __( 'Show products', 'ai-site-importer' ), 'failed' => __( 'It could not be added. Please try again.', 'ai-site-importer' ),
            ),
        ) );
    }

    private static function search_url() {
        return add_query_arg( 'post_type', 'product', home_url( '/' ) );
    }

    private static function mini( $p ) {
        if ( ! $p ) {
            return null;
        }
        return array( 'id' => $p->get_id(), 'name' => $p->get_name(), 'url' => get_permalink( $p->get_id() ), 'img' => (string) wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_thumbnail' ), 'price' => trim( html_entity_decode( wp_strip_all_tags( '' === $p->get_price() ? '' : wc_price( wc_get_price_to_display( $p ) ) ), ENT_QUOTES, 'UTF-8' ) ) );
    }

    public static function heart( $p ) {
        return '<button type="button" class="smx-heart" aria-pressed="false" aria-label="' . esc_attr( __( 'Save for later', 'ai-site-importer' ) . ': ' . $p->get_name() ) . '" data-item="' . esc_attr( wp_json_encode( self::mini( $p ) ) ) . '"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 20.3 4.4 12.9a4.9 4.9 0 0 1 7-6.9l.6.6.6-.6a4.9 4.9 0 0 1 7 6.9Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></button>';
    }

    /** "25% off", from the real prices only. */
    public static function off( $p ) {
        if ( ! $p->is_on_sale() ) {
            return 0;
        }
        $off = 0;
        $all = $p->is_type( 'variable' ) ? $p->get_variation_prices() : array( 'price' => array( $p->get_price() ), 'regular_price' => array( $p->get_regular_price() ) );
        foreach ( $all['price'] as $id => $now ) {
            $was = (float) ( $all['regular_price'][ $id ] ?? 0 ); // Each variant against its own normal price.
            $off = $was > 0 && (float) $now < $was ? max( $off, (int) floor( 100 * ( $was - (float) $now ) / $was ) ) : $off;
        }
        return $off;
    }

    private static function cats() {
        $terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0, 'number' => 14, 'orderby' => 'menu_order', 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );
        return is_array( $terms ) ? $terms : array();
    }

    private static function found( array $o, $max ) {
        $s    = array( 'post' => 'product', 'count' => min( $max, max( 1, (int) ( $o['count'] ?? 0 ) ?: 12 ) ), 'term' => $o['term'] ?? '', 'order' => $o['order'] ?? 'date', 'show' => 'image,sale,title,price,cart' );
        return AI_Site_Importer_Loop::render( $s );
    }

    /** One part. Everything is a plain link or form first; the script only makes it smoother. */
    public static function render( $part, array $o, $editing ) {
        switch ( $part ) {
            case 'search':
                $q = is_search() ? get_search_query( false ) : '';
                return '<form role="search" class="smx-search" method="get" action="' . esc_url( home_url( '/' ) ) . '"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>'
                    . '<input type="search" name="s" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search for products', 'ai-site-importer' ) . '" aria-label="' . esc_attr__( 'Search for products', 'ai-site-importer' ) . '" autocomplete="off" required><input type="hidden" name="post_type" value="product"><button type="submit">' . esc_html__( 'Search', 'ai-site-importer' ) . '</button><div class="smx-search__list" hidden></div></form>';
            case 'account':
                $svg = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/></svg>';
                $to  = esc_url( wc_get_page_permalink( 'myaccount' ) );
                if ( $editing || ! is_user_logged_in() ) {
                    return '<a class="smx-head-link smx-enter no-prefetch no-prerender" href="' . $to . '">' . $svg . '<span>' . esc_html__( 'Log in', 'ai-site-importer' ) . '</span></a>';
                }
                $list = '';
                foreach ( array( 'orders' => __( 'Your orders', 'ai-site-importer' ), 'edit-address' => __( 'Addresses', 'ai-site-importer' ), 'edit-account' => __( 'Your details', 'ai-site-importer' ) ) as $key => $label ) {
                    $list .= '<a href="' . esc_url( wc_get_account_endpoint_url( $key ) ) . '"><span>' . esc_html( $label ) . '</span></a>';
                }
                return '<details class="smx-allcats smx-me"><summary class="smx-head-link">' . $svg . '<span>' . esc_html__( 'Account', 'ai-site-importer' ) . '</span></summary><nav class="smx-catlist"><a class="is-all" href="' . $to . '"><span>' . esc_html( wp_get_current_user()->display_name ) . '</span></a>' . $list . '<a href="' . esc_url( wc_logout_url() ) . '"><span>' . esc_html__( 'Log out', 'ai-site-importer' ) . '</span></a></nav></details>';
            case 'saved':
                return '<button type="button" class="smx-head-link smx-saved" aria-haspopup="dialog"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 20.3 4.4 12.9a4.9 4.9 0 0 1 7-6.9l.6.6.6-.6a4.9 4.9 0 0 1 7 6.9Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg><span>' . esc_html__( 'Saved', 'ai-site-importer' ) . '</span><i class="smx-saved__n" hidden></i></button>';
            case 'strip':
            case 'cats':
                $out = '';
                $now = is_product_taxonomy() ? get_queried_object_id() : 0;
                foreach ( self::cats() as $t ) {
                    $img  = self::cat_picture( $t );
                    $pic  = $img ? wp_get_attachment_image( $img, 'thumbnail' === $part ? 'thumbnail' : 'medium', false, array( 'alt' => '', 'loading' => 'strip' === $part ? 'eager' : 'lazy' ) ) : '<i>' . esc_html( mb_substr( $t->name, 0, 1 ) ) . '</i>';
                    $out .= '<a href="' . esc_url( get_term_link( $t ) ) . '"' . ( $now === $t->term_id ? ' aria-current="page"' : '' ) . '><span>' . $pic . '</span><b>' . esc_html( $t->name ) . '</b></a>';
                }
                return '' === $out ? '' : '<nav class="smx-' . $part . '" aria-label="' . esc_attr( 'strip' === $part ? __( 'Categories', 'ai-site-importer' ) : __( 'Shop by category', 'ai-site-importer' ) ) . '">' . $out . '</nav>';
            case 'catlist':
            case 'menu':
            case 'links':
                $out = '';
                foreach ( self::cats() as $i => $t ) {
                    $img  = 'links' === $part ? 0 : self::cat_picture( $t );
                    $out .= '<a href="' . esc_url( get_term_link( $t ) ) . '">' . ( $img ? wp_get_attachment_image( $img, 'thumbnail', false, array( 'alt' => '', 'loading' => 'lazy' ) ) : '' ) . '<span>' . esc_html( $t->name ) . '</span></a>';
                }
                if ( '' === $out ) {
                    return '';
                }
                // The owner's blog, once it is switched on there.
                $out .= 'catlist' === $part ? '' : AI_Site_Importer_Blog::menu_link();
                if ( 'catlist' === $part ) {
                    return '<nav class="smx-catlist" aria-label="' . esc_attr__( 'Categories', 'ai-site-importer' ) . '">' . $out . '</nav>';
                }
                $all = '<a class="is-all" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '"><span>' . esc_html__( 'All products', 'ai-site-importer' ) . '</span></a>';
                $bar = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg>';
                $box = '<details class="smx-allcats"><summary>' . $bar . '<span>' . esc_html__( 'All categories', 'ai-site-importer' ) . '</span></summary><nav class="smx-catlist">' . $out . $all . '</nav></details>';
                return 'menu' === $part ? $box : '<nav class="smx-links" aria-label="' . esc_attr__( 'Categories', 'ai-site-importer' ) . '">' . $out . '</nav>' . str_replace( 'smx-allcats', 'smx-allcats is-phone', $box );
            case 'find':
                return '<button type="button" class="smx-head-link smx-find" aria-haspopup="dialog"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><span>' . esc_html__( 'Search', 'ai-site-importer' ) . '</span></button><template>' . self::render( 'search', $o, $editing ) . '</template>';
            case 'until':
                global $wpdb;
                $to = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(CAST(m.meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_sale_price_dates_to' AND CAST(m.meta_value AS UNSIGNED) > %d AND p.post_status = 'publish'", time() ) );
                return $to ? self::until( $to ) : ( $editing ? '<small class="smx-placeholder" style="padding:6px 10px">' . esc_html__( 'A countdown appears here when a sale has an end date.', 'ai-site-importer' ) . '</small>' : '' );
            case 'grid':
                $size = min( 36, max( 2, (int) ( $o['count'] ?? 0 ) ?: 18 ) );
                $page = $editing ? 1 : max( 1, absint( $_GET['smx_page'] ?? 1 ) );
                $args = array( 'limit' => $size, 'page' => $page, 'paginate' => true, 'status' => 'publish', 'visibility' => 'catalog' ) + ( array( 'popular' => array( 'orderby' => 'meta_value_num', 'meta_key' => 'total_sales', 'order' => 'DESC' ), 'cheap' => array( 'orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => 'ASC' ), 'dear' => array( 'orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => 'DESC' ), 'title' => array( 'orderby' => 'title', 'order' => 'ASC' ) )[ $o['order'] ?? '' ] ?? array( 'orderby' => 'date', 'order' => 'DESC' ) );
                if ( preg_match( '/^product_cat:([\w-]+)$/', $o['term'] ?? '', $m ) ) {
                    $args['category'] = array( $m[1] );
                } elseif ( 'only:sale' === ( $o['term'] ?? '' ) ) {
                    $args['include'] = array_merge( array( 0 ), wc_get_product_ids_on_sale() );
                } elseif ( 'only:featured' === ( $o['term'] ?? '' ) ) {
                    $args['featured'] = true;
                }
                $r = wc_get_products( $args );
                return ! $r->products ? '' : '<div class="smx-list smx-grid">' . AI_Site_Importer_Shop::cards( $r->products, array( 'cols' => 6 ) ) . '</div>' . ( $page < $r->max_num_pages ? '<a class="smx-more smx-grid__more" rel="nofollow" href="' . esc_url( add_query_arg( 'smx_page', $page + 1 ) ) . '">' . esc_html__( 'Show more', 'ai-site-importer' ) . '</a>' : '' );
            case 'row':
                $cards = self::found( $o, 24 );
                return false === strpos( $cards, '<article' ) ? '' : '<div class="smx-row" role="group" aria-label="' . esc_attr__( 'Products', 'ai-site-importer' ) . '" tabindex="0"><div class="smx-loop">' . $cards . '</div></div>';
            case 'packages':
                return AI_Site_Importer_Deals::render( $o, $editing );
            case 'quad':
                $ids = get_posts( array( 'post_type' => 'product', 'posts_per_page' => 4, 'fields' => 'ids', 'post_status' => 'publish', 'tax_query' => preg_match( '/^(product_[a-z]+):([\w-]+)$/', $o['term'] ?? '', $m ) && taxonomy_exists( $m[1] ) ? array( array( 'taxonomy' => $m[1], 'field' => 'slug', 'terms' => $m[2] ) ) : array() ) );
                $out = '';
                foreach ( $ids as $id ) {
                    $p    = wc_get_product( $id );
                    $off  = self::off( $p );
                    $out .= '<a href="' . esc_url( get_permalink( $id ) ) . '"><span>' . $p->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) ) . '</span><b>' . esc_html( $p->get_name() ) . '</b><small>' . ( $off ? esc_html( sprintf( /* translators: %d: percent */ __( '%d%% off', 'ai-site-importer' ), $off ) ) : wp_kses_post( wc_price( (float) wc_get_price_to_display( $p ) ) ) ) . '</small></a>';
                }
                return '' === $out ? '' : '<div class="smx-quad">' . $out . '</div>';
            case 'recent':
                return $editing ? '<p class="smx-placeholder">' . esc_html__( 'Recently viewed: each visitor sees their own products here.', 'ai-site-importer' ) . '</p>' : '<div class="smx-recent" hidden><h2>' . esc_html__( 'Recently viewed', 'ai-site-importer' ) . '</h2><div class="smx-row" tabindex="0" role="group" aria-label="' . esc_attr__( 'Recently viewed', 'ai-site-importer' ) . '"><div class="smx-loop"></div></div></div>';
            case 'filters':
                return self::filters( $editing );
        }
        return '';
    }

    /** When the sale of this product ends, if the owner set a date. */
    public static function sale_end( $p ) {
        if ( ! $p->is_on_sale() ) {
            return 0;
        }
        foreach ( $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p ) as $x ) {
            $d = $x->get_date_on_sale_to();
            if ( $d && $d->getTimestamp() > time() ) {
                return $d->getTimestamp();
            }
        }
        return 0;
    }

    public static function until( $to ) {
        /* translators: %s: date */
        return $to ? '<span class="smx-until" data-until="' . (int) $to . '"><b>' . esc_html( sprintf( __( 'Until %s', 'ai-site-importer' ), wp_date( get_option( 'date_format' ), $to ) ) ) . '</b></span>' : '';
    }

    /* ---- Filters of the list page ------------------------------------------- */

    private static function base() {
        if ( is_product_taxonomy() ) {
            return (string) get_term_link( get_queried_object() );
        }
        return is_search() ? add_query_arg( 's', rawurlencode( get_search_query( false ) ), self::search_url() ) : wc_get_page_permalink( 'shop' );
    }

    private static function filters( $editing ) {
        global $wpdb;
        $get  = static fn( $k ) => isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
        $base = $editing ? '#' : self::base();
        parse_str( (string) wp_parse_url( $base, PHP_URL_QUERY ), $fixed );
        $out = '';
        foreach ( $fixed as $k => $v ) {
            $out .= is_scalar( $v ) ? '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">' : '';
        }
        if ( '' !== $get( 'orderby' ) ) {
            $out .= '<input type="hidden" name="orderby" value="' . esc_attr( $get( 'orderby' ) ) . '">';
        }
        $links = '';
        $now   = is_product_taxonomy() ? get_queried_object_id() : 0;
        foreach ( self::cats() as $t ) {
            $links .= '<li><a href="' . esc_url( get_term_link( $t ) ) . '"' . ( $now === $t->term_id ? ' aria-current="page"' : '' ) . '>' . esc_html( $t->name ) . ' <small>' . (int) $t->count . '</small></a></li>';
        }
        $out .= '' === $links ? '' : '<details open><summary>' . esc_html__( 'Category', 'ai-site-importer' ) . '</summary><ul>' . ( $now ? '<li><a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'All products', 'ai-site-importer' ) . '</a></li>' : '' ) . $links . '</ul></details>';

        // The range of what is on offer, rounded to whole amounts.
        $range = $wpdb->get_row( "SELECT MIN(min_price) lo, MAX(max_price) hi FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE p.post_status = 'publish'" );
        $lo    = $range ? (int) floor( (float) $range->lo ) : 0;
        $hi    = $range ? (int) ceil( (float) $range->hi ) : 0;
        if ( $hi > $lo ) {
            $a    = '' === $get( 'min_price' ) ? $lo : min( $hi, max( $lo, (int) $get( 'min_price' ) ) );
            $b    = '' === $get( 'max_price' ) ? $hi : min( $hi, max( $lo, (int) $get( 'max_price' ) ) );
            $step = max( 1, (int) pow( 10, max( 0, strlen( (string) $hi ) - 3 ) ) );
            $out .= '<details open><summary>' . esc_html__( 'Price', 'ai-site-importer' ) . '</summary><div class="smx-price-range" data-lo="' . $lo . '" data-hi="' . $hi . '" data-step="' . $step . '"><label>' . esc_html__( 'From', 'ai-site-importer' ) . '<input type="number" name="min_price" min="' . $lo . '" max="' . $hi . '" value="' . $a . '" inputmode="numeric"></label><label>' . esc_html__( 'To', 'ai-site-importer' ) . '<input type="number" name="max_price" min="' . $lo . '" max="' . $hi . '" value="' . $b . '" inputmode="numeric"></label></div></details>';
        }
        foreach ( wc_get_attribute_taxonomies() as $tax ) {
            $name  = wc_attribute_taxonomy_name( $tax->attribute_name );
            $terms = taxonomy_exists( $name ) ? get_terms( array( 'taxonomy' => $name, 'hide_empty' => true, 'number' => 30 ) ) : array();
            if ( ! is_array( $terms ) || 2 > count( $terms ) ) {
                continue;
            }
            $chosen = array_filter( explode( ',', $get( 'filter_' . $tax->attribute_name ) ) );
            $boxes  = '';
            foreach ( $terms as $t ) {
                $dot    = sanitize_hex_color( (string) get_term_meta( $t->term_id, 'smwp_colour', true ) );
                $boxes .= '<li><label><input type="checkbox" data-filter="' . esc_attr( $tax->attribute_name ) . '" value="' . esc_attr( $t->slug ) . '"' . checked( in_array( $t->slug, $chosen, true ), true, false ) . '>' . ( $dot ? '<i style="background:' . $dot . '"></i>' : '' ) . esc_html( $t->name ) . '</label></li>';
            }
            $out .= '<details open><summary>' . esc_html( $tax->attribute_label ) . '</summary><ul>' . $boxes . '</ul><input type="hidden" name="filter_' . esc_attr( $tax->attribute_name ) . '" value="' . esc_attr( implode( ',', $chosen ) ) . '"><input type="hidden" name="query_type_' . esc_attr( $tax->attribute_name ) . '" value="or"></details>';
        }
        $out .= '<details open><summary>' . esc_html__( 'Show only', 'ai-site-importer' ) . '</summary><ul><li><label><input type="checkbox" name="smx_sale" value="1"' . checked( $get( 'smx_sale' ), '1', false ) . '>' . esc_html__( 'On sale', 'ai-site-importer' ) . '</label></li><li><label><input type="checkbox" name="smx_stock" value="1"' . checked( $get( 'smx_stock' ), '1', false ) . '>' . esc_html__( 'In stock', 'ai-site-importer' ) . '</label></li></ul></details>';
        return '<form class="smx-filters-form" method="get" action="' . esc_url( strtok( $base, '?' ) ) . '"><div class="smx-filters-head"><strong>' . esc_html__( 'Filters', 'ai-site-importer' ) . '</strong><a href="' . esc_url( $base ) . '">' . esc_html__( 'Clear all', 'ai-site-importer' ) . '</a></div>' . $out . '<button type="submit" class="smx-apply">' . esc_html__( 'Show products', 'ai-site-importer' ) . '</button></form>';
    }

    public static function query( $q ) {
        if ( ! empty( $_GET['smx_sale'] ) ) {
            $on = wc_get_product_ids_on_sale();
            $in = array_filter( (array) $q->get( 'post__in' ) );
            $q->set( 'post__in', array_merge( array( 0 ), $in ? array_intersect( $in, $on ) : $on ) );
        }
        if ( ! empty( $_GET['smx_stock'] ) ) {
            $m   = (array) $q->get( 'meta_query' );
            $m[] = array( 'key' => '_stock_status', 'value' => 'instock' );
            $q->set( 'meta_query', $m );
        }
    }

    public static function buy_button( $p ) {
        if ( ! $p->is_purchasable() || ! $p->is_in_stock() || ! $p->is_type( array( 'simple', 'variable' ) ) ) {
            return '';
        }
        $to = add_query_arg( 'smx_buy', '1', get_permalink( $p->get_id() ) );
        return '<button type="submit" class="button smx-buy" formaction="' . esc_url( $to ) . '"' . ( $p->is_type( 'simple' ) ? ' name="add-to-cart" value="' . (int) $p->get_id() . '"' : '' ) . '>' . esc_html__( 'Buy now', 'ai-site-importer' ) . '</button>';
    }

    public static function buy_now( $url ) {
        return ! empty( $_GET['smx_buy'] ) ? wc_get_checkout_url() : $url;
    }

    /* ---- Ready sections -------------------------------------------------------- */

    private static $links = array();

    /** The address of the tracking or contact page of the store in use. */
    /** The address of a page of the store that is on the site, or nothing. */
    public static function live_page( $what ) {
        self::link( $what );
        return self::$links[ AI_Site_Importer_Store_Kits::now() . $what ] ?? '';
    }

    public static function link( $what ) {
        $kit = AI_Site_Importer_Store_Kits::now();
        if ( empty( self::$links[ $kit . $what ] ) ) {
            $ids = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'meta_key' => '_smwp_store_page', 'meta_value' => $kit . '-' . $what, 'fields' => 'ids', 'numberposts' => 1 ) );
            self::$links[ $kit . $what ] = $ids ? get_permalink( $ids[0] ) : '';
        }
        return self::$links[ $kit . $what ] ?: ( 'track' === $what ? wc_get_account_endpoint_url( 'orders' ) : home_url( '/' ) );
    }

    private static function box( $part, $more = '' ) {
        return '<div data-smx="shop" data-part="' . $part . '"' . $more . '><div class="smx-shop"></div></div>';
    }

    /** A long name of a shop stays inside its header, and the very large one in the footer inside its line. */
    public static function name_css() {
        $name = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
        $n    = mb_strlen( $name );
        $css  = $n > 8 ? '[class$="-foot__name"]{font-size:min(420px,calc((min(100vw,1680px) - max(36px,7.2vw))/' . round( $n * .5, 2 ) . '))!important}' : '';
        if ( $n > 14 ) {
            // Two lines: half of the letters, and never less than the longest word.
            $em   = round( max( ceil( $n / 2 ) + 2, max( array_map( 'mb_strlen', preg_split( '/\s+/u', $name ) ) ) ) * .57, 2 );
            $logo = '.smx-hd.smx-hd [class$="__logo"]:not(:has(img))';
            $line = static fn( $wide, $most ) => '{max-width:' . $wide . ';font-size:clamp(12px,calc((' . $wide . ')/' . $em . '),' . $most . ')!important}';
            $css .= $logo . '{white-space:normal;text-wrap:balance;line-height:1.1!important}' . $logo . $line( '300px', '27px' ) . '@media(max-width:1280px){' . $logo . $line( '220px', '22px' ) . '}@media(max-width:820px){' . $logo . $line( '100vw - 184px', '20px' ) . ':is(.ais-s-pocket-head,.ais-s-voltage-head,.ais-s-studio-head,.ais-s-wardrobe-head,.ais-s-solo-head)' . $logo . $line( '100vw - 240px', '19px' ) . '}';
            $css  = str_replace( 'max-width:100vw - ', 'max-width:calc(100vw - ', $css );
            $css  = preg_replace( '/max-width:calc\(100vw - (\d+)px;/', 'max-width:calc(100vw - $1px);', $css );
        }
        return $css;
    }

    /** The picture of a category; without one, that of its newest product. */
    private static function cat_picture( $t ) {
        $img = (int) get_term_meta( $t->term_id, 'thumbnail_id', true );
        if ( $img ) {
            return $img;
        }
        $p = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_thumbnail_id', 'tax_query' => array( array( 'taxonomy' => $t->taxonomy, 'terms' => $t->term_id ) ) ) );
        return $p ? (int) get_post_thumbnail_id( $p[0] ) : 0;
    }

    private static function pic( $name ) {
        return '<img src="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/store/' . $name . '.webp' ) . '" alt="" width="640" height="640" loading="lazy" decoding="async">';
    }

    /** Pieces that the product pages of all designs share. */
    public static function product_html() {
        $svg  = static fn( $d ) => '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
        $line = static fn( $d, $t, $p ) => '<li>' . $svg( $d ) . '<span><strong>' . esc_html( $t ) . '</strong> ' . esc_html( $p ) . '</span></li>';
        return array(
            'lines' => $line( '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7z"/><circle cx="7.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>', __( 'Delivery', 'ai-site-importer' ), __( 'Say how long it takes', 'ai-site-importer' ) ) . $line( '<path d="M4 9h11a5 5 0 0 1 0 10H8"/><path d="M8 5 4 9l4 4"/>', __( 'Returns', 'ai-site-importer' ), __( 'Say what your rules are', 'ai-site-importer' ) ) . $line( '<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10.5h18M7 15h4"/>', __( 'Payment', 'ai-site-importer' ), __( 'Say how people can pay', 'ai-site-importer' ) ),
            'card'  => static fn( $css, $id, $title, $box ) => '<div class="ais-s-' . $css . '__card smx-bare" id="' . $id . '"><h2>' . esc_html( $title ) . '</h2>' . $box . '</div>',
        );
    }

    public static function sections( $all ) {
        $shop = __( 'Shop', 'ai-site-importer' );
        $e    = static fn( $s ) => esc_html( $s );
        $url  = esc_url( wc_get_page_permalink( 'shop' ) );
        $base = 'box-sizing:border-box;font-family:var(--ais-font-body,system-ui,sans-serif);color:var(--ais-ink,#16201d)';
        $in   = 'box-sizing:border-box;width:100%;max-width:1360px;margin:0 auto;padding-left:20px;padding-right:20px';
        $s    = static function ( $id, $name, $about, $html, $css, $more = array() ) use ( &$all, $shop ) {
            $all[ $id ] = $more + array( 'name' => $name, 'group' => $shop, 'description' => $about, 'html' => $html, 'css' => $css );
        };
        $s( 'store-head', __( 'Store: header with search and categories', 'ai-site-importer' ), __( 'Logo, large product search, account, saved items and cart, with your categories below.', 'ai-site-importer' ),
            '<header class="ais-s-store-head smx-hd" data-ais-section="store-head"><div class="ais-s-store-head__in smx-hd__in"><a class="ais-s-store-head__logo" href="' . esc_url( home_url( '/' ) ) . '">' . $e( get_bloginfo( 'name' ) ) . '</a>' . self::box( 'search' ) . '<div class="ais-s-store-head__links smx-hd__links">' . self::box( 'account' ) . self::box( 'saved' ) . self::box( 'cart' ) . '</div></div>' . self::box( 'strip' ) . '</header>',
            '.ais-s-store-head{' . $base . ';background:#fff;position:sticky;top:0;z-index:60;border-bottom:1px solid var(--smx-line,#e4e8e6)}.ais-s-store-head__in{' . $in . ';display:flex;align-items:center;gap:28px;padding-top:12px;padding-bottom:10px}.ais-s-store-head__logo{flex:none;display:inline-flex;align-items:center;min-height:44px;font:800 25px/1.1 var(--ais-font-heading,inherit);letter-spacing:-.035em;color:var(--ais-accent,#0b5d4b);text-decoration:none}.ais-s-store-head__links{display:flex;align-items:center;gap:6px;flex:none}@media(max-width:820px){.ais-s-store-head__in{flex-wrap:wrap;gap:8px 10px;padding:8px 14px}.ais-s-store-head__logo{font-size:21px;margin-right:auto}}' );
        $slide = static fn( $bg, $small, $title, $text, $button, $a, $b ) => '<div class="ais-s-store-hero__slide" style="background:' . $bg . '"><div class="ais-s-store-hero__text smx-ht"><span>' . $e( $small ) . '</span><h2>' . $e( $title ) . '</h2><p>' . $e( $text ) . '</p><a href="' . $url . '">' . $e( $button ) . '</a></div><div class="ais-s-store-hero__pics smx-hp">' . self::pic( $a ) . self::pic( $b ) . '</div></div>';
        $s( 'store-hero', __( 'Store: sliding banners', 'ai-site-importer' ), __( 'Large banners that change by themselves. Swipe, arrows and dots included.', 'ai-site-importer' ),
            '<section class="ais-s-store-hero" data-ais-section="store-hero"><div class="ais-s-store-hero__in" data-smx-slides><div class="ais-s-store-hero__track">'
            . $slide( 'linear-gradient(115deg,#0b5d4b,#12876c)', __( 'Mobiles and tablets', 'ai-site-importer' ), __( 'A new phone for a new year', 'ai-site-importer' ), __( 'Write one short line about your offer here.', 'ai-site-importer' ), __( 'Shop now', 'ai-site-importer' ), 'phone-max-cut', 'phone-one-cut' )
            . $slide( 'linear-gradient(115deg,#7a2e12,#c9552a)', __( 'Shoes and bags', 'ai-site-importer' ), __( 'Step out in something new', 'ai-site-importer' ), __( 'Write one short line about your offer here.', 'ai-site-importer' ), __( 'See the collection', 'ai-site-importer' ), 'backpack-green-cut', 'sneaker-cut' )
            . $slide( 'linear-gradient(115deg,#1d3b63,#3a6ea5)', __( 'Home', 'ai-site-importer' ), __( 'Make your room feel like yours', 'ai-site-importer' ), __( 'Write one short line about your offer here.', 'ai-site-importer' ), __( 'Shop home', 'ai-site-importer' ), 'lamp-cut', 'chair-cut' )
            . '</div></div></section>',
            '.ais-s-store-hero{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:16px 0 8px}.ais-s-store-hero__in{' . $in . ';position:relative}.ais-s-store-hero__track{display:grid;grid-auto-flow:column;grid-auto-columns:100%;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;border-radius:var(--smx-r,22px)}.ais-s-store-hero__track::-webkit-scrollbar{display:none}.ais-s-store-hero__slide{scroll-snap-align:start;scroll-snap-stop:always;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);align-items:center;min-height:380px;color:#fff;overflow:hidden}.ais-s-store-hero__text{padding:36px 20px 44px 72px}.ais-s-store-hero__text span{font-size:14px;font-weight:600;opacity:.9}.ais-s-store-hero__text h2{margin:10px 0 12px;font-family:var(--ais-font-heading,inherit);font-size:clamp(28px,4vw,52px);line-height:1.06;letter-spacing:-.03em;font-weight:800;text-wrap:balance}.ais-s-store-hero__text p{margin:0 0 24px;font-size:17px;opacity:.92;max-width:38ch}.ais-s-store-hero__text a{display:inline-flex;align-items:center;min-height:48px;padding:0 26px;border-radius:var(--smx-r3,12px);background:#fff;color:#16201d;font-weight:700;text-decoration:none;transition:transform .2s}.ais-s-store-hero__text a:hover{transform:translateY(-2px)}.ais-s-store-hero__pics{position:relative;align-self:stretch;min-height:300px}.ais-s-store-hero__pics img{position:absolute;width:min(66%,400px);height:auto;aspect-ratio:1;object-fit:contain;filter:drop-shadow(0 26px 30px rgba(0,0,0,.28))}.ais-s-store-hero__pics img:first-child{right:4%;top:50%;transform:translateY(-50%)}.ais-s-store-hero__pics img:last-child{left:0;top:54%;transform:translateY(-46%) scale(.86)}@media(max-width:760px){.ais-s-store-hero{padding:10px 0 4px}.ais-s-store-hero__in{padding-left:14px;padding-right:14px}.ais-s-store-hero__track{border-radius:var(--smx-r2,16px)}.ais-s-store-hero__slide{grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);min-height:212px}.ais-s-store-hero__text{padding:18px 0 30px 18px}.ais-s-store-hero__text h2{font-size:23px;margin:6px 0 8px}.ais-s-store-hero__text p{display:none}.ais-s-store-hero__text a{min-height:44px;padding:0 16px;font-size:14px;margin-top:4px}.ais-s-store-hero__pics{min-height:0}.ais-s-store-hero__pics img{width:86%}.ais-s-store-hero__pics img:last-child{display:none}}',
            array( 'items' => array( '.ais-s-store-hero__slide', 'Banner' ) ) );
        $panel = '{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:8px 0}';
        $card  = '{' . $in . '}';
        $white = 'background:#fff;border-radius:var(--smx-r,22px);padding:24px 24px 22px';
        $h     = 'margin:0;font-family:var(--ais-font-heading,inherit);font-size:clamp(20px,2vw,26px);line-height:1.2;letter-spacing:-.02em;font-weight:750';
        $s( 'store-cats', __( 'Store: category tiles', 'ai-site-importer' ), __( 'Your product categories as tiles with pictures.', 'ai-site-importer' ),
            '<section class="ais-s-store-cats" data-ais-section="store-cats"><div class="ais-s-store-cats__in"><div class="ais-s-store-cats__card"><h2>' . $e( __( 'Shop by category', 'ai-site-importer' ) ) . '</h2>' . self::box( 'cats' ) . '</div></div></section>',
            '.ais-s-store-cats' . $panel . '.ais-s-store-cats__in' . $card . '.ais-s-store-cats__card{' . $white . '}.ais-s-store-cats h2{' . $h . ';margin-bottom:18px}@media(max-width:760px){.ais-s-store-cats__in{padding-left:14px;padding-right:14px}.ais-s-store-cats__card{padding:18px 14px;border-radius:var(--smx-r2,16px)}}' );
        $s( 'store-packages', __( 'Store: package deals', 'ai-site-importer' ), __( 'Several products for one price, for Ramadan, Eid or any occasion. Shows what is inside, the old price, the saving and a countdown.', 'ai-site-importer' ),
            '<section class="ais-s-store-packages" data-ais-section="store-packages"><div class="ais-s-store-packages__in"><h2>' . $e( __( 'Package deals', 'ai-site-importer' ) ) . '</h2>' . self::box( 'packages', ' data-term="" data-count="6"' ) . '</div></section>',
            '.ais-s-store-packages{' . $base . ';padding:clamp(28px,3.4vw,52px) 0}.ais-s-store-packages__in{' . $in . '}.ais-s-store-packages h2{' . $h . ';margin-bottom:18px}' );
        $s( 'store-row', __( 'Store: sliding row of products', 'ai-site-importer' ), __( 'A heading, a link and products to slide through. Choose the products in Edit.', 'ai-site-importer' ),
            '<section class="ais-s-store-row" data-ais-section="store-row"><div class="ais-s-store-row__in"><div class="ais-s-store-row__card"><div class="ais-s-store-row__top"><h2>' . $e( __( 'On sale now', 'ai-site-importer' ) ) . '</h2><a href="' . esc_url( add_query_arg( 'smx_sale', 1, wc_get_page_permalink( 'shop' ) ) ) . '">' . $e( __( 'See all', 'ai-site-importer' ) ) . '</a></div>' . self::box( 'row', ' data-term="only:sale" data-order="date" data-count="12"' ) . '</div></div></section>',
            '.ais-s-store-row' . $panel . '.ais-s-store-row__in' . $card . '.ais-s-store-row__card{' . $white . '}.ais-s-store-row__top{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:16px}.ais-s-store-row h2{' . $h . '}.ais-s-store-row__top a{display:inline-flex;align-items:center;min-height:44px;padding:0 4px;font-weight:650;font-size:15px;color:var(--ais-accent,#0b5d4b);text-decoration:none;white-space:nowrap}.ais-s-store-row__top a:hover{text-decoration:underline}@media(max-width:760px){.ais-s-store-row__in{padding-left:14px;padding-right:14px}.ais-s-store-row__card{padding:14px 0 16px 14px;border-radius:var(--smx-r2,16px)}.ais-s-store-row__top{padding-right:14px;margin-bottom:8px}}' );
        $quad = static fn( $title, $term ) => '<div class="ais-s-store-quads__card"><h2>' . $e( $title ) . '</h2>' . self::box( 'quad', ' data-term="product_cat:' . $term . '"' ) . '</div>';
        $s( 'store-quads', __( 'Store: boxes with four products', 'ai-site-importer' ), __( 'Three boxes, each with four products of one category.', 'ai-site-importer' ),
            '<section class="ais-s-store-quads" data-ais-section="store-quads"><div class="ais-s-store-quads__in">' . $quad( __( 'Sound for every day', 'ai-site-importer' ), 'audio' ) . $quad( __( 'Pack and go', 'ai-site-importer' ), 'shoes' ) . $quad( __( 'For your kitchen', 'ai-site-importer' ), 'kitchen' ) . '</div></section>',
            '.ais-s-store-quads' . $panel . '.ais-s-store-quads__in{' . $in . ';display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.ais-s-store-quads__card{' . $white . '}.ais-s-store-quads h2{' . $h . ';margin-bottom:14px}@media(max-width:1000px){.ais-s-store-quads__in{grid-template-columns:minmax(0,1fr)}}@media(max-width:760px){.ais-s-store-quads__in{padding-left:14px;padding-right:14px;gap:12px}.ais-s-store-quads__card{padding:16px 14px;border-radius:var(--smx-r2,16px)}}',
            array( 'items' => array( '.ais-s-store-quads__card', 'Box' ) ) );
        $tile = static fn( $bg, $title, $text, $pic ) => '<a class="ais-s-store-promo__tile" href="' . $url . '" style="background:' . $bg . '"><div><h2>' . $e( $title ) . '</h2><p>' . $e( $text ) . '</p><span>' . $e( __( 'Shop now', 'ai-site-importer' ) ) . '</span></div>' . self::pic( $pic ) . '</a>';
        $s( 'store-promo', __( 'Store: two offer tiles', 'ai-site-importer' ), __( 'Two coloured tiles with a picture, for offers or categories.', 'ai-site-importer' ),
            '<section class="ais-s-store-promo" data-ais-section="store-promo"><div class="ais-s-store-promo__in">' . $tile( '#fde5d8', __( 'Work anywhere', 'ai-site-importer' ), __( 'Laptops, screens and keyboards', 'ai-site-importer' ), 'laptop-air-cut' ) . $tile( '#dcefe7', __( 'Listen better', 'ai-site-importer' ), __( 'Headphones, earbuds and speakers', 'ai-site-importer' ), 'headphones-cut' ) . '</div></section>',
            '.ais-s-store-promo' . $panel . '.ais-s-store-promo__in{' . $in . ';display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.ais-s-store-promo__tile{display:grid;grid-template-columns:minmax(0,1fr) 44%;align-items:center;min-height:236px;border-radius:var(--smx-r,22px);padding:10px 14px 10px 34px;color:#16201d;text-decoration:none;overflow:hidden}.ais-s-store-promo__tile h2{margin:0 0 8px;font-family:var(--ais-font-heading,inherit);font-size:clamp(23px,2.6vw,34px);line-height:1.1;letter-spacing:-.025em;font-weight:800}.ais-s-store-promo__tile p{margin:0 0 16px;font-size:16px;opacity:.8}.ais-s-store-promo__tile span{font-weight:700;text-decoration:underline;text-underline-offset:5px}.ais-s-store-promo__tile img{width:100%;height:auto;aspect-ratio:1;object-fit:contain;transition:transform .45s cubic-bezier(.2,.8,.2,1)}.ais-s-store-promo__tile:hover img{transform:scale(1.07) rotate(-2deg)}@media(max-width:760px){.ais-s-store-promo__in{grid-template-columns:minmax(0,1fr);gap:12px;padding-left:14px;padding-right:14px}.ais-s-store-promo__tile{min-height:150px;padding-left:20px;border-radius:var(--smx-r2,16px)}.ais-s-store-promo__tile p{font-size:15px;margin-bottom:10px}}',
            array( 'items' => array( '.ais-s-store-promo__tile', 'Tile' ) ) );
        $fact = static fn( $icon, $t, $p ) => '<li><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icon . '</svg><div><strong>' . $e( $t ) . '</strong><span>' . $e( $p ) . '</span></div></li>';
        $s( 'store-facts', __( 'Store: delivery, returns and payment', 'ai-site-importer' ), __( 'Four short facts. Write your own rules here.', 'ai-site-importer' ),
            '<section class="ais-s-store-facts" data-ais-section="store-facts"><ul class="ais-s-store-facts__in">' . $fact( '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7z"/><circle cx="7.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>', __( 'Delivery', 'ai-site-importer' ), __( 'Say how long it takes', 'ai-site-importer' ) ) . $fact( '<path d="M4 9h11a5 5 0 0 1 0 10H8"/><path d="M8 5 4 9l4 4"/>', __( 'Returns', 'ai-site-importer' ), __( 'Say what your rules are', 'ai-site-importer' ) ) . $fact( '<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10.5h18M7 15h4"/>', __( 'Payment', 'ai-site-importer' ), __( 'Say how people can pay', 'ai-site-importer' ) ) . $fact( '<path d="M5 18v-6a7 7 0 0 1 14 0v6"/><path d="M5 13H3.5v5H6v-5zM19 13h1.5v5H18v-5z"/>', __( 'Help', 'ai-site-importer' ), __( 'Say where to reach you', 'ai-site-importer' ) ) . '</ul></section>',
            '.ais-s-store-facts' . $panel . '.ais-s-store-facts__in{' . $in . ';display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;list-style:none;padding-top:0;padding-bottom:0}.ais-s-store-facts li{display:flex;gap:14px;align-items:center;background:#fff;border-radius:var(--smx-r2,18px);padding:20px}.ais-s-store-facts svg{flex:none;color:var(--ais-accent,#0b5d4b)}.ais-s-store-facts strong{display:block;font-size:16px}.ais-s-store-facts span{font-size:14px;color:#56635e}@media(max-width:1000px){.ais-s-store-facts__in{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}}@media(max-width:760px){.ais-s-store-facts__in{padding-left:14px;padding-right:14px}.ais-s-store-facts li{padding:14px;gap:10px;border-radius:var(--smx-r2,16px);align-items:flex-start;flex-direction:column}}',
            array( 'items' => array( '.ais-s-store-facts li', 'Fact' ) ) );
        $s( 'store-recent', __( 'Store: recently viewed', 'ai-site-importer' ), __( 'What this visitor looked at before. Shows itself only when there is something.', 'ai-site-importer' ),
            '<section class="ais-s-store-recent" data-ais-section="store-recent"><div class="ais-s-store-recent__in">' . self::box( 'recent' ) . '</div></section>',
            '.ais-s-store-recent' . $panel . '.ais-s-store-recent__in' . $card . '.ais-s-store-recent .smx-recent{' . $white . '}.ais-s-store-recent h2{' . $h . ';margin-bottom:16px}.ais-s-store-recent:not(:has(.smx-recent:not([hidden]),.smx-placeholder)){padding:0}@media(max-width:760px){.ais-s-store-recent__in{padding-left:14px;padding-right:14px}.ais-s-store-recent .smx-recent{padding:14px 0 16px 14px;border-radius:var(--smx-r2,16px)}}' );
        $s( 'store-list', __( 'Store: list page with filters', 'ai-site-importer' ), __( 'Filters on the left, sorted products on the right. For the shop and its categories.', 'ai-site-importer' ),
            '<section class="ais-s-store-list smx-lp" data-ais-section="store-list"><div class="ais-s-store-list__in"><aside class="ais-s-store-list__side">' . self::box( 'filters' ) . '</aside><div class="ais-s-store-list__main smx-lp__main">' . self::box( 'notices' ) . self::box( 'crumbs' ) . self::box( 'archive-title' ) . self::box( 'archive-text' ) . self::box( 'products', ' data-cols="4"' ) . '</div></div></section>',
            '.ais-s-store-list{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:16px 0 40px}.ais-s-store-list__in{' . $in . ';display:grid;grid-template-columns:270px minmax(0,1fr);gap:16px;align-items:start}.ais-s-store-list__side{background:#fff;border-radius:var(--smx-r,22px);padding:18px;position:sticky;top:150px;max-height:calc(100vh - 170px);overflow:auto;scrollbar-width:thin}.ais-s-store-list__main{background:#fff;border-radius:var(--smx-r,22px);padding:20px 22px 30px;min-width:0}.ais-s-store-list h1{margin:4px 0 6px;font-family:var(--ais-font-heading,inherit);font-size:clamp(24px,2.6vw,34px);line-height:1.15;letter-spacing:-.025em;font-weight:800}@media(max-width:1000px){.ais-s-store-list__in{grid-template-columns:minmax(0,1fr)}.ais-s-store-list__side{display:none}}@media(max-width:760px){.ais-s-store-list{padding:10px 0 28px}.ais-s-store-list__in{padding-left:0;padding-right:0}.ais-s-store-list__main{border-radius:0;padding:14px}}' );
        $lines = self::product_html()['lines'];
        $part = static fn( $id, $title, $box ) => '<div class="ais-s-store-product__card" id="' . $id . '"><h2>' . $e( $title ) . '</h2>' . $box . '</div>';
        $s( 'store-product', __( 'Store: product page', 'ai-site-importer' ), __( 'Pictures, choices with their own price, highlights, description, specifications, reviews and related products.', 'ai-site-importer' ),
            '<section class="ais-s-store-product smx-pp" data-ais-section="store-product"><div class="ais-s-store-product__in"><div class="ais-s-store-product__card">' . self::box( 'notices' ) . '<div class="ais-s-store-product__top smx-pp__top"><div class="ais-s-store-product__media">' . self::box( 'pictures' ) . '</div><div class="ais-s-store-product__info"><div class="ais-s-store-product__path">' . self::box( 'crumbs' ) . self::box( 'share' ) . '</div>' . self::box( 'title' ) . self::box( 'rating' ) . self::box( 'price' ) . self::box( 'short' ) . self::box( 'add' ) . '<ul class="ais-s-store-product__lines">' . $lines . '</ul>' . self::box( 'highlights' ) . self::box( 'facts' ) . '</div></div></div>'
            . $part( 'together', __( 'Buy it together', 'ai-site-importer' ), self::box( 'together' ) )
            . '<div class="ais-s-store-product__two">' . $part( 'about', __( 'About this product', 'ai-site-importer' ), self::box( 'desc' ) ) . $part( 'specs', __( 'Specifications', 'ai-site-importer' ), self::box( 'specs' ) ) . '</div>'
            . $part( 'reviews-part', __( 'Reviews', 'ai-site-importer' ), self::box( 'reviews' ) )
            . '<div class="ais-s-store-product__card is-more smx-pp__more"><h2>' . $e( __( 'You may also like', 'ai-site-importer' ) ) . '</h2>' . self::box( 'related', ' data-count="10"' ) . '</div></div></section>',
            '.ais-s-store-product{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:16px 0 8px}.ais-s-store-product__in{' . $in . ';display:grid;gap:16px}.ais-s-store-product__card{background:#fff;border-radius:var(--smx-r,22px);padding:28px;min-width:0;scroll-margin-top:170px}.ais-s-store-product__top{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.08fr);gap:48px;align-items:start}.ais-s-store-product__media{position:sticky;top:158px}.ais-s-store-product__info{display:grid;gap:14px;min-width:0}.ais-s-store-product__path{display:flex;justify-content:space-between;align-items:center;gap:12px}.ais-s-store-product h1{margin:0;font-family:var(--ais-font-heading,inherit);font-size:clamp(24px,2.7vw,36px);line-height:1.18;letter-spacing:-.025em;font-weight:750;text-wrap:balance}.ais-s-store-product h2{' . $h . ';margin-bottom:18px}.ais-s-store-product__lines{list-style:none;margin:6px 0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;font-size:14px;line-height:1.4}.ais-s-store-product__lines li{background:var(--smx-bg,#f2f4f3);border-radius:var(--smx-r2,16px);padding:14px}.ais-s-store-product__lines svg{display:block;color:var(--ais-accent,#0b5d4b);margin-bottom:8px}.ais-s-store-product__lines strong{display:block;font-size:15px}.ais-s-store-product__two{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);gap:16px;align-items:start}@media(max-width:900px){.ais-s-store-product{padding:0}.ais-s-store-product__in{padding-left:0;padding-right:0;gap:10px}.ais-s-store-product__card{border-radius:0;padding:16px 14px}.ais-s-store-product__card.is-more{padding-right:0}.ais-s-store-product__top{grid-template-columns:minmax(0,1fr);gap:18px}.ais-s-store-product__media{position:static}.ais-s-store-product__two{grid-template-columns:minmax(0,1fr);gap:10px}}@media(max-width:480px){.ais-s-store-product__lines{grid-template-columns:minmax(0,1fr);gap:8px}.ais-s-store-product__lines li{display:flex;gap:12px;align-items:center;padding:10px 14px}.ais-s-store-product__lines svg{margin:0}}' );
        $col = static function ( $title, $links, $end = '' ) use ( $e ) {
            $out = '<div><strong>' . $e( $title ) . '</strong>';
            foreach ( $links as $l ) {
                $out .= '<a href="' . esc_url( $l[1] ) . '">' . $e( $l[0] ) . '</a>';
            }
            return $out . $end . '</div>';
        };
        $s( 'store-foot', __( 'Store: footer', 'ai-site-importer' ), __( 'Columns of links and your contact details.', 'ai-site-importer' ),
            '<footer class="ais-s-store-foot" data-ais-section="store-foot"><div class="ais-s-store-foot__in"><div class="is-about"><strong>' . $e( get_bloginfo( 'name' ) ) . '</strong><p>' . $e( __( 'One or two lines about your shop.', 'ai-site-importer' ) ) . '</p></div>'
            . $col( __( 'Shop', 'ai-site-importer' ), array( array( __( 'All products', 'ai-site-importer' ), wc_get_page_permalink( 'shop' ) ), array( __( 'On sale', 'ai-site-importer' ), add_query_arg( 'smx_sale', 1, wc_get_page_permalink( 'shop' ) ) ) ), self::box( 'topcats' ) )
            . $col( __( 'Your order', 'ai-site-importer' ), array( array( __( 'Cart', 'ai-site-importer' ), wc_get_cart_url() ), array( __( 'Checkout', 'ai-site-importer' ), wc_get_checkout_url() ), array( __( 'My account', 'ai-site-importer' ), wc_get_page_permalink( 'myaccount' ) ), array( __( 'Track an order', 'ai-site-importer' ), self::link( 'track' ) ), array( __( 'Contact', 'ai-site-importer' ), self::link( 'contact' ) ) ), self::box( 'rules' ) )
            . '<div class="smx-bare"><strong>' . $e( __( 'Contact', 'ai-site-importer' ) ) . '</strong>' . self::box( 'talk' ) . '</div>' . self::box( 'base' ) . '</div></footer>',
            '.ais-s-store-foot{' . $base . ';background:#12211d;color:#dbe6e1;border-top:20px solid var(--smx-bg,#f2f4f3);padding:52px 0 60px}.ais-s-store-foot__in{' . $in . ';display:grid;grid-template-columns:minmax(0,1.6fr) repeat(3,minmax(0,1fr));gap:36px}.ais-s-store-foot strong{display:block;margin-bottom:12px;color:#fff;font-size:15px}.ais-s-store-foot .is-about strong{font-size:22px;letter-spacing:-.03em}.ais-s-store-foot a{display:flex;align-items:center;min-height:44px;color:inherit;text-decoration:none;font-size:15px}.ais-s-store-foot a:hover{color:#fff;text-decoration:underline}.ais-s-store-foot p{margin:0;min-height:40px;font-size:15px;line-height:1.6}@media(max-width:820px){.ais-s-store-foot{padding:36px 0 110px}.ais-s-store-foot__in{grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 18px}.ais-s-store-foot .is-about{grid-column:1/-1}}' );
        $s( 'store-page', __( 'Store: cart, checkout or account', 'ai-site-importer' ), __( 'A clean frame around the WooCommerce cart, checkout or account.', 'ai-site-importer' ),
            '<section class="ais-s-store-page smx-cp" data-ais-section="store-page"><div class="ais-s-store-page__in"><h1>' . $e( __( 'Your cart', 'ai-site-importer' ) ) . '</h1><div class="ais-s-store-page__body smx-cp__body">[woocommerce_cart]</div></div></section>',
            '.ais-s-store-page{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:28px 0 60px;min-height:52vh}.ais-s-store-page__in{' . $in . '}.ais-s-store-page h1{margin:0 0 18px;font-family:var(--ais-font-heading,inherit);font-size:clamp(26px,3vw,38px);letter-spacing:-.03em;font-weight:800}@media(max-width:760px){.ais-s-store-page{padding:18px 0 90px}.ais-s-store-page__in{padding-left:14px;padding-right:14px}}' );
        $track = esc_url( self::link( 'track' ) );
        $s( 'store-track', __( 'Store: track an order', 'ai-site-importer' ), __( 'A customer fills in the order number and the email or phone, and sees where the order is.', 'ai-site-importer' ),
            '<section class="ais-s-store-track smx-tp" data-ais-section="store-track"><div class="ais-s-store-track__in"><h1>' . $e( __( 'Track your order', 'ai-site-importer' ) ) . '</h1><p>' . $e( __( 'You find the order number in your confirmation email.', 'ai-site-importer' ) ) . '</p>' . self::box( 'track' ) . '</div></section>',
            '.ais-s-store-track{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:clamp(28px,5vw,64px) 0 clamp(48px,7vw,96px);min-height:56vh}.ais-s-store-track__in{box-sizing:border-box;width:100%;max-width:820px;margin:0 auto;padding-left:16px;padding-right:16px}.ais-s-store-track h1{margin:0 0 6px;font-family:var(--ais-font-heading,inherit);font-size:clamp(28px,4vw,46px);letter-spacing:-.035em;line-height:1.08;font-weight:800}.ais-s-store-track__in>p{margin:0 0 24px;font-size:17px;color:#46534e}' );
        $field = static fn( $label, $name, $type, $more = '' ) => '<label><span>' . $e( $label ) . '</span>' . ( 'textarea' === $type ? '<textarea name="' . $name . '" rows="6"' . $more . '></textarea>' : '<input type="' . $type . '" name="' . $name . '"' . $more . '>' ) . '</label>';
        $s( 'store-contact', __( 'Store: contact page', 'ai-site-importer' ), __( 'A contact form beside your phone, WhatsApp, email and address. Messages arrive in Messages and by email.', 'ai-site-importer' ),
            '<section class="ais-s-store-contact" data-ais-section="store-contact"><div class="ais-s-store-contact__in"><div class="ais-s-store-contact__side"><h1>' . $e( __( 'How can we help?', 'ai-site-importer' ) ) . '</h1><p>' . $e( __( 'Say when you are open and how fast you usually answer.', 'ai-site-importer' ) ) . '</p>' . self::box( 'talk' ) . '<a href="' . $track . '">' . $e( __( 'Where is my order?', 'ai-site-importer' ) ) . '</a></div>'
            . '<form method="post" data-ais-form-id="contact"><div>' . $field( __( 'Name', 'ai-site-importer' ), 'ais_name', 'text', ' required autocomplete="name"' ) . $field( __( 'Email', 'ai-site-importer' ), 'ais_email', 'email', ' required autocomplete="email"' ) . '</div>' . $field( __( 'Subject', 'ai-site-importer' ), 'ais_subject', 'text' ) . $field( __( 'Message', 'ai-site-importer' ), 'ais_message', 'textarea', ' required' ) . '<button type="submit">' . $e( __( 'Send message', 'ai-site-importer' ) ) . '</button></form></div></section>',
            '.ais-s-store-contact{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:clamp(28px,5vw,64px) 0 clamp(48px,7vw,96px)}.ais-s-store-contact__in{' . $in . ';display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.25fr);gap:clamp(24px,5vw,80px);align-items:start}.ais-s-store-contact h1{margin:0 0 12px;font-family:var(--ais-font-heading,inherit);font-size:clamp(30px,4.6vw,58px);letter-spacing:-.04em;line-height:1.04;font-weight:800;text-wrap:balance}.ais-s-store-contact p{margin:0 0 26px;font-size:17px;line-height:1.6;color:#46534e}.ais-s-store-contact ul{list-style:none;margin:0 0 18px;padding:0}.ais-s-store-contact li{display:grid;grid-template-columns:96px minmax(0,1fr);gap:12px;padding:14px 0;border-top:1px solid #cfd6d3;font-size:16px}.ais-s-store-contact__side>a{display:inline-flex;align-items:center;min-height:44px;color:var(--ais-accent,#0b5d4b);font-weight:650;text-underline-offset:5px}.ais-s-store-contact form{background:#fff;border:1px solid var(--smx-line,#e4e8e6);border-radius:var(--smx-r,22px);padding:clamp(18px,2.6vw,34px);display:grid;gap:16px}.ais-s-store-contact form>div:not([class]){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.ais-s-store-contact label span{display:block;margin-bottom:6px;font-weight:600;font-size:15px}.ais-s-store-contact :is(input,textarea):not([type=hidden]){box-sizing:border-box;width:100%;min-height:50px;border:1px solid #b9c5c0;border-radius:var(--smx-r3,12px);padding:11px 14px;font:inherit;font-size:16px;color:inherit;background:#fff}.ais-s-store-contact button{min-height:54px;border:0;border-radius:var(--smx-r3,12px);background:var(--ais-accent,#0b5d4b);color:#fff;font-weight:700;font-size:16px;line-height:1;font-family:inherit;cursor:pointer}@media(max-width:860px){.ais-s-store-contact__in{grid-template-columns:minmax(0,1fr)}.ais-s-store-contact form>div:not([class]){grid-template-columns:minmax(0,1fr)}}' );
        $s( 'store-text', __( 'Store: text page', 'ai-site-importer' ), __( 'Questions and answers in a calm column, for delivery, returns and other rules.', 'ai-site-importer' ),
            '<section class="ais-s-store-text" data-ais-section="store-text"><div class="ais-s-store-text__in"><h1>' . $e( __( 'Title of the page', 'ai-site-importer' ) ) . '</h1><h2>' . $e( __( 'A question', 'ai-site-importer' ) ) . '</h2><p>' . $e( __( 'The answer in one or two sentences.', 'ai-site-importer' ) ) . '</p></div></section>',
            '.ais-s-store-text{' . $base . ';background:var(--smx-bg,#f2f4f3);padding:clamp(28px,5vw,72px) 0 clamp(56px,8vw,112px);min-height:56vh}.ais-s-store-text__in{box-sizing:border-box;width:100%;max-width:800px;margin:0 auto;padding-left:16px;padding-right:16px}.ais-s-store-text h1{margin:0 0 clamp(20px,3vw,36px);font-family:var(--ais-font-heading,inherit);font-size:clamp(30px,5vw,58px);letter-spacing:-.04em;line-height:1.05;font-weight:800;text-wrap:balance}.ais-s-store-text h2{margin:0;padding-top:24px;border-top:1px solid #cfd6d3;font-family:var(--ais-font-heading,inherit);font-size:clamp(19px,2vw,24px);letter-spacing:-.02em;line-height:1.3;font-weight:700}.ais-s-store-text p{margin:8px 0 26px;font-size:17px;line-height:1.7;color:#3c4844}' );
        $s( 'store-404', __( 'Store: page not found', 'ai-site-importer' ), __( 'A friendly page for addresses that do not exist, with search, categories and popular products.', 'ai-site-importer' ),
            '<section class="ais-s-store-404" data-ais-section="store-404"><div class="ais-s-store-404__in"><div class="ais-s-store-404__top"><div><strong>404</strong><h1>' . $e( __( 'This page is not here', 'ai-site-importer' ) ) . '</h1><p>' . $e( __( 'The address may be old or mistyped. Search for a product, or start again from the shop.', 'ai-site-importer' ) ) . '</p>' . self::box( 'search' ) . '<div class="ais-s-store-404__go"><a href="' . $url . '">' . $e( __( 'All products', 'ai-site-importer' ) ) . '</a><a href="' . esc_url( home_url( '/' ) ) . '">' . $e( __( 'Home page', 'ai-site-importer' ) ) . '</a><a href="' . $track . '">' . $e( __( 'Track an order', 'ai-site-importer' ) ) . '</a></div></div>' . self::pic( 'backpack-green-cut' ) . '</div><div class="ais-s-store-404__more smx-bare"><h2>' . $e( __( 'Popular in the shop', 'ai-site-importer' ) ) . '</h2>' . self::box( 'row', ' data-term="" data-order="popular" data-count="10"' ) . '</div></div></section>',
            '.ais-s-store-404{' . $base . ';overflow-x:clip;background:var(--smx-bg,#f2f4f3);padding:clamp(18px,3vw,40px) 0 clamp(40px,6vw,80px)}.ais-s-store-404__in{' . $in . '}.ais-s-store-404__top{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:30px;align-items:center;padding:clamp(10px,3vw,40px) 0}.ais-s-store-404__top strong{display:block;font-size:17px;font-weight:700;color:var(--ais-accent,#0b5d4b)}.ais-s-store-404 h1{margin:8px 0 14px;font-family:var(--ais-font-heading,inherit);font-size:clamp(34px,6vw,80px);line-height:1;letter-spacing:-.045em;font-weight:800;text-wrap:balance}.ais-s-store-404 p{margin:0 0 24px;font-size:18px;line-height:1.55;max-width:44ch;color:#46534e}.ais-s-store-404 .smx-search{background:#fff;max-width:560px}.ais-s-store-404__go{display:flex;flex-wrap:wrap;gap:8px 24px;margin-top:16px}.ais-s-store-404__go a{display:inline-flex;align-items:center;min-height:44px;color:inherit;font-weight:650;text-underline-offset:6px}.ais-s-store-404__top img{display:block;width:min(100%,400px);height:auto;margin:0 auto;transform:rotate(9deg)}.ais-s-store-404__more{background:#fff;border-radius:var(--smx-r,22px);padding:24px}.ais-s-store-404 h2{' . $h . ';margin-bottom:16px}@media(max-width:760px){.ais-s-store-404__in{padding-left:14px;padding-right:14px}.ais-s-store-404__top{grid-template-columns:minmax(0,1fr)}.ais-s-store-404__top img{width:200px;order:-1}.ais-s-store-404__more{padding:16px 0 16px 14px;border-radius:var(--smx-r2,16px)}}' );
        return $all;
    }

    /* ---- One click: a whole store ------------------------------------------------- */

    public static function money( $n ) {
        // The sample prices suit rupees; other currencies get smaller numbers.
        return ! $n ? '' : ( in_array( get_woocommerce_currency(), array( 'PKR', 'INR', 'BDT', 'LKR', 'NPR' ), true ) ? $n : round( $n / 280 ) - .01 );
    }

    private static function upload( $file, $title ) {
        $old = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_smwp_store_file', 'meta_value' => $file, 'fields' => 'ids', 'numberposts' => 1 ) );
        if ( $old ) {
            return $old[0];
        }
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $up = wp_upload_bits( 'store-' . $file, null, file_get_contents( AI_SITE_IMPORTER_PATH . 'assets/store/' . $file ) );
        if ( ! empty( $up['error'] ) ) {
            return 0;
        }
        $id = wp_insert_attachment( array( 'post_mime_type' => 'image/webp', 'post_title' => $title, 'post_status' => 'inherit' ), $up['file'] );
        wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['file'] ) );
        update_post_meta( $id, '_wp_attachment_image_alt', $title );
        update_post_meta( $id, '_smwp_store_file', $file );
        update_post_meta( $id, self::SAMPLE, 1 );
        return $id;
    }

    /** Small steps, so that no web host stops it half way. */
    public static function ajax_step() {
        // WooCommerce fills its colour and size filters later in the background; here at once, so the first visitor finds products.
        add_filter( 'pre_option_woocommerce_attribute_lookup_direct_updates', static fn() => 'yes' );
        check_ajax_referer( 'smwp_store', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        }
        $kit  = sanitize_key( $_POST['kit'] ?? 'store' );
        $kit  = isset( AI_Site_Importer_Store_Kits::all()[ $kit ] ) ? $kit : 'store';
        $set  = AI_Site_Importer_Store_Kits::all()[ $kit ]['data'] ?? '';
        $data = require AI_SITE_IMPORTER_PATH . 'includes/store-samples' . ( $set ? '-' . $set : '' ) . '.php';
        $step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
        $do   = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : 'make';
        if ( 'remove' === $do ) {
            $ids  = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => self::SAMPLE, 'fields' => 'ids', 'numberposts' => 20 ) );
            $kept = (int) ( $_POST['kept'] ?? 0 );
            foreach ( $ids as $id ) {
                $item = wc_get_product( $id );
                if ( $item && self::print_of( $item ) !== (string) get_post_meta( $id, self::SAMPLE, true ) ) {
                    delete_post_meta( $id, self::SAMPLE ); // Somebody made it their own product.
                    $kept++;
                } else {
                    wp_trash_post( $id );
                    if ( 'trash' !== get_post_status( $id ) && get_post( $id ) ) {
                        delete_post_meta( $id, self::SAMPLE );
                    }
                }
            }
            $say = __( 'The sample products are in the Trash, where you can get them back for 30 days. Your pages, pictures and own products stay.', 'ai-site-importer' );
            if ( $kept ) {
                /* translators: %d: number of products */
                $say .= ' ' . sprintf( _n( '%d sample that you had changed was kept.', '%d samples that you had changed were kept.', $kept, 'ai-site-importer' ), $kept );
            }
            wp_send_json_success( array( 'done' => ! $ids, 'kept' => $kept, 'say' => $ids ? __( 'Removing sample products…', 'ai-site-importer' ) : $say ) );
        }
        $with  = '0' !== ( $_POST['samples'] ?? '1' );
        if ( ! $with ) {
            $data = array( 'products' => array(), 'categories' => array(), 'together' => array() ) + $data;
        }
        $per   = 3;
        $last  = (int) ceil( count( $data['products'] ) / $per );
        $whole = ! empty( $_POST['whole'] );
        if ( 0 === $step ) {
            if ( $whole || ! $with ) {
                self::clear_others( array_column( $data['products'], 0 ), array_keys( $data['categories'] ) );
            }
            self::categories( $data['categories'] );
        } elseif ( $step <= $last ) {
            foreach ( array_slice( $data['products'], ( $step - 1 ) * $per, $per ) as $i => $p ) {
                self::product( $p, $data, ( $step - 1 ) * $per + $i );
            }
        } else {
            foreach ( $data['together'] as $key => $with ) {
                $item = wc_get_product( self::by_key( $key ) );
                if ( $item && ! $item->get_cross_sell_ids() ) {
                    $item->set_cross_sell_ids( array_filter( array_map( array( __CLASS__, 'by_key' ), $with ) ) );
                    $item->save();
                }
            }
            AI_Site_Importer_Preview::keep( AI_Site_Importer_Store_Kits::all()[ $kit ]['name'] );
            $home = self::pages( $whole, $kit );
            AI_Site_Importer_Preview::applied();
            wp_send_json_success( array( 'done' => true, 'say' => __( 'Your store is ready.', 'ai-site-importer' ), 'open' => get_permalink( $home ), 'edit' => admin_url( 'admin.php?page=ai-site-editor&post_id=' . $home ) ) );
        }
        /* translators: 1: number of products so far, 2: all */
        wp_send_json_success( array( 'done' => false, 'part' => ( $step + 1 ) / ( $last + 2 ), 'say' => $step ? sprintf( __( '%1$d of %2$d products', 'ai-site-importer' ), min( $step * $per, count( $data['products'] ) ), count( $data['products'] ) ) : __( 'Categories are ready', 'ai-site-importer' ) ) );
    }

    /** Phones do not belong in a clothes shop: untouched samples of another design go to the Trash. */
    /** Sample products nobody changed. */
    public static function untouched() {
        $out = array();
        foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => self::SAMPLE, 'fields' => 'ids', 'numberposts' => 200 ) ) as $id ) {
            $item = wc_get_product( $id );
            if ( $item && self::print_of( $item ) === (string) get_post_meta( $id, self::SAMPLE, true ) ) {
                $out[] = $id;
            }
        }
        return $out;
    }

    private static function clear_others( array $keys, array $cats ) {
        foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => self::SAMPLE, 'fields' => 'ids', 'numberposts' => 200 ) ) as $id ) {
            $item = wc_get_product( $id );
            if ( $item && ! in_array( get_post_meta( $id, '_smwp_store_key', true ), $keys, true ) && self::print_of( $item ) === (string) get_post_meta( $id, self::SAMPLE, true ) ) {
                wp_trash_post( $id );
            }
        }
        // Their categories go too, when nothing of yours is in them and nobody renamed them.
        foreach ( (array) get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'meta_key' => self::SAMPLE ) ) as $t ) {
            if ( $t instanceof WP_Term && ! in_array( $t->slug, $cats, true ) && get_term_meta( $t->term_id, self::SAMPLE, true ) === $t->name && ! get_term_children( $t->term_id, 'product_cat' )
                && ! get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'fields' => 'ids', 'numberposts' => 1, 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'terms' => $t->term_id ) ) ) ) ) {
                wp_delete_term( $t->term_id, 'product_cat' );
            }
        }
    }

    private static function categories( array $list ) {
        $i = 0;
        foreach ( $list as $slug => $c ) {
            $t  = get_term_by( 'slug', $slug, 'product_cat' );
            $id = $t ? $t->term_id : 0;
            if ( ! $id ) {
                $made = wp_insert_term( $c[0], 'product_cat', array( 'slug' => $slug, 'description' => $c[2] ) );
                $id   = is_wp_error( $made ) ? 0 : $made['term_id'];
                if ( $id ) {
                    update_term_meta( $id, self::SAMPLE, $c[0] );
                }
            }
            if ( $id && ! get_term_meta( $id, 'thumbnail_id', true ) ) {
                update_term_meta( $id, 'thumbnail_id', self::upload( $c[1] . '.webp', $c[0] ) );
                update_term_meta( $id, 'order', $i );
            }
            $i++;
        }
        self::attribute( 'colour', __( 'Colour', 'ai-site-importer' ) );
        self::attribute( 'memory', __( 'Memory and storage', 'ai-site-importer' ) );
        self::attribute( 'size', __( 'Size', 'ai-site-importer' ) );
    }

    public static function attribute( $slug, $label ) {
        return wc_attribute_taxonomy_id_by_name( $slug ) ?: wc_create_attribute( array( 'name' => $label, 'slug' => $slug, 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false ) );
    }

    const DOTS = array( 'Blue' => '#2f6fde', 'Green' => '#2b8a6e', 'Black' => '#23272e', 'Red' => '#d64933', 'Purple' => '#9775fa', 'Grey' => '#adb5bd', 'Pink' => '#f3a6bd', 'White' => '#ffffff', 'Beige' => '#d8c3a5', 'Brown' => '#8a5a34', 'Yellow' => '#d3a03c', 'Wine' => '#7d2436', 'Camel' => '#b98a58', 'Rust' => '#a4492e', 'Stone' => '#b9ab92', 'Olive' => '#6b6d45', 'Oat' => '#d8cbb5', 'Sky' => '#9db4c8', 'Navy' => '#27324a', 'Sage' => '#93a98f', 'Amber' => '#a0591f', 'Sand' => '#d9c1a0', 'Mint' => '#a9dcc5', 'Rose' => '#f0b0aa', 'Violet' => '#6a55c4', 'Coral' => '#f2694f', 'Silver' => '#c2c6ce', 'Plum' => '#5a2743' );

    /** The value of a shop-wide attribute, made when it is new. */
    public static function term( $attribute, $name, $colour = '' ) {
        $tax = wc_attribute_taxonomy_name( $attribute );
        if ( ! taxonomy_exists( $tax ) ) {
            register_taxonomy( $tax, 'product' );
        }
        $term = get_term_by( 'name', $name, $tax );
        if ( ! $term ) {
            $made = wp_insert_term( $name, $tax );
            $term = is_wp_error( $made ) ? null : get_term( $made['term_id'] );
            if ( $term ) {
                update_term_meta( $term->term_id, 'order', $term->term_id ); // Shown in the order they were made: S, M, L.
            }
        }
        if ( $term && '' !== $colour && ( ! get_term_meta( $term->term_id, 'smwp_colour', true ) ) ) {
            update_term_meta( $term->term_id, 'smwp_colour', $colour );
        }
        return $term;
    }

    /** @param array $list attribute slug => array of terms, @param array $vary slugs that make variants */
    public static function attributes( array $list, array $vary ) {
        $out = array();
        $n   = 0;
        foreach ( $list as $slug => $terms ) {
            $a = new WC_Product_Attribute();
            $a->set_id( wc_attribute_taxonomy_id_by_name( $slug ) );
            $a->set_name( wc_attribute_taxonomy_name( $slug ) );
            $a->set_options( wp_list_pluck( $terms, 'term_id' ) );
            $a->set_visible( true );
            $a->set_variation( in_array( $slug, $vary, true ) );
            $a->set_position( $n++ );
            $out[] = $a;
        }
        return $out;
    }

    private static function by_key( $key ) {
        $ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_smwp_store_key', 'meta_value' => $key, 'fields' => 'ids', 'numberposts' => 1 ) );
        return $ids ? (int) $ids[0] : 0;
    }

    private static function product( array $p, array $data, $n ) {
        list( $pic, $name, $cat, $price, $sale, $colour ) = $p;
        if ( self::by_key( $pic ) ) {
            return;
        }
        $choices = $data['choices'][ $pic ] ?? array();
        $more    = $data['details'][ $cat ];
        $gallery = array_filter( array_map( static fn( $g ) => self::upload( $g . '.webp', $name ), $data['gallery'][ $pic ] ?? array() ) );
        $text    = '';
        foreach ( array_chunk( $more[2], 2 ) as $i => $two ) {
            $text .= '<h3>' . esc_html( $two[0] ) . '</h3><p>' . esc_html( $two[1] ) . '</p>' . ( isset( $gallery[ $i ] ) ? wp_get_attachment_image( $gallery[ $i ], 'large', false, array( 'alt' => '' ) ) : '' ) . "\n";
        }
        $c     = get_term_by( 'slug', $cat, 'product_cat' );
        $item  = $choices ? new WC_Product_Variable() : new WC_Product_Simple();
        $terms = array();
        foreach ( $choices ? $choices : array( 'colour' => array( $colour => 0 ) ) as $slug => $values ) {
            foreach ( array_keys( $values ) as $v ) {
                $terms[ $slug ][ $v ] = self::term( $slug, (string) $v, 'colour' === $slug ? self::DOTS[ $v ] ?? '' : '' );
            }
            $terms[ $slug ] = array_filter( $terms[ $slug ] );
        }
        $props = array(
            'name'              => $name,
            'status'            => 'publish',
            'short_description' => $data['categories'][ $cat ][2],
            'description'       => $text . '<p><em>' . esc_html__( 'This is a sample product. Write your own description here.', 'ai-site-importer' ) . '</em></p>',
            'category_ids'      => $c ? array( $c->term_id ) : array(),
            'featured'          => 0 === $n % 5,
            'image_id'          => self::upload( $pic . '.webp', $name ),
            'gallery_image_ids' => $gallery,
            'attributes'        => self::attributes( $terms, array_keys( $choices ) ),
            'date_created'      => time() - $n * HOUR_IN_SECONDS,
        );
        if ( ! $choices ) {
            $props += array( 'regular_price' => self::money( $price ), 'sale_price' => self::money( $sale ) );
        } else {
            $props['default_attributes'] = array();
            foreach ( $terms as $slug => $list ) {
                $props['default_attributes'][ wc_attribute_taxonomy_name( $slug ) ] = reset( $list )->slug;
            }
            if ( 'laptop-air' === $pic ) {
                $props['default_attributes']['pa_memory'] = $terms['memory']['16 GB + 512 GB']->slug;
            }
        }
        $item->set_props( $props );
        $item->update_meta_data( '_smwp_store_key', $pic );
        $item->update_meta_data( AI_Site_Importer_Store_Product::HIGHLIGHTS, $more[0] );
        $item->update_meta_data( AI_Site_Importer_Store_Product::SPECS, $data['specs'][ $pic ] ?? $more[1] );
        $id = $item->save();
        if ( $choices ) {
            $sets = array( array() );
            foreach ( $choices as $slug => $values ) {
                $next = array();
                foreach ( $sets as $set ) {
                    foreach ( $values as $v => $x ) {
                        $next[] = $set + array( $slug => array( (string) $v, $x ) );
                    }
                }
                $sets = $next;
            }
            foreach ( $sets as $k => $set ) {
                $add  = 0;
                $face = 0;
                $attr = array();
                foreach ( $set as $slug => $v ) {
                    $attr[ wc_attribute_taxonomy_name( $slug ) ] = $terms[ $slug ][ $v[0] ]->slug;
                    if ( is_string( $v[1] ) ) {
                        $face = self::upload( $v[1] . '.webp', $name . ', ' . $v[0] );
                    } else {
                        $add += $v[1];
                    }
                }
                $x = new WC_Product_Variation();
                $x->set_props( array( 'parent_id' => $id, 'attributes' => $attr, 'regular_price' => self::money( $price + $add ), 'sale_price' => $sale ? self::money( $sale + $add ) : '', 'image_id' => $face, 'menu_order' => $k, 'status' => 'publish' ) );
                $x->save();
            }
            WC_Product_Variable::sync( $id );
        }
        update_post_meta( $id, self::SAMPLE, self::print_of( wc_get_product( $id ) ) );
    }

    /** What the shop owner would have changed to make a sample their own. */
    private static function print_of( $item ) {
        return md5( wp_json_encode( array( $item->get_name(), $item->get_description(), $item->get_short_description(), (float) $item->get_price(), (float) $item->get_regular_price(), $item->get_children(), $item->get_meta( AI_Site_Importer_Store_Product::HIGHLIGHTS ), $item->get_meta( AI_Site_Importer_Store_Product::SPECS ), $item->get_image_id(), $item->get_gallery_image_ids(), $item->get_sku(), $item->get_type() ) ) );
    }

    private static function page( $title, $slug, array $ids, $vars = '' ) {
        $old = get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => '_smwp_store_page', 'meta_value' => $slug, 'fields' => 'ids', 'numberposts' => 1 ) );
        if ( $old && 'trash' !== get_post_status( $old[0] ) ) {
            return $old[0]; // Made before and perhaps edited since: never replaced.
        }
        list( $html, $css ) = self::compose( $ids );
        $page = AI_Site_Importer_Builder::create_page( $title, $slug, 'empty', get_bloginfo( 'name' ), false, 'publish' );
        if ( ! $page ) {
            return 0;
        }
        wp_update_post( array( 'ID' => $page, 'post_content' => wp_slash( "<!-- wp:html -->\n" . $html . '<!-- /wp:html -->' ) ) );
        update_post_meta( $page, '_ai_site_importer_head', wp_slash( AI_Site_Importer_Builder::page_head( $vars . $css ) ) );
        update_post_meta( $page, '_smwp_store_page', $slug );
        return $page;
    }

    /** Markup and styles of a list of sections; nothing is stored. The preview uses it too. */
    public static function compose( array $ids ) {
        $html = '';
        $css  = '';
        foreach ( $ids as $id ) {
            $s     = AI_Site_Importer_Sections::get( is_array( $id ) ? $id[0] : $id );
            $piece = $s['html'];
            foreach ( is_array( $id ) ? $id[1] : array() as $from => $to ) {
                $piece = str_replace( $from, $to, $piece );
            }
            // A part that shows one product names its sample; here it becomes the product itself.
            $piece = preg_replace_callback( '/data-key="([\w-]+)"/', static fn( $m ) => 'data-product="' . ( self::by_key( $m[1] ) ?: '' ) . '"', $piece );
            $html .= $piece . "\n";
            $mark  = '/*ais-s:' . ( is_array( $id ) ? $id[0] : $id ) . '*/';
            $css  .= false === strpos( $css, $mark ) ? $mark . "\n" . $s['css'] . "\n" : '';
        }
        return array( $html, $css );
    }

    /** A page with shop rules, as a draft: the owner still has to answer its questions. */
    public static function rule_page( $title, $slug, $html ) {
        $k  = AI_Site_Importer_Store_Kits::all()[ AI_Site_Importer_Store_Kits::now() ] ?? array( 'vars' => '' );
        $id = self::page( $title, $slug, array( array( 'store-text', array( '<h2>' . esc_html( __( 'A question', 'ai-site-importer' ) ) . '</h2><p>' . esc_html( __( 'The answer in one or two sentences.', 'ai-site-importer' ) ) . '</p>' => $html, esc_html( __( 'Title of the page', 'ai-site-importer' ) ) => esc_html( $title ) ) ) ), $k['vars'] ? ':root{' . $k['vars'] . "}\n" : '' );
        if ( $id && 'publish' === get_post_status( $id ) ) {
            wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
        }
        return $id;
    }

    /** The home page sections of a design, with their rows filled in. */
    public static function home_sections( $kit ) {
        $row = static fn( $title, $term, $order = 'date', $id = 'store-row' ) => array( $id, array(
            'data-term="only:sale" data-order="date"' => 'data-term="' . $term . '" data-order="' . $order . '"',
            esc_html( __( 'On sale now', 'ai-site-importer' ) ) => esc_html( $title ),
            esc_url( add_query_arg( 'smx_sale', 1, wc_get_page_permalink( 'shop' ) ) ) => esc_url( 0 === strpos( $term, 'product_cat:' ) && ! is_wp_error( get_term_link( substr( $term, 12 ), 'product_cat' ) ) ? get_term_link( substr( $term, 12 ), 'product_cat' ) : wc_get_page_permalink( 'shop' ) ),
        ) );
        return AI_Site_Importer_Store_Kits::home( $kit, $row );
    }

    private static function pages( $whole, $kit ) {
        AI_Site_Importer_Sites::addresses();
        $k    = AI_Site_Importer_Store_Kits::all()[ $kit ];
        $was  = AI_Site_Importer_Store_Kits::now();
        $used = (bool) get_option( AI_Site_Importer_Store_Kits::OPTION );
        $vars = $k['vars'] ? ':root{' . $k['vars'] . "}\n" : '';
        $home = self::page( 'store' === $kit ? __( 'Store', 'ai-site-importer' ) : $k['name'], $kit . '-home', self::home_sections( $kit ), $vars );
        $tag  = 'store' === $kit ? '' : ' (' . $k['name'] . ')';
        $one  = self::page( __( 'Product page design', 'ai-site-importer' ) . $tag, $kit . '-product', $k['pages']['product'], $vars );
        $list = self::page( __( 'Shop page design', 'ai-site-importer' ) . $tag, $kit . '-list', $k['pages']['list'], $vars );
        update_option( AI_Site_Importer_Store_Kits::OPTION, $kit );
        self::page( __( 'Track your order', 'ai-site-importer' ), $kit . '-track', array( 'store-track' ), $vars );
        AI_Site_Importer_Sections::fresh();
        self::page( __( 'Contact', 'ai-site-importer' ), $kit . '-contact', array( 'store-contact' ), $vars );
        $lost = self::page( __( 'Page not found', 'ai-site-importer' ) . $tag, $kit . '-404', array( empty( $k['lost'] ) ? 'store-404' : array( 'store-404', array( 'backpack-green-cut.webp' => $k['lost'] . '.webp', 'backpack-cut.webp' => $k['lost'] . '.webp' ) ) ), $vars );
        AI_Site_Importer_Sections::fresh(); // The links in header and footer lead to the pages made just now.
        AI_Site_Importer_Templates::set_slot_page( 'product', $one );
        AI_Site_Importer_Templates::set_slot_page( 'product_archive', $list );
        // Cart, checkout and account in the same design. The pages used until now stay and are remembered.
        $before = get_option( 'smwp_store_before', array() );
        foreach ( array( 'cart' => __( 'Your cart', 'ai-site-importer' ), 'checkout' => __( 'Checkout', 'ai-site-importer' ), 'myaccount' => __( 'My account', 'ai-site-importer' ) ) as $key => $title ) {
            $page = self::page( $title, $kit . '-' . $key, array( array( $k['pages']['page'], array( esc_html( __( 'Your cart', 'ai-site-importer' ) ) => esc_html( $title ), '[woocommerce_cart]' => array( 'cart' => '[woocommerce_cart]', 'checkout' => '[woocommerce_checkout]', 'myaccount' => '[woocommerce_my_account]' )[ $key ] ) ) ), $vars );
            $now  = (int) get_option( 'woocommerce_' . $key . '_page_id' );
            if ( $page && $now !== $page ) {
                $before += array( $key => $now );
                update_option( 'woocommerce_' . $key . '_page_id', $page );
            }
        }
        AI_Site_Importer_Sections::fresh(); // Header and footer lead to these new pages, not to the ones used before.
        if ( $whole ) {
            $before += array( 'front' => (int) get_option( 'page_on_front' ), 'show' => get_option( 'show_on_front' ), 'chrome' => AI_Site_Importer_Chrome::mode(), 'design' => get_option( AI_Site_Importer_Builder::DESIGN, array() ) );
            $kept    = get_option( 'smwp_store_parts', array() );
            foreach ( $k['parts'] as $which => $id ) {
                $s   = AI_Site_Importer_Sections::get( $id );
                $old = AI_Site_Importer_Parts::get( $which, AI_Site_Importer_Chrome::SESSION );
                $has = (string) ( $old['html'] ?? '' );
                if ( '' !== $has && ! preg_match( '~ais-s-(?:store|bazaar|studio|wardrobe|pocket|voltage|solo)-~', $has ) ) {
                    $before += array( $which => $old );
                } elseif ( '' !== $has && $was === $kit && $used ) {
                    continue; // This design is in use; its header and footer may have been edited.
                } elseif ( '' !== $has && $used ) {
                    $kept[ $was ][ $which ] = $old; // Comes back when the earlier design is chosen again.
                }
                $mine = $kept[ $kit ][ $which ] ?? null;
                AI_Site_Importer_Parts::save( $which, $mine ? $mine['html'] : $s['html'], true, AI_Site_Importer_Chrome::SESSION, array( 'css' => $mine ? (string) ( $mine['css'] ?? '' ) : $vars . $s['css'] ) );
            }
            if ( $was !== $kit || ! $used ) {
                if ( $used ) {
                    $kept[ $was ]['design'] = get_option( AI_Site_Importer_Builder::DESIGN, array() );
                }
                update_option( AI_Site_Importer_Builder::DESIGN, $kept[ $kit ]['design'] ?? array_merge( AI_Site_Importer_Builder::design(), $k['design'] ) );
            }
            update_option( 'smwp_store_parts', $kept, false );
            AI_Site_Importer_Templates::set_slot_page( '404', $lost );
            // People can make an account with a password of their own. Ordering without one stays possible.
            $before += array( 'signup' => get_option( 'woocommerce_enable_myaccount_registration' ) );
            update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
            update_option( 'woocommerce_registration_generate_username', 'yes' );
            update_option( 'woocommerce_registration_generate_password', 'no' );
            update_option( AI_Site_Importer_Chrome::MODE, 'on' );
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $home );
        }
        update_option( AI_Site_Importer_Store_Kits::OPTION, $kit );
        update_option( 'smwp_store_before', $before, false );
        flush_rewrite_rules( false );
        return $home;
    }

    public static function card() {
        AI_Site_Importer_Store_Kits::card();
        if ( ! AI_Site_Importer_Shop::on() ) {
            return;
        }
        ?>
            <progress max="1" value="0" style="width:100%;max-width:420px" hidden></progress><p role="status" id="smwp-store-say" style="font-weight:600"></p>
        </div>
        <script>
        (function () {
            var box = document.getElementById('smwp-store'), bar = box.querySelector('progress'), say = document.getElementById('smwp-store-say'), ask = document.getElementById('smwp-store-ask'), tries = 0, kept = 0, kit = 'store';
            function step(what, n) {
                var body = new URLSearchParams({ action: 'smwp_store_step', nonce: <?php echo wp_json_encode( wp_create_nonce( 'smwp_store' ) ); ?>, 'do': what, step: n, kept: kept, kit: kit });
                fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); }).then(function (r) {
                    if (!r.success) throw new Error(r.data && r.data.message);
                    tries = 0; kept = r.data.kept || 0; say.textContent = r.data.say; bar.value = r.data.done ? 1 : r.data.part || 0;
                    if (!r.data.done) return step(what, n + 1);
                    box.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
                    if (what === 'remove') box.querySelector('[data-ask=remove]').hidden = true;
                }).catch(function (e) {
                    // One slow answer is no reason to give up; finished steps are skipped the second time.
                    if (++tries < 3) return setTimeout(function () { step(what, n); }, 1500);
                    say.textContent = (e && e.message) || <?php echo wp_json_encode( __( 'It stopped. Press the button again to go on where it stopped.', 'ai-site-importer' ) ); ?>;
                    box.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
                });
            }
            box.addEventListener('click', function (e) {
                var a = e.target.closest('[data-ask]'), b = e.target.closest('[data-do]');
                if (a) { ask.hidden = !a.dataset.ask; (ask.hidden ? box.querySelector('[data-ask=remove]') : ask.querySelector('[data-do]')).focus(); return; }
                if (!b) return;
                ask.hidden = true; kept = 0; kit = b.dataset.kit || kit;
                box.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
                bar.hidden = false; bar.value = 0; say.textContent = ''; step(b.dataset.do, 0);
            });
        })();
        </script>
        <?php
    }
}
