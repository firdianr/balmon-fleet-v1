<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Statistics\DriverStatisticsService;
use App\Services\Statistics\EmployeeStatisticsService;
use App\Services\Statistics\VehicleStatisticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;


class StatisticsController extends Controller
{
    public function __construct(
        protected VehicleStatisticsService $vehicleService,
        protected DriverStatisticsService $driverService,
        protected EmployeeStatisticsService $employeeService
    ) {}

    private function resolveFilters(Request $request): array
    {
        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::now()->startOfYear();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::now()->endOfDay();

        if ($endDate->lt($startDate)) {
            $endDate = $startDate->copy()->endOfDay();
        }

        $vehicleType = $request->input('vehicle_type');
        $department  = trim((string) $request->input('department')) ?: null;

        $teamUserIds = null;
        if ($department !== null) {
            if ($department === EmployeeStatisticsService::UNASSIGNED_TEAM) {
                $teamUserIds = User::whereNull('department')
                    ->orWhere('department', '')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            } else {
                $teamUserIds = User::where('department', $department)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }
        }

        return [$startDate, $endDate, $vehicleType, $department, $teamUserIds];
    }

    public function index(Request $request)
    {
        [$startDate, $endDate, $vehicleType, $department, $teamUserIds] = $this->resolveFilters($request);

        $vehicleStats  = $this->vehicleService->getStats($startDate, $endDate, $vehicleType, $teamUserIds);
        $driverStats   = $this->driverService->getStats($startDate, $endDate, $teamUserIds);
        $employeeStats = $this->employeeService->getStats($startDate, $endDate, $department, $teamUserIds);

        // Gabungkan daftar departemen resmi + departemen unik dari database
        $dbDepartments = User::whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department')
            ->map(fn ($d) => trim($d))
            ->all();

        $departments = collect(array_merge(config('permissions.departments', []), $dbDepartments))
            ->unique()
            ->values();

        // Data manajemen hak akses khusus untuk Admin App
        $allowedRoles = AppSetting::getValue(
            'statistics_allowed_roles',
            config('permissions.statistics_allowed_roles', ['admin_app', 'admin_lap', 'approver'])
        );
        $allowedUserIds = array_map('intval', (array) AppSetting::getValue(
            'statistics_allowed_user_ids',
            config('permissions.statistics_allowed_user_ids', [])
        ));

        $manageableUsers = $request->user()?->isAdminApp()
            ? User::where('is_active', true)
                ->where('role', '!=', 'admin_app')
                ->orderBy('name')
                ->get(['id', 'name', 'nip', 'role', 'department'])
            : collect();

        return view('statistics.index', [
            'startDate'       => $startDate->format('Y-m-d'),
            'endDate'         => $endDate->format('Y-m-d'),
            'vehicleType'     => $vehicleType,
            'department'      => $department,
            'departments'     => $departments,
            'vehicleStats'    => $vehicleStats,
            'driverStats'     => $driverStats,
            'employeeStats'   => $employeeStats,
            'allowedRoles'    => $allowedRoles,
            'allowedUserIds'  => $allowedUserIds,
            'manageableUsers' => $manageableUsers,
        ]);
    }

    public function updatePermissions(Request $request)
    {
        abort_unless(
            $request->user()->role === 'admin_app',
            403,
            'Hanya Admin Aplikasi yang berhak mengubah hak akses statistik.'
        );
        
        $validated = $request->validate([
            'allowed_roles'      => ['nullable', 'array'],
            'allowed_roles.*'    => ['in:admin_app,admin_lap,approver,pegawai,driver'],
            'allowed_user_ids'   => ['nullable', 'array'],
            'allowed_user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        // Pastikan admin_app selalu terdaftar agar tidak terkunci
        $roles = collect($validated['allowed_roles'] ?? [])
            ->push('admin_app')
            ->unique()
            ->values()
            ->all();

        $userIds = collect($validated['allowed_user_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        AppSetting::setValue('statistics_allowed_roles', $roles);
        AppSetting::setValue('statistics_allowed_user_ids', $userIds);

        return back()->with('success', 'Pengaturan hak akses statistik berhasil diperbarui.');
    }

    public function exportPdf(Request $request)
    {
        [$startDate, $endDate, $vehicleType, $department, $teamUserIds] = $this->resolveFilters($request);

        $data = [
            'startDate'     => $startDate,
            'endDate'       => $endDate,
            'vehicleType'   => $vehicleType,
            'department'    => $department,
            'vehicleStats'  => $this->vehicleService->getStats($startDate, $endDate, $vehicleType, $teamUserIds),
            'driverStats'   => $this->driverService->getStats($startDate, $endDate, $teamUserIds),
            'employeeStats' => $this->employeeService->getStats($startDate, $endDate, $department, $teamUserIds),
            'generatedAt'   => now(),
        ];

        $pdf = Pdf::loadView('statistics.pdf', $data)->setPaper('a4', 'landscape');
        $filename = 'Laporan-Statistik-BalmonFleet-' . $startDate->format('Ymd') . '-' . $endDate->format('Ymd') . '.pdf';

        return $pdf->download($filename);
    }

        public function exportExcel(Request $request)
    {
        [$startDate, $endDate, $vehicleType, $department, $teamUserIds] = $this->resolveFilters($request);

        $vehicleStats  = $this->vehicleService->getStats($startDate, $endDate, $vehicleType, $teamUserIds);
        $driverStats   = $this->driverService->getStats($startDate, $endDate, $teamUserIds);
        $employeeStats = $this->employeeService->getStats($startDate, $endDate, $department, $teamUserIds);

        $periode    = $startDate->format('d/m/Y') . ' - ' . $endDate->format('d/m/Y');
        $filterInfo = 'Periode: ' . $periode
            . ' | Kategori Armada: ' . ($vehicleType ? strtoupper($vehicleType) : 'SEMUA')
            . ' | Tim / Departemen: ' . ($department ?: 'SEMUA TIM');

        $spreadsheet = new Spreadsheet();

        // Sheet 1: Statistik Kendaraan
        $vehicleRows = collect($vehicleStats['table'] ?? [])->values()->map(fn ($row, $i) => [
            $i + 1,
            (string) ($row['brand_model'] ?? '-'),
            (string) ($row['plate_number'] ?? '-'),
            strtoupper((string) ($row['type'] ?? '-')) . ' (' . (string) ($row['drivetrain'] ?? '-') . ')',
            (int) ($row['trip_count'] ?? 0),
            (int) ($row['used_days'] ?? 0),
            (float) ($row['utilization_rate'] ?? 0),
            (float) ($row['avg_hours'] ?? 0),
            (float) ($row['wash_compliance'] ?? 0),
        ])->all();

        $this->populateSheet(
            $spreadsheet->getActiveSheet(),
            'Kendaraan',
            "LAPORAN STATISTIK KENDARAAN - BALMON FLEET ({$periode})",
            $filterInfo,
            ['No', 'Kendaraan', 'Plat Nomor', 'Kategori', 'Jumlah Trip', 'Hari Pakai', 'Utilisasi (%)', 'Rata-rata Durasi (Jam)', 'Kepatuhan Cuci (%)'],
            $vehicleRows,
            [2, 3, 4],
            [5 => '#,##0', 6 => '#,##0', 7 => '0.0', 8 => '0.0', 9 => '0.0']
        );

        // Sheet 2: Statistik Driver
        $driverRows = collect($driverStats['table'] ?? [])->values()->map(fn ($row, $i) => [
            $i + 1,
            (string) ($row['name'] ?? '-'),
            ($row['nip'] ?? '') !== '' ? (string) $row['nip'] : '-',
            (int) ($row['trip_count'] ?? 0),
            (int) ($row['duty_days'] ?? 0),
            (int) ($row['absence_days'] ?? 0),
            (float) ($row['availability_rate'] ?? 0),
            (float) ($row['on_time_rate'] ?? 0),
            (float) ($row['checklist_rate'] ?? 0),
        ])->all();

        $this->populateSheet(
            $spreadsheet->createSheet(),
            'Driver',
            "LAPORAN STATISTIK DRIVER - BALMON FLEET ({$periode})",
            $filterInfo,
            ['No', 'Nama Driver', 'NIP', 'Jumlah Trip', 'Hari Dinas', 'Hari Absen', 'Ketersediaan (%)', 'Tepat Waktu (%)', 'Kelengkapan Checklist (%)'],
            $driverRows,
            [2, 3], // NIP wajib dipaksa teks agar 18 digit tidak menjadi notasi ilmiah (E+17)
            [4 => '#,##0', 5 => '#,##0', 6 => '#,##0', 7 => '0.0', 8 => '0.0', 9 => '0.0']
        );

        // Sheet 3: Statistik Per Tim / Departemen
        $teamRows = collect($employeeStats['teams'] ?? [])->values()->map(fn ($teamRow, $i) => [
            $i + 1,
            (string) ($teamRow['department'] ?? '-'),
            (int) ($teamRow['member_count'] ?? 0),
            (int) ($teamRow['as_requester'] ?? 0),
            (int) ($teamRow['as_participant'] ?? 0),
            (int) ($teamRow['total_activity'] ?? 0),
            (int) ($teamRow['completed'] ?? 0),
            (int) ($teamRow['canceled'] ?? 0),
        ])->all();

        $this->populateSheet(
            $spreadsheet->createSheet(),
            'Tim & Departemen',
            "LAPORAN STATISTIK PER TIM / DEPARTEMEN ({$periode})",
            $filterInfo,
            ['No', 'Tim / Departemen', 'Personel Aktif', 'Pemohon Utama', 'Anggota Tim', 'Total Keterlibatan', 'Selesai', 'Batal / Ditolak'],
            $teamRows,
            [2],
            [3 => '#,##0', 4 => '#,##0', 5 => '#,##0', 6 => '#,##0', 7 => '#,##0', 8 => '#,##0']
        );

        // Sheet 4: Statistik Pegawai
        $employeeRows = collect($employeeStats['table'] ?? [])->values()->map(fn ($row, $i) => [
            $i + 1,
            (string) ($row['name'] ?? '-') . (!($row['is_active'] ?? true) ? ' (Nonaktif)' : ''),
            ($row['department'] ?? '') !== '' ? (string) $row['department'] : '-',
            ($row['jabatan'] ?? '') !== '' ? (string) $row['jabatan'] : '-',
            (int) ($row['as_requester'] ?? 0),
            (int) ($row['as_participant'] ?? 0),
            (int) ($row['total_activity'] ?? 0),
            (int) ($row['completed'] ?? 0),
            (int) ($row['canceled'] ?? 0),
        ])->all();

        $this->populateSheet(
            $spreadsheet->createSheet(),
            'Pegawai',
            "LAPORAN STATISTIK PEGAWAI - BALMON FLEET ({$periode})",
            $filterInfo,
            ['No', 'Nama Pegawai', 'Tim / Departemen', 'Jabatan', 'Sebagai Pemohon', 'Anggota Tim', 'Total Keterlibatan', 'Selesai', 'Batal / Ditolak'],
            $employeeRows,
            [2, 3, 4],
            [5 => '#,##0', 6 => '#,##0', 7 => '#,##0', 8 => '#,##0', 9 => '#,##0']
        );

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'Laporan-Statistik-BalmonFleet-' . $startDate->format('Ymd') . '-' . $endDate->format('Ymd') . '.xlsx';
        $tmpFile  = tempnam(sys_get_temp_dir(), 'balmon_xlsx_');

        if ($tmpFile === false) {
            throw new \RuntimeException('Gagal membuat berkas sementara untuk ekspor Excel.');
        }

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->save($tmpFile);
        } catch (\Throwable $e) {
            @unlink($tmpFile);
            throw $e;
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }

        return response()->download($tmpFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function populateSheet(
        Worksheet $sheet,
        string $sheetTitle,
        string $heading,
        string $filterInfo,
        array $headers,
        array $rows,
        array $textColumns = [],
        array $numberFormats = []
    ): void {
        $sheet->setTitle($sheetTitle);
        $colCount = count($headers);
        $lastCol  = Coordinate::stringFromColumnIndex($colCount);

        // Baris 1: Judul
        $sheet->setCellValue('A1', $heading);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '1E3A8A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        // Baris 2: Info filter
        $sheet->setCellValue('A2', $filterInfo);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle("A2:{$lastCol}2")->applyFromArray([
            'font'      => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);

        // Baris 3: Spasi
        $sheet->getRowDimension(3)->setRowHeight(8);

        // Baris 4: Header tabel
        foreach ($headers as $idx => $label) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}4", $label);
        }

        $sheet->getStyle("A4:{$lastCol}4")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet->getRowDimension(4)->setRowHeight(26);

        // Baris 5+: Data
        $rowNum = 5;
        if (empty($rows)) {
            $sheet->setCellValue("A{$rowNum}", 'Tidak ada data pada periode/filter yang dipilih.');
            $sheet->mergeCells("A{$rowNum}:{$lastCol}{$rowNum}");
            $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
                'font'      => ['italic' => true, 'color' => ['rgb' => '64748B']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                ],
            ]);
            $sheet->getRowDimension($rowNum)->setRowHeight(22);
        } else {
            foreach ($rows as $rowValues) {
                foreach ($rowValues as $idx => $value) {
                    $colNum = $idx + 1;
                    $cell   = Coordinate::stringFromColumnIndex($colNum) . $rowNum;

                    if (in_array($colNum, $textColumns, true) || is_string($value)) {
                        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                    } else {
                        $sheet->setCellValue($cell, $value);
                    }
                }
                $rowNum++;
            }

            $lastDataRow = $rowNum - 1;
            $sheet->getStyle("A5:{$lastCol}{$lastDataRow}")->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                ],
            ]);

            // Zebra striping tipis pada baris genap data
            for ($r = 6; $r <= $lastDataRow; $r += 2) {
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F8FAFC');
            }

            // Rata tengah untuk kolom No
            $sheet->getStyle("A5:A{$lastDataRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Terapkan format angka & rata kanan pada kolom numerik
            foreach ($numberFormats as $colNum => $formatCode) {
                $col = Coordinate::stringFromColumnIndex($colNum);
                $sheet->getStyle("{$col}5:{$col}{$lastDataRow}")
                    ->getNumberFormat()
                    ->setFormatCode($formatCode);
                $sheet->getStyle("{$col}5:{$col}{$lastDataRow}")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }

            $sheet->setAutoFilter("A4:{$lastCol}{$lastDataRow}");
        }

        // Freeze baris header & sesuaikan lebar kolom otomatis
        $sheet->freezePane('A5');
        for ($i = 1; $i <= $colCount; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
    }
}