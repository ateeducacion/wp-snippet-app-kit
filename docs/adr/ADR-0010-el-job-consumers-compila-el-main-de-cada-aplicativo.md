---
id: ADR-0010
title: "El job consumers compila el main de cada aplicativo y solo falla cuando ha migrado"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [20]
  adrs: [ADR-0006, ADR-0009]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0010: El job consumers compila el main de cada aplicativo y solo falla cuando ha migrado

## Estado

Propuesta

## Contexto

La suite `golden` compara el empaquetador con una copia fijada de cada
aplicativo público (R-4.7.2). Esa copia no avisa de que el `main` de un
aplicativo haya cambiado y el kit ya no lo compile, y del aplicativo privado no
puede haber copia (R-4.7.3). R-14.3 pide un job `consumers` que instale el kit
del PR en cada `main` como repositorio Composer `path`, genere los bundles con
la CLI y los compare, con tres condiciones:

- Hasta que un aplicativo migra, el resultado es informativo.
- Después, falla si el bundle no se genera, tiene diagnósticos o no pasa
  `php -l`. La diferencia de bytes solo se informa.
- El aplicativo privado se clona con un token de solo lectura que los PR desde
  forks no reciben, y su salida se limita al veredicto y a los recuentos.

Hoy ningún aplicativo tiene `snippet-app.json`, y el `main` de `wp-eventos`
tiene seis interpolaciones con llaves que el kit rechaza (pregunta abierta 2).

## Problema

¿Cuándo ha migrado un aplicativo, de dónde sale el manifiesto de uno que no ha
migrado y cómo se nombra el aplicativo privado en un repositorio público?

## Factores de decisión

- Nada del aplicativo privado en el repositorio ni en los registros (R-4.7.3).
- Un resultado útil para los aplicativos sin migrar, sin bloquear los PR del
  kit por algo que el kit no puede arreglar.
- Que el kit del PR gane al que el aplicativo ya tenga instalado.

## Alternativas consideradas

### 1. Saltar los aplicativos sin `snippet-app.json`

- **Pros.** No hace falta ningún manifiesto prestado.
- **Contras.** Hasta el hito 11 el job no compilaría nada, y nadie vería qué
  le falta a cada `main` para migrar.

### 2. El manifiesto de la copia golden como reserva (elegida)

`tests/fixtures/consumers/<aplicativo>/snippet-app.json` ya describe cada
aplicativo público. Si su `main` no tiene manifiesto, el job copia ese y lo
informa todo sin fallar. El aplicativo privado no tiene copia, así que sin
manifiesto propio el job solo dice «sin snippet-app.json».

- **Pros.** Los cuatro públicos se compilan desde el primer día, y el
  resumen dice cuántos diagnósticos tiene cada uno.
- **Contras.** La copia está fijada a un commit, así que, si el `main` cambia
  de forma, el manifiesto prestado puede dejar de servir y el resumen culpa a
  un manifiesto que no es del aplicativo.

## Decisión

- **Migrado** quiere decir que el `main` tiene `snippet-app.json`. Desde
  entonces el job falla si `snippet-app bundle` no sale con 0, y como la CLI
  pasa `php -l` antes de escribir (R-4.5.1), eso cubre las tres condiciones.
- **El kit del PR.** `composer config repositories.kit` pone el repositorio
  `path` delante de los demás, así que gana al repositorio `vcs` que tendrá un
  aplicativo migrado. Antes se fija `platform.php` a `8.3.0` (ADR-0006).
- **La comparación** es `cmp -s` de cada bundle contra una copia del
  versionado, y el resumen solo da cuántos son iguales.
- **El aplicativo privado.** Su repositorio y su token vienen de dos secretos,
  `CONSUMERS_PRIVATE_REPO` y `CONSUMERS_TOKEN`. El token solo llega al paso que
  clona. El entorno del job solo dice si existe, porque el paso siguiente
  ejecuta código de cada aplicativo (los scripts de Composer y el autoload) y,
  si el token estuviera en él, cualquiera que pudiera cambiar el `main` de un
  aplicativo público podría leer el privado. Sin el token, el paso de clonar
  se salta: así pasa en los PR desde forks y en los de Dependabot, que no
  reciben secretos, y hasta que alguien los cree (pregunta abierta 9). Su
  salida va a `/dev/null` y sus diagnósticos no se imprimen. En el resumen
  aparece como «privado».

## Consecuencias

### Positivas

- Un cambio del kit que rompa el `main` de un aplicativo migrado no se puede
  mezclar.
- El resumen de cada PR dice cuánto le falta a cada aplicativo para migrar.

### Negativas

- `composer require` instala todas las dependencias de desarrollo del
  aplicativo, unos 10 s por aplicativo, aunque solo haga falta el kit.
- Un aplicativo sin migrar puede tener el job en verde con diagnósticos:
  hay que leer el resumen.
- GitHub solo enmascara un secreto cuando aparece literal. Si el aplicativo
  privado imprimiera su nombre de otra forma, solo lo evita que su salida vaya
  a `/dev/null`.
- Hasta que existan los secretos, el aplicativo privado no se compara.

## Fuentes

- Ensayo en la imagen de PHP 8.3 del kit con el `main` de `wp-eventos` y de
  `wp-formacion`. Sin manifiesto propio, eventos da 6 diagnósticos y el job
  sale con 0. Con manifiesto, el mismo `main` sale con 1, y formacion genera
  sus dos bundles. Como privado, con manifiesto, el job solo escribe su fila
  del resumen.
- `composer config --help` (Composer 2.11.3): «--append: When adding a
  repository, append it (lowest priority) to the existing ones instead of
  prepending it (highest priority)».
