// Network safety boundary for every request the capture engine makes.
// - Only public HTTP(S) targets on ports 80/443 (private, reserved and metadata ranges blocked)
// - DNS results are validated and the socket is pinned to the validated address
// - Every redirect hop is re-validated
import dns from 'node:dns/promises';
import http from 'node:http';
import https from 'node:https';
import net from 'node:net';

export const unsafeRoute = /(?:^|\/)(?:wp-admin|wp-login\.php|admin|login|logout|signout|checkout|cart|account|delete|remove|unsubscribe)(?:[/.?]|$)|[?&](?:add-to-cart|action|delete|logout)=/i;
export const tracking = /(?:google-analytics\.com|googletagmanager\.com|doubleclick\.net|facebook\.net|connect\.facebook|hotjar\.com|clarity\.ms|segment\.(?:com|io)|googlesyndication\.com|adservice\.google)/i;

// Browser-compatible UA that still identifies the tool honestly. Many hosts reject
// non-browser user agents outright, which previously made whole captures fail with HTTP 403.
export const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 AiZoneSiteMirror/5.0';
export const ROBOTS_AGENT = 'AiZoneSiteMirror';

// First-party IP classifier: capture security must not disappear because an optional
// npm dependency failed to install. We intentionally accept only globally routable
// IPv4 and the normal global-unicast IPv6 block, then reject special/documentation
// and IPv4-tunnel encodings. This is stricter than a general-purpose IP parser by
// design because SiteMirror is an SSRF boundary, not a network diagnostic tool.
export function publicIP(input) {
  const ip = String(input || '').trim().replace(/^\[|\]$/g, '').split('%')[0];
  const kind = net.isIP(ip);
  if (kind === 4) return publicIPv4(ip);
  if (kind !== 6) return false;
  const words = parseIPv6(ip);
  if (!words) return false;

  // IPv4-mapped / compatible forms. Treat embedded IPv4 using the same policy.
  if (words.slice(0, 5).every(x => x === 0) && words[5] === 0xffff) {
    return publicIPv4(wordsToIPv4(words[6], words[7]));
  }
  if (words.slice(0, 6).every(x => x === 0)) return false; // ::/96 compatible/unspecified/loopback space

  // Only ordinary global-unicast IPv6 (2000::/3). This automatically rejects
  // ULA, link-local, multicast, loopback and most special-use translation ranges.
  if ((words[0] & 0xe000) !== 0x2000) return false;

  // IANA documentation/benchmark/ORCHID/Teredo special-use ranges.
  if (words[0] === 0x2001 && words[1] === 0x0db8) return false; // 2001:db8::/32 documentation
  if (words[0] === 0x2001 && words[1] === 0x0002) return false; // 2001:2::/48 benchmark
  if (words[0] === 0x2001 && words[1] === 0x0000) return false; // Teredo 2001:0000::/32
  if (words[0] === 0x2001 && (words[1] & 0xfff0) === 0x0010) return false; // ORCHID/ORCHIDv2 neighborhood

  // 6to4 embeds an IPv4 address in bits 16..48. Do not let a private v4 target
  // hide inside a syntactically-global IPv6 address.
  if (words[0] === 0x2002) return publicIPv4(wordsToIPv4(words[1], words[2]));
  return true;
}

function publicIPv4(ip) {
  const p = String(ip).split('.').map(Number);
  if (p.length !== 4 || p.some(x => !Number.isInteger(x) || x < 0 || x > 255)) return false;
  const n = (((p[0] << 24) >>> 0) + (p[1] << 16) + (p[2] << 8) + p[3]) >>> 0;
  const inCidr = (base, bits) => {
    const b = base.split('.').map(Number);
    const bn = (((b[0] << 24) >>> 0) + (b[1] << 16) + (b[2] << 8) + b[3]) >>> 0;
    const mask = bits === 0 ? 0 : (0xffffffff << (32 - bits)) >>> 0;
    return (n & mask) === (bn & mask);
  };
  const blocked = [
    ['0.0.0.0',8], ['10.0.0.0',8], ['100.64.0.0',10], ['127.0.0.0',8],
    ['169.254.0.0',16], ['172.16.0.0',12], ['192.0.0.0',24], ['192.0.2.0',24],
    ['192.88.99.0',24], ['192.168.0.0',16], ['198.18.0.0',15], ['198.51.100.0',24],
    ['203.0.113.0',24], ['224.0.0.0',4], ['240.0.0.0',4],
  ];
  return !blocked.some(([base,bits]) => inCidr(base,bits));
}

function parseIPv6(raw) {
  let s = String(raw).toLowerCase();
  // Expand a dotted IPv4 tail into two hexadecimal words first.
  const tail = s.match(/(?:^|:)(\d{1,3}(?:\.\d{1,3}){3})$/);
  if (tail) {
    const p = tail[1].split('.').map(Number);
    if (p.some(x => x < 0 || x > 255)) return null;
    const replacement = `${((p[0] << 8) | p[1]).toString(16)}:${((p[2] << 8) | p[3]).toString(16)}`;
    s = s.slice(0, s.length - tail[1].length) + replacement;
  }
  if ((s.match(/::/g) || []).length > 1) return null;
  const [leftRaw, rightRaw] = s.includes('::') ? s.split('::') : [s, null];
  const left = leftRaw ? leftRaw.split(':').filter(Boolean) : [];
  const right = rightRaw != null && rightRaw ? rightRaw.split(':').filter(Boolean) : [];
  if (!left.every(validHextet) || !right.every(validHextet)) return null;
  const missing = 8 - left.length - right.length;
  if (rightRaw == null ? missing !== 0 : missing < 1) return null;
  const parts = [...left, ...Array(Math.max(0, missing)).fill('0'), ...right];
  if (parts.length !== 8) return null;
  return parts.map(x => parseInt(x || '0', 16));
}
function validHextet(v) { return /^[0-9a-f]{1,4}$/i.test(String(v)); }
function wordsToIPv4(a, b) { return `${(a >> 8) & 255}.${a & 255}.${(b >> 8) & 255}.${b & 255}`; }

/** Parse, validate and normalise a URL. Accepts bare domains ("example.com") when no base is given. */
export function normalize(raw, base) {
  let input = String(raw ?? '').trim();
  if (!input) throw new Error('Enter a website URL.');
  if (!base && !/^[a-z][a-z0-9+.-]*:/i.test(input)) input = 'https://' + input.replace(/^\/+/, '');
  let u;
  try {
    u = new URL(input, base);
  } catch {
    throw new Error('That does not look like a valid website URL.');
  }
  if (!['http:', 'https:'].includes(u.protocol) || u.username || u.password) throw new Error('Only HTTP(S) URLs without credentials are supported.');
  u.hash = '';
  u.hostname = u.hostname.toLowerCase();
  return u.href;
}

/** "www.example.com" and "example.com" are the same site for scope purposes. */
export const siteHost = host => String(host).toLowerCase().replace(/^www\./, '');

/**
 * Same-site test used for crawl scope. Treats http/https and www/non-www as the same site
 * (the #1 reason captures used to fail: example.com -> https://www.example.com redirects were
 * rejected as "outside scope"). Subdomains are optional.
 */
export function sameSite(raw, root, { subdomains = false } = {}) {
  try {
    const u = new URL(raw), r = new URL(root);
    const uh = siteHost(u.hostname), rh = siteHost(r.hostname);
    if ((u.port || '') !== (r.port || '')) return false; // default ports are '' for both http and https
    if (uh === rh) return true;
    return subdomains && uh.endsWith('.' + rh);
  } catch {
    return false;
  }
}

export function createPolicy(testOrigins) {
  // Test-only dependency injection. Never controlled by a capture request or environment variable.
  const allowed = new Set([].concat(testOrigins || []));
  return async function validate(raw) {
    const u = new URL(normalize(raw));
    if (allowed.has(u.origin)) return { url: u, address: '127.0.0.1', family: 4 };
    if (u.port && !['80', '443'].includes(u.port)) throw new Error('Only public HTTP(S) ports 80 and 443 are allowed.');
    const host = u.hostname.replace(/^\[|\]$/g, '');
    if (host === 'localhost' || /\.(?:localhost|local|internal|test|invalid|lan|home|corp)$/.test(host)) throw new Error('Private network target blocked.');
    let addresses;
    const literalFamily = net.isIP(host);
    if (literalFamily) addresses = [{ address: host, family: literalFamily }];
    else {
      try {
        addresses = await dns.lookup(host, { all: true });
      } catch (e) {
        throw new Error(e.code === 'ENOTFOUND' ? `Domain not found: ${host}` : `DNS lookup failed for ${host}`);
      }
    }
    if (!addresses.length || addresses.some(a => !publicIP(a.address))) throw new Error('Private or reserved network address blocked.');
    return { url: u, ...addresses[0] };
  };
}
const defaultPolicy = createPolicy();
/**
 * The production network policy. `globalThis.__sitemirrorTestPolicy` exists only so automated
 * end-to-end tests (which must preload code into the process) can reach a local fixture site.
 * No request, setting or environment variable can change it.
 */
export const policy = raw => (globalThis.__sitemirrorTestPolicy || defaultPolicy)(raw);

/** Pinned, size-limited GET with per-hop redirect validation. */
export async function safeFetch(raw, { validate = policy, maxBytes = 10 * 1024 * 1024, timeout = 25000, signal, headers = {} } = {}) {
  let url = normalize(raw);
  const seen = new Set();
  for (let i = 0; i < 8; i++) {
    if (seen.has(url)) throw new Error('Redirect loop detected.');
    seen.add(url);
    const resolved = await validate(url);
    const u = resolved.url;
    const response = await new Promise((resolve, reject) => {
      const client = u.protocol === 'https:' ? https : http;
      const req = client.request(u, {
        method: 'GET',
        agent: false,
        signal,
        headers: {
          'User-Agent': USER_AGENT,
          Accept: headers.accept || '*/*',
          'Accept-Language': headers['accept-language'] || 'en-US,en;q=0.9',
          'Accept-Encoding': 'identity',
          ...(headers.range ? { Range: headers.range } : {}),
          ...(headers.referer ? { Referer: headers.referer } : {}),
        },
        lookup: (_h, options, cb) => (options.all ? cb(null, [{ address: resolved.address, family: resolved.family }]) : cb(null, resolved.address, resolved.family)),
      }, res => {
        const chunks = [];
        let total = 0;
        if (Number(res.headers['content-length'] || 0) > maxBytes) {
          res.destroy();
          reject(new Error('Resource exceeds the download size limit.'));
          return;
        }
        res.on('data', chunk => {
          total += chunk.length;
          if (total > maxBytes) {
            res.destroy();
            reject(new Error('Resource exceeds the download size limit.'));
          } else chunks.push(chunk);
        });
        res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body: Buffer.concat(chunks), url: u.href }));
        res.on('error', reject);
      });
      req.setTimeout(timeout, () => req.destroy(new Error('Request timed out.')));
      req.on('error', e => reject(e.code === 'ECONNREFUSED' ? new Error(`Connection refused by ${u.hostname}`) : e.code === 'ECONNRESET' ? new Error(`Connection reset by ${u.hostname}`) : e));
      req.end();
    });
    if ([301, 302, 303, 307, 308].includes(response.status) && response.headers.location) {
      url = normalize(response.headers.location, url);
      continue;
    }
    return { ...response, redirects: [...seen] };
  }
  throw new Error('Too many redirects.');
}

/** Pattern match for include/exclude path filters: "/blog*", "/about". */
function pathMatcher(pattern) {
  const p = String(pattern).trim();
  if (!p) return () => false;
  const re = new RegExp('^' + p.split('*').map(x => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('.*'));
  return pathname => re.test(pathname);
}

export function inScope(raw, root, settings = {}) {
  try {
    const u = new URL(raw);
    if (!['http:', 'https:'].includes(u.protocol)) return false;
    if (!sameSite(raw, root, settings)) return false;
    if (unsafeRoute.test(u.pathname + u.search)) return false;
    if (/\.(?:pdf|zip|rar|7z|gz|dmg|exe|msi|apk|mp4|mp3|mov|avi|docx?|xlsx?|pptx?|jpe?g|png|gif|webp|svg|ico|xml|json|txt|css|js)$/i.test(u.pathname)) return false;
    const include = (settings.include || []).map(pathMatcher);
    const exclude = (settings.exclude || []).map(pathMatcher);
    return (!include.length || include.some(m => m(u.pathname))) && !exclude.some(m => m(u.pathname));
  } catch {
    return false;
  }
}

/**
 * Canonical comparison key for page URLs. Ignores protocol/www/trailing slash, sorts
 * meaningful query parameters and drops common marketing trackers so discovery does not
 * create duplicate pages for ?utm_source=... variants.
 */
export function pageKey(raw) {
  try {
    const u = new URL(raw);
    const pathname = u.pathname
      .replace(/\/index\.(?:html?|php|asp|aspx|jsp)$/i, '/')
      .replace(/\.(?:html?|php|asp|aspx|jsp)$/i, '')
      .replace(/\/+$/, '') || '/';
    const tracking = /^(?:utm_[a-z0-9_]+|gclid|fbclid|msclkid|mc_cid|mc_eid|_ga|_gl)$/i;
    const params = [...u.searchParams.entries()].filter(([key]) => !tracking.test(key)).sort(([ak, av], [bk, bv]) => ak.localeCompare(bk) || av.localeCompare(bv));
    const search = params.length ? '?' + new URLSearchParams(params).toString() : '';
    return siteHost(u.hostname) + (u.port ? ':' + u.port : '') + pathname + search;
  } catch {
    return String(raw);
  }
}
