<?php
/**
 * Effect sections: aurora hero, spotlight / tilt / flip / focus cards,
 * expanding panels, stacking cards, scroll-tilt screen, clip reveal, orbit,
 * moving cards and a price switch.
 *
 * Original markup and code. Idea names come from the Motion Labs list the
 * team supplied; no third-party source is used.
 *
 * Each section is plain HTML + CSS that reads fine with no script. The small
 * runtime in AI_Site_Importer_Effects adds the motion and is only printed on
 * pages that contain one of these sections.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Sections_Effects {

    public static function all() {
        return array(
            'aurora-hero'      => array( 'name' => 'Hero: moving colour glow with changing word', 'category' => 'Effects', 'description' => 'Dark hero with slow drifting colour glows and one word in the headline that changes by itself. Buttons pull toward the mouse.' ),
            'spotlight-cards'  => array( 'name' => 'Cards with a light that follows the mouse', 'category' => 'Effects', 'description' => 'Three cards on a dark background. A soft light follows the mouse across each card.' ),
            'tilt-cards'       => array( 'name' => 'Picture cards that tilt in 3D', 'category' => 'Effects', 'description' => 'Three picture cards that lean toward the mouse. Still and flat on phones.' ),
            'flip-cards'       => array( 'name' => 'Flip cards (front and back)', 'category' => 'Effects', 'description' => 'Three cards that turn over to show more. Works with hover, tap, Enter and Space.' ),
            'accordion-slider' => array( 'name' => 'Expanding picture panels', 'category' => 'Effects', 'description' => 'A row of tall picture panels; the one you hover, tap or focus opens wide. Stacks on phones.' ),
            'card-stack'       => array( 'name' => 'Cards that stack as you scroll', 'category' => 'Effects', 'description' => 'Four cards that pile on top of each other while you scroll. No script needed.' ),
            'container-scroll' => array( 'name' => 'Screen that tilts flat as you scroll', 'category' => 'Effects', 'description' => 'A large screen mock-up that starts tilted back and settles flat while it scrolls into view.' ),
            'clip-reveal'      => array( 'name' => 'Picture that opens up as you scroll', 'category' => 'Effects', 'description' => 'A large picture that grows from a small rounded window to full width while scrolling.' ),
            'orbit'            => array( 'name' => 'Orbit: items circling a centre', 'category' => 'Effects', 'description' => 'A centre badge with two rings of labels slowly circling it. Pauses out of view.' ),
            'focus-cards'      => array( 'name' => 'Picture cards that dim their neighbours', 'category' => 'Effects', 'description' => 'Hover or focus a card and the others soften, so the eye goes to one.' ),
            'moving-cards'     => array( 'name' => 'Two rows of cards moving opposite ways', 'category' => 'Effects', 'description' => 'Review cards that run in two rows, one left and one right. Pauses on hover and out of view.' ),
            'pricing-toggle'   => array( 'name' => 'Prices with monthly / yearly switch', 'category' => 'Effects', 'description' => 'Three plans with a switch that changes the prices. Works with keyboard.' ),
        );
    }

    public static function get( $id ) {
        $map = array(
            'aurora-hero'      => 'aurora_hero',
            'spotlight-cards'  => 'spotlight_cards',
            'tilt-cards'       => 'tilt_cards',
            'flip-cards'       => 'flip_cards',
            'accordion-slider' => 'accordion_slider',
            'card-stack'       => 'card_stack',
            'container-scroll' => 'container_scroll',
            'clip-reveal'      => 'clip_reveal',
            'orbit'            => 'orbit',
            'focus-cards'      => 'focus_cards',
            'moving-cards'     => 'moving_cards',
            'pricing-toggle'   => 'pricing_toggle',
        );
        return isset( $map[ $id ] ) ? self::{$map[ $id ]}() : null;
    }

    private static function ph( $w, $h, $label, $a, $b ) {
        return esc_attr( AI_Site_Importer_Sections::ph( $w, $h, $label, $a, $b ) );
    }

    private static function ic( $n ) {
        return AI_Site_Importer_Sections::ic( $n );
    }

    /** Shared heading block + base look of every effect section. */
    private static function head( $cls, $eyebrow, $title, $sub, $center = false ) {
        return '<div class="' . $cls . '__head' . ( $center ? ' is-c' : '' ) . '"><span>' . $eyebrow . '</span><h2>' . $title . '</h2>' . ( $sub ? '<p>' . $sub . '</p>' : '' ) . '</div>';
    }

    private static function head_css( $cls, $dark = false ) {
        return '.' . $cls . '__head{max-width:640px;margin:0 0 40px}.' . $cls . '__head.is-c{margin-left:auto;margin-right:auto;text-align:center}'
            . '.' . $cls . '__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(' . ( $dark ? '--ais-accent-bright,#fb923c' : '--ais-accent-dark,#c2410c' ) . ')}'
            . '.' . $cls . '__head h2{margin:8px 0 10px;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}'
            . '.' . $cls . '__head p{margin:0;font-size:17px;line-height:1.6;opacity:.74}';
    }

    /* ---------------------------------------------------------------- */

    private static function aurora_hero() {
        $html = '<section class="ais-fxa" data-ais-section="aurora-hero" data-ais-pause><div class="ais-fxa__glow" aria-hidden="true"><i></i><i></i><i></i></div>'
            . '<div class="ais-fxa__in"><span class="ais-fxa__tag">Welcome</span>'
            . '<h1>We make every visit feel <span data-ais-words="welcome|simple|personal|special">welcome</span></h1>'
            . '<p>Friendly, reliable service from a team that treats every customer like a neighbour. Get in touch today and see the difference.</p>'
            . '<div class="ais-fxa__btns"><a class="ais-fxa__b ais-fxa__b--p" href="#contact" data-ais-magnetic data-ais-ripple>Get in touch</a><a class="ais-fxa__b" href="#services" data-ais-magnetic data-ais-ripple>See what we do</a></div></div></section>';
        $css = '.ais-fxa{position:relative;isolation:isolate;overflow:hidden;background:var(--ais-ink,#0f172a);color:#fff;padding:clamp(90px,14vw,170px) 24px clamp(80px,12vw,150px);text-align:center}'
            . '.ais-fxa__glow i{position:absolute;border-radius:50%;width:70vmax;height:70vmax;max-width:900px;max-height:900px;opacity:.55;will-change:transform;z-index:-1}'
            . '.ais-fxa__glow i:nth-child(1){left:-18%;top:-40%;background:radial-gradient(circle,var(--ais-accent,#ea580c) 0,transparent 62%);animation:ais-fxa1 18s ease-in-out infinite alternate}'
            . '.ais-fxa__glow i:nth-child(2){right:-22%;top:-20%;background:radial-gradient(circle,var(--ais-accent-bright,#fb923c) 0,transparent 60%);opacity:.38;animation:ais-fxa2 22s ease-in-out infinite alternate}'
            . '.ais-fxa__glow i:nth-child(3){left:20%;bottom:-55%;background:radial-gradient(circle,#6366f1 0,transparent 60%);opacity:.34;animation:ais-fxa3 26s ease-in-out infinite alternate}'
            . '@keyframes ais-fxa1{to{transform:translate3d(14%,18%,0) scale(1.12)}}@keyframes ais-fxa2{to{transform:translate3d(-16%,22%,0) scale(.92)}}@keyframes ais-fxa3{to{transform:translate3d(12%,-16%,0) scale(1.1)}}'
            . '.ais-fxa__in{position:relative;max-width:880px;margin:0 auto}'
            . '.ais-fxa__tag{display:inline-block;padding:7px 16px;border:1px solid rgba(255,255,255,.28);border-radius:999px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;background:rgba(255,255,255,.06)}'
            . '.ais-fxa h1{margin:22px 0 18px;font-size:clamp(38px,7vw,84px);line-height:1.02;letter-spacing:-.04em;font-weight:800}'
            . '.ais-fxa h1 [data-ais-words]{color:var(--ais-accent-bright,#fb923c)}'
            . '.ais-fxa p{margin:0 auto;max-width:600px;font-size:clamp(16px,1.6vw,19px);line-height:1.65;color:rgba(255,255,255,.78)}'
            . '.ais-fxa__btns{margin-top:34px;display:flex;gap:14px;justify-content:center;flex-wrap:wrap}'
            . '.ais-fxa__b{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:0 30px;border-radius:999px;border:1.5px solid rgba(255,255,255,.4);color:#fff;font-weight:600;text-decoration:none}'
            . '.ais-fxa__b--p{background:var(--ais-accent,#ea580c);border-color:var(--ais-accent,#ea580c)}.ais-fxa__b:focus-visible{outline:3px solid #fff;outline-offset:3px}'
            . '@media(prefers-reduced-motion:reduce){.ais-fxa__glow i{animation:none}}@media(max-width:560px){.ais-fxa{padding:80px 20px 70px}.ais-fxa__b{width:100%}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function spotlight_cards() {
        $items = array(
            array( 'Quality you can see', 'Careful work, checked before we call it done, with nothing left to chance.', 'check' ),
            array( 'Quick to respond', 'Send a message and we reply the same working day with a clear next step.', 'clock' ),
            array( 'Honest prices', 'You know what it costs before we start. No surprises and nothing hidden.', 'star' ),
        );
        $html = '<section class="ais-fxs" data-ais-section="spotlight-cards"><div class="ais-fxs__in">' . self::head( 'ais-fxs', 'Why us', 'Three reasons people stay with us', 'Move your mouse over a card.', true ) . '<div class="ais-fxs__grid">';
        foreach ( $items as $it ) {
            $html .= '<article class="ais-fxs__card" data-ais-spot><span class="ais-fxs__ic">' . self::ic( $it[2] ) . '</span><h3>' . $it[0] . '</h3><p>' . $it[1] . '</p></article>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-fxs{background:var(--ais-ink,#0f172a);color:#fff;padding:100px 24px}.ais-fxs__in{max-width:1180px;margin:0 auto}' . self::head_css( 'ais-fxs', true )
            . '.ais-fxs__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}'
            . '.ais-fxs__card{position:relative;overflow:hidden;padding:34px 30px 38px;border-radius:22px;background:rgba(255,255,255,.045);border:1px solid rgba(255,255,255,.1)}'
            . '.ais-fxs__card::before{content:"";position:absolute;inset:0;background:radial-gradient(420px circle at var(--mx,50%) var(--my,50%),rgba(var(--ais-accent-rgb,234,88,12),.28),transparent 62%);pointer-events:none}'
            . '.ais-fxs__card>*{position:relative}.ais-fxs__ic{display:grid;place-items:center;width:50px;height:50px;border-radius:14px;background:rgba(var(--ais-accent-rgb,234,88,12),.2);color:var(--ais-accent-bright,#fb923c)}.ais-fxs__ic svg{width:24px;height:24px}'
            . '.ais-fxs__card h3{margin:22px 0 8px;font-size:22px;letter-spacing:-.02em}.ais-fxs__card p{margin:0;line-height:1.65;color:rgba(255,255,255,.72)}'
            . '@media(max-width:900px){.ais-fxs{padding:70px 20px}.ais-fxs__grid{grid-template-columns:1fr}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function tilt_cards() {
        $pal = array( array( 'Our team', 'dbe4f0', 'b9c9e2' ), array( 'Our place', 'f0dbe4', 'e2b9c9' ), array( 'Our work', 'dbf0e6', 'b9e2cc' ) );
        $html = '<section class="ais-fxt" data-ais-section="tilt-cards"><div class="ais-fxt__in">' . self::head( 'ais-fxt', 'Look around', 'A closer look at what we do', 'Hover a card and it leans toward you.', true ) . '<div class="ais-fxt__grid">';
        foreach ( $pal as $i => $c ) {
            $html .= '<article class="ais-fxt__card" data-ais-tilt><img src="' . self::ph( 800, 640, 'Your photo', $c[1], $c[2] ) . '" alt="" loading="lazy"><div><h3>' . $c[0] . '</h3><p>A short line that says what makes this one special.</p></div></article>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-fxt{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-fxt__in{max-width:1180px;margin:0 auto}' . self::head_css( 'ais-fxt' )
            . '.ais-fxt__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px}'
            . '.ais-fxt__card{border-radius:22px;overflow:hidden;background:#fff;box-shadow:0 18px 50px rgba(var(--ais-ink-rgb,15,23,42),.12);border:1px solid rgba(var(--ais-ink-rgb,15,23,42),.07)}'
            . '.ais-fxt__card img{display:block;width:100%;aspect-ratio:5/4;object-fit:cover}.ais-fxt__card div{padding:22px 24px 26px}.ais-fxt__card h3{margin:0 0 6px;font-size:21px;letter-spacing:-.02em}.ais-fxt__card p{margin:0;color:#526179;line-height:1.6}'
            . '@media(max-width:900px){.ais-fxt{padding:70px 20px}.ais-fxt__grid{grid-template-columns:1fr;max-width:480px;margin:0 auto}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function flip_cards() {
        $items = array(
            array( 'Plan', 'We listen first, then agree a clear plan and price with you.', 'clock' ),
            array( 'Do', 'Careful work, done on time, with updates as we go.', 'check' ),
            array( 'Follow up', 'We check back after, so you are happy with the result.', 'star' ),
        );
        $html = '<section class="ais-fxf" data-ais-section="flip-cards"><div class="ais-fxf__in">' . self::head( 'ais-fxf', 'How we work', 'Turn a card to see more', 'Hover, tap, or press Enter on a card.', true ) . '<div class="ais-fxf__grid">';
        foreach ( $items as $it ) {
            $html .= '<article class="ais-fxf__card" data-ais-flip><div class="ais-fxflip__in"><div class="ais-fxf__face ais-fxf__front"><span class="ais-fxf__ic">' . self::ic( $it[2] ) . '</span><h3>' . $it[0] . '</h3></div>'
                . '<div class="ais-fxf__face ais-fxf__back"><p>' . $it[1] . '</p><a href="#contact">Talk to us ' . self::ic( 'arrow' ) . '</a></div></div></article>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-fxf{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-fxf__in{max-width:1100px;margin:0 auto}' . self::head_css( 'ais-fxf' )
            . '.ais-fxf__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:22px}'
            . '.ais-fxf__face{padding:34px 28px;border-radius:22px;min-height:260px;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;gap:14px}'
            . '.ais-fxf__front{background:#fff;box-shadow:0 14px 40px rgba(var(--ais-ink-rgb,15,23,42),.1)}.ais-fxf__back{background:var(--ais-ink,#0f172a);color:#fff;margin-top:14px}'
            . '.ais-fxf__ic{display:grid;place-items:center;width:56px;height:56px;border-radius:16px;background:var(--ais-accent-soft,#fff7ed);color:var(--ais-accent,#ea580c)}.ais-fxf__ic svg{width:26px;height:26px}'
            . '.ais-fxf h3{margin:0;font-size:28px;letter-spacing:-.025em}.ais-fxf__back p{margin:0;font-size:17px;line-height:1.65;color:rgba(255,255,255,.82)}'
            . '.ais-fxf__back a{display:inline-flex;align-items:center;gap:8px;min-height:44px;color:var(--ais-accent-bright,#fb923c);font-weight:600;text-decoration:none}.ais-fxf__back a svg{width:16px;height:16px}'
            . '.ais-fx .ais-fxf__card{perspective:1100px;cursor:pointer}.ais-fx .ais-fxf__card:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:4px;border-radius:22px}'
            . '.ais-fx .ais-fxflip__in{display:grid;transform-style:preserve-3d}.ais-fx .ais-fxf__face{grid-area:1/1;margin:0;backface-visibility:hidden;-webkit-backface-visibility:hidden}.ais-fx .ais-fxf__back{transform:rotateY(180deg)}'
            . '@media(max-width:900px){.ais-fxf{padding:70px 20px}.ais-fxf__grid{grid-template-columns:1fr}.ais-fxf__face{min-height:200px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function accordion_slider() {
        $items = array(
            array( 'Our team', 'The people who answer your call and do the work.', 'dbe4f0', 'b9c9e2' ),
            array( 'Our place', 'A clean, welcoming space where you can relax.', 'f0dbe4', 'e2b9c9' ),
            array( 'Our work', 'Careful results, checked before we finish.', 'dbf0e6', 'b9e2cc' ),
            array( 'Our promise', 'A clear price and honest advice, every time.', 'f0e6db', 'e2ccb9' ),
        );
        $html = '<section class="ais-fxc" data-ais-section="accordion-slider"><div class="ais-fxc__in">' . self::head( 'ais-fxc', 'Explore', 'Pick a panel to open it', '', false ) . '<div class="ais-fxc__row" data-ais-accslider>';
        foreach ( $items as $k => $it ) {
            $html .= '<div class="ais-fxacc__p' . ( 0 === $k ? ' is-on' : '' ) . '"><img src="' . self::ph( 900, 1100, '', $it[2], $it[3] ) . '" alt="" loading="lazy">'
                . '<div class="ais-fxacc__body"><h3><button type="button" class="ais-fxacc__h" aria-expanded="' . ( 0 === $k ? 'true' : 'false' ) . '">' . $it[0] . '</button></h3><p>' . $it[1] . '</p></div></div>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-fxc{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-fxc__in{max-width:1200px;margin:0 auto}' . self::head_css( 'ais-fxc' )
            . '.ais-fxc__row{display:grid;gap:14px}'
            . '.ais-fxacc__p{position:relative;overflow:hidden;border-radius:22px;min-height:230px;background:#e2e8f0;color:#fff;display:flex;align-items:flex-end}'
            . '.ais-fxacc__p img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.ais-fxacc__p::after{content:"";position:absolute;inset:0;background:linear-gradient(to top,rgba(var(--ais-ink-rgb,15,23,42),.82),rgba(var(--ais-ink-rgb,15,23,42),.05) 65%)}'
            . '.ais-fxacc__body{position:relative;z-index:1;padding:26px 28px}.ais-fxacc__body h3{margin:0 0 6px;font-size:24px;letter-spacing:-.02em}.ais-fxacc__body p{margin:0;max-width:340px;line-height:1.55;color:rgba(255,255,255,.86)}'
            . '.ais-fxacc__h{all:unset;cursor:pointer;display:inline-block}.ais-fxacc__h:focus-visible{outline:3px solid #fff;outline-offset:4px;border-radius:6px}'
            . '.ais-fx .ais-fxc__row.is-live{display:flex;height:480px;gap:12px}.ais-fx .is-live .ais-fxacc__p{flex:1 1 0;min-height:0;min-width:0;transition:flex-grow .6s cubic-bezier(.16,1,.3,1)}.ais-fx .is-live .ais-fxacc__p.is-on{flex-grow:5}'
            . '.ais-fx .is-live .ais-fxacc__p .ais-fxacc__body p{opacity:0;visibility:hidden;max-height:0;overflow:hidden;transition:opacity .35s ease}.ais-fx .is-live .ais-fxacc__p.is-on .ais-fxacc__body p{opacity:1;visibility:visible;max-height:200px;transition-delay:.25s}'
            . '.ais-fx .is-live .ais-fxacc__p:not(.is-on) .ais-fxacc__body{padding:22px 20px}.ais-fx .is-live .ais-fxacc__p:not(.is-on) .ais-fxacc__body h3{font-size:19px;writing-mode:vertical-rl;transform:rotate(180deg);white-space:nowrap}'
            . '@media(max-width:760px){.ais-fxc{padding:70px 18px}.ais-fx .ais-fxc__row.is-live{flex-direction:column;height:auto}.ais-fx .is-live .ais-fxacc__p{flex:none;min-height:0;height:76px;transition:height .5s cubic-bezier(.16,1,.3,1)}.ais-fx .is-live .ais-fxacc__p.is-on{height:300px}'
            . '.ais-fx .is-live .ais-fxacc__p:not(.is-on) .ais-fxacc__body h3{writing-mode:horizontal-tb;transform:none;font-size:19px}.ais-fx .is-live .ais-fxacc__p:not(.is-on) .ais-fxacc__body{padding:18px 20px}}'
            . '@media(prefers-reduced-motion:reduce){.ais-fx .is-live .ais-fxacc__p{transition:none!important}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function card_stack() {
        $items = array(
            array( '01', 'Tell us what you need', 'A short call or message is enough to begin.', 'dbe4f0' ),
            array( '02', 'We plan it with you', 'You get a clear proposal and price, with no obligation.', 'f0dbe4' ),
            array( '03', 'We do the work', 'Done carefully, on time, with updates as we go.', 'dbf0e6' ),
            array( '04', 'You enjoy the result', 'We follow up to make sure you are happy.', 'f0e6db' ),
        );
        $html = '<section class="ais-fxk" data-ais-section="card-stack"><div class="ais-fxk__in">' . self::head( 'ais-fxk', 'Step by step', 'Four steps, one on top of the other', '', false ) . '<div class="ais-fxk__list">';
        foreach ( $items as $k => $it ) {
            $html .= '<article class="ais-fxk__c" style="--k:' . $k . ';background:#' . $it[3] . '"><span>' . $it[0] . '</span><h3>' . $it[1] . '</h3><p>' . $it[2] . '</p></article>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-fxk{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px 120px}.ais-fxk__in{max-width:900px;margin:0 auto}' . self::head_css( 'ais-fxk' )
            . '.ais-fxk__list{display:grid;gap:26px}'
            . '.ais-fxk__c{position:sticky;top:calc(var(--ais-hh,0px) + 24px + var(--k,0)*16px);padding:38px 36px;border-radius:26px;min-height:240px;box-shadow:0 -10px 40px rgba(var(--ais-ink-rgb,15,23,42),.1);border:1px solid rgba(var(--ais-ink-rgb,15,23,42),.08);color:var(--ais-ink,#0f172a)}'
            . '.ais-fxk__c span{font-size:clamp(46px,7vw,76px);font-weight:800;letter-spacing:-.05em;line-height:1;color:var(--ais-accent,#ea580c)}.ais-fxk__c h3{margin:16px 0 8px;font-size:clamp(24px,3vw,34px);letter-spacing:-.025em}.ais-fxk__c p{margin:0;font-size:18px;line-height:1.6;max-width:520px;color:#3c4a60}'
            . '.ais-editing .ais-fxk__c{position:relative;top:auto}@media(max-width:760px){.ais-fxk{padding:70px 18px 90px}.ais-fxk__c{padding:28px 24px;min-height:200px;border-radius:20px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function container_scroll() {
        $html = '<section class="ais-fxv" data-ais-section="container-scroll"><div class="ais-fxv__in">' . self::head( 'ais-fxv', 'See it in action', 'Everything in one clear place', 'Scroll and the screen settles flat.', true )
            . '<div class="ais-fxv__stage" data-ais-fxscrub="tilt"><div class="ais-fxv__frame"><div class="ais-fxv__bar"><i></i><i></i><i></i></div><img src="' . self::ph( 1400, 820, 'Your screenshot', 'dbe4f0', 'b9c9e2' ) . '" alt="Preview of the product" loading="lazy"></div></div></div></section>';
        $css = '.ais-fxv{background:var(--ais-ink,#0f172a);color:#fff;padding:100px 24px 120px}.ais-fxv__in{max-width:1080px;margin:0 auto}' . self::head_css( 'ais-fxv', true )
            . '.ais-fxv__stage{perspective:1400px;margin-top:10px}'
            . '.ais-fxv__frame{border-radius:22px;overflow:hidden;background:#1e293b;border:1px solid rgba(255,255,255,.14);box-shadow:0 50px 110px rgba(0,0,0,.5);transform:rotateX(calc((1 - var(--ais-s,1))*26deg)) scale(calc(.9 + var(--ais-s,1)*.1));transform-origin:50% 0;will-change:transform}'
            . '.ais-fxv__bar{display:flex;gap:7px;padding:14px 18px;background:#0b1220}.ais-fxv__bar i{width:11px;height:11px;border-radius:50%;background:rgba(255,255,255,.22)}'
            . '.ais-fxv__frame img{display:block;width:100%;height:auto;aspect-ratio:1400/820;object-fit:cover}'
            . '@media(max-width:760px){.ais-fxv{padding:70px 16px 80px}.ais-fxv__frame{border-radius:14px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function clip_reveal() {
        $html = '<section class="ais-fxr" data-ais-section="clip-reveal"><div class="ais-fxr__stage" data-ais-fxscrub="clip"><img src="' . self::ph( 1600, 900, '', '1e293b', '334155' ) . '" alt="" loading="lazy">'
            . '<div class="ais-fxr__cap"><span>Our story</span><h2>Built on care, one customer at a time</h2><p>Replace this picture with a photo of your place or your team.</p></div></div></section>';
        $css = '.ais-fxr{background:#fff;padding:60px 0 100px}.ais-fxr__stage{position:relative;overflow:hidden;width:100%;max-width:1500px;margin:0 auto;aspect-ratio:16/8;color:#fff;'
            . 'clip-path:inset(calc((1 - var(--ais-s,1))*14%) calc((1 - var(--ais-s,1))*24%) round calc((1 - var(--ais-s,1))*56px));will-change:clip-path}'
            . '.ais-fxr__stage img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.ais-fxr__stage::after{content:"";position:absolute;inset:0;background:linear-gradient(to top,rgba(var(--ais-ink-rgb,15,23,42),.75),transparent 60%)}'
            . '.ais-fxr__cap{position:absolute;z-index:1;left:clamp(24px,5vw,70px);bottom:clamp(24px,5vw,60px);max-width:620px}'
            . '.ais-fxr__cap span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-bright,#fb923c)}.ais-fxr__cap h2{margin:8px 0 8px;font-size:clamp(26px,4vw,52px);line-height:1.06;letter-spacing:-.03em}.ais-fxr__cap p{margin:0;opacity:.85;line-height:1.6}'
            . '@media(max-width:760px){.ais-fxr{padding:40px 0 70px}.ais-fxr__stage{aspect-ratio:4/5}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function orbit() {
        $in  = array( 'Plan', 'Build', 'Launch' );
        $out = array( 'Listen', 'Design', 'Test', 'Support' );
        $html = '<section class="ais-fxo" data-ais-section="orbit" data-ais-pause><div class="ais-fxo__in">' . self::head( 'ais-fxo', 'Around you', 'Everything we do centres on you', '', true )
            . '<div class="ais-fxo__sys" role="group" aria-label="What we do"><div class="ais-fxo__core">You</div>'
            . '<ul class="ais-fxo__ring ais-fxo__ring--1" role="list">';
        foreach ( $in as $k => $t ) {
            $html .= '<li style="--a:' . round( $k * 360 / count( $in ) ) . 'deg"><span>' . $t . '</span></li>';
        }
        $html .= '</ul><ul class="ais-fxo__ring ais-fxo__ring--2" role="list">';
        foreach ( $out as $k => $t ) {
            $html .= '<li style="--a:' . round( 45 + $k * 360 / count( $out ) ) . 'deg"><span>' . $t . '</span></li>';
        }
        $html .= '</ul></div></div></section>';
        $css = '.ais-fxo{--sz:min(88vw,540px);background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:100px 24px;overflow:hidden}.ais-fxo__in{max-width:900px;margin:0 auto}' . self::head_css( 'ais-fxo' )
            . '.ais-fxo__sys{position:relative;width:var(--sz);height:var(--sz);margin:0 auto}'
            . '.ais-fxo__sys::before,.ais-fxo__sys::after{content:"";position:absolute;border-radius:50%;border:1.5px dashed rgba(var(--ais-ink-rgb,15,23,42),.22);left:50%;top:50%;transform:translate(-50%,-50%)}.ais-fxo__sys::before{width:50%;height:50%}.ais-fxo__sys::after{width:84%;height:84%}'
            . '.ais-fxo__core{position:absolute;left:50%;top:50%;width:21%;height:21%;transform:translate(-50%,-50%);border-radius:50%;background:var(--ais-accent,#ea580c);color:#fff;display:grid;place-items:center;font-weight:800;font-size:clamp(15px,2.6vw,22px);box-shadow:0 14px 40px rgba(var(--ais-accent-rgb,234,88,12),.45)}'
            . '.ais-fxo__ring{position:absolute;inset:0;margin:0;padding:0;list-style:none;animation:ais-fxo 48s linear infinite}.ais-fxo__ring--2{animation-duration:72s;animation-direction:reverse}'
            . '.ais-fxo__ring li{position:absolute;left:50%;top:50%;width:0;height:0;transform:rotate(var(--a)) translateX(calc(var(--sz)*.25)) rotate(calc(var(--a)*-1))}.ais-fxo__ring--2 li{transform:rotate(var(--a)) translateX(calc(var(--sz)*.42)) rotate(calc(var(--a)*-1))}'
            . '.ais-fxo__ring li span{position:absolute;left:0;top:0;transform:translate(-50%,-50%);padding:9px 16px;border-radius:999px;background:#fff;box-shadow:0 8px 24px rgba(var(--ais-ink-rgb,15,23,42),.14);font-weight:600;font-size:clamp(13px,2.2vw,16px);white-space:nowrap;animation:ais-fxo-r 48s linear infinite}'
            . '.ais-fxo__ring--2 li span{animation-duration:72s;animation-direction:reverse}'
            . '@keyframes ais-fxo{to{transform:rotate(360deg)}}@keyframes ais-fxo-r{to{transform:translate(-50%,-50%) rotate(-360deg)}}'
            . '@media(prefers-reduced-motion:reduce){.ais-fxo__ring,.ais-fxo__ring li span{animation:none}}@media(max-width:760px){.ais-fxo{padding:70px 14px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function focus_cards() {
        $pal = array( array( 'Morning', 'dbe4f0', 'b9c9e2' ), array( 'Afternoon', 'f0dbe4', 'e2b9c9' ), array( 'Evening', 'dbf0e6', 'b9e2cc' ), array( 'Weekend', 'f0e6db', 'e2ccb9' ) );
        $html = '<section class="ais-fxg" data-ais-section="focus-cards"><div class="ais-fxg__in">' . self::head( 'ais-fxg', 'Choose', 'Find the time that suits you', 'Hover or tab to a card and the rest fade back.', true ) . '<div class="ais-fxg__grid">';
        foreach ( $pal as $c ) {
            $html .= '<a class="ais-fxg__c" href="#contact"><img src="' . self::ph( 700, 900, '', $c[1], $c[2] ) . '" alt="" loading="lazy"><span>' . $c[0] . '</span></a>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-fxg{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-fxg__in{max-width:1200px;margin:0 auto}' . self::head_css( 'ais-fxg' )
            . '.ais-fxg__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:18px}'
            . '.ais-fxg__c{position:relative;display:block;border-radius:20px;overflow:hidden;aspect-ratio:3/4;color:#fff;text-decoration:none;transition:transform .5s cubic-bezier(.16,1,.3,1),filter .5s ease,opacity .5s ease}'
            . '.ais-fxg__c img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.ais-fxg__c::after{content:"";position:absolute;inset:0;background:linear-gradient(to top,rgba(var(--ais-ink-rgb,15,23,42),.7),transparent 55%)}'
            . '.ais-fxg__c span{position:absolute;z-index:1;left:20px;bottom:18px;font-size:22px;font-weight:700;letter-spacing:-.02em}.ais-fxg__c:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px}'
            . '@media(hover:hover) and (pointer:fine){.ais-fxg__grid:hover .ais-fxg__c:not(:hover),.ais-fxg__grid:focus-within .ais-fxg__c:not(:focus-visible){filter:blur(3px) brightness(.8);transform:scale(.97);opacity:.8}.ais-fxg__c:hover{transform:scale(1.02)}}'
            . '@media(max-width:900px){.ais-fxg{padding:70px 18px}.ais-fxg__grid{grid-template-columns:repeat(2,1fr);gap:12px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function moving_cards() {
        $row1 = array(
            array( 'A short customer review goes here.', 'Customer name', 'Their town' ),
            array( 'Add a real review from your own customer.', 'Customer name', 'Their town' ),
            array( 'One or two sentences work best in this card.', 'Customer name', 'Their town' ),
            array( 'Praise about your care and attention goes here.', 'Customer name', 'Their town' ),
        );
        $row2 = array(
            array( 'A review about why they would come back.', 'Customer name', 'Their town' ),
            array( 'Praise about clear advice fits well here.', 'Customer name', 'Their town' ),
            array( 'A review about the quality of the result.', 'Customer name', 'Their town' ),
            array( 'A review about how easy it was to book.', 'Customer name', 'Their town' ),
        );
        $mk = function ( $rows ) {
            $h = '<div class="ais-fxm__set">';
            foreach ( $rows as $r ) {
                $h .= '<figure class="ais-fxm__c"><blockquote>' . $r[0] . '</blockquote><figcaption><b>' . $r[1] . '</b><span>' . $r[2] . '</span></figcaption></figure>';
            }
            return $h . '</div>';
        };
        $html = '<section class="ais-fxm" data-ais-section="moving-cards" data-ais-pause><div class="ais-fxm__in">' . self::head( 'ais-fxm', 'Kind words', 'What our customers say', '', true ) . '</div>'
            . '<div class="ais-fxm__row" data-ais-fxloop="left">' . $mk( $row1 ) . '</div><div class="ais-fxm__row" data-ais-fxloop="right">' . $mk( $row2 ) . '</div></section>';
        $css = '.ais-fxm{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 0}.ais-fxm__in{max-width:1180px;margin:0 auto;padding:0 24px}' . self::head_css( 'ais-fxm' )
            . '.ais-fxm__row{overflow-x:auto;scrollbar-width:thin;-webkit-mask-image:linear-gradient(90deg,transparent,#000 6%,#000 94%,transparent);mask-image:linear-gradient(90deg,transparent,#000 6%,#000 94%,transparent);margin-top:18px}'
            . '.ais-fxm__run{display:flex;width:max-content}.ais-fxm__set{display:flex;gap:18px;padding:6px 18px 14px 0;flex:none}'
            . '.ais-fxm__row.is-live{overflow:hidden}'
            . '.ais-fxm__c{margin:0;width:min(340px,78vw);flex:none;padding:26px 26px 22px;border-radius:20px;background:var(--ais-accent-soft,#fff7ed);border:1px solid rgba(var(--ais-ink-rgb,15,23,42),.07)}'
            . '.ais-fxm__c blockquote{margin:0 0 18px;font-size:17px;line-height:1.6}.ais-fxm__c figcaption{display:flex;flex-direction:column;gap:2px;font-size:14px}.ais-fxm__c figcaption span{opacity:.6}'
            . '@media(max-width:760px){.ais-fxm{padding:70px 0}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function pricing_toggle() {
        $plans = array(
            array( 'Basic', 29, 24, 'For getting started.', array( 'One visit a month', 'Phone and email help', 'Clear written summary' ), false ),
            array( 'Standard', 59, 49, 'Our most chosen plan.', array( 'Two visits a month', 'Same-day replies', 'Priority booking', 'Written summary' ), true ),
            array( 'Premium', 99, 82, 'Full care, nothing to think about.', array( 'Weekly visits', 'Direct phone line', 'Priority booking', 'Written summary', 'Yearly review' ), false ),
        );
        $html = '<section class="ais-fxp" data-ais-section="pricing-toggle" data-ais-billing><div class="ais-fxp__in">' . self::head( 'ais-fxp', 'Prices', 'Simple plans, clear prices', 'Sample prices. Replace them with your own.', true )
            . '<div class="ais-fxp__tog"><span>Monthly</span><button type="button" role="switch" aria-checked="false" aria-label="Pay yearly and save" data-ais-switch><i></i></button><span>Yearly <em>save about 17%</em></span></div><div class="ais-fxp__grid">';
        foreach ( $plans as $p ) {
            $html .= '<article class="ais-fxp__card' . ( $p[5] ? ' is-hot' : '' ) . '">' . ( $p[5] ? '<b class="ais-fxp__badge">Most chosen</b>' : '' ) . '<h3>' . $p[0] . '</h3><p class="ais-fxp__sub">' . $p[3] . '</p>'
                . '<div class="ais-fxp__price"><span>$</span><strong class="ais-fxp__amt" data-m="' . $p[1] . '" data-y="' . $p[2] . '">' . $p[1] . '</strong></div><small data-ais-per>per month</small><ul>';
            foreach ( $p[4] as $f ) {
                $html .= '<li><span>' . self::ic( 'check' ) . '</span>' . $f . '</li>';
            }
            $html .= '</ul><a class="ais-fxp__btn" href="#contact" data-ais-ripple>Choose ' . $p[0] . '</a></article>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-fxp{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-fxp__in{max-width:1100px;margin:0 auto}' . self::head_css( 'ais-fxp' )
            . '.ais-fxp__tog{display:none;align-items:center;justify-content:center;gap:14px;margin:-8px 0 48px;font-weight:600}.ais-fx .ais-fxp__tog{display:flex}.ais-fxp__tog em{font-style:normal;font-size:13px;font-weight:600;color:var(--ais-accent-dark,#c2410c);background:var(--ais-accent-soft,#fff7ed);padding:3px 10px;border-radius:999px;margin-left:4px}'
            . '.ais-fxp__tog button{position:relative;width:58px;height:32px;border-radius:999px;border:0;background:#cbd5e1;cursor:pointer;padding:0;transition:background .25s ease}.ais-fxp__tog button i{position:absolute;left:4px;top:4px;width:24px;height:24px;border-radius:50%;background:#fff;box-shadow:0 2px 6px rgba(0,0,0,.25);transition:transform .3s cubic-bezier(.16,1,.3,1)}'
            . '.ais-fxp__tog button[aria-checked=true]{background:var(--ais-accent,#ea580c)}.ais-fxp__tog button[aria-checked=true] i{transform:translateX(26px)}.ais-fxp__tog button:focus-visible{outline:3px solid var(--ais-ink,#0f172a);outline-offset:3px}'
            . '.ais-fxp__grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px;align-items:stretch}'
            . '.ais-fxp__card{position:relative;padding:38px 34px;border-radius:24px;border:1px solid #e8eef5;background:#fff;display:flex;flex-direction:column;transition:transform .25s ease,box-shadow .25s ease}.ais-fxp__card:hover{transform:translateY(-6px);box-shadow:0 28px 56px -26px rgba(15,23,42,.22)}'
            . '.ais-fxp__card.is-hot{background:var(--ais-ink,#0f172a);color:#fff;border-color:var(--ais-ink,#0f172a);transform:scale(1.04);box-shadow:0 32px 64px -28px rgba(15,23,42,.5)}.ais-fxp__card.is-hot:hover{transform:scale(1.04) translateY(-6px)}'
            . '.ais-fxp__badge{position:absolute;left:50%;top:-15px;transform:translateX(-50%);background:var(--ais-accent,#ea580c);color:#fff;font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:6px 14px;border-radius:999px;white-space:nowrap}'
            . '.ais-fxp__card h3{margin:0 0 6px;font-size:19px}.ais-fxp__sub{margin:0 0 24px;font-size:14px;line-height:1.5;opacity:.7;min-height:2.6em}.ais-fxp__price{display:flex;align-items:flex-start;gap:4px;line-height:1}.ais-fxp__price span{font-size:24px;font-weight:700;margin-top:6px}.ais-fxp__price strong{font-size:52px;font-weight:800;letter-spacing:-.04em;font-variant-numeric:tabular-nums}'
            . '.ais-fxp__card small{display:block;margin:8px 0 26px;font-size:14px;opacity:.65}.ais-fxp__card ul{list-style:none;margin:0 0 32px;padding:0;display:grid;gap:13px;align-content:start;flex:1}.ais-fxp__card li{display:flex;gap:11px;align-items:flex-start;font-size:14.5px;font-weight:500;line-height:1.45}'
            . '.ais-fxp__card li span{width:22px;height:22px;flex:none;border-radius:50%;background:#ecfdf5;color:#059669;display:inline-flex;align-items:center;justify-content:center}.ais-fxp__card.is-hot li span{background:rgba(234,88,12,.18);color:#fb923c}.ais-fxp__card li svg{width:12px;height:12px}'
            . '.ais-fxp__btn{display:flex;align-items:center;justify-content:center;min-height:50px;border-radius:14px;font-size:15px;font-weight:700;text-decoration:none;background:#f1f5f9;color:var(--ais-ink,#0f172a);transition:background .2s ease}.ais-fxp__btn:hover{background:#e2e8f0}'
            . '.ais-fxp__card.is-hot .ais-fxp__btn{background:var(--ais-accent,#ea580c);color:#fff}.ais-fxp__card.is-hot .ais-fxp__btn:hover{filter:brightness(.92)}.ais-fxp__btn:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px}'
            . '@media(prefers-reduced-motion:reduce){.ais-fxp__card{transition:none}.ais-fxp__card:hover{transform:none}.ais-fxp__card.is-hot:hover{transform:scale(1.04)}}'
            . '@media(min-width:901px){@supports(grid-template-rows:subgrid){.ais-fxp__card{display:grid;grid-template-rows:subgrid;grid-row:span 6;row-gap:0}.ais-fxp__sub{min-height:0}.ais-fxp__card ul{flex:none}}}'
            . '@media(max-width:900px){.ais-fxp{padding:70px 18px}.ais-fxp__grid{grid-template-columns:1fr;max-width:26rem;margin:0 auto}.ais-fxp__card.is-hot,.ais-fxp__card.is-hot:hover{transform:none}.ais-fxp__sub{min-height:0}}';
        return array( 'html' => $html, 'css' => $css );
    }
}
