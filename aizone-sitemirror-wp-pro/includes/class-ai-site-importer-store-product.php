<?php
/**
 * v15.9.0: what makes a product page complete.
 *
 * Choices as buttons with pictures and prices, highlights, specifications,
 * reviews with a summary, "buy it together" and sharing. Everything is read
 * from the WooCommerce product; highlights and specifications are two plain
 * text fields of it (_smwp_highlights and _smwp_specs).
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Store_Product {

    const HIGHLIGHTS = '_smwp_highlights';
    const SPECS      = '_smwp_specs';

    public static function register() {
        add_filter( 'woocommerce_dropdown_variation_attribute_options_html', array( __CLASS__, 'picks' ), 20, 2 );
        add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation' ), 20, 3 );
    }

    public static function parts() {
        return array(
            'highlights' => array( __( 'Product highlights', 'ai-site-importer' ), '' ),
            'specs'      => array( __( 'Specifications table', 'ai-site-importer' ), '' ),
            'desc'       => array( __( 'Full description', 'ai-site-importer' ), '' ),
            'reviews'    => array( __( 'Reviews with a summary', 'ai-site-importer' ), '' ),
            'together'   => array( __( 'Buy it together', 'ai-site-importer' ), '' ),
            'share'      => array( __( 'Share button', 'ai-site-importer' ), '' ),
        );
    }

    /* ---- Choices ----------------------------------------------------------- */

    public static function money( $n ) {
        return trim( html_entity_decode( wp_strip_all_tags( wc_price( (float) $n ) ), ENT_QUOTES, 'UTF-8' ) );
    }

    /** Extra facts the buttons need: the price as text and the discount. */
    public static function variation( $data, $product, $v ) {
        if ( AI_Site_Importer_Shop::$hearts ) {
            $data['smx_price'] = self::money( wc_get_price_to_display( $v ) );
            $data['smx_off']   = AI_Site_Importer_Store::off( $v );
        }
        return $data;
    }

    /** Colour of an attribute value, when one was chosen for it. */
    public static function dot( $term ) {
        return $term instanceof WP_Term ? (string) sanitize_hex_color( (string) get_term_meta( $term->term_id, 'smwp_colour', true ) ) : '';
    }

    private static $warm = array();

    /** Everything the cards of these products need, in a few questions to the database instead of several per variant. */
    public static function warm( array $ids ) {
        global $wpdb;
        $ids = array_diff( array_filter( array_map( 'absint', $ids ) ), array_keys( self::$warm ) );
        if ( ! $ids ) {
            return;
        }
        self::$warm += array_fill_keys( $ids, true );
        _prime_post_caches( $ids, true, true );
        $kids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product_variation' AND post_parent IN (" . implode( ',', $ids ) . ')' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
        if ( $kids ) {
            _prime_post_caches( $kids, false, true );
        }
        $pics = array();
        foreach ( array_merge( $ids, $kids ) as $id ) {
            $pics[] = (int) get_post_meta( $id, '_thumbnail_id', true );
            $pics[] = (int) strtok( (string) get_post_meta( $id, '_product_image_gallery', true ), ',' );
        }
        $pics = array_unique( array_filter( $pics ) );
        if ( $pics ) {
            _prime_post_caches( $pics, false, true );
        }
    }

    /** value => attachment id, from the pictures of the variants, if the pictures differ by this attribute. */
    public static function pictures( $product, $attribute ) {
        $key  = sanitize_title( $attribute );
        $pics = array();
        self::warm( array( $product->get_id() ) );
        // Read from the meta itself: a whole product object for every variant is far too much for a row of cards.
        foreach ( $product->get_children() as $id ) {
            $image = (int) get_post_meta( $id, '_thumbnail_id', true );
            $value = $image ? (string) get_post_meta( $id, 'attribute_' . $key, true ) : '';
            if ( '' !== $value ) {
                $pics[ $value ][ $image ] = 1;
            }
        }
        $first = array();
        foreach ( $pics as $value => $ids ) {
            if ( 1 < count( $ids ) ) {
                return array();
            }
            $first[ $value ] = array_key_first( $ids );
        }
        return 1 < count( array_unique( $first ) ) ? $first : array();
    }

    /** Buttons beside WooCommerce's own list. The list stays in the form and does the work. */
    public static function picks( $html, $args ) {
        $p = $args['product'] ?? null;
        if ( ! AI_Site_Importer_Shop::$hearts || ! $p instanceof WC_Product || empty( $args['attribute'] ) ) {
            return $html;
        }
        $name    = $args['attribute'];
        $options = $args['options'] ?: ( $p->get_variation_attributes()[ $name ] ?? array() );
        if ( ! $options ) {
            return $html;
        }
        $items = array();
        if ( taxonomy_exists( $name ) ) {
            foreach ( wc_get_product_terms( $p->get_id(), $name, array( 'fields' => 'all' ) ) as $t ) {
                if ( in_array( $t->slug, $options, true ) ) {
                    $items[] = array( $t->slug, $t->name, self::dot( $t ) );
                }
            }
        } else {
            foreach ( $options as $o ) {
                $items[] = array( $o, $o, '' );
            }
        }
        $pics = self::pictures( $p, $name );
        $on   = $args['selected'] ?: $p->get_variation_default_attribute( $name );
        $out  = '';
        foreach ( $items as $i ) {
            $face = isset( $pics[ $i[0] ] ) ? wp_get_attachment_image( $pics[ $i[0] ], 'thumbnail', false, array( 'alt' => '' ) ) : ( $i[2] ? '<i style="background:' . $i[2] . '"></i>' : '' );
            $out .= '<button type="button" data-v="' . esc_attr( $i[0] ) . '" aria-pressed="' . ( $on === $i[0] ? 'true' : 'false' ) . '" class="' . ( isset( $pics[ $i[0] ] ) ? 'has-pic' : ( $i[2] ? 'has-dot' : '' ) ) . '">' . $face . '<span><b>' . esc_html( $i[1] ) . '</b><small></small></span></button>';
        }
        return '<div class="smx-picks">' . $html . '<div class="smx-pick" role="group" aria-label="' . esc_attr( wc_attribute_label( $name, $p ) ) . '">' . $out . '</div></div>';
    }

    /** Price on a card: one price, or "From" the lowest. */
    public static function card_price( $p ) {
        if ( ! $p->is_type( 'variable' ) || $p->get_variation_price( 'min' ) === $p->get_variation_price( 'max' ) ) {
            return $p->get_price_html();
        }
        $now = (float) $p->get_variation_price( 'min', true );
        $was = (float) $p->get_variation_regular_price( 'min', true );
        /* translators: %s: price */
        return sprintf( '<small class="smx-from">%s</small> ', esc_html__( 'From', 'ai-site-importer' ) ) . ( $was > $now ? '<del>' . wc_price( $was ) . '</del> <ins>' . wc_price( $now ) . '</ins>' : wc_price( $now ) );
    }

    /** The colours of a product as dots on its card. */
    public static function dots( $p ) {
        if ( ! $p->is_type( 'variable' ) ) {
            return '';
        }
        foreach ( array_keys( $p->get_variation_attributes() ) as $name ) {
            if ( ! taxonomy_exists( $name ) ) {
                continue;
            }
            $pics = self::pictures( $p, $name );
            $list = array();
            foreach ( wc_get_product_terms( $p->get_id(), $name, array( 'fields' => 'all' ) ) as $t ) {
                $dot = self::dot( $t );
                if ( '' !== $dot ) {
                    $list[] = '<i style="background:' . $dot . '" title="' . esc_attr( $t->name ) . '"' . ( isset( $pics[ $t->slug ] ) ? ' data-img="' . esc_url( (string) wp_get_attachment_image_url( $pics[ $t->slug ], 'medium_large' ) ) . '"' : '' ) . '></i>';
                }
            }
            if ( 1 < count( $list ) ) {
                /* translators: %d: number of colours */
                return '<div class="smx-dots"><span class="screen-reader-text">' . esc_html( sprintf( _n( '%d colour', '%d colours', count( $list ), 'ai-site-importer' ), count( $list ) ) ) . '</span>' . implode( '', array_slice( $list, 0, 5 ) ) . ( 5 < count( $list ) ? '<small>+' . ( count( $list ) - 5 ) . '</small>' : '' ) . '</div>';
            }
        }
        return '';
    }

    /* ---- Highlights and specifications ---------------------------------------- */

    public static function lines( $text ) {
        return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $text ) ), 'strlen' ) );
    }

    /**
     * "Name: value" on each line; a line without a colon starts a new group.
     *
     * @return array list of array( group, list of array( name, value ) )
     */
    public static function specs( $p ) {
        $out = array();
        foreach ( self::lines( $p->get_meta( self::SPECS ) ) as $line ) {
            $two = preg_split( '/\s*:\s*/u', $line, 2 );
            if ( 2 > count( $two ) || '' === $two[1] ) {
                $out[] = array( rtrim( $line, ': ' ), array() );
                continue;
            }
            if ( ! $out ) {
                $out[] = array( '', array() );
            }
            $out[ count( $out ) - 1 ][1][] = $two;
        }
        $more = array();
        foreach ( $p->get_attributes() as $a ) {
            if ( $a instanceof WC_Product_Attribute && $a->get_visible() ) {
                $values = $a->is_taxonomy() ? wc_get_product_terms( $p->get_id(), $a->get_name(), array( 'fields' => 'names' ) ) : $a->get_options();
                $more[] = array( wc_attribute_label( $a->get_name(), $p ), implode( ', ', $values ) );
            }
        }
        if ( $p->has_weight() ) {
            $more[] = array( __( 'Weight', 'ai-site-importer' ), wc_format_weight( $p->get_weight() ) );
        }
        if ( $p->has_dimensions() ) {
            $more[] = array( __( 'Size', 'ai-site-importer' ), html_entity_decode( wc_format_dimensions( $p->get_dimensions( false ) ), ENT_QUOTES, 'UTF-8' ) );
        }
        if ( $more ) {
            array_unshift( $out, array( __( 'General', 'ai-site-importer' ), $more ) );
        }
        // Two groups with one name become one.
        $all = array();
        foreach ( $out as $g ) {
            if ( $g[1] ) {
                $all[ $g[0] ] = array( $g[0], array_merge( $all[ $g[0] ][1] ?? array(), $g[1] ) );
            }
        }
        return array_values( $all );
    }

    /* ---- The parts ------------------------------------------------------------ */

    public static function render( $part, $p, $editing ) {
        switch ( $part ) {
            case 'highlights':
                $out = '';
                foreach ( self::lines( $p->get_meta( self::HIGHLIGHTS ) ) as $l ) {
                    $out .= '<li>' . esc_html( $l ) . '</li>';
                }
                return '' === $out ? '' : '<ul class="smx-highlights">' . $out . '</ul>';
            case 'specs':
                $out = '';
                foreach ( self::specs( $p ) as $g ) {
                    $rows = '';
                    foreach ( $g[1] as $r ) {
                        $rows .= '<div><dt>' . esc_html( $r[0] ) . '</dt><dd>' . esc_html( $r[1] ) . '</dd></div>';
                    }
                    $out .= '<section>' . ( '' === $g[0] ? '' : '<h3>' . esc_html( $g[0] ) . '</h3>' ) . '<dl>' . $rows . '</dl></section>';
                }
                return '' === $out ? '' : '<div class="smx-specs">' . $out . '</div>';
            case 'desc':
                $text = $p->get_description();
                return '' === trim( $text ) ? '' : '<div class="smx-desc">' . wc_format_content( wp_kses_post( $text ) ) . '</div>';
            case 'reviews':
                return self::reviews( $p, $editing );
            case 'together':
                return self::together( $p );
            case 'share':
                return '<button type="button" class="smx-share" data-url="' . esc_url( get_permalink( $p->get_id() ) ) . '" data-title="' . esc_attr( $p->get_name() ) . '"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V4M8 7.5 12 4l4 3.5M5 12v7h14v-7"/></svg><span>' . esc_html__( 'Share', 'ai-site-importer' ) . '</span></button>';
        }
        return '';
    }

    public static function stars( $n ) {
        /* translators: %s: rating such as 4.5 */
        return '<span class="smx-stars" role="img" aria-label="' . esc_attr( sprintf( __( '%s out of 5 stars', 'ai-site-importer' ), number_format_i18n( $n, 1 ) ) ) . '" style="--n:' . round( 20 * (float) $n, 1 ) . '%"></span>';
    }

    /** The real numbers of this product; nothing is shown that nobody wrote. */
    private static function reviews( $p, $editing ) {
        if ( ! wc_reviews_enabled() || ! comments_open( $p->get_id() ) ) {
            return '';
        }
        $n    = (int) $p->get_review_count();
        $all  = $p->get_rating_counts();
        $sum  = array_sum( $all );
        $bars = '';
        for ( $i = 5; $i; $i-- ) {
            $c     = (int) ( $all[ $i ] ?? 0 );
            /* translators: 1: stars, 2: number of reviews */
            $bars .= '<button type="button" data-stars="' . $i . '" aria-pressed="false"' . ( $c ? '' : ' disabled' ) . ' aria-label="' . esc_attr( sprintf( __( '%1$s stars, %2$s reviews', 'ai-site-importer' ), $i . ' ★', number_format_i18n( $c ) ) ) . '"><span>' . $i . ' ★</span><i><b style="width:' . ( $sum ? round( 100 * $c / $sum ) : 0 ) . '%"></b></i><small>' . number_format_i18n( $c ) . '</small></button>';
        }
        $head = '<div class="smx-rate"><div class="smx-rate__sum"><strong>' . ( $sum ? esc_html( number_format_i18n( (float) $p->get_average_rating(), 1 ) ) : '–' ) . '</strong>' . self::stars( $p->get_average_rating() ) . '<span>' . ( $n ? esc_html( sprintf( /* translators: %s: number */ _n( '%s review', '%s reviews', $n, 'ai-site-importer' ), number_format_i18n( $n ) ) ) : esc_html__( 'No reviews yet', 'ai-site-importer' ) ) . '</span></div><div class="smx-rate__bars">' . $bars . '</div><button type="button" class="smx-rate__write" aria-expanded="false">' . esc_html__( 'Write a review', 'ai-site-importer' ) . '</button></div>';
        if ( $editing || ! is_singular( 'product' ) ) {
            return $head . '<p class="smx-placeholder">' . esc_html__( 'The reviews of your customers appear here.', 'ai-site-importer' ) . '</p>';
        }
        ob_start();
        comments_template();
        return $head . '<div class="smx-reviews">' . ob_get_clean() . '</div>';
    }

    /** The cross-sells of the product, added with one press. */
    private static function together( $p ) {
        $list = array();
        foreach ( array_slice( $p->get_cross_sell_ids(), 0, 6 ) as $id ) {
            $x = wc_get_product( $id );
            if ( $x && $x->is_type( 'simple' ) && $x->is_visible() && $x->is_purchasable() && $x->is_in_stock() && 3 > count( $list ) ) {
                $list[] = $x;
            }
        }
        if ( ! $list || ! $p->is_purchasable() || ! $p->is_in_stock() ) {
            return '';
        }
        $out = '';
        $sum = (float) wc_get_price_to_display( $p );
        foreach ( array_merge( array( $p ), $list ) as $i => $x ) {
            $price = (float) wc_get_price_to_display( $x );
            $sum  += $i ? $price : 0;
            $out  .= '<li' . ( $i ? '' : ' class="is-this"' ) . '><label><input type="checkbox" checked' . ( $i ? '' : ' disabled' ) . ' value="' . (int) $x->get_id() . '" data-price="' . esc_attr( $price ) . '"><span>' . $x->get_image( 'woocommerce_thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) ) . '</span><b>' . esc_html( $x->get_name() ) . '</b><em>' . esc_html( self::money( $price ) ) . '</em></label></li>';
        }
        return '<div class="smx-together"><ul>' . $out . '</ul><div class="smx-together__sum"><span>' . esc_html__( 'Together', 'ai-site-importer' ) . '</span><strong>' . esc_html( self::money( $sum ) ) . '</strong><button type="button" class="button">' . esc_html__( 'Add all to cart', 'ai-site-importer' ) . '</button></div></div>';
    }
}
