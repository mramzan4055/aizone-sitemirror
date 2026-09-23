"""Build the downloadable source without secrets, runtime data, or recursive ZIPs."""
from pathlib import Path
import zipfile
root=Path(__file__).resolve().parents[1]
target=root/'public/downloads/AiZone-SiteMirror-Source.zip'
target.parent.mkdir(parents=True,exist_ok=True)
excluded={'node_modules','.git','.sites-runtime','.wrangler','.next','.vinext','dist','data','test-output','outputs','work','downloads','__pycache__','.agents','.codex'}
with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as archive:
    for p in sorted(root.rglob('*')):
        rel=p.relative_to(root)
        if not p.is_file() or any(part in excluded for part in rel.parts):continue
        if p.name.startswith('.env') and p.name!='.env.example':continue
        if p.name in {'.dev.vars','.DS_Store'} or p.suffix in {'.pem','.tsbuildinfo'}:continue
        archive.write(p,Path('AiZone-SiteMirror')/rel)
print(target)
print(f'{target.stat().st_size:,} bytes')
