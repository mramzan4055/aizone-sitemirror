export type Viewport = 'desktop' | 'tablet' | 'mobile';
export type Page = {url:string;title?:string;path?:string;key?:string;source:string;status:string;selected:boolean;error?:string;httpStatus?:number};
export type Asset = {url:string;path?:string;type?:string;size:number;status:string;error?:string};
export type Issue = {type:string;message:string;url:string};
export type Comparison = {page:string;viewport:Viewport;state:string;difference:number;source:string;exported:string;diff:string;overflow:boolean;missingText:string[];consoleErrors:string[]};
export type Project = {id:string;name:string;url:string;status:string;stage:string;activity:string;createdAt:number;updatedAt:number;finishedAt?:number;pages:Page[];assets:Asset[];issues:Issue[];comparisons:Comparison[];previewUrl?:string;discoveryNote?:string;sample?:boolean};
export type Health = {connected:boolean;workerOnline?:boolean;captureEnabled?:boolean;reason?:string};
export const labels:Record<string,string>={queued:'Queued',running:'In progress',review:'Review pages',ready:'Ready',ready_with_warnings:'Ready with warnings',failed:'Failed',cancelled:'Cancelled',discovered:'Discovered',captured:'Captured',excluded:'Excluded',downloaded:'Downloaded'};
export const bytes=(n:number)=>n>1048576?(n/1048576).toFixed(1)+' MB':n>1024?Math.round(n/1024)+' KB':n+' B';
export async function api<T>(path:string,body?:unknown):Promise<T>{const res=await fetch('/api/engine/'+path,{method:body===undefined?'GET':'POST',headers:{'Content-Type':'application/json'},body:body===undefined?undefined:JSON.stringify(body),cache:'no-store'});const data=await res.json() as T & {error?:string};if(!res.ok)throw new Error(data.error||'Something went wrong. Please try again.');return data;}
export const fileURL=(p:Project,name:string)=>p.sample?'/sample/'+name:`/api/engine/projects/${p.id}/file?name=${encodeURIComponent(name)}`;
