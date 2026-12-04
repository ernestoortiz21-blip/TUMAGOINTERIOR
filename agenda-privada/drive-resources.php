<?php
declare(strict_types=1);
// Server-side validation of explicitly selected Drive files. No permission grants or remote writes.
if(!defined('DIR_PRIVATE')||!function_exists('tmiDriveRequest')){http_response_code(404);exit;}
function tmiDriveResourceSlots():array{
 return ['parent'=>'Carpeta de consultantes','01'=>'Ficha y consentimiento','02'=>'Estudio numerológico privado','03'=>'Informe integral','04'=>'Procesamiento de transcripción','06'=>'Oraciones y afirmaciones','07'=>'Revisión, entrega y seguimiento'];
}
function tmiDriveResourceIds(array $input):array{
 $slots=tmiDriveResourceSlots();$out=[];$seen=[];
 foreach($slots as $slot=>$label){
  $id=$input[$slot]??null;
  if(!is_string($id)||trim($id)==='')throw new DomainException('Falta seleccionar: '.$label);
  try{tmiDriveId($id);}catch(DomainException $e){throw new DomainException('Identificador no válido en: '.$label);}
  if(isset($seen[$id]))throw new DomainException('No reutilices el mismo archivo en varios campos.');
  $seen[$id]=true;$out[$slot]=$id;
 }
 if(count($input)!==count($out))throw new DomainException('Selección no reconocida.');
 return $out;
}
function tmiDriveResourceValidate(string $slot,string $id,array $f):void{
 if(($f['id']??null)!==$id||($f['trashed']??null)!==false)throw new DomainException('Recurso Drive no confirmado.');
 $folder=$slot==='parent';
 if(($f['mimeType']??null)!==($folder?'application/vnd.google-apps.folder':'application/vnd.google-apps.document'))throw new DomainException('Tipo de archivo incorrecto.');
 $c=$f['capabilities']??[];
 if(($folder?($c['canAddChildren']??false):($c['canCopy']??false))!==true)throw new DomainException('Permisos insuficientes para la operación.');
 if(($f['shared']??null)!==false||isset($f['driveId']))throw new DomainException('Selecciona recursos privados de Mi unidad.');
}
function tmiDriveResourceCheck(string $token,array $input):array{
 $ids=tmiDriveResourceIds($input);
 foreach($ids as $slot=>$id){
  $f=tmiDriveRequest($token,'GET','/files/'.rawurlencode($id).'?'.http_build_query(['fields'=>'id,mimeType,trashed,shared,driveId,capabilities(canAddChildren,canCopy)']));
  tmiDriveResourceValidate((string)$slot,$id,$f);
 }
 return $ids;
}
function tmiDriveResourceSelfTest():int{
 $n=0;$reject=function(callable $fn)use(&$n){try{$fn();}catch(DomainException $e){$n++;return;}throw new LogicException('Invalid resource accepted');};
 $ids=[];foreach(tmiDriveResourceSlots() as $s=>$label)$ids[$s]='fixture-file-'.$s;
 if(tmiDriveResourceIds($ids)!==$ids)throw new LogicException('Invalid resource map');$n++;
 $bad=$ids;$bad['01']=$ids['parent'];$reject(fn()=>tmiDriveResourceIds($bad));
 $bad=$ids;unset($bad['02']);$reject(fn()=>tmiDriveResourceIds($bad));
 $bad=$ids;$bad['unexpected']='fixture-file-xx';$reject(fn()=>tmiDriveResourceIds($bad));
 $f=['id'=>$ids['parent'],'mimeType'=>'application/vnd.google-apps.folder','trashed'=>false,'shared'=>false,'capabilities'=>['canAddChildren'=>true]];
 tmiDriveResourceValidate('parent',$ids['parent'],$f);$n++;
 $bad=$f;$bad['shared']=true;$reject(fn()=>tmiDriveResourceValidate('parent',$ids['parent'],$bad));
 $bad=$f;$bad['capabilities']['canAddChildren']=false;$reject(fn()=>tmiDriveResourceValidate('parent',$ids['parent'],$bad));
 $bad=$f;$bad['trashed']=true;$reject(fn()=>tmiDriveResourceValidate('parent',$ids['parent'],$bad));
 $reject(fn()=>tmiDriveResourceValidate('01',$ids['parent'],$f));
 return $n;
}
