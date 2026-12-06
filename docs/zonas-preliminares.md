# Zonas preliminares y horarios de inscripción

## Configuración del torneo

En Datos del Torneo, desactivar **Elegir horario al inscribirse** permite recibir inscripciones sin turno aunque existan horarios configurados. La selección se oculta tanto en el formulario administrativo como en la inscripción móvil. Los torneos existentes conservan activada la opción.

## Armado de zonas

1. En Competencia, abrir **Configurar zonas** y seleccionar **Preliminares · sin horario**.
2. Indicar una cantidad y pulsar **Generar zonas vacías**, o agregar las filas individualmente.
3. Completar los jugadores disponibles y guardar. Las zonas pueden quedar vacías o incompletas mientras sean preliminares. No se generan partidos ni se publican.
4. Abrir **Asignar horario y confirmar zonas**, seleccionar una o varias y elegir un turno. El selector permite crear un horario nuevo con modalidad, fecha y cupo.
5. Confirmar. Cada zona debe tener 3 o 4 jugadores. El sistema verifica modalidad, inscripciones aprobadas y capacidad, y actualiza conjuntamente zonas, inscripciones y entradas de competencia. Si falla una comprobación, no se asignan horarios parcialmente.

Los partidos se generan al confirmar las zonas. No se permite preparar la siguiente fase mientras queden zonas preliminares.

## Estado inicial de inscripción

Las altas del creador registrado del torneo y de un superadministrador se proponen como aprobadas en torneos sin cobro. En torneos pagos continúan pendientes hasta acreditar el pago. Los demás usuarios mantienen el estado pendiente.

La migración recupera el creador de torneos existentes desde su primera auditoría de creación, cuando existe. No se infiere el creador si no hay esa información.

## Actualización del servidor

Desde el directorio de la aplicación:

```bash
git pull --ff-only origin main
php artisan migrate --force
php artisan optimize:clear
```
