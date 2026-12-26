<?php

use App\Models\DraftBooking;
use App\Models\User;

it('mengarahkan tamu ke login pada rute privat baru', function () {
    $targetUser = User::factory()->create(['is_active' => true]);

    $this->get(route('statistics.index'))->assertRedirect(route('login'));
    $this->get(route('feedbacks.index'))->assertRedirect(route('login'));
    $this->get(route('api.search.draft_bookings'))->assertUnauthorized();
    $this->get(route('users.photo', $targetUser))->assertRedirect(route('login'));
});

it('menolak akses pengaturan izin statistik bagi selain admin_app', function (string $role) {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);

    $this->actingAs($user)
        ->post(route('admin_app.statistics_permissions.update'), [
            'allowed_roles' => ['pegawai'],
        ])
        ->assertForbidden();
})->with(['pegawai', 'driver', 'admin_lap', 'approver']);

it('membatasi pengelolaan master-checklists hanya untuk admin_lap dan admin_app', function (string $role) {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);

    $this->actingAs($user)
        ->get(route('master-checklists.index'))
        ->assertForbidden();
})->with(['pegawai', 'driver', 'approver']);

it('mengizinkan admin_lap dan admin_app membuka master-checklists', function (string $role) {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);

    $this->actingAs($user)
        ->get(route('master-checklists.index'))
        ->assertOk();
})->with(['admin_lap', 'admin_app']);

it('menolak review draft booking bagi pegawai, driver, dan approver', function (string $role) {
    $requester = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
    $actor     = User::factory()->create(['role' => $role, 'is_active' => true]);

    $draft = DraftBooking::create([
        'user_id'      => $requester->id,
        'vehicle_type' => 'operational',
        'drivetrain'   => '2wd',
        'start_date'   => now()->addDays(2),
        'end_date'     => now()->addDays(3),
        'status'       => 'draft',
    ]);

    $this->actingAs($actor)
        ->post(route('draft-bookings.review', $draft), ['action' => 'reject'])
        ->assertForbidden();
})->with(['pegawai', 'driver', 'approver']);