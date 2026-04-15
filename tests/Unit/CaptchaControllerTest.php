<?php

declare(strict_types=1);

use Illuminate\Http\Response;
use LaravelCaptcha\Captcha;
use LaravelCaptcha\CaptchaController;
use LaravelCaptcha\Tests\TestCase;

uses(TestCase::class);

it('returns captcha response', function () {
    $response = new Response('image-content', 200);

    $captcha = Mockery::mock(Captcha::class);
    $captcha->shouldReceive('create')
        ->once()
        ->with('default')
        ->andReturn($response);

    $controller = new CaptchaController;

    $result = $controller->getCaptcha($captcha);

    expect($result)->toBeInstanceOf(Response::class);
});

it('returns captcha api response', function () {
    $captcha = Mockery::mock(Captcha::class);
    $captcha->shouldReceive('create')
        ->once()
        ->with('default', true)
        ->andReturn([
            'key' => 'abc',
            'img' => '...',
            'sensitive' => false,
        ]);

    $controller = new CaptchaController;

    $result = $controller->getCaptchaApi($captcha);

    expect($result)->toBeArray();
});
