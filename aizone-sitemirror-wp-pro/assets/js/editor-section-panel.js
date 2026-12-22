/**
 * v15.7.0: the "Whole section" part of the side panel.
 *
 * Section look, settings, Change design, Reset, and dragging items in the
 * list. The canvas side is assets/js/editor-iframe-section.js; this file only
 * shows what the canvas describes and sends back what was chosen.
 */
(function ($) {
    'use strict';
    const D = window.aiSiteSectionsData || {};
    const esc = s => String(s === undefined || s === null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const frame = () => { const f = document.getElementById('ai-editor-iframe'); return f && f.contentWindow; };
    const post = m => { const w = frame(); if (w) w.postMessage(m, window.location.origin); };
    const DEVICE = { desktop: 'computer', tablet: 'tablet', mobile: 'phone' };

    let content = null, builtLook = '', builtSet = '', builtShape = '', timer = {};
    const op = (name, extra) => { if (content) post(Object.assign({ type: 'ai-editor-section-op', root: content.id, op: name }, extra || {})); };
    /** Typing waits a moment; dragging a slider or picking a colour does not. */
    function later(key, fn, wait) { clearTimeout(timer[key]); timer[key] = setTimeout(fn, wait); }

    const dot = (key, label, on) => '<button type="button" class="sm-dot" data-reset="' + esc(key) + '" title="Changed. Press to go back to the design\'s own." aria-label="Reset: ' + esc(label) + '"' + (on ? '' : ' hidden') + '></button>';
    const row = (key, label, body, more) => '<div class="sm-field" data-key="' + esc(key) + '"><div class="sm-field__top"><span class="sm-field__label" id="smf-' + esc(key) + '">' + esc(label) + '</span>' + dot(key, label, false) + '</div>' + body + (more || '') + '</div>';

    // ------------------------------------------------------------------
    // Section look
    // ------------------------------------------------------------------
    const BACK = [
        ['', 'Own', 'The design\'s own background'],
        ['#ffffff', 'Light', 'Light background'],
        ['var(--ais-ink,#0f172a)', 'Dark', 'Dark background'],
        ['var(--ais-accent-soft,#fff7ed)', 'Soft', 'A soft tint of your main color'],
        ['var(--ais-accent,#ea580c)', 'Brand', 'Your main color']
    ];
    const buttons = (key, list, label) => '<div class="sm-seg" role="group" aria-label="' + esc(label) + '">' + list.map(b => '<button type="button" data-look="' + key + '" data-v="' + esc(b[0]) + '"' + (b[2] ? ' title="' + esc(b[2]) + '"' : '') + ' aria-pressed="false">' + esc(b[1]) + '</button>').join('') + '</div>';
    const colour = (key, label) => '<span class="sm-colour"><input type="color" class="color-input-swatch" data-look="' + key + '" aria-label="' + esc(label) + '"><input type="text" class="style-control" data-look="' + key + '" aria-label="' + esc(label) + ', as a code" spellcheck="false" placeholder="Automatic"></span>';
    const slide = (key, label, max) => '<div class="slider-unit-wrapper"><input type="range" class="style-range" min="0" max="' + max + '" data-look="' + key + '" aria-label="' + esc(label) + '"><input type="number" class="style-control unit-input" min="0" max="400" data-look="' + key + '" aria-label="' + esc(label) + ' in pixels"><span class="unit-label">px</span></div>';

    function buildLook(l) {
        const on = DEVICE[l.device] || 'computer', c = l.can;
        let h = '';
        if (l.cover) h += '<p class="style-hint">A picture fills the background here. Change it under Pictures.</p>';
        if (c.bg) h += row('bg', 'Background', buttons('bg', BACK, 'Background') + colour('bg', 'Background color'), '<p class="style-hint">Text colors follow, so everything stays readable.</p>');
        if (c.ink) h += row('ink', 'Text color', colour('ink', 'Text color'), '<p class="style-hint sm-warn" data-warn="faint" hidden>This text is hard to read on the background.</p>');
        if (c.accent) h += row('accent', 'Main color of this section', colour('accent', 'Main color'), '<p class="style-hint sm-warn" data-warn="weak" hidden>White words on this color are hard to read. Try a darker one.</p>');
        if (c.space) h += row('pt', 'Space above, on ' + on, slide('pt', 'Space above', 240)) + row('pb', 'Space below, on ' + on, slide('pb', 'Space below', 240));
        if (c.cl) h += row('cl', 'Side by side, on ' + on, buttons('cl', (l.device === 'mobile' ? [1, 2] : l.device === 'tablet' ? [1, 2, 3, 4] : [1, 2, 3, 4, 5, 6]).map(n => [String(n), String(n), n + (n === 1 ? ' in a row' : ' in each row')]), 'Side by side'));
        if (c.al) h += row('al', 'Line up heading and text, on ' + on, buttons('al', [['l', 'Left'], ['c', 'Center'], ['r', 'Right']], 'Line up'));
        if (c.w) h += row('w', 'Content width', buttons('w', [['', 'Own'], ['860', 'Narrow'], ['1200', 'Normal'], ['1440', 'Wide'], ['full', 'Full']], 'Content width'));
        if (c.r) h += row('r', 'Rounded corners', slide('r', 'Rounded corners', 48));
        if (c.space || c.cl) h += '<p class="style-hint">Spaces, columns and line-up are set for each screen; colors, width and corners count on all. Change the screen above the page.</p>';
        return h;
    }

    function fillLook(l) {
        const $g = $('#section-look-group'), v = l.value;
        $g.find('.sm-dot').each(function () { this.hidden = !l.changed[$(this).data('reset')]; });
        // On tablet and phone: is this value set here, or taken from a wider screen?
        $g.find('.sm-field').each(function () {
            const k = this.dataset.key, f = l.from && l.from[k], lab = $(this).find('.sm-field__top');
            lab.find('.sm-from').remove();
            if (f) lab.append($('<span class="sm-from">').text(l.changed[k] ? 'set here' : f === 'design' ? 'from the design' : 'from ' + f));
        });
        const set = (key, val, code) => $g.find('input[data-look="' + key + '"]').each(function () {
            if (this === document.activeElement && this.type !== 'range') return;
            if (this.type === 'color') this.value = /^#[0-9a-f]{6}$/i.test(val) ? val : '#000000';
            else if (this.type === 'text') this.value = code;
            else this.value = val;
        });
        set('bg', v.bgSeen, v.bg && v.bg[0] === '#' ? v.bg : v.bg ? 'Site color' : '');
        set('ink', v.inkSeen, v.ink); set('accent', v.accentSeen, v.accent);
        ['pt', 'pb', 'r'].forEach(k => set(k, v[k]));
        const press = (key, val) => $g.find('button[data-look="' + key + '"]').each(function () { this.setAttribute('aria-pressed', String($(this).attr('data-v')) === String(val) ? 'true' : 'false'); });
        press('bg', v.bg); press('al', v.al); press('cl', v.cl); press('w', v.w);
        $g.find('[data-warn=weak]').prop('hidden', !l.weak); $g.find('[data-warn=faint]').prop('hidden', !l.faint);
    }

    const look = (key, value) => op('look', { key: key, value: value, device: content.look.device });
    $(document).on('click', '#section-look-group button[data-look]', function () { look($(this).data('look'), String($(this).attr('data-v'))); });
    $(document).on('input', '#section-look-group input[data-look]', function () {
        const key = $(this).data('look'), v = $(this).val(), t = this.type;
        if (t === 'color' || t === 'range') { $(this).siblings('input').val(v); look(key, v); return; }
        later('look' + key, () => { if (t === 'text' && v && !/^(#[0-9a-f]{6}|#[0-9a-f]{3}|rgba?\([\d.,\s%]+\))$/i.test(v)) return; look(key, v.length === 4 && t === 'text' ? '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3] : v); }, 350);
    });
    $(document).on('click', '#section-look-group .sm-dot', function () { look($(this).data('reset'), ''); });

    // ------------------------------------------------------------------
    // Settings
    // ------------------------------------------------------------------
    function buildSettings(list) {
        return list.map(s => {
            const a = 'data-set="' + esc(s.k) + '"', name = s.head && s.t === 'number' && !s.half ? '' : s.label;
            const head = s.head ? '<div class="sm-set-head">' + esc(s.head) + '</div>' : '';
            const aria = ' aria-label="' + esc((s.head && s.head !== s.label ? s.head + ': ' : '') + (s.label || 'Name')) + '"';
            const nums = (s.min !== undefined ? ' min="' + s.min + '"' : '') + (s.max !== undefined ? ' max="' + s.max + '"' : '') + ' step="' + (s.step || 'any') + '"';
            let b = '';
            if (s.t === 'toggle') return head + '<div class="sm-field is-line" data-key="' + esc(s.k) + '"><label class="toggle-control sm-toggle"><input type="checkbox" ' + a + '><span class="control-indicator"></span><span class="sm-field__label">' + esc(s.label) + '</span></label>' + dot(s.k, s.label, false) + '</div>';
            if (s.t === 'button') return '<button type="button" class="code-btn sc-wide" data-set-go="' + esc(s.k) + '">' + esc(s.label) + '</button>';
            if (s.t === 'checks') b = '<div class="sm-checks" ' + a + '>' + s.opts.map(o => '<label><input type="checkbox" value="' + esc(o[0]) + '"> ' + esc(o[1]) + '</label>').join('') + '</div>';
            else if (s.t === 'select') b = '<select class="style-control style-select" ' + a + aria + '>' + s.opts.map(o => '<option value="' + esc(o[0]) + '">' + esc(o[1]) + '</option>').join('') + '</select>';
            else if (s.t === 'area') b = '<textarea class="style-control" rows="4" ' + a + aria + '></textarea>';
            else if (s.t === 'date') b = '<input type="datetime-local" class="style-control" ' + a + aria + '>';
            else if (s.t === 'colour') b = '<span class="sm-colour"><input type="color" class="color-input-swatch" ' + a + aria + '></span>';
            else if (s.t === 'range') b = '<div class="slider-unit-wrapper"><input type="range" class="style-range" ' + a + nums + aria + '><input type="number" class="style-control unit-input" ' + a + nums + aria + '><span class="unit-label">' + esc(s.unit || '') + '</span></div>';
            else b = '<span class="sm-in"><input type="' + (s.t === 'number' ? 'number' : 'text') + '" class="style-control" ' + a + (s.t === 'number' ? nums : '') + (s.hint0 ? ' placeholder="' + esc(s.hint0) + '"' : '') + aria + '>' + (s.unit ? '<span class="unit-label">' + esc(s.unit) + '</span>' : '')
                + (s.drop ? '<button type="button" class="collection-btn danger" data-set-go="' + esc(s.drop) + '" title="Remove this group" aria-label="Remove this group">&times;</button>' : '') + '</span>';
            return head + '<div class="sm-field' + (s.half ? ' is-half' : '') + '" data-key="' + esc(s.k) + '"><div class="sm-field__top"><span class="sm-field__label">' + esc(name) + '</span>' + dot(s.k, s.label || 'name', false) + '</div>' + b + (s.hint ? '<p class="style-hint">' + esc(s.hint) + '</p>' : '') + '</div>';
        }).join('');
    }
    function fillSettings(list) {
        list.forEach(s => {
            const $f = $('#section-settings-body .sm-field').filter(function () { return this.getAttribute('data-key') === s.k; });
            $f.find('.sm-dot').prop('hidden', !s.changed);
            $f.find('[data-set]').each(function () {
                if (s.t === 'checks') { const on = s.v.split(' '); $(this).find('input').each(function () { this.checked = on.indexOf(this.value) !== -1; }); return; }
                if (this.type === 'checkbox') { this.checked = !!s.v; return; }
                if (this !== document.activeElement || this.type === 'range') this.value = s.v;
            });
        });
    }
    const setting = (k, v) => op('setting', { key: k, value: v });
    $(document).on('input change', '#section-settings-body [data-set]', function (e) {
        const k = $(this).attr('data-set');
        if ($(this).is('.sm-checks')) { if (e.type === 'change') setting(k, $(this).find('input:checked').map(function () { return this.value; }).get().join(' ')); return; }
        if (this.type === 'checkbox') { if (e.type === 'change') setting(k, this.checked ? '1' : ''); return; }
        if (this.tagName === 'SELECT') { if (e.type === 'change') setting(k, this.value); return; }
        if (e.type === 'change') return;
        const v = this.value;
        if (this.type === 'range') { $(this).siblings('input').val(v); setting(k, v); return; }
        if (this.type === 'color') { setting(k, v); return; }
        // An empty number is somebody still typing.
        later(k, () => { if (v === '' && /^(number|datetime-local)$/.test(this.type)) return; setting(k, v); }, 350);
    });
    $(document).on('click', '#section-settings-body [data-set-go]', function () { setting($(this).attr('data-set-go'), '1'); });
    $(document).on('click', '#section-settings-body .sm-dot', function () { op('setting-reset', { key: $(this).attr('data-reset') }); });

    // ------------------------------------------------------------------
    // Change design
    // ------------------------------------------------------------------
    const info = id => (D.sections || []).find(s => s.id === id) || { id: id, name: id, thumb: '' };
    let dialog = null;
    function openDesigns() {
        if (!content || !content.kinds || !content.kinds.length) return;
        const root = content.id;
        if (dialog) dialog.remove();
        dialog = document.createElement('dialog');
        dialog.className = 'sm-ask sm-designs';
        dialog.setAttribute('aria-labelledby', 'sm-designs-title');
        const card = (id, now) => { const s = info(id); return '<button type="button" class="sm-design" data-id="' + esc(id) + '"' + (now ? ' disabled' : '') + '>' + (s.thumb ? '<img src="' + esc(s.thumb) + '" alt="" loading="lazy" width="480" height="300">' : '') + '<span>' + esc(s.name) + (now ? ' (now)' : '') + '</span></button>'; };
        dialog.innerHTML = '<h2 id="sm-designs-title">Change design</h2><p>Your words, pictures, links and section look stay. Styles you gave to single parts inside start fresh.</p><div class="sm-designs__grid">'
            + card(content.section, true) + content.kinds.map(k => card(k)).join('') + '</div><div class="sm-ask__row"><button type="button" class="sm-ask__btn" data-close>Close</button></div>';
        document.body.appendChild(dialog);
        dialog.addEventListener('click', e => {
            if (e.target === dialog || e.target.closest('[data-close]')) { dialog.close(); return; }
            const b = e.target.closest('.sm-design');
            if (!b || b.disabled) return;
            dialog.querySelectorAll('.sm-design').forEach(x => { x.disabled = true; });
            window.smSections.fetch(b.dataset.id).done(sec => {
                dialog.close();
                post({ type: 'ai-editor-section-op', root: root, op: 'design', section: sec.id, html: sec.html, css: sec.css });
            }).fail(() => { dialog.close(); smUI.toast('The design did not load. Check your internet connection and try again.', { error: true }); });
        });
        dialog.addEventListener('close', () => { dialog.remove(); dialog = null; $('#section-design-btn').trigger('focus'); });
        dialog.showModal();
    }
    $(document).on('click', '#section-design-btn', openDesigns);
    $(document).on('click', '#section-reset-btn', () => {
        op('section-reset');
        smUI.toast('This section looks like its design again. Words and pictures are the same.', { tag: 'reset', action: 'Undo', onAction: () => post({ type: 'ai-editor-undo' }) });
    });

    // ------------------------------------------------------------------
    // Items: drag in the list, or arrow keys on the handle
    // ------------------------------------------------------------------
    let held = null, refocus = '';
    const rows = () => (content && content.items ? content.items.rows : []);
    const byId = id => rows().find(r => r.id === id);
    $(document).on('keydown', '#section-items-list .sc-grip', function (e) {
        if (!/^Arrow(Up|Down)$/.test(e.key)) return;
        e.preventDefault();
        const r = byId($(this).closest('.sc-row').data('id'));
        if (!r) return;
        const to = r.at + (e.key === 'ArrowUp' ? -1 : 1);
        if (to < 0 || to >= rows().filter(x => x.g === r.g).length) return;
        refocus = r.id;
        op('item-to', { id: r.id, to: to });
    });
    $(document).on('dragstart', '#section-items-list .sc-row', function (e) {
        const ev = e.originalEvent;
        held = byId($(this).data('id'));
        if (!held) { e.preventDefault(); return; }
        ev.dataTransfer.effectAllowed = 'move';
        ev.dataTransfer.setData('text/plain', held.id);
        $(this).addClass('is-held');
    });
    const over = (e, el) => { const r = el.getBoundingClientRect(); return e.originalEvent.clientY > r.top + r.height / 2; };
    $(document).on('dragover', '#section-items-list .sc-row', function (e) {
        const t = held && byId($(this).data('id'));
        $('#section-items-list .sc-row').removeClass('is-above is-below');
        if (!t || t.g !== held.g) return;
        e.preventDefault();
        $(this).addClass(over(e, this) ? 'is-below' : 'is-above');
    });
    $(document).on('drop', '#section-items-list .sc-row', function (e) {
        const t = held && byId($(this).data('id'));
        if (!t || t.g !== held.g) return;
        e.preventDefault();
        let to = t.at + (over(e, this) ? 1 : 0);
        if (to > held.at) to--;
        if (to !== held.at) op('item-to', { id: held.id, to: to });
    });
    $(document).on('dragend', '#section-items-list .sc-row', () => { held = null; $('#section-items-list .sc-row').removeClass('is-above is-below is-held'); });

    // ------------------------------------------------------------------
    // Dots in the Style tab
    // ------------------------------------------------------------------
    const CONTROLS = [
        ['#style-color', ['color']], ['#style-bg-color-2,#style-bg-gradient-1,#style-bg-image-btn', ['background', 'background-color', 'background-image']],
        ['#style-font-size', ['font-size']], ['#style-font-family', ['font-family']], ['#style-font-weight', ['font-weight']], ['#style-line-height', ['line-height']],
        ['#style-letter-spacing', ['letter-spacing']], ['#style-text-transform', ['text-transform']], ['#style-font-style', ['font-style']], ['#text-align-segmented,[data-align]', ['text-align']],
        ['#style-margin-top', ['margin']], ['#style-padding-top', ['padding']], ['#style-border-radius', ['border-radius', 'border-top-left-radius', 'border-top-right-radius', 'border-bottom-left-radius', 'border-bottom-right-radius', 'overflow']],
        ['#style-border-style,#style-border-width,#style-border-color', ['border-style', 'border-width', 'border-color', 'border-top', 'border-right', 'border-bottom', 'border-left']], ['#style-box-shadow-preset', ['box-shadow']],
        ['#style-width', ['width']], ['#style-height', ['height']], ['#style-max-width', ['max-width']], ['#style-min-height', ['min-height']], ['#style-display', ['display']],
        ['#style-gap', ['gap', 'row-gap', 'column-gap']], ['#style-flex-direction', ['flex-direction']], ['#style-justify-content', ['justify-content']], ['#style-align-items', ['align-items']], ['#style-object-fit', ['object-fit']],
        ['#image-focal-grid', ['object-position']], ['#sm-shape-row .sm-seg', ['aspect-ratio']], ['#sm-order-group .sm-seg', ['order']]
    ];
    let state = { device: 'desktop', hover: false }, styles = {};
    const wide = p => (/^border-(top|right|bottom|left)$/.test(p) ? x => new RegExp('^' + p + '-(style|width|color)$').test(x) : x => x === p || (/^(margin|padding|background)$/.test(p) && x.indexOf(p + '-') === 0));
    function placeDots() {
        CONTROLS.forEach((c, i) => {
            let el = null;
            c[0].split(',').some(sel => { el = document.querySelector('#subtab-style ' + sel) || document.querySelector('#image-controls-group ' + sel); return !!el; });
            const line = el && el.closest('.style-row, .box-model-container, .style-group');
            const lab = line && (line.matches('.style-group') ? line.querySelector('.style-group-title span') : line.querySelector('label') || (line.closest('.style-group') || line).querySelector('.style-group-title span'));
            if (!lab || lab.querySelector('.sm-dot[data-style="' + i + '"]')) return;
            const b = document.createElement('button');
            b.type = 'button'; b.className = 'sm-dot'; b.hidden = true; b.dataset.style = i;
            b.title = 'Changed. Press to go back to the design\'s own.';
            b.setAttribute('aria-label', 'Reset: ' + lab.textContent.trim());
            lab.appendChild(b);
            const f = document.createElement('button');
            f.type = 'button'; f.className = 'sm-from'; f.hidden = true; f.dataset.from = i;
            lab.appendChild(f);
        });
    }
    function showDots() {
        const now = styles[state.device + (state.hover ? ':hover' : '')] || [];
        $('.sm-dot[data-style]').each(function () {
            const props = CONTROLS[+this.dataset.style][1];
            this.hidden = !now.some(p => props.some(q => wide(q)(p)));
        });
        // Set here, taken from a wider screen, or different on a smaller one.
        const h = state.hover ? ':hover' : '', order = ['desktop', 'tablet', 'mobile'], here = order.indexOf(state.device);
        $('.sm-from[data-from]').each(function () {
            const props = CONTROLS[+this.dataset.from][1], on = d => (styles[d + h] || []).some(p => props.some(q => wide(q)(p)));
            let text = '', go = '';
            if (here > 0) {
                if (on(state.device)) text = 'set here';
                else { go = order.slice(0, here).reverse().find(on) || ''; text = go ? 'from ' + DEVICE[go] : ''; }
            } else { const low = order.slice(1).filter(on); if (low.length) { go = low[0]; text = 'other on ' + low.map(d => DEVICE[d]).join(' and '); } }
            this.hidden = !text; this.textContent = text; this.dataset.go = go; this.disabled = !go;
            this.title = go ? 'Show the ' + DEVICE[go] + ' view' : 'This value is only for this screen';
        });
        const any = Object.keys(styles).length > 0;
        $('#style-reset-all').prop('hidden', !any);
        const other = Object.keys(styles).filter(k => k !== state.device + (state.hover ? ':hover' : ''));
        $('#style-reset-note').prop('hidden', !any || !other.length).text(other.length ? 'Also changed on: ' + other.map(k => (DEVICE[k.split(':')[0]] || k) + (/:hover/.test(k) ? ' (hover)' : '')).join(', ') : '');
    }
    $(document).on('click', '.sm-from[data-from]', function (e) { e.preventDefault(); e.stopPropagation(); if (this.dataset.go) $('.view-btn[data-view="' + this.dataset.go + '"]').trigger('click'); });
    $(document).on('click', '.sm-dot[data-style]', function (e) {
        e.preventDefault(); e.stopPropagation();
        post({ type: 'ai-editor-style-reset', props: CONTROLS[+this.dataset.style][1], device: state.device, hover: state.hover });
    });
    $(document).on('click', '#style-reset-all button', () => {
        post({ type: 'ai-editor-style-reset', props: null });
        smUI.toast('Style changes on this part are gone.', { tag: 'reset', action: 'Undo', onAction: () => post({ type: 'ai-editor-undo' }) });
    });
    $(document).on('click', '#hover-state-segmented button', function () { state.hover = $(this).data('hover') === 1; showDots(); });

    // ------------------------------------------------------------------
    window.smSectionPanel = {
        render: function (c) {
            const other = !content || !c || c.id !== content.id || c.section !== content.section;
            content = c;
            const own = !!(c && c.look);
            $('#section-head').toggle(own);
            $('#section-shared-hint').toggle(!!(c && c.shared));
            const can = own && Object.values(c.look.can).some(Boolean);
            $('#section-look-group').toggle(!!can);
            const list = own && c.settings ? c.settings : [];
            $('#section-settings-group').toggle(list.length > 0);
            if (!own) return;
            state.device = c.look.device;
            $('#section-head-name').text(c.section ? info(c.section).name : 'This section');
            $('#section-design-btn').toggle(!!(c.kinds && c.kinds.length));
            $('#section-reset-btn').toggle(!!c.touched);
            const keep = document.activeElement && document.activeElement.getAttribute && document.activeElement.getAttribute('data-set');
            const a = c.id + JSON.stringify([c.look.can, c.look.device, c.look.cover]);
            if (a !== builtLook) { $('#section-look-body').html(buildLook(c.look)); builtLook = a; }
            fillLook(c.look);
            // While somebody types, only values change; the boxes stay where they are.
            const shape = c.id + JSON.stringify(list.map(s => [s.k, s.t]));
            const full = shape + JSON.stringify(list.map(s => [s.label, s.head, s.hint, s.opts]));
            if (full !== builtSet && !(keep && !other && shape === builtShape)) {
                $('#section-settings-body').html(buildSettings(list));
                builtSet = full; builtShape = shape;
                if (keep) { const el = Array.from(document.querySelectorAll('#section-settings-body [data-set]')).find(x => x.getAttribute('data-set') === keep); if (el) el.focus(); }
            }
            fillSettings(list);
            if (refocus) { const id = refocus; refocus = ''; $('#section-items-list .sc-row').filter(function () { return $(this).data('id') === id; }).find('.sc-grip').trigger('focus'); }
        },
        styles: function (s) { styles = s || {}; placeDots(); showDots(); },
        device: function (d) { state.device = d; showDots(); },
        designChanged: function (left) {
            smUI.toast(left ? 'Design changed. ' + left + (left === 1 ? ' small part has' : ' small parts have') + ' no place in this design. Change back and ' + (left === 1 ? 'it returns.' : 'they return.') : 'Design changed. Your words, pictures and links are kept.', { tag: 'design', action: 'Undo', onAction: () => post({ type: 'ai-editor-undo' }), time: left ? 9000 : 6000 });
        }
    };
})(jQuery);
