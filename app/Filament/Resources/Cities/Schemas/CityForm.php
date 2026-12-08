<?php

namespace App\Filament\Resources\Cities\Schemas;

use Filament\Schemas\Schema;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Select;
use App\Models\Country;

/** Esquema CityForm: reúne campos y validaciones de presentación del formulario. */
class CityForm
{
    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: CityForm.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::schema());
    }

    /**
     * Construye el esquema de entrada utilizado por el formulario consumidor. Contexto: CityForm.
     */
    public static function schema(): array
    {
        return [
            TextInput::make('name')
                ->label('Ciudad')
                ->required(),
            Select::make('country_id')
                ->required()
                ->label('País')
                ->searchable()
                ->live()
                ->options(Country::pluck('name', 'id')->toArray())
                ->default(function () {
                    return \App\Models\Country::where('name', config('cliente.pais_nombre'))->value('id');
                })
                ->afterStateUpdated(function ($state, callable $set) {
                    $set('state_id', null);
                }),
            Select::make('state_id')
                ->relationship('state', 'name')
                ->label('Provincia')
                ->required()
                ->options(function (callable $get) {
                        $countryId = $get('country_id');

                        if (!$countryId) return [];

                        return \App\Models\State::where('country_id', $countryId)
                            ->pluck('name', 'id')
                            ->toarray();
                    })
                ->reactive(),

            TextInput::make('postal_code')
                ->label('Código Postal')
                ->numeric()
                ->nullable(),

            TextInput::make('latitude')
                ->label('Latitud')
                ->numeric(),

            TextInput::make('longitude')
                ->label('Longitud')
                ->numeric(),

            Toggle::make('is_active')
                ->label('¿Está activa?')
                ->default(true)
                ->required(),
        ];
    }
}
