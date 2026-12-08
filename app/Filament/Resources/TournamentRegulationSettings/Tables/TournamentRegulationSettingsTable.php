<?php

namespace App\Filament\Resources\TournamentRegulationSettings\Tables;

use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Presentación TournamentRegulationSettingsTable: reúne columnas, filtros y controles del listado. */
class TournamentRegulationSettingsTable
{
    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: TournamentRegulationSettingsTable.
     */
    public static function configure(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('discipline.name')->label('Disciplina')->searchable()->sortable(),
            TextColumn::make('minimum_distance_km')->label('Distancia mínima')->suffix(' km'),
            IconColumn::make('check_non_official_distance')->label('Control de distancia')->boolean(),
            IconColumn::make('block_non_official_against_official_same_state')->label('Oficial por provincia')->boolean(),
            IconColumn::make('check_club_category_quota')->label('Cupo por club/categoría')->boolean(),
            TextColumn::make('max_non_official_tournaments_per_category')->label('Máximo')->placeholder('—'),
            TextColumn::make('club_category_period_months')->label('Período')->suffix(' meses')->placeholder('—'),
            IconColumn::make('enabled')->label('Activo')->boolean(),
            TextColumn::make('effective_from')->label('Desde')->date(config('cliente.formato_fecha')),
            TextColumn::make('effective_until')->label('Hasta')->date(config('cliente.formato_fecha')),
        ])->recordActions([
            EditAction::make(),
            AdminNotifier::notifyAction(
                DeleteAction::make(),
                null,
                'eliminó',
                ['discipline.name'],
                'Configuración reglamentaria',
            ),
        ]);
    }
}
