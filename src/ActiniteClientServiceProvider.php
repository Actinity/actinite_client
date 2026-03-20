<?php

namespace Actinity\ActiniteClient;

use Actinity\ActiniteClient\Commands\Fetch;
use Illuminate\Support\ServiceProvider;

class ActiniteClientServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        app()->singleton(ActiniteClient::class, function () {
            return new ActiniteClient;
        });

        if($this->app->runningInConsole()) {
            $this->commands([
                Fetch::class
            ]);
        }
    }
}
