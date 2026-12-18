---
id: ADR-0021
title: "Selección de bundles y comprobaciones de los aplicativos"
status: Propuesta
date: 2026-12-18
related:
  issues: [71, 72, 74, 75, 76, 77]
  prs: [73, 78, 79, 80, 81, 82, 83]
  adrs: [ADR-0002, ADR-0009, ADR-0011, ADR-0012, ADR-0014, ADR-0019]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
---

# ADR-0021. Selección de bundles y comprobaciones de los aplicativos

## Estado

Propuesta.

## Contexto

[Formación](https://github.com/ateeducacion/wp-formacion/blob/8dc9502364c2520e19757a9c91b014a0d8477e1f/build/pack-app.php)
necesita el código para capturar las pantallas que usará la ayuda (#72).
[Dotaciones](https://github.com/ateeducacion/wp-dotaciones/blob/285a893d42c156111cbcdfeda1402a937c820957/scripts/check-shortcode.php)
comprueba el registro de un shortcode antes de alterar datos locales (#77).
Ambos y [Psicología](https://github.com/ateeducacion/wp-psicologia-educativa/blob/cc4694902bf4683b0c221a32a4e0f5cd66a4910b/.github/workflows/ci.yml)
repiten la provisión y la interpretación del informe de Plugin Check (#74 y
#76). El workflow y Playground resuelven el kit por separado de Composer
(ADR-0002, #75).

## Problema

¿Cómo retirar esas copias sin perder la comprobación de las salidas, el orden
de la provisión ni la capacidad de cada aplicativo de imponer controles propios?

## Factores de decisión

- Los aplicativos actuales deben seguir funcionando al actualizar el paquete.
- El empaquetador conoce todas las entradas y salidas (ADR-0019).
- WordPress carga los snippets al principio de cada petición (R-6.9).
- Las pruebas funcionales y los datos de demostración dependen del aplicativo.

## Alternativas consideradas

Filtrar el manifiesto en el aplicativo oculta colisiones con otras salidas.
Elegir por tipo no distingue dos ayudas. Un campo de PHP libre en el
manifiesto o una orden en una entrada del workflow obligaría a interpretar
código donde basta un nombre o un booleano. Un job independiente con su propio
wp-env permite aislar comprobaciones, a cambio de repetir arranque y provisión
y competir por los mismos puertos en un runner propio (#74).

## Decisión

- Seleccionar por `output` con `bundle --only=RUTA`, repetible. El filtro
  limita el ensamblado y la escritura o comparación, después de conservar
  todas las declaraciones para validar conflictos.
- Admitir `check.shortcodes` y consultar [el registro de WordPress](https://developer.wordpress.org/reference/functions/shortcode_exists/)
  en el adaptador de la segunda petición, antes de los scripts de provisión.
- Ofrecer `make check-plugin` como opción. El envoltorio vive solo en el
  entorno de prueba. Se exige el estado del comando y una salida reconocida
  según las pruebas de #76. Los avisos bloquean por defecto.
- Ofrecer un solo booleano, `wp-env-checks`, que añade `make check-wp-env`
  al job `test` tras `make up`. Cada aplicativo agrupa allí sus controles.
  El llamador mantiene la responsabilidad sobre concurrencia y runners.
- Comprobar con `make check-kit` el paquete instalado, el lock, el workflow,
  el ZIP de Playground cuando se use y los ficheros generados. Con etiquetas,
  se conserva la compatibilidad de R-10.5 y el ZIP sigue la versión del lock.
  Para ensayar en un borrador antes de publicar, exigir en los tres sitios
  el mismo commit completo ya integrado, instalación limpia y CI de ese
  commit. La plantilla sigue usando etiquetas (ADR-0014).
- El `summary` de la plantilla exige éxito explícito de cada job obligatorio
  de su workflow (#71). Otros workflows y servicios conservan sus propios
  controles.

## Consecuencias

### Positivas

Se reutilizan el bloqueo y la escritura atómica de la CLI. El aplicativo
puede comprobar sus permisos y ejecutar Plugin Check sin volver a provisionar
WordPress. Las actualizaciones tienen una comprobación local reproducible.

### Negativas

Los controles del mismo job comparten estado y tiempo de ejecución. Una
cancelación forzada puede impedir la limpieza. Quien use un runner persistente
tiene que reservarlo y comprobar su estado. Un cambio de formato de Plugin
Check exigirá revisar el lector antes de aceptar el resultado.

[Composer](https://getcomposer.org/doc/04-schema.md#package-links) resuelve
los metadatos de una referencia `dev-main#…` desde la rama. El lock fija la
instalación ensayada, pero una nueva resolución podría leer otros metadatos.
Dependabot tampoco garantiza actualizaciones de ese SHA-256 (ADR-0014).
El ensayo acaba al sustituir las referencias por la versión publicada.

### Neutras

El bundle especializado que no sea `src` ni `html` sigue en el aplicativo
(R-4.6.1), al igual que las comprobaciones de sus rutas y de sus permisos.
