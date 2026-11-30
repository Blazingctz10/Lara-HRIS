<?php

namespace App\Filament\Resources\Payrolls\Schemas;

use App\Models\Employee;
use App\Models\Payroll;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

class PayrollForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas Pegawai & Periode Gaji')
                    ->description('Pilih pegawai, periode bulan/tahun, status PTKP, dan informasi rekening transfer.')
                    ->schema([
                        Grid::make(3)->schema([
                            Select::make('employee_id')
                                ->label('Nama Pegawai')
                                ->options(Employee::where('status', 'Active')->orderBy('full_name')->pluck('full_name', 'id'))
                                ->searchable()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set): void {
                                    $emp = $state ? Employee::find($state) : null;
                                    if (! $emp) {
                                        return;
                                    }
                                    $set('ptkp_status_used', $emp->ptkp_status ?: 'TK/0');
                                    $acc = $emp->bank_bpr_account ?: ($emp->bank_account_number ?: '');
                                    if ($acc !== '') {
                                        $set('bank_account_display', $acc);
                                    }
                                }),

                            Select::make('period_month')
                                ->label('Bulan Periode')
                                ->options([
                                    1 => '01 - Januari', 2 => '02 - Februari', 3 => '03 - Maret',
                                    4 => '04 - April', 5 => '05 - Mei', 6 => '06 - Juni',
                                    7 => '07 - Juli', 8 => '08 - Agustus', 9 => '09 - September',
                                    10 => '10 - Oktober', 11 => '11 - November', 12 => '12 - Desember',
                                ])
                                ->default((int) date('m'))
                                ->required(),

                            TextInput::make('period_year')
                                ->label('Tahun Periode')
                                ->numeric()
                                ->default((int) date('Y'))
                                ->required(),

                            TextInput::make('ptkp_status_used')
                                ->label('Status PTKP (Contoh: K/2, TK/0)')
                                ->placeholder('K/2')
                                ->maxLength(20),

                            TextInput::make('bank_account_display')
                                ->label('Rekening Pembayaran (Contoh: Mandiri Tab / Tab.01,10,08063)')
                                ->placeholder('Mandiri Tab / No. Rekening')
                                ->maxLength(120)
                                ->columnSpan(2),
                        ]),
                    ]),

                Section::make('A. Pendapatan (Pilih Kategori & Isi Nominal)')
                    ->description('Aktifkan/nonaktifkan kategori dengan switch, atau tambah/hapus baris sesuai kebutuhan.')
                    ->schema([
                        Repeater::make('earnings_items')
                            ->label('Rincian Pendapatan')
                            ->schema([
                                Grid::make(12)->schema([
                                    Toggle::make('enabled')
                                        ->label('Aktif')
                                        ->default(true)
                                        ->inline(false)
                                        ->live()
                                        ->columnSpan(2),

                                    Select::make('category')
                                        ->label('Kategori Pendapatan')
                                        ->options(Payroll::earningCategoryOptions())
                                        ->searchable()
                                        ->required()
                                        ->live()
                                        ->columnSpan(5),

                                    TextInput::make('custom_label')
                                        ->label('Nama Kategori Custom')
                                        ->placeholder('Tuliskan nama pendapatan...')
                                        ->visible(fn (Get $get): bool => ($get('enabled') ?? true) && $get('category') === 'Lainnya')
                                        ->required(fn (Get $get): bool => ($get('enabled') ?? true) && $get('category') === 'Lainnya')
                                        ->columnSpan(5),

                                    TextInput::make('amount')
                                        ->label('Nominal (Rp)')
                                        ->prefix('Rp')
                                        ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
                                        ->stripCharacters('.')
                                        ->formatStateUsing(fn ($state) => $state !== null ? number_format((float) $state, 0, ',', '.') : '0')
                                        ->dehydrateStateUsing(fn ($state) => filled($state) ? (int) str_replace('.', '', (string) $state) : 0)
                                        ->default(0)
                                        ->visible(fn (Get $get): bool => (bool) ($get('enabled') ?? true))
                                        ->required(fn (Get $get): bool => (bool) ($get('enabled') ?? true))
                                        ->columnSpan(5),
                                ]),
                            ])
                            ->default([
                                ['enabled' => true, 'category' => 'Gaji Pokok', 'amount' => 0],
                                ['enabled' => true, 'category' => 'Tunjangan Makan', 'amount' => 0],
                                ['enabled' => true, 'category' => 'Tunjangan Transport', 'amount' => 0],
                                ['enabled' => true, 'category' => 'Tunjangan Jabatan', 'amount' => 0],
                            ])
                            ->addActionLabel('+ Tambah Kategori Pendapatan')
                            ->reorderable(false)
                            ->collapsible()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalculateNet($get, $set)),
                    ]),

                Section::make('B. Pengurangan (Pilih Kategori & Isi Nominal)')
                    ->description('Aktifkan/nonaktifkan potongan dengan switch, atau tambah/hapus baris sesuai kebutuhan.')
                    ->schema([
                        Repeater::make('deduction_items')
                            ->label('Rincian Pengurangan')
                            ->schema([
                                Grid::make(12)->schema([
                                    Toggle::make('enabled')
                                        ->label('Aktif')
                                        ->default(true)
                                        ->inline(false)
                                        ->live()
                                        ->columnSpan(2),

                                    Select::make('category')
                                        ->label('Kategori Pengurangan')
                                        ->options(Payroll::deductionCategoryOptions())
                                        ->searchable()
                                        ->required()
                                        ->live()
                                        ->columnSpan(5),

                                    TextInput::make('custom_label')
                                        ->label('Nama Potongan Custom')
                                        ->placeholder('Tuliskan nama potongan...')
                                        ->visible(fn (Get $get): bool => ($get('enabled') ?? true) && $get('category') === 'Lainnya')
                                        ->required(fn (Get $get): bool => ($get('enabled') ?? true) && $get('category') === 'Lainnya')
                                        ->columnSpan(5),

                                    TextInput::make('amount')
                                        ->label('Nominal (Rp)')
                                        ->prefix('Rp')
                                        ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
                                        ->stripCharacters('.')
                                        ->formatStateUsing(fn ($state) => $state !== null ? number_format((float) $state, 0, ',', '.') : '0')
                                        ->dehydrateStateUsing(fn ($state) => filled($state) ? (int) str_replace('.', '', (string) $state) : 0)
                                        ->default(0)
                                        ->visible(fn (Get $get): bool => (bool) ($get('enabled') ?? true))
                                        ->required(fn (Get $get): bool => (bool) ($get('enabled') ?? true))
                                        ->columnSpan(5),
                                ]),
                            ])
                            ->default([
                                ['enabled' => true, 'category' => 'JHT 2%', 'amount' => 0],
                                ['enabled' => true, 'category' => 'JP 1%', 'amount' => 0],
                                ['enabled' => true, 'category' => 'BPJS Kes', 'amount' => 0],
                                ['enabled' => true, 'category' => 'PPh psl 21', 'amount' => 0],
                            ])
                            ->addActionLabel('+ Tambah Kategori Pengurangan')
                            ->reorderable(false)
                            ->collapsible()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalculateNet($get, $set)),
                    ]),

                Section::make('Hasil Akhir & Distribusi Slip Gaji')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('net_salary')
                                ->label('Pendapatan Bersih (Take Home Pay)')
                                ->prefix('Rp')
                                ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
                                ->stripCharacters('.')
                                ->formatStateUsing(fn ($state) => $state !== null ? number_format((float) $state, 0, ',', '.') : '0')
                                ->dehydrateStateUsing(fn ($state) => filled($state) ? (int) str_replace('.', '', (string) $state) : 0)
                                ->required(),

                            DatePicker::make('payment_date')
                                ->label('Tanggal Slip / Rilis')
                                ->default(now()),

                            Select::make('status')
                                ->label('Status Distribusi Slip')
                                ->options([
                                    'Draft' => 'Draf (Belum Dirilis ke Pegawai)',
                                    'Approved' => 'Disetujui (Tampil di Portal)',
                                    'Paid' => 'Dirilis / Dibayarkan (Tampil di Portal)',
                                ])
                                ->default('Draft')
                                ->required(),
                        ]),

                        Textarea::make('notes')
                            ->label('Catatan Slip Gaji (Opsional)')
                            ->rows(2)
                            ->placeholder('Catatan tambahan dari HR...'),
                    ]),
            ]);
    }

    private static function recalculateNet(Get $get, Set $set): void
    {
        $earnings = collect($get('earnings_items') ?? [])
            ->filter(fn ($item) => (bool) ($item['enabled'] ?? true))
            ->sum(fn ($item) => (int) str_replace('.', '', (string) ($item['amount'] ?? 0)));

        $deductions = collect($get('deduction_items') ?? [])
            ->filter(fn ($item) => (bool) ($item['enabled'] ?? true))
            ->sum(fn ($item) => (int) str_replace('.', '', (string) ($item['amount'] ?? 0)));

        $net = max(0, $earnings - $deductions);
        $set('net_salary', number_format($net, 0, ',', '.'));
    }
}
