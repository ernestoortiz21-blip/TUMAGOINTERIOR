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
const SERVICES=['tarot'=>['Tarot evolutivo',90], 'tarot-15'=>['Tarot evolutivo · Consulta breve',15], 'tarot-30'=>['Tarot evolutivo · Consulta personalizada',30], 'tarot-45'=>['Tarot evolutivo · Lectura profunda',45], 'registros'=>['Registros akáshicos',90], 'umbral'=>['El Umbral de un Nuevo Ciclo',60]];
const TMI_SERVICE_PRICES_CENTS=['tarot'=>3000,'tarot-15'=>1500,'tarot-30'=>2500,'tarot-45'=>3000,'registros'=>6500,'umbral'=>6000];
const TMI_TAROT_OPTIONS=['tarot-15','tarot-30','tarot-45'];
const TMI_BOOKING_BUFFER_SECONDS=900;
function tmiIsTarot(string $service):bool{return $service==='tarot'||in_array($service,TMI_TAROT_OPTIONS,true);}
function tmiBookableService(string $service):bool{return $service!=='tarot'&&isset(SERVICES[$service]);}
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
// Shared schedule for all services, anchored to mainland Spain local time.
const TMI_CLOSED_DATES=['2026-12-23','2026-12-24','2026-12-25','2026-12-31'];
function tmiPreviewIntervals(string $d):array{
    if(in_array($d,TMI_CLOSED_DATES,true))return [];
    $w=(int)(new DateTimeImmutable($d,new DateTimeZone('Europe/Madrid')))->format('N');
    return $w<=5?[['14:00','16:00'],['16:00','18:00'],['18:00','20:00']]:[];
}
function tmiPreviewSlots(string $d,int $duration):array{
    if(!tmiPreviewValidDate($d)||$duration<=0)return [];
    $out=[];$zone=new DateTimeZone('Europe/Madrid');
    foreach(tmiPreviewIntervals($d) as [$from,$to]){
        $a=(new DateTimeImmutable("$d $from",$zone))->getTimestamp();
        $b=(new DateTimeImmutable("$d $to",$zone))->getTimestamp();
        if(in_array($duration,[15,30,45],true)){for($t=$a;$t+$duration*60<=$b;$t+=900)$out[]=['start'=>$t,'end'=>$t+$duration*60];}
        elseif($a+$duration*60<=$b)$out[]=['start'=>$a,'end'=>$a+$duration*60];
    }
    return $out;
}
function tmiScheduleSelfTest():int{
    $n=0;$zone=new DateTimeZone('Europe/Madrid');
    foreach(['tarot-15'=>[15,1500],'tarot-30'=>[30,2500],'tarot-45'=>[45,3000]] as $key=>[$duration,$cents]){if(SERVICES[$key][1]!==$duration||TMI_SERVICE_PRICES_CENTS[$key]!==$cents||!tmiBookableService($key))throw new LogicException('Tarot tariff');$n++;}
    if(tmiBookableService('tarot')||SERVICES['tarot'][1]!==90)throw new LogicException('Historical tarot service');
    $day=new DateTimeImmutable('tomorrow',$zone);
    for($i=0;$i<7;$i++){
        $d=$day->modify("+$i days");$date=$d->format('Y-m-d');$weekday=(int)$d->format('N')<=5&&!in_array($date,TMI_CLOSED_DATES,true);
        foreach(SERVICES as $service){
            $slots=tmiPreviewSlots($date,$service[1]);
            $times=array_map(fn($s)=>tmiPreviewLocal($s['start'],'Europe/Madrid','H:i'),$slots);
            $expected=[];if($weekday){foreach([14,16,18] as $hour){if(in_array($service[1],[15,30,45],true)){for($m=0;$m+$service[1]<=120;$m+=15)$expected[]=sprintf('%02d:%02d',$hour+intdiv($m,60),$m%60);}else $expected[]=sprintf('%02d:00',$hour);}}
            if($times!==$expected)throw new LogicException('Schedule start times');
            foreach($slots as $s)if($s['end']-$s['start']!==$service[1]*60)throw new LogicException('Schedule duration');
            $n++;
        }
    }
    foreach(TMI_CLOSED_DATES as $date){
        if(tmiPreviewIntervals($date)!==[])throw new LogicException('Closed date');
        foreach(SERVICES as $service){if(tmiPreviewSlots($date,$service[1])!==[])throw new LogicException('Closed date slots');$n++;}
    }
    return $n;
}
