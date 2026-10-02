import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import mime from '../src/mime.mjs';
import { PNG } from 'pngjs';
import { fileURLToPath } from 'node:url';

/**
 * Controlled fixture website. With `canonicalHost` set, any request for another Host is
 * 301-redirected there (reproduces "example.com -> www.example.com" redirects).
 */
export async function fixtureServer({ canonicalHost } = {}) {
  const root = fileURLToPath(new URL('./fixture', import.meta.url));
  let submits = 0;
  for (const [name, w, h] of [['desktop', 450, 220], ['large', 900, 440], ['mobile', 320, 180], ['lazy', 480, 150]]) {
    const p = new PNG({ width: w, height: h });
    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
      const i = (y * w + x) * 4, block = (Math.floor(x / 60) + Math.floor(y / 60)) % 2;
      p.data[i] = block ? 172 : 215; p.data[i + 1] = block ? 200 : 230; p.data[i + 2] = block ? 175 : 202; p.data[i + 3] = 255;
    }
    await fs.writeFile(path.join(root, name + '.png'), PNG.sync.write(p));
  }
  const server = http.createServer(async (req, res) => {
    try {
      const port = server.address().port;
      const host = canonicalHost ? `${canonicalHost}:${port}` : req.headers.host;
      if (canonicalHost && req.headers.host !== host) {
        res.writeHead(301, { location: `http://${host}${req.url}` });
        return res.end();
      }
      if (req.url === '/submit') { submits++; res.end('submitted'); return; }
      if (req.url === '/old-about') { res.writeHead(301, { location: '/about/' }); return res.end(); }
      if (req.url === '/redirect-image.png') { res.writeHead(302, { location: 'http://169.254.169.254/latest/meta-data/x.png' }); return res.end(); }
      if (req.url === '/robots.txt') { res.end('User-agent: *\nDisallow: /private/\n'); return; }
      if (req.url === '/sitemap.xml') {
        res.setHeader('Content-Type', 'application/xml');
        res.end(`<urlset><url><loc>http://${host}/</loc></url><url><loc>http://${host}/about/</loc></url><url><loc>http://${host}/contact/</loc></url></urlset>`);
        return;
      }
      let f = path.join(root, new URL(req.url, 'http://fixture').pathname);
      if ((await fs.stat(f)).isDirectory()) f = path.join(f, 'index.html');
      res.setHeader('Content-Type', mime.lookup(f) || 'application/octet-stream');
      res.end(await fs.readFile(f));
    } catch {
      res.writeHead(404);
      res.end('Intentionally missing resource');
    }
  });
  await new Promise(r => server.listen(0, '127.0.0.1', r));
  const port = server.address().port;
  return { server, port, origin: `http://127.0.0.1:${port}`, submits: () => submits };
}
