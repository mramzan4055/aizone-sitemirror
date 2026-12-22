<?php
/**
 * v15.7.0: "Section look".
 *
 * The editor writes the chosen look on the section itself: the names of the
 * changed settings in data-ais-look, their values as custom properties, and
 * small marks (data-ais-lk) on the parts each setting belongs to. So the look
 * travels with a section when it is copied, shared, exported or undone.
 *
 * These rules are printed only on pages that use them. Every selector sits in
 * :where(), so they beat a section's own stylesheet but never a style that was
 * set on one element in the Style tab.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Look {

    public static function uses( $html ) {
        return false !== strpos( $html, 'data-ais-look' ) || false !== strpos( $html, 'data-ais-off' );
    }

    public static function head( $html, $editing = false ) {
        if ( ! $editing && ! self::uses( $html ) ) {
            return '';
        }
        return '<style id="ais-look-css">' . self::css( $editing ? null : $html ) . '</style>';
    }

    /**
     * A shared header or footer can get another ready-made design from any
     * page. The other pages never held the stylesheet of that design, so it
     * is added for them here. A page that has it already gets nothing.
     */
    public static function shared_part_styles( $html, $page_id ) {
        if ( false === strpos( $html, 'data-ais-part' ) || ! class_exists( 'AI_Site_Importer_Sections' )
            || ! preg_match_all( '/<[a-z]+\b[^>]*\bdata-ais-part=[^>]*>/i', $html, $roots ) ) {
            return '';
        }
        $own = null;
        $css = '';
        foreach ( $roots[0] as $tag ) {
            if ( ! preg_match( '/\bdata-ais-section="([a-z0-9-]+)"/', $tag, $id ) || ! preg_match( '/\bclass="(ais-[a-z0-9-]+)/', $tag, $class ) ) {
                continue;
            }
            if ( null === $own ) {
                $own = (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
            }
            if ( false !== strpos( $own, '/*ais-s:' . $id[1] . '*/' ) || false !== strpos( $own, '.' . $class[1] . '{' ) || false !== strpos( $own, '.' . $class[1] . ' ' ) ) {
                continue;
            }
            // v15.10.0: kept ready, because building the whole library for one header costs every visitor time.
            $kept = get_transient( 'smwp_css_' . $id[1] );
            if ( ! is_array( $kept ) || AI_SITE_IMPORTER_VERSION !== ( $kept[0] ?? '' ) ) {
                $section = AI_Site_Importer_Sections::get( $id[1] );
                $kept    = array( AI_SITE_IMPORTER_VERSION, $section ? (string) ( $section['css'] ?? '' ) : '' );
                set_transient( 'smwp_css_' . $id[1], $kept, WEEK_IN_SECONDS );
            }
            $css .= $kept[1];
        }
        return '' === $css ? '' : '<style id="ais-shared-part-css">' . $css . '</style>';
    }

    /** A rule for marked parts of a section, or the section itself, when setting $t is in use. */
    private static function rule( $t, $mark, $css ) {
        if ( null !== self::$used && ! isset( self::$used[ $t ] ) ) {
            return '';
        }
        $css = preg_replace( '/(;|$)/', '!important$1', rtrim( $css, ';' ) );
        $css = str_replace( ';;', ';', $css );
        return ':where([data-ais-look~=' . $t . '][data-ais-lk~=' . $mark . '],[data-ais-look~=' . $t . '] [data-ais-lk~=' . $mark . ']){' . $css . '}';
    }

    /** Settings in use on this page, or null for all of them (the editor). */
    private static $used = null;

    public static function css( $html = null ) {
        self::$used = null;
        if ( null !== $html && preg_match_all( '/\sdata-ais-look="([^"]*)"/', $html, $m ) ) {
            self::$used = array_flip( preg_split( '/\s+/', implode( ' ', $m[1] ) ) );
        }
        $r = '[data-ais-off]{display:none!important}'
            . ':where([data-ais-look~=bg]){background:var(--l-bg)!important}'
            . self::rule( 'ink', 't', 'color:var(--l-ink)' )
            . self::rule( 'ink', 'm', 'color:var(--l-mut)' )
            . self::rule( 'ink', 'x', 'background-image:none;-webkit-text-fill-color:currentColor' )
            . self::rule( 'acc', 'a', 'color:var(--l-acc)' )
            . self::rule( 'line', 'l', 'border-color:var(--l-line)' )
            . self::rule( 'edge', 'e', 'box-shadow:0 0 0 1px var(--l-edge)' )
            . self::rule( 'w', 'w', 'max-width:var(--l-w)' )
            . self::rule( 'r', 'r', 'border-radius:var(--l-r)' );
        $line_up = static function ( $on, $at ) {
        $r = '';
        foreach ( array( 'l' => array( 'left', 'flex-start', '0', 'auto' ), 'c' => array( 'center', 'center', 'auto', 'auto' ), 'r' => array( 'right', 'flex-end', 'auto', '0' ) ) as $k => $v ) {
            $r .= self::rule( $on . $k, 'h' . $at, 'text-align:' . $v[0] )
                . self::rule( $on . $k, 'il' . $at, 'text-align:left' ) . self::rule( $on . $k, 'ic' . $at, 'text-align:center' ) . self::rule( $on . $k, 'ir' . $at, 'text-align:right' )
                . self::rule( $on . $k, 'n' . $at, 'margin-left:' . $v[2] . ';margin-right:' . $v[3] )
                . self::rule( $on . $k, 'j' . $at, 'justify-content:' . $v[1] )
                . self::rule( $on . $k, 'k' . $at, 'align-items:' . $v[1] )
                . self::rule( $on . $k, 'g' . $at, 'justify-items:' . $v[1] );
        }
        return $r;
        };
        $r   .= $line_up( 'al-', '' );
        $side = array( 'pt' => 'top', 'pb' => 'bottom' );
        $tab  = $line_up( 'alt-', 't' );
        $pho  = $line_up( 'alp-', 'p' );
        foreach ( $side as $k => $s ) {
            // Set for computers only: tablets and phones follow in proportion.
            $r   .= self::rule( $k, 'p', "padding-$s:var(--l-$k)" );
            $tab .= self::rule( $k, 'p', "padding-$s:calc(var(--l-$k)*.8)" ) . self::rule( $k . 't', 'p', "padding-$s:var(--l-{$k}t)" );
            $pho .= self::rule( $k, 'p', "padding-$s:calc(var(--l-$k)*.6)" ) . self::rule( $k . 't', 'p', "padding-$s:calc(var(--l-{$k}t)*.75)" ) . self::rule( $k . 'p', 'p', "padding-$s:var(--l-{$k}p)" );
        }
        $r .= ':where([data-ais-look~=cl],[data-ais-look~=clt],[data-ais-look~=clp]) :where([data-ais-lk~=c]>*){min-width:0!important;overflow-wrap:anywhere}';
        $cols = 'grid-template-columns:repeat(var(--l-%s),minmax(0,1fr))';
        $r   .= '@media(min-width:1025px){' . self::rule( 'cl', 'c', sprintf( $cols, 'cl' ) ) . '}'
            . '@media(max-width:1024px){' . $tab . '}'
            . '@media(min-width:768px) and (max-width:1024px){' . self::rule( 'cl', 'c', sprintf( $cols, 'cla' ) ) . self::rule( 'clt', 'c', sprintf( $cols, 'clt' ) ) . '}'
            . '@media(max-width:767px){' . $pho . self::rule( 'clp', 'c', sprintf( $cols, 'clp' ) ) . '}';
        return $r;
    }
}
