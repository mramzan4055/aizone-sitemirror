<?php
/**
 * Makes a fake translation for testing: every text gets ‹ › around it.
 *
 *   php tests/tools/pseudo-mo.php ur /path/to/wordpress/wp-content/languages/plugins
 *
 * What still shows without ‹ › in the editor cannot be translated yet.
 */
if ( PHP_SAPI !== 'cli' || 3 > $argc ) {
    exit( "Usage: php pseudo-mo.php <locale> <folder>\n" );
}
$pot = file_get_contents( dirname( __DIR__, 2 ) . '/languages/ai-site-importer.pot' );
$un  = static fn( $s ) => stripcslashes( $s );
preg_match_all( '/^(?:msgctxt "(.*)"\n)?msgid "(.+)"\n(?:msgid_plural "(.*)"\n)?msgstr/m', $pot, $m, PREG_SET_ORDER );
$all = array( '' => "Content-Type: text/plain; charset=UTF-8\nPlural-Forms: nplurals=2; plural=(n != 1);\n" );
foreach ( $m as $e ) {
    $id = $un( $e[2] );
    $all[ ( '' !== $e[1] ? $un( $e[1] ) . "\4" : '' ) . $id . ( empty( $e[3] ) ? '' : "\0" . $un( $e[3] ) ) ] = "‹{$id}›" . ( empty( $e[3] ) ? '' : "\0‹" . $un( $e[3] ) . '›' );
}
ksort( $all, SORT_STRING );
$n   = count( $all );
$at  = 28 + 16 * $n;
$ids = $strs = $body = '';
foreach ( array_keys( $all ) as $k ) {
    $k     = (string) $k;
    $ids  .= pack( 'VV', strlen( $k ), $at + strlen( $body ) );
    $body .= $k . "\0";
}
foreach ( $all as $v ) {
    $strs .= pack( 'VV', strlen( $v ), $at + strlen( $body ) );
    $body .= $v . "\0";
}
is_dir( $argv[2] ) || mkdir( $argv[2], 0755, true );
file_put_contents( $argv[2] . "/ai-site-importer-{$argv[1]}.mo", pack( 'V7', 0x950412de, 0, $n, 28, 28 + 8 * $n, 0, 28 + 16 * $n ) . $ids . $strs . $body );
echo "$n texts\n";
