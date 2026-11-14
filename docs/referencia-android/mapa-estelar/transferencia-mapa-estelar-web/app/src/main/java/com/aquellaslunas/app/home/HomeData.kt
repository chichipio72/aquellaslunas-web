package com.aquellaslunas.app.home

import com.aquellaslunas.astronomy.*
import com.aquellaslunas.app.sky.NightPlan
import com.aquellaslunas.app.sky.NightRepository
import com.aquellaslunas.app.sky.SkyRepository
import com.aquellaslunas.app.sky.SkyInstant
import com.aquellaslunas.app.sky.NightSky
import com.aquellaslunas.app.events.*
import java.time.*
import java.time.format.DateTimeFormatter
import java.util.Locale

data class ObserverProfile(val name: String, val location: ObserverLocation, val automatic: Boolean = false,
    val measuredAt: Instant? = null, val accuracyMeters: Float? = null)

/** Supplies one immutable observer snapshot to a calculation. */
fun interface ObserverProvider { fun current(): ObserverProfile }

sealed interface Reading<out T> {
    data class Available<T>(val value: T) : Reading<T>
    data object Unavailable : Reading<Nothing>
}
private inline fun <T> reading(block: () -> T): Reading<T> = try {
    Reading.Available(block())
} catch (e:java.util.concurrent.CancellationException) {throw e} catch (_: Exception) { Reading.Unavailable }

data class MoonDay(val date: LocalDate, val events: Reading<List<HorizonEvent>>)
data class HomeSnapshot(
    val instant: Instant,
    val observer: ObserverProfile,
    val position: Reading<BodyPosition>,
    val phase: Reading<LunarPhase>,
    val appearance: Reading<LunarAppearance>,
    val days: List<MoonDay>,
    val phases: Reading<List<PhaseEvent>> = Reading.Unavailable,
    val night: Reading<NightPlan> = Reading.Unavailable,
    val solarDays: List<Reading<DailyEvents>> = emptyList(),
    val point:SkyInstant?=null,val nightSky:Reading<NightSky> = Reading.Unavailable,
    val highlights:Reading<com.aquellaslunas.app.sky.NightHighlightsData> = Reading.Unavailable,
    val nightRequest:com.aquellaslunas.app.sky.NightRequest?=null,
    val nightEncounters:Reading<List<CalculatedLunarItem>> = Reading.Unavailable,
    val nightEncounterGroup:HomeEncounterGroup?=null,
    val upcoming:Reading<List<LunarListItem>> = Reading.Unavailable,val eventCoverageIncomplete:Boolean=false,
    val nextSunrise:Instant?=null, val nextRiseAzimuth:Double?=null,
    val todayEvents:List<LunarListItem> = emptyList(),
    val craters:com.aquellaslunas.app.moon.interactive.LunarCraterRecommendation?=null,
    val interests:HomeInterestData?=null,
    val nightBoundaries:List<Instant> = emptyList(),
    val lunarCardInterests:HomeInterestData?=null,
    val lunarCardNight:NightPlan?=null,
    val moonVisibility:Reading<HomeMoonVisibility>?=null,
)

/** Android-independent composition. A single captured instant drives all fields. */
class HomeRepository(private val astronomy: Astronomy, private val observers: ObserverProvider,
                     private val clock: Clock = Clock.systemUTC(),private val sky:SkyRepository?=null,
                     private val nights:NightRepository?=null,private val feed:LunarEventFeed?=null,
                     private val visibility:com.aquellaslunas.app.observer.VisibilityMode=com.aquellaslunas.app.observer.VisibilityMode.NAKED_EYE,
                     private val interestSource:HomeInterestSource?=null,
                     private val moonVisibilitySource:HomeMoonVisibilitySource=HomeMoonVisibilitySource(astronomy)) {
    fun load(check:()->Unit={}): HomeSnapshot= CalculationDiagnostics.measure(CalculationDiagnostics.Category.MODEL,"HomeData.load",null,results={ 1L }) { loadMeasured(check) }
    private fun loadMeasured(check:()->Unit): HomeSnapshot {
        val instant = clock.instant()
        val observer = observers.current()
        val date = instant.atZone(observer.location.zone).toLocalDate()
        // Share daily results with the night composer within this refresh only.
        val cache = mutableMapOf<LocalDate, DailyEvents>()
        val cached = object : Astronomy by astronomy {
            override fun dailyEvents(date: LocalDate, observer: ObserverLocation): DailyEvents =
                CalculationDiagnostics.cached("Home.daily",cache,date) { astronomy.dailyEvents(date, observer) }
        }
        val daily = (0L..1L).map { reading { cached.dailyEvents(date.plusDays(it), observer.location) } }
        val night = reading { (nights ?: NightRepository(cached)).upcoming(instant, observer) }
        val nightDate = (night as? Reading.Available)?.value?.date ?: date
        val point=(sky ?: SkyRepository(cached)).at(instant,observer)
        val rise=daily.flatMap {(it as? Reading.Available)?.value?.moon.orEmpty()}
            .filter {it.direction==CrossingDirection.RISING && it.instant>=instant}.minByOrNull {it.instant}
        val riseAzimuth=if((point.moon as? Reading.Available)?.value?.geometricHorizon?.altitudeDegrees?.let {it<0}==true && rise!=null)
            (reading {astronomy.position(CelestialBody.MOON,rise.instant,observer.location).geometricHorizon.azimuthDegrees} as? Reading.Available)?.value else null
        val sunrise=daily.flatMap {(it as? Reading.Available)?.value?.sun.orEmpty()}
            .filter {it.direction==CrossingDirection.RISING && it.instant>instant}.minOfOrNull {it.instant}
        return HomeSnapshot(instant, observer,point.moon,point.phase,point.appearance,
            daily.mapIndexed { index, result -> MoonDay(date.plusDays(index.toLong()),
                when (result) {
                    is Reading.Available -> Reading.Available(result.value.moon)
                    Reading.Unavailable -> Reading.Unavailable
                }) },
            reading { astronomy.nextPhases(instant, 4) },
            night, (0L..1L).map { reading { cached.dailyEvents(nightDate.plusDays(it), observer.location) } },point=point,nextSunrise=sunrise,nextRiseAzimuth=riseAzimuth,
                moonVisibility=reading {moonVisibilitySource.load(instant,observer.location,cache,check)})
    }
    fun withNight(s:HomeSnapshot,check:()->Unit={}):HomeSnapshot {
        val plan=(s.night as? Reading.Available)?.value ?: return s
        val repo=nights ?: return s
        val request=repo.request(plan,check)
        val highlights=reading {repo.homeHighlights(request,visibility,s.instant,check)}
        return s.copy(nightRequest=request,highlights=highlights,nightBoundaries=repo.homeBoundaries(request,visibility))
    }
    fun withNightSamples(s:HomeSnapshot,check:()->Unit={}):HomeSnapshot {
        val request=s.nightRequest ?: return s
        return s.copy(nightSky=reading {checkNotNull(nights).samples(request,check)})
    }
    fun withNightEncounters(s:HomeSnapshot,check:()->Unit={}):HomeSnapshot {
        val request=s.nightRequest ?: return s
        val encounters=reading {checkNotNull(nights).homeEncounters(request,visibility,check)}
        val group=if(encounters is Reading.Available)reading {checkNotNull(nights).homeEncounterGroup(request,visibility,check)} else Reading.Unavailable
        return s.copy(nightEncounters=encounters,nightEncounterGroup=(group as? Reading.Available)?.value)
    }
    fun withEvents(s:HomeSnapshot,check:()->Unit={}):HomeSnapshot {
        val events=feed ?: return s
        return try {
            val date=s.instant.atZone(s.observer.location.zone).toLocalDate()
            val nightDate=(s.night as? Reading.Available)?.value?.date ?: date
            val from=minOf(date,nightDate)
            val days=java.time.temporal.ChronoUnit.DAYS.between(from,date.plusDays(30)).toInt()
            val result=events.range(from,days,s.observer.location,check)
            val all=result.items.filter {!it.demo}
            val interests=interestSource?.evaluate(s,all,visibility,check)
            val enriched=s.copy(interests=interests)
            val card=try {interestSource?.lunarCard(enriched,all,visibility,check)}
                catch(e:java.util.concurrent.CancellationException){throw e}catch(_:Exception){null}
            s.copy(todayEvents=all,interests=interests,lunarCardInterests=card?.second,lunarCardNight=card?.first,
                upcoming=Reading.Available(all.filter {it.instant>s.instant && it.instant<date.plusDays(30).atStartOfDay(s.observer.location.zone).toInstant() && it.type!=LunarEventType.PHASE && it.hasEncounterOpportunity()}.distinctBy {it.id}.sortedWith(compareBy({it.instant},{it.id}))),
                eventCoverageIncomplete=result.failures.isNotEmpty() || result.period.days<days || interests?.warnings?.isNotEmpty()==true)
        } catch(e:java.util.concurrent.CancellationException){throw e} catch(_:Exception){s.copy(upcoming=Reading.Unavailable)}
    }

}

object HomeFormat {
    /** Visual naming: reserve quarter for 49–51%, new/full for the outer 1%.
     * Principal phase events remain exact engine roots, separate from this label. */
    fun phase(phase: LunarPhase): String = when {
        phase.illuminatedFraction <= .01 -> "Luna nueva"
        phase.illuminatedFraction >= .99 -> "Luna llena"
        phase.illuminatedFraction in .49.. .51 -> if (phase.waxing) "Cuarto creciente" else "Cuarto menguante"
        phase.illuminatedFraction > .51 -> if (phase.waxing) "Gibosa creciente" else "Gibosa menguante"
        else -> if (phase.waxing) "Luna creciente" else "Luna menguante"
    }
    val locale: Locale = Locale.forLanguageTag("es-AR")
    fun number(value: Double, decimals: Int = 1) = String.format(locale, "%.${decimals}f", value)
    fun date(instant: Instant, zone: ZoneId) = instant.atZone(zone).format(DateTimeFormatter.ofPattern("EEEE d 'de' MMMM 'de' yyyy", locale))
    fun time(instant: Instant, zone: ZoneId) = instant.atZone(zone).format(DateTimeFormatter.ofPattern("HH:mm", locale))
    fun eventTime(instant: Instant, zone: ZoneId): String =
        instant.atZone(zone).format(DateTimeFormatter.ofPattern("HH:mm '· UTC'xxx", locale))
    fun day(date: LocalDate, today: LocalDate) = when (date) {
        today -> "Hoy"
        today.plusDays(1) -> "Mañana"
        else -> date.format(DateTimeFormatter.ofPattern("d MMM", locale))
    }
    fun nearTime(instant:Instant,reference:Instant,zone:ZoneId):String {
        val local=instant.atZone(zone);val today=reference.atZone(zone).toLocalDate()
        val value=if(zone.rules.getValidOffsets(local.toLocalDateTime()).size>1)eventTime(instant,zone) else time(instant,zone)
        return (if(local.toLocalDate()==today)"" else day(local.toLocalDate(),today).lowercase(locale)+" ")+value
    }
    fun nextMoonCrossings(instant:Instant,days:List<MoonDay>):List<HorizonEvent> {
        val all=days.flatMap {(it.events as? Reading.Available)?.value.orEmpty()}.filter {it.instant>=instant}
        return CrossingDirection.entries.mapNotNull {direction->all.filter {it.direction==direction}.minByOrNull {it.instant}}.sortedBy {it.instant}
    }
    fun horizon(altitude: Double) = when {
        altitude > 0.0 -> "Sobre el horizonte"
        altitude < 0.0 -> "Bajo el horizonte"
        else -> "En el horizonte"
    }
    fun moonStatus(h:HorizontalCoordinates):String=when {
        h.altitudeDegrees<0 -> "Bajo el horizonte."
        h.altitudeDegrees==0.0 -> "En el horizonte."
        h.altitudeDegrees>=60 -> "Sobre el horizonte · muy alta."
        else -> "Sobre el horizonte, hacia ${h.azimuthDegrees?.let(::compass) ?: "el cénit"}."
    }
    fun compass(azimuth: Double): String = arrayOf("N", "NE", "E", "SE", "S", "SO", "O", "NO")[(((azimuth + 22.5) % 360) / 45).toInt()]
}
