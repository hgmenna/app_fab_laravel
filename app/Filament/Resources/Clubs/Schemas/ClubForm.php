<?php

namespace App\Filament\Resources\Clubs\Schemas;

use App\Models\City;
use App\Models\Country;
use App\Models\State;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

/** Esquema ClubForm: reúne campos y validaciones de presentación del formulario. */
class ClubForm
{
    /**
     * Define los campos, relaciones y validaciones del formulario del recurso. Contexto: ClubForm.
     */
    public static function getFormSchema(): array
    {
        return [
            Section::make()
                ->heading('Información básica')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Nombre')
                        ->columnSpan(2)
                        ->required(),
                    TextInput::make('short_name')
                        ->label('Sigla')
                        ->columnSpan(1)
                        ->default(null),
                    TextInput::make('tax_id')
                        ->default(null)
                        ->maxLength(14)
                        ->mask('99-999999999-9', true)
                        ->label('CUIT')
                        ->columnSpan(1),
            ]),

            Section::make()
                ->heading('Información de contacto')
                    ->columns(6)
                ->schema([
                    TextInput::make('phone')
                        ->label('Teléfono')
                        ->columnSpan(2)
                        ->tel()
                        ->default(null),
                    TextInput::make('mail_contact')
                        ->email()
                        ->default(null)
                        ->columnSpan(4)
                        ->label('Correo electronico'),
                    TextInput::make('website')
                        ->url()
                        ->default(null)
                        ->label('Sitio web')
                        ->columnSpan(3),
                    TextInput::make('contact_person')
                        ->default(null)
                        ->label('Persona de contacto')
                        ->columnSpan(3),
            ]),
            Section::make('Datos bancarios para torneos')
                ->description('Se utilizarán como cuenta de destino cuando este club organice un torneo que requiera pago.')
                ->columns(4)
                ->schema([
                    TextInput::make('bank_account_holder')->label('Titular de la cuenta')->columnSpan(2),
                    TextInput::make('bank_tax_id')->label('CUIT/CUIL del titular')->maxLength(20),
                    TextInput::make('bank_name')->label('Banco'),
                    TextInput::make('bank_account_type')->label('Tipo de cuenta'),
                    TextInput::make('bank_account_number')->label('Número de cuenta'),
                    TextInput::make('bank_cbu')->label('CBU/CVU')->length(22)->rule('regex:/^\d{22}$/'),
                    TextInput::make('bank_alias')->label('Alias'),
                    TextInput::make('bank_treasury_email')->label('Correo de Tesorería')->email()->columnSpan(2),
                    Textarea::make('bank_transfer_instructions')->label('Instrucciones para la transferencia')->columnSpanFull(),
                ]),

            Section::make()
                ->heading('Domicilio')
                ->columns([
                    'sm' => 1,
                    'md' => 1,
                    'lg' => 4
                ])
                ->schema([
                    TextInput::make('address')
                        ->label('Dirección')
                        ->columnSpan(4)
                        ->default(null),
                    Select::make('country_id')
                        ->label('País')
                        ->columnSpan(2)
                        ->options(Country::pluck('name', 'id'))
                        ->default(function () {
                            return Country::where('name', config('cliente.pais_nombre'))->value('id');
                        })
                        ->getOptionLabelUsing(fn ($value) => \App\Models\Country::find($value)?->name)
                        ->searchable()
                        ->live()
                        ->dehydrated(false)
                        ->afterStateHydrated(function ($state, callable $set, $record) {
                            if($record) {
                                $record->loadMissing('city.state.country');
                                $set('country_id', $record->city?->state?->country_id);
                            }
                        })
                        ->afterStateUpdated(function ($state, callable $set) {
                            $set('state_id', null);
                            $set('city_id', null);
                            $set('federation_name', null);
                        }),
                    Select::make('state_id')
                        ->label('Provincia')
                        ->columnSpan(2)
                        ->options(function (callable $get) {
                            $countryId = $get('country_id');

                            if (!$countryId) {
                                return [];
                            }

                            return State::where('country_id', $countryId)
                                ->pluck('name', 'id')
                                ->toArray();
                        })
                        ->getOptionLabelUsing(fn ($value) => State::find($value)?->name)
                        ->searchable()
                        ->live()
                        ->dehydrated(false) // no se guarda en clubs
                        ->afterStateHydrated(function ($state, callable $set, $record) {
                            // reconstruir state desde city
                            if ($record?->city?->state_id) {
                                $set('state_id', $record->city->state_id);
                            }
                        })
                        ->afterStateUpdated(function ($state, callable $set) {
                            // resetear ciudad
                            $set('city_id', null);

                            // cargar federación desde state
                            $stateModel = State::with('federation')->find($state);
                            $set('federation_name', $stateModel?->federation?->name);
                        }),
                    Select::make('city_id')
                        ->label('Ciudad')
                        ->columnSpan([
                            'lg' => 2,
                            'md' => 3,
                            'sm' => 3
                        ])
                        ->searchable()
                        ->live()
                         ->options(function (callable $get) {
                            $stateId = $get('state_id');

                            if (!$stateId) return [];

                            return City::where('state_id', $stateId)
                                ->pluck('name', 'id')
                                ->toarray();
                        })
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label('Ciudad')
                                ->required()
                                ->maxLength(100),
                            TextInput::make('postal_code')
                                ->label('Código postal')
                                ->numeric()
                                ->nullable(),
                        ])
                        ->createOptionUsing(function (array $data, Get $get): int {
                            $state = State::query()->find((int) $get('state_id'));

                            if (! $state) {
                                throw ValidationException::withMessages([
                                    'state_id' => 'Seleccioná una provincia antes de crear la ciudad.',
                                ]);
                            }

                            $name = mb_strtoupper(trim((string) $data['name']));
                            $existingCity = City::query()
                                ->where('state_id', $state->getKey())
                                ->whereRaw('UPPER(TRIM(name)) = ?', [$name])
                                ->first();

                            if ($existingCity) {
                                return (int) $existingCity->getKey();
                            }

                            return (int) City::query()->create([
                                'name' => $name,
                                'postal_code' => $data['postal_code'] ?? null,
                                'country_id' => $state->country_id,
                                'state_id' => $state->getKey(),
                                'is_active' => true,
                            ])->getKey();
                        })
                        ->placeholder('SIN ASIGNAR')
                        ->helperText('La ubicación es opcional para salas o instituciones sin sede registrada.'),
                    TextInput::make('federation_name')
                        ->label('Federación')
                        ->columnSpan(2)
                        ->disabled()
                        ->dehydrated(false),
                ]),
            Section::make()
                ->columns(4)
                ->schema([
                    Textarea::make('notes')
                        ->label('Observaciones')
                        ->columnSpan(2)
                        ->default(null)
                        ->columnSpanFull(),
                    FileUpload::make('logo_path')
                        ->default(null)
                        ->label('Logo')
                        ->disk('public_path')
                        ->columnSpan(3)
                        ->image() // valida que sea imagen
                        ->directory('logos/clubs') // carpeta donde se guarda
                        ->visibility('public') // permite mostrarlo
                        ->imageEditor() // opcional: editor integrado
                        ->previewable(true), // muestra la miniatura,
                    Toggle::make('is_active')
                        ->label('Activo')
                        ->columnSpan(1)
                        ->default(true)
                        ->required(),
                    
                ]),
        ];
    }

    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: ClubForm.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::getFormSchema());
    }
}
