<?php
/**
 * Server tests. Run on a TEST website, never on a live one: they create and delete pages and users.
 *
 *   php tests/php/run.php /path/to/wordpress
 *
 * No PHPUnit needed. Prints every failure and ends with exit code 1 if there is one.
 */
if ( PHP_SAPI !== 'cli' || empty( $argv[1] ) || ! is_file( $argv[1] . '/wp-load.php' ) ) {
    fwrite( STDERR, "Usage: php run.php /path/to/wordpress\n" );
    exit( 2 );
}
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';

$ok = $bad = 0;
function t( $name, $pass, $seen = '' ) {
    global $ok, $bad;
    if ( $pass ) {
        $ok++;
    } else {
        $bad++;
        echo 'FAIL ' . $name . ( '' === $seen ? '' : "\n     " . ( is_string( $seen ) ? $seen : wp_json_encode( $seen ) ) ) . "\n";
    }
}
$trash = array();
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
function person( $role ) {
    $old = get_user_by( 'login', 'smwp_test_' . $role );
    return $old ? $old->ID : wp_insert_user( array( 'user_login' => 'smwp_test_' . $role, 'user_pass' => wp_generate_password(), 'role' => $role ) );
}
$H = 'AI_Site_Importer_Html';
$L = 'AI_Site_Importer_Live';
$A = 'AI_Site_Importer_Access';
$S = 'AI_Site_Importer_Site_Style';

/* ---- Finding elements ---- */
$html = '<!-- wp:html --><div class="a" title="x > y"><p>One<br>two</p><img src="data:image/svg+xml,%3Csvg%3E" alt=\'q"q\'><script>if(a<b){"</div>"}</script><section><div>in</div></section></div><!-- /wp:html -->';
$el   = $H::elements( $html );
t( 'names', array( 'div', 'p', 'br', 'img', 'section', 'div' ) === array_column( $el, 'name' ), array_column( $el, 'name' ) );
t( 'whole element', '<!-- wp:html -->' . '<!-- /wp:html -->' === substr( $html, 0, $el[0]['open'] ) . substr( $html, $el[0]['close'] ) );
t( 'attr with >', 'x > y' === $H::attr( $el[0]['attrs'], 'title' ) );
t( 'attr single quotes', 'q"q' === $H::attr( $el[3]['attrs'], 'alt' ) );
t( 'attr name is exact', null === $H::attr( ' data-src="1"', 'src' ) );
t( 'with() replaces and escapes', ' class="b" src="a&quot;b"' === $H::with( ' src="1" class="b"', array( 'src' => 'a"b' ) ), $H::with( ' src="1" class="b"', array( 'src' => 'a"b' ) ) );
t( 'unclosed element ends with its parent', '<p>open' === substr( '<div><p>open</div><i>x</i>', 5, 7 ) && 12 === $H::elements( '<div><p>open</div><i>x</i>' )[1]['close'] );

/* ---- Conditions ---- */
wp_set_current_user( 0 );
$page = '<h1>Hi</h1><section data-sm-if="login:in"><div>secret <section>deep</section></div></section><p data-sm-if="login:out">guest</p><p data-sm-if="nonsense:1">never</p><i>end</i>';
t( 'guest', '<h1>Hi</h1><p>guest</p><i>end</i>' === $L::conditions( $page ), $L::conditions( $page ) );
wp_set_current_user( $admin );
t( 'logged in', false !== strpos( $L::conditions( $page ), 'secret' ) && false === strpos( $L::conditions( $page ), 'guest' ) && false === strpos( $L::conditions( $page ), 'data-sm-if' ) );
t( 'role yes', $L::allowed( 'login:in;role:editor,administrator' ) );
t( 'role no', ! $L::allowed( 'login:in;role:editor' ) );
t( 'for guests, whoever asks', false === strpos( $L::for_guests( $page ), 'secret' ) );
$GLOBALS['ai_site_importer_rendering_page_id'] = 77;
t( 'page', $L::allowed( 'page:12,77' ) && ! $L::allowed( 'page:12' ) && ! $L::allowed( 'notpage:77' ) && $L::allowed( 'notpage:12' ) );
unset( $GLOBALS['ai_site_importer_rendering_page_id'] );
t( 'language', $L::allowed( 'lang:' . $L::language() ) && ! $L::allowed( 'lang:xx' ) );
add_filter( 'smwp_condition', static fn( $r, $n, $v ) => 'weekday' === $n ? 'monday' === $v : $r, 10, 3 );
t( 'own condition', $L::allowed( 'weekday:monday' ) && ! $L::allowed( 'weekday:friday' ) );

/* ---- Dynamic content ---- */
$id      = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Tom & Co', 'post_author' => $admin, 'post_content' => 'x' ) );
$trash[] = $id;
add_post_meta( $id, 'phone', '+92 300 1234567' );
add_post_meta( $id, 'photo', 'https://example.org/a.jpg' );
add_post_meta( $id, 'bad', 'javascript:alert(1)' );
add_post_meta( $id, 'code', '<script>x</script>5 < 6' );
add_post_meta( $id, '_secret', 'hidden' );
$f = static fn( $h ) => $L::fill( $h, $id );
t( 'title escaped', '<h1 data-sm-field="title">Tom &amp; Co</h1>' === $f( '<h1 data-sm-field="title">old</h1>' ), $f( '<h1 data-sm-field="title">old</h1>' ) );
t( 'custom field', false !== strpos( $f( '<p data-sm-field="meta:phone" data-sm-else="">x</p>' ), '>+92 300 1234567<' ) );
t( 'markup in a field is text', false === strpos( $f( '<p data-sm-field="meta:code" data-sm-else="">x</p>' ), '<script' ) );
t( 'fallback', false !== strpos( $f( '<p data-sm-field="meta:none" data-sm-else="Call us">x</p>' ), '>Call us<' ) );
t( 'empty, no fallback: left out', 'ab' === $f( 'a<p data-sm-field="meta:none" data-sm-else="">x</p>b' ) );
t( 'set before 15.9.0: element stays', 'a<p data-sm-field="meta:none"></p>b' === $f( 'a<p data-sm-field="meta:none">x</p>b' ) );
t( 'private field refused', false === strpos( $f( '<p data-sm-field="meta:_secret" data-sm-else="">x</p>' ), 'hidden' ) );
t( 'phone link', false !== strpos( $f( '<a class="b" href="#" data-sm-link="meta:phone">Call</a>' ), 'href="tel:+923001234567"' ), $f( '<a class="b" href="#" data-sm-link="meta:phone">Call</a>' ) );
t( 'script link refused', false === strpos( $f( '<a href="#" data-sm-link="meta:bad">x</a>' ), 'javascript' ) );
t( 'picture', false !== strpos( $f( '<img src="old.jpg" srcset="o 1x" sizes="9px" data-sm-pic="meta:photo" alt="">' ), 'src="https://example.org/a.jpg"' ) && false === strpos( $f( '<img src="old.jpg" srcset="o 1x" data-sm-pic="meta:photo">' ), 'srcset' ) );
t( 'no featured picture: own picture stays', '<img src="old.jpg" data-sm-pic="featured">' === $f( '<img src="old.jpg" data-sm-pic="featured">' ) );
add_filter( 'smwp_dynamic_value', static fn( $v, $k ) => 'myplugin:hours' === $k ? '9 to 5' : $v, 10, 2 );
t( 'value of another plugin', false !== strpos( $f( '<p data-sm-field="myplugin:hours">x</p>' ), '>9 to 5<' ) );
$keys = array_column( $L::choices( $id )['text'], 0 );
t( 'list of fields', in_array( 'meta:phone', $keys, true ) && ! in_array( 'meta:_secret', $keys, true ), $keys );
if ( function_exists( 'get_field' ) ) {
    t( 'ACF value', '' !== $L::text( 'acf:phone', $id ) );
}

/* ---- Words and pictures only ---- */
$page = '<!-- wp:html --><section class="s" style="color:red"><h1>Big <em class="g">title</em></h1><div class="box"><p>First</p><p>Second</p></div><a class="btn" href="/x">Go</a><a href="/card"><img src="a.jpg" class="r" width="10" height="5" alt="A"></a><div data-ais-global="5"><p>shared</p></div><style>.s{}</style><form><input name="n"></form></section><!-- /wp:html -->';
$p    = $A::pieces( $page );
$kind = array_map( static fn( $x ) => $x['name'] . ':' . $x['kind'], array_values( $p ) );
t( 'pieces', array( 'h1:text', 'p:text', 'p:text', 'a:text', 'a:link', 'img:pic' ) === $kind, $kind );
$n = array_keys( $p );
t( 'nothing sent, nothing changed', $page === $A::apply( $page, array() )[0] );
list( $new, $c ) = $A::apply( $page, array( $n[0] => array( 'h' => 'New <em class="g">word</em> <b onclick="x()">b</b><script>1</script>' ), $n[2] => array( 'h' => 'Deuxième & <i style="position:fixed">x</i>' ), $n[3] => array( 'h' => 'Go now', 'u' => 'javascript:1' ), $n[4] => array( 'u' => 'https://a.b/?q=1&r=2' ) ) );
t( 'words', false !== strpos( $new, '<h1>New <em class="g">word</em> <b>b</b></h1>' ), $new );
t( 'styling cannot be added', false === strpos( $new, 'position' ) && false === strpos( $new, 'onclick' ) && false === strpos( $new, 'script>' ) );
t( 'bad address dropped', false === strpos( $new, 'javascript' ) && false !== strpos( $new, '>Go now</a>' ) );
t( 'good address', false !== strpos( $new, 'href="https://a.b/?q=1&' ), $new );
t( 'the rest is untouched', false !== strpos( $new, '<div data-ais-global="5"><p>shared</p></div><style>.s{}</style><form><input name="n"></form></section><!-- /wp:html -->' ) && 4 === $c );
t( 'unknown numbers are ignored', $page === $A::apply( $page, array( 999 => array( 'h' => 'x' ), 0 => array( 'h' => 'whole page' ), 'zz' => 'x' ) )[0] );
t( 'emptied words are ignored', $page === $A::apply( $page, array( $n[1] => array( 'h' => ' <b></b>' ) ) )[0] );
t( 'a picture that is no picture', $page === $A::apply( $page, array( $n[5] => array( 'id' => $id ) ) )[0] );
t( 'numbers stay when words change', array_keys( $A::pieces( $new ) ) !== array() );

$ed  = person( 'editor' );
$sub = person( 'contributor' );
$was = get_option( $A::OPTION );
delete_option( $A::OPTION );
wp_set_current_user( $ed );
t( 'nobody else by default', ! $A::any() && ! $A::full() );
update_option( $A::OPTION, array( 'editor' => 'full', 'contributor' => 'content' ) );
wp_set_current_user( 0 );
wp_set_current_user( $ed );
t( 'editor: full', $A::full() && ! $A::content_only() );
wp_set_current_user( $sub );
t( 'contributor: words only', $A::any() && ! $A::full() && $A::content_only() && ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_pages' ) );
update_option( $A::OPTION, array( 'contributor' => 'full' ) );
t( 'full without page code rights stays words only', ! $A::full() && $A::any() );
wp_set_current_user( $admin );
t( 'administrator', $A::full() && current_user_can( 'smwp_edit' ) );
false === $was ? delete_option( $A::OPTION ) : update_option( $A::OPTION, $was );

/* ---- Site style ---- */
$css = '.ais-s-x{padding:104px 0;border-radius:18px}.ais-s-x h2{font-size:clamp(28px,4vw,48px)}.ais-s-x p{font-size:16px;padding:8px 0}.ais-s-x .c{border-radius:50%}@media(max-width:600px){.ais-s-x{padding:70px 20px 90px}}.own{padding:200px 0}@keyframes k{to{padding:99px}}';
$all = array( 'round' => .5, 'space' => .8, 'head' => 1.2, 'text' => 1.1 );
$r   = $S::rules( $css, $all );
t( 'space', false !== strpos( $r, '.ais-s-x{padding:calc(104px*var(--ais-x-space)) 0;border-radius:calc(18px*var(--ais-x-round))}' ), $r );
t( 'heading', false !== strpos( $r, 'font-size:calc(clamp(28px,4vw,48px)*var(--ais-x-head))' ), $r );
t( 'small paddings, circles and other rules stay', false === strpos( $r, '8px*var(--ais-x-space)' . ')  0;' ) && false === strpos( $r, '50%' ) && false === strpos( $r, '.own' ) && false === strpos( $r, '99px' ), $r );
t( 'phone', false !== strpos( $r, '@media(max-width:600px){.ais-s-x{padding:calc(70px*var(--ais-x-space)) 20px calc(90px*var(--ais-x-space))}}' ), $r );
t( 'limits', 2.0 === $S::clean( array( 'round' => 99 ) )['round'] && 1.0 === $S::clean( array( 'head' => 'x' ) )['head'] );
$keep = get_option( $S::OPTION );
delete_option( $S::OPTION );
t( 'as designed prints nothing', '' === $S::head( '<style>' . $css . '</style>' ) );
false === $keep || update_option( $S::OPTION, $keep );

/* ---- Shared sections ---- */
$G       = 'AI_Site_Importer_Globals';
$gid     = $G::save( 'Test band', '<div><p data-sm-prop="p1">Main</p></div>', '.a{}' );
$trash[] = $gid;
$v       = $G::save_variant( $gid, 'Dark \\ "x"', '<div class="dark"><p data-sm-prop="p1">Dark</p></div>', '.b{}' );
t( 'version stored', '' !== $v && 'Dark \\ "x"' === $G::variants( $gid )[ $v ]['name'], $G::variants( $gid ) );
$own  = base64_encode( wp_json_encode( array( 'p1' => array( 'h' => 'Mine' ) ) ) );
$body = '<div data-ais-global="' . $gid . '"></div><div data-ais-global="' . $gid . '" data-ais-variant="' . $v . '" data-sm-props="' . $own . '"></div><div data-ais-global="' . $gid . '" data-ais-variant="gone"></div>';
$out  = $G::render_globals( $body );
t( 'main, version with own words, unknown version', 1 === substr_count( $out, 'class="dark"' ) && false !== strpos( $out, '>Mine<' ) && 2 === substr_count( $out, '>Main<' ), $out );
t( 'styles once each', '.a{}' === trim( preg_replace( '~/\*.*?\*/|\s~s', '', str_replace( '.b{}', '', $G::css_for_content( $body ) ) ) ), $G::css_for_content( $body ) );
$pid     = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Uses it', 'post_content' => $body ) );
$trash[] = $pid;
$used    = $G::used_on( $gid );
t( 'used on', 1 === count( $used ) && 'Uses it' === $used[0]['title'] && $used[0]['draft'] && 'Dark \\ "x"' === $used[0]['version'], $used );

/* ---- Sections of others ---- */
t( 'shop sections only with WooCommerce', class_exists( 'WooCommerce' ) === isset( AI_Site_Importer_Sections::all()['shop-product'] ) );
t( 'shop box without WooCommerce is taken out', class_exists( 'WooCommerce' ) || 'ab' === AI_Site_Importer_Shop::fill( 'a<div data-smx="shop" data-part="price"><div class="smx-shop"></div></div>b' ) );

if ( class_exists( 'WooCommerce' ) ) {
    wp_set_current_user( 0 );
    $sale = new WC_Product_Simple();
    $sale->set_props( array( 'name' => 'Test <mug>', 'regular_price' => '20', 'sale_price' => '15', 'sku' => 'MUG-' . wp_rand(), 'status' => 'publish', 'short_description' => 'Holds tea.' ) );
    $trash[] = $sale->save();
    $draft   = new WC_Product_Simple();
    $draft->set_props( array( 'name' => 'Not yet', 'regular_price' => '9', 'status' => 'draft' ) );
    $trash[] = $draft->save();
    $R       = static fn( $part, $o = array() ) => AI_Site_Importer_Shop::render( $part, $o );
    t( 'name', false === strpos( $R( 'title', array( 'product' => $sale->get_id() ) ), '<mug>' ) && false !== strpos( $R( 'title', array( 'product' => $sale->get_id() ) ), 'Test' ) );
    t( 'price', false !== strpos( $R( 'price', array( 'product' => $sale->get_id() ) ), '15' ) );
    t( 'a draft product is not shown', '' === $R( 'title', array( 'product' => $draft->get_id() ) ) );
    t( 'add to cart form', false !== strpos( $R( 'add', array( 'product' => $sale->get_id() ) ), 'name="add-to-cart"' ) );
    t( 'no product: nothing', '' === $R( 'price' ) );
    $loop = AI_Site_Importer_Loop::render( array( 'post' => 'product', 'show' => 'image,sale,title,price,cart', 'count' => 48, 'term' => 'only:sale' ) );
    t( 'grid on sale with button', false !== strpos( $loop, 'add_to_cart_button' ) && false !== strpos( $loop, 'smx-sale' ), substr( $loop, 0, 300 ) );
    $many = new WC_Product_Variable();
    $size = AI_Site_Importer_Store::attribute( 'size', 'Size' );
    $sm   = array( AI_Site_Importer_Store::term( 'size', 'QA small' ), AI_Site_Importer_Store::term( 'size', 'QA large' ) );
    $many->set_props( array( 'name' => 'Test choices', 'status' => 'publish', 'attributes' => AI_Site_Importer_Store::attributes( array( 'size' => $sm ), array( 'size' ) ) ) );
    $many->update_meta_data( '_smwp_specs', "Screen\nSize: 6 inch\nRatio: 16:9\nBattery\nPower: 5 W" );
    $trash[] = $many->save();
    foreach ( array( array( 0, 100, 80 ), array( 1, 300, 270 ) ) as $x ) {
        $v = new WC_Product_Variation();
        $v->set_props( array( 'parent_id' => $many->get_id(), 'attributes' => array( 'pa_size' => $sm[ $x[0] ]->slug ), 'regular_price' => $x[1], 'sale_price' => $x[2] ) );
        $v->save();
    }
    WC_Product_Variable::sync( $many->get_id() );
    $many = wc_get_product( $many->get_id() );
    t( 'discount of one variant, not across variants', 20 === AI_Site_Importer_Store::off( $many ), AI_Site_Importer_Store::off( $many ) );
    $sp = AI_Site_Importer_Store_Product::specs( $many );
    t( 'specifications in groups', 3 === count( $sp ) && 'Screen' === $sp[1][0] && '16:9' === $sp[1][1][1][1], $sp );
    AI_Site_Importer_Shop::$hearts = true;
    $form = $R( 'add', array( 'product' => $many->get_id() ) );
    t( 'choices are buttons, the list stays in the form', 2 === substr_count( $form, 'data-v=' ) && false !== strpos( $form, '<select' ), substr( $form, 0, 300 ) );
    AI_Site_Importer_Shop::$hearts = false;
    foreach ( AI_Site_Importer_Store_Kits::all() as $id => $k ) {
        $need = array_merge( array_values( $k['parts'] ), $k['pages']['product'], $k['pages']['list'], array( $k['pages']['page'] ), array_map( static fn( $x ) => is_array( $x ) ? $x[0] : $x, AI_Site_Importer_Store_Kits::home( $id, static fn( $a, $b, $c = '', $d = '' ) => array( $d, array() ) ) ) );
        $gone = array_filter( $need, static fn( $n ) => ! AI_Site_Importer_Sections::get( $n ) );
        t( 'store design ' . $id . ' is complete', ! $gone && is_file( AI_SITE_IMPORTER_PATH . 'assets/store/kit-' . $id . '.webp' ), $gone );
    }
    $data = require AI_SITE_IMPORTER_PATH . 'includes/store-samples.php';
    $lost = array();
    foreach ( array_merge( array_column( $data['products'], 0 ), ...array_values( $data['gallery'] ) ) as $f ) {
        if ( ! is_file( AI_SITE_IMPORTER_PATH . 'assets/store/' . $f . '.webp' ) ) {
            $lost[] = $f;
        }
    }
    t( 'every sample picture is there', ! $lost, $lost );
    foreach ( $sm as $x ) {
        wp_delete_term( $x->term_id, 'pa_size' );
    }
    t( 'dynamic price', '' !== $L::text( 'product:price', $sale->get_id() ) && 0 === strpos( $L::text( 'product:sku', $sale->get_id() ), 'MUG-' ) );
}

if ( class_exists( 'WooCommerce' ) ) {
    /* Orders and tracking */
    $O = 'AI_Site_Importer_Orders';
    $o = wc_create_order();
    $o->add_product( $sale, 2 );
    $o->set_billing_email( 'buyer@example.com' );
    $o->set_payment_method( 'bacs' );
    $o->calculate_totals();
    $o->set_status( 'on-hold' );
    $o->save();
    t( 'order waiting for a transfer is not paid', 'pay' === $O::step( $o ) );
    t( 'customer sees it too', false !== strpos( $O::timeline( $o ), 'Waiting for payment' ) );
    $o->payment_complete();
    $o = wc_get_order( $o->get_id() );
    t( 'paid order has to be sent', 'new' === $O::step( $o ) );
    $o->update_meta_data( $O::SENT, array( 'time' => time(), 'courier' => '<b>X</b>', 'number' => '7', 'link' => '' ) );
    $o->save();
    t( 'sent order is on its way, courier is plain text', 'sent' === $O::step( $o ) && false === strpos( $O::timeline( $o ), '<b><b>X' ) && false !== strpos( $O::timeline( $o ), '&lt;b&gt;X' ) );
    $o->set_status( 'completed' );
    t( 'completed order is delivered', 'done' === $O::step( $o ) );
    $o->delete( true );

    /* Contact details and shop rules */
    $S    = 'AI_Site_Importer_Store_Setup';
    $keep = get_option( $S::CONTACT );
    delete_option( $S::CONTACT );
    t( 'no contact details: nothing for visitors, a hint in the editor', '' === $S::render( 'talk', false ) && '' !== $S::render( 'talk', true ) );
    update_option( $S::CONTACT, array( 'phone' => '042 <i>1</i>', 'whatsapp' => '+92 300 1234567', 'address' => '' ) );
    $talk = $S::render( 'talk', false );
    t( 'contact details are escaped and linked', false === strpos( $talk, '<i>' ) && false !== strpos( $talk, 'https://wa.me/923001234567' ) && false === strpos( $talk, 'Address' ) );
    false === $keep ? delete_option( $S::CONTACT ) : update_option( $S::CONTACT, $keep );
}

if ( class_exists( 'WooCommerce' ) ) {
    /* Store designs */
    $have = AI_Site_Importer_Sections::all();
    foreach ( AI_Site_Importer_Store_Kits::all() as $id => $k ) {
        $list = array_merge( array_map( static fn( $x ) => is_array( $x ) ? $x[0] : $x, AI_Site_Importer_Store_Kits::home( $id, static fn( $t, $c, $o = '', $i = 'store-row' ) => array( $i, array() ) ) ), $k['pages']['product'], $k['pages']['list'], array( $k['pages']['page'] ), array_values( $k['parts'] ) );
        t( "store $id: every section exists", ! array_diff( $list, array_keys( $have ) ) );
        $data = require AI_SITE_IMPORTER_PATH . 'includes/store-samples' . ( isset( $k['data'] ) ? '-' . $k['data'] : '' ) . '.php';
        $pics = array_merge( array_column( $data['products'], 0 ), array_column( $data['categories'], 1 ), ...array_values( $data['gallery'] ) );
        foreach ( $data['choices'] as $c ) {
            $pics = array_merge( $pics, array_filter( array_values( $c['colour'] ?? array() ), 'is_string' ) );
        }
        t( "store $id: every picture exists", ! array_filter( $pics, static fn( $x ) => ! is_file( AI_SITE_IMPORTER_PATH . "assets/store/$x.webp" ) ) );
        $keys = array_column( $data['products'], 0 );
        t( "store $id: products fit together", ! array_diff( array_merge( array_keys( $data['together'] ), ...array_values( $data['together'] ) ), $keys ) && ! array_diff( array_column( $data['products'], 2 ), array_keys( $data['details'] ) ) );
    }
    t( 'unknown part says nothing', '' === AI_Site_Importer_Shop::render( 'nothing-like-this' ) );
}

/* v15.25.0: blog sections, page groups, own fonts, living copies */
$cat  = wp_insert_term( 'smwp $1 test', 'category' );
$cat  = is_wp_error( $cat ) ? (int) get_term_by( 'name', 'smwp $1 test', 'category' )->term_id : (int) $cat['term_id'];
$post = wp_insert_post( array( 'post_title' => 'Costs $5 \\\\ & more <b>', 'post_content' => '<p>One.</p><p>Two words.</p>', 'post_status' => 'publish', 'post_category' => array( $cat ), 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 5 ) ) );
$trash[] = $post;
$sec  = AI_Site_Importer_Sections::get( 'blog-grid' )['html'];
$out  = AI_Site_Importer_Blog::fill( $sec );
t( 'blog section shows the newest post', false !== strpos( $out, 'Costs $5' ) && false !== strpos( $out, esc_url( get_permalink( $post ) ) ) && false !== strpos( $out, 'smwp $1 test' ), $out );
t( 'blog section stays whole', substr_count( $sec, '</article>' ) >= substr_count( $out, '</article>' ) && substr_count( $out, '<article' ) === substr_count( $out, '</article>' ) && false === strpos( $out, 'Your first headline' ) );
t( 'an old blog section stays as it was', str_replace( ' data-posts="live"', '', $sec ) === AI_Site_Importer_Blog::fill( str_replace( ' data-posts="live"', '', $sec ) ) );
t( 'title cannot bring code', false === strpos( $out, '<b>' ) );
$g = new ReflectionMethod( $admin_class = 'AI_Site_Importer_Admin', 'page_groups' );
$g->setAccessible( true );
$u = array( 'https://a.b/', 'https://a.b/fr', 'https://a.b/fr/x', 'https://a.b/fr/y', 'https://a.b/id' );
for ( $i = 0; $i < 20; $i++ ) {
    $u[] = 'https://a.b/blog/p' . $i;
}
$r = $g->invoke( null, $u, '/', array( 'https://a.b/blog/p3' ) );
t( 'pages in groups', '' === $r['https://a.b/'] && 'lang:fr' === $r['https://a.b/fr/x'] && 'blog' === $r['https://a.b/blog/p1'] && '' === $r['https://a.b/blog/p3'] && '' === $r['https://a.b/id'], $r );
t( 'font name', array( 'Gilroy', '800', 'italic' ) === AI_Site_Importer_Own_Fonts::read_name( 'Gilroy-ExtraBoldItalic.woff2' ) && array( 'Blackout', '400', 'normal' ) === AI_Site_Importer_Own_Fonts::read_name( 'Blackout.ttf' ) );
foreach ( array( 'map-live', 'picture-points', 'video-list', 'blog-rows' ) as $id ) {
    $x = AI_Site_Importer_Sections::get( $id );
    t( "section $id", $x && false !== strpos( $x['html'], 'data-ais-section="' . $id . '"' ) && is_file( AI_SITE_IMPORTER_PATH . "assets/thumbs/$id.webp" ) && isset( AI_Site_Importer_Sections::all()[ $id ] ) );
}
t( 'fingerprints are the same', \SiteMirrorWP\Store::sum( str_repeat( 'abc', 9000 ) ) === hash( 'sha256', str_repeat( 'abc', 9000 ) ) );
wp_delete_term( $cat, 'category' );

/* Our sections elsewhere */
t( 'section shortcode without a section says nothing', '' === trim( do_shortcode( '[smwp_section id="999999"]' ) ) );

wp_set_current_user( $admin );
foreach ( $trash as $x ) {
    wp_delete_post( $x, true );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $ed );
wp_delete_user( $sub );
echo "$ok passed, $bad failed" . ( class_exists( 'WooCommerce' ) ? ' (with WooCommerce ' . WC()->version . ')' : ' (without WooCommerce)' ) . "\n";
exit( $bad ? 1 : 0 );
