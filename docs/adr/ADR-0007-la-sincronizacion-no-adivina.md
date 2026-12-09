---
id: ADR-0007
title: "La sincronización no adivina qué snippet es cuál ni cómo está codificado"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [12]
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
(`scripts/lib/snippet-sync.php`, commit `8912227`), que es la que fija R-6.2 a
R-6.4. Esa sincronización une cada fichero con su snippet por el nombre exacto
de la cabecera `Snippet Name:`:

- Construye el índice una sola vez, antes de recorrer los ficheros:
  `$existing[ (string) $snippet->name ] = $snippet;` (línea 319). Si la tabla
  tiene dos snippets con el mismo nombre, el segundo pisa al primero en el
  índice.
- Busca cada fichero en ese índice, `$existing[ $header['name'] ] ?? null`
  (línea 362), y no lo actualiza al crear. Dos ficheros con el mismo nombre
  crean dos snippets en la primera pasada.

Code Snippets no impide repetir un nombre. La tabla de la versión 4.1.0 declara
`name TINYTEXT NOT NULL` sin índice único (`php/Core/DB.php`, líneas 149 a
168).

Además, la huella de R-6.3 sale de `wp_json_encode()`. Con texto que no es
UTF-8, `json_encode()` falla, y `wp_json_encode()` adivina la codificación de
cada cadena para convertirla, con `mb_detect_encoding()` y el orden de
detección que tenga configurado PHP. El kit no carga WordPress en sus
decisiones (R-6.11), así que no puede llamarla.

La revisión del PR #12 encontró los dos casos.

## Problema

¿Qué hace la sincronización cuando un nombre no dice a qué snippet se refiere,
y cómo calcula la huella de un texto que no es UTF-8?

## Factores de decisión

- **No perder un cambio sin avisar.** Un fichero que se guarda en otro snippet,
  o un cambio que la huella no ve, deja el sitio con código viejo y la salida
  diciendo que todo fue bien.
- **No tocar lo que no está claro.** Un snippet guardado no se puede recuperar
  desde el repositorio.
- **La misma huella que hoy para todo lo que hoy funciona** (R-6.3).

## Alternativas consideradas

### Opción 1: hacer lo mismo que hoy

Gana el último snippet del índice, dos ficheros iguales crean dos snippets y la
huella cambia los bytes que no son UTF-8 por U+FFFD. Dos snippets que declaran
lo mismo acaban en `Cannot redeclare`, una copia queda sin actualizar para
siempre, y dos versiones del mismo fichero que solo difieren en esos bytes
tienen la misma huella, así que el cambio no se guarda.

### Opción 2: elegir uno por un criterio fijo

Por ejemplo, el de menor id. Sigue tocando un snippet que puede no ser el del
repositorio, y la persona no se entera de que hay dos.

### Opción 3: error en cada fichero afectado, y huella de los bytes

Un nombre que comparten dos ficheros, o dos snippets de la tabla, es un error
en cada fichero con ese nombre, sin tocar nada de él. Los demás ficheros siguen
(R-6.8). Si el JSON del estado falla porque un texto no es UTF-8, la huella es
la del estado serializado tal cual, byte a byte.

## Decisión

Se elige la **opción 3**.

- R-6.4 gana una fila: «Su nombre lo llevan dos ficheros, o más de un snippet
  guardado», sin llamadas y con resultado `error`.
- La huella de un estado que es UTF-8 es exactamente la de hoy, y los vectores
  de R-6.3 lo comprueban. La de un estado que no lo es solo tiene que distinguir
  dos estados distintos, porque nadie la guarda: se calcula a la vez para el
  fichero y para el snippet y se comparan.

## Consecuencias

### Positivas

- Un nombre repetido se ve en la salida, con el fichero y el motivo, en vez de
  acabar en un error de PHP o en una copia olvidada.
- Un cambio en un fichero que no es UTF-8 se guarda.

### Negativas

- Un aplicativo que hoy tenga dos snippets con el mismo nombre deja de
  sincronizar ese fichero hasta que borre uno. Es lo que se busca, pero el
  primer `sync-snippets` tras migrar puede fallar donde hoy no fallaba.
- Para un fichero que no es UTF-8, la huella no coincide con la de
  `wp_json_encode()`. No cambia qué se guarda: los dos métodos dicen «igual» a
  dos estados iguales.

### Neutras

- No cambia nada para quien no repite nombres ni guarda texto en otra
  codificación.

## Fuentes

- `scripts/lib/snippet-sync.php` de `wp-eventos` en el commit
  `8912227992b9505338613d98f87c8e083b237a6f`, líneas 309 a 362.
- `php/Core/DB.php` de Code Snippets 4.1.0, líneas 149 a 168: la tabla no tiene
  índice único sobre `name`.
- `wp-includes/functions.php` de WordPress 7.1.5, líneas 4443 a 4544:
  `wp_json_encode()`, `_wp_json_sanity_check()` y `_wp_json_convert_string()`,
  que llama a `mb_detect_encoding()` con `mb_detect_order()`.
- La revisión del PR #12.
