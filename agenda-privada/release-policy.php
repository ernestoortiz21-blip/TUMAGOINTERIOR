<?php
declare(strict_types=1);
if(!defined('DIR_PRIVATE')){http_response_code(404);exit;}
function tmiReleasePolicyChecks(array $p):array{
    $checks=[];
    $checks['Conservación y eliminación documentadas']=($p['retention_reviewed']??false)===true;
    $checks['Proveedores y transferencias revisados']=($p['processors_reviewed']??false)===true;
    $checks['Información de privacidad aprobada']=($p['privacy_reviewed']??false)===true;
    $checks['Desistimiento y atención de derechos revisados']=($p['consumer_rights_reviewed']??false)===true;
    $checks['Fiscalidad y facturación revisadas']=($p['tax_reviewed']??false)===true;
    $checks['Seguridad y restauración de copias verificadas']=($p['security_reviewed']??false)===true;
    $checks['Pruebas integrales verificadas']=($p['integration_reviewed']??false)===true;
    $checks['Migración desde Calendly revisada']=($p['migration_reviewed']??false)===true;
    return $checks;
}
function tmiReleasePolicyConfig():array{
    $path=DIR_PRIVATE.'/release-agenda.json';
    if(!is_file($path)||!tmiPreviewPrivateMode($path,0600))return [];
    $raw=file_get_contents($path,false,null,0,16385);
    if($raw===false||strlen($raw)>16384)throw new DomainException('Configuración de lanzamiento no válida.');
    $v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($v)||($v['schema']??null)!==1)throw new DomainException('Versión de lanzamiento no válida.');
    return $v;
}
function tmiPublicReleaseAllowed(array $p):bool{
    // Deliberate code-level lock: policy flags alone never expose the public checkout.
    return defined('TMI_PUBLIC_CONTROLLER_APPROVED')&&TMI_PUBLIC_CONTROLLER_APPROVED===true&&($p['public_enabled']??false)===true&&!in_array(false,tmiReleasePolicyChecks($p),true);
}
function tmiReleasePolicySelfTest():int{
    $p=['retention_reviewed'=>true,'processors_reviewed'=>true,'privacy_reviewed'=>true,'consumer_rights_reviewed'=>true,'tax_reviewed'=>true,'security_reviewed'=>true,'integration_reviewed'=>true,'migration_reviewed'=>true,'public_enabled'=>true];
    $codeApproved=defined('TMI_PUBLIC_CONTROLLER_APPROVED')&&TMI_PUBLIC_CONTROLLER_APPROVED===true;
    if(count(array_filter(tmiReleasePolicyChecks($p)))!==8||tmiPublicReleaseAllowed($p)!==$codeApproved)throw new LogicException('Release lock');
    if(tmiPublicReleaseAllowed(array_replace($p,['public_enabled'=>false]))||tmiPublicReleaseAllowed([]))throw new LogicException('Private release gate');
    $n=2;foreach(array_keys($p) as $k){if($k==='public_enabled')continue;$bad=$p;$bad[$k]='true';if(count(array_filter(tmiReleasePolicyChecks($bad)))!==7||tmiPublicReleaseAllowed($bad))throw new LogicException('Invalid review accepted');$n++;}
    return $n;
}
