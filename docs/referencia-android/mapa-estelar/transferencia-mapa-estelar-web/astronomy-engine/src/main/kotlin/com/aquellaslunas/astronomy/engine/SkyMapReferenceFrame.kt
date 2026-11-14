package com.aquellaslunas.astronomy.engine

import com.aquellaslunas.astronomy.CelestialBody
import com.aquellaslunas.astronomy.EquatorialCoordinates
import com.aquellaslunas.astronomy.Planet
import io.github.cosinekitty.astronomy.*
import java.time.Instant

/** Adapter only: true ecliptic/equator of date and the provider's approximate
 * geocentric visual magnitudes. Does not change ObjectEphemeris or star epochs.
 */
class SkyMapReferenceFrame(instant: Instant) {
    private val time=Time((instant.epochSecond-946728000L+instant.nano/1e9)/86400.0)
    private val ecliptic=rotationEctEqd(time)
    fun eclipticEquatorial(longitudeDegrees: Double): EquatorialCoordinates {
        val eq=ecliptic.rotate(Spherical(0.0,longitudeDegrees,1.0).toVector(time)).toEquatorial()
        return EquatorialCoordinates(eq.ra,eq.dec)
    }
    fun magnitude(body: CelestialBody): Double = illumination(if(body==CelestialBody.SUN)Body.Sun else Body.Moon,time).mag
    fun magnitude(planet: Planet): Double = illumination(when(planet) {
        Planet.MERCURY->Body.Mercury;Planet.VENUS->Body.Venus;Planet.MARS->Body.Mars
        Planet.JUPITER->Body.Jupiter;Planet.SATURN->Body.Saturn;Planet.URANUS->Body.Uranus;Planet.NEPTUNE->Body.Neptune
    },time).mag
}
