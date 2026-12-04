<?php
declare(strict_types=1);
// Private configuration; no remote mutations. Caller must authenticate and verify CSRF.
if(!defined('DIR_PRIVATE')||!function_exists('tmiDriveResourceCheck')){http_response_code(404);exit;}
function tmiDriveResourceStore(?array $replacement=null):array{
 if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700))throw new RuntimeException('Directorio privado no disponible.');
 $path=DIR_PRIVATE.'/drive-resources.json';$lock=DIR_PRIVATE.'/drive-resources.lock';
 if(is_link($path)||is_link($lock))throw new RuntimeException('Almacenamiento inseguro.');
 $mask=umask(0077);try{$fp=fopen($lock,'c+b');}finally{umask($mask);}
 if(!$fp)throw new RuntimeException('Bloqueo no disponible.');
 try{
  if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Bloqueo no disponible.');
  if($replacement!==null){
   $ids=tmiDriveResourceIds($replacement);
   $cfg=tmiDriveOAuthConfig();
   $data=['version'=>1,'client_hash'=>hash('sha256',$cfg['client_id']),'resources'=>$ids,'verified_at'=>time()];
   $tmp=tempnam(DIR_PRIVATE,'drive-resources-');if($tmp===false)throw new RuntimeException('Almacenamiento no disponible.');
   try{
    if(!chmod($tmp,0600))throw new RuntimeException('Permisos incorrectos.');
    $json=json_encode($data,JSON_THROW_ON_ERROR);
    if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path))throw new RuntimeException('Guardado no confirmado.');
   }finally{if(file_exists($tmp))unlink($tmp);}
   return $data;
  }
  if(!file_exists($path))return [];
  if(!tmiPreviewPrivateMode($path,0600))throw new RuntimeException('Permisos incorrectos.');
  $raw=file_get_contents($path,false,null,0,16385);
  if(!is_string($raw)||strlen($raw)>16384)throw new RuntimeException('Configuración inválida.');
  $d=json_decode($raw,true,16,JSON_THROW_ON_ERROR);$cfg=tmiDriveOAuthConfig();
  if(($d['version']??null)!==1||($d['client_hash']??null)!==hash('sha256',$cfg['client_id'])||!is_int($d['verified_at']??null))throw new DomainException('Vuelve a validar los recursos.');
  $d['resources']=tmiDriveResourceIds($d['resources']??[]);return $d;
 }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function tmiDriveResourceSave(array $input):array{
 if(session_status()!==PHP_SESSION_ACTIVE||!tmiAdminSessionFresh($_SESSION,time()))throw new DomainException('Acceso privado requerido.');
 $ids=tmiDriveResourceCheck(tmiDriveAccess(),$input);
 return tmiDriveResourceStore($ids);
}
