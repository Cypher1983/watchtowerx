<?php

use App\Models\AlertSoundEvent;
use App\Models\EnvironmentAlertPolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;

uses(DatabaseTruncation::class);

it('keeps the rows migrations insert when it truncates', function () {
    User::factory()->create();

    $this->truncateTablesForAllConnections();

    expect(User::count())->toBe(0)
        ->and(AlertSoundEvent::count())->toBe(count(AlertSoundEvent::KEYS))
        ->and(EnvironmentAlertPolicy::count())->toBe(3);
});
