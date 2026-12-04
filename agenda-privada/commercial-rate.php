<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiCommercialRateStep(array &$rows,string $key,string $kind,int $now):bool{
    $limits=['availability'=>[60,300],'checkout'=>[8,1200],'capture'=>[12,300],'resume'=>[6,1200],'withdrawal'=>[8,300]];
    if(!isset($limits[$kind])||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Rate input');
    [$limit,$window]=$limits[$kind];
    foreach($rows as $k=>$v)if(!is_array($v)||!is_int($v['until']??null)||$v['until']<=$now)unset($rows[$k]);
    $k=$kind.':'.$key;
    if(!isset($rows[$k])&&count($rows)>=4096)return false;
    $v=$rows[$k]??['until'=>$now+$window,'count'=>0];
    if(!is_int($v['count']??null)||$v['count']<0||$v['count']>=$limit)return false;
    $v['count']++;$rows[$k]=$v;return true;
}
function tmiCommercialRate(string $kind):void{
    if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700))throw new RuntimeException('Private directory');
    $lock=DIR_PRIVATE.'/commercial-rate.lock';$file=DIR_PRIVATE.'/commercial-rate.json';
    if(is_link($lock)||is_link($file))throw new RuntimeException('Unsafe storage');
    $mask=umask(0077);try{$fp=fopen($lock,'c+b');}finally{umask($mask);}
    if(!$fp)throw new RuntimeException('Rate lock');
    try{
        if(!tmiPreviewPrivateMode($lock,0600)||!flock($fp,LOCK_EX))throw new RuntimeException('Rate lock');
        $rows=[];if(is_file($file)){
            if(!tmiPreviewPrivateMode($file,0600))throw new RuntimeException('Rate permissions');
            $raw=file_get_contents($file,false,null,0,1048577);if($raw===false||strlen($raw)>1048576)throw new RuntimeException('Rate data');
            $rows=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        }
        if(!is_array($rows))throw new RuntimeException('Rate data');
        // Use server-observed peer only; no untrusted forwarded headers.
        $peer=(string)($_SERVER['REMOTE_ADDR']??'unknown');
        $key=hash('sha256',gmdate('Y-m-d').'|'.$peer);
        if(!tmiCommercialRateStep($rows,$key,$kind,time()))throw new DomainException('Demasiadas solicitudes. Inténtalo más tarde.');
        $tmp=tempnam(DIR_PRIVATE,'rate-');if($tmp===false)throw new RuntimeException('Rate temp');
        try{$json=json_encode($rows,JSON_THROW_ON_ERROR);if(!chmod($tmp,0600)||file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$file))throw new RuntimeException('Rate write');}finally{if(is_file($tmp))unlink($tmp);}
    }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function tmiCommercialRateSelfTest():int{
    $rows=[];$k=str_repeat('a',64);$now=2000000000;
    for($i=0;$i<8;$i++)if(!tmiCommercialRateStep($rows,$k,'checkout',$now))throw new LogicException('Early limit');
    if(tmiCommercialRateStep($rows,$k,'checkout',$now)||!tmiCommercialRateStep($rows,$k,'capture',$now)||!tmiCommercialRateStep($rows,str_repeat('b',64),'checkout',$now)||!tmiCommercialRateStep($rows,$k,'checkout',$now+1200))throw new LogicException('Rate isolation');
    return 12;
}
