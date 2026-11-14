package com.aquellaslunas.app.navigation

import com.aquellaslunas.app.Destination

/** A screen, not a tab-click history. Keys also scope each screen's saveable UI state. */
internal data class AppRoute(val destination:Destination,val page:String="") {
    val key:String get() = "${destination.name}:$page"
    companion object {
        fun restore(key:String):AppRoute = AppRoute(Destination.valueOf(key.substringBefore(':')),key.substringAfter(':',""))
        val planner = AppRoute(Destination.EXPLORE,"planner")
    }
}

/** Only contextual links push an origin. Principal navigation clears this short return stack. */
internal fun contextualOrigins(origins:List<String>,from:AppRoute,to:AppRoute):List<String> =
    if(from==to) origins else origins + from.key

internal fun availableRoute(route:AppRoute,commentsEnabled:Boolean):AppRoute =
    if(!commentsEnabled && route.destination==Destination.SETTINGS && route.page=="comments")AppRoute(Destination.SETTINGS) else route
