#!/usr/bin/env python3
"""CycloneDX 1.5 SBOM of what a SubjectsPlus release ships: PHP packages (composer.lock) and the
JavaScript/CSS libraries bundled in assets/. Usage: sbom.py VERSION COMMIT"""
import json, sys, uuid, datetime, pathlib
root = pathlib.Path(__file__).resolve().parents[1]
version, commit = sys.argv[1], sys.argv[2]
lock = json.loads((root / 'composer.lock').read_text())
comps = []
for p in lock.get('packages', []):
    v = p['version'].lstrip('v')
    comps.append({'type': 'library', 'bom-ref': f"pkg:composer/{p['name']}@{v}", 'name': p['name'], 'version': v,
                  'purl': f"pkg:composer/{p['name']}@{v}", 'licenses': [{'license': {'id': l}} for l in p.get('license', [])],
                  'scope': 'required'})
bundled = [  # name, version, licence, path (versions read from the files' banners)
    ('jquery', '3.7.1', 'MIT', 'assets/jquery/jquery-3.7.1.min.js'),
    ('jquery-migrate', '3.5.2', 'MIT', 'assets/jquery/jquery-migrate-3.5.2.min.js'),
    ('jquery-ui', '1.13.3', 'MIT', 'assets/jquery/jquery-ui-1.13.3.min.js'),
    ('datatables', '1.13.11', 'MIT', 'assets/jquery/datatables-1.13.11'),
    ('jquery-colorbox', '1.3.32', 'MIT', 'assets/jquery/jquery.colorbox-min.js'),
    ('select2', '3.5.1', 'Apache-2.0', 'assets/js/select2'),
    ('quill', '2.0.3', 'BSD-3-Clause', 'assets/vendor/quill/quill.js'),
    ('purecss', '0.5.0', 'BSD-3-Clause', 'assets/css/shared/pure-min.css'),
    ('font-awesome', '4.4.0', 'OFL-1.1 AND MIT', 'assets/css/shared/font-awesome.min.css'),
]
for n, v, lic, path in bundled:
    if (root / path).exists():
        comps.append({'type': 'library', 'bom-ref': f'pkg:npm/{n}@{v}', 'name': n, 'version': v, 'purl': f'pkg:npm/{n}@{v}',
                      'licenses': [{'expression': lic}], 'scope': 'required', 'properties': [{'name': 'subjectsplus:path', 'value': path}]})
bom = {'bomFormat': 'CycloneDX', 'specVersion': '1.5', 'serialNumber': f'urn:uuid:{uuid.uuid4()}', 'version': 1,
       'metadata': {'timestamp': datetime.datetime.now(datetime.timezone.utc).replace(microsecond=0).isoformat(),
                    'component': {'type': 'application', 'bom-ref': f'subjectsplus@{version}', 'name': 'SubjectsPlus', 'version': version,
                                  'licenses': [{'license': {'id': 'GPL-2.0-or-later'}}], 'properties': [{'name': 'git:commit', 'value': commit}]}},
       'components': comps,
       'dependencies': [{'ref': f'subjectsplus@{version}', 'dependsOn': [c['bom-ref'] for c in comps]}]}
print(json.dumps(bom, indent=1))
