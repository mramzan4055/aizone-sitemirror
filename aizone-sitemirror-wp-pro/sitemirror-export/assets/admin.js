(() => {
  const el = id => document.getElementById(id);
  const node = (tag, text = '', cls = '') => { const n = document.createElement(tag); if (text) n.textContent = text; if (cls) n.className = cls; return n; };
  if (!el("smwp-app")) return;
  let active = null, timer = null, working = false, failures = 0, inventory = [], reading = null, scanId = 0;
  const terminal = j => ['ready','ready_with_warnings','ready_incomplete','failed','cancelled','paused'].includes(j?.status);
  const error = msg => { const n = el('smwp-error'); n.textContent = msg || ''; n.hidden = !msg; };
  async function api(path, body) {
    const endpoint = new URL(SMWP.api, location.href);
    if (endpoint.origin !== location.origin) throw new Error('The REST API and WordPress admin need the same origin.');
    const [route, query] = path.split('?');
    if (endpoint.searchParams.has('rest_route')) endpoint.searchParams.set('rest_route', endpoint.searchParams.get('rest_route').replace(/\/?$/, '/') + route);
    else endpoint.pathname = endpoint.pathname.replace(/\/?$/, '/') + route;
    for (const [key, value] of new URLSearchParams(query)) endpoint.searchParams.set(key, value);
    const res = await fetch(endpoint, { method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': SMWP.nonce, ...(body === undefined ? {} : {'Content-Type':'application/json'}) }, body: body === undefined ? undefined : JSON.stringify(body) });
    if (res.headers.get('X-WP-Nonce')) SMWP.nonce = res.headers.get('X-WP-Nonce');
    let data; try { data = await res.json(); } catch (_) { const e = new Error('The WordPress REST API returned a non-JSON response (HTTP '+res.status+'). Check the host log and admin session.'); e.status = res.status; throw e; }
    if (!res.ok) { const e = new Error(data.message || `Request failed (${res.status})`); e.status = res.status; throw e; }
    return data;
  }
  // Never attach the WordPress nonce, cookies, or an admin referrer to a public request.
  async function readPublic(task,controller) {
    const url = new URL(task.ask||task.url);
    if (url.origin !== location.origin || !['http:', 'https:'].includes(url.protocol) || url.username || url.password) throw new Error('Public capture is limited to this website.');
    const timeout = setTimeout(() => controller.abort(), 20000);
    let bytes, type, robots, failed = null;
    try {
      const res = await fetch(url.href, {
        credentials:'omit', mode:'same-origin', redirect:'error', cache:'no-store',
        referrerPolicy:'no-referrer', signal:controller.signal,
        headers: {Accept:task.kind === 'page' ? 'text/html,application/xhtml+xml' : '*/*',...(task.pass?{'X-Smwp-Export':task.pass}:{})}
      });
      if (res.status !== 200) failed = res.status || 0;
      else if (Number(res.headers.get('Content-Length')) > task.limit) failed = 413;
      else {
        type = (res.headers.get('Content-Type') || '').slice(0, 180);
        robots = (res.headers.get('X-Robots-Tag') || '').slice(0, 1024);
        const reader = res.body.getReader(), chunks = [];
        let size = 0;
        for (;;) {
          const {done,value} = await reader.read();
          if (done) break;
          size += value.byteLength;
          if (size > task.limit) { failed = 413; await reader.cancel(); break; }
          chunks.push(value);
        }
        if (!size) failed = 422;
        if (failed === null) {
          bytes = new Uint8Array(size);
          let index = 0;
          for (const chunk of chunks) { bytes.set(chunk,index); index += chunk.length; }
        }
      }
    } catch (_) { failed = 0; }
    finally { clearTimeout(timeout); }
    return {bytes,type,robots,failed};
  }

  // A single REST round trip commits up to three short files or three ordered blocks.
  // Public requests remain anonymous. Only the server chooses the next URLs.
  const base64=bytes=>{let binary='';for(let at=0;at<bytes.length;at+=8192)binary+=String.fromCharCode(...bytes.subarray(at,at+8192));return btoa(binary);};
  let groupSize=8;
  const prefetched=new Map();
  async function assist(job) {
    const task=job.browser_request, path='jobs/'+job.id+'/browser';
    const controller=reading=new AbortController();
    const current=()=>active===job&&!controller.signal.aborted;
    const tasks=[task,...(task.more||[])].slice(0,groupSize);
    const keys=tasks.map(t=>job.id+'|'+t.url);
    for(const key of prefetched.keys())if(!keys.includes(key))prefetched.delete(key);
    try {
      const files=await Promise.all(tasks.map((t,i)=>prefetched.get(keys[i])||readPublic(t,controller)));
      if(!current())return null;
      files.forEach((file,i)=>prefetched.set(keys[i],file));
      if(files.some(f=>f.failed===429)){
        prefetched.clear();
        return api(path,{token:task.token,failure:429});
      }
      // Build only one bounded request at a time. Advance from acknowledged offsets,
      // retaining prefetched bytes if the server asks for an ordinary upload.
      const packets=[];let weight=0;
      for(let i=0;i<tasks.length&&packets.length<groupSize;i++){
        const t=tasks[i],file=files[i],{bytes,type,robots,failed}=file;
        if(weight>950000)break;
        if(failed!==null){packets.push({token:t.token,failure:failed});continue;}
        if(t.compare&&window.crypto?.subtle&&!t.offset&&/^image\/(png|jpeg|gif|webp|avif)(;|$)/i.test(type)){
          try{
            file.sha ||= await digest(bytes);
            packets.push({token:t.token,digest:file.sha,size:bytes.length,type});
            continue;
          }catch(_){/* Web Crypto is optional. Fall back to checked blocks. */}
        }
        if(!t.offset&&bytes.length>2000&&/^(text|application\/(xhtml|javascript))/i.test(type)&&window.CompressionStream){
          try{
            file.gz ||= new Uint8Array(await new Response(new Blob([bytes]).stream().pipeThrough(new CompressionStream('gzip'))).arrayBuffer());
            if(file.gz.length<=t.block){
              if(packets.length&&weight+file.gz.length*1.34>1000000)break;
              weight+=file.gz.length*1.34;
              packets.push({token:t.token,gz:base64(file.gz),size:bytes.length,type,robots});
              continue;
            }
          }catch(_){/* Send it as it is. */}
        }
        // A reload cannot safely append a newly fetched image to an old partial file.
        let offset=file.token===t.token ? t.offset : 0;
        file.token=t.token;
        for(;offset<bytes.length&&packets.length<groupSize;offset+=t.block){
          const end=Math.min(bytes.length,offset+t.block);
          // One request stays under a megabyte, whatever the pages weigh.
          if(packets.length&&weight+(end-offset)*1.34>1000000)break;
          weight+=(end-offset)*1.34;
          packets.push({token:t.token,offset,data:base64(bytes.subarray(offset,end)),type,robots,last:end===bytes.length});
        }
        // The rest of this file goes first with the next request.
        if(offset<bytes.length)break;
      }
      if(!current())return null;
      try{
        return await api(path,packets.length===1?packets[0]:{...packets[0],extra:packets.slice(1)});
      }catch(e){
        if(packets.length<=1||![400,413].includes(e.status)||!current())throw e;
        groupSize=1;
        return api(path,packets[0]);
      }
    }finally{reading=null;if(!current()||active?.id!==job.id)prefetched.clear();}
  }

  const $ = id => el('smwp-' + id);
  const form = $('form'), fields = form.elements, mode = $('capture');
  const sheet = $('sheet'), dashboard=$('dashboard');
  let review=$('app').dataset.review==='1';
  function openWorkspace(){
    if(!dashboard||dashboard.hidden)return;
    dashboard.hidden=true;$('import-log').hidden=true;sheet.hidden=false;$('tools-open').hidden=false;
    if(!scan&&!scanning&& !active)initialize();
  }
  const icon = key => $('icons').content.querySelector('[data-icon="'+key+'"] svg').cloneNode(true);
  const running = () => !!active && !terminal(active);
  // Older exports also counted files of other websites as missing.
  const partial = job => job.status === 'ready_incomplete' && (job.pages_failed>0||job.assets_failed>0||!(job.quality?.blocked_assets||job.quality?.source_issues||job.seo?.unresolved));
  const plural = (n, singular) => Number(n || 0).toLocaleString()+' '+singular+(n===1?'':'s');
  const size = bytes => bytes < 1048576 ? Math.ceil(bytes / 1024)+' KB' : (bytes / 1048576).toFixed(1)+' MB';
  const formatName = j => j.format==='static' ? 'HTML' : 'WordPress';
  const pathOf = url => { try {return decodeURI(new URL(url).pathname);} catch (_) {return url;} };
  const dialog = id => { const d=$(id); d.showModal(); d.querySelector('.sm-dialog-body').scrollTop=0; };
  const setText = (target,value) => { if(target.textContent!==value) target.textContent=value; };
  const announce = message => setText($('live'),message);
  const alertIn = (out,msg) => {out.hidden=!msg;out.textContent=msg||'';if(msg)out.scrollIntoView({block:'nearest'});};
  const tell = e => {
    const alert = document.querySelector('#smwp-app dialog[open] [role=alert]');
    if(alert) alertIn(alert,e.message);
    else { error(e.message); $('error').scrollIntoView({block:'nearest'}); }
  };
  const action = (label,fn,style='sm-link',symbol='') => {
    const button=node('button',label,style); button.type='button';
    if(symbol) button.prepend(icon(symbol));
    button.onclick=async()=>{
      if(button.disabled)return;
      button.disabled=true;
      try{await fn(button);}catch(e){tell(e);}
      finally{button.disabled=false;}
    };
    return button;
  };
  const digest = async bytes => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),b=>b.toString(16).padStart(2,'0')).join('');
  // Downloads belong to the page, not to a button: opening another part of the screen does not stop them.
  const downloads = new Map();
  const paint=id=>document.querySelectorAll('[data-zip="'+id+'"]').forEach(a=>{
    const label=a.querySelector('[data-label]'),text=downloads.get(id);
    label.textContent=text||label.dataset.label;a.toggleAttribute('aria-busy',!!text);
  });
  const say=(id,text)=>{if(text)downloads.set(id,text);else downloads.delete(id);paint(id);};
  const slow=new Set();
  window.addEventListener('beforeunload',ev=>{if(slow.size){ev.preventDefault();ev.returnValue='';}});
  const hand=(href,name)=>{const file=node('a');file.href=href;file.download=name;document.body.append(file);file.click();file.remove();};
  // The web server hands out the file itself: full speed, and the browser keeps on downloading when this page is closed.
  async function direct(job){
    const d=await api('jobs/'+job.id+'/link',{}),url=new URL(d.url,location.href);
    if(url.origin!==location.origin)throw Error('Another address.');
    const ctl=new AbortController(),timer=setTimeout(()=>ctl.abort(),15000);
    try{
      const res=await fetch(url.href,{headers:{Range:'bytes=0-3'},cache:'no-store',redirect:'error',credentials:'same-origin',signal:ctl.signal});
      const total=Number(res.status===206?(res.headers.get('content-range')||'').split('/')[1]:res.status===200?res.headers.get('content-length'):0);
      if(total!==d.size||/text\/html/i.test(res.headers.get('content-type')||''))throw Error('Not available.');
      const first=(await res.body.getReader().read()).value;
      if(!first||first[0]!==80||first[1]!==75)throw Error('Not a ZIP.');
    }finally{clearTimeout(timer);ctl.abort();}
    hand(url.href,d.name);
  }
  async function saveArchive(job){
    if(downloads.has(job.id))return;
    say(job.id,'Starting…');
    try{
      await direct(job);
      say(job.id,'Download started');announce('Your browser is downloading the ZIP. You can go on working here.');
      setTimeout(()=>say(job.id),4000);return;
    }catch(_){/* This host keeps the address closed. The parts below always work. */}
    slow.add(job.id);
    const block=4194304,parts=[];
    let total=job.zip_bytes||0,done=0,name='website.zip',next=0;
    const part=async i=>{
      const url=new URL(job.download,location.href),offset=i*block;url.searchParams.set('part',String(i));
      for(let attempt=0;;attempt++){
        const ctl=new AbortController(),timer=setTimeout(()=>ctl.abort(),120000);
        try{
          const res=await fetch(url.href,{credentials:'same-origin',mode:'same-origin',redirect:'error',cache:'no-store',signal:ctl.signal});
          if(!res.ok||!res.headers.get('content-type')?.startsWith('application/zip')){
            const e=new Error('The server did not return a ZIP. Refresh WordPress and try again.');
            e.stop=res.status<500&&res.status!==429;throw e;
          }
          const size=Number(res.headers.get('X-SiteMirror-Total')),hash=res.headers.get('X-SiteMirror-SHA256');
          if(!Number.isSafeInteger(size)||size<=0||total&&size!==total||res.headers.get('X-SiteMirror-Offset')!==String(offset)||!hash)throw Error('The server returned a different ZIP part.');
          total=size;
          const buf=new Uint8Array(await res.arrayBuffer());
          if(buf.length!==Math.min(block,total-offset)||await digest(buf)!==hash)throw Error('A download part was incomplete.');
          if(!i){
            if(buf[0]!==80||buf[1]!==75||buf[2]!==3||buf[3]!==4)throw Error('This file is not a valid ZIP.');
            name=(res.headers.get('content-disposition')||'').match(/filename="([^"]+\.zip)"/i)?.[1]||name;
          }
          parts[i]=new Blob([buf]);done+=buf.length;say(job.id,'Downloading '+Math.floor(100*done/total)+'%');return;
        }catch(e){
          if(e.stop||attempt===4)throw e;
          await new Promise(resolve=>setTimeout(resolve,800*(attempt+1)));
        }finally{clearTimeout(timer);}
      }
    };
    try {
      say(job.id,'Downloading 0%');
      await part(next++);
      // Several parts at once, so the time one request needs to begin no longer counts for each of them.
      const lane=async()=>{while(next*block<total)await part(next++);};
      await Promise.all(Array.from({length:5},lane));
      const zip=new Blob(parts,{type:'application/zip'});
      const end=new DataView(await zip.slice(-22).arrayBuffer());
      if(zip.size!==total||end.getUint32(0,true)!==0x06054b50||end.getUint32(12,true)+end.getUint32(16,true)!==total-22)throw Error('The ZIP is incomplete. Create a new export.');
      if(job.zip_hash&&total<=33554432&&await digest(await zip.arrayBuffer())!==job.zip_hash)throw Error('The saved ZIP changed. Create a new export.');
      const href=URL.createObjectURL(zip);hand(href,name);
      setTimeout(()=>URL.revokeObjectURL(href),90000);
      announce('ZIP checked and sent to your browser.');
    }catch(e){
      const box=document.querySelector('#smwp-app dialog[open] [role=alert]')||$('error');
      alertIn(box,e.message+' No file was saved.');
      box.append(action('Retry download',()=>{alertIn(box,'');return saveArchive(job);}));
    }finally{slow.delete(job.id);say(job.id);}
  }
  const link = (job,label,report=false,primary=false) => {
    const a=node('a','',primary?'sm-button sm-primary':'sm-link'),text=node('span',label);
    text.dataset.label=label;text.setAttribute('data-label',label);a.append(text);
    a.href=report?job.report:job.download;
    if(primary)a.prepend(icon('down'));
    if(!report&&window.crypto?.subtle&&typeof Blob.prototype.arrayBuffer==='function'){
      a.onclick=ev=>{
        if(ev.ctrlKey||ev.metaKey||ev.shiftKey||ev.altKey)return;
        ev.preventDefault();saveArchive(job);
      };
      a.dataset.zip=job.id;
      if(downloads.has(job.id)){text.textContent=downloads.get(job.id);a.setAttribute('aria-busy','');}
    }
    return a;
  };
  document.querySelectorAll('#smwp-app dialog').forEach(d=>{
    d.querySelectorAll('[data-close]').forEach(b=>b.onclick=()=>d.close());
    d.addEventListener('click',ev=>{
      if(ev.target!==d)return;
      const r=d.getBoundingClientRect();
      if(ev.clientX<r.left||ev.clientX>r.right||ev.clientY<r.top||ev.clientY>r.bottom)d.close();
    });
  });
  $('tools-open').onclick=()=>dialog('tools');

  // Keep the first screen usable without requiring a single field.
  let config, scan=null, diagnostics=null, scanning=false, starting=false, cancelling=false, jobs=[], listVersion=0;
  let postKind='',pageKind='',picked=new Set(), repairs=new Set(), repairRows=[], repairParent=null;
  const defaults = {scope:'all',which:'published',format:'static',local_search:true,
    capture:'auto',outside:true,destination:'',asset_hosts:'',legacy_sites:'',max_mb:3000, post_ids:[]};
  function readForm(){
    return {
      format:fields.format.value,scope:fields.scope.value==='selected'?'selected':'all',capture:mode.value,
      which:fields.scope.value==='selected'?config?.which||'published':fields.scope.value,
      asset_hosts:$('hosts').value.trim(),destination:$('destination').value.trim(),
      legacy_sites:$('legacy').value.trim(),max_mb:Number($('budget').value),
      local_search:fields.local_search.checked,outside:fields.outside.checked,
      post_ids:fields.scope.value==='selected'?[...picked]:[]
    };
  }
  function updateForm(){
    const choose=fields.scope.value==='selected';
    $('selection').hidden=!choose;
    $('format-note').textContent=fields.format.value==='static'?'For static hosting or editing HTML.':'To move it into another WordPress site.';
    const methods={auto:'Copy eligible local files directly. Use public requests for pages and other files.',
      browser:'Keep the export tab open. This browser reads public files on the same domain without login cookies.',
      server:'WordPress reads public files from the server. Some hosts may block these requests.'};
    $('method-note').textContent=mode.disabled?'Browser capture needs a trusted administrator on the same domain as the website.':methods[mode.value];
    if(choose)drawPicker();
  }
  function setForm(values){
    fields.scope.value=values.scope==='selected'?'selected':values.which;
    for(const key of ['format','destination','capture','asset_hosts','legacy_sites','max_mb'])fields[key].value=values[key];
    if(mode.disabled)mode.value='server';
    fields.local_search.checked=values.local_search;
    fields.outside.checked=values.outside;
    picked=new Set(values.post_ids);$('filter').value='';postKind='';
    form.querySelectorAll('[aria-invalid]').forEach(i=>i.removeAttribute('aria-invalid'));
    alertIn($('invalid'),'');updateForm();
  }
  function openOptions(){
    if(starting||running())return;
    setForm(config);$('advanced').open=false;dialog('options');
  }
  $('customize').onclick=openOptions;
  $('reset').onclick=()=>{setForm(defaults);$('options').querySelector('.sm-dialog-body').scrollTop=0;};
  form.querySelectorAll('[name=scope],[name=format],#smwp-capture').forEach(i=>i.onchange=updateForm);
  form.addEventListener('input',ev=>{ev.target.removeAttribute('aria-invalid');alertIn($('invalid'),'');});
  function invalid(input,msg){
    if($('advanced').contains(input))$('advanced').open=true;
    input.setAttribute('aria-invalid','true');alertIn($('invalid'),msg);input.focus();return false;
  }
  function validate(values){
    const safeURL=str=>{try{
      const url=new URL(str);
      return ['http:','https:'].includes(url.protocol)&&!url.username&&!url.password&&!url.hash&&!url.search&&!/[?#\s]/.test(str);
    }catch(_){return false;}};
    if(values.scope==='selected'&&!values.post_ids.length)return invalid($('filter'),'Tick at least one page, or choose Published.');
    if(values.destination&&!safeURL(values.destination))return invalid($('destination'),'Enter a full address starting with https://, without a query or fragment.');
    const parts=s=>s.toLowerCase().split(/[\s,]+/).filter(Boolean);
    if(parts(values.asset_hosts).length>50||parts(values.asset_hosts).some(h=>!/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/.test(h)))
      return invalid($('hosts'),'Enter up to 50 hostnames without a path or https://.');
    if(parts(values.legacy_sites).length>20||parts(values.legacy_sites).some(h=>!safeURL(h)))return invalid($('legacy'),'Enter up to 20 full website addresses.');
    if(!$('budget').validity.valid)return invalid($('budget'),'Choose a whole number between 20 and 3,900.');
    return true;
  }
  form.onsubmit=ev=>{
    ev.preventDefault();
    const draft=readForm();
    if(!validate(draft))return;
    config=draft;$('options').close();
    updateIdle();
    $('start').focus();
  };
  // 'list' marks the tag, author and category pages that only "All" takes.
  const visibleRoutes=()=>config.scope==='selected'?inventory.filter(r=>config.post_ids.includes(Number(r.post_id))):
    config.which==='all'?inventory:inventory.filter(r=>!r.list);
  const which=document.querySelectorAll('#smwp-which input');
  which.forEach(input=>input.onchange=()=>{
    if(!input.checked||starting||running())return;
    config.scope='all';config.which=input.value;updateIdle();
  });
  // One chip for each kind of page, with its number. Radio buttons, so the arrow keys work.
  function kinds(box,rows,now,onPick){
    const n=new Map();rows.forEach(r=>n.set(r.group||'Pages',(n.get(r.group||'Pages')||0)+1));
    box.replaceChildren();box.hidden=n.size<2;
    if(!n.has(now))now='';
    if(n.size>1)[['',rows.length],...[...n].sort((a,b)=>b[1]-a[1])].forEach(([name,count])=>{
      const label=node('label'),input=node('input');
      input.type='radio';input.name=box.id;input.checked=name===now;input.onchange=()=>onPick(name);
      label.append(input,node('span',(name||'Every kind')+' '+count.toLocaleString('en-US')));box.append(label);
    });
    return now;
  }
  const canStart=()=>!!(diagnostics?.dom&&diagnostics.zip&&diagnostics.private_workspace&&scan?.total);
  const outputs=document.querySelectorAll('#smwp-ready [name=smwp-output]');
  outputs.forEach(input=>input.onchange=()=>{
    if(!input.checked||starting||running())return;
    config.format=input.value;fields.format.value=input.value;updateIdle();
  });
  function updateIdle(){
    outputs.forEach(input=>{input.checked=input.value===config.format;input.disabled=starting;});
    const chosen=config.scope==='selected', rows=visibleRoutes();
    which.forEach(input=>{input.checked=!chosen&&input.value===config.which;input.disabled=starting||scanning;});
    const told=n=>scan?n.toLocaleString('en-US'):scanning?'…':'–';
    document.querySelector('#smwp-which [data-n=published]').textContent=told(scan?.published_total);
    document.querySelector('#smwp-which [data-n=all]').textContent=told(scan?.total);
    const h=scan?.hidden||{},left=[[h.draft,'draft','drafts'],[h.private,'private page','private pages'],[h.password,'page with a password','pages with a password']]
      .filter(([n])=>n>0).map(([n,one,many])=>n.toLocaleString('en-US')+' '+(n===1?one:many));
    $('which-note').textContent=chosen?'You chose '+plural(rows.length,'page')+' yourself. Pick Published or All to change that.':
      scan?(left.length?'Never exported: '+left.join(', ')+'. ':'')+'Only pictures, icons and videos that these pages show are copied.':'';
    const pending=review&&jobs.some(j=>!terminal(j)&&j.compatible!==false);
    $('pending').hidden=!pending;
    const ready=!pending&&canStart()&&!scanning&&!starting&&!running()&&rows.length>0;
    $('start').disabled=!ready;
    $('start').querySelector('span').textContent=starting?'Preparing…':config.format==='static'?'Export HTML':'Export for WordPress';
    $('customize').disabled=starting||scanning;
    $('pages-open').disabled=scanning||starting||!scan;
    $('count').textContent=scanning?'Finding pages…':scan?plural(rows.length,'page')+(chosen?' selected':''):'Scan unavailable';
    $('target').hidden=!config.destination;
    $('target').textContent=config.destination?'SEO links will use '+config.destination:'';
    const note=scan?.at_limit?'The page limit was reached. Review your selection before exporting.':
      chosen&&!rows.length?'These pages are no longer available. Choose another selection.':'';
    $('limit').textContent=note;$('limit').hidden=!note;
    if(!active){
      $('subtitle').textContent=config.format==='static'?
        (chosen?'Save selected pages, images and SEO metadata in one ZIP.':'Save public pages, images and SEO for static hosting.'):
        'Pages, pictures and menus, to bring into another WordPress. The database and plugins are not in it.';
    }
  }
  async function discover(){
    const seq=++scanId;
    scanning=true;updateIdle();
    try{
      const data=await api('discovery?optional=1');
      if(seq!==scanId)return;
      scan=data;inventory=data.routes||[];
      const available=new Set(inventory.map(r=>Number(r.post_id)).filter(Boolean));
      config.post_ids=config.post_ids.filter(id=>available.has(id));
      if(!data.total)throw new Error('No public pages were found. Check your WordPress visibility settings.');
      if($('pages').open)drawInventory();
    }catch(e){if(seq===scanId){scan=null;inventory=[];problem(e.message,discover);if($('pages').open)$('pages').close();}}
    finally{if(seq===scanId){scanning=false;updateIdle();}}
  }
  // Filtering is local and only a small part of a large site is rendered at once.
  function drawList(list,rows,query,keys,selected,onPick){
    const q=query.trim().toLowerCase();
    const matches=q?rows.filter(r=>[r.label,r.url,r.type,pathOf(r.url)].join(' ').toLowerCase().includes(q)):rows;
    list.replaceChildren();list.scrollTop=0;
    let index=0;
    function appendChunk(){
      const to=Math.min(index+80,matches.length);
      for(;index<to;index++){
        const r=matches[index], item=node(selected?'label':'div','','sm-option');
        if(selected){
          const c=node('input');c.type='checkbox';const key=keys(r);c.checked=selected.has(key);
          c.onchange=()=>{if(c.checked)selected.add(key);else selected.delete(key);onPick();};
          item.append(c);
        }
        const title=node('span');
        title.append(node('strong',r.label||pathOf(r.url)),node('small',r.error||r.url));
        item.append(title);list.append(item);
      }
      if(index<matches.length){
        list.append(action('Show more',button=>{
          const pos=list.lastElementChild.previousElementSibling;button.remove();appendChunk();
          const next=pos?.nextElementSibling;
          if(next){const focus=next.querySelector('input')||next;focus.tabIndex=focus.matches('input')?0:-1;focus.focus();}
        }));
      }
    }
    appendChunk();
    if(!matches.length)list.append(node('p',q?'No pages match your search.':'No pages available.','sm-hint'));
    return matches.length;
  }
  function drawInventory(){
    const rows=visibleRoutes();pageKind=kinds($('page-kinds'),rows,pageKind,k=>{pageKind=k;drawInventory();$('page-kinds').querySelector('input:checked')?.focus();});
    const num=drawList($('discovery'),pageKind?rows.filter(r=>(r.group||'Pages')===pageKind):rows,$('page-search').value);
    $('page-total').textContent=plural(num,'page');
    $('excluded').textContent=scan&&config.scope==='all'?
      [config.which==='published'?'Category pages, and the second and later pages of a list, join the export when one of these pages links to them. Tag and author lists stay out.':'',
       scan.excluded_total?plural(scan.excluded_total,'page')+' hidden from search engines '+(scan.excluded_total===1?'joins':'join')+' only when a page links to '+(scan.excluded_total===1?'it':'them')+'.':''].filter(Boolean).join(' '):'';
  }
  function updateCount(){
    $('selected-count').textContent=picked.size+' selected';$('clear').disabled=!picked.size;
    alertIn($('invalid'),'');
  }
  function drawPicker(){
    const posts=[...new Map(inventory.filter(r=>r.post_id).map(r=>[Number(r.post_id),r])).values()];
    postKind=kinds($('post-kinds'),posts,postKind,k=>{postKind=k;drawPicker();$('post-kinds').querySelector('input:checked')?.focus();});
    const shown=postKind?posts.filter(r=>(r.group||'Pages')===postKind):posts,q=$('filter').value.trim().toLowerCase();
    drawList($('posts'),shown,$('filter').value,r=>Number(r.post_id),picked,updateCount);updateCount();
    const match=q?shown.filter(r=>[r.label,r.url,r.type,pathOf(r.url)].join(' ').toLowerCase().includes(q)):shown;
    $('shown').hidden=!match.length;$('shown').textContent='Select '+(match.length===1?'this one':'these '+match.length.toLocaleString('en-US'));
    $('shown').onclick=()=>{match.forEach(r=>picked.add(Number(r.post_id)));drawPicker();};
  }
  $('pages-open').onclick=()=>{$('page-search').value='';drawInventory();dialog('pages');};
  $('page-search').oninput=drawInventory;
  $('filter').oninput=drawPicker;
  $('clear').onclick=()=>{picked.clear();drawPicker();};
  $('refresh').onclick=async()=>{$('refresh').disabled=true;await discover();$('refresh').disabled=false;};
  $('pick').onclick=()=>{$('pages').close();openOptions();fields.scope.value='selected';updateForm();$('filter').focus();};

  function problem(message,retry){
    error(message);
    if(retry)$('error').append(action('Try again',async()=>{error('');await retry();}));
  }
  function display(state,title,sub){
    sheet.dataset.state=state;
    const idle=state==='idle';
    $('ready').hidden=!idle;$('current').hidden=idle;$('site').hidden=!idle;
    $('meter').hidden=state!=='busy';

    setText($('title'),title);setText($('subtitle'),sub);
    announce(title);
  }
  function newExport(){
    if(running()||starting)return;
    active=null;failures=0;error('');clearTimeout(timer);drawRecent();
    $('results').hidden=true;$('results').replaceChildren();$('job-actions').replaceChildren();
    display('idle','Export your website','');updateIdle();$('title').focus({preventScroll:true});
    if(!canStart())initialize();
  }
  // The server says when its own worker was last seen.
  const background=j=>typeof j.beat==='number'&&j.beat<25&&!j.needs_tab&&!j.browser_request;
  const pageTitle=document.title;let begun=0;
  function progress(j){
    const fraction=(done,total)=>Math.min(1,done/Math.max(total,1));
    const stages={
      pages:['Reading pages',55*fraction(j.pages_done+j.pages_failed,j.pages_total)],
      scan_frozen:['Checking saved pages',55],
      assets:['Saving images and files',55+13*fraction(j.assets_total-(j.assets_open??j.assets_total-j.assets_done-j.assets_failed),j.assets_total)],
      pictures:['Making pictures lighter',68+13*Math.max(j.light?.part||0,fraction(j.light?.i||0,j.light?.n||1))],
      rewrite_assets:['Updating file links',81+2*fraction(j.cursor,j.assets_total)],
      rewrite_pages:['Updating pages',83+9*fraction(j.cursor,j.pages_total)],
      zip:['Creating ZIP',92],
      pack:['Creating ZIP',92+5*fraction(j.pack?.i||0,j.pack?.n||1)],
      check:['Checking ZIP',97+2*fraction(j.pack?.checked||0,j.pack?.n||1)]
    };
    const [stage,percent]=stages[j.stage]||['Preparing files',0];
    const pct=Math.floor(percent);
    document.title='('+pct+'%) '+pageTitle;
    const detail=j.stage==='pages'?j.pages_done+' of '+plural(j.pages_total,'page'):
      j.stage==='assets'?(j.assets_total-(j.assets_open??j.assets_total-j.assets_done))+' of '+plural(j.assets_total,'file'):
      j.stage==='pictures'&&j.light?.n?'The largest '+plural(j.light.i||0,'picture'):
      j.stage==='check'&&j.pack?.n?(j.pack.checked||0)+' of '+plural(j.pack.n,'file'):
      j.stage==='pack'&&j.pack?.n?j.pack.i+' of '+plural(j.pack.n,'file'):stage;
    const subtitle=j.waiting_other?'Continue from the administrator account that started this export.':
      (j.pages_failed?plural(j.pages_failed,'page')+' skipped so far. ':'')+(
        j.deaf?'Your host does not let the server open its own website right now. This tab brings the files instead, so keep it open.':
        j.rest>Date.now()/1000?'Your host asked for a short break. It goes on by itself.':
        background(j)?'You can close this tab. The export goes on by itself until it is finished or you cancel it.':
        j.beat===null&&Date.now()-begun<6000?'Starting…':'Keep this tab open until your ZIP is ready.');
    display('busy',j.waiting_other?'Waiting for the owner':stage,subtitle+(j.stage==='pages'&&j.server?.page>=1.5&&background(j)?' Your server needs about '+Math.round(j.server.page)+' seconds to build one page, so the pages take the most time.':''));
    const live=document.querySelector('[data-live="'+j.id+'"]');if(live)live.textContent=live.dataset.when+' · '+j.pages_done+' of '+plural(j.pages_total,'page');
    const bar=$('meter').querySelector('.sm-bar');
    bar.setAttribute('aria-valuenow',pct);bar.firstElementChild.style.width=pct+'%';
    setText($('percent'),pct+'%');setText($('stage'),(detail===stage?size(j.bytes)+' captured':detail)+(!j.left?(['pages','assets'].includes(j.stage)?' · working out the time':''):j.left<55?' · less than a minute for this step':' · about '+(j.left<90?'1 minute':Math.round(j.left/60)+' minutes')+' for this step'));
    const actions=$('job-actions');
    if(actions.dataset.running!==j.id){
      actions.replaceChildren(action('Pause',()=>stopJob(true),'sm-button'),action('Cancel export',cancel,'sm-link sm-danger'));
      actions.dataset.running=j.id;
    }
  }
  function disclosure(label){
    const details=node('details'),summary=node('summary',label);
    summary.append(icon('right'));details.append(summary);return details;
  }
  function report(job){
    const out=$('results');out.replaceChildren();out.hidden=false;
    const q=job.quality||{}, seo=job.seo;
    if(partial(job)){
      const note=node('div','','sm-outcome');
      const counts=[[job.pages_failed,'missing page'],[job.assets_failed,'missing file']].filter(([n])=>n>0).map(([n,label])=>plural(n,label));
      note.append(node('p',counts.length?counts.join(' · '):'The export reached a limit. Check the report before publishing.'));
      if(job.can_retry)note.append(node('p','You can use this ZIP. To get the missing files, press “Try missing files again”. The ZIP you have stays.'));
      out.append(note);
    }
    const hosts=Object.keys(q.blocked_hosts||{}),live=job.live_hosts||[],lost=job.scope==='selected'?[]:job.lost_links||[];
    if(job.ready&&(job.closed||job.waiting)){
      const note=node('div','','sm-outcome');
      if(job.waiting)note.append(node('p',plural(job.waiting,'page')+' in this ZIP '+(job.waiting===1?'shows':'show')+' only the “Coming soon” page of WooCommerce. Open the store, then export again.'));
      else note.append(node('p',job.closed==='sazavo'?'Your website is closed to visitors at the moment. This ZIP holds the real pages.':'Your store is still in “Coming soon” mode: visitors of your website cannot see the products. This ZIP holds the real pages.'));
      if(job.open_store){const a=node('a','Open the store for everyone','sm-link');a.href=job.open_store;note.append(a);}
      out.append(note);
    }
    if(job.ready&&job.alike>4)out.append(node('p',plural(job.alike,'page')+' look exactly the same. If that is not intended, a maintenance or login page may have been in front of them. Open a few pages before you publish.','sm-outcome'));
    if(job.ready&&(job.copied_outside||hosts.length||live.length||job.lost_links_total||job.plain_links)){
      const box=disclosure('Files and links outside this website'),inner=node('div','','sm-report');
      if(job.copied_outside)inner.append(node('p',plural(job.copied_outside,'file')+' from other websites copied into the ZIP.'));
      if(job.plain_links)inner.append(node('p',plural(job.plain_links,'link')+' to tag, author and date lists became plain text, because those lists are not in this ZIP. Choose “All” to keep them.'));
      if(live.length)inner.append(node('p','Live services stay online and need the internet: '+live.join(', ')+'.'));
      if(hosts.length)inner.append(node('p',plural(q.blocked_assets,'file')+' still '+(q.blocked_assets===1?'loads':'load')+' from '+hosts.slice(0,8).join(', ')+(hosts.length>8?' and other websites':'')+'. The pages show them as long as those websites are online.'));
      if(job.scope==='selected'&&job.lost_links_total)inner.append(node('p',plural(job.lost_links_total,'link')+(job.lost_links_total===1?' goes':' go')+' to pages you did not choose. They open on your present website.'));
      if(lost.length){
        inner.append(node('p',plural(job.lost_links_total,'link')+(job.lost_links_total===1?' goes':' go')+' to a page that is not in this ZIP. Correct or remove '+(job.lost_links_total===1?'it':'them')+' on your website:'));
        const list=node('ul');
        lost.forEach(l=>list.append(node('li',l.target+' (on “/'+l.from.replace(/index\.html$/,'')+'”'+(l.pages>1?' and '+plural(l.pages-1,'more page'):'')+')')));
        if(job.lost_links_total>lost.length)list.append(node('li','The audit report lists all of them.'));
        inner.append(list);
      }
      box.append(inner);out.append(box);
    }
    if(job.ready&&job.server?.page>=1.5){
      const box=disclosure('How to make this website faster'),inner=node('div','','sm-report'),v=job.server;
      inner.append(node('p','Your server needs about '+v.page.toFixed(1)+' seconds to build one page. Visitors wait just as long, unless a page cache is on.'));
      const list=node('ul');
      if(!v.opcache)list.append(node('li','OPcache is off. Switch it on in the hosting panel under PHP extensions. It usually helps the most.'));
      if(parseFloat(v.php)<8)list.append(node('li','PHP '+v.php+' is old. A newer version, such as 8.2, is faster. Make a backup first and check that your plugins support it.'));
      if(v.away>=.4)list.append(node('li','A plugin asks another website while your page is being built. This costs '+v.away.toFixed(1)+' seconds for each page.'));
      if(v.ask>150)list.append(node('li','Each page asks the database '+v.ask+' times. Fewer active plugins, or an object cache, make this less.'));
      list.append(node('li','A page cache plugin keeps finished pages ready for visitors, and the next export gets them from there.'));
      inner.append(list);box.append(inner);out.append(box);
    }
    const details=disclosure(job.ready?'Export details':'Technical details');
    const body=node('div','','sm-report');
    if(job.error)body.append(node('p',job.error));
    if(job.ready&&seo){
      body.append(node('p',plural(seo.listed,'sitemap URL')+' · '+(seo.excluded||0)+' excluded from indexes · '+plural(seo.schema,'structured data block')));
    }
    if(job.skipped)body.append(node('p',plural(job.skipped,'duplicate or non-public page')+' skipped.'));
    if(job.reuse_count)body.append(node('p',plural(job.reuse_count,'saved item')+' reused without a new request.'));
    if(job.local_files)body.append(node('p',plural(job.local_files,'file')+' copied directly on this server ('+size(job.local_bytes)+').'));
    if(job.verified_images)body.append(node('p',plural(job.verified_images,'image')+' matched the public copy and skipped re-upload.'));
    if(job.browser_saved)body.append(node('p',plural(job.browser_saved,'file')+' saved through your browser.'));
    const notes=[...new Set([...Object.values(job.recovery_reason||{}),...(job.warnings||[])])];
    if(notes.length){
      const list=node('ul');notes.forEach(n=>list.append(node('li',n)));
      body.append(list);
    }
    const links=node('div','','sm-options');
    if(job.ready||job.failure_report)links.append(link(job,job.ready?'Download audit report':'Download diagnostic report',true));
    if(job.ready&&job.files_kept)links.append(action('Refresh pages',()=>openRepair(job)));
    body.append(links);details.append(body);out.append(details);
  }
  function render(j){
    if(review){
      review=false;
      const url=new URL(location.href);url.searchParams.delete('smwp_format');
      window.history.replaceState(window.history.state,'',url.href);
    }
    const changed=active?.id!==j.id||active?.status!==j.status;
    active=j;if(terminal(j))prefetched.clear();openWorkspace();if(changed)drawRecent();const actions=$('job-actions');
    if(!terminal(j)){ $('results').hidden=true; progress(j);return; }
    document.title=(j.ready?'✓ ':'')+pageTitle;
    delete actions.dataset.running;actions.replaceChildren();
    $('results').hidden=true;
    if(j.ready){
      const incomplete=partial(j);
      const stats=[formatName(j),plural(j.pages_done,'page'),plural(j.assets_done,'asset')];
      if(j.zip_bytes)stats.push(size(j.zip_bytes));
      display(incomplete?'partial':'ready',incomplete?'Your ZIP is ready, with a few files missing':'Your ZIP is ready',stats.join(' · '));
      if(j.lighter>262144)$('subtitle').textContent+=' · pictures made '+size(j.lighter)+' lighter';
      actions.append(link(j,'Download ZIP',false,true));
      if(j.can_retry)actions.append(recoveryButton(j));
      actions.append(action('New export',newExport,'sm-button'));
      report(j);
    }else if(['paused','cancelled'].includes(j.status)){
      const paused=j.status==='paused';
      const done=plural(j.pages_done,'page')+' and '+plural(j.assets_done,'file')+' saved.';
      display(j.status,paused?'Export paused':'Export cancelled',done+' '+(j.can_resume?'Resume from the last completed file.':'Only the original administrator can resume this export.'));
      if(j.can_resume)actions.append(recoveryButton(j,true));
      actions.append(action('New export',newExport,'sm-button'));
    }else{
      const denied=/403|denied|forbidden/i.test(j.error||'');
      const rate=/429|rate limit/i.test(j.error||'');
      const canSwitch=denied&&j.capture==='server'&&diagnostics?.browser;
      const hint=canSwitch?'Try reading the public pages from this browser.':
        denied?'Open your website in a private window. If access is blocked there too, ask your host to check the 403 response.':
        rate?'The host is limiting requests. Wait before starting another export.':j.error||'Review the details and start a new export.';
      display('failed',denied?'Access blocked':rate?'Export paused by host':'Export stopped',hint);
      if(j.can_retry)actions.append(recoveryButton(j,true));
      if(canSwitch)actions.append(action('Use browser mode',()=>{config.capture='browser';newExport();},'sm-button sm-primary'));
      actions.append(action('New export',newExport,canSwitch||j.can_retry?'sm-button':'sm-button sm-primary'));
      if(j.failure_report)actions.append(link(j,'Download diagnostic report',true));
      report(j);
    }
    $('title').focus({preventScroll:true});
  }

  function drawRepair(){
    const counter=()=>{
      $('repair-count').textContent=repairs.size+' selected';
      $('repair-start').disabled=!repairs.size||repairs.size>500||starting;
      alertIn($('repair-error'),repairs.size>500?'Choose up to 500 pages.':'');
    };
    drawList($('repair-list'),repairRows,$('repair-filter').value,r=>r.url,repairs,counter);counter();
  }
  async function openRepair(job){
    if(running()||starting)return;
    const details=await api('jobs/'+job.id+'/details');
    if(active?.id!==job.id||running()||starting||document.querySelector('#smwp-app dialog[open]'))return;
    repairParent=job.id;repairRows=details.pages;
    repairs=new Set(repairRows.filter(r=>r.status==='failed').map(r=>r.url).slice(0,500));
    $('repair-filter').value='';$('repair-filter').oninput=drawRepair;drawRepair();dialog('repair');
  }
  $('repair-start').onclick=async()=>{
    if(!repairs.size||repairs.size>500||starting)return;
    $('repair-start').disabled=true;
    // The server preserves the parent export's scope, format, trusted hosts and destination.
    try{await start('jobs/'+repairParent+'/repair',{pages:[...repairs],settings:{}});}
    finally{$('repair-start').disabled=false;}
  };
  function fileLabel(j){
    const n=node('div','','sm-file'),meta=node('div');
    const title=partial(j)?formatName(j)+' ZIP, some files missing':j.ready?formatName(j)+' ZIP':
      formatName(j)+' · '+(j.status==='failed'?'Export failed':j.status==='cancelled'?'Cancelled':j.status==='paused'?'Paused':'In progress');
    const date=new Date(j.created_at*1000).toLocaleString(undefined,{month:'short',day:'numeric',hour:'numeric',minute:'2-digit'});
    meta.append(node('strong',title,(partial(j)||j.status==='failed')?'sm-attention':''),
      node('small',date+' · '+plural(j.pages_done,'page')+(j.zip_bytes?' · '+size(j.zip_bytes):'')));
    if(!terminal(j)){const s=meta.lastElementChild;s.dataset.live=j.id;s.dataset.when=date;s.textContent=date+' · '+j.pages_done+' of '+plural(j.pages_total,'page');}
    n.append(icon('zip'),meta);return n;
  }
  function recoveryButton(job,primary=false){
    const label=job.can_resume?'Resume':job.status==='failed'?'Retry unfinished':'Try missing files again';
    return action(label,async button=>{
      button.textContent=job.can_resume?'Resuming…':'Reusing saved files…';
      try{
        await start('jobs/'+job.id+(job.can_resume?'/resume':'/retry'),{});
        if(running())sheet.scrollIntoView({block:'start'});
      }finally{button.textContent=label;}
    },primary?'sm-button sm-primary':'sm-link');
  }
  async function openJob(job){
    if(starting||(running()&&job.id!==active.id))return;
    const latest=await api('jobs/'+job.id);
    if(starting||running()&&job.id!==active.id)return;
    $('library').close();failures=0;error('');render(latest);schedule();
  }
  function confirmDelete(j,row){
    const confirm=node('div','','sm-confirm'),actions=node('div','','sm-options');
    const restore=()=>{confirm.remove();row.querySelector('.sm-options').hidden=false;row.querySelector('.sm-danger')?.focus();};
    actions.append(action('Keep',restore),action('Delete export',async()=>{
      await api('jobs/'+j.id+'/delete',{});
      if(active?.id===j.id)newExport();
      await history();($('library').open?$('library').querySelector('button[data-close]'):$('title')).focus();
    },'sm-link sm-danger'));
    confirm.append(node('p','Delete this saved export? Your website will stay unchanged.'),actions);
    row.querySelector('.sm-options').hidden=true;row.append(confirm);actions.firstChild.focus();
  }
  // The list under the export is the whole history: download, look, delete.
  function drawRecent(){
    const recent=$('recent');
    recent.replaceChildren();
    const visible=jobs.filter(j=>j.id!==active?.id);
    if(active)visible.unshift(active);
    else {
      const pending=visible.findIndex(j=>!terminal(j)&&j.compatible!==false);
      if(pending>0)visible.unshift(...visible.splice(pending,1));
    }
    if(!visible.length)recent.append(node('p','No exports yet. Your ZIPs will appear here.','sm-log-empty'));
    $('all').hidden=visible.length<=8;
    for(const j of visible.slice(0,8)){
      const row=node('div','','sm-row'),buttons=node('div','','sm-options');
      if(active?.id===j.id&&running())buttons.append(node('span','In progress','sm-current-label'));
      else if(!terminal(j)&&background(j))buttons.append(node('span','Working in the background','sm-current-label'),action('View',async()=>{await openJob(j);sheet.scrollIntoView({block:'start'});}));
      else {
        if(j.ready)buttons.append(link(j,'Download'));
        if(!starting&&!running()&&(j.can_resume||j.can_retry))buttons.append(recoveryButton(j));
        if(!starting&&!running()&&active?.id!==j.id)buttons.append(action(!terminal(j)?'Resume':partial(j)?'Review':'View',async()=>{
          await openJob(j);
          $('title').focus();sheet.scrollIntoView({block:'start'});
        }));
        if(terminal(j))buttons.append(trash(j,row));
      }
      row.append(fileLabel(j),buttons);recent.append(row);
    }
  }
  function trash(j,row){
    const remove=action('',()=>confirmDelete(j,row),'sm-icon-btn sm-danger','trash');
    remove.setAttribute('aria-label','Delete export from '+new Date(j.created_at*1000).toLocaleString());remove.title='Delete';return remove;
  }
  function drawHistory(){
    const list=$('history');list.replaceChildren();
    if(!jobs.length)list.append(node('p','No exports yet','sm-empty'));
    drawRecent();
    for(const j of jobs){
      const row=node('div','','sm-row'),buttons=node('div','','sm-options');
      if(j.ready)buttons.append(link(j,'Download'));
      if(!starting&&!running()&&(j.can_resume||j.can_retry))buttons.append(recoveryButton(j));
      if(!starting&&(!running()||active.id===j.id))buttons.append(action(terminal(j)?'View':'Resume',()=>openJob(j)));
      if(terminal(j)){
        buttons.append(trash(j,row));
      }
      row.append(fileLabel(j),buttons);list.append(row);
    }
  }
  async function history(resume=false){
    const turn=++listVersion;
    let data;
    try{data=await api('jobs');}catch(e){
      if(turn===listVersion)$('recent').replaceChildren(node('p','Could not load exports.','sm-log-empty'),action('Try again',()=>history()));
      throw e;
    }
    if(turn!==listVersion)return;
    jobs=data.jobs||[];drawHistory();if(review)updateIdle();
    const pending=jobs.find(j=>!terminal(j)&&j.compatible!==false);
    if(resume&&pending&&!active&&!starting){render(pending);schedule();}
  }
  $('all').onclick=()=>$('history-open').click();
  $('history-open').onclick=()=>{
    drawHistory();dialog('library');
    history().catch(e=>alertIn($('history-error'),e.message));
  };
  function schedule(){
    clearTimeout(timer);
    if(!running()||working||cancelling||active.waiting_other||failures>=3)return;
    timer=setTimeout(tick,failures?1800*failures:active.browser_request?8:background(active)?(document.hidden?6000:1500):waiting(active)?700:55);
  }
  // Give the server a moment to begin on its own before this tab does the work.
  const waiting=j=>j.beat===null&&!j.needs_tab&&!j.browser_request&&Date.now()-begun<6000;
  const cancel=()=>stopJob(false);
  async function stopJob(pause){
    if(cancelling||!running())return;
    clearTimeout(timer);cancelling=true;const job=active;
    // Invalidate any pending fetch before asking the worker to stop.
    active={...job,browser_request:null};reading?.abort();
    try{
      const row=$('job-actions');delete row.dataset.running;
      row.replaceChildren(node('span','Saving progress…','sm-hint'));
      let stopped=await api('jobs/'+job.id+(pause?'/pause':'/cancel'),{});begun=0;
      // An in-flight worker may hold the lock. Do not start another capture while it checkpoints.
      for(let i=0;i<40&&!terminal(stopped);i++){
        await new Promise(resolve=>setTimeout(resolve,500));
        stopped=await api('jobs/'+job.id+'/tick',{});
      }
      if(!terminal(stopped))throw Error('WordPress is still finishing the current file. Check the saved progress again.');
      error('');failures=0;render(stopped);await history();
    }catch(e){
      failures=3;problem(e.message,()=>resume(job.id));
      $('job-actions').replaceChildren(action('Check progress',()=>resume(job.id),'sm-button'));
    }
    finally{cancelling=false;schedule();}
  }
  async function resume(id){
    if(cancelling||starting)return;
    error('');failures=0;
    try{
      const j=await api('jobs/'+id);render(j);if(terminal(j))await history();
    }catch(e){failures=3;problem(e.message,()=>resume(id));}
    finally{schedule();}
  }
  async function tick(){
    if(working||cancelling||!running())return;
    const job=active;working=true;
    try{
      const next=job.browser_request&&!failures?await assist(job):failures||background(job)||waiting(job)?await api('jobs/'+job.id+'?watch=1'):await api('jobs/'+job.id+'/tick',{});
      if(active!==job||!next||cancelling)return;
      failures=0;error('');render(next);
      if(terminal(next))history().catch(e=>error(e.message));
    }catch(e){
      if(active!==job||cancelling)return;
      failures=[401,403,413,429].includes(e.status)?3:failures+1;
      if(failures<3)error('Connection interrupted. Checking your saved progress…');
      else{
        display('paused','Export interrupted','Your progress is saved. Resume when the connection is available.');
        problem(e.message,()=>resume(job.id));
        const row=$('job-actions');delete row.dataset.running;
        row.replaceChildren(action('Resume',()=>resume(job.id),'sm-button sm-primary'),action('Cancel export',cancel,'sm-link sm-danger'));
      }
    }finally{working=false;schedule();}
  }
  async function start(path='jobs',data=config){
    if(starting||running())return;
    error('');failures=0;starting=true;updateIdle();$('history-open').disabled=true;
    try{
      const next=await api(path,data);begun=Date.now();
      $('repair').close();$('library').close();
      render(next);$('title').focus({preventScroll:true});
      history().catch(e=>error(e.message));
    }catch(e){
      if(e.status===409){
        $('repair').close();starting=false;await history(false);
        if($('library').open)alertIn($('history-error'),e.message);else error(e.message);
      }
      else if($('library').open)alertIn($('history-error'),e.message);
      else if($('repair').open)alertIn($('repair-error'),e.message);
      else{
        error(e.message);
        // A lost reply may still have started a real export.
        if(!e.status||e.status>=500){starting=false;await history(!review).catch(()=>{});}
      }
    }finally{starting=false;$('history-open').disabled=false;updateIdle();drawRecent();schedule();}
  }
  $('start').onclick=()=>start().catch(tell);

  async function initialize(){
    error('');
    try{
      const checks=api('diagnostics').then(d=>{
        diagnostics=d;
        if(!d.browser){mode.disabled=true;config.capture='server';mode.value='server';}
        $('checks').textContent='';
        if(!d.dom||!d.zip||!d.private_workspace)throw new Error('Enable PHP DOM, ZIP and a private export folder before starting.');
      });
      await Promise.all([discover(),checks,history(!review)]);
    }catch(e){problem(e.message,initialize);}
    finally{updateIdle();}
  }
  config=readForm();
  if(dashboard){
    // No discovery or server probe on the dashboard. Scan only when needed.
    history().catch(()=>{ /* History can be retried without blocking the tools. */ });
  }else initialize();
})();
