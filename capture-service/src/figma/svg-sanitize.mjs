import { load } from 'cheerio';

const SAFE_DATA = /^data:image\/(?:png|jpe?g|gif|webp|avif|svg\+xml);/i;
const UNSAFE_URL = /^\s*(?:javascript:|vbscript:|data:text\/html)/i;

/** Parsed allow-list SVG sanitizer for the Figma import path. */
export function sanitizeSvg(svg, { maxBytes = 2 * 1024 * 1024, maxNodes = 10000 } = {}) {
  const input = String(svg || '');
  if (!input.trim().startsWith('<') || Buffer.byteLength(input) > maxBytes) throw new Error('SVG rejected by size/format policy.');
  const $ = load(input, { xmlMode: true, decodeEntities: false });
  const root = $('svg').first();
  if (!root.length) throw new Error('SVG root element missing.');
  const all = $('*').toArray();
  if (all.length > maxNodes) throw new Error('SVG node limit exceeded.');
  $('script,foreignObject,iframe,object,embed,audio,video').remove();
  $('*').each((_, el) => {
    const node = $(el);
    for (const [name, valueRaw] of Object.entries(el.attribs || {})) {
      const value = String(valueRaw || '');
      if (/^on/i.test(name) || name.toLowerCase() === 'style' && /(?:url\s*\(\s*['"]?https?:|expression\s*\()/i.test(value)) {
        node.removeAttr(name);
        continue;
      }
      if (['href','xlink:href','src'].includes(name.toLowerCase())) {
        const v = value.trim();
        if (UNSAFE_URL.test(v) || (/^https?:/i.test(v)) || (/^data:/i.test(v) && !SAFE_DATA.test(v))) node.removeAttr(name);
      }
      if (name.toLowerCase() === 'style' && /url\s*\(/i.test(value)) {
        const cleaned = value.replace(/url\s*\(\s*(['"]?)(?:https?:|javascript:|data:text\/html)[^)]*\)/gi, 'none');
        node.attr(name, cleaned);
      }
    }
  });
  return $.xml(root);
}
