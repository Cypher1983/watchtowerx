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
function inboxWithOneMessage(): MockInterface
{
    $message = Mockery::mock();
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
