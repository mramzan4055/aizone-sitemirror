import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const id = String(process.argv[2] || '').trim();
if (!id || id === 'FIGMA_PLUGIN_ID_HERE' || id.length > 200 || /[\u0000-\u001f]/.test(id)) {
  console.error('Usage: node prepare-manifest.mjs <Figma-assigned-plugin-id>');
  process.exit(1);
}
const templatePath = path.join(here, 'manifest.template.json');
const outPath = path.join(here, 'manifest.json');
const manifest = JSON.parse(fs.readFileSync(templatePath, 'utf8'));
manifest.id = id;
fs.writeFileSync(outPath, `${JSON.stringify(manifest, null, 2)}\n`);
console.log(`Created ${outPath}`);
console.log('Now use Figma Desktop -> Plugins -> Development -> Import plugin from manifest.');
