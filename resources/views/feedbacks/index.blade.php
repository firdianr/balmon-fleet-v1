<x-app-layout title="Feedback & Saran Aplikasi">
    <div class="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6"
         x-data="feedbackPageManager()">

        {{-- HEADER HALAMAN --}}
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-lg font-bold text-gray-900">
                    {{ auth()->user()->isAdminApp() ? 'Pusat Feedback, Kritik & Penilaian Pengguna' : 'Feedback & Saran Aplikasi' }}
                </h1>
                <p class="text-xs text-gray-500 mt-0.5">
                    {{ auth()->user()->isAdminApp()
                        ? 'Pantau masukan pengguna, laporan kendala teknis, dan berikan tanggapan tindak lanjut.'
                        : 'Kirimkan laporan kendala, saran fitur, atau penilaian Anda dan pantau tindak lanjut dari Admin.' }}
                </p>
            </div>

            <button type="button"
                    @click="$dispatch('open-feedback-modal')"
                    class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <span>Tulis Feedback Baru</span>
            </button>
        </div>

        {{-- ============================================================== --}}
        {{-- TAMPILAN ADMIN APP: RINGKASAN KPI & FILTER                     --}}
        {{-- ============================================================== --}}
        @if(auth()->user()->isAdminApp())
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Total Masukan</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $stats['total'] }}</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-amber-200 bg-amber-50/30">
                    <p class="text-[11px] font-bold text-amber-700 uppercase">Baru (Belum Ditinjau)</p>
                    <p class="text-2xl font-extrabold text-amber-600 mt-1">{{ $stats['new'] }}</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Sedang Diproses</p>
                    <p class="text-2xl font-extrabold text-indigo-600 mt-1">{{ $stats['in_review'] }}</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Selesai / Diperbaiki</p>
                    <p class="text-2xl font-extrabold text-emerald-600 mt-1">{{ $stats['resolved'] }}</p>
                </div>
                <div class="col-span-2 lg:col-span-1 bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Rata-rata Rating</p>
                    <p class="text-2xl font-extrabold text-amber-500 mt-1 flex items-center gap-1">
                        <span>{{ number_format($stats['avg_rating'], 1) }}</span>
                        <span class="text-xs font-semibold text-gray-400">/ 5.0</span>
                    </p>
                </div>
            </div>

            {{-- FILTER ADMIN --}}
            <form method="GET" action="{{ route('feedbacks.index') }}" class="bg-white p-4 rounded-2xl border border-gray-200 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <div>
                    <label for="feedback_filter_q" class="sr-only">Cari pengirim atau isi pesan</label>
                    <input type="text" id="feedback_filter_q" name="q" value="{{ request('q') }}" placeholder="Cari pengirim atau isi pesan..."
                           class="w-full rounded-xl border-gray-300 text-xs focus:ring-indigo-500 focus:border-indigo-500">
                </div>
                <div>
                    <label for="feedback_filter_status" class="sr-only">Filter Status</label>
                    <select id="feedback_filter_status" name="status" class="w-full rounded-xl border-gray-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Semua Status</option>
                        <option value="new" @selected(request('status') === 'new')>Baru</option>
                        <option value="in_review" @selected(request('status') === 'in_review')>Sedang Diproses</option>
                        <option value="resolved" @selected(request('status') === 'resolved')>Selesai / Diperbaiki</option>
                        <option value="closed" @selected(request('status') === 'closed')>Ditutup / Catatan</option>
                    </select>
                </div>
                <div>
                    <label for="feedback_filter_category" class="sr-only">Filter Kategori</label>
                    <select id="feedback_filter_category" name="category" class="w-full rounded-xl border-gray-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Semua Kategori</option>
                        <option value="bug" @selected(request('category') === 'bug')>Lapor Bug / Error</option>
                        <option value="suggestion" @selected(request('category') === 'suggestion')>Saran & Ide Fitur</option>
                        <option value="ui_ux" @selected(request('category') === 'ui_ux')>Kemudahan Tampilan</option>
                        <option value="praise" @selected(request('category') === 'praise')>Apresiasi & Penilaian</option>
                    </select>
                </div>
                <div>
                    <label for="feedback_filter_rating" class="sr-only">Filter Rating</label>
                    <select id="feedback_filter_rating" name="rating" class="w-full rounded-xl border-gray-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Semua Rating</option>
                        @for($r = 5; $r >= 1; $r--)
                            <option value="{{ $r }}" @selected((int) request('rating') === $r)>{{ $r }} Bintang</option>
                        @endfor
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="flex-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition">
                        Filter
                    </button>
                    <a href="{{ route('feedbacks.index') }}" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition">
                        Reset
                    </a>
                </div>
            </form>
        @endif

        {{-- ============================================================== --}}
        {{-- DAFTAR FEEDBACK                                                --}}
        {{-- ============================================================== --}}
        <div class="space-y-4">
            @forelse($feedbacks as $fb)
                @php
                    $catMeta    = $fb->category_meta;
                    $statusMeta = $fb->status_meta;
                @endphp
                <div class="bg-white rounded-2xl border {{ $fb->status === 'new' && auth()->user()->isAdminApp() ? 'border-amber-300 ring-1 ring-amber-100' : 'border-gray-200' }} p-5 shadow-2xs space-y-4">

                    {{-- BARIS ATAS: PENGIRIM / BADGE / BINTANG --}}
                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 border-b border-gray-100 pb-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full border {{ $catMeta['badge'] }}">
                                    {{ $catMeta['label'] }}
                                </span>
                                <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full border {{ $statusMeta['badge'] }}">
                                    {{ $statusMeta['label'] }}
                                </span>

                                {{-- RATING STARS --}}
                                <div class="inline-flex items-center gap-0.5 ms-1">
                                    @for($i = 1; $i <= 5; $i++)
                                        <svg class="w-3.5 h-3.5 {{ $i <= $fb->rating ? 'text-amber-400 fill-amber-400' : 'text-gray-200 fill-gray-200' }}" viewBox="0 0 24 24">
                                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                        </svg>
                                    @endfor
                                </div>
                            </div>

                            @if($fb->subject)
                                <h3 class="text-sm font-bold text-gray-900 pt-1">{{ $fb->subject }}</h3>
                            @endif

                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-gray-500">
                                @if(auth()->user()->isAdminApp() && $fb->user)
                                    <span>Oleh: <strong class="text-gray-800">{{ $fb->user->name }}</strong> ({{ strtoupper($fb->user->role) }})</span>
                                    <span>&bull;</span>
                                    @if($fb->user->department)
                                        <span>{{ $fb->user->department }}</span>
                                        <span>&bull;</span>
                                    @endif
                                @endif
                                <span>{{ $fb->created_at->translatedFormat('d M Y, H:i') }} WIB</span>
                                @if($fb->device_info)
                                    <span>&bull;</span>
                                    <span class="font-mono text-[10px] bg-gray-100 px-1.5 py-0.5 rounded text-gray-600">{{ $fb->device_info }}</span>
                                @endif
                            </div>
                        </div>

                        {{-- TOMBOL AKSI (EDIT & HAPUS) --}}
                        <div class="flex items-center gap-1.5 shrink-0">
                            {{-- TOMBOL EDIT (PEMILIK SAAT STATUS MASIH NEW & BELUM DIBALAS) --}}
                            @if((int) $fb->user_id === (int) auth()->id() && $fb->status === 'new' && is_null($fb->replied_at))
                                <button type="button"
                                        @click="openEditModal({
                                            actionUrl: @js(route('feedbacks.update', $fb)),
                                            rating: {{ (int) $fb->rating }},
                                            category: @js($fb->category),
                                            subject: @js($fb->subject ?? ''),
                                            message: @js($fb->message),
                                            hasExistingScreenshot: {{ $fb->screenshot_path ? 'true' : 'false' }},
                                            existingScreenshotUrl: @js($fb->screenshot_path ? route('feedbacks.screenshot', $fb) : '')
                                        })"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 transition">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                    </svg>
                                    <span>Edit</span>
                                </button>
                            @endif

                            {{-- TOMBOL HAPUS (ADMIN ATAU PEMILIK JIKA STATUS MASIH NEW & BELUM DIBALAS) --}}
                            @if(auth()->user()->isAdminApp() || ($fb->status === 'new' && is_null($fb->replied_at) && (int) $fb->user_id === (int) auth()->id()))
                                @php
                                    $deleteLabel  = $fb->subject ?: \Illuminate\Support\Str::limit($fb->message, 65);
                                    $deleteSender = auth()->user()->isAdminApp() ? ($fb->user?->name ?? '') : '';
                                @endphp
                                <button type="button"
                                        @click="openDeleteModal(@js(route('feedbacks.destroy', $fb)), @js($deleteLabel), @js($deleteSender))"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold text-gray-400 hover:text-rose-600 hover:bg-rose-50 transition">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                    <span>Hapus</span>
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- ISI PESAN & KONTEKS HALAMAN --}}
                    <div class="space-y-3">
                        <p class="text-xs text-gray-800 whitespace-pre-line leading-relaxed">{{ $fb->message }}</p>

                        <div class="flex flex-wrap items-center gap-3 text-[11px]">
                            @if($fb->page_url)
                                @php
                                    $displayPath = parse_url($fb->page_url, PHP_URL_PATH) ?: $fb->page_url;
                                @endphp
                                <div class="flex items-center gap-1.5 text-[11px] text-gray-500">
                                    <span class="shrink-0">Halaman:</span>
                                    <a href="{{ $fb->page_url }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="{{ $fb->page_url }}"
                                    class="font-mono text-indigo-600 hover:underline break-all">
                                        {{ $displayPath }}
                                    </a>
                                </div>
                            @endif

                            @if($fb->screenshot_path)
                                <button type="button"
                                        @click="previewImage = '{{ route('feedbacks.screenshot', $fb) }}'"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-indigo-50 text-gray-700 hover:text-indigo-700 font-bold transition">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    <span>Lihat Lampiran Screenshot</span>
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- BALASAN ADMIN (UNTUK USER) ATAU FORM TINDAK LANJUT (UNTUK ADMIN APP) --}}
                    @if(auth()->user()->isAdminApp())
                        <form method="POST" action="{{ route('feedbacks.reply', $fb) }}"
                              class="pt-3 border-t border-gray-100 bg-gray-50/70 -mx-5 -mb-5 p-4 rounded-b-2xl space-y-3">
                            @csrf
                            @method('PATCH')
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                                <div>
                                    <label for="feedback_status_{{ $fb->id }}" class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Status Tindak Lanjut</label>
                                    <select id="feedback_status_{{ $fb->id }}" name="status" class="w-full rounded-xl border-gray-300 text-xs font-bold focus:ring-indigo-500 focus:border-indigo-500">
                                        <option value="new" @selected($fb->status === 'new')>Baru</option>
                                        <option value="in_review" @selected($fb->status === 'in_review')>Sedang Diproses</option>
                                        <option value="resolved" @selected($fb->status === 'resolved')>Selesai / Diperbaiki</option>
                                        <option value="closed" @selected($fb->status === 'closed')>Ditutup / Catatan</option>
                                    </select>
                                </div>
                                <div class="md:col-span-3">
                                    <label for="feedback_reply_{{ $fb->id }}" class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Tanggapan ke Pengirim (Opsional)</label>
                                    <div class="flex flex-col sm:flex-row gap-2">
                                        <input type="text"
                                               id="feedback_reply_{{ $fb->id }}"
                                               name="admin_reply"
                                               value="{{ $fb->admin_reply }}"
                                               placeholder="Tulis balasan atau keterangan perbaikan untuk pengguna..."
                                               class="flex-1 rounded-xl border-gray-300 text-xs focus:ring-indigo-500 focus:border-indigo-500">
                                        <button type="submit"
                                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition shrink-0">
                                            Simpan Tanggapan
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    @elseif($fb->admin_reply)
                        <div class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-100 space-y-1">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="font-bold text-indigo-900">Tanggapan Admin Aplikasi</span>
                                @if($fb->replied_at)
                                    <span class="text-indigo-500">{{ $fb->replied_at->translatedFormat('d M Y, H:i') }}</span>
                                @endif
                            </div>
                            <p class="text-xs text-indigo-950 whitespace-pre-line">{{ $fb->admin_reply }}</p>
                        </div>
                    @endif
                </div>
            @empty
                <div class="bg-white rounded-2xl border border-dashed border-gray-300 p-10 text-center space-y-3">
                    <p class="text-sm font-bold text-gray-700">Belum ada feedback tercatat</p>
                    <p class="text-xs text-gray-500 max-w-md mx-auto">
                        Masukan Anda membantu kami menyempurnakan alur peminjaman dan kenyamanan penggunaan Balmon Fleet.
                    </p>
                    <button type="button" @click="$dispatch('open-feedback-modal')"
                            class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-700 transition">
                        Kirim Feedback Pertama
                    </button>
                </div>
            @endforelse
        </div>

        <div>
            {{ $feedbacks->links() }}
        </div>

        {{-- LIGHTBOX PREVIEW SCREENSHOT --}}
        <div x-show="previewImage" x-cloak aria-label="Tutup pratinjau lampiran screenshot"
             @click="previewImage = null"
             @keydown.escape.window="previewImage = null"
             class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/80 p-4">
            <div class="relative max-w-4xl max-h-[90vh]" @click.stop>
                <button type="button" @click="previewImage = null"
                        class="absolute -top-3 -right-3 w-8 h-8 rounded-full bg-white text-gray-800 font-bold shadow-lg flex items-center justify-center hover:bg-gray-100">
                    &times;
                </button>
                <img :src="previewImage" alt="Screenshot Feedback" class="max-h-[85vh] rounded-xl border border-white/20 shadow-2xl">
            </div>
        </div>

        {{-- MODAL KONFIRMASI HAPUS FEEDBACK --}}
        <div x-show="deleteModal.open"
             x-cloak
             @keydown.escape.window="if (!deleteModal.submitting) deleteModal.open = false"
             class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-xs p-4">

            <div @click.outside="if (!deleteModal.submitting) deleteModal.open = false"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 class="bg-white rounded-2xl border border-gray-100 shadow-2xl max-w-sm w-full overflow-hidden">

                <div class="p-6 text-center space-y-4">
                    <div class="w-12 h-12 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center mx-auto">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                    </div>

                    <div class="space-y-1.5">
                        <h3 class="text-base font-bold text-gray-900">Hapus Feedback Ini?</h3>
                        <p class="text-xs text-gray-500 leading-relaxed">
                            Masukan beserta lampiran tangkapan layar (jika ada) akan dihapus permanen dan tidak dapat dikembalikan.
                        </p>
                    </div>

                    {{-- RINGKASAN ITEM YANG AKAN DIHAPUS --}}
                    <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/80 text-left space-y-0.5">
                        <p x-show="deleteModal.sender" class="text-[10px] font-bold text-gray-400 uppercase" x-text="'Pengirim: ' + deleteModal.sender"></p>
                        <p class="text-xs font-semibold text-gray-800 line-clamp-2" x-text="deleteModal.title"></p>
                    </div>

                    <form :action="deleteModal.actionUrl"
                          method="POST"
                          @submit="deleteModal.submitting = true"
                          class="flex items-center gap-2.5 pt-1">
                        @csrf
                        @method('DELETE')

                        <button type="button"
                                :disabled="deleteModal.submitting"
                                @click="deleteModal.open = false"
                                class="w-1/2 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold disabled:opacity-50 transition">
                            Batal
                        </button>
                        <button type="submit"
                                :disabled="deleteModal.submitting"
                                class="w-1/2 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs disabled:opacity-50 transition">
                            <span x-show="!deleteModal.submitting">Ya, Hapus</span>
                            <span x-show="deleteModal.submitting" x-cloak>Menghapus...</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        {{-- MODAL EDIT FEEDBACK (KHUSUS STATUS BARU) --}}
        <div x-show="editModal.open"
             x-cloak aria-label="Tutup modal edit feedback"
             @keydown.escape.window="if (!editModal.submitting) editModal.open = false"
             class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-xs p-4 overflow-y-auto">

            <div @click.outside="if (!editModal.submitting) editModal.open = false"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 class="bg-white rounded-2xl border border-gray-200 shadow-2xl max-w-lg w-full overflow-hidden my-auto">

                {{-- HEADER MODAL --}}
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-indigo-50/40">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-indigo-600 text-white">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">Edit Masukan & Penilaian</h3>
                            <p class="text-[11px] text-gray-500">Perubahan hanya dapat dilakukan sebelum masukan ditinjau Admin.</p>
                        </div>
                    </div>
                    <button type="button"
                            :disabled="editModal.submitting"
                            @click="editModal.open = false"
                            class="p-1.5 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- FORM EDIT --}}
                <form method="POST"
                      :action="editModal.actionUrl"
                      enctype="multipart/form-data"
                      @submit="editModal.submitting = true"
                      class="p-6 space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_edit_action_url" :value="editModal.actionUrl">
                    <input type="hidden" name="_has_existing_screenshot" :value="editModal.hasExistingScreenshot ? 1 : 0">
                    <input type="hidden" name="_existing_screenshot_url" :value="editModal.existingScreenshotUrl">
                    <input type="hidden" name="rating" :value="editModal.rating">
                    <input type="hidden" name="remove_screenshot" :value="editModal.removeScreenshot ? 1 : 0">

                    {{-- 1. RATING BINTANG --}}
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <p class="text-xs font-bold text-gray-700">Penilaian Pengalaman Penggunaan <span class="text-rose-500">*</span></p>
                            <span class="text-[11px] font-bold text-amber-600" x-text="ratingLabels[editModal.hoverRating || editModal.rating]"></span>
                        </div>
                        <div class="flex items-center gap-1.5 bg-gray-50 p-2.5 rounded-xl border border-gray-200 w-fit">
                            @for($star = 1; $star <= 5; $star++)
                                <button type="button"
                                        @click="editModal.rating = {{ $star }}"
                                        @mouseenter="editModal.hoverRating = {{ $star }}"
                                        @mouseleave="editModal.hoverRating = 0"
                                        class="p-1 transition transform hover:scale-110 focus:outline-none">
                                    <svg class="w-6 h-6 transition-colors"
                                         :class="(editModal.hoverRating || editModal.rating) >= {{ $star }} ? 'text-amber-400 fill-amber-400' : 'text-gray-300 fill-gray-200'"
                                         viewBox="0 0 24 24">
                                        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                    </svg>
                                </button>
                            @endfor
                        </div>
                        @error('rating', 'feedbackEdit')
                            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 2. KATEGORI MASUKAN --}}
                    <div>
                        <p class="block text-xs font-bold text-gray-700 mb-1.5">Kategori <span class="text-rose-500">*</span></p>
                        <div class="grid grid-cols-2 gap-2">
                            @php
                                $editCategories = [
                                    'bug'        => ['title' => 'Lapor Bug / Error', 'desc' => 'Kendala teknis / gagal proses'],
                                    'suggestion' => ['title' => 'Saran & Ide Fitur', 'desc' => 'Usulan fitur atau alur baru'],
                                    'ui_ux'      => ['title' => 'Kemudahan Tampilan', 'desc' => 'Tata letak, teks, atau mobile'],
                                    'praise'     => ['title' => 'Apresiasi Umum', 'desc' => 'Penilaian positif aplikasi'],
                                ];
                            @endphp
                            @foreach($editCategories as $catKey => $catInfo)
                                <label @click="editModal.category = '{{ $catKey }}'"
                                       :class="editModal.category === '{{ $catKey }}' ? 'border-indigo-600 bg-indigo-50/70 ring-1 ring-indigo-600' : 'border-gray-200 hover:bg-gray-50'"
                                       class="p-2.5 rounded-xl border cursor-pointer transition block">
                                    <input type="radio" name="category" value="{{ $catKey }}" x-model="editModal.category" class="sr-only">
                                    <span class="text-xs font-bold text-gray-900 block">{{ $catInfo['title'] }}</span>
                                    <span class="text-[10px] text-gray-500 block mt-0.5">{{ $catInfo['desc'] }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('category', 'feedbackEdit')
                            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 3. JUDUL SINGKAT --}}
                    <div>
                        <label for="edit_subject" class="block text-xs font-bold text-gray-700 mb-1">Judul Singkat <span class="text-gray-400 font-normal">(Opsional)</span></label>
                        <input type="text"
                                id="edit_subject"
                               name="subject"
                               x-model="editModal.subject"
                               placeholder="Contoh: Tombol simpan terpotong saat dibuka dari HP"
                               class="w-full rounded-xl border-gray-300 text-xs focus:ring-indigo-500 focus:border-indigo-500">
                        @error('subject', 'feedbackEdit')
                            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 4. URAIAN PESAN --}}
                    <div>
                        <label for="edit_message" class="block text-xs font-bold text-gray-700 mb-1">Uraian Kritik, Saran, atau Kendala <span class="text-rose-500">*</span></label>
                        <textarea name="message"
                                  id="edit_message"
                                  rows="4"
                                  required
                                  x-model="editModal.message"
                                  placeholder="Jelaskan detail pengalaman, kendala yang dialami, atau saran perbaikan..."
                                  class="w-full rounded-xl border-gray-300 text-xs focus:ring-indigo-500 focus:border-indigo-500"></textarea>
                        @error('message', 'feedbackEdit')
                            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 5. LAMPIRAN SCREENSHOT (KELOLA LAMPIRAN LAMA / GANTI BARU) --}}
                    <div class="space-y-2">
                        <p class="block text-xs font-bold text-gray-700">Lampiran Screenshot <span class="text-gray-400 font-normal">(Opsional, JPG/PNG/WEBP maks. 3MB)</span></p>

                        <template x-if="editModal.hasExistingScreenshot && !editModal.removeScreenshot && !editModal.fileName">
                            <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-indigo-50/60 border border-indigo-200/80 text-xs">
                                <button type="button"
                                        @click="previewImage = editModal.existingScreenshotUrl"
                                        class="font-bold text-indigo-700 hover:underline truncate">
                                    Lampiran tersimpan (Klik untuk pratinjau)
                                </button>
                                <button type="button"
                                        @click="editModal.removeScreenshot = true"
                                        class="text-[11px] font-bold text-rose-600 hover:text-rose-800 shrink-0">
                                    Hapus Lampiran
                                </button>
                            </div>
                        </template>

                        <template x-if="editModal.hasExistingScreenshot && editModal.removeScreenshot && !editModal.fileName">
                            <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs">
                                <span class="text-rose-700 font-medium">Lampiran lama akan dihapus saat disimpan.</span>
                                <button type="button"
                                        @click="editModal.removeScreenshot = false"
                                        class="text-[11px] font-bold text-gray-700 hover:underline shrink-0">
                                    Batalkan
                                </button>
                            </div>
                        </template>

                        <label class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border border-dashed border-gray-300 bg-gray-50/70 hover:bg-gray-100/70 cursor-pointer transition">
                            <span class="text-xs text-gray-600 truncate"
                                  x-text="editModal.fileName || (editModal.hasExistingScreenshot ? 'Unggah gambar baru untuk mengganti lampiran...' : 'Pilih file gambar tangkapan layar...')"></span>
                            <span class="px-2.5 py-1 rounded-lg bg-white border border-gray-200 text-[11px] font-bold text-gray-700 shrink-0">Browse</span>
                            <input type="file"
                                   name="screenshot"
                                   accept="image/jpeg,image/png,image/webp"
                                   @change="editModal.fileName = $event.target.files[0] ? $event.target.files[0].name : ''; if (editModal.fileName) editModal.removeScreenshot = false;"
                                   class="sr-only">
                        </label>
                        @error('screenshot', 'feedbackEdit')
                            <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- FOOTER TOMBOL --}}
                    <div class="pt-3 border-t border-gray-100 flex items-center justify-end gap-2">
                        <button type="button"
                                :disabled="editModal.submitting"
                                @click="editModal.open = false"
                                class="px-4 py-2 rounded-xl text-xs font-bold bg-gray-100 text-gray-700 hover:bg-gray-200 disabled:opacity-50 transition">
                            Batal
                        </button>
                        <button type="submit"
                                :disabled="editModal.submitting"
                                class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50 transition">
                            <span x-show="!editModal.submitting">Simpan Perubahan</span>
                            <span x-show="editModal.submitting" x-cloak>Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function feedbackPageManager() {
            return {
                previewImage: null,
                ratingLabels: {
                    1: '1 - Sangat Kurang',
                    2: '2 - Kurang',
                    3: '3 - Cukup',
                    4: '4 - Baik',
                    5: '5 - Sangat Puas'
                },
                deleteModal: {
                    open: false,
                    actionUrl: '',
                    title: '',
                    sender: '',
                    submitting: false
                },
                editModal: {
                    open: {{ $errors->feedbackEdit->any() ? 'true' : 'false' }},
                    actionUrl: @js(old('_edit_action_url', '')),
                    rating: {{ (int) old('rating', 5) }},
                    hoverRating: 0,
                    category: @js(old('category', 'suggestion')),
                    subject: @js(old('subject', '')),
                    message: @js(old('message', '')),
                    hasExistingScreenshot: {{ old('_has_existing_screenshot') ? 'true' : 'false' }},
                    existingScreenshotUrl: @js(old('_existing_screenshot_url', '')),
                    removeScreenshot: {{ old('remove_screenshot') ? 'true' : 'false' }},
                    fileName: '',
                    submitting: false
                },
                openDeleteModal(actionUrl, title, sender = '') {
                    this.deleteModal.actionUrl = actionUrl;
                    this.deleteModal.title = title;
                    this.deleteModal.sender = sender;
                    this.deleteModal.submitting = false;
                    this.deleteModal.open = true;
                },
                openEditModal(data) {
                    this.editModal.actionUrl = data.actionUrl;
                    this.editModal.rating = data.rating || 5;
                    this.editModal.hoverRating = 0;
                    this.editModal.category = data.category || 'suggestion';
                    this.editModal.subject = data.subject || '';
                    this.editModal.message = data.message || '';
                    this.editModal.hasExistingScreenshot = Boolean(data.hasExistingScreenshot);
                    this.editModal.existingScreenshotUrl = data.existingScreenshotUrl || '';
                    this.editModal.removeScreenshot = false;
                    this.editModal.fileName = '';
                    this.editModal.submitting = false;
                    this.editModal.open = true;
                }
            };
        }
    </script>
</x-app-layout>