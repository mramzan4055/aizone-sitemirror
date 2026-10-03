import path from 'node:path';

// Deliberately small first-party MIME table covering SiteMirror's downloadable and
// captured web asset formats. Capture correctness must not depend on a utility
// package being present before the worker starts. Unknown files stay octet-stream.
const BY_EXT = Object.freeze({
  html:'text/html', htm:'text/html', css:'text/css', js:'text/javascript', mjs:'text/javascript', cjs:'text/javascript',
  json:'application/json', map:'application/json', xml:'application/xml', txt:'text/plain', md:'text/markdown',
  svg:'image/svg+xml', png:'image/png', jpg:'image/jpeg', jpeg:'image/jpeg', gif:'image/gif', webp:'image/webp', avif:'image/avif', ico:'image/x-icon', bmp:'image/bmp',
  woff:'font/woff', woff2:'font/woff2', ttf:'font/ttf', otf:'font/otf', eot:'application/vnd.ms-fontobject',
  mp4:'video/mp4', webm:'video/webm', mov:'video/quicktime', ogv:'video/ogg',
  mp3:'audio/mpeg', wav:'audio/wav', oga:'audio/ogg', ogg:'audio/ogg', m4a:'audio/mp4',
  pdf:'application/pdf', zip:'application/zip', gz:'application/gzip', wasm:'application/wasm',
});
const PREFERRED_EXT = Object.freeze({
  'text/html':'html','text/css':'css','text/javascript':'js','application/javascript':'js','application/x-javascript':'js',
  'application/json':'json','application/ld+json':'json','application/xml':'xml','text/xml':'xml','text/plain':'txt',
  'image/svg+xml':'svg','image/png':'png','image/jpeg':'jpg','image/gif':'gif','image/webp':'webp','image/avif':'avif','image/x-icon':'ico','image/vnd.microsoft.icon':'ico','image/bmp':'bmp',
  'font/woff':'woff','font/woff2':'woff2','font/ttf':'ttf','font/otf':'otf','application/font-woff':'woff','application/vnd.ms-fontobject':'eot',
  'video/mp4':'mp4','video/webm':'webm','video/quicktime':'mov','video/ogg':'ogv',
  'audio/mpeg':'mp3','audio/wav':'wav','audio/x-wav':'wav','audio/ogg':'ogg','audio/mp4':'m4a',
  'application/pdf':'pdf','application/zip':'zip','application/gzip':'gz','application/wasm':'wasm',
});

export function lookup(file) {
  const clean = String(file || '').split(/[?#]/, 1)[0];
  const ext = path.extname(clean).slice(1).toLowerCase();
  return BY_EXT[ext] || false;
}

export function extension(type) {
  const clean = String(type || '').split(';', 1)[0].trim().toLowerCase();
  return PREFERRED_EXT[clean] || false;
}

export default { lookup, extension };
