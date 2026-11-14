package com.aquellaslunas.app.starmap

import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import android.content.pm.ActivityInfo
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.platform.LocalContext
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner

private tailrec fun Context.activity():Activity?=when(this) {
    is Activity->this
    is ContextWrapper->baseContext.activity()
    else->null
}

/** Window policy only; the prior orientation survives Activity recreation. */
@Composable internal fun SkyMapImmersiveWindow(active:Boolean) {
    val activity=LocalContext.current.activity() ?: return
    val lifecycle=LocalLifecycleOwner.current.lifecycle
    var priorOrientation by rememberSaveable {mutableStateOf<Int?>(null)}
    DisposableEffect(active,activity,lifecycle) {
        if(!active)onDispose {} else {
            if(priorOrientation==null)priorOrientation=activity.requestedOrientation
            val controller=WindowCompat.getInsetsController(activity.window,activity.window.decorView)
            val priorBehavior=controller.systemBarsBehavior
            fun apply() {
                activity.requestedOrientation=ActivityInfo.SCREEN_ORIENTATION_FULL_USER
                controller.systemBarsBehavior=WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
                controller.hide(WindowInsetsCompat.Type.systemBars())
            }
            apply()
            val observer=LifecycleEventObserver {_,event->if(event==Lifecycle.Event.ON_RESUME)apply()}
            lifecycle.addObserver(observer)
            onDispose {
                lifecycle.removeObserver(observer)
                controller.systemBarsBehavior=priorBehavior
                controller.show(WindowInsetsCompat.Type.systemBars())
                if(!activity.isChangingConfigurations) {
                    priorOrientation?.let {activity.requestedOrientation=it}
                    priorOrientation=null
                }
            }
        }
    }
}
