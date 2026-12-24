<?php
/**
 * v15.21.0: colours and sizes as buttons on the product page of any theme.
 *
 * WooCommerce shows "Choose an option" lists. Customers know round colour
 * swatches and small size boxes from every larger shop. The store designs of
 * this plugin have their own; this is for a product page made by the theme.
 * WooCommerce's lists stay in the form and do the work: without JavaScript the
 * page looks as before.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Choices {

    const OPTION = 'smwp_choices'; // 'no' = leave the theme's lists as they are.

    public static function register() {
        add_filter( 'woocommerce_dropdown_variation_attribute_options_html', array( __CLASS__, 'buttons' ), 30, 2 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'files' ), 40 );
    }

    /** Another plugin that already does this keeps the job. */
    private static function on() {
        static $on = null;
        if ( null === $on ) {
            $busy = class_exists( 'Woo_Variation_Swatches' ) || function_exists( 'woo_variation_swatches' ) || class_exists( 'TA_WC_Variation_Swatches' ) || class_exists( 'THWVSF' ) || class_exists( 'VARIATION_SWATCHES' ) || function_exists( 'th_variation_swatches' ) || defined( 'WCBOOST_VARIATION_SWATCHES_VERSION' ) || class_exists( 'CFVSW\\Plugin_Loader' );
            $on   = 'no' !== get_option( self::OPTION, 'yes' ) && (bool) apply_filters( 'ai_site_importer_choice_buttons', ! $busy );
        }
        return $on;
    }

    public static function files() {
        if ( ! is_product() || AI_Site_Importer_Shop::$hearts || ! self::on() ) {
            return;
        }
        $p = wc_get_product( get_queried_object_id() );
        if ( $p && $p->is_type( 'variable' ) ) {
            self::load();
        }
    }

    private static function load() {
        wp_enqueue_style( 'smwp-choices', AI_SITE_IMPORTER_URL . 'assets/css/choices.css', array(), AI_SITE_IMPORTER_VERSION );
        wp_enqueue_script( 'smwp-choices', AI_SITE_IMPORTER_URL . 'assets/js/choices.js', array( 'jquery', 'wc-add-to-cart-variation' ), AI_SITE_IMPORTER_VERSION, true );
    }

    /** Words that name a colour. One value may hold two of them: "Black / White". */
    private static function colours() {
        return array(
            'black' => '#16181b', 'jet' => '#16181b', 'white' => '#ffffff', 'snow' => '#fbfbfa', 'ivory' => '#fbf6e6', 'cream' => '#f6ecd5', 'off white' => '#f7f3e9', 'ecru' => '#ece3cf', 'grey' => '#8b9096', 'gray' => '#8b9096', 'light grey' => '#c9cdd1', 'light gray' => '#c9cdd1', 'dark grey' => '#4b5056', 'dark gray' => '#4b5056', 'charcoal' => '#36393f', 'graphite' => '#41444a', 'silver' => '#c4c8cd', 'space gray' => '#54575c', 'space grey' => '#54575c', 'titanium' => '#9b968e',
            'red' => '#c8202f', 'dark red' => '#8c1420', 'maroon' => '#6e1423', 'burgundy' => '#6b1a2e', 'wine' => '#701c33', 'rust' => '#a5482a', 'coral' => '#f0735e', 'orange' => '#ec7a1c', 'peach' => '#f7bd9b', 'apricot' => '#f2b07a', 'terracotta' => '#bf6448', 'pink' => '#eb8fb0', 'hot pink' => '#e2387f', 'rose' => '#d98795', 'rose gold' => '#d9a493', 'blush' => '#ecc6c1', 'fuchsia' => '#c9287d', 'magenta' => '#c2247f',
            'yellow' => '#f2c31b', 'mustard' => '#c9971f', 'gold' => '#cda349', 'golden' => '#cda349', 'lemon' => '#f3df58', 'beige' => '#d9c7a7', 'sand' => '#d6c19c', 'camel' => '#b98a55', 'tan' => '#c39b6e', 'khaki' => '#a89a6c', 'nude' => '#dcb99f', 'skin' => '#e2bd9f', 'brown' => '#6f472e', 'chocolate' => '#4a2d1f', 'coffee' => '#4f3524', 'mocha' => '#7a5744', 'taupe' => '#8d7f73', 'stone' => '#b3a999', 'walnut' => '#5d4030', 'oak' => '#b98f5e', 'bronze' => '#8d6a3f', 'copper' => '#b06a42',
            'green' => '#2c8049', 'dark green' => '#1b4d34', 'bottle green' => '#174a36', 'olive' => '#6b6b35', 'sage' => '#9caf94', 'mint' => '#a9dcc3', 'lime' => '#a4c639', 'emerald' => '#0f7a54', 'forest' => '#214d36', 'teal' => '#1b7a7a', 'turquoise' => '#36b8b4', 'aqua' => '#58c6cf', 'cyan' => '#2bb8d6',
            'blue' => '#2459b8', 'light blue' => '#9cc3e6', 'sky' => '#86bfe8', 'sky blue' => '#86bfe8', 'baby blue' => '#aecfe8', 'royal blue' => '#2447b5', 'navy' => '#1c2946', 'navy blue' => '#1c2946', 'dark blue' => '#1b2f5b', 'midnight' => '#171f33', 'denim' => '#46658c', 'indigo' => '#36388a', 'purple' => '#6b3a94', 'violet' => '#7c50b3', 'lavender' => '#b9a7da', 'lilac' => '#c3a9d3', 'plum' => '#5f2b4d', 'mauve' => '#a9849a',
        );
    }

    /** CSS background for a value, or ''. */
    public static function paint( $name ) {
        $list = self::colours();
        $one  = static function ( $w ) use ( $list ) {
            $w = trim( preg_replace( '/[^a-z ]+/', ' ', strtolower( remove_accents( $w ) ) ) );
            $w = preg_replace( '/\s+/', ' ', $w );
            if ( isset( $list[ $w ] ) ) {
                return $list[ $w ];
            }
            // "Heather grey", "Midnight blue": the last words say most.
            $parts = explode( ' ', $w );
            for ( $n = min( 2, count( $parts ) - 1 ); 0 < $n; $n-- ) {
                $tail = implode( ' ', array_slice( $parts, -$n ) );
                if ( isset( $list[ $tail ] ) ) {
                    return $list[ $tail ];
                }
            }
            return '';
        };
        $two = preg_split( '~\s*(?:/|&|\+|,| and | with )\s*~i', trim( (string) $name ), 3 );
        if ( 1 < count( $two ) ) {
            $a = $one( $two[0] );
            $b = $one( $two[1] );
            if ( $a && $b ) {
                return 'linear-gradient(135deg,' . $a . ' 50%,' . $b . ' 50%)';
            }
        }
        return $one( (string) $name );
    }

    /** Buttons beside WooCommerce's own list. */
    public static function buttons( $html, $args ) {
        $p = isset( $args['product'] ) ? $args['product'] : null;
        if ( AI_Site_Importer_Shop::$hearts || is_admin() || ! $p instanceof WC_Product || empty( $args['attribute'] ) || ! self::on() ) {
            return $html;
        }
        // Somebody else has already changed the list.
        if ( 1 !== substr_count( $html, '<select' ) || false !== stripos( $html, 'swatch' ) || false !== strpos( $html, '<button' ) ) {
            return $html;
        }
        $name    = $args['attribute'];
        $all     = $p->get_variation_attributes();
        $options = $args['options'] ? $args['options'] : ( isset( $all[ $name ] ) ? $all[ $name ] : array() );
        if ( ! $options || 60 < count( $options ) ) {
            return $html; // Sixty buttons help nobody.
        }
        $label = wc_attribute_label( $name, $p );
        $items = array();
        if ( taxonomy_exists( $name ) ) {
            foreach ( wc_get_product_terms( $p->get_id(), $name, array( 'fields' => 'all' ) ) as $t ) {
                if ( in_array( $t->slug, $options, true ) ) {
                    $items[] = array( $t->slug, $t->name, AI_Site_Importer_Store_Product::dot( $t ) );
                }
            }
        } else {
            foreach ( $options as $o ) {
                $items[] = array( $o, $o, '' );
            }
        }
        $set    = count( array_filter( array_column( $items, 2 ) ) );
        $colour = $set || preg_match( '/colou?r|shade|farbe|couleur|\brang\b|لون|رنگ|रंग/iu', $label . ' ' . $name );
        $pics   = $colour ? AI_Site_Importer_Store_Product::pictures( $p, $name ) : array();
        $chosen = $args['selected'] ? $args['selected'] : $p->get_variation_default_attribute( $name );
        $out    = '';
        foreach ( $items as $i ) {
            $face = '';
            if ( $colour ) {
                $paint = $i[2] ? $i[2] : self::paint( $i[1] );
                if ( $paint ) {
                    $face = '<i style="background:' . esc_attr( $paint ) . '"></i>';
                } elseif ( isset( $pics[ $i[0] ] ) ) {
                    $face = '<i>' . wp_get_attachment_image( $pics[ $i[0] ], 'thumbnail', false, array( 'alt' => '' ) ) . '</i>';
                }
            }
            $out .= '<button type="button" class="' . ( $face ? 'is-dot' : 'is-box' ) . '" data-v="' . esc_attr( $i[0] ) . '" data-name="' . esc_attr( $i[1] ) . '" aria-pressed="' . ( (string) $chosen === (string) $i[0] ? 'true' : 'false' ) . '"' . ( $face ? ' title="' . esc_attr( $i[1] ) . '"' : '' ) . '>' . ( $face ? $face . '<span class="screen-reader-text">' . esc_html( $i[1] ) . '</span>' : '<span>' . esc_html( $i[1] ) . '</span>' ) . '</button>';
        }
        self::load();
        return '<div class="smwp-choice">' . $html . '<div class="smwp-choice__all" role="group" aria-label="' . esc_attr( $label ) . '" hidden>' . $out . '</div></div>';
    }
}
