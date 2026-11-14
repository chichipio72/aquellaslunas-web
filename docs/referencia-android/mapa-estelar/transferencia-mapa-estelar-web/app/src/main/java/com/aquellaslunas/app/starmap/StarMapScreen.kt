package com.aquellaslunas.app.starmap

import android.graphics.Paint
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.detectTransformGestures
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Rect
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.clipPath
import androidx.compose.ui.graphics.drawscope.drawIntoCanvas
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.semantics.SemanticsPropertyKey
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.repeatOnLifecycle
import com.aquellaslunas.app.design.*
import com.aquellaslunas.app.home.ObserverProfile
import com.aquellaslunas.app.sky.CivilDay
import com.aquellaslunas.astronomy.ObserverLocation
import com.aquellaslunas.astronomy.Astronomy
import com.aquellaslunas.app.observer.LocalVisibilityMode
import com.aquellaslunas.app.home.HomeFormat
import com.aquellaslunas.astronomy.engine.FixedEquatorialSkyFrame
import kotlinx.coroutines.*
import java.time.*
import java.util.Locale
import kotlin.math.*

data class StarMapEntry(val token: Int, val instant: Instant)
// Test-only inspection through the semantics tree; no accessibility text or UI.
internal val SkyMapCameraKey = SemanticsPropertyKey<SkyMapViewport>("SkyMapCamera")
internal val SkyMapStarsKey = SemanticsPropertyKey<List<ProjectedMapStar>>("SkyMapStars")
internal val SkyMapObjectsKey = SemanticsPropertyKey<List<SkyMapObject>>("SkyMapObjects")
internal val SkyMapReferencesKey = SemanticsPropertyKey<List<SkyMapReference>>("SkyMapReferences")
internal val SkyMapSelectedBodyKey = SemanticsPropertyKey<String>("SkyMapSelectedBody")
internal val SkyDirectionalCameraKey = SemanticsPropertyKey<DirectionalSkyCamera>("SkyDirectionalCamera")
internal val SkyBackgroundStyleKey = SemanticsPropertyKey<SkyBackgroundStyle>("SkyBackgroundStyle")
data class ProjectedMapStar(val star: MapStar, val disk: SkyDiskPoint) {
    val direction=SkyVector.fromDisk(disk)
}
data class StarMapFrame(val instant: Instant, val location: ObserverLocation, val stars: List<ProjectedMapStar>,val overlay:SkyMapOverlay?=null)

/** Pure, cancellable batch; no astronomy or database work in Canvas/recomposition. */
fun projectMapStars(stars: List<MapStar>, instant: Instant, location: ObserverLocation, check: () -> Unit = {}): StarMapFrame {
    val frame = FixedEquatorialSkyFrame(instant, location)
    val visible = buildList {
        stars.forEachIndexed { i, star ->
            if (i % 128 == 0) check()
            val horizontal = frame.horizontal(star.raDegrees, star.decDegrees)
            SkyDiskProjection.project(horizontal.altitudeDegrees, horizontal.azimuthDegrees ?: 0.0)?.let {
                add(ProjectedMapStar(star,it))
            }
        }
    }
    check()
    return StarMapFrame(instant,location,visible)
}

@Composable fun StarMapScreen(observer: ObserverProfile?, configure: () -> Unit,
    modifier: Modifier = Modifier, entry: StarMapEntry? = null, astronomy:Astronomy,
    immersive:Boolean=false,onImmersiveChange:(Boolean)->Unit={},
    skyBrightnessSource:SkyBrightnessSource=UnconfiguredSkyBrightnessSource) {
    // null means a live clock; a selected/event instant stays fixed across navigation
    // and Activity recreation. The screen's shared SaveableStateProvider owns it.
    var fixedTime by rememberSaveable { mutableStateOf<String?>(null) }
    var handledEntry by rememberSaveable { mutableStateOf<Int?>(null) }
    var selectedId by rememberSaveable { mutableStateOf<Long?>(null) }
    var selectedBody by rememberSaveable {mutableStateOf<String?>(null)}
    var locatedKey by rememberSaveable {mutableStateOf<String?>(null)}
    var locateToken by rememberSaveable {mutableIntStateOf(0)}
    var handledLocateToken by rememberSaveable {mutableIntStateOf(0)}
    var mapAspect by remember {mutableDoubleStateOf(1.0)}
    var layerMask by rememberSaveable {mutableIntStateOf(0)}
    var realistic by rememberSaveable {mutableStateOf(false)}
    var milkyWay by rememberSaveable {mutableStateOf(false)}
    var milkyIntensity by rememberSaveable {mutableFloatStateOf(.55f)}
    var centerValues by rememberSaveable {mutableStateOf<DoubleArray?>(null)}
    var centerToken by rememberSaveable {mutableIntStateOf(0)}
    var directional by rememberSaveable {mutableStateOf(false)}
    var circleValues by rememberSaveable {mutableStateOf(doubleArrayOf(1.0,0.0,0.0))}
    var directionValues by rememberSaveable {mutableStateOf(doubleArrayOf(0.0,30.0,60.0))}
    var framedEntry by rememberSaveable {mutableStateOf<Int?>(null)}
    var previousMode by rememberSaveable {mutableStateOf(false)}
    var handledCenter by rememberSaveable {mutableIntStateOf(0)}
    fun circle()=SkyMapViewport(circleValues[0],circleValues[1],circleValues[2])
    fun direction()=DirectionalSkyCamera(directionValues[0],directionValues[1],directionValues[2])
    fun saveCircle(v:SkyMapViewport) {circleValues=doubleArrayOf(v.zoom,v.panX,v.panY)}
    fun saveDirection(v:DirectionalSkyCamera) {directionValues=doubleArrayOf(v.azimuth,v.altitude,v.verticalFov)}
    LaunchedEffect(directional) {
        if(previousMode!=directional) {
            if(directional)saveDirection(DirectionalSkyCamera.fromCircular(circle(),direction()))
            else saveCircle(DirectionalSkyCamera.toCircular(direction(),circle()))
            previousMode=directional
        }
    }
    LaunchedEffect(centerToken) {
        if(handledCenter!=centerToken)centerValues?.let {p->
            val point=SkyDiskPoint(p[0],p[1])
            if(directional)saveDirection(direction().aim(SkyVector.fromDisk(point)))
            else {val z=max(2.0,circle().zoom);saveCircle(SkyMapViewport(z,-point.x*z,-point.y*z))}
        }
        handledCenter=centerToken
    }
    val visibility=LocalVisibilityMode.current
    val overlaySource=remember(astronomy){SkyMapObjects(astronomy)}
    var editing by rememberSaveable { mutableStateOf(false) }
    var retry by remember { mutableIntStateOf(0) }
    LaunchedEffect(entry?.token) {
        if(entry!=null && handledEntry!=entry.token) {
            fixedTime=entry.instant.toString();handledEntry=entry.token;selectedId=null;selectedBody=null;locatedKey=null
        }
    }
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    val now by produceState(Instant.now(), lifecycle, fixedTime, retry) {
        lifecycle.repeatOnLifecycle(Lifecycle.State.RESUMED) {
            do { value=Instant.now(); if(fixedTime!=null) break; delay(30_000) } while(isActive)
        }
    }
    val instant = fixedTime?.let(Instant::parse) ?: now
    val context = LocalContext.current.applicationContext
    val catalog = remember(context) { StarMapCatalog.get(context) }
    val magnitudeStore=remember(context) {SkyMagnitudeStore(context)}
    var magnitudePreference by remember {mutableStateOf(magnitudeStore.load())}
    data class LocatedRecommendation(val point:com.aquellaslunas.astronomy.ObserverLocation,val recommendation:SkyMagnitudeRecommendation)
    val recommendationResult by produceState<LocatedRecommendation?>(null,observer?.location,skyBrightnessSource) {
        val point=observer?.location
        if(point!=null) {
            val estimate=try {withContext(Dispatchers.IO) {skyBrightnessSource.estimate(point)}}
                catch(e:CancellationException){throw e}catch(_:Exception){null}
            value=LocatedRecommendation(point,SkyMagnitudeRecommendation.from(estimate))
        }
    }
    val recommendation=recommendationResult?.takeIf {it.point==observer?.location}?.recommendation ?: SkyMagnitudeRecommendation.from(null)
    val magnitudeLimit=magnitudePreference.effective(recommendation)
    fun setMagnitude(manual:Double?) {
        magnitudePreference=SkyMagnitudePreference(manual)
        magnitudeStore.save(magnitudePreference)
    }
    var searchFailure by remember {mutableStateOf(false)}
    val searchEntries by produceState<List<SkySearchEntry>?>(null,catalog,retry) {
        searchFailure=false
        try {value=withContext(Dispatchers.IO) {catalog.searchEntries()}}
        catch(e:CancellationException){throw e}catch(_:Exception){value=null;searchFailure=true}
    }
    var failure by remember { mutableStateOf<String?>(null) }
    val stars by produceState<List<MapStar>?>(null,catalog,retry) {
        failure=null
        try { value=withContext(Dispatchers.IO) { catalog.load() } }
        catch(e:CancellationException) { throw e }
        catch(_:Exception) { failure="No se pudo abrir el catálogo de estrellas." }
    }
    val constellationLayers=layerMask and ((1 shl SkyMapLayer.CONSTELLATION_FIGURES.ordinal) or (1 shl SkyMapLayer.CONSTELLATION_NAMES.ordinal))!=0
    var constellationFailure by remember {mutableStateOf(false)}
    val constellationData by produceState<ConstellationData?>(null,context,retry,constellationLayers) {
        run {
            constellationFailure=false
            try {value=withContext(Dispatchers.IO) {ConstellationCatalog.load(context)}}
            catch(e:CancellationException){throw e}
            catch(_:Exception){constellationFailure=true}
        }
    }
    var calculationFailure by remember { mutableStateOf(false) }
    val frame by produceState<StarMapFrame?>(null,stars,instant,observer?.location,retry,layerMask,overlaySource,constellationData) {
        calculationFailure=false
        val source=stars;val location=observer?.location
        if(source!=null && location!=null) {
            try { value=withContext(Dispatchers.Default) {
                val coroutine=currentCoroutineContext()
                val basic=projectMapStars(source,instant,location) { coroutine.ensureActive() }
                val layers=SkyMapLayer.entries.filter {layerMask and (1 shl it.ordinal)!=0}.toSet()
                val overlay=overlaySource.load(instant,location,layers){coroutine.ensureActive()}
                val figures=constellationData?.let {ConstellationGeometry.project(it,instant,location,layers){coroutine.ensureActive()}}.orEmpty()
                basic.copy(overlay=overlay.copy(references=overlay.references+figures))
            } } catch(e:CancellationException) { throw e }
            catch(_:Exception) { calculationFailure=true }
        }
    }
    // Keep the last calculated sky while scrubbing the SAME site. This avoids
    // blinking/loading between pointer events; calculations remain cancellable.
    val current = frame?.takeIf { it.location==observer?.location }
    val bodies=current?.overlay?.allowed(visibility).orEmpty()
    val body=bodies.firstOrNull {it.body.id==selectedBody}
    val searchIndex=remember(searchEntries,bodies.map {it.body}) {searchEntries?.let {entries->
        SkySearchIndex(entries+bodies.map {SkySearchEntry("body:${it.body.id}",it.body.label,SkySearchKind.BODY,
            listOf(it.body.label),bodyId=it.body.id)})
    }}
    val locatedEntry=searchIndex?.entries?.firstOrNull {it.key==locatedKey}
    val located=remember(locatedEntry,current?.instant,current?.location,constellationData) {current?.let {sky->
        locatedEntry?.let {target->
            val fixed=FixedEquatorialSkyFrame(sky.instant,sky.location)
            locateSkyTarget(target,constellationData) {ra,dec->fixed.horizontal(ra,dec).let {SkyVector.horizontal(it.azimuthDegrees ?: 0.0,it.altitudeDegrees)}}
        }
    }}
    val activeLocated=located?.takeIf {it.entry.kind==SkySearchKind.CONSTELLATION || it.entry.star?.id==selectedId}
    val pin=activeLocated?.takeIf {it.entry.kind==SkySearchKind.STAR && it.direction.up>=0}?.let {
        ProjectedMapStar(checkNotNull(it.entry.star),checkNotNull(it.direction.disk()))
    }
    val displayedStars=remember(current?.stars,magnitudeLimit,pin) {magnitudeFilteredStars(current?.stars.orEmpty(),magnitudeLimit,pin)}
    val selected=current?.stars?.firstOrNull {it.star.id==selectedId}?.star ?: activeLocated?.entry?.star
    LaunchedEffect(locateToken,activeLocated) {
        if(locateToken!=handledLocateToken && activeLocated!=null) {
            if(directional)saveDirection(if(activeLocated.entry.kind==SkySearchKind.CONSTELLATION)
                activeLocated.directionalCamera(direction(),mapAspect) else direction().aim(activeLocated.direction))
            else saveCircle(if(activeLocated.entry.kind==SkySearchKind.CONSTELLATION)activeLocated.circularCamera() else {
                val point=activeLocated.center;val z=max(2.0,circle().zoom);SkyMapViewport(z,-point.x*z,-point.y*z)
            })
            handledLocateToken=locateToken
        }
    }
    var textureFailure by remember {mutableStateOf(false)}
    val texture by produceState<android.graphics.Bitmap?>(null,milkyWay,retry) {
        if(milkyWay)try {
            textureFailure=false
            value=withContext(Dispatchers.IO) {MilkyWayTexture.load(context)}
        } catch(e:CancellationException){throw e} catch(_:Exception){textureFailure=true}
    }
    val background=remember(current?.instant,current?.location,current?.overlay,texture) {current?.let {
        SkyBackgroundState(SkyBackgroundModel.from(it.overlay?.objects.orEmpty()),MilkyWayFrame(it.instant,it.location),texture)
    }}
    val backgroundStyle=SkyBackgroundStyle(realistic,milkyWay,milkyIntensity)
    fun requestCenter(point:SkyDiskPoint?) {if(point!=null){centerValues=doubleArrayOf(point.x,point.y);centerToken++}}
    fun locate(id:String) {
        locatedKey=null;selectedBody=id;selectedId=null
        bodies.firstOrNull {it.body.id==id}?.let {requestCenter(it.disk ?: SkyDiskProjection.project(0.0,it.horizontal.azimuthDegrees ?: 0.0))}
    }
    fun searchSelect(target:SkySearchEntry) {
        if(target.kind==SkySearchKind.BODY)locate(checkNotNull(target.bodyId))
        else {
            locatedKey=target.key;selectedBody=null;selectedId=target.star?.id;locateToken++
            if(target.kind==SkySearchKind.CONSTELLATION)layerMask=layerMask or (1 shl SkyMapLayer.CONSTELLATION_FIGURES.ordinal)
        }
    }
    val lookupFrame=remember(current?.instant,current?.location) {current?.let {FixedEquatorialSkyFrame(it.instant,it.location)}}
    val searchStatus:(SkySearchEntry)->String?={target->
        if(target.kind==SkySearchKind.BODY)bodies.firstOrNull {it.body.id==target.bodyId}?.let {if(it.disk==null)"Bajo el horizonte" else null}
        else lookupFrame?.let {sky->
            val result=locateSkyTarget(target,constellationData) {ra,dec->sky.horizontal(ra,dec).let {SkyVector.horizontal(it.azimuthDegrees ?: 0.0,it.altitudeDegrees)}}
            listOfNotNull(result?.horizonText?.takeUnless {it=="Sobre el horizonte"},
                target.star?.takeIf {it.magnitude>magnitudeLimit}?.let {"Fuera del límite de magnitud"}).joinToString(" · ").takeIf {it.isNotEmpty()}
        }
    }
    LaunchedEffect(entry?.token,current?.instant) {
        if(entry!=null && current?.instant==entry.instant && framedEntry!=entry.token) {
            bodies.firstOrNull {it.body==SkyMapBody.MOON}?.let {moon->
                requestCenter(moon.disk ?: SkyDiskProjection.project(0.0,moon.horizontal.azimuthDegrees ?: 0.0))
                selectedBody=moon.body.id;selectedId=null;framedEntry=entry.token
            }
        }
    }
    if(observer==null) {
        Column(modifier.padding(LunasSpace.medium)) {
            LunasCard {Text("Elegí un lugar para ver su cielo.");LunasButton("Configurar lugar",configure)}
        }
        return
    }
    var immersiveTimeHeight by remember {mutableIntStateOf(0)}
    val immersiveTimeInset=with(LocalDensity.current){immersiveTimeHeight.toDp()}
    val timeControls:@Composable ()->Unit={
        StarMapTimeBar(instant,observer.location.zone,step={unit,direction->
            // Each repetition reads the latest selected instant, not the instant
            // captured at pointer-down. A live clock freezes on the first step.
            val base=fixedTime?.let(Instant::parse) ?: Instant.now()
            StarMapTimeNavigation.step(base,observer.location.zone,unit,direction)?.let {
                fixedTime=it.toString();selectedId=null
            }
        },now={fixedTime=null;selectedId=null;retry++},choose={editing=true},
            modifier=Modifier.fillMaxWidth().onSizeChanged {if(immersive)immersiveTimeHeight=it.height})
    }
    val selectionDetails:@Composable ()->Unit={
        if(selected!=null) Surface(shape=MaterialTheme.shapes.medium,color=MaterialTheme.colorScheme.surfaceContainer) {
            Row(Modifier.fillMaxWidth().padding(start=12.dp),verticalAlignment=Alignment.CenterVertically) {
                Column(Modifier.weight(1f).padding(vertical=8.dp)) {
                    Text(activeLocated?.entry?.title ?: selected.name,style=MaterialTheme.typography.titleSmall)
                    if(activeLocated?.entry?.title?.let {it!=selected.name}==true)
                        Text("Punto representado: ${selected.name}",style=MaterialTheme.typography.bodySmall)
                    Text("Magnitud del punto ${String.format(Locale.forLanguageTag("es-AR"),"%.2f",selected.magnitude)} · ${selected.constellation}",style=MaterialTheme.typography.bodySmall)
                    activeLocated?.let {Text(it.horizonText,style=MaterialTheme.typography.bodySmall)}
                    if(selected.magnitude>magnitudeLimit)Text("Fuera del límite de magnitud · localizado",style=MaterialTheme.typography.bodySmall)
                }
                TextButton(onClick={if(activeLocated!=null)locateToken++ else requestCenter(current?.stars?.firstOrNull {it.star.id==selectedId}?.disk)}) {Text("Centrar")}
                IconButton(onClick={selectedId=null;locatedKey=null},modifier=Modifier.semantics { contentDescription="Quitar selección de estrella" }) {Text("×")}
            }
        }
        if(activeLocated?.entry?.kind==SkySearchKind.CONSTELLATION)Surface(shape=MaterialTheme.shapes.medium,color=MaterialTheme.colorScheme.surfaceContainer) {
            Row(Modifier.fillMaxWidth().padding(start=12.dp),verticalAlignment=Alignment.CenterVertically) {
                Column(Modifier.weight(1f).padding(vertical=8.dp)) {
                    Text(activeLocated.entry.title,style=MaterialTheme.typography.titleSmall)
                    Text("Constelación · ${activeLocated.horizonText}",style=MaterialTheme.typography.bodySmall)
                }
                TextButton(onClick={locateToken++}) {Text("Centrar")}
                IconButton(onClick={locatedKey=null},modifier=Modifier.semantics {contentDescription="Quitar selección de constelación"}) {Text("×")}
            }
        }
        if(body!=null) Surface(shape=MaterialTheme.shapes.medium,color=MaterialTheme.colorScheme.surfaceContainer) {
            Row(Modifier.fillMaxWidth().padding(start=12.dp),verticalAlignment=Alignment.CenterVertically) {
                Column(Modifier.weight(1f).padding(vertical=8.dp)) {
                    Text(body.body.label,style=MaterialTheme.typography.titleSmall)
                    Text(if(body.disk==null)"Bajo el horizonte" else "${HomeFormat.compass(body.horizontal.azimuthDegrees ?: 0.0)} · ${when {body.horizontal.altitudeDegrees>60->"Muy alto";body.horizontal.altitudeDegrees>30->"Alto";body.horizontal.altitudeDegrees>10->"A media altura";else->"Bajo"}}",style=MaterialTheme.typography.bodySmall)
                    Text("Magnitud ${String.format(Locale.forLanguageTag("es-AR"),"%.1f",body.magnitude)}"+
                        (body.illuminatedFraction?.let {" · ${String.format(Locale.forLanguageTag("es-AR"),"%.0f",it*100)} % iluminada"} ?: ""),style=MaterialTheme.typography.bodySmall)
                }
                TextButton(onClick={locate(body.body.id)}) {Text("Centrar")}
                IconButton(onClick={selectedBody=null},modifier=Modifier.semantics {contentDescription="Quitar selección de astro"}) {Text("×")}
            }
        }
    }
    val viewControls:@Composable (Modifier)->Unit={rowModifier->
        Row(rowModifier.padding(horizontal=4.dp),horizontalArrangement=Arrangement.spacedBy(8.dp),verticalAlignment=Alignment.CenterVertically) {
                FilterChip(selected=!directional,onClick={directional=false},label={Text("Mapa circular")})
                FilterChip(selected=directional,onClick={directional=true},label={Text("Vista direccional")})
            }
    }
    Column(modifier.padding(horizontal=if(directional || immersive)0.dp else LunasSpace.medium,
        vertical=if(immersive)0.dp else 2.dp),verticalArrangement=Arrangement.spacedBy(if(immersive)0.dp else 2.dp)) {
        if(!immersive) {
            timeControls()
            viewControls(Modifier.fillMaxWidth())
        }
        if(constellationLayers && constellationFailure)Row(verticalAlignment=Alignment.CenterVertically) {
            Text("No se pudieron cargar las constelaciones.",Modifier.weight(1f),style=MaterialTheme.typography.bodySmall)
            TextButton(onClick={retry++}) {Text("Reintentar")}
        }
        if(milkyWay && textureFailure)Row(verticalAlignment=Alignment.CenterVertically) {
            Text("No se pudo cargar la Vía Láctea.",Modifier.weight(1f),style=MaterialTheme.typography.bodySmall)
            TextButton(onClick={retry++}) {Text("Reintentar")}
        }
        ScientificViewerTheme {
        BoxWithConstraints(Modifier.fillMaxWidth().weight(1f).background(Color.Black)) {
            val skyContent:@Composable ()->Unit={
                if(current!=null)StarSkyCanvas(displayedStars,selectedId,{selectedId=it;selectedBody=null;locatedKey=null},Modifier.fillMaxSize()
                    .onSizeChanged {if(it.height>0)mapAspect=it.width.toDouble()/it.height},
                    bodies,current.overlay?.references.orEmpty().filter {layerMask and (1 shl it.layer.ordinal)!=0},selectedBody,{selectedBody=it;selectedId=null;locatedKey=null},layerMask,
                    {layerMask=it},::locate,directional,circleValues,{circleValues=it},directionValues,{directionValues=it},
                    immersive,onImmersiveChange,background,backgroundStyle,
                    {realistic=it.realistic;milkyWay=it.milkyWay;milkyIntensity=it.intensity},
                    searchIndex,searchFailure,{retry++},searchStatus,::searchSelect,magnitudeLimit,magnitudePreference.manual!=null,recommendation,::setMagnitude)
                else if(failure!=null || calculationFailure)Column(Modifier.align(Alignment.Center),horizontalAlignment=Alignment.CenterHorizontally) {
                    Text(failure ?: "No se pudo calcular el cielo para ese instante.",Modifier.padding(16.dp))
                    TextButton(onClick={retry++}) {Text("Reintentar")}
                } else CircularProgressIndicator(Modifier.align(Alignment.Center))
            }
            if(directional || immersive)skyContent()
            else ScientificViewerSurface(Modifier.fillMaxSize(),contentAlignment=Alignment.Center) {skyContent()}
            if(directional && (selected!=null || body!=null || activeLocated?.entry?.kind==SkySearchKind.CONSTELLATION))Column(Modifier.align(Alignment.BottomCenter)
                .windowInsetsPadding(WindowInsets.safeDrawing.only(WindowInsetsSides.Horizontal+WindowInsetsSides.Bottom))
                .widthIn(max=560.dp).fillMaxWidth().padding(start=8.dp,end=8.dp,top=8.dp,
                    bottom=if(immersive)immersiveTimeInset+8.dp else 8.dp)) {selectionDetails()}
            if(immersive)Column(Modifier.align(Alignment.BottomCenter)
                .windowInsetsPadding(WindowInsets.safeDrawing.only(WindowInsetsSides.Bottom+WindowInsetsSides.Horizontal))
                .widthIn(max=900.dp).fillMaxWidth().padding(horizontal=4.dp,vertical=2.dp)) {timeControls()}
        }
        }
        if(!directional)selectionDetails()
        if(!immersive) {
        Text(if(directional)"${HomeFormat.compass(directionValues[0])} · ${when {
            directionValues[1]>85->"Prácticamente encima nuestro"
            directionValues[1]>60->"Muy alto"
            directionValues[1]>30->"Alto"
            directionValues[1]>10->"A media altura"
            else->"Bajo"
        }} · Arrastrá para mirar" else "Mirá hacia arriba · Tocá un astro",style=MaterialTheme.typography.labelSmall,color=MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
    if(editing) LocalMomentDialog(instant.atZone(observer.location.zone).toLocalDateTime(),StarMapTime.min,StarMapTime.max,{editing=false}) { local ->
        try {
            fixedTime=StarMapTime.resolve(local,observer.location.zone).toString();selectedId=null;editing=false;null
        } catch(e:IllegalArgumentException) {e.message}
    }
}

@Composable private fun StarSkyCanvas(stars: List<ProjectedMapStar>, selectedId: Long?, select:(Long?)->Unit, modifier:Modifier,
    objects:List<SkyMapObject>,references:List<SkyMapReference>,selectedBody:String?,selectBody:(String)->Unit,
    layerMask:Int,layers:(Int)->Unit,locate:(String)->Unit,
    directional:Boolean,cameraValues:DoubleArray,setCamera:(DoubleArray)->Unit,
    directionValues:DoubleArray,setDirection:(DoubleArray)->Unit,
    immersive:Boolean,onImmersiveChange:(Boolean)->Unit,
    background:SkyBackgroundState?,backgroundStyle:SkyBackgroundStyle,setBackground:(SkyBackgroundStyle)->Unit,
    searchIndex:SkySearchIndex?,searchFailure:Boolean,retrySearch:()->Unit,searchStatus:(SkySearchEntry)->String?,searchSelect:(SkySearchEntry)->Unit,
    magnitudeLimit:Double,manualMagnitude:Boolean,recommendation:SkyMagnitudeRecommendation,setMagnitude:(Double?)->Unit) {
    val density=LocalDensity.current
    val textPaint=remember(density) { Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color=android.graphics.Color.rgb(191,203,215);textSize=with(density){14.sp.toPx()};textAlign=Paint.Align.CENTER
    } }
    val labelPaint=remember(density){Paint(Paint.ANTI_ALIAS_FLAG).apply {textSize=with(density){10.sp.toPx()};textAlign=Paint.Align.CENTER}}
    val inset=with(density){28.dp.toPx()}
    val touch=with(density){18.dp.toPx()}
    val latestCamera by rememberUpdatedState(cameraValues)
    val latestDirection by rememberUpdatedState(directionValues)
    fun camera()=SkyMapViewport(latestCamera[0],latestCamera[1],latestCamera[2])
    fun look()=DirectionalSkyCamera(latestDirection[0],latestDirection[1],latestDirection[2])
    fun update(value:SkyMapViewport) {setCamera(doubleArrayOf(value.zoom,value.panX,value.panY))}
    fun updateDirection(value:DirectionalSkyCamera) {setDirection(doubleArrayOf(value.azimuth,value.altitude,value.verticalFov))}
    val latestStars by rememberUpdatedState(stars)
    val latestSelect by rememberUpdatedState(select)
    val latestObjects by rememberUpdatedState(objects)
    val latestSelectBody by rememberUpdatedState(selectBody)
    var options by remember {mutableStateOf(false)}
    var tab by rememberSaveable {mutableIntStateOf(0)}
    var backgroundInfo by remember {mutableStateOf(false)}
    var searching by remember {mutableStateOf(false)}
    val backgroundCache=remember {SkyBackgroundCache()}
    val starAttenuation=remember(stars,background?.model,backgroundStyle.realistic) {FloatArray(stars.size) {i->
        if(backgroundStyle.realistic)background?.model?.starOpacity(stars[i].direction,stars[i].star.magnitude) ?: 1f else 1f
    }}
    Box(modifier.background(Color.Black)) {
    if(directional) DirectionalSkyCanvas(stars,objects,references,selectedId,selectedBody,select,selectBody,look(),::updateDirection,background,backgroundStyle)
    else
    Canvas(Modifier.fillMaxSize().clipToBounds().semantics {
        contentDescription="Mapa circular del cielo: norte arriba, este a la izquierda, sur abajo y oeste a la derecha. Horizonte en el borde."
        stateDescription="Ampliación %.2f".format(Locale.US,cameraValues[0])
        this[SkyMapCameraKey]=camera()
        this[SkyMapStarsKey]=stars
        this[SkyMapObjectsKey]=objects
        this[SkyMapReferencesKey]=references
        this[SkyMapSelectedBodyKey]=selectedBody.orEmpty()
        this[SkyBackgroundStyleKey]=backgroundStyle
    }.pointerInput(inset) {detectTransformGestures {centroid,pan,zoom,_->
        val radius=(min(size.width,size.height)/2f-inset).coerceAtLeast(1f)
        update(camera().transform(SkyDiskPoint((centroid.x-size.width/2f)/radius.toDouble(),(centroid.y-size.height/2f)/radius.toDouble()),
            SkyDiskPoint(pan.x/radius.toDouble(),pan.y/radius.toDouble()),zoom.toDouble()))
    }}.pointerInput(inset,touch) { detectTapGestures(onDoubleTap={tap->
        val radius=(min(size.width,size.height)/2f-inset).coerceAtLeast(1f)
        val focus=SkyDiskPoint((tap.x-size.width/2f)/radius.toDouble(),(tap.y-size.height/2f)/radius.toDouble())
        update(camera().transform(focus,SkyDiskPoint(0.0,0.0),2.0))
    },onTap={ tap ->
            val radius=(min(size.width,size.height)/2f-inset).coerceAtLeast(1f)
            val center=Offset(size.width/2f,size.height/2f)
            val view=camera()
            val disk=view.inverse(SkyDiskPoint((tap.x-center.x)/radius.toDouble(),(tap.y-center.y)/radius.toDouble()))
            fun at(p:ProjectedMapStar)=view.forward(p.disk).let {center+Offset((it.x*radius).toFloat(),(it.y*radius).toFloat())}
            val bodyHit=latestObjects.filter {it.disk!=null}.map {b->
                val p=view.forward(b.disk!!)
                val at=center+Offset((p.x*radius).toFloat(),(p.y*radius).toFloat())
                val r=with(density){b.radiusDp.dp.toPx()}
                val visible=at.x+r>=0 && at.x-r<=size.width && at.y+r>=0 && at.y-r<=size.height
                b to if(visible)(tap-at).getDistance() else Float.POSITIVE_INFINITY
            }.filter {(b,d)->d<=max(touch,with(density){b.radiusDp.dp.toPx()})}.minByOrNull {it.second}?.first
            if(hypot(disk.x,disk.y)>1) latestSelect(null)
            else if(bodyHit!=null)latestSelectBody(bodyHit.body.id)
            else latestSelect(latestStars.asSequence().filter {at(it).let {p->p.x in 0f..size.width.toFloat() && p.y in 0f..size.height.toFloat()}}
                .minByOrNull {(tap-at(it)).getDistance()}?.takeIf {(tap-at(it)).getDistance()<=touch}?.star?.id)
        }) }) {
        val radius=(min(size.width,size.height)/2f-inset).coerceAtLeast(1f)
        val view=camera()
        val center=Offset(size.width/2,size.height/2)+Offset((view.panX*radius).toFloat(),(view.panY*radius).toFloat())
        val skyRadius=(radius*view.zoom).toFloat()
        val disk=Path().apply {addOval(Rect(center-Offset(skyRadius,skyRadius),center+Offset(skyRadius,skyRadius)))}
        clipPath(disk) {
            val baseCenter=Offset(size.width/2,size.height/2)
            backgroundCache.draw(this,view,background,backgroundStyle) {x,y->
                SkyVector.fromDisk(view.inverse(SkyDiskPoint((x-baseCenter.x)/radius,(y-baseCenter.y)/radius)))
            }
            drawSkyMapReferences(references,view,baseCenter,radius,labelPaint,labelInSky={p->
                val at=view.inverse(SkyDiskPoint((p.x-baseCenter.x)/radius.toDouble(),(p.y-baseCenter.y)/radius.toDouble()))
                hypot(at.x,at.y)<=1.0
            })
            stars.forEachIndexed {i,p->
                val at=center+Offset((p.disk.x*skyRadius).toFloat(),(p.disk.y*skyRadius).toFloat())
                drawMapStar(p.star,at,starAttenuation[i])
                if(p.star.id==selectedId) drawCircle(Color(0xFFB8CBDC),6.dp.toPx(),at,style=Stroke(1.dp.toPx()))
            }
            drawSkyMapObjects(objects,view,baseCenter,radius,selectedBody)
        }
        drawCircle(Color(0xFF778696),skyRadius,center,style=Stroke(1.dp.toPx()))
        drawIntoCanvas { canvas ->
            val baseline=-(textPaint.ascent()+textPaint.descent())/2
            canvas.nativeCanvas.drawText("N",center.x,center.y-skyRadius-12.dp.toPx()+baseline,textPaint)
            canvas.nativeCanvas.drawText("S",center.x,center.y+skyRadius+12.dp.toPx()+baseline,textPaint)
            canvas.nativeCanvas.drawText("E",center.x-skyRadius-14.dp.toPx(),center.y+baseline,textPaint)
            canvas.nativeCanvas.drawText("O",center.x+skyRadius+14.dp.toPx(),center.y+baseline,textPaint)
        }
    }
    Box(Modifier.align(Alignment.TopStart).windowInsetsPadding(WindowInsets.safeDrawing.only(WindowInsetsSides.Top+WindowInsetsSides.Horizontal)).padding(4.dp)) {
        Surface(color=Color.Black.copy(alpha=.85f),shape=MaterialTheme.shapes.small) {
            TextButton(onClick={options=!options},modifier=Modifier.semantics {contentDescription="Opciones del mapa"}) {Text("Opciones")}
        }
        DropdownMenu(expanded=options,onDismissRequest={options=false}) {
            Row(Modifier.padding(horizontal=8.dp)) {
                TextButton(onClick={tab=0}){Text("Referencias")}
                TextButton(onClick={options=false;searching=true}){Text("Localizar")}
                TextButton(onClick={tab=2}){Text("Visualización")}
            }
            if(tab==0)SkyMapLayer.entries.forEach {layer->
                val bit=1 shl layer.ordinal;val enabled=layerMask and bit!=0
                DropdownMenuItem(text={Text(layer.label)},leadingIcon={Checkbox(enabled,null)},onClick={layers(layerMask xor bit)})
            } else {
                Text("Magnitud límite: ${String.format(Locale.forLanguageTag("es-AR"),"%.1f",magnitudeLimit)}",Modifier.padding(horizontal=16.dp),style=MaterialTheme.typography.bodySmall)
                Slider(value=magnitudeLimit.toFloat(),onValueChange={setMagnitude(round(it.toDouble()*10)/10)},
                    valueRange= -1.5f..6.5f,steps=79,modifier=Modifier.width(280.dp).padding(horizontal=16.dp)
                        .semantics {contentDescription="Magnitud límite estelar"})
                Text(if(manualMagnitude)"Ajuste manual" else if(recommendation.estimate!=null)"Estimación orientativa del lugar" else "Valor predeterminado · sin estimación local",
                    Modifier.padding(horizontal=16.dp),style=MaterialTheme.typography.labelSmall)
                TextButton(onClick={setMagnitude(null)},modifier=Modifier.padding(horizontal=8.dp)) {
                    Text(if(recommendation.estimate==null)"Usar valor predeterminado" else "Recuperar recomendado")
                }
                Text("Fondo",Modifier.padding(horizontal=16.dp))
                Row(Modifier.padding(horizontal=12.dp),horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                    FilterChip(selected=!backgroundStyle.realistic,onClick={setBackground(backgroundStyle.copy(realistic=false))},label={Text("Negro")})
                    FilterChip(selected=backgroundStyle.realistic,onClick={setBackground(backgroundStyle.copy(realistic=true))},label={Text("Realista")})
                }
                DropdownMenuItem(text={Text("Vía Láctea")},leadingIcon={Checkbox(backgroundStyle.milkyWay,null)},
                    onClick={setBackground(backgroundStyle.copy(milkyWay=!backgroundStyle.milkyWay))})
                Text("Intensidad de la Vía Láctea",Modifier.padding(horizontal=16.dp),style=MaterialTheme.typography.bodySmall)
                Slider(value=backgroundStyle.intensity,onValueChange={setBackground(backgroundStyle.copy(intensity=it))},
                    modifier=Modifier.width(260.dp).padding(horizontal=16.dp).semantics {contentDescription="Intensidad de la Vía Láctea"})
                DropdownMenuItem(text={Text("Información del fondo")},onClick={options=false;backgroundInfo=true})
            }
        }
    }
    if(searching)SkyMapSearchDialog(searchIndex,searchFailure,retrySearch,searchStatus,{searching=false}) {searchSelect(it);searching=false}
    if(directional)Column(Modifier.align(Alignment.TopEnd)
        .windowInsetsPadding(WindowInsets.safeDrawing.only(WindowInsetsSides.Top+WindowInsetsSides.Horizontal)).padding(4.dp),
        horizontalAlignment=Alignment.End) {
        Surface(color=Color.Black.copy(alpha=.8f),shape=MaterialTheme.shapes.small) {
            Row {
                TextButton(onClick={onImmersiveChange(!immersive)},modifier=Modifier.semantics {
                    contentDescription=if(immersive)"Salir de pantalla completa" else "Entrar en pantalla completa"
                }) {Text(if(immersive)"Salir" else "Pantalla completa")}
            }
        }
        Surface(color=Color.Black.copy(alpha=.8f),shape=MaterialTheme.shapes.small) {
            TextButton(onClick={updateDirection(DirectionalSkyCamera())},modifier=Modifier.semantics {contentDescription="Restablecer encuadre direccional"}) {Text("Vista inicial")}
        }
    }
    else if(cameraValues[0]>1.0) Surface(Modifier.align(Alignment.TopEnd).padding(4.dp),color=Color.Black.copy(alpha=.8f),shape=MaterialTheme.shapes.small) {
        TextButton(onClick={update(SkyMapViewport())},modifier=Modifier.semantics {contentDescription="Restablecer vista circular completa"}) {Text("Vista completa")}
    }
    }
    if(backgroundInfo)AlertDialog(onDismissRequest={backgroundInfo=false},title={Text("Fondo del cielo")},text={
        Column(Modifier.heightIn(max=360.dp).verticalScroll(rememberScrollState())) {
            Text("El fondo realista es una representación aproximada de un cielo despejado. Su luminosidad también atenúa las estrellas y la Vía Láctea.")
            Spacer(Modifier.height(12.dp))
            Text("Vía Láctea: ESO/S. Brunier\nAutoría del archivo: Serge Brunier – Frédéric Tapissier.\nCC BY 4.0. Adaptación: reducción a 2048 × 1024, registro esférico, reducción de estrellas puntuales y suavizado. Sin IA.")
            val uri=androidx.compose.ui.platform.LocalUriHandler.current
            TextButton(onClick={uri.openUri("https://www.eso.org/public/images/eso0932a/")}) {Text("Imagen original y autoría")}
            TextButton(onClick={uri.openUri("https://creativecommons.org/licenses/by/4.0/")}) {Text("Licencia CC BY 4.0")}
            TextButton(onClick={uri.openUri("https://www.eso.org/public/outreach/copyright/")}) {Text("Condiciones de ESO")}
        }
    },confirmButton={TextButton(onClick={backgroundInfo=false}) {Text("Cerrar")}})
}
