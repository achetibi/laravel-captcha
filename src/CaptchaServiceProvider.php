<?php

declare(strict_types=1);

namespace LaravelCaptcha;

use Illuminate\Support\ServiceProvider;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;

class CaptchaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/captcha.php' => config_path('captcha.php')], 'config');
        }

        if (! config('captcha.disable')) {
            $router = $this->app->get('router');
            $router->get('captcha/api/{config?}', [CaptchaController::class, 'getCaptchaApi'])->middleware('web');
            $router->get('captcha/{config?}', [CaptchaController::class, 'getCaptcha'])->middleware('web');
        }

        $validator = $this->app['validator'];

        $validator->extend('captcha', function ($attribute, $value, $parameters) {
            return config('captcha.disable') || ($value && captcha_check($value));
        });

        $validator->extend('captcha_api', function ($attribute, $value, $parameters) {
            return config('captcha.disable') || ($value && captcha_api_check($value, $parameters[0], $parameters[1] ?? 'default'));
        });
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/captcha.php', 'captcha');

        if (! $this->app->bound(ImageManager::class)) {
            $this->app->singleton(ImageManager::class, function ($app) {
                $driverName = config('captcha.driver', 'gd');

                if ($driverName === 'imagick' && extension_loaded('imagick')) {
                    $driver = new ImagickDriver;
                } else {
                    $driver = new GdDriver;
                }

                return new ImageManager($driver);
            });
        }

        $this->app->bind('captcha', Captcha::class);
    }
}
