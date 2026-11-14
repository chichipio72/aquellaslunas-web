package com.aquellaslunas.app.starmap

import org.junit.Assert.*
import org.junit.Test
import java.time.*
import kotlin.math.*

class StarMapGeometryTest {
    @Test fun cameraPreservesFocalPointAndSelectionCoordinatesWithoutRotation() {
        val focus=SkyDiskPoint(.25,-.3)
        val initial=SkyMapViewport()
        val zoomed=initial.transform(focus,SkyDiskPoint(0.0,0.0),3.0)
        val anchored=zoomed.forward(focus)
        assertEquals(focus.x,anchored.x,1e-12);assertEquals(focus.y,anchored.y,1e-12)
        val panned=zoomed.transform(SkyDiskPoint(0.0,0.0),SkyDiskPoint(.2,.1),1.0)
        assertEquals(anchored.x+.2,panned.forward(focus).x,1e-12)
        assertEquals(anchored.y+.1,panned.forward(focus).y,1e-12)
        for(view in listOf(initial,zoomed,panned,SkyMapViewport(12.0,5.0,-6.0))) {
            for(i in -10..10)for(j in -10..10) {
                val point=SkyDiskPoint(i/10.0,j/10.0)
                val restored=view.inverse(view.forward(point))
                assertEquals(point.x,restored.x,1e-12);assertEquals(point.y,restored.y,1e-12)
            }
            assertTrue(view.forward(SkyDiskPoint(-1.0,0.0)).x<view.forward(SkyDiskPoint(1.0,0.0)).x)
        }
        assertEquals(12.0,panned.transform(focus,SkyDiskPoint(0.0,0.0),100.0).zoom,0.0)
        assertEquals(initial,panned.transform(focus,SkyDiskPoint(0.0,0.0),.01))
        assertEquals(initial,initial.transform(focus,SkyDiskPoint(.8,.8),1.0))
    }
    @Test fun sliderTraversesTheWholeCivilDayWithoutLeakingIntoTomorrow() {
        for((date,zone,seconds) in listOf(Triple("2026-11-08","America/Argentina/Buenos_Aires",86400L),
            Triple("2026-03-08","America/New_York",82800L),Triple("2026-11-01","America/New_York",90000L))) {
            val day=com.aquellaslunas.app.sky.CivilDay(LocalDate.parse(date),ZoneId.of(zone))
            assertEquals(seconds,day.seconds)
            var previous=day.start
            for(i in 0..100) {
                val at=StarMapTime.dayInstant(day,i/100.0)
                assertEquals(day.date,at.atZone(day.zone).toLocalDate())
                assertFalse(at<previous);previous=at
            }
            assertTrue(StarMapTime.dayInstant(day,1.0)<day.end)
            assertEquals(day.date.plusDays(1),StarMapTime.dayInstant(day,1.0).plusSeconds(3600).atZone(day.zone).toLocalDate())
            assertEquals(day.date.minusDays(1),day.start.minusSeconds(3600).atZone(day.zone).toLocalDate())
        }
        val normal=com.aquellaslunas.app.sky.CivilDay(LocalDate.of(2026,11,8),ZoneId.of("America/Argentina/Buenos_Aires"))
        assertEquals(LocalTime.of(18,0),StarMapTime.dayInstant(normal,.75).atZone(normal.zone).toLocalTime())
        assertEquals(.75,StarMapTime.dayFraction(normal,StarMapTime.dayInstant(normal,.75)),1e-12)
    }
    @Test fun projectionCardinalsZenithAndGeometricHorizon() {
        val expected=listOf(0.0 to SkyDiskPoint(0.0,-1.0),90.0 to SkyDiskPoint(-1.0,0.0),
            180.0 to SkyDiskPoint(0.0,1.0),270.0 to SkyDiskPoint(1.0,0.0))
        expected.forEach {(az,p)->
            val actual=SkyDiskProjection.project(0.0,az)!!
            assertEquals(p.x,actual.x,1e-12);assertEquals(p.y,actual.y,1e-12)
        }
        for(az in 0..360) {
            assertEquals(0.0,SkyDiskProjection.project(90.0,az.toDouble())!!.let {hypot(it.x,it.y)},1e-12)
            assertNull(SkyDiskProjection.project(-0.00001,az.toDouble()))
            for(alt in 0..90) assertTrue(SkyDiskProjection.project(alt.toDouble(),az.toDouble())!!.let {hypot(it.x,it.y)}<=1.0+1e-12)
        }
        assertEquals(.5,SkyDiskProjection.project(45.0,0.0)!!.let {hypot(it.x,it.y)},1e-12)
    }
    @Test fun displayBrightnessIsMonotonicAndMissingColorIsNeutral() {
        val mags=listOf(-1.46,0.0,1.0,3.0,5.0,6.5)
        mags.zipWithNext().forEach {(bright,faint)->
            assertTrue(StarMapAppearance.radiusDp(bright)>StarMapAppearance.radiusDp(faint))
            assertTrue(StarMapAppearance.alpha(bright)>StarMapAppearance.alpha(faint))
        }
        assertEquals(0xE8EBEF,StarMapAppearance.rgb(null))
        assertTrue((StarMapAppearance.rgb(1.85) shr 16 and 255) > (StarMapAppearance.rgb(1.85) and 255))
        assertTrue((StarMapAppearance.rgb(-.3) and 255) > (StarMapAppearance.rgb(-.3) shr 16 and 255))
        assertTrue(StarMapAppearance.radiusDp(-1.46)<1.8f)
        assertTrue(StarMapAppearance.haloAlpha(-1.46)>StarMapAppearance.haloAlpha(0.0))
        assertEquals(0f,StarMapAppearance.haloAlpha(1.5),0f)
        assertEquals(0f,StarMapAppearance.haloAlpha(6.5),0f)
    }
    @Test fun localTimeUsesObserverZoneAndRejectsDstGapOverlapAndSkippedDate() {
        val instant=Instant.parse("2026-11-08T03:30:00Z")
        for(zone in listOf("America/Argentina/Buenos_Aires","Asia/Tokyo","Pacific/Auckland")) {
            val z=ZoneId.of(zone)
            assertEquals(instant,StarMapTime.resolve(instant.atZone(z).toLocalDateTime(),z))
        }
        listOf("2026-03-08T02:30" to "America/New_York","2026-11-01T01:30" to "America/New_York",
            "2011-12-30T12:00" to "Pacific/Apia").forEach {(local,zone)->
            assertThrows(IllegalArgumentException::class.java) {StarMapTime.resolve(LocalDateTime.parse(local),ZoneId.of(zone))}
        }
    }
}
