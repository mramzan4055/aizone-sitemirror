<?php
/**
 * v15.9.0: everything a shop needs before its first order, on one screen.
 *
 * Nothing is kept beside WooCommerce: delivery is a WooCommerce zone, payment
 * its own payment methods, offers its own coupons. Only the contact details
 * and the WhatsApp button are ours.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Store_Setup {

    const CONTACT = 'smwp_store_contact'; // phone, whatsapp, email, address, button
    const ZONE    = 'smwp_store_zone';    // the delivery zone made here

    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
        add_action( 'wp_ajax_smwp_setup', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_setup' ) );
        add_action( 'wp_footer', array( __CLASS__, 'button' ), 5 );
        add_filter( 'woocommerce_package_rates', array( __CLASS__, 'rates' ), 20, 2 );
    }

    private static function can() {
        return current_user_can( 'manage_woocommerce' );
    }

    public static function url( $at = '' ) {
        return admin_url( 'admin.php?page=ai-site-store' ) . ( $at ? '#' . $at : '' );
    }

    public static function menu() {
        if ( ! self::can() ) {
            return;
        }
        $name = __( 'Store Settings', 'ai-site-importer' );
        $hook = add_submenu_page( current_user_can( 'manage_options' ) ? 'ai-site-importer' : 'edit.php?post_type=product', $name, $name, 'manage_woocommerce', 'ai-site-store', array( __CLASS__, 'screen' ) );
        add_action( 'load-' . $hook, static function () {
            add_filter( 'admin_body_class', static fn( $c ) => $c . ' sm-ui' );
            add_action( 'admin_enqueue_scripts', static function () {
                wp_enqueue_media();
                wp_enqueue_style( 'sm-ui-css', AI_SITE_IMPORTER_URL . 'assets/css/sm-ui.css', array(), AI_SITE_IMPORTER_VERSION );
                wp_enqueue_style( 'smwp-products', AI_SITE_IMPORTER_URL . 'assets/css/products.css', array(), AI_SITE_IMPORTER_VERSION );
                AI_Site_Importer_Courier::script();
                wp_enqueue_script( 'smwp-golive', AI_SITE_IMPORTER_URL . 'assets/js/golive.js', array( AI_Site_Importer_Trouble::script() ), AI_SITE_IMPORTER_VERSION, true );
                wp_localize_script( 'smwp-golive', 'smwpGolive', AI_Site_Importer_Golive::texts() );
                wp_enqueue_script( 'smwp-setup', AI_SITE_IMPORTER_URL . 'assets/js/setup.js', array( AI_Site_Importer_Trouble::script() ), AI_SITE_IMPORTER_VERSION, true );
                wp_localize_script( 'smwp-setup', 'smwpSetup', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'smwp_setup' ), 'data' => self::data(), 'text' => self::texts() ) );
            } );
        } );
    }

    public static function screen() {
        echo '<div class="wrap ai-site-importer-wrap smp-wrap">';
        AI_Site_Importer_Desk::bar( 'settings' );
        echo '<div class="importer-header"><h1>' . esc_html__( 'Store Settings', 'ai-site-importer' ) . '</h1><p class="subtitle">' . esc_html__( 'Press a line to open it. What is still missing is at the top.', 'ai-site-importer' ) . '</p></div><div id="smp" class="sms"></div><noscript>' . esc_html__( 'Please switch on JavaScript.', 'ai-site-importer' ) . '</noscript></div>';
    }

    private static function texts() {
        return array(
            'ready' => __( 'Ready to sell?', 'ai-site-importer' ), 'allok' => __( 'Everything is set. Your store can take orders.', 'ai-site-importer' ), /* translators: 1: done, 2: all */ 'doneof' => __( '%1$d of %2$d done', 'ai-site-importer' ), 'done' => __( 'Done', 'ai-site-importer' ), 'open' => __( 'To do', 'ai-site-importer' ),
            'save' => __( 'Save', 'ai-site-importer' ), 'saved' => __( 'Saved.', 'ai-site-importer' ), 'failed' => __( 'That did not work. Please try again.', 'ai-site-importer' ), 'unsaved' => __( 'Not saved yet', 'ai-site-importer' ),
            'where' => __( 'Country and currency', 'ai-site-importer' ), 'country' => __( 'Your country', 'ai-site-importer' ), 'currency' => __( 'Currency', 'ai-site-importer' ), 'onlyhere' => __( 'Sell only in this country', 'ai-site-importer' ), 'wherehint' => __( 'A new currency changes only the sign. The numbers of your prices stay as they are.', 'ai-site-importer' ),
            'brand' => __( 'Name and logo', 'ai-site-importer' ), 'brandhint' => __( 'Shown at the top of every page, on computers and phones. Without a logo your shop shows its name.', 'ai-site-importer' ), 'name' => __( 'Name of your shop', 'ai-site-importer' ), 'logo' => __( 'Logo', 'ai-site-importer' ), 'chooselogo' => __( 'Choose a logo', 'ai-site-importer' ), 'otherlogo' => __( 'Choose another', 'ai-site-importer' ), 'nologo' => __( 'Remove the logo', 'ai-site-importer' ), 'logosize' => __( 'Size', 'ai-site-importer' ), 'logohint' => __( 'A PNG or WebP picture without a background looks best.', 'ai-site-importer' ), 'usethis' => __( 'Use this picture', 'ai-site-importer' ),
            'contact' => __( 'Your contact details', 'ai-site-importer' ), 'contacthint' => __( 'Shown in the footer and on the contact page. Empty lines are not shown to visitors.', 'ai-site-importer' ), 'phone' => __( 'Phone', 'ai-site-importer' ), 'wa' => __( 'WhatsApp number with country code', 'ai-site-importer' ), 'email' => __( 'Email for customers', 'ai-site-importer' ), 'address' => __( 'Address or city', 'ai-site-importer' ), 'button' => __( 'Show a WhatsApp button in the corner of the store', 'ai-site-importer' ),
            'delivery' => __( 'Delivery', 'ai-site-importer' ), 'price' => __( 'Delivery price', 'ai-site-importer' ), 'pricehint' => __( 'Leave empty if delivery is always free.', 'ai-site-importer' ), 'free' => __( 'Free delivery from an order of', 'ai-site-importer' ), 'freehint' => __( 'Leave empty for no free delivery.', 'ai-site-importer' ), 'pickup' => __( 'Customers can also collect the order themselves', 'ai-site-importer' ), 'zones' => __( 'Delivery is already set in WooCommerce for these places. It is changed there, so that nothing gets lost.', 'ai-site-importer' ), 'zoneopen' => __( 'Open delivery in WooCommerce', 'ai-site-importer' ), 'zonemore' => __( 'Prices for other countries are set in WooCommerce.', 'ai-site-importer' ),
            'pay' => __( 'Payment', 'ai-site-importer' ), 'cod' => __( 'Cash on delivery', 'ai-site-importer' ), 'bank' => __( 'Bank or wallet transfer', 'ai-site-importer' ), 'bankhint' => __( 'The customer sees these details after ordering and pays by hand. You check the money before you send.', 'ai-site-importer' ), 'bankname' => __( 'Bank or wallet', 'ai-site-importer' ), 'holder' => __( 'Name on the account', 'ai-site-importer' ), 'number' => __( 'Account or wallet number', 'ai-site-importer' ), 'iban' => __( 'IBAN (if you have one)', 'ai-site-importer' ), 'others' => __( 'Also switched on:', 'ai-site-importer' ), 'cards' => __( 'Cards and online wallets need the plugin of a payment company. After you install one, it appears here.', 'ai-site-importer' ), 'payopen' => __( 'Open payment in WooCommerce', 'ai-site-importer' ),
            'offers' => __( 'Offer codes', 'ai-site-importer' ), 'offershint' => __( 'Customers type the code in the cart. You decide how much it takes off.', 'ai-site-importer' ), 'new' => __( 'New code', 'ai-site-importer' ), 'code' => __( 'Code', 'ai-site-importer' ), 'kind' => __( 'What it does', 'ai-site-importer' ), 'percent' => __( 'Percent off', 'ai-site-importer' ), 'fixed' => __( 'Amount off', 'ai-site-importer' ), 'freeship' => __( 'Free delivery', 'ai-site-importer' ), 'amount' => __( 'How much', 'ai-site-importer' ), 'min' => __( 'From an order of', 'ai-site-importer' ), 'until' => __( 'Last day', 'ai-site-importer' ), 'limit' => __( 'How many times in total', 'ai-site-importer' ), 'once' => __( 'Once per customer', 'ai-site-importer' ), 'optional' => __( 'can stay empty', 'ai-site-importer' ), 'add' => __( 'Add code', 'ai-site-importer' ), 'close' => __( 'Close', 'ai-site-importer' ), 'on' => __( 'Switched on', 'ai-site-importer' ), /* translators: %d: how many orders used the code */ 'used' => __( 'used %d times', 'ai-site-importer' ), 'bin' => __( 'Remove', 'ai-site-importer' ), 'binned' => __( 'The code was removed.', 'ai-site-importer' ), 'undo' => __( 'Undo', 'ai-site-importer' ), 'nocodes' => __( 'No codes yet.', 'ai-site-importer' ),
            'rules' => __( 'Shop rules', 'ai-site-importer' ), 'ruleshint' => __( 'Customers look for these before they buy. Each page has questions in [brackets]. Replace them with your answers, then publish. A lawyer can tell you what the law in your country asks for.', 'ai-site-importer' ), 'make' => __( 'Make this page', 'ai-site-importer' ), 'write' => __( 'Write', 'ai-site-importer' ), 'publish' => __( 'Publish', 'ai-site-importer' ), 'view' => __( 'View', 'ai-site-importer' ), 'live' => __( 'On the site', 'ai-site-importer' ), 'draft' => __( 'Not published', 'ai-site-importer' ), 'missing' => __( 'Not made yet', 'ai-site-importer' ),
            'mail' => __( 'Order emails', 'ai-site-importer' ), 'mailto' => __( 'New orders are sent to', 'ai-site-importer' ), 'test' => __( 'Send a test email', 'ai-site-importer' ), 'mailhint' => __( 'If the test does not arrive, look in Spam. If it is not there either, your host needs an SMTP plugin.', 'ai-site-importer' ),
            'more' => __( 'More', 'ai-site-importer' ), 'moreset' => __( 'More options', 'ai-site-importer' ),
            'notset' => __( 'Not set yet', 'ai-site-importer' ), 'isfree' => __( 'Free', 'ai-site-importer' ), /* translators: %s: an amount of money */ 'freefrom' => __( 'free from %s', 'ai-site-importer' ), 'nolimits' => __( 'No limits', 'ai-site-importer' ), /* translators: %d: number of pieces */ 'atmost' => __( 'at most %d of a product', 'ai-site-importer' ), /* translators: %s: an amount of money */ 'from' => __( 'orders from %s', 'ai-site-importer' ), /* translators: %d: number */ 'ncodes' => __( '%d codes', 'ai-site-importer' ), /* translators: 1: number of pages on the site, 2: all */ 'npages' => __( '%1$d of %2$d on the site', 'ai-site-importer' ),
            'days' => __( 'How long it takes', 'ai-site-importer' ), 'daysph' => __( '2 to 4 days', 'ai-site-importer' ), 'areas' => __( 'Another price for some cities', 'ai-site-importer' ), 'places' => __( 'Cities, with commas between them', 'ai-site-importer' ), 'placesph' => __( 'Lahore, Kasur', 'ai-site-importer' ), 'addarea' => __( 'Add cities', 'ai-site-importer' ),
            'codfee' => __( 'Extra fee for cash on delivery', 'ai-site-importer' ), 'nofee' => __( 'Leave empty for no fee.', 'ai-site-importer' ),
            'choices' => __( 'Colours and sizes', 'ai-site-importer' ), 'choicesline' => __( 'Show them as buttons on the product page', 'ai-site-importer' ), 'choiceshint' => __( 'Round colour buttons and small size boxes, on the product page of any theme. The colour comes from its name, or from the one you choose for it under Products.', 'ai-site-importer' ), 'choiceson' => __( 'As buttons', 'ai-site-importer' ), 'choicesoff' => __( 'As lists', 'ai-site-importer' ),
            'limits' => __( 'Order limits', 'ai-site-importer' ), 'most' => __( 'Most pieces of one product in an order', 'ai-site-importer' ), 'mosthint' => __( 'For example 5. Empty: no limit. A single product can have its own number, in the product form.', 'ai-site-importer' ), 'minorder' => __( 'Smallest order', 'ai-site-importer' ), 'minhint' => __( 'Empty: any order is fine.', 'ai-site-importer' ), 'stock' => __( 'How many pieces you have is set under Products, Stock.', 'ai-site-importer' ),
        );
    }

    /* ---- What is set now --------------------------------------------------------- */

    public static function contact() {
        return array_merge( array( 'phone' => '', 'whatsapp' => '', 'email' => '', 'address' => '', 'button' => false ), (array) get_option( self::CONTACT, array() ) );
    }

    /** Our zone, null when there is none yet, false when somebody else has set delivery. */
    private static function zone() {
        $id = (int) get_option( self::ZONE );
        if ( $id ) {
            $z = WC_Shipping_Zones::get_zone( $id );
            if ( $z ) {
                return $z;
            }
        }
        return WC_Shipping_Zones::get_zones() || ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods() ? false : null;
    }

    private static function method( $zone, $kind ) {
        foreach ( $zone->get_shipping_methods() as $m ) {
            if ( $kind === $m->id ) {
                return $m;
            }
        }
        return null;
    }

    private static function delivery() {
        $z   = self::zone();
        $out = array( 'own' => false !== $z, 'set' => false, 'price' => '', 'free' => '', 'pickup' => false, 'zones' => array() );
        if ( $z ) {
            $flat = self::method( $z, 'flat_rate' );
            $free = self::method( $z, 'free_shipping' );
            $pick = self::method( $z, 'local_pickup' );
            $out  = array( 'set' => true, 'price' => $flat && $flat->is_enabled() ? (string) $flat->get_option( 'cost' ) : '', 'free' => $free && 'either' === $free->get_option( 'requires' ) ? (string) $free->get_option( 'min_amount' ) : '', 'pickup' => $pick && $pick->is_enabled() ) + $out;
        } elseif ( false === $z ) {
            $out['set'] = true;
            foreach ( WC_Shipping_Zones::get_zones() as $one ) {
                $out['zones'][] = $one['zone_name'] . ': ' . implode( ', ', array_map( static fn( $m ) => $m->get_title(), $one['shipping_methods'] ) );
            }
        }
        return $out;
    }

    private static function gateways() {
        return WC()->payment_gateways()->payment_gateways();
    }

    private static function pay() {
        $all  = self::gateways();
        $acc  = (array) get_option( 'woocommerce_bacs_accounts', array() );
        $more = array();
        foreach ( $all as $g ) {
            if ( 'yes' === $g->enabled && ! in_array( $g->id, array( 'cod', 'bacs' ), true ) ) {
                $more[] = wp_strip_all_tags( $g->get_method_title() ?: $g->get_title() );
            }
        }
        return array( 'cod' => isset( $all['cod'] ) && 'yes' === $all['cod']->enabled, 'bank' => isset( $all['bacs'] ) && 'yes' === $all['bacs']->enabled, 'account' => array_merge( array( 'bank_name' => '', 'account_name' => '', 'account_number' => '', 'iban' => '' ), (array) reset( $acc ) ), 'others' => $more );
    }

    private static function offers() {
        $out = array();
        foreach ( get_posts( array( 'post_type' => 'shop_coupon', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => 60 ) ) as $p ) {
            $c    = new WC_Coupon( $p->ID );
            $say  = $c->get_free_shipping() && ! (float) $c->get_amount() ? __( 'Free delivery', 'ai-site-importer' ) : ( 'percent' === $c->get_discount_type() ? wc_format_localized_decimal( $c->get_amount() ) . '%' : self::plain( wc_price( $c->get_amount() ) ) );
            $more = array();
            if ( (float) $c->get_minimum_amount() ) {
                /* translators: %s: an amount of money */
                $more[] = sprintf( __( 'from %s', 'ai-site-importer' ), self::plain( wc_price( $c->get_minimum_amount() ) ) );
            }
            if ( $c->get_date_expires() ) {
                // WooCommerce keeps the moment it ends: midnight after the last day.
                $day    = $c->get_date_expires()->getOffsetTimestamp() - 1;
                $more[] = sprintf( $c->get_date_expires()->getTimestamp() < time() ? /* translators: %s: date */ __( 'ended %s', 'ai-site-importer' ) : /* translators: %s: date */ __( 'until %s', 'ai-site-importer' ), date_i18n( 'j M Y', $day ) );
            }
            if ( $c->get_usage_limit() ) {
                /* translators: %d: number of uses */
                $more[] = sprintf( __( 'at most %d times', 'ai-site-importer' ), $c->get_usage_limit() );
            }
            $out[] = array( 'id' => $p->ID, 'code' => strtoupper( $c->get_code() ), 'say' => $say, 'more' => $more, 'used' => $c->get_usage_count(), 'on' => 'publish' === $p->post_status );
        }
        return $out;
    }

    private static function plain( $s ) {
        return trim( html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' ) );
    }

    /* ---- Shop rules --------------------------------------------------------------- */

    /** Questions, not answers: what a shop promises is for its owner to say. */
    private static function rules() {
        $e = static fn( $q ) => '[' . $q . ']';
        return array(
            'returns' => array( __( 'Delivery and returns', 'ai-site-importer' ), array(
                array( __( 'How long does delivery take?', 'ai-site-importer' ), $e( __( 'Write how many days it takes in your city and elsewhere', 'ai-site-importer' ) ) ),
                array( __( 'What does delivery cost?', 'ai-site-importer' ), $e( __( 'Write the price and from which amount it is free', 'ai-site-importer' ) ) ),
                array( __( 'Can I send something back?', 'ai-site-importer' ), $e( __( 'Write within how many days, in which condition, and what cannot come back', 'ai-site-importer' ) ) ),
                array( __( 'How do I get my money back?', 'ai-site-importer' ), $e( __( 'Write how you pay back, how long it takes and who pays the way back', 'ai-site-importer' ) ) ),
                array( __( 'Something arrived broken', 'ai-site-importer' ), $e( __( 'Write what the customer should send you and what you will do', 'ai-site-importer' ) ) ),
            ) ),
            'privacy' => array( __( 'Privacy', 'ai-site-importer' ), array(
                array( __( 'What we keep', 'ai-site-importer' ), __( 'When you order, we keep your name, address, phone number, email and what you bought.', 'ai-site-importer' ) . ' ' . $e( __( 'Add anything else you collect', 'ai-site-importer' ) ) ),
                array( __( 'What we use it for', 'ai-site-importer' ), $e( __( 'Write what you use it for, for example sending the order and answering questions', 'ai-site-importer' ) ) ),
                array( __( 'Who else sees it', 'ai-site-importer' ), $e( __( 'Name your courier, payment company and other services', 'ai-site-importer' ) ) ),
                array( __( 'How long we keep it', 'ai-site-importer' ), $e( __( 'Write how long', 'ai-site-importer' ) ) ),
                array( __( 'See, change or delete your details', 'ai-site-importer' ), $e( __( 'Write how a customer can ask for this', 'ai-site-importer' ) ) ),
            ) ),
            'terms'   => array( __( 'Terms of the shop', 'ai-site-importer' ), array(
                array( __( 'Who we are', 'ai-site-importer' ), $e( __( 'Write the name and address of your business', 'ai-site-importer' ) ) ),
                array( __( 'Orders and prices', 'ai-site-importer' ), $e( __( 'Write when an order is final and what happens if a price was wrong or a product is sold out', 'ai-site-importer' ) ) ),
                array( __( 'Payment', 'ai-site-importer' ), $e( __( 'Write how and when customers pay', 'ai-site-importer' ) ) ),
                array( __( 'Cancelling an order', 'ai-site-importer' ), $e( __( 'Write until when this is possible and how', 'ai-site-importer' ) ) ),
                array( __( 'Questions and complaints', 'ai-site-importer' ), $e( __( 'Write how to reach you and how fast you answer', 'ai-site-importer' ) ) ),
            ) ),
        );
    }

    /** A page that WordPress or WooCommerce already uses for this counts too. */
    private static function rule_page( $key ) {
        $ids = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private', 'pending' ), 'meta_key' => '_smwp_store_page', 'meta_value' => 'rules-' . $key, 'fields' => 'ids', 'numberposts' => 1 ) );
        if ( $ids ) {
            return $ids[0];
        }
        $id = 'privacy' === $key ? (int) get_option( 'wp_page_for_privacy_policy' ) : ( 'terms' === $key ? (int) wc_get_page_id( 'terms' ) : 0 );
        // The draft WordPress puts on every new site is not a page somebody chose.
        return $id > 0 && 'publish' === get_post_status( $id ) ? $id : 0;
    }

    private static function rule_list() {
        $out = array();
        foreach ( self::rules() as $key => $r ) {
            $id    = self::rule_page( $key );
            $own   = $id && get_post_meta( $id, '_smwp_store_page', true );
            $out[] = array( 'key' => $key, 'name' => $r[0], 'state' => ! $id ? '' : ( 'publish' === get_post_status( $id ) ? 'live' : 'draft' ), 'edit' => ! $id ? '' : ( $own ? admin_url( 'admin.php?page=ai-site-editor&post_id=' . $id ) : (string) get_edit_post_link( $id, 'raw' ) ), 'view' => $id ? (string) get_permalink( $id ) : '' );
        }
        return $out;
    }

    /* ---- Ready to sell? ------------------------------------------------------------ */

    public static function checks() {
        $c      = self::contact();
        $pay    = self::pay();
        $own    = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 1, 'meta_query' => array( array( 'key' => AI_Site_Importer_Store::SAMPLE, 'compare' => 'NOT EXISTS' ) ) ) );
        $test   = count( get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 100, 'meta_key' => AI_Site_Importer_Store::SAMPLE ) ) );
        $soon   = 'yes' === get_option( 'woocommerce_coming_soon' );
        $rules  = self::rule_list();
        $orders = wc_get_orders( array( 'limit' => 1, 'return' => 'ids', 'type' => 'shop_order' ) );
        $list   = array(
            array( 'contact', (bool) ( $c['phone'] || $c['whatsapp'] || $c['email'] ), __( 'Contact details', 'ai-site-importer' ), __( 'People buy sooner when they can reach you.', 'ai-site-importer' ), '#contact' ),
            array( 'delivery', self::delivery()['set'], __( 'Delivery', 'ai-site-importer' ), __( 'Say what sending an order costs.', 'ai-site-importer' ), '#delivery' ),
            array( 'pay', $pay['cod'] || $pay['bank'] || $pay['others'], __( 'Payment', 'ai-site-importer' ), __( 'Without a way to pay nobody can order.', 'ai-site-importer' ), '#pay' ),
            array( 'products', (bool) $own && ! $test, __( 'Your own products', 'ai-site-importer' ), $test ? sprintf( /* translators: %d: number of products */ _n( '%d sample product is still on the site and can be ordered.', '%d sample products are still on the site and can be ordered.', $test, 'ai-site-importer' ), $test ) : __( 'Add your first product.', 'ai-site-importer' ), admin_url( 'admin.php?page=ai-site-products' ) ),
            array( 'rules', 'live' === $rules[0]['state'], __( 'Delivery and returns page', 'ai-site-importer' ), __( 'Customers read this before they order.', 'ai-site-importer' ), '#rules' ),
            array( 'visible', ! $soon && '1' === (string) get_option( 'blog_public', '1' ), __( 'Open for everyone', 'ai-site-importer' ), $soon ? __( 'WooCommerce shows visitors "Coming soon". Switch that off when you are ready.', 'ai-site-importer' ) : __( 'WordPress asks Google to stay away. Switch that off when you are ready.', 'ai-site-importer' ), $soon ? admin_url( 'admin.php?page=wc-settings&tab=site-visibility' ) : admin_url( 'options-reading.php' ) ),
            array( 'order', (bool) $orders, __( 'A test order', 'ai-site-importer' ), __( 'Order something yourself and check that the email arrives.', 'ai-site-importer' ), wc_get_page_permalink( 'shop' ) ),
        );
        return array_map( static fn( $x ) => array( 'id' => $x[0], 'ok' => (bool) $x[1], 'name' => $x[2], 'why' => $x[3], 'to' => $x[4] ), $list );
    }

    private static function data() {
        $wait = (int) get_comments( array( 'post_type' => 'product', 'status' => 'hold', 'count' => true ) );
        $name = static fn( $n, $l ) => array( 'name' => $n, 'to' => admin_url( $l ) );
        $mail = WC()->mailer()->get_emails()['WC_Email_New_Order'] ?? null;
        $list = array();
        foreach ( get_woocommerce_currencies() as $k => $v ) {
            $list[ $k ] = self::plain( $v ) . ' (' . self::plain( get_woocommerce_currency_symbol( $k ) ) . ')';
        }
        return array(
            'checks' => self::checks(), 'country' => WC()->countries->get_base_country(), 'countries' => array_map( array( __CLASS__, 'plain' ), WC()->countries->get_countries() ), 'currency' => get_woocommerce_currency(), 'currencies' => $list, 'onlyhere' => 'specific' === get_option( 'woocommerce_allowed_countries' ) && array( WC()->countries->get_base_country() ) === array_values( (array) get_option( 'woocommerce_specific_allowed_countries' ) ),
            'choices' => 'no' !== get_option( AI_Site_Importer_Choices::OPTION, 'yes' ),
            'courier' => AI_Site_Importer_Courier::get(), 'brand' => self::brand(), 'sign' => self::plain( get_woocommerce_currency_symbol() ), 'contact' => self::contact(), 'delivery' => self::delivery(), 'pay' => self::pay(), 'limits' => AI_Site_Importer_Store_Rules::get(), 'offers' => self::offers(), 'rules' => self::rule_list(), 'mailto' => $mail ? (string) $mail->get_recipient() : '',
            'zoneurl' => admin_url( 'admin.php?page=wc-settings&tab=shipping' ), 'stockurl' => admin_url( 'admin.php?page=ai-site-products&view=stock' ), 'payurl' => admin_url( 'admin.php?page=wc-settings&tab=checkout' ),
            'links' => array_merge(
                array( $name( __( 'Bring in products from a file', 'ai-site-importer' ), 'edit.php?post_type=product&page=product_importer' ), $name( $wait ? sprintf( /* translators: %d: number of reviews */ _n( 'Reviews (%d waiting)', 'Reviews (%d waiting)', $wait, 'ai-site-importer' ), $wait ) : __( 'Reviews', 'ai-site-importer' ), 'edit.php?post_type=product&page=product-reviews' ) ),
                array( $name( __( 'Tax', 'ai-site-importer' ), 'admin.php?page=wc-settings' ), $name( __( 'Texts of the emails', 'ai-site-importer' ), 'admin.php?page=wc-settings&tab=email' ) )
            ),
        );
    }

    /* ---- Saving ---------------------------------------------------------------------- */

    private static function word( $key ) {
        return sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    /** An amount as typed ("1,500" or "1500"), or '' */
    private static function amount( $key ) {
        $v = wc_format_decimal( str_replace( wc_get_price_thousand_separator(), wc_get_price_thousand_separator() === wc_get_price_decimal_separator() ? wc_get_price_thousand_separator() : '', self::word( $key ) ) );
        return '' === $v || (float) $v <= 0 ? '' : $v;
    }

    private static function stop( $say, $code = 400 ) {
        wp_send_json_error( array( 'message' => $say ), $code );
    }

    public static function ajax() {
        check_ajax_referer( 'smwp_setup', 'nonce' );
        if ( ! self::can() ) {
            self::stop( __( 'Not allowed.', 'ai-site-importer' ), 403 );
        }
        $say = __( 'Saved.', 'ai-site-importer' );
        switch ( sanitize_key( $_POST['do'] ?? '' ) ) {
            case 'where':
                $c = strtoupper( self::word( 'country' ) );
                $m = strtoupper( self::word( 'currency' ) );
                if ( ! isset( WC()->countries->get_countries()[ $c ], get_woocommerce_currencies()[ $m ] ) ) {
                    self::stop( __( 'Please choose a country and a currency.', 'ai-site-importer' ) );
                }
                if ( $c !== WC()->countries->get_base_country() ) {
                    update_option( 'woocommerce_default_country', $c );
                }
                update_option( 'woocommerce_currency', $m );
                if ( ! empty( $_POST['onlyhere'] ) ) {
                    update_option( 'woocommerce_allowed_countries', 'specific' );
                    update_option( 'woocommerce_specific_allowed_countries', array( $c ) );
                } elseif ( 'specific' === get_option( 'woocommerce_allowed_countries' ) && 1 === count( (array) get_option( 'woocommerce_specific_allowed_countries' ) ) ) {
                    update_option( 'woocommerce_allowed_countries', 'all' );
                }
                $z = self::zone();
                if ( $z ) {
                    self::place( $z, $c );
                }
                break;
            case 'brand':
                $name = self::word( 'name' );
                if ( '' === $name ) {
                    self::stop( __( 'Please type the name of your shop.', 'ai-site-importer' ) );
                }
                self::rename( $name );
                $id = absint( $_POST['logo'] ?? 0 );
                update_option( AI_Site_Importer_Chrome::LOGO, array( 'id' => $id && wp_attachment_is_image( $id ) ? $id : 0, 'size' => min( 90, max( 20, absint( $_POST['size'] ?? 40 ) ) ) ) );
                if ( ! $id && AI_Site_Importer_Chrome::logo_id() ) {
                    remove_theme_mod( 'custom_logo' );
                    delete_option( 'site_logo' );
                }
                break;
            case 'contact':
                $mail = self::word( 'email' );
                if ( '' !== $mail && ! is_email( $mail ) ) {
                    self::stop( __( 'This email address does not look right.', 'ai-site-importer' ) );
                }
                $wa = self::digits( self::word( 'whatsapp' ) );
                if ( '' !== $wa && ( strlen( $wa ) < 9 || '0' === $wa[0] ) ) {
                    self::stop( __( 'Write the WhatsApp number with the country code, for example +92 300 1234567.', 'ai-site-importer' ) );
                }
                update_option( self::CONTACT, array( 'phone' => self::word( 'phone' ), 'whatsapp' => self::word( 'whatsapp' ), 'email' => $mail, 'address' => self::word( 'address' ), 'button' => ! empty( $_POST['button'] ) ) );
                break;
            case 'delivery':
                self::save_delivery( self::amount( 'price' ), self::amount( 'free' ), ! empty( $_POST['pickup'] ) );
                $areas = array();
                foreach ( array_slice( (array) json_decode( wp_unslash( $_POST['areas'] ?? '' ), true ), 0, 60 ) as $a ) {
                    $where = sanitize_text_field( $a['places'] ?? '' );
                    if ( '' !== $where ) {
                        $_POST['smwp_a'] = wp_slash( (string) ( $a['price'] ?? '' ) );
                        $areas[]         = array( 'places' => $where, 'price' => self::amount( 'smwp_a' ) ?: '0', 'days' => sanitize_text_field( $a['days'] ?? '' ) );
                    }
                }
                if ( $areas && '' === self::amount( 'price' ) ) {
                    self::stop( __( 'Type a delivery price first. The prices for single cities replace it there.', 'ai-site-importer' ) );
                }
                AI_Site_Importer_Store_Rules::save( array( 'days' => self::word( 'days' ), 'areas' => $areas ) );
                break;
            case 'choices':
                update_option( AI_Site_Importer_Choices::OPTION, empty( $_POST['buttons'] ) ? 'no' : 'yes' );
                break;
            case 'limits':
                AI_Site_Importer_Store_Rules::save( array( 'most' => absint( self::word( 'most' ) ), 'min' => self::amount( 'min' ) ) );
                break;
            case 'courier':
                if ( ! AI_Site_Importer_Courier::save( self::word( 'name' ), wp_unslash( $_POST['cols'] ?? '' ) ) ) {
                    self::stop( __( 'These columns could not be read. Paste the headings again.', 'ai-site-importer' ) );
                }
                break;
            case 'pay':
                self::save_pay();
                AI_Site_Importer_Store_Rules::save( array( 'codfee' => self::amount( 'codfee' ) ) );
                break;
            case 'mail':
                $to = array_filter( array_map( 'trim', explode( ',', self::word( 'to' ) ) ) );
                if ( ! $to || array_filter( $to, static fn( $x ) => ! is_email( $x ) ) ) {
                    self::stop( __( 'This email address does not look right.', 'ai-site-importer' ) );
                }
                $mail = WC()->mailer()->get_emails()['WC_Email_New_Order'] ?? null;
                if ( $mail ) {
                    $mail->update_option( 'recipient', implode( ', ', $to ) );
                    $mail->recipient = implode( ', ', $to );
                }
                if ( ! empty( $_POST['test'] ) ) {
                    /* translators: %s: name of the website */
                    $ok = wp_mail( $to, sprintf( __( 'Test email from %s', 'ai-site-importer' ), get_bloginfo( 'name' ) ), __( 'This is a test. Emails about new orders come to this address.', 'ai-site-importer' ) );
                    if ( ! $ok ) {
                        self::stop( __( 'Your website could not send the email. Open Messages, Email settings, and choose “Through my mailbox”.', 'ai-site-importer' ) );
                    }
                    $say = __( 'Sent. Look in the inbox now.', 'ai-site-importer' );
                }
                break;
            case 'offer':
                self::add_offer();
                break;
            case 'switch':
            case 'bin':
            case 'unbin':
                $id = absint( $_POST['id'] ?? 0 );
                if ( 'shop_coupon' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
                    self::stop( __( 'This code was not found.', 'ai-site-importer' ), 404 );
                }
                if ( 'bin' === $_POST['do'] ) {
                    current_user_can( 'delete_post', $id ) ? wp_trash_post( $id ) : self::stop( __( 'Not allowed.', 'ai-site-importer' ), 403 );
                } else {
                    if ( 'unbin' === $_POST['do'] ) {
                        wp_untrash_post( $id );
                    }
                    wp_update_post( array( 'ID' => $id, 'post_status' => empty( $_POST['on'] ) ? 'draft' : 'publish' ) );
                }
                WC_Cache_Helper::invalidate_cache_group( 'coupons' );
                break;
            case 'make':
            case 'publish':
                self::rule( sanitize_key( $_POST['key'] ?? '' ), 'publish' === $_POST['do'] );
                break;
            default:
                self::stop( __( 'Not allowed.', 'ai-site-importer' ), 403 );
        }
        AI_Site_Importer_Sections::fresh();
        wp_send_json_success( array( 'data' => self::data(), 'say' => $say ) );
    }

    private static function digits( $phone ) {
        $n = preg_replace( '/\D+/', '', (string) $phone );
        return 0 === strpos( $n, '00' ) ? substr( $n, 2 ) : $n;
    }

    /** A new name also in the header and footer that are in use. */
    private static function rename( $name ) {
        $old = get_bloginfo( 'name' );
        if ( $name === $old ) {
            return;
        }
        update_option( 'blogname', $name );
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $part = AI_Site_Importer_Parts::get( $which, AI_Site_Importer_Chrome::SESSION );
            $html = str_replace( '>' . esc_html( $old ) . '<', '>' . esc_html( $name ) . '<', (string) $part['html'] );
            if ( '' !== $old && $html !== $part['html'] ) {
                AI_Site_Importer_Parts::save( $which, $html, $part['enabled'], AI_Site_Importer_Chrome::SESSION, array( 'css' => (string) $part['css'] ) );
            }
        }
    }

    private static function brand() {
        $own = (array) get_option( AI_Site_Importer_Chrome::LOGO, array() );
        $id  = AI_Site_Importer_Chrome::logo_id();
        return array( 'name' => self::plain( get_bloginfo( 'name' ) ), 'logo' => $id, 'img' => $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '', 'size' => (int) ( $own['size'] ?? 40 ) );
    }

    private static function place( $zone, $country ) {
        $zone->set_zone_name( self::plain( WC()->countries->get_countries()[ $country ] ) );
        $zone->clear_locations( array( 'country', 'state', 'continent', 'postcode' ) );
        $zone->add_location( $country, 'country' );
        $zone->save();
    }

    private static function save_delivery( $price, $free, $pickup ) {
        $z = self::zone();
        if ( false === $z ) {
            self::stop( __( 'Delivery is set in WooCommerce. Please change it there.', 'ai-site-importer' ) );
        }
        if ( ! $z ) {
            $z = new WC_Shipping_Zone();
            self::place( $z, WC()->countries->get_base_country() );
            update_option( self::ZONE, $z->get_id(), false );
        }
        $set = static function ( $kind, $on, $options ) use ( $z ) {
            global $wpdb;
            $m  = self::method( $z, $kind );
            $id = $m ? $m->instance_id : ( $on ? $z->add_shipping_method( $kind ) : 0 );
            if ( ! $id ) {
                return;
            }
            $key = 'woocommerce_' . $kind . '_' . $id . '_settings';
            update_option( $key, array_merge( (array) get_option( $key, array() ), $options ) );
            $wpdb->update( $wpdb->prefix . 'woocommerce_shipping_zone_methods', array( 'is_enabled' => $on ? 1 : 0 ), array( 'instance_id' => $id ) );
        };
        $set( 'flat_rate', '' !== $price, array( 'title' => __( 'Delivery', 'ai-site-importer' ), 'tax_status' => 'taxable', 'cost' => $price ) );
        // With a delivery price, "free" also has to work for offer codes that give free delivery.
        $set( 'free_shipping', true, array( 'title' => __( 'Free delivery', 'ai-site-importer' ), 'requires' => '' === $price ? '' : ( '' === $free ? 'coupon' : 'either' ), 'min_amount' => '' === $price ? '' : $free ) );
        $set( 'local_pickup', $pickup, array( 'title' => __( 'I collect it myself', 'ai-site-importer' ), 'tax_status' => 'taxable', 'cost' => '' ) );
        WC_Cache_Helper::get_transient_version( 'shipping', true );
        WC_Cache_Helper::invalidate_cache_group( 'shipping_zones' );
    }

    /** Whoever gets free delivery is not asked to choose between free and paid. */
    public static function rates( $rates, $package ) {
        $id = (int) get_option( self::ZONE );
        if ( ! $id || ! is_array( $rates ) || WC_Shipping_Zones::get_zone_matching_package( $package )->get_id() !== $id ) {
            return $rates;
        }
        $free = array_filter( $rates, static fn( $r ) => 'free_shipping' === $r->get_method_id() );
        return $free ? array_filter( $rates, static fn( $r ) => 'flat_rate' !== $r->get_method_id() ) : $rates;
    }

    private static function save_pay() {
        $all  = self::gateways();
        $bank = ! empty( $_POST['bank'] );
        $new  = array( 'bank_name' => self::word( 'bank_name' ), 'account_name' => self::word( 'account_name' ), 'account_number' => self::word( 'account_number' ), 'iban' => self::word( 'iban' ) );
        if ( $bank && ( '' === $new['account_name'] || ( '' === $new['account_number'] && '' === $new['iban'] ) ) ) {
            self::stop( __( 'For a transfer the customer needs the name and the number of the account.', 'ai-site-importer' ) );
        }
        foreach ( array( 'cod' => ! empty( $_POST['cod'] ), 'bacs' => $bank ) as $id => $on ) {
            if ( isset( $all[ $id ] ) ) {
                $all[ $id ]->update_option( 'enabled', $on ? 'yes' : 'no' );
                $all[ $id ]->enabled = $on ? 'yes' : 'no';
            }
        }
        $acc    = array_values( (array) get_option( 'woocommerce_bacs_accounts', array() ) );
        $acc[0] = array_merge( array( 'sort_code' => '', 'bic' => '' ), (array) ( $acc[0] ?? array() ), $new );
        update_option( 'woocommerce_bacs_accounts', array_values( array_filter( $acc, static fn( $a ) => (bool) array_filter( (array) $a ) ) ) );
    }

    private static function add_offer() {
        if ( ! current_user_can( 'publish_shop_coupons' ) ) {
            self::stop( __( 'Not allowed.', 'ai-site-importer' ), 403 );
        }
        $code = wc_format_coupon_code( preg_replace( '/\s+/', '', self::word( 'code' ) ) );
        $kind = sanitize_key( $_POST['kind'] ?? '' );
        $much = self::amount( 'amount' );
        if ( '' === $code ) {
            self::stop( __( 'Please write a code, for example EID10.', 'ai-site-importer' ) );
        }
        if ( wc_get_coupon_id_by_code( $code ) || get_posts( array( 'post_type' => 'shop_coupon', 'post_status' => 'draft', 'title' => $code, 'fields' => 'ids', 'numberposts' => 1 ) ) ) {
            self::stop( __( 'This code already exists.', 'ai-site-importer' ) );
        }
        if ( 'freeship' !== $kind && '' === $much ) {
            self::stop( __( 'Please write how much the code takes off.', 'ai-site-importer' ) );
        }
        if ( 'percent' === $kind && (float) $much > 100 ) {
            self::stop( __( 'More than 100 percent is not possible.', 'ai-site-importer' ) );
        }
        $day = self::word( 'until' );
        if ( '' !== $day && ( ! preg_match( '/^\d{4}-\d\d-\d\d$/', $day ) || $day < wp_date( 'Y-m-d' ) ) ) {
            self::stop( __( 'The last day has already passed.', 'ai-site-importer' ) );
        }
        $c = new WC_Coupon();
        $c->set_code( $code );
        $c->set_discount_type( 'percent' === $kind ? 'percent' : 'fixed_cart' );
        $c->set_amount( 'freeship' === $kind ? 0 : $much );
        $c->set_free_shipping( 'freeship' === $kind );
        $c->set_minimum_amount( self::amount( 'min' ) );
        $c->set_usage_limit( absint( $_POST['limit'] ?? 0 ) );
        $c->set_usage_limit_per_user( empty( $_POST['once'] ) ? 0 : 1 );
        if ( '' !== $day ) {
            $c->set_date_expires( ( new DateTime( $day . ' 00:00:00', wp_timezone() ) )->modify( '+1 day' )->getTimestamp() );
        }
        $c->save();
        update_option( 'woocommerce_enable_coupons', 'yes' );
    }

    private static function rule( $key, $publish ) {
        $r = self::rules()[ $key ] ?? null;
        if ( ! $r || ! current_user_can( 'publish_pages' ) ) {
            self::stop( __( 'Not allowed.', 'ai-site-importer' ), 403 );
        }
        $id = self::rule_page( $key );
        if ( ! $publish ) {
            if ( ! $id ) {
                $html = '';
                foreach ( $r[1] as $q ) {
                    $html .= '<h2>' . esc_html( $q[0] ) . '</h2><p>' . esc_html( $q[1] ) . '</p>';
                }
                AI_Site_Importer_Store::rule_page( $r[0], 'rules-' . $key, $html );
            }
            return;
        }
        if ( ! $id ) {
            self::stop( __( 'Please make the page first.', 'ai-site-importer' ) );
        }
        $left = preg_match_all( '~\[[^\[\]<>]{12,}\]~', wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) ) );
        if ( $left ) {
            /* translators: %d: number of places */
            self::stop( sprintf( _n( '%d place in [brackets] still needs your answer. Press Write.', '%d places in [brackets] still need your answers. Press Write.', $left, 'ai-site-importer' ), $left ) );
        }
        wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
        if ( 'terms' === $key && wc_get_page_id( 'terms' ) <= 0 ) {
            update_option( 'woocommerce_terms_page_id', $id ); // The checkout then asks people to agree.
        }
        if ( 'privacy' === $key && 'publish' !== get_post_status( (int) get_option( 'wp_page_for_privacy_policy' ) ) ) {
            update_option( 'wp_page_for_privacy_policy', $id );
        }
    }

    /* ---- On the website ----------------------------------------------------------------- */

    public static function parts() {
        return array( 'talk' => array( __( 'Your contact details', 'ai-site-importer' ), '' ), 'rules' => array( __( 'Links to your shop rules', 'ai-site-importer' ), '' ), 'topcats' => array( __( 'Links to your largest categories', 'ai-site-importer' ), '' ), 'base' => array( __( 'Year, name and ways to pay', 'ai-site-importer' ), '' ) );
    }

    public static function wa( $text = '' ) {
        $n = self::digits( self::contact()['whatsapp'] );
        return '' === $n ? '' : 'https://wa.me/' . $n . ( '' === $text ? '' : '?text=' . rawurlencode( $text ) );
    }

    public static function render( $part, $editing ) {
        if ( 'topcats' === $part ) {
            $out  = '';
            $list = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0, 'orderby' => 'count', 'order' => 'DESC', 'number' => 4, 'exclude' => array( (int) get_option( 'default_product_cat' ) ) ) );
            foreach ( is_wp_error( $list ) ? array() : $list as $t ) {
                $out .= '<a href="' . esc_url( get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>';
            }
            return $out;
        }
        if ( 'base' === $part ) {
            $pay = '';
            foreach ( WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array() as $g ) {
                if ( 'yes' === $g->enabled ) {
                    $pay .= '<li>' . esc_html( wp_strip_all_tags( $g->get_title() ) ) . '</li>';
                }
            }
            return '<div class="smx-base"><span>© ' . esc_html( wp_date( 'Y' ) . ' ' . html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ) . '</span>' . ( $pay ? '<ul aria-label="' . esc_attr__( 'Ways to pay', 'ai-site-importer' ) . '">' . $pay . '</ul>' : '' ) . '</div>';
        }
        if ( 'rules' === $part ) {
            $out = '';
            foreach ( self::rule_list() as $r ) {
                $out .= 'live' === $r['state'] ? '<a href="' . esc_url( $r['view'] ) . '">' . esc_html( $r['name'] ) . '</a>' : '';
            }
            return $out;
        }
        $c    = self::contact();
        $rows = array(
            array( __( 'Phone', 'ai-site-importer' ), $c['phone'], 'tel:' . preg_replace( '/[^\d+]/', '', $c['phone'] ), __( 'Your phone number', 'ai-site-importer' ) ),
            array( __( 'WhatsApp', 'ai-site-importer' ), $c['whatsapp'], self::wa(), '' ),
            array( __( 'Email', 'ai-site-importer' ), $c['email'], 'mailto:' . $c['email'], __( 'Your email address', 'ai-site-importer' ) ),
            array( __( 'Address', 'ai-site-importer' ), $c['address'], '', __( 'Your street and city', 'ai-site-importer' ) ),
        );
        $out = '';
        foreach ( $rows as $r ) {
            if ( '' !== $r[1] ) {
                $out .= '<li><strong>' . esc_html( $r[0] ) . '</strong>' . ( $r[2] ? '<a href="' . esc_url( $r[2], array( 'tel', 'mailto', 'https' ) ) . '"><bdi>' . esc_html( $r[1] ) . '</bdi></a>' : '<span>' . esc_html( $r[1] ) . '</span>' ) . '</li>';
            }
        }
        if ( '' === $out && $editing ) {
            $out = '<li><span>' . esc_html__( 'Your phone, email and address appear here. Fill them in under Store Settings.', 'ai-site-importer' ) . '</span></li>';
        }
        return '' === $out ? '' : '<ul class="smx-talk">' . $out . '</ul>';
    }

    /** A WhatsApp button in the corner; on a product it already names the product. */
    public static function button() {
        if ( ! self::contact()['button'] || ! wp_style_is( 'smwp-store' ) || ! empty( $_GET['ai_site_edit_mode'] ) || is_checkout() ) {
            return;
        }
        /* translators: %s: name of the product */
        $to = self::wa( AI_Site_Importer_Store::$seen ? sprintf( __( 'Hello, I have a question about %s', 'ai-site-importer' ), self::plain( get_the_title( AI_Site_Importer_Store::$seen ) ) ) . ' ' . get_permalink( AI_Site_Importer_Store::$seen ) : '' );
        if ( $to ) {
            echo '<a class="smx-wa" href="' . esc_url( $to ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr__( 'Ask on WhatsApp', 'ai-site-importer' ) . '"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M4 20l1.3-4A8.5 8.5 0 1 1 8.300 18.900z"/><path d="M8.500 11h7M8.500 14h4.500"/></svg></a>';
        }
    }
}
