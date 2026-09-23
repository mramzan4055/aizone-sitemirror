import {chromium} from 'playwright';import {load} from 'cheerio';import robotsParser from 'robots-parser';import fs from 'node:fs/promises';import path from 'node:path';import http from 'node:http';import JSZip from 'jszip';import {PNG} from 'pngjs';import pixelmatch from 'pixelmatch';import mime from 'mime-types';
import {safeFetch,normalize,policy,inScope,unsafeRoute,tracking} from './security.mjs';import {Assets} from './assets.mjs';import {outputPath,hash,inside} from './paths.mjs';
export const viewports={desktop:{width:1440,height:900},tablet:{width:768,height:1024},mobile:{width:390,height:844}};
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
async function launchBrowser() {
  let executablePath = process.env.CHROMIUM_EXECUTABLE_PATH || undefined;
  let extraArgs = [];
  if (process.platform === 'linux') {
    try {
      const sparticuzModule = await import('@sparticuz/chromium');
      const sparticuz = sparticuzModule.default || sparticuzModule;
      const customTmp = path.join(process.env.HOME || '/tmp', 'tmp');
      await fs.mkdir(customTmp, { recursive: true }).catch(() => {});
      process.env.TMPDIR = customTmp;
      process.env.TEMP = customTmp;
      process.env.TMP = customTmp;
      executablePath = await sparticuz.executablePath();
      await fs.chmod(executablePath, 0o755).catch(() => {});
      extraArgs = [
        '--no-sandbox',
        '--disable-setuid-sandbox',
        '--single-process',
        '--no-zygote',
        '--disable-gpu',
        '--disable-dev-shm-usage',
        '--disable-software-rasterizer',
        '--no-first-run',
        '--mute-audio',
        '--disable-background-networking',
        '--disable-features=AudioServiceOutOfProcess,IsolateOrigins,site-per-process'
      ];
    } catch {}
  }
  return await chromium.launch({
    headless: true,
    executablePath,
    chromiumSandbox: process.env.CHROMIUM_SANDBOX !== 'false' && extraArgs.length === 0,
    env: { PATH: process.env.PATH, HOME: process.env.HOME, TMPDIR: process.env.TMPDIR },
    args: [
      '--disable-dev-shm-usage',
      '--disable-background-networking',
      '--disable-quic',
      '--force-webrtc-ip-handling-policy=disable_non_proxied_udp',
      ...extraArgs
    ]
  });
}
export async function runJob(job,{dir,checkpoint=()=>{},isCancelled=()=>false,validate=policy}={}){
 const deadline=Date.now()+job.settings.maxMinutes*60000;let browser;let deadlineTimer;const issue=(type,message,url)=>{if(job.issues.length<2000&&!job.issues.some(i=>i.type===type&&i.message===message&&i.url===url))job.issues.push({type,message:String(message).slice(0,500),url});};
 const check=()=>{if(isCancelled())throw new Error('Job cancelled.');if(Date.now()>deadline)throw new Error('Job runtime limit reached; retry resumes from checkpoints.');};
 const update=async(stage,activity)=>{check();job.stage=stage;job.activity=activity;await checkpoint(job);};
 await fs.mkdir(path.join(dir,'export'),{recursive:true});await fs.mkdir(path.join(dir,'screenshots'),{recursive:true});await fs.mkdir(path.join(dir,'pages'),{recursive:true});
 let requestCount=0,networkBytes=0,activeRequests=0;const requestWaiters=[];
 async function limitedFetch(url){if(activeRequests>=4)await new Promise(resolve=>requestWaiters.push(resolve));activeRequests++;try{return await fetchResource(url);}finally{activeRequests--;requestWaiters.shift()?.();}}
 const assets=new Assets(job,dir,validate,issue,check);const robots=new Map();
 async function allowed(url){const u=new URL(url);if(!robots.has(u.origin)){try{const res=await safeFetch(u.origin+'/robots.txt',{validate,maxBytes:512000});if(res.status===401||res.status===403||res.status>=500)throw new Error('robots.txt unavailable or access denied');robots.set(u.origin,robotsParser(u.origin+'/robots.txt',res.status===200?res.body.toString():''));}catch(e){issue('restriction',e.message,url);robots.set(u.origin,null);}}const rules=robots.get(u.origin);return rules!==null&&rules.isAllowed(url,'AiZoneSiteMirror')!==false;}
 async function fetchResource(url){check();if(++requestCount>6000)throw new Error('Network request limit reached.');if(tracking.test(url)||unsafeRoute.test(new URL(url).pathname+new URL(url).search))throw new Error('Tracking or unsafe action URL blocked.');const result=await safeFetch(url,{validate,maxBytes:10*1024*1024});networkBytes+=result.body.length;if(networkBytes>job.settings.maxBytes*4)throw new Error('Network transfer budget reached.');return result;}
 const contexts=new Map(),validationContexts=new Map();
 async function ensureBrowser(){if(!browser||!browser.isConnected()){browser=await launchBrowser();contexts.clear();validationContexts.clear();}return browser;}
 async function context(vp){
  await ensureBrowser();
  const key=`${vp.width}x${vp.height}`;
  let ctx=contexts.get(key);
  if(!ctx){
   ctx=await browser.newContext({viewport:vp,deviceScaleFactor:1,serviceWorkers:'block',acceptDownloads:false,userAgent:'Mozilla/5.0 AiZoneSiteMirror/1.0'});
   ctx.setDefaultTimeout(15000);await ctx.routeWebSocket('**/*',ws=>ws.close());
   await ctx.route('**/*',async route=>{try{check();const r=route.request();if(r.method()!=='GET')throw new Error('Non-GET request blocked.');if(!/^https?:/.test(r.url()))return route.abort();if(r.isNavigationRequest()&&(!inScope(r.url(),job.url,job.settings)||!await allowed(r.url())))throw new Error('Navigation outside allowed scope blocked.');const response=await limitedFetch(r.url());if(!r.isNavigationRequest())try{await assets.remember(r.url(),response);}catch(e){issue('asset',e.message,r.url());}
    if(response.url!==r.url()){await route.fulfill({status:302,headers:{location:response.url},body:''});return;}
    const headers={...response.headers};for(const key of ['content-encoding','transfer-encoding','content-length','set-cookie','content-security-policy','content-security-policy-report-only','x-frame-options'])delete headers[key];headers['access-control-allow-origin']='*';
    await route.fulfill({status:response.status,headers,body:response.body});
   }catch(e){issue('request',e.message,route.request().url());await route.abort().catch(()=>{});}});
   ctx.on('page',p=>{if(ctx.pages().length>1)p.close().catch(()=>{});});
   contexts.set(key,ctx);
  }
  return ctx;
 }
 async function ready(p){await p.evaluate(async()=>{await Promise.race([document.fonts.ready,new Promise(r=>setTimeout(r,2500))]);});for(let i=0;i<12;i++){check();const more=await p.evaluate(()=>{window.scrollBy(0,window.innerHeight*.8);return window.scrollY+innerHeight<document.documentElement.scrollHeight;});await sleep(120);if(!more)break;}await p.evaluate(()=>scrollTo(0,0));await sleep(250);await p.addStyleTag({content:'*,*::before,*::after{animation-delay:0s!important;animation-duration:0s!important;transition:none!important;caret-color:transparent!important}'});}
 async function screenshot(p,name){await p.screenshot({path:path.join(dir,'screenshots',name),animations:'disabled',timeout:15000});}
 try{
  browser=await launchBrowser();
  deadlineTimer=setTimeout(()=>browser?.close().catch(()=>{}),Math.max(1,deadline-Date.now()));
  if(job.task==='discover'){
   await update('discovering','Discovering pages and checking crawl scope');
   const queue=job.pages.length?job.pages:[{url:job.url,depth:0,source:'Starting URL',selected:true,status:'discovered'}];job.pages=queue;
   // Sitemap fetch is bounded and honours the same URL scope and request policy.
   if(job.settings.mode==='multi'&&queue.length===1){const root=new URL(job.url);await allowed(job.url);const sitemapQueue=[root.origin+'/sitemap.xml',...(robots.get(root.origin)?.getSitemaps()||[])].slice(0,4);const visited=new Set();while(sitemapQueue.length&&visited.size<4&&queue.length<job.settings.maxPages){const url=sitemapQueue.shift();if(visited.has(url)||!inScope(url,job.url,{...job.settings,include:[]}))continue;visited.add(url);try{const r=await safeFetch(url,{validate,maxBytes:1000000});if(r.status!==200)continue;const $=load(r.body.toString(),{xml:true});for(const el of $('loc').toArray()){const loc=normalize($(el).text(),url);if($('sitemapindex').length){if(sitemapQueue.length<4)sitemapQueue.push(loc);}else if(inScope(loc,job.url,job.settings)&&!queue.some(p=>p.url===loc)&&queue.length<job.settings.maxPages)queue.push({url:loc,depth:1,source:'Sitemap',selected:true,status:'discovered'});}}catch(e){issue('discovery',e.message,url);}}}
   for(let i=0;i<queue.length;i++){check();const item=queue[i];if(item.scanned)continue;if(!await allowed(item.url)){item.status='excluded';item.selected=false;item.error='Blocked by robots.txt or unavailable crawl rules';item.scanned=true;continue;}
    await update('discovering',`Reading ${i+1} of ${queue.length}: ${new URL(item.url).pathname}`);const ctx=await context(viewports.desktop);const p=await ctx.newPage();try{const res=await p.goto(item.url,{waitUntil:'domcontentloaded',timeout:20000});await sleep(350);item.title=await p.title();item.httpStatus=res?.status();if(item.httpStatus>=400)throw new Error(`HTTP ${item.httpStatus}`);item.scanned=true;
      if(job.settings.mode==='multi'&&item.depth<job.settings.depth){const links=await p.locator('a[href]').evaluateAll(a=>a.map(x=>x.href));for(const raw of links){let url;try{url=normalize(raw);}catch{continue;}if(inScope(url,job.url,job.settings)&&!queue.some(q=>q.url===url)){if(queue.length>=job.settings.maxPages){job.discoveryLimited=true;break;}queue.push({url,depth:item.depth+1,source:'Page link',selected:true,status:'discovered'});}}}
    }catch(e){item.status='failed';item.error=e.message;item.scanned=true;issue('page',e.message,item.url);}finally{await p.close().catch(()=>{});}await checkpoint(job);await sleep(job.settings.delayMs);
   }
   job.discoveryNote=`Found ${queue.length} candidate pages within configured depth, scope and page limits. This is not proof of complete site coverage.`;
   if(!job.quick){job.status='review';await update('review','Review the discovered pages before capture');return job;}job.task='capture';
  }
  for(const page of job.pages.filter(p=>p.selected&&p.status!=='excluded')){
   check();if(page.status==='captured')continue;
   if(!await allowed(page.url)){page.status='failed';page.error='Blocked by crawl restrictions';continue;}
   page.path=outputPath(page.url,job.url);page.key=hash(page.url);page.states=[];
   for(let attempt=0;attempt<2;attempt++){
    try{for(const [index,v] of job.settings.viewports.entries()){
     await update('capturing',`Capturing ${new URL(page.url).pathname} · ${v}`);const ctx=await context(job.settings.dimensions?.[v]||viewports[v]);const p=await ctx.newPage();p.on('console',m=>{if(m.type()==='error')issue('console',m.text(),page.url);});p.on('pageerror',e=>issue('console',e.message,page.url));
     try{const res=await p.goto(page.url,{waitUntil:'domcontentloaded',timeout:25000});if((res?.status()||0)>=400)throw new Error(`HTTP ${res.status()}`);await ready(p);page.finalUrl=p.url();page.httpStatus=res?.status();page.title=await p.title();
      if(index===0){await fs.writeFile(path.join(dir,'pages',page.key+'.html'),await p.content());page.text=(await p.locator('body').innerText()).slice(0,100000);page.contentHash=hash(page.text);const same=job.pages.find(x=>x!==page&&x.contentHash===page.contentHash);if(same)issue('discovery','Repeated page text detected; query variants remain separate for review.',page.url);page.controls=await p.locator('[aria-controls],details,[data-sitemirror-slider]').count();}
      const name=`${page.key}-${v}-source.png`;await screenshot(p,name);
      // Safe semantic controls only; never follow links, submit forms, or click arbitrary text.
      const controls=p.locator('button[aria-expanded][aria-controls]:not([type="submit"]),details > summary,[role="tab"][aria-controls]:not(a)');
      for(let k=0;k<Math.min(await controls.count(),3);k++){const control=controls.nth(k);if(!await control.isVisible())continue;const aria=await control.getAttribute('aria-controls');const tag=await control.evaluate(e=>e.tagName);const selector=aria?`[aria-controls="${aria.replace(/[^a-zA-Z0-9_-]/g,'')}"]`:'details > summary';if(aria&&!/^[a-zA-Z0-9_-]+$/.test(aria))continue;
       try{await control.click({timeout:1500,noWaitAfter:true});await sleep(120);const state=`state-${k}`;await screenshot(p,`${page.key}-${v}-${state}-source.png`);page.states.push({viewport:v,state,selector,label:((await control.innerText())||tag).slice(0,60)});await p.reload({waitUntil:'domcontentloaded',timeout:20000});await ready(p);}catch(e){issue('interaction',`Could not capture ${selector}: ${e.message}`,page.url);}}
     }finally{await p.close().catch(()=>{});}}
     page.status='captured';page.error=undefined;await checkpoint(job);break;
    }catch(e){page.status='failed';page.error=e.message;if(attempt===1)issue('page',e.message,page.url);else await sleep(600);}
   }await sleep(job.settings.delayMs);
  }
  const captured=job.pages.filter(p=>p.status==='captured'&&p.selected);if(!captured.length)throw new Error('No pages could be captured. Review the issues and retry.');
  await update('downloading','Resolving stylesheet, image and font dependencies');
  for(const a of [...assets.map.values()])if(a.status==='downloaded')await assets.write(a);
  await update('rewriting','Rewriting page links and asset references');
  for(const page of captured){const html=await assets.html(await fs.readFile(path.join(dir,'pages',page.key+'.html'),'utf8'),page);const out=path.join(dir,'export',page.path);await fs.mkdir(path.dirname(out),{recursive:true});await fs.writeFile(out,html);}
  await fs.mkdir(path.join(dir,'export/assets/js'),{recursive:true});await fs.copyFile(new URL('./runtime.js',import.meta.url),path.join(dir,'export/assets/js/sitemirror-runtime.js'));
  if(!captured.some(p=>p.path==='index.html')){const $=load('<!doctype html><html><head><title>Captured pages</title></head><body><h1>Captured pages</h1><ul></ul></body></html>');for(const p of captured)$('ul').append($('<li>').append($('<a>').attr('href',p.path).text(p.title||p.url)));await fs.writeFile(path.join(dir,'export/index.html'),$.html());}
  await update('validating','Comparing source and exported pages');
  const server=http.createServer(async(req,res)=>{try{let f=inside(path.join(dir,'export'),decodeURIComponent(new URL(req.url,'http://local').pathname).slice(1));if((await fs.stat(f)).isDirectory())f=path.join(f,'index.html');res.setHeader('Content-Type',mime.lookup(f)||'application/octet-stream');res.setHeader('Access-Control-Allow-Origin','*');res.end(await fs.readFile(f));}catch{res.writeHead(404);res.end();}});await new Promise(r=>server.listen(0,'127.0.0.1',r));const localOrigin=`http://127.0.0.1:${server.address().port}`;job.comparisons=[];   try{for(const page of captured){for(const v of job.settings.viewports){check();const vp=job.settings.dimensions?.[v]||viewports[v];await ensureBrowser();const key=`${vp.width}x${vp.height}`;let ctx=validationContexts.get(key);if(!ctx){ctx=await browser.newContext({viewport:vp,deviceScaleFactor:1,serviceWorkers:'block'});ctx.setDefaultTimeout(15000);await ctx.routeWebSocket('**/*',ws=>ws.close());await ctx.route('**/*',r=>{if(new URL(r.request().url()).origin===localOrigin&&r.request().method()==='GET')return r.continue();issue('remote','Export attempted an external request.',r.request().url());return r.abort();});validationContexts.set(key,ctx);}const p=await ctx.newPage();const failures=[];p.on('pageerror',e=>failures.push(e.message));p.on('response',r=>{if(r.status()>=400)failures.push(`HTTP ${r.status()}: ${r.url().replace(localOrigin,'')}`);});
    try{await p.goto(localOrigin+'/'+page.path,{waitUntil:'domcontentloaded'});await ready(p);const text=await p.locator('body').innerText();const missingText=(page.text||'').split('\n').map(x=>x.trim()).filter(x=>x.length>20&&!text.includes(x)).slice(0,20);const overflow=await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1);if(overflow)issue('layout',`Horizontal overflow at ${v} width.`,page.url);if(missingText.length)issue('content',`${missingText.length} source text blocks differ at ${v}.`,page.url);
      async function compare(state='default'){const suffix=state==='default'?'':`-${state}`;const source=`${page.key}-${v}${suffix}-source.png`,exported=`${page.key}-${v}${suffix}-export.png`,diff=`${page.key}-${v}${suffix}-diff.png`;await screenshot(p,exported);const a=PNG.sync.read(await fs.readFile(path.join(dir,'screenshots',source))),b=PNG.sync.read(await fs.readFile(path.join(dir,'screenshots',exported)));const d=new PNG({width:a.width,height:a.height});const count=pixelmatch(a.data,b.data,d.data,a.width,a.height,{threshold:0.15});await fs.writeFile(path.join(dir,'screenshots',diff),PNG.sync.write(d));const difference=Math.round(count/(a.width*a.height)*10000)/100;job.comparisons.push({page:page.url,viewport:v,state,source,exported,diff,difference,overflow,missingText,consoleErrors:[...failures]});if(difference>5)issue('visual',`${difference}% pixels differ at ${v}, ${state}. Review the comparison.`,page.url);}
      await compare();for(const state of page.states.filter(s=>s.viewport===v)){try{await p.locator(state.selector).first().click({timeout:1500});await sleep(120);await compare(state.state);await p.reload({waitUntil:'domcontentloaded'});await ready(p);}catch(e){issue('interaction',`Export state failed: ${state.label}`,page.url);}}
      for(const error of failures)issue('verification',error,page.url);
      const links=await p.locator('a[href]').evaluateAll(a=>a.map(x=>x.href));for(const link of links){if(!link.startsWith(localOrigin))continue;const dest=decodeURIComponent(new URL(link).pathname).slice(1);try{await fs.access(inside(path.join(dir,'export'),dest));}catch{issue('link','Broken local link: '+dest,page.url);}}
    }finally{await p.close().catch(()=>{});}await checkpoint(job);}}}finally{await new Promise(r=>server.close(r));}
  await update('building','Writing reports and packaging the frontend project');
  issue('interaction','Local replacements support native details, ARIA-controlled toggles/tabs, and data-sitemirror-slider controls. Other sliders, galleries, sticky headers and modals require review.',job.url);
  const report={version:1,generatedAt:new Date().toISOString(),source:job.url,settings:job.settings,summary:{pages:captured.length,failedPages:job.pages.filter(p=>p.status==='failed').length,assets:job.assets.filter(a=>a.status==='downloaded').length,failedAssets:job.assets.filter(a=>a.status==='failed').length},discoveryNote:job.discoveryNote,issues:job.issues,comparisons:job.comparisons,verification:{browser:'Chromium',deviceScaleFactor:1,screenshotScope:'Viewport, not full page; scroll position 0,0',pixelThreshold:.15,animations:'Disabled after bounded page readiness',masks:[],note:'Pixel difference is diagnostic; it does not prove functional correctness. Time-dependent content is not masked.'}};
  const manifest={pages:job.pages.map(({text,...p})=>p),assets:job.assets};
  for(const [name,data]of Object.entries({'capture-report.json':report,'capture-manifest.json':manifest,'verification-results.json':report.verification}))await fs.writeFile(path.join(dir,'export',name),JSON.stringify(data,null,2));
  await fs.writeFile(path.join(dir,'export/README.md'),`# Captured frontend\n\nSource: ${job.url}\n\nServe this folder with \`python3 -m http.server 8080\` and open http://localhost:8080. Use local HTTP rather than double-clicking HTML.\n\nThis is a public frontend snapshot, not original backend or WordPress source. Forms, authentication, checkout and remote APIs need reconstruction. Outbound requests and form actions are blocked by the exported CSP. Review canonical URLs, structured data, source scripts, licenses and all issues before publishing.\n\nSafe mode replaces only documented semantic interactions. Preserved script mode still strips inline bootstrap code and can have hydration or module dependency failures. Screenshots compare viewport regions and supported states, not the entire site.\n`);
  const zip=new JSZip();async function add(folder,prefix=''){for(const entry of await fs.readdir(folder,{withFileTypes:true})){const name=prefix+entry.name;if(entry.isDirectory())await add(path.join(folder,entry.name),name+'/');else zip.file(name,await fs.readFile(path.join(folder,entry.name)));}}await add(path.join(dir,'export'));await new Promise((resolve,reject)=>{import('node:fs').then(({createWriteStream})=>zip.generateNodeStream({streamFiles:true,compression:'DEFLATE'}).pipe(createWriteStream(path.join(dir,'frontend.zip'))).on('finish',resolve).on('error',reject));});
  job.status=job.issues.length?'ready_with_warnings':'ready';job.stage=job.status;job.activity=`${captured.length} pages captured. Review warnings before using the export.`;job.finishedAt=Date.now();await checkpoint(job);return job;
 }finally{clearTimeout(deadlineTimer);for(const c of [...contexts.values(),...validationContexts.values()])await c.close().catch(()=>{});if(browser)await browser.close().catch(()=>{});}
}
