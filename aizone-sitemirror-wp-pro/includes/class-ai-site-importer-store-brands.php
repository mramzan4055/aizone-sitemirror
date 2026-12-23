<?php
/**
 * v15.10.0: four store designs for one kind of shop each.
 *
 * Wardrobe (clothes), Pocket (phones), Voltage (electronics) and Solo (one
 * brand). Each brings its own header, home page, list page, product page,
 * footer and sample products. The pictures were modelled for this plugin.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Store_Brands {

    public static function all() {
        return array(
            'wardrobe' => array(
                'name'   => __( 'Wardrobe', 'ai-site-importer' ),
                'text'   => __( 'For clothes and shoes. Tall pictures, outfits to buy together, shopping by colour and a size guide on every product.', 'ai-site-importer' ),
                'design' => array( 'accent' => '#7d2436', 'ink' => '#1d1a1c', 'theme' => 'clean', 'heading' => 'bodoni', 'body' => 'modern' ),
                'vars'   => '--smx-bg:#fff;--smx-pic:#e9ebee;--smx-line:#dfe0e4;--smx-r:0px;--smx-r2:0px;--smx-r3:0px;--smx-pad:0px',
                'parts'  => array( 'header' => 'wardrobe-head', 'footer' => 'wardrobe-foot' ),
                'pages'  => array( 'product' => array( 'wardrobe-product' ), 'list' => array( 'wardrobe-list' ), 'page' => 'store-page' ),
                'data'   => 'wardrobe',
                'lost'   => 'f-shades-black',
            ),
            'pocket'   => array(
                'name'   => __( 'Pocket', 'ai-site-importer' ),
                'text'   => __( 'For phones and accessories. Choose a colour in the opening, shop by budget, and compare phones side by side.', 'ai-site-importer' ),
                'design' => array( 'accent' => '#2747e8', 'ink' => '#0d1230', 'theme' => 'clean', 'heading' => 'onest', 'body' => 'onest' ),
                'vars'   => '--smx-bg:#f1f3fb;--smx-pic:#e6eafa;--smx-line:#dde2f3;--smx-r:28px;--smx-r2:22px;--smx-r3:16px',
                'parts'  => array( 'header' => 'pocket-head', 'footer' => 'pocket-foot' ),
                'pages'  => array( 'product' => array( 'pocket-product' ), 'list' => array( 'pocket-list' ), 'page' => 'store-page' ),
                'data'   => 'pocket',
                'lost'   => 'm-tab-x',
            ),
            'voltage'  => array(
                'name'   => __( 'Voltage', 'ai-site-importer' ),
                'text'   => __( 'For electronics and appliances. Banners, deals with a countdown, shopping by room and full specifications.', 'ai-site-importer' ),
                'design' => array( 'accent' => '#00616b', 'ink' => '#10201f', 'theme' => 'clean', 'heading' => 'archivo', 'body' => 'archivo' ),
                'vars'   => '--smx-bg:#eef2f2;--smx-pic:#e8eeee;--smx-line:#d9e2e2;--smx-r:12px;--smx-r2:10px;--smx-r3:8px',
                'parts'  => array( 'header' => 'voltage-head', 'footer' => 'voltage-foot' ),
                'pages'  => array( 'product' => array( 'voltage-product', 'store-recent' ), 'list' => array( 'store-list', 'store-recent' ), 'page' => 'store-page' ),
                'data'   => 'voltage',
                'lost'   => 'e-vac-x',
            ),
            'solo'     => array(
                'name'   => __( 'Solo', 'ai-site-importer' ),
                'text'   => __( 'For one brand with a few strong products. Dark and cinematic, a colour chooser, and one product at a time.', 'ai-site-importer' ),
                'design' => array( 'accent' => '#b8402c', 'ink' => '#1f0f1a', 'theme' => 'clean', 'heading' => 'sora', 'body' => 'onest' ),
                'vars'   => '--smx-bg:#f5f0f2;--smx-pic:#ebe3e7;--smx-line:#e0d6db;--smx-r:20px;--smx-r2:18px;--smx-r3:99px',
                'parts'  => array( 'header' => 'solo-head', 'footer' => 'solo-foot' ),
                'pages'  => array( 'product' => array( 'solo-product' ), 'list' => array( 'solo-list' ), 'page' => 'store-page' ),
                'data'   => 'solo',
                'lost'   => 'o-neck-ink',
            ),
        );
    }

    /** The home pages: a section, or a section with words to replace in it. */
    public static function home( $kit ) {
        // The same row with another heading, other products and the link to them.
        $r = static fn( $id, $title, $slug, $was, $old ) => array( $id, array(
            '<h2>' . esc_html( $was ) . '</h2><a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' => '<h2>' . esc_html( $title ) . '</h2><a href="' . self::cat( $slug ) . '">',
            'data-term="' . $old . '"' => 'data-term="product_cat:' . $slug . '"',
        ) );
        switch ( $kit ) {
            case 'wardrobe':
                return array( 'wardrobe-hero', 'wardrobe-row', 'wardrobe-look', 'wardrobe-cats', 'wardrobe-colours', 'wardrobe-band', $r( 'wardrobe-row', __( 'To finish it off', 'ai-site-importer' ), 'accessories', __( 'New this week', 'ai-site-importer' ), '' ) );
            case 'pocket':
                return array( 'pocket-hero', 'pocket-budget', 'pocket-row', 'pocket-tiles', 'pocket-compare', $r( 'pocket-row', __( 'Goes with every phone', 'ai-site-importer' ), 'phone-extras', __( 'Phones people ask for', 'ai-site-importer' ), 'product_cat:phones' ), 'pocket-facts' );
            case 'voltage':
                return array( 'voltage-hero', 'voltage-deals', 'voltage-rooms', $r( 'voltage-row', __( 'For the kitchen', 'ai-site-importer' ), 'kitchen-machines', __( 'New this week', 'ai-site-importer' ), '' ), 'voltage-screen', 'voltage-grid', 'voltage-facts', 'store-recent' );
            case 'solo':
                return array( 'solo-hero', 'solo-spot', 'solo-points', 'solo-wide', 'solo-range', 'solo-story' );
        }
        return array();
    }

    private static function box( $part, $more = '' ) {
        return '<div data-smx="shop" data-part="' . $part . '"' . $more . '><div class="smx-shop"></div></div>';
    }

    private static function cat( $slug ) {
        $u = get_term_link( $slug, 'product_cat' );
        return esc_url( is_wp_error( $u ) ? wc_get_page_permalink( 'shop' ) : $u );
    }

    public static function sections( $all ) {
        $shop = __( 'Shop', 'ai-site-importer' );
        $e    = static fn( $s ) => esc_html( $s );
        $url  = esc_url( wc_get_page_permalink( 'shop' ) );
        $deal = esc_url( add_query_arg( 'smx_sale', 1, wc_get_page_permalink( 'shop' ) ) );
        $trk  = esc_url( AI_Site_Importer_Store::link( 'track' ) );
        $name = $e( get_bloginfo( 'name' ) );
        $home = esc_url( home_url( '/' ) );
        $base = 'box-sizing:border-box;font-family:var(--ais-font-body,system-ui,sans-serif);color:var(--ais-ink,#1d1a1c)';
        $in   = static fn( $w, $p = '16px' ) => 'box-sizing:border-box;width:100%;max-width:' . $w . 'px;margin:0 auto;padding-left:' . $p . ';padding-right:' . $p;
        $pic  = static fn( $n, $more = 'width="800" height="800" loading="lazy"' ) => '<img src="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/store/' . $n . '.webp' ) . '" alt="" ' . $more . ' decoding="async">';
        $soon = 'width="800" height="800" fetchpriority="high"';
        $s    = static function ( $id, $title, $about, $html, $css, $more = array() ) use ( &$all, $shop ) {
            $all[ $id ] = $more + array( 'name' => $title, 'group' => $shop, 'description' => $about, 'html' => $html, 'css' => str_replace( '&', '.ais-s-' . $id, $css ) );
        };
        $wrap = static fn( $id, $html, $tag = 'section', $class = '' ) => '<' . $tag . ' class="ais-s-' . $id . ( $class ? ' ' . $class : '' ) . '" data-ais-section="' . $id . '">' . $html . '</' . $tag . '>';
        $col  = static function ( $title, $links, $end = '' ) use ( $e ) {
            $out = '<div><strong>' . $e( $title ) . '</strong>';
            foreach ( $links as $l ) {
                $out .= '<a href="' . esc_url( $l[1] ) . '">' . $e( $l[0] ) . '</a>';
            }
            return $out . $end . '</div>';
        };
        $cols = $col( __( 'Shop', 'ai-site-importer' ), array( array( __( 'All products', 'ai-site-importer' ), wc_get_page_permalink( 'shop' ) ), array( __( 'On sale', 'ai-site-importer' ), add_query_arg( 'smx_sale', 1, wc_get_page_permalink( 'shop' ) ) ) ), self::box( 'topcats' ) )
            . $col( __( 'Your order', 'ai-site-importer' ), array( array( __( 'Cart', 'ai-site-importer' ), wc_get_cart_url() ), array( __( 'My account', 'ai-site-importer' ), wc_get_page_permalink( 'myaccount' ) ), array( __( 'Track an order', 'ai-site-importer' ), AI_Site_Importer_Store::link( 'track' ) ), array( __( 'Contact', 'ai-site-importer' ), AI_Site_Importer_Store::link( 'contact' ) ) ), self::box( 'rules' ) )
            . '<div class="smx-bare"><strong>' . $e( __( 'Contact', 'ai-site-importer' ) ) . '</strong>' . self::box( 'talk' ) . '</div>' . self::box( 'base' );
        $info = self::box( 'title' ) . self::box( 'rating' ) . self::box( 'price' );
        $fold = static fn( $title, $body, $open = false, $class = ' class="smx-bare"' ) => '<details' . $class . ( $open ? ' open' : '' ) . '><summary>' . $e( $title ) . '</summary>' . $body . '</details>';
        $foldcss = '& details{border-top:1px solid var(--smx-line,#dfe0e4)}& details:last-of-type{border-bottom:1px solid var(--smx-line,#dfe0e4)}& summary{display:flex;align-items:center;justify-content:space-between;min-height:58px;cursor:pointer;font-weight:650;font-size:16px;list-style:none}& summary::-webkit-details-marker{display:none}& summary:after{content:"+";font:400 26px/1 system-ui}& details[open] summary:after{content:"–"}& details>:not(summary){padding-bottom:18px}& details p{margin:0;line-height:1.6}';
        $more = static fn( $title, $box, $id = '' ) => '<div class="smx-pp__part smx-bare"' . ( $id ? ' id="' . $id . '"' : '' ) . '><h2>' . $e( $title ) . '</h2>' . $box . '</div>';
        $rest = $more( __( 'Buy it together', 'ai-site-importer' ), self::box( 'together' ) );
        $rev  = $more( __( 'Reviews', 'ai-site-importer' ), self::box( 'reviews' ), 'reviews-part' );
        $rel  = '<div class="smx-pp__part smx-pp__more smx-bare"><h2>' . $e( __( 'You may also like', 'ai-site-importer' ) ) . '</h2>' . self::box( 'related', ' data-count="8"' ) . '</div>';
        $lines = AI_Site_Importer_Store::product_html()['lines'];

        /* ==== Wardrobe: clothes ==== */
        $g  = 'clamp(16px,3vw,48px)';
        $h2 = 'margin:0;font-family:var(--ais-font-heading,serif);font-weight:500;letter-spacing:-.03em;line-height:1;text-wrap:balance';
        $s( 'wardrobe-head', __( 'Wardrobe: header with the name in the middle', 'ai-site-importer' ), __( 'Your name in large letters, categories below.', 'ai-site-importer' ),
            $wrap( 'wardrobe-head', '<div class="ais-s-wardrobe-head__note">' . $e( __( 'One short line, such as your delivery rule', 'ai-site-importer' ) ) . '</div><div class="ais-s-wardrobe-head__in"><div class="is-start">' . self::box( 'menu' ) . '<a href="' . $trk . '">' . $e( __( 'Track an order', 'ai-site-importer' ) ) . '</a></div><a class="ais-s-wardrobe-head__logo" href="' . $home . '">' . $name . '</a><div class="ais-s-wardrobe-head__links smx-hd__links">' . self::box( 'find' ) . self::box( 'account' ) . self::box( 'saved' ) . self::box( 'cart' ) . '</div></div><nav class="ais-s-wardrobe-head__nav">' . self::box( 'links' ) . '</nav>', 'header', 'smx-hd' ),
            '&{' . $base . ';position:sticky;top:0;z-index:60;background:#fff;border-bottom:1px solid var(--smx-line,#dfe0e4)}&__note{background:var(--ais-ink,#1d1a1c);color:#fff;text-align:center;font-size:13px;line-height:1.4;padding:8px 16px}&__in{' . $in( 1680, $g ) . ';display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:20px;min-height:76px}&__logo{font-family:var(--ais-font-heading,serif);font-size:clamp(26px,2.6vw,40px);font-weight:500;letter-spacing:-.02em;line-height:44px;color:inherit;text-decoration:none;text-align:center}& .is-start{display:flex;align-items:center;gap:26px}& .is-start>a{color:inherit;text-decoration:none;font-size:15px;min-height:44px;display:inline-flex;align-items:center}& .is-start>a:hover{text-decoration:underline;text-underline-offset:6px}&__links{display:flex;justify-content:flex-end}&__links .smx-head-link{padding:0 11px}&__links .smx-head-link>span:not([class]){position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}&__nav .smx-links{justify-content:center;max-width:1100px;margin:0 auto;padding-bottom:6px}&__nav .smx-links a{font-size:15px}&__nav .smx-allcats{display:none}@media(max-width:820px){& .is-start>a,&__nav{display:none}&__in{min-height:62px;gap:8px;grid-template-columns:auto minmax(0,1fr) auto}&__logo{font-size:24px;text-align:start}& .smx-allcats summary span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}& .smx-allcats summary{min-width:44px;justify-content:center;margin-left:-10px}&__links .smx-head-link{padding:0 9px}}' );
        $half = static fn( $c, $t, $b, $p, $to, $k ) => '<a class="ais-s-wardrobe-hero__half" style="background:' . $c . ( 'dark' === $k ? ';color:#fff' : '' ) . '" href="' . $to . '">' . $pic( $p, $soon ) . '<span>' . $e( $t ) . '<b>' . $e( $b ) . '</b></span></a>';
        $s( 'wardrobe-hero', __( 'Wardrobe: two tall pictures', 'ai-site-importer' ), __( 'Two halves with one large line across them.', 'ai-site-importer' ),
            $wrap( 'wardrobe-hero', '<h1>' . $e( __( 'Dress for the day you have', 'ai-site-importer' ) ) . '</h1>' . $half( '#647482', __( 'Coats and knits', 'ai-site-importer' ), __( 'Shop now', 'ai-site-importer' ), 't-coat-camel', self::cat( 'coats-knits' ), 'dark' ) . $half( '#7d2436', __( 'Shoes', 'ai-site-importer' ), __( 'Shop now', 'ai-site-importer' ), 'f-run-white', self::cat( 'footwear' ), 'dark' ) ),
            '&{' . $base . ';position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));overflow:hidden;background:#647482}&__half{position:relative;display:flex;align-items:flex-end;justify-content:center;min-height:min(820px,calc(100vh - 120px));color:inherit;text-decoration:none;overflow:hidden}&__half img{position:absolute;inset:6% 4% 14%;width:92%;height:80%;object-fit:contain;transition:transform 1.1s cubic-bezier(.2,.8,.2,1)}&__half:hover img{transform:scale(1.035)}&__half span{position:relative;z-index:3;display:flex;justify-content:space-between;align-items:center;gap:16px;width:100%;padding:22px ' . $g . ';font-size:17px;font-weight:600}&__half b{font-weight:600;border-bottom:1.5px solid;line-height:1.5}& h1{position:absolute;z-index:2;left:' . $g . ';right:' . $g . ';bottom:84px;' . $h2 . ';font-size:clamp(46px,9.6vw,178px);line-height:.86;letter-spacing:-.05em;color:#fff;pointer-events:none;text-align:center;text-shadow:0 2px 40px rgba(29,26,28,.28)}@media(max-width:760px){&{grid-template-columns:minmax(0,1fr)}&__half{min-height:62vh}&__half+&__half{min-height:46vh}& h1{top:calc(62vh - 27.6vw - 78px);bottom:auto;font-size:16vw;text-align:start}&__half img{inset:3% 6% 20%;height:76%;width:88%}}',
            array( 'items' => array( '.ais-s-wardrobe-hero__half', 'Half' ) ) );
        $s( 'wardrobe-row', __( 'Wardrobe: tall products', 'ai-site-importer' ), __( 'Four tall products beside each other, to slide through.', 'ai-site-importer' ),
            $wrap( 'wardrobe-row', '<div class="ais-s-wardrobe-row__in"><div class="ais-s-wardrobe-row__top"><h2>' . $e( __( 'New this week', 'ai-site-importer' ) ) . '</h2><a href="' . $url . '">' . $e( __( 'See all', 'ai-site-importer' ) ) . '</a></div>' . self::box( 'row', ' data-term="" data-order="date" data-count="12"' ) . '</div>' ),
            '&{' . $base . ';background:#fff;padding:clamp(56px,7vw,112px) 0 0;overflow-x:clip}&__in{' . $in( 1680, $g ) . '}&__top{display:flex;justify-content:space-between;align-items:end;gap:20px;margin-bottom:clamp(22px,2.6vw,40px)}& h2{' . $h2 . ';font-size:clamp(34px,4.6vw,72px)}&__top a{color:inherit;font-weight:600;font-size:16px;min-height:44px;display:inline-flex;align-items:center;text-underline-offset:6px;white-space:nowrap}& .smx-row .smx-loop{grid-auto-columns:calc((100% - 3*2px)/4)!important;gap:2px!important}@media(max-width:1000px){& .smx-row .smx-loop{grid-auto-columns:42%!important}}@media(max-width:640px){&__in{padding-right:0}&__top{padding-right:16px}& .smx-row .smx-loop{grid-auto-columns:66%!important}}' );
        $s( 'wardrobe-look', __( 'Wardrobe: one outfit', 'ai-site-importer' ), __( 'A product and what goes with it, laid out as one outfit. The pieces come from "Buy it together" in the product.', 'ai-site-importer' ),
            $wrap( 'wardrobe-look', '<div class="ais-s-wardrobe-look__in"><div class="ais-s-wardrobe-look__text"><h2>' . $e( __( 'One outfit, already decided', 'ai-site-importer' ) ) . '</h2><p>' . $e( __( 'Press a piece to see it.', 'ai-site-importer' ) ) . '</p></div>' . self::box( 'look', ' data-key="t-coat-camel"' ) . '</div>' ),
            '&{' . $base . ';background:#fff;padding:clamp(56px,7vw,112px) 0 0}&__in{' . $in( 1680, $g ) . '}&__text{display:flex;justify-content:space-between;align-items:end;gap:20px;margin-bottom:clamp(22px,2.6vw,40px)}& h2{' . $h2 . ';font-size:clamp(34px,4.6vw,72px);max-width:14ch}& p{margin:0;font-size:17px;color:#55505a}& .smx-look{background:#d9d2d6}@media(max-width:640px){&__text{display:block}& p{margin-top:12px}&__in{padding:0}&__text{padding:0 16px}}' );
        $tall = static fn( $c, $t, $p, $to ) => '<a class="ais-s-wardrobe-cats__one" href="' . $to . '"><span style="background:' . $c . '">' . $pic( $p ) . '</span><strong>' . $e( $t ) . '</strong></a>';
        $s( 'wardrobe-cats', __( 'Wardrobe: four categories', 'ai-site-importer' ), __( 'Tall pictures that lead to a category.', 'ai-site-importer' ),
            $wrap( 'wardrobe-cats', '<div class="ais-s-wardrobe-cats__in">' . $tall( '#dfe3da', __( 'Tops', 'ai-site-importer' ), 't-hood-wine', self::cat( 'tops' ) ) . $tall( '#cdd6e0', __( 'Trousers', 'ai-site-importer' ), 't-jean-blue', self::cat( 'trousers' ) ) . $tall( '#ead9d2', __( 'Dresses', 'ai-site-importer' ), 't-dress-green', self::cat( 'dresses' ) ) . $tall( '#e6dccb', __( 'Accessories', 'ai-site-importer' ), 'f-tote-tan', self::cat( 'accessories' ) ) . '</div>' ),
            '&{' . $base . ';background:#fff;padding:clamp(56px,7vw,112px) 0 0}&__in{' . $in( 1680, $g ) . ';display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:2px}&__one{color:inherit;text-decoration:none;min-width:0}&__one span{display:grid;place-items:center;aspect-ratio:3/4;overflow:hidden}&__one img{width:86%;height:auto;aspect-ratio:1;object-fit:contain;transition:transform .8s cubic-bezier(.2,.8,.2,1)}&__one:hover img{transform:scale(1.06)}&__one strong{display:flex;align-items:center;min-height:60px;' . $h2 . ';font-size:clamp(22px,2vw,32px)}@media(max-width:820px){&__in{grid-template-columns:repeat(2,minmax(0,1fr));padding:0}&__one strong{padding:0 14px}}',
            array( 'items' => array( '.ais-s-wardrobe-cats__one', 'Category' ) ) );
        $s( 'wardrobe-colours', __( 'Wardrobe: shop by colour', 'ai-site-importer' ), __( 'The colours you really have. Each leads to the products in it.', 'ai-site-importer' ),
            $wrap( 'wardrobe-colours', '<div class="ais-s-wardrobe-colours__in"><h2>' . $e( __( 'Or start with a colour', 'ai-site-importer' ) ) . '</h2>' . self::box( 'colours' ) . '</div>' ),
            '&{' . $base . ';background:#fff;padding:clamp(56px,7vw,112px) 0 0}&__in{' . $in( 1680, $g ) . '}& h2{' . $h2 . ';font-size:clamp(34px,4.6vw,72px);margin-bottom:clamp(22px,2.6vw,40px)}' );
        $s( 'wardrobe-band', __( 'Wardrobe: close to the cloth', 'ai-site-importer' ), __( 'A very large close-up with a few words about how it is made.', 'ai-site-importer' ),
            $wrap( 'wardrobe-band', '<div class="ais-s-wardrobe-band__pic">' . $pic( 't-coat-camel-near' ) . '</div><div class="ais-s-wardrobe-band__text"><h2>' . $e( __( 'Look closer', 'ai-site-importer' ) ) . '</h2><p>' . $e( __( 'Tell people what your clothes are made of, who sews them and how to wash them. Two or three honest sentences are enough.', 'ai-site-importer' ) ) . '</p><a href="' . $url . '">' . $e( __( 'See everything', 'ai-site-importer' ) ) . '</a></div>' ),
            '&{' . $base . ';display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);background:#c5ced6;margin-top:clamp(56px,7vw,112px)}&__pic{overflow:hidden;min-height:min(720px,80vh);position:relative}&__pic img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}&__text{align-self:end;padding:clamp(28px,5vw,88px)}& h2{' . $h2 . ';font-size:clamp(44px,6vw,104px)}& p{margin:24px 0 28px;font-size:18px;line-height:1.65;max-width:40ch}& a{display:inline-flex;align-items:center;min-height:54px;padding:0 30px;background:var(--ais-ink,#1d1a1c);color:#fff;font-weight:600;text-decoration:none}& a:hover{background:var(--ais-accent,#7d2436)}@media(max-width:820px){&{grid-template-columns:minmax(0,1fr)}&__pic{min-height:100vw}}' );
        $s( 'wardrobe-foot', __( 'Wardrobe: footer', 'ai-site-importer' ), __( 'Your name, links and contact details.', 'ai-site-importer' ),
            $wrap( 'wardrobe-foot', '<div class="ais-s-wardrobe-foot__in"><div class="is-about"><strong>' . $name . '</strong><p>' . $e( __( 'One or two lines about your brand.', 'ai-site-importer' ) ) . '</p></div>' . $cols . '</div>', 'footer' ),
            '&{' . $base . ';background:#fff;border-top:1px solid var(--ais-ink,#1d1a1c);margin-top:clamp(56px,7vw,112px);padding:clamp(40px,5vw,80px) 0 64px}&__in{' . $in( 1680, $g ) . ';display:grid;grid-template-columns:minmax(0,1.8fr) repeat(3,minmax(0,1fr));gap:36px}& strong{display:block;margin-bottom:8px;font-size:15px;font-weight:650}& .is-about strong{' . $h2 . ';font-size:clamp(34px,4vw,64px);margin-bottom:16px}& p{margin:0;max-width:34ch;line-height:1.6;color:#55505a}& a{display:flex;align-items:center;min-height:44px;color:inherit;text-decoration:none;font-size:15px}& a:hover{text-decoration:underline;text-underline-offset:5px}@media(max-width:820px){&{padding-bottom:110px}&__in{grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 16px}& .is-about{grid-column:1/-1}}' );
        $s( 'wardrobe-list', __( 'Wardrobe: list page', 'ai-site-importer' ), __( 'Tall products edge to edge. Filters open from the side.', 'ai-site-importer' ),
            $wrap( 'wardrobe-list', '<div class="ais-s-wardrobe-list__in"><aside class="ais-s-wardrobe-list__side">' . self::box( 'filters' ) . '</aside><div class="ais-s-wardrobe-list__main smx-lp__main">' . self::box( 'notices' ) . self::box( 'archive-title' ) . self::box( 'archive-text' ) . self::box( 'products', ' data-cols="4"' ) . '</div></div>', 'section', 'smx-lp is-wide' ),
            '&{' . $base . ';background:#fff;padding:clamp(24px,3vw,48px) 0 0}&__in{' . $in( 1680, $g ) . '}&__side{display:none}& h1{' . $h2 . ';font-size:clamp(42px,6.4vw,104px);margin-bottom:12px!important}& .smx-list .smx-loop[style]{gap:clamp(24px,3vw,44px) 2px!important}@media(max-width:640px){&__in{padding:0}& :is(h1,[data-part=archive-text],.smx-shop-bar){padding-left:16px;padding-right:16px}}' );
        $size = '<table><thead><tr><th scope="col">' . $e( __( 'Size', 'ai-site-importer' ) ) . '</th><th scope="col">S</th><th scope="col">M</th><th scope="col">L</th><th scope="col">XL</th></tr></thead><tbody><tr><th scope="row">' . $e( __( 'Chest', 'ai-site-importer' ) ) . '</th><td>–</td><td>–</td><td>–</td><td>–</td></tr><tr><th scope="row">' . $e( __( 'Waist', 'ai-site-importer' ) ) . '</th><td>–</td><td>–</td><td>–</td><td>–</td></tr><tr><th scope="row">' . $e( __( 'Length', 'ai-site-importer' ) ) . '</th><td>–</td><td>–</td><td>–</td><td>–</td></tr></tbody></table><p>' . $e( __( 'Fill in your own measurements here.', 'ai-site-importer' ) ) . '</p>';
        $s( 'wardrobe-product', __( 'Wardrobe: product page', 'ai-site-importer' ), __( 'Large pictures, sizes, a size guide, and what to wear with it.', 'ai-site-importer' ),
            $wrap( 'wardrobe-product', '<div class="ais-s-wardrobe-product__in">' . self::box( 'notices' ) . '<div class="ais-s-wardrobe-product__top smx-pp__top"><div class="ais-s-wardrobe-product__media">' . self::box( 'pictures' ) . '</div><div class="ais-s-wardrobe-product__info">' . self::box( 'crumbs' ) . $info . self::box( 'short' ) . self::box( 'add' )
                . $fold( __( 'Size guide', 'ai-site-importer' ), $size, false, '' ) . $fold( __( 'Good to know', 'ai-site-importer' ), self::box( 'highlights' ), true ) . $fold( __( 'About this product', 'ai-site-importer' ), self::box( 'desc' ) ) . $fold( __( 'Material and care', 'ai-site-importer' ), self::box( 'specs' ) ) . $fold( __( 'Delivery and returns', 'ai-site-importer' ), '<p>' . $e( __( 'Say how long delivery takes and what your rules for returns are.', 'ai-site-importer' ) ) . '</p>', false, '' ) . self::box( 'share' ) . '</div></div>' . $rest . $rev . $rel . '</div>', 'section', 'smx-pp is-stack' ),
            '&{' . $base . ';background:#fff;padding:0}&__in{' . $in( 1680, $g ) . '}&__top{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);gap:clamp(24px,4vw,76px);align-items:start}&__media{margin-left:calc(-1*' . $g . ')}&__info{display:grid;gap:16px;min-width:0;position:sticky;top:150px;padding:28px 0 40px}& h1{' . $h2 . ';font-size:clamp(34px,3.4vw,56px)}& h2{' . $h2 . ';font-size:clamp(32px,4vw,64px);margin-bottom:clamp(20px,2.4vw,36px)}& .smx-pp__part{margin-top:clamp(56px,7vw,104px)}' . $foldcss . '&__info details{margin-bottom:-16px}&__info details:last-of-type{margin-bottom:0}& table{width:100%;border-collapse:collapse;font-size:15px;margin-bottom:10px}& :is(th,td){padding:10px 6px;border-bottom:1px solid var(--smx-line,#dfe0e4);text-align:start}@media(min-width:901px){&.is-stack .woocommerce-product-gallery__wrapper{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px!important}&.is-stack .woocommerce-product-gallery__image:first-child{grid-column:1/-1}}@media(max-width:900px){&__top{grid-template-columns:minmax(0,1fr);gap:0}&__media{margin:0 calc(-1*' . $g . ')}&__info{position:static;padding:20px 0 30px}}' );

        /* ==== Pocket: phones ==== */
        $w  = $in( 1400, 'clamp(12px,2vw,28px)' );
        $h2 = 'margin:0;font-family:var(--ais-font-heading,inherit);font-weight:700;letter-spacing:-.04em;line-height:1.05;text-wrap:balance';
        $s( 'pocket-head', __( 'Pocket: floating header', 'ai-site-importer' ), __( 'A rounded bar with menu, search and cart.', 'ai-site-importer' ),
            $wrap( 'pocket-head', '<div class="ais-s-pocket-head__in"><div class="ais-s-pocket-head__bar"><a class="ais-s-pocket-head__logo" href="' . $home . '">' . $name . '</a>' . self::box( 'menu' ) . self::box( 'search' ) . '<div class="ais-s-pocket-head__links smx-hd__links">' . self::box( 'account' ) . self::box( 'saved' ) . self::box( 'cart' ) . '</div></div></div>', 'header', 'smx-hd' ),
            '&{' . $base . ';position:sticky;top:0;z-index:60;padding:12px 0;background:linear-gradient(var(--smx-bg,#f1f3fb) 62%,transparent)}&__in{' . $w . '}&__bar{display:flex;align-items:center;gap:clamp(8px,1.6vw,26px);background:#fff;border-radius:24px;padding:8px 12px 8px 24px;box-shadow:0 10px 34px rgba(13,18,48,.09)}&__logo{flex:none;font-family:var(--ais-font-heading,inherit);font-weight:800;font-size:24px;letter-spacing:-.05em;line-height:44px;color:inherit;text-decoration:none}&__links{display:flex;flex:none}@media(max-width:1000px){&__links .smx-head-link>span:not([class]){position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}}@media(max-width:760px){&{padding:8px 0}&__bar{flex-wrap:wrap;padding:6px 8px 10px 16px;gap:4px;border-radius:22px}&__logo{margin-right:auto;order:0}&__links{order:1}&__bar>[data-part=menu]{order:2}&__bar>[data-part=search]{order:3}&__links .smx-head-link{padding:0 10px}& .smx-allcats summary span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}& .smx-allcats summary{min-width:44px;justify-content:center}}' );
        $s( 'pocket-hero', __( 'Pocket: opening with a colour chooser', 'ai-site-importer' ), __( 'One product, large. Visitors press a colour and see it at once.', 'ai-site-importer' ),
            $wrap( 'pocket-hero', '<h1 class="screen-reader-text">' . $name . '</h1><div class="ais-s-pocket-hero__in">' . self::box( 'spot', ' data-key="m-aura-blue"' ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:4px 0 0}&__in{' . $w . '}' );
        $s( 'pocket-budget', __( 'Pocket: shop by budget', 'ai-site-importer' ), __( 'Three price ranges, worked out from your own products.', 'ai-site-importer' ),
            $wrap( 'pocket-budget', '<div class="ais-s-pocket-budget__in"><h2>' . $e( __( 'What would you like to spend?', 'ai-site-importer' ) ) . '</h2>' . self::box( 'budget', ' data-term="product_cat:phones"' ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:clamp(28px,3.4vw,52px) 0 0}&__in{' . $w . ';display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2.4fr);gap:28px;align-items:center}& h2{' . $h2 . ';font-size:clamp(24px,2.3vw,36px);max-width:12ch}@media(max-width:900px){&__in{grid-template-columns:minmax(0,1fr);gap:16px}& h2{max-width:none}}' );
        $s( 'pocket-row', __( 'Pocket: row of products', 'ai-site-importer' ), __( 'A heading and products to slide through.', 'ai-site-importer' ),
            $wrap( 'pocket-row', '<div class="ais-s-pocket-row__in"><div class="ais-s-pocket-row__top"><h2>' . $e( __( 'Phones people ask for', 'ai-site-importer' ) ) . '</h2><a href="' . $url . '">' . $e( __( 'See all', 'ai-site-importer' ) ) . '</a></div>' . self::box( 'row', ' data-term="product_cat:phones" data-order="date" data-count="12"' ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:clamp(48px,6vw,88px) 0 0;overflow-x:clip}&__in{' . $w . '}&__top{display:flex;justify-content:space-between;align-items:end;gap:20px;margin-bottom:24px}& h2{' . $h2 . ';font-size:clamp(28px,3.4vw,50px)}&__top a{font-weight:650;font-size:16px;color:var(--ais-accent,#2747e8);text-decoration:none;min-height:44px;display:inline-flex;align-items:center;white-space:nowrap}& .smx-row .smx-loop{grid-auto-columns:calc((100% - 3*16px)/4)!important;gap:16px!important}@media(max-width:1000px){& .smx-row .smx-loop{grid-auto-columns:36%!important}}@media(max-width:640px){&__in{padding-right:0}&__top{padding-right:14px}& .smx-row .smx-loop{grid-auto-columns:62%!important;gap:10px!important}}' );
        $tile = static fn( $k, $c, $t, $x, $p, $to ) => '<a class="ais-s-pocket-tiles__one ' . $k . '" style="background:' . $c . '" href="' . $to . '"><span><strong>' . $e( $t ) . '</strong><em>' . $e( $x ) . '</em></span>' . $pic( $p ) . '</a>';
        $s( 'pocket-tiles', __( 'Pocket: coloured tiles', 'ai-site-importer' ), __( 'One large and four small tiles.', 'ai-site-importer' ),
            $wrap( 'pocket-tiles', '<div class="ais-s-pocket-tiles__in">' . $tile( 'is-big', '#2a1d5e', __( 'The big one', 'ai-site-importer' ), __( 'Our largest phone, for people who read, watch and work on it.', 'ai-site-importer' ), 'm-max-violet', self::cat( 'phones' ) ) . $tile( '', '#ffd9cc', __( 'Power banks', 'ai-site-importer' ), __( 'A second charge in your bag', 'ai-site-importer' ), 'm-bank-black', self::cat( 'phone-extras' ) ) . $tile( '', '#d5e0ff', __( 'Watches', 'ai-site-importer' ), __( 'The time, and your steps', 'ai-site-importer' ), 'm-watch-blue', self::cat( 'wearables' ) ) . $tile( '', '#cfeedd', __( 'Cases', 'ai-site-importer' ), __( 'Soft inside, firm outside', 'ai-site-importer' ), 'm-case-sage', self::cat( 'phone-extras' ) ) . $tile( '', '#ffe7a8', __( 'Tablets', 'ai-site-importer' ), __( 'Draw, read, plan', 'ai-site-importer' ), 'm-tab-x', self::cat( 'tablets' ) ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:clamp(48px,6vw,88px) 0 0}&__in{' . $w . ';display:grid;grid-template-columns:minmax(0,1.5fr) repeat(2,minmax(0,1fr));grid-auto-rows:clamp(240px,23vw,330px);gap:16px}&__one{position:relative;overflow:hidden;border-radius:var(--smx-r,28px);padding:26px;color:#0d1230;text-decoration:none}&__one.is-big{grid-row:span 2;color:#fff;padding:clamp(26px,3vw,46px)}&__one strong{display:block;' . $h2 . ';font-size:clamp(21px,1.9vw,28px)}&__one em{display:block;margin-top:8px;font-style:normal;font-size:15px;line-height:1.45;max-width:20ch}&__one.is-big strong{font-size:clamp(34px,4.4vw,68px)}&__one.is-big em{font-size:18px;max-width:28ch;margin-top:14px}&__one img{position:absolute;right:-4%;bottom:-8%;width:62%;height:auto;transition:transform .6s cubic-bezier(.2,.8,.2,1)}&__one:not(.is-big) img{max-width:240px}&__one.is-big img{width:82%;right:2%;bottom:-12%}&__one:hover img{transform:translateY(-8px) rotate(-1.5deg)}@media(max-width:900px){&__in{grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:220px;gap:10px}&__one{padding:18px}&__one.is-big{grid-column:1/-1;grid-row:span 2}&__one.is-big img{width:76%}&__one:not(.is-big) img{width:66%;bottom:-6%}&__one em{font-size:14px}}',
            array( 'items' => array( '.ais-s-pocket-tiles__one', 'Tile' ) ) );
        $s( 'pocket-compare', __( 'Pocket: compare products', 'ai-site-importer' ), __( 'Products side by side. Visitors choose which. The lines come from the specifications of your products.', 'ai-site-importer' ),
            $wrap( 'pocket-compare', '<div class="ais-s-pocket-compare__in"><h2>' . $e( __( 'Put them side by side', 'ai-site-importer' ) ) . '</h2>' . self::box( 'compare', ' data-term="product_cat:phones"' ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:clamp(48px,6vw,88px) 0 0}&__in{' . $w . '}& h2{' . $h2 . ';font-size:clamp(28px,3.4vw,50px);margin-bottom:24px}' );
        $fact = static fn( $list ) => '<ul>' . $list . '</ul>';
        $s( 'pocket-facts', __( 'Pocket: delivery, returns, payment', 'ai-site-importer' ), __( 'Three short facts. Write your own rules.', 'ai-site-importer' ),
            $wrap( 'pocket-facts', '<div class="ais-s-pocket-facts__in">' . $fact( $lines ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:clamp(48px,6vw,88px) 0 clamp(48px,6vw,88px)}&__in{' . $w . '}& ul{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;list-style:none;margin:0;padding:0}& li{display:flex;gap:16px;align-items:center;background:#fff;border-radius:var(--smx-r2,22px);padding:24px;font-size:16px}& li strong{display:block}& svg{flex:none;color:var(--ais-accent,#2747e8)}@media(max-width:820px){& ul{grid-template-columns:minmax(0,1fr);gap:8px}& li{padding:16px 18px}}',
            array( 'items' => array( '.ais-s-pocket-facts li', 'Fact' ) ) );
        $s( 'pocket-foot', __( 'Pocket: footer', 'ai-site-importer' ), __( 'Links and contact details on your dark colour.', 'ai-site-importer' ),
            $wrap( 'pocket-foot', '<div class="ais-s-pocket-foot__in"><div class="is-about"><strong>' . $name . '</strong><p>' . $e( __( 'One or two lines about your shop.', 'ai-site-importer' ) ) . '</p></div>' . $cols . '</div>', 'footer' ),
            '&{' . $base . ';background:var(--ais-ink,#0d1230);color:#ccd3f0;border-radius:36px 36px 0 0;padding:clamp(40px,5vw,76px) 0 70px}&__in{' . $w . ';display:grid;grid-template-columns:minmax(0,1.7fr) repeat(3,minmax(0,1fr));gap:36px}& strong{display:block;margin-bottom:8px;color:#fff;font-size:15px}& .is-about strong{' . $h2 . ';font-size:clamp(30px,3.4vw,52px);margin-bottom:14px}& p{margin:0;max-width:32ch;line-height:1.6}& a{display:flex;align-items:center;min-height:44px;color:inherit;text-decoration:none;font-size:15px}& a:hover{color:#fff}@media(max-width:820px){&{padding-bottom:110px}&__in{grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 16px}& .is-about{grid-column:1/-1}}' );
        $s( 'pocket-list', __( 'Pocket: list page', 'ai-site-importer' ), __( 'Filters on the left, large rounded products on the right.', 'ai-site-importer' ),
            $wrap( 'pocket-list', '<div class="ais-s-pocket-list__in"><aside class="ais-s-pocket-list__side">' . self::box( 'filters' ) . '</aside><div class="ais-s-pocket-list__main smx-lp__main">' . self::box( 'notices' ) . self::box( 'crumbs' ) . self::box( 'archive-title' ) . self::box( 'archive-text' ) . self::box( 'products', ' data-cols="3"' ) . '</div></div>', 'section', 'smx-lp' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:14px 0 72px}&__in{' . $w . ';display:grid;grid-template-columns:280px minmax(0,1fr);gap:28px;align-items:start}&__side{background:#fff;border-radius:var(--smx-r,28px);padding:22px;position:sticky;top:104px;max-height:calc(100vh - 124px);overflow:auto;scrollbar-width:thin}& h1{' . $h2 . ';font-size:clamp(32px,4.4vw,64px);margin:6px 0 10px}@media(max-width:900px){&__in{grid-template-columns:minmax(0,1fr)}&__side{display:none}}' );
        $s( 'pocket-product', __( 'Pocket: product page', 'ai-site-importer' ), __( 'A large picture on a soft colour, versions with their price, and full specifications.', 'ai-site-importer' ),
            $wrap( 'pocket-product', '<div class="ais-s-pocket-product__in">' . self::box( 'notices' ) . self::box( 'crumbs' ) . '<div class="ais-s-pocket-product__top smx-pp__top"><div class="ais-s-pocket-product__media">' . self::box( 'pictures' ) . '</div><div class="ais-s-pocket-product__info">' . $info . self::box( 'add' ) . '<ul class="ais-s-pocket-product__lines">' . $lines . '</ul>' . self::box( 'share' ) . '</div></div>' . $more( __( 'The short version', 'ai-site-importer' ), self::box( 'highlights' ) ) . $rest . '<div class="ais-s-pocket-product__two">' . $more( __( 'About this product', 'ai-site-importer' ), self::box( 'desc' ) ) . $more( __( 'Specifications', 'ai-site-importer' ), self::box( 'specs' ) ) . '</div>' . $rev . $rel . '</div>', 'section', 'smx-pp' ),
            '&{' . $base . ';background:var(--smx-bg,#f1f3fb);padding:6px 0 72px}&__in{' . $w . ';display:grid;gap:16px}& [data-part=crumbs]{padding:4px 6px}&__top{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:16px;align-items:start}&__media{background:linear-gradient(160deg,#dbe3ff,#eef1fd);border-radius:var(--smx-r,28px);padding:clamp(10px,2vw,30px);position:sticky;top:104px}&__info,& .smx-pp__part{background:#fff;border-radius:var(--smx-r,28px);padding:clamp(18px,2.4vw,38px);min-width:0}&__info{display:grid;gap:18px}& h1{' . $h2 . ';font-size:clamp(28px,3vw,46px)}& h2{' . $h2 . ';font-size:clamp(23px,2.1vw,32px);margin-bottom:20px}&__two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:start}&__lines{list-style:none;margin:0;padding:16px 0 0;border-top:1px solid var(--smx-line,#dde2f3);display:grid;gap:12px}&__lines li{display:flex;gap:12px;align-items:center;font-size:15px}&__lines svg{flex:none;color:var(--ais-accent,#2747e8)}& .smx-pp__more{background:none;padding:clamp(18px,2.4vw,38px) 0 0}@media(max-width:900px){&__top,&__two{grid-template-columns:minmax(0,1fr)}&__media{position:static}}' );

        /* ==== Voltage: electronics ==== */
        $w  = $in( 1480, 'clamp(12px,1.8vw,24px)' );
        $h2 = 'margin:0;font-family:var(--ais-font-heading,inherit);font-weight:750;letter-spacing:-.03em;line-height:1.08;text-wrap:balance';
        $bg = 'background:var(--smx-bg,#eef2f2)';
        $s( 'voltage-head', __( 'Voltage: header with wide search', 'ai-site-importer' ), __( 'Menu, very wide search, account and cart, with quick links below.', 'ai-site-importer' ),
            $wrap( 'voltage-head', '<div class="ais-s-voltage-head__bar"><div class="ais-s-voltage-head__in"><a class="ais-s-voltage-head__logo" href="' . $home . '">' . $name . '</a>' . self::box( 'menu' ) . self::box( 'search' ) . '<div class="ais-s-voltage-head__links smx-hd__links">' . self::box( 'account' ) . self::box( 'saved' ) . self::box( 'cart' ) . '</div></div></div><div class="ais-s-voltage-head__row"><nav><a class="is-hot" href="' . $deal . '">' . $e( __( 'Deals', 'ai-site-importer' ) ) . '</a>' . self::box( 'links' ) . '<a class="is-end" href="' . $trk . '">' . $e( __( 'Track an order', 'ai-site-importer' ) ) . '</a></nav></div>', 'header', 'smx-hd' ),
            '&{' . $base . ';position:sticky;top:0;z-index:60;background:#fff;border-bottom:1px solid var(--smx-line,#d9e2e2)}&__bar{background:var(--ais-accent,#00616b);color:#fff}&__in{' . $w . ';display:flex;align-items:center;gap:clamp(12px,2vw,32px);padding-top:14px;padding-bottom:14px}&__logo{flex:none;font-family:var(--ais-font-heading,inherit);font-weight:800;font-size:28px;letter-spacing:-.045em;line-height:44px;color:#fff;text-decoration:none}&__links{display:flex;flex:none}&__bar :is(.smx-head-link,.smwp-cart){color:#fff}&__bar :is(.smx-head-link,.smwp-cart):hover{background:#ffffff22}&__bar :is(.smwp-cart__n,.smx-saved__n){background:#ffd23f!important;color:#10201f!important}& .smx-search{background:#fff;border-radius:8px}& .smx-search button[type=submit]{background:#ffd23f;color:#10201f;border-radius:6px}&__bar .smx-allcats summary{color:#fff;background:#ffffff1f;border-radius:8px;padding:0 18px}&__row nav{' . $w . ';display:flex;align-items:center;gap:clamp(14px,2vw,30px)}&__row nav>a{display:inline-flex;align-items:center;min-height:46px;color:inherit;text-decoration:none;font-weight:650;font-size:15px;white-space:nowrap}&__row nav>a:hover{color:var(--ais-accent,#00616b)}&__row .is-hot{color:#b3261e!important}&__row .is-end{margin-left:auto}&__row .smx-allcats{display:none}@media(max-width:820px){&__in{flex-wrap:wrap;gap:8px;padding-top:8px;padding-bottom:11px}&__logo{font-size:23px;margin-right:auto}&__in>[data-part=menu]{order:3}&__in>[data-part=search]{order:4}&__bar .smx-allcats summary{padding:0 14px}&__bar .smx-allcats summary span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}&__links .smx-head-link{padding:0 10px}&__row{display:none}}' );
        $slide = static fn( $c, $t, $x, $b, $p, $to, $k = '' ) => '<div class="ais-s-voltage-hero__slide' . $k . '" style="background:' . $c . '"><div class="ais-s-voltage-hero__text smx-ht"><h2>' . $e( $t ) . '</h2><p>' . $e( $x ) . '</p><a href="' . $to . '">' . $e( $b ) . '</a></div><div class="ais-s-voltage-hero__pic smx-hp">' . $pic( $p, $soon ) . '</div></div>';
        $side  = static fn( $c, $t, $x, $p, $to ) => '<a class="ais-s-voltage-hero__tile" style="background:' . $c . '" href="' . $to . '"><span><strong>' . $e( $t ) . '</strong><em>' . $e( $x ) . '</em></span>' . $pic( $p ) . '</a>';
        $s( 'voltage-hero', __( 'Voltage: banners and two offers', 'ai-site-importer' ), __( 'Large sliding banners with two offers beside them.', 'ai-site-importer' ),
            $wrap( 'voltage-hero', '<h1 class="screen-reader-text">' . $name . '</h1><div class="ais-s-voltage-hero__in"><div class="ais-s-voltage-hero__box" data-smx-slides><div class="ais-s-voltage-hero__track">' . $slide( '#0b2f3a', __( 'Cinema, without the queue', 'ai-site-importer' ), __( 'Large screens with deep colour and a sound bar to match.', 'ai-site-importer' ), __( 'Shop televisions', 'ai-site-importer' ), 'e-tv-x', self::cat( 'tv-sound' ), ' is-dark' ) . $slide( '#ffd23f', __( 'Laundry that keeps quiet', 'ai-site-importer' ), __( 'Washing machines you will not hear from the next room.', 'ai-site-importer' ), __( 'Shop washing machines', 'ai-site-importer' ), 'e-wash-white', self::cat( 'home-machines' ) ) . $slide( '#d6def7', __( 'Work from any table', 'ai-site-importer' ), __( 'Light laptops that last through the day.', 'ai-site-importer' ), __( 'Shop laptops', 'ai-site-importer' ), 'e-lap-silver', self::cat( 'computing' ) ) . '</div></div><div class="ais-s-voltage-hero__side">' . $side( '#f4cfc6', __( 'Coffee, your way', 'ai-site-importer' ), __( 'Coffee machines', 'ai-site-importer' ), 'e-coffee-red', self::cat( 'kitchen-machines' ) ) . $side( '#cfe8e2', __( 'Pictures worth keeping', 'ai-site-importer' ), __( 'Cameras', 'ai-site-importer' ), 'e-cam-silver', self::cat( 'cameras' ) ) . '</div></div>' ),
            '&{' . $base . ';' . $bg . ';padding:16px 0 0}&__in{' . $w . ';display:grid;grid-template-columns:minmax(0,3fr) minmax(0,1fr);gap:14px}&__box{position:relative;min-width:0}&__track{display:grid;grid-auto-flow:column;grid-auto-columns:100%;height:100%;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;border-radius:var(--smx-r,12px)}&__track::-webkit-scrollbar{display:none}&__slide{scroll-snap-align:start;scroll-snap-stop:always;display:grid;grid-template-columns:minmax(0,.82fr) minmax(0,1.18fr);align-items:center;min-height:clamp(380px,36vw,540px);overflow:hidden;color:#10201f}&__slide.is-dark{color:#fff}&__text{padding:36px 0 56px clamp(28px,4vw,72px);position:relative;z-index:2}& h2{' . $h2 . ';font-size:clamp(32px,4.2vw,66px);letter-spacing:-.045em}& p{margin:14px 0 26px;font-size:18px;line-height:1.5;max-width:30ch}&__text a{display:inline-flex;align-items:center;min-height:52px;padding:0 26px;border-radius:var(--smx-r3,8px);background:#10201f;color:#fff;font-weight:700;text-decoration:none}& .is-dark a{background:#ffd23f;color:#10201f}&__pic{padding:16px 22px 16px 0}&__pic img{display:block;width:100%;height:auto;max-height:520px;object-fit:contain}&__side{display:grid;gap:14px}&__tile{position:relative;overflow:hidden;border-radius:var(--smx-r,12px);padding:22px;color:#10201f;text-decoration:none;min-height:180px}&__tile strong{display:block;' . $h2 . ';font-size:clamp(19px,1.6vw,25px);max-width:9ch}&__tile em{display:block;font-style:normal;margin-top:6px;font-size:15px}&__tile img{position:absolute;right:-6%;bottom:-8%;width:66%;height:auto;transition:transform .5s cubic-bezier(.2,.8,.2,1)}&__tile:hover img{transform:scale(1.06)}@media(max-width:1000px){&__in{grid-template-columns:minmax(0,1fr)}&__side{grid-template-columns:repeat(2,minmax(0,1fr))}&__tile img{width:52%}}@media(max-width:640px){&{padding-top:10px}&__in{gap:10px}&__side{gap:10px}&__slide{grid-template-columns:minmax(0,1fr);min-height:0;align-content:start}&__text{padding:22px 20px 0}& p{margin:8px 0 14px;font-size:16px}&__pic{padding:0 20px 34px}&__pic img{max-height:250px}&__tile{padding:14px;min-height:158px}&__tile em{display:none}&__tile img{width:62%}}',
            array( 'items' => array( '.ais-s-voltage-hero__slide', 'Banner' ) ) );
        $top = '&{' . $base . ';' . $bg . ';padding:clamp(30px,3.4vw,52px) 0 0;overflow-x:clip}&__in{' . $w . '}&__top{display:flex;align-items:center;flex-wrap:wrap;gap:8px 20px;margin-bottom:16px}& h2{' . $h2 . ';font-size:clamp(24px,2.5vw,38px)}&__top>a{margin-left:auto;color:var(--ais-accent,#00616b);font-weight:700;font-size:15px;text-decoration:none;min-height:44px;display:inline-flex;align-items:center;white-space:nowrap}&__top>a:hover{text-decoration:underline}& .smx-row .smx-loop{grid-auto-columns:calc((100% - 4*12px)/5)!important;gap:12px!important}@media(max-width:1000px){& .smx-row .smx-loop{grid-auto-columns:32%!important}}@media(max-width:640px){&__in{padding-right:0}&__top{padding-right:12px}& .smx-row .smx-loop{grid-auto-columns:56%!important;gap:8px!important}}';
        $s( 'voltage-deals', __( 'Voltage: deals', 'ai-site-importer' ), __( 'Products on sale. When a sale has an end date, a countdown to it appears by itself.', 'ai-site-importer' ),
            $wrap( 'voltage-deals', '<div class="ais-s-voltage-deals__in"><div class="ais-s-voltage-deals__top"><h2>' . $e( __( 'Prices that end soon', 'ai-site-importer' ) ) . '</h2>' . self::box( 'until' ) . '<a href="' . $deal . '">' . $e( __( 'See all deals', 'ai-site-importer' ) ) . '</a></div>' . self::box( 'row', ' data-term="only:sale" data-order="date" data-count="12"' ) . '</div>' ), $top );
        $s( 'voltage-row', __( 'Voltage: row of products', 'ai-site-importer' ), __( 'A heading and products to slide through.', 'ai-site-importer' ),
            $wrap( 'voltage-row', '<div class="ais-s-voltage-row__in"><div class="ais-s-voltage-row__top"><h2>' . $e( __( 'New this week', 'ai-site-importer' ) ) . '</h2><a href="' . $url . '">' . $e( __( 'See all', 'ai-site-importer' ) ) . '</a></div>' . self::box( 'row', ' data-term="" data-order="date" data-count="12"' ) . '</div>' ), $top );
        $room = static fn( $c, $t, $list, $p, $to ) => '<a class="ais-s-voltage-rooms__one" style="background:' . $c . '" href="' . $to . '">' . $pic( $p ) . '<span><strong>' . $e( $t ) . '</strong><em>' . $e( $list ) . '</em></span></a>';
        $s( 'voltage-rooms', __( 'Voltage: shop by room', 'ai-site-importer' ), __( 'Three wide pictures for three rooms.', 'ai-site-importer' ),
            $wrap( 'voltage-rooms', '<div class="ais-s-voltage-rooms__in"><h2>' . $e( __( 'Which room is it for?', 'ai-site-importer' ) ) . '</h2><div>' . $room( '#c9dcd9', __( 'Kitchen', 'ai-site-importer' ), __( 'Fridges, microwaves, coffee machines', 'ai-site-importer' ), 'e-fridge-steel', self::cat( 'kitchen-machines' ) ) . $room( '#e8ddd0', __( 'Living room', 'ai-site-importer' ), __( 'Televisions and sound', 'ai-site-importer' ), 'e-bar-x', self::cat( 'tv-sound' ) ) . $room( '#ccd7ea', __( 'Desk', 'ai-site-importer' ), __( 'Laptops, screens, routers', 'ai-site-importer' ), 'e-mon-x', self::cat( 'computing' ) ) . '</div></div>' ),
            '&{' . $base . ';' . $bg . ';padding:clamp(30px,3.4vw,52px) 0 0}&__in{' . $w . '}& h2{' . $h2 . ';font-size:clamp(24px,2.5vw,38px);margin-bottom:16px}&__in>div{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}&__one{display:flex;flex-direction:column;border-radius:var(--smx-r,12px);overflow:hidden;color:inherit;text-decoration:none}&__one img{width:100%;height:auto;aspect-ratio:1.25;object-fit:contain;padding:14px 14px 0;transition:transform .5s cubic-bezier(.2,.8,.2,1)}&__one:hover img{transform:scale(1.04)}&__one span{padding:4px 24px 24px}&__one strong{display:block;' . $h2 . ';font-size:clamp(20px,1.8vw,27px)}&__one em{display:block;margin-top:5px;font-style:normal;font-size:15px}@media(max-width:760px){&__in>div{grid-template-columns:minmax(0,1fr);gap:10px}&__one{flex-direction:row;align-items:center}&__one img{width:42%;aspect-ratio:1;padding:8px}&__one span{padding:14px}}',
            array( 'items' => array( '.ais-s-voltage-rooms__one', 'Room' ) ) );
        $s( 'voltage-screen', __( 'Voltage: one product in the dark', 'ai-site-importer' ), __( 'One product very large, with its price.', 'ai-site-importer' ),
            $wrap( 'voltage-screen', '<div class="ais-s-voltage-screen__in">' . self::box( 'spot', ' data-key="e-tv2-x"' ) . '</div>' ),
            '&{' . $base . ';' . $bg . ';padding:clamp(30px,3.4vw,52px) 0 0}&__in{' . $w . '}& .smx-spot{--smx-spot:#0b2f3a;color:#fff;border-radius:var(--smx-r,12px)}& .smx-shop a.smx-spot__go{background:#ffd23f;color:#10201f}' );
        $s( 'voltage-grid', __( 'Voltage: many products', 'ai-site-importer' ), __( 'A close grid with a button that loads more.', 'ai-site-importer' ),
            $wrap( 'voltage-grid', '<div class="ais-s-voltage-grid__in"><h2>' . $e( __( 'Everything else', 'ai-site-importer' ) ) . '</h2>' . self::box( 'grid', ' data-term="" data-order="popular" data-count="12"' ) . '</div>' ),
            '&{' . $base . ';' . $bg . ';padding:clamp(30px,3.4vw,52px) 0 0}&__in{' . $w . '}& h2{' . $h2 . ';font-size:clamp(24px,2.5vw,38px);margin-bottom:16px}' );
        $s( 'voltage-facts', __( 'Voltage: delivery, returns, payment', 'ai-site-importer' ), __( 'Short facts in one line. Write your own rules.', 'ai-site-importer' ),
            $wrap( 'voltage-facts', '<div class="ais-s-voltage-facts__in"><ul>' . $lines . '</ul></div>' ),
            '&{' . $base . ';' . $bg . ';padding:clamp(30px,3.4vw,52px) 0}&__in{' . $w . '}& ul{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));list-style:none;margin:0;padding:0;background:#fff;border-radius:var(--smx-r,12px)}& li{display:flex;gap:16px;align-items:center;padding:24px 28px;font-size:16px}& li+li{border-inline-start:1px solid var(--smx-line,#d9e2e2)}& li strong{display:block}& svg{flex:none;color:var(--ais-accent,#00616b)}@media(max-width:820px){& ul{grid-template-columns:minmax(0,1fr)}& li{padding:16px 18px}& li+li{border-inline-start:0;border-top:1px solid var(--smx-line,#d9e2e2)}}',
            array( 'items' => array( '.ais-s-voltage-facts li', 'Fact' ) ) );
        $s( 'voltage-foot', __( 'Voltage: footer', 'ai-site-importer' ), __( 'Links and contact details.', 'ai-site-importer' ),
            $wrap( 'voltage-foot', '<div class="ais-s-voltage-foot__in"><div class="is-about"><strong>' . $name . '</strong><p>' . $e( __( 'One or two lines about your shop.', 'ai-site-importer' ) ) . '</p></div>' . $cols . '</div>', 'footer' ),
            '&{' . $base . ';background:#0b2f3a;color:#c9dadd;padding:clamp(36px,4vw,64px) 0 60px}&__in{' . $w . ';display:grid;grid-template-columns:minmax(0,1.7fr) repeat(3,minmax(0,1fr));gap:36px}& strong{display:block;margin-bottom:8px;color:#fff;font-size:15px}& .is-about strong{font-size:28px;letter-spacing:-.045em;font-family:var(--ais-font-heading,inherit)}& p{margin:0;max-width:32ch;line-height:1.6}& a{display:flex;align-items:center;min-height:44px;color:inherit;text-decoration:none;font-size:15px}& a:hover{color:#ffd23f}@media(max-width:820px){&{padding-bottom:110px}&__in{grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 16px}& .is-about{grid-column:1/-1}}' );
        $s( 'voltage-product', __( 'Voltage: product page', 'ai-site-importer' ), __( 'Pictures, choices and a buying box, with links to specifications and reviews.', 'ai-site-importer' ),
            $wrap( 'voltage-product', '<div class="ais-s-voltage-product__in">' . self::box( 'notices' ) . self::box( 'crumbs' ) . '<div class="ais-s-voltage-product__top smx-pp__top"><div class="ais-s-voltage-product__media">' . self::box( 'pictures' ) . '</div><div class="ais-s-voltage-product__info">' . self::box( 'title' ) . self::box( 'rating' ) . self::box( 'highlights' ) . '</div><div class="ais-s-voltage-product__buy">' . self::box( 'price' ) . self::box( 'add' ) . '<ul>' . $lines . '</ul>' . self::box( 'share' ) . '</div></div><nav class="ais-s-voltage-product__jump"><a href="#about">' . $e( __( 'About', 'ai-site-importer' ) ) . '</a><a href="#specs">' . $e( __( 'Specifications', 'ai-site-importer' ) ) . '</a><a href="#reviews-part">' . $e( __( 'Reviews', 'ai-site-importer' ) ) . '</a></nav>' . $rest . '<div class="ais-s-voltage-product__two">' . $more( __( 'Specifications', 'ai-site-importer' ), self::box( 'specs' ), 'specs' ) . $more( __( 'About this product', 'ai-site-importer' ), self::box( 'desc' ), 'about' ) . '</div>' . $rev . $rel . '</div>', 'section', 'smx-pp' ),
            '&{' . $base . ';' . $bg . ';padding:12px 0 8px}&__in{' . $w . ';display:grid;gap:14px}&__top{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr) 380px;gap:clamp(18px,2.4vw,40px);align-items:start;background:#fff;border-radius:var(--smx-r,12px);padding:clamp(14px,2vw,30px)}&__info,&__buy{display:grid;gap:14px;min-width:0}&__buy{border:1px solid var(--smx-line,#d9e2e2);border-radius:var(--smx-r,12px);padding:20px;position:sticky;top:170px}&__buy ul:not([class]){list-style:none;margin:4px 0 0;padding:14px 0 0;border-top:1px solid var(--smx-line,#d9e2e2);display:grid;gap:10px;font-size:15px}&__buy ul:not([class]) li{display:flex;gap:12px;align-items:center}&__buy ul:not([class]) svg{flex:none;color:var(--ais-accent,#00616b)}& h1{' . $h2 . ';font-size:clamp(24px,2.3vw,36px)}& h2{' . $h2 . ';font-size:clamp(21px,1.8vw,27px);margin-bottom:18px}& .smx-pp__part{background:#fff;border-radius:var(--smx-r,12px);padding:clamp(16px,2vw,30px);min-width:0;scroll-margin-top:190px}& .smx-highlights{grid-template-columns:minmax(0,1fr)!important}&__jump{display:flex;gap:8px;overflow-x:auto;scrollbar-width:none}&__jump a{display:inline-flex;align-items:center;min-height:44px;padding:0 18px;background:#fff;border-radius:var(--smx-r3,8px);color:inherit;font-weight:650;font-size:15px;text-decoration:none;white-space:nowrap}&__jump a:hover{color:var(--ais-accent,#00616b)}&__two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;align-items:start}@media(max-width:1240px){&__top{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}&__media{grid-row:span 2}&__buy{position:static}}@media(max-width:820px){&__top,&__two{grid-template-columns:minmax(0,1fr)}&__media{grid-row:auto}&__buy{border:0;padding:0}}' );

        /* ==== Solo: one brand ==== */
        $g  = 'clamp(16px,3.6vw,60px)';
        $h2 = 'margin:0;font-family:var(--ais-font-heading,inherit);font-weight:600;letter-spacing:-.05em;line-height:.98;text-wrap:balance';
        $s( 'solo-head', __( 'Solo: dark header', 'ai-site-importer' ), __( 'Your name, a few links and small icons on a dark ground.', 'ai-site-importer' ),
            $wrap( 'solo-head', '<div class="ais-s-solo-head__in"><a class="ais-s-solo-head__logo" href="' . $home . '">' . $name . '</a>' . self::box( 'links' ) . '<div class="ais-s-solo-head__links smx-hd__links">' . self::box( 'find' ) . self::box( 'account' ) . self::box( 'saved' ) . self::box( 'cart' ) . '</div></div>', 'header', 'smx-hd' ),
            '&{' . $base . ';position:sticky;top:0;z-index:60;background:var(--ais-ink,#1f0f1a);color:#fff}&__in{' . $in( 1680, $g ) . ';display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:20px;min-height:70px}&__logo{font-family:var(--ais-font-heading,inherit);font-weight:650;font-size:25px;letter-spacing:-.06em;line-height:44px;color:#fff;text-decoration:none}& [data-part=links] .smx-links{max-height:44px}&__links{display:flex;justify-content:flex-end}&__in :is(.smx-head-link,.smwp-cart,.smx-links>a){color:#fff}&__in :is(.smx-head-link,.smwp-cart):hover{background:#ffffff1c}&__links .smx-head-link{padding:0 11px}&__links .smx-head-link>span:not([class]){position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}& [data-part=links] .smx-allcats.is-phone{display:none}@media(max-width:820px){&__in{grid-template-columns:auto minmax(0,1fr) auto;min-height:62px;gap:6px}& [data-part=links]{order:-1}& [data-part=links] .smx-allcats.is-phone{display:block}& [data-part=links] .smx-links{display:none}& .smx-allcats summary{min-width:44px;justify-content:center;margin-left:-11px;color:#fff}& .smx-allcats summary span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}&__logo{font-size:22px}&__links .smx-head-link{padding:0 9px}}' );
        $s( 'solo-hero', __( 'Solo: opening', 'ai-site-importer' ), __( 'One word behind your product, one sentence, one button.', 'ai-site-importer' ),
            $wrap( 'solo-hero', '<div class="ais-s-solo-hero__in is-seen"><h1>' . $e( __( 'Hear the room', 'ai-site-importer' ) ) . '</h1><div class="ais-s-solo-hero__pic smx-hp">' . $pic( 'o-cans-plum', $soon ) . '</div><div class="ais-s-solo-hero__text smx-ht"><p>' . $e( __( 'Say in one line what your best product does for the person who uses it.', 'ai-site-importer' ) ) . '</p><a href="' . self::cat( 'headphones' ) . '">' . $e( __( 'See the headphones', 'ai-site-importer' ) ) . '</a></div></div>' ),
            '&{' . $base . ';background:radial-gradient(60% 70% at 50% 46%,#6d3352 0,#3a1a2e 48%,var(--ais-ink,#1f0f1a) 100%);color:#fff;overflow:hidden}&__in{' . $in( 1680, $g ) . ';position:relative;display:grid;min-height:min(860px,calc(100vh - 70px));grid-template-rows:minmax(0,1fr) auto}& h1{grid-area:1/1;align-self:center;text-align:center;' . $h2 . ';font-size:clamp(54px,13.6vw,250px);letter-spacing:-.075em;white-space:nowrap;opacity:.94}&__pic{grid-area:1/1;display:grid;place-items:center;min-height:0;z-index:1}&__pic img{width:min(64vw,680px);height:auto;filter:drop-shadow(0 50px 60px rgba(0,0,0,.5))}&__text{position:relative;z-index:2;display:flex;justify-content:space-between;align-items:center;gap:26px;padding:0 0 clamp(26px,3.4vw,52px)}& p{margin:0;font-size:clamp(17px,1.5vw,22px);line-height:1.45;max-width:34ch}& a{flex:none;display:inline-flex;align-items:center;min-height:58px;padding:0 34px;border-radius:99px;background:#fff;color:#1f0f1a;font-weight:650;font-size:16px;text-decoration:none;transition:background .2s,color .2s}& a:hover{background:var(--ais-accent,#b8402c);color:#fff}@media(max-width:760px){&__in{min-height:calc(100svh - 62px)}& h1{white-space:normal;font-size:23vw;align-self:start;padding-top:22px;text-align:start}&__pic{align-self:end}&__pic img{width:92vw}&__text{flex-direction:column;align-items:stretch;text-align:start;gap:18px}& a{justify-content:center}}' );
        $s( 'solo-spot', __( 'Solo: choose your colour', 'ai-site-importer' ), __( 'One product with its colours. The background follows the colour.', 'ai-site-importer' ),
            $wrap( 'solo-spot', '<div class="ais-s-solo-spot__in">' . self::box( 'spot', ' data-key="o-cans-plum"' ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f5f0f2)}& .smx-spot{border-radius:0;min-height:min(820px,92vh)}&__in{max-width:none}' );
        $pt = static fn( $t, $x, $p ) => '<li><div>' . $pic( $p ) . '</div><section><h3>' . $e( $t ) . '</h3><p>' . $e( $x ) . '</p></section></li>';
        $s( 'solo-points', __( 'Solo: three reasons', 'ai-site-importer' ), __( 'Pictures that stay in place while the next one slides over them.', 'ai-site-importer' ),
            $wrap( 'solo-points', '<ul>' . $pt( __( 'Closes the door on noise', 'ai-site-importer' ), __( 'Write what your product really does here. One idea per picture works best.', 'ai-site-importer' ), 'o-cans-plum-side' ) . $pt( __( 'Soft where it matters', 'ai-site-importer' ), __( 'A detail people notice after an hour, not in the first minute.', 'ai-site-importer' ), 'o-cans-plum-near' ) . $pt( __( 'Yours for a long time', 'ai-site-importer' ), __( 'Say which parts can be replaced and how you help when something breaks.', 'ai-site-importer' ), 'o-cans-plum-front' ) . '</ul>' ),
            '&{' . $base . ';background:var(--ais-ink,#1f0f1a);color:#fff}& ul{list-style:none;margin:0;padding:0}& li{position:sticky;top:70px;display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);min-height:calc(100vh - 70px);background:#2c1625}& li:nth-child(2){background:#442036}& li:nth-child(3){background:#5f2c49}& li>div{display:grid;place-items:center;overflow:hidden}& img{width:min(84%,760px);height:auto;filter:drop-shadow(0 40px 50px rgba(0,0,0,.4))}& li:nth-child(2) img{-webkit-mask-image:linear-gradient(transparent,#000 14%);mask-image:linear-gradient(transparent,#000 14%)}& section{align-self:center;padding:0 ' . $g . ' 0 0}& h3{' . $h2 . ';font-size:clamp(38px,5.6vw,96px)}& p{margin:26px 0 0;font-size:clamp(17px,1.4vw,21px);line-height:1.6;max-width:36ch;color:#ecdfe6}@media(max-width:820px){& li{position:relative;top:0;grid-template-columns:minmax(0,1fr);min-height:0;padding-top:28px;grid-template-rows:minmax(0,1fr) auto}& section{padding:18px 16px 52px}& img{width:88%}& p{margin-top:14px}}@media(prefers-reduced-motion:reduce){& li{position:static}}',
            array( 'items' => array( '.ais-s-solo-points li', 'Reason' ) ) );
        $s( 'solo-wide', __( 'Solo: second product, full width', 'ai-site-importer' ), __( 'A strong colour for another product.', 'ai-site-importer' ),
            $wrap( 'solo-wide', '<div class="ais-s-solo-wide__in"><h2>' . $e( __( 'Take it outside', 'ai-site-importer' ) ) . '</h2>' . $pic( 'o-tube-ink' ) . '<div><p>' . $e( __( 'A speaker with a strap, for balconies, picnics and long evenings.', 'ai-site-importer' ) ) . '</p><a href="' . self::cat( 'speakers' ) . '">' . $e( __( 'See the speakers', 'ai-site-importer' ) ) . '</a></div></div>' ),
            '&{' . $base . ';position:relative;background:#c8432c;color:#fff;overflow:hidden}&__in{' . $in( 1680, $g ) . ';display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.25fr);grid-template-rows:auto auto;align-items:center;gap:0 clamp(16px,3vw,50px);min-height:min(760px,88vh)}& h2{' . $h2 . ';font-size:clamp(54px,9vw,164px);align-self:end}& img{grid-column:2;grid-row:1/span 2;width:112%;height:auto;filter:drop-shadow(0 40px 44px rgba(60,8,0,.45))}&__in>div{align-self:start}& p{margin:24px 0 26px;font-size:clamp(17px,1.5vw,22px);line-height:1.45;max-width:28ch;font-weight:500}& a{display:inline-flex;align-items:center;min-height:58px;padding:0 34px;border-radius:99px;background:#1f0f1a;color:#fff;font-weight:650;text-decoration:none}& a:hover{background:#fff;color:#1f0f1a}@media(max-width:760px){&__in{grid-template-columns:minmax(0,1fr);grid-template-rows:none;padding-top:46px;padding-bottom:46px}& h2{font-size:19vw}& img{grid-column:1;grid-row:auto;width:100%}}' );
        $s( 'solo-range', __( 'Solo: the whole range', 'ai-site-importer' ), __( 'All your products, large.', 'ai-site-importer' ),
            $wrap( 'solo-range', '<div class="ais-s-solo-range__in"><div class="ais-s-solo-range__top"><h2>' . $e( __( 'The whole family', 'ai-site-importer' ) ) . '</h2><a href="' . $url . '">' . $e( __( 'See all', 'ai-site-importer' ) ) . '</a></div>' . self::box( 'row', ' data-term="" data-order="date" data-count="12"' ) . '</div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f5f0f2);padding:clamp(64px,8vw,128px) 0;overflow-x:clip}&__in{' . $in( 1680, $g ) . '}&__top{display:flex;justify-content:space-between;align-items:end;gap:20px;margin-bottom:clamp(24px,3vw,48px)}& h2{' . $h2 . ';font-size:clamp(38px,6vw,96px)}&__top a{color:inherit;font-weight:650;min-height:44px;display:inline-flex;align-items:center;white-space:nowrap;text-underline-offset:6px}& .smx-row .smx-loop{grid-auto-columns:calc((100% - 2*18px)/3)!important;gap:18px!important}@media(max-width:1000px){& .smx-row .smx-loop{grid-auto-columns:44%!important}}@media(max-width:640px){&__in{padding-right:0}&__top{padding-right:16px}& .smx-row .smx-loop{grid-auto-columns:74%!important;gap:10px!important}}' );
        $s( 'solo-story', __( 'Solo: your story', 'ai-site-importer' ), __( 'A few honest sentences, set large.', 'ai-site-importer' ),
            $wrap( 'solo-story', '<div class="ais-s-solo-story__in"><p>' . $e( __( 'Tell people why you started, in the words you would use at a table with friends. Three sentences, set this large, are more than enough.', 'ai-site-importer' ) ) . '</p></div>' ),
            '&{' . $base . ';background:var(--smx-bg,#f5f0f2);padding:0 0 clamp(72px,9vw,150px)}&__in{' . $in( 1680, $g ) . '}& p{margin:0;font-family:var(--ais-font-heading,inherit);font-weight:500;font-size:clamp(28px,4.4vw,72px);line-height:1.14;letter-spacing:-.045em;max-width:22ch;text-wrap:pretty}' );
        $s( 'solo-foot', __( 'Solo: footer', 'ai-site-importer' ), __( 'Links on a dark ground with your name very large.', 'ai-site-importer' ),
            $wrap( 'solo-foot', '<div class="ais-s-solo-foot__in"><div class="is-about"><p>' . $e( __( 'One or two lines about your brand.', 'ai-site-importer' ) ) . '</p></div>' . $cols . '</div><div class="ais-s-solo-foot__name">' . $name . '</div>', 'footer' ),
            '&{' . $base . ';background:var(--ais-ink,#1f0f1a);color:#d9c8d1;padding:clamp(48px,6vw,96px) 0 0;overflow:hidden}&__in{' . $in( 1680, $g ) . ';display:grid;grid-template-columns:minmax(0,1.6fr) repeat(3,minmax(0,1fr));gap:36px}& strong{display:block;margin-bottom:8px;color:#fff;font-size:15px;font-weight:650}& .is-about p{margin:0;font-size:clamp(20px,2vw,30px);line-height:1.3;letter-spacing:-.03em;color:#fff;max-width:18ch}& a{display:flex;align-items:center;min-height:44px;color:inherit;text-decoration:none;font-size:15px}& a:hover{color:#fff}&__name{' . $in( 1680, $g ) . ';' . $h2 . ';color:#e2573f;font-size:clamp(80px,21vw,390px);letter-spacing:-.085em;line-height:.82;margin-top:clamp(40px,6vw,100px);white-space:nowrap}@media(max-width:820px){&{padding-bottom:70px}&__in{grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 16px}& .is-about{grid-column:1/-1}}' );
        $s( 'solo-list', __( 'Solo: list page', 'ai-site-importer' ), __( 'Large products on their own ground. Filters open from the side.', 'ai-site-importer' ),
            $wrap( 'solo-list', '<div class="ais-s-solo-list__in"><aside class="ais-s-solo-list__side">' . self::box( 'filters' ) . '</aside><div class="ais-s-solo-list__main smx-lp__main">' . self::box( 'notices' ) . self::box( 'archive-title' ) . self::box( 'archive-text' ) . self::box( 'products', ' data-cols="3"' ) . '</div></div>', 'section', 'smx-lp is-wide' ),
            '&{' . $base . ';background:var(--smx-bg,#f5f0f2);padding:clamp(28px,4vw,64px) 0 clamp(64px,7vw,110px)}&__in{' . $in( 1680, $g ) . '}&__side{display:none}& h1{' . $h2 . ';font-size:clamp(44px,8vw,130px);margin-bottom:14px!important}& .smx-list .smx-loop[style]{gap:18px!important}' );
        $s( 'solo-product', __( 'Solo: product page', 'ai-site-importer' ), __( 'The product on a dark stage, the buying box beside it, large highlights below.', 'ai-site-importer' ),
            $wrap( 'solo-product', '<div class="ais-s-solo-product__stage"><div class="ais-s-solo-product__in">' . self::box( 'notices' ) . '<div class="ais-s-solo-product__top smx-pp__top"><div class="ais-s-solo-product__media">' . self::box( 'pictures' ) . '</div><div class="ais-s-solo-product__info">' . $info . self::box( 'short' ) . self::box( 'add' ) . self::box( 'share' ) . '</div></div></div></div><div class="ais-s-solo-product__in">' . '<div class="ais-s-solo-product__points smx-bare">' . self::box( 'highlights' ) . '</div><div class="ais-s-solo-product__two">' . $more( __( 'About this product', 'ai-site-importer' ), self::box( 'desc' ) ) . $more( __( 'Specifications', 'ai-site-importer' ), self::box( 'specs' ) ) . '</div>' . $rest . $rev . $rel . '</div>', 'section', 'smx-pp' ),
            '&{' . $base . ';background:var(--smx-bg,#f5f0f2);padding:0 0 clamp(56px,7vw,110px)}&__in{' . $in( 1680, $g ) . '}&__stage{background:radial-gradient(50% 80% at 30% 50%,#6d3352 0,#3a1a2e 55%,var(--ais-ink,#1f0f1a) 100%);padding:clamp(12px,2vw,34px) 0 clamp(24px,3.4vw,56px)}&__top{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:clamp(20px,4vw,70px);align-items:center}&__media{--smx-pic:transparent;min-width:0}&__info{display:grid;gap:16px;background:#fff;border-radius:28px;padding:clamp(20px,2.6vw,42px);min-width:0}& h1{' . $h2 . ';font-size:clamp(30px,3.3vw,54px)}& h2{' . $h2 . ';font-size:clamp(28px,3.4vw,54px);margin-bottom:26px}& .smx-pp__part{margin-top:clamp(52px,6vw,100px);min-width:0}&__two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:clamp(28px,5vw,90px);align-items:start}&__points{margin-top:clamp(44px,5vw,84px)}&__points .smx-highlights{gap:0;border-top:1px solid #cdbfc7;grid-template-columns:minmax(0,1fr)!important}&__points .smx-highlights li{background:none!important;border-bottom:1px solid #cdbfc7;border-radius:0!important;padding:clamp(14px,1.8vw,28px) 0!important;font-family:var(--ais-font-heading,inherit);font-size:clamp(22px,3vw,48px);letter-spacing:-.04em;line-height:1.15}&__points .smx-highlights li:before{display:none!important}@media(max-width:900px){&__top,&__two{grid-template-columns:minmax(0,1fr)}}' );
        return $all;
    }

    /* ---- The parts these designs use --------------------------------------------- */

    public static function parts() {
        return array(
            'spot'    => array( __( 'One product with its colours', 'ai-site-importer' ), '' ),
            'look'    => array( __( 'A product with what goes with it', 'ai-site-importer' ), '' ),
            'colours' => array( __( 'Shop by colour', 'ai-site-importer' ), '' ),
            'budget'  => array( __( 'Shop by budget', 'ai-site-importer' ), '' ),
            'compare' => array( __( 'Compare products', 'ai-site-importer' ), '' ),
        );
    }

    /** The chosen product, or the newest featured one, so that a new section is never empty. */
    private static function chosen( array $o ) {
        $p = ! empty( $o['product'] ) ? wc_get_product( absint( $o['product'] ) ) : null;
        if ( ! $p || 'publish' !== $p->get_status() ) {
            $a = array( 'limit' => 1, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC' );
            $l = wc_get_products( $a + array( 'featured' => true ) ) ?: wc_get_products( $a );
            $p = $l ? $l[0] : null;
        }
        return $p;
    }

    public static function render( $part, array $o, $editing ) {
        $none = $editing ? '<p class="smx-placeholder">' . esc_html__( 'Add products to see this.', 'ai-site-importer' ) . '</p>' : '';
        switch ( $part ) {
            case 'spot':
                $p = self::chosen( $o );
                return $p ? self::spot( $p ) : $none;
            case 'look':
                $p    = self::chosen( $o );
                $list = $p ? array_filter( array_map( 'wc_get_product', array_merge( array( $p->get_id() ), array_slice( $p->get_cross_sell_ids(), 0, 4 ) ) ), static fn( $x ) => $x && $x->is_visible() ) : array();
                $out  = '';
                foreach ( $list as $x ) {
                    $out .= '<li><a href="' . esc_url( $x->get_permalink() ) . '">' . $x->get_image( 'large', array( 'alt' => '', 'loading' => 'lazy' ) ) . '<span><b>' . esc_html( $x->get_name() ) . '</b><em>' . AI_Site_Importer_Store_Product::card_price( $x ) . '</em></span></a></li>';
                }
                return $out ? '<ul class="smx-look is-' . count( $list ) . '">' . $out . '</ul>' : $none;
            case 'colours':
                $t = taxonomy_exists( 'pa_colour' ) ? get_terms( array( 'taxonomy' => 'pa_colour', 'hide_empty' => true, 'number' => 14, 'orderby' => 'count', 'order' => 'DESC' ) ) : array();
                $out = '';
                foreach ( is_array( $t ) ? $t : array() as $c ) {
                    $hex  = sanitize_hex_color( (string) get_term_meta( $c->term_id, 'smwp_colour', true ) );
                    $out .= $hex ? '<a href="' . esc_url( add_query_arg( array( 'filter_colour' => $c->slug, 'query_type_colour' => 'or' ), wc_get_page_permalink( 'shop' ) ) ) . '"><i style="background:' . $hex . '"></i><span>' . esc_html( $c->name ) . '</span></a>' : '';
                }
                return $out ? '<div class="smx-colours">' . $out . '</div>' : $none;
            case 'budget':
                return self::budget( $o ) ?: $none;
            case 'compare':
                return self::compare( $o ) ?: $none;
        }
        return '';
    }

    private static function spot( $p ) {
        $dots = array();
        $now  = '';
        foreach ( $p->is_type( 'variable' ) ? array_keys( $p->get_variation_attributes() ) : array() as $tax ) {
            if ( ! taxonomy_exists( $tax ) ) {
                continue;
            }
            $pics = AI_Site_Importer_Store_Product::pictures( $p, $tax );
            foreach ( $pics ? wc_get_product_terms( $p->get_id(), $tax, array( 'fields' => 'all' ) ) : array() as $t ) {
                $c = AI_Site_Importer_Store_Product::dot( $t );
                if ( $c && isset( $pics[ $t->slug ] ) ) {
                    $dots[] = array( $t->name, $c, wp_get_attachment_image_url( $pics[ $t->slug ], 'large' ), $t->slug === $p->get_variation_default_attribute( $tax ), add_query_arg( 'attribute_' . $tax, $t->slug, $p->get_permalink() ) );
                }
            }
            if ( $dots ) {
                break;
            }
        }
        $out = '';
        foreach ( $dots as $i => $d ) {
            $on   = $d[3] || ( ! $i && ! array_filter( array_column( $dots, 3 ) ) );
            $now  = $on ? $d[1] : $now;
            $out .= '<button type="button" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-img="' . esc_url( $d[2] ) . '" data-c="' . esc_attr( $d[1] ) . '" data-to="' . esc_url( $d[4] ) . '"><i style="background:' . esc_attr( $d[1] ) . '"></i><span>' . esc_html( $d[0] ) . '</span></button>';
        }
        $short = wp_strip_all_tags( $p->get_short_description() );
        return '<div class="smx-spot"' . ( $now ? ' style="--c:' . esc_attr( $now ) . '"' : '' ) . '><div class="smx-spot__pic">' . $p->get_image( 'large', array( 'alt' => esc_attr( $p->get_name() ), 'fetchpriority' => 'high', 'loading' => 'eager' ) ) . '</div><div class="smx-spot__text"><h2>' . esc_html( $p->get_name() ) . '</h2>' . ( $short ? '<p>' . esc_html( $short ) . '</p>' : '' ) . '<div class="smx-spot__price">' . AI_Site_Importer_Store_Product::card_price( $p ) . '</div>'
            . ( $out ? '<div class="smx-spot__dots" role="group" aria-label="' . esc_attr__( 'Colour', 'ai-site-importer' ) . '">' . $out . '</div>' : '' ) . '<a class="smx-spot__go" href="' . esc_url( $p->get_permalink() ) . '">' . esc_html__( 'See this product', 'ai-site-importer' ) . '</a></div></div>';
    }

    private static function in_term( array $o, $max ) {
        $a = array( 'limit' => $max, 'status' => 'publish', 'visibility' => 'catalog', 'orderby' => 'date', 'order' => 'DESC' );
        if ( 0 === strpos( (string) ( $o['term'] ?? '' ), 'product_cat:' ) ) {
            $a['category'] = array( sanitize_title( substr( $o['term'], 12 ) ) );
        } elseif ( 'only:featured' === ( $o['term'] ?? '' ) ) {
            $a['featured'] = true;
        } elseif ( 'only:sale' === ( $o['term'] ?? '' ) ) {
            $a['include'] = wc_get_product_ids_on_sale() ?: array( 0 );
        }
        return wc_get_products( $a );
    }

    /** Three ranges with round borders, so that each holds about a third of the products. */
    private static function budget( array $o ) {
        $all = array();
        foreach ( self::in_term( $o, 200 ) as $p ) {
            $all[] = array( (float) ( $p->is_type( 'variable' ) ? $p->get_variation_price( 'min' ) : $p->get_price() ), $p );
        }
        $all = array_values( array_filter( $all, static fn( $x ) => $x[0] > 0 ) );
        usort( $all, static fn( $a, $b ) => $a[0] <=> $b[0] );
        $n = count( $all );
        if ( $n < 3 ) {
            return '';
        }
        $nice = static function ( $v ) {
            $u = pow( 10, max( 0, floor( log10( $v ) ) - 1 ) ) * 5;
            return ceil( $v / $u ) * $u;
        };
        $a = $nice( $all[ (int) floor( ( $n - 1 ) / 3 ) ][0] );
        $b = $nice( $all[ (int) floor( 2 * ( $n - 1 ) / 3 ) ][0] );
        if ( $b <= $a || $all[ $n - 1 ][0] <= $b ) {
            return '';
        }
        $link = get_term_link( substr( (string) ( $o['term'] ?? '' ), 12 ), 'product_cat' );
        $link = 0 === strpos( (string) ( $o['term'] ?? '' ), 'product_cat:' ) && ! is_wp_error( $link ) ? $link : wc_get_page_permalink( 'shop' );
        $sum  = static fn( $v ) => wp_strip_all_tags( wc_price( $v, array( 'decimals' => 0 ) ) );
        $out  = '';
        /* translators: %s: price */
        $list = array( array( sprintf( __( 'Up to %s', 'ai-site-importer' ), $sum( $a ) ), array( 'max_price' => $a ), 0, $a ), array( /* translators: 1: price, 2: price */ sprintf( __( '%1$s to %2$s', 'ai-site-importer' ), $sum( $a ), $sum( $b ) ), array( 'min_price' => $a, 'max_price' => $b ), $a, $b ), array( /* translators: %s: price */ sprintf( __( 'From %s', 'ai-site-importer' ), $sum( $b ) ), array( 'min_price' => $b ), $b, INF ) );
        foreach ( $list as $x ) {
            $in   = array_values( array_filter( $all, static fn( $y ) => $y[0] >= $x[2] && $y[0] <= $x[3] ) );
            $out .= '<a href="' . esc_url( add_query_arg( $x[1], $link ) ) . '"><span><b>' . esc_html( html_entity_decode( $x[0], ENT_QUOTES, 'UTF-8' ) ) . '</b><small>' . esc_html( sprintf( /* translators: %d: number of products */ _n( '%d product', '%d products', count( $in ), 'ai-site-importer' ), count( $in ) ) ) . '</small></span>' . ( $in ? end( $in )[1]->get_image( 'woocommerce_thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) ) : '' ) . '</a>';
        }
        return '<div class="smx-budget">' . $out . '</div>';
    }

    /** The specifications of up to three products beside each other; the others can be chosen in the heads. */
    private static function compare( array $o ) {
        $all  = array();
        $rows = array();
        foreach ( self::in_term( $o, 24 ) as $p ) {
            $s = array();
            foreach ( AI_Site_Importer_Store_Product::specs( $p ) as $g ) {
                foreach ( $g[1] as $r ) {
                    $s[ $r[0] ]    = $r[1];
                    $rows[ $r[0] ] = ( $rows[ $r[0] ] ?? 0 ) + 1;
                }
            }
            if ( $s ) {
                $all[] = array( 'name' => html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ), 'url' => $p->get_permalink(), 'img' => (string) wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_thumbnail' ), 'price' => AI_Site_Importer_Store_Product::card_price( $p ), 's' => $s );
            }
        }
        $rows = array_slice( array_keys( array_filter( $rows, static fn( $n ) => $n > 1 ) ), 0, 14 );
        if ( 2 > count( $all ) || ! $rows ) {
            return '';
        }
        $n    = min( 3, count( $all ) );
        $list = '';
        foreach ( $all as $i => $a ) {
            $list .= '<option value="' . $i . '">' . esc_html( $a['name'] ) . '</option>';
        }
        $head = '';
        for ( $i = 0; $i < $n; $i++ ) {
            /* translators: %d: 1, 2 or 3 */
            $head .= '<th scope="col" data-col="' . $i . '"><label class="screen-reader-text" for="smx-cmp-' . $i . '">' . esc_html( sprintf( __( 'Product %d', 'ai-site-importer' ), $i + 1 ) ) . '</label><img src="' . esc_url( $all[ $i ]['img'] ) . '" alt="" width="300" height="300" loading="lazy"><select id="smx-cmp-' . $i . '">' . str_replace( 'value="' . $i . '"', 'value="' . $i . '" selected', $list ) . '</select><span class="smx-cmp__price">' . $all[ $i ]['price'] . '</span><a href="' . esc_url( $all[ $i ]['url'] ) . '">' . esc_html__( 'See this product', 'ai-site-importer' ) . '</a></th>';
        }
        $body = '';
        foreach ( $rows as $r ) {
            $body .= '<tr data-row="' . esc_attr( $r ) . '"><th scope="row">' . esc_html( $r ) . '</th>';
            for ( $i = 0; $i < $n; $i++ ) {
                $body .= '<td data-col="' . $i . '">' . esc_html( $all[ $i ]['s'][ $r ] ?? '–' ) . '</td>';
            }
            $body .= '</tr>';
        }
        return '<div class="smx-cmp" data-all="' . esc_attr( wp_json_encode( $all ) ) . '"><table><thead><tr><td></td>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></div>';
    }
}
