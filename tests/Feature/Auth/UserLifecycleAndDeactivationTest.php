<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('menolak proses login bagi akun berstatus nonaktif', function () {
    $user = User::factory()->create([
        'password'  => Hash::make('Password123!'),
        'is_active' => false,
    ]);

    $this->post('/login', [
        'login'    => $user->email,
        'password' => 'Password123!',
    ])
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('mengakhiri sesi aktif otomatis saat akun dinonaktifkan oleh admin', function () {
    $user = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    // Admin menonaktifkan akun saat sesi pengguna masih berjalan
    $user->update(['is_active' => false]);

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('mencegah admin_app mengubah role atau menonaktifkan akunnya sendiri', function () {
    $admin = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);

    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $admin), [
            'name'  => $admin->name,
            'email' => $admin->email,
            'role'  => 'pegawai',
        ])
        ->assertSessionHasErrors('role');

    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $admin), [
            'name'      => $admin->name,
            'email'     => $admin->email,
            'role'      => 'admin_app',
            'is_active' => 0,
        ])
        ->assertSessionHasErrors('is_active');

    $admin->refresh();
    expect($admin->role)->toBe('admin_app')->and($admin->is_active)->toBeTrue();
});

it('mengunggah, mengganti, dan menghapus foto profil pengguna di private storage', function () {
    Storage::fake('local');
    $admin  = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);
    $target = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);

    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $target), [
            'name'          => $target->name,
            'email'         => $target->email,
            'role'          => 'pegawai',
            'is_active'     => 1,
            'profile_photo' => UploadedFile::fake()->image('avatar-1.png', 300, 300),
        ])
        ->assertRedirect(route('admin_app.users.index'));

    $target->refresh();
    $firstPhoto = $target->profile_photo;
    expect($firstPhoto)->not->toBeNull();
    expect(Storage::disk('local')->exists($firstPhoto))->toBeTrue();

    // Endpoint privat users.photo dapat diakses pengguna terautentikasi
    $this->actingAs($admin)->get(route('users.photo', $target))->assertOk();

    // Ganti dengan foto baru
    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $target), [
            'name'          => $target->name,
            'email'         => $target->email,
            'role'          => 'pegawai',
            'is_active'     => 1,
            'profile_photo' => UploadedFile::fake()->image('avatar-2.jpg', 300, 300),
        ])
        ->assertRedirect(route('admin_app.users.index'));

    $target->refresh();
    $secondPhoto = $target->profile_photo;
    expect(Storage::disk('local')->exists($firstPhoto))->toBeFalse();
    expect(Storage::disk('local')->exists($secondPhoto))->toBeTrue();

    // Hapus foto profil
    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $target), [
            'name'         => $target->name,
            'email'        => $target->email,
            'role'         => 'pegawai',
            'is_active'    => 1,
            'remove_photo' => 1,
        ])
        ->assertRedirect(route('admin_app.users.index'));

    expect($target->fresh()->profile_photo)->toBeNull();
    expect(Storage::disk('local')->exists($secondPhoto))->toBeFalse();
});

it('mengirim notifikasi WhatsApp hanya pada perubahan atribut penting milik user lain', function () {
    Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

    $admin  = User::factory()->create(['role' => 'admin_app', 'phone' => '081200000001', 'is_active' => true]);
    $target = User::factory()->create(['role' => 'pegawai', 'phone' => '081211112222', 'is_active' => true]);

    // 1. Perubahan nama saja -> tidak memicu WA
    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $target), [
            'name'      => 'Nama Baru Saja',
            'email'     => $target->email,
            'role'      => $target->role,
            'phone'     => $target->phone,
            'is_active' => 1,
        ])
        ->assertRedirect(route('admin_app.users.index'));

    Http::assertNothingSent();

    $target->refresh();

    // 2. Edit nomor WA & data penting pada akun sendiri -> tidak memicu WA
    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $admin), [
            'name'      => $admin->name,
            'email'     => $admin->email,
            'role'      => 'admin_app',
            'phone'     => '081200009999',
            'is_active' => 1,
        ])
        ->assertRedirect(route('admin_app.users.index'));

    Http::assertNothingSent();

    // 3. Reset password user lain -> memicu 1 request WA
    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $target), [
            'name'      => $target->name,
            'email'     => $target->email,
            'role'      => 'pegawai',
            'phone'     => $target->phone,
            'password'  => 'BaruPass123!',
            'is_active' => 1,
        ])
        ->assertRedirect(route('admin_app.users.index'));

    expect(Hash::check('BaruPass123!', $target->fresh()->password))->toBeTrue();
    Http::assertSentCount(1);

    // 4. Mengganti nomor WA lama -> memicu 2 request WA (nomor baru + peringatan nomor lama)
    Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);
    $this->actingAs($admin)
        ->put(route('admin_app.users.update', $target), [
            'name'      => $target->name,
            'email'     => $target->email,
            'role'      => 'pegawai',
            'phone'     => '081233334444',
            'is_active' => 1,
        ])
        ->assertRedirect(route('admin_app.users.index'));

    Http::assertSentCount(2);
});
