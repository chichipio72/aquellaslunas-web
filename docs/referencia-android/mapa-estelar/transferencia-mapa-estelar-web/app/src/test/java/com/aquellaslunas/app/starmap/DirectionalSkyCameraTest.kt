package com.aquellaslunas.app.starmap

import com.aquellaslunas.astronomy.*
import com.aquellaslunas.astronomy.engine.AstronomyEngine
import org.junit.Assert.*
import org.junit.Test
import java.time.Instant
import kotlin.math.*

class DirectionalSkyCameraTest {
    @Test fun cardinalOrientationZenithAndPerspectiveAreNotMirrored() {
        for(az in listOf(0.0,90.0,180.0,270.0,359.0))for(alt in listOf(0.0,30.0,89.999,90.0)) {
            val camera=DirectionalSkyCamera(az,alt)
            val p=PerspectiveSkyProjection(camera,.75)
            val center=p.project(SkyVector.horizontal(az,alt))!!
            assertEquals(0.0,center.x,1e-10);assertEquals(0.0,center.y,1e-10)
            assertNull(p.project(camera.pose.forward*(-1.0)))
            assertEquals(0.0,camera.pose.forward.dot(camera.pose.right),1e-12)
            assertEquals(0.0,camera.pose.up.dot(camera.pose.right),1e-12)
            if(alt<89) {
                assertTrue(p.project(SkyVector.horizontal(az+1,alt))!!.x>0)
                assertTrue(p.project(SkyVector.horizontal(az,alt+1))!!.y<0)
            }
        }
        for(aspect in listOf(.5,1.0,2.0)) {
            val p=PerspectiveSkyProjection(DirectionalSkyCamera(0.0,30.0,60.0),aspect)
            assertEquals(-1.0,p.project(SkyVector.horizontal(0.0,60.0))!!.y,1e-12)
            for(x in listOf(-1.0,0.0,1.0))for(y in listOf(-1.0,0.0,1.0)) {
                val restored=p.project(p.ray(SkyDiskPoint(x,y)))!!
                assertEquals(x,restored.x,1e-12);assertEquals(y,restored.y,1e-12)
            }
        }
    }
    @Test fun gesturesTurnTiltWrapAndZoomWithoutChangingStarAppearance() {
        val initial=DirectionalSkyCamera()
        val east=initial.gesture(-100.0,0.0,1000.0,1000.0,1.0)
        assertTrue(east.azimuth in 0.0..90.0)
        assertTrue(initial.gesture(100.0,0.0,1000.0,1000.0,1.0).azimuth>270)
        assertTrue(initial.gesture(0.0,100.0,1000.0,1000.0,1.0).altitude>30)
        assertEquals(90.0,initial.gesture(0.0,1e9,1000.0,1000.0,1.0).altitude,0.0)
        assertEquals(0.0,initial.gesture(0.0,-1e9,1000.0,1000.0,1.0).altitude,0.0)
        assertEquals(15.0,initial.gesture(0.0,0.0,1000.0,1000.0,100.0).verticalFov,0.0)
        assertEquals(100.0,initial.gesture(0.0,0.0,1000.0,1000.0,.001).verticalFov,0.0)
        val zoom=initial.gesture(0.0,0.0,1000.0,1000.0,2.0)
        assertEquals(tan(Math.toRadians(30.0))/2,tan(Math.toRadians(zoom.verticalFov/2)),1e-12)
    }
    @Test fun switchingViewsConservesTheExploredSkyDirection() {
        assertEquals(DirectionalSkyCamera(),DirectionalSkyCamera.fromCircular(SkyMapViewport(),DirectionalSkyCamera()))
        for(az in 0..350 step 35)for(alt in listOf(0.0,30.0,89.0,90.0)) {
            val original=DirectionalSkyCamera(az.toDouble(),alt,42.0)
            val circle=DirectionalSkyCamera.toCircular(original,SkyMapViewport(4.0))
            val restored=DirectionalSkyCamera.fromCircular(circle,original)
            assertEquals(1.0,original.pose.forward.dot(restored.pose.forward),1e-12)
            assertEquals(42.0,restored.verticalFov,0.0)
            val target=SkyVector.horizontal(az.toDouble(),alt)
            assertEquals(0.0,hypot(circle.forward(target.disk()!!).x,circle.forward(target.disk()!!).y),1e-12)
        }
    }
    @Test fun clippingHandlesFrontBackHorizonAndFrustumBoundaries() {
        for(alt in listOf(0.0,30.0,90.0))for(az in listOf(0.0,90.0,180.0,270.0)) {
            val p=PerspectiveSkyProjection(DirectionalSkyCamera(az,alt),.7)
            val polygon=p.skyPolygon();assertTrue(polygon.size>=3)
            polygon.forEach {assertTrue(p.ray(it).up>=-1e-12)}
            for(a in 0..360 step 5)for(h in listOf(0.0,30.0,80.0)) {
                p.segment(SkyVector.horizontal(a.toDouble(),h),SkyVector.horizontal(a+5.0,h))?.let {(u,v)->
                    listOf(u,v).forEach {assertTrue(abs(it.x)<=1.0+1e-10 && abs(it.y)<=1.0+1e-10)}
                }
            }
        }
        val p=PerspectiveSkyProjection(DirectionalSkyCamera(),1.0)
        assertNull(p.segment(SkyVector.horizontal(160.0,10.0),SkyVector.horizontal(200.0,20.0)))
        // A horizon looking straight ahead crosses the middle of the view.
        val horizon=PerspectiveSkyProjection(DirectionalSkyCamera(0.0,0.0),1.0)
        val line=horizon.segment(SkyVector.horizontal(340.0,0.0),SkyVector.horizontal(20.0,0.0))!!
        assertEquals(0.0,line.first.y,0.0);assertEquals(0.0,line.second.y,0.0)
    }
    @Test fun bothViewsUseIdenticalDirectionsAcrossDatesAndLocations() {
        val astronomy=AstronomyEngine()
        for(site in listOf(ObserverLocation(-34.6,-58.4),ObserverLocation(35.68,139.65),ObserverLocation(51.48,0.0)))
            for(date in listOf("2026-11-08T03:00:00Z","2026-06-21T18:00:00Z")) {
                val overlay=SkyMapObjects(astronomy).load(Instant.parse(date),site,SkyMapLayer.entries.toSet())
                val points=overlay.objects.mapNotNull {it.disk}+overlay.references.flatMap {it.segments.flatten()}.filterIndexed {i,_->i%40==0}
                points.forEach {point->
                    val direction=SkyVector.fromDisk(point)
                    val camera=DirectionalSkyCamera().aim(direction)
                    val p=PerspectiveSkyProjection(camera,.8).project(direction)!!
                    assertEquals(0.0,hypot(p.x,p.y),1e-10)
                    val restored=direction.disk()!!
                    assertEquals(point.x,restored.x,1e-10);assertEquals(point.y,restored.y,1e-10)
                }
            }
    }
    @Test fun lunarIlluminationTangentIsReorientedForPerspective() {
        val astronomy=AstronomyEngine()
        var checked=0
        for(site in listOf(ObserverLocation(-34.6,-58.4),ObserverLocation(35.68,139.65)))
          for(date in listOf("2026-11-17T15:00:00Z","2026-11-17T18:00:00Z","2026-11-17T21:00:00Z")) {
            val time=Instant.parse(date)
            val moon=SkyMapObjects(astronomy).load(time,site,emptySet()).objects.single {it.body==SkyMapBody.MOON}
            if(moon.disk==null)continue
            val projection=PerspectiveSkyProjection(DirectionalSkyCamera().aim(SkyVector.fromDisk(moon.disk)),.7)
            val angle=projection.lunarAngle(moon)!!
            assertTrue(angle.isFinite())
            // Independent 3D tangent toward the actual topocentric Sun; do not
            // reuse the chart's angle or its inverse-projection derivative.
            val h=astronomy.position(CelestialBody.SUN,time,site,AtmosphericRefraction.NONE).geometricHorizon
            val u=SkyVector.fromDisk(moon.disk);val sun=SkyVector.horizontal(h.azimuthDegrees ?: 0.0,h.altitudeDegrees)
            val tangent=(u+(sun-u*sun.dot(u))*1e-5).unit()
            val a=projection.project(u)!!;val b=projection.project(tangent)!!
            val expected=atan2(b.y-a.y,(b.x-a.x)*.7)
            assertEquals(0.0,atan2(sin(angle-expected),cos(angle-expected)),.003)
            checked++
        }
        assertTrue(checked>=2)
    }
}
