<?php
/**
 * v15.9.0: four sizes for the whole website, next to the main colours and fonts.
 *
 *   round  corners of cards, buttons and pictures
 *   space  room above and below sections
 *   head   headings
 *   text   all other words
 *
 * 1 means "as designed". Every section keeps its own stylesheet; for each rule
 * that sets one of these, a second rule with the same selector multiplies it.
 * So old pages follow too, nothing stored is rewritten, and a value set on one
 * element still wins. At 1 nothing at all is printed.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Site_Style {

    const OPTION = 'smwp_scale';
    const RANGE  = array( 'round' => array( 0, 2 ), 'space' => array( .4, 1.6 ), 'head' => array( .7, 1.4 ), 'text' => array( .85, 1.3 ) );

    public static function get() {
        $saved = get_option( self::OPTION, array() );
        return self::clean( is_array( $saved ) ? $saved : array() );
    }

    public static function clean( array $in ) {
        $out = array();
        foreach ( self::RANGE as $k => $r ) {
            $out[ $k ] = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? round( min( $r[1], max( $r[0], (float) $in[ $k ] ) ), 2 ) : 1.0;
        }
        return $out;
    }

    public static function active() {
        return array_filter( self::get(), static fn( $v ) => abs( $v - 1 ) > .001 );
    }

    /** The extra rules for everything already in a head, ready to print after it. */
    public static function head( $head ) {
        $on = self::active();
        if ( ! $on || ! preg_match_all( '~<style\b[^>]*>(.*?)</style>~is', $head, $m ) ) {
            return '';
        }
        $css = '';
        foreach ( $m[1] as $sheet ) {
            if ( false !== strpos( $sheet, 'ais-s-' ) || false !== strpos( $sheet, 'data-ais-section' ) ) {
                $css .= self::rules( $sheet, $on );
            }
        }
        if ( '' === $css ) {
            return '';
        }
        $vars = '';
        foreach ( $on as $k => $v ) {
            $vars .= '--ais-x-' . $k . ':' . $v . ';';
        }
        return '<style id="ais-site-scale">:root{' . $vars . '}' . $css . '</style>';
    }

    /** Multiplied copies of the rules in one stylesheet. */
    public static function rules( $css, array $on ) {
        $css  = preg_replace( '~/\*.*?\*/~s', '', $css );
        $out  = '';
        $at   = 0;
        $last = strlen( $css );
        while ( $at < $last && false !== ( $open = strpos( $css, '{', $at ) ) ) {
            $name = trim( substr( $css, $at, $open - $at ) );
            // A stray ";" from an @import or @charset before this rule.
            $name = trim( false !== strrpos( $name, ';' ) ? substr( $name, strrpos( $name, ';' ) + 1 ) : $name );
            $end  = self::close( $css, $open );
            $body = substr( $css, $open + 1, $end - $open - 1 );
            $at   = $end + 1;
            if ( '' !== $name && '@' === $name[0] ) {
                if ( preg_match( '~^@(media|supports|container|layer)\b~i', $name ) ) {
                    $inner = self::rules( $body, $on );
                    $out  .= '' === $inner ? '' : $name . '{' . $inner . '}';
                }
                continue;
            }
            if ( false === strpos( $name, 'ais-s-' ) && false === strpos( $name, 'data-ais-section' ) ) {
                continue;
            }
            $set = '';
            foreach ( explode( ';', $body ) as $line ) {
                $pair = explode( ':', $line, 2 );
                if ( 2 === count( $pair ) ) {
                    $new  = self::value( strtolower( trim( $pair[0] ) ), trim( $pair[1] ), $on );
                    $set .= null === $new ? '' : trim( $pair[0] ) . ':' . $new . ';';
                }
            }
            $out .= '' === $set ? '' : $name . '{' . rtrim( $set, ';' ) . '}';
        }
        return $out;
    }

    private static function close( $css, $open ) {
        $depth = 0;
        $n     = strlen( $css );
        for ( $i = $open; $i < $n; $i++ ) {
            $i += strcspn( $css, '{}', $i );
            if ( $i >= $n ) {
                break;
            }
            $depth += '{' === $css[ $i ] ? 1 : -1;
            if ( 0 === $depth ) {
                return $i;
            }
        }
        return $n;
    }

    /** The multiplied value of one declaration, or null when it does not take part. */
    private static function value( $prop, $value, array $on ) {
        if ( isset( $on['round'] ) && preg_match( '~^border(-(top|bottom)-(left|right))?-radius$~', $prop ) ) {
            return self::times( $value, 'round', 4 );
        }
        if ( 'font-size' === $prop ) {
            preg_match_all( '~(\d*\.?\d+)px~', $value, $m );
            $key = $m[1] && max( $m[1] ) >= 24 ? 'head' : 'text';
            if ( ! isset( $on[ $key ] ) || ! $m[1] ) {
                return null; // em and % follow their parent, which is multiplied already.
            }
            $important = preg_match( '~\s*!important\s*$~i', $value, $i ) ? $i[0] : '';
            // The whole value: "4vw" in the middle of a clamp() has to grow as well.
            return 'calc(' . trim( $important ? substr( $value, 0, -strlen( $important ) ) : $value ) . '*var(--ais-x-' . $key . '))' . trim( $important );
        }
        if ( isset( $on['space'] ) && preg_match( '~^padding(-top|-bottom|-block)?$~', $prop ) ) {
            $important = '';
            if ( preg_match( '~\s*!important\s*$~i', $value, $m ) ) {
                $important = '!important';
                $value     = substr( $value, 0, -strlen( $m[0] ) );
            }
            $parts = preg_split( '~\s+(?![^(]*\))~', $value );
            $did   = false;
            foreach ( $parts as $i => $p ) {
                // Top and bottom only, and only the large ones: those of a section.
                if ( ( 'padding' !== $prop || 1 !== $i % 2 ) && preg_match( '~(\d*\.?\d+)px~', $p, $m ) && $m[1] >= 56 ) {
                    $parts[ $i ] = 'calc(' . $p . '*var(--ais-x-space))';
                    $did         = true;
                }
            }
            return $did ? implode( ' ', $parts ) . $important : null;
        }
        return null;
    }

    private static function times( $value, $key, $least ) {
        $did = false;
        $new = preg_replace_callback( '~(?<![\w.-])(\d*\.?\d+)px~', static function ( $m ) use ( $key, $least, &$did ) {
            if ( $m[1] < $least ) {
                return $m[0];
            }
            $did = true;
            return 'calc(' . $m[0] . '*var(--ais-x-' . $key . '))';
        }, $value );
        return $did ? $new : null;
    }

    /** What the Site Styles tab shows and sends back. */
    public static function editor_data() {
        $list = static fn( $a ) => array_map( static fn( $k, $v ) => array( $k, is_array( $v ) ? $v[0] : $v ), array_keys( $a ), $a );
        return array(
            'scale'  => self::get(),
            'range'  => self::RANGE,
            'design' => AI_Site_Importer_Builder::design(),
            'fonts'  => $list( AI_Site_Importer_Builder::fonts() ),
            'themes' => $list( AI_Site_Importer_Builder::themes() ),
        );
    }

    /** Store what the tab sent; anything missing stays as it is. */
    public static function save( $raw ) {
        $in = json_decode( (string) $raw, true );
        if ( ! is_array( $in ) ) {
            return;
        }
        if ( isset( $in['scale'] ) && is_array( $in['scale'] ) ) {
            update_option( self::OPTION, self::clean( $in['scale'] ) );
        }
        if ( isset( $in['design'] ) && is_array( $in['design'] ) ) {
            update_option( AI_Site_Importer_Builder::DESIGN, self::merged( $in['design'] ) );
        }
    }

    public static function register() {
        add_action( 'wp_ajax_smwp_style_preview', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_preview' ), 'wp_ajax_smwp_style_preview' ) );
    }

    /** The colours and fonts being tried out, as a stylesheet. Stores nothing. */
    public static function ajax_preview() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $in = json_decode( isset( $_POST['site_style'] ) ? wp_unslash( $_POST['site_style'] ) : '', true );
        wp_send_json_success( array( 'design' => AI_Site_Importer_Builder::design_css( self::merged( is_array( $in['design'] ?? null ) ? $in['design'] : array() ) ) ) );
    }

    /** The stored design with the known, valid values of $in on top. */
    private static function merged( array $in ) {
        $in  = array( 'design' => $in );
        $now = AI_Site_Importer_Builder::design();
        foreach ( array( 'accent', 'ink' ) as $k ) {
            if ( isset( $in['design'][ $k ] ) && preg_match( '/^#[0-9a-f]{6}$/i', $in['design'][ $k ] ) ) {
                $now[ $k ] = strtolower( $in['design'][ $k ] );
            }
        }
        foreach ( array( 'body' => AI_Site_Importer_Builder::fonts(), 'heading' => AI_Site_Importer_Builder::fonts(), 'theme' => AI_Site_Importer_Builder::themes() ) as $k => $known ) {
            if ( isset( $in['design'][ $k ] ) && is_string( $in['design'][ $k ] ) && isset( $known[ $in['design'][ $k ] ] ) ) {
                $now[ $k ] = $in['design'][ $k ];
            }
        }
        return $now;
    }
}
