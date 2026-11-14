package com.aquellaslunas.astronomy.engine

import com.aquellaslunas.astronomy.SurfaceDirection
import com.aquellaslunas.astronomy.UnitVector
import kotlin.math.*

internal fun radians(degrees: Double) = degrees * PI / 180.0
internal fun degrees(radians: Double) = radians * 180.0 / PI
internal fun unsigned(degrees: Double) = ((degrees % 360.0) + 360.0) % 360.0
internal fun signed(degrees: Double) = unsigned(degrees + 180.0) - 180.0

internal data class V(val x: Double, val y: Double, val z: Double) {
    operator fun plus(b: V) = V(x + b.x, y + b.y, z + b.z)
    operator fun minus(b: V) = V(x - b.x, y - b.y, z - b.z)
    operator fun times(k: Double) = V(x * k, y * k, z * k)
    operator fun unaryMinus() = this * -1.0
    infix fun dot(b: V) = x * b.x + y * b.y + z * b.z
    infix fun cross(b: V) = V(y*b.z-z*b.y, z*b.x-x*b.z, x*b.y-y*b.x)
    fun length() = sqrt(this dot this)
    fun unit() = this * (1.0 / length())
    fun projectedNormalTo(n: V) = this - n * (this dot n)
    fun publicUnit() = unit().let { UnitVector(it.x, it.y, it.z) }
    fun surface() = unit().let {
        SurfaceDirection(signed(degrees(atan2(it.y, it.x))), degrees(asin(it.z.coerceIn(-1.0, 1.0))), it.publicUnit())
    }
}

internal fun angle(a: V, b: V) = degrees(atan2((a cross b).length(), a dot b))
internal fun positionAngle(target: V, up: V?, right: V?, sight: V): Double? {
    if (up == null || right == null || target.projectedNormalTo(sight).length() < 1e-12) return null
    return signed(degrees(atan2(target dot right, target dot up)))
}
