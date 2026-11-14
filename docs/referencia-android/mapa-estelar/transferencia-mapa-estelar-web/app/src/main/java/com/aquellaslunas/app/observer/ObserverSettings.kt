package com.aquellaslunas.app.observer

import com.aquellaslunas.app.home.ObserverProfile
import com.aquellaslunas.astronomy.ObserverLocation
import java.time.Instant
import java.time.ZoneId

enum class LocationMode { MANUAL, AUTOMATIC }
enum class VisibilityMode(val label: String) { NAKED_EYE("Simple vista"), TELESCOPE("Con instrumentos");
    fun allows(targetId: String) = this == TELESCOPE || targetId !in setOf("uranus", "neptune")
}

enum class SectionNavigationMode(val label:String) { TABS("Pestañas"), INDEXES("Índices") }

enum class AppearanceMode(val label:String) { SYSTEM("Sistema"), LIGHT("Claro"), DARK("Oscuro") }
data class SavedPlace(val id: String, val profile: ObserverProfile, val manualZone: Boolean = false)

data class ObserverSettings(val mode: LocationMode = LocationMode.MANUAL,
    val manual: ObserverProfile? = null, val automatic: ObserverProfile? = null,
    val appearance:AppearanceMode=AppearanceMode.SYSTEM,
    val places: List<SavedPlace> = emptyList(), val activePlaceId: String? = null,
    val visibility: VisibilityMode = VisibilityMode.NAKED_EYE,
    val sectionNavigation:SectionNavigationMode=SectionNavigationMode.INDEXES,
    val shareDiagnostics:Boolean=false,val commentReplyNotifications:Boolean=false) {
    val selected: ObserverProfile? get() = if (mode == LocationMode.MANUAL) activePlace?.profile ?: manual else automatic
    val activePlace: SavedPlace? get() = places.firstOrNull { it.id == activePlaceId }
    /** An explicit choice for the UI, never an implicit replacement for automatic mode. */
    val manualAlternative: ObserverProfile? get() = (activePlace?.profile ?: manual).takeIf { mode == LocationMode.AUTOMATIC && automatic == null }
}

/** Validation also runs on persisted data; an invalid record never reaches the engine. */
object ObserverInput {
    val zones: List<String> = ZoneId.getAvailableZoneIds().sorted()
    fun coordinate(value:Double):String = String.format(java.util.Locale.ROOT,"%.5f",value)
    fun number(text: String): Double? = text.trim().replace(',', '.').toDoubleOrNull()?.takeIf { it.isFinite() }
    fun validate(name: String, latitude: String, longitude: String, elevation: String, zone: String): String? = when {
        name.trim().isEmpty() || name.trim().length > 80 -> "Ingresá un nombre de 1 a 80 caracteres."
        number(latitude)?.let { it in -90.0..90.0 } != true -> "Latitud: ingresá un valor entre −90 y 90."
        number(longitude)?.let { it in -180.0..180.0 } != true -> "Longitud: ingresá un valor entre −180 y 180."
        number(elevation)?.let { it in -500.0..10000.0 } != true -> "Elevación: ingresá metros sobre el mar entre −500 y 10.000."
        zone !in zones -> "Seleccioná la zona horaria del lugar."
        else -> null
    }
    fun profile(name: String, latitude: String, longitude: String, elevation: String, zone: String): ObserverProfile {
        require(validate(name, latitude, longitude, elevation, zone) == null)
        return ObserverProfile(name.trim(), ObserverLocation(number(latitude)!!, number(longitude)!!, number(elevation)!!, ZoneId.of(zone)))
    }
}

/** Versioned string map keeps Preferences serialization separate from domain validation. */
object ObserverCodec {
    fun encode(settings: ObserverSettings): Map<String, String> = buildMap {
        put("version", "2"); put("mode", settings.mode.name);put("appearance",settings.appearance.name)
        fun record(prefix: String, value: ObserverProfile?) {
            if (value == null) return
            put("$prefix.name", value.name); put("$prefix.lat", value.location.latitudeDegrees.toString())
            put("$prefix.lon", value.location.longitudeDegrees.toString()); put("$prefix.elevation", value.location.elevationMeters.toString())
            put("$prefix.zone", value.location.zone.id)
            value.measuredAt?.let { put("$prefix.time", it.toString()) }
            value.accuracyMeters?.let { put("$prefix.accuracy", it.toString()) }
        }
        record("manual", settings.manual); record("auto", settings.automatic)
        put("visibility", settings.visibility.name)
        put("sectionNavigation",settings.sectionNavigation.name)
        put("shareDiagnostics",settings.shareDiagnostics.toString())
        put("commentReplyNotifications",settings.commentReplyNotifications.toString())
        put("places.count", settings.places.size.toString())
        settings.activePlaceId?.let { put("places.active", it) }
        settings.places.forEachIndexed { i, place ->
            record("place.$i", place.profile)
            put("place.$i.id", place.id); put("place.$i.manualZone", place.manualZone.toString())
        }
    }
    fun decode(values: Map<String, String>): ObserverSettings {
        if (values.isEmpty()) return ObserverSettings()
        require(values["version"] in listOf("1", "2")) { "Unsupported observer preferences" }
        fun record(prefix: String): ObserverProfile? {
            if (values["$prefix.name"] == null) return null
            fun field(key: String) = requireNotNull(values["$prefix.$key"])
            val profile = ObserverInput.profile(field("name"), field("lat"), field("lon"), field("elevation"), field("zone"))
            val accuracy = values["$prefix.accuracy"]?.toFloat()?.also { require(it.isFinite() && it >= 0) }
            return profile.copy(automatic = prefix == "auto", measuredAt = values["$prefix.time"]?.let(Instant::parse), accuracyMeters = accuracy)
        }
        val manual = record("manual")
        val places = if (values["version"] == "1") {
            manual?.let { listOf(SavedPlace("legacy-manual", it, true)) } ?: emptyList()
        } else (0 until (values["places.count"]?.toInt() ?: 0)).map { i ->
            SavedPlace(requireNotNull(values["place.$i.id"]), requireNotNull(record("place.$i")), values["place.$i.manualZone"] == "true")
        }
        require(places.map { it.id }.distinct().size == places.size)
        val active = if (values["version"] == "1") places.firstOrNull()?.id else values["places.active"]
        require(active == null || places.any { it.id == active })
        return ObserverSettings(LocationMode.valueOf(requireNotNull(values["mode"])), manual, record("auto"),
            values["appearance"]?.let {runCatching {AppearanceMode.valueOf(it)}.getOrNull()} ?: AppearanceMode.SYSTEM,
            places, active, values["visibility"]?.let { runCatching { VisibilityMode.valueOf(it) }.getOrNull() } ?: VisibilityMode.NAKED_EYE,
            values["sectionNavigation"]?.let {runCatching {SectionNavigationMode.valueOf(it)}.getOrNull()} ?: SectionNavigationMode.INDEXES,
            shareDiagnostics=values["shareDiagnostics"]=="true",commentReplyNotifications=values["commentReplyNotifications"]=="true")
    }
}
