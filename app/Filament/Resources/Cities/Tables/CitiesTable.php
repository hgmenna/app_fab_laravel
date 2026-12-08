<?php

namespace App\Filament\Resources\Cities\Tables;

use App\Filament\Actions\GlobalActionGroup;
use App\Filament\Actions\GlobalDeleteAction;
use App\Filament\Actions\GlobalEditAction;
use App\Filament\Actions\GlobalViewAction;
use App\Services\AdminNotifier;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Presentación CitiesTable: reúne columnas, filtros y controles del listado. */
class CitiesTable
{
    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: CitiesTable.
     */
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable(),
                TextColumn::make('state.name')
                    ->label('Provincia')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('state.federation.short_name')
                    ->label('Fedracion')
                    ->searchable(),
                TextColumn::make('state.country.name')
                    ->label('Pais')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('postal_code')
                    ->label('Codigo Postal')
                    ->searchable(),
            ])
            ->filters([
                //
                SelectFilter::make('state_id')
                    ->relationship('state', 'name')
                    ->label('Provincia'),
                SelectFilter::make('state.country.name')
                    ->relationship('state.country', 'name')
                    ->label('Pais'),
            ])
            ->recordActions([
                GlobalActionGroup::make([
                    GlobalViewAction::make(),
                    GlobalEditAction::make(),
                    AdminNotifier::notifyAction(GlobalDeleteAction::make(), null, 'eliminó', ['name'], 'Ciudades'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    AdminNotifier::notifyBulkAction(DeleteBulkAction::make(), 'eliminó', ['name'], 'Ciudades'),
                ]),
            ]);
    }
}
