<?php

namespace Actinity\ActiniteClient;

use Actinity\ActiniteClient\Commands\ClearCache;
use Actinity\ActiniteClient\Commands\Dump;
use Actinity\ActiniteClient\Commands\Fetch;
use Actinity\ActiniteClient\Commands\Load;
use Illuminate\Support\ServiceProvider;

class ActiniteClientServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishes([
            __DIR__.'/config.php' => config_path('actinite.php'),
        ]);

        if($this->app->runningInConsole()) {
            $this->commands([
                Fetch::class,
                Load::class,
                Dump::class,
                ClearCache::class,
            ]);
        } else {
            $this->commands([
                ClearCache::class,
            ]);
        }
    }
}
