<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Statistik Balmon Fleet</title>
    <style>
        body { font-family: sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 15px; margin-bottom: 2px; }
        h2 { font-size: 12px; margin-top: 16px; margin-bottom: 6px; color: #1e3a8a; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        .meta { font-size: 9px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; }
        th { background-color: #f1f5f9; font-weight: bold; }
        .text-center { text-align: center; }
        .badge-inactive { font-size: 8px; color: #64748b; font-weight: normal; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <h1>LAPORAN STATISTIK OPERASIONAL KENDARAAN DINAS — BALMON FLEET</h1>
    <div class="meta">
        Periode: {{ $startDate->format('d/m/Y') }} s/d {{ $endDate->format('d/m/Y') }} |
        Kategori: {{ $vehicleType ? strtoupper($vehicleType) : 'SEMUA' }} |
        Tim: {{ $department ?: 'SEMUA TIM' }} |
        Dicetak: {{ $generatedAt->format('d/m/Y H:i') }} WIB
    </div>

    <h2>1. REKAPITULASI UTILISASI ARMADA KENDARAAN</h2>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Kendaraan</th>
                <th>Plat Nomor</th>
                <th class="text-center">Kategori</th>
                <th class="text-center">Jumlah Trip</th>
                <th class="text-center">Hari Pakai</th>
                <th class="text-center">Utilisasi (%)</th>
                <th class="text-center">Rata-rata Durasi (Jam)</th>
                <th class="text-center">Kepatuhan Cuci (%)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($vehicleStats['table'] as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $row['brand_model'] }}</td>
                    <td>{{ $row['plate_number'] }}</td>
                    <td class="text-center">{{ strtoupper($row['type']) }} ({{ $row['drivetrain'] }})</td>
                    <td class="text-center">{{ $row['trip_count'] }}</td>
                    <td class="text-center">{{ $row['used_days'] }}</td>
                    <td class="text-center">{{ $row['utilization_rate'] }}%</td>
                    <td class="text-center">{{ $row['avg_hours'] }}</td>
                    <td class="text-center">{{ $row['wash_compliance'] }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="page-break"></div>
    <h2>2. REKAPITULASI BEBAN KERJA & KEDISIPLINAN DRIVER</h2>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Driver</th>
                <th>NIP</th>
                <th class="text-center">Jumlah Trip</th>
                <th class="text-center">Hari Dinas</th>
                <th class="text-center">Hari Absen</th>
                <th class="text-center">Ketersediaan (%)</th>
                <th class="text-center">Tepat Waktu (%)</th>
                <th class="text-center">Kelengkapan Checklist (%)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($driverStats['table'] as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['nip'] }}</td>
                    <td class="text-center">{{ $row['trip_count'] }}</td>
                    <td class="text-center">{{ $row['duty_days'] }}</td>
                    <td class="text-center">{{ $row['absence_days'] }}</td>
                    <td class="text-center">{{ $row['availability_rate'] }}%</td>
                    <td class="text-center">{{ $row['on_time_rate'] }}%</td>
                    <td class="text-center">{{ $row['checklist_rate'] }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>3. REKAPITULASI AKTIVITAS PER TIM / DEPARTEMEN</h2>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Tim / Departemen</th>
                <th class="text-center">Personel Aktif</th>
                <th class="text-center">Pemohon Utama</th>
                <th class="text-center">Anggota Tim</th>
                <th class="text-center">Total Keterlibatan</th>
                <th class="text-center">Selesai</th>
                <th class="text-center">Batal / Ditolak</th>
            </tr>
        </thead>
        <tbody>
            @foreach($employeeStats['teams'] as $i => $teamRow)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $teamRow['department'] }}</td>
                    <td class="text-center">{{ $teamRow['member_count'] }}</td>
                    <td class="text-center">{{ $teamRow['as_requester'] }}</td>
                    <td class="text-center">{{ $teamRow['as_participant'] }}</td>
                    <td class="text-center">{{ $teamRow['total_activity'] }}</td>
                    <td class="text-center">{{ $teamRow['completed'] }}</td>
                    <td class="text-center">{{ $teamRow['canceled'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="page-break"></div>
    <h2>4. REKAPITULASI MOBILITAS PERJALANAN DINAS PEGAWAI</h2>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Pegawai</th>
                <th>Tim / Departemen</th>
                <th>Jabatan</th>
                <th class="text-center">Sebagai Pemohon</th>
                <th class="text-center">Anggota Tim</th>
                <th class="text-center">Total Keterlibatan</th>
                <th class="text-center">Selesai</th>
                <th class="text-center">Batal / Ditolak</th>
            </tr>
        </thead>
        <tbody>
            @foreach($employeeStats['table'] as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>
                        {{ $row['name'] }}
                        @if(!($row['is_active'] ?? true))
                            <span class="badge-inactive">(Nonaktif)</span>
                        @endif
                    </td>
                    <td>{{ $row['department'] ?? '-' }}</td>
                    <td>{{ $row['jabatan'] }}</td>
                    <td class="text-center">{{ $row['as_requester'] }}</td>
                    <td class="text-center">{{ $row['as_participant'] }}</td>
                    <td class="text-center">{{ $row['total_activity'] }}</td>
                    <td class="text-center">{{ $row['completed'] }}</td>
                    <td class="text-center">{{ $row['canceled'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>