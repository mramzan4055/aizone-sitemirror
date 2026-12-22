<?php
/**
 * Get the page's CSS into the head, before anything is painted
 *
 * These imported documents keep their stylesheets in the body, next to the
 * markup each one dresses. Measured on a real imported homepage: 174 bytes of
 * CSS in the <head> and 123,004 bytes spread through the body in twelve
 * blocks, the last of them ending at 98% of the document.
 *
 * A browser paints as it parses. The first content sits at byte 525, so it is
 * drawn with almost no CSS and then redrawn as each block arrives - which is
 * the flash of unstyled text, and on a slow connection it is not brief.
 *
 * Moving those blocks into the head fixes it outright: every rule is parsed
 * before the first pixel. Their order relative to each other is kept, and
 * they still land after whatever the head already had, so the cascade is
 * exactly what the document always described.
 *
 * While the CSS is in hand it is also compressed - comments and the
 * whitespace between rules are dead weight in an inline block, and identical
 * blocks repeated across a page are dropped to one.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Style_Hoist' ) ) {

class AI_Site_Importer_Style_Hoist {

    /**
     * Pull the body's style blocks out and hand them back for the head.
     *
     * @param string $body_html The rendered body markup.
     * @return array array( 'body' => string, 'css' => string, 'saved' => int )
     */
    public static function extract( $body_html ) {
        $body_html = (string) $body_html;
        $result    = array( 'body' => $body_html, 'css' => '', 'saved' => 0 );

        if ( false === stripos( $body_html, '<style' ) ) {
            return $result;
        }

        // A <style> inside <noscript> is meant for the no-JavaScript case
        // only, and one inside <template> is inert until cloned. Neither
        // should be hoisted, so those regions are held aside while the rest
        // is scanned and put back untouched afterwards.
        $held  = array();
        $body  = self::hold_regions( $body_html, $held );

        $blocks = array();
        $seen   = array();
        $before = 0;

        $body = preg_replace_callback(
            '#<style\b([^>]*)>(.*?)</style\s*>#is',
            function ( $m ) use ( &$blocks, &$seen, &$before ) {
                // The plugin prints its own blocks in the head already.
                if ( false !== stripos( $m[1], 'id="ais-' ) ) {
                    return $m[0];
                }
                // A media-specific block is left where it is rather than
                // guessed at; print or speech CSS is not what is flashing.
                if ( preg_match( '/\bmedia\s*=/i', $m[1] ) ) {
                    return $m[0];
                }

                $before += strlen( $m[0] );

                $css = self::compress( $m[2] );
                if ( '' !== $css ) {
                    $key = md5( $css );
                    if ( ! isset( $seen[ $key ] ) ) {
                        $seen[ $key ] = true;
                        $blocks[]     = $css;
                    }
                }

                return '';
            },
            $body
        );

        if ( null === $body || empty( $blocks ) ) {
            return $result;
        }

        $css = self::lead_with_imports( implode( "\n", $blocks ) );

        $result['body']  = self::restore_regions( $body, $held );
        $result['css']   = $css;
        $result['saved'] = max( 0, $before - strlen( $css ) );

        return $result;
    }

    /**
     * Move every @import to the front of the sheet.
     *
     * A page's CSS arrives as a dozen separate blocks and several of them
     * open with an @import. Joined end to end, all but the first land after
     * other rules - and an @import that is not at the top of a stylesheet is
     * ignored outright, so the webfonts would quietly stop loading.
     *
     * Only depth-zero statements are moved; an @import cannot legally appear
     * inside a block, and anything that looks like one there is left alone.
     */
    private static function lead_with_imports( $css ) {
        if ( false === stripos( $css, '@import' ) ) {
            return $css;
        }

        $imports = array();
        $out     = '';
        $depth   = 0;
        $length  = strlen( $css );
        $i       = 0;

        while ( $i < $length ) {
            $char = $css[ $i ];

            if ( '"' === $char || "'" === $char ) {
                $end  = self::string_end( $css, $i );
                $out .= substr( $css, $i, $end - $i );
                $i    = $end;
                continue;
            }

            if ( '{' === $char ) {
                $depth++;
            } elseif ( '}' === $char ) {
                $depth = max( 0, $depth - 1 );
            }

            if ( 0 === $depth && '@' === $char && 0 === substr_compare( $css, '@import', $i, 7, true ) ) {
                $end = self::statement_end( $css, $i );
                $statement = trim( substr( $css, $i, $end - $i ) );
                if ( '' !== $statement ) {
                    $imports[ md5( $statement ) ] = $statement;
                }
                $i = $end;
                continue;
            }

            $out .= $char;
            $i++;
        }

        if ( empty( $imports ) ) {
            return $css;
        }

        return implode( '', array_values( $imports ) ) . ltrim( $out );
    }

    /**
     * Index just past the semicolon that ends an at-statement.
     */
    private static function statement_end( $css, $i ) {
        $length = strlen( $css );

        while ( $i < $length ) {
            $char = $css[ $i ];

            if ( '"' === $char || "'" === $char ) {
                $i = self::string_end( $css, $i );
                continue;
            }
            if ( ';' === $char ) {
                return $i + 1;
            }
            // Malformed - never let it run past the first rule.
            if ( '{' === $char ) {
                return $i;
            }
            $i++;
        }

        return $length;
    }

    /**
     * Replace <noscript> and <template> regions with placeholders.
     */
    private static function hold_regions( $html, &$held ) {
        $held = array();

        return preg_replace_callback(
            '#<(noscript|template)\b[^>]*>.*?</\1\s*>#is',
            function ( $m ) use ( &$held ) {
                $token          = '<!--ais-hold-' . count( $held ) . '-->';
                $held[ $token ] = $m[0];

                return $token;
            },
            $html
        );
    }

    private static function restore_regions( $html, $held ) {
        return empty( $held ) ? $html : strtr( $html, $held );
    }

    /**
     * Shrink a stylesheet without changing a single rule.
     *
     * Deliberately cautious. Whitespace is collapsed rather than removed
     * around every symbol, because a space is meaningful next to a colon:
     * "a :hover" and "a:hover" select different things, and a minifier that
     * does not know which one it is looking at will silently break a theme.
     */
    public static function compress( $css ) {
        $css = (string) $css;
        if ( '' === trim( $css ) ) {
            return '';
        }

        $out    = '';
        $length = strlen( $css );
        $i      = 0;

        while ( $i < $length ) {
            $char = $css[ $i ];

            // A comment, unless it is the "/*!" kind, which by convention
            // carries a licence and is kept.
            if ( '/' === $char && $i + 1 < $length && '*' === $css[ $i + 1 ] ) {
                $keep = ( $i + 2 < $length && '!' === $css[ $i + 2 ] );
                $end  = strpos( $css, '*/', $i + 2 );
                if ( false === $end ) {
                    break;
                }
                if ( $keep ) {
                    $out .= substr( $css, $i, $end + 2 - $i );
                }
                $i = $end + 2;
                continue;
            }

            // Strings pass through exactly as written.
            if ( '"' === $char || "'" === $char ) {
                $end  = self::string_end( $css, $i );
                $out .= substr( $css, $i, $end - $i );
                $i    = $end;
                continue;
            }

            if ( ctype_space( $char ) ) {
                $j = $i;
                while ( $j < $length && ctype_space( $css[ $j ] ) ) {
                    $j++;
                }
                // Whitespace next to a brace, semicolon or comma never
                // carries meaning; anywhere else one space is kept.
                $prev = ( '' === $out ) ? '' : substr( $out, -1 );
                $next = ( $j < $length ) ? $css[ $j ] : '';
                if ( '' !== $prev && false === strpos( '{};,', $prev )
                    && '' !== $next && false === strpos( '{};,', $next ) ) {
                    $out .= ' ';
                }
                $i = $j;
                continue;
            }

            if ( '}' === $char ) {
                // A semicolon before a closing brace is redundant.
                $out = rtrim( $out );
                if ( ';' === substr( $out, -1 ) ) {
                    $out = substr( $out, 0, -1 );
                }
            }

            $out .= $char;
            $i++;
        }

        return trim( $out );
    }

    /**
     * Index just past the closing quote of the string starting at $i.
     */
    private static function string_end( $css, $i ) {
        $quote  = $css[ $i ];
        $length = strlen( $css );
        $j      = $i + 1;

        while ( $j < $length ) {
            if ( '\\' === $css[ $j ] ) {
                $j += 2;
                continue;
            }
            if ( $css[ $j ] === $quote ) {
                return $j + 1;
            }
            $j++;
        }

        return $length;
    }
}

}
