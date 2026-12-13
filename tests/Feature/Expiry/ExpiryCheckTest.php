<?php

declare(strict_types=1);

use App\Jobs\SendExpiryAlertJob;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\TelegramConfig;
use App\Services\Expiry\CertificateFetcher;
use App\Services\Expiry\DomainExpiryFetcher;
use App\Services\Expiry\ExpiryCheckService;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\PublicAddressGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-13 06:30:00');
    AlertPolicy::clearCache();
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('telegram_disabled', false);

    $this->channel = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Portal', 'url' => 'https://shop.example.co.za/login', 'telegram_config_id' => $this->channel->id,
        'env_type' => 'Production', 'is_active' => true,
    ]);

    $this->mock(PublicAddressGuard::class, fn ($mock) => $mock->shouldReceive('publicAddressesOfUrl')->andReturn(['203.0.113.10']));
    $this->certificateExpiry = Carbon::parse('2027-06-01');
    $this->mock(CertificateFetcher::class, fn ($mock) => $mock->shouldReceive('fetch')
        ->andReturnUsing(fn () => ['expires_at' => $this->certificateExpiry, 'issuer' => "Let's Encrypt"]));

    $this->domainExpiry = '2027-06-01T00:00:00Z';
    $this->rdapStatus = 200;
    Http::fake([
        'rdap.org/*' => fn () => $this->rdapStatus !== 200 ? Http::response([], $this->rdapStatus) : Http::response(['events' => [
            ['eventAction' => 'registration', 'eventDate' => '2010-01-01T00:00:00Z'],
            ['eventAction' => 'expiration', 'eventDate' => $this->domainExpiry],
        ]]),
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]]),
    ]);
});

function expiryTelegramTexts(): array
{
    return Http::recorded()
        ->filter(fn ($pair) => str_contains($pair[0]->url(), 'api.telegram.org'))
        ->map(fn ($pair) => $pair[0]->data()['text'] ?? '')
        ->values()->all();
}

it('finds the registered domain of a host', function (string $host, ?string $domain) {
    expect(app(DomainExpiryFetcher::class)->registeredDomain($host))->toBe($domain);
})->with([
    ['shop.example.co.za', 'example.co.za'],
    ['example.co.za', 'example.co.za'],
    ['www.example.com', 'example.com'],
    ['a.b.example.org.uk', 'example.org.uk'],
    ['api.example.io', 'example.io'],
    ['203.0.113.10', null],
    ['localhost', null],
]);

it('maps days left onto the warning thresholds', function (string $expires, ?int $threshold) {
    expect(app(ExpiryCheckService::class)->thresholdFor(Carbon::parse($expires)))->toBe($threshold);
})->with([
    'far off' => ['2027-03-01 06:30:00', null],
    '30 days' => ['2027-01-12 06:30:00', 30],
    '20 days' => ['2027-01-02 06:30:00', 30],
    '14 days' => ['2026-12-27 06:30:00', 14],
    '3 days' => ['2026-12-16 06:30:00', 7],
    'today' => ['2026-12-13 18:00:00', 7],
    'expired' => ['2026-12-12 06:30:00', ExpiryCheckService::EXPIRED],
]);

it('stores what it finds and warns about nothing far off', function () {
    Queue::fake();

    $this->artisan('expiry:check')->assertSuccessful();

    $site = $this->site->fresh();
    expect($site->ssl_expires_at->toDateString())->toBe('2027-06-01')
        ->and($site->ssl_issuer)->toBe("Let's Encrypt")
        ->and($site->ssl_error)->toBeNull()
        ->and($site->ssl_checked_at)->not->toBeNull()
        ->and($site->domain_expires_at->toDateString())->toBe('2027-06-01')
        ->and($site->domain_checked_at)->not->toBeNull();
    Queue::assertNothingPushed();
    Http::assertSent(fn (Request $request) => $request->url() === 'https://rdap.org/domain/example.co.za');
});

it('warns once per threshold and again as each lower one is crossed', function () {
    $this->certificateExpiry = Carbon::parse('2027-01-02 12:00:00');

    $this->artisan('expiry:check');
    $this->artisan('expiry:check');

    expect(expiryTelegramTexts())->toHaveCount(1)
        ->and(expiryTelegramTexts()[0])->toContain('Expiry Warning')->toContain('expires in 20 days')
        ->and($this->site->fresh()->ssl_alerted_days)->toBe(30);

    $this->travelTo('2026-12-27 06:30:00');
    $this->artisan('expiry:check');

    expect(expiryTelegramTexts())->toHaveCount(2)
        ->and(expiryTelegramTexts()[1])->toContain('expires in 6 days')
        ->and($this->site->fresh()->ssl_alerted_days)->toBe(7)
        ->and(Alert::where('system_id', $this->site->id)->pluck('alert_type')->all())->toBe(['Warning', 'Critical']);
});

it('warns about an expired certificate and the domain together', function () {
    $this->certificateExpiry = Carbon::parse('2026-12-10');
    $this->domainExpiry = '2026-12-20T00:00:00Z';

    $this->artisan('expiry:check');

    expect(expiryTelegramTexts())->toHaveCount(1)
        ->and(expiryTelegramTexts()[0])->toContain('TLS certificate for shop')->toContain('expired on 10 Dec 2026')
        ->toContain('Domain registration of example')->toContain('expires in 6 days');
});

it('starts over after a renewal', function () {
    $this->site->update(['ssl_alerted_days' => 7, 'domain_alerted_days' => 14]);

    $this->artisan('expiry:check');

    $site = $this->site->fresh();
    expect($site->ssl_alerted_days)->toBeNull()->and($site->domain_alerted_days)->toBeNull()
        ->and(expiryTelegramTexts())->toBe([]);
});

it('keeps the last date found when a lookup fails', function () {
    $this->site->update(['ssl_expires_at' => '2027-03-01 00:00:00', 'domain_expires_at' => '2027-04-01 00:00:00']);
    $this->mock(CertificateFetcher::class, fn ($mock) => $mock->shouldReceive('fetch')->andThrow(new RuntimeException('Connection refused')));
    $this->rdapStatus = 404;

    $this->artisan('expiry:check')->assertSuccessful();

    $site = $this->site->fresh();
    expect($site->ssl_expires_at->toDateString())->toBe('2027-03-01')
        ->and($site->ssl_error)->toBe('Connection refused')
        ->and($site->domain_expires_at->toDateString())->toBe('2027-04-01')
        ->and($site->domain_error)->toContain('HTTP 404');
});

it('does not connect to a host that resolves to a private address', function () {
    $this->mock(PublicAddressGuard::class, fn ($mock) => $mock->shouldReceive('publicAddressesOfUrl')->andReturn([]));
    $this->mock(CertificateFetcher::class, fn ($mock) => $mock->shouldNotReceive('fetch'));

    $this->artisan('expiry:check');

    expect($this->site->fresh()->ssl_error)->toBe('The host does not resolve to a public address');
});

it('looks a shared domain up once per run and skips paused sites and plain http certificates', function () {
    MonitoredSystem::factory()->create(['url' => 'http://www.example.co.za', 'is_active' => true]);
    $paused = MonitoredSystem::factory()->create(['url' => 'https://paused.example.com', 'is_active' => false]);

    $this->artisan('expiry:check')->expectsOutputToContain('2 sites checked');

    Http::assertSentCount(1);
    expect($paused->fresh()->ssl_checked_at)->toBeNull()
        ->and(MonitoredSystem::where('url', 'http://www.example.co.za')->first()->ssl_checked_at)->toBeNull();
});

it('records the warning but sends no Telegram message when notifications are off', function () {
    ConfigService::set('send_monitored_site_notifications', false);
    $this->certificateExpiry = Carbon::parse('2026-12-20');

    $this->artisan('expiry:check');

    expect(expiryTelegramTexts())->toBe([])
        ->and(Alert::where('system_id', $this->site->id)->value('message'))->toContain('expires in 6 days');
});

it('stays quiet during a maintenance window that suppresses alerts', function () {
    $this->site->update(['maintenance_starts_at' => now()->subHour(), 'maintenance_ends_at' => now()->addHour(), 'maintenance_suppress_alerts' => true]);
    $this->certificateExpiry = Carbon::parse('2026-12-20');

    $this->artisan('expiry:check');

    expect(expiryTelegramTexts())->toBe([]);
});

it('is an allowed scheduled command, scheduled daily', function () {
    expect(ScheduledTask::ALLOWED_COMMANDS)->toContain('expiry:check')
        ->and(ScheduledTask::where('command', 'expiry:check')->value('cron_expression'))->toBe('30 6 * * *');
});

it('escapes the site name in the Telegram message', function () {
    $this->site->update(['name' => 'Shop (live)']);

    SendExpiryAlertJob::dispatchSync($this->site->fresh(), [
        ['kind' => 'ssl', 'name' => 'shop.example.co.za', 'days' => 5, 'expires_at' => '2026-12-18T00:00:00+02:00'],
    ]);

    expect(expiryTelegramTexts()[0])->toContain('Shop \(live\)')->toContain('shop\.example\.co\.za');
});
