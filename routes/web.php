<?php

declare(strict_types=1);

use Core45\PayPal\Http\Controllers\PayPalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PayPal Routes
|--------------------------------------------------------------------------
|
| URIs and route names are byte-identical to the ones the host previously
| declared in routes/web.php, so nothing that already points at them breaks.
|
| Wrapped in the 'web' middleware group deliberately: loadRoutesFrom()
| registers routes with no middleware at all, and these routes read the
| session (PayPalPaymentMethod::storeOrderSessionId(), the alert() flash
| helper). Without 'web' the session driver is never started and every
| session read on these routes would silently return null.
|
*/

Route::middleware('web')->group(function (): void {
    Route::get('paypal/payment/success', [PayPalController::class, 'success'])->name('paypal.payment.success');
    Route::get('paypal/payment/cancel', [PayPalController::class, 'cancel'])->name('paypal.payment.cancel');
    Route::get('paypal/payment/notification', [PayPalController::class, 'notification'])->name('paypal.payment.notification');
});
