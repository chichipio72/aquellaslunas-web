package com.aquellaslunas.app.starmap

import com.aquellaslunas.app.observer.VisibilityMode
import com.aquellaslunas.astronomy.*
import com.aquellaslunas.astronomy.engine.*
import org.junit.Assert.*
import org.junit.Test
import java.time.Instant
import kotlin.math.*

class SkyMapObjectsTest {
    private val astronomy=AstronomyEngine()
    private val source=SkyMapObjects(astronomy)
    private val sites=listOf(ObserverLocation(-34.6,-58.4),ObserverLocation(51.48,0.0),
        ObserverLocation(35.68,139.65),ObserverLocation(90.0,0.0),ObserverLocation(-90.0,0.0))

    @Test fun bodiesReuseTopocentricEnginesAndRespectHorizonAndVisibility() {
        for(site in sites)for(date in listOf("2026-11-08T03:00:00Z","2026-06-21T18:00:00Z","2000-01-01T12:00:00Z")) {
            val instant=Instant.parse(date);val overlay=source.load(instant,site,emptySet())
            assertTrue(overlay.references.isEmpty())
            assertEquals(7,overlay.allowed(VisibilityMode.NAKED_EYE).size)
            assertEquals(9,overlay.allowed(VisibilityMode.TELESCOPE).size)
            val evaluation=ObjectAstronomyEngine().forEvaluation()
            for(obj in overlay.objects) {
                val expected=if(obj.body.planet!=null)evaluation.position(CelestialTarget.Planetary(obj.body.planet),instant,site).geometricHorizon
                    else astronomy.position(if(obj.body==SkyMapBody.SUN)CelestialBody.SUN else CelestialBody.MOON,instant,site,AtmosphericRefraction.NONE).geometricHorizon
                assertEquals(expected.altitudeDegrees,obj.horizontal.altitudeDegrees,1e-10)
                assertEquals(expected.azimuthDegrees,obj.horizontal.azimuthDegrees)
                assertEquals(expected.altitudeDegrees>=0,obj.disk!=null)
                obj.disk?.let {assertTrue(hypot(it.x,it.y)<=1.0+1e-12)}
                assertTrue(obj.magnitude.isFinite() && obj.distanceKm>0 && obj.diameterDegrees>0)
            }
            // Instrument mode retains Neptune despite a magnitude beyond the star limit.
            assertTrue(overlay.allowed(VisibilityMode.TELESCOPE).single {it.body==SkyMapBody.NEPTUNE}.magnitude>6.5)
        }
    }

    @Test fun referencesStayInVisibleDiskAndHaveCorrectPlanes() {
        for(site in sites) {
            val instant=Instant.parse("2026-11-08T03:00:00Z")
            val overlay=source.load(instant,site,SkyMapLayer.entries.toSet())
            assertEquals(5,overlay.references.size)
            for(ref in overlay.references)for(segment in ref.segments)for(p in segment)assertTrue(hypot(p.x,p.y)<=1.0+1e-10)
            val meridian=overlay.references.single {it.layer==SkyMapLayer.MERIDIAN}
            assertTrue(meridian.segments.flatten().all {abs(it.x)<1e-12})
            val frame=FixedEquatorialSkyFrame(instant,site)
            val equator=overlay.references.single {it.layer==SkyMapLayer.EQUATOR}.segments.flatten()
            val expected=(0..360).mapNotNull {SkyMapObjects.project(frame.horizontal((it%360).toDouble(),0.0))}
            assertEquals(expected,equator)
            val adapter=SkyMapReferenceFrame(instant)
            assertEquals(0.0,adapter.eclipticEquatorial(0.0).declinationDegrees,1e-9)
            assertEquals(23.44,adapter.eclipticEquatorial(90.0).declinationDegrees,.02)
            assertEquals(-23.44,adapter.eclipticEquatorial(270.0).declinationDegrees,.02)
        }
        val h=listOf(HorizontalCoordinates(10.0,0.0),HorizontalCoordinates(20.0,0.0),HorizontalCoordinates(-10.0,0.0),
            HorizontalCoordinates(30.0,180.0),HorizontalCoordinates(10.0,180.0))
        assertEquals(listOf(2,2),SkyMapObjects.visibleSegments(h).map {it.size})
    }

    @Test fun lunarDiskAreaAndOrientationFollowPhaseAndProjectedCelestialTangent() {
        for(fraction in listOf(0.0,.01,.25,.5,.75,.99,1.0))for(angle in listOf(0.0,1.3,-2.7)) {
            val points=SkyMapObjects.lunarLimb(fraction,angle)
            val area=abs(points.indices.sumOf {i->val a=points[i];val b=points[(i+1)%points.size];a.x*b.y-a.y*b.x})/2
            assertEquals(fraction,area/PI,.002)
        }
        // Independent finite difference of the tangent toward the actual Sun.
        for(site in sites.take(3))for(date in listOf("2026-11-08T03:00:00Z","2026-11-17T15:00:00Z","2026-11-24T20:00:00Z")) {
            val time=Instant.parse(date);val overlay=source.load(time,site,emptySet())
            val moon=overlay.objects.single {it.body==SkyMapBody.MOON}
            val appearance=astronomy.lunarAppearance(time,site)
            assertEquals(appearance.illuminatedFraction,moon.illuminatedFraction!!,1e-12)
            val m=astronomy.position(CelestialBody.MOON,time,site,AtmosphericRefraction.NONE).topocentric
            val s=astronomy.position(CelestialBody.SUN,time,site,AtmosphericRefraction.NONE).topocentric
            fun unit(eq:EquatorialCoordinates):DoubleArray {val a=Math.toRadians(eq.rightAscensionHours*15);val d=Math.toRadians(eq.declinationDegrees);return doubleArrayOf(cos(d)*cos(a),cos(d)*sin(a),sin(d))}
            val u=unit(m);val v=unit(s);val dot=u.indices.sumOf {u[it]*v[it]}
            val q=DoubleArray(3){u[it]+1e-5*(v[it]-dot*u[it])}
            val sky=FixedEquatorialSkyFrame(time,site)
            fun project(eq:EquatorialCoordinates):SkyDiskPoint {
                val h=sky.horizontal(eq.rightAscensionHours*15,eq.declinationDegrees)
                val r=(90-h.altitudeDegrees)/90;val a=Math.toRadians(h.azimuthDegrees ?: 0.0)
                return SkyDiskPoint(-r*sin(a),-r*cos(a))
            }
            val p=project(m);val target=project(EquatorialCoordinates((Math.toDegrees(atan2(q[1],q[0]))+360)%360/15,Math.toDegrees(atan2(q[2],hypot(q[0],q[1])))))
            val angle=atan2(target.y-p.y,target.x-p.x)
            val delta=atan2(sin(moon.lunarLightAngle!!-angle),cos(moon.lunarLightAngle-angle))
            assertEquals("$date $site",0.0,delta,.003)
            val point=moon.disk ?: continue
            for(zoom in listOf(2.0,6.0,12.0)) {
                val view=SkyMapViewport(zoom,-point.x*zoom,-point.y*zoom)
                assertEquals(0.0,hypot(view.forward(point).x,view.forward(point).y),1e-12)
                assertEquals(point,view.inverse(SkyDiskPoint(0.0,0.0)))
            }
        }
    }
}
