package com.aquellaslunas.app.navigation

import androidx.compose.foundation.layout.*
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.aquellaslunas.app.design.*
import com.aquellaslunas.app.home.ObserverProfile
import com.aquellaslunas.app.events.LunarListItem
import com.aquellaslunas.app.observer.LocalVisibilityMode
import com.aquellaslunas.app.observer.allows
import kotlinx.coroutines.*

data class EventToolNavigation(val resolver:EventToolResolver,val observer:ObserverProfile?,val openScene:((com.aquellaslunas.app.photography.PhotographyEntry)->Unit)?=null,
    val openEclipse:((com.aquellaslunas.app.events.EclipseCardTarget)->Unit)?=null,
    val openSkyMap:((EventToolRequest)->Unit)?=null,val open:(EventToolContext,EventTool)->Unit)
val LocalEventToolNavigation=staticCompositionLocalOf<EventToolNavigation?> {null}
@Composable fun LunarEventToolActions(item:LunarListItem,observer:ObserverProfile?=LocalEventToolNavigation.current?.observer,trailing:@Composable ()->Unit={}) {
    if(!LocalVisibilityMode.current.allows(item))return
    EventToolActions(observer?.let {lunarToolRequest(item,it)},trailing)
}
@Composable fun EventToolActions(request:EventToolRequest?,trailing:@Composable ()->Unit={}) {
    val navigation=LocalEventToolNavigation.current
    val valid=request?.takeIf {it.observer.location==navigation?.observer?.location}
    val result by produceState<EventToolContext?>(null,valid,navigation?.resolver) {
        value=null
        if(valid!=null && navigation!=null)value=withContext(Dispatchers.Default) {
            val coroutine=currentCoroutineContext()
            try {navigation.resolver.resolve(valid){coroutine.ensureActive()}}
            catch(e:CancellationException){throw e}catch(_:Exception){null}
        }
    }
    CardActions {
        if(valid!=null && valid.kind==EventToolKind.CONJUNCTION && navigation?.openSkyMap!=null)
            CardActionButton(CardAction.SKY_MAP,{navigation.openSkyMap.invoke(valid)})
        result?.takeIf {it.request==valid}?.let {context->
            CardActionButton(CardAction.PLANNER,{navigation?.open?.invoke(context,EventTool.PLANNER)})
            CardActionButton(CardAction.PHOTOGRAPHY,{navigation?.open?.invoke(context,EventTool.PHOTOGRAPHY)})
        }
        trailing()
    }
}
