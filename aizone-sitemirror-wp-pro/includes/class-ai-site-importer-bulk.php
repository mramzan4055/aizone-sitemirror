<?php
/**
 * v15.16.0: many products at once: from a table, and changes to several.
 *
 * Every row is checked before anything is written, the work is done in small
 * parts, and one press takes the whole of it back.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Bulk {

    const ROWS = 1000; // Rows of one table.
    const PART = 20;   // Products in one request.

    public static function register() {
        add_action( 'wp_ajax_smwp_bulk', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_bulk' ) );
    }

    public static function ajax() {
        check_ajax_referer( 'smwp_products', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $do   = sanitize_key( $_POST['do'] ?? '' );
        $data = json_decode( (string) wp_unslash( $_POST['data'] ?? '' ), true );
        $data = is_array( $data ) ? $data : array();
        try {
            switch ( $do ) {
                case 'ids':
                    wp_send_json_success( array( 'ids' => AI_Site_Importer_Products::found() ) );
                    // no break
                case 'check':
                case 'add':
                    if ( ! current_user_can( 'publish_products' ) ) {
                        break;
                    }
                    wp_send_json_success( array( 'rows' => self::table( $data, 'add' === $do ) ) );
                    // no break
                case 'picture':
                    if ( ! current_user_can( 'upload_files' ) ) {
                        break;
                    }
                    self::fetch( absint( $data['id'] ?? 0 ), (string) ( $data['url'] ?? '' ) );
                    wp_send_json_success();
                    // no break
                case 'look':
                case 'change':
                    wp_send_json_success( array( 'rows' => self::change( $data, 'change' === $do ) ) );
                    // no break
                case 'undo':
                    wp_send_json_success( array( 'left' => self::undo() ) );
            }
        } catch ( Exception $e ) {
            wp_send_json_error( array( 'message' => wp_strip_all_tags( $e->getMessage() ) ) );
        }
        wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
    }

    /* ---- Reading what people write in tables ------------------------------------------ */

    /** "Rs. 1,299/-", "1.299,50" and "1299" are prices. Null: something is there, but it is no price. */
    public static function money( $v ) {
        $v = trim( str_replace( array( "\xC2\xA0", ' ' ), '', (string) $v ) );
        if ( '' === $v || '-' === $v ) {
            return '';
        }
        $v = preg_replace( '~/[-=]*$~', '', $v );
        $v = preg_replace( '/^[^\d-]+|[^\d]+$/u', '', $v ); // Currency words before and after.
        if ( ! preg_match( '/^\d[\d.,]*$/', $v ) ) {
            return null;
        }
        $dot   = strrpos( $v, '.' );
        $comma = strrpos( $v, ',' );
        if ( false !== $dot && false !== $comma ) {
            $end = $dot > $comma ? '.' : ',';
            $v   = str_replace( '.' === $end ? ',' : '.', '', $v );
            $v   = str_replace( ',', '.', $v );
        } elseif ( false !== $dot || false !== $comma ) {
            $mark = false !== $dot ? '.' : ',';
            $tail = strlen( $v ) - strrpos( $v, $mark ) - 1;
            // Three digits after the mark are thousands, except where money has three decimals.
            $many = 1 < substr_count( $v, $mark ) || ( 3 === $tail && ! ( '.' === $mark && 3 === wc_get_price_decimals() ) );
            $v    = str_replace( $mark, $many ? '' : '.', $v );
        }
        return is_numeric( $v ) ? (string) (float) $v : null;
    }

    /** Empty: nothing said. in, out or a number. Null: not understood. */
    public static function pieces( $v ) {
        $v = strtolower( trim( (string) $v ) );
        if ( '' === $v ) {
            return '';
        }
        if ( preg_match( '/^(yes|y|in ?stock|available|unlimited|haan|true)$/', $v ) ) {
            return 'in';
        }
        if ( preg_match( '/^(no|n|out|out ?of ?stock|sold ?out|nahi|false)$/', $v ) ) {
            return '0';
        }
        $v = preg_replace( '/[\s,]|pcs?\.?$|pieces?$/', '', $v );
        return preg_match( '/^-?\d+(\.0+)?$/', $v ) ? (string) max( 0, (int) $v ) : null;
    }

    private static function parts( $v, $by = '/\s*[,;|\n]\s*/u' ) {
        return array_values( array_unique( array_filter( array_map( 'trim', preg_split( $by, (string) $v ) ), 'strlen' ) ) );
    }

    /** "Clothes > Shirts, Sale": the ids, made when they are missing and wanted. */
    private static function cats( $text, $make ) {
        $ids = array();
        foreach ( self::parts( $text ) as $path ) {
            $parent = 0;
            foreach ( self::parts( $path, '/\s*>\s*/u' ) as $name ) {
                $name = sanitize_text_field( $name );
                $t    = term_exists( $name, 'product_cat', $parent ?: null );
                if ( ! $t && $make && current_user_can( 'edit_product_terms' ) ) {
                    $t = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
                }
                if ( ! $t || is_wp_error( $t ) ) {
                    continue 2;
                }
                $parent = (int) $t['term_id'];
            }
            if ( $parent ) {
                $ids[] = $parent;
            }
        }
        return $ids;
    }

    private static function by_name( $name ) {
        global $wpdb;
        // Titles are stored with &amp; for people who may not write HTML.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = 'product' AND post_status IN ('publish','draft','pending','private') AND post_title IN (%s,%s) ORDER BY ID LIMIT 1", $name, esc_html( $name ) ) );
    }

    /** A picture of the library with this file name. */
    private static function by_file( $file ) {
        global $wpdb;
        $file = sanitize_file_name( wp_basename( $file ) );
        $stem = preg_replace( '/\.\w{2,5}$/', '', $file );
        if ( '' === $stem ) {
            return 0;
        }
        foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s ORDER BY post_id DESC LIMIT 20", '%' . $wpdb->esc_like( $stem ) . '%' ) ) as $r ) {
            if ( 0 === strcasecmp( $stem, preg_replace( '/(-scaled)?\.\w{2,5}$/', '', wp_basename( $r->meta_value ) ) ) && wp_attachment_is_image( $r->post_id ) ) {
                return (int) $r->post_id;
            }
        }
        return 0;
    }

    /* ---- The table --------------------------------------------------------------------- */

    /**
     * @param array $data rows (field => text), show, files (name => picture id), first.
     * @param bool  $go   Write, or only say what would happen.
     */
    private static function table( array $data, $go ) {
        $rows  = array_slice( array_values( array_filter( $data['rows'] ?? array(), 'is_array' ) ), 0, $go ? self::PART : self::ROWS );
        $files = array_change_key_case( array_filter( is_array( $data['files'] ?? null ) ? $data['files'] : array(), 'is_scalar' ), CASE_LOWER );
        $seen  = array();
        $out   = array();
        if ( $go && ! empty( $data['first'] ) ) {
            self::forget();
        }
        foreach ( $rows as $i => $r ) {
            $r     = array_map( static fn( $x ) => is_scalar( $x ) ? trim( (string) $x ) : '', $r );
            $name  = sanitize_text_field( $r['name'] ?? '' );
            $sku   = sanitize_text_field( $r['sku'] ?? '' );
            $price = self::money( $r['price'] ?? '' );
            $sale  = self::money( $r['sale'] ?? '' );
            $stock = self::pieces( $r['stock'] ?? '' );
            $id    = $sku ? (int) wc_get_product_id_by_sku( $sku ) : 0;
            $id    = $id ?: ( $name ? self::by_name( $name ) : 0 );
            $p     = $id ? wc_get_product( $id ) : null;
            $why   = '';
            $key   = strtolower( $sku ?: $name );
            if ( '' === $name && ! $p ) {
                $why = __( 'The name is missing.', 'ai-site-importer' );
            } elseif ( isset( $seen[ $key ] ) ) {
                /* translators: %d: number of a row */
                $why = sprintf( __( 'The same product is already in row %d.', 'ai-site-importer' ), $seen[ $key ] );
            } elseif ( null === $price || null === $sale ) {
                /* translators: %s: what is written in the table */
                $why = sprintf( __( '"%s" is not a price.', 'ai-site-importer' ), null === $price ? $r['price'] : $r['sale'] );
            } elseif ( null === $stock ) {
                /* translators: %s: what is written in the table */
                $why = sprintf( __( '"%s" is not a number of pieces.', 'ai-site-importer' ), $r['stock'] );
            } elseif ( $p && ( $p->is_type( 'variation' ) || ! current_user_can( 'edit_post', $id ) ) ) {
                $why = $p->is_type( 'variation' ) ? __( 'This code belongs to one choice of a product. Change it in the form of that product.', 'ai-site-importer' ) : __( 'You cannot edit this product.', 'ai-site-importer' );
            } else {
                $full = '' !== $price ? $price : ( $p && ! $p->is_type( 'variable' ) ? $p->get_regular_price( 'edit' ) : '' );
                if ( '' !== $sale && '' !== $full && (float) $sale >= (float) $full ) {
                    $why = __( 'The sale price must be lower than the price.', 'ai-site-importer' );
                }
            }
            $seen[ $key ] = $seen[ $key ] ?? (int) ( $r['row'] ?? $i + 1 );
            $line         = array( 'what' => $why ? 'bad' : ( $p ? 'change' : 'new' ), 'why' => $why, 'name' => $name ?: ( $p ? html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ) : '' ), 'price' => (string) $price, 'sale' => (string) $sale, 'stock' => (string) $stock, 'have' => 0, 'far' => array(), 'lost' => array() );
            if ( ! $why ) {
                $pics = array();
                foreach ( self::parts( $r['pics'] ?? '', '/\s*[,;|\n]\s*|\s+(?=https?:)/u' ) as $x ) {
                    if ( preg_match( '#^https?://#i', $x ) ) {
                        $line['far'][] = $x;
                    } else {
                        $k   = strtolower( wp_basename( str_replace( '\\', '/', $x ) ) );
                        $pic = absint( $files[ $k ] ?? 0 ) ?: self::by_file( $k );
                        $pic ? $pics[] = $pic : $line['lost'][] = $k;
                    }
                }
                $line['have'] = count( $pics );
                if ( $go ) {
                    try {
                        $line['id'] = self::put( $p, $r, compact( 'name', 'sku', 'price', 'sale', 'stock', 'pics' ), ! empty( $data['show'] ) );
                    } catch ( Exception $e ) {
                        $line['what'] = 'bad';
                        $line['why']  = wp_strip_all_tags( $e->getMessage() );
                    }
                }
            }
            $out[] = $line;
        }
        return $out;
    }

    /** One row becomes a product, or changes one. An empty cell changes nothing. */
    private static function put( $p, array $r, array $v, $show ) {
        $weight = str_replace( ',', '.', preg_replace( '/[^\d.,]/', '', $r['weight'] ?? '' ) );
        if ( ! $p ) {
            $kinds = array();
            foreach ( array( 'colour' => __( 'Colour', 'ai-site-importer' ), 'size' => __( 'Size', 'ai-site-importer' ) ) as $slug => $label ) {
                $list = array_slice( self::parts( $r[ $slug ] ?? '', '~\s*[,;|/\n]\s*~u' ), 0, 40 );
                if ( $list ) {
                    $kinds[] = array( 'slug' => $slug, 'label' => $label, 'first' => sanitize_text_field( $list[0] ), 'values' => array_map( static fn( $x ) => array( 'name' => $x ), $list ) );
                }
            }
            $sets = $kinds ? array( array() ) : array();
            foreach ( $kinds as $k ) {
                $next = array();
                foreach ( $sets as $s ) {
                    foreach ( $k['values'] as $x ) {
                        $next[] = array_merge( $s, array( $x['name'] ) );
                    }
                }
                $sets = $next;
            }
            if ( AI_Site_Importer_Products::MAX < count( $sets ) ) {
                throw new Exception( esc_html__( 'Too many choices for one product.', 'ai-site-importer' ) );
            }
            // Without a price it cannot be bought: it waits under Hidden.
            $p = AI_Site_Importer_Products::save( array(
                'name' => $v['name'], 'sku' => $v['sku'], 'regular' => $v['price'], 'sale' => $v['sale'], 'stock' => '' === $v['stock'] || $kinds ? 'in' : $v['stock'],
                'short' => $r['short'] ?? '', 'desc' => wpautop( $r['desc'] ?? '' ), 'catids' => self::cats( $r['cat'] ?? '', true ), 'pics' => $v['pics'], 'show' => $show && '' !== $v['price'], 'kinds' => $kinds,
                'combos' => array_map( static fn( $s ) => array( 'set' => $s, 'on' => true, 'price' => $v['price'], 'sale' => $v['sale'], 'stock' => 'in' ), $sets ),
            ) );
            self::remember( $p->get_id(), null );
            if ( is_numeric( $weight ) || $kinds && is_numeric( $v['stock'] ) ) {
                is_numeric( $weight ) && $p->set_weight( $weight );
                $kinds && is_numeric( $v['stock'] ) && AI_Site_Importer_Products::put_stock( $p, $v['stock'] ); // One number for all choices together.
                $p->save();
                $kinds && WC_Product_Variable::sync( $p->get_id() );
            }
            return $p->get_id();
        }
        $was = self::now( $p );
        '' !== $v['name'] && $p->set_name( $v['name'] );
        if ( '' !== $v['sku'] ) {
            $p->set_sku( $v['sku'] );
        }
        ! empty( $r['short'] ) && $p->set_short_description( wp_kses_post( $r['short'] ) );
        ! empty( $r['desc'] ) && $p->set_description( wp_kses_post( wpautop( $r['desc'] ) ) );
        is_numeric( $weight ) && $p->set_weight( $weight );
        $cats = self::cats( $r['cat'] ?? '', true );
        $cats && $p->set_category_ids( $cats );
        if ( $v['pics'] ) {
            $p->set_image_id( $v['pics'][0] );
            $p->set_gallery_image_ids( array_slice( $v['pics'], 1 ) );
        }
        if ( '' !== $v['price'] || '' !== $v['sale'] ) {
            foreach ( self::priced( $p ) as $x ) {
                // A new price without a sale price ends the sale only where the old sale would be higher.
                $full = '' !== $v['price'] ? $v['price'] : $x->get_regular_price( 'edit' );
                $sale = '' !== $v['sale'] ? $v['sale'] : $x->get_sale_price( 'edit' );
                AI_Site_Importer_Products::put_price( $x, $full, '' === $v['sale'] && '' !== $sale && (float) $sale >= (float) $full ? '' : $sale );
                $x !== $p && $x->save();
            }
        }
        if ( '' !== $v['stock'] && ! $p->is_type( array( 'grouped', 'external' ) ) ) {
            AI_Site_Importer_Products::put_stock( $p, $v['stock'] );
        }
        $p->save();
        $p->is_type( 'variable' ) && WC_Product_Variable::sync( $p->get_id() );
        wc_delete_product_transients( $p->get_id() );
        self::remember( $p->get_id(), $was );
        return $p->get_id();
    }

    /** The items of a product that carry a price. */
    private static function priced( $p ) {
        return $p->is_type( 'variable' ) ? array_values( array_filter( array_map( 'wc_get_product', $p->get_children() ) ) ) : array( $p );
    }

    /** A picture from an address, added behind those the product has. */
    private static function fetch( $id, $url ) {
        $p = $id ? wc_get_product( $id ) : null;
        if ( ! $p || ! current_user_can( 'edit_post', $id ) || ! wp_http_validate_url( $url ) ) {
            throw new Exception( esc_html__( 'This address does not work.', 'ai-site-importer' ) );
        }
        $old = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_source_url', 'meta_value' => $url ) );
        $pic = $old ? $old[0] : 0;
        if ( ! $pic ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $tmp = download_url( $url, 25 );
            if ( is_wp_error( $tmp ) ) {
                throw new Exception( esc_html( $tmp->get_error_message() ) );
            }
            $ext = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif' )[ (string) wp_get_image_mime( $tmp ) ] ?? '';
            if ( '' === $ext ) {
                wp_delete_file( $tmp );
                throw new Exception( esc_html__( 'There is no picture at this address. A link to a page that shows the picture does not work.', 'ai-site-importer' ) );
            }
            $stem = sanitize_file_name( preg_replace( '/\.\w{2,5}$/', '', rawurldecode( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) ) );
            $pic  = media_handle_sideload( array( 'name' => ( $stem ?: 'product-' . $id ) . '.' . $ext, 'tmp_name' => $tmp ), 0, $p->get_name() );
            if ( is_wp_error( $pic ) ) {
                wp_delete_file( $tmp );
                throw new Exception( esc_html( $pic->get_error_message() ) );
            }
            update_post_meta( $pic, '_source_url', $url );
        }
        $have = array_values( array_filter( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) ) );
        if ( ! in_array( (int) $pic, array_map( 'intval', $have ), true ) ) {
            $have[] = $pic;
            $p->set_image_id( $have[0] );
            $p->set_gallery_image_ids( array_slice( $have, 1 ) );
            $p->save();
        }
    }

    /* ---- Several products --------------------------------------------------------------- */

    /** @param array $data ids, act, value, unit (percent or money), round, until, first. */
    private static function change( array $data, $go ) {
        $ids = array_slice( array_unique( array_filter( array_map( 'absint', is_array( $data['ids'] ?? null ) ? $data['ids'] : array() ) ) ), 0, $go ? self::PART : self::ROWS );
        $act = sanitize_key( $data['act'] ?? '' );
        $by  = self::money( $data['value'] ?? '' );
        if ( ! in_array( $act, array( 'up', 'down', 'sale', 'nosale', 'show', 'hide', 'cat', 'bin' ), true ) || in_array( $act, array( 'up', 'down', 'sale' ), true ) && ! ( (float) $by > 0 ) ) {
            throw new Exception( esc_html__( 'Write by how much.', 'ai-site-importer' ) );
        }
        if ( $go && ! empty( $data['first'] ) ) {
            self::forget();
        }
        $step = in_array( (int) ( $data['round'] ?? 0 ), array( 1, 10, 50, 100 ), true ) ? (int) $data['round'] : 0;
        $calc = static function ( $n, $dir ) use ( $by, $data, $step ) {
            $d = 'money' === ( $data['unit'] ?? '' ) ? (float) $by : (float) $n * (float) $by / 100;
            $n = (float) $n + $dir * $d;
            return $step ? round( $n / $step ) * $step : round( $n, wc_get_price_decimals() );
        };
        $out = array();
        foreach ( $ids as $id ) {
            $p    = wc_get_product( $id );
            $line = array( 'id' => $id, 'name' => $p ? html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ) : '#' . $id, 'why' => '', 'old' => '', 'new' => '' );
            if ( ! $p || $p->is_type( 'variation' ) || ! current_user_can( 'bin' === $act ? 'delete_post' : 'edit_post', $id ) || 'show' === $act && ! current_user_can( 'publish_products' ) ) {
                $line['why'] = __( 'You cannot edit this product.', 'ai-site-importer' );
                $out[]       = $line;
                continue;
            }
            $was = $go ? self::now( $p ) : null;
            if ( in_array( $act, array( 'up', 'down', 'sale', 'nosale' ), true ) ) {
                if ( AI_Site_Importer_Deals::get( $p ) ) {
                    $line['why'] = __( 'A package deal: change its price in the deal.', 'ai-site-importer' );
                    $out[]       = $line;
                    continue;
                }
                $new   = array();
                $cheap = 0;
                foreach ( self::priced( $p ) as $x ) {
                    $full = $x->get_regular_price( 'edit' );
                    $sale = $x->get_sale_price( 'edit' );
                    if ( '' === $full ) {
                        continue;
                    }
                    if ( 'sale' === $act ) {
                        $set = array( $full, $calc( $full, -1 ) );
                        if ( '' !== $sale && (float) $sale <= $set[1] ) {
                            $cheap++; // A sale never makes anything dearer.
                            continue;
                        }
                    } elseif ( 'nosale' === $act ) {
                        $set = array( $full, '' );
                    } else {
                        $dir = 'up' === $act ? 1 : -1;
                        $set = array( $calc( $full, $dir ), '' === $sale ? '' : $calc( $sale, $dir ) );
                    }
                    if ( $set[0] <= 0 || '' !== $set[1] && ( $set[1] <= 0 || $set[1] >= $set[0] ) ) {
                        $line['why'] = 'sale' === $act ? __( 'The sale price would not be lower than the price, or not above zero.', 'ai-site-importer' ) : __( 'The price would be zero or less, or not above the sale price.', 'ai-site-importer' );
                        break;
                    }
                    $new[] = array( $x, $set, array( $full, $sale ) );
                }
                if ( ! $line['why'] && ! $new ) {
                    $line['why'] = $cheap ? __( 'Already costs less. It stays as it is.', 'ai-site-importer' ) : __( 'It has no price.', 'ai-site-importer' );
                }
                if ( ! $line['why'] ) {
                    $say         = static fn( $k ) => array_map( static fn( $n ) => '' === $n[ $k ][1] ? (float) $n[ $k ][0] : (float) $n[ $k ][1], $new );
                    $range       = static fn( $l ) => AI_Site_Importer_Store_Product::money( min( $l ) ) . ( min( $l ) < max( $l ) ? ' – ' . AI_Site_Importer_Store_Product::money( max( $l ) ) : '' );
                    $line['old'] = wp_strip_all_tags( html_entity_decode( $range( $say( 2 ) ), ENT_QUOTES, 'UTF-8' ) );
                    $line['new'] = wp_strip_all_tags( html_entity_decode( $range( $say( 1 ) ), ENT_QUOTES, 'UTF-8' ) );
                }
                if ( $go && ! $line['why'] ) {
                    foreach ( $new as $n ) {
                        AI_Site_Importer_Products::put_price( $n[0], $n[1][0], $n[1][1], 'sale' === $act ? (string) ( $data['until'] ?? '' ) : ( 'nosale' === $act ? '' : null ) );
                        $n[0]->save();
                    }
                    $p->is_type( 'variable' ) && WC_Product_Variable::sync( $id );
                }
            } elseif ( $go ) {
                if ( 'bin' === $act ) {
                    wp_trash_post( $id );
                } elseif ( 'cat' === $act ) {
                    $cat = absint( $data['value'] ?? 0 );
                    if ( ! term_exists( $cat, 'product_cat' ) ) {
                        throw new Exception( esc_html__( 'Choose a category.', 'ai-site-importer' ) );
                    }
                    $p->set_category_ids( array_unique( array_merge( array_diff( $p->get_category_ids(), array( (int) get_option( 'default_product_cat' ) ) ), array( $cat ) ) ) );
                    $p->save();
                } else {
                    $p->set_status( 'show' === $act ? 'publish' : 'draft' );
                    $p->save();
                }
            }
            if ( $go && ! $line['why'] ) {
                wc_delete_product_transients( $id );
                self::remember( $id, $was );
            }
            $out[] = $line;
        }
        return $out;
    }

    /* ---- Taking it back ------------------------------------------------------------------ */

    private static function key() {
        return 'smwp_bulk_' . get_current_user_id();
    }

    private static function forget() {
        delete_transient( self::key() );
    }

    /** What a product is now, as far as this class changes it. */
    private static function now( $p ) {
        $prices = array();
        foreach ( self::priced( $p ) as $x ) {
            $on       = $x->get_date_on_sale_from( 'edit' );
            $to       = $x->get_date_on_sale_to( 'edit' );
            $prices[] = array( $x->get_id(), $x->get_regular_price( 'edit' ), $x->get_sale_price( 'edit' ), $on ? $on->getTimestamp() : '', $to ? $to->getTimestamp() : '' );
        }
        return array( 'name' => $p->get_name( 'edit' ), 'sku' => $p->get_sku( 'edit' ), 'short_description' => $p->get_short_description( 'edit' ), 'description' => $p->get_description( 'edit' ), 'weight' => $p->get_weight( 'edit' ), 'category_ids' => $p->get_category_ids( 'edit' ), 'image_id' => $p->get_image_id( 'edit' ), 'gallery_image_ids' => $p->get_gallery_image_ids( 'edit' ), 'status' => $p->get_status( 'edit' ), 'prices' => $prices, 'stock' => self::left( $p ) );
    }

    private static function left( $p ) {
        return true === $p->get_manage_stock( 'edit' ) ? (int) $p->get_stock_quantity( 'edit' ) : ( 'outofstock' === $p->get_stock_status( 'edit' ) ? 'out' : 'in' );
    }

    private static function remember( $id, $was ) {
        $all = get_transient( self::key() );
        $all = is_array( $all ) ? $all : array();
        if ( $was ) {
            $p            = wc_get_product( $id );
            $was['after'] = $p ? self::left( $p ) : $was['stock'];
        }
        $all[] = array( $id, $was );
        set_transient( self::key(), $all, DAY_IN_SECONDS );
    }

    /** @return int How many are left. */
    private static function undo() {
        $all = get_transient( self::key() );
        $all = is_array( $all ) ? $all : array();
        // The newest first: a product that was made and then changed ends in the bin.
        foreach ( array_reverse( array_splice( $all, -self::PART ) ) as $one ) {
            list( $id, $was ) = $one;
            if ( ! current_user_can( 'delete_post', $id ) && ! current_user_can( 'edit_post', $id ) ) {
                continue;
            }
            if ( ! $was ) {
                wp_trash_post( $id );
                continue;
            }
            if ( 'trash' === get_post_status( $id ) ) {
                wp_untrash_post( $id );
            }
            $p = wc_get_product( $id );
            if ( ! $p ) {
                continue;
            }
            foreach ( array( 'name', 'short_description', 'description', 'weight', 'category_ids', 'image_id', 'gallery_image_ids', 'status' ) as $k ) {
                $p->{"set_$k"}( $was[ $k ] );
            }
            try {
                $p->set_sku( $was['sku'] );
            } catch ( WC_Data_Exception $e ) {
                unset( $e ); // Somebody else took the code meanwhile; the product keeps its present one.
            }
            // Pieces sold since then stay sold.
            if ( $was['stock'] !== $was['after'] ) {
                AI_Site_Importer_Products::put_stock( $p, (string) ( 'out' === $was['stock'] ? '0' : $was['stock'] ), $was['after'] );
            }
            foreach ( $was['prices'] as $x ) {
                $i = $x[0] === $id ? $p : wc_get_product( $x[0] );
                if ( $i ) {
                    $i->set_regular_price( $x[1] );
                    $i->set_sale_price( $x[2] );
                    $i->set_date_on_sale_from( $x[3] );
                    $i->set_date_on_sale_to( $x[4] );
                    $i !== $p && $i->save();
                }
            }
            $p->save();
            $p->is_type( 'variable' ) && WC_Product_Variable::sync( $id );
            wc_delete_product_transients( $id );
        }
        $all ? set_transient( self::key(), $all, DAY_IN_SECONDS ) : self::forget();
        return count( $all );
    }

    /* ---- Words --------------------------------------------------------------------------- */

    public static function script() {
        wp_enqueue_script( 'smwp-bulk', AI_SITE_IMPORTER_URL . 'assets/js/bulk.js', array( 'smwp-products' ), AI_SITE_IMPORTER_VERSION, true );
        wp_localize_script( 'smwp-bulk', 'smwpBulkData', array(
            'upload' => rest_url( 'wp/v2/media' ), 'rest' => wp_create_nonce( 'wp_rest' ), 'files' => (int) current_user_can( 'upload_files' ), 'part' => 10, 'rows' => self::ROWS, 'unit' => get_option( 'woocommerce_weight_unit' ),
            'fields' => array( '' => __( 'Do not use', 'ai-site-importer' ), 'name' => __( 'Name', 'ai-site-importer' ), 'price' => __( 'Price', 'ai-site-importer' ), 'sale' => __( 'Sale price', 'ai-site-importer' ), 'stock' => __( 'How many you have', 'ai-site-importer' ), 'cat' => __( 'Category', 'ai-site-importer' ), 'sku' => __( 'Product code (SKU)', 'ai-site-importer' ), 'pics' => __( 'Pictures', 'ai-site-importer' ), 'colour' => __( 'Colours to choose from', 'ai-site-importer' ), 'size' => __( 'Sizes to choose from', 'ai-site-importer' ), 'short' => __( 'Short text', 'ai-site-importer' ), 'desc' => __( 'Description', 'ai-site-importer' ), 'weight' => __( 'Weight', 'ai-site-importer' ) ),
            'text' => array(
                'many' => __( 'Add from Excel', 'ai-site-importer' ), 'title' => __( 'Add many products', 'ai-site-importer' ), 'how' => __( 'One product on each row, with a heading above each column. Choose your Excel or CSV file, or copy the cells and paste them here.', 'ai-site-importer' ), 'pick' => __( 'Choose the file', 'ai-site-importer' ), 'sample' => __( 'Download an example table', 'ai-site-importer' ), 'paste' => __( 'Or paste the cells', 'ai-site-importer' ),
                'few' => __( 'No table found. The first row needs headings such as Name and Price.', 'ai-site-importer' ), 'old' => __( 'This kind of Excel file (.xls) cannot be read. Save it as .xlsx or CSV.', 'ai-site-importer' ), /* translators: %d: number */ 'cut' => __( 'Only the first %d rows are used. Add the others afterwards.', 'ai-site-importer' ),
                'cols' => __( 'What is in each column?', 'ai-site-importer' ), 'noname' => __( 'Say which column has the name.', 'ai-site-importer' ), 'photos' => __( 'Pictures', 'ai-site-importer' ), 'photohint' => __( 'The table names picture files. Choose all these files at once; each finds its product by its name.', 'ai-site-importer' ), 'photopick' => __( 'Choose the pictures', 'ai-site-importer' ), /* translators: 1: found 2: all */ 'photon' => __( '%1$d of %2$d pictures found', 'ai-site-importer' ),
                'show' => __( 'Show new products in the shop at once', 'ai-site-importer' ), 'new' => __( 'New', 'ai-site-importer' ), 'change' => __( 'Changes', 'ai-site-importer' ), 'bad' => __( 'Not possible', 'ai-site-importer' ), /* translators: %d: number */ 'nnew' => __( '%d new', 'ai-site-importer' ), /* translators: %d: number */ 'nchange' => __( '%d already in your shop, will be changed', 'ai-site-importer' ), /* translators: %d: number */ 'nbad' => __( '%d with a mistake, will be left out', 'ai-site-importer' ), 'row' => __( 'Row', 'ai-site-importer' ), 'noprice' => __( 'No price: stays hidden', 'ai-site-importer' ), /* translators: %s: file name */ 'lost' => __( 'Picture not found: %s', 'ai-site-importer' ),
                /* translators: %d: number of products */ 'go' => __( 'Add and change %d products', 'ai-site-importer' ), /* translators: 1: done 2: all */ 'busy' => __( '%1$d of %2$d products…', 'ai-site-importer' ), /* translators: 1: done 2: all */ 'busypic' => __( '%1$d of %2$d pictures…', 'ai-site-importer' ), 'keep' => __( 'Keep this window open.', 'ai-site-importer' ), 'done' => __( 'Done', 'ai-site-importer' ), /* translators: 1: number 2: number */ 'result' => __( '%1$d products added, %2$d changed.', 'ai-site-importer' ), 'undo' => __( 'Undo everything', 'ai-site-importer' ), 'undone' => __( 'All is as it was before.', 'ai-site-importer' ), 'stopped' => __( 'It stopped. What is done stays. Press the button again to go on; nothing is added twice.', 'ai-site-importer' ), 'finish' => __( 'Close', 'ai-site-importer' ), 'colhead' => __( 'Column', 'ai-site-importer' ), 'use' => __( 'Used as', 'ai-site-importer' ), 'example' => __( 'Example', 'ai-site-importer' ),
                'chosen' => /* translators: %d: number */ __( '%d chosen', 'ai-site-importer' ), 'all' => __( 'Choose all', 'ai-site-importer' ), /* translators: %d: number of products */ 'every' => __( 'Choose all %d', 'ai-site-importer' ), 'price' => __( 'Change prices', 'ai-site-importer' ), 'more' => __( 'More', 'ai-site-importer' ), 'showb' => __( 'Show in the shop', 'ai-site-importer' ), 'hideb' => __( 'Hide', 'ai-site-importer' ), 'catb' => __( 'Add to a category', 'ai-site-importer' ), 'binb' => __( 'Move to bin', 'ai-site-importer' ), 'choose' => __( 'Choose', 'ai-site-importer' ),
                'acts' => array( 'sale' => __( 'Start a sale', 'ai-site-importer' ), 'nosale' => __( 'End the sale', 'ai-site-importer' ), 'up' => __( 'Raise the prices', 'ai-site-importer' ), 'down' => __( 'Lower the prices', 'ai-site-importer' ) ), 'by' => __( 'By how much', 'ai-site-importer' ), 'off' => __( 'How much off', 'ai-site-importer' ), 'round' => __( 'Round', 'ai-site-importer' ), 'rounds' => array( 0 => __( 'Do not round', 'ai-site-importer' ), 1 => __( 'To 1', 'ai-site-importer' ), 10 => __( 'To 10', 'ai-site-importer' ), 50 => __( 'To 50', 'ai-site-importer' ), 100 => __( 'To 100', 'ai-site-importer' ) ), 'until' => __( 'Last day (optional)', 'ai-site-importer' ), 'was' => __( 'Now', 'ai-site-importer' ), 'will' => __( 'New', 'ai-site-importer' ), /* translators: %d: number of products */ 'apply' => __( 'Change %d products', 'ai-site-importer' ), /* translators: %d: number of products */ 'changed' => __( '%d products changed.', 'ai-site-importer' ), /* translators: %d: number */ 'skipped' => __( '%d left out.', 'ai-site-importer' ), 'close' => __( 'Close', 'ai-site-importer' ),
            ),
        ) );
    }
}
