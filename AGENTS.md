# Criterios de implementación de toda la aplicación

Estas reglas se aplican a todos los módulos, formatos de torneo, canales y nuevas funcionalidades.

## Arquitectura y reutilización

- Mantener MVC: los modelos representan datos y relaciones; los servicios aplican reglas y transacciones; controladores y páginas coordinan autorización y servicios; las vistas presentan datos.
- Buscar primero el componente o servicio existente. Una operación común debe tener una implementación parametrizada compartida, no una copia por pantalla o modalidad.
- Definir contratos para comportamientos intercambiables. Los consumidores dependen de la abstracción y los adaptadores encapsulan las diferencias de formato o persistencia.
- Usar herencia cuando existe una responsabilidad común estable, como la página base de Organización o el operador transaccional de partidas. Evitar jerarquías sin comportamiento compartido.
- Usar polimorfismo para ejecutar el mismo contrato sobre distintos formatos. Evitar ramificaciones por tipo dentro del consumidor cuando corresponda un adaptador.
- Reutilizar los mismos controles, iconos, colores, campos y componentes de presentación en toda la aplicación. Los cambios generales se realizan en su implementación común.
- Mantener las reglas deportivas particulares en los servicios del formato; no reproducirlas en las vistas ni en los controles comunes.

## Comentarios y documentación

- Cada clase, contrato, trait y método con nombre debe tener un comentario PHPDoc que explique su responsabilidad.
- Documentar parámetros y propiedades con su significado de negocio, unidades, valores permitidos y estructuras de arrays; explicar el resultado, los efectos y las restricciones de concurrencia o autorización.
- Identificar con comentarios las variables de negocio y los estados intermedios de los algoritmos, manteniendo la explicación junto al bloque que los utiliza.
- Explicar los bloques complejos y los callbacks de formularios; no comentar cada asignación ni limitarse a repetir el nombre del método.
- Identificar el propósito y los datos de entrada de plantillas, componentes y funciones JavaScript compartidas. Los comentarios de desarrollo no deben aparecer como explicaciones en la interfaz.
- Al modificar código existente, actualizar sus comentarios y la documentación de arquitectura correspondiente.

## Verificación

- Probar el contrato común y los adaptadores afectados, incluyendo permisos, revisión de concurrencia, dependencias y errores del marcador.
- Una modificación de presentación debe revisarse en Organización y en los canales públicos afectados, conservando navegación y actualización en vivo.
- No declarar una revisión completa de toda la aplicación si sólo se revisó un módulo; indicar con precisión el alcance verificado.
