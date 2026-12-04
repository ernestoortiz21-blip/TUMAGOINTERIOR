<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
const DIR_PRIVATE=__DIR__.'/../../.tmi-reservas';
const TMI_ZONE_LABELS=['Europe/Madrid'=>'España peninsular','Atlantic/Canary'=>'Islas Canarias','America/Bogota'=>'Colombia','America/Lima'=>'Perú','America/Mexico_City'=>'México (Ciudad de México)','America/Santiago'=>'Chile (Santiago)','America/Argentina/Buenos_Aires'=>'Argentina','America/Caracas'=>'Venezuela','America/Guayaquil'=>'Ecuador continental','America/New_York'=>'Estados Unidos (Este)','America/Los_Angeles'=>'Estados Unidos (Pacífico)','UTC'=>'UTC','Europe/London'=>'Reino Unido','Europe/Lisbon'=>'Portugal continental','Europe/Paris'=>'Francia','Europe/Berlin'=>'Alemania','Europe/Rome'=>'Italia','Europe/Amsterdam'=>'Países Bajos','Europe/Brussels'=>'Bélgica','Europe/Zurich'=>'Suiza','America/Chicago'=>'Estados Unidos (Centro)','America/Denver'=>'Estados Unidos (Montaña)','America/Phoenix'=>'Arizona','America/Toronto'=>'Canadá (Toronto)','America/Vancouver'=>'Canadá (Vancouver)','America/Montevideo'=>'Uruguay','America/Asuncion'=>'Paraguay','America/La_Paz'=>'Bolivia','America/Sao_Paulo'=>'Brasil (São Paulo)','America/Panama'=>'Panamá','America/Costa_Rica'=>'Costa Rica','America/Guatemala'=>'Guatemala','America/El_Salvador'=>'El Salvador','America/Tegucigalpa'=>'Honduras','America/Managua'=>'Nicaragua','America/Santo_Domingo'=>'República Dominicana','America/Puerto_Rico'=>'Puerto Rico','America/Havana'=>'Cuba','America/Tijuana'=>'México (Tijuana)','America/Cancun'=>'México (Cancún)','America/Mazatlan'=>'México (Mazatlán)','America/Monterrey'=>'México (Monterrey)','Australia/Sydney'=>'Australia (Sídney)','Pacific/Auckland'=>'Nueva Zelanda','Asia/Tokyo'=>'Japón','Asia/Kolkata'=>'India','Asia/Dubai'=>'Emiratos Árabes Unidos'];
// Include every IANA identifier and backward-compatible alias supported by PHP tzdata.
$allZones=TMI_ZONE_LABELS;
foreach(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC) as $tz){
    if(isset($allZones[$tz]))continue;
    if(!preg_match('~^[A-Za-z0-9_+/-]+$~D',$tz))continue;
    $parts=explode('/',$tz);
    if(count($parts)<2||in_array($parts[0],['SystemV','Etc'],true)){
        $allZones[$tz]=$tz;continue;
    }
    $allZones[$tz]=str_replace('_',' ',end($parts)).' · '.$parts[0];
}
define('TMI_ZONES',$allZones);
unset($allZones,$tz,$parts);
const SERVICES=['tarot'=>['Tarot evolutivo',90], 'registros'=>['Registros akáshicos',90], 'umbral'=>['El Umbral de un Nuevo Ciclo',60]];
const TMI_SERVICE_PRICES_CENTS=['tarot'=>3000,'registros'=>6500,'umbral'=>6000];
function tmiPreviewLocal(int $stamp,string $zone,string $format='h:i A'):string{
    return (new DateTimeImmutable('@'.$stamp))->setTimezone(new DateTimeZone($zone))->format($format);
}
function tmiPreviewPrivateMode(string $file,int $mode):bool{
    $p=@fileperms($file);return $p!==false && ($p&0777)===$mode && !is_link($file);
}
function tmiPreviewValidDate(string $d):bool{
    if(!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$d))return false;
    $v=DateTimeImmutable::createFromFormat('!Y-m-d',$d);
    return $v!==false&&$v->format('Y-m-d')===$d&&$d>=date('Y-m-d',strtotime('+1 day'))&&$d<=date('Y-m-d',strtotime('+30 days'));
}
function tmiPreviewIntervals(string $d):array{
    $w=(int)(new DateTimeImmutable($d))->format('N');
    return $w===7?[]:($w===6?[['10:00','12:00']]:[['10:00','12:00'],['14:00','16:00'],['18:00','20:00']]);
}
function tmiPreviewSlots(string $d,int $duration):array{
    if(!tmiPreviewValidDate($d))return [];
    $out=[];
    foreach(tmiPreviewIntervals($d) as [$from,$to]){
        $a=strtotime("$d $from");$b=strtotime("$d $to");
        for($t=$a;$t+$duration*60<=$b;$t+=1800)$out[]=['start'=>$t,'end'=>$t+$duration*60];
    }
    return $out;
}
