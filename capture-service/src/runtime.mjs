// Small local runtime copied into every export. It deliberately does not recreate the source
// application. Instead it provides offline-safe resilience for semantic controls, scroll reveals
// and common sliders/carousels after React/Nuxt/WordPress hydration has been removed.
export const RUNTIME_JS = String.raw`/* AiZone SiteMirror resilient local runtime */
(()=>{
 const mode=document.documentElement.dataset.sitemirrorMode||'adaptive';
 const safe=mode==='safe';
 const preview=/\/(?:preview|p)\/[a-f0-9-]{36}\/[a-f0-9]+(?:\/|$)/i.test(location.pathname);
 const closest=(target,selector)=>target instanceof Element?target.closest(selector):null;
 const visible=el=>!!(el&&(el.offsetWidth||el.offsetHeight||el.getClientRects().length));
 const clamp=(n,min,max)=>Math.max(min,Math.min(max,n));

 // The product preview is intentionally offline. Captured local links keep working, but an
 // absolute third-party link cannot replace the preview document with the live website.
 if(preview){
  document.addEventListener('click',e=>{
   const a=closest(e.target,'a[href]');if(!a)return;
   const raw=a.getAttribute('href')||'';
   if(/^(?:mailto:|tel:|sms:|whatsapp:)/i.test(raw))return;
   let u;try{u=new URL(raw,location.href);}catch{return;}
   if(u.origin!==location.origin){e.preventDefault();e.stopImmediatePropagation();return;}
  },true);
 }

 // Framework routers can intercept a local <a> and request source RSC/API data. Force captured
 // local routes to use normal document navigation while still allowing same-page anchors.
 if(mode!=='safe'){
  document.addEventListener('click',e=>{
   const a=closest(e.target,'a[href]');if(!a||e.defaultPrevented||e.button!==0||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey)return;
   const raw=(a.getAttribute('href')||'').trim();
   if(!raw||raw.startsWith('#')||/^(?:mailto:|tel:|sms:|whatsapp:|javascript:)/i.test(raw))return;
   let u;try{u=new URL(raw,location.href);}catch{return;}
   if(u.origin!==location.origin)return;
   e.preventDefault();e.stopImmediatePropagation();location.assign(u.href);
  },true);
 }

 document.addEventListener('submit',e=>{
  if(!safe&&!preview)return;
  e.preventDefault();e.stopImmediatePropagation();
  const form=e.target;if(form instanceof HTMLFormElement)form.dataset.sitemirrorForm='blocked';
 },true);
 document.querySelectorAll('form').forEach(f=>{f.removeAttribute('action');f.removeAttribute('target');});

 // ------------------------------ scroll/motion recovery ------------------------------
 function installRevealRecovery(){
  const rows=[...document.querySelectorAll('[data-sitemirror-reveal],[data-aos]')];
  if(!rows.length)return;
  const reveal=el=>{
   if(el.matches('[data-aos]'))el.classList.add('aos-init','aos-animate');
   if(el.dataset.sitemirrorReveal==='elementor'){
    el.classList.remove('elementor-invisible');
    if(el.dataset.sitemirrorHadAnimated==='true')requestAnimationFrame(()=>el.classList.add('animated'));
   }
  };
  const pending=[];
  for(const el of rows){
   const r=el.getBoundingClientRect();
   // Keep above-the-fold content stable. Only re-arm reveals that actually belong to later scroll.
   if(r.top<=innerHeight*.72){reveal(el);continue;}
   if(el.matches('[data-aos]'))el.classList.remove('aos-animate');
   if(el.dataset.sitemirrorReveal==='elementor'){
    if(el.classList.contains('animated')){el.dataset.sitemirrorHadAnimated='true';el.classList.remove('animated');}
    el.classList.add('elementor-invisible');
   }
   pending.push(el);
  }
  if(!pending.length)return;
  if(!('IntersectionObserver'in window)){pending.forEach(reveal);return;}
  const io=new IntersectionObserver(entries=>{
   for(const entry of entries)if(entry.isIntersecting){reveal(entry.target);io.unobserve(entry.target);}
  },{rootMargin:'0px 0px -8% 0px',threshold:.08});
  pending.forEach(el=>io.observe(el));
 }

 // ------------------------------ resilient sliders ----------------------------------
 const boxes=[...document.querySelectorAll('[data-sitemirror-slider="true"]')];
 const slidesOf=box=>[...box.querySelectorAll('[data-slide="true"]')].filter(s=>!s.classList.contains('slick-cloned'));
 const activeLike=s=>s.classList.contains('active')||s.classList.contains('is-active')||s.classList.contains('swiper-slide-active')||s.classList.contains('slick-current')||s.getAttribute('aria-current')==='true'||s.dataset.sitemirrorCaptureActive==='true';
 const currentIndex=box=>{
  const slides=slidesOf(box);let i=slides.findIndex(activeLike);
  if(i<0)i=clamp(Number(box.dataset.sitemirrorActiveIndex||0)||0,0,Math.max(0,slides.length-1));
  return i;
 };
 const signature=box=>{
  const slides=slidesOf(box);const idx=slides.findIndex(s=>s.classList.contains('swiper-slide-active')||s.classList.contains('slick-current')||s.classList.contains('active')||s.classList.contains('is-active'));
  const track=box.querySelector('.swiper-wrapper,.slick-track,.owl-stage,.splide__list,.flickity-slider');
  return [idx,track?getComputedStyle(track).transform:'',Math.round(box.scrollLeft||0)].join('|');
 };
 function sliderFor(control){
  const id=control.getAttribute('aria-controls');
  return closest(control,'[data-sitemirror-slider="true"]')||(id?document.getElementById(id):null);
 }
 function setLibraryClass(slide,lib,on){
  if(lib==='bootstrap')slide.classList.toggle('active',on);
  else if(lib==='swiper')slide.classList.toggle('swiper-slide-active',on);
  else if(lib==='slick'){slide.classList.toggle('slick-current',on);slide.classList.toggle('slick-active',on);}
  else if(lib==='owl')slide.classList.toggle('active',on);
  else if(lib==='splide')slide.classList.toggle('is-active',on);
  else{slide.classList.toggle('active',on);slide.classList.toggle('is-active',on);}
 }
 function activateSlider(box,index){
  const slides=slidesOf(box);if(slides.length<2)return false;
  index=(index+slides.length)%slides.length;
  const lib=box.dataset.sitemirrorLibrary||'generic';
  const single=box.dataset.sitemirrorLayout!=='multi';
  box.dataset.sitemirrorFallback='true';box.dataset.sitemirrorActiveIndex=String(index);
  const track=box.querySelector('.swiper-wrapper,.slick-track,.owl-stage,.splide__list,.flickity-slider');
  if(single&&track){
   if(!track.dataset.sitemirrorTransform)track.dataset.sitemirrorTransform=track.style.transform||'';
   track.style.setProperty('transform','none','important');
   track.style.setProperty('transition','none','important');
  }
  slides.forEach((slide,n)=>{
   const on=n===index;
   slide.dataset.sitemirrorCaptureActive=on?'true':'false';
   slide.setAttribute('aria-hidden',String(!on));
   slide.classList.remove('carousel-item-next','carousel-item-prev','carousel-item-start','carousel-item-end');
   setLibraryClass(slide,lib,on);
   if(single){
    if(slide.dataset.sitemirrorDisplay===undefined){const d=slide.style.display;slide.dataset.sitemirrorDisplay=d||'';}
    if(on){slide.hidden=false;slide.style.display=slide.dataset.sitemirrorDisplay||'';if(!visible(slide))slide.style.display='block';}
    else{slide.hidden=true;slide.style.display='none';}
   }
  });
  const scope=box.parentElement||box;
  const dots=[...scope.querySelectorAll('[data-bs-slide-to],[data-slide-to],.swiper-pagination-bullet,.slick-dots button,.splide__pagination__page')];
  dots.forEach((dot,n)=>{const on=n===index;dot.classList.toggle('active',on);dot.classList.toggle('is-active',on);dot.setAttribute('aria-current',on?'true':'false');});
  if(!single){
   const slide=slides[index];
   try{box.scrollTo({left:Math.max(0,slide.offsetLeft-box.offsetLeft),behavior:'smooth'});}catch{}
  }
  return true;
 }
 function moveSlider(control){
  const box=sliderFor(control);if(!box)return false;
  const delta=control.hasAttribute('data-prev')?-1:1;
  return activateSlider(box,currentIndex(box)+delta);
 }
 function fallbackBox(box){
  if(box.dataset.sitemirrorFallback==='true')return;
  activateSlider(box,currentIndex(box));
 }
 function installSliderRecovery(){
  if(!boxes.length)return;
  for(const box of boxes){
   if(slidesOf(box).length<2)continue;
   let hover=false,focus=false,startX=null;
   box.addEventListener('pointerenter',()=>{hover=true;});box.addEventListener('pointerleave',()=>{hover=false;});
   box.addEventListener('focusin',()=>{focus=true;});box.addEventListener('focusout',()=>{focus=false;});
   box.addEventListener('pointerdown',e=>{if(box.dataset.sitemirrorFallback==='true')startX=e.clientX;},{passive:true});
   box.addEventListener('pointerup',e=>{if(startX==null)return;const dx=e.clientX-startX;startX=null;if(Math.abs(dx)>42)activateSlider(box,currentIndex(box)+(dx<0?1:-1));},{passive:true});
   if(box.dataset.sitemirrorAutoplay==='true'){
    const interval=clamp(Number(box.dataset.sitemirrorInterval||5000)||5000,1200,20000);
    const startAutoplay=()=>{
     fallbackBox(box);
     if(box.__sitemirrorTimer)return;
     box.__sitemirrorTimer=setInterval(()=>{if(!document.hidden&&!hover&&!focus)activateSlider(box,currentIndex(box)+1);},interval);
    };
    if(safe)setTimeout(startAutoplay,500);
    else{
     const before=signature(box);
     // Wait past the expected source autoplay interval. A healthy original slider is left alone;
     // a dead one is normalised and continued locally.
     setTimeout(()=>{if(signature(box)===before)startAutoplay();},Math.min(7500,interval+900));
    }
   }
  }

  // Capture-phase health check: allow preserved source JS to handle the control first. If the
  // slider state does not change shortly after the click, local recovery takes over.
  document.addEventListener('click',e=>{
   const control=closest(e.target,'[data-next][aria-controls],[data-prev][aria-controls]');if(!control)return;
   const box=sliderFor(control);if(!box)return;
   if(safe||box.dataset.sitemirrorFallback==='true'){
    e.preventDefault();e.stopImmediatePropagation();moveSlider(control);return;
   }
   const before=signature(box);
   if(control.tagName==='A')e.preventDefault();
   setTimeout(()=>{if(signature(box)===before){fallbackBox(box);moveSlider(control);}},260);
  },true);

  document.addEventListener('click',e=>{
   const dot=closest(e.target,'[data-bs-slide-to],[data-slide-to],.swiper-pagination-bullet,.slick-dots button,.splide__pagination__page');if(!dot)return;
   const box=closest(dot,'[data-sitemirror-slider="true"]')||closest(dot.parentElement,'[data-sitemirror-slider="true"]');
   if(!box||box.dataset.sitemirrorFallback!=='true')return;
   const dots=[...(box.parentElement||box).querySelectorAll('[data-bs-slide-to],[data-slide-to],.swiper-pagination-bullet,.slick-dots button,.splide__pagination__page')];
   const explicit=Number(dot.getAttribute('data-bs-slide-to')||dot.getAttribute('data-slide-to'));
   const i=Number.isFinite(explicit)?explicit:dots.indexOf(dot);if(i>=0){e.preventDefault();activateSlider(box,i);}
  },true);
 }

 function installHoverRecovery(){
  const items=[...document.querySelectorAll('[data-sitemirror-hover-control="true"]')];
  for(const item of items){
   const trigger=item.querySelector(':scope > a,:scope > button,:scope > [role="button"]');
   const id=trigger?.getAttribute('aria-controls');
   const menu=(id&&document.getElementById(id))||item.querySelector(':scope > .sub-menu,:scope > .dropdown-menu,:scope > .mega-menu,:scope > [role="menu"]');
   if(!trigger||!menu)continue;
   let closeTimer=null;
   const openFallback=()=>{
    if(visible(menu))return;
    item.dataset.sitemirrorHoverFallback='true';
    menu.hidden=false;menu.classList.add('show','open','is-open','active');
    if(!menu.dataset.sitemirrorDisplay){const d=getComputedStyle(menu).display;if(d&&d!=='none')menu.dataset.sitemirrorDisplay=d;}
    menu.style.display=menu.dataset.sitemirrorDisplay||'block';
    trigger.setAttribute('aria-expanded','true');
   };
   const closeFallback=()=>{
    if(item.dataset.sitemirrorHoverFallback!=='true')return;
    menu.classList.remove('show','open','is-open','active');menu.hidden=true;menu.style.display='none';trigger.setAttribute('aria-expanded','false');
   };
   item.addEventListener('pointerenter',()=>{if(closeTimer)clearTimeout(closeTimer);if(safe)openFallback();else setTimeout(()=>{if(item.matches(':hover')&&!visible(menu))openFallback();},100);});
   item.addEventListener('pointerleave',()=>{closeTimer=setTimeout(closeFallback,140);});
   trigger.addEventListener('click',e=>{
    if(!matchMedia('(hover: hover)').matches||item.dataset.sitemirrorHoverFallback==='true'){
     if(item.dataset.sitemirrorHoverFallback==='true'&&visible(menu))closeFallback();else openFallback();
     if(item.dataset.sitemirrorHoverFallback==='true')e.preventDefault();
    }
   });
  }
 }

 // ------------------------------ semantic safe mode ----------------------------------
 function toggleControlled(b){
  const id=b.getAttribute('aria-controls');if(!id)return false;
  const target=document.getElementById(id);if(!target)return false;
  const open=b.getAttribute('aria-expanded')!=='true';
  b.setAttribute('aria-expanded',String(open));
  target.hidden=!open;
  target.classList.toggle('open',open);target.classList.toggle('is-open',open);target.classList.toggle('active',open);target.classList.toggle('show',open);target.classList.toggle('in',open);
  if(open){
   const remembered=target.dataset.sitemirrorDisplay;target.style.display=remembered||'';
   if(!visible(target))target.style.display=remembered||'block';
  }else{
   if(!target.dataset.sitemirrorDisplay){const d=getComputedStyle(target).display;if(d&&d!=='none')target.dataset.sitemirrorDisplay=d;}
   target.style.display='none';
  }
  return true;
 }
 function activateTab(b){
  if(b.getAttribute('role')!=='tab'||!b.getAttribute('aria-controls'))return false;
  const list=b.closest('[role="tablist"]')||b.parentElement;
  const tabs=[...(list?.querySelectorAll('[role="tab"][aria-controls]')||[])];
  for(const t of tabs){
   const active=t===b;t.setAttribute('aria-selected',String(active));t.tabIndex=active?0:-1;
   const panel=document.getElementById(t.getAttribute('aria-controls'));if(panel){panel.hidden=!active;panel.classList.toggle('active',active);panel.classList.toggle('show',active);}
  }
  return true;
 }
 // In adaptive mode, preserved source UI code gets first chance. If it does not update a
 // semantic control shortly after the click, recover just that interaction locally.
 if(!safe){
  document.addEventListener('click',e=>{
   const b=closest(e.target,'button,[role="button"],[role="tab"],a');if(!b||b.matches('[data-next],[data-prev]'))return;
   if(b.getAttribute('role')==='tab'&&b.getAttribute('aria-controls')){
    const before=b.getAttribute('aria-selected');setTimeout(()=>{if(b.getAttribute('aria-selected')===before)activateTab(b);},260);return;
   }
   if(b.hasAttribute('aria-expanded')&&b.getAttribute('aria-controls')){
    const before=b.getAttribute('aria-expanded');setTimeout(()=>{if(b.getAttribute('aria-expanded')===before)toggleControlled(b);},260);return;
   }
   if(b.matches('[data-bs-dismiss],[data-dismiss]')){
    const kind=b.getAttribute('data-bs-dismiss')||b.getAttribute('data-dismiss');
    const target=b.closest(kind==='modal'?'.modal':kind==='offcanvas'?'.offcanvas':'.show');
    if(target)setTimeout(()=>{if(visible(target)){target.classList.remove('show','open','is-open','active','in');target.hidden=true;}},280);
   }
  },true);
 }
 if(safe){
  document.addEventListener('click',e=>{
   const b=closest(e.target,'button,[role="button"],[role="tab"],a');if(!b)return;
   if(b.matches('[data-sitemirror-blocked]')){e.preventDefault();return;}
   if(b.matches('[data-next][aria-controls],[data-prev][aria-controls]'))return; // slider handler above
   if(b.matches('[data-bs-dismiss],[data-dismiss]')){
    const kind=b.getAttribute('data-bs-dismiss')||b.getAttribute('data-dismiss');
    const target=b.closest(kind==='modal'?'.modal':kind==='offcanvas'?'.offcanvas':'.show');
    if(target){target.classList.remove('show','open','is-open','active','in');target.hidden=true;e.preventDefault();return;}
   }
   if(activateTab(b)){e.preventDefault();return;}
   if(b.hasAttribute('aria-expanded')&&b.getAttribute('aria-controls')){if(toggleControlled(b)){e.preventDefault();return;}}
  },false);

  document.addEventListener('keydown',e=>{
   if(e.key==='Escape')document.querySelectorAll('[aria-expanded="true"][aria-controls]').forEach(b=>toggleControlled(b));
   if(['ArrowRight','ArrowLeft','Home','End'].includes(e.key)&&e.target instanceof Element&&e.target.matches('[role="tab"]')){
    const tabs=[...e.target.closest('[role="tablist"]')?.querySelectorAll('[role="tab"]')||[]];if(!tabs.length)return;
    let i=tabs.indexOf(e.target);if(e.key==='Home')i=0;else if(e.key==='End')i=tabs.length-1;else i=(i+(e.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;
    tabs[i].focus();tabs[i].click();e.preventDefault();
   }
  });
 }

 installRevealRecovery();
 installSliderRecovery();
 installHoverRecovery();
})();
`;
