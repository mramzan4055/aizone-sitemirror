<?php
/**
 * Interactive and showcase sections: floating menu with a sliding pill, lamp
 * hero, perspective-grid hero, tracing-line timeline, filterable project
 * grid, countdown, coverflow gallery, step-by-step quote form, drifting
 * picture columns, masonry gallery, avatar trust strip, spinning text badge,
 * a style kit and a "pause motion" switch.
 *
 * Original markup and code. Idea names come from the "Ultimate Master
 * Collection" list the team supplied; no third-party source is copied.
 *
 * Every section is plain HTML + CSS that reads and works with no script
 * where it can. AI_Site_Importer_Interact adds the behaviour and is printed
 * only on pages that contain one of these sections.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Sections_Interact {

    public static function all() {
        return array(
            'nav-floating'    => array( 'name' => 'Header: floating pill menu with sliding highlight', 'category' => 'Headers', 'description' => 'A rounded floating bar. A soft highlight glides to the link you point at. Menu button on phones.' ),
            'hero-lamp'       => array( 'name' => 'Hero: dark with a lamp of light', 'category' => 'Heroes', 'description' => 'Dark hero where a cone of light opens over the headline. No script.' ),
            'hero-grid'       => array( 'name' => 'Hero: perspective grid floor', 'category' => 'Heroes', 'description' => 'Dark hero with a grid floor that slowly moves toward you. Pauses out of view.' ),
            'beam-timeline'   => array( 'name' => 'Timeline with a line that draws as you scroll', 'category' => 'Content', 'description' => 'Steps down a vertical line that fills with colour while you read. Shows complete with no script.' ),
            'filter-grid'     => array( 'name' => 'Project grid with filter buttons and search', 'category' => 'Interactive', 'description' => 'Picture cards you can filter by category or search. Shows every card with no script.' ),
            'countdown'       => array( 'name' => 'Offer countdown timer', 'category' => 'Conversion', 'description' => 'Days, hours, minutes and seconds to a date you choose, with an "ended" message.' ),
            'coverflow'       => array( 'name' => 'Coverflow gallery (centre card leads)', 'category' => 'Interactive', 'description' => 'Cards in a row, the centre one large and the sides turned away. Swipe, arrows or keys.' ),
            'quote-wizard'    => array( 'name' => 'Quote request in three easy steps', 'category' => 'Conversion', 'description' => 'A short step-by-step form that saves every answer. All fields show at once with no script.' ),
            'drift-columns'   => array( 'name' => 'Picture columns that drift as you scroll', 'category' => 'Content', 'description' => 'Three columns of pictures that slide in opposite directions while you scroll.' ),
            'masonry'         => array( 'name' => 'Masonry gallery (pictures of different heights)', 'category' => 'Content', 'description' => 'A tight, uneven picture wall. Pure CSS, loads instantly.' ),
            'avatar-trust'    => array( 'name' => 'Trust strip with overlapping faces and stars', 'category' => 'Trust', 'description' => 'A slim row: stacked customer faces, five stars and one line of proof.' ),
            'circular-badge'  => array( 'name' => 'Call to action with a spinning text badge', 'category' => 'Conversion', 'description' => 'A round badge with text circling an arrow, next to a short pitch and button.' ),
            'style-kit'       => array( 'name' => 'Style kit: shimmer, rainbow, glow, gradient and glass', 'category' => 'Effects', 'description' => 'Ready-made button, text and card looks. Copy a class name onto any button or heading.' ),
            'calm-toggle'     => array( 'name' => 'Pause motion button for visitors', 'category' => 'Interactive', 'description' => 'A small corner button that stops looping animation across the whole site and remembers the choice.' ),
        );
    }

    public static function get( $id ) {
        $map = array(
            'nav-floating'   => 'nav_floating',
            'hero-lamp'      => 'hero_lamp',
            'hero-grid'      => 'hero_grid',
            'beam-timeline'  => 'beam_timeline',
            'filter-grid'    => 'filter_grid',
            'countdown'      => 'countdown',
            'coverflow'      => 'coverflow',
            'quote-wizard'   => 'quote_wizard',
            'drift-columns'  => 'drift_columns',
            'masonry'        => 'masonry',
            'avatar-trust'   => 'avatar_trust',
            'circular-badge' => 'circular_badge',
            'style-kit'      => 'style_kit',
            'calm-toggle'    => 'calm_toggle',
        );
        return isset( $map[ $id ] ) ? self::{$map[ $id ]}() : null;
    }

    private static function ph( $w, $h, $label, $a, $b ) {
        return esc_attr( AI_Site_Importer_Sections::ph( $w, $h, $label, $a, $b ) );
    }

    private static function ic( $n ) {
        return AI_Site_Importer_Sections::ic( $n );
    }

    private static function head( $cls, $eyebrow, $title, $sub, $center = false ) {
        return '<div class="' . $cls . '__head' . ( $center ? ' is-c' : '' ) . '"><span>' . $eyebrow . '</span><h2>' . $title . '</h2>' . ( $sub ? '<p>' . $sub . '</p>' : '' ) . '</div>';
    }

    private static function head_css( $cls, $dark = false ) {
        return '.' . $cls . '__head{max-width:640px;margin:0 0 40px}.' . $cls . '__head.is-c{margin-left:auto;margin-right:auto;text-align:center}'
            . '.' . $cls . '__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(' . ( $dark ? '--ais-accent-bright,#fb923c' : '--ais-accent-dark,#c2410c' ) . ')}'
            . '.' . $cls . '__head h2{margin:8px 0 10px;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}'
            . '.' . $cls . '__head p{margin:0;font-size:17px;line-height:1.6;opacity:.74}';
    }

    /** Page links for the floating menu, the same ones the other headers use. */
    private static function menu_links() {
        return AI_Site_Importer_Sections_Extra::menu_links_html();
    }

    /* ================================================================ */

    private static function nav_floating() {
        $html = '<header class="ais-pn" data-ais-section="nav-floating" data-ais-header><div class="ais-pn__bar">'
            . '<a class="ais-pn__brand" href="' . esc_url( home_url( '/' ) ) . '">YourBrand</a>'
            . '<input class="ais-pn__check" type="checkbox" id="ais-pn-toggle" aria-label="Show the menu">'
            . '<label class="ais-pn__burger" for="ais-pn-toggle"><span style="position:absolute;left:-9999px">Menu</span><i></i></label>'
            . '<nav class="ais-pn__menu" aria-label="Main" data-ais-glide><i class="ais-pn__pill" aria-hidden="true"></i>' . self::menu_links()
            . '<a class="ais-pn__cta" data-ais-noglide href="' . esc_url( AI_Site_Importer_Sites::url( 'contact' ) ) . '">Get in touch</a></nav>'
            . '</div></header>';
        $css = '.ais-pn{position:sticky;top:0;z-index:50;padding:12px 16px 0;font-family:inherit;pointer-events:none}.ais-pn *{box-sizing:border-box}'
            . '.ais-pn__bar{pointer-events:auto;max-width:1080px;margin:0 auto;display:flex;align-items:center;gap:20px;padding:8px 10px 8px 24px;border-radius:999px;background:rgba(255,255,255,.92);border:1px solid rgba(15,23,42,.08);box-shadow:0 14px 40px -18px rgba(15,23,42,.35)}'
            . '@supports((backdrop-filter:blur(1px)) or (-webkit-backdrop-filter:blur(1px))){.ais-pn__bar{background:rgba(255,255,255,.72);-webkit-backdrop-filter:blur(14px) saturate(1.5);backdrop-filter:blur(14px) saturate(1.5)}}'
            . '.ais-pn__brand{margin-right:auto;font-size:20px;font-weight:800;letter-spacing:-.02em;color:#0f172a;text-decoration:none}'
            . '.ais-pn__menu{position:relative;display:flex;align-items:center;gap:2px}'
            . '.ais-pn__menu a{position:relative;z-index:1;padding:11px 16px;border-radius:999px;font-size:15px;font-weight:600;color:#334155;text-decoration:none;transition:color .2s ease,background-color .2s ease}'
            . '.ais-pn__menu a:hover{color:#0f172a}'
            . '.ais-pn__pill{position:absolute;z-index:0;left:0;top:0;bottom:0;width:var(--gw,0);transform:translateX(var(--gx,0));border-radius:999px;background:rgba(var(--ais-accent-rgb,234,88,12),.13);opacity:0;pointer-events:none}'
            . '.ais-pn__menu.is-glide .ais-pn__pill{opacity:1}.ais-pn__menu.is-ready .ais-pn__pill{transition:transform .38s cubic-bezier(.16,1,.3,1),width .38s cubic-bezier(.16,1,.3,1),opacity .2s ease}'
            . '.ais-pn__menu a.ais-pn__cta{margin-left:8px;background:#ea580c;color:#fff}.ais-pn__menu a.ais-pn__cta:hover{background:#c2410c;color:#fff}'
            . '.ais-pn__menu a:focus-visible{outline:2px solid #ea580c;outline-offset:2px}'
            . '.ais-pn__check{position:absolute;width:1px;height:1px;opacity:0;margin:0}'
            . '.ais-pn__burger{display:none;width:46px;height:46px;align-items:center;justify-content:center;border-radius:50%;cursor:pointer;color:#0f172a;background:rgba(15,23,42,.06)}'
            . '.ais-pn__burger i{display:block;width:20px;height:2px;background:currentColor;box-shadow:0 6px currentColor,0 -6px currentColor}'
            . '.ais-pn__check:focus-visible+.ais-pn__burger{outline:2px solid #ea580c;outline-offset:2px}'
            . '@media(max-width:860px){.ais-pn{padding:10px 10px 0}.ais-pn__bar{flex-wrap:wrap;gap:8px;padding:6px 8px 6px 20px;border-radius:28px}.ais-pn__burger{display:inline-flex}'
            . '.ais-pn__menu{display:none;flex-basis:100%;flex-direction:column;align-items:stretch;gap:2px;padding:4px 0 8px}.ais-pn__pill{display:none}'
            . '.ais-pn__check:checked~.ais-pn__menu{display:flex}.ais-pn__menu a{padding:14px 16px;font-size:16px;border-radius:14px}.ais-pn__menu a:hover{background:rgba(15,23,42,.05)}.ais-pn__menu a.ais-pn__cta{margin:6px 0 0;text-align:center}}'
            . '@media(prefers-reduced-motion:reduce){.ais-pn__menu.is-ready .ais-pn__pill{transition:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function hero_lamp() {
        $html = '<section class="ais-lamp" data-ais-section="hero-lamp"><div class="ais-lamp__light" aria-hidden="true"><i class="ais-lamp__cone"></i><b class="ais-lamp__glow"></b><b class="ais-lamp__bar"></b></div>'
            . '<div class="ais-lamp__in"><span class="ais-lamp__tag">Now open</span><h1>Bring a little light to your <em>next big step</em></h1>'
            . '<p>Clear advice, honest prices and friendly people who answer the phone. Tell us what you need and we will light the way.</p>'
            . '<div class="ais-lamp__btns"><a class="ais-lamp__b ais-lamp__b--p" href="#contact">Get started ' . self::ic( 'arrow' ) . '</a><a class="ais-lamp__b" href="#services">See what we do</a></div></div></section>';
        $css = '.ais-lamp{position:relative;overflow:hidden;background:#05070d;color:#fff;padding:190px 24px 130px;text-align:center;isolation:isolate}'
            . '.ais-lamp__light{position:absolute;left:0;right:0;top:0;height:520px;z-index:-1;display:flex;justify-content:center;pointer-events:none}'
            . '.ais-lamp__cone{position:absolute;top:0;left:50%;width:min(52rem,110vw);height:100%;margin-left:calc(min(52rem,110vw)/-2);clip-path:polygon(41% 0,59% 0,100% 100%,0 100%);background:linear-gradient(to bottom,rgba(var(--ais-accent-rgb,234,88,12),.85),rgba(var(--ais-accent-rgb,234,88,12),.22) 55%,transparent 96%);transform-origin:50% 0;filter:blur(6px)}'
            . '.ais-lamp__glow{position:absolute;top:-170px;left:50%;width:min(30rem,70vw);height:260px;margin-left:calc(min(30rem,70vw)/-2);border-radius:50%;background:var(--ais-accent,#ea580c);filter:blur(90px);opacity:.5}'
            . '.ais-lamp__bar{position:absolute;top:0;left:50%;width:min(15rem,50vw);height:3px;margin-left:calc(min(15rem,50vw)/-2);border-radius:0 0 4px 4px;background:var(--ais-accent-bright,#fb923c);box-shadow:0 0 34px 6px rgba(var(--ais-accent-rgb,234,88,12),.8)}'
            . '.ais-lamp__in{position:relative;max-width:820px;margin:0 auto}'
            . '.ais-lamp__tag{display:inline-block;padding:7px 16px;border-radius:999px;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);font-size:13px;font-weight:600;letter-spacing:.04em;color:rgba(255,255,255,.85)}'
            . '.ais-lamp h1{margin:22px 0 18px;font-size:clamp(38px,6.4vw,76px);line-height:1.04;letter-spacing:-.035em;font-weight:800;background:linear-gradient(180deg,#fff,rgba(255,255,255,.62));-webkit-background-clip:text;background-clip:text;color:transparent;-webkit-text-fill-color:transparent}'
            . '.ais-lamp h1 em{font-style:normal;background:linear-gradient(100deg,var(--ais-accent-bright,#fb923c),#f472b6);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent}'
            . '.ais-lamp__in>p{margin:0 auto;max-width:560px;font-size:clamp(16px,1.6vw,19px);line-height:1.65;color:rgba(255,255,255,.7)}'
            . '.ais-lamp__btns{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;margin-top:34px}'
            . '.ais-lamp__b{display:inline-flex;align-items:center;gap:9px;min-height:50px;padding:0 26px;border-radius:999px;border:1px solid rgba(255,255,255,.22);color:#fff;font-weight:700;text-decoration:none;transition:background-color .2s ease,transform .2s ease}'
            . '.ais-lamp__b:hover{background:rgba(255,255,255,.1);transform:translateY(-2px)}.ais-lamp__b svg{width:18px;height:18px}'
            . '.ais-lamp__b--p{background:var(--ais-accent,#ea580c);border-color:transparent}.ais-lamp__b--p:hover{background:var(--ais-accent-dark,#c2410c)}'
            . '.ais-lamp__b:focus-visible{outline:3px solid #fff;outline-offset:3px}'
            . '@media(prefers-reduced-motion:no-preference){html:not(.ais-calm) .ais-lamp__cone{animation:ais-lampc 1.4s cubic-bezier(.16,1,.3,1) both}html:not(.ais-calm) .ais-lamp__bar{animation:ais-lampb 1.4s cubic-bezier(.16,1,.3,1) both}}'
            . '@keyframes ais-lampc{from{opacity:0;transform:scaleX(.35)}}'
            . '@keyframes ais-lampb{from{width:5rem;margin-left:-2.5rem}}'
            . '@media(max-width:700px){.ais-lamp{padding:130px 20px 90px}.ais-lamp__light{height:420px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function hero_grid() {
        $html = '<section class="ais-rg" data-ais-section="hero-grid" data-ais-pause><div class="ais-rg__floor" aria-hidden="true"><div class="ais-rg__plane"></div></div><div class="ais-rg__sun" aria-hidden="true"></div>'
            . '<div class="ais-rg__in"><span class="ais-rg__tag">Built for speed</span><h1>Fast, clear and ready for what is <em>next</em></h1>'
            . '<p>We plan it, build it and look after it, so you can focus on the people you serve. Simple steps and no surprises.</p>'
            . '<div class="ais-rg__btns"><a class="ais-rg__b ais-rg__b--p" href="#contact">Start a project ' . self::ic( 'arrow' ) . '</a><a class="ais-rg__b" href="#work">See our work</a></div></div></section>';
        $css = '.ais-rg{position:relative;overflow:hidden;background:var(--ais-ink,#0f172a);background-image:linear-gradient(#070b16,var(--ais-ink,#0f172a));color:#fff;padding:150px 24px 250px;text-align:center;isolation:isolate}'
            . '.ais-rg__sun{position:absolute;left:50%;bottom:34%;width:min(560px,90vw);height:min(560px,90vw);margin-left:calc(min(560px,90vw)/-2);border-radius:50%;background:radial-gradient(circle,rgba(var(--ais-accent-rgb,234,88,12),.5),transparent 66%);z-index:-2;pointer-events:none}'
            . '.ais-rg__floor{position:absolute;left:-30%;right:-30%;bottom:0;height:46%;z-index:-1;perspective:420px;overflow:hidden;-webkit-mask-image:linear-gradient(to bottom,transparent,#000 55%);mask-image:linear-gradient(to bottom,transparent,#000 55%)}'
            . '.ais-rg__plane{position:absolute;left:0;right:0;bottom:-30%;height:260%;transform-origin:50% 100%;transform:rotateX(64deg);background-image:linear-gradient(rgba(var(--ais-accent-rgb,234,88,12),.55) 1.5px,transparent 1.5px),linear-gradient(90deg,rgba(var(--ais-accent-rgb,234,88,12),.55) 1.5px,transparent 1.5px);background-size:72px 72px;will-change:transform}'
            . '.ais-rg__in{position:relative;max-width:820px;margin:0 auto}'
            . '.ais-rg__tag{display:inline-block;padding:7px 16px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);font-size:13px;font-weight:600;letter-spacing:.04em}'
            . '.ais-rg h1{margin:22px 0 18px;font-size:clamp(36px,6vw,72px);line-height:1.05;letter-spacing:-.035em;font-weight:800}.ais-rg h1 em{font-style:normal;color:var(--ais-accent-bright,#fb923c)}'
            . '.ais-rg__in>p{margin:0 auto;max-width:560px;font-size:clamp(16px,1.6vw,19px);line-height:1.65;color:rgba(255,255,255,.72)}'
            . '.ais-rg__btns{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;margin-top:34px}'
            . '.ais-rg__b{display:inline-flex;align-items:center;gap:9px;min-height:50px;padding:0 26px;border-radius:12px;border:1px solid rgba(255,255,255,.24);color:#fff;font-weight:700;text-decoration:none;transition:background-color .2s ease,transform .2s ease}'
            . '.ais-rg__b:hover{background:rgba(255,255,255,.1);transform:translateY(-2px)}.ais-rg__b svg{width:18px;height:18px}'
            . '.ais-rg__b--p{background:var(--ais-accent,#ea580c);border-color:transparent}.ais-rg__b--p:hover{background:var(--ais-accent-dark,#c2410c)}.ais-rg__b:focus-visible{outline:3px solid #fff;outline-offset:3px}'
            . '@media(prefers-reduced-motion:no-preference){html:not(.ais-calm) .ais-rg__plane{animation:ais-rg 1.8s linear infinite}}'
            . '@keyframes ais-rg{to{transform:rotateX(64deg) translateY(72px)}}'
            . '@media(max-width:700px){.ais-rg{padding:100px 20px 190px}.ais-rg__plane{background-size:52px 52px}@keyframes ais-rg{to{transform:rotateX(64deg) translateY(52px)}}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function beam_timeline() {
        $steps = array(
            array( 'Step 1', 'Tell us what you need', 'A short call or message. We listen first and ask a few simple questions.' ),
            array( 'Step 2', 'Get a clear plan and price', 'You receive a written plan with a fixed price and dates, so you know what to expect.' ),
            array( 'Step 3', 'We do the work', 'Our team gets on with it and keeps you updated at every step, in plain words.' ),
            array( 'Step 4', 'Check and hand over', 'We check everything with you. If something is not right, we fix it before we finish.' ),
            array( 'Step 5', 'Support afterwards', 'We stay in touch. If you need us later, you talk to the same friendly people.' ),
        );
        $html = '<section class="ais-bt" data-ais-section="beam-timeline"><div class="ais-bt__in">' . self::head( 'ais-bt', 'How it works', 'From first hello to finished job', 'Scroll slowly and watch the line fill.' )
            . '<ol class="ais-bt__list" data-ais-trace="beam">';
        foreach ( $steps as $s ) {
            $html .= '<li class="ais-bt__i is-on" data-ais-bi><span class="ais-bt__dot" aria-hidden="true"></span><span class="ais-bt__n">' . $s[0] . '</span><h3>' . $s[1] . '</h3><p>' . $s[2] . '</p></li>';
        }
        $html .= '</ol></div></section>';
        $css = '.ais-bt{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-bt__in{max-width:760px;margin:0 auto}' . self::head_css( 'ais-bt' )
            . '.ais-bt__list{position:relative;margin:0;padding:0 0 0 54px;list-style:none}'
            . '.ais-bt__list::before,.ais-bt__list::after{content:"";position:absolute;left:15px;top:6px;bottom:6px;width:3px;border-radius:3px}'
            . '.ais-bt__list::before{background:#e2e8f0}'
            . '.ais-bt__list::after{background:linear-gradient(var(--ais-accent-bright,#fb923c),var(--ais-accent,#ea580c));transform-origin:top;transform:scaleY(var(--ais-bp,1));box-shadow:0 0 18px rgba(var(--ais-accent-rgb,234,88,12),.45)}'
            . '.ais-bt__i{position:relative;padding:0 0 52px}.ais-bt__i:last-child{padding-bottom:0}'
            . '.ais-bt__dot{position:absolute;left:-49px;top:3px;width:21px;height:21px;border-radius:50%;background:var(--ais-accent,#ea580c);box-shadow:0 0 0 6px rgba(var(--ais-accent-rgb,234,88,12),.18);transition:background-color .35s ease,box-shadow .35s ease,transform .35s ease}'
            . '.ais-bt__n{display:inline-block;font-size:12.5px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-bt__i h3{margin:6px 0 8px;font-size:clamp(21px,2.4vw,27px);letter-spacing:-.02em}.ais-bt__i p{margin:0;font-size:16.5px;line-height:1.65;color:#475569}'
            . '.is-tracking .ais-bt__i{transition:opacity .4s ease}.is-tracking .ais-bt__i:not(.is-on){opacity:.42}'
            . '.is-tracking .ais-bt__i:not(.is-on) .ais-bt__dot{background:#cbd5e1;box-shadow:0 0 0 6px #f1f5f9;transform:scale(.8)}'
            . '@media(prefers-reduced-motion:reduce){.ais-bt__dot,.is-tracking .ais-bt__i{transition:none}}'
            . '@media(max-width:600px){.ais-bt{padding:70px 20px}.ais-bt__list{padding-left:44px}.ais-bt__dot{left:-40px}.ais-bt__list::before,.ais-bt__list::after{left:12px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function filter_grid() {
        $pal   = array( array( 'dbe4f0', 'b9c9e2' ), array( 'f0dbe4', 'e2b9c9' ), array( 'dbf0e6', 'b9e2cc' ), array( 'f0e6db', 'e2ccb9' ), array( 'e4dbf0', 'c6b9e2' ), array( 'dbeaf0', 'b9d6e2' ), array( 'f0efdb', 'e2e0b9' ), array( 'f0dbdb', 'e2b9b9' ) );
        $cats  = array( 'featured', 'popular', 'new', 'featured popular', 'new', 'popular', 'featured', 'new popular' );
        $names = array( 'First example', 'Second example', 'Third example', 'Fourth example', 'Fifth example', 'Sixth example', 'Seventh example', 'Eighth example' );
        $html  = '<section class="ais-fg" data-ais-section="filter-grid" data-ais-filter><div class="ais-fg__in">' . self::head( 'ais-fg', 'Our work', 'See what we have done', 'Pick a group or search by name.' )
            . '<div class="ais-fg__bar"><div class="ais-fg__chips" role="group" aria-label="Filter by group">'
            . '<button type="button" class="ais-fg__chip is-on" data-ais-chip="all" aria-pressed="true">All</button>'
            . '<button type="button" class="ais-fg__chip" data-ais-chip="featured" aria-pressed="false">Featured</button>'
            . '<button type="button" class="ais-fg__chip" data-ais-chip="popular" aria-pressed="false">Popular</button>'
            . '<button type="button" class="ais-fg__chip" data-ais-chip="new" aria-pressed="false">New</button></div>'
            . '<label class="ais-fg__search"><span class="screen-reader-text" style="position:absolute;left:-9999px">Search</span><input type="search" data-ais-fsearch placeholder="Search" autocomplete="off"></label></div>'
            . '<p class="ais-fg__count" data-ais-fcount data-fmt="Showing {n} of {t}" role="status" aria-live="polite">Showing 8 of 8</p>'
            . '<div class="ais-fg__grid">';
        foreach ( $cats as $i => $c ) {
            $html .= '<article class="ais-fg__card" data-ais-cat="' . $c . '"><div class="ais-fg__img"><img src="' . self::ph( 800, 600, 'Your photo', $pal[ $i ][0], $pal[ $i ][1] ) . '" alt="" loading="lazy"></div><div class="ais-fg__txt"><h3>' . $names[ $i ] . '</h3><p>A short line about this one.</p></div></article>';
        }
        $html .= '</div><p class="ais-fg__empty" data-ais-fempty hidden>Nothing matches. Try another word or group.</p></div></section>';
        $css = '.ais-fg{background:#f8fafc;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-fg__in{max-width:1180px;margin:0 auto}' . self::head_css( 'ais-fg' ) . '.ais-fg__head{margin-bottom:28px}'
            . '.ais-fg__bar{display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap}'
            . '.ais-fg__chips{display:flex;gap:8px;flex-wrap:wrap}'
            . '.ais-fg__chip{min-height:44px;padding:0 20px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#334155;font:inherit;font-size:15px;font-weight:600;cursor:pointer;transition:background-color .2s ease,color .2s ease,border-color .2s ease}'
            . '.ais-fg__chip:hover{border-color:var(--ais-accent,#ea580c);color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-fg__chip.is-on{background:var(--ais-ink,#0f172a);border-color:var(--ais-ink,#0f172a);color:#fff}'
            . '.ais-fg__chip:focus-visible,.ais-fg__search input:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:2px}'
            . '.ais-fg__search input{width:min(260px,100%);min-height:44px;padding:0 18px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;font:inherit;font-size:15px;color:inherit}'
            . '.ais-fg__count{margin:18px 0 22px;font-size:14px;color:#64748b}'
            . '.ais-fg__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:22px}'
            . '.ais-fg__card{overflow:hidden;border-radius:20px;background:#fff;border:1px solid #e8eef5;box-shadow:0 14px 34px -26px rgba(15,23,42,.4);transition:transform .3s cubic-bezier(.16,1,.3,1),box-shadow .3s ease}'
            . '.ais-fg__card[hidden]{display:none}.ais-fg__card:hover{transform:translateY(-5px);box-shadow:0 26px 44px -26px rgba(15,23,42,.45)}'
            . '.ais-fg__img{overflow:hidden;aspect-ratio:4/3}.ais-fg__img img{display:block;width:100%;height:100%;object-fit:cover;transition:transform .6s cubic-bezier(.16,1,.3,1)}.ais-fg__card:hover img{transform:scale(1.06)}'
            . '.ais-fg__txt{padding:18px 20px 22px}.ais-fg__txt h3{margin:0 0 4px;font-size:19px;letter-spacing:-.01em}.ais-fg__txt p{margin:0;font-size:15px;color:#64748b}'
            . '.ais-fg__empty{margin:30px 0 0;padding:32px;text-align:center;border-radius:18px;background:#fff;border:1px dashed #cbd5e1;color:#64748b}.ais-fg__empty[hidden]{display:none}'
            . '@media(prefers-reduced-motion:no-preference){html:not(.ais-calm) .ais-fg.is-used .ais-fg__card:not([hidden]){animation:ais-fgin .45s cubic-bezier(.16,1,.3,1) both}}'
            . '@keyframes ais-fgin{from{opacity:0;transform:translateY(14px) scale(.97)}}'
            . '@media(prefers-reduced-motion:reduce){.ais-fg__card,.ais-fg__img img{transition:none}}'
            . '@media(max-width:700px){.ais-fg{padding:70px 20px}.ais-fg__grid{grid-template-columns:repeat(2,1fr);gap:14px}.ais-fg__txt{padding:14px 14px 18px}.ais-fg__txt h3{font-size:17px}.ais-fg__search,.ais-fg__search input{width:100%}}'
            . '@media(max-width:420px){.ais-fg__grid{grid-template-columns:1fr}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function countdown() {
        $end  = time() + 14 * DAY_IN_SECONDS;
        $iso  = gmdate( 'Y-m-d\TH:i:s\Z', $end );
        $left = max( 0, $end - time() );
        $dd   = (int) floor( $left / 86400 );
        $hh   = (int) floor( ( $left % 86400 ) / 3600 );
        $mm   = (int) floor( ( $left % 3600 ) / 60 );
        $box  = function ( $k, $v, $label ) {
            return '<div class="ais-cd__box"><span class="ais-cd__num" data-u="' . $k . '" aria-hidden="true">' . sprintf( '%02d', $v ) . '</span><span class="ais-cd__lab">' . $label . '</span></div>';
        };
        $html = '<section class="ais-cd" data-ais-section="countdown"><div class="ais-cd__in"><span class="ais-cd__tag">Special offer</span><h2>This offer ends soon</h2>'
            . '<p>Book before the timer runs out and get a free extra visit with your first order.</p>'
            . '<div class="ais-cd__timer" role="timer" data-ais-countdown="' . $iso . '">'
            . $box( 'd', $dd, 'Days' ) . $box( 'h', $hh, 'Hours' ) . $box( 'm', $mm, 'Minutes' ) . $box( 's', 0, 'Seconds' )
            . '<span class="screen-reader-text ais-cd__sr" data-cd-sr data-fmt="{d} days, {h} hours, {m} minutes left" data-done="The offer has ended"></span>'
            . '<p class="ais-cd__end" data-cd-end hidden>This offer has ended. Ask us about the next one.</p></div>'
            . '<a class="ais-cd__btn" href="#contact">Claim the offer ' . self::ic( 'arrow' ) . '</a></div></section>';
        $css = '.ais-cd{background:var(--ais-ink,#0f172a);color:#fff;padding:90px 24px;text-align:center}.ais-cd__in{max-width:820px;margin:0 auto}'
            . '.ais-cd__tag{display:inline-block;padding:7px 16px;border-radius:999px;background:rgba(var(--ais-accent-rgb,234,88,12),.2);color:var(--ais-accent-bright,#fb923c);font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}'
            . '.ais-cd h2{margin:18px 0 10px;font-size:clamp(30px,4.4vw,52px);line-height:1.08;letter-spacing:-.03em}.ais-cd__in>p{margin:0 auto;max-width:520px;font-size:17px;line-height:1.6;color:rgba(255,255,255,.72)}'
            . '.ais-cd__timer{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;margin:34px 0 36px}'
            . '.ais-cd__box{width:clamp(74px,16vw,112px);padding:20px 8px 16px;border-radius:20px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12)}'
            . '.ais-cd__num{display:block;font-size:clamp(34px,7vw,58px);font-weight:800;line-height:1;letter-spacing:-.03em;font-variant-numeric:tabular-nums}'
            . '.ais-cd__lab{display:block;margin-top:10px;font-size:12px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.6)}'
            . '.ais-cd__end{flex-basis:100%;margin:6px 0 0;font-size:17px;font-weight:600;color:var(--ais-accent-bright,#fb923c)}.ais-cd__end[hidden]{display:none}'
            . '.ais-cd__timer.is-ended .ais-cd__box{opacity:.5}'
            . '.ais-cd__btn{display:inline-flex;align-items:center;gap:10px;min-height:52px;padding:0 30px;border-radius:14px;background:var(--ais-accent,#ea580c);color:#fff;font-weight:700;text-decoration:none;transition:background-color .2s ease,transform .2s ease}'
            . '.ais-cd__btn:hover{background:var(--ais-accent-dark,#c2410c);transform:translateY(-2px)}.ais-cd__btn:focus-visible{outline:3px solid #fff;outline-offset:3px}.ais-cd__btn svg{width:18px;height:18px}'
            . '@media(max-width:520px){.ais-cd{padding:64px 18px}.ais-cd__timer{gap:8px}.ais-cd__box{padding:16px 4px 12px;border-radius:16px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function coverflow() {
        $pal   = array( array( 'dbe4f0', 'b9c9e2' ), array( 'f0dbe4', 'e2b9c9' ), array( 'dbf0e6', 'b9e2cc' ), array( 'f0e6db', 'e2ccb9' ), array( 'e4dbf0', 'c6b9e2' ), array( 'dbeaf0', 'b9d6e2' ), array( 'f0efdb', 'e2e0b9' ) );
        $names = array( 'First look', 'Second look', 'Third look', 'Fourth look', 'Fifth look', 'Sixth look', 'Seventh look' );
        $html  = '<section class="ais-cf" data-ais-section="coverflow" data-ais-cover><div class="ais-cf__in">' . self::head( 'ais-cf', 'Gallery', 'Swipe through our favourites', 'Drag, use the arrows, or press the left and right keys.', true )
            . '<div class="ais-cf__stage"><button type="button" class="ais-cf__btn ais-cf__btn--p" data-ais-cf="prev" aria-label="Previous picture"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M12 4l-6 6 6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>'
            . '<div class="ais-cf__rail" tabindex="0" role="region" aria-label="Gallery. Use the left and right arrow keys.">';
        foreach ( $pal as $i => $c ) {
            $html .= '<figure class="ais-cf__i"><img src="' . self::ph( 720, 900, 'Your photo', $c[0], $c[1] ) . '" alt="' . $names[ $i ] . '" loading="lazy" draggable="false"><figcaption>' . $names[ $i ] . '</figcaption></figure>';
        }
        $html .= '</div><button type="button" class="ais-cf__btn ais-cf__btn--n" data-ais-cf="next" aria-label="Next picture"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M8 4l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div></div></section>';
        $css = '.ais-cf{--w:clamp(220px,26vw,340px);background:#0b1020;color:#fff;padding:100px 0 90px;overflow:hidden}.ais-cf__in{max-width:1280px;margin:0 auto}' . self::head_css( 'ais-cf', true ) . '.ais-cf__head{padding:0 24px}'
            . '.ais-cf__stage{position:relative}'
            . '.ais-cf__rail{display:flex;gap:0;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch;padding:36px calc(50% - var(--w)/2) 44px;scrollbar-width:none;overscroll-behavior-x:contain;perspective:1100px}'
            . '.ais-cf__rail::-webkit-scrollbar{display:none}.ais-cf__rail:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:-3px}'
            . '.ais-cf__i{position:relative;flex:none;width:var(--w);margin:0 calc(var(--w)*-.04);scroll-snap-align:center;border-radius:20px;overflow:hidden;box-shadow:0 30px 50px -26px rgba(0,0,0,.8);'
            . 'transform:rotateY(calc(var(--d,0)*-30deg)) scale(calc(1 - var(--a,0)*.09));opacity:calc(1 - var(--a,0)*.2);will-change:transform}'
            . '.ais-cf__i img{display:block;width:100%;aspect-ratio:4/5;object-fit:cover;-webkit-user-drag:none;user-select:none}'
            . '.ais-cf__i figcaption{position:absolute;left:0;right:0;bottom:0;padding:38px 18px 16px;font-weight:700;font-size:17px;background:linear-gradient(transparent,rgba(5,8,16,.82))}'
            . '.ais-cf__btn{position:absolute;top:50%;z-index:2;width:48px;height:48px;margin-top:-24px;border-radius:50%;border:1px solid rgba(255,255,255,.25);background:rgba(11,16,32,.7);color:#fff;display:grid;place-items:center;cursor:pointer;transition:background-color .2s ease}'
            . '.ais-cf__btn:hover{background:var(--ais-accent,#ea580c)}.ais-cf__btn:focus-visible{outline:3px solid #fff;outline-offset:2px}.ais-cf__btn svg{width:20px;height:20px}.ais-cf__btn--p{left:max(12px,calc(50% - var(--w)*1.95))}.ais-cf__btn--n{right:max(12px,calc(50% - var(--w)*1.95))}'
            . '@media(prefers-reduced-motion:reduce){.ais-cf__i{transform:none;opacity:1}}'
            . '@media(max-width:700px){.ais-cf{--w:min(70vw,300px);padding:70px 0 60px}.ais-cf__btn{display:none}.ais-cf__head{padding:0 20px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function quote_wizard() {
        $radio = function ( $name, $values ) {
            $h = '';
            foreach ( $values as $v ) {
                $h .= '<label class="ais-wz__opt"><input type="radio" name="' . $name . '" value="' . esc_attr( $v ) . '"><span>' . esc_html( $v ) . '</span></label>';
            }
            return $h;
        };
        $html = '<section class="ais-wz" data-ais-section="quote-wizard"><div class="ais-wz__in"><div class="ais-wz__copy"><span class="ais-wz__eyebrow">Free quote</span><h2>Tell us what you need in three quick steps</h2>'
            . '<p>It takes about a minute. We read every request and reply with a clear price within one business day.</p>'
            . '<ul class="ais-wz__pts"><li>' . self::ic( 'check' ) . 'No pressure and no obligation</li><li>' . self::ic( 'check' ) . 'A clear written price</li><li>' . self::ic( 'check' ) . 'Real people reply, not a robot</li></ul></div>'
            . '<form class="ais-wz__form" data-ais-form-id="quote" data-ais-wizard>'
            . '<div class="ais-wz__top"><span data-wz-label data-fmt="Step {n} of {t}">Your request</span><div class="ais-wz__bar" aria-hidden="true"><i data-wz-bar></i></div></div>'
            . '<fieldset class="ais-wz__step"><legend>What are you looking for?</legend><div class="ais-wz__opts">' . $radio( 'ais_subject', array( 'A new job', 'A repair', 'Regular service', 'Not sure yet' ) ) . '</div>'
            . '<p class="ais-wz__q">When would you like it?</p><div class="ais-wz__opts">' . $radio( 'ais_timeline', array( 'As soon as possible', 'This month', 'Just planning' ) ) . '</div></fieldset>'
            . '<fieldset class="ais-wz__step"><legend>A few details</legend><p class="ais-wz__q">Roughly what is your budget?</p><div class="ais-wz__opts">' . $radio( 'ais_budget', array( 'Small', 'Medium', 'Large', 'Not sure' ) ) . '</div>'
            . '<label class="ais-wz__f">Tell us more<textarea name="ais_message" rows="4" placeholder="What would you like us to know?" required></textarea></label></fieldset>'
            . '<fieldset class="ais-wz__step"><legend>Where can we reach you?</legend><label class="ais-wz__f">Your name<input type="text" name="ais_name" placeholder="Jane Smith" autocomplete="name" required></label>'
            . '<label class="ais-wz__f">Email address<input type="email" name="ais_email" placeholder="jane@company.com" autocomplete="email" required></label></fieldset>'
            . '<div class="ais-wz__nav"><button type="button" class="ais-wz__back" data-wz="back" hidden>Back</button><button type="button" class="ais-wz__next" data-wz="next" hidden>Next ' . self::ic( 'arrow' ) . '</button><button type="submit" class="ais-wz__send" data-wz="send">Send my request ' . self::ic( 'arrow' ) . '</button></div>'
            . '<div class="ais-wz__done" data-wz-done hidden><span class="ais-wz__tick" aria-hidden="true"><svg viewBox="0 0 52 52" fill="none"><circle cx="26" cy="26" r="24"/><path d="M15 27l8 8 14-16"/></svg></span><h3 tabindex="-1">Request sent</h3><p data-wz-msg></p><button type="button" class="ais-wz__back" data-wz="again">Send another request</button></div>'
            . '</form></div></section>';
        $css = '.ais-wz{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-wz__in{max-width:1160px;margin:0 auto;display:grid;grid-template-columns:1fr 1.05fr;gap:64px;align-items:start}'
            . '.ais-wz__eyebrow{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-wz h2{margin:10px 0 14px;font-size:clamp(28px,3.6vw,46px);line-height:1.1;letter-spacing:-.03em}.ais-wz__copy>p{margin:0 0 24px;font-size:17px;line-height:1.65;color:#475569}'
            . '.ais-wz__pts{margin:0;padding:0;list-style:none;display:grid;gap:12px}.ais-wz__pts li{display:flex;gap:12px;align-items:center;font-weight:600}.ais-wz__pts svg{width:22px;height:22px;flex:none;padding:4px;border-radius:50%;background:var(--ais-accent,#ea580c);color:#fff}'
            . '.ais-wz__form{position:relative;padding:32px 30px;border-radius:24px;background:#fff;border:1px solid #fed7aa;box-shadow:0 30px 60px -36px rgba(15,23,42,.35)}'
            . '.ais-wz__top{display:none;align-items:center;gap:14px;margin-bottom:20px;font-size:13.5px;font-weight:700;color:#64748b}.ais-wz__form.is-live .ais-wz__top{display:flex}'
            . '.ais-wz__bar{flex:1;height:6px;border-radius:6px;background:#f1f5f9;overflow:hidden}.ais-wz__bar i{display:block;height:100%;border-radius:6px;background:var(--ais-accent,#ea580c);transform-origin:left;transform:scaleX(var(--wz,.33));transition:transform .45s cubic-bezier(.16,1,.3,1)}'
            . '.ais-wz__step{margin:0 0 22px;padding:0;border:0;min-width:0}.ais-wz__step[hidden]{display:none}.ais-wz__step legend{padding:0;margin:0 0 14px;font-size:21px;font-weight:800;letter-spacing:-.02em}'
            . '.ais-wz__q{margin:18px 0 10px;font-size:14.5px;font-weight:700;color:#475569}'
            . '.ais-wz__opts{display:flex;flex-wrap:wrap;gap:10px}.ais-wz__opt{position:relative}.ais-wz__opt input{position:absolute;opacity:0;inset:0;width:100%;height:100%;margin:0;cursor:pointer}'
            . '.ais-wz__opt span{display:inline-flex;align-items:center;min-height:46px;padding:0 20px;border-radius:14px;border:1.5px solid #e2e8f0;background:#fff;font-weight:600;color:#334155;transition:border-color .2s ease,background-color .2s ease,color .2s ease}'
            . '.ais-wz__opt:hover span{border-color:var(--ais-accent,#ea580c)}.ais-wz__opt input:checked+span{border-color:var(--ais-accent,#ea580c);background:var(--ais-accent-soft,#fff7ed);color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-wz__opt input:focus-visible+span{outline:3px solid var(--ais-accent,#ea580c);outline-offset:2px}'
            . '.ais-wz__f{display:block;margin-top:14px;font-size:14.5px;font-weight:700;color:#334155}'
            . '.ais-wz__f input,.ais-wz__f textarea{display:block;width:100%;margin-top:7px;padding:13px 15px;border-radius:12px;border:1.5px solid #e2e8f0;font:inherit;font-weight:400;color:inherit;background:#fff}'
            . '.ais-wz__f input:focus-visible,.ais-wz__f textarea:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:1px;border-color:transparent}'
            . '.ais-wz__nav{display:flex;gap:10px;justify-content:space-between;align-items:center}'
            . '.ais-wz__next,.ais-wz__send{display:inline-flex;align-items:center;gap:9px;min-height:50px;padding:0 26px;margin-left:auto;border:0;border-radius:14px;background:var(--ais-accent,#ea580c);color:#fff;font:inherit;font-weight:700;cursor:pointer;transition:background-color .2s ease}'
            . '.ais-wz__next:hover,.ais-wz__send:hover{background:var(--ais-accent-dark,#c2410c)}.ais-wz__next svg,.ais-wz__send svg{width:18px;height:18px}'
            . '.ais-wz__back{min-height:50px;padding:0 20px;border:0;border-radius:14px;background:transparent;color:#475569;font:inherit;font-weight:700;cursor:pointer}.ais-wz__back:hover{background:#f1f5f9}'
            . '.ais-wz__next:focus-visible,.ais-wz__send:focus-visible,.ais-wz__back:focus-visible{outline:3px solid var(--ais-ink,#0f172a);outline-offset:2px}'
            . '.ais-wz__next[hidden],.ais-wz__back[hidden],.ais-wz__send[hidden],.ais-wz__done[hidden]{display:none}'
            . '.ais-wz__done{text-align:center;padding:10px 0 6px}.ais-wz__done h3{margin:14px 0 8px;font-size:24px;outline:0}.ais-wz__done p{margin:0 0 18px;color:#475569;line-height:1.6}'
            . '.ais-wz__tick{display:inline-block;width:76px;height:76px;color:#16a34a}.ais-wz__tick svg{width:100%;height:100%}.ais-wz__tick circle{stroke:currentColor;stroke-width:2.5;stroke-dasharray:151;stroke-dashoffset:0}.ais-wz__tick path{stroke:currentColor;stroke-width:3.4;stroke-linecap:round;stroke-linejoin:round;stroke-dasharray:44;stroke-dashoffset:0}'
            . '@media(prefers-reduced-motion:no-preference){html:not(.ais-calm) .ais-wz__form.is-done .ais-wz__tick circle{animation:ais-wzd .7s ease-out both}html:not(.ais-calm) .ais-wz__form.is-done .ais-wz__tick path{animation:ais-wzp .45s .5s ease-out both}}'
            . '@keyframes ais-wzd{from{stroke-dashoffset:151}}@keyframes ais-wzp{from{stroke-dashoffset:44}}'
            . '.ais-wz__form.is-done .ais-wz__top,.ais-wz__form.is-done .ais-wz__step,.ais-wz__form.is-done .ais-wz__nav,.ais-wz__form.is-done .ais-form-status{display:none}'
            . '@media(prefers-reduced-motion:reduce){.ais-wz__bar i,.ais-wz__opt span{transition:none}}'
            . '@media(max-width:900px){.ais-wz{padding:70px 20px}.ais-wz__in{grid-template-columns:1fr;gap:34px}.ais-wz__form{padding:26px 20px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function drift_columns() {
        $pal  = array( array( 'dbe4f0', 'b9c9e2' ), array( 'f0dbe4', 'e2b9c9' ), array( 'dbf0e6', 'b9e2cc' ), array( 'f0e6db', 'e2ccb9' ), array( 'e4dbf0', 'c6b9e2' ), array( 'dbeaf0', 'b9d6e2' ), array( 'f0efdb', 'e2e0b9' ), array( 'f0dbdb', 'e2b9b9' ), array( 'dbf0f0', 'b9e2e2' ), array( 'ece0f5', 'cdb9e2' ), array( 'f5ece0', 'e2cdb9' ), array( 'e0f5ec', 'b9e2cd' ) );
        $dims = array( array( 640, 800 ), array( 640, 560 ), array( 640, 720 ), array( 640, 900 ), array( 640, 600 ), array( 640, 800 ), array( 640, 700 ), array( 640, 560 ), array( 640, 820 ), array( 640, 640 ), array( 640, 760 ), array( 640, 580 ) );
        $html = '<section class="ais-dc" data-ais-section="drift-columns" data-ais-trace="drift"><div class="ais-dc__in">' . self::head( 'ais-dc', 'Gallery', 'A wall that moves as you scroll', 'Each column drifts its own way.', true ) . '<div class="ais-dc__cols">';
        for ( $c = 0; $c < 3; $c++ ) {
            $html .= '<div class="ais-dc__col ais-dc__col--' . ( $c + 1 ) . '">';
            for ( $r = 0; $r < 4; $r++ ) {
                $i     = $c * 4 + $r;
                $html .= '<figure><img src="' . self::ph( $dims[ $i ][0], $dims[ $i ][1], 'Your photo', $pal[ $i ][0], $pal[ $i ][1] ) . '" alt="" loading="lazy" width="' . $dims[ $i ][0] . '" height="' . $dims[ $i ][1] . '"></figure>';
            }
            $html .= '</div>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-dc{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px;overflow:hidden}.ais-dc__in{max-width:1180px;margin:0 auto}' . self::head_css( 'ais-dc' )
            . '.ais-dc__cols{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;align-items:start;max-height:1180px;overflow:hidden;border-radius:26px;-webkit-mask-image:linear-gradient(transparent,#000 8%,#000 92%,transparent);mask-image:linear-gradient(transparent,#000 8%,#000 92%,transparent)}'
            . '.ais-dc__col{display:grid;gap:20px}.ais-dc__col figure{margin:0;overflow:hidden;border-radius:18px}.ais-dc__col img{display:block;width:100%;height:auto}'
            . '.ais-dc__col--1{transform:translateY(calc((var(--ais-dp,.5) - .5)*-170px))}.ais-dc__col--2{transform:translateY(calc((var(--ais-dp,.5) - .5)*170px - 60px))}.ais-dc__col--3{transform:translateY(calc((var(--ais-dp,.5) - .5)*-250px))}'
            . '@media(prefers-reduced-motion:reduce){.ais-dc__col{transform:none!important}}'
            . '@media(max-width:700px){.ais-dc{padding:70px 16px}.ais-dc__cols{grid-template-columns:repeat(2,1fr);gap:12px;max-height:900px}.ais-dc__col{gap:12px}.ais-dc__col--3{display:none}'
            . '.ais-dc__col--1{transform:translateY(calc((var(--ais-dp,.5) - .5)*-90px))}.ais-dc__col--2{transform:translateY(calc((var(--ais-dp,.5) - .5)*90px - 30px))}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function masonry() {
        $pal  = array( array( 'dbe4f0', 'b9c9e2' ), array( 'f0dbe4', 'e2b9c9' ), array( 'dbf0e6', 'b9e2cc' ), array( 'f0e6db', 'e2ccb9' ), array( 'e4dbf0', 'c6b9e2' ), array( 'dbeaf0', 'b9d6e2' ), array( 'f0efdb', 'e2e0b9' ), array( 'f0dbdb', 'e2b9b9' ), array( 'dbf0f0', 'b9e2e2' ) );
        $dims = array( array( 800, 1000 ), array( 800, 600 ), array( 800, 760 ), array( 800, 560 ), array( 800, 1000 ), array( 800, 680 ), array( 800, 880 ), array( 800, 600 ), array( 800, 760 ) );
        $html = '<section class="ais-ms" data-ais-section="masonry"><div class="ais-ms__in">' . self::head( 'ais-ms', 'Gallery', 'A closer look at our work', 'Pictures of every shape fit together.' ) . '<div class="ais-ms__wall">';
        foreach ( $pal as $i => $c ) {
            $html .= '<figure class="ais-ms__i"><img src="' . self::ph( $dims[ $i ][0], $dims[ $i ][1], 'Photo ' . ( $i + 1 ), $c[0], $c[1] ) . '" alt="Photo ' . ( $i + 1 ) . '" loading="lazy" width="' . $dims[ $i ][0] . '" height="' . $dims[ $i ][1] . '"><figcaption>Photo ' . ( $i + 1 ) . '</figcaption></figure>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-ms{background:#f8fafc;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-ms__in{max-width:1180px;margin:0 auto}' . self::head_css( 'ais-ms' )
            . '.ais-ms__wall{column-count:3;column-gap:18px}'
            . '.ais-ms__i{position:relative;display:block;margin:0 0 18px;break-inside:avoid;overflow:hidden;border-radius:18px;background:#e2e8f0}'
            . '.ais-ms__i img{display:block;width:100%;height:auto;transition:transform .7s cubic-bezier(.16,1,.3,1)}.ais-ms__i:hover img{transform:scale(1.05)}'
            . '.ais-ms__i figcaption{position:absolute;left:0;right:0;bottom:0;padding:34px 16px 14px;color:#fff;font-weight:700;background:linear-gradient(transparent,rgba(15,23,42,.72));opacity:0;transform:translateY(8px);transition:opacity .3s ease,transform .3s ease}'
            . '.ais-ms__i:hover figcaption{opacity:1;transform:none}'
            . '@media(hover:none){.ais-ms__i figcaption{opacity:1;transform:none}}'
            . '@media(prefers-reduced-motion:reduce){.ais-ms__i img,.ais-ms__i figcaption{transition:none}}'
            . '@media(max-width:900px){.ais-ms__wall{column-count:2}}@media(max-width:600px){.ais-ms{padding:70px 16px}.ais-ms__wall{column-gap:12px}.ais-ms__i{margin-bottom:12px;border-radius:14px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function avatar_trust() {
        $tones = array( array( '#fdba74', '#f97316', 'A' ), array( '#a5b4fc', '#6366f1', 'M' ), array( '#86efac', '#16a34a', 'S' ), array( '#f9a8d4', '#db2777', 'R' ), array( '#7dd3fc', '#0284c7', 'J' ) );
        $stars = '';
        for ( $i = 0; $i < 5; $i++ ) {
            $stars .= self::ic( 'star' );
        }
        $faces = '';
        foreach ( $tones as $t ) {
            $faces .= '<span class="ais-av__f" style="background:linear-gradient(135deg,' . $t[0] . ',' . $t[1] . ')" aria-hidden="true">' . $t[2] . '</span>';
        }
        $html = '<section class="ais-av" data-ais-section="avatar-trust"><div class="ais-av__in"><div class="ais-av__faces">' . $faces . '<span class="ais-av__f ais-av__f--more" aria-hidden="true">+</span></div>'
            . '<div class="ais-av__txt"><div class="ais-av__stars" role="img" aria-label="Rated five out of five stars">' . $stars . '</div><p><strong>Happy customers</strong> who trust us with the things that matter.</p></div></div></section>';
        $css = '.ais-av{background:#fff;color:var(--ais-ink,#0f172a);padding:34px 24px;border-top:1px solid #eef2f7;border-bottom:1px solid #eef2f7}'
            . '.ais-av__in{max-width:900px;margin:0 auto;display:flex;align-items:center;justify-content:center;gap:22px;flex-wrap:wrap}'
            . '.ais-av__faces{display:flex}.ais-av__f{display:grid;place-items:center;width:46px;height:46px;margin-left:-12px;border-radius:50%;border:3px solid #fff;color:#fff;font-weight:800;font-size:16px;box-shadow:0 4px 10px -4px rgba(15,23,42,.35)}'
            . '.ais-av__f:first-child{margin-left:0}.ais-av__f--more{background:var(--ais-ink,#0f172a);font-size:20px}'
            . '.ais-av__stars{display:flex;gap:3px;color:#f59e0b}.ais-av__stars svg{width:18px;height:18px}'
            . '.ais-av__txt p{margin:4px 0 0;font-size:16px;line-height:1.5;color:#475569}.ais-av__txt strong{color:var(--ais-ink,#0f172a)}'
            . '@media(max-width:560px){.ais-av__in{flex-direction:column;text-align:center;gap:14px}.ais-av__stars{justify-content:center}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function circular_badge() {
        $txt  = 'GET A FREE QUOTE ' . "\u{2022}" . ' GET A FREE QUOTE ' . "\u{2022}" . ' ';
        $html = '<section class="ais-cb" data-ais-section="circular-badge" data-ais-pause><div class="ais-cb__in"><div class="ais-cb__copy"><span class="ais-cb__eyebrow">Ready when you are</span><h2>Let us take the hard part off your hands</h2>'
            . '<p>Tell us what you need and we will come back with a clear plan and a fair price. No pressure, no jargon.</p><a class="ais-cb__btn" href="#contact">Talk to us ' . self::ic( 'arrow' ) . '</a></div>'
            . '<a class="ais-cb__badge" href="#contact" aria-label="Get a free quote"><svg class="ais-cb__ring" viewBox="0 0 200 200" aria-hidden="true"><defs><path id="ais-cb-p" d="M100,100 m-76,0 a76,76 0 1,1 152,0 a76,76 0 1,1 -152,0"/></defs><text><textPath href="#ais-cb-p" textLength="470" lengthAdjust="spacing">' . $txt . '</textPath></text></svg>'
            . '<span class="ais-cb__core">' . self::ic( 'arrow' ) . '</span></a></div></section>';
        $css = '.ais-cb{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:100px 24px;overflow:hidden}.ais-cb__in{max-width:1080px;margin:0 auto;display:grid;grid-template-columns:1.2fr .8fr;gap:56px;align-items:center}'
            . '.ais-cb__eyebrow{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-cb h2{margin:10px 0 14px;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}.ais-cb__copy>p{margin:0 0 26px;max-width:520px;font-size:17px;line-height:1.65;color:#475569}'
            . '.ais-cb__btn{display:inline-flex;align-items:center;gap:10px;min-height:52px;padding:0 28px;border-radius:14px;background:var(--ais-ink,#0f172a);color:#fff;font-weight:700;text-decoration:none;transition:background-color .2s ease,transform .2s ease}'
            . '.ais-cb__btn:hover{background:var(--ais-accent,#ea580c);transform:translateY(-2px)}.ais-cb__btn svg{width:18px;height:18px}.ais-cb__btn:focus-visible,.ais-cb__badge:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:4px}'
            . '.ais-cb__badge{position:relative;justify-self:center;display:block;width:min(300px,70vw);aspect-ratio:1;border-radius:50%;background:#fff;box-shadow:0 30px 60px -34px rgba(15,23,42,.45);text-decoration:none;color:var(--ais-ink,#0f172a)}'
            . '.ais-cb__ring{position:absolute;inset:0;width:100%;height:100%}.ais-cb__ring text{font-size:15.5px;font-weight:800;letter-spacing:.06em;fill:currentColor}'
            . '.ais-cb__core{position:absolute;left:50%;top:50%;width:34%;aspect-ratio:1;margin:-17% 0 0 -17%;border-radius:50%;display:grid;place-items:center;background:var(--ais-accent,#ea580c);color:#fff;transition:transform .35s cubic-bezier(.16,1,.3,1)}'
            . '.ais-cb__core svg{width:44%;height:44%}.ais-cb__badge:hover .ais-cb__core{transform:scale(1.1) rotate(-45deg)}'
            . '@media(prefers-reduced-motion:no-preference){html:not(.ais-calm) .ais-cb__ring{animation:ais-cbspin 20s linear infinite}}@keyframes ais-cbspin{to{transform:rotate(360deg)}}'
            . '@media(prefers-reduced-motion:reduce){.ais-cb__core{transition:none}}'
            . '@media(max-width:800px){.ais-cb{padding:70px 20px}.ais-cb__in{grid-template-columns:1fr;gap:38px;text-align:center}.ais-cb__copy>p{margin-left:auto;margin-right:auto}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function style_kit() {
        $html = '<section class="ais-kit" data-ais-section="style-kit"><div class="ais-kit__in">' . self::head( 'ais-kit', 'Style kit', 'Ready-made looks for buttons, text and cards', 'Copy the class name under each example and add it to any button, heading or card.', true )
            . '<div class="ais-kit__grid">'
            . '<div class="ais-kit__cell"><a class="ais-kit__b ais-k-shimmer" href="#contact">Book now</a><code>ais-k-shimmer</code></div>'
            . '<div class="ais-kit__cell"><a class="ais-kit__b ais-k-rainbow" href="#contact">Get started</a><code>ais-k-rainbow</code></div>'
            . '<div class="ais-kit__cell"><a class="ais-kit__b ais-kit__b--ink ais-k-roll" href="#contact" data-t="Take a look"><span>Take a look</span></a><code>ais-k-roll</code></div>'
            . '<div class="ais-kit__cell"><a class="ais-kit__b ais-k-glow" href="#contact">Say hello</a><code>ais-k-glow</code></div>'
            . '<div class="ais-kit__cell ais-kit__cell--w"><p class="ais-kit__big"><span class="ais-k-gradtext">Colour that flows</span></p><code>ais-k-gradtext</code></div>'
            . '<div class="ais-kit__cell ais-kit__cell--w"><p class="ais-kit__big"><span class="ais-k-shine">A quiet shine</span></p><code>ais-k-shine</code></div>'
            . '<div class="ais-kit__cell ais-kit__cell--w"><p class="ais-kit__big"><a class="ais-k-ul" href="#contact">An underline that grows</a></p><code>ais-k-ul</code></div>'
            . '<div class="ais-kit__cell ais-kit__cell--card ais-kit__back"><div class="ais-kit__card ais-k-glass"><h3>Frosted glass</h3><p>A soft, see-through card.</p></div><code>ais-k-glass</code></div>'
            . '<div class="ais-kit__cell ais-kit__cell--card"><div class="ais-kit__card ais-k-beam"><h3>Border beam</h3><p>A light that circles the edge.</p></div><code>ais-k-beam</code></div>'
            . '<div class="ais-kit__cell ais-kit__cell--card"><div class="ais-kit__card ais-kit__card--ink ais-k-grain"><h3>Film grain</h3><p>A fine texture on a flat colour.</p></div><code>ais-k-grain</code></div>'
            . '</div></div></section>';
        $css = '.ais-kit{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-kit__in{max-width:1120px;margin:0 auto}' . self::head_css( 'ais-kit' )
            . '.ais-kit__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:18px}'
            . '.ais-kit__cell{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px;padding:34px 18px 22px;border-radius:20px;background:#f8fafc;border:1px solid #eef2f7;text-align:center}'
            . '.ais-kit__cell--w{grid-column:span 2}.ais-kit__cell--card{grid-column:span 2;padding:26px 22px 20px}'
            . '.ais-kit__cell code{font-size:12.5px;color:#64748b;background:#eef2f7;padding:3px 9px;border-radius:7px}'
            . '.ais-kit__b{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:0 26px;border-radius:12px;background:var(--ais-accent,#ea580c);color:#fff;font-weight:700;text-decoration:none}'
            . '.ais-kit__b--ink{background:var(--ais-ink,#0f172a)}.ais-kit__b.ais-k-roll{padding:0}.ais-kit__b.ais-k-roll>span{padding:14px 26px}.ais-kit__b.ais-k-roll::after{padding:14px 0}'
            . '.ais-kit__big{margin:0;font-size:clamp(26px,3.2vw,38px);font-weight:800;letter-spacing:-.02em}.ais-kit__big a{color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-kit__back{background:linear-gradient(135deg,#fdba74,#f472b6 55%,#818cf8)}.ais-kit__back code{background:rgba(255,255,255,.7)}'
            . '.ais-kit__card{width:100%;padding:26px 22px;border-radius:18px;text-align:left}.ais-kit__card h3{margin:0 0 6px;font-size:20px}.ais-kit__card p{margin:0;font-size:15px;color:#475569}'
            . '.ais-kit__card--ink{background:var(--ais-ink,#0f172a);color:#fff}.ais-kit__card--ink p{color:rgba(255,255,255,.7)}.ais-kit__card.ais-k-beam{--k-bg:#fff}'
            . '@media(max-width:900px){.ais-kit__grid{grid-template-columns:repeat(2,1fr)}.ais-kit__cell--w,.ais-kit__cell--card{grid-column:span 2}}'
            . '@media(max-width:560px){.ais-kit{padding:70px 16px}.ais-kit__grid{grid-template-columns:1fr}.ais-kit__cell--w,.ais-kit__cell--card{grid-column:auto}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function calm_toggle() {
        $html = '<div class="ais-cm" data-ais-section="calm-toggle"><button type="button" class="ais-cm__b" data-ais-calm data-on="Motion paused" data-off="Pause motion" aria-pressed="false">'
            . '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><rect x="5" y="4" width="3.4" height="12" rx="1"/><rect x="11.6" y="4" width="3.4" height="12" rx="1"/></svg><span data-ais-calm-t>Pause motion</span></button></div>';
        $css = '.ais-cm{position:fixed;right:16px;bottom:78px;z-index:90}.ais-cm__b{display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:0 16px 0 14px;border-radius:999px;border:1px solid rgba(15,23,42,.14);background:rgba(255,255,255,.94);color:#0f172a;font:inherit;font-size:14px;font-weight:700;cursor:pointer;box-shadow:0 10px 26px -12px rgba(15,23,42,.4);transition:background-color .2s ease,color .2s ease}'
            . '.ais-cm__b:hover{background:#0f172a;color:#fff}.ais-cm__b[aria-pressed=true]{background:var(--ais-accent,#ea580c);border-color:transparent;color:#fff}.ais-cm__b:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px}.ais-cm__b svg{width:16px;height:16px}'
            . '.ais-editing .ais-cm{position:static;padding:14px 24px;background:#f1f5f9}'
            . '@media(max-width:560px){.ais-cm{right:12px;bottom:72px}.ais-cm__b{width:48px;height:48px;padding:0;justify-content:center}.ais-cm__b span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}}';
        return array( 'html' => $html, 'css' => $css );
    }
}
