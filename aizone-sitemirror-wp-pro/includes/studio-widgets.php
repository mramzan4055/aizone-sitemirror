<?php
defined('ABSPATH') || exit;

/** Only imported documents with Studio widgets call this file. */
function smx_prepare_document(&$body, $editing) {
    preg_match_all('~<section\b[^>]*\sdata-smx="([a-z]+)"~i',$body,$matches);
    $has=array_fill_keys($matches[1],true);
    if (!$editing && isset($has['search'])) {
        $body=preg_replace_callback('~(<section\b[^>]*\sdata-smx="search"[^>]*>).*?</section>~is',
            static fn($m)=>$m[1].'<form role="search" method="get" action="'.esc_url(home_url('/')).'"><input type="search" aria-label="Search site" placeholder="Search posts and pages" name="s" required><button type="submit">Search</button></form></section>', $body) ?? $body;
    }
    if (!$editing && isset($has['posts'])) {
        $body=preg_replace_callback('~(<section\b[^>]*\sdata-smx="posts"[^>]*>.*?<div\b[^>]*class="[^"]*\bsmx-posts\b[^"]*"[^>]*>).*?</div>\s*</section>~is',static function($m){
            static $recent=null;
            if ($recent===null) {
                $recent=get_posts(['post_type'=>'post','post_status'=>'publish','has_password'=>false,'posts_per_page'=>12,'ignore_sticky_posts'=>true,'update_post_term_cache'=>true]);
                // Load every thumbnail in one query instead of one or two per card.
                $thumbs=array_filter(array_map('get_post_thumbnail_id',$recent));
                if ($thumbs && function_exists('_prime_post_caches')) _prime_post_caches($thumbs,false,true);
            }
            $limit=preg_match('~\sdata-value="(\d+)"~',$m[1],$n)?min(12,max(1,(int)$n[1])):3;
            $out=$m[1];
            foreach(array_slice($recent,0,$limit) as $p){
                $group=strpos($m[1],'data-mode=')!==false?esc_attr(get_the_category($p->ID)[0]->name??''):'';
                $out.='<article data-group="'.$group.'"><a href="'.esc_url(get_permalink($p)).'">'.get_the_post_thumbnail($p,'medium_large',['loading'=>'lazy','decoding'=>'async']).'<strong>'.esc_html(get_the_title($p)).'</strong></a><small>'.esc_html(get_the_date('',$p)).'</small></article>';
            }
            return $out.($recent?'':'<p>No posts yet.</p>').'</div></section>';
        },$body) ?? $body;
    }
    // Shown with real entries in the editor too, so settings can be judged.
    if (isset($has['loop'])) $body=AI_Site_Importer_Loop::fill($body);
    if(preg_match('~<section\b(?=[^>]*\sdata-smx=)[^>]*\sdata-mode=~i',$body)){
        $has['controls']=true;
        if(isset($has['posts']) || preg_match('~\sdata-(?:tags="[^"]+"|batch="[1-9])~',$body))$has['filters']=true;
    }
    return $has;
}

function smx_assets($has,$editing) {
    $css=''; $js='';
    $used=static fn(...$keys)=>$editing || array_intersect($keys,array_keys($has));
    // A widget dropped straight on the page gets breathing room; zero specificity, so any design wins.
    $css.=':where(body>[data-smx]){box-sizing:border-box;width:100%;max-width:1200px;margin-inline:auto;padding:24px 20px}';
    if ($used('gallery','slider','portfolio','video','posts','reviews')) {
        $css.='[data-smx] figure{margin:0;min-width:0}.smx-grid,.smx-posts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:16px}.smx-grid img,.smx-posts img,.smx-rail img,[data-smx=video] video{display:block;width:100%;height:auto;border-radius:14px}.smx-grid img,.smx-posts img{aspect-ratio:4/3;object-fit:cover}.smx-posts :is(strong,small),.smx-grid figcaption{display:block;margin-top:8px}:where(.smx-posts a){color:inherit;text-decoration:none}:where(.smx-posts a:hover strong){text-decoration:underline}.smx-grid img{cursor:zoom-in}';
        if(!$editing)$css.='[data-smx] .smx-placeholder{display:none}';
        if($editing)$css.='.smx-placeholder{background:#eff5ff;color:#214572;padding:36px;text-align:center;border-radius:12px;border:1px dashed #8caada}';
    }
    if ($used('gallery','portfolio')) {
        $css.='dialog.smx-light{max-width:94vw;max-height:96vh;background:#111827;border:none;border-radius:14px;padding:12px;color:white}dialog.smx-light::backdrop{background:#10131bd9}.smx-light img{display:block;max-width:87vw;max-height:74vh;object-fit:contain;margin:auto}.smx-light button{cursor:pointer;color:white;background:transparent;border:none;padding:10px 16px;font-size:18px}';
        $js.= <<<'JS'
each('.smx-grid',grid=>{
 grid.addEventListener('click',e=>{
  const a=e.target.closest('a');
  if(!a||!a.querySelector('img')||e.ctrlKey||e.metaKey||!window.HTMLDialogElement||!/^https?:$/.test(a.protocol))return;
  e.preventDefault();
  const links=[...grid.querySelectorAll('a')].filter(l=>!l.closest('[hidden]')&&l.querySelector('img')&&/^https?:$/.test(l.protocol));
  let i=links.indexOf(a);
  const d=document.createElement('dialog'),image=new Image();
  d.className='smx-light';d.setAttribute('aria-label','Gallery preview');d.append(image);
  const show=n=>{i=(i+n+links.length)%links.length;image.src=links[i].href;image.alt=links[i].querySelector('img').alt};
  for(const [label,step] of [['Previous',-1],['Next',1],['Close',0]]){
   const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=()=>step?show(step):d.close();d.append(b);
  }
  d.onkeydown=ev=>{if(ev.key==='ArrowLeft')show(-1);if(ev.key==='ArrowRight')show(1)};
  d.onclick=ev=>{if(ev.target===d)d.close()};
  let from=null;
  image.ontouchstart=ev=>{from=ev.touches.length===1?ev.touches[0].clientX:null};
  image.ontouchend=ev=>{if(from===null)return;const dx=ev.changedTouches[0].clientX-from;from=null;if(Math.abs(dx)>40)show(dx<0?1:-1)};
  d.onclose=()=>{d.remove();a.focus()};document.body.append(d);show(0);d.showModal();
 });
});
JS;
    }
    if ($used('slider','reviews')){
        $css.='.smx-rail{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:thin;gap:16px}.smx-rail>figure{flex:0 0 100%;scroll-snap-align:start;box-sizing:border-box}.smx-rail img{aspect-ratio:16/9;object-fit:cover}.smx-controls{display:flex;justify-content:flex-end;gap:8px;padding-top:8px}.smx-controls button{border:1px solid #d6deea;background:#fff;color:#182d46;border-radius:24px;padding:8px 16px;cursor:pointer}[data-smx=reviews] figure{padding:clamp(18px,4vw,44px);border-radius:16px;background:#f3f6fb;color:#192c49}[data-smx=reviews] blockquote{margin:0 0 1em;font-size:1.3em}';
        $js.= <<<'JS'
each('.smx-controls',bar=>bar.onclick=e=>{
 const b=e.target.closest('[data-step]'),r=bar.previousElementSibling;if(!b||!r?.children.length)return;
 const list=[...r.children],x=r.getBoundingClientRect().left;
 const current=list.reduce((best,f,i)=>Math.abs(f.getBoundingClientRect().left-x)<Math.abs(list[best].getBoundingClientRect().left-x)?i:best,0);
 list[(current+Number(b.dataset.step)+list.length)%list.length]?.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth',block:'nearest',inline:'start'});
});
JS;
    }
    if($used('loop')){
        $css.='.smx-loop{display:grid;gap:20px;grid-template-columns:repeat(3,minmax(0,1fr))}';
        foreach([1,2,4,5,6] as $n) $css.='[data-smx=loop][data-cols="'.$n.'"] .smx-loop{grid-template-columns:repeat('.$n.',minmax(0,1fr))}';
        $css.='.smx-loop>article{min-width:0;display:flex;flex-direction:column;overflow:hidden;border:1px solid #8794af45;border-radius:14px;overflow-wrap:anywhere}.smx-loop>p{grid-column:1/-1}.smx-loop .smx-media img{display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:cover}.smx-loop .smx-body{display:flex;flex-direction:column;align-items:flex-start;gap:8px;padding:16px;flex:1}.smx-loop .smx-body>*{margin:0}.smx-loop h3{font-size:1.15em;line-height:1.35}.smx-loop h3 a{color:inherit;text-decoration:none}.smx-loop time{font-size:.85em;opacity:.7}.smx-loop .smx-price{font-weight:600}.smx-loop .smx-more{margin-top:auto;font-weight:600}';
        $css.='@media(max-width:1024px){[data-smx=loop][data-cols] .smx-loop{grid-template-columns:repeat(2,minmax(0,1fr))}[data-smx=loop][data-cols="1"] .smx-loop{grid-template-columns:minmax(0,1fr)}}@media(max-width:640px){[data-smx=loop][data-cols][data-cols] .smx-loop{grid-template-columns:minmax(0,1fr)}}';
        if($editing)$css.='.smx-loop>*{pointer-events:none}';
    }
    if($used('clock')){
        $css.='[data-smx=clock] output{display:block;font-size:clamp(22px,4vw,44px);font-variant-numeric:tabular-nums;font-weight:600}';
        $js.= <<<'JS'
each('[data-smx=clock]',el=>{
 const end=Date.parse(el.dataset.value),out=el.querySelector('output');
 if(!Number.isFinite(end)||!out){el.hidden=true;return}
 let timer;
 function tick(){
  clearTimeout(timer);if(document.hidden||!el.isConnected)return;
  const t=Math.ceil((end-Date.now())/1000);
  if(t<=0){out.textContent='Ended';return}
  out.textContent=Math.floor(t/86400)+'d '+[Math.floor(t/3600)%24,Math.floor(t/60)%60,t%60].map(v=>String(v).padStart(2,'0')).join(':');
  timer=setTimeout(tick,1000);
 }
 document.addEventListener('visibilitychange',tick);tick();
});
JS;
    }
    if($used('progress')){
        $css.='.smx-meter{background:#1464ee;color:white;font:13px system-ui;padding:5px}';
        if(!$editing) $css.='.smx-meter{position:fixed;inset:0 0 auto;height:4px;z-index:9998;padding:0;font-size:0;transform-origin:left;transform:scaleX(0)}';
        $js.= <<<'JS'
each('.smx-meter',m=>{
 let pending=false;const update=()=>{if(pending)return;pending=true;requestAnimationFrame(()=>{pending=false;const max=document.documentElement.scrollHeight-innerHeight;m.style.transform='scaleX('+(max>0?Math.min(1,Math.max(0,scrollY/max)):0)+')'})};
 update();addEventListener('scroll',update,{passive:true});addEventListener('resize',update);addEventListener('load',update);
});
JS;
    }
    if($used('toc')){
        $css.='[data-smx=toc]{padding:1.1em;border:1px solid #d6deea;border-radius:14px}[data-smx=toc] ol{margin-bottom:0;padding-left:1.5em}:where([data-smx=toc] a){color:inherit;text-decoration:none}:where([data-smx=toc] a:hover){text-decoration:underline}';
        $js.= <<<'JS'
each('[data-smx=toc]',box=>{
 const list=box.querySelector('ol');if(!list)return;list.replaceChildren();
 each('h2,h3',h=>{
  if(!h.textContent.trim()||h.closest('nav,footer,header,[data-smx=toc]')||!h.getClientRects().length)return;
  if(!h.id){
   const slug=h.textContent.trim().toLowerCase().replace(/[^\p{L}\p{N}]+/gu,'-').replace(/^-|-$/g,'')||'section';
   let id=slug,n=1;while(document.getElementById(id))id=slug+'-'+(++n);h.id=id;
  }
  const a=document.createElement('a'),li=document.createElement('li');a.href='#'+encodeURIComponent(h.id);a.textContent=h.textContent.trim();li.append(a);list.append(li);
 });
 box.hidden=!list.children.length;
});
JS;
    }
    if($used('share','search')){
        $css.='[data-smx=search] form{display:flex;gap:8px;flex-wrap:wrap}[data-smx=search] input{flex:1;min-width:0;padding:10px;border:1px solid #cbd5e1;border-radius:8px}[data-smx=search] button,[data-smx=share] button{padding:10px 16px;border:0;border-radius:10px;background:#155cd9;color:white;cursor:pointer}';
        if($used('share'))$js.= <<<'JS'
each('[data-smx=share] button',b=>b.onclick=async()=>{
 const url=location.origin+location.pathname;
 try{if(navigator.share)await navigator.share({url,title:document.title});else{await navigator.clipboard.writeText(url);b.nextElementSibling.textContent=' Link copied'}}
 catch(e){if(e.name!=='AbortError')prompt('Copy page address',url)}
});
JS;
    }
    if($used('chat')) {
        $css.='[data-smx=chat] a{display:inline-block;padding:12px 18px;background:#087b54;color:white;border-radius:30px;font-weight:600;text-decoration:none}';
        if(!$editing)$css.='[data-smx=chat] span{display:none}[data-smx=chat] a{position:fixed;right:18px;bottom:max(18px,env(safe-area-inset-bottom));z-index:1000}';
    }
    if($used('prices'))$css.='[data-smx=prices]>div{display:flex;justify-content:space-between;gap:14px;padding:16px 0;border-bottom:1px solid #64748b42}';
    if($used('headline'))$css.='@media(prefers-reduced-motion:no-preference){[data-smx=headline] em{display:inline-block;animation:smxReveal .65s ease-out both}@keyframes smxReveal{from{opacity:0;translate:0 .55em}to{opacity:1;translate:0 0}}}';
    if($used('flip','menu'))$css.='[data-smx=flip] details,[data-smx=menu] details{padding:18px;border-radius:12px;border:1px solid #d6deea}[data-smx] summary{cursor:pointer;font-weight:600}[data-smx=menu] [role=navigation]{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(150px,100%),1fr));gap:12px;padding:18px 0}@media(prefers-reduced-motion:no-preference){[data-smx=flip] details[open] p{animation:smxFlip .32s ease-out}@keyframes smxFlip{from{transform:perspective(480px) rotateX(-80deg);opacity:0}}}';
    if($used('chart'))$css.='[data-smx=chart]>div{display:grid;grid-template-columns:1fr 2fr auto;gap:12px;align-items:center}[data-smx=chart] meter{width:100%;height:22px}';
    if($used('layout','rooms','plans','services','controls')){
        $css.= <<<'CSS'
.smx-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:16px}
.smx-cards>article{padding:clamp(16px,3vw,32px);border:1px solid #8794af45;border-radius:16px;min-width:0;overflow-wrap:anywhere}
.smx-cards>article>:first-child{margin-top:0}.smx-cards>article>:last-child{margin-bottom:0}
[data-smx=plans] article:nth-child(2){background:#183965;color:white}
[data-smx=plans] article:nth-child(2)>*{color:inherit}
CSS;
        if($used('controls')){
        $css.= <<<'CSS'
@media(hover:hover) and (prefers-reduced-motion:no-preference){
[data-smx][data-effect=lift] > :is(.smx-cards,.smx-grid,.smx-posts)>*{transition:translate .18s}
[data-smx][data-effect=lift] > :is(.smx-cards,.smx-grid,.smx-posts)>*:hover{translate:0 -4px}}
[data-smx][data-mode]>:is(.smx-grid,.smx-posts,.smx-cards){--tracks:repeat(var(--smx-n,3),minmax(0,1fr));display:grid;grid-template-columns:var(--tracks);gap:var(--smx-gap,16px);padding:var(--smx-pad,0)}
[data-smx][data-mode=flow]>:is(.smx-grid,.smx-posts,.smx-cards){display:flex;flex-wrap:wrap}
[data-smx][data-mode=flow]>:is(.smx-grid,.smx-posts,.smx-cards)>*{box-sizing:border-box;min-width:0;flex:1 1 calc((100% + var(--smx-gap,16px)) / var(--smx-n,3) - var(--smx-gap,16px))}
[data-smx][data-mode=masonry]>:is(.smx-grid,.smx-posts,.smx-cards){display:block;column-count:var(--smx-n,3)}
[data-smx][data-mode=masonry]>:is(.smx-grid,.smx-posts,.smx-cards)>*{break-inside:avoid;margin:0 0 var(--smx-gap,16px)}
[data-smx][data-mode=masonry] img{aspect-ratio:auto}
.smx-filters{display:flex;gap:6px;flex-wrap:wrap;margin:12px 0}
.smx-filters button,[data-smx] .smx-more{cursor:pointer;font:inherit;border:1px solid #8696a86b;border-radius:22px;background:transparent;color:inherit;padding:6px 16px}
.smx-filters [aria-pressed=true]{color:white;background:#164da7}
[data-smx] .smx-more{margin-top:12px}
[data-smx] :is(.smx-grid,.smx-posts,.smx-cards)>[hidden],[data-smx] .smx-more[hidden]{display:none!important}
CSS;
        foreach([0,8,16,24,32,48] as $v)foreach(['gap','pad'] as $key)$css.='[data-smx][data-'.$key.'="'.$v.'"]{--smx-'.$key.':'.$v.'px}';
        foreach(['wide'=>'(min-width:1025px)','mid'=>'(min-width:641px) and (max-width:1024px)','small'=>'(max-width:640px)'] as $key=>$mq){
            $css.='@media '.$mq.'{';
            foreach(range(1,6) as $n)$css.='[data-smx][data-'.$key.'="'.$n.'"]{--smx-n:'.$n.'}';
            $css.='[data-smx][data-'.$key.'=auto]>:is(.smx-grid,.smx-posts,.smx-cards){--tracks:repeat(auto-fit,minmax(min(220px,100%),1fr));columns:220px auto}[data-smx][data-'.$key.'=auto][data-mode=flow]>div>*{flex-basis:min(220px,100%)}}';
        }
        }
        if(isset($has['filters']))$js.= <<<'JS'
each('[data-smx][data-mode]',box=>{
 const list=box.querySelector(':scope>:is(.smx-cards,.smx-posts,.smx-grid)');
 if(!list||box.querySelector(':scope>.smx-more'))return;
 const items=Array.from(list.children),names=(box.dataset.tags||'').split(',');
 const tags=items.map((el,i)=>(el.dataset.group||names[i]||'').trim());
 const labels=[...new Set(tags.filter(Boolean))],step=Number(box.dataset.batch)||items.length;
 if(!items.length||(!labels.length&&step>=items.length))return;
 const bar=document.createElement('div'),more=document.createElement('button');
 bar.className='smx-filters';more.className='smx-more';more.type='button';more.textContent='Load more';
 let current='',limit=step;
 function render(){
  let count=0;
  items.forEach((item,i)=>item.hidden=!!(current&&current!==tags[i])||++count>limit);
  more.hidden=count<=limit;
  [...bar.children].forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.filter===current)));
 }
 if(labels.length){
  for(const name of ['',...labels]){
   const b=document.createElement('button');b.type='button';b.textContent=name||'All';b.dataset.filter=name;
   b.onclick=()=>{current=name;limit=step;render()};bar.append(b);
  }
  list.before(bar);
 }
 more.onclick=()=>{limit+=step;render()};list.after(more);render();
});
JS;
    }
    if ($css)echo '<style id="smx-style">'.$css.'</style>';
    if (!$editing && $js)echo '<script id="smx-runtime">(()=>{const start=()=>{const each=(s,f)=>document.querySelectorAll(s).forEach(f);'.$js.'};if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",start,{once:true});else start()})();</script>';
}
