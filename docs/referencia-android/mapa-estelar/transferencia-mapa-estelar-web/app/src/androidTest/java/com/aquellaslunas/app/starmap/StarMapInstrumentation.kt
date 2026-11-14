package com.aquellaslunas.app.starmap

import android.app.Instrumentation
import android.content.Intent
import android.graphics.Rect
import android.os.Bundle
import android.os.SystemClock
import android.view.InputDevice
import android.view.MotionEvent
import android.view.View
import android.view.ViewGroup
import androidx.compose.ui.semantics.SemanticsOwner
import androidx.compose.ui.semantics.SemanticsNode
import androidx.compose.ui.semantics.getOrNull
import android.view.accessibility.AccessibilityNodeInfo
import com.aquellaslunas.app.MainActivity
import com.aquellaslunas.app.observer.ObserverStore
import com.aquellaslunas.astronomy.ObserverLocation
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.runBlocking
import java.time.Instant
import kotlin.math.*

/** On-device SQLite/geometry/UI smoke. Never captures, reads or stores screenshots. */
class StarMapSmoke(private val runner: Instrumentation) {
    private val targetContext get()=runner.targetContext
    private val uiAutomation get()=runner.uiAutomation
    private fun waitForIdleSync()=runner.waitForIdleSync()
    fun run() {
        val output=Bundle()
        try {
            output.putString("stage","catalog")
            val begin=SystemClock.elapsedRealtime()
            val stars=StarMapCatalog.get(targetContext).load()
            check(stars.size==8387 && stars.map {it.id}.toSet().size==stars.size)
            check(stars.none {it.id==49473L || it.id==38528L})
            val constellationData=ConstellationCatalog.load(targetContext)
            check(constellationData.figures.size==88 && constellationData.figures.sumOf {it.segments.size}==695)
            check(constellationData.anchors.size==710 && constellationData.anchors.values.count {it.canonicalId==null}==2)
            val sites=listOf(ObserverLocation(-34.6,-58.4),ObserverLocation(51.48,0.0),
                ObserverLocation(35.68,139.65),ObserverLocation(90.0,0.0),ObserverLocation(-90.0,0.0))
            val counts=mutableListOf<Int>()
            for(site in sites) for(text in listOf("2026-11-08T03:00:00Z","2026-06-21T18:00:00Z")) {
                val frame=projectMapStars(stars,Instant.parse(text),site)
                check(frame.stars.isNotEmpty())
                check(frame.stars.all {hypot(it.disk.x,it.disk.y)<=1.0+1e-12})
                counts+=frame.stars.size
            }
            val site=runBlocking { ObserverStore(targetContext).settings.first().selected }
            check(site!=null) {"Configure an observer before the UI smoke"}
            var activity=runner.startActivitySync(Intent(targetContext,MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            waitForIdleSync()
            click("Explorar")
            click("Mapa del cielo")
            click("Mapa circular")
            output.putString("stage","map")
            val initialMap=awaitNode {it.contentDescription?.startsWith("Mapa circular del cielo:")==true}
            if(initialMap.stateDescription?.toString()!="Ampliación 1.00")click("Restablecer vista circular completa",description=true)
            click("Ahora")
            val map=awaitNode {it.contentDescription?.startsWith("Mapa circular del cielo:")==true}
            val bounds=Rect();map.getBoundsInScreen(bounds)
            check(bounds.width()>100 && bounds.height()>100)
            val now=projectMapStars(stars,Instant.now(),site.location)
            val target=now.stars.filter {hypot(it.disk.x,it.disk.y)<.25}.minBy {it.star.magnitude}
            val inset=28*targetContext.resources.displayMetrics.density
            val radius=min(bounds.width(),bounds.height())/2f-inset
            tap(bounds.exactCenterX()+(target.disk.x*radius).toFloat(),bounds.exactCenterY()+(target.disk.y*radius).toFloat())
            awaitNode {it.text?.toString()==target.star.name}
            awaitNode {it.text?.contains("Magnitud")==true && it.text?.contains(target.star.constellation)==true}
            hold("Ahora",650)
            awaitNode {it.text?.toString()=="Fecha y hora"}
            click("Cancelar")
            output.putString("stage","double_tap")
            fun zoom():Double=awaitNode {it.contentDescription?.startsWith("Mapa circular del cielo:")==true}.stateDescription.toString().substringAfterLast(' ').toDouble()
            var inspectedObjects=emptyList<SkyMapObject>()
            var inspectedReferences=emptyList<SkyMapReference>()
            var inspectedSelection=""
            var inspectedDirection:DirectionalSkyCamera?=null
            var inspectedBackground=SkyBackgroundStyle()
            fun inspectMap():Triple<SkyMapViewport,Rect,List<ProjectedMapStar>> {
                var result:Triple<SkyMapViewport,Rect,List<ProjectedMapStar>>?=null
                runner.runOnMainSync {
                    fun inspect(node:SemanticsNode,origin:IntArray) {
                        val circular=node.config.getOrNull(SkyMapCameraKey)
                        val direction=node.config.getOrNull(SkyDirectionalCameraKey)
                        if(circular!=null || direction!=null) {
                            val camera=circular ?: SkyMapViewport()
                            inspectedDirection=direction
                            inspectedBackground=node.config.getOrNull(SkyBackgroundStyleKey) ?: error("Missing background state")
                            inspectedObjects=node.config.getOrNull(SkyMapObjectsKey).orEmpty()
                            inspectedReferences=node.config.getOrNull(SkyMapReferencesKey).orEmpty()
                            val latinNames=constellationData.figures.map {it.name}.toSet()
                            check(inspectedReferences.filter {it.layer==SkyMapLayer.CONSTELLATION_NAMES}
                                .flatMap {it.labels}.all {it.second in latinNames && !it.second.contains(" · ")})
                            inspectedSelection=node.config.getOrNull(SkyMapSelectedBodyKey).orEmpty()
                            val b=node.boundsInRoot
                            result=Triple(camera,Rect(origin[0]+b.left.roundToInt(),origin[1]+b.top.roundToInt(),
                                origin[0]+b.right.roundToInt(),origin[1]+b.bottom.roundToInt()),node.config.getOrNull(SkyMapStarsKey)!!)
                        }
                        node.children.forEach {inspect(it,origin)}
                    }
                    fun visit(view:View) {
                        view.javaClass.methods.firstOrNull {it.name=="getSemanticsOwner" && it.parameterCount==0}?.let {
                            inspect((it.invoke(view) as SemanticsOwner).unmergedRootSemanticsNode,IntArray(2).also(view::getLocationOnScreen))
                        }
                        if(view is ViewGroup)for(i in 0 until view.childCount)visit(view.getChildAt(i))
                    }
                    visit(activity.window.decorView)
                }
                return checkNotNull(result)
            }
            fun mapBounds()=inspectMap().second
            fun camera()=inspectMap().first
            inspectMap()
            click("Opciones del mapa",description=true);click("Visualización")
            click("Realista")
            if(!inspectedBackground.milkyWay)click("Vía Láctea")
            val intensity=awaitNode {it.contentDescription?.toString()=="Intensidad de la Vía Láctea"}
            check(intensity.performAction(AccessibilityNodeInfo.AccessibilityAction.ACTION_SET_PROGRESS.id,
                Bundle().apply {putFloat(AccessibilityNodeInfo.ACTION_ARGUMENT_PROGRESS_VALUE,.65f)}))
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(500);inspectMap()
            check(inspectedBackground.realistic && inspectedBackground.milkyWay && abs(inspectedBackground.intensity-.65f)<.01)
            click("Ahora");SystemClock.sleep(600);inspectMap()
            val box=mapBounds()
            val r=min(box.width(),box.height())/2f-inset
            val x=box.exactCenterX()+(target.disk.x*r).toFloat()
            val y=box.exactCenterY()+(target.disk.y*r).toFloat()
            // Time exploration deliberately clears selection; restore it before
            // the existing gesture/selection sequence.
            tap(x,y);awaitNode {it.text?.toString()==target.star.name}
            tap(x,y,settle=false);SystemClock.sleep(60);tap(x,y)
            awaitNode {it.stateDescription?.toString()=="Ampliación 2.00"}
            fun verifySelection() {
                click("Quitar selección de estrella",description=true)
                val inspected=inspectMap();val view=inspected.first
                val b=inspected.second;val radius=min(b.width(),b.height())/2f-inset
                val at=view.forward(inspected.third.first {it.star.id==target.star.id}.disk)
                output.putString("selection_inspection","$view $b $at")
                val px=b.exactCenterX()+(at.x*radius).toFloat();val py=b.exactCenterY()+(at.y*radius).toFloat()
                check(px in b.left.toFloat()..b.right.toFloat() && py in b.top.toFloat()..b.bottom.toFloat())
                tap(px,py);awaitNode {it.text?.toString()==target.star.name}
            }
            // Transform around the tapped star: it remains at the same screen point.
            output.putString("stage","selection_after_double_tap");verifySelection()
            val dx=100f;val dy=50f
            drag(box.exactCenterX(),box.exactCenterY(),dx,dy)
            output.putString("pan_camera",camera().toString())
            output.putString("stage","selection_after_pan");verifySelection()
            val before=zoom()
            output.putString("stage","pinch_enlarge")
            pinch(box.exactCenterX(),box.exactCenterY(),70f,160f)
            awaitNode {it.contentDescription?.startsWith("Mapa circular del cielo:")==true &&
                (it.stateDescription?.toString()?.substringAfterLast(' ')?.toDoubleOrNull() ?: 0.0)>before}
            val after=zoom();check(after>before) {"Pinch did not enlarge map"}
            output.putString("pinch_zoom","$before -> $after")
            // Centred pinch scales pan around the screen centre, not the stars' radii.
            output.putString("stage","selection_after_pinch");verifySelection()
            output.putString("stage","pinch_reduce");pinch(box.exactCenterX(),box.exactCenterY(),160f,45f)
            awaitNode {it.contentDescription?.startsWith("Mapa circular del cielo:")==true &&
                (it.stateDescription?.toString()?.substringAfterLast(' ')?.toDoubleOrNull() ?: 99.0)<after}
            check(zoom()<after) {"Pinch did not reduce map"}
            // A fresh double tap ensures reset exists even when pinch reaches 1x.
            if(zoom()==1.0){tap(box.exactCenterX(),box.exactCenterY(),settle=false);SystemClock.sleep(60);tap(box.exactCenterX(),box.exactCenterY())}
            click("Restablecer vista circular completa",description=true)
            output.putString("stage","time_bar")
            awaitNode {it.stateDescription?.toString()=="Ampliación 1.00"}
            click("Una hora después",description=true)
            val stepped=Instant.parse(awaitNode {it.contentDescription?.toString()=="Fecha y hora del mapa"}.stateDescription.toString())
            click("Una hora antes",description=true)
            check(Instant.parse(awaitNode {it.contentDescription?.toString()=="Fecha y hora del mapa"}.stateDescription.toString())==stepped.minusSeconds(3600))
            fun readTime()=Instant.parse(awaitNode {it.contentDescription?.toString()=="Fecha y hora del mapa"}.stateDescription.toString())
            for(unit in SkyTimeUnit.entries)for(direction in listOf(-1,1)) {
                val expected=StarMapTimeNavigation.step(readTime(),site.location.zone,unit,direction)!!
                click("${if(unit==SkyTimeUnit.HOUR)"Una" else "Un"} ${unit.singular} ${if(direction<0)"antes" else "después"}",description=true)
                awaitNode {it.contentDescription?.toString()=="Fecha y hora del mapa" && it.stateDescription?.toString()==expected.toString()}
            }
            val minuteButton=awaitNode {it.contentDescription?.toString()=="Un minuto después"}
            val mb=Rect();minuteButton.getBoundsInScreen(mb)
            check(mb.width()>=32*targetContext.resources.displayMetrics.density-1 && mb.height()>=36*targetContext.resources.displayMetrics.density-1)
            val holdStart=readTime();val downTime=SystemClock.uptimeMillis()
            fun minuteEvent(action:Int) {
                val event=MotionEvent.obtain(downTime,SystemClock.uptimeMillis(),action,mb.exactCenterX(),mb.exactCenterY(),0).apply {source=InputDevice.SOURCE_TOUCHSCREEN}
                check(uiAutomation.injectInputEvent(event,true));event.recycle()
            }
            minuteEvent(MotionEvent.ACTION_DOWN);SystemClock.sleep(1400)
            val early=java.time.Duration.between(holdStart,readTime()).toMinutes()
            SystemClock.sleep(1400)
            val later=java.time.Duration.between(holdStart,readTime()).toMinutes()
            minuteEvent(MotionEvent.ACTION_UP);SystemClock.sleep(300)
            check(early>=3 && later-early>early) {"No acceleration: $early -> $later"}
            val released=readTime();SystemClock.sleep(350);check(released==readTime()) {"Repeat continued after release"}
            output.putString("time_bar_repeat","first 1.4s=$early; next 1.4s=${later-early}; stops on release")
            hold("Ahora",650);awaitNode {it.text?.toString()=="Fecha y hora"}
            click("Elegir fecha",description=true)
            val inputToggle=awaitNode {it.contentDescription?.toString()?.contains("entrada de texto",ignoreCase=true)==true}
            val inputBounds=Rect();inputToggle.getBoundsInScreen(inputBounds)
            tap(inputBounds.exactCenterX(),inputBounds.exactCenterY())
            val inputDate=awaitNode {it.className?.toString()=="android.widget.EditText"}
            check(inputDate.performAction(AccessibilityNodeInfo.ACTION_SET_TEXT,Bundle().apply {
                putCharSequence(AccessibilityNodeInfo.ACTION_ARGUMENT_SET_TEXT_CHARSEQUENCE,"29022024")
            }))
            click("Aplicar")
            click("Elegir hora",description=true)
            val toggle=awaitNode {it.viewIdResourceName=="android:id/toggle_mode"}
            val toggleBounds=Rect();toggle.getBoundsInScreen(toggleBounds)
            tap(toggleBounds.exactCenterX(),toggleBounds.exactCenterY())
            for((id,value)in listOf("input_hour" to "17","input_minute" to "42")) {
                val field=awaitNode {it.viewIdResourceName=="android:id/$id"}
                check(field.performAction(AccessibilityNodeInfo.ACTION_SET_TEXT,Bundle().apply {
                    putCharSequence(AccessibilityNodeInfo.ACTION_ARGUMENT_SET_TEXT_CHARSEQUENCE,value)
                }))
            }
            val ok=awaitNode {it.viewIdResourceName=="android:id/button1"}
            check(ok.performAction(AccessibilityNodeInfo.ACTION_CLICK))
            click("Aplicar")
            awaitNode {it.contentDescription?.toString()=="Fecha y hora del mapa" &&
                it.stateDescription?.toString()?.let(Instant::parse)?.atZone(site.location.zone)?.toLocalDateTime()==java.time.LocalDateTime.of(2024,2,29,17,42)}
            val selectedTime=readTime()
            click("Vista direccional");awaitNode {it.contentDescription?.toString()=="Vista direccional del cielo"}
            check(readTime()==selectedTime)
            click("Mapa circular");awaitNode {it.contentDescription?.startsWith("Mapa circular del cielo:")==true}
            check(readTime()==selectedTime)
            output.putString("time_bar","all 8 steps; accelerated hold/release; long-Now; arbitrary leap-date/time input; shared instant")
            click("Ahora")
            output.putString("stage","reference_layers")
            inspectMap()
            check(inspectedReferences.isEmpty())
            click("Opciones del mapa",description=true)
            click("Referencias")
            SkyMapLayer.entries.forEach {click(it.label)}
            // Dismiss the menu without touching the plotted sky.
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(1000)
            inspectMap()
            check(inspectedReferences.map {it.layer}.toSet()==SkyMapLayer.entries.toSet())
            check(inspectedReferences.all {it.segments.isNotEmpty() || it.labels.isNotEmpty()})
            output.putString("stage","body_locator")
            val bodyTarget=inspectedObjects.filter {it.disk!=null}.minBy {hypot(it.disk!!.x,it.disk.y)}
            click("Opciones del mapa",description=true);click("Localizar");click(bodyTarget.body.label)
            awaitNode {it.text?.toString()==bodyTarget.body.label}
            val centred=inspectMap().first.forward(bodyTarget.disk!!)
            check(hypot(centred.x,centred.y)<.002) {"Body not centred: $centred"}
            fun verifyBodySelection() {
                click("Quitar selección de astro",description=true)
                val view=inspectMap();val b=view.second
                val actual=inspectedObjects.single {it.body==bodyTarget.body}.disk!!
                val p=view.first.forward(actual);val rr=min(b.width(),b.height())/2f-inset
                tap(b.exactCenterX()+(p.x*rr).toFloat(),b.exactCenterY()+(p.y*rr).toFloat())
                SystemClock.sleep(300);inspectMap()
                check(inspectedSelection==bodyTarget.body.id) {"Body touch missed: ${bodyTarget.body.id} $p ${view.first} $b -> $inspectedSelection"}
                awaitNode {it.text?.toString()==bodyTarget.body.label}
            }
            verifyBodySelection()
            val bodyBox=mapBounds()
            tap(bodyBox.exactCenterX(),bodyBox.exactCenterY(),settle=false);SystemClock.sleep(60);tap(bodyBox.exactCenterX(),bodyBox.exactCenterY())
            drag(bodyBox.exactCenterX(),bodyBox.exactCenterY(),65f,30f)
            verifyBodySelection()
            // Use a real touch for the overlay after the detail pane changes its
            // semantics IDs; accessibility may still resolve a cached action ID.
            val resetNode=awaitNode {it.contentDescription?.toString()=="Restablecer vista circular completa"}
            val resetBounds=Rect();resetNode.getBoundsInScreen(resetBounds)
            tap(resetBounds.exactCenterX(),resetBounds.exactCenterY())
            SystemClock.sleep(300)
            check(camera().zoom==1.0)
            check(inspectedSelection==bodyTarget.body.id)
            click("Quitar selección de astro",description=true)
            click("Opciones del mapa",description=true);click("Referencias")
            SkyMapLayer.entries.forEach {click(it.label)}
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(500);inspectMap();check(inspectedReferences.isEmpty())
            output.putString("objects",inspectedObjects.joinToString {"${it.body.id}:${"%.2f".format(java.util.Locale.US,it.horizontal.altitudeDegrees)}"})
            output.putString("selected_body",bodyTarget.body.label)
            output.putString("stage","directional_view")
            click("Una hora después",description=true) // freeze time during camera assertions
            SystemClock.sleep(400);inspectMap()
            val visibleBody=inspectedObjects.filter {it.disk!=null}.minBy {hypot(it.disk!!.x,it.disk.y)}
            click("Opciones del mapa",description=true);click("Localizar");click(visibleBody.body.label)
            click("Vista direccional");SystemClock.sleep(400);inspectMap()
            check(inspectedDirection!=null)
            check(inspectedDirection!!.pose.forward.dot(SkyVector.fromDisk(visibleBody.disk!!))>.99999)
            val directionalBox=mapBounds()
            val initialDirection=inspectedDirection!!
            drag(directionalBox.exactCenterX(),directionalBox.exactCenterY(),-120f,80f)
            inspectMap();check(inspectedDirection!=initialDirection)
            val oldFov=inspectedDirection!!.verticalFov
            pinch(directionalBox.exactCenterX(),directionalBox.exactCenterY(),70f,160f)
            inspectMap();check(inspectedDirection!!.verticalFov<oldFov)
            click("Centrar");inspectMap()
            check(inspectedDirection!!.pose.forward.dot(SkyVector.fromDisk(visibleBody.disk!!))>.99999)
            click("Quitar selección de astro",description=true)
            val scene=inspectMap();val directionalCamera=inspectedDirection!!;val b=scene.second
            val projection=PerspectiveSkyProjection(directionalCamera,b.width().toDouble()/b.height())
            val starTarget=scene.third.mapNotNull {star->projection.project(star.direction)?.takeIf {abs(it.x)<.65 && abs(it.y)<.65}?.let {star to it}}
                .filter {(star,_)->inspectedObjects.none {obj->obj.disk?.let {point->
                    val p=projection.project(SkyVector.fromDisk(point));val q=projection.project(star.direction)
                    p!=null && q!=null && hypot((p.x-q.x)*b.width()/2,(p.y-q.y)*b.height()/2)<touchPixels()
                } ?: false}}
                .minBy {it.first.star.magnitude}
            tap(b.exactCenterX()+(starTarget.second.x*b.width()/2).toFloat(),b.exactCenterY()+(starTarget.second.y*b.height()/2).toFloat())
            awaitNode {it.text?.toString()==starTarget.first.star.name}
            click("Centrar");inspectMap()
            check(inspectedDirection!!.pose.forward.dot(starTarget.first.direction)>.99999)
            click("Mapa circular");val circularAgain=inspectMap().first
            val centeredStar=circularAgain.forward(starTarget.first.disk)
            check(hypot(centeredStar.x,centeredStar.y)<.002)
            click("Vista direccional");inspectMap()
            check(inspectedDirection!!.pose.forward.dot(starTarget.first.direction)>.99999)
            click("Opciones del mapa",description=true);click("Referencias")
            SkyMapLayer.entries.forEach {click(it.label)}
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(500);inspectMap();check(inspectedReferences.size==SkyMapLayer.entries.size)
            click("Mapa circular");inspectMap();check(inspectedReferences.size==SkyMapLayer.entries.size)
            click("Vista direccional");inspectMap();check(inspectedReferences.size==SkyMapLayer.entries.size)
            val beforeTime=inspectedDirection!!
            
            click("Una hora después",description=true);SystemClock.sleep(500);inspectMap()
            check(inspectedDirection==beforeTime)
            
            click("Opciones del mapa",description=true);click("Referencias")
            SkyMapLayer.entries.forEach {click(it.label)}
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            click("Restablecer encuadre direccional",description=true);inspectMap()
            check(inspectedDirection==DirectionalSkyCamera())
            click("Ahora")
            output.putString("directional","turn,tilt,pinch,body_center,star_touch,star_center,view_switch,layers,time,reset")
            output.putString("stage","immersive_portrait")
            // Select and freeze an actual body before changing window/layout.
            click("Una hora después",description=true)
            SystemClock.sleep(400);inspectMap()
            val immersedBody=inspectedObjects.first {it.disk!=null}
            click("Opciones del mapa",description=true);click("Localizar");click(immersedBody.body.label)
            val normalBounds=mapBounds();val normalCamera=inspectedDirection!!
            val priorOrientation=activity.requestedOrientation
            click("Entrar en pantalla completa",description=true);SystemClock.sleep(500)
            dismissSystemImmersiveTip()
            val portrait=inspectMap()
            check(inspectedDirection==normalCamera && inspectedSelection==immersedBody.body.id)
            check(portrait.second.height()>normalBounds.height())
            check(portrait.second.width()>=normalBounds.width())
            check(portrait.second.height()>=activity.resources.displayMetrics.heightPixels*.9)
            output.putString("viewport_portrait","$normalBounds -> ${portrait.second}")
            
            click("Una hora después",description=true)
            
            // Exercise each new layer separately inside the full-screen viewer.
            click("Opciones del mapa",description=true);click("Referencias")
            click("Figuras de constelaciones")
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(500);inspectMap()
            check(inspectedReferences.map {it.layer}==listOf(SkyMapLayer.CONSTELLATION_FIGURES))
            check(inspectedReferences.single().segments.isNotEmpty() && inspectedReferences.single().labels.isEmpty())
            click("Opciones del mapa",description=true);click("Referencias")
            click("Figuras de constelaciones");click("Nombres de constelaciones")
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(500);inspectMap()
            check(inspectedReferences.map {it.layer}==listOf(SkyMapLayer.CONSTELLATION_NAMES))
            check(inspectedReferences.single().segments.isEmpty() && inspectedReferences.single().labels.isNotEmpty())
            click("Opciones del mapa",description=true);click("Referencias");click("Figuras de constelaciones")
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(500);inspectMap();check(inspectedReferences.size==2)
            inspectMap();check(inspectedDirection==normalCamera && inspectedSelection==immersedBody.body.id)
            val portraitPositions=inspectedObjects.associate {it.body to it.horizontal}
            output.putString("stage","immersive_landscape")
            fun rotate(rotation:Int) {
                val monitor=runner.addMonitor(MainActivity::class.java.name,null,false)
                check(uiAutomation.setRotation(rotation))
                val recreated=monitor.waitForActivityWithTimeout(7000)
                if(recreated!=null)activity=recreated
                runner.removeMonitor(monitor)
                SystemClock.sleep(800);waitForIdleSync()
                awaitNode {it.contentDescription?.toString()=="Vista direccional del cielo"}
            }
            rotate(android.app.UiAutomation.ROTATION_FREEZE_90)
            val landscape=inspectMap()
            check(landscape.second.width()>landscape.second.height())
            check(inspectedDirection==normalCamera && inspectedSelection==immersedBody.body.id)
            check(inspectedObjects.associate {it.body to it.horizontal}==portraitPositions) {"Ephemeris instant/location changed on rotation"}
            val lb=landscape.second
            drag(lb.exactCenterX(),lb.exactCenterY(),-75f,30f)
            val landscapeCamera=inspectMap().let {inspectedDirection!!}
            check(landscapeCamera!=normalCamera)
            pinch(lb.exactCenterX(),lb.exactCenterY(),60f,110f)
            inspectMap();check(inspectedDirection!!.verticalFov<landscapeCamera.verticalFov)
            val afterLandscapeGesture=inspectedDirection!!
            
            click("Una hora después",description=true)
            SystemClock.sleep(400);inspectMap()
            val landscapePositions=inspectedObjects.associate {it.body to it.horizontal}
            click("Salir de pantalla completa",description=true);SystemClock.sleep(400);inspectMap()
            check(inspectedDirection==afterLandscapeGesture && inspectedSelection==immersedBody.body.id)
            check(activity.requestedOrientation==priorOrientation)
            output.putString("normal_landscape_viewport",mapBounds().toString())
            output.putString("viewport_landscape",landscape.second.toString())
            click("Entrar en pantalla completa",description=true)
            dismissSystemImmersiveTip()
            rotate(android.app.UiAutomation.ROTATION_FREEZE_0)
            inspectMap();check(inspectedDirection==afterLandscapeGesture && inspectedSelection==immersedBody.body.id)
            check(inspectedObjects.associate {it.body to it.horizontal}==landscapePositions)
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(500);inspectMap()
            awaitNode {it.contentDescription?.toString()=="Entrar en pantalla completa"}
            check(inspectedDirection==afterLandscapeGesture && inspectedSelection==immersedBody.body.id)
            check(activity.requestedOrientation==priorOrientation)
            check(uiAutomation.setRotation(android.app.UiAutomation.ROTATION_UNFREEZE))
            click("Quitar selección de astro",description=true)
            click("Ahora");click("Restablecer encuadre direccional",description=true)
            inspectMap()
            check(inspectedBackground.realistic && inspectedBackground.milkyWay && abs(inspectedBackground.intensity-.65f)<.01)
            click("Opciones del mapa",description=true);click("Visualización")
            click("Información del fondo")
            awaitNode {it.text?.toString()?.contains("ESO/S. Brunier")==true}
            click("Cerrar")
            click("Opciones del mapa",description=true);click("Visualización");click("Negro")
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            SystemClock.sleep(300);inspectMap();check(!inspectedBackground.realistic && inspectedBackground.milkyWay)
            click("Mapa circular");inspectMap();check(!inspectedBackground.realistic && inspectedBackground.milkyWay)
            click("Vista direccional")
            click("Opciones del mapa",description=true);click("Visualización");click("Realista")
            uiAutomation.performGlobalAction(android.accessibilityservice.AccessibilityService.GLOBAL_ACTION_BACK)
            output.putString("background","realistic+texture gestures,circular,directional,immersive,rotation; black+texture; slider; credit")
            output.putString("background_texture_bytes",MilkyWayTexture.allocatedBytes.toString())
            output.putString("constellations","88 figures,695 segments,710 anchors; independent layers; circular,directional,immersive,rotation,zoom,time")
            output.putString("immersive","portrait,landscape,rotation_state,gestures,selection,time,exit,back,orientation_restore")
            // Heading back -> index; reopening the tool exercises the shared route.
            output.putString("status","ok")
            output.putString("visible_counts",counts.joinToString(","))
            output.putString("selected_star",target.star.name)
            output.putString("catalog_points",stars.size.toString())
            output.putString("controls","double_tap,pan,pinch_in_out,transformed_selection,reset,time_bar,hour_step,now,reference_layers,body_locator,body_transformed_selection")
            output.putString("elapsed_ms",(SystemClock.elapsedRealtime()-begin).toString())
            runner.finish(android.app.Activity.RESULT_OK,output)
        } catch(t:Throwable) {
            runCatching {uiAutomation.setRotation(android.app.UiAutomation.ROTATION_UNFREEZE)}
            output.putString("status","failed: ${t.javaClass.simpleName}: ${t.message}")
            output.putString("trace",t.stackTrace.take(3).joinToString(";"))
            runner.finish(0,output)
        }
    }
    private fun touchPixels()=24*targetContext.resources.displayMetrics.density
    private fun dismissSystemImmersiveTip() {
        fun find(node:AccessibilityNodeInfo?):AccessibilityNodeInfo? {
            if(node==null)return null
            if(node.packageName?.toString()=="com.android.systemui" && node.text?.toString() in setOf("Got it","Entendido"))return node
            for(i in 0 until node.childCount)find(node.getChild(i))?.let {return it}
            return null
        }
        if(android.os.Build.VERSION.SDK_INT>=33)uiAutomation.clearCache()
        find(uiAutomation.rootInActiveWindow)?.let {node->
            val bounds=Rect();node.getBoundsInScreen(bounds);tap(bounds.exactCenterX(),bounds.exactCenterY())
        }
    }
    private fun awaitNode(predicate:(AccessibilityNodeInfo)->Boolean):AccessibilityNodeInfo {
        if(android.os.Build.VERSION.SDK_INT>=33)uiAutomation.clearCache()
        val deadline=SystemClock.elapsedRealtime()+15000
        while(SystemClock.elapsedRealtime()<deadline) {
            fun visit(node:AccessibilityNodeInfo?):AccessibilityNodeInfo? {
                if(node==null)return null
                if(predicate(node))return node
                for(i in 0 until node.childCount)visit(node.getChild(i))?.let {return it}
                return null
            }
            visit(uiAutomation.rootInActiveWindow)?.let {return it}
            SystemClock.sleep(150)
        }
        error("Expected UI node unavailable")
    }
    private fun click(value:String,description:Boolean=false) {
        var node=awaitNode {if(description)it.contentDescription?.toString()==value else it.text?.toString()==value}
        while(!node.isClickable && node.parent!=null)node=node.parent
        val bounds=Rect();node.getBoundsInScreen(bounds)
        check(!bounds.isEmpty) {"No visible bounds for $value"}
        tap(bounds.exactCenterX(),bounds.exactCenterY())
    }
    private fun hold(description:String,duration:Long) {
        val node=awaitNode {it.contentDescription?.toString()==description}
        val b=Rect();node.getBoundsInScreen(b)
        val t=SystemClock.uptimeMillis()
        for(action in listOf(MotionEvent.ACTION_DOWN,MotionEvent.ACTION_UP)) {
            val e=MotionEvent.obtain(t,SystemClock.uptimeMillis(),action,b.exactCenterX(),b.exactCenterY(),0).apply {source=InputDevice.SOURCE_TOUCHSCREEN}
            check(uiAutomation.injectInputEvent(e,true));e.recycle()
            if(action==MotionEvent.ACTION_DOWN)SystemClock.sleep(duration)
        }
        waitForIdleSync();SystemClock.sleep(250)
    }
    private fun tap(x:Float,y:Float,settle:Boolean=true) {
        val time=SystemClock.uptimeMillis()
        for(action in listOf(MotionEvent.ACTION_DOWN,MotionEvent.ACTION_UP)) {
            val event=MotionEvent.obtain(time,SystemClock.uptimeMillis(),action,x,y,0).apply {source=InputDevice.SOURCE_TOUCHSCREEN}
            check(uiAutomation.injectInputEvent(event,true));event.recycle()
        }
        waitForIdleSync()
        if(settle)SystemClock.sleep(350) // let single-tap timeout finish before the next distinct gesture
    }
    private fun drag(x:Float,y:Float,dx:Float,dy:Float) {
        val time=SystemClock.uptimeMillis()
        for(i in 0..3) {
            val action=when(i){0->MotionEvent.ACTION_DOWN;3->MotionEvent.ACTION_UP;else->MotionEvent.ACTION_MOVE}
            val fraction=if(i==0)0f else if(i==1).5f else 1f
            val event=MotionEvent.obtain(time,SystemClock.uptimeMillis(),action,x+dx*fraction,y+dy*fraction,0).apply {source=InputDevice.SOURCE_TOUCHSCREEN}
            check(uiAutomation.injectInputEvent(event,true));event.recycle();SystemClock.sleep(25)
        }
        waitForIdleSync()
    }
    private fun pinch(x:Float,y:Float,start:Float,end:Float) {
        val time=SystemClock.uptimeMillis()
        val props=Array(2){i->MotionEvent.PointerProperties().apply {id=i;toolType=MotionEvent.TOOL_TYPE_FINGER}}
        fun send(action:Int,count:Int,distance:Float) {
            val coords=Array(count){i->MotionEvent.PointerCoords().apply {this.x=x+(if(i==0)-distance else distance);this.y=y;pressure=1f;size=1f}}
            val event=MotionEvent.obtain(time,SystemClock.uptimeMillis(),action,count,props,coords,0,0,1f,1f,0,0,InputDevice.SOURCE_TOUCHSCREEN,0)
            check(uiAutomation.injectInputEvent(event,true));event.recycle();SystemClock.sleep(20)
        }
        send(MotionEvent.ACTION_DOWN,1,start)
        send(MotionEvent.ACTION_POINTER_DOWN or (1 shl MotionEvent.ACTION_POINTER_INDEX_SHIFT),2,start)
        for(i in 1..10)send(MotionEvent.ACTION_MOVE,2,start+(end-start)*i/10)
        send(MotionEvent.ACTION_POINTER_UP or (1 shl MotionEvent.ACTION_POINTER_INDEX_SHIFT),2,end)
        send(MotionEvent.ACTION_UP,1,end)
        waitForIdleSync()
        SystemClock.sleep(200)
    }
}
