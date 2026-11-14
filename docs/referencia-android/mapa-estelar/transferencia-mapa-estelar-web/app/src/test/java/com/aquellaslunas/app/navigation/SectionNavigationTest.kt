package com.aquellaslunas.app.navigation

import com.aquellaslunas.app.Destination
import com.aquellaslunas.app.observer.*
import com.aquellaslunas.app.home.ObserverProfile
import com.aquellaslunas.astronomy.ObserverLocation
import org.junit.Assert.*
import org.junit.Test
import java.time.ZoneId

class SectionNavigationTest {
    @Test fun oldPreferencesDefaultToIndexesAndExplicitModesPreserveAllOtherFields() {
        val profile=ObserverProfile("Casa",ObserverLocation(-34.6,-58.4,zone=ZoneId.of("America/Argentina/Buenos_Aires")))
        val original=ObserverSettings(places=listOf(SavedPlace("home",profile,true)),activePlaceId="home",appearance=AppearanceMode.DARK,visibility=VisibilityMode.TELESCOPE)
        assertEquals(SectionNavigationMode.INDEXES,ObserverCodec.decode(ObserverCodec.encode(original)-"sectionNavigation").sectionNavigation)
        SectionNavigationMode.entries.forEach {mode->
            val restored=ObserverCodec.decode(ObserverCodec.encode(original.copy(sectionNavigation=mode)))
            assertEquals(original.copy(sectionNavigation=mode),restored)
            assertEquals(profile,restored.selected)
        }
    }
    @Test fun indicesUseTheExistingScreenRoutesAndContextualReturnStack() {
        val index=AppRoute(Destination.EXPLORE,INDEX_PAGE)
        val tool=AppRoute.planner
        val history=contextualOrigins(emptyList(),index,tool)
        assertEquals(index,AppRoute.restore(history.last()))
        val home=AppRoute(Destination.HOME)
        assertEquals(home,AppRoute.restore(contextualOrigins(emptyList(),home,tool).last()))
        assertEquals(listOf("day","night","calendar","lunar","eclipses"),sectionEntries(Destination.EVENTS).map {it.page})
        assertEquals(8,sectionEntries(Destination.EXPLORE).size)
        assertTrue(sectionEntries(Destination.EXPLORE).any {it.page=="sky-map" && it.title=="Mapa del cielo"})
        assertTrue(sectionEntries(Destination.EXPLORE,false).none {it.page=="moon"})
    }
}
