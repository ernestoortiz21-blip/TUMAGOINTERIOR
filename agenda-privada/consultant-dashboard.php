<?php
declare(strict_types=1);
// Read-only administrative view. Never expose raw ledger, contact details or tokens.
if(!defined('DIR_PRIVATE')||!function_exists('tmiAdminSessionFresh')||!function_exists('tmiLiveLedgerStore')){http_response_code(404);exit;}
require_once __DIR__.'/consultant-work-status.php';
require_once __DIR__.'/document-cases.php';
function tmiConsultantDashboardRows(array $rows):array{
 $out=[];
 foreach($rows as $r){
  if(($r['environment']??null)!=='live'||($r['status']??null)!=='paid'||!tmiDocumentCaseChannel($r)||($r['pilot_one_euro']??false)===true)continue;
  if(!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{24}$/D',$r['id'])||!isset(SERVICES[$r['service']??''])||!is_int($r['start']??null))continue;
  $job=$r['drive_job']??[];$folder=$job['folder']??null;
  if(!is_string($folder)||!preg_match('/^[A-Za-z0-9_-]{10,200}$/D',$folder))$folder=null;
  $expected=$r['service']==='registros'?6:3;
  $count=0;foreach(($job['documents']??[]) as $slot=>$fid)if(in_array((string)$slot,$r['service']==='registros'?['01','02','03','04','06','07']:['01','04','07'],true)&&is_string($fid)&&preg_match('/^[A-Za-z0-9_-]{10,200}$/D',$fid))$count++;
  $status=isset($job['attempt'])?'Revisión de escritura pendiente':($folder===null?'Sin expediente':($count===$expected?'Documentos registrados':'Expediente parcial'));
  $out[]=['reference'=>strtoupper(substr($r['id'],0,12)),'service'=>SERVICES[$r['service']][0],'start'=>$r['start'],'appointment'=>($r['appointment_status']??'scheduled'),'folder'=>$folder,'documents'=>$count,'expected'=>$expected,'status'=>$status,'work_status'=>tmiConsultantWorkLabel(tmiConsultantWorkStatus($r)),'review_id'=>tmiReportReviewEligible($r)?$r['id']:null,'consent_id'=>($r['service']==='registros'&&in_array($r['appointment_status']??'scheduled',['scheduled','completed'],true))?$r['id']:null];
 }
 usort($out,fn($a,$b)=>$b['start']<=>$a['start']);
 return $out;
}
function tmiConsultantDashboardRender():void{
 if(session_status()!==PHP_SESSION_ACTIVE||!tmiAdminSessionFresh($_SESSION,time())){http_response_code(403);return;}
 echo '<section class="admin"><h2>Expedientes de consultantes</h2><p class="notice">Consulta de expedientes y acceso a la revisión privada. No procesa transcripciones ni envía informes.</p>';
 try{
 $rows=tmiDocumentCaseStore(fn(array &$rows)=>tmiConsultantDashboardRows($rows));
 if(!$rows)echo '<p>No hay reservas pagadas registradas.</p>';
 foreach(array_slice($rows,0,100) as $r){
  echo '<article class="notice"><h3>'.tmiPreviewH($r['service']).' · '.tmiPreviewH($r['reference']).'</h3><p>'.tmiPreviewH(date('d/m/Y H:i',$r['start'])).' (Madrid) · '.tmiPreviewH((string)$r['appointment']).'</p><p>'.tmiPreviewH($r['status']).' · '.$r['documents'].'/'.$r['expected'].' documentos</p>';
  echo '<p>Trabajo espiritual: '.tmiPreviewH($r['work_status']).'</p>';
  if($r['folder']!==null)echo '<p><a href="https://drive.google.com/drive/folders/'.rawurlencode($r['folder']).'" rel="noreferrer noopener" target="_blank">Abrir expediente registrado en Drive</a></p>';
  if($r['consent_id']!==null){echo '<p><a href="?step=expedientes&amp;sync='.rawurlencode($r['consent_id']).'">Sincronizar documentos ChatGPT</a></p>';if($r['appointment']==='completed')echo '<p><a href="?step=expedientes&amp;meet_notes='.rawurlencode($r['consent_id']).'">Vincular notas de Google Meet</a></p>';}
  if($r['consent_id']!==null)echo '<p><a href="?step=expedientes&amp;consent='.rawurlencode($r['consent_id']).'">Gestionar consentimientos</a></p>';
  if($r['review_id']!==null)echo '<p><a href="?step=expedientes&amp;review='.rawurlencode($r['review_id']).'">Revisar y aprobar informe</a></p>';
  echo '</article>';
 }
 if(count($rows)>100)echo '<p>Se muestran las 100 reservas más recientes.</p>';
 }catch(Throwable $e){echo '<p>No se pudo consultar el registro privado. Revisa la configuración.</p>';}
 echo '<p><a href="?step=consultantes">Ficha ficticia de pruebas</a> · <a href="?step=live-admin">Reservas reales</a></p></section>';
}
function tmiConsultantDashboardSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','start'=>2000000000,'consultant'=>['email'=>'private@example.invalid'],'capture'=>'CAPTURE1234'];
 $p=tmiConsultantDashboardRows([$r]);if(count($p)!==1||$p[0]['expected']!==6||$p[0]['folder']!==null||str_contains(json_encode($p),'private@example.invalid'))throw new LogicException('Dashboard projection');
 $bad=$r;$bad['pilot_one_euro']=true;if(tmiConsultantDashboardRows([$bad])!==[])throw new LogicException('Pilot included');
 $bad=$r;$bad['status']='held';if(tmiConsultantDashboardRows([$bad])!==[])throw new LogicException('Unpaid included');
 $bad=$r;$bad['environment']='sandbox';if(tmiConsultantDashboardRows([$bad])!==[])throw new LogicException('Sandbox included');
 $bad=$r;$bad['drive_job']=['folder'=>'https://example.invalid'];if(tmiConsultantDashboardRows([$bad])[0]['folder']!==null)throw new LogicException('Invalid link');
 if($p[0]['work_status']!=='Pendiente de expediente completo')throw new LogicException('Work status missing');
 return 6;
}
