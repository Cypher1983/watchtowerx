<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Spatie\Browsershot\Browsershot;

class ScreenshotService
{
    public function capture(string $url): ?string
    {
        if (!config('app.features.alert_screenshots', false)) {
            return null;
        }

        $path = sys_get_temp_dir() . '/wtx_screenshot_' . md5($url . microtime()) . '.png';

        try {
            Browsershot::url($url)
                ->windowSize(1280, 800)
                ->waitUntilNetworkIdle()
                ->timeout(20)
                ->save($path);

            return $path;
        } catch (\Throwable $e) {
            Log::warning("Screenshot failed for {$url}: {$e->getMessage()}");
            return null;
        }
    }
}
