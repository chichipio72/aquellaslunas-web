package com.aquellaslunas.app.starmap

import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.focusable
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.input.key.*
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.semantics.*
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.*
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

@OptIn(ExperimentalFoundationApi::class)
@Composable internal fun StarMapTimeBar(instant:Instant,zone:ZoneId,
    step:(SkyTimeUnit,Int)->Unit,now:()->Unit,choose:()->Unit,modifier:Modifier=Modifier) {
    val local=instant.atZone(zone)
    val text=local.format(DateTimeFormatter.ofPattern("dd/MM/yyyy · HH:mm",Locale.forLanguageTag("es-AR")))
    Column(modifier,horizontalAlignment=Alignment.CenterHorizontally) {
        Text(text,Modifier.semantics {contentDescription="Fecha y hora del mapa";stateDescription=instant.toString()},
            style=MaterialTheme.typography.labelSmall,maxLines=1)
        Row(Modifier.fillMaxWidth().height(38.dp),verticalAlignment=Alignment.CenterVertically) {
            val back=listOf(SkyTimeUnit.MONTH,SkyTimeUnit.DAY,SkyTimeUnit.HOUR,SkyTimeUnit.MINUTE)
            val unitButton:@Composable RowScope.(SkyTimeUnit,Int)->Unit={unit,direction->
                val short=when(unit) {
                    SkyTimeUnit.MONTH->"M"
                    SkyTimeUnit.DAY->"D"
                    SkyTimeUnit.HOUR->"H"
                    SkyTimeUnit.MINUTE->"m"
                }
                RepeatingTimeButton((if(direction<0)"−" else "+")+short,
                    "${if(unit==SkyTimeUnit.HOUR)"Una" else "Un"} ${unit.singular} ${if(direction<0)"antes" else "después"}",
                    StarMapTimeNavigation.step(instant,zone,unit,direction)!=null,Modifier.weight(1f)) {step(unit,direction)}
            }
            back.forEach {unitButton(it,-1)}
            Surface(Modifier.weight(1.6f).fillMaxHeight().combinedClickable(
                onClick=now,onLongClickLabel="Elegir fecha y hora",onLongClick=choose)
                .semantics {contentDescription="Ahora"},
                shape=MaterialTheme.shapes.extraSmall,color=MaterialTheme.colorScheme.primaryContainer,
                contentColor=MaterialTheme.colorScheme.onPrimaryContainer) {
                Box(contentAlignment=Alignment.Center) {Text("Ahora",fontWeight=FontWeight.Bold,
                    style=MaterialTheme.typography.labelMedium,maxLines=1)}
            }
            back.reversed().forEach {unitButton(it,1)}
        }
    }
}

/** One press owns its repeat job. Release/cancel/disposal stop it; no timer survives
 * a route change. Accessibility/keyboard activation remains exactly one step. */
@Composable private fun RepeatingTimeButton(label:String,description:String,enabled:Boolean,modifier:Modifier,onStep:()->Unit) {
    val action by rememberUpdatedState(onStep)
    val active by rememberUpdatedState(enabled)
    var pressed by remember {mutableStateOf(false)}
    Surface(modifier.fillMaxHeight()
        .semantics {
            role=Role.Button;contentDescription=description
            if(!enabled)disabled()
            onClick {if(active){action();true}else false}
        }.onKeyEvent {event->
            if(active && event.type==KeyEventType.KeyUp && event.key in listOf(Key.Enter,Key.NumPadEnter,Key.DirectionCenter,Key.Spacebar)) {action();true} else false
        }.focusable(enabled).pointerInput(Unit) {
            detectTapGestures(onPress={
                if(active)coroutineScope {
                    pressed=true
                    var repeated=false
                    val job=launch {
                        delay(450)
                        var completed=0
                        while(isActive && active) {
                            repeated=true;action()
                            delay(StarMapTimeNavigation.repeatDelay(completed++))
                        }
                    }
                    try {
                        val released=tryAwaitRelease()
                        job.cancelAndJoin()
                        if(released && !repeated && active)action()
                    } finally {job.cancel();pressed=false}
                }
            })
        },shape=MaterialTheme.shapes.extraSmall,
        color=if(pressed)MaterialTheme.colorScheme.secondaryContainer else androidx.compose.ui.graphics.Color.Transparent,
        contentColor=MaterialTheme.colorScheme.onSurface.copy(alpha=if(enabled)1f else .38f)) {
        Box(Modifier.fillMaxSize(),contentAlignment=Alignment.Center) {Text(label,style=MaterialTheme.typography.labelMedium,maxLines=1)}
    }
}
