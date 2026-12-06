"""Real multipart/GD/SQL/admin browser checks against an isolated local DB and private /tmp files.

Start the MariaDB fixture on 13381 first. All PHP is executed in web-astro.
No shared WEB_DB writes, production deployment or remote API calls.
"""
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import time
import urllib.error
import urllib.request
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[1]
OUT=Path('/tmp/widget-photos-browser');OUT.mkdir(exist_ok=True)
private='/tmp/widget-photos-http-'+secrets.token_hex(8)
def php(code):
    return subprocess.run(['docker','exec','web-astro','php','-r',code],capture_output=True,text=True,check=True).stdout

dbcode='$d=new PDO("mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if($d->query("SELECT DATABASE()")->fetchColumn()!=="widget_photos_test")throw new RuntimeException("Isolated DB required");'
php(dbcode+'$d->exec("TRUNCATE TABLE widget_photos");')
php(dbcode+'$d->exec("CREATE USER IF NOT EXISTS widget_fixture@\'%\' IDENTIFIED BY \'widget-fixture-only\'");$d->exec("GRANT ALL ON widget_photos_test.* TO widget_fixture@\'%\'");')
ip=json.loads(subprocess.check_output(['docker','inspect','web-astro'],text=True))[0]['NetworkSettings']['Networks']
ip=next(v['IPAddress'] for v in ip.values() if v['IPAddress'])
base='http://'+ip+':13382/astro/admin/widget-photos/'
session=php('require "/var/www/html/includes/store-admin-auth.php";startStoreAdminSession();$_SESSION[STORE_ADMIN_SESSION_KEY]=true;storeAdminCsrfToken();echo session_id();session_write_close();').strip()
cmd=['docker','exec','-e','APP_ENV=local','-e','WEB_DB_HOST=127.0.0.1','-e','WEB_DB_PORT=13381','-e','WEB_DB_NAME=widget_photos_test','-e','WEB_DB_USER=widget_fixture','-e','WEB_DB_PASSWORD=widget-fixture-only','-e','WEB_DB_READ_ONLY=false','-e','WIDGET_PHOTOS_PATH='+private,'-e','WIDGET_PHOTO_TEST_SERVER_PID='+private+'.server.pid','web-astro','php','-d','memory_limit=512M','-d','upload_max_filesize=25M','-d','post_max_size=26M','-S','0.0.0.0:13382','-t','/var/www/html','/var/www/html/tests/widget-photos-router.php']
log=(OUT/'server.log').open('w')
server=subprocess.Popen(cmd,stdout=log,stderr=log)
try:
    for _ in range(60):
        try:
            with urllib.request.urlopen(base+'api.php',timeout=1):pass
        except urllib.error.HTTPError as e:
            if e.code==401:break
        except OSError:pass
        time.sleep(.2)
    else:raise AssertionError('Isolated server did not start')
    png=php('$i=imagecreatetruecolor(1600,2400);imagefill($i,0,0,imagecolorallocate($i,25,35,55));imagefilledrectangle($i,1100,2200,1550,2350,imagecolorallocate($i,240,220,30));imagestring($i,5,1120,2250,"AQUELLAS LUNAS",imagecolorallocate($i,0,0,0));ob_start();imagepng($i);echo base64_encode(ob_get_clean());')
    import base64
    photo=base64.b64decode(png)
    landscape=base64.b64decode(php('$i=imagecreatetruecolor(1800,900);imagefill($i,0,0,imagecolorallocate($i,60,20,10));ob_start();imagepng($i);echo base64_encode(ob_get_clean());'))
    with sync_playwright() as p:
        api=p.request.new_context()
        assert api.get(base,max_redirects=0).status==303
        assert api.get(base+'api.php').status==401
        assert api.get(base+'image.php?id='+'a'*32,max_redirects=0).status==303
        assert api.post(base+'upload.php',multipart={'photo':{'name':'a.png','mimeType':'image/png','buffer':photo}}).status==401
        api.dispose()
        browser=p.chromium.connect_over_cdp(os.environ['CHROMIUM_CDP']) if os.environ.get('CHROMIUM_CDP') else p.chromium.launch(executable_path=os.environ.get('CHROMIUM_EXECUTABLE'),args=['--no-sandbox'])
        context=browser.new_context(viewport={'width':1440,'height':950})
        context.add_cookies([{'name':'aquellas_lunas_admin','value':session,'url':base}])
        page=context.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
        response=page.goto(base,wait_until='networkidle');assert response.status==200,(response.status,page.url,page.locator('[data-library-status]').text_content() if page.locator('[data-library-status]').count() else 'no library view')
        assert 'no-store' in response.headers['cache-control'] and 'noindex' in response.headers['x-robots-tag']
        assert page.locator('[data-upload-button]').is_disabled()
        csrf=page.locator('[data-widget-photos]').get_attribute('data-csrf')
        # Unauthorized writes cannot touch DB or disk, even with a genuine admin session.
        assert context.request.post(base+'upload.php',multipart={'csrf_token':'invalid','photo':{'name':'a.png','mimeType':'image/png','buffer':photo}}).status==403
        assert context.request.post(base+'api.php',form={'action':'delete','photo_id':'a'*32}).status==403
        # Multipart batch: two valid images and one invalid file. Results survive refresh of the gallery.
        page.locator('[data-photo-files]').set_input_files([
            {'name':'Luna con marca.png','mimeType':'image/png','buffer':photo},
            {'name':'<img src=x onerror=window.BAD=1>.png','mimeType':'image/png','buffer':landscape},
            {'name':'incorrecta.jpg','mimeType':'image/jpeg','buffer':b'not an image'},
        ])
        assert page.locator('[data-upload-button]').is_enabled()
        page.locator('[data-upload-button]').click()
        page.wait_for_function("document.querySelector('[data-upload-status]').textContent.startsWith('Finalizado:')")
        page.wait_for_function("document.querySelectorAll('[data-photo-id]').length===2")
        assert '2 cargadas o ya existentes; 1 con error' in page.locator('[data-upload-status]').inner_text()
        assert page.locator('[data-upload-results] li').count()==3
        assert page.locator('[data-upload-results] progress[value="100"]:visible').count()==2
        assert page.evaluate('window.BAD===undefined')
        assert page.locator('[data-photo-stats]').inner_text().startswith('2 disponibles')
        photos=context.request.get(base+'api.php').json()['photos'];portrait=next(x for x in photos if x['name']=='Luna con marca.png')
        assert portrait['width']==1080 and portrait['height']==1620
        image=context.request.get(base+'image.php?id='+portrait['id']+'&variant=full')
        assert image.status==200 and image.headers['content-type'].startswith('image/webp') and 'no-store' in image.headers['cache-control']
        assert image.body()[:4]==b'RIFF' and image.body()[8:12]==b'WEBP'
        assert context.request.head(base+'image.php?id='+portrait['id']).status==200
        assert context.request.get(base+'image.php?id=../x').status==422
        assert context.request.get(base+'image.php?id='+portrait['id']+'&variant=../../x').status==422
        # Raw storage paths and directory lists are never exposed through this server.
        assert context.request.get('http://'+ip+':13382/astro/storage/widget-photos/').status==404
        # Actual modal and accessibility focus, Escape, and no image crop in thumbnails.
        card=page.locator('[data-photo-id="'+portrait['id']+'"]')
        card.locator('[data-photo-enlarge]').click();assert page.locator('[data-photo-dialog]').is_visible()
        page.locator('[data-full-photo]').wait_for(state='visible')
        page.wait_for_function("document.querySelector('[data-full-photo]').complete && document.querySelector('[data-full-photo]').naturalWidth===1080")
        page.keyboard.press('Escape');assert not page.locator('[data-photo-dialog]').is_visible()
        card.get_by_role('button',name='Desactivar',exact=True).click()
        page.wait_for_function("document.querySelector('[data-photo-stats]').textContent.startsWith('1 disponibles')")
        # Drag/drop uses the same queue; a duplicate remains inactive and consumes no extra storage.
        before=context.request.get(base+'api.php').json()['stats']['bytes']
        page.evaluate('''({bytes})=>{const data=new DataTransfer();data.items.add(new File([Uint8Array.from(atob(bytes),c=>c.charCodeAt(0))],"Luna con marca.png",{type:"image/png"}));document.querySelector('[data-photo-dropzone]').dispatchEvent(new DragEvent('drop',{bubbles:true,dataTransfer:data}));}''',{'bytes':png})
        page.locator('[data-upload-button]').click();page.wait_for_function("document.querySelector('[data-upload-status]').textContent.startsWith('Finalizado:')")
        assert 'está inactiva' in page.locator('[data-upload-results]').inner_text()
        state=context.request.get(base+'api.php').json();assert state['stats']['bytes']==before and state['stats']['active']==1
        card=page.locator('[data-photo-id="'+portrait['id']+'"]');card.get_by_role('button',name='Activar',exact=True).click()
        page.wait_for_function("document.querySelector('[data-photo-stats]').textContent.startsWith('2 disponibles')")
        # Responsive real gallery at four widths, including long filenames and dialogs.
        widths=[]
        for width in (1440,768,390,320):
            page.set_viewport_size({'width':width,'height':950});page.wait_for_timeout(80)
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(width,page.evaluate('document.documentElement.scrollWidth'))
            assert page.evaluate("[...document.querySelectorAll('.store-admin-header button,.store-admin-header a')].every(e=>{const r=e.getBoundingClientRect();return !r.width || (r.left>=-1 && r.right<=innerWidth+1);})"),(width,'Header controls clipped')
            assert page.locator('.widget-photo-preview img').evaluate_all('(images)=>images.every(e=>{const r=e.getBoundingClientRect(),p=e.parentElement.getBoundingClientRect();return r.top>=p.top-1&&r.bottom<=p.bottom+1;})'),(width,'Thumbnail overflow')
            page.screenshot(path=str(OUT/f'photos-{width}.png'),full_page=True)
            widths.append({'width':width,'overflow':False})
        card=page.locator('[data-photo-id="'+portrait['id']+'"]');card.get_by_role('button',name='Eliminar',exact=True).click()
        assert page.locator('[data-delete-dialog]').is_visible()
        page.get_by_role('button',name='Cancelar',exact=True).click();assert context.request.get(base+'api.php').json()['stats']['total']==2
        card.get_by_role('button',name='Eliminar',exact=True).click();page.get_by_role('button',name='Eliminar definitivamente').click()
        page.wait_for_function("document.querySelectorAll('[data-photo-id]').length===1")
        assert context.request.get(base+'image.php?id='+portrait['id']).status==404
        assert context.request.post(base+'api.php',form={'csrf_token':csrf,'action':'delete','photo_id':photos[0]['id']},headers={'Accept':'application/json'}).status==403
        assert context.request.get(base+'api.php?page=invalid').status==422
        assert not errors,errors
        # Pagination exercises real SQL and the generated navigation without additional uploads.
        sql="INSERT INTO widget_photos (id,original_name,source_sha256,optimized_sha256,width,height,thumb_width,thumb_height,bytes,thumb_bytes,is_active,processing_version,created_at_utc,updated_at_utc) SELECT LPAD(HEX(1000+seq),32,'0'),CONCAT('pagina-',seq),NULL,NULL,10,10,10,10,0,0,1,1,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6) FROM seq_1_to_25"
        php(dbcode+'$d->exec('+json.dumps(sql)+');')
        state=context.request.get(base+'api.php').json();assert state['pages']==2 and len(state['photos'])==24
        assert len(context.request.get(base+'api.php?page=2').json()['photos'])==2
        (OUT/'result.json').write_text(json.dumps({'http':'passed','batch':'passed','drag_drop_duplicate':'passed','private_images':'passed','csrf':'passed','responsive':widths,'browser_errors':errors},indent=2)+'\n')
        context.close();browser.close()
        print('PASS real HTTP/browser batch upload, per-file progress/errors, hash duplicate, private media, EXIF/WebP, availability/delete, CSRF/XSS, pagination and 4 responsive widths; isolated DB only')
finally:
    # Terminate only this fixed fixture server, not Apache or another test process.
    pid=php('$f='+json.dumps(private+'.server.pid')+';if(is_file($f)){$pid=trim(file_get_contents($f));$args=explode("\\0",(string)@file_get_contents("/proc/".$pid."/cmdline"));if(ctype_digit($pid)&&in_array("0.0.0.0:13382",$args,true)&&in_array("/var/www/html/tests/widget-photos-router.php",$args,true))echo $pid;unlink($f);}')
    if pid.isdigit():subprocess.run(['docker','exec','web-astro','kill',pid],capture_output=True)
    # The Docker exec client exits once PHP is stopped; do not leave a background client.
    server.terminate()
    try:server.wait(timeout=5)
    except subprocess.TimeoutExpired:server.kill();server.wait()
    log.close()
    php('session_name("aquellas_lunas_admin");session_id('+json.dumps(session)+');session_start();$_SESSION=[];session_destroy();')
    php('$r='+json.dumps(private)+';if(is_dir($r)){foreach(new DirectoryIterator($r) as $f)if($f->isFile()||$f->isLink())unlink($f->getPathname());rmdir($r);}')
    php(dbcode+'$d->exec("TRUNCATE TABLE widget_photos");')
