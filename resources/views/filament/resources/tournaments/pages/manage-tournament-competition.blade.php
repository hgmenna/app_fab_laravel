<x-filament-panels::page class="fq-organization-page">
    @if($markerLink = $this->markerLink)
        <div>
            <x-filament::badge color="success" icon="heroicon-o-link" size="lg">
                Marcadores vinculados · {{ $markerLink->club_name ?: $markerLink->club_code }}
            </x-filament::badge>
        </div>
        <livewire:tournament-marker-live :tournament-id="(int) $this->record->getKey()" />
    @endif
    @if($this->mountedActions === [])
        <livewire:competition-organization-updates
            :tournament-id="(int) $this->record->getKey()"
            :revision="$competitionViewRevision"
            :view-version="$competitionLayoutVersion"
        />
    @endif
    <style>
        .fq-organization-page > .fi-page-header-main-ctn > .fi-header {
            flex-direction: column;
            align-items: stretch;
        }

        .fq-organization-page > .fi-page-header-main-ctn > .fi-header .fi-header-heading {
            overflow-x: auto;
            white-space: nowrap;
            font-size: clamp(1rem, 3.5vw, 1.875rem);
        }

        .fq-organization-page > .fi-page-header-main-ctn > .fi-header .fi-header-actions-ctn {
            flex-wrap: wrap;
            margin-top: 0;
        }

        .fq-pairing-row{display:grid;grid-template-columns:minmax(6rem,auto) minmax(0,2fr) minmax(0,1fr);align-items:center;gap:.75rem}
        @media(max-width:560px){.fq-pairing-row{grid-template-columns:minmax(0,1fr)}}
        .fq-table-active{display:flex;width:max-content}
        .fq-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem;margin-bottom:1rem}.fq-card,.fq-slot{border:1px solid rgba(127,127,127,.25);background:rgba(127,127,127,.06);border-radius:.8rem;padding:1rem}.fq-label{font-size:.72rem;text-transform:uppercase;letter-spacing:.08em;color:#718096}.fq-value{font-size:1.35rem;font-weight:800;margin-top:.2rem}.fq-phases{display:flex;gap:.55rem;flex-wrap:wrap;margin:1rem 0}.fq-phase{border:1px solid rgba(59,130,246,.35);border-radius:.7rem;padding:.7rem .9rem;min-width:10rem}.fq-phase strong{display:block}.fq-pending{margin:.8rem 0 1rem;border:1px solid rgba(127,127,127,.28);border-radius:.75rem;background:rgba(127,127,127,.05);overflow:hidden}.fq-pending summary{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.7rem .9rem;cursor:pointer;list-style:none;font-weight:800}.fq-pending summary::-webkit-details-marker{display:none}.fq-pending summary:after{content:'Ver lista';padding:.3rem .6rem;border-radius:999px;background:#173d7c;color:#fff;font-size:.7rem}.fq-pending[open] summary{border-bottom:1px solid rgba(127,127,127,.22)}.fq-pending[open] summary:after{content:'Ocultar'}.fq-pending-content{max-height:18rem;overflow:auto;padding:.65rem}.fq-slots{display:grid;grid-template-columns:repeat(auto-fit,minmax(18rem,1fr));gap:.6rem}.fq-pending .fq-slot{padding:.65rem}.fq-zones{display:grid;grid-template-columns:1fr;gap:.9rem}.fq-player{display:grid;grid-template-columns:1fr auto;gap:.5rem;padding:.3rem 0;border-bottom:1px solid rgba(127,127,127,.18);font-size:.76rem;line-height:1.2}.fq-player:last-child{border-bottom:0}.fq-player small{font-size:.64rem;color:#718096}.fq-rank{font-size:.68rem;color:#718096}.fq-empty{padding:2rem;text-align:center;border:1px dashed rgba(127,127,127,.4);border-radius:.8rem}.fq-slot-tabs{display:flex;gap:.4rem;overflow:auto;margin-bottom:.8rem}.fq-slot-tab{border:1px solid rgba(127,127,127,.3);border-radius:999px;padding:.45rem .75rem;font-size:.78rem;font-weight:800;white-space:nowrap}.fq-slot-tab.is-active{color:#fff;background:#173d7c;border-color:#173d7c}.fq-zone{overflow:hidden;border:1px solid #d8e0ea;border-radius:.75rem;background:#fff;color:#17253a}.dark .fq-zone{border-color:#2b3950;background:#111a28;color:#eef4ff}.fq-zone-head{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.55rem .75rem;background:#173d7c;color:#fff}.fq-zone-body{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(23rem,.8fr);gap:.75rem;padding:.75rem}.fq-zone-matches{display:grid;grid-template-columns:repeat(3,minmax(10rem,1fr));gap:.5rem;align-content:start}.fq-bracket-scroll{overflow:auto}.fq-bracket{display:grid;gap:.8rem;min-width:58rem}.fq-round{display:flex;flex-direction:column;justify-content:space-around;gap:.55rem}.fq-match-shell{min-width:0}.fq-match{position:relative;border:1px solid #d8e0ea;border-left:4px solid #2464ce;border-radius:.5rem;background:#f4f7fb;padding:.45rem;font-size:.69rem;color:#17253a}.dark .fq-match{border-color:#2b3950;border-left-color:#2464ce;background:#182334;color:#eef4ff}.fq-match.is-called{border-color:#e4a900;border-left-color:#e4a900;background:#fff5c7;box-shadow:0 0 0 2px rgba(228,169,0,.2)}.fq-match.is-in-progress{border-color:#07844d;border-left-color:#07844d;background:#dff7ea;box-shadow:0 0 0 2px rgba(7,132,77,.2)}.dark .fq-match.is-called{background:#3b3215;color:#fff4c2}.dark .fq-match.is-in-progress{background:#11392a;color:#e5fff2}.fq-table-active{display:inline-flex;margin-top:.3rem;padding:.18rem .45rem;border-radius:999px;background:#e4a900;color:#17253a;font-size:.62rem;font-weight:900;text-transform:uppercase;letter-spacing:.04em}.fq-match.is-in-progress .fq-table-active{background:#07844d;color:#fff}.fq-match-title{display:block;margin-bottom:.3rem;color:#173d7c;font-weight:800}.dark .fq-match-title{color:#8db7ff}.fq-match-player{display:flex;justify-content:space-between;gap:.5rem;padding:.18rem 0}.fq-match-player.is-winner{color:#07844d;font-weight:900}.fq-match-time{display:block;margin-top:.2rem;color:#65758b}.fq-match-actions{position:absolute;right:.25rem;bottom:.2rem;display:flex;gap:.15rem;align-items:center;padding:.12rem;border:1px solid rgba(127,127,127,.2);border-radius:.45rem;background:rgba(255,255,255,.96);box-shadow:0 2px 8px rgba(15,23,42,.15);opacity:0;visibility:hidden;transform:translateY(3px);transition:.15s ease;z-index:5}.dark .fq-match-actions{background:rgba(17,26,40,.96)}.fq-match:hover .fq-match-actions,.fq-match:focus-within .fq-match-actions{opacity:1;visibility:visible;transform:none}.fq-standings-wrap{overflow:auto}.fq-standings{width:100%;border-collapse:collapse;font-size:.75rem}.fq-standings th,.fq-standings td{padding:.5rem;border:1px solid #d8e0ea;text-align:center}.dark .fq-standings th,.dark .fq-standings td{border-color:#2b3950}.fq-standings th{background:#07844d;color:#fff;font-weight:800}.fq-standings td:nth-child(2){text-align:left;font-weight:700;min-width:10rem}@media(hover:none){.fq-match-actions{position:static;justify-content:flex-end;margin-top:.2rem;opacity:1;visibility:visible;transform:none;box-shadow:none;background:transparent;border:0}}@media(max-width:1050px){.fq-zone-body{grid-template-columns:1fr}.fq-zone-matches{grid-template-columns:repeat(2,minmax(10rem,1fr))}}@media(max-width:900px){.fq-summary{grid-template-columns:repeat(2,1fr)}.fq-slots{grid-template-columns:1fr}.fq-pending-content{max-height:15rem}.fq-zone-matches{grid-template-columns:1fr}.fq-match:nth-child(n){grid-column:auto}}
        .fq-zone-bracket{display:grid;grid-template-columns:repeat(3,minmax(9.5rem,1fr));grid-template-rows:repeat(3,minmax(5.3rem,auto));gap:.45rem 1rem;min-width:36rem;align-items:center}.fq-zone-bracket .fq-match-shell{position:relative}.fq-zone-bracket .fq-match{font-size:.66rem;padding:.32rem}.fq-zone-bracket .fq-match-player{padding:.1rem 0;line-height:1.15}.fq-zone-bracket .fq-match-title{margin-bottom:.18rem}.fq-zone-bracket .fq-match-actions{margin-top:.2rem;gap:.2rem}.fq-zone-bracket .z-m1{grid-column:1;grid-row:1}.fq-zone-bracket .z-m2{grid-column:1;grid-row:2}.fq-zone-bracket .z-loss{grid-column:1;grid-row:3}.fq-zone-bracket .z-win{grid-column:2;grid-row:1}.fq-zone-bracket .z-second{grid-column:2;grid-row:3}.fq-zone-bracket .z-first{grid-column:3;grid-row:1}.fq-zone-bracket .z-runner{grid-column:3;grid-row:3}.fq-place{border:2px solid #173d7c;border-radius:.4rem;background:#fff;padding:.35rem;text-align:center;color:#17253a;font-size:.68rem}.dark .fq-place{background:#111a28;color:#eef4ff}.fq-place b{display:block;color:#173d7c;text-transform:uppercase;font-size:.62rem}.dark .fq-place b{color:#8db7ff}.fq-place span{display:block;margin-top:.18rem;font-weight:900}.fq-set-points{display:flex;gap:.12rem;margin-left:auto}.fq-set-point{display:inline-grid;place-items:center;min-width:1.35rem;height:1.2rem;padding:0 .12rem;border:1px solid #9aa8ba;background:#fff;color:#17253a;font-size:.62rem;font-weight:800}.fq-set-point.is-set-winner{border-color:#07844d;background:#dff7ea;color:#067647;font-weight:900}.dark .fq-set-point{border-color:#53627a;background:#111a28;color:#eef4ff}.dark .fq-set-point.is-set-winner{border-color:#278b64;background:#11392a;color:#5aeda7}.fq-zone-bracket .z-win:after,.fq-zone-bracket .z-second:after{content:"";position:absolute;top:50%;right:-1rem;width:1rem;border-top:1px solid #9aa8ba}.fq-zone-bracket-wrap{overflow:auto}.fq-phase-tab{cursor:pointer;text-align:left;transition:.15s ease}.fq-phase-tab.is-active{color:#fff;background:#173d7c;border-color:#173d7c}.fq-phase-tab.is-active .fq-label,.fq-phase-tab.is-active small{color:#dbeafe}.fq-phase-panel{margin-top:.8rem}.fq-phase-heading{display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-bottom:.7rem}.fq-phase-heading h2{font-size:1.1rem;font-weight:800}.fq-phase-actions{display:flex;align-items:center;gap:.4rem;flex-wrap:wrap}@media(max-width:1050px){.fq-zone-bracket{min-width:36rem}.fq-zone-body{grid-template-columns:1fr}}@media(max-width:700px){.fq-zone-bracket{min-width:34rem}}
        .fq-tournament-info{display:grid;grid-template-columns:auto repeat(5,minmax(0,1fr));gap:.7rem;align-items:center;margin-bottom:1rem;padding:.85rem 1rem;border:1px solid rgba(127,127,127,.25);border-radius:.85rem;background:rgba(127,127,127,.05)}.fq-tournament-logo{width:58px;height:58px;object-fit:contain}.fq-info-item small{display:block;color:#718096;font-size:.66rem;text-transform:uppercase;letter-spacing:.06em}.fq-info-item strong{display:block;margin-top:.15rem;font-size:.82rem}.fq-section-tools{display:flex;gap:.35rem}.fq-icon-button{display:inline-grid;place-items:center;width:2rem;height:2rem;border:1px solid rgba(127,127,127,.35);border-radius:.5rem;background:rgba(127,127,127,.08);cursor:pointer}.fq-icon-button:hover{color:#fff;background:#173d7c;border-color:#173d7c}.fq-icon-button svg{width:1rem;height:1rem}@media(max-width:950px){.fq-tournament-info{grid-template-columns:auto repeat(2,minmax(0,1fr))}}@media(max-width:560px){.fq-tournament-info{grid-template-columns:1fr 1fr}.fq-tournament-logo{grid-column:1/-1}}
        .fq-champion{display:flex;align-items:center;justify-content:center;gap:1rem;margin-bottom:1rem;padding:.75rem 1rem;border:1px solid #d5a400;border-radius:.85rem;background:linear-gradient(100deg,rgba(228,169,0,.18),rgba(127,127,127,.04),rgba(228,169,0,.18));box-shadow:0 4px 16px rgba(164,116,0,.12)}.fq-champion-photo{width:62px;height:62px;border:3px solid #e4a900;border-radius:50%;object-fit:cover}.fq-champion-label{font-size:.68rem;text-transform:uppercase;letter-spacing:.13em;color:#a06f00;font-weight:900}.fq-champion-name{font-size:1.25rem;font-weight:900;color:#173d7c}.dark .fq-champion-name{color:#fff}
        .fq-crossing-winner{display:flex;align-items:center;gap:.3rem;margin-top:.35rem;padding:.3rem .4rem;border-radius:.4rem;background:rgba(7,132,77,.14);color:#07844d}.fq-crossing-winner strong{font-weight:900}.fq-crossing-winner small{margin-left:auto;font-weight:800}
        .fq-bracket{gap:2rem}.fq-match-shell{position:relative}.fq-round:not(:last-child) .fq-match-shell:after{content:"";position:absolute;top:50%;right:-2rem;width:2rem;border-top:1px solid #49647f}.fq-qualified-card{border-left-color:#07844d;background:rgba(7,132,77,.08)}.fq-qualified-label{display:block;margin-bottom:.22rem;color:#07844d;font-size:.62rem;font-weight:900;text-transform:uppercase;letter-spacing:.08em}.fq-qualified-button{display:inline-flex;align-items:center;gap:.35rem;padding:.45rem .7rem;border:1px solid #07844d;border-radius:.5rem;background:rgba(7,132,77,.1);color:#07844d;font-size:.75rem;font-weight:900;cursor:pointer}.fq-qualified-button span{display:grid;place-items:center;min-width:1.25rem;height:1.25rem;border-radius:999px;background:#07844d;color:#fff}.fq-qualified-dialog{width:min(58rem,calc(100vw - 2rem));max-height:82vh;padding:0;border:1px solid rgba(127,127,127,.35);border-radius:.85rem;background:#fff;color:#17253a;box-shadow:0 24px 80px rgba(0,0,0,.4)}.dark .fq-qualified-dialog{background:#111a28;color:#eef4ff}.fq-qualified-dialog::backdrop{background:rgba(0,0,0,.7)}.fq-qualified-dialog-head{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1rem;border-bottom:1px solid rgba(127,127,127,.25)}.fq-qualified-dialog-head small{color:#718096}.fq-qualified-dialog-head h3{font-size:1.05rem;font-weight:900}.fq-qualified-dialog-actions{display:flex;align-items:center;gap:.4rem}.fq-qualified-dialog-actions button{display:grid;place-items:center;width:2.15rem;height:2.15rem;border:1px solid rgba(127,127,127,.35);border-radius:.5rem;background:transparent;color:inherit;cursor:pointer}.fq-qualified-dialog-actions button:hover{background:#173d7c;color:#fff}.fq-qualified-dialog-actions svg{width:1.05rem;height:1.05rem}.fq-qualified-dialog-actions .fq-dialog-close{border:0;font-size:1.7rem;line-height:1}.fq-qualified-dialog .fq-standings-wrap{max-height:60vh;padding:1rem}.fq-qualified-dialog-foot{display:flex;justify-content:flex-end;padding:.75rem 1rem;border-top:1px solid rgba(127,127,127,.25)}.fq-qualified-dialog-foot button{padding:.45rem .9rem;border-radius:.45rem;background:#173d7c;color:#fff;font-weight:800}
        .fq-match > .fq-table-active{display:flex;width:max-content;margin-top:.3rem}
        .fq-set-point-live,.dark .fq-set-point-live{border-color:#1c73ce;background:#dceeff;color:#103d73}.dark .fq-set-point-live{background:#13365e;color:#dceeff}
        /* Conserva la geometría de las grillas al agregar o quitar horario y mesa. */
        .fq-bracket .fq-match{display:flex;flex-direction:column;height:5.3rem;min-height:5.3rem;max-height:5.3rem;overflow:visible}
        .fq-bracket .fq-match-player{min-height:1.25rem;align-items:center}
        .fq-zone-bracket .fq-match{display:flex;flex-direction:column;height:5rem;min-height:5rem;max-height:5rem;overflow:visible}
        .fq-zone-bracket .fq-match-player{min-height:1.1rem;align-items:center}
        .fq-match-meta{display:flex;align-items:center;gap:.38rem;min-height:.9rem;margin-top:auto;padding-right:2rem;overflow:hidden;white-space:nowrap;color:#65758b;font-size:.58rem;line-height:1}
        .fq-match-meta .fq-match-time,.fq-match-meta .fq-table-active{display:inline-flex;width:auto;margin:0;padding:0;border-radius:0;background:transparent;color:inherit;font-size:inherit;line-height:1;text-transform:none;letter-spacing:0}
        .fq-match-meta>*+*{padding-left:.38rem!important;border-left:1px solid rgba(127,127,127,.45)}
        .fq-match-actions.fq-schedule-action{opacity:1;visibility:visible;transform:none}
        .fq-match-actions.fq-result-actions{position:static;opacity:1;visibility:visible;transform:none;justify-content:flex-end;margin-top:.3rem;box-shadow:none;background:transparent;border:0}
        .fq-club-short{display:none}@media screen and (max-width:767px){.fq-club-full{display:none}.fq-club-short{display:inline}}
    @include('partials.competition-finalists-style')
        .fq-bracket:has(.finalist-anchor){min-height:340px}
        .fq-bracket .semifinal-portraits{margin-block:96px;--finalist-photo-size:72px}
    </style>

    @if(!$competition)
        <div class="fq-empty">
            <h2 style="font-size:1.15rem;font-weight:800">La competencia todavía no fue preparada</h2>
            <p>Usá <strong>Iniciar organización</strong> para crear las fases y tomar los inscriptos aprobados de cada horario.</p>
        </div>
    @else
        <section class="fq-tournament-info" id="fq-tournament-info">
            @if($tournamentInfo['logo'])<img class="fq-tournament-logo" src="{{ $tournamentInfo['logo'] }}" alt="Logo del torneo">@endif
            <div class="fq-info-item"><small>Torneo</small><strong>{{ $tournamentInfo['name'] }}</strong></div>
            <div class="fq-info-item"><small>Sede</small><strong>{{ $tournamentInfo['venue'] }}</strong></div>
            <div class="fq-info-item"><small>Fecha</small><strong>{{ $tournamentInfo['date'] }}</strong></div>
            <div class="fq-info-item"><small>Tipo</small><strong>{{ $tournamentInfo['type'] }} · {{ $tournamentInfo['official'] }}</strong></div>
            <div class="fq-info-item"><small>Modalidad</small><strong>{{ $tournamentInfo['modality'] }}</strong></div>
        </section>
        @if($champion)
            <section class="fq-champion">
                @if($champion['photo'])<img class="fq-champion-photo" src="{{ $champion['photo'] }}" alt="{{ $champion['name'] }}">@endif
                <div><div class="fq-champion-label">Campeón del torneo</div><div class="fq-champion-name">{{ $champion['name'] }}</div></div>
            </section>
        @endif
        <div class="fq-summary">
            <div class="fq-card"><div class="fq-label">Estado</div><div class="fq-value">{{ match($competition->status){'published'=>'Publicada','in_progress'=>'En curso','completed'=>'Finalizada',default=>'Borrador'} }}</div></div>
            <div class="fq-card"><div class="fq-label">Jugadores disponibles</div><div class="fq-value">{{ $competition->entries->where('status','!=','withdrawn')->count() }}</div></div>
            <div class="fq-card"><div class="fq-label">Horarios</div><div class="fq-value">{{ $entriesBySlot->count() }}</div></div>
            <div class="fq-card"><div class="fq-label">Fases</div><div class="fq-value">{{ $competition->phases->count() }}</div></div>
        </div>

        @php
            $enabledPhases = $competition->phases->where('is_enabled', true)->values();
        @endphp
        <x-filament::button type="button" color="gray" size="sm" icon="heroicon-o-arrow-path" wire:click="refreshOrganizationForEveryone">
            Actualizar resultados
        </x-filament::button>
        <div wire:key="competition-phases-{{ $competition->id }}-{{ $enabledPhases->pluck('id')->implode('-') }}" x-data="{ activePhase: @js((string) optional($enabledPhases->first())->id) }">
        <div class="fq-phases" role="tablist" aria-label="Fases del torneo">
            @foreach($competition->phases as $phase)
                <button type="button" class="fq-phase fq-phase-tab" data-fq-phase="{{ $phase->id }}" :class="activePhase === @js((string)$phase->id) && 'is-active'" @click="activePhase = @js((string)$phase->id)" style="{{ $phase->is_enabled ? '' : 'opacity:.48;pointer-events:none' }}">
                    <span class="fq-label">Fase {{ $phase->sort_order }}{{ $phase->is_enabled ? '' : ' · Deshabilitada' }}</span>
                    <strong>{{ $phase->name }}</strong>
                    <small>{{ match($phase->displayStatus()){'ready'=>'Preparada','in_progress'=>'En curso','completed'=>'Finalizada',default=>'Pendiente'} }}</small>
                </button>
            @endforeach
            <button type="button" class="fq-phase fq-phase-tab" data-fq-phase="positions" :class="activePhase === 'positions' && 'is-active'" @click="activePhase = 'positions'">
                <span class="fq-label">Clasificación</span><strong>Posiciones finales</strong><small>Puntuación del torneo</small>
            </button>
        </div>

        @php
            $pendingCount = $entriesByPhase->sum(fn($entries) => $entries->count());
        @endphp
        <details class="fq-pending">
            <summary>
                <span>Jugadores pendientes de asignación</span>
                <span style="margin-left:auto;color:#718096;font-size:.78rem;font-weight:700">{{ $pendingCount }} jugadores</span>
            </summary>
            <div class="fq-pending-content">
                <div class="fq-slots">
                    @forelse($entriesByPhase as $phaseName => $entries)
                        <section class="fq-slot">
                            <div style="display:flex;justify-content:space-between;gap:.5rem;margin-bottom:.35rem"><strong>{{ $phaseName }}</strong><span>{{ $entries->count() }}</span></div>
                            @foreach($entries->sortBy(fn($entry) => $entry->player?->last_name) as $entry)
                                <div class="fq-player"><span>{{ $entry->player?->full_name }}<br><small>{{ $entry->player?->category?->name ?? 'SIN CATEGORÍA' }} · {{ $entry->sourceSlot?->name ?? 'SIN HORARIO' }}</small></span><span class="fq-rank">RG {{ $entry->national_ranking_snapshot ?? '—' }}</span></div>
                            @endforeach
                        </section>
                    @empty
                        <div class="fq-empty">Todos los jugadores disponibles ya fueron asignados.</div>
                    @endforelse
                </div>
            </div>
        </details>

        @php
            $zonePhase = $competition->phases->first(fn($phase) => $phase->phase_type === 'zones' && $phase->is_enabled);
        @endphp
        @if($zonePhase)
            <section class="fq-phase-panel" id="fq-section-{{ $zonePhase->id }}" x-data="{ activeSlot: @js((string) ($zonePhase->groups->sortBy(fn($group) => [$group->slot?->starts_at?->timestamp ?? PHP_INT_MAX, (int) $group->sort_order])->first()?->tournament_slot_id ?? 0)) }" x-show="activePhase === @js((string)$zonePhase->id)" x-cloak>
            <div class="fq-phase-heading">
                <h2>{{ $zonePhase->name }}</h2>
                <div class="fq-phase-actions">
                    @if($zonePhase->status !== 'completed'){{ ($this->createZonesAction)(['phaseId' => $zonePhase->id]) }}@endif
                    @if($zonePhase->groups->isNotEmpty()){{ $this->clearZonesAction }}@endif
                    @if($zonePhase->groups->where('status', 'draft')->isNotEmpty()){{ $this->confirmZonesAction }}@endif
                    @include('filament.resources.tournaments.pages.partials.competition-qualified-action', ['phase' => $zonePhase])
                    @include('filament.resources.tournaments.pages.partials.competition-section-tools', ['sectionTitle' => $zonePhase->name, 'sectionKey' => 'phase-'.$zonePhase->id, 'filterZoneSlot' => true])
                </div>
            </div>
        @if($zonePhase->groups->isNotEmpty())
            @php
                $groupsBySlot = $zonePhase->groups
                    ->sortBy(fn($group) => [
                        $group->slot?->starts_at?->timestamp ?? PHP_INT_MAX,
                        (int) $group->sort_order,
                    ])
                    ->groupBy(fn($group) => (string)($group->tournament_slot_id ?? 0));
            @endphp
            <div>
                <div class="fq-slot-tabs">
                    @foreach($groupsBySlot as $slotKey => $slotGroups)
                        <button type="button" class="fq-slot-tab" data-fq-slot="{{ $slotKey }}" :class="activeSlot === @js((string)$slotKey) && 'is-active'" @click="activeSlot = @js((string)$slotKey)">
                            {{ $slotGroups->first()?->slot?->name ?? 'PRELIMINARES · SIN HORARIO' }}
                        </button>
                    @endforeach
                </div>
                @foreach($groupsBySlot as $slotKey => $slotGroups)
                    <div class="fq-zones" x-show="activeSlot === @js((string)$slotKey)" x-cloak>
                        @foreach($slotGroups as $group)
                            <section class="fq-zone">
                                <header class="fq-zone-head"><strong>{{ $group->name }} · {{ $group->status === 'draft' ? 'Preliminar' : 'Definitiva' }}</strong><span>{{ $group->slot?->name ?? 'SIN HORARIO' }}</span></header>
                                @if($group->status === 'draft')
                                    <div class="fq-zone-body">
                                        @forelse($group->groupEntries->sortBy('position') as $position)
                                            <div class="fq-player">{{ $position->position }}. {{ $position->entry?->player?->full_name ?? 'Jugador' }}</div>
                                        @empty
                                            <p>Zona vacía. Completá los jugadores en Configurar zonas.</p>
                                        @endforelse
                                    </div>
                                @endif
                                <div class="fq-zone-body">
                                    <div class="fq-zone-bracket-wrap">
                                    <div class="fq-zone-bracket">
                                        @php
                                            $drawPhase = $competition->phases->where('is_enabled', true)->where('sort_order', '>', $zonePhase->sort_order)->sortBy('sort_order')->first();
                                            $drawPhase = $drawPhase?->phase_type === 'bracket' && $drawPhase->seeding_method === 'number_draw' ? $drawPhase : null;
                                            // Las posiciones estadísticas son provisorias mientras se juega la zona.
                                            // Un puesto se proclama únicamente al finalizar su partido definitorio.
                                            $firstPlace = $group->matches
                                                ->first(fn($match) => $match->label === 'Definición del primer puesto'
                                                    && $match->status === 'completed')
                                                ?->winner?->player?->full_name;
                                            $secondPlace = $group->matches
                                                ->first(fn($match) => $match->label === 'Definición del segundo puesto'
                                                    && $match->status === 'completed')
                                                ?->winner?->player?->full_name;
                                        @endphp
                                        @foreach($group->matches->sortBy(fn($match) => [$match->round_number, $match->bracket_order]) as $match)
                                            @php
                                                $zoneMatchClass = match($match->label) {
                                                'Partido 1' => 'z-m1',
                                                'Partido 2' => 'z-m2',
                                                'Definición del primer puesto' => 'z-win',
                                                'Partido de recuperación', 'Perdedores' => 'z-loss',
                                                'Definición del segundo puesto' => 'z-second',
                                                default => '',
                                                };
                                                $matchSets = collect(data_get($match->set_scores, 'sets', []));
                                                $pointsPerSet = (int) $phase->points_per_set;
                                            @endphp
                                            <div class="fq-match-shell {{ $zoneMatchClass }}">
                                                <article class="fq-match {{ $match->status === 'called' ? 'is-called' : ($match->status === 'in_progress' ? 'is-in-progress' : '') }}"
    @if($this->markerLink && $match->status === 'called')
        x-data="{ runningOnTablet: false }"
        x-on:marker-live.window="runningOnTablet = $event.detail.scores[{{ (int) $match->id }}]?.status === 'in_progress'"
        x-bind:class="runningOnTablet ? 'is-in-progress' : 'is-called'"
    @endif
>
                                                    <b class="fq-match-title">{{ $match->label === 'Partido de recuperación' ? 'Perdedores' : $match->label }}</b>
                                                    <div class="fq-match-player {{ $match->winner_entry_id === $match->player_one_entry_id ? 'is-winner' : '' }}">
                                                        <span>{{ $match->playerOne?->player?->full_name ?? ($match->is_bye ? 'LIBRE' : 'A definir') }}</span>
                                                        @include('filament.resources.tournaments.pages.partials.marker-live-score', ['side' => 0])
                                                    </div>
                                                    <div class="fq-match-player {{ $match->winner_entry_id === $match->player_two_entry_id ? 'is-winner' : '' }}">
                                                        <span>{{ $match->playerTwo?->player?->full_name ?? ($match->is_bye ? 'LIBRE' : 'A definir') }}</span>
                                                        @include('filament.resources.tournaments.pages.partials.marker-live-score', ['side' => 1])
                                                    </div>
                                                    <div class="fq-match-meta">
                                                        @if($match->scheduled_at)<small class="fq-match-time">{{ $match->scheduled_at->format('d/m/y · H:i') }}</small>@endif
                                                        @if($match->table_number && in_array($match->status, ['called', 'in_progress'], true))
                                                            <small class="fq-table-active">Mesa {{ $match->table_number }}</small>
                                                        @elseif($match->table_number)
                                                            <small class="fq-match-time">Mesa {{ $match->table_number }}</small>
                                                        @endif
                                                    </div>
                                                    @if($match->player_one_entry_id && $match->player_two_entry_id && !$match->is_bye)
                                                        <div class="fq-match-actions">
                                                            @if($match->status !== 'completed')
                                                                {{ ($this->callMatchAction)(['matchId' => $match->id]) }}
                                                            @endif
                                                            @if($match->status === 'called')
                                                                @if($this->markerLink && ! in_array((int) $match->id, $this->sentMarkerMatchIds, true)){{ ($this->sendMarkerMatchAction)(['matchId' => $match->id]) }}@endif
                                                                {{ ($this->cancelMatchCallAction)(['matchId' => $match->id]) }}
                                                            @endif
                                                            {{ ($this->recordResultAction)(['matchId' => $match->id]) }}
                                                            @if(in_array($match->status, ['in_progress', 'completed'], true))
                                                                {{ ($this->resetResultAction)(['matchId' => $match->id]) }}
                                                            @endif
                                                        </div>
                                                    @endif
                                                </article>
                                            </div>
                                        @endforeach
                                        @foreach(['z-first' => ['1° puesto', 'Definición del primer puesto', $firstPlace], 'z-runner' => ['2.º puesto', 'Definición del segundo puesto', $secondPlace]] as $placeClass => [$placeLabel, $matchLabel, $placeName])
                                            @php
                                                $qualifiedEntryId = $group->matches->first(fn($match) => $match->label === $matchLabel && $match->status === 'completed')?->winner_entry_id;
                                                $drawNumber = $drawPhase && $qualifiedEntryId ? data_get($drawPhase->settings, 'draw_seed_assignments.'.$qualifiedEntryId) : null;
                                            @endphp
                                            <div class="fq-place {{ $placeClass }}"><b>{{ $placeLabel }}</b><span>{{ $placeName ?? 'A definir' }}</span>
                                                @if($drawPhase && $qualifiedEntryId)
                                                    <strong style="color:#d97706">{{ $drawNumber ? 'Sorteo N.º '.$drawNumber : 'Sorteo pendiente' }}</strong>
                                                    {{ ($this->zoneDrawNumberAction)(['phaseId' => $drawPhase->id, 'entryId' => $qualifiedEntryId]) }}
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                    </div>
                                    <div class="fq-standings-wrap">
                                        <table class="fq-standings">
                                            <thead><tr><th>Pos</th><th>Jugador</th><th>PG</th><th>DS</th><th>PF</th><th>PC</th><th>Prom</th></tr></thead>
                                            <tbody>
                                            @foreach($group->groupEntries->sortBy(fn($row) => $row->final_place ?: 99) as $row)
                                                <tr>
                                                    <td>{{ $row->final_place ?? '—' }}</td><td>{{ $row->entry?->player?->full_name }}</td>
                                                    <td>{{ $row->match_wins }}</td><td>{{ $row->sets_difference }}</td>
                                                    <td>{{ $row->points_for }}</td><td>{{ $row->points_against }}</td>
                                                    <td>{{ number_format((float)$row->points_average, 3, ',', '.') }}</td>
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </section>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @else
            <div class="fq-empty">Todavía no hay zonas cargadas en esta fase.</div>
        @endif
            </section>
        @endif

        @foreach($competition->phases->where('phase_type', '!=', 'zones')->where('is_enabled', true) as $phase)
            @php
                $previousPhase = $competition->phases->where('is_enabled', true)->where('sort_order', '<', $phase->sort_order)->sortByDesc('sort_order')->first();
                $phaseSchedules = collect(data_get($phase->settings, 'schedules', []))
                    ->sortBy(fn(array $schedule, int $index) => [
                        filled($schedule['starts_at'] ?? null)
                            ? \Illuminate\Support\Carbon::parse($schedule['starts_at'])->timestamp
                            : PHP_INT_MAX,
                        $index,
                    ])->values();
            @endphp
            <section class="fq-phase-panel" id="fq-section-{{ $phase->id }}" x-show="activePhase === @js((string)$phase->id)" x-cloak>
                <div class="fq-phase-heading">
                    <h2>{{ $phase->name }}</h2>
                    @if($phase->status !== 'completed')
                        <div class="fq-phase-actions">
                            @if($phase->code === 'master-final' && data_get($competition->settings, 'format') === 'circuit_argentino')
                                {{ ($this->loadRegisteredMastersAction)(['phaseId' => $phase->id]) }}
                            @endif
                            @if($phase->phase_type === 'slot_elimination')
                                {{ ($this->configureSlotCrossingsAction)(['phaseId' => $phase->id]) }}
                            @elseif($phase->matches->isNotEmpty() || !$previousPhase || $previousPhase->status === 'completed')
                                {{ ($this->preparePhaseAction)(['phaseId' => $phase->id]) }}
                            @else
                                <small>Pendiente de finalizar {{ $previousPhase->name }}</small>
                            @endif
                            @if($phaseSchedules->isNotEmpty())
                                {{ ($this->schedulePhaseAction)(['phaseId' => $phase->id]) }}
                            @endif
                            @include('filament.resources.tournaments.pages.partials.competition-qualified-action', ['phase' => $phase])
                            @include('filament.resources.tournaments.pages.partials.competition-section-tools', ['sectionTitle' => $phase->name, 'sectionKey' => 'phase-'.$phase->id])
                        </div>
                    @else
                        <div class="fq-phase-actions">
                            @include('filament.resources.tournaments.pages.partials.competition-qualified-action', ['phase' => $phase])
                            @include('filament.resources.tournaments.pages.partials.competition-section-tools', ['sectionTitle' => $phase->name, 'sectionKey' => 'phase-'.$phase->id])
                        </div>
                    @endif
                </div>
                @php $pairings = $phase->matches->where('round_number', 0); @endphp
                <div x-data="{ showPairings: false }">
                    @if($pairings->isNotEmpty())
                        <div class="fq-slot-tabs">
                            <button type="button" class="fq-slot-tab" :class="{ 'is-active': !showPairings }" @click="showPairings = false">Grilla final</button>
                            <button type="button" class="fq-slot-tab" :class="{ 'is-active': showPairings }" @click="showPairings = true">Emparejamientos</button>
                        </div>
                        <div x-show="showPairings" style="display:none">
                            @include('filament.resources.tournaments.pages.partials.competition-bracket', ['matches' => $pairings, 'pairingsOnly' => true])
                        </div>
                    @endif
                    <div x-show="!showPairings">
                @if($phaseSchedules->isNotEmpty())
                    @php
                        $scheduledMatchIds = collect();
                        $scheduleMatches = $phaseSchedules->map(function(array $schedule) use ($phase, $scheduledMatchIds) {
                            $round = max(1, (int) ($schedule['round_number'] ?? 1));
                            $roundMatches = $phase->matches->where('round_number', $round)->sortBy('bracket_order')->values();
                            $from = filled($schedule['from_match'] ?? null) ? max(1, (int) $schedule['from_match']) : 1;
                            $to = filled($schedule['to_match'] ?? null) ? (int) $schedule['to_match'] : $roundMatches->count();
                            $matches = $roundMatches->slice($from - 1, max(0, $to - $from + 1))->values();
                            $scheduledMatchIds->push(...$matches->pluck('id'));
                            return $matches;
                        });
                        $scheduleBrackets = $scheduleMatches->map(function($firstMatches) use ($phase) {
                            $ids = $firstMatches->pluck('id')->map(fn($id) => (int) $id);
                            $frontier = $firstMatches->pluck('next_match_id')->filter()->map(fn($id) => (int) $id)->unique();
                            while ($frontier->isNotEmpty()) {
                                $ids = $ids->merge($frontier)->unique();
                                $frontier = $phase->matches->whereIn('id', $frontier)
                                    ->pluck('next_match_id')->filter()->map(fn($id) => (int) $id)
                                    ->diff($ids)->unique();
                            }
                            return $phase->matches->whereIn('id', $ids)->sortBy(['round_number', 'bracket_order'])->values();
                        });
                    @endphp
                    <div x-data="{ activeSchedule: 0 }">
                        <div class="fq-slot-tabs" role="tablist" aria-label="Horarios de {{ $phase->name }}">
                            @foreach($phaseSchedules as $scheduleIndex => $schedule)
                                <button type="button" class="fq-slot-tab" data-fq-slot="{{ $scheduleIndex }}" :class="activeSchedule === {{ $scheduleIndex }} && 'is-active'" @click="activeSchedule = {{ $scheduleIndex }}">
                                    {{ $schedule['name'] ?? 'Horario '.($scheduleIndex + 1) }}
                                    @if(filled($schedule['starts_at'] ?? null)) · {{ \Illuminate\Support\Carbon::parse($schedule['starts_at'])->format(config('cliente.formato_fecha').' H:i') }}@endif
                                </button>
                            @endforeach
                        </div>
                        @foreach($phaseSchedules as $scheduleIndex => $schedule)
                            <div x-show="activeSchedule === {{ $scheduleIndex }}" x-cloak>
                                @include('filament.resources.tournaments.pages.partials.competition-bracket', ['matches' => $scheduleBrackets->get($scheduleIndex, collect())])
                            </div>
                        @endforeach
                    </div>
                @else
                    @include('filament.resources.tournaments.pages.partials.competition-bracket', ['matches' => $phase->matches])
                @endif
                    </div>
                </div>
            </section>
        @endforeach
        <section class="fq-phase-panel" id="fq-section-positions" x-show="activePhase === 'positions'" x-cloak>
            <div class="fq-phase-heading"><h2>Posiciones finales</h2><div class="fq-phase-actions">{{ $this->saveFinalScoringAction }}@include('filament.resources.tournaments.pages.partials.competition-section-tools', ['sectionTitle' => 'Posiciones finales', 'sectionKey' => 'positions'])</div></div>
            @php $finalEntries = $competition->entries->whereNotNull('final_position')->sortBy('final_position'); @endphp
            @if($finalEntries->isEmpty())
                <div class="fq-empty">Las posiciones se completan a medida que finaliza la participación de cada jugador.</div>
            @else
                <div class="fq-standings-wrap"><table class="fq-standings">
                    <thead><tr><th>Pos</th><th>Jugador</th><th>Club</th><th>Cat</th><th>Instancia</th><th>DS</th><th>Prom</th><th>Puntos</th><th>Acción</th></tr></thead>
                    <tbody>@foreach($finalEntries as $entry)
                    @php
                        $performance = $this->finalPerformance($entry);
                        $proposedPoints = $entry->registration?->points === null ? $this->proposedFinalPoints($entry) : null;
                    @endphp
                    <tr>
                        <td>{{ $entry->final_position }}</td><td>{{ $entry->player?->full_name }}</td>
                        <td title="{{ $entry->player?->club?->name }}"><span class="fq-club-full">{{ $entry->player?->club?->name ?: '—' }}</span><span class="fq-club-short">{{ $entry->player?->club?->short_name ?: $entry->player?->club?->name ?: '—' }}</span></td>
                        <td>{{ $entry->player?->category?->code ?: $entry->player?->category?->name }}</td>
                        <td>{{ $this->finalInstanceLabel($entry) }}</td>
                        <td>{{ $performance['sets_difference'] }}</td><td>{{ $performance['average'] }}</td>
                        <td>
                            @if($entry->registration?->points !== null)
                                {{ number_format((float) $entry->registration->points, 2, ',', '.') }}
                            @elseif($proposedPoints !== null)
                                {{ number_format($proposedPoints, 2, ',', '.') }} <small style="color:#d97706;font-weight:800">Pendiente</small>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ ($this->editFinalScoreAction)(['entryId' => $entry->id]) }}</td>
                    </tr>@endforeach</tbody>
                </table></div>
            @endif
        </section>
        </div>

        @if($publicPageUrl)
            <div class="fq-card" style="margin-top:1rem">
                <div class="fq-label">Resultados para el público</div>
                <a href="{{ $publicPageUrl }}" target="_blank" style="color:#3b82f6;font-weight:800">Ver resultados públicos</a>
            </div>
        @endif
    @endif
    @script
    <script>
        @include('partials.competition-pdf-script')
        const loadedCompetitionViewVersion = @js($competitionLayoutVersion);
        @include('partials.competition-view-refresh')

        const root = $wire.$el;
        const panelFor = phase => [...root.querySelectorAll('.fq-phase-panel')].find(panel => panel.id === 'fq-section-' + phase);
        $wire.on('competition-organization-view-changed', ({ version }) => {
            if ($wire.mountedActions?.length || document.querySelector('dialog[open]')) return;

            const phase = root.querySelector('[data-fq-phase].is-active')?.dataset.fqPhase;
            const slot = panelFor(phase)?.querySelector('[data-fq-slot].is-active')?.dataset.fqSlot;
            reloadCompetitionViewIfChanged(version, { phase, slot });
        });

        const restored = restoreCompetitionViewState();
        if (restored?.phase) {
            requestAnimationFrame(() => {
                const phaseButton = [...root.querySelectorAll('[data-fq-phase]')].find(button => button.dataset.fqPhase === restored.phase);
                phaseButton?.click();
                const slotButton = [...(panelFor(restored.phase)?.querySelectorAll('[data-fq-slot]') ?? [])].find(button => button.dataset.fqSlot === restored.slot);
                slotButton?.click();
            });
        }
    </script>
    @endscript
</x-filament-panels::page>
