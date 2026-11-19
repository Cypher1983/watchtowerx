<?php

declare(strict_types=1);

use App\Models\EmailMailbox;
use App\Models\User;
use App\Services\EmailMonitorService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

function mailboxPayload(array $overrides = []): array
{
    return [
        'name' => 'Support',
        'host' => '93.184.216.34',
        'port' => 993,
        'encryption' => 'ssl',
        'username' => 'support@example.com',
        'password' => 'secret',
        'folder' => 'INBOX',
        ...$overrides,
    ];
}

function storedMailbox(array $overrides = []): EmailMailbox
{
    return EmailMailbox::create([...mailboxPayload(), 'mark_as_seen' => false, 'is_active' => true, ...$overrides]);
}

it('accepts a public host on a standard IMAP port', function () {
    $this->actingAs($this->admin)
        ->post(route('settings.email-mailboxes.store'), mailboxPayload())
        ->assertSessionHasNoErrors();

    expect(EmailMailbox::count())->toBe(1);
});

it('refuses internal hosts and non-IMAP ports', function (array $overrides, string $field) {
    $this->actingAs($this->admin)
        ->post(route('settings.email-mailboxes.store'), mailboxPayload($overrides))
        ->assertSessionHasErrors($field);

    $mailbox = storedMailbox();
    $this->actingAs($this->admin)
        ->put(route('settings.email-mailboxes.update', $mailbox), mailboxPayload($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'loopback host' => [['host' => '127.0.0.1'], 'host'],
    'private host' => [['host' => '10.0.0.8'], 'host'],
    'redis port' => [['port' => 6379], 'port'],
]);

it('does not connect to a mailbox whose host no longer resolves publicly', function () {
    $mailbox = storedMailbox(['host' => '127.0.0.1']);

    $this->actingAs($this->admin)
        ->postJson(route('settings.email-mailboxes.test-connection', $mailbox))
        ->assertJson(['success' => false, 'message' => 'The mailbox host does not resolve to a public address.']);

    expect(fn () => app(EmailMonitorService::class)->processMailbox($mailbox))
        ->toThrow(RuntimeException::class, 'does not resolve to a public address');
});
