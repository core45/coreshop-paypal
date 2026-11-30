# core45/coreshop-paypal

PayPal payment gateway for Coreshop (payment method ID 6, `PaymentMethodId::PayPal`).

International online payment gateway. Redirects the customer to PayPal for secure
payment via `srmklive/paypal` v3, and marks the order paid via the shared
`MarkOrderAsPaid` action from `core45/coreshop-payments-core` once PayPal confirms
the capture.

## PayPal developer account setup

Two credential pairs, selected by `PAYPAL_MODE`:

| `.env` variable | Used when | Config key |
|---|---|---|
| `PAYPAL_SANDBOX_CLIENT_ID` / `PAYPAL_SANDBOX_CLIENT_SECRET` | `PAYPAL_MODE=sandbox` | `paypal.sandbox.client_id` / `.client_secret` |
| `PAYPAL_LIVE_CLIENT_ID` / `PAYPAL_LIVE_CLIENT_SECRET` | `PAYPAL_MODE=live` | `paypal.live.client_id` / `.client_secret` |

Both pairs are the Client ID and Client Secret of a PayPal app — one sandbox app, one
live app — registered against a PayPal developer/business account. `config/paypal.php`
also ships a fixed sandbox `app_id` (`APP-80W284485P519543T`); `live.app_id` is empty
in this package.

The redirect targets are passed per-order in `application_context`
(`PayPalPaymentMethod::processPayment()`, `return_url`/`cancel_url` pointing at
`paypal.payment.success` and `paypal.payment.cancel`), not read from any config value —
nothing here is a fixed URL the app configures ahead of time.

**Confirm in the current PayPal developer dashboard:** the click-path to create a
sandbox/live app and retrieve its Client ID and Secret, and whether PayPal additionally
requires a registered redirect URI on the app itself. Only the four env vars the
credentials land in, which mode reads which pair, and how the redirect URLs are built
are verified from this package's code — dashboard requirements were not checked for
this task.

## How a payment flows

1. `PayPalPaymentMethod::processPayment()` creates a PayPal order with `intent: CAPTURE`
   (hard-coded; `PAYPAL_PAYMENT_ACTION` is only passed through to `srmklive/paypal`).
   One purchase unit carries `currency_code` (the order's `currency_code`, else
   `PAYPAL_CURRENCY`) and `value` = `orders.total / 100`, so the host must store
   `total` in minor units. No line items or customer data are sent to PayPal.
2. The PayPal order id is saved in `orders.payment_gateway_order_id`, the order's
   `session_id` is stored in the session (`order_session_id`), and the customer is
   redirected to PayPal's `approve` link. If PayPal returns no id or no approve link, or
   an exception is thrown, the customer is sent to `paypal.payment.cancel` or to the
   shared payment error handling (`handleError()` logs the failure).
3. After approval PayPal sends the browser to `paypal.payment.success?token=...`. The
   controller captures the order, finds the `Order` by `payment_gateway_order_id`, and:
   - `COMPLETED`: runs `MarkOrderAsPaid` (gateway name `PayPal`, which also deducts
     stock and sends the payment-received notification; it is idempotent, so a replayed
     return does not double-deduct), flashes a success alert and redirects to
     `front.checkout.payment.success`.
   - any other status: fires `PaymentFailed`, whose core listener releases the stock
     reservation, and redirects to `front.checkout.payment.failed`.
   - no matching order: logs a warning and redirects to `front.checkout.payment.failed`.
4. Cancel: `paypal.payment.cancel` fires `PaymentFailed` (reason `cancelled`) only for an
   order that matches the `token` query value on `orders.session_id`, is unpaid, and has
   `payment_gateway_name = 'PayPal'`. Any other request is redirected to
   `front.checkout.payment.failed` without side effects.

   **Known limitation:** the order lookup uses `orders.session_id = token`, but
   `PayPalPaymentMethod` stores the PayPal order id in `orders.payment_gateway_order_id`, and
   `session_id` holds the checkout's own identifier (a UUID), not the PayPal token. A cancel
   return therefore does not currently find the order, so `PaymentFailed` and the stock
   reservation release do not run on cancel. The reservation is released later by whatever
   expiry the host has (in the reference shop, the scheduled `ReleaseExpiredStockReservations`
   job).

There is no refund support in this package.

### Host duties

- Named routes `front.checkout.payment.success` and `front.checkout.payment.failed`
  (used with `OrderReturnReference::localizedRoute()` from payments-core).
- An `App\Models\Order` model with `payment_gateway_order_id`, `session_id`, `paid`,
  `payment_gateway_name`, `currency_code` and an integer minor-unit `total`.
- The `alert()` helper (SweetAlert) used for the success flash.
- `srmklive/paypal` v3 must be installed (config is the array in `config/paypal.php`).

## Sandbox testing

Set `PAYPAL_MODE=sandbox` with the sandbox pair and use PayPal sandbox buyer accounts.
Return URLs are built with `route()`, so they use the host's `APP_URL`: a customer
cannot return to `localhost` from PayPal's side unless the browser itself can reach it,
which is normally fine for local testing because the redirect happens in the browser.
Because confirmation depends on the browser returning, test the abandoned-tab case too.

## Troubleshooting

- Customer lands on the payment-failed page right after PayPal: check the log for
  `PayPal: no order matches the captured payment` (capture succeeded but no order holds
  that `payment_gateway_order_id`) or a non-`COMPLETED` capture status.
- Redirected to cancel immediately: PayPal returned no id or approve link; check
  credentials, `PAYPAL_MODE` and `PAYPAL_CURRENCY` (an unsupported currency is rejected
  by PayPal).
- Gateway missing from checkout: `PAYPAL_ENABLED` is false, or the host's
  `config/payment-methods.php` sets `6 => ['active' => false]`.
- Order stays unpaid after the customer paid: the browser never reached the success
  route (see "What confirms a payment"); the host's scheduled cleanup must handle it.

## Privacy

Only the order total and currency leave the shop to PayPal; the customer's identity is
collected by PayPal on its own pages. The notification route does not log request data.

## Installation

```bash
composer require core45/coreshop-paypal
php artisan vendor:publish --tag=paypal-config   # only to override defaults
php artisan shield:generate
php artisan filament:optimize-clear              # if this environment caches panel components
```

`shield:generate` has nothing package-specific to do today: `PayPalPlugin` is a no-op
beyond satisfying Filament's `Plugin` contract, and PayPal has no admin resource of its
own — it relies entirely on the shared `PaymentMethodsOverview` page from
`core45/coreshop-payments-core`. The step is kept for consistency with the shared
install sequence.

```dotenv
PAYPAL_ENABLED=false
PAYPAL_MODE=sandbox
PAYPAL_SANDBOX_CLIENT_ID=
PAYPAL_SANDBOX_CLIENT_SECRET=
PAYPAL_LIVE_CLIENT_ID=
PAYPAL_LIVE_CLIENT_SECRET=
PAYPAL_PAYMENT_ACTION=Sale
PAYPAL_CURRENCY=EUR
PAYPAL_NOTIFY_URL=
PAYPAL_LOCALE=en_US
PAYPAL_VALIDATE_SSL=true
```

Defaults: `PAYPAL_ENABLED=false`, `PAYPAL_MODE=sandbox`, credentials empty,
`PAYPAL_PAYMENT_ACTION=Sale`, `PAYPAL_CURRENCY=EUR`, `PAYPAL_NOTIFY_URL` empty,
`PAYPAL_LOCALE=en_US`, `PAYPAL_VALIDATE_SSL=true`; `show_on_frontend` is `true` in
the config file and has no env variable.

### What confirms a payment

`paypal/payment/notification` does not confirm anything. `PayPalController::notification()`
logs a fixed `'PayPal notification received'` string and returns — it never reads
PayPal's payload and never touches the order. The only route that marks an order paid
is `paypal/payment/success`, reached when the customer's browser returns from PayPal
and `PayPalController::success()` calls `capturePaymentOrder()`, gets
`status === 'COMPLETED'`, and runs `MarkOrderAsPaid`. If the customer abandons the tab
after paying and never returns to that route, the order is never confirmed. Do not
register `PAYPAL_NOTIFY_URL` expecting it to confirm orders — nothing treats it as a
source of truth.

### Verifying the install

- `php artisan route:list --path=paypal` — lists `paypal.payment.success`,
  `paypal.payment.cancel`, `paypal.payment.notification`, all `GET|HEAD`. Add `-v` to
  see the `web` middleware on each.
- `php artisan config:show paypal.mode` — reflects `PAYPAL_MODE`.
- `php artisan config:show paypal.active` — reflects `PAYPAL_ENABLED` (also overridable
  per-key from `config/payment-methods.php`; see Configuration below).

## Routes

| Method | URI | Name | Purpose |
|---|---|---|---|
| GET | `paypal/payment/success` | `paypal.payment.success` | Capture return — completes or fails the payment |
| GET | `paypal/payment/cancel` | `paypal.payment.cancel` | Customer cancelled at PayPal |
| GET | `paypal/payment/notification` | `paypal.payment.notification` | Logs receipt only (payload not read); order not touched |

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
