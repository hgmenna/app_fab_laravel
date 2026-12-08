<?php

namespace App\Filament\Resources\Players\Schemas;

use App\Filament\Resources\Clubs\Schemas\ClubForm;
use App\Models\Discipline;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/** Esquema PlayerForm: reúne campos y validaciones de presentación del formulario. */
class PlayerForm
{
    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: PlayerForm.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->heading('Información del jugador')
                    ->columns(6)
                    ->schema([
                        TextInput::make('first_name')
                            ->label('Nombre')
                            ->columnSpan(3)
                            ->extraAttributes(['style' => 'text-transform: uppercase'])
                            ->required(),
                        TextInput::make('last_name')
                            ->label('Apellido')
                            ->columnSpan(3)
                            ->extraAttributes(['style' => 'text-transform: uppercase'])
                            ->required(),
                        TextInput::make('email')
                            ->label('Correo Electronico')
                            ->email()
                            ->columnSpan(3)
                            ->default(null),
                        TextInput::make('phone')
                            ->label('Teléfono')
                            ->columnSpan(3)
                            ->tel()
                            ->default(null),
                        TextInput::make('document_number')
                            ->label('Número de documento')
                            ->columnSpan(3)
                            ->default(null),
                        TextInput::make('document_type')
                            ->label('Tipo de documento')
                            ->columnSpan(3)
                            ->default(null),
                        TextInput::make('nationality')
                            ->label('Nacionalidad')
                            ->columnSpan(2)
                            ->default(null),
                        DatePicker::make('birth_date')
                            ->label('Fecha de nacimiento')
                            ->columnSpan(2),
                        TextInput::make('gender')
                            ->columnSpan(1)
                            ->default(null),
                    ]),
                Section::make()
                    ->heading('Información Federativa')
                    ->columns(6)
                    ->schema([
                        Select::make('discipline_id')
                            ->relationship('discipline', 'name', fn ($query) => Auth::user()?->scopeDisciplineQuery($query->where('active', true), 'Create:Player'))
                            ->label('Disciplina')
                            ->helperText('La disciplina determina si la afiliación es territorial o directa a la federación nacional.')
                            ->preload()
                            ->searchable()
                            ->default(fn () => Auth::user()?->defaultDisciplineId('Create:Player'))
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('category_id', null))
                            ->columnSpan(6),
                        Select::make('club_id')
                            ->relationship('club', 'name', function ($query, Get $get) {
                                $user = Auth::user();

                                if ($user?->hasClubScopeForDiscipline($get('discipline_id'), 'Create:Player')) {
                                    $query->whereKey($user->allowedClubIds('Create:Player', $get('discipline_id')) ?: [-1]);
                                }
                            })
                            ->label('Club / sala')
                            ->columnSpan(6)
                            ->preload()
                            ->default(fn (Get $get) => Auth::user()?->defaultClubId('Create:Player', $get('discipline_id')))
                            ->live()
                            ->createOptionForm(fn (Schema $schema) => ClubForm::configure($schema))
                            ->required(fn (Get $get): bool => ! Discipline::query()
                                ->find($get('discipline_id'))?->allowsIndependentAffiliates())
                            ->placeholder('AFILIADO INDEPENDIENTE')
                            ->helperText('En Pool puede dejarse vacío para registrar un afiliado independiente.')
                            ->searchable(),
                        Select::make('category_id')
                            ->relationship(
                                'category',
                                'name',
                                fn ($query, Get $get) => $query->where('discipline_id', $get('discipline_id'))
                            )
                            ->label('Categoría')
                            ->columnSpan(4)
                            ->disabled(fn (Get $get): bool => ! $get('discipline_id'))
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Activo')
                            ->inline(false)
                            ->columnSpan(1)
                            ->required(),
                        Toggle::make('is_enabled_to_compete')
                            ->label('Habilitado')
                            ->inline(false)
                            ->columnSpan(1)
                            ->disabled(fn () => ! Auth::user()->canGloballyOrInAnyDiscipline('EditField')),
                        FileUpload::make('photo_path')
                            ->label('Foto del jugador')
                            ->columnSpan(3)
                            ->image()
                            ->helperText('Podés seleccionar una imagen o usar el botón «Tomar foto con cámara».')
                            ->extraInputAttributes(['capture' => 'user'])
                            ->disk('public_path')
                            ->directory('players')
                            ->visibility('public')
                            ->imageEditor()
                            ->previewable(true)
                            ->default(null),
                        ViewField::make('camera_capture')
                            ->label('Cámara')
                            ->view('filament.forms.components.player-camera-capture')
                            ->dehydrated(false)
                            ->columnSpan(3),
                        Textarea::make('notes')
                            ->default(null)
                            ->columnSpan(3),
                    ]),
            ]);
    }
}
