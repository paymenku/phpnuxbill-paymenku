# Paymenku Payment Gateway for PHPNuxBill

Accept QRIS, Virtual Account, e-wallet, and retail store payments in PHPNuxBill through [Paymenku](https://paymenku.com).

- Channels are loaded live from your Paymenku merchant account, so you never edit a channel list by hand.
- The customer picks a channel, sees the fee for it, and is sent to the Paymenku payment page.
- Packages are activated by the signed Paymenku webhook. The customer can also press **Check for Payment**.

API documentation: https://docs.paymenku.com

## Requirements

- PHPNuxBill with the Plugin Manager (tested on 2025.10.25)
- PHP 7.4 or newer with cURL
- MySQL or MariaDB (the plugin uses `GET_LOCK` so a webhook and a manual check never activate a package twice)
- A Paymenku merchant account: `sk_test_…` key for sandbox, `sk_live_…` key for production (requires KYC)

## Installation

**Plugin Manager:** Admin → Plugin Manager → Payment Gateway → Paymenku → Install.

**From the GitHub URL:** Admin → Plugin Manager → install from URL → `https://github.com/paymenku/phpnuxbill-paymenku`.

**Manual:**

1. Copy `paymenku.php` to `system/paymentgateway/`.
2. Copy the contents of `ui/` to `system/paymentgateway/ui/`.

The repo ships the gateway twice, at the root and under `paymentgateway/`. The Plugin Manager list install copies the repo root, while the install-from-URL option only copies a `paymentgateway/` folder. Keep both copies identical.

## Setup

1. Admin → Payment Gateway → **Paymenku**.
2. Paste your **API Key** and **Webhook Secret** from the Paymenku dashboard, then save.
3. The page now lists the channels active on your merchant. Tick the ones to offer and save.
4. Copy the **Callback URL** shown on the page (`https://your-billing/?_route=callback/paymenku`) into the callback URL setting in the Paymenku dashboard.
5. Enable **Paymenku** in the Payment Gateway list.
6. For hotspot customers, add Paymenku to the walled garden:

```
/ip hotspot walled-garden
add dst-host=paymenku.com
add dst-host=*.paymenku.com
```

Saved keys are never shown again on the settings page. Leave a field blank to keep the stored value.

## How it works

| Step | Endpoint |
|---|---|
| List channels (admin page, customer picker) | `GET /payment-channels` |
| Show the customer-side fee per channel | `GET /merchant/fee-calculator` |
| Create the payment | `POST /transaction/create` with `Idempotency-Key` = `reference_id` |
| Webhook | `POST ?_route=callback/paymenku` |
| Customer "Check for Payment" | `GET /check-status/{trx_id}` |

`reference_id` has the form `<prefix>-<payment id>-<channel>`, for example `NUX-42-qris`. If several PHPNuxBill installs share one Paymenku account, give each one its own **Reference Prefix**.

### Webhook security

- `X-PaymenKu-Signature` must equal `HMAC-SHA256(timestamp + "." + raw_body, webhook_secret)`. A missing header, a missing secret, or a bad signature returns `401`.
- `X-PaymenKu-Timestamp` older or newer than 5 minutes returns `401`.
- Before a package is activated, the plugin confirms `paid` with `GET /check-status`. A signed but stale or wrong payload cannot activate anything.
- Activation runs once per payment. Replayed webhooks answer `already_paid`.
- A paid amount lower than the order price is not activated, and the admin gets a Telegram alert.

### Sandbox

With an `sk_test_` key, transactions are created in sandbox mode and paid through the Paymenku simulator. **Sandbox Activation** decides whether a completed sandbox payment activates the package. Keep it on **No** for a production billing that is only testing the connection. Payments whose `is_sandbox` flag does not match the key type are ignored.

### Status mapping

| Paymenku | PHPNuxBill |
|---|---|
| `pending` | 1 unpaid |
| `paid` | 2 paid, package activated |
| `expired`, `failed` | 3 failed |
| `cancelled` | 4 cancelled |
| `refunded` | unchanged, Telegram alert to the admin |

A payment that arrives after an expiry is still activated, since the customer has paid.

## License

MIT
