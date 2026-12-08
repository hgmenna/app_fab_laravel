<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use Filament\Panel;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/** Modelo de persistencia User y sus relaciones de dominio. */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use CanResetPassword, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Define la relación hasMany con DisciplineUserRole del modelo User.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        $allRoles = Role::pluck('name')->toArray();

        // Verificamos si el usuario tiene cualquiera de esos roles
        if ($this->hasAnyRole($allRoles)) {
            return true;
        }

        return collect([
            'ViewAny:Discipline',
            'ViewAny:Tournament',
            'ViewAny:TournamentType',
            'ViewAny:Player',
            'ViewAny:Category',
            'ViewAny:DisciplineModality',
        ])->contains(fn (string $permission): bool => $this->hasPermissionInAnyDiscipline($permission));
    }

    /**
     * Define la relación hasMany con DisciplineUserRole del modelo User.
     */
    public function disciplineAssignments()
    {
        // El invitado hereda esta relación; la tabla siempre referencia users mediante user_id.
        return $this->hasMany(DisciplineUserRole::class, 'user_id');
    }

    /**
     * Indica si el usuario tiene asignaciones institucionales vigentes por disciplina.
     */
    public function hasActiveDisciplineAssignments(): bool
    {
        return $this->disciplineAssignments()->where('is_active', true)->exists();
    }

    /**
     * Obtiene las disciplinas permitidas para el usuario y la operación solicitada.
     */
    public function allowedDisciplineIds(?string $permission = null): array
    {
        return $this->disciplineAssignments()
            ->where('is_active', true)
            ->when($permission, fn ($query) => $query->whereHas(
                'role.permissions',
                fn ($permissions) => $permissions->where('name', $permission),
            ))
            ->pluck('discipline_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Comprueba el permiso en al menos una de las disciplinas asignadas al usuario.
     */
    public function hasPermissionInAnyDiscipline(string $permission): bool
    {
        return $this->disciplineAssignments()
            ->where('is_active', true)
            ->whereHas('role.permissions', fn ($permissions) => $permissions->where('name', $permission))
            ->exists();
    }

    /**
     * Resuelve el permiso global o, en su ausencia, el permiso en una disciplina asignada.
     */
    public function canGloballyOrInAnyDiscipline(string $permission): bool
    {
        return $this->hasActiveDisciplineAssignments()
            ? $this->hasPermissionInAnyDiscipline($permission)
            : $this->can($permission);
    }

    /**
     * Resuelve el permiso global o el permiso limitado a la disciplina de la operación.
     */
    public function canGloballyOrForDiscipline(string $permission, int|string|null $disciplineId): bool
    {
        if ($this->hasRole('super-admin')) {
            return true;
        }

        return $this->hasActiveDisciplineAssignments()
            ? $this->hasDisciplinePermission($permission, $disciplineId)
            : $this->can($permission);
    }

    /**
     * Comprueba un permiso dentro de la asignación de disciplina indicada.
     */
    public function hasDisciplinePermission(string $permission, int|string|null $disciplineId): bool
    {
        return filled($disciplineId) && $this->disciplineAssignments()
            ->where('is_active', true)
            ->where('discipline_id', $disciplineId)
            ->whereHas('role.permissions', fn ($permissions) => $permissions->where('name', $permission))
            ->exists();
    }

    /**
     * Obtiene una disciplina inicial válida dentro de las asignaciones permitidas al usuario.
     */
    public function defaultDisciplineId(?string $permission = null): ?int
    {
        $ids = $this->allowedDisciplineIds($permission);

        return count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * Obtiene los clubes autorizados al usuario en el contexto deportivo solicitado.
     */
    public function allowedClubIds(string $permission, int|string|null $disciplineId = null): array
    {
        return $this->disciplineAssignments()
            ->where('is_active', true)
            ->whereNotNull('club_id')
            ->when(filled($disciplineId), fn ($query) => $query->where('discipline_id', $disciplineId))
            ->whereHas('role.permissions', fn ($permissions) => $permissions->where('name', $permission))
            ->pluck('club_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Indica si una disciplina tiene un alcance de clubes limitado para el usuario.
     */
    public function hasClubScopeForDiscipline(int|string|null $disciplineId, string $permission): bool
    {
        if (! filled($disciplineId) || $this->hasRole('super-admin') || ! $this->hasActiveDisciplineAssignments()) {
            return false;
        }

        $assignment = $this->disciplineAssignments()
            ->where('is_active', true)
            ->where('discipline_id', $disciplineId)
            ->whereHas('role.permissions', fn ($permissions) => $permissions->where('name', $permission))
            ->first();

        return $assignment !== null && filled($assignment->club_id);
    }

    /**
     * Comprueba acceso al club dentro de la disciplina y permiso solicitados.
     */
    public function canAccessClubInDiscipline(
        string $permission,
        int|string|null $disciplineId,
        int|string|null $clubId,
    ): bool {
        if ($this->hasRole('super-admin')) {
            return true;
        }

        if (! $this->hasActiveDisciplineAssignments()) {
            return $this->can($permission);
        }

        if (! filled($disciplineId)) {
            return false;
        }

        return $this->disciplineAssignments()
            ->where('is_active', true)
            ->where('discipline_id', $disciplineId)
            ->whereHas('role.permissions', fn ($permissions) => $permissions->where('name', $permission))
            ->where(function ($query) use ($clubId): void {
                $query->whereNull('club_id');

                if (filled($clubId)) {
                    $query->orWhere('club_id', $clubId);
                }
            })
            ->exists();
    }

    /**
     * Obtiene un club inicial válido dentro del alcance institucional del usuario.
     */
    public function defaultClubId(string $permission, int|string|null $disciplineId = null): ?int
    {
        $ids = $this->allowedClubIds($permission, $disciplineId);

        return count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * Comprueba permiso y alcance deportivo o institucional sobre el torneo solicitado.
     */
    public function canAccessTournament(string $permission, ?Tournament $tournament): bool
    {
        if (! $tournament) {
            return false;
        }

        return $this->canAccessClubInDiscipline(
            $permission,
            $tournament->discipline_id,
            $tournament->organizer_club_id,
        );
    }

    /**
     * Aplica a una consulta los límites de disciplinas permitidos al usuario.
     */
    public function scopeDisciplineQuery($query, string $permission)
    {
        if ($this->hasRole('super-admin') || ! $this->hasActiveDisciplineAssignments()) {
            return $query;
        }

        return $query->whereKey($this->allowedDisciplineIds($permission) ?: [-1]);
    }
}
