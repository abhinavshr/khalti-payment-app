<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class PaymentServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->bind(\App\Services\KhaltiService::class, function () {
            $secretKey = config('khalti.secret_key');

            if (app()->environment('local') &&
                (empty($secretKey) || strpos($secretKey, 'test_secret_key_') === 0)) {
                return new \App\Services\MockKhaltiService();
            }

            return new \App\Services\KhaltiService();
        });
    }
}
