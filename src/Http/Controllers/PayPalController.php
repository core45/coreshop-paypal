<?php

declare(strict_types=1);

namespace Core45\PayPal\Http\Controllers;

use App\Models\Order;
use Core45\Payments\Actions\MarkOrderAsPaid;
use Core45\Payments\Events\PaymentFailed;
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

            return redirect()->route('front.checkout.payment.success');
        }

        // Releasing the reservation is the core listener's job now.
        event(new PaymentFailed($order, 'PayPal', $response['status'] ?? null));

        return redirect()->route('front.checkout.payment.failed');
    }

    public function cancel(Request $request)
    {
        if ($request->has('token')) {
            $order = Order::where('session_id', $request->token)->first();

            if ($order) {
                event(new PaymentFailed($order, 'PayPal', 'cancelled'));
            }
        }

        return redirect()->route('front.checkout.payment.failed');
    }

    public function notification(Request $request): void
    {
        Log::info('PayPal notification', $request->all());
    }
}
