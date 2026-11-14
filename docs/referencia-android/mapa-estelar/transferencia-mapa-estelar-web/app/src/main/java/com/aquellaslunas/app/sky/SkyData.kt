package com.aquellaslunas.app.sky

import com.aquellaslunas.app.home.ObserverProfile
import com.aquellaslunas.app.home.Reading
import com.aquellaslunas.astronomy.*
import java.time.*
import kotlinx.coroutines.CancellationException

/** Instants, not wall-clock hours: includes DST overlaps and excludes the next civil day. */
data class CivilDay(val date: LocalDate, val zone: ZoneId) {
    val start: Instant = date.atStartOfDay(zone).toInstant()
    val end: Instant = date.plusDays(1).atStartOfDay(zone).toInstant()
    val seconds: Long = Duration.between(start, end).seconds
    val skipped: Boolean get() = seconds == 0L
    fun instant(fraction: Double): Instant {
        require(!skipped && fraction.isFinite())
        return TimeSpan(start, end).instant(fraction)
    }
    fun fraction(instant: Instant): Double = if (seconds <= 1) 0.0 else
        TimeSpan(start, end).fraction(instant)
}

data class DayLengths(val daylight: Duration, val night: Duration)
object DaylightIntervals {
    fun measure(events: DailyEvents): DayLengths? {
        if (events.start == events.end) return null
        var above = events.sunAboveHorizonAtStart ?: return null
        var cursor = events.start
        var light = Duration.ZERO
        events.sun.sortedBy { it.instant }.forEach { event ->
            require(event.instant >= events.start && event.instant < events.end)
            if (above) light = light.plus(Duration.between(cursor, event.instant))
            cursor = event.instant
            above = event.direction == CrossingDirection.RISING
        }
        if (above) light = light.plus(Duration.between(cursor, events.end))
        return DayLengths(light, Duration.between(events.start, events.end).minus(light))
    }
    private val DailyEvents.start get() = startInclusive
    private val DailyEvents.end get() = endExclusive
}

data class AltitudeSample(val fraction: Double, val sun: Double?, val moon: Double?)
data class SkyDay(val observer: ObserverProfile, val day: CivilDay, val events: Reading<DailyEvents>,
    val lengths: DayLengths?, val samples: List<AltitudeSample>,val facts:DayFacts?=null,
    val clockSamples:List<List<AltitudeSample>> = emptyList())
data class SkyInstant(val instant: Instant, val sun: Reading<BodyPosition>, val moon: Reading<BodyPosition>,
    val phase: Reading<LunarPhase>, val illumination: Reading<Double>,
    val appearance: Reading<LunarAppearance> = Reading.Unavailable,val age:Reading<LunarAge?> = Reading.Unavailable)

internal inline fun <T> reading(block: () -> T): Reading<T> = try { Reading.Available(block()) }
catch (cancelled: CancellationException) { throw cancelled }
catch (_: Exception) { Reading.Unavailable }

/** Domain composition only. No interpolation of astronomy values or provider-specific imports. */
class SkyRepository(private val astronomy: Astronomy,private val cacheResults: Boolean = true,private val facts:DayFactsSource?=null,
    private val comparisonSource:SkyComparisonSource?=null) {
    fun comparisons(day:SkyDay,check:()->Unit={}):SkyComparisons?=comparisonSource?.load(day.day.date,day.observer,check)
    private var lastComplete: SkyDay? = null
    @Synchronized fun load(date: LocalDate, observer: ObserverProfile, checkCancellation: () -> Unit = {}): SkyDay= CalculationDiagnostics.measure(CalculationDiagnostics.Category.MODEL,"SkyData.load",CivilDay(date,observer.location.zone).seconds,results={ it.samples.size.toLong() }) { loadMeasured(date,observer,checkCancellation) }
    private fun loadMeasured(date: LocalDate, observer: ObserverProfile, checkCancellation: () -> Unit = {}): SkyDay {
        checkCancellation()
        val candidate=if(cacheResults) lastComplete?.takeIf {it.day.date==date && it.observer==observer} else null
        CalculationDiagnostics.measure(CalculationDiagnostics.Category.CACHE,"Sky.complete",reused=candidate!=null) {candidate}?.let {return it}
        val day = CivilDay(date, observer.location.zone)
        if (day.skipped) return SkyDay(observer, day, Reading.Unavailable, null, emptyList())
        val details=facts?.facts(date,observer.location)
        val events = details?.events ?: reading { astronomy.dailyEvents(date, observer.location) }
        val samples = samples(TimeSpan(day.start, day.end), observer, checkCancellation)
        val result=SkyDay(observer, day, events, (events as? Reading.Available)?.value?.let(DaylightIntervals::measure), samples,details,
            clockAltitudeSegments(day,samples.map {day.instant(it.fraction) to it}))
        checkCancellation()
        if(cacheResults && events is Reading.Available && samples.all {it.sun!=null && it.moon!=null}) lastComplete=result
        return result
    }
    fun samples(span: TimeSpan, observer: ObserverProfile, checkCancellation: () -> Unit = {}): List<AltitudeSample> = buildList {
            // At most 5 minutes apart, including the final second. Real duration may not be 24 h.
            val intervals = ((span.seconds + 299) / 300).toInt().coerceAtLeast(1)
            for (index in 0..intervals) {
                checkCancellation()
                val fraction = index.toDouble() / intervals
                val instant = span.instant(fraction)
                fun altitude(body: CelestialBody) = (reading { astronomy.position(body, instant, observer.location).geometricHorizon.altitudeDegrees } as? Reading.Available)?.value
                add(AltitudeSample(fraction, altitude(CelestialBody.SUN), altitude(CelestialBody.MOON)))
            }
    }
    @Synchronized fun at(instant: Instant, observer: ObserverProfile): SkyInstant= CalculationDiagnostics.measure(CalculationDiagnostics.Category.TOPOCENTRIC,"SkyData.at",null,results={ 1L }) { atMeasured(instant,observer) }
    private fun atMeasured(instant: Instant, observer: ObserverProfile): SkyInstant {
        val appearance = reading { astronomy.lunarAppearance(instant, observer.location) }
        return SkyInstant(instant,
        reading { astronomy.position(CelestialBody.SUN, instant, observer.location) },
        reading { astronomy.position(CelestialBody.MOON, instant, observer.location) },
        reading { astronomy.lunarPhase(instant) },
        when (appearance) {
            is Reading.Available -> Reading.Available(appearance.value.illuminatedFraction)
            Reading.Unavailable -> Reading.Unavailable
        }, appearance,facts?.age(instant) ?: Reading.Unavailable)
    }
}
