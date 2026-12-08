<?php

namespace App\Filament\Resources\Players\Pages;

use App\Filament\Resources\Players\PlayerResource;
use Filament\Resources\Pages\CreateRecord;
use App\Services\AdminNotifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;


/** Componente administrativo CreatePlayer integrado al ciclo de vida y autorización de Filament. */
class CreatePlayer extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = PlayerResource::class;

    /**
     * Normaliza los datos del formulario antes de crear el registro. Contexto: CreatePlayer.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = Auth::user();
        $disciplineId = $data['discipline_id'] ?? null;

        if ($user?->hasClubScopeForDiscipline($disciplineId, 'Create:Player')
            && ! in_array((int) ($data['club_id'] ?? 0), $user->allowedClubIds('Create:Player', $disciplineId), true)) {
            throw ValidationException::withMessages([
                'data.club_id' => 'Solo podés crear jugadores para el club asignado a tu usuario.',
            ]);
        }

        return $data;
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreatePlayer.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreatePlayer.
     */
    protected function afterCreate(): void
    {
        // $this->record es el modelo recién creado
        AdminNotifier::send($this, $this->record, 'creó', ['last_name', 'first_name']);
    }
}
