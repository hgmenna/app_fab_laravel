<?php

namespace App\Filament\Resources\TournamentRegistrations\Tables;

use App\Filament\Actions\GlobalActionGroup;
use App\Filament\Actions\GlobalDeleteAction;
use App\Filament\Actions\GlobalEditAction;
use App\Filament\Actions\GlobalViewAction;
use App\Filament\Resources\TournamentRegistrations\TournamentRegistrationResource;
use App\Mail\TournamentRegistrationNotification;
use App\Models\Category;
use App\Models\Federation;
use App\Models\State;
use App\Models\ThreeCushionStageResult;
use App\Models\TournamentRegistration;
use App\Models\TournamentSlot;
use App\Services\AdminNotifier;
use App\Services\ThreeCushionRankingService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Presentación TournamentRegistrationsTable: reúne columnas, filtros y controles del listado. */
class TournamentRegistrationsTable
{
    /** Recurso Filament que aporta el modelo, permisos y rutas de esta página. */
    protected static string $resource = TournamentRegistrationResource::class;

    /**
     * Configura los campos o columnas del esquema recibido y conserva sus reglas de presentación. Contexto: TournamentRegistrationsTable.
     */
    public static function configure(Table $table, $tournament): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with([
                'tournamentInstance',
                'participants.player.category',
                'tournamentModality.modality',
            ]))
            ->columns([
                TextColumn::make('tournamentModality.modality.name')
                    ->label('Modalidad')->badge()->sortable(),

                TextColumn::make('competition_name')
                    ->label('Equipo')
                    ->getStateUsing(fn (TournamentRegistration $record): string => $record->competition_name ?: 'Sin integrantes')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                          ->where('team_name', 'like', "%{$search}%")
                          ->orWhereHas('participants.player', fn (Builder $players): Builder => $players
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%"))
                        ->orWhereHas('player', fn (Builder $player): Builder => $player
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%"))
                        ->orWhereHas('partner', fn (Builder $partner): Builder => $partner
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")))
                    ->wrap(),

                TextColumn::make('participants.player.club.name')
                    ->label('Clubes')->listWithLineBreaks()->bulleted(),

                TextColumn::make('participant_categories')
                    ->label('Integrantes')->listWithLineBreaks()->bulleted()
                    ->getStateUsing(function (TournamentRegistration $record): array {
                        $players = $record->participants->pluck('player')->filter();
                        return $players->map(fn ($player) => $player->full_name)->all();
                    }),

                // Categoría del ranking, con afiliación como respaldo si no tiene ranking.
                TextColumn::make('ranking_category')
                    ->label('Cat')
                    ->alignCenter()
                    ->listWithLineBreaks()->bulleted()
                    ->getStateUsing(function (TournamentRegistration $record): array {
                        $players = $record->participants->pluck('player')->filter();
                        $categories = app(\App\Services\RegistrationPlayerCategory::class)->codes($players);
                        return $players->map(fn ($player) => $categories->get($player->id) ?: '—')->all();
                    }
                    ),

                // Columna para el Ranking General (RG)
                TextColumn::make('ranking_rg')
                    ->label('RG')
                    ->alignCenter()
                    ->listWithLineBreaks()->bulleted()
                    ->getStateUsing(function (TournamentRegistration $record): array {
                        $players = $record->participants->pluck('player')->filter();
                        $rankings = app(\App\Services\RegistrationPlayerCategory::class)->rankings($players);
                        return $players->map(fn ($player) => (string) ($rankings->get($player->id)?->RG ?? '—'))->all();
                    }
                    ),

                TextColumn::make('competition_position')
                    ->label('Posición')
                    ->alignCenter()
                    ->getStateUsing(fn (TournamentRegistration $record): string =>
                        $record->result_description
                            ?: ($record->tournamentInstance?->description ?: '—'))
                    ->visible(fn ($livewire): bool => ! self::isTeamTournament($tournament, $livewire)
                        && (Auth::user()?->canGloballyOrInAnyDiscipline('EditField') ?? false)
                    ),

                TextColumn::make('points')
                    ->label('Puntos')
                    ->visible(fn ($livewire): bool => ! self::isTeamTournament($tournament, $livewire)
                        && (Auth::user()?->canGloballyOrInAnyDiscipline('EditField') ?? false))
                    ->formatStateUsing(fn ($record) => $record->points !== null
                            ? number_format($record->points, 2)
                            : '—'),
                TextColumn::make('status')
                    ->label('Estado')
                    ->description(fn (TournamentRegistration $record): ?string => $record->is_waitlisted ? 'Fuera de cupo' : null)
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pendiente' => 'warning',
                        'aprobado' => 'success',
                        'ausente' => 'danger',
                        'denegado' => 'danger',
                        default => 'gray',
                    })
                    ->sortable()
                    ->alignCenter(),

                ImageColumn::make('payment_file')
                    ->label('pagos')
                    ->disk('public_path')
                    ->square(60)
                    ->alignCenter(),

            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Categoria')
                    ->options(
                        Category::orderBy('name')
                            ->pluck('name', 'id')
                            ->toArray()
                    )
                    ->query(function ($query, $value) {
                        if (! $value) {
                            return; // 🔥 evita 500 cuando no hay filtro
                        }

                        $query->whereHas('participants.player.category', function ($q) use ($value) {
                            $q->where('id', $value);
                        });
                    })

                    ->searchable(),
                SelectFilter::make('participant_federation_id')
                    ->label('Federación')
                    ->options(fn (): array => Federation::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(function (Builder $query, array $data) use ($tournament): void {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return;
                        }

                        $discipline = $tournament?->discipline;

                        if ($discipline?->affiliation_mode === 'direct') {
                            $query->when(
                                (int) $discipline->direct_federation_id !== (int) $value,
                                fn (Builder $registrations): Builder => $registrations->whereRaw('1 = 0'),
                            );

                            return;
                        }

                        // Las relaciones player/partner cubren inscripciones
                        // antiguas que todavía no tienen filas en participants.
                        $query->where(function (Builder $registrations) use ($value): void {
                            $registrations
                                ->whereHas('participants.player.club.city.state', fn (Builder $state): Builder => $state
                                    ->where('federation_id', $value))
                                ->orWhereHas('player.club.city.state', fn (Builder $state): Builder => $state
                                    ->where('federation_id', $value))
                                ->orWhereHas('partner.club.city.state', fn (Builder $state): Builder => $state
                                    ->where('federation_id', $value));
                        });
                    })
                    ->searchable()
                    ->preload(),
                SelectFilter::make('participant_state_id')
                    ->label('Provincia')
                    ->options(fn (): array => State::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return;
                        }

                        $query->where(function (Builder $registrations) use ($value): void {
                            $registrations
                                ->whereHas('participants.player.club.city', fn (Builder $city): Builder => $city
                                    ->where('state_id', $value))
                                ->orWhereHas('player.club.city', fn (Builder $city): Builder => $city
                                    ->where('state_id', $value))
                                ->orWhereHas('partner.club.city', fn (Builder $city): Builder => $city
                                    ->where('state_id', $value));
                        });
                    })
                    ->searchable()
                    ->preload(),
                SelectFilter::make('tournament_slot_id')
                    ->label('Horario')
                    ->multiple()
                    ->options(function ($livewire) use ($tournament) {
                        // Buscamos el torneo: ya sea el pasado por parámetro o el de la página actual
                        $t = $tournament ?? (method_exists($livewire, 'getOwnerRecord') ? $livewire->getOwnerRecord() : null);

                        // Si hay torneo, devolvemos sus slots; si no, un array vacío
                        return $t
                            ? $t->slots
                                ->filter(fn ($slot) => $slot->starts_at !== null && $slot->max_players !== null)
                                ->pluck('name', 'id')
                            : [];
                    }),
                SelectFilter::make('tournament_modality_id')
                    ->label('Modalidad')
                    ->options(fn () => $tournament?->tournamentModalities()->with('modality')->get()
                        ->mapWithKeys(fn ($item) => [$item->id => $item->modality->name])->all() ?? []),
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(function () {
                        return TournamentRegistration::query()
                            ->distinct()
                            ->whereNotNull('status')
                            ->pluck('status', 'status')
                            ->map(fn ($state) => ucfirst($state)) // Capitaliza la primera letra para la vista
                            ->toArray();
                    }),
                Filter::make('posicion_sin_asignar')
                    ->label('Sin posición asignada')
                    ->toggle()
                    ->query(function (Builder $query) {
                        return $query
                            ->where(function (Builder $result) {
                                $result->whereNull('result_description')
                                    ->orWhere('result_description', '');
                            })
                            ->where(function ($q) {
                                $q->whereDoesntHave('tournamentInstance') // sin relación
                                    ->orWhereHas('tournamentInstance', function ($t) {
                                        $t->whereNull('description')
                                            ->orWhere('description', ''); // string vacío
                                    });
                            });
                    }),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Inscribirse al torneo')
                    ->icon('heroicon-o-plus')
                    ->modal()
                    ->modalHeading('Nueva Inscripción')
                    ->disabled(function ($livewire) use ($tournament) {

                        $user = Auth::user();
                        if ($user?->name === 'super-admin') {
                            return false;
                        }

                        // 1. Resolvemos el torneo de forma dinámica [1, 2]
                        $t = $tournament ?? (method_exists($livewire, 'getOwnerRecord') ? $livewire->getOwnerRecord() : null);

                        // Si no hay torneo (vista general), no se permite crear sin elegir uno primero en el form
                        if (! $t) {
                            return false;
                        }

                        // 2. Validamos si las inscripciones están abiertas [104 de tu error]
                        return ! $t->isRegistrationOpen();
                    })
                    ->mutateDataUsing(function (array $data, $livewire): array {
                        // 3. Si es "nested", aseguramos que el ID del torneo se asocie correctamente [2, 3]
                        if (method_exists($livewire, 'getOwnerRecord')) {
                            $data['tournament_id'] = $livewire->getOwnerRecord()->id;
                        }

                        return $data;
                    })
                    ->successNotificationTitle('Inscripción registrada. Continúe con el pago si corresponde.')
                    // Opcional: Lógica después de crear [105 de tu error]
                    ->after(function (TournamentRegistration $record, $livewire) {
                        $paymentUrl = TournamentRegistrationResource::paymentOrderUrl($record);

                        if ($paymentUrl) {
                            $livewire->redirect($paymentUrl);

                            return;
                        }

                        $livewire->dispatch('refreshTable');
                    }
                    ),
                self::bulkSlotAssignmentAction($tournament),
                self::bulkScoringAction($tournament),
                Action::make('exportarInscripcionesPdf')
                    ->label('Exportar PDF')
                    ->action(function ($livewire) {
                        $tournament = $livewire->getOwnerRecord();

                        if ($tournament instanceof Collection) {
                            $tournament = $tournament->first();
                        }

                        // Obtener la pestaña activa
                        $activeTab = $livewire->activeTab; // Por ejemplo: "all" o "slot_5" [2, 3]
                        $slotId = null;

                        // Si la pestaña no es "all", extraer el ID del slot
                        if ($activeTab !== 'all' && str_starts_with($activeTab, 'slot_')) {
                            $slotId = str_replace('slot_', '', $activeTab);
                        }

                        $statusFilter = $livewire->tableFilters['status']['value'] ?? null;

                        // Pasar el slotId al método de exportación
                        return TournamentRegistrationResource::exportRegistrationsToPdf($tournament, $slotId, $statusFilter);
                    }
                    ),
            ])
            ->recordActions([
                GlobalActionGroup::make([
                    TournamentRegistrationResource::continuePaymentAction(),
                    TournamentRegistrationResource::shareByWhatsAppAction(),
                    GlobalViewAction::make(),
                    GlobalEditAction::make()
                        ->visible(fn () => Auth::user()?->canGloballyOrInAnyDiscipline('EditField'))
                        ->after(function (Model $record) {
                            $tournamentName = $record->tournament?->name ?? 'el torneo';

                            Mail::to(AdminNotifier::recipientEmails())
                                ->send(new TournamentRegistrationNotification($record, 'Actualizacion de inscripcion'));

                            AdminNotifier::send(
                                null,
                                $record,
                                'modificó la inscripción de',
                                'participant_names',
                                "el torneo {$tournamentName}",
                                false,
                            );
                        }
                        ),
                    GlobalDeleteAction::make()
                        ->visible(fn () => Auth::user()?->canGloballyOrInAnyDiscipline('EditField'))
                        ->after(function (Model $record) {
                            $tournamentName = $record->tournament?->name ?? 'el torneo';

                            try {
                                AdminNotifier::send(
                                    null,
                                    $record,
                                    'eliminó la inscripción de',
                                    'participant_names',
                                    "el torneo {$tournamentName}",
                                    false,
                                );
                            } catch (\Throwable $exception) {
                                report($exception);
                            }
                        })
                        ->before(function (Model $record) {
                            $record->loadMissing([
                                'tournament',
                                'slot',
                                'participants.player.club',
                                'participants.player.category',
                            ]);

                            try {
                                Mail::to(AdminNotifier::recipientEmails())->send(
                                    new TournamentRegistrationNotification($record, 'Inscripción eliminada')
                                );
                            } catch (\Throwable $exception) {
                                report($exception);
                            }
                        }),
                    TournamentRegistrationResource::AsignInstanceAction(),
                    Action::make('resultadoTresBandas')
                        ->label('Datos 3 Bandas')
                        ->icon('heroicon-o-chart-bar-square')
                        ->modalHeading('Resultado de la etapa - Carambola 3 Bandas')
                        ->modalSubmitActionLabel('Guardar datos de la etapa')
                        ->fillForm(function (TournamentRegistration $record): array {
                            $result = ThreeCushionStageResult::query()
                                ->where('tournament_registration_id', $record->id)
                                ->first();

                            return [
                                'caroms' => $result?->caroms,
                                'innings' => $result?->innings,
                                'best_match_average' => $result?->best_match_average,
                                'high_run' => $result?->high_run,
                            ];
                        })
                        ->schema([
                            TextInput::make('caroms')->label('Carambolas totales')->integer()->minValue(0)->required(),
                            TextInput::make('innings')->label('Entradas totales')->integer()->minValue(1)->required(),
                            TextInput::make('best_match_average')->label('Mejor promedio particular')->numeric()->minValue(0)->step(0.000001)->required(),
                            TextInput::make('high_run')->label('Serie mayor')->integer()->minValue(0)->required(),
                        ])
                        ->action(function (TournamentRegistration $record, array $data): void {
                            ThreeCushionStageResult::query()->updateOrCreate(
                                ['tournament_registration_id' => $record->id],
                                $data,
                            );
                        })
                        ->visible(fn (TournamentRegistration $record): bool => ThreeCushionRankingService::isThreeCushion($record->tournament?->discipline)
                            && in_array($record->status, ['aprobado', 'ausente'], true)
                            && $record->points !== null
                            && (Auth::user()?->canAccessTournament(
                                'AssignTournamentScore',
                                $record->tournament,
                            ) ?? false)),
                    Action::make('cambiarEstado')
                        ->label('Cambiar Estado')
                        ->icon(Heroicon::CurrencyDollar)
                        ->schema([
                            Select::make('status')
                                ->label('Nuevo Estado')
                                ->options([
                                    'pendiente' => 'Pendiente',
                                    'aprobado' => 'Aprobado',
                                    'ausente' => 'Ausente',
                                    'denegado' => 'Denegado',
                                ])
                                ->required(),
                        ])
                        ->action(function (Model $record, array $data): void {
                            $record->update(['status' => $data['status']]);
                            $record->load(['slot', 'participants.player.club', 'participants.player.category']);
                            Mail::to(AdminNotifier::recipientEmails())
                                ->send(new TournamentRegistrationNotification($record, 'Actualizacion de estado de inscripcion'));

                            $tournamentName = $record->tournament?->name ?? 'el torneo';

                            AdminNotifier::send(
                                null,
                                $record,
                                'Actualizó estado de la inscripción de',
                                'participant_names',
                                "el torneo {$tournamentName}",
                                false,
                            );
                        })
                        ->visible(fn () => (Auth::user()?->canGloballyOrInAnyDiscipline('UpdateStatusTournament') ?? false)
                        ),
                    Action::make('pdf')
                        ->label('PDF')
                        ->icon('heroicon-o-document')
                        ->color('primary')
                        ->action(function ($record) {
                            $url = \App\Services\TournamentRegistrationPdfService::generate($record);

                            return redirect()->to($url);
                        }),
                ]),
            ]
            );
    }

    /**
     * Construye la asignación de horario a varias inscripciones en una sola operación.
     */
    private static function bulkSlotAssignmentAction($tournament): Action
    {
        return Action::make('asignarHorariosMasivos')
            ->label('Asignar horarios')
            ->icon('heroicon-o-clock')
            ->color('info')
            ->modalHeading('Asignación masiva de horarios')
            ->modalDescription('Elegí el horario de destino y marcá las inscripciones que todavía no tienen un horario asignado.')
            ->modalSubmitActionLabel('Asignar horario seleccionado')
            ->modalWidth('7xl')
            ->visible(function ($livewire) use ($tournament): bool {
                $resolvedTournament = self::resolveTournament($tournament, $livewire);

                return $resolvedTournament
                    && (Auth::user()?->canAccessTournament(
                        'Update:TournamentRegistration',
                        $resolvedTournament,
                    ) ?? false);
            })
            ->schema([
                Select::make('target_slot_id')
                    ->label('Horario a asignar')
                    ->placeholder('Seleccioná el horario de destino')
                    ->options(fn ($livewire): array => self::assignableSlotOptions(
                        self::resolveTournament($tournament, $livewire)
                    ))
                    ->searchable()
                    ->preload()
                    ->native(false)
                    ->live()
                    ->required()
                    ->afterStateUpdated(fn (Set $set) => $set('registration_ids', [])),

                Placeholder::make('registration_table_header')
                    ->hiddenLabel()
                    ->content(new HtmlString(<<<'HTML'
                        <style>
                            .fab-slot-assignment-header,.fab-slot-assignment-row{display:grid;grid-template-columns:minmax(12rem,2fr) minmax(7rem,1fr) minmax(5rem,.7fr) minmax(10rem,1.4fr) minmax(7rem,1fr);align-items:center;gap:.65rem;width:100%;box-sizing:border-box}
                            .fab-slot-assignment-header{padding:.55rem 0 .55rem 1.75rem;border-radius:.5rem;background:rgba(100,116,139,.12);font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#64748b}
                            .fab-slot-assignment-row{font-size:.76rem;line-height:1.3}
                            .fab-slot-assignment-row strong{font-size:.8rem}
                            .fab-slot-assignment-options{gap:0!important;margin-top:0!important}
                            .fab-slot-assignment-options .fi-fo-checkbox-list-option-ctn{width:100%;padding:.55rem .65rem!important;border-bottom:1px solid rgba(100,116,139,.14);box-sizing:border-box}
                            .fab-slot-assignment-options .fi-fo-checkbox-list-option{width:100%;align-items:center}
                            .fab-slot-assignment-options .fi-checkbox-input{margin-top:0!important}
                            .fab-slot-assignment-options .fi-fo-checkbox-list-option-text{flex:1;min-width:0;width:100%}
                            .fab-slot-assignment-options .fi-fo-checkbox-list-option-label{display:block;width:100%}
                            @media(max-width:700px){.fab-slot-assignment-header{display:none}.fab-slot-assignment-options .fi-fo-checkbox-list-option-ctn{padding:.65rem .25rem!important}.fab-slot-assignment-options .fi-fo-checkbox-list-option{align-items:flex-start}.fab-slot-assignment-options .fi-checkbox-input{margin-top:.2rem!important}.fab-slot-assignment-row{grid-template-columns:1fr;gap:.2rem}.fab-slot-assignment-row span:not(:first-child)::before{content:attr(data-label) ': ';font-weight:800;color:#64748b}}
                        </style>
                        <div class="fab-slot-assignment-header"><span>Integrantes</span><span>Modalidad</span><span>Categoría</span><span>Club</span><span>Horario actual</span></div>
                        HTML))
                    ->visible(fn (Get $get): bool => filled($get('target_slot_id')))
                    ->columnSpanFull(),

                CheckboxList::make('registration_ids')
                    ->label('Inscripciones pendientes de horario')
                    ->options(fn (Get $get, $livewire): array => self::unassignedRegistrationOptions(
                        self::resolveTournament($tournament, $livewire),
                        filled($get('target_slot_id')) ? (int) $get('target_slot_id') : null,
                    ))
                    ->required()
                    ->minItems(1)
                    ->searchable()
                    ->allowHtml()
                    ->bulkToggleable()
                    ->columns(1)
                    ->extraAttributes(['class' => 'fab-slot-assignment-options'])
                    ->helperText(fn (Get $get): string => filled($get('target_slot_id'))
                        ? 'Marcá los jugadores o parejas que pasarán al horario seleccionado.'
                        : 'Primero seleccioná el horario de destino para ver las inscripciones disponibles.')
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, $livewire) use ($tournament): void {
                $resolvedTournament = self::resolveTournament($tournament, $livewire);

                abort_unless($resolvedTournament, 404);
                abort_unless(
                    Auth::user()?->canAccessTournament(
                        'Update:TournamentRegistration',
                        $resolvedTournament,
                    ),
                    403,
                );

                $targetSlot = $resolvedTournament->slots()
                    ->where('is_active', true)
                    ->whereKey((int) ($data['target_slot_id'] ?? 0))
                    ->first();

                if (! $targetSlot || self::isUnassignedSlotName($targetSlot->name)) {
                    throw ValidationException::withMessages([
                        'target_slot_id' => 'Seleccioná un horario activo válido.',
                    ]);
                }

                $registrationIds = collect($data['registration_ids'] ?? [])
                    ->filter()
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values();

                $eligibleRegistrations = $resolvedTournament->registrations()
                    ->whereKey($registrationIds)
                    ->where('tournament_modality_id', $targetSlot->tournament_modality_id)
                    ->where(function (Builder $query): void {
                        $query->whereNull('tournament_slot_id')
                            ->orWhereHas('slot', fn (Builder $slotQuery): Builder => $slotQuery
                                ->whereRaw('LOWER(TRIM(name)) = ?', ['sin asignar']));
                    })
                    ->with(['participants.player', 'slot'])
                    ->get();

                if ($registrationIds->isEmpty() || $eligibleRegistrations->count() !== $registrationIds->count()) {
                    throw ValidationException::withMessages([
                        'registration_ids' => 'Solo se pueden seleccionar inscripciones sin horario o con el horario SIN ASIGNAR que correspondan a la modalidad elegida.',
                    ]);
                }

                if ($targetSlot->max_players !== null) {
                    $availablePlaces = max(0, $targetSlot->max_players - $targetSlot->occupiedPlaces());
                    $requiredPlaces = $eligibleRegistrations
                        ->whereNotIn('status', ['denegado', 'rechazado'])
                        ->count();

                    if ($requiredPlaces > $availablePlaces) {
                        throw ValidationException::withMessages([
                            'registration_ids' => "El horario seleccionado tiene {$availablePlaces} cupo(s) disponible(s) y se intentan asignar {$requiredPlaces} inscripción(es).",
                        ]);
                    }
                }

                DB::transaction(function () use ($eligibleRegistrations, $targetSlot): void {
                    foreach ($eligibleRegistrations as $registration) {
                        $registration->update(['tournament_slot_id' => $targetSlot->getKey()]);
                    }
                });

                $targetSlot->loadMissing('tournament');
                AdminNotifier::sendBulk(
                    $eligibleRegistrations,
                    "asignó el horario {$targetSlot->name} a",
                    'participant_names',
                    'inscripciones del torneo '.($targetSlot->tournament?->name ?? ''),
                );

                $livewire->dispatch('refreshTable');
            })
            ->successNotificationTitle('Horario asignado correctamente');
    }

    /**
     * Construye la asignación de puntuación deportiva a las inscripciones seleccionadas.
     */
    private static function bulkScoringAction($tournament): Action
    {
        return Action::make('asignarPuntajesMasivos')
            ->label('Asignar puntajes')
            ->icon('heroicon-o-list-bullet')
            ->color('primary')
            ->modalHeading('Asignación masiva de puntajes')
            ->modalDescription('Asigná un mismo puntaje a varias inscripciones o elegí un puntaje diferente para cada jugador o pareja.')
            ->modalSubmitActionLabel('Guardar todos los puntajes')
            ->modalWidth('7xl')
            ->visible(function ($livewire) use ($tournament): bool {
                $resolvedTournament = self::resolveTournament($tournament, $livewire);

                return $resolvedTournament
                    && (bool) $resolvedTournament->type?->assigns_points
                    && $resolvedTournament->type?->scoring_method === 'position'
                    && (Auth::user()?->canAccessTournament(
                        'AssignTournamentScore',
                        $resolvedTournament,
                    ) ?? false)
                    && $resolvedTournament->start_date < now();
            })
            ->schema([
                Select::make('assignment_mode')
                    ->label('Forma de asignación')
                    ->options([
                        'shared' => 'Mismo puntaje para varios jugadores',
                        'individual' => 'Un puntaje diferente para cada jugador',
                    ])
                    ->default('shared')
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, $livewire, mixed $state) use ($tournament): void {
                        $set('registration_ids', []);
                        $set('individual_scores', $state === 'individual'
                            ? self::individualScoringRows(
                                self::resolveTournament($tournament, $livewire),
                                filled($get('tournament_slot_id')) ? (int) $get('tournament_slot_id') : null,
                            )
                            : []);
                    }),

                Select::make('tournament_instance_id')
                    ->label('Posición oficial')
                    ->options(function ($livewire) use ($tournament): array {
                        $resolvedTournament = self::resolveTournament($tournament, $livewire);

                        if (! self::usesOfficialInstances($resolvedTournament)) {
                            return [];
                        }

                        return self::scoringRuleOptions($resolvedTournament, true);
                    })
                    ->searchable()
                    ->preload()
                    ->required(fn (Get $get, $livewire): bool => $get('assignment_mode') === 'shared'
                        && self::usesOfficialInstances(self::resolveTournament($tournament, $livewire)))
                    ->visible(fn (Get $get, $livewire): bool => $get('assignment_mode') === 'shared'
                        && self::usesOfficialInstances(self::resolveTournament($tournament, $livewire))),

                Select::make('result_code')
                    ->label('Resultado')
                    ->options(function ($livewire) use ($tournament): array {
                        $resolvedTournament = self::resolveTournament($tournament, $livewire);

                        if (! $resolvedTournament || self::usesOfficialInstances($resolvedTournament)) {
                            return [];
                        }

                        return self::scoringRuleOptions($resolvedTournament, false);
                    })
                    ->searchable()
                    ->preload()
                    ->required(fn (Get $get, $livewire): bool => $get('assignment_mode') === 'shared'
                        && ! self::usesOfficialInstances(self::resolveTournament($tournament, $livewire)))
                    ->visible(fn (Get $get, $livewire): bool => $get('assignment_mode') === 'shared'
                        && ! self::usesOfficialInstances(self::resolveTournament($tournament, $livewire))),

                Select::make('tournament_slot_id')
                    ->label('Filtrar por horario')
                    ->placeholder('Todos los horarios')
                    ->options(fn ($livewire): array => self::slotOptions(
                        self::resolveTournament($tournament, $livewire)
                    ))
                    ->native(false)
                    ->live()
                    ->required(fn (Get $get): bool => $get('assignment_mode') === 'individual')
                    ->afterStateUpdated(function (Get $get, Set $set, $livewire, mixed $state) use ($tournament): void {
                        $set('registration_ids', []);
                        $set('individual_scores', $get('assignment_mode') === 'individual'
                            ? self::individualScoringRows(
                                self::resolveTournament($tournament, $livewire),
                                filled($state) ? (int) $state : null,
                            )
                            : []);
                    }),

                CheckboxList::make('registration_ids')
                    ->label('Jugadores o parejas sin puntuación')
                    ->options(fn (Get $get, $livewire): array => self::registrationOptions(
                        self::resolveTournament($tournament, $livewire),
                        filled($get('tournament_slot_id')) ? (int) $get('tournament_slot_id') : null,
                    ))
                    ->minItems(1)
                    ->searchable()
                    ->bulkToggleable()
                    ->columns(2)
                    ->helperText('Marcá todas las inscripciones que obtuvieron la posición seleccionada.')
                    ->visible(fn (Get $get): bool => $get('assignment_mode') !== 'individual')
                    ->required(fn (Get $get): bool => $get('assignment_mode') !== 'individual')
                    ->columnSpanFull(),

                Repeater::make('individual_scores')
                    ->label('Puntaje por jugador o pareja')
                    ->table([
                        TableColumn::make('Jugador o pareja')->markAsRequired(),
                        TableColumn::make('Posición o resultado')->markAsRequired(),
                    ])
                    ->schema([
                        Hidden::make('registration_id'),
                        Placeholder::make('label')
                            ->hiddenLabel()
                            ->content(fn (Get $get): string => (string) ($get('label') ?: 'Inscripción')),
                        Select::make('score_key')
                            ->hiddenLabel()
                            ->options(fn ($livewire) => self::scoringRuleOptions(
                                self::resolveTournament($tournament, $livewire),
                                self::usesOfficialInstances(self::resolveTournament($tournament, $livewire)),
                            ))
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->required(),
                    ])
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->minItems(1)
                    ->required()
                    ->helperText('Elegí la posición o resultado de cada inscripción del horario seleccionado.')
                    ->visible(fn (Get $get): bool => $get('assignment_mode') === 'individual')
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, $livewire) use ($tournament): void {
                $resolvedTournament = self::resolveTournament($tournament, $livewire);

                abort_unless($resolvedTournament, 404);
                abort_unless(
                    Auth::user()?->canAccessTournament(
                        'AssignTournamentScore',
                        $resolvedTournament,
                    ),
                    403,
                );

                $individualMode = ($data['assignment_mode'] ?? 'shared') === 'individual';
                $individualRows = collect($data['individual_scores'] ?? [])->values();
                $registrationIds = ($individualMode
                    ? $individualRows->pluck('registration_id')
                    : collect($data['registration_ids'] ?? []))
                    ->filter()
                    ->map(fn ($id): int => (int) $id)
                    ->values();

                $eligibleQuery = $resolvedTournament->registrations()
                    ->whereIn('status', ['aprobado', 'ausente'])
                    ->whereNull('points')
                    ->whereKey($registrationIds);

                if (filled($data['tournament_slot_id'] ?? null)) {
                    $eligibleQuery->where('tournament_slot_id', (int) $data['tournament_slot_id']);
                }

                $eligibleCount = $eligibleQuery->count();

                if ($registrationIds->count() !== $registrationIds->unique()->count()
                    || $eligibleCount !== $registrationIds->unique()->count()) {
                    throw ValidationException::withMessages([
                        $individualMode ? 'individual_scores' : 'registration_ids' => 'Solo se pueden seleccionar inscripciones aprobadas, sin puntuación y pertenecientes al horario elegido.',
                    ]);
                }

                if ($individualMode) {
                    if ($individualRows->isEmpty()
                        || blank($data['tournament_slot_id'] ?? null)
                        || $individualRows->contains(fn (array $row): bool => blank($row['score_key'] ?? null))) {
                        throw ValidationException::withMessages([
                            'individual_scores' => 'Seleccioná un horario y asigná una posición o resultado a cada inscripción.',
                        ]);
                    }

                    DB::transaction(function () use ($individualRows, $resolvedTournament): void {
                        $service = app(\App\Services\TournamentScoringService::class);
                        $officialInstances = self::usesOfficialInstances($resolvedTournament);

                        foreach ($individualRows as $row) {
                            $service->assignBatch(
                                $resolvedTournament,
                                [[
                                    'registration_id' => (int) $row['registration_id'],
                                    'penalty_points' => 0,
                                ]],
                                $officialInstances ? (int) $row['score_key'] : null,
                                $officialInstances ? null : (string) $row['score_key'],
                            );
                        }
                    });
                } else {
                    $items = $registrationIds
                        ->map(fn (int $registrationId): array => [
                            'registration_id' => $registrationId,
                            'penalty_points' => 0,
                        ])
                        ->all();

                    app(\App\Services\TournamentScoringService::class)->assignBatch(
                        $resolvedTournament,
                        $items,
                        isset($data['tournament_instance_id']) ? (int) $data['tournament_instance_id'] : null,
                        $data['result_code'] ?? null,
                    );
                }

                if (self::usesOfficialInstances($resolvedTournament)) {
                    \App\Services\RankingService::syncGeneralRanking();
                }

                $livewire->dispatch('refreshTable');
            })
            ->successNotificationTitle('Puntajes asignados correctamente');
    }

    /**
     * Identifica el formato por equipos a partir de la modalidad configurada para adaptar la presentación.
     */
    private static function isTeamTournament($tournament, $livewire): bool
    {
        $tournament ??= method_exists($livewire, 'getOwnerRecord') ? $livewire->getOwnerRecord() : null;
        if ($tournament instanceof Collection) $tournament = $tournament->first();
        if (is_numeric($tournament)) $tournament = \App\Models\Tournament::find($tournament);
        if (! $tournament instanceof \App\Models\Tournament) return false;

        $modalities = $tournament->tournamentModalities()->with('modality')->get();
        return $modalities->isNotEmpty()
            && $modalities->every(fn ($configuration): bool => (int) $configuration->modality?->players_per_registration === 4);
    }

    /**
     * Resuelve el torneo del contexto anidado o de la selección del formulario.
     */
    private static function resolveTournament($tournament, $livewire)
    {
        $resolvedTournament = $tournament
            ?? (method_exists($livewire, 'getOwnerRecord') ? $livewire->getOwnerRecord() : null);

        if ($resolvedTournament instanceof Collection) {
            $resolvedTournament = $resolvedTournament->first();
        }

        $resolvedTournament?->loadMissing('type');

        return $resolvedTournament;
    }

    /**
     * Obtiene las reglas de puntuación aplicables a la configuración deportiva de la inscripción.
     */
    private static function scoringRuleOptions($tournament, bool $officialInstances): array
    {
        return collect(app(\App\Services\TournamentScoringService::class)->getRules($tournament))
            ->filter(fn (array $rule): bool => $officialInstances
                ? ! empty($rule['tournament_instance_id'] ?? null)
                : filled($rule['code'] ?? null))
            ->mapWithKeys(function (array $rule) use ($officialInstances): array {
                $value = $officialInstances
                    ? (int) $rule['tournament_instance_id']
                    : (string) $rule['code'];
                $description = $rule['description'] ?? 'Sin descripción';
                $points = number_format((float) ($rule['points'] ?? 0), 2, ',', '.');

                return [$value => "{$description} — {$points} puntos"];
            })
            ->all();
    }

    /**
     * Indica si el tipo de torneo utiliza instancias oficiales para asignar resultados o puntuación.
     */
    private static function usesOfficialInstances($tournament): bool
    {
        return $tournament
            ? app(\App\Services\TournamentScoringService::class)->usesOfficialInstances($tournament)
            : false;
    }

    /**
     * Obtiene las opciones de horarios del torneo para filtrar y asignar inscripciones.
     */
    private static function slotOptions($tournament): array
    {
        if (! $tournament) {
            return [];
        }

        return $tournament->slots()
            ->where('is_active', true)
            ->with('tournamentModality.modality')
            ->orderBy('starts_at')
            ->get()
            ->mapWithKeys(function ($slot): array {
                $modality = $slot->tournamentModality?->modality?->name;
                $date = $slot->starts_at?->format(config('cliente.formato_fecha').' H:i');
                $description = implode(' · ', array_filter([$modality, $date]));
                $name = $slot->name ?: 'Horario #'.$slot->getKey();

                return [$slot->getKey() => $description !== '' ? "{$name} — {$description}" : $name];
            })
            ->all();
    }

    /**
     * Obtiene horarios que admiten nuevas inscripciones y excluye las reservas no asignables.
     */
    private static function assignableSlotOptions($tournament): array
    {
        if (! $tournament) {
            return [];
        }

        return $tournament->slots()
            ->where('is_active', true)
            ->with('tournamentModality.modality')
            ->orderBy('starts_at')
            ->get()
            ->reject(fn (TournamentSlot $slot): bool => self::isUnassignedSlotName($slot->name))
            ->mapWithKeys(function (TournamentSlot $slot): array {
                $modality = $slot->tournamentModality?->modality?->name;
                $date = $slot->starts_at?->format(config('cliente.formato_fecha').' H:i');
                $capacity = $slot->max_players === null
                    ? 'Sin límite de cupos'
                    : max(0, $slot->max_players - $slot->occupiedPlaces()).' cupos disponibles';
                $details = implode(' · ', array_filter([$modality, $date, $capacity]));
                $name = $slot->name ?: 'Horario #'.$slot->getKey();

                return [$slot->getKey() => $details !== '' ? "{$name} — {$details}" : $name];
            })
            ->all();
    }

    /**
     * Obtiene inscripciones todavía sin horario para la asignación conjunta.
     */
    private static function unassignedRegistrationOptions($tournament, ?int $targetSlotId): array
    {
        if (! $tournament || ! $targetSlotId) {
            return [];
        }

        $targetSlot = $tournament->slots()
            ->where('is_active', true)
            ->find($targetSlotId);

        if (! $targetSlot || self::isUnassignedSlotName($targetSlot->name)) {
            return [];
        }

        return $tournament->registrations()
            ->where('tournament_modality_id', $targetSlot->tournament_modality_id)
            ->where(function (Builder $query): void {
                $query->whereNull('tournament_slot_id')
                    ->orWhereHas('slot', fn (Builder $slotQuery): Builder => $slotQuery
                        ->whereRaw('LOWER(TRIM(name)) = ?', ['sin asignar']));
            })
            ->with([
                'participants.player.category',
                'participants.player.club',
                'tournamentModality.modality',
                'slot',
            ])
            ->get()
            ->sortBy(fn (TournamentRegistration $registration): string => $registration->participant_names)
            ->mapWithKeys(function (TournamentRegistration $registration): array {
                $clubs = $registration->participants
                    ->pluck('player.club.name')
                    ->filter()
                    ->unique()
                    ->implode(' / ');
                $categories = $registration->participants
                    ->pluck('player.category.code')
                    ->filter()
                    ->unique()
                    ->implode(' / ');
                $modality = $registration->tournamentModality?->modality?->name;
                $currentSlot = $registration->slot?->name ?: 'Sin asignar';
                $label = $registration->participant_names ?: "Inscripción #{$registration->getKey()}";

                $row = new HtmlString(sprintf(
                    '<div class="fab-slot-assignment-row"><strong>%s</strong><span data-label="Modalidad">%s</span><span data-label="Categoría">%s</span><span data-label="Club">%s</span><span data-label="Horario actual">%s</span></div>',
                    e($label),
                    e($modality ?: '—'),
                    e($categories ?: '—'),
                    e($clubs ?: '—'),
                    e($currentSlot),
                ));

                return [
                    $registration->getKey() => $row,
                ];
            })
            ->all();
    }

    /**
     * Reconoce la etiqueta reservada para inscripciones que todavía no tienen horario.
     */
    private static function isUnassignedSlotName(?string $name): bool
    {
        return mb_strtolower(trim((string) $name)) === 'sin asignar';
    }

    /**
     * Construye las opciones de inscripciones elegibles para la operación seleccionada.
     */
    private static function registrationOptions($tournament, ?int $slotId = null): array
    {
        if (! $tournament) {
            return [];
        }

        $query = $tournament->registrations()
            ->whereIn('status', ['aprobado', 'ausente'])
            ->whereNull('points')
            ->with([
                'participants.player.category',
                'tournamentModality.modality',
                'slot',
            ]);

        if ($slotId) {
            $query->where('tournament_slot_id', $slotId);
        }

        return $query->get()
            ->sortBy(fn (TournamentRegistration $registration): string => $registration->participant_names)
            ->mapWithKeys(function (TournamentRegistration $registration): array {
                $categories = $registration->participants
                    ->pluck('player.category.code')
                    ->filter()
                    ->unique()
                    ->implode(' / ');
                $modality = $registration->tournamentModality?->modality?->name;
                $slot = $registration->slot?->name;
                $details = implode(' · ', array_filter([$modality, $categories, $slot]));
                $label = $registration->participant_names ?: "Inscripción #{$registration->getKey()}";

                return [
                    $registration->getKey() => $details !== '' ? "{$label} — {$details}" : $label,
                ];
            })
            ->all();
    }

    /**
     * Prepara las filas de puntuación de participantes individuales sin interpretar al equipo como un solo jugador.
     */
    private static function individualScoringRows($tournament, ?int $slotId): array
    {
        if (! $tournament || ! $slotId) {
            return [];
        }

        return $tournament->registrations()
            ->whereIn('status', ['aprobado', 'ausente'])
            ->whereNull('points')
            ->where('tournament_slot_id', $slotId)
            ->with([
                'participants.player.category',
                'tournamentModality.modality',
                'slot',
            ])
            ->get()
            ->sortBy(fn (TournamentRegistration $registration): string => $registration->participant_names)
            ->map(function (TournamentRegistration $registration): array {
                $categories = $registration->participants
                    ->pluck('player.category.code')
                    ->filter()
                    ->unique()
                    ->implode(' / ');
                $modality = $registration->tournamentModality?->modality?->name;
                $details = implode(' · ', array_filter([$modality, $categories]));
                $label = $registration->participant_names ?: "Inscripción #{$registration->getKey()}";

                return [
                    'registration_id' => $registration->getKey(),
                    'label' => $details !== '' ? "{$label} — {$details}" : $label,
                    'score_key' => null,
                ];
            })
            ->values()
            ->all();
    }
}
