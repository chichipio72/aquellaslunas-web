package com.aquellaslunas.astronomy.engine

import com.aquellaslunas.astronomy.HorizontalCoordinates
import com.aquellaslunas.astronomy.ObserverLocation
import io.github.cosinekitty.astronomy.Observer
import io.github.cosinekitty.astronomy.Refraction
import io.github.cosinekitty.astronomy.Time
import io.github.cosinekitty.astronomy.horizon
import java.time.Instant

/** Rotation only, for the deliberately unpropagated trial star map. Supplied RA/Dec
 * are used literally against the provider's sidereal sky frame. No EQJ->EQD,
 * precession, proper motion, parallax, aberration or atmospheric refraction.
 * Mixed source epochs therefore limit accuracy; this is NOT ObjectEphemeris.
 * One instance per instant/site, shared across the whole catalog; no star slots.
 */
class FixedEquatorialSkyFrame(instant: Instant, location: ObserverLocation) {
    private val time = Time((instant.epochSecond - 946728000L + instant.nano / 1e9) / 86400.0)
    private val observer = Observer(location.latitudeDegrees, location.longitudeDegrees, location.elevationMeters)

    fun horizontal(raDegrees: Double, decDegrees: Double): HorizontalCoordinates {
        require(raDegrees.isFinite() && raDegrees in 0.0..<360.0 && decDegrees in -90.0..90.0)
        val position = horizon(time, observer, raDegrees / 15.0, decDegrees, Refraction.None)
        return HorizontalCoordinates(position.altitude, position.azimuth)
    }
}
