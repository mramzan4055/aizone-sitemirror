/**
 * v15.9.0: orders for the shop owner: who ordered what, send it, done.
 */
(function () {
    'use strict';
    const D = window.smwpOrders || {}, T = D.text || {}, root = document.getElementById('smo'); if (!root) return;
    const h = (tag, attrs, ...kids) => { const n = document.createElement(tag); Object.entries(attrs || {}).forEach(([k, v]) => { if (v == null || v === false) return; if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (k === 'class') n.className = v; else if (k in n && typeof v !== 'string') n[k] = v; else n.setAttribute(k, v === true ? '' : v); }); kids.flat(2).forEach(k => { if (k != null && k !== false && k !== '') n.append(k); }); return n; };
    const call = (what, more) => fetch(D.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(Object.assign({ action: 'smwp_orders', nonce: D.nonce, do: what }, more)) }).then(r => r.text()).then(t => { let a = null; try { a = JSON.parse(t); } catch (e) { a = null; } if (a && a.success) return a.data; throw new Error((a && a.data && a.data.message) || T.failed); }, () => { throw new Error(T.failed); });
    let note = null;
    const toast = (text, bad) => { if (note) note.remove(); note = h('div', { class: 'smp-toast' + (bad ? ' is-bad' : ''), role: bad ? 'alert' : 'status' }, text); (document.querySelector('dialog[open]') || document.body).append(note); const n = note; setTimeout(() => n.remove(), 3500); };
    const bad = e => toast(e.message || T.failed, true);

    const ask = { step: 'new', word: '', page: 1 }; let turn = 0, wait;
    const cards = h('div', { class: 'smo-cards' }), list = h('div', { class: 'smp-list', 'aria-live': 'polite' }), more = h('button', { type: 'button', class: 'button smp-more', hidden: true, onclick: () => { ask.page++; load(true); } }, T.more);
    const tabs = h('div', { class: 'smp-tabs', role: 'group' }, ['new', 'sent', 'done', 'pay', 'off', 'all'].map(s => h('button', { type: 'button', 'data-s': s, 'aria-pressed': String(s === 'new'), onclick: () => { ask.step = s; ask.word = find.value = ''; press(); load(); } }, T[s], h('i'))));
    const press = () => tabs.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(!ask.word && b.dataset.s === ask.step)));
    const find = h('input', { type: 'search', placeholder: T.search, 'aria-label': T.search, oninput: () => { clearTimeout(wait); wait = setTimeout(() => { ask.word = find.value.trim(); press(); load(); }, 300); } });
    const sales = h('details', { class: 'smo-sales', ontoggle: () => { if (!sales.open || sales.querySelector('.smo-sales__in')) return; const box = h('div', { class: 'smo-sales__in' }); sales.append(box); call('sales').then(s => {
        const top = Math.max(...s.days.map(x => x[2])); if (!s.best.length) { box.append(h('p', {}, T.nosales)); return; }
        const rows = s.days.map(x => x[0] + ': ' + x[3] + ', ' + x[1] + ' ' + (x[1] === 1 ? T.order.toLowerCase() : T.orders));
        box.append(h('div', {}, h('h3', {}, T.perday), h('div', { class: 'smo-bars', role: 'img', 'aria-label': rows.filter((x, i) => s.days[i][1]).join('; ') }, s.days.map((x, i) => h('i', { title: rows[i], style: 'height:' + (top ? Math.max(x[2] ? 3 : 0, x[2] / top * 100) : 0) + '%' }))), h('div', { class: 'smo-axis' }, h('span', {}, s.days[0][0]), h('span', {}, s.days[29][0]))), h('div', {}, h('h3', {}, T.best), h('ol', { class: 'smo-best' }, s.best.map(b => h('li', {}, h('span', {}, b[0]), h('b', {}, '× ' + b[1]))))));
    }).catch(e => { box.remove(); sales.open = false; bad(e); }); } }, h('summary', {}, T.sales));
    root.append(h('div', { class: 'smp-bar' }, find), h('div', { class: 'smp-sub' }, tabs), list, more, cards, sales);

    function load(add) {
        if (!add) ask.page = 1; const me = ++turn; list.classList.add('is-busy');
        return call('list', ask).then(d => {
            if (me !== turn) return; list.classList.remove('is-busy'); if (!add) list.textContent = '';
            if (d.counts) { tabs.querySelectorAll('button').forEach(b => { b.lastChild.textContent = d.counts[b.dataset.s] || ''; }); cards.replaceChildren(...[[T.waiting, String(d.counts.new)], [T.today, String(d.today[0]), d.today[1]], [T.week, String(d.week[0]), d.week[1]], [T.month, String(d.month[0]), d.month[1]]].map(c => h('div', {}, h('small', {}, c[0]), h('b', {}, c[1]), c[2] ? h('span', {}, c[2]) : null))); }
            d.list.forEach(o => list.append(line(o))); more.hidden = !d.more;
            if (!list.children.length) list.append(h('div', { class: 'smp-none' }, h('p', {}, !ask.word && ask.step === 'new' && d.week && !d.week[0] ? T.first : T.none)));
        }).catch(e => { list.classList.remove('is-busy'); bad(e); });
    }
    const badge = o => h('span', { class: 'smo-badge is-' + o.step }, T[o.step]);
    const line = o => h('button', { type: 'button', class: 'smo-row', onclick: () => open(o.id), 'aria-label': T.order + ' ' + o.no + ', ' + o.name }, h('b', {}, '#' + o.no), h('span', {}, h('strong', {}, o.name || '–'), h('small', {}, [o.city, o.phone].filter(Boolean).join(' · '))), h('span', {}, o.when), h('span', {}, o.n + ' ' + (o.n === 1 ? T.thing : T.things)), h('span', {}, h('strong', {}, o.total), h('small', {}, o.pay)), badge(o));
    const open = id => call('get', { id: id }).then(d => show(d.order)).catch(bad);

    let d = null;
    function show(o) {
        const act = (what, more) => { d.classList.add('is-busy'); return call(what, Object.assign({ id: o.id }, more)).then(r => { toast(T.saved); show(r.order); load(); }).catch(e => { d.classList.remove('is-busy'); bad(e); }); };
        const input = (label, v, more) => { const i = h('input', Object.assign({ type: 'text', value: v || '' }, more)); return [h('label', { class: 'smp-f' }, h('span', {}, label), i), i]; };
        const s = o.sent || {}, c = input(T.courier, s.courier, { list: 'smo-c' }), n = input(T.number, s.number), l = input(T.link, s.link, { inputmode: 'url', placeholder: 'https://' }), tell = h('input', { type: 'checkbox', checked: !o.sent && !!o.email });
        const send = o.step === 'new' || o.step === 'sent' || o.step === 'pay' ? h('section', { class: 'smp-card smo-send' }, h('h3', {}, T.send), h('div', { class: 'smp-three' }, c[0], n[0], l[0]), h('div', { class: 'smo-line' }, h('label', {}, tell, ' ', T.tell), h('button', { type: 'button', class: 'button' + (o.sent || o.step === 'pay' ? '' : ' button-primary'), onclick: () => act('sent', { courier: c[1].value, number: n[1].value, link: l[1].value, tell: tell.checked ? 1 : '' }) }, o.sent ? T.save : T.marksent))) : null;
        const text = h('textarea', { rows: '2', 'aria-label': T.write }), open = h('input', { type: 'checkbox', checked: !!o.email });
        const sure = h('p', { class: 'smp-warn', hidden: true }, T.surecancel, ' ', h('span', { class: 'smo-line' }, h('button', { type: 'button', class: 'button', onclick: () => act('cancel') }, T.yes), h('button', { type: 'button', class: 'button', onclick: () => { sure.hidden = true; } }, T.no)));
        const phone = o.phone.replace(/[^\d+]/g, '');
        const body = [
            h('header', {}, h('h2', {}, T.order + ' #' + o.no), badge(o), h('button', { type: 'button', class: 'smp-ib', 'aria-label': T.close, title: T.close, onclick: () => d.close() }, '×')),
            h('div', { class: 'smp-body' }, sure, send,
                h('section', { class: 'smp-card' }, h('h3', {}, T.items), h('ul', { class: 'smo-items' }, o.items.map(i => h('li', {}, i.img ? h('img', { src: i.img, alt: '' }) : h('span'), h('div', {}, h('b', {}, i.name), h('small', {}, [i.more, i.sku ? T.code + ' ' + i.sku : ''].filter(Boolean).join(' · '))), h('span', {}, '× ' + i.n), h('b', {}, i.total)))), h('dl', { class: 'smo-sums' }, o.sums.map(x => h('div', {}, h('dt', {}, x[0]), h('dd', {}, x[1]))))),
                h('div', { class: 'smo-two' },
                    h('section', { class: 'smp-card' }, h('h3', {}, T.customer), h('p', { class: 'smo-who' }, h('b', {}, o.name), h('small', {}, o.member ? T.account : T.guest)), o.phone ? h('p', {}, o.phone) : null, o.email ? h('p', {}, o.email) : null, h('div', { class: 'smo-line' }, phone ? h('a', { class: 'button', href: 'tel:' + phone }, T.call) : null, o.wa ? h('a', { class: 'button', href: 'https://wa.me/' + o.wa, target: '_blank', rel: 'noopener' }, T.whatsapp) : null, o.email ? h('a', { class: 'button', href: 'mailto:' + encodeURIComponent(o.email).replace('%40', '@') }, T.email) : null)),
                    h('section', { class: 'smp-card' }, h('h3', {}, T.address), h('address', {}, o.address.map((x, i) => [i ? h('br') : null, x])), o.note ? h('p', { class: 'smo-note' }, h('b', {}, T.note + ': '), o.note) : null, h('p', {}, h('b', {}, T.paid + ': '), o.pay || '–'))),
                h('section', { class: 'smp-card' }, h('h3', {}, T.write), text, h('div', { class: 'smo-line' }, h('label', {}, open, ' ', T.tell), h('button', { type: 'button', class: 'button', onclick: () => text.value.trim() && act('note', { text: text.value, tell: open.checked ? 1 : '' }) }, T.add)), h('h4', {}, T.history), h('ul', { class: 'smo-notes' }, o.notes.map(x => h('li', { class: x.open ? 'is-open' : '' }, h('small', {}, x.when + (x.open ? ' · ' + T.email : '')), x.text))))),
            h('footer', {}, h('a', { class: 'smp-link', href: o.woo }, T.woo), o.step === 'off' || o.step === 'done' ? null : h('button', { type: 'button', class: 'button', onclick: () => { sure.hidden = false; sure.scrollIntoView({ block: 'center' }); } }, T.cancel), o.step === 'sent' || o.step === 'done' ? h('button', { type: 'button', class: 'button', onclick: () => act('back') }, T.back) : null, h('button', { type: 'button', class: 'button', onclick: () => slip(o) }, T.print), o.step === 'pay' ? h('button', { type: 'button', class: 'button button-primary', onclick: () => act('paid') }, T.markpaid) : null, o.step === 'sent' || o.step === 'new' ? h('button', { type: 'button', class: 'button' + (o.step === 'sent' ? ' button-primary' : ''), onclick: () => act('done') }, T.markdone) : null)];
        const used = JSON.parse(sessionStorage.getItem('smo-c') || '[]'); if (s.courier && !used.includes(s.courier)) { used.push(s.courier); try { sessionStorage.setItem('smo-c', JSON.stringify(used)); } catch (e) { /* private window */ } } body.push(h('datalist', { id: 'smo-c' }, used.map(x => h('option', { value: x }))));
        const at = d && d.open ? d.querySelector('.smp-body').scrollTop : 0;
        if (!d) { d = h('dialog', { class: 'smp-form sm-ui smo-form' }); document.body.append(d); }
        d.classList.remove('is-busy'); d.setAttribute('aria-label', T.order + ' #' + o.no); d.replaceChildren(...body); if (note && note.isConnected === false) d.append(note); if (!d.open) d.showModal(); d.querySelector('.smp-body').scrollTop = at;
    }
    function slip(o) {
        const f = h('iframe', { style: 'position:fixed;width:0;height:0;border:0' }); document.body.append(f); const doc = f.contentDocument;
        doc.head.append(h('style', {}, 'body{font:15px/1.5 system-ui,sans-serif;margin:24px;color:#000}h1{font-size:22px;margin:0}table{width:100%;border-collapse:collapse;margin:18px 0}td,th{text-align:left;padding:8px 4px;border-bottom:1px solid #999}.r{text-align:right}.b{border:2px solid #000;padding:14px;font-size:18px;margin:16px 0}small{display:block}'));
        doc.body.append(h('h1', {}, D.shop), h('p', {}, T.order + ' #' + o.no + ', ' + o.when), h('div', { class: 'b' }, h('b', {}, T.address), o.address.map(x => [h('br'), x]), o.phone ? [h('br'), o.phone] : null), h('table', {}, h('tbody', {}, o.items.map(i => h('tr', {}, h('td', {}, i.name, h('small', {}, i.more)), h('td', {}, '× ' + i.n), h('td', { class: 'r' }, i.total))), o.sums.map(x => h('tr', {}, h('td', { colspan: '2' }, x[0]), h('td', { class: 'r' }, x[1]))))), h('p', {}, h('b', {}, T.paid + ': '), o.pay || '–'), o.note ? h('p', {}, h('b', {}, T.note + ': '), o.note) : '');
        f.contentWindow.focus(); f.contentWindow.print(); setTimeout(() => f.remove(), 60000);
    }
    if (T[D.step]) { ask.step = D.step; press(); }
    load().then(() => { if (Number(D.open)) open(D.open); });
})();
