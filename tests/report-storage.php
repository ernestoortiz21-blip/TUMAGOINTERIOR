<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$root = sys_get_temp_dir().'/tmi-report-'.bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) throw new RuntimeException('Directorio temporal');
$module = dirname(__DIR__).'/agenda-privada';
try {
    mkdir($root.'/web/agenda', 0700, true);
    mkdir($root.'/.tmi-reservas', 0700);
    // booking-core resolves private storage relative to its own location.
    copy($module.'/booking-core.php', $root.'/web/agenda/booking-core.php');
    define('TMI_AGENDA_INTERNAL', true);
    require $root.'/web/agenda/booking-core.php';
    foreach (['consent-admin','google-calendar','google-drive','google-docs','report-review',
              'report-review-admin','report-pdf'] as $name) require $module.'/'.$name.'.php';

    // Generate a single-page PDF with a real object table and synthetic text.
    $stream = "BT /F1 14 Tf 50 700 Td (Informe ficticio TMI) Tj ET\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $bytes = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $i => $object) {
        $offsets[] = strlen($bytes);
        $bytes .= ($i+1)." 0 obj\n".$object."\nendobj\n";
    }
    $xref = strlen($bytes);
    $bytes .= "xref\n0 6\n0000000000 65535 f \n";
    foreach ($offsets as $offset) $bytes .= sprintf("%010d 00000 n \n", $offset);
    $bytes .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

    $id = str_repeat('a', 24);
    $rev = 'fixture-revision-001';
    $doc = 'fixture-document-03';
    $r = ['id'=>$id,'environment'=>'live','status'=>'paid','checkout_channel'=>'commercial',
          'service'=>'registros','appointment_status'=>'completed','drive_job'=>['completed_at'=>1,'documents'=>['03'=>$doc]],
          'preparation_authorization'=>['reference'=>$id,'preparation'=>true,'transcription'=>true,'ai_processing'=>true,
          'sensitive_data'=>true,'delivery'=>true,'withdrawn'=>false,'evidence_ref'=>'FIXTURE-001']];
    $r['report_review'] = tmiReportReviewTransition($r,'submit',$doc,$rev,
        ['session_verified'=>true,'consent_verified'=>true,'source_ref'=>'FIXTURE-001'],1);
    $r['report_review'] = tmiReportReviewTransition($r,'approve',$doc,$rev,
        ['reader_confirmed'=>true,'quality_checked'=>true],2);
    $plan = tmiReportPdfPlan($r,$rev,$rev,$bytes);
    $hash = $plan['pdf_sha256'];
    tmiReportPdfPersist($id,$plan,$bytes);
    tmiReportPdfPersist($id,$plan,$bytes);
    $path = tmiReportPdfPath($id,$hash);
    if (!tmiPreviewPrivateMode($path,0600) || tmiReportPdfReadBytes($id,$hash) !== $bytes)
        throw new RuntimeException('Almacenamiento o integridad');
    file_put_contents($path,str_replace('ficticio','alterado',$bytes));
    try {
        tmiReportPdfReadBytes($id,$hash);
        throw new RuntimeException('Se aceptó el PDF alterado');
    } catch (DomainException $expected) {}
    echo "PDF sintético generado, aprobado, persistido y verificado. Alteración rechazada.\n";
} finally {
    foreach (glob($root.'/.tmi-reservas/*') ?: [] as $file) unlink($file);
    if (is_file($root.'/web/agenda/booking-core.php')) unlink($root.'/web/agenda/booking-core.php');
    foreach (['/.tmi-reservas','/web/agenda','/web',''] as $suffix)
        if (is_dir($root.$suffix)) rmdir($root.$suffix);
}
