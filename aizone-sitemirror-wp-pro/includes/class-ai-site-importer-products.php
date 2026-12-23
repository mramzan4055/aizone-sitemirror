<?php
/**
 * v15.9.0: products without the long WooCommerce form.
 *
 * One list, one form. It reads and writes ordinary WooCommerce products, so
 * everything also works in WooCommerce itself. What this screen does not know
 * (shipping, downloads, tax) is left as it is.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Products {

    const MAX = 100; // Variants of one product.

    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
        add_action( 'wp_ajax_smwp_products', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_products' ) );
    }

    public static function url( $args = array() ) {
        return add_query_arg( array( 'page' => 'ai-site-products' ) + $args, admin_url( 'admin.php' ) );
    }

    public static function menu() {
        $admin = current_user_can( 'manage_options' );
        // Shop managers do not see the SiteMirror menu; they find it under their own Products.
        $hook = add_submenu_page( $admin ? 'ai-site-importer' : 'edit.php?post_type=product', __( 'Products', 'ai-site-importer' ), $admin ? __( 'Products', 'ai-site-importer' ) : __( 'Easy list', 'ai-site-importer' ), 'edit_products', 'ai-site-products', array( __CLASS__, 'screen' ) );
        add_action( 'load-' . $hook, array( __CLASS__, 'load' ) );
    }

    public static function load() {
        add_filter( 'admin_body_class', static fn( $c ) => $c . ' sm-ui' );
        add_action( 'admin_enqueue_scripts', static function () {
            wp_enqueue_media();
            wp_enqueue_editor();
            wp_enqueue_style( 'sm-ui-css', AI_SITE_IMPORTER_URL . 'assets/css/sm-ui.css', array(), AI_SITE_IMPORTER_VERSION );
            wp_enqueue_style( 'smwp-products', AI_SITE_IMPORTER_URL . 'assets/css/products.css', array(), AI_SITE_IMPORTER_VERSION );
            wp_enqueue_script( 'smwp-products', AI_SITE_IMPORTER_URL . 'assets/js/products.js', array( 'jquery', 'wp-util', AI_Site_Importer_Trouble::script() ), AI_SITE_IMPORTER_VERSION, true );
            AI_Site_Importer_Bulk::script();
            AI_Site_Importer_Deals::script();
            wp_localize_script( 'smwp-products', 'smwpProducts', array(
                'ajax'   => admin_url( 'admin-ajax.php' ),
                'nonce'  => wp_create_nonce( 'smwp_products' ),
                'cats'   => self::cats(),
                'kinds'  => self::kinds(),
                'money'  => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
                'max'    => self::MAX,
                'open'   => isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0,
                'fresh'  => (int) isset( $_GET['new'] ),
                'pub'    => (int) current_user_can( 'publish_products' ),
                'warn'   => array( (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ), (string) get_option( 'woocommerce_stock_email_recipient', get_option( 'admin_email' ) ), current_user_can( 'manage_woocommerce' ) ),
                'most'   => AI_Site_Importer_Store_Rules::get()['most'],
                'view'   => sanitize_key( $_GET['view'] ?? '' ),
                'text'   => self::texts(),
            ) );
        } );
    }

    private static function texts() {
        return array(
            'stocktab' => __( 'Stock', 'ai-site-importer' ), 'nolimit' => __( 'No limit', 'ai-site-importer' ), 'stockhint' => __( 'Empty: no limit. 0: sold out.', 'ai-site-importer' ),
            'stockhelp' => __( 'Type how many you have. Orders take their pieces off by themselves, and the shop never sells more than this. Empty means no limit, 0 means sold out.', 'ai-site-importer' ),
            'most' => __( 'Most in one order', 'ai-site-importer' ), 'mosthint' => __( 'For example 5. Empty: no limit, or the one from Store Settings.', 'ai-site-importer' ),
            'warnme' => __( 'Email me when this many are left', 'ai-site-importer' ), 'warnto' => __( 'Goes to %s', 'ai-site-importer' ),
            'add' => __( 'Add a product', 'ai-site-importer' ), 'edit' => __( 'Edit product', 'ai-site-importer' ), 'search' => __( 'Search by name or code', 'ai-site-importer' ), 'allcats' => __( 'All categories', 'ai-site-importer' ),
            'all' => __( 'All products', 'ai-site-importer' ), 'shown' => __( 'On the site', 'ai-site-importer' ), 'hidden' => __( 'Hidden', 'ai-site-importer' ), 'out' => __( 'Sold out', 'ai-site-importer' ), 'deals' => __( 'Deals', 'ai-site-importer' ), 'low' => __( 'Running out', 'ai-site-importer' ), 'bin' => __( 'In the bin', 'ai-site-importer' ),
            'pic' => __( 'Picture', 'ai-site-importer' ), 'name' => __( 'Name', 'ai-site-importer' ), 'price' => __( 'Price', 'ai-site-importer' ), 'sale' => __( 'Sale price', 'ai-site-importer' ), 'until' => __( 'Sale until (optional)', 'ai-site-importer' ), 'untilhint' => __( 'After this day the normal price returns by itself. A countdown appears on the product.', 'ai-site-importer' ), 'stock' => __( 'Stock', 'ai-site-importer' ), 'cat' => __( 'Category', 'ai-site-importer' ),
            'in' => __( 'In stock', 'ai-site-importer' ), 'outof' => __( 'Sold out', 'ai-site-importer' ), 'count' => __( 'Count them', 'ai-site-importer' ), 'howmany' => __( 'How many you have', 'ai-site-importer' ), 'editb' => __( 'Edit', 'ai-site-importer' ), 'copy' => __( 'Copy', 'ai-site-importer' ), 'view' => __( 'View', 'ai-site-importer' ), 'remove' => __( 'Remove', 'ai-site-importer' ), 'restore' => __( 'Put back', 'ai-site-importer' ),
            'removed' => __( 'Moved to the bin.', 'ai-site-importer' ), 'undo' => __( 'Undo', 'ai-site-importer' ), 'saved' => __( 'Saved.', 'ai-site-importer' ), 'copied' => __( 'Copied. The copy is hidden until you show it.', 'ai-site-importer' ), 'failed' => __( 'It could not be saved. Check that you are still logged in and try again.', 'ai-site-importer' ), 'none' => __( 'No product found.', 'ai-site-importer' ), 'first' => __( 'Your shop is empty. Add your first product.', 'ai-site-importer' ),
            'more' => __( 'Show more', 'ai-site-importer' ), 'choices' => __( 'choices', 'ai-site-importer' ), 'change' => __( 'Change picture', 'ai-site-importer' ), 'use' => __( 'Use', 'ai-site-importer' ), 'show' => __( 'Show on the site', 'ai-site-importer' ),
            'pics' => __( 'Pictures', 'ai-site-importer' ), 'picshint' => __( 'The first one is the main picture. Drag to change the order.', 'ai-site-importer' ), 'addpics' => __( 'Add pictures', 'ai-site-importer' ), 'main' => __( 'Main', 'ai-site-importer' ), 'takeout' => __( 'Take out', 'ai-site-importer' ), 'left' => __( 'Move left', 'ai-site-importer' ), 'right' => __( 'Move right', 'ai-site-importer' ),
            'basics' => __( 'Name and price', 'ai-site-importer' ), 'code' => __( 'Product code (optional)', 'ai-site-importer' ), 'newcat' => __( 'New category', 'ai-site-importer' ), 'addcat' => __( 'Add', 'ai-site-importer' ),
            'kinds' => __( 'Choices for the customer', 'ai-site-importer' ), 'kindshint' => __( 'For example colour, size, or memory such as 6 GB + 128 GB. Each combination can have its own price, stock and picture.', 'ai-site-importer' ), 'addkind' => __( 'Add a choice', 'ai-site-importer' ), 'kindname' => __( 'What is chosen', 'ai-site-importer' ), 'own' => __( 'Something else', 'ai-site-importer' ), 'ownname' => __( 'Its name', 'ai-site-importer' ), 'value' => __( 'Type a value and press Enter', 'ai-site-importer' ), 'colour' => __( 'Colour', 'ai-site-importer' ),
            'combos' => __( 'Price of each combination', 'ai-site-importer' ), 'offer' => __( 'Sell this one', 'ai-site-importer' ), 'same' => __( 'Give all the first price', 'ai-site-importer' ), 'toomany' => __( 'That is too many combinations. Use fewer values.', 'ai-site-importer' ), 'start' => __( 'Chosen at first', 'ai-site-importer' ), 'bycolour' => __( 'The picture is shared by every combination with this value.', 'ai-site-importer' ),
            'words' => __( 'Description', 'ai-site-importer' ), 'short' => __( 'In one or two lines', 'ai-site-importer' ), 'points' => __( 'Highlights, one on each line', 'ai-site-importer' ), 'long' => __( 'Full description', 'ai-site-importer' ), 'specs' => __( 'Specifications', 'ai-site-importer' ), 'specshint' => __( 'A row with only a name on the left starts a new group.', 'ai-site-importer' ), 'spec' => __( 'Name, such as Battery', 'ai-site-importer' ), 'specv' => __( 'Value, such as 5000 mAh', 'ai-site-importer' ), 'addrow' => __( 'Add a row', 'ai-site-importer' ),
            'together' => __( 'Buy it together', 'ai-site-importer' ), 'togetherhint' => __( 'Up to three products that go well with this one.', 'ai-site-importer' ), 'find' => __( 'Search for a product', 'ai-site-importer' ),
            'save' => __( 'Save', 'ai-site-importer' ), 'savenew' => __( 'Save and add another', 'ai-site-importer' ), 'close' => __( 'Close', 'ai-site-importer' ), 'leave' => __( 'Close without saving?', 'ai-site-importer' ), 'leavetext' => __( 'Your changes to this product are lost.', 'ai-site-importer' ), 'stay' => __( 'Stay', 'ai-site-importer' ), 'leaveyes' => __( 'Close', 'ai-site-importer' ),
            'noname' => __( 'Give the product a name.', 'ai-site-importer' ), 'badsale' => __( 'The sale price must be lower than the price.', 'ai-site-importer' ), 'noprice' => __( 'Fill in a price. Without one nobody can buy it.', 'ai-site-importer' ), 'woo' => __( 'Open in WooCommerce', 'ai-site-importer' ), 'complex' => __( 'This product has settings that only WooCommerce can change. Name, pictures and texts can be changed here.', 'ai-site-importer' ), 'novalue' => __( 'Give every choice at least one value, or take it out.', 'ai-site-importer' ),
        );
    }

    private static function cats() {
        $out  = array();
        $list = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name' ) );
        $walk = static function ( $parent, $depth ) use ( &$walk, &$out, $list ) {
            foreach ( is_array( $list ) ? $list : array() as $t ) {
                if ( (int) $t->parent === $parent && 6 > $depth ) {
                    $out[] = array( $t->term_id, str_repeat( '– ', $depth ) . html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ), (int) $t->count );
                    $walk( (int) $t->term_id, $depth + 1 );
                }
            }
        };
        $walk( 0, 0 );
        return $out;
    }

    /** What can be chosen already, with the values in use. */
    private static function kinds() {
        $out = array();
        foreach ( array( 'colour' => __( 'Colour', 'ai-site-importer' ), 'size' => __( 'Size', 'ai-site-importer' ), 'memory' => __( 'Memory and storage', 'ai-site-importer' ) ) as $slug => $label ) {
            $out[ $slug ] = array( 'slug' => $slug, 'label' => $label, 'values' => array() );
        }
        foreach ( wc_get_attribute_taxonomies() as $a ) {
            $terms = get_terms( array( 'taxonomy' => wc_attribute_taxonomy_name( $a->attribute_name ), 'hide_empty' => false, 'number' => 80 ) );
            $out[ $a->attribute_name ] = array( 'slug' => $a->attribute_name, 'label' => $a->attribute_label, 'values' => array() );
            foreach ( is_array( $terms ) ? $terms : array() as $t ) {
                $out[ $a->attribute_name ]['values'][] = array( html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ), AI_Site_Importer_Store_Product::dot( $t ) );
            }
        }
        return array_values( $out );
    }

    /* ---- Reading ------------------------------------------------------------- */

    private static function pic( $id, $size = 'thumbnail' ) {
        return $id ? (string) wp_get_attachment_image_url( $id, $size ) : '';
    }

    private static function plain( $s ) {
        return html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
    }

    private static function row( $p ) {
        $vary = $p->is_type( 'variable' );
        $deal = (bool) AI_Site_Importer_Deals::get( $p ); // Its prices are read here and changed in the deal.
        return array(
            'id'    => $p->get_id(),
            'name'  => self::plain( $p->get_name() ),
            'img'   => self::pic( $p->get_image_id() ),
            'type'  => $p->get_type(),
            'n'     => $vary ? count( $p->get_children() ) : 0,
            'price' => $vary ? AI_Site_Importer_Store_Product::money( (float) $p->get_variation_price( 'min' ) ) . ( $p->get_variation_price( 'min' ) !== $p->get_variation_price( 'max' ) ? ' – ' . AI_Site_Importer_Store_Product::money( (float) $p->get_variation_price( 'max' ) ) : '' ) : ( $deal ? AI_Site_Importer_Store_Product::money( (float) $p->get_regular_price( 'edit' ) ) : $p->get_regular_price( 'edit' ) ),
            'sale'  => $vary ? '' : ( $deal && '' !== $p->get_sale_price( 'edit' ) ? AI_Site_Importer_Store_Product::money( (float) $p->get_sale_price( 'edit' ) ) : $p->get_sale_price( 'edit' ) ),
            'deal'  => AI_Site_Importer_Deals::says( $p ),
            'stock' => AI_Site_Importer_Deals::get( $p ) ? AI_Site_Importer_Deals::stock( $p ) : ( $p->get_manage_stock() ? (int) $p->get_stock_quantity() : ( $p->is_in_stock() ? 'in' : 'out' ) ),
            'cats'  => self::plain( implode( ', ', wp_get_post_terms( $p->get_id(), 'product_cat', array( 'fields' => 'names' ) ) ) ),
            'state' => $p->get_status(),
            'url'   => get_permalink( $p->get_id() ),
            'woo'   => (string) get_edit_post_link( $p->get_id(), 'raw' ),
        );
    }

    /** Products that are almost or completely sold out, for the dashboard. */
    public static function ending( $max = 5 ) {
        global $wpdb;
        $low  = max( 1, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) );
        $from = "FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID = l.product_id AND p.post_status = 'publish' LEFT JOIN {$wpdb->posts} m ON m.ID = p.post_parent WHERE ( p.post_parent = 0 OR m.post_status = 'publish' ) AND l.stock_quantity IS NOT NULL AND l.stock_quantity <= %d";
        $out  = array();
        foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_parent, l.stock_quantity AS n $from ORDER BY l.stock_quantity ASC, p.ID DESC LIMIT %d", $low, $max ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
            $p     = wc_get_product( $r->ID );
            $out[] = array( $p ? self::plain( wp_strip_all_tags( $p->get_name() ) ) : '', max( 0, (int) $r->n ), (int) $r->ID );
        }
        return array( 'n' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) $from", $low ) ), 'list' => $out ); // phpcs:ignore WordPress.DB.PreparedSQL
    }

    /** Every product of the list as it is filtered now. */
    public static function found() {
        return self::listing( true );
    }

    private static function listing( $only_ids = false ) {
        $page  = max( 1, absint( $_POST['page'] ?? 1 ) );
        $state = sanitize_key( $_POST['state'] ?? '' );
        $args  = array( 'post_type' => 'product', 'post_status' => 'bin' === $state ? 'trash' : ( 'shown' === $state ? 'publish' : ( 'hidden' === $state ? array( 'draft', 'pending', 'private' ) : array( 'publish', 'draft', 'pending', 'private', 'future' ) ) ), 'posts_per_page' => 30, 'paged' => $page, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ), 'fields' => 'ids' );
        if ( ! current_user_can( 'edit_others_products' ) ) {
            $args['author'] = get_current_user_id();
        }
        if ( ! empty( $_POST['cat'] ) ) {
            $args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'terms' => absint( $_POST['cat'] ) ) );
        }
        if ( 'deals' === $state ) {
            $args['post__in'] = array_merge( array( 0 ), AI_Site_Importer_Deals::ids() );
        } elseif ( ! empty( $_POST['shelf'] ) ) {
            $args['post__not_in'] = AI_Site_Importer_Deals::ids(); // Their pieces are counted at the products inside.
        }
        if ( 'out' === $state ) {
            $args['meta_query'] = array( array( 'key' => '_stock_status', 'value' => 'outofstock' ) );
        }
        if ( 'low' === $state ) {
            // Choices are counted one by one, so their product is looked up as well.
            global $wpdb;
            $few = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_parent FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE ( l.stock_quantity IS NOT NULL AND l.stock_quantity <= %d ) OR l.stock_status = 'outofstock'", max( 1, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) ) ) );
            $args['post__in'] = array_merge( array( 0 ), array_map( static fn( $r ) => (int) ( $r->post_parent ?: $r->ID ), $few ) );
        }
        $word = trim( sanitize_text_field( wp_unslash( $_POST['word'] ?? '' ) ) );
        if ( '' !== $word ) {
            $ids = get_posts( array( 's' => $word, 'search_columns' => array( 'post_title' ), 'posts_per_page' => 300, 'paged' => 1 ) + $args );
            $sku = get_posts( array( 'posts_per_page' => 50, 'paged' => 1, 'meta_query' => array( array( 'key' => '_sku', 'value' => $word, 'compare' => 'LIKE' ) ) ) + $args );
            $both = array_merge( array( 0 ), $ids, $sku );
            $args['post__in'] = isset( $args['post__in'] ) ? array_merge( array( 0 ), array_intersect( $args['post__in'], $both ) ) : $both; // Both searches already kept to the list above.
        }
        if ( $only_ids ) {
            return array_map( 'intval', get_posts( array( 'posts_per_page' => AI_Site_Importer_Bulk::ROWS, 'paged' => 1, 'fields' => 'ids', 'suppress_filters' => false ) + $args ) );
        }
        $q   = new WP_Query( $args );
        $out = array();
        foreach ( $q->posts as $id ) {
            $p = wc_get_product( $id );
            if ( $p ) {
                $out[] = empty( $_POST['shelf'] ) ? self::row( $p ) : self::shelf( $p );
            }
        }
        return array( 'list' => $out, 'total' => (int) $q->found_posts, 'more' => $page < $q->max_num_pages );
    }

    /** Can the form show every variant of this product? */
    private static function simple_enough( $p ) {
        if ( $p->is_type( 'simple' ) ) {
            return true;
        }
        if ( ! $p->is_type( 'variable' ) || self::MAX < count( $p->get_children() ) ) {
            return false;
        }
        foreach ( $p->get_attributes() as $a ) {
            if ( $a->get_variation() && ! $a->is_taxonomy() ) {
                return false;
            }
        }
        foreach ( $p->get_children() as $id ) {
            $v = wc_get_product( $id );
            if ( ! $v || in_array( '', array_map( 'strval', $v->get_attributes() ), true ) ) {
                return false; // "Any colour" stands for several at once.
            }
        }
        return true;
    }

    private static function read( $p ) {
        $kinds  = array();
        $combos = array();
        $ok     = self::simple_enough( $p );
        if ( $ok && $p->is_type( 'variable' ) ) {
            $names = array();
            foreach ( $p->get_attributes() as $key => $a ) {
                if ( ! $a->get_variation() ) {
                    continue;
                }
                $values = array();
                foreach ( wc_get_product_terms( $p->get_id(), $a->get_name(), array( 'fields' => 'all' ) ) as $t ) {
                    $names[ $key ][ $t->slug ] = self::plain( $t->name );
                    $values[]                  = array( 'name' => self::plain( $t->name ), 'dot' => AI_Site_Importer_Store_Product::dot( $t ), 'pic' => 0, 'img' => '', 'slug' => $t->slug );
                }
                $first   = $p->get_default_attributes()[ $key ] ?? '';
                $kinds[] = array( 'slug' => substr( $a->get_name(), 3 ), 'label' => wc_attribute_label( $a->get_name() ), 'values' => $values, 'first' => $names[ $key ][ $first ] ?? '', 'key' => $key );
            }
            foreach ( $p->get_children() as $id ) {
                $v    = wc_get_product( $id );
                $attr = $v->get_attributes();
                $set  = array();
                foreach ( $kinds as $k ) {
                    $set[] = $names[ $k['key'] ][ $attr[ $k['key'] ] ?? '' ] ?? '';
                }
                $combos[] = array( 'set' => $set, 'price' => $v->get_regular_price( 'edit' ), 'sale' => $v->get_sale_price( 'edit' ), 'stock' => true === $v->get_manage_stock( 'edit' ) ? (int) $v->get_stock_quantity( 'edit' ) : ( 'outofstock' === $v->get_stock_status( 'edit' ) ? 'out' : 'in' ), 'on' => 'publish' === $v->get_status(), 'pic' => $v->get_image_id( 'edit' ), 'img' => self::pic( $v->get_image_id( 'edit' ) ) );
            }
        }
        $specs = array();
        foreach ( AI_Site_Importer_Store_Product::lines( $p->get_meta( AI_Site_Importer_Store_Product::SPECS ) ) as $l ) {
            $specs[] = array_pad( preg_split( '/\s*:\s*/u', $l, 2 ), 2, '' );
        }
        $with = array();
        foreach ( $p->get_cross_sell_ids() as $id ) {
            $x = wc_get_product( $id );
            if ( $x ) {
                $with[] = array( 'id' => $id, 'name' => self::plain( $x->get_name() ), 'img' => self::pic( $x->get_image_id() ) );
            }
        }
        $pics = array();
        foreach ( array_filter( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) ) as $id ) {
            $pics[] = array( 'id' => (int) $id, 'img' => self::pic( $id, 'medium' ) );
        }
        return self::row( $p ) + array( 'most' => (int) $p->get_meta( AI_Site_Importer_Store_Rules::MOST ), 'ok' => $ok, 'until' => self::end_of( $p ), 'regular' => $p->is_type( 'variable' ) ? '' : $p->get_regular_price( 'edit' ), 'sku' => $p->get_sku( 'edit' ), 'catids' => $p->get_category_ids(), 'pics' => $pics, 'short' => $p->get_short_description( 'edit' ), 'desc' => $p->get_description( 'edit' ), 'points' => (string) $p->get_meta( AI_Site_Importer_Store_Product::HIGHLIGHTS ), 'specs' => $specs, 'kinds' => $kinds, 'combos' => $combos, 'with' => $with );
    }

    private static function end_of( $p ) {
        foreach ( $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p ) as $x ) {
            if ( $x->get_date_on_sale_to( 'edit' ) ) {
                return $x->get_date_on_sale_to( 'edit' )->date( 'Y-m-d' );
            }
        }
        return '';
    }

    /* ---- Writing -------------------------------------------------------------- */

    private static function price( $v ) {
        $v = wc_format_decimal( is_scalar( $v ) ? trim( (string) $v ) : '' );
        return is_numeric( $v ) && 0 <= $v ? $v : '';
    }

    /**
     * @param mixed $seen The number that was on the screen. What was sold since
     *                    then is taken off, so saving never brings sold pieces back.
     */
    public static function put_stock( $item, $v, $seen = null ) {
        // One box: empty means no limit, 0 means sold out.
        if ( '' === $v || null === $v ) {
            $v = 'in';
        }
        if ( 0 === (int) $v && is_numeric( $v ) && 'out' === $seen ) {
            return;
        }
        if ( is_numeric( $v ) ) {
            $v = max( 0, (int) $v );
            if ( true === $item->get_manage_stock( 'edit' ) && is_numeric( $seen ) ) {
                if ( $v === (int) $seen ) {
                    return;
                }
                $v = max( 0, $v + (int) $item->get_stock_quantity( 'edit' ) - (int) $seen );
            }
            if ( 'yes' !== get_option( 'woocommerce_manage_stock' ) ) {
                update_option( 'woocommerce_manage_stock', 'yes' ); // Otherwise WooCommerce ignores every number.
            }
            $item->set_manage_stock( true );
            $item->set_stock_quantity( $v );
            $item->set_stock_status( $v > 0 ? 'instock' : ( 'no' === $item->get_backorders( 'edit' ) ? 'outofstock' : 'onbackorder' ) );
        } elseif ( in_array( $v, array( 'in', 'out' ), true ) ) {
            $item->set_manage_stock( false );
            $item->set_stock_status( 'in' === $v ? 'instock' : 'outofstock' );
        }
    }

    /* ---- The stock list -------------------------------------------------------- */

    private static function left( $p ) {
        return $p->get_manage_stock( 'edit' ) ? (int) $p->get_stock_quantity( 'edit' ) : ( 'outofstock' === $p->get_stock_status( 'edit' ) ? 'out' : 'in' );
    }

    /** One product with everything in it that can be counted. */
    private static function shelf( $p ) {
        $items = array();
        if ( $p->is_type( 'variable' ) ) {
            foreach ( $p->get_children() as $id ) {
                $v = wc_get_product( $id );
                if ( $v && 'publish' === $v->get_status() ) {
                    $items[] = array( 'id' => $id, 'name' => self::plain( wp_strip_all_tags( wc_get_formatted_variation( $v, true, false ) ) ), 'img' => self::pic( $v->get_image_id() ), 'left' => self::left( $v ) );
                }
            }
        } elseif ( ! $p->is_type( array( 'grouped', 'external' ) ) ) {
            $items[] = array( 'id' => $p->get_id(), 'name' => '', 'img' => '', 'left' => self::left( $p ) );
        }
        return array( 'id' => $p->get_id(), 'name' => self::plain( $p->get_name() ), 'img' => self::pic( $p->get_image_id() ), 'shared' => $p->is_type( 'variable' ) && $p->get_manage_stock( 'edit' ) ? (int) $p->get_stock_quantity( 'edit' ) : null, 'items' => $items );
    }

    private static function change_stock( $p ) {
        self::put_stock( $p, sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['seen'] ?? '' ) ) );
        $p->save();
        $top = $p->is_type( 'variation' ) ? $p->get_parent_id() : $p->get_id();
        if ( $top !== $p->get_id() || $p->is_type( 'variable' ) ) {
            WC_Product_Variable::sync( $top );
        }
        wc_delete_product_transients( $top );
        return self::shelf( wc_get_product( $top ) );
    }

    public static function put_price( $item, $price, $sale, $until = null ) {
        $price = self::price( $price );
        $sale  = self::price( $sale );
        if ( '' !== $sale && ( '' === $price || (float) $sale >= (float) $price ) ) {
            throw new Exception( esc_html( self::texts()['badsale'] ) );
        }
        $item->set_regular_price( $price );
        $item->set_sale_price( $sale );
        if ( null !== $until ) {
            $item->set_date_on_sale_from( '' );
            $item->set_date_on_sale_to( '' !== $sale && preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $until ) ? $until . ' 23:59:59' : '' );
        }
    }

    private static function pictures( $list ) {
        return array_values( array_unique( array_filter( array_map( 'absint', is_array( $list ) ? array_filter( $list, 'is_scalar' ) : array() ), 'wp_attachment_is_image' ) ) );
    }

    private static function slug_for( $kind ) {
        $slug = sanitize_key( $kind['slug'] ?? '' );
        if ( '' !== $slug && wc_attribute_taxonomy_id_by_name( $slug ) ) {
            return $slug;
        }
        $label = sanitize_text_field( $kind['label'] ?? '' );
        foreach ( wc_get_attribute_taxonomies() as $a ) {
            if ( 0 === strcasecmp( $a->attribute_label, $label ) ) {
                return $a->attribute_name;
            }
        }
        if ( '' === $slug || ! in_array( $slug, array( 'colour', 'size', 'memory' ), true ) ) {
            $slug = substr( wc_sanitize_taxonomy_name( $label ), 0, 26 );
            // Names in other alphabets become a short code; the customer sees the name itself.
            if ( ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', $slug ) || wc_check_if_attribute_name_is_reserved( $slug ) ) {
                $slug = 'choice-' . substr( md5( $label ), 0, 8 );
            }
        }
        return '' === $label || is_wp_error( AI_Site_Importer_Store::attribute( $slug, $label ) ) ? '' : $slug;
    }

    public static function save( array $d ) {
        $id  = absint( $d['id'] ?? 0 );
        $old = $id ? wc_get_product( $id ) : null;
        if ( $id && ( ! $old || ! current_user_can( 'edit_post', $id ) ) || ! $id && ! current_user_can( 'publish_products' ) ) {
            throw new Exception( esc_html__( 'You cannot edit this product.', 'ai-site-importer' ) );
        }
        $name = sanitize_text_field( $d['name'] ?? '' );
        if ( '' === $name ) {
            throw new Exception( esc_html( self::texts()['noname'] ) );
        }
        $ok    = ! $old || self::simple_enough( $old );
        $kinds = $ok && is_array( $d['kinds'] ?? null ) ? array_slice( array_values( array_filter( $d['kinds'], 'is_array' ) ), 0, 3 ) : array();
        $terms = array();
        foreach ( $kinds as $k ) {
            $slug = self::slug_for( $k );
            if ( '' === $slug || isset( $terms[ $slug ] ) ) {
                continue;
            }
            foreach ( is_array( $k['values'] ?? null ) ? array_slice( $k['values'], 0, 40 ) : array() as $v ) {
                $text = sanitize_text_field( $v['name'] ?? '' );
                $t    = '' === $text ? null : AI_Site_Importer_Store::term( $slug, $text );
                if ( $t ) {
                    $dot = (string) sanitize_hex_color( $v['dot'] ?? '' );
                    if ( '' !== $dot && current_user_can( 'edit_product_terms' ) ) {
                        update_term_meta( $t->term_id, 'smwp_colour', $dot );
                    }
                    $terms[ $slug ][ $text ] = $t;
                }
            }
        }
        $terms = array_filter( $terms );
        $combos = array();
        if ( $terms ) {
            foreach ( is_array( $d['combos'] ?? null ) ? array_slice( $d['combos'], 0, self::MAX ) : array() as $c ) {
                $attr = array();
                $i    = 0;
                foreach ( $terms as $slug => $list ) {
                    $v = sanitize_text_field( $c['set'][ $i++ ] ?? '' );
                    if ( ! isset( $list[ $v ] ) ) {
                        continue 2;
                    }
                    $attr[ wc_attribute_taxonomy_name( $slug ) ] = $list[ $v ]->slug;
                }
                if ( ! empty( $c['on'] ) ) {
                    $probe = new WC_Product_Variation();
                    self::put_price( $probe, $c['price'] ?? '', $c['sale'] ?? '' ); // Every price is checked before anything is written.
                }
                $combos[ wp_json_encode( $attr ) ] = array( $attr, $c );
            }
            if ( ! $combos ) {
                throw new Exception( esc_html( self::texts()['novalue'] ) );
            }
        }
        if ( $ok ) {
            $class = $terms ? 'WC_Product_Variable' : 'WC_Product_Simple';
            $item  = new $class( $id );
        } else {
            $item = $old;
        }
        $sku = sanitize_text_field( $d['sku'] ?? '' );
        $item->set_name( $name );
        try {
            $item->set_sku( $sku );
        } catch ( WC_Data_Exception $e ) {
            throw new Exception( esc_html__( 'Another product already has this code.', 'ai-site-importer' ) );
        }
        $item->set_short_description( wp_kses_post( $d['short'] ?? '' ) );
        $item->set_description( current_user_can( 'unfiltered_html' ) ? (string) ( $d['desc'] ?? '' ) : wp_kses_post( $d['desc'] ?? '' ) );
        $item->set_category_ids( array_map( 'absint', is_array( $d['catids'] ?? null ) ? $d['catids'] : array() ) );
        $pics = self::pictures( $d['pics'] ?? array() );
        $item->set_image_id( $pics[0] ?? '' );
        $item->set_gallery_image_ids( array_slice( $pics, 1 ) );
        $item->set_cross_sell_ids( array_slice( array_filter( array_map( 'absint', is_array( $d['with'] ?? null ) ? $d['with'] : array() ), static fn( $x ) => $x !== $id && 'product' === get_post_type( $x ) ), 0, 6 ) );
        $item->set_status( empty( $d['show'] ) ? 'draft' : ( current_user_can( 'publish_products' ) ? 'publish' : 'pending' ) );
        $item->update_meta_data( AI_Site_Importer_Store_Product::HIGHLIGHTS, sanitize_textarea_field( $d['points'] ?? '' ) );
        $rows = array();
        foreach ( is_array( $d['specs'] ?? null ) ? array_slice( $d['specs'], 0, 200 ) : array() as $r ) {
            $a = trim( str_replace( ':', ' ', sanitize_text_field( $r[0] ?? '' ) ) );
            $b = sanitize_text_field( $r[1] ?? '' );
            if ( '' !== $a ) {
                $rows[] = '' === $b ? $a : $a . ': ' . $b;
            }
        }
        if ( isset( $d['most'] ) ) {
            absint( $d['most'] ) ? $item->update_meta_data( AI_Site_Importer_Store_Rules::MOST, absint( $d['most'] ) ) : $item->delete_meta_data( AI_Site_Importer_Store_Rules::MOST );
        }
        $item->update_meta_data( AI_Site_Importer_Store_Product::SPECS, implode( "\n", $rows ) );
        if ( $ok ) {
            // Attributes that are only information stay as they are.
            $keep = array_filter( $old ? $old->get_attributes() : array(), static fn( $a ) => ! $a->get_variation() && ! isset( $terms[ substr( $a->get_name(), 3 ) ] ) );
            $item->set_attributes( array_merge( AI_Site_Importer_Store::attributes( array_map( 'array_values', $terms ), array_keys( $terms ) ), array_values( $keep ) ) );
            $first = array();
            foreach ( array_keys( $terms ) as $i => $slug ) {
                $f = sanitize_text_field( $kinds[ $i ]['first'] ?? '' );
                if ( isset( $terms[ $slug ][ $f ] ) ) {
                    $first[ wc_attribute_taxonomy_name( $slug ) ] = $terms[ $slug ][ $f ]->slug;
                }
            }
            $item->set_default_attributes( count( $first ) === count( $terms ) ? $first : array() );
            if ( ! $terms ) {
                self::put_price( $item, $d['regular'] ?? '', $d['sale'] ?? '', $d['until'] ?? '' );
                self::put_stock( $item, $d['stock'] ?? 'in', $d['seen'] ?? null );
            }
        }
        $id = $item->save();
        if ( $ok ) {
            $have = array();
            foreach ( $old && $old->is_type( 'variable' ) ? $old->get_children() : array() as $vid ) {
                $v = wc_get_product( $vid );
                if ( $v ) {
                    $a = array();
                    foreach ( array_keys( $terms ) as $slug ) {
                        $a[ wc_attribute_taxonomy_name( $slug ) ] = (string) ( $v->get_attributes()[ wc_attribute_taxonomy_name( $slug ) ] ?? '' );
                    }
                    $have[ wp_json_encode( $a ) ][] = $vid;
                }
            }
            $n = 0;
            foreach ( $combos as $key => $two ) {
                $v = new WC_Product_Variation( isset( $have[ $key ] ) ? array_shift( $have[ $key ] ) : 0 );
                $c = $two[1];
                $v->set_parent_id( $id );
                $v->set_attributes( $two[0] );
                $v->set_status( empty( $c['on'] ) ? 'private' : 'publish' );
                if ( ! empty( $c['on'] ) ) {
                    self::put_price( $v, $c['price'] ?? '', $c['sale'] ?? '', $d['until'] ?? '' );
                }
                self::put_stock( $v, $c['stock'] ?? 'in', $c['seen'] ?? null );
                $face = absint( $c['pic'] ?? 0 );
                $v->set_image_id( $face && wp_attachment_is_image( $face ) ? $face : 0 );
                $v->set_menu_order( $n++ );
                $v->save();
            }
            foreach ( array_merge( array(), ...array_values( $have ) ) as $vid ) {
                $v = wc_get_product( $vid );
                if ( $v ) {
                    $v->delete( true );
                }
            }
            if ( $terms ) {
                WC_Product_Variable::sync( $id );
            }
        }
        wc_delete_product_transients( $id );
        return wc_get_product( $id );
    }

    public static function ajax() {
        check_ajax_referer( 'smwp_products', 'nonce' );
        if ( ! current_user_can( 'edit_products' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $do = sanitize_key( $_POST['do'] ?? '' );
        $id = absint( $_POST['id'] ?? 0 );
        $p  = $id ? wc_get_product( $id ) : null;
        if ( $id && ( ! $p || ( $p->is_type( 'variation' ) && 'stock' !== $do ) || ! current_user_can( 'edit_post', $p->is_type( 'variation' ) ? $p->get_parent_id() : $id ) ) ) {
            wp_send_json_error( array( 'message' => __( 'You cannot edit this product.', 'ai-site-importer' ) ), 403 );
        }
        try {
            switch ( $do ) {
                case 'list':
                    wp_send_json_success( self::listing() );
                    // no break
                case 'stock':
                    $p ? wp_send_json_success( self::change_stock( $p ) ) : wp_send_json_error();
                    // no break
                case 'cats':
                    wp_send_json_success( array( 'cats' => self::cats() ) );
                    // no break
                case 'warn':
                    if ( ! current_user_can( 'manage_woocommerce' ) ) {
                        break;
                    }
                    update_option( 'woocommerce_notify_low_stock_amount', max( 0, absint( $_POST['value'] ?? 2 ) ) );
                    update_option( 'woocommerce_notify_low_stock', 'yes' );
                    update_option( 'woocommerce_notify_no_stock', 'yes' );
                    wp_send_json_success();
                    // no break
                case 'get':
                    if ( $p && AI_Site_Importer_Deals::get( $p ) ) {
                        wp_send_json_success( array( 'id' => $id, 'deal' => 1 ) );
                    }
                    $p ? wp_send_json_success( self::read( $p ) ) : wp_send_json_error();
                    // no break
                case 'save':
                    $d = json_decode( wp_unslash( $_POST['data'] ?? '' ), true );
                    $p = self::save( is_array( $d ) ? $d : array() );
                    wp_send_json_success( array( 'row' => self::row( $p ), 'kinds' => self::kinds(), 'cats' => self::cats() ) );
                    // no break
                case 'quick':
                    if ( ! $p ) {
                        break;
                    }
                    if ( isset( $_POST['price'] ) && $p->is_type( 'simple' ) && ! AI_Site_Importer_Deals::get( $p ) ) {
                        self::put_price( $p, wp_unslash( $_POST['price'] ), wp_unslash( $_POST['sale'] ?? '' ) );
                    }
                    if ( isset( $_POST['stock'] ) && $p->is_type( 'simple' ) ) {
                        self::put_stock( $p, sanitize_text_field( wp_unslash( $_POST['stock'] ) ), $_POST['seen'] ?? null );
                    }
                    if ( isset( $_POST['pic'] ) && self::pictures( array( $_POST['pic'] ) ) ) {
                        $p->set_image_id( absint( $_POST['pic'] ) );
                    }
                    if ( isset( $_POST['show'] ) ) {
                        $p->set_status( ! $_POST['show'] ? 'draft' : ( current_user_can( 'publish_products' ) ? 'publish' : 'pending' ) );
                    }
                    $p->save();
                    wp_send_json_success( array( 'row' => self::row( wc_get_product( $id ) ) ) );
                    // no break
                case 'trash':
                case 'restore':
                    if ( ! $p || ! current_user_can( 'delete_post', $id ) ) {
                        break;
                    }
                    if ( 'trash' === $do ) {
                        wp_trash_post( $id );
                    } else {
                        $was = get_post_meta( $id, '_wp_trash_meta_status', true );
                        wp_untrash_post( $id );
                        wp_update_post( array( 'ID' => $id, 'post_status' => in_array( $was, array( 'publish', 'private', 'pending' ), true ) ? $was : 'draft' ) );
                    }
                    wp_send_json_success();
                    // no break
                case 'copy':
                    if ( ! $p || ! current_user_can( 'publish_products' ) ) {
                        break;
                    }
                    require_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
                    $new = ( new WC_Admin_Duplicate_Product() )->product_duplicate( $p );
                    $new->set_status( 'draft' );
                    $new->save();
                    delete_post_meta( $new->get_id(), AI_Site_Importer_Store::SAMPLE );
                    delete_post_meta( $new->get_id(), '_smwp_store_key' );
                    AI_Site_Importer_Deals::copied( $new->get_id() );
                    wp_send_json_success( array( 'id' => $new->get_id() ) );
                    // no break
                case 'cat':
                    $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
                    if ( '' === $name || ! current_user_can( 'edit_product_terms' ) ) {
                        break;
                    }
                    $t = wp_insert_term( $name, 'product_cat' );
                    if ( is_wp_error( $t ) && ! $t->get_error_data( 'term_exists' ) ) {
                        throw new Exception( $t->get_error_message() );
                    }
                    wp_send_json_success( array( 'id' => is_wp_error( $t ) ? (int) $t->get_error_data( 'term_exists' ) : $t['term_id'], 'cats' => self::cats() ) );
            }
        } catch ( Exception $e ) {
            wp_send_json_error( array( 'message' => wp_strip_all_tags( $e->getMessage() ) ) );
        }
        wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
    }

    public static function screen() {
        $stock = 'stock' === ( $_GET['view'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
        echo '<div class="wrap ai-site-importer-wrap smp-wrap">';
        AI_Site_Importer_Desk::bar( $stock ? 'stock' : 'products' );
        echo '<div class="importer-header"><h1>' . ( $stock ? esc_html__( 'Stock', 'ai-site-importer' ) : esc_html__( 'Products', 'ai-site-importer' ) ) . '</h1><p class="subtitle">' . ( $stock ? esc_html__( 'How many pieces of everything do you have?', 'ai-site-importer' ) : esc_html__( 'Change prices and pictures right in the list. Press a name for everything else.', 'ai-site-importer' ) ) . '</p></div><div id="smp"></div><noscript>' . esc_html__( 'Please switch on JavaScript.', 'ai-site-importer' ) . '</noscript></div>';
    }
}
