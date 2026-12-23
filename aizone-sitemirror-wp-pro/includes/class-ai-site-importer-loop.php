<?php
/**
 * Loop Grid widget (v12.0.0): a card for every post, page, product or custom
 * post type entry that matches. Stored as settings only; the cards are built
 * on each page view, so new content appears by itself.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Loop {

    const SHOW  = array( 'image', 'title', 'date', 'price', 'excerpt', 'button', 'sale', 'cart' );
    const ORDER = array(
        'date'   => array( 'date', 'DESC' ),
        'oldest' => array( 'date', 'ASC' ),
        'title'  => array( 'title', 'ASC' ),
        'menu'   => array( 'menu_order', 'ASC' ),
        'random' => array( 'rand', 'DESC' ),
        // Products only.
        'popular' => array( 'total_sales', 'DESC' ),
        'cheap'   => array( '_price', 'ASC' ),
        'dear'    => array( '_price', 'DESC' ),
    );
    const ATTR  = '(?:\s+[^\s"\'<>/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?)*';

    public static function register() {
        add_action( 'wp_ajax_smwp_loop_preview', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_preview' ), 'wp_ajax_smwp_loop_preview' ) );
    }

    private static function allowed_type( $type ) {
        return 'attachment' !== $type && post_type_exists( $type ) && is_post_type_viewable( $type );
    }

    /** Turn the section's data attributes into safe, bounded settings. */
    public static function settings( array $raw ) {
        $type = sanitize_key( $raw['post'] ?? 'post' );
        $show = array_values( array_intersect( self::SHOW, explode( ',', (string) ( $raw['show'] ?? 'image,title,excerpt' ) ) ) );
        $fields = array();
        foreach ( explode( ',', (string) ( $raw['fields'] ?? '' ) ) as $key ) {
            $key = trim( $key );
            // Underscore and protected keys are private to WordPress and plugins.
            if ( '' !== $key && '_' !== $key[0] && preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $key ) && ! is_protected_meta( $key, 'post' ) ) {
                $fields[] = $key;
            }
        }
        $term = array();
        if ( in_array( $raw['term'] ?? '', array( 'only:sale', 'only:featured' ), true ) && 'product' === $type ) {
            $term = explode( ':', $raw['term'] );
        } elseif ( preg_match( '/^([a-z0-9_\-]+):([^:,]+)$/i', (string) ( $raw['term'] ?? '' ), $m ) && taxonomy_exists( $m[1] ) && is_taxonomy_viewable( $m[1] ) ) {
            $term = array( $m[1], sanitize_title( $m[2] ) );
        }
        return array(
            'post'   => self::allowed_type( $type ) ? $type : 'post',
            'count'  => min( 48, max( 1, (int) ( $raw['count'] ?? 6 ) ) ),
            'order'  => isset( self::ORDER[ $raw['order'] ?? '' ] ) ? $raw['order'] : 'date',
            'term'   => $term,
            'show'   => $show,
            'fields' => array_slice( $fields, 0, 6 ),
            'button' => sanitize_text_field( $raw['button'] ?? 'Read more' ),
        );
    }

    /** The cards that go inside <div class="smx-loop">. */
    public static function render( array $raw ) {
        $s     = self::settings( $raw );
        $query = array(
            'post_type'           => $s['post'],
            'post_status'         => 'publish',
            'has_password'        => false,
            'posts_per_page'      => $s['count'],
            'orderby'             => self::ORDER[ $s['order'] ][0],
            'order'               => self::ORDER[ $s['order'] ][1],
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
        );
        if ( in_array( $s['order'], array( 'popular', 'cheap', 'dear' ), true ) ) {
            $query['orderby']  = 'product' === $s['post'] ? 'meta_value_num' : 'date';
            $query['meta_key'] = 'product' === $s['post'] ? self::ORDER[ $s['order'] ][0] : '';
        }
        $tax = array();
        if ( $s['term'] && 'only' === $s['term'][0] ) {
            if ( 'featured' === $s['term'][1] ) {
                $tax[] = array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => 'featured' );
            } else {
                $query['post__in'] = function_exists( 'wc_get_product_ids_on_sale' ) ? array_merge( array( 0 ), wc_get_product_ids_on_sale() ) : array( 0 );
            }
        } elseif ( $s['term'] ) {
            $tax[] = array( 'taxonomy' => $s['term'][0], 'field' => 'slug', 'terms' => $s['term'][1] );
        }
        if ( 'product' === $s['post'] && taxonomy_exists( 'product_visibility' ) ) {
            $tax[] = array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => 'exclude-from-catalog', 'operator' => 'NOT IN' );
        }
        if ( $tax ) {
            $query['tax_query'] = $tax;
        }
        $posts = get_posts( $query + array( 'suppress_filters' => false ) );
        if ( ! $posts ) {
            return '<p>No items found.</p>';
        }
        if ( 'product' === $s['post'] && AI_Site_Importer_Shop::on() ) {
            AI_Site_Importer_Store_Product::warm( wp_list_pluck( $posts, 'ID' ) );
        }
        if ( in_array( 'image', $s['show'], true ) ) {
            // All thumbnails in one query instead of two per card.
            $thumbs = array_filter( array_map( 'get_post_thumbnail_id', $posts ) );
            if ( $thumbs ) {
                _prime_post_caches( $thumbs, false, true );
            }
        }
        $out = '';
        foreach ( $posts as $p ) {
            $out .= self::card( $p, $s );
        }
        return $out;
    }

    public static function card( WP_Post $p, array $s ) {
        $url   = esc_url( get_permalink( $p ) );
        $title = get_the_title( $p );
        $media = '';
        $body  = '';
        $cart  = '';
        $item  = 'product' === $p->post_type && function_exists( 'wc_get_product' ) ? wc_get_product( $p->ID ) : null;
        $store = $item && AI_Site_Importer_Shop::on() && AI_Site_Importer_Shop::$hearts;
        foreach ( $s['show'] as $part ) {
            if ( 'sale' === $part ) {
                $media .= $item && $item->is_on_sale() ? '<span class="smx-sale">' . esc_html( AI_Site_Importer_Shop::on() && AI_Site_Importer_Store::off( $item ) ? '-' . AI_Site_Importer_Store::off( $item ) . '%' : __( 'Sale', 'ai-site-importer' ) ) . '</span>' : '';
                continue;
            }
            if ( 'cart' === $part ) {
                $cart = $item ? self::cart_button( $item ) : '';
                continue;
            }
            if ( 'image' === $part && has_post_thumbnail( $p ) ) {
                $media .= '<a class="smx-media" href="' . $url . '" tabindex="-1" aria-hidden="true"' . ( $store && $item->get_gallery_image_ids() ? ' data-second="' . esc_url( (string) wp_get_attachment_image_url( $item->get_gallery_image_ids()[0], 'medium_large' ) ) . '"' : '' ) . '>'
                    . get_the_post_thumbnail( $p, 'medium_large', array( 'loading' => 'lazy', 'decoding' => 'async' ) ) . '</a>';
            } elseif ( 'image' === $part && $store ) {
                $media .= '<a class="smx-media is-bare" href="' . $url . '" tabindex="-1" aria-hidden="true"></a>';
            } elseif ( 'title' === $part ) {
                $body .= '<h3><a href="' . $url . '">' . esc_html( $title ) . '</a></h3>';
            } elseif ( 'date' === $part ) {
                $body .= '<time datetime="' . esc_attr( get_the_date( 'c', $p ) ) . '">' . esc_html( get_the_date( '', $p ) ) . '</time>';
            } elseif ( 'price' === $part && $item ) {
                $body .= ( $store && $item->get_review_count() ? '<div class="smx-rated">' . AI_Site_Importer_Store_Product::stars( $item->get_average_rating() ) . '<small>(' . (int) $item->get_review_count() . ')</small></div>' : '' )
                    . '<div class="smx-price">' . wp_kses_post( $store ? AI_Site_Importer_Store_Product::card_price( $item ) : $item->get_price_html() ) . '</div>' . ( $store ? AI_Site_Importer_Store_Product::dots( $item ) : '' );
            } elseif ( 'excerpt' === $part ) {
                // Built by hand: get_the_excerpt() would run the_content again.
                $text = '' !== $p->post_excerpt ? $p->post_excerpt : excerpt_remove_blocks( strip_shortcodes( $p->post_content ) );
                // A space before block tags, so words from separate blocks do not run together.
                $text = preg_replace( '~<(?=/?(?:address|article|br|button|div|figcaption|h[1-6]|li|p|section|td|th)\b)~i', ' <', $text );
                $text = wp_trim_words( $text, 22 );
                if ( '' !== $text ) {
                    $body .= '<p>' . esc_html( $text ) . '</p>';
                }
            }
        }
        foreach ( $s['fields'] as $key ) {
            $value = get_post_meta( $p->ID, $key, true );
            if ( is_scalar( $value ) && '' !== (string) $value ) {
                $body .= '<p class="smx-field" data-field="' . esc_attr( $key ) . '">' . esc_html( (string) $value ) . '</p>';
            }
        }
        if ( in_array( 'button', $s['show'], true ) && '' !== $s['button'] ) {
            $body .= '<a class="smx-more" href="' . $url . '" aria-label="' . esc_attr( $s['button'] . ': ' . $title ) . '">' . esc_html( $s['button'] ) . '</a>';
        }
        /** Add something of your own to each card, or change it. */
        $body = (string) apply_filters( 'smwp_loop_card', $body . $cart, $p, $s );
        $media .= $item && AI_Site_Importer_Shop::$hearts ? AI_Site_Importer_Store::heart( $item ) : '';
        return '<article>' . $media . '<div class="smx-body">' . $body . '</div></article>';
    }

    /** WooCommerce's own button: "Add to cart", "Choose options" or "Read more", whichever is right. */
    public static function cart_button( $item ) {
        $keep               = $GLOBALS['product'] ?? null;
        $GLOBALS['product'] = $item;
        ob_start();
        woocommerce_template_loop_add_to_cart();
        $html               = trim( (string) ob_get_clean() );
        $GLOBALS['product'] = $keep;
        return '' === $html ? '' : '<div class="smx-cart">' . $html . '</div>';
    }

    /** Fill every Loop Grid section in a page body. */
    public static function fill( $body ) {
        // Only a section that is itself a Loop Grid may start a match, and the
        // match never runs past its end, so other sections are left alone.
        $pattern = '~(<section\b(?=' . self::ATTR . '?\s+data-smx="loop")' . self::ATTR . '\s*>)((?:(?!</section>).)*?<div\b[^>]*\bclass="[^"]*\bsmx-loop\b[^"]*"[^>]*>).*?</div>\s*</section>~is';
        $out     = preg_replace_callback(
            $pattern,
            static function ( $m ) {
                $raw = array();
                preg_match_all( '~\sdata-(post|count|order|term|show|fields|button)="([^"]*)"~', $m[1], $attrs, PREG_SET_ORDER );
                foreach ( $attrs as $a ) {
                    $raw[ $a[1] ] = html_entity_decode( $a[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                }
                return $m[1] . $m[2] . AI_Site_Importer_Trouble::shown( static fn() => self::render( $raw ), 'products and lists' ) . '</div></section>';
            },
            $body
        );
        return null === $out ? $body : $out;
    }

    /** Post types and their categories, for the editor's drop-downs. */
    public static function editor_data() {
        $types = array();
        foreach ( get_post_types( array(), 'objects' ) as $type ) {
            if ( ! self::allowed_type( $type->name ) ) {
                continue;
            }
            $terms = array();
            foreach ( get_object_taxonomies( $type->name, 'objects' ) as $tax ) {
                if ( ! is_taxonomy_viewable( $tax ) || 'post_format' === $tax->name ) {
                    continue;
                }
                $found = get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 100 ) );
                foreach ( is_wp_error( $found ) ? array() : $found as $term ) {
                    $terms[] = array( 'value' => $tax->name . ':' . $term->slug, 'label' => $tax->labels->singular_name . ': ' . html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) );
                }
            }
            if ( 'product' === $type->name && AI_Site_Importer_Shop::on() ) {
                array_unshift( $terms, array( 'value' => 'only:sale', 'label' => __( 'Only products on sale', 'ai-site-importer' ) ), array( 'value' => 'only:featured', 'label' => __( 'Only featured products', 'ai-site-importer' ) ) );
            }
            $types[] = array( 'name' => $type->name, 'label' => $type->labels->name, 'terms' => $terms );
        }
        return $types;
    }

    public static function ajax_preview() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( AI_Site_Importer_Shop::on() ) {
            WC()->frontend_includes();
        }
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
        }
        $raw = isset( $_POST['settings'] ) ? json_decode( wp_unslash( $_POST['settings'] ), true ) : array();
        $raw = array_filter( is_array( $raw ) ? $raw : array(), 'is_scalar' );
        wp_send_json_success( array( 'html' => self::render( $raw ) ) );
    }
}
