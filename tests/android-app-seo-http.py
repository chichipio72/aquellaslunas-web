"""SEO checks on actual local Apache and a disposable SQLite fixture for campaign changes."""
import os,re,json,xml.etree.ElementTree as ET
from pathlib import Path
from urllib.robotparser import RobotFileParser
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
BASE=os.environ['PUSH_FIXTURE_URL'].rstrip('/')
assert ':18190/astro' in BASE,'Campaign writes must target only the isolated fixture.'
CANONICAL='https://aquellaslunas.com.ar/astro/app-android.php'
IMAGE='https://aquellaslunas.com.ar/astro/assets/images/app-android/promotion-landscape.webp'
robots=RobotFileParser();robots.parse((ROOT/'robots.txt').read_text().splitlines())
assert robots.can_fetch('*',CANONICAL) and robots.can_fetch('Googlebot',IMAGE)
agents={
 'desktop':'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36',
 'android':'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130.0.0.0 Mobile Safari/537.36',
 'iphone':'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile Safari/604.1'
}
with sync_playwright() as pw:
 api=pw.request.new_context()
 # Check real Apache headers and rewrite, without changing its read-only database.
 response=api.get('http://127.0.0.1:18080/astro/app-android.php?source=qr')
 assert response.status==200 and 'noindex' not in response.headers.get('x-robots-tag','').lower()
 assert 'name="robots" content="index, follow"' in response.text()
 sitemap=api.get('http://127.0.0.1:18080/astro/sitemap.xml');assert sitemap.status==200
 assert [n.text for n in ET.fromstring(sitemap.text()).findall('{*}url/{*}loc')].count(CANONICAL)==1
 admin=pw.request.new_context();assert admin.get(BASE+'/__login').status==200
 browser=pw.chromium.connect_over_cdp('http://127.0.0.1:19223');results=[]
 for mode in ['launch','permanent','off']:
  html=admin.get(BASE+'/admin/configuracion-sitio/index.php').text()
  csrf=re.search(r'name="csrf_token" value="([a-f0-9]+)"',html).group(1)
  response=admin.post(BASE+'/admin/configuracion-sitio/index.php',form={'csrf_token':csrf,'mode':'save_android_app','android_app[mode]':mode,'android_app[title]':'Campaña de prueba','android_app[message]':'Un mensaje promocional editable.','android_app[play_url]':'https://play.google.com/store/apps/details?id=com.aquellaslunas.app&hl=es_AR'})
  assert response.status==200
  for platform,agent in agents.items():
   context=browser.new_context(user_agent=agent,java_script_enabled=False,viewport={'width':390 if platform!='desktop' else 1440,'height':950})
   context.add_cookies([{'name':'astro_location_intro_seen','value':'1','url':BASE}])
   page=context.new_page();response=page.goto(BASE+'/app-android.php?source=menu',wait_until='domcontentloaded');assert response.status==200
   assert 'noindex' not in response.headers.get('x-robots-tag','').lower()
   assert page.locator('meta[name=android-app-promotion]').get_attribute('content')==mode
   assert page.locator('meta[name=robots]').get_attribute('content')=='index, follow'
   assert page.locator('link[rel=canonical]').get_attribute('href')==CANONICAL
   assert page.title()=='Aquellas Lunas: app de astronomía gratis para Android'
   assert page.locator('h1').count()==1 and page.locator('h1').inner_text()=='Aquellas Lunas: astronomía gratis para Android'
   description=page.locator('meta[name=description]').get_attribute('content');assert 'Gratis' in description and 'calendario solar y lunar' in description
   for selector in ['meta[property="og:image"]','meta[name="twitter:image"]']:assert page.locator(selector).get_attribute('content')==IMAGE
   assert page.locator('meta[property="og:url"]').get_attribute('content')==CANONICAL
   assert page.locator('meta[name="twitter:card"]').get_attribute('content')=='summary_large_image'
   scripts=page.locator('script[type="application/ld+json"]');assert scripts.count()==1
   structured=json.loads(scripts.inner_text());assert structured['@context']=='https://schema.org'
   graph=structured['@graph'];app=next(n for n in graph if n['@type']=='SoftwareApplication');web=next(n for n in graph if n['@type']=='WebPage')
   assert app['name']=='Aquellas Lunas' and app['operatingSystem']=='Android'
   assert app['applicationCategory']=='EducationalApplication' and app['isAccessibleForFree'] is True
   assert app['offers']['price']=='0' and app['offers']['priceCurrency']=='USD'
   assert app['installUrl']==app['sameAs']==app['offers']['url']=='https://play.google.com/store/apps/details?id=com.aquellaslunas.app&hl=es_AR'
   assert web['mainEntity']['@id']==app['@id']==CANONICAL+'#software-application'
   assert not any(k in app for k in ['aggregateRating','review','softwareVersion','interactionStatistic'])
   assert len(app['screenshot'])==6 and all((ROOT/u.split('/astro/')[1]).is_file() for u in app['screenshot'])
   assert all(img.get_attribute('alt') for img in page.locator('main img').all())
   assert not page.locator('a[rel~=nofollow]').count()
   # Permanent, server-rendered link in Sobre: no JavaScript needed, independent of the campaign.
   response=page.goto(BASE+'/seccion.php?grupo=about',wait_until='domcontentloaded');assert response.status==200
   link=page.locator('a[href="app-android.php?source=menu"]');assert link.count()==1 and 'App para Android' in link.inner_text()
   context.close();results.append({'campaign':mode,'platform':platform,'indexable_schema_metadata_ssr_link':'passed'})
  xml=admin.get(BASE+'/sitemap.xml');assert xml.status==200
  assert [n.text for n in ET.fromstring(xml.text()).findall('{*}url/{*}loc')].count(CANONICAL)==1
 api.dispose();admin.dispose();print(json.dumps({'status':'passed','checks':results,'real_apache_headers_robots_sitemap':'passed'},indent=2))
