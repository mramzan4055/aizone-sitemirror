<?php
/**
 * Motion for pages made with SiteMirror (15.0.0).
 *
 * One small stylesheet and one small script, printed only on a page that
 * actually uses a motion attribute. No library, no network request.
 *
 *  data-ais-animate="fade-up|fade-in|slide-left|slide-right|zoom-in|blur-in|rise|flip"
 *      plays once when the element scrolls into view.
 *      data-ais-delay="200" (ms) and data-ais-stagger on a parent
 *      (its children come in one after another).
 *  data-ais-split="words"      headline words rise in one by one.
 *  data-ais-scrub              words light up as the paragraph scrolls past.
 *  data-ais-count="1200"       number counts up (data-ais-suffix="+").
 *  data-ais-parallax="0.15"    moves slower or faster than the page.
 *  data-ais-scene              a full-screen scene that stays pinned while
 *                              you scroll. Sets --ais-p (0 to 1); children
 *                              marked data-ais-step take turns.
 *  data-ais-hscroll            a pinned scene where the track slides sideways.
 *  data-ais-marquee            a band that scrolls by itself.
 *  data-ais-header             shrinks once the page is scrolled.
 *
 * Without JavaScript, or with "reduce motion" on, everything is simply
 * visible and in normal flow. Nothing is hidden unless the script ran.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Motion {

    const MARKERS = array( 'data-ais-animate', 'data-ais-split', 'data-ais-scrub', 'data-ais-count', 'data-ais-parallax', 'data-ais-scene', 'data-ais-hscroll', 'data-ais-marquee', 'data-ais-header', 'data-ais-slider', 'data-ais-tabs', 'data-ais-lightbox', 'data-ais-compare', 'data-ais-dismiss', 'data-ais-video' );

    public static function uses( $html ) {
        foreach ( self::MARKERS as $m ) {
            if ( false !== strpos( $html, $m ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Markup for <head>. In the editor nothing is hidden or pinned, so every
     * element can be selected and edited.
     */
    public static function head( $html, $editing = false ) {
        // In the editor a section can be added at any moment, so it is always there.
        if ( ! $editing && ! self::uses( $html ) ) {
            return '';
        }
        if ( $editing ) {
            return '<style id="ais-motion">[data-ais-animate],[data-ais-step],[data-ais-split] .ais-w,[data-ais-scrub] .ais-w{opacity:1!important;transform:none!important;filter:none!important}'
                . '[data-ais-scene],[data-ais-hscroll]{height:auto!important}.ais-scene__stage,.ais-h__stage{position:relative!important;height:auto!important;min-height:60vh}'
                . '[data-ais-compare]{position:relative;overflow:hidden}[data-ais-compare] img{display:block;width:100%;height:100%;object-fit:cover}[data-ais-compare] [data-ais-after]{position:absolute;inset:0;clip-path:inset(0 calc(100% - var(--ais-c,50%)) 0 0)}[data-ais-compare] :is(input,i){display:none}'
                . '[data-ais-step]{position:relative!important;inset:auto!important}.ais-h__track{transform:none!important;flex-wrap:wrap}</style>';
        }
        return '<style id="ais-motion">' . self::css() . '</style><script id="ais-motion-js">' . self::js() . '</script>';
    }

    public static function css() {
        $e = 'cubic-bezier(.16,1,.3,1)';
        return
        // Everything below only applies once the script has run (.ais-js).
        '.ais-js [data-ais-section]{overflow-x:clip}'
        . '.ais-js [data-ais-animate]{opacity:0;transition:opacity .8s ease,transform .9s ' . $e . ',filter .8s ease;will-change:opacity,transform}'
        . '.ais-js [data-ais-animate="fade-up"]{transform:translateY(40px)}'
        . '.ais-js [data-ais-animate="rise"]{transform:translateY(90px)}'
        . '.ais-js [data-ais-animate="slide-left"]{transform:translateX(64px)}'
        . '.ais-js [data-ais-animate="slide-right"]{transform:translateX(-64px)}'
        . '.ais-js [data-ais-animate="zoom-in"]{transform:scale(.9)}'
        . '.ais-js [data-ais-animate="blur-in"]{filter:blur(14px);transform:scale(1.03)}'
        . '.ais-js [data-ais-animate="flip"]{transform:perspective(900px) rotateX(24deg) translateY(30px);transform-origin:50% 100%}'
        . '.ais-js [data-ais-animate].ais-animated{opacity:1;transform:none;filter:none}'
        // Split headline.
        . '[data-ais-split] .ais-w,[data-ais-scrub] .ais-w{display:inline-block}'
        . '.ais-js [data-ais-split] .ais-w{opacity:0;transform:translateY(.7em);transition:opacity .7s ease,transform .8s ' . $e . ';transition-delay:calc(var(--i,0)*55ms)}'
        . '.ais-js [data-ais-split].ais-animated .ais-w{opacity:1;transform:none}'
        . '.ais-js [data-ais-scrub] .ais-w{opacity:.18;transition:opacity .25s ease}.ais-js [data-ais-scrub] .ais-w.on{opacity:1}'
        // Scenes.
        . '.ais-js [data-ais-scene]{position:relative;height:var(--ais-scene,300vh)}'
        . '.ais-js .ais-scene__stage{position:sticky;top:var(--ais-hh,0px);height:calc(100vh - var(--ais-hh,0px));height:calc(100svh - var(--ais-hh,0px));overflow:hidden}'
        . '.ais-js [data-ais-step]{position:absolute;inset:0;opacity:0;transform:translateY(26px);transition:opacity .6s ease,transform .7s ' . $e . ';pointer-events:none}'
        . '.ais-js [data-ais-step].is-on{opacity:1;transform:none;pointer-events:auto}'
        . '.ais-js [data-ais-hscroll]{position:relative;height:var(--ais-scene,320vh)}'
        . '.ais-js .ais-h__stage{position:sticky;top:var(--ais-hh,0px);height:calc(100vh - var(--ais-hh,0px));height:calc(100svh - var(--ais-hh,0px));overflow:hidden;display:flex;flex-direction:column;justify-content:center}'
        . '.ais-js .ais-h__track{display:flex;gap:28px;padding:0 6vw;width:max-content;align-self:flex-start;will-change:transform}'
        // Marquee.
        . '[data-ais-marquee]{overflow:hidden;white-space:nowrap}'
        . '[data-ais-marquee] .ais-m__run{display:inline-flex;animation:ais-marquee var(--ais-speed,34s) linear infinite}'
        . '[data-ais-marquee]:hover .ais-m__run{animation-play-state:paused}'
        . '@keyframes ais-marquee{to{transform:translateX(-50%)}}'
        // Header and progress bar.
        . '[data-ais-header]{transition:box-shadow .3s ease,background-color .3s ease,padding .3s ease}'
        . '[data-ais-header].is-scrolled{box-shadow:0 8px 30px rgba(15,23,42,.10)}'
        . '.ais-progress{position:fixed;left:0;top:0;height:3px;width:100%;transform-origin:0 50%;transform:scaleX(0);background:var(--ais-accent,#ea580c);z-index:99;pointer-events:none}'
        // Page transitions where the browser supports them.
        . '@view-transition{navigation:auto}::view-transition-old(root){animation:.25s ease both ais-vt-out}::view-transition-new(root){animation:.4s ease both ais-vt-in}'
        . '@keyframes ais-vt-out{to{opacity:0}}@keyframes ais-vt-in{from{opacity:0}}'
        // Sliders, tabs, lightbox, before/after, back to top.
        . '.ais-js [data-ais-slider=fade] [data-ais-track]{display:grid}'
        . '.ais-js [data-ais-slider=fade] [data-ais-track]>*{grid-area:1/1;opacity:0;visibility:hidden;transition:opacity .8s ease,visibility .8s}'
        . '.ais-js [data-ais-slider=fade] [data-ais-track]>.is-on{opacity:1;visibility:visible}'
        . '.ais-js [data-ais-slider=scroll] [data-ais-track]{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;-webkit-overflow-scrolling:touch}'
        . '.ais-js [data-ais-slider=scroll] [data-ais-track]::-webkit-scrollbar{display:none}'
        . '.ais-js [data-ais-slider=scroll] [data-ais-track]>*{scroll-snap-align:start;flex:none}'
        . '[data-ais-dots]{display:flex;gap:2px;align-items:center}'
        . '[data-ais-dots] button{position:relative;width:28px;height:44px;padding:0;border:0;background:none;cursor:pointer}'
        . '[data-ais-dots] button:before{content:"";position:absolute;left:50%;top:50%;width:10px;height:10px;margin:-5px 0 0 -5px;border-radius:50%;background:currentColor;opacity:.35;transition:opacity .3s,transform .3s}'
        . '[data-ais-dots] button.is-on:before{opacity:1;transform:scale(1.35)}'
        . '[data-ais-prev],[data-ais-next]{cursor:pointer}'
        . '[data-ais-tabs] [role=tab]{cursor:pointer}'
        . '.ais-js [data-ais-tabs] [role=tabpanel][hidden]{display:none}'
        . '[data-ais-lightbox] [data-ais-zoom]{cursor:zoom-in}'
        . '.ais-vm{position:fixed;inset:0;z-index:200;background:rgba(8,12,20,.92);display:flex;align-items:center;justify-content:center;padding:56px 16px;opacity:0;transition:opacity .25s ease}.ais-vm.is-open{opacity:1}'
        . '.ais-vm__box{width:min(1080px,100%);aspect-ratio:16/9;background:#000;border-radius:14px;overflow:hidden}.ais-vm__box iframe,.ais-vm__box video{width:100%;height:100%;border:0;display:block}'
        . '.ais-vm__x{position:absolute;right:14px;top:12px;width:46px;height:46px;border-radius:50%;border:0;background:rgba(255,255,255,.14);color:#fff;font-size:28px;line-height:1;cursor:pointer}.ais-vm__x:hover{background:rgba(255,255,255,.26)}'
        . '.ais-s-ann[hidden]{display:none}'
        . '.ais-lb{position:fixed;inset:0;z-index:200;background:rgba(8,12,20,.92);display:flex;align-items:center;justify-content:center;padding:56px 16px;opacity:0;transition:opacity .25s ease}'
        . '.ais-lb.is-open{opacity:1}.ais-lb img{max-width:min(1100px,100%);max-height:100%;border-radius:10px;box-shadow:0 30px 90px rgba(0,0,0,.5);object-fit:contain}'
        . '.ais-lb button{position:absolute;width:48px;height:48px;border-radius:50%;border:0;background:rgba(255,255,255,.14);color:#fff;font-size:26px;line-height:1;cursor:pointer}'
        . '.ais-lb button:hover,.ais-lb button:focus-visible{background:rgba(255,255,255,.3)}'
        . '.ais-lb .x{top:12px;right:12px}.ais-lb .p{left:12px;top:50%;margin-top:-24px}.ais-lb .n{right:12px;top:50%;margin-top:-24px}'
        . '.ais-lb figcaption{position:absolute;left:0;right:0;bottom:14px;text-align:center;color:#fff;font-size:14px}'
        . '[data-ais-compare]{position:relative;overflow:hidden;user-select:none;touch-action:pan-y}'
        . '[data-ais-compare] img{display:block;width:100%;height:100%;object-fit:cover}'
        . '[data-ais-compare] [data-ais-after]{position:absolute;inset:0;clip-path:inset(0 calc(100% - var(--ais-c,50%)) 0 0)}'
        . '[data-ais-compare]:after{content:"";position:absolute;top:0;bottom:0;left:var(--ais-c,50%);width:3px;margin-left:-1.5px;background:#fff;box-shadow:0 0 0 1px rgba(0,0,0,.15);pointer-events:none}'
        . '[data-ais-compare] input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;cursor:ew-resize}'
        . '[data-ais-compare] input:focus-visible+i{outline:3px solid #fff}'
        . '[data-ais-compare] i{position:absolute;top:50%;left:var(--ais-c,50%);width:44px;height:44px;margin:-22px 0 0 -22px;border-radius:50%;background:#fff;box-shadow:0 6px 20px rgba(0,0,0,.3);pointer-events:none;z-index:2}'
        . '[data-ais-compare] i:before,[data-ais-compare] i:after{content:"";position:absolute;top:50%;width:8px;height:8px;border:solid #0f172a;border-width:0 0 2.5px 2.5px;margin-top:-4px}'
        . '[data-ais-compare] i:before{left:11px;transform:rotate(45deg)}[data-ais-compare] i:after{right:11px;transform:rotate(-135deg)}'
        . '.ais-top{position:fixed;right:18px;bottom:18px;z-index:90;width:48px;height:48px;border-radius:50%;border:0;background:var(--ais-ink,#0f172a);color:#fff;cursor:pointer;display:grid;place-items:center;box-shadow:0 10px 30px rgba(0,0,0,.25);opacity:0;transform:translateY(12px);pointer-events:none;transition:opacity .3s,transform .3s,background-color .2s}'
        . '.ais-top.is-on{opacity:1;transform:none;pointer-events:auto}.ais-top:hover{background:var(--ais-accent,#ea580c)}.ais-top svg{width:20px;height:20px}'
        // Reduced motion and small screens.
        . '@media(max-width:760px){.ais-js [data-ais-scene]{height:var(--ais-scene-m,230vh)}.ais-js [data-ais-hscroll]{height:var(--ais-scene-m,260vh)}.ais-js .ais-h__track{gap:16px}}'
        . '@media(prefers-reduced-motion:reduce){.ais-js [data-ais-animate],.ais-js [data-ais-split] .ais-w{opacity:1!important;transform:none!important;filter:none!important;transition:none!important}'
        . '.ais-js [data-ais-scrub] .ais-w{opacity:1}.ais-js [data-ais-scene],.ais-js [data-ais-hscroll]{height:auto}'
        . '.ais-js .ais-scene__stage,.ais-js .ais-h__stage{position:relative;top:0;height:auto;min-height:70vh}'
        . '.ais-js [data-ais-step]{position:relative;inset:auto;opacity:1;transform:none;margin-bottom:24px}'
        . '.ais-js .ais-h__track{transform:none!important;flex-wrap:wrap}[data-ais-marquee] .ais-m__run{animation:none}.ais-progress{display:none}@view-transition{navigation:none}}'
        . AI_Site_Importer_Effects::calm_css();
    }

    public static function js() {
        return '(function(d,w){var R=d.documentElement;R.classList.add("ais-js");'
        . 'var reduce=w.matchMedia&&w.matchMedia("(prefers-reduced-motion:reduce)").matches,calm=false;try{calm=w.localStorage.getItem("ais-calm")==="1"}catch(e){}if(calm)R.classList.add("ais-calm");'
        . 'function q(s,c){return Array.prototype.slice.call((c||d).querySelectorAll(s))}'
        . 'function ready(f){d.readyState==="loading"?d.addEventListener("DOMContentLoaded",f):f()}'
        . 'ready(function(){'
        // split text
        . 'function split(el,mode){if(el.getAttribute("data-ais-done"))return;var t=el.textContent.replace(/\s+/g," ").trim();if(!t)return;'
        . 'el.setAttribute("aria-label",t);var i=0;el.innerHTML=t.split(" ").map(function(x){return \'<span class="ais-w" aria-hidden="true" style="--i:\'+(i++)+\'">\'+x.replace(/&/g,"&amp;").replace(/</g,"&lt;")+"</span>"}).join(" ");el.setAttribute("data-ais-done","1")}'
        . 'q("[data-ais-split]").forEach(function(e){split(e)});q("[data-ais-scrub]").forEach(function(e){split(e)});'
        // stagger
        . 'q("[data-ais-stagger]").forEach(function(p){var n=0;Array.prototype.forEach.call(p.children,function(c){if(!c.hasAttribute("data-ais-animate"))c.setAttribute("data-ais-animate",p.getAttribute("data-ais-stagger")||"fade-up");if(!c.hasAttribute("data-ais-delay"))c.setAttribute("data-ais-delay",Math.min(n++,8)*90)})});'
        // counters
        . 'function count(el){var to=parseFloat(el.getAttribute("data-ais-count"))||0,suf=el.getAttribute("data-ais-suffix")||"",pre=el.getAttribute("data-ais-prefix")||"",dec=(String(to).split(".")[1]||"").length,t0=null,last="",tn=null;'
        . 'if(reduce){el.textContent=pre+to.toLocaleString("en-US",{minimumFractionDigits:dec,maximumFractionDigits:dec})+suf;return}'
        . 'function step(t){if(t0===null)t0=t;var p=Math.min((t-t0)/1600,1),e=1-Math.pow(1-p,3);var v=pre+(to*e).toLocaleString("en-US",{minimumFractionDigits:dec,maximumFractionDigits:dec})+suf;if(v!==last){last=v;if(tn)tn.nodeValue=v;else{el.textContent=v;tn=el.firstChild}}if(p<1)requestAnimationFrame(step)}requestAnimationFrame(step)}'
        // reveal
        . 'var all=q("[data-ais-animate],[data-ais-split],[data-ais-count]");'
        . 'function show(e){var dl=parseInt(e.getAttribute("data-ais-delay")||"0",10);setTimeout(function(){e.classList.add("ais-animated");'
        . 'if(e.hasAttribute("data-ais-count"))count(e);'
        // give the element its own hover transitions back once it has arrived
        . 'if(e.hasAttribute("data-ais-animate"))setTimeout(function(){e.removeAttribute("data-ais-animate")},1100)},dl)}'
        . 'if(!("IntersectionObserver" in w)){all.forEach(show)}else{var io=new IntersectionObserver(function(en){en.forEach(function(x){if(x.isIntersecting){io.unobserve(x.target);show(x.target)}})},{threshold:.15,rootMargin:"0px 0px -6% 0px"});all.forEach(function(e){io.observe(e)})}'
        // marquee
        . 'q("[data-ais-marquee]").forEach(function(m){if(m.querySelector(".ais-m__run"))return;var h=m.innerHTML;m.innerHTML=\'<div class="ais-m__run">\'+h+h+"</div>"});'
        // sliders
        . 'q("[data-ais-slider]").forEach(function(root){var mode=root.getAttribute("data-ais-slider")||"scroll",tr=root.querySelector("[data-ais-track]");if(!tr)return;var sl=[].slice.call(tr.children),n=sl.length,i=0,timer=0,hover=false,'
        . 'auto=(reduce||calm)?0:(parseInt(root.getAttribute("data-ais-autoplay")||"0",10)),dots=root.querySelector("[data-ais-dots]");if(n<2)return;'
        . 'function pages(){if(mode==="fade")return n;var v=Math.max(1,Math.round(tr.clientWidth/(sl[0].offsetWidth||1)));return Math.max(1,n-v+1)}'
        . 'function build(){if(!dots)return;var c=pages();if(dots.children.length===c)return;dots.innerHTML="";for(var k=0;k<c;k++){(function(k){var b=d.createElement("button");b.type="button";b.setAttribute("aria-label","Go to slide "+(k+1));b.addEventListener("click",function(){go(k,1)});dots.appendChild(b)})(k)}mark()}'
        . 'function mark(){if(dots)[].forEach.call(dots.children,function(b,k){b.classList.toggle("is-on",k===i)})}'
        . 'function go(k,user){var c=pages();i=(k+c)%c;if(mode==="fade"){sl.forEach(function(s,j){s.classList.toggle("is-on",j===i);s.setAttribute("aria-hidden",j===i?"false":"true")})}else{tr.scrollTo({left:sl[i].offsetLeft-sl[0].offsetLeft,behavior:reduce?"auto":"smooth"})}mark();if(user)restart()}'
        . 'function restart(){clearInterval(timer);if(auto)timer=setInterval(function(){if(!hover&&!d.hidden&&inview())go(i+1)},auto)}'
        . 'function inview(){var r=root.getBoundingClientRect();return r.bottom>0&&r.top<w.innerHeight}'
        . 'var pv=root.querySelector("[data-ais-prev]"),nx=root.querySelector("[data-ais-next]");if(pv)pv.addEventListener("click",function(){go(i-1,1)});if(nx)nx.addEventListener("click",function(){go(i+1,1)});'
        . 'root.addEventListener("mouseenter",function(){hover=true});root.addEventListener("mouseleave",function(){hover=false});root.addEventListener("focusin",function(){hover=true});root.addEventListener("focusout",function(){hover=false});'
        . 'root.addEventListener("keydown",function(e){if(e.key==="ArrowRight")go(i+1,1);else if(e.key==="ArrowLeft")go(i-1,1)});'
        . 'if(mode==="fade"){var tx=0;root.addEventListener("touchstart",function(e){tx=e.touches[0].clientX},{passive:true});root.addEventListener("touchend",function(e){var dx=e.changedTouches[0].clientX-tx;if(Math.abs(dx)>50)go(i+(dx<0?1:-1),1)})}'
        . 'else{var st=0;tr.addEventListener("scroll",function(){clearTimeout(st);st=setTimeout(function(){var step=(sl[1].offsetLeft-sl[0].offsetLeft)||1,k=Math.round(tr.scrollLeft/step);k=Math.min(k,pages()-1);if(k!==i){i=k;mark()}},60)},{passive:true})}'
        . 'w.addEventListener("resize",function(){build()});build();go(0);restart()});'
        // tabs
        . 'q("[data-ais-tabs]").forEach(function(root){var tabs=q("[data-ais-tab]",root),pans=q("[data-ais-panel]",root);if(!tabs.length)return;var list=tabs[0].parentNode;list.setAttribute("role","tablist");'
        . 'function sel(k,focus){tabs.forEach(function(t,j){var on=j===k;t.setAttribute("aria-selected",on?"true":"false");t.tabIndex=on?0:-1;t.classList.toggle("is-on",on);if(pans[j]){pans[j].hidden=!on}});if(focus)tabs[k].focus()}'
        . 'tabs.forEach(function(t,k){t.setAttribute("role","tab");if(pans[k]){pans[k].setAttribute("role","tabpanel")}t.addEventListener("click",function(){sel(k)});'
        . 't.addEventListener("keydown",function(e){var m=e.key==="ArrowRight"?1:e.key==="ArrowLeft"?-1:0;if(m){e.preventDefault();sel((k+m+tabs.length)%tabs.length,1)}})});sel(0)});'
        // lightbox
        . 'var lb=null,lbItems=[],lbI=0,lbBack=null;function lbShow(k){lbI=(k+lbItems.length)%lbItems.length;var it=lbItems[lbI];lb.querySelector("img").src=it.src;lb.querySelector("img").alt=it.alt||"";lb.querySelector("figcaption").textContent=it.alt||""}'
        . 'function lbClose(){if(!lb)return;lb.classList.remove("is-open");var x=lb;setTimeout(function(){x.remove()},250);lb=null;d.removeEventListener("keydown",lbKey);if(lbBack)lbBack.focus()}'
        . 'function lbKey(e){if(e.key==="Escape")lbClose();else if(e.key==="ArrowRight")lbShow(lbI+1);else if(e.key==="ArrowLeft")lbShow(lbI-1)}'
        . 'function lbOpen(imgs,k,from){if(lb)return;lbItems=imgs;lbBack=from;lb=d.createElement("div");lb.className="ais-lb";lb.setAttribute("role","dialog");lb.setAttribute("aria-modal","true");lb.setAttribute("aria-label","Image viewer");'
        . 'lb.innerHTML=\'<button class="x" type="button" aria-label="Close">&times;</button><button class="p" type="button" aria-label="Previous image">&lsaquo;</button><figure style="margin:0;display:contents"><img alt=""><figcaption></figcaption></figure><button class="n" type="button" aria-label="Next image">&rsaquo;</button>\';'
        . 'd.body.appendChild(lb);lbShow(k);requestAnimationFrame(function(){lb.classList.add("is-open")});lb.querySelector(".x").focus();'
        . 'lb.querySelector(".x").onclick=lbClose;lb.querySelector(".p").onclick=function(e){e.stopPropagation();lbShow(lbI-1)};lb.querySelector(".n").onclick=function(e){e.stopPropagation();lbShow(lbI+1)};lb.addEventListener("click",function(e){if(e.target===lb)lbClose()});d.addEventListener("keydown",lbKey)}'
        . 'q("[data-ais-lightbox]").forEach(function(g){var imgs=q("img",g);imgs.forEach(function(im,k){var h=im.closest("figure")||im;h.setAttribute("data-ais-zoom","");h.tabIndex=0;h.setAttribute("role","button");h.setAttribute("aria-label","Open image "+(k+1));'
        . 'h.addEventListener("click",function(e){e.preventDefault();lbOpen(imgs,k,h)});h.addEventListener("keydown",function(e){if(e.key==="Enter"||e.key===" "){e.preventDefault();lbOpen(imgs,k,h)}})})});'
        // video pop-up and dismissible bar
        . 'var vm=null,vmBack=null;function vmClose(){if(!vm)return;var x=vm;x.classList.remove("is-open");setTimeout(function(){x.remove()},250);vm=null;d.removeEventListener("keydown",vmKey);if(vmBack)vmBack.focus()}'
        . 'function vmKey(e){if(e.key==="Escape")vmClose()}'
        . 'q("[data-ais-video]").forEach(function(a){a.addEventListener("click",function(e){var u=a.getAttribute("href")||"",src="",mp4=false,m;'
        . 'if(m=u.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?v=|embed\/|shorts\/))([\w-]{6,})/))src="https://www.youtube-nocookie.com/embed/"+m[1]+"?autoplay=1&rel=0";'
        . 'else if(m=u.match(/vimeo\.com\/(?:video\/)?(\d+)/))src="https://player.vimeo.com/video/"+m[1]+"?autoplay=1";'
        . 'else if(/\.(mp4|webm|ogg)(\?|$)/i.test(u)){src=u;mp4=true}'
        . 'if(!src){if(u==="#"||u==="")e.preventDefault();return}e.preventDefault();if(vm)return;vmBack=a;vm=d.createElement("div");vm.className="ais-vm";vm.setAttribute("role","dialog");vm.setAttribute("aria-modal","true");vm.setAttribute("aria-label","Video player");'
        . 'vm.innerHTML=\'<button class="ais-vm__x" type="button" aria-label="Close video">&times;</button><div class="ais-vm__box"></div>\';var box=vm.querySelector(".ais-vm__box");'
        . 'if(mp4){var v=d.createElement("video");v.src=src;v.controls=true;v.autoplay=true;v.playsInline=true;box.appendChild(v)}else{var f=d.createElement("iframe");f.src=src;f.allow="autoplay; encrypted-media; picture-in-picture; fullscreen";f.setAttribute("allowfullscreen","");f.title="Video";box.appendChild(f)}'
        . 'd.body.appendChild(vm);requestAnimationFrame(function(){vm.classList.add("is-open")});var x=vm.querySelector(".ais-vm__x");x.focus();x.onclick=vmClose;vm.addEventListener("click",function(ev){if(ev.target===vm)vmClose()});d.addEventListener("keydown",vmKey)})});'
        . 'q("[data-ais-dismiss]").forEach(function(b){var key="ais-ann-"+(b.getAttribute("data-ais-section")||"x");try{if(sessionStorage.getItem(key)==="1"){b.hidden=true;return}}catch(er){}var x=b.querySelector("[data-ais-dismiss-btn]");if(x)x.addEventListener("click",function(){b.hidden=true;try{sessionStorage.setItem(key,"1")}catch(er){}})});'
        // before / after
        . 'q("[data-ais-compare]").forEach(function(c){var r=c.querySelector("input");if(!r)return;function set(){c.style.setProperty("--ais-c",r.value+"%")}r.addEventListener("input",set);set()});'
        // back to top
        . 'if(q("[data-ais-header]").length){var tp=d.createElement("button");tp.type="button";tp.className="ais-top";tp.setAttribute("aria-label","Back to top");tp.innerHTML=\'<svg viewBox="0 0 20 20" fill="none"><path d="M10 16V4M4.5 9.5L10 4l5.5 5.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>\';'
        . 'tp.addEventListener("click",function(){w.scrollTo({top:0,behavior:reduce?"auto":"smooth"})});d.body.appendChild(tp);'
        . 'var f2=function(){tp.classList.toggle("is-on",w.pageYOffset>700)};w.addEventListener("scroll",f2,{passive:true});f2()}'
        // scroll driven things
        . 'var scenes=q("[data-ais-scene]"),hs=q("[data-ais-hscroll]"),par=q("[data-ais-parallax]"),scr=q("[data-ais-scrub]"),hdr=q("[data-ais-header]");'
        . 'var bar=null;if(!reduce){bar=d.createElement("div");bar.className="ais-progress";d.body.appendChild(bar)}'
        . 'var ticking=false,lastHH=-1,lastBar=-1;function frame(){ticking=false;var y=w.pageYOffset,vh=w.innerHeight,hh=hdr.length?Math.round(hdr[0].getBoundingClientRect().height+Math.min(0,parseFloat(getComputedStyle(hdr[0]).top)||0)):0;'
        // Read everything first, write after: one layout per frame, not one per element.
        . 'var sr=reduce?[]:scenes.map(function(e){return e.getBoundingClientRect()}),hr=reduce?[]:hs.map(function(e){return e.getBoundingClientRect()}),pr=reduce?[]:par.map(function(e){return e.getBoundingClientRect()}),cr=reduce?[]:scr.map(function(e){return e.getBoundingClientRect()});'
        . 'if(hh!==lastHH){lastHH=hh;R.style.setProperty("--ais-hh",hh+"px")}'
        . 'if(bar){var m=R.scrollHeight-vh,pg=m>0?Math.min(y/m,1):0;if(Math.abs(pg-lastBar)>.0005){lastBar=pg;bar.style.transform="scaleX("+pg+")"}}'
        . 'var sc=y>24;hdr.forEach(function(h){if(h.classList.contains("is-scrolled")!==sc)h.classList.toggle("is-scrolled",sc)});'
        . 'if(reduce)return;'
        . 'scenes.forEach(function(s,n){var r=sr[n],tot=r.height-(vh-hh);if(tot<=0||r.bottom<-vh||r.top>vh*2)return;var p=Math.max(0,Math.min(1,(hh-r.top)/tot)),v=p.toFixed(4);if(s.__p!==v){s.__p=v;s.style.setProperty("--ais-p",v)}'
        . 'var st=s.__st||(s.__st=q("[data-ais-step]",s));if(st.length){var k=Math.min(st.length-1,Math.floor(p*st.length*.999));if(s.__k!==k){s.__k=k;st.forEach(function(e,i){e.classList.toggle("is-on",i===k)})}}});'
        . 'hs.forEach(function(s,n){var r=hr[n],tot=r.height-(vh-hh);if(tot<=0||r.bottom<-vh||r.top>vh*2)return;var p=Math.max(0,Math.min(1,(hh-r.top)/tot)),tr=s.__tr||(s.__tr=s.querySelector(".ais-h__track"));if(!tr)return;'
        . 'var dx=Math.max(0,tr.scrollWidth-w.innerWidth);tr.style.transform="translate3d("+(-dx*p).toFixed(1)+"px,0,0)";s.style.setProperty("--ais-p",p.toFixed(4))});'
        . 'par.forEach(function(e,n){var r=pr[n];if(r.bottom<-200||r.top>vh+200)return;var c=(r.top+r.height/2-vh/2),sp=parseFloat(e.getAttribute("data-ais-parallax"))||.15;e.style.transform="translate3d(0,"+(-c*sp).toFixed(1)+"px,0)"});'
        . 'scr.forEach(function(e,n){var r=cr[n];if(r.bottom<-vh||r.top>vh*2)return;var p=Math.max(0,Math.min(1,(vh*.85-r.top)/(vh*.55+r.height*.5))),ws=e.__ws||(e.__ws=e.querySelectorAll(".ais-w")),k=Math.round(p*ws.length);if(e.__n===k)return;e.__n=k;Array.prototype.forEach.call(ws,function(x,i){x.classList.toggle("on",i<k)})})}'
        . 'function tick(){if(!ticking){ticking=true;requestAnimationFrame(frame)}}'
        . 'w.addEventListener("scroll",tick,{passive:true});w.addEventListener("resize",tick);frame();setTimeout(frame,300)})'
        . '})(document,window);';
    }

    /**
     * Adds entrance animations to a built page's sections, so the components
     * move without anyone adding attributes by hand. The style decides how.
     *
     * @param string $html  Section markup.
     * @param string $style fade-up | blur-in | zoom-in | rise | flip | slide.
     */
    public static function motionize( $html, $style = 'fade-up' ) {
        $item = 'card|item|step|plan|stat|member|post|tile|quote|review|col|feature|price|fact|badge';
        $n    = 0;
        // Heading blocks and cards come in; the first (hero) section is left to its own scene.
        $html = preg_replace_callback(
            '/<(div|article|li|figure|blockquote)( class="ais-s-[a-z0-9-]+__(?:' . $item . ')[a-z0-9_-]*(?: [^"]*)?")(?![^>]*data-ais-)/',
            function ( $m ) use ( &$n, $style ) {
                $anim = 'slide' === $style ? ( ( $n % 2 ) ? 'slide-left' : 'slide-right' ) : $style;
                $d    = ( $n % 4 ) * 90;
                $n++;
                return '<' . $m[1] . $m[2] . ' data-ais-animate="' . $anim . '" data-ais-delay="' . $d . '"';
            },
            $html
        );
        $html = preg_replace( '/<(h2|h3)(?![^>]*data-ais-)([^>]*)>/', '<$1$2 data-ais-animate="' . ( 'slide' === $style ? 'fade-up' : $style ) . '">', $html );
        return $html;
    }
}
