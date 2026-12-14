---
id: ADR-0019
title: "El confinamiento es al directorio que se lee, y Windows nativo no se prueba"
status: Aceptada
date: 2026-12-14
related:
  issues: [37]
  prs: [32]
  adrs: [ADR-0006, ADR-0017]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "SubQ Savant 1.4 Free"
---

# ADR-0019: El confinamiento es al directorio que se lee, y Windows nativo no se prueba

## Estado

Aceptada. Aprobada por quien mantiene el kit el 2026-12-14, con la
implementación del PR #49 (issue #37).

## Contexto

El PR #32 añadió `Files::confined( $root, $path )`, que resuelve un enlace paso
a paso y rechaza lo que sale de `$root`, y un bloqueo por proyecto en el
directorio temporal. La revisión del PR dejó tres preguntas para el issue #37:
si se confina al proyecto o a la carpeta que se lee, si Windows nativo es un
entorno que haya que soportar, y cuánto debe esperar el bloqueo.

## Problema

¿Cuál es el límite del confinamiento, qué entornos se prueban de verdad, y
cuánto espera un comando que encuentra el proyecto bloqueado?

## Factores de decisión

- **Lo que se lee es lo que el manifiesto nombra.** `assets.dirs` nombra
  carpetas de assets y `snippets.dir` una de snippets: un enlace que sale de
  ellas lee algo que el manifiesto no nombra, aunque esté en el proyecto.
- **Ampliar el acceso en silencio no es simplificar.** Un confinamiento al
  proyecto dejaría que un asset leyera cualquier fichero del proyecto.
- **Lo que no se prueba no se promete.** El CI corre en Ubuntu y las
  comprobaciones locales se escriben para macOS y Linux; no hay ningún job de
  Windows.
- **El bloqueo no es una barrera de seguridad.** Serializa los comandos del
  propio kit: `flock()` sobre un fichero del temporal.

## Alternativas consideradas

### Opción 1: confinar siempre al proyecto

- **Pros:** un solo límite que explicar, y menos diagnósticos que parecen
  contradecirse.
- **Contras:** un enlace de `assets/css/` a otro sitio del proyecto se
  empaquetaría como asset, y `snippets.dir` podría leer fuera de los snippets.

### Opción 2: confinar a la carpeta que se lee, y decirlo

- **Pros:** el acceso no crece, el mensaje dice qué carpeta se sale, y quien
  tenga un enlace legítimo entre carpetas lo ve y decide.
- **Contras:** un enlace dentro del proyecto se rechaza; hay que explicarlo.

### Opción 3: normalizar rutas para Windows nativo

- **Pros:** funcionaría también en Windows sin WSL.
- **Contras:** otro camino de código que nadie prueba, para un entorno que el
  kit no soporta hoy: `realpath()` da `\`, hay letras de unidad y los tests
  usan permisos y enlaces que Windows no da igual.

## Decisión

- **Se confina al directorio que se lee**, no al proyecto: `Files::confined(
  $dir, $path )` garantiza que el resultado está bajo `$dir`. En el
  empaquetador, un asset se confina a `assets/<dir>` y un fichero de snippet a
  `snippets.dir`. Un enlace que sale de esa carpeta se rechaza aunque siga en
  el proyecto, y el diagnóstico nombra la carpeta, no «el proyecto».
- **Windows nativo no es un entorno soportado.** Se desarrolla en macOS o
  Linux; el CI corre en Ubuntu. Las rutas se escriben con `/` y no se
  normalizan letras de unidad ni separadores de Windows. En Windows se usa
  WSL, que es donde wp-env y Docker funcionan.
- **El bloqueo espera sin límite.** El núcleo suelta el `flock()` cuando el
  proceso que lo tiene termina, así que un fichero olvidado no bloquea, y lo
  único que se espera es otro comando del kit, que termina. Un límite haría
  fallar un bundle o una sincronización largos sin motivo. No es una barrera
  de seguridad: en una máquina compartida, el fichero de otro usuario no se
  puede abrir, y el mensaje dice cuál es y qué borrar.

## Consecuencias

### Positivas

- El acceso a disco no crece al simplificar.
- Los diagnósticos dicen la verdad.
- No hay código de portabilidad que nadie prueba.

### Negativas

- Un enlace a otra carpeta del proyecto deja de leerse, y hay que copiar el
  fichero o quitar el enlace.
- Quien use Windows nativo no está soportado, aunque PHP funcione allí.
- Si un comando del kit se cuelga con el bloqueo tomado, el siguiente espera
  hasta que se mate el primero.

### Neutras

- El nombre del fichero de bloqueo sigue siendo predecible: `snippet-app-`
  con el hash de la ruta real del proyecto.
