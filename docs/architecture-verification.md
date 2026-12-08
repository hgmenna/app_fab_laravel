# Verificación de estructura y reutilización

## Alcance implementado

- Reglas de arquitectura para toda la aplicación en `AGENTS.md` y separación de responsabilidades en `architecture.md`.
- Documentación PHP de las declaraciones y propiedades de `app/`, con comprobación reproducible mediante `php tools/check-documentation.php`.
- Abstracción `CompetitionMatchOperator`, herencia transaccional en `MatchOperator` y ejecución polimórfica de cancelación/reinicio para individuales y equipos.
- Herencia de permisos CRUD en `PermissionPolicy` para siete recursos. Las políticas con restricciones por disciplina, club o torneo mantienen sus comprobaciones adicionales.
- Campos, controles, puntajes, presentación de resultados, ancho de grillas y consultas al marcador compartidos por los formatos deportivos.
- Configuración parametrizada de fases, con distancias, duración, descanso, inicio y capacidad; reglas de relevo concentradas en el servicio deportivo y transmitidas al marcador.

## Evidencia

- Auditoría PHP: 1.574 declaraciones y 430 propiedades documentadas, sin ausencias detectadas.
- Pruebas focalizadas finales de operaciones, equipos, marcador, reglas, políticas y documentación: 127 casos, 1.137 aserciones, sin fallos. Pest reporta 125 advertencias del entorno sin `.env` y dos casos aprobados sin advertencias.
- Pruebas adicionales de permisos por disciplina: aprobadas; la preparación de datos se corrigió para que todas las filas de cada inserción tengan las mismas columnas.
- JavaScript de pestañas, actualización de puntos y publicación: siete casos aprobados.
- Marcador Node: once casos aprobados y trece omitidos por requerir la base de integración; ninguno falló.
- Compilación de plantillas Blade: aprobada.
- Vista pública local: selección de zona y fase conservada tras refrescar; grilla de cuatro rondas sin desbordamiento horizontal a 1.440 y 390 píxeles.
- Comparación de tokens: 161 archivos de la segunda revisión sólo cambiaron comentarios; las modificaciones ejecutables quedaron concentradas en políticas y consumidores de competencia identificados.

## Límites de la comprobación

La presencia de PHPDoc no demuestra que cada variable, algoritmo, formulario o archivo JavaScript del sistema tenga una explicación exhaustiva. Tampoco certifica que toda responsabilidad histórica haya sido extraída a un contrato. La revisión semántica de esos elementos sigue siendo necesaria; no se considera terminada una refactorización integral a partir de un recuento de comentarios.

La ejecución general de Pest encontró siete fallos de preparación ajenos al comportamiento modificado: dos pruebas de membresías tienen un esquema de transferencias anterior a `payer_type`; la prueba de inicio carece de `APP_KEY`; cuatro pruebas nacionales ejecutan una migración histórica dependiente de `information_schema` de MySQL sobre SQLite. No se cambió una migración ya desplegada para ocultar esta incompatibilidad. El entorno general debe corregirse antes de afirmar que la suite completa está aprobada.

## Publicación

Los cambios de Laravel y marcador se conservan en commits locales para publicarlos juntos. No requieren una nueva migración ni dependencias adicionales. Tras actualizar Laravel corresponde limpiar sus cachés y verificar la página administrativa, la pública y una operación autorizada. El estado de publicación debe comprobarse en cada servidor; un commit local no constituye un despliegue.
