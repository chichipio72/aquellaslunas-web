package com.aquellaslunas.astronomy

/** Optional process hook. No Android, logging, clock or collection while no debug sink is installed.
 * Operation names are static call-site literals; never pass dates, observers, target IDs or errors. */
object CalculationDiagnostics {
    enum class Category { MODEL, GLOBAL_SEARCH, TOPOCENTRIC, OBSERVABILITY, SCENE, CACHE }
    interface Sink {
        /** Optional nesting notification for exclusive profiling; no event data. */
        fun started(category: Category, operation: String) {}
        fun isMainThread(): Boolean
        fun record(category: Category, operation: String, elapsedNanos: Long, rangeSeconds: Long?, results: Long?, main: Boolean, failed: Boolean, reused: Boolean?)
    }
    @Volatile var sink: Sink? = null
    fun <T> measure(category: Category, operation: String, rangeSeconds: Long? = null,
                    results: (T)->Long? = { (it as? Collection<*>)?.size?.toLong() ?: if(it==null) 0L else 1L },
                    reused: Boolean? = null, block: ()->T): T {
        val active=sink ?: return block()
        active.started(category,operation)
        val main=active.isMainThread()
        val start=System.nanoTime()
        var failed=true
        var count: Long?=null
        try { val value=block(); failed=false; count=results(value); return value }
        finally { active.record(category,operation,System.nanoTime()-start,rangeSeconds,count,main,failed,reused) }
    }
    fun <K,V:Any> cached(operation: String, values: MutableMap<K,V>, key: K, block: ()->V): V {
        val found=values[key]
        return measure(Category.CACHE,operation,reused=found!=null) { found ?: block().also {values[key]=it} }
    }
}
