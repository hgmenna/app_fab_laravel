<?php

namespace App\Filament\Resources\Tournaments\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use App\Filament\Resources\TournamentRegistrations\Schemas\TournamentRegistrationForm;
use App\Filament\Resources\TournamentRegistrations\Tables\TournamentRegistrationsTable;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;

/** Componente administrativo RegistrationsRelationManager integrado al ciclo de vida y autorización de Filament. */
class RegistrationsRelationManager extends RelationManager
{
    /** Relación Eloquent administrada desde el registro padre. */
    protected static string $relationship = 'registrations';
    /** Etiqueta visible del recurso o página en la navegación. */
    protected static ?string $navigationLabel = 'Inscripciones';


    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: RegistrationsRelationManager.
     */
    public function form(Schema $schema): Schema
    {

        return TournamentRegistrationForm::configure($schema, $this->ownerRecord);

    }

    /**
     * Configura columnas, filtros y acciones del listado del recurso. Contexto: RegistrationsRelationManager.
     */
    public function table(Table $table): Table
    {
        $tournament = $table->getLivewire()->ownerRecord;
        return TournamentRegistrationsTable::configure($table, $tournament);
            
    }
    

    /**
     * Construye las pestañas de consulta a partir del contexto y los filtros de la pantalla.
     */
    public function getTabs(): array
    {
        $tournament = $this->ownerRecord;

         // 1. Definimos la pestaña para "Todos" los inscritos
        $tabs = [
            'all' => Tab::make('Todos los Inscritos')
                ->badge($tournament->registrations()->count())
                // No aplicamos modifyQueryUsing para que no filtre por slot_id y muestre todo
        ];

        // 2. Generamos las pestañas por cada slot (horario) como ya lo hacías
        $slotTabs = $tournament->slots
            ->filter(fn ($slot) => $slot->is_active && $slot->starts_at !== null && $slot->max_players !== null)
            ->mapWithKeys(function ($slot) {
                $current = $slot->registrations()->count();
                $max = $slot->max_players;

                return [
                    "slot_{$slot->id}" => Tab::make($slot->name)
                        ->badge("{$current} / {$max}")
                        ->modifyQueryUsing(fn ($query) => $query->where('tournament_slot_id', $slot->id)),
                ];
            })
            ->toArray();

        // 3. Combinamos ambas partes: la pestaña general y las específicas
        return array_merge($tabs, $slotTabs);
    }

   /**
    * Entrega el encabezado del listado relacionado con el registro padre.
    */
   public function getTableHeading(): string|Htmlable|null
   {
        return 'Inscripciones';
   }

}
