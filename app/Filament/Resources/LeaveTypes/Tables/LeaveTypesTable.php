<?php

namespace App\Filament\Resources\LeaveTypes\Tables;

use App\Models\LeaveType;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LeaveTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->badge()
                    ->color(fn (LeaveType $record): string => $record->badge_color ?? 'primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Jenis Cuti')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('category_label')
                    ->label('Kategori')
                    ->badge()
                    ->color(fn (LeaveType $record): string => $record->badge_color ?? 'primary'),

                TextColumn::make('default_days')
                    ->label('Ref. Hari')
                    ->suffix(' Hari')
                    ->alignCenter(),

                IconColumn::make('deducts_annual_quota')
                    ->label('Potong Saldo')
                    ->boolean()
                    ->alignCenter(),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Filter Kategori')
                    ->options(LeaveType::categoryOptions()),
            ])
            ->recordActions([
                ViewAction::make()
                    ->button()
                    ->outlined(),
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
