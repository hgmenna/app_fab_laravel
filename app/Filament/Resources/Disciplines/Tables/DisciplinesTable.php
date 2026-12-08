<?php

namespace App\Filament\Resources\Disciplines\Tables;

use App\Filament\Actions\GlobalActionGroup;
use App\Filament\Actions\GlobalDeleteAction;
use App\Filament\Actions\GlobalEditAction;
use App\Filament\Actions\GlobalViewAction;
use App\Services\AdminNotifier;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Presentación DisciplinesTable: reúne columnas, filtros y controles del listado. */
class DisciplinesTable
{
    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: DisciplinesTable.
     */
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable(),
                TextColumn::make('code')
                    ->label('Abreviatura')
                    ->searchable(),
                TextColumn::make('short_name')
                    ->label('Nombre corto')
                    ->searchable(),
                IconColumn::make('active')
                    ->label('Activa')
                    ->boolean(),
                TextColumn::make('affiliation_mode')
                    ->label('Afiliación')
                    ->formatStateUsing(fn (string $state): string => $state === 'direct'
                        ? 'Directa nacional'
                        : 'Provincial'),
                TextColumn::make('directFederation.short_name')
                    ->label('Federación directa')
                    ->placeholder('Según club'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                GlobalActionGroup::make([
                    GlobalViewAction::make(),
                    GlobalEditAction::make(),
                    AdminNotifier::notifyAction(GlobalDeleteAction::make(), null, 'eliminó', ['name'], 'Disciplinas'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    AdminNotifier::notifyBulkAction(DeleteBulkAction::make(), 'eliminó', ['name'], 'Disciplinas'),
                ]),
            ]);
    }
}
