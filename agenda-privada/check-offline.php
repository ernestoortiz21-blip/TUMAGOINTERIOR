<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
date_default_timezone_set('Europe/Madrid');
define('TMI_AGENDA_INTERNAL',true);
foreach(['booking-core','legal-core','commercial-release','security','live-payment-contract','live-ledger','live-transport','google-calendar','live-availability','live-notifications','live-flow-test','live-operations','live-calendar','live-appointments','live-reschedule','live-refunds','live-form','live-checkout','public-availability','live-return','commercial-checkout','commercial-session','withdrawal','numerology','spiritual-draft','session-processing','prayer-draft','consultant-dashboard','google-drive','drive-resources','consultant-expedient','drive-worker','drive-queue','google-docs','preparation-plan','preparation-markers','preparation-worker','report-review-admin','report-pdf','report-delivery','report-transport','report-queue','consent-admin','meet-evidence','document-sync'] as $module)require_once __DIR__.'/'.$module.'.php';
$tests=['tmiLiveContractSelfTest','tmiLiveLedgerSelfTest','tmiLiveAvailabilitySelfTest','tmiLiveFlowSelfTest','tmiLiveNotificationSelfTest','tmiLiveOperationsSelfTest','tmiLiveReturnSelfTest','tmiLiveFormSelfTest','tmiLiveCheckoutSelfTest','tmiLiveRescheduleSelfTest','tmiLiveRefundSelfTest','tmiAdminSecuritySelfTest','tmiReleasePolicySelfTest','tmiPublicHoldSelfTest','tmiCommercialSelfTest','tmiCommercialSessionSelfTest','tmiCommercialRateSelfTest','tmiWithdrawalSelfTest','tmiNumerologySelfTest','tmiSpiritualSelfTest','tmiSessionSelfTest','tmiPrayerSelfTest','tmiConsultantDashboardSelfTest','tmiConsultantWorkSelfTest','tmiDriveResourceSelfTest','tmiDriveQueueSelfTest','tmiDocsReplacementSelfTest','tmiPreparationSelfTest','tmiPreparationMarkerSelfTest','tmiPreparationWorkerSelfTest','tmiReportReviewSelfTest','tmiReviewAdminSelfTest','tmiReportPdfSelfTest','tmiReportPdfReviewSelfTest','tmiReportDeliverySelfTest','tmiReportTransportSelfTest','tmiReportQueueSelfTest','tmiConsentSelfTest','tmiMeetEvidenceSelfTest','tmiMeetConsentSelfTest','tmiSyncSelfTest'];
$failed=0;$total=0;
foreach($tests as $test){try{$n=$test();$total+=$n;echo $test.': '.$n." OK\n";}catch(Throwable $e){$failed++;fwrite(STDERR,$test.': '.get_class($e)." FAILED\n");}}
foreach(['Asia/Kathmandu','Pacific/Chatham','Africa/Nairobi','America/Bogota','Europe/Madrid','UTC'] as $zone)if(!isset(TMI_ZONES[$zone])){$failed++;fwrite(STDERR,"Missing timezone\n");}
try{$total+=tmiScheduleSelfTest();echo "Schedule: OK\n";}catch(Throwable $e){$failed++;fwrite(STDERR,"Schedule regression\n");}
$timeCases=[
 ['2026-12-05T00:00:00Z','UTC','12:00 AM'],
 ['2026-12-05T12:00:00Z','UTC','12:00 PM'],
 ['2026-12-05T14:30:00Z','America/Bogota','09:30 AM'],
 ['2026-12-05T14:30:00Z','Europe/Madrid','03:30 PM'],
 ['2026-07-05T14:30:00Z','Europe/Madrid','04:30 PM'],
 ['2026-12-05T20:30:00Z','Asia/Kathmandu','06/12/2026 02:15 AM']
];foreach($timeCases as [$iso,$tz,$want]){if(tmiPreviewLocal(strtotime($iso),$tz,strlen($want)>8?'d/m/Y h:i A':'h:i A')!==$want){$failed++;fwrite(STDERR,"Booking time format regression\n");}else $total++;}
echo "Cases: $total; failed suites: $failed\n";exit($failed?1:0);
