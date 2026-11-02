<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/android/timezone.php';
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
foreach ([[-34.6037,-58.3816,'America/Argentina/Buenos_Aires'],[51.5074,-.1278,'Europe/London'],
    [27.7172,85.324,'Asia/Kathmandu'],[40.7128,-74.006,'America/New_York'],[35.68,139.76,'Asia/Tokyo'],
    [38.88,-7.18,'Europe/Lisbon'],[38.88,-6.99,'Europe/Madrid'],
    [38.8542,-7.068707,'Europe/Lisbon'],[38.8542,-7.068507,'Europe/Madrid']] as [$lat,$lon,$expected]) {
    $result=androidTimezoneDocument(['latitude'=>(string)$lat,'longitude'=>(string)$lon]);
    check($result['status']==='resolved' && $result['zone_id']===$expected, 'Region '.$expected);
}
$border=androidTimezoneDocument(['latitude'=>'38.8542','longitude'=>'-7.068607']);
check($border['status']==='ambiguous' && $border['zone_id']===null && $border['candidates']===['Europe/Lisbon','Europe/Madrid'],'Real shared border');
foreach ([[90,0],[-90,0],[0,-140]] as [$lat,$lon]) {
    check(androidTimezoneDocument(['latitude'=>(string)$lat,'longitude'=>(string)$lon])['status']==='unresolved','Unresolved');
}
$ambiguous=androidTimezoneDocument(['latitude'=>'0','longitude'=>'0'],static fn()=>['Europe/London','Europe/Paris','Europe/London']);
check($ambiguous['status']==='ambiguous' && $ambiguous['zone_id']===null && count($ambiguous['candidates'])===2,'Ambiguity');
foreach ([[],['latitude'=>'91','longitude'=>'0'],['latitude'=>[],'longitude'=>'0'],['latitude'=>'NaN','longitude'=>'0'],
    ['latitude'=>'0','longitude'=>'181'],['latitude'=>'0','longitude'=>'0','extra'=>'x']] as $query) {
    try {androidTimezoneDocument($query);throw new RuntimeException('Accepted invalid input');}
    catch (InvalidArgumentException) {}
}
echo "PASS android-timezone: regions, border sides, ocean, poles, ambiguity and invalid input\n";
