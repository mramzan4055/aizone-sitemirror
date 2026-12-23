/** v15.14.0: the table for the courier: reads its headings, fills its columns. */
(function () {
    'use strict';
    const C = window.smwpCourierData; if (!C) return; const T = C.text;
    const OWN = ['no', 'name', 'phone', 'street', 'city', 'state', 'zip', 'cash', 'n', 'items', 'note', 'email'].map((f, i) => [T.cols[i], f, '']);
    const EXAMPLE = { no: '1001', when: '', date: new Date().toLocaleDateString('sv'), name: 'Ali Khan', email: 'ali@example.com', n: 2, note: 'Call before you come', to: { name: 'Ali Khan', phone: '+92 300 0000000', local: '03000000000', street: 'House 1, Street 2', city: 'Lahore', state: 'Punjab', zip: '54000', cash: '2500', total: '2500', weight: '0.5' }, items: [{ n: 2, name: 'Blue shirt', more: 'Size: M' }] };
    const DEMO = 'Shipment Ref,Consignee Name,Consignee Address,Consignee City,Consignee Mobile No,Consignee Email,COD Amount,Weight (KG),No. of Pieces,Product Detail,Special Instructions,Service Type,Shipper Name,Shipper Phone';

    // From the most particular to the most general: "Consignee Email Address" is an email, "Shipper Phone" is ours.
    const RULES = [[/(shipper|sender|pick ?up|origin|merchant|return).*(phone|mobile|cell|contact)/, 'shopphone'], [/(shipper|sender|pick ?up|merchant|return).*e-?mail/, 'shopemail'], [/(shipper|sender|pick ?up|merchant|return).*address/, 'shopaddress'], [/origin|(shipper|sender|pick ?up|merchant|return).*city/, 'text'], [/(shipper|sender|merchant|store|shop|vendor).*name|^(shipper|sender)$/, 'shop'],
        [/e-?mail/, 'email'], [/phone|mobile|cell|whatsapp|contact.*(no|num)|^contact$/, 'local'], [/address|street/, 'street'], [/city|destination/, 'city'], [/province|state|region/, 'state'], [/post(al)? ?code|zip|pin ?code/, 'zip'],
        [/cod\b|collect|cash|payable/, 'cash'], [/weight|\bkgs?\b/, 'weight'], [/piece|pcs|qty|quantity|parcels|no\.? of (item|pack|unit)/, 'n'], [/remark|instruction|note|comment|message/, 'note'], [/service|type|mode|handling|fragile|insur|country|length|width|height|account|cost cent/, 'text'], [/date/, 'date'], [/product|item|description|detail|content|commodity|goods/, 'items'], [/amount|value|total|price/, 'total'], [/ref|order|invoice|booking/, 'no'], [/name|consignee|receiver|customer|recipient/, 'name']];
    const match = head => { const x = head.toLowerCase().replace(/[_*]+/g, ' ').replace(/\s+/g, ' ').trim(), r = RULES.find(a => a[0].test(x)); return r ? r[1] : 'text'; };

    // Quotes, line breaks inside quotes, and comma, semicolon or tab between the cells.
    function rows(text) {
        const s = text.replace(/^\ufeff/, ''), line = s.split(/\r?\n/).find(x => x.trim()) || '', by = ['\t', ';', ','].map(c => [c, line.split(c).length]).sort((a, b) => b[1] - a[1])[0][0], out = [[]]; let cell = '', q = false;
        for (let i = 0; i < s.length; i++) { const c = s[i]; if (q) { if (c === '"') { if (s[i + 1] === '"') { cell += c; i++; } else q = false; } else cell += c; } else if (c === '"' && !cell) q = true; else if (c === by || c === '\n') { out[out.length - 1].push(cell.replace(/\s+/g, ' ').trim()); cell = ''; if (c === '\n') { out.push([]); if (out.length > 30) break; } } else cell += c; }
        out[out.length - 1].push(cell.replace(/\s+/g, ' ').trim()); return out;
    }
    // Some samples have a title above; the headings are the first row with three filled cells or more.
    const heads = text => { const r = rows(text).find(x => x.filter(Boolean).length > 2) || []; while (r.length && !r[r.length - 1]) r.pop(); return r.slice(0, 60); };

    const value = (o, c) => { switch (c[1]) { case 'text': return c[2]; case 'none': return ''; case 'no': case 'date': case 'n': case 'note': case 'email': return o[c[1]]; case 'items': return o.items.filter(i => !i.in).map(i => i.n + ' x ' + i.name + (i.more ? ' (' + i.more + ')' : '')).join('; '); case 'name': return o.to.name || o.name; default: return c[1] in C.shop ? C.shop[c[1]] : o.to[c[1]]; } };
    // A cell that begins like a formula is kept as text: customers write these cells.
    const cell = v => { let x = String(v == null ? '' : v).replace(/\s*[\r\n]+\s*/g, ', '); if (/^[=+\-@\t]/.test(x) && !/^\+?[\d\s().-]+$/.test(x)) x = "'" + x; return '"' + x.replace(/"/g, '""') + '"'; };
    const csv = (orders, cols) => '\ufeff' + [cols.map(c => c[0])].concat(orders.map(o => cols.map(c => value(o, c)))).map(r => r.map(cell).join(',')).join('\r\n');
    function save(orders, format) {
        const f = format || C.saved, name = (f.name || 'courier').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '') || 'courier';
        const a = document.createElement('a'); a.download = name + '-' + new Date().toLocaleDateString('sv') + '.csv'; a.href = URL.createObjectURL(new Blob([csv(orders, f.cols.length ? f.cols : OWN)], { type: 'text/csv' })); document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 9000);
    }

    /** The card in Store Settings. */
    function card(h, form, field, send) {
        let cols = C.saved.cols.map(c => c.slice()); const hint = t => h('p', { class: 'smp-hint' }, t);
        const table = h('div', { class: 'smc-cols' }), left = h('p', { class: 'smp-warn', hidden: true, role: 'status' }), store = h('input', { type: 'hidden', name: 'cols', value: JSON.stringify(cols) });
        const paste = h('textarea', { rows: '2', class: 'smc-paste', oninput: () => { if (paste.value.trim()) read(paste.value); } }), pick = h('input', { type: 'file', accept: '.csv,.txt,.tsv', class: 'screen-reader-text', tabindex: '-1', 'aria-label': T.pick, onchange: () => { const x = pick.files[0]; pick.value = ''; if (x) x.slice(0, 200000).text().then(t => { if (t.startsWith('PK') || /\.xlsx?$/i.test(x.name)) return say(T.excel); if (!name.value) name.value = x.name.replace(/\.\w+$/, ''); read(t); }); } });
        const f = form('courier', T.title, 'courier', hint(T.how), h('label', { class: 'smp-f' }, h('span', {}, T.paste), paste), h('div', { class: 'smo-line smc-from' }, h('button', { type: 'button', class: 'button', onclick: () => pick.click() }, T.pick), h('button', { type: 'button', class: 'button', onclick: () => { paste.value = DEMO.replace(/,/g, '\t'); name.value = T.demoname; read(paste.value); } }, T.demo), pick), left, table, store);
        const name = field('name', T.name, C.saved.name, { autocomplete: 'off' }), foot = f.querySelector('.sms-foot'); table.before(name); const nameBox = name; name.value = ''; Object.defineProperty(name, 'value', { get: () => nameBox.querySelector('input').value, set: v => { nameBox.querySelector('input').value = v; } }); name.value = C.saved.name;
        const say = t => { left.textContent = t; left.hidden = !t; };
        const again = h('button', { type: 'button', class: 'button', onclick: () => save([EXAMPLE], { name: name.value, cols: cols }) }, T.try), back = h('button', { type: 'button', class: 'button', onclick: () => send('courier', f, { cols: '[]', name: '' }) }, T.reset); foot.append(again, back);
        const change = () => { store.value = JSON.stringify(cols); const n = cols.filter(c => c[1] === 'text' && !c[2]).length; say(n ? T.open.replace('%d', n) : ''); f.dispatchEvent(new Event('input')); };
        function read(t) { const r = heads(t); if (r.length < 3) { say(T.few); return; } cols = r.map(x => [x, match(x), '']); show(); change(); }
        function show() {
            [table, name, again].forEach(x => { x.hidden = !cols.length; }); back.hidden = !C.saved.cols.length; f.querySelector('[type=submit]').hidden = !cols.length;
            table.replaceChildren(...(cols.length ? [h('p', { class: 'smp-hint' }, T.cities), h('div', { class: 'smc-row is-head', 'aria-hidden': 'true' }, h('b', {}, T.col), h('b', {}, T.goes), h('b', {}, T.sample))] : []), ...cols.map(c => {
                const ex = h('small', {}), own = h('input', { type: 'text', placeholder: T.textph, 'aria-label': T.textph + ': ' + c[0], value: c[2] || '', oninput: e => { e.stopPropagation(); c[2] = own.value; upd(); change(); } }), upd = () => { own.hidden = c[1] !== 'text'; ex.textContent = c[1] === 'text' ? '' : String(value(EXAMPLE, c) || '–'); row.classList.toggle('is-open', c[1] === 'text' && !c[2]); };
                const sel = h('select', { 'aria-label': T.goes + ': ' + c[0], onchange: () => { c[1] = sel.value; upd(); change(); } }, Object.entries(C.fields).map(x => h('option', { value: x[0], selected: x[0] === c[1] }, x[1]))), row = h('div', { class: 'smc-row' }, h('span', {}, c[0] || '–'), sel, h('div', {}, own, ex)); upd(); return row;
            }));
        }
        show(); return f;
    }
    window.smwpCourier = { save: save, card: card, match: match, heads: heads, set: s => { C.saved = s; } };
})();
