<?php

declare(strict_types=1);

use App\Models\EmailMailbox;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->mailbox = EmailMailbox::create([
        'name' => 'Support', 'host' => '93.184.216.34', 'port' => 993, 'encryption' => 'ssl',
        'username' => 'support@example.com', 'password' => 'original-secret', 'folder' => 'INBOX',
        'mark_as_seen' => true, 'is_active' => true,
    ]);
});

function mailboxForm(array $overrides = []): array
{
    return ['name' => 'Support', 'host' => '93.184.216.34', 'port' => 993, 'encryption' => 'ssl', 'folder' => 'INBOX', ...$overrides];
}

it('requires credentials when creating a mailbox', function () {
    $this->actingAs($this->admin)->post(route('settings.email-mailboxes.store'), mailboxForm(['name' => 'New']))
        ->assertSessionHasErrors(['username', 'password']);
});

it('keeps the stored credentials when an update leaves them empty', function () {
    $this->actingAs($this->admin)->put(route('settings.email-mailboxes.update', $this->mailbox), mailboxForm([
        'folder' => 'Alerts', 'password' => '',
    ]))->assertSessionHasNoErrors();

    $fresh = $this->mailbox->fresh();
    expect($fresh->folder)->toBe('Alerts')
        ->and($fresh->username)->toBe('support@example.com')
        ->and($fresh->password)->toBe('original-secret');
});

it('refuses users without mailbox rights before validating', function () {
    $viewer = tap(User::factory()->create())->givePermissionTo('view email mailboxes');

    $this->actingAs($viewer)->put(route('settings.email-mailboxes.update', $this->mailbox), [])->assertForbidden();
});

it('sends the mailbox show url to its edit page, as there is no show page', function () {
    $this->actingAs($this->admin)->get(route('settings.email-mailboxes.show', $this->mailbox))
        ->assertRedirect(route('settings.email-mailboxes.edit', $this->mailbox));
});
