<?php

namespace App\Services;

use App\Models\GeneralRanking;
use App\Models\Player;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** La identidad del ranking es player_id; nunca se compara por nombre ni por capitán. */
class RegistrationPlayerCategory
{
    /**
     * Obtiene las categorías de ranking aplicables a los participantes de la inscripción.
     */
    public function rankings(iterable $players): Collection
    {
        return GeneralRanking::whereIn('player_id', collect($players)->pluck('id'))->get()->keyBy('player_id');
    }

    /**
     * Obtiene los códigos de categoría utilizados para presentar o validar a los participantes.
     */
    public function codes(iterable $players): Collection
    {
        $players = collect($players);
        $rankings = $this->rankings($players);

        return $players->mapWithKeys(function (Player $player) use ($rankings): array {
            $ranked = strtoupper(trim((string) $rankings->get($player->id)?->category));

            return [$player->id => $ranked !== '' ? $ranked : strtoupper(trim((string) $player->category?->code))];
        });
    }

    /** Para equipos, el ranking prevalece: la afiliación sólo vale cuando no hay categoría de ranking. */
    public function constrainTeamEligibility(Builder $players, Collection $categories): Builder
    {
        $ranked = fn () => GeneralRanking::query()->whereNotNull('player_id')->whereNotNull('category')->whereRaw("TRIM(category) <> ''");
        $codes = $categories->pluck('code')->map(fn ($code) => strtoupper(trim($code)))->all();

        return $players->where(function (Builder $query) use ($ranked, $codes, $categories): void {
            $query->whereIn('id', $ranked()->select('player_id')->whereIn(DB::raw('UPPER(TRIM(category))'), $codes))
                ->orWhere(fn (Builder $fallback) => $fallback->whereNotIn('id', $ranked()->select('player_id'))->whereIn('category_id', $categories->pluck('id')));
        });
    }
}
