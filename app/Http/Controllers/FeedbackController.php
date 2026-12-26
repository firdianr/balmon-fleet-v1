<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FeedbackController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isAdminApp()) {
            $query = Feedback::with(['user', 'replier'])->latest();

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }
            if ($request->filled('category')) {
                $query->where('category', $request->input('category'));
            }
            if ($request->filled('rating')) {
                $query->where('rating', (int) $request->input('rating'));
            }
            if ($request->filled('q')) {
                $search = trim($request->input('q'));
                $query->where(function ($q) use ($search) {
                    $q->where('subject', 'like', "%{$search}%")
                      ->orWhere('message', 'like', "%{$search}%")
                      ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            }

            $feedbacks = $query->paginate(12)->withQueryString();

            $stats = [
                'total'     => Feedback::count(),
                'new'       => Feedback::where('status', 'new')->count(),
                'in_review' => Feedback::where('status', 'in_review')->count(),
                'resolved'  => Feedback::where('status', 'resolved')->count(),
                'avg_rating'=> round((float) Feedback::avg('rating'), 1),
            ];

            return view('feedbacks.index', compact('feedbacks', 'stats'));
        }

        // Tandai balasan admin yang belum dibaca sebagai sudah dilihat saat user membuka halaman ini
        Feedback::where('user_id', $user->id)
            ->whereNotNull('admin_reply')
            ->whereNull('user_seen_reply_at')
            ->update(['user_seen_reply_at' => now()]);

        $feedbacks = Feedback::with('replier')
            ->where('user_id', $user->id)
            ->latest()
            ->paginate(10);

        return view('feedbacks.index', compact('feedbacks'));
    }

    public function store(Request $request)
    {
        $validated = $request->validateWithBag('feedback', [
            'rating'     => ['required', 'integer', 'min:1', 'max:5'],
            'category'   => ['required', 'in:bug,suggestion,ui_ux,praise'],
            'subject'    => ['nullable', 'string', 'max:150'],
            'message'    => ['required', 'string', 'min:5', 'max:3000'],
            'page_url'   => ['nullable', 'string', 'max:500'],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'rating.required'   => 'Silakan pilih rating bintang terlebih dahulu.',
            'message.required'  => 'Uraian masukan atau saran wajib diisi.',
            'message.min'       => 'Uraian masukan minimal 5 karakter.',
            'screenshot.image'  => 'Lampiran harus berupa gambar (JPG, PNG, atau WEBP).',
            'screenshot.max'    => 'Ukuran gambar maksimal 3 MB.',
        ]);

        $screenshotPath = null;
        if ($request->hasFile('screenshot')) {
            $screenshotPath = Storage::disk('local')->putFile('feedback-screenshots', $request->file('screenshot'));
        }

        Feedback::create([
            'user_id'         => $request->user()->id,
            'category'        => $validated['category'],
            'rating'          => (int) $validated['rating'],
            'subject'         => $validated['subject'] ?? null,
            'message'         => $validated['message'],
            'page_url'        => $validated['page_url'] ?? url()->previous(),
            'device_info'     => $this->parseDeviceInfo((string) $request->userAgent()),
            'screenshot_path' => $screenshotPath,
            'status'          => 'new',
        ]);

        return back()->with('success', 'Terima kasih! Masukan dan penilaian Anda telah terkirim ke Admin Aplikasi.');
    }

    public function update(Request $request, Feedback $feedback)
    {
        $user = $request->user();

        // Hanya pemilik feedback yang boleh mengedit, dan hanya selama status masih 'new' & belum dibalas
        abort_unless(
            (int) $feedback->user_id === (int) $user->id
            && $feedback->status === 'new'
            && is_null($feedback->replied_at),
            403,
            'Feedback yang sudah ditinjau atau ditanggapi tidak dapat diubah.'
        );

        $validated = $request->validateWithBag('feedbackEdit', [
            'rating'            => ['required', 'integer', 'min:1', 'max:5'],
            'category'          => ['required', 'in:bug,suggestion,ui_ux,praise'],
            'subject'           => ['nullable', 'string', 'max:150'],
            'message'           => ['required', 'string', 'min:5', 'max:3000'],
            'screenshot'        => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'remove_screenshot' => ['nullable', 'boolean'],
        ], [
            'rating.required'  => 'Silakan pilih rating bintang terlebih dahulu.',
            'message.required' => 'Uraian masukan atau saran wajib diisi.',
            'message.min'      => 'Uraian masukan minimal 5 karakter.',
            'screenshot.image' => 'Lampiran harus berupa gambar (JPG, PNG, atau WEBP).',
            'screenshot.max'   => 'Ukuran gambar maksimal 3 MB.',
        ]);

        $screenshotPath = $feedback->screenshot_path;

        if ($request->hasFile('screenshot')) {
            if ($screenshotPath && Storage::disk('local')->exists($screenshotPath)) {
                Storage::disk('local')->delete($screenshotPath);
            }
            $screenshotPath = Storage::disk('local')->putFile('feedback-screenshots', $request->file('screenshot'));
        } elseif ($request->boolean('remove_screenshot')) {
            if ($screenshotPath && Storage::disk('local')->exists($screenshotPath)) {
                Storage::disk('local')->delete($screenshotPath);
            }
            $screenshotPath = null;
        }

        $feedback->update([
            'category'        => $validated['category'],
            'rating'          => (int) $validated['rating'],
            'subject'         => $validated['subject'] ?? null,
            'message'         => $validated['message'],
            'screenshot_path' => $screenshotPath,
        ]);

        return back()->with('success', 'Perubahan feedback berhasil disimpan.');
    }

    public function reply(Request $request, Feedback $feedback)
    {
        abort_unless($request->user()->isAdminApp(), 403);

        $validated = $request->validate([
            'status'      => ['required', 'in:new,in_review,resolved,closed'],
            'admin_reply' => ['nullable', 'string', 'max:3000'],
        ]);

        $replyText = trim((string) ($validated['admin_reply'] ?? ''));
        $hasNewOrChangedReply = $replyText !== '' && $replyText !== (string) $feedback->admin_reply;

        $updateData = [
            'status' => $validated['status'],
        ];

        if ($replyText !== '') {
            $updateData['admin_reply'] = $replyText;
            if ($hasNewOrChangedReply) {
                $updateData['replied_by']         = $request->user()->id;
                $updateData['replied_at']         = now();
                $updateData['user_seen_reply_at'] = null; // Memicu badge notifikasi baru untuk pengirim
            }
        } else {
            $updateData['admin_reply']        = null;
            $updateData['replied_by']         = null;
            $updateData['replied_at']         = null;
            $updateData['user_seen_reply_at'] = null;
        }

        $feedback->update($updateData);

        return back()->with('success', 'Status dan tanggapan feedback berhasil diperbarui.');
    }

    public function screenshot(Request $request, Feedback $feedback)
    {
        $user = $request->user();
        abort_unless($user->isAdminApp() || (int) $feedback->user_id === (int) $user->id, 403);
        abort_unless($feedback->screenshot_path && Storage::disk('local')->exists($feedback->screenshot_path), 404);

        return response()->file(Storage::disk('local')->path($feedback->screenshot_path));
    }

    public function destroy(Request $request, Feedback $feedback)
    {
        $user = $request->user();
        if ($user->role !== 'admin_app') {
            abort_unless(
                (int) $feedback->user_id === (int) $user->id
                && $feedback->status === 'new'
                && is_null($feedback->replied_at),
                403,
                'Feedback yang sudah ditinjau atau ditanggapi tidak dapat dihapus.'
            );
        }

        if ($feedback->screenshot_path && Storage::disk('local')->exists($feedback->screenshot_path)) {
            Storage::disk('local')->delete($feedback->screenshot_path);
        }

        $feedback->delete();

        return back()->with('success', 'Feedback berhasil dihapus.');
    }

    private function parseDeviceInfo(string $ua): string
    {
        if ($ua === '') {
            return 'Perangkat Tidak Diketahui';
        }

        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS')  => 'macOS',
            str_contains($ua, 'Linux')   => 'Linux',
            default                      => 'OS Lainnya',
        };

        $browser = match (true) {
            str_contains($ua, 'Edg/')     => 'Edge',
            str_contains($ua, 'Chrome/')  => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome/') => 'Safari',
            default                       => 'Browser',
        };

        return "{$os} • {$browser}";
    }
}