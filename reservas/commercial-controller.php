<?php
declare(strict_types=1);
if(!defined('TMI_AGENDA_INTERNAL')||TMI_AGENDA_INTERNAL!==true){http_response_code(404);exit;}
function tmiPublicCommercialRoute(string $step,string $method):never{
    // Hard release lock. No session, credentials or provider requests while closed.
    require_once __DIR__.'/../agenda-privada/release-policy.php';
    try{$allowed=tmiPublicReleaseAllowed(tmiReleasePolicyConfig());}catch(Throwable $e){$allowed=false;}
    if(!$allowed){http_response_code(503);header('Content-Type: text/html; charset=UTF-8');echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Agenda no disponible</title><link rel="stylesheet" href="/reservas/agenda.css?v=5"><main class="wrap intro"><h1>Agenda todavía no disponible</h1><p>La contratación directa permanece cerrada.</p><a class="button" href="/#reservar">Calendario actual</a></main></html>';exit;}
    // Additional lock until the real form, legal review and operational tests are complete.
    http_response_code(503);exit('Contratación comercial pendiente de validación.');
}
