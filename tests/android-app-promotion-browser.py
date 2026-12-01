"""Local read-only integration and browser checks. Campaign variants use intercepted HTML, never shared DB writes."""
import os,json,re
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080')
ANDROID='Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36'
KEY='aquellasLunasAndroidAppDismissedUntil'
OUT=Path('/tmp/android-app-promotion-review');OUT.mkdir(exist_ok=True)
with sync_playwright() as pw:
 browser=pw.chromium.connect_over_cdp(os.environ.get('CHROMIUM_CDP','http://127.0.0.1:19223'))
 api=pw.request.new_context(extra_http_headers={'Cookie':'astro_location_intro_seen=1'})
 page_response=api.get(BASE+'/astro/app-android.php');assert page_response.status==200
 about_response=api.get(BASE+'/astro/acerca-del-sitio.php');assert about_response.status==200
 landing=page_response.text();about=about_response.text()
 assert 'Gratis · Sin registro · Sin publicidad' in landing
 assert 'https://aquellaslunas.com.ar/astro/app-android.php' in landing
 assert '<meta name="robots" content="index, follow">' in landing
 # The current DB may not yet contain the additive menu migration; test its registration separately in SQLite.
 assert 'data-android-app-banner hidden' in about and 'app-android.php?source=banner' in about
 assert 'data-android-app-banner hidden' not in landing
 rows=[]
 def context(android=True,width=390):
  c=browser.new_context(viewport={'width':width,'height':900},user_agent=ANDROID if android else None,is_mobile=android,has_touch=android)
  c.add_cookies([{'name':'astro_location_intro_seen','value':'1','url':BASE}])
  c.route('https://www.googletagmanager.com/**',lambda r:r.abort())
  c.route('https://www.google-analytics.com/**',lambda r:r.abort())
  c.add_init_script("window.__events=[];Object.defineProperty(window,'aquellasLunasTrackAnalyticsEvent',{configurable:true,get(){return (name,params)=>{window.__events.push({name,...params});return true}},set(){}})")
  return c
 for android,width in [(True,320),(True,390),(True,768),(False,1440),(False,390)]:
  c=context(android,width);p=c.new_page();errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
  for theme in ['dark','light']:
   p.goto(BASE+'/astro/app-android.php?source=menu',wait_until='networkidle')
   p.evaluate('(theme)=>document.documentElement.dataset.theme=theme',theme)
   assert p.locator('h1').count()==1
   assert p.locator('[data-app-presentation]').is_visible()
   qr=p.locator('.android-app-qr img').bounding_box();assert abs(qr['width']-qr['height'])<1 and qr['width']>=125
   assert p.locator('.android-app-artwork').evaluate('(el)=>el.currentSrc').split('/')[-1].startswith('promotion-landscape' if width>=700 else 'promotion-portrait')
   assert not p.locator('[data-android-app-banner]').count()
   assert p.evaluate('document.documentElement.scrollWidth <= innerWidth'),(width,theme)
   assert p.locator('[data-app-play="page_hero"]').get_attribute('href').startswith('https://play.google.com/store/apps/details?id=com.aquellaslunas.app')
   for img in p.locator('.android-app-page img').all():
    img.scroll_into_view_if_needed();p.wait_for_timeout(50)
    assert img.evaluate('(el)=>el.complete && el.naturalWidth>0'),img.get_attribute('src')
   assert [e for e in p.evaluate('__events') if e['name']=='app_presentation_view']==[{'name':'app_presentation_view','source':'menu','placement':'presentation','promotion_mode':'launch','platform':'android' if android else 'other'}]
   # Keep actual Play navigation out of QA; click and verify analytics without external requests.
   p.locator('[data-app-play="page_hero"]').evaluate("el=>el.addEventListener('click',e=>e.preventDefault())")
   p.locator('[data-app-play="page_hero"]').evaluate("el=>el.scrollIntoView({block:'center'})")
   p.locator('[data-app-play="page_hero"]').click()
   assert any(e['name']=='app_google_play_click' and e['source']=='menu' and e['placement']=='page_hero' for e in p.evaluate('__events'))
   if width in [390,1440]:
    p.locator('.android-app-gallery').evaluate_all("els=>els.forEach(el=>el.scrollTo({left:0,behavior:'instant'}))")
    p.evaluate('scrollTo(0,0)');p.screenshot(path=str(OUT/f'landing-{width}-{theme}-{android}.png'),full_page=True)
  assert not errors,errors
  rows.append({'platform':'Android' if android else 'desktop','width':width,'themes':'dark/light','landing':'passed'});c.close()
 # Banner/PWA variants use actual shared header markup with only admin-controlled values changed.
 for mode in ['launch','permanent','off']:
  for android in [True,False]:
   c=context(android);p=c.new_page();errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
   html=about.replace('content="launch"','content="'+mode+'"').replace('android-app-banner--launch','android-app-banner--'+mode)
   # A real PWA card's required hooks; exercise the existing PWA controller with actual deferred events.
   html=html.replace('</main>','<article data-install-card hidden><button data-install-action></button></article><button data-install-trigger hidden>Instalar</button><section data-install-guide></section></main>')
   if mode=='off': html=re.sub(r'<aside class="container android-app-banner.*?</aside>','',html,flags=re.S)
   p.route('**/astro/acerca-del-sitio.php*',lambda r:r.fulfill(status=200,body=html,content_type='text/html'))
   p.goto(BASE+'/astro/acerca-del-sitio.php?install=1',wait_until='networkidle')
   if mode!='off' and android:
    b=p.locator('[data-android-app-banner]');assert b.is_visible()
    assert p.locator('[data-install-card]').is_hidden() and p.locator('[data-install-trigger]').is_hidden()
    assert p.locator('[data-install-guide]').is_hidden()
    assert p.evaluate('aquellasLunasInstallContext.getInstallExperienceState().kind')=='native_app'
    assert not p.locator('[data-install-intent-dialog]').count()
    p.evaluate("dispatchEvent(Object.assign(new Event('beforeinstallprompt',{cancelable:true}),{prompt:()=>{},userChoice:Promise.resolve({outcome:'dismissed'})}))")
    assert p.locator('[data-install-card]').is_hidden()
    assert len([e for e in p.evaluate('__events') if e['name']=='app_banner_impression'])==1
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert b.bounding_box()['height']<270, 'Mobile banner is too tall'
    # Both explicit palettes have a readable foreground distinct from the surface.
    p.evaluate("document.documentElement.dataset.theme='light'")
    assert b.evaluate("e=>getComputedStyle(e).color")=='rgb(25, 37, 59)'
    p.screenshot(path=str(OUT/f'banner-{mode}-light.png'))
    p.evaluate("document.documentElement.dataset.theme='dark'")
    p.screenshot(path=str(OUT/f'banner-{mode}-dark.png'))
    launch_height=b.bounding_box()['height'] if mode=='launch' else launch_height
    if mode=='permanent':assert b.bounding_box()['height']<launch_height
    b.locator('[data-app-play]').evaluate("el=>el.addEventListener('click',e=>e.preventDefault())")
    b.locator('[data-app-play]').click()
    assert any(e['name']=='app_google_play_click' and e['source']=='banner' for e in p.evaluate('__events'))
    before=p.evaluate('Date.now()');b.locator('[data-app-dismiss]').click()
    assert b.is_hidden()
    until=p.evaluate('(k)=>Number(localStorage.getItem(k))',KEY)
    assert 30*86400000-1000<=until-before<=30*86400000+3000
    assert len([e for e in p.evaluate('__events') if e['name']=='app_banner_dismiss'])==1
    p.reload(wait_until='networkidle');assert b.is_hidden()
    assert not any(e['name']=='app_banner_impression' for e in p.evaluate('__events'))
    p.evaluate('(k)=>localStorage.setItem(k,Date.now()-1)',KEY);p.reload(wait_until='networkidle');assert b.is_visible()
    assert len([e for e in p.evaluate('__events') if e['name']=='app_banner_impression'])==1
    # localStorage denial must not crash either the promotion or the native-priority PWA path.
    p.add_init_script("Storage.prototype.getItem=function(){throw new Error('denied')};Storage.prototype.setItem=function(){throw new Error('denied')}")
    p.reload(wait_until='networkidle');assert b.is_visible();b.locator('[data-app-dismiss]').click();assert b.is_hidden()
   elif mode!='off':
    assert p.locator('[data-android-app-banner]').is_hidden()
    assert not any(e['name']=='app_banner_impression' for e in p.evaluate('__events'))
   else:
    assert not p.locator('[data-android-app-banner]').count()
    assert p.evaluate('aquellasLunasInstallContext.getInstallExperienceState().kind')!='native_app'
   assert not errors,errors
   rows.append({'mode':mode,'platform':'Android' if android else 'desktop','banner_and_pwa':'passed'});c.close()
 # QR scans have a distinct, allowlisted origin; arbitrary source strings are discarded.
 for source,expected in [('qr','qr'),('banner','banner'),('unknown','direct')]:
  c=context();p=c.new_page();p.goto(BASE+'/astro/app-android.php?source='+source,wait_until='networkidle')
  assert [e for e in p.evaluate('__events') if e['name']=='app_presentation_view'][0]['source']==expected
  c.close()
 # Progressive presentation remains readable, with working store links and QR, without JavaScript.
 c=browser.new_context(java_script_enabled=False);p=c.new_page();p.goto(BASE+'/astro/app-android.php')
 assert p.locator('h1').is_visible() and p.locator('[data-app-play="page_hero"]').is_visible();c.close()
 api.dispose();print(json.dumps({'status':'passed','checks':rows,'screenshots':str(OUT)},indent=2))
