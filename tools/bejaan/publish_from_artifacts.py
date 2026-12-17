#!/usr/bin/env python3
"""Assemble the captured public Bejaan site and 26 recovered media files."""
import argparse
import json
import os
import re
import shutil
import zipfile
from pathlib import Path, PurePosixPath
from urllib.parse import urlsplit, unquote
from bs4 import BeautifulSoup

HOSTS = {"bejaanresorts.com", "www.bejaanresorts.com"}
CSS_RE = re.compile(r"url\(\s*(['\"]?)([^'\"\)]+)\1\s*\)", re.I)

def only_zip(folder, substring):
    matches = [p for p in Path(folder).rglob("*.zip") if substring in p.name.lower()]
    if len(matches) != 1:
        raise RuntimeError("Expected one matching ZIP in " + str(folder) + ": " + str(matches))
    return matches[0]

def unpack(archive, dest):
    count = 0
    with zipfile.ZipFile(archive) as z:
        for info in z.infolist():
            if info.is_dir():
                continue
            raw = PurePosixPath(info.filename)
            if raw.is_absolute() or ".." in raw.parts or "\\" in info.filename:
                raise RuntimeError("Unsafe ZIP path: " + info.filename)
            if raw.name in {"wp-config.php", ".env", "database.sql"}:
                continue
            out = dest.joinpath(*raw.parts)
            out.parent.mkdir(parents=True, exist_ok=True)
            with z.open(info) as src, out.open("wb") as dst:
                shutil.copyfileobj(src, dst, length=1048576)
            count += 1
    return count

def local_ref(ref, doc, root):
    if not isinstance(ref, str) or not ref or ref.startswith(("#", "data:", "blob:", "mailto:", "tel:", "javascript:")):
        return ref
    try:
        parsed = urlsplit(ref)
    except ValueError:
        return ref
    if parsed.scheme not in ("", "https", "http"):
        return ref
    if parsed.netloc and parsed.hostname not in HOSTS:
        return ref
    if not parsed.netloc and not ref.startswith("/"):
        return ref
    key = unquote(parsed.path).lstrip("/")
    if key.rstrip("/") == "contact-2":
        key = "contact/"
    file = root / key if key else root / "index.html"
    if file.is_dir() or (not file.exists() and (file / "index.html").is_file()):
        file = file / "index.html"
    if not file.is_file():
        return ref
    return os.path.relpath(file, doc.parent).replace(os.sep, "/") + (("#" + parsed.fragment) if parsed.fragment else "")

def fix_css(text, doc, root):
    return CSS_RE.sub(lambda m: "url(" + m.group(1) + local_ref(m.group(2).strip(), doc, root) + m.group(1) + ")", text)

def fix_html(doc, root):
    soup = BeautifulSoup(doc.read_text(encoding="utf-8"), "html.parser")
    touched = 0
    for tag in soup.find_all(True):
        for attr in ("href", "src", "poster", "data-src", "data-lazy-src", "data-bg", "data-background"):
            if not isinstance(tag.get(attr), str):
                continue
            if tag.name == "link" and set(tag.get("rel", [])) & {"canonical", "alternate"}:
                continue
            original = tag[attr]
            tag[attr] = local_ref(original, doc, root)
            touched += tag[attr] != original
        for attr in ("srcset", "data-srcset", "data-lazy-srcset"):
            if not isinstance(tag.get(attr), str):
                continue
            entries = []
            for component in tag[attr].split(","):
                parts = component.strip().split()
                if parts:
                    entries.append(" ".join([local_ref(parts[0], doc, root)] + parts[1:]))
            tag[attr] = ", ".join(entries)
        if isinstance(tag.get("style"), str):
            tag["style"] = fix_css(tag["style"], doc, root)
        if isinstance(tag.get("data-settings"), str):
            try:
                settings = json.loads(tag["data-settings"])
                def convert(obj):
                    if isinstance(obj, list):
                        return [convert(item) for item in obj]
                    if isinstance(obj, dict):
                        return {k: convert(v) for k, v in obj.items()}
                    if isinstance(obj, str):
                        return local_ref(obj, doc, root)
                    return obj
                tag["data-settings"] = json.dumps(convert(settings), ensure_ascii=False)
            except (ValueError, TypeError):
                pass
    for style in soup.find_all("style"):
        if style.string:
            style.string.replace_with(fix_css(str(style.string), doc, root))
    doc.write_text("<!DOCTYPE html>\n" + str(soup), encoding="utf-8")
    return touched

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--base", required=True, type=Path)
    parser.add_argument("--media", required=True, type=Path)
    parser.add_argument("--output", required=True, type=Path)
    a = parser.parse_args()
    dst = a.output.resolve()
    if dst.name != "bejaan-resorts" or not dst.is_relative_to(Path.cwd()):
        raise RuntimeError("Destination must be bejaan-resorts under the checkout.")
    if dst.exists():
        shutil.rmtree(dst)
    dst.mkdir()
    baseline = only_zip(a.base, "frontend")
    recovered = only_zip(a.media, "missing-media")
    unpack(baseline, dst)
    root = dst / "site"
    assert (root / "index.html").is_file(), "Source archive missing site/index.html"
    unpack(recovered, root)
    pages = list(root.rglob("*.html"))
    assert len(pages) >= 23, "Expected at least 23 captured pages"
    fixed = sum(fix_html(p, root) for p in pages)
    for css in root.rglob("*.css"):
        try:
            original = css.read_text(encoding="utf-8")
            updated = fix_css(original, css, root)
            if updated != original:
                css.write_text(updated, encoding="utf-8")
        except UnicodeDecodeError:
            pass
    qa = dst / "QA"
    qa.mkdir()
    for name in ("capture-report.json", "pages.txt"):
        p = dst / name
        if p.exists():
            p.rename(qa / name)
    report_path = root / "EXTRA-MEDIA-REPORT.json"
    if report_path.exists():
        report_path.rename(qa / "EXTRA-MEDIA-REPORT.json")
    media_report = json.loads((qa / "EXTRA-MEDIA-REPORT.json").read_text())
    assert media_report.get("success", 0) >= 26 and media_report.get("failed", 1) == 0, "Missing media recovery incomplete"
    report = {
      "pages": len(pages),
      "css_files": len(list(root.rglob("*.css"))),
      "videos": len(list(root.rglob("*.mp4"))),
      "all_site_files": sum(1 for p in root.rglob("*") if p.is_file()),
      "recovered_media": media_report["success"],
      "rewritten_html_links": fixed,
      "original_capture_run": 50000444075,
      "missing_media_run": 50023805634,
      "limitation": "Static public frontend, not WordPress backend or verified pixel-perfect interactive copy."
    }
    assert report["videos"] >= 5, "Expected at least five recovered videos"
    (qa / "GIT-PUBLISH-REPORT.json").write_text(json.dumps(report, indent=2), encoding="utf-8")
    (dst / "README.md").write_text(
      "# Bejaan Resorts V2 public frontend\n\n"
      "Captured HTML/CSS/JS/images/fonts/videos for 23 public pages.\n\n"
      "To preview: change directory into bejaan-resorts/site, run python -m http.server 8080, "
      "and open http://127.0.0.1:8080/ .\n\n"
      "Media files are stored via Git LFS. Install Git LFS before cloning.\n\n"
      "Not an editable WordPress theme or database backup. Original capture errors "
      "and media reports are in QA/. Exact Elementor animations, forms and popup behavior "
      "have not passed visual end-to-end QA.\n",
      encoding="utf-8"
    )
    print("GIT PUBLICATION QA", json.dumps(report), flush=True)

if __name__ == "__main__":
    main()
