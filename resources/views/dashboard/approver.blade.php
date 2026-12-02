<x-app-layout>
    <x-slot name="title">Dashboard Approver</x-slot>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">Persetujuan & Tanda Tangan Surat Tugas</h2>
                <p class="text-xs text-gray-500 mt-0.5">Pengesahan dokumen peminjaman keberangkatan (Tahap 1) & penyelesaian perjalanan (Tahap 2).</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        
        {{-- METRIK DUA TAHAP APPROVAL (DAPAT DIKLIK KE BAGIAN TERKAIT) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <a href="#tahap-1" class="bg-white p-5 rounded-2xl border border-indigo-200 hover:border-indigo-400 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold text-indigo-600 uppercase tracking-wider">Tahap 1: Menunggu Persetujuan Berangkat</p>
                    <p class="text-2xl font-black text-indigo-900 mt-0.5">{{ $pendingDepartureCount }} <span class="text-xs font-normal text-gray-400">Dokumen</span></p>
                    <span class="text-[10px] text-indigo-700 bg-indigo-50 border border-indigo-100 px-2 py-0.5 rounded font-semibold inline-block mt-1.5">Status: WAITING &rarr; APPROVED</span>
                </div>
                <div class="p-3 bg-indigo-100 text-indigo-700 rounded-2xl shrink-0">
                    <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                </div>
            </a>

            <a href="#tahap-2" class="bg-white p-5 rounded-2xl border border-teal-200 hover:border-teal-400 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold text-teal-600 uppercase tracking-wider">Tahap 2: Menunggu Persetujuan Selesai</p>
                    <p class="text-2xl font-black text-teal-900 mt-0.5">{{ $pendingFinalCompletionCount }} <span class="text-xs font-normal text-gray-400">Dokumen</span></p>
                    <span class="text-[10px] text-teal-700 bg-teal-50 border border-teal-100 px-2 py-0.5 rounded font-semibold inline-block mt-1.5">Status: CHECKED &rarr; COMPLETED</span>
                </div>
                <div class="p-3 bg-teal-100 text-teal-700 rounded-2xl shrink-0">
                    <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </div>
            </a>
        </div>

        {{-- TABEL 1: PENGESAHAN KEBERANGKATAN (waiting) --}}
        <div id="tahap-1" class="bg-white p-6 rounded-2xl border border-gray-200 shadow-xs space-y-4 scroll-mt-6">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-indigo-600"></span>
                    <span>Tahap 1: Pengesahan Surat Tugas Keberangkatan (Menunggu TTD)</span>
                </h3>
                <a href="{{ route('bookings.index', ['status' => 'waiting']) }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition">
                    Semua Tahap 1 &rarr;
                </a>
            </div>

            <div class="space-y-3">
                @forelse($pendingDepartureBookings as $b)
                    @php
                        $depStart = $b->start_date ?? $b->departure_date ?? null;
                        $depEnd   = $b->end_date ?? $b->return_date ?? null;
                    @endphp
                    <a href="{{ $b->letter_slug ? route('bookings.show', $b->letter_slug) : route('bookings.index') }}" 
                       class="p-4 border border-gray-200/90 hover:border-indigo-300 bg-gray-50/70 hover:bg-indigo-50/40 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 text-xs transition block group">
                        <div class="space-y-1.5 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-gray-900 text-sm">{{ $b->destination }}</span>
                                <span class="px-2.5 py-0.5 rounded-full font-bold uppercase text-[10px] tracking-wide border bg-amber-100 text-amber-800 border-amber-200">
                                    Menunggu TTD Berangkat
                                </span>
                            </div>

                            @if($b->letter_number)
                                <p class="font-mono text-[11px] font-semibold text-indigo-600">
                                    No. Surat: {{ $b->letter_number }}
                                </p>
                            @endif

                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-gray-600 text-[11px]">
                                <span>Pemohon: <strong class="text-gray-800">{{ $b->user?->name ?? '-' }}</strong></span>
                                <span class="text-gray-300">&bull;</span>
                                <span>
                                    Armada: <strong class="text-gray-800">{{ $b->vehicle ? trim($b->vehicle->brand . ' ' . $b->vehicle->model) . ' (' . $b->vehicle->plate_number . ')' : '-' }}</strong>
                                </span>
                                <span class="text-gray-300">&bull;</span>
                                <span>Driver: <strong class="text-gray-800">{{ $b->driver?->name ?? 'Tanpa Driver' }}</strong></span>
                            </div>

                            @if($depStart)
                                <p class="text-[11px] text-gray-500 flex items-center gap-1 pt-0.5">
                                    <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <span>
                                        {{ \Carbon\Carbon::parse($depStart)->format('d/m/Y') }}
                                        @if($depEnd && $depEnd !== $depStart)
                                            - {{ \Carbon\Carbon::parse($depEnd)->format('d/m/Y') }}
                                        @endif
                                    </span>
                                </p>
                            @endif
                        </div>

                        <span class="px-4 py-2 bg-indigo-600 group-hover:bg-indigo-700 text-white font-bold rounded-xl transition shrink-0 text-center">
                            Buka & TTD Pengesahan &rarr;
                        </span>
                    </a>
                @empty
                    <div class="p-6 text-center bg-gray-50/60 rounded-xl border border-dashed border-gray-200">
                        <p class="text-xs text-gray-400 italic">Tidak ada dokumen keberangkatan yang menunggu TTD.</p>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- TABEL 2: PENGESAHAN PENYELESAIAN (checked) --}}
        <div id="tahap-2" class="bg-white p-6 rounded-2xl border border-gray-200 shadow-xs space-y-4 scroll-mt-6">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-teal-600"></span>
                    <span>Tahap 2: Pengesahan Penutupan Selesai (Lulus Cek Garasi)</span>
                </h3>
                <a href="{{ route('bookings.index', ['status' => 'checked']) }}" class="text-xs font-bold text-teal-600 hover:text-teal-800 transition">
                    Semua Tahap 2 &rarr;
                </a>
            </div>

            <div class="space-y-3">
                @forelse($pendingCompletionBookings as $b)
                    @php
                        $compStart = $b->start_date ?? $b->departure_date ?? null;
                        $compEnd   = $b->end_date ?? $b->return_date ?? null;
                    @endphp
                    <a href="{{ $b->letter_slug ? route('bookings.show', $b->letter_slug) : route('bookings.index') }}" 
                       class="p-4 border border-gray-200/90 hover:border-teal-300 bg-gray-50/70 hover:bg-teal-50/40 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 text-xs transition block group">
                        <div class="space-y-1.5 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-gray-900 text-sm">{{ $b->destination }}</span>
                                <span class="px-2.5 py-0.5 rounded-full font-bold uppercase text-[10px] tracking-wide border bg-teal-100 text-teal-800 border-teal-200">
                                    Lulus Physical Check
                                </span>
                            </div>

                            @if($b->letter_number)
                                <p class="font-mono text-[11px] font-semibold text-teal-700">
                                    No. Surat: {{ $b->letter_number }}
                                </p>
                            @endif

                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-gray-600 text-[11px]">
                                <span>Pemohon: <strong class="text-gray-800">{{ $b->user?->name ?? '-' }}</strong></span>
                                <span class="text-gray-300">&bull;</span>
                                <span>
                                    Armada: <strong class="text-gray-800">{{ $b->vehicle ? trim($b->vehicle->brand . ' ' . $b->vehicle->model) . ' (' . $b->vehicle->plate_number . ')' : '-' }}</strong>
                                </span>
                                <span class="text-gray-300">&bull;</span>
                                <span>Driver: <strong class="text-gray-800">{{ $b->driver?->name ?? 'Tanpa Driver' }}</strong></span>
                            </div>

                            @if($compStart)
                                <p class="text-[11px] text-gray-500 flex items-center gap-1 pt-0.5">
                                    <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <span>
                                        {{ \Carbon\Carbon::parse($compStart)->format('d/m/Y') }}
                                        @if($compEnd && $compEnd !== $compStart)
                                            - {{ \Carbon\Carbon::parse($compEnd)->format('d/m/Y') }}
                                        @endif
                                    </span>
                                </p>
                            @endif
                        </div>

                        <span class="px-4 py-2 bg-teal-600 group-hover:bg-teal-700 text-white font-bold rounded-xl transition shrink-0 text-center">
                            Buka & TTD Penutupan &rarr;
                        </span>
                    </a>
                @empty
                    <div class="p-6 text-center bg-gray-50/60 rounded-xl border border-dashed border-gray-200">
                        <p class="text-xs text-gray-400 italic">Tidak ada dokumen penutupan yang menunggu TTD.</p>
                    </div>
                @endforelse
            </div>
        </div>

    </div>
</x-app-layout>