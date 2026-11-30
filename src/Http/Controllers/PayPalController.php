<?php

declare(strict_types=1);

namespace Core45\PayPal\Http\Controllers;

use App\Models\Order;
use Core45\Payments\Actions\MarkOrderAsPaid;
use Core45\Payments\Events\PaymentFailed;
use Core45\Payments\Support\OrderReturnReference;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Srmklive\PayPal\Services\PayPal as PayPalClient;

class PayPalController extends Controller
{
    public function success(Request $request)
    {
        $provider = app(PayPalClient::class);
        $provider->setApiCredentials(config('paypal'));
        $provider->getAccessToken();
        $response = $provider->capturePaymentOrder($request['token']);

        $order = isset($response['id'])
            ? Order::where('payment_gateway_order_id', $response['id'])->first()
            : null;

        if (!$order) {
            // Previously this branch dereferenced a null $order and fatalled whenever
            // PayPal returned an id we had no order for.
            Log::warning('PayPal: no order matches the captured payment', [
                'paypal_order_id' => $response['id'] ?? null,
            ]);

            return redirect()->route('front.checkout.payment.failed');
        }

        if (($response['status'] ?? null) === 'COMPLETED') {
            app(MarkOrderAsPaid::class)->handle($order, 'PayPal', [
                'data' => $response,
            ]);

            alert()->success(__('Transaction successful'))->persistent('OK');

            return redirect(OrderReturnReference::localizedRoute('front.checkout.payment.success', $order));
        }

        // Releasing the reservation is the core listener's job now.
        event(new PaymentFailed($order, 'PayPal', $response['status'] ?? null));

        return redirect(OrderReturnReference::localizedRoute('front.checkout.payment.failed', $order));
    }

    public function cancel(Request $request)
    {
        if ($request->has('token')) {
            // PayPal appends its own order id as `token`; processPayment() stored it in
            // payment_gateway_order_id. Unpaid, and actually a PayPal order: this is an
            // unauthenticated GET, and PaymentFailed releases the order's stock reservation,
            // so without these two guards anyone who learned the id could free inventory
            // another customer was holding, or fire a spurious failure for an order that
            // had already settled through a different gateway.
            $order = Order::query()
                ->where('payment_gateway_order_id', $request->token)
                ->where('paid', false)
                ->where('payment_gateway_name', 'PayPal')
                ->first();

            if ($order) {
                event(new PaymentFailed($order, 'PayPal', 'cancelled'));

                return redirect(OrderReturnReference::localizedRoute('front.checkout.payment.failed', $order));
            }
        }

        return redirect()->route('front.checkout.payment.failed');
    }

    /**
     * PayPal's IPN endpoint. Verifies nothing and decides nothing, so the request is
     * NOT logged: it is unauthenticated and reachable by anyone, and
     * `Log::info(..., $request->all())` let a caller write arbitrary keys and values
     * into the application log. The success path is driven by capturePaymentOrder(),
     * which is a server-to-server call, so nothing depends on this.
     */
    public function notification(Request $request): void
    {
        Log::info('PayPal notification received');
    }
}
