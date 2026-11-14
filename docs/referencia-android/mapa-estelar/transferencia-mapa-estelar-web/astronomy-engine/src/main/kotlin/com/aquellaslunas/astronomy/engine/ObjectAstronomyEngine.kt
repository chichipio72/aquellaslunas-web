package com.aquellaslunas.astronomy.engine

import com.aquellaslunas.astronomy.*
import io.github.cosinekitty.astronomy.*
import java.time.Instant
import kotlin.math.*

/** Default adapter is stateless. An explicit evaluation scope owns its bounded Earth-state cache.
 * Never calls defineStar or uses any global star slot. */
class ObjectAstronomyEngine private constructor(catalog: List<CatalogObject>,private val earthStates:EvaluationEarthStates?): ObjectEphemeris {
    constructor(catalog:List<CatalogObject> = CelestialCatalog.objects()):this(catalog,null)
    override fun forEvaluation():ObjectEphemeris=ObjectAstronomyEngine(objects.values.toList(),EvaluationEarthStates())
    private operator fun Vector.times(s: Double) = Vector(x*s,y*s,z*s,t)
    private val objects = catalog.associateBy { it.id }.also { require(it.size == catalog.size) }
    private fun time(i: Instant): Time {
        require(i >= CelestialObjectEpochs.planetaryStart && i < CelestialObjectEpochs.planetaryEndExclusive)
        return Time((i.epochSecond-946728000L+i.nano/1e9)/86400.0)
    }
    private fun Equatorial.coordinates() = EquatorialCoordinates(ra,dec)
    private fun ObserverLocation.engine() = Observer(latitudeDegrees,longitudeDegrees,elevationMeters)
    private fun horizontal(t: Time,o: Observer,p: Equatorial): HorizontalCoordinates {
        val h=horizon(t,o,p.ra,p.dec,Refraction.None)
        return HorizontalCoordinates(h.altitude,h.azimuth.takeIf { abs(cos(Math.toRadians(h.altitude)))>1e-12 })
    }
    override fun position(target: CelestialTarget, instant: Instant, observer: ObserverLocation): ObjectPosition = CalculationDiagnostics.measure(CalculationDiagnostics.Category.TOPOCENTRIC,"ObjectAstronomyEngine.position",null,results={1L}) { positionMeasured(target,instant,observer) }
    private fun positionMeasured(target: CelestialTarget, instant: Instant, observer: ObserverLocation): ObjectPosition {
        val t=time(instant); val o=observer.engine()
        return when(target) {
            is CelestialTarget.Planetary -> {
                val body=when(target.planet) {
                    Planet.MERCURY -> Body.Mercury; Planet.VENUS -> Body.Venus; Planet.MARS -> Body.Mars
                    Planet.JUPITER -> Body.Jupiter; Planet.SATURN -> Body.Saturn; Planet.URANUS -> Body.Uranus; Planet.NEPTUNE -> Body.Neptune
                }
                val rotation=rotationEqjEqd(t)
                val geocentric=geoVector(body,t,Aberration.Corrected)
                val geo=rotation.rotate(geocentric).toEquatorial()
                val topo=equatorialFromGeocentric(geocentric,o)
                // JPL planetary physical parameters: equatorial radii km; Saturn excludes rings.
                val radius=when(target.planet) { Planet.MERCURY->2440.53; Planet.VENUS->6051.8; Planet.MARS->3396.19
                    Planet.JUPITER->71492.0; Planet.SATURN->60268.0; Planet.URANUS->25559.0; Planet.NEPTUNE->24764.0 }
                fun diameter(d: Double)=Math.toDegrees(2*asin(radius/(d*KM_PER_AU)))
                ObjectPosition(target,body.name,ObjectKind.PLANET,instant,geo.coordinates(),topo.coordinates(),horizontal(t,o,topo),
                    geo.dist*KM_PER_AU,topo.dist*KM_PER_AU,diameter(geo.dist),diameter(topo.dist))
            }
            is CelestialTarget.Catalog -> catalogPosition(target,instant,t,o)
        }
    }
    private fun catalogPosition(target: CelestialTarget.Catalog, i: Instant,t: Time,o: Observer): ObjectPosition {
        val c=requireNotNull(objects[target.id]) { "Unknown catalog object: ${target.id}" }
        require(!c.referenceEpochAssumed) { "Reference epoch is unverified for ${c.id}; no assumed-epoch transformation" }
        // Tangent-vector rectilinear motion, no polar division by cos(dec).
        // Limited to 1950..2050: missing radial velocities prevent a precision astrometry claim.
        require(i >= CelestialObjectEpochs.catalogStart && i < CelestialObjectEpochs.catalogEndExclusive)
        val a=Math.toRadians(c.raDegrees); val d=Math.toRadians(c.decDegrees)
        val u=Vector(cos(d)*cos(a),cos(d)*sin(a),sin(d),t)
        val e=Vector(-sin(a),cos(a),0.0,t); val n=Vector(-sin(d)*cos(a),-sin(d)*sin(a),cos(d),t)
        val years=2000+t.tt/365.25-c.epochJulianYear
        val mas=Math.PI/(180*3600000)
        val distance=c.parallaxMas?.let { 206264806.24709636/it } // parsec AU * 1000/parallax(mas)
        val scale=distance ?: 1.0e12 // computational infinity; never exposed as distance
        val radial=c.radialVelocityKmSecond?.let { it*86400*365.25/KM_PER_AU } ?: 0.0
        val bary=u*(scale+radial*years)+(e*c.pmRaCosDecMasYear+n*c.pmDecMasYear)*(mas*years*scale)
        // Barycentric origin required for parallax, not heliocentric Sun's moving origin.
        val earthBary=earthStates?.at(i,t) ?: baryState(Body.Earth,t)
        val geo=bary-earthBary.position()
        val topo=geo-o.toVector(t,EquatorEpoch.J2000)
        fun apparent(v: Vector): Equatorial {
            val length=v.length(); val unit=v*(1.0/length)
            // First order annual aberration: transverse Earth barycentric velocity / c.
            // O(beta^2) < 0.003 arcsec; gravitational deflection & diurnal aberration omitted.
            val velocity=earthBary.velocity()*(1.0/173.1446326846693)
            val dot=unit.x*velocity.x+unit.y*velocity.y+unit.z*velocity.z
            return rotationEqjEqd(t).rotate(unit+velocity-unit*dot).toEquatorial()
        }
        val g=apparent(geo); val p=apparent(topo)
        val limits=buildSet {
            add("NO_GRAVITATIONAL_DEFLECTION_OR_DIURNAL_ABERRATION")
            add("NO_BINARY_ORBIT_OR_ACCELERATION_MODEL")
            if(c.radialVelocityKmSecond==null) add("RADIAL_VELOCITY_UNKNOWN")
            if(distance==null) add("DISTANCE_UNKNOWN_PARALLAX_OMITTED")
            else add("INVERSE_PARALLAX_DISTANCE_UNCERTAINTY_UNAVAILABLE")
            if(c.referenceEpochAssumed) add("REFERENCE_EPOCH_ASSUMED_NOT_VERIFIED")
            if(c.kind==ObjectKind.EXTENDED_CENTER) add("APPROXIMATE_EXTENDED_CENTER_NO_INTERNAL_MOTION")
        }
        return ObjectPosition(target,c.name,c.kind,i,g.coordinates(),p.coordinates(),horizontal(t,o,p),
            distance?.let { geo.length()*KM_PER_AU },distance?.let { topo.length()*KM_PER_AU },null,null,limits)
    }
    override fun constellation(coordinatesOfDate: EquatorialCoordinates, instant: Instant): ObjectConstellation {
        val t=time(instant)
        require(coordinatesOfDate.rightAscensionHours.isFinite() && coordinatesOfDate.rightAscensionHours in 0.0..<24.0)
        require(coordinatesOfDate.declinationDegrees.isFinite() && coordinatesOfDate.declinationDegrees in -90.0..90.0)
        val a=Math.toRadians(coordinatesOfDate.rightAscensionHours*15); val d=Math.toRadians(coordinatesOfDate.declinationDegrees)
        val eqj=rotationEqdEqj(t).rotate(Vector(cos(d)*cos(a),cos(d)*sin(a),sin(d),t)).toEquatorial()
        val c=io.github.cosinekitty.astronomy.constellation(eqj.ra,eqj.dec)
        return ObjectConstellation(c.symbol,c.name)
    }
}
