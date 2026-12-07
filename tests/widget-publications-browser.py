"""Private admin browser/HTTP checks; isolated MariaDB only, no screenshots or production calls.
Run in the existing Playwright test environment on the mini PC after starting the
MariaDB fixture (loopback 13381) and copying this checkout into the PHP mount.
"""
import json, os, secrets, subprocess, time, urllib.request, urllib.error
from pathlib import Path
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
# Existing container maps the repository at both paths. This is an isolated staging copy.
PHP_ROOT='/var/www/html/'+str(ROOT.relative_to('/srv/proyectos/astronomia/web'))
private='/tmp/widget-photos-http-'+secrets.token_hex(8)
OUT=Path('/tmp/widget-publications-browser');OUT.mkdir(exist_ok=True)
def docker_php(code):
 return subprocess.check_output(['docker','exec','web-astro','php','-r',code],text=True)
seed=json.loads(subprocess.check_output(['docker','exec','-e','WIDGET_PUBLICATIONS_TEST_PATH='+private,'web-astro','php',PHP_ROOT+'/tests/widget-publications-browser-seed.php'],text=True))
ip=json.loads(subprocess.check_output(['docker','inspect','web-astro'],text=True))[0]['NetworkSettings']['Networks']
ip=next(v['IPAddress'] for v in ip.values() if v['IPAddress']);base='http://'+ip+':13383/astro/admin/widget-photos/'
cmd=['docker','exec','-e','APP_ENV=local','-e','WEB_DB_HOST=127.0.0.1','-e','WEB_DB_PORT=13381','-e','WEB_DB_NAME=widget_photos_test','-e','WEB_DB_USER=widget_fixture','-e','WEB_DB_PASSWORD=widget-fixture-only','-e','WEB_DB_READ_ONLY=false','-e','WIDGET_PHOTOS_PATH='+private,'-e','WIDGET_PHOTO_TEST_SERVER_PID='+private+'.server.pid','web-astro','php','-S','0.0.0.0:13383','-t',PHP_ROOT,PHP_ROOT+'/tests/widget-photos-router.php']
log=(OUT/'server.log').open('w');server=subprocess.Popen(cmd,stdout=log,stderr=log)
checks=0
def verify(ok,message):
 global checks
 assert ok,message
 checks+=1
try:
 for _ in range(60):
  try:urllib.request.urlopen(base+'publications.php?fragment=1',timeout=1)
  except urllib.error.HTTPError as e:
   if e.code==401:break
  except OSError:pass
  time.sleep(.2)
 else:raise AssertionError('Isolated server did not start')
 with sync_playwright() as p:
  browser=p.chromium.connect_over_cdp(os.environ['WIDGET_TEST_CDP']) if os.getenv('WIDGET_TEST_CDP') else p.chromium.launch(headless=True,args=['--no-sandbox'],executable_path=os.getenv('WIDGET_TEST_CHROMIUM'))
  anonymous=browser.new_context()
  verify(anonymous.request.get(base+'publications.php?fragment=1').status==401,'Anonymous fragment denied')
  verify(anonymous.request.post(base+'publications.php',form={}).status==401,'Anonymous publication denied')
  context=browser.new_context(viewport={'width':1280,'height':950})
  context.add_cookies([{'name':'aquellas_lunas_admin','value':seed['session'],'domain':ip,'path':'/'}])
  verify(context.request.post(base+'publications.php',form={'action':'manual'}).status==403,'CSRF denied')
  verify(context.request.get(base+'publications.php?fragment=1').headers.get('cache-control','').find('no-store')>=0,'Private no-store fragment')
  page=context.new_page();errors=[];page.on('pageerror',lambda error:errors.append(str(error)))
  page.goto(base);page.wait_for_selector('[data-current-publication][data-mode="automatic"]')
  verify(page.locator('[data-photo-id]').count()==3,'Original library remains visible')
  verify(page.locator('[data-current-publication] img').evaluate('(i)=>i.complete&&i.naturalWidth>0'),'Private current image loaded')
  verify(page.evaluate('window.widgetFixtureXss===undefined'),'Photo names escaped')
  now=datetime.now(ZoneInfo('America/Argentina/Buenos_Aires'))
  def stamp(hours):return (now+timedelta(hours=hours)).strftime('%Y-%m-%dT%H:%M')
  manual=page.locator('[data-manual-publication]')
  manual.locator('[name="photo_id"]').select_option(seed['photos'][1]);manual.locator('[name="duration"]').select_option('fixed');manual.locator('[name="ends_at"]').fill(stamp(1))
  manual.get_by_role('button',name='Publicar ahora').click();page.wait_for_selector('[data-current-publication][data-mode="manual"]')
  verify(page.locator('[data-current-publication]').get_attribute('data-photo')==seed['photos'][1],'Manual photo immediate')
  schedule=page.locator('[data-schedule-publication]');schedule.locator('[name="photo_id"]').select_option(seed['photos'][0]);schedule.locator('[name="starts_at"]').fill(stamp(.5));schedule.locator('[name="ends_at"]').fill(stamp(1.5));schedule.get_by_role('button').click()
  verify(page.get_by_role('alert').filter(has_text='superpone').count()==1,'Conflict warned before saving')
  verify(page.locator('[data-planned-publication]').count()==0,'Conflict not persisted')
  schedule=page.locator('[data-schedule-publication]');schedule.locator('[name="starts_at"]').fill(stamp(2));schedule.locator('[name="ends_at"]').fill(stamp(3));schedule.get_by_role('button').click();page.wait_for_selector('[data-planned-publication]')
  plan=page.locator('[data-planned-publication]');plan.locator('summary').click();plan.locator('form').first.locator('[name="ends_at"]').fill(stamp(3.5));plan.get_by_role('button',name='Guardar cambios').click()
  verify(page.locator('[data-planned-publication] [name="revision"]').first.get_attribute('value')=='2','Future edit increments revision')
  plan=page.locator('[data-planned-publication]');plan.get_by_role('checkbox').check();plan.get_by_role('button',name='Cancelar programación').click()
  verify(page.locator('[data-planned-publication]').count()==0,'Future cancellation')
  current=page.locator('[data-current-publication]');current.get_by_role('checkbox').check();current.get_by_role('button',name='Finalizar ahora').click();page.wait_for_selector('[data-current-publication][data-mode="automatic"]')
  verify(True,'Manual early finish resumes automatic')
  manual=page.locator('[data-manual-publication]');manual.locator('[name="photo_id"]').select_option(seed['photos'][2]);manual.locator('[name="duration"]').select_option('indefinite');manual.get_by_role('button').click();page.wait_for_selector('[data-current-publication][data-mode="manual"]')
  page.locator('[data-photo-id="'+seed['photos'][2]+'"]').get_by_role('button',name='Desactivar',exact=True).click();page.wait_for_selector('[data-current-publication][data-mode="automatic"]')
  verify(page.locator('[data-current-publication]').get_attribute('data-photo')!=seed['photos'][2],'Gallery deactivation refreshes current publication')
  page.locator('[data-photo-id="'+seed['photos'][2]+'"]').get_by_role('button',name='Activar',exact=True).click()
  page.wait_for_function('document.querySelectorAll("[data-schedule-publication] select option").length===3')
  schedule=page.locator('[data-schedule-publication]');schedule.locator('[name="photo_id"]').select_option(seed['photos'][2]);schedule.locator('[name="starts_at"]').fill(stamp(2));schedule.locator('[name="ends_at"]').fill(stamp(3));schedule.get_by_role('button').click();page.wait_for_selector('[data-planned-publication]')
  page.locator('[data-photo-id="'+seed['photos'][2]+'"]').get_by_role('button',name='Eliminar',exact=True).click();page.get_by_role('button',name='Eliminar definitivamente').click()
  page.wait_for_function('document.querySelectorAll("[data-planned-publication]").length===0')
  verify(context.request.get(base+'image.php?id='+seed['photos'][2],max_redirects=0).status==404,'Deleted scheduled photo private/unavailable')
  verify(page.locator('[data-photo-id]').count()==2,'Original deletion works')
  widths=[]
  for width in (1280,768,360):
   page.set_viewport_size({'width':width,'height':950});page.wait_for_timeout(80)
   verify(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),'Responsive overflow '+str(width))
   verify(page.locator('[data-publications-panel] input[type=datetime-local]').evaluate_all('(es)=>es.every(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth;})'),'Date fields fit '+str(width))
   widths.append(width)
  for photo in seed['photos'][:2]:
   card=page.locator('[data-photo-id="'+photo+'"]');card.get_by_role('button',name='Desactivar',exact=True).click()
   page.wait_for_function("(id)=>[...document.querySelectorAll('[data-photo-id]')].find(e=>e.dataset.photoId===id).textContent.includes('Inactiva')",arg=photo)
  page.wait_for_selector('[data-publication-empty]');verify(True,'No active pool handled')
  page.locator('[data-photo-id="'+seed['photos'][0]+'"]').get_by_role('button',name='Activar',exact=True).click();page.wait_for_selector('[data-current-publication][data-mode="automatic"]')
  verify(not errors,'No browser errors: '+str(errors))
  (OUT/'result.json').write_text(json.dumps({'checks':checks,'responsive':widths,'errors':errors,'screenshots':False,'production':False},indent=2)+'\n')
  context.close();anonymous.close();browser.close()
  print('PASS',checks,'private publication HTTP/browser/admin/conflict/library integration/responsive checks; no screenshots')
finally:
 # Stop only this test server after checking its command line, never Apache.
 code='$f='+json.dumps(private+'.server.pid')+';if(is_file($f)){$pid=trim(file_get_contents($f));$args=explode(chr(0),(string)@file_get_contents("/proc/".$pid."/cmdline"));if(ctype_digit($pid)&&in_array("0.0.0.0:13383",$args,true)&&in_array('+json.dumps(PHP_ROOT+'/tests/widget-photos-router.php')+',$args,true))echo $pid;unlink($f);}'
 pid=docker_php(code).strip()
 if pid.isdigit():subprocess.run(['docker','exec','web-astro','kill',pid],capture_output=True)
 server.terminate()
 try:server.wait(timeout=5)
 except subprocess.TimeoutExpired:server.kill();server.wait()
 log.close()
 docker_php('session_name("aquellas_lunas_admin");session_id('+json.dumps(seed['session'])+');session_start();$_SESSION=[];session_destroy();')
 docker_php('$r='+json.dumps(private)+';if(is_dir($r)){foreach(new DirectoryIterator($r) as $f)if($f->isFile()||$f->isLink())unlink($f->getPathname());rmdir($r);}')
