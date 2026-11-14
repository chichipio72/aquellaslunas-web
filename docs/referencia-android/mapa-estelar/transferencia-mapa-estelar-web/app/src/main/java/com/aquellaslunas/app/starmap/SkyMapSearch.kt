package com.aquellaslunas.app.starmap

import java.text.Normalizer
import java.util.Locale
import kotlin.math.*

enum class SkySearchKind(val label:String) { STAR("Estrella"),CONSTELLATION("Constelación"),BODY("Astro") }
data class SkySearchEntry(val key:String,val title:String,val kind:SkySearchKind,val aliases:List<String>,
    val star:MapStar?=null,val constellationCode:String?=null,val bodyId:String?=null) {
    val terms=aliases.plus(title).map(::normalizeSkySearch).distinct()
}
fun normalizeSkySearch(value:String):String = Normalizer.normalize(value,Normalizer.Form.NFD)
    .replace(Regex("\\p{M}+"),"").lowercase(Locale.ROOT).filter {it.isLetterOrDigit()}

class SkySearchIndex(val entries:List<SkySearchEntry>) {
    fun search(query:String,limit:Int=40):List<SkySearchEntry> {
        val q=normalizeSkySearch(query)
        if(q.isEmpty())return entries.filter {it.kind==SkySearchKind.BODY}
        return entries.asSequence().filter {e->e.terms.any {q in it}}
            .sortedWith(compareBy<SkySearchEntry> {e->when {q in e.terms->0;e.terms.any {it.startsWith(q)}->1;else->2}}
                .thenBy {it.title}.thenBy {it.key}).take(limit).toList()
    }
}

data class LocatedSkyTarget(val entry:SkySearchEntry,val direction:SkyVector,val aboveCount:Int,val totalCount:Int,
    val angularRadius:Double,val diskRadius:Double) {
    val center:SkyDiskPoint get()=checkNotNull(SkyDiskProjection.project(direction.altitude.coerceAtLeast(0.0),direction.azimuth))
    val horizonText get()=when {aboveCount==0->"Bajo el horizonte";aboveCount<totalCount->"Parcialmente sobre el horizonte";else->"Sobre el horizonte"}
    fun circularCamera():SkyMapViewport {
        val zoom=(.82/diskRadius.coerceAtLeast(.06)).coerceIn(1.0,12.0)
        return if(zoom<=1)SkyMapViewport() else SkyMapViewport(zoom,-center.x*zoom,-center.y*zoom)
    }
    fun directionalCamera(previous:DirectionalSkyCamera,aspect:Double):DirectionalSkyCamera {
        // Conservative angular cap; adapt horizontal fit to portrait aspect.
        val radius=Math.toRadians(angularRadius.coerceAtMost(89.0))
        val fov=Math.toDegrees(2*atan(tan(radius)/min(1.0,aspect)))*1.12+4
        return previous.aim(direction).copy(verticalFov=fov.coerceIn(15.0,100.0))
    }
}

/** Shares the fixed-coordinate map frame; no propagation or catalog changes. */
fun locateSkyTarget(entry:SkySearchEntry,data:ConstellationData?,horizontal:(Double,Double)->SkyVector):LocatedSkyTarget? {
    val vectors=when(entry.kind) {
        SkySearchKind.STAR->entry.star?.let {listOf(horizontal(it.raDegrees,it.decDegrees))} ?: return null
        SkySearchKind.CONSTELLATION->{
            val f=data?.figures?.firstOrNull {it.code==entry.constellationCode} ?: return null
            f.segments.flatMap {listOf(it.first,it.second)}.distinct().map {hip->data.anchors.getValue(hip).let {horizontal(it.ra,it.dec)}}
        }
        SkySearchKind.BODY->return null
    }
    if(vectors.isEmpty())return null
    val sum=vectors.reduce {a,b->a+b}
    val center=if(sum.dot(sum)<1e-10)vectors.first() else sum.unit()
    val radius=vectors.maxOf {Math.toDegrees(acos(center.dot(it).coerceIn(-1.0,1.0)))}
    val centerDisk=checkNotNull(SkyDiskProjection.project(center.altitude.coerceAtLeast(0.0),center.azimuth))
    val diskRadius=vectors.mapNotNull {it.disk()}.maxOfOrNull {hypot(it.x-centerDisk.x,it.y-centerDisk.y)} ?: 1.0
    return LocatedSkyTarget(entry,center,vectors.count {it.up>=0},vectors.size,radius,diskRadius)
}
