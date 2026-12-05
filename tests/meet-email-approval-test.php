<?php
declare(strict_types=1);
define('DIR_PRIVATE', sys_get_temp_dir());
require __DIR__ . '/../gestion/meet/email-approval.php';
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejected(callable $f): void {
    try { $f(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Expected rejection');
}
$base = ['status'=>'pending_approval','version'=>1,'pdf'=>str_repeat('a',64),
 'consent'=>['version'=>1,'professional'=>true,'reference'=>'test']];
$admin='admin@example.test'; $now=1000000;
$s=$base; $token=meetEmailChallenge($s,$admin,$now);
rejected(function() use (&$s,$token,$now) { meetEmailDecision($s,$token,'other@example.test','APROBADO',$now); });
rejected(function() use (&$s,$token,$admin,$now) { meetEmailDecision($s,$token,$admin,'NO APROBADO',$now); });
rejected(function() use (&$s,$token,$admin,$now) { meetEmailDecision($s,$token,$admin,'APROBADO',$now+604800); });
check($s['status']==='pending_approval');
$changed=$s; $changed['pdf']=str_repeat('b',64);
rejected(function() use (&$changed,$token,$admin,$now) { meetEmailDecision($changed,$token,$admin,'APROBADO',$now); });
$revoked=$s; $revoked['consent']['professional']=false;
rejected(function() use (&$revoked,$token,$admin,$now) { meetEmailDecision($revoked,$token,$admin,'APROBADO',$now); });
check(meetEmailDecision($s,$token,$admin,'APROBADO',$now)==='approved');
rejected(function() use (&$s,$token,$admin,$now) { meetEmailDecision($s,$token,$admin,'APROBADO',$now); });
$s=$base; $token=meetEmailChallenge($s,$admin,$now);
check(meetEmailDecision($s,$token,$admin,'CORREGIR: revisar edad',$now)==='correction_requested');
check($s['correction']['notes']==='revisar edad');
echo "Email approval tests passed\n";
