<?php

declare(strict_types=1);

use Illuminate\Http\Response;
use Illuminate\Support\HtmlString;

if (! function_exists('captcha')) {
    /**
     * @throws Exception
     */
    function captcha(string $config = 'default'): array|Response
    {
        return app('captcha')->create($config);
    }
}

if (! function_exists('captcha_src')) {
    function captcha_src(string $config = 'default'): string
    {
        return app('captcha')->src($config);
    }
}

if (! function_exists('captcha_img')) {

    function captcha_img(string $config = 'default', array $attrs = []): HtmlString
    {
        return app('captcha')->img($config, $attrs);
    }
}

if (! function_exists('captcha_check')) {
    function captcha_check(string $value): bool
    {
        return app('captcha')->check($value);
    }
}

if (! function_exists('captcha_api_check')) {
    function captcha_api_check(string $value, string $key, string $config = 'default'): bool
    {
        return app('captcha')->check_api($value, $key, $config);
    }
}

if (! function_exists('captcha_disabled')) {
    function captcha_disabled(): bool
    {
        return config('captcha.disable') === true;
    }
}

if (! function_exists('captcha_enabled')) {
    function captcha_enabled(): bool
    {
        return config('captcha.disable') === false;
    }
}
