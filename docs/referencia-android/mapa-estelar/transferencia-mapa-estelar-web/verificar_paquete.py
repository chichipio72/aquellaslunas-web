from pathlib import Path, PurePosixPath
import gzip, hashlib, json, sqlite3, struct

root=Path(__file__).resolve().parent
def sha(b):return hashlib.sha256(b).hexdigest()
def dimensions_jpeg(b):
    assert b[:2]==b'\xff\xd8'
    i=2
    while i<len(b):
        assert b[i]==255;i+=1
        while b[i]==255:i+=1
        marker=b[i];i+=1
        if marker in (0xD8,0xD9) or 0xD0<=marker<=0xD7:continue
        n=int.from_bytes(b[i:i+2],'big')
        if marker in (0xC0,0xC1,0xC2):return (int.from_bytes(b[i+5:i+7],'big'),int.from_bytes(b[i+3:i+5],'big'))
        i+=n
    raise AssertionError('JPEG sin dimensiones')
def verify():
    m=json.loads((root/'MANIFIESTO.json').read_text(encoding='utf-8'))
    expected={f['path'] for f in m['files']}
    actual={p.relative_to(root).as_posix() for p in root.rglob('*') if p.is_file()}
    assert actual==expected|{'MANIFIESTO.json'},'Faltantes o archivos adicionales'
    for f in m['files']:
        rel=PurePosixPath(f['path']);assert not rel.is_absolute() and '..' not in rel.parts
        p=root/rel;assert not p.is_symlink();b=p.read_bytes()
        assert len(b)==f['bytes'] and sha(b)==f['sha256'],f['path']
        if p.suffix=='.json':json.loads(b)
        if p.name.endswith('.json.gz'):json.loads(gzip.decompress(b))
    asset=root/'app/src/main/assets/star-map'
    db=sqlite3.connect((asset/'aquellas-lunas-stars-test-v1.sqlite').resolve().as_uri()+'?mode=ro',uri=True)
    assert db.execute('pragma integrity_check').fetchall()==[('ok',)]
    assert db.execute('pragma foreign_key_check').fetchall()==[]
    for table,count in [('stars',8406),('ordinary_points',8387),('constellations',88)]:
        assert db.execute('select count(*) from '+table).fetchone()[0]==count
    db.close()
    c=json.loads((asset/'constellations-modern-v1.json').read_text(encoding='utf-8'))
    assert len(c['constellations'])==88 and len(c['anchors'])==710
    assert sum(len(x['segments']) for x in c['constellations'])==695
    assert sha((asset/'constellations-modern-v1.json').read_bytes())==(asset/'constellations-modern-v1.sha256').read_text().strip()
    reg=json.loads((asset/'milky-way-registration-v1.json').read_text(encoding='utf-8'))
    b=(asset/'milky-way-diffuse-v1.webp').read_bytes()
    assert sha(b)==reg['textureSha256']
    assert b[:4]==b'RIFF' and b[8:12]==b'WEBP' and len(b)==int.from_bytes(b[4:8],'little')+8
    i=12;size=None
    while i<len(b):
        n=int.from_bytes(b[i+4:i+8],'little');tag=b[i:i+4];data=b[i+8:i+8+n]
        if tag==b'VP8L':
            assert data[0]==0x2f;bits=int.from_bytes(data[1:5],'little');size=((bits&0x3fff)+1,((bits>>14)&0x3fff)+1)
        if tag==b'VP8X':size=(int.from_bytes(data[4:7],'little')+1,int.from_bytes(data[7:10],'little')+1)
        i+=8+n+(n%2)
    assert size==(2048,1024),size
    photo=root/'tools/milky-way/sources/eso0932a.jpg'
    assert sha(photo.read_bytes())==reg['sourceSha256'] and dimensions_jpeg(photo.read_bytes())==(6000,3000)
    provenance=json.loads((root/'PROCEDENCIA.json').read_text(encoding='utf-8'))
    for f in provenance['copias_sin_modificar']:
        b=(root/f['paquete']).read_bytes();assert sha(b)==f['sha256'] and len(b)==f['bytes']
    coverage=json.loads((root/'COBERTURA-ESPECIFICACION.json').read_text(encoding='utf-8'))
    for e in coverage['archivos']:
        assert e['estado']=='incluido' and e['rutas']
        assert all((root/p).is_file() for p in e['rutas'])
    print(json.dumps(dict(status='OK',archivos=len(actual),bytes=sum(p.stat().st_size for p in root.rglob('*') if p.is_file()),
        sqlite='integrity_check y foreign_key_check OK',catalogo=[8406,8387,88],figuras=[88,695,710],
        textura=list(size),panorama=[6000,3000],sha256='Todos coinciden'),ensure_ascii=False))
if __name__=='__main__':verify()
