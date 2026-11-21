<?php

declare(strict_types=1);

use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use App\Models\TelegramConfig;
use App\Services\EmailMonitorService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Webklex\IMAP\Facades\Client;
use Webklex\PHPIMAP\Client as ImapClient;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Query\WhereQuery;
use Webklex\PHPIMAP\Support\MessageCollection;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->mailbox = EmailMailbox::create([
        'name' => 'Support', 'host' => '93.184.216.34', 'port' => 993, 'encryption' => 'ssl',
        'username' => 'support@example.com', 'password' => 'secret', 'folder' => 'INBOX',
        'mark_as_seen' => true, 'is_active' => true,
    ]);
    $telegram = TelegramConfig::create(['name' => 'support', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
    EmailRoutingRule::create([
        'email_mailbox_id' => $this->mailbox->id, 'name' => 'Everything', 'priority' => 1, 'match_mode' => 'all',
        'telegram_config_id' => $telegram->id, 'message_template' => '{subject}', 'is_active' => true,
    ]);
});

/** One unseen message in a fake IMAP inbox; returns the message mock. */
function inboxWithOneMessage(string $messageId = '<alert-1@example.com>'): MockInterface
{
    $message = Mockery::mock();
    $message->shouldReceive('getMessageId')->andReturn($messageId);
    $message->shouldReceive('getUid')->andReturn(42);
    $message->shouldReceive('getSubject')->andReturn('Server down');
    $message->shouldReceive('getFrom')->andReturn([(object) ['mailbox' => 'ops', 'host' => 'example.com', 'personal' => 'Ops']]);
    $message->shouldReceive('getTextBody')->andReturn('Body');
    $message->shouldReceive('getHTMLBody')->andReturn('');

    // The IMAP classes have typed returns, so each layer is mocked as its real class.
    $query = Mockery::mock(WhereQuery::class);
    $query->shouldReceive('unseen')->andReturnSelf();
    $query->shouldReceive('get')->andReturn(new MessageCollection([$message]));
    $folder = Mockery::mock(Folder::class);
    $folder->shouldReceive('query')->andReturn($query);
    $client = Mockery::mock(ImapClient::class);
    $client->shouldReceive('connect');
    $client->shouldReceive('getFolder')->andReturn($folder);
    Client::shouldReceive('make')->andReturn($client);

    return $message;
}

function telegramReturns(array $result): void
{
    test()->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->once()->andReturn($result));
}

it('marks a message seen once it was delivered', function () {
    $message = inboxWithOneMessage();
    telegramReturns(['success' => true]);
    $message->shouldReceive('setFlag')->once()->with('Seen');

    expect(app(EmailMonitorService::class)->processMailbox($this->mailbox))->toBe(1);
});

it('leaves a message unseen when Telegram delivery fails, so the next run retries it', function () {
    $message = inboxWithOneMessage();
    telegramReturns(['success' => false, 'error' => 'Bad Gateway']);
    $message->shouldNotReceive('setFlag');

    expect(app(EmailMonitorService::class)->processMailbox($this->mailbox))->toBe(0);
});

it('treats the Telegram kill-switch as handled rather than queuing messages', function () {
    $message = inboxWithOneMessage();
    telegramReturns(['success' => false, 'disabled' => true, 'message' => 'Telegram messaging is disabled']);
    $message->shouldReceive('setFlag')->once()->with('Seen');

    expect(app(EmailMonitorService::class)->processMailbox($this->mailbox))->toBe(1);
});

it('exits with failure when a mailbox could not be processed', function () {
    $this->mailbox->update(['host' => '127.0.0.1']); // refused before connecting

    $this->artisan('email:monitor-mailboxes')->assertFailed();
});

it('forwards a message only once when the mailbox leaves messages unseen', function () {
    $this->mailbox->update(['mark_as_seen' => false]);
    $message = inboxWithOneMessage();
    telegramReturns(['success' => true]); // once, across both runs
    $message->shouldNotReceive('setFlag');

    $service = app(EmailMonitorService::class);

    expect($service->processMailbox($this->mailbox))->toBe(1)
        ->and($service->processMailbox($this->mailbox))->toBe(0)
        ->and($this->mailbox->processedMessages()->count())->toBe(1);
});

it('retries an unseen-mailbox message whose delivery failed', function () {
    $this->mailbox->update(['mark_as_seen' => false]);
    inboxWithOneMessage();
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->twice()
        ->andReturn(['success' => false, 'error' => 'Bad Gateway'], ['success' => true]));

    $service = app(EmailMonitorService::class);

    expect($service->processMailbox($this->mailbox))->toBe(0)
        ->and($service->processMailbox($this->mailbox))->toBe(1)
        ->and($this->mailbox->processedMessages()->count())->toBe(1);
});

it('recognises a message without a Message-ID by its UID in the folder', function () {
    $this->mailbox->update(['mark_as_seen' => false]);
    inboxWithOneMessage(messageId: '');
    telegramReturns(['success' => true]);

    $service = app(EmailMonitorService::class);
    $service->processMailbox($this->mailbox);

    expect($service->processMailbox($this->mailbox))->toBe(0)
        ->and($this->mailbox->processedMessages()->value('message_key'))->toBe(hash('sha256', 'uid:INBOX:42'));
});

it('keeps no record for a mailbox that marks messages seen', function () {
    $message = inboxWithOneMessage();
    telegramReturns(['success' => true]);
    $message->shouldReceive('setFlag')->once()->with('Seen');

    app(EmailMonitorService::class)->processMailbox($this->mailbox);

    expect($this->mailbox->processedMessages()->exists())->toBeFalse();
});
it('skips the messages already waiting without forwarding them, so the next run sends nothing', function () {
    $this->mailbox->update(['mark_as_seen' => false]);
    inboxWithOneMessage();
    $this->partialMock(TelegramService::class, fn ($mock) => $mock->shouldNotReceive('sendMessageByConfig'));

    $service = app(EmailMonitorService::class);

    expect($service->skipExisting($this->mailbox))->toBe(1)
        ->and($service->processMailbox($this->mailbox))->toBe(0)
        ->and($this->mailbox->processedMessages()->count())->toBe(1);
});

it('marks waiting messages seen when skipping a mailbox that marks messages seen', function () {
    $message = inboxWithOneMessage();
    $this->partialMock(TelegramService::class, fn ($mock) => $mock->shouldNotReceive('sendMessageByConfig'));
    $message->shouldReceive('setFlag')->once()->with('Seen');

    expect(app(EmailMonitorService::class)->skipExisting($this->mailbox))->toBe(1);
});

it('skips waiting messages from the command line', function () {
    $this->mailbox->update(['mark_as_seen' => false]);
    inboxWithOneMessage();
    $this->partialMock(TelegramService::class, fn ($mock) => $mock->shouldNotReceive('sendMessageByConfig'));

    $this->artisan('email:monitor-mailboxes --skip-existing')
        ->expectsOutputToContain('1 waiting message(s) marked handled, none forwarded.')
        ->assertSuccessful();
});
