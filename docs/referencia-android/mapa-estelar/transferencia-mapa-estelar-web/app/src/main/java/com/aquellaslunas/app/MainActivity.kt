package com.aquellaslunas.app

import android.os.Bundle
import android.content.res.Configuration
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.SystemBarStyle
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.lifecycleScope
import kotlinx.coroutines.launch
import kotlinx.coroutines.flow.drop
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.flow.distinctUntilChanged
import com.aquellaslunas.app.design.AquellasLunasTheme
import com.aquellaslunas.app.home.*
import com.aquellaslunas.app.observer.*
import com.aquellaslunas.app.sky.*
import com.aquellaslunas.app.calendar.*
import com.aquellaslunas.app.events.*
import com.aquellaslunas.app.eclipses.*
import com.aquellaslunas.astronomy.engine.AstronomyEngine
import com.aquellaslunas.astronomy.engine.ObjectAstronomyEngine
import com.aquellaslunas.app.performance.SessionAstronomy
import com.aquellaslunas.app.planner.*
import com.aquellaslunas.app.weather.*
import com.aquellaslunas.app.satellites.*
import com.aquellaslunas.app.satellites.tle.*
import android.os.Looper
import android.content.Intent
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.aquellaslunas.app.notifications.NotificationOpenRequest

class MainActivity : ComponentActivity() {
    private var commentsOpenToken by mutableStateOf<String?>(null)
    private var monthWidgetRequest by mutableStateOf<com.aquellaslunas.app.widget.MonthlyMoonOpenRequest?>(null)
    private var notificationRequest by mutableStateOf<NotificationOpenRequest?>(null)
    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        if(intent.getBooleanExtra(com.aquellaslunas.app.comments.CommentsRuntime.OPEN,false))commentsOpenToken=java.util.UUID.randomUUID().toString()
        notificationRequest = NotificationOpenRequest.from(intent)
        monthWidgetRequest = com.aquellaslunas.app.widget.MonthlyMoonOpenRequest.from(intent)
    }
    private var appearanceDark:Boolean?=null
    private fun updateSystemBars(dark:Boolean?) {
        if(dark==null)enableEdgeToEdge()
        else enableEdgeToEdge(
            statusBarStyle=SystemBarStyle.auto(android.graphics.Color.TRANSPARENT,android.graphics.Color.TRANSPARENT){dark},
            navigationBarStyle=SystemBarStyle.auto(0xe6ffffff.toInt(),0x801b1b1b.toInt()){dark})
    }
    override fun onConfigurationChanged(newConfig:Configuration) {
        super.onConfigurationChanged(newConfig)
        // uiMode is handled in place: Compose updates the general theme without destroying GL.
        updateSystemBars(appearanceDark)
    }
    companion object {
        // Shared across destinations and Activity recreation; discarded with the process.
        private val astronomy=SessionAstronomy(AstronomyEngine(),isMainThread={Looper.myLooper()==Looper.getMainLooper()})
    }
    private lateinit var satellites:SatelliteViewModel
    private lateinit var weather:WeatherViewModel
    private lateinit var home: HomeViewModel
    private lateinit var observer: ObserverViewModel
    private lateinit var photography: com.aquellaslunas.app.photography.PhotographyViewModel
    private lateinit var favorite: com.aquellaslunas.app.favorite.FavoriteMoonViewModel
    private lateinit var sky: SkyViewModel
    private lateinit var night: NightViewModel
    private lateinit var lunarEvents: LunarEventsViewModel
    private lateinit var calendar: CalendarViewModel
    private lateinit var planner:PlannerViewModel
    private lateinit var eventTools:com.aquellaslunas.app.navigation.EventToolResolver
    private lateinit var eclipses:EclipseViewModel
    private lateinit var editorialPlay:com.aquellaslunas.app.content.EditorialPlayViewModel
    private lateinit var content:com.aquellaslunas.app.content.ContentViewModel
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if(intent.getBooleanExtra(com.aquellaslunas.app.comments.CommentsRuntime.OPEN,false))commentsOpenToken=savedInstanceState?.getString("comments-open-token") ?: java.util.UUID.randomUUID().toString()
        // Android can discard widget RemoteViews after force-stop (including debug instrumentation).
        com.aquellaslunas.app.widget.MonthlyMoonWidget.request(applicationContext)
        com.aquellaslunas.app.widget.SolarLunarWidget.request(applicationContext)
        notificationRequest = NotificationOpenRequest.from(intent)
        monthWidgetRequest = com.aquellaslunas.app.widget.MonthlyMoonOpenRequest.from(intent)?.let {
            it.copy(token=savedInstanceState?.getString("lunar-widget-entry-token") ?: it.token)
        }
        enableEdgeToEdge()
        com.aquellaslunas.app.notifications.LocalReminders.get(applicationContext).notifications.ensureChannel()
        com.aquellaslunas.app.notifications.ReminderMaintenanceWorker.ensurePeriodic(applicationContext)
        com.aquellaslunas.app.content.ContentSyncWorker.schedule(applicationContext)
        com.aquellaslunas.app.events.sync.EventSyncJob.schedule(applicationContext)
        val store = ObserverStore(applicationContext)
        editorialPlay=ViewModelProvider(this,com.aquellaslunas.app.content.EditorialPlayViewModel.Factory(applicationContext))[com.aquellaslunas.app.content.EditorialPlayViewModel::class.java]
        content=ViewModelProvider(this,com.aquellaslunas.app.content.ContentViewModel.Factory(applicationContext))[com.aquellaslunas.app.content.ContentViewModel::class.java]
        favorite=ViewModelProvider(this,com.aquellaslunas.app.favorite.FavoriteMoonViewModel.Factory(
            com.aquellaslunas.app.favorite.FavoriteMoonRepository(astronomy),
            com.aquellaslunas.app.favorite.FavoriteMoonImages(applicationContext),store))[com.aquellaslunas.app.favorite.FavoriteMoonViewModel::class.java]
        WeatherWorker.schedule(applicationContext)
        // Notification maintenance configures the existing TLE worker from persisted subscriptions.
        satellites=ViewModelProvider(this,SatelliteViewModel.Factory(SatelliteTleManager.get(applicationContext),store))[SatelliteViewModel::class.java]
        weather=ViewModelProvider(this,WeatherViewModel.Factory(WeatherServices.repository(applicationContext),store))[WeatherViewModel::class.java]
        lifecycleScope.launch {
            com.aquellaslunas.app.remote.PublicServices.get(applicationContext).config.state
                .map {it.mode to it.fallback}.distinctUntilChanged().drop(1).collect {weather.resume()}
        }
        val eclipseRepository=EclipseRepository(com.aquellaslunas.app.events.plans.EventPlansDataset(applicationContext),astronomy,com.aquellaslunas.astronomy.engine.EclipseEngine())
        eclipses=ViewModelProvider(this,EclipseViewModel.Factory(eclipseRepository,store))[EclipseViewModel::class.java]
        val sources=ViewModelProvider(this,ScreenSources.Factory(astronomy,applicationContext,eclipses::contextEntry))[ScreenSources::class.java]

        planner=ViewModelProvider(this,PlannerViewModel.Factory(PlannerRepository(com.aquellaslunas.app.events.storage.DatasetPhaseAstronomy(astronomy,com.aquellaslunas.app.events.plans.EventPlansDataset(applicationContext))),store,com.aquellaslunas.app.observer.TimeZoneService.resolver::resolve))[PlannerViewModel::class.java]
        eventTools=com.aquellaslunas.app.navigation.EventToolResolver(astronomy,ObjectAstronomyEngine(),eclipses::contextEntry)
        photography=ViewModelProvider(this,com.aquellaslunas.app.photography.PhotographyViewModel.Factory(
            com.aquellaslunas.app.photography.PhotographyRepository(astronomy,ObjectAstronomyEngine()),
            com.aquellaslunas.app.photography.PhotographyPreferences(applicationContext),store,
            com.aquellaslunas.app.navigation.PhotographicEventChoices(sources.feed,eventTools,eclipses::contextEntry)))[com.aquellaslunas.app.photography.PhotographyViewModel::class.java]
        lunarEvents = ViewModelProvider(this, LunarEventsViewModel.Factory(astronomy, store,shared=sources.lunar))[LunarEventsViewModel::class.java]
        calendar = ViewModelProvider(this, CalendarViewModel.Factory(CalendarRepository(astronomy), store))[CalendarViewModel::class.java]
        sky = ViewModelProvider(this, SkyViewModel.Factory(sources.sky, store,sources.feed,com.aquellaslunas.app.sky.SkyMoonSummarySource(sources)))[SkyViewModel::class.java]
        night = ViewModelProvider(this, NightViewModel.Factory(sources.night, store, astronomy,
            {com.aquellaslunas.app.moon.interactive.LunarAtlasCatalog.load(applicationContext.assets)}))[NightViewModel::class.java]
        val lunarAssets=applicationContext.assets
        home = ViewModelProvider(this, HomeViewModel.Factory(sources.phases, store,sources,
            {com.aquellaslunas.app.moon.interactive.LunarAtlasCatalog.load(lunarAssets)}))[HomeViewModel::class.java]
        observer = ViewModelProvider(this, ObserverViewModel.Factory(store, AndroidLocationSource(applicationContext)))[ObserverViewModel::class.java]
        setContent {
            val state by home.state.collectAsState()
            val locationState by observer.state.collectAsState()
            val skyState by sky.state.collectAsState()
            val nightState by night.state.collectAsState()
            val lunarEventsState by lunarEvents.state.collectAsState()
            val calendarState by calendar.state.collectAsState()
            val eclipseState by eclipses.state.collectAsState()
            val plannerState by planner.state.collectAsState()
            val weatherState by weather.state.collectAsState()
            val satelliteState by satellites.state.collectAsState()
            val photographyState by photography.state.collectAsState()
            val favoriteState by favorite.state.collectAsState()
            val dark=when(locationState.settings.appearance){AppearanceMode.SYSTEM->androidx.compose.foundation.isSystemInDarkTheme();AppearanceMode.LIGHT->false;AppearanceMode.DARK->true}
            SideEffect {if(appearanceDark!=dark){appearanceDark=dark;updateSystemBars(dark)}}
            androidx.compose.runtime.CompositionLocalProvider(com.aquellaslunas.app.observer.LocalVisibilityMode provides locationState.settings.visibility) {
            AquellasLunasTheme(dark=dark) { LunasApp(state, home::refresh, locationState, observer, skyState, sky, nightState, night, calendarState, calendar, lunarEventsState, lunarEvents, eclipseState, eclipses, plannerState, planner,weatherState,weather::refresh,lunarAstronomy=astronomy,satelliteState=satelliteState,satellites=satellites,photographyState=photographyState,photography=photography,favoriteState=favoriteState,favorite=favorite,notificationRequest=notificationRequest,content=content,editorialPlay=editorialPlay,eventTools=eventTools,homeActive=home::setActive,monthWidgetRequest=monthWidgetRequest,commentsOpenToken=commentsOpenToken) }
            }
        }
    }
    override fun onSaveInstanceState(outState:Bundle) {
        outState.putString("comments-open-token",commentsOpenToken)
        outState.putString("lunar-widget-entry-token",monthWidgetRequest?.token)
        super.onSaveInstanceState(outState)
    }
    override fun onResume() {
        super.onResume()
        com.aquellaslunas.app.comments.CommentsRuntime.get(applicationContext).resume()
        com.aquellaslunas.app.remote.PublicServices.get(applicationContext).resume()
        com.aquellaslunas.app.notifications.ReminderMaintenanceWorker.recover(applicationContext)
        home.resume()
        weather.resume()
        satellites.resume()
        sky.resume()
        night.resume()
        calendar.resume()
        lunarEvents.resume()
        eclipses.resume()
        planner.resume()
        photography.resume()
    }
    override fun onStop() {
        home.pause()
        observer.cancelLocation()
        super.onStop()
    }
}

