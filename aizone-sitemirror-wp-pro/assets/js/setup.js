/**
 * v15.9.0: Store Settings. One card per subject, each with its own Save.
 */
(function () {
    'use strict';
    const S = window.smwpSetup || {}, T = S.text || {}, root = document.getElementById('smp'); if (!root) return;
    let D = S.data;
    const h = (tag, attrs, ...kids) => { const n = document.createElement(tag); Object.entries(attrs || {}).forEach(([k, v]) => { if (v == null || v === false) return; if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (k === 'class') n.className = v; else if (k in n && typeof v !== 'string') n[k] = v; else n.setAttribute(k, v === true ? '' : v); }); kids.flat(2).forEach(k => { if (k != null && k !== false && k !== '') n.append(k); }); return n; };
    const call = (what, more) => fetch(S.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(Object.assign({ action: 'smwp_setup', nonce: S.nonce, do: what }, more)) }).then(r => r.text()).then(t => { let a = null; try { a = JSON.parse(t); } catch (e) { a = null; } if (a && a.success) return a.data; throw new Error((a && a.data && a.data.message) || T.failed); }, () => { throw new Error(T.failed); });
    let note = null;
    const toast = (text, bad, undo) => { if (note) note.remove(); note = h('div', { class: 'smp-toast' + (bad ? ' is-bad' : ''), role: bad ? 'alert' : 'status' }, text, undo ? h('button', { type: 'button', onclick: () => { note.remove(); undo(); } }, T.undo) : null); document.body.append(note); const n = note; setTimeout(() => n.remove(), undo ? 8000 : bad ? 6000 : 3000); };

    let seq = 0;
    const field = (name, label, value, more, hint) => { const id = 'sms' + (++seq), i = h('input', Object.assign({ type: 'text', id: id, name: name, value: value == null ? '' : String(value), 'aria-describedby': hint ? id + 'h' : null }, more)); return h('div', { class: 'smp-f' }, h('label', { for: id }, h('span', {}, label)), i, hint ? h('small', { id: id + 'h' }, hint) : null); };
    const pick = (name, label, value, all) => { const id = 'sms' + (++seq); return h('div', { class: 'smp-f' }, h('label', { for: id }, h('span', {}, label)), h('select', { id: id, name: name }, Object.entries(all).map(o => h('option', { value: o[0], selected: o[0] === value }, o[1])))); };
    const tick = (name, label, on, more) => h('label', { class: 'smp-switch' }, h('input', Object.assign({ type: 'checkbox', name: name, value: '1', checked: !!on }, more)), h('i'), label);
    const link = (to, label) => h('a', { class: 'sms-a', href: to }, label);
    const cards = {}, dirty = new Set();
    window.addEventListener('beforeunload', e => { if (dirty.size) e.preventDefault(); });

    // Saves one card; the others keep what is typed in them.
    const send = (what, form, more) => {
        const body = Object.assign({}, form ? Object.fromEntries(new FormData(form)) : {}, more), b = form && form.querySelector('[type=submit]'); if (b) b.disabled = true;
        return call(what, body).then(r => { D = r.data; if (form) dirty.delete(form.dataset.at); draw(form ? form.dataset.at : ''); toast(r.say); return true; }).catch(e => { if (b) b.disabled = false; toast(e.message, true); return false; });
    };
    const form = (at, title, what, ...kids) => {
        const f = h('form', { class: 'smp-card', id: at, 'data-at': at, novalidate: true, onsubmit: e => { e.preventDefault(); send(what, f); }, oninput: () => { dirty.add(at); say.hidden = false; } }), say = h('span', { class: 'sms-unsaved', hidden: true }, T.unsaved);
        f.append(h('h2', {}, title), ...kids.flat().filter(Boolean), h('div', { class: 'sms-foot' }, h('button', { type: 'submit', class: 'button button-primary' }, T.save), say)); return f;
    };
    const hint = t => h('p', { class: 'smp-hint' }, t);

    const make = {
        ready() {
            const ok = D.checks.filter(c => c.ok).length, all = D.checks.length;
            return h('section', { class: 'smp-card', id: 'ready' }, h('h2', {}, T.ready), h('p', { class: 'smp-hint' }, ok === all ? T.allok : T.doneof.replace('%1$d', ok).replace('%2$d', all)), S.live = S.live || (window.smwpGoliveCard && window.smwpGoliveCard()), h('ol', { class: 'sms-checks' }, D.checks.map(c => h('li', { class: c.ok ? 'is-ok' : '' }, h('a', { href: c.to, onclick: c.to[0] === '#' ? e => { e.preventDefault(); const t = document.querySelector(c.to); if (t.smsOpen) t.smsOpen(); t.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' }); const i = t.querySelector('input:not([type=hidden]),.sms-foot button') || t.querySelector('button'); if (i) i.focus({ preventScroll: true }); } : null }, h('i', { 'aria-hidden': 'true' }, c.ok ? '✓' : ''), h('span', {}, h('b', {}, c.name, h('em', { class: 'screen-reader-text' }, ', ' + (c.ok ? T.done : T.open))), c.ok ? null : h('small', {}, c.why)))))));
        },
        brand() {
            const b = D.brand, id = h('input', { type: 'hidden', name: 'logo', value: String(b.logo || '') }), img = h('img', { alt: '', src: b.img || null, hidden: !b.img }), word = h('strong', { hidden: !!b.img }, b.name), show = h('div', { class: 'sms-logo' }, img, word), size = h('input', { type: 'range', name: 'size', min: '20', max: '90', value: String(b.size), 'aria-label': T.logosize });
            const name = field('name', T.name, b.name, { autocomplete: 'off' }), sizebox = h('label', { class: 'sms-size', hidden: !b.img }, T.logosize, size), off = h('button', { type: 'button', class: 'button', hidden: !b.img }, T.nologo), pickb = h('button', { type: 'button', class: 'button' }, b.img ? T.otherlogo : T.chooselogo);
            const set = (n, url) => { id.value = n || ''; img.hidden = !url; word.hidden = !!url; if (url) img.src = url; off.hidden = sizebox.hidden = !url; pickb.textContent = url ? T.otherlogo : T.chooselogo; f.dispatchEvent(new Event('input')); }, paint = () => { img.style.height = size.value + 'px'; };
            size.addEventListener('input', paint); paint(); name.querySelector('input').addEventListener('input', e => { word.textContent = e.target.value; });
            off.onclick = () => set(0, ''); pickb.onclick = () => { const m = wp.media({ title: T.logo, button: { text: T.usethis }, library: { type: 'image' }, multiple: false }); m.on('select', () => { const a = m.state().get('selection').first().toJSON(); set(a.id, ((a.sizes || {}).medium || a).url); }); m.open(); };
            const f = form('brand', T.brand, 'brand', hint(T.brandhint), id, show, h('div', { class: 'sms-foot' }, pickb, off, sizebox), h('p', { class: 'smp-hint' }, T.logohint), name); return f;
        },
        contact: () => form('contact', T.contact, 'contact', hint(T.contacthint), h('div', { class: 'sms-two' }, field('phone', T.phone, D.contact.phone, { type: 'tel', autocomplete: 'off' }), field('whatsapp', T.wa, D.contact.whatsapp, { type: 'tel', autocomplete: 'off' }), field('email', T.email, D.contact.email, { type: 'email', autocomplete: 'off' }), field('address', T.address, D.contact.address, { autocomplete: 'off' })), tick('button', T.button, D.contact.button)),
        delivery() {
            const d = D.delivery;
            if (!d.own) return h('section', { class: 'smp-card', id: 'delivery' }, h('h2', {}, T.delivery), hint(T.zones), h('ul', { class: 'sms-plain' }, d.zones.map(z => h('li', {}, z))), link(D.zoneurl, T.zoneopen));
            const keep = h('input', { type: 'hidden', name: 'areas', value: '' }), rows = h('div', { class: 'sms-areas' }), note = () => { keep.value = JSON.stringify([...rows.children].map(r => { const i = r.querySelectorAll('input'); return { places: i[0].value, price: i[1].value, days: i[2].value }; })); };
            const area = a => { const r = h('div', {}, field('', T.places, a.places, { placeholder: T.placesph }), field('', T.price + ' (' + D.sign + ')', a.price, { inputmode: 'decimal' }), field('', T.days, a.days, { placeholder: T.daysph }), h('button', { type: 'button', class: 'button', 'aria-label': T.bin + ': ' + a.places, onclick: () => { const f = r.closest('form'); r.remove(); note(); f.dispatchEvent(new Event('input')); } }, T.bin)); r.addEventListener('input', note); return r; };
            const L = D.limits; rows.append(...L.areas.map(area)); note();
            const extra = h('details', { class: 'sms-moreset', open: !!L.areas.length }, h('summary', {}, T.moreset), h('h3', {}, T.areas), rows, h('button', { type: 'button', class: 'button', onclick: () => { const r = area({ places: '', price: '', days: '' }); rows.append(r); r.querySelector('input').focus(); } }, '+ ' + T.addarea), tick('pickup', T.pickup, d.pickup), h('p', { class: 'smp-hint' }, T.zonemore, ' ', link(D.zoneurl, T.zoneopen)));
            return form('delivery', T.delivery, 'delivery', keep, h('div', { class: 'sms-two' }, field('price', T.price + ' (' + D.sign + ')', d.price, { inputmode: 'decimal' }, T.pricehint), field('free', T.free + ' (' + D.sign + ')', d.free, { inputmode: 'decimal' }, T.freehint), field('days', T.days, L.days, { placeholder: T.daysph })), extra);
        },
        pay() {
            const p = D.pay, fee = h('div', { class: 'sms-in', hidden: !p.cod }, h('div', { class: 'sms-two' }, field('codfee', T.codfee + ' (' + D.sign + ')', D.limits.codfee, { inputmode: 'decimal' }, T.nofee))), box = h('div', { class: 'sms-in', hidden: !p.bank }, hint(T.bankhint), h('div', { class: 'sms-two' }, field('bank_name', T.bankname, p.account.bank_name), field('account_name', T.holder, p.account.account_name), field('account_number', T.number, p.account.account_number, { autocomplete: 'off' }), field('iban', T.iban, p.account.iban, { autocomplete: 'off' })));
            return form('pay', T.pay, 'pay', tick('cod', T.cod, p.cod, { onchange: e => { fee.hidden = !e.target.checked; } }), fee, tick('bank', T.bank, p.bank, { onchange: e => { box.hidden = !e.target.checked; } }), box, h('p', { class: 'smp-hint' }, p.others.length ? T.others + ' ' + p.others.join(', ') + '. ' : '', T.cards, ' ', link(D.payurl, T.payopen)));
        },
        where: () => form('where', T.where, 'where', h('div', { class: 'sms-two' }, pick('country', T.country, D.country, D.countries), pick('currency', T.currency, D.currency, D.currencies)), hint(T.wherehint), tick('onlyhere', T.onlyhere, D.onlyhere)),
        courier: () => { window.smwpCourier.set(D.courier); return window.smwpCourier.card(h, form, field, send); },
        limits: () => form('limits', T.limits, 'limits', h('div', { class: 'sms-two' }, field('most', T.most, D.limits.most || '', { type: 'number', min: '1' }, T.mosthint), field('min', T.minorder + ' (' + D.sign + ')', D.limits.min, { inputmode: 'decimal' }, T.minhint)), h('p', { class: 'smp-hint' }, link(D.stockurl, T.stock))),
        offers() {
            const kinds = { percent: T.percent, fixed: T.fixed }; if (D.delivery.own && D.delivery.price) kinds.freeship = T.freeship;
            const f = h('form', { class: 'sms-new', 'data-at': 'offers', hidden: true, novalidate: true, onsubmit: e => { e.preventDefault(); send('offer', f); } }), much = field('amount', T.amount, '', { inputmode: 'decimal' }), sel = pick('kind', T.kind, 'percent', kinds), code = field('code', T.code, '', { autocomplete: 'off', placeholder: 'EID10', class: 'sms-code' });
            const unit = () => { const v = sel.querySelector('select').value; much.hidden = v === 'freeship'; much.querySelector('span').textContent = T.amount + (v === 'percent' ? ' (%)' : ' (' + D.sign + ')'); }; sel.addEventListener('change', unit); unit();
            f.append(h('div', { class: 'sms-three' }, code, sel, much, field('min', T.min + ' (' + D.sign + ')', '', { inputmode: 'decimal' }, T.optional), field('until', T.until, '', { type: 'date' }, T.optional), field('limit', T.limit, '', { type: 'number', min: '1' }, T.optional)), tick('once', T.once), h('div', { class: 'sms-foot' }, h('button', { type: 'submit', class: 'button button-primary' }, T.add), h('button', { type: 'button', class: 'button', onclick: () => { f.hidden = true; open.hidden = false; open.focus(); } }, T.close)));
            const open = h('button', { type: 'button', class: 'button', onclick: () => { f.hidden = false; open.hidden = true; code.querySelector('input').focus(); } }, '+ ' + T.new);
            return h('section', { class: 'smp-card', id: 'offers' }, h('h2', {}, T.offers), hint(T.offershint), D.offers.length ? h('ul', { class: 'sms-rows' }, D.offers.map(o => h('li', {}, h('div', {}, h('b', { class: 'sms-code' }, o.code), h('small', {}, [o.say].concat(o.more, o.used ? T.used.replace('%d', o.used) : []).join(' · '))), h('label', { class: 'smp-switch' }, h('input', { type: 'checkbox', checked: o.on, 'aria-label': T.on + ': ' + o.code, onchange: e => { const i = e.target; send('switch', null, { id: o.id, on: i.checked ? '1' : '' }).then(ok => { if (!ok) i.checked = !i.checked; }); } }), h('i')), h('button', { type: 'button', class: 'button', 'aria-label': T.bin + ': ' + o.code, onclick: () => send('bin', null, { id: o.id }).then(ok => { if (ok) toast(T.binned, false, () => send('unbin', null, { id: o.id, on: o.on ? '1' : '' })); }) }, T.bin)))) : h('p', { class: 'sms-empty' }, T.nocodes), open, f);
        },
        rules: () => h('section', { class: 'smp-card', id: 'rules' }, h('h2', {}, T.rules), hint(T.ruleshint), h('ul', { class: 'sms-rows' }, D.rules.map(r => h('li', {}, h('div', {}, h('b', {}, r.name), h('small', { class: r.state === 'live' ? 'is-live' : '' }, r.state === 'live' ? T.live : r.state ? T.draft : T.missing)), r.state ? [h('a', { class: 'button', href: r.edit, 'aria-label': T.write + ': ' + r.name }, T.write), r.state === 'live' ? h('a', { class: 'button', href: r.view, target: '_blank', rel: 'noopener', 'aria-label': T.view + ': ' + r.name }, T.view) : h('button', { type: 'button', class: 'button', 'aria-label': T.publish + ': ' + r.name, onclick: () => send('publish', null, { key: r.key }) }, T.publish)] : h('button', { type: 'button', class: 'button', 'aria-label': T.make + ': ' + r.name, onclick: () => send('make', null, { key: r.key }) }, T.make))))),
        mail() { const f = form('mail', T.mail, 'mail', field('to', T.mailto, D.mailto), hint(T.mailhint)); f.querySelector('.sms-foot').append(h('button', { type: 'button', class: 'button', onclick: () => send('mail', f, { test: '1' }) }, T.test)); return f; },
        more: () => h('section', { class: 'smp-card', id: 'more' }, h('h2', {}, T.more), h('div', { class: 'sms-links' }, D.links.map(l => link(l.to, l.name)))),
    };
    // Every subject is one line with what is set now; it opens when pressed.
    const money = v => D.sign + Number(v).toLocaleString(), join = a => a.filter(Boolean).join(', ');
    const now = {
        brand: () => D.brand.name, contact: () => join([D.contact.phone || D.contact.whatsapp, D.contact.email]) || T.notset, where: () => (D.countries[D.country] || '') + ', ' + D.sign,
        delivery: () => !D.delivery.set ? T.notset : !D.delivery.own ? D.delivery.zones.length + ' ×' : D.delivery.price ? join([money(D.delivery.price), D.delivery.free ? T.freefrom.replace('%s', money(D.delivery.free)) : '']) : T.isfree,
        pay: () => join([D.pay.cod ? T.cod : '', D.pay.bank ? T.bank : '', ...D.pay.others]) || T.notset, limits: () => join([D.limits.most ? T.atmost.replace('%d', D.limits.most) : '', D.limits.min ? T.from.replace('%s', money(D.limits.min)) : '']) || T.nolimits,
        courier: () => D.courier.cols.length ? D.courier.name || smwpCourierData.text.yours : smwpCourierData.text.own,
        offers: () => D.offers.length ? T.ncodes.replace('%d', D.offers.filter(o => o.on).length) : T.nocodes, rules: () => T.npages.replace('%1$d', D.rules.filter(r => r.state === 'live').length).replace('%2$d', D.rules.length), mail: () => D.mailto, more: () => '',
    }, shown = new Set();
    const fold = (k, n) => {
        if (!now[k]) return n; const t = n.querySelector('h2'), said = now[k](), b = h('button', { type: 'button', class: 'sms-line', 'aria-expanded': 'false' }, h('span', {}, t.textContent), h('small', { class: said === T.notset ? 'is-open' : '' }, said), h('i', { 'aria-hidden': 'true' }));
        const set = open => { n.classList.toggle('is-shut', !open); b.setAttribute('aria-expanded', String(open)); open ? shown.add(k) : shown.delete(k); }; b.onclick = () => set(n.classList.contains('is-shut')); n.smsOpen = () => set(true); t.replaceChildren(b); set(shown.has(k)); return n;
    };
    const order = ['ready', 'brand', 'contact', 'where', 'delivery', 'pay', 'limits', 'courier', 'offers', 'rules', 'mail', 'more'];
    // A card somebody is still typing in is not drawn again.
    function draw(at) {
        const had = document.activeElement && document.activeElement.closest && document.activeElement.closest('.smp-card');
        order.forEach(k => { if (cards[k] && dirty.has(k)) return; if (cards[k] && k === 'offers' && at !== 'offers') { const f = cards[k].querySelector('form'); if (f && !f.hidden) return; } const n = fold(k, make[k]()); if (cards[k]) cards[k].replaceWith(n); else root.append(n); cards[k] = n; });
        if (had && !had.isConnected && cards[had.id]) { const b = cards[had.id].querySelector('[type=submit]:not([hidden]),button'); if (b) b.focus({ preventScroll: true }); }
    }
    draw(''); const go = () => { const want = location.hash && cards[location.hash.slice(1)]; if (want) { if (want.smsOpen) want.smsOpen(); want.scrollIntoView(); } }; go(); addEventListener('hashchange', go);
})();
