package com.aquellaslunas.app.starmap

import android.content.Context
import com.aquellaslunas.astronomy.ObserverLocation
import kotlin.math.*

/** Zenith sky brightness only, not upward satellite radiance, weather or moonlight. */
data class SkyBrightnessEstimate(val sqm:Double,val source:String,val epoch:String) {
    init {require(sqm.isFinite() && sqm in 0.0..30.0 && source.isNotBlank() && epoch.isNotBlank())}
}
fun interface SkyBrightnessSource {fun estimate(location:ObserverLocation):SkyBrightnessEstimate?}
object UnconfiguredSkyBrightnessSource:SkyBrightnessSource {override fun estimate(location:ObserverLocation):SkyBrightnessEstimate?=null}

data class SkyMagnitudeRecommendation(val limit:Double,val estimate:SkyBrightnessEstimate?) {
    companion object {
        const val MINIMUM= -1.5
        const val MAXIMUM=6.5
        fun from(estimate:SkyBrightnessEstimate?):SkyMagnitudeRecommendation {
            // Approximate MPSAS -> NELM relation published in Unihedron's manual,
            // eq. 2.3. This is not a calibrated observing guarantee.
            val nelm=estimate?.let {7.93-5*log10(10.0.pow(4.316-it.sqm/5)+1)} ?: MAXIMUM
            return SkyMagnitudeRecommendation(nelm.coerceIn(MINIMUM,MAXIMUM),estimate)
        }
    }
}
data class SkyMagnitudePreference(val manual:Double?=null) {
    init {require(manual==null || manual.isFinite() && manual in SkyMagnitudeRecommendation.MINIMUM..SkyMagnitudeRecommendation.MAXIMUM)}
    fun effective(recommendation:SkyMagnitudeRecommendation)=manual ?: recommendation.limit
}
internal class SkyMagnitudeStore(context:Context) {
    private val prefs=context.applicationContext.getSharedPreferences("sky_map_magnitude_v1",Context.MODE_PRIVATE)
    fun load():SkyMagnitudePreference {
        val n=prefs.getString("manual",null)?.toDoubleOrNull()
        return SkyMagnitudePreference(n?.takeIf {it.isFinite() && it in -1.5..6.5})
    }
    fun save(value:SkyMagnitudePreference) {
        prefs.edit().apply {if(value.manual==null)remove("manual") else putString("manual",value.manual.toString())}.apply()
    }
}

fun magnitudeFilteredStars(stars:List<ProjectedMapStar>,limit:Double,pin:ProjectedMapStar?=null):List<ProjectedMapStar> {
    val filtered=stars.filter {it.star.magnitude<=limit || it.star.id==pin?.star?.id}
    return if(pin!=null && filtered.none {it.star.id==pin.star.id})filtered+pin else filtered
}
