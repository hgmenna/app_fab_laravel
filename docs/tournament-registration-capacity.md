# Cupo y estado de inscripción

`Tournament.registration_capacity` define un límite opcional global para las inscripciones del torneo, independiente de sus horarios y modalidades. Vacío (`null`) significa ilimitado. Cada inscripción ocupa una plaza, tanto en individual como en parejas o equipos.

`TournamentRegistrationCapacity` concentra el recuento, el estado inicial y la autorización. `TournamentRegistration::save()` bloquea la fila del torneo dentro de una transacción; el evento `saving` revalida la capacidad con datos actuales. La web y la app pasan por este mismo control, sin confiar en el estado enviado por el formulario.

Sin pago requerido y con plaza disponible, el estado predeterminado es `aprobado` para cualquier usuario autorizado a inscribir. Con pago pendiente, se conserva `pendiente`. Las inscripciones pendientes de pago reservan una plaza. Las rechazadas o denegadas no la ocupan.

Al completar el límite, sólo el permiso `RegisterBeyondCapacityTournament` en la disciplina correspondiente permite crear otra inscripción. Esta excepción queda `pendiente` y `is_waitlisted = true`, incluso si se solicita aprobarla. La lista de espera no reserva plazas. Para aprobar posteriormente una inscripción en espera debe existir una plaza y estar acreditado el pago cuando corresponda. No se promocionan inscripciones automáticamente al liberarse plazas.

La migración registra el permiso, disponible en Roles como **Inscribir fuera del cupo del torneo**. Ser creador del torneo no concede esa excepción; se mantiene la autorización general del superadministrador.

## Producción

Después de publicar estos cambios en GitHub, ejecutar en la carpeta de producción:

```bash
git pull --ff-only origin main
php artisan migrate --force
php artisan optimize:clear
```

La migración conserva los torneos existentes sin límite. Los cupos por horario continúan validándose independientemente.
