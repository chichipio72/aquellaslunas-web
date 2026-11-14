package com.aquellaslunas.astronomy

import java.time.Instant
import kotlin.math.*

enum class Planet { MERCURY, VENUS, MARS, JUPITER, SATURN, URANUS, NEPTUNE }
enum class ObjectKind { PLANET, STAR, EXTENDED_CENTER }
sealed interface CelestialTarget {
    val id: String
    data class Planetary(val planet: Planet): CelestialTarget { override val id = planet.name.lowercase() }
    data class Catalog(override val id: String): CelestialTarget
}

/** ICRS axes, Julian epoch, pmRA*cos(dec) and pmDec in mas/Julian year.
 * Positive parallax in mas; absent radial velocity is NOT a measured zero. */
data class CatalogObject(val id: String, val name: String, val kind: ObjectKind,
    val raDegrees: Double, val decDegrees: Double, val epochJulianYear: Double,
    val pmRaCosDecMasYear: Double = 0.0, val pmDecMasYear: Double = 0.0,
    val parallaxMas: Double? = null, val magnitudeV: Double? = null, val catalogId: String,
    val source: String, val radialVelocityKmSecond: Double? = null,
    val declaredConstellationAbbreviation: String? = null, val declaredConstellationName: String? = null,
    val referenceEpochAssumed: Boolean = false,
    /** Bibliographic origin, distinct from the service exposing transformed coordinates. */
    val coordinateBibliographicCode: String? = null,
    /** Null means not verified; public access does not imply a specific licence. */
    val reuseLicense: String? = null) {
    init {
        require(id.isNotBlank() && name.isNotBlank() && catalogId.isNotBlank() && source.isNotBlank())
        require(kind != ObjectKind.PLANET && raDegrees.isFinite() && raDegrees in 0.0..<360.0)
        require(decDegrees.isFinite() && decDegrees in -90.0..90.0 && epochJulianYear.isFinite())
        require(pmRaCosDecMasYear.isFinite() && pmDecMasYear.isFinite())
        require(parallaxMas == null || parallaxMas.isFinite() && parallaxMas > 0)
        require(magnitudeV == null || magnitudeV.isFinite())
        require(radialVelocityKmSecond == null || radialVelocityKmSecond.isFinite())
    }
}

/** Apparent light-time/aberration corrected true equator/equinox of date; airless
 * topocentric horizon (north=0, east=90). Catalog centers are approximate directions.
 * Unknown distances/diameters stay null. Planet diameters are equatorial spherical
 * 2 asin(R/d), exclude rings, flattening and atmospheric deformation. */
data class ObjectPosition(val target: CelestialTarget, val name: String, val kind: ObjectKind,
    val instant: Instant, val geocentric: EquatorialCoordinates, val topocentric: EquatorialCoordinates,
    val geometricHorizon: HorizontalCoordinates, val geocentricDistanceKm: Double?,
    val topocentricDistanceKm: Double?, val geocentricAngularDiameterDegrees: Double?,
    val topocentricAngularDiameterDegrees: Double?, val limitations: Set<String> = emptySet())

data class ObjectConstellation(val abbreviation: String, val latinName: String)
interface ObjectEphemeris {
    /** A fresh, bounded context for one sequential calculation. Default providers need no context.
     * Never retain this scope across locations, dataset revisions or concurrent evaluations. */
    fun forEvaluation(): ObjectEphemeris = this
    fun position(target: CelestialTarget, instant: Instant, observer: ObserverLocation): ObjectPosition
    /** Input true equator/equinox of date; internally inverse-rotated to J2000 for IAU boundaries. */
    fun constellation(coordinatesOfDate: EquatorialCoordinates, instant: Instant): ObjectConstellation
}

/** Stable 3D separation; RA is hours, declination degrees; no ecliptic approximation. */
fun spatialSeparationDegrees(a: EquatorialCoordinates, b: EquatorialCoordinates): Double {
    fun vector(p: EquatorialCoordinates): DoubleArray {
        val r = Math.toRadians(p.rightAscensionHours*15); val d = Math.toRadians(p.declinationDegrees)
        return doubleArrayOf(cos(d)*cos(r),cos(d)*sin(r),sin(d))
    }
    val u=vector(a); val v=vector(b)
    val x=u[1]*v[2]-u[2]*v[1]; val y=u[2]*v[0]-u[0]*v[2]; val z=u[0]*v[1]-u[1]*v[0]
    return Math.toDegrees(atan2(sqrt(x*x+y*y+z*z),u.indices.sumOf { u[it]*v[it] }))
}
