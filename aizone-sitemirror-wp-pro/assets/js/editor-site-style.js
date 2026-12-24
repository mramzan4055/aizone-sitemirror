/**
 * v15.9.0: the top of Site Styles. Main colours, fonts, corners, spacing and
 * text sizes of the whole website, shown on the page while you choose.
 */
jQuery(function ($) {
    'use strict';
    const D = window.aiSiteEditorData || {}, S = D.site_style, frame = $('#ai-editor-iframe')[0], $tab = $('#tab-global');
    if (!S || !frame || !$tab.length) return;
    const send = m => frame.contentWindow && frame.contentWindow.postMessage(m, location.origin);
    const scale = Object.assign({}, S.scale), design = Object.assign({}, S.design);
    let dirty = false;
    const $box = $('<div id="sm-site">').prependTo($tab);
    $('<div class="panel-section-title">').text('Whole website').appendTo($box);
    $('<p class="style-hint">').text('Every section on every page follows. What you set on one element stays as it is.').appendTo($box);
    const row = (label, $c, more) => $('<div class="sm-site__row">').append($('<label>').attr('for', $c.attr('id')).text(label), $c, more || '').appendTo($box);
    const changed = () => { dirty = true; $('#save-global-styles-btn').addClass('is-waiting'); };

    [['accent', 'Accent colour'], ['ink', 'Dark colour']].forEach(([k, label]) => row(label, $('<input type="color">').attr('id', 'sm-site-' + k).val(design[k]).on('change', function () { design[k] = this.value; changed(); keep(); })));
    const pick = (k, label, list) => row(label, $('<select class="style-control style-select">').attr('id', 'sm-site-' + k).append(list.map(o => $('<option>').val(o[0]).text(o[1]))).val(design[k]).on('change', function () { design[k] = this.value; changed(); keep(); }));
    pick('heading', 'Heading font', S.fonts);
    pick('body', 'Text font', S.fonts);
    /* v15.25.0: the font of the brand. */
    const refill = (list, take) => ['heading', 'body'].forEach(k => { const $s = $('#sm-site-' + k), now = take && k === 'heading' ? take : design[k]; $s.empty().append(list.map(o => $('<option>').val(o[0]).text(o[1]))).val(now); if (design[k] !== now) $s.trigger('change'); });
    const $say = $('<p class="style-hint" role="status">').text('Files that end in .woff2, .woff, .ttf or .otf. Choose all thicknesses at once. Use only a font you may use on a website.');
    const $file = $('<input type="file" multiple accept=".woff2,.woff,.ttf,.otf" hidden>').on('change', function () {
        if (!this.files.length) return; const f = new FormData(); f.append('action', 'smwp_font'); f.append('nonce', D.nonce); [...this.files].forEach(x => f.append('fonts[]', x)); $say.text('Adding…'); this.value = '';
        $.ajax({ url: D.ajax_url, method: 'POST', data: f, processData: false, contentType: false }).done(r => { S.fonts = r.data.fonts; refill(S.fonts, r.data.new); own(); $say.text('Added and chosen for headings. Press Save below to keep it.'); }).fail(x => $say.text(((x.responseJSON || {}).data || {}).message || 'That did not work. Please try again.'));
    });
    const $own = $('<div>'); const own = () => $own.empty().append(S.fonts.filter(o => /^own-/.test(o[0])).map(o => $('<p class="style-hint">').css({ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }).append($('<b>').text(o[1]), $('<button type="button" class="code-btn">').text('Take out').on('click', () => { $.post(D.ajax_url, { action: 'smwp_font', nonce: D.nonce, do: 'remove', key: o[0] }).done(r => { S.fonts = r.data.fonts; ['heading', 'body'].forEach(k => { if (design[k] === o[0]) design[k] = 'modern'; }); refill(S.fonts); own(); $say.text('Taken out.'); }).fail(x => $say.text(((x.responseJSON || {}).data || {}).message || 'That did not work. Please try again.')); }))));
    $('<div style="margin:4px 0 14px">').append($('<button type="button" class="code-btn">').text('Add your own font').on('click', () => $file.trigger('click')), $file, $say, $own).appendTo($box); own();
    pick('theme', 'Style of boxes', S.themes);

    const say = { round: v => v === 0 ? 'Square' : v < 1 ? 'Less round' : v === 1 ? 'As designed' : 'Rounder', space: v => v < 1 ? 'Tighter' : v === 1 ? 'As designed' : 'More room', head: v => v < 1 ? 'Smaller' : v === 1 ? 'As designed' : 'Larger', text: v => v < 1 ? 'Smaller' : v === 1 ? 'As designed' : 'Larger' };
    [['round', 'Corners'], ['space', 'Space above and below sections'], ['head', 'Heading size'], ['text', 'Text size']].forEach(([k, label]) => {
        const $out = $('<output>'), show = () => $out.text(say[k](+scale[k]) + (+scale[k] === 1 ? '' : ' · ' + Math.round(scale[k] * 100) + '%'));
        const $r = $('<input type="range">').attr({ id: 'sm-site-' + k, min: S.range[k][0], max: S.range[k][1], step: .05 }).val(scale[k]).on('input', function () {
            // Close to the middle means the middle, so "as designed" is easy to find again.
            scale[k] = Math.abs(this.value - 1) < .04 ? 1 : Math.round(this.value * 100) / 100;
            show(); changed();
            send({ type: 'smwp-site-style', scale: scale });
        }).on('change', keep);
        row(label, $r, $out).addClass('is-range');
        show();
    });
    $('<p>').append($('<button type="button" class="code-btn">').text('All sizes as designed').on('click', () => {
        Object.keys(scale).forEach(k => { scale[k] = 1; $('#sm-site-' + k).val(1).trigger('input'); });
        keep();
    })).appendTo($box);

    /** The exact values per heading level are for people who know them. */
    const $exact = $('<details class="sm-site__exact"><summary>Advanced: exact text styles</summary><p class="style-hint">For imported pages and plain elements. Ready sections follow "Heading size" and "Text size" above.</p></details>').insertBefore('#global-typography-list');
    $exact.prev('.panel-section-title').remove();
    $exact.append($('#global-typography-list'));
    $tab.children('.panel-section-title').first().text('Your named colours').after($('<p class="style-hint">').text('Choose them on any element under Style. Change one here and it changes everywhere.'));

    // The Save button of this tab sends both; the answer repaints the page.
    $.ajaxPrefilter((o, original) => {
        if (original.data && original.data.action === 'ai_site_importer_save_global_styles') {
            o.data += '&site_style=' + encodeURIComponent(JSON.stringify({ scale: scale, design: design }));
        }
    });
    $(document).on('ajaxSuccess', (e, xhr, o) => {
        if (!o || typeof o.data !== 'string' || !/action=ai_site_importer_save_global_styles/.test(o.data)) return;
        const r = xhr.responseJSON;
        if (r && r.success) { dirty = false; $('#save-global-styles-btn').removeClass('is-waiting'); send({ type: 'smwp-site-style', design: r.data.design, scale: r.data.scale }); }
    });
    let timer = null;
    /** Colours and fonts are worked out by the server; ask it for a preview without storing anything. */
    function keep() {
        clearTimeout(timer);
        timer = setTimeout(() => {
            $.post(D.ajax_url, { action: 'smwp_style_preview', nonce: D.nonce, site_style: JSON.stringify({ design: design }) }).done(r => { if (r && r.success) send({ type: 'smwp-site-style', design: r.data.design }); });
        }, 150);
    }
    window.addEventListener('message', e => {
        if (e.origin === location.origin && e.source === frame.contentWindow && e.data && e.data.type === 'smwp-live-ready' && dirty) { send({ type: 'smwp-site-style', scale: scale }); keep(); }
    });
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
});
