package com.aquellaslunas.app.starmap

import android.content.Context
import org.json.JSONObject
import com.aquellaslunas.astronomy.ObserverLocation
import com.aquellaslunas.astronomy.engine.FixedEquatorialSkyFrame
import java.security.MessageDigest
import java.time.Instant
import kotlin.math.*

data class ConstellationAnchor(val hip:Int,val canonicalId:Long?,val renderId:Long?,val ra:Double,val dec:Double)
data class ConstellationFigure(val code:String,val name:String,val labelRa:Double,val labelDec:Double,val segments:List<Pair<Int,Int>>)
data class ConstellationData(val anchors:Map<Int,ConstellationAnchor>,val figures:List<ConstellationFigure>)

object ConstellationCatalog {
    const val ASSET="star-map/constellations-modern-v1.json"
    @Volatile private var cached:ConstellationData?=null
    @Synchronized fun load(context:Context):ConstellationData {
        cached?.let {return it}
        val bytes=context.assets.open(ASSET).use {it.readBytes()}
        val expected=context.assets.open(ASSET.replace(".json",".sha256")).bufferedReader().use {it.readText().trim()}
        val hash=MessageDigest.getInstance("SHA-256").digest(bytes).joinToString(""){"%02x".format(it)}
        check(hash==expected) {"Constellation asset checksum mismatch"}
        return decode(bytes.toString(Charsets.UTF_8)).also {cached=it}
    }
    fun decode(text:String):ConstellationData {
        val root=JSONObject(text);val metadata=root.getJSONObject("metadata")
        require(metadata.getString("catalog_sha256")==StarMapCatalog.SHA256)
        require(metadata.getString("version")=="modern-26.3-al-v1" && metadata.getString("license")=="CC-BY-SA-4.0")
        val raw=root.getJSONArray("anchors")
        val anchors=(0 until raw.length()).map {i->val a=raw.getJSONObject(i)
            ConstellationAnchor(a.getInt("hip"),if(a.isNull("canonical_star_id"))null else a.getLong("canonical_star_id"),
                if(a.isNull("render_star_id"))null else a.getLong("render_star_id"),a.getDouble("ra_deg"),a.getDouble("dec_deg"))
        }
        require(anchors.size==710 && anchors.map {it.hip}.toSet().size==710)
        require(anchors.all {it.ra.isFinite() && it.ra in 0.0..<360.0 && it.dec.isFinite() && it.dec in -90.0..90.0})
        require(anchors.filter {it.canonicalId==null}.map {it.hip}.toSet()==setOf(30665,33165))
        require(anchors.all {(it.canonicalId==null)==(it.renderId==null)})
        val map=anchors.associateBy {it.hip};val figures=root.getJSONArray("constellations")
        val result=(0 until figures.length()).map {i->val f=figures.getJSONObject(i);val segments=f.getJSONArray("segments")
            ConstellationFigure(f.getString("iau_code"),f.getString("name_latin"),f.getDouble("label_ra_deg"),f.getDouble("label_dec_deg"),
                (0 until segments.length()).map {j->val s=segments.getJSONArray(j);require(s.length()==2)
                    val a=s.getInt(0);val b=s.getInt(1);require(a!=b && a in map && b in map);a to b})
        }
        require(result.size==88 && result.map {it.code}.toSet().size==88 && result.all {it.name.isNotBlank()})
        val pairs=result.flatMap {it.segments};require(pairs.size==695 && pairs.map {setOf(it.first,it.second)}.toSet().size==695)
        return ConstellationData(map,result)
    }
}

/** Pure scene geometry, independent of the magnitude-filtered visible-star list.
 * Work happens in the same cancellable batch as the other sky references. */
object ConstellationGeometry {
    fun project(data:ConstellationData,instant:Instant,location:ObserverLocation,layers:Set<SkyMapLayer>,check:()->Unit={}):List<SkyMapReference> {
        val sky=FixedEquatorialSkyFrame(instant,location)
        fun horizontal(ra:Double,dec:Double):SkyVector {
            val p=sky.horizontal(ra,dec);return SkyVector.horizontal(p.azimuthDegrees ?: 0.0,p.altitudeDegrees)
        }
        val references=mutableListOf<SkyMapReference>()
        if(SkyMapLayer.CONSTELLATION_FIGURES in layers) {
            val anchors=data.anchors.mapValues {(_,a)->check();horizontal(a.ra,a.dec)}
            val lines=buildList {
                data.figures.forEach {f->f.segments.forEach {(a,b)->
                    check();val arc=visibleArc(anchors.getValue(a),anchors.getValue(b))
                    if(arc.size>=2)add(arc)
                }}
            }
            references+=SkyMapReference(SkyMapLayer.CONSTELLATION_FIGURES,lines)
        }
        if(SkyMapLayer.CONSTELLATION_NAMES in layers) {
            val labels=data.figures.mapNotNull {f->
                check();horizontal(f.labelRa,f.labelDec).disk()?.let {it to f.name}
            }
            references+=SkyMapReference(SkyMapLayer.CONSTELLATION_NAMES,emptyList(),labels)
        }
        check();return references
    }
    /** Clip to the horizon before sampling. Intersection is on the great-circle
     * plane, so no disappearing arcs or below-horizon endpoints in either chart. */
    fun aboveHorizon(a:SkyVector,b:SkyVector):Pair<SkyVector,SkyVector>? {
        if(a.up<0 && b.up<0)return null
        if(a.up>=0 && b.up>=0)return a to b
        val t=a.up/(a.up-b.up);val v=a+(b-a)*t
        val crossing=SkyVector(v.east,v.north,0.0).unit()
        return if(a.up<0)crossing to b else a to crossing
    }
    fun visibleArc(start:SkyVector,end:SkyVector):List<SkyDiskPoint> {
        val (a,b)=aboveHorizon(start,end) ?: return emptyList()
        val angle=acos(a.dot(b).coerceIn(-1.0,1.0))
        val steps=max(1,ceil(Math.toDegrees(angle)/.5).toInt())
        return (0..steps).map {i->
            val t=i.toDouble()/steps
            val v=if(angle<1e-9)a else (a*(sin((1-t)*angle)/sin(angle))+b*(sin(t*angle)/sin(angle))).unit()
            // A numerically tiny negative height at a clipped endpoint is zero.
            SkyDiskProjection.project(v.altitude.coerceAtLeast(0.0),v.azimuth)!!
        }
    }
}
