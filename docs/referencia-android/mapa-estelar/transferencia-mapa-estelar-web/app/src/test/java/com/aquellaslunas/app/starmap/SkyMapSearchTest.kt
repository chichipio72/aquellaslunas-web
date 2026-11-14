package com.aquellaslunas.app.starmap

import com.aquellaslunas.astronomy.ObserverLocation
import com.aquellaslunas.astronomy.engine.FixedEquatorialSkyFrame
import org.junit.Assert.*
import org.junit.Test
import java.io.File
import java.time.Instant
import kotlin.math.abs

class SkyMapSearchTest {
    private val sirius=SkySearchEntry("star:35310","Sirius",SkySearchKind.STAR,
        listOf("HIP 32349","HD 48915","HR 2491","SAO 151881","FK5 257","Alpha Canis Majoris","9 Canis Majoris"),
        MapStar(35310,"Sirius","Can Mayor",101.287,-16.716,-1.46,0.0,1))
    private val orion=SkySearchEntry("constellation:Ori","Orion",SkySearchKind.CONSTELLATION,listOf("Orión","Ori"),constellationCode="Ori")
    @Test fun partialNamesAccentsAndAvailableTypedIdentifiersResolveWithoutInventedAliases() {
        val sun=SkySearchEntry("body:sun","Sol",SkySearchKind.BODY,listOf("Sol"),bodyId="sun")
        val index=SkySearchIndex(listOf(sirius,orion,sun))
        for(q in listOf("sir","HIP32349","HD-48915","HR 2491","SAO151881","FK5 257","alpha canis","9 Canis"))
            assertEquals(sirius,index.search(q).single())
        for(q in listOf("ORIÓN","orion"))assertEquals(orion,index.search(q).single())
        assertEquals(orion,index.search("ori").first()) // Majoris is also a legitimate partial match.
        assertEquals(listOf(sun),index.search(""))
        assertTrue(index.search("Gaia DR3 nonexistent").isEmpty())
        assertEquals(SkySearchKind.CONSTELLATION,index.search("orion").single().kind)
    }
    @Test fun exactAliasRanksBeforePrefixAndSubstringAndResultsAreBounded() {
        fun e(id:String,title:String)=SkySearchEntry(id,title,SkySearchKind.STAR,listOf(title))
        val exact=e("1","Ori");val prefix=e("2","Orion");val substring=e("3","Zeta Orionis")
        assertEquals(listOf(exact,prefix,substring),SkySearchIndex(listOf(substring,prefix,exact)).search("ori"))
        assertEquals(2,SkySearchIndex(listOf(substring,prefix,exact)).search("ori",2).size)
    }
    @Test fun belowHorizonTargetKeepsTrueDirectionAndClampsOnlyTheCamera() {
        val located=locateSkyTarget(sirius,null) {_,_->SkyVector.horizontal(125.0,-25.0)}!!
        assertEquals("Bajo el horizonte",located.horizonText)
        assertEquals(-25.0,located.direction.altitude,1e-10)
        assertNull(located.direction.disk())
        val camera=located.directionalCamera(DirectionalSkyCamera(),.5)
        assertEquals(0.0,camera.altitude,0.0);assertEquals(125.0,camera.azimuth,1e-10)
        assertEquals(1.0,located.center.x*located.center.x+located.center.y*located.center.y,1e-12)
    }
    @Test fun realOrionFigureFramesBothViewsIndependentlyOfStellarMagnitude() {
        val root=if(File("src/main/assets").isDirectory)File("..") else File(".")
        val data=ConstellationCatalog.decode(File(root,"app/src/main/assets/star-map/constellations-modern-v1.json").readText())
        val frame=FixedEquatorialSkyFrame(Instant.parse("2026-11-10T06:00:00Z"),ObserverLocation(-34.6,-58.4))
        fun horizontal(ra:Double,dec:Double)=frame.horizontal(ra,dec).let {SkyVector.horizontal(it.azimuthDegrees ?: 0.0,it.altitudeDegrees)}
        val located=locateSkyTarget(orion,data,::horizontal)!!
        assertEquals(located.totalCount,located.aboveCount)
        val circle=located.circularCamera()
        val direction=located.directionalCamera(DirectionalSkyCamera(),.6)
        val projection=PerspectiveSkyProjection(direction,.6)
        val figure=data.figures.single {it.code=="Ori"}
        for(hip in figure.segments.flatMap {listOf(it.first,it.second)}.distinct()) {
            val anchor=data.anchors.getValue(hip);val vector=horizontal(anchor.ra,anchor.dec)
            val disk=circle.forward(vector.disk()!!)
            assertTrue(abs(disk.x)<=1 && abs(disk.y)<=1)
            assertNotNull(projection.project(vector))
        }
        assertTrue(magnitudeFilteredStars(emptyList(),-1.5).isEmpty())
        assertEquals("Orion",located.entry.title)
    }
}
