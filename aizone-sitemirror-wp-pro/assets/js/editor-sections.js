/**
 * AI to WordPress Converter - Sections tab, Global Sections and Version
 * History (v6.7.0).
 *
 * Parent-frame script. Renders the Sections panel, talks to the canvas
 * iframe (editor-iframe.js) for insert/extract/replace, and uses AJAX for
 * the library, globals, cloud catalogue and version history.
 */
(function ($) {
    'use strict';

    var D = window.aiSiteSectionsData || {};
    var AJAX = D.ajax_url || '';
    var ADMIN_NONCE = D.admin_nonce || '';
    var SAVE_NONCE = D.save_nonce || '';
    window.addEventListener('smwp-nonces', function (e) { ADMIN_NONCE = e.detail.admin; SAVE_NONCE = e.detail.save; });

    function frame() {
        return document.getElementById('ai-editor-iframe');
    }
    function sendToFrame(payload) {
        var f = frame();
        if (f && f.contentWindow) f.contentWindow.postMessage(payload, window.location.origin);
    }

    /* ------------------------------------------------------------------
       Toast
       ------------------------------------------------------------------ */
    function toast(msg, ok) {
        smUI.toast(msg, { error: ok === false });
    }

    function ajax(action, data, nonce) {
        data = data || {};
        data.action = action;
        data.nonce = nonce || ADMIN_NONCE;
        return $.post(AJAX, data);
    }

    /* ------------------------------------------------------------------
       Sections panel
       ------------------------------------------------------------------ */
    var sections = D.sections || [];
    var sectionFilter = '';
    var selectedGlobalId = 0;
    var selectedGlobalTitle = '';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function position() {
        return $('#ais-sec-position').val() || 'after';
    }

    function buildPanel() {
        var $p = $('#sections-panel');
        if (!$p.length) return;

        var html = '';
        html += '<div class="ais-sec">';
        // v7.0.0: prebuilt section library REMOVED per user request
        // (2026-09-30). Only the user's own Global Sections remain.
        html += '<div class="ais-sec__toolbar">';
        html += '<div class="style-row" style="margin-top:10px;"><label>Insert</label><select id="ais-sec-position" class="style-control style-select">'
            + '<option value="after">After selected</option>'
            + '<option value="before">Before selected</option>'
            + '<option value="inside">Inside selected</option>'
            + '<option value="end">End of page</option>'
            + '</select></div>';
        html += '</div>';

        // 15.0.0: section library (header, hero, features, pricing, footer...).
        html += '<div class="style-group" id="ais-sec-library-group">'
            + '<div class="style-group-title"><span>Section Library</span></div>'
            + '<input type="text" id="ais-sec-search" class="style-control" placeholder="Search sections (hero, pricing, footer...)" style="margin-bottom:8px;" />'
            + '<p class="style-hint" style="margin:0 0 8px;">Drag a section onto your page, or press Add. Click a picture to see it larger.</p>'
            + '<div id="ais-sec-chips" class="ais-lib-chips"></div>'
            + '<div id="ais-sections-list"></div>'
            + '</div>';

        // Global-sections context bar (appears when a global is selected).
        html += '<div id="ais-sec-global-bar" style="display:none;">'
            + '<div class="ais-sec__global-title"></div>'
            + '<div class="ais-sec__global-actions">'
            + '<label class="ais-sec__version" hidden>Version on this page <select id="ais-global-version" class="style-control style-select"></select></label>'
            + '<button type="button" id="ais-global-detach-btn" class="code-btn">Detach (make local copy)</button>'
            + '</div>'
            + '<p class="style-hint">This is a shared section. Words, pictures and links you change stay on this page only; the design is the same everywhere. To change the design, detach it, edit it, then press "Save selected over it" below.</p>'
            + '</div>';

        // Globals group.
        html += '<div class="style-group" id="ais-sec-globals-group">'
            + '<div class="style-group-title"><span>Global Sections</span></div>'
            + '<p class="style-hint" style="margin-top:0;">Reusable sections. Insert one on any page and every copy stays in sync - edit once, update everywhere.</p>'
            + '<div class="ais-sec__save-row">'
            + '<input type="text" id="ais-global-title" class="style-control" placeholder="Name for the new global section..." />'
            + '<button type="button" id="ais-save-as-global-btn" class="code-btn is-primary">Save selected as global</button>'
            + '</div>'
            + '<div id="ais-globals-list"></div>'
            + '</div>';

        // v7.0.0: Built-in Section Library and Cloud Library REMOVED per
        // user request (2026-09-30). Only Global Sections remain.

        html += '</div>';
        $p.html(html);

        renderSections();
        bindLibrary();
        $('#ais-sec-search').on('input', function () {
            sectionFilter = String($(this).val() || '').toLowerCase().trim();
            renderSections();
        });
        $('#ais-save-as-global-btn').on('click', saveSelectedAsGlobal);
        $('#ais-global-version').on('change', function () {
            var v = this.value;
            ajax('ais_get_global', { id: selectedGlobalId, variant: v }).done(function (res) {
                keepTab = !!(res && res.success);
                if (res && res.success) sendToFrame({ type: 'smwp-global-version', variant: v, html: res.data.global.html, css: res.data.global.css });
                else toast('Could not load this version.', false);
            }).fail(function () { toast('Could not load this version.', false); });
        });
        $('#ais-global-detach-btn').on('click', function () {
            sendToFrame({ type: 'ai-editor-detach-global' });
        });

        // v7.0.0: renderSections() and cloud handlers removed with the
        // prebuilt library.
        $('[data-tab=tab-sections]').one('click',loadGlobals);
    }

    var activeGroup = '';
    var zoomId = '';

    function renderChips() {
        var $c = $('#ais-sec-chips');
        if (!$c.length) return;
        var counts = {};
        sections.forEach(function (s) { counts[s.category] = (counts[s.category] || 0) + 1; });
        var order = (D.category_order && D.category_order.length) ? D.category_order : Object.keys(counts).sort();
        var html = '<button type="button" class="ais-lib-chip' + (activeGroup ? '' : ' is-on') + '" data-group="">All <em>' + sections.length + '</em></button>';
        order.forEach(function (g) {
            if (!counts[g]) return;
            html += '<button type="button" class="ais-lib-chip' + (activeGroup === g ? ' is-on' : '') + '" data-group="' + esc(g) + '">' + esc(g) + ' <em>' + counts[g] + '</em></button>';
        });
        $c.html(html);
    }

    function renderSections() {
        var $list = $('#ais-sections-list');
        if (!$list.length) return;
        renderChips();
        var byCat = {};
        sections.forEach(function (s) {
            if (activeGroup && s.category !== activeGroup) return;
            if (sectionFilter) {
                var hay = (s.name + ' ' + s.category + ' ' + s.description).toLowerCase();
                if (hay.indexOf(sectionFilter) === -1) return;
            }
            (byCat[s.category] = byCat[s.category] || []).push(s);
        });

        var html = '';
        var order = D.category_order && D.category_order.length ? D.category_order : Object.keys(byCat).sort();
        order.forEach(function (cat) {
            if (!byCat[cat]) return;
            html += '<div class="ais-lib-head">' + esc(cat) + '</div>';
            byCat[cat].forEach(function (s) {
                html += '<div class="ais-lib-card" draggable="true" data-section-id="' + esc(s.id) + '" title="Drag onto the page, or press Add">'
                    + '<div class="ais-lib-thumb" role="button" tabindex="0" data-section-id="' + esc(s.id) + '" aria-label="Zoom: ' + esc(s.name) + '">'
                    + (s.thumb
                        ? '<img src="' + esc(s.thumb) + '" alt="" width="480" height="300" loading="lazy" decoding="async" draggable="false">'
                        : '<span class="ais-lib-nothumb">' + esc(s.name) + '</span>')
                    + '<span class="ais-lib-zoom">Zoom</span>'
                    + (s.animated ? '<span class="ais-lib-tag">Animated</span>' : '')
                    + '</div>'
                    + '<div class="ais-lib-meta"><span class="ais-lib-name">' + esc(s.name) + '</span>'
                    + '<button type="button" class="ais-lib-add" data-section-id="' + esc(s.id) + '">Add</button></div>'
                    + '</div>';
            });
        });
        if (!html) html = '<p class="style-hint">No sections match your search.</p>';
        $list.html('<div class="ais-lib-grid">' + html + '</div>');
    }

    function bindLibrary() {
        var $list = $('#ais-sections-list');
        $list.on('click', '.ais-lib-add', function (e) {
            e.stopPropagation();
            insertSection($(this).data('section-id'));
        });
        $list.on('click', '.ais-lib-thumb', function () {
            var id = $(this).data('section-id');
            var s = sections.filter(function (x) { return x.id === id; })[0];
            zoomId = id;
            openSectionPreview(s ? s.name : '', id);
        });
        $list.on('keydown', '.ais-lib-thumb', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $(this).trigger('click'); }
        });
        $list.on('dragstart', '.ais-lib-card', function (e) {
            var id = $(this).data('section-id');
            var dt = e.originalEvent && e.originalEvent.dataTransfer;
            if (dt) {
                try { dt.setData('text/plain', 'section:' + id); dt.effectAllowed = 'copy'; } catch (err) { /* ignore */ }
                var img = $(this).find('img')[0];
                if (img && dt.setDragImage) { try { dt.setDragImage(img, 40, 25); } catch (err2) { /* ignore */ } }
            }
            $(this).addClass('is-dragging');
            prefetchSection(id);
            sendToFrame({ type: 'ai-editor-external-drag-start', elementType: 'section:' + id });
        });
        $list.on('dragend', '.ais-lib-card', function () {
            $(this).removeClass('is-dragging');
            sendToFrame({ type: 'ai-editor-external-drag-end' });
        });
        $('#ais-sec-chips').on('click', '.ais-lib-chip', function () {
            activeGroup = String($(this).data('group') || '');
            renderSections();
        });
    }

    // Small cache so a drop inserts at once (the markup is fetched when the drag starts).
    var secCache = {};
    function fetchSection(id) {
        if (secCache[id]) return secCache[id];
        var d = $.Deferred();
        secCache[id] = d.promise();
        ajax('ais_get_section', { section_id: id }).done(function (res) {
            if (res && res.success) d.resolve(res.data.section); else { delete secCache[id]; d.reject(res); }
        }).fail(function () { delete secCache[id]; d.reject(); });
        return secCache[id];
    }
    function prefetchSection(id) { fetchSection(id); }
    window.smSections = { fetch: fetchSection };

    function openSectionPreview(title, sectionId) {
        $('#ai-section-preview-title').text(title || 'Section Preview');
        var $f = $('#ai-section-preview-frame');
        $f.removeAttr('srcdoc').attr('src', 'about:blank');
        $('#ai-section-preview-modal').show();
        ajax('ais_section_preview', { section_id: sectionId }).done(function (res) {
            if (res && res.success) {
                $f.attr('srcdoc', res.data.preview);
            } else {
                toast((res && res.data && res.data.message) || 'Preview failed.', false);
                $('#ai-section-preview-modal').hide();
            }
        }).fail(function () {
            toast('Preview failed.', false);
            $('#ai-section-preview-modal').hide();
        });
    }

    function openPreview(title, url) {
        if (!url) { toast('No preview available.', false); return; }
        $('#ai-section-preview-title').text(title || 'Section Preview');
        $('#ai-section-preview-frame').attr('src', url);
        $('#ai-section-preview-modal').show();
    }

    function insertSection(id, viaDrop) {
        if (!viaDrop) toast('Adding section...');
        fetchSection(id).done(function (sec) {
            sendToFrame({
                type: 'ai-editor-insert-section',
                sectionId: sec.id,
                html: sec.html,
                css: sec.css,
                position: position(),
                viaDrop: !!viaDrop
            });
        }).fail(function (res) {
            toast((res && res.data && res.data.message) || 'Could not load the section.', false);
        });
    }

    /* ------------------------------------------------------------------
       Global sections
       ------------------------------------------------------------------ */
    var globalsMore = {}, selectedVariant = '', keepTab = false;

    function showVersions() {
        var m = globalsMore[selectedGlobalId], list = m && m.versions ? m.versions : {}, ids = Object.keys(list);
        $('.ais-sec__version').prop('hidden', !ids.length);
        $('#ais-global-version').html('<option value="">Main version</option>' + ids.map(function (k) { return '<option value="' + esc(k) + '">' + esc(list[k]) + '</option>'; }).join('')).val(selectedVariant);
    }

    function showUsed(id, title) {
        ajax('ais_get_global', { id: id, used: 1 }).done(function (res) {
            if (!res || !res.success) { toast('Could not load the list.', false); return; }
            var d = document.createElement('dialog');
            d.className = 'sm-ask';
            d.innerHTML = '<h2></h2><div class="ais-used"></div><div class="sm-ask__row"><button type="button" class="sm-ask__btn is-primary">Close</button></div>';
            d.querySelector('h2').textContent = title + ' is used on';
            var box = d.querySelector('.ais-used');
            res.data.used.forEach(function (u) {
                var p = document.createElement('p'), a = document.createElement('a');
                a.href = u.edit; a.target = '_blank'; a.rel = 'noopener'; a.textContent = u.title;
                p.append(a, [u.popup ? ' (popup)' : '', u.draft ? ' (not live)' : '', u.version ? ', version: ' + u.version : ''].join(''));
                box.appendChild(p);
            });
            if (!res.data.used.length) box.textContent = 'No page yet. Changes on the page you have open count after you press Save.';
            d.querySelector('button').onclick = function () { d.close(); };
            d.addEventListener('close', function () { d.remove(); });
            document.body.appendChild(d);
            d.showModal();
        }).fail(function () { toast('Could not load the list.', false); });
    }

    function loadGlobals() {
        var $list = $('#ais-globals-list');
        ajax('ais_list_globals', {}).done(function (res) {
            if (!res || !res.success) { $list.html('<p class="style-hint">Could not load global sections.</p>'); return; }
            var g = res.data.globals || {};
            var ids = Object.keys(g);
            globalsMore = res.data.more || {};
            showVersions();
            if (!ids.length) {
                $list.html('<p class="style-hint">No global sections yet. Select any section on the page and save it as global above.</p>');
                return;
            }
            var html = '';
            ids.forEach(function (id) {
                html += '<div class="ais-sec__card ais-sec__card--global" data-global-id="' + esc(id) + '">'
                    + '<div class="ais-sec__card-name">' + esc(g[id]) + '</div>'
                    + versionRow(id)
                    + '<div class="ais-sec__card-actions">'
                    + '<button type="button" class="code-btn is-primary ais-global-insert-btn" data-global-id="' + esc(id) + '">Insert</button>'
                    + '<button type="button" class="code-btn ais-global-edit-btn" data-global-id="' + esc(id) + '" data-global-title="' + esc(g[id]) + '">Save selected over it</button>'
                    + '<button type="button" class="code-btn ais-global-new-btn" data-global-id="' + esc(id) + '" data-global-title="' + esc(g[id]) + '">Save selected as a version</button>'
                    + '<button type="button" class="code-btn ais-global-code-btn" data-global-id="' + esc(id) + '">Use elsewhere</button>'
                    + '<button type="button" class="code-btn ais-global-used-btn" data-global-id="' + esc(id) + '" data-global-title="' + esc(g[id]) + '">Used on ' + ((globalsMore[id] || {}).used || 0) + '</button>'
                    + '<button type="button" class="code-btn ais-global-delete-btn" data-global-id="' + esc(id) + '">Delete</button>'
                    + '</div></div>';
            });
            $list.html(html);
        }).fail(function () { $list.html('<p class="style-hint">Could not load global sections.</p>'); });

        $list.off('click').on('click', '.ais-global-insert-btn', function () {
            insertGlobal($(this).data('global-id'));
        });
        $list.on('click', '.ais-global-delete-btn', function () {
            var id = $(this).data('global-id');
            smUI.confirm({ title: 'Delete this global section?', text: 'It disappears from every page that uses it. This cannot be undone.', yes: 'Delete everywhere', danger: true }).then(function (ok) { if (ok) ajax('ais_delete_global', { id: id }).done(function (res) {
                if (res && res.success) { toast('Global section deleted.'); loadGlobals(); }
                else toast((res && res.data && res.data.message) || 'Delete failed.', false);
            }); });
        });
        $list.on('click', '.ais-global-code-btn', function () { smUI.ask({ title: 'Use this section on other pages', text: ['In Elementor: add the widget "SiteMirror section" and choose it there.', 'In the block editor or any other builder: add a Shortcode block with this text.', '[smwp_section id="' + $(this).data('global-id') + '"]'], cancel: false, buttons: [{ label: 'Close', value: false, kind: 'primary' }] }); });
        $list.on('click', '.ais-global-used-btn', function () { showUsed($(this).data('global-id'), $(this).data('global-title')); });
        $list.on('click', '.ais-global-new-btn', function () {
            var id = $(this).data('global-id'), title = $(this).data('global-title');
            askName('Name of the version', 'For example: dark, or short').then(function (name) {
                if (!name) return;
                pendingGlobalOverwrite = { id: id, title: title, variant: 'new', name: name };
                sendToFrame({ type: 'ai-editor-extract-section' });
            });
        });
        $list.on('click', '.ais-version-delete', function () {
            var id = $(this).data('global-id'), v = $(this).data('variant');
            smUI.confirm({ title: 'Delete this version?', text: 'Pages that use it show the main version instead.', yes: 'Delete version', danger: true }).then(function (ok) {
                if (ok) ajax('ais_delete_global', { id: id, variant: v }).done(function () { toast('Version deleted.'); loadGlobals(); });
            });
        });
        $list.on('click', '.ais-global-edit-btn', function () {
            var id = $(this).data('global-id');
            pendingGlobalOverwrite = { id: id, title: $(this).data('global-title') };
            sendToFrame({ type: 'ai-editor-extract-section' });
        });
    }

    var pendingGlobalOverwrite = null;

    function versionRow(id) {
        var v = (globalsMore[id] || {}).versions || {}, k = Object.keys(v);
        if (!k.length) return '';
        return '<div class="ais-sec__card-desc">Versions: ' + k.map(function (x) {
            return '<span class="ais-ver">' + esc(v[x]) + ' <button type="button" class="ais-version-delete" data-global-id="' + esc(id) + '" data-variant="' + esc(x) + '" aria-label="Delete version ' + esc(v[x]) + '">&times;</button></span>';
        }).join(' ') + '</div>';
    }

    function askName(title, hint) {
        return new Promise(function (resolve) {
            var d = document.createElement('dialog');
            d.className = 'sm-ask';
            d.innerHTML = '<form method="dialog"><h2></h2><p><input type="text" maxlength="60" class="style-control" style="width:100%"></p><div class="sm-ask__row"><button type="button" class="sm-ask__btn">Cancel</button><button value="yes" class="sm-ask__btn is-primary">Save</button></div></form>';
            d.querySelector('h2').textContent = title;
            var input = d.querySelector('input');
            input.placeholder = hint;
            input.setAttribute('aria-label', title);
            d.querySelector('[type=button]').onclick = function () { d.close('no'); };
            d.addEventListener('close', function () { resolve(d.returnValue === 'yes' ? input.value.trim() : ''); d.remove(); });
            document.body.appendChild(d);
            d.showModal();
        });
    }

    function insertGlobal(id) {
        toast('Loading global section...');
        ajax('ais_get_global', { id: id }).done(function (res) {
            if (res && res.success) {
                sendToFrame({
                    type: 'ai-editor-insert-global',
                    globalId: res.data.global.id,
                    globalTitle: res.data.global.title,
                    html: res.data.global.html,
                    css: res.data.global.css,
                    position: position()
                });
            } else {
                toast((res && res.data && res.data.message) || 'Could not load the global section.', false);
            }
        }).fail(function () { toast('Could not load the global section.', false); });
    }

    function saveSelectedAsGlobal() {
        var title = $('#ais-global-title').val().trim();
        if (!title) { toast('Give the global section a name first.', false); $('#ais-global-title').focus(); return; }
        pendingGlobalOverwrite = null;
        pendingGlobalTitle = title;
        sendToFrame({ type: 'ai-editor-extract-section' });
    }

    var pendingGlobalTitle = '';

    function onExtractResult(data) {
        if (!data || !data.ok) {
            toast((data && data.message) || 'Select an element on the page first.', false);
            pendingGlobalOverwrite = null;
            pendingGlobalTitle = '';
            return;
        }
        var title, gid, variant = null;
        if (pendingGlobalOverwrite) {
            // A version is replaced by itself, never by accident by the main one.
            variant = pendingGlobalOverwrite.variant || (Number(data.globalId) === Number(pendingGlobalOverwrite.id) && data.variant) || null;
            title = pendingGlobalOverwrite.title;
            gid = pendingGlobalOverwrite.id;
        } else {
            title = pendingGlobalTitle;
            gid = 0;
        }
        var versionName = pendingGlobalOverwrite && pendingGlobalOverwrite.name;
        pendingGlobalOverwrite = null;
        pendingGlobalTitle = '';
        $('#ais-global-title').val('');

        ajax('ais_save_global', $.extend({ title: versionName || title, html: data.html, css: data.css || '', id: gid }, variant ? { variant: variant } : {})).done(function (res) {
            if (res && res.success) {
                toast(versionName ? 'Version saved. Choose it on any page where this section is used.' : gid ? 'Global section updated everywhere.' : 'Global section saved.');
                loadGlobals();
                // Swap the extracted element for a linked placeholder.
                sendToFrame({ type: 'ai-editor-replace-with-global', uid: data.uid, html: data.html, globalId: res.data.id, globalTitle: res.data.title, variant: res.data.variant || '' });
            } else {
                toast((res && res.data && res.data.message) || 'Could not save the global section.', false);
            }
        }).fail(function () { toast('Could not save the global section.', false); });
    }

    /* ------------------------------------------------------------------
       Cloud library
       ------------------------------------------------------------------ */
    function saveCloudSettings() {
        var $st = $('#ais-cloud-status');
        ajax('ais_cloud_save_settings', {
            url: $('#ais-cloud-url').val(),
            enabled: $('#ais-cloud-enabled').is(':checked') ? 1 : 0
        }).done(function (res) {
            if (res && res.success) {
                $st.text('Saved.').show();
                D.cloud_enabled = !!res.data.enabled;
                if (D.cloud_enabled) loadCloudCatalog(false);
            } else {
                $st.text((res && res.data && res.data.message) || 'Save failed.').show();
            }
        }).fail(function () { $st.text('Save failed.').show(); });
    }

    function loadCloudCatalog(refresh) {
        var $list = $('#ais-cloud-list');
        var $st = $('#ais-cloud-status');
        $st.text('Loading catalogue...').show();
        ajax('ais_cloud_catalog', { refresh: refresh ? 1 : 0 }).done(function (res) {
            if (res && res.success) {
                var t = res.data.templates || [];
                $st.text(t.length + ' remote template(s).').show();
                var html = '';
                t.forEach(function (x) {
                    html += '<div class="ais-sec__card" data-cloud-id="' + esc(x.id) + '">'
                        + '<div class="ais-sec__card-name">' + esc(x.name) + '</div>'
                        + '<div class="ais-sec__card-desc">' + esc(x.description) + ' <span class="ais-sec__badge">' + esc(x.category) + '</span></div>'
                        + '<div class="ais-sec__card-actions">'
                        + '<button type="button" class="code-btn is-primary ais-cloud-insert-btn" data-cloud-id="' + esc(x.id) + '">Insert</button>'
                        + '</div></div>';
                });
                $list.html(html || '<p class="style-hint">The catalogue is empty.</p>');
            } else {
                $st.text((res && res.data && res.data.message) || 'Could not load the catalogue.').show();
            }
        }).fail(function () { $st.text('Could not reach the catalogue. Check the URL and try again.').show(); });

        $list.off('click').on('click', '.ais-cloud-insert-btn', function () {
            var id = $(this).data('cloud-id');
            toast('Downloading template...');
            ajax('ais_cloud_template', { template_id: id }).done(function (res) {
                if (res && res.success) {
                    sendToFrame({
                        type: 'ai-editor-insert-section',
                        sectionId: 'cloud-' + res.data.template.id,
                        html: res.data.template.html,
                        css: res.data.template.css,
                        position: position()
                    });
                } else {
                    toast((res && res.data && res.data.message) || 'Download failed.', false);
                }
            }).fail(function () { toast('Download failed.', false); });
        });
    }

    /* ------------------------------------------------------------------
       Version history
       ------------------------------------------------------------------ */
    function openHistory() {
        $('#ai-history-modal').show();
        var $list = $('#ai-history-list');
        $list.html('<p class="style-hint">Loading versions...</p>');
        var data = { action: 'ais_list_versions', nonce: SAVE_NONCE, post_id: (window.aiSiteEditorData && window.aiSiteEditorData.post_id) || 0 };
        $.post(AJAX, data).done(function (res) {
            if (!res || !res.success) { $list.html('<p class="style-hint">Could not load versions.</p>'); return; }
            var v = res.data.versions || [];
            if (!v.length) { $list.html('<p class="style-hint">No versions yet. Save the page and the first snapshot appears here.</p>'); return; }
            var html = '<table class="widefat striped"><thead><tr><th>Saved</th><th>By</th><th><span class="screen-reader-text">Actions</span></th></tr></thead><tbody>';
            v.forEach(function (x) {
                var kb = x.bytes > 1024 ? Math.round(x.bytes / 1024) + ' KB' : x.bytes + ' B';
                html += '<tr>'
                    + '<td title="' + esc(kb) + '">' + esc(x.when || x.date) + (x.note ? '<br><small>' + esc(x.note) + '</small>' : '') + '</td>'
                    + '<td>' + esc(x.author) + '</td>'
                    + '<td style="white-space:nowrap;">'
                    + (x.usable === false ? '<em>Stored by an older plugin version, cannot be restored</em>'
                        : '<button type="button" class="code-btn ais-hist-preview" data-id="' + x.id + '">Preview</button> '
                        + '<button type="button" class="code-btn is-primary ais-hist-restore" data-id="' + x.id + '">Restore</button>')
                    + '</td></tr>';
            });
            $list.html(html + '</tbody></table>');
        }).fail(function () { $list.html('<p class="style-hint">Could not load versions.</p>'); });
    }

    function previewVersion(id) {
        var data = { action: 'ais_preview_version', nonce: SAVE_NONCE, version_id: id };
        $.post(AJAX, data).done(function (res) {
            if (res && res.success) {
                $('#ai-section-preview-title').text('Version preview');
                var doc = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:sans-serif;max-width:1100px;margin:0 auto;padding:20px;}img{max-width:100%;height:auto;}</style></head><body>' + res.data.html + '</body></html>';
                $('#ai-section-preview-frame').attr('srcdoc', doc);
                $('#ai-section-preview-modal').show();
            } else {
                toast((res && res.data && res.data.message) || 'Preview failed.', false);
            }
        }).fail(function () { toast('Preview failed.', false); });
    }

    function restoreVersion(id) {
        // The list is a window of its own; the question has to be on top of it.
        smUI.confirm({ title: 'Go back to this version?', text: ['It replaces the live page now. The page as it was last saved stays in this list, so you can come back to it.', $('#save-btn').hasClass('has-unsaved') ? 'Changes you have not saved are lost. Press Cancel and save first if you want to keep them.' : ''], yes: 'Restore version' })
            .then(function (ok) { if (ok) doRestore(id); });
    }

    function doRestore(id) {
        var data = { action: 'ais_restore_version', nonce: SAVE_NONCE, version_id: id };
        $.post(AJAX, data).done(function (res) {
            if (res && res.success) {
                toast('Version restored. Reloading editor...');
                $('#ai-history-modal').hide();
                var f = frame();
                if (f) f.src = f.src; // reload the canvas with restored content
            } else {
                toast((res && res.data && res.data.message) || 'Restore failed.', false);
            }
        }).fail(function () { toast('Restore failed.', false); });
    }

    /* ------------------------------------------------------------------
       Incoming messages from the canvas iframe
       ------------------------------------------------------------------ */
    window.addEventListener('message', function (event) {
        var d = event.data || {};
        if (d.type === 'ai-editor-section-dropped') {
            var fr = frame();
            if (fr && event.source === fr.contentWindow && /^[a-z0-9_-]+$/.test(String(d.id || ''))) insertSection(d.id, true);
        } else if (d.type === 'ai-editor-extract-result') {
            onExtractResult(d);
        } else if (d.type === 'ai-editor-global-selected') {
            selectedGlobalId = d.globalId || 0;
            selectedGlobalTitle = d.globalTitle || '';
            selectedVariant = d.variant || '';
            showVersions();
            // Another version was just chosen here, so this list stays open.
            if (keepTab) { keepTab = false; setTimeout(function () { $('[data-tab="tab-sections"]').trigger('click'); }, 0); }
            var $bar = $('#ais-sec-global-bar');
            if (selectedGlobalId) {
                $bar.find('.ais-sec__global-title').text('Global: ' + selectedGlobalTitle);
                $bar.show();
            } else {
                $bar.hide();
            }
        }
    });

    /* ------------------------------------------------------------------
       Boot
       ------------------------------------------------------------------ */
    $(function () {
        buildPanel();

        $('#history-btn').on('click', openHistory);
        $('#ai-history-close').on('click', function () { $('#ai-history-modal').hide(); });
        $('#ai-history-modal').on('click', function (e) { if (e.target === this) $(this).hide(); });
        $('#ai-history-list').on('click', '.ais-hist-preview', function () { previewVersion($(this).data('id')); });
        $('#ai-history-list').on('click', '.ais-hist-restore', function () { restoreVersion($(this).data('id')); });

        $('#ai-zoom-devices').on('click', '[data-w]', function () {
            $('#ai-zoom-devices [data-w]').removeClass('is-on');
            $(this).addClass('is-on');
            $('#ai-section-preview-frame').css('max-width', $(this).data('w'));
        });
        $('#ai-zoom-insert').on('click', function () {
            if (!zoomId) return;
            insertSection(zoomId);
            $('#ai-section-preview-close').trigger('click');
        });
        $('#ai-section-preview-close').on('click', function () {
            $('#ai-section-preview-modal').hide();
            $('#ai-section-preview-frame').attr('src', 'about:blank').removeAttr('srcdoc');
        });
        $('#ai-section-preview-modal').on('click', function (e) {
            if (e.target === this) {
                $(this).hide();
                $('#ai-section-preview-frame').attr('src', 'about:blank').removeAttr('srcdoc');
            }
        });

        // Collapsible groups inside the Sections tab reuse the editor's
        // existing collapse behaviour (delegated in editor-main.js).
    });
})(jQuery);
