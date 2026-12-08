<?php

namespace App\Filament\Pages\Auth;

use Filament\Forms\Components\TextInput;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

/** Componente administrativo Login integrado al ciclo de vida y autorización de Filament. */
class Login extends BaseLogin
{
    /**
     * Configura los campos y validaciones de entrada del formulario. Contexto: Login.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
        ->components([
             // Usamos el helper del nombre de usuario que ya definiste abajo
            $this->getNameFormComponent(), 

            // Usamos el helper de la base para que incluya el link de "olvidé mi contraseña"
            $this->getPasswordFormComponent()
                ->label('Contraseña'), // <--- Solo cambiamos la etiqueta

            // Usamos el helper para el checkbox de recordarme
            $this->getRememberFormComponent()
                ->label('Recordarme'),
        ])
        ->statePath('data');
    }

    /**
     * Construye el campo de identificación utilizado en el formulario de acceso.
     */
    protected function getNameFormComponent(): Component
    {
        return TextInput::make('name') // Cambia 'email' por el nombre de tu columna
            ->label('Nombre de usuario')
            ->required()
            ->autocomplete()
            ->autofocus();
    }

    /**
     * Convierte los valores del formulario en las credenciales que recibe el autenticador.
     */
    protected function getCredentialsFromFormData(array $data): array
    {
        return [
            'name' => $data['name'],
            'password' => $data['password'],
        ];
    }
}
