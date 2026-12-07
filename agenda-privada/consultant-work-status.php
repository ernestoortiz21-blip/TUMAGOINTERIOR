<?php
declare(strict_types=1);
// Read-only work status. No inferred consent, approval, transcript access or delivery.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
require_once __DIR__.'/report-review.php';
require_once __DIR__.'/document-cases.php';
function tmiConsultantWorkStatus(array $r):string{
 if(($r['status']??null)!=='paid'||!tmiDocumentCaseChannel($r)||($r['environment']??null)!=='live'||($r['pilot_one_euro']??false)!==false)return 'excluded';
 if(($r['appointment_status']??'scheduled')==='cancelled')return 'cancelled';
 if(isset($r['drive_job']['attempt'])||isset($r['preparation_job']['attempt']))return 'review_write';
 if(!isset($r['drive_job']['completed_at']))return 'waiting_folder';
 if(($r['service']??null)!=='registros')return 'manual_service';
 $a=$r['preparation_authorization']??[];
 if(($a['reference']??null)!==($r['id']??null)||($a['preparation']??null)!==true||($a['withdrawn']??null)!==false||!is_string($a['evidence_ref']??null)||trim($a['evidence_ref'])==='')return 'waiting_consent';
 $review=tmiReportReviewStatus($r);if($review!==null)return $review;
 if(isset($r['report_sync']['registered_at'])&&tmiReportReviewEligible($r))return 'report_registered_for_review';
 // Never infer that the external ChatGPT project has finished writing.
 if(isset($r['preparation_job']['completed_at']))return 'preliminary_registered';
 return 'waiting_preliminary';
}
function tmiConsultantWorkLabel(string $s):string{
 return match($s){
 'excluded'=>'Fuera del flujo comercial',
 'cancelled'=>'Cita cancelada',
 'review_write'=>'Revisar escritura anterior',
 'waiting_folder'=>'Pendiente de expediente completo',
 'manual_service'=>'Preparación manual según servicio',
 'waiting_consent'=>'Pendiente de autorización documentada',
 'preliminary_registered'=>'Preliminar registrado; requiere revisión',
 'waiting_preliminary'=>'Pendiente de preparación espiritual',
 'report_registered_for_review'=>'Informe sincronizado: abrir y presentar a revisión',
 'report_changes_requested'=>'Devuelto para correcciones · modificar y sincronizar el informe',
 'report_pending_review'=>'Informe pendiente de revisión',
 'report_approved'=>'Contenido aprobado · generar o revisar el PDF',
 'report_pdf_ready'=>'PDF aprobado · falta autorizar la entrega individual',
 'report_delivery_prepared'=>'Correo preparado; envío bloqueado',
 'report_delivery_attempted'=>'Intento de entrega; conciliación requerida',
 'report_delivery_uncertain'=>'Resultado incierto; no reenviar',
 'report_delivered'=>'Mensaje aceptado por SMTP; recepción no confirmada',
 default=>'Revisión manual'};
}
function tmiConsultantWorkSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros'];$n=0;
 $check=function(array $a,string $want)use(&$n){if(tmiConsultantWorkStatus($a)!==$want)throw new LogicException('Work status mismatch');$n++;};
 $check($r,'waiting_folder');
 $check(array_replace($r,['status'=>'held']),'excluded');
 $check(array_replace($r,['pilot_one_euro'=>true]),'excluded');
 $check($r+['appointment_status'=>'cancelled'],'cancelled');
 $check($r+['drive_job'=>['attempt'=>[]]],'review_write');
 $r['drive_job']=['completed_at'=>123];$check($r,'waiting_consent');
 $check(array_replace($r,['service'=>'tarot']),'manual_service');
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $check($r,'waiting_preliminary');
 $check($r+['preparation_job'=>['completed_at'=>124]],'preliminary_registered');
 $r['preparation_authorization']['withdrawn']=true;$check($r,'waiting_consent');
 return $n;
}
