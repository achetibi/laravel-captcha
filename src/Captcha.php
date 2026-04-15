<?php

declare(strict_types=1);

namespace LaravelCaptcha;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Hashing\HashManager;
use Illuminate\Http\Response;
use Illuminate\Session\Store as SessionStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Intervention\Image\Geometry\Factories\LineFactory;
use Intervention\Image\Image;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Typography\FontFactory;
use Symfony\Component\Finder\SplFileInfo;

class Captcha
{
    protected ImageInterface $canvas;

    protected Image $image;

    protected array $backgrounds = [];

    protected array $fonts = [];

    protected array $fontColors = [];

    protected int $length = 5;

    protected int $width = 120;

    protected int $height = 36;

    protected int $angle = 15;

    protected int $lines = 3;

    protected int $lineWidth = 2;

    protected string $lineColor = 'ff00ff';

    protected array $characters;

    protected array $text;

    protected int $contrast = 0;

    protected int $quality = 90;

    protected int $sharpen = 0;

    protected int $blur = 0;

    protected string $bgsDirectory;

    protected bool $bgImage = true;

    protected string $bgColor = '#ffffff';

    protected bool $invert = false;

    protected bool $sensitive = false;

    protected bool $math = false;

    protected int $textLeftPadding = 4;

    protected string $fontsDirectory;

    protected int $expire = 60;

    protected bool $encrypt = true;

    protected int $marginTop = 0;

    public function __construct(
        protected Filesystem $filesystem,
        protected HashManager $hashManager,
        protected SessionStore $sessionStore,
        protected ConfigRepository $config,
        protected ImageManager $imageManager
    ) {
        $this->characters = $this->config->get('captcha.characters', ['1', '2', '3', '4', '6', '7', '8', '9']);
        $this->fontsDirectory = $this->config->get('captcha.fontsDirectory', dirname(__DIR__).'/assets/fonts');
        $this->bgsDirectory = $this->config->get('captcha.bgsDirectory', dirname(__DIR__).'/assets/backgrounds');
    }

    protected function configure(string $config): void
    {
        if ($this->config->has('captcha.'.$config)) {
            foreach ($this->config->get('captcha.'.$config) as $key => $val) {
                $this->{$key} = $val;
            }
        }
    }

    public function create(string $config = 'default', bool $api = false): array|Response
    {
        $this->backgrounds = $this->filesystem->files($this->bgsDirectory);
        $this->fonts = $this->filesystem->files($this->fontsDirectory);

        $this->fonts = array_map(static function (SplFileInfo $file) {
            return $file->getPathName();
        }, $this->fonts);

        $this->fonts = array_values($this->fonts);

        $this->configure($config);

        $generator = $this->generate();

        $this->text = $generator['value'];

        $this->canvas = $this->imageManager->create($this->width, $this->height)->fill($this->bgColor);

        if ($this->bgImage) {
            $this->image = $this->imageManager->read($this->background())->resize(
                $this->width,
                $this->height
            );
            $this->canvas->place($this->image);
        } else {
            $this->image = $this->canvas;
        }

        if ($this->contrast !== 0) {
            $this->image->contrast($this->contrast);
        }

        $this->text();

        $this->lines();

        if ($this->sharpen) {
            $this->image->sharpen($this->sharpen);
        }
        if ($this->invert) {
            $this->image->invert();
        }
        if ($this->blur) {
            $this->image->blur($this->blur);
        }

        Cache::put($this->get_cache_key($generator['key']), $generator['value'], $this->expire);

        return $api ? [
            'sensitive' => $generator['sensitive'],
            'key' => $generator['key'],
            'img' => $this->image->toJpg()->toDataUri(),
        ] : new Response($this->image->toJpg(), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="image.jpg"',
        ]);
    }

    protected function background(): SplFileInfo
    {
        return $this->backgrounds[random_int(0, count($this->backgrounds) - 1)];
    }

    protected function generate(): array
    {
        $characters = is_string($this->characters) ? str_split($this->characters) : $this->characters;

        $bag = [];

        if ($this->math) {
            $x = random_int(10, 30);
            $y = random_int(1, 9);

            $expression = "$x + $y = ";
            $bag = str_split($expression);

            $key = (string) ($x + $y);
        } else {
            for ($i = 0; $i < $this->length; $i++) {
                $char = $characters[random_int(0, count($characters) - 1)];
                $bag[] = $this->sensitive ? $char : Str::lower($char);
            }
            $key = implode('', $bag);
        }

        $hash = $this->hashManager->make($key);
        if ($this->encrypt) {
            $hash = Crypt::encrypt($hash);
        }

        $this->sessionStore->put('captcha', [
            'sensitive' => $this->sensitive,
            'key' => $hash,
            'encrypt' => $this->encrypt,
        ]);

        return [
            'value' => $bag,
            'sensitive' => $this->sensitive,
            'key' => $hash,
        ];
    }

    protected function text(): void
    {
        $marginTop = $this->image->height() / $this->length;

        if ($this->marginTop !== 0) {
            $marginTop = $this->marginTop;
        }

        foreach ($this->text as $key => $char) {
            $marginLeft = $this->textLeftPadding + ($key * ($this->image->width() - $this->textLeftPadding) / $this->length);

            $this->image->text((string) $char, (int) $marginLeft, (int) $marginTop, function (FontFactory $font) {
                $font->file($this->font());
                $font->size($this->fontSize());
                $font->color($this->fontColor());
                $font->align('left');
                $font->valign('top');
                $font->angle($this->angle());
            });
        }
    }

    protected function font(): string
    {
        return $this->fonts[random_int(0, count($this->fonts) - 1)];
    }

    protected function fontSize(): int
    {
        return random_int($this->image->height() - 10, $this->image->height());
    }

    protected function fontColor(): string
    {
        if (! empty($this->fontColors)) {
            $color = $this->fontColors[random_int(0, count($this->fontColors) - 1)];
        } else {
            $color = '#'.str_pad(dechex(random_int(0, 0xFFFFFF)), 6, '0', STR_PAD_LEFT);
        }

        return $color;
    }

    protected function angle(): int
    {
        return random_int((-1 * $this->angle), $this->angle);
    }

    protected function lines(): Image|ImageManager
    {
        for ($i = 0; $i <= $this->lines; $i++) {
            $this->image->drawLine(function (LineFactory $line) use ($i) {
                $line->from(random_int(0, $this->image->width()) + $i * random_int(0, $this->image->height()), random_int(0, $this->image->height()));
                $line->to(random_int(0, $this->image->width()), random_int(0, $this->image->height()));
                $line->color($this->lineColor); // color of line
                $line->width($this->lineWidth); // line width in pixels
            });
        }

        return $this->image;
    }

    public function check(string $value): bool
    {
        if (! $this->sessionStore->has('captcha')) {
            return false;
        }

        $key = $this->sessionStore->get('captcha.key');
        $sensitive = $this->sessionStore->get('captcha.sensitive');
        $encrypt = $this->sessionStore->get('captcha.encrypt');

        if (! Cache::pull($this->get_cache_key($key))) {
            $this->sessionStore->remove('captcha');

            return false;
        }

        if (! $sensitive) {
            $value = Str::lower($value);
        }

        if ($encrypt) {
            $key = Crypt::decrypt($key);
        }

        $check = $this->hashManager->check($value, $key);
        if ($check) {
            $this->sessionStore->remove('captcha');
        }

        return $check;
    }

    protected function get_cache_key(string $key): string
    {
        return 'captcha_'.md5($key);
    }

    public function check_api(string $value, string $key, string $config = 'default'): bool
    {
        if (! Cache::pull($this->get_cache_key($key))) {
            return false;
        }

        $this->configure($config);

        if (! $this->sensitive) {
            $value = Str::lower($value);
        }

        if ($this->encrypt) {
            $decrypt = Crypt::decrypt($key);
            if ($decrypt) {
                $key = $decrypt;
            }
        }

        return $this->hashManager->check($value, $key);
    }

    public function src(string $config = 'default'): string
    {
        return url('captcha/'.$config).'?'.Str::random(8);
    }

    public function img(string $config = 'default', array $attrs = []): HtmlString
    {
        $attrs_str = '';
        foreach ($attrs as $attr => $value) {
            if ($attr === 'src') {
                continue;
            }

            $attrs_str .= $attr.'="'.$value.'" ';
        }

        return new HtmlString('<img src="'.$this->src($config).'" '.trim($attrs_str).'>');
    }
}
