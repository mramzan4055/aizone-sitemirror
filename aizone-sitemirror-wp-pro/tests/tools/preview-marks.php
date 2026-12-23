<?php // Only for tests/tools/make-previews.py: marks prices, so a preview can show them in the shop's own currency.
if ( isset( $_COOKIE['smwpsnap'] ) ) {
    add_filter( 'woocommerce_currency_symbol', static fn() => 'SMXCUR', 999 );
    add_filter( 'formatted_woocommerce_price', static fn( $f, $p ) => 'SMXP' . (float) $p . 'E', 999, 2 );
    add_filter( 'pre_option_blogname', static fn() => 'SMXNAME', 999 );
}
