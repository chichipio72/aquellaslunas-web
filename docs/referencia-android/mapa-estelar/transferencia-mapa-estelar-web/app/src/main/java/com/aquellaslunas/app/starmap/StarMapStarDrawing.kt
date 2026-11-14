package com.aquellaslunas.app.starmap

import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.drawscope.DrawScope
import androidx.compose.ui.unit.dp

/** One screen-space stellar profile for both projections, independent of camera zoom. */
internal fun DrawScope.drawMapStar(star: MapStar, at: Offset, attenuation: Float = 1f) {
    if (attenuation <= 0f) return
    val color = Color(0xFF000000L or star.rgb.toLong())
    val radius = star.radiusDp.dp.toPx()
    val halo = StarMapAppearance.haloAlpha(star.magnitude) * attenuation
    if (halo > 0f) {
        val haloRadius = radius * 2.4f
        drawCircle(Brush.radialGradient(
            0f to color.copy(alpha = halo),
            0.45f to color.copy(alpha = halo * 0.45f),
            1f to color.copy(alpha = 0f),
            center = at, radius = haloRadius,
        ), haloRadius, at)
    }
    drawCircle(color.copy(alpha = star.alpha * attenuation), radius, at)
}
