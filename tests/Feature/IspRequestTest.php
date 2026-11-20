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
