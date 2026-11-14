package com.aquellaslunas.astronomy

import java.time.Instant
import java.time.LocalDate
import java.time.ZoneId
import kotlin.math.asin

/** Conventional geocentric reference distance, not a time-averaged observed diameter. */
const val LUNAR_REFERENCE_DISTANCE_KM = 384400.0

private fun sphericalDiameterDegrees(radiusKm: Double, distanceKm: Double): Double =
    Math.toDegrees(2.0 * asin(radiusKm / distanceKm))

/** WGS84 geodetic latitude, east-positive longitude, elevation above sea level.
 * Zone is explicit: resolving coordinates to a time zone belongs to the caller.
 */
data class ObserverLocation(
    val latitudeDegrees: Double,
    val longitudeDegrees: Double,
    val elevationMeters: Double = 0.0,
    val zone: ZoneId = ZoneId.of("UTC"),
) {
    init {
        require(latitudeDegrees.isFinite() && latitudeDegrees in -90.0..90.0)
        require(longitudeDegrees.isFinite() && longitudeDegrees in -180.0..180.0)
        require(elevationMeters.isFinite() && elevationMeters in -500.0..10000.0)
    }
}

enum class CelestialBody { SUN, MOON }
enum class AtmosphericRefraction { NONE, STANDARD }
enum class CrossingDirection { RISING, SETTING }
enum class Twilight(val centerAltitudeDegrees: Double) { CIVIL(-6.0), NAUTICAL(-12.0), ASTRONOMICAL(-18.0) }
enum class PrincipalPhase(val cycleDegrees: Double) { NEW(0.0), FIRST_QUARTER(90.0), FULL(180.0), LAST_QUARTER(270.0) }
enum class PhaseSector { NEW, WAXING_CRESCENT, FIRST_QUARTER, WAXING_GIBBOUS, FULL, WANING_GIBBOUS, LAST_QUARTER, WANING_CRESCENT }

/** True equator/equinox of date. RA in hours [0,24), declination in degrees. */
data class EquatorialCoordinates(val rightAscensionHours: Double, val declinationDegrees: Double)

/** Azimuth clockwise from north toward east [0,360); null at the zenith/nadir. */
data class HorizontalCoordinates(val altitudeDegrees: Double, val azimuthDegrees: Double?)

data class BodyPosition(
    val body: CelestialBody,
    val instant: Instant,
    val geocentric: EquatorialCoordinates,
    val topocentric: EquatorialCoordinates,
    val geocentricDistanceKm: Double,
    val topocentricDistanceKm: Double,
    val geometricHorizon: HorizontalCoordinates,
    val observedHorizon: HorizontalCoordinates,
    val refraction: AtmosphericRefraction,
    /** Airless topocentric full-disk diameter; retained for existing consumers. */
    val angularDiameterDegrees: Double,
) {
    /** Explicit alias of the existing topocentric diameter. */
    val topocentricAngularDiameterDegrees: Double get() = angularDiameterDegrees

    /** Full spherical disk at Earth's center: 2 asin(R / geocentricDistanceKm).
     * R = 1737.4 km for the Moon, 695700 km for the Sun; no atmospheric deformation.
     */
    val geocentricAngularDiameterDegrees: Double
        get() = sphericalDiameterDegrees(if (body == CelestialBody.MOON) 1737.4 else 695700.0,
            geocentricDistanceKm)

    /** Moon only (null for Sun): 100 * asin(1737.4 / d) / asin(1737.4 / 384400).
     * d is explicitly geocentricDistanceKm. 100 means the reference diameter;
     * 110 means 10% larger in angular DIAMETER, not area or a +110% change.
     * This is an exact spherical angular ratio, not the inverse-distance approximation.
     */
    val lunarApparentSizePercentOfReference: Double?
        get() = if (body == CelestialBody.MOON)
            100.0 * geocentricAngularDiameterDegrees /
                sphericalDiameterDegrees(1737.4, LUNAR_REFERENCE_DISTANCE_KM)
        else null
}

data class LunarPhase(
    /** Geocentric ecliptic longitude Moon minus Sun, [0,360). */
    val cycleDegrees: Double,
    /** True 3D angular separation at Earth's center, [0,180]. */
    val elongationDegrees: Double,
    /** Sun-Moon-Earth angle, 0 at full, 180 at new. */
    val incidenceDegrees: Double,
    val illuminatedFraction: Double,
    /** Eight 45-degree presentation sectors, not exact phase events. */
    val sector: PhaseSector,
    val waxing: Boolean,
)

data class PhaseEvent(val phase: PrincipalPhase, val instant: Instant)
data class HorizonEvent(val direction: CrossingDirection, val instant: Instant)

/** An empty list means no crossing in this civil day, not a failed calculation.
 * Lists preserve all events, including unusual long/short civil days.
 */
data class DailyEvents(
    val date: LocalDate,
    val observer: ObserverLocation,
    val startInclusive: Instant,
    val endExclusive: Instant,
    val sun: List<HorizonEvent>,
    val moon: List<HorizonEvent>,
    val twilight: Map<Twilight, List<HorizonEvent>>,
    /** Upper solar limb visible at start, with the same standard refraction as rise/set.
     * Null for a skipped civil date or providers that do not supply this state. */
    val sunAboveHorizonAtStart: Boolean? = null,
    /** Upper lunar limb, with the rise/set radius and standard refraction. */
    val moonAboveHorizonAtStart: Boolean? = null,
)

/** Right-handed lunar body frame: x=lon 0/lat 0, y=lon +90/lat 0, z=north.
 * All unit vectors below use these axes. Longitudes are east-positive [-180,180).
 */
data class UnitVector(val x: Double, val y: Double, val z: Double)
data class SurfaceDirection(val longitudeDegrees: Double, val latitudeDegrees: Double, val vector: UnitVector)

/** Airless spherical disk geometry. Angles are null when their reference direction
 * is singular (zenith/nadir, celestial pole, or exactly aligned illumination).
 * Screen angles: clockwise from local zenith toward increasing azimuth.
 */
data class LunarAppearance(
    val instant: Instant,
    val subEarth: SurfaceDirection,
    val subObserver: SurfaceDirection,
    val subSolar: SurfaceDirection,
    /** Observer-to-Moon topocentric distance, not the geocentric distance. */
    val distanceKm: Double,
    /** Airless topocentric full-disk diameter. Geocentric size is exposed by position(MOON). */
    val angularDiameterDegrees: Double,
    val incidenceDegrees: Double,
    val illuminatedFraction: Double,
    /** Position angles east from celestial north, in the true equator of date. */
    val northPolePositionAngleDegrees: Double?,
    val brightLimbPositionAngleDegrees: Double?,
    val celestialNorthScreenAngleDegrees: Double?,
    val lunarNorthScreenAngleDegrees: Double?,
    val brightLimbScreenAngleDegrees: Double?,
    /** Body-frame screen up/right for a future renderer; null at zenith/nadir. */
    val screenUp: UnitVector?,
    val screenRight: UnitVector?,
) {
    val topocentricDistanceKm: Double get() = distanceKm
    val topocentricAngularDiameterDegrees: Double get() = angularDiameterDegrees
}

/** Stateless offline calculations. No clock, Android, network, storage or UI dependency.
 * Supported input interval: 1900-01-01 <= UTC < 2101-01-01.
 * UTC approximates UT1; TT uses the provider's documented Delta-T model.
 */
interface Astronomy {
    fun position(body: CelestialBody, instant: Instant, observer: ObserverLocation,
                 refraction: AtmosphericRefraction = AtmosphericRefraction.NONE): BodyPosition
    fun lunarPhase(instant: Instant): LunarPhase
    /** After the supplied instant, chronologically ordered; count 1..100.
     * Roots within 0.1 second of the boundary are treated as the same event.
     */
    fun nextPhases(after: Instant, count: Int = 4): List<PhaseEvent>
    /** Principal phases in [startInclusive, endExclusive), sorted. At most 366 elapsed days.
     * Unlike nextPhases, an empty result is valid and no event outside the interval is returned. */
    fun phasesBetween(startInclusive: Instant, endExclusive: Instant): List<PhaseEvent>
    fun dailyEvents(date: LocalDate, observer: ObserverLocation): DailyEvents
    fun lunarAppearance(instant: Instant, observer: ObserverLocation): LunarAppearance
}
