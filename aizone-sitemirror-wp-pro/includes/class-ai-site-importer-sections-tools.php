<?php
/**
 * Everyday website tools as sections: progress rings, testimonial stack,
 * contents list that follows the reader, notice bar, price estimator, tag
 * cloud, section dividers, click-to-load video, tabs with a sliding
 * highlight and a rotating announcement bar.
 *
 * Original markup and code. Every section reads correctly with no script;
 * AI_Site_Importer_Tools adds the behaviour and is printed only on pages
 * that use one of them.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Sections_Tools {

    public static function all() {
        return array(
            'progress-rings'    => array( 'name' => 'Progress rings that fill when seen', 'category' => 'Trust', 'description' => 'Round percentage meters (for example 98% happy customers). Show the final value with no script.' ),
            'testimonial-stack' => array( 'name' => 'Reviews as a stack of cards (tap to see the next)', 'category' => 'Trust', 'description' => 'Review cards piled like a deck. Tap the front one to bring up the next. Never moves on its own.' ),
            'toc-spy'           => array( 'name' => 'Long article with a contents list that follows you', 'category' => 'Blog', 'description' => 'A sticky list of sections that highlights the part you are reading and jumps on click.' ),
            'cookie-bar'        => array( 'name' => 'Notice bar with Accept and Decline', 'category' => 'Conversion', 'description' => 'A small bar for privacy or other notices. Remembers the choice on that device.' ),
            'price-estimator'   => array( 'name' => 'Price estimator with sliders', 'category' => 'Conversion', 'description' => 'Visitors move sliders and see an estimated price range, then ask for an exact quote.' ),
            'tag-cloud'         => array( 'name' => 'Service and area tag cloud', 'category' => 'Content', 'description' => 'Many small services or areas as clickable pills. Good for local pages.' ),
            'divider-wave'      => array( 'name' => 'Section divider: wave', 'category' => 'Content', 'description' => 'A soft wave between two sections. Set the two colours to match.' ),
            'divider-curve'     => array( 'name' => 'Section divider: curve', 'category' => 'Content', 'description' => 'A gentle curve between two sections.' ),
            'divider-slant'     => array( 'name' => 'Section divider: slanted edge', 'category' => 'Content', 'description' => 'A diagonal edge between two sections.' ),
            'video-lite'        => array( 'name' => 'Video that loads only when played', 'category' => 'Interactive', 'description' => 'A picture with a play button. The video player loads after the click, so the page stays fast. Paste a YouTube or Vimeo link on it.' ),
            'tabs-slide'        => array( 'name' => 'Tabs with a sliding highlight', 'category' => 'Content', 'description' => 'Tab buttons with a highlight that glides. Keyboard arrows work. All panels show with no script.' ),
            'announcement-rotate' => array( 'name' => 'Announcement bar with changing messages', 'category' => 'Headers', 'description' => 'A thin bar that shows two or three short messages in turn. Can be closed.' ),
        );
    }

    public static function get( $id ) {
        $map = array(
            'progress-rings'      => 'progress_rings',
            'testimonial-stack'   => 'testimonial_stack',
            'toc-spy'             => 'toc_spy',
            'cookie-bar'          => 'cookie_bar',
            'price-estimator'     => 'price_estimator',
            'tag-cloud'           => 'tag_cloud',
            'divider-wave'        => 'divider_wave',
            'divider-curve'       => 'divider_curve',
            'divider-slant'       => 'divider_slant',
            'video-lite'          => 'video_lite',
            'tabs-slide'          => 'tabs_slide',
            'announcement-rotate' => 'announcement_rotate',
        );
        return isset( $map[ $id ] ) ? self::{$map[ $id ]}() : null;
    }

    private static function ic( $n ) {
        return AI_Site_Importer_Sections::ic( $n );
    }

    private static function head( $cls, $eyebrow, $title, $sub, $center = true ) {
        return '<div class="' . $cls . '__head' . ( $center ? ' is-c' : '' ) . '"><span>' . $eyebrow . '</span><h2>' . $title . '</h2>' . ( $sub ? '<p>' . $sub . '</p>' : '' ) . '</div>';
    }

    private static function head_css( $cls ) {
        return '.' . $cls . '__head{max-width:640px;margin:0 0 40px}.' . $cls . '__head.is-c{margin-left:auto;margin-right:auto;text-align:center}'
            . '.' . $cls . '__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.' . $cls . '__head h2{margin:8px 0 10px;font-size:clamp(28px,3.8vw,46px);line-height:1.1;letter-spacing:-.03em}'
            . '.' . $cls . '__head p{margin:0;font-size:17px;line-height:1.6;color:#475569}';
    }

    /* ----------------------------------------------------------------- */

    private static function progress_rings() {
        $rows = array(
            array( 98, 'Happy customers', 'Customers who rated us four or five stars' ),
            array( 85, 'Come back again', 'Customers who booked a second time' ),
            array( 72, 'Finished early', 'Jobs finished before the promised date' ),
            array( 100, 'Written prices', 'Every job starts with a price in writing' ),
        );
        $r = '';
        foreach ( $rows as $row ) {
            $r .= '<div class="ais-rg__i"><div class="ais-rg__r" style="--pf:' . $row[0] . '" data-ais-ring="' . $row[0] . '"><svg viewBox="0 0 96 96" aria-hidden="true"><circle class="t" cx="48" cy="48" r="40"/><circle class="f" cx="48" cy="48" r="40"/></svg><b>' . $row[0] . '%</b></div>'
                . '<h3>' . $row[1] . '</h3><p>' . $row[2] . '</p></div>';
        }
        $html = '<section class="ais-rg" data-ais-section="progress-rings"><div class="ais-rg__in">' . self::head( 'ais-rg', 'In numbers', 'The results our customers notice', 'Simple measures we keep an eye on every month.' ) . '<div class="ais-rg__grid">' . $r . '</div></div></section>';
        $css = '.ais-rg{background:#fff;color:var(--ais-ink,#0f172a);padding:96px 24px}.ais-rg__in{max-width:1080px;margin:0 auto}' . self::head_css( 'ais-rg' )
            . '.ais-rg__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:28px}.ais-rg__i{text-align:center}.ais-rg__i h3{margin:16px 0 4px;font-size:18px;letter-spacing:-.01em}.ais-rg__i p{margin:0;font-size:14.5px;line-height:1.5;color:#64748b}'
            . '.ais-rg__r{--p:var(--pf);position:relative;width:132px;height:132px;margin:0 auto}.ais-rg__r svg{width:100%;height:100%;transform:rotate(-90deg)}.ais-rg__r circle{fill:none;stroke-width:8}'
            . '.ais-rg__r .t{stroke:var(--ais-accent-soft,#fff7ed)}.ais-rg__r .f{stroke:var(--ais-accent,#ea580c);stroke-linecap:round;stroke-dasharray:251.3;stroke-dashoffset:calc((100 - var(--p)) * 2.513px)}'
            . '.ais-rg__r b{position:absolute;inset:0;display:grid;place-items:center;font-size:28px;letter-spacing:-.02em}'
            . '.ais-rg__r.is-arm{--p:0}.ais-rg__r.is-arm .f{transition:none}.ais-rg__r.is-on .f{transition:stroke-dashoffset 1.4s cubic-bezier(.16,1,.3,1)}'
            . '@media(max-width:900px){.ais-rg__grid{grid-template-columns:repeat(2,1fr);gap:40px 20px}}@media(max-width:420px){.ais-rg{padding:64px 18px}.ais-rg__r{width:112px;height:112px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function testimonial_stack() {
        $c = array(
            array( 'Replace this with a real review from one of your customers. Two or three sentences read well here.', 'Customer name', 'Their town' ),
            array( 'Add a second review here, ideally about how clearly you explain things and price your work.', 'Second customer', 'Their town' ),
            array( 'Show a third review here, for example about how your team behaves and how fast you reply.', 'Third customer', 'Their town' ),
            array( 'A review from a returning customer works well as the last card in this stack.', 'Fourth customer', 'Their town' ),
        );
        $cards = '';
        foreach ( $c as $x ) {
            $cards .= '<button type="button" class="ais-st__c"><span class="ais-st__q">&ldquo;</span><span class="ais-st__t">' . $x[0] . '</span><span class="ais-st__a"><strong>' . $x[1] . '</strong> ' . $x[2] . '</span></button>';
        }
        $html = '<section class="ais-st" data-ais-section="testimonial-stack"><div class="ais-st__in">' . self::head( 'ais-st', 'Kind words', 'What customers say about us', 'Tap the front card to read the next one.' )
            . '<div class="ais-st__deck" data-ais-stack>' . $cards . '</div><p class="ais-st__n" aria-live="polite"></p></div></section>';
        $css = '.ais-st{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:96px 24px}.ais-st__in{max-width:640px;margin:0 auto}' . self::head_css( 'ais-st' )
            . '.ais-st__deck{display:grid;gap:16px}.ais-st__c{all:unset;box-sizing:border-box;display:block;width:100%;background:#fff;border-radius:22px;padding:30px 30px 26px;box-shadow:0 18px 40px -26px rgba(15,23,42,.4);cursor:default}'
            . '.ais-st__q{display:block;font:800 54px/.6 Georgia,serif;color:var(--ais-accent,#ea580c);height:26px}.ais-st__t{display:block;font-size:18px;line-height:1.6;color:#334155}.ais-st__a{display:block;margin-top:18px;font-size:14.5px;color:#64748b}.ais-st__a strong{color:var(--ais-ink,#0f172a);margin-right:6px}'
            . '.ais-st__n{margin:14px 0 0;text-align:center;font-size:13.5px;color:#64748b;min-height:20px}'
            . '.ais-st__deck.is-live{gap:0}.ais-st__deck.is-live .ais-st__c{grid-area:1/1;cursor:pointer;transition:transform .45s cubic-bezier(.16,1,.3,1),opacity .35s;transform-origin:50% 100%}'
            . '.ais-st__deck.is-live .ais-st__c:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:4px}'
            . '.ais-st__deck.is-live .ais-st__c:nth-child(1){z-index:3}.ais-st__deck.is-live .ais-st__c:nth-child(2){z-index:2;transform:translateY(14px) scale(.95);opacity:.9;pointer-events:none}'
            . '.ais-st__deck.is-live .ais-st__c:nth-child(3){z-index:1;transform:translateY(28px) scale(.9);opacity:.6;pointer-events:none}.ais-st__deck.is-live .ais-st__c:nth-child(n+4){opacity:0;transform:translateY(28px) scale(.9);pointer-events:none;z-index:0}'
            . '.ais-st__deck.is-live{padding-bottom:30px}.ais-st__deck.is-live .ais-st__c:nth-child(n+2) .ais-st__t,.ais-st__deck.is-live .ais-st__c:nth-child(n+2) .ais-st__a{visibility:hidden}'
            . '@media(prefers-reduced-motion:reduce){.ais-st__deck.is-live .ais-st__c{transition:none}}@media(max-width:560px){.ais-st{padding:64px 18px}.ais-st__c{padding:24px 22px 22px}.ais-st__t{font-size:16.5px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function toc_spy() {
        $secs = array(
            array( 'ais-toc-1', 'Before you start', 'Good results begin with a short, honest conversation. Write down what you want, what you are worried about and when you need it done. A clear brief saves time and money for everyone.' ),
            array( 'ais-toc-2', 'What it costs', 'Prices depend on size, materials and timing. Ask for a written price that lists what is included, so you can compare offers fairly and avoid surprises later.' ),
            array( 'ais-toc-3', 'How the work goes', 'A good team tells you the day it starts, who is coming and how long it will take. You should hear from them if anything changes, not find out when you open the door.' ),
            array( 'ais-toc-4', 'After it is done', 'Walk through the result together and keep every receipt. If something is not right, say so the same day. A fair company will put it right without an argument.' ),
        );
        $li = '';
        $bd = '';
        foreach ( $secs as $s ) {
            $li .= '<li><a href="#' . $s[0] . '">' . $s[1] . '</a></li>';
            $bd .= '<section id="' . $s[0] . '"><h2>' . $s[1] . '</h2><p>' . $s[2] . '</p><p>Take your time with this step. Ask anything that is not clear, and keep a note of the answers so you can come back to them later.</p></section>';
        }
        $html = '<section class="ais-toc" data-ais-section="toc-spy"><div class="ais-toc__in" data-ais-toc><nav class="ais-toc__nav" aria-label="On this page"><p>On this page</p><ol>' . $li . '</ol></nav><article class="ais-toc__body">' . $bd . '</article></div></section>';
        $css = '.ais-toc{background:#fff;color:var(--ais-ink,#0f172a);padding:88px 24px}.ais-toc__in{max-width:1000px;margin:0 auto;display:grid;grid-template-columns:230px 1fr;gap:56px;align-items:start}'
            . '.ais-toc__nav{position:sticky;top:96px}.ais-toc__nav p{margin:0 0 12px;font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:#64748b}'
            . '.ais-toc__nav ol{list-style:none;margin:0;padding:0 0 0 16px;border-left:2px solid #e2e8f0;display:grid;gap:2px}.ais-toc__nav li{position:relative}'
            . '.ais-toc__nav a{display:block;padding:8px 0;color:#64748b;text-decoration:none;font-size:15.5px;line-height:1.4;transition:color .2s}.ais-toc__nav a:hover{color:var(--ais-ink,#0f172a)}'
            . '.ais-toc__nav li.is-on a{color:var(--ais-accent-dark,#c2410c);font-weight:700}.ais-toc__nav li.is-on::before{content:"";position:absolute;left:-18px;top:8px;bottom:8px;width:2px;background:var(--ais-accent,#ea580c)}'
            . '.ais-toc__nav a:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px;border-radius:4px}'
            . '.ais-toc__body section{scroll-margin-top:96px;padding-bottom:36px}.ais-toc__body h2{margin:0 0 12px;font-size:clamp(24px,3vw,32px);letter-spacing:-.02em}.ais-toc__body p{margin:0 0 14px;font-size:17px;line-height:1.75;color:#334155}'
            . '@media(max-width:860px){.ais-toc{padding:56px 18px}.ais-toc__in{grid-template-columns:1fr;gap:28px}.ais-toc__nav{position:static;background:#f8fafc;border-radius:16px;padding:18px}.ais-toc__nav a{min-height:44px;display:flex;align-items:center}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function cookie_bar() {
        $html = '<div class="ais-ck" data-ais-section="cookie-bar" data-ais-cookie role="region" aria-label="Notice"><p>We use only the small files this site needs to work, and to remember choices like this one. <a href="#">Read more</a></p>'
            . '<div class="ais-ck__b"><button type="button" class="ais-ck__y" data-ck="yes">Accept</button><button type="button" class="ais-ck__n" data-ck="no">Decline</button></div></div>';
        $css = '.ais-ck{display:none;position:fixed;left:50%;bottom:16px;z-index:95;width:min(680px,calc(100% - 24px));transform:translateX(-50%);background:var(--ais-ink,#0f172a);color:#e2e8f0;border-radius:18px;padding:16px 18px;box-shadow:0 24px 50px -20px rgba(2,6,23,.6);align-items:center;gap:16px;font-size:14.5px;line-height:1.5}'
            . '.ais-ck[hidden]{display:none!important}.ais-ck.is-show{display:flex;animation:ais-ckin .4s cubic-bezier(.16,1,.3,1)}@keyframes ais-ckin{from{opacity:0;transform:translate(-50%,16px)}}'
            . '.ais-ck p{margin:0;flex:1}.ais-ck a{color:var(--ais-accent-bright,#fb923c);text-decoration:underline;text-underline-offset:3px}.ais-ck__b{display:flex;gap:8px;flex:none}'
            . '.ais-ck button{min-height:44px;padding:0 20px;border:0;border-radius:12px;font:700 14.5px/1 inherit;cursor:pointer}.ais-ck__y{background:var(--ais-accent,#ea580c);color:#fff}.ais-ck__n{background:#334155;color:#fff}'
            . '.ais-ck button:focus-visible,.ais-ck a:focus-visible{outline:3px solid #fff;outline-offset:2px}'
            . '.ais-editing .ais-ck{display:flex;position:static;transform:none;margin:20px auto;animation:none}'
            . '@media(max-width:560px){.ais-ck.is-show,.ais-editing .ais-ck{flex-direction:column;align-items:stretch;text-align:left}.ais-ck__b button{flex:1}}@media(prefers-reduced-motion:reduce){.ais-ck.is-show{animation:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function price_estimator() {
        $html = '<section class="ais-es" data-ais-section="price-estimator"><div class="ais-es__in">' . self::head( 'ais-es', 'Rough price', 'Get an idea of the cost in ten seconds', 'Move the sliders. This is an estimate only. We confirm the exact price in writing.', false )
            . '<div class="ais-es__card" data-ais-calc data-cur="Rs. " data-base="1000" data-spread="10" data-round="100"><div class="ais-es__ctl">'
            . '<label class="ais-es__row"><span class="ais-es__l">Number of rooms</span><output data-calc-v>3</output><input type="range" min="1" max="10" step="1" value="3" data-per="1500" aria-label="Number of rooms"></label>'
            . '<label class="ais-es__row"><span class="ais-es__l">Extra hours</span><output data-calc-v>2</output><input type="range" min="0" max="8" step="1" value="2" data-per="800" aria-label="Extra hours"></label></div>'
            . '<div class="ais-es__res"><span>Estimated price</span><strong data-calc-out>From Rs. 2,500</strong><small>Estimate only. Not a final quote.</small></div>'
            . '<a class="ais-es__btn" href="#contact">Get an exact quote ' . self::ic( 'arrow' ) . '</a></div></div></section>';
        $css = '.ais-es{background:#f8fafc;color:var(--ais-ink,#0f172a);padding:96px 24px}.ais-es__in{max-width:720px;margin:0 auto}' . self::head_css( 'ais-es' )
            . '.ais-es__card{background:#fff;border-radius:24px;padding:34px;box-shadow:0 24px 56px -34px rgba(15,23,42,.35)}.ais-es__ctl{display:none}'
            . '.ais-es__card.is-live .ais-es__ctl,.ais-editing .ais-es__ctl{display:grid;gap:26px;margin-bottom:28px}'
            . '.ais-es__row{display:grid;grid-template-columns:1fr auto;gap:10px 16px;align-items:center;cursor:pointer}.ais-es__l{font-weight:700;font-size:16px}.ais-es__row output{font-weight:800;font-size:18px;color:var(--ais-accent-dark,#c2410c);min-width:2ch;text-align:right}'
            . '.ais-es__row input{grid-column:1/-1;width:100%;height:32px;margin:0;accent-color:var(--ais-accent,#ea580c);cursor:pointer}'
            . '.ais-es__res{background:var(--ais-accent-soft,#fff7ed);border-radius:18px;padding:22px;text-align:center}.ais-es__res span{display:block;font-size:13px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#7c2d12}'
            . '.ais-es__res strong{display:block;margin:6px 0 4px;font-size:clamp(28px,5vw,40px);letter-spacing:-.03em;color:var(--ais-accent-dark,#c2410c)}.ais-es__res small{font-size:13.5px;color:#64748b}'
            . '.ais-es__btn{display:flex;align-items:center;justify-content:center;gap:10px;min-height:54px;margin-top:20px;border-radius:14px;background:var(--ais-ink,#0f172a);color:#fff;font-weight:700;text-decoration:none;transition:background-color .2s}'
            . '.ais-es__btn:hover{background:var(--ais-accent,#ea580c)}.ais-es__btn svg{width:18px;height:18px}.ais-es__btn:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px}'
            . '@media(max-width:560px){.ais-es{padding:64px 18px}.ais-es__card{padding:24px 20px}.ais-es__res strong{font-size:25px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function tag_cloud() {
        $tags = array( 'House cleaning', 'Deep cleaning', 'Painting', 'Plumbing', 'Electrical work', 'Carpentry', 'Gardening', 'Pest control', 'Moving help', 'AC repair', 'Tiling', 'Roof repair', 'Window cleaning', 'Water tank cleaning' );
        $p = '';
        foreach ( $tags as $t ) {
            $p .= '<a href="#contact">' . $t . '</a>';
        }
        $html = '<section class="ais-tg" data-ais-section="tag-cloud"><div class="ais-tg__in">' . self::head( 'ais-tg', 'Everything we do', 'One call for all of these', 'Tap a service to ask about it.' ) . '<div class="ais-tg__cloud">' . $p . '</div></div></section>';
        $css = '.ais-tg{background:#fff;color:var(--ais-ink,#0f172a);padding:88px 24px}.ais-tg__in{max-width:880px;margin:0 auto}' . self::head_css( 'ais-tg' )
            . '.ais-tg__cloud{display:flex;flex-wrap:wrap;gap:10px;justify-content:center}.ais-tg__cloud a{display:inline-flex;align-items:center;min-height:44px;padding:0 20px;border-radius:99px;border:1px solid #e2e8f0;background:#f8fafc;color:#334155;font-weight:600;font-size:15.5px;text-decoration:none;transition:background-color .2s,color .2s,border-color .2s,transform .2s}'
            . '.ais-tg__cloud a:nth-child(4n+1){background:var(--ais-ink,#0f172a);border-color:var(--ais-ink,#0f172a);color:#fff}.ais-tg__cloud a:nth-child(4n+3){background:var(--ais-accent-soft,#fff7ed);border-color:transparent;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-tg__cloud a:hover{background:var(--ais-accent,#ea580c);border-color:var(--ais-accent,#ea580c);color:#fff;transform:translateY(-2px)}.ais-tg__cloud a:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px}'
            . '@media(max-width:560px){.ais-tg{padding:60px 18px}}@media(prefers-reduced-motion:reduce){.ais-tg__cloud a{transition:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function divider( $kind, $path ) {
        $name = 'divider-' . $kind;
        $html = '<div class="ais-dv ais-dv--' . $kind . '" data-ais-section="' . $name . '" style="--dv-top:#fff7ed;--dv-bot:#0f172a" aria-hidden="true"><svg viewBox="0 0 1440 120" preserveAspectRatio="none" focusable="false"><path d="' . $path . '"/></svg></div>';
        $css = '.ais-dv{display:block;line-height:0;background:var(--dv-top,#fff);height:clamp(44px,7vw,110px);margin:0}.ais-dv svg{display:block;width:100%;height:100%}.ais-dv path{fill:var(--dv-bot,#0f172a)}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function divider_wave() {
        return self::divider( 'wave', 'M0 64 C180 8 360 120 540 64 S900 8 1080 64 S1320 112 1440 64 V120 H0Z' );
    }

    private static function divider_curve() {
        return self::divider( 'curve', 'M0 120 V70 Q720 -30 1440 70 V120Z' );
    }

    private static function divider_slant() {
        return self::divider( 'slant', 'M0 120 L1440 20 V120Z' );
    }

    private static function video_lite() {
        $html = '<section class="ais-lv" data-ais-section="video-lite"><div class="ais-lv__in">' . self::head( 'ais-lv', 'Watch', 'See us at work', 'A short film. The player loads only when you press play, so this page stays fast.' )
            . '<div class="ais-lv__box"><a class="ais-lv__a" href="#" data-ais-lite data-title="Play the video" aria-label="Play the video"><img src="' . esc_attr( AI_Site_Importer_Sections::ph( 1280, 720, 'Video picture', '#334155', '#64748b' ) ) . '" alt="" loading="lazy"><span class="ais-lv__p" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg></span><span class="ais-lv__c">Play the film</span></a></div></div></section>';
        $css = '.ais-lv{background:#fff;color:var(--ais-ink,#0f172a);padding:96px 24px}.ais-lv__in{max-width:960px;margin:0 auto}' . self::head_css( 'ais-lv' )
            . '.ais-lv__box{position:relative;aspect-ratio:16/9;border-radius:24px;overflow:hidden;background:#0f172a;box-shadow:0 30px 70px -40px rgba(15,23,42,.6)}'
            . '.ais-lv__a{position:absolute;inset:0;display:block;color:#fff;text-decoration:none}.ais-lv__a img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .6s cubic-bezier(.16,1,.3,1)}'
            . '.ais-lv__a:hover img{transform:scale(1.04)}.ais-lv__p{position:absolute;left:50%;top:50%;width:84px;height:84px;margin:-42px 0 0 -42px;border-radius:50%;background:var(--ais-accent,#ea580c);display:grid;place-items:center;box-shadow:0 14px 34px -10px rgba(0,0,0,.5);transition:transform .25s}'
            . '.ais-lv__p svg{width:34px;height:34px;margin-left:4px}.ais-lv__a:hover .ais-lv__p{transform:scale(1.1)}.ais-lv__c{position:absolute;left:20px;bottom:16px;font-weight:700;font-size:15px;text-shadow:0 1px 8px rgba(0,0,0,.5)}'
            . '.ais-lv__a:focus-visible{outline:4px solid var(--ais-accent,#ea580c);outline-offset:-4px}.ais-lv__box iframe{position:absolute;inset:0;width:100%;height:100%;border:0}'
            . '@media(max-width:560px){.ais-lv{padding:64px 18px}.ais-lv__box{border-radius:16px}.ais-lv__p{width:68px;height:68px;margin:-34px 0 0 -34px}}@media(prefers-reduced-motion:reduce){.ais-lv__a img,.ais-lv__p{transition:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function tabs_slide() {
        $t = array(
            array( 'For homes', 'Family homes and flats', 'Regular care for the place you live in, planned around your week. Tell us the rooms and we will give you a fixed price.' ),
            array( 'For offices', 'Offices and shops', 'Quiet work before or after hours, a named contact and one monthly invoice. Easy to pause or change.' ),
            array( 'One-time jobs', 'Moving, events and repairs', 'A single visit for a single need. Clear scope, clear price, and a date you can rely on.' ),
        );
        $b = '';
        $p = '';
        foreach ( $t as $x ) {
            $b .= '<button type="button" data-tb-t>' . $x[0] . '</button>';
            $p .= '<div class="ais-tb__p"><h3>' . $x[0] . '</h3><p><strong>' . $x[1] . '</strong></p><p>' . $x[2] . '</p></div>';
        }
        $html = '<section class="ais-tb" data-ais-section="tabs-slide"><div class="ais-tb__in">' . self::head( 'ais-tb', 'Who it is for', 'Pick what fits you', '' ) . '<div class="ais-tb__set" data-ais-tabset><div class="ais-tb__list"><i aria-hidden="true"></i>' . $b . '</div><div class="ais-tb__panels">' . $p . '</div></div></div></section>';
        $css = '.ais-tb{background:#fff;color:var(--ais-ink,#0f172a);padding:96px 24px}.ais-tb__in{max-width:760px;margin:0 auto}' . self::head_css( 'ais-tb' )
            . '.ais-tb__list{display:none}.ais-tb__p{background:#f8fafc;border-radius:20px;padding:26px 28px;margin-bottom:14px}.ais-tb__p h3{margin:0 0 8px;font-size:20px}.ais-tb__p p{margin:0 0 10px;font-size:17px;line-height:1.65;color:#475569}.ais-tb__p p:last-child{margin:0}.ais-tb__p strong{color:var(--ais-ink,#0f172a)}'
            . '.ais-tb__set.is-live .ais-tb__list{display:flex;position:relative;gap:0;background:#f1f5f9;border-radius:16px;padding:5px;margin:0 auto 22px;width:fit-content;max-width:100%;overflow-x:auto;scrollbar-width:none}'
            . '.ais-tb__set.is-live .ais-tb__list::-webkit-scrollbar{display:none}.ais-tb__list i{position:absolute;top:5px;bottom:5px;left:0;width:var(--w,0);transform:translateX(var(--x,0));border-radius:12px;background:var(--ais-accent,#ea580c);box-shadow:0 8px 18px -8px rgba(var(--ais-accent-rgb,234,88,12),.7)}.ais-tb__list.is-set i{transition:transform .4s cubic-bezier(.16,1,.3,1),width .4s cubic-bezier(.16,1,.3,1)}'
            . '.ais-tb__list button{position:relative;z-index:1;min-height:46px;padding:0 22px;border:0;border-radius:12px;background:transparent;color:#475569;font:700 15.5px/1 inherit;cursor:pointer;white-space:nowrap;transition:color .25s}'
            . '.ais-tb__list button[aria-selected="true"]{color:#fff}.ais-tb__list button:focus-visible{outline:3px solid var(--ais-ink,#0f172a);outline-offset:2px}'
            . '.ais-tb__set.is-live .ais-tb__p{margin:0;animation:ais-tbin .4s ease}.ais-tb__set.is-live .ais-tb__p h3{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}@keyframes ais-tbin{from{opacity:0;transform:translateY(8px)}}'
            . '@media(prefers-reduced-motion:reduce){.ais-tb__list i,.ais-tb__set.is-live .ais-tb__p{transition:none;animation:none}}@media(max-width:560px){.ais-tb{padding:64px 18px}.ais-tb__list button{padding:0 16px}.ais-tb__p{padding:22px 20px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function announcement_rotate() {
        $html = '<div class="ais-an" data-ais-section="announcement-rotate" data-ais-dismiss data-ais-rotate role="region" aria-label="Announcements">'
            . '<p>Free first visit when you book this week. <a href="#contact">Book now</a></p>'
            . '<p>Open six days a week, 9am to 7pm. <a href="#contact">See hours</a></p>'
            . '<p>New branch now open. <a href="#contact">Find us</a></p>'
            . '<button type="button" class="ais-an__x" data-ais-dismiss-btn aria-label="Close this message">&times;</button></div>';
        $css = '.ais-an{position:relative;background:var(--ais-ink,#0f172a);color:#fff;text-align:center;padding:0 52px;font-size:14.5px;line-height:1.4}.ais-an p{margin:0;padding:11px 0}.ais-an p+p{display:none}'
            . '.ais-an[hidden]{display:none}.ais-an.is-live{display:grid;min-height:44px}.ais-an.is-live p{grid-area:1/1;display:flex!important;align-items:center;justify-content:center;opacity:0;visibility:hidden;transition:opacity .45s,visibility .45s}.ais-an.is-live p.is-on{opacity:1;visibility:visible}'
            . '.ais-an a{display:inline-flex;align-items:center;min-height:24px;color:var(--ais-accent-bright,#fb923c);font-weight:600;margin-left:8px;text-decoration:underline;text-underline-offset:3px;white-space:nowrap}.ais-an a:focus-visible{outline:2px solid #fff;outline-offset:2px}'
            . '.ais-an__x{position:absolute;right:6px;top:50%;transform:translateY(-50%);width:44px;height:44px;border:0;border-radius:50%;background:transparent;color:#fff;font-size:24px;line-height:1;cursor:pointer}.ais-an__x:hover{background:rgba(255,255,255,.14)}.ais-an__x:focus-visible{outline:2px solid #fff}'
            . '.ais-editing .ais-an p+p{display:block;border-top:1px dashed rgba(255,255,255,.3)}@media(max-width:560px){.ais-an{font-size:13.5px;padding:0 50px 0 14px;text-align:left}.ais-an.is-live p{justify-content:flex-start}.ais-an a{display:inline-flex;align-items:center;min-height:44px}}@media(max-width:1024px){.ais-an a{display:inline-flex;align-items:center;min-height:44px}}'
            . '@media(prefers-reduced-motion:reduce){.ais-an.is-live p{transition:none}}';
        return array( 'html' => $html, 'css' => $css );
    }
}
