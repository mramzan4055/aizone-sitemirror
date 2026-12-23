<?php
/**
 * v15.11.0: limits and charges a shop owner sets once.
 *
 * Most pieces of a product in one order, the smallest order, another delivery
 * price for some cities, delivery days and a fee for cash on delivery. All of
 * it is checked on the server, in the classic and in the block checkout.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Store_Rules {

    const OPTION = 'smwp_store_rules';
    const MOST   = '_smwp_most';

    public static function register() {
        if ( ! AI_Site_Importer_Shop::on() ) {
            return;
        }
        add_filter( 'woocommerce_quantity_input_args', array( __CLASS__, 'box' ), 20, 2 );
        add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation' ), 20, 3 );
        add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'adding' ), 20, 3 );
        add_filter( 'woocommerce_update_cart_validation', array( __CLASS__, 'changing' ), 20, 4 );
        add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check' ) );
        // The checkout only says "there are some issues"; here people read which.
        add_action( 'woocommerce_cart_has_errors', static function () {
            foreach ( self::problems() as $say ) {
                echo '<div class="woocommerce-error" role="alert">' . esc_html( $say ) . '</div>';
            }
        }, 5 );
        add_action( 'woocommerce_store_api_validate_add_to_cart', array( __CLASS__, 'api_adding' ), 10, 2 );
        add_filter( 'woocommerce_store_api_product_quantity_maximum', array( __CLASS__, 'api_most' ), 20, 2 );
        add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'api_errors' ), 10, 2 );
        add_filter( 'woocommerce_query_for_reserved_stock', array( __CLASS__, 'reserved' ), 20 );
        add_filter( 'woocommerce_package_rates', array( __CLASS__, 'rates' ), 20, 2 );
        add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'fee' ) );
        add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'say' ) );
        // The total has to follow when somebody picks another way to pay.
        add_action( 'wp_footer', static function () {
            if ( is_checkout() && self::get()['codfee'] ) {
                echo "<script>window.jQuery&&jQuery(document.body).on('change','input[name=payment_method]',function(){jQuery(document.body).trigger('update_checkout')});</script>";
            }
        }, 99 );
    }

    public static function get() {
        return array_merge( array( 'most' => 0, 'min' => '', 'days' => '', 'codfee' => '', 'areas' => array() ), (array) get_option( self::OPTION, array() ) );
    }

    public static function save( array $new ) {
        update_option( self::OPTION, array_merge( self::get(), $new ) );
        WC_Cache_Helper::get_transient_version( 'shipping', true ); // Remembered delivery prices are worked out again.
    }

    /* ---- Most pieces in one order ------------------------------------------------ */

    /** 0 means no limit. */
    public static function most( $product_id ) {
        $own = (int) get_post_meta( wp_get_post_parent_id( $product_id ) ?: $product_id, self::MOST, true );
        return $own ?: (int) self::get()['most'];
    }

    /** Pieces of a product in the cart, all its colours and sizes together. */
    private static function have( $product_id, $but = '' ) {
        $n = 0;
        foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $key => $line ) {
            if ( $key !== $but && (int) $line['product_id'] === (int) $product_id ) {
                $n += (int) $line['quantity'];
            }
        }
        return $n;
    }

    private static function sorry( $product_id, $have = 0 ) {
        $most = self::most( $product_id );
        /* translators: 1: number, 2: product name */
        $say = sprintf( _n( 'You can order at most %1$d piece of "%2$s".', 'You can order at most %1$d pieces of "%2$s".', $most, 'ai-site-importer' ), $most, html_entity_decode( get_the_title( $product_id ), ENT_QUOTES, 'UTF-8' ) );
        if ( $have ) {
            /* translators: %d: number */
            $say .= ' ' . sprintf( __( 'You already have %d in your cart.', 'ai-site-importer' ), $have );
        }
        return $say;
    }

    private static function cap( $max, $room ) {
        $max = (int) $max;
        return $max > 0 ? min( $max, $room ) : $room;
    }

    public static function box( $args, $product ) {
        $id   = $product ? ( $product->get_parent_id() ?: $product->get_id() ) : 0;
        $most = $id ? self::most( $id ) : 0;
        if ( $most ) {
            $line = preg_match( '/^cart\[([^\]]+)\]/', (string) ( $args['input_name'] ?? '' ), $m ) ? $m[1] : '';
            // The block cart asks this too, for lines that are in the cart already.
            $room = WC()->is_store_api_request() ? $most : $most - self::have( $id, $line );
            $args['max_value'] = self::cap( $args['max_value'] ?? 0, max( 1, $room ) );
        }
        return $args;
    }

    public static function variation( $data, $parent, $v ) {
        $most = self::most( $parent->get_id() );
        if ( $most ) {
            $data['max_qty'] = self::cap( $data['max_qty'] ?? 0, max( 1, $most - self::have( $parent->get_id() ) ) );
        }
        return $data;
    }

    public static function adding( $ok, $product_id, $quantity ) {
        $id   = wp_get_post_parent_id( $product_id ) && 'product_variation' === get_post_type( $product_id ) ? wp_get_post_parent_id( $product_id ) : $product_id;
        $most = self::most( $id );
        $have = $most ? self::have( $id ) : 0;
        if ( $ok && $most && $have + $quantity > $most ) {
            wc_add_notice( esc_html( self::sorry( $id, $have ) ), 'error' );
            return false;
        }
        return $ok;
    }

    public static function changing( $ok, $key, $line, $quantity ) {
        $most = self::most( $line['product_id'] );
        if ( $ok && $most && self::have( $line['product_id'], $key ) + $quantity > $most ) {
            wc_add_notice( esc_html( self::sorry( $line['product_id'] ) ), 'error' );
            return false;
        }
        return $ok;
    }

    public static function api_adding( $product, $request ) {
        $id   = $product->get_parent_id() ?: $product->get_id();
        $most = self::most( $id );
        $have = $most ? self::have( $id ) : 0;
        if ( $most && $have + max( 1, (int) $request['quantity'] ) > $most ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'smwp_most', self::sorry( $id, $have ), 400 );
        }
    }

    public static function api_most( $max, $product ) {
        $most = self::most( $product->get_parent_id() ?: $product->get_id() );
        return $most ? self::cap( $max, $most ) : $max;
    }

    /* ---- The whole cart ----------------------------------------------------------- */

    private static function problems() {
        $out  = array();
        $seen = array();
        foreach ( WC()->cart->get_cart() as $line ) {
            $seen[ (int) $line['product_id'] ] = ( $seen[ (int) $line['product_id'] ] ?? 0 ) + (int) $line['quantity'];
        }
        foreach ( $seen as $id => $n ) {
            $most = self::most( $id );
            if ( $most && $n > $most ) {
                $out[] = self::sorry( $id );
            }
        }
        $min = (float) self::get()['min'];
        $now = (float) WC()->cart->get_displayed_subtotal();
        if ( $min && $seen && $now < $min ) {
            $money = static fn( $v ) => html_entity_decode( wp_strip_all_tags( wc_price( $v ) ), ENT_QUOTES, 'UTF-8' );
            /* translators: 1: smallest order, 2: what is missing */
            $out[] = sprintf( __( 'The smallest order is %1$s. Add products for %2$s more.', 'ai-site-importer' ), $money( $min ), $money( $min - $now ) );
        }
        return $out;
    }

    public static function check() {
        foreach ( self::problems() as $say ) {
            if ( ! wc_has_notice( esc_html( $say ), 'error' ) ) {
                wc_add_notice( esc_html( $say ), 'error' );
            }
        }
    }

    public static function api_errors( $errors, $cart ) {
        foreach ( self::problems() as $i => $say ) {
            $errors->add( 'smwp_rule_' . $i, $say );
        }
    }

    public static function say() {
        global $product;
        $most = $product instanceof WC_Product && $product->is_in_stock() ? self::most( $product->get_id() ) : 0;
        if ( $most ) {
            /* translators: %d: number */
            echo '<p class="smx-most">' . esc_html( sprintf( __( 'At most %d in one order', 'ai-site-importer' ), $most ) ) . '</p>';
        }
    }

    /**
     * WooCommerce holds the pieces of an order while it waits, but stops counting
     * them the moment the order is "processing", a little before they are taken
     * off the stock. Two people buying the last piece in that moment both got it.
     * Here a held piece counts until the hold itself ends.
     */
    public static function reserved( $query ) {
        return preg_replace( "/IN \\( 'wc-checkout-draft', '([\\w-]+)' \\)/", "IN ( 'wc-checkout-draft', '$1', 'wc-processing', 'wc-on-hold', 'wc-completed' )", (string) $query ) ?? $query;
    }

    /* ---- Delivery and cash on delivery ---------------------------------------------- */

    private static function plain( $s ) {
        return trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s ) : strtolower( (string) $s ) ) );
    }

    /** The row for a city, or null. */
    public static function area( $city ) {
        $city = self::plain( $city );
        foreach ( '' === $city ? array() : self::get()['areas'] as $a ) {
            if ( in_array( $city, array_map( array( __CLASS__, 'plain' ), preg_split( '/[,\n،]+/u', (string) $a['places'] ) ), true ) ) {
                return $a;
            }
        }
        return null;
    }

    public static function rates( $rates, $package ) {
        $rules = self::get();
        $area  = self::area( $package['destination']['city'] ?? '' );
        $zone  = (int) get_option( AI_Site_Importer_Store_Setup::ZONE );
        if ( ! $zone || ( ! $area && '' === $rules['days'] ) ) {
            return $rates;
        }
        $mine = array_map( static fn( $m ) => (int) $m->instance_id, WC_Shipping_Zones::get_zone( $zone ) ? WC_Shipping_Zones::get_zone( $zone )->get_shipping_methods( true ) : array() );
        $days = $area && '' !== $area['days'] ? $area['days'] : $rules['days'];
        foreach ( $rates as $rate ) {
            // Only the delivery made in Store Settings; anything set in WooCommerce stays as it is.
            if ( ! in_array( (int) $rate->get_instance_id(), $mine, true ) || ! in_array( $rate->get_method_id(), array( 'flat_rate', 'free_shipping' ), true ) ) {
                continue;
            }
            if ( $area && 'flat_rate' === $rate->get_method_id() ) {
                $was = (float) $rate->get_cost();
                $new = (float) $area['price'];
                $rate->set_cost( $new );
                $rate->set_taxes( array_map( static fn( $t ) => $was > 0 ? (float) $t * $new / $was : 0, $rate->get_taxes() ) );
            }
            if ( '' !== $days ) {
                $rate->set_label( $rate->get_label() . ' (' . $days . ')' );
            }
        }
        return $rates;
    }

    public static function fee( $cart ) {
        $fee = (float) self::get()['codfee'];
        if ( ! $fee || ( is_admin() && ! wp_doing_ajax() ) || ! WC()->session || ! $cart->needs_payment() && ! $cart->get_subtotal() ) {
            return;
        }
        $way = WC()->session->get( 'chosen_payment_method' );
        if ( ! $way && is_checkout() ) {
            $all = WC()->payment_gateways()->get_available_payment_gateways();
            $way = $all ? array_key_first( $all ) : '';
        }
        if ( 'cod' === $way ) {
            $cart->add_fee( __( 'Cash on delivery fee', 'ai-site-importer' ), $fee );
        }
    }
}
