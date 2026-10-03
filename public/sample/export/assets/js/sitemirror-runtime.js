/* AiZone SiteMirror: documented local replacements for common semantic controls. */
(()=>{
 document.addEventListener('submit',e=>{e.preventDefault();e.stopImmediatePropagation();alert('This captured form needs a backend connection before it can be submitted.');},true);
 document.querySelectorAll('form').forEach(f=>{f.removeAttribute('action');f.removeAttribute('target');});
 document.addEventListener('click',e=>{
  const b=e.target.closest('button,[role="button"],a');if(!b)return;
  if(b.matches('[data-sitemirror-blocked]')){e.preventDefault();return;}
  if(b.hasAttribute('aria-expanded')&&b.getAttribute('aria-controls')){
   const target=document.getElementById(b.getAttribute('aria-controls'));if(!target)return;
   e.preventDefault();const open=b.getAttribute('aria-expanded')!=='true';b.setAttribute('aria-expanded',String(open));target.hidden=!open;target.classList.toggle('open',open);target.classList.toggle('is-open',open);target.style.display=open?(target.dataset.sitemirrorDisplay||'block'):'none';return;
  }
  if(b.getAttribute('role')==='tab'&&b.getAttribute('aria-controls')){
   const list=b.closest('[role="tablist"]');list?.querySelectorAll('[role="tab"]').forEach(t=>{const active=t===b;t.setAttribute('aria-selected',String(active));t.tabIndex=active?0:-1;const panel=document.getElementById(t.getAttribute('aria-controls'));if(panel)panel.hidden=!active;});return;
  }
  const slider=b.closest('[data-sitemirror-slider]');if(slider&&b.matches('[data-next],[data-prev]')){const slides=[...slider.querySelectorAll('[data-slide]')];let i=slides.findIndex(s=>!s.hidden);i=(i+(b.hasAttribute('data-prev')?-1:1)+slides.length)%slides.length;slides.forEach((s,n)=>s.hidden=n!==i);}
 });
 document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('[aria-expanded="true"][aria-controls]').forEach(b=>b.click());if(['ArrowRight','ArrowLeft'].includes(e.key)&&e.target.matches('[role="tab"]')){const tabs=[...e.target.closest('[role="tablist"]').querySelectorAll('[role="tab"]')];const t=tabs[(tabs.indexOf(e.target)+(e.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length];t.focus();t.click();}});
})();
