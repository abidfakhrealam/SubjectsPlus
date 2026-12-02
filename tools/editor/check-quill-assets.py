#!/usr/bin/env python3
"""Fail-closed integrity check for locally supplied Quill assets."""
from pathlib import Path
import hashlib, json, sys
root=Path(__file__).resolve().parents[2]
folder=root/'assets/vendor/quill'
try:
    manifest=json.loads((folder/'integrity.json').read_text(encoding='utf-8'))
    assert manifest['schema']==1
    assert set(manifest['files'])=={'quill.js','quill.snow.css'}
    for name, expected in manifest['files'].items():
        assert isinstance(expected,str) and len(expected)==64 and all(c in '0123456789abcdef' for c in expected)
        actual=hashlib.sha256((folder/name).read_bytes()).hexdigest()
        assert actual==expected, name+' checksum mismatch'
        print(name,actual)
except (OSError, ValueError, KeyError, AssertionError, TypeError) as exc:
    print('Quill pilot disabled: integrity verification failed:',exc,file=sys.stderr)
    sys.exit(1)
print('Local assets match their installation manifest; publisher provenance still requires independent review.')
