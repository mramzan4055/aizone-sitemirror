<?php
/**
 * Sections added in 15.0.0 for building a whole site from components:
 * headers, an inner-page banner, image cards and a "visit us" block.
 *
 * Colours come from the site design (--ais-accent, --ais-ink) with the
 * original colour as the fallback, so a page without a site design looks
 * exactly as these were drawn.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Sections_Extra {

    public static function all() {
        return array(
            'nav-simple'  => array( 'name' => 'Header: logo, menu and button', 'category' => 'Headers', 'description' => 'Sticky header with the menu on the right and a menu button on phones. Works without any script.' ),
            'nav-dark'    => array( 'name' => 'Header: contact strip and dark menu', 'category' => 'Headers', 'description' => 'Thin strip with phone and email above a dark menu bar. Collapses to a menu button on phones.' ),
            'page-title'  => array( 'name' => 'Page title banner', 'category' => 'Content', 'description' => 'Page heading with a breadcrumb and one line of intro, for the top of an inner page.' ),
            'cards-image' => array( 'name' => 'Image cards', 'category' => 'Content', 'description' => 'Six cards with a photo, title, short text and link. For menus, rooms, products, projects or services.' ),
            'location'    => array( 'name' => 'Visit us: address and hours', 'category' => 'Conversion', 'description' => 'Address, opening hours and a directions button beside a map-style panel.' ),
        );
    }

    public static function get( $id ) {
        $map = array(
            'nav-simple'  => 'nav_simple',
            'nav-dark'    => 'nav_dark',
            'page-title'  => 'page_title',
            'cards-image' => 'cards_image',
            'location'    => 'location',
        );
        return isset( $map[ $id ] ) ? self::{$map[ $id ]}() : null;
    }

    /** Links for the header menus: real pages when the site has them. */
    private static function links() {
        $out = array();
        foreach ( array( 'About' => 'about', 'Services' => 'services', 'Contact' => 'contact' ) as $label => $slug ) {
            $out[ $label ] = AI_Site_Importer_Sites::url( $slug );
        }
        return $out;
    }

    /** Same page links the other headers use, for sections that live in another class. */
    public static function menu_links_html() {
        return self::menu_links();
    }

    private static function menu_links( $class = '' ) {
        $html = '<a href="' . esc_url( home_url( '/' ) ) . '">Home</a>';
        foreach ( self::links() as $label => $url ) {
            $html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
        }
        return $html;
    }

    private static function nav_simple() {
        $html = '<header class="ais-s-nav" data-ais-section="nav-simple" data-ais-header><div class="ais-s-nav__bar">'
            . '<a class="ais-s-nav__brand" href="' . esc_url( home_url( '/' ) ) . '">YourBrand</a>'
            . '<input class="ais-s-nav__check" type="checkbox" id="ais-nav-toggle" aria-label="Show the menu">'
            . '<label class="ais-s-nav__burger" for="ais-nav-toggle"><span class="screen-reader-text" style="position:absolute;left:-9999px">Menu</span><i></i></label>'
            . '<nav class="ais-s-nav__menu" aria-label="Main">' . self::menu_links()
            . '<a class="ais-s-nav__cta" href="' . esc_url( AI_Site_Importer_Sites::url( 'contact' ) ) . '">Get in touch</a></nav>'
            . '</div></header>';
        $css = '.ais-s-nav{position:sticky;top:0;z-index:50;background:#fff;border-bottom:1px solid #e2e8f0;font-family:inherit;}'
            . '.ais-s-nav *{box-sizing:border-box;}'
            . '.ais-s-nav__bar{max-width:1180px;margin:0 auto;padding:14px 24px;display:flex;align-items:center;gap:28px;}'
            . '.ais-s-nav__brand{margin-right:auto;font-size:21px;font-weight:800;letter-spacing:-.02em;color:#0f172a;text-decoration:none;}'
            . '.ais-s-nav__menu{display:flex;align-items:center;gap:30px;}'
            . '.ais-s-nav__menu a{font-size:15px;font-weight:600;color:#334155;text-decoration:none;transition:color .15s ease;}'
            . '.ais-s-nav__menu a:hover{color:#ea580c;}'
            . '.ais-s-nav__menu a.ais-s-nav__cta{background:#ea580c;color:#fff;padding:11px 20px;border-radius:12px;}'
            . '.ais-s-nav__menu a.ais-s-nav__cta:hover{background:#c2410c;color:#fff;}'
            . '.ais-s-nav__check{position:absolute;width:1px;height:1px;opacity:0;margin:0;}'
            . '.ais-s-nav__burger{display:none;width:44px;height:44px;align-items:center;justify-content:center;border:1px solid #cbd5e1;border-radius:12px;cursor:pointer;color:#0f172a;}'
            . '.ais-s-nav__burger i{display:block;width:20px;height:2px;background:currentColor;box-shadow:0 6px currentColor,0 -6px currentColor;}'
            . '.ais-s-nav__check:focus-visible+.ais-s-nav__burger{outline:2px solid #ea580c;outline-offset:2px;}'
            . '@media(max-width:860px){.ais-s-nav__bar{flex-wrap:wrap;gap:12px;padding:12px 20px;}.ais-s-nav__burger{display:inline-flex;}'
            . '.ais-s-nav__menu{display:none;flex-basis:100%;flex-direction:column;align-items:stretch;gap:2px;padding:6px 0 12px;}'
            . '.ais-s-nav__check:checked~.ais-s-nav__menu{display:flex;}.ais-s-nav__menu a{padding:13px 6px;font-size:16px;}'
            . '.ais-s-nav__menu a.ais-s-nav__cta{text-align:center;margin-top:6px;}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function nav_dark() {
        $html = '<header class="ais-s-ndark" data-ais-section="nav-dark">'
            . '<div class="ais-s-ndark__strip"><div class="ais-s-ndark__in"><span>Call us: +00 000 000 0000</span><span>hello@yourbrand.com</span></div></div>'
            . '<div class="ais-s-ndark__bar"><div class="ais-s-ndark__in">'
            . '<a class="ais-s-ndark__brand" href="' . esc_url( home_url( '/' ) ) . '">YourBrand</a>'
            . '<input class="ais-s-ndark__check" type="checkbox" id="ais-nav-toggle-dark" aria-label="Show the menu">'
            . '<label class="ais-s-ndark__burger" for="ais-nav-toggle-dark"><span style="position:absolute;left:-9999px">Menu</span><i></i></label>'
            . '<nav class="ais-s-ndark__menu" aria-label="Main">' . self::menu_links() . '</nav>'
            . '</div></div></header>';
        $css = '.ais-s-ndark{position:sticky;top:0;z-index:50;font-family:inherit;}.ais-s-ndark *{box-sizing:border-box;}'
            . '.ais-s-ndark__strip{background:#020617;color:#94a3b8;font-size:13px;}'
            . '.ais-s-ndark__in{max-width:1180px;margin:0 auto;padding:0 24px;display:flex;align-items:center;gap:24px;}'
            . '.ais-s-ndark__strip .ais-s-ndark__in{height:36px;justify-content:flex-end;}'
            . '.ais-s-ndark__bar{background:#0f172a;}.ais-s-ndark__bar .ais-s-ndark__in{padding-top:16px;padding-bottom:16px;}'
            . '.ais-s-ndark__brand{margin-right:auto;font-size:22px;font-weight:800;color:#fff;text-decoration:none;letter-spacing:-.02em;}'
            . '.ais-s-ndark__menu{display:flex;gap:30px;}.ais-s-ndark__menu a{color:#cbd5e1;font-size:15px;font-weight:600;text-decoration:none;}'
            . '.ais-s-ndark__menu a:hover{color:#ea580c;}'
            . '.ais-s-ndark__check{position:absolute;width:1px;height:1px;opacity:0;margin:0;}'
            . '.ais-s-ndark__burger{display:none;width:44px;height:44px;align-items:center;justify-content:center;border:1px solid #334155;border-radius:12px;cursor:pointer;color:#fff;}'
            . '.ais-s-ndark__burger i{display:block;width:20px;height:2px;background:currentColor;box-shadow:0 6px currentColor,0 -6px currentColor;}'
            . '.ais-s-ndark__check:focus-visible+.ais-s-ndark__burger{outline:2px solid #ea580c;outline-offset:2px;}'
            . '@media(max-width:860px){.ais-s-ndark__strip .ais-s-ndark__in{justify-content:center;gap:14px;font-size:12px;}.ais-s-ndark__bar .ais-s-ndark__in{flex-wrap:wrap;gap:12px;padding-top:12px;padding-bottom:12px;}'
            . '.ais-s-ndark__burger{display:inline-flex;}.ais-s-ndark__menu{display:none;flex-basis:100%;flex-direction:column;gap:2px;padding:4px 0 10px;}'
            . '.ais-s-ndark__check:checked~.ais-s-ndark__menu{display:flex;}.ais-s-ndark__menu a{padding:13px 6px;font-size:16px;}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function page_title() {
        $html = '<section class="ais-s-ptitle" data-ais-section="page-title"><div class="ais-s-ptitle__in">'
            . '<nav class="ais-s-ptitle__crumbs" aria-label="Breadcrumb"><a href="' . esc_url( home_url( '/' ) ) . '">Home</a><span aria-hidden="true">/</span><span>Page title</span></nav>'
            . '<h1>Page title</h1><p>One short line that tells visitors what they will find on this page.</p>'
            . '</div></section>';
        $css = '.ais-s-ptitle{background:#fff7ed;padding:72px 0 64px;border-bottom:1px solid #fed7aa;font-family:inherit;}'
            . '.ais-s-ptitle__in{max-width:1120px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-ptitle__crumbs{display:flex;gap:10px;font-size:14px;font-weight:600;color:#64748b;margin-bottom:18px;}'
            . '.ais-s-ptitle__crumbs a{color:#9a3412;text-decoration:none;}.ais-s-ptitle__crumbs a:hover{text-decoration:underline;}'
            . '.ais-s-ptitle h1{margin:0 0 14px;font-size:clamp(34px,5vw,56px);line-height:1.08;letter-spacing:-.03em;color:#0f172a;font-weight:800;}'
            . '.ais-s-ptitle p{margin:0;max-width:620px;font-size:18px;line-height:1.6;color:#475569;}'
            . '@media(max-width:600px){.ais-s-ptitle{padding:48px 0 44px;}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function cards_image() {
        $items = array(
            array( 'Signature option', 'A short line that describes this item and why people choose it.', 'dbe4f0', 'b9c9e2' ),
            array( 'Most popular', 'Say what makes it special in one or two sentences.', 'fdf0e4', 'f5d9b8' ),
            array( 'New this season', 'Add the details people ask about first.', 'e2f3ec', 'bfe3d1' ),
            array( 'For families', 'Explain who it is for and what is included.', 'ede9fe', 'c4b5fd' ),
            array( 'Quick and easy', 'Keep this short. Link to a page with more.', 'fee2e2', 'fecaca' ),
            array( 'Made to order', 'Describe how to ask for something special.', 'e0f2fe', 'bae6fd' ),
        );
        $cards = '';
        foreach ( $items as $i => $it ) {
            $cards .= '<article class="ais-s-icards__card"><a class="ais-s-icards__img" href="#"><img src="' . esc_attr( AI_Site_Importer_Sections::ph( 640, 440, 'Photo ' . ( $i + 1 ), $it[2], $it[3] ) ) . '" alt="' . esc_attr( $it[0] ) . '" width="640" height="440" loading="lazy"></a>'
                . '<div class="ais-s-icards__body"><h3>' . esc_html( $it[0] ) . '</h3><p>' . esc_html( $it[1] ) . '</p><a class="ais-s-icards__more" href="#">Learn more &rarr;</a></div></article>';
        }
        $html = '<section class="ais-s-icards" data-ais-section="cards-image"><div class="ais-s-icards__in">'
            . '<div class="ais-s-icards__head"><span>Highlights</span><h2>What we offer</h2><p>A short introduction to this group of items.</p></div>'
            . '<div class="ais-s-icards__grid">' . $cards . '</div></div></section>';
        $css = '.ais-s-icards{background:#fff;padding:96px 0;font-family:inherit;}.ais-s-icards *{box-sizing:border-box;}'
            . '.ais-s-icards__in{max-width:1180px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-icards__head{text-align:center;max-width:640px;margin:0 auto 52px;}'
            . '.ais-s-icards__head span{display:inline-block;font-size:13px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#ea580c;margin-bottom:12px;}'
            . '.ais-s-icards__head h2{margin:0 0 14px;font-size:clamp(30px,4vw,44px);line-height:1.12;letter-spacing:-.025em;color:#0f172a;font-weight:800;}'
            . '.ais-s-icards__head p{margin:0;font-size:17px;line-height:1.6;color:#526179;}'
            . '.ais-s-icards__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:28px;}'
            . '.ais-s-icards__card{background:#fff;border:1px solid #e2e8f0;border-radius:20px;overflow:hidden;transition:transform .2s ease,box-shadow .2s ease;}'
            . '.ais-s-icards__card:hover{transform:translateY(-4px);box-shadow:0 24px 40px -22px rgba(15,23,42,.35);}'
            . '.ais-s-icards__img{display:block;aspect-ratio:16/11;overflow:hidden;background:#f1f5f9;}.ais-s-icards__img img{width:100%;height:100%;object-fit:cover;display:block;}'
            . '.ais-s-icards__body{padding:24px 26px 28px;}.ais-s-icards__body h3{margin:0 0 8px;font-size:21px;line-height:1.25;color:#0f172a;font-weight:800;}'
            . '.ais-s-icards__body p{margin:0 0 16px;font-size:15.5px;line-height:1.6;color:#526179;}'
            . '.ais-s-icards__more{font-size:15px;font-weight:700;color:#ea580c;text-decoration:none;}.ais-s-icards__more:hover{color:#c2410c;}'
            . '@media(max-width:600px){.ais-s-icards{padding:64px 0;}.ais-s-icards__head{margin-bottom:36px;}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function location() {
        $rows = array( 'Monday to Friday' => '9:00 to 18:00', 'Saturday' => '10:00 to 16:00', 'Sunday' => 'Closed' );
        $hours = '';
        foreach ( $rows as $day => $time ) {
            $hours .= '<li><span>' . esc_html( $day ) . '</span><b>' . esc_html( $time ) . '</b></li>';
        }
        $html = '<section class="ais-s-visit" data-ais-section="location" id="location"><div class="ais-s-visit__in">'
            . '<div class="ais-s-visit__copy"><span>Visit us</span><h2>Come and see us</h2>'
            . '<p class="ais-s-visit__addr">12 Main Street, Your City</p>'
            . '<ul class="ais-s-visit__hours">' . $hours . '</ul>'
            . '<a class="ais-s-visit__btn" href="https://www.google.com/maps/search/?api=1&amp;query=12+Main+Street+Your+City" target="_blank" rel="noopener">Get directions</a></div>'
            . '<div class="ais-s-visit__map" role="img" aria-label="Map of our location"><b></b><i></i><em>12 Main Street</em></div>'
            . '</div></section>';
        $css = '.ais-s-visit{background:#f8fafc;padding:96px 0;font-family:inherit;}.ais-s-visit *{box-sizing:border-box;}'
            . '.ais-s-visit__in{max-width:1120px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1fr 1.1fr;gap:56px;align-items:center;}'
            . '.ais-s-visit__copy span{display:inline-block;font-size:13px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#ea580c;margin-bottom:12px;}'
            . '.ais-s-visit__copy h2{margin:0 0 14px;font-size:clamp(30px,4vw,42px);line-height:1.12;letter-spacing:-.025em;color:#0f172a;font-weight:800;}'
            . '.ais-s-visit__addr{margin:0 0 24px;font-size:18px;color:#334155;}'
            . '.ais-s-visit__hours{list-style:none;margin:0 0 28px;padding:0;border-top:1px solid #e2e8f0;}'
            . '.ais-s-visit__hours li{display:flex;justify-content:space-between;gap:16px;padding:14px 0;border-bottom:1px solid #e2e8f0;font-size:16px;color:#526179;}'
            . '.ais-s-visit__hours b{color:#0f172a;font-weight:700;}'
            . '.ais-s-visit__btn{display:inline-block;background:#0f172a;color:#fff;font-size:15.5px;font-weight:700;padding:15px 26px;border-radius:14px;text-decoration:none;transition:background .18s ease;}'
            . '.ais-s-visit__btn:hover{background:#ea580c;color:#fff;}'
            . '.ais-s-visit__map{position:relative;min-height:340px;border-radius:24px;overflow:hidden;border:1px solid #dbe4f0;'
            . 'background:linear-gradient(90deg,transparent 49%,#dbe4f0 49%,#dbe4f0 51%,transparent 51%) 0 0/120px 120px,linear-gradient(0deg,transparent 49%,#dbe4f0 49%,#dbe4f0 51%,transparent 51%) 0 0/120px 120px,#eef3f9;}'
            . '.ais-s-visit__map b{position:absolute;left:46%;top:38%;width:26px;height:26px;border-radius:50% 50% 50% 0;background:#ea580c;transform:rotate(-45deg);box-shadow:0 10px 20px -6px rgba(234,88,12,.7);}'
            . '.ais-s-visit__map i{position:absolute;left:calc(46% + 8px);top:calc(38% + 8px);width:10px;height:10px;border-radius:50%;background:#fff;}'
            . '.ais-s-visit__map em{position:absolute;left:calc(46% - 20px);top:calc(38% + 42px);font-style:normal;font-size:13px;font-weight:700;background:#fff;color:#0f172a;padding:6px 12px;border-radius:999px;box-shadow:0 6px 16px -6px rgba(15,23,42,.35);}'
            . '@media(max-width:860px){.ais-s-visit{padding:64px 0;}.ais-s-visit__in{grid-template-columns:1fr;gap:36px;}.ais-s-visit__map{min-height:260px;}}';
        return array( 'html' => $html, 'css' => $css );
    }
}
