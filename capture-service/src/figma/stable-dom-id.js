/* Browser-side helpers. This file intentionally has no network or framework dependency. */
(function (global) {
  function stableSourceIdentity(el) {
    if (!el || el.nodeType !== 1) return { kind: 'unknown' };
    const attrs = {};
    for (const name of ['id','data-testid','data-test','data-component','role','name','type']) {
      const value = el.getAttribute(name);
      if (value && !/password|token|secret/i.test(name) && value.length <= 160) attrs[name] = value;
    }
    return {
      tag: el.tagName.toLowerCase(),
      attrs,
      semanticPath: semanticPath(el)
    };
  }

  function semanticPath(el) {
    const parts = [];
    let node = el;
    while (node && node.nodeType === 1 && parts.length < 64) {
      const tag = node.tagName.toLowerCase();
      const id = safeStableId(node.id);
      if (id) { parts.push(`${tag}#${escapePart(id)}`); break; }
      const stable = firstStableAttr(node);
      if (stable) parts.push(`${tag}[${stable[0]}=${escapePart(stable[1])}]`);
      else {
        const siblings = node.parentElement ? [...node.parentElement.children].filter(x => x.tagName === node.tagName) : [];
        const index = siblings.length > 1 ? siblings.indexOf(node) + 1 : 1;
        parts.push(`${tag}:nth-of-type(${index})`);
      }
      const root = node.getRootNode && node.getRootNode();
      node = node.parentElement || (root && root.host) || null;
    }
    return parts.reverse().join('>');
  }

  function firstStableAttr(el) {
    for (const n of ['data-testid','data-test','data-component','role']) {
      const v = el.getAttribute(n);
      if (v && v.length <= 120 && !looksGenerated(v)) return [n, v];
    }
    return null;
  }

  function safeStableId(v) { return v && v.length <= 120 && !looksGenerated(v) ? v : ''; }
  function looksGenerated(v) { return /(^|[-_])[a-f0-9]{8,}($|[-_])|^react-|^:r\w+:$/i.test(String(v)); }
  function escapePart(v) { return String(v).replace(/[>\[\]=#]/g, '_'); }

  function redactInputValue(el) {
    if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement)) return null;
    const type = String(el.type || '').toLowerCase();
    const name = `${el.name || ''} ${el.id || ''} ${el.autocomplete || ''}`;
    if (type === 'password' || /password|passcode|otp|token|secret|cc-|card|cvc|cvv/i.test(name)) return '[REDACTED]';
    return null; // v2 capture should not serialize arbitrary live form values by default.
  }

  global.SiteMirrorStableDom = { stableSourceIdentity, semanticPath, redactInputValue };
})(typeof window !== 'undefined' ? window : globalThis);
