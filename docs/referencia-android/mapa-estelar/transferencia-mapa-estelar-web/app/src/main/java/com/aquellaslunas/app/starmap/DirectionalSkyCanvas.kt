package com.aquellaslunas.app.starmap

import android.graphics.Paint
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.detectTransformGestures
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.drawscope.*
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.*
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import java.util.Locale
import kotlin.math.*

@Composable internal fun DirectionalSkyCanvas(stars:List<ProjectedMapStar>,objects:List<SkyMapObject>,
    references:List<SkyMapReference>,selectedStar:Long?,selectedBody:String?,selectStar:(Long?)->Unit,
    selectBody:(String)->Unit,camera:DirectionalSkyCamera,update:(DirectionalSkyCamera)->Unit,
    background:SkyBackgroundState?,backgroundStyle:SkyBackgroundStyle) {
    val density=LocalDensity.current
    val touch=with(density){18.dp.toPx()}
    val paint=remember(density){Paint(Paint.ANTI_ALIAS_FLAG).apply {textSize=with(density){10.sp.toPx()};textAlign=Paint.Align.CENTER}}
    val cardinalPaint=remember(density){Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color=android.graphics.Color.rgb(191,203,215);textSize=with(density){14.sp.toPx()};textAlign=Paint.Align.CENTER
    }}
    val latestCamera by rememberUpdatedState(camera)
    val latestUpdate by rememberUpdatedState(update)
    val latestStars by rememberUpdatedState(stars)
    val latestObjects by rememberUpdatedState(objects)
    val latestSelectStar by rememberUpdatedState(selectStar)
    val latestSelectBody by rememberUpdatedState(selectBody)
    // Geometry is independent of the camera and reused throughout gestures.
    val vectors=remember(references){buildMap<SkyDiskPoint,SkyVector> {
        references.forEach {ref->
            ref.segments.forEach {line->line.forEach {put(it,SkyVector.fromDisk(it))}}
            ref.labels.forEach {(p,_)->put(p,SkyVector.fromDisk(p))}
        }
    }}
    val horizon=remember {(0..360).map {SkyVector.horizontal(it.toDouble(),0.0)}}
    val backgroundCache=remember {SkyBackgroundCache()}
    val starAttenuation=remember(stars,background?.model,backgroundStyle.realistic) {FloatArray(stars.size) {i->
        if(backgroundStyle.realistic)background?.model?.starOpacity(stars[i].direction,stars[i].star.magnitude) ?: 1f else 1f
    }}
    Canvas(Modifier.fillMaxSize().clipToBounds().semantics {
        contentDescription="Vista direccional del cielo"
        stateDescription=String.format(Locale.US,"Acimut %.1f · Altura %.1f · Campo vertical %.1f",camera.azimuth,camera.altitude,camera.verticalFov)
        this[SkyDirectionalCameraKey]=camera
        this[SkyMapStarsKey]=stars;this[SkyMapObjectsKey]=objects
        this[SkyMapReferencesKey]=references;this[SkyMapSelectedBodyKey]=selectedBody.orEmpty()
        this[SkyBackgroundStyleKey]=backgroundStyle
    }.pointerInput(Unit) {detectTransformGestures {_,pan,zoom,_->
        latestUpdate(latestCamera.gesture(pan.x.toDouble(),pan.y.toDouble(),size.width.toDouble(),size.height.toDouble(),zoom.toDouble()))
    }}.pointerInput(touch) {detectTapGestures {tap->
        val projection=PerspectiveSkyProjection(latestCamera,size.width.toDouble()/size.height)
        fun at(p:SkyDiskPoint)=projection.project(SkyVector.fromDisk(p))?.let {Offset(((it.x+1)*size.width/2).toFloat(),((it.y+1)*size.height/2).toFloat())}
        val normalized=SkyDiskPoint(2.0*tap.x/size.width-1,2.0*tap.y/size.height-1)
        if(projection.ray(normalized).up<0)latestSelectStar(null)
        else {
            val body=latestObjects.mapNotNull {obj->obj.disk?.let(::at)?.let {p->
                val r=with(density){obj.radiusDp.dp.toPx()}
                if(p.x+r<0 || p.x-r>size.width || p.y+r<0 || p.y-r>size.height)null
                else (obj to (tap-p).getDistance()).takeIf {it.second<=max(touch,r)}
            }}.minByOrNull {it.second}?.first
            if(body!=null)latestSelectBody(body.body.id)
            else latestSelectStar(latestStars.mapNotNull {star->at(star.disk)?.let {p->
                if(p.x !in 0f..size.width.toFloat() || p.y !in 0f..size.height.toFloat())null
                else (star to (tap-p).getDistance()).takeIf {it.second<=touch}
            }}.minByOrNull {it.second}?.first?.star?.id)
        }
    }}) {
        val projection=PerspectiveSkyProjection(camera,size.width.toDouble()/size.height)
        fun screen(p:SkyDiskPoint)=Offset(((p.x+1)*size.width/2).toFloat(),((p.y+1)*size.height/2).toFloat())
        fun vector(p:SkyDiskPoint)=vectors[p] ?: SkyVector.fromDisk(p)
        fun project(p:SkyDiskPoint)=projection.project(vector(p))?.let(::screen)
        val polygon=projection.skyPolygon()
        val sky=Path().apply {polygon.forEachIndexed {i,p->val at=screen(p);if(i==0)moveTo(at.x,at.y) else lineTo(at.x,at.y)};close()}
        clipPath(sky) {
            backgroundCache.draw(this,camera,background,backgroundStyle) {x,y->
                projection.ray(SkyDiskPoint(2*x/size.width-1,2*y/size.height-1))
            }
            drawSkyMapReferences(references,SkyMapViewport(),Offset.Zero,1f,paint,::project,
                clipSegment={a,b->projection.segment(vector(a),vector(b))?.let {(p,q)->screen(p) to screen(q)}},
                labelInSky={p->projection.ray(SkyDiskPoint(2.0*p.x/size.width-1,2.0*p.y/size.height-1)).up>=0},
                selectionOverlay=selectedStar!=null || selectedBody!=null)
            stars.forEachIndexed {i,star->projection.project(star.direction)?.let {point->
                val at=screen(point)
                if(at.x in -8.dp.toPx()..(size.width+8.dp.toPx()) && at.y in -8.dp.toPx()..(size.height+8.dp.toPx())) {
                    drawMapStar(star.star,at,starAttenuation[i])
                    if(star.star.id==selectedStar)drawCircle(Color(0xFFB8CBDC),6.dp.toPx(),at,style=Stroke(1.dp.toPx()))
                }
            }}
            drawSkyMapObjects(objects,SkyMapViewport(),Offset.Zero,1f,selectedBody,::project) {obj->
                Math.toDegrees((projection.lunarAngle(obj) ?: obj.lunarLightAngle ?: 0.0)-(obj.lunarLightAngle ?: 0.0)).toFloat()
            }
        }
        horizon.zipWithNext().forEach {(a,b)->projection.segment(a,b)?.let {(p,q)->drawLine(Color(0xFF778696),screen(p),screen(q),1.dp.toPx())}}
        listOf(0.0 to "N",45.0 to "NE",90.0 to "E",135.0 to "SE",180.0 to "S",225.0 to "SO",270.0 to "O",315.0 to "NO").forEach {(az,label)->
            projection.project(SkyVector.horizontal(az,0.0))?.let {point->
                val at=screen(point)
                if(at.x in 18.dp.toPx()..size.width-18.dp.toPx() && at.y in -1.dp.toPx()..size.height+1.dp.toPx()) {
                    val baseline=(at.y+18.dp.toPx()).coerceIn(16.dp.toPx(),size.height-6.dp.toPx())
                    drawIntoCanvas {it.nativeCanvas.drawText(label,at.x,baseline,cardinalPaint)}
                }
            }
        }
    }
}
