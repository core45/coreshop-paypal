<?php

declare(strict_types=1);

namespace Core45\PayPal;

use App\Models\Order;
use Core45\Payments\AbstractPaymentMethod;
use Core45\Payments\Contracts\ProcessablePaymentMethodInterface;
use Core45\Payments\Enums\PaymentMethodId;
use Illuminate\Http\RedirectResponse;
use Srmklive\PayPal\Services\PayPal as PayPalClient;

/**
 * PayPal payment method.
 *
 * International online payment gateway.
 * Redirects customer to PayPal for secure payment.
 */
final class PayPalPaymentMethod extends AbstractPaymentMethod implements ProcessablePaymentMethodInterface
{
    public function getId(): int
    {
        return PaymentMethodId::PayPal->value;
    }

    public function getName(): string
    {
        return 'PayPal';
    }

    public function getRemarks(): string
    {
        return __('Pay on-line with PayPal');
    }

    public function isOnline(): bool
    {
        return true;
    }

    public function requiresExternalRedirect(): bool
    {
        return true;
    }

    public function processPayment(Order $order): RedirectResponse
    {
        try {
            $provider = new PayPalClient;
            $provider->setApiCredentials(config('paypal'));
            $provider->getAccessToken();

            // Use order's currency, fallback to config
            $currencyCode = $order->currency_code ?? config('paypal.currency');

            $ppOrder = $provider->createOrder([
                'intent' => 'CAPTURE',
                'application_context' => [
                    'return_url' => route('paypal.payment.success'),
                    'cancel_url' => route('paypal.payment.cancel'),
                ],
                'purchase_units' => [
                    0 => [
                        'amount' => [
                            'currency_code' => $currencyCode,
                            'value' => $order->total / 100,
                        ],
                    ],
                ],
            ]);

            if (is_array($ppOrder) && isset($ppOrder['id']) && $ppOrder['id'] != null) {
                $order->payment_gateway_order_id = $ppOrder['id'];
                $order->save();

                $this->storeOrderSessionId($order);

                foreach ($ppOrder['links'] as $links) {
                    if ($links['rel'] == 'approve') {
                        return new RedirectResponse($links['href']);
                    }
                }
            }

            return new RedirectResponse(route('paypal.payment.cancel'));
        } catch (\Exception $e) {
            return $this->handleError($e, 'PayPalPaymentMethod->processPayment', $order);
        }
    }
}
