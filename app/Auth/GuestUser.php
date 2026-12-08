<?php

namespace App\Auth;

use App\Models\User;
use Spatie\Permission\Models\Role;

/** Identidad virtual del visitante público que hereda únicamente los permisos del rol Jugador. */
class GuestUser extends User
{
    /** Valores iniciales de atributos antes de hidratar un registro persistido. */
    protected $attributes = [
        'name' => 'Público',
        'email' => 'guest@example.com',
    ];

    /**
     * Inicializa la identidad sin persistirla y carga el rol Jugador para resolver su autorización pública.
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
