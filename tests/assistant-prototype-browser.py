"""Private local UI checks. No generation, no model API calls, no shared DB writes.

Uses an existing Playwright/Chromium installation. Editorial HTTP uses the real
read-only AL snapshot. Synthetic admin session is removed in finally.
"""
import json
import os
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE_URL', 'http://127.0.0.1:18080/astro')
URL = BASE + '/local-tools/asistente-astronomico/'
OUT = Path('/tmp/assistant-prototype-browser'); OUT.mkdir(exist_ok=True)

def php(code):
    return subprocess.run(['docker', 'exec', '-u', 'www-data', 'web-astro', 'php', '-r', code],
                          check=True, capture_output=True, text=True).stdout

session = php('require "/var/www/html/includes/store-admin-auth.php"; startStoreAdminSession(); '
              '$_SESSION[STORE_ADMIN_SESSION_KEY]=true; storeAdminCsrfToken(); echo session_id(); session_write_close();').strip()
assert session and session.isalnum()
try:
    # Production must stop before authentication, config, SQL or remote providers.
    assert php('register_shutdown_function(static function(){echo http_response_code();});'
               'putenv("APP_ENV=production"); require "/var/www/html/local-tools/asistente-astronomico/index.php";') == '404'
    with sync_playwright() as pw:
        api = pw.request.new_context()
        r = api.get(URL, max_redirects=0); assert r.status == 303
        r = api.post(URL, form={'action':'generate','enabled':'1'},
                     headers={'Cookie':'aquellas_lunas_admin='+session}, max_redirects=0)
        assert r.status == 403
        browser = pw.chromium.connect_over_cdp(os.environ['CHROMIUM_CDP']) if os.environ.get('CHROMIUM_CDP') else pw.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'), args=['--no-sandbox'])
        rows=[]
        for width in [1440,768,390,320]:
            context=browser.new_context(viewport={'width':width,'height':900})
            context.add_cookies([{'name':'aquellas_lunas_admin','value':session,'url':BASE}])
            page=context.new_page(); errors=[]; page.on('pageerror',lambda e: errors.append(str(e)))
            response=page.goto(URL,wait_until='networkidle'); assert response.status==200
            assert 'no-store' in response.headers['cache-control']
            assert page.locator('button[value=generate]').is_disabled()
            assert page.locator('select[name=model] option').count()==101
            page.screenshot(path=str(OUT/f'lab-{width}.png'),full_page=True)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),(width,page.evaluate("[...document.querySelectorAll('body *')].map(e=>({tag:e.tagName,cls:e.className,w:e.getBoundingClientRect().width,right:e.getBoundingClientRect().right})).filter(e=>e.right>innerWidth+1&&e.w>0).slice(0,12)"))
            assert not errors
            if width==390:
                page.locator('[name=question]').fill('¿Qué fase tiene la Luna ahora?')
                page.locator('button[value=prepare]').click(); page.wait_for_load_state('networkidle')
                assert 'request_without_credentials' in page.content()
                assert 'Authorization' not in page.locator('pre').last.inner_text()
                page.locator('form details > summary').click()
                page.locator('button[value=synthetic]').click(); page.wait_for_load_state('networkidle')
                assert 'No fue generada por un modelo' in page.content()
                assert 'android_pure_calculation_when_registered' in page.content()
                evil={'kind':'app_help','explanation':'<script>window.__injected=1</script>','article_search_terms':[],
                      'article_ids':[],'action_ids':['content.search'],'tasks':[],'clarification':{'question':'','options':[]}}
                page.locator('form details > summary').click()
                page.locator('textarea[name=interpretation_json]').fill(json.dumps(evil))
                page.locator('button[value=synthetic]').click(); page.wait_for_load_state('networkidle')
                assert page.evaluate('window.__injected===undefined')
                assert '&lt;script&gt;' in page.content()
                assert page.locator('a.button',has_text='Contenidos').get_attribute('href').endswith('contenidos.php')
                # A valid admin CSRF does not bypass the independent generation gates.
                token=page.locator('input[name=csrf_token]').input_value()
                r=context.request.post(URL,form={'action':'generate','csrf_token':token,'request_id':'a'*32,
                    'question':'fase','model':'gpt-6-luna','reference_instant':'2026-12-05T18:00:00Z',
                    'latitude':'-34.6','longitude':'-58.4','elevation_meters':'20','timezone':'America/Argentina/Buenos_Aires',
                    'enabled':'1','generation_enabled':'1'})
                assert r.status==503 and 'generation_disabled' in r.text()
            rows.append({'width':width,'overflow':False,'generation_disabled':True,'status':'passed'})
            context.close()
        browser.close(); api.dispose()
        (OUT/'result.json').write_text(json.dumps(rows,indent=2)+'\n')
        print('PASS: private HTTP/auth/CSRF/production guard, no-store, disabled generation, synthetic plan, XSS escaping, four responsive widths. No paid calls.')
finally:
    # Delete only the synthetic session created by this test, never a real user session.
    php('session_name("aquellas_lunas_admin"); session_id('+json.dumps(session)+'); session_start(); $_SESSION=[]; session_destroy();')
