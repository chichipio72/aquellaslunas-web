package com.aquellaslunas.app.design

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.size
import androidx.compose.material3.LocalContentColor
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.scale

enum class Symbol { HOME, CALENDAR, EXPLORE, SETTINGS, INFO, WIND_ROSE, CAMERA, BELL, BACK, SUN, MOON, LOCATION, PALETTE, EYE, BOOK, OPEN_BOOK, SATELLITE, REFRESH }

@Composable fun NavigationSymbol(symbol: Symbol) {
    val color = LocalContentColor.current
    Canvas(Modifier.size(LunasSpace.iconSize)) {
        scale(size.width/24f, size.height/24f, Offset.Zero) {
            fun line(x: Float, y: Float, x2: Float, y2: Float) = drawLine(color, Offset(x,y), Offset(x2,y2), 1.7f)
            when (symbol) {
                Symbol.BACK -> {line(20f,12f,4f,12f);line(4f,12f,11f,5f);line(4f,12f,11f,19f)}
                Symbol.HOME -> {
                    val path = Path().apply { moveTo(3f,11f); lineTo(12f,3f); lineTo(21f,11f); moveTo(5f,10f); lineTo(5f,21f); lineTo(10f,21f); lineTo(10f,15f); lineTo(14f,15f); lineTo(14f,21f); lineTo(19f,21f); lineTo(19f,10f) }
                    drawPath(path,color,style=Stroke(1.7f))
                }
                Symbol.CALENDAR -> {
                    drawRect(color,Offset(4f,5f),Size(16f,16f),style=Stroke(1.7f))
                    line(4f,10f,20f,10f); line(8f,2f,8f,7f); line(16f,2f,16f,7f)
                    drawCircle(color,1.2f,Offset(9f,15f)); drawCircle(color,1.2f,Offset(15f,15f))
                }
                Symbol.EXPLORE -> {
                    drawCircle(color,9f,Offset(12f,12f),style=Stroke(1.7f))
                    val path=Path().apply { moveTo(16f,7f);lineTo(14f,14f);lineTo(7f,17f);lineTo(10f,10f);close() }
                    drawPath(path,color,style=Stroke(1.7f))
                }
                Symbol.SETTINGS -> {
                    line(5f,3f,5f,21f);line(12f,3f,12f,21f);line(19f,3f,19f,21f)
                    drawCircle(color,2.6f,Offset(5f,8f));drawCircle(color,2.6f,Offset(12f,16f));drawCircle(color,2.6f,Offset(19f,10f))
                }
                Symbol.WIND_ROSE -> {
                    val path=Path().apply {moveTo(12f,2f);lineTo(14f,10f);lineTo(22f,12f);lineTo(14f,14f);lineTo(12f,22f);lineTo(10f,14f);lineTo(2f,12f);lineTo(10f,10f);close()}
                    drawPath(path,color,style=Stroke(1.7f))
                    line(12f,7f,12f,17f);line(7f,12f,17f,12f)
                }
                Symbol.CAMERA -> {
                    val path=Path().apply {moveTo(3f,7f);lineTo(7f,7f);lineTo(9f,4f);lineTo(15f,4f);lineTo(17f,7f);lineTo(21f,7f);lineTo(21f,20f);lineTo(3f,20f);close()}
                    drawPath(path,color,style=Stroke(1.7f));drawCircle(color,4f,Offset(12f,13f),style=Stroke(1.7f))
                }
                Symbol.BELL -> {
                    val path=Path().apply {moveTo(4f,18f);lineTo(6f,15f);lineTo(6f,10f);cubicTo(6f,2f,18f,2f,18f,10f);lineTo(18f,15f);lineTo(20f,18f);close()}
                    drawPath(path,color,style=Stroke(1.7f));line(12f,2f,12f,4f)
                    drawArc(color,0f,180f,false,Offset(10f,19f),Size(4f,4f),style=Stroke(1.7f))
                }
                Symbol.SUN -> {
                    drawCircle(color,4f,Offset(12f,12f),style=Stroke(1.7f))
                    for(i in 0..7){val a=i*Math.PI/4;line(12f+7f*kotlin.math.cos(a).toFloat(),12f+7f*kotlin.math.sin(a).toFloat(),12f+10f*kotlin.math.cos(a).toFloat(),12f+10f*kotlin.math.sin(a).toFloat())}
                }
                Symbol.MOON -> {
                    val path=Path().apply {moveTo(16f,3f);cubicTo(1f,-1f,0f,22f,16f,21f);cubicTo(5f,18f,5f,6f,16f,3f);close()}
                    drawPath(path,color,style=Stroke(1.7f))
                }
                Symbol.LOCATION -> {
                    val path=Path().apply {moveTo(12f,22f);cubicTo(-7f,5f,11f,-5f,18f,5f);cubicTo(23f,12f,15f,19f,12f,22f);close()}
                    drawPath(path,color,style=Stroke(1.7f));drawCircle(color,2.5f,Offset(12f,8f),style=Stroke(1.7f))
                }
                Symbol.PALETTE -> {drawCircle(color,9f,Offset(12f,12f),style=Stroke(1.7f));drawCircle(color,1f,Offset(8f,8f));drawCircle(color,1f,Offset(14f,6f));drawCircle(color,1f,Offset(18f,11f));line(8f,17f,14f,17f)}
                Symbol.EYE -> {
                    val path=Path().apply {moveTo(2f,12f);cubicTo(8f,2f,16f,2f,22f,12f);cubicTo(16f,22f,8f,22f,2f,12f);close()}
                    drawPath(path,color,style=Stroke(1.7f));drawCircle(color,3f,Offset(12f,12f),style=Stroke(1.7f))
                }
                Symbol.BOOK -> {drawRect(color,Offset(4f,3f),Size(16f,18f),style=Stroke(1.7f));line(8f,3f,8f,21f);line(11f,8f,17f,8f);line(11f,12f,17f,12f)}
                Symbol.OPEN_BOOK -> {
                    val path=Path().apply {
                        moveTo(12f,5f);cubicTo(9f,3f,5f,3f,2f,4f);lineTo(2f,19f)
                        cubicTo(5f,18f,9f,18f,12f,20f);cubicTo(15f,18f,19f,18f,22f,19f)
                        lineTo(22f,4f);cubicTo(19f,3f,15f,3f,12f,5f);close()
                    }
                    drawPath(path,color,style=Stroke(1.7f));line(12f,5f,12f,20f)
                }
                Symbol.SATELLITE -> {drawRect(color,Offset(9f,9f),Size(6f,6f),style=Stroke(1.7f));drawRect(color,Offset(2f,8f),Size(5f,8f),style=Stroke(1.7f));drawRect(color,Offset(17f,8f),Size(5f,8f),style=Stroke(1.7f));line(12f,3f,12f,9f);line(12f,15f,12f,21f)}
                Symbol.REFRESH -> {
                    drawArc(color,35f,285f,false,Offset(4f,4f),Size(16f,16f),style=Stroke(1.7f))
                    line(20f,3f,20f,9f);line(14f,9f,20f,9f)
                }
                Symbol.INFO -> {
                    drawCircle(color,9f,Offset(12f,12f),style=Stroke(1.7f))
                    drawCircle(color,1.1f,Offset(12f,7f));line(12f,11f,12f,17f)
                }
            }
        }
    }
}
