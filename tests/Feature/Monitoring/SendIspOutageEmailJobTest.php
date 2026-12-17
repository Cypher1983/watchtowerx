<?php

declare(strict_types=1);

use App\Jobs\SendIspOutageEmailJob;
use App\Mail\IspOutageEmail;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function queuedIspEmail(): IspNotification
{
    return IspNotification::create([
        'isp_id' => Isp::factory()->create()->id,
        'channel' => IspNotification::CHANNEL_APP,
        'status' => IspNotification::STATUS_QUEUED,
        'to_email' => 'support@fibre.co',
        'cc' => ['noc@fibre.co', 'ops@example.com'],
        'subject' => 'Service outage – Head Office',
        'body' => "Hello Fibre Co support,\r\n\r\nSite: Head Office",
    ]);
}

function ispEmailSending(bool $on): void
{
    ConfigService::set('isp_email_sending', $on);
}

it('sends the recorded email and marks it sent', function () {
    Mail::fake();
    ispEmailSending(true);
    $notification = queuedIspEmail();

    (new SendIspOutageEmailJob($notification->id))->handle();

    Mail::assertSent(IspOutageEmail::class, fn (IspOutageEmail $mail) => $mail->hasTo('support@fibre.co')
        && $mail->hasCc('noc@fibre.co') && $mail->hasCc('ops@example.com')
        && $mail->hasSubject('Service outage – Head Office'));
    expect($notification->fresh()->status)->toBe(IspNotification::STATUS_SENT);
});

it('renders the recorded body as plain text', function () {
    $notification = queuedIspEmail();

    expect((new IspOutageEmail($notification))->render())->toContain('Site: Head Office')->not->toContain('&');
});

it('sends once however often the job runs', function () {
    Mail::fake();
    ispEmailSending(true);
    $notification = queuedIspEmail();

    (new SendIspOutageEmailJob($notification->id))->handle();
    (new SendIspOutageEmailJob($notification->id))->handle();

    Mail::assertSentCount(1);
});

it('records a failure instead of sending once sending is turned off', function () {
    Mail::fake();
    ispEmailSending(false);
    $notification = queuedIspEmail();

    (new SendIspOutageEmailJob($notification->id))->handle();

    Mail::assertNothingSent();
    expect($notification->fresh()->only(['status', 'error']))->toBe([
        'status' => IspNotification::STATUS_FAILED,
        'error' => 'Not sent: ISP email sending was turned off in Settings.',
    ]);
});

it('records the mailer\'s error when sending fails', function () {
    ispEmailSending(true);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection refused'));
    $notification = queuedIspEmail();

    (new SendIspOutageEmailJob($notification->id))->handle();

    expect($notification->fresh()->only(['status', 'error']))->toBe([
        'status' => IspNotification::STATUS_FAILED,
        'error' => 'Connection refused',
    ]);
});
