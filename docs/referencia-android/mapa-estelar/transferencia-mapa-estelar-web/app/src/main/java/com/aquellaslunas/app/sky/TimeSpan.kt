package com.aquellaslunas.app.sky

import com.aquellaslunas.astronomy.*
import java.time.*
import kotlin.math.roundToLong

/** Half-open elapsed-time interval, independent of wall-clock discontinuities. */
data class TimeSpan(val start: Instant, val end: Instant) {
    init { require(start < end) }
    val duration: Duration get() = Duration.between(start, end)
    val seconds: Long get() = duration.seconds
    fun instant(fraction: Double): Instant {
        require(fraction.isFinite())
        return start.plusSeconds(((seconds - 1).coerceAtLeast(0) * fraction.coerceIn(0.0, 1.0)).roundToLong())
    }
    fun fraction(instant: Instant): Double = (Duration.between(start, instant).seconds.toDouble() / (seconds - 1).coerceAtLeast(1)).coerceIn(0.0, 1.0)
    operator fun contains(instant: Instant) = instant >= start && instant < end
    fun intersect(other: TimeSpan): TimeSpan? {
        val a = maxOf(start, other.start); val b = minOf(end, other.end)
        return if (a < b) TimeSpan(a, b) else null
    }
}

/** Integrate exact engine crossings; an empty result is distinct from an unknown state. */
object CrossingIntervals {
    fun merge(intervals: List<TimeSpan>): List<TimeSpan> = buildList {
        intervals.sortedBy { it.start }.forEach { next ->
            val previous = lastOrNull()
            if (previous != null && next.start <= previous.end) {
                removeAt(lastIndex); add(TimeSpan(previous.start, maxOf(previous.end, next.end)))
            } else add(next)
        }
    }
    fun above(span: TimeSpan, initial: Boolean, events: List<HorizonEvent>): List<TimeSpan> {
        var on = initial
        var cursor = span.start
        return buildList {
            events.filter { it.instant in span }.sortedBy { it.instant }.forEach {
                if (on && cursor < it.instant) add(TimeSpan(cursor, it.instant))
                cursor = it.instant
                on = it.direction == CrossingDirection.RISING
            }
            if (on && cursor < span.end) add(TimeSpan(cursor, span.end))
        }
    }
    fun complement(span: TimeSpan, intervals: List<TimeSpan>): List<TimeSpan> = buildList {
        var cursor = span.start
        intervals.mapNotNull { it.intersect(span) }.sortedBy { it.start }.forEach {
            if (cursor < it.start) add(TimeSpan(cursor, it.start))
            cursor = maxOf(cursor, it.end)
        }
        if (cursor < span.end) add(TimeSpan(cursor, span.end))
    }
}
