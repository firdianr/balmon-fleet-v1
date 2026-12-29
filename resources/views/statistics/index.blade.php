<x-app-layout title="Statistik & Laporan">
    <div class="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6"
         x-data="statisticsDashboard({
             vehicle: @js($vehicleStats),
             driver: @js($driverStats),
             employee: @js($employeeStats)
         })"
         x-init="initCharts()">

        {{-- HEADER & FILTER GLOBAL --}}
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-2xs space-y-4">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <h1 class="text-lg font-bold text-gray-900">Statistik & Analisis Operasional</h1>
                    <p class="text-xs text-gray-500">Rekapitulasi kinerja armada, beban tugas pengemudi, serta aktivitas tim dan pegawai.</p>
                </div>

                {{-- TOMBOL PENGATURAN AKSES (ADMIN APP) & EXPORT --}}
                <div class="flex flex-wrap items-center gap-2">
                    @can('admin_app')
                        <button type="button" @click="showAccessModal = true"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                            Atur Hak Akses
                        </button>
                    @endcan

                    <a href="{{ route('statistics.export.excel', request()->query()) }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Export Excel
                    </a>
                    <a href="{{ route('statistics.export.pdf', request()->query()) }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                        Export PDF
                    </a>
                </div>
            </div>

            {{-- FORM FILTER PERIODE, KATEGORI ARMADA, & TIM --}}
            <form method="GET" action="{{ route('statistics.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-3 border-t border-gray-100">
                <div>
                    <label for="filter_start_date" class="block text-[11px] font-bold text-gray-600 mb-1">Tanggal Mulai</label>
                    <input type="date" id="filter_start_date" name="start_date" value="{{ $startDate }}"
                           class="w-full rounded-xl border-gray-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                </div>
                <div>
                    <label for="filter_end_date" class="block text-[11px] font-bold text-gray-600 mb-1">Tanggal Akhir</label>
                    <input type="date" id="filter_end_date" name="end_date" value="{{ $endDate }}"
                           class="w-full rounded-xl border-gray-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                </div>
                <div>
                    <label for="filter_vehicle_type" class="block text-[11px] font-bold text-gray-600 mb-1">Kategori Armada</label>
                    <select id="filter_vehicle_type" name="vehicle_type" class="w-full rounded-xl border-gray-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Semua Kategori</option>
                        <option value="operational" @selected($vehicleType === 'operational')>Operational</option>
                        <option value="monitoring" @selected($vehicleType === 'monitoring')>Monitoring</option>
                    </select>
                </div>
                <div>
                    <label for="filter_department" class="block text-[11px] font-bold text-gray-600 mb-1">Tim / Departemen</label>
                    <select id="filter_department" name="department" class="w-full rounded-xl border-gray-300 text-xs font-semibold focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Semua Tim</option>
                        @foreach($departments as $deptOption)
                            <option value="{{ $deptOption }}" @selected($department === $deptOption)>
                                {{ $deptOption }}
                            </option>
                        @endforeach
                        <option value="{{ \App\Services\Statistics\EmployeeStatisticsService::UNASSIGNED_TEAM }}"
                                @selected($department === \App\Services\Statistics\EmployeeStatisticsService::UNASSIGNED_TEAM)>
                            {{ \App\Services\Statistics\EmployeeStatisticsService::UNASSIGNED_TEAM }}
                        </option>
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit" class="flex-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition">
                        Terapkan
                    </button>
                    <a href="{{ route('statistics.index') }}" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-xl transition">
                        Reset
                    </a>
                </div>
            </form>
        </div>

        {{-- NAVIGASI 3 TAB OBJEK --}}
        <div class="flex flex-wrap gap-2 bg-white p-1.5 rounded-2xl border border-gray-200 w-fit">
            <button type="button" @click="switchTab('vehicle')"
                    :class="activeTab === 'vehicle' ? 'bg-indigo-600 text-white shadow-xs' : 'text-gray-600 hover:bg-gray-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition">
                1. Statistik Kendaraan
            </button>
            <button type="button" @click="switchTab('driver')"
                    :class="activeTab === 'driver' ? 'bg-indigo-600 text-white shadow-xs' : 'text-gray-600 hover:bg-gray-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition">
                2. Statistik Driver
            </button>
            <button type="button" @click="switchTab('employee')"
                    :class="activeTab === 'employee' ? 'bg-indigo-600 text-white shadow-xs' : 'text-gray-600 hover:bg-gray-100'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition">
                3. Statistik Pegawai & Tim
            </button>
        </div>

        {{-- ============================================================== --}}
        {{-- TAB 1: STATISTIK KENDARAAN                                     --}}
        {{-- ============================================================== --}}
        <div x-show="activeTab === 'vehicle'" class="space-y-6">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Total Unit Armada</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $vehicleStats['kpi']['total_units'] }}</p>
                    <p class="text-[11px] text-emerald-600 font-semibold mt-1">{{ $vehicleStats['kpi']['available_units'] }} Tersedia • {{ $vehicleStats['kpi']['maintenance_units'] }} Maintenance</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Total Perjalanan</p>
                    <p class="text-2xl font-extrabold text-indigo-600 mt-1">{{ $vehicleStats['kpi']['total_trips'] }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">Transaksi valid pada filter ini</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Rata-rata Utilisasi</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $vehicleStats['kpi']['avg_utilization'] }}%</p>
                    <p class="text-[11px] text-gray-500 mt-1">Rasio hari pakai vs hari periode</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Sedang Dipakai</p>
                    <p class="text-2xl font-extrabold text-amber-600 mt-1">{{ $vehicleStats['kpi']['borrowed_units'] }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">Status aktif saat ini</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-gray-200">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-4">Frekuensi Trip & Hari Pemakaian per Unit</h3>
                    <div class="h-72"><canvas id="vehicleUsageChart"></canvas></div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-4">Distribusi Sisa BBM Akhir</h3>
                    <div class="h-72"><canvas id="vehicleFuelChart"></canvas></div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider">Rekapitulasi Utilisasi & Kepatuhan Armada</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs">
                        <thead class="bg-gray-50 text-gray-600 font-bold">
                            <tr>
                                <th class="px-4 py-3 text-left">Kendaraan</th>
                                <th class="px-4 py-3 text-center">Kategori / Penggerak</th>
                                <th class="px-4 py-3 text-center">Jumlah Trip</th>
                                <th class="px-4 py-3 text-center">Total Hari Pakai</th>
                                <th class="px-4 py-3 text-center">Utilisasi</th>
                                <th class="px-4 py-3 text-center">Rata-rata Durasi</th>
                                <th class="px-4 py-3 text-center">Kepatuhan Cuci Multi-Hari</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($vehicleStats['table'] as $row)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-bold text-gray-900">{{ $row['brand_model'] }} <span class="text-gray-500 font-normal">({{ $row['plate_number'] }})</span></td>
                                    <td class="px-4 py-3 text-center uppercase">{{ $row['type'] }} • {{ $row['drivetrain'] }}</td>
                                    <td class="px-4 py-3 text-center font-bold text-indigo-600">{{ $row['trip_count'] }}</td>
                                    <td class="px-4 py-3 text-center">{{ $row['used_days'] }} hari</td>
                                    <td class="px-4 py-3 text-center font-semibold">{{ $row['utilization_rate'] }}%</td>
                                    <td class="px-4 py-3 text-center">{{ $row['avg_hours'] }} jam</td>
                                    <td class="px-4 py-3 text-center">{{ $row['wash_compliance'] }}% ({{ $row['multi_day_trips'] }} trip)</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Tidak ada data kendaraan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ============================================================== --}}
        {{-- TAB 2: STATISTIK DRIVER                                        --}}
        {{-- ============================================================== --}}
        <div x-show="activeTab === 'driver'" x-cloak class="space-y-6">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Total Driver Aktif</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $driverStats['kpi']['total_drivers'] }}</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Rata-rata Trip / Driver</p>
                    <p class="text-2xl font-extrabold text-indigo-600 mt-1">{{ $driverStats['kpi']['avg_trips_driver'] }}</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Rasio Ketersediaan</p>
                    <p class="text-2xl font-extrabold text-emerald-600 mt-1">{{ $driverStats['kpi']['avg_availability'] }}%</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Kepulangan Tepat Waktu</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $driverStats['kpi']['avg_on_time_rate'] }}%</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white p-5 rounded-2xl border border-gray-200">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-4">Beban Penugasan (Trip vs Hari Dinas)</h3>
                    <div class="h-72"><canvas id="driverWorkloadChart"></canvas></div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-4">Rekap Hari Ketidakhadiran (Cuti, Sakit, Izin)</h3>
                    <div class="h-72"><canvas id="driverAbsenceChart"></canvas></div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider">Evaluasi Kinerja & Kedisiplinan Driver</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs">
                        <thead class="bg-gray-50 text-gray-600 font-bold">
                            <tr>
                                <th class="px-4 py-3 text-left">Nama Driver</th>
                                <th class="px-4 py-3 text-center">Total Trip</th>
                                <th class="px-4 py-3 text-center">Hari Dinas</th>
                                <th class="px-4 py-3 text-center">Hari Absen</th>
                                <th class="px-4 py-3 text-center">Ketersediaan</th>
                                <th class="px-4 py-3 text-center">Tepat Waktu</th>
                                <th class="px-4 py-3 text-center">Kelengkapan Checklist</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($driverStats['table'] as $row)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-bold text-gray-900">{{ $row['name'] }}</td>
                                    <td class="px-4 py-3 text-center font-bold text-indigo-600">{{ $row['trip_count'] }}</td>
                                    <td class="px-4 py-3 text-center">{{ $row['duty_days'] }} hari</td>
                                    <td class="px-4 py-3 text-center">{{ $row['absence_days'] }} hari</td>
                                    <td class="px-4 py-3 text-center font-semibold text-emerald-700">{{ $row['availability_rate'] }}%</td>
                                    <td class="px-4 py-3 text-center">{{ $row['on_time_rate'] }}%</td>
                                    <td class="px-4 py-3 text-center">{{ $row['checklist_rate'] }}%</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Tidak ada data driver.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ============================================================== --}}
        {{-- TAB 3: STATISTIK PEGAWAI & TIM                                 --}}
        {{-- ============================================================== --}}
        <div x-show="activeTab === 'employee'" x-cloak class="space-y-6">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Total Permohonan</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $employeeStats['kpi']['total_requests'] }}</p>
                    <p class="text-[11px] text-emerald-600 font-semibold mt-1">{{ $employeeStats['kpi']['completed_trips'] }} Selesai</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Konversi Draft ke Booking</p>
                    <p class="text-2xl font-extrabold text-indigo-600 mt-1">{{ $employeeStats['kpi']['draft_conversion_rate'] }}%</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Rasio Batal / Ditolak</p>
                    <p class="text-2xl font-extrabold text-rose-600 mt-1">{{ $employeeStats['kpi']['cancel_reject_rate'] }}%</p>
                </div>
                <div class="bg-white p-4 rounded-2xl border border-gray-200">
                    <p class="text-[11px] font-bold text-gray-400 uppercase">Rata-rata Waktu Approval</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $employeeStats['kpi']['avg_approval_hours'] }} jam</p>
                </div>
            </div>

            {{-- GRAFIK & TABEL PER TIM (DEPARTEMEN) --}}
            <div class="bg-white p-5 rounded-2xl border border-gray-200 space-y-4">
                <div>
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider">Aktivitas Perjalanan Dinas per Tim / Departemen</h3>
                    <p class="text-[11px] text-gray-500">Menghitung keterlibatan personel tim baik sebagai Pemohon Utama maupun sebagai Anggota Tim (Partisipan).</p>
                </div>
                <div class="h-72"><canvas id="teamComparisonChart"></canvas></div>

                <div class="overflow-x-auto pt-2 border-t border-gray-100">
                    <table class="min-w-full divide-y divide-gray-200 text-xs">
                        <thead class="bg-gray-50 text-gray-600 font-bold">
                            <tr>
                                <th class="px-4 py-3 text-left">Tim / Departemen</th>
                                <th class="px-4 py-3 text-center">Personel Aktif</th>
                                <th class="px-4 py-3 text-center">Pemohon Utama</th>
                                <th class="px-4 py-3 text-center">Anggota Tim</th>
                                <th class="px-4 py-3 text-center">Total Keterlibatan</th>
                                <th class="px-4 py-3 text-center">Trip Selesai</th>
                                <th class="px-4 py-3 text-center">Batal / Ditolak</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($employeeStats['teams'] as $teamRow)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-bold text-gray-900 max-w-md">{{ $teamRow['department'] }}</td>
                                    <td class="px-4 py-3 text-center text-gray-600">{{ $teamRow['member_count'] }}</td>
                                    <td class="px-4 py-3 text-center font-semibold text-indigo-600">{{ $teamRow['as_requester'] }}</td>
                                    <td class="px-4 py-3 text-center font-semibold text-sky-600">{{ $teamRow['as_participant'] }}</td>
                                    <td class="px-4 py-3 text-center font-extrabold text-gray-900">{{ $teamRow['total_activity'] }}</td>
                                    <td class="px-4 py-3 text-center text-emerald-700">{{ $teamRow['completed'] }}</td>
                                    <td class="px-4 py-3 text-center text-rose-600">{{ $teamRow['canceled'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Tidak ada data tim.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- GRAFIK TREN & TOP 10 PEGAWAI --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white p-5 rounded-2xl border border-gray-200">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-4">Tren Perjalanan Dinas Bulanan</h3>
                    <div class="h-72"><canvas id="employeeTrendChart"></canvas></div>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-gray-200">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-4">Top 10 Pegawai (Pemohon vs Anggota Tim)</h3>
                    <div class="h-72"><canvas id="employeeTopChart"></canvas></div>
                </div>
            </div>

            {{-- TABEL REKAP PER NAMA PEGAWAI --}}
            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="text-xs font-bold text-gray-800 uppercase tracking-wider">Rekap Mobilitas per Nama Pegawai</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs">
                        <thead class="bg-gray-50 text-gray-600 font-bold">
                            <tr>
                                <th class="px-4 py-3 text-left">Nama Pegawai</th>
                                <th class="px-4 py-3 text-left">Tim / Departemen</th>
                                <th class="px-4 py-3 text-left">Jabatan</th>
                                <th class="px-4 py-3 text-center">Sebagai Pemohon</th>
                                <th class="px-4 py-3 text-center">Ikut Tim (Partisipan)</th>
                                <th class="px-4 py-3 text-center">Total Keterlibatan</th>
                                <th class="px-4 py-3 text-center">Selesai</th>
                                <th class="px-4 py-3 text-center">Batal / Ditolak</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($employeeStats['table'] as $row)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-bold text-gray-900 whitespace-nowrap">
                                        {{ $row['name'] }}
                                        @if(!($row['is_active'] ?? true))
                                            <span class="ml-1.5 inline-flex items-center px-1.5 py-0.5 text-[10px] font-bold rounded bg-gray-100 text-gray-500 border border-gray-200">
                                                Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 max-w-xs">{{ $row['department'] }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $row['jabatan'] }}</td>
                                    <td class="px-4 py-3 text-center font-semibold text-indigo-600">{{ $row['as_requester'] }}</td>
                                    <td class="px-4 py-3 text-center">{{ $row['as_participant'] }}</td>
                                    <td class="px-4 py-3 text-center font-bold">{{ $row['total_activity'] }}</td>
                                    <td class="px-4 py-3 text-center text-emerald-700">{{ $row['completed'] }}</td>
                                    <td class="px-4 py-3 text-center text-rose-600">{{ $row['canceled'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Belum ada aktivitas perjalanan dinas pada filter ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ============================================================== --}}
        {{-- MODAL PENGATURAN HAK AKSES STATISTIK (KHUSUS ADMIN APP)         --}}
        {{-- ============================================================== --}}
        @can('admin_app')
            <div x-show="showAccessModal" x-cloak
                 class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
                <div @click.outside="showAccessModal = false"
                     class="bg-white rounded-2xl border border-gray-200 shadow-xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">Pengaturan Hak Akses Data Statistik</h3>
                            <p class="text-xs text-gray-500">Pilih role maupun pegawai tertentu yang diizinkan melihat halaman statistik.</p>
                        </div>
                        <button type="button" @click="showAccessModal = false" aria-label="Tutup modal hak akses" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('admin_app.statistics_permissions.update') }}" class="flex-1 overflow-y-auto p-6 space-y-5">
                        @csrf

                        {{-- 1. HAK AKSES BERDASARKAN ROLE --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-800 uppercase tracking-wider mb-2">1. Berdasarkan Role Pengguna</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                @php
                                    $roleOptions = [
                                        'admin_app' => 'Admin Aplikasi (Wajib Aktif)',
                                        'admin_lap' => 'Admin Lapangan',
                                        'approver'  => 'Approver / Kepala Kantor',
                                        'pegawai'   => 'Pegawai',
                                        'driver'    => 'Driver / Pengemudi',
                                    ];
                                @endphp
                                @foreach($roleOptions as $roleKey => $roleLabel)
                                    <label class="flex items-center gap-2.5 p-2.5 rounded-xl border border-gray-200 hover:bg-gray-50 cursor-pointer">
                                        <input type="checkbox"
                                               name="allowed_roles[]"
                                               value="{{ $roleKey }}"
                                               @checked($roleKey === 'admin_app' || in_array($roleKey, $allowedRoles, true))
                                               @disabled($roleKey === 'admin_app')
                                               class="rounded text-indigo-600 focus:ring-indigo-500">
                                        <span class="text-xs font-semibold text-gray-800">{{ $roleLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- 2. HAK AKSES KHUSUS PER PEGAWAI / USER --}}
                        <div class="space-y-2">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <label for="access_user_search" class="block text-xs font-bold text-gray-800 uppercase tracking-wider">2. Akses Khusus per Pegawai / User</label>
                                <input type="text" id="access_user_search" x-model="userSearch" placeholder="Cari nama, NIP, atau tim..."
                                    class="rounded-xl border-gray-300 text-xs px-3 py-1.5 w-full sm:w-64 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <p class="text-[11px] text-gray-500">Pegawai yang dicentang di bawah ini tetap dapat mengakses statistik meskipun rolenya tidak dicentang di atas.</p>

                            <div class="border border-gray-200 rounded-xl divide-y divide-gray-100 max-h-60 overflow-y-auto">
                                @foreach($manageableUsers as $u)
                                    @php
                                        $searchIndex = strtolower($u->name . ' ' . ($u->nip ?? '') . ' ' . ($u->department ?? '') . ' ' . $u->role);
                                    @endphp
                                    <label x-show="!userSearch || @js($searchIndex).includes(userSearch.toLowerCase())"
                                           class="flex items-start gap-3 p-3 hover:bg-gray-50 cursor-pointer">
                                        <input type="checkbox"
                                               name="allowed_user_ids[]"
                                               value="{{ $u->id }}"
                                               @checked(in_array((int) $u->id, $allowedUserIds, true))
                                               class="mt-0.5 rounded text-indigo-600 focus:ring-indigo-500">
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-bold text-gray-900">{{ $u->name }}</span>
                                                <span class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-gray-100 text-gray-600 uppercase">{{ $u->role }}</span>
                                            </div>
                                            <p class="text-[11px] text-gray-500 truncate">{{ $u->department ?: 'Tanpa Tim' }}</p>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="pt-4 border-t border-gray-100 flex justify-end gap-2">
                            <button type="button" @click="showAccessModal = false"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
                                Batal
                            </button>
                            <button type="submit"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-indigo-600 text-white hover:bg-indigo-700 transition">
                                Simpan Hak Akses
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endcan
    </div>

    <script>
        function statisticsDashboard(payload) {
            return {
                activeTab: 'vehicle',
                showAccessModal: false,
                userSearch: '',
                charts: {},

                wrapLabel(text, maxLen = 34) {
                    const str = String(text ?? '');
                    if (!str || str.length <= maxLen) return str;
                    const words = str.split(' ');
                    const lines = [];
                    let current = '';
                    for (const w of words) {
                        if ((current + ' ' + w).trim().length > maxLen) {
                            if (current) lines.push(current.trim());
                            current = w;
                        } else {
                            current = (current + ' ' + w).trim();
                        }
                    }
                    if (current) lines.push(current.trim());
                    return lines;
                },

                initCharts() {
                    const start = () => {
                        if (!window.Chart) {
                            setTimeout(start, 50);
                            return;
                        }
                        this.renderVehicleCharts();
                    };
                    start();
                },

                switchTab(tab) {
                    this.activeTab = tab;
                    this.$nextTick(() => {
                        if (!window.Chart) return;
                        if (tab === 'vehicle') this.renderVehicleCharts();
                        if (tab === 'driver') this.renderDriverCharts();
                        if (tab === 'employee') this.renderEmployeeCharts();
                    });
                },

                renderVehicleCharts() {
                    if (!this.charts.vUsage) {
                        this.charts.vUsage = new Chart(document.getElementById('vehicleUsageChart'), {
                            type: 'bar',
                            data: {
                                labels: payload.vehicle.charts.usage_labels,
                                datasets: [
                                    { label: 'Jumlah Trip', data: payload.vehicle.charts.usage_trips, backgroundColor: '#4f46e5', borderRadius: 6 },
                                    { label: 'Total Hari Pakai', data: payload.vehicle.charts.usage_days, backgroundColor: '#93c5fd', borderRadius: 6 }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                            }
                        });
                    }

                    if (!this.charts.vFuel) {
                        const fuelObj = payload.vehicle.charts.end_fuel_distribution || {};
                        const hasFuel = Object.keys(fuelObj).length > 0;
                        this.charts.vFuel = new Chart(document.getElementById('vehicleFuelChart'), {
                            type: 'doughnut',
                            data: {
                                labels: hasFuel ? Object.keys(fuelObj) : ['Belum Ada Data'],
                                datasets: [{
                                    data: hasFuel ? Object.values(fuelObj) : [1],
                                    backgroundColor: hasFuel ? ['#10b981', '#3b82f6', '#f59e0b', '#ef4444', '#6b7280'] : ['#e5e7eb']
                                }]
                            },
                            options: { responsive: true, maintainAspectRatio: false }
                        });
                    }
                },

                renderDriverCharts() {
                    if (!this.charts.dWork) {
                        this.charts.dWork = new Chart(document.getElementById('driverWorkloadChart'), {
                            type: 'bar',
                            data: {
                                labels: payload.driver.charts.driver_names,
                                datasets: [
                                    { label: 'Jumlah Trip', data: payload.driver.charts.driver_trips, backgroundColor: '#4f46e5', borderRadius: 6 },
                                    { label: 'Hari Dinas', data: payload.driver.charts.driver_days, backgroundColor: '#10b981', borderRadius: 6 }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                            }
                        });
                    }

                    if (!this.charts.dAbs) {
                        this.charts.dAbs = new Chart(document.getElementById('driverAbsenceChart'), {
                            type: 'bar',
                            data: {
                                labels: payload.driver.charts.driver_names,
                                datasets: [
                                    { label: 'Cuti', data: payload.driver.charts.absence_cuti, backgroundColor: '#f59e0b' },
                                    { label: 'Sakit', data: payload.driver.charts.absence_sakit, backgroundColor: '#ef4444' },
                                    { label: 'Izin', data: payload.driver.charts.absence_izin, backgroundColor: '#6366f1' }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: {
                                    x: { stacked: true },
                                    y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } }
                                }
                            }
                        });
                    }
                },

                renderEmployeeCharts() {
                    if (!this.charts.eTeam) {
                        const wrappedTeamLabels = (payload.employee.charts.team_labels || []).map(l => this.wrapLabel(l, 34));
                        this.charts.eTeam = new Chart(document.getElementById('teamComparisonChart'), {
                            type: 'bar',
                            data: {
                                labels: wrappedTeamLabels,
                                datasets: [
                                    { label: 'Pemohon Utama', data: payload.employee.charts.team_requester, backgroundColor: '#4f46e5', borderRadius: 4 },
                                    { label: 'Anggota Tim (Partisipan)', data: payload.employee.charts.team_participant, backgroundColor: '#0ea5e9', borderRadius: 4 }
                                ]
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: {
                                    x: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
                                    y: { stacked: true }
                                }
                            }
                        });
                    }

                    if (!this.charts.eTrend) {
                        this.charts.eTrend = new Chart(document.getElementById('employeeTrendChart'), {
                            type: 'line',
                            data: {
                                labels: payload.employee.charts.month_labels,
                                datasets: [
                                    { label: 'Total Pengajuan', data: payload.employee.charts.monthly_total, borderColor: '#4f46e5', tension: 0.3 },
                                    { label: 'Selesai', data: payload.employee.charts.monthly_completed, borderColor: '#10b981', tension: 0.3 },
                                    { label: 'Batal/Ditolak', data: payload.employee.charts.monthly_canceled, borderColor: '#ef4444', tension: 0.3 }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                            }
                        });
                    }

                    if (!this.charts.eTop) {
                        this.charts.eTop = new Chart(document.getElementById('employeeTopChart'), {
                            type: 'bar',
                            data: {
                                labels: payload.employee.charts.top_emp_names,
                                datasets: [
                                    { label: 'Pemohon Utama', data: payload.employee.charts.top_emp_requester, backgroundColor: '#4f46e5' },
                                    { label: 'Anggota Tim', data: payload.employee.charts.top_emp_team, backgroundColor: '#38bdf8' }
                                ]
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true,
                                maintainAspectRatio: false,
                                scales: {
                                    x: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
                                    y: { stacked: true }
                                }
                            }
                        });
                    }
                }
            }
        }
    </script>
</x-app-layout>