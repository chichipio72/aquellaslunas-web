package com.aquellaslunas.app.starmap

import android.content.Context
import android.database.sqlite.SQLiteDatabase
import java.io.File
import java.security.MessageDigest

data class MapStar(val id: Long, val name: String, val constellation: String,
    val raDegrees: Double, val decDegrees: Double, val magnitude: Double, val bv: Double?, val groupSize: Int) {
    val rgb = StarMapAppearance.rgb(bv)
    val radiusDp = StarMapAppearance.radiusDp(magnitude)
    val alpha = StarMapAppearance.alpha(magnitude)
}

/** Immutable asset, separate from event storage. Call load off the UI thread.
 * Only this known, versioned file is installed in noBackupFilesDir; never touches
 * event DBs, source artifacts or other catalog versions. Opened READONLY.
 */
class StarMapCatalog private constructor(private val context: Context) {
    private var cached: List<MapStar>? = null
    private var searchCache:List<SkySearchEntry>?=null
    /** Full identity/label coverage, including members represented by a grouped point
     * and the special star. Read-only, loaded once off the UI thread. */
    @Synchronized fun searchEntries():List<SkySearchEntry> {
        searchCache?.let {return it}
        val rendered=load().associateBy {it.id}
        val file=File(context.noBackupFilesDir,"star-map/stars-test-v1.sqlite")
        val entries=SQLiteDatabase.openDatabase(file.path,null,SQLiteDatabase.OPEN_READONLY or SQLiteDatabase.NO_LOCALIZED_COLLATORS).use {db->
            val labels=mutableMapOf<Long,MutableList<String>>()
            db.rawQuery("SELECT star_id,kind,value FROM labels ORDER BY star_id,kind,value",null).use {c->
                while(c.moveToNext()) {
                    val kind=c.getString(1);val value=c.getString(2)
                    val list=labels.getOrPut(c.getLong(0)){mutableListOf()}
                    list+=value
                    when(kind) {
                        "HIP","HD","HR","SAO","FK5","Gaia DR3"->list+="$kind $value"
                        "WGSN source HIP"->list+="HIP $value"
                    }
                }
            }
            buildList {
                db.rawQuery("SELECT s.id,s.name,s.ra_deg,s.dec_deg,s.visual_magnitude,s.bv,s.render_id,c.name_es FROM stars s JOIN constellations c ON c.id=s.constellation_id ORDER BY s.id",null).use {c->
                    while(c.moveToNext()) {
                        val id=c.getLong(0);val aliases=labels[id].orEmpty()
                        val name=c.getString(1)?.takeIf {it.isNotBlank()} ?: aliases.firstOrNull {it.any(Char::isLetter)} ?: "Estrella $id"
                        val renderId=if(c.isNull(6))id else c.getLong(6)
                        val point=rendered[renderId] ?: MapStar(id,name,c.getString(7),c.getDouble(2),c.getDouble(3),c.getDouble(4),
                            if(c.isNull(5))null else c.getDouble(5),1)
                        add(SkySearchEntry("star:$id",name,SkySearchKind.STAR,aliases+listOf("ID $id","Estrella $id"),star=point))
                    }
                }
                db.rawQuery("SELECT iau_code,name_latin,name_es FROM constellations ORDER BY iau_code",null).use {c->
                    while(c.moveToNext())add(SkySearchEntry("constellation:${c.getString(0)}",c.getString(1),SkySearchKind.CONSTELLATION,
                        listOf(c.getString(1),c.getString(2),c.getString(0)),constellationCode=c.getString(0)))
                }
            }
        }
        return entries.also {searchCache=it}
    }
    @Synchronized fun load(): List<MapStar> {
        cached?.let { return it }
        val directory = File(context.noBackupFilesDir, "star-map").apply { check(isDirectory || mkdirs()) }
        val file = File(directory, "stars-test-v1.sqlite")
        if (!file.isFile || sha256(file) != SHA256) {
            val temporary = File.createTempFile("stars-test-v1-", ".part", directory)
            try {
                context.assets.open(ASSET).use { input -> temporary.outputStream().use(input::copyTo) }
                check(sha256(temporary) == SHA256) { "Invalid stellar asset checksum" }
                // Only replace our own exact versioned cache file.
                check(temporary.renameTo(file)) { "Cannot install stellar catalog" }
            } finally { temporary.delete() }
        }
        val result = SQLiteDatabase.openDatabase(file.path, null,
            SQLiteDatabase.OPEN_READONLY or SQLiteDatabase.NO_LOCALIZED_COLLATORS).use { db ->
            check(db.version == 1)
            db.rawQuery("PRAGMA quick_check", null).use { check(it.moveToFirst() && it.getString(0)=="ok") }
            db.rawQuery("SELECT value FROM metadata WHERE key='version'", null).use {
                check(it.moveToFirst() && it.getString(0)=="\"android-stars-test-v1\"")
            }
            db.rawQuery("""
                SELECT s.id,COALESCE(NULLIF(s.name,''),
                    (SELECT CASE WHEN l.kind IN ('HR','HD','HIP') THEN l.kind||' '||l.value ELSE l.value END
                     FROM labels l WHERE l.star_id=s.id AND l.kind IN ('Bayer','Flamsteed','HR','HD','HIP')
                     ORDER BY CASE l.kind WHEN 'Bayer' THEN 0 WHEN 'Flamsteed' THEN 1 WHEN 'HR' THEN 2 WHEN 'HD' THEN 3 ELSE 4 END,l.value LIMIT 1),
                     'Estrella '||s.id),c.name_es,s.ra_deg,s.dec_deg,s.visual_magnitude,s.bv,
                    g.group_size
                FROM ordinary_points s JOIN constellations c ON c.id=s.constellation_id
                JOIN (SELECT render_id,COUNT(*) group_size FROM stars WHERE ordinary_visible=1 GROUP BY render_id) g ON g.render_id=s.id
                ORDER BY s.visual_magnitude DESC,s.id
            """.trimIndent(), null).use { cursor ->
                buildList {
                    while (cursor.moveToNext()) {
                        val star = MapStar(cursor.getLong(0),cursor.getString(1),cursor.getString(2),
                            cursor.getDouble(3),cursor.getDouble(4),cursor.getDouble(5),
                            if(cursor.isNull(6)) null else cursor.getDouble(6),cursor.getInt(7))
                        check(star.raDegrees in 0.0..<360.0 && star.decDegrees in -90.0..90.0 && star.magnitude.isFinite() && star.magnitude<=6.5)
                        add(star)
                    }
                }.also { check(it.size == 8387 && it.none { star -> star.id==49473L || star.id==38528L }) }
            }
        }
        cached = result
        return result
    }
    companion object {
        const val ASSET = "star-map/aquellas-lunas-stars-test-v1.sqlite"
        const val SHA256 = "afb9046291e013e6f1b0161f85f0a61b0f93f2cf169416a2e97cc3d84cbf9072"
        @Volatile private var instance: StarMapCatalog? = null
        fun get(context: Context): StarMapCatalog = instance ?: synchronized(this) {
            instance ?: StarMapCatalog(context.applicationContext).also { instance = it }
        }
        private fun sha256(file: File): String {
            val digest = MessageDigest.getInstance("SHA-256")
            file.inputStream().use { input ->
                val buffer = ByteArray(32768)
                while (true) { val n=input.read(buffer); if(n<0) break; digest.update(buffer,0,n) }
            }
            return digest.digest().joinToString("") { "%02x".format(it) }
        }
    }
}
