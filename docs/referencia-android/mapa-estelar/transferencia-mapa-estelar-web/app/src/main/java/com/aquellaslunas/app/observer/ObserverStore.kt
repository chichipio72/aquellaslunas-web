package com.aquellaslunas.app.observer

import android.content.Context
import androidx.datastore.core.DataStore
import androidx.datastore.preferences.core.*
import androidx.datastore.preferences.preferencesDataStore
import com.aquellaslunas.app.home.ObserverProfile
import kotlinx.coroutines.flow.map

private val Context.observerDataStore by preferencesDataStore(name = "observer")

/** One application-scoped DataStore, also accessible to future workers/widgets in this process. */
class ObserverStore(private val store: DataStore<Preferences>, private val locationChanged: () -> Unit = {},private val visibilityChanged:()->Unit={},private val appearanceChanged:(AppearanceMode)->Unit={}) {
    constructor(context: Context) : this(context.applicationContext.observerDataStore,
        {
            com.aquellaslunas.app.notifications.ReminderMaintenanceWorker.recover(context.applicationContext)
            com.aquellaslunas.app.widget.MoonWidget.request(context.applicationContext)
            com.aquellaslunas.app.widget.MonthlyMoonWidget.request(context.applicationContext)
            com.aquellaslunas.app.widget.SolarLunarWidget.request(context.applicationContext)
        },{com.aquellaslunas.app.widget.MonthlyMoonWidget.request(context.applicationContext)},
        {com.aquellaslunas.app.widget.CalendarWidgetAppearance.changed(context.applicationContext,it)})
    val settings = store.data.map { decode(it) }
    private fun decode(preferences: Preferences) = ObserverCodec.decode(preferences.asMap().mapKeys { it.key.name }.mapValues { it.value as String })
    suspend fun save(profile: ObserverProfile, id: String? = null, manualZone: Boolean = false) {
        store.edit { preferences ->
            val current = decode(preferences)
            val next = if (profile.automatic) current.copy(mode = LocationMode.AUTOMATIC, automatic = profile)
                else {
                    require(id == null || current.places.any { it.id == id })
                    val place = SavedPlace(id ?: java.util.UUID.randomUUID().toString(), profile, manualZone)
                    current.copy(mode = LocationMode.MANUAL, manual = null,
                        places = if (id == null) current.places + place else current.places.map { if (it.id == id) place else it },
                        activePlaceId = place.id)
                }
            write(preferences, next)
        }
        locationChanged()
    }
    suspend fun select(mode: LocationMode) {
        store.edit { write(it, decode(it).copy(mode = mode)) }
        locationChanged()
    }
    suspend fun selectPlace(id: String) {
        store.edit {
            val current = decode(it)
            require(current.places.any { place -> place.id == id })
            write(it, current.copy(mode = LocationMode.MANUAL, activePlaceId = id, manual = null))
        }
        locationChanged()
    }
    suspend fun deletePlace(id: String) {
        store.edit {
            val current = decode(it)
            val remaining = current.places.filterNot { place -> place.id == id }
            write(it, current.copy(places = remaining, manual = null,
                activePlaceId = if (current.activePlaceId == id) remaining.firstOrNull()?.id else current.activePlaceId))
        }
        locationChanged()
    }
    suspend fun visibility(mode: VisibilityMode) { store.edit { write(it, decode(it).copy(visibility = mode)) }; visibilityChanged() }
    suspend fun sectionNavigation(mode:SectionNavigationMode) {store.edit {write(it,decode(it).copy(sectionNavigation=mode))}}
    suspend fun appearance(mode:AppearanceMode) {store.edit {write(it,decode(it).copy(appearance=mode))};appearanceChanged(mode)}
    suspend fun shareDiagnostics(enabled:Boolean) {store.edit {write(it,decode(it).copy(shareDiagnostics=enabled))}}
    suspend fun commentReplyNotifications(enabled:Boolean) {store.edit {write(it,decode(it).copy(commentReplyNotifications=enabled))}}
    private fun write(preferences: MutablePreferences, settings: ObserverSettings) {
        preferences.clear()
        ObserverCodec.encode(settings).forEach { (key, value) -> preferences[stringPreferencesKey(key)] = value }
    }
}
