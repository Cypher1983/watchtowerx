<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * v-html renders raw HTML. Only these uses are reviewed as safe: static SVG icon
 * paths defined in the page itself, and Laravel's own pagination labels.
 */
const REVIEWED_V_HTML = [
    'Components/Pagination.vue' => 'link.label',
    'Pages/MonitoredSites/Create.vue' => 'tab.icon',
    'Pages/MonitoredSites/Edit.vue' => 'tab.icon',
    'Pages/MonitoredSites/Show.vue' => 'tab.icon',
];

it('renders no user data as raw HTML', function () {
    $unreviewed = [];

    foreach (Finder::create()->files()->in(resource_path('js'))->name('*.vue') as $file) {
        $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());

        preg_match_all('/v-html="([^"]+)"/', $file->getContents(), $matches);

        foreach ($matches[1] as $expression) {
            if ((REVIEWED_V_HTML[$path] ?? null) !== $expression) {
                $unreviewed[] = "{$path}: v-html=\"{$expression}\"";
            }
        }
    }

    expect($unreviewed)->toBe([]);
});
