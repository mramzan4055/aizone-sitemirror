<?php
/**
 * Rebuilds includes/js-texts.php and languages/ai-site-importer.pot.
 *
 *   php tests/tools/make-pot.php
 *
 * Run it after changing texts. PHP texts come from __(), _e(), esc_html__() and
 * so on; texts in assets/js are found as strings a person would read.
 */
if ( PHP_SAPI !== 'cli' ) {
    exit;
}
$root = dirname( __DIR__, 2 );

/* ---- 1. JavaScript texts ---- */
function human( $s ) {
    $s = trim( preg_replace( '/\s+/u', ' ', $s ) );
    if ( strlen( $s ) < 2 || strlen( $s ) > 400 || ! preg_match( '/\p{L}{2}/u', $s ) || preg_match( '~[{}\\\\]|\$\{|=>|https?:|^[.#\[*:@/&]|--|::|!important|\b(?:var|calc|rgba?|clamp|minmax|url|repeat)\(|^[a-z-]+:\s?\S|\w=\S~u', $s ) ) {
        return '';
    }
    $words = preg_match_all( '/\p{L}{2,}/u', $s );
    if ( preg_match( '/^\p{Lu}/u', $s ) ) {
        // "Save", "Used on", but not "ArrowLeft", "INPUT" or "DOMContentLoaded".
        return preg_match( '/^\p{Lu}[\p{Ll}\']+(?:$|[\s,.:!?…%()-])|^\p{Lu}\s|^(?:HTML|SEO|FAQ|URL|WhatsApp|WordPress|WooCommerce)\b/u', $s ) ? $s : '';
    }
    if ( preg_match( '/^[+"(“✓←→\d]/u', $s ) ) {
        return $words && preg_match( '/^[^a-z]*[+"(“✓←→]\s?\p{Lu}?\p{Ll}/u', $s ) ? $s : '';
    }
    if ( false === strpos( $s, ' ' ) ) {
        return '';
    }
    // Small letters: only real phrases, not CSS values, selectors or class lists.
    return $words > 1 && ! preg_match( '/\b(?:solid|dashed|ease|auto|border|flex|grid|center|left|right|top|bottom|none|inherit|sans|serif|nowrap|cover|ai-|ais-|sm-|px|fr)\b|[a-z]-[a-z]+ [a-z]|[>~]|^(?:use strict)$/', $s ) && preg_match( '/^[\p{L}\d ,.\'’:()?!-]+$/u', $s ) ? $s : '';
}
$found = array();
foreach ( glob( $root . '/assets/js/*.js' ) as $file ) {
    if ( preg_match( '~/(?:editor-texts|widgets|ais-forms|layout-guard|ai-site-importer-admin)\.js$~', $file ) ) {
        continue;
    }
    $js = file_get_contents( $file );
    preg_match_all( '~/\*.*?\*/|(?<![:"\'\\\\])//[^\n]*|\'((?:[^\'\\\\\n]|\\\\.)*)\'|"((?:[^"\\\\\n]|\\\\.)*)"|`((?:[^`\\\\]|\\\\.)*)`~s', $js, $m, PREG_SET_ORDER );
    foreach ( $m as $x ) {
        $s = ( $x[1] ?? '' ) . ( $x[2] ?? '' ) . ( $x[3] ?? '' );
        if ( '' === $s ) {
            continue;
        }
        $s = preg_replace_callback( '/\\\\u([0-9a-fA-F]{4})/', static fn( $u ) => mb_chr( hexdec( $u[1] ), 'UTF-8' ), $s );
        $s = str_replace( array( "\\'", '\\"', '\\n' ), array( "'", '"', ' ' ), $s );
        $parts = array();
        if ( preg_match( '/<\/?[a-z]|>/i', $s ) ) {
            // Markup: the words between tags and in the attributes people see.
            preg_match_all( '~(?:^|>)([^<>]+)(?:<|$)~', $s, $t );
            preg_match_all( '~\b(?:title|placeholder|aria-label|label|alt)="([^"]+)"~', $s, $a );
            $parts = array_merge( $t[1], $a[1] );
        } else {
            $parts[] = $s;
        }
        foreach ( $parts as $p ) {
            $p = human( html_entity_decode( $p, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            if ( '' !== $p ) {
                $found[ $p ][ 'assets/js/' . basename( $file ) ] = 1;
            }
        }
    }
}
/* Admin screens written before 15.9.0 print some words without gettext; the same script translates them there. */
foreach ( array( 'includes/classes/class-ai-site-importer-admin.php', 'includes/class-ai-site-importer-chrome.php', 'includes/class-ai-site-importer-post-templates.php', 'includes/views/home.php', 'includes/views/dashboard.php' ) as $rel ) {
    $src = file_get_contents( $root . '/' . $rel );
    $src = preg_replace( '~<(script|style)\b.*?</\1>~s', '', $src );
    // What is printed by PHP inside the markup is a value, never part of a text.
    $src = preg_replace( '~<\?php.*?\?>|<\?=.*?\?>~s', '<b>', $src );
    preg_match_all( '~>\s*([^<>\'$]{3,400}?)\s*<~', $src, $t );
    foreach ( $t[1] as $p ) {
        $p = human( html_entity_decode( $p, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' !== $p && preg_match( '/^\p{Lu}/u', $p ) && ! preg_match( '/[;()]\s*$|\breturn\b|->|\?\?/', $p ) ) {
            $found[ $p ][ $rel ] = 1;
        }
    }
}
foreach ( array( 'on computer', 'on tablet', 'on phone' ) as $p ) {
    $found[ $p ]['assets/js/editor-screens-panel.js'] = 1;
}
/* Names of sections, layouts and themes. */
foreach ( array_merge( glob( $root . '/includes/class-ai-site-importer-sections*.php' ), array( $root . '/includes/class-ai-site-importer-builder.php' ) ) as $file ) {
    $src = file_get_contents( $file );
    preg_match_all( "~'(?:name|description|label)'\s*=>\s*'((?:[^'\\\\]|\\\\.)*)'~", $src, $t );
    $texts = $t[1];
    foreach ( array( 'groups', 'name_map', 'group_map', 'fonts', 'themes', 'motions', 'layouts' ) as $fn ) {
        if ( preg_match( '~function ' . $fn . '\(\) \{(.*?)\n    \}~s', $src, $b ) ) {
            preg_match_all( "~'((?:[^'\\\\]|\\\\.)*)'~", $b[1], $t );
            $texts = array_merge( $texts, $t[1] );
        }
    }
    foreach ( $texts as $p ) {
        $p = human( str_replace( "\\'", "'", $p ) );
        if ( '' !== $p && preg_match( '/^\p{Lu}/u', $p ) ) {
            $found[ $p ][ 'includes/' . basename( $file ) ] = 1;
        }
    }
}
ksort( $found );
$php = "<?php\n/**\n * Texts of the editor's JavaScript, for translators. Made by tests/tools/make-pot.php; do not edit.\n */\ndefined( 'ABSPATH' ) || exit;\n\nreturn array(\n";
foreach ( array_keys( $found ) as $s ) {
    $q    = "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $s ) . "'";
    $php .= "    $q => __( $q, 'ai-site-importer' ),\n";
}
file_put_contents( $root . '/includes/js-texts.php', $php . ");\n" );

/* ---- 2. The .pot ---- */
$calls = array( '__' => 1, '_e' => 1, 'esc_html__' => 1, 'esc_html_e' => 1, 'esc_attr__' => 1, 'esc_attr_e' => 1, '_x' => 'c', '_ex' => 'c', 'esc_html_x' => 'c', 'esc_attr_x' => 'c', '_n' => 'n' );
$pot   = array();
$other = array();
$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
$list  = array();
foreach ( $files as $f ) {
    $rel = substr( $f->getPathname(), strlen( $root ) + 1 );
    if ( 'php' === $f->getExtension() && 0 !== strpos( $rel, 'tests/' ) ) {
        $list[] = $rel;
    }
}
sort( $list );
foreach ( $list as $rel ) {
    $tok     = token_get_all( file_get_contents( $root . '/' . $rel ) );
    $comment = '';
    for ( $i = 0, $n = count( $tok ); $i < $n; $i++ ) {
        if ( is_array( $tok[ $i ] ) && T_COMMENT === $tok[ $i ][0] && false !== stripos( $tok[ $i ][1], 'translators:' ) ) {
            $comment = trim( preg_replace( '~^/\*+\s*|\s*\*/$|^//\s*~', '', $tok[ $i ][1] ) );
        }
        if ( ! is_array( $tok[ $i ] ) || ! in_array( $tok[ $i ][0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) || ! isset( $calls[ ltrim( $tok[ $i ][1], '\\' ) ] ) ) {
            continue;
        }
        $kind = $calls[ ltrim( $tok[ $i ][1], '\\' ) ];
        $line = $tok[ $i ][2];
        $args = array( '' );
        $okay = true;
        $deep = 0;
        for ( $k = $i + 1; $k < $n; $k++ ) {
            $c = $tok[ $k ];
            if ( is_array( $c ) && T_WHITESPACE === $c[0] ) {
                continue;
            }
            if ( '(' === $c ) {
                $deep++;
                continue;
            }
            if ( ')' === $c ) {
                if ( 0 === --$deep ) {
                    break;
                }
                continue;
            }
            if ( 0 === $deep ) {
                $okay = false;
                break;
            }
            if ( ',' === $c && 1 === $deep ) {
                $args[] = '';
            } elseif ( is_array( $c ) && T_CONSTANT_ENCAPSED_STRING === $c[0] && 1 === $deep ) {
                $args[ count( $args ) - 1 ] .= "'" === $c[1][0] ? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), substr( $c[1], 1, -1 ) ) : stripcslashes( substr( $c[1], 1, -1 ) );
            }
        }
        $domain = end( $args );
        if ( ! $okay || '' === $args[0] ) {
            continue;
        }
        if ( 'ai-site-importer' !== $domain ) {
            $other[] = "$rel:$line " . substr( $args[0], 0, 50 );
            continue;
        }
        $key = ( 'c' === $kind ? $args[1] . "\4" : '' ) . $args[0];
        if ( ! isset( $pot[ $key ] ) ) {
            $pot[ $key ] = array( 'id' => $args[0], 'plural' => 'n' === $kind ? $args[1] : '', 'context' => 'c' === $kind ? $args[1] : '', 'at' => array(), 'note' => '' );
        }
        if ( 'n' === $kind ) {
            $pot[ $key ]['plural'] = $args[1];
        }
        $pot[ $key ]['note'] = $pot[ $key ]['note'] ?: $comment;
        $comment             = '';
        foreach ( 'includes/js-texts.php' === $rel ? array_keys( $found[ $args[0] ] ?? array( $rel => 1 ) ) : array( "$rel:$line" ) as $where ) {
            $pot[ $key ]['at'][ $where ] = 1;
        }
    }
}
preg_match( '/^ \* Version:\s*(\S+)/m', file_get_contents( $root . '/ai-site-importer-pro.php' ), $v );
$q   = static fn( $s ) => '"' . str_replace( array( '\\', '"', "\n", "\t" ), array( '\\\\', '\\"', '\\n', '\\t' ), $s ) . '"';
$out = "# AI Zone SiteMirror WordPress Pro. Translations go in the same folder as ai-site-importer-<locale>.po and .mo\nmsgid \"\"\nmsgstr \"\"\n\"Project-Id-Version: AI Zone SiteMirror WordPress Pro " . ( $v[1] ?? '' ) . "\\n\"\n\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Content-Transfer-Encoding: 8bit\\n\"\n\"X-Domain: ai-site-importer\\n\"\n";
foreach ( $pot as $e ) {
    $out .= "\n" . ( $e['note'] ? '#. ' . str_replace( "\n", ' ', $e['note'] ) . "\n" : '' ) . '#: ' . implode( ' ', array_slice( array_keys( $e['at'] ), 0, 6 ) ) . "\n"
        . ( preg_match( '/%(?:\d+\$)?[sd]/', $e['id'] ) ? "#, php-format\n" : '' )
        . ( '' !== $e['context'] ? 'msgctxt ' . $q( $e['context'] ) . "\n" : '' ) . 'msgid ' . $q( $e['id'] ) . "\n"
        . ( '' !== $e['plural'] ? 'msgid_plural ' . $q( $e['plural'] ) . "\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n" : "msgstr \"\"\n" );
}
is_dir( $root . '/languages' ) || mkdir( $root . '/languages' );
file_put_contents( $root . '/languages/ai-site-importer.pot', $out );
echo count( $found ) . ' texts in JavaScript, ' . count( $pot ) . " in the .pot\n";
foreach ( array_slice( $other, 0, 20 ) as $o ) {
    echo "without our text domain: $o\n";
}
echo count( $other ) . " without our text domain\n";
