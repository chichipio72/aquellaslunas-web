package com.aquellaslunas.app.design

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/** Web reference: styles.css tokens, home-v2.css cards. No downloaded fonts. */
object LunasPalette {
    val Night = Color(0xFF060C16)
    val NightSurface = Color(0xFF0D1726)
    val MoonGold = Color(0xFFD0B98C)
    val MoonLight = Color(0xFFF2F4F8)
    val MoonShadow = Color(0xFF252C3B)
    val MoonOutline = Color(0xFF727B8F)
}

object LunasSpace {
    val tiny = 4.dp
    val small = 8.dp
    val medium = 16.dp
    val large = 24.dp
    val extraLarge = 32.dp
    val cardRadius = 20.dp
    val nightCardRadius = 16.dp
    val cardPadding = 20.dp
    val maxContent = 1040.dp
    val wideBreakpoint = 720.dp
    val moonSize = 228.dp
    val iconSize = 24.dp
}

private val Dark = darkColorScheme(
    primary = LunasPalette.MoonGold, onPrimary = Color(0xFF30270F),
    primaryContainer = Color(0xFF30291D), onPrimaryContainer = Color(0xFFE0CDA7),
    secondary = Color(0xFFA5BBD8), onSecondary = Color(0xFF102343),
    secondaryContainer = Color(0xFF182638), onSecondaryContainer = Color(0xFFCFDBEB),
    background = LunasPalette.Night, onBackground = LunasPalette.MoonLight,
    surface = LunasPalette.NightSurface, onSurface = LunasPalette.MoonLight,
    surfaceVariant = Color(0xFF182638), onSurfaceVariant = Color(0xFFA3B0C3),
    surfaceContainer = Color(0xFF101B2B), surfaceContainerLow = Color(0xFF0D1726),
    surfaceContainerHigh = Color(0xFF182638), surfaceContainerHighest = Color(0xFF202E42),
    surfaceTint = Color.Transparent,
    outline = Color(0xFF687B95), outlineVariant = Color(0xFF253348),
)
private val Light = lightColorScheme(
    primary = Color(0xFF725914), onPrimary = Color.White,
    primaryContainer = Color(0xFFF4E6BE), onPrimaryContainer = Color(0xFF33280D),
    secondary = Color(0xFF345C9A), onSecondary = Color.White,
    secondaryContainer = Color(0xFFF4E6BE), onSecondaryContainer = Color(0xFF33280D),
    background = Color(0xFFF3F4F8), onBackground = Color(0xFF172035),
    surface = Color(0xFFFCFCFF), onSurface = Color(0xFF172035),
    surfaceVariant = Color(0xFFE5E9F2), onSurfaceVariant = Color(0xFF505D74),
    outline = Color(0xFF758099), outlineVariant = Color(0xFFD6DCE7),
)

private val LunasTypography = Typography(
    headlineLarge = TextStyle(fontFamily = FontFamily.SansSerif, fontWeight = FontWeight.Medium, fontSize = 30.sp, lineHeight = 37.sp),
    headlineMedium = TextStyle(fontFamily = FontFamily.SansSerif, fontWeight = FontWeight.Medium, fontSize = 26.sp, lineHeight = 33.sp),
    titleLarge = TextStyle(fontFamily = FontFamily.SansSerif, fontWeight = FontWeight.Medium, fontSize = 21.sp, lineHeight = 28.sp),
    titleMedium = TextStyle(fontFamily = FontFamily.SansSerif, fontWeight = FontWeight.Medium, fontSize = 17.sp, lineHeight = 24.sp),
    bodyLarge = TextStyle(fontFamily = FontFamily.SansSerif, fontSize = 16.sp, lineHeight = 24.sp),
    bodyMedium = TextStyle(fontFamily = FontFamily.SansSerif, fontSize = 14.sp, lineHeight = 21.sp),
    labelSmall = TextStyle(fontFamily = FontFamily.SansSerif, fontWeight = FontWeight.Medium, fontSize = 11.sp, lineHeight = 15.sp),
)

val LocalLunasDark = staticCompositionLocalOf { false }

/** Scientific islands are independent of the app's user-selected light/dark scheme.
 * Keep inherited typography/shapes: this changes neither resources nor renderer state.
 */
@Composable fun ScientificViewerTheme(content:@Composable ()->Unit) {
    CompositionLocalProvider(LocalLunasDark provides true) {
        MaterialTheme(colorScheme=Dark,content=content)
    }
}

@Composable fun AquellasLunasTheme(dark: Boolean = isSystemInDarkTheme(), content: @Composable () -> Unit) {
    CompositionLocalProvider(LocalLunasDark provides dark) {
        MaterialTheme(colorScheme = if (dark) Dark else Light, typography = LunasTypography,
            shapes = Shapes(medium = RoundedCornerShape(LunasSpace.cardRadius), large = RoundedCornerShape(LunasSpace.cardRadius)), content = content)
    }
}
