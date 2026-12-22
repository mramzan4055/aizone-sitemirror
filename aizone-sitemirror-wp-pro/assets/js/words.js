/**
 * v15.9.0: the bar around the page for people who change words and pictures
 * only. It keeps the list of changes; the server puts them into the page.
 */
(function () {
    'use strict';
    const D = window.smwpWords, UI = window.smUI;
    const $ = id => document.getElementById(id);
    const frame = $('smc-frame'), save = $('smc-save'), undo = $('smc-undo'), state = $('smc-state'), stage = frame.parentElement;
    const sid = Array.from(crypto.getRandomValues(new Uint8Array(12)), n => (n % 36).toString(36)).join('');
    const store = 'smwp-words-' + D.user + '-' + D.post;
    let changes = {}, steps = [], token = D.token, busy = false, picker = null;

    const send = m => frame.contentWindow.postMessage(Object.assign({ app: 'smwp-words' }, m), location.origin);
    const count = () => Object.keys(changes).length;
    function keep() {
        // A closed tab or a lost connection must not cost anybody their words.
        try { if (count()) localStorage.setItem(store, JSON.stringify(changes)); else localStorage.removeItem(store); } catch (e) { /* private window */ }
    }
    function paint(text) {
        save.disabled = busy || !count();
        undo.disabled = busy || !steps.length;
        state.textContent = text != null ? text : count() ? 'Not saved yet' : '';
    }

    window.addEventListener('message', e => {
        if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data || e.data.app !== 'smwp-words') return;
        const m = e.data;
        if (m.type === 'ready') {
            let old = null;
            try { old = JSON.parse(localStorage.getItem(store) || 'null'); } catch (x) { old = null; }
            if (old && Object.keys(old).length) {
                UI.ask({ title: 'You have changes that were not saved', text: 'They are from your last visit to this page.', cancel: false,
                    buttons: [{ label: 'Throw away', value: false }, { label: 'Put them back', value: true, kind: 'primary' }] }).then(ok => {
                    if (ok) send({ type: 'restore', changes: old }); else { localStorage.removeItem(store); }
                });
            }
        }
        if (m.type === 'change') {
            steps.push({ n: m.n, before: m.before, had: changes[m.n] });
            changes[m.n] = Object.assign({}, changes[m.n], m.now, { o: (changes[m.n] || {}).o || m.first });
            keep(); paint();
        }
        if (m.type === 'pic') choose(m);
        if (m.type === 'link') askLink(m);
        if (m.type === 'closed') UI.toast(m.text);
        if (m.type === 'key') key(m);
    });

    function choose(m) {
        if (!D.upload || !window.wp || !wp.media) { UI.tell('You cannot choose pictures', 'Your account may not open the Media Library. Ask the administrator of the website.'); return; }
        picker = wp.media({ title: 'Choose a picture', button: { text: 'Use this picture' }, library: { type: 'image' }, multiple: false });
        picker.on('select', () => {
            const p = picker.state().get('selection').first().toJSON(), big = (p.sizes || {}).large || p;
            send({ type: 'picture', n: m.n, id: p.id, src: big.url, alt: p.alt || m.alt || '' });
        });
        picker.open();
    }

    function askLink(m) {
        const d = document.createElement('dialog');
        d.className = 'sm-ask';
        d.setAttribute('aria-label', 'Link address');
        d.innerHTML = '<form method="dialog"><h2>Where does it go?</h2><p><label>Address<br><input type="text" style="width:100%;margin-top:6px;padding:10px;border:1px solid #cbd3e1;border-radius:8px" dir="ltr"></label></p><div class="sm-ask__row"><button value="no" class="sm-ask__btn" type="button">Cancel</button><button value="yes" class="sm-ask__btn is-primary">Use it</button></div></form>';
        const input = d.querySelector('input');
        input.value = m.href;
        d.querySelector('[type=button]').onclick = () => d.close('no');
        d.addEventListener('close', () => { if (d.returnValue === 'yes') send({ type: 'address', n: m.n, inside: m.inside, href: input.value.trim() }); d.remove(); });
        document.body.appendChild(d);
        d.showModal();
        input.select();
    }

    undo.addEventListener('click', () => {
        const s = steps.pop();
        if (!s) return;
        if (s.had) changes[s.n] = s.had; else delete changes[s.n];
        send({ type: 'undo', n: s.n, value: s.before });
        keep(); paint();
    });

    function request(force) {
        busy = true; paint('Saving…');
        const sent = JSON.stringify(changes);
        const body = new URLSearchParams({ action: 'smwp_content_save', nonce: D.nonce, post_id: D.post, sid: sid, token: token, changes: sent });
        if (force) body.set('force', '1');
        return fetch(D.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(r => r.text()).then(t => {
            let a = null;
            try { a = JSON.parse(t); } catch (x) { a = null; }
            busy = false;
            if (a && a.success) {
                token = a.data.token;
                // Typed while the request was on its way: that part is still open.
                if (JSON.stringify(changes) === sent) { changes = {}; steps = []; } else { steps = []; }
                keep(); paint(); send({ type: 'saved' });
                UI.toast(a.data.message);
                return;
            }
            const d = (a && a.data) || {};
            paint();
            if (d.code === 'conflict') {
                UI.ask({ title: 'This page was changed in the meantime', text: ['Somebody else saved it while you were writing.', 'Reload to see the new version. Your words are kept and you can put them back.'], cancel: false,
                    buttons: [{ label: 'Later', value: false }, { label: 'Reload', value: true, kind: 'primary' }] }).then(ok => { if (ok) { leaving = true; location.reload(); } });
            } else if (d.code === 'locked') {
                UI.tell('Someone else is editing this page', 'Your changes are kept here. Try to save again when they are done.');
            } else {
                UI.toast(d.message || 'It could not be saved. Check that you are still logged in, then press Save again. Your changes are kept.', { error: true });
            }
        }).catch(() => { busy = false; paint(); UI.toast('No connection. Your changes are kept; press Save again.', { error: true }); });
    }
    function doSave() {
        if (busy || !count()) return;
        send({ type: 'finish' });
        setTimeout(request, 60);
    }
    save.addEventListener('click', doSave);

    function key(e) {
        const mod = e.ctrlKey || e.metaKey;
        if (mod && String(e.key).toLowerCase() === 's') { doSave(); return true; }
        return false;
    }
    document.addEventListener('keydown', e => { if (key(e)) e.preventDefault(); });

    document.querySelectorAll('.smc-views button').forEach(b => b.addEventListener('click', () => {
        document.querySelectorAll('.smc-views button').forEach(x => { x.classList.toggle('is-on', x === b); x.setAttribute('aria-pressed', String(x === b)); });
        frame.style.width = b.dataset.w ? b.dataset.w + 'px' : '';
        stage.classList.toggle('is-small', !!b.dataset.w);
    }));
    let leaving = false;
    $('smc-page').addEventListener('change', function () {
        const to = this.value;
        if (!count()) { location.href = to; return; }
        UI.confirm({ title: 'Leave without saving?', text: 'Your changes stay in this browser and are offered again when you come back.', yes: 'Leave', no: 'Stay' }).then(ok => {
            if (ok) { leaving = true; location.href = to; } else this.value = Array.from(this.options).find(o => o.defaultSelected).value;
        });
    });
    window.addEventListener('beforeunload', e => { if (count() && !leaving) { e.preventDefault(); e.returnValue = ''; } });
    paint();
})();
