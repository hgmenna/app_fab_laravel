<?php

namespace App\Filament\Resources\Memberships\Pages;

use App\Filament\Resources\Memberships\MembershipResource;
use App\Filament\Resources\Players\PlayerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

/** Componente administrativo ListMemberships integrado al ciclo de vida y autorización de Filament. */
class ListMemberships extends ListRecords
{
    protected static string $resource = MembershipResource::class;

    protected static ?string $title = 'Membresías anuales';

    /**
     * Construye las acciones disponibles en el encabezado de la página. Contexto: ListMemberships.
     */
    protected function getHeaderActions(): array
    {
        return [
            PlayerResource::renewClubMembershipsAction(),
            CreateAction::make()
                ->label('Configurar nuevo año')
                ->visible(fn (): bool => Auth::user()?->hasRole('super-admin') ?? false),
        ];
    }
}
