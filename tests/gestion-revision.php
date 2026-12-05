<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('DIR_PRIVATE', __DIR__.'/unused-fixture');
function tmiPreviewH(string $s):string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
foreach (['consent-admin','report-review','google-calendar','google-drive','google-docs','report-review-admin'] as $name)
    require __DIR__.'/../agenda-privada/'.$name.'.php';
$cases=tmiReportReviewSelfTest()+tmiReviewAdminSelfTest();
$hash=str_repeat('a',64);
$s=['id'=>str_repeat('a',24),'document'=>'fixture-document','hash'=>$hash];
foreach ([
    ['pending_review',[],['report_approve','report_return'],['report_delivery_prepare']],
    ['approved',['pdf_export'=>['pdf_sha256'=>$hash]],['report_pdf_download','report_pdf_visual_approve'],['report_delivery_prepare']],
    ['pdf_ready',['pdf_export'=>['pdf_sha256'=>$hash]],['report_delivery_prepare','report_return'],['report_pdf_visual_approve']],
    ['changes_requested',['reason'=>'<editar>'],['&lt;editar&gt;'],['report_approve','report_delivery_prepare','<editar>']],
    ['pdf_ready',['delivery'=>['state'=>'uncertain']],[],['<form','report_return']]
] as [$state,$extra,$required,$forbidden]) {
    ob_start();
    tmiReviewAdminRenderSnapshot($s+['record'=>['revision_hash'=>$hash,'state'=>$state]+$extra],'fixture-csrf',true);
    $html=ob_get_clean();
    foreach($required as $needle) if(!str_contains($html,$needle)) throw new RuntimeException("Falta $needle en $state");
    foreach($forbidden as $needle) if(str_contains($html,$needle)) throw new RuntimeException("Acción inesperada en $state");
    if(str_contains($html,'<form') && (!str_contains($html,'action="/gestion/index.php?') || !str_contains($html,'fixture-csrf')))
        throw new RuntimeException('Destino o CSRF incorrecto');
    $cases++;
}
echo "Gestión documental: $cases comprobaciones correctas\n";
