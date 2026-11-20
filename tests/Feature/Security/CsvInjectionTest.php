<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\SystemServices\CsvExporter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('neutralises cells a spreadsheet would run as a formula', function (mixed $value, mixed $expected) {
    expect(app(CsvExporter::class)->cell($value))->toBe($expected);
})->with([
    'formula' => ['=HYPERLINK("http://evil")', '\'=HYPERLINK("http://evil")'],
    'plus' => ['+27 11 000 0000', "'+27 11 000 0000"],
    'minus' => ['-1+1', "'-1+1"],
    'at' => ['@SUM(A1)', "'@SUM(A1)"],
    'tab' => ["\t=1", "'\t=1"],
    'plain text' => ['Billing API', 'Billing API'],
    'empty' => ['', ''],
    'number' => [-5, -5],
    'null' => [null, null],
]);

it('exports a malicious site name as text', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    MonitoredSystem::factory()->create(['name' => '=cmd|\'/c calc\'!A1']);

    $csv = $this->actingAs($admin)->get(route('monitored-sites.export'))->streamedContent();

    expect($csv)->toContain("'=cmd|")
        ->and($csv)->not->toContain(',=cmd|');
});
