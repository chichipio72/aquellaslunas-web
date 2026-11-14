package com.aquellaslunas.app.navigation

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import com.aquellaslunas.app.Destination
import com.aquellaslunas.app.design.*

internal const val INDEX_PAGE="index"
internal data class IndexEntry(val page:String,val title:String,val summary:String,val symbol:Symbol)
internal fun sectionEntries(destination:Destination,moonAvailable:Boolean=true):List<IndexEntry> = when(destination) {
    Destination.EVENTS->listOf(
        IndexEntry("day","El cielo hoy","La Luna, el Sol y sus horarios para tu lugar.",Symbol.SUN),
        IndexEntry("night","El cielo esta noche","Qué observar y hacia dónde mirar.",Symbol.MOON),
        IndexEntry("calendar","Calendario solar y lunar","Explorá los próximos días de un vistazo.",Symbol.CALENDAR),
        IndexEntry("lunar","Eventos lunares","Fases, encuentros y momentos destacados.",Symbol.MOON),
        IndexEntry("eclipses","Eclipses","Fechas y visibilidad desde tu ubicación.",Symbol.EXPLORE))
    Destination.EXPLORE->listOfNotNull(
        IndexEntry("sky-map","Mapa del cielo","Explorá las estrellas visibles sobre el horizonte.",Symbol.EXPLORE),
        IndexEntry("planner","Planificador","Elegí un lugar y un instante para explorar el cielo.",Symbol.WIND_ROSE),
        IndexEntry("photography","Fotografía","Prepará el encuadre de la Luna y sus encuentros.",Symbol.CAMERA),
        IndexEntry("trivias","Trivias","Jugá una partida de seis preguntas sobre el cielo.",Symbol.INFO),
        IndexEntry("favorite","La Luna de tu fecha favorita","Descubrí la Luna de un día especial.",Symbol.CALENDAR),
        if(moonAvailable)IndexEntry("moon","Luna interactiva","Recorré sus paisajes y cráteres.",Symbol.MOON) else null,
        IndexEntry("satellites","ISS y Tiangong","Consultá los pasos de las estaciones espaciales.",Symbol.SATELLITE),
        IndexEntry("content","Contenidos","Lecturas y curiosidades para conocer el cielo.",Symbol.BOOK))
    else->emptyList()
}
@Composable internal fun SectionIndex(destination:Destination,moonAvailable:Boolean,open:(String)->Unit,modifier:Modifier=Modifier) {
    val headerProvided=LocalScreenHeaderProvided.current
    LazyColumn(modifier.fillMaxSize(),contentPadding=PaddingValues(LunasSpace.medium),verticalArrangement=Arrangement.spacedBy(LunasSpace.medium)) {
        if(!headerProvided)item {SectionTitle(destination.label)}
        items(sectionEntries(destination,moonAvailable),key={it.page}) {entry->
            NavigationCard(entry.title,entry.summary,entry.symbol,{open(entry.page)})
        }
    }
}
