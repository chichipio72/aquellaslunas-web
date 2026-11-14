package com.aquellaslunas.app.design

import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp

class ScreenHeadingHost {
    internal var heading by mutableStateOf<ScreenHeading?>(null)
}
internal class ScreenHeading(val title:String,val back:()->Unit)
val LocalScreenHeadingHost=staticCompositionLocalOf<ScreenHeadingHost?> {null}
val LocalScreenHeaderProvided=staticCompositionLocalOf {false}

/** Nested editorial pages use the same fixed title bar and their existing Back action. */
@Composable fun ScreenHeadingOverride(title:String,back:()->Unit) {
    val host=LocalScreenHeadingHost.current ?: return
    val latest by rememberUpdatedState(back)
    DisposableEffect(host,title) {
        val entry=ScreenHeading(title){latest()}
        host.heading=entry
        onDispose {if(host.heading===entry)host.heading=null}
    }
}

@Composable fun ScreenHeadingBar(title:String,back:()->Unit) {
    EditorialTheme {
        Row(Modifier.fillMaxWidth().heightIn(min=48.dp).padding(end=12.dp),verticalAlignment=Alignment.CenterVertically,
            horizontalArrangement=Arrangement.spacedBy(4.dp)) {
            IconButton(back,Modifier.size(48.dp).semantics {contentDescription="Volver a la pantalla anterior"}) {NavigationSymbol(Symbol.BACK)}
            Text(title,Modifier.weight(1f).semantics {heading()},style=MaterialTheme.typography.titleLarge)
        }
    }
}
