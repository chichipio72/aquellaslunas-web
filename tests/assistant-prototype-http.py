"""Local private HTTP checks without browser dependencies, paid requests or SQL writes."""
import html
import json
import os
import re
import subprocess
import urllib.request
import urllib.error
import urllib.parse

URL=os.environ.get('BASE_URL','http://127.0.0.1:18080/astro')+'/local-tools/asistente-astronomico/'
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args): return None
opener=urllib.request.build_opener(NoRedirect)
def php(code):
    return subprocess.run(['docker','exec','-u','www-data','web-astro','php','-r',code],check=True,capture_output=True,text=True).stdout
def request(session=None,data=None):
    headers={'Cookie':'aquellas_lunas_admin='+session} if session else {}
    r=urllib.request.Request(URL,data=urllib.parse.urlencode(data).encode() if data is not None else None,headers=headers)
    try: response=opener.open(r,timeout=20)
    except urllib.error.HTTPError as error: response=error
    return response.status,response.headers,html.unescape(response.read().decode())
initial_budget=json.loads(php('require "/var/www/html/includes/assistant/prototype.php";echo assistantJson((new AssistantLedger("/var/www/html/storage/assistant-prototype"))->summary());'))
session=php('require "/var/www/html/includes/store-admin-auth.php";startStoreAdminSession();$_SESSION[STORE_ADMIN_SESSION_KEY]=true;storeAdminCsrfToken();echo session_id();session_write_close();').strip()
try:
    assert request()[0]==303
    assert request(session,{'action':'generate','csrf_token':'invalid'})[0]==403
    status,headers,body=request(session)
    assert status==200 and 'no-store' in headers['Cache-Control'] and 'frame-ancestors' in headers['Content-Security-Policy']
    assert re.search(r'value="generate"\s+disabled',body)
    assert '"calls": '+str(initial_budget['calls']) in body and 'ledger_unavailable' not in body
    csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
    values={'csrf_token':csrf,'question':'¿Qué fase tiene la Luna?','reference_instant':'2026-12-05T18:00:00Z',
            'latitude':'-34.6','longitude':'-58.4','elevation_meters':'20','timezone':'America/Argentina/Buenos_Aires','model':'gpt-6-luna'}
    status,_,body=request(session,values|{'action':'prepare'})
    assert status==200 and 'request_without_credentials' in body and 'Authorization: Bearer' not in body
    assert 'observer_configured' in body and 'strict' in body
    intent={'kind':'conceptual','explanation':'<script>window.__injected=1</script>','article_ids':[],
            'article_search_terms':[],'action_ids':[],'tasks':[],'clarification':{'question':'','options':[]}}
    status,_,body=request(session,values|{'action':'synthetic','interpretation_json':json.dumps(intent)})
    assert status==200 and 'No fue generada por un modelo' in body
    # Fetch raw HTML separately to check escaping; unescape() above is only for text assertions.
    raw=opener.open(urllib.request.Request(URL,data=urllib.parse.urlencode(values|{'action':'synthetic','interpretation_json':json.dumps(intent)}).encode(),headers={'Cookie':'aquellas_lunas_admin='+session}),timeout=20).read().decode()
    assert '&lt;script&gt;' in raw and '<script>window.__injected' not in raw
    status,_,body=request(session,values|{'action':'generate','request_id':'a'*32,'enabled':'1','generation_enabled':'1'})
    assert status==503 and 'La generación del asistente está deshabilitada.' in body
    intent['action_ids']=['admin.delete'];assert request(session,values|{'action':'synthetic','interpretation_json':json.dumps(intent)})[0]==422
    assert php('register_shutdown_function(static function(){echo http_response_code();});putenv("APP_ENV=production");require "/var/www/html/local-tools/asistente-astronomico/index.php";')=='404'
    assert json.loads(php('require "/var/www/html/includes/assistant/prototype.php";echo assistantJson((new AssistantLedger("/var/www/html/storage/assistant-prototype"))->summary());'))==initial_budget
    # The administration preview must not bypass the disabled local pilot.
    mobile=json.loads(php('require "/var/www/html/includes/assistant/mobile.php";echo assistantJson(["enabled"=>assistantMobileConfig()["enabled"]??false]);'))
    assert mobile['enabled'] is False
    URL=os.environ.get('BASE_URL','http://127.0.0.1:18080/astro')+'/admin/asistente-astronomico/'
    assert request()[0]==303
    assert request(session,{'action':'preview','csrf_token':'invalid'})[0]==403
    status,headers,body=request(session)
    assert status==200 and 'no-store' in headers['Cache-Control'] and 'Historial de versiones' in body
    csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
    version=re.search(r'name="version" value="([0-9]+)"',body)[1]
    status,_,body=request(session,{'action':'preview','csrf_token':csrf,'version':version,'preview_id':'b'*32,'question':'¿Cuándo sale la Luna?'})
    assert status==503 and 'La generación del asistente está deshabilitada.' in body
    URL=os.environ.get('BASE_URL','http://127.0.0.1:18080/astro')+'/admin/asistente-astronomico/registro.php'
    assert request()[0]==303
    assert request(session,{'action':'settings','csrf_token':'invalid'})[0]==403
    status,headers,body=request(session)
    assert status==503 and 'no-store' in headers['Cache-Control'] and 'noindex' in headers['X-Robots-Tag']
    assert 'Registro y cuotas' in body and 'no está habilitado' in body
    assert request(session,{'action':'redact','csrf_token':'invalid','request_id':'a'*32})[0]==403
    for endpoint in ('query.php','continue.php','quota.php','outcome.php'):
        URL=os.environ.get('BASE_URL','http://127.0.0.1:18080/astro')+'/android/assistant-experiment/v1/'+endpoint
        status,headers,body=request()
        assert status==404 and json.loads(body)['error']=='access_denied' and 'no-store' in headers['Cache-Control']
    print('PASS: private HTTP/auth/CSRF/production/no-store/schema-preview/XSS/generation-gate checks, admin preview gate and preserved historical ledger; no paid calls, editorial read-only.')
finally:
    php('session_name("aquellas_lunas_admin");session_id('+json.dumps(session)+');session_start();$_SESSION=[];session_destroy();')
