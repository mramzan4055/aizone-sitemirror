#!/bin/sh
set -eu
cd "$(dirname "$0")/.."

npm test
npm run check

node --input-type=module <<'NODE'
import fs from 'node:fs';
import path from 'node:path';
function walk(dir){return fs.readdirSync(dir,{withFileTypes:true}).flatMap(e=>e.isDirectory()?walk(path.join(dir,e.name)):[path.join(dir,e.name)])}
for(const f of walk('.').filter(f=>f.endsWith('.json'))){JSON.parse(fs.readFileSync(f,'utf8'));}
const offline=JSON.parse(fs.readFileSync('figma-plugin/manifest.offline.json','utf8'));
if(JSON.stringify(offline.networkAccess?.allowedDomains)!==JSON.stringify(['none'])) throw new Error('Offline manifest network policy changed');
const live=JSON.parse(fs.readFileSync('figma-plugin/manifest.live-link.json','utf8'));
const expected=['http://127.0.0.1:47653','ws://127.0.0.1:47653'];
if(JSON.stringify(live.networkAccess?.allowedDomains)!==JSON.stringify(expected)) throw new Error('Live Link domain allowlist changed');
console.log('JSON + manifest policy checks passed');
NODE

if grep -E '\b(fetch|XMLHttpRequest|WebSocket|EventSource)\b' figma-plugin/code.js figma-plugin/ui.html >/dev/null 2>&1; then
  echo "Unexpected network primitive in offline plugin source" >&2
  exit 1
fi

echo "Offline plugin network primitive scan passed"
