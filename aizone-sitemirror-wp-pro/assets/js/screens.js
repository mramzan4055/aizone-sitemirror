/** v15.18.0: small helpers of the tool screens. */
(function () {
    'use strict';
    const root = document.querySelector('.smf'); if (!root) return; const page = new URLSearchParams(location.search).get('page') || '';
    const keep = { get: () => { try { return JSON.parse(sessionStorage.getItem('smf-' + page) || '[]'); } catch (e) { return []; } }, set: v => { try { sessionStorage.setItem('smf-' + page, JSON.stringify(v)); } catch (e) { /* Private window: nothing is remembered. */ } } };
    /* Long screens: every part is one line until it is pressed. */
    if (page === 'ai-site-tools' || page === 'ai-site-templates') {
        const open = keep.get(), at = location.hash.slice(1);
        root.querySelectorAll('.importer-card:not(.is-open)').forEach(card => {
            const head = card.querySelector(':scope>.card-header'), title = head && head.querySelector('h2'); if (!title) return; const name = title.textContent.trim(), b = document.createElement('button'); b.type = 'button'; b.append(...title.childNodes); title.append(b); card.classList.add('smf-fold');
            const set = (on, user) => { card.classList.toggle('is-on', on); b.setAttribute('aria-expanded', String(on)); if (on) window.dispatchEvent(new Event('resize')); if (user) keep.set(keep.get().filter(x => x !== name).concat(on ? name : [])); };
            head.addEventListener('click', e => { if (e.target.closest('a,input,select')) return; set(!card.classList.contains('is-on'), true); }); card.addEventListener('submit', () => set(true, true));
            set(open.includes(name) || !!at && (card.id === at || !!card.querySelector('#' + CSS.escape(at))) || !!card.querySelector('[role=status],.importer-alert'));
        });
        if (at) { const n = document.getElementById(at); if (n) n.scrollIntoView(); }
    }
    /* A box belongs to the words above it: press the words, or hear them read out. */
    let count = 0; root.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=submit]),select,textarea').forEach(f => {
        if (f.labels && f.labels.length || f.getAttribute('aria-label') || f.getAttribute('aria-labelledby')) return; let p = f.previousElementSibling; while (p && p.tagName !== 'LABEL') p = p.previousElementSibling;
        if (p && !p.htmlFor && !p.querySelector('input,select,textarea')) { f.id = f.id || 'smf-f' + (++count); p.htmlFor = f.id; return; }
        const c = f.closest('.importer-card'), h = c && c.querySelector('h2'), near = f.closest('div') && f.closest('div').querySelector('strong,b,h3,h4'); if (h || near) f.setAttribute('aria-label', ((near || h).textContent || '').trim());
    });
    /* Find a page. */
    const find = document.getElementById('ais-editor-page-search');
    if (find) find.addEventListener('input', () => { const w = find.value.toLowerCase().trim(); let all = 0; root.querySelectorAll('.smf-group').forEach(g => { let n = 0; g.querySelectorAll('.ais-editor-page-card').forEach(c => { c.hidden = !!w && !c.dataset.search.includes(w); if (!c.hidden) n++; }); g.hidden = !n; all += n; }); document.getElementById('ais-editor-page-empty').hidden = !!all; });
    /* Messages: the button appears when something is ticked. */
    const mails = root.querySelector('.smf-mails');
    if (mails) { const all = mails.querySelector('[data-all]'), one = () => [...mails.querySelectorAll('[name="ids[]"]')], go = mails.querySelector('button[name=do]'), word = go.textContent, look = () => { const n = one().filter(x => x.checked).length; go.hidden = !n; go.textContent = word + ' (' + n + ')'; all.checked = n > 0 && n === one().length; all.indeterminate = n > 0 && !all.checked; }; all.addEventListener('change', () => { one().forEach(x => { x.checked = all.checked; }); look(); }); mails.addEventListener('change', e => { if (e.target !== all) look(); }); look(); }
    root.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', () => { const t = b.dataset.copy, ok = () => { b.textContent = b.dataset.done; }, old = () => { const x = document.createElement('textarea'); x.value = t; document.body.append(x); x.select(); document.execCommand('copy'); x.remove(); ok(); }; if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(ok, old); else old(); }));
    /* Parts of a form that matter only with one choice. */
    root.querySelectorAll('[data-if]').forEach(box => { const [n, v] = box.dataset.if.split('='), form = box.closest('form'), look = () => { const f = [...form.querySelectorAll('[name="' + n + '"]')], on = v === undefined ? f.some(x => x.checked) : f.some(x => (x.type === 'radio' ? x.checked : true) && x.value === v); box.hidden = !on; }; form.addEventListener('change', look); look(); });
    /* A form that is on its way cannot be sent a second time. */
    root.addEventListener('submit', e => { if (e.defaultPrevented) return; const b = e.submitter; if (b && !/export|_file/.test((e.target.querySelector('[name=action],[name=do]') || {}).value || '')) setTimeout(() => { b.disabled = true; setTimeout(() => { b.disabled = false; }, 6000); }, 0); });
})();
