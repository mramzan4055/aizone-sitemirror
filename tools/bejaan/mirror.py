#!/usr/bin/env python3
"""Download public front-end of Bejaan Resorts for authorized local QA.

Outputs a static website with rewritten HTML/CSS/JS/assets, a crawl inventory,
plus a failure list. No WordPress admin/login actions or form submissions.
"""
from __future__ import annotations
import argparse
import concurrent.futures
import datetime as dt
import html
import io
import json
import os
import posixpath
import re
import shutil
import sys
import threading
import time
import urllib.parse as up
import xml.etree.ElementTree as ET
import zipfile
from collections import deque
from pathlib import Path

import requests
from bs4 import BeautifulSoup
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

START = 'https://bejaanresorts.com/'
HOST = 'bejaanresorts.com'
ALLOWED_CDN = {'fonts.googleapis.com','fonts.gstatic.com','cdnjs.cloudflare.com','cdn.jsdelivr.net','unpkg.com'}
SITEMAP_CANDIDATES = ['/sitemap_index.xml','/page-sitemap.xml','/post-sitemap.xml','/category-sitemap.xml','/sitemap.xml']
SKIP_EXT = {'.pdf','.zip','.rar','.7z','.doc','.docx','.xlsx','.mp4','.webm','.mov','.png','.jpg','.jpeg','.gif','.svg','.webp','.avif','.woff','.woff2','.ttf','.otf','.css','.js','.ico','.json','.xml','.txt','.webmanifest','.mp3','.wav'}
ASSET_EXT = SKIP_EXT - {'.json','.xml','.txt'}
BANNED_PREFIX = ('/wp-admin','/wp-login.php','/wp-json/','/xmlrpc.php','/wp-cron.php','/cgi-bin','/cart','/checkout','/my-account')
RE_ASSET_URL = re.compile(r'url\(\s*([\'\"]?)(.*?)\1\s*\)', re.I)
RE_CSS_IMPORT = re.compile(r'@import\s+(?:url\()?\s*([\'\"])(.*?)\1\s*\)?', re.I)
RE_DYNAMIC_CSS = re.compile(r'(?:https?:)?//[^\s\"\'<>)]*\.(?:woff2?|ttf|otf|png|webp|jpg|jpeg|svg|mp4)(?:\?[^\s\"\'<>)]*)?', re.I)

FALLBACK_URLS = [
 'https://bejaanresorts.com/', 'https://bejaanresorts.com/about/',
 'https://bejaanresorts.com/accommodation/','https://bejaanresorts.com/dining/',
 'https://bejaanresorts.com/contact/', 'https://bejaanresorts.com/corporate-events/',
 'https://bejaanresorts.com/wellness-leisure/','https://bejaanresorts.com/in-nature/',
 'https://bejaanresorts.com/festivals/','https://bejaanresorts.com/bejaan-shop/',
 'https://bejaanresorts.com/csr-initiatives/','https://bejaanresorts.com/news-media/',
 'https://bejaanresorts.com/business-and-events/','https://bejaanresorts.com/experiences/',
 'https://bejaanresorts.com/banquets/','https://bejaanresorts.com/blogs/',
 'https://bejaanresorts.com/sustainability-commitment/',
 'https://bejaanresorts.com/bejaan-resorts-and-south-air-strategic-partnership/',
 'https://bejaanresorts.com/category/blog/','https://bejaanresorts.com/hello-world/',
 'https://bejaanresorts.com/sections/','https://bejaanresorts.com/elementor-2462/',
 'https://bejaanresorts.com/metform-form/new-form-1761653816/'
]

class Mirror:
 def __init__(self,args):
  self.args=args; self.root=Path(args.output).resolve(); self.root.mkdir(parents=True,exist_ok=True)
  self.public=self.root/'site'; self.public.mkdir(parents=True,exist_ok=True)
  self.lock=threading.Lock(); self.page_urls=[];self.page_seen=set();self.asset_urls=set();self.asset_seen=set()
  self.assets=[];self.pages=[];self.failures=[];self.stats={'pages_captured':0,'assets_captured':0,'assets_bytes':0}
  self.session=requests.Session(); retries=Retry(total=2,backoff_factor=1,status_forcelist=(429,500,502,503,504),allowed_methods=['GET','HEAD']); self.session.mount('https://',HTTPAdapter(max_retries=retries,pool_connections=12,pool_maxsize=12))
  self.session.headers.update({'User-Agent':'Mozilla/5.0 (compatible; SiteMirror-QA/1.0; authorized-static-export)','Accept':'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'})
  self.stamp=dt.datetime.now(dt.timezone.utc).isoformat()
 def log(self,*s): print(*s,flush=True)
 def normalize(self,raw,base=START):
  if not raw or raw.startswith(('data:','blob:','javascript:','mailto:','tel:','#')):return None
  url=up.urljoin(base,html.unescape(raw).strip()); parsed=up.urlsplit(url)
  if parsed.scheme not in ('http','https'):return None
  if parsed.hostname=='www.'+HOST:parsed=parsed._replace(netloc=HOST)
  if parsed.hostname != HOST and parsed.hostname not in ALLOWED_CDN:return None
  return up.urlunsplit((parsed.scheme,parsed.netloc,parsed.path or '/',parsed.query,''))
 def ispage(self,url):
  parsed=up.urlsplit(url)
  if parsed.hostname!=HOST:return False
  if parsed.query or parsed.path.startswith(BANNED_PREFIX):return False
  ext=posixpath.splitext(parsed.path)[1].lower()
  return ext not in SKIP_EXT and (not ext or ext in {'.html','.htm','.php'})
 def addpage(self,url):
  u=self.normalize(url)
  if not u or not self.ispage(u):return
  parsed=up.urlsplit(u);u=up.urlunsplit((parsed.scheme,parsed.netloc,parsed.path.rstrip('/')+'/' if not parsed.path.endswith(('.html','.htm','.php')) else parsed.path,'',''))
  if u not in self.page_seen and len(self.page_urls)<self.args.max_pages:
   self.page_seen.add(u);self.page_urls.append(u)
 def addasset(self,url,base=START):
  u=self.normalize(url,base)
  if u and u not in self.asset_seen and len(self.asset_urls)<self.args.max_assets:self.asset_urls.add(u)
 def fetch(self,url,timeout=25):
  r=self.session.get(url,timeout=timeout,allow_redirects=True)
  r.raise_for_status();return r
 def discover_sitemap(self):
  sitemap=set(up.urljoin(START,s) for s in SITEMAP_CANDIDATES)
  try:
   t=self.fetch(START+'robots.txt').text
   sitemap.update(m.strip() for m in re.findall(r'(?im)^\s*Sitemap:\s*(\S+)',t))
  except Exception as e:self.log('INFO robots unavailable:',str(e)[:120])
  todo=deque(sitemap);seen=set()
  while todo and len(seen)<30:
   u=todo.popleft()
   if u in seen:continue
   seen.add(u)
   try:
    r=self.fetch(u)
    if 'xml' not in r.headers.get('Content-Type','').lower() and not r.content.lstrip().startswith(b'<'):continue
    root=ET.fromstring(r.content)
    locs=[e.text.strip() for e in root.iter() if e.tag.lower().endswith('loc') and e.text]
    if root.tag.lower().endswith('sitemapindex'):
     for loc in locs:
      norm=self.normalize(loc)
      if norm and norm not in seen:todo.append(norm)
    else:
     for loc in locs:self.addpage(loc)
   except Exception as e:self.log('INFO sitemap:',u,str(e)[:90])
  for p in FALLBACK_URLS:self.addpage(p)
  self.log('Discovered',len(self.page_urls),'candidate HTML URLs')
 def relative_asset_path(self,u):
  p=up.urlsplit(u);route=up.unquote(p.path).replace('\\','/')
  clean=[part for part in route.split('/') if part not in ('','.','..')]
  if not clean:clean=['index']
  base=Path(*clean)
  if p.hostname!=HOST:base=Path('_external')/p.hostname/base
  # Avoid case insensitive and query collisions; same basename + alternate params will overwrite only if URL shares path.
  return base
 def page_path(self,u):
  p=up.urlsplit(u);route=up.unquote(p.path).replace('\\','/')
  parts=[part for part in route.split('/') if part not in ('','.','..')]
  if not parts:return Path('index.html')
  if parts[-1].endswith(('.html','.htm','.php')):return Path(*parts)
  return Path(*parts)/'index.html'
 def rewrite(self,url,base,kind='asset'):
  if not url or url.startswith(('#','data:','blob:','javascript:','mailto:','tel:')):return url
  norm=self.normalize(url,base)
  if not norm:return url
  p=up.urlsplit(norm)
  if kind=='page' and self.ispage(norm):
   self.addpage(norm)
   local='/' + str(self.page_path(norm).parent).replace('\\','/')
   if local=='/.':local='/'
   elif not local.endswith('/'):local+='/'
   return local+(('#'+up.urlsplit(url).fragment) if up.urlsplit(url).fragment else '')
  self.addasset(norm)
  return '/'+str(self.relative_asset_path(norm)).replace('\\','/')
 def rewrite_css(self,s,base):
  def match(m):
   q,ref=m.group(1),m.group(2)
   if not ref or ref.startswith(('data:','#')):return m.group(0)
   return 'url('+q+self.rewrite(ref,base)+q+')'
  s=RE_ASSET_URL.sub(match,s)
  def importmatch(m):return m.group(0).replace(m.group(2),self.rewrite(m.group(2),base))
  return RE_CSS_IMPORT.sub(importmatch,s)
 def process_page(self,url):
  try:
   r=self.fetch(url,timeout=40)
   if 'html' not in r.headers.get('Content-Type','').lower():raise ValueError('not an HTML document')
   soup=BeautifulSoup(r.text,'html.parser')
   for tag in soup.find_all(True):
    if tag.name=='a' and tag.has_attr('href'):
     tag['href']=self.rewrite(tag['href'],url,'page') if self.ispage(self.normalize(tag['href'],url) or '') else self.rewrite(tag['href'],url)
    if tag.name=='form' and tag.has_attr('action'):
     # Keep remote action URL, DO NOT submit forms when building the mirror.
     continue
    for attr in ('src','poster','data-src','data-background','data-bg','data-lazy-src'):
     if tag.has_attr(attr):tag[attr]=self.rewrite(tag[attr],url)
    if tag.has_attr('href') and tag.name!='a':tag['href']=self.rewrite(tag['href'],url)
    for attr in ('srcset','data-srcset','data-lazy-srcset'):
     if tag.has_attr(attr):
      urls=[]
      for spec in tag[attr].split(','):
       sub=spec.strip().split()
       if sub:urls.append(' '.join([self.rewrite(sub[0],url)]+sub[1:]))
      tag[attr]=', '.join(urls)
    if tag.has_attr('style'):tag['style']=self.rewrite_css(tag['style'],url)
   for css in soup.find_all('style'):
    if css.string:css.string.replace_with(self.rewrite_css(str(css.string),url))
   # Preserve same-site URLs encoded into Elementor data-settings and inline JS unmodified,
   # because modifying dynamic JSON indiscriminately breaks sliders/popups.
   result='<!DOCTYPE html>\n'+str(soup)
   dest=self.public/self.page_path(url);dest.parent.mkdir(parents=True,exist_ok=True);dest.write_text(result,encoding='utf-8')
   self.pages.append({'url':url,'local_path':str(dest.relative_to(self.public)),'status':r.status_code,'html_bytes':len(result.encode()),'title':soup.title.get_text(' ',strip=True) if soup.title else ''})
   self.log('PAGE',len(self.pages),str(dest.relative_to(self.public)),len(result),'bytes')
   self.stats['pages_captured']+=1
  except Exception as e:
   self.failures.append({'type':'page','url':url,'error':str(e)[:240]});self.log('FAILED PAGE',url,str(e)[:160])
 def process_asset(self,url):
  path=self.relative_asset_path(url);dest=self.public/path
  if dest.exists():return
  try:
   p=up.urlsplit(url)
   if p.hostname not in ALLOWED_CDN and p.hostname!=HOST:return
   r=self.fetch(url,timeout=30);max_size=self.args.max_single_mb*1024*1024
   if len(r.content)>max_size:raise ValueError(f'asset > {self.args.max_single_mb}MB limit')
   if r.headers.get('Content-Type','').startswith('text/html') and posixpath.splitext(p.path)[1] not in ('.html','.htm'):raise ValueError('Unexpected HTML body for asset')
   dest.parent.mkdir(parents=True,exist_ok=True)
   suffix=path.suffix.lower()
   if suffix=='.css' or 'text/css' in r.headers.get('Content-Type',''):
    dest.write_text(self.rewrite_css(r.text,url),encoding='utf-8')
   else:dest.write_bytes(r.content)
   with self.lock:
    self.stats['assets_captured']+=1;self.stats['assets_bytes']+=len(r.content)
    self.assets.append({'url':url,'local_path':str(path),'bytes':len(r.content),'status':r.status_code})
  except Exception as e:
   with self.lock:self.failures.append({'type':'asset','url':url,'error':str(e)[:240]})
 def run(self):
  self.discover_sitemap()
  i=0
  while i<len(self.page_urls):
   url=self.page_urls[i];i+=1;self.process_page(url)
  for round_no in range(4):
   todo=sorted(self.asset_urls - self.asset_seen)
   if not todo:break
   self.asset_seen.update(todo)
   self.log(f'ASSETS batch {round_no+1}: {len(todo)}')
   with concurrent.futures.ThreadPoolExecutor(max_workers=self.args.workers) as pool:list(pool.map(self.process_asset,todo))
  self.save_report()
 def save_report(self):
  report={'target':START,'captured_at':self.stamp,'scope':'public front-end only; no PHP, database, WordPress admin, server secrets, or working contact form backend',
   'stats':{**self.stats,'candidate_pages':len(self.page_urls),'errors':len(self.failures)},
   'pages':sorted(self.pages,key=lambda x:x['url']),'assets':sorted(self.assets,key=lambda x:x['url']),'failures':self.failures}
  (self.root/'capture-report.json').write_text(json.dumps(report,indent=2,ensure_ascii=False),encoding='utf-8')
  (self.root/'pages.txt').write_text('\n'.join(self.page_urls)+'\n',encoding='utf-8')
  (self.root/'README.txt').write_text('BEJAAN RESORTS PUBLIC FRONTEND MIRROR\n\nCaptured: '+self.stamp+'\nPages captured: '+str(self.stats['pages_captured'])+'\nAssets captured: '+str(self.stats['assets_captured'])+'\nFailures: '+str(len(self.failures))+'\n\nTo preview: cd site && python -m http.server 8080\nOpen http://localhost:8080/\n\nThis is an HTML/CSS/JS/static asset export, NOT the private WordPress PHP/theme/plugins code or database. Dynamic server-side forms, AJAX API endpoints, logged-in content, video autoplay and animations may require the original server to function. Review capture-report.json for failed assets and pages.\n',encoding='utf-8')
  self.log('SUMMARY',json.dumps(report['stats']))
 def archive(self):
  dest=Path(self.args.zip).resolve() if self.args.zip else self.root.with_suffix('.zip')
  dest.parent.mkdir(parents=True,exist_ok=True)
  with zipfile.ZipFile(dest,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=6,allowZip64=True) as z:
   for p in self.root.rglob('*'):
    if p.is_file():z.write(p,p.relative_to(self.root))
  self.log('ZIP',dest,dest.stat().st_size)
  return dest

if __name__=='__main__':
 p=argparse.ArgumentParser(description='Authorized Bejaan Resorts public frontend mirror for SiteMirror QA')
 p.add_argument('--output',default='bejaan-export');p.add_argument('--zip',default='BejaanResorts-All-Pages-Public-Frontend.zip')
 p.add_argument('--max-pages',type=int,default=75);p.add_argument('--max-assets',type=int,default=2300)
 p.add_argument('--workers',type=int,default=5);p.add_argument('--max-single-mb',type=int,default=90)
 a=p.parse_args();m=Mirror(a);m.run();m.archive();sys.exit(0 if not m.failures else 2)
