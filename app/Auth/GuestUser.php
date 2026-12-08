<?php

namespace App\Auth;

use App\Models\User;
use Spatie\Permission\Models\Role;

/** Componente GuestUser del módulo Auth: encapsula su responsabilidad dentro de la aplicación. */
class GuestUser extends User
{
    protected $attributes = [
        'name' => 'Público',
        'email' => 'guest@example.com',
    ];

    /**
     * Recibe las dependencias del contenedor; no consulta ni modifica la competencia al construir el servicio.
     */
    public function __construct()
    {
        parent::__construct();

        // Cargar el rol "Jugador" y asignarlo como relación
        $role = Role::where('name', 'Jugador')->first();

        if ($role) {
            // Simula que el invitado tiene el rol Jugador
            $this->setRelation('roles', collect([$role]));
        }
    }

    /**
     * ID virtual para que Filament/Livewire no rompan.
     */
    public function getAuthIdentifier()
    {
        return 0;
    }

    /**
     * Define el campo utilizado por el proveedor de autenticación para identificar al usuario invitado.
     */
    public function getAuthIdentifierName()
    {
        return 'id';
    }
}
