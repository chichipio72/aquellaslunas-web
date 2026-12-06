"""Read-only Apache checks; no uploads, shared DB writes or production deployment."""
import os
import subprocess
import urllib.error
import urllib.parse
import urllib.request
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080/astro')
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args):return None
opener=urllib.request.build_opener(NoRedirect)
def php(code):
    return subprocess.run(['docker','exec','-u','www-data','web-astro','php','-r',code],check=True,capture_output=True,text=True).stdout
def get(path,session=None,data=None):
    headers={'Cookie':'aquellas_lunas_admin='+session} if session else {}
    req=urllib.request.Request(BASE+path,headers=headers,data=urllib.parse.urlencode(data).encode() if data is not None else None)
    try:r=opener.open(req,timeout=20)
    except urllib.error.HTTPError as e:r=e
    return r.status,r.headers,r.read().decode()
session=php('require "/var/www/html/includes/store-admin-auth.php";startStoreAdminSession();$_SESSION[STORE_ADMIN_SESSION_KEY]=true;storeAdminCsrfToken();echo session_id();session_write_close();').strip()
try:
    assert get('/admin/widget-photos/')[0]==303
    assert get('/admin/widget-photos/api.php')[0]==401
    assert get('/admin/widget-photos/upload.php',data={})[0]==401
    assert get('/admin/widget-photos/image.php?id='+'a'*32)[0]==303
    assert get('/admin/widget-photos/api.php',session,{'action':'delete','photo_id':'a'*32})[0]==403
    assert get('/admin/widget-photos/upload.php',session,{'csrf_token':'invalid'})[0]==403
    status,headers,body=get('/admin/',session)
    assert status==200 and 'href="widget-photos/"' in body and 'href="fotos.php"' in body and 'href="fotografia/"' in body
    assert 'no-store' in headers['Cache-Control'] and 'noindex' in headers['X-Robots-Tag']
    for path in ('/includes/widget-photos.php','/scripts/migrations/widget-photos.sql','/tests/widget-photos-router.php','/storage/'):
        status,_,body=get(path);assert status in (403,404) and 'Index of /' not in body
    print('PASS Apache auth/CSRF/private paths/no-listing, admin navigation and preserved galleries; no shared DB writes')
finally:
    php('session_name("aquellas_lunas_admin");session_id("'+session+'");session_start();$_SESSION=[];session_destroy();')
