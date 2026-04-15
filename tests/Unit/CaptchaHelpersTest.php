<?php

declare(strict_types=1);

use Illuminate\Hashing\HashManager;
use Illuminate\Http\Response;
use LaravelCaptcha\Captcha;
use LaravelCaptcha\Tests\TestCase;

uses(TestCase::class);

it('helpers are defined', function () {
    expect(function_exists('captcha'))->toBeTrue()
        ->and(function_exists('captcha_src'))->toBeTrue()
        ->and(function_exists('captcha_img'))->toBeTrue();
});

it('calls captcha helper', function () {
    $result = captcha('default');

    expect($result)->toBeInstanceOf(Response::class);
});

it('generates captcha src via helper', function () {
    $src = captcha_src('default');

    expect($src)->toContain('captcha/default');
});

it('generates captcha img via helper', function () {
    $html = captcha_img('default', ['class' => 'x'])->toHtml();

    expect($html)->toContain('<img')
        ->toContain('class="x"');
});

it('validates captcha via helper', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    Cache::put('captcha_'.md5($hash), '1234', 60);

    expect(captcha_check('1234'))->toBeTrue();
});

it('validates captcha via api helper', function () {
    $hash = app(HashManager::class)->make('1234');

    Cache::put('captcha_'.md5($hash), '1234', 60);

    expect(captcha_api_check('1234', $hash))->toBeTrue();
});

it('returns true when captcha is disabled', function () {
    config(['captcha.disable' => true]);

    expect(captcha_disabled())->toBeTrue();
});

it('returns true when captcha is enabled', function () {
    config(['captcha.disable' => false]);

    expect(captcha_enabled())->toBeTrue();
});

it('captcha enabled and disabled are consistent', function () {

    config(['captcha.disable' => true]);

    expect(captcha_disabled())->toBeTrue()
        ->and(captcha_enabled())->toBeFalse();
});

it('helpers delegate to captcha service', function () {
    $mock = Mockery::mock(Captcha::class);

    $mock->shouldReceive('src')
        ->once()
        ->with('default')
        ->andReturn('test-src');

    app()->instance('captcha', $mock);

    expect(captcha_src('default'))->toBe('test-src');
});
