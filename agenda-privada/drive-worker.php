<?php
declare(strict_types=1);
// Draft worker: not wired into production. One remote write per invocation.
if(!defined('DIR_PRIVATE')||!function_exists('tmiExpedientLookup')||!function_exists('tmiLiveLedgerStore')){http_response_code(404);exit;}
require_once __DIR__.'/document-cases.php';
function tmiExpedientWriteStep(string $id,string $token,string $parent,array $templateIds):string{
 if(PHP_SAPI!=='cli'||!defined('TMI_DRIVE_WORKER_APPROVED')||TMI_DRIVE_WORKER_APPROVED!==true)throw new DomainException('Gestor Drive bloqueado.');
 if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new DomainException('Referencia inválida.');
 $r=tmiDocumentCaseStore(fn(array &$rows)=>tmiLiveFind($rows,$id));
 if(($r['pilot_one_euro']??false)||!tmiDocumentCaseChannel($r))throw new DomainException('Solo reservas comerciales.');
 $plan=tmiExpedientPlan($token,$r,$parent,$templateIds);
 $key=$plan['reference'];$folder=$plan['folder'];$slot='folder';$existing=$folder;
 if($folder!==null){
   $slot='';
   foreach($plan['documents'] as $s=>$doc)if($doc['existing']===null){$slot=$s;break;}
   if($slot===''){
     tmiDocumentCaseStore(function(array &$rows)use($id,$parent,$folder,$plan){
       foreach($rows as &$row)if($row['id']===$id){
         tmiDriveExpedientKey($row);$job=$row['drive_job']??[];
         if(isset($job['parent'])&&$job['parent']!==$parent||isset($job['folder'])&&$job['folder']!==$folder)throw new DomainException('Destino cambiado.');
         $docs=array_map(fn($d)=>$d['existing'],$plan['documents']);
         foreach($job['documents']??[] as $s=>$fid)if(($docs[$s]??null)!==$fid)throw new DomainException('Documento previo no coincide.');
         if(isset($job['attempt'])){ $a=$job['attempt']['slot'];if($a!=='folder'&&!isset($docs[$a]))throw new DomainException('Intento pendiente no conciliado.'); }
         $job['parent']=$parent;$job['folder']=$folder;$job['documents']=$docs;unset($job['attempt']);$row['drive_job']=$job;return;
       }
       throw new DomainException('Reserva no encontrada.');
     });
     return 'complete';
   }
   $existing=null;
 }
 // Persist an attempt before remote mutation. Never repeat an uncertain POST.
 $claim=tmiDocumentCaseStore(function(array &$rows)use($id,$slot,$parent,$folder,$plan){
   foreach($rows as &$row)if($row['id']===$id){
     tmiDriveExpedientKey($row);
     if(($row['pilot_one_euro']??false)||!tmiDocumentCaseChannel($row)||isset($row['cancellation_in_progress'])||isset($row['reschedule_in_progress']))throw new DomainException('Reserva no apta.');
     $job=$row['drive_job']??[];
     if(isset($job['parent'])&&$job['parent']!==$parent)throw new DomainException('Destino cambiado; revisión manual.');
     if(isset($job['folder'])&&$folder!==$job['folder'])throw new DomainException('Carpeta no coincide; revisión manual.');
     if(isset($job['attempt'])){
       $a=$job['attempt'];$found=$a['slot']==='folder'?$folder:($plan['documents'][$a['slot']]['existing']??null);
       if($found===null)throw new DomainException('Escritura anterior incierta; revisar Drive sin repetir.');
       if($a['slot']==='folder')$job['folder']=$found;else $job['documents'][$a['slot']]=$found;
       unset($job['attempt']);
     }
     if(isset($job['documents']))foreach($job['documents'] as $s=>$fid)if(($plan['documents'][$s]['existing']??null)!==$fid)throw new DomainException('Documento previo no encontrado; revisión manual.');
     $job['parent']=$parent;if($folder!==null)$job['folder']=$folder;
     $job['attempt']=['slot'=>$slot,'at'=>time(),'nonce'=>bin2hex(random_bytes(16))];
     $row['drive_job']=$job;return $job['attempt']['nonce'];
   }
   throw new DomainException('Reserva no encontrada.');
 });
 $fields='?fields=id,mimeType,parents,appProperties';
 if($slot==='folder')$out=tmiDriveRequest($token,'POST','/files'.$fields,tmiDriveFolderPayload($r,$parent));
 else{$doc=$plan['documents'][$slot];$out=tmiDriveRequest($token,'POST','/files/'.rawurlencode(tmiDriveId($doc['template'])).'/copy'.$fields,tmiDriveCopyPayload($key,$folder,$slot,$doc['name']));}
 $fid=tmiDriveId($out['id']??'');
 if(($out['mimeType']??null)!==($slot==='folder'?'application/vnd.google-apps.folder':'application/vnd.google-apps.document')||($out['parents']??null)!==[$slot==='folder'?$parent:$folder]||($out['appProperties']['tmi_ref']??null)!==$key||($slot!=='folder'&&($out['appProperties']['tmi_slot']??null)!==$slot))throw new DomainException('Escritura no verificada; revisión manual.');
 tmiDocumentCaseStore(function(array &$rows)use($id,$slot,$fid,$claim){
   foreach($rows as &$row)if($row['id']===$id){
     if(($row['drive_job']['attempt']['nonce']??null)!==$claim)throw new DomainException('Intento cambiado; revisión manual.');
     if($slot==='folder')$row['drive_job']['folder']=$fid;else $row['drive_job']['documents'][$slot]=$fid;
     unset($row['drive_job']['attempt']);return;
   }
   throw new DomainException('Reserva no encontrada.');
 });
 return 'created';
}
