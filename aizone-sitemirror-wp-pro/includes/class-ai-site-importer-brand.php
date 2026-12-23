<?php
/**
 * v15.19.0: the name and the logo of the plugin, in this one file.
 *
 * Another name? Change NAME below, or put
 *     define( 'SMWP_BRAND', 'Your name' );
 * into wp-config.php. Every screen, email, message and the plugin list follow.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Brand {

    const NAME  = 'Sazavo';
    const LINE  = 'Website & Store Builder';
    const MAKER = 'AI Zone';

    /** Two pieces, a website and a store, that become one S. */
    const TOP    = 'M46 12.500H26.500a11.500 11.500 0 0 0-11.500 11.500 11.500 11.500 0 0 0 11.500 11.500H31V24.500H46z';
    const BOTTOM = 'M18 51.500H37.500a11.500 11.500 0 0 0 11.500-11.500 11.500 11.500 0 0 0-11.500-11.500H33V39.500H18z';

    public static function name() {
        return (string) apply_filters( 'smwp_brand', defined( 'SMWP_BRAND' ) && is_string( SMWP_BRAND ) && '' !== trim( SMWP_BRAND ) ? trim( SMWP_BRAND ) : self::NAME );
    }

    public static function register() {
        $name = self::name();
        // The words of the plugin say "SiteMirror" in the code and in the translations. People read the name above.
        $swap = static fn( $text ) => is_string( $text ) && false !== strpos( $text, 'SiteMirror' ) ? str_replace( 'SiteMirror', $name, $text ) : $text;
        foreach ( array( 'gettext', 'gettext_with_context', 'ngettext', 'ngettext_with_context' ) as $f ) {
            add_filter( $f . '_ai-site-importer', $swap );
        }
        if ( ! is_admin() ) {
            return;
        }
        add_filter( 'all_plugins', static function ( $all ) use ( $name ) {
            $me = plugin_basename( AI_SITE_IMPORTER_PATH . 'ai-site-importer-pro.php' );
            if ( isset( $all[ $me ] ) ) {
                $all[ $me ]['Name'] = $all[ $me ]['Title'] = $name . ' – ' . self::LINE;
            }
            return $all;
        } );
        add_action( 'admin_head', static function () {
            echo '<style>:root{--smwp-mark:url("' . self::uri() . '")}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Fixed picture from this file.
        } );
    }

    /** The logo: a blue tile with the S. */
    public static function svg( $size = 40, $class = '' ) {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 64 64" aria-hidden="true"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '><rect width="64" height="64" rx="17" fill="#0566d8"/><path d="' . self::TOP . '" fill="#fff"/><path d="' . self::BOTTOM . '" fill="#ffc83d"/></svg>';
    }

    public static function uri() {
        return 'data:image/svg+xml;base64,' . base64_encode( self::svg( 64 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
    }

    /** One colour for the menu: WordPress paints it itself. */
    public static function menu() {
        return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="9 8 46 48"><path fill="black" d="' . self::TOP . self::BOTTOM . '"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
    }
}
