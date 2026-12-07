<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')){http_response_code(404);exit;}
require_once __DIR__.'/../agenda-privada/google-calendar.php';
const GESTION_GA_PROPERTY='567524109';
function gestionGaToken():string{
 $d=tmiGoogleState(fn(array &$v)=>$v);
 return tmiGoogleAccess($d);
}
function gestionGaRequest(string $token,string $operation,array $body):array{
 if(!in_array($operation,['runReport','runRealtimeReport'],true))throw new RuntimeException('GA operation');
 [$status,$data]=tmiGoogleHttp('https://analyticsdata.googleapis.com/v1beta/properties/'.GESTION_GA_PROPERTY.':'.$operation,'POST',['Authorization: Bearer '.$token,'Accept: application/json','Content-Type: application/json'],json_encode($body,JSON_THROW_ON_ERROR));
 if($status!==200)throw new RuntimeException('GA permission or API unavailable', $status);
 return $data;
}
function gestionGaData(string $start,string $end):array{
 $token=gestionGaToken();$result=['at'=>time(),'realtime'=>null,'history'=>null,'error'=>null];
 try{$r=gestionGaRequest($token,'runRealtimeReport',['metrics'=>[['name'=>'activeUsers']]]);$result['realtime']=(int)($r['rows'][0]['metricValues'][0]['value']??0);}catch(Throwable $e){$result['error']='Google no ha autorizado la consulta en directo ('.$e->getCode().').';}
 try{
 $dates=[['startDate'=>$start,'endDate'=>$end]];
 $tot=gestionGaRequest($token,'runReport',['dateRanges'=>$dates,'metrics'=>array_map(fn($n)=>['name'=>$n],['activeUsers','sessions','screenPageViews','engagedSessions','keyEvents'])]);
 $values=array_map(fn($v)=>(int)($v['value']??0),$tot['rows'][0]['metricValues']??[]);
 $result['history']=['totals'=>array_pad($values,5,0),'pages'=>[],'countries'=>[],'sources'=>[]];
 foreach(['pages'=>['pagePath','screenPageViews'],'countries'=>['country','activeUsers'],'sources'=>['sessionDefaultChannelGroup','sessions']] as $key=>[$dim,$metric]){
 $r=gestionGaRequest($token,'runReport',['dateRanges'=>$dates,'dimensions'=>[['name'=>$dim]],'metrics'=>[['name'=>$metric]],'orderBys'=>[['metric'=>['metricName'=>$metric],'desc'=>true]],'limit'=>8]);
 foreach($r['rows']??[] as $row)$result['history'][$key][]=['label'=>(string)($row['dimensionValues'][0]['value']??''),'value'=>(int)($row['metricValues'][0]['value']??0)];
 }
 }catch(Throwable $e){$result['history']=null;$result['error']='Google Analytics no está disponible o requiere permiso de lectura ('.$e->getCode().').';}
 return $result;
}
function gestionGaRender(array $data,string $start,string $end):void{
 $rt=$data['realtime'];$h=$data['history'];
 ?><article><div class="line"><strong>Google Analytics · En directo</strong><span class="tag <?= $rt===null?'warn':''?>"><?= $rt===null?'Sin conexión':'En directo'?></span></div><div class="grid"><div class="tile"><small>Usuarios activos · últimos 30 minutos</small><b><?= $rt===null?'—':$rt?></b></div></div><p class="muted">Última consulta: <?=gh(date('H:i:s',$data['at']))?> · Madrid</p><?php if($data['error']):?><p class="notice error"><?=gh($data['error'])?></p><?php endif;?>
 <?php if($h):?><p class="muted">Periodo <?=gh($start)?> a <?=gh($end)?> · datos procesados por GA4, no instantáneos.</p><div class="grid"><?php foreach(['Usuarios activos','Sesiones','Visualizaciones','Sesiones con interacción','Eventos clave'] as $i=>$label):?><div class="tile"><small><?=gh($label)?></small><b><?=$h['totals'][$i]?></b></div><?php endforeach;?></div>
 <?php foreach(['pages'=>'Páginas más vistas','countries'=>'Países','sources'=>'Origen del tráfico'] as $key=>$label):?><h3><?=gh($label)?></h3><?php if(!$h[$key]):?><p>Sin datos para el periodo.</p><?php endif;foreach($h[$key] as $row):?><div class="line"><span><?=gh($row['label'])?></span><b><?=$row['value']?></b></div><?php endforeach;endforeach;?>
 <?php endif;?></article><?php
}
