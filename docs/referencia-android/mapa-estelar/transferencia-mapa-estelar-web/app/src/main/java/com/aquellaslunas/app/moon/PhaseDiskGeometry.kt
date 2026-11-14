package com.aquellaslunas.app.moon

import kotlin.math.sqrt

/** Lit hemisphere projected on a unit disk. This is drawing geometry, not an ephemeris. */
object PhaseDiskGeometry {
    fun limbX(y: Double) = sqrt((1.0 - y*y).coerceAtLeast(0.0))
    fun terminatorX(y: Double, fraction: Double) = -(2.0*fraction - 1.0)*limbX(y)
}
data class MoonDiskData(val illuminatedFraction: Double, val brightLimbScreenAngleDegrees: Double?) {
    init { require(illuminatedFraction.isFinite() && illuminatedFraction in 0.0..1.0) }
    val canOrient get() = brightLimbScreenAngleDegrees != null || illuminatedFraction == 0.0 || illuminatedFraction == 1.0
}
