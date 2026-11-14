package com.aquellaslunas.astronomy.engine

import com.aquellaslunas.astronomy.ObserverLocation
import org.junit.Assert.*
import org.junit.Test
import java.time.Instant
import kotlin.math.*

class FixedEquatorialSkyFrameTest {
    /** Independent spherical formula + Meeus GMST. The adapter uses Astronomy
     * Engine's GAST instead, so permit 0.01 degree nutation/time-model difference;
     * not an assertion of catalog positional accuracy or epoch propagation.
     */
    @Test fun fixedCoordinatesAgreeAcrossSitesDatesAndStarsWithIndependentFormula() {
        val stars=listOf(101.287083 to -16.716111,88.792917 to 7.406944,279.234583 to 38.783611,
            37.95 to 89.2641,0.0 to 0.0,359.99 to -80.0)
        for(site in listOf(ObserverLocation(-34.6,-58.4),ObserverLocation(51.48,0.0),ObserverLocation(35.68,139.65),
            ObserverLocation(90.0,0.0),ObserverLocation(-90.0,0.0),ObserverLocation(0.0,179.9))) {
            for(text in listOf("2000-01-01T12:00:00Z","2026-11-08T03:00:00Z","2026-06-21T18:00:00Z")) {
                val instant=Instant.parse(text)
                val d=(instant.epochSecond-946728000.0)/86400
                val t=d/36525
                val lst=Math.toRadians((280.46061837+360.98564736629*d+.000387933*t*t-t*t*t/38710000+site.longitudeDegrees)%360)
                val lat=Math.toRadians(site.latitudeDegrees)
                val frame=FixedEquatorialSkyFrame(instant,site)
                for((ra,dec) in stars) {
                    val hour=lst-Math.toRadians(ra);val decl=Math.toRadians(dec)
                    val up=sin(lat)*sin(decl)+cos(lat)*cos(decl)*cos(hour)
                    val north=cos(lat)*sin(decl)-sin(lat)*cos(decl)*cos(hour)
                    val east=-cos(decl)*sin(hour)
                    val alt=Math.toDegrees(atan2(up,hypot(north,east)))
                    val az=(Math.toDegrees(atan2(east,north))+360)%360
                    val actual=frame.horizontal(ra,dec)
                    assertEquals("$text $site $ra/$dec",alt,actual.altitudeDegrees,.01)
                    if(abs(alt)<89.0)assertEquals(0.0,((actual.azimuthDegrees!!-az+540)%360)-180,.02)
                }
            }
        }
    }
}
