package com.aquellaslunas.app.starmap

import com.aquellaslunas.astronomy.ObserverLocation
import org.json.JSONObject
import org.junit.Assert.*
import org.junit.Test
import java.io.File
import java.security.MessageDigest
import java.time.Instant
import java.util.zip.GZIPInputStream
import kotlin.math.*

class ConstellationsTest {
    private val root=if(File("src/main/assets").isDirectory)File("..") else File(".")
    private val asset=File(root,"app/src/main/assets/star-map/constellations-modern-v1.json")
    private val text=asset.readText()
    private val data=ConstellationCatalog.decode(text)
    private fun hash(bytes:ByteArray)=MessageDigest.getInstance("SHA-256").digest(bytes).joinToString(""){"%02x".format(it)}
    @Test fun all88FiguresAnd695SegmentsMatchThePinnedSource() {
        val upstream=JSONObject(File(root,"tools/constellations/sources/index.json").readText()).getJSONArray("constellations")
        assertEquals(88,data.figures.size);assertEquals(695,data.figures.sumOf {it.segments.size});assertEquals(710,data.anchors.size)
        for(i in 0 until upstream.length()) {
            val c=upstream.getJSONObject(i);val lines=c.getJSONArray("lines")
            val expected=buildList {for(j in 0 until lines.length()) {val p=lines.getJSONArray(j);for(k in 0 until p.length()-1)add(p.getInt(k) to p.getInt(k+1))}}
            assertEquals(expected,data.figures.single {it.code==c.getString("id").substringAfterLast(' ')}.segments)
        }
        val digest=File(root,"app/src/main/assets/star-map/constellations-modern-v1.sha256").readText().trim()
        assertEquals(digest,hash(asset.readBytes()))
        assertEquals(StarMapCatalog.SHA256,hash(File(root,"app/src/main/assets/star-map/aquellas-lunas-stars-test-v1.sqlite").readBytes()))
        assertEquals("1f2f5ffd6c9e25a7d0dcfdbf1f756e2db03dd3b8ed4ec016a2839b09f6b0fe1e",hash(File(root,"tools/constellations/sources/index.json").readBytes()))
    }
    @Test fun canonicalIdentitiesProxyPositionsAndLatinNamesMatchTheOriginalSnapshot() {
        val snapshot=GZIPInputStream(File(root,"artifacts/star-catalog-test-v1/source-snapshot.json.gz").inputStream()).bufferedReader().use {JSONObject(it.readText())}
        val raw=snapshot.getJSONArray("stars")
        val stars=(0 until raw.length()).map {raw.getJSONObject(it)}.associateBy {it.getLong("astronomy_star_id")}
        assertEquals(708,data.anchors.values.count {it.canonicalId!=null})
        for(a in data.anchors.values.filter {it.canonicalId!=null}) {
            assertTrue(a.canonicalId in stars)
            val rendered=stars.getValue(a.renderId!!)
            assertEquals(rendered.getDouble("ra_deg"),a.ra,0.0);assertEquals(rendered.getDouble("dec_deg"),a.dec,0.0)
        }
        val grouped=data.anchors.values.filter {it.canonicalId!=it.renderId}.associate {it.hip to (it.canonicalId to it.renderId)}
        assertEquals(mapOf(9487 to (33571L to 33572L),71795 to (38072L to 38073L),72105 to (38100L to 38101L)),grouped)
        val cons=snapshot.getJSONArray("constellations")
        val names=(0 until cons.length()).map {cons.getJSONObject(it)}.associate {it.getString("iau_code") to it.getString("name_latin")}
        data.figures.forEach {assertEquals(names[it.code],it.name)}
        val examples=mapOf("Cap" to "Capricornus","Equ" to "Equuleus","Del" to "Delphinus","Aql" to "Aquila",
            "Sge" to "Sagitta","Vul" to "Vulpecula","Ori" to "Orion","Cru" to "Crux")
        examples.forEach {(code,name)->assertEquals(name,data.figures.single {it.code==code}.name)}
        val allLabels=listOf(90.0,-90.0).flatMap {latitude->
            ConstellationGeometry.project(data,Instant.parse("2026-11-08T03:00:00Z"),ObserverLocation(latitude,0.0),
                setOf(SkyMapLayer.CONSTELLATION_NAMES)).single().labels.map {it.second}
        }.toSet()
        assertEquals(88,allLabels.size)
        assertEquals(names.values.toSet(),allLabels)
    }
    @Test fun missingStarsAreGeometryOnlyAndCompleteMonocerosAndCanisMajor() {
        assertEquals(setOf(30665,33165),data.anchors.values.filter {it.canonicalId==null}.map {it.hip}.toSet())
        val mon=data.figures.single {it.code=="Mon"};val cma=data.figures.single {it.code=="CMa"}
        assertTrue(31978 to 30665 in mon.segments)
        assertTrue(33856 to 33165 in cma.segments && 33165 to 31592 in cma.segments)
        assertEquals(96.66336725905,data.anchors.getValue(30665).ra,1e-12)
        assertEquals(-23.92833981107,data.anchors.getValue(33165).dec,1e-12)
        val anchors=JSONObject(text).getJSONArray("anchors")
        for(i in 0 until anchors.length()) {val a=anchors.getJSONObject(i)
            if(a.isNull("canonical_star_id")) {
                assertTrue(a.getBoolean("geometric_only"));assertFalse(a.has("visual_magnitude"));assertTrue(a.isNull("render_star_id"))
                assertTrue(a.getString("epoch").contains("J2000"))
            }
        }
    }
    @Test fun sphericalArcsCrossTheHorizonExactlyAndPassThroughZenith() {
        val a=SkyVector.horizontal(0.0,20.0);val b=SkyVector.horizontal(0.0,-20.0)
        val clipped=ConstellationGeometry.aboveHorizon(a,b)!!
        assertEquals(0.0,clipped.second.up,0.0);assertEquals(1.0,clipped.second.north,1e-12)
        assertTrue(ConstellationGeometry.visibleArc(b,SkyVector.horizontal(80.0,-10.0)).isEmpty())
        val points=ConstellationGeometry.visibleArc(SkyVector.horizontal(0.0,45.0),SkyVector.horizontal(180.0,45.0))
        assertTrue(points.minOf {it.y}<0 && points.maxOf {it.y}>0)
        assertTrue(points.all {abs(it.x)<1e-10})
        val c=SkyVector.horizontal(100.0,30.0)
        val normal=SkyVector(a.north*c.up-a.up*c.north,a.up*c.east-a.east*c.up,a.east*c.north-a.north*c.east).unit()
        val arc=ConstellationGeometry.visibleArc(a,c).map(SkyVector::fromDisk)
        arc.forEach {assertEquals(0.0,it.dot(normal),1e-10)}
        arc.zipWithNext().forEach {(p,q)->assertTrue(Math.toDegrees(acos(p.dot(q).coerceIn(-1.0,1.0)))<=.500001)}
    }
    @Test fun layersAreIndependentAndClipCorrectlyInBothProjectionsAcrossSitesAndTimes() {
        for(site in listOf(ObserverLocation(-34.6,-58.4),ObserverLocation(35.68,139.65),ObserverLocation(51.48,0.0),ObserverLocation(90.0,0.0)))
            for(date in listOf("2026-11-08T03:00:00Z","2026-06-21T18:00:00Z")) {
                val instant=Instant.parse(date)
                val lines=ConstellationGeometry.project(data,instant,site,setOf(SkyMapLayer.CONSTELLATION_FIGURES))
                val names=ConstellationGeometry.project(data,instant,site,setOf(SkyMapLayer.CONSTELLATION_NAMES))
                assertTrue(lines.single().labels.isEmpty());assertTrue(names.single().segments.isEmpty())
                assertTrue(lines.single().segments.isNotEmpty());assertTrue(names.single().labels.isNotEmpty())
                val both=ConstellationGeometry.project(data,instant,site,setOf(SkyMapLayer.CONSTELLATION_FIGURES,SkyMapLayer.CONSTELLATION_NAMES))
                assertEquals(lines+names,both)
                // Reducing the visible stars to zero cannot alter this independent geometry.
                assertTrue(projectMapStars(emptyList(),instant,site).stars.isEmpty())
                assertEquals(lines,ConstellationGeometry.project(data,instant,site,setOf(SkyMapLayer.CONSTELLATION_FIGURES)))
                for(segment in lines.single().segments) {
                    assertTrue(segment.all {hypot(it.x,it.y)<=1.0+1e-10})
                    for(camera in listOf(DirectionalSkyCamera(0.0,0.0),DirectionalSkyCamera(90.0,30.0),DirectionalSkyCamera(180.0,90.0,15.0))) {
                        val p=PerspectiveSkyProjection(camera,.7)
                        segment.zipWithNext().forEach {(a,b)->p.segment(SkyVector.fromDisk(a),SkyVector.fromDisk(b))?.let {(x,y)->
                            listOf(x,y).forEach {assertTrue(abs(it.x)<=1.0+1e-9 && abs(it.y)<=1.0+1e-9)}
                        }}
                    }
                }
                assertTrue(names.single().labels.all {label->label.second in data.figures.map {it.name} &&
                    !label.second.contains(" · ") && hypot(label.first.x,label.first.y)<=1.0+1e-12})
            }
    }
    @Test fun labelPolicySuppressesCollisionsWithoutRelocatingAnchorsAndRevealsThemOnZoom() {
        val first=SkyLabelBox(10f,10f,30f,25f);val crowded=SkyLabelBox(20f,10f,40f,25f)
        val layout=SkyLabelLayout(200f,200f)
        assertTrue(layout.accept(first));assertFalse(layout.accept(crowded))
        val zoomed=SkyLabelLayout(200f,200f)
        assertTrue(zoomed.accept(first));assertTrue(zoomed.accept(SkyLabelBox(50f,10f,70f,25f)))
        assertFalse(zoomed.accept(SkyLabelBox(-1f,0f,20f,20f)))
        assertFalse(SkyLabelLayout(200f,200f,listOf(first)).accept(crowded))
    }
    @Test fun corruptedOrUnmatchedDataIsRejected() {
        val broken=JSONObject(text);broken.getJSONObject("metadata").put("catalog_sha256","wrong")
        assertThrows(IllegalArgumentException::class.java){ConstellationCatalog.decode(broken.toString())}
        val missing=JSONObject(text);missing.getJSONArray("constellations").getJSONObject(0).getJSONArray("segments").getJSONArray(0).put(0,999999)
        assertThrows(IllegalArgumentException::class.java){ConstellationCatalog.decode(missing.toString())}
    }
}
