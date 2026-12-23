/** v15.17.0: the form for a package deal. */
(function () {
    'use strict';
    const S = window.smwpShelf, B = window.smwpDealsData; if (!S || !B) return; const { h, toast, bad, D } = S, T = B.text;
    const call = (what, more) => window.smwpAsk(D.ajax, Object.assign({ action: 'smwp_deals', nonce: D.nonce, do: what }, more), S.T.failed);
    const btn = (t, f, main) => h('button', { type: 'button', class: 'button' + (main ? ' button-primary' : ''), onclick: f }, t), cash = n => D.money + Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 });
    const num = v => { const x = parseFloat(String(v).replace(/[^\d.,]/g, '').replace(/,(?=\d{3}(\D|$))/g, '').replace(',', '.')); return isNaN(x) ? 0 : x; };

    function form(p) {
        p = p || { id: 0, name: '', items: [], price: '', from: '', until: '', occasion: '', show: true, stock: '', short: '', pic: 0, img: '' };
        let items = p.items.slice(), pic = p.pic, img = p.img, dirty = false, wait = 0, turn = 0; const touch = () => { dirty = true; };
        const field = (label, input, hint) => h('label', { class: 'smp-f' }, h('span', {}, label), input, hint ? h('small', {}, hint) : null), card = (t, hint, ...k) => h('section', { class: 'smp-card' }, h('h3', {}, t), hint ? h('p', { class: 'smp-hint' }, hint) : null, ...k);
        const text = (v, more) => h('input', Object.assign({ type: 'text', value: v == null ? '' : String(v), oninput: touch }, more));
        const list = h('ul', { class: 'smd-items' }), hits = h('div', { class: 'smd-hits' }), find = h('input', { type: 'search', placeholder: T.find, 'aria-label': T.find, oninput: () => { clearTimeout(wait); wait = setTimeout(look, 250); }, onfocus: () => { if (!hits.children.length) look(); } });
        const price = text(p.price, { inputmode: 'decimal', oninput: () => { touch(); sum(); } }), single = h('b', {}), says = h('p', { class: 'smd-says', role: 'status' }), one = i => { const v = i.vars.find(x => x[0] === i.id); return v ? v[2] : i.price; }, all = () => items.reduce((a, i) => a + one(i) * i.n, 0);
        const name = text(p.name, { placeholder: T.nameph, maxlength: '200' }), occ = text(p.occasion, { list: 'smd-occ', oninput: () => { touch(); link(); } }), page = h('a', { class: 'smp-link', target: '_blank', rel: 'noopener', hidden: true }, T.page), from = h('input', { type: 'date', value: p.from, onchange: touch }), until = h('input', { type: 'date', value: p.until, onchange: touch }), stock = h('input', { type: 'number', min: '0', value: String(p.stock), placeholder: T.nolimit, oninput: touch }), short = h('textarea', { rows: '2', oninput: touch }, p.short), show = h('input', { type: 'checkbox', checked: p.show, onchange: touch });
        const link = () => { const o = B.occasions.list.find(x => x[0] === occ.value.trim()); page.hidden = !o; if (o) page.href = o[1]; };
        function sum() { const a = all(), b = num(price.value), s = a - b; single.textContent = cash(a); says.className = 'smd-says' + (b && s <= 0 ? ' is-no' : ''); says.textContent = !b || !items.length ? '' : s > 0 ? T.saves.replace('%1$s', cash(s)).replace('%2$d', Math.round(100 * s / a)).replace('%%', '%') : T.nosave; }
        function draw() {
            list.replaceChildren(...items.map((i, k) => h('li', {}, i.img ? h('img', { src: i.img, alt: '' }) : h('span'), h('div', {}, h('b', {}, i.name), i.vars.length ? h('select', { 'aria-label': i.name, onchange: e => { i.id = Number(e.target.value); touch(); sum(); } }, h('option', { value: String(i.top), selected: i.id === i.top }, T.free), i.vars.map(v => h('option', { value: String(v[0]), selected: v[0] === i.id }, v[1] + ' – ' + cash(v[2])))) : h('small', {}, cash(i.price))), h('label', {}, h('small', {}, T.n), h('input', { type: 'number', min: '1', max: '99', value: String(i.n), 'aria-label': T.n + ': ' + i.name, oninput: e => { i.n = Math.max(1, Number(e.target.value) || 1); touch(); sum(); } })), h('button', { type: 'button', class: 'smp-ib', title: T.out, 'aria-label': T.out + ': ' + i.name, onclick: () => { items.splice(k, 1); touch(); draw(); } }, '×')))); sum();
        }
        function look() {
            const me = ++turn; S.call('list', { word: find.value, state: 'shown', cat: '', page: 1 }).then(r => { if (me !== turn) return; const free = r.list.filter(x => !x.deal && (x.type === 'simple' || x.type === 'variable') && !items.some(i => i.top === x.id)).slice(0, 8); hits.replaceChildren(...(free.length ? free.map(x => h('button', { type: 'button', onclick: e => { e.currentTarget.disabled = true; call('thing', { id: x.id }).then(t => { items.push(Object.assign(t, { n: 1 })); touch(); draw(); look(); }).catch(bad); } }, x.img ? h('img', { src: x.img, alt: '' }) : h('span'), h('b', {}, x.name), h('i', { 'aria-hidden': 'true' }, '+'))) : [h('p', { class: 'smp-hint' }, T.nothing)])); }).catch(bad);
        }
        const picBox = h('div', { class: 'smo-line smc-from' }), drawPic = () => picBox.replaceChildren(img ? h('img', { src: img, alt: '', class: 'smd-pic' }) : '', btn(T.pic, () => S.media(false, a => { if (a[0]) { pic = a[0].id; img = a[0].img; touch(); drawPic(); } })), pic ? btn(T.nopic, () => { pic = 0; img = ''; touch(); drawPic(); }) : '');
        const save = btn(T.save, () => {
            save.disabled = true; d.classList.add('is-busy');
            call('save', { data: JSON.stringify({ id: p.id, name: name.value, items: items.map(i => [i.id, i.n]), price: price.value, from: from.value, until: until.value, occasion: occ.value, stock: stock.value, seen: p.stock, short: short.value, pic: pic, show: show.checked }) }).then(r => { B.occasions = r.occasions; dirty = false; d.close(''); S.load().then(() => toast(T.saved, { act: T.view, do: () => window.open(r.url, '_blank', 'noopener') })); S.call('cats').then(S.cats).catch(() => {}); }).catch(e => { save.disabled = false; d.classList.remove('is-busy'); bad(e); });
        }, true);
        const leave = () => { if (dirty) S.leave(d, () => d.close('')); else d.close(''); };
        const d = h('dialog', { class: 'smp-form sm-ui smd-form', 'aria-label': T.title }, h('header', {}, h('h2', {}, T.title), h('button', { type: 'button', class: 'smp-ib', 'aria-label': T.close, title: T.close, onclick: leave }, '×')),
            h('div', { class: 'smp-body' }, card(T.inside, T.how, list, find, hits), card(T.pricet, '', h('p', { class: 'smd-single' }, T.single + ': ', single), h('div', { class: 'smp-three' }, field(T.price + ' (' + D.money + ')', price), h('div', { class: 'smp-f smd-off' }, h('span', {}, '\u00a0'), h('div', {}, [10, 15, 20, 30].map(n => btn(T.off.replace('%d', n).replace('%%', '%'), () => { price.value = String(Math.round(all() * (100 - n) / 100)); touch(); sum(); }))))), says),
                card(T.name, '', name, h('div', { class: 'smp-three' }, field(T.occasion, occ, T.occasionhint)), page, h('datalist', { id: 'smd-occ' }, [...new Set(B.occasions.list.map(x => x[0]).concat(B.ideas))].map(x => h('option', { value: x })))),
                card(T.when, T.whenhint, h('div', { class: 'smp-three' }, field(T.from, from), field(T.until, until), field(T.stock, stock, T.stockhint))), card(T.more, T.pichint, picBox, field(T.short, short)), h('p', { class: 'smp-hint' }, T.section)),
            h('footer', {}, h('label', { class: 'smo-tell' }, show, ' ', T.show), save));
        d.addEventListener('cancel', e => { if (e.target !== d) return; e.preventDefault(); leave(); }); d.addEventListener('close', e => { if (e.target === d && d.returnValue !== 'media') d.remove(); }); document.body.append(d); draw(); drawPic(); link(); d.showModal(); if (!p.id) find.focus();
    }
    window.smwpDeals = { open: id => call('get', { id: id }).then(form).catch(bad) };
    if (D.pub) S.top.append(btn(T.make, () => form(null)));
})();
