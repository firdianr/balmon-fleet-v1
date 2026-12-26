<?php

use App\Models\AppSetting;
use App\Models\Booking;
use App\Models\User;
use App\Services\Statistics\EmployeeStatisticsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

beforeEach(function () {
    Cache::flush();
});

it('mengizinkan hanya admin_app mengakses halaman statistik secara default', function () {
    $user = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);

    $this->actingAs($user)
        ->get(route('statistics.index'))
        ->assertOk();
});

it('menolak role selain admin_app secara default pada halaman statistik', function (string $role) {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);

    $this->actingAs($user)
        ->get(route('statistics.index'))
        ->assertForbidden();
})->with(['admin_lap', 'approver', 'pegawai', 'driver']);

it('memperbarui izin statistik per role dan per user tanpa mengunci admin_app', function () {
    $adminApp       = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);
    $adminLap       = User::factory()->create(['role' => 'admin_lap', 'is_active' => true]);
    $pegawai        = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
    $allowedDriver  = User::factory()->create(['role' => 'driver', 'is_active' => true]);
    $blockedDriver  = User::factory()->create(['role' => 'driver', 'is_active' => true]);

    // Sengaja tidak mengirim 'admin_app' untuk memastikan anti lock-out bekerja
    $this->actingAs($adminApp)
        ->post(route('admin_app.statistics_permissions.update'), [
            'allowed_roles'    => ['pegawai'],
            'allowed_user_ids' => [$allowedDriver->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(AppSetting::getValue('statistics_allowed_roles'))
        ->toContain('admin_app')
        ->toContain('pegawai')
        ->not->toContain('admin_lap');

    $this->actingAs($adminApp)->get(route('statistics.index'))->assertOk();
    $this->actingAs($pegawai)->get(route('statistics.index'))->assertOk();
    $this->actingAs($allowedDriver)->get(route('statistics.index'))->assertOk();
    $this->actingAs($blockedDriver)->get(route('statistics.index'))->assertForbidden();
    $this->actingAs($adminLap)->get(route('statistics.index'))->assertForbidden();
});

it('menghitung statistik per tim termasuk anggota tim tanpa hitung ganda pemohon', function () {
    $teamA = 'Tata Usaha dan Rumah Tangga';
    $teamB = 'Tim Kualitas Layanan Infrastruktur Digital';

    $userA = User::factory()->create(['role' => 'pegawai', 'department' => $teamA, 'is_active' => true]);
    $userB = User::factory()->create(['role' => 'pegawai', 'department' => $teamB, 'is_active' => true]);
    $userUnassigned = User::factory()->create(['role' => 'pegawai', 'department' => null, 'is_active' => true]);
    $admin = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);

    // userA ikut tercantum di participants -> tidak boleh dihitung 2x untuk Tim A
    Booking::create([
        'letter_type'   => 'surat_tugas',
        'letter_number' => 'ST/001/STAT/2026',
        'letter_slug'   => 'st-001-stat-' . Str::lower(Str::random(6)),
        'letter_file'   => 'letters/dummy-1.pdf',
        'user_id'       => $userA->id,
        'vehicle_type'  => 'operational',
        'start_date'    => now()->subDays(2),
        'end_date'      => now()->subDay(),
        'destination'   => 'Semarang',
        'purpose'       => 'Rapat koordinasi',
        'participants'  => [$userA->id, $userB->id],
        'status'        => 'completed',
    ]);

    Booking::create([
        'letter_type'   => 'nota_dinas',
        'letter_number' => 'ND/002/STAT/2026',
        'letter_slug'   => 'nd-002-stat-' . Str::lower(Str::random(6)),
        'letter_file'   => 'letters/dummy-2.pdf',
        'user_id'       => $userUnassigned->id,
        'vehicle_type'  => 'operational',
        'start_date'    => now()->subDays(2),
        'end_date'      => now()->subDay(),
        'destination'   => 'Solo',
        'purpose'       => 'Survei',
        'participants'  => [],
        'status'        => 'pending',
    ]);

    $stats = app(EmployeeStatisticsService::class)->getStats(
        now()->subMonth()->startOfDay(),
        now()->endOfDay()
    );

    $teams = collect($stats['teams'])->keyBy('department');

    expect($teams[$teamA]['as_requester'])->toBe(1)
        ->and($teams[$teamA]['as_participant'])->toBe(0)
        ->and($teams[$teamA]['total_activity'])->toBe(1)
        ->and($teams[$teamA]['completed'])->toBe(1)
        ->and($teams[$teamB]['as_requester'])->toBe(0)
        ->and($teams[$teamB]['as_participant'])->toBe(1)
        ->and($teams[$teamB]['total_activity'])->toBe(1)
        ->and($teams[$teamB]['completed'])->toBe(1)
        ->and($teams[EmployeeStatisticsService::UNASSIGNED_TEAM]['as_requester'])->toBe(1);

    // Filter departemen Tim B tetap menemukan booking di mana userB hanya anggota tim
    $this->actingAs($admin)
        ->get(route('statistics.index', [
            'department' => $teamB,
            'start_date' => now()->subMonth()->format('Y-m-d'),
            'end_date'   => now()->format('Y-m-d'),
        ]))
        ->assertOk()
        ->assertViewHas('department', $teamB)
        ->assertViewHas('employeeStats', function ($employeeStats) use ($teamB) {
            return $employeeStats['kpi']['total_requests'] === 1
                && count($employeeStats['teams']) === 1
                && $employeeStats['teams'][0]['department'] === $teamB;
        });
});

it('mengunduh laporan statistik PDF dan Excel dengan content type sesuai', function () {
    $admin = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);
    $params = [
        'start_date' => now()->startOfMonth()->format('Y-m-d'),
        'end_date'   => now()->format('Y-m-d'),
    ];

    $pdfResponse = $this->actingAs($admin)->get(route('statistics.export.pdf', $params));
    $pdfResponse->assertOk()->assertDownload();
    expect($pdfResponse->headers->get('content-type'))->toContain('application/pdf');

    $excelResponse = $this->actingAs($admin)->get(route('statistics.export.excel', $params));
    $excelResponse->assertOk()->assertDownload();
    expect($excelResponse->headers->get('content-type'))->toContain('application/vnd.ms-excel');
    expect($excelResponse->streamedContent())->toContain('LAPORAN STATISTIK');
});
