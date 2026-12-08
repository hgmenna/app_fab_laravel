<?php

namespace App\Policies;

use App\Models\PlayerCategoryHistory;
use App\Models\User;
use App\Policies\Concerns\ChecksDisciplinePermissions;

/** Los cambios usan los permisos de jugadores, acotados a disciplina y club, y la habilitación EditField. */
class PlayerCategoryHistoryPolicy
{
    use ChecksDisciplinePermissions;

    /**
     * Autoriza consultar el listado mediante los permisos y el alcance definidos en PlayerCategoryHistoryPolicy.
     */
    public function viewAny(User $user): bool { return $this->allowsAny($user, 'ViewAny:Player'); }
    /**
     * Autoriza consultar el registro mediante los permisos y el alcance definidos en PlayerCategoryHistoryPolicy.
     */
    public function view(User $user, PlayerCategoryHistory $history): bool
    {
        return $history->player && $user->can('view', $history->player);
    }
    /**
     * Autoriza crear registros mediante los permisos y el alcance definidos en PlayerCategoryHistoryPolicy.
     */
    public function create(User $user): bool
    {
        return $this->allowsAny($user, 'EditField') && $this->allowsAny($user, 'Update:Player');
    }
    /**
     * Autoriza modificar el registro mediante los permisos y el alcance definidos en PlayerCategoryHistoryPolicy.
     */
    public function update(User $user, PlayerCategoryHistory $history): bool
    {
        return $this->forPlayer($user, $history, 'Update:Player');
    }
    /**
     * Autoriza eliminar el registro mediante los permisos y el alcance definidos en PlayerCategoryHistoryPolicy.
     */
    public function delete(User $user, PlayerCategoryHistory $history): bool
    {
        return $this->forPlayer($user, $history, 'Delete:Player');
    }
    /**
     * Resuelve el alcance de autorización aplicable al jugador del registro histórico.
     */
    private function forPlayer(User $user, PlayerCategoryHistory $history, string $permission): bool
    {
        $player = $history->player;
        return $player && in_array($history->source, ['manual', 'season_promotion'], true)
            && $user->canAccessClubInDiscipline('EditField', $player->discipline_id, $player->club_id)
            && $user->can($permission === 'Update:Player' ? 'update' : 'delete', $player);
    }
}
