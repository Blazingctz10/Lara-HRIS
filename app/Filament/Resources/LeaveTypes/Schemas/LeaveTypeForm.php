<?php

namespace App\Filament\Resources\LeaveTypes\Schemas;

use App\Models\LeaveType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeaveTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Konfigurasi Jenis Cuti')
                    ->description('Atur kategori, warna label pembeda, dan aturan pemotongan kuota.')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('code')
                                ->label('Kode Cuti')
                                ->placeholder('Contoh: IBADAH / MELAHIRKAN / LAINNYA')
                                ->required()
                                ->unique(ignoreRecord: true),

                            TextInput::make('name')
                                ->label('Nama Cuti')
                                ->placeholder('Contoh: Cuti Ibadah Umroh')
                                ->required(),

                            Select::make('category')
                                ->label('Kategori / Kelompok Cuti')
                                ->options(LeaveType::categoryOptions())
                                ->default('reguler')
                                ->required()
                                ->helperText('Membedakan antara Cuti Reguler, Cuti Khusus, Cuti Ibadah, Cuti Sakit, atau Lainnya.'),

                            Select::make('badge_color')
                                ->label('Warna Label Pembeda')
                                ->options([
                                    'primary' => 'Hijau (Utama)',
                                    'info' => 'Biru (Khusus / Ibadah)',
                                    'warning' => 'Oranye (Perhatian / Besar)',
                                    'danger' => 'Merah (Sakit / Duka)',
                                    'gray' => 'Abu-abu (Lainnya)',
                                ])
                                ->default('primary')
                                ->required(),

                            Select::make('gender_restriction')
                                ->label('Khusus Gender (Opsional)')
                                ->options([
                                    'female' => 'Khusus Pegawai Perempuan',
                                    'male' => 'Khusus Pegawai Laki-laki',
                                ])
                                ->placeholder('Semua Pegawai')
                                ->nullable(),

                            TextInput::make('default_days')
                                ->label('Referensi Hari Standar')
                                ->numeric()
                                ->default(12)
                                ->required(),

                            Toggle::make('deducts_annual_quota')
                                ->label('Potong Kuota / Saldo Cuti?')
                                ->helperText('Matikan untuk Cuti Khusus / Ibadah / Melahirkan agar tidak mengurangi jatah cuti tahunan.')
                                ->default(true)
                                ->inline(false),

                            Toggle::make('is_active')
                                ->label('Status Aktif')
                                ->default(true)
                                ->inline(false),
                        ]),

                        Textarea::make('description')
                            ->label('Keterangan')
                            ->rows(3),
                    ]),
            ]);
    }
}
