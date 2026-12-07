"""Anonymous HTTP contract against an isolated MariaDB and a fixed CLI test router."""
import hashlib,hmac,json,secrets,subprocess,time,urllib.request,urllib.error,urllib.parse
from pathlib import Path
root='/tmp/widget-photos-http-'+secrets.token_hex(8)
db='$d=new PDO("mysql:host=127.0.0.1;port=13381;dbname=widget_photos_test","root","",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if($d->query("SELECT DATABASE()")->fetchColumn()!=="widget_photos_test")throw new RuntimeException("Wrong database");'
def php(code):return subprocess.check_output(['docker','exec','web-astro','php','-r',code],text=True)
php(db+'''foreach(['widget_photo_publication_state','widget_photo_publication_history','widget_photo_publications','widget_photos'] as $t)$d->exec('DROP TABLE IF EXISTS '.$t);require '/var/www/html/scripts/migrations/create-widget-photos.php';require '/var/www/html/scripts/migrations/create-widget-photo-publications.php';runWidgetPhotosMigration($d);runWidgetPhotoPublicationsMigration($d);$d->exec("CREATE USER IF NOT EXISTS widget_fixture@'%' IDENTIFIED BY 'widget-fixture-only'");$d->exec("GRANT ALL ON widget_photos_test.* TO widget_fixture@'%'");''')
ip=next(x['IPAddress'] for x in json.loads(subprocess.check_output(['docker','inspect','web-astro']))[0]['NetworkSettings']['Networks'].values() if x['IPAddress'])
base='http://'+ip+':13384/astro/android/widget-photos/v1/'
args=['docker','exec','-e','APP_ENV=local','-e','WEB_DB_HOST=127.0.0.1','-e','WEB_DB_PORT=13381','-e','WEB_DB_NAME=widget_photos_test','-e','WEB_DB_USER=widget_fixture','-e','WEB_DB_PASSWORD=widget-fixture-only','-e','WEB_DB_READ_ONLY=false','-e','WIDGET_PHOTOS_PATH='+root,'-e','WIDGET_PHOTO_TEST_RUNTIME='+root+'-rate','-e','WIDGET_PHOTO_TEST_SERVER_PID='+root+'.pid','web-astro','php','-S','0.0.0.0:13384','-t','/var/www/html','/var/www/html/tests/widget-photos-router.php']
log=Path('/tmp/widget-api-http.log').open('w');server=subprocess.Popen(args,stdout=log,stderr=log);count=0
def check(ok,label):
 global count
 assert ok,label
 count+=1
def get(path,etag=None,method=None):
 headers={'If-None-Match':etag} if etag else {}
 request=urllib.request.Request(base+path,headers=headers,method=method)
 try:r=urllib.request.urlopen(request,timeout=10)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.headers,r.read()
try:
 for _ in range(40):
  try:s,_,_=get('current.php');break
  except OSError:time.sleep(.1)
 else:raise AssertionError('HTTP fixture unavailable')
 s,headers,body=get('current.php');empty=json.loads(body);check(s==200 and empty['status']=='empty','Empty API');check(get('current.php',headers['ETag'])[0]==304,'Empty conditional');check(get('current.php?catalog=all')[0]==400,'No catalog query');check(get('current.php',method='POST')[0]==405,'GET/HEAD only')
 code=db+'require "/var/www/html/includes/widget-photo-api.php";$library=new WidgetPhotoLibrary($d,'+json.dumps(root)+');$ids=[];for($v=0;$v<2;$v++){$im=imagecreatetruecolor(100,150);imagefill($im,0,0,imagecolorallocate($im,40+$v*100,20,60));$p=tempnam(sys_get_temp_dir(),"api-fixture-");imagepng($im,$p);unset($im);$ids[]=$library->ingest(["name"=>"photo".$v.".png","tmp_name"=>$p,"size"=>filesize($p),"error"=>0])["photo"]["id"];unlink($p);}echo json_encode($ids);'
 ids=json.loads(php(code));s,headers,body=get('current.php');doc=json.loads(body);etag=headers['ETag'];check(s==200 and doc['status']=='published','Automatic anonymous metadata');check('no-cache' in headers['Cache-Control'] and headers['CDN-Cache-Control']=='no-store','Origin revalidation');check(get('current.php','W/'+etag)[0]==304,'Metadata 304');check(doc['poll_interval_seconds']==3600,'Poll interval')
 image='image.php?'+urllib.parse.urlsplit(doc['photo']['url']).query;s,ih,pixels=get(image);check(s==200 and ih['Content-Type']=='image/webp','Signed image');check(hashlib.sha256(pixels).hexdigest()==doc['photo']['version'],'Binary content version');check(get(image,ih['ETag'])[0]==304,'Authorized image 304');check(get(image,method='HEAD')[2]==b'','HEAD no pixels')
 second=next(i for i in ids if i!=doc['photo']['id']);php(db+'require "/var/www/html/includes/widget-photo-publications.php";(new WidgetPhotoPublications($d))->save("'+secrets.token_hex(16)+'","'+second+'","manual",null,null,"indefinite");')
 check(get(image,ih['ETag'])[0]==404,'Old signature and matching image ETag cannot bypass revocation');s,_,body=get('current.php',etag);current=json.loads(body);check(s==200 and current['publication']['id']!=doc['publication']['id'],'Transition invalidates metadata ETag')
 fields=urllib.parse.parse_qs(urllib.parse.urlsplit(current['photo']['url']).query);fields={k:v[0] for k,v in fields.items()};fields['expires']=str(int(time.time())-1)
 canonical='|'.join(['aquellas-lunas-widget-photo-v1']+[fields[k] for k in ['publication_id','photo_id','version','expires','key_id']]);fields['signature']=hmac.new(bytes.fromhex('a'*64),canonical.encode(),hashlib.sha256).hexdigest()
 s,_,b=get('image.php?'+urllib.parse.urlencode(fields));check(s==403 and json.loads(b)['error']['code']=='signature_expired','Expired valid signature');fields['photo_id']='../private';check(get('image.php?'+urllib.parse.urlencode(fields))[0]==400,'Path manipulation rejected')
 php(db+'require "/var/www/html/includes/widget-photos.php";$l=new WidgetPhotoLibrary($d,'+json.dumps(root)+');foreach('+json.dumps(ids)+' as $id)$l->setActive($id,false);')
 s,_,body=get('current.php');check(s==200 and json.loads(body)['status']=='empty','No photos after eligibility change');check(get(image)[0]==404,'Unavailable image rejected')
 print(f'PASS {count} real anonymous HTTP/ETag/signature/revocation/empty checks; isolated database only')
finally:
 pid=php('$f='+json.dumps(root+'.pid')+';if(is_file($f)){echo trim(file_get_contents($f));unlink($f);}')
 if pid.isdigit():subprocess.run(['docker','exec','web-astro','kill',pid],capture_output=True)
 server.terminate()
 try:server.wait(timeout=5)
 except subprocess.TimeoutExpired:server.kill();server.wait()
 log.close()
 php('foreach(['+json.dumps(root)+','+json.dumps(root+'-rate')+'] as $r)if(is_dir($r)){foreach(new DirectoryIterator($r) as $f)if($f->isFile())unlink($f->getPathname());rmdir($r);}')
