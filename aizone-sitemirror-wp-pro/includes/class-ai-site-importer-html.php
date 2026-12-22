<?php
/**
 * v15.9.0: finds elements in stored HTML by position, without rebuilding it.
 *
 * A DOM parser would rewrite every page it touches (attribute quotes, svg,
 * comments, block markers). Here the markup stays byte for byte the same and
 * only the piece that has to change is cut or replaced.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Html {

    const VOID = array( 'area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1, 'input' => 1, 'link' => 1, 'meta' => 1, 'param' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1 );

    /**
     * Every element: name, attrs (raw text), open, start, end, close (offsets)
     * and parent (index or -1). start..end is the content, open..close all of it.
     */
    public static function elements( $html ) {
        $found = array();
        $stack = array();
        if ( ! preg_match_all( '~<!--.*?-->|<(script|style|textarea|noscript|template)\b(?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*+>.*?</\1\s*>|<(/?)([a-zA-Z][a-zA-Z0-9:-]*)((?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*+)>~s', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
            return $found;
        }
        foreach ( $tags as $t ) {
            if ( empty( $t[3][0] ) ) {
                continue; // A comment, script or style: nothing to look at inside.
            }
            $name = strtolower( $t[3][0] );
            $at   = $t[0][1];
            $past = $at + strlen( $t[0][0] );
            if ( '/' === $t[2][0] ) {
                for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
                    if ( $found[ $stack[ $i ] ]['name'] === $name ) {
                        // Anything still open inside ends here too.
                        for ( $k = count( $stack ) - 1; $k > $i; $k-- ) {
                            $found[ $stack[ $k ] ]['end']   = $at;
                            $found[ $stack[ $k ] ]['close'] = $at;
                        }
                        $found[ $stack[ $i ] ]['end']   = $at;
                        $found[ $stack[ $i ] ]['close'] = $past;
                        array_splice( $stack, $i );
                        break;
                    }
                }
                continue;
            }
            $found[] = array(
                'name'   => $name,
                'attrs'  => $t[4][0],
                'open'   => $at,
                'start'  => $past,
                'end'    => $past,
                'close'  => $past,
                'parent' => $stack ? $stack[ count( $stack ) - 1 ] : -1,
            );
            if ( ! isset( self::VOID[ $name ] ) && '/' !== substr( rtrim( $t[4][0] ), -1 ) ) {
                $stack[] = count( $found ) - 1;
            }
        }
        foreach ( $stack as $i ) {
            $found[ $i ]['end']   = strlen( $html );
            $found[ $i ]['close'] = strlen( $html );
        }
        return $found;
    }

    /** One attribute of a raw attribute text, decoded, or null. */
    public static function attr( $attrs, $name ) {
        if ( ! preg_match( '~(?:^|\s)' . preg_quote( $name, '~' ) . '(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?(?=[\s/]|$)~i', $attrs, $m ) ) {
            return null;
        }
        return html_entity_decode( ( $m[1] ?? '' ) . ( $m[2] ?? '' ) . ( $m[3] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /** The raw attribute text with some attributes set; null removes one. */
    public static function with( $attrs, array $set ) {
        $tail = preg_match( '~\s*/\s*$~', $attrs, $m ) ? $m[0] : '';
        $attrs = $tail ? substr( $attrs, 0, -strlen( $tail ) ) : $attrs;
        foreach ( $set as $name => $value ) {
            $attrs = preg_replace( '~\s+' . preg_quote( $name, '~' ) . '(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?(?=[\s/]|$)~i', '', $attrs );
            if ( null !== $value ) {
                $attrs .= ' ' . $name . '="' . esc_attr( $value ) . '"';
            }
        }
        return $attrs . $tail;
    }

    /** Apply replacements given as array( from, to, text ); inner ones inside a removed part are dropped. */
    public static function splice( $html, array $cuts ) {
        usort( $cuts, static fn( $a, $b ) => $a[0] <=> $b[0] ?: $b[1] <=> $a[1] );
        $out = '';
        $at  = 0;
        foreach ( $cuts as $c ) {
            if ( $c[0] < $at ) {
                continue;
            }
            $out .= substr( $html, $at, $c[0] - $at ) . $c[2];
            $at   = $c[1];
        }
        return $out . substr( $html, $at );
    }
}
