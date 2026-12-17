<?php

declare(strict_types=1);

use App\Models\AlertContact;
use App\Models\AuditLog;
use App\Models\Isp;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RolePermissionSeeder::class));

it('refuses users without access before looking at the input', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->post(route('isps.store'), [])->assertForbidden();
});

it('validates and creates an ISP with an upper-cased code', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($manager)->post(route('isps.store'), ['name' => 'Fibre Co'])->assertSessionHasErrors('code');
    $this->actingAs($manager)->post(route('isps.store'), ['name' => 'Fibre Co', 'code' => 'fco'])->assertSessionHasNoErrors();

    expect(Isp::where('name', 'Fibre Co')->sole()->code)->toBe('FCO');
});

it('lets an ISP keep its own code but not take another one', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');
    $isp = Isp::factory()->create(['code' => 'AAA']);
    Isp::factory()->create(['code' => 'BBB']);

    $this->actingAs($manager)->put(route('isps.update', $isp), ['name' => $isp->name, 'code' => 'AAA'])->assertSessionHasNoErrors();
    $this->actingAs($manager)->put(route('isps.update', $isp), ['name' => $isp->name, 'code' => 'BBB'])->assertSessionHasErrors('code');
});

it('stores CC addresses sent as a separated string', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($manager)->post(route('isps.store'), [
        'name' => 'Fibre Co',
        'code' => 'FCO',
        'cc_emails' => "accounts@fibre.co, noc@fibre.co;\nboss@fibre.co",
    ])->assertSessionHasNoErrors();

    expect(Isp::where('code', 'FCO')->sole()->cc_emails)
        ->toBe(['accounts@fibre.co', 'noc@fibre.co', 'boss@fibre.co']);
});

it('clears CC addresses when the field is emptied', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');
    $isp = Isp::factory()->create(['code' => 'AAA', 'cc_emails' => ['old@isp.test']]);

    $this->actingAs($manager)->put(route('isps.update', $isp), [
        'name' => $isp->name,
        'code' => 'AAA',
        'cc_emails' => '  ',
    ])->assertSessionHasNoErrors();

    expect($isp->fresh()->cc_emails)->toBeNull();
});

it('rejects invalid and repeated CC addresses', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');
    $base = ['name' => 'Fibre Co', 'code' => 'FCO'];

    $this->actingAs($manager)->post(route('isps.store'), $base + ['cc_emails' => 'ok@fibre.co, not-an-email'])
        ->assertSessionHasErrors('cc_emails.1');
    $this->actingAs($manager)->post(route('isps.store'), $base + ['cc_emails' => 'a@fibre.co, A@fibre.co'])
        ->assertSessionHasErrors('cc_emails.0');

    expect(Isp::where('code', 'FCO')->exists())->toBeFalse();
});

it('saves our contacts to copy on outage emails, audits the change by name, and keeps them when the form leaves them out', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');
    $isp = Isp::factory()->create(['code' => 'FCO']);
    $ops = AlertContact::create(['name' => 'Ops', 'email' => 'ops@example.com', 'is_active' => true]);
    $anna = AlertContact::create(['name' => 'Anna', 'email' => 'anna@example.com', 'is_active' => true]);

    $this->actingAs($manager)->put(route('isps.update', $isp), [
        'name' => $isp->name, 'code' => 'FCO', 'outage_cc_contact_ids' => [$ops->id, $anna->id],
    ])->assertSessionHasNoErrors();
    $this->actingAs($manager)->put(route('isps.update', $isp), ['name' => $isp->name, 'code' => 'FCO'])->assertSessionHasNoErrors();

    expect($isp->outageCcContacts()->pluck('name')->sort()->values()->all())->toBe(['Anna', 'Ops']);

    $audit = AuditLog::where('subject_type', 'Isp')->where('subject_id', $isp->id)->latest('id')
        ->get()->first(fn (AuditLog $log) => isset($log->changes['outage_cc_contacts']));

    expect($audit->changes['outage_cc_contacts'])->toEqual(['old' => [], 'new' => ['Anna', 'Ops']]);
});

it('refuses contacts that do not exist', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');
    $isp = Isp::factory()->create(['code' => 'FCO']);

    $this->actingAs($manager)->put(route('isps.update', $isp), [
        'name' => $isp->name, 'code' => 'FCO', 'outage_cc_contact_ids' => [999999],
    ])->assertSessionHasErrors('outage_cc_contact_ids.0');
});
