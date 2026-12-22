<?php
/**
 * Effects runtime: small, self-contained, loaded only on pages that use it.
 *
 * Rules this file follows:
 * - A page with no effect markers gets nothing (0 bytes of CSS or JS).
 * - No library, no network request, no eval, no innerHTML. Text is only ever
 *   written with textContent, so nothing a visitor or editor types can run.
 * - Pointer effects work only with a mouse (hover + fine pointer) and only
 *   when "reduce motion" is off. One shared listener, throttled to one
 *   update per frame, and it touches only the element under the pointer.
 * - Scroll effects keep a list of elements that are on screen and update
 *   only those, with transform / opacity / clip-path (no layout work).
 * - Endless animations pause when scrolled out of view.
 * - Without JavaScript, with "reduce motion", or in the editor, every
 *   effect shows its normal final state and all content stays visible.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Effects {

    const MARKERS = array(
        'data-ais-spot', 'data-ais-tilt', 'data-ais-magnetic', 'data-ais-ripple', 'data-ais-words',
        'data-ais-flip', 'data-ais-accslider', 'data-ais-fxscrub', 'data-ais-pause', 'data-ais-fxloop', 'data-ais-billing',
    );

    public static function uses( $html ) {
        foreach ( self::MARKERS as $m ) {
            if ( false !== strpos( $html, $m ) ) {
                return true;
            }
        }
        return false;
    }

    /** Markup for <head>. Nothing in the editor: effects show their final state there. */
    public static function head( $html, $editing = false ) {
        if ( $editing || ! self::uses( $html ) ) {
            return '';
        }
        return '<style id="ais-fx">' . self::css() . '</style><script id="ais-fx-js">' . self::js() . '</script>';
    }

    /** "Pause motion" switch: stops looping animation. Printed by every runtime so it works site-wide. */
    public static function calm_css() {
        return '.ais-calm *,.ais-calm *::before,.ais-calm *::after{animation:none!important}.ais-calm [data-ais-marquee],.ais-calm .ais-fxm__row{overflow-x:auto}.ais-calm .ais-rip{display:none}';
    }

    private static function squash( $s ) {
        return trim( preg_replace( '/\s*\n\s*/', ' ', $s ) );
    }

    public static function css() {
        $css = <<<'CSS'
.ais-fx [data-ais-section]{overflow-x:clip}
.ais-fx [data-ais-words]{display:inline-grid;vertical-align:bottom}
.ais-fx [data-ais-words]>span{grid-area:1/1;opacity:0;transform:translateY(.45em);transition:opacity .45s ease,transform .6s cubic-bezier(.16,1,.3,1);pointer-events:none}
.ais-fx [data-ais-words]>span.is-on{opacity:1;transform:none;pointer-events:auto}
.ais-fx [data-ais-flip] .ais-fxflip__in{transition:transform .7s cubic-bezier(.16,1,.3,1)}
.ais-fx [data-ais-flip].is-flipped .ais-fxflip__in{transform:rotateY(180deg)}
@media(hover:hover) and (pointer:fine){.ais-fx [data-ais-flip]:hover .ais-fxflip__in{transform:rotateY(180deg)}}
.ais-fx [data-ais-spot]{--mx:50%;--my:50%}
.ais-fx [data-ais-spot]::before{opacity:0;transition:opacity .3s ease}
.ais-fx [data-ais-spot].is-hot::before{opacity:1}
.ais-fx [data-ais-tilt]{transition:transform .35s cubic-bezier(.16,1,.3,1);will-change:transform}
.ais-fx [data-ais-tilt].is-live{transition:transform .08s linear}
.ais-fx [data-ais-magnetic]{transition:transform .35s cubic-bezier(.16,1,.3,1)}
.ais-fx [data-ais-magnetic].is-live{transition:transform .1s linear}
.ais-fx [data-ais-ripple]{position:relative;overflow:hidden}
.ais-rip{position:absolute;border-radius:50%;background:currentColor;opacity:.28;transform:scale(0);pointer-events:none;animation:ais-rip .65s ease-out forwards}
@keyframes ais-rip{to{transform:scale(1);opacity:0}}
.ais-off,.ais-off *,.ais-off *::before,.ais-off *::after{animation-play-state:paused!important}
.ais-fxm__run.is-go{animation:ais-fxm var(--ais-dur,46s) linear infinite}
.ais-fxm__row[data-ais-fxloop=right] .ais-fxm__run.is-go{animation-direction:reverse}
.ais-fxm__row:hover .ais-fxm__run.is-go,.ais-fxm__row:focus-within .ais-fxm__run.is-go{animation-play-state:paused}
@keyframes ais-fxm{to{transform:translateX(-50%)}}
@media(prefers-reduced-motion:reduce){.ais-fxm__run.is-go{animation:none}.ais-rip{display:none}[data-ais-flip] .ais-fxflip__in{transition:none}}
CSS;
        return self::squash( $css ) . self::calm_css();
    }

    public static function js() {
        $js = <<<'JS'
(function(d,w){
var R=d.documentElement;R.classList.add("ais-fx");
var calm=false;try{calm=w.localStorage.getItem("ais-calm")==="1"}catch(e){}if(calm)R.classList.add("ais-calm");
var reduce=calm||!!(w.matchMedia&&w.matchMedia("(prefers-reduced-motion:reduce)").matches);
var fine=w.matchMedia&&w.matchMedia("(hover:hover) and (pointer:fine)").matches;
function q(s,r){return[].slice.call((r||d).querySelectorAll(s))}
function run(){
var io=("IntersectionObserver" in w)?new IntersectionObserver(function(en){en.forEach(function(x){x.target.classList.toggle("ais-off",!x.isIntersecting)})},{rootMargin:"80px"}):null;
q("[data-ais-pause]").forEach(function(e){if(io)io.observe(e)});
q("[data-ais-words]").forEach(function(e){
var list=(e.getAttribute("data-ais-words")||"").split("|").map(function(s){return s.trim()}).filter(Boolean);
if(list.length<2||reduce)return;
var first=e.textContent.trim();if(list.indexOf(first)<0)list.unshift(first);
e.textContent="";
var spans=list.map(function(t,i){var s=d.createElement("span");s.textContent=t;if(i===0)s.className="is-on";s.setAttribute("aria-hidden",i===0?"false":"true");e.appendChild(s);return s});
var i=0,vis=true;
if(io){new IntersectionObserver(function(en){vis=en[0].isIntersecting}).observe(e)}
setInterval(function(){if(!vis||d.hidden)return;spans[i].classList.remove("is-on");spans[i].setAttribute("aria-hidden","true");i=(i+1)%spans.length;spans[i].classList.add("is-on");spans[i].setAttribute("aria-hidden","false")},2400)});
q("[data-ais-flip]").forEach(function(c){
if(!c.hasAttribute("tabindex"))c.tabIndex=0;
function tog(){c.classList.toggle("is-flipped")}
c.addEventListener("click",function(e){if(e.target.closest("a,button"))return;tog()});
c.addEventListener("keydown",function(e){if(e.key==="Enter"||e.key===" "){if(e.target!==c)return;e.preventDefault();tog()}else if(e.key==="Escape"){c.classList.remove("is-flipped")}})});
q("[data-ais-accslider]").forEach(function(root){
var ps=q(".ais-fxacc__p",root);if(!ps.length)return;root.classList.add("is-live");
function open(k){ps.forEach(function(p,j){var on=j===k;p.classList.toggle("is-on",on);var b=p.querySelector(".ais-fxacc__h");if(b)b.setAttribute("aria-expanded",on?"true":"false")})}
ps.forEach(function(p,k){var b=p.querySelector(".ais-fxacc__h");if(!b)return;
b.addEventListener("click",function(){open(k)});
b.addEventListener("focus",function(){open(k)});
if(fine)p.addEventListener("mouseenter",function(){open(k)});
b.addEventListener("keydown",function(e){var m=e.key==="ArrowRight"||e.key==="ArrowDown"?1:e.key==="ArrowLeft"||e.key==="ArrowUp"?-1:0;if(!m)return;e.preventDefault();var n=(k+m+ps.length)%ps.length;open(n);ps[n].querySelector(".ais-fxacc__h").focus()})});
open(0)});
q("[data-ais-billing]").forEach(function(root){
var sw=root.querySelector("[data-ais-switch]");if(!sw)return;
var amts=q("[data-m]",root),per=q("[data-ais-per]",root);
function set(y){sw.setAttribute("aria-checked",y?"true":"false");root.classList.toggle("is-yearly",y);amts.forEach(function(a){a.textContent=a.getAttribute(y?"data-y":"data-m")});per.forEach(function(p){p.textContent=y?"per month, billed yearly":"per month"})}
sw.addEventListener("click",function(){set(sw.getAttribute("aria-checked")!=="true")});set(false)});
q("[data-ais-fxloop]").forEach(function(row){
var set=row.firstElementChild;if(!set||reduce||row.querySelector(".ais-fxm__run"))return;
var run=d.createElement("div");run.className="ais-fxm__run";row.appendChild(run);run.appendChild(set);
var clone=set.cloneNode(true);clone.setAttribute("aria-hidden","true");q("a,button,input,[tabindex]",clone).forEach(function(x){x.tabIndex=-1});run.appendChild(clone);
var n=set.children.length||4;run.style.setProperty("--ais-dur",(n*(+row.getAttribute("data-ais-secs")||9))+"s");run.classList.add("is-go");row.classList.add("is-live")});
if(!reduce){
q("[data-ais-ripple]").forEach(function(b){b.addEventListener("pointerdown",function(e){var r=b.getBoundingClientRect(),s=Math.max(r.width,r.height)*2,x=d.createElement("span");x.className="ais-rip";x.style.cssText="width:"+s+"px;height:"+s+"px;left:"+(e.clientX-r.left-s/2)+"px;top:"+(e.clientY-r.top-s/2)+"px";b.appendChild(x);x.addEventListener("animationend",function(){x.remove()})},{passive:true})})}
if(fine&&!reduce&&q("[data-ais-spot],[data-ais-tilt],[data-ais-magnetic]").length){
var cur=null,ev=null,tick=false;
function clear(e){if(!e)return;e.classList.remove("is-hot","is-live");if(e.hasAttribute("data-ais-tilt")||e.hasAttribute("data-ais-magnetic"))e.style.transform=""}
function frame(){tick=false;if(!ev)return;var t=ev.target.closest&&ev.target.closest("[data-ais-spot],[data-ais-tilt],[data-ais-magnetic]");
if(t!==cur){clear(cur);cur=t}
if(!t)return;var r=t.getBoundingClientRect(),x=ev.clientX-r.left,y=ev.clientY-r.top;
if(t.hasAttribute("data-ais-spot")){t.style.setProperty("--mx",x+"px");t.style.setProperty("--my",y+"px");t.classList.add("is-hot")}
if(t.hasAttribute("data-ais-tilt")){var px=x/r.width-.5,py=y/r.height-.5;t.classList.add("is-live");t.style.transform="perspective(900px) rotateX("+(-py*10).toFixed(2)+"deg) rotateY("+(px*10).toFixed(2)+"deg) translateZ(0)"}
if(t.hasAttribute("data-ais-magnetic")){var mx=(x-r.width/2)*.22,my=(y-r.height/2)*.3;t.classList.add("is-live");t.style.transform="translate("+mx.toFixed(1)+"px,"+my.toFixed(1)+"px)"}}
d.addEventListener("pointermove",function(e){if(e.pointerType&&e.pointerType!=="mouse")return;ev=e;if(!tick){tick=true;requestAnimationFrame(frame)}},{passive:true});
R.addEventListener("mouseleave",function(){ev=null;clear(cur);cur=null});
w.addEventListener("blur",function(){ev=null;clear(cur);cur=null})}
var sc=q("[data-ais-fxscrub]");
if(sc.length&&!reduce){
var live=[],busy=false;
function upd(){busy=false;var vh=w.innerHeight;live.forEach(function(e){var r=e.getBoundingClientRect(),k=e.getAttribute("data-ais-fxscrub")==="clip"?.85:.95,p=Math.max(0,Math.min(1,(vh*k-r.top)/(vh*.55)));e.style.setProperty("--ais-s",p.toFixed(3))})}
function sch(){if(!busy){busy=true;requestAnimationFrame(upd)}}
if("IntersectionObserver" in w){var so=new IntersectionObserver(function(en){en.forEach(function(x){var i=live.indexOf(x.target);if(x.isIntersecting){if(i<0)live.push(x.target)}else{if(i>=0)live.splice(i,1);x.target.style.setProperty("--ais-s",x.boundingClientRect.top<0?"1":"0")}});sch()},{rootMargin:"20% 0px 20% 0px"});sc.forEach(function(e){e.style.setProperty("--ais-s","0");so.observe(e)});w.addEventListener("scroll",sch,{passive:true});w.addEventListener("resize",sch)}}
}
if(d.readyState==="loading")d.addEventListener("DOMContentLoaded",run);else run();
})(document,window);
JS;
        return self::squash( $js );
    }
}
