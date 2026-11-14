package com.aquellaslunas.app.starmap

import org.junit.Assert.*
import org.junit.Test
import java.time.*

class StarMapTimeNavigationTest {
    private val utc=ZoneId.of("UTC")
    private val ny=ZoneId.of("America/New_York")
    @Test fun minutesHoursAndBothDirectionsPreserveElapsedTimeAndPrecision() {
        val t=Instant.parse("2026-12-31T23:59:27.123456789Z")
        for((unit,seconds)in listOf(SkyTimeUnit.MINUTE to 60L,SkyTimeUnit.HOUR to 3600L))for(d in listOf(-1,1)) {
            assertEquals(t.plusSeconds(seconds*d),StarMapTimeNavigation.step(t,utc,unit,d))
        }
        assertEquals(LocalDate.of(2027,1,1),StarMapTimeNavigation.step(t,utc,SkyTimeUnit.MINUTE,1)!!.atZone(utc).toLocalDate())
    }
    @Test fun calendarMonthsClampDayAndHandleLeapYearsAndYearBoundaries() {
        for((input,expected)in listOf("2024-01-31T14:23:00Z" to "2024-02-29T14:23:00Z",
            "2025-01-31T14:23:00Z" to "2025-02-28T14:23:00Z",
            "2026-12-15T14:23:00Z" to "2027-01-15T14:23:00Z"))
            assertEquals(Instant.parse(expected),StarMapTimeNavigation.step(Instant.parse(input),utc,SkyTimeUnit.MONTH,1))
        assertEquals(Instant.parse("2024-02-29T14:23:00Z"),StarMapTimeNavigation.step(Instant.parse("2024-03-31T14:23:00Z"),utc,SkyTimeUnit.MONTH,-1))
        assertEquals(Instant.parse("2026-12-01T00:00:00Z"),StarMapTimeNavigation.step(Instant.parse("2027-01-01T00:00:00Z"),utc,SkyTimeUnit.MONTH,-1))
        assertEquals(Instant.parse("2024-02-29T00:00:00Z"),StarMapTimeNavigation.step(Instant.parse("2024-03-01T00:00:00Z"),utc,SkyTimeUnit.DAY,-1))
    }
    @Test fun civilDaysAndMonthsRespectDstInsteadOfFixedDurations() {
        val spring=ZonedDateTime.of(2026,3,7,12,15,0,0,ny).toInstant()
        val next=StarMapTimeNavigation.step(spring,ny,SkyTimeUnit.DAY,1)!!
        assertEquals(23,Duration.between(spring,next).toHours());assertEquals(LocalTime.of(12,15),next.atZone(ny).toLocalTime())
        val fall=ZonedDateTime.of(2026,10,31,12,15,0,0,ny).toInstant()
        assertEquals(25,Duration.between(fall,StarMapTimeNavigation.step(fall,ny,SkyTimeUnit.DAY,1)).toHours())
        val month=StarMapTimeNavigation.step(ZonedDateTime.of(2026,2,15,12,15,0,0,ny).toInstant(),ny,SkyTimeUnit.MONTH,1)!!
        assertEquals(LocalTime.of(12,15),month.atZone(ny).toLocalTime());assertEquals(ZoneOffset.ofHours(-4),month.atZone(ny).offset)
    }
    @Test fun repeatedHoursGapsAndSkippedDatesHaveDeterministicSemantics() {
        val first=Instant.parse("2026-11-01T05:30:00Z")
        val second=StarMapTimeNavigation.step(first,ny,SkyTimeUnit.HOUR,1)!!
        assertEquals(first.atZone(ny).toLocalDateTime(),second.atZone(ny).toLocalDateTime())
        assertNotEquals(first.atZone(ny).offset,second.atZone(ny).offset)
        assertEquals(first,StarMapTimeNavigation.step(second,ny,SkyTimeUnit.HOUR,-1))
        val gap=ZonedDateTime.of(2026,3,7,2,30,0,0,ny).toInstant()
        assertEquals(LocalTime.of(3,30),StarMapTimeNavigation.step(gap,ny,SkyTimeUnit.DAY,1)!!.atZone(ny).toLocalTime())
        val apia=ZoneId.of("Pacific/Apia")
        val before=ZonedDateTime.of(2011,12,29,12,0,0,0,apia).toInstant()
        assertEquals(LocalDate.of(2011,12,31),StarMapTimeNavigation.step(before,apia,SkyTimeUnit.DAY,1)!!.atZone(apia).toLocalDate())
    }
    @Test fun domainStopsWithoutJumpingAndRepeatAcceleratesWithoutChangingUnits() {
        assertNull(StarMapTimeNavigation.step(StarMapTime.min.atStartOfDay(utc).toInstant(),utc,SkyTimeUnit.MINUTE,-1))
        assertNull(StarMapTimeNavigation.step(StarMapTime.max.atTime(23,59).atZone(utc).toInstant(),utc,SkyTimeUnit.MINUTE,1))
        val delays=(0..100).map(StarMapTimeNavigation::repeatDelay)
        assertTrue(delays.zipWithNext().all {(a,b)->b<=a});assertEquals(60L,delays.last())
    }
}
