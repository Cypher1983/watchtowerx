<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->publicPath = storage_path('framework/testing/app-version-public');
    File::ensureDirectoryExists($this->publicPath.'/build');
    $this->app->usePublicPath($this->publicPath);
});

afterEach(function () {
    File::deleteDirectory($this->publicPath);
});

function writeVersionFile(string $contents): void
{
    file_put_contents(public_path('build/version.json'), $contents);
}

it('reads the version the build wrote', function () {
    writeVersionFile(json_encode([
        'version' => 'v3.0.0.0',
        'commit' => '075f58a',
        'built_at' => '2026-12-09T20:39:22.448Z',
    ]));

    expect(app_version())->toBe('v3.0.0.0')
        ->and(app_build())->toBe([
            'version' => 'v3.0.0.0',
            'commit' => '075f58a',
            'built_at' => '2026-12-09T20:39:22.448Z',
        ]);
});

it('falls back to dev without a build', function () {
    expect(app_build())->toBe(['version' => 'dev', 'commit' => null, 'built_at' => null]);
});

it('falls back to dev when the version file is not valid', function (string $contents) {
    writeVersionFile($contents);

    expect(app_version())->toBe('dev');
})->with([
    'not JSON' => ['{oops'],
    'no version' => ['{"commit":"075f58a"}'],
    'empty version' => ['{"version":""}'],
    'not a string' => ['{"version":3}'],
]);

it('ignores a commit or build time of the wrong type', function () {
    writeVersionFile('{"version":"v3.0.0.0+2","commit":42,"built_at":false}');

    expect(app_build())->toBe(['version' => 'v3.0.0.0+2', 'commit' => null, 'built_at' => null]);
});
