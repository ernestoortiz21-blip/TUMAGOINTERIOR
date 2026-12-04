<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')||!function_exists('tmiDriveOAuthConfig')){http_response_code(404);exit;}
function tmiDriveAdminRender(string $csrf):void{
 if(session_status()!==PHP_SESSION_ACTIVE||!tmiAdminSessionFresh($_SESSION,time())){http_response_code(403);return;}
 $configured=false;$authorized=false;
 try{$c=tmiDriveOAuthConfig();$configured=true;
 $file=DIR_PRIVATE.'/drive-state.json';
 if(!is_link($file)&&tmiPreviewPrivateMode($file,0600)){
 $raw=file_get_contents($file,false,null,0,16385);
 if(is_string($raw)&&strlen($raw)<=16384){$d=json_decode($raw,true,16,JSON_THROW_ON_ERROR);$authorized=is_string($d['refresh']??null)&&$d['refresh']!==''&&($d['client_hash']??null)===hash('sha256',$c['client_id']);}
 }
 }catch(Throwable $e){}
 echo '<section class="admin"><h2>Google Drive · Expedientes</h2><p class="notice">Conexión independiente de Calendar. No crea expedientes ni modifica documentos.</p>';
 echo '<p>Cliente OAuth: '.($configured?'Configurado':'Pendiente de configuración privada').'</p><p>Autorización local: '.($authorized?'Guardada; acceso remoto aún no verificado':'Pendiente').'</p>';
 if($configured)echo '<form method="post" action="?step=drive"><input type="hidden" name="csrf" value="'.$csrf.'"><button class="primary" name="action" value="drive_connect">'.($authorized?'Renovar autorización':'Autorizar Google Drive').'</button></form>';
 if($authorized){
  try{
   $saved=tmiDriveResourceStore();
   echo '<p>Configuración documental: '.(!empty($saved['resources'])?'Guardada; última validación '.tmiPreviewH(date('d/m/Y H:i',$saved['verified_at'])):'Pendiente').'</p>';
   echo '<p><a class="secondary nextlink" href="?step=drive-picker">Seleccionar carpeta y plantillas</a></p>';
  }catch(Throwable $e){echo '<p>Configuración documental pendiente de revisión.</p>';}
 }
 echo '<p>Permiso limitado drive.file. No se modifican las plantillas originales.</p><p><a href="?step=expedientes">Volver a consultantes</a></p></section>';
}
