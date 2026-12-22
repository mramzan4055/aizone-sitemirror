/**
 * AI to WordPress Converter - front-end form behaviour (v6.7.0).
 *
 * Intercepts every form[data-ais-form] on the page, validates it, submits
 * it via AJAX and shows an inline success/error message. No page reload.
 */
(function () {
    'use strict';

    function statusEl(form) {
        // A form may carry its own status line near the button; that one comes last.
        const all = form.querySelectorAll('.ais-form-status');
        let el = all[all.length - 1];
        if (!el) {
            el = document.createElement('div');
            el.className = 'ais-form-status';
            el.setAttribute('role', 'status');
            form.appendChild(el);
        } else if (all.length === 1) {
            // The added line starts above the fields; a message belongs under the button.
            const button = form.querySelector('button[type="submit"], input[type="submit"]');
            if (button && (el.compareDocumentPosition(button) & Node.DOCUMENT_POSITION_FOLLOWING)) form.appendChild(el);
        }
        return el;
    }

    function showStatus(form, ok, message) {
        const el = statusEl(form);
        el.className = 'ais-form-status' + (ok ? ' ais-form-status--ok' : ' ais-form-status--err');
        el.textContent = message;
        el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function validate(form) {
        const bad = [];
        form.querySelectorAll('[required]').forEach(function (field) {
            const v = (field.value || '').trim();
            field.classList.remove('ais-field-error');
            if (!v) {
                field.classList.add('ais-field-error');
                bad.push(field);
            } else if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
                field.classList.add('ais-field-error');
                bad.push(field);
            }
        });
        // Clear the error highlight as the user fixes the field.
        form.querySelectorAll('.ais-field-error').forEach(function (field) {
            field.addEventListener('input', function h() {
                field.classList.remove('ais-field-error');
                field.removeEventListener('input', h);
            });
        });
        return bad;
    }

    function onSubmit(e) {
        const form = e.target;
        if (!form || !form.matches || !form.matches('form[data-ais-form]')) return;
        // The page's own validation has already refused this submit and shown why.
        if (e.defaultPrevented) return;
        e.preventDefault();

        const btn = form.querySelector('button[type="submit"], input[type="submit"]');
        const bad = validate(form);
        if (bad.length) {
            showStatus(form, false, bad[0].type === 'email' && bad[0].value.trim()
                ? 'Please enter a valid email address.'
                : 'Please fill in the highlighted fields.');
            bad[0].focus();
            return;
        }

        const data = new FormData(form);
        data.append('action', 'ais_submit_form');
        // Booking sections keep their time buttons outside the form.
        const card = form.closest('.ais-s-booking__card');
        const picked = card && card.querySelector('.ais-s-booking__slot--sel');
        if (picked) data.set('ais_time', picked.textContent.trim());

        if (btn) {
            btn.disabled = true;
            btn.dataset.aisLabel = btn.tagName === 'INPUT' ? btn.value : btn.innerHTML;
            const sending = (window.AISForms && window.AISForms.sending) || 'Sending...';
            if (btn.tagName === 'INPUT') btn.value = sending; else btn.innerHTML = sending;
        }
        showStatus(form, true, '');
        statusEl(form).classList.add('ais-form-status--busy');

        const send = function () {
            return fetch((window.AISForms && window.AISForms.ajaxurl) || '/wp-admin/admin-ajax.php', {
                method: 'POST',
                body: data,
                credentials: 'same-origin'
            }).then(function (r) { return r.json(); });
        };
        send()
            .then(function (res) {
                // Cached pages can carry an expired token: retry once with the fresh one.
                if (!res || res.success || !res.data || !res.data.nonce) return res;
                data.set('ais_form_nonce', res.data.nonce);
                const field = form.querySelector('input[name="ais_form_nonce"]');
                if (field) field.value = res.data.nonce;
                return send();
            })
            .then(function (res) {
                if (res && res.success) {
                    showStatus(form, true, res.data && res.data.message ? res.data.message : 'Sent.');
                    form.querySelectorAll('input[type="text"], input[type="email"], input[type="tel"], input[type="url"], textarea').forEach(function (f) {
                        if (f.type !== 'hidden') f.value = '';
                    });
                } else {
                    showStatus(form, false, (res && res.data && res.data.message) ||
                        ((window.AISForms && window.AISForms.error) || 'Something went wrong. Please try again.'));
                }
            })
            .catch(function () {
                showStatus(form, false, (window.AISForms && window.AISForms.error) || 'Something went wrong. Please try again.');
            })
            .finally(function () {
                if (btn) {
                    btn.disabled = false;
                    if (btn.tagName === 'INPUT') btn.value = btn.dataset.aisLabel; else btn.innerHTML = btn.dataset.aisLabel;
                }
                const st = statusEl(form);
                st.classList.remove('ais-form-status--busy');
            });
    }

    document.addEventListener('click', function (e) {
        const target = e.composedPath ? e.composedPath()[0] : e.target;
        const slot = target && target.closest ? target.closest('.ais-s-booking__slot') : null;
        if (!slot) return;
        slot.parentElement.querySelectorAll('.ais-s-booking__slot').forEach(function (b) {
            b.classList.toggle('ais-s-booking__slot--sel', b === slot);
            b.setAttribute('aria-pressed', b === slot ? 'true' : 'false');
        });
    });

    // Popups render in shadow trees, whose submit events never reach the document.
    const bound = [];
    function bind(root) {
        if (!root || bound.indexOf(root) !== -1) return;
        bound.push(root);
        root.addEventListener('submit', onSubmit);
    }
    bind(document);
    (window.aisShadowRoots || []).forEach(bind);
    document.addEventListener('ais-shadow-root', function (e) { bind(e.detail); });
})();
