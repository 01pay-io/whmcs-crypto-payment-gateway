<?php
/**
 * 01Pay — crypto payments for WHMCS.
 * The client clicks "Pay now", picks a coin on the 01Pay page and pays. The invoice is
 * marked paid by the signed webhook (callback/onepay.php), after a fresh API check.
 */
if (!defined('WHMCS')) die('This file cannot be accessed directly');
require_once __DIR__ . '/onepay/OnePayLite.php';
require_once __DIR__ . '/onepay/OnePayOrder.php';
require_once __DIR__ . '/onepay/common.php';

function onepay_MetaData()
{
    return array('DisplayName' => '01Pay — Crypto (USDT, BTC, ETH and more)', 'APIVersion' => '1.1', 'DisableLocalCreditCardInput' => true);
}

function onepay_config()
{
    return array(
        'FriendlyName' => array('Type' => 'System', 'Value' => '01Pay — Crypto (USDT, BTC, ETH and more)'),
        'base_url' => array('FriendlyName' => '01Pay address', 'Type' => 'text', 'Size' => '50', 'Description' => 'The 01Pay address: https://app.01pay.io'),
        'api_key' => array('FriendlyName' => 'API key', 'Type' => 'password', 'Size' => '60', 'Description' => 'Dashboard → API keys. Scopes: "Create invoices" and "Read invoices" only.'),
        'webhook_secret' => array('FriendlyName' => 'Webhook secret', 'Type' => 'password', 'Size' => '60', 'Description' => 'Dashboard → Webhooks: endpoint <code>https://your-whmcs/modules/gateways/callback/onepay.php</code>, then paste the signing secret here.'),
        'order_prefix' => array('FriendlyName' => 'Order id prefix', 'Type' => 'text', 'Size' => '12', 'Default' => 'whmcs-', 'Description' => 'Keeps ids unique if several systems share one 01Pay account.'),
    );
}

function onepay_link($params)
{
    if (OnePay_Order::price(1000, $params['currency']) === null) {
        return '<div class="alert alert-warning">01Pay does not convert ' . htmlspecialchars($params['currency'], ENT_QUOTES, 'UTF-8') . '. Set "Convert To For Processing" to USD in the gateway settings.</div>';
    }
    try {
        $c = onepay_checkout_for($params, (int)$params['invoiceid'], (float)$params['amount'], $params['currency']);
    } catch (Exception $e) {
        logTransaction('onepay', array('invoice' => $params['invoiceid'], 'error' => $e->getMessage()), 'Error');
        return '<div class="alert alert-danger">Crypto payments are unavailable right now. Please try again in a minute.</div>';
    }
    if (OnePay_Lite::isPaid($c)) return '<div class="alert alert-success">Payment received — the invoice will update in a moment.</div>';
    return '<a class="btn btn-primary" href="' . htmlspecialchars($c['pay_url'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($params['langpaynow'], ENT_QUOTES, 'UTF-8') . '</a>';
}
