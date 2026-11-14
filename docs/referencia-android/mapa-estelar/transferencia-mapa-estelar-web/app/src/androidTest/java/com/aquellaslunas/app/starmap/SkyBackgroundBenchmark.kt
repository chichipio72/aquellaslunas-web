package com.aquellaslunas.app.starmap

import android.app.Instrumentation
import android.os.Bundle
import androidx.compose.ui.graphics.asImageBitmap
import com.aquellaslunas.astronomy.ObserverLocation
import com.aquellaslunas.astronomy.engine.FixedEquatorialSkyFrame
import java.time.Instant
import kotlin.math.*

/** CPU/resource measurements only, no screenshots and no user settings changes. */
class SkyBackgroundBenchmark(private val runner:Instrumentation) {
    fun run() {
        val out=Bundle()
        try {
            val before=android.os.Debug.getPss()
            val start=System.nanoTime()
            val bitmap=MilkyWayTexture.load(runner.targetContext)
            out.putString("decode_ms",((System.nanoTime()-start)/1e6).toString())
            check(bitmap===MilkyWayTexture.load(runner.targetContext))
            out.putString("texture_bytes",bitmap.allocationByteCount.toString())
            val instant=Instant.parse("2026-11-09T03:00:00Z")
            val place=ObserverLocation(-34.6037,-58.3816)
            val frame=MilkyWayFrame(instant,place)
            val stellar=FixedEquatorialSkyFrame(instant,place)
            for((ra,dec) in listOf(101.287083 to -16.716111,279.234735 to 38.783689,247.351915 to -26.432002)) {
                val h=stellar.horizontal(ra,dec)
                val actual=frame.uv(SkyVector.horizontal(h.azimuthDegrees!!,h.altitudeDegrees))
                val a=Math.toRadians(ra);val d=Math.toRadians(dec)
                val expected=MilkyWayCoordinates.uv(cos(d)*cos(a),cos(d)*sin(a),sin(d))
                check(abs(actual.first-expected.first)<1e-6 && abs(actual.second-expected.second)<1e-6)
            }
            val model=SkyBackgroundModel(SkyVector.horizontal(270.0,-12.0),SkyVector.horizontal(180.0,30.0),.7)
            // Synthetic offscreen render assertions only: NOT a screenshot, never
            // captures a window and never writes any pixels/images to storage.
            val target=android.graphics.Bitmap.createBitmap(256,256,android.graphics.Bitmap.Config.ARGB_8888)
            val projection=PerspectiveSkyProjection(DirectionalSkyCamera(0.0,45.0,60.0),1.0)
            fun render(realistic:Boolean,texture:android.graphics.Bitmap?,intensity:Float):Int {
                target.eraseColor(android.graphics.Color.BLACK)
                val mesh=SkyBackgroundMesh(256,256,{x,y->projection.ray(SkyDiskPoint(2*x/256-1,2*y/256-1))},model,realistic,frame,texture,intensity)
                androidx.compose.ui.graphics.drawscope.CanvasDrawScope().draw(
                    androidx.compose.ui.unit.Density(1f),androidx.compose.ui.unit.LayoutDirection.Ltr,
                    androidx.compose.ui.graphics.Canvas(target.asImageBitmap()),
                    androidx.compose.ui.geometry.Size(256f,256f)) {mesh.draw(this)}
                return target.getPixel(128,128)
            }
            check(render(false,null,1f)==android.graphics.Color.BLACK)
            check(render(false,bitmap,0f)==android.graphics.Color.BLACK)
            check(render(true,null,1f)!=android.graphics.Color.BLACK)
            val diagnostic=android.graphics.Bitmap.createBitmap(4,4,android.graphics.Bitmap.Config.ARGB_8888)
            diagnostic.eraseColor(android.graphics.Color.rgb(70,120,190))
            val diagnosticPixel=render(false,diagnostic,.5f)
            for((shift,value) in listOf(16 to 35,8 to 60,0 to 95))
                check(abs(((diagnosticPixel shr shift) and 255)-value)<=2) {"Texture/vertex alpha composition failed: $diagnosticPixel"}
            diagnostic.recycle()
            val uv=frame.uv(projection.ray(SkyDiskPoint(0.0,0.0)))
            val expected=bitmap.getPixel((uv.first*2048).toInt().coerceIn(0,2047),(uv.second*1024).toInt().coerceIn(0,1023))
            val sampled=render(false,bitmap,1f)
            for(shift in listOf(16,8,0))check(abs(((expected shr shift) and 255)-((sampled shr shift) and 255))<=8) {"Texture shader sample differs from ray UV"}
            out.putString("render_checks","black independent of sky; zero intensity; realistic color; texture ray sample (synthetic offscreen only)")
            target.recycle()
            val timings=mutableListOf<Double>()
            var bytes=0
            repeat(80) {i->
                val projection=PerspectiveSkyProjection(DirectionalSkyCamera(i*2.0,30.0,60.0),.45)
                val began=System.nanoTime()
                val mesh=SkyBackgroundMesh(1080,2400,{x,y->projection.ray(SkyDiskPoint(2*x/1080-1,2*y/2400-1))},model,true,frame,bitmap,.6f)
                if(i>=10)timings+=(System.nanoTime()-began)/1e6
                bytes=mesh.primitiveBytes
            }
            timings.sort()
            out.putString("mesh_build_p50_ms",timings[timings.size/2].toString())
            out.putString("mesh_build_p95_ms",timings[(timings.size*.95).toInt()].toString())
            out.putString("mesh_primitive_bytes",bytes.toString())
            out.putString("pss_before_kib",before.toString())
            out.putString("pss_after_kib",android.os.Debug.getPss().toString())
            out.putString("status","ok")
            runner.finish(android.app.Activity.RESULT_OK,out)
        } catch(t:Throwable) {out.putString("status",t.stackTraceToString());runner.finish(0,out)}
    }
}
