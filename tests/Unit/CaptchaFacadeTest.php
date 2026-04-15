<?php

declare(strict_types=1);

use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Facade;
use LaravelCaptcha\Captcha;
use LaravelCaptcha\Facades\Captcha as CaptchaFacade;
use LaravelCaptcha\Tests\TestCase;

uses(TestCase::class);

it('check that the facade class exists', function () {
    expect(class_exists(CaptchaFacade::class))->toBeTrue();
});

it('check that the facade extends the base Facade class', function () {
    expect(is_subclass_of(CaptchaFacade::class, Facade::class))->toBeTrue();
});

it('check that the facade is resolvable and returns the correct underlying class', function () {
    expect(CaptchaFacade::getFacadeRoot())
        ->toBeInstanceOf(Captcha::class)
        ->and(app('captcha'))->toBeInstanceOf(Captcha::class);
});

it('can call create via facade', function () {
    $result = CaptchaFacade::create('default', true);

    expect($result)->toBeArray()
        ->toHaveKeys(['key', 'img']);
});

it('can generate src via facade', function () {
    $src = CaptchaFacade::src('default');

    expect($src)->toContain('captcha/default');
});

it('can generate img html via facade', function () {
    $html = CaptchaFacade::img('default', ['class' => 'test'])->toHtml();

    expect($html)->toContain('<img')
        ->toContain('class="test"');
});

it('can validate captcha via facade', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    Cache::put('captcha_'.md5($hash), '1234', 60);

    expect(CaptchaFacade::check('1234'))->toBeTrue();
});

it('can validate captcha via api through facade', function () {
    $hash = app(HashManager::class)->make('1234');

    Cache::put('captcha_'.md5($hash), '1234', 60);

    expect(CaptchaFacade::check_api('1234', $hash))->toBeTrue();
});

it('facade and container resolve same class', function () {
    expect(CaptchaFacade::getFacadeRoot())
        ->toBeInstanceOf(Captcha::class)
        ->and(app('captcha'))
        ->toBeInstanceOf(Captcha::class);

});

it('can mock the facade', function () {
    CaptchaFacade::shouldReceive('create')
        ->once()
        ->andReturn([
            'key' => 'fake',
            'img' => 'fake',
        ]);

    $result = CaptchaFacade::create();

    expect($result['key'])->toBe('fake');
});

it('propagates exceptions through facade', function () {
    CaptchaFacade::shouldReceive('create')
        ->andThrow(new Exception('fail'));

    expect(fn () => CaptchaFacade::create())->toThrow(Exception::class);
});
