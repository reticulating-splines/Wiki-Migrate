#!/usr/bin/env python3
"""Shrink a local site's uploads in place (runs on the host, needs Ghostscript).

  shrink.py pdfs   <uploads_dir> <manifest.json>
      PDFs over 1 MB whose images are finer than screen resolution are rewritten
      with Ghostscript (images to 150 dpi, black-and-white scans to 300 dpi).
      The result is kept only if it is at least 25% smaller and has the same page
      count. Fillable forms and encrypted PDFs are left alone. The manifest
      remembers each file's size after processing, so re-runs skip it.

  shrink.py dedupe <uploads_dir>
      Identical files (64 KB and up) become hard links to one copy, so every
      address keeps working but the bytes are stored once (tar keeps the links).
"""
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys

MB = 1024 * 1024


def run(cmd, timeout=600):
    return subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)


def pdf_info(path):
    out = run(['pdfinfo', path], 60).stdout
    pages = re.search(r'^Pages:\s+(\d+)', out, re.M)
    return {
        'pages': int(pages.group(1)) if pages else 0,
        'form': bool(re.search(r'^Form:\s+AcroForm', out, re.M)),
        'encrypted': bool(re.search(r'^Encrypted:\s+yes', out, re.M)),
    }


def max_image_ppi(path):
    best = 0
    for line in run(['pdfimages', '-list', path], 120).stdout.splitlines()[2:]:
        cols = line.split()
        if len(cols) > 13 and cols[12].isdigit():
            best = max(best, int(cols[12]), int(cols[13]) if cols[13].isdigit() else 0)
    return best


def pdfs(uploads, manifest_file):
    gs = shutil.which('gs')
    if not gs:
        sys.exit('shrink.py: Ghostscript (gs) is not installed; run: brew install ghostscript')
    manifest = json.load(open(manifest_file)) if os.path.exists(manifest_file) else {}
    before = after = done = 0
    for root, _, files in os.walk(uploads):
        for name in sorted(files):
            if not name.lower().endswith('.pdf'):
                continue
            path = os.path.join(root, name)
            rel = os.path.relpath(path, uploads)
            if os.path.islink(path):
                continue
            size = os.path.getsize(path)
            if size < MB or manifest.get(rel) == size:
                continue
            manifest[rel] = size
            try:
                info = pdf_info(path)
                if not info['pages'] or info['form'] or info['encrypted'] or max_image_ppi(path) <= 200:
                    continue
                tmp = path + '.shrink'
                res = run([gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite',
                           '-dCompatibilityLevel=1.5', '-dPDFSETTINGS=/ebook',
                           '-dMonoImageResolution=300', '-dDetectDuplicateImages=true',
                           '-sOutputFile=' + tmp, path])
            except subprocess.TimeoutExpired:
                print(f'  timed out, left as is: {rel}')
                continue
            ok = res.returncode == 0 and os.path.exists(tmp)
            new = os.path.getsize(tmp) if ok else 0
            if ok and 0 < new <= 0.75 * size and pdf_info(tmp)['pages'] == info['pages']:
                os.replace(tmp, path)
                manifest[rel] = new
                before += size
                after += new
                done += 1
                print(f'  {size / MB:5.1f} MB -> {new / MB:4.1f} MB  {rel}')
            elif os.path.exists(tmp):
                os.remove(tmp)
            json.dump(manifest, open(manifest_file, 'w'), indent=0)
    json.dump(manifest, open(manifest_file, 'w'), indent=0)
    print(f'PDFs: {done} shrunk, {before / MB:.0f} MB -> {after / MB:.0f} MB.')


def dedupe(uploads):
    by_size = {}
    for root, _, files in os.walk(uploads):
        for name in files:
            path = os.path.join(root, name)
            if os.path.islink(path) or name.endswith(('.shrink', '.opt')):
                continue
            st = os.stat(path)
            if st.st_size >= 64 * 1024:
                by_size.setdefault(st.st_size, []).append(path)
    saved = linked = 0
    for size, paths in by_size.items():
        if len(paths) < 2:
            continue
        groups = {}
        for p in paths:
            groups.setdefault(hashlib.md5(open(p, 'rb').read()).hexdigest(), []).append(p)
        for same in groups.values():
            same.sort()
            keep = same[0]
            ino = os.stat(keep).st_ino
            for p in same[1:]:
                if os.stat(p).st_ino == ino:
                    continue
                tmp = p + '.link'
                os.link(keep, tmp)
                os.replace(tmp, p)
                saved += size
                linked += 1
    print(f'Duplicates: {linked} files now share a copy, {saved / MB:.0f} MB saved.')


if __name__ == '__main__':
    if len(sys.argv) >= 4 and sys.argv[1] == 'pdfs':
        pdfs(sys.argv[2], sys.argv[3])
    elif len(sys.argv) >= 3 and sys.argv[1] == 'dedupe':
        dedupe(sys.argv[2])
    else:
        sys.exit(__doc__)
