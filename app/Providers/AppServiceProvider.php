<?php

namespace App\Providers;

use App\Contracts\InvoiceProvider;
use App\Facades\ResourceRegistrar;
use App\Models\Product;
use App\Observers\ProductObserver;
use App\Services\Invoicing\FattureInCloudProvider;
use App\Services\Invoicing\FicVatMapper;
use App\Services\Invoicing\NullInvoiceProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FicVatMapper::class, function ($app) {
            $config = $app['config']->get('services.fatture_in_cloud', []);

            return new FicVatMapper(
                accessToken: $config['access_token'] ?? null,
                companyId: $config['company_id'] ? (int) $config['company_id'] : null,
                apiBase: $config['api_base'] ?? 'https://api-v2.fattureincloud.it',
            );
        });

        $this->app->singleton(InvoiceProvider::class, function ($app) {
            $config = $app['config']->get('services.fatture_in_cloud', []);
            $provider = new FattureInCloudProvider(
                accessToken: $config['access_token'] ?? null,
                companyId: $config['company_id'] ? (int) $config['company_id'] : null,
                apiBase: $config['api_base'] ?? 'https://api-v2.fattureincloud.it',
                vatMapper: $app->make(FicVatMapper::class),
                paymentAccountId: ! empty($config['payment_account_id']) ? (int) $config['payment_account_id'] : null,
                eiPaymentMethod: (string) ($config['ei_payment_method'] ?? 'MP08'),
            );

            return $provider->isConfigured() ? $provider : new NullInvoiceProvider;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        $registrar = new ResourceRegistrar($this->app['router']);

        $this->app->bind('Illuminate\Routing\ResourceRegistrar', function () use ($registrar) {
            return $registrar;
        });

        Product::observe(ProductObserver::class);
    }
}
