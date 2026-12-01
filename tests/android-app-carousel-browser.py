"""Read-only local carousel checks with real Chromium desktop/mobile viewports."""
import os,json
from pathlib import Path
from playwright.sync_api import sync_playwright
BASE=os.environ.get('BASE_URL','http://127.0.0.1:18080')
OUT=Path('/tmp/android-app-carousel-review');OUT.mkdir(exist_ok=True)
with sync_playwright() as pw:
 browser=pw.chromium.connect_over_cdp(os.environ.get('CHROMIUM_CDP','http://127.0.0.1:19223'))
 results=[]
 for width in [320,390,768,1440]:
  context=browser.new_context(viewport={'width':width,'height':950},is_mobile=width<600,has_touch=width<600)
  context.add_cookies([{'name':'astro_location_intro_seen','value':'1','url':BASE}])
  context.route('https://www.googletagmanager.com/**',lambda r:r.abort())
  context.route('https://www.google-analytics.com/**',lambda r:r.abort())
  page=context.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
  response=page.goto(BASE+'/astro/app-android.php',wait_until='networkidle');assert response.status==200
  assert page.locator('[data-app-carousel]').count()==2
  assert page.locator('.android-app-phone').count()==10
  assert page.locator('.android-app-phone__buttons[aria-hidden=true]').count()==10
  assert page.locator('.android-app-phone__status[aria-hidden=true]').count()==4
  assert page.locator('.android-app-phone__dock[aria-hidden=true]').count()==4
  assert page.locator('[data-phone-app]').count()==20
  assert page.locator('.android-app-wear .android-app-phone').count()==0
  assert page.locator('#app-widgets-gallery img[src*=widget-real-]').count()==4
  assert page.locator('#app-widgets-gallery figcaption').all_text_contents()==['Reloj astronómico','Fase lunar','Calendario mensual de fases lunares','Calendario solar y lunar']
  assert page.locator('#app-wear-title').inner_text()=='Información lunar en tu muñeca'
  for theme in ['dark','light']:
   page.evaluate('(t)=>document.documentElement.dataset.theme=t',theme)
   assert page.evaluate('document.documentElement.scrollWidth<=innerWidth'),(width,theme)
   for index,carousel in enumerate(page.locator('[data-app-carousel]').all()):
    track=carousel.locator('.android-app-gallery');previous=carousel.locator('[data-carousel-previous]');nxt=carousel.locator('[data-carousel-next]');dots=carousel.locator('[data-carousel-positions] button')
    track.evaluate("el=>{el.scrollTo({left:0,behavior:'instant'});el.scrollIntoView({block:'center'});}");page.wait_for_timeout(100)
    assert track.evaluate("el=>getComputedStyle(el).scrollbarWidth")=='none'
    assert previous.is_hidden(),(width,theme,index,track.evaluate('el=>el.scrollLeft'))
    overflow=track.evaluate('el=>el.scrollWidth-el.clientWidth>2')
    assert nxt.is_visible()==overflow
    if overflow:
     assert dots.count()>1 and dots.first.get_attribute('aria-current')=='true'
     before=track.evaluate('el=>el.scrollLeft');nxt.click();page.wait_for_timeout(600)
     assert track.evaluate('el=>el.scrollLeft')>before
     assert previous.is_visible()
     dots.last.click();nxt.wait_for(state='hidden',timeout=5000)
     assert nxt.is_hidden() and previous.is_visible()
     assert dots.last.get_attribute('aria-current')=='true'
     previous.click();page.wait_for_timeout(600);assert nxt.is_visible()
     track.focus();track.press('Home');previous.wait_for(state='hidden',timeout=5000);assert previous.is_hidden()
     track.press('End');nxt.wait_for(state='hidden',timeout=5000);assert nxt.is_hidden()
     track.press('ArrowLeft');page.wait_for_timeout(600);assert nxt.is_visible()
     track.press('Home');page.wait_for_timeout(600)
    else:assert carousel.locator('[data-carousel-positions]').is_hidden()
    for image in track.locator('img').all():
     image.scroll_into_view_if_needed();page.wait_for_timeout(70)
     assert image.evaluate('el=>el.complete&&el.naturalWidth>0')
     assert image.evaluate('el=>Math.abs(el.width/el.height-el.naturalWidth/el.naturalHeight)<0.01')
     assert image.evaluate('el=>{const a=el.getBoundingClientRect(),b=el.closest(".android-app-phone__screen").getBoundingClientRect();return a.top>=b.top&&a.bottom<=b.bottom+1}')
     assert image.locator('..').evaluate('el=>Math.abs(el.clientWidth/el.clientHeight-266/608)<0.005')
     assert image.evaluate('el=>{const screen=el.parentElement,box=el.getBoundingClientRect(),top=screen.getBoundingClientRect().top;const dock=screen.querySelector(".android-app-phone__dock");return dock?box.top>screen.querySelector(".android-app-phone__status").getBoundingClientRect().bottom&&box.bottom<dock.getBoundingClientRect().top:box.top>=top+12}')
    track.evaluate("el=>el.scrollTo({left:0,behavior:'instant'})");page.wait_for_timeout(100)
    # Capture the shared appearance for visual inspection.
    if width in [390,1440]:carousel.screenshot(path=str(OUT/f'carousel-{index}-{width}-{theme}.png'))
   wear=page.locator('.android-app-wear img');wear.scroll_into_view_if_needed();page.wait_for_timeout(100)
   assert wear.evaluate('el=>el.complete&&el.naturalWidth===1254&&Math.abs(el.width-el.height)<1')
   if width in [390,1440]:page.locator('.android-app-wear').screenshot(path=str(OUT/f'wear-{width}-{theme}.png'))
  if width==390:
   track=page.locator('#app-widgets-gallery');track.evaluate("el=>{el.scrollTo({left:0,behavior:'instant'});el.scrollIntoView({block:'center',behavior:'instant'})}");page.wait_for_timeout(300)
   box=track.bounding_box();y=box['y']+80  # Start on the image, away from the overlaid navigation button.
   cdp=context.new_cdp_session(page)
   cdp.send('Input.dispatchTouchEvent',{'type':'touchStart','touchPoints':[{'x':310,'y':y}]})
   for x in [280,240,200,160,120,80]:
    cdp.send('Input.dispatchTouchEvent',{'type':'touchMove','touchPoints':[{'x':x,'y':y}]});page.wait_for_timeout(50)
   cdp.send('Input.dispatchTouchEvent',{'type':'touchEnd','touchPoints':[]});page.wait_for_timeout(800)
   assert track.evaluate('el=>el.scrollLeft')>20,('Touch gesture did not move widgets',box,y)
   assert '/app-android.php' in page.url
  # Recompute controls after resizing without reloading, including a no-overflow layout.
  page.set_viewport_size({'width':1600,'height':950});page.wait_for_timeout(200)
  track=page.locator('#app-widgets-gallery')
  bounds=track.evaluate('el=>({left:el.scrollLeft,max:el.scrollWidth-el.clientWidth})')
  widget=page.locator('[data-app-carousel]').nth(1)
  assert widget.locator('[data-carousel-next]').is_visible()==(bounds['left']<bounds['max']-2)
  assert widget.locator('[data-carousel-previous]').is_visible()==(bounds['left']>2)
  assert not errors,errors
  results.append({'width':width,'themes':'dark/light','controls_keyboard_touch_images':'passed'});context.close();print(f'OK carousel viewport {width}',flush=True)
 context=browser.new_context(java_script_enabled=False);page=context.new_page();page.goto(BASE+'/astro/app-android.php')
 assert page.locator('[data-app-carousel]').count()==2 and page.locator('#app-widgets-gallery').is_visible()
 assert page.locator('[data-carousel-next]:visible').count()==0
 context.close()
 print(json.dumps({'status':'passed','checks':results,'screenshots':str(OUT)},indent=2))
