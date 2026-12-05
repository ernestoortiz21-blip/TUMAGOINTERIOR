<?php
declare(strict_types=1);
if (!defined('TMI_AGENDA_INTERNAL')) { http_response_code(404); exit; }

foreach (['live-operations','google-calendar','drive-oauth','google-drive','google-docs',
          'report-review-admin','report-pdf','report-delivery'] as $module) {
    require_once __DIR__.'/../agenda-privada/'.$module.'.php';
}

function tmiPreviewH(string $s):string { return gh($s); }

function gestionReportAction(string $action, array $post):void {
    tmiReviewAdminRequire();
    $id=gs($post['id']??null);
    $revision=gs($post['review_hash']??null);
    $pdf=gs($post['pdf_hash']??null);
    switch ($action) {
        case 'report_submit':
        case 'report_approve':
        case 'report_return':
            tmiReviewAdminSave($id,substr($action,7),$revision,[
                'source_ref'=>gs($post['source_ref']??null),
                'session_verified'=>($post['session_verified']??null)==='1',
                'consent_verified'=>($post['consent_verified']??null)==='1',
                'reader_confirmed'=>($post['reader_confirmed']??null)==='1',
                'quality_checked'=>($post['quality_checked']??null)==='1',
                'reason'=>gs($post['reason']??null)
            ]);
            break;
        case 'report_pdf_export':
            tmiReportPdfExportApproved($id,$revision);
            break;
        case 'report_pdf_download':
            tmiReportPdfSendPrivate(tmiReportPdfReviewedAction($id,$revision,$pdf,false,false),true);
        case 'report_pdf_visual_approve':
            tmiReportPdfReviewedAction($id,$revision,$pdf,true,($post['visual_checked']??null)==='1');
            break;
        case 'report_delivery_prepare':
            tmiReportDeliveryPrepare($id,$revision,$pdf,gs($post['recipient']??null),
                gs($post['delivery_consent_ref']??null),($post['delivery_confirmed']??null)==='1');
            break;
        default:
            throw new DomainException('Operación documental desconocida.');
    }
    header('Location: '.gu(['p'=>'expedientes','id'=>$id,'revision'=>'1']),true,303);
    exit;
}
