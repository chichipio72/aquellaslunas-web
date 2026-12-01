"""Use only the isolated fixture created by tests/fixtures/web-push-global-site.php."""
import os,json
from pathlib import Path
from playwright.sync_api import sync_playwright
BASE=os.environ['PUSH_FIXTURE_URL'].rstrip('/')
assert ':18190/astro' in BASE, 'This test must never target the regular or production site.'
OUT=Path('/tmp/web-push-global-review');OUT.mkdir(exist_ok=True)
with sync_playwright() as pw:
 browser=pw.chromium.connect_over_cdp('http://127.0.0.1:19223')
 c=browser.new_context(viewport={'width':1440,'height':1000})
 c.add_cookies([{'name':'astro_location_intro_seen','value':'1','url':BASE}])
 c.route('https://www.googletagmanager.com/**',lambda r:r.abort())
 assert c.request.get(BASE+'/__login').status==200
 page=c.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
 page.goto(BASE+'/admin/configuracion-sitio/index.php',wait_until='networkidle')
 switch=page.locator('input[name="settings[notifications.web_push.enabled]"]')
 assert switch.count()==1 and not switch.is_checked(), 'Initial state must be disabled'
 rows=[]
 for enabled in [False,True,False,True,False]:
  switch.set_checked(enabled)
  form=page.locator('form').filter(has=page.locator('input[name=mode][value=save_flags]'))
  form.locator('button[type=submit]').click();page.wait_for_url('**/index.php?saved=1');page.wait_for_load_state('networkidle')
  assert switch.is_checked()==enabled, 'Admin save did not persist'
  for route in ['seccion.php?grupo=configuration','que-podes-hacer.php','notificaciones.php','ubicacion.php']:
   response=c.request.get(BASE+'/'+route);assert response.status==200,(route,response.status)
   html=response.text()
   if route.startswith('seccion'):
    assert ('href="notificaciones.php"' in html)==enabled
   elif route=='que-podes-hacer.php':
    assert ('Configurar avisos →' in html)==enabled
    assert 'data-install-trigger data-install-source="capabilities"' in html
    assert 'Ver eventos para agendar' in html
   elif route=='notificaciones.php':
    assert ('data-push-action' in html)==enabled
    assert ('assets/js/notification-settings.js' in html)==enabled
    assert 'manifest.webmanifest' in html and 'assets/js/install-prompt.js' in html
   else:
    assert ('data-location-notification-sync' in html)==enabled
  for route in ['web-push/subscribe.php','web-push/device-config.php']:
   response=c.request.post(BASE+'/'+route,data={},headers={'Content-Type':'application/json'})
   if not enabled:assert response.status==503 and response.json()['code']=='web_push_disabled'
   else:assert response.status in [403,422],(route,response.status)
  # Mobile public controls have exactly the same global availability.
  other=c.new_page();other.set_viewport_size({'width':390,'height':844})
  other.goto(BASE+'/seccion.php?grupo=configuration',wait_until='networkidle')
  assert other.locator('a[href="notificaciones.php"]').count()==(1 if enabled else 0)
  other.screenshot(path=str(OUT/f'configuration-{enabled}.png'));other.close()
  rows.append({'enabled':enabled,'admin_persistence_public_pages_endpoints':'passed'})
 assert not errors,errors
 c.close();print(json.dumps({'status':'passed','checks':rows,'screenshots':str(OUT)},indent=2))
