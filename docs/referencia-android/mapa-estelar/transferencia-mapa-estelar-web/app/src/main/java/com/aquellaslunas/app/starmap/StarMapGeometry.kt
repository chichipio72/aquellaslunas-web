package com.aquellaslunas.app.starmap

import java.time.*
import kotlin.math.*

data class SkyDiskPoint(val x: Double, val y: Double)

/** Camera in original disk-radius units. No rotation or stellar-size scaling.
 * Forward/inverse and focal zoom are shared by rendering and hit testing.
 */
data class SkyMapViewport(val zoom: Double = 1.0, val panX: Double = 0.0, val panY: Double = 0.0) {
    fun forward(point: SkyDiskPoint) = SkyDiskPoint(point.x*zoom+panX,point.y*zoom+panY)
    fun inverse(point: SkyDiskPoint) = SkyDiskPoint((point.x-panX)/zoom,(point.y-panY)/zoom)
    fun transform(focus: SkyDiskPoint, pan: SkyDiskPoint, factor: Double): SkyMapViewport {
        require(factor.isFinite() && factor>0)
        val next=(zoom*factor).coerceIn(1.0,12.0)
        if(next==1.0)return SkyMapViewport()
        val ratio=next/zoom
        val x=focus.x-(focus.x-panX)*ratio+pan.x
        val y=focus.y-(focus.y-panY)*ratio+pan.y
        // Keep the viewport centre on or inside the original sky disk; the
        // horizon may still be wholly outside the viewport at high zoom.
        val length=hypot(x,y)
        val scale=if(length>next)next/length else 1.0
        return SkyMapViewport(next,x*scale,y*scale)
    }
}

/** Zenith-centred azimuthal equidistant projection. Screen y grows downwards;
 * looking UP: N=(0,-1), E=(-1,0), S=(0,1), W=(1,0). Geometric horizon only.
 */
object SkyDiskProjection {
    fun project(altitude: Double, azimuth: Double): SkyDiskPoint? {
        require(altitude.isFinite() && altitude in -90.0..90.0 && azimuth.isFinite())
        if (altitude < 0.0) return null
        val radius = (90.0 - altitude) / 90.0
        val angle = Math.toRadians(azimuth)
        return SkyDiskPoint(-radius * sin(angle), -radius * cos(angle))
    }
}

/** Moderate display encoding, not physical stellar radii or linear screen flux. */
object StarMapAppearance {
    fun radiusDp(magnitude: Double): Float = (0.62 + 1.14 * ((6.5-magnitude)/8.0).coerceIn(0.0,1.0).pow(1.45)).toFloat()
    fun alpha(magnitude: Double): Float = (0.46 + 0.54 * ((6.5-magnitude)/8.0).coerceIn(0.0,1.0).pow(0.65)).toFloat()
    /** Fades to zero at magnitude 1.5; never adds a white core or scales with zoom. */
    fun haloAlpha(magnitude: Double): Float = (0.12 * ((1.5-magnitude)/3.0).coerceIn(0.0,1.0)).toFloat()

    /** Desaturated interpolation of the existing ChichipiosBlog B-V display anchors.
     * A display convention, not a photometric BP-RP conversion. NULL stays neutral.
     */
    fun rgb(bv: Double?): Int {
        if (bv == null) return 0xE8EBEF
        require(bv.isFinite())
        val values = doubleArrayOf(-0.4, 0.0, 0.4, 0.65, 1.0, 1.5, 2.0)
        val colors = intArrayOf(0x8EB1FF, 0xD2E4FF, 0xFFFAEE, 0xFFEB9E, 0xFFB867, 0xFF7443, 0xE14430)
        val v = bv.coerceIn(values.first(), values.last())
        val i = (1 until values.size).first { v <= values[it] }
        val f = (v-values[i-1])/(values[i]-values[i-1])
        fun channel(shift: Int): Int {
            val left = (colors[i-1] shr shift) and 255
            val right = (colors[i] shr shift) and 255
            return (235 * 0.60 + (left+(right-left)*f) * 0.40).roundToInt().coerceIn(0,255)
        }
        return (channel(16) shl 16) or (channel(8) shl 8) or channel(0)
    }
}

object StarMapTime {
    val min: LocalDate = LocalDate.of(1900,1,2)
    val max: LocalDate = LocalDate.of(2100,12,30)
    fun dayInstant(day: com.aquellaslunas.app.sky.CivilDay, fraction: Double): Instant {
        require(!day.skipped && fraction.isFinite())
        val seconds=(fraction.coerceIn(0.0,1.0)*day.seconds).toLong().coerceAtMost(day.seconds-1)
        return day.start.plusSeconds(seconds)
    }
    fun dayFraction(day: com.aquellaslunas.app.sky.CivilDay, instant: Instant): Double =
        (Duration.between(day.start,instant).toMillis()/1000.0/day.seconds).coerceIn(0.0,1.0)
    fun resolve(local: LocalDateTime, zone: ZoneId): Instant {
        require(local.toLocalDate() in min..max) { "Usá una fecha entre 1900 y 2100." }
        val offsets = zone.rules.getValidOffsets(local)
        require(offsets.size == 1) { "La hora es inexistente o ambigua por cambio horario. Elegí otra." }
        return local.toInstant(offsets.single())
    }
}
