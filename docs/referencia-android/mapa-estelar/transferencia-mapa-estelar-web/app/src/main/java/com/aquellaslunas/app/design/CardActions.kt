package com.aquellaslunas.app.design

import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.*
import androidx.compose.ui.unit.dp

enum class CardAction(val symbol:Symbol,val description:String) {
    PLANNER(Symbol.WIND_ROSE,"Planificador"), PHOTOGRAPHY(Symbol.CAMERA,"Fotografía"), SKY_MAP(Symbol.EXPLORE,"Mapa del cielo"),
    NOTIFICATIONS(Symbol.BELL,"Notificaciones"), CALENDAR(Symbol.CALENDAR,"Calendario"), DETAILS(Symbol.INFO,"Detalles"),
    ECLIPSE(Symbol.SUN,"Abrir eclipse"), READING(Symbol.OPEN_BOOK,"Leer sobre este fenómeno")
}

/** No visual container or extra vertical padding. Empty/unavailable actions occupy no cells. */
@OptIn(ExperimentalLayoutApi::class)
@Composable fun CardActions(modifier:Modifier=Modifier,content:@Composable ()->Unit) {
    FlowRow(modifier.fillMaxWidth(),horizontalArrangement=Arrangement.End,verticalArrangement=Arrangement.spacedBy(0.dp)) {content()}
}

/** The drawing stays small while the semantic/touch target is always 48 dp. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable fun CardActionButton(action:CardAction,onClick:()->Unit,modifier:Modifier=Modifier,
    enabled:Boolean=true,description:String=action.description,expanded:Boolean?=null) {
    val color=if(LocalLunasDark.current)MaterialTheme.colorScheme.secondary else MaterialTheme.colorScheme.primary
    TooltipBox(positionProvider=TooltipDefaults.rememberPlainTooltipPositionProvider(),
        tooltip={PlainTooltip {Text(description)}},state=rememberTooltipState()) {
        IconButton(onClick=onClick,enabled=enabled,modifier=modifier.size(48.dp).semantics {
            contentDescription=description
            if(expanded!=null) {stateDescription=if(expanded)"Detalles abiertos" else "Detalles cerrados";selected=expanded}
        },colors=IconButtonDefaults.iconButtonColors(contentColor=color,disabledContentColor=color.copy(alpha=.38f))) {
            NavigationSymbol(action.symbol)
        }
    }
}
