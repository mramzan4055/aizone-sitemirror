/**
 * Editor messages (v15.6.0): dialogs, notices with Undo, and the short guide.
 *
 * window.smUI.ask()    asks a question, resolves with the chosen value
 * window.smUI.toast()  shows a notice, optionally with one action
 * window.smUI.guide()  walks through steps pinned to parts of the editor
 */
(function () {
    'use strict';

    function make(tag, cls, text) {
        const n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }

    let askCount = 0;

    /**
     * opts: title, text (string or list of paragraphs), cancel (value for Esc,
     * null = a choice is required), buttons: [{ label, value, kind, href }]
     * kind: 'primary' | 'danger' | '' ; href opens in a new tab and keeps the
     * dialog open. The returned promise also has close(value).
     */
    function ask(opts) {
        hideToast();
        const d = make('dialog', 'sm-ask');
        const id = 'sm-ask-' + (++askCount);
        const title = make('h2', '', opts.title);
        title.id = id;
        d.setAttribute('aria-labelledby', id);
        d.appendChild(title);
        [].concat(opts.text || []).filter(Boolean).forEach(t => d.appendChild(make('p', '', t)));
        const row = make('div', 'sm-ask__row');
        d.appendChild(row);

        let finish;
        const answer = new Promise(resolve => {
            finish = value => {
                if (!d.isConnected) return;
                d.close();
                d.remove();
                resolve(value);
            };
        });
        opts.buttons.forEach(b => {
            let el;
            if (b.href) {
                el = make('a', 'sm-ask__btn', b.label);
                el.href = b.href;
                el.target = '_blank';
                el.rel = 'noopener';
            } else {
                el = make('button', 'sm-ask__btn', b.label);
                el.type = 'button';
                el.addEventListener('click', () => finish(b.value));
            }
            if (b.kind) el.classList.add('is-' + b.kind);
            // Nothing that deletes is one accidental Enter away.
            if (b.kind === 'primary') el.autofocus = true;
            row.appendChild(el);
        });
        const mustChoose = opts.cancel === null;
        d.addEventListener('cancel', e => {
            e.preventDefault();
            if (!mustChoose) finish(opts.cancel);
        });
        // Chrome lets a second Esc through even when cancel is prevented.
        d.addEventListener('close', () => { if (d.isConnected && mustChoose) d.showModal(); });
        d.addEventListener('keydown', e => e.stopPropagation());
        document.body.appendChild(d);
        d.showModal();
        answer.close = finish;
        return answer;
    }

    const confirmBox = opts => ask({
        title: opts.title, text: opts.text, cancel: false,
        buttons: [{ label: opts.no || 'Cancel', value: false }, { label: opts.yes, value: true, kind: opts.danger ? 'danger' : 'primary' }]
    });

    const tell = (title, text) => ask({ title: title, text: text, cancel: true, buttons: [{ label: 'OK', value: true, kind: 'primary' }] });

    let toastEl = null, toastTimer = null;

    /** opts: error, action (label), onAction, onClose(used), time, tag */
    function toast(text, opts) {
        opts = opts || {};
        hideToast();
        const t = make('div', 'sm-toast' + (opts.error ? ' is-error' : ''));
        t.setAttribute('role', opts.error ? 'alert' : 'status');
        t.dataset.tag = opts.tag || '';
        t.appendChild(make('span', '', text));
        const done = used => {
            if (toastEl !== t) return;
            clearTimeout(toastTimer);
            toastEl = null;
            t.remove();
            if (opts.onClose) opts.onClose(used);
        };
        t.done = done;
        if (opts.action) {
            const b = make('button', 'sm-toast__act', opts.action);
            b.type = 'button';
            b.addEventListener('click', () => { done(true); opts.onAction(); });
            t.appendChild(b);
        }
        const x = make('button', 'sm-toast__x', '\u00d7');
        x.type = 'button';
        x.setAttribute('aria-label', 'Close message');
        x.title = 'Close message';
        x.addEventListener('click', () => done(false));
        t.appendChild(x);
        document.body.appendChild(t);
        toastEl = t;
        const time = opts.time || (opts.error ? 9000 : opts.action ? 8000 : 4000);
        const start = () => { clearTimeout(toastTimer); toastTimer = setTimeout(() => done(false), time); };
        // Someone reaching for the button must not lose it on the way.
        ['pointerenter', 'focusin'].forEach(ev => t.addEventListener(ev, () => clearTimeout(toastTimer)));
        ['pointerleave', 'focusout'].forEach(ev => t.addEventListener(ev, start));
        start();
    }

    function hideToast(tag) {
        if (toastEl && (!tag || toastEl.dataset.tag === tag)) toastEl.done(false);
    }

    let guideEl = null;

    /** steps: [{ title, text, target: () => Element }], onEnd when closed. */
    function guide(steps, onEnd) {
        if (guideEl) return;
        const box = make('div', 'sm-guide');
        const ring = make('div', 'sm-guide__ring');
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', 'Short guide');
        box.tabIndex = -1;
        const count = make('div', 'sm-guide__count');
        const title = make('h2');
        const text = make('p');
        const row = make('div', 'sm-guide__row');
        const skip = make('button', 'sm-guide__skip', 'Skip');
        const back = make('button', 'sm-ask__btn', 'Back');
        const next = make('button', 'sm-ask__btn is-primary');
        [skip, back, next].forEach(b => { b.type = 'button'; row.appendChild(b); });
        const live = make('div');
        live.setAttribute('aria-live', 'polite');
        live.append(count, title, text);
        box.append(live, row);
        document.body.append(ring, box);
        guideEl = box;
        let at = 0;

        function place() {
            const target = steps[at].target();
            const r = target ? target.getBoundingClientRect() : { left: innerWidth / 2, top: innerHeight / 2, width: 0, height: 0, right: innerWidth / 2, bottom: innerHeight / 2 };
            Object.assign(ring.style, { left: r.left - 5 + 'px', top: r.top - 5 + 'px', width: r.width + 10 + 'px', height: r.height + 10 + 'px' });
            const w = box.offsetWidth, h = box.offsetHeight, gap = 16;
            let x = r.left, y = r.bottom + gap;
            // A large target, such as the page itself, holds the box inside it.
            if (r.height > innerHeight * 0.5 && r.width < innerWidth * 0.4) { x = r.right + gap; y = r.top + 40; }
            else if (r.height > innerHeight * 0.5) { x = r.left + r.width / 2 - w / 2; y = r.top + 40; }
            else if (y + h > innerHeight - 10) y = r.top - h - gap;
            box.style.left = Math.max(10, Math.min(x, innerWidth - w - 10)) + 'px';
            box.style.top = Math.max(10, Math.min(y, innerHeight - h - 10)) + 'px';
        }
        function show() {
            const s = steps[at];
            if (s.before) s.before();
            count.textContent = 'Step ' + (at + 1) + ' of ' + steps.length;
            title.textContent = s.title;
            text.textContent = s.text;
            back.hidden = at === 0;
            skip.hidden = at === steps.length - 1;
            next.textContent = at === steps.length - 1 ? 'Start editing' : 'Next';
            place();
        }
        function end() {
            removeEventListener('resize', place);
            document.removeEventListener('keydown', onKey, true);
            box.remove();
            ring.remove();
            guideEl = null;
            if (onEnd) onEnd();
        }
        function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); end(); } }
        skip.addEventListener('click', end);
        back.addEventListener('click', () => { at--; show(); next.focus(); });
        next.addEventListener('click', () => { if (at === steps.length - 1) end(); else { at++; show(); } });
        addEventListener('resize', place);
        document.addEventListener('keydown', onKey, true);
        show();
        next.focus();
    }

    window.smUI = { ask: ask, confirm: confirmBox, tell: tell, toast: toast, hideToast: hideToast, guide: guide };
})();
