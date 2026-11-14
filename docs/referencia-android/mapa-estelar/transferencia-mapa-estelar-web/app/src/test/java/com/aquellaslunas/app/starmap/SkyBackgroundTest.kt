package com.aquellaslunas.app.starmap

import org.junit.Assert.*
import org.junit.Test
import org.json.JSONObject
import java.io.File
import kotlin.math.*

class SkyBackgroundTest {
    private fun model(h:Double,az:Double=90.0,moon:Double=-40.0)=SkyBackgroundModel(
        SkyVector.horizontal(az,h),SkyVector.horizontal(180.0,moon),1.0)
    @Test fun dayTwilightNightAndSolarDirectionRemainContinuous() {
        val east=SkyVector.horizontal(90.0,10.0);val west=SkyVector.horizontal(270.0,10.0)
        assertTrue(model(-4.0).brightness(east)>model(-4.0).brightness(west))
        assertTrue(model(40.0).brightness(east)>model(40.0).brightness(west))
        assertTrue(model(40.0).brightness(east)>100*model(-30.0).brightness(east))
        assertEquals(0f,model(40.0).starOpacity(east,3.0),0f)
        assertTrue(model(-30.0).starOpacity(east,5.0)>.9f)
        for(h in -2000..3000) {
            val a=model(h/100.0);val b=model(h/100.0+.00001)
            for(v in listOf(east,west,SkyVector.horizontal(0.0,90.0))) {
                assertTrue(abs(a.brightness(v)-b.brightness(v))<1e-5)
                assertTrue(a.linear(v).all {it.isFinite() && it>=0})
                assertTrue(a.milkyWayOpacity(v) in 0f..1f)
            }
        }
        assertTrue(model(-30.0,moon=70.0).brightness(SkyVector.horizontal(180.0,70.0))>
            model(-30.0).brightness(SkyVector.horizontal(180.0,70.0)))
    }
    @Test fun deliveredRotationMatchesIndependentHeldOutPhotoStars() {
        val root=if(File("src/main/assets").isDirectory)File("..") else File(".")
        val report=JSONObject(File(root,"app/src/main/assets/star-map/milky-way-registration-v1.json").readText())
        val matrix=report.getJSONArray("equatorialToPanorama")
        for(i in 0..2)for(j in 0..2)assertEquals(matrix.getJSONArray(i).getDouble(j),MilkyWayCoordinates.matrix[i*3+j],1e-15)
        val refs=report.getJSONArray("references");var held=0
        for(i in 0 until refs.length()) {
            val r=refs.getJSONObject(i)
            if(r.getString("role")!="held-out")continue
            held++
            val ra=Math.toRadians(r.getDouble("ra"));val d=Math.toRadians(r.getDouble("dec"))
            val (u,v)=MilkyWayCoordinates.uv(cos(d)*cos(ra),cos(d)*sin(ra),sin(d))
            val observedU=r.getDouble("x")/6000;val observedV=r.getDouble("y")/3000
            val lon=(u-observedU)*2*PI;val lat1=(.5-v)*PI;val lat2=(.5-observedV)*PI
            val error=Math.toDegrees(acos((sin(lat1)*sin(lat2)+cos(lat1)*cos(lat2)*cos(lon)).coerceIn(-1.0,1.0)))
            assertTrue("${r.getString("name")}: $error",error<.35)
            assertEquals(r.getDouble("errorDegrees"),error,1e-8)
        }
        assertEquals(28,held)
    }
    @Test fun panoramaSeamAndPolesStayFinite() {
        for(ra in 0..360 step 3)for(dec in -90..90 step 3) {
            val r=Math.toRadians(ra.toDouble());val d=Math.toRadians(dec.toDouble())
            val (u,v)=MilkyWayCoordinates.uv(cos(d)*cos(r),cos(d)*sin(r),sin(d))
            assertTrue(u in 0.0..1.0 && v in 0.0..1.0)
        }
    }
}
