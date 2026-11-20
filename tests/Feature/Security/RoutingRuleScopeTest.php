<?php

declare(strict_types=1);

use App\Models\EmailFieldExtraction;
use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

function mailboxWithRule(string $name): EmailRoutingRule
{
    $mailbox = EmailMailbox::create([
        'name' => $name, 'host' => '93.184.216.34', 'port' => 993, 'encryption' => 'ssl',
        'username' => "{$name}@example.com", 'password' => 'secret', 'folder' => 'INBOX',
        'mark_as_seen' => true, 'is_active' => true,
    ]);

    return EmailRoutingRule::create([
        'email_mailbox_id' => $mailbox->id, 'name' => "{$name} rule", 'priority' => 1,
        'match_mode' => 'all', 'message_template' => '{subject}', 'is_active' => true,
    ]);
}

function ruleUpdate(EmailRoutingRule $rule, array $fieldExtractions = []): array
{
    return ['name' => $rule->name, 'message_template' => '{subject}', 'field_extractions' => $fieldExtractions];
}

it('never edits another rule\'s field extractions through an update', function () {
    $mine = mailboxWithRule('mine');
    $theirs = mailboxWithRule('theirs');
    $foreign = EmailFieldExtraction::create([
        'email_routing_rule_id' => $theirs->id, 'field_name' => 'ticket', 'source' => 'subject',
        'extraction_type' => 'regex', 'pattern' => '/#(\d+)/', 'priority' => 0,
    ]);

    $this->actingAs($this->admin)->put(route('settings.email-mailboxes.rules.update', [$mine->mailbox, $mine]), ruleUpdate($mine, [
        ['id' => $foreign->id, 'field_name' => 'hijacked', 'source' => 'subject', 'extraction_type' => 'full_text'],
    ]))->assertRedirect();

    expect($foreign->fresh()->field_name)->toBe('ticket');
});

it('only reaches a rule through the mailbox it belongs to', function () {
    $mine = mailboxWithRule('mine');
    $theirs = mailboxWithRule('theirs');

    $this->actingAs($this->admin)
        ->put(route('settings.email-mailboxes.rules.update', [$mine->mailbox, $theirs]), ruleUpdate($theirs))
        ->assertNotFound();
    $this->actingAs($this->admin)
        ->delete(route('settings.email-mailboxes.rules.destroy', [$mine->mailbox, $theirs]))
        ->assertNotFound();

    expect($theirs->fresh())->not->toBeNull();
});

it('lets a non-admin with mailbox update rights reorder that mailbox\'s rules', function () {
    $first = mailboxWithRule('mine');
    $second = EmailRoutingRule::create([
        'email_mailbox_id' => $first->email_mailbox_id, 'name' => 'second', 'priority' => 2,
        'match_mode' => 'all', 'message_template' => '{subject}', 'is_active' => true,
    ]);
    $editor = tap(User::factory()->create())->givePermissionTo(['view email mailboxes', 'update email mailboxes']);

    $this->actingAs($editor)
        ->patch(route('settings.email-mailboxes.rules.reorder', $first->mailbox), ['ids' => [$second->id, $first->id]])
        ->assertRedirect();

    expect($second->fresh()->priority)->toBe(0)->and($first->fresh()->priority)->toBe(1);
});
