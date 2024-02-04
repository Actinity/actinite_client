<?php
namespace Actinity\ActiniteClient;

use Illuminate\Support\ServiceProvider;

class ActiniteClientServiceProvider extends ServiceProvider
{

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }


}
