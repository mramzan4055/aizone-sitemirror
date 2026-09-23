import {load} from 'cheerio';import postcss from 'postcss';import valueParser from 'postcss-value-parser';import parseSrcset from 'parse-srcset';import mime from 'mime-types';import fs from 'node:fs/promises';import path from 'node:path';
import {normalize,tracking,safeFetch} from './security.mjs';import {hash,relative} from './paths.mjs';
export class Assets {
 constructor(job,dir,validate,issue,check){Object.assign(this,{job,dir,validate,issue,check});this.map=new Map(job.assets.map(a=>[a.url,a]));this.bytes=job.assets.reduce((n,a)=>n+(a.size||0),0);this.processing=new Set();}
 async remember(url,res){
  if(this.map.get(url)?.status==='downloaded')return this.map.get(url);
  if(this.map.size>=2000)throw new Error('Asset count limit reached.');
  if(res.status<200||res.status>=300)throw new Error(`HTTP ${res.status}`);
  const type=String(res.headers['content-type']||'application/octet-stream').split(';')[0];
  if(type.includes('text/html'))return null;
  this.bytes+=res.body.length;if(this.bytes>this.job.settings.maxBytes)throw new Error('Total asset size limit reached.');
  const ext=String(mime.extension(type)||'bin').replace(/[^a-z0-9]/g,'');
  const folder=type.includes('css')?'css':/javascript/.test(type)?'js':type.startsWith('image')?'images':/font|woff/.test(type)?'fonts':'media';
  const asset={url,finalUrl:res.url,path:`assets/${folder}/${hash(url)}.${ext}`,type,size:res.body.length,status:'downloaded'};
  await fs.mkdir(path.join(this.dir,'raw-assets'),{recursive:true});await fs.writeFile(path.join(this.dir,'raw-assets',hash(url)),res.body);this.map.set(url,asset);this.job.assets=[...this.map.values()];return asset;
 }
 async fetch(url){this.check();if(this.map.get(url)?.status==='downloaded')return this.map.get(url);try{if(tracking.test(url))throw new Error('Tracking resource excluded.');const r=await safeFetch(url,{validate:this.validate,maxBytes:10*1024*1024});return await this.remember(url,r);}catch(e){const a={url,path:null,size:0,status:'failed',error:e.message};this.map.set(url,a);this.job.assets=[...this.map.values()];this.issue('asset',e.message,url);return a;}}
 async ref(raw,base,from){if(!raw||/^(data:|blob:|#)/i.test(raw))return raw;let url;try{url=normalize(raw,base);}catch{return raw;}const a=await this.fetch(url);if(a?.path){await this.write(a);return relative(from,a.path)+new URL(raw,base).hash;}return new URL(raw,base).href;}
 async css(text,base,from){
  let root;try{root=postcss.parse(text);}catch(e){this.issue('css','Stylesheet could not be parsed; references require review.',base);return text;}
  const work=[];root.walkDecls(d=>work.push({node:d,field:'value'}));root.walkAtRules('import',n=>work.push({node:n,field:'params',isImport:true}));
  for(const item of work){const ast=valueParser(item.node[item.field]);const targets=[];ast.walk(n=>{if(n.type==='function'&&n.value.toLowerCase()==='url'&&n.nodes[0]){targets.push(n.nodes[0]);return false;}});if(item.isImport&&ast.nodes[0]?.type==='string')targets.push(ast.nodes[0]);for(const n of targets)n.value=await this.ref(n.value,base,from);item.node[item.field]=ast.toString();}return root.toString();
 }
 async write(a){if(!a.path||this.processing.has(a.url))return;this.processing.add(a.url);const out=path.join(this.dir,'export',a.path);await fs.mkdir(path.dirname(out),{recursive:true});let data=await fs.readFile(path.join(this.dir,'raw-assets',hash(a.url)));if(a.type==='text/css')data=Buffer.from(await this.css(data.toString(),a.finalUrl,a.path));await fs.writeFile(out,data);}
 async html(raw,page){
  const $=load(raw);const base=$('base[href]').attr('href')?new URL($('base[href]').attr('href'),page.finalUrl).href:page.finalUrl;const from=page.path;
  $('base,meta[http-equiv="refresh"],meta[http-equiv="Content-Security-Policy"],link[rel="manifest"],link[rel="preconnect"],link[rel="dns-prefetch"]').remove();
  $('iframe,object,embed').each((_,el)=>{this.issue('remote','Embedded content is disabled; it may require a remote service.',$(el).attr('src')||page.url);$(el).remove();});
  const scripts=$('script').toArray();let executable=0;
  for(const el of scripts){const s=$(el);if(s.attr('type')==='application/ld+json'){this.issue('seo','Review source structured data before publishing the export.',page.url);continue;}executable++;
   if(s.attr('src')){const dest=await this.ref(s.attr('src'),base,from);if(this.job.settings.scripts==='preserve'&&!tracking.test(s.attr('src'))){s.attr('src',dest).removeAttr('integrity crossorigin');continue;}}
   s.remove();
  }
  if(executable)this.issue('script',this.job.settings.scripts==='preserve'?'Public external scripts retained. Inline bootstrap and module dependencies may require reconstruction.':'Original executable scripts removed from the snapshot; downloaded scripts remain available for manual review.',page.url);
  $('*').each((_,el)=>{const n=$(el);for(const attr of Object.keys(el.attribs||{})){if(/^on/i.test(attr)||['nonce','integrity','crossorigin'].includes(attr))n.removeAttr(attr);}if(n.attr('href')?.toLowerCase().startsWith('javascript:'))n.attr('href','#').attr('data-sitemirror-blocked','true');});
  for(const el of $('link[href]').toArray()){const n=$(el);if(/stylesheet|icon/i.test(n.attr('rel')||''))n.attr('href',await this.ref(n.attr('href'),base,from));else if(n.attr('rel')==='canonical'){this.issue('seo','Canonical URL still points to the source; review before migration.',page.url);}}
  for(const el of $('img,source,video,audio,input[type="image"],image').toArray()){
   const n=$(el);for(const attr of ['src','poster','data-src','data-lazy-src','href','xlink:href'])if(n.attr(attr)){const value=await this.ref(n.attr(attr),base,from);n.attr(attr,value);if(['data-src','data-lazy-src'].includes(attr)&&el.tagName==='img')n.attr('src',value);}
   for(const attr of ['srcset','data-srcset'])if(n.attr(attr)){const values=[];for(const s of parseSrcset(n.attr(attr))){const value=await this.ref(s.url,base,from);values.push(value+(s.w?` ${s.w}w`:s.d?` ${s.d}x`:''));}n.attr(attr,values.join(', '));if(attr==='data-srcset')n.attr('srcset',values.join(', '));}
   n.removeAttr('loading');
  }
  for(const el of $('style').toArray())$(el).text(await this.css($(el).html()||'',base,from));
  for(const el of $('[style]').toArray()){const val=await this.css(`x{${$(el).attr('style')}}`,base,from);$(el).attr('style',val.slice(val.indexOf('{')+1,val.lastIndexOf('}')));}
  $('a[href]').each((_,el)=>{const n=$(el),raw=n.attr('href');if(!raw||/^(#|mailto:|tel:)/.test(raw))return;try{const url=normalize(raw,base);const dest=this.job.pages.find(p=>p.status==='captured'&&(p.url===url||p.finalUrl===url));if(dest)n.attr('href',relative(from,dest.path)+new URL(raw,base).hash);else{n.attr('href',new URL(raw,base).href).attr('rel','noopener noreferrer');this.issue('link','Destination was not captured; link remains external.',url);}}catch{n.attr('href','#');}});
  $('form').each((_,el)=>{const n=$(el);this.issue('form','Form needs a backend. Submissions are disabled in the export and preview.',page.url);n.removeAttr('action method target');n.attr('data-sitemirror-form','blocked');n.find('button,input').each((_,b)=>{if(($(b).attr('type')||'submit')==='submit')$(b).attr('type','button').attr('data-sitemirror-blocked','true').attr('title','Backend connection required');});});
  const csp="default-src 'self' data: blob:; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'none'; form-action 'none'; frame-src 'none'; object-src 'none'; base-uri 'none'";
  $('head').prepend($('<meta>').attr('http-equiv','Content-Security-Policy').attr('content',csp));
  if(this.job.settings.scripts==='safe')$('body').append($('<script>').attr('src',relative(from,'assets/js/sitemirror-runtime.js')));
  return $.html();
 }
}
