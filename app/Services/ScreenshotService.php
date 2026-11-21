<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ScreenshotService
{
    public function capture(string $url): ?string
    {
        if (!config('app.features.alert_screenshots', false)) {
            return null;
        }

        if ($this->isPrivateUrl($url)) {
            Log::warning("Screenshot blocked for private/reserved URL: {$url}");
            return null;
        }

        $path = sys_get_temp_dir() . '/wtx_screenshot_' . md5($url . microtime()) . '.png';

        try {
            $response = Http::timeout(30)
                ->withHeaders(['Cache-Control' => 'no-cache'])
                ->post(config('services.browserless.endpoint') . '/screenshot?token=' . config('services.browserless.token'), [
                    'url' => $url,
                    'options' => [
                        'fullPage' => false,
                        'type' => 'png',
                    ],
                    'viewport' => [
                        'width' => 1280,
                        'height' => 800,
                    ],
                    'gotoOptions' => [
                        'waitUntil' => 'networkidle2',
                        'timeout' => 20000,
                    ],
                ]);

            if (!$response->successful()) {
                Log::warning("Screenshot failed for {$url}: HTTP {$response->status()} — {$response->body()}");
                return null;
            }

            file_put_contents($path, $response->body());

            return $path;
        } catch (\Throwable $e) {
            Log::warning("Screenshot failed for {$url}: {$e->getMessage()}");
            return null;
        }
    }

    private function isPrivateUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return true;
        }

        $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return true;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : @gethostbyname($host);

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
