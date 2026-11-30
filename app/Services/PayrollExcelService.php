<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Payroll;
use App\Support\BprExcelExport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollExcelService
{
    public function __construct(
        private readonly DataMigrationService $migrationService
    ) {}

    /**
     * Unduh template Excel (.xlsx) Payroll resmi sesuai struktur slip PT. BPR BANDARAYA.
     */
    public function downloadTemplate(int $month, int $year): StreamedResponse
    {
        $employees = Employee::with(['branch', 'position'])
            ->where('status', 'Active')
            ->orderBy('branch_id')
            ->orderBy('nip')
            ->get();

        $periodLabel = Carbon::createFromDate($year, $month, 1)->translatedFormat('F Y');
        $filename = sprintf('Template_Import_Payroll_BPR_%04d_%02d.xlsx', $year, $month);

        $rows = [];
        foreach ($employees as $emp) {
            $basic = (float) ($emp->basic_salary ?? 0);
            $rekening = $emp->bank_bpr_account ?: ($emp->bank_account_number ?: '');

            $rows[] = [
                ['value' => $emp->nip, 'class' => 'td-nip'],
                ['value' => $emp->full_name, 'class' => 'td-bold'],
                ['value' => $emp->ptkp_status ?? 'TK/0', 'class' => 'td-center'],
                ['value' => number_format($basic, 0, '.', ''), 'class' => 'td-rp'],
                ['value' => '0', 'class' => 'td-rp'], // Tunjangan Perumahan
                ['value' => '0', 'class' => 'td-rp'], // Tunjangan Makan
                ['value' => '0', 'class' => 'td-rp'], // Tunjangan Transport
                ['value' => '0', 'class' => 'td-rp'], // Tunjangan Jabatan
                ['value' => '0', 'class' => 'td-rp'], // Tunjangan Komunikasi
                ['value' => '0', 'class' => 'td-rp'], // Tunjangan Istri
                ['value' => '0', 'class' => 'td-rp'], // Tunjangan Anak
                ['value' => '0', 'class' => 'td-rp'], // Lembur
                ['value' => '0', 'class' => 'td-rp'], // Rapel
                ['value' => '0', 'class' => 'td-rp'], // Tunj PPh psl 21
                ['value' => '0', 'class' => 'td-rp-deduct'], // JHT 2%
                ['value' => '0', 'class' => 'td-rp-deduct'], // JP 1%
                ['value' => '0', 'class' => 'td-rp-deduct'], // BPJS Kes
                ['value' => '0', 'class' => 'td-rp-deduct'], // Pinjaman
                ['value' => '0', 'class' => 'td-rp-deduct'], // Bunga Pinjaman
                ['value' => '0', 'class' => 'td-rp-deduct'], // PPh psl 21
                ['value' => number_format($basic, 0, '.', ''), 'class' => 'td-rp-highlight td-bold'],
                ['value' => $rekening, 'class' => 'td-text'],
                ['value' => '', 'class' => 'td-text'],
            ];
        }

        return BprExcelExport::stream(
            $filename,
            'Input Payroll',
            'TEMPLATE INPUT PAYROLL DARI EXCEL HR (PT. BPR BANDARAYA)',
            $periodLabel,
            [
                ['label' => 'NIP'],
                ['label' => 'Nama Pegawai'],
                ['label' => 'Status PTKP'],
                ['label' => 'Gaji Pokok'],
                ['label' => 'Tunjangan Perumahan'],
                ['label' => 'Tunjangan Makan'],
                ['label' => 'Tunjangan Transport'],
                ['label' => 'Tunjangan Jabatan'],
                ['label' => 'Tunjangan Komunikasi'],
                ['label' => 'Tunjangan Istri'],
                ['label' => 'Tunjangan Anak'],
                ['label' => 'Lembur'],
                ['label' => 'Rapel'],
                ['label' => 'Tunj PPh psl 21'],
                ['label' => 'JHT 2%'],
                ['label' => 'JP 1%'],
                ['label' => 'BPJS Kes'],
                ['label' => 'Pinjaman'],
                ['label' => 'Bunga Pinjaman'],
                ['label' => 'PPh psl 21'],
                ['label' => 'Pendapatan Bersih'],
                ['label' => 'Rekening'],
                ['label' => 'Catatan'],
            ],
            $rows,
            [],
            freezeCols: 2,
        );
    }

    /**
     * Impor hasil hitungan payroll dari file Excel (.xlsx / .xls / .csv) tanpa menghitung ulang.
     */
    public function importFromExcel(string $filePath, int $month, int $year, bool $publishImmediately = false): array
    {
        $rawRows = $this->migrationService->parseAnyFile($filePath);
        if (count($rawRows) < 2) {
            return [
                'success' => false,
                'imported' => 0,
                'skipped' => 0,
                'message' => '[VAL001] File Excel kosong atau tidak memiliki baris data pegawai.',
            ];
        }

        $headerIndex = null;
        $colMap = [];

        foreach ($rawRows as $idx => $row) {
            $normalized = array_map(fn ($v) => $this->normalizeHeader((string) $v), $row);
            $hasNipOrName = false;
            foreach ($normalized as $h) {
                if ($h === 'nip' || $h === 'npp' || str_contains($h, 'nama')) {
                    $hasNipOrName = true;
                    break;
                }
            }

            if ($hasNipOrName) {
                $headerIndex = $idx;
                $colMap = $this->buildColumnMap($normalized);
                break;
            }
        }

        if ($headerIndex === null) {
            return [
                'success' => false,
                'imported' => 0,
                'skipped' => count($rawRows),
                'message' => '[VAL001] Header kolom NIP / Nama Pegawai tidak ditemukan. Gunakan Template Excel Payroll resmi.',
            ];
        }

        $employeesByNip = Employee::all()->keyBy(fn (Employee $e) => trim((string) $e->nip));
        $employeesByName = Employee::all()->keyBy(fn (Employee $e) => mb_strtolower(trim((string) $e->full_name)));

        $earningColumns = [
            'basic' => 'Gaji Pokok',
            'housing' => 'Tunjangan Perumahan',
            'meal' => 'Tunjangan Makan',
            'transport' => 'Tunjangan Transport',
            'position' => 'Tunjangan Jabatan',
            'comm' => 'Tunjangan Komunikasi',
            'spouse' => 'Tunjangan Istri',
            'child' => 'Tunjangan Anak',
            'overtime' => 'Lembur',
            'rapel' => 'Rapel',
            'tunj_pph21' => 'Tunj PPh psl 21',
        ];

        $deductionColumns = [
            'jht' => 'JHT 2%',
            'jp' => 'JP 1%',
            'bpjs_kes' => 'BPJS Kes',
            'loan' => 'Pinjaman',
            'loan_interest' => 'Bunga Pinjaman',
            'pph21' => 'PPh psl 21',
            'late' => 'Denda Keterlambatan',
        ];

        $imported = 0;
        $skipped = 0;
        $status = $publishImmediately ? 'Paid' : 'Draft';
        $paymentDate = $publishImmediately ? now()->toDateString() : null;

        DB::beginTransaction();
        try {
            foreach (array_slice($rawRows, $headerIndex + 1) as $row) {
                $nip = isset($colMap['nip']) ? trim((string) ($row[$colMap['nip']] ?? '')) : '';
                $name = isset($colMap['name']) ? trim((string) ($row[$colMap['name']] ?? '')) : '';

                if ($nip === '' && $name === '') {
                    continue;
                }
                if (strtoupper($nip) === 'TOTAL' || str_starts_with(strtoupper($name), 'TOTAL')) {
                    continue;
                }

                $employee = $nip !== '' ? $employeesByNip->get($nip) : null;
                if (! $employee && $name !== '') {
                    $employee = $employeesByName->get(mb_strtolower($name));
                }

                if (! $employee) {
                    $skipped++;
                    continue;
                }

                $earningsItems = [];
                $totalEarnings = 0.0;
                foreach ($earningColumns as $key => $label) {
                    $val = $this->parseMoney($row, $colMap[$key] ?? null);
                    if ($val > 0 || $key === 'basic') {
                        $earningsItems[] = ['category' => $label, 'amount' => $val];
                    }
                    $totalEarnings += $val;
                }

                $deductionItems = [];
                $totalDeductions = 0.0;
                foreach ($deductionColumns as $key => $label) {
                    $val = $this->parseMoney($row, $colMap[$key] ?? null);
                    if ($val > 0) {
                        $deductionItems[] = ['category' => $label, 'amount' => $val];
                    }
                    $totalDeductions += $val;
                }

                $importedNet = $this->parseMoney($row, $colMap['net'] ?? null);
                $netSalary = $importedNet > 0
                    ? $importedNet
                    : max(0, $totalEarnings - $totalDeductions);

                $ptkp = isset($colMap['ptkp']) && trim((string) ($row[$colMap['ptkp']] ?? '')) !== ''
                    ? trim((string) $row[$colMap['ptkp']])
                    : ($employee->ptkp_status ?? 'TK/0');

                $bankDisplay = isset($colMap['bank']) && trim((string) ($row[$colMap['bank']] ?? '')) !== ''
                    ? trim((string) $row[$colMap['bank']])
                    : ($employee->bank_bpr_account ?: ($employee->bank_account_number ?: null));

                $notes = isset($colMap['notes']) ? trim((string) ($row[$colMap['notes']] ?? '')) : '';

                Payroll::updateOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'period_month' => $month,
                        'period_year' => $year,
                    ],
                    [
                        'earnings_items' => $earningsItems,
                        'deduction_items' => $deductionItems,
                        'net_salary' => $netSalary,
                        'ptkp_status_used' => $ptkp,
                        'bank_account_display' => $bankDisplay,
                        'payment_date' => $paymentDate,
                        'status' => $status,
                        'notes' => $notes !== '' ? $notes : 'Diimpor dari Excel Payroll HR',
                    ]
                );

                $imported++;
            }

            DB::commit();

            return [
                'success' => $imported > 0,
                'imported' => $imported,
                'skipped' => $skipped,
                'message' => $imported > 0
                    ? "Berhasil mengimpor {$imported} slip gaji periode {$month}/{$year} dengan status {$status}" . ($skipped > 0 ? " ({$skipped} baris dilewati karena NIP/Nama tidak ditemukan)." : '.')
                    : '[VAL001] Tidak ada baris pegawai yang cocok dengan master pegawai.',
            ];
        } catch (\Throwable $e) {
            DB::rollBack();

            return [
                'success' => false,
                'imported' => $imported,
                'skipped' => $skipped,
                'message' => '[DB004] Gagal mengimpor Excel Payroll: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Rilis seluruh slip gaji berstatus Draft pada periode tertentu menjadi Paid agar tampil di Portal Pegawai.
     */
    public function releasePeriod(int $month, int $year): int
    {
        return Payroll::where('period_month', $month)
            ->where('period_year', $year)
            ->where('status', 'Draft')
            ->update([
                'status' => 'Paid',
                'payment_date' => now()->toDateString(),
            ]);
    }

    private function normalizeHeader(string $header): string
    {
        $clean = mb_strtolower(trim($header));
        $clean = preg_replace('/[^a-z0-9]+/', '_', $clean) ?? $clean;

        return trim($clean, '_');
    }

    private function buildColumnMap(array $normalizedHeaders): array
    {
        $map = [];
        foreach ($normalizedHeaders as $idx => $h) {
            if ($h === 'nip' || $h === 'npp') {
                $map['nip'] = $idx;
            } elseif (str_contains($h, 'nama')) {
                $map['name'] ??= $idx;
            } elseif (str_contains($h, 'ptkp') || $h === 'status') {
                $map['ptkp'] = $idx;
            } elseif (str_contains($h, 'gaji_pokok') || $h === 'gapok') {
                $map['basic'] = $idx;
            } elseif (str_contains($h, 'perumahan')) {
                $map['housing'] = $idx;
            } elseif (str_contains($h, 'makan')) {
                $map['meal'] = $idx;
            } elseif (str_contains($h, 'transport')) {
                $map['transport'] = $idx;
            } elseif (str_contains($h, 'jabatan')) {
                $map['position'] = $idx;
            } elseif (str_contains($h, 'komunikasi')) {
                $map['comm'] = $idx;
            } elseif (str_contains($h, 'istri')) {
                $map['spouse'] = $idx;
            } elseif (str_contains($h, 'anak')) {
                $map['child'] = $idx;
            } elseif (str_contains($h, 'lembur') || str_contains($h, 'overtime')) {
                $map['overtime'] = $idx;
            } elseif (str_contains($h, 'rapel')) {
                $map['rapel'] = $idx;
            } elseif (str_contains($h, 'tunj_pph') || str_contains($h, 'tunjangan_pph')) {
                $map['tunj_pph21'] = $idx;
            } elseif (str_contains($h, 'jht') || str_contains($h, 'bpjs_tk')) {
                $map['jht'] = $idx;
            } elseif ($h === 'jp_1' || str_contains($h, 'jp_1') || $h === 'jp') {
                $map['jp'] = $idx;
            } elseif (str_contains($h, 'bpjs_kes') || str_contains($h, 'kesehatan')) {
                $map['bpjs_kes'] = $idx;
            } elseif (str_contains($h, 'bunga_pinjaman') || str_contains($h, 'bunga')) {
                $map['loan_interest'] = $idx;
            } elseif (str_contains($h, 'pinjaman') || str_contains($h, 'kasbon')) {
                $map['loan'] = $idx;
            } elseif (str_contains($h, 'pph') || str_contains($h, 'pajak')) {
                $map['pph21'] = $idx;
            } elseif (str_contains($h, 'denda') || str_contains($h, 'telat')) {
                $map['late'] = $idx;
            } elseif (str_contains($h, 'bersih') || str_contains($h, 'thp') || str_contains($h, 'take_home')) {
                $map['net'] = $idx;
            } elseif (str_contains($h, 'rekening') || str_contains($h, 'mandiri') || str_contains($h, 'tab')) {
                $map['bank'] = $idx;
            } elseif (str_contains($h, 'catatan') || str_contains($h, 'notes') || str_contains($h, 'keterangan')) {
                $map['notes'] = $idx;
            }
        }

        return $map;
    }

    private function parseMoney(array $row, ?int $idx): float
    {
        if ($idx === null || ! array_key_exists($idx, $row)) {
            return 0.0;
        }

        $raw = trim((string) $row[$idx]);
        if ($raw === '' || $raw === '-') {
            return 0.0;
        }

        $clean = preg_replace('/[^0-9,.\-]/', '', $raw) ?? '';
        if ($clean === '') {
            return 0.0;
        }

        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (substr_count($clean, '.') > 1) {
            $clean = str_replace('.', '', $clean);
        } elseif (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $parts = explode(',', $clean);
            $clean = strlen(end($parts)) <= 2 ? str_replace(',', '.', $clean) : str_replace(',', '', $clean);
        }

        return max(0.0, (float) $clean);
    }
}
