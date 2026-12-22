/**
 * v15.9.0: puts translated words in the editor. Loaded only when a translation
 * exists. It looks at the editor's own controls, never at the page being edited.
 */
(function () {
    'use strict';
    const T = window.smwpTexts;
    if (!T) return;
    // "Goes to: " + address: the first part is translated, the rest is a value.
    const starts = Object.keys(T).filter(k => /[:,]$/.test(k)).sort((a, b) => b.length - a.length);
    const SKIP = 'script,style,textarea,code,pre,#editor-page-switcher,#smc-page,#sm-if-add,.sm-chip,.navigator-tree,.ais-sec__card-name,.ais-used,[data-no-texts]';
    // On the editor screens only the editor; on the other SiteMirror screens the whole content.
    const ROOTS = (document.querySelector('.ai-editor-container,.smc-app') || window.parent !== window ? '' : '#wpbody-content,') + '.ai-editor-container,.smc-app,dialog,.sm-toast,.sm-guide,.ai-modal,.ai-editor-ui,#smc-tip,.smx-dialog';
    const ATTRS = ['title', 'placeholder', 'aria-label', 'label', 'alt'];

    function say(text) {
        const t = text.trim().replace(/\s+/g, ' ');
        if (!t) return null;
        let out = Object.prototype.hasOwnProperty.call(T, t) ? T[t] : null;
        if (out === null) {
            const s = starts.find(k => t.startsWith(k));
            if (s) out = T[s] + t.slice(s.length);
        }
        if (out === null && t.includes(', ')) {
            // "Space above, on computer": two texts in one line.
            const parts = t.split(', '), said = parts.map(p => Object.prototype.hasOwnProperty.call(T, p) ? T[p] : p);
            if (parts.length === 2 && said.every((p, i) => p !== parts[i])) out = said.join(T[','] || ', ');
        }
        return out === null || out === t ? null : text.replace(/\S[\s\S]*\S|\S/, () => out);
    }
    function words(node) {
        if (node.parentElement && node.parentElement.closest(SKIP)) return;
        const v = say(node.nodeValue);
        if (v !== null) node.nodeValue = v;
    }
    function element(el) {
        if (el.closest(SKIP)) return;
        ATTRS.forEach(a => { const v = el.hasAttribute(a) && say(el.getAttribute(a)); if (v) el.setAttribute(a, v); });
    }
    function all(root) {
        if (root.nodeType === 3) { if (root.parentElement && root.parentElement.closest(ROOTS)) words(root); return; }
        if (root.nodeType !== 1) return;
        const tops = root.closest(ROOTS) ? [root] : Array.from(root.querySelectorAll(ROOTS));
        tops.forEach(top => {
            element(top);
            top.querySelectorAll('*').forEach(element);
            const w = document.createTreeWalker(top, NodeFilter.SHOW_TEXT), list = [];
            while (w.nextNode()) list.push(w.currentNode);
            list.forEach(words);
        });
    }
    all(document.body);
    new MutationObserver(list => list.forEach(m => {
        if (m.type === 'childList') m.addedNodes.forEach(all);
        else if (m.type === 'characterData') all(m.target);
        else if (m.target.closest(ROOTS)) element(m.target);
    })).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });
})();
