/**
 * v15.8.0: screens in the side panel and the top bar.
 *
 * The width of the tablet and phone view, "which screen is this for", order,
 * picture crop, phone picture, growing text, Check phone view and the screen
 * sizes. The canvas side is assets/js/editor-iframe-screens.js.
 */
jQuery(function ($) {
    // Runs after editor-main.js, which builds the panel this one adds to.
    'use strict';
    const C = window.aiSiteEditorData || {};
    const esc = s => String(s === undefined || s === null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const post = m => { const f = document.getElementById('ai-editor-iframe'); if (f && f.contentWindow) f.contentWindow.postMessage(m, window.location.origin); };
    const sizes = Object.assign({ tablet: 1024, mobile: 767 }, C.screens || {});
    const NAME = { desktop: 'computer', tablet: 'tablet', mobile: 'phone' };
    let device = 'desktop', info = null;

    // ------------------------------------------------------------------
    // Width of the view
    // ------------------------------------------------------------------
    const fits = { tablet: w => w > sizes.mobile && w <= sizes.tablet, mobile: w => w <= sizes.mobile };
    const widths = { tablet: [768, 820, 1024], mobile: [360, 390, 430] };
    Object.keys(widths).forEach(d => {
        widths[d] = widths[d].filter(fits[d]);
        if (!widths[d].length) widths[d] = [d === 'tablet' ? sizes.mobile + 1 : Math.min(390, sizes.mobile)];
    });
    const now = { tablet: widths.tablet[0], mobile: widths.mobile.indexOf(390) !== -1 ? 390 : widths.mobile[0] };
    window.smFrameWidth = d => now[d] || 0;

    // Above the page, so the top bar stays as calm as it was.
    const $bar = $('<div id="sm-view-bar" hidden></div>').prependTo($('.frame-container').parent());
    const $width = $('<select id="sm-width" class="style-control" aria-label="Width of the view" title="Width of the view" ></select>').appendTo($bar);
    const $check = $('<button type="button" id="sm-check-btn" class="sm-mini" title="Find what is hard to use on a phone">Check phone view</button>').appendTo($bar);
    $width.on('change', function () { now[device] = +this.value; $(document).trigger('sm-width'); });

    // ------------------------------------------------------------------
    // Style tab: which screen is being changed
    // ------------------------------------------------------------------
    const $note = $('<p id="sm-screen-note" class="style-hint" role="status"></p>').insertAfter('#sidebar-device-bar');
    function showDevice() {
        $bar.prop('hidden', device === 'desktop');
        $check.prop('hidden', device !== 'mobile');
        if (device !== 'desktop') $width.html(widths[device].map(w => '<option value="' + w + '"' + (w === now[device] ? ' selected' : '') + '>' + w + ' px</option>').join(''));
        $note.html(device === 'desktop' ? 'Changes count on <b>every screen</b>, unless tablet or phone has its own value.'
            : device === 'tablet' ? 'Changes count on <b>tablets and phones</b>, up to ' + sizes.tablet + ' px. A phone can still have its own value.'
                : 'Changes count on <b>phones only</b>, up to ' + sizes.mobile + ' px.');
        $('#icon-controls-group, #shape-divider-group').toggleClass('sm-every', device !== 'desktop');
    }

    const seg = (attr, list, label) => '<div class="sm-seg" role="group" aria-label="' + esc(label) + '">' + list.map(b => '<button type="button" data-' + attr + '="' + esc(b[0]) + '" aria-pressed="false"' + (b[2] ? ' title="' + esc(b[2]) + '"' : '') + '>' + esc(b[1]) + '</button>').join('') + '</div>';
    $('<div class="style-group" id="sm-order-group" hidden><div class="style-row stacked"><label id="sm-order-label">Order on phone</label>'
        + seg('order', [['first', 'First'], ['earlier', 'Earlier'], ['later', 'Later'], ['last', 'Last']], 'Order')
        + '<p class="style-hint" id="sm-order-hint"></p></div></div>').insertAfter($note);
    $('#sm-order-group').on('click', '[data-order]', function () { post({ type: 'smwp-order', where: $(this).data('order'), device: device }); });

    // Growing text, under the font size.
    const $size = $('#style-font-size').closest('.style-row');
    $('<div class="sm-field is-line" id="sm-grow-line"><label class="toggle-control sm-toggle"><input type="checkbox" id="sm-grow"><span class="control-indicator"></span><span class="sm-field__label">Grow with the screen</span></label></div>'
        + '<div class="sm-grow" id="sm-grow-body" hidden><label>Smallest, on phones<span class="sm-in"><input type="number" class="style-control" id="sm-grow-min" min="8" max="300"><span class="unit-label">px</span></span></label>'
        + '<label>Largest, on computers<span class="sm-in"><input type="number" class="style-control" id="sm-grow-max" min="8" max="300"><span class="unit-label">px</span></span></label></div>').insertAfter($size);
    let growTimer = 0;
    const grow = () => { const a = +$('#sm-grow-min').val(), b = +$('#sm-grow-max').val(); if (a && b) post({ type: 'smwp-fluid', min: a, max: b }); };
    $('#sm-grow').on('change', function () {
        if (!this.checked) { post({ type: 'smwp-fluid', off: 1 }); return; }
        const big = Math.round(parseFloat($('#style-font-size').attr('data-now')) || 32);
        $('#sm-grow-max').val(big); $('#sm-grow-min').val(Math.max(12, Math.round(big * .62)));
        grow();
    });
    $('#sm-grow-min,#sm-grow-max').on('input', () => { clearTimeout(growTimer); growTimer = setTimeout(grow, 350); });

    // ------------------------------------------------------------------
    // Picture
    // ------------------------------------------------------------------
    const SHAPES = [['', 'Own', 'The picture\'s own shape'], ['1/1', 'Square', '1 to 1'], ['4/3', '4:3', '4 to 3, a little wider than high'], ['16/9', 'Wide', '16 to 9'], ['3/4', 'Tall', '3 to 4']];
    const $img = $('#image-controls-group');
    const $fitRow = $('#style-object-fit').closest('.style-row');
    $fitRow.children('label').text('How it fills its space');
    $('#style-object-fit').html('<option value="cover">Fill the space, cut the edges</option><option value="contain">Show the whole picture</option><option value="fill">As it is</option><option value="none">Original size</option><option value="scale-down">Original size, never larger</option>');
    $('#image-focal-grid').closest('.style-row').children('label').text('Part that stays visible');
    $('<div class="style-row stacked" id="sm-shape-row"><label>Shape of the picture</label>' + seg('shape', SHAPES, 'Shape of the picture') + '</div>').insertBefore($fitRow);
    $('<p class="style-hint" id="sm-crop-note"></p>').insertBefore('#sm-shape-row');
    $('<div class="style-row stacked" id="sm-phone-pic"><label>Another picture for phones</label><div class="sm-phone-pic"><img alt="" hidden><div><button type="button" class="code-btn" data-do="pick">Choose</button> <button type="button" class="code-btn" data-do="drop" hidden>Remove</button></div></div><p class="style-hint">Useful for wide pictures: a tall one shows more on a phone. Phones load only this one.</p></div>').appendTo($img);
    $img.on('click', '[data-shape]', function () { post({ type: 'smwp-picture', key: 'shape', value: String($(this).attr('data-shape')), device: device }); });
    $('#sm-phone-pic').on('click', '[data-do]', function () {
        if ($(this).data('do') === 'drop') { post({ type: 'smwp-phone-picture', pic: null }); return; }
        window.smMedia.open({ title: 'Choose a picture for phones', button: 'Use on phones', type: 'image', onPick: att => post({ type: 'smwp-phone-picture', pic: window.smMedia.toPic(att) }) });
    });
    window.smPicture = (key, value) => post({ type: 'smwp-picture', key: key, value: value, device: device });

    const cap = s => s.charAt(0).toUpperCase() + s.slice(1);
    $('#sm-hide').insertAfter($note).find('legend').text('Hide on the live site');
    $('#sm-hide label').each(function () { const i = this.querySelector('input'); if (i && NAME[i.value]) this.lastChild.nodeValue = cap(NAME[i.value]); });

    function show(i) {
        info = i;
        const o = i && i.order;
        $('#sm-order-group').prop('hidden', !o || device === 'desktop');
        if (o) {
            $('#sm-order-label').contents().first()[0].nodeValue = (o.self ? 'Order' : 'Order of the box around it') + ' on ' + NAME[device] + (device === 'tablet' ? ' and phone' : '');
            $('#sm-order-hint').text('Now ' + o.at + ' of ' + o.of + '. The computer view stays as it is.');
            $('#sm-order-group [data-order=first],#sm-order-group [data-order=earlier]').prop('disabled', o.at <= 1);
            $('#sm-order-group [data-order=later],#sm-order-group [data-order=last]').prop('disabled', o.at >= o.of);
        }
        const f = i && i.fluid;
        $('#sm-grow').prop('checked', !!f); $('#sm-grow-body').prop('hidden', !f);
        if (f) [['#sm-grow-min', f.min], ['#sm-grow-max', f.max]].forEach(x => { const el = $(x[0])[0]; if (el !== document.activeElement) el.value = x[1]; });
        $('#sm-grow-line').toggle(device === 'desktop' || !!f);
        const p = i && i.picture;
        if (!p) return;
        $('#style-object-fit').val(p.fit);
        const pos = { '0% 0%': 'left top', '50% 0%': 'center top', '100% 0%': 'right top', '0% 50%': 'left center', '50% 50%': 'center center', '100% 50%': 'right center', '0% 100%': 'left bottom', '50% 100%': 'center bottom', '100% 100%': 'right bottom' }[p.pos];
        $('#image-focal-grid button').each(function () { $(this).toggleClass('is-primary', $(this).data('pos') === pos).attr('aria-pressed', String($(this).data('pos') === pos)); });
        $('#sm-shape-row').toggle(p.canShape);
        $('#sm-shape-row [data-shape]').each(function () { this.setAttribute('aria-pressed', String($(this).attr('data-shape') === p.shape)); });
        $('#sm-crop-note').text(device === 'desktop' ? 'Shape and cut for every screen. Choose Tablet or Mobile above the page to change them there.' : 'Shape and cut on ' + NAME[device] + (device === 'tablet' ? 's and phones.' : 's only.'));
        $('#sm-phone-pic').toggle(!p.slot);
        $('#sm-phone-pic img').prop('hidden', !p.phone).attr('src', p.phone || null);
        $('#sm-phone-pic [data-do=drop]').prop('hidden', !p.phone);
        $('#sm-phone-pic [data-do=pick]').text(p.phone ? 'Replace' : 'Choose');
    }

    // ------------------------------------------------------------------
    // Check phone view
    // ------------------------------------------------------------------
    const KINDS = [
        ['wide', 'Wider than the screen', 'Visitors have to scroll sideways.', 1],
        ['tap', 'Too small to tap', 'Buttons and links need about 44 by 44 px.', 1],
        ['small', 'Text too small', 'Under 12 px is hard to read.', 1],
        ['cut', 'Text is cut off', 'Give the box more height, or shorten the text.', 0],
        ['over', 'Something lies on top', 'Move one of the two, or hide it on phones.', 0]
    ];
    const $panel = $('<aside id="sm-check" aria-labelledby="sm-check-title" hidden></aside>').appendTo('.ai-editor-container');
    let result = null, waiting = 0;
    function run() {
        if (device !== 'mobile') $('.view-btn[data-view=mobile]').trigger('click');
        $panel.prop('hidden', false).html('<div class="sm-check__top"><h2 id="sm-check-title">Checking the phone view…</h2></div>');
        clearTimeout(waiting);
        // The page needs a moment to settle in its new width.
        waiting = setTimeout(() => {
            post({ type: 'smwp-check' });
            waiting = setTimeout(() => { $panel.find('h2').text('The page did not answer. Close this and try again.'); }, 15000);
        }, 650);
    }
    $check.on('click', run);
    function render(d) {
        clearTimeout(waiting);
        const first = !result;
        result = d.result;
        const total = KINDS.reduce((n, k) => n + result[k[0]].length, 0);
        let h = '<div class="sm-check__top"><div><h2 id="sm-check-title" tabindex="-1">' + (total ? total + (total === 1 ? ' thing' : ' things') + ' to improve' : 'The phone view looks good') + '</h2><p>Checked at ' + d.width + ' px wide.</p></div><button type="button" class="sm-mini" data-check="close" title="Close" aria-label="Close">&times;</button></div>';
        if (!total) h += '<p class="sm-check__ok">Nothing is too wide, too small, cut off or covered.</p>';
        KINDS.forEach(k => {
            const list = result[k[0]];
            if (!list.length) return;
            h += '<section><div class="sm-check__head"><h3>' + k[1] + ' (' + list.length + ')</h3>' + (k[3] && list.some(x => x.fix) ? '<button type="button" class="code-btn" data-fix="' + k[0] + '">Fix ' + (list.length > 1 ? 'all' : 'it') + '</button>' : '') + '</div><p>' + k[2] + '</p><ul>'
                + list.map(x => '<li><button type="button" data-show="' + esc(x.id) + '"' + (x.id ? '' : ' disabled') + '><span>' + esc(x.label) + '</span><em>' + esc(x.note) + '</em></button></li>').join('') + '</ul></section>';
        });
        h += '<div class="sm-check__end"><button type="button" class="code-btn" data-check="again">Check again</button></div>';
        $panel.html(h).prop('hidden', false);
        if (first) $('#sm-check-title').trigger('focus');
    }
    $panel.on('click', '[data-check]', function () { if ($(this).data('check') === 'again') run(); else { $panel.prop('hidden', true); result = null; ($check.is(':visible') ? $check : $('#sm-more')).trigger('focus'); } });
    $panel.on('click', '[data-show]', function () { $panel.find('.is-now').removeClass('is-now'); $(this).addClass('is-now'); post({ type: 'smwp-check-show', id: this.dataset.show }); });
    $panel.on('click', '[data-fix]', function () {
        const kind = this.dataset.fix, items = result[kind].filter(x => x.fix).map(x => ({ kind: kind, id: x.id }));
        this.disabled = true;
        post({ type: 'smwp-check-fix', items: items });
        smUI.toast('Fixed for phones. Other screens stay the same.', { tag: 'check', action: 'Undo', onAction: () => { post({ type: 'ai-editor-undo' }); setTimeout(() => { if (!$panel.prop('hidden')) run(); }, 300); } });
    });
    // Before the editor's own Escape, which clears the selection.
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $panel[0].contains(document.activeElement)) { e.preventDefault(); e.stopImmediatePropagation(); $panel.find('[data-check=close]').trigger('click'); } }, true);

    // ------------------------------------------------------------------
    // Screen sizes (Tools)
    // ------------------------------------------------------------------
    function openSizes() {
        const d = document.createElement('dialog');
        d.className = 'sm-ask sm-sizes';
        d.setAttribute('aria-labelledby', 'sm-sizes-title');
        d.innerHTML = '<form method="dialog"><h2 id="sm-sizes-title">Screen sizes</h2><p>Up to which width does a screen count as a phone or a tablet? This is for the whole website. Most sites keep the usual sizes.</p>'
            + '<label>Phone, up to<span class="sm-in"><input type="number" class="style-control" name="mobile" min="480" max="900" value="' + sizes.mobile + '" required><span class="unit-label">px (480 to 900)</span></span></label>'
            + '<label>Tablet, up to<span class="sm-in"><input type="number" class="style-control" name="tablet" min="600" max="1400" value="' + sizes.tablet + '" required><span class="unit-label">px (up to 1400)</span></span></label>'
            + '<p class="style-hint">This moves your own tablet and phone settings. A ready-made design may switch its own layout at another width.</p><p class="sm-warn" role="alert" hidden></p>'
            + '<div class="sm-ask__row"><button type="button" class="sm-ask__btn" data-usual>Usual sizes</button><button type="button" class="sm-ask__btn" data-close>Cancel</button><button type="submit" class="sm-ask__btn is-primary">Save sizes</button></div></form>';
        document.body.appendChild(d);
        const f = d.querySelector('form'), warn = d.querySelector('[role=alert]');
        const say = t => { warn.textContent = t; warn.hidden = !t; };
        d.addEventListener('close', () => d.remove());
        d.querySelector('[data-close]').onclick = () => d.close();
        d.querySelector('[data-usual]').onclick = () => { f.elements.mobile.value = 767; f.elements.tablet.value = 1024; say(''); };
        f.addEventListener('submit', e => {
            e.preventDefault();
            const m = +f.elements.mobile.value, t = +f.elements.tablet.value;
            if (t < m + 100) { say('The tablet size must be at least 100 px larger than the phone size.'); return; }
            if (m === sizes.mobile && t === sizes.tablet) { d.close(); return; }
            if (window.smUnsaved && window.smUnsaved()) { say('Save your page first. The editor opens again with the new sizes.'); return; }
            f.querySelector('[type=submit]').disabled = true;
            $.post(C.ajax_url, { action: 'smwp_screens_save', nonce: C.nonce, mobile: m, tablet: t }).done(r => {
                if (r && r.success) window.location.reload();
                else { say((r && r.data && r.data.message) || 'The sizes could not be saved. Try again.'); f.querySelector('[type=submit]').disabled = false; }
            }).fail(() => { say('The website did not answer. Check your internet connection and try again.'); f.querySelector('[type=submit]').disabled = false; });
        });
        f.addEventListener('input', () => say(''));
        d.showModal();
    }

    window.smScreens = {
        device: d => { device = d; showDevice(); if (d !== 'mobile' && !$panel.prop('hidden')) { $panel.prop('hidden', true); result = null; } if (info) show(info); },
        info: show, result: render, openSizes: openSizes, check: run
    };
    showDevice();
    if (window.smTool) { window.smTool('Check phone view', run); window.smTool('Screen sizes', openSizes); }
});
