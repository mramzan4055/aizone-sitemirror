<?php
/**
 * v15.8.0: screens.
 *
 *  - Screen sizes: where "tablet" and "phone" begin. An advanced, site-wide
 *    choice. Everything is stored with the usual 1024 and 767 pixels and only
 *    translated when it is printed, so changing the sizes rewrites no page.
 *  - A different picture for phones: stored on the <img> itself and printed
 *    as <picture>, so a phone downloads only its own picture.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Screens {

    const OPTION = 'smwp_screens';
    const TABLET = 1024;
    const PHONE  = 767;

    public static function register() {
        add_action( 'wp_ajax_smwp_screens_save', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_save' ), 'wp_ajax_smwp_screens_save' ) );
    }

    /** @return array tablet and mobile: the widest screen, in pixels, that counts as one. */
    public static function get() {
        return self::clean( get_option( self::OPTION, array() ) );
    }

    private static function clean( $in ) {
        $in     = is_array( $in ) ? $in : array();
        $phone  = isset( $in['mobile'] ) ? (int) $in['mobile'] : self::PHONE;
        $tablet = isset( $in['tablet'] ) ? (int) $in['tablet'] : self::TABLET;
        $phone  = max( 480, min( 900, $phone ) );
        return array( 'tablet' => max( $phone + 100, min( 1400, $tablet ) ), 'mobile' => $phone );
    }

    public static function changed() {
        $s = self::get();
        return self::TABLET !== $s['tablet'] || self::PHONE !== $s['mobile'];
    }

    /**
     * The plugin's own rules, moved to the chosen sizes. $managed also moves
     * the 900 and 480 pixels that element styles used before version 7.
     */
    public static function css( $css, $managed = false ) {
        if ( '' === (string) $css || ! self::changed() ) {
            return (string) $css;
        }
        $s   = self::get();
        $max = array( self::TABLET => $s['tablet'], self::PHONE => $s['mobile'] );
        if ( $managed ) {
            $max += array( 900 => $s['tablet'], 480 => $s['mobile'] );
        }
        $min = array( self::TABLET + 1 => $s['tablet'] + 1, self::PHONE + 1 => $s['mobile'] + 1 );
        return preg_replace_callback(
            '/\((max|min)-width:\s*(\d+)px\)/',
            static function ( $m ) use ( $max, $min ) {
                $map = 'max' === $m[1] ? $max : $min;
                return isset( $map[ (int) $m[2] ] ) ? '(' . $m[1] . '-width:' . $map[ (int) $m[2] ] . 'px)' : $m[0];
            },
            $css
        );
    }

    public static function ajax_save() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Only an administrator can change the screen sizes.', 'ai-site-importer' ) ), 403 );
        }
        $new = self::clean( array(
            'tablet' => isset( $_POST['tablet'] ) ? absint( $_POST['tablet'] ) : self::TABLET,
            'mobile' => isset( $_POST['mobile'] ) ? absint( $_POST['mobile'] ) : self::PHONE,
        ) );
        if ( self::TABLET === $new['tablet'] && self::PHONE === $new['mobile'] ) {
            delete_option( self::OPTION );
        } else {
            update_option( self::OPTION, $new );
        }
        if ( class_exists( 'AI_Site_Importer_Cache' ) ) {
            AI_Site_Importer_Cache::purge_all();
        }
        wp_send_json_success( array( 'screens' => $new ) );
    }

    /** For the canvas: the sizes in use. */
    public static function canvas_script() {
        return '<script id="sm-screens">window.smScreens=' . wp_json_encode( self::get() ) . '</script>';
    }

    /** Pictures with a phone version become <picture>. */
    public static function pictures( $html ) {
        if ( false === strpos( $html, 'data-ais-phone=' ) ) {
            return $html;
        }
        $phone = self::get()['mobile'];
        $out   = preg_replace_callback(
            '/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i',
            static function ( $m ) use ( $phone ) {
                if ( ! preg_match( '/\sdata-ais-phone=(["\'])(.*?)\1/i', $m[0], $url ) || '' === trim( $url[2] ) ) {
                    return $m[0];
                }
                // Already escaped for an attribute, because it was read from one.
                $set = preg_match( '/\sdata-ais-phone-set=(["\'])(.*?)\1/i', $m[0], $s ) && '' !== trim( $s[2] ) ? $s[2] : $url[2];
                $img = preg_replace( '/\sdata-ais-phone(?:-set|-id)?=(["\']).*?\1/i', '', $m[0] );
                return '<picture class="ais-pic"><source media="(max-width:' . $phone . 'px)" srcset=' . $url[1] . str_replace( $url[1], '', $set ) . $url[1] . ' sizes="100vw">' . $img . '</picture>';
            },
            $html
        );
        return null === $out ? $html : $out;
    }

    /** The <picture> takes no part in the layout. */
    public static function picture_css( $html ) {
        if ( false === strpos( $html, 'class="ais-pic"' ) ) {
            return '';
        }
        return '<style id="ais-pic">.ais-pic{display:contents}.ais-pic>source{display:none}.ais-s-hsl__slide>.ais-pic>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}'
            . '@media(prefers-reduced-motion:no-preference){.ais-js .ais-s-hsl__slide.is-on>.ais-pic>img{animation:ais-kb 8s ease-out both}}</style>';
    }
}
