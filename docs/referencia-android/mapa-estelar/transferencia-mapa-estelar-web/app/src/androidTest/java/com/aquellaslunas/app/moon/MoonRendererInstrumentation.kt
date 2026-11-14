package com.aquellaslunas.app.moon

import android.app.Activity
import android.app.Instrumentation
import android.os.Bundle
import com.aquellaslunas.astronomy.ObserverLocation
import com.aquellaslunas.astronomy.engine.AstronomyEngine
import java.time.Instant
import java.time.ZoneId
import kotlin.system.measureNanoTime
import kotlinx.coroutines.runBlocking

/** Dependency-free on-device smoke/benchmark runner; invoked with adb shell am instrument -w.
 * Not part of the production APK. Timings are reported, never asserted against emulator speed. */
class MoonRendererInstrumentation : Instrumentation() {
    private var starMap=false
    private var skyBackgroundBenchmark=false
    private var eventPlans=false
    private var eventPlansNetwork="none"
    private var librationRepair=false
    private var timeZoneFlow=false
    private var homeEncounterDiagram=false
    private var encounterDiagram=false
    private var publicServices=false
    private var remoteManual=false
    private var noticeTheme=false
    private var comments=false
    private var commentsAvailability=false
    private var commentsLazyIdentity=false
    private var reminderLifecycle=false
    private var simulationControls=false
    private var reminderChannels=false
    private var channelSettings=false
    private var moonWidget=false
    private var solarWidgetMode:String?=null
    private var homeMoonGpu=false
    private var homeMoonMigration=false
    private var gpuPreviewTransport=false
    private var moonWidgetStartup=false
    private var homeMoonAppearance=false
    private var homeCraterPublication=false
    private var contentListReading=false
    private var argumentsForContentTopics=false
    private var contentTopicsLive=false
    private var stagedNight=false
    private var stagedPublication=false
    private var homeMoonVisibility=false
    private var homeSummary=false
    private var notificationIcon=false
    private var eventToolNavigation=false
    private var photographyRefinement=false
    private var mapResize=false
    private var calendarSummary=false
    private var plannerLocation=false
    private var eclipseRefinement=false
    private var lunarRefinement=false
    private var encounterGrouping=false
    private var nightRefinement=false
    private var settingsGps=false
    private var settingsSmoke=false
    private var contentResources=false
    private var calendarInsert=false
    private var contentSizing=false
    private var contentReader=false
    private var costStage:String?=null
    private var lunarGl=false
    private var lunarAtlas=false
    private var lunarControls=false
    private var commonLunarExport=false
    private var favoriteExport=false
    private var satelliteSmoke=false
    private var satelliteOptical=false
    private var lunarTransit=false
    private var earthGl=false
    private var scientificTheme=false
    private var weatherSmoke=false
    private var sqliteLifecycle=false
    private var eclipseUi=false
    private var eclipseSmoke=false
    private var lunarEventsSmoke=false
    private var allEvents=false
    private var storeArguments: Bundle?=null
    private var eventArguments: Bundle?=null
    private var performance=false
    private var observability=false
    override fun onCreate(arguments: Bundle?) {
        starMap=arguments?.getString("mode")=="star-map"
        skyBackgroundBenchmark=arguments?.getString("mode")=="sky-background-benchmark"
        eventPlans=arguments?.getString("mode")=="event-plans"
        eventPlansNetwork=arguments?.getString("network")?:"none"
        solarWidgetMode=arguments?.getString("mode")?.takeIf {it in setOf("solar-widget","solar-widget-pin","solar-widget-live","solar-widget-preview","solar-widget-pin-current","solar-widget-pin-month")}
        librationRepair=arguments?.getString("mode")=="libration-repair"
        timeZoneFlow=arguments?.getString("mode")=="timezone-flow"
        publicServices=arguments?.getString("mode")=="public-services"
        remoteManual=arguments?.getString("mode")=="remote-manual"
        noticeTheme=arguments?.getString("mode")=="notice-theme"
        homeEncounterDiagram=arguments?.getString("mode")=="home-encounter-diagram"
        encounterDiagram=arguments?.getString("mode")=="encounter-diagram"
        comments=arguments?.getString("mode")=="comments"
        commentsAvailability=arguments?.getString("mode")=="comments-availability"
        commentsLazyIdentity=arguments?.getString("mode")=="comments-lazy-identity"
        reminderLifecycle=arguments?.getString("mode")=="reminder-lifecycle"
        simulationControls=arguments?.getString("mode")=="simulation-controls"
        reminderChannels=arguments?.getString("mode")=="reminder-channels"
        channelSettings=arguments?.getString("mode")=="channel-settings"
        homeMoonGpu=arguments?.getString("mode")=="home-moon-gpu"
        homeMoonMigration=arguments?.getString("mode")=="home-moon-migration"
        gpuPreviewTransport=arguments?.getString("mode")=="home-moon-gpu-transport"
        moonWidget=arguments?.getString("mode")=="moon-widget"
        moonWidgetStartup=arguments?.getString("mode")=="moon-widget-startup"
        homeMoonAppearance=arguments?.getString("mode")=="home-moon-appearance"
        homeCraterPublication=arguments?.getString("mode")=="home-crater-publication"
        contentListReading=arguments?.getString("mode")=="content-list-reading"
        argumentsForContentTopics=arguments?.getString("mode")=="content-topics"
        contentTopicsLive=arguments?.getString("mode")=="content-topics-live"
        stagedNight=arguments?.getString("mode")=="staged-night"
        stagedPublication=arguments?.getString("mode")=="staged-publication"
        homeMoonVisibility=arguments?.getString("mode")=="home-moon-visibility"
        homeSummary=arguments?.getString("mode")=="home-summary"
        notificationIcon=arguments?.getString("mode")=="notification-icon"
        eventToolNavigation=arguments?.getString("mode")=="event-tool-navigation"
        photographyRefinement=arguments?.getString("mode")=="photography-refinement"
        mapResize=arguments?.getString("mode")=="location-map-resize"
        calendarSummary=arguments?.getString("mode")=="calendar-summary"
        plannerLocation=arguments?.getString("mode")=="planner-location"
        eclipseRefinement=arguments?.getString("mode")=="eclipse-refinement"
        lunarRefinement=arguments?.getString("mode")=="lunar-refinement"
        encounterGrouping=arguments?.getString("mode")=="encounter-grouping"
        nightRefinement=arguments?.getString("mode")=="night-refinement"
        settingsGps=arguments?.getString("mode")=="settings-gps"
        settingsSmoke=arguments?.getString("mode")=="settings-smoke" || settingsGps
        contentResources=arguments?.getString("mode")=="content-reader-resources"
        calendarInsert=arguments?.getString("mode")=="calendar-insert"
        contentSizing=arguments?.getString("mode")=="content-reader-sizing"
        contentReader=arguments?.getString("mode")=="content-reader"
        lunarGl=arguments?.getString("mode")=="lunar-gl"
        lunarAtlas=arguments?.getString("mode")=="lunar-atlas"
        lunarControls=arguments?.getString("mode")=="lunar-controls"
        satelliteOptical=arguments?.getString("mode")=="satellite-optical"
        lunarTransit=arguments?.getString("mode")=="lunar-transit"
        satelliteSmoke=arguments?.getString("mode")=="satellite-smoke" || satelliteOptical
        earthGl=arguments?.getString("mode")=="earth-gl"
        scientificTheme=arguments?.getString("mode")=="scientific-theme"
        weatherSmoke=arguments?.getString("mode")=="weather-smoke"
        commonLunarExport=arguments?.getString("mode")=="common-lunar-export"
        favoriteExport=arguments?.getString("mode")=="favorite-export"
        sqliteLifecycle=arguments?.getString("mode")=="sqlite-opening-lifecycle"
        if(arguments?.getString("mode")=="lunar-events-cost")costStage=arguments.getString("stage","before")
        eclipseUi=arguments?.getString("mode")=="eclipse-ui"
        eclipseSmoke=arguments?.getString("mode")=="eclipse-smoke"
        lunarEventsSmoke=arguments?.getString("mode")=="lunar-events-smoke"
        allEvents=arguments?.getString("mode")=="all-events-sync"
        if(arguments?.getString("mode")=="event-store") storeArguments=arguments
        if(arguments?.getString("mode")=="event-profile") eventArguments=arguments
        observability=arguments?.getString("mode")=="night-observability"
        performance=arguments?.getString("mode")=="astronomy-performance"
        super.onCreate(arguments); start()
    }
    override fun onStart() {
        if(skyBackgroundBenchmark){com.aquellaslunas.app.starmap.SkyBackgroundBenchmark(this).run();return}
        if(starMap){com.aquellaslunas.app.starmap.StarMapSmoke(this).run();return}
        if(solarWidgetMode=="solar-widget-preview"){com.aquellaslunas.app.widget.SolarLunarWidgetPreview.run(this);return}
        if(solarWidgetMode!=null){com.aquellaslunas.app.widget.SolarLunarWidgetProbe.run(this,solarWidgetMode!!.startsWith("solar-widget-pin"),solarWidgetMode=="solar-widget-live",
            when(solarWidgetMode){"solar-widget-pin-current"->com.aquellaslunas.app.widget.MoonWidget::class.java;"solar-widget-pin-month"->com.aquellaslunas.app.widget.MonthlyMoonWidget::class.java;else->com.aquellaslunas.app.widget.SolarLunarWidget::class.java});return}
        if(contentTopicsLive){com.aquellaslunas.app.content.ContentTopicsLiveProbe.run(this);return}
        if(argumentsForContentTopics){com.aquellaslunas.app.content.ContentTopicsProbe.run(this);return}
        if(homeEncounterDiagram){com.aquellaslunas.app.events.HomeEncounterDiagramProbe.run(this);return}
        if(eventPlans){com.aquellaslunas.app.events.EventPlansProbe.run(this,eventPlansNetwork);return}
        if(librationRepair){com.aquellaslunas.app.events.LibrationRepairProbe.run(this);return}
        if(encounterDiagram){com.aquellaslunas.app.events.EncounterDiagramProbe.run(this);return}
        if(publicServices){com.aquellaslunas.app.remote.PublicServicesProbe.run(this);return}
        if(remoteManual){com.aquellaslunas.app.remote.DebugRemoteSyncProbe.run(this);return}
        if(noticeTheme){com.aquellaslunas.app.remote.NoticeThemeProbe.run(this);return}
        if(comments){com.aquellaslunas.app.comments.CommentsProbe.run(this);return}
        if(commentsAvailability){com.aquellaslunas.app.comments.CommentsAvailabilityProbe.run(this);return}
        if(commentsLazyIdentity){com.aquellaslunas.app.comments.CommentsLazyIdentityProbe.run(this);return}
        if(reminderLifecycle){com.aquellaslunas.app.notifications.ReminderLifecycleProbe.run(this);return}
        if(simulationControls){com.aquellaslunas.app.notifications.SimulationControlsProbe.run(this);return}
        if(reminderChannels){com.aquellaslunas.app.notifications.ReminderChannelsProbe.run(this);return}
        if(channelSettings){com.aquellaslunas.app.notifications.SimulationControlsProbe.run(this,"Configurar notificaciones en Android");return}
        if(homeMoonMigration){com.aquellaslunas.app.moon.render.HomeMoonMigrationProbe.run(this);return}
        if(gpuPreviewTransport){com.aquellaslunas.app.moon.render.HomeMoonGpuProbe.transport(this);return}
        if(homeMoonGpu){com.aquellaslunas.app.moon.render.HomeMoonGpuProbe.run(this);return}
        if(moonWidgetStartup){com.aquellaslunas.app.widget.MoonWidgetStartupProbe.run(this);return}
        if(homeMoonAppearance){com.aquellaslunas.app.moon.render.HomeMoonAppearanceProbe.run(this);return}
        if(moonWidget){com.aquellaslunas.app.widget.MoonWidgetProbe.run(this);return}
        if(homeCraterPublication){com.aquellaslunas.app.home.HomeCraterPublicationProbe.run(this);return}
        if(contentListReading){com.aquellaslunas.app.content.ContentListReadingProbe.run(this);return}
        if(stagedNight){com.aquellaslunas.app.sky.StagedNightProbe.run(this);return}
        if(stagedPublication){com.aquellaslunas.app.home.HomeStagedPublicationProbe.run(this);return}
        if(homeMoonVisibility){com.aquellaslunas.app.home.HomeMoonVisibilityProbe.run(this);return}
        if(homeSummary){com.aquellaslunas.app.home.HomeSummaryProbe.run(this);return}
        if(notificationIcon){com.aquellaslunas.app.notifications.NotificationIconProbe.run(this);return}
        if(eventToolNavigation){com.aquellaslunas.app.navigation.EventToolNavigationProbe.run(this);return}
        if(photographyRefinement){com.aquellaslunas.app.photography.PhotographyRefinementProbe.run(this);return}
        if(mapResize){com.aquellaslunas.app.observer.LocationMapResizeProbe.run(this);return}
        if(calendarSummary){com.aquellaslunas.app.calendar.CalendarSummaryProbe.run(this);return}
        if(timeZoneFlow){com.aquellaslunas.app.observer.TimeZoneFlowProbe.run(this);return}
        if(plannerLocation){com.aquellaslunas.app.planner.PlannerLocationProbe.run(this);return}
        if(eclipseRefinement){com.aquellaslunas.app.eclipses.EclipseRefinementProbe.run(this);return}
        if(lunarRefinement){com.aquellaslunas.app.events.LunarRefinementProbe.run(this);return}
        if(encounterGrouping){com.aquellaslunas.app.events.EncounterGroupingProbe.run(this);return}
        if(nightRefinement){com.aquellaslunas.app.sky.NightRefinementProbe.run(this);return}
        if(settingsSmoke){com.aquellaslunas.app.observer.SettingsSmoke.run(this,settingsGps);return}
        if(contentResources){com.aquellaslunas.app.content.ContentReaderResourcesProbe.run(this);return}
        if(calendarInsert){com.aquellaslunas.app.calendar.export.AndroidCalendarProbe.run(this);return}
        if(contentSizing){com.aquellaslunas.app.content.ContentReaderSizingProbe.run(this);return}
        if(contentReader){com.aquellaslunas.app.content.ContentReaderProbe.run(this);return}
        if(favoriteExport){com.aquellaslunas.app.favorite.FavoriteMoonExportProbe.run(this);return}
        if(lunarTransit){com.aquellaslunas.app.satellites.LunarTransitProbe.run(this);return}
        if(scientificTheme){com.aquellaslunas.app.design.ScientificThemeProbe.run(this);return}
        if(earthGl){com.aquellaslunas.app.satellites.EarthGlProbe.run(this);return}
        if(satelliteSmoke){com.aquellaslunas.app.satellites.SatelliteProbe.run(this,satelliteOptical);return}
        if(lunarControls){com.aquellaslunas.app.moon.interactive.LunarAtlasProbe.run(this,controls=true);return}
        if(lunarAtlas){com.aquellaslunas.app.moon.interactive.LunarAtlasProbe.run(this);return}
        if(lunarGl){com.aquellaslunas.app.moon.interactive.LunarGlProbe.run(this);return}
        if(weatherSmoke){com.aquellaslunas.app.weather.WeatherSmoke.run(this);return}
        if(commonLunarExport){com.aquellaslunas.app.moon.render.LunarExportProbe.run(this);return}
        if(sqliteLifecycle){
            val result=Bundle()
            try {result.putString("stream",com.aquellaslunas.app.performance.SqliteOpeningProbe.verify(this));finish(Activity.RESULT_OK,result)}
            catch(e:Throwable){result.putString("stream","FAIL ${e.stackTraceToString()}");finish(Activity.RESULT_CANCELED,result)}
            return
        }
        costStage?.let {com.aquellaslunas.app.performance.LunarEventsCostProbe.run(this,it);return}
        if(eclipseUi){com.aquellaslunas.app.performance.EclipseUiSmoke.run(this);return}
        if(eclipseSmoke){com.aquellaslunas.app.performance.EclipseSmoke.run(this);return}
        if(lunarEventsSmoke){com.aquellaslunas.app.performance.LunarEventsSmoke.run(this);return}
        if(allEvents){com.aquellaslunas.app.performance.AllEventsProbe.run(this);return}
        storeArguments?.let { com.aquellaslunas.app.performance.EventStoreProbe.run(this,it); return }
        eventArguments?.let { com.aquellaslunas.app.performance.EventGenerationProbe.run(this,it); return }
        if(observability) { com.aquellaslunas.app.performance.NightObservabilityProbe.run(this); return }
        if(performance) { com.aquellaslunas.app.performance.AstronomyPerformanceProbe.run(this); return }
        val result = Bundle()
        try {
            runBlocking {
                val engine = AstronomyEngine()
                val observer = ObserverLocation(-34.6,-58.4,0.0,ZoneId.of("America/Argentina/Buenos_Aires"))
                val appearance = engine.lunarAppearance(Instant.parse("2026-10-18T20:00:00Z"),observer)
                val frame = requireNotNull(LunarSphere.Frame.from(appearance))
                val times = mutableListOf<String>()
                for (size in listOf(128,256,512)) {
                    val nanos = measureNanoTime {
                        val bitmap = MoonImages.image(targetContext.assets,frame,size)
                        check(bitmap.width == size && bitmap.height == size)
                        check(bitmap.getPixel(0,0) == 0)
                    }
                    times.add("${size}px=${nanos/1e6}ms")
                }
                val first = MoonImages.image(targetContext.assets,frame,512)
                val cached = measureNanoTime { check(first === MoonImages.image(targetContext.assets,frame,512)) }
                // Cycle dates beyond cache capacity, then verify the old entry was evicted.
                val warm = mutableListOf<Double>()
                for (day in 1..10) {
                    val a = engine.lunarAppearance(appearance.instant.plusSeconds(day*86400L),observer)
                    warm.add(measureNanoTime {
                        MoonImages.image(targetContext.assets,requireNotNull(LunarSphere.Frame.from(a)),512)
                    }/1e6)
                }
                check(first !== MoonImages.image(targetContext.assets,frame,512))
                result.putString("stream","PASS: decoded bundled texture, 128/256/512 sizes, transparent corners, identity cache hit, bounded-cache eviction. ${times.joinToString()}; cached=${cached/1e6}ms; warm512 median=${warm.sorted()[5]}ms range=${warm.min()}..${warm.max()}ms\n")
            }
            finish(Activity.RESULT_OK,result)
        } catch (failure: Throwable) {
            result.putString("stream","FAIL: ${failure.stackTraceToString()}\n")
            finish(Activity.RESULT_CANCELED,result)
        }
    }
}
