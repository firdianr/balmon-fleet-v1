<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">
<head><meta charset="utf-8"></head>
<body>
    <h3>LAPORAN STATISTIK BALMON FLEET ({{ $startDate->format('d/m/Y') }} - {{ $endDate->format('d/m/Y') }})</h3>
    <p>
        Kategori Armada: <strong>{{ $vehicleType ? strtoupper($vehicleType) : 'SEMUA' }}</strong> |
        Tim / Departemen: <strong>{{ $department ?: 'SEMUA TIM' }}</strong>
    </p>

    <h4>1. STATISTIK KENDARAAN</h4>
    <table border="1">
        <tr>
            <th>No</th><th>Kendaraan</th><th>Plat Nomor</th><th>Kategori</th><th>Jumlah Trip</th><th>Hari Pakai</th><th>Utilisasi (%)</th><th>Rata-rata Durasi (Jam)</th><th>Kepatuhan Cuci (%)</th>
        </tr>
        @foreach($vehicleStats['table'] as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $row['brand_model'] }}</td><td>{{ $row['plate_number'] }}</td>
                <td>{{ strtoupper($row['type']) }} ({{ $row['drivetrain'] }})</td><td>{{ $row['trip_count'] }}</td>
                <td>{{ $row['used_days'] }}</td><td>{{ $row['utilization_rate'] }}</td><td>{{ $row['avg_hours'] }}</td><td>{{ $row['wash_compliance'] }}</td>
            </tr>
        @endforeach
    </table>

    <br>
    <h4>2. STATISTIK DRIVER</h4>
    <table border="1">
        <tr>
            <th>No</th><th>Nama Driver</th><th>NIP</th><th>Jumlah Trip</th><th>Hari Dinas</th><th>Hari Absen</th><th>Ketersediaan (%)</th><th>Tepat Waktu (%)</th><th>Kelengkapan Checklist (%)</th>
        </tr>
        @foreach($driverStats['table'] as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $row['name'] }}</td><td>{{ $row['nip'] }}</td>
                <td>{{ $row['trip_count'] }}</td><td>{{ $row['duty_days'] }}</td><td>{{ $row['absence_days'] }}</td>
                <td>{{ $row['availability_rate'] }}</td><td>{{ $row['on_time_rate'] }}</td><td>{{ $row['checklist_rate'] }}</td>
            </tr>
        @endforeach
    </table>

    <br>
    <h4>3. STATISTIK PER TIM / DEPARTEMEN</h4>
    <table border="1">
        <tr>
            <th>No</th><th>Tim / Departemen</th><th>Personel Aktif</th><th>Pemohon Utama</th><th>Anggota Tim</th><th>Total Keterlibatan</th><th>Selesai</th><th>Batal / Ditolak</th>
        </tr>
        @foreach($employeeStats['teams'] as $i => $teamRow)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $teamRow['department'] }}</td><td>{{ $teamRow['member_count'] }}</td>
                <td>{{ $teamRow['as_requester'] }}</td><td>{{ $teamRow['as_participant'] }}</td><td>{{ $teamRow['total_activity'] }}</td>
                <td>{{ $teamRow['completed'] }}</td><td>{{ $teamRow['canceled'] }}</td>
            </tr>
        @endforeach
    </table>

    <br>
    <h4>4. STATISTIK PEGAWAI</h4>
    <table border="1">
        <tr>
            <th>No</th><th>Nama Pegawai</th><th>Tim / Departemen</th><th>Jabatan</th><th>Sebagai Pemohon</th><th>Anggota Tim</th><th>Total Keterlibatan</th><th>Selesai</th><th>Batal / Ditolak</th>
        </tr>
        @foreach($employeeStats['table'] as $i => $row)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $row['name'] }}{{ !($row['is_active'] ?? true) ? ' (Nonaktif)' : '' }}</td><td>{{ $row['department'] ?? '-' }}</td><td>{{ $row['jabatan'] }}</td>
                <td>{{ $row['as_requester'] }}</td><td>{{ $row['as_participant'] }}</td><td>{{ $row['total_activity'] }}</td>
                <td>{{ $row['completed'] }}</td><td>{{ $row['canceled'] }}</td>
            </tr>
        @endforeach
    </table>
</body>
</html>