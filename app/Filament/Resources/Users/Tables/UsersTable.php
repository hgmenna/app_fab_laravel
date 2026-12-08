<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Actions\GlobalActionGroup;
use App\Filament\Actions\GlobalDeleteAction;
use App\Filament\Actions\GlobalEditAction;
use App\Filament\Actions\GlobalViewAction;
use App\Services\AdminNotifier;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Presentación UsersTable: reúne columnas, filtros y controles del listado. */
class UsersTable
{
    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: UsersTable.
     */
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable(),
                TextColumn::make('email_verified_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('disciplineAssignments.discipline.name')
                    ->label('Disciplinas')
                    ->listWithLineBreaks()
                    ->bulleted(),
                TextColumn::make('disciplineAssignments.role.name')
                    ->label('Roles por disciplina')
                    ->listWithLineBreaks()
                    ->bulleted(),
                TextColumn::make('disciplineAssignments.club.name')
                    ->label('Club asignado')
                    ->placeholder('Todos los clubes')
                    ->listWithLineBreaks()
                    ->bulleted(),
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
                    AdminNotifier::notifyAction(GlobalDeleteAction::make(), null, 'eliminó', ['name'], 'Usuarios'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    AdminNotifier::notifyBulkAction(DeleteBulkAction::make(), 'eliminó', ['name'], 'Usuarios'),
                ]),
            ]);
    }
}
