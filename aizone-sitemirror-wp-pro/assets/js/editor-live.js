/**
 * v15.9.0, sidebar side: dynamic text, picture and link, who sees an element,
 * and the settings of shop parts.
 */
jQuery(function ($) {
    'use strict';
    const D = window.aiSiteEditorData || {}, frame = $('#ai-editor-iframe')[0];
    if (!frame) return;
    const fields = D.fields || {}, C = D.conditions || { roles: [], langs: [], pages: [], extra: [] };
    const send = m => { if (frame.contentWindow) frame.contentWindow.postMessage(m, location.origin); };
    let now = null;
    const live = (key, value, more) => { if (now) send(Object.assign({ type: 'smwp-live', id: now.aisId, key: key, value: value }, more)); };

    /* ---- Dynamic content ---- */
    function fill($s, list, first) {
        $s.empty().append($('<option value="">').text(first));
        const groups = {};
        (list || []).forEach(f => {
            const g = f[2] || 'Other';
            if (!groups[g]) groups[g] = $('<optgroup>').attr('label', g).appendTo($s);
            $('<option>').val(f[0]).text(f[1]).appendTo(groups[g]);
        });
    }
    const find = (use, key) => (fields[use] || []).find(f => f[0] === key);
    // A field of another page or a plugin that is off must not look like "none".
    function choose($s, key) { if (key && !$s.find('option').get().some(o => o.value === key)) $('<option>').val(key).text(key + ' (not on this page)').appendTo($s); $s.val(key); }

    const $text = $('#sm-field'), $live = $('#sm-live');
    fill($text, fields.text, 'Text typed by hand');
    const $else = $('<div class="sm-else"><label for="sm-else">If it is empty, show</label><input type="text" id="sm-else" class="style-control" maxlength="300" placeholder="Nothing: the element is left out"></div>').appendTo($live);
    $('#sm-else').on('input', function () { const f = find('text', now && now.studio.field); live('else', this.value, { empty: !(f && f[3]), label: f ? f[1] : now.studio.field }); });

    const block = (id, label, hint) => $('<div class="sm-live-row"><label for="' + id + '"></label><select id="' + id + '" class="style-control style-select"></select><p class="style-hint"></p></div>').find('label').text(label).end().find('p').text(hint).end();
    const $pic = block('sm-live-pic', 'Dynamic picture', '').insertAfter('#image-controls-group .image-preview-card');
    const $link = block('sm-live-link', 'Dynamic link', '').insertAfter('#content-link-row');
    fill($pic.find('select'), fields.pic, 'The picture chosen here');
    fill($link.find('select'), fields.link, 'The address typed above');
    $pic.on('change', 'select', function () { live('pic', this.value); });
    $link.on('change', 'select', function () { live('link', this.value); });
    const picHint = key => { const f = find('pic', key); return !key ? '' : f && f[3] ? 'Shows the picture of this page. The one chosen here is used where it is empty.' : 'Empty on this page, so the picture chosen here is shown.'; };
    const linkHint = key => { const f = find('link', key); return !key ? '' : f && f[3] ? 'Goes to: ' + f[3].replace(location.origin, '') : 'Empty on this page, so the address above is used.'; };

    /* ---- Who sees this ---- */
    const $who = $('<details id="sm-who"><summary>Who sees this</summary><div></div></details>'), $w = $who.children('div');
    ($('#sm-hide').closest('#sm-effects').length ? $('#sm-dates') : $('#sm-hide')).after($who);
    const row = (label, $control) => $('<div class="sm-who__row">').append($('<label>').attr('for', $control.attr('id')).text(label), $control).appendTo($w);
    const pick = (id, list) => $('<select class="style-control style-select">').attr('id', id).append(list.map(o => $('<option>').val(o[0]).text(o[1])));
    const $login = pick('sm-if-login', [['', 'Everyone'], ['in', 'Only people who are logged in'], ['out', 'Only people who are not logged in']]);
    row('Visitors', $login);
    const $roles = $('<div class="smwp-checks" role="group" aria-label="Roles">').append(C.roles.map(r => $('<label>').append($('<input type="checkbox">').val(r[0]), document.createTextNode(' ' + r[1]))));
    const $rolesRow = $('<div class="sm-who__row"><span>Only these roles (none ticked: all)</span></div>').append($roles).appendTo($w);
    const $pageMode = pick('sm-if-page', [['', 'On every page'], ['page', 'Only on these pages'], ['notpage', 'Not on these pages']]);
    row('Pages', $pageMode);
    const $pageAdd = pick('sm-if-add', [['', 'Add a page…']].concat(C.pages)).attr('aria-label', 'Add a page');
    const $chips = $('<div class="sm-chips">'), $pagesRow = $('<div class="sm-who__row">').append($pageAdd, $chips).appendTo($w);
    let pages = [];
    const $lang = pick('sm-if-lang', [['', 'All languages']].concat(C.langs));
    if (C.langs.length > 1) row('Language', $lang);
    const extra = C.extra.map((c, i) => { const $s = pick('sm-if-x' + i, [['', 'Does not matter']].concat(c[2])); row(c[1], $s); return [c[0], $s]; });
    $('<p class="style-hint">').text('Decided on the server: for other visitors it is not in the page at all. To see it as a visitor, open the page in a private window.').appendTo($w);

    let other = [];
    const read = () => [
        $login.val() ? 'login:' + $login.val() : '',
        $login.val() === 'in' && $roles.find(':checked').length ? 'role:' + $roles.find(':checked').map((i, e) => e.value).get().join(',') : '',
        $pageMode.val() && pages.length ? $pageMode.val() + ':' + pages.join(',') : '',
        $lang.val() ? 'lang:' + $lang.val() : ''
    ].concat(extra.map(([n, $s]) => $s.val() ? n + ':' + $s.val() : ''), other).filter(Boolean).join(';');
    function drawPages() {
        $pagesRow.prop('hidden', !$pageMode.val());
        $chips.empty();
        pages.forEach(id => {
            const p = C.pages.find(x => x[0] === id), name = p ? p[1] : '#' + id;
            $('<button type="button" class="sm-chip">').text(name + ' ×').attr('aria-label', 'Remove ' + name).on('click', () => { pages = pages.filter(x => x !== id); store(); drawPages(); }).appendTo($chips);
        });
    }
    function store() { $rolesRow.prop('hidden', $login.val() !== 'in'); live('if', read()); }
    $w.on('change', 'select,input', function () {
        if (this.id === 'sm-if-add') { if (this.value && !pages.includes(this.value)) pages.push(this.value); this.value = ''; }
        if (this.id === 'sm-if-page' && !this.value) pages = [];
        drawPages();
        // "Only on these pages" with an empty list says nothing yet.
        if ((this.id === 'sm-if-page') && this.value && !pages.length) { $pageAdd.trigger('focus'); return; }
        store();
    });
    function showWho(text) {
        const parts = {};
        other = [];
        String(text || '').split(';').filter(Boolean).forEach(p => {
            const i = p.indexOf(':'), k = p.slice(0, i);
            if (['login', 'role', 'page', 'notpage', 'lang'].includes(k) || extra.some(x => x[0] === k)) parts[k] = p.slice(i + 1); else other.push(p);
        });
        $login.val(parts.login || '');
        const r = (parts.role || '').split(',');
        $roles.find('input').each(function () { this.checked = r.includes(this.value); });
        $rolesRow.prop('hidden', $login.val() !== 'in');
        const mode = parts.page ? 'page' : parts.notpage ? 'notpage' : '';
        // While a list is being started nothing is stored yet; keep it open.
        if (mode || !$pageMode.val() || showWho.el !== now.aisId) { $pageMode.val(mode); pages = (parts[mode] || '').split(',').filter(Boolean); }
        showWho.el = now.aisId;
        drawPages();
        $lang.val(parts.lang || '');
        extra.forEach(([n, $s]) => $s.val(parts[n] || ''));
        $who.children('summary').text('Who sees this' + (text ? ': limited' : ''));
        if (now.source !== 'studio' && now.source !== 'canvas-refresh') $who.prop('open', !!text);
    }

    /* ---- Shop parts ---- */
    const shop = window.smwpKit && window.smwpKit.shop;
    const $shop = $('<div id="sm-shop" class="smwp-box" hidden></div>').prependTo('#styles-editor-form');
    function showShop(s) {
        $shop.empty().prop('hidden', !s || !shop);
        $('#styles-editor-form').toggleClass('is-shop-part', !!s);
        if (!s || !shop) return;
        const name = (shop.parts.find(p => p[0] === s.part) || ['', 'Shop'])[1];
        $('<strong>').text(name).appendTo($shop);
        const add = (label, key, list) => $('<label class="smwp-field">').append($('<span>').text(label), $('<select>').append(list.map(o => $('<option>').val(o[0]).text(o[1]))).val(s[key] || '').on('change', function () { send({ type: 'smwp-shop', set: { [key]: this.value } }); })).appendTo($shop);
        if (!shop.free.includes(s.part)) add('Product', 'product', [['', 'The product of the page']].concat(shop.products));
        if (s.part === 'spot' || s.part === 'look') add('Product', 'product', [['', 'The newest featured product']].concat(shop.products));
        if (s.part === 'related' || s.part === 'products') add('Columns', 'cols', [['', '4']].concat([2, 3, 5, 6].map(n => [String(n), n])));
        if (s.part === 'related') add('How many', 'count', [['', '4']].concat([2, 3, 6, 8].map(n => [String(n), n])));
        if (['row', 'quad', 'grid', 'budget', 'compare'].includes(s.part)) add('Products', 'term', shop.terms);
        if (s.part === 'packages') { add('Occasion', 'term', [['', 'All deals']].concat(shop.occasions || [])); add('At most', 'count', [3, 4, 6, 9, 12].map(n => [String(n), n])); }
        if (s.part === 'row' || s.part === 'grid') {
            add('Order', 'order', [['date', 'Newest first'], ['popular', 'Best selling first'], ['cheap', 'Lowest price first'], ['dear', 'Highest price first'], ['title', 'Title A–Z'], ['random', 'Random']]);
            add('How many', 'count', [6, 8, 10, 12, 16, 20, 24].map(n => [String(n), n]));
        }
        $('<small>').text(s.part === 'cart' ? 'The number follows the visitor\'s cart. Put it in your header.' : 'WooCommerce fills this. Change names, prices and pictures in your products.').appendTo($shop);
        if (s.part !== 'cart' && shop && shop.manage) $('<a>', { href: shop.manage, target: '_blank', rel: 'noopener', 'class': 'sm-shop-link' }).text('Open your products').appendTo($shop);
    }

    window.addEventListener('message', e => {
        if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data) return;
        const d = e.data;
        if (d.type === 'smwp-live-ready') { send({ type: 'smwp-live-pics', list: (fields.pic || []).filter(f => f[3]).map(f => [f[0], f[3]]) }); return; }
        if (d.type === 'smwp-shop-ask') {
            const asked = d.list;
            $.post(D.ajax_url, { action: 'smwp_shop_preview', nonce: D.nonce, list: JSON.stringify(asked) }).done(r => {
                if (r && r.success) send({ type: 'smwp-shop-html', list: asked.map((x, i) => ({ ask: x.ask, html: r.data.html[i] })) });
            }).fail(() => window.smUI.toast('The shop preview could not be loaded. The live page is not affected.', { error: true }));
            return;
        }
        if (d.type === 'sm-shop-text') { window.smUI.toast('This comes from WooCommerce. Change it in the product.'); return; }
        if (d.type !== 'ai-editor-selected') return;
        now = d.element;
        const st = now.studio || {};
        choose($text, st.field || '');
        $else.prop('hidden', !st.field);
        if (document.activeElement !== $('#sm-else')[0]) $('#sm-else').val(st.orElse || '');
        choose($pic.find('select'), st.pic || '');
        $pic.find('p').text(picHint(st.pic));
        $link.toggle(!!(now.content && now.content.isLink));
        choose($link.find('select'), st.link || '');
        $link.find('p').text(linkHint(st.link));
        $who.toggle(!now.isPage && !st.shared);
        showWho(st.cond || '');
        showShop(st.shop);
    });

    if (window.smTool && D.words_url) window.smTool('Open "text and pictures only" view', () => {
        if (window.smUnsaved && window.smUnsaved()) { window.smUI.toast('Save this page first.'); return; }
        location.href = D.words_url;
    });
});
