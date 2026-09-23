import dns from 'node:dns/promises';
import http from 'node:http';
import https from 'node:https';
import ipaddr from 'ipaddr.js';
export const unsafeRoute = /(?:^|\/)(?:wp-admin|wp-login\.php|admin|login|logout|signout|checkout|cart|account|delete|remove|unsubscribe)(?:[/.?]|$)|[?&](?:add-to-cart|action|delete|logout)=/i;
export const tracking = /(?:google-analytics\.com|googletagmanager\.com|doubleclick\.net|facebook\.net|hotjar\.com|clarity\.ms|segment\.(?:com|io))/i;
export function publicIP(ip) {
  try { let a=ipaddr.parse(ip); if(a.kind()==='ipv6' && a.isIPv4MappedAddress()) a=a.toIPv4Address(); return a.range()==='unicast'; } catch { return false; }
}
export function normalize(raw,base) {
  const u=new URL(raw,base); if(!['http:','https:'].includes(u.protocol)||u.username||u.password) throw new Error('Only HTTP(S) URLs without credentials are supported.');
  u.hash=''; u.hostname=u.hostname.toLowerCase(); return u.href;
}
export function createPolicy(testOrigin) {
  // Test-only dependency injection. Never controlled by a capture request or environment variable.
  return async function validate(raw) {
    const u=new URL(normalize(raw));
    if(testOrigin && u.origin===testOrigin) return {url:u,address:'127.0.0.1',family:4};
    if(u.port && !['80','443'].includes(u.port)) throw new Error('Only public HTTP(S) ports 80 and 443 are allowed.');
    const host=u.hostname.replace(/^\[|\]$/g,'');
    if(host==='localhost'||/\.(?:localhost|local|internal|test|invalid)$/.test(host)) throw new Error('Private network target blocked.');
    const addresses=ipaddr.isValid(host)?[{address:host,family:ipaddr.parse(host).kind()==='ipv6'?6:4}]:await dns.lookup(host,{all:true});
    if(!addresses.length || addresses.some(a=>!publicIP(a.address))) throw new Error('Private or reserved network address blocked.');
    return {url:u,...addresses[0]};
  };
}
export const policy=createPolicy();
export async function safeFetch(raw,{validate=policy,maxBytes=10*1024*1024,timeout=15000,signal}={}) {
  let url=normalize(raw); const seen=new Set();
  for(let i=0;i<8;i++) {
    if(seen.has(url)) throw new Error('Redirect loop detected.'); seen.add(url);
    const resolved=await validate(url); const u=resolved.url;
    const response=await new Promise((resolve,reject)=>{
      const client=u.protocol==='https:'?https:http;
      const req=client.request(u,{method:'GET',agent:false,signal,headers:{'User-Agent':'AiZoneSiteMirror/1.0 (public frontend capture)','Accept':'*/*','Accept-Encoding':'identity'},lookup:(_h,options,cb)=>options.all?cb(null,[{address:resolved.address,family:resolved.family}]):cb(null,resolved.address,resolved.family)},res=>{
        const chunks=[];let total=0;
        if(Number(res.headers['content-length']||0)>maxBytes){res.destroy();reject(new Error('Resource exceeds the download size limit.'));return;}
        res.on('data',chunk=>{total+=chunk.length;if(total>maxBytes){res.destroy();reject(new Error('Resource exceeds the download size limit.'));}else chunks.push(chunk);});
        res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body:Buffer.concat(chunks),url:u.href}));res.on('error',reject);
      });req.setTimeout(timeout,()=>req.destroy(new Error('Request timed out.')));req.on('error',reject);req.end();
    });
    if([301,302,303,307,308].includes(response.status)&&response.headers.location){url=normalize(response.headers.location,url);continue;}
    return {...response,redirects:[...seen]};
  }throw new Error('Too many redirects.');
}
export function inScope(raw,root,settings) {
  try {const u=new URL(raw),r=new URL(root);if(u.origin!==r.origin && !(settings.subdomains&&u.protocol===r.protocol&&u.port===r.port&&u.hostname.endsWith('.'+r.hostname)))return false;
    if(unsafeRoute.test(u.pathname+u.search))return false;
    const match=p=>new RegExp('^'+p.split('*').map(x=>x.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).join('.*')).test(u.pathname);
    return (!settings.include?.length||settings.include.some(match))&&!settings.exclude?.some(match);
  }catch{return false;}
}
