<?php

namespace Tests;

use Actinity\ActiniteClient\ActiniteClientServiceProvider;
use Database\seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use DatabaseMigrations;

    protected function defineEnvironment($app)
    {
        $app['config']->set('actinite.mode', 'database');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Database-mode tests must fail on any unexpected Redis call.
        Redis::swap(Mockery::mock());

        $this->seed(DatabaseSeeder::class);
    }

    protected function getPackageProviders($app)
    {
        return [
            ActiniteClientServiceProvider::class,
        ];
    }
}
