<?php

namespace App\Filament\Resources\LeaveRequests\Tables;

use App\Models\LeaveRequest;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LeaveRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['employee.branch', 'leaveType']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Tgl Pengajuan')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('employee.nip')
                    ->label('NIP')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('employee.full_name')
                    ->label('Nama Pegawai')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('employee.branch.name')
                    ->label('Cabang')
                    ->badge()
                    ->color('info')
                    ->searchable(),

                TextColumn::make('division_category_label')
                    ->label('Bagian / Divisi')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('leave_type_display')
                    ->label('Jenis Cuti')
                    ->badge()
                    ->color(fn (LeaveRequest $record): string => $record->leaveType?->badge_color ?? 'primary')
                    ->description(fn (LeaveRequest $record): ?string => $record->leaveType?->category_label),

                TextColumn::make('start_date')
                    ->label('Mulai')
                    ->date('d M Y')
                    ->sortable(),

                TextColumn::make('end_date')
                    ->label('Selesai')
                    ->date('d M Y'),

                TextColumn::make('total_days')
                    ->label('Durasi')
                    ->suffix(' Hari')
                    ->alignCenter()
                    ->weight('bold'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Approved_Direksi', 'Approved_HRD', 'Approved_Komisaris' => 'success',
                        'Approved_Leader', 'Approved_HR' => 'primary',
                        'Pending', 'Pending_Komisaris' => 'warning',
                        'Rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'Approved_Direksi' => 'ACC Direksi (Disetujui)',
                        'Approved_Leader' => 'TTD Leader -> Menunggu TTD Direksi',
                        'Approved_HRD' => 'Disetujui SDM',
                        'Approved_Komisaris' => 'Disetujui Dewan Komisaris',
                        'Pending_Komisaris' => 'Menunggu Dewan Komisaris',
                        'Approved_HR' => 'Menunggu TTD Direksi',
                        'Pending' => 'Menunggu TTD Leader Divisi',
                        'Rejected' => 'Ditolak',
                        default => $state,
                    }),

                TextColumn::make('attachment_url')
                    ->label('Bukti')
                    ->badge()
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->formatStateUsing(fn ($state) => $state ? '📄 Berkas' : 'N/A')
                    ->alignCenter()
                    ->action('view_details'),

                TextColumn::make('approver.name')
                    ->label('Disetujui Oleh')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'Pending' => 'Menunggu TTD Leader Divisi',
                        'Approved_Leader' => 'TTD Leader -> Menunggu TTD Direksi',
                        'Approved_Direksi' => 'ACC Direksi (Disetujui)',
                        'Rejected' => 'Ditolak',
                    ]),
                SelectFilter::make('division_category')
                    ->label('Bagian / Divisi')
                    ->options(LeaveRequest::divisionCategoryOptions()),
                SelectFilter::make('gender')
                    ->label('Jenis Kelamin Pegawai')
                    ->options([
                        'Male' => 'Laki-laki',
                        'Female' => 'Perempuan',
                    ])
                    ->query(function ($query, array $data) {
                        if (! empty($data['value'])) {
                            $query->whereHas('employee', fn ($q) => $q->where('gender', $data['value']));
                        }
                    }),
            ])
            ->recordAction('view_details')
            ->recordActions([
                Action::make('view_details')
                    ->label('Lihat Bukti')
                    ->icon('heroicon-o-paper-clip')
                    ->color('info')
                    ->button()
                    ->outlined()
                    ->modalWidth('5xl')
                    ->modalHeading(fn (LeaveRequest $record) => "Lampiran Berkas Cuti: {$record->employee->user->name}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (LeaveRequest $record) => view('filament.modals.leave-request-detail', ['record' => $record])),

                // 1. TTD Leader Divisi Masing-Masing (Operasional, Kredit Support, Manager Bisnis, Cabang)
                Action::make('approve_leader')
                    ->label('TTD Leader Divisi')
                    ->icon('heroicon-o-pencil-square')
                    ->color('primary')
                    ->button()
                    ->visible(function (LeaveRequest $record): bool {
                        if ($record->status !== 'Pending') {
                            return false;
                        }
                        $user = auth()->user();
                        if (! $user) {
                            return false;
                        }
                        if ($user->isSuperAdmin() || $user->role === 'hr_admin') {
                            return true;
                        }
                        if ($user->isDivisionLeader()) {
                            return ! $user->division_scope || $user->division_scope === $record->division_category;
                        }
                        if ($user->isBranchManager()) {
                            return $record->division_category === 'cabang';
                        }

                        return false;
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Konfirmasi TTD Leader Divisi')
                    ->modalDescription(fn (LeaveRequest $record) => "Tandatangani pengajuan cuti {$record->employee->full_name} ({$record->division_category_label}) sebelum diteruskan ke Direksi untuk ACC.")
                    ->modalSubmitActionLabel('Ya, TTD & Teruskan ke Direksi')
                    ->modalCancelActionLabel('Batal')
                    ->modalIcon('heroicon-o-pencil-square')
                    ->action(function (LeaveRequest $record) {
                        $record->update([
                            'status' => 'Approved_Leader',
                            'approved_leader_by' => auth()->id(),
                            'leader_signed_at' => now(),
                            'leader_signature_name' => auth()->user()?->name,
                        ]);

                        Notification::make()
                            ->title('TTD Leader Divisi Tercatat')
                            ->body('Pengajuan cuti diteruskan ke Direksi untuk TTD & ACC final.')
                            ->success()
                            ->send();
                    }),

                // 2. TTD Direksi & ACC Final
                Action::make('approve_direksi')
                    ->label('TTD Direksi (ACC)')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->button()
                    ->visible(fn (LeaveRequest $record) => in_array($record->status, ['Approved_Leader', 'Approved_HR'], true) && (auth()->user()->isDireksi() || auth()->user()->isSuperAdmin()))
                    ->requiresConfirmation()
                    ->modalHeading('Konfirmasi TTD Direksi & ACC Cuti')
                    ->modalDescription(fn (LeaveRequest $record) => "Tandatangani & ACC pengajuan cuti {$record->employee->full_name} ({$record->total_days} hari kerja)? Status akan langsung dikirim ke pegawai.")
                    ->modalSubmitActionLabel('Ya, TTD Direksi & ACC')
                    ->modalCancelActionLabel('Batal')
                    ->modalIcon('heroicon-o-check-badge')
                    ->action(function (LeaveRequest $record) {
                        $record->update([
                            'status' => 'Approved_Direksi',
                            'approved_by' => auth()->id(),
                            'direksi_signed_at' => now(),
                            'direksi_signature_name' => auth()->user()?->name,
                            'acc_at' => now(),
                        ]);

                        Notification::make()
                            ->title('Cuti Telah di-ACC Direksi')
                            ->body('Notifikasi persetujuan telah dikirim ke pegawai dan presensi disinkronkan.')
                            ->success()
                            ->send();
                    }),

                // 3. KHUSUS DIREKSI: Cuti Singkat (<= 2 Hari) cukup disahkan SDM
                Action::make('acc_hrd_direksi')
                    ->label('Persetujuan SDM (Final Cuti Direksi ≤ 2 Hari)')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->button()
                    ->visible(fn (LeaveRequest $record) => $record->isDireksiRequest() && $record->total_days <= 2 && in_array($record->status, ['Pending', 'Pending_HRD']) && (auth()->user()->isHrAdmin() || auth()->user()->isSuperAdmin()))
                    ->requiresConfirmation()
                    ->modalHeading('Konfirmasi Persetujuan Cuti Direksi oleh SDM')
                    ->modalDescription(fn (LeaveRequest $record) => "Sesuai regulasi internal PT BPR Banda Raya, cuti singkat Direksi (≤ 2 hari) dapat disahkan langsung oleh Divisi SDM tanpa ke Dewan Komisaris. Lanjutkan pengesahan?")
                    ->modalSubmitActionLabel('Ya, Setujui Cuti Direksi')
                    ->modalCancelActionLabel('Batal')
                    ->action(function (LeaveRequest $record) {
                        $record->update([
                            'status' => 'Approved_HRD',
                            'approved_by' => auth()->id(),
                            'approved_hrd_by' => auth()->id(),
                        ]);

                        Notification::make()
                            ->title('Cuti Direksi Telah Disahkan oleh HRD')
                            ->body('Status cuti singkat disetujui resmi.')
                            ->success()
                            ->send();
                    }),

                // 4. KHUSUS DIREKSI: Cuti Lama (> 2 Hari) Tahap 1: Verifikasi HRD
                Action::make('rekomendasi_hrd_direksi')
                    ->label('Teruskan ke Dewan Komisaris')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->button()
                    ->visible(fn (LeaveRequest $record) => $record->isDireksiRequest() && $record->total_days > 2 && $record->status === 'Pending' && (auth()->user()->isHrAdmin() || auth()->user()->isSuperAdmin()))
                    ->requiresConfirmation()
                    ->modalHeading('Verifikasi Berkas Cuti Direksi (> 2 Hari)')
                    ->modalDescription('Cuti Direksi berdurasi lebih dari 2 hari kerja wajib diteruskan kepada Dewan Komisaris untuk persetujuan.')
                    ->modalSubmitActionLabel('Teruskan ke Komisaris')
                    ->action(function (LeaveRequest $record) {
                        $record->update([
                            'status' => 'Pending_Komisaris',
                            'approved_hrd_by' => auth()->id(),
                        ]);

                        Notification::make()
                            ->title('Berkas Cuti Direksi Diteruskan ke Dewan Komisaris')
                            ->success()
                            ->send();
                    }),

                // 5. KHUSUS DIREKSI: Cuti Lama (> 2 Hari) Tahap 2: Persetujuan Dewan Komisaris
                Action::make('approve_komisaris')
                    ->label('Approval Komisaris (Final)')
                    ->icon('heroicon-o-sparkles')
                    ->color('success')
                    ->button()
                    ->visible(fn (LeaveRequest $record) => $record->status === 'Pending_Komisaris' && (auth()->user()->isSuperAdmin() || auth()->user()->role === 'komisaris' || auth()->user()->isHrAdmin()))
                    ->requiresConfirmation()
                    ->modalHeading('Persetujuan Dewan Komisaris atas Cuti Direksi')
                    ->modalDescription(fn (LeaveRequest $record) => "Otorisasi final oleh Dewan Komisaris atas permohonan cuti {$record->employee->user->name} selama {$record->total_days} hari kerja.")
                    ->form([
                        Textarea::make('komisaris_notes')
                            ->label('Catatan / Keputusan Dewan Komisaris')
                            ->placeholder('Contoh: Disetujui sesuai Keputusan Rapat Dewan Komisaris No. ...')
                            ->nullable(),
                    ])
                    ->action(function (LeaveRequest $record, array $data) {
                        $record->update([
                            'status' => 'Approved_Komisaris',
                            'approved_by' => auth()->id(),
                            'approved_komisaris_by' => auth()->id(),
                            'komisaris_notes' => $data['komisaris_notes'] ?? null,
                        ]);

                        Notification::make()
                            ->title('Cuti Direksi Resmi Disetujui Dewan Komisaris')
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->button()
                    ->visible(fn (LeaveRequest $record) => in_array($record->status, ['Pending', 'Approved_Leader', 'Approved_HR', 'Pending_Komisaris']) && (auth()->user()->isDivisionLeader() || auth()->user()->isBranchManager() || auth()->user()->isHrAdmin() || auth()->user()->isDireksi() || auth()->user()->isSuperAdmin()))
                    ->requiresConfirmation()
                    ->modalHeading('Konfirmasi Penolakan Pengajuan Cuti')
                    ->modalDescription('Mohon isi alasan penolakan sebelum memproses pembatalan pengajuan cuti ini.')
                    ->modalSubmitActionLabel('Tolak Pengajuan')
                    ->modalCancelActionLabel('Batal')
                    ->modalIcon('heroicon-o-x-circle')
                    ->form([
                        Textarea::make('rejection_reason')
                            ->label('Alasan Penolakan')
                            ->required(),
                    ])
                    ->action(function (LeaveRequest $record, array $data) {
                        $record->update([
                            'status' => 'Rejected',
                            'approved_by' => auth()->id(),
                            'rejection_reason' => $data['rejection_reason'],
                        ]);

                        Notification::make()
                            ->title('Pengajuan cuti telah ditolak')
                            ->danger()
                            ->send();
                    }),

                Action::make('print_form')
                    ->label('Cetak Formulir')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->button()
                    ->outlined()
                    ->url(fn (LeaveRequest $record) => route('leave-requests.print', $record))
                    ->openUrlInNewTab(),

                EditAction::make()
                    ->button()
                    ->outlined()
                    ->visible(fn () => in_array(auth()->user()?->role, ['super_admin', 'hr_admin'])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ])->visible(fn () => in_array(auth()->user()?->role, ['super_admin', 'hr_admin'])),
            ]);
    }
}
