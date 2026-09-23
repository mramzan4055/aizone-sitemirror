import fs from 'node:fs/promises';import path from 'node:path';import {claim,save,beat,get,dataDir} from './store.mjs';import {runJob} from './engine.mjs';
let stopping=false;process.on('SIGTERM',()=>stopping=true);process.on('SIGINT',()=>stopping=true);
const timer=setInterval(()=>fs.writeFile(path.join(dataDir,'worker-heartbeat'),String(Date.now())).catch(()=>{}),5000);await fs.writeFile(path.join(dataDir,'worker-heartbeat'),String(Date.now()));
console.log('SiteMirror worker ready; concurrency 1');
while(!stopping){const job=claim();if(!job){await new Promise(r=>setTimeout(r,1000));continue;}const lease=job.lease;let cancelled=false;const heartbeat=setInterval(()=>{if(!beat(job.id,lease))cancelled=true;},5000);
 try{await runJob(job,{dir:path.join(dataDir,job.id),isCancelled:()=>cancelled||stopping||get(job.id)?.cancel,checkpoint:p=>save(p,lease)});}catch(e){const latest=get(job.id);if(latest?.lease===lease&&!latest.cancel){job.status='failed';job.stage='failed';job.activity=e.message;job.issues.push({type:'job',message:e.message,url:job.url});save(job,lease);}console.error('Capture ended:',e.message);}finally{clearInterval(heartbeat);}
}
clearInterval(timer);
