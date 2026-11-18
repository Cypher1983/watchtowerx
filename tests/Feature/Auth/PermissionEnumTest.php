<?php

declare(strict_types=1);

use App\Enums\Permission;
use Symfony\Component\Finder\Finder;

it('defines every permission name referenced as a string literal in app code', function () {
    $pattern = "/(?:hasPermissionTo|checkPermissionTo|hasAnyPermission|givePermissionTo|can|cannot)\(\s*\[?\s*'([a-z]+(?: [a-z]+)+)'/";

    $referenced = [];
    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        preg_match_all($pattern, $file->getContents(), $matches);
        foreach ($matches[1] as $name) {
            $referenced[$name] = $file->getRelativePathname();
        }
    }

    $missing = array_diff_key($referenced, array_flip(Permission::values()));

    expect($referenced)->not->toBeEmpty()
        ->and($missing)->toBe([]);
});

it('checks permissions through the enum instead of string literals', function () {
    $offenders = [];
    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        if (preg_match("/(?:hasPermissionTo|checkPermissionTo|hasAnyPermission)\(\s*\[?\s*'/", $file->getContents())) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('has unique permission values', function () {
    expect(Permission::values())->toHaveCount(count(array_unique(Permission::values())));
});
