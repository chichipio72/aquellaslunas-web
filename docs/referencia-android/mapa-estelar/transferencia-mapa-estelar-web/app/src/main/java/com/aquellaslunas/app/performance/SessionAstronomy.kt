package com.aquellaslunas.app.performance

import com.aquellaslunas.astronomy.*
import java.time.Instant
import java.time.LocalDate

data class CalculationStats(val requests: Long,val hits: Long,val executions: Long,val failures: Long,
    val executionNanos: Long,val mainThreadExecutions: Long,val entries: Int)

/** Exact-key, bounded, process-memory memoization of immutable scientific results.
 * No time rounding, no persistent data, no observer-independent shortcut for local results.
 * One lock per operation prevents duplicate in-flight work; it is never held across operations.
 * Exceptions (including cancellation) are counted but never retained. Callers still run on Default.
 * cacheEnabled=false provides the identical diagnostic path with no memoization for comparisons.
 */
class SessionAstronomy(private val delegate: Astronomy,private val cacheEnabled: Boolean=true,
    private val isMainThread: () -> Boolean = {false}): Astronomy {
    private class Memo<K,V>(private val operation: String,private val capacity: Int,private val onMain: () -> Boolean) {
        private val values=LinkedHashMap<K,V>(16,.75f,true)
        private var requests=0L; private var hits=0L; private var executions=0L; private var failures=0L
        private var nanos=0L; private var main=0L
        @Synchronized fun get(key: K,calculate: () -> V): V =
            CalculationDiagnostics.measure(CalculationDiagnostics.Category.CACHE,operation,reused=values.containsKey(key)) {getMeasured(key,calculate)}
        private fun getMeasured(key: K,calculate: () -> V): V {
            val legacy=CalculationDiagnostics.sink!=null
            if(legacy) requests++
            if(values.containsKey(key)) { if(legacy) hits++; return values.getValue(key) }
            if(legacy) { executions++; if(onMain()) main++ }
            val start=if(legacy) System.nanoTime() else 0L
            try {
                val value=calculate()
                if(capacity>0) {
                    values[key]=value
                    while(values.size>capacity) values.remove(values.keys.first())
                }
                return value
            } catch(e: Throwable) { if(legacy) failures++; throw e }
            finally { if(legacy) nanos+=System.nanoTime()-start }
        }
        @Synchronized fun stats()=CalculationStats(requests,hits,executions,failures,nanos,main,values.size)
    }
    private data class PositionKey(val body: CelestialBody,val instant: Instant,val observer: ObserverLocation,val refraction: AtmosphericRefraction)
    private data class LocalKey(val instant: Instant,val observer: ObserverLocation)
    private data class DayKey(val date: LocalDate,val observer: ObserverLocation)
    private fun capacity(n: Int)=if(cacheEnabled) n else 0
    private val positions=Memo<PositionKey,BodyPosition>("Session.positions",capacity(4096),isMainThread)
    private val phases=Memo<Instant,LunarPhase>("Session.phases",capacity(1024),isMainThread)
    private val appearances=Memo<LocalKey,LunarAppearance>("Session.appearances",capacity(256),isMainThread)
    private val days=Memo<DayKey,DailyEvents>("Session.days",capacity(96),isMainThread)
    private val next=Memo<Pair<Instant,Int>,List<PhaseEvent>>("Session.next",capacity(32),isMainThread)
    private val ranges=Memo<Pair<Instant,Instant>,List<PhaseEvent>>("Session.ranges",capacity(32),isMainThread)
    override fun position(body: CelestialBody,instant: Instant,observer: ObserverLocation,refraction: AtmosphericRefraction)=
        positions.get(PositionKey(body,instant,observer,refraction)) { CalculationDiagnostics.measure(CalculationDiagnostics.Category.TOPOCENTRIC,"Provider.position",results={1L}) {delegate.position(body,instant,observer,refraction)} }
    override fun lunarPhase(instant: Instant)=phases.get(instant) {delegate.lunarPhase(instant)}
    override fun lunarAppearance(instant: Instant,observer: ObserverLocation)=appearances.get(LocalKey(instant,observer)) {CalculationDiagnostics.measure(CalculationDiagnostics.Category.TOPOCENTRIC,"Provider.appearance",results={1L}) {delegate.lunarAppearance(instant,observer)}}
    override fun dailyEvents(date: LocalDate,observer: ObserverLocation)=days.get(DayKey(date,observer)) {CalculationDiagnostics.measure(CalculationDiagnostics.Category.TOPOCENTRIC,"Provider.daily",java.time.Duration.between(date.atStartOfDay(observer.zone),date.plusDays(1).atStartOfDay(observer.zone)).seconds,results={(it.sun.size+it.moon.size+it.twilight.values.sumOf {e->e.size}).toLong()}) {delegate.dailyEvents(date,observer)}}
    override fun nextPhases(after: Instant,count: Int)=next.get(after to count) {CalculationDiagnostics.measure(CalculationDiagnostics.Category.GLOBAL_SEARCH,"Provider.nextPhases") {delegate.nextPhases(after,count)}}
    override fun phasesBetween(startInclusive: Instant,endExclusive: Instant)=ranges.get(startInclusive to endExclusive) {CalculationDiagnostics.measure(CalculationDiagnostics.Category.GLOBAL_SEARCH,"Provider.phases",java.time.Duration.between(startInclusive,endExclusive).seconds) {delegate.phasesBetween(startInclusive,endExclusive)}}
    fun diagnostics(): Map<String,CalculationStats> = linkedMapOf("position" to positions.stats(),"lunarPhase" to phases.stats(),
        "lunarAppearance" to appearances.stats(),"dailyEvents" to days.stats(),"nextPhases" to next.stats(),"phasesBetween" to ranges.stats())
}
