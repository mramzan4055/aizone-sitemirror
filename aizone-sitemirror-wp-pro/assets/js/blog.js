/**
 * v15.25.0: the Blog screen. All posts, one place to write, and how it looks.
 */
(function ($) {
    'use strict';
    const D = window.smwpBlog || {}, T = D.text || {}; let S = D.state || {};
    ['pub', 'terms', 'admin', 'media', 'write', 'fresh'].forEach(k => { D[k] = Number(D[k]); });
    const root = document.getElementById('smp'); if (!root) return;
    const h = (tag, attrs, ...kids) => {
        const n = document.createElement(tag);
        Object.entries(attrs || {}).forEach(([k, v]) => { if (v == null || v === false) return; if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (k === 'class') n.className = v; else if (k in n && k !== 'list' && typeof v !== 'string') n[k] = v; else n.setAttribute(k, v === true ? '' : v); });
        kids.flat().forEach(k => { if (k != null && k !== false) n.append(k); });
        return n;
    };
    const icon = d => { const s = h('span', { class: 'smp-i', 'aria-hidden': 'true' }); s.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="' + d + '"/></svg>'; return s; };
    const I = { plus: 'M12 5v14M5 12h14', edit: 'm4 20 4-1L19 8l-3-3L5 16zM14 7l3 3', eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z', bin: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5', back: 'M4 9h11a5 5 0 0 1 0 10H8M8 5 4 9l4 4', pic: 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15.5 9.5h.01', left: 'M15 5l-7 7 7 7' };
    const call = (what, more) => window.smwpAsk(D.ajax, Object.assign({ action: 'smwp_blog', nonce: D.nonce, do: what }, more), T.failed);
    const put = (s, ...v) => { v.forEach((x, i) => { s = s.replace('%' + (i + 1) + '$d', x).replace(/%[sd]/, x); }); return s; };

    let note = null;
    function toast(text, opt) {
        opt = opt || {}; if (note) note.remove();
        note = h('div', { class: 'smp-toast' + (opt.bad ? ' is-bad' : ''), role: opt.bad ? 'alert' : 'status' }, h('span', {}, text), opt.act ? h('button', { type: 'button', onclick: () => { note.remove(); opt.do(); } }, opt.act) : null);
        document.body.append(note); const n = note; setTimeout(() => n.remove(), opt.act ? 9000 : 4000);
    }
    const bad = e => toast(e.message || T.failed, { bad: true });
    const go = (address, fresh) => { const u = new URL(location.href); ['write', 'new', 'view'].forEach(k => u.searchParams.delete(k)); Object.entries(address).forEach(([k, v]) => u.searchParams.set(k, v)); history[fresh ? 'replaceState' : 'pushState'](null, '', u); };

    /* ---- All posts ---- */
    const ask = { word: '', cat: '', state: '', page: 1 }; let turn = 0, wait, leaving = null;
    const list = h('div', { class: 'smp-list', 'aria-live': 'polite' }), more = h('button', { type: 'button', class: 'button smp-more', hidden: true, onclick: () => { ask.page++; load(true); } }, T.more), count = h('span', { class: 'smp-count' });
    const cats = h('select', { 'aria-label': T.cat, onchange: e => { ask.cat = e.target.value; load(); } });
    const fillCats = () => { const v = cats.value; cats.replaceChildren(h('option', { value: '' }, T.allcats), ...D.cats.map(c => h('option', { value: String(c[0]) }, c[1] + ' (' + c[2] + ')'))); cats.value = v; };
    const tabs = h('div', { class: 'smp-tabs', role: 'group' }, [['', T.all], ['draft', T.draft], ['future', T.future], ['trash', T.trash]].concat(D.look ? [['look', T.look]] : []).map(s => h('button', { type: 'button', 'aria-pressed': String(s[0] === ''), 'data-state': s[0], onclick: () => tab(s[0]) }, s[1])));
    const bar = h('div', { class: 'smp-bar' }, h('input', { type: 'search', placeholder: T.search, 'aria-label': T.search, oninput: e => { clearTimeout(wait); wait = setTimeout(() => { ask.word = e.target.value; load(); }, 250); } }), cats, h('button', { type: 'button', class: 'button button-primary smp-add', onclick: () => open(0) }, icon(I.plus), T.write));
    const sub = h('div', { class: 'smp-sub' }, tabs, count), tips = h('div', {}), looks = h('div', { hidden: true }), all = h('div', {}, tips, bar, sub, list, more, looks), desk = h('div', { hidden: true });
    root.append(all, desk); fillCats();

    function tab(state, quiet) {
        tabs.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.state === state)));
        const look = state === 'look'; looks.hidden = !look; list.hidden = bar.hidden = look; count.hidden = look; more.hidden = true;
        if (!quiet) go(look ? { view: 'look' } : {}, true);
        if (look) return showLooks();
        ask.state = state; load();
    }

    function load(add) {
        if (!add) ask.page = 1; const mine = ++turn; list.classList.add('is-busy');
        return call('list', ask).then(r => {
            if (mine !== turn) return;
            list.classList.remove('is-busy'); if (!add) list.replaceChildren();
            r.rows.forEach(p => list.append(row(p)));
            const plain = !ask.word && !ask.cat && !ask.state;
            if (!list.children.length) list.append(plain ? h('div', { class: 'smb-none' }, h('h2', {}, T.first), h('p', {}, T.firsttext), h('button', { type: 'button', class: 'button button-primary', onclick: () => open(0) }, icon(I.plus), T.write)) : h('p', { class: 'smp-none' }, T.none));
            count.textContent = r.total ? (r.total === 1 ? T.one : put(T.many, r.total)) : ''; more.hidden = !Number(r.more);
        }).catch(e => { list.classList.remove('is-busy'); bad(e); });
    }

    function row(p) {
        const gone = p.state === 'trash', edit = Number(p.edit) && !gone;
        const n = h('div', { class: 'smb-row' },
            h('button', { type: 'button', class: 'smp-pic', tabindex: '-1', 'aria-hidden': 'true', disabled: !edit, onclick: () => open(p.id) }, p.img ? h('img', { src: p.img, alt: '', loading: 'lazy' }) : icon(I.pic)),
            h('div', { class: 'smp-name' }, edit ? h('button', { type: 'button', onclick: () => open(p.id) }, p.name || '…') : h('b', {}, p.name), h('small', {}, [p.date, p.cats].filter(Boolean).join(' · '))),
            h('span', { class: 'smb-state is-' + p.state }, T['is_' + p.state] || p.state),
            h('div', { class: 'smp-acts' },
                edit ? h('button', { type: 'button', class: 'smp-ib', title: T.editb, 'aria-label': T.editb + ': ' + p.name, onclick: () => open(p.id) }, icon(I.edit)) : null,
                p.link ? h('a', { class: 'smp-ib', href: p.link, target: '_blank', rel: 'noopener', title: T.view, 'aria-label': T.view + ': ' + p.name }, icon(I.eye)) : null,
                Number(p.bin) ? (gone ? h('button', { type: 'button', class: 'button', onclick: () => call('back', { id: p.id }).then(() => { toast(T.isback); load(); }).catch(bad) }, T.back) : h('button', { type: 'button', class: 'smp-ib is-bin', title: T.binit, 'aria-label': T.binit + ': ' + p.name, onclick: () => { n.classList.add('is-busy'); call('bin', { id: p.id }).then(() => { load(); toast(T.removed, { act: T.undo, do: () => call('back', { id: p.id }).then(() => { toast(T.isback); load(); }).catch(bad) }); }).catch(e => { n.classList.remove('is-busy'); bad(e); }); } }, icon(I.bin))) : null));
        return n;
    }

    /* ---- What is still to do ---- */
    function showTips() {
        const out = [], say = (words, label, what, done) => { const b = h('button', { type: 'button', class: 'button', onclick: () => { b.disabled = true; what().then(s => { S = s; showTips(); toast(done || T.saved); }).catch(e => { b.disabled = false; bad(e); }); } }, label); return h('div', { class: 'smb-tip' }, h('p', {}, words), b); };
        const ready = Number(S.on) || Number(S.legacy) || !Number(S.can), page = !!S.home;
        if (D.admin && (!page || !ready)) {
            const name = h('input', { type: 'text', value: S.name || T.blog, maxlength: '60' }), menu = h('input', { type: 'checkbox', checked: true });
            const f = h('form', { onsubmit: e => { e.preventDefault(); const b = f.querySelector('button'); b.disabled = true; call('start', { name: name.value, menu: menu.checked ? 1 : '' }).then(s => { S = s; showTips(); toast(T.started, S.home ? { act: T.open, do: () => window.open(S.home, '_blank', 'noopener') } : {}); }).catch(x => { b.disabled = false; bad(x); }); } },
                page ? null : h('label', {}, h('span', {}, T.startname), name), Number(S.menu) === 0 ? h('label', { class: 'smb-tick' }, menu, T.startmenu) : null, h('button', { class: 'button button-primary' }, T.startb));
            out.push(h('div', { class: 'smb-start' }, h('div', {}, h('h2', {}, T.start), h('p', {}, T.starttext)), f));
        } else if (D.admin && page && !Number(S.front) && Number(S.menu) === 0) out.push(say(T.nomenu, T.tomenu, () => call('tomenu'), T.inmenu));
        if (D.admin) (S.old || []).slice(0, 3).forEach(p => out.push(say(put(T.examples, p[1]), T.showreal, () => call('live', { at: p[0] }))));
        tips.replaceChildren(...out);
        const o = sub.querySelector('.smb-go'); if (o) o.remove();
        if (page) sub.append(h('a', { class: 'button smb-go', href: S.home, target: '_blank', rel: 'noopener', style: 'margin-inline-start:auto' }, T.openblog));
    }

    /* ---- How it looks ---- */
    function showLooks() {
        const L = D.look, wrap = h('div', {});
        const save = more => call('look', more).then(s => { S = s; toast(T.saved, S.home ? { act: T.open, do: () => window.open(more.post && L.seen ? L.seen : S.home, '_blank', 'noopener') } : {}); showTips(); }).catch(e => { bad(e); throw e; });
        const group = (what, title) => { const g = h('div', { class: 'smb-looks', role: 'group', 'aria-label': title }); (L[what] || []).forEach(x => { const pic = h('i', { 'aria-hidden': 'true' }), in_ = h('div', {}), glass = in_.attachShadow({ mode: 'open' }); glass.innerHTML = '<style>*{box-sizing:border-box}:host{font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}</style>' + x[3]; pic.append(in_);   // The styles of WordPress stay outside.

            g.append(h('button', { type: 'button', class: 'smb-look', 'aria-pressed': String(L.now[what] === x[0]), onclick: e => { const b = e.currentTarget; save({ [what]: x[0] }).then(() => { L.now[what] = x[0]; g.querySelectorAll('.smb-look').forEach(o => o.setAttribute('aria-pressed', String(o === b))); }).catch(() => {}); } }, pic, h('b', {}, x[1]), h('small', {}, x[2]))); }); return [h('h2', { class: 'smb-h' }, title), g]; };
        const tick = (k, words, hint) => h('label', { class: 'smp-switch' }, h('input', { type: 'checkbox', checked: !!Number(L.set[k]), onchange: e => { const v = e.target.checked ? 1 : 0; save({ [k]: v || '' }).then(() => { L.set[k] = v; }).catch(() => { e.target.checked = !v; }); } }), h('i'), h('span', {}, words, hint ? h('small', { class: 'smp-hint', style: 'display:block;margin:0;font-weight:400' }, hint) : null));
        wrap.append(...group('list', T.listlook), ...group('post', T.postlook));
        if (Number(S.legacy)) wrap.append(h('p', { class: 'smp-warn' }, T.legacy));
        wrap.append(h('div', { class: 'smp-card smb-set' }, tick('on', T.on, T.onhint), tick('author', T.author), tick('share', T.share), tick('more', T.morep), tick('toc', T.toc), tick('progress', T.progress),
            h('label', { class: 'smp-f' }, h('span', {}, T.intro), h('input', { type: 'text', value: L.set.intro || '', maxlength: '160', onchange: e => save({ intro: e.target.value }).then(() => { L.set.intro = e.target.value; }).catch(() => {}) }))));
        looks.replaceChildren(wrap);
    }

    /* ---- Writing ---- */
    const blank = () => ({ id: 0, name: '', text: '', lead: '', pic: null, in: [], tags: '', when: '', may: 0, state: 'draft', place: ['', ''], seen: '', slug: '', link: '' });
    const store = id => 'smwp-post-' + (id || 'new');
    const shelf = { get: id => { try { return JSON.parse(localStorage.getItem(store(id)) || 'null'); } catch (e) { return null; } }, set: (id, v) => { try { if (v) localStorage.setItem(store(id), JSON.stringify(v)); else localStorage.removeItem(store(id)); } catch (e) { /* Private window or full: only the safety copy is missing. */ } } };

    function open(id, quiet) {
        const start = p => { if (!quiet) go(p.id ? { write: p.id } : { new: 1 }); all.hidden = true; desk.hidden = false; paper(p); window.scrollTo(0, 0); };
        if (!id) return start(blank());
        root.classList.add('is-busy');
        return call('read', { id }).then(start).catch(e => { bad(e); close(true); }).finally(() => root.classList.remove('is-busy'));
    }
    function close(quiet) { if (leaving) leaving.end(); leaving = null; desk.replaceChildren(); desk.hidden = true; all.hidden = false; if (!quiet) go({}); load(); }

    function paper(p) {
        let dirty = false, busy = false, timer; const box = 'smb-text';
        const field = (words, el, hint) => h('label', { class: 'smp-f' }, h('span', {}, words), el, hint ? h('small', {}, hint) : null);
        const title = h('textarea', { class: 'smb-title', rows: '1', placeholder: T.titlehint, 'aria-label': T.title, maxlength: '200', oninput: () => { tall(); touch(); }, onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); const m = window.tinymce && tinymce.get(box); if (m) m.focus(); } } }); title.value = p.name === 'Untitled' ? '' : p.name;
        const tall = () => { if (CSS.supports('field-sizing', 'content')) return; title.style.height = 'auto'; title.style.height = title.scrollHeight + 'px'; };
        const text = h('textarea', { id: box, rows: '18', 'aria-label': T.text }); text.value = p.text || '';
        const lead = h('textarea', { rows: '3', maxlength: '400', oninput: touch }); lead.value = p.lead || '';
        const tags = h('input', { type: 'text', value: p.tags || '', oninput: touch }), when = h('input', { type: 'datetime-local', value: p.when || '', oninput: () => { touch(); names(); } }), may = h('input', { type: 'checkbox', checked: !!Number(p.may), onchange: touch }), slug = h('input', { type: 'text', value: p.slug || '', oninput: touch });
        const words = h('p', { class: 'smb-words', 'aria-live': 'off' });

        let pic = p.pic; const cover = h('div', {});
        const drawPic = () => cover.replaceChildren(...[h('button', { type: 'button', class: 'smb-cover' + (pic ? ' has-pic' : ''), 'aria-label': pic ? T.change : T.choose, disabled: !D.media, onclick: () => { const f = wp.media({ title: T.pic, button: { text: T.use }, library: { type: 'image' }, multiple: false }); f.on('select', () => { const a = f.state().get('selection').first().toJSON(); pic = { id: a.id, img: ((a.sizes || {}).large || (a.sizes || {}).medium || a).url }; drawPic(); touch(); }); f.open(); } }, pic ? h('img', { src: pic.img, alt: '' }) : h('span', {}, icon(I.pic), T.choose)), pic ? h('button', { type: 'button', class: 'smp-link', onclick: () => { pic = null; drawPic(); touch(); } }, T.takeout) : null, h('p', { class: 'smp-hint' }, T.pichint)].filter(Boolean));

        let chosen = new Set((p.in || []).map(Number)); const chips = h('div', { class: 'smp-cats' });
        const drawCats = () => chips.replaceChildren(...D.cats.map(c => h('label', {}, h('input', { type: 'checkbox', checked: chosen.has(c[0]), onchange: e => { e.target.checked ? chosen.add(c[0]) : chosen.delete(c[0]); touch(); } }), h('span', {}, c[1]))));
        const fresh = h('input', { type: 'text', placeholder: T.newcat, 'aria-label': T.newcat, maxlength: '80', onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); addCat(); } } });
        const addCat = () => { const name = fresh.value.trim(); if (!name) { fresh.focus(); return; } call('cat', { name }).then(r => { D.cats = r.cats; chosen.add(Number(r.id)); fresh.value = ''; drawCats(); fillCats(); touch(); }).catch(bad); };

        const live = () => p.state === 'publish' || p.state === 'future' || p.state === 'private';
        const later = () => when.value && new Date(when.value) > new Date();
        const quiet = h('button', { type: 'button', class: 'button', onclick: () => save(false) }), main = h('button', { type: 'button', class: 'button button-primary', onclick: () => save(true) });
        const see = h('a', { class: 'button', target: '_blank', rel: 'noopener', hidden: true });
        const state = h('span', { class: 'smb-state' });
        const names = () => { quiet.textContent = live() ? T.todraft : T.savedraft; main.textContent = !D.pub && !live() ? T.send : live() ? T.update : later() ? T.plan : T.publishb; state.className = 'smb-state is-' + p.state; state.textContent = T['is_' + p.state] || ''; state.hidden = !p.id; see.hidden = !p.link; see.href = p.link || '#'; see.textContent = p.state === 'publish' ? T.open : T.preview; };

        const editor = () => window.tinymce && tinymce.get(box);
        const body = () => { const m = editor(); return m && !m.isHidden() ? m.getContent() : text.value; };
        const now = () => ({ id: p.id, name: title.value.trim(), text: p.place[0] ? undefined : body(), lead: lead.value, pic: pic ? { id: pic.id, img: pic.img } : null, in: [...chosen], tags: tags.value, when: when.value, may: may.checked ? 1 : 0, slug: slug.value, seen: p.seen });
        function tell() { const n = (new DOMParser().parseFromString(body() || '', 'text/html').body.textContent.trim().match(/\S+/g) || []).length; words.textContent = n ? put(T.words, n, Math.max(1, Math.round(n / 210))) : ''; }
        function touch() { dirty = true; clearTimeout(timer); timer = setTimeout(() => { shelf.set(p.id, Object.assign({ at: Date.now() }, now())); if (!p.place[0]) tell(); }, 900); }

        async function save(on, over) {
            if (busy) return; if (on && !title.value.trim()) { toast(T.titlehint, { bad: true }); title.focus(); return; }
            busy = true; desk.classList.add('is-busy'); [quiet, main].forEach(b => { b.disabled = true; }); const was = p.state, first = p.id;
            try {
                const r = await call('save', { post: JSON.stringify(Object.assign(now(), { live: on ? 1 : 0, over: over ? 1 : 0 })) });
                clearTimeout(timer); shelf.set(first, null); dirty = false; p = r.post; const m = editor(); if (m) m.setDirty(false); D.cats = r.cats; when.value = p.when || ''; slug.value = p.slug || ''; go({ write: p.id }, true); names(); fillCats();
                toast(p.state === 'future' ? T.planned : p.state === 'publish' && was !== 'publish' ? T.live : T.saved, p.link && p.state === 'publish' ? { act: T.open, do: () => window.open(p.link, '_blank', 'noopener') } : {});
            } catch (e) { if (e.message === T.newer) toast(T.newer, { bad: true, act: T.over, do: () => save(on, true) }); else bad(e); }
            busy = false; desk.classList.remove('is-busy'); [quiet, main].forEach(b => { b.disabled = false; });
        }
        const leave = async () => { if (dirty && !await window.smwpSure(T.leave + '\n' + T.leavetext, T.go)) return; if (dirty) shelf.set(p.id, null); close(); };

        desk.replaceChildren(
            h('div', { class: 'smb-head' }, h('button', { type: 'button', class: 'button', onclick: leave }, icon(I.left), T.close), state, see, quiet, main),
            h('div', { class: 'smb-write' },
                h('div', { class: 'smb-paper' }, title, p.place[0] ? h('p', { class: 'smp-warn' }, T[p.place[0]] + ' ', h('a', { href: p.place[1] }, T.openit)) : D.media ? h('div', { class: 'smb-add' }, h('button', { type: 'button', class: 'button', onclick: () => { window.wpActiveEditor = box; wp.media.editor.open(box, { frame: 'post', state: 'insert', title: T.addmedia, multiple: true }); } }, icon(I.pic), T.addmedia), h('small', {}, T.tube)) : null, p.place[0] ? null : text, words),
                h('div', { class: 'smb-side' },
                    h('section', { class: 'smp-card' }, h('h3', {}, T.pic), cover),
                    h('section', { class: 'smp-card' }, h('h3', {}, T.cat), chips, D.terms ? h('div', { class: 'smp-both' }, fresh, h('button', { type: 'button', class: 'button', onclick: addCat }, T.addcat)) : null),
                    h('section', { class: 'smp-card' }, field(T.lead, lead, T.leadhint), field(T.when, when, T.whenhint + (D.zone ? ' ' + put(T.zone, D.zone) : '')),
                        h('details', {}, h('summary', {}, T.more_set), h('label', { class: 'smb-tick' }, may, T.may), field(T.tags, tags), field(T.slug, slug))))));
        drawPic(); drawCats(); names(); tall();
        if (!p.place[0]) {
            wp.editor.initialize(box, { mediaButtons: false, quicktags: false, tinymce: { wpautop: true, toolbar1: 'formatselect,bold,italic,link,bullist,numlist,blockquote,alignleft,aligncenter,hr,removeformat,undo,redo', toolbar2: '', block_formats: T.para + '=p;' + T.big + '=h2;' + T.small + '=h3', height: 460, body_class: 'smb-page', content_style: 'body.smb-page{max-width:720px;margin:18px auto;padding:0 18px;font:18px/1.7 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;color:#1e293b}h2{font-size:27px;line-height:1.3}h3{font-size:22px}img{max-width:100%;height:auto;border-radius:10px}blockquote{margin:1.4em 0;padding-left:20px;border-left:4px solid #0566d8;font-size:20px}', setup: m => { m.on('input change undo redo ExecCommand', () => { if (m.isDirty()) touch(); }); m.on('init', tell); m.on('SetContent', e => { if (!e.initial && e.selection) touch(); }); } } });
        }
        // A safety copy from a closed window or a lost connection.
        const kept = shelf.get(p.id), bare = s => String(s || '').replace(/<[^>]*>|&nbsp;|\s+/g, '');
        if (kept && (kept.name || kept.text) && (kept.name !== title.value.trim() || kept.lead !== lead.value || kept.text !== undefined && bare(kept.text) !== bare(p.text))) desk.querySelector('.smb-write').before(((bar) => { bar = h('div', { class: 'smb-tip' }, h('p', {}, T.kept), h('span', { class: 'smp-both' }, h('button', { type: 'button', class: 'button button-primary', onclick: () => { title.value = kept.name || ''; if (kept.text !== undefined) { const m = editor(); text.value = kept.text; if (m) m.setContent(kept.text); } lead.value = kept.lead || ''; tags.value = kept.tags || ''; when.value = kept.when || ''; may.checked = !!kept.may; pic = kept.pic; chosen = new Set(kept.in || []); drawPic(); drawCats(); tall(); names(); touch(); bar.remove(); } }, T.bring), h('button', { type: 'button', class: 'button', onclick: () => { shelf.set(p.id, null); bar.remove(); } }, T.drop))); return bar; })());
        leaving = { dirty: () => dirty, ask: leave, end: () => { clearTimeout(timer); if (window.wp && wp.editor && editor()) wp.editor.remove(box); } };
        if (!p.id) title.focus();
    }

    window.addEventListener('beforeunload', e => { if (leaving && leaving.dirty()) { e.preventDefault(); e.returnValue = ''; } });
    window.addEventListener('popstate', async () => {
        const q = new URLSearchParams(location.search), id = Number(q.get('write') || 0);
        if (leaving) { if (leaving.dirty() && !await window.smwpSure(T.leave + '\n' + T.leavetext, T.go)) { go({ write: id || '' }); return; } leaving.end(); leaving = null; desk.replaceChildren(); }
        if (id || q.has('new')) open(id, true); else { desk.hidden = true; all.hidden = false; load(); }
    });

    showTips();
    // WordPress prints the settings of its text editor at the very end of the page.
    $(() => { if (D.write || D.fresh) open(D.write, true); else if (new URLSearchParams(location.search).get('view') === 'look' && D.look) tab('look', true); else load(); });
}(jQuery));
