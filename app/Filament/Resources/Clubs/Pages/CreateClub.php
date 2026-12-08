<?php

namespace App\Filament\Resources\Clubs\Pages;

use App\Filament\Resources\Clubs\ClubResource;
use App\Models\City;
use App\Services\AdminNotifier;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Componente administrativo CreateClub integrado al ciclo de vida y autorización de Filament. */
class CreateClub extends CreateRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = ClubResource::class;

    /** Título de presentación del componente o página. */
    protected static ?string $title = 'Nuevo Club';

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: CreateClub.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Normaliza los datos del formulario antes de crear el registro. Contexto: CreateClub.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = Auth::user();

        // 1. Verificamos si el usuario tiene el rol de Federación
        // Shield requiere el trait HasRoles en el modelo User [3]
        if ($user->hasRole('Federacion')) {

            /**
             * 2. Validamos la jerarquía definida:
             * city.state.federation.short_name
             */
            $cityId = $data['city_id'] ?? null;
            $city = $cityId ? City::with('state.federation')->find($cityId) : null;

            // 3. Comprobamos si la ciudad elegida pertenece a su federación
            if ($cityId && (! $city || $city->state?->federation?->short_name !== $user->username)) {

                // Si no hay coincidencia, lanzamos un error de validación en el formulario
                throw ValidationException::withMessages([
                    'city_id' => 'No tienes permiso para crear clubes en una ubicación que no pertenece a tu federación.',
                ]);
            }
        }

        /**
         * Si el usuario es Super Admin u otro rol,
         * el flujo continuará normalmente.
         */
        return $data;
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores al alta del registro. Contexto: CreateClub.
     */
    protected function afterCreate(): void
    {
        AdminNotifier::send($this, $this->record, 'creó', ['name']);
    }
}
