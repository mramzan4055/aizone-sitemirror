/* v15.25.0: lets the program of a copied page run here. It sees the address it was made for, its files come from our
   copies, and a click leads to the copied page instead of an address that does not exist on this website. */
(function () {
	'use strict';
	var C = window.__smwpCopy || {}, F = C.f || {}, P = C.p || {}, H = window.history, here = location.origin, mine = location.href;
	var push = H.pushState, replace = H.replaceState, back = false, learn = C.learn || '';
	var ours = /^\/(?:wp-content|wp-includes|wp-admin|wp-json)\//;
	function url(u) { try { return new URL(u, document.baseURI); } catch (e) { return null; } }
	function flat(p) { p = p.replace(/\/(?:index\.(?:html?|php))?$/i, ''); return (p || '/').toLowerCase(); }

	/* ---- Files ---- */
	function file(u) {
		if (typeof u !== 'string' || !u || /^(?:data|blob|about|javascript|#)/i.test(u)) return u;
		var x = url(u), k;
		if (!x || !/^https?:$/.test(x.protocol)) return u;
		if (x.origin === here && (ours.test(x.pathname) || x.pathname.indexOf(C.dir) === 0)) return u;
		k = x.origin === here || x.origin === C.site ? x.pathname + x.search : x.origin + x.pathname + x.search;
		if (F[k]) return F[k];
		if (learn && !/google|gstatic|facebook|doubleclick|hotjar|clarity|youtube|vimeo|linkedin/i.test(x.hostname)) return learn + encodeURIComponent(k);
		return u;
	}
	function set(v) {
		return typeof v !== 'string' ? v : v.replace(/(^|,\s+|\s)((?:https?:\/)?\/[^\s,]+(?:,[^\s,]+)*)(?=\s|,|$)/g, function (m, a, b) { return a + file(b); });
	}
	function style(v) { return typeof v === 'string' && v.indexOf('url(') > -1 ? v.replace(/url\(\s*(["']?)([^"')]+)\1\s*\)/gi, function (m, q, u) { return 'url("' + file(u) + '")'; }) : v; }
	function patch(name, prop, how) {
		var c = window[name], d = c && Object.getOwnPropertyDescriptor(c.prototype, prop);
		if (!d || !d.set) return;
		Object.defineProperty(c.prototype, prop, { configurable: true, enumerable: d.enumerable, get: d.get, set: function (v) { d.set.call(this, how(typeof v === 'object' ? String(v) : v)); } });
	}
	[['HTMLImageElement', 'src'], ['HTMLSourceElement', 'src'], ['HTMLScriptElement', 'src'], ['HTMLLinkElement', 'href'], ['HTMLMediaElement', 'src'], ['HTMLVideoElement', 'poster']].forEach(function (x) { patch(x[0], x[1], file); });
	patch('HTMLImageElement', 'srcset', set); patch('HTMLSourceElement', 'srcset', set);
	var attr = Element.prototype.setAttribute, tags = /^(?:IMG|SOURCE|VIDEO|AUDIO|LINK|SCRIPT|IMAGE|USE)$/i;
	Element.prototype.setAttribute = function (n, v) {
		var k = String(n).toLowerCase();
		if (k === 'style') v = style(v);
		else if (tags.test(this.tagName)) {
			if (k === 'src' || k === 'poster' || k === 'href' && this.tagName !== 'LINK' || k === 'href' && !/canonical|alternate/.test(this.rel || '')) v = file(String(v));
			else if (k === 'srcset' || k === 'imagesrcset') v = set(String(v));
		}
		return attr.call(this, n, v);
	};
	// Pieces that a program writes as text never pass the functions above.
	function mend(el) {
		if (!el || el.nodeType !== 1) return;
		var all = el.querySelectorAll ? el.querySelectorAll('img,source,video,audio,image,use,[style*="url("]') : [], i;
		one(el);
		for (i = 0; i < all.length; i++) one(all[i]);
	}
	function one(el) {
		['src', 'srcset', 'poster', 'style'].forEach(function (n) {
			if (n !== 'style' && !tags.test(el.tagName)) return;
			var v = el.getAttribute(n), w = !v ? v : n === 'srcset' ? set(v) : n === 'style' ? style(v) : file(v);
			if (v && w !== v) attr.call(el, n, w);
		});
	}
	new MutationObserver(function (list) {
		list.forEach(function (m) { for (var i = 0; i < m.addedNodes.length; i++) mend(m.addedNodes[i]); });
	}).observe(document.documentElement, { childList: true, subtree: true });

	/* ---- Data ---- */
	var get = window.fetch;
	if (get) window.fetch = function (r, o) {
		try {
			var m = String(o && o.method || r && r.method || 'GET').toUpperCase(), u = typeof r === 'string' ? r : r && (r.url || r.href), x = u && url(u);
			if (m === 'GET' && x && (x.origin === here || x.origin === C.site)) {
				var n = file(u);
				if (n !== u) return get.call(window, n, { credentials: 'same-origin' });
			} else if (m === 'GET' && x && /^https?:$/.test(x.protocol)) {
				// Data of another address that lets only the old website in: the copy that was kept.
				var k = x.origin + x.pathname + x.search, a = arguments;
				if (F[k]) return get.call(window, F[k], { credentials: 'same-origin' });
				if (learn) return get.apply(window, a).catch(function (e) { var t = file(u); if (t === u) throw e; return get.call(window, t, { credentials: 'same-origin' }).then(function (z) { if (!z.ok) throw e; return z; }); });
			}
		} catch (e) { /* As it was. */ }
		return get.apply(window, arguments);
	};
	var open = XMLHttpRequest.prototype.open;
	XMLHttpRequest.prototype.open = function (m, u) {
		var a = [].slice.call(arguments), x = url(u);
		if (String(m).toUpperCase() === 'GET' && x && (x.origin === here || x.origin === C.site)) a[1] = file(String(u));
		return open.apply(this, a);
	};

	// A helper of the old website must not take over this one.
	try { if (navigator.serviceWorker) navigator.serviceWorker.register = function () { return new Promise(function () {}); }; } catch (e) { /* Fine. */ }

	/* ---- The address ---- */
	function lead(x) { // Where a page of the other website is here; its first home when it was not copied.
		if (x.origin !== here && x.origin !== C.site) return '';
		if (ours.test(x.pathname)) return '';
		var p = P[flat(x.pathname)];
		return p ? p + x.search + x.hash : C.site + x.pathname + x.search + x.hash;
	}
	function step(native, a) {
		var x = a[2] == null ? null : url(a[2]);
		if (!x || x.origin !== here || ours.test(x.pathname)) return native.apply(H, a);
		if (flat(x.pathname) === flat(C.path) || x.href.split('#')[0] === mine.split('#')[0]) {
			var b = [].slice.call(a);
			if (back) { b[2] = mine.split('#')[0] + (x.search && mine.indexOf('?') < 0 ? x.search : '') + x.hash; }
			return native.apply(H, b);
		}
		if (native === push && !learn) location.href = lead(x);
	}
	H.pushState = function () { return step(push, arguments); };
	H.replaceState = function () { return step(replace, arguments); };
	try { replace.call(H, H.state, '', C.path + (C.query || '') + location.hash); } catch (e) { /* Another origin. */ }
	function home() { if (!back) { back = true; try { replace.call(H, H.state, '', mine.split('#')[0] + location.hash); } catch (e) { /* Stays. */ } } }
	addEventListener('load', function () { setTimeout(home, 1500); });
	setTimeout(home, 9000);
	function link(e) { return e.target && e.target.closest ? e.target.closest('a[href]') : null; }
	function aim(e) {
		var a = link(e), v = a && a.getAttribute('href'), x = v && v.charAt(0) !== '#' && url(v);
		if (!x || !/^https?:$/.test(x.protocol) || flat(x.pathname) === flat(C.path)) return null;
		var t = x.origin === C.site && !P[flat(x.pathname)] ? '' : lead(x);
		return t ? { a: a, t: t } : null;
	}
	// A new tab and "copy link" get the right address.
	addEventListener('pointerdown', function (e) {
		var x = (e.button || e.ctrlKey || e.metaKey || e.shiftKey) && aim(e);
		if (x) attr.call(x.a, 'href', x.t);
	}, true);
	// A plain click goes there before the program can change the page in its own way.
	addEventListener('click', function (e) {
		if (learn) { if (link(e)) e.preventDefault(); return; }
		if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
		var x = aim(e);
		if (!x || x.a.target === '_blank' || x.a.hasAttribute('download')) return;
		e.preventDefault(); e.stopImmediatePropagation(); location.href = x.t;
	}, true);
})();
