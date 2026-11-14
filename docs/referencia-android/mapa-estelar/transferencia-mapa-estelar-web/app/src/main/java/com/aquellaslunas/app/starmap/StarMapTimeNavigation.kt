package com.aquellaslunas.app.starmap

import java.time.Instant
import java.time.ZoneId

enum class SkyTimeUnit(val label:String,val singular:String) {
    MONTH("Mes","mes"),DAY("Día","día"),HOUR("Hora","hora"),MINUTE("Min","minuto")
}

/** Calendar units retain local time/preferred offset; clock units traverse actual
 * elapsed time, including both occurrences of a repeated DST hour. No engine changes. */
object StarMapTimeNavigation {
    fun step(instant:Instant,zone:ZoneId,unit:SkyTimeUnit,direction:Int):Instant? {
        require(direction==1 || direction== -1)
        val local=instant.atZone(zone)
        val next=when(unit) {
            SkyTimeUnit.MINUTE->local.plusMinutes(direction.toLong())
            SkyTimeUnit.HOUR->local.plusHours(direction.toLong())
            SkyTimeUnit.DAY->local.plusDays(direction.toLong())
            SkyTimeUnit.MONTH->local.plusMonths(direction.toLong())
        }
        return next.toInstant().takeIf {next.toLocalDate() in StarMapTime.min..StarMapTime.max}
    }
    /** Initial long-press delay is 450 ms; acceleration changes cadence, never unit size. */
    fun repeatDelay(completed:Int):Long = when {completed<5->240L;completed<15->120L;else->60L}
}
