package com.aquellaslunas.astronomy

import java.time.Instant

/** Exact, immutable support boundaries shared by position and interval validation. */
object CelestialObjectEpochs {
    val planetaryStart:Instant=Instant.parse("1900-01-01T00:00:00Z")
    val planetaryEndExclusive:Instant=Instant.parse("2101-01-01T00:00:00Z")
    val catalogStart:Instant=Instant.parse("1950-01-01T00:00:00Z")
    val catalogEndExclusive:Instant=Instant.parse("2051-01-01T00:00:00Z")
}
