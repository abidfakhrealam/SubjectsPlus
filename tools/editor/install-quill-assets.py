#!/usr/bin/env python3
"""Install independently obtained, pinned Quill 2 browser assets. No network calls."""
import argparse, hashlib, pathlib, shutil, sys
p=argparse.ArgumentParser(description=__doc__)
p.add_argument('--js',required=True,type=pathlib.Path)
p.add_argument('--css',required=True,type=pathlib.Path)
p.add_argument('--js-sha256',required=True)
p.add_argument('--css-sha256',required=True)
a=p.parse_args()
files=((a.js,a.js_sha256,'quill.js'),(a.css,a.css_sha256,'quill.snow.css'))
for path,expected,name in files:
    if not path.is_file(): p.error(f'{name}: file not found')
    if len(expected)!=64 or any(c not in '0123456789abcdefABCDEF' for c in expected): p.error(f'{name}: invalid SHA-256')
    actual=hashlib.sha256(path.read_bytes()).hexdigest()
    if actual.lower()!=expected.lower(): p.error(f'{name}: SHA-256 mismatch')
    if path.stat().st_size<1000: p.error(f'{name}: unexpectedly small file')
dest=pathlib.Path(__file__).resolve().parents[2]/'assets/vendor/quill'
dest.mkdir(parents=True,exist_ok=True)
for path,expected,name in files:
    shutil.copyfile(path,dest/name)
    print(f'Installed {name} (SHA-256 {expected.lower()})')

# A local manifest binds the pilot to the exact independently supplied asset bytes.
manifest = {'schema': 1, 'files': {name: expected.lower() for _, expected, name in files}}
(dest/'integrity.json').write_text(__import__('json').dumps(manifest, indent=2) + '\n', encoding='utf-8')
print('Wrote integrity.json; validate publisher provenance separately before activation')
