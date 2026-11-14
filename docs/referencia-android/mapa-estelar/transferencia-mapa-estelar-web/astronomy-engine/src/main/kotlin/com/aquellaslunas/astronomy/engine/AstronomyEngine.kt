package com.aquellaslunas.astronomy.engine

import com.aquellaslunas.astronomy.*
import io.github.cosinekitty.astronomy.*
import java.time.Duration
import java.time.Instant
import java.time.LocalDate
import kotlin.math.*

/** Astronomy Engine 2.1.19 adapter. Only this module knows the vendor's types. */
class AstronomyEngine : Astronomy, SolarEventSearch {
    private val minimum = Instant.parse("1900-01-01T00:00:00Z")
    private val maximum = Instant.parse("2101-01-01T00:00:00Z")

    private fun time(instant: Instant): Time {
        require(instant >= minimum && instant < maximum) { "Supported UTC interval is [1900, 2101)." }
        return Time((instant.epochSecond - 946728000L + instant.nano / 1e9) / 86400.0)
    }

    private fun Time.instant() = Instant.ofEpochMilli(toMillisecondsSince1970())
    private fun ObserverLocation.engine() = Observer(latitudeDegrees, longitudeDegrees, elevationMeters)
    private fun CelestialBody.engine() = if (this == CelestialBody.SUN) Body.Sun else Body.Moon
    private fun Vector.v() = V(x, y, z)
    private fun Equatorial.coordinates() = EquatorialCoordinates(ra, dec)
    private fun Topocentric.coordinates() = HorizontalCoordinates(altitude,
        azimuth.takeIf { abs(cos(radians(altitude))) > 1e-12 })

    private fun solarRange(start: Instant, end: Instant) {
        time(start)
        require(end >= start && end <= maximum)
        require(Duration.between(start, end) <= Duration.ofDays(2)) { "At most two elapsed days per solar search." }
    }

    override fun solarGeometricAltitude(instant: Instant, observer: ObserverLocation): Double =
        position(CelestialBody.SUN, instant, observer, AtmosphericRefraction.NONE).geometricHorizon.altitudeDegrees

    override fun solarUpperTransits(startInclusive: Instant, endExclusive: Instant, observer: ObserverLocation): List<Instant> {
        solarRange(startInclusive, endExclusive)
        if (startInclusive == endExclusive) return emptyList()
        val result = mutableListOf<Instant>()
        var cursor = startInclusive.minusSeconds(1).coerceAtLeast(minimum)
        while (cursor < endExclusive) {
            val found = searchHourAngle(Body.Sun, observer.engine(), 0.0, time(cursor)).time.instant()
            if (found >= endExclusive) break
            check(found >= cursor) { "Solar transit search did not advance." }
            if (found >= startInclusive) result += found
            cursor = found.plusSeconds(1)
        }
        return result.toList()
    }

    override fun solarAltitudeCrossings(startInclusive: Instant, endExclusive: Instant, observer: ObserverLocation,
                                        altitudeDegrees: Double): List<HorizonEvent> {
        solarRange(startInclusive, endExclusive)
        require(altitudeDegrees.isFinite() && altitudeDegrees in -90.0..90.0)
        if (startInclusive == endExclusive) return emptyList()
        return CrossingDirection.entries.flatMap { direction ->
            val events = mutableListOf<HorizonEvent>()
            var cursor = startInclusive.minusSeconds(1).coerceAtLeast(minimum)
            while (cursor < endExclusive) {
                val days = Duration.between(cursor, endExclusive).toNanos() / 86400e9
                val found = searchAltitude(Body.Sun, observer.engine(),
                    if (direction == CrossingDirection.RISING) Direction.Rise else Direction.Set,
                    time(cursor), days, altitudeDegrees)?.instant() ?: break
                if (found >= endExclusive) break
                check(found >= cursor) { "Solar altitude search did not advance." }
                if (found >= startInclusive) events += HorizonEvent(direction, found)
                // Provider root tolerance is 0.1 s; advance beyond the same root.
                cursor = found.plusMillis(200)
            }
            events
        }.sortedBy { it.instant }
    }

    override fun position(body: CelestialBody, instant: Instant, observer: ObserverLocation,
                          refraction: AtmosphericRefraction): BodyPosition {
        val t = time(instant)
        val o = observer.engine()
        val b = body.engine()
        val rotation = rotationEqjEqd(t)
        val geocentric = geoVector(b, t, Aberration.Corrected)
        val geo = rotation.rotate(geocentric).toEquatorial()
        // Keep the Moon's existing path: its cost is negligible in this evaluation.
        val topo = if (body == CelestialBody.SUN) equatorialFromGeocentric(geocentric,o)
            else equator(b, t, o, EquatorEpoch.OfDate, Aberration.Corrected)
        val geometric = horizon(t, o, topo.ra, topo.dec, Refraction.None)
        val observed = if (refraction == AtmosphericRefraction.NONE) geometric
            else horizon(t, o, topo.ra, topo.dec, Refraction.Normal)
        val radiusKm = if (body == CelestialBody.MOON) 1737.4 else 695700.0
        return BodyPosition(body, instant, geo.coordinates(), topo.coordinates(),
            geo.dist * KM_PER_AU, topo.dist * KM_PER_AU, geometric.coordinates(), observed.coordinates(),
            refraction, degrees(2.0 * asin(radiusKm / (topo.dist * KM_PER_AU))))
    }

    override fun lunarPhase(instant: Instant): LunarPhase {
        val t = time(instant)
        val cycle = moonPhase(t)
        val light = illumination(Body.Moon, t)
        return LunarPhase(cycle, angleFromSun(Body.Moon, t), light.phaseAngle, light.phaseFraction,
            PhaseSector.entries[(floor((cycle + 22.5) / 45.0).toInt()) % 8], cycle < 180.0)
    }

    override fun nextPhases(after: Instant, count: Int): List<PhaseEvent> {
        require(count in 1..100)
        var cursor = time(after)
        val events = mutableListOf<PhaseEvent>()
        repeat(count) { index ->
            val candidates = PrincipalPhase.entries.map { phase ->
                var found = checkNotNull(searchMoonPhase(phase.cycleDegrees, cursor, 40.0))
                // Event outputs are millisecond-resolution. Strictly exclude a repeated root.
                if (found.instant() <= cursor.instant().plusMillis(100)) {
                    found = checkNotNull(searchMoonPhase(phase.cycleDegrees, cursor.addDays(1.0 / 86400.0), 40.0))
                }
                PhaseEvent(phase, found.instant())
            }
            val event = candidates.minBy { it.instant }
            time(event.instant) // Never silently return events outside the supported interval.
            events += event
            if (index + 1 < count) cursor = time(event.instant.plusSeconds(1))
        }
        return events.toList()
    }

    override fun phasesBetween(startInclusive: Instant, endExclusive: Instant): List<PhaseEvent> {
        time(startInclusive)
        require(endExclusive > startInclusive && endExclusive <= maximum)
        require(Duration.between(startInclusive, endExclusive) <= Duration.ofDays(366))
        // Fixed UTC-month brackets make the same event reproducible across requested ranges
        // and observer zones. The provider's 0.1 s root tolerance otherwise varies with brackets.
        val result = mutableListOf<PhaseEvent>()
        var month = java.time.YearMonth.from(startInclusive.atZone(java.time.ZoneOffset.UTC))
        while (month.atDay(1).atStartOfDay(java.time.ZoneOffset.UTC).toInstant() < endExclusive) {
            val a = month.atDay(1).atStartOfDay(java.time.ZoneOffset.UTC).toInstant()
            val b = month.plusMonths(1).atDay(1).atStartOfDay(java.time.ZoneOffset.UTC).toInstant()
            for (phase in PrincipalPhase.entries) {
                var cursor = a.minusSeconds(1).coerceAtLeast(minimum)
                while (cursor < b) {
                    val limit = Duration.between(cursor, b).toNanos() / 86400e9
                    val event = searchMoonPhase(phase.cycleDegrees, time(cursor), limit)?.instant() ?: break
                    if (event >= b) break
                    if (event >= a && event >= startInclusive && event < endExclusive) result += PhaseEvent(phase, event)
                    check(event >= cursor)
                    cursor = event.plusSeconds(1)
                }
            }
            month = month.plusMonths(1)
        }
        return result.sortedBy { it.instant }
    }
    override fun dailyEvents(date: LocalDate, observer: ObserverLocation): DailyEvents {
        val start = date.atStartOfDay(observer.zone).toInstant()
        val end = date.plusDays(1).atStartOfDay(observer.zone).toInstant()
        time(start)
        require(end <= maximum)
        val o = observer.engine()
        fun events(body: Body, altitude: Double? = null): List<HorizonEvent> {
            if (start == end) return emptyList() // A civil date skipped by a time-zone transition.
            return CrossingDirection.entries.flatMap { direction ->
                val result = mutableListOf<HorizonEvent>()
                var cursor = start.minusSeconds(1).coerceAtLeast(minimum)
                val d = if (direction == CrossingDirection.RISING) Direction.Rise else Direction.Set
                while (cursor < end) {
                    val limit = Duration.between(cursor, end).toNanos() / 86400e9
                    val found = if (altitude == null) searchRiseSet(body, o, d, time(cursor), limit)
                        else searchAltitude(body, o, d, time(cursor), limit, altitude)
                    val event = found?.instant() ?: break
                    if (event >= end) break
                    if (event >= start) result += HorizonEvent(direction, event)
                    check(event >= cursor) { "Event search did not advance." }
                    cursor = event.plusSeconds(1)
                }
                result
            }.sortedBy { it.instant }
        }
        // searchRiseSet uses the upper limb and 34 arcmin scaled by atmospheric density.
        // metersAboveGround is zero in this adapter, so the provider's horizon dip is zero.
        // Keep this convention here, never in Android presentation code.
        fun above(body: CelestialBody): Boolean? = if (start == end) null else {
            val position = position(body, start, observer, AtmosphericRefraction.NONE)
            // searchRiseSet uses the equatorial lunar radius, unlike the appearance sphere.
            val radius = if (body == CelestialBody.MOON) 1738.1 else 695700.0
            position.geometricHorizon.altitudeDegrees + degrees(asin(radius / position.topocentricDistanceKm)) +
                (34.0 / 60.0) * atmosphere(observer.elevationMeters).density >= 0.0
        }
        return DailyEvents(date, observer, start, end, events(Body.Sun), events(Body.Moon),
            Twilight.entries.associateWith { events(Body.Sun, it.centerAltitudeDegrees) },
            above(CelestialBody.SUN), above(CelestialBody.MOON))
    }

    override fun lunarAppearance(instant: Instant, observer: ObserverLocation): LunarAppearance {
        val t = time(instant)
        val moon = geoMoon(t).v()
        val site = observer.engine().toVector(t, EquatorEpoch.J2000).v()
        val sight = (moon - site).unit()
        val toObserver = -sight
        val toSun = (geoVector(Body.Sun, t, Aberration.Corrected).v() - moon).unit()

        // IAU pole and prime meridian evaluated in TT, entirely in J2000.
        val axis = rotationAxis(Body.Moon, t)
        val pole = axis.north.v().unit()
        val ra = radians(axis.ra * 15.0)
        val node = V(-sin(ra), cos(ra), 0.0)
        val quadrature = pole cross node
        val spin = radians(axis.spin % 360.0)
        val prime = node * cos(spin) + quadrature * sin(spin)
        val east = pole cross prime
        fun body(v: V) = V(v dot prime, v dot east, v dot pole)

        // Celestial north of date and the observer's geodetic zenith in J2000.
        val north = rotationEqdEqj(t).rotate(Vector(0.0, 0.0, 1.0, t)).v()
        val zenith = rotationHorEqj(t, observer.engine()).rotate(Vector(0.0, 0.0, 1.0, t)).v()
        val upProjection = zenith.projectedNormalTo(sight)
        val screenUp = upProjection.takeIf { it.length() > 1e-12 }?.unit()
        val screenRight = screenUp?.let { sight cross it }?.unit()
        val celestialProjection = north.projectedNormalTo(sight)
        val celestialUp = celestialProjection.takeIf { it.length() > 1e-12 }?.unit()
        val celestialEast = celestialUp?.let { it cross sight }?.unit()
        val incidence = angle(toObserver, toSun)
        val distanceKm = (moon - site).length() * KM_PER_AU
        return LunarAppearance(instant, body(-moon).surface(), body(toObserver).surface(), body(toSun).surface(),
            distanceKm, degrees(2.0 * asin(1737.4 / distanceKm)), incidence,
            (1.0 + cos(radians(incidence))) / 2.0,
            positionAngle(pole, celestialUp, celestialEast, sight),
            positionAngle(toSun, celestialUp, celestialEast, sight),
            positionAngle(north, screenUp, screenRight, sight),
            positionAngle(pole, screenUp, screenRight, sight),
            positionAngle(toSun, screenUp, screenRight, sight),
            screenUp?.let { body(it).publicUnit() }, screenRight?.let { body(it).publicUnit() })
    }
}

