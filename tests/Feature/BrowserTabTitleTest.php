<?php

declare(strict_types=1);

it('gives the page the app name for its tab titles', function () {
    config(['app.name' => 'WatchTowerX']);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<meta name="application-name" content="WatchTowerX">', false)
        ->assertDontSee('Laravel</title>', false);
});
