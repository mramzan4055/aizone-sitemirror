<?php
/**
 * v15.9.0: side by side with other page builders.
 *
 * A page belongs to one editor. Elementor would replace the design of a
 * SiteMirror page when saving, so it does not offer to open those pages. The
 * other way round our shared sections can be placed on pages of Elementor, the
 * block editor or any theme: with the Elementor widget or [smwp_section id="12"].
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Together {

    public static function register() {
        add_filter( 'elementor/utils/is_post_support', array( __CLASS__, 'mine' ), 20, 2 );
        // A saved link into Elementor leads to the right editor instead.
        add_action( 'admin_action_elementor', static function () {
            $id = absint( $_GET['post'] ?? 0 );
            if ( $id && ! self::mine( true, $id ) ) {
                wp_safe_redirect( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $id ) );
                exit;
            }
        }, 1 );
        add_shortcode( 'smwp_section', array( __CLASS__, 'shortcode' ) );
        add_action( 'elementor/widgets/register', static function ( $widgets ) {
            require_once AI_SITE_IMPORTER_PATH . 'includes/elementor-widget.php';
            $widgets->register( new AI_Site_Importer_Elementor_Widget() );
        } );
    }

    /** Pages made here are edited here, unless Elementor already built the page. */
    public static function mine( $ok, $post_id = 0 ) {
        return $ok && $post_id && get_post_meta( $post_id, '_ai_site_importer_page', true ) && 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ? false : $ok;
    }

    public static function shortcode( $a ) {
        $a = shortcode_atts( array( 'id' => 0 ), $a, 'smwp_section' );
        return self::section( (int) $a['id'] );
    }

    private static $busy = false;

    /** A shared section with everything it needs, for a page that is not ours. */
    public static function section( $id ) {
        $g = $id && ! self::$busy ? AI_Site_Importer_Globals::get( $id ) : null;
        if ( ! $g || '' === trim( $g['html'] ) ) {
            return '';
        }
        self::$busy = true;
        $html       = AI_Site_Importer_Live::conditions( $g['html'] );
        $html       = AI_Site_Importer_Live::fill( $html, get_the_ID() );
        $html       = AI_Site_Importer_Screens::pictures( $html );
        $css        = '';
        $assets     = '';
        if ( false !== strpos( $html, 'data-smx=' ) ) {
            require_once AI_SITE_IMPORTER_PATH . 'includes/studio-widgets.php';
            $has = smx_prepare_document( $html, false );
            ob_start();
            smx_assets( $has, false );
            $assets = ob_get_clean();
        }
        $html = AI_Site_Importer_Shop::fill( $html, false );
        ob_start();
        echo AI_Site_Importer_Shop::css( $html, false ); // phpcs:ignore WordPress.Security.EscapeOutput
        echo AI_Site_Importer_Motion::head( $html, false ) . AI_Site_Importer_Effects::head( $html, false ) . AI_Site_Importer_Interact::head( $html, false ) . AI_Site_Importer_Tools::head( $html, false ) . AI_Site_Importer_Sites::head( $html ) . AI_Site_Importer_Look::head( $html, false ) . AI_Site_Importer_Screens::picture_css( $html ); // phpcs:ignore WordPress.Security.EscapeOutput
        $assets .= ob_get_clean();
        // Colours and fonts of the design as variables only; the rest of the page keeps its own look.
        static $vars = false;
        if ( ! $vars && preg_match( '~:root\{[^}]*\}~', AI_Site_Importer_Builder::design_css(), $m ) ) {
            $css .= $m[0];
            $vars = true;
        }
        $css        .= (string) $g['css'];
        $html        = do_shortcode( AI_Site_Importer_Forms::enhance_forms( $html ) );
        self::$busy  = false;
        return '<style>' . str_ireplace( '</style', '', $css ) . '</style>' . $assets . '<div class="smwp-embed" data-smwp-embed="' . (int) $id . '">' . $html . '</div>';
    }
}
