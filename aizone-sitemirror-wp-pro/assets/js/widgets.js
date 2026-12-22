/**
 * AI to WordPress Converter - Front-end widget behaviour
 *
 * Interactive widgets inserted from the Add Elements panel need runtime
 * behaviour on the published page. Accordions and FAQs use native
 * <details>/<summary> and need nothing, but Tabs were shipped as markup
 * only and therefore never worked anywhere.
 *
 * Everything here is delegated from the document, so widgets that are
 * added, duplicated or pasted in later work without re-initialising.
 *
 * By Imran Khadim - https://imrankhadim.com
 */
(function () {
    'use strict';

    // The buttons or panels of this tab set only, not of tabs nested inside it.
    function own(group, selector) {
        return Array.prototype.filter.call(group.querySelectorAll(selector), function (el) {
            return el.closest('.ais-el-tabs') === group;
        });
    }

    function activateTab(button) {
        var group = button.closest('.ais-el-tabs');
        if (!group) return;

        var targetId = button.getAttribute('data-tab-target');
        if (!targetId) return;

        var buttons = own(group, '.ais-tab-btn');
        var panels = own(group, '.ais-tab-panel');
        // Fall back to position if the id was edited away.
        var panel = panels.filter(function (p) { return p.id === targetId; })[0] || panels[buttons.indexOf(button)];

        buttons.forEach(function (btn) {
            var on = btn === button;
            btn.classList.toggle('active', on);
            btn.style.borderBottom = on ? '2px solid var(--ais-color-primary, #f97316)' : '2px solid transparent';
            btn.style.color = on ? '' : '#6b7280';
            if (btn.hasAttribute('role')) {
                btn.setAttribute('aria-selected', String(on));
                btn.tabIndex = on ? 0 : -1;
            }
        });

        panels.forEach(function (p) {
            p.style.display = p === panel ? '' : 'none';
        });
    }

    // Screen reader and arrow key support, added on the live page only so
    // nothing extra is ever saved from the editor.
    if (location.search.indexOf('ai_site_edit_mode') === -1) {
        document.querySelectorAll('.ais-el-tabs').forEach(function (group) {
            var nav = own(group, '.ais-tabs-nav')[0];
            var panels = own(group, '.ais-tab-panel');
            if (nav) nav.setAttribute('role', 'tablist');
            own(group, '.ais-tab-btn').forEach(function (btn, i) {
                var on = btn.classList.contains('active');
                btn.setAttribute('role', 'tab');
                btn.setAttribute('aria-selected', String(on));
                btn.tabIndex = on ? 0 : -1;
                if (panels[i]) panels[i].setAttribute('role', 'tabpanel');
            });
        });

        document.addEventListener('keydown', function (e) {
            var button = e.target.closest ? e.target.closest('.ais-tab-btn[role="tab"]') : null;
            var step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
            var group = button && button.closest('.ais-el-tabs');
            if (!group || !step) return;
            if (getComputedStyle(group).direction === 'rtl') step = -step;
            var buttons = own(group, '.ais-tab-btn');
            var next = buttons[(buttons.indexOf(button) + step + buttons.length) % buttons.length];
            e.preventDefault();
            next.focus();
            activateTab(next);
        });
    }

    document.addEventListener('click', function (e) {
        var button = e.target.closest ? e.target.closest('.ais-tab-btn') : null;
        if (!button) return;

        // Inside the visual editor the click belongs to the editor, which
        // manages its own preview mode.
        if (document.body.classList.contains('ais-editing') && !document.body.classList.contains('ais-preview-mode')) {
            return;
        }

        e.preventDefault();
        activateTab(button);
    });

    // Accordions/FAQ use native <details>. Nothing to wire up, but make sure
    // only one item in a group stays open when marked as exclusive.
    document.addEventListener('toggle', function (e) {
        var item = e.target;
        if (!item.matches || !item.matches('details.ais-accordion-item[open]')) return;

        var group = item.closest('.ais-el-accordion');
        if (!group || group.getAttribute('data-ais-accordion-exclusive') !== 'true') return;

        group.querySelectorAll('details.ais-accordion-item[open]').forEach(function (other) {
            if (other !== item) other.open = false;
        });
    }, true);
})();
