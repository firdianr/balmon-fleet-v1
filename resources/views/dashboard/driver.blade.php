<x-app-layout>
    <x-slot name="title">Dashboard Pengemudi</x-slot>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">Dashboard Operational Driver</h2>
                <p class="text-xs text-gray-500 mt-0.5">Kelola penugasan aktif, log perjalanan, dan status pengajuan cuti.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8"
         x-data="driverDashboardApp()"
         @open-attendance-modal.window="openCreateAttendance()">

        {{-- PENUGASAN PERJALANAN AKTIF --}}
        @if(isset($driverActiveTrip))
            @php
                [$activeBadgeClass, $activeStatusLabel] = match($driverActiveTrip->status) {
                    'approved'       => ['bg-emerald-600 text-white', 'Siap Berangkat'],
                    'trip_started'   => ['bg-purple-600 text-white', 'Menunggu TTD Keberangkatan'],
                    'on_trip'        => ['bg-sky-600 text-white', 'Sedang Perjalanan (On Trip)'],
                    'trip_completed' => ['bg-indigo-600 text-white', 'Menunggu TTD Kepulangan'],
                    default          => ['bg-emerald-600 text-white', 'Penugasan Perjalanan Aktif'],
                };
            @endphp
            <div class="p-6 bg-emerald-50 border border-emerald-200 rounded-2xl space-y-4 shadow-xs">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <span class="px-3 py-1 font-bold text-[10px] rounded-lg uppercase tracking-wider w-fit {{ $activeBadgeClass }}">
                        {{ $activeStatusLabel }}
                    </span>
                    <span class="font-mono text-xs font-bold text-emerald-900">No. Surat: {{ $driverActiveTrip->letter_number }}</span>
                </div>
                <div>
                    <h3 class="font-bold text-lg text-gray-900">
                        {{ $driverActiveTrip->vehicle?->brand }} {{ $driverActiveTrip->vehicle?->model }} ({{ $driverActiveTrip->vehicle?->plate_number }})
                    </h3>
                    <p class="text-xs text-gray-600 mt-1">
                        Pemohon: <strong>{{ $driverActiveTrip->user?->name ?? '-' }}</strong> &bull; Tujuan: <strong>{{ $driverActiveTrip->destination }}</strong>
                    </p>
                </div>
                <div class="pt-2 flex items-center gap-3">
                    <a href="{{ route('bookings.show', $driverActiveTrip->letter_slug) }}" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl transition shadow-xs inline-flex items-center gap-2">
                        <svg class="w-4 h-4 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <span>Isi Odometer Log & Checklist Perjalanan</span>
                    </a>
                </div>
            </div>
        @else
            <div class="p-5 bg-white border border-gray-200 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-3 h-3 rounded-full bg-emerald-500 animate-ping shrink-0"></div>
                    <p class="text-xs text-gray-700">
                        Status Anda saat ini: <strong class="text-emerald-700 font-bold uppercase">Standby / Ready</strong> (Tidak ada tugas jalan aktif)
                    </p>
                </div>
                
                {{-- TOMBOL PENGAJUAN CUTI PADA BANNER STANDBY --}}
                <button type="button" 
                        @click="openCreateAttendance()" 
                        class="px-4 py-2 bg-amber-50 border border-amber-200 text-amber-800 hover:bg-amber-100 font-bold text-xs rounded-xl transition flex items-center justify-center gap-1.5 shrink-0">
                    <svg class="w-4 h-4 text-amber-600 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><path d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <span>Ajukan Cuti / Izin</span>
                </button>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mt-6">
            
            {{-- KOLOM KIRI (2 KOLOM): RIWAYAT PERJALANAN --}}
            <div class="lg:col-span-2 bg-white p-6 rounded-2xl border border-gray-200 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
                        <span>Riwayat Perjalanan Terakhir Saya</span>
                    </h3>
                    <a href="{{ route('bookings.index') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 flex items-center gap-1 transition">
                        <span>Lihat Semua</span>
                        <svg class="w-3.5 h-3.5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                    </a>
                </div>
                <div class="space-y-3">
                    @forelse($myHistory as $h)
                        @php
                            [$historyBadgeClass, $historyStatusLabel] = match($h->status) {
                                'approved'              => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'Dijadwalkan'],
                                'trip_started'          => ['bg-purple-100 text-purple-800 border-purple-200', 'TTD Berangkat'],
                                'on_trip'               => ['bg-sky-100 text-sky-800 border-sky-200', 'On Trip'],
                                'trip_completed'        => ['bg-indigo-100 text-indigo-800 border-indigo-200', 'TTD Kepulangan'],
                                'returned', 'completed' => ['bg-teal-100 text-teal-800 border-teal-200', 'Selesai'],
                                'rejected'              => ['bg-rose-100 text-rose-800 border-rose-200', 'Ditolak'],
                                'cancelled'             => ['bg-slate-100 text-slate-700 border-slate-200', 'Dibatalkan'],
                                default                 => ['bg-gray-100 text-gray-700 border-gray-200', ucfirst(str_replace('_', ' ', $h->status))],
                            };
                            $historyStart = $h->start_date ?? $h->departure_date ?? null;
                            $historyEnd   = $h->end_date ?? $h->return_date ?? null;
                        @endphp
                        <a href="{{ $h->letter_slug ? route('bookings.show', $h->letter_slug) : route('bookings.index') }}" 
                           class="p-3.5 bg-gray-50/80 hover:bg-indigo-50/40 rounded-xl flex items-start justify-between gap-3 text-xs border border-gray-200/80 hover:border-indigo-200 transition block">
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-gray-900 text-sm">
                                        {{ trim(($h->vehicle?->brand ?? '') . ' ' . ($h->vehicle?->model ?? '')) ?: 'Armada Dinas' }}
                                    </span>
                                    @if($h->vehicle?->plate_number)
                                        <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-700">
                                            {{ $h->vehicle->plate_number }}
                                        </span>
                                    @endif
                                </div>

                                <p class="text-gray-600 text-[11px]">
                                    Tujuan: <strong class="text-gray-800">{{ $h->destination }}</strong>
                                    @if($h->user?->name)
                                        <span class="text-gray-300 mx-1">&bull;</span>
                                        Pemohon: <strong class="text-gray-800">{{ $h->user->name }}</strong>
                                    @endif
                                </p>

                                <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] text-gray-500 pt-0.5">
                                    @if($h->letter_number)
                                        <span class="font-mono text-indigo-600 font-semibold">No: {{ $h->letter_number }}</span>
                                    @endif
                                    @if($historyStart)
                                        <span class="flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                            <span>
                                                {{ \Carbon\Carbon::parse($historyStart)->format('d/m/Y') }}
                                                @if($historyEnd && $historyEnd !== $historyStart)
                                                    - {{ \Carbon\Carbon::parse($historyEnd)->format('d/m/Y') }}
                                                @endif
                                            </span>
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[10px] tracking-wide border shrink-0 {{ $historyBadgeClass }}">
                                {{ $historyStatusLabel }}
                            </span>
                        </a>
                    @empty
                        <div class="p-6 text-center bg-gray-50/60 rounded-xl border border-dashed border-gray-200">
                            <p class="text-xs text-gray-400 italic">Belum ada riwayat penugasan perjalanan.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- KOLOM KANAN (1 KOLOM): RIWAYAT CUTI / IZIN SAYA --}}
            <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                        <span>Pengajuan Cuti Saya</span>
                    </h3>
                    <button type="button" @click="openCreateAttendance()" class="text-xs font-bold text-amber-600 hover:text-amber-800 flex items-center gap-1 transition">
                        <svg class="w-3.5 h-3.5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        <span>Tambah</span>
                    </button>
                </div>
                <div class="space-y-3">
                    @forelse($myAttendances as $att)
                        @php
                            $attTypeLabel = match($att->status) {
                                'cuti'       => 'Cuti Tahunan / Dinas',
                                'sakit'      => 'Sakit',
                                'izin'       => 'Izin Pribadi',
                                'service'    => 'Pendampingan Service',
                                'non_active' => 'Non-Aktif',
                                default      => ucfirst(str_replace('_', ' ', $att->status)),
                            };
                            [$procBadgeClass, $procStatusLabel] = match($att->process_status) {
                                'approved' => ['bg-emerald-100 text-emerald-800 border-emerald-200', 'Disetujui'],
                                'rejected' => ['bg-rose-100 text-rose-800 border-rose-200', 'Ditolak'],
                                default    => ['bg-amber-100 text-amber-800 border-amber-200', 'Menunggu'],
                            };
                        @endphp
                        <div class="p-3.5 bg-gray-50/80 rounded-xl border border-gray-200/80 text-xs space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-gray-900 text-xs">{{ $attTypeLabel }}</span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide border shrink-0 {{ $procBadgeClass }}">
                                    {{ $procStatusLabel }}
                                </span>
                            </div>
                            <p class="text-[11px] text-gray-500 flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-gray-400 stroke-current stroke-2 fill-none shrink-0" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                <span>{{ \Carbon\Carbon::parse($att->start_date)->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($att->end_date)->format('d/m/Y') }}</span>
                            </p>
                            @if($att->notes)
                                <p class="text-[11px] text-gray-600 italic truncate">"{{ $att->notes }}"</p>
                            @endif
                        </div>
                    @empty
                        <div class="p-6 text-center bg-gray-50/60 rounded-xl border border-dashed border-gray-200">
                            <p class="text-xs text-gray-400 italic">Belum ada pengajuan cuti/izin.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- MODAL INPUT KETIDAKHADIRAN DRIVER --}}
        <div x-show="showAttendanceModal" 
                class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4 z-[60]" 
                x-cloak>
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden border border-gray-100" 
                    @click.away="showAttendanceModal = false" 
                    @click.stop>
                
                {{-- HEADER MODAL --}}
                <div class="bg-amber-600 px-6 py-4 text-white flex justify-between items-center">
                    <h3 class="font-bold text-base flex items-center gap-2">
                        <svg class="w-5 h-5 text-white stroke-current stroke-2 fill-none" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <span>Ajukan / Catat Ketidakhadiran</span>
                    </h3>
                    <button type="button" @click="showAttendanceModal = false" aria-label="Tutup Modal" class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition">&times;</button>
                </div>

                {{-- FORM MODAL --}}
                <form action="{{ route('drivers.attendance.store') }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-4 text-xs">
                    @csrf
                    
                    {{-- ID DRIVER DENGAN DISPLAY INFO --}}
                    <input type="hidden" name="user_id" value="{{ Auth::id() }}">
                    <div class="p-3 bg-indigo-50 border border-indigo-200 rounded-xl flex items-center gap-2 text-indigo-900 font-bold">
                        <svg class="w-4 h-4 text-indigo-600 stroke-current stroke-2 fill-none" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                        <span>Pengaju: {{ Auth::user()->name }} (Driver)</span>
                    </div>

                    {{-- PILIHAN STATUS CUTI / IZIN --}}
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">Status Keterangan <span class="text-rose-500">*</span></label>
                        <select name="status" x-model="attendanceForm.status" required class="w-full rounded-xl border-gray-300 text-xs font-medium focus:ring-amber-500 focus:border-amber-500">
                            <option value="cuti">Cuti Tahunan / Dinas</option>
                            <option value="sakit">Sakit</option>
                            <option value="izin">Izin / Keperluan Pribadi</option>
                            <option value="service">Pendampingan Service Bengkel</option>
                            <option value="non_active">Non-Aktif / Resign</option>
                        </select>
                    </div>

                    {{-- RENTANG TANGGAL --}}
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">Tanggal Mulai <span class="text-rose-500">*</span></label>
                            <input type="date" name="start_date" x-model="attendanceForm.start_date" required class="w-full rounded-xl border-gray-300 text-xs font-medium focus:ring-amber-500 focus:border-amber-500">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">Tanggal Selesai <span class="text-rose-500">*</span></label>
                            <input type="date" name="end_date" x-model="attendanceForm.end_date" required class="w-full rounded-xl border-gray-300 text-xs font-medium focus:ring-amber-500 focus:border-amber-500">
                        </div>
                    </div>

                    {{-- FILE BUKTI --}}
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">Unggah Bukti / Surat Ket. (PDF/Gambar, Max 5MB)</label>
                        <input type="file" name="attachment_file" accept=".pdf,.png,.jpg,.jpeg" class="w-full text-xs text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100">
                    </div>

                    {{-- CATATAN / REASON --}}
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">Catatan / Keterangan (Opsional)</label>
                        <textarea name="notes" x-model="attendanceForm.notes" rows="2" placeholder="Tuliskan alasan izin/cuti..." class="w-full rounded-xl border-gray-300 text-xs font-medium focus:ring-amber-500 focus:border-amber-500"></textarea>
                    </div>

                    {{-- TOMBOL AKSI --}}
                    <div class="flex items-center gap-3 pt-3 border-t border-gray-100">
                        <button type="button" @click="showAttendanceModal = false" class="w-1/2 py-2.5 bg-gray-100 text-gray-700 font-bold rounded-xl hover:bg-gray-200 transition">
                            Batal
                        </button>
                        <button type="submit" class="w-1/2 py-2.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl shadow-xs transition flex items-center justify-center gap-1.5">
                            <span>Kirim Pengajuan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    {{-- SCRIPT ALPINE.JS DASHBOARD DRIVER --}}
    <script>
        function driverDashboardApp() {
            return {
                showAttendanceModal: false,
                attendanceForm: {
                    user_id: '{{ Auth::id() }}',
                    status: 'cuti',
                    start_date: '',
                    end_date: '',
                    notes: ''
                },

                openCreateAttendance() {
                    const today = new Date().toISOString().split('T')[0];
                    this.attendanceForm = {
                        user_id: '{{ Auth::id() }}',
                        status: 'cuti',
                        start_date: today,
                        end_date: today,
                        notes: ''
                    };
                    this.showAttendanceModal = true;
                }
            }
        }
    </script>
</x-app-layout>