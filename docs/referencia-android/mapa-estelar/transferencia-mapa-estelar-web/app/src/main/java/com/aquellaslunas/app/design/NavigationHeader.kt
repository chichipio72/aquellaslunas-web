package com.aquellaslunas.app.design

import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.aquellaslunas.app.home.*
import java.time.Instant
import java.time.format.DateTimeFormatter

val LocalAppHeaderProvided=staticCompositionLocalOf {false}

/** Fixed application identity. Page content and the editorial About masthead remain separate. */
@Composable fun NavigationHeader(observer:ObserverProfile?,instant:Instant?,changePlace:()->Unit) {
    Row(Modifier.fillMaxWidth().padding(horizontal=12.dp,vertical=4.dp),verticalAlignment=Alignment.CenterVertically,
        horizontalArrangement=Arrangement.spacedBy(6.dp)) {
        Column(Modifier.weight(1f)) {
            AppBrand(style=EditorialIdentity.brand)
            Text("Una Luna diferente cada noche",style=EditorialIdentity.tagline,color=MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Column(Modifier.weight(.85f),horizontalAlignment=Alignment.End) {
            LunasTextButton(changePlace,modifier=Modifier.heightIn(min=48.dp)) {
                Text("${observer?.name ?: "Elegir lugar"} · Cambiar",style=MaterialTheme.typography.labelMedium)
            }
            if(observer!=null && instant!=null)Text(instant.atZone(observer.location.zone).format(DateTimeFormatter.ofPattern("dd/MM/yyyy · HH:mm",HomeFormat.locale)),
                style=MaterialTheme.typography.labelSmall,color=MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}
