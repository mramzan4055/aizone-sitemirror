<?php
/**
 * v15.17.0: package deals. Several products for one price.
 *
 * A deal is an ordinary simple product, so price, sale badge, countdown, search,
 * coupons and reviews work as always. In the cart it is one line. In the order
 * the products inside become lines of their own without a price: WooCommerce
 * then holds, takes off and gives back their stock by itself.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Deals {

    const META = '_smwp_deal';     // items, price, from, until, name of the occasion, show.
    const ALL  = 'smwp_deals';     // ids, and when the next one starts or ends.
    const IN   = '_smwp_in_deal';  // On an order line: the line of the deal it belongs to.
    const PICK = '_smwp_deal_pick';

    public static function register() {
        if ( ! AI_Site_Importer_Shop::on() ) {
            return;
        }
        add_action( 'wp_ajax_smwp_deals', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_deals' ) );
        add_action( 'init', array( __CLASS__, 'clock' ), 30 );
        foreach ( array( 'woocommerce_update_product', 'woocommerce_update_product_variation', 'woocommerce_delete_product_variation' ) as $hook ) {
            add_action( $hook, array( __CLASS__, 'touched' ) );
        }
        if ( ! self::ids() ) {
            return; // A shop without deals does none of the rest.
        }
        // What can be bought.
        add_filter( 'woocommerce_product_is_in_stock', array( __CLASS__, 'in_stock' ), 20, 2 );
        add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 20, 2 );
        add_filter( 'woocommerce_quantity_input_args', array( __CLASS__, 'most' ), 30, 2 );
        add_filter( 'woocommerce_store_api_product_quantity_maximum', array( __CLASS__, 'api_most' ), 30, 2 );
        add_filter( 'woocommerce_product_has_options', static fn( $has, $p ) => $has || self::choices( $p ), 20, 2 );
        add_filter( 'woocommerce_product_supports', static fn( $can, $what, $p ) => $can && ! ( 'ajax_add_to_cart' === $what && self::choices( $p ) ), 20, 3 );
        add_filter( 'woocommerce_product_add_to_cart_url', static fn( $url, $p ) => self::choices( $p ) ? get_permalink( $p->get_id() ) : $url, 20, 2 );
        add_filter( 'woocommerce_product_add_to_cart_text', static fn( $t, $p ) => self::choices( $p ) && $p->is_in_stock() ? __( 'Choose', 'ai-site-importer' ) : $t, 20, 2 );
        // Page of the deal.
        add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'inside' ), 5 );
        // Cart.
        add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'adding' ), 30, 6 );
        add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'data' ), 10, 2 );
        add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'told' ), 10, 2 );
        add_filter( 'woocommerce_update_cart_validation', array( __CLASS__, 'changing' ), 30, 4 );
        add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check' ) );
        add_action( 'woocommerce_store_api_validate_add_to_cart', array( __CLASS__, 'api_adding' ), 10, 2 );
        add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'api_errors' ), 20, 2 );
        // Order. Before WooCommerce holds the stock, and again before it is taken off.
        add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'line' ), 10, 3 );
        add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'open' ), 1 );
        add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'open' ), 1 );
        foreach ( array( 'processing', 'on-hold', 'completed' ) as $s ) {
            add_action( 'woocommerce_order_status_' . $s, static function ( $id, $o = null ) {
                self::open( $o instanceof WC_Order ? $o : wc_get_order( $id ) );
            }, 1, 2 );
        }
        add_filter( 'woocommerce_order_formatted_line_subtotal', static fn( $html, $item ) => $item->get_meta( self::IN ) ? esc_html__( 'Included', 'ai-site-importer' ) : $html, 20, 2 );
        add_filter( 'woocommerce_order_item_name', static fn( $name, $item ) => $item instanceof WC_Order_Item && $item->get_meta( self::IN ) ? '– ' . $name : $name, 20, 2 );
        add_filter( 'woocommerce_hidden_order_itemmeta', static fn( $l ) => array_merge( $l, array( self::IN, self::PICK ) ) );
        add_filter( 'woocommerce_order_again_cart_item_data', array( __CLASS__, 'again' ), 10, 2 );
        add_filter( 'woocommerce_order_get_items', static fn( $items ) => isset( $_GET['order_again'] ) ? array_filter( $items, static fn( $i ) => ! $i->get_meta( self::IN ) ) : $items );
    }

    /* ---- What a deal is ------------------------------------------------------------ */

    public static function ids() {
        $o = get_option( self::ALL );
        return is_array( $o ) && ! empty( $o['ids'] ) ? array_map( 'intval', $o['ids'] ) : array();
    }

    /** The deal of a product, or null. */
    public static function get( $p ) {
        $id = $p instanceof WC_Product ? $p->get_id() : (int) $p;
        if ( ! $id || ! in_array( $id, self::ids(), true ) ) {
            return null;
        }
        $d = get_post_meta( $id, self::META, true );
        return is_array( $d ) && ! empty( $d['items'] ) ? $d + array( 'from' => '', 'until' => '', 'occasion' => '', 'show' => true ) : null;
    }

    private static function plain( $s ) {
        return html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
    }

    /** Parts whose colour or size the customer chooses. */
    private static function choices( $p ) {
        $d = self::get( $p );
        foreach ( $d ? $d['items'] : array() as $i ) {
            $x = wc_get_product( $i[0] );
            if ( $x && $x->is_type( 'variable' ) ) {
                return true;
            }
        }
        return false;
    }

    /** Variations of a product that can be bought now. */
    private static function options( $x, $n = 1 ) {
        $out = array();
        foreach ( $x->get_children() as $id ) {
            $v = wc_get_product( $id );
            if ( $v && 'publish' === $v->get_status() && ! in_array( '', array_map( 'strval', $v->get_attributes() ), true ) && self::left( $v ) >= $n ) {
                $out[ $id ] = $v;
            }
        }
        return $out;
    }

    private static function words( $v ) {
        return self::plain( wc_get_formatted_variation( $v, true, false ) );
    }

    /** Pieces that can be had of one product. */
    private static function left( $x ) {
        if ( ! $x || ! in_array( $x->get_status(), array( 'publish', 'private' ), true ) && ! $x->is_type( 'variation' ) || ! $x->is_in_stock() ) {
            return 0;
        }
        if ( ! $x->managing_stock() || $x->backorders_allowed() ) {
            return PHP_INT_MAX;
        }
        return max( 0, (int) $x->get_stock_quantity() );
    }

    /** How many whole deals the stock allows. A choice counts with its best option. */
    public static function possible( array $d ) {
        $need = array();
        $most = PHP_INT_MAX;
        foreach ( $d['items'] as $i ) {
            $x = wc_get_product( $i[0] );
            if ( ! $x || 'trash' === $x->get_status() ) {
                return 0;
            }
            if ( $x->is_type( 'variable' ) ) {
                $best = array_map( array( __CLASS__, 'left' ), self::options( $x ) );
                $most = min( $most, $best ? intdiv( max( $best ), $i[1] ) : 0 );
                continue;
            }
            $key          = $x->get_stock_managed_by_id();
            $need[ $key ] = array( $x, ( $need[ $key ][1] ?? 0 ) + $i[1] );
        }
        foreach ( $need as $n ) {
            $most = min( $most, intdiv( self::left( $n[0] ), $n[1] ) );
        }
        return $most;
    }

    /** What the products cost when they are bought one by one today. */
    public static function sum( array $items ) {
        $sum = 0;
        foreach ( $items as $i ) {
            $x    = wc_get_product( $i[0] );
            $sum += $x ? (float) ( $x->is_type( 'variable' ) ? $x->get_variation_price( 'min' ) : $x->get_price() ) * $i[1] : 0;
        }
        return $sum;
    }

    private static function opened( array $d ) {
        $now = time();
        return ( ! $d['from'] || $d['from'] <= $now ) && ( ! $d['until'] || $d['until'] > $now );
    }

    /* ---- Can it be bought --------------------------------------------------------- */

    public static function in_stock( $in, $p ) {
        $d = $in ? self::get( $p ) : null;
        return $d ? self::possible( $d ) > 0 : $in;
    }

    public static function purchasable( $can, $p ) {
        $d = $can ? self::get( $p ) : null;
        return $d ? self::opened( $d ) : $can;
    }

    public static function most( $args, $p ) {
        $d = $p ? self::get( $p ) : null;
        $n = $d ? self::possible( $d ) : PHP_INT_MAX;
        if ( PHP_INT_MAX !== $n ) {
            $max               = (int) ( $args['max_value'] ?? 0 );
            $args['max_value'] = max( 1, $max > 0 ? min( $max, $n ) : $n );
        }
        return $args;
    }

    public static function api_most( $max, $p ) {
        return (int) ( self::most( array( 'max_value' => $max ), $p )['max_value'] ?? $max );
    }

    /* ---- The cart ------------------------------------------------------------------ */

    /** What one line of the cart takes: list of array( product, pieces ). Null: a choice is missing or gone. */
    private static function parts( array $d, array $picks, $quantity ) {
        $out = array();
        foreach ( $d['items'] as $k => $i ) {
            $x = wc_get_product( $i[0] );
            if ( $x && $x->is_type( 'variable' ) ) {
                $v = wc_get_product( absint( $picks[ $k ] ?? 0 ) );
                $x = $v && $v->is_type( 'variation' ) && $v->get_parent_id() === $x->get_id() && 'publish' === $v->get_status() ? $v : null;
            }
            if ( ! $x ) {
                return null;
            }
            $out[] = array( $x, $i[1] * $quantity );
        }
        return $out;
    }

    /**
     * Counts the whole cart together: a shirt in a deal and the same shirt alone share one stock.
     *
     * @param array $extra One line more: array( deal product, picks, quantity ).
     * @param array $other Quantities that are about to change, by cart key.
     */
    private static function problem( array $extra = array(), array $other = array() ) {
        $need  = array();
        $deals = 0;
        $take  = static function ( $x, $n, $from ) use ( &$need ) {
            $key                = $x->get_stock_managed_by_id();
            $need[ $key ]['x']  = $x;
            $need[ $key ]['n']  = ( $need[ $key ]['n'] ?? 0 ) + $n;
            $need[ $key ]['in'] = $from ?: ( $need[ $key ]['in'] ?? '' );
        };
        $deal = static function ( $p, $picks, $n ) use ( $take, &$deals ) {
            $d = self::get( $p );
            $deals++;
            $parts = self::parts( $d, $picks, $n );
            if ( null === $parts ) {
                /* translators: %s: name of a deal */
                return sprintf( __( 'Choose colour or size for everything in "%s".', 'ai-site-importer' ), self::plain( $p->get_name() ) );
            }
            foreach ( $parts as $one ) {
                $take( $one[0], $one[1], self::plain( $p->get_name() ) );
            }
            return '';
        };
        foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $key => $line ) {
            $n = $other[ $key ] ?? $line['quantity'];
            if ( self::get( $line['data'] ) ) {
                $say = $deal( $line['data'], $line['smwp_picks'] ?? array(), $n );
                if ( $say ) {
                    return $say;
                }
            } else {
                $take( $line['data'], $n, '' );
            }
        }
        if ( $extra ) {
            $say = $deal( ...$extra );
            if ( $say ) {
                return $say;
            }
        }
        if ( ! $deals ) {
            return '';
        }
        $mine = WC()->session ? (int) ( WC()->session->get( 'order_awaiting_payment' ) ?: WC()->session->get( 'store_api_draft_order', 0 ) ) : 0;
        foreach ( $need as $r ) {
            if ( '' === $r['in'] ) {
                continue; // Not in a deal: WooCommerce checks it.
            }
            $left = self::left( $r['x'] );
            if ( $left < PHP_INT_MAX && $r['x']->managing_stock() ) {
                $left = max( 0, $left - (int) wc_get_held_stock_quantity( $r['x'], $mine ) );
            }
            if ( $left < $r['n'] ) {
                $name = self::plain( $r['x']->get_name() );
                return $left < 1
                    /* translators: 1: product 2: deal */
                    ? sprintf( __( '"%1$s" is sold out, so "%2$s" cannot be ordered now.', 'ai-site-importer' ), $name, $r['in'] )
                    /* translators: 1: product 2: deal 3: number */
                    : sprintf( __( 'There are only %3$d pieces of "%1$s" left. Please order fewer of "%2$s".', 'ai-site-importer' ), $name, $r['in'], $left );
            }
        }
        return '';
    }

    private static function picks() {
        $in = isset( $_REQUEST['smwp_pick'] ) && is_array( $_REQUEST['smwp_pick'] ) ? $_REQUEST['smwp_pick'] : array(); // phpcs:ignore WordPress.Security
        return array_map( 'absint', array_filter( $in, 'is_scalar' ) );
    }

    public static function adding( $ok, $id, $n, $variation = 0, $attrs = array(), $data = array() ) {
        if ( ! empty( $data['smwp_part'] ) ) {
            return false; // Ordered again: it comes with its deal.
        }
        $p = $ok ? wc_get_product( $id ) : null;
        if ( ! $p || ! self::get( $p ) ) {
            return $ok;
        }
        $say = self::problem( array( $p, $data['smwp_picks'] ?? self::picks(), $n ) );
        if ( $say ) {
            wc_add_notice( esc_html( $say ), 'error' );
            return false;
        }
        return $ok;
    }

    public static function api_adding( $p, $request ) {
        if ( self::get( $p ) ) {
            $say = self::problem( array( $p, self::picks(), max( 1, (int) $request['quantity'] ) ) );
            if ( $say ) {
                throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'smwp_deal', $say, 400 );
            }
        }
    }

    public static function data( $data, $id ) {
        $d = isset( $data['smwp_picks'] ) ? null : self::get( $id );
        if ( $d ) {
            $data['smwp_picks'] = array_intersect_key( self::picks(), $d['items'] );
        }
        return $data;
    }

    public static function told( $list, $line ) {
        $d  = self::get( $line['data'] );
        $in = array();
        foreach ( $d ? (array) self::parts( $d, $line['smwp_picks'] ?? array(), 1 ) : array() as $one ) {
            $in[] = $one[1] . ' × ' . self::label( $one[0] );
        }
        if ( $in ) {
            $list[] = array( 'key' => __( 'Inside', 'ai-site-importer' ), 'value' => implode( ', ', $in ) );
        }
        return $list;
    }

    private static function label( $x ) {
        return self::plain( $x->is_type( 'variation' ) ? wc_get_product( $x->get_parent_id() )->get_name() . ' (' . self::words( $x ) . ')' : $x->get_name() );
    }

    public static function changing( $ok, $key, $line, $n ) {
        $say = $ok ? self::problem( array(), array( $key => $n ) ) : '';
        if ( $say ) {
            wc_add_notice( esc_html( $say ), 'error' );
            return false;
        }
        return $ok;
    }

    public static function check() {
        $say = self::problem();
        if ( $say && ! wc_has_notice( esc_html( $say ), 'error' ) ) {
            wc_add_notice( esc_html( $say ), 'error' );
        }
    }

    public static function api_errors( $errors ) {
        $say = self::problem();
        if ( $say ) {
            $errors->add( 'smwp_deal', $say );
        }
    }

    /* ---- The order ------------------------------------------------------------------ */

    public static function line( $item, $key, $values ) {
        if ( self::get( $values['data'] ?? 0 ) ) {
            $item->update_meta_data( self::PICK, $values['smwp_picks'] ?? array() );
        }
    }

    /** Writes the products inside into the order. Once: a second call finds them and does nothing. */
    public static function open( $o ) {
        if ( ! $o instanceof WC_Order || $o->get_data_store()->get_stock_reduced( $o->get_id() ) ) {
            return;
        }
        $have = array();
        $todo = array();
        foreach ( $o->get_items() as $id => $i ) {
            $in = (int) $i->get_meta( self::IN );
            if ( $in ) {
                $have[ $in ] = true;
            } elseif ( self::get( $i->get_product_id() ) ) {
                $todo[ $id ] = $i;
            }
        }
        $new = false;
        foreach ( array_diff_key( $todo, $have ) as $id => $i ) {
            foreach ( (array) self::parts( self::get( $i->get_product_id() ), (array) $i->get_meta( self::PICK ), $i->get_quantity() ) as $one ) {
                $line = $o->get_item( $o->add_product( $one[0], $one[1], array( 'subtotal' => 0, 'total' => 0 ) ), false );
                if ( $line ) {
                    $line->update_meta_data( self::IN, $id );
                    $line->save();
                    $new = true;
                }
            }
        }
        if ( $new ) {
            $o->save();
        }
    }

    public static function again( $data, $item ) {
        if ( $item->get_meta( self::IN ) ) {
            $data['smwp_part'] = 1;
        } elseif ( $item->get_meta( self::PICK ) ) {
            $data['smwp_picks'] = (array) $item->get_meta( self::PICK );
        }
        return $data;
    }

    /** Lines of deals whose products stand in the order themselves. */
    public static function holders( $o ) {
        $out = array();
        foreach ( $o->get_items() as $i ) {
            $in = (int) $i->get_meta( self::IN );
            if ( $in ) {
                $out[ $in ] = true;
            }
        }
        return $out;
    }

    /** Pieces to pack. */
    public static function pieces( $o ) {
        return array_sum( array_map( static fn( $i ) => $i->get_quantity(), array_diff_key( $o->get_items(), self::holders( $o ) ) ) );
    }

    /* ---- What the customer sees ------------------------------------------------------ */

    public static function inside() {
        global $product;
        $d = $product instanceof WC_Product ? self::get( $product ) : null;
        if ( ! $d ) {
            return;
        }
        echo '<div class="smx-inside"><strong>' . esc_html__( 'In this deal', 'ai-site-importer' ) . '</strong><ul>';
        foreach ( $d['items'] as $k => $i ) {
            $x = wc_get_product( $i[0] );
            if ( ! $x ) {
                continue;
            }
            echo '<li>' . $x->get_image( 'thumbnail', array( 'alt' => '' ) ) . '<span><b>' . (int) $i[1] . ' × ' . esc_html( $x->is_type( 'variation' ) ? self::label( $x ) : self::plain( $x->get_name() ) ) . '</b>'; // phpcs:ignore WordPress.Security.EscapeOutput
            if ( $x->is_type( 'variable' ) ) {
                echo '<select name="smwp_pick[' . (int) $k . ']" required aria-label="' . esc_attr( sprintf( /* translators: %s: product */ __( 'Choose: %s', 'ai-site-importer' ), self::plain( $x->get_name() ) ) ) . '"><option value="">' . esc_html__( 'Choose…', 'ai-site-importer' ) . '</option>';
                foreach ( self::options( $x, $i[1] ) as $id => $v ) {
                    echo '<option value="' . (int) $id . '">' . esc_html( self::words( $v ) ) . '</option>';
                }
                echo '</select>';
            }
            echo '</span></li>';
        }
        echo '</ul></div>';
    }

    /** The section with deals. */
    public static function render( array $o, $editing ) {
        $out  = '';
        $term = preg_match( '/^product_cat:([\w%-]+)$/', $o['term'] ?? '', $m ) ? $m[1] : '';
        $max  = min( 24, max( 1, (int) ( $o['count'] ?? 0 ) ?: 6 ) );
        foreach ( self::ids() ? wc_get_products( array( 'include' => self::ids(), 'limit' => $max, 'status' => 'publish', 'visibility' => 'catalog', 'orderby' => 'date', 'order' => 'DESC' ) + ( $term ? array( 'category' => array( $term ) ) : array() ) ) : array() as $p ) {
            $d = self::get( $p );
            if ( ! $d ) {
                continue;
            }
            $url  = esc_url( get_permalink( $p->get_id() ) );
            $pics = '';
            $list = '';
            foreach ( $d['items'] as $n => $i ) {
                $x = wc_get_product( $i[0] );
                if ( ! $x ) {
                    continue;
                }
                if ( $n < 4 ) {
                    $pics .= $x->get_image( 'woocommerce_thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) );
                }
                $list .= $n < 5 ? '<li>' . (int) $i[1] . ' × ' . esc_html( $x->is_type( 'variation' ) ? self::label( $x ) : self::plain( $x->get_name() ) ) . '</li>' : '';
            }
            $own  = $p->get_image_id() && empty( $d['autopic'] );
            $save = (float) $p->get_regular_price() - (float) $p->get_price();
            $rest = count( $d['items'] ) - 5;
            $out .= '<article class="smx-deal"><a class="smx-deal__pics' . ( $own ? ' is-one' : ' n' . min( 4, count( $d['items'] ) ) ) . '" href="' . $url . '" tabindex="-1" aria-hidden="true">' . ( $own ? $p->get_image( 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) ) : $pics ) . '</a><div class="smx-deal__body"><h3><a href="' . $url . '">' . esc_html( self::plain( $p->get_name() ) ) . '</a></h3><ul>' . $list
                /* translators: %d: number of products */
                . ( $rest > 0 ? '<li>' . esc_html( sprintf( __( 'and %d more', 'ai-site-importer' ), $rest ) ) . '</li>' : '' ) . '</ul><div class="smx-price">' . wp_kses_post( AI_Site_Importer_Store_Product::card_price( $p ) ) . '</div>'
                /* translators: %s: amount of money */
                . ( $save > 0 ? '<span class="smx-deal__save">' . esc_html( sprintf( __( 'You save %s', 'ai-site-importer' ), AI_Site_Importer_Store_Product::money( $save ) ) ) . '</span>' : '' )
                . AI_Site_Importer_Store::until( (int) $d['until'] ) . AI_Site_Importer_Loop::cart_button( $p ) . '</div></article>';
        }
        if ( '' === $out ) {
            return $editing ? '<p class="smx-placeholder">' . esc_html__( 'Your package deals appear here. Make one under Products, Make a deal.', 'ai-site-importer' ) . '</p>' : '';
        }
        return '<div class="smx-deals">' . $out . '</div>';
    }

    /* ---- Keeping it right by itself --------------------------------------------------- */

    private static $again = array();
    private static $own   = false;

    /** A product changed its price: the crossed-out price of its deals follows. */
    public static function touched( $id ) {
        if ( self::$own || ! self::ids() ) {
            return;
        }
        $d = self::get( (int) $id );
        if ( $d ) {
            // Shown, hidden or given a price somewhere else: the deal remembers the first two and keeps its price.
            $on = 'publish' === get_post_status( $id );
            if ( $on || self::opened( $d ) ) {
                $d['show'] = $on;
                update_post_meta( $id, self::META, $d );
            }
            self::put( (int) $id, $d );
            return;
        }
        if ( ! self::$again ) {
            add_action( 'shutdown', static function () {
                foreach ( self::ids() as $deal ) {
                    $d = self::get( $deal );
                    foreach ( $d ? $d['items'] : array() as $i ) {
                        if ( isset( self::$again[ $i[0] ] ) ) {
                            self::put( $deal, $d );
                            break;
                        }
                    }
                }
            }, 1 );
        }
        self::$again[ (int) $id ] = true;
        self::$again[ (int) wp_get_post_parent_id( $id ) ] = true;
    }

    /** Writes price, days and visibility into the product. */
    private static function put( $id, array $d ) {
        $p = wc_get_product( $id );
        if ( ! $p || 'trash' === $p->get_status() ) {
            return;
        }
        $sum  = round( self::sum( $d['items'] ), wc_get_price_decimals() );
        $low  = (float) $d['price'] < $sum;
        $show = ! empty( $d['show'] ) && self::opened( $d );
        $was  = array( $p->get_regular_price( 'edit' ), $p->get_sale_price( 'edit' ), $p->get_status( 'edit' ), $p->get_date_on_sale_to( 'edit' ) ? $p->get_date_on_sale_to( 'edit' )->getTimestamp() : 0 );
        $p->set_regular_price( $low ? $sum : $d['price'] );
        $p->set_sale_price( $low ? $d['price'] : '' );
        $p->set_date_on_sale_from( '' );
        $p->set_date_on_sale_to( $low && $d['until'] ? $d['until'] : '' );
        $p->set_status( $show ? 'publish' : 'draft' );
        if ( $was != array( $p->get_regular_price( 'edit' ), $p->get_sale_price( 'edit' ), $p->get_status( 'edit' ), $low ? (int) $d['until'] : 0 ) ) { // phpcs:ignore Universal.Operators.StrictComparisons
            self::$own = true;
            $p->save();
            self::$own = false;
            wc_delete_product_transients( $id );
            AI_Site_Importer_Cache::later();
        }
    }

    /** Starts and ends deals on their day. Costs one comparison on every other page. */
    public static function clock() {
        $o = get_option( self::ALL );
        if ( ! is_array( $o ) || empty( $o['next'] ) || $o['next'] > time() ) {
            return;
        }
        self::note( $o['ids'] ); // First: a second visitor in the same moment does not start it again.
        foreach ( self::ids() as $id ) {
            $d = self::get( $id );
            $d && self::put( $id, $d );
        }
    }

    /** Remembers which products are deals, and the next moment something changes. */
    private static function note( array $ids ) {
        $next = 0;
        $keep = array();
        foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
            $d = 'product' === get_post_type( $id ) ? get_post_meta( $id, self::META, true ) : null;
            if ( ! is_array( $d ) ) {
                continue;
            }
            $keep[] = $id;
            foreach ( array( $d['from'] ?? 0, $d['until'] ?? 0 ) as $t ) {
                $next = $t && $t > time() && ( ! $next || $t < $next ) ? (int) $t : $next;
            }
        }
        update_option( self::ALL, array( 'ids' => $keep, 'next' => $next ) );
    }

    /* ---- The owner ------------------------------------------------------------------- */

    private static function day( $v, $end ) {
        if ( ! preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $v ) ) {
            return '';
        }
        $d = date_create( $v . ( $end ? ' 23:59:59' : ' 00:00:00' ), wp_timezone() );
        return $d ? $d->getTimestamp() : '';
    }

    /** One product for the form. */
    private static function thing( $x ) {
        $top  = $x->is_type( 'variation' ) ? wc_get_product( $x->get_parent_id() ) : $x;
        $vars = array();
        foreach ( $top->is_type( 'variable' ) ? $top->get_children() : array() as $id ) {
            $v = wc_get_product( $id );
            if ( $v && 'publish' === $v->get_status() ) {
                $vars[] = array( $id, self::words( $v ), (float) $v->get_price() );
            }
        }
        return array( 'id' => $x->get_id(), 'top' => $top->get_id(), 'name' => self::plain( $top->get_name() ), 'img' => (string) wp_get_attachment_image_url( $x->get_image_id() ?: $top->get_image_id(), 'thumbnail' ), 'price' => (float) ( $top->is_type( 'variable' ) ? $top->get_variation_price( 'min' ) : $top->get_price() ), 'vars' => $vars );
    }

    private static function read( $id ) {
        $d = self::get( $id );
        $p = wc_get_product( $id );
        if ( ! $d || ! $p ) {
            throw new Exception( esc_html__( 'This deal was not found.', 'ai-site-importer' ) );
        }
        $items = array();
        foreach ( $d['items'] as $i ) {
            $x = wc_get_product( $i[0] );
            if ( $x ) {
                $items[] = self::thing( $x ) + array( 'n' => $i[1] );
            }
        }
        $pic = empty( $d['autopic'] ) ? $p->get_image_id() : 0;
        return array( 'id' => $id, 'name' => self::plain( $p->get_name() ), 'items' => $items, 'price' => $d['price'], 'from' => $d['from'] ? wp_date( 'Y-m-d', $d['from'] ) : '', 'until' => $d['until'] ? wp_date( 'Y-m-d', $d['until'] ) : '', 'occasion' => $d['occasion'], 'show' => ! empty( $d['show'] ), 'stock' => $p->get_manage_stock( 'edit' ) ? (int) $p->get_stock_quantity( 'edit' ) : '', 'short' => $p->get_short_description( 'edit' ), 'pic' => (int) $pic, 'img' => $pic ? (string) wp_get_attachment_image_url( $pic, 'medium' ) : '', 'url' => get_permalink( $id ) );
    }

    /** Under the name in the list of products. */
    public static function says( $p ) {
        $d = self::get( $p );
        if ( ! $d ) {
            return '';
        }
        $n   = array_sum( array_column( $d['items'], 1 ) );
        $day = static fn( $t ) => wp_date( get_option( 'date_format' ), $t );
        /* translators: %d: number of pieces */
        $say = array( sprintf( _n( 'Deal, %d piece', 'Deal, %d pieces', $n, 'ai-site-importer' ), $n ) );
        if ( $d['from'] && $d['from'] > time() ) {
            /* translators: %s: date */
            $say[] = sprintf( __( 'starts %s', 'ai-site-importer' ), $day( $d['from'] ) );
        } elseif ( $d['until'] ) {
            /* translators: %s: date */
            $say[] = sprintf( $d['until'] > time() ? __( 'until %s', 'ai-site-importer' ) : __( 'ended %s', 'ai-site-importer' ), $day( $d['until'] ) );
        }
        return implode( ', ', $say );
    }

    /** How many can be sold now, for the list of products. */
    public static function stock( $p ) {
        $n   = self::possible( self::get( $p ) );
        $own = $p->get_manage_stock( 'edit' ) ? max( 0, (int) $p->get_stock_quantity( 'edit' ) ) : PHP_INT_MAX;
        return PHP_INT_MAX === min( $n, $own ) ? 'in' : min( $n, $own );
    }

    /** A copied deal waits, without days, until it is looked at. */
    public static function copied( $id ) {
        $d = get_post_meta( $id, self::META, true );
        if ( is_array( $d ) ) {
            update_post_meta( $id, self::META, array( 'show' => false, 'from' => '', 'until' => '' ) + $d );
            self::note( array_merge( self::ids(), array( $id ) ) );
            self::put( $id, self::get( $id ) );
        }
    }

    private static function save( array $in ) {
        $id   = absint( $in['id'] ?? 0 );
        $name = sanitize_text_field( $in['name'] ?? '' );
        if ( $id && ( ! self::get( $id ) || ! current_user_can( 'edit_post', $id ) ) || ! $id && ! current_user_can( 'publish_products' ) ) {
            throw new Exception( esc_html__( 'You cannot edit this product.', 'ai-site-importer' ) );
        }
        if ( '' === $name ) {
            throw new Exception( esc_html__( 'Give the deal a name.', 'ai-site-importer' ) );
        }
        $items = array();
        foreach ( array_slice( is_array( $in['items'] ?? null ) ? $in['items'] : array(), 0, 20 ) as $i ) {
            $x = wc_get_product( absint( $i[0] ?? 0 ) );
            if ( ! $x || self::get( $x ) || ! $x->is_type( array( 'simple', 'variable', 'variation' ) ) ) {
                throw new Exception( esc_html__( 'One of these products cannot be part of a deal.', 'ai-site-importer' ) );
            }
            $items[] = array( $x->get_id(), min( 99, max( 1, absint( $i[1] ?? 1 ) ) ) );
        }
        if ( ! $items || 1 === count( $items ) && 2 > $items[0][1] ) {
            throw new Exception( esc_html__( 'A deal needs at least two pieces.', 'ai-site-importer' ) );
        }
        $price = AI_Site_Importer_Bulk::money( $in['price'] ?? '' );
        if ( ! $price || 0 >= (float) $price ) {
            throw new Exception( esc_html__( 'Write the price of the deal.', 'ai-site-importer' ) );
        }
        $from  = self::day( $in['from'] ?? '', false );
        $until = self::day( $in['until'] ?? '', true );
        if ( $from && $until && $until < $from ) {
            throw new Exception( esc_html__( 'The last day is before the first day.', 'ai-site-importer' ) );
        }
        $p = $id ? wc_get_product( $id ) : new WC_Product_Simple();
        $p->set_name( $name );
        $p->set_short_description( wp_kses_post( $in['short'] ?? '' ) );
        $stock = trim( (string) ( $in['stock'] ?? '' ) );
        AI_Site_Importer_Products::put_stock( $p, is_numeric( $stock ) ? $stock : '', $in['seen'] ?? null );
        // Everything inside weighs together; where one weight is unknown nothing is claimed.
        $weight = 0;
        $pics   = array();
        foreach ( $items as $i ) {
            $x      = wc_get_product( $i[0] );
            $first  = $x->is_type( 'variable' ) && ! $x->get_weight() ? wc_get_product( current( $x->get_children() ) ) : $x;
            $kg     = $first ? (float) $first->get_weight() : 0;
            $weight = $kg && null !== $weight ? $weight + $kg * $i[1] : null;
            $pics[] = (int) $x->get_image_id();
        }
        $p->set_weight( $weight ? $weight : '' );
        $pic  = absint( $in['pic'] ?? 0 );
        $pic  = $pic && wp_attachment_is_image( $pic ) ? $pic : 0;
        $pics = array_values( array_unique( array_filter( $pics ) ) );
        $p->set_image_id( $pic ?: ( $pics[0] ?? '' ) );
        $p->set_gallery_image_ids( $pic ? array_diff( $pics, array( $pic ) ) : array_slice( $pics, 1 ) );
        // Each occasion is a category, so it has its own page.
        $occasion = sanitize_text_field( $in['occasion'] ?? '' );
        $top      = self::term( __( 'Package deals', 'ai-site-importer' ), 0 );
        $p->set_category_ids( array_filter( array( $top, '' !== $occasion && $top ? self::term( $occasion, $top ) : 0 ) ) );
        $d = array( 'items' => $items, 'price' => $price, 'from' => $from, 'until' => $until, 'occasion' => $occasion, 'show' => ! empty( $in['show'] ) && current_user_can( 'publish_products' ), 'autopic' => ! $pic );
        $p->update_meta_data( self::META, $d );
        if ( ! $id ) {
            $p->set_status( 'draft' );
        }
        self::$own = true;
        $id        = $p->save();
        self::$own = false;
        self::note( array_merge( self::ids(), array( $id ) ) );
        self::put( $id, $d );
        AI_Site_Importer_Cache::later();
        return $id;
    }

    private static function term( $name, $parent ) {
        $t = term_exists( $name, 'product_cat', $parent );
        $t = $t ?: ( current_user_can( 'edit_product_terms' ) ? wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) ) : 0 );
        return is_array( $t ) ? (int) $t['term_id'] : 0;
    }

    /** Occasions for the section of a page. */
    public static function terms() {
        $top = term_exists( __( 'Package deals', 'ai-site-importer' ), 'product_cat', 0 );
        $all = is_array( $top ) ? get_terms( array( 'taxonomy' => 'product_cat', 'parent' => (int) $top['term_id'], 'hide_empty' => false ) ) : array();
        return array_map( static fn( $t ) => array( 'product_cat:' . $t->slug, self::plain( $t->name ) ), is_array( $all ) ? $all : array() );
    }

    /** Names of occasions used before, with the address of their page. */
    private static function occasions() {
        $top = term_exists( __( 'Package deals', 'ai-site-importer' ), 'product_cat', 0 );
        $out = array();
        foreach ( is_array( $top ) ? get_terms( array( 'taxonomy' => 'product_cat', 'parent' => (int) $top['term_id'], 'hide_empty' => false ) ) : array() as $t ) {
            $out[] = array( self::plain( $t->name ), (string) get_term_link( $t ) );
        }
        return array( 'all' => is_array( $top ) ? (string) get_term_link( (int) $top['term_id'], 'product_cat' ) : '', 'list' => $out );
    }

    public static function ajax() {
        check_ajax_referer( 'smwp_products', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $id = absint( $_POST['id'] ?? 0 );
        try {
            switch ( sanitize_key( $_POST['do'] ?? '' ) ) {
                case 'thing':
                    $x = wc_get_product( $id );
                    if ( ! $x || ! current_user_can( 'edit_post', $id ) || self::get( $x ) || ! $x->is_type( array( 'simple', 'variable' ) ) || $x->is_type( 'variable' ) && ! self::options( $x, 0 ) ) {
                        throw new Exception( esc_html__( 'One of these products cannot be part of a deal.', 'ai-site-importer' ) );
                    }
                    wp_send_json_success( self::thing( $x ) );
                    // no break
                case 'get':
                    if ( ! current_user_can( 'edit_post', $id ) ) {
                        break;
                    }
                    wp_send_json_success( self::read( $id ) );
                    // no break
                case 'save':
                    $d  = json_decode( (string) wp_unslash( $_POST['data'] ?? '' ), true );
                    $id = self::save( is_array( $d ) ? $d : array() );
                    wp_send_json_success( array( 'id' => $id, 'url' => get_permalink( $id ), 'occasions' => self::occasions() ) );
            }
        } catch ( Exception $e ) {
            wp_send_json_error( array( 'message' => wp_strip_all_tags( $e->getMessage() ) ) );
        }
        wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
    }

    public static function script() {
        wp_enqueue_script( 'smwp-deals', AI_SITE_IMPORTER_URL . 'assets/js/deals.js', array( 'smwp-products' ), AI_SITE_IMPORTER_VERSION, true );
        wp_localize_script( 'smwp-deals', 'smwpDealsData', array(
            'occasions' => self::occasions(), 'ideas' => array( __( 'Ramadan deals', 'ai-site-importer' ), __( 'Eid deals', 'ai-site-importer' ), __( 'Family packages', 'ai-site-importer' ), __( 'Winter deals', 'ai-site-importer' ), __( 'Wedding packages', 'ai-site-importer' ) ),
            'text' => array(
                'make' => __( 'Make a deal', 'ai-site-importer' ), 'title' => __( 'Package deal', 'ai-site-importer' ), 'how' => __( 'Several products for one price. The old price is worked out from the products and crossed out by itself.', 'ai-site-importer' ), 'inside' => __( 'What is in it?', 'ai-site-importer' ), 'find' => __( 'Search a product to put in', 'ai-site-importer' ), 'n' => __( 'Pieces', 'ai-site-importer' ), 'free' => __( 'The customer chooses', 'ai-site-importer' ), 'out' => __( 'Take out', 'ai-site-importer' ), 'nothing' => __( 'No product found.', 'ai-site-importer' ),
                'name' => __( 'Name of the deal', 'ai-site-importer' ), 'nameph' => __( 'For example: Eid family pack', 'ai-site-importer' ), 'occasion' => __( 'Occasion (optional)', 'ai-site-importer' ), 'occasionhint' => __( 'Deals of one occasion get their own page.', 'ai-site-importer' ), 'page' => __( 'Open this page', 'ai-site-importer' ),
                'pricet' => __( 'Price', 'ai-site-importer' ), 'single' => __( 'Bought one by one', 'ai-site-importer' ), 'price' => __( 'Price of the deal', 'ai-site-importer' ), /* translators: 1: amount 2: percent */ 'saves' => __( 'The customer saves %1$s (%2$d%%)', 'ai-site-importer' ), 'nosave' => __( 'This is not cheaper than buying one by one, so no old price is shown.', 'ai-site-importer' ), /* translators: %d: percent */ 'off' => __( '%d%% off', 'ai-site-importer' ),
                'when' => __( 'When?', 'ai-site-importer' ), 'from' => __( 'First day (optional)', 'ai-site-importer' ), 'until' => __( 'Last day (optional)', 'ai-site-importer' ), 'whenhint' => __( 'It appears and disappears by itself. With a last day customers see a countdown.', 'ai-site-importer' ), 'stock' => __( 'How many deals at most', 'ai-site-importer' ), 'stockhint' => __( 'Empty: as many as the products allow. The pieces are taken from the stock of the products.', 'ai-site-importer' ), 'nolimit' => __( 'No limit', 'ai-site-importer' ),
                'more' => __( 'Picture and text', 'ai-site-importer' ), 'pic' => __( 'Own picture', 'ai-site-importer' ), 'pichint' => __( 'Without one, the pictures of the products are shown together.', 'ai-site-importer' ), 'nopic' => __( 'Take the picture out', 'ai-site-importer' ), 'short' => __( 'One or two sentences (optional)', 'ai-site-importer' ), 'show' => __( 'Show in the shop', 'ai-site-importer' ), 'save' => __( 'Save the deal', 'ai-site-importer' ), 'close' => __( 'Close', 'ai-site-importer' ), 'saved' => __( 'The deal is saved.', 'ai-site-importer' ), 'view' => __( 'View', 'ai-site-importer' ), 'tab' => __( 'Deals', 'ai-site-importer' ), 'section' => __( 'To show deals on your home page: Edit home page, Sections, "Store: package deals", Add.', 'ai-site-importer' ),
            ),
        ) );
    }
}
