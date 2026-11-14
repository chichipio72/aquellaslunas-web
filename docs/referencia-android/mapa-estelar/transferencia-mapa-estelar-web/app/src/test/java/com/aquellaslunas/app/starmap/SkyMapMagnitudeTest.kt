package com.aquellaslunas.app.starmap

import org.junit.Assert.*
import org.junit.Test

class SkyMapMagnitudeTest {
    @Test fun sqmConversionMatchesPublishedRelationAndCapsTheCatalog() {
        for((sqm,expected) in listOf(18.0 to 3.9680555741943446,20.0 to 5.4942081460882894,21.6 to 6.4348269959105515,22.0 to 6.5)) {
            val estimate=SkyBrightnessEstimate(sqm,"fixture","2026")
            val result=SkyMagnitudeRecommendation.from(estimate)
            assertEquals(expected,result.limit,1e-12)
            assertSame(estimate,result.estimate)
        }
        val fallback=SkyMagnitudeRecommendation.from(null)
        assertEquals(6.5,fallback.limit,0.0);assertNull(fallback.estimate)
    }
    @Test fun manualPreferenceSurvivesNewLocationRecommendationsAndNoDataUntilReset() {
        val manual=SkyMagnitudePreference(3.2)
        val bright=SkyMagnitudeRecommendation.from(SkyBrightnessEstimate(18.0,"fixture","2026"))
        val dark=SkyMagnitudeRecommendation.from(SkyBrightnessEstimate(21.6,"fixture","2026"))
        for(r in listOf(bright,dark,SkyMagnitudeRecommendation.from(null)))assertEquals(3.2,manual.effective(r),0.0)
        assertEquals(dark.limit,SkyMagnitudePreference().effective(dark),0.0)
        assertEquals(6.5,SkyMagnitudePreference().effective(SkyMagnitudeRecommendation.from(null)),0.0)
        assertThrows(IllegalArgumentException::class.java) {SkyMagnitudePreference(Double.NaN)}
        assertThrows(IllegalArgumentException::class.java) {SkyBrightnessEstimate(Double.NaN,"fixture","2026")}
    }
    @Test fun filterIncludesBoundaryAndOnlyTheLocatedExceptionWithoutChangingAppearanceOrInput() {
        fun point(id:Long,mag:Double)=ProjectedMapStar(MapStar(id,"Star $id","Orion",0.0,0.0,mag,.8,1),SkyDiskPoint(0.0,0.0))
        val bright=point(1,-1.46);val boundary=point(2,3.2);val faint=point(3,6.0);val special=point(4,11.01)
        val stars=listOf(bright,boundary,faint)
        assertEquals(listOf(bright,boundary),magnitudeFilteredStars(stars,3.2))
        assertEquals(listOf(bright,boundary,faint),magnitudeFilteredStars(stars,3.2,faint))
        assertEquals(listOf(bright,boundary,special),magnitudeFilteredStars(stars,3.2,special))
        assertSame(faint,magnitudeFilteredStars(stars,3.2,faint).last())
        assertEquals(3,stars.size);assertEquals(6.0,faint.star.magnitude,0.0)
        assertTrue(magnitudeFilteredStars(stars,-1.5).isEmpty())
    }
}
