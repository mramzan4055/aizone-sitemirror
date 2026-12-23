/**
 * v15.9.0: the easy Products screen. One list, one form.
 */
(function ($) {
    'use strict';
    const D = window.smwpProducts || {}, T = D.text || {}; D.pub = Number(D.pub); D.max = Number(D.max);
    const root = document.getElementById('smp'); if (!root) return;
    const h = (tag, attrs, ...kids) => {
        const n = document.createElement(tag);
        Object.entries(attrs || {}).forEach(([k, v]) => { if (v == null || v === false) return; if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (k === 'class') n.className = v; else if (k in n && k !== 'list' && typeof v !== 'string') n[k] = v; else n.setAttribute(k, v === true ? '' : v); });
        kids.flat().forEach(k => { if (k != null && k !== false) n.append(k); });
        return n;
    };
    const icon = d => { const s = h('span', { class: 'smp-i', 'aria-hidden': 'true' }); s.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="' + d + '"/></svg>'; return s; };
    const I = { plus: 'M12 5v14M5 12h14', x: 'm6 6 12 12M18 6 6 18', edit: 'm4 20 4-1L19 8l-3-3L5 16zM14 7l3 3', copy: 'M9 9h11v11H9zM5 15H4V4h11v1', eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z', bin: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5', back: 'M4 9h11a5 5 0 0 1 0 10H8M8 5 4 9l4 4', pic: 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15.5 9.5h.01', grip: 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01', star: 'm12 4 2.4 5 5.6.8-4 3.9 1 5.5-5-2.700-5 2.700 1-5.500-4-3.900 5.600-.8z' };
    const call = (what, more) => fetch(D.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(Object.assign({ action: 'smwp_products', nonce: D.nonce, do: what }, more)) }).then(r => r.text()).then(t => { let a = null; try { a = JSON.parse(t); } catch (e) { a = null; } if (a && a.success) return a.data || {}; throw new Error((a && a.data && a.data.message) || T.failed); }, () => { throw new Error(T.failed); });

    /* ---- Messages ---- */
    let note = null;
    function toast(text, opt) {
        opt = opt || {}; if (note) note.remove();
        note = h('div', { class: 'smp-toast' + (opt.bad ? ' is-bad' : ''), role: opt.bad ? 'alert' : 'status' }, h('span', {}, text), opt.act ? h('button', { type: 'button', onclick: () => { note.remove(); opt.do(); } }, opt.act) : null);
        (document.querySelector('dialog[open]') || document.body).append(note); const n = note; setTimeout(() => n.remove(), opt.act ? 8000 : 3500);
    }
    const bad = e => toast(e.message || T.failed, { bad: true });

    function media(many, done) {
        const f = wp.media({ title: T.pics, button: { text: T.use }, library: { type: 'image' }, multiple: many ? 'add' : false });
        const host = document.querySelector('dialog.smp-form[open]'); // WordPress's media window cannot lie above a modal dialog.
        if (host) { host.close('media'); f.on('close', () => host.showModal()); }
        f.on('select', () => done(f.state().get('selection').toJSON().map(a => ({ id: a.id, img: ((a.sizes || {}).medium || (a.sizes || {}).thumbnail || a).url }))));
        f.open();
    }

    /* ---- The list ---- */
    const ask = { word: '', cat: '', state: '', page: 1 }; let turn = 0;
    const list = h('div', { class: 'smp-list', 'aria-live': 'polite' }), more = h('button', { type: 'button', class: 'button smp-more', hidden: true, onclick: () => { ask.page++; load(true); } }, T.more), count = h('span', { class: 'smp-count' });
    const cats = h('select', { 'aria-label': T.cat, onchange: e => { ask.cat = e.target.value; load(); } });
    const fillCats = () => { const v = cats.value; cats.replaceChildren(h('option', { value: '' }, T.allcats), ...D.cats.map(c => h('option', { value: String(c[0]) }, c[1] + ' (' + c[2] + ')'))); cats.value = v; };
    fillCats(); let wait;
    const tabs = h('div', { class: 'smp-tabs', role: 'group' }, [['', T.all], ['deals', T.deals], ['low', T.low], ['hidden', T.hidden], ['bin', T.bin]].map(s => h('button', { type: 'button', 'aria-pressed': String(s[0] === ''), 'data-state': s[0], onclick: e => { ask.state = s[0]; tabs.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b === e.currentTarget))); load(); } }, s[1])));
    const tip = h('div', { class: 'smp-stocktip', hidden: true }, h('p', {}, T.stockhelp), D.warn && D.warn[2] ? h('label', {}, T.warnme + ' ', h('input', { type: 'number', min: '0', value: String(D.warn[0]), onchange: e => call('warn', { value: e.target.value }).then(() => toast(T.saved)).catch(bad) }), h('small', {}, T.warnto.replace('%s', D.warn[1]))) : null);
    const top = h('div', { class: 'smp-bar' }, h('input', { type: 'search', placeholder: T.search, 'aria-label': T.search, oninput: e => { clearTimeout(wait); wait = setTimeout(() => { ask.word = e.target.value; load(); }, 250); } }), cats, D.pub ? h('button', { type: 'button', class: 'button button-primary smp-add', onclick: () => form(null) }, icon(I.plus), T.add) : null), sub = h('div', { class: 'smp-sub' }, tabs, count); root.append(top, sub, tip, list, more);
    // What bulk.js needs to work on several products of this list.
    window.smwpShelf = { h, toast, bad, media, leave: ask4, D, T, load: () => load(), ask, list, root, top, sub, call, cats: r => { if (r && r.cats) { D.cats = r.cats; fillCats(); } return D.cats; } };
    /** Changes that are not saved: stay, or leave them. */
    function ask4(d, end) {
        const q = h('dialog', { class: 'smp-ask' }, h('h3', {}, T.leave), h('p', {}, T.leavetext), h('div', { class: 'smp-both' }, h('button', { type: 'button', class: 'button button-primary', onclick: () => q.close() }, T.stay), h('button', { type: 'button', class: 'button', onclick: () => { q.close(); end(); } }, T.leaveyes)));
        q.addEventListener('close', () => q.remove()); d.append(q); q.showModal();
    }
    const pickable = p => window.smwpBulk && ask.state !== 'bin' ? window.smwpBulk.wrap(p, line(p)) : line(p);

    function load(add) {
        if (!add) ask.page = 1; const me = ++turn; list.classList.add('is-busy');
        const shelf = ask.state === 'stock'; tip.hidden = !shelf; root.classList.toggle('is-stock', shelf);
        return call('list', shelf ? Object.assign({}, ask, { state: 'shown', shelf: 1 }) : ask).then(d => {
            if (me !== turn) return; list.classList.remove('is-busy'); if (!add) { list.textContent = ''; if (window.smwpBulk) window.smwpBulk.clear(); }
            d.list.forEach(p => list.append(shelf ? shelfRow(p) : pickable(p))); if (window.smwpBulk) window.smwpBulk.fresh(shelf || ask.state === 'bin' ? 0 : d.total); count.textContent = d.total; more.hidden = !d.more;
            if (!list.children.length) { const empty = !ask.word && !ask.cat && !ask.state; list.append(h('div', { class: 'smp-none' }, h('p', {}, empty ? T.first : T.none), empty && D.pub ? h('button', { type: 'button', class: 'button button-primary', onclick: () => form(null) }, T.add) : null)); }
        }).catch(e => { list.classList.remove('is-busy'); bad(e); });
    }
    /* ---- Stock is one box everywhere: empty = no limit, 0 = sold out ---- */
    const box = (v, label, fn, more) => { const i = h('input', Object.assign({ type: 'number', min: '0', class: 'smp-qty', placeholder: T.nolimit, value: v === 'in' ? '' : v === 'out' ? '0' : String(v), 'aria-label': label }, more)); const paint = () => { i.classList.toggle('is-none', i.value !== '' && +i.value <= 0); i.classList.toggle('is-low', +i.value > 0 && D.warn && +i.value <= D.warn[0]); }; paint(); i.addEventListener('input', paint); if (fn) i.addEventListener('change', () => fn(i.value, i)); return i; };
    function shelfRow(p) {
        let row = null;
        const send = (id, more, from) => { row.classList.add('is-busy'); return call('stock', Object.assign({ id: id }, more)).then(d => { const all = [...row.querySelectorAll('input')], at = all.indexOf(document.activeElement), n = shelfRow(d); row.replaceWith(n); if (at >= 0) (n.querySelectorAll('input')[at] || n.querySelector('input')).focus(); n.classList.add('is-ok'); toast(T.saved); }).catch(e => { row.classList.remove('is-busy'); bad(e); if (from) from.focus(); }); };
        const one = it => { const name = [p.name, it.name].filter(Boolean).join(', '), i = box(it.left, T.howmany + ': ' + name, (v, n) => send(it.id, { value: v, seen: it.left }, n)); return it.name ? h('label', {}, h('span', {}, it.name), i) : i; };
        const many = p.items.length > 1 || (p.items[0] && p.items[0].name);
        row = h('article', { class: 'smp-shelf' + (many ? ' is-many' : '') }, p.img ? h('img', { src: p.img, alt: '' }) : icon(I.pic), h('button', { type: 'button', onclick: () => open(p.id) }, p.name || '#' + p.id), p.shared != null ? one({ id: p.id, name: '', left: p.shared }) : many ? h('div', { class: 'smp-shelf__all' }, p.items.map(one)) : p.items.map(one));
        return row;
    }
    function line(p) {
        const gone = p.state === 'trash', simple = p.type === 'simple' && !p.deal; // The price of a deal is written in the deal.
        let row = null; const again = d => { const n = line(d.row); row.replaceWith(n); return n; };
        const send = (more, input) => { row.classList.add('is-busy'); return call('quick', Object.assign({ id: p.id }, more)).then(d => { again(d).classList.add('is-ok'); toast(T.saved); }).catch(e => { row.classList.remove('is-busy'); bad(e); if (input) input.focus(); }); };
        const num = (label, v) => h('label', { class: 'smp-num' }, h('small', {}, label), h('input', { type: 'text', inputmode: 'decimal', value: String(v), 'aria-label': label + ': ' + p.name, onchange: e => send({ price: money[0].querySelector('input').value, sale: money[1].querySelector('input').value }, e.target) }));
        const money = simple && !gone ? [num(T.price, p.price), num(T.sale, p.sale)] : [h('div', { class: 'smp-num is-text' }, h('small', {}, T.price), h('span', {}, simple || p.deal ? D.money + p.price : p.price)), h('div', { class: 'smp-num is-text' }, p.deal && p.sale !== '' ? [h('small', {}, T.sale), h('span', {}, D.money + p.sale)] : null)];
        const stock = simple && !gone ? h('label', { class: 'smp-num' }, h('small', {}, T.stock), box(p.stock, T.stock + ': ' + p.name, (v, n) => send({ stock: v, seen: p.stock }, n))) : h('div', { class: 'smp-num is-text' }, h('small', {}, T.stock), h('span', {}, typeof p.stock === 'number' ? String(p.stock) : p.stock === 'in' ? T.in : T.outof));
        const btn = (ic, label, fn, cls) => h('button', { type: 'button', class: 'smp-ib ' + (cls || ''), title: label, 'aria-label': label + ': ' + p.name, onclick: fn }, icon(ic));
        row = h('article', { class: 'smp-row' + (p.state === 'publish' ? '' : ' is-hidden') },
            h('button', { type: 'button', class: 'smp-pic', disabled: gone, title: T.change, 'aria-label': T.change + ': ' + p.name, onclick: () => media(false, a => a[0] && send({ pic: a[0].id })) }, p.img ? h('img', { src: p.img, alt: '' }) : icon(I.pic), h('span', {}, icon(I.pic))),
            h('div', { class: 'smp-name' }, gone ? h('b', {}, p.name) : h('button', { type: 'button', onclick: () => open(p.id) }, p.name || '#' + p.id), h('small', {}, [p.deal, p.cats, p.n ? p.n + ' ' + T.choices : ''].filter(Boolean).join(' · '))),
            money, stock,
            gone ? h('span') : h('label', { class: 'smp-switch', title: T.show }, h('input', { type: 'checkbox', role: 'switch', checked: p.state === 'publish', 'aria-label': T.show + ': ' + p.name, onchange: e => send({ show: e.target.checked ? 1 : '' }) }), h('i')),
            h('div', { class: 'smp-acts' }, gone ? h('button', { type: 'button', class: 'button', onclick: () => call('restore', { id: p.id }).then(() => { row.remove(); toast(T.saved); }).catch(bad) }, T.restore) : [btn(I.edit, T.editb, () => open(p.id)), D.pub ? btn(I.copy, T.copy, () => call('copy', { id: p.id }).then(d => { toast(T.copied); return load().then(() => open(d.id)); }).catch(bad)) : null, h('a', { class: 'smp-ib', href: p.url, target: '_blank', rel: 'noopener', title: T.view, 'aria-label': T.view + ': ' + p.name }, icon(I.eye)), btn(I.bin, T.remove, () => { row.classList.add('is-busy'); call('trash', { id: p.id }).then(() => { const box = row.closest('.smo-pick') || row, next = box.nextSibling, tick = box.querySelector(':scope>label:first-child input:checked'); if (tick && box !== row) tick.click(); box.remove(); toast(T.removed, { act: T.undo, do: () => call('restore', { id: p.id }).then(() => { row.classList.remove('is-busy'); if (next && next.isConnected) next.before(box); else list.append(box); }).catch(bad) }); }).catch(e => { row.classList.remove('is-busy'); bad(e); }); }, 'is-bin')]));
        return row;
    }
    const open = id => call('get', { id: id }).then(p => p.deal ? window.smwpDeals.open(p.id) : form(p)).catch(bad);

    /* ---- The form ---- */
    function form(p) {
        const isNew = !p;
        p = p || { id: 0, ok: true, name: '', regular: '', sale: '', stock: 'in', state: 'publish', sku: '', catids: [], pics: [], short: '', desc: '', points: '', specs: [], kinds: [], combos: [], with: [] };
        let dirty = false; const touch = () => { dirty = true; };
        const F = { pics: p.pics.slice(), kinds: p.kinds.map(k => ({ slug: k.slug, label: k.label, first: k.first, values: k.values.map(v => Object.assign({}, v)) })), specs: p.specs.map(r => r.slice()), with: p.with.slice(), cats: new Set(p.catids) };
        const combo = new Map(p.combos.map(c => [c.set.join('|'), Object.assign(c, { seen: c.stock })]));
        // A picture that every combination of one value shares belongs to the value.
        F.kinds.forEach((k, i) => { const per = k.values.map(v => new Set(p.combos.filter(c => c.set[i] === v.name).map(c => c.pic))); if (per.every(s => s.size === 1) && new Set(per.map(s => [...s][0])).size > 1 && !F.kinds.some(x => x.values.some(v => v.pic))) k.values.forEach(v => { const c = p.combos.find(c => c.set[i] === v.name); v.pic = c.pic; v.img = c.img; }); });

        const field = (label, input, hint) => h('label', { class: 'smp-f' }, h('span', {}, label), input, hint ? h('small', {}, hint) : null);
        const card = (title, hint, ...kids) => h('section', { class: 'smp-card' }, h('h3', {}, title), hint ? h('p', { class: 'smp-hint' }, hint) : null, ...kids);
        const text = (v, more) => h('input', Object.assign({ type: 'text', value: v == null ? '' : String(v), oninput: touch }, more));

        /* pictures */
        const pics = h('div', { class: 'smp-pics' }); let drag = -1;
        const move = (a, b) => { if (b < 0 || b >= F.pics.length || a === b) return; F.pics.splice(b, 0, F.pics.splice(a, 1)[0]); touch(); drawPics(); };
        function drawPics() {
            pics.replaceChildren(...F.pics.map((x, i) => h('figure', { draggable: true, tabindex: 0, 'aria-label': T.pic + ' ' + (i + 1), ondragstart: e => { drag = i; e.dataTransfer.effectAllowed = 'move'; }, ondragover: e => { e.preventDefault(); e.currentTarget.classList.add('is-over'); }, ondragleave: e => e.currentTarget.classList.remove('is-over'), ondrop: e => { e.preventDefault(); if (drag >= 0) move(drag, i); drag = -1; }, onkeydown: e => { if (e.target !== e.currentTarget) return; if (e.key === 'ArrowLeft') move(i, i - 1); if (e.key === 'ArrowRight') move(i, i + 1); } }, h('img', { src: x.img, alt: '', draggable: false }), i ? null : h('figcaption', {}, T.main),
                h('span', {}, i ? h('button', { type: 'button', title: T.left, 'aria-label': T.left, onclick: () => move(i, i - 1) }, '‹') : null, h('button', { type: 'button', title: T.change, 'aria-label': T.change, onclick: () => media(false, a => { if (a[0]) { F.pics[i] = a[0]; touch(); drawPics(); } }) }, icon(I.pic)), h('button', { type: 'button', title: T.takeout, 'aria-label': T.takeout, onclick: () => { F.pics.splice(i, 1); touch(); drawPics(); } }, icon(I.x))))),
                h('button', { type: 'button', class: 'smp-addpic', onclick: () => media(true, a => { a.forEach(x => { if (!F.pics.some(y => y.id === x.id)) F.pics.push(x); }); touch(); drawPics(); }) }, icon(I.plus), T.addpics));
        }
        drawPics();

        /* name, price, category */
        const name = text(p.name, { required: true, maxlength: '200' }), price = text(p.regular, { inputmode: 'decimal' }), sale = text(p.sale, { inputmode: 'decimal' }), sku = text(p.sku), until = h('input', { type: 'date', value: p.until || '', oninput: touch });
        const stock = box(p.stock, T.howmany, null, { oninput: touch }), most = h('input', { type: 'number', min: '0', value: p.most || '', placeholder: D.most ? String(D.most) : T.nolimit, oninput: touch });
        const one = h('div', { class: 'smp-three' }, field(T.price + ' (' + D.money + ')', price), field(T.sale, sale), field(T.howmany, stock, T.stockhint));
        const catBox = h('div', { class: 'smp-cats' }), newCat = text('', { placeholder: T.newcat, 'aria-label': T.newcat, onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); addCat(); } } });
        const drawCats = () => catBox.replaceChildren(...D.cats.map(c => h('label', {}, h('input', { type: 'checkbox', checked: F.cats.has(c[0]), onchange: e => { touch(); if (e.target.checked) F.cats.add(c[0]); else F.cats.delete(c[0]); } }), h('span', {}, c[1].replace(/^(– )+/, m => '\u2003'.repeat(m.length / 2))))));
        const addCat = () => { const v = newCat.value.trim(); if (!v) return; call('cat', { name: v }).then(d => { D.cats = d.cats; F.cats.add(d.id); newCat.value = ''; touch(); drawCats(); fillCats(); }).catch(bad); };
        drawCats();

        /* choices */
        const kindBox = h('div'), comboBox = h('div');
        const names = () => F.kinds.filter(k => k.values.length);
        function sets() { return names().reduce((all, k) => all.flatMap(s => k.values.map(v => s.concat(v.name))), names().length ? [[]] : []); }
        function drawKinds() {
            kindBox.replaceChildren(...F.kinds.map((k, i) => {
                const known = D.kinds.find(x => x.slug === k.slug), isColour = k.slug === 'colour' || (known && known.values.some(v => v[1])), id = 'smp-v' + i;
                const add = v => { v = v.trim(); if (!v || k.values.some(x => x.name.toLowerCase() === v.toLowerCase())) return; const old = known && known.values.find(x => x[0].toLowerCase() === v.toLowerCase()); k.values.push({ name: old ? old[0] : v, dot: old ? old[1] : '', pic: 0, img: '' }); if (!k.first) k.first = k.values[0].name; touch(); drawKinds(); drawCombos(); const n = kindBox.querySelectorAll('.smp-new')[i]; if (n) n.focus(); };
                return h('div', { class: 'smp-kind' },
                    h('div', { class: 'smp-kind__top' }, h('b', {}, k.label), h('button', { type: 'button', class: 'smp-link', onclick: () => { F.kinds.splice(i, 1); touch(); drawKinds(); drawCombos(); } }, T.takeout)),
                    h('div', { class: 'smp-vals' }, k.values.map((v, j) => h('span', { class: 'smp-val' }, isColour ? h('input', { type: 'color', value: v.dot || '#cccccc', title: T.colour, 'aria-label': T.colour + ': ' + v.name, oninput: e => { v.dot = e.target.value; touch(); } }) : null,
                        h('button', { type: 'button', class: 'smp-vp', title: T.pic + '. ' + T.bycolour, 'aria-label': T.pic + ': ' + v.name, onclick: () => media(false, a => { if (!a[0]) return; F.kinds.forEach(x => { if (x !== k) x.values.forEach(y => { y.pic = 0; y.img = ''; }); }); v.pic = a[0].id; v.img = a[0].img; touch(); drawKinds(); }) }, v.img ? h('img', { src: v.img, alt: '' }) : icon(I.pic)), h('b', {}, v.name),
                        h('button', { type: 'button', class: 'smp-first', 'aria-pressed': String(k.first === v.name), title: T.start, 'aria-label': T.start + ': ' + v.name, onclick: () => { k.first = v.name; touch(); drawKinds(); } }, icon(I.star)),
                        h('button', { type: 'button', title: T.takeout, 'aria-label': T.takeout + ': ' + v.name, onclick: () => { k.values.splice(j, 1); if (k.first === v.name) k.first = (k.values[0] || {}).name || ''; touch(); drawKinds(); drawCombos(); } }, icon(I.x)))),
                    h('input', { type: 'text', class: 'smp-new', list: id, placeholder: T.value, 'aria-label': k.label + ': ' + T.value, onkeydown: e => { if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(e.target.value); } }, onchange: e => add(e.target.value) }), h('datalist', { id: id }, ((known || {}).values || []).filter(v => !k.values.some(x => x.name === v[0])).map(v => h('option', { value: v[0] })))));
            }), F.kinds.length < 3 ? adder() : '');
        }
        function adder() {
            const free = D.kinds.filter(k => !F.kinds.some(x => x.slug === k.slug)), own = text('', { placeholder: T.ownname, 'aria-label': T.ownname, hidden: true, onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); go(); } } });
            const pick = h('select', { 'aria-label': T.kindname, onchange: () => { own.hidden = pick.value !== '*'; if (!own.hidden) own.focus(); else go(); } }, h('option', { value: '' }, '+ ' + T.addkind), free.map(k => h('option', { value: k.slug }, k.label)), h('option', { value: '*' }, T.own + '…'));
            const go = () => { const k = free.find(x => x.slug === pick.value), label = k ? k.label : own.value.trim(); if (!label) return; F.kinds.push({ slug: k ? k.slug : '', label: label, first: '', values: [] }); touch(); drawKinds(); drawCombos(); const n = kindBox.querySelectorAll('.smp-new'); if (n.length) n[n.length - 1].focus(); };
            own.addEventListener('change', go);
            return h('div', { class: 'smp-both smp-adder' }, pick, own);
        }
        const get = s => { const key = s.join('|'); if (!combo.has(key)) { const near = combo.values().next().value; combo.set(key, { set: s, price: near ? near.price : price.value, sale: near ? near.sale : sale.value, stock: 'in', on: true, pic: 0 }); } const c = combo.get(key); c.set = s; return c; };
        function drawCombos() {
            const all = sets(); one.hidden = all.length > 0; comboBox.textContent = ''; if (!all.length) return;
            if (all.length > D.max) { comboBox.append(h('p', { class: 'smp-warn', role: 'alert' }, T.toomany)); return; }
            const cell = (c, k, label) => h('input', { type: 'text', inputmode: 'decimal', value: String(c[k]), 'aria-label': label + ': ' + c.set.join(', '), oninput: e => { c[k] = e.target.value; touch(); } });
            comboBox.append(h('div', { class: 'smp-kind__top' }, h('h4', {}, T.combos + ' (' + all.length + ')'), h('button', { type: 'button', class: 'smp-link', onclick: () => { const f = get(all[0]); all.forEach(s => { const c = get(s); c.price = f.price; c.sale = f.sale; }); touch(); drawCombos(); } }, T.same)),
                h('div', { class: 'smp-combos' }, h('table', {}, h('thead', {}, h('tr', {}, h('th', {}, ''), h('th', {}, T.price), h('th', {}, T.sale), h('th', {}, T.howmany), h('th', {}, T.offer))), h('tbody', {}, all.map(s => {
                    const c = get(s), num = box(c.stock === undefined ? 'in' : c.stock, T.howmany + ': ' + s.join(', '), null, { oninput: e => { c.stock = e.target.value; touch(); } });
                    const tr = h('tr', { class: c.on ? '' : 'is-off' }, h('th', { scope: 'row' }, s.join(' · ')), h('td', {}, cell(c, 'price', T.price)), h('td', {}, cell(c, 'sale', T.sale)), h('td', {}, num), h('td', {}, h('input', { type: 'checkbox', checked: c.on, 'aria-label': T.offer + ': ' + s.join(', '), onchange: e => { c.on = e.target.checked; tr.className = c.on ? '' : 'is-off'; touch(); } })));
                    return tr;
                })))));
        }
        if (p.ok) { drawKinds(); drawCombos(); }

        /* words */
        const short = h('textarea', { rows: '2', oninput: touch }); short.value = p.short;
        const points = h('textarea', { rows: '4', oninput: touch }); points.value = p.points;
        const desc = h('textarea', { id: 'smp-desc', rows: '10', oninput: touch }); desc.value = p.desc;
        const specBox = h('div', { class: 'smp-specs' });
        function drawSpecs(focus) {
            specBox.replaceChildren(...F.specs.map((r, i) => h('div', { class: r[1] === '' && r[0] !== '' ? 'is-head' : '' }, text(r[0], { placeholder: T.spec, 'aria-label': T.spec, oninput: e => { r[0] = e.target.value; touch(); } }), text(r[1], { placeholder: T.specv, 'aria-label': T.specv, oninput: e => { r[1] = e.target.value; touch(); e.target.parentElement.className = ''; }, onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); F.specs.splice(i + 1, 0, ['', '']); drawSpecs(i + 1); } } }), h('button', { type: 'button', class: 'smp-ib', title: T.takeout, 'aria-label': T.takeout, onclick: () => { F.specs.splice(i, 1); touch(); drawSpecs(); } }, icon(I.x)))), h('button', { type: 'button', class: 'button', onclick: () => { F.specs.push(['', '']); drawSpecs(F.specs.length - 1); } }, T.addrow));
            if (focus != null) specBox.children[focus].firstChild.focus();
        }
        drawSpecs();

        /* together */
        const withBox = h('div', { class: 'smp-with' }), found = h('div', { class: 'smp-found' }); let t2;
        const drawWith = () => withBox.replaceChildren(...F.with.map((x, i) => h('span', { class: 'smp-val' }, x.img ? h('img', { src: x.img, alt: '' }) : null, h('b', {}, x.name), h('button', { type: 'button', title: T.takeout, 'aria-label': T.takeout + ': ' + x.name, onclick: () => { F.with.splice(i, 1); touch(); drawWith(); } }, icon(I.x)))));
        const look = h('input', { type: 'search', placeholder: T.find, 'aria-label': T.find, oninput: e => { clearTimeout(t2); const w = e.target.value.trim(); if (!w) { found.textContent = ''; return; } t2 = setTimeout(() => call('list', { word: w, state: 'shown', page: 1 }).then(d => found.replaceChildren(...d.list.filter(x => x.id !== p.id && x.type === 'simple' && !x.deal).slice(0, 6).map(x => h('button', { type: 'button', onclick: () => { if (F.with.length < 3 && !F.with.some(y => y.id === x.id)) F.with.push(x); touch(); drawWith(); found.textContent = ''; look.value = ''; } }, x.img ? h('img', { src: x.img, alt: '' }) : null, x.name)))).catch(bad), 250); } });
        drawWith();

        const show = h('input', { type: 'checkbox', role: 'switch', checked: isNew || p.state === 'publish', onchange: touch });
        const save = h('button', { type: 'button', class: 'button button-primary', onclick: () => go(false) }, T.save), next = h('button', { type: 'button', class: 'button', onclick: () => go(true) }, T.savenew);
        const d = h('dialog', { class: 'smp-form sm-ui', 'aria-label': isNew ? T.add : T.edit },
            h('header', {}, h('h2', {}, isNew ? T.add : T.edit), h('label', { class: 'smp-switch' }, show, h('i'), h('span', {}, T.show)), h('button', { type: 'button', class: 'smp-ib', title: T.close, 'aria-label': T.close, onclick: () => leave() }, icon(I.x))),
            h('div', { class: 'smp-body' },
                p.ok ? null : h('p', { class: 'smp-warn' }, T.complex + ' ', h('a', { href: p.woo }, T.woo)),
                card(T.pics, T.picshint, pics),
                card(T.basics, '', field(T.name, name), p.ok ? one : null, h('div', { class: 'smp-three' }, field(T.most, most, T.mosthint)), p.ok ? field(T.until, until, T.untilhint) : null, h('div', { class: 'smp-f' }, h('span', {}, T.cat), catBox, h('div', { class: 'smp-both' }, newCat, h('button', { type: 'button', class: 'button', onclick: addCat }, T.addcat))), field(T.code, sku)),
                p.ok ? card(T.kinds, T.kindshint, kindBox, comboBox) : null,
                card(T.words, '', field(T.short, short), field(T.points, points), h('div', { class: 'smp-f' }, h('label', { for: 'smp-desc' }, h('span', {}, T.long)), desc)),
                card(T.specs, T.specshint, specBox),
                card(T.together, T.togetherhint, withBox, look, found)),
            h('footer', {}, isNew || p.woo ? null : null, p.woo ? h('a', { class: 'smp-link', href: p.woo }, T.woo) : h('span'), D.pub ? next : null, save));
        document.body.append(d); d.showModal();
        const ed = () => window.tinymce && tinymce.get('smp-desc');
        wp.editor.initialize('smp-desc', { tinymce: { toolbar1: 'formatselect,bold,italic,bullist,numlist,link,undo,redo', toolbar2: '', block_formats: 'Text=p;Heading=h3', height: 220, setup: e => { e.on('input change undo redo', () => { if (e.isDirty()) touch(); }); } }, quicktags: false, mediaButtons: false });
        const end = () => { wp.editor.remove('smp-desc'); d.close(); d.remove(); };
        function leave() {
            if (!dirty) { end(); return; }
            ask4(d, end);
        }
        d.addEventListener('cancel', e => { if (e.target !== d) return; e.preventDefault(); leave(); });
        window.addEventListener('beforeunload', e => { if (d.isConnected && dirty) { e.preventDefault(); e.returnValue = ''; } });
        function go(another) {
            const stop = (m, n) => { toast(m, { bad: true }); if (n) { n.focus(); n.scrollIntoView({ block: 'center' }); } };
            const use = names(), all = sets(); if (!name.value.trim()) return stop(T.noname, name);
            if (F.kinds.length !== use.length) return stop(T.novalue, kindBox.querySelector('.smp-new'));
            if (all.length > D.max) return stop(T.toomany, comboBox);
            const at = use.findIndex(k => k.values.some(v => v.pic));
            const lines = all.map(s => { const c = Object.assign({}, get(s)); if (at >= 0) c.pic = (use[at].values.find(v => v.name === s[at]) || {}).pic || 0; delete c.img; return c; });
            if (p.ok && (all.length ? !lines.some(c => c.on && String(c.price).trim()) : !price.value.trim())) return stop(T.noprice, all.length ? comboBox.querySelector('input') : price);
            const e = ed(); if (e && !e.isHidden()) e.save();
            const data = { id: p.id, name: name.value, regular: price.value, sale: sale.value, until: until.value, stock: stock.value, seen: p.stock, most: most.value, sku: sku.value, catids: [...F.cats], pics: F.pics.map(x => x.id), short: short.value, desc: desc.value, points: points.value, specs: F.specs, kinds: use, combos: lines, with: F.with.map(x => x.id), show: show.checked };
            save.disabled = next.disabled = true; d.classList.add('is-busy');
            call('save', { data: JSON.stringify(data) }).then(r => { D.kinds = r.kinds; D.cats = r.cats; fillCats(); dirty = false; end(); load().then(() => toast(T.saved, { act: T.view, do: () => window.open(r.row.url, '_blank', 'noopener') })); if (another) form(null); }).catch(x => { save.disabled = next.disabled = false; d.classList.remove('is-busy'); bad(x); });
        }
        if (isNew) name.focus();
    }
    if (D.view === 'stock') { ask.state = 'stock'; tabs.hidden = true; } else if (D.view === 'low') tabs.querySelectorAll('button').forEach(b => { const on = b.dataset.state === 'low'; b.setAttribute('aria-pressed', String(on)); if (on) ask.state = 'low'; });
    load().then(() => { if (Number(D.open)) open(D.open); else if (Number(D.fresh) && Number(D.pub)) form(null); });
})(jQuery);
