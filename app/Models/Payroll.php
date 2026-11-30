<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payroll extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'period_month',
        'period_year',
        'basic_salary',
        'position_allowance',
        'transport_allowance',
        'meal_allowance',
        'overtime_pay',
        'earnings_items',
        'allowances',
        'deductions',
        'bpjs_tk_deduction',
        'bpjs_kes_deduction',
        'pph21_deduction',
        'late_penalty_deduction',
        'loan_deduction',
        'deduction_items',
        'net_salary',
        'overtime_hours',
        'late_count',
        'ptkp_status_used',
        'bank_account_display',
        'payment_date',
        'status',
        'notes',
    ];

    protected $casts = [
        'period_month' => 'integer',
        'period_year' => 'integer',
        'basic_salary' => 'decimal:2',
        'position_allowance' => 'decimal:2',
        'transport_allowance' => 'decimal:2',
        'meal_allowance' => 'decimal:2',
        'overtime_pay' => 'decimal:2',
        'earnings_items' => 'array',
        'allowances' => 'decimal:2',
        'deductions' => 'decimal:2',
        'bpjs_tk_deduction' => 'decimal:2',
        'bpjs_kes_deduction' => 'decimal:2',
        'pph21_deduction' => 'decimal:2',
        'late_penalty_deduction' => 'decimal:2',
        'loan_deduction' => 'decimal:2',
        'deduction_items' => 'array',
        'net_salary' => 'decimal:2',
        'payment_date' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected static function booted(): void
    {
        static::saving(function (Payroll $payroll): void {
            if (is_array($payroll->earnings_items) && count($payroll->earnings_items) > 0) {
                $basic = 0.0;
                $pos = 0.0;
                $trans = 0.0;
                $meal = 0.0;
                $overtime = 0.0;
                $totalEarnings = 0.0;

                foreach ($payroll->earnings_items as $item) {
                    if (! ($item['enabled'] ?? true)) {
                        continue;
                    }
                    $cat = (string) ($item['category'] ?? $item['label'] ?? '');
                    $amt = (float) ($item['amount'] ?? 0);
                    $totalEarnings += $amt;

                    match ($cat) {
                        'Gaji Pokok' => $basic += $amt,
                        'Tunjangan Jabatan' => $pos += $amt,
                        'Tunjangan Transport' => $trans += $amt,
                        'Tunjangan Makan' => $meal += $amt,
                        'Lembur' => $overtime += $amt,
                        default => null,
                    };
                }

                $payroll->basic_salary = $basic;
                $payroll->position_allowance = $pos;
                $payroll->transport_allowance = $trans;
                $payroll->meal_allowance = $meal;
                $payroll->overtime_pay = $overtime;
                $payroll->allowances = max(0, $totalEarnings - $basic);
            }

            if (is_array($payroll->deduction_items) && count($payroll->deduction_items) > 0) {
                $bpjsTk = 0.0;
                $bpjsKes = 0.0;
                $pph21 = 0.0;
                $late = 0.0;
                $loan = 0.0;
                $totalDeductions = 0.0;

                foreach ($payroll->deduction_items as $item) {
                    if (! ($item['enabled'] ?? true)) {
                        continue;
                    }
                    $cat = (string) ($item['category'] ?? $item['label'] ?? '');
                    $amt = (float) ($item['amount'] ?? 0);
                    $totalDeductions += $amt;

                    match ($cat) {
                        'JHT 2%', 'JP 1%' => $bpjsTk += $amt,
                        'BPJS Kes' => $bpjsKes += $amt,
                        'PPh psl 21' => $pph21 += $amt,
                        'Denda Keterlambatan' => $late += $amt,
                        'Pinjaman', 'Bunga Pinjaman' => $loan += $amt,
                        default => null,
                    };
                }

                $payroll->bpjs_tk_deduction = $bpjsTk;
                $payroll->bpjs_kes_deduction = $bpjsKes;
                $payroll->pph21_deduction = $pph21;
                $payroll->late_penalty_deduction = $late;
                $payroll->loan_deduction = $loan;
                $payroll->deductions = $totalDeductions;
            }
        });
    }

    /**
     * Scope query untuk keamanan ketat (Zero-Leak Policy)
     * - HR Admin & Super Admin: Memiliki akses kelola seluruh payroll
     * - Direksi: Read-only untuk audit
     * - Pegawai: Hanya bisa melihat slip gaji miliknya sendiri yang berstatus Paid/Approved
     */
    public function scopeAccessibleBy(Builder $query, ?User $user = null): Builder
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->role === 'super_admin' || $user->role === 'hr_admin' || $user->role === 'direksi') {
            return $query;
        }

        // Karyawan biasa hanya bisa melihat slip gaji miliknya sendiri yang sudah dirilis/Paid
        if ($user->employee) {
            return $query->where('employee_id', $user->employee->id)
                ->whereIn('status', ['Approved', 'Paid']);
        }

        return $query->whereRaw('1 = 0');
    }

    public static function earningCategoryOptions(): array
    {
        return [
            'Gaji Pokok' => 'Gaji Pokok',
            'Tunjangan Perumahan' => 'Tunjangan Perumahan',
            'Tunjangan Makan' => 'Tunjangan Makan',
            'Tunjangan Transport' => 'Tunjangan Transport',
            'Tunjangan Jabatan' => 'Tunjangan Jabatan',
            'Tunjangan Komunikasi' => 'Tunjangan Komunikasi',
            'Tunjangan Istri' => 'Tunjangan Istri',
            'Tunjangan Anak' => 'Tunjangan Anak',
            'Lembur' => 'Lembur',
            'Rapel' => 'Rapel',
            'Tunj PPh psl 21' => 'Tunj PPh psl 21',
            'Lainnya' => 'Lainnya (Ketik Manual)',
        ];
    }

    public static function deductionCategoryOptions(): array
    {
        return [
            'JHT 2%' => 'JHT 2%',
            'JP 1%' => 'JP 1%',
            'BPJS Kes' => 'BPJS Kes',
            'Pinjaman' => 'Pinjaman',
            'Bunga Pinjaman' => 'Bunga Pinjaman',
            'PPh psl 21' => 'PPh psl 21',
            'Denda Keterlambatan' => 'Denda Keterlambatan',
            'Lainnya' => 'Lainnya (Ketik Manual)',
        ];
    }

    /**
     * Daftar komponen pendapatan untuk ditampilkan di slip gaji.
     *
     * @return array<int, array{label: string, amount: float}>
     */
    public function getResolvedEarningsItemsAttribute(): array
    {
        if (is_array($this->earnings_items) && count($this->earnings_items) > 0) {
            return collect($this->earnings_items)
                ->filter(fn ($item) => (bool) ($item['enabled'] ?? true))
                ->map(function ($item) {
                    $label = trim((string) (($item['category'] ?? '') === 'Lainnya' ? ($item['custom_label'] ?? '') : ($item['category'] ?? $item['label'] ?? '')));
                    $amount = (float) ($item['amount'] ?? 0);

                    return ['label' => $label !== '' ? $label : 'Pendapatan Lainnya', 'amount' => $amount];
                })
                ->values()
                ->all();
        }

        $fallback = [
            ['label' => 'Gaji Pokok', 'amount' => (float) $this->basic_salary],
            ['label' => 'Tunjangan Jabatan', 'amount' => (float) $this->position_allowance],
            ['label' => 'Tunjangan Transport', 'amount' => (float) $this->transport_allowance],
            ['label' => 'Tunjangan Makan', 'amount' => (float) $this->meal_allowance],
            ['label' => 'Lembur', 'amount' => (float) $this->overtime_pay],
        ];

        return array_values(array_filter($fallback, fn ($row) => $row['amount'] > 0 || $row['label'] === 'Gaji Pokok'));
    }

    /**
     * Daftar komponen pengurangan untuk ditampilkan di slip gaji.
     *
     * @return array<int, array{label: string, amount: float}>
     */
    public function getResolvedDeductionItemsAttribute(): array
    {
        if (is_array($this->deduction_items) && count($this->deduction_items) > 0) {
            return collect($this->deduction_items)
                ->filter(fn ($item) => (bool) ($item['enabled'] ?? true))
                ->map(function ($item) {
                    $label = trim((string) (($item['category'] ?? '') === 'Lainnya' ? ($item['custom_label'] ?? '') : ($item['category'] ?? $item['label'] ?? '')));
                    $amount = (float) ($item['amount'] ?? 0);

                    return ['label' => $label !== '' ? $label : 'Potongan Lainnya', 'amount' => $amount];
                })
                ->values()
                ->all();
        }

        $fallback = [
            ['label' => 'BPJS TK (JHT 2% + JP 1%)', 'amount' => (float) $this->bpjs_tk_deduction],
            ['label' => 'BPJS Kes', 'amount' => (float) $this->bpjs_kes_deduction],
            ['label' => 'PPh psl 21', 'amount' => (float) $this->pph21_deduction],
            ['label' => 'Denda Keterlambatan', 'amount' => (float) $this->late_penalty_deduction],
            ['label' => 'Pinjaman', 'amount' => (float) $this->loan_deduction],
        ];

        return array_values(array_filter($fallback, fn ($row) => $row['amount'] > 0));
    }

    /**
     * Hitung total pendapatan kotor (Total Pendapatan)
     */
    public function getTotalEarningsAttribute(): float
    {
        if (is_array($this->earnings_items) && count($this->earnings_items) > 0) {
            return (float) collect($this->earnings_items)
                ->filter(fn ($item) => (bool) ($item['enabled'] ?? true))
                ->sum(fn ($item) => (float) ($item['amount'] ?? 0));
        }

        return (float) ($this->basic_salary + $this->position_allowance + $this->transport_allowance + $this->meal_allowance + $this->overtime_pay);
    }

    /**
     * Hitung total potongan (Total Pengurangan)
     */
    public function getTotalDeductionsAmountAttribute(): float
    {
        if (is_array($this->deduction_items) && count($this->deduction_items) > 0) {
            return (float) collect($this->deduction_items)
                ->filter(fn ($item) => (bool) ($item['enabled'] ?? true))
                ->sum(fn ($item) => (float) ($item['amount'] ?? 0));
        }

        return (float) ($this->bpjs_tk_deduction + $this->bpjs_kes_deduction + $this->pph21_deduction + $this->late_penalty_deduction + $this->loan_deduction);
    }

    /**
     * Format nama periode (contoh: Oktober 2026)
     */
    public function getPeriodLabelAttribute(): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $monthName = $months[$this->period_month] ?? "Bulan {$this->period_month}";

        return "{$monthName} {$this->period_year}";
    }
}
