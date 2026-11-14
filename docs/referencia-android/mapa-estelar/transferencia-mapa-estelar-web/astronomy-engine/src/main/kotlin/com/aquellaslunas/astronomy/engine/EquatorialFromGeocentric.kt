package com.aquellaslunas.astronomy.engine

import io.github.cosinekitty.astronomy.*

/** Same J2000 -> topocentric -> equator-of-date geometry as equator, using its already
 * light-time/aberration-corrected geoVector. The observer vector retains parallax,
 * Earth rotation, precession and nutation. Public vendor APIs keep its source untouched.
 * The combined rotation can differ from sequential rotations by floating-point roundoff. */
internal fun equatorialFromGeocentric(geocentric:Vector,observer:Observer):Equatorial {
    val time=geocentric.t
    val topocentricJ2000=geocentric-observer.toVector(time,EquatorEpoch.J2000)
    return rotationEqjEqd(time).rotate(topocentricJ2000).toEquatorial()
}
