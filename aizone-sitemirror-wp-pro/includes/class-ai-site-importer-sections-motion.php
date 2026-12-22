<?php
/**
 * Motion sections (15.0.0): full-screen scroll scenes, a full-bleed hero,
 * pinned storytelling, sideways gallery, marquee, counters, zigzag rows and a
 * paragraph that lights up as you read. They use the motion layer in
 * class-ai-site-importer-motion.php and the site colours (--ais-accent,
 * --ais-ink), with the original colour as the fallback.
 *
 * Every section works without JavaScript and with "reduce motion" on: the
 * content is simply stacked in normal flow.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Sections_Motion {

    public static function all() {
        return array(
            'hero-scene'     => array( 'name' => 'Hero: full-screen scroll scene', 'category' => 'Motion', 'description' => 'Full-screen hero that stays pinned while you scroll: the photo zooms and three statements take turns.' ),
            'hero-full'      => array( 'name' => 'Hero: full-bleed with parallax', 'category' => 'Motion', 'description' => 'Screen-high hero with a slow parallax photo, a headline that rises word by word and a scroll cue.' ),
            'scroll-story'   => array( 'name' => 'Pinned story: steps that swap', 'category' => 'Motion', 'description' => 'Four steps shown one at a time while the page stays pinned, each with its own picture.' ),
            'hscroll-gallery' => array( 'name' => 'Sideways gallery (scroll to slide)', 'category' => 'Motion', 'description' => 'A row of cards that slides sideways as you scroll down the page.' ),
            'marquee'        => array( 'name' => 'Scrolling word band', 'category' => 'Motion', 'description' => 'Large words that run across the page on their own. Pauses on hover.' ),
            'counters'       => array( 'name' => 'Counting numbers', 'category' => 'Motion', 'description' => 'Four big numbers that count up when they come into view.' ),
            'reveal-rows'    => array( 'name' => 'Zigzag rows with reveal', 'category' => 'Motion', 'description' => 'Three picture-and-text rows that slide in from alternate sides.' ),
            'hero-slider'    => array( 'name' => 'Hero slider (fade, auto-play)', 'category' => 'Motion', 'description' => 'Three full slides that fade into each other with arrows, dots, swipe and auto-play. Pauses on hover.' ),
            'cards-slider'   => array( 'name' => 'Card slider (swipe and arrows)', 'category' => 'Motion', 'description' => 'A row of cards you can swipe or step through with arrows and dots. Good for services, rooms, products or tours.' ),
            'testimonial-carousel' => array( 'name' => 'Review carousel', 'category' => 'Motion', 'description' => 'Customer quotes that fade one after another, with arrows and dots.' ),
            'tabs-showcase'  => array( 'name' => 'Tabs with picture and text', 'category' => 'Motion', 'description' => 'Three tabs; each shows its own picture, text and checklist. Works with the keyboard.' ),
            'gallery-lightbox' => array( 'name' => 'Photo grid with full-screen viewer', 'category' => 'Motion', 'description' => 'Mixed-size photo grid. Click a photo to view it large and step through with arrows or the keyboard.' ),
            'before-after'   => array( 'name' => 'Before and after slider', 'category' => 'Motion', 'description' => 'Drag the handle to compare two photos. Works with touch and the keyboard.' ),
            'video-modal'    => array( 'name' => 'Video with play button (opens a pop-up player)', 'category' => 'Motion', 'description' => 'A picture with a play button. Put your YouTube, Vimeo or .mp4 link on the button and it plays in a pop-up.' ),
            'announcement-bar' => array( 'name' => 'Announcement bar (can be closed)', 'category' => 'Headers', 'description' => 'A thin bar at the top for offers or news. Visitors can close it and it stays closed for the visit.' ),
            'floating-contact' => array( 'name' => 'Floating call and WhatsApp buttons', 'category' => 'Conversion', 'description' => 'Two round buttons that stay at the bottom left of the screen: call and WhatsApp.' ),
            'big-statement'  => array( 'name' => 'Statement that lights up as you read', 'category' => 'Motion', 'description' => 'One large paragraph whose words light up one by one while scrolling.' ),
        );
    }

    public static function get( $id ) {
        $map = array(
            'hero-scene'      => 'hero_scene',
            'hero-full'       => 'hero_full',
            'scroll-story'    => 'scroll_story',
            'hscroll-gallery' => 'hscroll_gallery',
            'marquee'         => 'marquee',
            'counters'        => 'counters',
            'reveal-rows'     => 'reveal_rows',
            'big-statement'   => 'big_statement',
            'hero-slider'     => 'hero_slider',
            'cards-slider'    => 'cards_slider',
            'testimonial-carousel' => 'testimonial_carousel',
            'tabs-showcase'   => 'tabs_showcase',
            'gallery-lightbox' => 'gallery_lightbox',
            'before-after'    => 'before_after',
            'video-modal'     => 'video_modal',
            'announcement-bar' => 'announcement_bar',
            'floating-contact' => 'floating_contact',
        );
        return isset( $map[ $id ] ) ? self::{$map[ $id ]}() : null;
    }

    private static function ph( $w, $h, $label, $a, $b ) {
        return esc_attr( AI_Site_Importer_Sections::ph( $w, $h, $label, $a, $b ) );
    }

    private static function ic( $n ) {
        return AI_Site_Importer_Sections::ic( $n );
    }

    /* -------------------------------------------------------------- */

    private static function hero_scene() {
        $img  = self::ph( 1800, 1100, '', '5b6b86', '1f2a44' );
        $html = '<section class="ais-s-hscene" data-ais-section="hero-scene" data-ais-scene>'
            . '<div class="ais-scene__stage ais-s-hscene__stage">'
            . '<div class="ais-s-hscene__bg"><img src="' . $img . '" alt=""></div><div class="ais-s-hscene__shade"></div>'
            . '<div class="ais-s-hscene__line"><i></i></div>'
            . '<div class="ais-s-hscene__step" data-ais-step>'
            . '<span class="ais-s-hscene__pill">Now welcoming new customers</span>'
            . '<h1 data-ais-split>Good work for people who want it done right</h1>'
            . '<p>Friendly, reliable service from a team that treats every customer like a neighbour. Get in touch today and see the difference.</p>'
            . '<div class="ais-s-hscene__ctas"><a class="ais-s-hscene__btn" href="#">Get in touch</a><a class="ais-s-hscene__btn ais-s-hscene__btn--ghost" href="#">Our services</a></div>'
            . '<span class="ais-s-hscene__cue">Scroll</span>'
            . '</div>'
            . '<div class="ais-s-hscene__step" data-ais-step><span class="ais-s-hscene__no">01</span><h2>Honest advice</h2><p>We tell you what you need and what you do not.</p></div>'
            . '<div class="ais-s-hscene__step" data-ais-step><span class="ais-s-hscene__no">02</span><h2>Careful work</h2><p>Every detail checked before we call it done.</p></div>'
            . '<div class="ais-s-hscene__step" data-ais-step><span class="ais-s-hscene__no">03</span><h2>Friendly people</h2><p>The same familiar faces, every single time.</p><a class="ais-s-hscene__btn" href="#">Get in touch</a></div>'
            . '</div></section>';
        $css = '.ais-s-hscene{--ais-scene:340vh;--ais-scene-m:260vh;color:#fff;background:var(--ais-ink,#0f172a)}'
            . '.ais-s-hscene__stage{min-height:calc(100vh - var(--ais-hh,0px));display:flex;flex-direction:column;justify-content:center;background:var(--ais-ink,#0f172a)}'
            . '.ais-s-hscene__bg,.ais-s-hscene__shade{position:absolute;inset:0}.ais-s-hscene__bg{overflow:hidden}'
            . '.ais-s-hscene__bg img{width:100%;height:100%;object-fit:cover;display:block;transform:scale(calc(1 + var(--ais-p,0)*.32));transform-origin:60% 50%;will-change:transform}'
            . '.ais-s-hscene__shade{background:linear-gradient(95deg,rgba(var(--ais-ink-rgb,15,23,42),calc(.82 + var(--ais-p,0)*.12)) 0%,rgba(var(--ais-ink-rgb,15,23,42),calc(.42 + var(--ais-p,0)*.35)) 65%,rgba(var(--ais-ink-rgb,15,23,42),.25) 100%)}'
            . '.ais-s-hscene__step{position:relative;z-index:2;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;gap:18px;padding:96px max(24px,calc((100% - 1200px)/2)) 96px;max-width:100%}'
            . '.ais-s-hscene__step>*{max-width:720px}'
            . '.ais-s-hscene__pill{display:inline-block;font-size:12.5px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;padding:8px 14px;border:1px solid rgba(255,255,255,.35);border-radius:999px}'
            . '.ais-s-hscene h1{margin:0;font-size:clamp(40px,7.2vw,96px);line-height:1.02;letter-spacing:-.03em;font-weight:800}'
            . '.ais-s-hscene h2{margin:0;font-size:clamp(44px,8vw,120px);line-height:1;letter-spacing:-.035em;font-weight:800}'
            . '.ais-s-hscene p{margin:0;font-size:clamp(16px,1.7vw,21px);line-height:1.6;color:rgba(255,255,255,.86);max-width:560px}'
            . '.ais-s-hscene__no{font-size:15px;font-weight:700;letter-spacing:.2em;color:var(--ais-accent-bright,#fb923c)}'
            . '.ais-s-hscene__ctas{display:flex;flex-wrap:wrap;gap:12px;margin-top:6px}'
            . '.ais-s-hscene__btn{display:inline-flex;align-items:center;padding:15px 28px;border-radius:999px;background:var(--ais-accent,#ea580c);color:#fff;font-weight:700;text-decoration:none;transition:transform .25s ease,background-color .25s ease}'
            . '.ais-s-hscene__btn:hover{transform:translateY(-3px);background:var(--ais-accent-dark,#c2410c)}'
            . '.ais-s-hscene__btn--ghost{background:transparent;border:1.5px solid rgba(255,255,255,.55)}.ais-s-hscene__btn--ghost:hover{background:rgba(255,255,255,.12)}'
            . '.ais-s-hscene__cue{margin-top:22px;font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:rgba(255,255,255,.7);display:flex;align-items:center;gap:12px}'
            . '.ais-s-hscene__cue:after{content:"";width:1px;height:42px;background:linear-gradient(#fff,transparent);animation:ais-cue 1.8s ease-in-out infinite}'
            . '@keyframes ais-cue{0%{transform:scaleY(0);transform-origin:top}50%{transform:scaleY(1);transform-origin:top}51%{transform-origin:bottom}100%{transform:scaleY(0);transform-origin:bottom}}'
            . '.ais-s-hscene__line{position:absolute;z-index:3;right:clamp(14px,3vw,40px);top:20%;bottom:20%;width:2px;background:rgba(255,255,255,.2)}'
            . '.ais-s-hscene__line i{display:block;width:100%;height:100%;background:var(--ais-accent-bright,#fb923c);transform-origin:top;transform:scaleY(var(--ais-p,0))}'
            . '.ais-js .ais-s-hscene__step{position:absolute;inset:0}'
            . '@media(max-width:760px){.ais-s-hscene__step{padding:90px 22px 80px;gap:14px}.ais-s-hscene__line{display:none}.ais-s-hscene__btn{padding:14px 22px}}'
            . '@media(prefers-reduced-motion:reduce){.ais-s-hscene__bg img{transform:none}.ais-s-hscene__cue:after{animation:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function hero_full() {
        $img  = self::ph( 1800, 1200, '', '6b5b4a', '2a2118' );
        $html = '<section class="ais-s-hfull" data-ais-section="hero-full">'
            . '<div class="ais-s-hfull__bg"><img src="' . $img . '" alt="" data-ais-parallax="0.12"></div><div class="ais-s-hfull__shade"></div>'
            . '<div class="ais-s-hfull__inner">'
            . '<span class="ais-s-hfull__pill">Now welcoming new customers</span>'
            . '<h1 data-ais-split>Good work for people who want it done right</h1>'
            . '<p>Friendly, reliable service from a team that treats every customer like a neighbour. Get in touch today and see the difference.</p>'
            . '<div class="ais-s-hfull__ctas"><a class="ais-s-hfull__btn" href="#">Get in touch<span>' . self::ic( 'arrow' ) . '</span></a><a class="ais-s-hfull__link" href="#">Our services</a></div>'
            . '</div>'
            . '<div class="ais-s-hfull__facts"><div><strong>10+</strong><span>years of experience</span></div><div><strong>4.9</strong><span>average rating</span></div></div>'
            . '<span class="ais-s-hfull__cue" aria-hidden="true"></span>'
            . '</section>';
        $css = '.ais-s-hfull{position:relative;min-height:calc(100vh - var(--ais-hh,0px));min-height:calc(100svh - var(--ais-hh,0px));display:flex;align-items:flex-end;color:#fff;overflow:hidden;background:var(--ais-ink,#0f172a)}'
            . '.ais-s-hfull__bg{position:absolute;inset:-10% 0;}.ais-s-hfull__bg img{width:100%;height:100%;object-fit:cover;display:block;will-change:transform}'
            . '.ais-s-hfull__shade{position:absolute;inset:0;background:linear-gradient(180deg,rgba(var(--ais-ink-rgb,15,23,42),.35) 0%,rgba(var(--ais-ink-rgb,15,23,42),.15) 35%,rgba(var(--ais-ink-rgb,15,23,42),.88) 100%)}'
            . '.ais-s-hfull__inner{position:relative;z-index:2;width:100%;max-width:1200px;margin:0 auto;padding:140px 24px 96px;display:flex;flex-direction:column;align-items:flex-start;gap:20px}'
            . '.ais-s-hfull__pill{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-bright,#fb923c)}'
            . '.ais-s-hfull h1{margin:0;max-width:15ch;font-size:clamp(44px,7.6vw,112px);line-height:.98;letter-spacing:-.04em;font-weight:800}'
            . '.ais-s-hfull p{margin:0;max-width:540px;font-size:clamp(16px,1.6vw,20px);line-height:1.6;color:rgba(255,255,255,.88)}'
            . '.ais-s-hfull__ctas{display:flex;flex-wrap:wrap;align-items:center;gap:22px;margin-top:8px}'
            . '.ais-s-hfull__btn{display:inline-flex;align-items:center;gap:12px;padding:16px 26px;border-radius:999px;background:#fff;color:var(--ais-ink,#0f172a);font-weight:700;text-decoration:none;transition:gap .25s ease,background-color .25s ease,color .25s ease}'
            . '.ais-s-hfull__btn span{display:inline-grid;place-items:center;width:22px;height:22px}.ais-s-hfull__btn svg{width:100%;height:100%}'
            . '.ais-s-hfull__btn:hover{gap:18px;background:var(--ais-accent,#ea580c);color:#fff}'
            . '.ais-s-hfull__link{color:#fff;font-weight:600;text-decoration:none;border-bottom:1.5px solid rgba(255,255,255,.5);padding-bottom:3px}'
            . '.ais-s-hfull__facts{position:absolute;z-index:2;right:max(24px,calc((100% - 1200px)/2));bottom:96px;display:flex;gap:40px;text-align:right}'
            . '.ais-s-hfull__facts strong{display:block;font-size:44px;line-height:1;letter-spacing:-.03em}.ais-s-hfull__facts span{font-size:13px;color:rgba(255,255,255,.75)}'
            . '.ais-s-hfull__cue{position:absolute;z-index:2;left:50%;bottom:26px;width:22px;height:36px;margin-left:-11px;border:1.5px solid rgba(255,255,255,.6);border-radius:12px}'
            . '.ais-s-hfull__cue:after{content:"";position:absolute;left:50%;top:7px;width:3px;height:7px;margin-left:-1.5px;border-radius:2px;background:#fff;animation:ais-wheel 1.6s ease-in-out infinite}'
            . '@keyframes ais-wheel{0%{opacity:0;transform:translateY(0)}30%{opacity:1}100%{opacity:0;transform:translateY(12px)}}'
            . '@media(max-width:960px){.ais-s-hfull__facts{display:none}.ais-s-hfull__inner{padding:120px 24px 90px}}'
            . '@media(max-width:560px){.ais-s-hfull__inner{padding:110px 20px 84px;gap:16px}.ais-s-hfull__ctas{gap:16px}}'
            . '@media(prefers-reduced-motion:reduce){.ais-s-hfull__cue:after{animation:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function scroll_story() {
        $steps = array(
            array( '01', 'Tell us about your project', 'A short call or a quick form. We learn what you need.', 'dbe4f0', 'b9c9e2' ),
            array( '02', 'We plan the work', 'You get a clear plan and price, and we adjust it together.', 'e4dbf0', 'c6b9e2' ),
            array( '03', 'You review everything', 'See the result, ask for changes and approve it.', 'dbf0e6', 'b9e2cc' ),
            array( '04', 'We finish and follow up', 'We hand over, check back and help with anything that comes up.', 'f0e6db', 'e2ccb9' ),
        );
        $html = '<section class="ais-s-story" data-ais-section="scroll-story" data-ais-scene>'
            . '<div class="ais-scene__stage ais-s-story__stage">'
            . '<div class="ais-s-story__head"><span>How it works</span><h2>From first call to finished job in four steps</h2></div>'
            . '<div class="ais-s-story__track"><i></i></div>';
        foreach ( $steps as $s ) {
            $html .= '<div class="ais-s-story__step" data-ais-step><div class="ais-s-story__copy"><span class="ais-s-story__no">' . $s[0] . '</span>'
                . '<h3>' . $s[1] . '</h3><p>' . $s[2] . '</p></div>'
                . '<div class="ais-s-story__vis"><img src="' . self::ph( 900, 700, 'Your photo', $s[3], $s[4] ) . '" alt=""></div></div>';
        }
        $html .= '</div></section>';
        $css = '.ais-s-story{--ais-scene:380vh;--ais-scene-m:300vh;background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a)}'
            . '.ais-s-story__stage{min-height:calc(100vh - var(--ais-hh,0px));display:flex;flex-direction:column;gap:30px;padding:72px max(24px,calc((100% - 1200px)/2)) 40px}'
            . '.ais-s-story__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-s-story__head h2{margin:10px 0 0;font-size:clamp(28px,3.6vw,46px);line-height:1.1;letter-spacing:-.025em;max-width:16ch}'
            . '.ais-s-story__track{position:absolute;left:0;right:0;top:0;height:5px;background:rgba(var(--ais-ink-rgb,15,23,42),.08)}'
            . '.ais-s-story__track i{display:block;height:100%;background:var(--ais-accent,#ea580c);transform-origin:0 50%;transform:scaleX(var(--ais-p,0))}'
            . '.ais-s-story__step{display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:center;padding:0 max(24px,calc((100% - 1200px)/2))}'
            . '.ais-js .ais-s-story__step{position:absolute;inset:0;padding-top:200px;padding-bottom:40px}'
            . '.ais-s-story__no{display:block;font-size:clamp(70px,11vw,160px);font-weight:800;line-height:.9;letter-spacing:-.05em;color:var(--ais-accent,#ea580c);opacity:.95}'
            . '.ais-s-story__copy h3{margin:14px 0 10px;font-size:clamp(26px,3.2vw,42px);line-height:1.1;letter-spacing:-.02em}'
            . '.ais-s-story__copy p{margin:0;font-size:clamp(16px,1.5vw,19px);line-height:1.65;max-width:460px;color:rgba(var(--ais-ink-rgb,15,23,42),.74)}'
            . '.ais-s-story__vis{border-radius:28px;overflow:hidden;box-shadow:0 30px 70px rgba(var(--ais-ink-rgb,15,23,42),.18);aspect-ratio:9/7;max-height:52vh}'
            . '.ais-s-story__vis img{width:100%;height:100%;object-fit:cover;display:block}'
            . '@media(max-width:900px){.ais-s-story__step{grid-template-columns:1fr;gap:22px;padding:0 22px}.ais-js .ais-s-story__step{padding-top:196px;align-content:start}.ais-s-story__vis{order:-1;max-height:30vh;border-radius:20px}.ais-s-story__no{font-size:64px}.ais-s-story__stage{padding:56px 22px 28px}}'
            . '@media(max-width:560px){.ais-js .ais-s-story__step{padding-top:176px}.ais-s-story__vis{max-height:26vh}}'
            . '@media(prefers-reduced-motion:reduce){.ais-s-story__step{padding:30px max(24px,calc((100% - 1200px)/2))}.ais-s-story__track{display:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function hscroll_gallery() {
        $cards = array(
            array( 'Featured', 'dbe4f0', 'b9c9e2' ), array( 'Highlight', 'f0dbe4', 'e2b9c9' ), array( 'Latest', 'dbf0e6', 'b9e2cc' ),
            array( 'Popular', 'f0e6db', 'e2ccb9' ), array( 'Classic', 'e4dbf0', 'c6b9e2' ), array( 'Special', 'dbeaf0', 'b9d6e2' ),
        );
        $html = '<section class="ais-s-hgal" data-ais-section="hscroll-gallery" data-ais-hscroll>'
            . '<div class="ais-h__stage ais-s-hgal__stage"><div class="ais-s-hgal__head"><span>Our work</span><h2>A closer look</h2><p>Keep scrolling and the gallery slides across.</p></div>'
            . '<div class="ais-h__track ais-s-hgal__track">';
        foreach ( $cards as $i => $c ) {
            $html .= '<figure class="ais-s-hgal__card"><img src="' . self::ph( 760, 940, 'Your photo', $c[1], $c[2] ) . '" alt=""><figcaption><b>0' . ( $i + 1 ) . '</b>' . $c[0] . '</figcaption></figure>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-s-hgal{--ais-scene:360vh;--ais-scene-m:300vh;background:var(--ais-ink,#0f172a);color:#fff}'
            . '.ais-s-hgal__stage{display:flex;flex-direction:column;justify-content:center;gap:30px;padding:40px 0;min-height:calc(100vh - var(--ais-hh,0px))}'
            . '.ais-s-hgal__head{padding:0 max(24px,calc((100% - 1200px)/2))}.ais-s-hgal__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-bright,#fb923c)}'
            . '.ais-s-hgal__head h2{margin:8px 0 6px;font-size:clamp(32px,5vw,64px);line-height:1;letter-spacing:-.03em}.ais-s-hgal__head p{margin:0;color:rgba(255,255,255,.7)}'
            . '.ais-s-hgal__track{display:flex;gap:28px;padding:0 max(24px,6vw);overflow-x:auto;scroll-snap-type:x mandatory}.ais-js .ais-s-hgal__track{overflow:visible;scroll-snap-type:none}'
            . '.ais-s-hgal__card{flex:0 0 clamp(250px,26vw,380px);margin:0;position:relative;border-radius:24px;overflow:hidden;scroll-snap-align:start;aspect-ratio:4/5;background:#1e293b}'
            . '.ais-s-hgal__card:nth-child(even){margin-top:44px}.ais-s-hgal__card img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .9s cubic-bezier(.16,1,.3,1)}.ais-s-hgal__card:hover img{transform:scale(1.07)}'
            . '.ais-s-hgal__card figcaption{position:absolute;left:0;right:0;bottom:0;padding:60px 22px 20px;background:linear-gradient(transparent,rgba(var(--ais-ink-rgb,15,23,42),.85));font-weight:700;font-size:19px;display:flex;gap:12px;align-items:baseline}'
            . '.ais-s-hgal__card figcaption b{font-size:13px;color:var(--ais-accent-bright,#fb923c);letter-spacing:.1em}'
            . '@media(max-width:760px){.ais-s-hgal__card{flex-basis:72vw;border-radius:18px}.ais-s-hgal__card:nth-child(even){margin-top:28px}.ais-s-hgal__stage{gap:22px;padding:48px 0}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function marquee() {
        $words = array( 'Quality', 'Care', 'Trust', 'Experience', 'Service' );
        $inner = '';
        foreach ( $words as $w ) {
            $inner .= '<span>' . $w . '</span><i aria-hidden="true">&#10022;</i>';
        }
        $html = '<section class="ais-s-marq" data-ais-section="marquee" aria-label="What we stand for"><div data-ais-marquee>' . $inner . '</div></section>';
        $css  = '.ais-s-marq{background:var(--ais-accent,#ea580c);color:#fff;padding:22px 0;overflow:hidden}'
            . '.ais-s-marq [data-ais-marquee]{display:flex;align-items:center;gap:36px;font-size:clamp(28px,4.6vw,60px);font-weight:800;letter-spacing:-.03em;text-transform:uppercase;line-height:1.1}'
            . '.ais-s-marq .ais-m__run{gap:36px;align-items:center;padding-right:36px}.ais-s-marq .ais-m__run>*{flex:none}'
            . '.ais-s-marq i{font-style:normal;font-size:.5em;opacity:.7}'
            . '@media(max-width:760px){.ais-s-marq{padding:16px 0}.ais-s-marq [data-ais-marquee],.ais-s-marq .ais-m__run{gap:22px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function counters() {
        $items = array(
            array( 10, '+', 'years of experience' ), array( 1200, '+', 'happy customers' ), array( 4.9, '', 'average rating' ), array( 24, 'h', 'reply time' ),
        );
        $html = '<section class="ais-s-count" data-ais-section="counters"><div class="ais-s-count__inner" data-ais-stagger="fade-up">';
        foreach ( $items as $it ) {
            $html .= '<div class="ais-s-count__item"><strong data-ais-count="' . $it[0] . '"' . ( $it[1] ? ' data-ais-suffix="' . $it[1] . '"' : '' ) . '>' . $it[0] . $it[1] . '</strong><span>' . $it[2] . '</span></div>';
        }
        $html .= '</div></section>';
        $css = '.ais-s-count{background:var(--ais-ink,#0f172a);color:#fff;padding:84px 24px}'
            . '.ais-s-count__inner{max-width:1200px;margin:0 auto;display:grid;grid-template-columns:repeat(4,1fr);gap:0}'
            . '.ais-s-count__item{padding:8px 28px;border-left:1px solid rgba(255,255,255,.16)}.ais-s-count__item:first-child{border-left:0;padding-left:0}'
            . '.ais-s-count__item strong{display:block;font-size:clamp(46px,6.2vw,88px);line-height:1;letter-spacing:-.04em;color:var(--ais-accent-bright,#fb923c);font-variant-numeric:tabular-nums}'
            . '.ais-s-count__item span{display:block;margin-top:10px;font-size:15px;color:rgba(255,255,255,.7)}'
            . '@media(max-width:900px){.ais-s-count{padding:64px 22px}.ais-s-count__inner{grid-template-columns:repeat(2,1fr);gap:34px 0}.ais-s-count__item:nth-child(3){border-left:0;padding-left:0}}'
            . '@media(max-width:420px){.ais-s-count__item{padding:4px 14px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function reveal_rows() {
        $rows = array(
            array( 'Experienced team', 'Qualified people who have done this many times and take pride in doing it well.', 'dbe4f0', 'b9c9e2' ),
            array( 'Clear prices', 'You know what it costs before we start. No surprises and nothing hidden.', 'f0e6db', 'e2ccb9' ),
            array( 'Quick response', 'Send us a message and we reply the same working day.', 'dbf0e6', 'b9e2cc' ),
        );
        $html = '<section class="ais-s-rows" data-ais-section="reveal-rows"><div class="ais-s-rows__inner">';
        foreach ( $rows as $i => $r ) {
            $odd   = $i % 2;
            $html .= '<div class="ais-s-rows__row' . ( $odd ? ' is-flip' : '' ) . '">'
                . '<div class="ais-s-rows__img" data-ais-animate="' . ( $odd ? 'slide-left' : 'slide-right' ) . '"><img src="' . self::ph( 1000, 760, 'Your photo', $r[2], $r[3] ) . '" alt="" data-ais-parallax="0.05"></div>'
                . '<div class="ais-s-rows__copy" data-ais-animate="' . ( $odd ? 'slide-right' : 'slide-left' ) . '" data-ais-delay="150"><span>0' . ( $i + 1 ) . '</span><h3>' . $r[0] . '</h3><p>' . $r[1] . '</p>'
                . '<a href="#">Learn more ' . self::ic( 'arrow' ) . '</a></div></div>';
        }
        $html .= '</div></section>';
        $css = '.ais-s-rows{padding:110px 24px;background:#fff;color:var(--ais-ink,#0f172a)}'
            . '.ais-s-rows__inner{max-width:1200px;margin:0 auto;display:flex;flex-direction:column;gap:110px}'
            . '.ais-s-rows__row{display:grid;grid-template-columns:1.1fr .9fr;gap:72px;align-items:center}.ais-s-rows__row.is-flip{grid-template-columns:.9fr 1.1fr}.ais-s-rows__row.is-flip .ais-s-rows__img{order:2}'
            . '.ais-s-rows__img{border-radius:28px;overflow:hidden;aspect-ratio:4/3;box-shadow:0 30px 70px rgba(var(--ais-ink-rgb,15,23,42),.14)}'
            . '.ais-s-rows__img img{width:100%;height:112%;object-fit:cover;display:block}'
            . '.ais-s-rows__copy span{font-size:14px;font-weight:700;letter-spacing:.18em;color:var(--ais-accent,#ea580c)}'
            . '.ais-s-rows__copy h3{margin:12px 0 14px;font-size:clamp(30px,4vw,54px);line-height:1.05;letter-spacing:-.03em}'
            . '.ais-s-rows__copy p{margin:0 0 22px;font-size:clamp(16px,1.5vw,19px);line-height:1.7;color:rgba(var(--ais-ink-rgb,15,23,42),.72);max-width:440px}'
            . '.ais-s-rows__copy a{display:inline-flex;align-items:center;gap:10px;font-weight:700;color:var(--ais-ink,#0f172a);text-decoration:none;border-bottom:2px solid var(--ais-accent,#ea580c);padding-bottom:3px;transition:gap .25s ease}'
            . '.ais-s-rows__copy a:hover{gap:16px}.ais-s-rows__copy a svg{width:18px;height:18px}'
            . '@media(max-width:900px){.ais-s-rows{padding:72px 22px}.ais-s-rows__inner{gap:64px}.ais-s-rows__row,.ais-s-rows__row.is-flip{grid-template-columns:1fr;gap:26px}.ais-s-rows__row.is-flip .ais-s-rows__img{order:0}.ais-s-rows__img{border-radius:20px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function big_statement() {
        $html = '<section class="ais-s-state" data-ais-section="big-statement"><div class="ais-s-state__inner">'
            . '<span class="ais-s-state__eyebrow">Our promise</span>'
            . '<p data-ais-scrub>We believe good work speaks for itself. That is why every customer gets honest advice, a clear price and careful attention from the first hello to the last detail.</p>'
            . '<a class="ais-s-state__btn" href="#">Get in touch ' . self::ic( 'arrow' ) . '</a>'
            . '</div></section>';
        $css = '.ais-s-state{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:130px 24px;min-height:80vh;display:flex;align-items:center}'
            . '.ais-s-state__inner{max-width:1100px;margin:0 auto;width:100%}'
            . '.ais-s-state__eyebrow{display:block;margin-bottom:26px;font-size:12.5px;font-weight:700;letter-spacing:.18em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-s-state p{margin:0 0 38px;font-family:var(--ais-font-heading,inherit);font-size:clamp(28px,4.6vw,62px);line-height:1.14;letter-spacing:-.025em;font-weight:700}'
            . '.ais-s-state__btn{display:inline-flex;align-items:center;gap:10px;padding:16px 28px;border-radius:999px;background:var(--ais-ink,#0f172a);color:#fff;font-weight:700;text-decoration:none;transition:background-color .25s ease,gap .25s ease}'
            . '.ais-s-state__btn:hover{background:var(--ais-accent,#ea580c);gap:16px}.ais-s-state__btn svg{width:18px;height:18px}'
            . '@media(max-width:760px){.ais-s-state{padding:84px 22px;min-height:70vh}}';
        return array( 'html' => $html, 'css' => $css );
    }

    /* ---------------- sliders, tabs, viewer, compare ---------------- */

    private static function arrows( $dark = false ) {
        return '<button type="button" class="ais-s-nb" data-ais-prev aria-label="Previous">' . '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M12.5 4.5L7 10l5.5 5.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>'
            . '<button type="button" class="ais-s-nb" data-ais-next aria-label="Next">' . '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M7.5 4.5L13 10l-5.5 5.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>';
    }

    private static function nb_css() {
        return '.ais-s-nb{width:48px;height:48px;border-radius:50%;border:1.5px solid currentColor;background:transparent;color:inherit;display:inline-grid;place-items:center;padding:0;transition:background-color .2s,color .2s,transform .2s}'
            . '.ais-s-nb svg{width:20px;height:20px}.ais-s-nb:hover,.ais-s-nb:focus-visible{background:var(--ais-accent,#ea580c);border-color:var(--ais-accent,#ea580c);color:#fff;transform:scale(1.06)}';
    }

    private static function hero_slider() {
        $slides = array(
            array( 'h1', 'Good work for people who want it done right', 'Friendly, reliable service from a team that treats every customer like a neighbour. Get in touch today and see the difference.', '5b6b86', '1f2a44' ),
            array( 'h2', 'Careful work', 'Every detail checked before we call it done.', '6b5b86', '2a1f44' ),
            array( 'h2', 'Friendly people', 'The same familiar faces, every single time.', '4a7b7a', '12332f' ),
        );
        $html = '<section class="ais-s-hsl" data-ais-section="hero-slider" data-ais-slider="fade" data-ais-autoplay="6500" aria-roledescription="carousel" aria-label="Featured"><div class="ais-s-hsl__track" data-ais-track>';
        foreach ( $slides as $i => $sl ) {
            $html .= '<div class="ais-s-hsl__slide" role="group" aria-roledescription="slide" aria-label="Slide ' . ( $i + 1 ) . '"><img src="' . self::ph( 1800, 1000, '', $sl[3], $sl[4] ) . '" alt=""><div class="ais-s-hsl__shade"></div>'
                . '<div class="ais-s-hsl__copy"><span class="ais-s-hsl__no">0' . ( $i + 1 ) . ' / 03</span><' . $sl[0] . '>' . $sl[1] . '</' . $sl[0] . '><p>' . $sl[2] . '</p>'
                . '<a class="ais-s-hsl__btn" href="#">Get in touch</a></div></div>';
        }
        $html .= '</div><div class="ais-s-hsl__ui">' . self::arrows() . '<div data-ais-dots></div></div></section>';
        $css = '.ais-s-hsl{position:relative;color:#fff;background:var(--ais-ink,#0f172a)}'
            . '.ais-s-hsl__slide{position:relative;display:flex;align-items:center;min-height:min(760px,calc(100svh - var(--ais-hh,0px)));min-height:min(760px,calc(100vh - var(--ais-hh,0px)))}'
            . '.ais-s-hsl__slide>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}'
            . '.ais-js .ais-s-hsl__slide.is-on>img{animation:ais-kb 8s ease-out both}@keyframes ais-kb{from{transform:scale(1.1)}to{transform:scale(1)}}'
            . '.ais-s-hsl__shade{position:absolute;inset:0;background:linear-gradient(95deg,rgba(var(--ais-ink-rgb,15,23,42),.86),rgba(var(--ais-ink-rgb,15,23,42),.35) 70%,rgba(var(--ais-ink-rgb,15,23,42),.2))}'
            . '.ais-s-hsl__copy{position:relative;z-index:2;width:100%;max-width:1200px;margin:0 auto;padding:110px 24px 130px;display:flex;flex-direction:column;align-items:flex-start;gap:18px}'
            . '.ais-s-hsl__copy>*{max-width:680px}.ais-s-hsl__no{font-size:13px;font-weight:700;letter-spacing:.2em;color:var(--ais-accent-bright,#fb923c)}'
            . '.ais-s-hsl h1,.ais-s-hsl h2{margin:0;font-size:clamp(38px,6.4vw,84px);line-height:1.02;letter-spacing:-.035em;font-weight:800}'
            . '.ais-s-hsl p{margin:0;font-size:clamp(16px,1.6vw,20px);line-height:1.6;color:rgba(255,255,255,.88)}'
            . '.ais-s-hsl__btn{display:inline-flex;align-items:center;padding:15px 28px;border-radius:999px;background:var(--ais-accent,#ea580c);color:#fff;font-weight:700;text-decoration:none;transition:transform .25s,background-color .25s}.ais-s-hsl__btn:hover{transform:translateY(-3px);background:var(--ais-accent-dark,#c2410c)}'
            . '.ais-s-hsl__ui{position:absolute;z-index:4;left:max(24px,calc((100% - 1200px)/2));bottom:26px;display:flex;align-items:center;gap:14px;color:#fff}'
            . '' . self::nb_css()
            . '.ais-js .ais-s-hsl__slide:not(.is-on) .ais-s-hsl__copy>*{opacity:0;transform:translateY(24px)}'
            . '.ais-js .ais-s-hsl__slide.is-on .ais-s-hsl__copy>*{opacity:1;transform:none;transition:opacity .8s ease .25s,transform .9s cubic-bezier(.16,1,.3,1) .25s}'
            . '.ais-s-hsl__ui{display:none}.ais-js .ais-s-hsl__ui{display:flex}'
            . '@media(max-width:760px){.ais-s-hsl__copy{padding:90px 22px 130px;gap:14px}.ais-s-hsl__ui{left:18px;bottom:16px;gap:6px}.ais-s-nb{width:44px;height:44px}}'
            . '@media(prefers-reduced-motion:reduce){.ais-js .ais-s-hsl__slide.is-on>img{animation:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function cards_slider() {
        $cards = array(
            array( 'Featured', 'dbe4f0', 'b9c9e2' ), array( 'Highlight', 'f0dbe4', 'e2b9c9' ), array( 'Latest', 'dbf0e6', 'b9e2cc' ),
            array( 'Popular', 'f0e6db', 'e2ccb9' ), array( 'Classic', 'e4dbf0', 'c6b9e2' ), array( 'Special', 'dbeaf0', 'b9d6e2' ),
        );
        $html = '<section class="ais-s-csl" data-ais-section="cards-slider" data-ais-slider="scroll" aria-roledescription="carousel" aria-label="Highlights"><div class="ais-s-csl__in">'
            . '<div class="ais-s-csl__head"><div><span>Highlights</span><h2>What people love most</h2></div><div class="ais-s-csl__arrows">' . self::arrows() . '</div></div>'
            . '<div class="ais-s-csl__track" data-ais-track tabindex="0">';
        foreach ( $cards as $c ) {
            $html .= '<article class="ais-s-csl__card"><div class="ais-s-csl__img"><img src="' . self::ph( 760, 560, 'Your photo', $c[1], $c[2] ) . '" alt=""></div><h3>' . $c[0] . '</h3><p>A short description goes here. Say what makes this one special.</p><a href="#">Learn more ' . self::ic( 'arrow' ) . '</a></article>';
        }
        $html .= '</div><div class="ais-s-csl__dots" data-ais-dots></div></div></section>';
        $css = '.ais-s-csl{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 0}'
            . '.ais-s-csl__in{max-width:1200px;margin:0 auto;padding:0 24px}'
            . '.ais-s-csl__head{display:flex;align-items:flex-end;justify-content:space-between;gap:24px;margin-bottom:36px}'
            . '.ais-s-csl__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-s-csl__head h2{margin:8px 0 0;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}'
            . '.ais-s-csl__arrows{display:flex;gap:10px;flex:none}'
            . '.ais-s-csl__track{display:flex;gap:24px;overflow-x:auto;scroll-snap-type:x mandatory;padding:4px 4px 12px;margin:0 -4px}'
            . '.ais-s-csl__card{flex:0 0 calc((100% - 48px)/3);scroll-snap-align:start;background:#fff;border:1px solid #e2e8f0;border-radius:22px;padding:14px 14px 22px;transition:transform .35s cubic-bezier(.16,1,.3,1),box-shadow .35s}'
            . '.ais-s-csl__card:hover{transform:translateY(-6px);box-shadow:0 24px 50px rgba(var(--ais-ink-rgb,15,23,42),.12)}'
            . '.ais-s-csl__img{border-radius:14px;overflow:hidden;aspect-ratio:4/3;margin-bottom:18px}.ais-s-csl__img img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .8s cubic-bezier(.16,1,.3,1)}.ais-s-csl__card:hover img{transform:scale(1.06)}'
            . '.ais-s-csl__card h3{margin:0 10px 6px;font-size:21px;letter-spacing:-.015em}.ais-s-csl__card p{margin:0 10px 14px;color:#526179;line-height:1.6;font-size:15px}'
            . '.ais-s-csl__card a{margin:0 10px;display:inline-flex;align-items:center;gap:8px;font-weight:700;color:var(--ais-accent-dark,#c2410c);text-decoration:none;min-height:44px}.ais-s-csl__card a svg{width:16px;height:16px}'
            . '.ais-s-csl__dots{display:flex;justify-content:center;margin-top:16px;color:var(--ais-accent,#ea580c)}'
            . '.ais-s-csl__arrows,.ais-s-csl__dots{visibility:hidden}.ais-js .ais-s-csl__arrows,.ais-js .ais-s-csl__dots{visibility:visible}' . self::nb_css()
            . '.ais-s-csl .ais-s-nb{color:var(--ais-ink,#0f172a)}.ais-s-csl .ais-s-nb:hover{color:#fff}'
            . '@media(max-width:960px){.ais-s-csl__card{flex-basis:calc((100% - 24px)/2)}}'
            . '@media(max-width:620px){.ais-s-csl{padding:70px 0}.ais-s-csl__card{flex-basis:84%}.ais-s-csl__head{align-items:flex-start;flex-direction:column;gap:18px}.ais-s-csl__track{gap:16px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function testimonial_carousel() {
        $q = array(
            array( 'Paste a real customer review here. Two short sentences work best.', 'Customer name', 'Their town or business' ),
            array( 'Add what a happy customer said about your work, in their own words.', 'Second customer', 'Their town or business' ),
            array( 'Show a third review here, ideally about a different service.', 'Third customer', 'Their town or business' ),
        );
        $html = '<section class="ais-s-tcar" data-ais-section="testimonial-carousel" data-ais-slider="fade" data-ais-autoplay="7000" aria-roledescription="carousel" aria-label="Customer reviews"><div class="ais-s-tcar__in">'
            . '<span class="ais-s-tcar__eye">Testimonials</span><div class="ais-s-tcar__track" data-ais-track>';
        foreach ( $q as $k => $r ) {
            $html .= '<figure class="ais-s-tcar__slide" role="group" aria-roledescription="slide" aria-label="Review ' . ( $k + 1 ) . '"><div class="ais-s-tcar__stars">' . str_repeat( self::ic( 'star' ), 5 ) . '</div>'
                . '<blockquote>' . $r[0] . '</blockquote><figcaption><img src="' . self::ph( 120, 120, '', 'e0e7ff', 'a5b4fc' ) . '" alt=""><span><b>' . $r[1] . '</b><i>' . $r[2] . '</i></span></figcaption></figure>';
        }
        $html .= '</div><div class="ais-s-tcar__ui">' . self::arrows() . '<div data-ais-dots></div></div></div></section>';
        $css = '.ais-s-tcar{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:110px 24px;text-align:center}'
            . '.ais-s-tcar__in{max-width:900px;margin:0 auto}.ais-s-tcar__eye{display:block;margin-bottom:30px;font-size:12.5px;font-weight:700;letter-spacing:.18em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-s-tcar__slide{margin:0 0 34px}.ais-s-tcar__stars{display:flex;justify-content:center;gap:4px;color:#f59e0b;margin-bottom:22px}.ais-s-tcar__stars svg{width:22px;height:22px}'
            . '.ais-s-tcar blockquote{margin:0 0 28px;font-family:var(--ais-font-heading,Georgia,serif);font-size:clamp(22px,3.3vw,38px);line-height:1.35;letter-spacing:-.015em;font-weight:600}'
            . '.ais-s-tcar figcaption{display:inline-flex;align-items:center;gap:14px;text-align:left}.ais-s-tcar figcaption img{width:56px;height:56px;border-radius:50%;object-fit:cover}'
            . '.ais-s-tcar figcaption b{display:block;font-size:16px}.ais-s-tcar figcaption i{font-style:normal;font-size:14px;color:#64748b}'
            . '.ais-s-tcar__ui{display:none;align-items:center;justify-content:center;gap:12px;color:var(--ais-accent,#ea580c)}.ais-js .ais-s-tcar__ui{display:flex}'
            . self::nb_css() . '.ais-s-tcar .ais-s-nb{color:var(--ais-ink,#0f172a)}.ais-s-tcar .ais-s-nb:hover{color:#fff}'
            . '@media(max-width:760px){.ais-s-tcar{padding:76px 20px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function tabs_showcase() {
        $tabs = array(
            array( 'Experienced team', 'Qualified people who have done this many times and take pride in doing it well.', 'dbe4f0', 'b9c9e2' ),
            array( 'Clear prices', 'You know what it costs before we start. No surprises and nothing hidden.', 'f0e6db', 'e2ccb9' ),
            array( 'Quick response', 'Send us a message and we reply the same working day.', 'dbf0e6', 'b9e2cc' ),
        );
        $html = '<section class="ais-s-tabs" data-ais-section="tabs-showcase"><div class="ais-s-tabs__in" data-ais-tabs>'
            . '<div class="ais-s-tabs__head"><span>Why us</span><h2>Why people choose us</h2></div><div class="ais-s-tabs__list">';
        foreach ( $tabs as $t ) {
            $html .= '<button type="button" data-ais-tab>' . $t[0] . '</button>';
        }
        $html .= '</div><div class="ais-s-tabs__panels">';
        foreach ( $tabs as $t ) {
            $html .= '<div class="ais-s-tabs__panel" data-ais-panel><div class="ais-s-tabs__img"><img src="' . self::ph( 1000, 760, 'Your photo', $t[2], $t[3] ) . '" alt=""></div>'
                . '<div class="ais-s-tabs__copy"><h3>' . $t[0] . '</h3><p>' . $t[1] . '</p><ul><li>' . self::ic( 'check' ) . 'Clear advice with no pressure</li><li>' . self::ic( 'check' ) . 'Careful work, checked before we finish</li><li>' . self::ic( 'check' ) . 'We answer within one working day</li></ul></div></div>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-s-tabs{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-s-tabs__in{max-width:1200px;margin:0 auto}'
            . '.ais-s-tabs__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}.ais-s-tabs__head h2{margin:8px 0 28px;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}'
            . '.ais-s-tabs__list{display:none;gap:8px;flex-wrap:wrap;margin-bottom:30px;border-bottom:1px solid #e2e8f0}.ais-js .ais-s-tabs__list{display:flex}'
            . '.ais-s-tabs__list button{position:relative;padding:16px 22px;min-height:48px;border:0;background:none;font:inherit;font-weight:700;color:#64748b;border-radius:12px 12px 0 0;transition:color .2s,background-color .2s}'
            . '.ais-s-tabs__list button:hover{color:var(--ais-ink,#0f172a);background:var(--ais-accent-soft,#fff7ed)}.ais-s-tabs__list button.is-on{color:var(--ais-ink,#0f172a)}'
            . '.ais-s-tabs__list button.is-on:after{content:"";position:absolute;left:12px;right:12px;bottom:-1px;height:3px;border-radius:3px;background:var(--ais-accent,#ea580c)}'
            . '.ais-s-tabs__panel{display:grid;grid-template-columns:1.05fr .95fr;gap:56px;align-items:center;margin-bottom:40px}.ais-js .ais-s-tabs__panel{margin:0;animation:ais-tabin .6s cubic-bezier(.16,1,.3,1) both}@keyframes ais-tabin{from{opacity:0;transform:translateY(18px)}}'
            . '.ais-s-tabs__img{border-radius:24px;overflow:hidden;aspect-ratio:4/3;box-shadow:0 26px 60px rgba(var(--ais-ink-rgb,15,23,42),.14)}.ais-s-tabs__img img{width:100%;height:100%;object-fit:cover;display:block}'
            . '.ais-s-tabs__copy h3{margin:0 0 12px;font-size:clamp(24px,2.8vw,36px);letter-spacing:-.02em}.ais-s-tabs__copy p{margin:0 0 20px;font-size:17px;line-height:1.7;color:#526179;max-width:460px}'
            . '.ais-s-tabs__copy ul{list-style:none;margin:0;padding:0;display:grid;gap:12px}.ais-s-tabs__copy li{display:flex;gap:12px;align-items:center;font-weight:600}.ais-s-tabs__copy li svg{width:20px;height:20px;flex:none;padding:4px;border-radius:50%;background:var(--ais-accent-soft,#fff7ed);color:var(--ais-accent-dark,#c2410c)}'
            . '@media(max-width:900px){.ais-s-tabs{padding:70px 20px}.ais-s-tabs__panel{grid-template-columns:1fr;gap:26px}.ais-s-tabs__list{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}.ais-s-tabs__list button{white-space:nowrap;padding:14px 16px}}'
            . '@media(prefers-reduced-motion:reduce){.ais-js .ais-s-tabs__panel{animation:none}}';
        return array( 'html' => $html, 'css' => $css );
    }


    private static function video_modal() {
        $html = '<section class="ais-s-vid" data-ais-section="video-modal"><div class="ais-s-vid__in"><div class="ais-s-vid__head"><span>Watch</span><h2>See how we work</h2><p>A short film about our team and how we look after every customer.</p></div>'
            . '<a class="ais-s-vid__frame" href="#" data-ais-video aria-label="Play the video"><img src="' . self::ph( 1280, 720, '', '1e293b', '334155' ) . '" alt=""><span class="ais-s-vid__play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg></span><span class="ais-s-vid__cap">Play the film</span></a></div></section>';
        $css = '.ais-s-vid{background:var(--ais-ink,#0f172a);color:#fff;padding:100px 24px}.ais-s-vid__in{max-width:1040px;margin:0 auto}'
            . '.ais-s-vid__head{text-align:center;margin-bottom:34px}.ais-s-vid__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-bright,#fb923c)}'
            . '.ais-s-vid__head h2{margin:8px 0 8px;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}.ais-s-vid__head p{margin:0 auto;max-width:560px;color:rgba(255,255,255,.72)}'
            . '.ais-s-vid__frame{position:relative;display:block;aspect-ratio:16/9;border-radius:24px;overflow:hidden;box-shadow:0 40px 90px rgba(0,0,0,.45);color:#fff;text-decoration:none}'
            . '.ais-s-vid__frame img{width:100%;height:100%;object-fit:cover;display:block;transition:transform 1s cubic-bezier(.16,1,.3,1)}.ais-s-vid__frame:hover img{transform:scale(1.04)}'
            . '.ais-s-vid__play{position:absolute;left:50%;top:50%;width:92px;height:92px;margin:-46px 0 0 -46px;border-radius:50%;background:var(--ais-accent,#ea580c);display:grid;place-items:center;box-shadow:0 0 0 0 rgba(255,255,255,.45);animation:ais-pulse 2.4s infinite}'
            . '.ais-s-vid__play svg{width:38px;height:38px;margin-left:4px}.ais-s-vid__cap{position:absolute;left:22px;bottom:18px;font-weight:600;font-size:15px;letter-spacing:.02em}'
            . '.ais-s-vid__frame:focus-visible{outline:3px solid var(--ais-accent-bright,#fb923c);outline-offset:4px}'
            . '@keyframes ais-pulse{0%{box-shadow:0 0 0 0 rgba(255,255,255,.4)}70%{box-shadow:0 0 0 26px rgba(255,255,255,0)}100%{box-shadow:0 0 0 0 rgba(255,255,255,0)}}@media(prefers-reduced-motion:reduce){.ais-s-vid__play{animation:none}}'
            . '@media(max-width:760px){.ais-s-vid{padding:70px 18px}.ais-s-vid__frame{border-radius:16px}.ais-s-vid__play{width:70px;height:70px;margin:-35px 0 0 -35px}.ais-s-vid__play svg{width:30px;height:30px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function announcement_bar() {
        $html = '<div class="ais-s-ann" data-ais-section="announcement-bar" data-ais-dismiss role="region" aria-label="Announcement"><p><strong>New:</strong> book this week and get a free first visit. <a href="#">See the offer</a></p><button type="button" class="ais-s-ann__x" data-ais-dismiss-btn aria-label="Close this message">&times;</button></div>';
        $css = '.ais-s-ann{position:relative;background:var(--ais-ink,#0f172a);color:#fff;text-align:center;padding:11px 52px;font-size:14.5px;line-height:1.4}.ais-s-ann p{margin:0}.ais-s-ann a{color:var(--ais-accent-bright,#fb923c);font-weight:600;margin-left:6px;text-decoration:underline;text-underline-offset:3px}'
            . '.ais-s-ann__x{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:36px;height:36px;border:0;border-radius:50%;background:transparent;color:#fff;font-size:24px;line-height:1;cursor:pointer}.ais-s-ann__x:hover{background:rgba(255,255,255,.14)}'
            . '@media(max-width:560px){.ais-s-ann{font-size:13.5px;padding:10px 46px 10px 14px;text-align:left}.ais-s-ann a{display:inline-block;min-height:24px;padding:2px 0}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function floating_contact() {
        $html = '<div class="ais-s-fab" data-ais-section="floating-contact"><a class="ais-s-fab__b ais-s-fab__b--wa" href="https://wa.me/" aria-label="Chat on WhatsApp"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1-1.4-.7-2.4-1.3-3.3-2.9-.2-.3.2-.3.7-1.1.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.7.8-1 1.5-.9 2.6.2 1.1.8 2.2 1.8 3.2 1.7 1.7 3.4 2.5 5.1 2.9.9.2 1.6.1 2.1-.5.4-.4.7-1 .5-1.5-.1-.2-.2-.2-.4-.3z"/></svg></a>'
            . '<a class="ais-s-fab__b ais-s-fab__b--call" href="tel:" aria-label="Call us"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1z"/></svg></a></div>';
        $css = '.ais-s-fab{position:fixed;left:18px;bottom:18px;z-index:90;display:flex;flex-direction:column;gap:12px}.ais-s-fab__b{width:56px;height:56px;border-radius:50%;display:grid;place-items:center;color:#fff;box-shadow:0 10px 26px rgba(0,0,0,.28);transition:transform .25s ease}.ais-s-fab__b:hover{transform:scale(1.08)}.ais-s-fab__b svg{width:28px;height:28px}'
            . '.ais-s-fab__b--wa{background:#25d366}.ais-s-fab__b--call{background:var(--ais-accent,#ea580c)}.ais-s-fab__b:focus-visible{outline:3px solid #fff;outline-offset:2px;box-shadow:0 0 0 6px var(--ais-ink,#0f172a)}'
            . '.ais-editing .ais-s-fab{position:static;flex-direction:row;padding:14px 24px;background:#f1f5f9}'
            . '@media(max-width:560px){.ais-s-fab{left:12px;bottom:12px}.ais-s-fab__b{width:52px;height:52px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function gallery_lightbox() {
        $pal = array( array( 'dbe4f0', 'b9c9e2' ), array( 'f0dbe4', 'e2b9c9' ), array( 'dbf0e6', 'b9e2cc' ), array( 'f0e6db', 'e2ccb9' ), array( 'e4dbf0', 'c6b9e2' ), array( 'dbeaf0', 'b9d6e2' ), array( 'f0efdb', 'e2e0b9' ), array( 'f0dbdb', 'e2b9b9' ) );
        $dims = array( array( 800, 1000 ), array( 800, 600 ), array( 800, 600 ), array( 800, 1000 ), array( 800, 600 ), array( 800, 1000 ), array( 800, 600 ), array( 800, 600 ) );
        $html = '<section class="ais-s-glb" data-ais-section="gallery-lightbox"><div class="ais-s-glb__in"><div class="ais-s-glb__head"><span>Gallery</span><h2>Our work</h2><p>Click any photo to see it larger.</p></div>'
            . '<div class="ais-s-glb__grid" data-ais-lightbox>';
        foreach ( $pal as $i => $c ) {
            $html .= '<figure class="ais-s-glb__item ais-s-glb__item--' . ( $i + 1 ) . '"><img src="' . self::ph( $dims[ $i ][0], $dims[ $i ][1], 'Photo ' . ( $i + 1 ), $c[0], $c[1] ) . '" alt="Photo ' . ( $i + 1 ) . '"><span class="ais-s-glb__zoom">+</span></figure>';
        }
        $html .= '</div></div></section>';
        $css = '.ais-s-glb{background:var(--ais-accent-soft,#fff7ed);color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-s-glb__in{max-width:1200px;margin:0 auto}'
            . '.ais-s-glb__head{margin-bottom:34px}.ais-s-glb__head span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-s-glb__head h2{margin:8px 0 6px;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}.ais-s-glb__head p{margin:0;color:#526179}'
            . '.ais-s-glb__grid{display:grid;grid-template-columns:repeat(4,1fr);grid-auto-rows:210px;gap:16px}'
            . '.ais-s-glb__item{position:relative;margin:0;border-radius:18px;overflow:hidden;background:#e2e8f0}.ais-s-glb__item img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .8s cubic-bezier(.16,1,.3,1)}'
            . '.ais-s-glb__item:hover img,.ais-s-glb__item:focus-visible img{transform:scale(1.08)}.ais-s-glb__item:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px}'
            . '.ais-s-glb__item--1,.ais-s-glb__item--4,.ais-s-glb__item--6{grid-row:span 2}'
            . '.ais-s-glb__zoom{position:absolute;right:14px;bottom:14px;width:40px;height:40px;border-radius:50%;background:#fff;color:var(--ais-ink,#0f172a);display:grid;place-items:center;font-size:22px;font-weight:700;opacity:0;transform:scale(.7);transition:opacity .3s,transform .3s}'
            . '.ais-s-glb__item:hover .ais-s-glb__zoom,.ais-s-glb__item:focus-visible .ais-s-glb__zoom{opacity:1;transform:none}'
            . '@media(max-width:900px){.ais-s-glb{padding:70px 20px}.ais-s-glb__grid{grid-template-columns:repeat(3,1fr);grid-auto-rows:170px}}'
            . '@media(max-width:560px){.ais-s-glb__grid{grid-template-columns:repeat(2,1fr);grid-auto-rows:150px;gap:10px}.ais-s-glb__zoom{opacity:1;transform:none;width:34px;height:34px;right:8px;bottom:8px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function before_after() {
        $html = '<section class="ais-s-ba" data-ais-section="before-after"><div class="ais-s-ba__in"><div class="ais-s-ba__copy"><span>Real results</span><h2>See the difference</h2>'
            . '<p>Drag the handle left and right to compare the before and after. Replace both photos with your own work.</p><a class="ais-s-ba__btn" href="#">Get in touch ' . self::ic( 'arrow' ) . '</a></div>'
            . '<div class="ais-s-ba__widget" data-ais-compare><img src="' . self::ph( 1100, 820, 'Before', 'cbd5e1', '94a3b8' ) . '" alt="Before"><img data-ais-after src="' . self::ph( 1100, 820, 'After', 'fde68a', 'f59e0b' ) . '" alt="After">'
            . '<input type="range" min="0" max="100" value="50" aria-label="Compare before and after"><i aria-hidden="true"></i><b class="l">Before</b><b class="r">After</b></div></div></section>';
        $css = '.ais-s-ba{background:#fff;color:var(--ais-ink,#0f172a);padding:100px 24px}.ais-s-ba__in{max-width:1200px;margin:0 auto;display:grid;grid-template-columns:.8fr 1.2fr;gap:64px;align-items:center}'
            . '.ais-s-ba__copy span{font-size:12.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ais-accent-dark,#c2410c)}.ais-s-ba__copy h2{margin:8px 0 14px;font-size:clamp(28px,3.8vw,48px);line-height:1.08;letter-spacing:-.03em}'
            . '.ais-s-ba__copy p{margin:0 0 24px;font-size:17px;line-height:1.7;color:#526179;max-width:420px}'
            . '.ais-s-ba__btn{display:inline-flex;align-items:center;gap:10px;padding:15px 26px;border-radius:999px;background:var(--ais-ink,#0f172a);color:#fff;font-weight:700;text-decoration:none;transition:background-color .25s,gap .25s}.ais-s-ba__btn:hover{background:var(--ais-accent,#ea580c);gap:16px}.ais-s-ba__btn svg{width:18px;height:18px}'
            . '.ais-s-ba__widget{border-radius:26px;aspect-ratio:4/3;box-shadow:0 30px 70px rgba(var(--ais-ink-rgb,15,23,42),.16)}'
            . '.ais-s-ba__widget b{position:absolute;top:16px;padding:6px 12px;border-radius:999px;background:rgba(15,23,42,.7);color:#fff;font-size:12px;letter-spacing:.08em;text-transform:uppercase;pointer-events:none;z-index:1}.ais-s-ba__widget .l{left:16px}.ais-s-ba__widget .r{right:16px}'
            . '@media(max-width:900px){.ais-s-ba{padding:70px 20px}.ais-s-ba__in{grid-template-columns:1fr;gap:30px}.ais-s-ba__widget{border-radius:18px}}';
        return array( 'html' => $html, 'css' => $css );
    }
}
