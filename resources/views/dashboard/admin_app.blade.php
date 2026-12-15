<x-app-layout>
    <x-slot name="title">Dashboard Admin App</x-slot>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">Dashboard Pengelolaan Pengajuan dan Peminjaman</h2>
                <p class="text-xs text-gray-500 mt-0.5">Pusat kontrol integrasi sistem, pemantauan master data, dan pengawasan operasional armada.</p>
            </div>
            <div class="text-xs text-gray-500 bg-white px-3 py-1.5 rounded-xl border border-gray-200 shadow-2xs font-mono flex items-center gap-1.5 w-fit">
                <svg class="w-4 h-4 text-gray-400 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <span>{{ now()->translatedFormat('l, d F Y') }}</span>
            </div>
        </div>
    </x-slot>

    @php
        $vehiclesUrl = \Illuminate\Support\Facades\Route::has('admin_app.vehicles.index')
            ? route('admin_app.vehicles.index')
            : (\Illuminate\Support\Facades\Route::has('vehicles.index') ? route('vehicles.index') : null);

        $singlePendingBooking = (($pendingBookingsCount ?? 0) === 1)
            ? ($recentBookings ?? collect())->firstWhere('status', 'pending')
            : null;
        $pendingAllocationUrl = ($singlePendingBooking && $singlePendingBooking->letter_slug)
            ? route('bookings.show', $singlePendingBooking->letter_slug)
            : route('bookings.index', ['status' => 'pending']);

        $singleReturnedBooking = (($pendingReturnVerificationsCount ?? 0) === 1)
            ? ($recentBookings ?? collect())->firstWhere('status', 'returned')
            : null;
        $physicalCheckUrl = ($singleReturnedBooking && $singleReturnedBooking->letter_slug)
            ? route('bookings.show', $singleReturnedBooking->letter_slug)
            : route('bookings.index', ['status' => 'returned']);
    @endphp

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

        {{-- 1. WIDGET HEALTH CHECK REAL-TIME (DINAMIS) --}}
        @if(isset($systemHealth))
            @php
                $waState = $systemHealth['whatsapp_detail']['state'] ?? ($systemHealth['whatsapp'] ? 'open' : 'offline');
                $isWaWarning = in_array($waState, ['qr', 'connecting', 'starting']);
            @endphp

            <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs space-y-3">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                        <svg class="w-4 h-4 text-indigo-600 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
                        <span>Status Kesehatan Sistem & Integrasi Real-Time</span>
                    </h3>

                    @if($systemHealth['all_good'])
                        <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[10px] bg-emerald-100 text-emerald-800 border border-emerald-200 flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-ping"></span>
                            <span>System Normal</span>
                        </span>
                    @else
                        <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[10px] bg-rose-100 text-rose-800 border border-rose-200 flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-600 animate-ping"></span>
                            <span>Issue Detected</span>
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    {{-- WA GATEWAY STATUS (DINAMIS: HIJAU / KUNING / MERAH) --}}
                    <div class="p-3.5 bg-gray-50/80 rounded-xl border border-gray-200/80 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="text-gray-500 font-semibold block">Notification Engine (WhatsApp)</span>
                            @if($systemHealth['whatsapp'])
                                <span class="font-bold text-emerald-600 flex items-center gap-1.5 mt-0.5">
                                    <span class="w-2 h-2 shrink-0 rounded-full bg-emerald-500"></span>
                                    <span class="truncate">{{ $systemHealth['whatsapp_detail']['message'] ?? 'Terhubung (Connected)' }}</span>
                                </span>
                            @elseif($isWaWarning)
                                <span class="font-bold text-amber-600 flex items-center gap-1.5 mt-0.5">
                                    <span class="w-2 h-2 shrink-0 rounded-full bg-amber-500 animate-pulse"></span>
                                    <span class="truncate" title="{{ $systemHealth['whatsapp_detail']['message'] ?? '' }}">
                                        {{ $systemHealth['whatsapp_detail']['message'] ?? 'Menunggu Koneksi...' }}
                                    </span>
                                </span>
                            @else
                                <span class="font-bold text-rose-600 flex items-center gap-1.5 mt-0.5">
                                    <span class="w-2 h-2 shrink-0 rounded-full bg-rose-500"></span>
                                    <span class="truncate" title="{{ $systemHealth['whatsapp_detail']['message'] ?? '' }}">
                                        {{ $systemHealth['whatsapp_detail']['message'] ?? 'Terputus (Disconnected)' }}
                                    </span>
                                </span>
                            @endif
                        </div>
                        <div class="p-2 shrink-0 rounded-lg {{ $systemHealth['whatsapp'] ? 'bg-emerald-100/70 text-emerald-700' : ($isWaWarning ? 'bg-amber-100/70 text-amber-700' : 'bg-rose-100/70 text-rose-700') }}">
                            <svg class="w-4 h-4 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                        </div>
                    </div>

                    {{-- DATABASE STATUS --}}
                    <div class="p-3.5 bg-gray-50/80 rounded-xl border border-gray-200/80 flex items-center justify-between gap-2">
                        <div>
                            <span class="text-gray-500 font-semibold block">Koneksi Database</span>
                            @if($systemHealth['database'])
                                <span class="font-bold text-emerald-600 flex items-center gap-1.5 mt-0.5">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Normal (Connected)
                                </span>
                            @else
                                <span class="font-bold text-rose-600 flex items-center gap-1.5 mt-0.5">
                                    <span class="w-2 h-2 rounded-full bg-rose-500"></span> Connection Error
                                </span>
                            @endif
                        </div>
                        <div class="p-2 shrink-0 {{ $systemHealth['database'] ? 'bg-blue-100/70 text-blue-700' : 'bg-rose-100/70 text-rose-700' }} rounded-lg">
                            <svg class="w-4 h-4 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M21 19c0 1.66-4 3-9 3s-9-1.34-9-3"/></svg>
                        </div>
                    </div>

                    {{-- STORAGE PERMISSION STATUS --}}
                    <div class="p-3.5 bg-gray-50/80 rounded-xl border border-gray-200/80 flex items-center justify-between gap-2">
                        <div>
                            <span class="text-gray-500 font-semibold block">File Storage & Signature</span>
                            @if($systemHealth['storage'])
                                <span class="font-bold text-indigo-600 flex items-center gap-1.5 mt-0.5">
                                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span> Writable (Ready)
                                </span>
                            @else
                                <span class="font-bold text-rose-600 flex items-center gap-1.5 mt-0.5">
                                    <span class="w-2 h-2 rounded-full bg-rose-500"></span> Permission Denied
                                </span>
                            @endif
                        </div>
                        <div class="p-2 shrink-0 {{ $systemHealth['storage'] ? 'bg-indigo-100/70 text-indigo-700' : 'bg-rose-100/70 text-rose-700' }} rounded-lg">
                            <svg class="w-4 h-4 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M20 14.66V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h5.34"/><polygon points="18 2 22 6 12 16 8 16 8 12 18 2"/></svg>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- RINGKASAN FEEDBACK & PENILAIAN PENGGUNA --}}
        @php
            $fbUnreadCount = $unreadFeedbacksCount ?? \App\Models\Feedback::where('status', 'new')->count();
            $fbTotalCount  = \App\Models\Feedback::count();
            $fbAvgRating   = $avgFeedbackRating ?? round((float) \App\Models\Feedback::avg('rating'), 1);
        @endphp
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="p-2.5 rounded-xl bg-amber-50 text-amber-600 border border-amber-200/70 shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                    </svg>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-xs font-bold text-gray-900">Masukan & Penilaian Pengguna</h3>
                        @if($fbUnreadCount > 0)
                            <span class="px-2 py-0.5 text-[10px] font-extrabold rounded-full bg-rose-100 text-rose-700 border border-rose-200">
                                {{ $fbUnreadCount }} Baru Belum Ditinjau
                            </span>
                        @else
                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                Semua Tertinjau
                            </span>
                        @endif
                    </div>
                    <p class="text-[11px] text-gray-500 mt-0.5">
                        Skor Kepuasan Aplikasi: <strong class="text-amber-600">{{ $fbTotalCount > 0 ? number_format($fbAvgRating, 1) . ' / 5.0' : 'Belum ada rating' }}</strong>
                        ({{ $fbTotalCount }} total masukan)
                    </p>
                </div>
            </div>

            <a href="{{ route('feedbacks.index', $fbUnreadCount > 0 ? ['status' => 'new'] : []) }}"
               class="inline-flex items-center justify-center px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 transition shrink-0">
                Buka Kotak Feedback &rarr;
            </a>
        </div>

        {{-- 2. KARTU METRIK UTAMA OPERASIONAL --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @if($vehiclesUrl)
                <a href="{{ $vehiclesUrl }}" class="bg-white p-5 rounded-2xl border border-gray-200 hover:border-blue-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Armada Siap Pakai</p>
                        <p class="text-2xl font-black text-gray-900 mt-0.5">{{ $availableVehiclesCount }} <span class="text-xs font-medium text-gray-400">/ {{ $totalVehiclesCount }} Unit</span></p>
                    </div>
                    <div class="p-3 bg-blue-50 text-blue-600 rounded-2xl shrink-0">
                        <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.5 2.8C2 11.2 2 11.6 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                    </div>
                </a>
            @else
                <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs flex items-center justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Armada Siap Pakai</p>
                        <p class="text-2xl font-black text-gray-900 mt-0.5">{{ $availableVehiclesCount }} <span class="text-xs font-medium text-gray-400">/ {{ $totalVehiclesCount }} Unit</span></p>
                    </div>
                    <div class="p-3 bg-blue-50 text-blue-600 rounded-2xl shrink-0">
                        <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.5 2.8C2 11.2 2 11.6 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                    </div>
                </div>
            @endif

            <a href="{{ route('bookings.index', ['status' => 'on_trip']) }}" class="bg-white p-5 rounded-2xl border border-gray-200 hover:border-emerald-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Sedang Beroperasi</p>
                    <p class="text-2xl font-black text-emerald-600 mt-0.5">{{ $activeTripsCount }}</p>
                </div>
                <div class="p-3 bg-emerald-50 text-emerald-600 rounded-2xl shrink-0">
                    <svg class="w-6 h-6 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><polygon points="12 2 19 21 12 17 5 21 12 2"/></svg>
                </div>
            </a>

            <a href="{{ $pendingAllocationUrl }}" class="bg-white p-5 rounded-2xl border border-gray-200 hover:border-amber-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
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

            <a href="{{ $physicalCheckUrl }}" class="bg-white p-5 rounded-2xl border border-gray-200 hover:border-cyan-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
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