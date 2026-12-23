<?php
/**
 * v15.9.0: WooCommerce parts for the editor.
 *
 * Loaded only while WooCommerce is active. A part is stored as an empty box,
 * <div data-smx="shop" data-part="price"><div class="smx-shop"></div></div>;
 * WooCommerce's own functions fill it on each visit, so prices, stock, taxes
 * and other shop plugins behave exactly as on any other product page.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Shop {

    /** Parts that need no product. */
    const FREE = array( 'search', 'strip', 'cats', 'row', 'quad', 'filters', 'account', 'saved', 'recent', 'catlist', 'menu', 'links', 'find', 'until', 'grid', 'packages', 'track', 'talk', 'rules', 'topcats', 'base', 'spot', 'look', 'colours', 'budget', 'compare', 'cart', 'archive-title', 'archive-text', 'products', 'notices' );

    /** Set while a page with store parts is being filled: its product cards get a heart. */
    public static $hearts = false;

    public static function on() {
        return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
    }

    public static function register() {
        add_filter( 'smwp_sections', array( __CLASS__, 'sections' ), 5 );
        add_filter( 'smwp_dynamic_fields', array( __CLASS__, 'fields' ), 5, 2 );
        add_filter( 'smwp_dynamic_value', array( __CLASS__, 'value' ), 5, 4 );
        add_filter( 'woocommerce_add_to_cart_fragments', array( __CLASS__, 'fragments' ) );
        add_action( 'wp_ajax_smwp_shop_preview', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_preview' ), 'wp_ajax_smwp_shop_preview' ) );
        add_action( 'admin_post_smwp_shop_page', array( __CLASS__, 'make_page' ) );
    }

    /** part => array( name, what it is for ) */
    public static function parts() {
        return array(
            'cart'          => array( __( 'Cart link with count', 'ai-site-importer' ), __( 'For the header', 'ai-site-importer' ) ),
            'pictures'      => array( __( 'Product pictures', 'ai-site-importer' ), '' ),
            'title'         => array( __( 'Product name', 'ai-site-importer' ), '' ),
            'rating'        => array( __( 'Product rating', 'ai-site-importer' ), '' ),
            'price'         => array( __( 'Product price', 'ai-site-importer' ), '' ),
            'short'         => array( __( 'Short description', 'ai-site-importer' ), '' ),
            'add'           => array( __( 'Add to cart', 'ai-site-importer' ), '' ),
            'facts'         => array( __( 'Code, category and tags', 'ai-site-importer' ), '' ),
            'tabs'          => array( __( 'Description, details and reviews', 'ai-site-importer' ), '' ),
            'related'       => array( __( 'Related products', 'ai-site-importer' ), '' ),
            'crumbs'        => array( __( 'Path: Home / Category', 'ai-site-importer' ), '' ),
            'products'      => array( __( 'Shop: all products', 'ai-site-importer' ), '' ),
            'archive-title' => array( __( 'Shop: page name', 'ai-site-importer' ), '' ),
            'archive-text'  => array( __( 'Shop: category text', 'ai-site-importer' ), '' ),
            'notices'       => array( __( 'Shop messages', 'ai-site-importer' ), '' ),
        ) + AI_Site_Importer_Store::parts();
    }

    /** For the Add panel. */
    public static function editor_data() {
        $out = array();
        foreach ( self::parts() as $key => $p ) {
            $out[] = array( $key, $p[0] );
        }
        $products = array();
        foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
            $products[] = array( (string) $p->ID, $p->post_title );
        }
        $terms = array( array( '', __( 'All products', 'ai-site-importer' ) ), array( 'only:sale', __( 'Only products on sale', 'ai-site-importer' ) ), array( 'only:featured', __( 'Only featured products', 'ai-site-importer' ) ) );
        foreach ( (array) get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 200 ) ) as $t ) {
            if ( $t instanceof WP_Term ) {
                $terms[] = array( 'product_cat:' . $t->slug, $t->name );
            }
        }
        return array( 'occasions' => AI_Site_Importer_Deals::terms(), 'terms' => $terms, 'parts' => $out, 'products' => $products, 'free' => self::FREE, 'manage' => current_user_can( 'edit_products' ) ? AI_Site_Importer_Products::url() : '' );
    }

    private static function box( $part, $more = '' ) {
        return '<div data-smx="shop" data-part="' . $part . '"' . $more . '><div class="smx-shop"></div></div>';
    }

    /* ---- Ready sections -------------------------------------------------- */

    public static function sections( $all ) {
        $shop = __( 'Shop', 'ai-site-importer' );
        $wrap = '{box-sizing:border-box;padding:88px 0;background:#fff;color:var(--ais-ink,#0f172a);font-family:var(--ais-font-body,system-ui,sans-serif)}';
        $in   = '{width:min(1200px,100% - 48px);margin:0 auto}';
        $all['shop-product'] = array(
            'name'        => __( 'Shop: product page', 'ai-site-importer' ),
            'group'       => $shop,
            'description' => __( 'Pictures beside name, price and Add to cart, with description, reviews and related products below.', 'ai-site-importer' ),
            'html'        => '<section class="ais-s-shop-product" data-ais-section="shop-product"><div class="ais-s-shop-product__in">' . self::box( 'notices' )
                . '<div class="ais-s-shop-product__top"><div class="ais-s-shop-product__media">' . self::box( 'pictures' ) . '</div><div class="ais-s-shop-product__info">'
                . self::box( 'crumbs' ) . self::box( 'title' ) . self::box( 'rating' ) . self::box( 'price' ) . self::box( 'short' ) . self::box( 'add' ) . self::box( 'facts' )
                . '</div></div>' . self::box( 'tabs' ) . '<div class="ais-s-shop-product__more"><h2>' . esc_html__( 'You may also like', 'ai-site-importer' ) . '</h2>' . self::box( 'related', ' data-count="4" data-cols="4"' ) . '</div></div></section>',
            'css'         => '.ais-s-shop-product' . $wrap . '.ais-s-shop-product__in' . $in
                . '.ais-s-shop-product__top{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,1fr);gap:56px;align-items:start;margin-bottom:64px}'
                . '.ais-s-shop-product__info{display:grid;gap:16px}.ais-s-shop-product__info h1{margin:0;font-family:var(--ais-font-heading,inherit);font-size:clamp(30px,3.6vw,46px);line-height:1.12;letter-spacing:-.02em;font-weight:800}'
                . '.ais-s-shop-product__more{margin-top:64px}.ais-s-shop-product__more h2{margin:0 0 24px;font-family:var(--ais-font-heading,inherit);font-size:clamp(26px,3vw,36px);letter-spacing:-.02em;font-weight:800}'
                . '@media(max-width:860px){.ais-s-shop-product{padding:56px 0}.ais-s-shop-product__in{width:calc(100% - 40px)}.ais-s-shop-product__top{grid-template-columns:minmax(0,1fr);gap:28px;margin-bottom:48px}}',
        );
        $all['shop-catalog'] = array(
            'name'        => __( 'Shop: all products', 'ai-site-importer' ),
            'group'       => $shop,
            'description' => __( 'The shop and category page: name, sorting, products with Add to cart, page numbers.', 'ai-site-importer' ),
            'html'        => '<section class="ais-s-shop-catalog" data-ais-section="shop-catalog"><div class="ais-s-shop-catalog__in">' . self::box( 'notices' ) . self::box( 'crumbs' )
                . self::box( 'archive-title' ) . self::box( 'archive-text' ) . self::box( 'products', ' data-cols="4"' ) . '</div></section>',
            'css'         => '.ais-s-shop-catalog' . $wrap . '.ais-s-shop-catalog__in' . $in
                . '.ais-s-shop-catalog h1{margin:8px 0 14px;font-family:var(--ais-font-heading,inherit);font-size:clamp(32px,4.4vw,56px);line-height:1.08;letter-spacing:-.025em;font-weight:800}'
                . '@media(max-width:767px){.ais-s-shop-catalog{padding:56px 0}.ais-s-shop-catalog__in{width:calc(100% - 40px)}}',
        );
        $all['shop-picks'] = array(
            'name'        => __( 'Shop: a row of products', 'ai-site-importer' ),
            'group'       => $shop,
            'description' => __( 'A heading and your newest products with price and Add to cart. For the home page.', 'ai-site-importer' ),
            'html'        => '<section class="ais-s-shop-picks" data-ais-section="shop-picks"><div class="ais-s-shop-picks__in"><h2>' . esc_html__( 'New in the shop', 'ai-site-importer' ) . '</h2><p>' . esc_html__( 'One line about these products.', 'ai-site-importer' ) . '</p>'
                . '<section data-smx="loop" data-post="product" data-count="4" data-cols="4" data-order="date" data-term="" data-show="image,sale,title,price,cart" data-fields="" data-button="View"><div class="smx-loop"><p class="smx-placeholder">Loading items...</p></div></section></div></section>',
            'css'         => '.ais-s-shop-picks' . $wrap . '.ais-s-shop-picks__in' . $in
                . '.ais-s-shop-picks h2{margin:0 0 10px;font-family:var(--ais-font-heading,inherit);font-size:clamp(30px,3.8vw,46px);line-height:1.12;letter-spacing:-.02em;font-weight:800}.ais-s-shop-picks__in>p{margin:0 0 34px;max-width:60ch;font-size:17px;opacity:.75}'
                . '@media(max-width:767px){.ais-s-shop-picks{padding:56px 0}.ais-s-shop-picks__in{width:calc(100% - 40px)}}',
        );
        return $all;
    }

    /* ---- Dynamic values --------------------------------------------------- */

    public static function fields( $list, $post_id ) {
        $shop = __( 'Shop', 'ai-site-importer' );
        if ( 'product' === get_post_type( $post_id ) || in_array( AI_Site_Importer_Templates::slot_for_page( $post_id ), array( 'product' ), true ) ) {
            $list['text'][] = array( 'product:price', __( 'Product price', 'ai-site-importer' ), $shop );
            $list['text'][] = array( 'product:sku', __( 'Product code', 'ai-site-importer' ), $shop );
            $list['text'][] = array( 'product:stock', __( 'Stock', 'ai-site-importer' ), $shop );
        }
        foreach ( array( 'shop' => __( 'Shop page', 'ai-site-importer' ), 'cart' => __( 'Cart', 'ai-site-importer' ), 'checkout' => __( 'Checkout', 'ai-site-importer' ), 'myaccount' => __( 'My account', 'ai-site-importer' ) ) as $key => $label ) {
            $list['link'][] = array( 'shop:' . $key, $label, $shop );
        }
        return $list;
    }

    public static function value( $value, $key, $post_id, $use ) {
        if ( 0 === strpos( $key, 'shop:' ) && 'link' === $use ) {
            return wc_get_page_permalink( substr( $key, 5 ) );
        }
        if ( 0 !== strpos( $key, 'product:' ) ) {
            return $value;
        }
        $p = wc_get_product( $post_id );
        if ( ! $p ) {
            return '';
        }
        switch ( $key ) {
            case 'product:price':
                return '' === $p->get_price() ? '' : wp_strip_all_tags( wc_price( wc_get_price_to_display( $p ) ) );
            case 'product:sku':
                return $p->get_sku();
            case 'product:stock':
                return $p->is_in_stock() ? __( 'In stock', 'ai-site-importer' ) : __( 'Out of stock', 'ai-site-importer' );
        }
        return $value;
    }

    /* ---- Filling the boxes ------------------------------------------------- */

    /** The product a part is about: a chosen one, the one being shown, or a sample in the editor. */
    private static function product( $chosen, $editing ) {
        $p = $chosen ? wc_get_product( $chosen ) : ( is_singular( 'product' ) ? wc_get_product( get_queried_object_id() ) : null );
        if ( ! $p && $editing ) {
            $some = wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC' ) );
            $p    = $some ? $some[0] : null;
        }
        // A draft or private product is nobody else's business.
        return $p && ( 'publish' === $p->get_status() || current_user_can( 'edit_post', $p->get_id() ) ) ? $p : null;
    }

    public static function render( $part, array $o = array(), $editing = false ) {
        if ( ! isset( self::parts()[ $part ] ) ) {
            return '';
        }
        if ( ! in_array( $part, self::FREE, true ) ) {
            $p = self::product( absint( $o['product'] ?? 0 ), $editing );
            if ( ! $p ) {
                return $editing ? '<p class="smx-placeholder">' . esc_html__( 'Add a product in WooCommerce to see it here.', 'ai-site-importer' ) . '</p>' : '';
            }
        }
        $keep_post    = $GLOBALS['post'] ?? null;
        $keep_product = $GLOBALS['product'] ?? null;
        if ( isset( $p ) ) {
            $GLOBALS['post']    = get_post( $p->get_id() );
            $GLOBALS['product'] = $p;
            setup_postdata( $GLOBALS['post'] );
        }
        ob_start();
        switch ( $part ) {
            case 'search':
            case 'strip':
            case 'cats':
            case 'row':
            case 'quad':
            case 'filters':
            case 'account':
            case 'saved':
            case 'recent':
            case 'catlist':
            case 'menu':
            case 'links':
            case 'find':
            case 'until':
            case 'grid':
            case 'packages':
                echo AI_Site_Importer_Store::render( $part, $o, $editing ); // phpcs:ignore WordPress.Security.EscapeOutput
                break;
            case 'spot':
            case 'look':
            case 'colours':
            case 'budget':
            case 'compare':
                echo AI_Site_Importer_Store_Brands::render( $part, $o, $editing ); // phpcs:ignore WordPress.Security.EscapeOutput
                break;
            case 'topcats':
            case 'base':
            case 'talk':
            case 'rules':
                echo AI_Site_Importer_Store_Setup::render( $part, $editing ); // phpcs:ignore WordPress.Security.EscapeOutput
                break;
            case 'track':
                echo AI_Site_Importer_Orders::render( $part, $editing ); // phpcs:ignore WordPress.Security.EscapeOutput
                break;
            case 'highlights':
            case 'specs':
            case 'desc':
            case 'reviews':
            case 'together':
            case 'share':
                echo AI_Site_Importer_Store_Product::render( $part, $p, $editing ); // phpcs:ignore WordPress.Security.EscapeOutput
                break;
            case 'cart':
                echo self::cart(); // phpcs:ignore WordPress.Security.EscapeOutput
                break;
            case 'title':
                echo '<h1 class="product_title">' . esc_html( $p->get_name() ) . '</h1>';
                break;
            case 'price':
                woocommerce_template_single_price();
                if ( self::$hearts ) {
                    echo AI_Site_Importer_Store::until( AI_Site_Importer_Store::sale_end( $p ) ); // phpcs:ignore WordPress.Security.EscapeOutput
                }
                if ( self::$hearts && AI_Site_Importer_Store::off( $p ) ) {
                    echo '<span class="smx-off">' . esc_html( sprintf( /* translators: %d: percent */ __( '%d%% off', 'ai-site-importer' ), AI_Site_Importer_Store::off( $p ) ) ) . '</span>';
                }
                break;
            case 'rating':
                woocommerce_template_single_rating();
                break;
            case 'short':
                woocommerce_template_single_excerpt();
                break;
            case 'pictures':
                if ( self::$hearts ) {
                    echo AI_Site_Importer_Store::heart( $p ); // phpcs:ignore WordPress.Security.EscapeOutput
                } else {
                    woocommerce_show_product_sale_flash();
                }
                woocommerce_show_product_images();
                if ( ! $editing ) {
                    self::gallery();
                }
                break;
            case 'add':
                if ( ! $editing && is_product() && WC()->structured_data ) {
                    // Price and stock for search results; WooCommerce prints it at the end of the page.
                    WC()->structured_data->generate_product_data( $p );
                }
                if ( self::$hearts ) {
                    $buy = static function () use ( $p ) {
                        echo AI_Site_Importer_Store::buy_button( $p ); // phpcs:ignore WordPress.Security.EscapeOutput
                    };
                    add_action( 'woocommerce_after_add_to_cart_button', $buy );
                }
                woocommerce_template_single_add_to_cart();
                if ( isset( $buy ) ) {
                    remove_action( 'woocommerce_after_add_to_cart_button', $buy );
                }
                break;
            case 'facts':
                // "SKU: N/A" helps nobody.
                $code = '' !== $p->get_sku() || array_filter( array_map( static fn( $id ) => get_post_meta( $id, '_sku', true ), $p->get_children() ) );
                if ( ! $code ) {
                    add_filter( 'wc_product_sku_enabled', '__return_false' );
                }
                woocommerce_template_single_meta();
                if ( ! $code ) {
                    remove_filter( 'wc_product_sku_enabled', '__return_false' );
                }
                break;
            case 'tabs':
                woocommerce_output_product_data_tabs();
                break;
            case 'crumbs':
                woocommerce_breadcrumb();
                break;
            case 'related':
                echo self::$hearts ? '<div class="smx-row" role="group" tabindex="0" aria-label="' . esc_attr__( 'Related products', 'ai-site-importer' ) . '">' : ''; // phpcs:ignore WordPress.Security.EscapeOutput
                echo self::cards( self::related( $p, self::between( $o['count'] ?? 4, 1, 12 ) ), $o ); // phpcs:ignore WordPress.Security.EscapeOutput
                echo self::$hearts ? '</div>' : '';
                break;
            case 'notices':
                if ( ! $editing ) {
                    woocommerce_output_all_notices();
                }
                break;
            case 'archive-title':
                echo '<h1>' . esc_html( self::is_shop_page() ? wp_strip_all_tags( woocommerce_page_title( false ) ) : __( 'Shop', 'ai-site-importer' ) ) . '</h1>';
                break;
            case 'archive-text':
                if ( self::is_shop_page() ) {
                    do_action( 'woocommerce_archive_description' );
                } elseif ( $editing ) {
                    echo '<p>' . esc_html__( 'The text of the category appears here.', 'ai-site-importer' ) . '</p>';
                }
                break;
            case 'products':
                self::catalog( $o, $editing );
                break;
        }
        $html = trim( (string) ob_get_clean() );
        if ( isset( $p ) ) {
            $GLOBALS['post']    = $keep_post;
            $GLOBALS['product'] = $keep_product;
            if ( $keep_post ) {
                setup_postdata( $keep_post );
            }
        }
        if ( '' === $html && $editing ) {
            $html = '<p class="smx-placeholder">' . esc_html( self::parts()[ $part ][0] ) . ': ' . esc_html__( 'nothing to show for this product', 'ai-site-importer' ) . '</p>';
        }
        return $html;
    }

    /** Upsells and products like this one; a small shop gets its other products, so that the row is never one lonely card. */
    private static function related( $p, $n ) {
        $ids  = array_merge( $p->get_upsell_ids(), wc_get_related_products( $p->get_id(), $n, $p->get_upsell_ids() ) );
        $list = array_filter( array_map( 'wc_get_product', $ids ), 'wc_products_array_filter_visible' );
        if ( self::$hearts && min( $n, 4 ) > count( $list ) ) {
            $list = array_merge( $list, wc_get_products( array( 'limit' => $n - count( $list ), 'status' => 'publish', 'visibility' => 'catalog', 'stock_status' => 'instock', 'orderby' => 'date', 'order' => 'DESC', 'exclude' => array_merge( array( $p->get_id() ), $ids ) ) ) );
        }
        return array_slice( $list, 0, $n );
    }

    private static function between( $n, $min, $max ) {
        return min( $max, max( $min, (int) $n ) );
    }

    private static function is_shop_page() {
        return is_shop() || is_product_taxonomy();
    }

    public static function cards( array $products, array $o ) {
        if ( ! $products ) {
            return '';
        }
        AI_Site_Importer_Store_Product::warm( array_map( static fn( $p ) => $p->get_id(), $products ) );
        $s   = AI_Site_Importer_Loop::settings( array( 'post' => 'product', 'show' => 'image,sale,title,price,cart' ) );
        $out = '';
        foreach ( $products as $p ) {
            $out .= AI_Site_Importer_Loop::card( get_post( $p->get_id() ), $s );
        }
        return '<div class="smx-loop" style="--smx-cols:' . self::between( $o['cols'] ?? 4, 1, 6 ) . '">' . $out . '</div>';
    }

    /** The products of the shop or category being shown, sorted and paged by WooCommerce. */
    private static function catalog( array $o, $editing ) {
        global $wp_query;
        if ( ! self::is_shop_page() ) {
            echo self::cards( wc_get_products( array( 'limit' => 8, 'status' => 'publish', 'visibility' => 'catalog', 'orderby' => 'date', 'order' => 'DESC' ) ), $o ) ?: ( $editing ? '<p class="smx-placeholder">' . esc_html__( 'Add a product in WooCommerce to see it here.', 'ai-site-importer' ) . '</p>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput
            return;
        }
        $subs = woocommerce_maybe_show_product_subcategories( '' );
        if ( '' !== trim( (string) $subs ) ) {
            echo '<ul class="smx-shop-cats products">' . $subs . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        if ( ! woocommerce_product_loop() || ! $wp_query->posts ) {
            if ( '' === trim( (string) $subs ) ) {
                do_action( 'woocommerce_no_products_found' );
            }
            return;
        }
        echo '<div class="smx-shop-bar">';
        woocommerce_result_count();
        woocommerce_catalog_ordering();
        echo '</div>';
        echo '<div class="smx-list">' . self::cards( array_filter( array_map( 'wc_get_product', wp_list_pluck( $wp_query->posts, 'ID' ) ), 'wc_products_array_filter_visible' ), $o ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        woocommerce_pagination();
    }

    private static function cart() {
        $n = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
        /* translators: %d: number of things in the cart */
        $say = sprintf( _n( 'Cart, %d item', 'Cart, %d items', $n, 'ai-site-importer' ), $n );
        return '<a class="smwp-cart" href="' . esc_url( wc_get_cart_url() ) . '" aria-label="' . esc_attr( $say ) . '"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1.2 13H4.8L6 7Z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/></svg>'
            . '<span class="smwp-cart__n"' . ( $n ? '' : ' hidden' ) . '>' . (int) $n . '</span></a>';
    }

    /** WooCommerce swaps this in after "Add to cart", also on cached pages. */
    public static function fragments( $list ) {
        $list['a.smwp-cart'] = self::cart();
        return $list;
    }

    private static function used( $html ) {
        return false !== strpos( (string) $html, 'data-smx="shop"' );
    }

    /** Fill every shop box of a page body. Without WooCommerce the empty boxes are taken out. */
    public static function fill( $html, $editing = false ) {
        if ( ! self::used( $html ) ) {
            return $html;
        }
        self::$hearts = self::on() && AI_Site_Importer_Store::uses( $html );
        if ( self::$hearts ) {
            AI_Site_Importer_Store::assets( $editing );
            if ( $editing || preg_match( '~ais-s-(?:wardrobe|pocket|voltage|solo)-|data-part="(?:spot|look|colours|budget|compare)"~', (string) $html ) ) {
                wp_enqueue_style( 'smwp-store-more', AI_SITE_IMPORTER_URL . 'assets/css/store-more.css', array( 'smwp-store' ), AI_SITE_IMPORTER_VERSION );
            }
        }
        $all  = AI_Site_Importer_Html::elements( $html );
        $cuts = array();
        foreach ( $all as $el ) {
            if ( false === strpos( $el['attrs'], 'data-smx="shop"' ) ) {
                continue;
            }
            if ( ! self::on() ) {
                if ( ! $editing ) {
                    $cuts[] = array( $el['open'], $el['close'], '' );
                }
                continue;
            }
            $o = array();
            foreach ( array( 'part', 'product', 'count', 'cols', 'term', 'order' ) as $k ) {
                $o[ $k ] = (string) AI_Site_Importer_Html::attr( $el['attrs'], 'data-' . $k );
            }
            if ( 'cart' === $o['part'] && ! $editing ) {
                wp_enqueue_script( 'wc-cart-fragments' );
            }
            $filled = AI_Site_Importer_Trouble::shown( static fn() => self::render( $o['part'], $o, $editing ), $o['part'], $editing );
            $cuts[] = '' === $filled ? array( $el['open'], $el['close'], '' ) : array( $el['start'], $el['end'], '<div class="smx-shop woocommerce' . ( is_singular( 'product' ) || $editing ? ' product' : '' ) . '">' . $filled . '</div>' );
        }
        return AI_Site_Importer_Html::splice( $html, $editing ? $cuts : array_merge( $cuts, self::bare( $html, $all, $cuts ) ) );
    }

    /** A store row without a single product is not shown to visitors: a heading above nothing looks broken. */
    private static function bare( $html, array $all, array $cuts ) {
        $out = array();
        foreach ( $all as $el ) {
            if ( ! preg_match( '~data-ais-section="(?:store|bazaar|studio|wardrobe|pocket|voltage|solo)-(?:row|cats|quads|flash|circles|edit|look|colours|spot|budget|compare|deals|screen|range|packages)"|class="[^"]*(?:ais-s-store-quads__card|ais-s-store-product__card|smx-bare)~', $el['attrs'] ) ) {
                continue;
            }
            $empty = 0;
            foreach ( $cuts as $c ) {
                if ( $c[0] > $el['open'] && $c[1] < $el['close'] ) {
                    if ( '' !== $c[2] ) {
                        continue 2;
                    }
                    $empty++;
                }
            }
            if ( $empty && ! preg_match( '~<(?:img|video|iframe|form)\b~i', substr( $html, $el['open'], $el['close'] - $el['open'] ) ) ) {
                $out[] = array( $el['open'], $el['close'], '' );
            }
        }
        return $out;
    }

    /** Before anything is printed on a product or shop page made here. */
    /**
     * The scripts of the picture gallery. Since version 10.4 or so WooCommerce
     * leaves them out with a block theme, although its gallery markup stays
     * invisible until they run. Asked for here, whatever the theme or version.
     */
    private static function gallery() {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        self::prepare();
        $ask = static function () {
            foreach ( array( array( 'wc-zoom', 'zoom' ), array( 'wc-flexslider', 'flexslider' ), array( 'wc-photoswipe-ui-default', 'photoswipe-ui-default' ), array( 'wc-single-product' ) ) as $names ) {
                foreach ( $names as $name ) {
                    if ( wp_script_is( $name, 'registered' ) ) {
                        wp_enqueue_script( $name );
                        break;
                    }
                }
            }
            if ( wp_style_is( 'photoswipe-default-skin', 'registered' ) ) {
                wp_enqueue_style( 'photoswipe-default-skin' );
            }
            if ( ! has_action( 'wp_footer', 'woocommerce_photoswipe' ) ) {
                add_action( 'wp_footer', 'woocommerce_photoswipe' );
            }
        };
        did_action( 'wp_enqueue_scripts' ) ? $ask() : add_action( 'wp_enqueue_scripts', $ask, 30 );
    }

    public static function prepare() {
        foreach ( array( 'zoom', 'lightbox', 'slider' ) as $f ) {
            add_theme_support( 'wc-product-gallery-' . $f );
        }
        remove_filter( 'the_content', 'wpautop' );
    }

    /** Printed only on pages that hold shop parts or product cards with a cart button. */
    public static function css( $html, $editing ) {
        if ( ! self::on() || ! ( $editing || self::used( $html ) || false !== strpos( $html, 'smx-cart' ) ) ) {
            return '';
        }
        $a   = 'var(--ais-accent,#1d4ed8)';
        $btn = 'display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;min-height:46px;padding:11px 22px;border:0;border-radius:12px;background:' . $a . ';color:#fff;font-family:inherit;font-weight:600;font-size:15px;line-height:1.2;text-decoration:none;cursor:pointer';
        $css = '.smx-shop{font-size:16px}.smx-shop>*:first-child{margin-top:0}.smx-shop>*:last-child{margin-bottom:0}'
            . '.smwp-cart{position:relative;display:inline-flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;color:inherit;text-decoration:none}.smwp-cart__n{position:absolute;top:2px;inset-inline-end:0;min-width:18px;height:18px;padding:0 5px;box-sizing:border-box;border-radius:9px;background:' . $a . ';color:#fff;font:700 11px/18px system-ui,sans-serif;text-align:center}.smwp-cart__n[hidden]{display:none}[data-part=cart]{display:inline-block;padding:0!important;width:auto!important;margin:0!important}'
            . ':is(.smx-loop,.smx-shop) :is(.smx-cart a.button,button.single_add_to_cart_button,button.button,a.button){' . $btn . ';transition:filter .15s}:is(.smx-loop,.smx-shop) :is(a.button,button.button):hover{filter:brightness(.92);color:#fff;background:' . $a . '}'
            . '.smx-loop .smx-cart{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:auto;padding-top:6px;width:100%}.smx-loop .smx-cart a.button{width:100%;margin:0}.smx-loop .smx-cart a.button.loading{opacity:.6}.smx-cart a.added_to_cart{font-size:14px;font-weight:600;padding:8px 0}'
            . '.smx-loop>article{position:relative}.smx-sale{position:absolute;z-index:1;top:12px;inset-inline-start:12px;padding:5px 11px;border-radius:99px;background:' . $a . ';color:#fff;font:700 12px/1.3 system-ui,sans-serif}.smx-price del{opacity:.6;font-weight:400;margin-inline-end:6px}.smx-price ins{text-decoration:none}'
            . '.smx-loop[style*="--smx-cols"]{grid-template-columns:repeat(var(--smx-cols),minmax(0,1fr))}@media(max-width:1024px){.smx-loop[style*="--smx-cols"]{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.smx-shop .smx-loop[style*="--smx-cols"]{gap:12px}.smx-shop .smx-body{padding:12px}.smx-shop .smx-cart a.button{padding:10px 8px;font-size:14px}}';
        if ( $editing || self::used( $html ) ) {
            $css .= '.smx-shop .price{margin:0;font-size:26px;font-weight:700;color:inherit}.smx-shop .price del{opacity:.55;font-weight:400;font-size:.75em;margin-inline-end:8px}.smx-shop .price ins{text-decoration:none}'
                . '.smx-shop form.cart{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:0}.smx-shop form.cart:is(.variations_form,.grouped_form){display:block}.smx-shop form.cart .qty,.smx-shop form.cart select{box-sizing:border-box;min-height:46px;border:1px solid #8794af70;border-radius:12px;padding:8px 12px;font:inherit;background:transparent;color:inherit}.smx-shop form.cart .qty{width:84px;text-align:center}.smx-shop table.variations{width:100%;border:0;margin:0 0 14px}.smx-shop table.variations :is(th,td){display:block;padding:4px 0;text-align:start;line-height:1.4;background:none}.smx-shop table.variations select{width:100%;margin:0}.smx-shop .woocommerce-variation-add-to-cart{display:flex;gap:12px;flex-wrap:wrap;margin-top:12px}'
                . '.smx-shop .woocommerce-product-gallery{opacity:1!important}.smx-shop div.images{position:relative;width:100%!important;float:none!important;margin:0!important}.smx-shop div.images img{display:block;width:100%;height:auto;border-radius:18px}.smx-shop .flex-control-thumbs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:10px 0 0!important;padding:0;list-style:none}.smx-shop .flex-control-thumbs li{width:auto!important;float:none!important}.smx-shop .flex-control-thumbs img{border-radius:10px;opacity:.6;cursor:pointer}.smx-shop .flex-control-thumbs img.flex-active{opacity:1}[data-part=pictures] .smx-shop{position:relative}.smx-shop .woocommerce-product-gallery__trigger{position:absolute;z-index:9;top:12px;inset-inline-end:12px;width:44px;height:44px;border-radius:50%;background:#fff;box-shadow:0 2px 10px #0003;display:flex;align-items:center;justify-content:center;text-decoration:none;font-size:18px}.smx-shop span.onsale{position:absolute;z-index:9;top:14px;inset-inline:14px auto;margin:0;padding:6px 13px;min-width:0;min-height:0;border-radius:99px;background:' . $a . ';color:#fff;font-size:13px;line-height:1.4;font-weight:700}'
                . '.smx-shop .product_meta{font-size:14px;opacity:.8;display:grid;gap:5px}.smx-shop .product_meta>span{display:block}.smx-shop .woocommerce-breadcrumb{font-size:14px;margin:0;opacity:.75;color:inherit}.smx-shop .woocommerce-breadcrumb a,.smx-shop .product_meta a{color:inherit}'
                . '.smx-shop .woocommerce-tabs ul.tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 26px;padding:0;list-style:none;border-bottom:1px solid #8794af45}.smx-shop .woocommerce-tabs ul.tabs:before,.smx-shop .woocommerce-tabs ul.tabs li:is(:before,:after){display:none!important}.smx-shop .woocommerce-tabs ul.tabs li{margin:0;padding:0;border:0;background:none;border-radius:0}.smx-shop .woocommerce-tabs ul.tabs li a{display:block;padding:13px 16px;color:inherit;text-decoration:none;font-weight:600;border-bottom:3px solid transparent}.smx-shop .woocommerce-tabs ul.tabs li.active a{border-color:' . $a . '}.smx-shop .woocommerce-tabs .panel{line-height:1.7;overflow-wrap:anywhere}.smx-shop .woocommerce-tabs .panel>h2:first-child{font-size:22px;margin:0 0 12px}'
                . '.smx-shop-bar{display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center;margin:22px 0}.smx-shop-bar p,.smx-shop-bar form{margin:0!important;float:none!important}.smx-shop-bar select{min-height:44px;border:1px solid #8794af70;border-radius:10px;padding:8px 12px;font:inherit;background:transparent;color:inherit}'
                . '.smx-shop nav.woocommerce-pagination{margin-top:36px;text-align:center}.smx-shop nav.woocommerce-pagination ul{display:inline-flex;flex-wrap:wrap;gap:6px;border:0;margin:0;padding:0;list-style:none}.smx-shop nav.woocommerce-pagination ul li{border:0;overflow:visible;float:none}.smx-shop nav.woocommerce-pagination ul li :is(a,span){display:flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;box-sizing:border-box;border-radius:10px;border:1px solid #8794af45;color:inherit;text-decoration:none;background:none;padding:0 10px}.smx-shop nav.woocommerce-pagination ul li span.current{background:' . $a . ';color:#fff;border-color:transparent}'
                . '.smx-shop-cats{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:20px;list-style:none;margin:0 0 30px;padding:0}.smx-shop-cats:before,.smx-shop-cats:after{display:none!important}.smx-shop-cats li{width:auto!important;margin:0!important;float:none!important}.smx-shop-cats img{width:100%;height:auto;border-radius:14px}'
                . '.smx-shop ul.products{list-style:none}.smx-shop .star-rating{float:none}.woocommerce-product-rating{margin:0!important}';
        }
        if ( $editing ) {
            $css .= '.smx-shop{min-height:24px}.smx-shop *{pointer-events:none}.smx-shop .smx-placeholder{padding:14px;margin:0;font-size:14px}.smx-shop .woocommerce-product-gallery{opacity:1!important}.smx-shop .woocommerce-tabs .panel:not(:first-of-type){display:none}';
        }
        // The loop's own grid is printed by its widget; a page may hold only shop parts.
        if ( self::used( $html ) || $editing ) {
            $css = '.smx-shop .smx-loop{display:grid;gap:20px}.smx-shop .smx-loop>article{min-width:0;display:flex;flex-direction:column;overflow:hidden;border:1px solid #8794af45;border-radius:14px;overflow-wrap:anywhere}.smx-shop .smx-media img{display:block;width:100%;height:auto;aspect-ratio:1;object-fit:cover}.smx-shop .smx-body{display:flex;flex-direction:column;align-items:flex-start;gap:8px;padding:16px;flex:1}.smx-shop .smx-body>*{margin:0}.smx-shop .smx-loop h3{font-size:17px;line-height:1.35}.smx-shop .smx-loop h3 a{color:inherit;text-decoration:none}.smx-shop .smx-price{font-weight:600}' . $css;
        }
        return '<style id="smwp-shop">' . $css . '</style>';
    }

    public static function ajax_preview() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        if ( is_null( WC()->cart ) && function_exists( 'wc_load_cart' ) ) {
            wc_load_cart();
        }
        WC()->frontend_includes();
        self::$hearts = true;
        $list = json_decode( isset( $_POST['list'] ) ? wp_unslash( $_POST['list'] ) : '', true );
        $out  = array();
        foreach ( array_slice( is_array( $list ) ? $list : array(), 0, 60 ) as $o ) {
            $o     = array_filter( is_array( $o ) ? $o : array(), 'is_scalar' );
            $out[] = '<div class="smx-shop woocommerce product">' . AI_Site_Importer_Trouble::shown( static fn() => self::render( sanitize_key( $o['part'] ?? '' ), $o, true ), sanitize_key( $o['part'] ?? '' ), true ) . '</div>';
        }
        wp_send_json_success( array( 'html' => $out ) );
    }

    /* ---- Templates ---------------------------------------------------------- */

    /** One click on the Templates screen: a page with the ready design, not live yet. */
    public static function make_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'smwp_shop_page' );
        $slot = 'product_archive' === ( $_POST['slot'] ?? '' ) ? 'product_archive' : 'product';
        $page = AI_Site_Importer_Templates::get_slot_page( $slot );
        if ( isset( $_POST['live'] ) ) {
            if ( $page ) {
                wp_update_post( array( 'ID' => $page, 'post_status' => '1' === $_POST['live'] ? 'publish' : 'draft' ) );
            }
            wp_safe_redirect( admin_url( 'admin.php?page=ai-site-templates#smwp-shop-pages' ) );
            exit;
        }
        if ( ! $page ) {
            $title = 'product' === $slot ? __( 'Product page design', 'ai-site-importer' ) : __( 'Shop page design', 'ai-site-importer' );
            $page  = AI_Site_Importer_Builder::create_page( $title, sanitize_title( $title ), 'product' === $slot ? 'shop-product' : 'shop-catalog', get_bloginfo( 'name' ), 'on' !== AI_Site_Importer_Chrome::mode(), 'draft' );
            if ( $page ) {
                AI_Site_Importer_Templates::set_slot_page( $slot, $page );
            }
        }
        wp_safe_redirect( $page ? admin_url( 'admin.php?page=ai-site-editor&post_id=' . $page ) : admin_url( 'admin.php?page=ai-site-templates' ) );
        exit;
    }

    public static function card() {
        $form = static function ( $slot, $label, $live = null ) {
            return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( 'smwp_shop_page', '_wpnonce', true, false )
                . '<input type="hidden" name="action" value="smwp_shop_page"><input type="hidden" name="slot" value="' . esc_attr( $slot ) . '">' . ( null === $live ? '' : '<input type="hidden" name="live" value="' . (int) $live . '">' )
                . '<button type="submit" class="button' . ( 0 === $live ? '' : ' button-primary' ) . '">' . esc_html( $label ) . '</button></form>';
        };
        ?>
        <div class="importer-card" id="smwp-shop-pages" style="margin-top:30px">
            <div class="card-header"><h2><?php esc_html_e( 'Shop pages', 'ai-site-importer' ); ?></h2><span class="badge">WooCommerce</span></div>
            <p style="color:#64748b;margin-top:0;"><?php esc_html_e( 'One design for all products, and one for the shop and its categories. Nothing changes for visitors until you press "Make it live".', 'ai-site-importer' ); ?></p>
            <table class="widefat striped"><tbody>
            <?php foreach ( array( 'product' => __( 'Product page', 'ai-site-importer' ), 'product_archive' => __( 'Shop and category pages', 'ai-site-importer' ) ) as $slot => $name ) :
                $page = AI_Site_Importer_Templates::get_slot_page( $slot );
                $live = $page && 'publish' === get_post_status( $page ); ?>
                <tr><td style="vertical-align:middle"><strong><?php echo esc_html( $name ); ?></strong><br><span><?php echo esc_html( ! $page ? __( 'Your theme shows it', 'ai-site-importer' ) : ( $live ? __( 'Your design is live', 'ai-site-importer' ) : __( 'Your design is ready but not live yet', 'ai-site-importer' ) ) ); ?></span></td>
                <td style="text-align:end;vertical-align:middle"><?php
                if ( ! $page ) {
                    echo $form( $slot, __( 'Start with a ready design', 'ai-site-importer' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
                } else {
                    echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $page ) ) . '">' . esc_html__( 'Edit design', 'ai-site-importer' ) . '</a> ';
                    echo $live ? $form( $slot, __( 'Go back to the theme', 'ai-site-importer' ), 0 ) : $form( $slot, __( 'Make it live', 'ai-site-importer' ), 1 ); // phpcs:ignore WordPress.Security.EscapeOutput
                }
                ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
        <?php
    }
}
