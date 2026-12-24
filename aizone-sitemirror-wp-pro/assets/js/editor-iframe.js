(function() {
    // This file is only valid inside the visual editor iframe. Old imports
    // could retain this script in their saved <head>; fail closed so a public
    // visitor can never activate editing, selection, or link interception.
    const editorParams = new URLSearchParams(window.location.search);
    if (editorParams.get('ai_site_edit_mode') !== '1' || window.self === window.top) {
        return;
    }

    // v6.5.1: the script tag was sometimes saved into page markup more than
    // once, which initialised the whole editor twice (double listeners,
    // double saves). The first copy wins; the rest stand down.
    if (window.__aisEditorIframeLoaded) {
        return;
    }
    window.__aisEditorIframeLoaded = true;

    // Wait for the DOM to be ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }

    let selectedElement = null;
    let floatingMenu = null;
    // v7.0.0: right-click target. The context menu acts on the element under
    // the cursor WITHOUT changing the visual selection (per user request
    // 2026-09-30: right-click should not select).
    let contextMenuTarget = null;

    // ------------------------------------------------------------------
    // Stable ID system (Foundation)
    //
    // Older imported pages have no editor metadata at all. Rather than
    // rewriting HTML server-side (which would risk mangling "Exact Copy
    // Mode" pages), every element the editor cares about gets a stable
    // data-ais-id / data-ais-type assigned client-side the first time the
    // editor opens. Because these are real DOM attributes, they are
    // persisted for free the next time the page is saved - no separate
    // migration step or schema-version bookkeeping is needed.
    // ------------------------------------------------------------------
    // v15.7.0: counting starts at a random place. Every page used to start at 1,
    // so a shared header from one page and a section of another had the same
    // id, and a style given to one also changed the other.
    let aisIdCounter = Math.pow(36, 5) + Math.floor(Math.random() * Math.pow(36, 5) * 30);

    function nextAisId() {
        aisIdCounter += 1;
        return 'ais-' + aisIdCounter.toString(36);
    }

    // Container-like types recurse into children when building the
    // Navigator tree; "leaf" types (heading, button, image, icon, ...)
    // do not - this keeps the tree human-sized instead of mirroring every
    // raw DOM node (inline <strong>/<span> inside a paragraph, etc).
    const AIS_CONTAINER_TYPES = ['section', 'container', 'row-1', 'row-2', 'row-3', 'column', 'list', 'table', 'form', 'group'];

    function isAisContainerType(type) {
        return AIS_CONTAINER_TYPES.indexOf(type) !== -1;
    }

    function isLikelyButton(el) {
        if (el.tagName !== 'A') return false;
        const cls = (el.className || '').toString().toLowerCase();
        if (cls.indexOf('btn') !== -1 || cls.indexOf('button') !== -1) return true;
        const computed = window.getComputedStyle(el);
        return (computed.display === 'inline-block' || computed.display === 'block') &&
            computed.backgroundColor && computed.backgroundColor !== 'rgba(0, 0, 0, 0)' && computed.backgroundColor !== 'transparent';
    }

    function inferAisType(el) {
        const existing = el.getAttribute('data-ais-type');
        if (existing) return existing;

        // Absorb the one pre-existing type-tagging precedent used for icons.
        if (el.getAttribute('data-ai-type') === 'icon') return 'icon';

        const tag = el.tagName;
        if (el.classList.contains('ai-icon-badge') || isSvgEl(el)) return 'icon';
        if (tag === 'IMG') return 'image';
        if (/^H[1-6]$/.test(tag)) return 'heading';
        if (tag === 'P') return 'text';
        if (tag === 'BUTTON') return 'button';
        if (tag === 'A') return isLikelyButton(el) ? 'button' : 'link';
        if (tag === 'UL' || tag === 'OL') return 'list';
        if (tag === 'TABLE') return 'table';
        if (tag === 'IFRAME') return 'iframe';
        if (tag === 'VIDEO') return 'video';
        if (tag === 'AUDIO') return 'audio';
        if (tag === 'FORM') return 'form';
        if (tag === 'HR') return 'divider';
        if (['SECTION', 'HEADER', 'FOOTER', 'NAV', 'MAIN', 'ARTICLE', 'ASIDE'].indexOf(tag) !== -1) return 'section';
        if (el.classList.contains('ai-column')) return 'column';
        if (el.classList.contains('ai-container') || el.classList.contains('ais-el-container')) return 'container';
        if (tag === 'DIV' || tag === 'SPAN') {
            return el.children.length > 0 ? 'container' : 'block';
        }
        return 'block';
    }

    function ensureAisId(el) {
        // v6.5.1: the <body> is the Page node - selectable for page-level
        // styling, but never draggable, deletable, duplicable, or movable.
        if (el === document.body) {
            if (!el.getAttribute('data-ais-id')) {
                el.setAttribute('data-ais-id', 'ais-page');
            }
            el.setAttribute('data-ais-type', 'page');
            el.draggable = false;
            return el.getAttribute('data-ais-id');
        }
        if (!el.getAttribute('data-ais-id')) {
            el.setAttribute('data-ais-id', nextAisId());
        }
        if (!el.getAttribute('data-ais-type')) {
            el.setAttribute('data-ais-type', inferAisType(el));
        }
        // Every editor-managed element is draggable by default; locked
        // elements and anything mid inline-edit opt back out (see
        // setElementLocked / enableInlineEditing / disableInlineEditing).
        // A <summary> is never draggable: dragging it would tear the
        // disclosure widget apart - move the <details> instead.
        el.draggable = el.tagName !== 'SUMMARY' && el.getAttribute('data-ais-locked') !== '1';
        return el.getAttribute('data-ais-id');
    }

    /**
     * v6.5.1: is this the Page node (<body>)? Structural operations
     * (delete, duplicate, move, drag) refuse it; styling is allowed.
     */
    function isPageNode(el) {
        return !!el && el === document.body;
    }

    function refusePageStructure(action) {
        window.parent.postMessage({
            type: 'ai-editor-action-refused',
            action: action,
            reason: 'page-node'
        }, window.location.origin);
    }

    /**
     * v15.7.0: two parts of the page with one id (see aisIdCounter). The page's
     * own part gets a new id and a copy of the rules, so it looks the same.
     */
    function separateSharedIds() {
        const first = {};
        const nodes = Array.from(document.body.querySelectorAll('[data-ais-id]'));
        // Shared parts keep their ids: other pages use them too.
        const shared = n => !!n.closest('[data-ais-part],[data-ais-global]');
        nodes.filter(shared).concat(nodes.filter(n => !shared(n))).forEach(n => {
            const id = n.getAttribute('data-ais-id');
            if (!first[id]) { first[id] = n; return; }
            if (shared(n)) return;
            const fresh = nextAisId();
            n.setAttribute('data-ais-id', fresh);
            const sheet = getResponsiveStyleEl().sheet;
            const copy = (list, host) => Array.from(list).forEach(rule => {
                if (rule.type === CSSRule.MEDIA_RULE) { copy(rule.cssRules, rule); return; }
                if (rule.type !== CSSRule.STYLE_RULE) return;
                ['', ':hover'].forEach(h => {
                    if (rule.selectorText === '[data-ais-id="' + id + '"]' + h) {
                        // Before the tablet and phone rules, or they would stop working.
                        const media = Array.from(host.cssRules).findIndex(x => x.type === CSSRule.MEDIA_RULE);
                        host.insertRule('[data-ais-id="' + fresh + '"]' + h + '{' + rule.style.cssText + '}', media === -1 ? host.cssRules.length : media);
                    }
                });
            });
            if (sheet) copy(sheet.cssRules, sheet);
        });
    }

    function hydrateStableIds(root) {
        const startEl = root || document.body;
        // Track the highest existing numeric suffix so newly generated IDs
        // never collide with ones already saved on a previous edit.
        startEl.querySelectorAll('[data-ais-id]').forEach(el => {
            const match = /^ais-([a-z0-9]+)$/.exec(el.getAttribute('data-ais-id') || '');
            if (match) {
                const n = parseInt(match[1], 36);
                if (!isNaN(n) && n > aisIdCounter) aisIdCounter = n;
            }
        });

        function walk(el) {
            if (!el || el.nodeType !== 1) return;
            if (isEditorUI(el) || ['SCRIPT', 'STYLE', 'NOSCRIPT'].indexOf(el.tagName) !== -1) return;

            ensureAisId(el);
            const type = el.getAttribute('data-ais-type');

            if (isAisContainerType(type) || el === startEl) {
                Array.from(el.children).forEach(walk);
            }
        }

        if (startEl === document.body) {
            ensureAisId(document.body);
            Array.from(document.body.children).forEach(walk);
        } else {
            walk(startEl);
        }
    }

    // ------------------------------------------------------------------
    // Navigator / Layers (Feature 1)
    // ------------------------------------------------------------------
    function findByAisId(id) {
        if (!id) return null;
        const safe = (window.CSS && CSS.escape) ? CSS.escape(id) : String(id).replace(/[^a-zA-Z0-9_-]/g, '\\$&');
        return document.querySelector('[data-ais-id="' + safe + '"]');
    }

    /**
     * A short human label for an element: the tag, plus whichever of its id
     * or first real class actually identifies it in the page.
     */
    function describeNode(el) {
        const tag = el.tagName.toLowerCase();

        const id = el.getAttribute('id');
        if (id) return tag + '#' + id;

        const cls = (el.getAttribute('class') || '')
            .split(/\s+/)
            .filter(c => c && c.indexOf('ai-editor-') !== 0 && c.indexOf('ais-') !== 0)[0];

        return cls ? tag + '.' + cls : tag;
    }

    /**
     * Every ancestor of an element, outermost first, ending with the element.
     *
     * This is what makes a container selectable at all. A click can only ever
     * land on the deepest node under the pointer, so without a chain to climb
     * the only way to reach a section was to press "select parent" once per
     * level and guess when to stop.
     */
    function ancestorChain(el) {
        const chain = [];
        let node = el;

        while (node && node.nodeType === 1 && node !== document.body && node.tagName !== 'HTML') {
            if (!isEditorUI(node)) {
                chain.unshift({
                    aisId: ensureAisId(node),
                    label: describeNode(node),
                    tag: node.tagName.toLowerCase()
                });
            }
            node = node.parentElement;
        }

        return chain;
    }

    /**
     * Bring an element into view without the smooth-scroll lurch that made
     * stepping up through parents feel unreliable.
     */
    function revealElement(el) {
        if (!el || !el.getBoundingClientRect) return;

        const box = el.getBoundingClientRect();
        const tall = box.height > window.innerHeight;
        const visible = box.top >= 0 && box.bottom <= window.innerHeight;
        if (visible || (tall && box.top <= 0 && box.bottom >= 0)) return;

        el.scrollIntoView({ block: tall ? 'start' : 'center' });
    }

    function isLockedOrInsideLocked(el) {
        let current = el;
        while (current && current !== document.body) {
            if (current.getAttribute && current.getAttribute('data-ais-locked') === '1') return true;
            current = current.parentElement;
        }
        return false;
    }

    function isElementHidden(el) {
        return el.getAttribute('data-ais-hidden') === '1';
    }

    function setElementHidden(el, hidden) {
        if (hidden) {
            if (!el.hasAttribute('data-ais-prev-display')) {
                el.setAttribute('data-ais-prev-display', el.style.display || '');
            }
            el.setAttribute('data-ais-hidden', '1');
            el.style.setProperty('display', 'none', 'important');
        } else {
            el.removeAttribute('data-ais-hidden');
            const prev = el.getAttribute('data-ais-prev-display') || '';
            if (prev) {
                el.style.display = prev;
            } else {
                el.style.removeProperty('display');
            }
            el.removeAttribute('data-ais-prev-display');
        }
    }

    function setElementLocked(el, locked) {
        if (locked) {
            el.setAttribute('data-ais-locked', '1');
            el.classList.add('ai-editor-locked');
            el.draggable = false;
            if (selectedElement === el) deselectElement();
        } else {
            el.removeAttribute('data-ais-locked');
            el.classList.remove('ai-editor-locked');
            el.draggable = true;
        }
    }

    function renameElement(el, label) {
        const trimmed = (label || '').toString().trim();
        if (trimmed) {
            el.setAttribute('data-ais-label', trimmed);
        } else {
            el.removeAttribute('data-ais-label');
        }
    }

    function humanize(str) {
        return str.replace(/[-_]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase()).trim();
    }

    function truncateLabel(text, max) {
        return text.length > max ? text.slice(0, max - 1).trim() + '…' : text;
    }

    function firstMeaningfulClass(el) {
        const raw = (el.className && el.className.toString) ? el.className.toString() : '';
        const classes = raw.split(/\s+/).filter(Boolean);
        return classes.find(c => !/^ai-|^ais-/.test(c)) || '';
    }

    const AIS_TYPE_LABELS = {
        section: 'Section', container: 'Container', 'row-1': 'Row', 'row-2': 'Row', 'row-3': 'Row',
        column: 'Column', heading: 'Heading', text: 'Paragraph', button: 'Button', link: 'Link',
        image: 'Image', icon: 'Icon', list: 'List', table: 'Table', form: 'Form', video: 'Video',
        audio: 'Audio', iframe: 'Iframe', divider: 'Divider', block: 'Block', group: 'Group', spacer: 'Spacer'
    };

    function autoLabel(el) {
        const explicit = el.getAttribute('data-ais-label');
        if (explicit) return explicit;

        const type = el.getAttribute('data-ais-type') || 'block';

        if (type === 'section') {
            if (el.tagName === 'HEADER') return 'Header';
            if (el.tagName === 'FOOTER') return 'Footer';
            if (el.tagName === 'NAV') return 'Navigation';
            if (el.tagName === 'MAIN') return 'Main Content';
            if (el.id) return humanize(el.id);
            const cls = firstMeaningfulClass(el);
            if (cls) return humanize(cls);
            return 'Section';
        }

        if (type === 'heading' || type === 'text' || type === 'button' || type === 'link') {
            const text = (el.textContent || '').replace(/\s+/g, ' ').trim();
            if (text) return truncateLabel(text, type === 'text' ? 40 : 28);
        }

        if (el.id) return humanize(el.id);

        return AIS_TYPE_LABELS[type] || (el.tagName.charAt(0) + el.tagName.slice(1).toLowerCase());
    }

    function buildNavigatorNode(el) {
        const childNodes = Array.from(el.children).filter(c => c.hasAttribute && c.hasAttribute('data-ais-id'));
        return {
            id: el.getAttribute('data-ais-id'),
            type: el.getAttribute('data-ais-type') || 'block',
            tag: el.tagName,
            label: autoLabel(el),
            hidden: isElementHidden(el),
            locked: el.getAttribute('data-ais-locked') === '1',
            children: childNodes.map(buildNavigatorNode)
        };
    }

    function buildNavigatorTree() {
        const children = Array.from(document.body.children)
            .filter(el => !isEditorUI(el) && el.hasAttribute && el.hasAttribute('data-ais-id'))
            .map(buildNavigatorNode);
        // v6.5.1: the Page node sits above everything - one click selects
        // <body> for page-level styling. Structural actions on it are
        // refused in the ai-editor-navigator-action handler.
        return [{
            id: ensureAisId(document.body),
            type: 'page',
            tag: 'BODY',
            label: 'Page',
            hidden: false,
            locked: false,
            children: children
        }];
    }

    // ------------------------------------------------------------------
    // Dropdown & mega menus
    //
    // A mega menu is invisible until it is hovered or clicked, and the editor
    // blocks both of those so links do not navigate away mid-edit. The result
    // was a panel nobody could ever reach: its text, links and images were
    // effectively uneditable.
    //
    // These panels are found, listed for the Navigator, and can be pinned
    // open. Pinning is a pure editor affordance - the attribute that drives
    // it is stripped on save, so nothing about it reaches the live page.
    // ------------------------------------------------------------------
    const MENU_OPEN_ATTR = 'data-ais-menu-open';

    const MENU_PANEL_SELECTOR = [
        '.dropdown-menu', '.sub-menu', '.submenu', '.mega-menu', '.megamenu',
        '[class*="dropdown"]', '[class*="sub-menu"]', '[class*="submenu"]',
        '[class*="mega"]', '[class*="flyout"]',
        'li > ul', 'li > div', 'nav ul ul'
    ].join(',');

    const MENU_CONTEXT_SELECTOR = 'li, nav, header, [role="navigation"], [class*="menu"], [class*="nav"], [data-ais-part]';

    /**
     * The stylesheet that forces a pinned panel into view.
     *
     * Position is deliberately left alone: a mega panel is usually absolutely
     * positioned, and forcing it static would shove the rest of the page down.
     * Overlaying is also how it behaves on the live site, so what you edit is
     * what visitors see.
     */
    function ensureMenuOpenStyle() {
        if (document.getElementById('ais-menu-open-style')) return;

        const style = document.createElement('style');
        style.id = 'ais-menu-open-style';
        style.textContent =
            '[' + MENU_OPEN_ATTR + '="1"]{' +
                'display:block !important;' +
                'visibility:visible !important;' +
                'opacity:1 !important;' +
                'max-height:none !important;' +
                'height:auto !important;' +
                'overflow:visible !important;' +
                'transform:none !important;' +
                'clip:auto !important;' +
                'clip-path:none !important;' +
                'pointer-events:auto !important;' +
                'z-index:9990 !important;' +
            '}' +
            '[' + MENU_OPEN_ATTR + '="1"]{outline:2px solid rgba(23,99,235,.55);outline-offset:-2px;}';

        (document.head || document.documentElement).appendChild(style);
    }

    function isPanelHidden(el) {
        const cs = window.getComputedStyle(el);
        if (cs.display === 'none') return true;
        if (cs.visibility === 'hidden' || cs.visibility === 'collapse') return true;
        if (parseFloat(cs.opacity) === 0) return true;
        if (cs.maxHeight === '0px') return true;

        const rect = el.getBoundingClientRect();
        return rect.width === 0 || rect.height === 0;
    }

    /**
     * The visible text that opens this panel, used as its label in the list.
     */
    function menuPanelLabel(panel) {
        const host = panel.closest('li') || panel.parentElement;

        if (host) {
            // The trigger is the first link or button that is not inside the
            // panel itself.
            const triggers = host.querySelectorAll('a,button,summary,span');
            for (let i = 0; i < triggers.length; i++) {
                if (panel.contains(triggers[i])) continue;
                const text = (triggers[i].textContent || '').trim();
                if (text) return text.length > 34 ? text.slice(0, 34) + '...' : text;
            }
        }

        const cls = (panel.className || '').toString().trim().split(/\s+/)[0];
        return cls || panel.tagName.toLowerCase();
    }

    function isMenuPanel(el) {
        if (!el || isEditorUI(el)) return false;
        if (el.tagName === 'SCRIPT' || el.tagName === 'STYLE') return false;

        // Already pinned open by the editor - keep it listed.
        if (el.getAttribute(MENU_OPEN_ATTR) === '1') return true;

        // Must sit in something menu-shaped, or every hidden modal on the
        // page would show up in the menu list.
        const context = el.parentElement && el.parentElement.closest(MENU_CONTEXT_SELECTOR);
        if (!context) return false;

        // Must actually hold navigation content.
        if (!el.querySelector('a,button')) return false;

        // A panel inside another listed panel is part of that one.
        const outer = el.parentElement && el.parentElement.closest('[' + MENU_OPEN_ATTR + ']');
        if (outer) return false;

        return isPanelHidden(el);
    }

    // Detection reads computed styles and layout boxes, which forces a reflow
    // per element. The result is cached and only rebuilt when the structure
    // actually changes, because selecting an element must stay instant.
    let menuPanelCache = null;

    function invalidateMenuPanels() {
        menuPanelCache = null;
    }

    // Upper bound on how many candidates are measured, so a page with
    // thousands of "li > div" nodes cannot stall the editor.
    const MENU_SCAN_LIMIT = 400;

    function collectMenuPanels() {
        if (menuPanelCache) return menuPanelCache;

        const seen = [];
        const nodes = document.querySelectorAll(MENU_PANEL_SELECTOR);
        const limit = Math.min(nodes.length, MENU_SCAN_LIMIT);

        for (let i = 0; i < limit; i++) {
            const el = nodes[i];
            if (!isMenuPanel(el)) continue;

            // Skip a panel wrapped in one already collected.
            let nested = false;
            for (let j = 0; j < seen.length; j++) {
                if (seen[j].contains(el)) { nested = true; break; }
            }
            if (nested) continue;

            seen.push(el);
        }

        menuPanelCache = seen;
        return seen;
    }

    function describeMenuPanels() {
        return collectMenuPanels().map(el => ({
            id: ensureAisId(el),
            label: menuPanelLabel(el),
            items: el.querySelectorAll('a').length,
            open: el.getAttribute(MENU_OPEN_ATTR) === '1'
        }));
    }

    function setMenuPanelOpen(aisId, open) {
        const el = document.querySelector('[data-ais-id="' + aisId + '"]');
        if (!el) return false;

        ensureMenuOpenStyle();

        if (open) {
            el.setAttribute(MENU_OPEN_ATTR, '1');
        } else {
            el.removeAttribute(MENU_OPEN_ATTR);
        }

        // Opening one panel can reveal another nested inside it.
        invalidateMenuPanels();

        return true;
    }

    function setAllMenuPanelsOpen(open) {
        if (open) {
            collectMenuPanels().forEach(el => setMenuPanelOpen(ensureAisId(el), true));
            return;
        }

        document.querySelectorAll('[' + MENU_OPEN_ATTR + ']').forEach(el => {
            el.removeAttribute(MENU_OPEN_ATTR);
        });

        invalidateMenuPanels();
    }

    /**
     * Add one more entry to a menu by copying the last one, so the new item
     * inherits every class and wrapper the design depends on.
     */
    function addMenuItem(aisId) {
        const panel = document.querySelector('[data-ais-id="' + aisId + '"]');
        if (!panel) return false;

        // The list that actually holds the items: prefer a real <ul>.
        const list = panel.matches('ul') ? panel : (panel.querySelector('ul') || panel);
        const items = Array.prototype.slice.call(list.children).filter(child => {
            return child.querySelector ? (child.querySelector('a') || child.tagName === 'A') : false;
        });

        if (!items.length) return false;

        pushHistory();

        const clone = items[items.length - 1].cloneNode(true);
        clone.removeAttribute('data-ais-id');
        clone.querySelectorAll('[data-ais-id]').forEach(n => n.removeAttribute('data-ais-id'));

        const link = clone.matches('a') ? clone : clone.querySelector('a');
        if (link) {
            link.textContent = 'New item';
            link.setAttribute('href', '#');
        }

        list.appendChild(clone);
        hydrateStableIds(clone);
        updateNavigator();
        selectElement(link || clone, 'insert');

        return true;
    }

    /**
     * Which pinned or detected panel an element belongs to, for the notice
     * shown above the style controls.
     */
    function menuPanelOf(element) {
        if (!element || !element.closest) return null;

        const panels = collectMenuPanels();
        for (let i = 0; i < panels.length; i++) {
            if (panels[i] === element || panels[i].contains(element)) {
                return {
                    id: ensureAisId(panels[i]),
                    label: menuPanelLabel(panels[i]),
                    open: panels[i].getAttribute(MENU_OPEN_ATTR) === '1'
                };
            }
        }

        return null;
    }

    function sendMenuPanels() {
        window.parent.postMessage({
            type: 'ai-editor-menu-panels',
            panels: describeMenuPanels()
        }, window.location.origin);
    }

    let smLayersOpen=false, smLayerFrame=0;
    // An empty page says what to do instead of showing a white sheet.
    function showEmptyHint() {
        const old = document.getElementById('ai-editor-empty');
        const filled = Array.from(document.body.children).some(n => !n.classList.contains('ai-editor-ui') && !/^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT)$/.test(n.tagName)
            && !n.closest('#wpadminbar') && (n.getBoundingClientRect().height > 4 || n.querySelector('img,video,svg')));
        if (filled) { if (old) old.remove(); return; }
        if (old) return;
        const box = document.createElement('div');
        box.id = 'ai-editor-empty';
        box.className = 'ai-editor-ui';
        box.innerHTML = '<div><strong>This page is empty</strong><span>Start with a ready-made section. You can change every text and picture in it.</span><button type="button">Choose a section</button></div>';
        box.querySelector('button').addEventListener('click', e => {
            e.preventDefault();
            e.stopPropagation();
            window.parent.postMessage({ type: 'ai-editor-open-sections' }, window.location.origin);
        });
        document.body.appendChild(box);
    }

    function updateNavigator() {
        showEmptyHint();
        if(!smLayersOpen || smLayerFrame) return;
        smLayerFrame=requestAnimationFrame(function(){
            smLayerFrame=0;
            if(smLayersOpen) smRenderLayers();
        });
    }
    function smRenderLayers() {
        window.parent.postMessage({
            type: 'ai-editor-navigator-update',
            tree: buildNavigatorTree()
        }, window.location.origin);

        invalidateMenuPanels();
        sendMenuPanels();
    }

    // ------------------------------------------------------------------
    // Structural mutation helpers, parameterized by element so they can be
    // triggered equally from the canvas floating menu and Navigator rows.
    // Each self-guards against locked elements/ancestors.
    // ------------------------------------------------------------------
    function moveSiblingUp(el) {
        if (isPageNode(el)) { refusePageStructure('move'); return false; }
        if (isLockedOrInsideLocked(el)) return false;
        const previous = el.previousElementSibling;
        if (previous) {
            el.parentNode.insertBefore(el, previous);
            return true;
        }
        return false;
    }

    function moveSiblingDown(el) {
        if (isPageNode(el)) { refusePageStructure('move'); return false; }
        if (isLockedOrInsideLocked(el)) return false;
        const next = el.nextElementSibling;
        if (next) {
            el.parentNode.insertBefore(el, next.nextElementSibling);
            return true;
        }
        return false;
    }

    function duplicateElementNode(sourceEl) {
        if (isPageNode(sourceEl)) { refusePageStructure('duplicate'); return null; }
        if (isLockedOrInsideLocked(sourceEl)) return null;
        const host = componentHost(sourceEl);
        if (host && host !== sourceEl) {
            insertResult(false, 'Items inside a shared component cannot be duplicated on one page. Detach it first, or change the component.');
            return null;
        }

        const clone = sourceEl.cloneNode(true);
        clone.classList.remove('ai-editor-selected', 'ai-editor-hovered');

        // A duplicate is a distinct element - it must never share a
        // data-ais-id with its source, on itself or any descendant.
        clone.removeAttribute('data-ais-id');
        clone.querySelectorAll('[data-ais-id]').forEach(el => el.removeAttribute('data-ais-id'));

        freshIds(clone);
        sourceEl.parentNode.insertBefore(clone, sourceEl.nextSibling);
        hydrateStableIds(clone);

        clone.querySelectorAll('a').forEach(link => {
            link.classList.add('ai-editor-link-disabled');
            link.addEventListener('click', blockLinkNavigation);
        });

        return clone;
    }

    function deleteElementNode(el) {
        if (isPageNode(el)) { refusePageStructure('delete'); return false; }
        if (isLockedOrInsideLocked(el)) return false;
        el.remove();
        announceRemoval(el);
        return true;
    }

    /** Lets the panel say what went away and offer to bring it back. */
    function announceRemoval(el) {
        const tag = el.tagName.toLowerCase();
        const what = el.hasAttribute('data-ais-section') || /^(section|header|footer)$/.test(tag) ? 'Section'
            : tag === 'img' ? 'Picture' : tag === 'svg' ? 'Icon' : /^h[1-6]$/.test(tag) ? 'Heading'
            : tag === 'p' ? 'Text' : /^(a|button)$/.test(tag) ? 'Link or button' : 'Element';
        window.parent.postMessage({ type: 'ai-editor-removed', what: what }, window.location.origin);
    }

    /**
     * Swaps a heading to a different level (h1..h6) in place, carrying over
     * every attribute (including data-ais-id, classes and inline styles) and
     * all child nodes, so nothing about the element is lost but its tag.
     */
    function changeHeadingLevel(el, level) {
        if (!el || isLockedOrInsideLocked(el)) return null;
        if (!/^h[1-6]$/i.test(level || '')) return null;
        if (el.tagName.toLowerCase() === level.toLowerCase()) return null;

        const replacement = document.createElement(level.toLowerCase());

        Array.from(el.attributes).forEach(attr => {
            replacement.setAttribute(attr.name, attr.value);
        });
        while (el.firstChild) {
            replacement.appendChild(el.firstChild);
        }

        el.parentNode.replaceChild(replacement, el);
        replacement.draggable = replacement.getAttribute('data-ais-locked') !== '1';

        return replacement;
    }

    // ------------------------------------------------------------------
    // Undo / Redo
    //
    // Snapshot-based: the body's HTML is captured before each mutation.
    // Simple and reliable for a DOM-editing surface, and it restores
    // structure, styles and attributes together in one step.
    // ------------------------------------------------------------------
    const AIS_HISTORY_LIMIT = 40;
    let historyStack = [];
    let redoStack = [];
    let historyPending = null;

    function snapshotBody() {
        const clone = document.body.cloneNode(true);
        clone.querySelectorAll('.ai-editor-ui').forEach(el => el.remove());
        // Otherwise undo brings back an outline around something not selected.
        clone.querySelectorAll('.ai-editor-selected,.ai-editor-hovered').forEach(el => el.classList.remove('ai-editor-selected', 'ai-editor-hovered'));
        clone.querySelectorAll('[contenteditable]').forEach(el => el.removeAttribute('contenteditable'));
        // v6.5.1: the managed responsive CSS lives in the head, not the
        // body, and a pasted <head> waits in pendingPageHead - snapshot both
        // alongside so undo/redo covers device style edits and code pastes.
        // The page CSS block is captured too, so undoing a paste or a
        // code-tab edit puts the previous CSS back as well.
        // v7.0.0: setManagedStyle() edits the CSSOM (sheet.cssRules), which
        // does NOT update the <style> element's textContent. Serialize the
        // live rules instead, or undo would restore stale CSS.
        const cssEl = document.getElementById('ais-responsive-styles');
        let responsiveCss = '';
        if (cssEl && cssEl.sheet) {
            try {
                const rules = [];
                for (let i = 0; i < cssEl.sheet.cssRules.length; i++) {
                    rules.push(cssEl.sheet.cssRules[i].cssText);
                }
                responsiveCss = storedSizes(rules.join('\n'));
            } catch (e) {
                responsiveCss = cssEl.textContent || '';
            }
        }
        const pageCssEl = document.head.querySelector('style#ais-page-css');
        return {
            html: clone.innerHTML,
            responsiveCss: responsiveCss,
            pageCss: pageCssEl ? pageCssEl.textContent : null,
            pageHead: pendingPageHead || ''
        };
    }

    function remember(stack) {
        const item=snapshotBody();
        stack.push(item);
        let chars=0;
        for(let i=stack.length-1;i>=0;i--){
            const snap=stack[i];
            chars+=snap.html.length+(snap.pageHead||'').length+(snap.pageCss||'').length+(snap.responsiveCss||'').length;
            if(i<stack.length-1 && (chars>8000000 || stack.length-i>AIS_HISTORY_LIMIT)){
                stack.splice(0,i+1);break;
            }
        }
    }

    function pushHistory() {
        try {
            remember(historyStack);

            redoStack = [];
            notifyHistoryState();
        } catch (err) { /* never let history break an edit */ }

        // Every mutation worth recording is also a change worth warning
        // about before the tab closes. One call site covers all of them.
        markDirty();
    }

    /**
     * Tell the panel the page has been edited since it was last saved.
     *
     * Sent on every change rather than tracked here, because the panel is
     * what owns the save button and the beforeunload prompt.
     */
    function markDirty() {
        window.parent.postMessage({ type: 'ai-editor-dirty' }, window.location.origin);
    }

    // Style edits fire continuously while dragging a slider or typing, so
    // they collapse into a single history entry.
    function pushHistoryDebounced() {
        // v6.5.1: leading edge, not trailing. The old version snapshotted
        // 500ms AFTER the change had already applied, so the "before" state
        // it stored already contained the edit and undo appeared to do
        // nothing. The first call of a burst captures the true pre-change
        // state; the rest of the burst is ignored.
        if (!historyPending) {
            pushHistory();
        } else {
            markDirty(); // one undo step, but still a change to save
        }
        clearTimeout(historyPending);
        historyPending = setTimeout(function() { historyPending = null; }, 600);
    }

    function restoreSnapshot(snapshot) {
        const menu = floatingMenu;
        const toolbar = textToolbar;

        selectedElement = null;
        // v7.0.0: the spotlight overlay lives in the body; remove it before
        // the innerHTML swap so it does not get orphaned.
        if (spotlightEl) { spotlightEl.remove(); spotlightEl = null; }
        spotlightActive = false;
        document.body.innerHTML = snapshot.html;

        // v6.5.1: put back the responsive CSS captured with the snapshot.
        let cssEl = document.getElementById('ais-responsive-styles');
        const cssText = screenSizes(snapshot.responsiveCss || '');
        if (cssEl) {
            cssEl.textContent = cssText;
        } else if (cssText) {
            cssEl = document.createElement('style');
            cssEl.id = 'ais-responsive-styles';
            cssEl.textContent = cssText;
            document.head.appendChild(cssEl);
        }
        pendingPageHead = snapshot.pageHead || '';

        // v6.5.1: restore the page CSS captured with the snapshot. A null
        // pageCss means "there was no block" - remove one that a later edit
        // added, so undo truly returns to the previous state.
        if ('pageCss' in snapshot) {
            const livePageCss = document.head.querySelector('style#ais-page-css');
            if (snapshot.pageCss === null) {
                if (livePageCss) livePageCss.remove();
            } else if (livePageCss) {
                livePageCss.textContent = snapshot.pageCss;
            } else {
                const created = document.createElement('style');
                created.id = 'ais-page-css';
                created.textContent = snapshot.pageCss;
                document.head.appendChild(created);
            }
        }

        // The editor's own overlays live in the body, so re-attach them.
        if (menu) document.body.appendChild(menu);
        if (toolbar) document.body.appendChild(toolbar);
        if (menu) menu.style.display = 'none';
        if (toolbar) toolbar.style.display = 'none';
        dropIndicatorEl = null;

        hydrateStableIds();
        document.querySelectorAll('[data-ais-locked="1"]').forEach(el => {
            el.classList.add('ai-editor-locked');
            el.draggable = false;
        });
        document.querySelectorAll('a').forEach(link => {
            link.classList.add('ai-editor-link-disabled');
            link.addEventListener('click', blockLinkNavigation);
        });

        window.parent.postMessage({ type: 'ai-editor-deselected' }, window.location.origin);
        updateNavigator();
    }

    function undo() {
        clearTimeout(historyPending);historyPending=null;
        if (historyStack.length === 0) return false;
        markDirty();
        remember(redoStack);
        const snapshot = historyStack.pop();
        restoreSnapshot(snapshot);
        notifyHistoryState();
        return true;
    }

    function redo() {
        clearTimeout(historyPending);historyPending=null;
        if (redoStack.length === 0) return false;
        markDirty();
        remember(historyStack);
        const snapshot = redoStack.pop();
        restoreSnapshot(snapshot);
        notifyHistoryState();
        return true;
    }

    function notifyHistoryState() {
        window.parent.postMessage({
            type: 'ai-editor-history-state',
            canUndo: historyStack.length > 0,
            canRedo: redoStack.length > 0
        }, window.location.origin);
    }

    // ------------------------------------------------------------------
    // Keyboard shortcuts (Delete / Backspace / Undo / Redo / Duplicate)
    // ------------------------------------------------------------------
    function isTypingContext(target) {
        if (!target) return false;
        const tag = target.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
        if (target.isContentEditable) return true;
        return false;
    }

    function handleEditorKeydown(e) {
        const key = e.key;
        const meta = e.ctrlKey || e.metaKey;

        if (meta && (key === 's' || key === 'S')) {
            e.preventDefault();
            window.parent.postMessage({ type: 'ai-editor-save-shortcut' }, window.location.origin);
            return;
        }

        if (key === 'Escape') {
            if (isTypingContext(e.target)) return;
            deselectElement();
            hideContextMenu();
            return;
        }

        if (e.altKey && (key === 'ArrowUp' || key === 'ArrowDown')) {
            if (isTypingContext(e.target) || !selectedElement) return;
            e.preventDefault();
            pushHistory();
            const moved = key === 'ArrowUp' ? moveSiblingUp(selectedElement) : moveSiblingDown(selectedElement);
            if (moved) {
                selectElement(selectedElement);
                updateNavigator();
            }
            return;
        }

        if (meta && (key === 'z' || key === 'Z')) {
            if (isTypingContext(e.target)) return;
            e.preventDefault();
            if (e.shiftKey) { redo(); } else { undo(); }
            return;
        }

        if (meta && (key === 'y' || key === 'Y')) {
            if (isTypingContext(e.target)) return;
            e.preventDefault();
            redo();
            return;
        }

        if (key === 'Delete' || key === 'Backspace') {
            if (isTypingContext(e.target)) return;
            if (!selectedElement) return;
            e.preventDefault();

            const doomed = selectedElement;
            pushHistory();
            if (deleteElementNode(doomed)) {
                deselectElement();
                updateNavigator();
            } else {
                // Silence here read as a broken key. The Navigator's button
                // already explains itself; this now does too.
                window.parent.postMessage({
                    type: 'ai-editor-action-refused',
                    action: 'delete',
                    reason: isLockedOrInsideLocked(doomed) ? 'locked' : 'unknown'
                }, window.location.origin);
            }
            return;
        }

        if (meta && (key === 'd' || key === 'D')) {
            if (isTypingContext(e.target)) return;
            if (!selectedElement) return;
            e.preventDefault();
            pushHistory();
            const clone = duplicateElementNode(selectedElement);
            if (clone) {
                selectElement(clone);
                updateNavigator();
            }
        }
    }

    // ------------------------------------------------------------------
    // Drag & Drop (Feature 2)
    //
    // Native HTML5 drag-and-drop, no external library. Every element with
    // a data-ais-id is draggable() (see ensureAisId/setElementLocked/
    // enable|disableInlineEditing above). Drop position (before/after/
    // inside) is derived from where the cursor lands inside the candidate
    // element; validity is checked against the shared element registry's
    // allowedParents so invalid nesting can't be created either from the
    // canvas or from the Navigator (which reuses moveElementRelativeTo via
    // the 'move-to' navigator action).
    // ------------------------------------------------------------------
    let dragSourceEl = null;
    let dropIndicatorEl = null;
    let lastDropCandidate = null;
    // Set while a widget is being dragged in from the Add Elements panel.
    let externalDragType = null;

    function ensureDropIndicator() {
        if (!dropIndicatorEl) {
            dropIndicatorEl = document.createElement('div');
            dropIndicatorEl.className = 'ai-editor-ui ais-drop-indicator';
            dropIndicatorEl.style.display = 'none';
            document.body.appendChild(dropIndicatorEl);
        }
        return dropIndicatorEl;
    }

    function clearDropVisuals() {
        if (dropIndicatorEl) dropIndicatorEl.style.display = 'none';
        document.querySelectorAll('.ais-drop-target-inside').forEach(el => el.classList.remove('ais-drop-target-inside'));
    }

    function getFutureParent(targetEl, position) {
        return position === 'inside' ? targetEl : targetEl.parentNode;
    }

    function isDropAllowed(sourceEl, targetEl, position) {
        if (!sourceEl || !targetEl) return false;
        if (sourceEl === targetEl) return false;
        if (sourceEl.contains(targetEl)) return false;
        if (isLockedOrInsideLocked(sourceEl) || isLockedOrInsideLocked(targetEl)) return false;

        const futureParent = getFutureParent(targetEl, position);
        if (!futureParent || futureParent.nodeType !== 1 || futureParent === sourceEl) return false;

        const sourceType = sourceEl.getAttribute('data-ais-type');
        const registryEntry = (window.AIS_ELEMENT_REGISTRY_MAP || {})[sourceType];
        if (registryEntry && registryEntry.allowedParents) {
            const parentType = futureParent.getAttribute('data-ais-type');
            if (registryEntry.allowedParents.indexOf(parentType) === -1) return false;
        }
        return true;
    }

    function moveElementRelativeTo(sourceEl, targetEl, position) {
        const safe = outsideComponent(targetEl, position);
        targetEl = safe.el;
        position = safe.position;
        if (sourceEl === targetEl || sourceEl.contains(targetEl)) return false;
        if (!isDropAllowed(sourceEl, targetEl, position)) return false;
        if (position === 'inside') {
            targetEl.appendChild(sourceEl);
        } else if (position === 'before') {
            targetEl.parentNode.insertBefore(sourceEl, targetEl);
        } else {
            targetEl.parentNode.insertBefore(sourceEl, targetEl.nextSibling);
        }
        return true;
    }

    function finishDrag() {
        if (dragSourceEl) dragSourceEl.classList.remove('ai-editor-dragging');
        clearDropVisuals();
        dragSourceEl = null;
        lastDropCandidate = null;
    }

    function handleDragStart(e) {
        if (previewMode) { e.preventDefault(); return; }
        const el = e.target.closest && e.target.closest('[data-ais-id]');
        if (!el || isEditorUI(el) || isPageNode(el) || isLockedOrInsideLocked(el) || el.getAttribute('contenteditable') === 'true') {
            e.preventDefault();
            return;
        }
        dragSourceEl = el;
        el.classList.add('ai-editor-dragging');
        try {
            e.dataTransfer.setData('text/plain', el.getAttribute('data-ais-id'));
            e.dataTransfer.effectAllowed = 'move';
        } catch (err) { /* some browsers restrict dataTransfer access; drag still works via closure state */ }
    }

    // ---- Library sections dragged onto the page: they land BETWEEN page
    // blocks (never inside a card), above the footer and below the header. ----
    let sectionDropTarget = null;

    function isSectionDrag() {
        return typeof externalDragType === 'string' && externalDragType.indexOf('section:') === 0;
    }

    function topBlockFor(t) {
        let b = t && t.closest ? t.closest('body > *') : null;
        if (!b || isEditorUI(b) || /^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT|DIALOG)$/.test(b.tagName)) return null;
        if (!b.hasAttribute('data-ais-section') && !b.hasAttribute('data-ais-part') && b.children.length > 1 && /^(MAIN|DIV|ARTICLE)$/.test(b.tagName)) {
            const c = Array.prototype.find.call(b.children, ch => ch.contains(t));
            if (c && !isEditorUI(c) && !/^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT)$/.test(c.tagName)) b = c;
        }
        return b;
    }

    function sectionDragOver(e) {
        clearDropVisuals();
        const blk = topBlockFor(e.target && e.target.nodeType === 1 ? e.target : document.body);
        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy';
        if (!blk) { sectionDropTarget = { el: null, position: 'end' }; return; }
        const rect = blk.getBoundingClientRect();
        let pos = rect.height && (e.clientY - rect.top) / rect.height < 0.5 ? 'before' : 'after';
        const part = blk.getAttribute('data-ais-part');
        if (part === 'header' || blk.tagName === 'HEADER' && blk === document.body.firstElementChild) pos = 'after';
        if (part === 'footer' || blk === pageFooter()) pos = 'before';
        sectionDropTarget = { el: blk, position: pos };
        const ind = ensureDropIndicator();
        const y = pos === 'before' ? rect.top : rect.bottom;
        ind.style.top = (y + window.scrollY - 1) + 'px';
        ind.style.left = (rect.left + window.scrollX) + 'px';
        ind.style.width = rect.width + 'px';
        ind.style.display = 'block';
    }

    function handleDragOver(e) {
        // Either an element already on the page is being moved, or a new
        // widget is being dragged in from the Add Elements panel.
        if (!dragSourceEl && !externalDragType) return;
        if (!dragSourceEl && isSectionDrag()) { sectionDragOver(e); return; }

        const candidate = e.target.closest && e.target.closest('[data-ais-id]');
        clearDropVisuals();

        if (!candidate || isEditorUI(candidate)) {
            lastDropCandidate = null;
            return;
        }
        if (dragSourceEl && (candidate === dragSourceEl || dragSourceEl.contains(candidate))) {
            lastDropCandidate = null;
            return;
        }

        const rect = candidate.getBoundingClientRect();
        const ratio = rect.height ? (e.clientY - rect.top) / rect.height : 0.5;
        const isContainer = isAisContainerType(candidate.getAttribute('data-ais-type'));
        const position = (isContainer && ratio > 0.25 && ratio < 0.75) ? 'inside' : (ratio < 0.5 ? 'before' : 'after');

        if (dragSourceEl && !isDropAllowed(dragSourceEl, candidate, position)) {
            lastDropCandidate = null;
            return;
        }

        e.preventDefault();
        if (e.dataTransfer) e.dataTransfer.dropEffect = dragSourceEl ? 'move' : 'copy';
        lastDropCandidate = { el: candidate, position: position };

        if (position === 'inside') {
            candidate.classList.add('ais-drop-target-inside');
        } else {
            const indicator = ensureDropIndicator();
            const y = position === 'before' ? rect.top : rect.bottom;
            indicator.style.top = (y + window.scrollY - 1) + 'px';
            indicator.style.left = (rect.left + window.scrollX) + 'px';
            indicator.style.width = rect.width + 'px';
            indicator.style.display = 'block';
        }
    }

    function handleDrop(e) {
        if (!dragSourceEl && !externalDragType) return;
        e.preventDefault();

        // --- Ready-made section dragged in from the Library ---
        if (!dragSourceEl && isSectionDrag()) {
            const sid = externalDragType.slice(8);
            externalDragType = null;
            clearDropVisuals();
            window.parent.postMessage({ type: 'ai-editor-section-dropped', id: sid }, location.origin);
            return;
        }

        // --- New widget dragged in from the Add Elements panel ---
        if (!dragSourceEl && externalDragType) {
            const type = externalDragType;
            const target = lastDropCandidate;
            externalDragType = null;
            finishDrag();
            insertElementAtDropTarget(type, target);
            return;
        }

        const source = dragSourceEl;
        let moved = false;
        pushHistory();

        if (lastDropCandidate) {
            moved = moveElementRelativeTo(source, lastDropCandidate.el, lastDropCandidate.position);
        } else if ((e.target === document.body || e.target === document.documentElement) && !isLockedOrInsideLocked(source)) {
            document.body.appendChild(source);
            moved = true;
        }

        finishDrag();

        if (moved) {
            if (source === selectedElement) positionFloatingMenu();
            updateNavigator();
        }
    }

    function handleDragEnd() {
        finishDrag();
    }

    function initialize() {
        document.body.classList.add('ais-editing');

        // v7.0.0: load any Google Fonts the page already uses so the canvas
        // never renders a fallback for a saved font choice.
        try { scanAndLoadUsedFonts(); } catch (e) {}

        storedPartIds = partIds();
        // Assign stable IDs/types to every structural element up front so
        // selection, navigator and save all have something durable to key on.
        hydrateStableIds();
        separateSharedIds();

        // The lock class is a purely visual editor affordance re-derived
        // from data-ais-locked on every load, never persisted as a class.
        document.querySelectorAll('[data-ais-locked="1"]').forEach(el => {
            el.classList.add('ai-editor-locked');
        });

        // Disable normal link clicks
        document.querySelectorAll('a').forEach(link => {
            link.classList.add('ai-editor-link-disabled');
            link.addEventListener('click', blockLinkNavigation);
        });

        // Initialize Hover & Click Listeners
        document.body.addEventListener('mouseover', handleMouseOver);
        document.body.addEventListener('mouseout', handleMouseOut);
        document.body.addEventListener('click', handleElementClick);
        document.body.addEventListener('dblclick', handleElementDoubleClick);
        document.body.addEventListener('contextmenu', handleContextMenu);

        // Drag & Drop
        document.body.addEventListener('dragstart', handleDragStart);
        document.body.addEventListener('dragover', handleDragOver);
        document.body.addEventListener('drop', handleDrop);
        // A near-empty page has a body only a few pixels tall: the pointer is then
        // over <html>, so Library drops are also accepted there.
        document.documentElement.addEventListener('dragover', function (e) { if (e.target === document.documentElement && isSectionDrag()) handleDragOver(e); });
        document.documentElement.addEventListener('drop', function (e) { if (e.target === document.documentElement && isSectionDrag()) handleDrop(e); });
        document.body.addEventListener('dragend', handleDragEnd);

        // Inline rich-text toolbar follows the text selection.
        createTextToolbar();
        document.addEventListener('selectionchange', positionTextToolbar);
        document.body.addEventListener('mouseup', positionTextToolbar);
        document.body.addEventListener('keyup', positionTextToolbar);

        // Keyboard: Delete/Backspace, Ctrl+Z / Ctrl+Shift+Z / Ctrl+Y, Ctrl+D
        document.addEventListener('keydown', handleEditorKeydown);

        // Build Floating Toolbar Menu
        createFloatingMenu();

        // Listen for messages from the parent window
        window.addEventListener('message', handleParentMessages);

        // Send initial Navigator structure to parent
        updateNavigator();
        savedParts = readParts();

        // v6.5.1: readiness handshake - the panel enables Save only after
        // this arrives, so a click can never vanish into an unloaded frame.
        window.parent.postMessage({ type: 'ai-editor-ready' }, window.location.origin);
    }

    // 1. Hover Action
    function handleMouseOver(e) {
        if (previewMode) return;
        if (isEditorUI(e.target)) return;

        let target = e.target;
        if (target.tagName === 'BODY' || target.tagName === 'HTML') return;

        document.querySelectorAll('.ai-editor-hovered').forEach(el => {
            el.classList.remove('ai-editor-hovered');
        });

        target.classList.add('ai-editor-hovered');
        showHoverLabel(target);
    }

    function handleMouseOut(e) {
        if (isEditorUI(e.target)) return;
        e.target.classList.remove('ai-editor-hovered');
        hideHoverLabel();
    }

    // v7.0.0: floating tag label on hover (e.g. "section.hero", "h1").
    let hoverLabelEl = null;
    function ensureHoverLabelStyle() {
        if (document.getElementById('ais-hover-label-style')) return;
        const style = document.createElement('style');
        style.id = 'ais-hover-label-style';
        style.textContent =
            '.ais-hover-label{position:fixed;z-index:99998;background:#1763eb;color:#fff;font-size:10px;' +
            'font-weight:700;padding:3px 8px;border-radius:5px;pointer-events:none;white-space:nowrap;' +
            'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;letter-spacing:.3px;}';
        (document.head || document.documentElement).appendChild(style);
    }
    function elementLabel(el) {
        let label = el.tagName.toLowerCase();
        const cls = (el.className && typeof el.className === 'string') ? el.className.split(' ').filter(c => c && !c.startsWith('ai-editor') && !c.startsWith('ais-'))[0] : '';
        if (cls) label += '.' + cls;
        const id = el.id && !el.id.startsWith('ais-') ? '#' + el.id : '';
        return label + id;
    }
    function showHoverLabel(target) {
        ensureHoverLabelStyle();
        hideHoverLabel();
        const rect = target.getBoundingClientRect();
        hoverLabelEl = document.createElement('div');
        hoverLabelEl.className = 'ais-hover-label';
        hoverLabelEl.textContent = elementLabel(target);
        document.body.appendChild(hoverLabelEl);
        hoverLabelEl.style.left = Math.max(8, rect.left) + 'px';
        hoverLabelEl.style.top = Math.max(8, rect.top - 24) + 'px';
    }
    function hideHoverLabel() {
        if (hoverLabelEl) {
            hoverLabelEl.remove();
            hoverLabelEl = null;
        }
    }

    // 2. Element Selection Click
    // ------------------------------------------------------------------
    // Preview mode
    //
    // Editing requires preventDefault() on every click so links don't
    // navigate - but that also blocks native interactive behaviour like
    // <summary> toggling an accordion, which made widgets look broken.
    // Preview mode steps the editor out of the way so the page behaves
    // exactly as a visitor would experience it.
    // ------------------------------------------------------------------
    let previewMode = false;

    document.addEventListener('submit',e=>{
        if(e.target.matches('form[data-ais-form-id]')){
            e.preventDefault();e.stopImmediatePropagation();
            window.parent.postMessage({type:'sm-preview-form'},location.origin);
        }
    },true);
    function setPreviewMode(enabled) {
        previewMode = !!enabled;
        document.documentElement.classList.toggle('sm-preview-on',previewMode);
        document.body.classList.toggle('ais-preview-mode', previewMode);

        if (previewMode) {
            if (selectedElement) selectedElement.classList.remove('ai-editor-selected');
            document.querySelectorAll('.ai-editor-hovered').forEach(el => el.classList.remove('ai-editor-hovered'));
            if (floatingMenu) floatingMenu.style.display = 'none';
            hideTextToolbar();
        } else if (selectedElement) {
            selectedElement.classList.add('ai-editor-selected');
            positionFloatingMenu();
        }
    }

    function handleElementClick(e) {
        if (previewMode) return;
        if (isEditorUI(e.target)) return;

        if (selectedElement && selectedElement.getAttribute('contenteditable') === 'true') {
            if (selectedElement === e.target || selectedElement.contains(e.target)) {
                return;
            } else {
                disableInlineEditing(selectedElement);
            }
        }

        // A <summary> opens its <details> on the default action, so
        // preventing it is what stopped native accordions from expanding in
        // the canvas. Selection still happens; the disclosure just works too.
        const disclosure = e.target.closest && e.target.closest('summary');
        if (!disclosure) {
            e.preventDefault();
        }
        e.stopPropagation();

        let target = e.target;
        // v6.5.1: a click on a <summary> selects its <details> (the widget),
        // not the summary line - and the native toggle is left alone, so a
        // collapsed disclosure actually opens on the canvas instead of only
        // being reachable through the breadcrumbs.
        if (disclosure) {
            const detailsEl = disclosure.closest('details');
            if (detailsEl) target = detailsEl;
        }
        // Redirect inner SVG child nodes to parent SVG or Icon Badge container
        if (['PATH', 'CIRCLE', 'POLYGON', 'RECT', 'LINE', 'POLYLINE', 'G', 'ELLIPSE', 'USE', 'TEXT'].includes(target.tagName.toUpperCase()) && target.ownerSVGElement) {
            target = target.closest('.ai-icon-badge') || target.closest('svg') || target.parentElement;
        }

        // A shade or glow over a picture has nothing to edit: pick the picture.
        if (isCover(target)) target = pictureUnder(e) || target;

        // Locked elements cannot be selected by clicking them in the canvas
        // (they remain selectable from the Navigator so they can be unlocked).
        if (isLockedOrInsideLocked(target)) return;

        selectElement(target);
    }

    // 3. Double Click - Inline Text Editing or Image Swap
    // Tags that may appear inside an editable run of text without making
    // the element "structural".
    const AIS_INLINE_TAGS = ['SPAN', 'STRONG', 'EM', 'B', 'I', 'U', 'A', 'SMALL', 'BR', 'SUP', 'SUB', 'MARK', 'CODE', 'ABBR', 'S', 'DEL', 'INS'];
    const AIS_NEVER_EDITABLE = ['IMG', 'VIDEO', 'AUDIO', 'IFRAME', 'SVG', 'CANVAS', 'INPUT', 'TEXTAREA', 'SELECT', 'HR', 'BR', 'PICTURE', 'SOURCE'];

    function ownsDirectText(el) {
        for (let i = 0; i < el.childNodes.length; i++) {
            const node = el.childNodes[i];
            if (node.nodeType === 3 && node.textContent.trim() !== '') return true;
        }
        return false;
    }

    /**
     * Whether an element can be edited inline.
     *
     * This used to be a fixed tag whitelist (H1-H6/P/SPAN/...), which meant
     * text sitting in a <div>, <td>, <figcaption> etc - very common inside
     * imported card layouts - simply could not be edited or selected at all.
     * Now anything that directly owns text, or whose children are purely
     * inline formatting, is editable.
     */
    function canInlineEditElement(el) {
        if (!el || el.nodeType !== 1) return false;
        if (AIS_NEVER_EDITABLE.indexOf(el.tagName.toUpperCase()) !== -1) return false;
        if ((el.textContent || '').trim() === '') return false;

        if (ownsDirectText(el)) return true;

        for (let i = 0; i < el.children.length; i++) {
            if (AIS_INLINE_TAGS.indexOf(el.children[i].tagName) === -1) return false;
        }
        return el.children.length > 0;
    }

    function handleElementDoubleClick(e) {
        if (previewMode) return;
        if (isEditorUI(e.target)) return;

        const target = e.target;
        if (isLockedOrInsideLocked(target)) return;

        if (canInlineEditElement(target)) {
            selectElement(target);
            enableInlineEditing(target);
        } else if (target.tagName === 'IMG' || (target.querySelector && target.querySelector('img')) || (window.getComputedStyle(target).backgroundImage && window.getComputedStyle(target).backgroundImage !== 'none' && window.getComputedStyle(target).backgroundImage.includes('url('))) {
            selectElement(target.tagName === 'IMG' ? target : (pictureUnder(e) || target));
            requestImageSwap(e);
        } else if (pictureUnder(e)) {
            selectElement(pictureUnder(e));
            requestImageSwap(e);
        }
    }

    function selectElement(element, source) {
        if (selectedElement) {
            selectedElement.classList.remove('ai-editor-selected');
        }

        selectedElement = element;
        selectedElement.classList.add('ai-editor-selected');

        const computed = window.getComputedStyle(selectedElement);

        const isIconBadge = selectedElement.classList.contains('ai-icon-badge') ||
                            selectedElement.getAttribute('data-ai-type') === 'icon' ||
                            isIconSvg(selectedElement) ||
                            !!selectedElement.closest('.ai-icon-badge');

        // Check if selected element is an image or image container
        const isImgTag = selectedElement.tagName === 'IMG';
        // A box with several pictures is handled by the Pictures list, where
        // "replace" cannot hit the wrong one.
        const innerImgs = selectedElement.querySelectorAll ? selectedElement.querySelectorAll('img') : [];
        const childImg = innerImgs.length === 1 ? innerImgs[0] : null;
        const targetImg = isImgTag ? selectedElement : childImg;
        const hasBgImg = computed.backgroundImage && computed.backgroundImage !== 'none' && computed.backgroundImage.includes('url(');
        const isImageElement = !!(targetImg || hasBgImg);

        let imageInfo = null;
        if (isImageElement) {
            let currentSrc = '';
            let currentAlt = '';
            let dims = '';

            if (targetImg) {
                currentSrc = targetImg.currentSrc || targetImg.src || targetImg.getAttribute('src') || '';
                currentAlt = targetImg.alt || targetImg.getAttribute('alt') || '';
                const w = targetImg.naturalWidth || targetImg.width || targetImg.offsetWidth;
                const h = targetImg.naturalHeight || targetImg.height || targetImg.offsetHeight;
                if (w && h) dims = `${w} × ${h} px`;
            } else if (hasBgImg) {
                const bgMatch = computed.backgroundImage.match(/url\(["']?(.*?)["']?\)/i);
                currentSrc = bgMatch ? bgMatch[1] : '';
                currentAlt = 'Background Image';
                dims = `${selectedElement.offsetWidth} × ${selectedElement.offsetHeight} px (Container)`;
            }

            imageInfo = {
                isImage: true,
                src: currentSrc,
                alt: currentAlt,
                dims: dims,
                objectFit: targetImg ? (window.getComputedStyle(targetImg).objectFit || 'cover') : 'cover',
                isBackground: !targetImg && hasBgImg
            };
        }

        // v7.0.8: detect a background <video> inside the selected element.
        // A background video is a <video> that is absolutely positioned to
        // cover its container, or marked with data-ais-bg-video.
        let bgVideo = null;
        try {
            const videos = selectedElement.querySelectorAll ? selectedElement.querySelectorAll('video') : [];
            for (let vi = 0; vi < videos.length; vi++) {
                const v = videos[vi];
                const vStyle = window.getComputedStyle(v);
                const isBg = v.hasAttribute('data-ais-bg-video') ||
                    (vStyle.position === 'absolute' && (vStyle.inset === '0px' || (vStyle.top === '0px' && vStyle.left === '0px'))) ||
                    v.classList.contains('ais-bg-video');
                if (isBg) {
                    const srcEl = v.querySelector('source[src]');
                    bgVideo = {
                        url: v.getAttribute('src') || (srcEl ? srcEl.getAttribute('src') : '') || v.currentSrc || '',
                        overlay: (function() {
                            const ov = selectedElement.querySelector(':scope > .ais-bg-video-overlay');
                            return ov ? window.getComputedStyle(ov).backgroundColor || '' : '';
                        })()
                    };
                    break;
                }
            }
            // Also check if the selected element ITSELF is a background video.
            if (!bgVideo && selectedElement.tagName === 'VIDEO' && selectedElement.hasAttribute('data-ais-bg-video')) {
                const srcEl = selectedElement.querySelector('source[src]');
                bgVideo = {
                    url: selectedElement.getAttribute('src') || (srcEl ? srcEl.getAttribute('src') : '') || '',
                    overlay: ''
                };
            }
        } catch (e) { bgVideo = null; }

        const styles = {
            color: rgbToHex(computed.color),
            backgroundColor: rgbToHex(computed.backgroundColor),
            backgroundImage: computed.backgroundImage,
            fontSize: computed.fontSize,
            fontFamily: computed.fontFamily,
            fontWeight: computed.fontWeight,
            lineHeight: computed.lineHeight,
            letterSpacing: computed.letterSpacing,
            textTransform: computed.textTransform,
            fontStyle: computed.fontStyle,
            boxShadow: computed.boxShadow,
            marginTop: computed.marginTop,
            marginRight: computed.marginRight,
            marginBottom: computed.marginBottom,
            marginLeft: computed.marginLeft,
            paddingTop: computed.paddingTop,
            paddingRight: computed.paddingRight,
            paddingBottom: computed.paddingBottom,
            paddingLeft: computed.paddingLeft,
            borderRadius: computed.borderRadius,
            borderTopLeftRadius: computed.borderTopLeftRadius,
            borderTopRightRadius: computed.borderTopRightRadius,
            borderBottomRightRadius: computed.borderBottomRightRadius,
            borderBottomLeftRadius: computed.borderBottomLeftRadius,
            borderWidth: computed.borderWidth,
            borderTopWidth: computed.borderTopWidth,
            borderRightWidth: computed.borderRightWidth,
            borderBottomWidth: computed.borderBottomWidth,
            borderLeftWidth: computed.borderLeftWidth,
            borderStyle: computed.borderStyle,
            borderColor: (computed.borderStyle === 'none' || computed.borderWidth === '0px') ? '' : rgbToHex(computed.borderColor),
            textAlign: computed.textAlign,
            display: selectedElement.style.display || '',
            width: selectedElement.style.width || '',
            height: selectedElement.style.height || '',
            maxWidth: selectedElement.style.maxWidth || '',
            minHeight: selectedElement.style.minHeight || '',
            position: selectedElement.style.position || '',
            overflow: selectedElement.style.overflow || '',
            zIndex: selectedElement.style.zIndex || '',
            gap: selectedElement.style.gap || '',
            flexDirection: selectedElement.style.flexDirection || '',
            justifyContent: selectedElement.style.justifyContent || '',
            alignItems: selectedElement.style.alignItems || '',
            computedDisplay: computed.display,
            isIcon: isIconBadge,
            isImage: isImageElement
        };

        if (isIconBadge) {
            const badge = selectedElement.classList.contains('ai-icon-badge') ? selectedElement : (selectedElement.closest('.ai-icon-badge') || selectedElement);
            const svg = isSvgEl(badge) ? badge : badge.querySelector('svg');
            const badgeComp = window.getComputedStyle(badge);

            styles.iconSize = svg ? (svg.getAttribute('width') || window.getComputedStyle(svg).width) : badgeComp.width;
            styles.iconColor = rgbToHex(badgeComp.color);
            styles.iconBg = rgbToHex(badgeComp.backgroundColor);
            styles.iconPadding = badgeComp.paddingTop;
            styles.iconRadius = badgeComp.borderRadius;
        }

        // Content info so the Style panel can edit the actual text / heading
        // level / link without the user having to double-click on the canvas.
        const linkState = linkStateOf(selectedElement);
        const hasElementChildren = selectedElement.children && selectedElement.children.length > 0;
        // v6.5.1: the Page node offers styling only - shipping its whole text
        // (the entire page) to the panel would be noise, and text/link
        // editing makes no sense on <body>.
        const isPage = isPageNode(selectedElement);

        // v7.0.0: Row Layout panel read-back. The grid may live on the
        // selected element or an inner container - report its live values.
        try {
            const rowGrid = findRowGrid(selectedElement);
            if (rowGrid) {
                const gridComp = window.getComputedStyle(rowGrid);
                const gridManaged = getManagedStylesForDevice(ensureAisId(rowGrid), currentEditDevice);
                styles.hasRowGrid = true;
                styles.rowColumns = gridManaged['grid-template-columns'] || rowGrid.style.gridTemplateColumns || gridComp.gridTemplateColumns || '';
                styles.rowGap = gridManaged['gap'] || gridComp.gap || '';
                styles.rowValign = gridManaged['align-items'] || gridComp.alignItems || '';
            } else {
                styles.hasRowGrid = false;
            }
        } catch (e) { styles.hasRowGrid = false; }

        // v6.5.1: device-aware panel values. The managed stylesheet is the
        // saved source of truth, so its declarations for the current device
        // overlay the computed styles here - otherwise the panel would keep
        // showing stale desktop values at a breakpoint, and the Page node
        // (never styled inline) would show blanks.
        overlayDeviceStyles(styles, ensureAisId(selectedElement), currentEditDevice);

        window.parent.postMessage({
            type: 'ai-editor-selected',
            element: {
                tag: selectedElement.tagName,
                aisId: ensureAisId(selectedElement),
                aisType: selectedElement.getAttribute('data-ais-type'),
                isPage: isPage,
                source: source || 'canvas',
                ancestors: ancestorChain(selectedElement),
                globalPart: globalPartOf(selectedElement),
                menuPanel: menuPanelOf(selectedElement),
                styles: styles,
                isIcon: isIconBadge,
                // v7.0.4: compute social-icon status inline for reliability.
                // A link is a "social icon" if it's an anchor (or contains one)
                // with a social domain href, social class, or icon-only content.
                isSocialIcon: (function() {
                    try {
                        const el = selectedElement;
                        const anchor = el.tagName === 'A' ? el : (el.querySelector ? el.querySelector('a[href]') : null) || (el.closest ? el.closest('a[href]') : null);
                        const target = anchor || el;
                        const href = ((target.getAttribute && target.getAttribute('href')) || '').toLowerCase();
                        const cls = ((target.className && typeof target.className === 'string') ? target.className : '').toLowerCase();
                        if (/facebook\.com|twitter\.com|x\.com|instagram\.com|linkedin\.com|youtube\.com|tiktok\.com|pinterest\.com|whatsapp\.com|telegram\.org/.test(href)) return true;
                        if (/facebook|twitter|instagram|linkedin|youtube|tiktok|pinterest|whatsapp|telegram|social/.test(cls)) return true;
                        if (anchor && target.querySelector && target.querySelector('svg') && ((target.textContent || '').trim() === '')) return true;
                        return false;
                    } catch (e) { return false; }
                })(),
                imageInfo: imageInfo,
                // v7.0.8: background video info for the Style > Background panel.
                bgVideo: bgVideo,
                // v7.0.0: motion effects + sticky state for the Advanced tab.
                smx:smxRead(selectedElement),
                design: describeDesign(selectedElement),
                studio: {
                    textOnly: /^(H[1-6]|P|SPAN|STRONG|EM|A|SMALL|BUTTON|LABEL|LI|DIV)$/.test(selectedElement.tagName) && !selectedElement.children.length,
                    until:selectedElement.dataset.smUntil||'',
                    field:selectedElement.dataset.smField||'', orElse:selectedElement.dataset.smElse||'', pic:selectedElement.dataset.smPic||'', link:(selectedElement.closest('a')||selectedElement).dataset.smLink||'', cond:selectedElement.dataset.smIf||'',
                    shared:!!componentHost(selectedElement)&&componentHost(selectedElement)!==selectedElement,
                    shop:(b=>b?{part:b.dataset.part||'',product:b.dataset.product||'',cols:b.dataset.cols||'',count:b.dataset.count||'',term:b.dataset.term||'',order:b.dataset.order||''}:null)(selectedElement.closest('[data-smx="shop"]')), hide:selectedElement.dataset.smHide||'', hover:selectedElement.dataset.smHover||''
                },
                animate: selectedElement.getAttribute('data-ais-animate') || '',
                sticky: selectedElement.getAttribute('data-ais-sticky') === '1',
                // v7.0.0: shape dividers for the Style tab.
                shapeTop: (function() {
                    const d = selectedElement.querySelector(':scope > .ais-shape-divider.ais-shape-top');
                    return d ? d.getAttribute('data-shape') || '' : '';
                })(),
                shapeBottom: (function() {
                    const d = selectedElement.querySelector(':scope > .ais-shape-divider.ais-shape-bottom');
                    return d ? d.getAttribute('data-shape') || '' : '';
                })(),
                shapeColor: (function() {
                    const d = selectedElement.querySelector(':scope > .ais-shape-divider path');
                    return d ? (d.getAttribute('fill') || '') : '';
                })(),
                content: {
                    text: isPage ? '' : (selectedElement.textContent || '').trim(),
                    isHeading: /^H[1-6]$/.test(selectedElement.tagName),
                    headingLevel: /^H[1-6]$/.test(selectedElement.tagName) ? selectedElement.tagName.toLowerCase() : '',
                    isLink: linkState.isLink,
                    href: linkState.href,
                    newTab: linkState.newTab,
                    noFollow: linkState.noFollow,
                    // Wrapping the contents keeps the element's own tag and
                    // styling, so anything that holds text can take a link.
                    // Disclosure elements are excluded: a link wrapping a
                    // <details> breaks its toggle semantics, and a link
                    // inside a <summary> fights the native open/close.
                    // v7.0.1: social icons (SVG-only links) and images can
                    // also carry links - text content is not required when
                    // the element is already a link or contains only media.
                    canLink: !isPage
                        && selectedElement.tagName !== 'DETAILS'
                        && selectedElement.tagName !== 'SUMMARY'
                        && ( (selectedElement.textContent || '').trim() !== ''
                            || linkState.isLink
                            || selectedElement.tagName === 'IMG'
                            || isSvgEl(selectedElement)
                            || !!selectedElement.querySelector('svg, img') ),
                    // Editing text on an element that contains other elements
                    // would flatten them, so the panel warns instead.
                    hasChildren: hasElementChildren,
                    // Several parts and no words of its own: a box, not a text.
                    isBox: hasElementChildren && !ownsDirectText(selectedElement) && (selectedElement.children.length > 1 || selectedElement.hasAttribute('data-ais-global')),
                    collection: describeCollection(selectedElement),
                    isCustomHtml: selectedElement.getAttribute('data-ais-type') === 'custom-html',
                    innerHtml: selectedElement.getAttribute('data-ais-type') === 'custom-html' ? selectedElement.innerHTML : ''
                }
            }
        }, window.location.origin);

        // v6.7.0: tell the parent whether the selection lives inside a
        // global-section placeholder, so the Sections tab can offer detach.
        const globalHost = selectedElement.closest ? selectedElement.closest('[data-ais-global]') : null;
        window.parent.postMessage({
            type: 'ai-editor-global-selected',
            globalId: globalHost ? parseInt(globalHost.getAttribute('data-ais-global'), 10) || 0 : 0,
            globalTitle: globalHost ? (globalHost.getAttribute('data-ais-global-title') || '') : '',
            variant: globalHost ? (globalHost.getAttribute('data-ais-variant') || '') : ''
        }, window.location.origin);

        sendSectionContent();
        positionFloatingMenu();
    }

    function deselectElement() {
        hideColumnResizeHandles();
        if (selectedElement) {
            selectedElement.classList.remove('ai-editor-selected');
            selectedElement = null;
        }
        if (floatingMenu) {
            floatingMenu.style.display = 'none';
        }
        window.parent.postMessage({ type: 'ai-editor-deselected' }, window.location.origin);
        // v6.7.0: clear the global-sections context bar.
        window.parent.postMessage({ type: 'ai-editor-global-selected', globalId: 0, globalTitle: '' }, window.location.origin);
    }

    /**
     * Stops a link navigating while editing - but never while the link is
     * being text-edited, because preventDefault() there also blocks the
     * browser from placing the caret, which made button text impossible to
     * select or edit.
     */
    /**
     * Stop a link navigating, but let the click carry on.
     *
     * This used to call stopPropagation() as well, which meant the click
     * never reached the selection handler on <body> - so a link could not be
     * selected by clicking it, and therefore could not be edited either.
     * Following the link is what needs preventing; the event does not.
     */
    function blockLinkNavigation(e) {
        if (previewMode) return;
        const link = e.currentTarget;
        if (link && link.isContentEditable) return;
        e.preventDefault();
    }

    /**
     * Drag-to-select text only works if nothing in the ancestor chain is
     * draggable - otherwise the browser starts dragging the element (or the
     * link) instead of selecting the words. Every editable element has
     * draggable=true for the canvas drag-and-drop, so it has to be lifted
     * for the element and all its ancestors while editing, then restored.
     */
    function suspendDragForEditing(element) {
        const touched = [];
        let node = element;
        while (node && node !== document.body) {
            if (node.draggable) {
                touched.push(node);
                node.draggable = false;
            }
            node = node.parentElement;
        }
        element._aisDragSuspended = touched;
    }

    function restoreDragAfterEditing(element) {
        const touched = element._aisDragSuspended || [];
        touched.forEach(node => {
            if (!isLockedOrInsideLocked(node)) node.draggable = true;
        });
        element._aisDragSuspended = null;
    }

    function enableInlineEditing(element) {
        if(element && element.closest('[data-smx="shop"]')){
            window.parent.postMessage({type:'sm-shop-text'},location.origin);return;
        }
        if(element && (element.closest('[data-sm-field]') || element.querySelector('[data-sm-field]'))){
            window.parent.postMessage({type:'sm-bound'},location.origin);return;
        }
        pushHistory();
        element.setAttribute('contenteditable', 'true');
        suspendDragForEditing(element);
        element.focus();
        if (floatingMenu) floatingMenu.style.display = 'none';

        element.addEventListener('blur', function onBlur() {
            disableInlineEditing(element);
            element.removeEventListener('blur', onBlur);
        });

        element.addEventListener('keydown', function onKeyDown(e) {
            if (e.key === 'Enter' && !['P', 'DIV', 'SECTION'].includes(element.tagName)) {
                e.preventDefault();
                element.blur();
                element.removeEventListener('keydown', onKeyDown);
            }
        });
    }

    function disableInlineEditing(element) {
        element.removeAttribute('contenteditable');
        restoreDragAfterEditing(element);
        element.draggable = !isLockedOrInsideLocked(element);
        hideTextToolbar();
        if (selectedElement === element) {
            positionFloatingMenu();
        }
    }

    // 4. Create Floating Action Menu Overlay
    function createFloatingMenu() {
        if (document.getElementById('ai-editor-floating-menu')) return;

        floatingMenu = document.createElement('div');
        floatingMenu.id = 'ai-editor-floating-menu';
        floatingMenu.className = 'ai-editor-ui floating-menu';
        floatingMenu.style.display = 'none';

        floatingMenu.innerHTML = `
            <span class="floating-menu-tag" id="floating-menu-tag">DIV</span>
            <button class="floating-menu-btn btn-parent" id="floating-btn-parent" title="Select parent (e.g. the whole row)">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l-6-6 6-6"></path><path d="M3 12h12a6 6 0 0 1 6 6v2"></path></svg>
            </button>
            <button class="floating-menu-btn btn-up" title="Move Up">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"></polyline></svg>
            </button>
            <button class="floating-menu-btn btn-down" title="Move Down">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="floating-menu-divider"></div>
            <button class="floating-menu-btn btn-edit-text" id="floating-btn-edit-text" title="Edit text (or double-click it)" style="display:none;">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4z"></path></svg>
            </button>
            <button class="floating-menu-btn btn-image" id="floating-btn-image" title="Replace Image" style="display:none;">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
            </button>
            <button class="floating-menu-btn btn-icon" id="floating-btn-icon" title="Change Icon" style="display:none;">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polygon points="12 8 15 14 9 14"></polygon></svg>
            </button>
            <button class="floating-menu-btn btn-link" id="floating-btn-link" title="Edit Link" style="display:none;">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
            </button>
            <button class="floating-menu-btn btn-code" id="floating-btn-code" title="Edit this section's HTML">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>
            </button>
            <button class="floating-menu-btn btn-duplicate" title="Duplicate">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
            </button>
            <button class="floating-menu-btn btn-delete" title="Delete">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
            </button>
        `;

        document.body.appendChild(floatingMenu);

        floatingMenu.querySelector('#floating-btn-parent').addEventListener('click', function(e) {
            e.stopPropagation();
            selectParentElement();
        });
        floatingMenu.querySelector('.btn-up').addEventListener('click', moveElementUp);
        floatingMenu.querySelector('.btn-down').addEventListener('click', moveElementDown);
        floatingMenu.querySelector('#floating-btn-edit-text').addEventListener('click', function(e) {
            e.stopPropagation();
            if (selectedElement) enableInlineEditing(selectedElement);
        });
        floatingMenu.querySelector('#floating-btn-image').addEventListener('click', requestImageSwap);
        floatingMenu.querySelector('#floating-btn-icon').addEventListener('click', requestIconSwap);
        floatingMenu.querySelector('#floating-btn-link').addEventListener('click', function(e) {
            e.stopPropagation();
            // v7.0.1: quick link editing from the floating toolbar. Focuses
            // the Link URL field in the inspector's Content tab.
            window.parent.postMessage({ type: 'ai-editor-focus-link-field' }, window.location.origin);
        });
        floatingMenu.querySelector('#floating-btn-code').addEventListener('click', function(e) {
            e.stopPropagation();
            window.parent.postMessage({ type: 'ai-editor-open-code-editor' }, window.location.origin);
        });
        floatingMenu.querySelector('.btn-duplicate').addEventListener('click', duplicateElement);
        floatingMenu.querySelector('.btn-delete').addEventListener('click', deleteElement);
    }

    // ------------------------------------------------------------------
    // Inline rich-text toolbar
    //
    // Appears when text is selected inside an element that is being edited,
    // so part of a sentence can be bolded / italicised / coloured / linked
    // without touching the whole element.
    // ------------------------------------------------------------------
    let textToolbar = null;

    function createTextToolbar() {
        if (textToolbar) return textToolbar;

        textToolbar = document.createElement('div');
        textToolbar.id = 'ai-editor-text-toolbar';
        textToolbar.className = 'ai-editor-ui text-toolbar';
        textToolbar.style.display = 'none';

        textToolbar.innerHTML = `
            <button type="button" class="text-toolbar-btn" data-cmd="bold" title="Bold"><b>B</b></button>
            <button type="button" class="text-toolbar-btn" data-cmd="italic" title="Italic"><i>I</i></button>
            <button type="button" class="text-toolbar-btn" data-cmd="underline" title="Underline"><u>U</u></button>
            <span class="text-toolbar-divider"></span>
            <button type="button" class="text-toolbar-btn" data-cmd="createLink" title="Add link">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
            </button>
            <button type="button" class="text-toolbar-btn" data-cmd="unlink" title="Remove link">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 5.64a5 5 0 0 1 0 7.07l-1.72 1.71"></path><path d="M5.64 18.36a5 5 0 0 1 0-7.07l1.72-1.71"></path><line x1="2" y1="2" x2="22" y2="22"></line></svg>
            </button>
            <span class="text-toolbar-divider"></span>
            <label class="text-toolbar-btn text-toolbar-color" title="Text colour">
                <span class="text-toolbar-color-preview"></span>
                <input type="color" id="ai-editor-text-color" aria-label="Text colour" value="#1763eb" />
            </label>
            <button type="button" class="text-toolbar-btn" data-cmd="removeFormat" title="Clear formatting">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7V4h16v3"></path><path d="M5 20h6"></path><path d="M13 4L8 20"></path><line x1="15" y1="15" x2="21" y2="21"></line><line x1="21" y1="15" x2="15" y2="21"></line></svg>
            </button>
            <div class="text-toolbar-link-row" id="ai-editor-link-row">
                <input type="text" id="ai-editor-link-input" aria-label="Link address" placeholder="https://example.com" />
                <button type="button" class="text-toolbar-link-apply" id="ai-editor-link-apply">Apply</button>
                <button type="button" class="text-toolbar-link-cancel" id="ai-editor-link-cancel" title="Cancel">&times;</button>
            </div>
        `;

        document.body.appendChild(textToolbar);

        // mousedown must not steal focus from the contenteditable element,
        // otherwise the selection is gone before the command runs.
        textToolbar.addEventListener('mousedown', e => e.preventDefault());

        textToolbar.querySelectorAll('.text-toolbar-btn[data-cmd]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.preventDefault();
                e.stopPropagation();
                applyTextCommand(btn.getAttribute('data-cmd'));
            });
        });

        const colorInput = textToolbar.querySelector('#ai-editor-text-color');
        colorInput.addEventListener('input', e => {
            applyTextCommand('foreColor', e.target.value);
            const preview = textToolbar.querySelector('.text-toolbar-color-preview');
            if (preview) preview.style.background = e.target.value;
        });

        // --- Inline link editor (replaces the browser's prompt dialog) ---
        const linkInput = textToolbar.querySelector('#ai-editor-link-input');

        // The link row is a real input, so it must be allowed to take focus -
        // the toolbar-wide mousedown guard would otherwise block it.
        textToolbar.querySelector('.text-toolbar-link-row').addEventListener('mousedown', e => e.stopPropagation());

        textToolbar.querySelector('#ai-editor-link-apply').addEventListener('click', e => {
            e.preventDefault();
            commitLinkFromInput();
        });

        textToolbar.querySelector('#ai-editor-link-cancel').addEventListener('click', e => {
            e.preventDefault();
            closeLinkRow();
        });

        linkInput.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                commitLinkFromInput();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeLinkRow();
            }
        });

        return textToolbar;
    }

    // The selection is lost the moment focus moves into the URL field, so
    // it is stashed beforehand and restored just before the command runs.
    let savedLinkRange = null;

    function openLinkRow() {
        const toolbar = createTextToolbar();
        const selection = window.getSelection();
        if (!selection || selection.rangeCount === 0) return;

        savedLinkRange = selection.getRangeAt(0).cloneRange();

        // Pre-fill with the existing href when editing an existing link.
        let existing = '';
        let node = selection.anchorNode;
        while (node && node !== document.body) {
            if (node.tagName === 'A') { existing = node.getAttribute('href') || ''; break; }
            node = node.parentNode;
        }

        toolbar.classList.add('link-open');
        const input = toolbar.querySelector('#ai-editor-link-input');
        input.value = existing;
        setTimeout(() => { input.focus(); input.select(); }, 0);
    }

    function closeLinkRow() {
        if (!textToolbar) return;
        textToolbar.classList.remove('link-open');
        restoreLinkRange();
        savedLinkRange = null;
    }

    function restoreLinkRange() {
        if (!savedLinkRange) return;
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(savedLinkRange);
    }

    function commitLinkFromInput() {
        if (!textToolbar) return;
        const input = textToolbar.querySelector('#ai-editor-link-input');
        const url = (input.value || '').trim();
        const editable = getActiveEditableElement();

        restoreLinkRange();
        textToolbar.classList.remove('link-open');

        if (!editable) { savedLinkRange = null; return; }
        editable.focus();
        restoreLinkRange();

        pushHistory();

        if (url === '') {
            document.execCommand('unlink', false, null);
        } else {
            document.execCommand('createLink', false, url);
            editable.querySelectorAll('a:not(.ai-editor-link-disabled)').forEach(link => {
                link.classList.add('ai-editor-link-disabled');
                link.addEventListener('click', ev => { ev.preventDefault(); ev.stopPropagation(); });
            });
        }

        savedLinkRange = null;
        positionTextToolbar();
    }

    function applyTextCommand(cmd, value) {
        const editable = getActiveEditableElement();
        if (!editable) return;

        editable.focus();

        try {
            // Produce <span style="..."> rather than legacy <font> tags.
            document.execCommand('styleWithCSS', false, true);
        } catch (err) { /* not supported everywhere, harmless */ }

        if (cmd === 'createLink') {
            openLinkRow();
            return;
        } else if (cmd === 'foreColor') {
            document.execCommand('foreColor', false, value);
        } else {
            document.execCommand(cmd, false, null);
        }

        positionTextToolbar();
    }

    function getActiveEditableElement() {
        const active = document.activeElement;
        if (active && active.getAttribute && active.getAttribute('contenteditable') === 'true') {
            return active;
        }
        if (selectedElement && selectedElement.getAttribute('contenteditable') === 'true') {
            return selectedElement;
        }
        return null;
    }

    function positionTextToolbar() {
        const toolbar = createTextToolbar();

        // While the link field is open the caret sits in that input, not in
        // the page - keep the toolbar put instead of hiding it underneath.
        if (toolbar.classList.contains('link-open')) return;

        const editable = getActiveEditableElement();
        const selection = window.getSelection();

        if (!editable || !selection || selection.isCollapsed || selection.rangeCount === 0) {
            toolbar.style.display = 'none';
            return;
        }

        const range = selection.getRangeAt(0);
        if (!editable.contains(range.commonAncestorContainer)) {
            toolbar.style.display = 'none';
            return;
        }

        const rect = range.getBoundingClientRect();
        if (!rect || (rect.width === 0 && rect.height === 0)) {
            toolbar.style.display = 'none';
            return;
        }

        toolbar.style.visibility = 'hidden';
        toolbar.style.display = 'flex';
        const tbHeight = toolbar.offsetHeight || 34;
        const tbWidth = toolbar.offsetWidth || 240;

        let top = rect.top + window.scrollY - tbHeight - 8;
        if (top < window.scrollY + 2) {
            top = rect.bottom + window.scrollY + 8;
        }

        let left = rect.left + window.scrollX + (rect.width / 2) - (tbWidth / 2);
        const maxLeft = window.scrollX + document.documentElement.clientWidth - tbWidth - 4;
        if (left > maxLeft) left = maxLeft;
        if (left < window.scrollX + 4) left = window.scrollX + 4;

        toolbar.style.top = `${top}px`;
        toolbar.style.left = `${left}px`;
        toolbar.style.visibility = 'visible';
    }

    function hideTextToolbar() {
        if (textToolbar) textToolbar.style.display = 'none';
    }

    function positionFloatingMenu() {
        if (!selectedElement || !floatingMenu) return;

        const rect = selectedElement.getBoundingClientRect();

        // A hidden (display:none) element has a zero-size rect - pinning the
        // menu at (0,0) would be misleading, so just keep it hidden instead.
        if (rect.width === 0 && rect.height === 0) {
            floatingMenu.style.display = 'none';
            return;
        }

        const imageBtn = document.getElementById('floating-btn-image');
        const iconBtn = document.getElementById('floating-btn-icon');

        const isImg = selectedElement.tagName === 'IMG' || selectedElement.querySelectorAll('img').length === 1;
        const hasBg = (window.getComputedStyle(selectedElement).backgroundImage || '').includes('url(');

        if (isImg || hasBg) {
            imageBtn.style.display = 'flex';
        } else {
            imageBtn.style.display = 'none';
        }

        const isIcon = selectedElement.classList.contains('ai-icon-badge') ||
                       isIconSvg(selectedElement) ||
                       selectedElement.getAttribute('data-ai-type') === 'icon' ||
                       !!selectedElement.closest('.ai-icon-badge');

        if (isIcon) {
            iconBtn.style.display = 'flex';
        } else {
            iconBtn.style.display = 'none';
        }

        // Offer inline text editing on anything that actually carries text.
        const editTextBtn = document.getElementById('floating-btn-edit-text');
        if (editTextBtn) {
            editTextBtn.style.display = canInlineEditElement(selectedElement) ? 'flex' : 'none';
        }

        // v7.0.1: show the link button for anything that can carry a link,
        // including social icons (SVG-only) and images.
        const linkBtn = document.getElementById('floating-btn-link');
        if (linkBtn) {
            const linkInfo = linkStateOf(selectedElement);
            const canHaveLink = linkInfo.isLink
                || selectedElement.tagName === 'IMG'
                || isSvgEl(selectedElement)
                || selectedElement.querySelector('svg, img')
                || (selectedElement.textContent || '').trim() !== '';
            linkBtn.style.display = canHaveLink ? 'flex' : 'none';
        }

        document.getElementById('floating-menu-tag').textContent = selectedElement.tagName;

        // Measure the menu before positioning so it is never clamped on top
        // of the element it controls (which made its buttons unclickable and
        // hid the selected text underneath it).
        floatingMenu.style.visibility = 'hidden';
        floatingMenu.style.display = 'flex';
        const menuHeight = floatingMenu.offsetHeight || 34;
        const menuWidth = floatingMenu.offsetWidth || 200;
        const gap = 6;

        let top = rect.top + window.scrollY - menuHeight - gap;
        if (top < window.scrollY + 2) {
            // No room above - flip underneath the element instead of overlapping it.
            top = rect.bottom + window.scrollY + gap;
        }

        let left = rect.left + window.scrollX;
        const maxLeft = window.scrollX + document.documentElement.clientWidth - menuWidth - 4;
        if (left > maxLeft) left = maxLeft;
        if (left < window.scrollX + 4) left = window.scrollX + 4;

        floatingMenu.style.top = `${top}px`;
        floatingMenu.style.left = `${left}px`;
        floatingMenu.style.visibility = 'visible';
    }

    /**
     * Walks the selection up one level - the quickest way to grab a whole
     * row/section (so it can be duplicated or moved as a unit) after
     * clicking something inside it like a card or a heading.
     */
    function selectParentElement() {
        if (!selectedElement) return;
        // v6.5.1: walking past the top-level section selects the Page node
        // (<body>) for page-level styling instead of giving up.
        if (selectedElement === document.body) return;
        let parent = selectedElement.parentElement;
        while (parent && parent !== document.body && isEditorUI(parent)) {
            parent = parent.parentElement;
        }
        if (!parent || parent.tagName === 'HTML') return;

        ensureAisId(parent);
        revealElement(parent);
        selectElement(parent);
    }

    /**
     * Put a link on the selection, change it, or take it off again.
     *
     * An element that is already an <a> is edited in place. Anything else has
     * its contents wrapped, which keeps the element's own tag, classes and
     * styling intact - turning an <h2> into an <a> would lose its heading
     * semantics and every rule written for h2.
     */
    function applyLinkToSelection(options) {
        if (!selectedElement || isLockedOrInsideLocked(selectedElement)) return null;

        const href = (options.href || '').trim();
        // v7.0.1: use linkStateOf to find the anchor, which now also detects
        // parent anchors (e.g. SVG inside a social <a>). This prevents nesting
        // a new <a> inside an existing one.
        const state = linkStateOf(selectedElement);
        let anchor = state.anchor || null;
        if (!anchor) {
            anchor = selectedElement.tagName === 'A'
                ? selectedElement
                : selectedElement.querySelector(':scope > a[data-ais-link="1"]');
        }

        // No URL means remove the link but keep everything it wrapped.
        // v7.0.1: if the selected element IS the link (e.g. a social icon
        // <a>), clear its href instead of unwrapping (which would delete it).
        if (href === '') {
            if (!anchor) return selectedElement;
            if (anchor === selectedElement) {
                anchor.removeAttribute('href');
                anchor.removeAttribute('target');
                anchor.removeAttribute('rel');
                return selectedElement;
            }

            while (anchor.firstChild) {
                anchor.parentNode.insertBefore(anchor.firstChild, anchor);
            }
            anchor.remove();

            return selectedElement;
        }

        if (!anchor) {
            anchor = document.createElement('a');
            anchor.setAttribute('data-ais-link', '1');
            // v7.0.5: void elements (IMG, BR, HR, etc.) cannot have children.
            // Wrap the element itself instead of trying to put an anchor inside it.
            const VOID_ELEMENTS = ['IMG', 'BR', 'HR', 'INPUT', 'SOURCE', 'TRACK', 'WBR', 'AREA', 'BASE', 'COL', 'EMBED', 'LINK', 'META', 'PARAM'];
            if (VOID_ELEMENTS.indexOf(selectedElement.tagName) !== -1) {
                selectedElement.parentNode.insertBefore(anchor, selectedElement);
                anchor.appendChild(selectedElement);
            } else {
                while (selectedElement.firstChild) {
                    anchor.appendChild(selectedElement.firstChild);
                }
                selectedElement.appendChild(anchor);
            }
        }

        anchor.setAttribute('href', href);

        if (options.newTab) {
            anchor.setAttribute('target', '_blank');
        } else {
            anchor.removeAttribute('target');
        }

        // rel carries two independent flags, so it is rebuilt rather than
        // overwritten - noopener belongs with target=_blank regardless of
        // what the author chose about nofollow.
        const rel = [];
        if (options.newTab) rel.push('noopener', 'noreferrer');
        if (options.noFollow) rel.push('nofollow');

        if (rel.length) {
            anchor.setAttribute('rel', rel.join(' '));
        } else {
            anchor.removeAttribute('rel');
        }

        return anchor;
    }

    /**
     * The link state of the selection, whether it is an <a> or wraps one.
     */
    function linkStateOf(el) {
        if (!el) return { isLink: false, href: '', newTab: false, noFollow: false };

        // v7.0.1: also detect when the selected element sits INSIDE a link
        // (e.g. clicking the SVG icon inside a social <a>). Walk up to find
        // the nearest ancestor anchor.
        var anchor = el.tagName === 'A'
            ? el
            : (el.querySelector(':scope > a[data-ais-link="1"]') || null);
        if (!anchor && el.closest) {
            anchor = el.closest('a[href]');
        }

        if (!anchor) return { isLink: false, href: '', newTab: false, noFollow: false };

        const rel = (anchor.getAttribute('rel') || '').toLowerCase();

        return {
            isLink: true,
            href: anchor.getAttribute('href') || '',
            newTab: anchor.getAttribute('target') === '_blank',
            noFollow: rel.indexOf('nofollow') !== -1,
            anchor: anchor
        };
    }

    // 5. Action Handlers
    function moveElementUp(e) {
        e.stopPropagation();
        if (!selectedElement) return;
        pushHistory();
        if (moveSiblingUp(selectedElement)) {
            positionFloatingMenu();
            updateNavigator();
        }
    }

    function moveElementDown(e) {
        e.stopPropagation();
        if (!selectedElement) return;
        pushHistory();
        if (moveSiblingDown(selectedElement)) {
            positionFloatingMenu();
            updateNavigator();
        }
    }

    function duplicateElement(e) {
        e.stopPropagation();
        if (!selectedElement) return;

        pushHistory();
        const clone = duplicateElementNode(selectedElement);
        if (!clone) return;

        selectElement(clone);
        updateNavigator();
    }

    function deleteElement(e) {
        e.stopPropagation();
        if (!selectedElement) return;

        pushHistory();
        if (deleteElementNode(selectedElement)) {
            deselectElement();
            updateNavigator();
        }
    }

    /* ======================================================================
       v7.0.0: right-click context menu - Copy / Paste / Duplicate /
       Copy Styles / Paste Styles / Save to My Designs / Delete
       ====================================================================== */
    let aisContextMenu = null;
    let aisClipboardHtml = null;
    let aisClipboardStyles = null; // { css, sourceId }

    function ensureContextMenuStyle() {
        if (document.getElementById('ais-context-menu-style')) return;
        const style = document.createElement('style');
        style.id = 'ais-context-menu-style';
        // v7.0.0: Kadence-inspired polish - cleaner spacing, subtler hovers,
        // professional dividers (user request 2026-09-30).
        style.textContent =
            '.ais-context-menu{position:fixed;z-index:100000;min-width:220px;background:#fff;' +
            'border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 16px 40px rgba(15,23,42,.16), 0 2px 8px rgba(15,23,42,.08);' +
            'padding:6px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}' +
            '.ais-context-menu button{display:flex;align-items:center;gap:10px;width:100%;border:none;' +
            'background:none;padding:10px 14px;font-size:13.5px;font-weight:500;color:#334155;border-radius:8px;cursor:pointer;' +
            'text-align:left;transition:background .12s ease,color .12s ease;}' +
            '.ais-context-menu button:hover{background:#f1f5f9;color:#0f172a;}' +
            '.ais-context-menu button:disabled{opacity:.38;cursor:default;}' +
            '.ais-context-menu button:disabled:hover{background:none;color:#334155;}' +
            '.ais-context-menu .ctx-sep{height:1px;background:#eef2f7;margin:6px 8px;}' +
            '.ais-context-menu .ctx-danger{color:#dc2626;}' +
            '.ais-context-menu .ctx-danger:hover{background:#fef2f2;color:#b91c1c;}' +
            '.ais-context-menu .ctx-kbd{margin-left:auto;font-size:11px;color:#94a3b8;font-weight:400;}';
        (document.head || document.documentElement).appendChild(style);
    }

    function hideContextMenu() {
        if (aisContextMenu) {
            aisContextMenu.remove();
            aisContextMenu = null;
        }
        contextMenuTarget = null;
    }

    function handleContextMenu(e) {
        // Never hijack right-click inside text editing or the editor's own UI.
        if (e.target.closest('[contenteditable="true"], input, textarea, .ais-context-menu, #ai-editor-floating-menu')) {
            return;
        }
        e.preventDefault();
        hideContextMenu();

        // v7.0.0: do NOT change the visual selection on right-click (user
        // request 2026-09-30). Store the right-clicked element separately so
        // the menu actions target it without selecting it.
        const clicked = e.target.closest('[data-ais-id], body');
        contextMenuTarget = (clicked && clicked !== document.body) ? clicked : null;

        ensureContextMenuStyle();
        const menu = document.createElement('div');
        menu.className = 'ais-context-menu';

        const addItem = (label, kbd, fn, opts) => {
            opts = opts || {};
            const btn = document.createElement('button');
            btn.innerHTML = '<span></span>' + (kbd ? '<span class="ctx-kbd">' + kbd + '</span>' : '');
            btn.querySelector('span').textContent = label;
            if (opts.danger) btn.classList.add('ctx-danger');
            if (opts.disabled) btn.disabled = true;
            btn.addEventListener('click', (ev) => {
                ev.stopPropagation();
                hideContextMenu();
                fn();
            });
            menu.appendChild(btn);
        };
        const addSep = () => {
            const s = document.createElement('div');
            s.className = 'ctx-sep';
            menu.appendChild(s);
        };

        // v7.0.0: menu actions target the right-clicked element
        // (contextMenuTarget), not the visual selection.
        const menuTarget = () => contextMenuTarget || selectedElement;
        const hasSel = !!menuTarget() && !isPageNode(menuTarget());
        addItem('Copy', 'Ctrl+C', () => { const t = menuTarget(); if (t && !isPageNode(t)) { const prev = selectedElement; selectedElement = t; copySelectedElement(); selectedElement = prev; } }, { disabled: !hasSel });
        addItem('Paste', 'Ctrl+V', pasteClipboardElement, { disabled: !aisClipboardHtml });
        addItem('Duplicate', 'Ctrl+D', () => { const t = menuTarget(); if (t) { const prev = selectedElement; selectedElement = t; duplicateElement({ stopPropagation: () => {} }); selectedElement = prev; } }, { disabled: !hasSel });
        if (!document.documentElement.classList.contains('ais-simple-editor-mode')) {
            addSep();
            addItem('Copy Styles', '', () => { const t = menuTarget(); if (t) { const prev = selectedElement; selectedElement = t; copySelectedStyles(); selectedElement = prev; } }, { disabled: !hasSel });
            addItem('Paste Styles', '', () => { const t = menuTarget(); if (t) { const prev = selectedElement; selectedElement = t; pasteCopiedStyles(); selectedElement = prev; } }, { disabled: !hasSel || !aisClipboardStyles });
            addSep();
            addItem('Save as template', '', () => { const t = menuTarget(); if (t) { const prev = selectedElement; selectedElement = t; saveSelectedAsDesign(); selectedElement = prev; } }, { disabled: !hasSel });
        }
        addSep();
        addItem('Delete', 'Del', () => { const t = menuTarget(); if (t) { const prev = selectedElement; selectedElement = t; deleteElement({ stopPropagation: () => {} }); selectedElement = prev; } }, { disabled: !hasSel, danger: true });

        document.body.appendChild(menu);
        aisContextMenu = menu;

        // Keep the menu inside the viewport.
        const rect = menu.getBoundingClientRect();
        let x = e.clientX, y = e.clientY;
        if (x + rect.width > window.innerWidth - 8) x = window.innerWidth - rect.width - 8;
        if (y + rect.height > window.innerHeight - 8) y = window.innerHeight - rect.height - 8;
        menu.style.left = Math.max(8, x) + 'px';
        menu.style.top = Math.max(8, y) + 'px';

        // Dismiss on any click elsewhere, scroll or Escape.
        setTimeout(() => {
            document.addEventListener('click', hideContextMenu, { once: true });
            document.addEventListener('scroll', hideContextMenu, { once: true, capture: true });
        }, 0);
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') hideContextMenu();
    });

    function copySelectedElement() {
        if (!selectedElement || isPageNode(selectedElement)) return;
        aisClipboardHtml = selectedElement.outerHTML;
    }

    function pasteClipboardElement() {
        if (!aisClipboardHtml) return;
        const tpl = document.createElement('template');
        tpl.innerHTML = aisClipboardHtml.trim();
        const node = tpl.content.firstElementChild;
        if (!node) return;
        pushHistory();
        // Fresh ids so the clone never shares managed rules with the original.
        const all = [node].concat(Array.from(node.querySelectorAll('[data-ais-id]')));
        all.forEach(n => n.removeAttribute('data-ais-id'));
        const anchor = componentHost(selectedElement) || selectedElement;
        if (anchor && anchor.parentNode && !isPageNode(anchor)) {
            anchor.parentNode.insertBefore(node, anchor.nextSibling);
        } else {
            document.body.appendChild(node);
        }
        adoptNewMarkup(node);
        selectElement(node);
        node.scrollIntoView({ behavior: 'smooth', block: 'center' });
        updateNavigator();
    }

    function copySelectedStyles() {
        if (!selectedElement) return;
        const sourceId=ensureAisId(selectedElement);
        const data=getElementDesignData();
        if(!data)return;
        const computed=getComputedStyle(selectedElement);
        const values=document.createElement('span').style;
        for(const prop of ['color','background-color','font-family','font-weight','font-size','font-style','line-height','letter-spacing','text-align','text-transform','border-radius','box-shadow']){
            const value=computed.getPropertyValue(prop);
            if(value)values.setProperty(prop,value,'important');
        }
        const base='[data-ais-id="'+CSS.escape(sourceId)+'"]{'+values.cssText+'}';
        data.css=base+' '+data.css;
        aisClipboardStyles = {
            css: data.css,
            sourceId: selectedElement.getAttribute('data-ais-id') || ''
        };
    }

    function pasteCopiedStyles() {
        if (!selectedElement || !aisClipboardStyles || !aisClipboardStyles.css) return;
        const targetId = ensureAisId(selectedElement);
        const sourceId = aisClipboardStyles.sourceId;
        if (!sourceId || sourceId === targetId) return;
        pushHistoryDebounced();
        let css = aisClipboardStyles.css.split(`[data-ais-id="${sourceId}"]`).join(`[data-ais-id="${targetId}"]`);
        const styleEl = getResponsiveStyleEl();
        const sheet = styleEl.sheet;
        const tmp = document.createElement('style');
        tmp.textContent = css;
        document.head.appendChild(tmp);
        try {
            const tmpSheet = tmp.sheet;
            for (let i = 0; i < tmpSheet.cssRules.length; i++) {
                sheet.insertRule(tmpSheet.cssRules[i].cssText, sheet.cssRules.length);
            }
        } catch (err) { /* ignore malformed */ }
        document.head.removeChild(tmp);
        // Refresh the panel so the pasted values show immediately.
        selectElement(selectedElement, 'paste-styles');
    }

    function saveSelectedAsDesign() {
        if (!selectedElement) return;
        const data = getElementDesignData();
        window.parent.postMessage({
            type: 'ai-editor-design-data',
            ok: !!data,
            html: data ? data.html : '',
            css: data ? data.css : ''
        }, window.location.origin);
    }

    // Keyboard shortcuts for copy/paste/delete (ignored while typing).
    document.addEventListener('keydown', (e) => {
        const tag = (e.target.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || e.target.isContentEditable) return;
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'c' && selectedElement && !isPageNode(selectedElement)) {
            e.preventDefault();
            copySelectedElement();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'v' && aisClipboardHtml) {
            e.preventDefault();
            pasteClipboardElement();
        } else if ((e.key === 'Delete' || e.key === 'Backspace') && selectedElement && !isPageNode(selectedElement)) {
            e.preventDefault();
            deleteElement({ stopPropagation: () => {} });
        }
    });

    // v7.0.0: shape dividers. SVG waves/curves pinned to the top or bottom
    // of the selected section. The shapes are real DOM (not background
    // images) so they stay crisp and editable.
    const AIS_SHAPE_PATHS = {
        wave: 'M0,60 C300,120 900,0 1200,60 L1200,120 L0,120 Z',
        curve: 'M0,64 C400,120 800,8 1200,64 L1200,120 L0,120 Z',
        triangle: 'M0,120 L600,8 L1200,120 Z',
        tilt: 'M0,120 L1200,20 L1200,120 Z'
    };
    function applyShapeDivider(position, shape, color) {
        if (!selectedElement) return;
        pushHistoryDebounced();
        const cls = position === 'top' ? 'ais-shape-top' : 'ais-shape-bottom';
        // Remove any existing divider at this position.
        const existing = selectedElement.querySelector(':scope > .ais-shape-divider.' + cls);
        if (existing) existing.remove();

        if (shape && AIS_SHAPE_PATHS[shape]) {
            const aisId = ensureAisId(selectedElement);
            // The divider is absolutely positioned; the section must be a
            // positioning context.
            const comp = window.getComputedStyle(selectedElement);
            if (comp.position === 'static') {
                setManagedStyle(aisId, 'desktop', 'position', 'relative');
            }
            const div = document.createElement('div');
            div.className = 'ais-shape-divider ' + cls;
            div.setAttribute('data-shape', shape);
            const flip = position === 'top' ? ' transform="scale(1,-1) translate(0,-120)"' : '';
            div.innerHTML = '<svg viewBox="0 0 1200 120" preserveAspectRatio="none" style="width:100%;height:100%;display:block;">' +
                '<path d="' + AIS_SHAPE_PATHS[shape] + '"' + flip + ' fill="' + (color || '#ffffff') + '"/></svg>';
            // Inline critical layout so it renders even before page CSS.
            div.style.cssText = 'position:absolute;left:0;right:0;width:100%;height:90px;z-index:2;pointer-events:none;overflow:hidden;' +
                (position === 'top' ? 'top:0;' : 'bottom:0;');
            if (position === 'top') {
                selectedElement.insertBefore(div, selectedElement.firstChild);
            } else {
                selectedElement.appendChild(div);
            }
        }
        // Refresh the panel read-back.
        selectElement(selectedElement, 'shape-divider');
    }

    /* ======================================================================
       v7.0.0: spotlight mode - dim everything except the selected element.
       A fixed frame tracks the selection; its giant box-shadow dims the
       rest of the page.
       ====================================================================== */
    let spotlightEl = null;
    let spotlightActive = false;
    function toggleSpotlight(on) {
        spotlightActive = on;
        if (!on) {
            if (spotlightEl) { spotlightEl.remove(); spotlightEl = null; }
            return;
        }
        if (!spotlightEl) {
            spotlightEl = document.createElement('div');
            spotlightEl.id = 'ais-spotlight';
            spotlightEl.style.cssText = 'position:fixed;z-index:99997;pointer-events:none;' +
                'border:2px solid #1763eb;border-radius:4px;' +
                'box-shadow:0 0 0 9999px rgba(15,23,42,.55);transition:all .2s ease;';
            document.body.appendChild(spotlightEl);
        }
        positionSpotlight();
    }
    function positionSpotlight() {
        if (!spotlightActive || !spotlightEl) return;
        if (!selectedElement) {
            spotlightEl.style.display = 'none';
            return;
        }
        const r = selectedElement.getBoundingClientRect();
        spotlightEl.style.display = 'block';
        spotlightEl.style.left = (r.left - 4) + 'px';
        spotlightEl.style.top = (r.top - 4) + 'px';
        spotlightEl.style.width = (r.width + 8) + 'px';
        spotlightEl.style.height = (r.height + 8) + 'px';
    }
    window.addEventListener('scroll', positionSpotlight, true);
    window.addEventListener('resize', positionSpotlight);

    /* ======================================================================
       v7.0.0: column drag-resize with live percentages.
       When a CSS grid with 2+ columns is selected, draggable handles appear
       on the column gutters. Dragging rebalances the two adjacent tracks
       and writes the result to the managed stylesheet as percentages.
       ====================================================================== */
    let columnHandles = [];

    function ensureColumnHandleStyle() {
        if (document.getElementById('ais-column-handle-style')) return;
        const style = document.createElement('style');
        style.id = 'ais-column-handle-style';
        style.textContent =
            '.ais-col-handle{position:absolute;top:0;bottom:0;width:10px;margin-left:-5px;cursor:col-resize;z-index:99999;}' +
            '.ais-col-handle::after{content:"";position:absolute;top:0;bottom:0;left:4px;width:2px;' +
            'background:#1763eb;opacity:0;transition:opacity .15s;}' +
            '.ais-col-handle:hover::after,.ais-col-handle.ais-dragging::after{opacity:1;}' +
            '.ais-col-tip{position:fixed;z-index:100001;background:#1f2937;color:#fff;font-size:11px;' +
            'font-weight:600;padding:4px 10px;border-radius:6px;pointer-events:none;white-space:nowrap;' +
            'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;transform:translate(-50%,-140%);}';
        (document.head || document.documentElement).appendChild(style);
    }

    function isResizableGrid(el) {
        if (!el || el.nodeType !== 1) return false;
        const comp = window.getComputedStyle(el);
        if (comp.display !== 'grid' && comp.display !== 'inline-grid') return false;
        const cols = comp.gridTemplateColumns.split(' ').filter(Boolean);
        return cols.length >= 2;
    }

    let columnHostStyle = null;
    function hideColumnResizeHandles() {
        if (columnHostStyle) { columnHostStyle.remove(); columnHostStyle = null; }
        columnHandles.forEach(h => h.remove());
        columnHandles = [];
        const tip = document.querySelector('.ais-col-tip');
        if (tip) tip.remove();
    }

    function showColumnResizeHandles(grid) {
        hideColumnResizeHandles();
        if (!isResizableGrid(grid)) return;
        ensureColumnHandleStyle();

        const comp = window.getComputedStyle(grid);
        const trackPx = comp.gridTemplateColumns.split(' ').map(v => parseFloat(v)).filter(v => v > 0);
        if (trackPx.length < 2) return;
        const gap = parseFloat(comp.columnGap) || 0;

        // Ensure the grid can host absolutely-positioned handles.
        // A rule instead of an inline style: selecting a grid must not change the page.
        const origPosition = undefined;
        if (comp.position === 'static') {
            columnHostStyle = document.createElement('style');
            columnHostStyle.className = 'ai-editor-ui';
            columnHostStyle.textContent = '[data-ais-id="' + ensureAisId(grid) + '"]{position:relative}';
            document.head.appendChild(columnHostStyle);
        }

        const gridRect = grid.getBoundingClientRect();
        let offsetX = 0;
        const boundaries = [];
        for (let i = 0; i < trackPx.length - 1; i++) {
            offsetX += trackPx[i] + gap;
            boundaries.push(offsetX);
        }

        boundaries.forEach((bx, idx) => {
            const handle = document.createElement('div');
            handle.className = 'ais-col-handle ai-editor-ui';
            handle.style.left = bx + 'px';
            handle.dataset.colIndex = idx;
            handle.addEventListener('mousedown', (e) => startColumnDrag(e, grid, idx, trackPx, gap, origPosition));
            grid.appendChild(handle);
            columnHandles.push(handle);
        });
    }

    function startColumnDrag(e, grid, colIndex, trackPx, gap, origPosition) {
        e.preventDefault();
        e.stopPropagation();
        const handle = columnHandles[colIndex];
        if (handle) handle.classList.add('ais-dragging');

        const gridRect = grid.getBoundingClientRect();
        const gridWidth = gridRect.width;
        const startX = e.clientX;
        const startTracks = trackPx.slice();

        // Tooltip showing live percentages.
        const tip = document.createElement('div');
        tip.className = 'ais-col-tip';
        document.body.appendChild(tip);

        const updateTip = (leftPct, rightPct) => {
            tip.textContent = Math.round(leftPct) + '% / ' + Math.round(rightPct) + '%';
            tip.style.left = e.clientX + 'px';
            tip.style.top = gridRect.top + 'px';
        };

        const onMove = (ev) => {
            const dx = ev.clientX - startX;
            const totalPx = startTracks[colIndex] + startTracks[colIndex + 1];
            let leftPx = startTracks[colIndex] + dx;
            // Keep at least 5% on each side.
            const minPx = gridWidth * 0.05;
            leftPx = Math.max(minPx, Math.min(totalPx - minPx, leftPx));
            const rightPx = totalPx - leftPx;

            const newTracks = startTracks.slice();
            newTracks[colIndex] = leftPx;
            newTracks[colIndex + 1] = rightPx;
            const pcts = newTracks.map(px => (px / gridWidth * 100).toFixed(2) + '%');
            grid.style.gridTemplateColumns = pcts.join(' ');

            updateTip(leftPx / gridWidth * 100, rightPx / gridWidth * 100);
            tip.style.left = ev.clientX + 'px';
        };

        const onUp = () => {
            document.removeEventListener('mousemove', onMove);
            document.removeEventListener('mouseup', onUp);
            if (handle) handle.classList.remove('ais-dragging');
            tip.remove();

            // Commit to the managed stylesheet so it saves and responds.
            const finalCss = grid.style.gridTemplateColumns;
            if (finalCss) {
                pushHistoryDebounced();
                const gridId = ensureAisId(grid);
                setManagedStyle(gridId, currentEditDevice, 'grid-template-columns', finalCss);
                grid.style.gridTemplateColumns = '';
                stackOnPhones(grid, currentEditDevice);
            }
            if (origPosition !== undefined && grid.style.position === 'relative' && !origPosition) {
                grid.style.position = '';
            }
            // Rebuild handles at the new positions.
            showColumnResizeHandles(grid);
        };

        document.addEventListener('mousemove', onMove);
        document.addEventListener('mouseup', onUp);
    }

    // Show handles whenever a grid gets selected.
    const origSelectElement = selectElement;
    selectElement = function(element, source) {
        hideColumnResizeHandles();
        origSelectElement(element, source);
        positionSpotlight();
        if (element && isResizableGrid(element)) {
            // Wait a tick so the selection outline settles first.
            setTimeout(() => { if (selectedElement === element) showColumnResizeHandles(element); }, 60);
        } else if (element) {
            // Also catch grids nested one level in (row inner containers).
            const inner = element.querySelector && element.querySelector(':scope > [style*="grid"], :scope > div');
            if (inner && isResizableGrid(inner)) {
                setTimeout(() => { if (selectedElement === element) showColumnResizeHandles(inner); }, 60);
            }
        }
    };

    function requestImageSwap(e) {
        if (e && e.stopPropagation) e.stopPropagation();
        if (!selectedElement) return;

        const isImg = selectedElement.tagName === 'IMG';
        const childImg = selectedElement.querySelector ? selectedElement.querySelector('img') : null;
        const target = isImg ? selectedElement : (childImg || selectedElement);

        const tempId = 'ai_img_' + Date.now() + '_' + Math.random().toString(36).substr(2, 7);
        target.setAttribute('data-ai-editor-temp-id', tempId);

        window.parent.postMessage({
            type: 'ai-editor-request-media',
            elementId: tempId
        }, window.location.origin);
    }

    function requestIconSwap(e) {
        e.stopPropagation();
        window.parent.postMessage({
            type: 'ai-editor-request-icon-picker'
        }, window.location.origin);
    }

    // 6. Handle parent events
    function smxRead(el){
        const box=el.closest('section[data-smx]');
        if(!box)return null;
        const kind=box.dataset.smx;
        let value=box.dataset.value||'';
        if(kind==='clock'&&value&&Number.isFinite(Date.parse(value))){
            const t=new Date(value);value=new Date(t.getTime()-t.getTimezoneOffset()*60000).toISOString().slice(0,16);
        }
        return {layout:Object.fromEntries(['wide','mid','small','gap','pad','mode','batch','tags','effect'].map(k=>[k,box.dataset[k]])),cards:box.querySelector('.smx-cards')?.children.length,ratings:[...box.querySelectorAll('meter')].map(m=>m.value),kind,id:ensureAisId(box),value:value||(kind==='posts'?'3':''),count:kind==='reviews'?box.querySelectorAll('.smx-rail>figure').length:box.querySelectorAll(':scope>div').length};
    }
    function smxApply({id,kind,props}){
        if(!selectedElement||!props)return;
        const box=selectedElement.closest('section[data-smx]');
        if(!box||box.dataset.smx!==kind||box.dataset.aisId!==id||isLockedOrInsideLocked(box))return;
        const node=(tag,label='')=>{const n=document.createElement(tag);n.textContent=label;return n;};
        const safe=url=>{try{return typeof url==='string' && /^https?:\/\//i.test(url) && ['http:','https:'].includes(new URL(url).protocol)}catch{return false;}};
        if(props.layout){
            const rules={effect:['none','lift'],wide:['auto','1','2','3','4','5','6'],mid:['auto','1','2','3','4'],small:['auto','1','2'],gap:['0','8','16','24','32','48'],pad:['0','8','16','24','32','48'],mode:['grid','flow','masonry'],batch:['0','2','3','4','6','9','12']};
            pushHistory();
            for(const [k,choices] of Object.entries(rules)){
                if(choices.includes(props.layout[k]))box.dataset[k]=props.layout[k];
            }
            if(typeof props.layout.tags==='string')box.dataset.tags=props.layout.tags.slice(0,800);
        }else if(props.card){
            const list=box.querySelector(':scope>.smx-cards');
            if(!list||!list.lastElementChild)return;
            if(props.card===1&&list.children.length<24){
                const copy=list.lastElementChild.cloneNode(true);
                [copy,...copy.querySelectorAll('*')].forEach(n=>{n.removeAttribute('id');n.removeAttribute('data-ais-id');n.classList.remove('ai-editor-selected')});
                pushHistory();list.append(copy);
            }else if(props.card===-1&&list.children.length>1){pushHistory();list.lastElementChild.remove();}
        }else if(kind==='chart'&&Array.isArray(props.ratings)){
            pushHistory();
            box.querySelectorAll('meter').forEach((m,i)=>{
                const n=Number(props.ratings[i]);if(!Number.isFinite(n))return;
                m.value=Math.max(0,Math.min(100,n));m.nextElementSibling.textContent=m.value+'%';
            });
        }else if(['slider','gallery','portfolio','video'].includes(kind)){
            if(!Array.isArray(props.files)||!props.files.length)return;
            const files=props.files.slice(0,40).filter(f=>safe(f.url)&&safe(f.src));
            if(!files.length)return;
            const track=node('div');
            if(kind==='video'){
                const video=node('video');video.controls=true;video.preload='none';video.src=files[0].url;track.append(video);
            }else{
                track.className=kind==='slider'?'smx-rail':'smx-grid';
                if(kind==='slider'){track.tabIndex=0;track.setAttribute('aria-label','Slides');}
                files.forEach(f=>{
                    const fig=node('figure'),img=node('img'); img.loading='lazy';img.decoding='async';img.alt=f.alt;img.src=f.src;
                    if(+f.width>0&&+f.height>0){img.width=+f.width;img.height=+f.height;}
                    if(Number.isInteger(+f.id)&&+f.id>0){
                        img.className='wp-image-'+f.id;
                        img.sizes=kind==='slider'?'100vw':'(max-width: 640px) 100vw, 50vw';
                    }
                    if(kind==='slider')fig.append(img);
                    else{
                        const a=node('a');a.href=f.url;a.className='ai-editor-link-disabled';a.addEventListener('click',blockLinkNavigation);a.append(img);fig.append(a);
                    }
                    if(kind==='portfolio')fig.append(node('figcaption',f.caption));
                    track.append(fig);
                });
            }
            pushHistory();box.replaceChildren(track);
            if(kind==='slider'){
                const controls=node('div');controls.className='smx-controls';
                for(const n of [-1,1]){const btn=node('button',n<0?'←':'→');btn.type='button';btn.dataset.step=n;btn.setAttribute('aria-label',n<0?'Previous slide':'Next slide');controls.append(btn);}
                box.append(controls);
            }
        }else if(['reviews','prices'].includes(kind)){
            const rows=box.querySelectorAll(kind==='reviews'?'.smx-rail>figure':':scope>div');
            if(!rows.length||![-1,1].includes(props.item)||(props.item<0&&rows.length===1))return;
            const last=rows[rows.length-1];pushHistory();
            if(props.item<0)last.remove();
            else{
                const row=kind==='reviews'?node('figure'):node('div');
                if(kind==='reviews')row.append(node('blockquote','Add review text'),node('figcaption','Reviewer'));
                else row.append(node('span','Service name'),node('strong','Price'));
                last.after(row);row.scrollIntoView({block:'nearest',inline:'nearest'});
            }
        }else{
            const v=String(props.value);
            if(kind==='clock'&&Number.isFinite(Date.parse(v))&&box.querySelector('output')){
                pushHistory();box.querySelector('output').textContent=new Date(v).toLocaleString();
            }else if(kind==='chat'&&/^[1-9]\d{6,14}$/.test(v)){
                pushHistory();const a=node('a','Chat on WhatsApp');a.href='https://wa.me/'+v;a.className='ai-editor-link-disabled';a.addEventListener('click',blockLinkNavigation);box.replaceChildren(a);
            }else if(kind==='posts'&&/^([1-9]|1[0-2])$/.test(v))pushHistory();
            else return;
            box.dataset.value=v;
        }
        hydrateStableIds(box);selectElement(box,'studio');updateNavigator();
    }

    // ------------------------------------------------------------------
    // v12.0.0: Flex/Grid controls, shared classes, component fields, loops
    // ------------------------------------------------------------------
    const COMPONENT_INLINE = /^(BR|STRONG|EM|B|I|U|S|SPAN|A|SMALL|SUP|SUB|MARK|CODE)$/;
    const COMPONENT_TEXT = /^(H[1-6]|P|LI|A|BUTTON|SPAN|LABEL|BLOCKQUOTE|SMALL|STRONG|EM|FIGCAPTION|TD|TH|DT|DD|DIV)$/;

    function emptyLoops(root) {
        // What WordPress and other plugins print at the end of the page is theirs, not this page's.
        root.querySelectorAll('[data-smwp-foot]').forEach(n => n.remove());
        const all = Array.from(root.querySelectorAll('section[data-smx="loop"] .smx-loop'));
        all.forEach(box => { box.innerHTML = ''; });
        root.querySelectorAll('[data-smx="shop"]').forEach(box => { box.innerHTML = '<div class="smx-shop"></div>'; box.removeAttribute('data-smwp-ask'); box.removeAttribute('data-smwp-seen'); });
    }

    /** Give every text, link and image of a component a permanent field key. */
    function markComponentFields(root) {
        const used = new Set();
        const walk = el => {
            if (el.matches('[data-smx], form, svg, script, style')) return;
            const isImage = el.tagName === 'IMG' && el.getAttribute('src');
            const isText = COMPONENT_TEXT.test(el.tagName) && el.textContent.trim() !== '' &&
                Array.from(el.querySelectorAll('*')).every(c => COMPONENT_INLINE.test(c.tagName));
            if (isImage || isText) {
                let key = el.getAttribute('data-sm-prop');
                while (!key || used.has(key)) key = 'p' + Math.random().toString(36).slice(2, 8);
                used.add(key);
                el.setAttribute('data-sm-prop', key);
                el.querySelectorAll('[data-sm-prop]').forEach(c => c.removeAttribute('data-sm-prop'));
                return;
            }
            el.removeAttribute('data-sm-prop');
            Array.from(el.children).forEach(walk);
        };
        walk(root);
    }

    function packJson(value) {
        const bytes = new TextEncoder().encode(JSON.stringify(value));
        let binary = '';
        bytes.forEach(b => { binary += String.fromCharCode(b); });
        return btoa(binary);
    }

    function unpackJson(text) {
        try {
            return JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(text), c => c.charCodeAt(0))));
        } catch (e) { return null; }
    }

    /** Text as the browser would write it, without anything the editor added. */
    function normalizeFieldHtml(html) {
        const box = document.createElement('template');
        box.innerHTML = html || '';
        box.content.querySelectorAll('*').forEach(n => {
            ['data-ais-id', 'data-ais-type', 'data-ais-uid', 'data-ai-editor-temp-id', 'contenteditable', 'draggable'].forEach(a => n.removeAttribute(a));
            Array.from(n.classList).forEach(c => { if (/^ai-editor-/.test(c)) n.classList.remove(c); });
            if (n.getAttribute('class') === '') n.removeAttribute('class');
        });
        return box.innerHTML.trim();
    }

    function readField(el) {
        if (el.tagName === 'IMG') {
            return { s: el.getAttribute('src') || '', a: el.getAttribute('alt') || '' };
        }
        const field = { h: normalizeFieldHtml(el.innerHTML) };
        if (el.tagName === 'A') field.u = el.getAttribute('href') || '';
        return field;
    }

    function componentFields(host) {
        return Array.from(host.querySelectorAll('[data-sm-prop]'))
            .filter(el => el.closest('[data-ais-global]') === host);
    }

    function rememberComponentDefaults(host) {
        const defaults = {};
        componentFields(host).forEach(el => { defaults[el.getAttribute('data-sm-prop')] = readField(el); });
        host.setAttribute('data-sm-defaults', packJson(defaults));
        host.removeAttribute('data-sm-props');
    }

    /** At save time: record only what differs from the shared component. */
    function storeComponentProps(host) {
        const defaults = unpackJson(host.getAttribute('data-sm-defaults') || '');
        host.removeAttribute('data-sm-defaults');
        // Without the shared values nothing can be compared: keep what is stored.
        if (!defaults) return;
        const changed = {};
        componentFields(host).forEach(el => {
            const key = el.getAttribute('data-sm-prop');
            const was = defaults[key];
            if (!was) return;
            const now = readField(el);
            const own = {};
            if ('h' in now && now.h !== normalizeFieldHtml(was.h)) own.h = now.h;
            ['u', 's', 'a'].forEach(k => { if (k in now && now[k] !== (was[k] || '')) own[k] = now[k]; });
            if ('s' in own) {
                const media = (el.getAttribute('class') || '').match(/\bwp-image-\d+\b/);
                if (media) own.c = media[0];
            }
            if (Object.keys(own).length) changed[key] = own;
        });
        if (Object.keys(changed).length) host.setAttribute('data-sm-props', packJson(changed));
        else host.removeAttribute('data-sm-props');
    }

    /**
     * Global sections are stored as empty placeholders that reference the one
     * shared copy, plus this page's own text, images and links.
     */
    function collapseComponents(root) {
        root.querySelectorAll('[data-ais-global]').forEach(node => {
            // A filled placeholder without defaults was saved as a private copy
            // by an older version. Emptying it would throw that content away.
            if (!node.hasAttribute('data-sm-defaults')) return;
            storeComponentProps(node);
            node.innerHTML = '';
            node.removeAttribute('data-ais-uid');
        });
    }

    /** The box whose children the layout controls arrange. */
    function layoutTarget(el) {
        if (!el || !/^(BODY|DIV|SECTION|NAV|HEADER|FOOTER|MAIN|ARTICLE|ASIDE|UL|OL|FORM|FIGURE)$/.test(el.tagName)) return null;
        let box = el;
        const kids = node => Array.from(node.children).filter(c => !c.classList.contains('ai-editor-ui') && !/^(SCRIPT|STYLE)$/.test(c.tagName));
        while (box !== document.body) {
            const own = kids(box);
            const display = window.getComputedStyle(box).display;
            if (own.length !== 1 || /grid|flex/.test(display) || !/^(DIV|SECTION)$/.test(own[0].tagName) || !own[0].children.length) break;
            box = own[0];
        }
        return box.children.length ? box : null;
    }

    function stackOnPhones(el, device) {
        if (device !== 'desktop') return;
        const id = ensureAisId(el);
        const style = window.getComputedStyle(el);
        if (style.display !== 'grid' || getManagedStyle(id, 'mobile', 'grid-template-columns')) return;
        if (style.gridTemplateColumns.trim().split(/\s+/).length > 1) {
            setManagedStyle(id, 'mobile', 'grid-template-columns', 'minmax(0px, 1fr)');
        }
    }

    function setLayoutStyle(el, device, property, value) {
        const id = ensureAisId(el);
        const inline = el.style.getPropertyValue(property);
        if (inline) {
            el.style.removeProperty(property);
            if (!getManagedStyle(id, 'desktop', property)) setManagedStyle(id, 'desktop', property, inline);
        }
        setManagedStyle(id, device, property, value);
    }

    function cssValueOk(value) {
        return !!value && value.length <= 500 && !/url\s*\(|expression\s*\(|javascript:|\/\*/i.test(value) &&
            /^[a-zA-Z0-9#%.,()\-\s\/!'"_*+]*$/.test(value);
    }

    /** Split a style attribute into declarations, keeping shorthands as written. */
    function splitDeclarations(css) {
        const out = [];
        let depth = 0, quote = '', part = '';
        for (const ch of (css || '') + ';') {
            if (quote) { if (ch === quote) quote = ''; }
            else if (ch === '"' || ch === "'") quote = ch;
            else if (ch === '(') depth++;
            else if (ch === ')') depth--;
            else if (ch === ';' && !depth) {
                const at = part.indexOf(':');
                if (at > 0) out.push([part.slice(0, at).trim().toLowerCase(), part.slice(at + 1).replace(/\s*!\s*important\s*$/i, '').trim()]);
                part = '';
                continue;
            }
            part += ch;
        }
        return out;
    }

    /** Everything styled on this one element, per screen size. */
    function collectLocalStyle(el) {
        const id = ensureAisId(el);
        const styles = { desktop: {}, hover: {}, tablet: {}, mobile: {} };
        const put = (part, prop, value) => { if (cssValueOk(value) && value !== 'initial') styles[part][prop] = value; };
        splitDeclarations(el.getAttribute('style')).forEach(d => put('desktop', d[0], d[1]));
        [['desktop', 'desktop', ''], ['hover', 'desktop', 'hover'], ['tablet', 'tablet', ''], ['mobile', 'mobile', '']].forEach(([part, device, state]) => {
            const managed = getManagedStylesForDevice(id, device, state);
            Object.keys(managed).forEach(prop => put(part, prop, String(managed[prop]).replace(/\s*!\s*important\s*$/i, '')));
        });
        return styles;
    }

    /** Drop the element's own declarations that a class now provides. */
    function removeLocalStyle(el, declarations) {
        const id = ensureAisId(el);
        [['desktop', 'desktop', ''], ['hover', 'desktop', 'hover'], ['tablet', 'tablet', ''], ['mobile', 'mobile', '']].forEach(([part, device, state]) => {
            Object.entries(declarations[part] || {}).forEach(([prop, value]) => {
                const probe = document.createElement('i').style;
                probe.setProperty(prop, value);
                const names = new Set([prop, ...Array.from(probe)]);
                names.forEach(name => {
                    if (part === 'desktop') el.style.removeProperty(name);
                    setManagedStyle(id, device, name, '', state);
                });
            });
        });
        if (el.getAttribute('style') === '') el.removeAttribute('style');
    }

    function setClassSheet(css) {
        let sheet = document.getElementById('smwp-classes');
        if (!sheet) {
            sheet = document.createElement('style');
            sheet.id = 'smwp-classes';
            document.head.appendChild(sheet);
        }
        sheet.textContent = css || '';
    }

    function describeDesign(el) {
        const info = {
            classes: Array.from(el.classList).filter(c => c.startsWith('smg-')).map(c => c.slice(4)),
            layout: null,
            component: null,
            loop: null
        };
        try {
            const box = layoutTarget(el);
            if (box) {
                const s = window.getComputedStyle(box);
                info.layout = {
                    tag: box.tagName.toLowerCase(),
                    items: box.children.length,
                    display: s.display,
                    direction: s.flexDirection,
                    wrap: s.flexWrap,
                    justify: s.justifyContent,
                    align: s.alignItems,
                    gap: s.rowGap === 'normal' ? '' : s.rowGap,
                    columns: s.display === 'grid' ? s.gridTemplateColumns.trim().split(/\s+/).length : 0
                };
            }
        } catch (e) { info.layout = null; }
        const host = el.closest ? el.closest('[data-ais-global]') : null;
        if (host) {
            info.component = { fields: componentFields(host).length, linked: host.hasAttribute('data-sm-defaults') };
        }
        const loop = el.closest ? el.closest('section[data-smx="loop"]') : null;
        if (loop) {
            const d = loop.dataset;
            info.loop = {
                id: ensureAisId(loop),
                loaded: !!loop.querySelector('.smx-loop > article, .smx-loop > p:not(.smx-placeholder)'),
                settings: { post: d.post || 'post', count: d.count || '6', cols: d.cols || '3', order: d.order || 'date', term: d.term || '', show: d.show || '', fields: d.fields || '', button: d.button || '' }
            };
        }
        return info;
    }

    function handleDesignMessage(data) {
        if (data.type === 'smwp-class' && data.op === 'css') { setClassSheet(data.css); return; }
        if (data.type === 'smwp-class' && data.op === 'purge') {
            pushHistory();
            document.querySelectorAll('.smg-' + CSS.escape(data.slug)).forEach(n => n.classList.remove('smg-' + data.slug));
            setClassSheet(data.css);
            if (selectedElement) selectElement(selectedElement, 'design');
            return;
        }
        if (data.type === 'smwp-loop') {
            const loop = findByAisId(data.id);
            if (!loop || isLockedOrInsideLocked(loop) || !loop.matches('section[data-smx="loop"]')) return;
            const box = loop.querySelector('.smx-loop');
            if (!box) return;
            if (data.settings) {
                pushHistory();
                ['post', 'count', 'cols', 'order', 'term', 'show', 'fields', 'button'].forEach(k => {
                    if (typeof data.settings[k] === 'string') loop.dataset[k] = data.settings[k].slice(0, 400);
                });
            }
            // The cards are a preview: the server builds them again for visitors.
            box.innerHTML = data.html;
            if (selectedElement && (selectedElement === loop || loop.contains(selectedElement) || !selectedElement.isConnected)) selectElement(loop, 'design');
            updateNavigator();
            return;
        }
        const el = selectedElement;
        if (!el || !el.isConnected || isLockedOrInsideLocked(el) || el.getAttribute('data-ais-id') !== data.id) return;
        if (data.type === 'smwp-capture') {
            window.parent.postMessage({ type: 'smwp-captured', id: data.id, request: data.request, styles: collectLocalStyle(el) }, window.location.origin);
            return;
        }
        if (data.type === 'smwp-class') {
            if (!/^[a-z0-9-]+$/.test(data.slug || '')) return;
            pushHistory();
            if (data.op === 'remove') {
                el.classList.remove('smg-' + data.slug);
                if (el.getAttribute('class') === '') el.removeAttribute('class');
            } else {
                setClassSheet(data.css);
                removeLocalStyle(el, data.declarations || {});
                el.classList.add('smg-' + data.slug);
            }
            selectElement(el, 'design');
            return;
        }
        if (data.type === 'smwp-layout') {
            const allowed = ['display', 'flex-direction', 'flex-wrap', 'justify-content', 'align-items', 'gap', 'grid-template-columns', 'color', 'background-color'];
            if (!allowed.includes(data.property) || (data.value !== '' && !cssValueOk(data.value))) return;
            // Brand colours apply to the element itself, layout to its box.
            const box = /color/.test(data.property) ? el : layoutTarget(el);
            if (!box) return;
            pushHistory();
            setLayoutStyle(box, data.device, data.property, data.value);
            if (data.property === 'display' && data.value === 'flex' && !getManagedStyle(ensureAisId(box), data.device, 'flex-wrap')) {
                setLayoutStyle(box, data.device, 'flex-wrap', 'wrap');
            }
            if (data.property === 'display' || data.property === 'grid-template-columns') stackOnPhones(box, data.device);
            selectElement(el, 'design');
        }
    }

    function handleParentMessages(event) {
        if (event.source !== window.parent || event.origin !== window.location.origin) return;

        const data = event.data;
        if (!data || !data.type) return;

        if (window.smKit && window.smKit.messages && window.smKit.messages[data.type]) { window.smKit.messages[data.type](data); return; }

        switch (data.type) {
            // The panel asks again in case it missed the first "ready".
            case 'ai-editor-ping':
                if (document.body.classList.contains('ais-editing')) {
                    window.parent.postMessage({ type: 'ai-editor-ready', ping: true }, window.location.origin);
                }
                break;

            // A breadcrumb was clicked: select that ancestor directly.
            case 'ai-editor-select-ancestor': {
                const target = findByAisId(data.aisId);
                if (target && !isLockedOrInsideLocked(target)) {
                    revealElement(target);
                    selectElement(target, 'breadcrumb');
                }
                break;
            }

            case 'ai-editor-set-link': {
                if (!selectedElement) break;
                pushHistory();
                applyLinkToSelection({
                    href: data.href,
                    newTab: !!data.newTab,
                    noFollow: !!data.noFollow
                });
                selectElement(selectedElement, 'link');
                break;
            }

            // v12.0.0: layout, shared classes and loop settings.
            case 'smwp-layout':
            case 'smwp-capture':
            case 'smwp-class':
            case 'smwp-loop':
                handleDesignMessage(data);
                break;

            case 'ai-editor-device-change': {
                // v6.5.1: the viewport switcher also decides which device the
                // Styles panel edits. Re-announcing the selection makes the
                // panel repopulate with the new device's managed values
                // (see overlayDeviceStyles in selectElement).
                currentEditDevice = data.device || 'desktop';
                if (selectedElement) {
                    selectElement(selectedElement, 'device');
                }
                break;
            }

            case 'ai-editor-hover-change': {
                // v7.0.0: the Normal/Hover toggle in the Style tab. Re-announce
                // so the panel repopulates with the hover (or normal) values.
                currentHoverMode = !!data.hover;
                if (selectedElement) {
                    selectElement(selectedElement, 'hover');
                }
                break;
            }

            case 'ai-editor-row-layout':
                if (selectedElement) {
                    applyRowLayoutChange(data.prop, data.value);
                }
                break;

            case 'ai-editor-style-change':
                if (selectedElement) {
                    pushHistoryDebounced();
                    const device = data.device || 'desktop';
                    const hoverState = data.hover ? 'hover' : '';
                    if (isPageNode(selectedElement)) {
                        // v6.5.1: <body> itself is never serialized on save
                        // (only its innerHTML is), so page styles must live
                        // in the managed stylesheet - inline styles on the
                        // Page node would silently not save.
                        applyResponsiveStyleChange(device, data.property, data.value, hoverState);
                    } else if (device === 'desktop' || AIS_NON_RESPONSIVE_PROPS.indexOf(data.property) !== -1) {
                        applyStyleToSelectedElement(data.property, data.value, hoverState);
                    } else {
                        applyResponsiveStyleChange(device, data.property, data.value, hoverState);
                    }
                    positionFloatingMenu();
                    sendChangedStyles(true);
                }
                break;

            case 'ai-editor-style-reset':
                if (selectedElement && window.smKit.resetStyles && !isLockedOrInsideLocked(selectedElement)) {
                    pushHistory();
                    window.smKit.resetStyles(selectedElement, data.props || null, data.device || 'desktop', data.hover ? 'hover' : '');
                    selectElement(selectedElement);
                    updateNavigator();
                }
                break;

            case 'ai-editor-image-swapped':
                let imgTarget = document.querySelector(`[data-ai-editor-temp-id="${data.elementId}"]`);
                if (!imgTarget && selectedElement) {
                    imgTarget = (selectedElement.tagName === 'IMG') ? selectedElement : (selectedElement.querySelector('img') || selectedElement);
                }

                if (imgTarget) {
                    pushHistoryDebounced();
                    if (imgTarget.tagName === 'IMG') {
                        setPicture(imgTarget, { url: data.url, alt: data.alt || '', id: data.id || 0, srcset: data.srcset || '', w: data.w || 0, h: data.h || 0 }, data.alt === undefined);
                    } else {
                        // Background image container replacement
                        imgTarget.style.setProperty('background-image', `url("${data.url}")`, 'important');
                    }

                    imgTarget.removeAttribute('data-ai-editor-temp-id');

                    // Visual swap feedback highlight
                    imgTarget.classList.add('ai-image-just-swapped');
                    setTimeout(() => { imgTarget.classList.remove('ai-image-just-swapped'); }, 1800);

                    selectElement(imgTarget);
                }
                break;

            case 'ai-editor-image-removed': {
                // Takes the picture away but keeps the box, so the layout does
                // not collapse and a new one can be added straight away.
                if (selectedElement) {
                    const rm = (selectedElement.tagName === 'IMG') ? selectedElement : selectedElement.querySelector('img');
                    if (rm) {
                        pushHistory();
                        const slot = rm.hasAttribute('data-ais-slot') ? rm.parentElement : null;
                        if (slot) { emptySlot(slot); selectElement(slot); break; }
                        if (rm.hasAttribute('data-ais-added')) { const up = rm.parentElement; rm.remove(); selectElement(up); break; }
                        blankPicture(rm);
                        selectElement(rm);
                    }
                }
                break;
            }

            case 'ai-editor-image-alt-change':
                if (selectedElement) {
                    const target = (selectedElement.tagName === 'IMG') ? selectedElement : selectedElement.querySelector('img');
                    if (target) {
                        pushHistoryDebounced();
                        target.alt = data.alt || '';
                        target.setAttribute('alt', data.alt || '');
                    }
                }
                break;

            case 'ai-editor-section-op':
                handleSectionContent(data);
                break;

            case 'ai-editor-request-image-swap':
                requestImageSwap();
                break;

            case 'ai-editor-icon-swapped':
                if (selectedElement) {
                    pushHistory();
                    swapIconInSelectedElement(data.svgMarkup);
                }
                break;

            case 'ai-editor-navigator-select': {
                const el = findByAisId(data.id);
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    // Navigator-driven selection is allowed even when locked,
                    // so a locked element can be found and unlocked again.
                    selectElement(el);
                }
                break;
            }

            case 'ai-editor-navigator-action': {
                const el = findByAisId(data.id);
                if (!el) break;

                // v6.5.1: the Page node can be selected and styled, but never
                // renamed, hidden, locked, duplicated, deleted, or moved.
                if (isPageNode(el) && data.action !== 'select') {
                    refusePageStructure(data.action);
                    break;
                }

                // Selecting is not a mutation - it takes no history entry.
                // (The missing 'select' case is why Navigator row clicks
                // silently did nothing and still polluted the undo stack.)
                if (data.action === 'select') {
                    selectElement(el, 'navigator');
                    break;
                }

                // Every navigator action below is an undoable mutation.
                pushHistory();

                switch (data.action) {
                    case 'rename':
                        renameElement(el, data.label);
                        updateNavigator();
                        break;
                    case 'toggle-hide':
                        setElementHidden(el, !isElementHidden(el));
                        updateNavigator();
                        break;
                    case 'toggle-lock':
                        setElementLocked(el, el.getAttribute('data-ais-locked') !== '1');
                        updateNavigator();
                        break;
                    case 'duplicate': {
                        const clone = duplicateElementNode(el);
                        if (clone) selectElement(clone);
                        updateNavigator();
                        break;
                    }
                    case 'delete': {
                        const wasSelected = (el === selectedElement);
                        if (deleteElementNode(el)) {
                            if (wasSelected) deselectElement();
                            updateNavigator();
                            window.parent.postMessage({ type: 'ai-editor-deleted', aisId: data.id }, window.location.origin);
                        } else {
                            // The only reasons a delete is refused. Saying
                            // nothing here is what made it look broken.
                            window.parent.postMessage({
                                type: 'ai-editor-action-refused',
                                action: 'delete',
                                aisId: data.id,
                                reason: isPageNode(el) ? 'page-node' : (isLockedOrInsideLocked(el) ? 'locked' : 'unknown')
                            }, window.location.origin);
                        }
                        break;
                    }
                    case 'move-up':
                        if (moveSiblingUp(el)) {
                            if (el === selectedElement) positionFloatingMenu();
                            updateNavigator();
                        }
                        break;
                    case 'move-down':
                        if (moveSiblingDown(el)) {
                            if (el === selectedElement) positionFloatingMenu();
                            updateNavigator();
                        }
                        break;
                    case 'move-to': {
                        const targetEl = findByAisId(data.targetId);
                        if (targetEl && moveElementRelativeTo(el, targetEl, data.position)) {
                            if (el === selectedElement) positionFloatingMenu();
                            updateNavigator();
                        }
                        break;
                    }
                }
                break;
            }

            case 'ai-editor-text-change':
                if (selectedElement) {
                    pushHistoryDebounced();
                    selectedElement.textContent = data.text || '';
                    positionFloatingMenu();
                    updateNavigator();
                }
                break;

            case 'ai-editor-heading-level': {
                if (!selectedElement) break;
                pushHistory();
                const newEl = changeHeadingLevel(selectedElement, data.level);
                if (newEl) {
                    selectElement(newEl);
                    updateNavigator();
                }
                break;
            }

            case 'ai-editor-link-change':
                if (selectedElement && selectedElement.tagName === 'A') {
                    pushHistoryDebounced();
                    if (typeof data.href === 'string') {
                        selectedElement.setAttribute('href', data.href);
                    }
                    if (typeof data.newTab === 'boolean') {
                        if (data.newTab) {
                            selectedElement.setAttribute('target', '_blank');
                            selectedElement.setAttribute('rel', 'noopener noreferrer');
                        } else {
                            selectedElement.removeAttribute('target');
                            selectedElement.removeAttribute('rel');
                        }
                    }
                }
                break;

            case 'ai-editor-custom-html-change':
                if (selectedElement) {
                    pushHistoryDebounced();
                    selectedElement.innerHTML = data.html || '';
                    // Anything pasted in must not navigate while editing.
                    selectedElement.querySelectorAll('a').forEach(link => {
                        link.classList.add('ai-editor-link-disabled');
                        link.addEventListener('click', blockLinkNavigation);
                    });
                    hydrateStableIds(selectedElement);
                    positionFloatingMenu();
                    updateNavigator();
                }
                break;

            // A widget is being dragged in from the Add Elements panel.
            case 'ai-editor-external-drag-start':
                externalDragType = data.elementType || null;
                break;

            case 'ai-editor-external-drag-end':
                externalDragType = null;
                clearDropVisuals();
                break;

            case 'ai-editor-add-element':
                addNewElement(data.elementType, data);
                break;

            // --- Code editor for the selected section/widget ---------------
            case 'ai-editor-request-code':
                if (selectedElement) {
                    window.parent.postMessage({
                        type: 'ai-editor-element-code',
                        aisId: selectedElement.getAttribute('data-ais-id'),
                        tag: selectedElement.tagName,
                        html: getCleanOuterHtml(selectedElement)
                    }, window.location.origin);
                }
                break;

            case 'ai-editor-apply-code':
                applyElementCode(data.html, data.aisId);
                break;

            case 'ai-editor-collection-remove':
            case 'ai-editor-collection-move':
            case 'ai-editor-collection-replace':
            case 'ai-editor-collection-alt':
            case 'ai-editor-collection-add':
                handleCollectionMessage(data);
                break;

            case 'ai-editor-request-collection':
                sendCollectionState();
                break;

            case 'ai-editor-insert-code':
                insertSectionFromCode(data.html, data.position);
                break;

            // v6.7.0: section library / cloud insert.
            case 'ai-editor-insert-section':
                insertLibrarySection(data);
                break;

            // v7.0.0: spotlight mode - dim everything except the selection.
            case 'ai-editor-spotlight':
                toggleSpotlight(!!data.on);
                break;

            // v7.0.0: motion effects + sticky header.
            case 'ai-editor-set-animation':
                if (selectedElement) {
                    pushHistoryDebounced();
                    if (data.value) {
                        selectedElement.setAttribute('data-ais-animate', data.value);
                    } else {
                        selectedElement.removeAttribute('data-ais-animate');
                    }
                }
                break;
            // v7.0.0: shape dividers.
            case 'ai-editor-shape-divider':
                if (selectedElement) {
                    applyShapeDivider(data.position, data.shape, data.color);
                }
                break;
            case 'smx-check':{
                const meta=q=>document.querySelector(q)?.content||'';
                const headings=[...document.querySelectorAll('h1,h2,h3,h4,h5,h6')];
                const links=[...document.links];
                window.parent.postMessage({type:'smx-report',title:document.title,description:meta('meta[name="description"]'),url:document.querySelector('link[rel="canonical"]')?.href||'',og:meta('meta[property="og:image"]'),robots:meta('meta[name="robots"]'),h1:document.querySelectorAll('h1').length,skips:headings.filter((h,i)=>i&&+h.tagName[1]>+headings[i-1].tagName[1]+1).length,alt:document.querySelectorAll('img:not([alt])').length,anchors:links.filter(a=>{const v=a.getAttribute('href');if(!v||v==='#')return true;if(!v.startsWith('#')||v.startsWith('#:~:'))return false;try{return !document.getElementById(decodeURIComponent(v.slice(1)))}catch{return true}}).length},location.origin);
                break;
            }
            case 'smx-config':smxApply(data);break;
            case 'sm-layers':
                smLayersOpen=!!data.open;
                if(smLayersOpen)updateNavigator();
                break;
            case 'sm-edit': {
                const el=selectedElement;
                if(!el || !el.isConnected || isLockedOrInsideLocked(el) || isPageNode(el) || el.getAttribute('data-ais-id')!==data.id)break;
                const key=data.key;
                if(key==='copy'){
                    copySelectedStyles();
                    window.parent.postMessage({type:'sm-copied',ok:!!aisClipboardStyles?.css},location.origin);
                    break;
                }
                if(key==='paste'){pasteCopiedStyles();break;}
                if(key==='design'){saveSelectedAsDesign();break;}
                if(key==='field'){
                    if(el.children.length || !/^(H[1-6]|P|SPAN|STRONG|EM|A|SMALL|BUTTON|LABEL|LI|DIV)$/.test(el.tagName) ||
                       !/^([a-z]+(:[A-Za-z0-9_-]{1,64})?)?$/.test(data.value))break;
                    pushHistory();
                    if(data.value){
                        el.dataset.smField=data.value;
                        if(!('smElse' in el.dataset))el.dataset.smElse='';
                        el.textContent=String(data.text||el.dataset.smElse||'['+(data.label||data.value)+']');
                    }else{
                        delete el.dataset.smField;delete el.dataset.smElse;
                    }
                }else if(key==='until' && typeof data.value==='string' && (!data.value || /^\d{4}-\d{2}-\d{2}$/.test(data.value))){
                    pushHistory();
                    if(data.value)el.dataset.smUntil=data.value;else delete el.dataset.smUntil;
                }else if(key==='hover' && ['','grow','shadow','lift'].includes(data.value)){
                    pushHistory();
                    if(data.value)el.dataset.smHover=data.value;else delete el.dataset.smHover;
                }else if(key==='hide' && Array.isArray(data.value)){
                    const list=['desktop','tablet','mobile'].filter(x=>data.value.includes(x));
                    if(list.length===3)break;
                    pushHistory();
                    if(list.length)el.dataset.smHide=list.join(' ');else delete el.dataset.smHide;
                }else break;
                selectElement(el,'studio');
                updateNavigator();
                break;
            }

            case 'ai-editor-set-sticky':
                if (selectedElement) {
                    pushHistoryDebounced();
                    const aisId = ensureAisId(selectedElement);
                    if (data.on) {
                        selectedElement.setAttribute('data-ais-sticky', '1');
                        setManagedStyle(aisId, 'desktop', 'position', 'sticky');
                        setManagedStyle(aisId, 'desktop', 'top', '0');
                        setManagedStyle(aisId, 'desktop', 'z-index', '999');
                    } else {
                        selectedElement.removeAttribute('data-ais-sticky');
                        setManagedStyle(aisId, 'desktop', 'position', '');
                        setManagedStyle(aisId, 'desktop', 'top', '');
                        setManagedStyle(aisId, 'desktop', 'z-index', '');
                    }
                }
                break;

            // v7.0.0: My Designs.
            case 'ai-editor-save-design-request': {
                // From the Library button: save the whole section around the clicked part.
                let designData;
                if (data.scope === 'section' && selectedElement) {
                    const keepSel = selectedElement;
                    const whole = selectedElement.closest('[data-ais-section]') || selectedElement.closest('section');
                    if (whole) selectedElement = whole;
                    try { designData = getElementDesignData(); } finally { selectedElement = keepSel; }
                } else {
                    designData = getElementDesignData();
                }
                window.parent.postMessage({
                    type: 'ai-editor-design-data',
                    ok: !!designData,
                    html: designData ? designData.html : '',
                    css: designData ? designData.css : ''
                }, window.location.origin);
                break;
            }
            case 'ai-editor-insert-design':
                insertDesignFromData(data.html, data.css);
                break;

            // v6.7.0: global section insert.
            case 'ai-editor-insert-global':
                insertGlobalSection(data);
                break;

            // v6.7.0: extract the selected element's clean markup + CSS so
            // the parent can store it as a global section.
            case 'ai-editor-extract-section':
                extractSelectedSection();
                break;

            // v6.7.0: swap the extracted element for a linked placeholder.
            case 'ai-editor-replace-with-global':
                replaceWithGlobal(data);
                break;

            // v6.7.0: turn a linked placeholder back into a local copy.
            case 'ai-editor-detach-global':
                detachGlobal();
                break;

            case 'ai-editor-request-page-code':
                window.parent.postMessage({
                    type: 'ai-editor-page-code',
                    html: getCleanPageHtml()
                }, window.location.origin);
                break;

            case 'ai-editor-replace-page-code':
                replacePageFromCode(data.html);
                break;

            case 'ai-editor-preview-mode':
                setPreviewMode(data.enabled);
                break;

            case 'ai-editor-menu-open':
                setMenuPanelOpen(data.id, data.open);
                sendMenuPanels();
                break;

            case 'ai-editor-menu-open-all':
                setAllMenuPanelsOpen(data.open);
                sendMenuPanels();
                break;

            case 'ai-editor-menu-add-item':
                addMenuItem(data.id);
                break;

            case 'ai-editor-menu-select':
                {
                    const panelEl = document.querySelector('[data-ais-id="' + data.id + '"]');
                    if (panelEl) {
                        setMenuPanelOpen(data.id, true);
                        selectElement(panelEl, 'navigator');
                        panelEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        sendMenuPanels();
                    }
                }
                break;

            case 'ai-editor-undo':
                undo();
                break;

            case 'ai-editor-redo':
                redo();
                break;

            case 'ai-editor-delete-selected':
                if (selectedElement) {
                    pushHistory();
                    if (deleteElementNode(selectedElement)) {
                        deselectElement();
                        updateNavigator();
                    }
                }
                break;

            case 'ai-editor-duplicate-selected': {
                if (selectedElement) {
                    pushHistory();
                    const clone = duplicateElementNode(selectedElement);
                    if (clone) {
                        selectElement(clone);
                        updateNavigator();
                    }
                }
                break;
            }

            case 'ai-editor-move-selected': {
                if (selectedElement) {
                    pushHistory();
                    const moved = data.direction === 'up'
                        ? moveSiblingUp(selectedElement)
                        : moveSiblingDown(selectedElement);
                    if (moved) {
                        selectElement(selectedElement);
                        updateNavigator();
                    }
                }
                break;
            }

            case 'ai-editor-deselect':
                deselectElement();
                break;

            case 'ai-editor-mode':
                document.documentElement.classList.toggle('ais-simple-editor-mode', data.mode !== 'pro');
                document.documentElement.classList.toggle('ais-pro-editor-mode', data.mode === 'pro');
                break;

            case 'ai-editor-global-styles-updated': {
                // Live-reflect a Global Styles save with no iframe reload -
                // the same <style id="ais-global-vars"> tag the server
                // injects on every page load, just swapped in place.
                let globalStyleEl = document.getElementById('ais-global-vars');
                if (!globalStyleEl) {
                    globalStyleEl = document.createElement('style');
                    globalStyleEl.id = 'ais-global-vars';
                    document.head.appendChild(globalStyleEl);
                }
                globalStyleEl.textContent = data.css || '';
                break;
            }

            case 'ai-editor-request-save':
                sendCleanSaveData();
                break;

            case 'ai-editor-saved':
                // From now on "changed" means changed since this save.
                savedParts = sentParts || savedParts;
                storedPartIds = partIds();
                break;

            case 'ai-editor-request-draft': {
                const snapshot = snapshotBody();
                snapshot.savedParts = savedParts;
                window.parent.postMessage({ type: 'ai-editor-draft-data', seq: data.seq, snapshot: snapshot }, window.location.origin);
                break;
            }

            case 'ai-editor-restore-draft':
                if (data.snapshot && typeof data.snapshot.html === 'string') {
                    pushHistory();
                    restoreSnapshot(freshenParts(data.snapshot));
                    notifyHistoryState();
                }
                break;
        }
    }

    // Properties whose editor controls mutate more than plain CSS
    // declarations on the selected element (SVG attributes, a nested <img>,
    // etc). These stay desktop-only for now regardless of the active
    // device - see the AIS_NON_RESPONSIVE_PROPS bypass in handleParentMessages.
    const AIS_NON_RESPONSIVE_PROPS = ['icon-size', 'icon-color', 'icon-bg', 'icon-padding', 'icon-radius', 'object-fit'];

    function applyIconOrImageSpecialCase(property, value) {
        if (!selectedElement) return true;

        const isIconBadge = selectedElement.classList.contains('ai-icon-badge') ||
                            selectedElement.getAttribute('data-ai-type') === 'icon' ||
                            isIconSvg(selectedElement) ||
                            !!selectedElement.closest('.ai-icon-badge');

        const badge = isIconBadge ? (selectedElement.classList.contains('ai-icon-badge') ? selectedElement : (selectedElement.closest('.ai-icon-badge') || selectedElement)) : selectedElement;
        const svg = isSvgEl(badge) ? badge : badge.querySelector('svg');

        switch (property) {
            case 'icon-size':
                if (svg) {
                    svg.setAttribute('width', value);
                    svg.setAttribute('height', value);
                    svg.style.setProperty('width', value, 'important');
                    svg.style.setProperty('height', value, 'important');
                }
                if (badge && badge !== svg) {
                    const pxNum = parseInt(value) || 24;
                    const padNum = parseInt(window.getComputedStyle(badge).paddingTop) || 10;
                    const dim = (pxNum + padNum * 2) + 'px';
                    badge.style.setProperty('width', dim, 'important');
                    badge.style.setProperty('height', dim, 'important');
                }
                return true;

            case 'icon-color':
                if (badge) badge.style.setProperty('color', value, 'important');
                if (svg) {
                    svg.style.setProperty('color', value, 'important');
                    svg.querySelectorAll('path, circle, polygon, rect, line, polyline').forEach(el => {
                        if (el.getAttribute('stroke') && el.getAttribute('stroke') !== 'none') {
                            el.setAttribute('stroke', value);
                        }
                        if (el.getAttribute('fill') && el.getAttribute('fill') !== 'none') {
                            el.setAttribute('fill', value);
                        }
                    });
                }
                return true;

            case 'icon-bg':
                if (badge) badge.style.setProperty('background-color', value, 'important');
                return true;

            case 'icon-padding':
                if (badge) {
                    badge.style.setProperty('padding', value, 'important');
                    const svgWidth = svg ? (parseInt(svg.getAttribute('width')) || 24) : 24;
                    const padNum = parseInt(value) || 0;
                    badge.style.setProperty('width', (svgWidth + padNum * 2) + 'px', 'important');
                    badge.style.setProperty('height', (svgWidth + padNum * 2) + 'px', 'important');
                }
                return true;

            case 'icon-radius':
                if (badge) {
                    badge.style.setProperty('border-radius', value, 'important');
                    badge.style.setProperty('overflow', 'hidden', 'important');
                }
                return true;

            case 'object-fit': {
                const target = (selectedElement.tagName === 'IMG') ? selectedElement : selectedElement.querySelector('img');
                if (target) {
                    target.style.setProperty('object-fit', value, 'important');
                } else {
                    if (value) selectedElement.style.setProperty('object-fit', value, 'important');
                    else selectedElement.style.removeProperty('object-fit');
                }
                return true;
            }
        }

        return false;
    }

    // Resolves a semantic style-panel property into the actual CSS
    // declarations it implies (handling shorthand/side/corner variants and
    // the small "turn on a sane default" cascades - e.g. setting a border
    // width also turns on border-style/color if neither was set yet).
    // Returns { cssProperty: value|null }; null means "remove this property".
    // Used by both the desktop (inline style) and responsive (CSSOM) paths
    // so the two never drift out of sync with each other.
    function resolveStyleDeclarations(property, value, contextEl) {
        const decls = {};
        const has = (v) => v !== undefined && v !== null && v !== '';

        // v7.0.0: a Google font must be present in the iframe before the
        // declaration lands, or the canvas flashes a fallback.
        if (property === 'font-family' && has(value)) {
            ensureGoogleFontLoaded(value);
        }

        const CORNER_PROPS = ['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'];

        if (property === 'border-radius' || CORNER_PROPS.indexOf(property) !== -1) {
            decls[property] = has(value) ? value : null;
            if (has(value) && value !== '0px') decls.overflow = 'hidden';
            return decls;
        }

        if (property === 'border-width') {
            decls['border-width'] = has(value) ? value : null;
            if (has(value) && value !== '0px') {
                const compStyle = window.getComputedStyle(contextEl).borderStyle;
                if (!contextEl.style.borderStyle || compStyle === 'none') decls['border-style'] = 'solid';
                const compColor = window.getComputedStyle(contextEl).borderColor;
                if (!contextEl.style.borderColor || compColor === 'transparent' || compColor === 'rgba(0, 0, 0, 0)') decls['border-color'] = '#1763eb';
            }
            return decls;
        }

        if (property === 'border-style') {
            decls['border-style'] = has(value) ? value : null;
            if (has(value) && value !== 'none') {
                const compWidth = window.getComputedStyle(contextEl).borderWidth;
                if (!contextEl.style.borderWidth || compWidth === '0px') decls['border-width'] = '2px';
                const compColor = window.getComputedStyle(contextEl).borderColor;
                if (!contextEl.style.borderColor || compColor === 'transparent' || compColor === 'rgba(0, 0, 0, 0)') decls['border-color'] = '#1763eb';
            }
            return decls;
        }

        if (property === 'border-color') {
            decls['border-color'] = has(value) ? value : null;
            if (has(value)) {
                const compStyle = window.getComputedStyle(contextEl).borderStyle;
                if (!contextEl.style.borderStyle || compStyle === 'none') decls['border-style'] = 'solid';
                const compWidth = window.getComputedStyle(contextEl).borderWidth;
                if (!contextEl.style.borderWidth || compWidth === '0px') decls['border-width'] = '2px';
            }
            return decls;
        }

        decls[property] = has(value) ? value : null;
        return decls;
    }

    // v7.0.8: insert, update, or remove a background <video> element.
    // The video is absolutely positioned to cover the selected element,
    // with an optional overlay div for the tint color.
    function applyBackgroundVideoToSelected(value) {
        if (!selectedElement) return;
        // Remove any existing background video + overlay.
        const existing = selectedElement.querySelectorAll(':scope > video[data-ais-bg-video], :scope > .ais-bg-video-overlay');
        existing.forEach(function(el) { el.remove(); });

        if (!value) return; // cleared

        let data = null;
        try { data = JSON.parse(value); } catch (e) { return; }
        if (!data || !data.url) return;

        ensureAisId(selectedElement);
        const compPos = window.getComputedStyle(selectedElement).position;
        if (compPos === 'static') {
            selectedElement.style.setProperty('position', 'relative', 'important');
        }

        const video = document.createElement('video');
        video.setAttribute('data-ais-bg-video', '1');
        video.setAttribute('class', 'ais-bg-video');
        video.setAttribute('src', data.url);
        video.setAttribute('autoplay', '');
        video.setAttribute('muted', '');
        video.setAttribute('loop', '');
        video.setAttribute('playsinline', '');
        video.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none;';
        selectedElement.insertBefore(video, selectedElement.firstChild);
        // Keep content above the video.
        Array.from(selectedElement.children).forEach(function(child) {
            if (child !== video && !child.classList.contains('ais-bg-video-overlay')) {
                if (window.getComputedStyle(child).position === 'static') {
                    child.style.position = 'relative';
                    child.style.zIndex = '1';
                }
            }
        });

        if (data.overlay) {
            const overlay = document.createElement('div');
            overlay.setAttribute('class', 'ais-bg-video-overlay');
            overlay.style.cssText = 'position:absolute;inset:0;z-index:1;pointer-events:none;background:' + data.overlay + ';';
            video.after(overlay);
        }
        try { video.play(); } catch (e) {}
    }

    // Sections draw their look with decorative layers (glow, grid, overlay,
    // a stock photo). A picture or video the user chooses has to sit above
    // the section but beneath the text, so those layers step aside while it
    // is in use, and come back when it is removed.
    function aisIsSectionLike(el) {
        return !!el && ['SECTION', 'HEADER', 'FOOTER', 'ASIDE'].indexOf(el.tagName) !== -1;
    }
    function aisDecorLayers(sec) {
        return Array.prototype.filter.call(sec.children, function(c) {
            if (c.getAttribute('aria-hidden') !== 'true' || c.tagName === 'VIDEO') return false;
            return window.getComputedStyle(c).position === 'absolute';
        });
    }
    function aisToggleDecor(sec, hide) {
        if (hide) {
            aisDecorLayers(sec).forEach(function(c) {
                c.setAttribute('data-ais-bgoff', c.style.display || '-');
                c.style.setProperty('display', 'none', 'important');
            });
        } else {
            sec.querySelectorAll(':scope > [data-ais-bgoff]').forEach(function(c) {
                const was = c.getAttribute('data-ais-bgoff');
                c.removeAttribute('data-ais-bgoff');
                c.style.removeProperty('display');
                if (was && was !== '-') c.style.display = was;
                if (!c.getAttribute('style')) c.removeAttribute('style');
            });
        }
    }
    // Some heroes hold their picture as a real <img> in a background layer
    // (hero-full): a chosen picture then replaces that image directly.
    function aisBackdropImage(sec) {
        return sec.querySelector(':scope > [class*="__bg"] img, :scope > [class*="__media"] img');
    }
    // Returns true when the value was handled by swapping that image.
    function aisSectionBackground(sec, value) {
        const img = aisBackdropImage(sec);
        const m = /url\(["']?([^"')]+)["']?\)\s*$/.exec(value || '');
        if (img) {
            if (m) {
                if (!img.hasAttribute('data-ais-orig-src')) img.setAttribute('data-ais-orig-src', img.getAttribute('src') || '');
                img.removeAttribute('srcset');
                img.setAttribute('src', m[1]);
                return true;
            }
            if (img.hasAttribute('data-ais-orig-src')) {
                img.setAttribute('src', img.getAttribute('data-ais-orig-src'));
                img.removeAttribute('data-ais-orig-src');
                return true;
            }
            return false;
        }
        aisToggleDecor(sec, !!m);
        return false;
    }

    function applyStyleToSelectedElement(property, value, state) {
        if (!selectedElement) return;

        // v7.0.8: background-video is a DOM operation, not a CSS property.
        // value is '' (remove) or JSON {url, overlay}.
        if (property === 'background-video' && !state) {
            if (aisIsSectionLike(selectedElement)) aisToggleDecor(selectedElement, !!value);
            applyBackgroundVideoToSelected(value);
            return;
        }
        if (property === 'background-image' && !state && aisIsSectionLike(selectedElement)) {
            if (aisSectionBackground(selectedElement, value)) return;
        }

        if (applyIconOrImageSpecialCase(property, value)) return;

        const aisId = ensureAisId(selectedElement);

        const compDisplay = window.getComputedStyle(selectedElement).display;
        if (compDisplay === 'inline' && !state) {
            setManagedStyle(aisId, 'desktop', 'display', 'inline-block');
        }
        if (!state) {
            setManagedStyle(aisId, 'desktop', 'box-sizing', 'border-box');
        }

        const decls = resolveStyleDeclarations(property, value, selectedElement);
        Object.keys(decls).forEach(prop => {
            const v = decls[prop];

            // Drop any inline copy of this property so the managed sheet is
            // the single source of truth and the breakpoints can override it.
            // (Skipped for hover states.)
            if (!state && selectedElement.style.getPropertyValue(prop)) {
                selectedElement.style.removeProperty(prop);
            }

            setManagedStyle(aisId, 'desktop', prop, v === null ? '' : v, state);
        });
    }

    // ------------------------------------------------------------------
    // Responsive Controls (Feature 4)
    //
    // ALL editor style edits - desktop included - live in one managed
    // stylesheet keyed by [data-ais-id], in this order:
    //
    //     [data-ais-id="x"] { ... }                     <- desktop / base
    //     @media (max-width: 1024px) { ... }           <- tablet
    //     @media (max-width: 767px) { ... }            <- mobile
    //
    // v7.0.0: breakpoints aligned with Kadence (1024/767). Pre-7.0 pages
    // saved with 900/480 keep working - their rules stay valid CSS and
    // deviceForMediaRule still recognizes the legacy queries for reading.
    // New writes always use the current breakpoints above.
    //
    // Desktop edits used to be written as inline styles, which silently
    // broke every tablet/mobile override: an inline !important declaration
    // always beats a stylesheet !important one, so the media queries could
    // never win. Keeping everything in one sheet means equal specificity
    // and plain source order decides, which is exactly what we want.
    //
    // Inline declarations for a managed property are stripped on edit so
    // markup from older saves (or from the imported HTML) can't override
    // the breakpoints either.
    // ------------------------------------------------------------------
    const AIS_BREAKPOINTS = Object.assign({ tablet: 1024, mobile: 767 }, window.smScreens || {});
    // v15.8.0: with own screen sizes the server has already moved old rules.
    const AIS_OWN_SIZES = AIS_BREAKPOINTS.tablet !== 1024 || AIS_BREAKPOINTS.mobile !== 767;
    const AIS_LEGACY_BREAKPOINTS = AIS_OWN_SIZES ? { tablet: -1, mobile: -1 } : { tablet: 900, mobile: 480 };

    /** Pages are always stored with 1024 and 767, whatever the sizes are today. */
    function swapSizes(css, from, to) {
        if (!AIS_OWN_SIZES) return css;
        return css.replace(/\(max-width:\s*(\d+)px\)/g, (m, n) => +n === from.tablet ? '(max-width: ' + to.tablet + 'px)' : +n === from.mobile ? '(max-width: ' + to.mobile + 'px)' : m);
    }
    const storedSizes = css => swapSizes(css, AIS_BREAKPOINTS, { tablet: 1024, mobile: 767 });
    const screenSizes = css => swapSizes(css, { tablet: 1024, mobile: 767 }, AIS_BREAKPOINTS);
    const AIS_DEVICE_ORDER = ['tablet', 'mobile'];

    function normalizeMediaText(t) {
        return (t || '').replace(/\s+/g, '');
    }

    function getResponsiveStyleEl() {
        let el = document.getElementById('ais-responsive-styles');
        if (!el) {
            el = document.createElement('style');
            el.id = 'ais-responsive-styles';
            document.head.appendChild(el);
        }
        return el;
    }

    function deviceForMediaRule(rule) {
        const text = normalizeMediaText(rule.media.mediaText);
        for (let i = 0; i < AIS_DEVICE_ORDER.length; i++) {
            const d = AIS_DEVICE_ORDER[i];
            if (text === normalizeMediaText(`(max-width: ${AIS_BREAKPOINTS[d]}px)`) ||
                text === normalizeMediaText(`(max-width: ${AIS_LEGACY_BREAKPOINTS[d]}px)`)) {
                return d;
            }
        }
        return null;
    }

    function findOrCreateMediaRule(sheet, device) {
        const maxWidth = AIS_BREAKPOINTS[device];
        const wantedText = normalizeMediaText(`(max-width: ${maxWidth}px)`);
        const legacyText = normalizeMediaText(`(max-width: ${AIS_LEGACY_BREAKPOINTS[device]}px)`);

        for (let i = 0; i < sheet.cssRules.length; i++) {
            const rule = sheet.cssRules[i];
            if (rule.type === CSSRule.MEDIA_RULE && normalizeMediaText(rule.media.mediaText) === wantedText) {
                return rule;
            }
        }

        // v7.0.0: one-time migration - a pre-7.0 legacy query for this device
        // gets its rules moved to the new breakpoint instead of leaving two
        // competing queries behind.
        for (let i = 0; i < sheet.cssRules.length; i++) {
            const rule = sheet.cssRules[i];
            if (rule.type === CSSRule.MEDIA_RULE && normalizeMediaText(rule.media.mediaText) === legacyText) {
                const inner = [];
                for (let j = 0; j < rule.cssRules.length; j++) {
                    inner.push(rule.cssRules[j].cssText);
                }
                sheet.deleteRule(i);
                const cssText = `@media (max-width: ${maxWidth}px) { ${inner.join(' ')} }`;
                const myPriority = AIS_DEVICE_ORDER.indexOf(device);
                let insertIndex = sheet.cssRules.length;
                for (let k = 0; k < sheet.cssRules.length; k++) {
                    const r = sheet.cssRules[k];
                    if (r.type === CSSRule.MEDIA_RULE) {
                        const existingDevice = deviceForMediaRule(r);
                        const existingPriority = existingDevice ? AIS_DEVICE_ORDER.indexOf(existingDevice) : -1;
                        if (existingPriority > myPriority) {
                            insertIndex = k;
                            break;
                        }
                    }
                }
                sheet.insertRule(cssText, insertIndex);
                return sheet.cssRules[insertIndex];
            }
        }

        // Always keep tablet before mobile in source order, regardless of
        // which breakpoint the user happens to edit first, so the cascade
        // resolves mobile-over-tablet correctly at very small widths.
        const myPriority = AIS_DEVICE_ORDER.indexOf(device);
        let insertIndex = sheet.cssRules.length;
        for (let i = 0; i < sheet.cssRules.length; i++) {
            const rule = sheet.cssRules[i];
            if (rule.type === CSSRule.MEDIA_RULE) {
                const existingDevice = deviceForMediaRule(rule);
                const existingPriority = existingDevice ? AIS_DEVICE_ORDER.indexOf(existingDevice) : -1;
                if (existingPriority > myPriority) {
                    insertIndex = i;
                    break;
                }
            }
        }

        sheet.insertRule(`@media (max-width: ${maxWidth}px) {}`, insertIndex);
        return sheet.cssRules[insertIndex];
    }

    // v7.0.0: hover states. Every managed rule can exist in a :hover
    // variant; the selector gains the pseudo-class and the panel reads it
    // back when hover mode is active.
    let currentHoverMode = false;

    function hoverSelector(aisId, state) {
        const base = `[data-ais-id="${aisId}"]`;
        return state === 'hover' ? base + ':hover' : base;
    }

    function findOrCreateElementRule(container, aisId, state) {
        const selector = hoverSelector(aisId, state);
        for (let i = 0; i < container.cssRules.length; i++) {
            const rule = container.cssRules[i];
            if (rule.type === CSSRule.STYLE_RULE && rule.selectorText === selector) {
                return rule;
            }
        }
        const index = container.cssRules.length;
        container.insertRule(`${selector} {}`, index);
        return container.cssRules[index];
    }

    /**
     * Base (desktop) rules must always precede the media blocks, otherwise
     * they'd override the breakpoints they're supposed to be overridden by.
     */
    function findOrCreateBaseRule(sheet, aisId, state) {
        const selector = hoverSelector(aisId, state);
        let firstMediaIndex = sheet.cssRules.length;

        for (let i = 0; i < sheet.cssRules.length; i++) {
            const rule = sheet.cssRules[i];
            if (rule.type === CSSRule.STYLE_RULE && rule.selectorText === selector) {
                return rule;
            }
            if (rule.type === CSSRule.MEDIA_RULE && i < firstMediaIndex) {
                firstMediaIndex = i;
            }
        }

        sheet.insertRule(`${selector} {}`, firstMediaIndex);
        return sheet.cssRules[firstMediaIndex];
    }

    /**
     * Writes one declaration for one element at one breakpoint.
     * device === 'desktop' targets the base rule; otherwise the media block.
     */
    function setManagedStyle(aisId, device, property, value, state) {
        const sheet = getResponsiveStyleEl().sheet;
        if (!sheet) return;

        const isDesktop = (device === 'desktop');
        if (!isDesktop && !AIS_BREAKPOINTS[device]) return;

        const container = isDesktop ? null : findOrCreateMediaRule(sheet, device);
        const elRule = isDesktop ? findOrCreateBaseRule(sheet, aisId, state) : findOrCreateElementRule(container, aisId, state);

        if (value === undefined || value === null || value === '') {
            elRule.style.removeProperty(property);
        } else {
            elRule.style.setProperty(property, value, 'important');
        }

        // Tidy up empty rules so the stylesheet never accumulates dead
        // weight from properties that were set and then cleared again.
        if (elRule.style.length === 0) {
            const parent = isDesktop ? sheet : container;
            const idx = Array.from(parent.cssRules).indexOf(elRule);
            if (idx !== -1) parent.deleteRule(idx);
        }
        if (!isDesktop && container.cssRules.length === 0) {
            const midx = Array.from(sheet.cssRules).indexOf(container);
            if (midx !== -1) sheet.deleteRule(midx);
        }
    }

    /**
     * Reads back what the managed sheet currently sets for an element at a
     * given breakpoint (used to populate the panel and to avoid writing
     * redundant overrides).
     */
    function getManagedStyle(aisId, device, property) {
        const el = document.getElementById('ais-responsive-styles');
        if (!el || !el.sheet) return '';
        const sheet = el.sheet;
        const selector = `[data-ais-id="${aisId}"]`;

        if (device === 'desktop') {
            for (let i = 0; i < sheet.cssRules.length; i++) {
                const rule = sheet.cssRules[i];
                if (rule.type === CSSRule.STYLE_RULE && rule.selectorText === selector) {
                    return rule.style.getPropertyValue(property) || '';
                }
            }
            return '';
        }

        for (let i = 0; i < sheet.cssRules.length; i++) {
            const rule = sheet.cssRules[i];
            if (rule.type !== CSSRule.MEDIA_RULE) continue;
            if (deviceForMediaRule(rule) !== device) continue;
            for (let j = 0; j < rule.cssRules.length; j++) {
                if (rule.cssRules[j].selectorText === selector) {
                    return rule.cssRules[j].style.getPropertyValue(property) || '';
                }
            }
        }
        return '';
    }

    // v7.0.0: Google Fonts loader. The curated font list lives in
    // AIS_GOOGLE_FONT_NAMES (family -> true). When the user picks one in the
    // Typography panel we inject the Google Fonts stylesheet into the iframe
    // head (display=swap) so the canvas renders it instantly, and we track
    // every used family in AIS_USED_FONTS so the save payload can tell the
    // server which fonts the public page must load.
    const AIS_GOOGLE_FONT_NAMES = {
        'Inter': 1, 'Roboto': 1, 'Open Sans': 1, 'Lato': 1, 'Montserrat': 1,
        'Poppins': 1, 'Raleway': 1, 'Nunito': 1, 'Nunito Sans': 1,
        'Playfair Display': 1, 'Merriweather': 1, 'Lora': 1, 'PT Serif': 1,
        'Oswald': 1, 'Bebas Neue': 1, 'Anton': 1, 'Archivo': 1,
        'Work Sans': 1, 'DM Sans': 1, 'Manrope': 1, 'Plus Jakarta Sans': 1,
        'Outfit': 1, 'Space Grotesk': 1, 'Sora': 1, 'Figtree': 1,
        'Rubik': 1, 'Karla': 1, 'Heebo': 1, 'IBM Plex Sans': 1,
        'Source Serif 4': 1, 'Crimson Pro': 1, 'Libre Baskerville': 1,
        'Dancing Script': 1, 'Pacifico': 1, 'Caveat': 1,
        'JetBrains Mono': 1, 'Roboto Mono': 1, 'Fira Code': 1
    };
    const AIS_USED_FONTS = {};

    function aisFontSlug(family) {
        return (family || '').trim().replace(/['"]/g, '').split(',')[0].trim();
    }

    function ensureGoogleFontLoaded(family) {
        const name = aisFontSlug(family);
        if (!name || !AIS_GOOGLE_FONT_NAMES[name] || AIS_USED_FONTS[name]) return;
        AIS_USED_FONTS[name] = true;
        const href = 'https://fonts.googleapis.com/css2?family=' +
            encodeURIComponent(name).replace(/%20/g, '+') +
            ':ital,wght@0,100..900;1,100..900&display=swap';
        if (document.querySelector('link[data-ais-font="' + name + '"]')) return;
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        link.setAttribute('data-ais-font', name);
        document.head.appendChild(link);
    }

    // Fonts that arrive with the page (managed stylesheet, page CSS, inline
    // styles) need the same treatment on editor boot, otherwise the canvas
    // shows a fallback until the user touches the control.
    function scanAndLoadUsedFonts() {
        const found = {};
        const mark = (v) => {
            const name = aisFontSlug(v);
            if (name && AIS_GOOGLE_FONT_NAMES[name]) found[name] = true;
        };
        try {
            const sheets = [getResponsiveStyleEl().sheet];
            const pageCss = document.getElementById('ais-page-css');
            if (pageCss && pageCss.sheet) sheets.push(pageCss.sheet);
            sheets.forEach(sheet => {
                if (!sheet) return;
                const walk = (rules) => {
                    for (let i = 0; i < rules.length; i++) {
                        const r = rules[i];
                        if (r.type === CSSRule.MEDIA_RULE) { walk(r.cssRules); continue; }
                        if (r.style && r.style.getPropertyValue('font-family')) mark(r.style.getPropertyValue('font-family'));
                    }
                };
                try { walk(sheet.cssRules); } catch (e) { /* cross-origin sheet */ }
            });
        } catch (e) { /* noop */ }
        document.querySelectorAll('[style*="font-family"]').forEach(el => {
            mark(el.style.getPropertyValue('font-family'));
        });
        Object.keys(found).forEach(ensureGoogleFontLoaded);
    }

    function getUsedGoogleFonts() {
        return Object.keys(AIS_USED_FONTS);
    }

    // v7.0.0: Row Layout panel support. Our own rows keep the grid on an
    // inner .ai-container; imported rows may carry it on the element itself
    // or a child. This finds whichever element actually lays the columns out.
    function findRowGrid(el) {
        if (!el || el.nodeType !== 1) return null;
        try {
            if (window.getComputedStyle(el).display === 'grid') return el;
        } catch (e) { return null; }
        const inner = el.querySelector('.ai-container, .ai-row-grid');
        if (inner) {
            try {
                if (window.getComputedStyle(inner).display === 'grid') return inner;
            } catch (e) {}
        }
        const children = el.children || [];
        for (let i = 0; i < children.length; i++) {
            try {
                if (window.getComputedStyle(children[i]).display === 'grid') return children[i];
            } catch (e) {}
        }
        return null;
    }

    function applyRowLayoutChange(prop, value) {
        if (!selectedElement) return;
        pushHistoryDebounced();
        const grid = findRowGrid(selectedElement);
        const device = currentEditDevice || 'desktop';
        if (prop === 'max-width' || prop === 'min-height') {
            // These belong on the selected section/container itself.
            const decls = resolveStyleDeclarations(prop, value, selectedElement);
            const aisId = ensureAisId(selectedElement);
            Object.keys(decls).forEach(p => {
                setManagedStyle(aisId, device, p, decls[p] === null ? '' : decls[p]);
            });
            if (prop === 'max-width' && value) {
                setManagedStyle(aisId, device, 'margin-left', 'auto');
                setManagedStyle(aisId, device, 'margin-right', 'auto');
            }
            positionFloatingMenu();
            return;
        }
        if (!grid) return;
        const gridId = ensureAisId(grid);
        const cssProp = prop === 'columns' ? 'grid-template-columns' : (prop === 'gap' ? 'gap' : 'align-items');
        let v = value;
        if (prop === 'columns' && v === '1') {
            // Single column: collapse the grid to one track.
            v = '1fr';
        }
        setManagedStyle(gridId, device, cssProp, v || '');
        // Changing the column count rebalances existing columns; make sure
        // every direct child can actually sit in the new tracks.
        if (prop === 'columns' && grid.children) {
            for (let i = 0; i < grid.children.length; i++) {
                const child = grid.children[i];
                if (child.nodeType === 1) {
                    const cid = ensureAisId(child);
                    setManagedStyle(cid, device, 'min-width', '0');
                }
            }
        }
        positionFloatingMenu();
    }

    // v6.5.1: which device the Styles panel is currently editing. The panel
    // notifies the iframe on every viewport switch (ai-editor-device-change)
    // so a re-announced selection carries that device's values.
    let currentEditDevice = 'desktop';

    // Managed-sheet CSS property -> camelCase key used in the selection
    // payload that populates the Styles panel.
    const AIS_DEVICE_STYLE_KEYS = {
        'color': 'color', 'background-color': 'backgroundColor', 'font-size': 'fontSize',
        'background-image': 'backgroundImage',
        'font-family': 'fontFamily', 'font-weight': 'fontWeight', 'line-height': 'lineHeight',
        'letter-spacing': 'letterSpacing', 'text-transform': 'textTransform', 'font-style': 'fontStyle',
        'box-shadow': 'boxShadow',
        'margin-top': 'marginTop', 'margin-right': 'marginRight', 'margin-bottom': 'marginBottom', 'margin-left': 'marginLeft',
        'padding-top': 'paddingTop', 'padding-right': 'paddingRight', 'padding-bottom': 'paddingBottom', 'padding-left': 'paddingLeft',
        'border-radius': 'borderRadius', 'border-width': 'borderWidth', 'border-style': 'borderStyle', 'border-color': 'borderColor',
        'border-top-left-radius': 'borderTopLeftRadius', 'border-top-right-radius': 'borderTopRightRadius',
        'border-bottom-right-radius': 'borderBottomRightRadius', 'border-bottom-left-radius': 'borderBottomLeftRadius',
        'border-top-width': 'borderTopWidth', 'border-right-width': 'borderRightWidth',
        'border-bottom-width': 'borderBottomWidth', 'border-left-width': 'borderLeftWidth',
        'text-align': 'textAlign', 'display': 'display', 'width': 'width', 'height': 'height',
        'max-width': 'maxWidth', 'min-height': 'minHeight', 'gap': 'gap',
        'flex-direction': 'flexDirection', 'justify-content': 'justifyContent', 'align-items': 'alignItems'
    };

    /**
     * v6.5.1: every managed declaration for one element at one device, as a
     * CSS-property -> value map. The Styles panel shows these instead of
     * stale desktop computed values when a breakpoint is being edited - and
     * the Page node (<body>) needs them even at desktop, because its styles
     * are never inline.
     */
    function getManagedStylesForDevice(aisId, device, state) {
        const out = {};
        const el = document.getElementById('ais-responsive-styles');
        if (!el || !el.sheet) return out;
        const selector = hoverSelector(aisId, state);

        const collect = (rules) => {
            for (let i = 0; i < rules.length; i++) {
                const rule = rules[i];
                if (rule.type === CSSRule.STYLE_RULE && rule.selectorText === selector) {
                    for (let j = 0; j < rule.style.length; j++) {
                        const prop = rule.style[j];
                        out[prop] = rule.style.getPropertyValue(prop);
                    }
                }
            }
        };

        if (device === 'desktop') {
            collect(el.sheet.cssRules);
        } else {
            for (let i = 0; i < el.sheet.cssRules.length; i++) {
                const rule = el.sheet.cssRules[i];
                if (rule.type === CSSRule.MEDIA_RULE && deviceForMediaRule(rule) === device) {
                    collect(rule.cssRules);
                }
            }
        }
        return out;
    }

    /**
     * v6.5.1: lay the device's managed declarations over the selection
     * payload's styles so the panel shows what that device actually uses.
     */
    function overlayDeviceStyles(styles, aisId, device) {
        const state = currentHoverMode ? 'hover' : '';
        const managed = getManagedStylesForDevice(aisId, device, state);
        Object.keys(managed).forEach(prop => {
            const key = AIS_DEVICE_STYLE_KEYS[prop];
            if (!key) return;
            let val = managed[prop];
            if (key === 'color' || key === 'backgroundColor' || key === 'borderColor') {
                val = rgbToHex(val);
            }
            styles[key] = val;
        });
    }

    function applyResponsiveStyleChange(device, property, value, state) {
        if (!selectedElement) return;
        const aisId = ensureAisId(selectedElement);

        const compDisplay = window.getComputedStyle(selectedElement).display;
        if (compDisplay === 'inline' && !state) {
            setManagedStyle(aisId, device, 'display', 'inline-block');
        }

        const decls = resolveStyleDeclarations(property, value, selectedElement);
        Object.keys(decls).forEach(prop => {
            const v = decls[prop];

            // An inline declaration on the element would outrank the media
            // query no matter what, so hand that property over to the
            // managed sheet before writing the breakpoint override.
            // (Skipped for hover states - the :hover rule must not disturb
            // the normal cascade.)
            if (!state && selectedElement.style.getPropertyValue(prop)) {
                const inlineValue = selectedElement.style.getPropertyValue(prop);
                selectedElement.style.removeProperty(prop);
                if (!getManagedStyle(aisId, 'desktop', prop)) {
                    setManagedStyle(aisId, 'desktop', prop, inlineValue);
                }
            }

            setManagedStyle(aisId, device, prop, v === null ? '' : v, state);
        });
    }

    function serializeResponsiveStylesheet() {
        const el = document.getElementById('ais-responsive-styles');
        if (!el || !el.sheet) return '';
        return storedSizes(Array.from(el.sheet.cssRules).map(r => r.cssText).join('\n'));
    }

    /**
     * v7.0.0: My Designs. Collect the selected element's outer HTML plus
     * every managed-stylesheet rule that targets it (base, breakpoints and
     * :hover variants), so a saved design carries its styling with it.
     */
    // The stylesheet blocks a library section brought with it (each one is
    // marked /*ais-s:id*/), for the section being saved and everything in it.
    // A template saved without them would look unstyled on another page.
    function collectTemplatePageCss(root) {
        const style = pageCssStyle();
        const txt = style ? style.textContent : '';
        if (!txt) return '';
        const ids = [];
        const add = function(n) {
            const v = n && n.getAttribute && n.getAttribute('data-ais-section');
            if (v && ids.indexOf(v) === -1) ids.push(v);
        };
        add(root.closest('[data-ais-section]'));
        add(root);
        root.querySelectorAll('[data-ais-section]').forEach(add);
        let out = '';
        ids.forEach(function(id) {
            const mark = '/*ais-s:' + id + '*/';
            const i = txt.indexOf(mark);
            if (i < 0) return;
            let j = txt.indexOf('/*ais-s:', i + mark.length);
            if (j < 0) j = txt.length;
            out += txt.slice(i, j) + '\n';
        });
        return out.trim();
    }

    function getElementDesignData() {
        if (!selectedElement) return null;
        const html = selectedElement.outerHTML;
        // Styles set in the editor live on data-ais-id selectors: take the
        // rules of the element and of everything inside it.
        const idSet = {};
        [selectedElement].concat(Array.from(selectedElement.querySelectorAll('[data-ais-id]'))).forEach(function(n) {
            const id = n.getAttribute('data-ais-id');
            if (id) idSet[id] = true;
        });
        let css = '';
        const el = document.getElementById('ais-responsive-styles');
        if (el && el.sheet && Object.keys(idSet).length) {
            const wanted = function(sel) {
                return sel.split(',').some(function(part) {
                    const m = /^\s*\[data-ais-id="([^"]+)"\](:hover)?\s*$/.exec(part);
                    return !!(m && idSet[m[1]]);
                });
            };
            const collect = (rules) => {
                const out = [];
                for (let i = 0; i < rules.length; i++) {
                    const rule = rules[i];
                    if (rule.type === CSSRule.STYLE_RULE && wanted(rule.selectorText)) {
                        out.push(rule.cssText);
                    } else if (rule.type === CSSRule.MEDIA_RULE) {
                        const inner = collect(rule.cssRules);
                        if (inner.length) {
                            out.push(`@media ${rule.media.mediaText} { ${inner.join(' ')} }`);
                        }
                    }
                }
                return out;
            };
            css = collect(el.sheet.cssRules).join('\n');
        }
        const pageCss = collectTemplatePageCss(selectedElement);
        if (pageCss) css += '\n/*ais-tpl-page-css*/\n' + pageCss;
        return { html: html, css: css };
    }

    /**
     * v7.0.0: insert a saved design. The HTML goes through the normal
     * section-insert path; its CSS is appended to the managed stylesheet
     * with fresh data-ais-ids so it never collides with existing rules.
     */
    function insertDesignFromData(html, css) {
        const tpl = document.createElement('template');
        tpl.innerHTML = (html || '').trim();
        const nodes = Array.prototype.slice.call(tpl.content.children);
        if (!nodes.length) {
            insertResult(false, 'That design has no valid HTML.');
            return;
        }
        pushHistory();

        // Give every element a fresh id so the design's CSS can be rebound.
        const idMap = {};
        nodes.forEach(node => {
            const all = [node].concat(Array.from(node.querySelectorAll('[data-ais-id]')));
            all.forEach(n => {
                const oldId = n.getAttribute('data-ais-id');
                if (oldId && !idMap[oldId]) {
                    idMap[oldId] = 'ais' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
                }
            });
        });
        const rewriteCss = (cssText) => {
            let out = cssText || '';
            Object.keys(idMap).forEach(oldId => {
                out = out.split(`[data-ais-id="${oldId}"]`).join(`[data-ais-id="${idMap[oldId]}"]`);
            });
            return out;
        };

        const anchor = componentHost(selectedElement) || selectedElement;
        const usable = (anchor && anchor.parentNode && anchor !== pageFooter());
        nodes.forEach(node => {
            // Apply fresh ids before insertion.
            const all = [node].concat(Array.from(node.querySelectorAll('[data-ais-id]')));
            all.forEach(n => {
                const oldId = n.getAttribute('data-ais-id');
                if (oldId && idMap[oldId]) n.setAttribute('data-ais-id', idMap[oldId]);
            });
            // Elements saved without an id still need one for future edits.
            all.forEach(n => { if (!n.getAttribute('data-ais-id')) ensureAisId(n); });

            if (!usable) {
                addToPageEnd(node);
            } else {
                anchor.parentNode.insertBefore(node, anchor.nextSibling);
            }
            adoptNewMarkup(node);
        });

        // Class-based styles of library sections go back into the page
        // stylesheet, once per section, exactly like inserting from the library.
        let managedCss = css || '';
        const cut = managedCss.indexOf('/*ais-tpl-page-css*/');
        if (cut !== -1) {
            const pagePart = managedCss.slice(cut + '/*ais-tpl-page-css*/'.length);
            managedCss = managedCss.slice(0, cut);
            pagePart.split(/(?=\/\*ais-s:)/).forEach(function(block) {
                const mm = /^\/\*ais-s:([^*]+)\*\//.exec(block.trim());
                if (mm) appendSectionCss(mm[1], block.trim().replace(/^\/\*ais-s:[^*]+\*\/\s*/, ''));
            });
        }
        // Append the design's CSS (rebound to the fresh ids).
        const freshCss = rewriteCss(managedCss);
        if (freshCss.trim()) {
            const styleEl = getResponsiveStyleEl();
            const sheet = styleEl.sheet;
            // Parse via a temp style element so multi-rule text is safe.
            const tmp = document.createElement('style');
            tmp.textContent = freshCss;
            document.head.appendChild(tmp);
            try {
                const tmpSheet = tmp.sheet;
                for (let i = 0; i < tmpSheet.cssRules.length; i++) {
                    sheet.insertRule(tmpSheet.cssRules[i].cssText, sheet.cssRules.length);
                }
            } catch (e) { /* malformed design CSS - HTML still inserted */ }
            document.head.removeChild(tmp);
        }

        selectElement(nodes[0]);
        nodes[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        updateNavigator();
        insertResult(true, 'Design inserted and ready to edit.');
    }

    function swapIconInSelectedElement(svgMarkup) {
        if (!selectedElement || !svgMarkup) return;

        const target = selectedElement.classList.contains('ai-icon-badge') ? selectedElement : (selectedElement.closest('.ai-icon-badge') || selectedElement);

        if (isSvgEl(target)) {
            const temp = document.createElement('div');
            temp.innerHTML = svgMarkup.trim();
            const newSvg = temp.querySelector('svg');
            if (!newSvg) return;
            // The section's own size, colour and classes stay with the new icon.
            ['class', 'style', 'width', 'height', 'aria-hidden', 'data-ais-id', 'data-ais-type'].forEach(a => {
                if (target.hasAttribute(a)) newSvg.setAttribute(a, target.getAttribute(a));
                else if (a === 'width' || a === 'height') { const r = target.getBoundingClientRect(); if (r.width) newSvg.setAttribute(a, Math.round(r[a])); }
            });
            target.parentNode.replaceChild(newSvg, target);
            selectElement(newSvg);
        } else {
            target.innerHTML = svgMarkup.trim();
            selectElement(target);
        }
    }

    // ------------------------------------------------------------------
    // Add Elements (Feature 3) - driven entirely by the shared element
    // registry (assets/js/editor-elements-registry.js), loaded into this
    // iframe alongside this script. Adding a brand new insertable element
    // in the future only requires a new registry entry, nothing here.
    // ------------------------------------------------------------------
    /**
     * Anything added inside a linked component would vanish on save (only its
     * text, images and links belong to the page), so new and moved elements
     * go next to the component instead.
     */
    function componentHost(node) {
        return node && node.closest ? node.closest('[data-ais-global][data-sm-defaults]') : null;
    }

    function outsideComponent(el, position) {
        const host = componentHost(el);
        if (!host || (el === host && position !== 'inside')) return { el: el, position: position };
        return { el: host, position: position === 'before' ? 'before' : 'after' };
    }

    /** The page's footer at body level, shared or its own. New content belongs above it. */
    function pageFooter() {
        const shared = document.querySelector('body > [data-ais-part="footer"]');
        if (shared) return shared;
        for (let el = document.body.lastElementChild; el; el = el.previousElementSibling) {
            if (el.classList.contains('ai-editor-ui') || /^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT|DIALOG)$/.test(el.tagName)) continue;
            return el.tagName === 'FOOTER' ? el : null;
        }
        return null;
    }

    /** "End of the page" means above the footer. */
    function addToPageEnd(node) {
        const spot = outsideScriptArea({ parent: document.body, before: pageFooter() });
        spot.parent.insertBefore(node, spot.before);
    }

    /** Anything placed inside an area the page's scripts redraw is lost, so go after it. */
    function outsideScriptArea(target) {
        const probe = target.before && target.before.parentNode === target.parent ? target.before : target.parent;
        const area = (window.smwpBuilt || []).find(el => el !== document.body && el.isConnected && el.contains(probe) && (el !== probe || el === target.parent));
        return area ? { parent: area.parentNode, before: area.nextSibling } : target;
    }

    function resolveInsertionTarget(type) {
        let target = findInsertionTarget(type);
        // With the footer selected, or nothing, "after" it would leave the page's content below the footer.
        const footer = pageFooter();
        if (footer && target.parent === document.body && (!target.before || footer.compareDocumentPosition(target.before) & Node.DOCUMENT_POSITION_FOLLOWING)) {
            target = { parent: document.body, before: footer };
        }
        const host = componentHost(target.parent);
        return outsideScriptArea(host ? { parent: host.parentNode, before: host.nextSibling } : target);
    }

    function findInsertionTarget(type) {
        const entry = window.AIS_ELEMENT_REGISTRY_MAP ? window.AIS_ELEMENT_REGISTRY_MAP[type] : null;
        const allowedParents = entry ? entry.allowedParents : null;

        if (!selectedElement) {
            return { parent: document.body, before: null };
        }

        if (!allowedParents) {
            // Any container is fine - keep the previous behavior of
            // inserting right after the current selection.
            return { parent: selectedElement.parentNode, before: selectedElement.nextSibling };
        }

        // Walk up from the selection looking for an ancestor whose type the
        // registry allows as a parent, rather than forcing invalid nesting.
        let candidate = isAisContainerType(selectedElement.getAttribute('data-ais-type')) ? selectedElement : selectedElement.parentNode;
        while (candidate && candidate !== document.body) {
            if (allowedParents.indexOf(candidate.getAttribute('data-ais-type')) !== -1) {
                return { parent: candidate, before: null };
            }
            candidate = candidate.parentElement;
        }

        return { parent: selectedElement.parentNode, before: selectedElement.nextSibling };
    }

    // ------------------------------------------------------------------
    // Code editor: view and edit the raw HTML of any single section/widget
    // ------------------------------------------------------------------

    /**
     * The element's HTML with the editor's own working attributes stripped,
     * so what the user sees is the markup of their page - not the editor's
     * bookkeeping. data-ais-id is kept: it's how styles stay attached.
     */
    function getCleanOuterHtml(el) {
        const clone = el.cloneNode(true);

        const scrub = node => {
            node.classList.remove('ai-editor-selected', 'ai-editor-hovered', 'ai-editor-link-disabled', 'ai-editor-locked', 'ai-editor-dragging', 'ais-drop-target-inside');
            if (node.getAttribute && node.getAttribute('class') === '') node.removeAttribute('class');
            node.removeAttribute('contenteditable');
            node.removeAttribute('data-ai-editor-temp-id');
            node.removeAttribute('draggable');
        };

        scrub(clone);
        clone.querySelectorAll('*').forEach(scrub);
        clone.querySelectorAll('.ai-editor-ui').forEach(n => n.remove());

        return formatHtml(clone.outerHTML);
    }

    /**
     * Light pretty-printer so the code panel shows readable, indented markup
     * instead of one very long line.
     */
    function formatHtml(html) {
        const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
        const tokens = html.replace(/>\s*</g, '><').split(/(<[^>]+>)/).filter(t => t.trim() !== '');
        let depth = 0;
        const out = [];

        tokens.forEach(token => {
            if (!token.startsWith('<')) {
                out.push('  '.repeat(depth) + token.trim());
                return;
            }
            const isClosing = token.startsWith('</');
            const tagName = (token.match(/^<\/?\s*([a-zA-Z0-9-]+)/) || [])[1] || '';
            const isSelfClosing = token.endsWith('/>') || VOID.indexOf(tagName.toLowerCase()) !== -1;

            if (isClosing) depth = Math.max(0, depth - 1);
            out.push('  '.repeat(depth) + token);
            if (!isClosing && !isSelfClosing && !token.startsWith('<!')) depth++;
        });

        return out.join('\n');
    }

    /**
     * Replaces the selected element with user-authored HTML.
     */
    /**
     * Registers freshly inserted markup with the editor: stable ids, link
     * neutralising, navigator refresh.
     */
    function adoptNewMarkup( el ) {
        hydrateStableIds(el);
        if ( el.tagName === 'A' ) {
            el.classList.add('ai-editor-link-disabled');
            el.addEventListener('click', blockLinkNavigation);
        }
        el.querySelectorAll('a').forEach(link => {
            link.classList.add('ai-editor-link-disabled');
            link.addEventListener('click', blockLinkNavigation);
        });
    }

    /**
     * Inserts a hand-written/AI-generated section into the page at a chosen
     * position relative to the current selection. The result is a normal
     * editable element - selectable, stylable and code-editable like any
     * other, which is the whole point of pasting code in.
     */
    function insertSectionFromCode( html, position ) {
        if ( typeof html !== 'string' || html.trim() === '' ) {
            insertResult(false, 'Paste some HTML first.');
            return;
        }

        const tpl = document.createElement('template');
        tpl.innerHTML = html.trim();

        const nodes = Array.prototype.slice.call(tpl.content.children);
        if ( nodes.length === 0 ) {
            insertResult(false, 'That code does not contain a valid HTML element.');
            return;
        }

        pushHistory();

        const anchor = componentHost(selectedElement) || selectedElement;
        if (anchor !== selectedElement && position === 'inside') position = 'after';
        const usable = ( anchor && anchor.parentNode && position !== 'end' && ( anchor !== pageFooter() || position === 'inside' || position === 'before' ) );

        nodes.forEach(node => {
            if ( ! usable ) {
                addToPageEnd(node);
            } else if ( position === 'inside' ) {
                anchor.appendChild(node);
            } else if ( position === 'before' ) {
                anchor.parentNode.insertBefore(node, anchor);
            } else {
                anchor.parentNode.insertBefore(node, anchor.nextSibling);
            }
            adoptNewMarkup(node);
        });

        selectElement(nodes[0]);
        nodes[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        updateNavigator();

        insertResult(true, nodes.length + ' element(s) inserted and ready to edit.');
    }

    function insertResult( ok, message ) {
        window.parent.postMessage({ type: 'ai-editor-insert-result', ok: ok, message: message }, window.location.origin);
    }

    /* ======================================================================
       v6.7.0: section library + global sections
       ====================================================================== */

    /**
     * Stamp a UID on an inserted node so the parent can find it again
     * (used when swapping an extracted element for a global placeholder).
     */
    function stampUid( el ) {
        const uid = 'aisu' + Date.now().toString( 36 ) + Math.floor( Math.random() * 1e6 ).toString( 36 );
        el.setAttribute( 'data-ais-uid', uid );
        return uid;
    }

    function pageCssStyle() {
        let style = document.getElementById( 'ais-page-css' );
        if ( ! style ) {
            style = document.createElement( 'style' );
            style.id = 'ais-page-css';
            document.head.appendChild( style );
        }
        return style;
    }

    /**
     * Append a section's stylesheet to #ais-page-css, deduplicated by the
     * /*ais-s:<id>*\/ marker. Undo snapshots cover this style element, so
     * pushing history first keeps the insertion one undo step.
     */
    function appendSectionCss( sectionId, css ) {
        css = ( css || '' ).trim();
        if ( ! css ) return;
        let marker = '/*ais-s:' + sectionId + '*/';
        const style = pageCssStyle();
        if ( style.textContent.indexOf( marker ) !== -1 ) {
            // The page may hold this section's stylesheet from an older plugin
            // version. New markup needs the current one as well, once.
            const latest = '/*ais-s:' + sectionId + '@1580*/';
            if ( style.textContent.indexOf( css ) !== -1 || style.textContent.indexOf( latest ) !== -1 ) return;
            marker = latest;
        }
        style.textContent += '\n' + marker + '\n' + css + '\n';
    }

    /**
     * Insert a library/cloud section: same placement rules as pasting code,
     * plus the section stylesheet (deduped) and a UID on each root node.
     */
    function insertLibrarySection( data ) {
        const html = data.html || '';
        let position = data.position || 'after';
        if ( typeof html !== 'string' || html.trim() === '' ) {
            insertResult( false, 'That section is empty.' );
            return;
        }
        const tpl = document.createElement( 'template' );
        tpl.innerHTML = html.trim();
        const nodes = Array.prototype.slice.call( tpl.content.children );
        if ( ! nodes.length ) {
            insertResult( false, 'That section does not contain a valid HTML element.' );
            return;
        }

        pushHistory();
        appendSectionCss( data.sectionId || 'custom', data.css );

        let anchor, usable;
        if ( data.viaDrop && sectionDropTarget ) {
            // Dropped on the page: exactly where the blue line showed.
            anchor = sectionDropTarget.el && sectionDropTarget.el.isConnected ? sectionDropTarget.el : null;
            position = sectionDropTarget.position === 'before' ? 'before' : 'after';
            usable = !! ( anchor && anchor.parentNode );
            sectionDropTarget = null;
        } else {
            anchor = componentHost( selectedElement ) || selectedElement;
            if ( anchor !== selectedElement && position === 'inside' ) position = 'after';
            usable = ( anchor && anchor.parentNode && position !== 'end' && ( anchor !== pageFooter() || position === 'inside' || position === 'before' ) );
        }

        nodes.forEach( node => {
            freshIds( node );
            stampUid( node );
            if ( ! usable ) {
                addToPageEnd( node );
            } else if ( position === 'inside' ) {
                anchor.appendChild( node );
            } else if ( position === 'before' ) {
                anchor.parentNode.insertBefore( node, anchor );
            } else {
                anchor.parentNode.insertBefore( node, anchor.nextSibling );
            }
            adoptNewMarkup( node );
        } );

        selectElement( nodes[0] );
        nodes[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        updateNavigator();

        insertResult( true, 'Section inserted and ready to edit.' );
    }

    /**
     * Insert a global section as a linked placeholder. The live inner HTML
     * is shown for preview/editing, but the save pipeline empties it so the
     * stored page only references the global id - the single source of
     * truth lives in the globals store.
     */
    function insertGlobalSection( data ) {
        const html = data.html || '';
        let position = data.position || 'after';
        const tpl = document.createElement( 'template' );
        tpl.innerHTML = html.trim();
        const inner = tpl.content.children.length ? tpl.innerHTML : '';

        pushHistory();
        appendSectionCss( 'ais-global-' + data.globalId, data.css );

        const host = document.createElement( 'div' );
        host.setAttribute( 'data-ais-global', String( data.globalId ) );
        host.setAttribute( 'data-ais-global-title', data.globalTitle || '' );
        host.innerHTML = inner;
        stampUid( host );
        rememberComponentDefaults( host );

        const anchor = componentHost(selectedElement) || selectedElement;
        if (anchor !== selectedElement && position === 'inside') position = 'after';
        const usable = ( anchor && anchor.parentNode && position !== 'end' && ( anchor !== pageFooter() || position === 'inside' || position === 'before' ) );
        if ( ! usable ) {
            addToPageEnd( host );
        } else if ( position === 'inside' ) {
            anchor.appendChild( host );
        } else if ( position === 'before' ) {
            anchor.parentNode.insertBefore( host, anchor );
        } else {
            anchor.parentNode.insertBefore( host, anchor.nextSibling );
        }
        adoptNewMarkup( host );

        selectElement( host );
        host.scrollIntoView({ behavior: 'smooth', block: 'center' });
        updateNavigator();

        insertResult( true, 'Global section inserted. Edits to the global update every page.' );
    }

    /**
     * Clean one element the way getCleanPageHtml cleans the whole page.
     */
    function cleanOneElement( el ) {
        const clone = el.cloneNode( true );
        clone.querySelectorAll( '.ai-editor-ui' ).forEach( n => n.remove() );
        const all = [ clone ].concat( Array.prototype.slice.call( clone.querySelectorAll( '*' ) ) );
        all.forEach( node => {
            node.classList.remove( 'ai-editor-selected', 'ai-editor-hovered', 'ai-editor-link-disabled', 'ai-editor-locked', 'ai-editor-dragging', 'ais-drop-target-inside' );
            if ( node.getAttribute( 'class' ) === '' ) node.removeAttribute( 'class' );
            node.removeAttribute( 'contenteditable' );
            node.removeAttribute( 'draggable' );
            node.removeAttribute( 'data-ai-editor-temp-id' );
            node.removeAttribute( 'data-ais-uid' );
        } );
        emptyLoops( clone );
        return clone;
    }

    /**
     * Pull the selected element's own CSS out of #ais-page-css: first by
     * the section marker it was inserted with, otherwise by matching its
     * class names against rule selectors.
     */
    function extractElementCss( el ) {
        const style = document.getElementById( 'ais-page-css' );
        if ( ! style ) return '';
        const cssText = style.textContent || '';

        // Collect every class on the element and its descendants.
        const classes = new Set();
        el.querySelectorAll( '*' ).forEach( n => n.classList.forEach( c => classes.add( c ) ) );
        el.classList.forEach( c => classes.add( c ) );

        const blocks = cssText.split( /\/\*ais-s:([^*]*)\*\// );
        // blocks[0] is pre-marker CSS; then pairs of (id, css).
        let out = '';
        for ( let i = 1; i < blocks.length; i += 2 ) {
            const css = blocks[ i + 1 ] || '';
            let keep = false;
            classes.forEach( c => {
                if ( css.indexOf( '.' + c ) !== -1 ) keep = true;
            } );
            if ( keep ) out += '\n/*ais-s:' + blocks[i] + '*/\n' + css;
        }
        if ( out.trim() ) return out.trim();

        // Fallback: any rule whose selector mentions one of the classes.
        const rules = cssText.match( /[^{}]*\{[^{}]*\}/g ) || [];
        const kept = rules.filter( rule => {
            const sel = rule.split( '{' )[0];
            let hit = false;
            classes.forEach( c => { if ( sel.indexOf( '.' + c ) !== -1 ) hit = true; } );
            return hit;
        } );
        return kept.join( '\n' ).trim();
    }

    /**
     * Extract the selected element for "save as global": posts the clean
     * outer HTML, the relevant CSS and the element's UID back to the parent.
     */
    function extractSelectedSection() {
        const el = selectedElement;
        if ( ! el || el === document.body ) {
            window.parent.postMessage({ type: 'ai-editor-extract-result', ok: false, message: 'Select an element on the page first.' }, window.location.origin );
            return;
        }
        // If the selection is a linked global (or inside one), extract its
        // live inner content - never the placeholder wrapper itself, which
        // would nest a global inside itself on save.
        const host = el.closest ? el.closest( '[data-ais-global]' ) : null;
        let clean, css;
        if ( host ) {
            const wrap = document.createElement( 'div' );
            wrap.innerHTML = host.innerHTML;
            css = extractElementCss( host );
            const first = ( wrap.children.length === 1 ) ? wrap.firstElementChild : wrap;
            clean = cleanOneElement( first );
            markComponentFields( clean );
        } else {
            clean = cleanOneElement( el );
            markComponentFields( clean );
            css = extractElementCss( el );
        }
        const uid = el.getAttribute( 'data-ais-uid' ) || stampUid( el );
        window.parent.postMessage({
            type: 'ai-editor-extract-result',
            ok: true,
            uid: uid,
            globalId: host ? parseInt( host.getAttribute( 'data-ais-global' ), 10 ) || 0 : 0,
            variant: host ? host.getAttribute( 'data-ais-variant' ) || '' : '',
            html: clean.outerHTML,
            css: css
        }, window.location.origin );
    }

    /**
     * Replace the extracted element with a linked global placeholder.
     */
    function replaceWithGlobal( data ) {
        const uid = data.uid;
        let el = uid ? document.querySelector( '[data-ais-uid="' + uid + '"]' ) : null;
        if ( ! el ) {
            insertResult( false, 'The original element is gone; the global was saved but not linked.' );
            return;
        }
        // If the extracted element sat inside a global placeholder, replace
        // the whole placeholder - never nest a global inside itself.
        const gHost = el.closest ? el.closest( '[data-ais-global]' ) : null;
        if ( gHost ) el = gHost;
        pushHistory();
        const ph = document.createElement( 'div' );
        ph.setAttribute( 'data-ais-global', String( data.globalId ) );
        ph.setAttribute( 'data-ais-global-title', data.globalTitle || '' );
        if ( data.variant ) ph.setAttribute( 'data-ais-variant', data.variant );
        // Show exactly what was stored (wrapper and field keys included).
        ph.innerHTML = data.html || el.innerHTML;
        el.replaceWith( ph );
        adoptNewMarkup( ph );
        rememberComponentDefaults( ph );
        selectElement( ph );
        updateNavigator();
        insertResult( true, 'Linked. This section now updates everywhere the global is used.' );
    }

    /**
     * Detach: a linked placeholder becomes a normal local copy. Its CSS is
     * already in #ais-page-css (inserted with the global), so the copy keeps
     * its design.
     */
    function detachGlobal() {
        const el = selectedElement;
        const host = el && el.closest ? el.closest( '[data-ais-global]' ) : null;
        if ( ! host ) {
            insertResult( false, 'Select a global section first.' );
            return;
        }
        pushHistory();
        host.removeAttribute( 'data-ais-global' );
        host.removeAttribute( 'data-ais-global-title' );
        host.removeAttribute( 'data-sm-props' );
        host.removeAttribute( 'data-sm-defaults' );
        stampUid( host );
        selectElement( host );
        updateNavigator();
        insertResult( true, 'Detached. This copy is now independent of the global section.' );
    }

    /**
     * The whole page body as clean HTML, with editor scaffolding removed.
     */
    function getCleanPageHtml() {
        const clone = document.body.cloneNode(true);
        clone.querySelectorAll('.ai-editor-ui').forEach(el => el.remove());
        clone.querySelectorAll('*').forEach(node => {
            node.classList.remove('ai-editor-selected', 'ai-editor-hovered', 'ai-editor-link-disabled', 'ai-editor-locked', 'ai-editor-dragging', 'ais-drop-target-inside');
            if ( node.getAttribute('class') === '' ) node.removeAttribute('class');
            node.removeAttribute('contenteditable');
            node.removeAttribute('draggable');
            node.removeAttribute('data-ai-editor-temp-id');
            // v6.7.0: insertion UIDs are session bookkeeping, not content.
            node.removeAttribute('data-ais-uid');
        });
        emptyLoops(clone);
        collapseComponents(clone);
        return formatHtml(clone.innerHTML);
    }

    /**
     * Replaces the entire page body - the "rebuild this page from AI code"
     * path. Undoable in one step like any other edit.
     */
    // v6.5.1: the <head> of a pasted full document. Kept across the session
    // and sent with the save so "Save Page" stops silently dropping it.
    let pendingPageHead = '';

    /**
     * Merge a pasted <head> into the live iframe head (so its styles apply
     * to the preview) and keep the raw markup for the save payload.
     * The #ais-page-css block is managed by id - replaced, never doubled.
     * Anything else is appended unless an identical tag already exists.
     * Copies of the editor's own scripts are never kept.
     */
    function mergePastedHead( headHtml ) {
        const raw = ( headHtml || '' ).trim();
        if ( ! raw ) return;

        const tpl = document.createElement('template');
        tpl.innerHTML = raw;
        tpl.content.querySelectorAll('script[src*="editor-iframe"], script[src*="editor-elements-registry"], link[href*="editor-iframe"]').forEach(el => el.remove());

        const incomingPageCss = tpl.content.querySelector('style#ais-page-css');
        if (incomingPageCss) {
            const cssText = incomingPageCss.textContent || '';
            incomingPageCss.remove();
            const existing = document.head.querySelector('style#ais-page-css');
            if (existing) {
                existing.textContent = cssText;
            } else {
                const style = document.createElement('style');
                style.id = 'ais-page-css';
                style.textContent = cssText;
                document.head.appendChild(style);
            }
        }

        Array.from(tpl.content.children).forEach(node => {
            if (node.nodeType !== 1) return;
            const tag = node.tagName.toLowerCase();
            if (tag === 'title' || tag === 'base') {
                const existing = document.head.querySelector(tag);
                if (existing) existing.remove();
            }
            const sig = node.outerHTML.replace(/\s+/g, ' ').trim();
            const already = Array.from(document.head.children).some(
                el => el.outerHTML.replace(/\s+/g, ' ').trim() === sig
            );
            if (!already) {
                document.head.appendChild(document.importNode(node, true));
            }
        });

        pendingPageHead = raw;
    }

    function replacePageFromCode( html ) {
        if ( typeof html !== 'string' || html.trim() === '' ) {
            pageCodeResult(false, 'The page code box is empty.');
            return;
        }

        // v6.5.1: pull a pasted <head> out before anything else. The old code
        // fed the whole document through a <template>, which left the head
        // markup inside the live <body> and lost it on save.
        // The history snapshot is taken before the head merge, so undoing a
        // paste restores the previous head CSS as well as the body.
        pushHistory();

        let working = html;
        const headMatch = /<head[^>]*>([\s\S]*?)<\/head\s*>/i.exec(working);
        if (headMatch) {
            mergePastedHead(headMatch[1]);
            working = working.replace(headMatch[0], '');
        }
        const bodyMatch = /<body[^>]*>([\s\S]*?)<\/body\s*>/i.exec(working);
        if (bodyMatch) {
            working = bodyMatch[1];
        }

        const tpl = document.createElement('template');
        tpl.innerHTML = working.trim();
        let newNodes = Array.prototype.slice.call(tpl.content.children);
        // Unwrap a leftover <html> wrapper so it is not nested in <body>.
        if (newNodes.length === 1 && newNodes[0].tagName === 'HTML') {
            newNodes = Array.prototype.slice.call(newNodes[0].children);
        }
        if ( newNodes.length === 0 ) {
            pageCodeResult(false, 'That code does not contain any HTML elements.');
            return;
        }

        // Keep the editor's own overlays, swap everything else.
        const menu = floatingMenu;
        const toolbar = textToolbar;
        selectedElement = null;

        document.body.innerHTML = '';
        newNodes.forEach(node => {
            document.body.appendChild(node);
        });

        if ( menu ) { document.body.appendChild(menu); menu.style.display = 'none'; }
        if ( toolbar ) { document.body.appendChild(toolbar); toolbar.style.display = 'none'; }
        dropIndicatorEl = null;

        hydrateStableIds();
        document.querySelectorAll('a').forEach(link => {
            link.classList.add('ai-editor-link-disabled');
            link.addEventListener('click', blockLinkNavigation);
        });

        window.parent.postMessage({ type: 'ai-editor-deselected' }, window.location.origin);
        updateNavigator();

        pageCodeResult(true, 'Page rebuilt from code.');
    }

    function pageCodeResult( ok, message ) {
        window.parent.postMessage({ type: 'ai-editor-page-code-result', ok: ok, message: message }, window.location.origin);
    }

    // ------------------------------------------------------------------
    // v15.5.0: Section content
    //
    // One panel for everything a section holds: its pictures and its
    // repeated items (cards, slides, tabs, reviews, plans...). Working from
    // the section instead of from the clicked element is what makes covered
    // pictures (slider and video covers, backdrops) and picture-less places
    // (initials, text logos, icons) reachable without knowing the markup.
    // ------------------------------------------------------------------
    const AIS_SLOTS = [
        { kind: 'face', label: 'Photo', sel: '.ais-s-testimonials__avatar,.ais-s-reviews-wall__avatar,.ais-av__f:not(.ais-av__f--more),.ais-s-hero-split__avatars>span' },
        { kind: 'logo', label: 'Logo', sel: '.ais-s-logos__logo,.ais-s-client-grid__cell,.ais-s-nav__brand,.ais-s-ndark__brand,.ais-pn__brand,.ais-s-ffoot__logo,.ais-s-mfoot__logo,.ais-s-cfoot__logo' },
        { kind: 'icon', label: 'Icon', sel: '.ais-s-features__icon,.ais-fxs__ic,.ais-fxf__ic,.ais-s-bento__icon,.ais-s-awards-strip__medal,.ais-s-guarantee__shield' },
        { kind: 'fill', label: 'Picture area', sel: '.ais-s-hero-app__screen,.ais-s-download__cover,.ais-s-visit__map,.ais-s-wire__media' }
    ];

    // Repeated parts per section: item selector, the word for one item, and
    // options. pair = matching tab buttons, num = running number, alt = class
    // on every second item, mod = numbered size class, own = state classes a
    // copy must not carry, min = fewest items, pic = where a picture goes.
    const AIS_ITEMS = {
        'nav-simple': ['.ais-s-nav__menu>a:not([class*="cta"])', 'Menu link', { pic: 0 }],
        'nav-dark': ['.ais-s-ndark__menu>a:not([class*="cta"])', 'Menu link', { pic: 0 }],
        'nav-floating': ['.ais-pn__menu>a:not([class*="cta"])', 'Menu link', { pic: 0 }],
        'location': ['.ais-s-visit__hours>li', 'Opening time', { pic: 0 }],
        'cards-image': ['.ais-s-icards__card', 'Card'],
        'picture-points': ['.ais-pp__p', 'Point', { pic: 0 }],
        'video-list': ['.ais-vl__v', 'Video'],
        'blog-rows': ['.ais-br article', 'Post'],
        'hero-scene': ['.ais-s-hscene__step', 'Step', { num: '.ais-s-hscene__no', pic: 0, own: ['is-on'], first: 1 }],
        'hero-full': ['.ais-s-hfull__facts>div', 'Fact', { pic: 0 }],
        'scroll-story': ['.ais-s-story__step', 'Step', { num: '.ais-s-story__no', own: ['is-on'] }],
        'hscroll-gallery': ['.ais-s-hgal__card', 'Picture', { num: 'figcaption b' }],
        'marquee': ['[data-ais-marquee]>span', 'Word', { sep: 1, pic: 0 }],
        'counters': ['.ais-s-count__item', 'Number', { pic: 0 }],
        'reveal-rows': ['.ais-s-rows__row', 'Row', { alt: 'is-flip', num: '.ais-s-rows__copy>span' }],
        'hero-slider': ['.ais-s-hsl__slide', 'Slide', { num: '.ais-s-hsl__no', own: ['is-on'], h1: 1 }],
        'cards-slider': ['.ais-s-csl__card', 'Card'],
        'testimonial-carousel': ['.ais-s-tcar__slide', 'Review', { own: ['is-on'] }],
        'tabs-showcase': ['.ais-s-tabs__panel', 'Tab', { pair: '[data-ais-tab]' }],
        'gallery-lightbox': ['.ais-s-glb__item', 'Picture', { mod: 'ais-s-glb__item--' }],
        'spotlight-cards': ['.ais-fxs__card', 'Card'],
        'tilt-cards': ['.ais-fxt__card', 'Card'],
        'flip-cards': ['.ais-fxf__card', 'Card', { pic: 0 }],
        'accordion-slider': ['.ais-fxacc__p', 'Panel', { own: ['is-on'] }],
        'card-stack': ['.ais-fxk__c', 'Card', { num: ':scope>span' }],
        'orbit': ['.ais-fxo__ring>li', 'Word', { pic: 0, angle: 1 }],
        'focus-cards': ['.ais-fxg__c', 'Card'],
        'moving-cards': ['.ais-fxm__c', 'Review', { pic: 'figcaption', face: 1 }],
        'pricing-toggle': ['.ais-fxp__card', 'Plan', { own: ['is-hot'], drop: '.ais-fxp__badge', pic: 0 }],
        'beam-timeline': ['.ais-bt__i', 'Step', { num: '.ais-bt__n' }],
        'filter-grid': ['.ais-fg__card', 'Card', { count: '[data-ais-fcount]' }],
        'coverflow': ['.ais-cf__i', 'Picture'],
        'quote-wizard': ['.ais-wz__pts>li', 'Point', { pic: 0 }],
        'drift-columns': ['.ais-dc__col>figure', 'Picture'],
        'masonry': ['.ais-ms__i', 'Picture'],
        'avatar-trust': ['.ais-av__f:not(.ais-av__f--more)', 'Photo', { pic: 0 }],
        'progress-rings': ['.ais-pr__i,.ais-rg__i', 'Ring', { pic: 0 }],
        'testimonial-stack': ['.ais-st__c', 'Review', { pic: '.ais-st__a', face: 1 }],
        'toc-spy': ['.ais-toc__body>section', 'Chapter', { toc: '.ais-toc__nav li', pic: 'end' }],
        'price-estimator': ['.ais-es__row', 'Slider', { pic: 0 }],
        'tag-cloud': ['.ais-tg__cloud>a', 'Service', { pic: 0 }],
        'tabs-slide': ['.ais-tb__p', 'Tab', { pair: '.ais-tb__list>button', pic: 'end' }],
        'announcement-rotate': ['[data-ais-rotate]>p,.ais-an>p', 'Message', { pic: 0 }],
        'hero-split': ['.ais-s-hero-split__avatars>span', 'Photo', { pic: 0 }],
        'logos': ['.ais-s-logos__logo', 'Logo', { pic: 0 }],
        'features': ['.ais-s-features__card', 'Card'],
        'services': ['.ais-s-services__row', 'Service', { num: '.ais-s-services__num', pic: '.ais-s-services__body', face: 2 }],
        'split-about': ['.ais-s-about__checks>li', 'Point', { pic: 0 }],
        'stats': ['.ais-s-stats__item', 'Number', { pic: 0 }],
        'process': ['.ais-s-process__step', 'Step', { num: '.ais-s-process__num', pic: 'end' }],
        'testimonials': ['.ais-s-testimonials__card', 'Review', { own: ['ais-s-testimonials__card--dark'], pic: 0 }],
        'team': ['.ais-s-team__card', 'Person'],
        'pricing': ['.ais-s-pricing__card', 'Plan', { own: ['ais-s-pricing__card--hot'], drop: '.ais-s-pricing__badge', pic: 0 }],
        'faq': ['.ais-s-faq__item', 'Question', { pic: '.ais-s-faq__answer' }],
        'contact': ['.ais-s-contact__info', 'Contact detail', { pic: 0 }],
        'hero-app': ['.ais-s-hero-app__row', 'Line', { pic: 0 }],
        'reviews-wall': ['.ais-s-reviews-wall__card', 'Review', { pic: 0 }],
        'client-grid': ['.ais-s-client-grid__cell', 'Logo', { pic: 0 }],
        'awards-strip': ['.ais-s-awards-strip__item', 'Award', { pic: 0 }],
        'bento-features': ['.ais-s-bento__card', 'Card', { own: ['ais-s-bento__card--wide', 'ais-s-bento__card--tall'], pic: 'end' }],
        'gallery': ['.ais-s-gallery__item', 'Picture'],
        'tabs': ['.ais-s-ptabs__panel', 'Tab', { pair: '.ais-s-ptabs__labels>label', radio: '.ais-s-ptabs__wrap>input', max: 8, pic: 'end' }],
        'timeline': ['.ais-s-timeline__item', 'Step', { pic: '.ais-s-timeline__card' }],
        'split-reverse': ['.ais-s-split-rev__list>li', 'Point', { pic: 0 }],
        'checklist': ['.ais-s-checklist__grid>li', 'Point', { pic: 0 }],
        'pricing-compare': ['.ais-s-pcompare__table tbody>tr', 'Line', { pic: 0 }],
        'booking': ['.ais-s-booking__slot', 'Time', { own: ['ais-s-booking__slot--sel'], pic: 0 }],
        'footer-simple': ['.ais-s-ffoot__nav>a', 'Link', { pic: 0 }],
        'footer-mega': ['.ais-s-mfoot__col', 'Column', { pic: 0 }],
        'footer-cta': ['.ais-s-cfoot__nav>a', 'Link', { pic: 0 }],
        'blog-grid': ['.ais-s-blog__card', 'Post'],
        'blog-featured': ['.ais-s-bfeat__side>article', 'Post'],
        'wire-features': ['.ais-s-wire__card', 'Box', { pic: 0 }]
    };

    // Sections where a loose picture has no sensible place.
    // Sections registered by WooCommerce, other plugins and themes.
    const addedKit = window.smwpKit || {};
    Object.keys(addedKit.items || {}).forEach(id => { if (!AIS_ITEMS[id]) AIS_ITEMS[id] = addedKit.items[id]; });
    (addedKit.slots || []).forEach(s => AIS_SLOTS.push(s));
    const AIS_NO_PICTURE = /^(nav-|footer-|divider-|announcement|floating-|cookie|calm|marquee|tag-cloud|toc-spy|style-kit|hero-scene|hero-slider|hero-full|clip-reveal|before-after|container-scroll|video-|logos|client-grid|avatar-trust)/;

    function isSvgEl(el) {
        return !!el && String(el.tagName).toLowerCase() === 'svg';
    }

    /** An svg that acts as an icon, not a divider shape, chart ring or large drawing. */
    function isIconSvg(el) {
        if (!isSvgEl(el)) return false;
        if (el.closest('.ais-dv,[data-ais-ring],.ais-shape-divider,.ais-cb__ring')) return false;
        const r = el.getBoundingClientRect();
        return r.width <= 160 && r.height <= 160;
    }

    function sectionRootOf(el) {
        if (!el || !el.closest || isPageNode(el)) return null;
        return el.closest('[data-ais-section]') || el.closest('section,header,footer');
    }

    function itemRule(root) {
        const rule = root && AIS_ITEMS[root.getAttribute('data-ais-section') || ''];
        return rule ? { sel: rule[0], word: rule[1], o: rule[2] || {} } : null;
    }

    function sectionItems(root, rule) {
        if (!rule) return [];
        return Array.from(root.querySelectorAll(rule.sel)).filter(el => el.closest('[data-ais-section]') === root);
    }

    function shortText(el) {
        if (!el) return '';
        const h = el.querySelector('h1,h2,h3,h4,strong,b,summary,figcaption,blockquote');
        const own = h && h.textContent.trim().length > 2 ? h : el;
        return truncateLabel(own.textContent.replace(/\s+/g, ' ').trim(), 34);
    }

    function pictureRow(el, kind, label) {
        const img = el.tagName === 'IMG' ? el : el.querySelector(':scope > img[data-ais-slot]');
        const src = img ? (img.getAttribute('src') || '') : '';
        return {
            id: ensureAisId(el), kind: kind, label: label,
            src: src, alt: img ? (img.getAttribute('alt') || '') : '',
            sample: !!img && /^data:image\/svg/i.test(src),
            filled: !!img
        };
    }

    function describeSection(el) {
        const root = sectionRootOf(el);
        if (!root) return null;
        const id = root.getAttribute('data-ais-section') || '';
        const rule = itemRule(root);
        const items = sectionItems(root, rule);
        const pictures = [];
        const used = new Set();
        AIS_SLOTS.forEach(slot => {
            root.querySelectorAll(slot.sel).forEach(node => {
                const img = node.querySelector(':scope > img[data-ais-slot]');
                if (img) used.add(img);
                pictures.push(pictureRow(node, slot.kind, slot.label + ' – ' + (img ? (img.alt || 'picture') : (node.textContent.trim().slice(0, 18) || shortText(node.parentElement) || 'empty'))));
            });
        });
        Array.from(root.querySelectorAll('img')).forEach(img => {
            if (img.closest('[data-smx="shop"],.smx-loop')) return; // Product pictures live in the product.
            if (used.has(img) || img.closest('.ai-editor-ui')) return;
            const at = items.findIndex(it => it.contains(img));
            pictures.push(pictureRow(img, img.hasAttribute('data-ais-added') ? 'added' : 'img',
                (at > -1 ? rule.word + ' ' + (at + 1) : 'Picture') + (img.alt ? ' – ' + truncateLabel(img.alt, 22) : '')));
        });
        const total = pictures.length;
        // In a gallery or card list, a new picture is a new item.
        const gallery = items.some(it => it.querySelector('img:not([data-ais-slot]):not([data-ais-added])'));
        const component = componentHost(root);
        return {
            id: ensureAisId(root), section: id, shared: !!component, current: selectedElement ? selectedElement.getAttribute('data-ais-id') : '',
            currentItem: items.findIndex(it => selectedElement && it.contains(selectedElement)),
            total: total, pictures: pictures.slice(0, 80),
            canAdd: !component && !!id && !AIS_NO_PICTURE.test(id) && !gallery,
            items: items.length && !component ? {
                word: rule.word, count: items.length,
                gallery: gallery,
                max: rule.o.max || 60,
                rows: items.map(it => {
                    const img = it.querySelector('img');
                    const kin = items.filter(x => x.parentNode === it.parentNode);
                    return {
                        id: ensureAisId(it), text: shortText(it) || (img && img.alt) || rule.word,
                        src: img ? img.getAttribute('src') || '' : '',
                        g: Array.from(new Set(items.map(x => x.parentNode))).indexOf(it.parentNode), at: kin.indexOf(it),
                        up: kin.indexOf(it) > 0, down: kin.indexOf(it) < kin.length - 1,
                        addPic: rule.o.pic !== 0 && !img
                    };
                })
            } : null
        };
    }

    let sectionContentTimer = null;
    function sendSectionContent() {
        clearTimeout(sectionContentTimer);
        sectionContentTimer = setTimeout(() => {
            const content = selectedElement ? describeSection(selectedElement) : null;
            const kit = window.smKit || {};
            if (content && kit.describe && !content.shared) Object.assign(content, kit.describe(sectionRootOf(selectedElement)));
            window.parent.postMessage({ type: 'ai-editor-section-content', content: content }, window.location.origin);
            sendChangedStyles();
            if (kit.onRefresh) kit.onRefresh(selectedElement);
            if (kit.onSelect) kit.onSelect(selectedElement);
        }, 30);
    }

    /** v15.7.0: which settings of the selected element differ from its design. */
    let changedTimer = null;
    function sendChangedStyles(later) {
        clearTimeout(changedTimer);
        changedTimer = setTimeout(() => {
            if (window.smKit && window.smKit.changedStyles) window.parent.postMessage({ type: 'ai-editor-changed-styles', styles: window.smKit.changedStyles(selectedElement) }, window.location.origin);
        }, later ? 250 : 0);
    }

    function managedProps(aisId, device, state) { return getManagedStylesForDevice(aisId, device, state); }

    // v15.7.0: what assets/js/editor-iframe-section.js builds on.
    window.smKit = {
        slots: AIS_SLOTS, noPicture: AIS_NO_PICTURE,
        selected: () => selectedElement, select: el => selectElement(el), refresh: sendSectionContent,
        device: () => currentEditDevice, preview: () => previewMode, locked: isLockedOrInsideLocked,
        history: () => pushHistory(), historyBurst: () => pushHistoryDebounced(), say: (ok, text) => insertResult(ok, text),
        run: data => handleSectionContent(data),
        managed: managedProps, setManaged: setManagedStyle,
        dropManaged: (el, re) => ['desktop', 'tablet', 'mobile'].forEach(d => Object.keys(managedProps(ensureAisId(el), d, '')).filter(p => re.test(p)).forEach(p => setManagedStyle(ensureAisId(el), d, p, '', ''))),
        finishDrag: () => finishDrag(), clearDrop: () => clearDropVisuals(),
        itemRule: itemRule, sectionItems: sectionItems, sectionRootOf: sectionRootOf, componentHost: componentHost, slotKind: slotKind, isIconSvg: isIconSvg,
        copyItem: copyItem, removeItem: removeItem, moveItem: moveItem, settleItems: settleItems, partnersOf: partnersOf,
        fillSlot: fillSlot, addPicture: addPicture, stripEditor: stripEditor, freshIds: freshIds,
        ensureAisId: ensureAisId, adoptNewMarkup: adoptNewMarkup, appendSectionCss: appendSectionCss,
        byId: findByAisId, defaults: rememberComponentDefaults, storeProps: storeComponentProps, setPicture: setPicture
    };

    /** Ids inside a copy or a second insert must be new, and everything that points at them follows. */
    function freshIds(root) {
        const all = [root].concat(Array.from(root.querySelectorAll('*')));
        const map = {};
        all.forEach(n => {
            const id = n.getAttribute('id');
            if (!id) return;
            const taken = document.getElementById(id);
            if (!taken || taken === n) return;
            let k = 2;
            const base = id.replace(/-n\d+$/, '');
            while (document.getElementById(base + '-n' + k) || Object.values(map).indexOf(base + '-n' + k) !== -1) k++;
            map[id] = base + '-n' + k;
        });
        if (!Object.keys(map).length) return root;
        all.forEach(n => {
            ['id', 'for', 'aria-controls', 'aria-labelledby', 'aria-describedby'].forEach(a => {
                const v = n.getAttribute(a);
                if (v) n.setAttribute(a, v.split(/\s+/).map(x => map[x] || x).join(' '));
            });
            ['href', 'xlink:href'].forEach(a => {
                const v = n.getAttribute(a);
                if (v && v[0] === '#' && map[v.slice(1)]) n.setAttribute(a, '#' + map[v.slice(1)]);
            });
            ['fill', 'stroke', 'filter', 'mask', 'clip-path'].forEach(a => {
                const m = /^url\(#([^)]+)\)$/.exec(n.getAttribute(a) || '');
                if (m && map[m[1]]) n.setAttribute(a, 'url(#' + map[m[1]] + ')');
            });
            // Radio groups that travel together stay together, apart from the original's.
            if (n.tagName === 'INPUT' && n.type === 'radio' && map[n.id] === undefined && n.id) return;
        });
        const radios = all.filter(n => n.tagName === 'INPUT' && n.type === 'radio' && n.id && !n.closest('form'));
        const suffix = Date.now().toString(36);
        radios.forEach(r => { r.name = r.name.replace(/--\w+$/, '') + '--' + suffix; });
        return root;
    }

    /** Put a media library picture on an <img>, with sizes for small screens. */
    function setPicture(img, pic, keepAlt) {
        const wide = Math.round(img.getBoundingClientRect().width) || 0;
        applyImageSource(img, pic.url, undefined);
        if (!keepAlt || pic.alt) img.setAttribute('alt', pic.alt || '');
        img.removeAttribute('data-ais-orig-src');
        if (pic.id) img.setAttribute('data-attachment-id', pic.id); else img.removeAttribute('data-attachment-id');
        img.className = img.className.replace(/\bwp-image-\d+\b/g, '').trim();
        if (!img.className) img.removeAttribute('class');
        if (pic.srcset) {
            img.setAttribute('srcset', pic.srcset);
            img.setAttribute('sizes', wide ? '(max-width: 767px) 100vw, ' + Math.max(wide, 40) + 'px' : '100vw');
        }
        // Stale width/height would stretch a picture of another shape.
        if (img.hasAttribute('width') && img.hasAttribute('height')) {
            if (pic.w && pic.h) { img.setAttribute('width', pic.w); img.setAttribute('height', pic.h); }
            else { img.removeAttribute('width'); img.removeAttribute('height'); }
        }
    }

    const SLOT_STYLE = {
        face: 'display:block;width:100%;height:100%;max-width:none;object-fit:cover;border-radius:inherit',
        icon: 'display:block;width:100%;height:100%;max-width:none;object-fit:cover;border-radius:inherit',
        fill: 'display:block;position:absolute;inset:0;width:100%;height:100%;max-width:none;object-fit:cover;border-radius:inherit',
        logo: 'display:block;width:auto;height:auto;max-height:44px;max-width:180px;object-fit:contain;margin:0 auto'
    };

    function slotKind(el) {
        const slot = AIS_SLOTS.find(s => el.matches(s.sel));
        return slot ? slot.kind : '';
    }

    function fillSlot(el, pic) {
        const kind = slotKind(el);
        let img = el.querySelector(':scope > img[data-ais-slot]');
        if (!img) {
            const box = document.createElement('div');
            box.innerHTML = normalizeFieldHtml(el.innerHTML);
            el.setAttribute('data-ais-was', box.innerHTML);
            if (el.hasAttribute('style')) el.setAttribute('data-ais-was-style', el.getAttribute('style'));
            const words = el.textContent.replace(/\s+/g, ' ').trim();
            const rect = el.getBoundingClientRect();
            const pos = window.getComputedStyle(el);
            el.innerHTML = '';
            img = document.createElement('img');
            img.setAttribute('data-ais-slot', kind);
            img.style.cssText = SLOT_STYLE[kind];
            img.loading = 'lazy';
            img.decoding = 'async';
            if (kind === 'logo') { img.alt = words; if (/__(brand|logo)$/.test(el.classList[0] || '') && el.tagName === 'A') img.style.margin = '0'; }
            else {
                el.style.padding = '0';
                el.style.overflow = 'hidden';
                if (kind === 'fill') {
                    if (pos.position === 'static') el.style.position = 'relative';
                    // Its height came from the content that was just replaced.
                    el.style.aspectRatio = Math.max(1, Math.round(rect.width)) + ' / ' + Math.max(1, Math.round(rect.height));
                    if (rect.width) el.style.width = '100%';
                    el.style.maxWidth = Math.round(rect.width) + 'px';
                    el.style.minHeight = '0';
                    el.style.marginInline = pos.marginLeft === pos.marginRight ? '' : el.style.marginInline;
                    if (el.getAttribute('role') === 'img') { el.setAttribute('data-ais-was-label', el.getAttribute('aria-label') || ''); el.removeAttribute('role'); el.removeAttribute('aria-label'); }
                }
            }
            el.appendChild(img);
        }
        setPicture(img, pic, true);
        if (kind === 'icon' && !pic.alt) img.alt = '';
        img.removeAttribute('width'); img.removeAttribute('height');
        ensureAisId(img);
        return img;
    }

    function emptySlot(el) {
        if (!el.hasAttribute('data-ais-was')) return;
        el.innerHTML = el.getAttribute('data-ais-was');
        el.removeAttribute('data-ais-was');
        if (el.hasAttribute('data-ais-was-style')) { el.setAttribute('style', el.getAttribute('data-ais-was-style')); el.removeAttribute('data-ais-was-style'); }
        else el.removeAttribute('style');
        if (el.hasAttribute('data-ais-was-label')) { el.setAttribute('role', 'img'); el.setAttribute('aria-label', el.getAttribute('data-ais-was-label')); el.removeAttribute('data-ais-was-label'); }
        adoptNewMarkup(el);
    }

    /** A picture where the section had none: on a card, or under its text. */
    function addPicture(host, pic, rule) {
        const img = document.createElement('img');
        img.loading = 'lazy';
        img.decoding = 'async';
        img.setAttribute('data-ais-added', '1');
        const o = rule ? rule.o : null;
        if (o && o.face) {
            const size = o.face === 2 ? 96 : 44;
            img.style.cssText = 'display:block;flex:none;width:' + size + 'px;height:' + (o.face === 2 ? 72 : size) + 'px;object-fit:cover;border-radius:' + (o.face === 2 ? '12px' : '50%') + ';margin:0 0 10px';
            (host.querySelector(o.pic) || host).prepend(img);
        } else if (o) {
            const spot = o.pic && o.pic !== 'end' ? host.querySelector(o.pic) || host : host;
            // In a stretched card the picture must keep its shape, not grow with the row.
            img.style.cssText = 'display:block;width:100%;height:auto;max-width:100%;aspect-ratio:16/10;object-fit:cover;border-radius:12px;flex:none;grid-column:1/-1;margin:' + (o.pic === 'end' ? '18px 0 0' : '0 0 18px');
            if (o.pic === 'end') spot.appendChild(img); else spot.prepend(img);
        } else {
            const heading = host.querySelector('h1,h2') || host.querySelector('p');
            // A heading block sits above the content; the picture belongs right after that block.
            const head = heading ? heading.closest('[class*="__head"]') : null;
            const block = heading ? heading.parentElement : (host.firstElementChild || host);
            img.style.cssText = 'display:block;width:100%;height:auto;max-width:960px;border-radius:18px;margin:32px auto;grid-column:1/-1';
            if (head && head !== host && host.contains(head)) head.after(img);
            else if (block !== host) block.appendChild(img);
            else host.appendChild(img);
        }
        setPicture(img, pic, false);
        adoptNewMarkup(img);
        return img;
    }

    function numberText(el, n) {
        const node = Array.from(el.childNodes).find(c => c.nodeType === 3 && /\d/.test(c.nodeValue));
        if (!node) return;
        node.nodeValue = node.nodeValue.replace(/\d+/, d => String(n).padStart(d.length, '0'));
    }

    /** Running numbers, left/right rhythm, tab wiring and counts after any change. */
    function settleItems(root, rule) {
        const items = sectionItems(root, rule);
        const o = rule.o;
        if (o.num) {
            const marks = [];
            items.forEach(it => { const m = it.querySelector(o.num); if (m && /\d/.test(m.textContent)) marks.push(m); });
            marks.forEach((m, i) => {
                numberText(m, i + 1);
                m.childNodes.forEach(c => { if (c.nodeType === 3) c.nodeValue = c.nodeValue.replace(/\/\s*\d+/, x => x.replace(/\d+/, d => String(marks.length).padStart(d.length, '0'))); });
            });
        }
        if (o.alt) items.forEach((it, i) => it.classList.toggle(o.alt, i % 2 === 1));
        if (o.mod) items.forEach((it, i) => {
            Array.from(it.classList).forEach(c => { if (c.indexOf(o.mod) === 0) it.classList.remove(c); });
            it.classList.add(o.mod + (i % 8 + 1));
        });
        if (o.angle) {
            root.querySelectorAll('.ais-fxo__ring').forEach((ring, r) => {
                const li = Array.from(ring.children);
                li.forEach((x, i) => x.style.setProperty('--a', Math.round(i * 360 / li.length + (r ? 45 : 0)) + 'deg'));
            });
        }
        if (o.count) {
            const c = root.querySelector(o.count);
            if (c) c.textContent = 'Showing ' + items.length + ' of ' + items.length;
        }
        if (o.own && o.own.indexOf('is-on') !== -1 && root.querySelector(rule.sel.split(',')[0] + '.is-on') === null && root.getAttribute('data-ais-section') === 'accordion-slider' && items[0]) items[0].classList.add('is-on');
        if (o.radio) {
            const radios = root.querySelectorAll(o.radio);
            if (radios.length && !Array.from(radios).some(r => r.checked)) { radios[0].checked = true; radios[0].setAttribute('checked', ''); }
        }
        if (o.toc) {
            const links = root.querySelectorAll(o.toc + ' a');
            items.forEach((it, i) => { const h = it.querySelector('h2,h3'); if (links[i]) { links[i].setAttribute('href', '#' + it.id); if (h) links[i].textContent = h.textContent; } });
        }
    }

    function stripEditor(clone) {
        [clone].concat(Array.from(clone.querySelectorAll('*'))).forEach(n => {
            n.removeAttribute('data-ais-id');
            n.classList.remove('ai-editor-selected', 'ai-editor-hovered');
        });
        return clone;
    }

    function partnersOf(root, rule, index) {
        const o = rule.o;
        return [o.pair, o.radio, o.toc].filter(Boolean).map(sel => root.querySelectorAll(sel)[index]).filter(Boolean);
    }

    function copyItem(root, rule, source) {
        const items = sectionItems(root, rule);
        const index = items.indexOf(source);
        if (rule.o.max && items.length >= rule.o.max) { insertResult(false, 'This section holds up to ' + rule.o.max + ' items.'); return null; }
        const partners = partnersOf(root, rule, index);
        const holder = document.createElement('div');
        const clones = [source].concat(partners).map(n => { const c = stripEditor(n.cloneNode(true)); holder.appendChild(c); return c; });
        // Ids are renewed as one group, so a tab keeps pointing at its own panel.
        freshIds(holder);
        if (rule.o.radio) {
            const original = root.querySelector(rule.o.radio);
            holder.querySelectorAll('input[type=radio]').forEach(r => { r.removeAttribute('checked'); r.checked = false; if (original) r.name = original.name; });
        }
        const clone = clones[0];
        (rule.o.own || []).forEach(c => clone.classList.remove(c));
        if (rule.o.drop) clone.querySelectorAll(rule.o.drop).forEach(n => n.remove());
        if (clone.querySelector('h1') && clone.tagName !== 'H1') {
            clone.querySelectorAll('h1').forEach(h => { const h2 = document.createElement('h2'); Array.from(h.attributes).forEach(a => h2.setAttribute(a.name, a.value)); h2.innerHTML = h.innerHTML; h.replaceWith(h2); });
        }
        [source].concat(partners).forEach((n, i) => n.after(clones[i]));
        if (rule.o.sep) {
            const sep = source.previousElementSibling && source.previousElementSibling.tagName === 'I' ? source.previousElementSibling : root.querySelector(rule.sel.split('>')[0] + '>i');
            if (sep) source.after(stripEditor(sep.cloneNode(true)));
        }
        clones.forEach(c => adoptNewMarkup(c));
        return clone;
    }

    function removeItem(root, rule, el) {
        const items = sectionItems(root, rule);
        if (items.length < 2) { insertResult(false, 'The last one cannot be removed. Delete the whole section instead.'); return false; }
        partnersOf(root, rule, items.indexOf(el)).forEach(n => n.remove());
        if (rule.o.sep) { const s = el.nextElementSibling || el.previousElementSibling; if (s && s.tagName === 'I') s.remove(); }
        el.remove();
        return true;
    }

    function moveItem(root, rule, el, dir) {
        const items = sectionItems(root, rule);
        const kin = items.filter(x => x.parentNode === el.parentNode);
        const other = kin[kin.indexOf(el) + (dir === 'up' ? -1 : 1)];
        if (!other) return false;
        const swap = (a, b) => { const mark = document.createComment(''); a.replaceWith(mark); b.replaceWith(a); mark.replaceWith(b); };
        const mine = partnersOf(root, rule, items.indexOf(el));
        const theirs = partnersOf(root, rule, items.indexOf(other));
        swap(el, other);
        mine.forEach((n, i) => { if (theirs[i]) swap(n, theirs[i]); });
        return true;
    }

    function handleSectionContent(data) {
        const root = findByAisId(data.root);
        if (!root || isLockedOrInsideLocked(root)) { if (root) insertResult(false, 'This section is locked. Unlock it in Layers first.'); return; }
        const el = data.id ? findByAisId(data.id) : null;
        if (data.id && (!el || !root.contains(el))) return;
        const rule = itemRule(root);
        const shared = !!componentHost(root);
        const pics = (data.pics || []).filter(p => p && p.url);
        let show = null;

        if (data.op === 'select') {
            if (!el) return;
            revealItem(root, rule, el);
            el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
            selectElement(el);
            return;
        }
        if (shared && !(el && el.tagName === 'IMG' && (data.op === 'picture' || data.op === 'alt'))) {
            insertResult(false, 'This is a shared section. Detach it first to change its layout on this page only.');
            return;
        }
        const kit = window.smKit;
        if (kit.ops && kit.ops[data.op]) {
            const next = kit.ops[data.op](root, data, el);
            if (next && next !== root) { if (data.op !== 'design') revealItem(root, rule, next); selectElement(next); next.scrollIntoView({ behavior: 'smooth', block: data.op === 'design' ? 'start' : 'nearest', inline: 'nearest' }); updateNavigator(); }
            else sendSectionContent();
            positionFloatingMenu();
            return;
        }
        if (data.op === 'alt') pushHistoryDebounced(); else pushHistory();

        if (data.op === 'picture' && el && pics[0]) {
            if (el.tagName === 'IMG') { setPicture(el, pics[0], false); show = el; }
            else show = fillSlot(el, pics[0]);
        } else if (data.op === 'picture-remove' && el) {
            if (el.tagName !== 'IMG') { emptySlot(el); show = el; }
            else if (el.hasAttribute('data-ais-added')) { el.remove(); show = root; }
            else { blankPicture(el); show = el; }
            window.parent.postMessage({ type: 'ai-editor-removed', what: 'Picture' }, window.location.origin);
        } else if (data.op === 'alt' && el) {
            const img = el.tagName === 'IMG' ? el : el.querySelector(':scope > img[data-ais-slot]');
            if (img) img.setAttribute('alt', data.alt || '');
            return;
        } else if (data.op === 'picture-add' && pics[0]) {
            show = addPicture(root, pics[0], null);
        } else if (data.op === 'item-picture' && el && pics[0]) {
            show = addPicture(el, pics[0], rule);
        } else if (rule && data.op === 'item-add') {
            const last = sectionItems(root, rule).pop();
            show = last && copyItem(root, rule, last);
        } else if (rule && data.op === 'items-from-pictures') {
            pics.forEach(p => {
                const last = sectionItems(root, rule).pop();
                const copy = last && copyItem(root, rule, last);
                const img = copy && copy.querySelector('img');
                if (img) { setPicture(img, p, false); show = copy; }
            });
        } else if (rule && data.op === 'item-copy' && el) {
            show = copyItem(root, rule, el);
        } else if (rule && data.op === 'item-remove' && el) {
            if (removeItem(root, rule, el)) { show = root; window.parent.postMessage({ type: 'ai-editor-removed', what: rule.word }, window.location.origin); }
        } else if (rule && data.op === 'item-move' && el) {
            if (moveItem(root, rule, el, data.dir)) show = el;
        }
        if (rule) settleItems(root, rule);
        if (kit.afterChange) kit.afterChange(root);
        if (show) {
            if (show !== root) { revealItem(root, rule, show); show.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' }); }
            selectElement(show);
        } else sendSectionContent();
        updateNavigator();
    }

    /** Bring a hidden tab panel or slide into view on the canvas, so the change can be seen. */
    function revealItem(root, rule, el) {
        if (!rule) return;
        const items = sectionItems(root, rule);
        const index = items.findIndex(it => it === el || it.contains(el));
        if (index < 0) return;
        if (rule.o.radio) { const r = root.querySelectorAll(rule.o.radio)[index]; if (r) r.checked = true; }
        else if (root.getAttribute('data-ais-section') === 'accordion-slider') items.forEach((it, i) => it.classList.toggle('is-on', i === index));
    }

    /** Takes the picture away but keeps the box, so the layout does not collapse. */
    function blankPicture(img) {
        const w = img.naturalWidth || img.width || 640, h = img.naturalHeight || img.height || 440;
        const ph = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="' + w + '" height="' + h + '"><rect width="100%" height="100%" fill="#e5eaf2"/><text x="50%" y="50%" text-anchor="middle" dominant-baseline="middle" font-family="Arial,sans-serif" font-size="22" fill="#64748b">Add an image</text></svg>');
        applyImageSource(img, ph, undefined);
        ['data-ais-phone', 'data-ais-phone-set', 'data-ais-phone-id'].forEach(a => img.removeAttribute(a));
        img.removeAttribute('data-attachment-id');
        img.setAttribute('alt', '');
    }

    /** The picture under the pointer, even when an overlay or caption covers it. */
    function pictureUnder(e) {
        if (!document.elementsFromPoint) return null;
        const root = sectionRootOf(e.target);
        if (!root) return null;
        return document.elementsFromPoint(e.clientX, e.clientY).find(n => n.tagName === 'IMG' && root.contains(n)) || null;
    }

    /** Decoration only: shades, glows and covers with nothing of their own to edit. */
    function isCover(el) {
        return !!el && !isSvgEl(el) && el.children.length === 0 && !(el.textContent || '').trim()
            && !/^(IMG|VIDEO|IFRAME|INPUT|TEXTAREA|SELECT|BUTTON|CANVAS|HR)$/.test(el.tagName);
    }

    // ------------------------------------------------------------------
    // Image collections (sliders, carousels, galleries)
    //
    // Slider markup differs wildly between AI-generated sites (Swiper,
    // Glide, hand-rolled divs), so this deliberately does NOT try to
    // recognise any library. It finds the repeating structure that holds
    // the images, and adds new slides by CLONING an existing one - which
    // preserves whatever classes and wrappers the library needs, whatever
    // that library happens to be.
    // ------------------------------------------------------------------
    function findImageCollection( root ) {
        if ( ! root ) return null;

        const images = Array.prototype.slice.call( root.querySelectorAll('img') );
        if ( images.length < 2 ) return null;

        // Deepest element that contains every image.
        let container = images[0].parentElement;
        while ( container && ! images.every( img => container.contains(img) ) ) {
            container = container.parentElement;
        }
        if ( ! container ) return null;

        // Slides are the container's own children that carry an image.
        const slides = Array.prototype.slice.call( container.children ).filter( child => {
            return child.tagName === 'IMG' || ( child.querySelector && child.querySelector('img') );
        } );

        if ( slides.length < 2 ) return null;

        return { container: container, slides: slides };
    }

    function collectionImageOf( slide ) {
        return slide.tagName === 'IMG' ? slide : slide.querySelector('img');
    }

    function describeCollection( root ) {
        const collection = findImageCollection( root );
        if ( ! collection ) return null;

        return {
            count: collection.slides.length,
            items: collection.slides.map( ( slide, index ) => {
                const img = collectionImageOf( slide );
                return {
                    index: index,
                    src: img ? ( img.currentSrc || img.getAttribute('src') || '' ) : '',
                    alt: img ? ( img.getAttribute('alt') || '' ) : ''
                };
            } )
        };
    }

    function withCollection( callback ) {
        if ( ! selectedElement ) return false;
        const collection = findImageCollection( selectedElement );
        if ( ! collection ) return false;

        pushHistory();
        callback( collection );

        hydrateStableIds( selectedElement );
        updateNavigator();
        sendCollectionState();
        return true;
    }

    function sendCollectionState() {
        window.parent.postMessage({
            type: 'ai-editor-collection-state',
            collection: selectedElement ? describeCollection( selectedElement ) : null
        }, window.location.origin);
    }

    function handleCollectionMessage( data ) {
        const index = parseInt( data.index, 10 );

        if ( data.type === 'ai-editor-collection-remove' ) {
            withCollection( collection => {
                const slide = collection.slides[ index ];
                // Never let the user empty the slider completely.
                if ( slide && collection.slides.length > 1 ) slide.remove();
            } );
            return;
        }

        if ( data.type === 'ai-editor-collection-move' ) {
            withCollection( collection => {
                const slide = collection.slides[ index ];
                if ( ! slide ) return;
                if ( data.dir === 'up' && slide.previousElementSibling ) {
                    slide.parentNode.insertBefore( slide, slide.previousElementSibling );
                } else if ( data.dir === 'down' && slide.nextElementSibling ) {
                    slide.parentNode.insertBefore( slide, slide.nextElementSibling.nextSibling );
                }
            } );
            return;
        }

        if ( data.type === 'ai-editor-collection-replace' ) {
            withCollection( collection => {
                const img = collectionImageOf( collection.slides[ index ] );
                if ( ! img ) return;
                setPicture( img, data, false );
            } );
            return;
        }

        if ( data.type === 'ai-editor-collection-alt' ) {
            withCollection( collection => {
                const img = collectionImageOf( collection.slides[ index ] );
                if ( img ) img.setAttribute( 'alt', data.alt || '' );
            } );
            return;
        }

        if ( data.type === 'ai-editor-collection-add' ) {
            withCollection( collection => {
                const template = collection.slides[ collection.slides.length - 1 ];
                if ( ! template ) return;

                // Cloning the last slide keeps the library's own wrapper
                // markup intact - the reason this works for any slider.
                const clone = template.cloneNode( true );
                clone.removeAttribute('data-ais-id');
                clone.querySelectorAll('[data-ais-id]').forEach( el => el.removeAttribute('data-ais-id') );
                clone.classList.remove('ai-editor-selected', 'ai-editor-hovered');

                const img = collectionImageOf( clone );
                if ( img ) setPicture( img, data, false );

                template.parentNode.appendChild( clone );
                adoptNewMarkup( clone );
            } );
        }
    }

    /**
     * Points an <img> at a new file, clearing the responsive/lazy-loading
     * attributes that would otherwise keep showing the old image.
     */
    function applyImageSource( img, url, alt ) {
        if ( ! img || ! url ) return;

        img.setAttribute( 'src', url );
        img.src = url;
        if ( typeof alt === 'string' && alt !== '' ) img.setAttribute( 'alt', alt );

        img.removeAttribute('srcset');
        img.removeAttribute('sizes');
        if ( img.hasAttribute('data-src') ) img.setAttribute( 'data-src', url );
        if ( img.hasAttribute('data-lazy-src') ) img.setAttribute( 'data-lazy-src', url );
        if ( img.parentElement && img.parentElement.tagName === 'PICTURE' ) {
            img.parentElement.querySelectorAll('source').forEach( s => s.removeAttribute('srcset') );
        }
    }

    function codeResult( ok, message ) {
        window.parent.postMessage({ type: 'ai-editor-code-result', ok: ok, message: message }, window.location.origin);
    }

    /**
     * Removes every managed rule for an element id.
     *
     * Editor styling lives in the managed stylesheet as
     * [data-ais-id="..."] { ... !important }. When the user hand-edits an
     * element's HTML, those !important rules would silently outrank any
     * inline style they just wrote - so their edit appeared to do nothing.
     * Authoring the code makes the code the source of truth for that
     * element, so the managed rules for it are dropped.
     */
    function clearManagedStylesFor( aisId ) {
        const styleEl = document.getElementById('ais-responsive-styles');
        if ( ! aisId || ! styleEl || ! styleEl.sheet ) return;

        const sheet = styleEl.sheet;
        const selector = '[data-ais-id="' + aisId + '"]';

        for ( let i = sheet.cssRules.length - 1; i >= 0; i-- ) {
            const rule = sheet.cssRules[i];

            if ( rule.type === CSSRule.STYLE_RULE && rule.selectorText === selector ) {
                sheet.deleteRule(i);
                continue;
            }

            if ( rule.type === CSSRule.MEDIA_RULE ) {
                for ( let j = rule.cssRules.length - 1; j >= 0; j-- ) {
                    if ( rule.cssRules[j].selectorText === selector ) rule.deleteRule(j);
                }
                if ( rule.cssRules.length === 0 ) sheet.deleteRule(i);
            }
        }
    }

    function applyElementCode( html, aisId ) {
        if ( typeof html !== 'string' || html.trim() === '' ) {
            codeResult(false, 'The code box is empty - nothing to apply.');
            return;
        }

        // Prefer the live selection, but fall back to the id the panel was
        // showing, so a lost selection doesn't block the edit.
        let target = selectedElement;
        if ( ( ! target || ! target.parentNode ) && aisId ) {
            target = findByAisId(aisId);
        }
        if ( ! target || ! target.parentNode ) {
            codeResult(false, 'Could not find that element on the page - select it again.');
            return;
        }

        // <template> parses without content-model restrictions, so markup
        // like <tr>, <td>, <li> or <option> survives instead of being
        // silently discarded the way a <div> wrapper would drop it.
        const tpl = document.createElement('template');
        tpl.innerHTML = html.trim();
        const replacement = tpl.content.firstElementChild;

        if ( ! replacement ) {
            codeResult(false, 'That code does not contain a valid HTML element.');
            return;
        }

        pushHistory();

        const previousId = target.getAttribute('data-ais-id');

        const parent = target.parentNode;
        parent.replaceChild(replacement, target);
        selectedElement = null;

        // The hand-written code now defines this element, so stale managed
        // rules must not keep overriding it.
        clearManagedStylesFor(previousId);

        hydrateStableIds(replacement);

        if ( replacement.tagName === 'A' ) {
            replacement.classList.add('ai-editor-link-disabled');
            replacement.addEventListener('click', blockLinkNavigation);
        }
        replacement.querySelectorAll('a').forEach(link => {
            link.classList.add('ai-editor-link-disabled');
            link.addEventListener('click', blockLinkNavigation);
        });

        selectElement(replacement);
        updateNavigator();

        codeResult(true, 'Code applied to the page.');
    }

    /**
     * Builds a registry element and drops it at an explicit position, used
     * when a widget is dragged from the Add Elements panel onto the canvas.
     * Falls back to normal insertion when nothing valid was under the cursor.
     */
    function insertElementAtDropTarget(type, dropTarget) {
        const newEl = buildRegistryElement(type, {});
        if (!newEl) return;

        pushHistory();
        if (dropTarget && dropTarget.el) dropTarget = outsideComponent(dropTarget.el, dropTarget.position);

        if (dropTarget && dropTarget.el && dropTarget.el.parentNode) {
            const targetEl = dropTarget.el;
            if (dropTarget.position === 'inside') {
                targetEl.appendChild(newEl);
            } else if (dropTarget.position === 'before') {
                targetEl.parentNode.insertBefore(newEl, targetEl);
            } else {
                targetEl.parentNode.insertBefore(newEl, targetEl.nextSibling);
            }
        } else {
            addToPageEnd(newEl);
        }

        hydrateStableIds(newEl);
        selectElement(newEl, 'insert');
        updateNavigator();
    }

    /**
     * Creates (but does not insert) an element from the shared registry,
     * with links neutralised and its authoritative type tag applied.
     */
    function buildRegistryElement(type, extraData) {
        const entry = window.AIS_ELEMENT_REGISTRY_MAP ? window.AIS_ELEMENT_REGISTRY_MAP[type] : null;
        if (!entry) return null;

        const html = entry.html(extraData || {});
        if (!html) return null;

        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = html.trim();
        const newEl = tempDiv.firstElementChild;
        if (!newEl) return null;

        newEl.setAttribute('data-ais-type', type);

        if (newEl.tagName === 'A') {
            newEl.classList.add('ai-editor-link-disabled');
            newEl.addEventListener('click', blockLinkNavigation);
        }
        newEl.querySelectorAll('a').forEach(link => {
            link.classList.add('ai-editor-link-disabled');
            link.addEventListener('click', blockLinkNavigation);
        });

        return newEl;
    }

    function addNewElement(type, extraData) {
        const newEl = buildRegistryElement(type, extraData);
        if (!newEl) return;

        pushHistory();

        const { parent, before } = resolveInsertionTarget(type);
        parent.insertBefore(newEl, before);

        hydrateStableIds(newEl);
        selectElement(newEl, 'insert');
        updateNavigator();
    }

    let savedParts = {};
    let sentParts = null;
    let storedPartIds = new Set();

    function partIds() {
        return new Set(Array.from(document.querySelectorAll('[data-ais-part][data-ais-id],[data-ais-part] [data-ais-id]'), n => n.getAttribute('data-ais-id')));
    }

    /**
     * A style set here points at an element by its id. If the stored header
     * does not carry that id yet, it has to be saved along with the style.
     */
    function styledPart(el, css) {
        return [el].concat(Array.from(el.querySelectorAll('[data-ais-id]'))).some(n => {
            const id = n.getAttribute('data-ais-id');
            return id && !storedPartIds.has(id) && css.indexOf('data-ais-id="' + id + '"') !== -1;
        });
    }

    /** The shared header and footer as they are now, without editor traces. */
    function readParts() {
        const out = {};
        document.querySelectorAll('[data-ais-part]').forEach(el => { out[el.getAttribute('data-ais-part')] = cleanPart(el); });
        return out;
    }

    function cleanPart(el) {
        const c = el.cloneNode(true);
        c.querySelectorAll('.ai-editor-ui').forEach(n => n.remove());
        [c].concat(Array.from(c.querySelectorAll('*'))).forEach(n => {
            ['contenteditable', 'draggable', 'data-ai-editor-temp-id', 'data-sm-fit', 'data-ais-id', 'data-ais-type', MENU_OPEN_ATTR].forEach(a => n.removeAttribute(a));
            Array.from(n.classList).forEach(k => { if (/^ai-editor-|^ais-drop-target/.test(k)) n.classList.remove(k); });
            if (n.getAttribute('class') === '') n.removeAttribute('class');
        });
        return c.outerHTML;
    }

    /**
     * A draft carries its own copy of the shared header and footer. Unless the
     * draft itself changed one, today's version stays.
     */
    function freshenParts(snapshot) {
        const box = document.createElement('template');
        box.innerHTML = snapshot.html;
        const before = snapshot.savedParts || {};
        const live = {};
        document.querySelectorAll('[data-ais-part]').forEach(el => { live[el.getAttribute('data-ais-part')] = el; });
        box.content.querySelectorAll('[data-ais-part]').forEach(el => {
            const which = el.getAttribute('data-ais-part');
            const now = live[which];
            if (!now || before[which] === undefined || before[which] === savedParts[which]) return;
            if (cleanPart(el) === before[which]) {
                const c = now.cloneNode(true);
                c.querySelectorAll('.ai-editor-ui').forEach(n => n.remove());
                el.replaceWith(c);
            }
        });
        return Object.assign({}, snapshot, { html: box.innerHTML });
    }

    // Typing directly on the page goes on after the first keystroke has been
    // reported, so later keystrokes are reported as well.
    let typingPause = null;
    document.addEventListener('input', e => {
        if (typingPause || (e.target.closest && e.target.closest('.ai-editor-ui'))) return;
        typingPause = setTimeout(() => { typingPause = null; markDirty(); }, 400);
    }, true);

    // 7. Cleanup & Save Page DOM
    function sendCleanSaveData() {
        if (window.smKit && window.smKit.beforeSave) window.smKit.beforeSave();
        const bodyClone = document.body.cloneNode(true);

        bodyClone.querySelectorAll('.ai-editor-ui').forEach(el => el.remove());
        bodyClone.querySelectorAll('.ai-editor-selected').forEach(el => el.classList.remove('ai-editor-selected'));
        bodyClone.querySelectorAll('.ai-editor-hovered').forEach(el => el.classList.remove('ai-editor-hovered'));
        bodyClone.querySelectorAll('.ai-editor-link-disabled').forEach(el => el.classList.remove('ai-editor-link-disabled'));
        // .ai-editor-locked is a purely visual affordance re-derived from
        // data-ais-locked on load - the attribute persists, the class does not.
        bodyClone.querySelectorAll('.ai-editor-locked').forEach(el => el.classList.remove('ai-editor-locked'));
        // Defensive cleanup in case a drag was interrupted mid-gesture.
        bodyClone.querySelectorAll('.ai-editor-dragging').forEach(el => el.classList.remove('ai-editor-dragging'));
        bodyClone.querySelectorAll('.ais-drop-target-inside').forEach(el => el.classList.remove('ais-drop-target-inside'));
        bodyClone.querySelectorAll('[contenteditable]').forEach(el => el.removeAttribute('contenteditable'));
        // draggable is an editor-only interaction state. Persisting it makes
        // public header links behave as drag sources instead of normal menu
        // triggers after an editor save.
        bodyClone.querySelectorAll('[draggable]').forEach(el => el.removeAttribute('draggable'));
        bodyClone.querySelectorAll('[data-ai-editor-temp-id]').forEach(el => el.removeAttribute('data-ai-editor-temp-id'));
        // Pinning a dropdown open is an editing affordance only - the live
        // page must keep opening it on hover/click exactly as before.
        bodyClone.querySelectorAll('[' + MENU_OPEN_ATTR + ']').forEach(el => el.removeAttribute(MENU_OPEN_ATTR));
        // v6.5.1: editor assets must never persist into saved markup. A
        // stored copy of editor-iframe.js would boot the editor on the
        // public page (this happened via pasted full documents). The
        // renderer strips these server-side too; this keeps them out at
        // the source.
        bodyClone.querySelectorAll('script[src], link[href]').forEach(el => {
            const url = el.getAttribute('src') || el.getAttribute('href') || '';
            if (/ai-site-importer-pro\/assets\/|aizone-sitemirror-wp-pro\/assets\/(?:js\/(?:editor-[^/?]+|widgets|ais-forms)\.js|css\/(?:editor-[^/?]+|ais-forms)\.css)/i.test(url)) {
                el.remove();
            }
        });

        // The global header/footer live in one shared copy, not in this page.
        // Lift them back out and leave the placeholder the page is stored
        // with, so saving a page never bakes a private copy back in.
        // A part nobody touched here is left out: sending it anyway would undo a
        // change that someone made to the header from another page meanwhile.
        const parts = {};
        const current = readParts();
        const css = serializeResponsiveStylesheet();
        sentParts = current;
        bodyClone.querySelectorAll('[data-ais-part]').forEach(el => {
            const which = el.getAttribute('data-ais-part');
            if (!which) return;

            const partClone = el.cloneNode(true);
            partClone.removeAttribute('data-ais-part');
            if (current[which] !== savedParts[which] || styledPart(el, css)) parts[which] = partClone.outerHTML;

            el.replaceWith(bodyClone.ownerDocument.createComment('ais-part:' + which));
        });

        bodyClone.querySelectorAll('[data-sm-fit]').forEach(el => el.removeAttribute('data-sm-fit'));
        emptyLoops(bodyClone);
        // v12.0.0: without this the Save button stored a private copy of every
        // global section and the page silently stopped following it.
        collapseComponents(bodyClone);

        const cleanHtml = bodyClone.innerHTML;

        window.parent.postMessage({
            type: 'ai-editor-save-data',
            html: cleanHtml,
            responsiveCss: css,
            parts: parts,
            // v7.0.0: Google Fonts picked in the Typography panel - the
            // server stores these and loads them on the public page.
            usedFonts: getUsedGoogleFonts(),
            // v6.5.1: the page CSS that is live in the head right now -
            // loaded from storage, edited via the code tab, or merged from
            // a pasted document. Sending it on every save (not just after
            // a paste) is what stops "Save Page" silently dropping CSS.
            pageHead: currentPageHeadForSave()
        }, window.location.origin);
    }

    /**
     * v6.5.1: builds the head payload for the save. The live
     * <style id="ais-page-css"> always wins over any copy sitting in the
     * pending pasted head - it is the newest state of the page's CSS.
     */
    function currentPageHeadForSave() {
        const pageCssEl = document.head.querySelector('style#ais-page-css');
        const cssHtml = pageCssEl ? pageCssEl.outerHTML : '';

        if (!pendingPageHead) {
            return cssHtml;
        }
        // Drop the stale copy from the pasted head; the live one wins.
        const tpl = document.createElement('template');
        tpl.innerHTML = pendingPageHead;
        const stale = tpl.content.querySelector('style#ais-page-css');
        if (stale) stale.remove();
        const rest = tpl.innerHTML.trim();
        return (cssHtml + '\n' + rest).trim();
    }

    /**
     * Which shared part an element belongs to, if any.
     *
     * Used to warn before an edit that will land on every page at once.
     */
    function globalPartOf(element) {
        if (!element || !element.closest) return '';
        const host = element.closest('[data-ais-part]');
        return host ? (host.getAttribute('data-ais-part') || '') : '';
    }

    // 8. Helper Functions
    function isEditorUI(element) {
        if (!element) return false;
        if (element.classList.contains('ai-editor-ui')) return true;
        
        let parent = element.parentElement;
        while (parent) {
            if (parent.classList.contains('ai-editor-ui')) return true;
            parent = parent.parentElement;
        }
        return false;
    }

    function rgbToHex(rgb) {
        if (!rgb) return '';
        if (rgb.startsWith('#')) return rgb;
        if (rgb === 'transparent' || rgb === 'rgba(0, 0, 0, 0)') return '';
        
        const match = rgb.match(/^rgb\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/i);
        if (match) {
            return "#" + 
                ("0" + parseInt(match[1], 10).toString(16)).slice(-2) +
                ("0" + parseInt(match[2], 10).toString(16)).slice(-2) +
                ("0" + parseInt(match[3], 10).toString(16)).slice(-2);
        }
        
        const rgbaMatch = rgb.match(/^rgba\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*([\d.]+)\s*\)$/i);
        if (rgbaMatch) {
            if (parseFloat(rgbaMatch[4]) === 0) return '';
            return "#" + 
                ("0" + parseInt(rgbaMatch[1], 10).toString(16)).slice(-2) +
                ("0" + parseInt(rgbaMatch[2], 10).toString(16)).slice(-2) +
                ("0" + parseInt(rgbaMatch[3], 10).toString(16)).slice(-2);
        }

        return rgb;
    }
})();
