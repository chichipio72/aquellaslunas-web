package com.aquellaslunas.app

import com.aquellaslunas.app.satellites.*
import com.aquellaslunas.app.navigation.*
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.contentDescription
import com.aquellaslunas.app.design.*
import com.aquellaslunas.app.home.*
import com.aquellaslunas.app.observer.*
import com.aquellaslunas.app.sky.*
import com.aquellaslunas.app.calendar.*
import com.aquellaslunas.app.events.*
import com.aquellaslunas.app.eclipses.*
import com.aquellaslunas.app.planner.*
import com.aquellaslunas.app.weather.*
import com.aquellaslunas.app.about.AboutScreen
import androidx.compose.runtime.saveable.rememberSaveableStateHolder

enum class Destination(val label: String, val title: String, val symbol: Symbol) {
    HOME("Inicio", "Inicio", Symbol.HOME), EVENTS("Eventos", "Eventos", Symbol.CALENDAR),
    EXPLORE("Explorar", "Explorar", Symbol.EXPLORE), SETTINGS("Ajustes", "Ajustes", Symbol.SETTINGS),
    ABOUT("Sobre", "Sobre Aquellas Lunas", Symbol.INFO),
}

@Composable internal fun LunasApp(state: HomeUiState, refresh: () -> Unit, observerState: ObserverUiState, observer: ObserverViewModel,
    skyState: SkyUiState, sky: SkyViewModel, nightState: NightUiState, night: NightViewModel,
    calendarState: CalendarUiState, calendar: CalendarViewModel, lunarEventsState: LunarEventsUiState, lunarEvents: LunarEventsViewModel, eclipseState:EclipseUiState,eclipses:EclipseViewModel,plannerState:PlannerUiState,planner:PlannerViewModel,weatherState:WeatherUiState=WeatherUiState(),refreshWeather:()->Unit={},lunarAstronomy:com.aquellaslunas.astronomy.Astronomy?=null,satelliteState:SatelliteUiState,satellites:SatelliteViewModel,
    photographyState:com.aquellaslunas.app.photography.PhotographyUiState,photography:com.aquellaslunas.app.photography.PhotographyViewModel,
    favoriteState:com.aquellaslunas.app.favorite.FavoriteMoonUiState,favorite:com.aquellaslunas.app.favorite.FavoriteMoonViewModel,
    notificationRequest:com.aquellaslunas.app.notifications.NotificationOpenRequest?=null,
    content:com.aquellaslunas.app.content.ContentViewModel,editorialPlay:com.aquellaslunas.app.content.EditorialPlayViewModel,eventTools:EventToolResolver?=null,
    homeActive:(Boolean)->Unit={},monthWidgetRequest:com.aquellaslunas.app.widget.MonthlyMoonOpenRequest?=null,commentsOpenToken:String?=null) {
    var selectedName by rememberSaveable { mutableStateOf(Destination.HOME.name) }
    var savedSettingsPage by rememberSaveable {mutableStateOf("")}
    val commentContext=LocalContext.current.applicationContext
    val commentRuntime=remember(commentContext){com.aquellaslunas.app.comments.CommentsRuntime.get(commentContext)}
    var handledCommentsToken by rememberSaveable {mutableStateOf<String?>(null)}
    val commentState by commentRuntime.state.collectAsState()
    val settingsPage=if(commentState.enabled)savedSettingsPage else ""
    val selected = Destination.valueOf(selectedName)
    val indices=observerState.settings.sectionNavigation==SectionNavigationMode.INDEXES
    var explorePage by rememberSaveable { mutableStateOf("planner") }
    var craterInstant by rememberSaveable { mutableStateOf<String?>(null) }
    var craterId by rememberSaveable { mutableStateOf<String?>(null) }
    var craterRequestId by rememberSaveable { mutableIntStateOf(0) }
    var skyMapInstant by rememberSaveable { mutableStateOf<String?>(null) }
    var skyMapEntryToken by rememberSaveable { mutableIntStateOf(0) }
    var skyMapImmersive by rememberSaveable {mutableStateOf(false)}
    val skyMapRoute=selected==Destination.EXPLORE && explorePage=="sky-map"
    val immersiveSky=skyMapRoute && skyMapImmersive
    com.aquellaslunas.app.starmap.SkyMapImmersiveWindow(immersiveSky)
    val craterRequest=craterInstant?.let {t->craterId?.let {id->com.aquellaslunas.app.moon.interactive.LunarExplorationRequest(craterRequestId,java.time.Instant.parse(t),id)}}
    val screenStates=rememberSaveableStateHolder()
    var eventPage by rememberSaveable { mutableStateOf("day") }
    var origins by rememberSaveable {mutableStateOf(emptyList<String>())}
    var updatesRequest by rememberSaveable {mutableIntStateOf(0)}
    var notificationsSettingsRequest by rememberSaveable {mutableIntStateOf(0)}
    var articleSlug by rememberSaveable {mutableStateOf<String?>(null)}
    var articleEntry by rememberSaveable {mutableIntStateOf(0)}
    var contentTopicId by rememberSaveable {mutableStateOf<String?>(null)}
    val contentState by content.state.collectAsState()
    LaunchedEffect(content) {content.enter()}
    val aboutState = rememberSaveableStateHolder()
    LaunchedEffect(observerState.loaded,indices) {
        if(observerState.loaded && !indices) {
            if(eventPage==INDEX_PAGE)eventPage="day"
            if(explorePage==INDEX_PAGE)explorePage="planner"
            origins=origins.filter {AppRoute.restore(it).page!=INDEX_PAGE}
        }
    }
    var showNotificationContext by rememberSaveable(notificationRequest?.token) { mutableStateOf(notificationRequest != null) }
    var handledNotificationToken by rememberSaveable { mutableStateOf<String?>(null) }
    var handledMonthWidgetToken by rememberSaveable {mutableStateOf<String?>(null)}
    var lunarMenuEntry by rememberSaveable {mutableIntStateOf(0)}
    var lunarWidgetFocus by rememberSaveable {mutableStateOf<String?>(null)}
    var eclipseCardFocus by rememberSaveable {mutableStateOf<String?>(null)}
    var eclipseCardFocusToken by rememberSaveable {mutableIntStateOf(0)}
    LaunchedEffect(monthWidgetRequest?.token,observerState.loaded) {
        val request=monthWidgetRequest ?: return@LaunchedEffect
        if(!observerState.loaded || handledMonthWidgetToken==request.token)return@LaunchedEffect
        handledMonthWidgetToken=request.token
        val date=request.date
        lunarWidgetFocus=request.token
        origins=emptyList()
        lunarEvents.showAll()
        lunarEvents.query(date,30)
        eventPage="lunar"
        selectedName=Destination.EVENTS.name
    }
    LaunchedEffect(notificationRequest?.token, observerState.loaded, satelliteState.observerLoaded) {
        val reminder = notificationRequest?.reminder ?: return@LaunchedEffect
        val event = reminder.event ?: return@LaunchedEffect
        if (!observerState.loaded || (event.category.transit && !satelliteState.observerLoaded) || handledNotificationToken == notificationRequest.token) return@LaunchedEffect
        handledNotificationToken = notificationRequest.token
        val zone = runCatching { java.time.ZoneId.of(event.locationKey.substringAfterLast('|')) }.getOrDefault(java.time.ZoneId.systemDefault())
        val date = java.time.Instant.ofEpochMilli(event.eventAtMillis).atZone(zone).toLocalDate()
        origins = emptyList()
        when (event.category) {
            com.aquellaslunas.app.notifications.NotificationCategory.MOONRISE,
            com.aquellaslunas.app.notifications.NotificationCategory.SUPERMOON_RISE -> { sky.date(date); eventPage="day"; selectedName=Destination.EVENTS.name }
            com.aquellaslunas.app.notifications.NotificationCategory.CONJUNCTION -> { lunarEvents.query(date,1); eventPage="lunar"; selectedName=Destination.EVENTS.name }
            com.aquellaslunas.app.notifications.NotificationCategory.ECLIPSE -> { eclipses.query(date.minusDays(1),date.plusDays(1)); eventPage="eclipses"; selectedName=Destination.EVENTS.name }
            else -> { satellites.select(if(event.category.stationId==25544)0 else 1); satellites.query(date,12); explorePage="satellites"; selectedName=Destination.EXPLORE.name }
        }
    }
    if (showNotificationContext && notificationRequest != null) {
        val reminder = notificationRequest.reminder
        val event = reminder.event
        AlertDialog(onDismissRequest={showNotificationContext=false},title={Text(reminder.title)},text={
            Column(verticalArrangement=Arrangement.spacedBy(LunasSpace.small)) {
                Text(com.aquellaslunas.app.notifications.NotificationPlanner.bodyAt(reminder, java.time.Instant.now()))
                if(observerState.loaded && event != null && event.locationKey != observerState.settings.selected?.location?.let(com.aquellaslunas.app.notifications.NotificationPolicy::locationKey))
                    SecondaryText("La ubicación actual difiere de la usada en el aviso. Revisá las condiciones para el lugar guardado.")
                if(event?.category?.transit==true) SecondaryText(if(event.category.solar)
                    "El horario corresponde al tránsito frente al Sol. La pantalla de satélites aún no tiene un detalle solar; los pasos ordinarios no son estos tránsitos."
                    else "Podés consultar los detalles mediante Buscar tránsitos lunares en la pantalla de satélites.")
            }
        },confirmButton={LunasTextButton({showNotificationContext=false}){Text("Ver pantalla")}})
    }
    LaunchedEffect(selected, eventPage, explorePage) {
        homeActive(selected==Destination.HOME)
        favorite.activate(selected==Destination.EXPLORE && explorePage=="favorite")
        photography.activate(selected==Destination.EXPLORE && explorePage=="photography")
        satellites.activate(selected==Destination.EXPLORE && explorePage=="satellites")
        sky.setActive(selected == Destination.EVENTS && eventPage == "day")
        night.setActive(selected == Destination.EVENTS && eventPage == "night")
        calendar.setActive(selected == Destination.EVENTS && eventPage == "calendar")
        lunarEvents.setActive(selected == Destination.EVENTS && eventPage == "lunar")
        eclipses.setActive(selected == Destination.EVENTS && eventPage == "eclipses")
        planner.setActive(selected == Destination.EXPLORE && explorePage == "planner")
    }
    fun currentRoute()=AppRoute(selected,when(selected) {
        Destination.EVENTS->eventPage
        Destination.EXPLORE->explorePage
        Destination.SETTINGS->settingsPage
        else->""
    })
    fun applyRoute(requested:AppRoute) {
        val route=availableRoute(requested,commentState.enabled)
        selectedName=route.destination.name
        if(route.destination==Destination.EVENTS)eventPage=route.page
        if(route.destination==Destination.EXPLORE)explorePage=route.page
        if(route.destination==Destination.SETTINGS)savedSettingsPage=route.page
    }
    fun navigate(destination:Destination,page:String="",article:String?=null,topic:String?=null) {
        if(destination==Destination.EXPLORE && page=="content"){articleSlug=article;contentTopicId=topic;articleEntry++}
        val next=AppRoute(destination,page)
        origins=contextualOrigins(origins,currentRoute(),next)
        applyRoute(next)
    }
    fun openUpdates(){updatesRequest++;navigate(Destination.SETTINGS)}
    fun enterLunarFromMenu() {
        lunarWidgetFocus=null
        lunarEvents.enterFromMenu()
        lunarMenuEntry++
    }
    fun select(destination:Destination) {
        if(destination==Destination.SETTINGS)savedSettingsPage=""
        articleSlug=null
        origins=emptyList()
        if(indices) {
            if(destination==Destination.EVENTS)eventPage=INDEX_PAGE
            if(destination==Destination.EXPLORE)explorePage=INDEX_PAGE
        }
        else if(destination==Destination.EVENTS && eventPage=="lunar")enterLunarFromMenu()
        selectedName=destination.name
    }
    fun back() {
        if(origins.isNotEmpty()) {
            val previous=AppRoute.restore(origins.last())
            origins=origins.dropLast(1)
            applyRoute(previous)
        } else if(indices && selected in setOf(Destination.EVENTS,Destination.EXPLORE) && currentRoute().page!=INDEX_PAGE) {
            applyRoute(AppRoute(selected,INDEX_PAGE))
        } else select(Destination.HOME)
    }
    LaunchedEffect(commentState.enabled,commentState.availabilityReady){if(commentState.availabilityReady && !commentState.enabled){
        savedSettingsPage=""
        origins=origins.filter {availableRoute(AppRoute.restore(it),false).key==it}
    }}
    LaunchedEffect(commentsOpenToken,commentState.availabilityReady){if(commentState.availabilityReady && commentsOpenToken!=null && commentsOpenToken!=handledCommentsToken){
        handledCommentsToken=commentsOpenToken
        navigate(Destination.SETTINGS,if(commentState.enabled)"comments" else "")
    }}
    BackHandler(selected != Destination.HOME || origins.isNotEmpty()) {
        if(immersiveSky)skyMapImmersive=false else back()
    }
    val toolNavigation=eventTools?.let {resolver->EventToolNavigation(resolver,observerState.settings.selected,openSkyMap={request->
        if(request.observer.location==observerState.settings.selected?.location) {
            skyMapInstant=request.instant.toString();skyMapEntryToken++
            navigate(Destination.EXPLORE,"sky-map")
        }
    },openScene={entry->
        photography.enter(entry);navigate(Destination.EXPLORE,"photography")
    },openEclipse={entry->
        observerState.settings.selected?.let {observer->
            val date=entry.globalInstant.atZone(observer.location.zone).toLocalDate()
            eclipseCardFocus=entry.id;eclipseCardFocusToken++
            eclipses.type(EclipseFilter.ALL);eclipses.visibility(EclipseVisibility.ALL)
            eclipses.query(maxOf(java.time.LocalDate.of(1900,1,2),date.minusDays(1)),minOf(java.time.LocalDate.of(2100,12,30),date.plusDays(1)))
            navigate(Destination.EVENTS,"eclipses")
        }
    }) {context,tool->
        if(context.request.observer.location==observerState.settings.selected?.location) {
            if(tool==EventTool.PLANNER){planner.enter(context);navigate(AppRoute.planner.destination,AppRoute.planner.page)}
            else {photography.enter(context);navigate(Destination.EXPLORE,"photography")}
        }
    }}
    CompositionLocalProvider(LocalEventToolNavigation provides toolNavigation,LocalAppHeaderProvided provides true,
        com.aquellaslunas.app.notifications.LocalOpenNotificationSettings provides {
            notificationsSettingsRequest++;savedSettingsPage="";navigate(Destination.SETTINGS)
        },
        com.aquellaslunas.app.content.LocalContentTopicNavigation provides com.aquellaslunas.app.content.ContentTopicNavigation(contentState.snapshot) {
            topic->navigate(Destination.EXPLORE,"content",topic=topic)
        }) {
    BoxWithConstraints(Modifier.fillMaxSize()) {
        val rail = maxWidth >= LunasSpace.wideBreakpoint
        // Union takes the largest inset on each edge; the content consumes it once for all children.
        val navigationInsets = WindowInsets.systemBars.union(WindowInsets.displayCutout)
        NightBackdrop {
            Scaffold(containerColor = if (LocalLunasDark.current) Color.Transparent else MaterialTheme.colorScheme.background,
                contentColor = MaterialTheme.colorScheme.onBackground,
                contentWindowInsets = if(immersiveSky)WindowInsets(0,0,0,0) else navigationInsets,
                bottomBar = {
                    if (!rail && !immersiveSky) NavigationBar(containerColor = if (LocalLunasDark.current) MaterialTheme.colorScheme.background else MaterialTheme.colorScheme.surface, tonalElevation = 0.dp,
                        windowInsets = navigationInsets.only(WindowInsetsSides.Horizontal + WindowInsetsSides.Bottom)) {
                        Destination.entries.forEach { destination ->
                            NavigationBarItem(selected == destination, { select(destination) },
                                icon = { BadgedBox(badge={if(destination==Destination.SETTINGS && commentState.enabled && commentState.unread>0)Badge {Text(commentState.unread.toString())}}){NavigationSymbol(destination.symbol)} },
                                label = { Text(destination.label, style = MaterialTheme.typography.labelSmall) }, colors = NavigationBarItemDefaults.colors(selectedIconColor = MaterialTheme.colorScheme.primary, selectedTextColor = MaterialTheme.colorScheme.primary, indicatorColor = MaterialTheme.colorScheme.secondaryContainer, unselectedIconColor = MaterialTheme.colorScheme.onSurfaceVariant, unselectedTextColor = MaterialTheme.colorScheme.onSurfaceVariant))
                        }
                    }
                }) { insets ->
                Row(Modifier.fillMaxSize().padding(insets).consumeWindowInsets(insets)) {
                    if (rail && !immersiveSky) NavigationRail(containerColor = if (LocalLunasDark.current) MaterialTheme.colorScheme.background else MaterialTheme.colorScheme.surface) {
                        Destination.entries.forEach { destination ->
                            NavigationRailItem(selected == destination, { select(destination) },
                                icon = { BadgedBox(badge={if(destination==Destination.SETTINGS && commentState.enabled && commentState.unread>0)Badge {Text(commentState.unread.toString())}}){NavigationSymbol(destination.symbol)} }, label = { Text(destination.label) }, colors = NavigationRailItemDefaults.colors(selectedIconColor = MaterialTheme.colorScheme.primary, selectedTextColor = MaterialTheme.colorScheme.primary, indicatorColor = MaterialTheme.colorScheme.secondaryContainer, unselectedIconColor = MaterialTheme.colorScheme.onSurfaceVariant, unselectedTextColor = MaterialTheme.colorScheme.onSurfaceVariant))
                        }
                    }
                    Box(Modifier.weight(1f).fillMaxHeight(), contentAlignment = Alignment.TopCenter) {
                        Column(if(skyMapRoute)Modifier.fillMaxSize() else Modifier.widthIn(max=LunasSpace.maxContent).fillMaxSize()) {
                        if(!immersiveSky)NavigationHeader(observerState.settings.selected,if(selected==Destination.HOME)state.snapshot?.instant else null) {navigate(Destination.SETTINGS)}
                        val headingHost=remember(currentRoute().key){ScreenHeadingHost()}
                        val baseTitle=sectionEntries(selected).firstOrNull {it.page==currentRoute().page}?.title
                            ?: if(selected==Destination.SETTINGS && settingsPage=="comments")"Comentarios y sugerencias" else if(selected in setOf(Destination.EVENTS,Destination.EXPLORE))selected.label else selected.title
                        if(selected!=Destination.HOME && !immersiveSky)ScreenHeadingBar(headingHost.heading?.title ?: baseTitle,headingHost.heading?.back ?: {back()})
                        Box(Modifier.weight(1f).fillMaxWidth()) {
                        CompositionLocalProvider(LocalScreenHeaderProvided provides (selected!=Destination.HOME),LocalScreenHeadingHost provides headingHost) {
                        EditorialTheme {
                        screenStates.SaveableStateProvider(currentRoute().key) {
                        val contentModifier = Modifier.fillMaxSize()
                        if (selected == Destination.HOME) HomeScreen(state, refresh, contentModifier,
                            editorialContent={com.aquellaslunas.app.content.HomeEditorialContent(editorialPlay,{openUpdates()}){a->navigate(Destination.EXPLORE,"content",a.slug)}},
                            configure = { navigate(Destination.SETTINGS) },weather=weatherState,refreshWeather=refreshWeather,
                            openCrater={recommendation->
                                craterInstant=recommendation.instant.toString();craterId=recommendation.main.id;craterRequestId++
                                navigate(Destination.EXPLORE,"moon")
                            },
                            openDay = { sky.date(null); navigate(Destination.EVENTS,"day") },
                            openNight = { night.date(null); navigate(Destination.EVENTS,"night") },
                            openLunarEvents={date->lunarEvents.query(date,30);navigate(Destination.EVENTS,"lunar")},
                            openEclipses={date->eclipses.query(date,date.plusDays(1));navigate(Destination.EVENTS,"eclipses")},
                            openCalendar = { date ->
                                if (date == null) calendar.today() else calendar.select(date)
                                navigate(Destination.EVENTS,"calendar")
                            })
                        else if(selected==Destination.SETTINGS && settingsPage=="comments")com.aquellaslunas.app.comments.CommentsScreen(observerState.settings.selected,state.snapshot?.instant,contentModifier)
                        else if (selected == Destination.SETTINGS) ObserverScreen(observerState,observer,contentModifier,updatesRequest,openComments={navigate(Destination.SETTINGS,"comments")},notificationsRequest=notificationsSettingsRequest) {
                            DataUpdatesSection(weatherState,refreshWeather,content,observerState.settings.selected?.location?.zone ?: java.time.ZoneId.systemDefault())
                        }
                        else if (selected == Destination.ABOUT) aboutState.SaveableStateProvider("about") { AboutScreen(contentModifier, observerState.settings.selected?.location?.zone) }
                        else if(indices && selected in setOf(Destination.EVENTS,Destination.EXPLORE) && currentRoute().page==INDEX_PAGE)
                            SectionIndex(selected,lunarAstronomy!=null,{page->
                                if(selected==Destination.EVENTS && page=="lunar")enterLunarFromMenu()
                                navigate(selected,page)
                            },contentModifier)
                        else if (selected == Destination.EVENTS) Column(contentModifier) {
                            if(!indices)SectionTabs(listOf(SectionTab("day","El cielo hoy"),SectionTab("night","Esta noche"),
                                SectionTab("lunar","Eventos lunares"),SectionTab("eclipses","Eclipses"),
                                SectionTab("calendar","Calendario")),
                                eventPage,{origins=emptyList();if(it=="lunar")enterLunarFromMenu();eventPage=it})
                            if (eventPage == "calendar") CalendarScreen(calendarState, calendar, { navigate(Destination.SETTINGS) },
                                { date -> sky.date(date); navigate(Destination.EVENTS,"day") }, Modifier.weight(1f).fillMaxWidth())
                            else if(eventPage=="eclipses") EclipseScreen(eclipseState,eclipses,{navigate(Destination.SETTINGS)},Modifier.weight(1f).fillMaxWidth(),eclipseCardFocus,eclipseCardFocusToken.toString())
                            else if (eventPage == "lunar") LunarEventsScreen(lunarEventsState, lunarEvents, { navigate(Destination.SETTINGS) }, Modifier.weight(1f).fillMaxWidth(),
                                focusEventId=monthWidgetRequest?.takeIf {it.token==lunarWidgetFocus}?.eventId,
                                focusToken=lunarWidgetFocus,menuEntry=lunarMenuEntry)
                            else if (eventPage == "night") NightScreen(nightState, night, { navigate(Destination.SETTINGS) }, Modifier.weight(1f).fillMaxWidth(),weatherState,refreshWeather,openCrater={recommendation->
                                craterInstant=recommendation.instant.toString();craterId=recommendation.main.id;craterRequestId++
                                navigate(Destination.EXPLORE,"moon")
                            })
                            else SkyScreen(skyState, sky, { navigate(Destination.SETTINGS) }, Modifier.weight(1f).fillMaxWidth(),
                                weather=weatherState,refreshWeather=refreshWeather,
                                openEvents={skyState.date?.let {lunarEvents.query(it,30)};navigate(Destination.EVENTS,"lunar")},
                                openEclipses={skyState.date?.let {eclipses.query(it,it.plusDays(1))};navigate(Destination.EVENTS,"eclipses")})
                        }
                        else if(selected==Destination.EXPLORE) Column(contentModifier) {
                            if(!indices && !immersiveSky)SectionTabs(listOf(SectionTab("sky-map","Mapa del cielo"),SectionTab("planner","Planificador"),SectionTab("photography","Fotografía"),
                                SectionTab("trivias","Trivias"),SectionTab("favorite","Luna de tu fecha favorita"),
                                SectionTab("moon","Luna interactiva",lunarAstronomy!=null),
                                SectionTab("satellites","ISS y Tiangong"),SectionTab("content","Contenidos")),
                                explorePage,{origins=emptyList();articleSlug=null;explorePage=it})
                            if(explorePage=="sky-map") com.aquellaslunas.app.starmap.StarMapScreen(observerState.settings.selected,
                                {navigate(Destination.SETTINGS)},Modifier.weight(1f).fillMaxWidth(),
                                skyMapInstant?.let {com.aquellaslunas.app.starmap.StarMapEntry(skyMapEntryToken,java.time.Instant.parse(it))},requireNotNull(lunarAstronomy),immersiveSky,{skyMapImmersive=it})
                            else if(explorePage=="planner") PlannerScreen(plannerState,planner,{navigate(Destination.SETTINGS)},Modifier.weight(1f).fillMaxWidth())
                            else {
                                if(explorePage=="photography") com.aquellaslunas.app.photography.PhotographyScreen(photographyState,photography,{navigate(Destination.SETTINGS)},Modifier.weight(1f).fillMaxWidth())
                                else if(explorePage=="favorite") com.aquellaslunas.app.favorite.FavoriteMoonScreen(favoriteState,favorite,{navigate(Destination.SETTINGS)},Modifier.weight(1f).fillMaxWidth())
                                else if(explorePage=="satellites") SatelliteScreen(satelliteState,satellites,{navigate(Destination.SETTINGS)},Modifier.weight(1f).fillMaxWidth())
                                else if(explorePage=="trivias") com.aquellaslunas.app.content.TriviaGameScreen(editorialPlay,{openUpdates()},{a->navigate(Destination.EXPLORE,"content",a.slug)},Modifier.weight(1f).fillMaxWidth())
                                else if(explorePage=="content") com.aquellaslunas.app.content.ContentScreen(content,Modifier.weight(1f).fillMaxWidth(),articleSlug,articleEntry,{back()},{openUpdates()},contentTopicId)
                                else if(lunarAstronomy!=null) com.aquellaslunas.app.moon.interactive.InteractiveMoonScreen(
                                    lunarAstronomy,observerState.settings.selected,{navigate(Destination.SETTINGS)},Modifier.weight(1f).fillMaxWidth(),request=craterRequest)
                            }
                        }
                        else Placeholder(selected, contentModifier) { select(Destination.HOME) }
                        }
                        }
                        }
                        }
                        }
                    }
                }
            }
        }
    }
}
}

@Composable private fun Placeholder(destination: Destination, modifier: Modifier, home: () -> Unit) {
    Column(modifier.verticalScroll(rememberScrollState()).padding(LunasSpace.large), verticalArrangement = Arrangement.spacedBy(LunasSpace.large)) {
        Text("Aquellas Lunas", style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.primary)
        LunasCard(Modifier.fillMaxWidth()) {
            SectionTitle(destination.title)
            Text("Esta sección estará disponible en una próxima etapa.")
            SecondaryText("Por ahora podés consultar la Luna y sus horarios en Inicio.")
            LunasButton("Volver a Inicio", home)
        }
    }
}

