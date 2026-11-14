package com.aquellaslunas.app.starmap

import kotlin.math.*

/** Local east/north/up vector; independent of input devices and astronomy engines. */
data class SkyVector(val east:Double,val north:Double,val up:Double) {
    operator fun plus(v:SkyVector)=SkyVector(east+v.east,north+v.north,up+v.up)
    operator fun minus(v:SkyVector)=SkyVector(east-v.east,north-v.north,up-v.up)
    operator fun times(k:Double)=SkyVector(east*k,north*k,up*k)
    fun dot(v:SkyVector)=east*v.east+north*v.north+up*v.up
    fun unit()=this*(1/sqrt(dot(this)))
    val azimuth get()=(Math.toDegrees(atan2(east,north))+360)%360
    val altitude get()=Math.toDegrees(atan2(up,hypot(east,north)))
    fun disk()=SkyDiskProjection.project(altitude,azimuth)
    companion object {
        fun horizontal(azimuth:Double,altitude:Double):SkyVector {
            val a=Math.toRadians(azimuth);val h=Math.toRadians(altitude)
            return SkyVector(cos(h)*sin(a),cos(h)*cos(a),sin(h))
        }
        /** Also accepts a tiny step beyond the horizon for tangent derivatives. */
        fun fromDisk(p:SkyDiskPoint)=horizontal(Math.toDegrees(atan2(-p.x,-p.y)),90-90*hypot(p.x,p.y))
    }
}

/** Orthonormal camera pose. A future sensor adapter can supply this basis without
 * changing the projection, scene data, hit testing, or drawing code. */
data class SkyCameraPose(val forward:SkyVector,val right:SkyVector,val up:SkyVector)

data class DirectionalSkyCamera(val azimuth:Double=0.0,val altitude:Double=30.0,val verticalFov:Double=60.0) {
    init {require(azimuth.isFinite() && altitude in 0.0..90.0 && verticalFov in 15.0..100.0)}
    val pose:SkyCameraPose get() {
        val a=Math.toRadians(azimuth);val h=Math.toRadians(altitude)
        return SkyCameraPose(SkyVector.horizontal(azimuth,altitude),SkyVector(cos(a),-sin(a),0.0),
            SkyVector(-sin(h)*sin(a),-sin(h)*cos(a),cos(h)))
    }
    fun aim(direction:SkyVector)=copy(azimuth=direction.azimuth,altitude=direction.altitude.coerceIn(0.0,90.0))
    /** Direct manipulation: the sky follows the finger; no gesture roll. */
    fun gesture(dx:Double,dy:Double,width:Double,height:Double,scale:Double):DirectionalSkyCamera {
        require(width>0 && height>0 && scale.isFinite() && scale>0)
        val tangent=tan(Math.toRadians(verticalFov/2))
        val turn=Math.toDegrees(atan(2*dx*tangent/height))
        val tilt=Math.toDegrees(atan(2*dy*tangent/height))
        return DirectionalSkyCamera((azimuth-turn+3600)%360,(altitude+tilt).coerceIn(0.0,90.0),
            Math.toDegrees(2*atan(tangent/scale)).coerceIn(15.0,100.0))
    }
    companion object {
        fun fromCircular(view:SkyMapViewport,previous:DirectionalSkyCamera)=
            if(view.zoom==1.0)previous else previous.aim(SkyVector.fromDisk(view.inverse(SkyDiskPoint(0.0,0.0))))
        fun toCircular(camera:DirectionalSkyCamera,previous:SkyMapViewport):SkyMapViewport {
            val point=checkNotNull(camera.pose.forward.disk());val zoom=max(2.0,previous.zoom)
            return SkyMapViewport(zoom,-point.x*zoom,-point.y*zoom)
        }
    }
}

/** Rectilinear perspective, vertical FOV, normalized screen x/y in [-1,+1].
 * All reference segments are clipped to the actual 3D frustum before dividing;
 * no connecting the front and back hemispheres across an invisible interval. */
class PerspectiveSkyProjection(val pose:SkyCameraPose,val verticalFov:Double,val aspect:Double) {
    constructor(camera:DirectionalSkyCamera,aspect:Double):this(camera.pose,camera.verticalFov,aspect)
    private val ty=tan(Math.toRadians(verticalFov/2))
    private val tx=ty*aspect
    init {require(aspect.isFinite() && aspect>0 && verticalFov in 15.0..100.0)}
    private fun camera(v:SkyVector)=SkyVector(v.dot(pose.right),v.dot(pose.up),v.dot(pose.forward))
    private fun divide(p:SkyVector)=SkyDiskPoint(p.east/(p.up*tx),-p.north/(p.up*ty))
    fun project(v:SkyVector):SkyDiskPoint?=camera(v).takeIf {it.up>1e-6}?.let(::divide)
    fun ray(p:SkyDiskPoint)=(pose.forward+pose.right*(p.x*tx)-pose.up*(p.y*ty)).unit()
    fun skyPolygon():List<SkyDiskPoint> {
        fun height(p:SkyDiskPoint)=(pose.forward+pose.right*(p.x*tx)-pose.up*(p.y*ty)).up
        val corners=listOf(SkyDiskPoint(-1.0,-1.0),SkyDiskPoint(1.0,-1.0),SkyDiskPoint(1.0,1.0),SkyDiskPoint(-1.0,1.0))
        return buildList {
            corners.indices.forEach {i->
                val a=corners[i];val b=corners[(i+1)%4];val u=height(a);val v=height(b)
                if(u>=0)add(a)
                if((u>=0)!=(v>=0)) {val t=u/(u-v);add(SkyDiskPoint(a.x+(b.x-a.x)*t,a.y+(b.y-a.y)*t))}
            }
        }
    }
    fun segment(a:SkyVector,b:SkyVector):Pair<SkyDiskPoint,SkyDiskPoint>? {
        val p=camera(a);val q=camera(b);val delta=q-p
        var lo=0.0;var hi=1.0
        val planes=listOf<(SkyVector)->Double>({it.up-1e-6},{it.up*tx-it.east},{it.up*tx+it.east},
            {it.up*ty-it.north},{it.up*ty+it.north})
        for(plane in planes) {
            val u=plane(p);val v=plane(q)
            if(u<0 && v<0)return null
            if(u<0)lo=max(lo,u/(u-v))
            if(v<0)hi=min(hi,u/(u-v))
        }
        if(lo>hi)return null
        return divide(p+delta*lo) to divide(p+delta*hi)
    }
    /** Reproject the circular chart's illuminated-limb tangent, not its angle. */
    fun lunarAngle(obj:SkyMapObject):Double? {
        val p=obj.disk ?: return null;val angle=obj.lunarLightAngle ?: return null
        val a=project(SkyVector.fromDisk(p)) ?: return null
        val q=SkyDiskPoint(p.x+cos(angle)*1e-5,p.y+sin(angle)*1e-5)
        val b=project(SkyVector.fromDisk(q)) ?: return null
        return atan2((b.y-a.y),(b.x-a.x)*aspect)
    }
}
