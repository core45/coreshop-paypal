<?php

declare(strict_types=1);

namespace Core45\PayPal;

use Core45\Payments\Enums\PaymentMethodId;
use Core45\Payments\PaymentMethodRegistry;
use Core45\PayPal\Filament\PayPalPlugin;
use Filament\Panel;
use Illuminate\Support\ServiceProvider;

final class PayPalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/paypal.php', 'paypal');

        // register(), not boot(). Filament builds its panels during
        // FilamentServiceProvider::boot(), and Laravel runs every provider's register()
        // before any boot(), so registering the callback here is the only ordering that
        // is guaranteed to run before the panel's components are read.
        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() === config('payments-core.panel_id', 'admin')) {
                $panel->plugin(PayPalPlugin::make());
            }
        });
    }

    public function boot(): void
    {
        // extend() MUST run in boot(), not register(). The registry singleton is bound
        // by PaymentsCoreServiceProvider::register(), and Laravel loads discovered
        // providers in alphabetical order by class name — resolving the registry from a
        // package that sorts before Core45\Payments builds a throwaway instance that is
        // later replaced by the real singleton, and the gateway silently vanishes from
        // checkout. Core45\PayPal happens to sort after today, but relying on that would
        // make a future rename break payments with no error.
        $registry = $this->app->make(PaymentMethodRegistry::class);
        $settings = config('paypal', []);

        $registry->extend(PaymentMethodId::PayPal->value, PayPalPaymentMethod::class, [
            'active' => (bool) ($settings['active'] ?? false),
            'show_on_frontend' => (bool) ($settings['show_on_frontend'] ?? false),
            'pos' => false,
        ]);

        $this->publishes([
            __DIR__.'/../config/paypal.php' => config_path('paypal.php'),
        ], 'paypal-config');

        // Routes load unconditionally: gating them behind a config flag would leave
        // them missing under route:cache whenever the flag flips without a cache clear.
        // Whether the gateway can be used is controlled by the registry's 'active' flag
        // above, not by whether its routes exist.
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
