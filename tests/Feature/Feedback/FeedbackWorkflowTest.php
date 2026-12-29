<?php

use App\Models\Feedback;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('menyimpan feedback beserta screenshot privat dan memvalidasi error bag feedback', function () {
    Storage::fake('local');
    $user = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);

    // Validasi gagal harus masuk ke error bag 'feedback'
    $this->actingAs($user)
        ->post(route('feedbacks.store'), [
            'rating'   => 6,
            'category' => 'tidak_valid',
            'message'  => 'abc',
        ])
        ->assertSessionHasErrors(['rating', 'category', 'message'], errorBag: 'feedback');

    // Submit valid dengan lampiran gambar
    $this->actingAs($user)
        ->post(route('feedbacks.store'), [
            'rating'     => 4,
            'category'   => 'bug',
            'subject'    => 'Kendala Filter Kalender',
            'message'    => 'Dropdown bulan tidak langsung memuat jadwal terbaru.',
            'page_url' => url('/calendar'),
            'screenshot' => UploadedFile::fake()->image('bug.png', 640, 480),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $feedback = Feedback::firstOrFail();

    expect($feedback->user_id)->toBe($user->id)
        ->and($feedback->status)->toBe('new')
        ->and($feedback->rating)->toBe(4)
        ->and($feedback->screenshot_path)->not->toBeNull();

    expect(Storage::disk('local')->exists($feedback->screenshot_path))->toBeTrue();
});

it('mengizinkan pemilik mengedit feedback baru yang belum dibalas dan mengelola lampiran', function () {
    Storage::fake('local');
    $owner = User::factory()->create(['role' => 'driver', 'is_active' => true]);
    $oldPath = Storage::disk('local')->putFile('feedback-screenshots', UploadedFile::fake()->image('lama.png'));

    $feedback = Feedback::create([
        'user_id'         => $owner->id,
        'category'        => 'suggestion',
        'rating'          => 3,
        'subject'         => 'Awal',
        'message'         => 'Pesan feedback awal yang cukup panjang.',
        'screenshot_path' => $oldPath,
        'status'          => 'new',
    ]);

    // Error validasi update masuk ke error bag 'feedbackEdit'
    $this->actingAs($owner)
        ->put(route('feedbacks.update', $feedback), [
            'rating'   => 0,
            'category' => 'suggestion',
            'message'  => 'ok',
        ])
        ->assertSessionHasErrors(['rating', 'message'], errorBag: 'feedbackEdit');

    // Ganti screenshot lama dengan baru
    $this->actingAs($owner)
        ->put(route('feedbacks.update', $feedback), [
            'rating'     => 5,
            'category'   => 'praise',
            'subject'    => 'Diperbarui',
            'message'    => 'Pesan feedback setelah diperbarui oleh pengirim.',
            'screenshot' => UploadedFile::fake()->image('baru.jpg'),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $feedback->refresh();
    expect(Storage::disk('local')->exists($oldPath))->toBeFalse();
    expect(Storage::disk('local')->exists($feedback->screenshot_path))->toBeTrue();
    expect($feedback->rating)->toBe(5)->and($feedback->category)->toBe('praise');

    // Hapus screenshot tanpa mengunggah pengganti
    $replacedPath = $feedback->screenshot_path;
    $this->actingAs($owner)
        ->put(route('feedbacks.update', $feedback), [
            'rating'            => 5,
            'category'          => 'praise',
            'subject'           => 'Tanpa Lampiran',
            'message'           => 'Pesan feedback setelah lampiran dihapus.',
            'remove_screenshot' => 1,
        ])
        ->assertRedirect();

    $feedback->refresh();
    expect(Storage::disk('local')->exists($replacedPath))->toBeFalse();
    expect($feedback->screenshot_path)->toBeNull();
});

it('menolak edit feedback oleh bukan pemilik atau yang sudah ditinjau maupun dibalas', function () {
    $owner = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
    $other = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);

    $fresh = Feedback::create([
        'user_id'  => $owner->id,
        'category' => 'bug',
        'rating'   => 2,
        'message'  => 'Belum dibalas namun dicoba diedit orang lain.',
        'status'   => 'new',
    ]);

    $inReview = Feedback::create([
        'user_id'  => $owner->id,
        'category' => 'bug',
        'rating'   => 2,
        'message'  => 'Sudah masuk proses tinjauan.',
        'status'   => 'in_review',
    ]);

    $replied = Feedback::create([
        'user_id'     => $owner->id,
        'category'    => 'bug',
        'rating'      => 2,
        'message'     => 'Status masih new namun sudah dibalas admin.',
        'status'      => 'new',
        'admin_reply' => 'Sedang dicek tim.',
        'replied_at'  => now(),
    ]);

    $payload = ['rating' => 5, 'category' => 'praise', 'message' => 'Percobaan ubah feedback.'];

    $this->actingAs($other)->put(route('feedbacks.update', $fresh), $payload)->assertForbidden();
    $this->actingAs($owner)->put(route('feedbacks.update', $inReview), $payload)->assertForbidden();
    $this->actingAs($owner)->put(route('feedbacks.update', $replied), $payload)->assertForbidden();
});

it('membatasi akses file screenshot privat hanya bagi pengirim dan admin_app', function () {
    Storage::fake('local');
    $owner = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
    $other = User::factory()->create(['role' => 'admin_lap', 'is_active' => true]);
    $admin = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);

    $path = Storage::disk('local')->putFile('feedback-screenshots', UploadedFile::fake()->image('bukti.png'));

    $feedback = Feedback::create([
        'user_id'         => $owner->id,
        'category'        => 'ui_ux',
        'rating'          => 3,
        'message'         => 'Lampiran tampilan mobile kurang rapi.',
        'screenshot_path' => $path,
        'status'          => 'new',
    ]);

    $this->actingAs($owner)->get(route('feedbacks.screenshot', $feedback))->assertOk();
    $this->actingAs($admin)->get(route('feedbacks.screenshot', $feedback))->assertOk();
    $this->actingAs($other)->get(route('feedbacks.screenshot', $feedback))->assertForbidden();

    // Return 404 jika file hilang di disk
    Storage::disk('local')->delete($path);
    $this->actingAs($admin)->get(route('feedbacks.screenshot', $feedback))->assertNotFound();
});

it('membatasi balasan hanya untuk admin_app dan menandai balasan sudah dibaca saat pengirim membuka indeks', function () {
    $owner    = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
    $adminLap = User::factory()->create(['role' => 'admin_lap', 'is_active' => true]);
    $adminApp = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);

    $feedback = Feedback::create([
        'user_id'  => $owner->id,
        'category' => 'bug',
        'rating'   => 3,
        'message'  => 'Mohon dicek error saat simpan draft.',
        'status'   => 'new',
    ]);

    $this->actingAs($adminLap)
        ->patch(route('feedbacks.reply', $feedback), [
            'status'      => 'resolved',
            'admin_reply' => 'Seharusnya ditolak.',
        ])
        ->assertForbidden();

    $this->actingAs($adminApp)
        ->patch(route('feedbacks.reply', $feedback), [
            'status'      => 'resolved',
            'admin_reply' => 'Perbaikan sudah dirilis pada pembaruan hari ini.',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $feedback->refresh();
    expect($feedback->status)->toBe('resolved')
        ->and($feedback->replied_by)->toBe($adminApp->id)
        ->and($feedback->replied_at)->not->toBeNull()
        ->and($feedback->user_seen_reply_at)->toBeNull();

    // Pengirim membuka halaman indeks -> user_seen_reply_at terisi otomatis
    $this->actingAs($owner)
        ->get(route('feedbacks.index'))
        ->assertOk();

    expect($feedback->fresh()->user_seen_reply_at)->not->toBeNull();

    // Admin App melihat indeks beserta statistik ringkasan
    $this->actingAs($adminApp)
        ->get(route('feedbacks.index', ['status' => 'resolved']))
        ->assertOk()
        ->assertViewHas('stats', fn ($stats) => $stats['resolved'] === 1 && $stats['total'] === 1);
});

it('mengatur penghapusan feedback dan membersihkan file screenshot dari storage', function () {
    Storage::fake('local');
    $owner    = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
    $other    = User::factory()->create(['role' => 'pegawai', 'is_active' => true]);
    $adminApp = User::factory()->create(['role' => 'admin_app', 'is_active' => true]);

    $path = Storage::disk('local')->putFile('feedback-screenshots', UploadedFile::fake()->image('hapus.png'));

    $ownNew = Feedback::create([
        'user_id'         => $owner->id,
        'category'        => 'bug',
        'rating'          => 3,
        'message'         => 'Akan dihapus sendiri oleh pemilik.',
        'screenshot_path' => $path,
        'status'          => 'new',
    ]);

    $ownProcessed = Feedback::create([
        'user_id'  => $owner->id,
        'category' => 'bug',
        'rating'   => 3,
        'message'  => 'Sudah diproses sehingga tidak boleh dihapus pemilik.',
        'status'   => 'in_review',
    ]);

    $this->actingAs($other)->delete(route('feedbacks.destroy', $ownNew))->assertForbidden();
    $this->actingAs($owner)->delete(route('feedbacks.destroy', $ownProcessed))->assertForbidden();

    $this->actingAs($owner)->delete(route('feedbacks.destroy', $ownNew))->assertRedirect();
    expect(Feedback::find($ownNew->id))->toBeNull();
    expect(Storage::disk('local')->exists($path))->toBeFalse();

    $this->actingAs($adminApp)->delete(route('feedbacks.destroy', $ownProcessed))->assertRedirect();
    expect(Feedback::find($ownProcessed->id))->toBeNull();
});
