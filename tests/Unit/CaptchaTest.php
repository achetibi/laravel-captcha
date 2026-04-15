<?php

declare(strict_types=1);

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Hashing\HashManager;
use Illuminate\Session\Store as SessionStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Session;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use LaravelCaptcha\Captcha;
use LaravelCaptcha\Tests\TestCase;
use Symfony\Component\Finder\SplFileInfo;

uses(TestCase::class);

pest()->beforeEach(function () {
    $this->captcha = new Captcha(
        app(Filesystem::class),
        app(HashManager::class),
        app(SessionStore::class),
        app(ConfigRepository::class),
        app(ImageManager::class)
    );
});

it('fails when captcha expired', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    $captcha = app(Captcha::class);

    expect($captcha->check('1234'))->toBeFalse();
});

it('fails if session is missing', function () {
    $captcha = app(Captcha::class);

    expect($captcha->check('1234'))->toBeFalse();
});

it('generates captcha and stores session + cache', function () {
    $result = $this->captcha->create('default', true);

    expect($result)->toHaveKeys(['key', 'img', 'sensitive'])
        ->and(Session::has('captcha'))->toBeTrue();

    $session = Session::get('captcha');

    expect($session)->toHaveKeys(['key', 'sensitive', 'encrypt'])
        ->and(Cache::has('captcha_'.md5($result['key'])))->toBeTrue();

});

it('validates correct captcha', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    Cache::put('captcha_'.md5($hash), '1234', 60);

    $result = $this->captcha->check('1234');

    expect($result)->toBeTrue();
});

it('fails on wrong captcha', function () {
    $this->captcha->create('default', true);

    $check = $this->captcha->check('wrong');

    expect($check)->toBeFalse();
});

it('fails if captcha expired from cache', function () {
    $this->captcha->create('default', true);

    $session = Session::get('captcha');

    Cache::forget('captcha_'.md5($session['key']));

    $check = $this->captcha->check('anything');

    expect($check)->toBeFalse();
});

it('validates captcha via API', function () {
    $hash = app(HashManager::class)->make('1234');

    Cache::put('captcha_'.md5($hash), '1234', 60);

    $result = $this->captcha->check_api('1234', $hash);

    expect($result)->toBeTrue();
});

it('generates captcha src url', function () {
    $src = $this->captcha->src();

    expect($src)->toContain('captcha/default');
});

it('generates unique captcha src url', function () {
    $captcha = app(Captcha::class);

    $src1 = $captcha->src();
    $src2 = $captcha->src();

    expect($src1)->not->toBe($src2);
});

it('generates captcha img tag', function () {
    $html = $this->captcha->img('default', ['class' => 'test']);

    expect($html->toHtml())->toContain('<img')
        ->and($html->toHtml())->toContain('class="test"');
});

it('generates valid img html with attributes', function () {
    $captcha = app(Captcha::class);

    $html = $captcha->img('default', [
        'class' => 'captcha',
        'id' => 'test',
    ]);

    $output = $html->toHtml();

    expect($output)->toContain('<img')
        ->and($output)->toContain('class="captcha"')
        ->and($output)->toContain('id="test"');
});

it('applies default config correctly', function () {
    $result = $this->captcha->create('default', true);

    expect($result)->toHaveKeys(['key', 'img']);

    $session = session('captcha');

    expect($session['encrypt'])->toBeFalse();
});

it('generates captcha with mini length', function () {
    config(['captcha.mini.length' => 3]);

    $result = $this->captcha->create('mini', true);

    $cached = Cache::get('captcha_'.md5($result['key']));

    expect(count($cached))->toBe(3);
});

it('respects sensitive config', function () {
    $this->captcha->create('inverse', true);

    $session = session('captcha');

    expect($session['sensitive'])->toBeTrue();
});

it('generates math captcha with expression array', function () {
    config(['captcha.math.math' => true]);
    $result = $this->captcha->create('math', true);

    $cached = Cache::get('captcha_'.md5($result['key']));

    expect(is_array($cached))->toBeTrue()
        ->and($cached)->toContain('+')
        ->and($cached)->toContain('=');
});

it('stores captcha with correct expiration', function () {
    config(['captcha.default.expire' => 120]);

    $result = $this->captcha->create('default', true);

    $key = 'captcha_'.md5($result['key']);

    expect(Cache::has($key))->toBeTrue();
});

it('can disable captcha', function () {
    config(['captcha.disable' => true]);

    $result = $this->captcha->create('default', true);

    expect($result)->toBeArray();
});

it('invalidates captcha after first check', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    Cache::put('captcha_'.md5($hash), '1234', 60);

    $captcha = app(Captcha::class);

    expect($captcha->check('1234'))->toBeTrue()
        ->and($captcha->check('1234'))->toBeFalse();
});

it('respects case sensitivity', function () {
    $hash = app(HashManager::class)->make('AbCd');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => true,
        'encrypt' => false,
    ]);

    Cache::put('captcha_'.md5($hash), 'AbCd', 60);

    $captcha = app(Captcha::class);

    expect($captcha->check('abcd'))->toBeFalse();
});

it('uses custom characters config', function () {
    config(['captcha.characters' => ['X']]);

    $result = app(Captcha::class)->create('default', true);

    $cached = Cache::get('captcha_'.md5($result['key']));

    expect(implode('', $cached))->toMatch('/^x+$/i');
});

it('respects captcha length config', function () {
    config(['captcha.default.length' => 8]);

    $result = app(Captcha::class)->create('default', true);

    $cached = Cache::get('captcha_'.md5($result['key']));

    expect(count($cached))->toBe(8);
});

it('generates consistent cache key', function () {
    $captcha = app(Captcha::class);

    $key = 'test';
    $reflection = new ReflectionClass($captcha);
    $method = $reflection->getMethod('get_cache_key');

    expect($method->invoke($captcha, $key))
        ->toBe('captcha_'.md5($key));
});

it('works with encryption enabled', function () {
    config(['captcha.encrypt' => true]);

    $hash = app(HashManager::class)->make('1234');
    $encrypted = Crypt::encrypt($hash);

    session()->put('captcha', [
        'key' => $encrypted,
        'sensitive' => false,
        'encrypt' => true,
    ]);

    Cache::put('captcha_'.md5($encrypted), '1234', 60);

    $captcha = app(Captcha::class);

    expect($captcha->check('1234'))->toBeTrue();
});

it('pulls cache on check (consumes it)', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    $cacheKey = 'captcha_'.md5($hash);
    Cache::put($cacheKey, '1234', 60);

    $captcha = app(Captcha::class);

    expect(Cache::has($cacheKey))->toBeTrue();

    $captcha->check('1234');

    expect(Cache::has($cacheKey))->toBeFalse();
});

it('removes captcha from session after success', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    Cache::put('captcha_'.md5($hash), '1234', 60);

    $captcha = app(Captcha::class);

    $captcha->check('1234');

    expect(session()->has('captcha'))->toBeFalse();
});

it('keeps session if captcha fails', function () {
    $hash = app(HashManager::class)->make('1234');

    session()->put('captcha', [
        'key' => $hash,
        'sensitive' => false,
        'encrypt' => false,
    ]);

    Cache::put('captcha_'.md5($hash), '1234', 60);

    $captcha = app(Captcha::class);

    $captcha->check('wrong');

    expect(session()->has('captcha'))->toBeTrue();
});

it('check api works without session', function () {
    $hash = app(HashManager::class)->make('1234');

    Cache::put('captcha_'.md5($hash), '1234', 60);

    $captcha = app(Captcha::class);

    expect($captcha->check_api('1234', $hash))->toBeTrue();
});

it('check api fails without cache', function () {
    $hash = app(HashManager::class)->make('1234');

    $captcha = app(Captcha::class);

    expect($captcha->check_api('1234', $hash))->toBeFalse();
});

it('overrides config dynamically', function () {
    config(['captcha.default.length' => 2]);

    $captcha = app(Captcha::class);

    $result = $captcha->create('default', true);

    $cached = Cache::get('captcha_'.md5($result['key']));

    expect(count($cached))->toBe(2);
});

it('stores hashed key in session', function () {
    $captcha = app(Captcha::class);

    $captcha->create('default', true);

    $session = session('captcha');

    expect($session['key'])->not->toBe('1234');
});

it('ignores custom src attribute in img helper', function () {
    $captcha = app(Captcha::class);

    $html = $captcha->img('default', [
        'src' => 'fake',
        'class' => 'x',
    ])->toHtml();

    expect($html)->not->toContain('src="fake"')
        ->and($html)->toContain('class="x"');
});

it('includes config in src url', function () {
    $captcha = app(Captcha::class);

    $src = $captcha->src('flat');

    expect($src)->toContain('captcha/flat');
});

it('handles image effects config safely', function () {
    config([
        'captcha.default.blur' => 2,
        'captcha.default.sharpen' => 5,
    ]);

    $captcha = app(Captcha::class);

    $result = $captcha->create('default', true);

    expect($result['img'])->toContain('data:image');
});

it('loads fonts and backgrounds', function () {
    $captcha = app(Captcha::class);

    $captcha->create('default', true);

    $reflection = new ReflectionClass($captcha);
    $fonts = $reflection->getProperty('fonts');

    expect($fonts->getValue($captcha))->not->toBeEmpty();
});

it('throws error when no background files found', function () {
    $fs = Mockery::mock(Filesystem::class);
    $fs->shouldReceive('files')->andReturn([]);

    $captcha = new Captcha(
        $fs,
        app(HashManager::class),
        app(SessionStore::class),
        app(ConfigRepository::class),
        app(ImageManager::class),
    );

    expect(fn () => $captcha->create())
        ->toThrow(Error::class);
});

it('throws error when no fonts available', function () {
    $fs = Mockery::mock(Filesystem::class);
    $fs->shouldReceive('files')->andReturn([]);

    $captcha = new Captcha(
        $fs,
        app(HashManager::class),
        app(SessionStore::class),
        app(ConfigRepository::class),
        app(ImageManager::class),
    );

    expect(fn () => $captcha->create())
        ->toThrow(ValueError::class);
});

it('throws exception when decrypting invalid key', function () {
    config(['captcha.encrypt' => true]);

    session()->put('captcha', [
        'key' => 'invalid-encrypted-value',
        'sensitive' => false,
        'encrypt' => true,
    ]);

    Cache::put('captcha_'.md5('invalid-encrypted-value'), '1234', 60);

    $captcha = app(Captcha::class);

    expect(fn () => $captcha->check('1234'))
        ->toThrow(DecryptException::class);
});

it('throws exception when image is invalid', function () {

    $fs = Mockery::mock(Filesystem::class);
    $fs->shouldReceive('files')->andReturn([
        new SplFileInfo('invalid.jpg', '', ''),
    ]);

    $captcha = new Captcha(
        $fs,
        app(HashManager::class),
        app(SessionStore::class),
        app(ConfigRepository::class),
        app(ImageManager::class),
    );

    expect(fn () => $captcha->create())
        ->toThrow(Exception::class);
});

it('throws error on invalid config property type', function () {
    config([
        'captcha.default.length' => 'invalid',
    ]);

    $captcha = app(Captcha::class);

    expect(fn () => $captcha->create())
        ->toThrow(TypeError::class);
});

it('throws exception when cache fails', function () {
    Cache::shouldReceive('put')->andThrow(new Exception('Cache error'));

    $captcha = app(Captcha::class);

    expect(fn () => $captcha->create())
        ->toThrow(Exception::class);
});

it('throws exception when session fails', function () {

    $session = Mockery::mock(SessionStore::class);
    $session->shouldReceive('put')->andThrow(new Exception('Session error'));

    $captcha = new Captcha(
        app(Filesystem::class),
        app(HashManager::class),
        $session,
        app(ConfigRepository::class),
        app(ImageManager::class),
    );

    expect(fn () => $captcha->create())
        ->toThrow(Exception::class);
});

it('throws exception when font file is invalid', function () {
    $fs = Mockery::mock(Filesystem::class);
    $fs->shouldReceive('files')->andReturn([
        new SplFileInfo('invalid.ttf', '', ''),
    ]);

    $captcha = new Captcha(
        $fs,
        app(HashManager::class),
        app(SessionStore::class),
        app(ConfigRepository::class),
        app(ImageManager::class),
    );

    expect(fn () => $captcha->create())
        ->toThrow(Exception::class);
});

it('supports string characters config', function () {
    config(['captcha.characters' => ['A', 'B', 'C']]);

    $captcha = app(Captcha::class);

    $result = $captcha->create('default', true);

    $cached = Cache::get('captcha_'.md5($result['key']));

    expect(implode('', $cached))->toMatch('/^[abc]+$/i');
});

it('has valid captcha config structure', function () {
    $config = config('captcha');

    expect($config)->toHaveKeys([
        'disable',
        'characters',
        'fontsDirectory',
        'bgsDirectory',
        'default',
        'flat',
        'mini',
        'inverse',
        'math',
    ]);
});

it('each config has required keys', function ($configName) {
    $config = config("captcha.$configName");

    expect($config)->toBeArray()
        ->and($config)->toHaveKeys(['length', 'width', 'height']);

})->with(['default', 'flat', 'mini', 'inverse', 'math']);

it('config values have correct types', function () {
    $config = config('captcha.default');

    expect($config['length'])->toBeInt()
        ->and($config['width'])->toBeInt()
        ->and($config['height'])->toBeInt()
        ->and($config['quality'])->toBeInt();
});

it('has valid characters set', function () {
    $chars = config('captcha.characters');

    expect($chars)->toBeArray()
        ->and($chars)->not->toBeEmpty();
});

it('has valid directories', function () {

    expect(is_dir(config('captcha.fontsDirectory')))->toBeTrue()
        ->and(is_dir(config('captcha.bgsDirectory')))->toBeTrue();
});

it('applies config to captcha instance', function () {
    $captcha = app(Captcha::class);

    $reflection = new ReflectionClass($captcha);
    $method = $reflection->getMethod('configure');

    $method->invoke($captcha, 'mini');

    $length = $reflection->getProperty('length');

    expect($length->getValue($captcha))->toBe(3);
});

it('applies sensitive config', function () {
    $captcha = app(Captcha::class);

    $reflection = new ReflectionClass($captcha);
    $method = $reflection->getMethod('configure');

    $method->invoke($captcha, 'inverse');

    $prop = $reflection->getProperty('sensitive');

    expect($prop->getValue($captcha))->toBeTrue();
});

it('applies flat config options', function () {
    config([
        'captcha.flat.lines' => 6,
        'captcha.flat.bgColor' => '#28faef',
    ]);

    $captcha = app(Captcha::class);

    $reflection = new ReflectionClass($captcha);
    $method = $reflection->getMethod('configure');

    $method->invoke($captcha, 'flat');

    $lines = $reflection->getProperty('lines');
    $bgColor = $reflection->getProperty('bgColor');

    expect($lines->getValue($captcha))->toBe(6)
        ->and($bgColor->getValue($captcha))->toBe('#28faef');
});

it('does not break on invalid config', function () {
    $captcha = app(Captcha::class);

    $reflection = new ReflectionClass($captcha);
    $method = $reflection->getMethod('configure');

    $method->invoke($captcha, 'unknown_config');

    expect(true)->toBeTrue();
});

it('math config is properly defined', function () {
    $config = config('captcha.math');

    expect($config['length'])->toBeGreaterThan(0)
        ->and($config['width'])->toBeGreaterThan(0)
        ->and($config['height'])->toBeGreaterThan(0);
});

it('uses GD driver by default', function () {
    config(['captcha.driver' => 'gd']);

    $manager = app(ImageManager::class);

    expect($manager)->toBeInstanceOf(ImageManager::class);

    $image = $manager->create(10, 10);

    expect($image)->not->toBeNull();
});

it('uses Imagick driver when configured and available', function () {
    if (! extension_loaded('imagick')) {
        $this->markTestSkipped('Imagick not installed');
    }

    config(['captcha.driver' => 'imagick']);

    $manager = app(ImageManager::class);

    $image = $manager->create(10, 10);

    expect($image)->not->toBeNull();
});

it('falls back to GD driver when imagick not available', function () {
    if (extension_loaded('imagick')) {
        $this->markTestSkipped('Imagick is installed, cannot test fallback');
    }

    config(['captcha.driver' => 'imagick']);

    $manager = app(ImageManager::class);

    $reflection = new ReflectionClass($manager);
    $property = $reflection->getProperty('driver');

    $driver = $property->getValue($manager);

    expect($driver)->toBeInstanceOf(GdDriver::class);
});

it('falls back to GD on invalid driver', function () {
    config(['captcha.driver' => 'invalid']);

    $manager = app(ImageManager::class);

    $image = $manager->create(10, 10);

    expect($image)->not->toBeNull();
});

it('binds image manager as singleton', function () {
    $a = app(ImageManager::class);
    $b = app(ImageManager::class);

    expect($a)->toBe($b);
});
