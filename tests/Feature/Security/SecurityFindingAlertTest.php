<?php

declare(strict_types=1);

use App\Jobs\SendSecurityFindingAlertJob;
use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['name' => 'Customer portal', 'isp_id' => null, 'server_id' => null]);
    $this->server = Server::factory()->create(['name' => 'prod-web']);
});

function alertFinding(MonitoredSystem|Server $subject, array $attributes = []): SecurityFinding
{
    return SecurityFinding::create([
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->id,
        'source' => 'debug_mode',
        'fingerprint' => Str::uuid()->toString(),
        'severity' => 'high',
        'title' => 'Debug mode is on in production',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        ...$attributes,
    ]);
}

it('lets admins turn security alerts on and off in Settings, off to start', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');

    expect(is_feature_enabled('security_alerts'))->toBeFalse();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'security_alerts'))->assertRedirect();
    expect(is_feature_enabled('security_alerts'))->toBeTrue();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'security_alerts'));
    expect(is_feature_enabled('security_alerts'))->toBeFalse();
});

/** @return list<ClientRequest> */
function securityAlertMessages(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage'))
        ->values()->all();
}

function securityAlertChannel(): void
{
    ConfigService::set('security_alerts', true);
    ConfigService::set('telegram_disabled', false);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 900]])]);
    $monitoring = TelegramConfig::create(['name' => 'Monitoring', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    ConfigService::set('monitoring_telegram_config_id', $monitoring->id);
}

it('sends one quiet message to the monitoring channel, worst first, with each subject linked', function () {
    securityAlertChannel();
    $high = alertFinding($this->site, ['title' => 'PHP 8.1 is end of life (v8.1.2)']);
    $critical = alertFinding($this->server, ['severity' => 'critical', 'title' => 'Debug mode is on in production']);

    SendSecurityFindingAlertJob::dispatchSync([$high->id, $critical->id]);

    $messages = securityAlertMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['chat_id'])->toBe('-100')
        ->and($messages[0]['disable_notification'])->toBeTrue()
        ->and($messages[0]['text'])
        ->toContain('*2 new security findings*')
        ->toContain('🔴 *Critical* · [prod\-web](http://localhost/servers/'.$this->server->id.")\nDebug mode is on in production")
        ->toContain('🟠 *High* · [Customer portal](http://localhost/monitored-sites/'.$this->site->id.")\nPHP 8\.1 is end of life \(v8\.1\.2\)")
        ->toContain('[Open the security overview](http://localhost/security)');
    expect(strpos($messages[0]['text'], 'Critical'))->toBeLessThan(strpos($messages[0]['text'], 'High'));
});

it('leaves out findings resolved since they were claimed, and sends nothing when none are left', function () {
    securityAlertChannel();
    $finding = alertFinding($this->site, ['resolved_at' => now()]);

    SendSecurityFindingAlertJob::dispatchSync([$finding->id]);

    expect(securityAlertMessages())->toBe([]);
});

it('cuts a long alert to ten findings', function () {
    securityAlertChannel();
    $ids = collect(range(1, 12))->map(fn (int $i) => alertFinding($this->site, ['title' => "Finding {$i}"])->id)->all();

    SendSecurityFindingAlertJob::dispatchSync($ids);

    expect(securityAlertMessages()[0]['text'])->toContain('*12 new security findings*')->toContain('…and 2 more');
});
