<?php
declare(strict_types=1);
// Evidence association: no interpretation of notes, no automatic consent.
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiMeetEvidencePlan(array $r,string $doc,array $meta,string $location,bool $confirmed,int $now):array{
 if(!tmiConsentEligible($r)||($r['appointment_status']??null)!=='completed'||!$confirmed||$now<=0||!preg_match('/^[A-Za-z0-9_-]{10,160}$/D',$doc)||!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$location))throw new DomainException('Fuente de sesion no confirmada.');
 $folder=$r['drive_job']['folder']??null;
 if(!is_string($folder)||($meta['id']??null)!==$doc||($meta['mimeType']??null)!=='application/vnd.google-apps.document'||($meta['trashed']??null)!==false||($meta['shared']??null)!==false||isset($meta['driveId'])||($meta['parents']??null)!==[$folder]||in_array($doc,$r['drive_job']['documents']??[],true))throw new DomainException('Copia privada de notas independiente requerida.');
 return ['document'=>$doc,'location'=>$location,'verified_at'=>$now,'source'=>'meet_notes_manual'];
}
function tmiMeetEvidenceSave(string $id,string $doc,string $location,bool $confirmed,array $permissions,bool $prior):void{
 tmiReviewAdminRequire();
 $r=tmiDocumentCaseStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 $doc=tmiDriveId($doc);
 $m=tmiDriveRequest(tmiDriveAccess(),'GET','/files/'.rawurlencode($doc).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents']));
 $p=tmiMeetEvidencePlan($r,$doc,$m,$location,$confirmed,time());
 $authorization=tmiMeetEvidenceConsent($r,$p,$permissions,$prior,time());
 tmiDocumentCaseStore(function(array &$rows)use($r,$id,$p,$authorization){
 foreach($rows as &$fresh)if($fresh['id']===$id){
 if($fresh!==$r||isset($fresh['meet_evidence']))throw new DomainException('Fuente ya registrada o expediente cambiado.');
 $fresh['meet_evidence']=$p;$fresh['preparation_authorization']=$authorization;return;
 }throw new DomainException('Reserva no encontrada.');
 });
}
function tmiMeetEvidenceSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','drive_job'=>['folder'=>'fixture-folder-123','documents'=>['03'=>'fixture-report-123']]];
 $id='fixture-notes-123';$m=['id'=>$id,'mimeType'=>'application/vnd.google-apps.document','shared'=>false,'trashed'=>false,'parents'=>['fixture-folder-123']];
 $n=0;$reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe evidence');};
 $p=tmiMeetEvidencePlan($r,$id,$m,'inicio-consentimiento',true,1);if($p['document']!==$id)throw new LogicException('Evidence mismatch');$n++;
 $reject(fn()=>tmiMeetEvidencePlan($r,$id,$m,'inicio',false,1));
 foreach([['shared'=>true],['parents'=>['wrong-folder']],['trashed'=>true]] as $bad)$reject(fn()=>tmiMeetEvidencePlan($r,$id,array_replace($m,$bad),'inicio',true,1));
 $reject(fn()=>tmiMeetEvidencePlan(array_replace($r,['appointment_status'=>'scheduled']),$id,$m,'inicio',true,1));
 return $n;
}

function tmiMeetEvidenceConsent(array $r,array $p,array $permissions,bool $prior,int $now):array{
 if(!$prior||($p['source']??null)!=='meet_notes_manual'||!isset($p['document'],$p['location']))throw new DomainException('Autorizacion previa a captura requerida.');
 $old=$r['preparation_authorization']??null;
 if($old!==null&&(($old['withdrawn']??null)!==false||($old['reference']??null)!==$r['id']))throw new DomainException('Consentimiento retirado o no valido.');
 if(isset($r['report_review']))throw new DomainException('Informe ya en revision; conciliacion manual.');
 $base=$r;unset($base['preparation_authorization']);
 $a=tmiConsentRecord($base,$permissions,$p['document'],true,$now);
 $a['source']='meet_notes_manual';$a['location']=$p['location'];$a['prior_capture_confirmed']=true;
 if($old!==null)$a['previous_authorization']=$old;
 return $a;
}
function tmiMeetEvidenceRender(string $id,string $csrf):void{
 tmiReviewAdminRequire();
 echo '<section class="admin"><h2>Notas y consentimiento de Google Meet</h2>';
 try{
 $r=tmiDocumentCaseStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 if(!tmiConsentEligible($r)||($r['appointment_status']??null)!=='completed')throw new DomainException('Sesion no completada.');
 if(isset($r['meet_evidence'])){echo '<p>Notas registradas. Consulta los permisos en Gestionar consentimientos.</p>';}
 else{
 echo '<p>Selecciona una copia privada de las notas dentro del expediente. Confirma la identidad, fecha y las autorizaciones expresas; no marques permisos deducidos por IA.</p><form method="post" action="?step=expedientes"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'"><label>ID de Google Docs de las notas<input name="notes_doc" minlength="10" maxlength="160" required></label><label>Ubicacion de la evidencia (ej. inicio-00m30s)<input name="notes_location" maxlength="80" pattern="[A-Za-z0-9_-]+" required></label>';
 foreach(['preparation'=>'Preparacion','transcription'=>'Transcripcion','ai_processing'=>'IA informada','sensitive_data'=>'Datos sensibles','delivery'=>'Entrega por correo'] as $k=>$label)echo '<label><input type="checkbox" name="'.$k.'" value="1"> '.tmiPreviewH($label).'</label>';
 echo '<label><input type="checkbox" name="prior_capture" value="1" required> La captura de notas fue autorizada antes de iniciarla.</label><label><input type="checkbox" name="verified" value="1" required> He comprobado las notas, la identidad y cada permiso marcado.</label><button name="action" value="meet_evidence_save">Vincular notas y registrar autorizaciones</button></form>';
 }
 }catch(Throwable $e){echo '<p>Fuente no disponible o sesion pendiente.</p>';}
 echo '<p><a href="?step=expedientes">Volver a expedientes</a></p></section>';
}
function tmiMeetConsentSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed'];
 $p=['source'=>'meet_notes_manual','document'=>'fixture-notes-123','location'=>'inicio'];$n=0;
 $a=tmiMeetEvidenceConsent($r,$p,['preparation'=>true],true,1);if($a['evidence_ref']!==$p['document']||$a['transcription']!==false||$a['prior_capture_confirmed']!==true)throw new LogicException('Consent mismatch');$n++;
 foreach([false,true] as $prior){$bad=$r;if($prior)$bad['preparation_authorization']=['reference'=>$r['id'],'withdrawn'=>true];try{tmiMeetEvidenceConsent($bad,$p,[],$prior,2);throw new LogicException('Unsafe consent');}catch(DomainException $e){$n++;}}
 return $n;
}
