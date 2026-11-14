"""Targeted FTPS deployment. Credentials only from the existing process environment."""
import os, ssl, ftplib, io, json, pathlib, hashlib, datetime, subprocess
root=pathlib.Path('/srv/proyectos/astronomia/web')
password=os.environ.get('ASTRONOMY_FTP_PASSWORD')
if not password:
    raise SystemExit('BLOCKED: ASTRONOMY_FTP_PASSWORD is not available in the publishing environment')
files=['content-data/android-usage-policy-default-v2.json','content-data/android-usage-catalog-v2.json','includes/android/usage-policy.php','android/v1/usage-policy.php','admin/android/usage-policy.php']
ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
ftp.connect('roma.servidoraweb.net',21);ftp.login('andres@aquellaslunas.com.ar',password);ftp.prot_p()
def get(path):
    out=io.BytesIO();ftp.retrbinary('RETR '+path,out.write);return out.getvalue()
def maybe(path):
    try:return get(path)
    except ftplib.error_perm as e:
        if str(e).startswith('550'):return None
        raise
def put(path,data):
    temp=path+'.usage-upload';ftp.storbinary('STOR '+temp,io.BytesIO(data));ftp.rename(temp,path)
ht=get('.htaccess').decode()
assert 'RewriteRule ^storage(?:/|$) - [F,L,NC]' in ht and 'RewriteRule ^content-data(?:/|$) - [F,L,NC]' in ht,'Persistent data is not protected'
marker=b'<main class="store-admin-main android-admin">'
link=b'\n    <section class="card" id="niveles"><h2>Niveles de uso</h2><p>Administrar funciones por nivel y filtros predeterminados de Eventos lunares.</p><a class="button" href="usage-policy.php">Administrar niveles de uso</a></section>\n'
admin=get('admin/android/index.php');assert marker in admin
payload={name:(root/name).read_bytes() for name in files}
assert b'id="niveles"' in admin
before={name:maybe(name) for name in payload}
backup=pathlib.Path('/srv/proyectos/astronomia/backups')/('usage-policy-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(mode=0o700)
manifest={}
state=maybe('storage/android-usage-policy/state.json')
if state is not None:(backup/'protected-state-before.json').write_bytes(state)
for name,data in before.items():
    manifest[name]=None if data is None else hashlib.sha256(data).hexdigest()
    if data is not None:
        target=backup/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(data)
(backup/'manifest.json').write_text(json.dumps(manifest,indent=2))
uploaded=[]
try:
    # Contract and defaults first, public endpoint last. Existing unrelated services stay untouched.
    for name,data in payload.items():put(name,data);uploaded.append(name)
    for name,data in payload.items():assert get(name)==data,'Transfer mismatch: '+name
    local=root/'admin/android/index.php'
    source=local.read_bytes()
    if b'id="niveles"' not in source:
        assert marker in source;local.write_bytes(source.replace(marker,marker+link,1))
    print('DEPLOYED 5 files; persistent state untouched; backup '+str(backup))
except Exception:
    for name in reversed(uploaded):
        if before[name] is None:ftp.delete(name)
        else:put(name,before[name])
    print('Deployment rolled back')
    raise
finally:ftp.quit()
