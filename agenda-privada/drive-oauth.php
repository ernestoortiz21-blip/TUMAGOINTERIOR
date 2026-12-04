<?php
declare(strict_types=1);
// Isolated OAuth module. Requires authenticated controller, CSRF check and active session.
if(!defined('DIR_PRIVATE')||!function_exists('tmiGoogleTokenRequest')){http_response_code(404);exit;}
const TMI_DRIVE_REDIRECT='https://tumagointerior.es/agenda-privada/?step=drive';
const TMI_DRIVE_SCOPE='https://www.googleapis.com/auth/drive.file';
function tmiDriveOAuthConfig():array{
 $file=DIR_PRIVATE.'/drive-oauth.json';
 if(is_link($file)||!tmiPreviewPrivateMode($file,0600))throw new DomainException('Configuración Drive privada pendiente.');
 $raw=file_get_contents($file,false,null,0,16385);
 if(!is_string($raw)||strlen($raw)>16384)throw new DomainException('Configuración Drive inválida.');
 $w=json_decode($raw,true,16,JSON_THROW_ON_ERROR)['web']??[];
 if(!is_string($w['client_id']??null)||!str_ends_with($w['client_id'],'.apps.googleusercontent.com')||!is_string($w['client_secret']??null)||strlen($w['client_secret'])<10||!in_array(TMI_DRIVE_REDIRECT,$w['redirect_uris']??[],true))throw new DomainException('Cliente OAuth Drive inválido.');
 return $w;
}
function tmiDriveOAuthStart():string{
 if(session_status()!==PHP_SESSION_ACTIVE)throw new DomainException('Sesión requerida.');
 $c=tmiDriveOAuthConfig();$state=bin2hex(random_bytes(32));$v=bin2hex(random_bytes(32));
 $_SESSION['tmi_drive_oauth']=['state'=>$state,'verifier'=>$v,'expires'=>time()+600];
 return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$c['client_id'],'redirect_uri'=>TMI_DRIVE_REDIRECT,'response_type'=>'code','scope'=>TMI_DRIVE_SCOPE,'access_type'=>'offline','prompt'=>'consent','state'=>$state,'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$v,true)),'+/','-_'),'='),'code_challenge_method'=>'S256']);
}
function tmiDriveOAuthValidate(array $p,string $state,string $code,int $now):void{
 if(!is_string($p['state']??null)||!hash_equals($p['state'],$state)||!is_string($p['verifier']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['verifier'])||!is_int($p['expires']??null)||$p['expires']<$now||$code===''||strlen($code)>4096)throw new DomainException('Autorización Drive caducada o inválida.');
}
function tmiDriveOAuthCallback(string $state,string $code):void{
 if(session_status()!==PHP_SESSION_ACTIVE)throw new DomainException('Sesión requerida.');
 $p=$_SESSION['tmi_drive_oauth']??[];unset($_SESSION['tmi_drive_oauth']);
 tmiDriveOAuthValidate($p,$state,$code,time());$c=tmiDriveOAuthConfig();
 $r=tmiGoogleTokenRequest(['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'code'=>$code,'code_verifier'=>$p['verifier'],'redirect_uri'=>TMI_DRIVE_REDIRECT,'grant_type'=>'authorization_code']);
 if(!is_string($r['refresh_token']??null)||$r['refresh_token']===''||!in_array(TMI_DRIVE_SCOPE,explode(' ',(string)($r['scope']??'')),true))throw new DomainException('Permiso persistente Drive no concedido.');
 $file=DIR_PRIVATE.'/drive-state.json';
 if(is_link($file)||(file_exists($file)&&!tmiPreviewPrivateMode($file,0600)))throw new DomainException('Almacenamiento Drive inseguro.');
 $tmp=tempnam(DIR_PRIVATE,'drive-state-');if($tmp===false)throw new RuntimeException('Almacenamiento Drive.');
 try{
 if(!chmod($tmp,0600))throw new RuntimeException('Permisos Drive.');
 $json=json_encode(['refresh'=>$r['refresh_token'],'client_hash'=>hash('sha256',$c['client_id'])],JSON_THROW_ON_ERROR);
 if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$file))throw new RuntimeException('Almacenamiento Drive.');
 }finally{if(file_exists($tmp))unlink($tmp);}
}
function tmiDriveAccess():string{
 $c=tmiDriveOAuthConfig();$file=DIR_PRIVATE.'/drive-state.json';
 if(is_link($file)||!tmiPreviewPrivateMode($file,0600))throw new DomainException('Autoriza Drive primero.');
 $raw=file_get_contents($file,false,null,0,16385);if(!is_string($raw)||strlen($raw)>16384)throw new DomainException('Estado Drive inválido.');
 $d=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
 if(!is_string($d['refresh']??null)||($d['client_hash']??null)!==hash('sha256',$c['client_id']))throw new DomainException('Renueva la autorización Drive.');
 $r=tmiGoogleTokenRequest(['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'refresh_token'=>$d['refresh'],'grant_type'=>'refresh_token']);
 return $r['access_token'];
}
