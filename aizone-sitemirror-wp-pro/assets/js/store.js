/**
 * v15.9.0: makes the shop parts smooth. Every part works without it: links,
 * forms and WooCommerce's own pages do the real work.
 */
(function ($) {
    'use strict';
    const S = window.smwpStore || {}, T = S.text || {}, still = matchMedia('(prefers-reduced-motion:reduce)').matches;
    const q = (s, r) => (r || document).querySelector(s), qa = (s, r) => Array.from((r || document).querySelectorAll(s));
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
    const arrow = d => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + (d < 0 ? 'm15 5-7 7 7 7' : 'm9 5 7 7-7 7') + '"/></svg>';
    const store = { get(k) { try { return JSON.parse(localStorage.getItem(k)) || []; } catch (e) { return []; } }, set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private window */ } } };
    const safe = u => { try { return new URL(u, location.href).origin === location.origin ? u : ''; } catch (e) { return ''; } };

    /* ---- Side panels ---- */
    function drawer(title, body, left) {
        const d = el('dialog', 'smx-drawer' + (left ? ' is-left' : '')), head = el('div', 'smx-drawer__head'), h = el('h2', '', title), x = el('button', 'smx-drawer__x', '×'), b = el('div', 'smx-drawer__body');
        x.type = 'button'; x.setAttribute('aria-label', T.close || 'Close'); d.setAttribute('aria-label', title);
        head.append(h, x); b.append(body); d.append(head, b); document.body.append(d);
        const close = () => { if (still) { d.close(); return; } d.classList.add('is-closing'); setTimeout(() => d.close(), 190); };
        x.onclick = close;
        d.addEventListener('click', e => { if (e.target === d) close(); });
        d.addEventListener('cancel', e => { e.preventDefault(); close(); });
        d.smx = { open() { d.classList.remove('is-closing'); d.showModal(); }, close: close };
        return d;
    }
    let side = null;
    function cart() {
        if (!side) { side = drawer(T.cart, el('div', 'widget_shopping_cart_content')); }
        $(document.body).trigger('wc_fragment_refresh');
        if (!side.open) side.smx.open();
    }
    document.addEventListener('click', e => {
        const a = e.target.closest('a.smwp-cart');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || location.pathname + location.search === new URL(a.href).pathname + new URL(a.href).search) return;
        e.preventDefault(); cart();
    });
    $(document.body).on('added_to_cart', (e, fragments, hash, $b) => {
        const bump = () => qa('.smwp-cart').forEach(c => { c.classList.remove('is-bump'); void c.offsetWidth; c.classList.add('is-bump'); });
        const card = $b && $b[0] && $b[0].closest('article'), img = card && q('.smx-media img', card), to = q('.smwp-cart');
        if (img && to && !still) {
            const a = img.getBoundingClientRect(), z = to.getBoundingClientRect(), c = img.cloneNode();
            c.removeAttribute('id'); Object.assign(c.style, { position: 'fixed', zIndex: 999, left: a.left + 'px', top: a.top + 'px', width: a.width + 'px', height: a.height + 'px', margin: 0, borderRadius: '16px', pointerEvents: 'none', objectFit: 'cover' });
            document.body.append(c);
            c.animate([{ transform: 'none', opacity: 1 }, { transform: 'translate(' + (z.left - a.left - a.width / 2 + 20) + 'px,' + (z.top - a.top - a.height / 2 + 20) + 'px) scale(.08)', opacity: .5 }], { duration: 620, easing: 'cubic-bezier(.5,-.1,.3,1)' }).onfinish = () => { c.remove(); bump(); };
        } else bump();
        if (!card || !still) setTimeout(cart, card ? 700 : 0);
    });

    /* ---- Search as you type ---- */
    qa('.smx-search').forEach(form => {
        const input = q('input[type=search]', form), list = q('.smx-search__list', form); let timer, last = '', at = -1, ask = null;
        const hide = () => { list.hidden = true; at = -1; input.removeAttribute('aria-activedescendant'); };
        input.setAttribute('role', 'combobox'); input.setAttribute('aria-expanded', 'false');
        const show = (items, word) => {
            list.textContent = '';
            items.forEach((p, i) => {
                const a = el('a'), url = safe(p.permalink); if (!url) return;
                a.href = url; a.id = 'smx-s' + i;
                const im = p.images && p.images[0]; if (im) { const n = el('img'); n.src = im.thumbnail; n.alt = ''; a.append(n); }
                const box = el('span'), m = p.prices || {}, amount = (Number(m.price) / Math.pow(10, m.currency_minor_unit || 0)).toLocaleString(undefined, { minimumFractionDigits: 0 });
                const name = el('b'); name.innerHTML = p.name.replace(/<[^>]*>/g, ''); box.append(name, el('small', '', (m.currency_prefix || '') + amount + (m.currency_suffix || ''))); a.append(box); list.append(a);
            });
            if (items.length) { const all = el('a', 'is-all', T.all); all.href = S.shop + (S.shop.includes('?') ? '&' : '?') + 's=' + encodeURIComponent(word); list.append(all); } else list.append(el('p', '', T.nothing));
            list.hidden = false; at = -1; input.setAttribute('aria-expanded', 'true');
        };
        input.addEventListener('input', () => {
            clearTimeout(timer); const word = input.value.trim();
            if (word.length < 2) { hide(); last = ''; return; }
            timer = setTimeout(() => {
                if (word === last) { list.hidden = false; return; }
                last = word; if (ask) ask.abort(); ask = new AbortController();
                fetch(S.api + (S.api.includes('?') ? '&' : '?') + 'per_page=6&search=' + encodeURIComponent(word), { signal: ask.signal }).then(r => r.ok ? r.json() : Promise.reject()).then(r => { if (word === input.value.trim()) show(r, word); }).catch(() => {});
            }, 220);
        });
        input.addEventListener('focus', () => { if (last && last === input.value.trim() && list.children.length) list.hidden = false; });
        input.addEventListener('keydown', e => {
            const links = qa('a', list);
            if (e.key === 'Escape') { hide(); return; }
            if (list.hidden || !links.length) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); at = (at + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length; links.forEach((l, i) => l.classList.toggle('is-on', i === at)); links[at].scrollIntoView({ block: 'nearest' }); if (links[at].id) input.setAttribute('aria-activedescendant', links[at].id); }
            if (e.key === 'Enter' && at >= 0) { e.preventDefault(); links[at].click(); }
        });
        document.addEventListener('click', e => { if (!form.contains(e.target)) hide(); });
    });

    /* ---- Header gets smaller while scrolling down ---- */
    const head = q('.ais-s-store-head');
    if (head) { let y = scrollY; addEventListener('scroll', () => { const d = scrollY - y; if (Math.abs(d) < 12) return; const strip = q('.ais-s-store-head [data-part=strip]'); head.style.setProperty('--smx-strip', (strip ? strip.offsetHeight + 1 : 0) + 'px'); head.classList.toggle('is-down', d > 0 && scrollY > 260); y = scrollY; }, { passive: true }); }

    /* ---- Banners ---- */
    qa('[data-smx-slides]').forEach(box => {
        const track = box.firstElementChild, slides = Array.from(track.children); if (slides.length < 2) { slides.forEach(s => s.classList.add('is-seen')); return; }
        const nav = el('div', 'smx-slides-nav'), dots = slides.map((s, i) => { const b = el('button'); b.type = 'button'; b.append(el('i')); b.setAttribute('aria-label', String(i + 1) + ' / ' + slides.length); b.onclick = () => go(i, true); nav.append(b); return b; });
        let at = 0, timer = null, stopped = still;
        const go = (i, hand) => { if (hand) stop(); at = (i + slides.length) % slides.length; track.scrollTo({ left: slides[at].offsetLeft - track.offsetLeft, behavior: still ? 'auto' : 'smooth' }); };
        const run = () => { clearInterval(timer); if (!stopped) timer = setInterval(() => go(at + 1), 5500); };
        const stop = () => { stopped = true; clearInterval(timer); };
        [-1, 1].forEach(d => { const b = el('button', 'smx-go ' + (d < 0 ? 'is-prev' : 'is-next')); b.type = 'button'; b.innerHTML = arrow(d); b.setAttribute('aria-label', d < 0 ? '←' : '→'); b.onclick = () => go(at + d, true); box.append(b); });
        box.append(nav);
        const watch = new IntersectionObserver(es => es.forEach(e => { e.target.classList.toggle('is-seen', e.isIntersecting); if (e.isIntersecting) { at = slides.indexOf(e.target); dots.forEach((b, i) => b.setAttribute('aria-current', String(i === at))); } }), { root: track, threshold: .55 });
        slides.forEach(s => watch.observe(s));
        box.addEventListener('pointerenter', () => clearInterval(timer)); box.addEventListener('pointerleave', run);
        box.addEventListener('focusin', () => clearInterval(timer)); box.addEventListener('focusout', run); track.addEventListener('touchstart', stop, { passive: true });
        document.addEventListener('visibilitychange', () => document.hidden ? clearInterval(timer) : run());
        run();
    });

    /* ---- Sliding rows ---- */
    function rows(root) {
        qa('.smx-row', root).forEach(row => {
            if (row.parentElement.classList.contains('smx-rowbox')) return;
            const box = el('div', 'smx-rowbox'); row.before(box); box.append(row);
            const b = [-1, 1].map(d => { const n = el('button', 'smx-go ' + (d < 0 ? 'is-prev' : 'is-next')); n.type = 'button'; n.innerHTML = arrow(d); n.setAttribute('aria-label', d < 0 ? '←' : '→'); n.onclick = () => row.scrollBy({ left: d * row.clientWidth * .85, behavior: still ? 'auto' : 'smooth' }); box.append(n); return n; });
            const see = () => { b[0].disabled = Math.abs(row.scrollLeft) < 8; b[1].disabled = Math.abs(row.scrollLeft) + row.clientWidth > row.scrollWidth - 8; };
            row.addEventListener('scroll', see, { passive: true }); new ResizeObserver(see).observe(row); see();
        });
    }
    rows(document);
    if (!still && 'IntersectionObserver' in window) {
        const rise = new IntersectionObserver(es => es.forEach(e => { if (!e.isIntersecting) return; rise.unobserve(e.target); Array.from(e.target.children).slice(0, 8).forEach((c, i) => { c.style.animationDelay = i * 45 + 'ms'; c.classList.add('smx-rise'); c.addEventListener('animationend', () => { c.classList.remove('smx-rise'); c.style.animationDelay = ''; }, { once: true }); }); }), { rootMargin: '0px 0px -8% 0px' });
        qa('.smx-row .smx-loop,.smx-cats,.smx-quad').forEach(n => { if (n.getBoundingClientRect().top > innerHeight) rise.observe(n); });
    }

    /* ---- Saved items ---- */
    const KEY = 'smwp-saved', saved = () => store.get(KEY);
    function hearts() {
        const ids = saved().map(x => x.id);
        qa('.smx-heart').forEach(b => { let i; try { i = JSON.parse(b.dataset.item); } catch (e) { return; } b.setAttribute('aria-pressed', String(ids.includes(i.id))); });
        qa('.smx-saved__n').forEach(n => { n.textContent = ids.length; n.hidden = !ids.length; });
    }
    let list = null;
    function drawSaved() {
        const box = q('.smx-savedbox', list); box.textContent = '';
        if (!saved().length) { box.append(el('p', '', T.none)); return; }
        const ul = el('ul', 'smx-savedlist');
        saved().forEach(p => { const url = safe(p.url); if (!url) return; const li = el('li'), a = el('a', '', p.name), im = el('img'), x = el('button', '', '×'); a.href = url; if (safe(p.img)) { im.src = p.img; im.alt = ''; li.append(im); } x.type = 'button'; x.setAttribute('aria-label', T.unsave + ': ' + p.name); x.onclick = () => { store.set(KEY, saved().filter(s => s.id !== p.id)); hearts(); drawSaved(); }; li.append(a, el('small', '', p.price), x); ul.append(li); });
        box.append(ul);
    }
    document.addEventListener('click', e => {
        const b = e.target.closest('.smx-heart');
        if (b) {
            e.preventDefault(); const p = JSON.parse(b.dataset.item), has = saved().some(s => s.id === p.id);
            store.set(KEY, has ? saved().filter(s => s.id !== p.id) : [p].concat(saved()).slice(0, 60)); b.classList.remove('is-pop'); void b.offsetWidth; b.classList.add('is-pop'); hearts(); return;
        }
        if (e.target.closest('.smx-saved')) { if (!list) list = drawer(T.saved, el('div', 'smx-savedbox')); drawSaved(); list.smx.open(); }
    });
    hearts(); addEventListener('storage', hearts); addEventListener('pageshow', hearts);

    /* ---- Recently viewed ---- */
    const SEEN = 'smwp-seen', seen = store.get(SEEN).filter(p => !S.view || p.id !== S.view.id);
    qa('.smx-recent').forEach(box => {
        if (!seen.length) return; const loop = q('.smx-loop', box);
        seen.slice(0, 12).forEach(p => { const url = safe(p.url); if (!url) return; const a = el('article'), m = el('a', 'smx-media'), b = el('div', 'smx-body'), h = el('h3'), l = el('a', '', p.name); m.href = l.href = url; m.tabIndex = -1; m.setAttribute('aria-hidden', 'true'); if (safe(p.img)) { const im = el('img'); im.src = p.img; im.alt = ''; im.loading = 'lazy'; m.append(im); } h.append(l); b.append(h, el('div', 'smx-price', p.price)); a.append(m, b); loop.append(a); });
        box.hidden = false; rows(box);
    });
    if (S.view) store.set(SEEN, [S.view].concat(seen).slice(0, 16));

    /* ---- Filters without a reload ---- */
    const form = q('.smx-filters-form'), main = q('.ais-s-store-list__main') || q('[data-part=products]');
    let wait = null, asking = null;
    function dual(root) {
        qa('.smx-price-range', root).forEach(r => {
            const lo = +r.dataset.lo, hi = +r.dataset.hi, step = +r.dataset.step, nums = qa('input[type=number]', r), two = el('div', 'smx-two');
            const s = nums.map(n => { const i = el('input'); i.type = 'range'; i.min = lo; i.max = hi; i.step = 1; i.value = n.value; i.setAttribute('aria-label', n.parentElement.firstChild.textContent.trim()); two.append(i); return i; });
            const paint = () => { two.style.setProperty('--a', (nums[0].value - lo) / (hi - lo) * 100 + '%'); two.style.setProperty('--b', (nums[1].value - lo) / (hi - lo) * 100 + '%'); };
            s.forEach((i, k) => { i.addEventListener('input', () => { let v = +i.value; if (v !== lo && v !== hi) v = Math.round(v / step) * step; v = k ? Math.max(v, +nums[0].value) : Math.min(v, +nums[1].value); v = Math.min(hi, Math.max(lo, v)); nums[k].value = i.value = v; paint(); }); });
            nums.forEach((n, k) => n.addEventListener('input', () => { s[k].value = n.value; paint(); }));
            r.append(two); paint();
        });
    }
    function address() {
        const p = new URLSearchParams(), r = q('.smx-price-range', form);
        new FormData(form).forEach((v, k) => { if (v === '' || (k === 'min_price' && r && +v <= +r.dataset.lo) || (k === 'max_price' && r && +v >= +r.dataset.hi)) return; if (/^query_type_/.test(k) && !form.elements['filter_' + k.slice(11)].value) return; p.append(k, v); });
        const t = p.toString(); return form.action.split('?')[0] + (t ? '?' + t : '');
    }
    function load(url, push) {
        if (asking) asking.abort(); asking = new AbortController(); const box = q('.smx-list'); if (box) box.classList.add('is-busy');
        return fetch(url, { signal: asking.signal, credentials: 'same-origin' }).then(r => r.ok || r.status === 404 ? r.text() : Promise.reject()).then(t => {
            const doc = new DOMParser().parseFromString(t, 'text/html'), now = q('.ais-s-store-list__main', doc) || q('[data-part=products]', doc);
            if (!now) { location.href = url; return; }
            const swap = () => { main.innerHTML = now.innerHTML; const f = q('.smx-filters-form', doc); if (f && !form.contains(document.activeElement)) { form.innerHTML = f.innerHTML; form.action = f.getAttribute('action'); dual(form); } document.title = doc.title; ready(); hearts(); };
            if (push) history.pushState({ smx: 1 }, '', url);
            if (document.startViewTransition && !still) document.startViewTransition(swap); else swap();
            const top = main.getBoundingClientRect().top + scrollY - (head ? head.offsetHeight : 0) - 14; if (scrollY > top + 200) scrollTo({ top: top, behavior: still ? 'auto' : 'smooth' });
        }).catch(e => { if (!e || e.name !== 'AbortError') location.href = url; });
    }
    let panel = null, place = null;
    function ready() {
        const bar = q('.smx-shop-bar'), chipsAt = q('.smx-list') || q('.woocommerce-info', main);
        if (bar && form && !q('.smx-filter-open', bar)) {
            const b = el('button', 'smx-filter-open', T.filters); b.type = 'button';
            b.onclick = () => { if (!panel) { place = form.parentElement; panel = drawer(T.filters, el('div'), true); panel.addEventListener('close', () => place.append(form)); const go = el('button', 'smx-apply', T.show); go.type = 'button'; go.style.margin = '0'; const foot = el('div'); foot.style.cssText = 'padding:12px 16px;border-top:1px solid #e4e8e6'; go.onclick = () => panel.smx.close(); foot.append(go); panel.append(foot); } q('.smx-drawer__body', panel).append(form); panel.smx.open(); };
            bar.append(b);
        }
        if (form && chipsAt && !q('.smx-chips', main)) {
            const box = el('div', 'smx-chips'), u = new URL(location.href), add = (text, change) => { const a = el('a', '', text + ' ×'), n = new URL(u); change(n.searchParams); n.searchParams.delete('paged'); a.href = n; a.dataset.smxGo = '1'; box.append(a); };
            u.searchParams.forEach((v, k) => { if (/^filter_/.test(k)) v.split(',').forEach(x => { const i = q('input[data-filter="' + CSS.escape(k.slice(7)) + '"][value="' + CSS.escape(x) + '"]', form); if (i) add(i.parentElement.textContent.trim(), p => { const rest = v.split(',').filter(y => y !== x); if (rest.length) p.set(k, rest.join(',')); else { p.delete(k); p.delete('query_type_' + k.slice(7)); } }); }); if (/^smx_(sale|stock)$/.test(k)) add(form.elements[k].parentElement.textContent.trim(), p => p.delete(k)); });
            const a = u.searchParams.get('min_price'), b = u.searchParams.get('max_price'); if (a || b) add((a ? '≥ ' + (+a).toLocaleString() : '') + (a && b ? ' · ' : '') + (b ? '≤ ' + (+b).toLocaleString() : ''), p => { p.delete('min_price'); p.delete('max_price'); });
            if (box.children.length) chipsAt.before(box);
        }
        const sort = q('.woocommerce-ordering select', main); if (sort && form) { sort.onchange = e => { e.stopPropagation(); const u = new URL(location.href); u.searchParams.set('orderby', sort.value); u.searchParams.delete('paged'); load(u.href.replace(/\/page\/\d+/, ''), true).then(() => { const h = form.elements.orderby; if (h) h.value = new URL(location.href).searchParams.get('orderby'); }); }; $(sort).closest('form').off('change'); }
    }
    if (form && main) {
        form.classList.add('is-live'); dual(form); ready();
        const later = ms => { clearTimeout(wait); wait = setTimeout(() => load(address(), true), ms); };
        form.addEventListener('change', e => { const k = e.target.dataset.filter; if (k) form.elements['filter_' + k].value = qa('input[data-filter="' + CSS.escape(k) + '"]:checked', form).map(i => i.value).join(','); later(e.target.type === 'checkbox' ? 60 : 250); });
        form.addEventListener('submit', e => { e.preventDefault(); load(address(), true); });
        document.addEventListener('click', e => { const a = e.target.closest('[data-smx-go],.smx-filters-head a,.ais-s-store-list nav.woocommerce-pagination a'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); if (panel && panel.open) panel.smx.close(); load(a.href, true); });
        history.replaceState({ smx: 1 }, ''); addEventListener('popstate', e => { if (e.state && e.state.smx) load(location.href, false); });
    }

    /* ---- Product page ---- */
    const buy = q('.ais-s-store-product form.cart');
    if (buy) {
        const add = q('.single_add_to_cart_button', buy), now = q('.smx-buy', buy);
        buy.addEventListener('submit', e => {
            if (!window.fetch || (e.submitter && e.submitter.classList.contains('smx-buy')) || (add && add.classList.contains('disabled'))) return;
            e.preventDefault(); const d = new FormData(buy); if (add && add.name && !d.has(add.name)) d.append(add.name, add.value); add.classList.add('is-busy'); add.disabled = true;
            fetch(buy.action || location.href, { method: 'POST', body: d, credentials: 'same-origin' }).then(r => r.text()).then(t => {
                const doc = new DOMParser().parseFromString(t, 'text/html'), err = q('.woocommerce-error', doc); add.disabled = false; add.classList.remove('is-busy');
                if (err) { const n = el('p', 'smx-off', err.textContent.trim()); n.setAttribute('role', 'alert'); qa('.smx-off[role]', buy.parentElement).forEach(x => x.remove()); buy.after(n); return; }
                $(document.body).trigger('added_to_cart', [{}, '', $()]);
            }).catch(() => { add.disabled = false; buy.submit(); });
        });
        if (add) {
            const bar = el('div', 'smx-buybar'), a = el('button', '', add.textContent), b = el('button', '', now ? now.textContent : ''); a.type = b.type = 'button'; a.onclick = () => add.click(); b.onclick = () => now.click(); bar.append(a); if (now) bar.append(b); document.body.append(bar);
            new IntersectionObserver(es => es.forEach(x => bar.classList.toggle('is-on', !x.isIntersecting && x.boundingClientRect.top < 0))).observe(buy);
        }
    }
    // The picture grows from the card into the product page.
    const photo = q('.ais-s-store-product .woocommerce-product-gallery__image img'); if (photo) photo.style.viewTransitionName = 'smx-photo';
    document.addEventListener('click', e => { const a = e.target.closest('.smx-loop article a:not(.button)'), im = a && q('.smx-media img', a.closest('article')); if (im) { if (photo) photo.style.viewTransitionName = ''; im.style.viewTransitionName = 'smx-photo'; } }, true);
    addEventListener('pageshow', e => { if (e.persisted) { qa('.smx-media img').forEach(i => { i.style.viewTransitionName = ''; }); if (photo) photo.style.viewTransitionName = 'smx-photo'; } });
})(jQuery);
