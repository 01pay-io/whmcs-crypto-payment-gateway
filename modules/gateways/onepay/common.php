<?php
if (!defined('WHMCS')) die('This file cannot be accessed directly');

function onepay_api(array $gw) { return new OnePay_Lite($gw['base_url'], $gw['api_key']); }

/** Merchant order id for an invoice balance: the balance is part of it, so a changed balance gets a new checkout. */
function onepay_order_id(array $gw, $invoiceId, $amount, $n = 0)
{
    $base = OnePay_Lite::orderId(isset($gw['order_prefix']) ? $gw['order_prefix'] : 'whmcs-', $invoiceId . '-' . (int)round($amount * 100));
    return $n ? $base . '-r' . $n : $base;
}

/** Parse "<prefix><invoice>-<cents>[-rN]" back to the WHMCS invoice id. */
function onepay_invoice_from_order(array $gw, $orderId)
{
    $p = preg_quote(preg_replace('/[^\w.:\-#\/]/', '', isset($gw['order_prefix']) ? $gw['order_prefix'] : 'whmcs-'), '/');
    return preg_match('/^' . $p . '(\d+)-(\d+)(?:-r\d+)?$/', (string)$orderId, $m) ? array((int)$m[1], (int)$m[2]) : null;
}

/** Creating is idempotent per order id, so this returns the same checkout on every page view.
    The checkout for this invoice balance: the same one while it can still be paid, a fresh one after it expired. */
function onepay_checkout_for(array $gw, $invoiceId, $amount)
{
    $api = onepay_api($gw);
    $sys = rtrim(\WHMCS\Config\Setting::getValue('SystemURL'), '/');
    for ($n = 0; $n < 6; $n++) {
        $order = onepay_order_id($gw, $invoiceId, $amount, $n);
        $c = $api->createCheckout(array(
            'order_id' => $order, 'amount_usd' => round($amount, 2),
            'description' => substr('Invoice #' . $invoiceId . ' · ' . \WHMCS\Config\Setting::getValue('CompanyName'), 0, 200),
            'success_url' => $sys . '/viewinvoice.php?id=' . $invoiceId . '&paymentsuccess=true',
            'cancel_url' => $sys . '/viewinvoice.php?id=' . $invoiceId,
            'callback_url' => $sys . '/modules/gateways/callback/onepay.php',
        ));
        if (!in_array($c['status'], array('expired', 'underpaid_closed', 'late'), true)) return $c;
    }
    throw new RuntimeException('too many expired checkouts for this invoice');
}

/** Apply a paid checkout to its invoice once. Returns a short status string. */
function onepay_settle(array $gw, array $c)
{
    if (!OnePay_Lite::isPaid($c)) return 'not paid';
    $parsed = onepay_invoice_from_order($gw, $c['order_id']);
    if (!$parsed) return 'not ours';
    list($invoiceId, $cents) = $parsed;
    if ((int)round($c['amount_usd'] * 100) !== $cents) return 'amount mismatch';
    $invoiceId = checkCbInvoiceID($invoiceId, 'onepay');
    $tx = isset($c['invoice']['id']) ? $c['invoice']['id'] : $c['id'];
    checkCbTransID($tx); // exits if this payment was already recorded
    $inv = localAPI('GetInvoice', array('invoiceid' => $invoiceId));
    if (!isset($inv['result']) || $inv['result'] !== 'success') return 'invoice not found';
    if ($inv['status'] === 'Paid') return 'already paid';
    addInvoicePayment($invoiceId, $tx, $cents / 100, 0, 'onepay');
    logTransaction('onepay', array('checkout' => $c['id'], 'invoice' => $tx, 'status' => $c['status']), 'Success');
    return 'paid';
}
