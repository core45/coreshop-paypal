# core45/coreshop-paypal

PayPal payment gateway for Coreshop (payment method ID 6).

International online payment gateway. Redirects the customer to PayPal for secure
payment via `srmklive/paypal` v3, and marks the order paid via the shared
`MarkOrderAsPaid` action from `core45/coreshop-payments-core` once PayPal confirms
the capture.

## Routes

| Method | URI | Name | Purpose |
|---|---|---|---|
| GET | `paypal/payment/success` | `paypal.payment.success` | Capture return — completes or fails the payment |
| GET | `paypal/payment/cancel` | `paypal.payment.cancel` | Customer cancelled at PayPal |
| GET | `paypal/payment/notification` | `paypal.payment.notification` | Logs whatever PayPal posts here; not currently acted on |

All three run in the `web` middleware group. This is not optional:
`PayPalPaymentMethod::processPayment()` and the success/cancel handlers both read
and write the session (`storeOrderSessionId()`, the `alert()` flash helper), and
routes loaded via `loadRoutesFrom()` carry no middleware unless wrapped explicitly.

## Configuration

`config/paypal.php` supplies `mode`, `sandbox`/`live` credentials, `currency` and the
other keys `PayPalClient::setApiCredentials()` expects — the whole array is passed
through verbatim, so its top-level shape must not be renamed. `active` and
`show_on_frontend` are additions on top of that shape, read by
`PayPalServiceProvider` when registering the method with the payment registry. Host
entries in `config/payment-methods.php` override them per key.

Environment flags: `PAYPAL_ENABLED`, `PAYPAL_MODE`, `PAYPAL_SANDBOX_CLIENT_ID`,
`PAYPAL_SANDBOX_CLIENT_SECRET`, `PAYPAL_LIVE_CLIENT_ID`, `PAYPAL_LIVE_CLIENT_SECRET`,
`PAYPAL_PAYMENT_ACTION`, `PAYPAL_CURRENCY`, `PAYPAL_NOTIFY_URL`, `PAYPAL_LOCALE`,
`PAYPAL_VALIDATE_SSL`.

## License

BSD-2-Clause. See `LICENSE`.
