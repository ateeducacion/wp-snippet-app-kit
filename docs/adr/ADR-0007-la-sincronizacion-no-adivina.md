---
id: ADR-0007
title: "La sincronización no adivina qué snippet es cuál ni cómo está codificado"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [12, 13]
  adrs: [ADR-0004]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0007: La sincronización no adivina qué snippet es cuál ni cómo está codificado

## Estado

Propuesta

## Contexto

La sincronización de `src/Dev/` reproduce la de `wp-eventos`
(`scripts/lib/snippet-sync.php`, commit `8912227`), que es la que fijan R-6.2 a
R-6.4. Hay dos casos en los que esa sincronización hace algo que nadie pidió.

**Un nombre repetido.** Cada fichero se une con su snippet por el nombre exacto
de la cabecera `Snippet Name:`:

- El índice se construye una sola vez, con todos los snippets de la tabla, sean
  de la etiqueta que sean: `$existing[ (string) $snippet->name ] = $snippet;`
  (línea 319). Si dos snippets se llaman igual, el segundo pisa al primero.
- Cada fichero se busca en ese índice, `$existing[ $header['name'] ] ?? null`
  (línea 362), y el índice no se actualiza al crear. Dos ficheros con el mismo
  nombre crean dos snippets en la misma pasada.

Code Snippets no impide repetir un nombre: la columna es `name TINYTEXT NOT
NULL` sin índice único, en la 3.9.6 (`src/php/class-db.php`, líneas 170 a 185)
y en la 4.2.0 (`src/php/Core/DB.php`, líneas 178 a 197).

**Un fichero que no es UTF-8.** La huella de R-6.3 sale de `wp_json_encode()`.
Con un texto que no es UTF-8, `json_encode()` falla y `wp_json_encode()`
adivina la codificación de cada cadena para convertirla, con
`mb_detect_encoding()` y el orden de detección de PHP. Pero ese texto no llega
nunca a la tabla: `wpdb::insert()` y `wpdb::update()` pasan los datos por
`process_fields()`, que quita lo que no es válido en el juego de caracteres de
la columna y, si quitó algo, devuelve `false` y no escribe nada. Entonces
`save_snippet()` devuelve `null`, en la 3.9.6 y en la 4.2.0. Hoy el fichero
acaba en «No se pudo guardar el snippet en la base de datos.» en cada pasada,
sin decir por qué.

La revisión de los PR #12 y #13 encontró los dos casos.

## Problema

¿Qué hace la sincronización cuando un nombre no dice a qué snippet se refiere,
o cuando un fichero no es UTF-8?

## Factores de decisión

- **No perder un cambio sin avisar.** Un fichero que se guarda en otro snippet
  deja el sitio con código viejo y la salida diciendo que todo fue bien.
- **No tocar lo que no está claro.** Un snippet guardado no se recupera desde el
  repositorio.
- **Un error dice qué arreglar.** «No se pudo guardar» no lo dice.
- **La misma huella que hoy para todo lo que hoy funciona** (R-6.3).

## Alternativas consideradas

### Opción 1: hacer lo mismo que hoy

Gana el último snippet de la tabla y dos ficheros iguales crean dos snippets.
Dos snippets que declaran lo mismo acaban en `Cannot redeclare`, o una copia
queda sin actualizar para siempre. Con dos aplicativos en el mismo sitio, uno
puede sobrescribir el snippet del otro. Un fichero que no es UTF-8 intenta
guardarse en cada pasada y falla con un mensaje que no dice la causa.

### Opción 2: elegir uno por un criterio fijo

Por ejemplo, el snippet de menor id, o solo los de la etiqueta del aplicativo.
Sigue tocando un snippet que puede no ser el del repositorio, y la persona no se
entera de que hay dos.

### Opción 3: error en cada fichero afectado, antes de llamar al plugin

Un fichero que no es UTF-8, o cuyo nombre llevan otro fichero o más de un
snippet de la tabla, es un error, y no se toca nada de él. Los demás ficheros
siguen (R-6.8).

## Decisión

Se elige la **opción 3**.

- R-6.4 gana dos filas, que se comprueban antes que las demás y en este orden:
  «El fichero no es UTF-8» y «Su nombre lo llevan otro fichero, o más de un
  snippet de la tabla, de cualquier etiqueta», las dos sin llamadas y con
  resultado `error`. En la segunda cuenta todo fichero que se pudo leer, aunque
  no sea UTF-8: su nombre también reclama un snippet.
- El índice sigue siendo el de hoy: todos los snippets de la tabla. Un único
  snippet con ese nombre se adopta aunque no lleve la etiqueta, que es como un
  aplicativo toma hoy un snippet creado a mano.
- La huella de un estado UTF-8 es exactamente la de hoy, y los vectores de R-6.3
  lo comprueban. Un fichero ya no puede dar un estado que no sea UTF-8, así que
  eso solo puede venir de una fila que no escribió `wpdb`. Para ese caso, que es
  defensivo, la huella se calcula sobre los bytes, sin convertirlos: nadie la
  guarda, se calcula a la vez para el fichero y para el snippet y se comparan,
  así que basta con que distinga dos estados.

## Consecuencias

### Positivas

- Un nombre repetido y un fichero en otra codificación se ven en la salida, con
  el fichero y el motivo.
- Cuando dos aplicativos del mismo sitio ya tienen cada uno su snippet con el
  mismo nombre, ninguno toca el del otro.

### Negativas

- Un aplicativo que hoy tenga dos snippets con el mismo nombre deja de
  sincronizar ese fichero hasta que borre uno. Es lo que se busca, pero el
  primer `sync-snippets` tras migrar puede fallar donde hoy no fallaba.
- Mientras solo exista uno de los dos, el otro aplicativo lo adopta y lo
  sobrescribe, como hoy, porque un único snippet con ese nombre se toma por el
  suyo. Lo que lo evita es que cada aplicativo empiece sus nombres por su
  prefijo, que es también lo que mira la comprobación de R-6.9.
- Dos aplicativos del mismo sitio no pueden tener cada uno un snippet con el
  mismo nombre, aunque sus etiquetas sean distintas.

### Neutras

- No cambia nada para quien no repite nombres ni escribe en otra codificación.

## Fuentes

- `scripts/lib/snippet-sync.php` de `wp-eventos` en el commit
  `8912227992b9505338613d98f87c8e083b237a6f`, líneas 309 a 362.
- `codesnippetspro/code-snippets`, etiqueta `v3.9.6` (commit `44f672a`):
  `src/php/class-db.php`, líneas 170 a 185, y `save_snippet()` en
  `src/php/snippet-ops.php`, líneas 601 a 692.
- La misma, etiqueta `v4.2.0` (commit `11ee8f3`): `src/php/Core/DB.php`,
  líneas 178 a 197, y `save_snippet()` en `src/php/snippet-ops.php`, líneas
  1226 a 1376.
- WordPress 7.1.5: `wp-includes/functions.php`, líneas 4443 a 4553
  (`wp_json_encode()`, `_wp_json_sanity_check()` y `_wp_json_convert_string()`),
  y `wp-includes/class-wpdb.php`, líneas 2586 a 2859 (`_insert_replace_helper()`
  y `process_fields()`, que devuelve `false` si `strip_invalid_text()` cambió
  algo).
