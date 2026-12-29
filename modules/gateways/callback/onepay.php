<?php
/** 01Pay webhook for WHMCS: verify the signature, ask the API, then mark the invoice paid. */
require_once __DIR__ . '/../../../init.php';
require_once __DIR__ . '/../../../includes/gatewayfunctions.php';
require_once __DIR__ . '/../../../includes/invoicefunctions.php';
require_once __DIR__ . '/../onepay/OnePayLite.php';
require_once __DIR__ . '/../onepay/common.php';

header('Content-Type: text/plain; charset=utf-8');
$gw = getGatewayVariables('onepay');
if (empty($gw['type'])) { http_response_code(503); exit('module not active'); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

$raw = file_get_contents('php://input', false, null, 0, 65537);
if (strlen($raw) > 65536) { http_response_code(413); exit; }
list($ts, $sig, $eid) = OnePay_Lite::headersFromServer();
$ev = OnePay_Lite::verifyWebhook($raw, $ts, $sig, $eid, $gw['webhook_secret']);
if (!$ev) { http_response_code(401); exit('bad signature'); }

$checkoutId = isset($ev['data']['checkout_id']) ? (string)$ev['data']['checkout_id'] : '';
if ($checkoutId === '') exit('ignored');
try {
    $c = onepay_api($gw)->getCheckout($checkoutId); // never trust the webhook body alone
} catch (Exception $e) {
    logTransaction('onepay', array('checkout' => $checkoutId, 'error' => $e->getMessage()), 'Error');
    http_response_code(502); exit('retry');
}
echo onepay_settle($gw, $c);
