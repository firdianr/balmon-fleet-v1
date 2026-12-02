<x-app-layout>
    <x-slot name="title">Dashboard Pemohon</x-slot>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">Dashboard Layanan Permohonan Armada</h2>
                <p class="text-xs text-gray-500 mt-0.5">Kelola request armada dinas dan sahkan pengesahan TTD log perjalanan.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

        {{-- DUA TAHAP ACTION ALERTS FOR PEMOHON --}}

        {{-- 1. ALERT TTD KEBERANGKATAN (trip_started -> on_trip) --}}
        @if(isset($pemohonPendingDepartureSign))
            <div class="p-4 bg-purple-50 border border-purple-200 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs">
                <div class="flex items-start sm:items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-purple-100 text-purple-800 flex items-center justify-center font-bold shrink-0">
                        <svg class="w-5 h-5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-purple-950">Driver Telah Mengisi Checklist Keberangkatan (Tahap 1)</p>
                        <p class="text-[11px] text-purple-800 mt-0.5">
                            Perjalanan No. Surat <span class="font-mono font-bold">{{ $pemohonPendingDepartureSign->letter_number }}</span> membutuhkan TTD pengesahan Anda agar status resmi berubah menjadi <strong>ON TRIP</strong>.
                        </p>
                    </div>
                </div>
                <a href="{{ route('bookings.show', $pemohonPendingDepartureSign->letter_slug) }}" class="px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold rounded-xl transition shrink-0 text-center">
                    Sahkan Keberangkatan &rarr;
                </a>
            </div>
        @endif

        {{-- 2. ALERT TTD KEPULANGAN (trip_completed -> returned) --}}
        @if(isset($pemohonPendingReturnSign))
            <div class="p-4 bg-indigo-50 border border-indigo-200 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs">
                <div class="flex items-start sm:items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-800 flex items-center justify-center font-bold shrink-0">
                        <svg class="w-5 h-5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-indigo-950">Driver Telah Mengisi Checklist Kepulangan (Tahap 2)</p>
                        <p class="text-[11px] text-indigo-800 mt-0.5">
                            Perjalanan No. Surat <span class="font-mono font-bold">{{ $pemohonPendingReturnSign->letter_number }}</span> telah selesai. Mohon sahkan TTD Formulir BAST Pengembalian.
                        </p>
                    </div>
                </div>
                <a href="{{ route('bookings.show', $pemohonPendingReturnSign->letter_slug) }}" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition shrink-0 text-center">
                    Sahkan BAST Kepulangan &rarr;
                </a>
            </div>
        @endif

        {{-- KARTU AKSES CEPAT LAYANAN --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <a href="{{ route('draft-bookings.create') }}" class="p-5 bg-white rounded-2xl border border-indigo-100 hover:border-indigo-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <span class="font-bold text-indigo-950 text-sm block">1. Permohonan Draft Armada</span>
                    <span class="text-xs text-gray-500 mt-1 block">Cek ketersediaan mobil & driver sebelum menerbitkan Surat Tugas.</span>
                </div>
                <span class="px-3 py-1.5 bg-indigo-50 text-indigo-700 border border-indigo-100 font-bold text-xs rounded-xl shrink-0">Buat Request</span>
            </a>
            <a href="{{ route('bookings.create') }}" class="p-5 bg-white rounded-2xl border border-emerald-100 hover:border-emerald-300 hover:shadow-sm transition shadow-xs flex items-center justify-between gap-3">
                <div>
                    <span class="font-bold text-emerald-950 text-sm block">2. Peminjaman Dinas Resmi</span>
                    <span class="text-xs text-gray-500 mt-1 block">Sudah memegang Surat Tugas resmi? Unggah dokumen di sini.</span>
                </div>
                <span class="px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-100 font-bold text-xs rounded-xl shrink-0">Input Peminjaman</span>
            </a>
        </div>

        {{-- DUA TABEL STATUS PEGAWAI: DRAFT SAYA & PEMINJAMAN RESMI SAYA --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            
            {{-- TABEL 1: PERMOHONAN DRAFT SAYA --}}
            <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                        <span>Status Permohonan Draft Saya</span>
                    </h3>
                    <a href="{{ route('draft-bookings.index') }}" class="text-xs font-bold text-amber-600 hover:text-amber-800 transition">Semua Draft &rarr;</a>
                </div>
                <div class="space-y-3">
                    @forelse($myDrafts as $d)
                        @php
                            [$draftBadgeClass, $draftStatusLabel] = match($d->status) {
                                'draft', 'pending' => ['bg-amber-100 text-amber-800 border-amber-200', 'Menunggu Alokasi'],
                                'approved'         => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'Disetujui'],
                                'converted'        => ['bg-sky-100 text-sky-800 border-sky-200', 'Dikonversi Resmi'],
                                'rejected'         => ['bg-rose-100 text-rose-800 border-rose-200', 'Ditolak'],
                                'cancelled'        => ['bg-slate-100 text-slate-700 border-slate-200', 'Dibatalkan'],
                                default            => ['bg-gray-100 text-gray-700 border-gray-200', ucfirst(str_replace('_', ' ', $d->status))],
                            };
                            $draftStart = $d->start_date ?? $d->departure_date ?? null;
                            $draftEnd   = $d->end_date ?? $d->return_date ?? null;
                        @endphp
                        <div class="p-3.5 bg-gray-50/80 hover:bg-gray-50 rounded-xl flex items-start justify-between gap-3 text-xs border border-gray-200/80 transition">
                            <div class="space-y-1 min-w-0">
                                <span class="font-bold text-gray-900 block text-sm truncate">{{ $d->destination }}</span>
                                
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-gray-600 text-[11px]">
                                    <span>
                                        Unit: <strong class="text-gray-800">{{ $d->vehicle ? trim($d->vehicle->brand . ' ' . $d->vehicle->model) . ' (' . $d->vehicle->plate_number . ')' : 'Menunggu Alokasi' }}</strong>
                                    </span>
                                    <span class="text-gray-300">&bull;</span>
                                    <span>
                                        Driver: <strong class="text-gray-800">{{ $d->driver?->name ?? 'Menunggu Alokasi' }}</strong>
                                    </span>
                                </div>

                                @if($draftStart)
                                    <p class="text-[11px] text-gray-500 flex items-center gap-1 pt-0.5">
                                        <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                        <span>
                                            {{ \Carbon\Carbon::parse($draftStart)->format('d/m/Y') }}
                                            @if($draftEnd && $draftEnd !== $draftStart)
                                                - {{ \Carbon\Carbon::parse($draftEnd)->format('d/m/Y') }}
                                            @endif
                                        </span>
                                    </p>
                                @endif
                            </div>

                            <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[10px] tracking-wide border shrink-0 {{ $draftBadgeClass }}">
                                {{ $draftStatusLabel }}
                            </span>
                        </div>
                    @empty
                        <div class="p-6 text-center bg-gray-50/60 rounded-xl border border-dashed border-gray-200">
                            <p class="text-xs text-gray-400 italic">Belum ada permohonan draft armada.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- TABEL 2: PEMINJAMAN DINAS RESMI SAYA --}}
            <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
                        <span>Status Peminjaman Dinas Resmi Saya</span>
                    </h3>
                    <a href="{{ route('bookings.index') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition">Semua Peminjaman &rarr;</a>
                </div>
                <div class="space-y-3">
                    @forelse($myBookings as $b)
                        @php
                            [$bookingBadgeClass, $bookingStatusLabel] = match($b->status) {
                                'pending'        => ['bg-amber-100 text-amber-800 border-amber-200', 'Menunggu Persetujuan'],
                                'approved'       => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'Disetujui'],
                                'trip_started'   => ['bg-purple-100 text-purple-800 border-purple-200', 'TTD Berangkat'],
                                'on_trip'        => ['bg-sky-100 text-sky-800 border-sky-200', 'On Trip'],
                                'trip_completed' => ['bg-indigo-100 text-indigo-800 border-indigo-200', 'TTD Kepulangan'],
                                'returned', 'completed' => ['bg-teal-100 text-teal-800 border-teal-200', 'Selesai'],
                                'rejected'       => ['bg-rose-100 text-rose-800 border-rose-200', 'Ditolak'],
                                'cancelled'      => ['bg-slate-100 text-slate-700 border-slate-200', 'Dibatalkan'],
                                default          => ['bg-gray-100 text-gray-700 border-gray-200', ucfirst(str_replace('_', ' ', $b->status))],
                            };
                            $bookingStart = $b->start_date ?? $b->departure_date ?? null;
                            $bookingEnd   = $b->end_date ?? $b->return_date ?? null;
                        @endphp
                        <a href="{{ $b->letter_slug ? route('bookings.show', $b->letter_slug) : route('bookings.index') }}" 
                           class="p-3.5 bg-gray-50/80 hover:bg-indigo-50/40 rounded-xl flex items-start justify-between gap-3 text-xs border border-gray-200/80 hover:border-indigo-200 transition block">
                            <div class="space-y-1 min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-gray-900 text-sm truncate">{{ $b->destination }}</span>
                                </div>

                                @if($b->letter_number)
                                    <p class="font-mono text-[11px] font-semibold text-indigo-600">
                                        No. Surat: {{ $b->letter_number }}
                                    </p>
                                @endif

                                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-gray-600 text-[11px]">
                                    <span>
                                        Unit: <strong class="text-gray-800">{{ $b->vehicle ? trim($b->vehicle->brand . ' ' . $b->vehicle->model) . ' (' . $b->vehicle->plate_number . ')' : '-' }}</strong>
                                    </span>
                                    <span class="text-gray-300">&bull;</span>
                                    <span>
                                        Driver: <strong class="text-gray-800">{{ $b->driver?->name ?? 'Tanpa Driver' }}</strong>
                                    </span>
                                </div>

                                @if($bookingStart)
                                    <p class="text-[11px] text-gray-500 flex items-center gap-1 pt-0.5">
                                        <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                        <span>
                                            {{ \Carbon\Carbon::parse($bookingStart)->format('d/m/Y') }}
                                            @if($bookingEnd && $bookingEnd !== $bookingStart)
                                                - {{ \Carbon\Carbon::parse($bookingEnd)->format('d/m/Y') }}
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
                            <p class="text-xs text-gray-400 italic">Belum ada peminjaman dinas resmi.</p>
                        </div>
                    @endforelse
                </div>
            </div>

        </div>

    </div>
</x-app-layout>