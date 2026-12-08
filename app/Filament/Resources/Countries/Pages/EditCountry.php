<?php

namespace App\Filament\Resources\Countries\Pages;

use App\Filament\Resources\Countries\CountryResource;
use App\Services\AdminNotifier;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

/** Componente administrativo EditCountry integrado al ciclo de vida y autorización de Filament. */
class EditCountry extends EditRecord
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = CountryResource::class;

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: EditCountry.
     */
    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            AdminNotifier::notifyAction(DeleteAction::make(), $this, 'eliminó', ['name']),
        ];
    }

    /**
     * Define el destino después de completar la operación conservando el contexto administrativo. Contexto: EditCountry.
     */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Ejecuta las notificaciones y tareas posteriores a la actualización del registro. Contexto: EditCountry.
     */
    protected function afterSave(): void
    {
        AdminNotifier::send($this, $this->record, 'actualizó', ['name']);
    }
}
