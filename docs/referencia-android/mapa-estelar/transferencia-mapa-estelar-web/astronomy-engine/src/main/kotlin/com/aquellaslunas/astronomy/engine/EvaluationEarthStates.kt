package com.aquellaslunas.astronomy.engine

import io.github.cosinekitty.astronomy.*
import java.time.Instant

/** One evaluation, exact Instant keys, no observer/catalog dependence.
 * Only immutable scalar state is retained: vendor Time has mutable lazy caches and is not shared.
 * A scope is sequential and discarded after its calculation; the bound also limits long queries. */
internal class EvaluationEarthStates(private val capacity:Int=8192) {
    init {require(capacity>0)}
    private data class Earth(val tt:Double,val x:Double,val y:Double,val z:Double,val vx:Double,val vy:Double,val vz:Double) {
        fun at(time:Time)=StateVector(x,y,z,vx,vy,vz,time)
    }
    private val states=object:LinkedHashMap<Instant,Earth>(128,.75f,true) {
        override fun removeEldestEntry(eldest:MutableMap.MutableEntry<Instant,Earth>?)=size>capacity
    }
    internal val size:Int get()=states.size
    fun at(instant:Instant,time:Time):StateVector {
        states[instant]?.takeIf {it.tt==time.tt}?.let {return it.at(time)}
        return baryState(Body.Earth,time).also {states[instant]=Earth(time.tt,it.x,it.y,it.z,it.vx,it.vy,it.vz)}
    }
}
