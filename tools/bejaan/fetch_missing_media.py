#!/usr/bin/env python3
"""Fetch only explicit public Bejaan media identified by a local-only QA audit.
No cookies, authentication, or privileged routes. Reports every missing/error file.
"""
import concurrent.futures, json, pathlib, tempfile, time, urllib.parse, zipfile, os
import requests
BASE = pathlib.Path(__file__).resolve().parent
urls = [u.strip() for u in (BASE/'extra_media_urls.txt').read_text().splitlines() if u.strip()]
assert len(urls) <= 100
out = pathlib.Path('artifacts/bejaan-missing-media')
out.mkdir(parents=True, exist_ok=True)
MAX = 250 * 1024 * 1024
allowed={'.png','.jpg','.jpeg','.svg','.webp','.avif','.gif','.mp4','.webm','.woff','.woff2','.ttf'}

def fetch(url):
    p=urllib.parse.urlsplit(url)
    assert p.scheme=='https' and p.hostname=='bejaanresorts.com' and not p.query
    rel=pathlib.PurePosixPath(urllib.parse.unquote(p.path).lstrip('/'))
    assert rel.suffix.lower() in allowed and '..' not in rel.parts
    dest=out/pathlib.Path(*rel.parts)
    try:
        headers={'User-Agent':'Mozilla/5.0 (compatible; SiteMirror-QA/1.0; public-media-only)'}
        with requests.get(url,headers=headers,stream=True,timeout=(15,90)) as r:
            r.raise_for_status()
            cl=int(r.headers.get('content-length','0') or '0')
            if cl > MAX: return {'url':url,'status':'skipped-too-large','bytes':cl}
            dest.parent.mkdir(parents=True,exist_ok=True)
            size=0
            with dest.open('wb') as f:
                for chunk in r.iter_content(1048576):
                    if not chunk:continue
                    size+=len(chunk)
                    if size>MAX:raise ValueError('exceeds 250MiB single-file limit')
                    f.write(chunk)
        return {'url':url,'status':'ok','bytes':size,'path':str(dest.relative_to(out))}
    except Exception as e:
        dest.unlink(missing_ok=True)
        return {'url':url,'status':'failed','error':str(e)[:400]}

with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
    results=list(pool.map(fetch,urls))
report={'requested':len(urls),'success':sum(x['status']=='ok' for x in results),'failed':sum(x['status']!='ok' for x in results),'results':results}
(out/'EXTRA-MEDIA-REPORT.json').write_text(json.dumps(report,indent=2))
print('EXTRA MEDIA SUMMARY',json.dumps({'requested':report['requested'],'success':report['success'],'failed':report['failed']}),flush=True)
for x in results:
    if x['status']!='ok':print('MEDIA FAILURE',x,flush=True)
with zipfile.ZipFile('artifacts/bejaan-missing-media.zip','w',zipfile.ZIP_DEFLATED,compresslevel=1,allowZip64=True) as z:
    for f in out.rglob('*'):
        if f.is_file():z.write(f,f.relative_to(out))
print('ZIP',os.path.getsize('artifacts/bejaan-missing-media.zip'))
