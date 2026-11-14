package com.aquellaslunas.app.starmap

import kotlin.math.*

/** Illustrative clear sky, linear RGB; no weather, light-pollution or visibility prediction. */
internal data class SkyBackgroundModel(val sun:SkyVector,val moon:SkyVector,val moonFraction:Double) {
    private val day=smooth(-6.0,10.0,sun.altitude)
    private val twilight=smooth(-18.0,-3.0,sun.altitude)*(1-smooth(-2.0,12.0,sun.altitude))
    private val moonLight=.012*moonFraction.pow(2)*smooth(0.0,20.0,moon.altitude)*(1-day)
    fun linear(v:SkyVector):DoubleArray {
        val horizon=(1-v.up.coerceIn(0.0,1.0)).pow(3)
        val toward=((v.dot(sun)+1)/2).coerceIn(0.0,1.0).pow(4)
        val warm=twilight*horizon*toward
        val lunar=moonLight*(.15+.85*max(0.0,v.dot(moon)).pow(8))
        return doubleArrayOf(
            .00015+day*(.018+.32*horizon+.08*toward)+.38*warm+.025*lunar,
            .00025+day*(.12+.32*horizon+.08*toward)+.08*warm+.012*twilight+.035*lunar,
            .0006+day*(.38+.20*horizon+.06*toward)+.025*warm+.045*twilight+.055*lunar)
    }
    fun brightness(v:SkyVector):Double {val c=linear(v);return .2126*c[0]+.7152*c[1]+.0722*c[2]}
    fun starOpacity(v:SkyVector,magnitude:Double):Float {
        // Baseline night stays legible; this is a graphical limiting magnitude only.
        val excess=(brightness(v)-.000254).coerceAtLeast(0.0)
        val limit=6.9-20*excess.pow(.35)
        return (1-smooth(limit-.7,limit+.7,magnitude)).toFloat()
    }
    fun milkyWayOpacity(v:SkyVector):Float = exp(-100*max(0.0,brightness(v)-.000254)).toFloat()
    companion object {
        fun smooth(a:Double,b:Double,x:Double):Double {val t=((x-a)/(b-a)).coerceIn(0.0,1.0);return t*t*(3-2*t)}
        fun from(objects:List<SkyMapObject>):SkyBackgroundModel {
            fun direction(body:SkyMapBody)=objects.firstOrNull {it.body==body}?.horizontal?.let {
                SkyVector.horizontal(it.azimuthDegrees ?: 0.0,it.altitudeDegrees)
            } ?: SkyVector.horizontal(0.0,-90.0)
            return SkyBackgroundModel(direction(SkyMapBody.SUN),direction(SkyMapBody.MOON),
                objects.firstOrNull {it.body==SkyMapBody.MOON}?.illuminatedFraction ?: 0.0)
        }
    }
}

/** Native panorama frame fitted offline, not an assumed Galactic/IAU rotation. */
internal object MilkyWayCoordinates {
    val matrix=doubleArrayOf(-.0019456876302114678,-.8906788429595257,-.4546288739223743,
        .4795513035696569,-.39977471789331054,.7811598569934111,
        -.8775116874117908,-.21649797605891002,.42790403692663065)
    fun uv(x:Double,y:Double,z:Double):Pair<Double,Double> {
        val a=matrix[0]*x+matrix[1]*y+matrix[2]*z
        val b=matrix[3]*x+matrix[4]*y+matrix[5]*z
        val c=matrix[6]*x+matrix[7]*y+matrix[8]*z
        return ((.5-atan2(b,a)/(2*PI)+1)%1) to (acos(c.coerceIn(-1.0,1.0))/PI)
    }
}
