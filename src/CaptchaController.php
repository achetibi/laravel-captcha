<?php

declare(strict_types=1);

namespace LaravelCaptcha;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class CaptchaController extends Controller
{
    public function getCaptcha(Captcha $captcha, string $config = 'default'): Response
    {
        if (ob_get_contents()) {
            ob_clean();
        }

        return $captcha->create($config);
    }

    public function getCaptchaApi(Captcha $captcha, string $config = 'default'): array
    {
        return $captcha->create($config, true);
    }
}
