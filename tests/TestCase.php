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

    private array $cacheKeys = [];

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

        // Keep the real Laravel cache, with an in-memory Redis list for invalidation.
        Redis::shouldReceive('lpush')
            ->with('cms:cachekeys', Mockery::type('string'))
            ->andReturnUsing(function ($key, $value) {
                array_unshift($this->cacheKeys, $value);

                return count($this->cacheKeys);
            });
        Redis::shouldReceive('lpop')->with('cms:cachekeys')
            ->andReturnUsing(fn () => array_shift($this->cacheKeys));

        $this->seed(DatabaseSeeder::class);
    }

    protected function getPackageProviders($app)
    {
        return [
            ActiniteClientServiceProvider::class,
        ];
    }
}
