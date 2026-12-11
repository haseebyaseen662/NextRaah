<?php

namespace App\Providers;

use App\Payments\PaymentGatewayInterface;
use App\Payments\PlaceholderRapidGatewayDriver;
use App\Payments\RapidGatewayDriver;
use App\View\Composers\AppLayoutComposer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, fn ($app) => match (config('subscriptions.payment_driver')) {
            'rapid_gateway' => $app->make(RapidGatewayDriver::class),
            default => $app->make(PlaceholderRapidGatewayDriver::class),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Block migrate:fresh / db:wipe against the real app DB outside PHPUnit.
        DB::prohibitDestructiveCommands(! $this->app->runningUnitTests());

        View::composer('components.layouts.app', AppLayoutComposer::class);
    }
}
