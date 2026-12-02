<x-app-layout>
    <x-slot name="title">Dashboard Admin Lapangan</x-slot>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">Dashboard Pengelolaan Pengajuan dan Peminjaman</h2>
                <p class="text-xs text-gray-500 mt-0.5">Pusat alokasi armada/driver, verifikasi fisik garasi, dan persetujuan izin driver.</p>
            </div>
            <div class="text-xs text-gray-500 bg-white px-3 py-1.5 rounded-xl border border-gray-200 shadow-2xs font-mono flex items-center gap-1.5 w-fit">
                <svg class="w-4 h-4 text-gray-400 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <span>{{ now()->translatedFormat('l, d F Y') }}</span>
            </div>
        </div>
    </x-slot>

    @php
        $singlePendingDraft = (($pendingDraftsCount ?? 0) === 1)
            ? ($recentDrafts ?? collect())->firstWhere('status', 'draft')
            : null;
        $alert1aUrl = ($singlePendingDraft && \Illuminate\Support\Facades\Route::has('draft-bookings.show'))
            ? route('draft-bookings.show', $singlePendingDraft)
            : route('draft-bookings.index');

        $singlePendingBooking = (($pendingBookingsCount ?? 0) === 1)
            ? ($recentBookings ?? collect())->firstWhere('status', 'pending')
            : null;
        $alert1bUrl = ($singlePendingBooking && $singlePendingBooking->letter_slug)
            ? route('bookings.show', $singlePendingBooking->letter_slug)
            : route('bookings.index', ['status' => 'pending']);

        $singleReturnedBooking = (($pendingReturnVerificationsCount ?? 0) === 1)
            ? ($recentBookings ?? collect())->firstWhere('status', 'returned')
            : null;
        $alert2Url = ($singleReturnedBooking && $singleReturnedBooking->letter_slug)
            ? route('bookings.show', $singleReturnedBooking->letter_slug)
            : route('bookings.index', ['status' => 'returned']);
    @endphp

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

        {{-- 1. ACTION ALERTS FOR ADMIN LAPANGAN (SELURUH BANNER BISA DIKLIK) --}}
        
        {{-- ALERT 1A: ALOKASI BOOKING (draft -> waiting / converted) --}}
        @if(($pendingDraftsCount ?? 0) > 0)
            <a href="{{ $alert1aUrl }}" class="p-4 bg-amber-50 hover:bg-amber-100/70 border border-amber-200 hover:border-amber-300 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs transition block group">
                <div class="flex items-start sm:items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-800 flex items-center justify-center font-bold shrink-0">
                        <svg class="w-5 h-5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-amber-950">Ada {{ $pendingDraftsCount }} Permohonan Booking Menunggu Alokasi Ketersediaan</p>
                        <p class="text-[11px] text-amber-800 mt-0.5">
                            @if($singlePendingDraft)
                                Pemohon: <strong>{{ $singlePendingDraft->user?->name ?? '-' }}</strong> &bull; Tujuan: <strong>{{ $singlePendingDraft->destination }}</strong>
                            @else
                                Tentukan armada dan pengemudi untuk permohonan booking dari pegawai.
                            @endif
                        </p>
                    </div>
                </div>
                <span class="px-4 py-2 bg-amber-600 group-hover:bg-amber-700 text-white text-xs font-bold rounded-xl transition shrink-0 text-center">
                    Proses Booking &rarr;
                </span>
            </a>
        @endif

        {{-- ALERT 1B: ALOKASI PEMINJAMAN DINAS RESMI (pending -> waiting) --}}
        @if(($pendingBookingsCount ?? 0) > 0)
            <a href="{{ $alert1bUrl }}" class="p-4 bg-orange-50 hover:bg-orange-100/70 border border-orange-200 hover:border-orange-300 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs transition block group">
                <div class="flex items-start sm:items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-orange-100 text-orange-800 flex items-center justify-center font-bold shrink-0">
                        <svg class="w-5 h-5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.5 2.8C2 11.2 2 11.6 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-orange-950">Ada {{ $pendingBookingsCount }} Peminjaman Dinas (SOP) Menunggu Alokasi Unit & Driver</p>
                        <p class="text-[11px] text-orange-800 mt-0.5">
                            @if($singlePendingBooking)
                                No. Surat: <span class="font-mono font-bold">{{ $singlePendingBooking->letter_number ?? '-' }}</span> &bull; Pemohon: <strong>{{ $singlePendingBooking->user?->name ?? '-' }}</strong> ({{ $singlePendingBooking->destination }})
                            @else
                                Alokasikan unit kendaraan dan driver agar dokumen peminjaman resmi dapat dikirim ke Approver (TTD).
                            @endif
                        </p>
                    </div>
                </div>
                <span class="px-4 py-2 bg-orange-600 group-hover:bg-orange-700 text-white text-xs font-bold rounded-xl transition shrink-0 text-center">
                    Alokasikan Armada &rarr;
                </span>
            </a>
        @endif

        {{-- ALERT 2: VERIFIKASI GARASI KEPULANGAN (returned -> checked) --}}
        @if(($pendingReturnVerificationsCount ?? 0) > 0)
            <a href="{{ $alert2Url }}" class="p-4 bg-cyan-50 hover:bg-cyan-100/70 border border-cyan-200 hover:border-cyan-300 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs transition block group">
                <div class="flex items-start sm:items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-cyan-100 text-cyan-800 flex items-center justify-center font-bold shrink-0">
                        <svg class="w-5 h-5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><path d="m9 11 2 2 4-4"/></svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-cyan-950">Ada {{ $pendingReturnVerificationsCount }} Armada Kembali Menunggu Physical Check Garasi</p>
                        <p class="text-[11px] text-cyan-800 mt-0.5">
                            @if($singleReturnedBooking)
                                No. Surat: <span class="font-mono font-bold">{{ $singleReturnedBooking->letter_number ?? '-' }}</span> &bull; Armada: <strong>{{ $singleReturnedBooking->vehicle ? trim($singleReturnedBooking->vehicle->brand . ' ' . $singleReturnedBooking->vehicle->model) . ' (' . $singleReturnedBooking->vehicle->plate_number . ')' : '-' }}</strong>
                            @else
                                Lakukan pengecekan fisik kepulangan, kebersihan garasi, dan validasi kondisi armada.
                            @endif
                        </p>
                    </div>
                </div>
                <span class="px-4 py-2 bg-cyan-600 group-hover:bg-cyan-700 text-white text-xs font-bold rounded-xl transition shrink-0 text-center">
                    Tinjau Kepulangan &rarr;
                </span>
            </a>
        @endif

        {{-- ALERT 3: CUTI / IZIN DRIVER --}}
        @if(count($pendingAttendances ?? []) > 0)
            <div class="bg-white p-5 rounded-2xl border border-amber-200 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                        <svg class="w-4 h-4 text-amber-600 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        <span>Pengajuan Cuti / Izin Driver Menunggu Approval ({{ count($pendingAttendances) }})</span>
                    </h3>
                    <a href="{{ route('drivers.calendar') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition">Buka Kalender Driver &rarr;</a>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach($pendingAttendances as $att)
                        @php
                            $attLabel = match($att->status) {
                                'cuti'       => 'Cuti Tahunan / Dinas',
                                'sakit'      => 'Sakit',
                                'izin'       => 'Izin Pribadi',
                                'service'    => 'Pendampingan Service',
                                'non_active' => 'Non-Aktif',
                                default      => ucfirst(str_replace('_', ' ', $att->status)),
                            };
                        @endphp
                        <a href="{{ route('drivers.calendar') }}" class="p-3.5 bg-amber-50/60 hover:bg-amber-100/60 border border-amber-200 rounded-xl flex items-center justify-between gap-3 text-xs transition group">
                            <div class="space-y-0.5 min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-gray-900 truncate">{{ $att->driver?->name ?? '-' }}</span>
                                    <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 font-bold uppercase text-[10px] shrink-0">{{ $attLabel }}</span>
                                </div>
                                <span class="text-gray-500 text-[11px] flex items-center gap-1 pt-0.5">
                                    <svg class="w-3 h-3 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <span>{{ \Carbon\Carbon::parse($att->start_date)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($att->end_date)->format('d/m/Y') }}</span>
                                </span>
                            </div>
                            <span class="px-3 py-1.5 bg-indigo-600 group-hover:bg-indigo-700 text-white font-bold text-[11px] rounded-lg transition shrink-0">Tinjau</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif


        {{-- 2. KARTU METRIK UTAMA OPERASIONAL --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Armada Siap Pakai</p>
                    <p class="text-2xl font-black text-gray-900 mt-0.5">{{ $availableVehiclesCount }} <span class="text-xs font-medium text-gray-400">/ {{ $totalVehiclesCount }} Unit</span></p>
                </div>
                <div class="p-3 bg-blue-50 text-blue-600 rounded-2xl shrink-0">
                    <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.5 2.8C2 11.2 2 11.6 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                </div>
            </div>

            <a href="{{ route('bookings.index', ['status' => 'on_trip']) }}" class="bg-white p-5 rounded-2xl border border-gray-200 hover:border-emerald-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Sedang Beroperasi</p>
                    <p class="text-2xl font-black text-emerald-600 mt-0.5">{{ $activeTripsCount }}</p>
                </div>
                <div class="p-3 bg-emerald-50 text-emerald-600 rounded-2xl shrink-0">
                    <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><polygon points="12 2 19 21 12 17 5 21 12 2"/></svg>
                </div>
            </a>

            <a href="{{ $alert1bUrl }}" class="bg-white p-5 rounded-2xl border border-gray-200 hover:border-amber-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Total Butuh Alokasi</p>
                    <p class="text-2xl font-black text-amber-600 mt-0.5">
                        {{ ($pendingDraftsCount ?? 0) + ($pendingBookingsCount ?? 0) }}
                        <span class="text-xs font-normal text-gray-400">({{ $pendingBookingsCount }} Peminjaman / {{ $pendingDraftsCount }} Booking)</span>
                    </p>
                </div>
                <div class="p-3 bg-amber-50 text-amber-600 rounded-2xl shrink-0">
                    <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
            </a>

            <a href="{{ $alert2Url }}" class="bg-white p-5 rounded-2xl border border-gray-200 hover:border-cyan-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Physical Check Garasi</p>
                    <p class="text-2xl font-black text-cyan-600 mt-0.5">{{ $pendingReturnVerificationsCount }}</p>
                </div>
                <div class="p-3 bg-cyan-50 text-cyan-600 rounded-2xl shrink-0">
                    <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><path d="m9 11 2 2 4-4"/></svg>
                </div>
            </a>
        </div>


        {{-- 3. TABEL MONITORING UTAMA --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- TABEL KIRI (2 KOLOM): PERJALANAN & PEMINJAMAN RESMI --}}
            <div class="lg:col-span-2 bg-white rounded-2xl border border-gray-200 p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
                            <span>Aktivitas Peminjaman & Perjalanan Dinas</span>
                        </h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Daftar peminjaman armada yang sedang berjalan / diproses</p>
                    </div>
                    <a href="{{ route('bookings.index') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition shrink-0">Lihat Semua &rarr;</a>
                </div>
                <div class="space-y-3">
                    @forelse($recentBookings as $b)
                        @php
                            [$bookingBadgeClass, $bookingStatusLabel] = match($b->status) {
                                'pending'        => ['bg-orange-100 text-orange-800 border-orange-200', 'Butuh Alokasi'],
                                'waiting'        => ['bg-amber-100 text-amber-800 border-amber-200', 'Menunggu TTD'],
                                'approved'       => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'Disetujui'],
                                'trip_started'   => ['bg-purple-100 text-purple-800 border-purple-200', 'TTD Berangkat'],
                                'on_trip'        => ['bg-sky-100 text-sky-800 border-sky-200', 'On Trip'],
                                'trip_completed' => ['bg-indigo-100 text-indigo-800 border-indigo-200', 'TTD Kepulangan'],
                                'returned'       => ['bg-cyan-100 text-cyan-800 border-cyan-200', 'Cek Garasi'],
                                'checked'        => ['bg-teal-100 text-teal-800 border-teal-200', 'Menunggu Penutupan'],
                                'completed'      => ['bg-green-100 text-green-800 border-green-200', 'Selesai'],
                                'rejected'       => ['bg-rose-100 text-rose-800 border-rose-200', 'Ditolak'],
                                'cancelled'      => ['bg-slate-100 text-slate-700 border-slate-200', 'Dibatalkan'],
                                default          => ['bg-gray-100 text-gray-700 border-gray-200', ucfirst(str_replace('_', ' ', $b->status))],
                            };
                            $bStart = $b->start_date ?? $b->departure_date ?? null;
                            $bEnd   = $b->end_date ?? $b->return_date ?? null;
                        @endphp
                        <a href="{{ $b->letter_slug ? route('bookings.show', $b->letter_slug) : route('bookings.index') }}" 
                           class="p-3.5 bg-gray-50/80 hover:bg-indigo-50/40 rounded-xl flex items-start justify-between gap-3 text-xs border border-gray-200/80 hover:border-indigo-200 transition block">
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-gray-900 text-sm">
                                        {{ $b->vehicle ? trim($b->vehicle->brand . ' ' . $b->vehicle->model) : 'Armada Belum Dialokasi' }}
                                    </span>
                                    @if($b->vehicle?->plate_number)
                                        <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-700">
                                            {{ $b->vehicle->plate_number }}
                                        </span>
                                    @endif
                                </div>

                                @if($b->letter_number)
                                    <p class="font-mono text-[11px] font-semibold text-indigo-600">
                                        No. Surat: {{ $b->letter_number }}
                                    </p>
                                @endif

                                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-gray-600 text-[11px]">
                                    <span>Pemohon: <strong class="text-gray-800">{{ $b->user?->name ?? '-' }}</strong></span>
                                    <span class="text-gray-300">&bull;</span>
                                    <span>Tujuan: <strong class="text-gray-800">{{ $b->destination }}</strong></span>
                                    <span class="text-gray-300">&bull;</span>
                                    <span>Driver: <strong class="text-gray-800">{{ $b->driver?->name ?? 'Tanpa Driver' }}</strong></span>
                                </div>

                                @if($bStart)
                                    <p class="text-[11px] text-gray-500 flex items-center gap-1 pt-0.5">
                                        <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                        <span>
                                            {{ \Carbon\Carbon::parse($bStart)->format('d/m/Y') }}
                                            @if($bEnd && $bEnd !== $bStart)
                                                - {{ \Carbon\Carbon::parse($bEnd)->format('d/m/Y') }}
                                            @endif
                                        </span>
                                    </p>
                                @endif
                            </div>

                            <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[10px] tracking-wide border shrink-0 {{ $bookingBadgeClass }}">
                                {{ $bookingStatusLabel }}
                            </span>
                        </a>
                    @empty
                        <div class="p-6 text-center bg-gray-50/60 rounded-xl border border-dashed border-gray-200">
                            <p class="text-xs text-gray-400 italic">Belum ada aktivitas peminjaman.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- TABEL KANAN (1 KOLOM): PERMOHONAN BOOKING TERBARU --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                            <span>Booking Masuk</span>
                        </h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Permohonan ketersediaan armada</p>
                    </div>
                    <a href="{{ route('draft-bookings.index') }}" class="text-xs font-bold text-amber-600 hover:text-amber-800 transition shrink-0">Lihat Semua &rarr;</a>
                </div>
                <div class="space-y-3">
                    @forelse($recentDrafts as $d)
                        @php
                            [$draftBadgeClass, $draftStatusLabel] = match($d->status) {
                                'draft', 'pending' => ['bg-amber-100 text-amber-800 border-amber-200', 'Menunggu Alokasi'],
                                'approved'         => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'Disetujui'],
                                'converted'        => ['bg-sky-100 text-sky-800 border-sky-200', 'Dikonversi Resmi'],
                                'rejected'         => ['bg-rose-100 text-rose-800 border-rose-200', 'Ditolak'],
                                'cancelled'        => ['bg-slate-100 text-slate-700 border-slate-200', 'Dibatalkan'],
                                default            => ['bg-gray-100 text-gray-700 border-gray-200', ucfirst(str_replace('_', ' ', $d->status))],
                            };
                            $dStart = $d->start_date ?? $d->departure_date ?? null;
                            $dEnd   = $d->end_date ?? $d->return_date ?? null;
                            $draftUrl = \Illuminate\Support\Facades\Route::has('draft-bookings.show')
                                ? route('draft-bookings.show', $d)
                                : route('draft-bookings.index');
                        @endphp
                        <a href="{{ $draftUrl }}" class="p-3.5 bg-gray-50/80 hover:bg-amber-50/50 rounded-xl border border-gray-200/80 hover:border-amber-200 text-xs space-y-1.5 transition block">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-bold text-gray-900 text-sm leading-snug">{{ $d->destination }}</span>
                                <span class="px-2 py-0.5 rounded-full font-bold uppercase text-[10px] tracking-wide border shrink-0 {{ $draftBadgeClass }}">
                                    {{ $draftStatusLabel }}
                                </span>
                            </div>

                            <p class="text-gray-600 text-[11px]">
                                Pemohon: <strong class="text-gray-800">{{ $d->user?->name ?? '-' }}</strong>
                            </p>

                            @if($d->vehicle || $d->driver)
                                <p class="text-gray-500 text-[11px] truncate">
                                    Unit: <strong class="text-gray-700">{{ $d->vehicle ? trim($d->vehicle->brand . ' ' . $d->vehicle->model) : '-' }}</strong>
                                    @if($d->driver)
                                        &bull; Driver: <strong class="text-gray-700">{{ $d->driver->name }}</strong>
                                    @endif
                                </p>
                            @endif

                            @if($dStart)
                                <p class="text-[11px] text-gray-500 flex items-center gap-1 pt-0.5">
                                    <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    <span>
                                        {{ \Carbon\Carbon::parse($dStart)->format('d/m/Y') }}
                                        @if($dEnd && $dEnd !== $dStart)
                                            - {{ \Carbon\Carbon::parse($dEnd)->format('d/m/Y') }}
                                        @endif
                                    </span>
                                </p>
                            @endif
                        </a>
                    @empty
                        <div class="p-6 text-center bg-gray-50/60 rounded-xl border border-dashed border-gray-200">
                            <p class="text-xs text-gray-400 italic">Tidak ada booking baru.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

    </div>
</x-app-layout>