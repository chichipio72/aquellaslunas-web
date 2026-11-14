package com.aquellaslunas.app.navigation

import com.aquellaslunas.app.sky.TimeSpan
import com.aquellaslunas.app.home.ObserverProfile
import com.aquellaslunas.app.events.*
import com.aquellaslunas.app.eclipses.*
import com.aquellaslunas.app.planner.PlannerClock
import com.aquellaslunas.astronomy.*
import java.time.*
import java.util.concurrent.CancellationException
import kotlin.math.abs

enum class EventToolKind { MOONRISE, MOONSET, CONJUNCTION, ECLIPSE, EARTHSHINE }
enum class EventTool { PLANNER, PHOTOGRAPHY }
data class EventToolRequest(val id:String,val instant:Instant,val kind:EventToolKind,val observer:ObserverProfile,
    val targetId:String?=null,val eclipse:EclipseEntry?=null)
data class EventToolContext(val request:EventToolRequest,val observation:Instant) {
    val horizon get()=request.kind in setOf(EventToolKind.MOONRISE,EventToolKind.MOONSET,EventToolKind.EARTHSHINE)
    val selected get()=request.targetId?.let(::setOf).orEmpty()
    val timeOffset get()=if(horizon)Duration.between(request.instant,observation).toMinutes().toInt() else 0
    val photoBase get()=if(horizon)request.instant else observation
}

fun lunarToolRequest(item:LunarListItem,observer:ObserverProfile):EventToolRequest? {
    if(item.demo)return null
    val e=item as? CalculatedLunarItem ?: return null
    if(e.observingLocation!=null && e.observingLocation!=observer.location)return null
    val kind=when(e.type){
        LunarEventType.EARTHSHINE->if(e.solarReference!=null)EventToolKind.EARTHSHINE else return null
        LunarEventType.CONJUNCTION->EventToolKind.CONJUNCTION
        LunarEventType.ECLIPSE->EventToolKind.ECLIPSE
        LunarEventType.SOLAR_NEARNESS->when(e.horizonEvent?.direction){CrossingDirection.RISING->EventToolKind.MOONRISE;CrossingDirection.SETTING->EventToolKind.MOONSET;null->return null}
        else->return null
    }
    return EventToolRequest(e.id,e.solarReference?.instant ?: e.horizonEvent?.instant ?: e.instant,kind,observer,e.targetIds.singleOrNull())
}
fun horizonToolRequest(e:HorizonEvent,o:ObserverProfile)=EventToolRequest("moon-${e.direction}-${e.instant}",e.instant,
    if(e.direction==CrossingDirection.RISING)EventToolKind.MOONRISE else EventToolKind.MOONSET,o)
fun eclipseToolRequest(e:EclipseEntry,o:ObserverProfile)=EventToolRequest(e.event.id,e.shownPeak,EventToolKind.ECLIPSE,o,eclipse=e)

/** Local opportunity selection only: shared ephemerides/rules, never a second orbital model. */
class EventToolResolver(private val astronomy:Astronomy,private val objects:ObjectEphemeris,
    private val eclipses:((EventToolRequest,()->Unit)->EclipseEntry?)?=null) {
    private val cache=object:LinkedHashMap<EventToolRequest,EventToolContext?>(128,.75f,true){
        override fun removeEldestEntry(eldest:MutableMap.MutableEntry<EventToolRequest,EventToolContext?>?)=size>128
    }
    fun resolve(request:EventToolRequest,check:()->Unit={}):EventToolContext? {
        synchronized(cache){if(cache.containsKey(request))return cache[request]}
        check()
        val moment=when(request.kind) {
            EventToolKind.MOONRISE,EventToolKind.MOONSET->horizon(request,check)
            EventToolKind.EARTHSHINE->completeLunarDisk(request,check)
            EventToolKind.CONJUNCTION->conjunction(request,check)
            EventToolKind.ECLIPSE->{
                val e=request.eclipse ?: eclipses?.invoke(request,check)
                if(e?.local?.visible!=true)null else nearestInWindows(e.shownPeak,e.local.windows)
            }
        }
        check()
        val result=moment?.takeIf {it.atZone(request.observer.location.zone).toLocalDate() in PlannerClock.MIN_DATE..PlannerClock.MAX_DATE}
            ?.takeIf {request.instant.atZone(request.observer.location.zone).toLocalDate() in PlannerClock.MIN_DATE..PlannerClock.MAX_DATE}
            ?.let {EventToolContext(request,it)}
        synchronized(cache){cache[request]=result};return result
    }
    /** Nearest minute within ±90 min on the solar event's local date. No visibility prediction. */
    private fun completeLunarDisk(r:EventToolRequest,check:()->Unit):Instant {
        val site=r.observer.location
        val date=r.instant.atZone(site.zone).toLocalDate()
        fun complete(at:Instant):Boolean {
            check()
            if(at.atZone(site.zone).toLocalDate()!=date)return false
            val moon=astronomy.position(CelestialBody.MOON,at,site,AtmosphericRefraction.NONE)
            return moon.geometricHorizon.altitudeDegrees-moon.topocentricAngularDiameterDegrees/2>=.05
        }
        if(complete(r.instant))return r.instant
        val waxing=astronomy.lunarPhase(r.instant).waxing
        for(minute in 1L..90L) {
            // Equal-distance ties favor the evening after sunset or morning before sunrise.
            val signs=if(waxing)listOf(1L,-1L) else listOf(-1L,1L)
            signs.map {r.instant.plusSeconds(it*minute*60)}.firstOrNull(::complete)?.let {return it}
        }
        return r.instant
    }
    private fun horizon(r:EventToolRequest,check:()->Unit):Instant? {
        val o=r.observer.location;val t=r.instant
        fun position(at:Instant)=astronomy.position(CelestialBody.MOON,at,o)
        val crossingDirection=if(r.kind==EventToolKind.MOONRISE)CrossingDirection.RISING else CrossingDirection.SETTING
        val date=t.atZone(o.zone).toLocalDate()
        val day=astronomy.dailyEvents(date,o)
        if(day.moon.none {it.direction==crossingDirection && Duration.between(it.instant,t).abs()<=Duration.ofSeconds(2)})return null
        val direction=if(r.kind==EventToolKind.MOONRISE)1 else -1
        val events=(-1L..1L).flatMap {d->check();if(d==0L)day.moon else astronomy.dailyEvents(date.plusDays(d),o).moon}
        val boundary=events.filter {it.direction!=crossingDirection && Duration.between(t,it.instant).seconds*direction>0}
            .minByOrNull {Duration.between(t,it.instant).abs()}?.instant
        val initial=position(t)
        var previous=initial.geometricHorizon.altitudeDegrees
        var best:Instant?=null;var highest=Double.NEGATIVE_INFINITY
        for(minute in 1..1080) {
            check();val at=t.plusSeconds(direction*minute*60L)
            if(boundary!=null && Duration.between(at,boundary).seconds*direction<=0)break
            val p=position(at);val h=p.geometricHorizon.altitudeDegrees
            if(minute==1 && h<=previous)return null
            if(h>highest){highest=h;best=at}
            if(h>=3.0)return if(minute>1 && abs(previous-3)<abs(h-3))at.minusSeconds(direction*60L) else at
            previous=h
        }
        return best
    }
    private fun conjunction(r:EventToolRequest,check:()->Unit):Instant? {
        val id=r.targetId ?: return null
        val target=Planet.entries.firstOrNull {it.name.lowercase()==id}?.let {CelestialTarget.Planetary(it)}
            ?: CelestialCatalog.objects().firstOrNull {it.id==id && it.kind==ObjectKind.STAR}?.let {CelestialTarget.Catalog(it.id)} ?: return null
        val service=ObjectObservabilityService(astronomy,objects)
        fun visible(t:Instant):Boolean {check();return service.evaluate(target,t,r.observer.location,ObjectObservationRules.photograph()).observable}
        if(visible(r.instant))return r.instant
        for(seconds in 300L..86400L step 300L) {
            val candidates=listOf(-1L,1L).mapNotNull {sign->
                val t=r.instant.plusSeconds(sign*seconds)
                if(!visible(t))null else {
                    var invalid=r.instant.plusSeconds(sign*(seconds-300));var valid=t
                    repeat(14){val mid=invalid.plusNanos(Duration.between(invalid,valid).toNanos()/2);if(visible(mid))valid=mid else invalid=mid}
                    valid
                }
            }
            if(candidates.isNotEmpty())return candidates.minBy {Duration.between(r.instant,it).abs()}
        }
        return null
    }
    companion object {
        fun nearestInWindows(instant:Instant,windows:List<TimeSpan>):Instant?=windows.map {span->
            instant.coerceIn(span.start,span.end.minusNanos(1))
        }.minByOrNull {Duration.between(instant,it).abs()}
    }
}
