/* Static forms require a separately configured provider or backend. */
(() => {
  // Directory URLs stay clean on HTTP. Opening an extracted ZIP from disk needs a filename.
  if (location.protocol === 'file:') document.querySelectorAll('a[href],area[href]').forEach(el => {
    const href = el.getAttribute('href');
    if (!/^\.{1,2}\//.test(href)) return;
    const url = new URL(href, location.href);
    if (url.protocol === 'file:' && url.pathname.endsWith('/')) { url.pathname += 'index.html'; el.href = url.href; }
  });
  window.addEventListener('submit', event => {
    if (event.target.matches('[data-sitemirror-search]')) {
      event.preventDefault();
      event.stopImmediatePropagation();
      const form = event.target, url = new URL(form.getAttribute('action'), location.href);
      url.searchParams.set('q', String(new FormData(form).get('q') || '').slice(0, 200));
      if (url.origin === location.origin) location.assign(url.href);
      return;
    }
    if (event.target.matches('[data-sitemirror-static-form]')) {
      event.preventDefault();
      event.stopImmediatePropagation();
      let note = event.target.querySelector('[data-sitemirror-form-note]');
      if (!note) {
        note = document.createElement('p');
        note.setAttribute('data-sitemirror-form-note', '');
        note.setAttribute('role', 'status');
        event.target.append(note);
      }
      if (event.target.matches('form.cart, .variations_form, [action*="add-to-cart"]')) {
        // A folder of pages has no cart. Where the shop itself still runs, this product can be ordered there.
        note.textContent = 'This is a copy of the shop, so it cannot take orders. ';
        const home = document.querySelector('link[rel="canonical"]')?.href;
        if (home && /^https?:/.test(home) && new URL(home).origin !== location.origin) {
          const go = document.createElement('a');
          go.href = home; go.textContent = 'Order it in the online shop';
          note.append(go);
        }
      } else note.textContent = 'This form is unavailable on the static copy. Please use the listed contact details.';
    }
  }, true);

  // Fallback only for dependencies that the exporter successfully localized.
  const local = value => {
    if (!value) return false;
    try { const url = new URL(value, location.href); return url.origin === location.origin && /\/assets\/(?:media|fonts)\/(?:[a-z0-9_-]+-[a-f0-9]{12}|[a-f0-9]{32})\.[a-z0-9]+$/.test(url.pathname.toLowerCase()); }
    catch { return false; }
  };
  const promote = el => {
    const src = ['data-src', 'data-lazy-src', 'data-lazyload', 'data-rocket-src', 'data-original'].map(a => el.getAttribute(a)).find(local);
    if (src && el.tagName === 'IMG') { el.setAttribute('src', src); el.classList.remove('lazyload'); el.classList.add('lazyloaded'); }
    const set = el.getAttribute('data-srcset') || el.getAttribute('data-lazy-srcset');
    if (set && ['IMG', 'SOURCE'].includes(el.tagName) && set.split(',').every(item => local(item.trim().split(/\s+/)[0]))) el.setAttribute('srcset', set);
    const background = el.getAttribute('data-bg') || el.getAttribute('data-background-image');
    if (background && (!el.style.backgroundImage || el.style.backgroundImage === 'none')) {
      const raw = /^url\(["']?(.*?)["']?\)$/i.exec(background.trim());
      const image = raw ? raw[1] : background;
      if (local(image)) el.style.backgroundImage = `url("${image.replace(/["\\]/g, '\\$&')}")`;
    }
  };
  const candidates = document.querySelectorAll('img[data-src],img[data-lazy-src],img[data-lazyload],img[data-rocket-src],img[data-original],[data-srcset],[data-lazy-srcset],[data-bg],[data-background-image]');
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => { for (const entry of entries) if (entry.isIntersecting) { promote(entry.target); observer.unobserve(entry.target); } }, { rootMargin: '300px' });
    candidates.forEach(el => el.tagName === 'SOURCE' ? promote(el) : observer.observe(el));
  } else candidates.forEach(promote);
})();
