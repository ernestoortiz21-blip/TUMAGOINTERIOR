<?php
declare(strict_types=1);
// Draft adapter; not loaded by the production controller.
if (!defined('DIR_PRIVATE')) { http_response_code(404); exit; }
require_once __DIR__.'/document-cases.php';
function tmiDriveRequest(string $token, string $method, string $path, ?array $body=null): array {
    if (!preg_match('/^[A-Za-z0-9._~+\/-]+$/D',$token) || !in_array($method,['GET','POST'],true) || !str_starts_with($path,'/files') || preg_match('/[\r\n]/',$path)) throw new DomainException('Solicitud Drive inválida.');
    $ch=curl_init('https://www.googleapis.com/drive/v3'.$path);
    if (!$ch) throw new RuntimeException('Drive no disponible.');
    try {
        $opts=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json','Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2];
        if ($body!==null) $opts[CURLOPT_POSTFIELDS]=json_encode($body,JSON_THROW_ON_ERROR);
        curl_setopt_array($ch,$opts);
        $raw=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        if (!is_string($raw)||$status<200||$status>=300) throw new RuntimeException('Drive: resultado no confirmado (HTTP '.$status.').');
        $out=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($out)) throw new RuntimeException('Respuesta Drive inválida.');
        return $out;
    } finally {curl_close($ch);}
}
function tmiDriveId(string $id): string {
    if (!preg_match('/^[A-Za-z0-9_-]{10,200}$/D',$id)) throw new DomainException('Identificador Drive inválido.');
    return $id;
}
function tmiDriveExpedientKey(array $r): string {
    if (($r['environment']??null)!=='live'||($r['status']??null)!=='paid'||($r['appointment_status']??'scheduled')!=='scheduled'||(!tmiDocumentManualPaid($r)&&(!is_string($r['capture']??null)||!preg_match('/^[A-Z0-9]{8,40}$/D',$r['capture'])))||!is_string($r['id']??null)||!preg_match('/^[a-f0-9]{24}$/D',$r['id'])) throw new DomainException('Reserva pagada y vigente requerida.');
    return 'TMI-'.$r['id'];
}
function tmiDriveFolderPayload(array $r,string $parent): array {
    $key=tmiDriveExpedientKey($r);
    return ['name'=>$key,'mimeType'=>'application/vnd.google-apps.folder','parents'=>[tmiDriveId($parent)],'appProperties'=>['tmi_ref'=>$key]];
}
function tmiDriveCopyPayload(string $key,string $parent,string $slot,string $name): array {
    if(!preg_match('/^TMI-[a-f0-9]{24}$/D',$key)||!preg_match('/^0[1-7]$/D',$slot)||$name==='') throw new DomainException('Plantilla inválida.');
    return ['name'=>$name,'parents'=>[tmiDriveId($parent)],'appProperties'=>['tmi_ref'=>$key,'tmi_slot'=>$slot]];
}
