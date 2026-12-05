<?php

declare(strict_types=1);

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
