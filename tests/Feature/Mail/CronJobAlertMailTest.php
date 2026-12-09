<?php

declare(strict_types=1);

use App\Mail\CronJobAlert;
use App\Models\MonitoredSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->server = MonitoredSystem::factory()->create(['name' => 'Payroll Server']);
});

it('lists the jobs that need attention and those that recovered', function () {
    $mail = new CronJobAlert(
        $this->server,
        [['name' => 'backup', 'description' => 'failed (exit code 2)']],
        ['reports'],
    );

    $mail->assertHasSubject('Cron Job Alert: Payroll Server');
    $mail->assertSeeInHtml('backup');
    $mail->assertSeeInHtml('failed (exit code 2)');
    $mail->assertSeeInHtml('reports');
});

it('announces a recovery only', function () {
    $mail = new CronJobAlert($this->server, [], ['backup']);

    $mail->assertHasSubject('Cron Jobs Recovered: Payroll Server');
    $mail->assertSeeInHtml('Running normally again');
    $mail->assertDontSeeInHtml('failed or missed their schedule');
});
