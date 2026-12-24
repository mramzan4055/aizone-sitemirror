<?php
/**
 * v15.12.0: running a shop without searching for things.
 *
 * One bar with the shop's screens on every one of them (on a phone at the
 * bottom, like an app) and a short menu with the daily work first.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Desk {

    /** Seldom needed once a shop runs. One press shows them. */
    const REST = array( 'aizone-sitemirror-export', 'ai-site-import', 'ai-site-clone', 'ai-site-tools', 'ai-site-chrome', 'ai-site-performance', 'ai-site-seo' );

    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 120 );
        add_action( 'admin_footer', array( __CLASS__, 'fold' ), 20 );
        add_action( 'admin_page_access_denied', array( __CLASS__, 'asleep' ) );
    }

    /** A saved link to a shop screen while WooCommerce is switched off: the dashboard says what to do. */
    public static function asleep() {
        if ( ! AI_Site_Importer_Shop::on() && current_user_can( 'manage_options' ) && in_array( $_GET['page'] ?? '', array( 'ai-site-orders', 'ai-site-products', 'ai-site-store' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            wp_safe_redirect( admin_url( 'admin.php?page=ai-site-importer' ) );
            exit;
        }
    }

    /** Is there a shop to run here? */
    public static function on() {
        static $on = null;
        if ( null === $on ) {
            $on = AI_Site_Importer_Shop::on() && ( get_option( AI_Site_Importer_Store_Kits::OPTION ) || (int) ( wp_count_posts( 'product' )->publish ?? 0 ) );
        }
        return (bool) $on;
    }

    public static function stock_url() {
        return add_query_arg( 'view', 'stock', (string) menu_page_url( 'ai-site-products', false ) );
    }

    /** @param string $now home, orders, products, stock, settings or design. */
    public static function bar( $now ) {
        if ( ! self::on() ) {
            return;
        }
        $n    = current_user_can( 'edit_shop_orders' ) ? AI_Site_Importer_Orders::waiting() : 0;
        $all  = array(
            'home'     => array( 'manage_options', 'ai-site-importer', __( 'Home', 'ai-site-importer' ), 'M4 11 12 4l8 7v9h-5v-6H9v6H4z' ),
            'orders'   => array( 'edit_shop_orders', 'ai-site-orders', __( 'Orders', 'ai-site-importer' ), 'M4 8 12 4l8 4v9l-8 4-8-4zM4 8l8 4 8-4M12 12v9' ),
            'products' => array( 'edit_products', 'ai-site-products', __( 'Products', 'ai-site-importer' ), 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z' ),
            'stock'    => array( 'edit_products', '', __( 'Stock', 'ai-site-importer' ), 'M5 20V10M12 20V4M19 20v-7' ),
            'blog'     => array( 'edit_posts', 'ai-site-blog', __( 'Blog', 'ai-site-importer' ), 'M5 4h14v16H5zM8 8h8M8 12h8M8 16h5' ),
            'settings' => array( 'manage_woocommerce', 'ai-site-store', __( 'Settings', 'ai-site-importer' ), 'M4 7h9M17 7h3M4 17h3M11 17h9M15 4.500v5M9 14.500v5' ),
            'design'   => array( 'manage_options', 'ai-site-build', __( 'Design', 'ai-site-importer' ), 'M4 5h16v14H4zM4 10h16M10 10v9' ),
        );
        echo '<link rel="stylesheet" href="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/css/desk.css?ver=' . AI_SITE_IMPORTER_VERSION ) . '"><nav class="smd" aria-label="' . esc_attr__( 'Your shop', 'ai-site-importer' ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources
        foreach ( $all as $key => $i ) {
            if ( ! current_user_can( $i[0] ) ) {
                continue;
            }
            echo '<a href="' . esc_url( 'stock' === $key ? self::stock_url() : ( 'home' === $key ? admin_url( 'admin.php?page=ai-site-importer&show=shop' ) : menu_page_url( $i[1], false ) ) ) . '"' . ( $now === $key ? ' aria-current="page"' : '' ) . '><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . esc_attr( $i[3] ) . '"/></svg><span>' . esc_html( $i[2] ) . '</span>' . ( 'orders' === $key && $n ? '<b>' . esc_html( number_format_i18n( $n ) ) . '</b>' : '' ) . '</a>';
        }
        echo '<a class="smd-out" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open my store', 'ai-site-importer' ) . '</a></nav>';
    }

    /** The frame of every small screen: shop bar, name, one line about it. */
    public static function open( $title, $sub = '', $now = '-' ) {
        self::looks();
        echo '<div class="wrap ai-site-importer-wrap smf">';
        self::bar( $now );
        echo '<div class="importer-header"><h1>' . esc_html( $title ) . '</h1>' . ( '' !== $sub ? '<p class="subtitle">' . esc_html( $sub ) . '</p>' : '' ) . '</div>';
    }

    public static function close() {
        echo '</div>';
    }

    /** Styles and the small script of these screens. */
    public static function looks() {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        foreach ( array( 'sm-ui', 'screens' ) as $css ) {
            echo '<link rel="stylesheet" href="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/css/' . $css . '.css?ver=' . AI_SITE_IMPORTER_VERSION ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources
        }
        wp_enqueue_script( 'smwp-screens', AI_SITE_IMPORTER_URL . 'assets/js/screens.js', array(), AI_SITE_IMPORTER_VERSION, true );
    }

    /* ---- The menu -------------------------------------------------------------------- */

    public static function menu() {
        global $submenu;
        $p = 'ai-site-importer';
        if ( empty( $submenu[ $p ] ) || ! self::on() ) {
            return;
        }
        $submenu[ $p ][] = array( __( 'Stock', 'ai-site-importer' ), 'edit_products', 'admin.php?page=ai-site-products&view=stock' );
        $rank            = array_flip( array( 'ai-site-importer', 'ai-site-orders', 'ai-site-products', 'admin.php?page=ai-site-products&view=stock', 'ai-site-store', 'ai-site-build', 'ai-site-editor', 'ai-site-blog', 'ai-site-form-entries' ) );
        usort( $submenu[ $p ], static fn( $a, $b ) => ( $rank[ $a[2] ] ?? 100 ) <=> ( $rank[ $b[2] ] ?? 100 ) );
    }

    public static function fold() {
        if ( ! self::on() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <script>(function(){var ul=document.querySelector('#toplevel_page_ai-site-importer .wp-submenu');if(!ul)return;var rest=<?php echo wp_json_encode( self::REST ); ?>,now=new URLSearchParams(location.search),li=[];ul.querySelectorAll('li').forEach(function(l){var a=l.querySelector('a');if(!a)return;var q=new URL(a.href,location.href).searchParams;if(rest.indexOf(q.get('page'))>=0)li.push(l);if(now.get('page')==='ai-site-products'&&q.get('page')==='ai-site-products'){var on=(q.get('view')||'')===(now.get('view')==='stock'?'stock':'');l.classList.toggle('current',on);a.classList.toggle('current',on);}});
        if(!li.length||rest.indexOf(now.get('page'))>=0)return;var b=document.createElement('li'),t=document.createElement('a');t.href='#';t.setAttribute('role','button');t.setAttribute('aria-expanded','false');t.textContent=<?php echo wp_json_encode( __( 'All tools', 'ai-site-importer' ) ); ?>+' ▾';b.appendChild(t);li[0].before(b);li.forEach(function(l){l.hidden=true;l.style.display='none';});t.onclick=function(e){e.preventDefault();b.remove();li.forEach(function(l){l.hidden=false;l.style.display='';});var f=li[0].querySelector('a');if(f)f.focus();};})();</script>
        <?php
    }
}
