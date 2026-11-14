<?php
declare(strict_types=1);
namespace AquellosCielos\Client;
/** Rebuild only whitelisted scientific DTOs, without unserialize or executable payloads. */
final class TypedResult
{
    private const TYPES=[
        'Lunar\\LunarDay','Lunar\\SolarDay','Lunar\\LunarVisibilityInterval','Lunar\\SolarPeriod',
        'Lunar\\LunarPosition','Lunar\\SolarPosition','Lunar\\EquatorialCoordinates','Lunar\\ConjunctionTarget','Lunar\\EclipseObserver','Lunar\\SolarEclipse','Lunar\\LunarEclipse','Lunar\\LunarEclipseContacts','Lunar\\SolarEclipseLocalCircumstances','Lunar\\LunarEclipseLocalCircumstances',
        'Lunar\\LunarEvent','Lunar\\Facade\\AstronomyObserver','Lunar\\Satellite\\SatelliteTransitSearchResult','Lunar\\Satellite\\SatelliteTransitEvent','Lunar\\Satellite\\SatelliteLunarSearchResult','Lunar\\Satellite\\SatelliteLunarApproachEvent','Time\\AstroTime','Observer\\Observer','Ephemeris\\BodyState','Coordinates\\EquatorialCoordinates','Coordinates\\HorizontalCoordinates','Coordinates\\EclipticCoordinates','Geometry\\CartesianVector','Service\\Position','Service\\PlanetSnapshot','Properties\\PlanetProperties','Properties\\SolarProperties','Properties\\BodyAppearance','Relations\\SpatialDistance','Relations\\AngularSeparation','Events\\DailyBodyEvents','Events\\TwilightEvents','Events\\DailyBodyEventData','Events\\DailyEventRange','Observation\\ObservationCriteria','Observation\\ObservationWindows','Observation\\ObservationInterval','Solar\\SolarYear','Solar\\SolarAnalemma','Solar\\SolarAnalemmaPoint','Solar\\SolarAnnualSky','Solar\\SolarTimeYear','Solar\\SolarTimeDay','Solar\\SolarTrajectoryComparison','Solar\\DailySolarTrajectory','Solar\\SolarTrajectoryPoint','Solar\\SolarMilestone','Solar\\DailySolarData','Solar\\SeasonalEvent',
    ];
    public static function encode(mixed $value): mixed
    {
        if($value instanceof \DateTimeInterface)return ['@datetime'=>$value->format('Y-m-d\\TH:i:s.uP'),'timezone'=>$value->getTimezone()->getName()];
        if($value instanceof \DateTimeZone)return ['@timezone'=>$value->getName()];
        if(is_object($value)){
            $class=get_class($value);$type=str_starts_with($class,'AstronomyEngine\\')?'Lunar\\'.substr($class,16):(str_starts_with($class,'AquellosCielos\\Astronomy\\')?substr($class,strlen('AquellosCielos\\Astronomy\\')):null);
            if($value instanceof \BackedEnum){if($type!=='Lunar\\PrecisionProfile')throw new \RuntimeException('Unsupported input enum.');return ['@enum'=>$type,'value'=>$value->value];}
            if(!in_array($type,self::TYPES,true))throw new \RuntimeException('Unsupported input DTO: '.$class);return ['@type'=>$type,'fields'=>self::encode(get_object_vars($value))];
        }
        return is_array($value)?array_map(self::encode(...),$value):$value;
    }
    public static function decode(mixed $value,string $prefix='Chichipios\\Astronomy\\'): mixed
    {
        if (!is_array($value)) return $value;
        if (isset($value['@datetime'])) return (new \DateTimeImmutable($value['@datetime']))->setTimezone(new \DateTimeZone($value['timezone']));
        if (isset($value['@timezone'])) return new \DateTimeZone($value['@timezone']);
        if (isset($value['@enum'])) {
            if (!in_array($value['@enum'],['Body\\Body','Geometry\\ReferenceFrame','Geometry\\DistanceUnit','Geometry\\VectorNature','Lunar\\PrecisionProfile'],true)) throw new \RuntimeException('Unknown scientific enum.');
            $relative=$value['@enum'];if($prefix==='AstronomyEngine\\'&&str_starts_with($relative,'Lunar\\'))$relative=substr($relative,6);$class=$prefix.$relative;return $class::from($value['value']);
        }
        if (isset($value['@type'])) {
            $type=$value['@type'];
            if (!in_array($type,self::TYPES,true)||!is_array($value['fields']??null)) throw new \RuntimeException('Unknown scientific DTO.');
            $relative=$type;if($prefix==='AstronomyEngine\\'&&str_starts_with($relative,'Lunar\\'))$relative=substr($relative,6);$class=$prefix.$relative;$fields=self::decode($value['fields'],$prefix);
            if ($type==='Time\\AstroTime') return (new \ReflectionClass($class))->getConstructor()->getNumberOfParameters()>1?new $class($fields['utc'],$fields['julianDayTt']??null):new $class($fields['utc']);
            if (in_array($type,['Observer\\Observer','Lunar\\Facade\\AstronomyObserver','Lunar\\EclipseObserver'],true)) return new $class($fields['latitudeDegrees'],$fields['longitudeDegrees'],$fields['timezone']->getName(),$fields['elevationMeters']);
            $constructor=(new \ReflectionClass($class))->getConstructor();$arguments=[];
            foreach ($constructor?->getParameters()??[] as $parameter) {
                $name=$parameter->getName();
                if (array_key_exists($name,$fields)) $arguments[]=$fields[$name];
                elseif ($parameter->isDefaultValueAvailable()) $arguments[]=$parameter->getDefaultValue();
                else throw new \RuntimeException('Missing DTO field: '.$name);
            }
            return new $class(...$arguments);
        }
        return array_map(static fn($v)=>self::decode($v,$prefix),$value);
    }
}
