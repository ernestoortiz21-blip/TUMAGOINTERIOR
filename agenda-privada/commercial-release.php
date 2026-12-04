<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
require_once __DIR__.'/release-policy.php';
require_once __DIR__.'/legal-core.php';
// Commercial phase approved by owner; private release policy and payment gates remain mandatory.
// This flag does not enable documentary automation or report delivery.
const TMI_PUBLIC_CONTROLLER_APPROVED=true;
function tmiCommercialReleaseBoot():void{
    if(!tmiPublicReleaseAllowed(tmiReleasePolicyConfig()))return;
    $legal=tmiLiveLegalConfig();
    if($legal['approved']!==true||!in_array($legal['tax_status'],['included','exempt'],true))throw new DomainException('Condiciones comerciales pendientes.');
    if(!defined('TMI_LIVE_LEGAL_VERSION'))define('TMI_LIVE_LEGAL_VERSION',$legal['terms_version']);
    if(!defined('TMI_LIVE_RELEASE_APPROVED'))define('TMI_LIVE_RELEASE_APPROVED',true);
}
function tmiLiveWorkerPermit():void{
    // A shutdown of new sales should not stop fulfillment of verified paid bookings.
    // The existing private pilot authorization remains separate.
    $cfg=tmiLiveTransportConfig();
    if(($cfg['private_pilot']??false)===true){tmiLiveTransportPermit($cfg);return;}
    $p=tmiReleasePolicyConfig();$l=tmiLiveLegalConfig();
    if(TMI_PUBLIC_CONTROLLER_APPROVED!==true||($p['fulfillment_enabled']??false)!==true||!($l['approved']??false)||!in_array($l['tax_status'],['included','exempt'],true))throw new DomainException('Procesamiento comercial no autorizado.');
    foreach(['retention_reviewed','processors_reviewed','privacy_reviewed','security_reviewed'] as $k)if(($p[$k]??false)!==true)throw new DomainException('Revisión de tratamiento pendiente.');
}
