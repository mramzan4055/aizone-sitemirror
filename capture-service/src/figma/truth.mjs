import { nodeCaptureId, screenCaptureId, stableId, sha256Hex, canonicalRoute } from './stable-id.mjs';
import { stableStringify } from './canonical.mjs';

const MAX_CAPTURE_NODES = 25000;
const MAX_TEXT_CHARS = 400000;

/**
 * Collect rendered design truth from the already-open SiteMirror Playwright page.
 * No network access happens here; this only reads the rendered page state.
 */
export async function captureDesignTruth(page, context) {
  const raw = await page.evaluate(({ maxNodes, maxTextChars }) => {
    const num = v => Number.isFinite(Number.parseFloat(v)) ? Number.parseFloat(v) : 0;
    const px = v => /px$/i.test(String(v || '').trim()) ? num(v) : null;
    const visible = (el, cs, rect) => {
      if (!rect || rect.width <= 0.25 || rect.height <= 0.25) return false;
      if (cs.display === 'none' || cs.visibility === 'hidden' || Number(cs.opacity) === 0) return false;
      return true;
    };
    const textContentSafe = node => String(node?.textContent || '').replace(/\u0000/g, '').slice(0, 250000);
    const generatedish = v => /(^|[-_])[a-f0-9]{8,}($|[-_])|^react-|^:r\w+:$/i.test(String(v || ''));
    const safeAttr = (el, name, max = 160) => {
      const v = el.getAttribute?.(name);
      if (!v || v.length > max || generatedish(v)) return null;
      if (/password|token|secret|authorization|cookie|session/i.test(name)) return null;
      return v;
    };
    const semanticPath = el => {
      const parts = [];
      let node = el;
      while (node && node.nodeType === 1 && parts.length < 64) {
        const tag = node.tagName.toLowerCase();
        const id = safeAttr(node, 'id', 120);
        if (id) { parts.push(`${tag}#${id.replace(/[>\[\]=#]/g, '_')}`); break; }
        let stable = null;
        for (const n of ['data-testid','data-test','data-component','role','aria-label']) {
          const v = safeAttr(node, n, 120);
          if (v) { stable = `${n}=${v.replace(/[>\[\]=#]/g, '_')}`; break; }
        }
        if (stable) parts.push(`${tag}[${stable}]`);
        else {
          const siblings = node.parentElement ? [...node.parentElement.children].filter(x => x.tagName === node.tagName) : [];
          const index = siblings.length > 1 ? siblings.indexOf(node) + 1 : 1;
          parts.push(`${tag}:nth-of-type(${index})`);
        }
        const root = node.getRootNode?.();
        node = node.parentElement || root?.host || null;
      }
      return parts.reverse().join('>');
    };
    const sourceIdentity = el => {
      const attrs = {};
      for (const n of ['id','data-testid','data-test','data-component','role','aria-label','name','type']) {
        const v = safeAttr(el, n);
        if (v) attrs[n] = v;
      }
      return { tag: el.tagName.toLowerCase(), attrs, semanticPath: semanticPath(el) };
    };
    const rectOf = el => {
      const r = el.getBoundingClientRect();
      return {
        x: Math.round((r.left + scrollX) * 1000) / 1000,
        y: Math.round((r.top + scrollY) * 1000) / 1000,
        width: Math.round(r.width * 1000) / 1000,
        height: Math.round(r.height * 1000) / 1000,
      };
    };
    const rgba = value => String(value || '').trim();
    const urlFromCss = value => {
      const m = String(value || '').match(/url\((['"]?)(.*?)\1\)/i);
      if (!m?.[2]) return null;
      try { return new URL(m[2], document.baseURI).href; } catch { return m[2]; }
    };
    const splitTopLevel = (value, delim = ',') => {
      const out = []; let depth = 0, quote = '', start = 0;
      const s = String(value || '');
      for (let i = 0; i < s.length; i++) {
        const ch = s[i];
        if (quote) { if (ch === quote && s[i - 1] !== '\\') quote = ''; continue; }
        if (ch === '"' || ch === "'") { quote = ch; continue; }
        if (ch === '(') depth++; else if (ch === ')') depth = Math.max(0, depth - 1);
        else if (ch === delim && depth === 0) { out.push(s.slice(start, i).trim()); start = i + 1; }
      }
      out.push(s.slice(start).trim());
      return out.filter(Boolean);
    };
    const parseColorStops = raw => {
      const inside = raw.slice(raw.indexOf('(') + 1, raw.lastIndexOf(')'));
      const parts = splitTopLevel(inside);
      const stops = [];
      for (const p of parts) {
        if (/^(to\s|[-\d.]+deg|circle|ellipse|at\s)/i.test(p)) continue;
        const m = p.match(/^(.*?)(?:\s+([-\d.]+%))?$/);
        if (!m) continue;
        const color = m[1].trim();
        if (!/(#|rgb|hsl|lab|lch|oklab|oklch|color\(|transparent|[a-z]+)/i.test(color)) continue;
        stops.push({ color, position: m[2] ? Math.max(0, Math.min(1, num(m[2]) / 100)) : null });
      }
      if (stops.length > 1) {
        for (let i = 0; i < stops.length; i++) if (stops[i].position == null) stops[i].position = i / (stops.length - 1);
      }
      return stops;
    };
    const paintsOf = (el, cs) => {
      const paints = [];
      if (cs.backgroundColor && cs.backgroundColor !== 'rgba(0, 0, 0, 0)' && cs.backgroundColor !== 'transparent') {
        paints.push({ type: 'SOLID', color: rgba(cs.backgroundColor), opacity: 1, source: 'background-color' });
      }
      const bg = cs.backgroundImage;
      if (bg && bg !== 'none') {
        for (const layer of splitTopLevel(bg)) {
          const low = layer.toLowerCase();
          if (low.startsWith('linear-gradient')) paints.push({ type: 'LINEAR_GRADIENT', source: layer, stops: parseColorStops(layer) });
          else if (low.startsWith('radial-gradient')) paints.push({ type: 'RADIAL_GRADIENT', source: layer, stops: parseColorStops(layer) });
          else if (low.startsWith('conic-gradient')) paints.push({ type: 'ANGULAR_GRADIENT', source: layer, stops: parseColorStops(layer) });
          else {
            const u = urlFromCss(layer);
            if (u) paints.push({ type: 'IMAGE', url: u, fit: /contain/i.test(cs.backgroundSize) ? 'contain' : /cover/i.test(cs.backgroundSize) ? 'cover' : 'crop', position: cs.backgroundPosition, repeat: cs.backgroundRepeat, source: layer });
          }
        }
      }
      if (el instanceof HTMLImageElement) {
        const u = el.currentSrc || el.src;
        if (u) paints.push({ type: 'IMAGE', url: u, fit: cs.objectFit || 'fill', position: cs.objectPosition || '50% 50%', source: 'img' });
      }
      return paints;
    };
    const parseShadow = value => {
      if (!value || value === 'none') return [];
      return splitTopLevel(value).slice(0, 8).map(raw => {
        const colorMatch = raw.match(/rgba?\([^)]*\)|hsla?\([^)]*\)|#[0-9a-f]{3,8}\b/ig);
        const color = colorMatch?.at(-1) || 'rgba(0,0,0,.25)';
        const clean = raw.replace(/rgba?\([^)]*\)|hsla?\([^)]*\)|#[0-9a-f]{3,8}\b/ig, ' ').replace(/\binset\b/ig, ' ');
        const vals = (clean.match(/-?[\d.]+(?:px)?/g) || []).map(num);
        return { type: /\binset\b/i.test(raw) ? 'INNER_SHADOW' : 'DROP_SHADOW', x:vals[0]||0, y:vals[1]||0, blur:Math.max(0,vals[2]||0), spread:vals[3]||0, color, raw };
      });
    };
    const effectsOf = cs => {
      const out = parseShadow(cs.boxShadow);
      const parseBlur = (value, type) => {
        const m = String(value || '').match(/blur\(\s*([-\d.]+)px\s*\)/i);
        if (m && Number(m[1]) > 0) out.push({ type, radius:Math.max(0, Number(m[1])), raw:value });
      };
      if (cs.filter && cs.filter !== 'none') parseBlur(cs.filter, 'LAYER_BLUR');
      if (cs.backdropFilter && cs.backdropFilter !== 'none') parseBlur(cs.backdropFilter, 'BACKGROUND_BLUR');
      return out.slice(0, 10);
    };
    const parseTrack = token => {
      token = String(token || '').trim();
      if (/^-?[\d.]+px$/i.test(token)) return { type: 'FIXED', value: Math.max(0, num(token)), source: token };
      if (/^-?[\d.]+fr$/i.test(token)) return { type: 'FLEX', value: Math.max(0.0001, num(token)), source: token };
      const mm = token.match(/^minmax\(\s*([^,]+),\s*([^\)]+)\)$/i);
      if (mm) {
        const min=String(mm[1]).trim(), max=String(mm[2]).trim();
        if (/^-?[\d.]+fr$/i.test(max)) return { type:'FLEX', value:Math.max(.0001,num(max)), min:px(min), source:token, approximate:!/^0(?:px)?$/i.test(min) };
        if (/^-?[\d.]+px$/i.test(min)&&/^-?[\d.]+px$/i.test(max)&&Math.abs(num(min)-num(max))<.01) return {type:'FIXED',value:Math.max(0,num(min)),source:token};
        return { type:'HUG', min:px(min), max:px(max), source:token, approximate:true };
      }
      if (/^(auto|max-content|min-content|fit-content\()/i.test(token)) return { type: 'HUG', source: token };
      return { type: 'HUG', source: token, approximate: true };
    };
    const parseTracks = value => splitTopLevel(String(value || '').replace(/\s+(?=[^()]*(?:\(|$))/g, ','))
      .flatMap(v => v.includes(',') ? splitTopLevel(v) : [v])
      .filter(Boolean).map(parseTrack).slice(0, 128);
    const alignMap = v => ({ 'flex-start':'MIN','start':'MIN','left':'MIN','flex-end':'MAX','end':'MAX','right':'MAX','center':'CENTER','space-between':'SPACE_BETWEEN','baseline':'BASELINE' }[v] || undefined);
    const layoutOf = cs => {
      const web = {
        display: cs.display, position: cs.position,
        flexDirection: cs.flexDirection, flexWrap: cs.flexWrap,
        justifyContent: cs.justifyContent, alignItems: cs.alignItems, alignContent: cs.alignContent,
        gap: cs.gap, rowGap: cs.rowGap, columnGap: cs.columnGap,
        gridTemplateColumns: cs.gridTemplateColumns, gridTemplateRows: cs.gridTemplateRows,
        gridAutoFlow: cs.gridAutoFlow, gridAutoColumns: cs.gridAutoColumns, gridAutoRows: cs.gridAutoRows,
        gridColumnStart: cs.gridColumnStart, gridColumnEnd: cs.gridColumnEnd,
        gridRowStart: cs.gridRowStart, gridRowEnd: cs.gridRowEnd,
        justifySelf: cs.justifySelf, alignSelf: cs.alignSelf,
      };
      let figmaHint = { type: 'ABSOLUTE', confidence: 0.35 };
      if (cs.display.includes('grid')) {
        figmaHint = {
          type: 'GRID', confidence: 0.88,
          columns: parseTracks(cs.gridTemplateColumns), rows: parseTracks(cs.gridTemplateRows),
          columnGap: num(cs.columnGap), rowGap: num(cs.rowGap), autoFlow:cs.gridAutoFlow,
          autoColumns:parseTracks(cs.gridAutoColumns), autoRows:parseTracks(cs.gridAutoRows),
        };
      } else if (cs.display.includes('flex')) {
        figmaHint = {
          type: 'AUTO', confidence: 0.9,
          direction: cs.flexDirection.startsWith('column') ? 'vertical' : 'horizontal',
          reverse: /reverse/.test(cs.flexDirection), wrap: cs.flexWrap !== 'nowrap',
          gap: num(cs.gap || cs.columnGap || cs.rowGap), rowGap: num(cs.rowGap), columnGap: num(cs.columnGap),
          primaryAlign: alignMap(cs.justifyContent), counterAlign: alignMap(cs.alignItems),
          padding: { top: num(cs.paddingTop), right: num(cs.paddingRight), bottom: num(cs.paddingBottom), left: num(cs.paddingLeft) },
        };
      }
      return { web, figmaHint };
    };
    const sizingOf = (el, cs) => {
      const parent = el.parentElement;
      const pcs = parent ? getComputedStyle(parent) : null;
      const autoish = v => /^(auto|fit-content|max-content|min-content|initial|unset)$/i.test(String(v || '').trim());
      let horizontal = 'FIXED', vertical = 'FIXED';
      if (isInlineish(cs.display) || autoish(cs.width)) horizontal = 'HUG';
      if (autoish(cs.height)) vertical = 'HUG';
      if (!['absolute','fixed'].includes(cs.position) && pcs?.display?.includes('flex')) {
        const row = !String(pcs.flexDirection || '').startsWith('column');
        if (num(cs.flexGrow) > 0) { if (row) horizontal = 'FILL'; else vertical = 'FILL'; }
        const crossStretch = (cs.alignSelf === 'stretch') || (cs.alignSelf === 'auto' && pcs.alignItems === 'stretch');
        if (crossStretch) { if (row && autoish(cs.height)) vertical = 'FILL'; if (!row && autoish(cs.width)) horizontal = 'FILL'; }
      }
      if (!['absolute','fixed'].includes(cs.position) && pcs?.display?.includes('grid')) {
        if (['auto','stretch'].includes(cs.justifySelf) && autoish(cs.width)) horizontal = 'FILL';
        if (['auto','stretch'].includes(cs.alignSelf) && autoish(cs.height)) vertical = 'FILL';
      }
      return {
        width: cs.width, height: cs.height, boxSizing:cs.boxSizing,
        minWidth: px(cs.minWidth), maxWidth: px(cs.maxWidth), minHeight: px(cs.minHeight), maxHeight: px(cs.maxHeight),
        horizontal, vertical,
        flexGrow: num(cs.flexGrow), flexShrink: num(cs.flexShrink), flexBasis: cs.flexBasis,
        aspectRatio: cs.aspectRatio,
        margin:{top:num(cs.marginTop),right:num(cs.marginRight),bottom:num(cs.marginBottom),left:num(cs.marginLeft)},
        padding:{top:num(cs.paddingTop),right:num(cs.paddingRight),bottom:num(cs.paddingBottom),left:num(cs.paddingLeft)},
      };
    };
    const bordersOf = cs => ({
      widths: { top:num(cs.borderTopWidth), right:num(cs.borderRightWidth), bottom:num(cs.borderBottomWidth), left:num(cs.borderLeftWidth) },
      colors: { top:rgba(cs.borderTopColor), right:rgba(cs.borderRightColor), bottom:rgba(cs.borderBottomColor), left:rgba(cs.borderLeftColor) },
      styles: { top:cs.borderTopStyle, right:cs.borderRightStyle, bottom:cs.borderBottomStyle, left:cs.borderLeftStyle },
      radius: { topLeft:num(cs.borderTopLeftRadius), topRight:num(cs.borderTopRightRadius), bottomRight:num(cs.borderBottomRightRadius), bottomLeft:num(cs.borderBottomLeftRadius) },
    });
    const textBase = cs => ({
      font: { family: cs.fontFamily, style: cs.fontStyle, weight: cs.fontWeight, stretch: cs.fontStretch, variationSettings: cs.fontVariationSettings },
      fontFamily: cs.fontFamily, fontStyle: cs.fontStyle, fontWeight: cs.fontWeight,
      fontSize: num(cs.fontSize), lineHeight: cs.lineHeight === 'normal' ? null : num(cs.lineHeight), letterSpacing: cs.letterSpacing === 'normal' ? 0 : num(cs.letterSpacing),
      color: cs.color, align: String(cs.textAlign || 'left').toUpperCase().replace('START','LEFT').replace('END','RIGHT'),
      decoration: cs.textDecorationLine, decorationStyle:cs.textDecorationStyle, decorationColor:cs.textDecorationColor, decorationThickness:cs.textDecorationThickness,
      textTransform: cs.textTransform, whiteSpace: cs.whiteSpace, textIndent:num(cs.textIndent), textOverflow:cs.textOverflow,
      wordBreak:cs.wordBreak, overflowWrap:cs.overflowWrap, textWrap:cs.textWrap || cs.getPropertyValue?.('text-wrap') || null,
      direction: cs.direction, writingMode: cs.writingMode,
    });
    const isInlineish = display => /^(inline|inline-block|contents)$/i.test(display || '');
    const shouldTextLeaf = el => {
      const directText = [...el.childNodes].some(n => n.nodeType === Node.TEXT_NODE && String(n.textContent || '').trim());
      if (!directText && !String(el.innerText || '').trim()) return false;
      const visibleBlockChild = [...el.children].some(ch => {
        const s = getComputedStyle(ch); const r = ch.getBoundingClientRect();
        return visible(ch, s, r) && !isInlineish(s.display);
      });
      return !visibleBlockChild && !['IMG','VIDEO','CANVAS','SVG','IFRAME'].includes(el.tagName);
    };
    const textModel = el => {
      const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
          const txt = String(node.textContent || '');
          if (!txt) return NodeFilter.FILTER_REJECT;
          const parent = node.parentElement;
          if (!parent || ['SCRIPT','STYLE','NOSCRIPT','TEMPLATE'].includes(parent.tagName)) return NodeFilter.FILTER_REJECT;
          const cs = getComputedStyle(parent); const r = parent.getBoundingClientRect();
          return visible(parent, cs, r) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
        }
      });
      let chars = '', n; const runs = [];
      while ((n = walker.nextNode()) && chars.length < maxTextChars) {
        let piece = String(n.textContent || '').replace(/\u0000/g, '');
        if (!piece) continue;
        const start = chars.length; chars += piece; const end = chars.length;
        const parent = n.parentElement; const cs = getComputedStyle(parent);
        const run = { start, end, style: textBase(cs) };
        const a = parent.closest('a[href]');
        if (a) run.hyperlink = { url: a.href };
        runs.push(run);
      }
      const base = textBase(getComputedStyle(el));
      const clamp = getComputedStyle(el).webkitLineClamp;
      return {
        characters: chars.slice(0, maxTextChars), base, runs: runs.slice(0, 2000),
        autoResize: /nowrap/.test(base.whiteSpace) ? 'WIDTH_AND_HEIGHT' : 'HEIGHT',
        maxLines: clamp && clamp !== 'none' ? num(clamp) : null,
        truncation: base.textOverflow === 'ellipsis' ? 'ENDING' : 'DISABLED',
        paragraphIndent: base.textIndent || 0,
        list: el.matches('li') ? { type: getComputedStyle(el.closest('ul,ol') || el).listStyleType || null, position:getComputedStyle(el.closest('ul,ol') || el).listStylePosition || null } : null,
      };
    };
    const interactionsOf = el => {
      const out = [];
      if (el instanceof HTMLAnchorElement && el.href) {
        try {
          const u = new URL(el.href, location.href);
          if (u.origin === location.origin) out.push({ trigger:'CLICK', action:'NAVIGATE_ROUTE', route:u.pathname + u.search + u.hash });
          else if (/^(https?:|mailto:|tel:)/i.test(u.protocol)) out.push({ trigger:'CLICK', action:'OPEN_URL', url:u.href });
        } catch {}
      }
      const target = el.getAttribute?.('aria-controls');
      if (target && /^[\w-]+$/.test(target)) out.push({ trigger:'CLICK', action:'CHANGE_OBSERVED_VARIANT', target, observed: el.getAttribute('aria-expanded') || el.getAttribute('aria-selected') || null });
      return out;
    };
    const motionOf = (el, cs) => {
      const out = [];
      if (cs.transitionProperty && cs.transitionProperty !== 'all' || (cs.transitionDuration && cs.transitionDuration !== '0s')) {
        out.push({ kind:'TRANSITION', property:cs.transitionProperty, duration:cs.transitionDuration, delay:cs.transitionDelay, timing:cs.transitionTimingFunction, source:'computed' });
      }
      if (cs.animationName && cs.animationName !== 'none') {
        out.push({ kind:'ANIMATION', name:cs.animationName, duration:cs.animationDuration, delay:cs.animationDelay, timing:cs.animationTimingFunction, iteration:cs.animationIterationCount, direction:cs.animationDirection, fill:cs.animationFillMode, source:'computed' });
      }
      const reveal = el?.getAttribute?.('data-sitemirror-reveal');
      if (reveal) out.push({ kind:'SCROLL_REVEAL', trigger:'ENTER_VIEWPORT', preset:reveal, source:'observed-runtime-intent' });
      if (el?.getAttribute?.('data-sitemirror-slider') === 'true') out.push({
        kind:'CAROUSEL',
        library:el.getAttribute('data-sitemirror-library') || 'generic',
        autoplay:el.getAttribute('data-sitemirror-autoplay') === 'true',
        interval:Number(el.getAttribute('data-sitemirror-interval') || 0) || null,
        activeIndex:Number(el.getAttribute('data-sitemirror-active-index') || 0) || 0,
        source:'observed-runtime-intent'
      });
      return out;
    };
    const mediaOf = (el, cs) => {
      if (el instanceof HTMLImageElement) return { type:'IMAGE', url:el.currentSrc || el.src || null, naturalWidth:el.naturalWidth || null, naturalHeight:el.naturalHeight || null, fit:cs.objectFit, position:cs.objectPosition };
      if (el instanceof HTMLVideoElement) return { type:'VIDEO', url:el.currentSrc || el.src || el.querySelector('source[src]')?.src || null, poster:el.poster || null, fallbackImage:null, captureIndex:[...document.querySelectorAll('video')].indexOf(el), fit:cs.objectFit, position:cs.objectPosition, autoplay:el.autoplay, muted:el.muted, loop:el.loop };
      if (el instanceof HTMLCanvasElement) { let fallbackImage=null; try { const d=el.toDataURL('image/png'); if(d && d.length < 8_000_000) fallbackImage=d; } catch {} return { type:'CANVAS', width:el.width, height:el.height, fallback:'RASTER', fallbackImage, captureIndex:[...document.querySelectorAll('canvas')].indexOf(el) }; }
      if (el instanceof HTMLIFrameElement) return { type:'IFRAME', url:el.src || null, title:el.title || null, fallbackImage:null, captureIndex:[...document.querySelectorAll('iframe')].indexOf(el) };
      if (el instanceof SVGSVGElement) return { type:'SVG', svg:el.outerHTML.length <= 2_000_000 ? el.outerHTML : null, viewBox:el.getAttribute('viewBox') || null };
      return null;
    };
    const pseudoNode = (el, pseudo, parentRect) => {
      const cs = getComputedStyle(el, pseudo);
      const content = cs.content;
      if (!content || content === 'none' || content === 'normal' || cs.display === 'none' || cs.visibility === 'hidden') return null;
      const text = content.replace(/^['"]|['"]$/g, '');
      if (!text || text === 'none') return null;
      return {
        kind:'TEXT', name:pseudo, source:{ tag:pseudo, sourceIdentity:{ tag:pseudo, semanticPath:`${semanticPath(el)}${pseudo}` } },
        geometry:{ ...parentRect }, stacking:{ zIndex:cs.zIndex }, layout:{ web:{ display:cs.display, position:cs.position }, figmaHint:{ type:'ABSOLUTE', confidence:0.25 } },
        sizing:{ horizontal:'FIXED', vertical:'FIXED' }, paints:[], borders:{}, effects:[], transform:{ opacity:num(cs.opacity) || 1, raw:cs.transform }, clip:{},
        text:{ characters:text, base:textBase(cs), runs:[] }, media:null, states:[], interactions:[], motion:motionOf(el, cs), design:{ inferred:'pseudo-element' }, qa:{ classification:'NATIVE_WITH_TOLERANCE' }, children:[]
      };
    };

    let count = 0;
    let fallbackSeq = 0;
    const diagnostics = [];
    const literals = [];
    const nodeFor = (el, depth = 0) => {
      if (!el || el.nodeType !== 1 || count >= maxNodes || depth > 128) return null;
      if (['SCRIPT','STYLE','NOSCRIPT','TEMPLATE','META','LINK','BASE'].includes(el.tagName)) return null;
      const cs = getComputedStyle(el); const rect = el.getBoundingClientRect();
      if (!visible(el, cs, rect)) return null;
      count++;
      const geometry = rectOf(el);
      const isText = shouldTextLeaf(el);
      const media = mediaOf(el, cs);
      let kind = 'FRAME';
      if (isText) kind = 'TEXT';
      else if (el instanceof HTMLImageElement) kind = 'IMAGE';
      else if (el instanceof SVGSVGElement) kind = 'VECTOR';
      else if (el instanceof HTMLVideoElement || el instanceof HTMLCanvasElement || el instanceof HTMLIFrameElement) kind = 'MEDIA';
      const node = {
        kind,
        name: safeAttr(el, 'aria-label', 200) || safeAttr(el, 'data-component', 200) || safeAttr(el, 'id', 200) || (isText ? String(el.innerText || '').trim().slice(0, 80) : el.tagName.toLowerCase()),
        source:{ tag:el.tagName.toLowerCase(), role:el.getAttribute('role') || null, sourceIdentity:sourceIdentity(el), semantics:{ ariaLabel:safeAttr(el,'aria-label',240), ariaExpanded:el.getAttribute('aria-expanded'), ariaSelected:el.getAttribute('aria-selected') } },
        geometry,
        stacking:{ position:cs.position, zIndex:cs.zIndex, isolation:cs.isolation, order:num(cs.order) },
        layout:layoutOf(cs), sizing:sizingOf(el, cs), paints:paintsOf(el, cs), borders:bordersOf(cs), effects:effectsOf(cs),
        transform:{ opacity:Number.isFinite(Number(cs.opacity)) ? Number(cs.opacity) : 1, raw:cs.transform, origin:cs.transformOrigin },
        clip:{ overflowX:cs.overflowX, overflowY:cs.overflowY, clipPath:cs.clipPath, maskImage:cs.maskImage, clipsContent:['hidden','clip'].includes(cs.overflowX) || ['hidden','clip'].includes(cs.overflowY) },
        text:isText ? textModel(el) : null, media,
        states:[{ name:'default', ariaExpanded:el.getAttribute('aria-expanded'), ariaSelected:el.getAttribute('aria-selected'), disabled:!!el.disabled }],
        interactions:interactionsOf(el), motion:motionOf(el, cs), design:{},
        qa:{ classification:'NATIVE_EXACT', visible:true }, children:[]
      };
      const unsupportedVisual = /matrix3d|perspective|skew/i.test(cs.transform || '') || (cs.filter && cs.filter !== 'none' && !/^blur\(/i.test(cs.filter)) || (cs.backdropFilter && cs.backdropFilter !== 'none' && !/^blur\(/i.test(cs.backdropFilter)) || (cs.clipPath && cs.clipPath !== 'none' && !/^inset\(/.test(cs.clipPath));
      if (unsupportedVisual || media?.type === 'IFRAME') {
        node.qa.classification = 'RASTER_FALLBACK';
        const fallbackRef = `smfb-${++fallbackSeq}`;
        try { el.setAttribute('data-sitemirror-figma-fallback', fallbackRef); } catch {}
        node.qa.rasterFallbackRef = fallbackRef;
        diagnostics.push({ type:'unsupported-visual', severity:'warning', sourceIdentity:node.source.sourceIdentity, message:media?.type === 'IFRAME' ? 'Embedded iframe is represented by a local raster fallback in Figma.' : 'Complex visual effect is represented by the smallest captured subtree raster fallback.' });
      }
      if (media?.type === 'CANVAS') node.qa.classification = 'RASTER_FALLBACK';
      if (media?.type === 'VIDEO') node.qa.classification = 'NATIVE_WITH_TOLERANCE';
      for (const p of node.paints) if (p.color) literals.push({ type:'color', value:p.color, source:node.source.sourceIdentity.semanticPath });
      if (node.text?.base?.fontSize) literals.push({ type:'fontSize', value:`${node.text.base.fontSize}px`, source:node.source.sourceIdentity.semanticPath });
      if (node.layout?.figmaHint?.gap) literals.push({ type:'spacing', value:`${node.layout.figmaHint.gap}px`, source:node.source.sourceIdentity.semanticPath });
      if (!isText && kind === 'FRAME') {
        const before = pseudoNode(el, '::before', geometry); if (before) node.children.push(before);
        for (const child of el.children) {
          const c = nodeFor(child, depth + 1); if (c) node.children.push(c);
          if (count >= maxNodes) break;
        }
        const after = pseudoNode(el, '::after', geometry); if (after) node.children.push(after);
      }
      return node;
    };

    const body = nodeFor(document.body || document.documentElement, 0);
    const cssVariables = {};
    try {
      const style = getComputedStyle(document.documentElement);
      for (const name of [...style].filter(n => n.startsWith('--')).slice(0, 3000)) {
        const value = style.getPropertyValue(name).trim();
        if (value && value.length <= 2048) cssVariables[name] = value;
      }
      for (const sheet of [...document.styleSheets]) {
        let rules; try { rules = sheet.cssRules; } catch { continue; }
        for (const rule of [...rules].slice(0, 2000)) {
          if (!rule.style) continue;
          for (const name of [...rule.style]) if (name.startsWith('--') && !(name in cssVariables)) {
            const value = rule.style.getPropertyValue(name).trim();
            if (value && value.length <= 2048) cssVariables[name] = value;
          }
        }
      }
    } catch {}
    return {
      route: location.pathname + location.search + location.hash,
      url: location.href,
      title: document.title,
      documentHeight: Math.max(document.body?.scrollHeight || 0, document.documentElement.scrollHeight),
      root: body,
      cssVariables,
      literals,
      diagnostics,
      nodeCount: count,
    };
  }, { maxNodes: MAX_CAPTURE_NODES, maxTextChars: MAX_TEXT_CHARS });

  if (!raw?.root) throw new Error('Could not collect rendered design truth.');
  const mediaNodes = [];
  const rasterNodes = [];
  const collectMedia = n => {
    if (!n) return;
    if (['VIDEO','IFRAME'].includes(n.media?.type)) mediaNodes.push(n);
    if (n.qa?.rasterFallbackRef) rasterNodes.push(n);
    for (const c of n.children || []) collectMedia(c);
  };
  collectMedia(raw.root);
  for (const n of mediaNodes.slice(0, 32)) {
    if (n.media.poster || n.media.fallbackImage || !Number.isInteger(n.media.captureIndex) || n.media.captureIndex < 0) continue;
    const selector = n.media.type === 'IFRAME' ? 'iframe' : 'video';
    try {
      const bytes = await page.locator(selector).nth(n.media.captureIndex).screenshot({ type:'png', animations:'disabled', timeout:4000 });
      if (bytes?.length && bytes.length <= 16 * 1024 * 1024) n.media.fallbackImage = `data:image/png;base64,${bytes.toString('base64')}`;
    } catch {}
  }
  for (const n of rasterNodes.slice(0, 40)) {
    try {
      const ref = String(n.qa.rasterFallbackRef).replace(/[^a-zA-Z0-9_-]/g, '');
      const bytes = await page.locator(`[data-sitemirror-figma-fallback="${ref}"]`).first().screenshot({ type:'png', animations:'disabled', timeout:4000 });
      if (bytes?.length && bytes.length <= 20 * 1024 * 1024) n.qa.rasterFallbackImage = `data:image/png;base64,${bytes.toString('base64')}`;
    } catch {}
  }
  try { await page.evaluate(() => document.querySelectorAll('[data-sitemirror-figma-fallback]').forEach(el => el.removeAttribute('data-sitemirror-figma-fallback'))); } catch {}
  const projectId = String(context.projectId);
  const route = canonicalRoute(context.route || raw.route || '/');
  const screenContext = {
    route,
    viewport: context.viewport,
    theme: context.theme || 'default',
    state: context.state || 'default',
  };
  const screenId = screenCaptureId({ projectId, ...screenContext });
  const decorate = (node, parentIdentity = null, ordinal = 0) => {
    const identity = node.source?.sourceIdentity || { tag: node.source?.tag || node.kind, semanticPath: `${parentIdentity?.semanticPath || 'root'}>${node.kind}:${ordinal}` };
    if (!identity.semanticPath) identity.semanticPath = `${parentIdentity?.semanticPath || 'root'}>${identity.tag || node.kind}:${ordinal}`;
    node.captureId = nodeCaptureId({ projectId, screenContext, sourceIdentity: identity });
    const semantic = { kind:node.kind, source:identity, layout:node.layout?.web, media:node.media?.type || null, childKinds:(node.children || []).map(c => c.kind) };
    const content = { ...semantic, text:node.text?.characters || null, paints:node.paints, geometry:node.geometry, borders:node.borders, effects:node.effects };
    node.structuralHash = sha256Hex(stableStringify(semantic));
    node.contentHash = sha256Hex(stableStringify(content));
    node.qa ||= {};
    node.qa.contentHash = node.contentHash;
    node.qa.structuralHash = node.structuralHash;
    (node.children || []).forEach((child, i) => decorate(child, identity, i));
    return node;
  };
  decorate(raw.root);
  return {
    captureId: screenId,
    route,
    sourceUrl: raw.url,
    title: raw.title,
    theme: context.theme || 'default',
    state: context.state || 'default',
    viewport: { width:Number(context.viewport?.width || 0), height:Number(context.viewport?.height || 0), dpr:Number(context.viewport?.dpr || 1) },
    documentHeight: raw.documentHeight,
    root: raw.root,
    cssVariables: raw.cssVariables || {},
    literals: raw.literals || [],
    diagnostics: raw.diagnostics || [],
    nodeCount: raw.nodeCount || 0,
  };
}

export function walkDesignNodes(screenOrNode, fn) {
  const root = screenOrNode?.root || screenOrNode;
  const walk = n => {
    if (!n) return;
    fn(n);
    for (const c of n.children || []) walk(c);
  };
  walk(root);
}

export function collectAssetUrls(screens) {
  const urls = new Set();
  for (const screen of screens || []) walkDesignNodes(screen, node => {
    for (const p of node.paints || []) if (p.url) urls.add(p.url);
    if (node.media?.url) urls.add(node.media.url);
    if (node.media?.poster) urls.add(node.media.poster);
    if (node.media?.fallbackImage) urls.add(node.media.fallbackImage);
    if (node.qa?.rasterFallbackImage) urls.add(node.qa.rasterFallbackImage);
  });
  return [...urls];
}
