// Small local runtime copied into every export. In safe mode it replaces common semantic
// interactions whose source JavaScript was removed. In the dashboard preview it also keeps
// navigation inside the captured project so a click never jumps back to the live source site.
export const RUNTIME_JS = String.raw`/* AiZone SiteMirror local runtime */
(()=>{
 const mode=document.documentElement.dataset.sitemirrorMode||'adaptive';
 const safe=mode==='safe';
 const preview=/\/(?:preview|p)\/[a-f0-9-]{36}\/[a-f0-9]+(?:\/|$)/i.test(location.pathname);
 const closest=(target,selector)=>target instanceof Element?target.closest(selector):null;
 const visible=el=>!!(el&&(el.offsetWidth||el.offsetHeight||el.getClientRects().length));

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

 // Framework routers (Next/React/Vue) can intercept a local <a> and try to call the
 // original server for RSC/API data. In adaptive/preserve mode force captured-page links to
 // perform a normal document navigation so they always stay inside the static clone.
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

 if(!safe)return;

 function toggleControlled(b){
  const id=b.getAttribute('aria-controls');if(!id)return false;
  const target=document.getElementById(id);if(!target)return false;
  const open=b.getAttribute('aria-expanded')!=='true';
  b.setAttribute('aria-expanded',String(open));
  target.hidden=!open;
  target.classList.toggle('open',open);target.classList.toggle('is-open',open);target.classList.toggle('active',open);target.classList.toggle('show',open);target.classList.toggle('in',open);
  if(open){
   const remembered=target.dataset.sitemirrorDisplay;
   target.style.display=remembered||'';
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
 function moveSlider(control){
  const id=control.getAttribute('aria-controls');
  const slider=control.closest('[data-sitemirror-slider]')||(id?document.getElementById(id):null);if(!slider)return false;
  const slides=[...slider.querySelectorAll('[data-slide]')];if(slides.length<2)return false;
  let i=slides.findIndex(s=>s.classList.contains('active')||s.classList.contains('is-active')||s.classList.contains('swiper-slide-active')||s.classList.contains('slick-active'));
  if(i<0)i=slides.findIndex(s=>!s.hidden&&getComputedStyle(s).display!=='none');if(i<0)i=0;
  i=(i+(control.hasAttribute('data-prev')?-1:1)+slides.length)%slides.length;
  slides.forEach((s,n)=>{const on=n===i;s.hidden=!on;s.classList.toggle('active',on);s.classList.toggle('is-active',on);s.classList.toggle('swiper-slide-active',on);});
  return true;
 }

 document.addEventListener('click',e=>{
  const b=closest(e.target,'button,[role="button"],[role="tab"],a');if(!b)return;
  if(b.matches('[data-sitemirror-blocked]')){e.preventDefault();return;}
  if(b.matches('[data-bs-dismiss],[data-dismiss]')){
   const kind=b.getAttribute('data-bs-dismiss')||b.getAttribute('data-dismiss');
   const target=b.closest(kind==='modal'?'.modal':kind==='offcanvas'?'.offcanvas':'.show');
   if(target){target.classList.remove('show','open','is-open','active','in');target.hidden=true;e.preventDefault();return;}
  }
  if(activateTab(b)){e.preventDefault();return;}
  if(b.hasAttribute('aria-expanded')&&b.getAttribute('aria-controls')){if(toggleControlled(b)){e.preventDefault();return;}}
  if(b.matches('[data-next],[data-prev]')&&moveSlider(b)){e.preventDefault();return;}
 },false);

 document.addEventListener('keydown',e=>{
  if(e.key==='Escape')document.querySelectorAll('[aria-expanded="true"][aria-controls]').forEach(b=>toggleControlled(b));
  if(['ArrowRight','ArrowLeft','Home','End'].includes(e.key)&&e.target instanceof Element&&e.target.matches('[role="tab"]')){
   const tabs=[...e.target.closest('[role="tablist"]')?.querySelectorAll('[role="tab"]')||[]];if(!tabs.length)return;
   let i=tabs.indexOf(e.target);if(e.key==='Home')i=0;else if(e.key==='End')i=tabs.length-1;else i=(i+(e.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;
   tabs[i].focus();tabs[i].click();e.preventDefault();
  }
 });
})();
`;
