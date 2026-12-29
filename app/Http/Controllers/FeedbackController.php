<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReplyFeedbackRequest;
use App\Http\Requests\StoreFeedbackRequest;
use App\Http\Requests\UpdateFeedbackRequest;
use App\Models\Feedback;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FeedbackController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isAdminApp()) {
            $query = Feedback::with(['user', 'replier'])->latest();

            if ($request->filled('status') && is_string($request->input('status'))) {
                $query->where('status', $request->input('status'));
            }
            if ($request->filled('category') && is_string($request->input('category'))) {
                $query->where('category', $request->input('category'));
            }
            if ($request->filled('rating') && is_numeric($request->input('rating'))) {
                $query->where('rating', (int) $request->input('rating'));
            }
            if ($request->filled('q') && is_string($request->input('q'))) {
                $search = trim($request->input('q'));
                if ($search !== '') {
                    $query->where(function ($q) use ($search) {
                        $q->where('subject', 'like', "%{$search}%")
                            ->orWhere('message', 'like', "%{$search}%")
                            ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                    });
                }
            }

            $feedbacks = $query->paginate(12)->withQueryString();

            $stats = [
                'total'      => Feedback::count(),
                'new'        => Feedback::where('status', 'new')->count(),
                'in_review'  => Feedback::where('status', 'in_review')->count(),
                'resolved'   => Feedback::where('status', 'resolved')->count(),
                'avg_rating' => round((float) Feedback::avg('rating'), 1),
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

    public function store(StoreFeedbackRequest $request)
    {
        $validated = $request->validated();

        $screenshotPath = null;
        if ($request->hasFile('screenshot')) {
            $screenshotPath = Storage::disk('local')->putFile('feedback-screenshots', $request->file('screenshot'));
        }

        $fallbackUrl = url()->previous();
        $pageUrl = isset($validated['page_url']) && trim($validated['page_url']) !== ''
            ? trim($validated['page_url'])
            : (in_array(strtolower((string) parse_url($fallbackUrl, PHP_URL_SCHEME)), ['http', 'https'], true) ? $fallbackUrl : null);

        try {
            Feedback::create([
                'user_id'         => $request->user()->id,
                'category'        => $validated['category'],
                'rating'          => (int) $validated['rating'],
                'subject'         => $validated['subject'] ?? null,
                'message'         => $validated['message'],
                'page_url'        => $pageUrl,
                'device_info'     => $this->parseDeviceInfo((string) $request->userAgent()),
                'screenshot_path' => $screenshotPath,
                'status'          => 'new',
            ]);
        } catch (Throwable $e) {
            if ($screenshotPath && Storage::disk('local')->exists($screenshotPath)) {
                Storage::disk('local')->delete($screenshotPath);
            }
            throw $e;
        }

        return back()->with('success', 'Terima kasih! Masukan dan penilaian Anda telah terkirim ke Admin Aplikasi.');
    }

    public function update(UpdateFeedbackRequest $request, Feedback $feedback)
    {
        $validated = $request->validated();

        $oldScreenshot       = $feedback->screenshot_path;
        $newScreenshot       = null;
        $screenshotPath      = $oldScreenshot;
        $shouldDeleteOldFile = false;

        if ($request->hasFile('screenshot')) {
            $newScreenshot       = Storage::disk('local')->putFile('feedback-screenshots', $request->file('screenshot'));
            $screenshotPath      = $newScreenshot;
            $shouldDeleteOldFile = (bool) $oldScreenshot;
        } elseif ($request->boolean('remove_screenshot') && $oldScreenshot) {
            $screenshotPath      = null;
            $shouldDeleteOldFile = true;
        }

        try {
            $feedback->update([
                'category'        => $validated['category'],
                'rating'          => (int) $validated['rating'],
                'subject'         => $validated['subject'] ?? null,
                'message'         => $validated['message'],
                'screenshot_path' => $screenshotPath,
            ]);
        } catch (Throwable $e) {
            if ($newScreenshot && Storage::disk('local')->exists($newScreenshot)) {
                Storage::disk('local')->delete($newScreenshot);
            }
            throw $e;
        }

        if ($shouldDeleteOldFile && $oldScreenshot && Storage::disk('local')->exists($oldScreenshot)) {
            Storage::disk('local')->delete($oldScreenshot);
        }

        return back()->with('success', 'Perubahan feedback berhasil disimpan.');
    }

    public function reply(ReplyFeedbackRequest $request, Feedback $feedback)
    {
        $validated = $request->validated();

        $replyText            = trim((string) ($validated['admin_reply'] ?? ''));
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
        $user      = $request->user();
        $canDelete = $user->isAdminApp() || ((int) $feedback->user_id === (int) $user->id && $feedback->status === 'new');
        abort_unless($canDelete, 403);

        $screenshotPath = $feedback->screenshot_path;

        $feedback->delete();

        if ($screenshotPath && Storage::disk('local')->exists($screenshotPath)) {
            Storage::disk('local')->delete($screenshotPath);
        }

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