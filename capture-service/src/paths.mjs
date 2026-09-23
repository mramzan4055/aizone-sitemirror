import { createHash } from 'node:crypto';import path from 'node:path';
export const hash=s=>createHash('sha256').update(s).digest('hex').slice(0,16);
export function outputPath(url,root){const u=new URL(url),r=new URL(root);if(u.href===r.href)return 'index.html';const parts=u.pathname.split('/').filter(Boolean).map(x=>x.replace(/[^a-zA-Z0-9_.-]/g,'_').slice(0,60));const prefix=u.origin===r.origin?'':`sites/${u.hostname}/`;return `${prefix}${parts.join('/')||'page'}--${hash(url).slice(0,8)}/index.html`;}
export function relative(from,to){const s=path.posix.relative(path.posix.dirname(from),to);return s.startsWith('.')?s:'./'+s;}
export function inside(root,requested){const resolved=path.resolve(root,requested);if(resolved!==root&&!resolved.startsWith(root+path.sep))throw new Error('Invalid file path');return resolved;}
