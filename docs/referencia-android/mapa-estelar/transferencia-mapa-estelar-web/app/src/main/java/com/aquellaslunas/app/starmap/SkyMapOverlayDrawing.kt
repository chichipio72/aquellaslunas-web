package com.aquellaslunas.app.starmap

import android.graphics.Paint
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.drawscope.*
import androidx.compose.ui.unit.dp

internal fun DrawScope.mapPosition(point:SkyDiskPoint,view:SkyMapViewport,baseCenter:Offset,radius:Float):Offset =
    view.forward(point).let {baseCenter+Offset((it.x*radius).toFloat(),(it.y*radius).toFloat())}

internal fun DrawScope.drawSkyMapReferences(references:List<SkyMapReference>,view:SkyMapViewport,
    baseCenter:Offset,radius:Float,labelPaint:Paint,
    project:(SkyDiskPoint)->Offset?={mapPosition(it,view,baseCenter,radius)},
    clipSegment:((SkyDiskPoint,SkyDiskPoint)->Pair<Offset,Offset>?)?=null,
    labelInSky:(Offset)->Boolean={true},selectionOverlay:Boolean=false) {
    val labels=SkyLabelLayout(size.width,size.height)
    val canvasWidth=size.width;val canvasHeight=size.height
    val reserved=buildList {
        add(SkyLabelBox(0f,0f,110.dp.toPx(),56.dp.toPx()))
        add(SkyLabelBox(canvasWidth-220.dp.toPx(),0f,canvasWidth,104.dp.toPx()))
        if(selectionOverlay)add(SkyLabelBox(0f,canvasHeight-110.dp.toPx(),canvasWidth,canvasHeight))
    }
    val originalTextSize=labelPaint.textSize
    references.forEach {reference->
        val color=Color(0xFF000000L or reference.layer.rgb.toLong()).copy(alpha=.48f)
        val width=if(reference.layer in setOf(SkyMapLayer.HORIZONTAL,SkyMapLayer.EQUATORIAL,SkyMapLayer.CONSTELLATION_FIGURES)).55.dp else .8.dp
        reference.segments.forEach {segment->
            val path=Path()
            var previous:SkyDiskPoint?=null
            segment.forEach {p->
                previous?.let {a->
                    val ends=clipSegment?.invoke(a,p) ?: if(clipSegment==null) {
                        val start=project(a);val end=project(p)
                        if(start!=null && end!=null)start to end else null
                    } else null
                    ends?.let {(start,end)->path.moveTo(start.x,start.y);path.lineTo(end.x,end.y)}
                }
                previous=p
            }
            drawPath(path,color,style=Stroke(width.toPx()))
        }
        val constellationName=reference.layer==SkyMapLayer.CONSTELLATION_NAMES
        labelPaint.textSize=originalTextSize*if(constellationName)1.15f else 1f
        reference.labels.forEach {(point,text)->
            val at=project(point) ?: return@forEach
            val half=labelPaint.measureText(text)/2
            val box=SkyLabelBox(at.x-half-4.dp.toPx(),at.y+labelPaint.ascent()-4.dp.toPx(),
                at.x+half+4.dp.toPx(),at.y+labelPaint.descent()+4.dp.toPx())
            val unobscured=!constellationName || (reserved.none {it.intersects(box)} &&
                listOf(Offset(box.left,box.top),Offset(box.right,box.top),Offset(box.left,box.bottom),Offset(box.right,box.bottom)).all(labelInSky))
            if(unobscured && labels.accept(box)) {
                labelPaint.color=android.graphics.Color.rgb((reference.layer.rgb shr 16) and 255,(reference.layer.rgb shr 8) and 255,reference.layer.rgb and 255)
                if(constellationName)labelPaint.setShadowLayer(2.dp.toPx(),0f,0f,android.graphics.Color.BLACK)
                drawIntoCanvas {it.nativeCanvas.drawText(text,at.x,at.y,labelPaint)}
                labelPaint.clearShadowLayer()
            }
        }
    }
    labelPaint.textSize=originalTextSize
}

internal fun DrawScope.drawSkyMapObjects(objects:List<SkyMapObject>,view:SkyMapViewport,baseCenter:Offset,
    radius:Float,selected:String?,project:(SkyDiskPoint)->Offset?={mapPosition(it,view,baseCenter,radius)},
    moonRotation:(SkyMapObject)->Float={0f}) {
    objects.forEach {obj->
        val point=obj.disk ?: return@forEach
        val at=project(point) ?: return@forEach
        val r=obj.radiusDp.dp.toPx()
        if(at.x+r<0 || at.x-r>size.width || at.y+r<0 || at.y-r>size.height)return@forEach
        if(obj.body==SkyMapBody.MOON) {
            // Opaque small disk only: never a screen/background light source.
            drawCircle(Color(0xFF15181D),r,at)
            if(obj.lunarLimb.isNotEmpty()) {
                val path=Path()
                obj.lunarLimb.forEachIndexed {i,p->
                    val x=at.x+p.x.toFloat()*r;val y=at.y+p.y.toFloat()*r
                    if(i==0)path.moveTo(x,y) else path.lineTo(x,y)
                }
                path.close();rotate(moonRotation(obj),at) {drawPath(path,Color(0xFFE5E7EA))}
            }
            drawCircle(Color(0xFF737B85),r,at,style=Stroke(.5.dp.toPx()))
        } else drawCircle(Color(0xFF000000L or obj.body.rgb.toLong()).copy(alpha=obj.alpha),r,at)
        if(obj.body.id==selected)drawCircle(Color(0xFFB8CBDC),r+4.dp.toPx(),at,style=Stroke(1.dp.toPx()))
    }
}
