/** v15.16.0: products from a table, and changes to several at once. */
(function () {
    'use strict';
    const S = window.smwpShelf, B = window.smwpBulkData; if (!S || !B) return;
    ['part', 'rows', 'files'].forEach(k => { B[k] = Number(B[k]); }); // WordPress hands numbers over as text.
    const { h, toast, bad, D } = S, T = B.text, put = (t, ...a) => { let i = 0; return t.replace(/%(?:(\d)\$)?[ds]/g, (m, n) => a[n ? n - 1 : i++]); };
    const call = (what, data, more) => fetch(D.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(Object.assign({ action: 'smwp_bulk', nonce: D.nonce, do: what, data: JSON.stringify(data || {}) }, more)) }).then(r => r.text()).then(t => { let a = null; try { a = JSON.parse(t); } catch (e) { a = null; } if (a && a.success) return a.data || {}; throw new Error((a && a.data && a.data.message) || S.T.failed); }, () => { throw new Error(S.T.failed); });
    const btn = (t, f, main) => h('button', { type: 'button', class: 'button' + (main ? ' button-primary' : ''), onclick: f }, t);
    const undo = async () => { try { let n = 1; while (n) n = (await call('undo')).left; await S.load(); toast(T.undone); } catch (e) { bad(e); } };
    function win(title, body, foot, busy) {
        const x = h('button', { type: 'button', class: 'smp-ib', 'aria-label': T.close, title: T.close, onclick: () => { if (!busy()) d.close(); } }, '×');
        const d = h('dialog', { class: 'smp-form sm-ui smb-win', 'aria-label': title }, h('header', {}, h('h2', {}, title), x), h('div', { class: 'smp-body' }, body), foot);
        d.addEventListener('cancel', e => { if (e.target === d && busy()) e.preventDefault(); }); d.addEventListener('close', () => d.remove()); document.body.append(d); d.showModal(); return d;
    }

    /* ---- Reading files ---- */
    function csv(s) {
        s = s.replace(/^\ufeff/, ''); const line = s.split(/\r?\n/).find(x => x.trim()) || '', by = ['\t', ';', ','].map(c => [c, line.split(c).length]).sort((a, b) => b[1] - a[1])[0][0], out = [[]]; let c = '', q = false;
        const end = () => { out[out.length - 1].push(c.trim()); c = ''; };
        for (let i = 0; i < s.length; i++) { const x = s[i]; if (q) { if (x !== '"') c += x; else if (s[i + 1] === '"') { c += x; i++; } else q = false; } else if (x === '"' && !c) q = true; else if (x === by) end(); else if (x === '\n') { end(); out.push([]); } else if (x !== '\r') c += x; }
        end(); return out;
    }
    const words = buf => { const b = new Uint8Array(buf); if (b[0] === 0xff && b[1] === 0xfe) return new TextDecoder('utf-16le').decode(b); try { return new TextDecoder('utf-8', { fatal: true }).decode(b); } catch (e) { return new TextDecoder('windows-1252').decode(b); } };
    // An .xlsx file is a ZIP with XML inside. The browser can open both without help.
    async function xlsx(buf) {
        const v = new DataView(buf), u8 = new Uint8Array(buf), files = {}; let e = buf.byteLength - 22; while (e >= 0 && v.getUint32(e, true) !== 0x06054b50) e--; if (e < 0) throw new Error(T.few);
        for (let p = v.getUint32(e + 16, true), n = v.getUint16(e + 10, true); n--;) { const len = v.getUint16(p + 28, true); files[new TextDecoder().decode(u8.subarray(p + 46, p + 46 + len))] = [v.getUint16(p + 10, true), v.getUint32(p + 20, true), v.getUint32(p + 42, true)]; p += 46 + len + v.getUint16(p + 30, true) + v.getUint16(p + 32, true); }
        const xml = async name => { const f = files[name]; if (!f) return null; const at = f[2] + 30 + v.getUint16(f[2] + 26, true) + v.getUint16(f[2] + 28, true), raw = u8.subarray(at, at + f[1]); const t = f[0] ? await new Response(new Blob([raw]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).text() : new TextDecoder().decode(raw); return new DOMParser().parseFromString(t, 'text/xml'); };
        const all = (n, t) => [...n.getElementsByTagNameNS('*', t)], says = n => all(n, 't').filter(t => t.parentNode.localName !== 'rPh').map(t => t.textContent).join('');
        const shared = await xml('xl/sharedStrings.xml'), str = shared ? all(shared, 'si').map(says) : [], book = await xml('xl/workbook.xml'), rel = await xml('xl/_rels/workbook.xml.rels');
        const first = all(book, 'sheet').find(s => !/hidden/i.test(s.getAttribute('state') || '')), id = first && [...first.attributes].find(a => a.localName === 'id' && a.prefix), to = id && all(rel, 'Relationship').find(r => r.getAttribute('Id') === id.value); let path = to ? to.getAttribute('Target') : 'worksheets/sheet1.xml'; path = path[0] === '/' ? path.slice(1) : 'xl/' + path;
        const sheet = await xml(path); if (!sheet) throw new Error(T.few); const out = [];
        all(sheet, 'row').forEach((r, k) => { const line = []; all(r, 'c').forEach((c, j) => { const ref = (c.getAttribute('r') || '').replace(/\d/g, ''), col = ref ? [...ref].reduce((a, x) => a * 26 + x.charCodeAt(0) - 64, 0) - 1 : j, t = c.getAttribute('t'), val = all(c, 'v')[0]; if (col > 200) return; line[col] = t === 'inlineStr' ? says(c) : !val ? '' : t === 's' ? str[+val.textContent] || '' : t === 'e' ? '' : t || val.textContent === '' ? val.textContent : String(+(+val.textContent).toPrecision(12)); }); out[(+r.getAttribute('r') || k + 1) - 1] = Array.from(line, x => String(x == null ? '' : x).trim()); });
        return Array.from(out, x => x || []);
    }

    const RULES = [[/in stock\?|low stock|backorder|cost|purchase|buying|wholesale|supplier|date|position|tax|parent|^id$|^type$|published|featured|visib/, ''], [/sale|discount|offer|special|promo/, 'sale'], [/price|mrp|rate\b|amount/, 'price'], [/sku|code|article|model|barcode/, 'sku'], [/stock|qty|quantity|piece|pcs|inventory|how many/, 'stock'], [/categor|department|section|collection/, 'cat'], [/image|photo|picture|\bpics?\b|\bimg/, 'pics'], [/colou?r/, 'colour'], [/size/, 'size'], [/short|summary/, 'short'], [/desc|detail|about/, 'desc'], [/weight|\bkgs?\b|grams?/, 'weight'], [/name|title|product|item/, 'name']];
    const guess = heads => { const used = {}; return heads.map(x => { const r = RULES.find(a => a[0].test(x.toLowerCase().replace(/[_\s]+/g, ' ').trim())), f = r ? r[1] : ''; if (!f || used[f]) return ''; used[f] = 1; return f; }); };
    const EXAMPLE = [['Name', 'Price', 'Sale price', 'Stock', 'Category', 'SKU', 'Pictures', 'Colours', 'Sizes', 'Description', 'Weight'], ['Blue cotton shirt', '1899', '1499', '25', 'Clothes > Shirts', 'SH-01', 'blue-shirt.jpg', '', 'S, M, L', 'Soft cotton, regular fit.', '0.3'], ['Desk lamp', '2450', '', '10', 'Home', 'LA-07', 'lamp-front.jpg, lamp-side.jpg', 'Black, White', '', 'Warm light with three steps.', '1.2'], ['Steel bottle 750 ml', '999', '', '', 'Kitchen', 'BO-03', '', '', '', 'Keeps drinks cold for a day.', '0.4']];
    const sample = () => { const a = h('a', { download: 'products-example.csv', href: URL.createObjectURL(new Blob(['\ufeff' + EXAMPLE.map(r => r.map(c => '"' + c.replace(/"/g, '""') + '"').join(',')).join('\r\n')], { type: 'text/csv' })) }); document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 9000); };

    /* ---- Many products from a table ---- */
    function add() {
        let rows = [], heads = [], use = [], files = {}, seen = [], turn = 0, wait = 0, busy = false, at = 0, made = 0, changed = 0, notes = [], far = [], pic = 0;
        const say = h('p', { class: 'smp-warn', hidden: true, role: 'alert' }), out = h('div'), tell = t => { say.textContent = t || ''; say.hidden = !t; };
        const pick = h('input', { type: 'file', accept: '.xlsx,.csv,.tsv,.txt', class: 'screen-reader-text', tabindex: '-1', 'aria-label': T.pick, onchange: async () => { const f = pick.files[0]; pick.value = ''; if (!f) return; tell(''); try { const b = await f.arrayBuffer(), m = new Uint8Array(b, 0, Math.min(4, b.byteLength)); if (m[0] === 0xd0 && m[1] === 0xcf || m[0] === 0x50 && m[1] === 0x4b && !window.DecompressionStream) throw new Error(T.old); take(m[0] === 0x50 && m[1] === 0x4b ? await xlsx(b) : csv(words(b))); } catch (e) { tell(e.message || T.few); } } });
        const paste = h('textarea', { rows: '3', class: 'smc-paste', oninput: () => { if (/\n/.test(paste.value.trim())) { tell(''); take(csv(paste.value)); } } });
        const from = h('section', { class: 'smp-card' }, h('p', { class: 'smp-hint' }, T.how), h('div', { class: 'smo-line smc-from' }, btn(T.pick, () => pick.click(), true), btn(T.sample, sample), pick), h('label', { class: 'smp-f' }, h('span', {}, T.paste), paste), say);
        const go = btn('', run, true), foot = h('footer', {}, h('span', { role: 'status' }), go); go.hidden = true;
        const stay = e => { if (busy) { e.preventDefault(); e.returnValue = ''; } }; window.addEventListener('beforeunload', stay);
        const d = win(T.title, [from, out], foot, () => busy); d.addEventListener('close', () => { window.removeEventListener('beforeunload', stay); if (made + changed) S.load(); });

        function take(t) {
            const top = t.findIndex(r => r.filter(Boolean).length > 1); if (top < 0 || t.length - top < 2) { tell(T.few); return; }
            heads = t[top].map(x => x.replace(/\s+/g, ' ')); rows = t.map((r, i) => ({ row: i + 1, c: r })).slice(top + 1).filter(r => r.c.some(Boolean)); const cut = rows.length > B.rows; rows = rows.slice(0, B.rows);
            if (!rows.length) { tell(T.few); return; } use = guess(heads); tell(cut ? put(T.cut, B.rows) : ''); draw(); check();
        }
        const data = (r, light) => { const o = { row: r.row }; use.forEach((f, i) => { if (f && !(light && (f === 'desc' || f === 'short'))) o[f] = r.c[i] || ''; }); return o; };
        const mapBox = h('div', { class: 'smc-cols' }), photo = h('section', { class: 'smp-card', hidden: true }), sum = h('div', { class: 'smb-sum' }), show = h('input', { type: 'checkbox', checked: true });
        function draw() {
            const ex = i => (rows.find(r => r.c[i]) || { c: [] }).c[i] || '–';
            mapBox.replaceChildren(h('div', { class: 'smc-row is-head', 'aria-hidden': 'true' }, h('b', {}, T.colhead), h('b', {}, T.use), h('b', {}, T.example)), ...heads.map((x, i) => x || rows.some(r => r.c[i]) ? h('div', { class: 'smc-row' }, h('span', {}, x || '–'), h('select', { 'aria-label': T.use + ': ' + x, onchange: e => { const f = e.target.value; use = use.map((y, j) => j === i ? f : y === f ? '' : y); draw(); check(); } }, Object.entries(B.fields).map(f => h('option', { value: f[0], selected: f[0] === use[i] }, f[0] === 'weight' ? f[1] + ' (' + B.unit + ')' : f[1]))), h('small', {}, String(ex(i)).slice(0, 90))) : ''));
            if (!sum.isConnected) out.replaceChildren(photo, h('section', { class: 'smp-card' }, sum), h('section', { class: 'smp-card' }, h('h3', {}, T.cols), mapBox));
        }
        function check() {
            const me = ++turn; clearTimeout(wait); go.hidden = true; if (!use.includes('name') && !use.includes('sku')) { sum.replaceChildren(h('p', { class: 'smp-warn' }, T.noname)); return; }
            sum.classList.add('is-busy'); wait = setTimeout(() => call('check', { rows: rows.map(r => data(r, true)), files: files }).then(r => { if (me !== turn) return; seen = r.rows; sum.classList.remove('is-busy'); told(); }).catch(e => { if (me === turn) { sum.classList.remove('is-busy'); tell(e.message); } }), 250);
        }
        function told() {
            const n = k => seen.filter(x => x.what === k).length, N = n('new'), C = n('change'), X = n('bad'), lost = [...new Set(seen.flatMap(x => x.lost))], named = lost.length + seen.reduce((a, x) => a + x.have, 0);
            photo.hidden = !named || !B.files;
            const ph = h('input', { type: 'file', accept: 'image/*', multiple: true, class: 'screen-reader-text', tabindex: '-1', 'aria-label': T.photopick, onchange: () => photos([...ph.files], lost) });
            photo.replaceChildren(h('h3', {}, T.photos), h('p', { class: 'smp-hint' }, T.photohint), h('div', { class: 'smo-line smc-from' }, btn(T.photopick, () => ph.click()), h('span', { role: 'status' }, put(T.photon, named - lost.length, named)), ph));
            const order = seen.map((x, i) => [x, rows[i]]).sort((a, b) => (b[0].what === 'bad') - (a[0].what === 'bad')).slice(0, 60), word = { new: T.new, change: T.change, bad: T.bad };
            sum.replaceChildren(h('p', { class: 'smb-counts' }, N ? h('b', { class: 'is-new' }, put(T.nnew, N)) : null, C ? h('b', { class: 'is-change' }, put(T.nchange, C)) : null, X ? h('b', { class: 'is-bad' }, put(T.nbad, X)) : null), N ? h('label', { class: 'smo-tell' }, show, ' ', T.show) : null,
                h('ul', { class: 'smb-rows' }, order.map(([x, r]) => h('li', { class: 'is-' + x.what }, h('small', {}, T.row + ' ' + r.row), h('span', {}, h('b', {}, x.name || '–'), x.why ? h('small', {}, x.why) : null, x.what === 'new' && !x.price ? h('small', {}, T.noprice) : null, x.lost.length ? h('small', {}, put(T.lost, x.lost.join(', '))) : null), h('span', {}, x.what === 'bad' ? '' : [x.sale || x.price, x.sale && x.price ? '(' + x.price + ')' : ''].filter(Boolean).join(' ')), h('em', {}, word[x.what])))));
            at = 0; go.hidden = !(N + C); go.textContent = put(T.go, N + C);
        }
        async function photos(list, lost) {
            const stem = x => x.toLowerCase().replace(/\.\w{2,5}$/, ''), want = list.map(f => [f, lost.find(l => l === f.name.toLowerCase()) || lost.find(l => stem(l) === stem(f.name))]).filter(x => x[1]), st = foot.firstChild, wrong = []; tell(''); if (!want.length) { check(); return; }
            busy = true; go.hidden = true; let n = 0; for (const [f, key] of want) { st.textContent = put(T.busypic, ++n, want.length); try { const form = new FormData(); form.append('file', f, f.name); const r = await fetch(B.upload, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': B.rest }, body: form }), j = await r.json(); if (!r.ok) throw new Error(j.message || ''); files[key] = j.id; } catch (e) { wrong.push(f.name + ': ' + (e.message || S.T.failed)); } }
            busy = false; st.textContent = ''; if (wrong.length) { tell(wrong.join(' · ')); say.scrollIntoView({ block: 'center' }); } check();
        }
        async function run() {
            const todo = rows.map((r, i) => [r, seen[i]]).filter(x => x[1].what !== 'bad').map(x => x[0]), st = foot.firstChild; busy = true; go.hidden = true; d.classList.add('is-running'); [...d.querySelectorAll('.smp-body input,.smp-body select,.smp-body textarea,.smp-body button')].forEach(x => { x.disabled = true; });
            try {
                for (; at < todo.length;) { st.textContent = put(T.busy, at, todo.length) + ' ' + T.keep; const part = todo.slice(at, at + B.part), r = await call('add', { rows: part.map(x => data(x)), files: files, show: show.checked, first: !at }); r.rows.forEach((x, i) => { if (x.what === 'bad') notes.push(T.row + ' ' + part[i].row + ', ' + x.name + ': ' + x.why); else { if (x.what === 'new') made++; else changed++; x.far.forEach(u => far.push([x.id, u, x.name])); x.lost.forEach(l => notes.push(x.name + ': ' + put(T.lost, l))); } }); if (r.rows.length !== part.length) throw new Error(S.T.failed); at += part.length; }
                for (; pic < far.length; pic++) { st.textContent = put(T.busypic, pic + 1, far.length) + ' ' + T.keep; try { await call('picture', { id: far[pic][0], url: far[pic][1] }); } catch (e) { notes.push(far[pic][2] + ': ' + far[pic][1] + ' – ' + e.message); } }
            } catch (e) { busy = false; st.textContent = ''; tell(T.stopped + ' ' + e.message); go.hidden = false; say.scrollIntoView({ block: 'center' }); return; }
            busy = false; st.textContent = ''; d.classList.remove('is-running'); from.remove(); D.cats = S.cats(await S.call('cats').catch(() => null));
            out.replaceChildren(h('section', { class: 'smp-card smb-end' }, h('h3', { tabindex: '-1' }, T.done), h('p', { role: 'status' }, put(T.result, made, changed)), notes.length ? h('ul', { class: 'smb-notes' }, notes.map(x => h('li', {}, x))) : null, h('div', { class: 'smo-line smc-from' }, btn(T.finish, () => d.close(), true), btn(T.undo, () => { d.close(); undo(); })))); out.querySelector('h3').focus();
        }
    }

    /* ---- Several products of the list ---- */
    const took = new Map(); let total = 0;
    const every = h('label', { class: 'smo-all', hidden: true }, h('input', { type: 'checkbox', onchange: e => { const on = e.target.checked; S.list.querySelectorAll('.smo-pick>label input').forEach(i => { if (i.checked !== on) i.click(); }); } }), T.all), bar = h('div', { class: 'smo-many', role: 'group', hidden: true });
    const drop = () => { took.clear(); S.list.querySelectorAll('.smo-pick>label input').forEach(i => { i.checked = false; }); paint(); };
    function paint() {
        const n = took.size, boxes = S.list.querySelectorAll('.smo-pick>label input').length; every.hidden = boxes < 2; every.firstChild.checked = !!n && n >= boxes; bar.hidden = !n; S.root.classList.toggle('is-picking', !!n); if (!n) return;
        const cat = h('select', { 'aria-label': T.catb, onchange: () => { if (cat.value) act('cat', { value: cat.value }); } }, h('option', { value: '' }, T.catb + '…'), D.cats.map(c => h('option', { value: String(c[0]) }, c[1])));
        bar.replaceChildren(h('b', { 'aria-live': 'polite' }, put(T.chosen, n)), n >= boxes && total > n ? btn(put(T.every, Math.min(total, B.rows)), e => { e.target.disabled = true; call('ids', {}, S.ask).then(r => { r.ids.forEach(i => took.set(i, 1)); paint(); }).catch(bad); }) : '', btn(T.price, prices, true), D.pub ? btn(T.showb, () => act('show')) : '', btn(T.hideb, () => act('hide')), cat, btn(T.binb, () => act('bin')), h('button', { type: 'button', class: 'smp-ib', 'aria-label': T.close, title: T.close, onclick: drop }, '×'));
    }
    async function act(what, more, say, end) {
        const ids = [...took.keys()]; let left = 0, name = say || bar.querySelector('b'); S.root.classList.add('is-working'); bar.querySelectorAll('button,select').forEach(b => { b.disabled = true; });
        try { for (let i = 0; i < ids.length; i += 20) { name.textContent = put(T.busy, i, ids.length); const part = ids.slice(i, i + 20), r = await call('change', Object.assign({ ids: part, act: what, first: !i }, more)); if (r.rows.length !== part.length) throw new Error(S.T.failed); left += r.rows.filter(x => x.why).length; } if (end) end(); took.clear(); await S.load(); toast(put(T.changed, ids.length - left) + (left ? ' ' + put(T.skipped, left) : ''), { act: S.T.undo || T.undo, do: undo }); } catch (e) { if (end) end(); bad(e); paint(); S.load(); }
        S.root.classList.remove('is-working');
    }
    function prices() {
        const ids = [...took.keys()]; let turn = 0, wait = 0, busy = false, good = 0;
        const what = h('div', { class: 'smb-acts', role: 'radiogroup' }, Object.entries(T.acts).map((a, i) => h('label', {}, h('input', { type: 'radio', name: 'smb-act', value: a[0], checked: !i, onchange: look }), h('span', {}, a[1])))), by = h('input', { type: 'text', inputmode: 'decimal', value: '10', oninput: look }), unit = h('select', { 'aria-label': T.by, onchange: look }, h('option', { value: 'percent' }, '%'), h('option', { value: 'money' }, D.money)), round = h('select', { onchange: look }, Object.entries(T.rounds).map(r => h('option', { value: r[0], selected: r[0] === '1' }, r[1]))), until = h('input', { type: 'date' });
        const byl = h('span', {}, T.off), f1 = h('div', { class: 'smp-f' }, byl, h('div', { class: 'smb-by' }, by, unit)), f2 = h('label', { class: 'smp-f' }, h('span', {}, T.round), round), f3 = h('label', { class: 'smp-f' }, h('span', {}, T.until), until), table = h('ul', { class: 'smb-rows is-price' }), go = btn(put(T.apply, ids.length), async () => { busy = true; go.disabled = true; await act(now(), val(), foot.firstChild, () => { busy = false; d.close(); }); }, true), foot = h('footer', {}, h('span', { role: 'status' }), go); by.setAttribute('aria-label', T.by);
        const now = () => what.querySelector('input:checked').value, val = () => ({ value: by.value, unit: unit.value, round: round.value, until: until.value });
        const d = win(T.price, h('section', { class: 'smp-card' }, what, h('div', { class: 'smp-three' }, f1, f2, f3), table), foot, () => busy);
        function look() {
            const a = now(), me = ++turn; f1.hidden = f2.hidden = a === 'nosale'; f3.hidden = a !== 'sale'; byl.textContent = a === 'sale' || a === 'down' ? T.off : T.by; go.disabled = true; clearTimeout(wait);
            wait = setTimeout(() => call('look', Object.assign({ ids: ids, act: a }, val())).then(r => { if (me !== turn) return; good = r.rows.filter(x => !x.why).length; go.disabled = !good; go.textContent = put(T.apply, good); table.replaceChildren(...r.rows.sort((x, y) => !!y.why - !!x.why).slice(0, 60).map(x => h('li', { class: x.why ? 'is-bad' : '' }, h('span', {}, h('b', {}, x.name), x.why ? h('small', {}, x.why) : null), x.why ? null : h('span', {}, h('s', {}, x.old), ' → ', h('b', {}, x.new))))); }).catch(e => { if (me === turn) table.replaceChildren(h('li', { class: 'is-bad' }, h('span', {}, e.message))); }), 250);
        }
        look();
    }
    window.smwpBulk = {
        wrap: (p, row) => h('div', { class: 'smo-pick' }, h('label', {}, h('input', { type: 'checkbox', checked: took.has(p.id), 'aria-label': T.choose + ': ' + p.name, onchange: e => { if (e.target.checked) took.set(p.id, 1); else took.delete(p.id); paint(); } })), row),
        clear: () => took.clear(), fresh: n => { total = n; paint(); }, add: add,
    };
    S.sub.append(every); S.sub.after(bar); if (D.pub) S.top.append(btn(T.many, add));
})();
