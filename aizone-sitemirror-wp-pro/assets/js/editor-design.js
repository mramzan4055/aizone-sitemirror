/* v12.0.0: Classes, Flex/Grid, brand colours and Loop Grid settings. */
jQuery(function ($) {
    'use strict';
    const config = window.aiSiteDesignData;
    const $iframe = $('#ai-editor-iframe');
    if (!config || !$iframe.length) return;

    window.addEventListener('smwp-nonces', e => { config.nonce = e.detail.save; });
    let classes = config.design.classes || {};
    let classCss = config.design.css || '';
    let selected = null;
    let pending = null;
    const open = { classes: true, layout: false, colors: false };
    const requestedPreviews = new Set();

    const $panel = $('<div id="smwp-design">');
    const $loop = $('<div id="smwp-loop" class="smwp-box" hidden>');
    if ($('#sidebar-device-bar').length) $panel.insertAfter('#sidebar-device-bar');
    else $panel.prependTo('#subtab-style');
    $loop.prependTo('#styles-editor-form');

    const send = message => {
        const frame = $iframe[0].contentWindow;
        if (frame) frame.postMessage(message, window.location.origin);
    };
    const device = () => $('.view-btn.active').data('view') || 'desktop';

    function toast(text, failed) {
        smUI.toast(text, { error: !!failed });
    }

    function request(action, data) {
        return $.post(config.ajax_url, $.extend({ action: action, nonce: config.nonce }, data))
            .then(res => {
                if (res && res.success) return res.data;
                return $.Deferred().reject((res && res.data && res.data.message) || 'Request failed.').promise();
            }, () => $.Deferred().reject('Server could not be reached. Reload the editor and try again.').promise());
    }

    function refreshClasses(data) {
        classes = data.classes || {};
        classCss = data.css || '';
    }

    const button = (text, fn) => $('<button type="button" class="smwp-btn">').text(text).on('click', fn);
    const nameOf = slug => (classes[slug] ? classes[slug].name : slug);

    function section(key, title) {
        const $d = $('<details class="smwp-box">').prop('open', open[key]);
        $d.append($('<summary>').text(title));
        $d.on('toggle', () => { open[key] = $d.prop('open'); });
        return $d.appendTo($panel);
    }

    function select(label, value, options, onChange) {
        const $s = $('<select>');
        options.forEach(o => $('<option>').val(o[0]).text(o[1]).appendTo($s));
        if (value !== '' && !options.some(o => String(o[0]) === String(value))) {
            $('<option>').val(value).text(value).appendTo($s);
        }
        $s.val(value).on('change', () => onChange($s.val()));
        return $('<label class="smwp-field">').append($('<span>').text(label), $s);
    }

    /* ---- Classes ---------------------------------------------------- */

    function capture(kind, extra) {
        if (!selected) return;
        pending = $.extend({ kind: kind, id: selected.aisId, request: Date.now() }, extra);
        send({ type: 'smwp-capture', id: pending.id, request: pending.request });
    }

    function applyClass(id, slug) {
        send({ type: 'smwp-class', op: 'apply', id: id, slug: slug, declarations: (classes[slug] || {}).css || {}, css: classCss });
    }

    function saveClass(job, styles) {
        request('smwp_class_save', { name: job.name || '', slug: job.slug || '', styles: JSON.stringify(styles) })
            .done(data => {
                refreshClasses(data);
                applyClass(job.id, data.slug);
                toast(job.kind === 'create' ? 'Class created. Save the page to keep it on this element.' : 'Class updated everywhere it is used.');
            })
            .fail(message => toast(message, true));
    }

    function classPanel(info) {
        const $d = section('classes', 'Classes (shared styles)');
        const applied = info.classes;
        applied.forEach(slug => {
            const $row = $('<div class="smwp-class">').appendTo($d);
            $('<strong>').text(nameOf(slug)).appendTo($row);
            if (classes[slug]) {
                button('Update', () => {
                    smUI.confirm({ title: 'Update "' + nameOf(slug) + '" everywhere?', text: 'Everything with this class changes, on all pages.', yes: 'Update everywhere' })
                        .then(ok => { if (ok) capture('update', { slug: slug }); });
                }).attr('title', 'Move this element\'s own styles into the class').appendTo($row);
            }
            button('Remove', () => send({ type: 'smwp-class', op: 'remove', id: selected.aisId, slug: slug })).appendTo($row);
            if (classes[slug]) {
                button('Delete', () => {
                    smUI.confirm({ title: 'Delete "' + nameOf(slug) + '"?', text: 'Everything with this class loses these styles, on all pages. This cannot be undone.', yes: 'Delete class', danger: true }).then(ok => ok && request('smwp_class_delete', { slug: slug }).done(data => {
                        refreshClasses(data);
                        send({ type: 'smwp-class', op: 'purge', slug: slug, css: classCss });
                    }).fail(message => toast(message, true)));
                }).addClass('is-danger').appendTo($row);
            }
        });

        const others = Object.keys(classes).filter(s => !applied.includes(s));
        if (others.length) {
            select('Apply a class', '', [['', 'Choose…']].concat(others.map(s => [s, nameOf(s)])), slug => {
                if (slug) applyClass(selected.aisId, slug);
            }).appendTo($d);
        }
        const $row = $('<div class="smwp-row">').appendTo($d);
        const $name = $('<input type="text" maxlength="40" placeholder="New class name" aria-label="New class name">').appendTo($row);
        const create = () => {
            const name = $name.val().trim();
            if (!name) { $name.trigger('focus'); return; }
            capture('create', { name: name });
        };
        button('Create', create).appendTo($row);
        $name.on('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); create(); } });
        $('<small>').text('Create moves this element\'s own styles into a class. To change a class, restyle any element that has it, then press Update.').appendTo($d);
    }

    /* ---- Flex / Grid ------------------------------------------------ */

    function setStyle(property, value) {
        if (!selected) return;
        send({ type: 'smwp-layout', id: selected.aisId, device: device(), property: property, value: value });
    }

    function layoutPanel(layout) {
        const where = { desktop: 'Desktop', tablet: 'Tablet', mobile: 'Phone' }[device()];
        const $d = section('layout', 'Layout: Flex / Grid (' + where + ')');
        $('<small>').text('Arranges the ' + layout.items + ' item(s) inside this ' + layout.tag + '.').appendTo($d);
        const display = layout.display === 'flex' || layout.display === 'grid' ? layout.display : 'block';
        select('Type', display, [['block', 'Stacked (block)'], ['flex', 'Flex'], ['grid', 'Grid']], v => setStyle('display', v)).appendTo($d);
        if (display === 'block') return;

        if (display === 'flex') {
            select('Direction', layout.direction, [['row', 'Row →'], ['row-reverse', 'Row ←'], ['column', 'Column ↓'], ['column-reverse', 'Column ↑']], v => setStyle('flex-direction', v)).appendTo($d);
            select('Wrap', layout.wrap, [['wrap', 'Wrap to next line'], ['nowrap', 'One line']], v => setStyle('flex-wrap', v)).appendTo($d);
        } else {
            const columns = [1, 2, 3, 4, 5, 6].map(n => [n, n + (n > 1 ? ' columns' : ' column')]);
            select('Columns', layout.columns, columns, v => setStyle('grid-template-columns', 'repeat(' + v + ', minmax(0px, 1fr))')).appendTo($d);
        }
        select('Horizontal', layout.justify, [['normal', 'Default'], ['flex-start', 'Start'], ['center', 'Center'], ['flex-end', 'End'], ['space-between', 'Space between'], ['space-around', 'Space around'], ['space-evenly', 'Space evenly']], v => setStyle('justify-content', v)).appendTo($d);
        select('Vertical', layout.align, [['normal', 'Default'], ['stretch', 'Stretch'], ['flex-start', 'Top'], ['center', 'Middle'], ['flex-end', 'Bottom']], v => setStyle('align-items', v)).appendTo($d);
        select('Gap', layout.gap || '0px', ['0px', '8px', '16px', '24px', '32px', '48px', '64px'].map(v => [v, v]), v => setStyle('gap', v)).appendTo($d);
        button('Reset layout for ' + where, () => {
            ['flex-direction', 'flex-wrap', 'justify-content', 'align-items', 'gap', 'grid-template-columns', 'display'].forEach(p => setStyle(p, ''));
        }).appendTo($d);
    }

    /* ---- Brand colours ----------------------------------------------- */

    function colorPanel() {
        const colors = ((window.aiSiteEditorData || {}).global_styles || {}).colors || [];
        const usable = colors.filter(c => c && /^[A-Za-z0-9_-]+$/.test(c.id || '') && /^#[0-9a-f]{3,8}$/i.test(c.hex || ''));
        if (!usable.length) return;
        const $d = section('colors', 'Brand colours');
        [['color', 'Text'], ['background-color', 'Background']].forEach(([property, label]) => {
            const $row = $('<div class="smwp-swatches">').append($('<span>').text(label)).appendTo($d);
            usable.forEach(c => {
                $('<button type="button">').css('background', c.hex).attr({ title: c.label || c.name || c.id, 'aria-label': label + ': ' + (c.label || c.name || c.id) })
                    .on('click', () => setStyle(property, 'var(--ais-color-' + c.id + ')')).appendTo($row);
            });
        });
        $('<small>').text('Linked to Site Styles: change a brand colour there and every element using it follows.').appendTo($d);
    }

    /* ---- Loop Grid --------------------------------------------------- */

    const latestPreview = {};

    function loadLoop(id, settings, stored) {
        const turn = latestPreview[id] = (latestPreview[id] || 0) + 1;
        const wanted = $.extend({}, settings);
        request('smwp_loop_preview', { settings: JSON.stringify(wanted) })
            .done(data => {
                // A slow older reply must not undo a newer choice.
                if (turn === latestPreview[id]) send({ type: 'smwp-loop', id: id, settings: stored ? wanted : null, html: data.html });
            })
            .fail(message => { requestedPreviews.delete(id); toast(message, true); });
    }

    function loopPanel(loop) {
        $loop.empty().prop('hidden', !loop);
        if (!loop) return;
        const s = $.extend({}, loop.settings);
        if (!loop.loaded && !requestedPreviews.has(loop.id)) {
            requestedPreviews.add(loop.id);
            loadLoop(loop.id, s, false);
        }
        const change = (key, value) => { s[key] = String(value); loadLoop(loop.id, s, true); };
        $('<strong>').text('Loop grid').appendTo($loop);
        const type = config.types.find(t => t.name === s.post) || config.types[0] || { terms: [] };
        select('Content', s.post, config.types.map(t => [t.name, t.label]), v => { s.term = ''; change('post', v); }).appendTo($loop);
        if (type.terms.length) {
            select('Category / tag', s.term, [['', 'All']].concat(type.terms.map(t => [t.value, t.label])), v => change('term', v)).appendTo($loop);
        }
        select('Order', s.order, [['date', 'Newest first'], ['oldest', 'Oldest first'], ['title', 'Title A–Z'], ['menu', 'Menu order'], ['random', 'Random']].concat(s.post === 'product' ? [['popular', 'Best selling first'], ['cheap', 'Lowest price first'], ['dear', 'Highest price first']] : []), v => change('order', v)).appendTo($loop);
        select('Items', s.count, [1, 2, 3, 4, 6, 8, 9, 12, 16, 24, 48].map(n => [n, n]), v => change('count', v)).appendTo($loop);
        select('Columns (desktop)', s.cols, [1, 2, 3, 4, 5, 6].map(n => [n, n]), v => change('cols', v)).appendTo($loop);

        const shown = s.show.split(',').filter(Boolean);
        const parts = [['image', 'Image'], ['title', 'Title'], ['date', 'Date'], ['excerpt', 'Excerpt'], ['button', 'Button']];
        if (s.post === 'product') parts.splice(3, 0, ['price', 'Price'], ['cart', 'Add to cart'], ['sale', 'Sale badge']);
        const $checks = $('<div class="smwp-checks">').appendTo($loop);
        parts.forEach(([key, label]) => {
            const $box = $('<input type="checkbox">').val(key).prop('checked', shown.includes(key));
            $box.on('change', () => change('show', $checks.find(':checked').map((i, e) => e.value).get().join(',')));
            $('<label>').append($box, document.createTextNode(' ' + label)).appendTo($checks);
        });
        [['fields', 'Custom field names (comma separated)'], ['button', 'Button text']].forEach(([key, label]) => {
            const $input = $('<input type="text" maxlength="200">').val(s[key]).on('change', function () { change(key, this.value); });
            $('<label class="smwp-field">').append($('<span>').text(label), $input).appendTo($loop);
        });
        $('<small>').text('New entries appear on the live page by themselves. Columns become 2 on tablets and 1 on phones.').appendTo($loop);
    }

    /* ---- Selection --------------------------------------------------- */

    function render(element) {
        selected = element;
        const info = element.design;
        $panel.empty();
        if (!info || element.isPage) { loopPanel(null); return; }
        if (info.component) {
            const $note = $('<div class="smwp-box smwp-note">').appendTo($panel);
            $note.text(!info.component.linked
                ? 'This is a private copy saved by an older version, so it no longer follows the component. To link it again, delete it and insert the component from Sections.'
                : info.component.fields
                ? 'Shared component. Text, images and links you change here are saved for this page only. To change the design everywhere, save the component again under the same name. Adding, deleting or moving items inside it is not saved.'
                : 'Shared component made with an older version. Save it again under the same name once, then each page can have its own text and images.');
        }
        classPanel(info);
        if (info.layout) layoutPanel(info.layout);
        colorPanel();
        loopPanel(info.loop);
    }

    window.addEventListener('message', event => {
        if (event.origin !== window.location.origin || event.source !== $iframe[0].contentWindow || !event.data) return;
        const data = event.data;
        if (data.type === 'ai-editor-selected') {
            render(data.element);
        } else if (data.type === 'ai-editor-ready') {
            // The page head may predate a class made earlier in this session.
            send({ type: 'smwp-class', op: 'css', css: classCss });
        } else if (data.type === 'smwp-captured' && pending && data.request === pending.request && data.id === pending.id) {
            const job = pending;
            pending = null;
            saveClass(job, data.styles);
        }
    });
});

/* 15.4.0: everyday controls first. Rarely needed developer-style tools (hover
   effect, hide on devices, schedule, shared classes) move into one collapsed
   "Advanced" group at the end of the Style tab, so people who just want colour,
   text and spacing see those straight away. Nothing is removed. */
jQuery(function ($) {
    function tidy() {
        var $st = $('#subtab-style');
        if (!$st.length) return false;
        var $fx = $('#sm-effects'), $cls = $('#smwp-design');
        if (!$fx.length || !$cls.length) return false;
        var $adv = $('#ais-adv-group');
        if (!$adv.length) {
            $adv = $('<div class="style-group collapsible collapsed" id="ais-adv-group" style="display:none">'
                + '<div class="style-group-title"><span>Advanced</span>'
                + '<svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div></div>');
            $st.append($adv);
        }
        $adv.append($fx).append($cls);
        var sync = function () {
            var any = [$fx[0], $cls[0]].some(function (n) { return n && n.style.display !== 'none' && !n.hidden; });
            $adv.css('display', any ? '' : 'none');
        };
        if (window.MutationObserver) {
            var mo = new MutationObserver(sync);
            [$fx[0], $cls[0]].forEach(function (n) { mo.observe(n, { attributes: true, attributeFilter: ['style', 'hidden', 'class'] }); });
        }
        sync();
        return true;
    }
    var tries = 0;
    (function again() { if (!tidy() && ++tries < 20) setTimeout(again, 250); })();
});
