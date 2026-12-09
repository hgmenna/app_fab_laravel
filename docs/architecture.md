# Arquitectura

## Visión general

Es un monolito Laravel. Filament y Livewire resuelven administración; Blade y controladores entregan vistas públicas, PDF y JSON.

```mermaid
flowchart LR
    U[Administrador] --> A[Panel /admin]
    P[Visitante] --> G[Panel /invitado]
    P --> W[Páginas públicas]
    A --> F[Filament]
    G --> F
    W --> C[Controladores]
    F --> S[Servicios]
    C --> S
    S --> M[Modelos]
    M --> D[(MySQL)]
```

## Capas

- `app/Filament/Resources`: tablas, formularios y acciones.
- `app/Filament/Pages`: competencia, rankings y flujos especiales.
- `resources/views`: Blade, páginas públicas, impresión y PDF.
- `app/Services`: transacciones y reglas reutilizables.
- `app/Models`: relaciones, conversiones, alcances y estado.
- `app/Policies`: autorización por recurso.

La interfaz recopila y valida. Las reglas deportivas deben residir en servicios. Una operación que escribe varias tablas debe ser atómica.

## Principios comunes a toda la aplicación

Las reglas de `AGENTS.md` alcanzan administración, afiliaciones, pagos, rankings, torneos, canales móviles y publicaciones. Antes de agregar un comportamiento se identifica la responsabilidad existente y se extiende mediante parámetros, composición o un contrato; no se copia un formulario, control o servicio para cada caso.

La herencia se reserva para un ciclo de vida común estable. Los contratos permiten sustituir implementaciones con distinta persistencia sin que el consumidor pregunte por el tipo concreto. Los adaptadores conservan las diferencias reales de dominio; las validaciones y la presentación comunes se comparten. Las decisiones de autorización permanecen en Policies y en las comprobaciones de alcance del usuario.

Cada declaración propia de clase, contrato, trait y método de `app/` tiene PHPDoc. Los comentarios explican responsabilidad y contexto; los parámetros con estructuras o efectos no evidentes se describen de forma explícita. `php tools/check-documentation.php` comprueba su presencia mediante el tokenizador de PHP; la precisión de la explicación requiere revisión del código.

## Paneles

`AdminPanelProvider` configura `/admin` con autenticación, recuperación de contraseña, correo verificado, notificaciones y Shield.

`GuestPanelProvider` configura `/invitado` sin inicio de sesión. `AssignGuestUser` y `AppServiceProvider` aplican los permisos del rol `Jugador`. Toda nueva capacidad pública requiere revisar ese rol.

## Rutas públicas

`routes/web.php` publica torneos, rankings, resultados de cinco quillas, PDF por sección y documentos firmados de transferencias, inscripciones y membresías. Los JSON deben contener sólo información publicada. Las URLs firmadas protegen documentos individuales.

## Autorización

Se combinan Policies, Spatie Permission y Filament Shield. Para un recurso nuevo: definir Policy, registrar permisos, asignar roles, revisar invitado y probar acceso permitido/denegado.

`PermissionPolicy` reúne las operaciones CRUD de los recursos con permisos directos de Shield. City, Club, Country, Federation, Role, State y TournamentInstance sólo declaran su identificador de recurso; Laravel ejecuta los mismos métodos heredados. Las políticas que además restringen disciplina, club o torneo conservan sus validaciones específicas. No se debe sustituir una política con alcance por la política CRUD sin comprobar esos permisos.

## Archivos

Logos, fotos, reglamentos y comprobantes usan el disco Laravel. Las vistas deben tolerar archivos ausentes. Ejecute `php artisan storage:link` cuando corresponda.

## Livewire

### Presentación y acciones de competencia

Los formatos de torneo comparten presentación y controles. Antes de crear una variante, extender los componentes existentes:

- `App\View\Components\Competition\Score` decide la presentación de un puntaje pendiente, en vivo o confirmado; `components/competition/score.blade.php` sólo dibuja ese dato.
- `components/competition/result-line.blade.php` alinea una etiqueta y dos puntajes. La matriz de enfrentamientos reutiliza ese componente.
- `partials/competition-score-style.blade.php` concentra colores y presentación de puntajes y ganadores para Organización y la web pública, tanto individual como por equipos.
- `App\Filament\Support\CompetitionMatchActions` construye los controles comunes de llamar, cancelar, reintentar y cargar resultados. Cada página agrega su autorización, formulario y ejecución sobre esos controles.
- `CompetitionMatchFields` construye los campos operativos parametrizados, como la programación de una partida.
- `CompetitionPhaseConfiguration` valida y serializa distancias, duración, descanso, inicio y capacidad de mesas. Recibe las distancias iniciales del formato deportivo y calcula horarios por bloques; no decide las reglas del deporte. Los campos de configuración se reutilizan en ambos formatos.
- `components/competition/bracket.blade.php` recibe la cantidad de rondas y distribuye el ancho disponible entre ellas. El mismo estilo compartido se aplica a las grillas públicas y administrativas.
- `competition-match-grid` y `competition-score-pair` comparten la geometría de encabezados y partidas. Los formatos parametrizan las columnas y la anchura lógica mínima de sus rondas; etiquetas y operaciones no desplazan el eje de los puntajes. Los equipos conservan una sola línea en el encabezado y los nombres de jugadores pueden ocupar varias líneas dentro de su columna.
- `fab-competition-bracket-fit.js` asigna a la llave una pantalla completa mediante proporciones relativas, sin descontar encabezados, pestañas ni pie de la página. Distribuye las rondas en toda esa altura y ajusta el contenido si no cabe. Recalcula al cambiar de pestaña, resultados, fuentes o tamaño de ventana; conserva los controles y retira el ajuste al imprimir.
- `CompetitionMatchOperator` es el contrato de cancelación y reinicio. `MatchOperator` aporta la transacción común; `IndividualMatchOperator` y `TeamMatchOperator` implementan la persistencia de cada formato. `CompetitionPage::executeMatchOperation` ejecuta ese contrato polimórficamente.
- `CompetitionMatchOperations` concentra las comprobaciones generales de estados y protección de partidas dependientes. Los adaptadores delegan a los servicios deportivos el cálculo específico del formato.
- `CompetitionTableAvailability` usa la cantidad configurada del bloque o fase como rango de mesas. Excluye reservas locales y tablets ocupadas; las mesas sin tablet siguen disponibles. Los adaptadores de marcador sólo envían automáticamente cuando la mesa elegida está vinculada. Una tablet fuera del rango nunca amplía la capacidad del torneo.
- `MarkerApi::matches` centraliza el protocolo, la deduplicación y los lotes de consultas al marcador. Los servicios deportivos no implementan otro transporte.

Los controladores HTTP y las páginas Livewire coordinan autorización y operaciones; los servicios mantienen las reglas deportivas y los modelos la persistencia. Las vistas no deben recalcular clasificación, decidir permisos ni consultar el marcador. Las reglas particulares de un formato se implementan en su servicio, sin copiar los controles o estilos de otro torneo.

La configuración de equipos se almacena en `state.phase_settings.zones` y `state.phase_settings.knockout`. Cada enfrentamiento conserva sus distancias para validar resultados y enviar el mismo objetivo al marcador. Las distancias no cambian una vez iniciada la fase. El relevo exige una distancia divisible por cuatro y comunica `relaySegment = distancia / 4`; ambos equipos cambian de integrante al cruzar el mismo umbral. La programación sugiere horarios y el llamado reserva la mesa.

La revisión automática `php tools/check-documentation.php` comprueba clases, contratos, métodos y propiedades de `app/`. Esta cobertura verifica presencia de documentación; no certifica por sí sola una refactorización completa ni la calidad de cada comentario. Los parámetros estructurados, variables de negocio y efectos deben explicarse al revisar cada responsabilidad.

El formulario vive en el estado del componente. Repetidores y selects requieren rutas y claves estables. Reemplazar nodos con HTML externo o claves cambiantes rompe el enlace Livewire. Tras desplegar cambios de formulario ejecute `php artisan optimize:clear`.

## Salud y diagnóstico

- `/up`: salud.
- `storage/logs/laravel.log`: errores.
- `/livewire/update`: respuesta útil ante fallas interactivas.
- tabla `notifications`: avisos administrativos.

## Riesgo conocido

La ruta `/debug-path`, si permanece habilitada, expone rutas internas. Debe eliminarse o limitarse al entorno local en una revisión de seguridad.
