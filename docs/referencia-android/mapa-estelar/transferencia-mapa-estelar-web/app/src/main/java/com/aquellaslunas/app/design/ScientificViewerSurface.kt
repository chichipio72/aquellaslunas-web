package com.aquellaslunas.app.design

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.Alignment
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Shape
import androidx.compose.ui.unit.dp

/** Semantic colors for scientific drawings, never tinted/replaced by the general theme. */
object ScientificPalette {
    val background=LunasPalette.Night
    val foreground=LunasPalette.MoonLight
    val secondary=Color(0xFFA3B0C3)
    val outline=Color(0xFF253348)
    val sun=Color(0xFFFFD778)
    val lunarNight=Color(0xFF131B2B)
    val moon=Color(0xFFE1E3E7)
    val penumbra=Color(0xFF27364E)
    val umbra=Color(0xFF502F3D)
    val penumbraOutline=Color(0xFF7D8CA3)
    val umbraOutline=Color(0xFFCC978E)
    val penumbralMoon=Color(0xFFAAB5C8)
    val umbralMoon=Color(0xFF7F4B50)
}

/** Stable dark container for canvases, original image resources and their own controls.
 * A general card/header must remain outside. No theme key, image filter or renderer recreation.
 */
@Composable fun ScientificViewerSurface(modifier:Modifier=Modifier,
    shape:Shape=RoundedCornerShape(LunasSpace.nightCardRadius),outlined:Boolean=true,
    padding:PaddingValues=PaddingValues(0.dp),contentAlignment:Alignment=Alignment.TopStart,
    content:@Composable BoxScope.()->Unit) {
    ScientificViewerTheme {
        Surface(modifier,shape=shape,color=ScientificPalette.background,contentColor=ScientificPalette.foreground,
            border=if(outlined)BorderStroke(1.dp,ScientificPalette.outline) else null,tonalElevation=0.dp) {
            Box(Modifier.padding(padding),contentAlignment=contentAlignment,content=content)
        }
    }
}
