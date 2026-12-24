<?php
/**
 * v15.19.0: how complete websites look.
 *
 * fixes():    one layer of styles for the ready sections, printed only for the
 *             sections that are on the page. It also reaches pages that were
 *             made with an older version, because those keep their own styles.
 * dress():    a new website opens with pictures of its own trade, sample texts
 *             that fit, and buttons that lead to its pages.
 * header(), footer(): the shared parts of a new website.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Sites {

    /** Styles by section. "S" stands for [data-ais-section="id"]. */
    private static function layer() {
        $two = 'min-width:621px) and (max-width:960px';
        $eye = '{color:var(--ais-accent-dark,#c2410c);font-size:12.5px;line-height:1.5;margin-bottom:12px}';
        return array(
            'nav-simple' => 'S .ais-s-nav__bar{min-height:72px;padding-top:10px;padding-bottom:10px;max-width:1200px}'
                . 'S .ais-s-nav__brand{display:inline-flex;align-items:center;gap:11px;min-width:0;line-height:1.15;text-wrap:balance;font-family:var(--ais-font-heading,inherit)}'
                . 'S .ais-s-nav__brand[data-m]:not(:has(img))::before{content:attr(data-m);flex:none;width:38px;height:38px;border-radius:12px;display:grid;place-items:center;background:var(--ais-accent,#ea580c);color:#fff;font-size:19px;font-weight:800;letter-spacing:0}'
                . 'S .ais-s-nav__strip{background:var(--ais-ink,#0f172a);color:rgba(255,255,255,.82);font-size:13.5px;line-height:1.3}'
                . 'S .ais-s-nav__strip>div{max-width:1200px;margin:0 auto;padding:0 24px;min-height:38px;display:flex;align-items:center;gap:26px}'
                . 'S .ais-s-nav__strip span{display:inline-flex;align-items:center;gap:8px}S .ais-s-nav__strip svg{width:16px;height:16px;flex:none;color:var(--ais-accent-bright,#fb923c)}'
                . 'S .ais-s-nav__strip a{margin-left:auto;color:#fff;font-weight:600;text-decoration:underline;text-underline-offset:3px;text-decoration-color:rgba(255,255,255,.4)}S .ais-s-nav__strip a:hover{text-decoration-color:#fff}'
                . 'header[data-ais-section="nav-simple"]:has(.ais-s-nav__strip){top:-38px}'
                . '@media(min-width:861px){S .ais-s-nav__menu>a:not([class*="cta"]){position:relative;padding:10px 2px}'
                . 'S .ais-s-nav__menu>a:not([class*="cta"])::after{content:"";position:absolute;left:2px;right:2px;bottom:4px;height:2px;border-radius:2px;background:var(--ais-accent,#ea580c);transform:scaleX(0);transform-origin:0 50%;transition:transform .25s ease}'
                . 'S .ais-s-nav__menu>a:not([class*="cta"]):is(:hover,[aria-current])::after{transform:none}'
                . 'S .ais-s-nav__menu a.ais-s-nav__cta{padding:12px 22px;white-space:nowrap}}'
                . 'S .ais-s-nav__menu>a[aria-current]:not([class*="cta"]){color:var(--ais-ink,#0f172a)}@media(max-width:860px){S .ais-s-nav__menu>a[aria-current]:not([class*="cta"]){color:var(--ais-accent-dark,#c2410c);font-weight:700}}'
                . '@media(max-width:860px){S .ais-s-nav__bar{min-height:64px;padding:9px 20px;gap:0 12px}S .ais-s-nav__strip a{display:none}S .ais-s-nav__strip>div{padding:0 20px;justify-content:space-between}'
                . 'S .ais-s-nav__brand{font-size:19px;flex:1 1 0}S .ais-s-nav__burger{border-color:rgba(var(--ais-ink-rgb,15,23,42),.16)}S .ais-s-nav__burger i{transition:box-shadow .2s ease,transform .2s ease;position:relative}'
                . 'S .ais-s-nav__burger i::after{content:"";position:absolute;inset:0;background:currentColor;opacity:0}'
                . 'S .ais-s-nav__check:checked+.ais-s-nav__burger i{transform:rotate(45deg);box-shadow:none}S .ais-s-nav__check:checked+.ais-s-nav__burger i::after{opacity:1;transform:rotate(90deg)}'
                . 'S .ais-s-nav__menu{flex:0 0 calc(100% + 40px);margin:9px -20px -9px;padding:6px 20px 20px;border-top:1px solid rgba(var(--ais-ink-rgb,15,23,42),.1);max-height:calc(100svh - 64px);overflow-y:auto}'
                . 'S .ais-s-nav__menu>a:not([class*="cta"]){padding:15px 2px;font-size:17px;border-bottom:1px solid rgba(var(--ais-ink-rgb,15,23,42),.08)}S .ais-s-nav__menu a.ais-s-nav__cta{margin-top:16px;padding:15px}}'
                . '@media(max-width:420px){S .ais-s-nav__strip span+span{display:none}S .ais-s-nav__strip>div{justify-content:center}}',

            'hero-split' => 'S .ais-s-hero-split__media img{aspect-ratio:9/10;object-fit:cover}S .ais-s-hero-split__inner>*{min-width:0}S h1{text-wrap:balance;overflow-wrap:break-word}'
                . 'S .ais-s-hero-split__plus{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:10px 22px;font-size:15px;font-weight:600;color:var(--ais-ink,#0f172a)}S .ais-s-hero-split__plus li{display:inline-flex;align-items:center;gap:8px}S .ais-s-hero-split__plus svg{width:20px;height:20px;padding:4px;border-radius:50%;box-sizing:border-box;background:var(--ais-accent-soft,#fff7ed);color:var(--ais-accent-dark,#c2410c)}'
                . '@media(min-width:1261px){S .ais-s-hero-split__float--a{right:-22px}}@media(max-width:1260px){S .ais-s-hero-split__float--a{right:-8px}S .ais-s-hero-split__float--b{left:-8px}}'
                . "@media({$two}){S{padding:64px 0}S .ais-s-hero-split__inner{grid-template-columns:1.06fr .94fr;gap:40px}S h1{font-size:clamp(32px,5vw,46px)}S .ais-s-hero-split__sub{font-size:16.5px}S .ais-s-hero-split__media img{aspect-ratio:4/5}S .ais-s-hero-split__btn{padding:14px 20px}}"
                . '@media(max-width:620px){S{padding:44px 0 60px}S .ais-s-hero-split__inner{gap:40px}S .ais-s-hero-split__media img{aspect-ratio:1/1}S .ais-s-hero-split__btn{flex:1 1 auto;justify-content:center;padding:15px 18px}S .ais-s-hero-split__sub{font-size:17px;margin-bottom:26px}S .ais-s-hero-split__ctas{gap:10px;margin-bottom:28px}S h1{font-size:clamp(33px,10vw,44px)}S .ais-s-hero-split__play{display:none}S .ais-s-hero-split__float{padding:9px 13px;gap:9px;border-radius:13px}S .ais-s-hero-split__float strong,S .ais-s-hero-split__float--a strong{font-size:16px}S .ais-s-hero-split__float span{font-size:12px}S .ais-s-hero-split__float--a{top:14px}S .ais-s-hero-split__float--b{bottom:14px}S .ais-s-hero-split__tick{width:28px;height:28px}}',

            'hero-full' => 'S .ais-s-hfull__bg img{object-position:72% 50%}@media(min-width:761px){S .ais-s-hfull__bg{left:8%}S p{max-width:min(480px,40vw)!important}}S .ais-s-hfull__shade{background:linear-gradient(90deg,rgb(var(--ais-ink-rgb,15,23,42)) 8%,rgba(var(--ais-ink-rgb,15,23,42),.72) 28%,rgba(var(--ais-ink-rgb,15,23,42),.34) 48%,rgba(var(--ais-ink-rgb,15,23,42),0) 72%),linear-gradient(180deg,transparent 60%,rgba(var(--ais-ink-rgb,15,23,42),.55) 100%)}'
                . 'S h1{font-size:clamp(40px,6vw,88px);line-height:1.02;max-width:12em;text-wrap:balance;overflow-wrap:break-word}S .ais-s-hfull__facts{display:none}S .ais-s-hfull__inner{padding-top:110px}'
                . '@media(min-width:761px){section[data-ais-section="hero-full"]{align-items:center;min-height:min(820px,calc(100svh - var(--ais-hh,0px)))}S .ais-s-hfull__inner{padding:96px 24px}S .ais-s-hfull__inner>*{max-width:min(620px,56vw)}}'
                . "@media({$two}){section[data-ais-section=\"hero-full\"]{min-height:620px}S .ais-s-hfull__bg{left:26%}S .ais-s-hfull__shade{background:linear-gradient(90deg,rgb(var(--ais-ink-rgb,15,23,42)) 27%,rgba(var(--ais-ink-rgb,15,23,42),.62) 46%,rgba(var(--ais-ink-rgb,15,23,42),0) 74%)}}"
                . '@media(max-width:760px){S .ais-s-hfull__bg{inset:0 0 auto;height:56%}S .ais-s-hfull__bg img{height:100%;object-position:78% 50%;transform:none!important}S .ais-s-hfull__shade{background:linear-gradient(180deg,rgba(var(--ais-ink-rgb,15,23,42),0) 18%,rgba(var(--ais-ink-rgb,15,23,42),.94) 54%,rgb(var(--ais-ink-rgb,15,23,42)) 57%)}'
                . 'S .ais-s-hfull__inner{padding:min(46vh,330px) 20px 72px;gap:15px}S h1{font-size:clamp(34px,10.4vw,48px)}S .ais-s-hfull__cue{display:none}S .ais-s-hfull__ctas{gap:12px 22px}}',

            'hero-scene' => '@media(min-width:761px){S .ais-s-hscene__step{padding-left:max(24px,calc((100% - 1152px)/2));padding-right:max(24px,calc((100% - 1152px)/2))}}S .ais-s-hscene__bg img{object-position:72% 50%}@media(min-width:761px){S .ais-s-hscene__bg{left:8%}S p{max-width:min(480px,40vw)!important}}S h1{font-size:clamp(40px,6vw,88px);text-wrap:balance;overflow-wrap:break-word}S h2{font-size:clamp(40px,6.4vw,96px)}'
                . 'S .ais-s-hscene__shade{background:linear-gradient(90deg,rgb(var(--ais-ink-rgb,15,23,42)) 8%,rgba(var(--ais-ink-rgb,15,23,42),.72) 28%,rgba(var(--ais-ink-rgb,15,23,42),.34) 48%,rgba(var(--ais-ink-rgb,15,23,42),0) 72%)}'
                . '@media(min-width:761px){S .ais-s-hscene__step>*{max-width:min(620px,56vw)}}'
                . '@media(min-width:761px) and (max-width:960px){S .ais-s-hscene__bg{left:26%}S .ais-s-hscene__shade{background:linear-gradient(90deg,rgb(var(--ais-ink-rgb,15,23,42)) 27%,rgba(var(--ais-ink-rgb,15,23,42),.62) 46%,rgba(var(--ais-ink-rgb,15,23,42),0) 74%)}}'
                . '@media(max-width:760px){S .ais-s-hscene__bg{inset:0 0 auto;height:56%}S .ais-s-hscene__bg img{object-position:78% 50%}S .ais-s-hscene__shade{background:linear-gradient(180deg,rgba(var(--ais-ink-rgb,15,23,42),0) 18%,rgba(var(--ais-ink-rgb,15,23,42),.94) 54%,rgb(var(--ais-ink-rgb,15,23,42)) 57%)}'
                . 'S .ais-s-hscene__step{justify-content:flex-end;padding:40px 20px 46px}S h1{font-size:clamp(34px,10.4vw,48px)}S .ais-s-hscene__cue{display:none}}'
                . '@media(prefers-reduced-motion:reduce){S .ais-s-hscene__step{padding-top:64px;padding-bottom:64px}S .ais-s-hscene__step~.ais-s-hscene__step{padding-top:0}.ais-js S .ais-s-hscene__step{margin:0}S .ais-s-hscene__cue{display:none}S .ais-s-hscene__stage{overflow:hidden}'
                . 'S .ais-s-hscene__bg,S .ais-s-hscene__shade{bottom:auto;height:min(100%,760px)}S .ais-s-hscene__bg img{mask-image:linear-gradient(#000 70%,transparent)}@media(max-width:760px){S .ais-s-hscene__bg,S .ais-s-hscene__shade{height:420px}S .ais-s-hscene__step{padding-top:250px}}}',

            'scroll-story' => '@media(min-width:901px){S .ais-s-story__step,S .ais-s-story__stage{padding-left:max(24px,calc((100% - 1152px)/2));padding-right:max(24px,calc((100% - 1152px)/2))}}S .ais-s-story__step>*{min-width:0}S .ais-s-story__no{font-size:clamp(60px,8vw,112px)}S .ais-s-story__vis{width:100%}'
                . '@media(min-width:621px) and (max-width:900px){S .ais-s-story__step{grid-template-columns:1fr 1fr;gap:34px;align-content:center;align-items:center;padding-left:24px;padding-right:24px}S .ais-s-story__vis{order:0;max-height:46vh;aspect-ratio:1/1}S .ais-s-story__stage{padding-left:24px;padding-right:24px}}'
                . '@media(max-width:620px){S .ais-s-story__vis{max-height:36svh;aspect-ratio:4/3}S .ais-s-story__no{font-size:46px}}'
                . '@media(prefers-reduced-motion:reduce){section[data-ais-section="scroll-story"] .ais-s-story__step.ais-s-story__step{padding:0;margin:0 0 36px}S .ais-s-story__stage{min-height:0;gap:36px;padding-top:80px;padding-bottom:44px}S .ais-s-story__vis{max-height:340px}}',

            'hscroll-gallery' => 'S .ais-s-hgal__track{padding-left:max(24px,calc((100vw - 1152px)/2));padding-right:max(24px,calc((100vw - 1152px)/2));scroll-padding-left:max(24px,calc((100vw - 1152px)/2));gap:24px}S .ais-s-hgal__head{padding-left:max(24px,calc((100% - 1152px)/2))}'
                . 'S .ais-s-hgal__card,S .ais-s-hgal__card:nth-child(even){flex:0 0 auto;height:min(58vh,500px);height:min(58svh,500px);width:auto;aspect-ratio:4/5;margin-top:0}S .ais-s-hgal__head h2{font-size:clamp(32px,4.4vw,56px)}'
                . '@media(max-width:760px){S .ais-s-hgal__card,S .ais-s-hgal__card:nth-child(even){height:min(54svh,440px);max-width:78vw}}'
                . '@media(prefers-reduced-motion:reduce){S .ais-s-hgal__stage{min-height:0;padding:80px 0}.ais-js S .ais-s-hgal__track{width:auto;align-self:stretch;overflow-x:auto;flex-wrap:nowrap;scroll-snap-type:x mandatory}}',

            'marquee' => 'S i{align-self:center}',

            'counters' => 'S .ais-s-count__inner{max-width:1152px}S .ais-s-count__item{padding:6px 24px 6px 28px}S .ais-s-count__item strong{font-size:clamp(42px,5vw,70px);font-family:var(--ais-font-heading,inherit)}@media(min-width:901px){S .ais-s-count__item:first-child{padding-left:0}}'
                . '@media(max-width:900px){S .ais-s-count__item{padding:4px 16px 4px 20px}S .ais-s-count__item:nth-child(odd){border-left:0;padding-left:0}}',

            'reveal-rows' => 'S .ais-s-rows__inner{max-width:1152px;gap:clamp(56px,7vw,96px)}S .ais-s-rows__row>*{min-width:0}S .ais-s-rows__copy h3{font-size:clamp(28px,3.4vw,46px);text-wrap:balance}'
                . '@media(min-width:621px) and (max-width:900px){section[data-ais-section="reveal-rows"] .ais-s-rows__row{grid-template-columns:1fr 1fr;gap:36px}S .ais-s-rows__row.is-flip .ais-s-rows__img{order:2}}',

            'big-statement' => 'S .ais-s-state__inner{max-width:1152px}section[data-ais-section="big-statement"]{min-height:0;padding-top:clamp(76px,10vw,136px);padding-bottom:clamp(76px,10vw,136px)}S p{font-size:clamp(26px,3.9vw,52px);text-wrap:pretty}',

            'features' => "S .ais-s-features__card h3{font-size:19px}@media({$two}){S{padding:76px 0}}",

            'split-about' => 'S .ais-s-about__copy .ais-s-about__eyebrow' . $eye . 'S .ais-s-about__inner>*{min-width:0}S .ais-s-about__big{aspect-ratio:5/6;object-fit:cover}S .ais-s-about__small{aspect-ratio:1/1;object-fit:cover}'
                . '@media(max-width:1260px){S .ais-s-about__badge{left:10px}}'
                . "@media({$two}){S .ais-s-about__inner{grid-template-columns:.9fr 1.1fr;gap:40px}S .ais-s-about__badge{padding:12px 16px}S .ais-s-about__badge strong{font-size:26px}}",

            'services' => 'S h2{line-height:1.14}S .ais-s-services__inner{max-width:1200px}S .ais-s-services__body p{max-width:46rem}'
                . '@media(min-width:1000px){S .ais-s-services__inner{display:grid;grid-template-columns:.62fr 1.38fr;column-gap:72px;grid-template-rows:auto 1fr}S .ais-s-services__list{grid-column:2;grid-row:1/3}S h2{margin:0;line-height:1.12;align-self:start}}',

            'testimonials' => 'S h2{line-height:1.14}S .ais-s-testimonials__inner,S .ais-s-testimonials__grid{min-width:0}'
                . '@media(min-width:681px) and (max-width:900px){S .ais-s-testimonials__grid{grid-template-columns:repeat(3,minmax(0,1fr));max-width:none;gap:16px}S .ais-s-testimonials__card{padding:24px 20px}S blockquote{font-size:15.5px;margin-bottom:20px}S figcaption{gap:10px}S .ais-s-testimonials__avatar{width:40px;height:40px;font-size:12px}}',

            'pricing' => 'S .ais-s-pricing__head .ais-s-pricing__eyebrow' . $eye . 'S h2{line-height:1.12}'
                . '@media(min-width:681px) and (max-width:900px){S .ais-s-pricing__grid{grid-template-columns:repeat(3,minmax(0,1fr));max-width:none;gap:14px}S .ais-s-pricing__card{padding:30px 18px 22px}S .ais-s-pricing__price{font-size:38px;margin-bottom:20px}S .ais-s-pricing__card li{font-size:14px;gap:8px}S .ais-s-pricing__for{min-height:3.9em}S .ais-s-pricing__badge{padding:6px 12px;font-size:12px;letter-spacing:0;text-transform:none}}'
                . '@media(max-width:680px){S .ais-s-pricing__grid{gap:30px}}',

            'process' => 'S .ais-s-process__head .ais-s-process__eyebrow' . $eye . 'S h2{line-height:1.12}'
                . '@media(min-width:621px) and (max-width:900px){S .ais-s-process__grid{grid-template-columns:1fr 1fr;max-width:none;gap:40px 32px}S .ais-s-process__grid::before{display:none}}',

            'team' => 'S .ais-s-team__head .ais-s-team__eyebrow' . $eye . 'S h2{line-height:1.12}S .ais-s-team__card{padding:0 0 20px;overflow:hidden}S .ais-s-team__photo{border-radius:0!important}S .ais-s-team__card>span{display:block;padding:0 12px}'
                . "@media({$two}){S .ais-s-team__grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}}@media(max-width:620px){S .ais-s-team__grid{grid-template-columns:repeat(2,minmax(0,1fr));max-width:none;gap:14px}S .ais-s-team__card strong{font-size:15.5px}}",

            'cards-image' => 'S .ais-s-icards__grid{grid-template-columns:repeat(3,minmax(0,1fr))}@media(max-width:960px){S .ais-s-icards__grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}S .ais-s-icards__body{padding:20px 20px 22px}}@media(max-width:560px){S .ais-s-icards__grid{grid-template-columns:minmax(0,1fr)}}',

            'page-title' => 'S{position:relative;overflow:hidden}S .ais-s-ptitle__in{position:relative;z-index:1;max-width:1200px}S h1{text-wrap:balance;overflow-wrap:break-word}'
                . 'S .ais-s-ptitle__pic{position:absolute;right:0;top:0;height:100%;width:min(54%,860px);max-width:none;object-fit:cover;object-position:50% 58%;mask-image:linear-gradient(90deg,transparent,#000 46%)}'
                . 'section[data-ais-section="page-title"]:has(.ais-s-ptitle__pic){padding:clamp(72px,8vw,118px) 0}S:has(.ais-s-ptitle__pic) .ais-s-ptitle__in>*{max-width:min(620px,52vw)}'
                . '@media(max-width:620px){section[data-ais-section="page-title"]:has(.ais-s-ptitle__pic){padding:32px 0 calc(52vw + 28px)}S .ais-s-ptitle__pic{top:auto;bottom:0;width:100%;height:56vw;mask-image:linear-gradient(transparent,#000 30%)}S:has(.ais-s-ptitle__pic) .ais-s-ptitle__in>*{max-width:none}}',

            'contact' => 'S bdi a{color:inherit;text-decoration:none}S .ais-s-contact__inner>*,S label{min-width:0}'
                . "@media({$two}){S .ais-s-contact__inner{grid-template-columns:.86fr 1.14fr;gap:32px}S .ais-s-contact__form{padding:30px 24px}S .ais-s-contact__info{padding:14px;gap:12px}S .ais-s-contact__info p{font-size:15px;overflow-wrap:anywhere}S .ais-s-contact__row{grid-template-columns:1fr;gap:0}}",

            'faq' => 'S .ais-s-faq__side .ais-s-faq__eyebrow' . $eye . 'S h2{line-height:1.12}S .ais-s-faq__inner>*{min-width:0}@media(max-width:620px){S summary{padding:18px}S .ais-s-faq__answer{padding:0 18px}}',

            'booking' => 'section[data-ais-section="booking"]{background:var(--ais-accent-soft,#eff6ff)}S .ais-s-booking__eyebrow,S .ais-s-booking__meta svg{color:var(--ais-accent-dark,#2563eb)}S .ais-s-booking__inner>*,S form,S input{min-width:0;max-width:100%}S input{box-sizing:border-box;width:100%}'
                . 'S .ais-s-booking__card{box-shadow:0 30px 70px -24px rgba(var(--ais-accent-rgb,37,99,235),.3)}S .ais-s-booking__slot:hover{border-color:var(--ais-accent-bright,#93c5fd)}S .ais-s-booking__slot--sel{background:var(--ais-accent-soft,#dbeafe);border-color:var(--ais-accent,#2563eb);color:var(--ais-accent-ink,#1d4ed8)}'
                . 'S input:focus{border-color:var(--ais-accent,#2563eb);box-shadow:0 0 0 4px rgba(var(--ais-accent-rgb,37,99,235),.14)}S form button{background:var(--ais-accent,#2563eb)}S form button:hover{background:var(--ais-accent-dark,#1d4ed8)}'
                . "@media({$two}){S .ais-s-booking__inner{grid-template-columns:1fr 1.1fr;gap:36px}}@media(max-width:620px){S .ais-s-booking__inner{grid-template-columns:minmax(0,1fr)}}@media(max-width:400px){S .ais-s-booking__card{padding:24px 18px}S .ais-s-booking__slots{grid-template-columns:repeat(2,minmax(0,1fr))}}",

            'location' => 'S .ais-s-visit__in>*{min-width:0}@media(min-width:621px) and (max-width:860px){S .ais-s-visit__in{grid-template-columns:1fr 1fr;gap:32px}S .ais-s-visit__map{min-height:360px}}',

            'cta' => 'S .ais-s-cta__panel{background:linear-gradient(120deg,var(--ais-accent-dark,#c2410c),var(--ais-accent,#ea580c) 62%,color-mix(in srgb,var(--ais-accent,#ea580c) 78%,#fff))}S h2{overflow-wrap:break-word}@media(max-width:760px){section[data-ais-section="cta"]{padding:56px 0}S .ais-s-cta__panel{padding:60px 22px}S .ais-s-cta__inner{padding:0 16px}}',

            'footer-mega' => 'S bdi a{color:inherit}S .ais-s-mfoot__inner>*,S form,S input{min-width:0}S .ais-s-mfoot__news{max-width:380px}S .ais-s-mfoot__news input{width:100%}S .ais-s-mfoot__bar p{color:#94a3b8;flex-wrap:wrap;gap:4px 20px}'
                . 'S .ais-s-mfoot__col li{font-size:14.5px;line-height:1.5;color:#94a3b8}S .ais-s-mfoot__logo{overflow-wrap:break-word}S .ais-s-mfoot__col h4{color:#fff;letter-spacing:.02em;text-transform:none;font-size:16px}'
                . 'S .ais-s-mfoot__news:focus-within{border-color:var(--ais-accent-bright,#fb923c)}'
                . 'S .ais-s-mfoot__big{overflow:hidden;max-width:1200px;margin:0 auto;padding:0 24px;box-sizing:border-box;font-family:var(--ais-font-heading,inherit);font-weight:800;line-height:.95;letter-spacing:-.04em;white-space:nowrap;color:rgba(255,255,255,.09);user-select:none}'
                . "@media({$two}){S .ais-s-mfoot__inner{grid-template-columns:repeat(3,minmax(0,1fr));gap:36px 24px}S .ais-s-mfoot__brand{grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;column-gap:24px;align-items:center}S .ais-s-mfoot__brand p{grid-column:1;margin-bottom:0}S .ais-s-mfoot__news{grid-column:2;grid-row:1/3;max-width:none}}"
                . '@media(max-width:620px){S{padding-top:56px}S .ais-s-mfoot__inner{grid-template-columns:repeat(2,minmax(0,1fr));gap:34px 18px;padding-bottom:36px}S .ais-s-mfoot__brand{grid-column:1/-1}S .ais-s-mfoot__news{max-width:none}S .ais-s-mfoot__col ul{gap:0}S .ais-s-mfoot__col li:not(:has(a)){padding:12px 0}}',

            'footer-simple' => 'S form,S input{min-width:0;max-width:100%}',
            'newsletter'    => 'S form,S input{min-width:0;max-width:100%}',
        );
    }

    /** The styles for the sections on this page; all of them in the editor. */
    public static function head( $html, $edit = false ) {
        preg_match_all( '/data-ais-section="([a-z0-9-]+)"/', (string) $html, $m );
        $all = self::layer();
        $css = '';
        foreach ( $edit ? array_keys( $all ) : array_unique( $m[1] ) as $id ) {
            $css .= isset( $all[ $id ] ) ? preg_replace( '/(?<![\w-])S(?=[\s{:,])/', '[data-ais-section="' . $id . '"]', $all[ $id ] ) : '';
        }
        return '' === $css ? '' : '<style id="smwp-sites">' . $css . '</style>';
    }

    /**
     * WooCommerce sends its styles and scripts to every page. A page that shows
     * nothing of the shop does without them; where a customer came from is
     * still noted for the order.
     */
    public static function light( $html ) {
        if ( ! class_exists( 'WooCommerce', false ) || is_woocommerce() || is_cart() || is_checkout() || is_account_page()
            || preg_match( '/woocommerce|\bwc-|\bsmx-|data-smx|add[-_]to[-_]cart|data-product/i', (string) $html ) || ! apply_filters( 'smwp_light_pages', true ) ) {
            return;
        }
        $drop = static function () {
            foreach ( array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-blocktheme', 'woocommerce-inline', 'wc-blocks-style', 'wc-blocks-vendors-style', 'brands-styles' ) as $h ) {
                wp_dequeue_style( $h );
            }
            foreach ( array( 'wc-add-to-cart', 'woocommerce', 'wc-cart-fragments', 'wc-jquery-blockui', 'jquery-blockui', 'wc-js-cookie', 'js-cookie' ) as $h ) {
                wp_dequeue_script( $h );
            }
        };
        add_action( 'wp_enqueue_scripts', $drop, 99999 );
        add_action( 'wp_print_footer_scripts', $drop, 1 );
    }

    /* ---------------------------------------------------------------------
     * A new website
     * ------------------------------------------------------------------- */

    /** What each trade usually offers: name and one line. Samples to change. */
    public static function items( $kind ) {
        $all = array(
            'general'      => array( array( 'First visit and advice', 'Tell us what you need and we explain your options.' ), array( 'Our main service', 'The work people come to us for most.' ), array( 'Repairs and small jobs', 'Quick help when something needs putting right.' ), array( 'Regular care', 'We come back when it is due, so you need not remember.' ), array( 'For businesses', 'The same care for shops and offices.' ), array( 'Something special', 'Not on the list? Ask us.' ) ),
            'food'         => array( array( 'Burgers', 'Grilled to order in a soft, toasted bun.' ), array( 'Fries and sides', 'Hot, crisp and good to share.' ), array( 'Fresh salads', 'Washed and cut the same day.' ), array( 'Cold drinks', 'Served with plenty of ice.' ), array( 'Family boxes', 'One box for the whole table.' ), array( 'Parties and events', 'Tell us how many guests, we do the cooking.' ) ),
            'health'       => array( array( 'Check-up and cleaning', 'A gentle look at your teeth, and a proper clean.' ), array( 'Fillings', 'Small repairs that match your own teeth.' ), array( 'Whitening', 'A brighter smile, done safely.' ), array( 'Braces', 'Straighter teeth for children and adults.' ), array( 'For children', 'A calm first visit, at their own speed.' ), array( 'Urgent visits', 'In pain? Call us and we find a time.' ) ),
            'beauty'       => array( array( 'Hair', 'Cut, colour and care that suits you.' ), array( 'Make-up', 'For a party, a wedding or a normal day.' ), array( 'Skin care', 'Facials with products chosen for your skin.' ), array( 'Hands and nails', 'Neat, clean and long lasting.' ), array( 'Massage', 'An hour to rest and switch off.' ), array( 'Bridal packages', 'Everything for the big day, planned together.' ) ),
            'professional' => array( array( 'First consultation', 'You explain, we listen and tell you where you stand.' ), array( 'Company matters', 'Setting up, contracts and yearly paperwork.' ), array( 'Property', 'Papers checked before you sign or pay.' ), array( 'Family matters', 'Handled quietly and with respect.' ), array( 'Tax and accounts', 'Returns prepared and sent on time.' ), array( 'Disputes', 'We look for a fair way out first.' ) ),
            'education'    => array( array( 'Early years', 'Learning through play, songs and stories.' ), array( 'Primary classes', 'Reading, writing and numbers, step by step.' ), array( 'Science and maths', 'Ideas explained until they make sense.' ), array( 'Languages', 'Speaking from the first lesson.' ), array( 'Exam preparation', 'Past papers and honest feedback.' ), array( 'Arts and sports', 'Time to create, move and make friends.' ) ),
            'travel'       => array( array( 'Island holidays', 'Sun, sand and nothing to plan.' ), array( 'Mountain tours', 'Good roads, good views, good guides.' ), array( 'Family trips', 'Days that work for every age.' ), array( 'City breaks', 'Two or three days, well filled.' ), array( 'Flights and hotels', 'Booked together, at one price.' ), array( 'Visa help', 'We check your papers before you send them.' ) ),
            'creative'     => array( array( 'Portraits', 'You, relaxed, in good light.' ), array( 'Weddings', 'The whole day, told quietly.' ), array( 'Products', 'Clean pictures that sell.' ), array( 'Events', 'The people and moments that mattered.' ), array( 'Posters and prints', 'Designed, printed and ready to hang.' ), array( 'Brand pictures', 'One look for your site and pages.' ) ),
        );
        return $all[ $kind ] ?? $all['general'];
    }

    /** What the page says when the owner typed nothing. */
    public static function offer( $kind ) {
        $all = array( 'food' => 'good food', 'health' => 'dental care', 'beauty' => 'beauty care', 'professional' => 'legal advice', 'education' => 'a school', 'travel' => 'travel', 'creative' => 'photography' );
        return $all[ $kind ] ?? 'local service';
    }

    /** Sample texts of the trade in place of the plain ones. */
    public static function copy( $kind ) {
        $i   = self::items( $kind );
        $out = array(
            'Our main service' => $i[0][0], 'Describe your main service here in one or two plain sentences.' => $i[0][1],
            'Second service' => $i[1][0], 'Describe another service people often ask about.' => $i[1][1],
            'Third service' => $i[2][0], 'Say who this service is for and what they get.' => $i[2][1],
            'Fourth service' => $i[3][0], 'Add the details people want to know before they call.' => $i[3][1],
            'Alex Carter' => 'Name here', 'Maya Singh' => 'Name here', 'Jonas Weber' => 'Name here', 'Lena Fischer' => 'Name here',
        );
        foreach ( array( 'Signature option' => 'A short line that describes this item and why people choose it.', 'Most popular' => 'Say what makes it special in one or two sentences.', 'New this season' => 'Add the details people ask about first.', 'For families' => 'Explain who it is for and what is included.', 'Quick and easy' => 'Keep this short. Link to a page with more.', 'Made to order' => 'Describe how to ask for something special.' ) as $name => $line ) {
            $it           = array_shift( $i );
            $out[ $line ] = $it[1];
            // Only as a heading: the same words are used elsewhere.
            $out[ 'h3:' . $name ] = $it[0];
        }
        $see = array( 'food' => 'See the menu', 'health' => 'Our treatments', 'professional' => 'Practice areas', 'education' => 'Our programs', 'travel' => 'See our tours', 'creative' => 'See the work' );
        return array_merge( $out, array( 'Our services' => $see[ $kind ] ?? 'Our services', 'A short introduction to this group of items.' => 'The things people ask us for most.' ) );
    }

    public static function picture( $kind, $shot ) {
        return AI_SITE_IMPORTER_URL . 'assets/sites/' . $kind . '-' . $shot . '.webp';
    }

    /**
     * Pictures, captions and links of a new website, for one section.
     *
     * @param int $at How many pictures the page has used so far.
     */
    public static function dress( $id, $html, $kind, &$at ) {
        $dir = AI_SITE_IMPORTER_PATH . 'assets/sites/' . $kind;
        if ( file_exists( $dir . '-wide.webp' ) ) {
            // Shot and which part of it to show, so that six cards show six different things.
            $row  = array( array( 'near', '50% 50%' ), array( 'side', '50% 50%' ), array( 'wide', '18% 60%' ), array( 'tall', '50% 60%' ), array( 'wide', '84% 60%' ), array( 'near', '8% 50%' ) );
            $wide = in_array( $id, array( 'hero-full', 'hero-scene' ), true );
            $html = preg_replace_callback( '/<img\b[^>]*\bsrc="data:image\/svg\+xml[^"]*"[^>]*>/', static function ( $m ) use ( $id, $kind, $wide, $row, &$at, $dir ) {
                if ( 'team' === $id ) {
                    return preg_replace( '/\bsrc="[^"]*"/', 'src="' . esc_attr( self::person() ) . '"', $m[0] );
                }
                if ( $wide && file_exists( $dir . '-hero.webp' ) ) {
                    return self::img( $m[0], self::picture( $kind, 'hero' ), 1800, 1000, '', true );
                }
                if ( 'hero-split' === $id || $wide ) {
                    return self::img( $m[0], self::picture( $kind, 'tall' ), 960, 1200, '', true );
                }
                $p = $row[ $at++ % 6 ];
                return self::img( $m[0], self::picture( $kind, $p[0] ), 'tall' === $p[0] ? 960 : ( 'wide' === $p[0] ? 1280 : 960 ), 'tall' === $p[0] ? 1200 : 800, '50% 50%' === $p[1] ? '' : $p[1] );
            }, $html );
            if ( 'page-title' === $id ) {
                $html = str_replace( '<div class="ais-s-ptitle__in">', '<img class="ais-s-ptitle__pic" src="' . esc_url( self::picture( $kind, 'wide' ) ) . '" alt="" width="1280" height="800" decoding="async"><div class="ais-s-ptitle__in">', $html );
            }
        }
        if ( 'services' === $id ) {
            $html = preg_replace( '~<span class="ais-s-services__tags">(?:<span>[^<]*</span>)*</span>~', '', $html );
        }
        if ( 'hscroll-gallery' === $id ) {
            foreach ( array( 'Featured', 'Highlight', 'Latest', 'Popular', 'Classic', 'Special' ) as $n => $word ) {
                $html = str_replace( '</b>' . $word . '<', '</b>' . esc_html( self::items( $kind )[ $n ][0] ) . '<', $html );
            }
        }
        return self::wire( $html );
    }

    private static function img( $tag, $src, $w, $h, $pos, $first = false ) {
        $tag = preg_replace( '/\s(?:src|width|height|loading)="[^"]*"/', '', $tag );
        $tag = preg_replace( '/\salt="[^"]*"/', ' alt=""', $tag );
        return str_replace( '<img', '<img src="' . esc_url( $src ) . '" width="' . $w . '" height="' . $h . '"' . ( $first ? ' fetchpriority="high"' : ' loading="lazy"' ) . ' decoding="async"' . ( $pos ? ' style="object-position:' . $pos . '"' : '' ), $tag );
    }

    /** A plain figure where the photo of a person goes. */
    private static function person() {
        $d = AI_Site_Importer_Builder::design();
        return 'data:image/svg+xml;utf8,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" width="520" height="620" viewBox="0 0 520 620"><rect width="520" height="620" fill="' . $d['accent'] . '" opacity=".13"/><g fill="' . $d['accent'] . '" opacity=".55"><circle cx="260" cy="250" r="92"/><path d="M60 620c8-140 92-216 200-216s192 76 200 216z"/></g></svg>' );
    }

    /**
     * Readable addresses, only when this server really answers them. A host that
     * cannot do it keeps the addresses with ?page_id, which work everywhere.
     */
    public static function addresses() {
        global $wp_rewrite;
        if ( '' !== (string) get_option( 'permalink_structure' ) ) {
            return true;
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        foreach ( array( '/%postname%/', '/index.php/%postname%/' ) as $way ) {
            $wp_rewrite->set_permalink_structure( $way );
            flush_rewrite_rules( true ); // Writes the .htaccess of an Apache or LiteSpeed host as well.
            $r = wp_remote_get( home_url( ( 0 === strpos( $way, '/index' ) ? '/index.php' : '' ) . '/wp-json/' ), array( 'timeout' => 8, 'sslverify' => false, 'redirection' => 2 ) );
            if ( is_wp_error( $r ) ) {
                // Some hosts do not let a site call itself. Then the written file has to be proof enough.
                $file = get_home_path() . '.htaccess';
                $ok   = '/%postname%/' === $way && got_mod_rewrite() && is_readable( $file ) && false !== strpos( (string) file_get_contents( $file ), 'RewriteRule . ' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            } else {
                $ok = 404 !== (int) wp_remote_retrieve_response_code( $r ) && false !== strpos( (string) wp_remote_retrieve_header( $r, 'content-type' ), 'json' );
            }
            if ( $ok ) {
                return true;
            }
        }
        $wp_rewrite->set_permalink_structure( '' );
        flush_rewrite_rules( true );
        return false;
    }

    /** While a website is made its links are written before its pages exist. */
    public static $making = false;

    /** Whether the page "about" simply lives at /about/. */
    public static function nice() {
        $way = (string) get_option( 'permalink_structure' );
        return '' !== $way && 0 !== strpos( $way, '/index.php' );
    }

    /** Without readable addresses the links of the new website carry the numbers of its pages. */
    public static function relink( array $made ) {
        $from = array();
        foreach ( array( 'about', 'services', 'contact' ) as $k ) {
            if ( ! empty( $made[ $k ] ) ) {
                $from[ '"' . esc_url( self::url( $k ) ) . '"' ] = '"' . esc_url( get_permalink( $made[ $k ] ) ) . '"';
            }
        }
        foreach ( $made as $id ) {
            $p = get_post( $id );
            if ( $p ) {
                wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => strtr( $p->post_content, $from ) ) ) );
            }
        }
        foreach ( array( 'header', 'footer' ) as $which ) {
            $part = AI_Site_Importer_Parts::get( $which, AI_Site_Importer_Chrome::SESSION );
            if ( ! empty( $part['html'] ) ) {
                AI_Site_Importer_Parts::save( $which, strtr( $part['html'], $from ), ! empty( $part['enabled'] ), AI_Site_Importer_Chrome::SESSION );
            }
        }
    }

    /** Address of a page of the website: its own, also when the plain address was taken. */
    public static function url( $slug ) {
        $p = get_option( 'smwp_site_profile', array() );
        $s = is_array( $p ) && isset( $p['slugs'][ $slug ] ) ? $p['slugs'][ $slug ] : $slug;
        if ( '' !== $s && ! self::$making && ! self::nice() && ( $page = get_page_by_path( $s ) ) ) {
            return get_permalink( $page );
        }
        return home_url( '' === $s ? '/' : '/' . $s . '/' );
    }

    /** Buttons without a target lead to the page that fits their words. */
    public static function wire( $html ) {
        return preg_replace_callback( '~(<a\b[^>]*\bhref=")#("[^>]*>)(.*?)(?=</a>)~s', static function ( $m ) {
            $t = strtolower( trim( wp_strip_all_tags( $m[3] ) ) );
            if ( false !== strpos( $m[1] . $m[2], '__logo' ) ) {
                $to = '';
            } elseif ( preg_match( '/team|about|story/', $t ) ) {
                $to = 'about';
            } elseif ( preg_match( '/learn more|service|see |view |our work|treatment|practice|program|all /', $t ) || false !== strpos( $m[1] . $m[2], 'services__row' ) || '' === $t ) {
                $to = 'services';
            } else {
                $to = 'contact';
            }
            return $m[1] . esc_url( self::url( $to ) ) . $m[2] . $m[3];
        }, $html ) ?? $html;
    }

    /** Header of a new website: initial, name, its pages and, where it helps, a line on top. */
    public static function header( $html, $brand, $city, $kind ) {
        $page = AI_Site_Importer_Builder::kinds()[ $kind ]['page'];
        $html = str_replace( '>Services</a>', '>' . esc_html( $page ) . '</a>', $html );
        $html = str_replace( 'class="ais-s-nav__brand"', 'class="ais-s-nav__brand" data-m="' . esc_attr( mb_strtoupper( mb_substr( trim( $brand ), 0, 1 ) ) ) . '"', $html );
        if ( in_array( $kind, array( 'general', 'health', 'professional', 'education', 'travel' ), true ) ) {
            $line = '<div class="ais-s-nav__strip"><div><span>' . AI_Site_Importer_Sections::ic( 'pin' ) . esc_html( '' === trim( $city ) ? 'Come and visit us' : 'In ' . trim( $city ) ) . '</span><span>' . AI_Site_Importer_Sections::ic( 'clock' ) . 'We answer within one working day</span><a href="' . esc_url( self::url( 'contact' ) ) . '">Ask a question</a></div></div>';
            $html = str_replace( '<div class="ais-s-nav__bar">', $line . '<div class="ais-s-nav__bar">', $html );
        }
        return $html;
    }

    /** Footer of a new website: only pages that exist. */
    public static function footer( $html, $brand, $city, $kind ) {
        $page = AI_Site_Importer_Builder::kinds()[ $kind ]['page'];
        $col  = static fn( $title, $rows ) => '<div class="ais-s-mfoot__col"><h4>' . esc_html( $title ) . '</h4><ul><li>' . implode( '</li><li>', $rows ) . '</li></ul></div>';
        $a    = static fn( $to, $t ) => '<a href="' . esc_url( self::url( $to ) ) . '">' . esc_html( $t ) . '</a>';
        $items = array_map( static fn( $i ) => $a( 'services', $i[0] ), array_slice( self::items( $kind ), 0, 4 ) );
        $cols = $col( 'Pages', array( $a( '', 'Home' ), $a( 'about', 'About' ), $a( 'services', $page ), $a( 'contact', 'Contact' ) ) )
            . $col( $page, $items )
            . $col( 'Talk to us', array( $a( 'contact', 'Send a message' ), 'Add your phone number', '<bdi data-smwp-d="address">' . esc_html( '' === trim( $city ) ? 'Add your address' : trim( $city ) ) . '</bdi>' ) );
        $html = preg_replace( '~(<div class="ais-s-mfoot__col">.*?</ul></div>)+(?=</div><div class="ais-s-mfoot__bar">)~s', str_replace( '$', '\$', $cols ), $html, 1 );
        $law  = get_privacy_policy_url();
        $html = preg_replace( '~<div class="ais-s-mfoot__bar">.*?</div>~s', '<div class="ais-s-mfoot__bar"><p>&copy; ' . gmdate( 'Y' ) . ' ' . str_replace( '$', '\$', esc_html( $brand ) ) . '</p>' . ( $law ? '<p><a href="' . esc_url( $law ) . '">Privacy</a></p>' : '' ) . '</div>', $html, 1 );
        $n    = mb_strlen( $brand );
        if ( $n < 23 && in_array( $kind, array( 'food', 'beauty', 'education', 'creative' ), true ) ) {
            $html = str_replace( '<div class="ais-s-mfoot__bar">', '<div class="ais-s-mfoot__big" aria-hidden="true" style="font-size:min(260px,calc((min(100vw,1200px) - 48px)/' . round( max( 5, $n ) * .62, 2 ) . '))">' . esc_html( $brand ) . '</div><div class="ais-s-mfoot__bar">', $html );
        }
        return self::wire( $html );
    }

    /* ---------------------------------------------------------------------
     * Phone, email and address: written once, shown everywhere
     * ------------------------------------------------------------------- */

    public static function register() {
        add_action( 'admin_post_smwp_details', static function () {
            check_admin_referer( 'smwp_details' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
            }
            $in = static fn( $k ) => sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
            $n  = self::save_details( array( 'phone' => $in( 'phone' ), 'email' => $in( 'email' ), 'address' => $in( 'address' ) ) );
            wp_safe_redirect( add_query_arg( array( 'page' => 'ai-site-importer', 'show' => 'site', 'details' => $n ), admin_url( 'admin.php' ) ) );
            exit;
        } );
    }

    public static function details() {
        $p = get_option( 'smwp_site_profile', array() );
        $d = is_array( $p ) && is_array( $p['details'] ?? null ) ? $p['details'] : array();
        return array_intersect_key( $d, array( 'phone' => 1, 'email' => 1, 'address' => 1 ) ) + array( 'phone' => '', 'email' => '', 'address' => '' );
    }

    /** What may be saved: a phone number has digits, an email is one. */
    public static function clean_details( array $d ) {
        $phone = trim( preg_replace( '/[^0-9+()\-\/. ]/', '', (string) ( $d['phone'] ?? '' ) ) );
        return array(
            'phone'   => strlen( preg_replace( '/\D/', '', $phone ) ) > 4 ? substr( $phone, 0, 40 ) : '',
            'email'   => sanitize_email( (string) ( $d['email'] ?? '' ) ),
            'address' => mb_substr( trim( (string) ( $d['address'] ?? '' ) ), 0, 160 ),
        );
    }

    /** Saves them and writes them on every page of the website, in its header and its footer. Returns how many places changed. */
    public static function save_details( array $d ) {
        $d = self::clean_details( $d );
        $p = get_option( 'smwp_site_profile', array() );
        $p = is_array( $p ) ? $p : array();
        $p['details'] = $d;
        update_option( 'smwp_site_profile', $p );
        $n = 0;
        foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 200, 'meta_key' => AI_Site_Importer_Builder::NATIVE ) ) as $page ) {
            $new = self::write( $page->post_content, $d );
            if ( $new !== $page->post_content ) {
                wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $new ) ) );
                ++$n;
            }
        }
        foreach ( array( 'header', 'footer' ) as $which ) {
            $part = AI_Site_Importer_Parts::get( $which, AI_Site_Importer_Chrome::SESSION );
            $new  = self::write( (string) ( $part['html'] ?? '' ), $d );
            if ( $new !== (string) ( $part['html'] ?? '' ) ) {
                AI_Site_Importer_Parts::save( $which, $new, ! empty( $part['enabled'] ), AI_Site_Importer_Chrome::SESSION );
                ++$n;
            }
        }
        if ( class_exists( 'AI_Site_Importer_Cache' ) && is_callable( array( 'AI_Site_Importer_Cache', 'clear' ) ) ) {
            AI_Site_Importer_Cache::clear();
        }
        return $n;
    }

    /** Puts the details where a page shows them. An empty one leaves the page as it is. */
    public static function write( $html, array $d ) {
        // First the places of a sample are marked, so that a later change finds them again.
        foreach ( array( 'phone' => 'Add your phone number|\+1 \(000\) 000-0000', 'email' => 'hello@example\.com', 'address' => '12 Main Street[^<]*|Add your address' ) as $k => $was ) {
            $html = preg_replace( '~(?<!data-smwp-d="' . $k . '")>(\s*)(' . $was . ')(\s*)<~', '>$1<bdi data-smwp-d="' . $k . '">$2</bdi>$3<', $html ) ?? $html;
        }
        $to = array( 'phone' => 'tel:' . preg_replace( '/(?!^\+)\D/', '', $d['phone'] ), 'email' => 'mailto:' . $d['email'], 'address' => '' );
        $html = preg_replace_callback( '~<a\b[^>]*>(?:(?!</a>).)*</a>|<bdi data-smwp-d="(\w+)">.*?</bdi>~s', static function ( $m ) use ( $d, $to ) {
            if ( '<bdi' === substr( $m[0], 0, 4 ) ) {
                $k = $m[1];
                return empty( $d[ $k ] ) ? $m[0] : '<bdi data-smwp-d="' . $k . '">' . ( $to[ $k ] ? '<a href="' . esc_attr( $to[ $k ] ) . '">' . esc_html( $d[ $k ] ) . '</a>' : esc_html( $d[ $k ] ) ) . '</bdi>';
            }
            if ( ! preg_match( '~<bdi data-smwp-d="(\w+)">~', $m[0], $b ) || empty( $d[ $b[1] ] ) ) {
                return $m[0];
            }
            $a = preg_replace_callback( '~<bdi data-smwp-d="\w+">.*?</bdi>~s', static fn() => '<bdi data-smwp-d="' . $b[1] . '">' . esc_html( $d[ $b[1] ] ) . '</bdi>', $m[0] );
            return $to[ $b[1] ] ? preg_replace( '~\bhref="[^"]*"~', 'href="' . esc_attr( $to[ $b[1] ] ) . '"', $a, 1 ) : $a;
        }, $html ) ?? $html;
        if ( $d['phone'] ) {
            $html = preg_replace( '~(<a\b[^>]*\bhref=")(?:[^"]*/contact[^"/]*/?|tel:[^"]*)("[^>]*>\s*Call us\s*</a>)~', '${1}' . esc_attr( $to['phone'] ) . '$2', $html ) ?? $html;
        }
        if ( $d['address'] ) {
            $html = preg_replace( '~(https://www\.google\.com/maps/search/\?api=1&(?:amp;)?query=)[^"]*~', '${1}' . rawurlencode( $d['address'] ), $html ) ?? $html;
        }
        return $html;
    }

    /** Samples that are still on the pages of the website: what, on which pages, where to change it. */
    public static function samples() {
        $parts = '';
        foreach ( array( 'header', 'footer' ) as $which ) {
            $p      = 'on' === AI_Site_Importer_Chrome::mode() ? AI_Site_Importer_Parts::get( $which, AI_Site_Importer_Chrome::SESSION ) : array();
            $parts .= (string) ( $p['html'] ?? '' );
        }
        $front = (int) get_option( 'page_on_front' );
        $pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 40, 'meta_key' => AI_Site_Importer_Builder::NATIVE, 'orderby' => 'menu_order date' ) );
        usort( $pages, static fn( $a, $b ) => ( $b->ID === $front ) <=> ( $a->ID === $front ) );
        $look = array(
            array( '/Add your phone number|\+1 \(000\)|hello@example\.com/', __( 'Phone and email', 'ai-site-importer' ), __( 'Write your own, so customers can reach you.', 'ai-site-importer' ) ),
            array( '/12 Main Street/', __( 'Address and opening hours', 'ai-site-importer' ), __( 'A made-up street is still shown.', 'ai-site-importer' ) ),
            array( '/Sample review/', __( 'Customer reviews', 'ai-site-importer' ), __( 'Paste what real customers said, or delete this part.', 'ai-site-importer' ) ),
            array( '/Sample prices/', __( 'Prices', 'ai-site-importer' ), __( 'Write your own, or delete this part.', 'ai-site-importer' ) ),
            array( '/Name here/', __( 'Names and photos of your team', 'ai-site-importer' ), __( 'Write who works with you, or delete this part.', 'ai-site-importer' ) ),
            array( '/days a week open for you|of prices agreed before we start|and you have our answer/', __( 'Numbers and promises', 'ai-site-importer' ), __( 'For example "6 days a week". Keep only what is true for you.', 'ai-site-importer' ) ),
            array( '~/assets/sites/~', __( 'Your own pictures', 'ai-site-importer' ), __( 'Ours may stay, but photos of your work say more.', 'ai-site-importer' ) ),
        );
        $out = array();
        foreach ( $look as $l ) {
            $on = array_values( array_filter( $pages, static fn( $p ) => (bool) preg_match( $l[0], $p->post_content ) ) );
            if ( ! $on && ! preg_match( $l[0], $parts ) ) {
                continue;
            }
            $names = array_map( static fn( $p ) => $p->post_title, array_slice( $on, 0, 3 ) );
            $out[] = array(
                'name' => $l[1],
                'why'  => $l[2] . ( $names ? ' ' . /* translators: %s: names of pages */ sprintf( __( 'On: %s.', 'ai-site-importer' ), implode( ', ', $names ) . ( count( $on ) > 3 ? '…' : '' ) ) : ' ' . __( 'In the footer.', 'ai-site-importer' ) ),
                'to'   => admin_url( 0 === strpos( $l[0], '/Add your' ) ? 'admin.php?page=ai-site-importer&show=site#smwp-det' : ( $on ? 'admin.php?page=ai-site-editor&post_id=' . $on[0]->ID : 'admin.php?page=ai-site-chrome' ) ),
            );
        }
        return $out;
    }

    /** Marks the page that is open in a shared header. */
    public static function current( $html ) {
        $here = trailingslashit( strtok( home_url( add_query_arg( array() ) ), '?' ) );
        $path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
        if ( '/' !== $path && '' !== $path ) {
            $here = trailingslashit( strtok( set_url_scheme( 'http://' . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '' ) ), '?' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        }
        return preg_replace_callback( '~<a\b(?![^>]*aria-current)([^>]*\bhref="([^"#?]+)"[^>]*)>~', static function ( $m ) use ( $here ) {
            return trailingslashit( set_url_scheme( $m[2] ) ) === set_url_scheme( $here ) && false === strpos( $m[1], '__brand' ) && false === strpos( $m[1], '__cta' ) ? '<a aria-current="page"' . $m[1] . '>' : $m[0];
        }, $html ) ?? $html;
    }
}
