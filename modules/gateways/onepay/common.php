<?php
if (!defined('WHMCS')) die('This file cannot be accessed directly');

function onepay_api(array $gw) { return new OnePay_Lite($gw['base_url'], $gw['api_key']); }

/**
 * A mark of this very invoice, made of its client's random uuid. Invoice numbers start again in a reinstalled WHMCS, and
 * two of them may share a 01Pay account: without the mark an old paid checkout could pay a new invoice.
 */
function onepay_mark($invoiceId)
{
    $inv = \WHMCS\Database\Capsule::table('tblinvoices')->where('id', (int)$invoiceId)->first();
    $client = $inv ? \WHMCS\Database\Capsule::table('tblclients')->where('id', $inv->userid)->first() : null;
    return empty($client->uuid) ? '' : 'x' . substr(hash('sha256', 'onepay:' . $client->uuid), 0, 10);
}

/** The id a payment is recorded under in WHMCS. */
function onepay_tx(array $c) { return isset($c['invoice']['id']) ? $c['invoice']['id'] : $c['id']; }

/**
 * WHMCS records payments in the client's own currency; with "Convert To For Processing" the checkout is in another one.
 * Close to the balance means the exchange rate moved since the client opened the page: the invoice is paid in full.
 */
function onepay_in_client_currency($invoiceId, $paid, $currency, $balance)
{
    $inv = \WHMCS\Database\Capsule::table('tblinvoices')->where('id', (int)$invoiceId)->first();
    $client = $inv ? \WHMCS\Database\Capsule::table('tblclients')->where('id', $inv->userid)->first() : null;
    $cur = $client ? \WHMCS\Database\Capsule::table('tblcurrencies')->where('id', $client->currency)->first() : null;
    if (!$cur || strtoupper($cur->code) === $currency) return $paid;
    $from = \WHMCS\Database\Capsule::table('tblcurrencies')->where('code', $currency)->first();
    if (!$from || (float)$from->rate <= 0 || (float)$cur->rate <= 0) return $balance;
    $sum = round($paid / (float)$from->rate * (float)$cur->rate, 2);
    return $balance > 0 && abs($sum - $balance) <= max(0.02, $balance * 0.02) ? $balance : $sum;
}

/** Merchant order id for an invoice balance: the balance is part of it, so a changed balance gets a new checkout. */
function onepay_order_id(array $gw, $invoiceId, $amount)
{
    return OnePay_Lite::orderId(isset($gw['order_prefix']) ? $gw['order_prefix'] : 'whmcs-', $invoiceId . onepay_mark($invoiceId) . '-' . (int)round($amount * 100));
}

/** Parse "<prefix><invoice>[x<mark>]-<cents>[-rN]" back to the WHMCS invoice id, the amount and the mark. */
function onepay_invoice_from_order(array $gw, $orderId)
{
    $p = preg_quote(preg_replace('/[^\w.:\-#\/]/', '', isset($gw['order_prefix']) ? $gw['order_prefix'] : 'whmcs-'), '/');
    return preg_match('/^' . $p . '(\d+)(x[0-9a-f]{10})?-(\d+)(?:-r\d+)?$/', (string)$orderId, $m) ? array((int)$m[1], (int)$m[3], $m[2]) : null;
}

/** Creating is idempotent per order id, so this returns the same checkout on every page view.
    The checkout for this invoice balance: the same one while it can still be paid, a fresh one after it expired. */
function onepay_checkout_for(array $gw, $invoiceId, $amount, $currency)
{
    $api = onepay_api($gw);
    $sys = rtrim(\WHMCS\Config\Setting::getValue('SystemURL'), '/');
    $base = onepay_order_id($gw, $invoiceId, $amount);
    $price = OnePay_Order::price($amount, $currency);
    if (!$price) throw new RuntimeException('no price in ' . $currency);
    foreach (OnePay_Lite::tries(1) as $end) {
        try {
            $c = $api->createCheckout($price + array(
                'order_id' => $base . $end,
                'description' => mb_substr('Invoice #' . $invoiceId . ' · ' . \WHMCS\Config\Setting::getValue('CompanyName'), 0, 200, 'UTF-8'),
                'success_url' => $sys . '/viewinvoice.php?id=' . $invoiceId . '&paymentsuccess=true',
                'cancel_url' => $sys . '/viewinvoice.php?id=' . $invoiceId,
                'callback_url' => $sys . '/modules/gateways/callback/onepay.php',
            ));
        } catch (RuntimeException $e) {
            if ($e->getCode() === 409) continue; // the same sum was asked in another currency earlier
            throw $e;
        }
        if (in_array($c['status'], array('expired', 'underpaid_closed', 'late'), true)) continue;
        // Paid and already recorded, yet the invoice asks for money again (a refund, for example): a new payment is needed.
        if (OnePay_Lite::isPaid($c) && \WHMCS\Database\Capsule::table('tblaccounts')->where('transid', onepay_tx($c))->first()) continue;
        return $c;
    }
    throw new RuntimeException('too many expired checkouts for this invoice');
}

/** Apply a paid checkout to its invoice once. Returns a short status string. */
function onepay_settle(array $gw, array $c)
{
    if ($c['status'] === 'late') {
        logTransaction('onepay', array('checkout' => $c['id'], 'order' => $c['order_id'], 'amount' => OnePay_Order::money($c), 'error' => 'The payment came after the time to pay ran out. The invoice stays unpaid; the money is in your 01Pay account.'), 'Late');
    }
    if (!OnePay_Lite::isPaid($c)) return 'not paid';
    $parsed = onepay_invoice_from_order($gw, $c['order_id']);
    if (!$parsed) return 'not ours';
    list($invoiceId, $cents, $mark) = $parsed;
    if ($mark !== '' && $mark !== onepay_mark($invoiceId)) { // no mark: opened before the marks came
        logTransaction('onepay', array('checkout' => $c['id'], 'order' => $c['order_id'], 'error' => 'Paid for another invoice with this number. Check it by hand.'), 'Error');
        return 'not this invoice';
    }
    $currency = empty($c['price_currency']) ? 'USD' : $c['price_currency'];
    if ((int)round((empty($c['price_currency']) ? $c['amount_usd'] : $c['price_amount']) * 100) !== $cents) return 'amount mismatch';
    $invoiceId = checkCbInvoiceID($invoiceId, 'onepay');
    $tx = onepay_tx($c);
    checkCbTransID($tx); // exits if this payment was already recorded
    $inv = localAPI('GetInvoice', array('invoiceid' => $invoiceId));
    if (!isset($inv['result']) || $inv['result'] !== 'success') return 'invoice not found';
    if ($inv['status'] === 'Paid') {
        logTransaction('onepay', array('checkout' => $c['id'], 'invoice' => $tx, 'amount' => OnePay_Order::money($c), 'error' => 'The invoice was already paid by something else. The money is in your 01Pay account: refund it or add credit by hand.'), 'Error');
        return 'already paid';
    }
    addInvoicePayment($invoiceId, $tx, onepay_in_client_currency($invoiceId, $cents / 100, $currency, (float)(isset($inv['balance']) ? $inv['balance'] : 0)), 0, 'onepay');
    logTransaction('onepay', array('checkout' => $c['id'], 'invoice' => $tx, 'status' => $c['status']), 'Success');
    return 'paid';
}
