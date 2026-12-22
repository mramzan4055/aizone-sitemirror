<?php
/**
 * The CSS a shared header or footer needs, carried with it
 *
 * A downloaded template writes each page as a self-contained file: the markup
 * and the <style> that dresses it sit in the same document. So when one page's
 * header is adopted as the whole site's header, the markup travels and the
 * rules that style it do not. On a page that already had a header of its own
 * nothing looks wrong, because that page still carries its own copy of the
 * rules. On a page written without one - a standalone contact page, say - the
 * header arrives with no styling whatsoever, which is what an unstyled logo
 * the size of the viewport actually is.
 *
 * Copying the source page's whole stylesheet would fix that and break the rest
 * of the page, because two templates' resets and body rules would fight. So
 * only the rules the part itself uses are taken: a rule survives when one of
 * its selectors names a class or an id that appears inside the part. Bare
 * element selectors are deliberately dropped - `a { }` from another page has
 * no business restyling this one, and the page already has its own.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Part_Styles' ) ) {

class AI_Site_Importer_Part_Styles {

    /** Past this the subset is not a subset any more and is not worth storing. */
    const MAX_BYTES = 160000;

    /**
     * Everything a part needs to look right away from the page it came from.
     *
     * @param string $document Full source document (head and body).
     * @param string $markup   The header or footer that was taken from it.
     * @return array array( 'css' => string, 'links' => string[], 'probe' => string )
     */
    public static function extract( $document, $markup ) {
        $empty = array( 'css' => '', 'links' => array(), 'probe' => '' );

        $document = (string) $document;
        $markup   = (string) $markup;
        if ( '' === trim( $document ) || '' === trim( $markup ) ) {
            return $empty;
        }

        $tokens = self::tokens( $markup );
        if ( empty( $tokens ) ) {
            return $empty;
        }

        $css = self::keep( self::stylesheet_text( $document ), $tokens );
        if ( strlen( $css ) > self::MAX_BYTES ) {
            $css = '';
        }

        return array(
            'css'   => $css,
            'links' => self::links( $document ),
            'probe' => self::probe( $css, $tokens ),
            'js'    => self::scripts( $document, $tokens ),
        );
    }

    /**
     * Class and id names used anywhere inside the part.
     *
     * @return array<string,bool> keyed by ".name" / "#name" for O(1) lookup
     */
    private static function tokens( $markup ) {
        $tokens = array();

        if ( preg_match_all( '/\bclass\s*=\s*("|\')(.*?)\1/is', $markup, $m ) ) {
            foreach ( $m[2] as $value ) {
                foreach ( preg_split( '/\s+/', $value ) as $name ) {
                    $name = trim( $name );
                    if ( '' !== $name ) {
                        $tokens[ '.' . $name ] = true;
                    }
                }
            }
        }

        if ( preg_match_all( '/\bid\s*=\s*("|\')(.*?)\1/is', $markup, $m ) ) {
            foreach ( $m[2] as $value ) {
                $value = trim( $value );
                if ( '' !== $value ) {
                    $tokens[ '#' . $value ] = true;
                }
            }
        }

        return $tokens;
    }

    /**
     * The CSS text of every <style> block in the document.
     *
     * The plugin's own blocks are skipped: they are printed separately on
     * every render and would come back doubled.
     */
    private static function stylesheet_text( $document ) {
        $out = '';

        if ( preg_match_all( '#<style\b([^>]*)>(.*?)</style\s*>#is', $document, $m, PREG_SET_ORDER ) ) {
            foreach ( $m as $block ) {
                if ( false !== stripos( $block[1], 'id="ais-' ) || false !== stripos( $block[1], "id='ais-" ) ) {
                    continue;
                }
                $out .= $block[2] . "\n";
            }
        }

        return $out;
    }

    /**
     * Stylesheet, preconnect and prefetch tags - a template whose CSS is in a
     * real file rather than inline needs these instead.
     *
     * @return string[]
     */
    private static function links( $document ) {
        $links = array();

        if ( preg_match_all( '#<link\b[^>]*>#is', $document, $m ) ) {
            foreach ( $m[0] as $tag ) {
                if ( ! preg_match( '/rel\s*=\s*["\']?(stylesheet|preconnect|dns-prefetch)/i', $tag ) ) {
                    continue;
                }
                $links[ md5( $tag ) ] = $tag;
            }
        }

        return array_values( $links );
    }

    /**
     * The scripts that drive the part, from the page it came from.
     *
     * A header is markup and CSS and one more thing: the handful of lines
     * that open its menu. Those sit in a <script> on the source page, so a
     * page that received the header gets a button with nothing listening to
     * it - which is a mobile menu that cannot be opened.
     *
     * A script is taken when it names one of the part's own classes or ids,
     * the same test the CSS uses. Anything else belongs to the page it was
     * written for and is left there.
     *
     * @return string[]
     */
    private static function scripts( $document, $tokens ) {
        $kept = array();

        if ( ! preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $document, $m, PREG_SET_ORDER ) ) {
            return $kept;
        }

        $names = array();
        foreach ( array_keys( $tokens ) as $token ) {
            $bare = substr( $token, 1 );
            if ( strlen( $bare ) > 3 ) {
                $names[] = $bare;
            }
        }
        if ( empty( $names ) ) {
            return $kept;
        }

        foreach ( $m as $tag ) {
            $attrs = $tag[1];
            $body  = $tag[2];

            // A plugin's own editor scripts are added separately.
            if ( false !== stripos( $attrs, 'id="ais-' ) || false !== stripos( $attrs, 'ai-site-' ) ) {
                continue;
            }
            // Only inline code can be matched against the part; an external
            // file cannot be read here, and pulling in a whole bundle meant
            // for another page is how a script starts throwing on load.
            if ( preg_match( '/\bsrc\s*=/i', $attrs ) || '' === trim( $body ) ) {
                continue;
            }
            if ( strlen( $body ) > self::MAX_BYTES ) {
                continue;
            }

            foreach ( $names as $name ) {
                if ( false !== strpos( $body, $name ) ) {
                    $kept[ md5( $body ) ] = $body;
                    break;
                }
            }
        }

        return array_values( $kept );
    }

    /**
     * A selector that proves the rules are already present on a page, so the
     * page that supplied the part - and every other page that came with the
     * same stylesheet - is left exactly as it was.
     */
    private static function probe( $css, $tokens ) {
        foreach ( array_keys( $tokens ) as $token ) {
            if ( strlen( $token ) > 3 && false !== strpos( $css, $token ) ) {
                return $token;
            }
        }

        return '';
    }

    /* ---------------------------------------------------------------------
       The subsetter
       --------------------------------------------------------------------- */

    /**
     * Keep the rules that concern the part, and nothing else.
     */
    private static function keep( $css, $tokens ) {
        $css = self::strip_comments( $css );
        if ( '' === trim( $css ) ) {
            return '';
        }

        $kept      = '';
        $prologue  = '';
        $keyframes = array();

        foreach ( self::blocks( $css ) as $block ) {
            $prelude = trim( $block['prelude'] );
            if ( '' === $prelude ) {
                continue;
            }

            if ( '@' === $prelude[0] ) {
                $at = strtolower( preg_replace( '/^@([a-z-]*).*$/is', '$1', $prelude ) );

                // Conditional groups hold ordinary rules; recurse and keep the
                // group only when something inside it survived.
                if ( in_array( $at, array( 'media', 'supports', 'layer', 'container' ), true ) ) {
                    $inner = self::keep( $block['body'], $tokens );
                    if ( '' !== trim( $inner ) ) {
                        $kept .= $prelude . '{' . $inner . '}';
                    }
                    continue;
                }

                if ( 'keyframes' === $at || '-webkit-keyframes' === $at ) {
                    $keyframes[] = $block;
                    continue;
                }

                if ( 'font-face' === $at ) {
                    // Only the fonts the kept rules actually ask for, or a
                    // page would inherit every webfont the other one loaded.
                    $keyframes[] = $block;
                    continue;
                }

                if ( in_array( $at, array( 'import', 'charset', 'namespace' ), true ) ) {
                    // These are only valid before any rule. Emitted in place
                    // they are dropped by the browser, which is why the
                    // borrowed webfonts were never loading.
                    $prologue .= $block['raw'];
                }

                continue;
            }

            // Custom properties are what the kept rules resolve against, so
            // :root travels whenever it defines any.
            if ( false !== strpos( $prelude, ':root' ) ) {
                $vars = self::variable_declarations( $block['body'] );
                if ( '' !== $vars ) {
                    $kept .= ':root{' . $vars . '}';
                }
                continue;
            }

            if ( self::selector_matches( $prelude, $tokens ) ) {
                $kept .= $prelude . '{' . $block['body'] . '}';
            }
        }

        // Second pass: animations and fonts, kept only when something that
        // survived refers to them by name.
        foreach ( $keyframes as $block ) {
            if ( self::referenced( $block, $kept ) ) {
                $kept .= $block['prelude'] . '{' . $block['body'] . '}';
            }
        }

        return $prologue . $kept;
    }

    /**
     * True when any comma-separated selector names a class or id from the part.
     *
     * A selector with no class and no id at all never matches: element rules
     * belong to the page that wrote them.
     */
    private static function selector_matches( $selector, $tokens ) {
        foreach ( explode( ',', $selector ) as $one ) {
            if ( preg_match_all( '/([.#])(-?[A-Za-z_][A-Za-z0-9_-]*)/', $one, $m, PREG_SET_ORDER ) ) {
                foreach ( $m as $hit ) {
                    if ( isset( $tokens[ $hit[1] . $hit[2] ] ) ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Whether a @keyframes or @font-face block is named by the kept rules.
     */
    private static function referenced( $block, $kept ) {
        if ( '' === trim( $kept ) ) {
            return false;
        }

        $prelude = $block['prelude'];

        if ( false !== stripos( $prelude, 'font-face' ) ) {
            if ( ! preg_match( '/font-family\s*:\s*([^;}]+)/i', $block['body'], $m ) ) {
                return false;
            }
            $family = trim( $m[1], " \t\n\r\0\x0B\"'" );

            return ( '' !== $family && false !== stripos( $kept, $family ) );
        }

        $name = trim( preg_replace( '/^@[a-z-]+\s*/i', '', $prelude ) );

        return ( '' !== $name && false !== stripos( $kept, $name ) );
    }

    /**
     * The --custom-property lines of a declaration body, and only those.
     */
    private static function variable_declarations( $body ) {
        $out = '';

        foreach ( explode( ';', $body ) as $declaration ) {
            $declaration = trim( $declaration );
            if ( '' !== $declaration && 0 === strpos( $declaration, '--' ) ) {
                $out .= $declaration . ';';
            }
        }

        return $out;
    }

    /**
     * Split CSS into top-level blocks, counting braces so a nested rule or a
     * brace inside a string cannot end one early.
     *
     * @return array[] each array( 'prelude' => string, 'body' => string, 'raw' => string )
     */
    private static function blocks( $css ) {
        $blocks  = array();
        $length  = strlen( $css );
        $start   = 0;
        $i       = 0;

        while ( $i < $length ) {
            $char = $css[ $i ];

            if ( '"' === $char || "'" === $char ) {
                $i = self::skip_string( $css, $i );
                continue;
            }

            if ( ';' === $char ) {
                $raw = substr( $css, $start, $i - $start + 1 );
                if ( '' !== trim( $raw ) ) {
                    $blocks[] = array( 'prelude' => trim( substr( $raw, 0, -1 ) ), 'body' => '', 'raw' => $raw );
                }
                $i++;
                $start = $i;
                continue;
            }

            if ( '{' === $char ) {
                $prelude = substr( $css, $start, $i - $start );
                $depth   = 1;
                $j       = $i + 1;
                $open    = $j;

                while ( $j < $length && $depth > 0 ) {
                    $inner = $css[ $j ];
                    if ( '"' === $inner || "'" === $inner ) {
                        $j = self::skip_string( $css, $j );
                        continue;
                    }
                    if ( '{' === $inner ) {
                        $depth++;
                    } elseif ( '}' === $inner ) {
                        $depth--;
                    }
                    $j++;
                }

                $body     = substr( $css, $open, max( 0, $j - $open - 1 ) );
                $blocks[] = array(
                    'prelude' => trim( $prelude ),
                    'body'    => $body,
                    'raw'     => substr( $css, $start, $j - $start ),
                );

                $i     = $j;
                $start = $j;
                continue;
            }

            $i++;
        }

        return $blocks;
    }

    /**
     * Index just past the closing quote of the string starting at $i.
     */
    private static function skip_string( $css, $i ) {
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

    /**
     * Comments go before anything is parsed: a brace inside one would
     * otherwise open a block that never closes.
     */
    private static function strip_comments( $css ) {
        $out = preg_replace( '#/\*.*?\*/#s', '', (string) $css );

        return ( null === $out ) ? (string) $css : $out;
    }
}

}
