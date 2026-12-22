<?php
/**
 * Small behaviours for the "tools" sections: progress rings, review stack,
 * contents list that follows the reader, notice bar, price estimator, click
 * to load video, tabs with a sliding highlight and rotating announcements.
 *
 * Printed only on pages that contain one of the markers, and never in the
 * editor (where every section stays plain, readable and editable). No
 * libraries, no network calls, no eval, no innerHTML. The only element it
 * creates from outside text is a video frame, and only after the address
 * matches a strict YouTube or Vimeo pattern.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Tools {

    const MARKERS = array(
        'data-ais-ring', 'data-ais-stack', 'data-ais-toc', 'data-ais-cookie', 'data-ais-calc', 'data-ais-lite', 'data-ais-tabset', 'data-ais-rotate',
    );

    public static function uses( $html ) {
        foreach ( self::MARKERS as $m ) {
            if ( false !== strpos( $html, $m ) ) {
                return true;
            }
        }
        return false;
    }

    public static function head( $html, $editing = false ) {
        if ( $editing || ! self::uses( $html ) ) {
            return '';
        }
        return '<style id="ais-tl">' . self::css() . '</style><script id="ais-tl-js">' . self::js() . '</script>';
    }

    private static function squash( $s ) {
        return trim( preg_replace( '/\s*\n\s*/', ' ', $s ) );
    }

    public static function css() {
        return self::squash( AI_Site_Importer_Effects::calm_css() );
    }

    public static function js() {
        $js = <<<'JS'
(function(d,w){
var R=d.documentElement,calm=false,IO=w.IntersectionObserver;
try{calm=w.localStorage.getItem("ais-calm")==="1"}catch(e){}
var reduce=calm||!!(w.matchMedia&&w.matchMedia("(prefers-reduced-motion:reduce)").matches);
function q(s,r){return[].slice.call((r||d).querySelectorAll(s))}
function run(){
q("[data-ais-ring]").forEach(function(e){
if(reduce||!IO)return;
e.classList.add("is-arm");
var io=new IO(function(en){if(en[0].isIntersecting){io.disconnect();e.classList.add("is-on");w.requestAnimationFrame(function(){w.requestAnimationFrame(function(){e.classList.remove("is-arm")})})}},{threshold:.4});
io.observe(e)});
q("[data-ais-stack]").forEach(function(s){
var cards=q(".ais-st__c",s),n=cards.length,note=s.parentNode.querySelector(".ais-st__n");
if(n<2)return;
cards.forEach(function(c,i){c.__i=i+1});
function sync(){
cards.forEach(function(c){c.tabIndex=-1;c.removeAttribute("aria-label")});
var f=s.firstElementChild;f.tabIndex=0;f.setAttribute("aria-label","Review "+f.__i+" of "+n+". Press to see the next one.");
if(note)note.textContent="Review "+f.__i+" of "+n}
s.classList.add("is-live");sync();
s.addEventListener("click",function(e){
var c=e.target.closest?e.target.closest(".ais-st__c"):null;
if(!c||c!==s.firstElementChild)return;
s.appendChild(c);sync();s.firstElementChild.focus({preventScroll:true})})});
q("[data-ais-toc]").forEach(function(box){
var items=[];
q(".ais-toc__nav a[href^='#']",box).forEach(function(a){
var id="";try{id=decodeURIComponent(a.getAttribute("href").slice(1))}catch(e){}
var t=id?d.getElementById(id):null;
if(t)items.push({a:a,t:t,li:a.parentNode})});
if(!items.length)return;
var cur=-1,seen=[],inview=false;
function mark(k){
if(k===cur)return;cur=k;
items.forEach(function(it,j){var on=j===k;if(it.li.classList.contains("is-on")!==on){it.li.classList.toggle("is-on",on);if(on)it.a.setAttribute("aria-current","true");else it.a.removeAttribute("aria-current")}})}
mark(0);
if(!IO)return;
var io=new IO(function(en){
en.forEach(function(x){seen[items.map(function(i){return i.t}).indexOf(x.target)]=x.isIntersecting});
var k=-1;for(var j=0;j<items.length;j++){if(seen[j]){k=j;break}}
if(k>-1)mark(k)},{rootMargin:"-30% 0px -69% 0px"});
items.forEach(function(it){io.observe(it.t)});
var last=items.length-1,tick=false;
new IO(function(en){inview=en[0].isIntersecting}).observe(box);
w.addEventListener("scroll",function(){
if(!inview||tick)return;tick=true;
w.requestAnimationFrame(function(){tick=false;if(w.innerHeight+w.scrollY>=R.scrollHeight-6)mark(last)})},{passive:true});
items.forEach(function(it,j){it.a.addEventListener("click",function(){mark(j)})})});
q("[data-ais-cookie]").forEach(function(b){
var v=null;
try{v=w.localStorage.getItem("ais-ck")}catch(e){}
if(v==="yes"||v==="no"){R.setAttribute("data-ais-consent",v);return}
b.classList.add("is-show");
q("[data-ck]",b).forEach(function(x){x.addEventListener("click",function(){
var c=x.getAttribute("data-ck")==="yes"?"yes":"no";
try{w.localStorage.setItem("ais-ck",c)}catch(e){}
R.setAttribute("data-ais-consent",c);b.classList.remove("is-show");
try{d.dispatchEvent(new w.CustomEvent("ais:consent",{detail:c}))}catch(e){}})})});
q("[data-ais-calc]").forEach(function(c){
var ins=q("input[type=range]",c),out=q("[data-calc-out]",c)[0];
if(!ins.length||!out)return;
var cur=c.getAttribute("data-cur")||"",base=+c.getAttribute("data-base")||0,sp=+c.getAttribute("data-spread")||0,rd=+c.getAttribute("data-round")||1;
function money(n){return cur.replace(/ /g,"\u00a0")+Math.round(n).toLocaleString("en-US")}
function calc(){
var t=base;
ins.forEach(function(i){var v=+i.value,o=i.parentNode.querySelector("[data-calc-v]");if(o&&o.textContent!==String(v))o.textContent=v;t+=v*(+i.getAttribute("data-per")||0)});
var s=money(Math.round(t/rd)*rd),lo=money(Math.round(t*(1-sp/100)/rd)*rd),hi=money(Math.round(t*(1+sp/100)/rd)*rd);
if(sp>0&&lo!==hi)s=lo+" to "+hi;
if(out.textContent!==s)out.textContent=s}
c.classList.add("is-live");
ins.forEach(function(i){i.addEventListener("input",calc)});calc()});
function vsrc(h){
var m=/^https?:\/\/(?:www\.|m\.)?youtube\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/)([\w-]{6,20})/.exec(h)||/^https?:\/\/youtu\.be\/([\w-]{6,20})/.exec(h);
if(m)return"https://www.youtube-nocookie.com/embed/"+m[1]+"?autoplay=1&rel=0";
m=/^https?:\/\/(?:www\.)?vimeo\.com\/(?:video\/)?(\d{5,12})/.exec(h);
return m?"https://player.vimeo.com/video/"+m[1]+"?autoplay=1":""}
q("[data-ais-lite]").forEach(function(a){
a.addEventListener("click",function(e){
if(e.metaKey||e.ctrlKey||e.shiftKey||e.button)return;
var src=vsrc(a.getAttribute("href")||"");
if(!src)return;
e.preventDefault();
var f=d.createElement("iframe");
f.src=src;f.title=a.getAttribute("data-title")||"Video";
f.allow="autoplay; encrypted-media; picture-in-picture; fullscreen";
f.setAttribute("allowfullscreen","");f.setAttribute("referrerpolicy","strict-origin-when-cross-origin");
a.parentNode.replaceChild(f,a);f.focus()})});
var uid=0;
q("[data-ais-tabset]").forEach(function(s){
var list=q(".ais-tb__list",s)[0],bt=q("[data-tb-t]",s),pn=q(".ais-tb__p",s);
if(!list||bt.length<2||bt.length!==pn.length)return;
var pill=list.querySelector("i"),k=++uid,cur=0;
list.setAttribute("role","tablist");
bt.forEach(function(b,j){
b.setAttribute("role","tab");b.id="ais-tt"+k+"-"+j;pn[j].id="ais-tp"+k+"-"+j;
b.setAttribute("aria-controls",pn[j].id);pn[j].setAttribute("role","tabpanel");pn[j].setAttribute("aria-labelledby",b.id);pn[j].tabIndex=0});
function place(){
var b=bt[cur];if(!pill||!b)return;
var x=b.offsetLeft,wd=b.offsetWidth;
if(pill.__x!==x||pill.__w!==wd){pill.__x=x;pill.__w=wd;list.style.setProperty("--x",x+"px");list.style.setProperty("--w",wd+"px")}}
function sel(j,focus){
cur=j;
bt.forEach(function(b,m){var on=m===j;b.setAttribute("aria-selected",on?"true":"false");b.tabIndex=on?0:-1;pn[m].hidden=!on});
place();
if(focus){bt[j].focus();if(bt[j].scrollIntoView)bt[j].scrollIntoView({block:"nearest",inline:"nearest"})}}
s.classList.add("is-live");sel(0,false);
w.requestAnimationFrame(function(){list.classList.add("is-set")});
bt.forEach(function(b,j){
b.addEventListener("click",function(){sel(j,false)});
b.addEventListener("keydown",function(e){
var n=-1;
if(e.key==="ArrowRight")n=(j+1)%bt.length;else if(e.key==="ArrowLeft")n=(j+bt.length-1)%bt.length;else if(e.key==="Home")n=0;else if(e.key==="End")n=bt.length-1;
if(n>-1){e.preventDefault();sel(n,true)}})});
if(w.ResizeObserver)new w.ResizeObserver(place).observe(list);else w.addEventListener("resize",place);
if(d.fonts&&d.fonts.ready)d.fonts.ready.then(place)});
q("[data-ais-rotate]").forEach(function(b){
var ps=q("p",b);
if(ps.length<2)return;
b.classList.add("is-live");
var i=0;
ps.forEach(function(p,j){if(j){p.setAttribute("aria-hidden","true")}});
ps[0].classList.add("is-on");
if(reduce)return;
var paused=false,vis=true;
function go(){
ps[i].classList.remove("is-on");ps[i].setAttribute("aria-hidden","true");
i=(i+1)%ps.length;
ps[i].classList.add("is-on");ps[i].removeAttribute("aria-hidden")}
b.addEventListener("mouseenter",function(){paused=true});
b.addEventListener("mouseleave",function(){paused=false});
b.addEventListener("focusin",function(){paused=true});
b.addEventListener("focusout",function(){paused=false});
if(IO)new IO(function(en){vis=en[0].isIntersecting}).observe(b);
setInterval(function(){if(!paused&&vis&&!d.hidden)go()},Math.max(1500,parseInt(b.getAttribute("data-ais-rotate"),10)||4500))})}
if(d.readyState==="loading")d.addEventListener("DOMContentLoaded",run);else run();
})(document,window);
JS;
        return self::squash( $js );
    }
}
