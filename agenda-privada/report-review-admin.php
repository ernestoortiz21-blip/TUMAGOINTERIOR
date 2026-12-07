<?php
declare(strict_types=1);
// Private review controller: read-only provider calls; no PDF export or email.
if(!defined('DIR_PRIVATE')||!function_exists('tmiReportReviewTransition')||!function_exists('tmiDocsRequest')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiReviewAdminRequire():void{
 if(session_status()!==PHP_SESSION_ACTIVE||!tmiAdminSessionFresh($_SESSION,time()))throw new DomainException('Acceso privado requerido.');
}
function tmiReviewAdminTarget(array $r,array $meta,array $doc):string{
 if(!tmiReportReviewEligible($r))throw new DomainException('Sesion realizada y consentimiento documentado requeridos.');
 $id=tmiDriveId($r['drive_job']['documents']['03']??'');
 $folder=tmiDriveId($r['drive_job']['folder']??'');
 if(($meta['id']??null)!==$id||($meta['mimeType']??null)!=='application/vnd.google-apps.document'||($meta['trashed']??null)!==false||($meta['shared']??null)!==false||isset($meta['driveId'])||($meta['parents']??null)!==[$folder]||($meta['appProperties']['tmi_ref']??null)!=='TMI-'.$r['id']||($meta['appProperties']['tmi_slot']??null)!=='03'||($doc['documentId']??null)!==$id)throw new DomainException('Informe privado no confirmado.');
 $rev=$doc['revisionId']??null;if(!is_string($rev))throw new DomainException('Revision no disponible.');
 tmiReportReviewRevision($rev);return $rev;
}
function tmiReviewSynced(array $r,string $hash):bool{
 $s=$r['report_sync']??[];
 $a=$r['preparation_authorization']??[];
 return tmiReportReviewEligible($r)&&($s['source']??null)==='chatgpt_manual'&&isset($s['registered_at'],$s['authorization_hash'],$r['meet_evidence']['document'])&&($s['notes']??null)===$r['meet_evidence']['document']&&($s['notes']??null)===($a['evidence_ref']??null)&&($s['documents']['03']['document']??null)===($r['drive_job']['documents']['03']??null)&&($s['documents']['03']['hash']??null)===$hash&&hash_equals(hash('sha256',json_encode($a,JSON_THROW_ON_ERROR)),(string)$s['authorization_hash']);
}
function tmiReviewAdminRead(string $id):array{
 tmiReviewAdminRequire();
 if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia invalida.');
 $r=tmiDocumentCaseStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 if(!tmiReportReviewEligible($r))throw new DomainException('Sesion realizada y consentimiento documentado requeridos.');
 $docId=tmiDriveId($r['drive_job']['documents']['03']??'');$token=tmiDriveAccess();
 $meta=tmiDriveRequest($token,'GET','/files/'.rawurlencode($docId).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,parents,appProperties']));
 $doc=tmiDocsRequest($token,$docId);
 $rev=tmiReviewAdminTarget($r,$meta,$doc);
 if(!tmiReviewSynced($r,tmiReportReviewRevision($rev)))throw new DomainException('Sincronizacion vigente requerida.');
 return ['id'=>$id,'document'=>$docId,'revision'=>$rev,'hash'=>tmiReportReviewRevision($rev),'record'=>$r['report_review']??[],'authorization'=>$r['preparation_authorization']];
}
function tmiReviewAdminApply(array $snapshot,array $fresh,string $action,array $evidence,int $now):array{
 if(($snapshot['id']??null)!==($fresh['id']??null)||($snapshot['document']??null)!==($fresh['drive_job']['documents']['03']??null)||($snapshot['record']??[])!==($fresh['report_review']??[])||($snapshot['authorization']??null)!==($fresh['preparation_authorization']??null))throw new DomainException('El expediente ha cambiado; vuelve a revisarlo.');
 if(!tmiReviewSynced($fresh,tmiReportReviewRevision($snapshot['revision'])))throw new DomainException('Sincronizacion vigente requerida.');
 if($action==='submit'&&($evidence['source_ref']??null)!==($fresh['meet_evidence']['document']??null))throw new DomainException('Fuente no coincide con notas sincronizadas.');
 return tmiReportReviewTransition($fresh,$action,$snapshot['document'],$snapshot['revision'],$evidence,$now);
}
function tmiReviewAdminSave(string $id,string $action,string $expected,array $evidence):void{
 tmiReviewAdminRequire();
 if(!in_array($action,['submit','approve','return'],true)||!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new DomainException('Accion no permitida.');
 $snap=tmiReviewAdminRead($id);
 if(!hash_equals($snap['hash'],$expected))throw new DomainException('El documento ha cambiado; abre de nuevo la revision.');
 tmiDocumentCaseStore(function(array &$rows)use($id,$action,$snap,$evidence){
  foreach($rows as &$row)if($row['id']===$id){$row['report_review']=tmiReviewAdminApply($snap,$row,$action,$evidence,time());return;}
  throw new DomainException('Reserva no encontrada.');
 });
}
function tmiReviewAdminRender(string $id,string $csrf,bool $gestion=false):void{
 tmiReviewAdminRequire();
 echo '<section class="admin"><h2>Revisión del informe</h2><p>La entrega requiere autorización individual.</p>';
 try{
 tmiReviewAdminRenderSnapshot(tmiReviewAdminRead($id),$csrf,$gestion);
 }catch(Throwable $e){echo '<p>No se pudo verificar el informe privado y su autorizacion. Revisa el expediente o la conexion Drive.</p>';}
 echo '<p><a href="'.($gestion?'/gestion/index.php?p=expedientes':'?step=expedientes').'">Volver a expedientes</a></p></section>';
}
function tmiReviewAdminRenderSnapshot(array $s,string $csrf,bool $gestion):void{
 $id=$s['id'];
 $old=$s['record'];$same=($old['revision_hash']??null)===$s['hash'];
 echo '<p><a target="_blank" rel="noopener noreferrer" href="https://docs.google.com/document/d/'.rawurlencode($s['document']).'/edit">Abrir informe en Google Docs</a></p>';
 echo '<p>Version consultada: '.tmiPreviewH(substr($s['hash'],0,12)).'</p>';
 if(!$same&&isset($old['revision_hash']))echo '<p>El informe ha cambiado. La aprobacion anterior no es aplicable.</p>';
 if(in_array($old['delivery']['state']??null,['attempted','uncertain','smtp_accepted'],true)){echo '<p>Intento de entrega previo. Conciliacion manual requerida; no reenviar.</p>';return;}
 if(($old['state']??null)==='delivered'){echo '<p>Entrega registrada; no se permite repetir.</p>';return;}
 $target=$gestion?'/gestion/index.php?p=expedientes&amp;id='.rawurlencode($id).'&amp;revision=1':'?step=expedientes';
 if($gestion&&$same&&in_array($old['state']??null,['pending_review','approved','pdf_ready'],true)){
  echo '<details><summary>Devolver para correcciones</summary><form method="post" action="'.$target.'"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'"><input type="hidden" name="review_hash" value="'.tmiPreviewH($s['hash']).'"><label>Correcciones necesarias<textarea name="reason" maxlength="300" required></textarea></label><button name="action" value="report_return">Registrar devolución</button></form></details>';
 }
 if($same&&($old['state']??null)==='changes_requested'){echo '<p>Corrige el informe y sincroniza una nueva versión antes de presentarlo.</p><p>'.tmiPreviewH($old['reason']??'').'</p>';return;}
 $action=$same&&($old['state']??null)==='pending_review'?'approve':'submit';
 if($same&&in_array($old['state']??null,['approved','pdf_ready'],true)){
 echo '<p>Aprobacion vigente en la version consultada. Envio bloqueado.</p>';
 if(isset($old['pdf_export']['pdf_sha256'])&&is_string($old['pdf_export']['pdf_sha256'])&&preg_match('/^[a-f0-9]{64}$/D',$old['pdf_export']['pdf_sha256'])){
 $pdfHash=$old['pdf_export']['pdf_sha256'];
 $hidden='<input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'"><input type="hidden" name="review_hash" value="'.tmiPreviewH($s['hash']).'"><input type="hidden" name="pdf_hash" value="'.tmiPreviewH($pdfHash).'">';
 echo '<p>PDF registrado · huella '.tmiPreviewH(substr($pdfHash,0,12)).'</p><form method="post" action="'.$target.'">'.$hidden.'<button '.($gestion?'formtarget="_blank"':'').' name="action" value="report_pdf_download">'.($gestion?'Previsualizar PDF':'Descargar PDF privado').'</button></form>';
 if(($old['state']??null)==='approved')echo '<form method="post" action="'.$target.'">'.$hidden.'<label><input type="checkbox" name="visual_checked" value="1" required> He revisado todas las páginas y confirmo que este PDF exacto cumple el formato oficial TMI: portada violeta, doble marco dorado, emblema original, páginas claras con cabecera y pie corporativos, títulos morados, numeración y texto aprobado sin cambios.</label><button name="action" value="report_pdf_visual_approve">Aprobar PDF visualmente</button></form>';
 else{
 echo '<p>PDF aprobado visualmente. Envio real bloqueado.</p>';
 if(($old['delivery']['state']??null)==='prepared_blocked')echo '<p>Correo preparado y registrado. No enviado.</p>';
 else echo '<form method="post" action="'.$target.'">'.$hidden.'<label>Correo autorizado del consultante<input class="field" type="email" name="recipient" maxlength="254" required autocomplete="off"></label><label>Referencia del consentimiento de entrega<input class="field" name="delivery_consent_ref" minlength="8" maxlength="160" pattern="[A-Za-z0-9_-]+" required></label><label><input type="checkbox" name="delivery_confirmed" value="1" required> Confirmo el destinatario, la autorizacion vigente para recibir el PDF por correo y el archivo aprobado. Solo preparar, no enviar.</label><button name="action" value="report_delivery_prepare">Autorizar la entrega de este PDF</button></form>';
 }
 }
 if(($old['state']??null)==='approved'){
 if(isset($old['pdf_export']))echo '<p>Exportacion registrada; comprueba el archivo antes de aprobar.</p>';
 else echo '<form method="post" action="'.$target.'"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'"><input type="hidden" name="review_hash" value="'.tmiPreviewH($s['hash']).'"><button name="action" value="report_pdf_export">Generar PDF aprobado</button></form>';
 }
 }
 else{
 echo '<form method="post" action="'.$target.'"><input type="hidden" name="csrf" value="'.tmiPreviewH($csrf).'"><input type="hidden" name="id" value="'.tmiPreviewH($id).'"><input type="hidden" name="review_hash" value="'.tmiPreviewH($s['hash']).'">';
 if($action==='submit')echo '<label>Referencia de la fuente autorizada<input class="field" name="source_ref" required minlength="8" maxlength="160" pattern="[A-Za-z0-9_-]+"></label><label><input type="checkbox" name="session_verified" value="1" required> He comprobado la fuente de sesion y su autorizacion especifica.</label><label><input type="checkbox" name="consent_verified" value="1" required> He verificado el consentimiento vigente para el tratamiento de la sesion y sus datos.</label><button name="action" value="report_submit">Presentar a revision</button>';
 else echo '<label><input type="checkbox" name="quality_checked" value="1" required> He comprobado identidad, diez apartados, fidelidad a la sesion, dos oraciones, seis afirmaciones, confidencialidad y ausencia de diagnosticos.</label><label><input type="checkbox" name="reader_confirmed" value="1" required> Apruebo el contenido de esta version concreta del informe.</label><button name="action" value="report_approve">Registrar aprobacion</button>';
 echo '</form>';
 }
}
function tmiReviewAdminSelfTest():int{
 $r=['id'=>str_repeat('a',24),'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial','service'=>'registros','appointment_status'=>'completed','drive_job'=>['completed_at'=>1,'folder'=>'folder-fixture-123','documents'=>['03'=>'report-fixture-123']]];
 $r['preparation_authorization']=['reference'=>$r['id'],'preparation'=>true,'transcription'=>true,'ai_processing'=>true,'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001'];
 $m=['id'=>'report-fixture-123','mimeType'=>'application/vnd.google-apps.document','trashed'=>false,'shared'=>false,'parents'=>['folder-fixture-123'],'appProperties'=>['tmi_ref'=>'TMI-'.$r['id'],'tmi_slot'=>'03']];
 $doc=['documentId'=>$m['id'],'revisionId'=>'revision-fixture-1'];
 $n=0;$reject=function(callable $f)use(&$n){try{$f();}catch(DomainException $e){$n++;return;}throw new LogicException('Unsafe review admin operation');};
 if(tmiReviewAdminTarget($r,$m,$doc)!==$doc['revisionId'])throw new LogicException('Target mismatch');$n++;
 foreach([['shared'=>true],['parents'=>['wrong-folder']],['trashed'=>true],['appProperties'=>['tmi_ref'=>'TMI-'.$r['id'],'tmi_slot'=>'02']]] as $bad)$reject(fn()=>tmiReviewAdminTarget($r,array_replace($m,$bad),$doc));
 $reject(fn()=>tmiReviewAdminTarget($r,$m,array_replace($doc,['documentId'=>'wrong-doc'])));
 $s=['id'=>$r['id'],'document'=>$m['id'],'revision'=>$doc['revisionId'],'record'=>[],'authorization'=>$r['preparation_authorization']];
 $r['meet_evidence']=['document'=>'FIXTURE-SESSION'];
 $r['preparation_authorization']['evidence_ref']='FIXTURE-SESSION';
 $r['report_sync']=['source'=>'chatgpt_manual','registered_at'=>1,'notes'=>'FIXTURE-SESSION','authorization_hash'=>hash('sha256',json_encode($r['preparation_authorization'],JSON_THROW_ON_ERROR)),'documents'=>['03'=>['document'=>$m['id'],'hash'=>tmiReportReviewRevision($doc['revisionId'])]]];
 $s['authorization']=$r['preparation_authorization'];
 $e=['session_verified'=>true,'consent_verified'=>true,'source_ref'=>'FIXTURE-SESSION'];
 $bad=$r;unset($bad['report_sync']);$reject(fn()=>tmiReviewAdminApply($s,$bad,'submit',$e,2));
 $bad=$r;$bad['report_sync']['documents']['03']['hash']=str_repeat('b',64);$reject(fn()=>tmiReviewAdminApply($s,$bad,'submit',$e,2));
 $reject(fn()=>tmiReviewAdminApply($s,$r,'submit',array_replace($e,['source_ref'=>'WRONG-SOURCE']),2));
 $next=tmiReviewAdminApply($s,$r,'submit',$e,2);
 if($next['state']!=='pending_review')throw new LogicException('Submit mismatch');$n++;
 $bad=$r;$bad['report_review']=$next;$reject(fn()=>tmiReviewAdminApply($s,$bad,'submit',$e,3));
 $bad=$r;$bad['preparation_authorization']['withdrawn']=true;$reject(fn()=>tmiReviewAdminApply($s,$bad,'submit',$e,3));
 return $n;
}
