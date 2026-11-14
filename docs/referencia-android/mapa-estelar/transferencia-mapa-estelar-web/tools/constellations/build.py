"""Reproducible Modern 26.3 adaptation. Reads SQLite immutably; never opens MariaDB.
Vendored inputs permit offline regeneration; output is a separately licensed asset.
"""
import argparse
import hashlib
import json
import math
import sqlite3
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SOURCE = Path(__file__).parent / 'sources'
CATALOG_SHA = 'afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072'
UPSTREAM_SHA = '1f2f5ffd6c9e25a7d0dcfdbf1f756e2db03dd3b8ed4ec016a2839b09f6b0fe1e'
URL = 'https://raw.githubusercontent.com/Stellarium/stellarium/v26.3/skycultures/modern/'

def digest(data):
    return hashlib.sha256(data).hexdigest()

def build(catalog):
    assert digest(catalog.read_bytes()) == CATALOG_SHA
    raw = (SOURCE / 'index.json').read_bytes()
    assert digest(raw) == UPSTREAM_SHA
    source = json.loads(raw)
    overrides = json.loads((SOURCE / 'external-anchors.json').read_text(encoding='utf-8'))
    for hip, record in overrides.items():
        assert record['geometric_only'] is True
        assert digest((SOURCE / f'HIP-{hip}-SIMBAD.txt').read_bytes()) == record['evidence_sha256']
    db = sqlite3.connect(catalog.resolve().as_uri() + '?mode=ro&immutable=1', uri=True)
    db.row_factory = sqlite3.Row
    stars = {r['id']: dict(r) for r in db.execute('SELECT * FROM stars')}
    hips = {}
    for r in db.execute("SELECT star_id,value FROM labels WHERE kind='HIP'"):
        h = int(r['value'])
        assert h not in hips, f'Ambiguous HIP {h}'
        hips[h] = r['star_id']
    names = {r['iau_code']: r['name_es'] for r in db.execute('SELECT * FROM constellations')}
    latin = {r['iau_code']: r['name_latin'] for r in db.execute('SELECT * FROM constellations')}
    db.close()
    needed = {h for c in source['constellations'] for line in c['lines'] for h in line}
    assert len(needed) == 710 and needed - hips.keys() == {30665, 33165}
    anchors = []
    for h in sorted(needed):
        if h in hips:
            original = stars[hips[h]]
            rendered = stars[original['render_id']]
            a = dict(hip=h, canonical_star_id=original['id'], render_star_id=rendered['id'],
                     ra_deg=rendered['ra_deg'], dec_deg=rendered['dec_deg'],
                     position_source=rendered['position_source'],
                     epoch='J2016.0' if rendered['position_source'] == 'Gaia DR3' else 'FK5/J2000.0')
        else:
            a = dict(hip=h, canonical_star_id=None, render_star_id=None, **overrides[str(h)])
        anchors.append(a)
    by_hip = {a['hip']: a for a in anchors}
    figures = []
    for c in source['constellations']:
        code = c['id'].split()[-1]
        segments = [list(pair) for line in c['lines'] for pair in zip(line, line[1:])]
        unique = sorted({h for pair in segments for h in pair})
        # A fixed spherical centroid, never a screen-space displacement.
        xyz = [0.0, 0.0, 0.0]
        for h in unique:
            a = by_hip[h]; ra = math.radians(a['ra_deg']); dec = math.radians(a['dec_deg'])
            for i, v in enumerate((math.cos(dec)*math.cos(ra), math.cos(dec)*math.sin(ra), math.sin(dec))):
                xyz[i] += v
        ra = math.degrees(math.atan2(xyz[1], xyz[0])) % 360
        dec = math.degrees(math.atan2(xyz[2], math.hypot(xyz[0], xyz[1])))
        figures.append(dict(iau_code=code, name_es=names[code], name_latin=latin[code], label_ra_deg=ra,
                            label_dec_deg=dec, segments=segments))
    figures.sort(key=lambda c: c['iau_code'])
    assert len(figures) == 88 and sum(len(c['segments']) for c in figures) == 695
    pairs = [tuple(sorted(p)) for c in figures for p in c['segments']]
    assert len(set(pairs)) == 695 and all(a != b for a, b in pairs)
    assert {a['hip'] for a in anchors if a['canonical_star_id'] != a['render_star_id']} == {9487, 71795, 72105}
    document = dict(metadata=dict(version='modern-26.3-al-v1', version_date='2026-11-08',
        source=URL+'index.json', source_sha256=UPSTREAM_SHA, catalog_sha256=CATALOG_SHA,
        author="Stellarium's team", license='CC-BY-SA-4.0',
        license_url='https://creativecommons.org/licenses/by-sa/4.0/',
        adaptation='Extracted constellation segments; linked to Aquellas Lunas / ChichipiosBlog canonical IDs and render proxies; added two geometric-only anchors and spherical label centroids. No illustrations, boundaries or asterisms.',
        external_anchors_sha256=digest((SOURCE/'external-anchors.json').read_bytes()),
        upstream_description_sha256=digest((SOURCE/'description.md').read_bytes()),
        label_method='Unit-vector centroid of unique figure anchors; display only name_latin from the stellar catalog; IAU codes retained internally.'),
        anchors=anchors, constellations=figures)
    return (json.dumps(document, ensure_ascii=False, indent=2, sort_keys=True)+'\n').encode('utf-8')

if __name__ == '__main__':
    p = argparse.ArgumentParser()
    p.add_argument('--catalog', type=Path, default=ROOT/'app/src/main/assets/star-map/aquellas-lunas-stars-test-v1.sqlite')
    p.add_argument('--out', type=Path, default=ROOT/'app/src/main/assets/star-map/constellations-modern-v1.json')
    p.add_argument('--check', action='store_true', help='Verify reproducibility without writing')
    a = p.parse_args(); data = build(a.catalog)
    checksum = (digest(data)+'\n').encode('ascii')
    if a.check:
        assert a.out.read_bytes() == data
        assert a.out.with_suffix('.sha256').read_bytes() == checksum
    else:
        a.out.parent.mkdir(parents=True, exist_ok=True)
        a.out.write_bytes(data); a.out.with_suffix('.sha256').write_bytes(checksum)
    print(f'88 constellations, 695 segments, 710 anchors (708 canonical + 2 geometric), {len(data)} bytes, SHA256 {digest(data)}')
