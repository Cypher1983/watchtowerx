<?php

declare(strict_types=1);

use App\Jobs\SendIspOutageEmailJob;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('lets admins turn ISP email sending on and off in Settings, off to start', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');

    expect(is_feature_enabled('isp_email_sending'))->toBeFalse();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'isp_email_sending'))->assertRedirect();
    expect(is_feature_enabled('isp_email_sending'))->toBeTrue();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'isp_email_sending'));
    expect(is_feature_enabled('isp_email_sending'))->toBeFalse();
});

function sendableSite(): MonitoredSystem
{
    $isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co', 'cc_emails' => ['noc@fibre.co']]);

    return MonitoredSystem::factory()->create([
        'name' => 'Head Office', 'isp_id' => $isp->id, 'is_active' => true, 'http_online' => false,
        'last_downtime_at' => now()->subMinutes(20)->startOfSecond(),
    ]);
}

it('queues the outage email once per outage, with who sent it', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    $site = sendableSite();
    $user = User::factory()->create();
    $service = app(IspOutageEmailService::class);

    $first = $service->queueSend($site, $user);
    $second = $service->queueSend($site, null);

    expect($first->wasRecentlyCreated)->toBeTrue()
        ->and($second->is($first))->toBeTrue()
        ->and($second->wasRecentlyCreated)->toBeFalse()
        ->and($first->only(['channel', 'status', 'to_email', 'cc', 'sent_by_user_id']))->toBe([
            'channel' => IspNotification::CHANNEL_APP,
            'status' => IspNotification::STATUS_QUEUED,
            'to_email' => 'support@fibre.co',
            'cc' => ['noc@fibre.co'],
            'sent_by_user_id' => $user->id,
        ]);
    Queue::assertPushed(SendIspOutageEmailJob::class, 1);
});

it('queues again after a failed send or for a new outage', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    $site = sendableSite();
    $service = app(IspOutageEmailService::class);

    $service->queueSend($site, null)->update(['status' => IspNotification::STATUS_FAILED]);
    $service->queueSend($site, null);
    $site->update(['last_downtime_at' => now()->startOfSecond()]);
    $service->queueSend($site, null);

    expect(IspNotification::count())->toBe(3);
    Queue::assertPushed(SendIspOutageEmailJob::class, 3);
});

it('queues nothing while sending is off', function () {
    Queue::fake();
    $site = sendableSite();

    expect(app(IspOutageEmailService::class)->queueSend($site, null))->toBeNull()
        ->and(IspNotification::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('offers Notify ISP in the site header to those who may edit the site, while it is down and sending is on', function () {
    $this->seed(RolePermissionSeeder::class);
    ConfigService::set('isp_email_sending', true);
    $site = sendableSite();
    $site->update(['is_online' => false]);
    $editor = tap(User::factory()->create())->assignRole('admin');
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($editor)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.isp_email.to', 'support@fibre.co')
            ->where('site.isp_email.cc', ['noc@fibre.co'])
            ->where('site.isp_email.subject', 'Service outage – Head Office')
            ->where('site.isp_email.sent', null));
    $this->actingAs($viewer)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('site.isp_email', null));

    ConfigService::set('isp_email_sending', false);
    $this->actingAs($editor)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('site.isp_email', null));
});

it('sends from Notify ISP once per outage, as the signed-in user', function () {
    Queue::fake();
    $this->seed(RolePermissionSeeder::class);
    ConfigService::set('isp_email_sending', true);
    $site = sendableSite();
    $site->update(['is_online' => false]);
    $editor = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($editor)->post(route('monitored-sites.isp-email.send', $site))
        ->assertSessionHas('success', 'Sending the outage email to support@fibre.co.');
    $this->actingAs($editor)->post(route('monitored-sites.isp-email.send', $site))
        ->assertSessionHas('success', 'The ISP was already emailed about this outage, so nothing more was sent.');

    expect(IspNotification::sole()->sent_by_user_id)->toBe($editor->id);
    Queue::assertPushed(SendIspOutageEmailJob::class, 1);

    $this->actingAs($editor)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('site.isp_email.sent.status', IspNotification::STATUS_QUEUED));
});

it('refuses Notify ISP to viewers, for a site that is up, and while sending is off', function () {
    Queue::fake();
    $this->seed(RolePermissionSeeder::class);
    $site = sendableSite();
    $editor = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->post(route('monitored-sites.isp-email.send', $site))->assertForbidden();
    $this->actingAs($editor)->post(route('monitored-sites.isp-email.send', $site))
        ->assertSessionHas('error', 'Sending ISP outage emails is switched off in Settings.');

    ConfigService::set('isp_email_sending', true);
    $site->update(['is_online' => true]);
    $this->actingAs($editor)->post(route('monitored-sites.isp-email.send', $site))
        ->assertSessionHas('error', 'The site is up: there is no outage to tell the ISP about.');

    Queue::assertNothingPushed();
});
