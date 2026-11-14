package com.aquellaslunas.app.navigation

import com.aquellaslunas.app.home.ObserverProfile
import com.aquellaslunas.app.eclipses.*
import com.aquellaslunas.app.events.*
import com.aquellaslunas.app.photography.*
import com.aquellaslunas.app.sky.TimeSpan
import com.aquellaslunas.astronomy.*
import com.aquellaslunas.astronomy.engine.*
import org.junit.Assert.*
import org.junit.Test
import java.time.*
import kotlin.math.abs

class EventToolContextTest {
    private val engine=AstronomyEngine()
    private val ephemeris=ObjectAstronomyEngine()
    private val resolver=EventToolResolver(engine,ephemeris)
    private val observer=ObserverProfile("Buenos Aires",ObserverLocation(-34.6037,-58.3816,0.0,ZoneId.of("America/Argentina/Buenos_Aires")))
    private fun crossing(date:String,direction:CrossingDirection,o:ObserverProfile=observer)=engine.dailyEvents(LocalDate.parse(date),o.location).moon.first {it.direction==direction}
    @Test fun `rise and set use actual height while keeping exact canonical event`() {
        for(e in listOf(crossing("2026-08-28",CrossingDirection.RISING),crossing("2026-08-29",CrossingDirection.SETTING))) {
            val c=resolver.resolve(horizonToolRequest(e,observer))!!
            assertEquals(e.instant,c.request.instant);assertEquals(e.instant,c.photoBase)
            assertEquals(c.observation,e.instant.plusSeconds(c.timeOffset*60L))
            assertTrue(if(e.direction==CrossingDirection.RISING)c.timeOffset>1 else c.timeOffset < -1)
            val h=engine.position(CelestialBody.MOON,c.observation,observer.location).geometricHorizon.altitudeDegrees
            assertTrue("height=$h",abs(h-3)<.3)
        }
    }
    @Test fun `midnight crossing preserves base date and exact elapsed offset`() {
        val e=crossing("2026-09-30",CrossingDirection.RISING)
        val c=resolver.resolve(horizonToolRequest(e,observer))!!
        assertEquals(LocalDate.parse("2026-09-30"),c.photoBase.atZone(observer.location.zone).toLocalDate())
        assertEquals(LocalDate.parse("2026-10-01"),c.observation.atZone(observer.location.zone).toLocalDate())
        assertEquals(c.observation,c.photoBase.plusSeconds(c.timeOffset*60L))
    }
    @Test fun `grazing appearance uses its maximum and never a subsequent appearance`() {
        val o=ObserverProfile("Tromsø",ObserverLocation(69.6492,18.9553,0.0,ZoneId.of("Europe/Oslo")))
        val e=crossing("2026-08-18",CrossingDirection.RISING,o)
        val c=resolver.resolve(horizonToolRequest(e,o))!!
        fun height(t:Instant)=engine.position(CelestialBody.MOON,t,o.location).geometricHorizon.altitudeDegrees
        val h=height(c.observation)
        assertTrue("grazing height=$h",h>0 && h<3)
        assertTrue(h>=height(c.observation.minusSeconds(60)) && h>=height(c.observation.plusSeconds(60)))
        assertTrue(Duration.between(e.instant,c.observation)<Duration.ofHours(18))
    }
    @Test fun `conjunction selects nearest valid local opportunity or offers no action`() {
        val r=EventToolRequest("venus",Instant.parse("2026-08-16T06:55:50Z"),EventToolKind.CONJUNCTION,observer,"venus")
        val c=resolver.resolve(r)!!
        assertNotEquals(r.instant,c.observation)
        assertTrue(Duration.between(r.instant,c.observation).abs()<=Duration.ofDays(1))
        assertTrue(ObjectObservabilityService(engine,ephemeris).evaluate(CelestialTarget.Planetary(Planet.VENUS),c.observation,observer.location,ObjectObservationRules.photograph()).observable)
        assertEquals(c.observation,resolver.resolve(r.copy(instant=c.observation))!!.observation)
        assertNull(resolver.resolve(r.copy(targetId="unknown-star")))
        assertNull(resolver.resolve(r.copy(instant=Instant.parse("2026-08-28T15:00:00Z"))))
    }
    @Test fun `eclipse requires known local visibility and chooses an actual visible interval`() {
        val t=Instant.parse("2026-08-28T04:12:00Z")
        val event=PrecomputedEvent("eclipse","eclipse","lunar_eclipse","moon",t,"{}","Eclipse","fixture")
        val local=EclipseLocal(true,"parcial",t,windows=listOf(TimeSpan(t.plusSeconds(600),t.plusSeconds(3600))))
        val e=EclipseEntry(event,false,"partial",local)
        val r=eclipseToolRequest(e,observer)
        val c=resolver.resolve(r)!!
        assertEquals(t,c.request.instant);assertEquals(t.plusSeconds(600),c.observation)
        assertEquals(0,c.timeOffset);assertEquals(c.observation,c.photoBase)
        assertNull(resolver.resolve(r.copy(eclipse=e.copy(local=local.copy(visible=false)))))
        assertNull(resolver.resolve(r.copy(eclipse=e.copy(local=local.copy(visible=null)))))
        assertNull(resolver.resolve(r.copy(eclipse=e.copy(local=local.copy(windows=emptyList())))))
        assertEquals(t,resolver.resolve(r.copy(eclipse=e.copy(local=local.copy(windows=listOf(TimeSpan(t.minusSeconds(60),t.plusSeconds(60)))))))!!.observation)
    }
    @Test fun `typed source events exclude unsupported phenomena and stale locations`() {
        val e=crossing("2026-08-28",CrossingDirection.RISING)
        val item=CalculatedLunarItem("rise",e.instant,LunarEventType.SOLAR_NEARNESS,"Cualquier título","","",emptyList(),horizonEvent=e,observingLocation=observer.location)
        assertEquals(EventToolKind.MOONRISE,lunarToolRequest(item,observer)!!.kind)
        assertNull(lunarToolRequest(item.copy(type=LunarEventType.APSIS),observer))
        assertNull(lunarToolRequest(item,observer.copy(location=observer.location.copy(latitudeDegrees=40.0))))
        assertNull(resolver.resolve(horizonToolRequest(e.copy(instant=e.instant.plusSeconds(7200)),observer)))
    }
    @Test fun `photography includes the selected curated star without changing the default shortlist`() {
        val star=CelestialCatalog.objects().first {it.kind==ObjectKind.STAR && it.id !in setOf("aldebaran","pollux","regulus","spica","antares")}
        val repo=PhotographyRepository(engine,ephemeris);val t=Instant.parse("2026-10-24T22:00:00Z")
        val standard=repo.calculate(t,observer)
        assertFalse(standard.objects.any {it.objectData.id==star.id})
        val data=repo.calculate(t,observer,requestedObjects=setOf(star.id))
        assertTrue(data.objects.any {it.objectData.id==star.id})
    }
}
