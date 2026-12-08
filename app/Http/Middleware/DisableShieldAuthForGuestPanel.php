<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;

/** Middleware DisableShieldAuthForGuestPanel: aplica restricciones de acceso o contexto a la solicitud entrante. */
class DisableShieldAuthForGuestPanel
{
    /**
     * Procesa la solicitud y aplica las restricciones del middleware DisableShieldAuthForGuestPanel antes de continuar.
     */
    public function handle($request, Closure $next)
    {
        $panel = Filament::getCurrentPanel();

        if ($panel && $panel->getId() === 'guest') {
            // Desactiva la autenticación de Shield SOLO en este panel
            config(['filament-shield.auth.enabled' => false]);
        }

        return $next($request);
    }
}