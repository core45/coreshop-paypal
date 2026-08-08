<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PayPal Configuration
|--------------------------------------------------------------------------
|
| Consumed by srmklive/paypal v3 via PayPalClient::setApiCredentials().
| The whole array is passed through, so the top-level shape below is the
| one that package expects — do not rename these keys.
|
| Read by:
| - src/PayPalPaymentMethod.php (config('paypal'), config('paypal.currency'))
| - src/Http/Controllers/PayPalController.php (config('paypal'))
| - src/PayPalServiceProvider.php (config('paypal.active'), config('paypal.show_on_frontend'))
|
| Host entries in config/payment-methods.php override 'active' and
| 'show_on_frontend' per key, so disabling this gateway is a single
| `active => false` in the host and does not require touching this file.
|
*/

return [
    'active' => env('PAYPAL_ENABLED', false),
    'show_on_frontend' => true,

    'mode' => env('PAYPAL_MODE', 'sandbox'), // sandbox|live

    'sandbox' => [
        'client_id' => env('PAYPAL_SANDBOX_CLIENT_ID', ''),
        'client_secret' => env('PAYPAL_SANDBOX_CLIENT_SECRET', ''),
        'app_id' => 'APP-80W284485P519543T',
    ],

    'live' => [
        'client_id' => env('PAYPAL_LIVE_CLIENT_ID', ''),
        'client_secret' => env('PAYPAL_LIVE_CLIENT_SECRET', ''),
        'app_id' => '',
    ],

    'payment_action' => env('PAYPAL_PAYMENT_ACTION', 'Sale'),
    'currency' => env('PAYPAL_CURRENCY', 'EUR'),
    'notify_url' => env('PAYPAL_NOTIFY_URL', ''),
    'locale' => env('PAYPAL_LOCALE', 'en_US'),
    'validate_ssl' => env('PAYPAL_VALIDATE_SSL', true),
];
