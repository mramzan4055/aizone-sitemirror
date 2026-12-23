#!/usr/bin/env python3
"""Photographs the ready stores as plain pages for the preview (includes/previews).

Run after changing a store design, on a test site whose shop holds ONLY the
sample products of that design:
  1. copy tests/tools/preview-marks.php into wp-content/mu-plugins
  2. python3 make-previews.py http://127.0.0.1:8080/ <design>       for each design
  3. python3 make-previews.py http://127.0.0.1:8080/ --css          once at the end (needs Playwright)
"""
import html, http.cookiejar, json, os, re, sys, urllib.request
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
OUT = os.path.join(ROOT, 'includes', 'previews')
U = sys.argv[1].rstrip('/') + '/'
KIT = sys.argv[2]
P = U + 'wp-content/plugins/aizone-sitemirror-wp-pro/'

def css_only():
    """Keeps the WooCommerce rules that these pages use, so a preview works before WooCommerce is installed."""
    from playwright.sync_api import sync_playwright
    pages = []
    for f in sorted(os.listdir(OUT)):
        if f.endswith('.json'):
            pages += list(json.load(open(os.path.join(OUT, f)))['views'].values())
    base = U + 'wp-content/plugins/woocommerce/assets/css/'
    get = lambda n: urllib.request.urlopen(base + n).read().decode()
    files = [('', get('woocommerce-layout.css')), ('only screen and (max-width: 768px)', get('woocommerce-smallscreen.css')), ('', get('woocommerce.css'))]
    js = r"""([pages, files]) => {
      const docs = pages.map(p => new DOMParser().parseFromString(p, 'text/html')); docs.forEach(d => d.body.classList.add('woocommerce', 'woocommerce-page', 'woocommerce-cart', 'woocommerce-checkout', 'woocommerce-js', 'single-product'));
      const clean = s => s.replace(/::?(?:before|after|hover|focus(?:-visible|-within)?|active|placeholder|disabled|checked|-webkit-[\w-]+|-moz-[\w-]+)/g, '') || '*';
      const used = s => { try { const c = clean(s).trim() || '*'; return docs.some(d => d.querySelector(c)); } catch (e) { return false; } };
      const walk = list => [...list].map(r => { if (r.type === 1) { const s = r.selectorText.split(/,(?![^(]*\))/).filter(used); return s.length && !/url\(/.test(r.cssText) ? s.join(',') + '{' + r.style.cssText + '}' : ''; } if (r.type === 4) { const b = walk(r.cssRules); return b ? '@media ' + r.conditionText + '{' + b + '}' : ''; } return ''; }).join('');
      return files.map(([m, css]) => { const s = new CSSStyleSheet(); s.replaceSync(css); const out = walk(s.cssRules); return m ? '@media ' + m + '{' + out + '}' : out; }).join('\n');
    }"""
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path=os.environ.get('CHROME', '/usr/bin/google-chrome'), args=['--no-sandbox'])
        css = b.new_page().evaluate(js, [pages, files])
        b.close()
    open(os.path.join(ROOT, 'assets/css/preview-shop.css'), 'w').write('/* The part of WooCommerce\'s own styles (GPL-3.0-or-later, woocommerce.com) that the store previews use. Made by tests/tools/make-previews.py. */\n' + css + '\n')
    print('css', len(css))

if KIT == '--css':
    css_only(); sys.exit()

jar = http.cookiejar.CookieJar()
web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)); web.addheaders = [('Cookie', 'smwpsnap=1')]
class Both(urllib.request.BaseHandler):
    handler_order = 900
    def http_request(self, r):
        r.add_unredirected_header('Cookie', '; '.join(['smwpsnap=1'] + [c.name + '=' + c.value for c in jar])); return r
web.addheaders = []; web.add_handler(Both())
def get(u):
    try: return web.open(u).read().decode()
    except urllib.error.HTTPError as e: return e.read().decode()

home = get(U)
key = re.search(r'%s-(?:head|hero)' % KIT, home)
assert key, 'the shop does not show ' + KIT
shop = get(U + 'shop/')
prods = list(dict.fromkeys(re.findall(r'href="(%sproduct/[^"?#]+)"' % re.escape(U), home + shop)))
best, view = None, ''
for u in prods[:14]:
    h = get(u); n = h.count('woocommerce-product-gallery__image') + (6 if 'variations_form' in h else 0)
    if best is None or n > best: best, view = n, h
simple = re.findall(r'add_to_cart_button[^>]*data-product_id="(\d+)"', shop + home) or re.findall(r'data-product_id="(\d+)"[^>]*add_to_cart_button', shop + home)
get(U + '?add-to-cart=' + simple[0])
find = lambda w: re.search(r'href="(%s[^"]*%s[^"]*)"' % (re.escape(U), w), home).group(1)
cart = find(KIT + '-cart') if KIT + '-cart' in home else find('cart')
views = {'home': home, 'list': shop, 'product': view, 'cart': get(cart), 'checkout': get(cart.replace('-cart', '-checkout')), 'contact': get(cart.replace('-cart', '-contact'))}

css = {}
def link(m):
    u = html.unescape(m.group(1)); p = u[len(U):] if u.startswith(U) else u
    v = ('home' if p in ('', '#') else 'product' if p.startswith('product/') else 'list' if re.match(r'(shop|product-category|\?s=)', p) else next((n for n in ('cart', 'checkout', 'contact') if re.search(r'-?%s/' % n, p) and 'add-to-cart' not in p), 'x'))
    return 'href="#v-' + v + '"'
def tidy(h):
    store = re.search(r'<script id="smwp-store-js-extra">(.*?)</script>', h, re.S)
    h = re.sub(r'<!--.*?-->', '', h, flags=re.S)
    h = re.sub(r'<script\b.*?</script\s*>', '', h, flags=re.S)
    h = re.sub(r'<noscript\b.*?</noscript\s*>', '', h, flags=re.S)
    h = re.sub(r'<link\b[^>]*>', '', h)
    h = re.sub(r'<meta\b(?![^>]*(?:viewport|charset))[^>]*>|<title>.*?</title>', '', h, flags=re.S)
    def style(m):
        import hashlib; k = hashlib.md5(m.group(0).encode()).hexdigest()[:8]; css[k] = m.group(0); return '{S:' + k + '}'
    h = re.sub(r'<style\b.*?</style\s*>', style, h, flags=re.S)
    h = re.sub(r' (?:srcset|sizes)="[^"]*"', '', h)
    h = re.sub(r'<input[^>]*name="(?:[\w-]*nonce[\w-]*|_wp_http_referer|security)"[^>]*>', '', h)
    h = re.sub(r'action="[^"]*"', 'action="#"', h)
    h = h.replace('href="' + U[:-1] + '"', 'href="' + U + '"')
    h = re.sub(r'href="(%s[^"]*|#)"' % re.escape(U), link, h)
    if store: h = h.replace('</body>', '<script>' + store.group(1).strip() + '</script>{J}</body>')
    return h
def places(t):
    for a, j in ((U, lambda s: s), (U.replace('/', '\\/'), lambda s: s.replace('/', '\\/'))):
        up = re.escape(a) + re.escape(j('wp-content/uploads/')) + r'\d+' + re.escape(j('/')) + r'\d+' + re.escape(j('/')) + r'store-([\w-]+?)(?:-\d+x\d+)?\.webp'
        def pic(m):
            n = m.group(1); has = lambda x: os.path.exists(os.path.join(ROOT, 'assets/store', x + '.webp'))
            return '{P}' + j('assets/store/') + (n if has(n) else re.sub(r'-\d$', '', n)) + '.webp'
        t = re.sub(up, pic, t)
        t = t.replace(j(P), '{P}').replace(a, '{U}')
    return t
views = {k: places(tidy(v)) for k, v in views.items()}
css = {k: places(v) for k, v in css.items()}
text = json.dumps({'css': css, 'views': views}, ensure_ascii=False, separators=(',', ':'))
for bad in ('127.0.0.1', '/wp-content/uploads', '@example'):
    if bad in text: print('LEFT', bad, re.findall('.{60}' + re.escape(bad) + '.{60}', text)[:3])
missing = {f for f in re.findall(r'\{P\}(assets/[\w./-]+)', text.replace('\\/', '/')) if not os.path.exists(os.path.join(ROOT, f))}
if missing: print('MISSING', missing)
os.makedirs(OUT, exist_ok=True); open(os.path.join(OUT, KIT + '.json'), 'w').write(text)
print(KIT, len(text) // 1024, 'KB', {k: len(v) // 1024 for k, v in views.items()})
