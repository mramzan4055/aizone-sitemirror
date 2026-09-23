import { DatabaseSync } from 'node:sqlite';
import { randomUUID,randomBytes } from 'node:crypto';
import { mkdirSync,readFileSync } from 'node:fs';
import path from 'node:path';
export const dataDir=path.resolve(process.env.DATA_DIR||'data');mkdirSync(dataDir,{recursive:true});
const db=new DatabaseSync(path.join(dataDir,'sitemirror.sqlite'));db.exec('PRAGMA busy_timeout=5000;');db.exec(readFileSync(new URL('../migrations/001_initial.sql',import.meta.url),'utf8'));
function unpack(r){return r?{...JSON.parse(r.payload),id:r.id,name:r.name,url:r.url,status:r.status,task:r.task,createdAt:r.created_at,updatedAt:r.updated_at,heartbeat:r.heartbeat,lease:r.lease,cancel:!!r.cancel}:null;}
export const get=id=>unpack(db.prepare('SELECT * FROM projects WHERE id=?').get(id));
export const list=()=>db.prepare('SELECT * FROM projects ORDER BY created_at DESC LIMIT 200').all().map(unpack);
export function create({name,url,settings,quick}){const id=randomUUID(),now=Date.now();db.prepare('INSERT INTO projects(id,name,url,status,task,created_at,updated_at,payload) VALUES(?,?,?,?,?,?,?,?)').run(id,name,url,'queued','discover',now,now,JSON.stringify({settings,quick,stage:'queued',activity:'Waiting for the capture worker',pages:[],assets:[],issues:[],comparisons:[],previewToken:randomBytes(24).toString('hex'),attempt:0}));return get(id);}
export function save(p,lease){const {id,name,url,status,task,createdAt,updatedAt,heartbeat,lease:_lease,cancel,...payload}=p;const r=db.prepare(`UPDATE projects SET status=?,task=?,updated_at=?,payload=? WHERE id=? ${lease?'AND lease=? AND cancel=0':''}`).run(status,task,Date.now(),JSON.stringify(payload),id,...(lease?[lease]:[]));if(lease&&!r.changes)throw new Error('Job cancelled or lease expired.');return get(id);}
export function claim(){const now=Date.now();db.prepare("UPDATE projects SET status=CASE WHEN cancel=1 THEN 'cancelled' ELSE 'queued' END, lease=NULL WHERE status='running' AND heartbeat<?").run(now-45000);return unpack(db.prepare("UPDATE projects SET status='running',lease=?,heartbeat=?,updated_at=? WHERE id=(SELECT id FROM projects WHERE status='queued' ORDER BY created_at LIMIT 1) RETURNING *").get(randomUUID(),now,now));}
export function beat(id,lease){return !!db.prepare("UPDATE projects SET heartbeat=? WHERE id=? AND lease=? AND status='running' AND cancel=0").run(Date.now(),id,lease).changes;}
export function cancel(id){db.prepare("UPDATE projects SET cancel=1,status='cancelled',updated_at=? WHERE id=? AND status IN ('queued','running','review')").run(Date.now(),id);return get(id);}
export function requeue(id,task){db.prepare("UPDATE projects SET cancel=0,lease=NULL,status='queued',task=?,updated_at=? WHERE id=?").run(task,Date.now(),id);return get(id);}
