/**
 * v15.9.0: inside the page, for people who change words and pictures only.
 * Every piece that may change was numbered by the server (data-smc).
 */
(function () {
    'use strict';
    if (window.parent === window) return;
    const tell = m => window.parent.postMessage(Object.assign({ app: 'smwp-words' }, m), location.origin);
    const at = n => document.querySelector('[data-smc="' + (+n) + '"]');
    const first = {};
    let open = null, before = '';

    const css = document.createElement('style');
    css.textContent = '[data-smc][data-smk=text]:hover{outline:2px solid #1763eb!important;outline-offset:3px;cursor:text!important}'
        + '[data-smc][data-smk=pic]:hover{outline:3px solid #1763eb!important;outline-offset:-3px;cursor:pointer!important}'
        + '[data-smc][contenteditable]{outline:2px solid #1763eb!important;outline-offset:3px;user-select:text!important;-webkit-user-select:text!important;cursor:text!important}'
        + '#smc-tip{position:fixed;z-index:2147483647;display:flex;gap:2px;background:#172136;border-radius:9px;padding:4px;box-shadow:0 8px 26px #0004}'
        + '#smc-tip button{all:unset;font:600 13px/1 -apple-system,"Segoe UI",sans-serif;color:#fff;padding:10px 12px;border-radius:6px;cursor:pointer}#smc-tip button:hover,#smc-tip button:focus-visible{background:#ffffff2e}'
        + '*,*::before,*::after{animation-play-state:paused!important}';
    document.head.appendChild(css);

    const tip = document.createElement('div');
    tip.id = 'smc-tip';
    tip.hidden = true;
    tip.style.display = 'none';
    document.body.appendChild(tip);
    let tipFor = null;
    function place() {
        if (!tipFor) return;
        const r = tipFor.getBoundingClientRect(), h = tip.offsetHeight;
        tip.style.top = Math.max(6, Math.min(r.top - h - 8 > 6 ? r.top - h - 8 : r.bottom + 8, innerHeight - h - 6)) + 'px';
        tip.style.left = Math.max(6, Math.min(r.left, innerWidth - tip.offsetWidth - 6)) + 'px';
    }
    function showTip(el, items) {
        tipFor = el;
        tip.textContent = '';
        items.forEach(([label, fn]) => {
            const b = document.createElement('button');
            b.type = 'button'; b.textContent = label;
            b.addEventListener('mousedown', e => e.preventDefault());
            b.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); fn(); });
            tip.appendChild(b);
        });
        tip.style.display = 'flex';
        place();
    }
    const hideTip = () => { tipFor = null; tip.style.display = 'none'; };

    const read = el => el.dataset.smk === 'pic' ? { src: el.getAttribute('src'), srcset: el.getAttribute('srcset'), alt: el.getAttribute('alt') } : { h: el.innerHTML, u: el.getAttribute('href') };
    function write(el, v) {
        if (el.dataset.smk === 'pic') {
            ['src', 'srcset', 'alt'].forEach(k => { if (v[k] == null) el.removeAttribute(k); else el.setAttribute(k, v[k]); });
        } else {
            if (el.dataset.smk === 'text') el.innerHTML = v.h;
            if (el.tagName === 'A' && v.u != null) el.setAttribute('href', v.u);
        }
    }
    const start = el => { const n = el.dataset.smc; if (!(n in first)) first[n] = read(el); return read(el); };
    const changed = (el, was, now) => tell({ type: 'change', n: el.dataset.smc, before: was, now: now, first: el.dataset.smk === 'pic' ? first[el.dataset.smc].src : first[el.dataset.smc].h });

    function finish() {
        if (!open) return;
        const el = open;
        open = null;
        hideTip();
        el.removeAttribute('contenteditable');
        el.removeAttribute('spellcheck');
        if (!el.textContent.trim()) { write(el, before); tell({ type: 'closed', text: 'Text cannot be empty here. To remove a part, ask the person who edits the design.' }); return; }
        if (el.innerHTML !== before.h) changed(el, before, { h: el.innerHTML });
    }

    const mark = cmd => { document.execCommand('styleWithCSS', false, false); document.execCommand(cmd); };
    function edit(el) {
        if (open === el) return;
        finish();
        before = start(el);
        open = el;
        el.setAttribute('contenteditable', 'true');
        el.setAttribute('spellcheck', 'true');
        el.focus();
        const link = el.closest('a[data-smc]');
        const items = [['Bold', () => mark('bold')], ['Italic', () => mark('italic')]];
        if (link || el.querySelector('a[href]')) items.push(['Link address', () => { const a = link || el.querySelector('a[href]'); tell({ type: 'link', n: (link || el).dataset.smc, inside: !link, href: a.getAttribute('href') || '' }); }]);
        items.push(['Done', finish]);
        showTip(el, items);
    }

    document.addEventListener('click', e => {
        if (tip.contains(e.target)) return;
        e.preventDefault();
        e.stopPropagation();
        let el = e.target.closest('[data-smc]');
        // A picture under a transparent cover, such as a card that is one big link.
        const pic = el && el.dataset.smk === 'pic' ? el : document.elementsFromPoint(e.clientX, e.clientY).find(x => x.matches('[data-smk=pic]'));
        if (el && el.dataset.smk === 'text') { edit(el); return; }
        finish();
        if (pic) {
            const link = pic.closest('a[data-smc]');
            const items = [['Change picture', () => { hideTip(); tell({ type: 'pic', n: pic.dataset.smc, alt: pic.getAttribute('alt') || '' }); }]];
            if (link) items.push(['Link address', () => { hideTip(); tell({ type: 'link', n: link.dataset.smc, href: link.getAttribute('href') || '' }); }]);
            showTip(pic, items);
            tip.firstChild.focus();
            return;
        }
        if (el && el.dataset.smk === 'link') { showTip(el, [['Link address', () => { hideTip(); tell({ type: 'link', n: el.dataset.smc, href: el.getAttribute('href') || '' }); }]]); return; }
        hideTip();
        const shared = e.target.closest('[data-ais-part],[data-ais-global]');
        if (shared) tell({ type: 'closed', text: 'This part is shared by several pages. Ask an administrator to change it.' });
    }, true);
    ['mousedown', 'submit', 'dblclick'].forEach(t => document.addEventListener(t, e => {
        if (tip.contains(e.target)) return;
        if (t === 'submit') e.preventDefault();
        if (!e.target.closest('[contenteditable]')) e.stopPropagation();
        if (t === 'mousedown' && e.target.closest('a,button,label,summary') && !e.target.closest('[contenteditable]')) e.preventDefault();
    }, true));
    document.addEventListener('keydown', e => {
        if (open) {
            if (e.key === 'Escape') { e.preventDefault(); write(open, before); const el = open; open = null; el.removeAttribute('contenteditable'); hideTip(); return; }
            // One piece stays one piece: Enter makes a new line, never a new block.
            if (e.key === 'Enter') { e.preventDefault(); if (/^(P|LI|DIV|BLOCKQUOTE|TD|DD)$/.test(open.tagName)) document.execCommand('insertLineBreak'); else finish(); return; }
        }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); finish(); tell({ type: 'key', key: 's', ctrlKey: true }); }
    }, true);
    document.addEventListener('paste', e => {
        if (!open) return;
        e.preventDefault();
        document.execCommand('insertText', false, (e.clipboardData.getData('text/plain') || '').replace(/\s*\n\s*/g, ' '));
    }, true);
    document.addEventListener('drop', e => e.preventDefault(), true);
    addEventListener('scroll', place, true);
    addEventListener('resize', place);

    addEventListener('message', e => {
        if (e.origin !== location.origin || e.source !== window.parent || !e.data || e.data.app !== 'smwp-words') return;
        const m = e.data;
        if (m.type === 'finish') finish();
        if (m.type === 'saved') Object.keys(first).forEach(n => delete first[n]);
        const el = m.n != null ? at(m.n) : null;
        if (m.type === 'undo' && el) { if (open) finish(); write(el, m.value); }
        if (m.type === 'picture' && el) {
            const was = start(el);
            write(el, { src: m.src, srcset: null, alt: m.alt });
            changed(el, was, { id: m.id, alt: m.alt, src: m.src });
        }
        if (m.type === 'address' && el && m.href) {
            const was = open === el ? before : start(el);
            if (m.inside) {
                const a = el.querySelector('a[href]');
                if (a) a.setAttribute('href', m.href);
                if (open !== el) changed(el, was, { h: el.innerHTML });
            } else {
                el.setAttribute('href', m.href);
                changed(el, was, { u: m.href });
            }
        }
        if (m.type === 'restore') {
            let lost = 0;
            Object.keys(m.changes || {}).forEach(n => {
                const c = m.changes[n], kind = c.id ? 'pic' : c.h != null ? 'text' : '';
                const same = x => x && (kind === 'pic' ? x.getAttribute('src') : x.innerHTML) === c.o;
                let x = at(n);
                // The page changed: look for the same words elsewhere.
                if (kind && !same(x)) { const all = Array.from(document.querySelectorAll('[data-smk=' + kind + ']')).filter(same); x = all.length === 1 ? all[0] : null; }
                if (!x) { lost++; return; }
                const was = start(x), now = Object.assign({}, c);
                delete now.o;
                if (kind === 'pic') write(x, { src: c.src, srcset: null, alt: c.alt });
                else write(x, { h: c.h != null ? c.h : was.h, u: c.u != null ? c.u : was.u });
                changed(x, was, now);
            });
            if (lost) tell({ type: 'closed', text: lost + ' of your changes no longer fit, because that part of the page is different now.' });
        }
    });
    tell({ type: 'ready' });
})();
