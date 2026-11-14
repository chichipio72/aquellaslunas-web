#!/usr/bin/env python3
"""Standalone test catalog. Run on mini; reads ChichipiosBlog, writes only --out.

No third-party Python packages, source DB mutations, Android integration or network
photometry lookups. A frozen, credential-free snapshot permits offline rebuilding.
"""
import argparse
import csv
import gzip
import hashlib
from html.parser import HTMLParser
import json
import math
from pathlib import Path
import shlex
import sqlite3
import subprocess
import sys

VERSION = 'android-stars-test-v1'
ROOT = Path(__file__).resolve().parent
TCRB_REF = 'https://doi.org/10.1093/mnras/stad735'
UNALLAMACHA_REF = 'https://simbad.cds.unistra.fr/simbad/sim-id?Ident=HD+155985'


def canonical(value):
    return json.dumps(value, ensure_ascii=False, sort_keys=True, separators=(',', ':'), allow_nan=False).encode()


def digest(data):
    return hashlib.sha256(data).hexdigest()


class Wgsn(HTMLParser):
    def __init__(self):
        super().__init__()
        self.cells, self.cell, self.result = [], None, None

    def handle_starttag(self, tag, attrs):
        if tag == 'tr':
            self.cells = []
        if tag in ('td', 'th'):
            self.cell = []

    def handle_data(self, data):
        if self.cell is not None:
            self.cell.append(data)

    def handle_endtag(self, tag):
        if tag in ('td', 'th') and self.cell is not None:
            self.cells.append(''.join(self.cell).strip())
            self.cell = None
        if tag == 'tr' and self.cells and self.cells[0] == 'Uñallamacha':
            self.result = self.cells


def export_source(project):
    env = {}
    for line in (project / '.env').read_text().splitlines():
        line = line.strip()
        if not line or line.startswith('#'):
            continue
        key, value = line.removeprefix('export ').split('=', 1)
        if key.strip().startswith('DB_'):
            parts = shlex.split(value, comments=True)
            if len(parts) != 1:
                raise ValueError('Unsupported DB configuration syntax')
            env[key.strip()] = parts[0]
    args = ['docker', 'exec', '-i', '-e', 'APP_ENV=development']
    for key, value in env.items():
        args += ['-e', key + '=' + value]
    args += ['baul-web', 'php']
    # Never print args: they contain the process-local DB credentials.
    result = subprocess.run(args, input=(ROOT / 'export.php').read_bytes(), capture_output=True)
    if result.returncode:
        raise RuntimeError('Read-only export failed; no credentials or PDO details logged')
    data = json.loads(result.stdout)
    wgsn_file = project / 'data/astronomia/IAU-WGSN-CSN.html'
    parser = Wgsn()
    parser.feed(wgsn_file.read_text())
    if parser.result is None or len(parser.result) != 16:
        raise ValueError('WGSN Uñallamacha row missing or changed')
    data['unallamacha_wgsn'] = {'row': parser.result, 'file_sha256': digest(wgsn_file.read_bytes()),
                                'v_band_verification': UNALLAMACHA_REF,
                                'v_bibcode': '2000A&A...355L..27H', 'v_error_mag': 0.010}
    # BSC photometry qualifiers were not all retained in MariaDB. Preserve the
    # matching local snapshot flags, but require the raw V to agree before use.
    bsc_file = project / 'data/astronomia/Estrellas.tsv'
    lines = [line for line in bsc_file.read_text().splitlines() if line and not line.startswith('#')]
    reader = csv.DictReader(lines, delimiter=';')
    flags = {}
    for row in reader:
        hr = row.get('HR', '').strip()
        if hr.isdigit():
            flags[hr] = {key: row.get(key, '').strip() for key in ('Vmag', 'n_Vmag', 'u_Vmag', 'u_B-V')}
    data['bsc_photometry_flags'] = flags
    data['source_file_hashes'] = {'Estrellas.tsv': digest(bsc_file.read_bytes()),
        'Database.php': digest((project / 'public/includes/Database.php').read_bytes())}
    return data


SCHEMA = '''
PRAGMA foreign_keys=ON;
PRAGMA user_version=1;
CREATE TABLE metadata(key TEXT PRIMARY KEY,value TEXT NOT NULL) WITHOUT ROWID;
CREATE TABLE constellations(id INTEGER PRIMARY KEY,iau_code TEXT NOT NULL UNIQUE,name_es TEXT NOT NULL,name_latin TEXT NOT NULL);
CREATE TABLE stars(
 id INTEGER PRIMARY KEY, name TEXT, ra_deg REAL NOT NULL CHECK(ra_deg>=0 AND ra_deg<360),
 dec_deg REAL NOT NULL CHECK(dec_deg BETWEEN -90 AND 90), position_source TEXT NOT NULL,
 constellation_id INTEGER NOT NULL REFERENCES constellations(id),
 catalog_v REAL, visual_magnitude REAL, magnitude_source TEXT NOT NULL, magnitude_kind TEXT NOT NULL,
 bv REAL, bp_rp REAL, color_source TEXT, spectral_type TEXT,
 is_special INTEGER NOT NULL CHECK(is_special IN (0,1)), ordinary_visible INTEGER NOT NULL CHECK(ordinary_visible IN (0,1)),
 render_id INTEGER REFERENCES stars(id), warnings TEXT NOT NULL,
 CHECK(is_special=0 OR ordinary_visible=0),
 CHECK(ordinary_visible=0 OR (visual_magnitude IS NOT NULL AND visual_magnitude<=6.5)));
CREATE TABLE labels(star_id INTEGER NOT NULL REFERENCES stars(id),kind TEXT NOT NULL,value TEXT NOT NULL,
 PRIMARY KEY(star_id,kind,value)) WITHOUT ROWID;
CREATE INDEX label_lookup ON labels(value);
CREATE TABLE variables(star_id INTEGER PRIMARY KEY REFERENCES stars(id),designation TEXT,type TEXT,
 mag_bright REAL,mag_faint REAL,band TEXT,source TEXT NOT NULL);
CREATE TABLE memberships(star_id INTEGER NOT NULL REFERENCES stars(id),system_id INTEGER NOT NULL,
 wds TEXT,component TEXT,source TEXT NOT NULL,PRIMARY KEY(star_id,system_id)) WITHOUT ROWID;
CREATE INDEX ordinary_stars ON stars(visual_magnitude) WHERE ordinary_visible=1;
CREATE VIEW ordinary_points AS SELECT * FROM stars WHERE ordinary_visible=1 AND render_id=id;
'''


def build(data, out):
    source_bytes = canonical(data)
    variables = {int(v['object_id']): v for v in data['variables']}
    hosts = {}
    for host in data['hosts']:
        hosts.setdefault(int(host['astronomy_star_id']), []).append(host)
    source_stars = {int(s['astronomy_star_id']): s for s in data['stars']}
    assert len(source_stars) == len(data['stars']), 'Duplicate canonical identity'
    selected, exclusions = {}, []
    wgsn = data['unallamacha_wgsn']['row']
    assert wgsn[2:4] == ['HD 155985', '84556'] and float(wgsn[15]) == 6.487
    for sid, s in source_stars.items():
        value, origin, kind = s['visual_magnitude'], s['visual_photometry_source'], 'catalog'
        warnings = list(filter(None, (s['quality_flags'] or '').split(',')))
        if value is None and sid == 49475:
            names = [n for n in data['names'] if n['astronomy_star_id'] == sid and n['name'] == 'Uñallamacha']
            assert len(names) == 1 and str(names[0]['source_hip']) == '84556'
            assert abs(s['ra_deg'] - float(wgsn[13])) < 1/3600
            assert abs(s['dec_deg'] - float(wgsn[14])) < 1/3600
            value, origin, kind = float(wgsn[15]), 'WGSN snapshot; SIMBAD V 2000A&A...355L..27H', 'catalog'
            warnings.append('near_v_limit')
        if value is None and sid in (49447, 49473):
            candidates = hosts.get(sid, [])
            assert len(candidates) == 1 and candidates[0]['v_magnitude'] is not None
            value, origin = candidates[0]['v_magnitude'], 'NASA PSCompPars:' + str(candidates[0]['id'])
        special = sid == 49473
        if value is None or (value > 6.5 and not special):
            continue
        catalog_v = s['visual_magnitude']
        if sid in variables:
            warnings += ['variable_static_value_not_time_prediction', 'variable_representative_unverified']
        # A published quiescent mean, not the GCVS faint endpoint or a midpoint.
        if sid == 38528:
            assert s['hr'] == '5958' and variables[sid]['preferred_variable_type'] == 'NR'
            value, origin, kind = 9.8, TCRB_REF, 'published_quiescent_mean'
            warnings.remove('variable_representative_unverified')
            warnings += ['historical_outburst_max_not_used', 'quiescent_mean_not_current_brightness']
        elif sid in variables:
            typ = variables[sid]['preferred_variable_type'] or ''
            if typ in ('N', 'NA', 'NB', 'NC', 'NR'):
                value, kind = None, 'unresolved_exceptional_variable'
                warnings.append('no_reliable_representative_v_do_not_draw')
        raw = data['bsc_photometry_flags'].get(s['hr'])
        if raw and catalog_v is not None:
            assert float(raw['Vmag']) == catalog_v, 'BSC snapshot/DB photometry mismatch'
            for flag in ('n_Vmag', 'u_Vmag', 'u_B-V'):
                if raw[flag]:
                    warnings.append('bsc_' + flag + ':' + raw[flag])
        bv = s['bv_color']
        if sid == 38528:
            # BSC B-V=0.1 is not established for the adopted quiescent state.
            bv = None
            warnings.append('bsc_color_not_verified_for_quiescent_state')
        # No unvalidated BP-RP -> B-V or RGB conversion. Keep BP-RP only as raw
        # supplementary photometry; NULL bv explicitly requests neutral display.
        bp_rp = s['bp_rp'] if bv is None else None
        if bv is None:
            warnings.append('neutral_color_no_validated_bv')
        row = dict(id=sid, name=s['preferred_name'], ra_deg=s['ra_deg'], dec_deg=s['dec_deg'],
                   position_source=s['position_source'], constellation_id=s['constellation_id'],
                   catalog_v=catalog_v, visual_magnitude=value, magnitude_source=origin, magnitude_kind=kind,
                   bv=bv, bp_rp=bp_rp, color_source=s['visual_photometry_source'] if bv is not None else None,
                   spectral_type=s['spectral_type'], is_special=int(special),
                   ordinary_visible=int(not special and value is not None and value <= 6.5),
                   render_id=sid, warnings=warnings)
        if special:
            row['warnings'].append('special_search_only_excluded_from_ordinary')
        if not special and (value is None or value > 6.5):
            # Proxima remains the ONLY above-cutoff star in the runtime table.
            # Keep the decision/evidence in metadata and the validation report.
            row['reason'] = 'representative_v_outside_cutoff' if value is not None else 'no_reliable_representative_v'
            exclusions.append(row)
            continue
        selected[sid] = row

    # Identity is NEVER merged. Display-only connected collision groups <=1 arcsec
    # avoid duplicate markers, even for mixed-epoch positions. This is an explicit
    # test rendering policy, NOT a match, physical-system or resolution claim.
    ordered = sorted((r for r in selected.values() if r['ordinary_visible']), key=lambda r:r['dec_deg'])
    parent = {r['id']:r['id'] for r in ordered}
    def find(sid):
        while parent[sid] != sid:
            parent[sid] = parent[parent[sid]]
            sid = parent[sid]
        return sid
    near_pairs = []
    for i, left in enumerate(ordered):
        for right in ordered[i+1:]:
            if right['dec_deg']-left['dec_deg'] > 1/3600:
                break
            da = math.radians((right['ra_deg']-left['ra_deg']+180)%360-180)
            dd = math.radians(right['dec_deg']-left['dec_deg'])
            hav = math.sin(dd/2)**2 + math.cos(math.radians(left['dec_deg']))*math.cos(math.radians(right['dec_deg']))*math.sin(da/2)**2
            sep = math.degrees(2*math.asin(min(1,math.sqrt(hav))))*3600
            if sep <= 1:
                parent[find(right['id'])] = find(left['id'])
                near_pairs.append({'ids':[left['id'],right['id']], 'separation_arcsec':sep})
    collisions = {}
    for row in ordered:
        collisions.setdefault(find(row['id']), []).append(row)
    collision_report = []
    for members in collisions.values():
        if len(members) < 2:
            continue
        representative = min(members, key=lambda r: (r['visual_magnitude'], r['id']))
        for member in members:
            member['render_id'] = representative['id']
            member['warnings'].append('display_collision_1arcsec_brightest_proxy_no_flux_sum')
        collision_report.append({'ids': sorted(r['id'] for r in members), 'render_id': representative['id'],
            'reason': 'display_collision_within_1arcsec; component_photometry_scope_not_proven'})

    component_claims = {}
    for member in data['members']:
        if member['object_id'] in selected and member['component_label']:
            component_claims.setdefault((member['system_id'],member['component_label']), []).append(member['object_id'])
    component_conflicts = []
    for (system, label), ids in component_claims.items():
        if len(ids) > 1:
            component_conflicts.append({'system_id':system,'component':label,'ids':ids})
            for sid in ids:
                selected[sid]['warnings'].append('source_system_component_label_shared_review')

    output = out / 'aquellas-lunas-stars-test-v1.sqlite'
    if output.exists():
        raise FileExistsError('Refusing to overwrite existing catalog; choose a new --out directory')
    db = sqlite3.connect(output)
    db.executescript(SCHEMA)
    db.executemany('INSERT INTO constellations VALUES(:id,:iau_code,:name_es,:name_latin)', data['constellations'])
    keys = list(next(iter(selected.values())))
    # Deferred self references allow canonical IDs in any order.
    db.execute('PRAGMA defer_foreign_keys=ON')
    for row in selected.values():
        stored = dict(row, warnings=json.dumps(sorted(set(row['warnings'])), ensure_ascii=False, separators=(',', ':')))
        db.execute('INSERT INTO stars VALUES(' + ','.join(':'+k for k in keys) + ')', stored)
    labels = set()
    for name in data['names']:
        if name['astronomy_star_id'] in selected:
            labels.add((name['astronomy_star_id'], 'name', name['name']))
            if name['source_hip'] is not None:
                labels.add((name['astronomy_star_id'], 'WGSN source HIP', str(name['source_hip'])))
            if name['source_designation']:
                labels.add((name['astronomy_star_id'], 'WGSN source designation', name['source_designation']))
    # Keep customary designations and cross-IDs, excluding redundant spelling
    # variants. Gaia identifiers remain TEXT to avoid loss in JSON/JS consumers.
    allowed = {'HR', 'HD', 'HIP', 'Gaia DR3', 'Bayer', 'Flamsteed', 'SAO', 'FK5', 'BSC designation'}
    for label in data['identifiers']:
        sid = label['astronomy_star_id']
        if sid in selected and label['identifier_catalog'] in allowed:
            labels.add((sid, label['identifier_catalog'], label['identifier_value']))
    db.executemany('INSERT INTO labels VALUES(?,?,?)', sorted(labels))
    for sid, v in variables.items():
        if sid in selected:
            db.execute('INSERT OR IGNORE INTO labels VALUES(?,?,?)',
                       (sid, 'variable designation', ' '.join((v['preferred_designation'] or '').split())))
            db.execute('INSERT INTO variables VALUES(?,?,?,?,?,?,?)', (sid, v['preferred_designation'],
                       v['preferred_variable_type'], v['mag_max'], v['mag_min'], v['mag_band'], v['source_preferred']))
    for member in data['members']:
        if member['object_id'] in selected:
            db.execute('INSERT INTO memberships VALUES(?,?,?,?,?)', (member['object_id'], member['system_id'],
                       member['wds_designation'], member['component_label'], member['source']))
    metadata = {'version': VERSION, 'catalog_timestamp_utc': data['extracted_at_utc'],
        'timestamp_policy':'Frozen source-extraction UTC time identifies this reproducible catalog generation',
        'source': data['source'],
        'source_snapshot_sha256': digest(source_bytes), 'generator_sha256': digest(Path(__file__).read_bytes()),
        'exporter_sha256': digest((ROOT/'export.php').read_bytes()),
        'selection': 'core catalog V<=6.5 + Chechia NASA + Unallamacha WGSN; exclude representative V>6.5; Proxima is the only special exception',
        'audited_exclusions':exclusions,
        'coordinates': 'Original source degrees; mixed Gaia J2016.0 / BSC FK5 J2000; NO propagation or epoch normalization',
        'color_policy': 'BSC Johnson B-V retained; missing B-V stays NULL/neutral. Supplementary bp_rp comes from accepted Gaia DR3, not B-V or RGB.',
        'collision_policy': 'Display-only <=1 arcsec connected groups: brightest component proxy, original coordinates/identities retained, no flux sums; not physical matching',
        'distribution': 'Experimental local artifact; no Android integration; source-specific redistribution terms require review before publication',
        'sources': [
            {'name':'ChichipiosBlog consolidated core', 'url':'https://chichipiosblog.com.ar/astronomia/estrellas/'},
            {'name':'Hoffleit & Warren, Bright Star Catalogue V/50 (1991)', 'url':'https://cdsarc.cds.unistra.fr/viz-bin/cat/V/50'},
            {'name':'ESA Gaia DR3 / DPAC; Gaia Collaboration 2016, 2023', 'url':'https://www.cosmos.esa.int/web/gaia/dr3'},
            {'name':'IAU/WGSN Catalog of Star Names', 'url':'https://exopla.net/iau-catalog-of-star-names/'},
            {'name':'NASA Exoplanet Archive PSCompPars', 'url':'https://exoplanetarchive.ipac.caltech.edu/'},
            {'name':'Samus et al. 2017, GCVS 5.1', 'url':'https://cdsarc.cds.unistra.fr/viz-bin/cat/B/gcvs'},
            {'name':'Washington Double Star Catalog, USNO', 'url':'https://www.astro.gsu.edu/wds/'},
            {'name':'Schaefer 2023, T CrB quiescent mean V=9.8', 'url':TCRB_REF},
            {'name':'SIMBAD/CDS, HD 155985, V=6.487', 'url':UNALLAMACHA_REF}],
        'source_catalog_versions': data['catalogs'], 'source_file_hashes': data['source_file_hashes'],
        'unallamacha_evidence': data['unallamacha_wgsn']}
    db.executemany('INSERT INTO metadata VALUES(?,?)', [(k, json.dumps(v, ensure_ascii=False)) for k,v in metadata.items()])
    db.commit()
    db.execute('VACUUM')
    integrity = db.execute('PRAGMA integrity_check').fetchall()
    fk = db.execute('PRAGMA foreign_key_check').fetchall()
    assert integrity == [('ok',)] and not fk
    assert db.execute('SELECT COUNT(*) FROM ordinary_points WHERE is_special=1 OR visual_magnitude>6.5').fetchone()[0] == 0
    assert db.execute('SELECT COUNT(*) FROM (SELECT ra_deg,dec_deg FROM ordinary_points GROUP BY 1,2 HAVING COUNT(*)>1)').fetchone()[0] == 0
    for sid, row in selected.items():
        assert row['ra_deg'] == source_stars[sid]['ra_deg'] and row['dec_deg'] == source_stars[sid]['dec_deg']
    assert [r['id'] for r in selected.values() if r['is_special']] == [49473]
    assert 38528 not in selected and next(r for r in exclusions if r['id']==38528)['visual_magnitude'] == 9.8
    assert selected[49447]['visual_magnitude'] == 6.45591 and selected[49475]['visual_magnitude'] == 6.487
    sample_ids = (35310,34930,49473,49447,38528,49475)
    excluded_by_id = {r['id']:r for r in exclusions}
    samples = [dict(selected[sid],included=True) if sid in selected else dict(excluded_by_id[sid],included=False) for sid in sample_ids]
    report = {'version':VERSION, 'stars':len(selected),
        'ordinary_identities':sum(r['ordinary_visible'] for r in selected.values()),
        'ordinary_points':db.execute('SELECT COUNT(*) FROM ordinary_points').fetchone()[0],
        'special':1, 'neutral_colors':sum(r['bv'] is None for r in selected.values()),
        'variables':db.execute('SELECT COUNT(*) FROM variables').fetchone()[0],
        'integrity_check':integrity, 'foreign_key_check':fk,
        'original_coordinates_exactly_preserved':True, 'sqlite_bytes':output.stat().st_size,
        'sqlite_sha256':digest(output.read_bytes()), 'samples':samples,
        'collision_groups':collision_report, 'near_pairs_1arcsec':near_pairs,
        'source_component_label_conflicts':component_conflicts, 'excluded_after_representative_v':exclusions,
        'decisions':{'Chechia':'NASA V=6.45591', 'Unallamacha':'WGSN/SIMBAD V=6.487',
                     'Proxima':'NASA V=11.01; only special, never ordinary',
                     'T CrB':'Published quiescent mean V=9.8; excluded from stars; catalog V=2 and audit retained in metadata'},
        'pending':['No variable light curves/epochs; non-exceptional variables retain static catalog V with warning',
                   'Coincident components use a brightest proxy, not a proven combined-system magnitude',
                   'Subpixel grouping at other angular scales depends on the future map zoom/resolution',
                   'NULL B-V requests neutral colour; no alternate-colour conversion adopted',
                   'Positions are deliberately unpropagated; constellations are copied, not recomputed']}
    db.close()
    (out/'validation.json').write_text(json.dumps(report, ensure_ascii=False, indent=2)+'\n', encoding='utf-8')
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--project', type=Path, default=Path('/srv/proyectos/baul'))
    parser.add_argument('--snapshot', type=Path, help='Offline reproducible input; otherwise read source DB')
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--export-only', action='store_true')
    args = parser.parse_args()
    args.out.mkdir(parents=True, exist_ok=True)
    if args.snapshot:
        data = json.loads(gzip.decompress(args.snapshot.read_bytes()))
    else:
        data = export_source(args.project)
        path = args.out/'source-snapshot.json.gz'
        if path.exists():
            raise FileExistsError('Snapshot already exists; choose a new --out directory')
        path.write_bytes(gzip.compress(canonical(data), mtime=0))
    if not args.export_only:
        report = build(data, args.out)
        print(json.dumps({k:report[k] for k in ('stars','ordinary_identities','ordinary_points','sqlite_bytes','neutral_colors')}, indent=2))


if __name__ == '__main__':
    main()
