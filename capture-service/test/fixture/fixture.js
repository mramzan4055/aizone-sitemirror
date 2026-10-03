document.querySelector('#menu-toggle').addEventListener('click',e=>{const b=e.currentTarget;const open=b.getAttribute('aria-expanded')!=='true';b.setAttribute('aria-expanded',String(open));document.querySelector('#mobile-menu').hidden=!open;});
document.querySelectorAll('[role=tab]').forEach(b=>b.addEventListener('click',()=>{document.querySelectorAll('[role=tab]').forEach(t=>{t.setAttribute('aria-selected',String(t===b));document.getElementById(t.getAttribute('aria-controls')).hidden=t!==b;});}));
document.querySelectorAll('[data-next],[data-prev]').forEach(b=>b.addEventListener('click',()=>{const slides=[...b.closest('[data-sitemirror-slider]').querySelectorAll('[data-slide]')];let i=slides.findIndex(s=>!s.hidden);i=(i+(b.hasAttribute('data-prev')?-1:1)+slides.length)%slides.length;slides.forEach((s,n)=>s.hidden=n!==i);}));

setTimeout(()=>{const el=document.querySelector('#delayed-hero');if(el)el.style.opacity='1';},650);
