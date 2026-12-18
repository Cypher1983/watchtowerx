<?php

declare(strict_types=1);

use App\Jobs\SendIspRecoveryEmailJob;
use App\Mail\IspOutageRecoveryEmail;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\Isp\IspRecoveryEmailService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('isp_email_sending', true);
    $this->isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co']);
});

/**
 * An outage email WatchTowerX sent about these sites, in their current outage.
 */
function sentOutageEmail(array $sites, array $overrides = []): IspNotification
{
    $notification = IspNotification::create([
        'isp_id' => test()->isp->id, 'channel' => IspNotification::CHANNEL_APP, 'status' => IspNotification::STATUS_SENT,
        'to_email' => 'support@fibre.co', 'cc' => ['noc@fibre.co'], 'subject' => 'Service outage – Portal',
        'message_id' => 'abc123@watchtowerx.test', ...$overrides,
    ]);
    $notification->sites()->attach(collect($sites)->mapWithKeys(fn (MonitoredSystem $site) => [
        $site->id => ['outage_started_at' => $site->last_downtime_at],
    ])->all());

    return $notification;
}

function downSiteForIsp(string $name = 'Portal'): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'name' => $name, 'isp_id' => test()->isp->id, 'is_active' => true, 'is_online' => false,
        'last_downtime_at' => now()->subMinutes(40)->startOfSecond(),
    ]);
}

it('queues the recovery once every site of the email is back up, and once only', function () {
    Queue::fake();
    $portal = downSiteForIsp();
    $shop = downSiteForIsp('Shop');
    $notification = sentOutageEmail([$portal, $shop]);
    $service = app(IspRecoveryEmailService::class);

    $portal->update(['is_online' => true]);
    expect($service->sendDue())->toBe(0);

    $shop->update(['is_online' => true]);
    expect($service->sendDue())->toBe(1)
        ->and($service->sendDue())->toBe(0)
        ->and($notification->fresh()->recovery_sent_at)->not->toBeNull();
    Queue::assertPushed(SendIspRecoveryEmailJob::class, 1);
});

it('counts a site that moved on to a new outage as recovered from the reported one', function () {
    $site = downSiteForIsp();
    $notification = sentOutageEmail([$site]);
    $site->update(['last_downtime_at' => now()->startOfSecond()]);

    expect(app(IspRecoveryEmailService::class)->isOver($notification->fresh('sites')))->toBeTrue();
});

it('sends no recovery for drafts, failed or old emails, or while sending is off', function (Closure $setup) {
    Queue::fake();
    $site = downSiteForIsp();
    $notification = sentOutageEmail([$site]);
    $site->update(['is_online' => true]);
    $setup($notification);

    expect(app(IspRecoveryEmailService::class)->sendDue())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'a draft' => [fn (IspNotification $n) => $n->update(['channel' => IspNotification::CHANNEL_MAIL_APP, 'status' => IspNotification::STATUS_DRAFTED])],
    'failed' => [fn (IspNotification $n) => $n->update(['status' => IspNotification::STATUS_FAILED])],
    'no message id' => [fn (IspNotification $n) => $n->update(['message_id' => null])],
    'older than a week' => [fn (IspNotification $n) => IspNotification::whereKey($n->id)->update(['created_at' => now()->subDays(8)])],
    'sending off' => [fn () => ConfigService::set('isp_email_sending', false)],
]);

it('replies in the thread of the outage email with the ISP reference', function () {
    Mail::fake();
    $site = downSiteForIsp();
    $notification = sentOutageEmail([$site], ['reference' => 'TCK-42']);

    (new SendIspRecoveryEmailJob($notification->id))->handle();

    Mail::assertSent(IspOutageRecoveryEmail::class, function (IspOutageRecoveryEmail $mail) {
        $headers = $mail->headers();

        return $mail->hasTo('support@fibre.co')
            && $mail->hasCc('noc@fibre.co')
            && $mail->envelope()->subject === 'Re: Service outage – Portal'
            && $headers->references === ['abc123@watchtowerx.test']
            && $headers->text === ['In-Reply-To' => '<abc123@watchtowerx.test>']
            && str_contains($mail->body, 'Portal: back up as of')
            && str_contains($mail->body, 'down 40 minutes')
            && str_contains($mail->body, 'Your reference: TCK-42');
    });
});

it('runs the recoveries with the scheduled command', function () {
    $this->artisan('isp-emails:send-due')->expectsOutputToContain('ISP recovery emails queued')->assertSuccessful();
});

it('lets someone who may edit the ISP note its reference on an email', function () {
    $this->seed(RolePermissionSeeder::class);
    $notification = sentOutageEmail([downSiteForIsp()]);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->patch(route('isps.notifications.reference', [$this->isp, $notification]), ['reference' => 'X'])->assertForbidden();
    $this->actingAs($admin)->patch(route('isps.notifications.reference', [$this->isp, $notification]), ['reference' => '  TCK-42 '])->assertRedirect();
    expect($notification->fresh()->reference)->toBe('TCK-42');

    $other = Isp::factory()->create();
    $this->actingAs($admin)->patch(route('isps.notifications.reference', [$other, $notification]), ['reference' => 'Y'])->assertNotFound();
    $this->actingAs($admin)->patch(route('isps.notifications.reference', [$this->isp, $notification]), ['reference' => ''])->assertRedirect();
    expect($notification->fresh()->reference)->toBeNull();
});
