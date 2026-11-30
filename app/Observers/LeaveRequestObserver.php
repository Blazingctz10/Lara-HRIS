<?php

namespace App\Observers;

use App\Models\EmployeeLeaveBalance;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LeaveRequestObserver
{
    /**
     * Handle the LeaveRequest "created" event.
     */
    public function created(LeaveRequest $leaveRequest): void
    {
        try {
            $employeeName = $leaveRequest->employee?->full_name ?? $leaveRequest->employee?->user?->name ?? 'Pegawai';
            $leaveTypeName = $leaveRequest->leave_type_display;
            $divisionLabel = $leaveRequest->division_category_label;

            // Penerima notifikasi: Leader Divisi terkait + HR Admin & Super Admin
            $recipients = \App\Models\User::where(function ($q) use ($leaveRequest) {
                $q->whereIn('role', ['hr_admin', 'super_admin'])
                    ->orWhere(function ($lq) use ($leaveRequest) {
                        $lq->where('role', 'division_leader')
                            ->where(function ($sq) use ($leaveRequest) {
                                $sq->whereNull('division_scope')->orWhere('division_scope', $leaveRequest->division_category);
                            });
                    });
                if ($leaveRequest->division_category === 'cabang') {
                    $q->orWhere('role', 'branch_manager');
                }
            })->get();

            if ($recipients->isNotEmpty()) {
                \Filament\Notifications\Notification::make()
                    ->title('Pengajuan Cuti Baru')
                    ->body("{$employeeName} ({$divisionLabel}) mengajukan {$leaveTypeName} ({$leaveRequest->total_days} hari kerja). Menunggu TTD Leader Divisi.")
                    ->icon('heroicon-o-document-text')
                    ->iconColor('warning')
                    ->actions([
                        \Filament\Actions\Action::make('view')
                            ->label('Buka Daftar Cuti')
                            ->url('/admin/leave-requests'),
                    ])
                    ->sendToDatabase($recipients);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim notifikasi pengajuan cuti baru: ' . $e->getMessage());
        }

        // Jika dibuat langsung dengan status disetujui (misal dari backoffice admin / seeder)
        $finalStatuses = ['Approved_Direksi', 'Approved_HRD', 'Approved_Komisaris', 'Approved_HR'];
        if (in_array($leaveRequest->status, $finalStatuses)) {
            $year = Carbon::parse($leaveRequest->start_date)->year;
            $this->applyApprovalDeduction($leaveRequest, $year);
        }
    }

    /**
     * Handle the LeaveRequest "updated" event.
     */
    public function updated(LeaveRequest $leaveRequest): void
    {
        if ($leaveRequest->wasChanged('status')) {
            $originalStatus = $leaveRequest->getOriginal('status');
            $newStatus = $leaveRequest->status;
            $year = Carbon::parse($leaveRequest->start_date)->year;

            $finalStatuses = ['Approved_Direksi', 'Approved_HRD', 'Approved_Komisaris', 'Approved_HR'];
            $isFinalApproved = in_array($newStatus, $finalStatuses);
            $wasFinalApproved = in_array($originalStatus, $finalStatuses);

            // Notifikasi ke Direksi ketika status berubah menjadi Approved_Leader / Approved_HR (siap TTD Direksi & ACC)
            if (in_array($newStatus, ['Approved_Leader', 'Approved_HR'], true)) {
                try {
                    $direksiUsers = \App\Models\User::where('role', 'direksi')->get();
                    if ($direksiUsers->isNotEmpty()) {
                        $empName = $leaveRequest->employee?->full_name ?? $leaveRequest->employee?->user?->name ?? 'Pegawai';
                        \Filament\Notifications\Notification::make()
                            ->title('Menunggu TTD Direksi (ACC Cuti)')
                            ->body("Pengajuan cuti {$empName} ({$leaveRequest->division_category_label}) telah ditandatangani Leader Divisi dan menunggu TTD Direksi.")
                            ->icon('heroicon-o-check-badge')
                            ->iconColor('primary')
                            ->actions([
                                \Filament\Actions\Action::make('view')
                                    ->label('Otorisasi Sekarang')
                                    ->url('/admin/leave-requests'),
                            ])
                            ->sendToDatabase($direksiUsers);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Gagal kirim notifikasi cuti ke direksi: ' . $e->getMessage());
                }
            }

            // Notifikasi balik ke Pegawai yang mengajukan jika status disetujui atau ditolak
            if ($leaveRequest->employee?->user && in_array($newStatus, ['Approved_Direksi', 'Approved_HRD', 'Approved_Komisaris', 'Rejected'])) {
                try {
                    $isApproved = $newStatus !== 'Rejected';
                    $statusText = $isApproved ? 'Telah Disetujui Resmi' : 'Ditolak: ' . ($leaveRequest->rejection_reason ?? 'Tidak memenuhi syarat');
                    $ltName = $leaveRequest->leaveType?->name ?? 'Cuti';

                    \Filament\Notifications\Notification::make()
                        ->title("Permohonan Cuti {$statusText}")
                        ->body("Permohonan {$ltName} Anda telah diputuskan.")
                        ->icon($isApproved ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle')
                        ->iconColor($isApproved ? 'success' : 'danger')
                        ->sendToDatabase($leaveRequest->employee->user);
                } catch (\Throwable $e) {
                    Log::warning('Gagal kirim notifikasi status cuti ke pegawai: ' . $e->getMessage());
                }
            }

            // Ketika disetujui final oleh Direksi, HRD, atau Komisaris, potong saldo cuti resmi & sinkronkan presensi
            if ($isFinalApproved && ! $wasFinalApproved) {
                $this->applyApprovalDeduction($leaveRequest, $year);
            }

            // Jika status yang sudah disetujui dibatalkan/ditolak, kembalikan kuota saldo cuti
            if ($wasFinalApproved && ! $isFinalApproved) {
                $this->revertApprovalDeduction($leaveRequest, $year);
            }
        }
    }

    /**
     * Terapkan pengurangan kuota saldo cuti dan sinkronkan absensi dengan status Excused
     */
    protected function applyApprovalDeduction(LeaveRequest $leaveRequest, int $year): void
    {
        DB::transaction(function () use ($leaveRequest, $year) {
            if ($leaveRequest->leaveType?->deducts_annual_quota ?? true) {
                $balance = EmployeeLeaveBalance::firstOrCreate(
                    [
                        'employee_id' => $leaveRequest->employee_id,
                        'leave_type_id' => $leaveRequest->leave_type_id,
                        'year' => $year,
                    ],
                    [
                        'initial_quota' => $leaveRequest->leaveType->default_days ?? 12,
                        'used_quota' => 0,
                        'remaining_quota' => $leaveRequest->leaveType->default_days ?? 12,
                    ]
                );

                $balance->used_quota += $leaveRequest->total_days;
                $balance->remaining_quota = max(0, $balance->initial_quota - $balance->used_quota);
                $balance->save();
            }

            // Sinkronisasi otomatis ke log kehadiran (status = Excused)
            $startDate = Carbon::parse($leaveRequest->start_date);
            $endDate = Carbon::parse($leaveRequest->end_date);
            for ($d = $startDate->copy(); $d->lte($endDate); $d->addDay()) {
                if (! $d->isSunday()) {
                    \App\Models\Attendance::updateOrCreate(
                        [
                            'employee_id' => $leaveRequest->employee_id,
                            'date' => $d->toDateString(),
                        ],
                        [
                            'status' => 'Excused',
                            'notes' => '[Cuti Resmi: ' . ($leaveRequest->leaveType?->name ?? 'Cuti') . '] ' . $leaveRequest->reason,
                        ]
                    );
                }
            }

            Log::info("Leave attendance synced for employee {$leaveRequest->employee_id}: {$leaveRequest->total_days} days.");
        });
    }

    /**
     * Kembalikan kuota saldo cuti jika persetujuan dibatalkan atau di-reject
     */
    protected function revertApprovalDeduction(LeaveRequest $leaveRequest, int $year): void
    {
        DB::transaction(function () use ($leaveRequest, $year) {
            $balance = EmployeeLeaveBalance::where([
                'employee_id' => $leaveRequest->employee_id,
                'leave_type_id' => $leaveRequest->leave_type_id,
                'year' => $year,
            ])->first();

            if ($balance) {
                $balance->used_quota = max(0, $balance->used_quota - $leaveRequest->total_days);
                $balance->remaining_quota = min($balance->initial_quota, $balance->initial_quota - $balance->used_quota);
                $balance->save();
            }
        });
    }
}
