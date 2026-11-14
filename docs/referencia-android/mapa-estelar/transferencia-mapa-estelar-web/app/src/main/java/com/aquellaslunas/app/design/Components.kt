package com.aquellaslunas.app.design

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics

@Composable fun LunasCard(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    Surface(modifier, shape = RoundedCornerShape(if (LocalLunasDark.current) LunasSpace.nightCardRadius else LunasSpace.cardRadius),
        color = MaterialTheme.colorScheme.surface,
        border = if (LocalLunasDark.current) null else BorderStroke(androidx.compose.ui.unit.Dp(1f), MaterialTheme.colorScheme.outlineVariant)) {
        Column(Modifier.padding(LunasSpace.cardPadding), verticalArrangement = Arrangement.spacedBy(LunasSpace.medium), content = content)
    }
}

@Composable fun SectionTitle(text: String) {
    Text(text, style = MaterialTheme.typography.titleLarge, modifier = Modifier.semantics { heading() })
}

@Composable fun SecondaryText(text: String, modifier: Modifier = Modifier) {
    Text(text, modifier, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
}

@Composable fun LunasButton(text: String, onClick: () -> Unit, enabled: Boolean = true, prominent: Boolean = true) {
    val colors = MaterialTheme.colorScheme
    FilledTonalButton(onClick, enabled = enabled, colors = ButtonDefaults.filledTonalButtonColors(
        containerColor = if (prominent) colors.primaryContainer else colors.secondaryContainer,
        contentColor = if (prominent) colors.onPrimaryContainer else colors.onSecondaryContainer)) { Text(text) }
}

/** Secondary actions keep their full touch target without competing with the lunar accent. */
@Composable fun LunasTextButton(onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true,
    content: @Composable RowScope.() -> Unit) {
    TextButton(onClick, modifier, enabled, colors = ButtonDefaults.textButtonColors(
        contentColor = if (LocalLunasDark.current) MaterialTheme.colorScheme.secondary else MaterialTheme.colorScheme.primary), content = content)
}
