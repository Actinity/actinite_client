<?php

namespace Tests;

use Actinity\ActiniteClient\ActiniteClientServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app)
    {
        return [
            ActiniteClientServiceProvider::class,
        ];
    }
}
