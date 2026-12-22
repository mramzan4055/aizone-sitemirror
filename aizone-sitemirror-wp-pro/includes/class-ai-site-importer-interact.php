<?php
/**
 * Interact runtime: filters, countdown, coverflow, step form, sliding menu
 * pill, scroll-linked lines and a "pause motion" switch.
 *
 * Same rules as the Effects runtime:
 * - A page with none of these markers gets nothing (0 bytes of script).
 * - No library, no network request, no eval, no innerHTML. Text is written
 *   with textContent only, and values from attributes are never run as code.
 * - Scroll work reads first, writes after, and touches only elements that
 *   are on screen. Values are written only when they change.
 * - Without JavaScript, with "reduce motion", or in the editor, every
 *   section shows all its content in a usable, final state.
 *
 * Also here: the small "kit" of ready-made button / text / surface classes
 * (ais-k-*). Only the rules for classes that are really used on the page
 * are printed.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Interact {

    const MARKERS = array(
        'data-ais-glide', 'data-ais-filter', 'data-ais-countdown', 'data-ais-cover', 'data-ais-wizard', 'data-ais-trace', 'data-ais-calm',
    );

    /** Hook-up: the step form posts to its own form id so entries keep every field. */
    public static function register() {
        add_filter( 'ai_site_importer_form_configs', array( __CLASS__, 'form_configs' ) );
    }

    public static function form_configs( $configs ) {
        if ( ! isset( $configs['quote'] ) ) {
            $configs['quote'] = array(
                'title'         => __( 'Quote request', 'ai-site-importer' ),
                'email_subject' => __( 'New quote request', 'ai-site-importer' ),
                'success'       => __( 'Thank you! We have your request and will send a clear quote within one business day.', 'ai-site-importer' ),
                'fields'        => array(
                    'ais_subject'  => array( 'label' => __( 'What do you need', 'ai-site-importer' ), 'required' => false, 'type' => 'text' ),
                    'ais_budget'   => array( 'label' => __( 'Budget', 'ai-site-importer' ), 'required' => false, 'type' => 'text' ),
                    'ais_timeline' => array( 'label' => __( 'Timeline', 'ai-site-importer' ), 'required' => false, 'type' => 'text' ),
                    'ais_message'  => array( 'label' => __( 'Details', 'ai-site-importer' ), 'required' => true, 'type' => 'textarea' ),
                    'ais_name'     => array( 'label' => __( 'Name', 'ai-site-importer' ), 'required' => true, 'type' => 'text' ),
                    'ais_email'    => array( 'label' => __( 'Email', 'ai-site-importer' ), 'required' => true, 'type' => 'email' ),
                ),
            );
        }
        return $configs;
    }

    public static function uses( $html ) {
        foreach ( self::MARKERS as $m ) {
            if ( false !== strpos( $html, $m ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Markup for <head>. In the editor only the kit styles are printed, so
     * what the editor sees looks right while nothing moves or filters.
     */
    public static function head( $html, $editing = false ) {
        $out = self::kit_css_tag( $html );
        if ( $editing || ! self::uses( $html ) ) {
            return $out;
        }
        return $out . '<style id="ais-ix">' . self::css() . '</style><script id="ais-ix-js">' . self::js() . '</script>';
    }

    private static function squash( $s ) {
        return trim( preg_replace( '/\s*\n\s*/', ' ', $s ) );
    }

    /* ---------------------------------------------------------------------
     * The kit: classes an editor can put on any button, heading or card.
     * ------------------------------------------------------------------- */

    public static function kit() {
        $acc = 'var(--ais-accent,#ea580c)';
        $dk  = 'var(--ais-accent-dark,#c2410c)';
        $mo  = 'html:not(.ais-calm) ';
        return array(
            'shimmer'  => '.ais-k-shimmer{position:relative;overflow:hidden;isolation:isolate}'
                . '.ais-k-shimmer::after{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(105deg,transparent 35%,rgba(255,255,255,.38) 50%,transparent 65%);transform:translateX(-120%)}'
                . '@media(prefers-reduced-motion:no-preference){' . $mo . '.ais-k-shimmer::after{animation:ais-k-sh 3.2s ease-in-out infinite}}'
                . '@keyframes ais-k-sh{0%,55%{transform:translateX(-120%)}100%{transform:translateX(120%)}}',
            'rainbow'  => '.ais-k-rainbow{position:relative;overflow:hidden;isolation:isolate;border:0!important;background:#111827;color:#fff}'
                . '.ais-k-rainbow::before{content:"";position:absolute;inset:-60%;z-index:-2;background:conic-gradient(#f43f5e,#f59e0b,#22c55e,#06b6d4,#6366f1,#d946ef,#f43f5e)}'
                . '.ais-k-rainbow::after{content:"";position:absolute;inset:2px;z-index:-1;border-radius:inherit;background:#111827}'
                . '@media(prefers-reduced-motion:no-preference){' . $mo . '.ais-k-rainbow::before{animation:ais-k-spin 5s linear infinite}}'
                . '@keyframes ais-k-spin{to{transform:rotate(360deg)}}',
            'beam'     => '.ais-k-beam{--k-bg:#fff;position:relative;overflow:hidden;isolation:isolate;border-radius:18px}'
                . '.ais-k-beam::before{content:"";position:absolute;inset:-100%;z-index:-2;background:conic-gradient(from 0deg,transparent 0 68%,' . $acc . ' 84%,transparent 100%)}'
                . '.ais-k-beam::after{content:"";position:absolute;inset:2px;z-index:-1;border-radius:16px;background:var(--k-bg)}'
                . '@media(prefers-reduced-motion:no-preference){' . $mo . '.ais-k-beam::before{animation:ais-k-spin 6s linear infinite}}'
                . '@keyframes ais-k-spin{to{transform:rotate(360deg)}}',
            'roll'     => '.ais-k-roll{position:relative;display:inline-block;overflow:hidden;vertical-align:middle}'
                . '.ais-k-roll>span{display:block;transition:transform .35s cubic-bezier(.16,1,.3,1)}'
                . '.ais-k-roll::after{content:attr(data-t);position:absolute;left:0;right:0;top:100%;text-align:center;transition:transform .35s cubic-bezier(.16,1,.3,1)}'
                . '.ais-k-roll:hover>span,.ais-k-roll:focus-visible>span{transform:translateY(-100%)}.ais-k-roll:hover::after,.ais-k-roll:focus-visible::after{transform:translateY(-100%)}'
                . '@media(prefers-reduced-motion:reduce){.ais-k-roll>span,.ais-k-roll::after{transition:none}}',
            'glow'     => '.ais-k-glow{transition:box-shadow .3s ease,transform .3s ease}'
                . '.ais-k-glow:hover,.ais-k-glow:focus-visible{box-shadow:0 0 0 4px rgba(var(--ais-accent-rgb,234,88,12),.2),0 12px 36px -8px rgba(var(--ais-accent-rgb,234,88,12),.55);transform:translateY(-2px)}'
                . '@media(prefers-reduced-motion:reduce){.ais-k-glow{transition:none}.ais-k-glow:hover{transform:none}}',
            'gradtext' => '.ais-k-gradtext{background:linear-gradient(100deg,' . $acc . ',#db2777,#7c3aed,' . $acc . ');background-size:240% 100%;-webkit-background-clip:text;background-clip:text;color:transparent;-webkit-text-fill-color:transparent}'
                . '@media(prefers-reduced-motion:no-preference){' . $mo . '.ais-k-gradtext{animation:ais-k-gt 7s linear infinite}}'
                . '@keyframes ais-k-gt{to{background-position:240% 0}}',
            'shine'    => '.ais-k-shine{--k-c:#64748b;background:linear-gradient(105deg,var(--k-c) 38%,#fff 50%,var(--k-c) 62%);background-size:260% 100%;background-position:120% 0;-webkit-background-clip:text;background-clip:text;color:transparent;-webkit-text-fill-color:transparent}'
                . '@media(prefers-reduced-motion:no-preference){' . $mo . '.ais-k-shine{animation:ais-k-shn 3.4s ease-in-out infinite}}'
                . '@media(prefers-reduced-motion:reduce){.ais-k-shine{background:none;color:var(--k-c);-webkit-text-fill-color:currentColor}}'
                . '@keyframes ais-k-shn{0%{background-position:120% 0}60%,100%{background-position:-20% 0}}',
            'ul'       => '.ais-k-ul{background:linear-gradient(currentColor,currentColor) 0 100%/0 2px no-repeat;transition:background-size .4s cubic-bezier(.16,1,.3,1);padding-bottom:3px;text-decoration:none}'
                . '.ais-k-ul:hover,.ais-k-ul:focus-visible{background-size:100% 2px}'
                . '@media(prefers-reduced-motion:reduce){.ais-k-ul{transition:none}}',
            'glass'    => '.ais-k-glass{background:rgba(255,255,255,.62);border:1px solid rgba(255,255,255,.55);box-shadow:0 10px 40px -12px rgba(15,23,42,.25)}'
                . '@supports((backdrop-filter:blur(1px)) or (-webkit-backdrop-filter:blur(1px))){.ais-k-glass{-webkit-backdrop-filter:blur(14px) saturate(1.4);backdrop-filter:blur(14px) saturate(1.4);background:rgba(255,255,255,.4)}}',
            'grain'    => '.ais-k-grain{position:relative}'
                . '.ais-k-grain::after{content:"";position:absolute;inset:0;pointer-events:none;opacity:.14;background-image:url("data:image/svg+xml;utf8,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'160\' height=\'160\'%3E%3Cfilter id=\'n\'%3E%3CfeTurbulence type=\'fractalNoise\' baseFrequency=\'.9\' numOctaves=\'2\' stitchTiles=\'stitch\'/%3E%3C/filter%3E%3Crect width=\'100%25\' height=\'100%25\' filter=\'url(%23n)\'/%3E%3C/svg%3E")}',
        );
    }

    private static function kit_css_tag( $html ) {
        if ( false === strpos( $html, 'ais-k-' ) ) {
            return '';
        }
        $kit = self::kit();
        $css = '';
        $seen = array();
        foreach ( $kit as $name => $rules ) {
            if ( preg_match( '/\bais-k-' . preg_quote( $name, '/' ) . '(?![a-z0-9-])/', $html ) ) {
                // Two rules share one keyframe name; print each @keyframes block once.
                $rules = preg_replace_callback( '/@keyframes (ais-k-[a-z]+)\{.*?\}\}/', function ( $m ) use ( &$seen ) {
                    $n = $m[1];
                    if ( isset( $seen[ $n ] ) ) {
                        return '';
                    }
                    $seen[ $n ] = true;
                    return $m[0];
                }, $rules );
                $css .= $rules;
            }
        }
        return '' === $css ? '' : '<style id="ais-kit">' . $css . '</style>';
    }

    /* ---------------------------------------------------------------------
     * Runtime
     * ------------------------------------------------------------------- */

    public static function css() {
        return self::squash( AI_Site_Importer_Effects::calm_css() );
    }

    public static function js() {
        $js = <<<'JS'
(function(d,w){
var R=d.documentElement,calm=false;
try{calm=w.localStorage.getItem("ais-calm")==="1"}catch(e){}
var reduce=calm||!!(w.matchMedia&&w.matchMedia("(prefers-reduced-motion:reduce)").matches);
if(calm)R.classList.add("ais-calm");
R.classList.add("ais-ix");
function q(s,r){return[].slice.call((r||d).querySelectorAll(s))}
function pad(n){return(n<10?"0":"")+n}
function fmt(t,o){return String(t).replace(/\{(\w+)\}/g,function(m,k){return o.hasOwnProperty(k)?o[k]:m})}
function run(){
q("[data-ais-calm]").forEach(function(b){
var t=b.querySelector("[data-ais-calm-t]");
function paint(){b.setAttribute("aria-pressed",calm?"true":"false");if(t)t.textContent=calm?(b.getAttribute("data-on")||"Motion paused"):(b.getAttribute("data-off")||"Pause motion")}
paint();
b.addEventListener("click",function(){var ok=true;calm=!calm;try{w.localStorage.setItem("ais-calm",calm?"1":"0")}catch(e){ok=false}R.classList.toggle("ais-calm",calm);paint();if(ok)w.location.reload()})});
q("[data-ais-glide]").forEach(function(nav){
var links=q("a",nav).filter(function(a){return!a.hasAttribute("data-ais-noglide")}),cur=null;
if(!links.length)return;
links.forEach(function(a){if(a.getAttribute("aria-current")==="page"||(a.host===w.location.host&&a.pathname===w.location.pathname&&!a.hash))cur=a});
function to(a){if(!a){nav.classList.remove("is-glide");return}nav.style.setProperty("--gx",a.offsetLeft+"px");nav.style.setProperty("--gw",a.offsetWidth+"px");nav.classList.add("is-glide")}
function home(){to(cur)}
links.forEach(function(a){a.addEventListener("pointerenter",function(e){if(e.pointerType==="mouse")to(a)});a.addEventListener("focus",function(){to(a)})});
nav.addEventListener("pointerleave",home);
nav.addEventListener("focusout",function(e){if(!e.relatedTarget||!nav.contains(e.relatedTarget))home()});
home();
requestAnimationFrame(function(){nav.classList.add("is-ready")});
if("ResizeObserver" in w){var t=0;new ResizeObserver(function(){cancelAnimationFrame(t);t=requestAnimationFrame(home)}).observe(nav)}});
q("[data-ais-filter]").forEach(function(root){
var chips=q("[data-ais-chip]",root),items=q("[data-ais-cat]",root),out=root.querySelector("[data-ais-fcount]"),none=root.querySelector("[data-ais-fempty]"),inp=root.querySelector("[data-ais-fsearch]"),cat="all",term="";
function apply(){var n=0;items.forEach(function(it){var okc=cat==="all"||(" "+it.getAttribute("data-ais-cat")+" ").indexOf(" "+cat+" ")>-1,okt=!term||it.textContent.toLowerCase().indexOf(term)>-1,show=okc&&okt;if(it.hidden===show)it.hidden=!show;if(show)n++});
if(out)out.textContent=fmt(out.getAttribute("data-fmt")||"Showing {n} of {t}",{n:n,t:items.length});
if(none)none.hidden=n>0}
chips.forEach(function(c){c.addEventListener("click",function(){cat=c.getAttribute("data-ais-chip")||"all";chips.forEach(function(x){var on=x===c;x.setAttribute("aria-pressed",on?"true":"false");x.classList.toggle("is-on",on)});root.classList.add("is-used");apply()})});
if(inp)inp.addEventListener("input",function(){term=inp.value.trim().toLowerCase();root.classList.add("is-used");apply()});
root.classList.add("is-live");apply()});
q("[data-ais-countdown]").forEach(function(el){
var t=Date.parse(el.getAttribute("data-ais-countdown"));if(isNaN(t))return;
var u={d:el.querySelector('[data-u="d"]'),h:el.querySelector('[data-u="h"]'),m:el.querySelector('[data-u="m"]'),s:el.querySelector('[data-u="s"]')},sr=el.querySelector("[data-cd-sr]"),end=el.querySelector("[data-cd-end]"),lastMin=-1,vis=true,timer=0;
function set(k,v){if(u[k]){var s=pad(v);if(u[k].textContent!==s)u[k].textContent=s}}
function tick(){var ms=t-Date.now();if(ms<=0){ms=0;el.classList.add("is-ended");if(end)end.hidden=false;clearInterval(timer)}
var s=Math.floor(ms/1000),dd=Math.floor(s/86400),hh=Math.floor(s%86400/3600),mm=Math.floor(s%3600/60);
set("d",dd);set("h",hh);set("m",mm);set("s",s%60);
if(sr&&(mm!==lastMin||!ms)){lastMin=mm;sr.textContent=ms?fmt(sr.getAttribute("data-fmt")||"{d} days, {h} hours, {m} minutes left",{d:dd,h:hh,m:mm}):(sr.getAttribute("data-done")||"Finished")}}
function go(){clearInterval(timer);tick();if(t>Date.now())timer=setInterval(function(){if(vis&&!d.hidden)tick()},1000)}
if("IntersectionObserver" in w){new IntersectionObserver(function(en){vis=en[0].isIntersecting;if(vis)tick()}).observe(el)}
go()});
q("[data-ais-cover]").forEach(function(root){
var rail=root.querySelector(".ais-cf__rail"),items=q(".ais-cf__i",root);if(!rail||items.length<2)return;
var cx=[],wd=1,busy=false,cur=0;
function measure(){cx=items.map(function(i){return i.offsetLeft+i.offsetWidth/2});wd=items[0].offsetWidth||1}
function paint(){busy=false;var c=rail.scrollLeft+rail.clientWidth/2,best=0,bd=1e9;
items.forEach(function(it,k){var dd=(cx[k]-c)/wd,a=Math.abs(dd);if(a<bd){bd=a;best=k}dd=Math.max(-2.5,Math.min(2.5,dd));var sd=dd.toFixed(2);if(it.__d!==sd){it.__d=sd;it.style.setProperty("--d",sd);it.style.setProperty("--a",Math.abs(dd).toFixed(2))}});
if(best!==cur||!root.__c){cur=best;root.__c=1;items.forEach(function(it,k){it.classList.toggle("is-c",k===best)})}}
function sch(){if(!busy){busy=true;requestAnimationFrame(paint)}}
function go(k){k=Math.max(0,Math.min(items.length-1,k));rail.scrollTo({left:cx[k]-rail.clientWidth/2,behavior:reduce?"auto":"smooth"})}
measure();rail.scrollLeft=cx[Math.floor(items.length/2)]-rail.clientWidth/2;paint();
rail.addEventListener("scroll",sch,{passive:true});
q("[data-ais-cf]",root).forEach(function(b){b.addEventListener("click",function(){go(cur+(b.getAttribute("data-ais-cf")==="next"?1:-1))})});
rail.addEventListener("keydown",function(e){if(e.key==="ArrowRight"){e.preventDefault();go(cur+1)}else if(e.key==="ArrowLeft"){e.preventDefault();go(cur-1)}});
if("ResizeObserver" in w){new ResizeObserver(function(){measure();sch()}).observe(rail)}
root.classList.add("is-live")});
q("[data-ais-wizard]").forEach(function(form){
var steps=q(".ais-wz__step",form);if(steps.length<2)return;
var i=0,bar=form.querySelector("[data-wz-bar]"),lab=form.querySelector("[data-wz-label]"),back=form.querySelector('[data-wz="back"]'),nxt=form.querySelector('[data-wz="next"]'),sub=form.querySelector('[data-wz="send"]'),done=form.querySelector("[data-wz-done]"),msg=form.querySelector("[data-wz-msg]"),again=form.querySelector('[data-wz="again"]');
function show(k,focus){i=Math.max(0,Math.min(steps.length-1,k));steps.forEach(function(s,j){s.hidden=j!==i});
if(bar)bar.style.setProperty("--wz",((i+1)/steps.length).toFixed(3));
if(lab)lab.textContent=fmt(lab.getAttribute("data-fmt")||"Step {n} of {t}",{n:i+1,t:steps.length});
if(back)back.hidden=i===0;if(nxt)nxt.hidden=i===steps.length-1;if(sub)sub.hidden=i!==steps.length-1;
if(focus){var f=steps[i].querySelector("input,textarea,select");if(f)f.focus({preventScroll:true})}}
function okStep(){var f=q("input,textarea,select",steps[i]);for(var j=0;j<f.length;j++){if(!f[j].checkValidity()){f[j].reportValidity();return false}}return true}
function next(){if(okStep())show(i+1,true)}
form.classList.add("is-live");show(0,false);
if(nxt)nxt.addEventListener("click",next);
if(back)back.addEventListener("click",function(){show(i-1,true)});
form.addEventListener("submit",function(e){if(i<steps.length-1){e.preventDefault();e.stopImmediatePropagation();next()}},true);
var st=form.querySelectorAll(".ais-form-status");st=st[st.length-1];
if(st&&"MutationObserver" in w){new MutationObserver(function(){if(st.classList.contains("ais-form-status--ok")&&st.textContent){form.classList.add("is-done");if(msg)msg.textContent=st.textContent;if(done){done.hidden=false;var h=done.querySelector("[tabindex]");if(h)h.focus({preventScroll:true})}}}).observe(st,{attributes:true,childList:true,characterData:true,subtree:true})}
if(again)again.addEventListener("click",function(){form.classList.remove("is-done");if(done)done.hidden=true;q('input[type="radio"]',form).forEach(function(r){r.checked=false});if(st){st.textContent="";st.className="ais-form-status"}show(0,true)})});
var tr=q("[data-ais-trace]");
if(tr.length&&!reduce){
var live=[],busy2=false;
function put(e,p,v){var s=v.toFixed(3);if(e["_"+p]!==s){e["_"+p]=s;e.style.setProperty(p,s)}}
function items(e){return e.__its||(e.__its=q("[data-ais-bi]",e))}
function upd(){busy2=false;var vh=w.innerHeight,data=live.map(function(e){var o={r:e.getBoundingClientRect()};if(e.getAttribute("data-ais-trace")==="beam")o.i=items(e).map(function(x){return x.getBoundingClientRect().top});return o});
live.forEach(function(e,n){var o=data[n],r=o.r;
if(e.getAttribute("data-ais-trace")==="beam"){put(e,"--ais-bp",Math.max(0,Math.min(1,(vh*.6-r.top)/(r.height||1))));items(e).forEach(function(x,j){x.classList.toggle("is-on",o.i[j]<vh*.6)})}
else{put(e,"--ais-dp",Math.max(0,Math.min(1,(vh-r.top)/(vh+r.height))))}})}
function sch(){if(!busy2&&live.length){busy2=true;requestAnimationFrame(upd)}}
function rest(e,above){var k=e.getAttribute("data-ais-trace");if(k==="beam"){put(e,"--ais-bp",above?1:0);items(e).forEach(function(x){x.classList.toggle("is-on",above)})}else put(e,"--ais-dp",above?1:0)}
if("IntersectionObserver" in w){var io=new IntersectionObserver(function(en){en.forEach(function(x){var k=live.indexOf(x.target);if(x.isIntersecting){if(k<0)live.push(x.target)}else{if(k>=0)live.splice(k,1);rest(x.target,x.boundingClientRect.top<0)}});sch()},{rootMargin:"10% 0px 10% 0px"});
tr.forEach(function(e){e.classList.add("is-tracking");rest(e,false);io.observe(e)});
w.addEventListener("scroll",sch,{passive:true});w.addEventListener("resize",sch)}}
}
if(d.readyState==="loading")d.addEventListener("DOMContentLoaded",run);else run();
})(document,window);
JS;
        return self::squash( $js );
    }
}
