<?php

declare(strict_types=1);

namespace LaravelCaptcha\Tests;

use LaravelCaptcha\CaptchaServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [CaptchaServiceProvider::class];
    }
}
