<?php
/**
 * The WordPress toolbar on SiteMirror pages (v13.1.0): it stays visible for
 * signed-in users and carries an "Edit with SiteMirror" button.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Toolbar {

    public static function register() {
        add_action( 'admin_bar_menu', array( __CLASS__, 'nodes' ), 81 );
        add_action( 'wp_footer', array( __CLASS__, 'offset' ), 1001 );
    }

    /** The SiteMirror page being looked at, or 0. */
    private static function page_id() {
        $id = (int) ( $GLOBALS['ai_site_importer_rendering_page_id'] ?? 0 );
        if ( ! $id && is_admin() ) {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
            $id     = ( $screen && 'post' === $screen->base && isset( $_GET['post'] ) ) ? (int) $_GET['post'] : 0;
        } elseif ( ! $id && is_singular() ) {
            $id = (int) get_queried_object_id();
        }
        return ( $id && get_post_meta( $id, '_ai_site_importer_page', true ) ) ? $id : 0;
    }

    public static function nodes( $bar ) {
        if ( ! AI_Site_Importer_Access::any() ) {
            return;
        }
        $id = self::page_id();
        if ( ! $id ) {
            return;
        }
        $bar->add_node( array(
            'id'    => 'smwp-edit',
            'title' => '<span class="ab-icon dashicons dashicons-edit-page" style="top:2px"></span><span class="ab-label">' . esc_html__( 'Edit with SiteMirror', 'ai-site-importer' ) . '</span>',
            'href'  => admin_url( 'admin.php?page=ai-site-editor&post_id=' . $id ),
        ) );
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        foreach ( array(
            'smwp-chrome'    => array( __( 'Header & Footer', 'ai-site-importer' ), 'ai-site-chrome' ),
            'smwp-all-pages' => array( __( 'All SiteMirror pages', 'ai-site-importer' ), 'ai-site-editor' ),
            'smwp-menus'     => array( __( 'Menus', 'ai-site-importer' ), 'ai-site-menus' ),
        ) as $node => $item ) {
            $bar->add_node( array(
                'parent' => 'smwp-edit',
                'id'     => $node,
                'title'  => esc_html( $item[0] ),
                'href'   => admin_url( 'admin.php?page=' . $item[1] ),
            ) );
        }
    }

    /** Sticky and fixed headers of the design would sit under the toolbar. */
    public static function offset() {
        if ( ! is_admin_bar_showing() || empty( $GLOBALS['ai_site_importer_rendering_page_id'] ) ) {
            return;
        }
        ?>
<style id="smwp-toolbar-css">@media screen and (max-width:782px){#wpadminbar li#wp-admin-bar-smwp-edit{display:block}#wpadminbar li#wp-admin-bar-smwp-edit>.ab-item .ab-icon:before{font:32px/1 dashicons}#wpadminbar li#wp-admin-bar-smwp-edit>.ab-item{width:52px;text-align:center}}</style>
<script id="smwp-toolbar-js">
(function () {
    var bar = document.getElementById('wpadminbar');
    if (!bar) return;
    function boxed(el) {
        for (var p = el.parentElement; p && p !== document.documentElement; p = p.parentElement) {
            if (p === document.body && getComputedStyle(p.parentElement).overflowY === 'visible') return false;
            if (/^(auto|scroll|hidden)$/.test(getComputedStyle(p).overflowY)) return true;
        }
        return false;
    }
    function place() {
        var top = (getComputedStyle(bar).position === 'fixed' ? bar.offsetHeight : 0) + 'px';
        var all = document.body.getElementsByTagName('*');
        for (var i = 0; i < all.length && i < 5000; i++) {
            var el = all[i];
            if (el === bar || bar.contains(el)) continue;
            if (!el.hasAttribute('data-smwp-under')) {
                var s = getComputedStyle(el);
                if ((s.position !== 'fixed' && s.position !== 'sticky') || s.top !== '0px') continue;
                // Sticky inside its own scrolling box is already below the toolbar.
                if (s.position === 'sticky' && boxed(el)) continue;
                el.setAttribute('data-smwp-under', '');
            }
            el.style.setProperty('top', top, 'important');
        }
    }
    place();
    window.addEventListener('load', place);
    window.addEventListener('resize', place);
})();
</script>
        <?php
    }
}
