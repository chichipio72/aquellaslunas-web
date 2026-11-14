package com.aquellaslunas.app.starmap

import com.aquellaslunas.astronomy.*
import com.aquellaslunas.astronomy.engine.*
import com.aquellaslunas.app.observer.VisibilityMode
import com.aquellaslunas.app.moon.PhaseDiskGeometry
import java.time.Instant
import kotlin.math.*

enum class SkyMapBody(val id:String,val label:String,val rgb:Int,val planet:Planet?=null) {
    SUN("sun","Sol",0xFFE09A),MOON("moon","Luna",0xE5E7EA),
    MERCURY("mercury","Mercurio",0xD0C4B4,Planet.MERCURY),VENUS("venus","Venus",0xF5E8C8,Planet.VENUS),
    MARS("mars","Marte",0xE2AC90,Planet.MARS),JUPITER("jupiter","Júpiter",0xE0CFB3,Planet.JUPITER),
    SATURN("saturn","Saturno",0xDBCCAB,Planet.SATURN),URANUS("uranus","Urano",0xB5D4D7,Planet.URANUS),
    NEPTUNE("neptune","Neptuno",0xAEBFDC,Planet.NEPTUNE)
}

data class SkyMapObject(val body:SkyMapBody,val horizontal:HorizontalCoordinates,val disk:SkyDiskPoint?,
    val magnitude:Double,val distanceKm:Double,val diameterDegrees:Double,val illuminatedFraction:Double?=null,
    val lunarLimb:List<SkyDiskPoint> = emptyList(),val lunarLightAngle:Double?=null) {
    val radiusDp:Float get()=when(body) {
        SkyMapBody.SUN->7f;SkyMapBody.MOON->7.5f
        else->(1.25+1.75*((7-magnitude)/12).coerceIn(0.0,1.0)).toFloat()
    }
    val alpha:Float get()=if(body.planet==null)1f else (.5+.5*((8-magnitude)/13).coerceIn(0.0,1.0)).toFloat()
}

enum class SkyMapLayer(val label:String,val rgb:Int) {
    HORIZONTAL("Cuadrícula horizontal",0x718B92),EQUATORIAL("Cuadrícula ecuatorial",0x8C849D),
    EQUATOR("Ecuador celeste",0x6CADA5),ECLIPTIC("Eclíptica",0xB59C69),MERIDIAN("Meridiano local",0xA17E83),
    CONSTELLATION_FIGURES("Figuras de constelaciones",0x8197AC),CONSTELLATION_NAMES("Nombres de constelaciones",0xA2B4C6)
}
data class SkyMapReference(val layer:SkyMapLayer,val segments:List<List<SkyDiskPoint>>,
    val labels:List<Pair<SkyDiskPoint,String>> = emptyList())
data class SkyMapOverlay(val instant:Instant,val location:ObserverLocation,val objects:List<SkyMapObject>,
    val references:List<SkyMapReference>) {
    fun allowed(mode:VisibilityMode)=objects.filter {mode.allows(it.body.id)}
}

/** One local calculation scope, shared source engines; no mutable global star slots. */
class SkyMapObjects(private val astronomy:Astronomy,private val objects:ObjectEphemeris=ObjectAstronomyEngine()) {
    fun load(instant:Instant,location:ObserverLocation,layers:Set<SkyMapLayer>,check:()->Unit={}):SkyMapOverlay {
        val sky=FixedEquatorialSkyFrame(instant,location)
        val references=SkyMapReferenceFrame(instant)
        val evaluation=objects.forEvaluation()
        val bodies=SkyMapBody.entries.map {body->
            check()
            val planet=body.planet
            if(planet!=null) {
                val p=evaluation.position(CelestialTarget.Planetary(planet),instant,location)
                SkyMapObject(body,p.geometricHorizon,project(p.geometricHorizon),references.magnitude(planet),
                    checkNotNull(p.topocentricDistanceKm),checkNotNull(p.topocentricAngularDiameterDegrees))
            } else {
                val kind=if(body==SkyMapBody.SUN)CelestialBody.SUN else CelestialBody.MOON
                val p=astronomy.position(kind,instant,location,AtmosphericRefraction.NONE)
                val appearance=if(kind==CelestialBody.MOON)astronomy.lunarAppearance(instant,location) else null
                val angle=appearance?.brightLimbPositionAngleDegrees?.let {pa->lunarLightAngle(p.topocentric,pa,sky)}
                SkyMapObject(body,p.geometricHorizon,project(p.geometricHorizon),references.magnitude(kind),
                    p.topocentricDistanceKm,p.topocentricAngularDiameterDegrees,appearance?.illuminatedFraction,
                    appearance?.let {lunarLimb(it.illuminatedFraction,angle ?: 0.0)}.orEmpty(),angle)
            }
        }
        val lines=layers.filter {it.ordinal<5}.map {layer->
            check()
            val segments=mutableListOf<List<SkyDiskPoint>>()
            val labels=mutableListOf<Pair<SkyDiskPoint,String>>()
            fun line(values:List<HorizontalCoordinates>) {segments+=visibleSegments(values)}
            fun eq(ra:Double,dec:Double)=sky.horizontal((ra%360+360)%360,dec)
            when(layer) {
                SkyMapLayer.HORIZONTAL->{
                    for(h in listOf(15,30,45,60,75)) {
                        line((0..360).map {HorizontalCoordinates(h.toDouble(),it.toDouble())})
                        project(HorizontalCoordinates(h.toDouble(),45.0))?.let {labels+=it to "$h°"}
                    }
                    for(a in 0 until 360 step 30)line((0..90).map {HorizontalCoordinates(it.toDouble(),a.toDouble())})
                    for(a in listOf(30,120,210,300))project(HorizontalCoordinates(4.0,a.toDouble()))?.let {labels+=it to "$a°"}
                }
                SkyMapLayer.EQUATORIAL->{
                    for(d in listOf(-60,-30,0,30,60))line((0..360).map {eq(it.toDouble(),d.toDouble())})
                    for(ra in 0 until 360 step 30) {
                        line((-90..90).map {eq(ra.toDouble(),it.toDouble())})
                        if(ra%60==0)project(eq(ra.toDouble(),0.0))?.let {labels+=it to "${ra/15}h"}
                    }
                    for(d in listOf(-60,-30,30,60))project(eq(0.0,d.toDouble()))?.let {labels+=it to "${if(d>0)"+" else ""}$d°"}
                }
                SkyMapLayer.EQUATOR->line((0..360).map {eq(it.toDouble(),0.0)})
                SkyMapLayer.ECLIPTIC->line((0..360).map {
                    val p=references.eclipticEquatorial(it.toDouble());eq(p.rightAscensionHours*15,p.declinationDegrees)
                })
                SkyMapLayer.MERIDIAN->{
                    line((0..90).map {HorizontalCoordinates(it.toDouble(),0.0)})
                    line((90 downTo 0).map {HorizontalCoordinates(it.toDouble(),180.0)})
                }
                SkyMapLayer.CONSTELLATION_FIGURES,SkyMapLayer.CONSTELLATION_NAMES->error("Separate constellation data")
            }
            check()
            SkyMapReference(layer,segments,labels)
        }
        check()
        return SkyMapOverlay(instant,location,bodies,lines)
    }
    companion object {
        fun project(horizontal:HorizontalCoordinates)=SkyDiskProjection.project(horizontal.altitudeDegrees,horizontal.azimuthDegrees ?: 0.0)
        private fun extendedProjection(h:HorizontalCoordinates):SkyDiskPoint {
            val r=(90-h.altitudeDegrees)/90;val a=Math.toRadians(h.azimuthDegrees ?: 0.0)
            return SkyDiskPoint(-r*sin(a),-r*cos(a))
        }
        /** Derivative of the actual sky projection along the topocentric PA.
         * Handles the changing chart tangent orientation, including near zenith.
         */
        fun lunarLightAngle(eq:EquatorialCoordinates,paDegrees:Double,sky:FixedEquatorialSkyFrame):Double {
            val ra=Math.toRadians(eq.rightAscensionHours*15);val dec=Math.toRadians(eq.declinationDegrees)
            val pa=Math.toRadians(paDegrees);val step=1e-5
            val u=doubleArrayOf(cos(dec)*cos(ra),cos(dec)*sin(ra),sin(dec))
            val n=doubleArrayOf(-sin(dec)*cos(ra),-sin(dec)*sin(ra),cos(dec))
            val e=doubleArrayOf(-sin(ra),cos(ra),0.0)
            val v=DoubleArray(3) {u[it]*cos(step)+(n[it]*cos(pa)+e[it]*sin(pa))*sin(step)}
            val p=extendedProjection(sky.horizontal(eq.rightAscensionHours*15,eq.declinationDegrees))
            val q=extendedProjection(sky.horizontal((Math.toDegrees(atan2(v[1],v[0]))+360)%360,Math.toDegrees(atan2(v[2],hypot(v[0],v[1])))))
            return atan2(q.y-p.y,q.x-p.x)
        }
        fun lunarLimb(fraction:Double,angle:Double):List<SkyDiskPoint> {
            val raw=(0..96).map {i->val y=-1+2.0*i/96;SkyDiskPoint(PhaseDiskGeometry.limbX(y),y)} +
                (96 downTo 0).map {i->val y=-1+2.0*i/96;SkyDiskPoint(PhaseDiskGeometry.terminatorX(y,fraction),y)}
            return raw.map {SkyDiskPoint(it.x*cos(angle)-it.y*sin(angle),it.x*sin(angle)+it.y*cos(angle))}
        }
        /** Break at the horizon; never connect invisible arcs across the disk. */
        fun visibleSegments(samples:List<HorizontalCoordinates>):List<List<SkyDiskPoint>> {
            val result=mutableListOf<List<SkyDiskPoint>>();var run=mutableListOf<SkyDiskPoint>()
            samples.forEach {h->
                val p=project(h)
                if(p==null) {if(run.size>1)result+=run;run=mutableListOf()}
                else {run+=p}
            }
            if(run.size>1)result+=run
            return result
        }
    }
}
