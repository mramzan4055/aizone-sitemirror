<?php
/**
 * v15.9.0: orders for the shop owner, and tracking for the customer.
 *
 * Orders stay ordinary WooCommerce orders. "Sent" is a date with a courier and
 * a number kept on the order, not a status of our own: without this plugin
 * every order is still complete in WooCommerce.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Orders {

    const SENT = '_smwp_sent'; // array( time, courier, number, link )

    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
        add_action( 'wp_ajax_smwp_orders', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_orders' ) );
        add_action( 'woocommerce_order_details_before_order_table', array( __CLASS__, 'in_account' ) );
        add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'action' ), 10, 2 );
    }

    public static function parts() {
        return array( 'track' => array( __( 'Track an order', 'ai-site-importer' ), '' ) );
    }

    public static function url( $args = array() ) {
        return add_query_arg( array( 'page' => 'ai-site-orders' ) + $args, admin_url( 'admin.php' ) );
    }

    /* ---- The screen ----------------------------------------------------------- */

    private static function can() {
        return current_user_can( 'edit_shop_orders' );
    }

    public static function menu() {
        if ( ! self::can() ) {
            return;
        }
        $admin = current_user_can( 'manage_options' );
        $n     = current_user_can( 'edit_shop_orders' ) ? self::waiting() : 0;
        $name  = __( 'Orders', 'ai-site-importer' );
        $hook  = add_submenu_page( $admin ? 'ai-site-importer' : 'edit.php?post_type=product', $name, $name . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ), 'edit_shop_orders', 'ai-site-orders', array( __CLASS__, 'screen' ) );
        add_action( 'load-' . $hook, static function () {
            add_filter( 'admin_body_class', static fn( $c ) => $c . ' sm-ui' );
            add_action( 'admin_enqueue_scripts', static function () {
                wp_enqueue_style( 'sm-ui-css', AI_SITE_IMPORTER_URL . 'assets/css/sm-ui.css', array(), AI_SITE_IMPORTER_VERSION );
                wp_enqueue_style( 'smwp-products', AI_SITE_IMPORTER_URL . 'assets/css/products.css', array(), AI_SITE_IMPORTER_VERSION );
                AI_Site_Importer_Courier::script();
                wp_enqueue_script( 'smwp-orders', AI_SITE_IMPORTER_URL . 'assets/js/orders.js', array( AI_Site_Importer_Trouble::script() ), AI_SITE_IMPORTER_VERSION, true );
                wp_localize_script( 'smwp-orders', 'smwpOrders', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'smwp_orders' ), 'open' => absint( $_GET['order'] ?? 0 ), 'step' => sanitize_key( $_GET['step'] ?? '' ), 'shop' => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ), 'text' => self::texts() ) );
            } );
        } );
    }

    private static function texts() {
        return array(
            'new' => __( 'To send', 'ai-site-importer' ), 'sent' => __( 'On the way', 'ai-site-importer' ), 'done' => __( 'Delivered', 'ai-site-importer' ), 'pay' => __( 'Not paid yet', 'ai-site-importer' ), 'off' => __( 'Cancelled', 'ai-site-importer' ), 'all' => __( 'All orders', 'ai-site-importer' ), 'search' => __( 'Order number, name, phone or email', 'ai-site-importer' ),
            'month' => __( 'Last 30 days', 'ai-site-importer' ), 'sales' => __( 'Sales day by day and best sellers', 'ai-site-importer' ), 'perday' => __( 'Sales per day, last 30 days', 'ai-site-importer' ), 'best' => __( 'Best sellers, last 30 days', 'ai-site-importer' ), 'nosales' => __( 'Nothing sold in the last 30 days.', 'ai-site-importer' ), 'orders' => __( 'orders', 'ai-site-importer' ),
            'today' => __( 'Orders today', 'ai-site-importer' ), 'week' => __( 'Last 7 days', 'ai-site-importer' ), 'waiting' => __( 'To send', 'ai-site-importer' ), 'none' => __( 'No orders here.', 'ai-site-importer' ), 'first' => __( 'No orders yet. When a customer places one, it appears here and you get an email.', 'ai-site-importer' ), 'more' => __( 'Show more', 'ai-site-importer' ),
            'open' => __( 'Open', 'ai-site-importer' ), 'marksent' => __( 'Mark as sent', 'ai-site-importer' ), 'markpaid' => __( 'Payment received', 'ai-site-importer' ), 'markdone' => __( 'Mark as delivered', 'ai-site-importer' ), 'cancel' => __( 'Cancel order', 'ai-site-importer' ), 'back' => __( 'Back to "To send"', 'ai-site-importer' ), 'print' => __( 'Print slip', 'ai-site-importer' ), 'close' => __( 'Close', 'ai-site-importer' ), 'woo' => __( 'Open in WooCommerce', 'ai-site-importer' ),
            'order' => __( 'Order', 'ai-site-importer' ), 'items' => __( 'What was ordered', 'ai-site-importer' ), 'customer' => __( 'Customer', 'ai-site-importer' ), 'guest' => __( 'Ordered without an account', 'ai-site-importer' ), 'account' => __( 'Has an account', 'ai-site-importer' ), 'call' => __( 'Call', 'ai-site-importer' ), 'whatsapp' => __( 'WhatsApp', 'ai-site-importer' ), 'email' => __( 'Email', 'ai-site-importer' ), 'address' => __( 'Deliver to', 'ai-site-importer' ), 'paid' => __( 'Payment', 'ai-site-importer' ), 'note' => __( 'Message from the customer', 'ai-site-importer' ), 'total' => __( 'Total', 'ai-site-importer' ),
            /* translators: %d: number of orders */ 'chosen' => __( '%d chosen', 'ai-site-importer' ), 'choose' => __( 'Choose', 'ai-site-importer' ), 'chooseall' => __( 'Choose all', 'ai-site-importer' ), 'slips' => __( 'Print slips', 'ai-site-importer' ), 'file' => __( 'File for the courier', 'ai-site-importer' ), 'cash' => __( 'To collect', 'ai-site-importer' ), 'nocash' => __( 'Nothing to collect', 'ai-site-importer' ),
            /* translators: %d: number of orders */ 'sendmany' => __( 'Mark %d orders as sent', 'ai-site-importer' ), 'pastehint' => __( 'Tracking numbers are optional. Copy them from the list of your courier and paste them in the first box: the rest fills itself.', 'ai-site-importer' ), /* translators: 1: done 2: all */ 'busy' => __( '%1$d of %2$d…', 'ai-site-importer' ), /* translators: %d: number of orders */ 'didmany' => __( '%d orders saved.', 'ai-site-importer' ), /* translators: %s: order numbers */ 'notdone' => __( 'Not done: %s', 'ai-site-importer' ),
            /* translators: 1: name 2: shop 3: order number 4: products 5: total 6: address */ 'waask' => __( 'Hello %1$s, thank you for your order at %2$s. Order %3$s: %4$s. Total: %5$s. Address: %6$s. Is everything right? Please answer with yes.', 'ai-site-importer' ), /* translators: 1: name 2: order number 3: shop 4: courier and tracking number */ 'wasent' => __( 'Hello %1$s, your order %2$s from %3$s is on its way. %4$s', 'ai-site-importer' ),
            'courier' => __( 'Courier (optional)', 'ai-site-importer' ), 'number' => __( 'Tracking number (optional)', 'ai-site-importer' ), 'link' => __( 'Tracking link (optional)', 'ai-site-importer' ), 'tell' => __( 'Email the customer', 'ai-site-importer' ), 'send' => __( 'Send the parcel', 'ai-site-importer' ), 'save' => __( 'Save', 'ai-site-importer' ), 'surecancel' => __( 'Cancel this order? The products go back into stock. A payment is not returned by itself.', 'ai-site-importer' ), 'yes' => __( 'Yes, cancel it', 'ai-site-importer' ), 'no' => __( 'Keep it', 'ai-site-importer' ),
            'write' => __( 'Message to the customer', 'ai-site-importer' ), 'private' => __( 'Only for us', 'ai-site-importer' ), 'add' => __( 'Add', 'ai-site-importer' ), 'history' => __( 'What happened', 'ai-site-importer' ), 'saved' => __( 'Saved.', 'ai-site-importer' ), 'failed' => __( 'It did not work. Check that you are still logged in and try again.', 'ai-site-importer' ), 'thing' => __( 'item', 'ai-site-importer' ), 'things' => __( 'items', 'ai-site-importer' ), 'code' => __( 'Code', 'ai-site-importer' ),
        );
    }

    public static function screen() {
        echo '<div class="wrap ai-site-importer-wrap smp-wrap">';
        AI_Site_Importer_Desk::bar( 'orders' );
        echo '<div class="importer-header"><h1>' . esc_html__( 'Orders', 'ai-site-importer' ) . '</h1><p class="subtitle">' . esc_html__( 'Press an order to see it, send it or call the customer.', 'ai-site-importer' ) . '</p></div><div id="smo"></div><noscript>' . esc_html__( 'Please switch on JavaScript.', 'ai-site-importer' ) . '</noscript></div>';
    }

    /** new, sent, done, pay or off */
    public static function step( $o ) {
        $s = $o->get_status();
        if ( 'completed' === $s ) {
            return 'done';
        }
        if ( in_array( $s, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
            return 'off';
        }
        if ( $o->get_meta( self::SENT ) ) {
            return 'sent';
        }
        // WooCommerce puts an order on hold while it waits for a bank transfer.
        return in_array( $s, array( 'pending', 'checkout-draft', 'on-hold' ), true ) ? 'pay' : 'new';
    }

    private static function plain( $s ) {
        return trim( html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' ) );
    }

    private static function total( $o ) {
        return self::plain( wc_price( $o->get_total(), array( 'currency' => $o->get_currency() ) ) );
    }

    private static function row( $o ) {
        return array(
            'id'    => $o->get_id(),
            'no'    => $o->get_order_number(),
            'step'  => self::step( $o ),
            'name'  => self::plain( $o->get_formatted_billing_full_name() ) ?: self::plain( $o->get_billing_email() ),
            'phone' => $o->get_billing_phone(),
            'city'  => self::plain( $o->get_shipping_city() ?: $o->get_billing_city() ),
            'when'  => $o->get_date_created() ? wc_format_datetime( $o->get_date_created(), 'j M, H:i' ) : '',
            'n'     => AI_Site_Importer_Deals::pieces( $o ),
            'total' => self::total( $o ),
            'pay'   => self::plain( $o->get_payment_method_title() ),
        );
    }

    public static function digits( $phone ) {
        $n = preg_replace( '/\D+/', '', (string) $phone );
        return 0 === strpos( $n, '00' ) ? substr( $n, 2 ) : $n;
    }

    private static function read( $o ) {
        $items = array();
        foreach ( $o->get_items() as $i ) {
            $p       = $i->get_product();
            $more    = array();
            foreach ( $i->get_formatted_meta_data( '_', true ) as $m ) {
                $more[] = self::plain( $m->display_key ) . ': ' . self::plain( $m->display_value );
            }
            $in      = (bool) $i->get_meta( AI_Site_Importer_Deals::IN );
            $items[] = array( 'in' => $in, 'name' => ( $in ? '– ' : '' ) . self::plain( $i->get_name() ), 'more' => implode( ', ', $more ), 'n' => $i->get_quantity(), 'sku' => $p ? $p->get_sku() : '', 'img' => $p && $p->get_image_id() ? (string) wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '', 'total' => $in ? __( 'Included', 'ai-site-importer' ) : self::plain( wc_price( (float) $i->get_total() + (float) $i->get_total_tax(), array( 'currency' => $o->get_currency() ) ) ) );
        }
        $sums = array();
        foreach ( $o->get_order_item_totals() as $key => $t ) {
            if ( 'payment_method' !== $key ) {
                $sums[] = array( self::plain( rtrim( $t['label'], ':' ) ), self::plain( $t['value'] ) );
            }
        }
        $notes = array();
        foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id(), 'limit' => 30 ) ) as $n ) {
            $notes[] = array( 'when' => wc_format_datetime( $n->date_created, 'j M, H:i' ), 'text' => self::plain( $n->content ), 'open' => (bool) $n->customer_note );
        }
        // A local number such as 0300… needs the country code for WhatsApp.
        $phone = self::digits( $o->get_billing_phone() );
        $code  = ltrim( (string) WC()->countries->get_country_calling_code( $o->get_billing_country() ), '+' );
        $wa    = '' === $phone ? '' : ( 0 === strpos( trim( $o->get_billing_phone() ), '+' ) || 0 === strpos( (string) preg_replace( '/\s/', '', $o->get_billing_phone() ), '00' ) ? $phone : ( '' !== $code && 0 !== strpos( $phone, $code ) ? $code . ltrim( $phone, '0' ) : $phone ) );
        $lines = preg_split( '~<br\s*/?>~i', $o->get_formatted_shipping_address() ?: $o->get_formatted_billing_address() );
        $to    = $o->has_shipping_address() ? 'shipping' : 'billing';
        $part  = static fn( $k ) => self::plain( $o->{"get_{$to}_$k"}() );
        $state = $part( 'state' );
        $parts = array(
            'name'  => trim( $part( 'first_name' ) . ' ' . $part( 'last_name' ) ), 'street' => trim( $part( 'address_1' ) . ' ' . $part( 'address_2' ) ), 'city' => $part( 'city' ), 'zip' => $part( 'postcode' ),
            'state' => self::plain( WC()->countries->get_states( $part( 'country' ) )[ $state ] ?? $state ), 'phone' => ( 'shipping' === $to ? $o->get_shipping_phone() : '' ) ?: $o->get_billing_phone(),
            // What the courier has to collect. The paid date says nothing here: WooCommerce can set it for cash on delivery before the parcel leaves.
            'cash'  => 'cod' === $o->get_payment_method() && ! $o->has_status( 'completed' ) && ! $o->get_transaction_id() ? wc_format_decimal( (float) $o->get_total() - (float) $o->get_total_refunded(), wc_get_price_decimals() ) : '0',
        );
        $parts += array( 'local' => AI_Site_Importer_Courier::local( $parts['phone'], $part( 'country' ) ?: WC()->countries->get_base_country() ), 'weight' => AI_Site_Importer_Courier::weight( $o ), 'total' => wc_format_decimal( (float) $o->get_total() - (float) $o->get_total_refunded(), wc_get_price_decimals() ) );
        $parts['cashsay'] = self::plain( wc_price( $parts['cash'], array( 'currency' => $o->get_currency() ) ) );
        return self::row( $o ) + array( 'to' => $parts, 'date' => $o->get_date_created() ? wc_format_datetime( $o->get_date_created(), 'Y-m-d' ) : '', 'items' => $items, 'sums' => $sums, 'notes' => $notes, 'email' => $o->get_billing_email(), 'wa' => $wa, 'address' => array_values( array_filter( array_map( array( __CLASS__, 'plain' ), $lines ? $lines : array() ) ) ), 'note' => self::plain( $o->get_customer_note() ), 'member' => (bool) $o->get_customer_id(), 'sent' => $o->get_meta( self::SENT ) ?: null, 'ispaid' => (bool) $o->get_date_paid(), 'woo' => $o->get_edit_order_url() );
    }

    private static function query( $step ) {
        $a = array( 'type' => 'shop_order', 'orderby' => 'date', 'order' => 'DESC' );
        switch ( $step ) {
            case 'new':
                return $a + array( 'status' => array( 'processing' ), 'meta_query' => array( array( 'key' => self::SENT, 'compare' => 'NOT EXISTS' ) ) );
            case 'sent':
                return $a + array( 'status' => array( 'processing', 'on-hold' ), 'meta_query' => array( array( 'key' => self::SENT, 'compare' => 'EXISTS' ) ) );
            case 'done':
                return $a + array( 'status' => array( 'completed' ) );
            case 'pay':
                return $a + array( 'status' => array( 'pending', 'on-hold' ), 'meta_query' => array( array( 'key' => self::SENT, 'compare' => 'NOT EXISTS' ) ) );
            case 'off':
                return $a + array( 'status' => array( 'cancelled', 'refunded', 'failed' ) );
        }
        return $a + array( 'status' => array_keys( wc_get_order_statuses() ) );
    }

    /** wc_get_orders() reads extra fields only with the newer order tables; for the older ones they are added here. */
    private static function find( array $args ) {
        $meta = $args['meta_query'] ?? null;
        $hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if ( $meta && ! $hpos ) {
            unset( $args['meta_query'] );
            $add = static function ( $q ) use ( $meta ) {
                $q['meta_query']   = $q['meta_query'] ?? array();
                $q['meta_query'][] = $meta[0];
                return $q;
            };
            add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $add );
        }
        $r = wc_get_orders( $args );
        if ( isset( $add ) ) {
            remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $add );
        }
        return $r;
    }

    /**
     * Orders since a moment: [ id, time, what is left of the total after refunds ].
     * Read as plain rows: a busy shop has thousands and every one of them counts.
     */
    private static function since( $from ) {
        global $wpdb;
        static $kept = array();
        foreach ( $kept as $start => $rows ) {
            if ( $start <= $from ) {
                return array_values( array_filter( $rows, static fn( $r ) => $r[1] >= $from ) );
            }
        }
        $at   = gmdate( 'Y-m-d H:i:s', $from );
        $hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
        if ( $hpos ) {
            $t    = $wpdb->prefix . 'wc_orders';
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT o.id, o.date_created_gmt AS d, o.total_amount + COALESCE( ( SELECT SUM(r.total_amount) FROM $t r WHERE r.parent_order_id = o.id AND r.type = 'shop_order_refund' ), 0 ) AS n FROM $t o WHERE o.type = 'shop_order' AND o.status IN ('wc-processing','wc-on-hold','wc-completed') AND o.date_created_gmt >= %s", $at ) );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, p.post_date_gmt AS d, COALESCE( m.meta_value + 0, 0 ) + COALESCE( ( SELECT SUM( x.meta_value + 0 ) FROM $wpdb->posts r JOIN $wpdb->postmeta x ON x.post_id = r.ID AND x.meta_key = '_order_total' WHERE r.post_parent = p.ID AND r.post_type = 'shop_order_refund' ), 0 ) AS n FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = '_order_total' WHERE p.post_type = 'shop_order' AND p.post_status IN ('wc-processing','wc-on-hold','wc-completed') AND p.post_date_gmt >= %s", $at ) );
        }
        // phpcs:enable
        $kept[ $from ] = array_map( static fn( $r ) => array( (int) $r->id, (int) strtotime( $r->d . ' UTC' ), (float) $r->n ), $rows );
        return $kept[ $from ];
    }

    private static function sum( $days ) {
        $rows = self::since( ( new DateTime( 'today', wp_timezone() ) )->modify( '-' . ( $days - 1 ) . ' days' )->getTimestamp() );
        return array( count( $rows ), self::plain( wc_price( array_sum( array_column( $rows, 2 ) ) ) ) );
    }

    /** The last 30 days, day by day, and what sold best. */
    /** The few numbers the dashboard shows. */
    /** Orders still to be sent. Counted once per page; the same number as the "To send" tab. */
    public static function waiting() {
        static $n = null;
        if ( null === $n ) {
            $n = (int) self::find( array( 'limit' => 1, 'return' => 'ids', 'paginate' => true ) + self::query( 'new' ) )->total;
        }
        return $n;
    }

    public static function brief() {
        $n = static function ( $step ) {
            $q = self::find( array( 'limit' => 1, 'return' => 'ids', 'paginate' => true ) + self::query( $step ) );
            return (int) $q->total;
        };
        $week = self::sum( 7 );
        return array( 'today' => self::sum( 1 ), 'week' => $week, 'new' => $n( 'new' ), 'pay' => $n( 'pay' ), 'wait' => array_map( array( __CLASS__, 'row' ), self::find( array( 'limit' => 5 ) + self::query( 'new' ) ) ), 'last' => array_map( array( __CLASS__, 'row' ), self::find( array( 'limit' => 5 ) + self::query( '' ) ) ) );
    }

    private static function sales() {
        $day  = ( new DateTime( 'today', wp_timezone() ) )->modify( '-29 days' );
        $list = self::since( $day->getTimestamp() );
        $days = array();
        for ( $i = 0; $i < 30; $i++ ) {
            $days[ $day->format( 'Y-m-d' ) ] = array( date_i18n( 'j M', strtotime( $day->format( 'Y-m-d' ) ) ), 0, 0 );
            $day->modify( '+1 day' );
        }
        foreach ( $list as $o ) {
            $d = wp_date( 'Y-m-d', $o[1] );
            if ( isset( $days[ $d ] ) ) {
                $days[ $d ][1]++;
                $days[ $d ][2] += $o[2];
            }
        }
        global $wpdb;
        $best = array();
        foreach ( array_chunk( array_column( $list, 0 ), 2000 ) as $ids ) {
            // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
            foreach ( $wpdb->get_results( "SELECT p.meta_value AS id, MAX(i.order_item_name) AS name, SUM(q.meta_value + 0) AS n FROM {$wpdb->prefix}woocommerce_order_items i JOIN {$wpdb->prefix}woocommerce_order_itemmeta p ON p.order_item_id = i.order_item_id AND p.meta_key = '_product_id' JOIN {$wpdb->prefix}woocommerce_order_itemmeta q ON q.order_item_id = i.order_item_id AND q.meta_key = '_qty' WHERE i.order_item_type = 'line_item' AND i.order_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ') GROUP BY p.meta_value, IF( p.meta_value = 0, i.order_item_name, 0 )' ) as $r ) {
                $k          = $r->id ? $r->id : $r->name;
                $best[ $k ] = array( $r->id && get_post( (int) $r->id ) ? get_the_title( (int) $r->id ) : $r->name, ( $best[ $k ][1] ?? 0 ) + (int) $r->n );
            }
        }
        usort( $best, static fn( $a, $b ) => $b[1] <=> $a[1] );
        return array(
            'days' => array_map( static fn( $d ) => array( $d[0], $d[1], $d[2], self::plain( wc_price( $d[2] ) ) ), array_values( $days ) ),
            'best' => array_map( static fn( $b ) => array( self::plain( $b[0] ), $b[1] ), array_slice( $best, 0, 5 ) ),
        );
    }

    public static function ajax() {
        check_ajax_referer( 'smwp_orders', 'nonce' );
        if ( ! self::can() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $do = sanitize_key( $_POST['do'] ?? '' );
        if ( 'list' === $do ) {
            $page = max( 1, absint( $_POST['page'] ?? 1 ) );
            $step = sanitize_key( $_POST['step'] ?? 'new' );
            $word = trim( sanitize_text_field( wp_unslash( $_POST['word'] ?? '' ) ) );
            if ( '' !== $word ) {
                $ids  = array_slice( array_unique( array_merge( ctype_digit( ltrim( $word, '#' ) ) ? array( (int) ltrim( $word, '#' ) ) : array(), wc_order_search( ltrim( $word, '#' ) ) ) ), 0, 60 );
                $rows = array_values( array_filter( array_map( 'wc_get_order', $ids ), static fn( $o ) => $o instanceof WC_Order && 'checkout-draft' !== $o->get_status() ) );
                $more = false;
            } else {
                $r    = self::find( self::query( $step ) + array( 'limit' => 25, 'page' => $page, 'paginate' => true ) );
                $rows = $r->orders;
                $more = $page < $r->max_num_pages;
            }
            $out = array( 'list' => array_map( array( __CLASS__, 'row' ), $rows ), 'more' => $more );
            if ( 1 === $page ) {
                $out['counts'] = array();
                foreach ( array( 'new', 'sent', 'pay' ) as $s ) {
                    $out['counts'][ $s ] = (int) self::find( self::query( $s ) + array( 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) )->total;
                }
                $out['month'] = self::sum( 30 ); // First: the shorter spans are part of it.
                $out['week']  = self::sum( 7 );
                $out['today'] = self::sum( 1 );
            }
            wp_send_json_success( $out );
        }
        if ( 'sales' === $do ) {
            wp_send_json_success( self::sales() );
        }
        if ( 'many' === $do ) {
            $out = array();
            foreach ( array_slice( array_unique( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ?? '' ) ) ) ) ) ), 0, 100 ) as $id ) {
                $o = wc_get_order( $id );
                if ( $o instanceof WC_Order && current_user_can( 'edit_shop_order', $id ) ) {
                    $out[] = self::read( $o );
                }
            }
            wp_send_json_success( array( 'orders' => $out ) );
        }
        $o = wc_get_order( absint( $_POST['id'] ?? 0 ) );
        if ( ! $o instanceof WC_Order || ! current_user_can( 'edit_shop_order', $o->get_id() ) ) {
            wp_send_json_error( array( 'message' => __( 'This order was not found.', 'ai-site-importer' ) ), 404 );
        }
        $tell = ! empty( $_POST['tell'] );
        switch ( $do ) {
            case 'get':
                break;
            case 'sent':
                // Cancelled while the list was open: no parcel and no "on its way" email.
                if ( in_array( $o->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
                    wp_send_json_error( array( 'message' => __( 'This order was cancelled in the meantime. Nothing was sent to the customer.', 'ai-site-importer' ) ) );
                }
                $link = esc_url_raw( trim( wp_unslash( $_POST['link'] ?? '' ) ), array( 'http', 'https' ) );
                $s    = array( 'time' => time(), 'courier' => sanitize_text_field( wp_unslash( $_POST['courier'] ?? '' ) ), 'number' => sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) ), 'link' => $link );
                $old  = $o->get_meta( self::SENT );
                if ( is_array( $old ) && ! empty( $old['time'] ) ) {
                    $s['time'] = $old['time'];
                }
                $o->update_meta_data( self::SENT, $s );
                if ( in_array( $o->get_status(), array( 'pending', 'on-hold' ), true ) ) {
                    $o->set_status( 'processing' );
                }
                $o->save();
                /* translators: %s: order number */
                $say = sprintf( __( 'Order %s is on its way.', 'ai-site-importer' ), $o->get_order_number() );
                $say .= '' !== $s['courier'] ? ' ' . $s['courier'] . '.' : '';
                /* translators: %s: tracking number */
                $say .= '' !== $s['number'] ? ' ' . sprintf( __( 'Tracking number: %s.', 'ai-site-importer' ), $s['number'] ) : '';
                $say .= '' !== $link ? ' ' . $link : '';
                AI_Site_Importer_Emails::during( 'sent', static function () use ( $o, $say, $tell ) {
                    $o->add_order_note( esc_html( $say ), $tell ? 1 : 0, true );
                } );
                break;
            case 'paid':
                if ( 'pay' === self::step( $o ) ) {
                    $o->payment_complete();
                }
                break;
            case 'done':
                AI_Site_Importer_Emails::during( 'done', static function () use ( $o ) {
                    $o->update_status( 'completed', '', true );
                } );
                break;
            case 'back':
                $o->delete_meta_data( self::SENT );
                $o->save();
                if ( 'processing' !== $o->get_status() ) {
                    $o->update_status( 'processing', '', true );
                }
                break;
            case 'cancel':
                AI_Site_Importer_Emails::cancel( $o, $tell );
                break;
            case 'note':
                $text = sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) );
                if ( '' !== $text ) {
                    $o->add_order_note( esc_html( $text ), $tell ? 1 : 0, true );
                }
                break;
            default:
                wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        wp_send_json_success( array( 'order' => self::read( wc_get_order( $o->get_id() ) ) ) );
    }

    /* ---- For the customer -------------------------------------------------------- */

    /** Four steps with dates. Holds nothing private. */
    public static function timeline( $o ) {
        $step = self::step( $o );
        $sent = $o->get_meta( self::SENT );
        $sent = is_array( $sent ) ? $sent : array();
        $day  = static fn( $d ) => $d ? esc_html( is_int( $d ) ? wp_date( get_option( 'date_format' ), $d ) : wc_format_datetime( $d ) ) : '';
        if ( 'off' === $step ) {
            return '<p class="smx-track__off">' . esc_html( 'refunded' === $o->get_status() ? __( 'This order was refunded.', 'ai-site-importer' ) : ( 'failed' === $o->get_status() ? __( 'The payment of this order did not work.', 'ai-site-importer' ) : __( 'This order was cancelled.', 'ai-site-importer' ) ) ) . '</p>';
        }
        $at   = array( 'pay' => 0, 'new' => 1, 'sent' => 2, 'done' => 3 )[ $step ];
        $list = array(
            array( __( 'Order received', 'ai-site-importer' ), $day( $o->get_date_created() ) ),
            array( 'pay' === $step ? __( 'Waiting for payment', 'ai-site-importer' ) : __( 'Being packed', 'ai-site-importer' ), '' ),
            array( __( 'On its way', 'ai-site-importer' ), $day( isset( $sent['time'] ) ? (int) $sent['time'] : 0 ) ),
            array( __( 'Delivered', 'ai-site-importer' ), $day( $o->get_date_completed() ) ),
        );
        $out = '';
        foreach ( $list as $i => $s ) {
            $out .= '<li class="' . ( $i < $at || 3 === $at ? 'is-done' : ( $i === $at || ( 0 === $at && 1 === $i ) ? 'is-now' : '' ) ) . ( 0 === $i ? ' is-done' : '' ) . '"' . ( $i === $at ? ' aria-current="step"' : '' ) . '><b>' . esc_html( $s[0] ) . '</b><small>' . $s[1] . '</small></li>';
        }
        $box = '';
        if ( ! empty( $sent['courier'] ) || ! empty( $sent['number'] ) || ! empty( $sent['link'] ) ) {
            $box = '<p class="smx-track__parcel">' . ( ! empty( $sent['courier'] ) ? '<span>' . esc_html__( 'Courier', 'ai-site-importer' ) . '</span><b>' . esc_html( $sent['courier'] ) . '</b>' : '' ) . ( ! empty( $sent['number'] ) ? '<span>' . esc_html__( 'Tracking number', 'ai-site-importer' ) . '</span><b>' . esc_html( $sent['number'] ) . '</b>' : '' ) . ( ! empty( $sent['link'] ) ? '<a href="' . esc_url( $sent['link'] ) . '" target="_blank" rel="noopener nofollow">' . esc_html__( 'Follow the parcel', 'ai-site-importer' ) . '</a>' : '' ) . '</p>';
        }
        return '<ol class="smx-track__steps">' . $out . '</ol>' . $box;
    }

    public static function in_account( $o ) {
        if ( $o instanceof WC_Order && ( is_wc_endpoint_url( 'view-order' ) || is_wc_endpoint_url( 'order-received' ) ) ) {
            echo '<div class="smx-track">' . self::timeline( $o ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    public static function action( $list, $o ) {
        $s = $o->get_meta( self::SENT );
        if ( is_array( $s ) && ! empty( $s['link'] ) && 'done' !== self::step( $o ) ) {
            $list['smx-track'] = array( 'url' => $s['link'], 'name' => __( 'Follow the parcel', 'ai-site-importer' ) );
        }
        return $list;
    }

    /** The order only opens with the email or phone it was placed with. */
    private static function lookup() {
        $no  = ltrim( trim( sanitize_text_field( wp_unslash( $_POST['smx_order'] ?? '' ) ) ), '#' );
        $who = trim( sanitize_text_field( wp_unslash( $_POST['smx_who'] ?? '' ) ) );
        $bad = __( 'We found no order with these details. Check the number in your confirmation email, and use the email or phone you ordered with.', 'ai-site-importer' );
        if ( '' === $no || '' === $who ) {
            return $bad;
        }
        $key   = 'smwp_track_' . md5( WC_Geolocation::get_ip_address() );
        $tries = (int) get_transient( $key );
        if ( 12 <= $tries ) {
            return __( 'Too many tries. Please wait ten minutes and try again.', 'ai-site-importer' );
        }
        $o  = wc_get_order( (int) apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $no ) );
        $ok = false;
        if ( $o instanceof WC_Order && 'checkout-draft' !== $o->get_status() ) {
            if ( is_email( $who ) ) {
                $ok = '' !== $o->get_billing_email() && hash_equals( strtolower( $o->get_billing_email() ), strtolower( $who ) );
            } else {
                // 0300 1234567 and +92 300 1234567 are one number: the last nine digits decide.
                $a  = substr( self::digits( $o->get_billing_phone() ), -9 );
                $b  = substr( self::digits( $who ), -9 );
                $ok = 9 === strlen( $a ) && hash_equals( $a, $b );
            }
        }
        if ( ! $ok ) {
            set_transient( $key, $tries + 1, 10 * MINUTE_IN_SECONDS );
            return $bad;
        }
        return $o;
    }

    public static function render( $part, $editing ) {
        $found = null;
        if ( ! $editing && isset( $_POST['smx_order'], $_POST['smx_who'] ) ) {
            nocache_headers();
            $found = self::lookup();
        }
        $no   = $found ? sanitize_text_field( wp_unslash( $_POST['smx_order'] ) ) : ( $editing ? '' : sanitize_text_field( wp_unslash( $_GET['order'] ?? '' ) ) );
        $form = '<form class="smx-track__form" method="post" action="#track"><label><span>' . esc_html__( 'Order number', 'ai-site-importer' ) . '</span><input type="text" name="smx_order" required inputmode="numeric" autocomplete="off" value="' . esc_attr( $no ) . '" placeholder="' . esc_attr__( 'For example 1024', 'ai-site-importer' ) . '"></label><label><span>' . esc_html__( 'Email or phone', 'ai-site-importer' ) . '</span><input type="text" name="smx_who" required autocomplete="email" placeholder="' . esc_attr__( 'The one you ordered with', 'ai-site-importer' ) . '"></label><button type="submit" class="button">' . esc_html__( 'Track', 'ai-site-importer' ) . '</button></form>';
        $out  = '';
        if ( is_string( $found ) ) {
            $out = '<p class="smx-track__off" role="alert">' . esc_html( $found ) . '</p>';
        } elseif ( $found ) {
            $items = '';
            foreach ( $found->get_items() as $i ) {
                $p      = $i->get_product();
                $items .= '<li>' . ( $p ? $p->get_image( 'thumbnail', array( 'alt' => '' ) ) : '' ) . '<span>' . ( $i->get_meta( AI_Site_Importer_Deals::IN ) ? '– ' : '' ) . esc_html( $i->get_name() ) . '</span><b>× ' . (int) $i->get_quantity() . '</b></li>';
            }
            /* translators: %s: order number */
            $out = '<div class="smx-track__found"><h2>' . esc_html( sprintf( __( 'Order %s', 'ai-site-importer' ), $found->get_order_number() ) ) . '</h2>' . self::timeline( $found ) . '<ul class="smx-track__items">' . $items . '</ul></div>';
        }
        return '<div class="smx-track" id="track">' . $form . $out . '</div>';
    }
}
