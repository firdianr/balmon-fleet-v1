<div x-data="{
        open: {{ $errors->feedback->any() ? 'true' : 'false' }},
        rating: {{ (int) old('rating', 5) }},
        hoverRating: 0,
        category: @js(old('category', 'suggestion')),
        pageUrl: @js(old('page_url', '')),
        fileName: '',
        submitting: false,
        ratingLabels: {
            1: '1 - Sangat Kurang',
            2: '2 - Kurang',
            3: '3 - Cukup',
            4: '4 - Baik',
            5: '5 - Sangat Puas'
        },
        openModal(detail = {}) {
            this.pageUrl = detail.pageUrl || window.location.href;
            if (detail.category) this.category = detail.category;
            this.open = true;
        }
     }"
     @open-feedback-modal.window="openModal($event.detail || {})"
     @keydown.escape.window="open = false"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-xs p-4 overflow-y-auto">

    <div @click.outside="open = false"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         class="bg-white rounded-2xl border border-gray-200 shadow-2xl max-w-lg w-full overflow-hidden my-auto">

        {{-- HEADER MODAL --}}
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-indigo-50/40">
            <div class="flex items-center gap-2.5">
                <div class="p-2 rounded-xl bg-indigo-600 text-white">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">Masukan, Saran & Penilaian Aplikasi</h3>
                    <p class="text-[11px] text-gray-500">Sampaikan kendala atau ide pengembangan langsung ke Admin Aplikasi.</p>
                </div>
            </div>
            <button type="button" @click="open = false" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        {{-- FORM FEEDBACK --}}
        <form method="POST"
              action="{{ route('feedbacks.store') }}"
              enctype="multipart/form-data"
              @submit="submitting = true"
              class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="page_url" :value="pageUrl">
            <input type="hidden" name="rating" :value="rating">

            {{-- 1. RATING BINTANG --}}
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="text-xs font-bold text-gray-700">Penilaian Pengalaman Penggunaan <span class="text-rose-500">*</span></label>
                    <span class="text-[11px] font-bold text-amber-600" x-text="ratingLabels[hoverRating || rating]"></span>
                </div>
                <div class="flex items-center gap-1.5 bg-gray-50 p-2.5 rounded-xl border border-gray-200 w-fit">
                    @for($star = 1; $star <= 5; $star++)
                        <button type="button"
                                @click="rating = {{ $star }}"
                                @mouseenter="hoverRating = {{ $star }}"
                                @mouseleave="hoverRating = 0"
                                class="p-1 transition transform hover:scale-110 focus:outline-none">
                            <svg class="w-6 h-6 transition-colors"
                                 :class="(hoverRating || rating) >= {{ $star }} ? 'text-amber-400 fill-amber-400' : 'text-gray-300 fill-gray-200'"
                                 viewBox="0 0 24 24">
                                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                            </svg>
                        </button>
                    @endfor
                </div>
                @error('rating', 'feedback')
                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- 2. KATEGORI MASUKAN --}}
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1.5">Kategori <span class="text-rose-500">*</span></label>
                <div class="grid grid-cols-2 gap-2">
                    @php
                        $categories = [
                            'bug'        => ['title' => 'Lapor Bug / Error', 'desc' => 'Kendala teknis / gagal proses'],
                            'suggestion' => ['title' => 'Saran & Ide Fitur', 'desc' => 'Usulan fitur atau alur baru'],
                            'ui_ux'      => ['title' => 'Kemudahan Tampilan', 'desc' => 'Tata letak, teks, atau mobile'],
                            'praise'     => ['title' => 'Apresiasi Umum', 'desc' => 'Penilaian positif aplikasi'],
                        ];
                    @endphp
                    @foreach($categories as $catKey => $catInfo)
                        <label @click="category = '{{ $catKey }}'"
                               :class="category === '{{ $catKey }}' ? 'border-indigo-600 bg-indigo-50/70 ring-1 ring-indigo-600' : 'border-gray-200 hover:bg-gray-50'"
                               class="p-2.5 rounded-xl border cursor-pointer transition block">
                            <input type="radio" name="category" value="{{ $catKey }}" x-model="category" class="sr-only">
                            <span class="text-xs font-bold text-gray-900 block">{{ $catInfo['title'] }}</span>
                            <span class="text-[10px] text-gray-500 block mt-0.5">{{ $catInfo['desc'] }}</span>
                        </label>
                    @endforeach
                </div>
                @error('category', 'feedback')
                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- 3. JUDUL SINGKAT (OPSIONAL) --}}
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Judul Singkat <span class="text-gray-400 font-normal">(Opsional)</span></label>
                <input type="text"
                       name="subject"
                       value="{{ old('subject') }}"
                       placeholder="Contoh: Tombol simpan terpotong saat dibuka dari HP"
                       class="w-full rounded-xl border-gray-300 text-xs focus:ring-indigo-500 focus:border-indigo-500">
                @error('subject', 'feedback')
                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- 4. URAIAN PESAN --}}
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Uraian Kritik, Saran, atau Kendala <span class="text-rose-500">*</span></label>
                <textarea name="message"
                          rows="4"
                          required
                          placeholder="Jelaskan detail pengalaman, kendala yang dialami, atau saran perbaikan..."
                          class="w-full rounded-xl border-gray-300 text-xs focus:ring-indigo-500 focus:border-indigo-500">{{ old('message') }}</textarea>
                @error('message', 'feedback')
                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- 5. LAMPIRAN SCREENSHOT (OPSIONAL) --}}
            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1">Lampiran Screenshot <span class="text-gray-400 font-normal">(Opsional, JPG/PNG/WEBP maks. 3MB)</span></label>
                <label class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border border-dashed border-gray-300 bg-gray-50/70 hover:bg-gray-100/70 cursor-pointer transition">
                    <span class="text-xs text-gray-600 truncate" x-text="fileName || 'Pilih file gambar tangkapan layar...'"></span>
                    <span class="px-2.5 py-1 rounded-lg bg-white border border-gray-200 text-[11px] font-bold text-gray-700 shrink-0">Browse</span>
                    <input type="file"
                           name="screenshot"
                           accept="image/jpeg,image/png,image/webp"
                           @change="fileName = $event.target.files[0] ? $event.target.files[0].name : ''"
                           class="sr-only">
                </label>
                @error('screenshot', 'feedback')
                    <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- FOOTER TOMBOL --}}
            <div class="pt-3 border-t border-gray-100 flex items-center justify-between gap-2">
                <a href="{{ route('feedbacks.index') }}" class="text-[11px] font-semibold text-indigo-600 hover:underline">
                    Lihat Riwayat Feedback &rarr;
                </a>
                <div class="flex items-center gap-2">
                    <button type="button" @click="open = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
                        Batal
                    </button>
                    <button type="submit"
                            :disabled="submitting"
                            class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-50 transition">
                        <span x-show="!submitting">Kirim Masukan</span>
                        <span x-show="submitting" x-cloak>Mengirim...</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>