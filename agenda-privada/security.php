<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiAdminSessionFresh(array $s,int $now):bool{
    return ($s['auth']??false)===true&&is_int($s['auth_at']??null)&&is_int($s['last_seen']??null)&&$s['auth_at']<=$now&&$s['last_seen']<=$now&&$now-$s['auth_at']<43200&&$now-$s['last_seen']<1800;
}
function tmiAdminLoginLimit(string $secret):void{
    if(!tmiPreviewPrivateMode(DIR_PRIVATE,0700))throw new RuntimeException('Private directory');
    $path=DIR_PRIVATE.'/admin-login-rate.json';
    if(is_link($path))throw new RuntimeException('Unsafe rate file');
    $fp=fopen($path,'c+b');if(!$fp)throw new RuntimeException('Rate file');
    try{
        if(!flock($fp,LOCK_EX)||!tmiPreviewPrivateMode($path,0600))throw new RuntimeException('Rate lock');
        $raw=stream_get_contents($fp,65536);if($raw===false)throw new RuntimeException('Rate read');
        $rows=$raw===''?[]:json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($rows))throw new RuntimeException('Rate format');
        $now=time();foreach($rows as $k=>$v)if(!is_array($v)||($v['until']??0)<=$now)unset($rows[$k]);
        // Only the server-observed peer address, not client-controlled proxy headers.
        $peer=(string)($_SERVER['REMOTE_ADDR']??'unknown');
        $key=hash_hmac('sha256',$peer,$secret);
        $r=$rows[$key]??['until'=>$now+300,'count'=>0];
        if($r['count']>=10||(!isset($rows[$key])&&count($rows)>=256))throw new DomainException('Demasiados intentos. Inténtalo más tarde.');
        $r['count']++;$rows[$key]=$r;
        $out=json_encode($rows,JSON_THROW_ON_ERROR);
        rewind($fp);if(!ftruncate($fp,0)||fwrite($fp,$out)!==strlen($out)||!fflush($fp))throw new RuntimeException('Rate write');
    }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function tmiAdminSecuritySelfTest():int{
    $now=2000000000;$s=['auth'=>true,'auth_at'=>$now-60,'last_seen'=>$now-1];
    if(!tmiAdminSessionFresh($s,$now))throw new LogicException('Session fresh');
    foreach([['auth'=>false],['auth_at'=>$now-43200],['last_seen'=>$now-1800],['last_seen'=>$now+1],['auth_at'=>'123']] as $bad)if(tmiAdminSessionFresh(array_replace($s,$bad),$now))throw new LogicException('Expired session accepted');
    return 6;
}
