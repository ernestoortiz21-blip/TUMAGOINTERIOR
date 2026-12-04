<?php
declare(strict_types=1);
// Fixed hosted links; never use their return as proof of payment.
function tmiHostedPaymentLinks(): array {
 return [
 'tarot'=>['cents'=>3000,'url'=>'https://www.paypal.com/ncp/payment/ZHJBYV9EZ42MC'],
 'registros'=>['cents'=>6500,'url'=>'https://www.paypal.com/ncp/payment/3ULXZMG8B7CZL'],
 'umbral'=>['cents'=>6000,'url'=>'https://www.paypal.com/ncp/payment/J98N9ARAQV2LN'],
 'pilot'=>['cents'=>100,'url'=>'https://www.paypal.com/ncp/payment/E9CVPKHZ6BGCS']
 ];
}
