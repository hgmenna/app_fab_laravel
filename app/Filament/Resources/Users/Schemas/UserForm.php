<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Esquema UserForm: reúne campos y validaciones de presentación del formulario. */
class UserForm
{
    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: UserForm.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre de Usuario')
                    ->required(),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required(),
                Select::make('roles')
                    ->relationship('roles', 'name')
                    ->label('Roles globales')
                    ->helperText('Reservado para superadministradores y accesos generales sin límite de disciplina.')
                    ->multiple()
                    ->preload()
                    ->searchable(),
                Repeater::make('disciplineAssignments')
                    ->relationship('disciplineAssignments')
                    ->label('Accesos por disciplina')
                    ->helperText('El usuario puede tener varias disciplinas y un rol Shield diferente en cada una.')
                    ->schema([
                        Select::make('discipline_id')
                            ->relationship('discipline', 'name', fn ($query) => $query->where('active', true)->orderBy('name'))
                            ->label('Disciplina')
                            ->required()
                            ->distinct()
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                            ->searchable()
                            ->preload(),
                        Select::make('role_id')
                            ->relationship('role', 'name', fn ($query) => $query->where('guard_name', 'web')->where('name', '!=', 'super-admin')->orderBy('name'))
                            ->label('Rol de Filament Shield')
                            ->required()
                            ->searchable()
                            ->preload(),
                        Select::make('club_id')
                            ->relationship('club', 'name', fn ($query) => $query->orderBy('name'))
                            ->label('Club asignado')
                            ->helperText('Al seleccionar un club, el rol solo podrá operar con datos de ese club. Para el rol dirigente de club este campo es obligatorio.')
                            ->searchable()
                            ->preload()
                            ->required(fn ($get): bool => \App\Models\Role::query()
                                ->whereKey($get('role_id'))
                                ->where('name', 'dirigente-club')
                                ->exists()),
                        Toggle::make('is_active')->label('Activo')->default(true),
                    ])
                    ->columns(4)
                    ->defaultItems(0)
                    ->addActionLabel('Agregar disciplina')
                    ->columnSpanFull(),
                DateTimePicker::make('email_verified_at')
                    ->label('Fecha verificacion Mail'),
                TextInput::make('password')
                    ->label('Contraseña')
                    ->password()
                    ->revealable() // Permite ver la clave mientras se escribe [6]

                    // 1. Visibilidad dinámica: Solo Super-Admin o el propio Usuario
                    ->visible(function (string $operation, ?Model $record) {
                        // En la creación, el campo debe ser visible para el administrador
                        if ($operation === 'create') {
                            return true;
                        }

                        $user = Auth::user();

                        // El super-admin puede ver el campo siempre [5]
                        if ($user->name === 'super-admin') {
                            return true;
                        }

                        // El usuario solo puede ver el campo si el registro editado es el suyo [3]
                        return $record && $user->id === $record->id;
                    })

                    // 2. Solo obligatorio al crear un nuevo usuario [3]
                    ->required(fn (string $operation): bool => $operation === 'create')

                    // 3. Evita borrar la contraseña actual si el campo se deja vacío al editar
                    ->dehydrated(fn ($state) => filled($state)
                    ),
            ]);
    }
}
