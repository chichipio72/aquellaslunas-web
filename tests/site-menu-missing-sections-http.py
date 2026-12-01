"""Run only against the disposable SQLite site initialized with --missing-android-menu."""
import os
from playwright.sync_api import sync_playwright
BASE=os.environ['PUSH_FIXTURE_URL'].rstrip('/')
assert ':18190/astro' in BASE,'Only the isolated fixture is supported.'
with sync_playwright() as pw:
 browser=pw.chromium.connect_over_cdp('http://127.0.0.1:19223')
 context=browser.new_context();context.route('https://www.googletagmanager.com/**',lambda r:r.abort())
 assert context.request.get(BASE+'/__login').status==200
 page=context.new_page();page.goto(BASE+'/admin/configuracion-sitio/',wait_until='networkidle')
 group=page.locator('select[name="sections[android_app][group_id]"]')
 order=page.locator('input[name="sections[android_app][sort_order]"]')
 visible=page.locator('input[name="sections[android_app][public_visible]"]')
 assert group.input_value()=='events' and order.input_value()=='0' and not visible.is_checked()
 group.select_option('about');order.fill('5');visible.check()
 form=page.locator('form').filter(has=page.locator('input[name=mode][value=save_menu]'))
 form.get_by_role('button',name='Guardar menú',exact=True).click()
 page.wait_for_url('**/index.php?saved=1');page.wait_for_load_state('networkidle')
 assert 'se guardó correctamente' in page.locator('.status-info').inner_text()
 assert group.input_value()=='about' and order.input_value()=='5' and visible.is_checked()
 page.reload(wait_until='networkidle')
 assert group.input_value()=='about' and order.input_value()=='5' and visible.is_checked()
 page.goto(BASE+'/seccion.php?grupo=about',wait_until='networkidle')
 assert page.locator('a[href="app-android.php?source=menu"]').count()==1
 context.close();print('OK hosting sequence reproduced: missing App para Android -> Sobre, order 5, public -> Guardar menú -> reload preserves values and public menu entry (isolated SQLite)')
