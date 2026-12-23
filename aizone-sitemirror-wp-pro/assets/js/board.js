/** v15.12.0: send an order and correct a number right on the dashboard. */
(function () {
    'use strict';
    const box = document.querySelector('.smb[data-ajax]'); if (!box) return; const D = box.dataset;
    const post = (action, nonce, more) => fetch(D.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(Object.assign({ action: action, nonce: nonce }, more)) }).then(r => r.text()).then(t => { let a = null; try { a = JSON.parse(t); } catch (e) { a = null; } if (a && a.success) return a.data; throw new Error((a && a.data && a.data.message) || D.failed); }, () => { throw new Error(D.failed); });
    const sorry = (row, e) => { row.classList.remove('is-busy'); let p = row.querySelector('.smb-bad'); if (!p) { p = document.createElement('p'); p.className = 'smb-bad'; p.setAttribute('role', 'alert'); row.append(p); } p.textContent = e.message; };
    const less = () => document.querySelectorAll('.smd b,.smb [data-wait],#toplevel_page_ai-site-importer .awaiting-mod').forEach(b => { const n = Number(b.textContent.replace(/\D/g, '')) - 1; if (n >= 0) b.textContent = n; if (!n && !b.hasAttribute('data-wait')) b.remove(); });
    box.querySelectorAll('.smb-order details').forEach(d => d.addEventListener('toggle', () => { if (!d.open) return; box.querySelectorAll('.smb-order details[open]').forEach(o => { if (o !== d) o.open = false; }); d.querySelector('input').focus(); }));
    box.addEventListener('submit', e => {
        const f = e.target.closest('[data-send]'); if (!f) return; e.preventDefault(); const row = f.closest('li'); row.classList.add('is-busy');
        post('smwp_orders', D.orders, { do: 'sent', id: f.dataset.send, number: f.number.value, tell: f.tell.checked ? '1' : '' }).then(() => {
            const d = row.querySelector('details'), t = document.createElement('span'), u = document.createElement('button'); row.classList.remove('is-busy'); d.remove();
            t.className = 'smb-sent'; t.setAttribute('role', 'status'); t.textContent = '✓ ' + D.sent; u.type = 'button'; u.className = 'smb-btn'; u.textContent = D.undo; t.append(u); row.append(t); u.focus(); less();
            u.onclick = () => { row.classList.add('is-busy'); post('smwp_orders', D.orders, { do: 'back', id: f.dataset.send }).then(() => location.reload()).catch(x => sorry(row, x)); };
        }).catch(x => sorry(row, x));
    });
    box.addEventListener('change', e => {
        const i = e.target.closest('[data-stock]'); if (!i) return; const row = i.closest('li'); row.classList.add('is-busy');
        post('smwp_products', D.products, { do: 'stock', id: i.dataset.stock, value: i.value, seen: i.dataset.seen }).then(r => { const it = r.items.find(x => String(x.id) === i.dataset.stock) || r.items[0]; row.classList.remove('is-busy'); row.classList.add('is-ok'); i.value = typeof it.left === 'number' ? it.left : ''; i.dataset.seen = i.value; const t = row.querySelector('small'); t.textContent = '✓'; i.className = ''; }).catch(x => sorry(row, x));
    });
})();
