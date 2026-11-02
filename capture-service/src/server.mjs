import http from 'node:http';import fs from 'node:fs/promises';import path from 'node:path';import {timingSafeEqual} from 'node:crypto';import mime from 'mime-types';
import {get,list,create,save,cancel,requeue,dataDir} from './store.mjs';import {normalize,policy,unsafeRoute} from './security.mjs';import {inside} from './paths.mjs';
const key=process.env.CAPTURE_API_KEY;if(!key||key.length<32||key.startsWith('replace-'))throw new Error('Set CAPTURE_API_KEY to a random secret of at least 32 characters.');
const readOnly=process.env.CAPTURE_READ_ONLY==='true';
const disablePreviewListener=process.env.DISABLE_PREVIEW_LISTENER==='true';
const previewOrigin=process.env.PREVIEW_ORIGIN||(disablePreviewListener?null:'http://localhost:4011');
function auth(req){const a=Buffer.from(req.headers.authorization||''),b=Buffer.from('Bearer '+key);return a.length===b.length&&timingSafeEqual(a,b);}
function present(p){const {lease,previewToken,...rest}=p;return {...rest,pages:p.pages.map(({text,...page})=>page),previewUrl:previewOrigin&&['ready','ready_with_warnings'].includes(p.status)?`${previewOrigin}/p/${p.id}/${previewToken}/index.html`:null};}
function json(res,status,data){res.writeHead(status,{'Content-Type':'application/json','Cache-Control':'no-store','X-Content-Type-Options':'nosniff'});res.end(JSON.stringify(data));}
async function body(req){let s='';for await(const b of req){s+=b;if(s.length>65536)throw new Error('Request too large.');}return JSON.parse(s||'{}');}
const clamp=(x,d,min,max)=>Math.max(min,Math.min(max,Number.isFinite(Number(x))?Math.floor(Number(x)):d));
export function settings(x={}){const vp=(x.viewports||['desktop','mobile']).filter(v=>['desktop','tablet','mobile'].includes(v));if(!vp.length)throw new Error('Select at least one viewport.');return {mode:x.mode==='single'?'single':'multi',maxPages:x.mode==='single'?1:clamp(x.maxPages,20,1,100),depth:clamp(x.depth,2,0,5),include:Array.isArray(x.include)?x.include.slice(0,20).map(x=>String(x).slice(0,200)):[],exclude:Array.isArray(x.exclude)?x.exclude.slice(0,20).map(x=>String(x).slice(0,200)):[],subdomains:!!x.subdomains,viewports:[...new Set(vp)],dimensions:Object.fromEntries(vp.map(v=>[v,{width:clamp(x.dimensions?.[v]?.width,{desktop:1440,tablet:768,mobile:390}[v],320,1920),height:clamp(x.dimensions?.[v]?.height,{desktop:900,tablet:1024,mobile:844}[v],480,1200)}])),delayMs:clamp(x.delayMs,750,200,5000),maxMinutes:clamp(x.maxMinutes,15,1,30),maxBytes:clamp(x.maxMB,100,10,200)*1024*1024,scripts:x.scripts==='preserve'?'preserve':'safe'};}
const api=http.createServer(async(req,res)=>{try{
 if(!auth(req))return json(res,401,{error:'Invalid capture service credentials.'});
 const u=new URL(req.url,'http://api');const parts=u.pathname.split('/').filter(Boolean);
 if(parts[0]!=='api')return json(res,404,{error:'Not found'});
 if(parts[1]==='health'){let stamp=0;try{stamp=Number(await fs.readFile(path.join(dataDir,'worker-heartbeat'),'utf8'));}catch{}return json(res,200,{connected:true,workerOnline:!readOnly&&Date.now()-stamp<30000,captureEnabled:!readOnly,version:'1.0.0',previewOrigin});}
 if(parts[1]!=='projects')return json(res,404,{error:'Not found'});
 if(readOnly&&req.method!=='GET')return json(res,503,{error:'Capture writes are disabled until durable storage and a shared worker are configured.'});
 if(!parts[2]){
  if(req.method==='GET')return json(res,200,{projects:list().map(present)});
  if(req.method==='POST'){if(list().filter(p=>['queued','running'].includes(p.status)).length>=5)return json(res,429,{error:'Five captures are already queued. Please wait for one to finish.'});const b=await body(req);if(!b.permission)throw new Error('Confirm permission to copy this website.');const url=normalize(b.url);await policy(url);if(unsafeRoute.test(new URL(url).pathname+new URL(url).search))throw new Error('This route is excluded from capture.');const p=create({name:String(b.name||new URL(url).hostname).slice(0,100),url,settings:settings(b.settings),quick:!!b.quick});return json(res,201,present(p));}
 }
 const p=get(parts[2]);if(!p)return json(res,404,{error:'Project not found.'});
 if(!parts[3]&&req.method==='GET')return json(res,200,present(p));
 if(parts[3]==='file'&&req.method==='GET'){
  const file=u.searchParams.get('name')||'frontend.zip';const isPng=/^[a-f0-9]{16}-(desktop|tablet|mobile)(-state-\d+)?-(source|export|diff)\.png$/.test(file);
  if(!isPng&&!['frontend.zip','capture-report.json','capture-manifest.json','verification-results.json','README.md'].includes(file))return json(res,400,{error:'Invalid artifact.'});
  const f=path.join(dataDir,p.id,isPng?'screenshots':file==='frontend.zip'?'':'export',file);const stat=await fs.stat(f);res.writeHead(200,{'Content-Type':isPng?'image/png':file.endsWith('.json')?'application/json':file.endsWith('.zip')?'application/zip':'text/plain','Content-Length':stat.size,'Content-Disposition':`${isPng?'inline':'attachment'}; filename="${file}"`,'X-Content-Type-Options':'nosniff','Cache-Control':'private, no-store'});const {createReadStream}=await import('node:fs');return createReadStream(f).pipe(res);
 }
 if(req.method!=='POST')return json(res,405,{error:'Method not allowed'});
 if(parts[3]==='cancel')return json(res,200,present(cancel(p.id)));
 if(parts[3]==='capture'){if(p.status!=='review')return json(res,409,{error:'Page selection is only available after discovery.'});const b=await body(req);const ids=new Set(b.pages||[]);p.pages.forEach(page=>page.selected=ids.has(page.url)&&page.status!=='excluded');if(!p.pages.some(x=>x.selected))throw new Error('Select at least one eligible page.');save(p);return json(res,200,present(requeue(p.id,'capture')));}
 if(parts[3]==='retry'){if(!['failed','cancelled','ready_with_warnings'].includes(p.status))return json(res,409,{error:'This job cannot be retried in its current state.'});p.issues=[];p.assets=p.assets.filter(a=>a.status==='downloaded');p.attempt++;for(const page of p.pages)if(page.status==='failed'){page.scanned=false;page.status='discovered';}save(p);return json(res,200,present(requeue(p.id,p.task)));}
 return json(res,404,{error:'Unknown action'});
 }catch(e){json(res,e.code==='ENOENT'?404:400,{error:e.code==='ENOENT'?'Artifact is not ready yet.':e.message});}});
api.listen(Number(process.env.PORT||4010),process.env.API_BIND||'127.0.0.1',()=>console.log('SiteMirror API ready'));
const preview=http.createServer(async(req,res)=>{try{
 if(req.method!=='GET'&&req.method!=='HEAD'){res.writeHead(405);return res.end();}const u=new URL(req.url,'http://preview'),parts=u.pathname.split('/');const p=get(parts[2]);if(parts[1]!=='p'||!p||parts[3]!==p.previewToken||!['ready','ready_with_warnings'].includes(p.status))throw new Error();
 const root=path.join(dataDir,p.id,'export');let file=inside(root,decodeURIComponent(parts.slice(4).join('/')));if((await fs.stat(file)).isDirectory())file=path.join(file,'index.html');
 res.setHeader('Content-Type',mime.lookup(file)||'application/octet-stream');res.setHeader('X-Content-Type-Options','nosniff');res.setHeader('Referrer-Policy','no-referrer');res.setHeader('Access-Control-Allow-Origin','*');res.setHeader('Cache-Control','no-store');
 res.setHeader('Content-Security-Policy',"sandbox allow-scripts; default-src 'self' data: blob:; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'none'; frame-src 'none'; object-src 'none'; form-action 'none'; base-uri 'none'");
 res.end(req.method==='HEAD'?undefined:await fs.readFile(file));
 }catch{res.writeHead(404);res.end('Preview not available.');}});if(!disablePreviewListener)preview.listen(Number(process.env.PREVIEW_PORT||4011),process.env.API_BIND||'127.0.0.1',()=>console.log('Isolated preview ready'));
