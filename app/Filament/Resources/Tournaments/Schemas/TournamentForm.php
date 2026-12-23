<?php

namespace App\Filament\Resources\Tournaments\Schemas;

use App\Filament\Resources\Tournaments\TournamentResource;
use App\Models\Category;
use App\Models\Club;
use App\Models\Discipline;
use App\Models\DisciplineModality;
use App\Models\State;
use App\Models\Tournament;
use App\Models\TournamentType;
use App\Services\TournamentRegulationService;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** Formulario de configuración del torneo y sus modalidades; reúne los datos sin ejecutar la competencia desde la vista. */
class TournamentForm
{
    /**
     * Construye el esquema de campos del formulario y delega validaciones deportivas y persistencia al dominio.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // ───────────────────────────────── Datos del torneo
                Tabs::make('Tabs')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Datos del Torneo')
                            ->columns(12)
                            ->columnSpanFull()
                            ->schema([

                                TextInput::make('name')
                                    ->label('Nombre del torneo')
                                    ->columnSpan(4)
                                    ->required()
                                    ->reactive(),

                                Select::make('discipline_id')
                                    ->label('Disciplina')
                                    ->options(fn () => Auth::user()?->scopeDisciplineQuery(Discipline::query(), 'Create:Tournament')->orderBy('name')->pluck('name', 'id') ?? [])
                                    ->columnSpan(3)
                                    ->searchable()
                                    ->required()
                                    ->default(fn () => Auth::user()?->defaultDisciplineId('Create:Tournament'))
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set): void {
                                        $set('tournament_type_id', null);
                                        $set('stage_number', null);
                                        $set('categories', []);
                                        $set('tournamentModalities', []);
                                        $set('manual_route_checks', []);

                                        $clubId = Auth::user()?->defaultClubId('Create:Tournament', $state);

                                        if ($clubId) {
                                            $set('organizer_club_id', $clubId);
                                            $set('venue_type', 'club');
                                            $set('venue_id', $clubId);
                                            $club = Club::find($clubId);
                                            if (filled($club?->contact_person) && filled($club?->phone)) {
                                                $set('contacts', [[
                                                    'name' => $club->contact_person,
                                                    'phone' => $club->phone,
                                                    'sort_order' => 0,
                                                ]]);
                                            }
                                        }
                                    }),

                                Select::make('status')
                                    ->label('Estado del torneo')
                                    ->options([
                                        'draft' => 'Borrador',
                                        'published' => 'Publicado',
                                        'in_progress' => 'En curso',
                                        'finished' => 'Finalizado',
                                        'cancelled' => 'Cancelado',
                                    ])
                                    ->default('published')
                                    ->required()
                                    ->native(false)
                                    ->helperText('Publicado es el estado habitual para un torneo visible.')
                                    ->columnSpan(2),

                                Select::make('organizer_club_id')
                                    ->label('Club organizador')
                                    ->options(function (Get $get) {
                                        $query = Club::query()->orderBy('name');
                                        $user = Auth::user();
                                        if ($user?->hasClubScopeForDiscipline($get('discipline_id'), 'Create:Tournament')) {
                                            $query->whereKey($user->allowedClubIds('Create:Tournament', $get('discipline_id')) ?: [-1]);
                                        }
                                        return $query->pluck('name', 'id');
                                    })
                                    ->default(fn (Get $get) => Auth::user()?->defaultClubId('Create:Tournament', $get('discipline_id')))
                                    ->searchable()->preload()->live()->native(false)->columnSpan(5)
                                    ->helperText('Define el club responsable, la cuenta bancaria y el contacto inicial del torneo.')
                                    ->afterStateUpdated(function ($state, Set $set, Get $get): void {
                                        if (! $state || filled($get('contacts'))) {
                                            return;
                                        }
                                        $club = Club::find($state);
                                        if (filled($club?->contact_person) && filled($club?->phone)) {
                                            $set('contacts', [[
                                                'name' => $club->contact_person,
                                                'phone' => $club->phone,
                                                'sort_order' => 0,
                                            ]]);
                                        }
                                    }),

                                Select::make('venue_type')
                                    ->label('Tipo de sede')
                                    ->options(fn (Get $get): array => Auth::user()?->hasClubScopeForDiscipline($get('discipline_id'), 'Create:Tournament')
                                        ? ['club' => 'Club registrado']
                                        : [
                                            'club' => 'Club registrado',
                                            'external' => 'Sede no registrada',
                                            'unassigned' => 'Sin asignar',
                                        ])
                                    ->default(fn (): string => Auth::user()?->defaultClubId('Create:Tournament') ? 'club' : 'unassigned')
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, Set $set): void {
                                        $set('manual_route_checks', []);

                                        if ($state !== 'club') {
                                            $set('venue_id', null);
                                        }

                                        if ($state !== 'external') {
                                            $set('external_venue_name', null);
                                            $set('external_venue_address', null);
                                            $set('external_venue_city', null);
                                            $set('external_venue_state_id', null);
                                        }

                                        if ($state === 'external') {
                                            $set('non_official_logo_source', 'venue_federation');
                                        }
                                    })
                                    ->native(false)
                                    ->columnSpan(3),

                                Select::make('venue_id')
                                    ->label('Club sede')
                                    ->options(function (Get $get) {
                                        $query = Club::query()->orderBy('name');
                                        $user = Auth::user();

                                        if ($user?->hasClubScopeForDiscipline($get('discipline_id'), 'Create:Tournament')) {
                                            $query->whereKey($user->allowedClubIds('Create:Tournament', $get('discipline_id')) ?: [-1]);
                                        }

                                        return $query->pluck('name', 'id');
                                    })
                                    ->columnSpan(5)
                                    ->searchable()
                                    ->default(fn (Get $get) => Auth::user()?->defaultClubId('Create:Tournament', $get('discipline_id')))
                                    ->required(fn (Get $get): bool => $get('venue_type') === 'club')
                                    ->visible(fn (Get $get): bool => $get('venue_type') === 'club')
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set, Get $get): void {
                                        $set('manual_route_checks', []);
                                        if ($state && ! $get('organizer_club_id')) {
                                            $set('organizer_club_id', $state);
                                            $club = Club::find($state);
                                            if (filled($club?->contact_person) && filled($club?->phone) && blank($get('contacts'))) {
                                                $set('contacts', [[
                                                    'name' => $club->contact_person,
                                                    'phone' => $club->phone,
                                                    'sort_order' => 0,
                                                ]]);
                                            }
                                        }
                                    })
                                    ->native(false),

                                TextInput::make('external_venue_name')
                                    ->label('Nombre de la sede')
                                    ->placeholder('Casino, sede gubernamental u otra')
                                    ->required(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->visible(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->maxLength(255)
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('manual_route_checks', []))
                                    ->columnSpan(5),

                                TextInput::make('external_venue_address')
                                    ->label('Domicilio de la sede')
                                    ->required(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->visible(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->maxLength(255)
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('manual_route_checks', []))
                                    ->columnSpan(4),

                                TextInput::make('external_venue_city')
                                    ->label('Localidad')
                                    ->required(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->visible(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->maxLength(255)
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('manual_route_checks', []))
                                    ->columnSpan(4),

                                Select::make('external_venue_state_id')
                                    ->label('Provincia')
                                    ->options(fn () => State::orderBy('name')->pluck('name', 'id'))
                                    ->required(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->visible(fn (Get $get): bool => $get('venue_type') === 'external')
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('manual_route_checks', []))
                                    ->native(false)
                                    ->columnSpan(4),

                                Select::make('tournament_type_id')
                                    ->relationship(
                                        name: 'type',
                                        titleAttribute: 'name',
                                        modifyQueryUsing: fn ($query, Get $get) => $query
                                            ->where('discipline_id', $get('discipline_id'))
                                    )
                                    ->label('Tipo de torneo')
                                    ->columnSpan(3)
                                    ->disabled(fn (Get $get): bool => ! $get('discipline_id'))
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set): void {
                                        $set('manual_route_checks', []);
                                        $type = TournamentType::find($state);

                                        if (! $type?->usesFiveQuillasStages()) {
                                            $set('stage_number', null);
                                        }

                                        if ($type && ! $type->is_official) {
                                            $set('non_official_logo_source', 'venue_federation');
                                        }
                                    }),

                                TextInput::make('stage_number')
                                    ->label('Etapa (1 a 4)')
                                    ->numeric()
                                    ->columnSpan(2)
                                    ->minValue(1)
                                    ->maxValue(4)
                                    ->visible(function ($get) {
                                        $typeId = $get('tournament_type_id');

                                        if (! $typeId) {
                                            return false;
                                        }

                                        $type = TournamentType::find($typeId);

                                        return $type?->usesFiveQuillasStages() ?? false;
                                    })
                                    ->required(function ($get) {
                                        $typeId = $get('tournament_type_id');

                                        if (! $typeId) {
                                            return false;
                                        }

                                        $type = TournamentType::find($typeId);

                                        return $type?->usesFiveQuillasStages() ?? false;
                                    }),

                                DatePicker::make('start_date')
                                    ->label('Fecha inicio')
                                    ->columnSpan(3)
                                    ->required()
                                    ->reactive()
                                    ->afterStateUpdated(function ($state, callable $set) {
                                        $set('end_date', $state);
                                        $set('manual_route_checks', []);
                                    })
                                    ->minutesStep(30),

                                DatePicker::make('end_date')
                                    ->label('Fecha fin')
                                    ->columnSpan(3)
                                    ->required()
                                    ->reactive()
                                    ->afterStateUpdated(fn (Set $set) => $set('manual_route_checks', [])),

                                Toggle::make('registration_enabled')
                                    ->label('Inscripción abierta')
                                    ->helperText('Habilita la inscripción pública durante el período indicado.')
                                    ->columnSpan(3)
                                    ->inline(false)
                                    ->live()
                                    ->default(false)
                                    ->afterStateUpdated(function (?bool $state, Set $set): void {
                                        if (! $state) {
                                            $set('registration_open_at', null);
                                            $set('registration_close_at', null);
                                        }
                                    }),

                                DatePicker::make('registration_open_at')
                                    ->label('Apertura de inscripción')
                                    ->columnSpan(3)
                                    ->visible(fn (Get $get): bool => (bool) $get('registration_enabled'))
                                    ->required(fn (Get $get): bool => (bool) $get('registration_enabled'))
                                    ->beforeOrEqual('registration_close_at'),

                                DatePicker::make('registration_close_at')
                                    ->label('Cierre de inscripción')
                                    ->columnSpan(3)
                                    ->visible(fn (Get $get): bool => (bool) $get('registration_enabled'))
                                    ->required(fn (Get $get): bool => (bool) $get('registration_enabled'))
                                    ->afterOrEqual('registration_open_at')
                                    ->beforeOrEqual('start_date'),

                                Toggle::make('registration_selects_slot')
                                    ->label('Elegir horario al inscribirse')->default(true)
                                    ->helperText('Si lo desactivás, las inscripciones quedan sin horario. Podrás armar zonas preliminares y asignar horarios desde las zonas definitivas.')
                                    ->columnSpanFull(),
                                Hidden::make('categories')->default([]),
                                TextInput::make('registration_capacity')->label('Cupo máximo de inscripciones')
                                    ->integer()->minValue(1)->nullable()->placeholder('Ilimitado')
                                    ->columnSpan(4),

                                Toggle::make('is_payment_enabled')
                                    ->label('Requiere Pago')
                                    ->columnSpan(4)
                                    ->inline(false)
                                    ->onColor('success')
                                    ->offColor('danger'),

                                Repeater::make('contacts')
                                    ->relationship('contacts')
                                    ->label('Contactos del torneo')
                                    ->helperText('Opcional. Si agregás contactos, se informarán al usuario para consultas y envío de comprobantes.')
                                    ->schema([
                                        TextInput::make('name')->label('Apellido y nombre')->required()->maxLength(255),
                                        TextInput::make('phone')->label('Teléfono / WhatsApp')->tel()->required()->maxLength(50),
                                        Hidden::make('sort_order')->default(0),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->addActionLabel('Agregar contacto')
                                    ->columnSpanFull(),

                                Toggle::make('regulatory_override')
                                    ->label('Autorizar excepción reglamentaria')
                                    ->helperText('Solo para casos de fuerza mayor. La autorización y todos los incumplimientos quedan auditados.')
                                    ->visible(fn (): bool => Auth::user()?->hasRole('super-admin') ?? false)
                                    ->live()
                                    ->default(false)
                                    ->columnSpan(4),

                                Textarea::make('regulatory_override_reason')
                                    ->label('Motivo de fuerza mayor')
                                    ->visible(fn (Get $get): bool => (Auth::user()?->hasRole('super-admin') ?? false)
                                        && (bool) $get('regulatory_override'))
                                    ->required(fn (Get $get): bool => (bool) $get('regulatory_override'))
                                    ->maxLength(2000)
                                    ->columnSpan(8),
                            ])->disabled(fn () => ! Auth::user()->canGloballyOrInAnyDiscipline('EditField')),

                        Tab::make('Verificación de distancias')
                            ->visible(function (Get $get, ?Tournament $record): bool {
                                $candidate = (new Tournament)->forceFill(collect([
                                    'discipline_id', 'tournament_type_id', 'venue_id', 'venue_type',
                                    'external_venue_name', 'external_venue_address', 'external_venue_city',
                                    'external_venue_state_id', 'start_date', 'end_date', 'categories',
                                ])->mapWithKeys(fn (string $field): array => [$field => $get($field)])->all());
                                $candidate->categories = self::modalityCategoryIds($get('tournamentModalities') ?? []);

                                if ($record) {
                                    $candidate->setAttribute('id', $record->id);
                                    $candidate->exists = true;
                                }

                                return app(TournamentRegulationService::class)
                                    ->distanceVerificationTournaments($candidate)->isNotEmpty();
                            })
                            ->schema([
                                Repeater::make('manual_route_checks')
                                    ->label('Distancias verificadas en Google Maps')
                                    ->helperText('Agregá una fila por cada torneo coincidente indicado por la validación. Abrí la ruta, copiá la distancia mostrada y adjuntá una captura o PDF como comprobante.')
                                    ->defaultItems(0)
                                    ->collapsible()
                                    ->columns(12)
                                    ->schema([
                                        Select::make('conflicting_tournament_id')
                                            ->label('Torneo coincidente')
                                            ->options(function (Get $get, ?Tournament $record): array {
                                                $candidate = (new Tournament)->forceFill([
                                                    'discipline_id' => $get('../../discipline_id'),
                                                    'tournament_type_id' => $get('../../tournament_type_id'),
                                                    'venue_id' => $get('../../venue_id'),
                                                    'venue_type' => $get('../../venue_type'),
                                                    'external_venue_name' => $get('../../external_venue_name'),
                                                    'external_venue_address' => $get('../../external_venue_address'),
                                                    'external_venue_city' => $get('../../external_venue_city'),
                                                    'external_venue_state_id' => $get('../../external_venue_state_id'),
                                                    'start_date' => $get('../../start_date'),
                                                    'end_date' => $get('../../end_date'),
                                                    'categories' => self::modalityCategoryIds($get('../../tournamentModalities') ?? []),
                                                    'status' => $get('../../status') ?? 'draft',
                                                ]);

                                                if ($record) {
                                                    $candidate->setAttribute('id', $record->id);
                                                    $candidate->exists = true;
                                                }

                                                return app(TournamentRegulationService::class)
                                                    ->distanceVerificationTournaments($candidate)
                                                    ->mapWithKeys(fn (Tournament $tournament): array => [
                                                        $tournament->id => implode(' · ', array_filter([
                                                            $tournament->name,
                                                            $tournament->start_date?->format(config('cliente.formato_fecha')),
                                                            $tournament->venueName(),
                                                        ])),
                                                    ])
                                                    ->all();
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->distinct()
                                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                            ->required()
                                            ->live()
                                            ->columnSpan(5),
                                        Placeholder::make('route_link')
                                            ->label('Consulta')
                                            ->content(function (Get $get): HtmlString|string {
                                                $candidate = (new Tournament)->forceFill([
                                                    'venue_id' => $get('../../venue_id'),
                                                    'venue_type' => $get('../../venue_type'),
                                                    'external_venue_name' => $get('../../external_venue_name'),
                                                    'external_venue_address' => $get('../../external_venue_address'),
                                                    'external_venue_city' => $get('../../external_venue_city'),
                                                    'external_venue_state_id' => $get('../../external_venue_state_id'),
                                                ]);
                                                $existing = Tournament::with([
                                                    'venue.city.state.country',
                                                    'externalVenueState.country',
                                                ])->find($get('conflicting_tournament_id'));

                                                if (! $candidate->hasAssignedVenue() || ! $existing?->hasAssignedVenue()) {
                                                    return 'Seleccioná o completá ambas sedes.';
                                                }

                                                $url = app(TournamentRegulationService::class)
                                                    ->googleMapsUrl($candidate, $existing);

                                                return new HtmlString('<a href="'.e($url).'" target="_blank" rel="noopener" class="font-semibold text-primary-600 underline">Abrir ruta en Google Maps</a>');
                                            })
                                            ->columnSpan(3),
                                        TextInput::make('distance_km')
                                            ->label('Distancia mostrada (km)')
                                            ->numeric()
                                            ->minValue(0)
                                            ->step(0.1)
                                            ->suffix('km')
                                            ->required()
                                            ->columnSpan(4),
                                        FileUpload::make('evidence_path')
                                            ->label('Comprobante de Google Maps')
                                            ->helperText('Capturá la ruta, hacé clic en esta área y presioná Ctrl+V. La imagen se carga directamente desde el portapapeles. También podés arrastrar o seleccionar un archivo.')
                                            ->placeholder('Pegá la captura con Ctrl+V o hacé clic para seleccionar un archivo')
                                            ->pasteable()
                                            ->disk('public_path')
                                            ->directory('tournament-regulation-evidence')
                                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                                            ->previewable()
                                            ->openable()
                                            ->maxSize(5120)
                                            ->downloadable()
                                            ->required()
                                            ->columnSpanFull(),
                                    ]),
                            ])->disabled(fn (): bool => ! (Auth::user()?->canGloballyOrInAnyDiscipline('EditField') ?? false)),

                        Tab::make('Publicación')
                            ->columns(12)
                            ->schema([
                                FileUpload::make('flyer_path')
                                    ->label('Flyer del torneo')
                                    ->helperText('Pegá la imagen desde el portapapeles con Ctrl+V, arrastrala o seleccionala desde el dispositivo. Formatos: JPG, PNG o WebP; máximo 10 MB.')
                                    ->placeholder('Pegá el flyer con Ctrl+V o hacé clic para seleccionar una imagen')
                                    ->pasteable()
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                    ->maxSize(10240)
                                    ->directory('tournaments/flyers')
                                    ->disk('public_path')
                                    ->visibility('public')
                                    ->imageEditor()
                                    ->previewable()
                                    ->downloadable()
                                    ->openable()
                                    ->columnSpan(8),

                                Select::make('non_official_logo_source')
                                    ->label('Logo para la publicación')
                                    ->options(fn (Get $get): array => $get('venue_type') === 'external'
                                        ? ['venue_federation' => 'Federación de la provincia de la sede']
                                        : [
                                            'venue_club' => 'Club organizador',
                                            'venue_federation' => 'Federación del club organizador',
                                        ])
                                    ->default('venue_federation')
                                    ->helperText('La imagen se toma automáticamente del club o de su federación cuando se asigne la sede.')
                                    ->visible(function (Get $get): bool {
                                        $type = TournamentType::find($get('tournament_type_id'));

                                        return $type && ! $type->is_official;
                                    })
                                    ->required(function (Get $get): bool {
                                        $type = TournamentType::find($get('tournament_type_id'));

                                        return $type && ! $type->is_official;
                                    })
                                    ->native(false)
                                    ->live()
                                    ->columnSpan(4),

                                Placeholder::make('publication_logo_information')
                                    ->label('Logo institucional')
                                    ->content(function (Get $get): string {
                                        $type = TournamentType::find($get('tournament_type_id'));

                                        if (! $type?->is_official) {
                                            $club = Club::with('city.state.federation')->find($get('venue_id'));
                                            $externalState = State::with('federation')->find($get('external_venue_state_id'));

                                            if ($get('venue_type') === 'external') {
                                                return 'Se utilizará el logo de '
                                                    .($externalState?->federation?->name ?? 'la federación correspondiente a la provincia de la sede').'.';
                                            }

                                            if ($get('non_official_logo_source') === 'venue_club') {
                                                return $club
                                                    ? 'Se utilizará el logo de '.$club->name.'.'
                                                    : 'Se utilizará el logo del club cuando se asigne la sede.';
                                            }

                                            return 'Se utilizará el logo de '
                                                .($club?->city?->state?->federation?->name ?? 'la federación correspondiente al club organizador').'.';
                                        }

                                        if ($type->publication_logo_source === 'national_federation') {
                                            return 'Se utilizará el logo de '
                                                .($type->publicationFederation?->name ?? 'la federación nacional configurada en el tipo de torneo').'.';
                                        }

                                        $club = Club::with('city.state.federation')->find($get('venue_id'));

                                        return 'Se utilizará el logo de '
                                            .($club?->city?->state?->federation?->name ?? 'la federación provincial correspondiente al club organizador').'.';
                                    })
                                    ->columnSpan(4),
                            ])
                            ->disabled(fn () => ! Auth::user()->canGloballyOrInAnyDiscipline('EditField')),

                        Tab::make('Modalidades')
                            ->schema([
                                Repeater::make('tournamentModalities')
                                    ->relationship('tournamentModalities')
                                    ->label('Modalidades habilitadas')
                                    ->helperText('Cada modalidad administra sus categorías, precios y horarios.')
                                    ->minItems(1)->defaultItems(1)->collapsible()->live()
                                    ->afterStateUpdated(function (?array $state, Set $set): void {
                                        $categories = self::modalityCategoryIds($state ?? []);
                                        $set('categories', $categories);
                                        $set('manual_route_checks', []);
                                    })->itemLabel(
                                        fn (array $state): ?string => DisciplineModality::find($state['discipline_modality_id'] ?? null)?->name
                                    )->schema([
                                        Select::make('discipline_modality_id')->label('Modalidad')
                                            ->options(fn (Get $get) => DisciplineModality::query()
                                                ->where('discipline_id', $get('../../discipline_id'))->where('is_active', true)
                                                ->orderBy('order')->pluck('name', 'id'))
                                            ->required()->distinct()->searchable()->preload(),
                                        CheckboxList::make('categories')->label('Categorías')
                                            ->options(fn (Get $get) => Category::query()
                                                ->where('discipline_id', $get('../../discipline_id'))->orderBy('order')->pluck('name', 'id'))
                                            ->columns(3)->required()->live()->columnSpanFull(),
                                        Repeater::make('categoryPrices')->relationship('categoryPrices')
                                            ->label('Precios por categoría')->defaultItems(0)->columns(2)->schema([
                                                Select::make('category_id')->label('Categoría')->options(fn (Get $get) => Category::whereIn('id', $get('../../categories') ?? [])->pluck('name', 'id'))->required(),
                                                TextInput::make('price')->label('Precio')->numeric()->required(),
                                            ])->columnSpanFull(),
                                        Repeater::make('slots')->relationship('slots')->label('Horarios y cupos')
                                            ->defaultItems(0)->columns(4)->schema([
                                                TextInput::make('name')->label('Nombre')->columnSpan(1),
                                                DateTimePicker::make('starts_at')->label('Inicio')->native(false)->columnSpan(2),
                                                TextInput::make('max_players')->label('Máx. inscripciones')->numeric()->columnSpan(1),
                                                Toggle::make('is_active')->label('Activo')->default(true),
                                            ])->columnSpanFull(),
                                    ])
                                    ->columnSpanFull(),
                            ]),

                    ])->disabled(fn () => ! Auth::user()->canGloballyOrInAnyDiscipline('EditField')),

            ]);
    }

    /**
     * Extrae y normaliza las categorías configuradas en las modalidades del formulario.
     */
    public static function modalityCategoryIds(array $modalities): array
    {
        return collect($modalities)->flatMap(fn (array $item): array => $item['categories'] ?? [])
            ->filter(fn ($id): bool => filled($id))
            ->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    /**
     * Identifica el recurso Filament que administra la persistencia del formulario.
     */
    public static function getResource(): string
    {
        return TournamentResource::class;
    }
}
