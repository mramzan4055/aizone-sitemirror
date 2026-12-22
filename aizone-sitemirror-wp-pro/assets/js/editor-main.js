jQuery(document).ready(function($) {
    // Check if the data variable is defined
    if (typeof aiSiteEditorData === 'undefined') {
        console.error('aiSiteEditorData is not defined');
        return;
    }

    const $iframe = $('#ai-editor-iframe');
    const $frameContainer = $('#frame-container');
    const $saveBtn = $('#save-btn');
    const $saveSpinner = $saveBtn.find('.save-spinner');
    const $btnText = $saveBtn.find('.btn-text');
    const $container = $('.ai-editor-container');
    const $saveStatus = $('#editor-save-status');
    let selectedElementInfo = null;

    // v8.1: Simple mode is the default. Pro mode reveals the same advanced
    // controls without creating a second editor or changing page markup.
    const EDITOR_MODE_KEY = 'aisEditorMode';
    function applyEditorMode(mode) {
        mode = mode === 'pro' ? 'pro' : 'simple';
        $container.toggleClass('is-simple-mode', mode === 'simple');
        $container.toggleClass('is-pro-mode', mode === 'pro');
        $container.attr('data-editor-mode', mode);
        $('#editor-mode-toggle').attr('aria-pressed', mode === 'pro' ? 'true' : 'false');

        // Never leave a hidden Pro-only panel active when switching back.
        if (mode === 'simple') {
            const activeTopTab = $('.sidebar-tabs .tab-btn.active');
            if (activeTopTab.hasClass('ais-pro-only')) activateTab('tab-styles');
            if ($('#subtab-advanced').hasClass('active')) activateSubTab('subtab-content');
            toggleNavigatorPanel(false);
        }
        sendToFrame({ type: 'ai-editor-mode', mode: mode });
        try { window.localStorage.setItem(EDITOR_MODE_KEY, mode); } catch (err) { /* optional */ }
    }
    let initialEditorMode = 'simple';
    try { initialEditorMode = window.localStorage.getItem(EDITOR_MODE_KEY) || 'simple'; } catch (err) { /* optional */ }
    applyEditorMode(initialEditorMode);

    $('#editor-mode-toggle').on('click', function() {
        applyEditorMode($container.hasClass('is-pro-mode') ? 'simple' : 'pro');
    });

    const $pageSwitcher = $('#editor-page-switcher');
    $pageSwitcher.data('current', $pageSwitcher.val() || '');
    $pageSwitcher.on('change', async function() {
        const target = this.value;
        if (!target) return;
        if (hasUnsavedChanges) {
            const go = await smUI.confirm({ title: 'Open the other page?', text: 'Your changes here are not live yet. They are kept as a draft, and you are asked about them when you come back.', yes: 'Open the other page', no: 'Stay here' });
            if (!go) { $(this).val($(this).data('current') || ''); return; }
            switching = true;
        }
        window.location.href = target;
    });

    $('#editor-shortcuts-btn').on('click', function() { $('#editor-shortcuts-modal').css('display', 'flex'); });
    $(document).on('click', '[data-close-shortcuts="1"]', function() { $('#editor-shortcuts-modal').hide(); });

    // ------------------------------------------------------------------
    // Unsaved changes
    //
    // There was no protection at all before this: no dirty flag and no
    // beforeunload handler anywhere in the plugin, so closing the tab threw
    // the work away without a word. The canvas reports every change it
    // records for undo, which is the same set of changes worth warning about.
    // ------------------------------------------------------------------
    let hasUnsavedChanges = false;
    // Grows with every change. Tells a save apart from edits made while it ran.
    let changeSeq = 0, savingSeq = 0, forceSave = false, switching = false;

    function setUnsaved(dirty) {
        hasUnsavedChanges = !!dirty;
        $saveBtn.toggleClass('has-unsaved', hasUnsavedChanges);
        $saveBtn.attr('title', hasUnsavedChanges
            ? 'You have unsaved changes'
            : 'Everything is saved');
        $saveStatus
            .toggleClass('is-dirty', hasUnsavedChanges)
            .toggleClass('is-saved', !hasUnsavedChanges)
            .removeClass('is-saving')
            .text(hasUnsavedChanges ? 'Unsaved' : 'Saved');
    }

    $(window).on('beforeunload', function() {
        if (!hasUnsavedChanges || switching || drafts.leaving()) return undefined;
        // The text is the browser's own these days; returning anything
        // truthy is what asks it to prompt.
        return 'You have unsaved changes to this page.';
    });

    const drafts = smDrafts.start({
        config: aiSiteEditorData,
        send: message => sendToFrame(message),
        isDirty: () => hasUnsavedChanges,
        seq: () => changeSeq,
        raiseSeq: n => { changeSeq += n; },
        note: text => { $saveStatus.attr('title', text); if (text) $saveStatus.text('Draft kept'); },
        retry: force => { forceSave = !!force; $saveBtn.prop('disabled', false).trigger('click'); }
    });

    // Link/Unlink Toggles state (Unlinked by default for independent Top, Right, Bottom, Left controls)
    let marginLinked = false;
    let paddingLinked = false;
    let radiusLinked = false;

    // Which device the Styles panel currently edits. The highlighted button
    // in the in-panel device switcher is the indicator for this.
    let currentDevice = 'desktop';

    // Collapsible style-group sections (Feature 4 - Element Style Panel)
    $(document).on('click', '.style-group.collapsible > .style-group-title, .style-group.collapsible > .style-group-header', function(e) {
        // Margin/Padding groups put their link/unlink button inside the
        // same header row - don't let clicking it also collapse the group.
        if ($(e.target).closest('.link-sides-btn').length) return;
        $(this).closest('.style-group').toggleClass('collapsed');
    });

    // 1. Sidebar Tab Switching
    function activateTab(tabId) {
        $('.tab-btn').removeClass('active');
        $(`.tab-btn[data-tab="${tabId}"]`).addClass('active');
        $('.tab-pane').removeClass('active');
        $('#' + tabId).addClass('active');
        $('.sidebar-content').scrollTop(0);
    }

    $('.tab-btn').on('click', function() {
        activateTab($(this).data('tab'));
    });

    // 1a. Content / Style / Advanced sub-tabs inside the Styles panel.
    //
    // The panel remembers where you were working: per widget first (come
    // back to that heading and you land on Style again), otherwise the tab
    // you used most recently, so moving between similar widgets doesn't
    // keep throwing you back to Content.
    // Kept in sessionStorage (keyed per page) so it also survives a save or
    // a reload of the editor, not just the current selection cycle.
    const SUBTAB_STORE_KEY = 'aisSubTabMemory_' + (aiSiteEditorData.post_id || 0);
    let subTabMemory = {};
    let lastUsedSubTab = 'subtab-content';

    try {
        const stored = JSON.parse(window.sessionStorage.getItem(SUBTAB_STORE_KEY) || '{}');
        if (stored && typeof stored === 'object') {
            subTabMemory = stored.widgets && typeof stored.widgets === 'object' ? stored.widgets : {};
            lastUsedSubTab = stored.last || 'subtab-content';
        }
    } catch (err) {
        // Private mode / storage disabled - memory just stays in-session.
    }

    function persistSubTabMemory() {
        try {
            window.sessionStorage.setItem(SUBTAB_STORE_KEY, JSON.stringify({
                widgets: subTabMemory,
                last: lastUsedSubTab
            }));
        } catch (err) { /* non-fatal */ }
    }

    function activateSubTab(subTabId) {
        $('.sub-tab-btn').removeClass('active');
        $(`.sub-tab-btn[data-subtab="${subTabId}"]`).addClass('active');
        $('.sub-tab-pane').removeClass('active');
        $('#' + subTabId).addClass('active');
    }

    function rememberSubTab(subTabId) {
        lastUsedSubTab = subTabId;
        if (selectedElementInfo && selectedElementInfo.aisId) {
            subTabMemory[selectedElementInfo.aisId] = subTabId;
        }
        persistSubTabMemory();
    }

    // Which sub-tab should open for this element: its own last-used tab,
    // else the last tab used anywhere, else Content.
    function preferredSubTabFor(aisId) {
        return subTabMemory[aisId] || lastUsedSubTab || 'subtab-content';
    }

    $(document).on('click', '.sub-tab-btn', function() {
        const subTabId = $(this).data('subtab');
        activateSubTab(subTabId);
        rememberSubTab(subTabId);
    });

    // 1b. Navigator flyout panel (moved out of the sidebar tabs).
    function toggleNavigatorPanel(forceOpen) {
        const $panel = $('#navigator-panel');
        const shouldOpen = (typeof forceOpen === 'boolean') ? forceOpen : !$panel.is(':visible');
        $panel.toggle(shouldOpen);
        sendToFrame({type:'sm-layers',open:shouldOpen});
        $('#navigator-toggle-btn').toggleClass('active', shouldOpen);
    }

    $('#navigator-toggle-btn').on('click', function() {
        toggleNavigatorPanel();
    });

    $('#navigator-panel-close').on('click', function() {
        toggleNavigatorPanel(false);
    });

    // 1c. Undo / Redo. The canvas owns the history, so the buttons and the
    // keyboard shortcuts both just forward the intent into the iframe.
    function sendToFrame(payload) {
        if ($iframe[0] && $iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage(payload, window.location.origin);
        }
    }

    $('#undo-btn').on('click', function() {
        sendToFrame({ type: 'ai-editor-undo' });
    });

    $('#redo-btn').on('click', function() {
        sendToFrame({ type: 'ai-editor-redo' });
    });

    // Escape closes whichever dialog is on top.
    $(document).on('keydown', function(e) {
        if (e.key !== 'Escape') return;
        const $open = $('.ai-modal-overlay:visible').last();
        if ($open.length) { e.preventDefault(); $open.find('.ai-modal-close').first().trigger('click'); }
    });

    // Keyboard shortcuts also work while focus is in the admin panel (the
    // iframe only receives key events when focus is inside the canvas).
    $(document).on('keydown', function(e) {
        const tag = (e.target.tagName || '').toUpperCase();
        const typing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || e.target.isContentEditable;
        const meta = e.ctrlKey || e.metaKey;

        if (meta && (e.key === 'z' || e.key === 'Z')) {
            if (typing) return;
            e.preventDefault();
            sendToFrame({ type: e.shiftKey ? 'ai-editor-redo' : 'ai-editor-undo' });
            return;
        }
        if (meta && (e.key === 'y' || e.key === 'Y')) {
            if (typing) return;
            e.preventDefault();
            sendToFrame({ type: 'ai-editor-redo' });
            return;
        }
        if (meta && (e.key === 's' || e.key === 'S')) {
            e.preventDefault();
            if (!$saveBtn.prop('disabled')) $saveBtn.trigger('click');
            return;
        }
        if (meta && (e.key === 'd' || e.key === 'D')) {
            if (typing || !selectedElementInfo || !selectedElementInfo.aisId) return;
            e.preventDefault();
            sendToFrame({ type: 'ai-editor-duplicate-selected' });
            return;
        }
        if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) {
            if (typing || !selectedElementInfo) return;
            e.preventDefault();
            sendToFrame({ type: 'ai-editor-move-selected', direction: e.key === 'ArrowUp' ? 'up' : 'down' });
            return;
        }
        if (e.key === 'Escape') {
            $('#editor-shortcuts-modal').hide();
            toggleNavigatorPanel(false);
            sendToFrame({ type: 'ai-editor-deselect' });
            return;
        }

        if (e.key === 'Delete' || e.key === 'Backspace') {
            if (typing) return;
            if (!selectedElementInfo) return;
            e.preventDefault();
            sendToFrame({ type: 'ai-editor-delete-selected' });
        }
    });

    // 2. Viewport Switcher (Desktop / Tablet / Mobile)
    // This also decides which device the Styles panel edits for - the
    // canvas preview and the responsive edit scope are always the same
    // device, so what you see while editing is what you're changing.
    function setEditorDevice(view) {
        $('.view-btn').removeClass('active');
        $('.view-btn[data-view="' + view + '"]').addClass('active');
        $('#sidebar-device-segmented button').removeClass('active');
        $('#sidebar-device-segmented button[data-device="' + view + '"]').addClass('active');

        $frameContainer.removeClass('frame-mode-desktop frame-mode-tablet frame-mode-mobile');
        $frameContainer.addClass('frame-mode-' + view);

        currentDevice = view;
        if (window.smSectionPanel) smSectionPanel.device(view);
        if (window.smScreens) smScreens.device(view);
        fitSoon();

        // v6.5.1: tell the canvas which device the Styles panel is editing,
        // so it re-announces the selection with that device's managed values
        // instead of leaving stale desktop values in the panel.
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-device-change',
                device: view
            }, window.location.origin);
        }
    }
    // Virtual desktop width: on a laptop the canvas is often narrower than
    // the site's tablet breakpoint, which made "Desktop" show the phone
    // layout. In Desktop view the page is laid out at a real desktop width
    // and scaled down to fit, so what you edit is what a desktop visitor sees.
    // v15.8.0: tablet and phone too. On a small laptop the tablet view was
    // squeezed below the phone size and showed the phone layout instead.
    var VIRTUAL_DESKTOP = 1280;
    function fitDesktop() {
        var fr = $iframe[0], box = $frameContainer[0];
        if (!fr || !box) return;
        var desktop = currentDevice === 'desktop';
        var want = desktop ? VIRTUAL_DESKTOP : (window.smFrameWidth && window.smFrameWidth(currentDevice)) || (currentDevice === 'tablet' ? 768 : 390);
        var par = box.parentNode, cs = window.getComputedStyle(par), bs = window.getComputedStyle(box);
        var edge = desktop ? 0 : (parseFloat(bs.borderLeftWidth) || 0) + (parseFloat(bs.borderRightWidth) || 0);
        var w = par.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0) - edge;
        var h = par.clientHeight - (parseFloat(cs.paddingTop) || 0) - (parseFloat(cs.paddingBottom) || 0);
        if (!w || !h || (desktop && w >= VIRTUAL_DESKTOP)) {
            fr.style.width = ''; fr.style.height = ''; fr.style.transform = ''; fr.style.transformOrigin = ''; box.style.width = '';
            box.classList.remove('is-virtual');
            return;
        }
        var k = Math.min(1, w / want);
        box.style.width = desktop ? '' : Math.ceil(want * k) + (bs.boxSizing === 'border-box' ? edge : 0) + 'px';
        box.classList.add('is-virtual');
        fr.style.width = want + 'px';
        fr.style.height = Math.ceil((desktop ? h : box.clientHeight || h) / k) + 'px';
        fr.style.transformOrigin = '0 0';
        fr.style.transform = k === 1 ? '' : 'scale(' + k + ')';
    }
    $(document).on('sm-width', () => fitSoon());
    var fitBusy = false;
    function fitSoon() {
        if (fitBusy) return;
        fitBusy = true;
        window.requestAnimationFrame(function () { fitBusy = false; fitDesktop(); });
    }
    window.addEventListener('resize', fitSoon);
    $frameContainer.on('transitionend', fitSoon);
    if (window.ResizeObserver && $frameContainer[0]) {
        new ResizeObserver(fitSoon).observe($frameContainer[0].parentNode || $frameContainer[0]);
    }
    fitSoon();
    $('.view-btn').on('click', function() {
        setEditorDevice($(this).data('view'));
    });
    // v7.0.0: the same switcher inside the inspector, for users who live in
    // the sidebar.
    $('#sidebar-device-segmented button').on('click', function() {
        setEditorDevice($(this).data('device'));
    });

    // 3. Link / Unlink Button Toggles
    $('#toggle-margin-link').on('click', function() {
        marginLinked = !marginLinked;
        $(this).toggleClass('active', marginLinked);
    });
    $('#toggle-padding-link').on('click', function() {
        paddingLinked = !paddingLinked;
        $(this).toggleClass('active', paddingLinked);
    });
    $('#toggle-radius-link').on('click', function() {
        radiusLinked = !radiusLinked;
        $(this).toggleClass('active', radiusLinked);
    });

    // 4. Color Pickers Sync
    function bindColorPickerSync(textId, pickerId, propName) {
        $(pickerId).on('input', function() {
            const val = $(this).val();
            $(textId).val(val);
            if (propName === 'border-color' && val) {
                if ($('#style-border-style').val() === 'none') {
                    $('#style-border-style').val('solid');
                    sendStyleChange('border-style', 'solid');
                }
                const currentWidth = $('#style-border-width').val();
                if (!currentWidth || parseInt(currentWidth) <= 0) {
                    $('#style-border-width').val(2);
                    sendStyleChange('border-width', '2px');
                }
            }
            sendStyleChange(propName, val);
        });
        $(textId).on('input', function() {
            const val = $(this).val();
            $(pickerId).val(val.startsWith('#') ? val : '#000000');
            if (propName === 'border-color' && val) {
                if ($('#style-border-style').val() === 'none') {
                    $('#style-border-style').val('solid');
                    sendStyleChange('border-style', 'solid');
                }
                const currentWidth = $('#style-border-width').val();
                if (!currentWidth || parseInt(currentWidth) <= 0) {
                    $('#style-border-width').val(2);
                    sendStyleChange('border-width', '2px');
                }
            }
            sendStyleChange(propName, val);
        });
    }

    bindColorPickerSync('#style-color', '#style-color-picker', 'color');
    bindColorPickerSync('#style-bg-color-2', '#style-bg-picker-2', 'background-color');
    bindColorPickerSync('#style-border-color', '#style-border-color-picker', 'border-color');
    bindColorPickerSync('#style-icon-color', '#style-icon-color-picker', 'icon-color');
    bindColorPickerSync('#style-icon-bg', '#style-icon-bg-picker', 'icon-bg');

    // v7.0.0: Background group - color / gradient / image with overlay.
    let bgType = 'color';
    let bgImageUrl = '';
    let bgVideoUrl = '';

    function setBgType(type) {
        bgType = type;
        $('#bg-type-segmented button').removeClass('active');
        $('#bg-type-segmented button[data-bg-type="' + type + '"]').addClass('active');
        $('#bg-type-color-row').toggle(type === 'color');
        $('#bg-type-gradient-rows').toggle(type === 'gradient');
        $('#bg-type-image-rows').toggle(type === 'image');
        $('#bg-type-video-rows').toggle(type === 'video');
    }
    $('#bg-type-segmented button').on('click', function() {
        const type = $(this).data('bg-type');
        setBgType(type);
        if (type === 'color') {
            sendStyleChange('background-image', 'none');
            const c = $('#style-bg-color-2').val();
            sendStyleChange('background-color', c || 'transparent');
        } else if (type === 'gradient') {
            applyBackgroundGradient();
        } else if (type === 'image') {
            applyBackgroundImage();
        } else if (type === 'video') {
            applyBackgroundVideo();
        }
    });

    function applyBackgroundGradient() {
        const c1 = $('#style-bg-gradient-1').val() || '#F97316';
        const c2 = $('#style-bg-gradient-2').val() || '#111827';
        const angle = $('#style-bg-gradient-angle').val() || '135';
        sendStyleChange('background-image', 'linear-gradient(' + angle + 'deg, ' + c1 + ', ' + c2 + ')');
        // A gradient sits on top of the color - clear the color so it shows.
        sendStyleChange('background-color', 'transparent');
    }
    $('#style-bg-gradient-1, #style-bg-gradient-2').on('input', function() {
        const val = $(this).val();
        const picker = $(this).attr('id') + '-picker';
        if (val.startsWith('#')) $('#' + picker).val(val);
        applyBackgroundGradient();
    });
    $('#style-bg-gradient-1-picker, #style-bg-gradient-2-picker').on('input', function() {
        const target = $(this).attr('id').replace('-picker', '');
        $('#' + target).val($(this).val());
        applyBackgroundGradient();
    });
    $('#style-bg-gradient-angle, #style-bg-gradient-angle-slider').on('input', function() {
        const val = $(this).val();
        $('#style-bg-gradient-angle').val(val);
        $('#style-bg-gradient-angle-slider').val(val);
        applyBackgroundGradient();
    });

    function hexToRgba(hex, opacity) {
        let h = (hex || '').replace('#', '');
        if (h.length === 3) h = h.split('').map(c => c + c).join('');
        if (!/^[0-9a-fA-F]{6}$/.test(h)) return null;
        const r = parseInt(h.substr(0, 2), 16);
        const g = parseInt(h.substr(2, 2), 16);
        const b = parseInt(h.substr(4, 2), 16);
        return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + opacity + ')';
    }
    function applyBackgroundImage() {
        if (!bgImageUrl) {
            sendStyleChange('background-image', 'none');
            return;
        }
        const overlayHex = $('#style-bg-overlay').val();
        const opacity = ($('#style-bg-overlay-opacity').val() || '50') / 100;
        let bgValue = 'url("' + bgImageUrl + '")';
        if (overlayHex) {
            const rgba = hexToRgba(overlayHex, opacity);
            if (rgba) {
                bgValue = 'linear-gradient(' + rgba + ', ' + rgba + '), url("' + bgImageUrl + '")';
            }
        }
        sendStyleChange('background-image', bgValue);
        sendStyleChange('background-size', $('#style-bg-size').val() || 'cover');
        sendStyleChange('background-position', $('#style-bg-position').val() || 'center center');
        sendStyleChange('background-color', 'transparent');
    }
    $('#style-bg-overlay, #style-bg-overlay-picker').on('input', function() {
        const isPicker = $(this).attr('id').endsWith('-picker');
        if (isPicker) {
            $('#style-bg-overlay').val($(this).val());
        } else {
            const val = $(this).val();
            if (val.startsWith('#')) $('#style-bg-overlay-picker').val(val);
        }
        applyBackgroundImage();
    });
    $('#style-bg-overlay-opacity, #style-bg-overlay-opacity-slider').on('input', function() {
        const val = $(this).val();
        $('#style-bg-overlay-opacity').val(val);
        $('#style-bg-overlay-opacity-slider').val(val);
        applyBackgroundImage();
    });
    $('#style-bg-size, #style-bg-position').on('change', applyBackgroundImage);
    $('#style-bg-image-clear').on('click', function() {
        bgImageUrl = '';
        $('#style-bg-image-preview-row').hide();
        $('#style-bg-image-preview').attr('src', '');
        applyBackgroundImage();
    });
    // Dedicated media frame for the background image (separate from the
    // element image swapper - this one feeds the background composer).
    $('#style-bg-image-btn').on('click', function() {
        if (typeof wp === 'undefined' || !wp.media) return;
        const frame = wp.media({
            title: 'Choose Background Image',
            button: { text: 'Use as background' },
            multiple: false,
            library: { type: 'image' }
        });
        frame.on('select', function() {
            const attachment = frame.state().get('selection').first().toJSON();
            bgImageUrl = attachment.url || '';
            if (bgImageUrl) {
                $('#style-bg-image-preview').attr('src', bgImageUrl);
                $('#style-bg-image-preview-row').show();
                applyBackgroundImage();
            }
        });
        frame.open();
    });

    // Background video: choose from media library, preview, and apply as a
    // <video> background element inside the selected section/container.
    function applyBackgroundVideo() {
        if (!bgVideoUrl) {
            // No video - tell the iframe to remove any background video.
            sendStyleChange('background-video', '');
            return;
        }
        const overlayHex = $('#style-bg-video-overlay').val();
        const opacity = ($('#style-bg-video-overlay-opacity').val() || '50') / 100;
        let overlayRgba = '';
        if (overlayHex) {
            const rgba = hexToRgba(overlayHex, opacity);
            if (rgba) overlayRgba = rgba;
        }
        // Send as a JSON payload so the iframe can build the <video> element.
        sendStyleChange('background-video', JSON.stringify({ url: bgVideoUrl, overlay: overlayRgba }));
        // Clear any CSS background-image so the video shows.
        sendStyleChange('background-image', 'none');
    }
    $('#style-bg-video-btn').on('click', function() {
        if (typeof wp === 'undefined' || !wp.media) return;
        const frame = wp.media({
            title: 'Choose Background Video',
            button: { text: 'Use as background' },
            multiple: false,
            library: { type: 'video' }
        });
        frame.on('select', function() {
            const attachment = frame.state().get('selection').first().toJSON();
            bgVideoUrl = attachment.url || '';
            if (bgVideoUrl) {
                $('#style-bg-video-preview').attr('src', bgVideoUrl);
                $('#bg-video-preview-row').show();
                applyBackgroundVideo();
            }
        });
        frame.open();
    });
    $('#style-bg-video-clear').on('click', function() {
        bgVideoUrl = '';
        $('#bg-video-preview-row').hide();
        $('#style-bg-video-preview').attr('src', '');
        applyBackgroundVideo();
    });
    $('#style-bg-video-overlay, #style-bg-video-overlay-picker').on('input', function() {
        const isPicker = $(this).attr('id').endsWith('-picker');
        if (isPicker) {
            $('#style-bg-video-overlay').val($(this).val());
        } else {
            const val = $(this).val();
            if (val.startsWith('#')) $('#style-bg-video-overlay-picker').val(val);
        }
        applyBackgroundVideo();
    });
    $('#style-bg-video-overlay-opacity, #style-bg-video-overlay-opacity-slider').on('input', function() {
        const val = $(this).val();
        $('#style-bg-video-overlay-opacity').val(val);
        $('#style-bg-video-overlay-opacity-slider').val(val);
        applyBackgroundVideo();
    });

    // Media controls that sit right in the Content tab: upload, pick from the
    // library, or remove - for images, and for a section's background picture
    // or video. They drive the same state as the Style > Background group.
    function openMedia(opts) {
        if (typeof wp === 'undefined' || !wp.media) {
            smUI.toast('The Media Library did not load. Reload this tab and try again.', { error: true });
            return;
        }
        const frame = wp.media({
            title: opts.title,
            button: { text: opts.button },
            multiple: false,
            library: { type: opts.type }
        });
        if (opts.upload) {
            frame.on('open', function() { try { frame.content.mode('upload'); } catch (e) {} });
        }
        frame.on('select', function() { opts.onPick(frame.state().get('selection').first().toJSON()); });
        frame.open();
    }
    /** What the canvas needs from a Media Library picture, with sizes for phones. */
    function toPic(att) {
        const full = { url: att.url || '', w: att.width || 0, h: att.height || 0 };
        const ratio = full.w && full.h ? full.w / full.h : 0;
        const list = [];
        if (ratio) {
            Object.keys(att.sizes || {}).forEach(function(key) {
                const s = att.sizes[key];
                if (key !== 'full' && s.url && s.width && s.height && Math.abs(s.width / s.height - ratio) < 0.03 * ratio) list.push(s.url.replace(/ /g, '%20') + ' ' + s.width + 'w');
            });
            if (list.length) list.push(full.url.replace(/ /g, '%20') + ' ' + full.w + 'w');
        }
        // A camera or phone file name is not a description of the picture.
        const title = String(att.title || '').replace(/[-_]+/g, ' ').trim();
        const junk = !title || /^(img|dsc\w?|pxl|image|photo|picture|screenshot|whatsapp|untitled|download)?[\s\d.()a-f]*$/i.test(title) || /^(img|dsc|pxl|screenshot|whatsapp image)\b/i.test(title);
        return { url: full.url, id: att.id || 0, w: full.w, h: full.h, srcset: list.join(', '), alt: att.alt || (junk ? '' : title) };
    }
    function useImage(att) {
        const url = att.url || '';
        if (!url) return;
        const pic = toPic(att);
        const alt = pic.alt;
        if ($iframe[0] && $iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage(Object.assign({ type: 'ai-editor-image-swapped' }, pic), window.location.origin);
        }
        $('#sidebar-image-preview').attr('src', url);
        $('#sidebar-image-filename').text(decodeURIComponent(url.split('/').pop().split('?')[0] || 'Image'));
        $('#style-image-url').val(url);
        $('#style-image-alt').val(alt);
    }
    $('#sidebar-upload-image-btn').on('click', function() {
        openMedia({ title: 'Upload an image', button: 'Use this image', type: 'image', upload: true, onPick: useImage });
    });
    $('#sidebar-remove-image-btn').on('click', function() {
        if ($iframe[0] && $iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({ type: 'ai-editor-image-removed' }, window.location.origin);
        }
        $('#sidebar-image-preview').attr('src', '');
        $('#style-image-url').val('');
        $('#sidebar-image-filename').text('No image');
    });
    $('#image-focal-grid').on('click', 'button', function() {
        const pos = $(this).data('pos');
        $('#image-focal-grid button').removeClass('is-primary');
        $(this).addClass('is-primary');
        smPicture('pos', pos);
    });

    function refreshSectionMedia() {
        const hasImg = !!bgImageUrl, hasVid = !!bgVideoUrl;
        $('#sm-bg-img-thumb').attr('src', hasImg ? bgImageUrl : '').toggle(hasImg);
        $('#sm-bg-vid-name').text(hasVid ? decodeURIComponent(bgVideoUrl.split('/').pop().split('?')[0]) : '').toggle(hasVid);
        $('#sm-bg-img-remove').prop('disabled', !hasImg);
        $('#sm-bg-vid-remove').prop('disabled', !hasVid);
    }
    function chooseBgImage(att) {
        bgImageUrl = att.url || '';
        if (!bgImageUrl) return;
        bgVideoUrl = '';
        applyBackgroundVideo();
        setBgType('image');
        $('#style-bg-image-preview').attr('src', bgImageUrl);
        $('#style-bg-image-preview-row').show();
        if (!$('#style-bg-overlay').val()) { $('#style-bg-overlay').val('#000000'); $('#style-bg-overlay-picker').val('#000000'); }
        $('#sm-bg-darken').val($('#style-bg-overlay-opacity').val() || 50);
        applyBackgroundImage();
        refreshSectionMedia();
    }
    function chooseBgVideo(att) {
        bgVideoUrl = att.url || '';
        if (!bgVideoUrl) return;
        bgImageUrl = '';
        setBgType('video');
        $('#style-bg-video-preview').attr('src', bgVideoUrl);
        $('#bg-video-preview-row').show();
        applyBackgroundVideo();
        refreshSectionMedia();
    }
    $('#sm-bg-img-upload').on('click', function() { openMedia({ title: 'Upload a background picture', button: 'Use as background', type: 'image', upload: true, onPick: chooseBgImage }); });
    $('#sm-bg-img-pick').on('click', function() { openMedia({ title: 'Choose a background picture', button: 'Use as background', type: 'image', onPick: chooseBgImage }); });
    $('#sm-bg-img-remove').on('click', function() {
        bgImageUrl = '';
        $('#style-bg-image-preview-row').hide();
        applyBackgroundImage();
        refreshSectionMedia();
    });
    $('#sm-bg-vid-upload').on('click', function() { openMedia({ title: 'Upload a background video', button: 'Use as background', type: 'video', upload: true, onPick: chooseBgVideo }); });
    $('#sm-bg-vid-pick').on('click', function() { openMedia({ title: 'Choose a background video', button: 'Use as background', type: 'video', onPick: chooseBgVideo }); });
    $('#sm-bg-vid-remove').on('click', function() {
        bgVideoUrl = '';
        $('#bg-video-preview-row').hide();
        applyBackgroundVideo();
        refreshSectionMedia();
    });
    $('#sm-bg-darken').on('input', function() {
        const v = $(this).val();
        $('#style-bg-overlay').val(v > 0 ? '#000000' : '');
        $('#style-bg-overlay-picker').val('#000000');
        $('#style-bg-overlay-opacity, #style-bg-overlay-opacity-slider').val(v);
        $('#style-bg-video-overlay').val(v > 0 ? '#000000' : '');
        $('#style-bg-video-overlay-opacity, #style-bg-video-overlay-opacity-slider').val(v);
        if (bgImageUrl) applyBackgroundImage();
        if (bgVideoUrl) applyBackgroundVideo();
    });
    $('#sm-bg-focus').on('change', function() {
        $('#style-bg-position').val($(this).val());
        if (bgImageUrl) applyBackgroundImage();
    });

    // 5. 4-Sided Margin Controls Handler
    $('.side-input[id^="style-margin-"]').on('input change', function() {
        const val = $(this).val();
        if (marginLinked) {
            $('#style-margin-top, #style-margin-right, #style-margin-bottom, #style-margin-left').val(val);
            const numVal = val !== '' ? val + 'px' : '';
            sendStyleChange('margin', numVal);
        } else {
            const side = $(this).attr('id').replace('style-margin-', '');
            sendStyleChange('margin-' + side, val !== '' ? val + 'px' : '');
        }
    });

    // 6. 4-Sided Padding Controls Handler
    $('.side-input[id^="style-padding-"]').on('input change', function() {
        const val = $(this).val();
        if (paddingLinked) {
            $('#style-padding-top, #style-padding-right, #style-padding-bottom, #style-padding-left').val(val);
            const numVal = val !== '' ? val + 'px' : '';
            sendStyleChange('padding', numVal);
        } else {
            const side = $(this).attr('id').replace('style-padding-', '');
            sendStyleChange('padding-' + side, val !== '' ? val + 'px' : '');
        }
    });

    // 7. Border Radius Controls Handler (Slider, Unified & Individual Corners)
    $('#style-border-radius-slider').on('input', function() {
        const val = $(this).val();
        $('#style-border-radius').val(val);
        applyBorderRadius(val);
    });
    $('#style-border-radius').on('input change', function() {
        const val = $(this).val();
        $('#style-border-radius-slider').val(val || 0);
        applyBorderRadius(val);
    });
    $('#style-radius-unit').on('change', function() {
        const val = $('#style-border-radius').val();
        if (val !== '') applyBorderRadius(val);
    });

    function applyBorderRadius(val) {
        const unit = $('#style-radius-unit').val() || 'px';
        $('#style-radius-tl, #style-radius-tr, #style-radius-br, #style-radius-bl').val(val);
        sendStyleChange('border-radius', val !== '' ? val + unit : '');
    }

    $('.side-input[id^="style-radius-"]').on('input change', function() {
        const val = $(this).val();
        const unit = $('#style-radius-unit').val() || 'px';
        if (radiusLinked) {
            $('#style-radius-tl, #style-radius-tr, #style-radius-br, #style-radius-bl').val(val);
            $('#style-border-radius').val(val);
            $('#style-border-radius-slider').val(val || 0);
            sendStyleChange('border-radius', val !== '' ? val + unit : '');
        } else {
            const sideMap = {
                'style-radius-tl': 'border-top-left-radius',
                'style-radius-tr': 'border-top-right-radius',
                'style-radius-br': 'border-bottom-right-radius',
                'style-radius-bl': 'border-bottom-left-radius'
            };
            const prop = sideMap[$(this).attr('id')];
            if (prop) {
                sendStyleChange(prop, val !== '' ? val + unit : '');
            }
        }
    });

    // 8. Border Width & Border Style Handlers
    $('#style-border-width').on('input change', function() {
        const val = $(this).val();
        if (val !== '' && parseInt(val) > 0) {
            if ($('#style-border-style').val() === 'none') {
                $('#style-border-style').val('solid');
                sendStyleChange('border-style', 'solid');
            }
            if (!$('#style-border-color').val()) {
                $('#style-border-color').val('#f97316');
                $('#style-border-color-picker').val('#f97316');
                sendStyleChange('border-color', '#f97316');
            }
        }
        sendStyleChange('border-width', val !== '' ? val + 'px' : '');
    });
    // v7.0.0: per-side border widths (Kadence parity).
    let borderWidthLinked = false;
    $('#toggle-border-width-link').on('click', function() {
        borderWidthLinked = !borderWidthLinked;
        $(this).toggleClass('active', borderWidthLinked);
    });
    function ensureBorderVisibleForWidth() {
        if ($('#style-border-style').val() === 'none') {
            $('#style-border-style').val('solid');
            sendStyleChange('border-style', 'solid');
        }
        if (!$('#style-border-color').val()) {
            $('#style-border-color').val('#f97316');
            $('#style-border-color-picker').val('#f97316');
            sendStyleChange('border-color', '#f97316');
        }
    }
    $('.side-input[id^="style-border-width-"]').on('input change', function() {
        const val = $(this).val();
        if (val !== '' && parseInt(val) > 0) ensureBorderVisibleForWidth();
        if (borderWidthLinked) {
            $('#style-border-width-top, #style-border-width-right, #style-border-width-bottom, #style-border-width-left').val(val);
            sendStyleChange('border-width', val !== '' ? val + 'px' : '');
        } else {
            const side = $(this).attr('id').replace('style-border-width-', '');
            sendStyleChange('border-' + side + '-width', val !== '' ? val + 'px' : '');
        }
    });
    // v7.0.0: box shadow builder.
    function composeBoxShadow() {
        const x = $('#style-shadow-x').val() || '0';
        const y = $('#style-shadow-y').val() || '0';
        const blur = $('#style-shadow-blur').val() || '0';
        const spread = $('#style-shadow-spread').val() || '0';
        const color = $('#style-shadow-color').val() || 'rgba(0,0,0,0.15)';
        return x + 'px ' + y + 'px ' + blur + 'px ' + spread + 'px ' + color;
    }
    function applyBoxShadowFromCustom() {
        sendStyleChange('box-shadow', composeBoxShadow());
    }
    $('#style-box-shadow-preset').on('change', function() {
        const val = $(this).val();
        if (val === 'custom') {
            $('#box-shadow-custom-rows').show();
            applyBoxShadowFromCustom();
        } else {
            $('#box-shadow-custom-rows').hide();
            sendStyleChange('box-shadow', val || 'none');
        }
    });
    $('#style-shadow-x, #style-shadow-y, #style-shadow-blur, #style-shadow-spread').on('input change', applyBoxShadowFromCustom);
    function bindShadowColorPicker() {
        $('#style-shadow-color-picker').on('input', function() {
            $('#style-shadow-color').val($(this).val());
            applyBoxShadowFromCustom();
        });
        $('#style-shadow-color').on('input', function() {
            const val = $(this).val();
            if (val.startsWith('#')) $('#style-shadow-color-picker').val(val);
            applyBoxShadowFromCustom();
        });
    }
    bindShadowColorPicker();

    // v7.0.0: Row Layout panel - column presets, gap, alignment, sizing.
    function sendRowLayout(prop, value) {
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-row-layout',
                prop: prop,
                value: value
            }, window.location.origin);
        }
    }
    $('.col-preset').on('click', function() {
        $('.col-preset').removeClass('active');
        $(this).addClass('active');
        sendRowLayout('columns', $(this).data('cols'));
    });
    $('#style-row-gap, #style-row-gap-slider').on('input', function() {
        const val = $(this).val();
        $('#style-row-gap').val(val);
        $('#style-row-gap-slider').val(val || 0);
        sendRowLayout('gap', val !== '' ? val + 'px' : '');
    });
    $('#style-row-valign').on('change', function() {
        sendRowLayout('valign', $(this).val());
    });
    $('#style-row-maxwidth').on('input change', function() {
        sendRowLayout('max-width', $(this).val().trim());
    });
    $('#style-row-minheight').on('input change', function() {
        sendRowLayout('min-height', $(this).val().trim());
    });
    $('#style-border-style').on('change', function() {
        const styleVal = $(this).val();
        if (styleVal !== 'none') {
            const currentWidth = $('#style-border-width').val();
            if (!currentWidth || parseInt(currentWidth) <= 0) {
                $('#style-border-width').val(2);
                sendStyleChange('border-width', '2px');
            }
            if (!$('#style-border-color').val()) {
                $('#style-border-color').val('#f97316');
                $('#style-border-color-picker').val('#f97316');
                sendStyleChange('border-color', '#f97316');
            }
        }
        sendStyleChange('border-style', styleVal);
    });

    // 9. Icon Badge Styling Handlers
    $('#style-icon-size').on('input change', function() {
        const val = $(this).val();
        sendStyleChange('icon-size', val ? val + 'px' : '');
    });
    $('#style-icon-padding').on('input change', function() {
        const val = $(this).val();
        sendStyleChange('icon-padding', val ? val + 'px' : '');
    });
    $('#style-icon-radius').on('input change', function() {
        const val = $(this).val();
        sendStyleChange('icon-radius', val || '');
    });

    // 9a. Content Controls - edit the element's actual text, heading level
    // and link straight from the panel, without needing canvas double-click.
    let contentTextTimer = null;
    $('#content-text').on('input', function() {
        const val = $(this).val();
        // Debounced so we aren't rewriting the DOM on every keystroke.
        clearTimeout(contentTextTimer);
        contentTextTimer = setTimeout(function() {
            sendToFrame({ type: 'ai-editor-text-change', text: val });
        }, 250);
    });

    $('#content-heading-level').on('change', function() {
        sendToFrame({ type: 'ai-editor-heading-level', level: $(this).val() });
    });

    // 9a-2. Code editor for the selected section / widget.
    // Tracks which element the code box is currently showing.
    let codeEditorTargetId = '';

    function showCodeStatus(message, ok) {
        const $status = $('#code-status');
        $status.stop(true, true)
            .css('color', ok ? '#059669' : '#dc2626')
            .text(message)
            .show();
        if (ok) setTimeout(() => $status.fadeOut(300), 2200);
    }

    function requestElementCode() {
        if (!selectedElementInfo) {
            showCodeStatus('Select an element on the page first.', false);
            return;
        }
        sendToFrame({ type: 'ai-editor-request-code' });
    }

    $('#code-load-btn').on('click', requestElementCode);

    $('#code-apply-btn').on('click', function() {
        const html = $('#element-code').val();
        if (!html || !html.trim()) {
            showCodeStatus('Nothing to apply - the code box is empty.', false);
            return;
        }
        sendToFrame({
            type: 'ai-editor-apply-code',
            html: html,
            // Sent so the canvas can still find the element if the
            // selection was lost while editing in the panel.
            aisId: codeEditorTargetId || (selectedElementInfo ? selectedElementInfo.aisId : '')
        });
    });

    // Tab should indent inside the code box, not jump to the next control.
    $('#element-code').on('keydown', function(e) {
        if (e.key !== 'Tab') return;
        e.preventDefault();
        const el = this;
        const start = el.selectionStart;
        const end = el.selectionEnd;
        el.value = el.value.substring(0, start) + '  ' + el.value.substring(end);
        el.selectionStart = el.selectionEnd = start + 2;
    });

    $('#code-copy-btn').on('click', function() {
        const $area = $('#element-code');
        if (!$area.val()) {
            showCodeStatus('Load the code first, then copy it.', false);
            return;
        }
        const done = () => showCodeStatus('Code copied to clipboard.', true);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText($area.val()).then(done, function() {
                $area[0].select();
                document.execCommand('copy');
                done();
            });
        } else {
            $area[0].select();
            document.execCommand('copy');
            done();
        }
    });

    // 9a-2b. Slider / gallery image manager.
    let currentCollection = null;

    function renderCollection(collection) {
        currentCollection = collection;
        const $list = $('#collection-list');
        $list.empty();

        if (!collection || !collection.items || collection.items.length === 0) {
            $('#collection-group').hide();
            return;
        }

        $('#collection-group').show();

        collection.items.forEach(function(item) {
            const $row = $(`
                <div class="collection-row" data-index="${item.index}">
                    <div class="collection-thumb"><img src="${escapeHtml(item.src)}" alt="" /></div>
                    <div class="collection-fields">
                        <input type="text" class="style-control collection-alt" value="${escapeHtml(item.alt)}" placeholder="Alt text" />
                        <div class="collection-actions">
                            <button type="button" class="collection-btn act-up" title="Move up">&#9650;</button>
                            <button type="button" class="collection-btn act-down" title="Move down">&#9660;</button>
                            <button type="button" class="collection-btn act-replace" title="Replace image">&#8635;</button>
                            <button type="button" class="collection-btn act-remove danger" title="Remove">&times;</button>
                        </div>
                    </div>
                </div>
            `);
            $list.append($row);
        });
    }

    function collectionIndexOf($el) {
        return parseInt($el.closest('.collection-row').data('index'), 10);
    }

    $('#collection-list').on('click', '.act-up', function() {
        sendToFrame({ type: 'ai-editor-collection-move', index: collectionIndexOf($(this)), dir: 'up' });
    });

    $('#collection-list').on('click', '.act-down', function() {
        sendToFrame({ type: 'ai-editor-collection-move', index: collectionIndexOf($(this)), dir: 'down' });
    });

    $('#collection-list').on('click', '.act-remove', function() {
        if (currentCollection && currentCollection.items.length <= 1) {
            showPanelStatus($('#collection-status'), 'A slider needs at least one image.', false);
            return;
        }
        sendToFrame({ type: 'ai-editor-collection-remove', index: collectionIndexOf($(this)) });
    });

    $('#collection-list').on('change', '.collection-alt', function() {
        sendToFrame({
            type: 'ai-editor-collection-alt',
            index: collectionIndexOf($(this)),
            alt: $(this).val()
        });
    });

    $('#collection-list').on('click', '.act-replace', function() {
        const index = collectionIndexOf($(this));
        pickMedia(function(attachment) {
            sendToFrame(Object.assign({ type: 'ai-editor-collection-replace', index: index }, toPic(attachment)));
        });
    });

    $('#collection-add-btn').on('click', function() {
        pickMedia(function(attachment) {
            sendToFrame(Object.assign({ type: 'ai-editor-collection-add' }, toPic(attachment)));
        });
    });

    // ------------------------------------------------------------------
    // v15.5.0: "Pictures" and items of the section around the selection.
    // ------------------------------------------------------------------
    let sectionContent = null;
    const PIC_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"></rect><circle cx="9" cy="10" r="1.6"></circle><path d="M21 16l-5-5L6 20"></path></svg>';

    function sectionOp(op, extra) {
        if (!sectionContent) return;
        sendToFrame(Object.assign({ type: 'ai-editor-section-op', root: sectionContent.id, op: op }, extra || {}));
    }

    function pickMany(onPick) {
        if (typeof wp === 'undefined' || !wp.media) { smUI.toast('The Media Library did not load. Reload this tab and try again.', { error: true }); return; }
        const frame = wp.media({ title: 'Choose one or more pictures', button: { text: 'Add pictures' }, multiple: 'add', library: { type: 'image' } });
        frame.on('select', function() { onPick(frame.state().get('selection').toJSON().map(toPic)); });
        frame.open();
    }

    function thumb(src, label) {
        return '<button type="button" class="sc-thumb" data-act="show" title="Show on the page" aria-label="Show on the page: ' + escapeHtml(label) + '">'
            + (src ? '<img src="' + escapeHtml(src) + '" alt="" loading="lazy">' : PIC_ICON) + '</button>';
    }

    function renderSectionContent(content) {
        // Typing in a description must not be interrupted by a refresh of the same list.
        const typing = document.activeElement && $(document.activeElement).hasClass('sc-alt') && sectionContent && content && content.id === sectionContent.id;
        sectionContent = content;
        const $pics = $('#section-pictures-group'), $items = $('#section-items-group');
        const own = !!(content && content.section);
        if (own) $('#collection-group').hide();
        const hasGallery = !own && $('#collection-group').is(':visible');
        const showPics = !!content && !hasGallery && (content.pictures.length > 0 || content.canAdd);
        $pics.toggle(showPics);
        $items.toggle(!!(content && content.items));
        if (!content || typing) return;

        if (showPics) {
            $('#section-pictures-count').text(content.total ? '(' + content.total + ')' : '');
            $('#section-pictures-list').html(content.pictures.map(function(p) {
                const add = !p.filled || p.sample;
                return '<div class="sc-row' + (p.id === content.current ? ' is-current' : '') + '" data-id="' + escapeHtml(p.id) + '">' + thumb(p.filled ? p.src : '', p.label)
                    + '<div class="sc-body"><div class="sc-name" title="' + escapeHtml(p.label) + '">' + escapeHtml(p.label) + '</div>'
                    + (p.filled && !p.sample ? '<input type="text" class="style-control sc-alt" value="' + escapeHtml(p.alt) + '" placeholder="Describe the picture" aria-label="Description of the picture">' : '')
                    + '<div class="sc-actions"><button type="button" class="collection-btn" data-act="picture">' + (add ? 'Add picture' : 'Replace') + '</button>'
                    + (p.filled && !p.sample ? '<button type="button" class="collection-btn danger" data-act="picture-remove">Remove</button>' : '') + '</div></div></div>';
            }).join('') || '<p class="style-hint">No pictures here yet.</p>');
            $('#section-picture-add').toggle(content.canAdd);
        }
        if (content.items) {
            const it = content.items, word = it.word.toLowerCase();
            $('#section-items-title').text(it.word + ' list (' + it.count + ')');
            $('#section-items-list').html(it.rows.map(function(r, i) {
                return '<div class="sc-row' + (i === content.currentItem ? ' is-current' : '') + '" data-id="' + escapeHtml(r.id) + '"' + (it.count > 1 ? ' draggable="true"' : '') + '>'
                    + (it.count > 1 ? '<span role="button" tabindex="0" class="sc-grip" title="Drag to change the order, or press the up and down arrow keys" aria-label="Move ' + escapeHtml(r.text) + ', ' + (i + 1) + ' of ' + it.count + '. Use the up and down arrow keys."><svg viewBox="0 0 10 16" width="10" height="16" aria-hidden="true"><g fill="currentColor"><circle cx="2" cy="3" r="1.4"/><circle cx="8" cy="3" r="1.4"/><circle cx="2" cy="8" r="1.4"/><circle cx="8" cy="8" r="1.4"/><circle cx="2" cy="13" r="1.4"/><circle cx="8" cy="13" r="1.4"/></g></svg></span>' : '')
                    + '<button type="button" class="sc-label" data-act="show" title="Show on the page">' + (i + 1) + '. ' + escapeHtml(r.text) + '</button>'
                    + '<div class="sc-actions">'
                    + (r.addPic ? '<button type="button" class="collection-btn" data-act="item-picture" title="Add a picture" aria-label="Add a picture">' + PIC_ICON.replace(/18/, '14').replace(/18/, '14') + '</button>' : '')
                    + '<button type="button" class="collection-btn" data-act="up" title="Move earlier" aria-label="Move earlier"' + (r.up ? '' : ' disabled') + '>&#9650;</button>'
                    + '<button type="button" class="collection-btn" data-act="down" title="Move later" aria-label="Move later"' + (r.down ? '' : ' disabled') + '>&#9660;</button>'
                    + '<button type="button" class="collection-btn" data-act="item-copy" title="Copy" aria-label="Copy">&#10697;</button>'
                    + '<button type="button" class="collection-btn danger" data-act="item-remove" title="Remove" aria-label="Remove"' + (it.count < 2 ? ' disabled' : '') + '>&times;</button>'
                    + '</div></div>';
            }).join(''));
            $('#section-item-add').text('+ Add ' + word).prop('disabled', it.count >= it.max);
            $('#section-items-pictures').toggle(it.gallery);
        }
    }

    $('#section-pictures-list, #section-items-list').on('click', '[data-act]', function() {
        const id = $(this).closest('.sc-row').data('id'), act = $(this).data('act');
        if (act === 'show') sectionOp('select', { id: id });
        else if (act === 'up' || act === 'down') sectionOp('item-move', { id: id, dir: act });
        else if (act === 'picture' || act === 'item-picture') {
            const root = sectionContent && sectionContent.id;
            openMedia({ title: 'Choose a picture', button: 'Use this picture', type: 'image', onPick: function(att) {
                sendToFrame({ type: 'ai-editor-section-op', root: root, op: act, id: id, pics: [toPic(att)] });
            } });
        } else sectionOp(act, { id: id });
    });
    $('#section-pictures-list').on('input', '.sc-alt', function() {
        sectionOp('alt', { id: $(this).closest('.sc-row').data('id'), alt: $(this).val() });
    });
    $('#section-picture-add').on('click', function() {
        const root = sectionContent && sectionContent.id;
        openMedia({ title: 'Choose a picture', button: 'Add picture', type: 'image', onPick: function(att) {
            sendToFrame({ type: 'ai-editor-section-op', root: root, op: 'picture-add', pics: [toPic(att)] });
        } });
    });
    $('#section-item-add').on('click', function() { sectionOp('item-add'); });
    $('#section-items-pictures').on('click', function() {
        const root = sectionContent && sectionContent.id;
        pickMany(function(pics) { sendToFrame({ type: 'ai-editor-section-op', root: root, op: 'items-from-pictures', pics: pics }); });
    });

    /**
     * Opens the WordPress media picker and hands the chosen attachment back.
     */
    function pickMedia(onPick) {
        if (typeof wp === 'undefined' || !wp.media) {
            smUI.toast('The Media Library did not load. Reload this tab and try again.', { error: true });
            return;
        }
        const frame = wp.media({
            title: 'Select an image',
            button: { text: 'Use this image' },
            multiple: false,
            library: { type: 'image' }
        });
        frame.on('select', function() {
            onPick(frame.state().get('selection').first().toJSON());
        });
        frame.open();
    }

    // 9a-3. Preview mode toggle.
    let previewModeOn = false;
    $('#preview-mode-btn').on('click', function() {
        previewModeOn = !previewModeOn;
        $(this).toggleClass('active', previewModeOn);
        $('#preview-mode-btn span').text(previewModeOn ? 'Editing Off' : 'Test Mode');
        sendToFrame({ type: 'ai-editor-preview-mode', enabled: previewModeOn });
    });

    // 9a-4. Insert a section from pasted code.
    function showPanelStatus($el, message, ok) {
        $el.stop(true, true).css('color', ok ? '#059669' : '#dc2626').text(message).show();
        if (ok) setTimeout(() => $el.fadeOut(300), 2600);
    }

    $('#insert-code-btn').on('click', function() {
        const html = $('#insert-code-html').val();
        if (!html || !html.trim()) {
            showPanelStatus($('#insert-code-status'), 'Paste some HTML first.', false);
            return;
        }
        sendToFrame({
            type: 'ai-editor-insert-code',
            html: html,
            position: $('#insert-code-position').val()
        });
    });

    // 9a-5. Whole-page code.
    $('#page-code-load-btn').on('click', function() {
        sendToFrame({ type: 'ai-editor-request-page-code' });
    });

    $('#page-code-copy-btn').on('click', function() {
        const $area = $('#page-code-html');
        if (!$area.val()) {
            showPanelStatus($('#page-code-status'), 'Load the page code first.', false);
            return;
        }
        const done = () => showPanelStatus($('#page-code-status'), 'Page code copied.', true);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText($area.val()).then(done, function() {
                $area[0].select();
                document.execCommand('copy');
                done();
            });
        } else {
            $area[0].select();
            document.execCommand('copy');
            done();
        }
    });

    $('#page-code-apply-btn').on('click', function() {
        const html = $('#page-code-html').val();
        if (!html || !html.trim()) {
            showPanelStatus($('#page-code-status'), 'The page code box is empty.', false);
            return;
        }
        smUI.confirm({ title: 'Replace the whole page?', text: 'Everything on this page is replaced by your code. You can undo it with Ctrl+Z.', yes: 'Replace page', danger: true })
            .then(ok => { if (ok) sendToFrame({ type: 'ai-editor-replace-page-code', html: html }); });
    });

    // Tab indents inside both code boxes.
    $('#insert-code-html, #page-code-html').on('keydown', function(e) {
        if (e.key !== 'Tab') return;
        e.preventDefault();
        const el = this;
        const start = el.selectionStart;
        const end = el.selectionEnd;
        el.value = el.value.substring(0, start) + '  ' + el.value.substring(end);
        el.selectionStart = el.selectionEnd = start + 2;
    });

    let customHtmlTimer = null;
    $('#content-custom-html').on('input', function() {
        const val = $(this).val();
        clearTimeout(customHtmlTimer);
        customHtmlTimer = setTimeout(function() {
            sendToFrame({ type: 'ai-editor-custom-html-change', html: val });
        }, 400);
    });

    // All three values travel together. The canvas wraps the element's
    // contents in an <a> when there is not one yet and unwraps it when the
    // URL is cleared, so the same control adds, edits and removes a link.
    let linkTimer = null;
    function pushLink(immediate) {
        clearTimeout(linkTimer);
        const send = function() {
            sendToFrame({
                type: 'ai-editor-set-link',
                href: $('#content-link-url').val(),
                newTab: $('#content-link-newtab').is(':checked'),
                noFollow: $('#content-link-nofollow').is(':checked')
            });
        };
        if (immediate) { send(); } else { linkTimer = setTimeout(send, 400); }
    }

    $('#content-link-url').on('input', function() { pushLink(false); });
    $('#content-link-url').on('change', function() { pushLink(true); });
    $('#content-link-newtab, #content-link-nofollow').on('change', function() { pushLink(true); });
    // v7.0.3: explicit toggle handling. Some browsers/themes swallow clicks
    // on the styled label; toggling the checkbox directly is reliable.
    $('#content-link-target-row .toggle-control, #content-link-nofollow-row .toggle-control').on('click', function(e) {
        const $cb = $(this).find('input[type="checkbox"]');
        if (e.target !== $cb[0]) {
            e.preventDefault();
            $cb.prop('checked', !$cb.prop('checked')).trigger('change');
        }
    });

    // 9b. Layout Controls (Feature 4 - Responsive Controls / Style Panel)
    $('#style-display').on('change', function() {
        const val = $(this).val();
        sendStyleChange('display', val);
        const isFlexOrGrid = (val === 'flex' || val === 'grid');
        $('#style-flex-gap-row, #style-flex-direction-row, #style-justify-content-row, #style-align-items-row').toggle(isFlexOrGrid);
    });
    $('#style-width').on('input change', function() { sendStyleChange('width', $(this).val()); });
    $('#style-height').on('input change', function() { sendStyleChange('height', $(this).val()); });
    $('#style-max-width').on('input change', function() { sendStyleChange('max-width', $(this).val()); });
    $('#style-min-height').on('input change', function() { sendStyleChange('min-height', $(this).val()); });
    $('#style-gap').on('input change', function() {
        const val = $(this).val();
        sendStyleChange('gap', val !== '' ? val + 'px' : '');
    });
    $('#style-flex-direction').on('change', function() { sendStyleChange('flex-direction', $(this).val()); });
    $('#style-justify-content').on('change', function() { sendStyleChange('justify-content', $(this).val()); });
    $('#style-align-items').on('change', function() { sendStyleChange('align-items', $(this).val()); });

    // 10. General Typography & Image Style Controls
    function currentFontSizeValue() {
        const val = $('#style-font-size').val();
        if (val === '' || val === null) return '';
        const unit = $('#style-font-size-unit').val() || 'px';
        return val + unit;
    }
    $('#style-font-size').on('input change', function() {
        sendStyleChange('font-size', currentFontSizeValue());
    });
    $('#style-font-size-unit').on('change', function() {
        sendStyleChange('font-size', currentFontSizeValue());
    });
    // v7.0.0: full typography controls (Kadence parity).
    $('#style-font-family').on('change', function() {
        sendStyleChange('font-family', $(this).val());
    });
    $('#style-font-weight').on('change', function() {
        sendStyleChange('font-weight', $(this).val());
    });
    $('#style-line-height').on('input change', function() {
        const val = $(this).val();
        sendStyleChange('line-height', val !== '' ? val : '');
    });
    $('#style-letter-spacing').on('input change', function() {
        const val = $(this).val();
        sendStyleChange('letter-spacing', val !== '' ? val + 'px' : '');
    });
    $('#style-text-transform').on('change', function() {
        sendStyleChange('text-transform', $(this).val());
    });
    $('#style-font-style').on('change', function() {
        sendStyleChange('font-style', $(this).val());
    });
    $('.align-btn').on('click', function() {
        const align = $(this).data('align');
        $('.align-btn').removeClass('active');
        $(this).addClass('active');
        sendStyleChange('text-align', align);
    });

    // Image Controls Handlers
    $('#sidebar-replace-image-btn').on('click', function() {
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-request-image-swap'
            }, window.location.origin);
        }
    });

    // Direct URL entry - works even if the media modal is unavailable.
    let imageUrlTimer = null;
    $('#style-image-url').on('input change', function() {
        const val = $(this).val().trim();
        clearTimeout(imageUrlTimer);
        imageUrlTimer = setTimeout(function() {
            if (!val) return;
            if ($iframe[0].contentWindow) {
                $iframe[0].contentWindow.postMessage({
                    type: 'ai-editor-image-swapped',
                    url: val
                }, window.location.origin);
            }
            $('#sidebar-image-preview').attr('src', val);
        }, 400);
    });

    $('#style-image-alt').on('input change', function() {
        const val = $(this).val();
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-image-alt-change',
                alt: val
            }, window.location.origin);
        }
    });

    $('#style-object-fit').on('change', function() {
        const fitVal = $(this).val();
        smPicture('fit', fitVal);
    });

    function sendStyleChange(property, value) {
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-style-change',
                property: property,
                value: value,
                device: currentDevice,
                hover: hoverMode
            }, window.location.origin);
        }
    }

    // v7.0.0: Normal / Hover state toggle for the Style tab.
    let hoverMode = false;
    $('#hover-state-segmented button').on('click', function() {
        hoverMode = $(this).data('hover') === 1;
        $('#hover-state-segmented button').removeClass('active');
        $(this).addClass('active');
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-hover-change',
                hover: hoverMode
            }, window.location.origin);
        }
    });

    // 11. Searchable Icon Library Data
    const ICON_LIBRARY = [
        { name: 'star', tags: 'star favorite rating bookmark', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>' },
        { name: 'heart', tags: 'heart love favorite like', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>' },
        { name: 'user', tags: 'user profile person account avatar', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>' },
        { name: 'search', tags: 'search find magnifying glass', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>' },
        { name: 'check', tags: 'check tick success correct done', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>' },
        { name: 'check-circle', tags: 'check circle success done badge', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>' },
        { name: 'settings', tags: 'settings gear cog options tool', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>' },
        { name: 'mail', tags: 'mail email message envelope letter', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>' },
        { name: 'phone', tags: 'phone call contact mobile handset', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>' },
        { name: 'globe', tags: 'globe world internet web earth', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>' },
        { name: 'zap', tags: 'zap lightning power flash quick fast', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>' },
        { name: 'shield', tags: 'shield security protect guard safe', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>' },
        { name: 'lock', tags: 'lock security privacy key safe', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>' },
        { name: 'bell', tags: 'bell notification alert alarm notice', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>' },
        { name: 'home', tags: 'home house main landing building', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>' },
        { name: 'shopping-cart', tags: 'shopping cart store buy ecommerce basket', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>' },
        { name: 'arrow-right', tags: 'arrow right forward next link', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>' },
        { name: 'camera', tags: 'camera photo image picture media', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>' },
        { name: 'sparkles', tags: 'sparkles magic ai star new premium', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l2.5 6.5L21 11l-6.5 2.5L12 20l-2.5-6.5L3 11l6.5-2.5z"></path></svg>' },
        { name: 'award', tags: 'award trophy badge certificate medal', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>' },
        { name: 'info', tags: 'info help details about question', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>' },
        { name: 'calendar', tags: 'calendar date schedule event time', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>' },
        { name: 'clock', tags: 'clock time watch hour timer', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>' },
        { name: 'map-pin', tags: 'map pin location address marker place', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>' },
        { name: 'thumbs-up', tags: 'thumbs up like agree approve good', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"></path></svg>' },
        { name: 'download', tags: 'download save export receive file', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>' },
        { name: 'share', tags: 'share forward send social link', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>' },
        { name: 'send', tags: 'send paper airplane message submit', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>' },
        { name: 'file-text', tags: 'file text document page article note', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>' },
        { name: 'target', tags: 'target goal focus bullseye aim', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><circle cx="12" cy="12" r="6"></circle><circle cx="12" cy="12" r="2"></circle></svg>' },
        { name: 'briefcase', tags: 'briefcase work job portfolio business', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>' },
        { name: 'code', tags: 'code dev html script programming', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>' },
        { name: 'coffee', tags: 'coffee cup drink break cafe', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8h1a4 4 0 0 1 0 8h-1"></path><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"></path><line x1="6" y1="1" x2="6" y2="4"></line><line x1="10" y1="1" x2="10" y2="4"></line><line x1="14" y1="1" x2="14" y2="4"></line></svg>' },
        { name: 'compass', tags: 'compass direction navigate map location', svg: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>' }
    ];

    let pendingIconTarget = null;

    function renderIconLibrary(filterText = '') {
        const $grid = $('#ai-icon-library-grid');
        $grid.empty();
        const query = filterText.toLowerCase().trim();

        const filtered = ICON_LIBRARY.filter(ic => {
            if (!query) return true;
            return ic.name.includes(query) || ic.tags.includes(query);
        });

        if (filtered.length === 0) {
            $grid.html('<div style="grid-column: span 6; text-align: center; color: #64748b; padding: 20px 0; font-size: 13px;">No icons found.</div>');
            return;
        }

        filtered.forEach(ic => {
            const $item = $(`<div class="ai-icon-item" data-name="${ic.name}" title="${ic.name}">${ic.svg}</div>`);
            $item.on('click', function() {
                selectIconFromPicker(ic.svg);
            });
            $grid.append($item);
        });
    }

    function openIconPicker(mode = 'change') {
        pendingIconTarget = mode;
        renderIconLibrary($('#ai-icon-search').val());
        $('#ai-icon-picker-modal').fadeIn(200);
        $('#ai-icon-search').focus();
    }

    function closeIconPicker() {
        $('#ai-icon-picker-modal').fadeOut(150);
        pendingIconTarget = null;
    }

    function selectIconFromPicker(svgMarkup) {
        const mode = pendingIconTarget || 'change';
        closeIconPicker();

        if ($iframe[0].contentWindow) {
            if (mode === 'insert') {
                $iframe[0].contentWindow.postMessage({
                    type: 'ai-editor-add-element',
                    elementType: 'icon',
                    svgMarkup: svgMarkup
                }, window.location.origin);
            } else {
                $iframe[0].contentWindow.postMessage({
                    type: 'ai-editor-icon-swapped',
                    svgMarkup: svgMarkup
                }, window.location.origin);
            }
        }
    }

    $('#open-icon-picker-btn').on('click', function() {
        openIconPicker('change');
    });

    $('#ai-icon-picker-close, #ai-icon-picker-modal').on('click', function(e) {
        if (e.target === this || $(e.target).hasClass('ai-modal-close')) {
            closeIconPicker();
        }
    });

    $('#ai-icon-search').on('input', function() {
        renderIconLibrary($(this).val());
    });

    // 12. Add Elements panel - rendered from the shared element registry
    // (assets/js/editor-elements-registry.js) so a new registry entry is
    // all that is needed to make a future element available here.
    function pref(k,fallback){try{return JSON.parse(localStorage.getItem('smx-'+k))||fallback}catch{return fallback}}
    function storePref(k,v){try{localStorage.setItem('smx-'+k,JSON.stringify(v))}catch{}}
    var hiddenGroups=new Set([].concat(pref('hidden',[]))),usage=pref('usage',{});
    function renderAddElementsPanel(filterText) {
        const $panel = $('#add-elements-panel');
        $panel.empty();

        if (typeof AIS_ELEMENT_CATEGORIES === 'undefined' || typeof AIS_ELEMENT_REGISTRY === 'undefined') {
            // The registry script failed to load - say so, rather than
            // leaving a silently empty panel with no explanation.
            $panel.html('<div class="no-selection-placeholder">Element library could not be loaded. Try reinstalling the plugin, or clear any caching / JS-optimization plugin.</div>');
            return;
        }

        const query = (filterText || '').toLowerCase().trim();

        const chosen=$('#sm-filter .on').attr('data-cat')||'all';
        const popular=AIS_ELEMENT_REGISTRY.filter(e=>usage[e.type]&&!hiddenGroups.has(e.category)).sort((a,b)=>usage[b.type]-usage[a.type]).slice(0,4);
        if(!query&&chosen==='all'&&popular.length){
            const quick=$('<div class="smx-recent">').appendTo($panel);
            popular.forEach(e=>$('<button type="button">').text(e.label).attr('title','Frequently used').on('click',()=>$panel.find('.element-item').filter((_,n)=>n.dataset.type===e.type).first().trigger('click')).appendTo(quick));
        }
        AIS_ELEMENT_CATEGORIES.forEach(function(cat) {
            if(hiddenGroups.has(cat.id))return;
            if(!query && chosen!=='all' && chosen!==cat.id)return;
            const items = AIS_ELEMENT_REGISTRY.filter(function(entry) {
                if (entry.category !== cat.id) return false;
                if (!query) return true;
                return entry.label.toLowerCase().indexOf(query) !== -1 || entry.type.toLowerCase().indexOf(query) !== -1;
            });

            if (items.length === 0) return;

            $panel.append($('<div class="panel-section-title"></div>').text(cat.label));

            const $grid = $('<div class="element-grid" style="margin-bottom: 20px;"></div>');
            items.forEach(function(entry) {
                const $item = $(`
                    <div class="element-item" tabindex="0" role="button" data-type="${entry.type}" draggable="true" title="${escapeHtml(entry.label)}">
                        ${entry.icon}
                        <span>${escapeHtml(entry.label)}</span>
                    </div>
                `);
                $grid.append($item);
            });
            $grid.attr('data-category',cat.id);
            $panel.append($grid);
        });

        if ($panel.children().length === 0) {
            $panel.html('<div class="no-selection-placeholder">No elements match your search.</div>');
        }
    }

    let pendingFilter;
    $('#add-elements-search').on('input', function() {
        cancelAnimationFrame(pendingFilter);
        pendingFilter = requestAnimationFrame(() => renderAddElementsPanel(this.value));
    }).on('keydown', function(e) {
        if(e.isComposing || !['Enter','Escape'].includes(e.key)) return;
        e.preventDefault();
        cancelAnimationFrame(pendingFilter);
        if(e.key==='Escape') this.value='';
        renderAddElementsPanel(this.value);
        if(e.key==='Enter' && this.value.trim()) $('#add-elements-panel .element-item').first().trigger('click');
    });
    $('#add-elements-panel').on('keydown','.element-item',function(e) {
        if(!e.repeat && (e.key==='Enter'||e.key===' ')){e.preventDefault();$(this).trigger('click');}
    });

    // Guards against a double-click on a widget inserting it twice.
    let lastAddAt = 0, lastAddType = '';

    $('#add-elements-panel').on('click', '.element-item', function() {
        const now = Date.now();
        if (now - lastAddAt < 400 && lastAddType===this.dataset.type) return;
        lastAddType=this.dataset.type;
        usage[lastAddType]=(Number(usage[lastAddType])||0)+1;storePref('usage',usage);
        lastAddAt = now;

        const elementType = $(this).data('type');
        if (elementType === 'icon') {
            openIconPicker('insert');
            return;
        }

        sendToFrame({ type: 'ai-editor-add-element', elementType: elementType });
    });

    // Drag a widget straight from the panel onto the canvas. The canvas
    // shows the same drop indicators as a normal move and inserts the new
    // widget exactly where it is dropped.
    $('#add-elements-panel').on('dragstart', '.element-item', function(e) {
        const elementType = $(this).data('type');
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            try {
                e.originalEvent.dataTransfer.setData('text/plain', elementType);
                e.originalEvent.dataTransfer.effectAllowed = 'copy';
            } catch (err) { /* ignore */ }
        }
        $(this).addClass('dragging');
        sendToFrame({ type: 'ai-editor-external-drag-start', elementType: elementType });
    });

    $('#add-elements-panel').on('dragend', '.element-item', function() {
        $(this).removeClass('dragging');
        sendToFrame({ type: 'ai-editor-external-drag-end' });
    });

    // 13. Save Button Click
    // v6.5.1: the button used to spin forever when the canvas never
    // answered (frame still loading, script error) or the request hung.
    // The readiness handshake plus a watchdog timer make every stall
    // visible instead of silent.
    let lastInput = 0;
    document.addEventListener('input', () => { lastInput = Date.now(); }, true);
    let iframeReady = false;
    let canvasSeen = false;

    // v15.6.0: four steps for someone who opens the editor for the first time.
    function startGuide() {
        const tab = name => document.querySelector('.sidebar-tabs [data-tab="' + name + '"]');
        const canvas = () => $frameContainer[0];
        $container.removeClass('sm-fold');
        smUI.guide([
            { title: 'Choose a section', text: 'Sections are ready-made parts of a page: a header, prices, reviews. Open this tab and press Add on one you like.', target: () => tab('tab-sections') },
            { title: 'Change the text', text: 'Click any text on the page. Type the new text on the left, or double-click to type right on the page.', target: canvas },
            { title: 'Change a picture', text: 'Click anything in a section. All its pictures are listed on the left: press Replace and choose your own.', before: () => activateTab('tab-styles'), target: () => document.querySelector('.ai-editor-sidebar') },
            { title: 'Put it live', text: 'Your work is kept as a draft while you edit. Visitors see it after you press Save.', target: () => $saveBtn[0] }
        ], () => {
            if ((aiSiteEditorData.safe_edit || {}).guide_seen) return;
            aiSiteEditorData.safe_edit.guide_seen = true;
            $.post(aiSiteEditorData.ajax_url, { action: 'smwp_edit_guide', nonce: aiSiteEditorData.nonce });
        });
    }
    let saveWatchdog = null;

    function resetSaveButton() {
        if (saveWatchdog) {
            clearTimeout(saveWatchdog);
            saveWatchdog = null;
        }
        $saveSpinner.hide();
        $btnText.text('Save');
        $saveBtn.prop('disabled', false);
        $saveStatus
            .removeClass('is-saving is-saved is-dirty')
            .addClass(hasUnsavedChanges ? 'is-dirty' : 'is-saved')
            .text(hasUnsavedChanges ? 'Unsaved' : 'Saved');
    }

    $saveBtn.on('click', function() {
        if (!iframeReady) {
            smUI.toast('The page is still loading. Try again in a moment.');
            return;
        }
        $saveBtn.prop('disabled', true);
        $saveSpinner.show();
        $btnText.text(aiSiteEditorData.saving_text);
        $saveStatus.removeClass('is-dirty is-saved').addClass('is-saving').text('Saving…');

        // If the canvas never answers ai-editor-request-save, say so
        // instead of spinning forever.
        saveWatchdog = setTimeout(function() {
            saveWatchdog = null;
            resetSaveButton();
            smUI.tell('The editor is not responding', 'Reload this browser tab. Your work up to the last draft is offered back to you when it opens.');
        }, 15000);

        // Fields pass their value on after a short pause in typing. Saving
        // within that pause used to leave out the last words.
        setTimeout(() => sendToFrame({ type: 'ai-editor-request-save' }), Math.max(0, lastInput + 500 - Date.now()));
    });

    // The canvas announces itself once. If it loaded before this script did,
    // that message is already gone and Save would stay blocked, so ask.
    $iframe.on('load', () => sendToFrame({ type: 'ai-editor-ping' }));
    setTimeout(() => sendToFrame({ type: 'ai-editor-ping' }), 0);

    // 14. Listen to postMessage from iframe
    window.addEventListener('message', function(event) {
        if (event.origin !== window.location.origin || event.source !== $iframe[0].contentWindow) return;

        const data = event.data;
        if (!data || !data.type) return;

        switch (data.type) {
            case 'smx-report':{
                const d=studioDialog('SEO preview');
                $('<small>').text(data.url||'Canonical URL missing').appendTo(d);
                $('<h3>').text(data.title||'Missing title').appendTo(d);
                $('<p>').text(data.description||'Missing meta description').appendTo(d);
                for(const line of ['H1 count · '+data.h1,'Skipped heading levels · '+data.skips,'Images without alt attribute · '+data.alt,'Empty or unresolved anchors · '+data.anchors,'Social image · '+(data.og?'Found':'Missing'),'Robots · '+(data.robots||'Default')])$('<div>').text(line).appendTo(d);
                $('<p>').text('Editor snapshot only. Verify metadata on the published URL.').appendTo(d);break;
            }
            case 'ai-editor-ready':
                // A reply to our ping must not mark later edits as saved.
                if (data.ping && iframeReady) break;
                iframeReady = true;
                // The canvas may have marked itself dirty while hydrating
                // (assigning stable IDs etc.) - that is editor bookkeeping,
                // not a user edit, so the Save button starts clean.
                setUnsaved(false);
                drafts.opened(!canvasSeen).then(ok => { if (ok && !canvasSeen && !(aiSiteEditorData.safe_edit || {}).guide_seen) startGuide(); canvasSeen = true; });
                sendToFrame({ type: 'ai-editor-mode', mode: $container.hasClass('is-pro-mode') ? 'pro' : 'simple' });
                break;
            case 'ai-editor-script-built':
                if (!document.getElementById('smwp-built-note')) {
                    const $note = $('<div id="smwp-built-note" role="alert">').css({ display: 'flex', gap: '12px', alignItems: 'center', padding: '10px 16px', background: '#fef3c7', color: '#78350f', borderBottom: '1px solid #f59e0b', font: '500 13px/1.45 system-ui, sans-serif' });
                    $('<span>').css('flex', '1').text('This page is drawn by its own JavaScript. Changes to text or images inside that area will be overwritten on the live site: change them in the site\u2019s script or data files. Sections you add here are placed after that area and are kept.').appendTo($note);
                    $('<button type="button" aria-label="Dismiss">').text('\u00d7').css({ border: 0, background: 'none', color: 'inherit', fontSize: '20px', cursor: 'pointer' }).on('click', () => $note.hide()).appendTo($note);
                    $('.ai-editor-main').before($note);
                }
                break;
            case 'ai-editor-save-shortcut':
                if (!$saveBtn.prop('disabled')) $saveBtn.trigger('click');
                break;
            case 'ai-editor-selected':
                handleElementSelected(data.element);
                break;
            case 'ai-editor-deselected':
                handleElementDeselected();
                break;
            case 'ai-editor-menu-panels':
                renderMenuPanels(data.panels || []);
                break;

            case 'ai-editor-section-content':
                renderSectionContent(data.content);
                if (window.smSectionPanel) smSectionPanel.render(data.content);
                break;

            case 'ai-editor-dirty':
                changeSeq++;
                setUnsaved(true);
                // Undo always reverts the newest change, so an older offer goes.
                smUI.hideToast('removed');
                drafts.changed();
                break;

            case 'ai-editor-open-sections':
                $container.removeClass('sm-fold');
                $('.sidebar-tabs [data-tab="tab-sections"]').trigger('click');
                break;

            case 'ai-editor-changed-styles':
                if (window.smSectionPanel) smSectionPanel.styles(data.styles);
                break;

            case 'ai-editor-screen-info':
                if (window.smScreens) smScreens.info(data.info);
                break;

            case 'ai-editor-check-result':
                if (window.smScreens) smScreens.result(data);
                break;

            case 'ai-editor-design-changed':
                if (window.smSectionPanel) smSectionPanel.designChanged(data.left);
                break;

            case 'ai-editor-removed':
                smUI.toast(data.what + ' deleted.', { tag: 'removed', action: 'Undo', onAction: () => sendToFrame({ type: 'ai-editor-undo' }) });
                break;

            case 'ai-editor-draft-data':
                drafts.received(data.seq, data.snapshot);
                break;

            case 'ai-editor-action-refused':
                // Deleting a locked element used to do nothing at all, with
                // no message, which read as the button being broken.
                if (data.reason === 'locked') {
                    smUI.toast('This is locked. Unlock it in Layers first.');
                } else if (data.reason === 'page-node') {
                    smUI.toast('The whole page cannot be moved or deleted here. Select something on it instead.');
                }
                break;

            case 'ai-editor-navigator-update':
                lastNavigatorTree = data.tree;
                renderNavigatorTree(lastNavigatorTree);
                break;
            case 'ai-editor-request-media':
                openMediaLibrary(data.elementId);
                break;
            case 'ai-editor-request-icon-picker':
                openIconPicker('change');
                break;
            case 'ai-editor-element-code':
                codeEditorTargetId = data.aisId || '';
                $('#element-code').val(data.html || '');
                showCodeStatus('Loaded code for <' + (data.tag || '').toLowerCase() + '>.', true);
                break;
            case 'ai-editor-code-result':
                showCodeStatus(data.message || '', !!data.ok);
                break;
            case 'ai-editor-collection-state':
                renderCollection(data.collection || null);
                break;
            case 'ai-editor-insert-result':
                showPanelStatus($('#insert-code-status'), data.message || '', !!data.ok);
                if (data.ok) $('#insert-code-html').val('');
                break;
            case 'ai-editor-page-code':
                $('#page-code-html').val(data.html || '');
                showPanelStatus($('#page-code-status'), 'Page code loaded.', true);
                break;
            case 'ai-editor-page-code-result':
                showPanelStatus($('#page-code-status'), data.message || '', !!data.ok);
                break;
            case 'ai-editor-open-code-editor':
                applyEditorMode('pro');
                activateTab('tab-styles');
                activateSubTab('subtab-advanced');
                $('#code-editor-group').removeClass('collapsed');
                requestElementCode();
                break;
            case 'ai-editor-focus-link-field':
                // v7.0.3: floating toolbar link button - switch to the Design
                // tab's Content sub-tab and focus the Link URL field.
                // (Was activateTab('tab-content') which matches no tab and
                // blanked the inspector.)
                // v7.0.4: show all link rows, not just the URL row.
                activateTab('tab-styles');
                activateSubTab('subtab-content');
                $('#content-link-row').css('display', '');
                $('#content-link-target-row').css('display', '');
                $('#content-link-nofollow-row').css('display', '');
                setTimeout(function() { $('#content-link-url').focus().select(); }, 100);
                break;
            case 'ai-editor-history-state':
                $('#undo-btn').prop('disabled', !data.canUndo);
                $('#redo-btn').prop('disabled', !data.canRedo);
                break;
            case 'ai-editor-save-data':
                // The canvas answered - the watchdog has done its job.
                if (saveWatchdog) {
                    clearTimeout(saveWatchdog);
                    saveWatchdog = null;
                }
                savingSeq = changeSeq;
                savePageContent(data.html, data.responsiveCss, data.parts, data.pageHead, data.usedFonts);
                break;
        }
    });

    // 15. Handlers for iframe communications
    /**
     * Shows only the controls that actually make sense for the selected
     * widget. An image has no "Text Color", a spacer has no typography, and
     * so on - showing them all for everything was confusing and misleading.
     */
    // 9a-5. Dropdown & mega menu panels.
    //
    // A mega menu is hidden until hovered, and the editor suppresses hover and
    // click so links cannot navigate away. Without this list its contents are
    // unreachable, so every panel gets a row that pins it open for editing.
    let menuPanelsState = [];

    function updateMenuBadge(count) {
        const $btn = $('#navigator-toggle-btn');
        if (!$btn.length) return;

        let $badge = $btn.find('.menu-count-badge');

        if (!count) {
            $badge.remove();
            return;
        }

        if (!$badge.length) {
            $badge = $('<span class="menu-count-badge"></span>').appendTo($btn);
            $btn.attr('title', 'Navigator - includes ' + count + ' dropdown/mega menu panel(s) you can open for editing');
        }

        $badge.text(count);
    }

    function renderMenuPanels(panels) {
        menuPanelsState = panels;

        const $section = $('#menu-panels-section');
        const $list = $('#menu-panels-list');

        // The Navigator is closed by default, so the count is surfaced on its
        // button - otherwise nobody would know a mega menu can be opened.
        updateMenuBadge(panels.length);

        if (!panels.length) {
            $section.hide();
            $list.empty();
            return;
        }

        const anyOpen = panels.some(p => p.open);
        $('#menu-open-all-btn').text(anyOpen ? 'Close all' : 'Open all').data('open', !anyOpen);

        $list.empty();

        panels.forEach(function (panel) {
            const $row = $('<div class="menu-panel-row"></div>').toggleClass('is-open', !!panel.open);

            $('<button type="button" class="menu-panel-name"></button>')
                .attr('title', 'Select this panel on the page')
                .append($('<span class="menu-panel-label"></span>').text(panel.label))
                .append($('<span class="menu-panel-count"></span>').text(panel.items + ' link' + (panel.items === 1 ? '' : 's')))
                .on('click', function () {
                    sendToFrame({ type: 'ai-editor-menu-select', id: panel.id });
                })
                .appendTo($row);

            $('<button type="button" class="menu-panel-action"></button>')
                .text(panel.open ? 'Close' : 'Open')
                .attr('title', panel.open ? 'Let it hide again' : 'Hold it open so you can edit inside it')
                .on('click', function () {
                    sendToFrame({ type: 'ai-editor-menu-open', id: panel.id, open: !panel.open });
                })
                .appendTo($row);

            $('<button type="button" class="menu-panel-action"></button>')
                .text('+ Item')
                .attr('title', 'Add another link, copied from the last one so it keeps the same styling')
                .on('click', function () {
                    sendToFrame({ type: 'ai-editor-menu-open', id: panel.id, open: true });
                    sendToFrame({ type: 'ai-editor-menu-add-item', id: panel.id });
                })
                .appendTo($row);

            $list.append($row);
        });

        $section.show();
    }

    $('#menu-open-all-btn').on('click', function () {
        const open = !!$(this).data('open');
        sendToFrame({ type: 'ai-editor-menu-open-all', open: open });
    });

    /**
     * Tell the user the selection lives inside a dropdown, and let them hold
     * it open without going back to the Navigator.
     */
    function showMenuPanelNotice(panel) {
        let $notice = $('#ais-menu-panel-notice');

        if (!panel) {
            $notice.remove();
            return;
        }

        if (!$notice.length) {
            $notice = $('<div id="ais-menu-panel-notice" class="ais-menu-panel-notice"></div>');
            $('.sidebar-content').first().prepend($notice);
        }

        $notice.empty()
            .append($('<strong></strong>').text('Inside dropdown: ' + panel.label))
            .append($('<span></span>').text(panel.open
                ? 'Held open for editing. It still opens on hover on the live page.'
                : 'This panel is hidden on the page - hold it open to edit inside it.'))
            .append(
                $('<button type="button" class="ais-menu-pin-btn"></button>')
                    .text(panel.open ? 'Let it close' : 'Hold it open')
                    .on('click', function () {
                        sendToFrame({ type: 'ai-editor-menu-open', id: panel.id, open: !panel.open });
                    })
            )
            .show();
    }

    /**
     * Warn that the selected element is part of the shared header or footer,
     * so an edit here lands on every page rather than just this one.
     */
    function showGlobalPartNotice(which) {
        let $notice = $('#ais-global-part-notice');

        if (!which) {
            $notice.remove();
            return;
        }

        if (!$notice.length) {
            $notice = $('<div id="ais-global-part-notice" class="ais-global-part-notice"></div>');
            $('.sidebar-content').first().prepend($notice);
        }

        $notice.html(
            '<strong>Global ' + (which === 'footer' ? 'footer' : 'header') + '</strong>' +
            '<span>This section is shared. Saving applies your change to every page.</span>'
        ).show();
    }

    function applyWidgetSpecificPanel(element) {
        showGlobalPartNotice(element.globalPart || '');
        showMenuPanelNotice(element.menuPanel || null);

        const content = element.content || {};
        const type = element.aisType || '';
        const isImage = !!(element.imageInfo && element.imageInfo.isImage);
        const isIcon = !!element.isIcon;
        const isCustomHtml = !!content.isCustomHtml;
        // v6.5.1: the Page node (<body>) offers styling only - no text, link,
        // heading, image, or icon controls, and no delete/duplicate.
        const isPage = !!element.isPage;
        const hasText = !!(content.text && content.text.trim().length);

        // Types that never carry their own text.
        const TEXTLESS = ['image', 'icon', 'divider', 'spacer', 'video', 'audio', 'iframe', 'gallery', 'progress-bar'];
        const isTextless = isPage || TEXTLESS.indexOf(type) !== -1 || isImage || isIcon;

        // --- Content tab ---
        // Typing over a box would flatten everything in it, so a box offers its
        // items and pictures first and no text field.
        const isBox = !!content.isBox && !isCustomHtml;
        $('#content-text-row').toggle(!isTextless && !isCustomHtml && !isBox);
        let $iconBtn = $('#content-icon-btn');
        if (!$iconBtn.length) {
            $iconBtn = $('<button type="button" id="content-icon-btn" class="code-btn is-primary sc-wide" style="margin:0 0 12px;">Change this icon</button>').insertBefore('#content-controls-group')
                .on('click', function() { openIconPicker('change'); });
        }
        $iconBtn.toggle(isIcon && !isPage);
        const $own = $('#section-head, #section-shared-hint, #section-settings-group, #section-items-group, #section-pictures-group, #section-look-group');
        if (isBox || isPage) $own.insertBefore('#content-controls-group'); else $own.insertAfter('#content-controls-group');
        $('#content-html-row').toggle(isCustomHtml && !isPage);
        $('#image-controls-group').toggle(isImage && !isPage);
        $('#icon-controls-group').toggle(isIcon && !isPage);

        // The Content group is only worth showing if it has something in it.
        // v7.0.3: canLink included so images (textless but linkable) still
        // get the Link URL row.
        const canLink = !!content.canLink || !!content.isLink;
        const contentHasAnything = ((!isTextless && !isCustomHtml) || isCustomHtml ||
            !!content.isHeading || !!content.isLink || canLink) && !isPage;
        $('#content-controls-group').toggle(contentHasAnything);

        // --- Style tab ---
        // Text colour and typography only apply where there is text.
        const showTypography = (hasText || !isTextless) && !isImage && !isIcon;
        $('#text-color-row').toggle(showTypography);
        $('#typography-group').toggle(showTypography);
        // Background still applies to images/icons (and everything else).
        $('#colors-group').toggle(true);

        // v7.0.0: Row Layout panel - sections, rows, containers, or anything
        // that actually lays out a grid.
        const ROW_TYPES = ['section', 'row-1', 'row-2', 'row-3', 'container', 'column'];
        const showRowLayout = !isPage && !isImage && !isIcon &&
            (ROW_TYPES.indexOf(type) !== -1 || !!(element.styles && element.styles.hasRowGrid));
        $('#row-layout-group').toggle(showRowLayout);

        // If the Content tab ends up empty for this widget, start the user on
        // the Style tab instead so they never land on a blank panel. This is
        // remembered for this widget only - it must not change the tab that
        // other widgets open on, since it wasn't a deliberate choice.
        if (!contentHasAnything && $('#subtab-content').hasClass('active')) {
            activateSubTab('subtab-style');
            if (element.aisId) {
                subTabMemory[element.aisId] = 'subtab-style';
                persistSubTabMemory();
            }
        }
    }

    /**
     * Draw the ancestor chain, so any container is one click away.
     */
    let lastCrumbs = [];
    function renderBreadcrumbs(ancestors, currentId) {
        const $bar = $('#ais-breadcrumbs');
        lastCrumbs = ancestors || [];

        if (!ancestors || ancestors.length === 0) {
            $bar.hide().empty();
            return;
        }

        $bar.empty();
        ancestors.forEach(function(crumb, i) {
            if (i > 0) $bar.append($('<span class="ais-crumb-sep">\u203a</span>'));

            const $btn = $('<button type="button" class="ais-crumb"></button>')
                .text(crumb.label)
                .attr('data-ais-id', crumb.aisId)
                .attr('title', crumb.label);

            if (crumb.aisId === currentId) $btn.addClass('is-current');
            $bar.append($btn);
        });

        $bar.show();
        // Keep the selected element in view when the chain is long.
        const $current = $bar.find('.is-current');
        if ($current.length) {
            $bar.scrollLeft($bar.scrollLeft() + $current.position().left - 40);
        }
    }

    $('#ais-breadcrumbs').on('click', '.ais-crumb', function() {
        const id = $(this).attr('data-ais-id');
        if (!id || $(this).hasClass('is-current')) return;
        sendToFrame({ type: 'ai-editor-select-ancestor', aisId: id });
    });

    function handleElementSelected(element) {
        const isNewSelection = !selectedElementInfo || selectedElementInfo.aisId !== element.aisId;
        selectedElementInfo = element;
        studioSelection(element);

        $('#styles-no-selection').hide();
        $('#styles-editor-form').show();

        renderBreadcrumbs(element.ancestors, element.aisId);

        // v7.0.0: populate the Motion Effects controls.
        $('#anim-entrance').val(element.animate || '');
        $('#sticky-segmented button').removeClass('active');
        $('#sticky-segmented button[data-sticky="' + (element.sticky ? '1' : '0') + '"]').addClass('active');

        // v7.0.0: populate the Shape Dividers controls.
        $('#shape-divider-top').val(element.shapeTop || '');
        $('#shape-divider-bottom').val(element.shapeBottom || '');
        if (element.shapeColor) {
            $('#shape-divider-color').val(element.shapeColor);
            $('#shape-divider-color-picker').val(element.shapeColor);
        }

        // Selecting something on the canvas should drop you straight into its
        // settings. When the selection came from *inserting* a widget we stay
        // on Add Elements, so several widgets can be added in a row.
        if (isNewSelection && element.source !== 'insert') {
            activateTab('tab-styles');
            activateSubTab(preferredSubTabFor(element.aisId));
        }

        // Never leave another element's markup sitting in the code box -
        // applying it would rewrite the wrong section. A device switch
        // re-announces the same element, so it must not clear the box.
        if (element.source !== 'device' && codeEditorTargetId && codeEditorTargetId !== element.aisId) {
            codeEditorTargetId = '';
            $('#element-code').val('');
            $('#code-status').hide();
        }

        const styles = element.styles || {};

        const getNumeric = (val) => {
            if (!val) return '';
            const match = String(val).match(/[\d.]+/);
            return match ? match[0] : '';
        };
        // v7.0.0: extract the CSS unit (px/rem/em/%) from a value like "1.5rem".
        const getUnit = (val, fallback) => {
            if (!val) return fallback || 'px';
            const match = String(val).match(/(px|rem|em|%|vh|vw)$/);
            return match ? match[1] : (fallback || 'px');
        };

        // Content (text / heading level / link)
        const content = element.content || {};
        // Never clobber the field the user is actively typing into.
        if (!$('#content-text').is(':focus')) {
            $('#content-text').val(content.text || '');
        }
        $('#content-text-warning').toggle(!!content.hasChildren);
        $('#content-heading-row').toggle(!!content.isHeading);
        if (content.isHeading) {
            $('#content-heading-level').val(content.headingLevel || '');
        }
        // Shown for anything that can carry a link, not only for something
        // that already is one - otherwise a link can be edited but never added.
        const canLink = !!content.canLink || !!content.isLink;
        // v7.0.4: use explicit css display instead of .toggle() for reliability.
        const linkDisplay = canLink ? '' : 'none';
        $('#content-link-row').css('display', linkDisplay);
        $('#content-link-target-row').css('display', linkDisplay);
        $('#content-link-nofollow-row').css('display', linkDisplay);
        if (canLink && !$('#content-link-url').is(':focus')) {
            $('#content-link-url').val(content.href || '');
            $('#content-link-newtab').prop('checked', !!content.newTab);
            $('#content-link-nofollow').prop('checked', !!content.noFollow);
        }
        // v7.0.1: for social icons, update the placeholder and hint to guide
        // the user toward entering a profile URL.
        if (element.isSocialIcon) {
            $('#content-link-url').attr('placeholder', 'https://facebook.com/yourpage');
            const $hint = $('#content-link-row .style-hint');
            if ($hint.length && !$hint.data('social-hint')) {
                $hint.data('orig-hint', $hint.text());
                $hint.data('social-hint', true);
                $hint.text('This is a social icon. Enter the full profile URL (e.g. https://instagram.com/yourname).');
            }
        } else {
            $('#content-link-url').attr('placeholder', 'https://');
            const $hint = $('#content-link-row .style-hint');
            if ($hint.length && $hint.data('social-hint')) {
                $hint.text($hint.data('orig-hint') || '');
                $hint.data('social-hint', false);
            }
        }
        if (content.isCustomHtml && !$('#content-custom-html').is(':focus')) {
            $('#content-custom-html').val(content.innerHtml || '');
        }

        renderCollection(content.collection || null);

        // Layout
        $('#style-display').val(styles.display || '');
        $('#style-width').val(styles.width || '');
        $('#style-height').val(styles.height || '');
        $('#style-max-width').val(styles.maxWidth || '');
        $('#style-min-height').val(styles.minHeight || '');
        $('#style-gap').val(getNumeric(styles.gap));
        $('#style-flex-direction').val(styles.flexDirection || '');
        $('#style-justify-content').val(styles.justifyContent || '');
        $('#style-align-items').val(styles.alignItems || '');

        const isFlexOrGrid = (styles.display === 'flex' || styles.display === 'grid' || styles.computedDisplay === 'flex' || styles.computedDisplay === 'grid');
        $('#style-flex-gap-row, #style-flex-direction-row, #style-justify-content-row, #style-align-items-row').toggle(isFlexOrGrid);

        $('#style-color').val(styles.color || '');
        $('#style-color-picker').val(styles.color && styles.color.startsWith('#') ? styles.color : '#000000');

        $('#style-bg-color-2').val(styles.backgroundColor || '');
        $('#style-bg-picker-2').val(styles.backgroundColor && styles.backgroundColor.startsWith('#') ? styles.backgroundColor : '#ffffff');
        // v7.0.0: detect the background type from the computed background-image.
        // v7.0.8: also detect background videos (reported via element.bgVideo).
        (function detectBackgroundType() {
            const bgImg = (styles.backgroundImage || '').trim();
            bgImageUrl = '';
            bgVideoUrl = '';
            // Background video takes precedence - it's a <video> element, not CSS.
            if (element.bgVideo && element.bgVideo.url) {
                setBgType('video');
                bgVideoUrl = element.bgVideo.url;
                $('#style-bg-video-preview').attr('src', bgVideoUrl);
                $('#bg-video-preview-row').show();
                if (element.bgVideo.overlay) {
                    // Overlay is rgba(...) - extract hex and opacity.
                    const om = element.bgVideo.overlay.match(/rgba\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*([\d.]+)\s*\)/i);
                    if (om) {
                        const hex = '#' + [1, 2, 3].map(i => parseInt(om[i]).toString(16).padStart(2, '0')).join('');
                        $('#style-bg-video-overlay').val(hex);
                        $('#style-bg-video-overlay-picker').val(hex);
                        const pct = Math.round(parseFloat(om[4]) * 100);
                        $('#style-bg-video-overlay-opacity').val(pct);
                        $('#style-bg-video-overlay-opacity-slider').val(pct);
                    }
                }
                return;
            }
            $('#bg-video-preview-row').hide();
            if (bgImg && bgImg !== 'none' && /url\(/i.test(bgImg)) {
                setBgType('image');
                const urlMatch = bgImg.match(/url\(["']?([^"')]+)["']?\)/i);
                if (urlMatch) {
                    bgImageUrl = urlMatch[1];
                    $('#style-bg-image-preview').attr('src', bgImageUrl);
                    $('#style-bg-image-preview-row').show();
                }
                // Overlay: linear-gradient(rgba(...), rgba(...)) layered over the url.
                const overlayMatch = bgImg.match(/linear-gradient\(\s*rgba\(([^)]+)\)/i);
                if (overlayMatch) {
                    const parts = overlayMatch[1].split(',').map(s => s.trim());
                    if (parts.length >= 4) {
                        const r = parseInt(parts[0]), g = parseInt(parts[1]), b = parseInt(parts[2]);
                        const a = parseFloat(parts[3]);
                        if (!isNaN(r) && !isNaN(g) && !isNaN(b)) {
                            const hex = '#' + [r, g, b].map(n => Math.max(0, Math.min(255, n)).toString(16).padStart(2, '0')).join('');
                            $('#style-bg-overlay').val(hex);
                            $('#style-bg-overlay-picker').val(hex);
                            if (!isNaN(a)) {
                                const pct = Math.round(a * 100);
                                $('#style-bg-overlay-opacity').val(pct);
                                $('#style-bg-overlay-opacity-slider').val(pct);
                            }
                        }
                    }
                }
            } else if (bgImg && bgImg !== 'none' && /gradient/i.test(bgImg)) {
                setBgType('gradient');
                const gradMatch = bgImg.match(/linear-gradient\(\s*(-?[\d.]+)deg\s*,\s*([^,]+?)\s*,\s*([^)]+?)\s*\)/i);
                if (gradMatch) {
                    $('#style-bg-gradient-angle').val(gradMatch[1]);
                    $('#style-bg-gradient-angle-slider').val(gradMatch[1]);
                    const c1 = gradMatch[2].trim(), c2 = gradMatch[3].trim();
                    $('#style-bg-gradient-1').val(c1);
                    $('#style-bg-gradient-2').val(c2);
                    if (/^#[0-9a-fA-F]{6}$/.test(c1)) $('#style-bg-gradient-1-picker').val(c1);
                    if (/^#[0-9a-fA-F]{6}$/.test(c2)) $('#style-bg-gradient-2-picker').val(c2);
                }
            } else {
                setBgType('color');
            }
        })();

        $('#style-font-size').val(getNumeric(styles.fontSize)).attr('data-now', getNumeric(styles.fontSize));
        $('#style-font-size-unit').val(getUnit(styles.fontSize, 'px'));
        // v7.0.0: full typography read-back. Managed values overlay the
        // computed ones per device (see overlayDeviceStyles in the iframe).
        (function populateFontFamily() {
            const raw = (styles.fontFamily || '').replace(/['"]/g, '').split(',')[0].trim();
            const $sel = $('#style-font-family');
            if (raw && !$sel.find('option').filter(function() { return $(this).val() === raw; }).length) {
                // A font the list does not know (page CSS / import) - keep it
                // selectable instead of silently resetting to Default.
                $sel.append($('<option>').val(raw).text(raw + ' (custom)'));
            }
            $sel.val(raw || '');
        })();
        $('#style-font-weight').val(styles.fontWeight || '');
        $('#style-line-height').val(styles.lineHeight && styles.lineHeight !== 'normal' ? styles.lineHeight : '');
        $('#style-letter-spacing').val(getNumeric(styles.letterSpacing));
        $('#style-text-transform').val(styles.textTransform || '');
        $('#style-font-style').val(styles.fontStyle || '');
        // v7.0.0: Row Layout read-back.
        (function populateRowLayout() {
            const cols = (styles.rowColumns || '').replace(/\s+/g, ' ').trim();
            $('.col-preset').removeClass('active');
            if (cols) {
                const norm = cols === '1fr' ? '1' : cols;
                $('.col-preset').filter(function() {
                    return $(this).data('cols') === norm;
                }).addClass('active');
            }
            const gapNum = getNumeric(styles.rowGap);
            $('#style-row-gap').val(gapNum);
            $('#style-row-gap-slider').val(gapNum || 0);
            $('#style-row-valign').val(styles.rowValign || '');
            if (!$('#style-row-maxwidth').is(':focus')) {
                $('#style-row-maxwidth').val(styles.maxWidth || '');
            }
            if (!$('#style-row-minheight').is(':focus')) {
                $('#style-row-minheight').val(styles.minHeight || '');
            }
        })();
        $('.align-btn').removeClass('active');
        if (styles.textAlign) {
            $(`.align-btn[data-align="${styles.textAlign}"]`).addClass('active');
        }

        // 4-Sided Margins
        $('#style-margin-top').val(getNumeric(styles.marginTop));
        $('#style-margin-right').val(getNumeric(styles.marginRight));
        $('#style-margin-bottom').val(getNumeric(styles.marginBottom));
        $('#style-margin-left').val(getNumeric(styles.marginLeft));

        // 4-Sided Paddings
        $('#style-padding-top').val(getNumeric(styles.paddingTop));
        $('#style-padding-right').val(getNumeric(styles.paddingRight));
        $('#style-padding-bottom').val(getNumeric(styles.paddingBottom));
        $('#style-padding-left').val(getNumeric(styles.paddingLeft));

        // Border & Radius
        const mainRadius = getNumeric(styles.borderRadius);
        $('#style-border-radius').val(mainRadius);
        $('#style-border-radius-slider').val(mainRadius || 0);

        $('#style-radius-tl').val(getNumeric(styles.borderTopLeftRadius || styles.borderRadius));
        $('#style-radius-tr').val(getNumeric(styles.borderTopRightRadius || styles.borderRadius));
        $('#style-radius-br').val(getNumeric(styles.borderBottomRightRadius || styles.borderRadius));
        $('#style-radius-bl').val(getNumeric(styles.borderBottomLeftRadius || styles.borderRadius));

        $('#style-border-width').val(getNumeric(styles.borderWidth));
        // v7.0.0: per-side border widths.
        $('#style-border-width-top').val(getNumeric(styles.borderTopWidth));
        $('#style-border-width-right').val(getNumeric(styles.borderRightWidth));
        $('#style-border-width-bottom').val(getNumeric(styles.borderBottomWidth));
        $('#style-border-width-left').val(getNumeric(styles.borderLeftWidth));
        // v7.0.0: box shadow read-back - match a preset, else parse custom.
        (function populateBoxShadow() {
            const raw = (styles.boxShadow || '').trim();
            const $preset = $('#style-box-shadow-preset');
            if (!raw || raw === 'none') {
                $preset.val('');
                $('#box-shadow-custom-rows').hide();
                return;
            }
            let matched = false;
            $preset.find('option').each(function() {
                if ($(this).val() && $(this).val() !== 'custom' && $(this).val() === raw) {
                    $preset.val(raw);
                    matched = true;
                    return false;
                }
            });
            if (matched) {
                $('#box-shadow-custom-rows').hide();
                return;
            }
            $preset.val('custom');
            $('#box-shadow-custom-rows').show();
            // Parse "10px 20px 30px 0px rgba(0, 0, 0, 0.2)" - color may hold spaces.
            const parts = raw.match(/(-?[\d.]+)px\s+(-?[\d.]+)px\s+([\d.]+)px(?:\s+(-?[\d.]+)px)?\s+(.+)/);
            if (parts) {
                $('#style-shadow-x').val(parts[1]);
                $('#style-shadow-y').val(parts[2]);
                $('#style-shadow-blur').val(parts[3]);
                $('#style-shadow-spread').val(parts[4] || '0');
                $('#style-shadow-color').val(parts[5].trim());
                if (/^#[0-9a-fA-F]{6}$/.test(parts[5].trim())) {
                    $('#style-shadow-color-picker').val(parts[5].trim());
                }
            }
        })();
        $('#style-border-style').val(styles.borderStyle || 'none');
        const bColor = (styles.borderStyle && styles.borderStyle !== 'none' && getNumeric(styles.borderWidth) !== '0') ? styles.borderColor : '';
        $('#style-border-color').val(bColor);
        $('#style-border-color-picker').val(bColor && bColor.startsWith('#') ? bColor : '#f97316');

        // Background picture/video controls: for whole sections, where a hero
        // photo or video normally goes.
        const secTag = String(element.tag || '').toUpperCase();
        const isSectionLike = !element.isPage && (['SECTION', 'HEADER', 'FOOTER', 'ASIDE'].indexOf(secTag) !== -1 || !!element.isSection);
        $('#section-media-group').toggle(isSectionLike);
        (function() {
            // Inside a section, offer a one-click way to the section's own
            // background picture or video.
            let sec = null;
            if (!isSectionLike && !element.isPage) {
                for (let i = lastCrumbs.length - 1; i >= 0; i--) {
                    if (/^(section|header|footer|aside)\b/i.test(String(lastCrumbs[i].label || '')) && lastCrumbs[i].aisId !== element.aisId) { sec = lastCrumbs[i]; break; }
                }
            }
            let $j = $('#section-media-jump');
            if (!sec) { $j.hide(); return; }
            if (!$j.length) {
                $j = $('<div id="section-media-jump" style="margin:8px 0;"><button type="button" class="code-btn" style="width:100%;justify-content:center;white-space:normal;line-height:1.35;height:auto;">Section background picture or video</button></div>');
                $('#section-media-group').before($j);
                $j.on('click', 'button', function() { const id = $j.attr('data-ais-id'); if (id) sendToFrame({ type: 'ai-editor-select-ancestor', aisId: id }); });
            }
            $j.attr('data-ais-id', sec.aisId).show();
        })();
        if (isSectionLike) {
            refreshSectionMedia();
            const dk = parseInt(($('#style-bg-overlay-opacity').val() || '0'), 10) || 0;
            $('#sm-bg-darken').val($('#style-bg-overlay').val() ? dk : 0);
            $('#sm-bg-focus').val($('#style-bg-position').val() || 'center center');
        }

        // Image Controls in Sidebar
        if (element.imageInfo && element.imageInfo.isImage) {
            $('#image-controls-group').show();
            $('#sidebar-image-preview').attr('src', element.imageInfo.src || '');
            const rawFilename = (element.imageInfo.src || '').split('/').pop().split('?')[0] || 'Image';
            $('#sidebar-image-filename').text(decodeURIComponent(rawFilename));
            $('#sidebar-image-dims').text(element.imageInfo.dims || 'Auto');
            if (!$('#style-image-url').is(':focus')) {
                $('#style-image-url').val(element.imageInfo.src || '');
            }
            $('#style-image-alt').val(element.imageInfo.alt || '');
            $('#style-object-fit').val(element.imageInfo.objectFit || 'cover');
        } else {
            $('#image-controls-group').hide();
        }

        // Icon Badge Specific Controls
        if (element.isIcon || styles.iconSize || styles.isIcon) {
            $('#icon-controls-group').show();
            $('#style-icon-size').val(getNumeric(styles.iconSize || styles.fontSize || styles.width));
            $('#style-icon-color').val(styles.iconColor || styles.color || '#f97316');
            $('#style-icon-color-picker').val((styles.iconColor || styles.color || '#f97316').startsWith('#') ? (styles.iconColor || styles.color) : '#f97316');
            $('#style-icon-bg').val(styles.iconBg || styles.backgroundColor || '');
            $('#style-icon-bg-picker').val((styles.iconBg || styles.backgroundColor || '#ffffff').startsWith('#') ? (styles.iconBg || styles.backgroundColor) : '#ffffff');
            $('#style-icon-padding').val(getNumeric(styles.iconPadding || styles.paddingTop));
            $('#style-icon-radius').val(styles.iconRadius || styles.borderRadius || '50%');
        } else {
            $('#icon-controls-group').hide();
        }

        // v7.0.1: show a friendly label for social icons so users immediately
        // know this element takes a link.
        // Plain names for people who do not know HTML; the tag stays in the tooltip.
        const plainNames = { section: 'Section', header: 'Header', footer: 'Footer', nav: 'Menu', div: 'Box', h1: 'Main heading', h2: 'Heading', h3: 'Heading', h4: 'Heading', h5: 'Heading', h6: 'Heading', p: 'Paragraph', a: 'Link or button', button: 'Button', img: 'Picture', video: 'Video', ul: 'List', ol: 'List', li: 'List item', span: 'Text', strong: 'Text', em: 'Text', blockquote: 'Quote', figure: 'Picture box', figcaption: 'Caption', svg: 'Icon', table: 'Table', form: 'Form', input: 'Form field', textarea: 'Form field', select: 'Form field', label: 'Field label', iframe: 'Embed' };
        const tagName = String(element.tag || '').toLowerCase();
        const selectedLabel = element.isPage ? 'Page'
            : element.isSocialIcon ? 'Social icon'
            : (plainNames[tagName] || `<${tagName}>`);
        $('#styles-selected-tag').text(selectedLabel).attr('title', element.isPage ? '' : `<${tagName}>`);

        setActiveNavRow(element.aisId);

        // Runs last so it has the final say over which controls are visible.
        applyWidgetSpecificPanel(element);
        // A whole section is a container: editing it as "text" would flatten
        // everything inside it, so only the media controls are offered here.
        if (isSectionLike) {
            $('#content-text-row, #content-link-row, #content-link-target-row, #content-link-nofollow-row').hide();
        }
    }

    function handleElementDeselected() {
        selectedElementInfo = null;
        $('#styles-no-selection').show();$('#ais-breadcrumbs').hide();
        $('#styles-editor-form').hide();
        renderSectionContent(null);
        $('#image-controls-group').hide();
        $('#section-media-group').hide(); $('#section-media-jump').hide();
        $('#icon-controls-group').hide();
        setActiveNavRow(null);
    }

    // ------------------------------------------------------------------
    // Navigator / Layers tree (Feature 1)
    // ------------------------------------------------------------------
    let lastNavigatorTree = null;
    let currentSelectedAisId = null;
    const navCollapsedIds = new Set();

    const NAV_ICONS = {
        toggle: '<svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 6 15 12 9 18"></polyline></svg>',
        up: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 15 12 9 6 15"></polyline></svg>',
        down: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>',
        rename: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4z"></path></svg>',
        duplicate: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>',
        eye: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>',
        eyeOff: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a21.8 21.8 0 0 1 5.06-6.06M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a21.7 21.7 0 0 1-2.16 3.19"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>',
        lock: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>',
        unlock: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 9.9-1"></path></svg>',
        delete: '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>'
    };

    function escapeHtml(str) {
        return $('<div>').text(str == null ? '' : String(str)).html();
    }

    function sendNavigatorAction(id, action, extra) {
        if (!$iframe[0].contentWindow) return;
        $iframe[0].contentWindow.postMessage(Object.assign({
            type: 'ai-editor-navigator-action',
            id: id,
            action: action
        }, extra || {}), window.location.origin);
    }

    function setActiveNavRow(aisId) {
        currentSelectedAisId = aisId || null;
        $('.nav-tree-row.active').removeClass('active');
        const rec = currentSelectedAisId && navRecords.get(String(currentSelectedAisId));
        if (rec && rec.row) {
            rec.row.classList.add('active');
            ensureNavActions(rec.row);
        }
    }

    // Layers is patched in place: a row is rebuilt only when what it shows has
    // changed, so one edit on a large page touches one row, not thousands.
    const navRecords = new Map(); // data-ais-id -> { wrap, row, kids, sig }

    function navEl(tag, className, text) {
        const el = document.createElement(tag);
        el.className = className;
        if (text !== undefined) el.textContent = text;
        return el;
    }

    function renderNavigatorTree(tree) {
        const root = document.getElementById('navigator-tree');
        if (!root) return;
        if (!tree || tree.length === 0) {
            navRecords.clear();
            root.innerHTML = '<div class="no-selection-placeholder">No elements found on this page yet.</div>';
            return;
        }
        const seen = new Set();
        syncNavLevel(root, tree, seen);
        navRecords.forEach((rec, id) => { if (!seen.has(id)) navRecords.delete(id); });
    }

    function syncNavLevel(parent, nodes, seen) {
        let cursor = parent.firstElementChild;
        nodes.forEach(node => {
            const id = String(node.id);
            // A repeated id (hand-pasted markup) gets its own throwaway row.
            let rec = seen.has(id) ? null : navRecords.get(id);
            if (!rec) {
                rec = { wrap: navEl('div', 'nav-tree-node'), row: null, kids: null, sig: null };
                if (!seen.has(id)) navRecords.set(id, rec);
            }
            seen.add(id);

            const hasChildren = !!(node.children && node.children.length);
            const collapsed = navCollapsedIds.has(node.id);
            const sig = JSON.stringify([node.type, node.label, !!node.hidden, !!node.locked, hasChildren, collapsed]);
            if (rec.sig !== sig) {
                const row = buildNavRow(node, hasChildren, collapsed);
                if (rec.row) rec.row.replaceWith(row); else rec.wrap.prepend(row);
                rec.row = row;
                rec.sig = sig;
            }
            rec.row.classList.toggle('active', node.id === currentSelectedAisId);
            if (node.id === currentSelectedAisId) ensureNavActions(rec.row);

            if (rec.wrap === cursor) cursor = cursor.nextElementSibling;
            else parent.insertBefore(rec.wrap, cursor);

            if (hasChildren) {
                if (!rec.kids) rec.kids = rec.wrap.appendChild(navEl('div', 'nav-tree-children'));
                rec.kids.classList.toggle('collapsed', collapsed);
                syncNavLevel(rec.kids, node.children, seen);
            } else if (rec.kids) {
                rec.kids.remove();
                rec.kids = null;
            }
        });
        // Whatever is left past the cursor no longer exists on the page.
        while (cursor) {
            const next = cursor.nextElementSibling;
            cursor.remove();
            cursor = next;
        }
    }

    function buildNavRow(node, hasChildren, collapsed) {
        const row = navEl('div', 'nav-tree-row' + (node.locked ? ' locked' : '') + (node.hidden ? ' hidden-el' : ''));
        row.setAttribute('data-id', node.id);
        row.setAttribute('data-type', node.type);
        row.setAttribute('draggable', node.locked ? 'false' : 'true');
        row.tabIndex = 0;
        const toggle = navEl('span', 'nav-tree-toggle ' + (hasChildren ? (collapsed ? '' : 'expanded') : 'no-children'));
        toggle.innerHTML = NAV_ICONS.toggle;
        const label = navEl('span', 'nav-tree-label', node.label);
        label.title = node.label;
        row.append(toggle, label, navEl('span', 'nav-tag', node.type));
        return row;
    }

    // Seven buttons and their SVGs per row is most of the cost of this panel, and
    // they are only visible on the hovered, focused or active row.
    function ensureNavActions(row) {
        if (row.querySelector('.nav-tree-actions')) return;
        const locked = row.classList.contains('locked');
        const hidden = row.classList.contains('hidden-el');
        const button = (cls, title, icon) =>
            '<button type="button" class="nav-tree-action-btn ' + cls + '" title="' + title + '">' + icon + '</button>';
        const actions = navEl('span', 'nav-tree-actions');
        actions.innerHTML =
            button('nav-act-up', 'Move up', NAV_ICONS.up) +
            button('nav-act-down', 'Move down', NAV_ICONS.down) +
            button('nav-act-rename', 'Rename', NAV_ICONS.rename) +
            button('nav-act-duplicate', 'Duplicate', NAV_ICONS.duplicate) +
            button('nav-act-hide' + (hidden ? ' is-on' : ''), hidden ? 'Show' : 'Hide', hidden ? NAV_ICONS.eyeOff : NAV_ICONS.eye) +
            button('nav-act-lock' + (locked ? ' is-on' : ''), locked ? 'Unlock' : 'Lock', locked ? NAV_ICONS.lock : NAV_ICONS.unlock) +
            button('danger nav-act-delete', 'Delete', NAV_ICONS.delete);
        row.appendChild(actions);
    }

    $('#navigator-tree').on('mouseover focusin', '.nav-tree-row', function() {
        ensureNavActions(this);
    });

    $('#navigator-tree').on('keydown', '.nav-tree-row', function(e) {
        if (e.target === this && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            sendNavigatorAction($(this).data('id'), 'select');
        }
    });

    // Event delegation - rows come and go as the page changes, so all handlers are bound once to the static container.
    $('#navigator-tree').on('click', '.nav-tree-toggle', function(e) {
        e.stopPropagation();
        const $row = $(this).closest('.nav-tree-row');
        if ($(this).hasClass('no-children')) return;
        const id = $row.data('id');
        if (navCollapsedIds.has(id)) {
            navCollapsedIds.delete(id);
        } else {
            navCollapsedIds.add(id);
        }
        renderNavigatorTree(lastNavigatorTree);
    });

    $('#navigator-tree').on('click', '.nav-tree-row', function() {
        const id = $(this).data('id');
        sendNavigatorAction(id, 'select');
    });

    $('#navigator-tree').on('click', '.nav-act-up', function(e) {
        e.stopPropagation();
        sendNavigatorAction($(this).closest('.nav-tree-row').data('id'), 'move-up');
    });

    $('#navigator-tree').on('click', '.nav-act-down', function(e) {
        e.stopPropagation();
        sendNavigatorAction($(this).closest('.nav-tree-row').data('id'), 'move-down');
    });

    $('#navigator-tree').on('click', '.nav-act-duplicate', function(e) {
        e.stopPropagation();
        sendNavigatorAction($(this).closest('.nav-tree-row').data('id'), 'duplicate');
    });

    $('#navigator-tree').on('click', '.nav-act-hide', function(e) {
        e.stopPropagation();
        sendNavigatorAction($(this).closest('.nav-tree-row').data('id'), 'toggle-hide');
    });

    $('#navigator-tree').on('click', '.nav-act-lock', function(e) {
        e.stopPropagation();
        sendNavigatorAction($(this).closest('.nav-tree-row').data('id'), 'toggle-lock');
    });

    $('#navigator-tree').on('click', '.nav-act-delete', function(e) {
        e.stopPropagation();
        const $row = $(this).closest('.nav-tree-row');
        sendNavigatorAction($row.data('id'), 'delete');
    });

    $('#navigator-tree').on('click', '.nav-act-rename', function(e) {
        e.stopPropagation();
        const $row = $(this).closest('.nav-tree-row');
        const $label = $row.find('.nav-tree-label');
        const id = $row.data('id');
        const originalLabel = $label.text();

        $label.attr('contenteditable', 'true').focus();

        const range = document.createRange();
        range.selectNodeContents($label[0]);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);

        let cancelled = false;

        function commit() {
            $label.attr('contenteditable', 'false');
            $label.off('blur.aisRename keydown.aisRename');
            const rec = navRecords.get(String(id));
            if (rec) rec.sig = null; // redraw from the page's answer
            if (!cancelled) {
                sendNavigatorAction(id, 'rename', { label: $label.text() });
            }
        }

        $label.on('blur.aisRename', commit);
        $label.on('keydown.aisRename', function(ev) {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                $label.trigger('blur');
            } else if (ev.key === 'Escape') {
                ev.preventDefault();
                cancelled = true;
                $label.text(originalLabel);
                $label.trigger('blur');
            }
        });
    });

    // ------------------------------------------------------------------
    // Navigator drag & drop (Feature 2) - mirrors the canvas drag-and-drop
    // in editor-iframe.js; the actual move + validity check happens
    // iframe-side via the 'move-to' navigator action so there is exactly
    // one place that decides whether a move is allowed.
    // ------------------------------------------------------------------
    const NAV_CONTAINER_TYPES = ['section', 'container', 'row-1', 'row-2', 'row-3', 'column', 'list', 'table', 'form', 'group'];
    let navDragId = null;

    function clearNavDragVisuals() {
        $('.nav-tree-row').removeClass('drag-over-before drag-over-after drag-over-inside');
    }

    $('#navigator-tree').on('dragstart', '.nav-tree-row', function(e) {
        if ($(this).attr('draggable') === 'false') {
            e.preventDefault();
            return;
        }
        navDragId = $(this).data('id');
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            try {
                e.originalEvent.dataTransfer.setData('text/plain', navDragId);
                e.originalEvent.dataTransfer.effectAllowed = 'move';
            } catch (err) { /* ignore */ }
        }
    });

    $('#navigator-tree').on('dragover', '.nav-tree-row', function(e) {
        if (!navDragId) return;
        const $row = $(this);
        const targetId = $row.data('id');
        if (targetId === navDragId) return;

        e.preventDefault();
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            e.originalEvent.dataTransfer.dropEffect = 'move';
        }

        const rect = this.getBoundingClientRect();
        const clientY = (e.originalEvent || e).clientY;
        const ratio = rect.height ? (clientY - rect.top) / rect.height : 0.5;
        const isContainer = NAV_CONTAINER_TYPES.indexOf($row.data('type')) !== -1;
        const position = (isContainer && ratio > 0.25 && ratio < 0.75) ? 'inside' : (ratio < 0.5 ? 'before' : 'after');

        clearNavDragVisuals();
        $row.addClass('drag-over-' + position);
        $row.data('ais-drop-position', position);
    });

    $('#navigator-tree').on('dragleave', '.nav-tree-row', function() {
        $(this).removeClass('drag-over-before drag-over-after drag-over-inside');
    });

    $('#navigator-tree').on('drop', '.nav-tree-row', function(e) {
        if (!navDragId) return;
        e.preventDefault();

        const $row = $(this);
        const targetId = $row.data('id');
        const position = $row.data('ais-drop-position');
        clearNavDragVisuals();

        if (targetId && targetId !== navDragId && position) {
            sendNavigatorAction(navDragId, 'move-to', { targetId: targetId, position: position });
        }
        navDragId = null;
    });

    $('#navigator-tree').on('dragend', '.nav-tree-row', function() {
        clearNavDragVisuals();
        navDragId = null;
    });

    // ------------------------------------------------------------------
    // Global Colors & Fonts (Feature 5) - a site-wide design-token system
    // stored once (WP option, via ajax_save_global_styles) and shared by
    // every imported/created page, independent of any single page's save.
    // ------------------------------------------------------------------
    const TYPOGRAPHY_PRESETS = [
        { key: 'body', label: 'Body', hasLetterSpacing: false },
        { key: 'h1', label: 'H1', hasLetterSpacing: true },
        { key: 'h2', label: 'H2', hasLetterSpacing: true },
        { key: 'h3', label: 'H3', hasLetterSpacing: true },
        { key: 'h4', label: 'H4', hasLetterSpacing: true },
        { key: 'h5', label: 'H5', hasLetterSpacing: true },
        { key: 'h6', label: 'H6', hasLetterSpacing: true },
        { key: 'button', label: 'Button', hasLetterSpacing: false }
    ];

    let globalStyles = (aiSiteEditorData.global_styles && typeof aiSiteEditorData.global_styles === 'object')
        ? JSON.parse(JSON.stringify(aiSiteEditorData.global_styles))
        : { colors: [], typography: {} };
    if (!Array.isArray(globalStyles.colors)) globalStyles.colors = [];
    if (!globalStyles.typography || typeof globalStyles.typography !== 'object') globalStyles.typography = {};

    function renderGlobalColorsList() {
        const $list = $('#global-colors-list');
        $list.empty();

        globalStyles.colors.forEach(function(color, index) {
            const $row = $(`
                <div class="global-color-row" data-index="${index}">
                    <input type="color" class="global-color-swatch" value="${(color.hex || '#000000')}" />
                    <input type="text" class="global-color-name" value="${escapeHtml(color.name || '')}" placeholder="Name" />
                    <input type="text" class="global-color-hex" value="${escapeHtml(color.hex || '')}" placeholder="#000000" />
                    <button type="button" class="global-remove-btn" title="Remove">&times;</button>
                </div>
            `);
            $list.append($row);
        });

        renderGlobalColorPickers();
    }

    $('#global-colors-list').on('input change', '.global-color-swatch', function() {
        const index = $(this).closest('.global-color-row').data('index');
        globalStyles.colors[index].hex = $(this).val();
        $(this).siblings('.global-color-hex').val($(this).val());
    });
    $('#global-colors-list').on('input change', '.global-color-hex', function() {
        const index = $(this).closest('.global-color-row').data('index');
        const val = $(this).val();
        globalStyles.colors[index].hex = val;
        if (/^#[0-9a-fA-F]{6}$/.test(val)) {
            $(this).siblings('.global-color-swatch').val(val);
        }
    });
    $('#global-colors-list').on('input change', '.global-color-name', function() {
        const index = $(this).closest('.global-color-row').data('index');
        globalStyles.colors[index].name = $(this).val();
    });
    $('#global-colors-list').on('click', '.global-remove-btn', function() {
        const index = $(this).closest('.global-color-row').data('index');
        globalStyles.colors.splice(index, 1);
        renderGlobalColorsList();
    });

    $('#add-global-color-btn').on('click', function() {
        globalStyles.colors.push({
            id: 'color-' + Date.now().toString(36),
            name: 'New Color',
            hex: '#f97316'
        });
        renderGlobalColorsList();
    });

    function renderGlobalTypographyList() {
        const $list = $('#global-typography-list');
        $list.empty();

        TYPOGRAPHY_PRESETS.forEach(function(preset) {
            const t = globalStyles.typography[preset.key] || {};
            const $group = $(`
                <div class="style-group collapsible collapsed" data-typo-key="${preset.key}">
                    <div class="style-group-title"><span>${escapeHtml(preset.label)}</span><svg class="collapse-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"></polyline></svg></div>
                    <div class="style-row">
                        <label>Font Family</label>
                        <input type="text" class="style-control typo-font-family" style="width:150px !important;" placeholder="Inherit" value="${escapeHtml(t.fontFamily || '')}" />
                    </div>
                    <div class="style-row">
                        <label>Font Size</label>
                        <input type="text" class="style-control typo-font-size" placeholder="Inherit" value="${escapeHtml(t.fontSize || '')}" />
                    </div>
                    <div class="style-row">
                        <label>Font Weight</label>
                        <input type="text" class="style-control typo-font-weight" placeholder="Inherit" value="${escapeHtml(t.fontWeight || '')}" />
                    </div>
                    <div class="style-row">
                        <label>Line Height</label>
                        <input type="text" class="style-control typo-line-height" placeholder="Inherit" value="${escapeHtml(t.lineHeight || '')}" />
                    </div>
                    ${preset.hasLetterSpacing ? `
                    <div class="style-row">
                        <label>Letter Spacing</label>
                        <input type="text" class="style-control typo-letter-spacing" placeholder="Normal" value="${escapeHtml(t.letterSpacing || '')}" />
                    </div>` : ''}
                </div>
            `);
            $list.append($group);
        });
    }

    $('#global-typography-list').on('input change', '.style-control', function() {
        const $group = $(this).closest('[data-typo-key]');
        const key = $group.data('typo-key');
        if (!globalStyles.typography[key]) globalStyles.typography[key] = {};

        globalStyles.typography[key].fontFamily = $group.find('.typo-font-family').val();
        globalStyles.typography[key].fontSize = $group.find('.typo-font-size').val();
        globalStyles.typography[key].fontWeight = $group.find('.typo-font-weight').val();
        globalStyles.typography[key].lineHeight = $group.find('.typo-line-height').val();
        if ($group.find('.typo-letter-spacing').length) {
            globalStyles.typography[key].letterSpacing = $group.find('.typo-letter-spacing').val();
        }
    });

    $('#save-global-styles-btn').on('click', function() {
        const $btn = $(this);
        const $status = $('#global-styles-save-status');
        $btn.prop('disabled', true).text('Saving...');

        $.ajax({
            url: aiSiteEditorData.ajax_url,
            type: 'POST',
            data: {
                action: 'ai_site_importer_save_global_styles',
                global_styles: JSON.stringify(globalStyles),
                nonce: aiSiteEditorData.nonce
            },
            success: function(response) {
                $btn.prop('disabled', false).text('Save Global Styles');
                if (response.success) {
                    $status.show().css('color', '#059669').text(response.data.message || 'Saved.');
                    setTimeout(() => $status.fadeOut(300), 2500);

                    if ($iframe[0].contentWindow) {
                        $iframe[0].contentWindow.postMessage({
                            type: 'ai-editor-global-styles-updated',
                            css: response.data.css || ''
                        }, window.location.origin);
                    }
                } else {
                    $status.show().css('color', '#ef4444').text(response.data.message || 'Error saving global styles.');
                }
            },
            error: function() {
                $btn.prop('disabled', false).text('Save Global Styles');
                $status.show().css('color', '#ef4444').text('Connection error.');
            }
        });
    });

    // Small "use a global color" swatch row under each element color control,
    // so picking one writes var(--ais-color-X) instead of a literal hex.
    const GLOBAL_COLOR_TARGETS = [
        { input: '#style-color', prop: 'color' },
        { input: '#style-bg-color-2', prop: 'background-color' },
        { input: '#style-border-color', prop: 'border-color' },
        { input: '#style-icon-color', prop: 'icon-color' },
        { input: '#style-icon-bg', prop: 'icon-bg' },
        { input: '#style-bg-gradient-1', prop: '__gradient' },
        { input: '#style-bg-gradient-2', prop: '__gradient' },
        { input: '#style-bg-overlay', prop: '__overlay' }
    ];

    function renderGlobalColorPickers() {
        GLOBAL_COLOR_TARGETS.forEach(function(target) {
            const $anchor = $(target.input).closest('.style-row');
            if (!$anchor.length) return;

            $anchor.find('.global-color-picker-row').remove();
            if (globalStyles.colors.length === 0) return;

            const $row = $('<div class="global-color-picker-row" style="display:flex;gap:4px;margin:-6px 0 10px auto;justify-content:flex-end;"></div>');
            globalStyles.colors.forEach(function(color) {
                const $dot = $(`<button type="button" class="global-color-dot" title="${escapeHtml(color.name)}" style="width:16px;height:16px;border-radius:50%;border:1px solid #d1d5db;padding:0;cursor:pointer;background:${color.hex};"></button>`);
                $dot.on('click', function() {
                    const varValue = 'var(--ais-color-' + color.id + ')';
                    $(target.input).val(varValue);
                    if (target.prop === '__gradient') {
                        applyBackgroundGradient();
                    } else if (target.prop === '__overlay') {
                        applyBackgroundImage();
                    } else {
                        sendStyleChange(target.prop, varValue);
                    }
                });
                $row.append($dot);
            });
            $anchor.after($row);
        });
    }

    renderGlobalColorsList();
    renderGlobalTypographyList();

    // WordPress Media Frame Integration
    function openMediaLibrary(elementId) {
        if (typeof wp === 'undefined' || !wp.media) {
            smUI.toast('The Media Library did not load. Reload this tab and try again.', { error: true });
            return;
        }

        var customMediaUploader = wp.media({
            title: 'Select or Upload New Image',
            button: { text: 'Use this image' },
            multiple: false,
            library: { type: 'image' }
        });

        customMediaUploader.on('select', function() {
            var attachment = customMediaUploader.state().get('selection').first().toJSON();
            var imageUrl = attachment.url;
            var pic = toPic(attachment);
            var imageAlt = pic.alt;

            if ($iframe[0] && $iframe[0].contentWindow) {
                $iframe[0].contentWindow.postMessage({
                    type: 'ai-editor-image-swapped',
                    url: pic.url, alt: pic.alt, id: pic.id, w: pic.w, h: pic.h, srcset: pic.srcset,
                    elementId: elementId
                }, window.location.origin);
            }

            // Update sidebar live preview instantly
            $('#sidebar-image-preview').attr('src', imageUrl);
            var rawFilename = imageUrl.split('/').pop().split('?')[0] || 'Image';
            $('#sidebar-image-filename').text(decodeURIComponent(rawFilename));
            $('#style-image-url').val(imageUrl);
            $('#style-image-alt').val(imageAlt);
        });

        customMediaUploader.open();
    }

    // Save AJAX Request
    function savePageContent(cleanedHtml, responsiveCss, parts, pageHead, usedFonts) {
        const payload = {
            action: 'ai_site_importer_save_page',
            post_id: aiSiteEditorData.post_id,
            content: cleanedHtml,
            responsive_css: responsiveCss || '',
            nonce: aiSiteEditorData.nonce
        };

        // v7.0.0: Google Fonts used on this page - stored as post meta and
        // loaded on the public render.
        if (usedFonts && usedFonts.length) {
            payload.used_fonts = JSON.stringify(usedFonts);
        }

        // The global header/footer are stored once for the whole site, so they
        // travel separately from this page's own markup.
        if (parts && Object.keys(parts).length) {
            payload.parts = JSON.stringify(parts);
        }

        // v6.5.1: the <head> of a pasted full document. Only present when the
        // user rebuilt the page from code carrying a <head>.
        if (pageHead) {
            payload.page_head = pageHead;
        }

        Object.assign(payload, drafts.fields(forceSave));
        forceSave = false;
        const body = $.param(payload);
        if (drafts.limit && body.length > drafts.limit) {
            resetSaveButton();
            drafts.tooBig(body.length);
            return;
        }

        $.ajax({
            url: aiSiteEditorData.ajax_url,
            type: 'POST',
            data: body,
            // Large pages can take a while; a hung request must still end.
            timeout: 60000,
            success: function(response) {
                $saveSpinner.hide();
                $btnText.text('Save');
                $saveBtn.prop('disabled', false);

                if (response.success) {
                    // Only once the server has it. Clearing on click would
                    // drop the warning for a save that then failed.
                    // Edits made while the save was running are still unsaved.
                    const upToDate = changeSeq === savingSeq;
                    setUnsaved(!upToDate);
                    sendToFrame({ type: 'ai-editor-saved' });
                    drafts.saved(savingSeq, response.data && response.data.token);
                    if (!upToDate) drafts.changed();

                    const originalText = 'Save';
                    $saveBtn.css('background', 'linear-gradient(135deg, #10b981 0%, #059669 100%)');
                    $saveBtn.find('.btn-text').html('<svg viewBox="0 0 24 24" width="16" height="16" style="display:inline;vertical-align:middle;margin-right:5px;"><path fill="currentColor" d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg> Saved!');

                    setTimeout(() => {
                        $saveBtn.css('background', '');
                        $saveBtn.find('.btn-text').text(originalText);
                    }, 2500);

                    // v6.5.1: the server reports head repairs here without
                    // failing the save - the user should know their pasted
                    // <head> was modified on the way in.
                    if (response.data && response.data.head_note) {
                        smUI.toast('Saved. Note: ' + response.data.head_note, { time: 9000 });
                    }
                } else {
                    $saveStatus.removeClass('is-saving is-saved').addClass('is-dirty').text('Unsaved');
                    drafts.refused(response && response.data ? response.data : {});
                }
            },
            error: function(xhr, status) {
                $saveSpinner.hide();
                $btnText.text('Save');
                $saveBtn.prop('disabled', false);
                $saveStatus.removeClass('is-saving is-saved').addClass('is-dirty').text('Unsaved');
                drafts.failed(xhr, status);
            }
        });
    }

    // ------------------------------------------------------------------
    // v7.0.0: My Designs - globally synced saved designs inside Elements.
    // ------------------------------------------------------------------
    let myDesigns = [];
    let pendingDesignData = null;

    function loadMyDesigns() {
        $.ajax({
            url: aiSiteEditorData.ajax_url,
            type: 'POST',
            data: {
                action: 'ai_site_importer_get_designs',
                nonce: aiSiteEditorData.nonce
            },
            success: function(response) {
                if (response.success) {
                    myDesigns = response.data.designs || [];
                    renderMyDesigns();
                }
            }
        });
    }

    function renderMyDesigns() {
        const $grid = $('#my-designs-grid');
        const $empty = $('#my-designs-empty');
        const query = ($('#my-designs-search').val() || '').toLowerCase().trim();
        const filtered = myDesigns.filter(d => !query || (d.name || '').toLowerCase().indexOf(query) !== -1);

        $('#my-designs-count').text(myDesigns.length ? '(' + myDesigns.length + ')' : '');
        $grid.empty();

        if (!filtered.length) {
            $grid.hide();
            $empty.show();
            $empty.text(query ? 'No templates match "' + query + '".' : 'No templates yet. Click any section on the page, then press "Save selected section as template".');
            return;
        }
        $grid.show();
        $empty.hide();

        filtered.forEach(d => {
            const $card = $('<div class="design-card" data-id="' + d.id + '"></div>');
            $card.append('<div class="design-card-name">' + $('<div>').text(d.name).html() + '</div>');
            $card.append('<div class="design-card-hint">Click to insert</div>');
            const $del = $('<button type="button" class="design-card-delete" title="Delete design">&times;</button>');
            $del.on('click', function(e) {
                e.stopPropagation();
                smUI.confirm({ title: 'Delete this template?', text: '"' + d.name + '" is removed from My templates. Pages that already use it stay as they are.', yes: 'Delete template', danger: true }).then(ok => ok && $.ajax({
                    url: aiSiteEditorData.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'ai_site_importer_delete_design',
                        id: d.id,
                        nonce: aiSiteEditorData.nonce
                    },
                    success: function(resp) {
                        if (resp.success) loadMyDesigns();
                        else smUI.toast(resp.data.message || 'Could not delete the template.', { error: true });
                    }
                }));
            });
            $card.append($del);
            $card.on('click', function() { insertMyDesign(d.id); });
            $grid.append($card);
        });
    }

    function insertMyDesign(id) {
        $.ajax({
            url: aiSiteEditorData.ajax_url,
            type: 'POST',
            data: {
                action: 'ai_site_importer_delete_design',
                id: id,
                fetch: '1',
                nonce: aiSiteEditorData.nonce
            },
            success: function(resp) {
                if (resp.success && resp.data.html) {
                    if ($iframe[0].contentWindow) {
                        $iframe[0].contentWindow.postMessage({
                            type: 'ai-editor-insert-design',
                            html: resp.data.html,
                            css: resp.data.css || ''
                        }, window.location.origin);
                    }
                } else {
                    smUI.toast(resp.data.message || 'Could not load the template.', { error: true });
                }
            }
        });
    }

    $('#my-designs-search').on('input', renderMyDesigns);
    // The name box must show whichever tab is open, so it lives next to the editor shell.
    $('#save-design-modal').appendTo('body');
    $('#save-selected-template-btn').on('click', function() { if (typeof window.aiEditorSaveDesignFlow === 'function') window.aiEditorSaveDesignFlow('section'); });

    // Called by the canvas context menu (and the floating toolbar) to start
    // the save flow: the iframe sends back the element's HTML+CSS, we ask
    // for a name, then persist it globally.
    window.aiEditorSaveDesignFlow = function(scope) {
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({ type: 'ai-editor-save-design-request', scope: scope === 'section' ? 'section' : '' }, window.location.origin);
        }
    };

    window.addEventListener('message', function(e) {
        if (!e.data || e.data.type !== 'ai-editor-design-data') return;
        if (!e.data.ok || !e.data.html) {
            smUI.toast('Click a section on the page first, then save it as a template.');
            return;
        }
        pendingDesignData = { html: e.data.html, css: e.data.css || '' };
        $('#save-design-name').val('');
        $('#save-design-modal').show();
        setTimeout(() => $('#save-design-name').focus(), 50);
    });

    $('#save-design-cancel').on('click', function() {
        $('#save-design-modal').hide();
        pendingDesignData = null;
    });

    $('#save-design-confirm').on('click', function() {
        const name = ($('#save-design-name').val() || '').trim();
        if (!name) {
            $('#save-design-name').focus();
            return;
        }
        if (!pendingDesignData) {
            $('#save-design-modal').hide();
            return;
        }
        const $btn = $(this).prop('disabled', true).text('Saving...');
        $.ajax({
            url: aiSiteEditorData.ajax_url,
            type: 'POST',
            data: {
                action: 'ai_site_importer_save_design',
                name: name,
                html: pendingDesignData.html,
                css: pendingDesignData.css,
                nonce: aiSiteEditorData.nonce
            },
            success: function(resp) {
                $btn.prop('disabled', false).text('Save template');
                if (resp.success) {
                    $('#save-design-modal').hide();
                    pendingDesignData = null;
                    loadMyDesigns();
                } else {
                    smUI.toast(resp.data.message || 'Could not save the template.', { error: true });
                }
            },
            error: function() {
                $btn.prop('disabled', false).text('Save template');
                smUI.toast('The template was not saved: your website could not be reached. Try again.', { error: true });
            }
        });
    });

    // v7.0.0: spotlight mode toggle.
    let spotlightOn = false;
    $('#spotlight-btn').on('click', function() {
        spotlightOn = !spotlightOn;
        $(this).toggleClass('active', spotlightOn);
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-spotlight',
                on: spotlightOn
            }, window.location.origin);
        }
    });

    // v7.0.0: motion effects + sticky controls (Advanced subtab).
    $('#anim-entrance').on('change', function() {
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-set-animation',
                value: $(this).val()
            }, window.location.origin);
        }
    });
    $('#sticky-segmented button').on('click', function() {
        const on = $(this).data('sticky') === 1;
        $('#sticky-segmented button').removeClass('active');
        $(this).addClass('active');
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-set-sticky',
                on: on
            }, window.location.origin);
        }
    });

    // v7.0.0: shape dividers (Style subtab).
    function sendShapeDivider(position) {
        const shape = position === 'top' ? $('#shape-divider-top').val() : $('#shape-divider-bottom').val();
        const color = $('#shape-divider-color').val() || '#ffffff';
        if ($iframe[0].contentWindow) {
            $iframe[0].contentWindow.postMessage({
                type: 'ai-editor-shape-divider',
                position: position,
                shape: shape,
                color: color
            }, window.location.origin);
        }
    }
    $('#shape-divider-top').on('change', function() { sendShapeDivider('top'); });
    $('#shape-divider-bottom').on('change', function() { sendShapeDivider('bottom'); });
    $('#shape-divider-color, #shape-divider-color-picker').on('change input', function() {
        const v = $(this).val();
        $('#shape-divider-color').val(v);
        $('#shape-divider-color-picker').val(v);
    });
    // Recolor existing dividers when the color changes.
    let shapeColorTimer = null;
    $('#shape-divider-color, #shape-divider-color-picker').on('input', function() {
        clearTimeout(shapeColorTimer);
        shapeColorTimer = setTimeout(function() {
            sendShapeDivider('top');
            sendShapeDivider('bottom');
        }, 400);
    });

    $('[data-tab=tab-sections]').one('click',loadMyDesigns);
    const glyph = path => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="'+path+'"/></svg>';
    const icon = {
        add:'M12 4v16M4 12h16',edit:'M4 20l4-1L21 6l-4-4L4 15zM14 5l4 4',
        folder:'M3 6h7l2 2h9v12H3zM3 11h18',
        grid:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        layer:'M2 8l10-5 10 5-10 5zM2 12l10 5 10-5M2 16l10 5 10-5',
        hide:'M3 4h18v16H3zM9 4v16',more:'M5 12h.2M12 12h.2M19 12h.2'
    };
    const $side=$('.ai-editor-sidebar'),$bar=$('.sidebar-tabs');
    const $tools=$('<div id="sm-tools" hidden></div>').appendTo($container);
    const $more=$('<button type="button" class="sm-mini" id="sm-more" aria-expanded="false" aria-controls="sm-tools" title="Page and site tools">Tools</button>').prepend(glyph(icon.grid)).insertBefore('#editor-save-status');
    function toggleTools(open){
        $tools.prop('hidden',!open);$more.attr('aria-expanded',String(open));
    }
    $more.on('click',()=>toggleTools($tools.prop('hidden')));
    $(document).on('pointerdown',e=>{if(!$(e.target).closest('#sm-tools,#sm-more').length)toggleTools(false);});
    $(document).on('keydown',e=>{if(e.key==='Escape'&&!$tools.prop('hidden')){toggleTools(false);$more.trigger('focus');}});
    $(window).on('blur',()=>toggleTools(false));
    function tool(label,callback){
        $('<button type="button"></button>').text(label).on('click',()=>{toggleTools(false);callback();}).appendTo($tools);
    }
    function studioDialog(title){
        const d=$('<dialog class="smx-dialog">').appendTo('body').on('close',()=>d.remove());
        $('<button type="button" class="sm-mini">Done</button>').css('float','right').on('click',()=>d[0].close()).appendTo(d);
        $('<h2>').text(title).appendTo(d);d[0].showModal();return d;
    }
    window.smTool=tool;
    window.smMedia={open:openMedia,toPic:toPic};
    window.smUnsaved=()=>hasUnsavedChanges;
    tool('Show the short guide',startGuide);
    tool('SEO preview',()=>sendToFrame({type:'smx-check'}));
    tool('Widget library',()=>{
        const d=studioDialog('Widget library');
        $('<p>').text('Choose what appears in Add on this browser. Existing pages stay unchanged.').appendTo(d);
        AIS_ELEMENT_CATEGORIES.forEach(c=>{
            const label=$('<label>').appendTo(d);
            $('<input type="checkbox">').prop('checked',!hiddenGroups.has(c.id)).on('change',function(){
                this.checked?hiddenGroups.delete(c.id):hiddenGroups.add(c.id);
                storePref('hidden',[...hiddenGroups]);refreshGroups();
            }).appendTo(label);label.append(document.createTextNode(c.label));
        });
    });
    $tools.append('<strong>Page</strong>');
    $('#editor-mode-toggle').appendTo($tools);
    $('#history-btn,#spotlight-btn,#editor-shortcuts-btn,.header-right a:not(#smwp-safe)').each(function(){
        const $el=$(this).removeClass('ais-pro-only').appendTo($tools);
        if(!$el.find('span').length)$el.append($('<span>').text(this.title.split(' - ')[0]));
        $el.on('click',()=>toggleTools(false));
    });
    $('#navigator-toggle-btn').removeClass('ais-pro-only').html(glyph(icon.layer)).attr('aria-label','Layers');
    $tools.append('<strong>Website</strong>');
    function reveal(){ $container.removeClass('sm-fold');$('#sm-fold').attr('aria-expanded','true'); }
    $bar.find('.ais-pro-only').each(function(){
        const $tab=$(this).hide();
        tool($tab.text(),()=>{applyEditorMode('pro');reveal();$tab.trigger('click');});
    });
    Object.entries(aiSiteEditorData.tools||{}).forEach(([name,url])=>{
        $('<a target="_blank" rel="noopener"></a>').attr('href',url).text(name).append(glyph('M6 18L18 6M7 6h11v11')).appendTo($tools);
    });
    $('.back-btn').attr({'title':'Back to dashboard','aria-label':'Back to dashboard'}).css('font-size',0);
    $('<button type="button" id="sm-fold" class="sm-mini" title="Show or hide editor panel" aria-label="Toggle panel" aria-expanded="true"></button>').html(glyph(icon.hide)).insertAfter('.back-btn').on('click',function(){
        $container.toggleClass('sm-fold');$(this).attr('aria-expanded',String(!$container.hasClass('sm-fold')));
    });
    $bar.find('[data-tab=tab-elements]').prependTo($bar).html(glyph(icon.add)+'Add');
    $bar.find('[data-tab=tab-styles]').html(glyph(icon.edit)+'Edit');
    $bar.find('[data-tab=tab-sections]').html(glyph(icon.folder)+'Sections');
    // Point people from the building-block list to the picture gallery of ready-made sections.
    $('#tab-elements .tab-hint').first().replaceWith('<div class="ais-go-sections"><div><strong>Start with a ready-made section</strong><span>Hero, pricing, reviews, footer and more, with pictures. Drag one onto your page.</span></div><button type="button" class="code-btn is-primary" id="ais-go-sections-btn">Browse sections</button></div>');
    $(document).on('click', '#ais-go-sections-btn', function () { $('[data-tab=tab-sections]').first().trigger('click'); });
    $bar.find('.tab-btn').on('click',reveal);
    $('#tab-sections').prepend($('#my-designs-group'));
    $('#tab-elements .tab-hint').replaceWith('<h2 class="sm-title">Elements</h2>');
    $('#add-elements-search').attr({'placeholder':'Find a widget or section','aria-label':'Search elements'});
    const $cats=$('<div id="sm-filter"></div>').insertBefore('#add-elements-panel');
    [['all','All'],['basic','Basic'],['layout','Layout'],['media','Media'],['content','Content'],['forms','Forms'],['studio','Studio'],['patterns','Quick blocks'],['advanced','Advanced']].forEach(([cat,label])=>{
        $('<button type="button">').attr('data-cat',cat).text(label).toggleClass('on',cat==='all').appendTo($cats);
    });
    function refreshGroups(){
        $cats.children().each(function(){$(this).toggle(!hiddenGroups.has(this.dataset.cat))});
        $cats.children().removeClass('on').first().addClass('on');$('#add-elements-search').val('');renderAddElementsPanel('');
    }
    refreshGroups();
    $cats.on('click','button',function(){
        $cats.children().removeClass('on');$(this).addClass('on');
        $('#add-elements-search').val('');renderAddElementsPanel('');
    });
    $('#styles-no-selection').html('<h2 class="sm-title">Edit the page</h2><p>Select text, an image or a section on the canvas. You can also pick it from Layers.</p><button class="sm-mini" id="sm-find-layer">Open layers</button>');
    $('#sm-find-layer').on('click',()=>toggleNavigatorPanel(true));
    const $quick=$('<div id="sm-quick"><button data-do="copy">Copy style</button><button data-do="paste" disabled>Paste</button><button data-do="design">Save as template</button></div>').insertBefore('#styles-editor-form .sub-tabs');
    const $field=$('<div id="sm-live"><label for="sm-field">Dynamic text</label><select id="sm-field"><option value="">Manual text</option><option value="title">Page title</option><option value="site">Site name</option><option value="tagline">Tagline</option><option value="date">Publish date</option><option value="modified">Last updated</option><option value="year">Current year</option></select></div>').insertBefore('#content-text-row');
    const $effects=$('<div id="sm-effects"><label for="sm-motion">Hover effect</label><select id="sm-motion"><option value="">None</option><option value="lift">Lift</option><option value="grow">Grow</option><option value="shadow">Shadow</option></select><fieldset><legend>Hide on live site</legend></fieldset></div>').prependTo('#subtab-style');
    ['desktop','tablet','mobile'].forEach(key=>$effects.find('fieldset').append('<label><input type="checkbox" value="'+key+'">'+key+'</label>'));
    const $hide=$effects.find('fieldset').attr('id','sm-hide');
    $effects.append('<details id="sm-dates"><summary>Schedule visibility</summary><label for="sm-until">Show through</label><input type="date" id="sm-until"><small>Uses the WordPress time zone. Leave blank to keep showing.</small></details>');
    $('#sm-until').on('change',function(){
        if(!this.validity.valid)return;
        change('until',this.value);
        if(this.value && this.value<aiSiteEditorData.today)notice('This item is hidden on the live page.');
    });
    const $notify=$('<div role="status" id="sm-toast" hidden></div>').appendTo($container);
    let noticeTimer;
    function notice(message){
        $notify.text(message).prop('hidden',false);
        clearTimeout(noticeTimer);noticeTimer=setTimeout(()=>$notify.prop('hidden',true),2300);
    }
    const studioBox=$('<div id="smx-settings" hidden></div>').prependTo('#styles-editor-form');
    const widgetNames=Object.fromEntries(AIS_ELEMENT_REGISTRY.filter(r=>r.category==='studio').map(r=>[r.type.slice(4),r.label]));
    function showWidget(el){
        const info=el.smx;
        studioBox.empty().prop('hidden',true);
        if(!info || !widgetNames[info.kind])return;
        const {kind,id}=info;
        const update=props=>sendToFrame({type:'smx-config',kind,id,props});
        const media=['gallery','slider','portfolio','video'].includes(kind);
        if(!media && !info.cards && kind!=='chart' && !['clock','chat','posts','reviews','prices'].includes(kind))return;
        studioBox.prop('hidden',false).append($('<strong>').text(widgetNames[kind]));
        const action=(text,fn)=>$('<button type="button">').text(text).on('click',fn).appendTo(studioBox);
        if(media)action(kind==='video'?'Choose video':'Choose images',()=>{
            if(!window.wp?.media){notice('WordPress Media Library could not load.');return;}
            const video=kind==='video';
            const frame=wp.media({title:video?'Choose video':'Choose images in display order',library:{type:video?'video':'image'},multiple:!video});
            frame.on('select',()=>{
                const files=frame.state().get('selection').toJSON();
                update({files:files.slice(0,40).map(f=>({id:f.id,url:f.url,src:f.sizes?.large?.url||f.url,alt:f.alt||f.title||'',caption:f.caption||f.title||'',width:f.sizes?.large?.width||f.width,height:f.sizes?.large?.height||f.height}))});
                if(files.length>40)notice('Added the first 40 images.');
            });frame.open();
        });
        if(kind==='reviews'||kind==='prices'){
            action('Add item',()=>update({item:1}));
            if(info.count>1)action('Remove last',()=>update({item:-1}));
        }
        if(['clock','chat','posts'].includes(kind)){
            const input=$('<input>').attr('type',kind==='clock'?'datetime-local':kind==='chat'?'tel':'number').appendTo(studioBox);
            const hint=kind==='clock'?'End time in your local time zone':kind==='chat'?'Country code and number, e.g. 923001234567':'Number of posts (1–12)';
            input.attr('aria-label',hint).val(info.value||'');
            if(kind==='posts')input.attr({min:1,max:12});
            $('<small>').text(hint).appendTo(studioBox);
            action('Apply',()=>{
                let value=String(input.val()).trim();
                if(kind==='chat')value=value.replace(/[+ ()-]/g,'');
                if(!value || !input[0].checkValidity() || (kind==='chat'&&!/^[1-9]\d{6,14}$/.test(value))) {notice('Check the value and try again.');return;}
                if(kind==='clock') value=new Date(value).toISOString();
                update({value});
            });
        }
        if(kind==='chart'){
            const bars=info.ratings.map((n,i)=>$('<input type="range" min="0" max="100">').attr('aria-label','Bar '+(i+1)).val(n).appendTo(studioBox));
            action('Update chart',()=>update({ratings:bars.map(b=>b.val())}));
        }
        if(info.cards||['posts','portfolio','gallery'].includes(kind)){
            if(info.cards){
                action('Duplicate last',()=>update({card:1}));
                if(info.cards>1)action('Remove last',()=>update({card:-1}));
            }
            const grid=$('<div class="smx-fields">').appendTo(studioBox),fields={};
            function field(key,label,values,initial){
                const wrap=$('<label>').text(label).appendTo(grid);
                const el=fields[key]=values?$('<select>'):$('<input type="text" maxlength="800">');
                if(values)values.forEach(v=>el.append($('<option>').val(v).text(v)));
                el.val(info.layout[key]??initial).appendTo(wrap);
            }
            field('mode','Layout',['grid','flow','masonry'],'grid');
            field('wide','Desktop',['auto',1,2,3,4,5,6],3);
            field('mid','Tablet',['auto',1,2,3,4],2);
            field('small','Phone',['auto',1,2],1);
            field('gap','Gap · px',[0,8,16,24,32,48],16);
            field('pad','Padding · px',[0,8,16,24,32,48],0);
            field('effect','Hover',['none','lift'],'none');
            field('batch','Show at once · 0 for all',[0,2,3,4,6,9,12],0);
            if(kind!=='posts')field('tags','Filter labels in order, e.g. Rooms, Food, Rooms',null,'');
            const read=()=>Object.fromEntries(Object.entries(fields).map(([k,v])=>[k,v.val()]));
            const demo=$('<div class="smx-demo" aria-hidden="true">').appendTo(studioBox);
            function preview(){
                const v=read(),n=Number(v.wide)||3;
                demo.empty().css({gridTemplateColumns:'repeat('+n+',1fr)',gap:+v.gap/3,padding:+v.pad/3});
                for(let i=0;i<n*2;i++)$('<i>').css('height',v.mode==='masonry'&&i%2?21:13).appendTo(demo);
            }
            grid.on('change',preview);preview();
            const preset='smx-preset-'+kind;
            action('Apply layout',()=>update({layout:read()}));
            action('Save preset',()=>{try{const {tags,...design}=read();localStorage.setItem(preset,JSON.stringify(design));notice('Layout saved in this browser.')}catch{notice('Browser storage unavailable.')}});
            action('Use preset',()=>{try{const saved=JSON.parse(localStorage.getItem(preset));if(saved)return update({layout:saved})}catch{}notice('Save a preset for this widget first.')});
            $('<small>').text('Filters and Load more appear on the live page.'+(kind==='posts'?' Filters use post categories.':'')).appendTo(studioBox);
        }
    }

    function studioSelection(el){
        showWidget(el);
        if(el.smx && el.source==='insert'){activateTab('tab-styles');reveal();}

        toggleTools(false);
        const st=el.studio || {};
        $field.toggle(!!st.textOnly);
        $('#sm-field').val(st.field||'');
        $('#content-text').prop('readOnly',!!st.field).attr('title',st.field?'Choose Manual text to edit':'');
        $('#sm-motion').val(st.hover||'');
        $('#sm-until').val(st.until||'');
        if(el.source!=='studio')$('#sm-dates').prop('open',!!st.until);
        $hide.toggle(!el.isPage).find('input').each(function(){this.checked=(st.hide||'').split(' ').includes(this.value);});
        $effects.toggle(!el.isPage);$quick.toggle(!el.isPage);
        if(el.source!=='device' && el.source!=='studio' && el.source!=='insert' && window.innerWidth<=760)reveal();
    }
    function change(key,value,text){
        if(selectedElementInfo)sendToFrame({type:'sm-edit',id:selectedElementInfo.aisId,key,value,text});
    }
    $quick.on('click','button',function(){change(this.dataset.do);});
    $('#sm-field').on('change',function(){
        const value=this.value, text=aiSiteEditorData.fields[value]||'';
        if(value && !text){notice('Set this value in WordPress first');this.value=selectedElementInfo.studio.field;return;}
        change('field',value,text);
    });
    $('#sm-motion').on('change',function(){change('hover',this.value);});
    $hide.on('change','input',function(){
        const hidden=$hide.find(':checked').map((i,e)=>e.value).get();
        if(hidden.length===3){this.checked=false;notice('Keep one device visible');return;}
        change('hide',hidden);
    });
    window.addEventListener('message',e=>{
        if(e.origin!==location.origin || e.source!==$iframe[0].contentWindow || !e.data)return;
        if(e.data.type==='sm-bound')notice('Choose Manual text before editing a dynamic field.');
        if(e.data.type==='sm-preview-form')notice('Forms only submit on the live site.');
        if(e.data.type==='sm-copied'){
            $quick.find('[data-do=paste]').prop('disabled',!e.data.ok);
            notice(e.data.ok?'Style copied. Select another element to paste.':'Apply a style before copying.');
        }
    });
    $('#preview-mode-btn').attr('aria-label','Test page').on('click',function(){
        this.setAttribute('aria-pressed',String(previewModeOn));
        if(previewModeOn)notice('Preview on. Click the play button again to edit.');
    });
    $('#navigator-toggle-btn,#sm-find-layer,.view-btn,#preview-mode-btn').on('click',function(){
        if(window.innerWidth<=760 && !$container.hasClass('sm-fold'))$('#sm-fold').trigger('click');
    });
    renderAddElementsPanel('');
    activateTab('tab-elements');
    if(window.innerWidth<=760)$('#sm-fold').trigger('click');


    // v15.6.0: a control whose label only sits next to it is nameless for a
    // screen reader. Take the name from the words a sighted person reads.
    function nameControls(root) {
        const words = el => (el ? el.textContent : '').replace(/\s+/g, ' ').trim();
        const sides = { top: 'top', right: 'right', bottom: 'bottom', left: 'left', tl: 'top left', tr: 'top right', br: 'bottom right', bl: 'bottom left', x: 'sideways', y: 'down', blur: 'blur', spread: 'size' };
        $(root).find('input,select,textarea').each(function() {
            if (this.type === 'hidden' || this.getAttribute('aria-label') || this.getAttribute('aria-labelledby')) return;
            if (this.labels && Array.from(this.labels).some(l => words(l))) return;
            let name = '';
            for (let up = this.parentElement, i = 0; up && i < 5 && !name; up = up.parentElement, i++) {
                name = words(up.querySelector(':scope > label, :scope > .style-label, :scope > span.style-row-label'));
                if (!name && up.classList.contains('style-group')) name = words(up.querySelector('.style-group-title > span, .style-group-header > span, .style-group-title'));
            }
            const side = sides[(this.id.match(/-(top|right|bottom|left|tl|tr|br|bl|x|y|blur|spread)$/) || [])[1]];
            name = [name || this.placeholder || (this.className.match(/(?:typo|global)-([a-z-]+)/) || ['', ''])[1].replace(/-/g, ' '), side].filter(Boolean).join(', ');
            if (this.type === 'color') name += ', colour picker';
            if (this.type === 'range') name += ', slider';
            if (name) this.setAttribute('aria-label', name);
        });
        $(root).find('button').addBack('button').each(function() {
            const text = words(this);
            if (/[a-z0-9]{2}/i.test(text)) return;
            const name = this.getAttribute('aria-label') || this.title || (/close/.test(this.id + this.className) ? 'Close' : '');
            if (name) { this.setAttribute('aria-label', name); this.title = name; }
        });
    }
    nameControls('body');
    // Panels that are drawn later, such as the section list and site styles.
    let naming = null;
    new MutationObserver(() => { clearTimeout(naming); naming = setTimeout(() => nameControls('.ai-editor-container'), 300); })
        .observe($('.sidebar-content')[0] || document.body, { childList: true, subtree: true });
});
