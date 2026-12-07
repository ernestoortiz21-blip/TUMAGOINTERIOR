<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function manualStore(callable $fn):mixed{
 $file=DIR_PRIVATE.'/manual-reservations.json';$lock=DIR_PRIVATE.'/manual-reservations.lock';
 if(is_link($file)||is_link($lock))throw new RuntimeException('Almacenamiento inválido');
 $fp=fopen($lock,'c+b');if(!$fp)throw new RuntimeException('Bloqueo');
 try{if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Permisos');
 $rows=[];if(is_file($file)){if(!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('Permisos');$rows=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);if(!is_array($rows)||!array_is_list($rows))throw new RuntimeException('Registro inválido');}
 $old=$rows;$result=$fn($rows);
 if($old!==$rows){$tmp=tempnam(DIR_PRIVATE,'manual-');if(!$tmp)throw new RuntimeException('Archivo');try{$data=json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(!chmod($tmp,0600)||file_put_contents($tmp,$data)!==strlen($data)||!rename($tmp,$file))throw new RuntimeException('Escritura');}finally{if(is_file($tmp))unlink($tmp);}}
 return $result;
 }finally{flock($fp,LOCK_UN);fclose($fp);}
}

function tmiDocumentManualPaid(array $r):bool{
 return ($r['manual']??false)===true&&($r['status']??null)==='paid'&&is_int($r['paid_at']??null)&&$r['paid_at']>0&&is_int($r['price_cents']??null)&&$r['price_cents']>0&&in_array($r['currency']??null,['EUR','COP','USD','GBP'],true)&&in_array($r['payment_method']??null,['Bancolombia','ABANCA','Wise','PayPal externo','Efectivo','Otro'],true);
}
function tmiDocumentCaseChannel(array $r):bool{
 return ($r['checkout_channel']??null)==='commercial'||(($r['checkout_channel']??null)==='manual'&&tmiDocumentManualPaid($r));
}
function tmiDocumentCaseNormalize(array $r):array{
 $r['environment']='live';$r['checkout_channel']='manual';
 if(($r['drive_job']['folder']??null)==='')unset($r['drive_job']['folder']);
 return $r;
}
/* Lock commercial then manual, never in the opposite order. One case/store per write.
 * Never expose manual payments to PayPal or change the payment ledger validation.
 */
function tmiDocumentCaseStore(callable $fn):mixed{
 return tmiLiveLedgerStore(function(array &$commercial)use($fn){
  return manualStore(function(array &$manual)use(&$commercial,$fn){
   $web=array_values(array_filter($commercial,fn($r)=>($r['checkout_channel']??null)==='commercial'&&!($r['pilot_one_euro']??false)));
   $external=array_map('tmiDocumentCaseNormalize',$manual);
   $all=array_merge($web,$external);$ids=array_column($all,'id');
   if(count(array_unique($ids))!==count($ids))throw new DomainException('Referencia duplicada entre registros.');
   $before=$all;$result=$fn($all);
   if($before===$all)return $result;
   if(array_column($all,'id')!==$ids)throw new DomainException('No se permiten altas ni bajas desde el flujo documental.');
   $changed=[];foreach($all as $i=>$row)if($row!==$before[$i])$changed[]=$i;
   if(count($changed)!==1)throw new DomainException('Actualización documental múltiple no permitida.');
   $i=$changed[0];$row=$all[$i];$old=$before[$i];
   foreach(['id','service','status','price_cents','currency','payment_method','paid_at','capture','order','environment','checkout_channel','manual','start','end','consultant'] as $k)
    if(($row[$k]??null)!==($old[$k]??null))throw new DomainException('El flujo documental no modifica reservas ni pagos.');
   if($i<count($web)){foreach($commercial as &$v)if($v['id']===$row['id']){$v=$row;break;}}
   else{foreach($manual as &$v)if($v['id']===$row['id']){unset($row['environment'],$row['checkout_channel']);$v=$row;break;}}
   return $result;
  });
 });
}
