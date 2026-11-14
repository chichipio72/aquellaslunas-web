package com.aquellaslunas.app.starmap

import android.content.Context
import android.graphics.*
import androidx.compose.ui.graphics.drawscope.DrawScope
import androidx.compose.ui.graphics.drawscope.drawIntoCanvas
import androidx.compose.ui.graphics.nativeCanvas
import com.aquellaslunas.astronomy.ObserverLocation
import com.aquellaslunas.astronomy.engine.FixedEquatorialSkyFrame
import java.time.Instant
import kotlin.math.*

/** One immutable decode shared by both projections; no photo processing on device. */
internal object MilkyWayTexture {
    @Volatile private var cached:Bitmap?=null
    @Synchronized fun load(context:Context):Bitmap = cached ?: context.assets.open("star-map/milky-way-diffuse-v1.webp").use {
        checkNotNull(BitmapFactory.decodeStream(it,null,BitmapFactory.Options().apply {inScaled=false;inPreferredConfig=Bitmap.Config.ARGB_8888}))
    }.also {check(it.width==2048 && it.height==1024);cached=it}
    val allocatedBytes get()=cached?.allocationByteCount ?: 0
}

internal data class SkyBackgroundStyle(val realistic:Boolean=false,val milkyWay:Boolean=false,val intensity:Float=.55f)
internal data class SkyBackgroundState(val model:SkyBackgroundModel,val frame:MilkyWayFrame,val bitmap:Bitmap?)
internal class SkyBackgroundCache {
    private var key:List<Any?>?=null
    private var mesh:SkyBackgroundMesh?=null
    fun draw(scope:DrawScope,camera:Any,state:SkyBackgroundState?,style:SkyBackgroundStyle,ray:(Double,Double)->SkyVector) {
        if(state==null || (!style.realistic && (!style.milkyWay || state.bitmap==null)))return
        val next=listOf(scope.size,camera,state,style)
        if(key!=next) {
            mesh=SkyBackgroundMesh(scope.size.width.toInt(),scope.size.height.toInt(),ray,state.model,style.realistic,
                state.frame,if(style.milkyWay)state.bitmap else null,style.intensity)
            key=next
        }
        mesh?.draw(scope)
    }
}

/** Reuses exact fixed-coordinate sky rotation, without changing catalog astrometry. */
internal class MilkyWayFrame(instant:Instant,location:ObserverLocation) {
    private val frame=FixedEquatorialSkyFrame(instant,location)
    private fun axis(ra:Double,dec:Double)=frame.horizontal(ra,dec).let {SkyVector.horizontal(it.azimuthDegrees ?: 0.0,it.altitudeDegrees)}
    private val x=axis(0.0,0.0);private val y=axis(90.0,0.0);private val z=axis(0.0,90.0)
    fun uv(ray:SkyVector)=MilkyWayCoordinates.uv(ray.dot(x),ray.dot(y),ray.dot(z))
}

/** Screen-space triangle mesh. Built only on camera/size/sky/style changes; draws
 * cached primitive arrays on API 26+, no bitmap allocation or per-pixel CPU loop.
 * Texture longitude is unwrapped independently per triangle before interpolation. */
internal class SkyBackgroundMesh(width:Int,height:Int,ray:(Double,Double)->SkyVector,
    model:SkyBackgroundModel,realistic:Boolean,frame:MilkyWayFrame?,texture:Bitmap?,intensity:Float) {
    private val cols=40;private val rows=max(24,(40.0*height/width).roundToInt()).coerceAtMost(64)
    private val count=cols*rows*6
    private val xy=FloatArray(count*2)
    private val uv=FloatArray(count*2)
    private val colors=IntArray(count)
    private val textureColors=IntArray(count)
    private val paint=Paint().apply {isFilterBitmap=true}
    private val texturePaint=texture?.let {bitmap->Paint().apply {
        isFilterBitmap=true;shader=BitmapShader(bitmap,Shader.TileMode.REPEAT,Shader.TileMode.CLAMP)
    }}
    init {
        data class Vertex(val x:Float,val y:Float,val u:Double,val v:Double,val color:Int,val alpha:Int)
        val vertices=Array((cols+1)*(rows+1)) {i->
            val x=i%(cols+1)*width.toDouble()/cols;val y=i/(cols+1)*height.toDouble()/rows
            val v=ray(x,y)
            val c=if(realistic)model.linear(v) else doubleArrayOf(0.0,0.0,0.0)
            fun srgb(a:Double)=((if(a<=.0031308)12.92*a else 1.055*a.pow(1/2.4)-.055)*255).roundToInt().coerceIn(0,255)
            val color=Color.rgb(srgb(c[0]),srgb(c[1]),srgb(c[2]))
            val coord=frame?.uv(v) ?: (0.0 to 0.0)
            val luminance=.2126*c[0]+.7152*c[1]+.0722*c[2]
            val opacity=intensity*(if(realistic)exp(-100*max(0.0,luminance-.000254)).toFloat() else 1f)
            Vertex(x.toFloat(),y.toFloat(),coord.first,coord.second,color,(255*opacity).roundToInt().coerceIn(0,255))
        }
        var n=0
        fun emit(v:Vertex,seam:Boolean) {
            xy[n*2]=v.x;xy[n*2+1]=v.y
            val u=if(seam && v.u<.5)v.u+1 else v.u
            uv[n*2]=(u*(texture?.width ?: 1)).toFloat();uv[n*2+1]=(v.v*(texture?.height ?: 1)).toFloat()
            colors[n]=v.color;textureColors[n]=(v.alpha shl 24) or 0xFFFFFF;n++
        }
        fun triangle(a:Vertex,b:Vertex,c:Vertex) {
            val seam=maxOf(a.u,b.u,c.u)-minOf(a.u,b.u,c.u)>.5
            emit(a,seam);emit(b,seam);emit(c,seam)
        }
        for(y in 0 until rows)for(x in 0 until cols) {
            val a=vertices[y*(cols+1)+x];val b=vertices[y*(cols+1)+x+1]
            val c=vertices[(y+1)*(cols+1)+x];val d=vertices[(y+1)*(cols+1)+x+1]
            triangle(a,b,c);triangle(b,d,c)
        }
    }
    val primitiveBytes get()=xy.size*4+uv.size*4+colors.size*4+textureColors.size*4
    fun draw(scope:DrawScope) = with(scope) {drawIntoCanvas {canvas->
        val native=canvas.nativeCanvas
        native.drawVertices(Canvas.VertexMode.TRIANGLES,xy.size,xy,0,null,0,colors,0,null,0,0,paint)
        texturePaint?.let {native.drawVertices(Canvas.VertexMode.TRIANGLES,xy.size,xy,0,uv,0,textureColors,0,null,0,0,it)}
    }}
}
