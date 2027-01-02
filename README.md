[![WHMCS crypto payment gateway by 01Pay](.github/banner.png)](https://01pay.io/integrations/whmcs/)

# WHMCS crypto payment gateway

A payment module for hosting, VPS, VPN and SaaS billing. Clients pay WHMCS invoices in USDT, Bitcoin, Litecoin and other coins; WHMCS closes the invoice and renews the service.

**[Download 01pay-whmcs.zip](https://github.com/01pay-io/whmcs-crypto-payment-gateway/releases/latest/download/01pay-whmcs.zip)** · [Setup guide](https://01pay.io/integrations/whmcs/) · [Create an account](https://app.01pay.io/?lang=en#register) · [API reference](https://app.01pay.io/docs)

| | |
|---|---|
| Works with | WHMCS 8 |
| Version | 1.1.0 |
| Coins | USDT, USDC, BTC, ETH, SOL, BNB, TRX, LTC, DOGE and others on 24 networks |
| Fee | 0.4% of each credited payment, no monthly cost |
| Chargebacks | None: a confirmed crypto transfer cannot be reversed |
| License | MIT |

## How it works

1. The client chooses 01Pay in WHMCS and gets to the payment page.
2. They pick a coin and a network and pay from any wallet by address or QR code. The amount holds for 60 minutes.
3. 01Pay confirms the transfer in the network and notifies the module. WHMCS marks the invoice as paid.

The money goes to your 01Pay balance in dollars. On EVM networks and Solana you can also have it sent [straight to your own wallet](https://01pay.io/non-custodial-crypto-payment-gateway/).

## Install

1. Download `01pay-whmcs.zip` and unpack it.
2. Copy the `modules` folder to the root of your WHMCS installation.
3. In the admin open **Setup → Payments → Payment Gateways** and turn on 01Pay.
4. Enter the gateway address, API key and webhook secret.
5. Create a test invoice and pay it.

You need three things from the [01Pay dashboard](https://app.01pay.io):

| Setting | Where to get it |
|---|---|
| Gateway address | `https://app.01pay.io` |
| API key | **API keys**, with two permissions: create and read invoices. Withdrawal rights are not needed |
| Webhook secret | **Webhooks**, the signing secret |

## Store currency

Invoices may be in euros, zlotys, liras and more than 130 other currencies. 01Pay converts the amount at the current rate, and WHMCS records the payment in the currency of the client. You can leave **Convert To For Processing** empty.

## Good to know

- After payment the usual WHMCS automation runs: services are renewed and activated.
- Add Funds works too, because in WHMCS a top-up is an invoice.
- Several systems on one account: set an order number prefix.

## Minimum amounts

| Coin | Network | Invoices from |
|---|---|---|
| USDT, USDC | Polygon | $1 |
| USDT, USDC, BNB | BNB Smart Chain | $2 |
| USDT, USDC, SOL | Solana | $2 |
| USDC, ETH | Base | $1 / $2 |
| USDT | TRON (TRC-20) | $10 |
| BTC | Bitcoin Lightning | $1 |
| BTC | Bitcoin | $20 |
| LTC, DOGE, BCH, DASH | own networks | $5 |
| ETH | Ethereum | $20 |

The [full list of coins and networks](https://01pay.io/accept/) is on the site.

## When the invoice counts as paid

A client coming back to the site proves nothing, so the module does not rely on it:

- The webhook is signed with HMAC-SHA256. The module checks the signature and refuses a request older than five minutes.
- It then ignores the body and reads the payment from the API itself.
- The invoice closes only if the payment is confirmed, the number matches and the amount is not lower than required.
- A repeated webhook does not pay twice. Money that arrives after the time ran out is credited to your balance, and what to do with the invoice is up to you.

## If something does not work

| What happens | What to check |
|---|---|
| The payment button shows an error | The gateway address, the API key and its two permissions |
| The payment went through but the invoice did not close | Your site opens from the internet over https; the signing secret was copied in full |
| A coin is missing | The amount is at least the coin's minimum |

## FAQ

### What if the client pays less than the invoice?

The invoice stays open. The client sees the remainder and can add it to the same address within 60 minutes.

### Will a repeated notification add the payment twice?

No. The module checks whether this payment has already been recorded.

### Are there modules for other billing systems?

Yes: [Blesta](https://github.com/01pay-io/blesta-crypto-payment-gateway), [WISECP](https://github.com/01pay-io/wisecp-crypto-payment-gateway), [FOSSBilling](https://github.com/01pay-io/fossbilling-crypto-payment-gateway) and [Paymenter](https://github.com/01pay-io/paymenter-crypto-payment-gateway).

### Do I need to be a developer?

No. You upload the module, paste a key and a secret, and make a test payment.

### How much does it cost?

The module is free. 01Pay takes 0.4% of each credited payment. See [pricing](https://01pay.io/pricing/).

## Help

Bugs and ideas: open an issue, without API keys and customer data. Your account or a payment: [support@01pay.io](mailto:support@01pay.io). Vulnerabilities: see [SECURITY.md](SECURITY.md).

## More from 01Pay

- Shops: [WooCommerce](https://github.com/01pay-io/woocommerce-crypto-payment-gateway) · [PrestaShop](https://github.com/01pay-io/prestashop-crypto-payment-gateway) · [Magento 2](https://github.com/01pay-io/magento-2-crypto-payment-gateway) · [OpenCart](https://github.com/01pay-io/opencart-crypto-payment-gateway) · [Easy Digital Downloads](https://github.com/01pay-io/easy-digital-downloads-crypto-payment-gateway) · [Paid Memberships Pro](https://github.com/01pay-io/paid-memberships-pro-crypto-payment-gateway)
- Hosting billing: [Blesta](https://github.com/01pay-io/blesta-crypto-payment-gateway) · [WISECP](https://github.com/01pay-io/wisecp-crypto-payment-gateway) · [FOSSBilling](https://github.com/01pay-io/fossbilling-crypto-payment-gateway) · [Paymenter](https://github.com/01pay-io/paymenter-crypto-payment-gateway)
- Forums and game servers: [XenForo](https://github.com/01pay-io/xenforo-crypto-payment-gateway) · [Invision Community](https://github.com/01pay-io/invision-community-crypto-payment-gateway) · [Azuriom](https://github.com/01pay-io/azuriom-crypto-payment-gateway)
- SDKs: [Node.js and TypeScript](https://github.com/01pay-io/crypto-payment-gateway-nodejs) · [Python](https://github.com/01pay-io/crypto-payment-gateway-python) · [PHP](https://github.com/01pay-io/crypto-payment-gateway-php) · [Laravel](https://github.com/01pay-io/crypto-payment-gateway-laravel) · [Go](https://github.com/01pay-io/crypto-payment-gateway-go) · [C# and .NET](https://github.com/01pay-io/crypto-payment-gateway-dotnet) · [Java and Kotlin](https://github.com/01pay-io/crypto-payment-gateway-java) · [Ruby](https://github.com/01pay-io/crypto-payment-gateway-ruby)
- Telegram bots: [Python](https://github.com/01pay-io/telegram-crypto-payments-python) · [Node.js](https://github.com/01pay-io/telegram-crypto-payments-nodejs)
- [MCP server for AI agents](https://github.com/01pay-io/crypto-payments-mcp-server) · [Postman collection](https://github.com/01pay-io/crypto-payment-api-postman)

## License

[MIT](LICENSE). Made by [01Pay](https://01pay.io). WHMCS is a trademark of its owner, who is not affiliated with this module.
