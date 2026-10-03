// Conservative formatter for exported source files.
// It only inserts whitespace around structural block elements, never inside text runs or
// raw script/style/pre/textarea contents. This keeps the rendered DOM stable while avoiding
// the old one-line HTML output that was painful to edit by hand.
const RAW = /<(script|style|pre|textarea)\b[^>]*>[\s\S]*?<\/\1\s*>/gi;
const BLOCK = '(?:html|head|body|header|main|footer|section|article|nav|aside|div|ul|ol|li|table|thead|tbody|tfoot|tr|form|fieldset|details|figure)';
const START = new RegExp(`(?<!^)\\s*(<${BLOCK}\\b[^>]*>)`, 'gi');
const END = new RegExp(`(<\\/${BLOCK}\\s*>)\\s*`, 'gi');

export function formatHtmlReadable(input) {
  const raw = [];
  let html = String(input || '').replace(RAW, value => {
    const token = `__SITEMIRROR_RAW_${raw.length}__`;
    raw.push(value);
    return token;
  });
  html = html
    .replace(/(<!doctype[^>]*>)\s*/i, '$1\n')
    .replace(START, '\n$1')
    .replace(END, '$1\n')
    .replace(/\n[ \t]*\n+/g, '\n')
    .trim();
  for (let i = 0; i < raw.length; i++) html = html.replace(`__SITEMIRROR_RAW_${i}__`, raw[i]);
  return html + '\n';
}
