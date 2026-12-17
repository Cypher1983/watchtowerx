<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lets admins turn ISP email sending on and off in Settings, off to start', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');

    expect(is_feature_enabled('isp_email_sending'))->toBeFalse();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'isp_email_sending'))->assertRedirect();
    expect(is_feature_enabled('isp_email_sending'))->toBeTrue();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'isp_email_sending'));
    expect(is_feature_enabled('isp_email_sending'))->toBeFalse();
});
