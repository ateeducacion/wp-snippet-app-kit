---
id: ADR-0009
title: "La CLI sabe que está en WordPress por $args y recibe Code Snippets de load.php"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [18, 19]
  adrs: [ADR-0005, ADR-0008]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0009: La CLI sabe que está en WordPress por $args y recibe Code Snippets de load.php

## Estado

Propuesta

## Contexto

La CLI (§7) junta piezas que ya existen: el empaquetador, el validador del
manifiesto, la coherencia con `.wp-env.json` y la sincronización. El contrato
le pone tres condiciones que tiran en direcciones distintas:

- `sync-snippets` y `check-snippets` corren dentro de WordPress, con `wp
  eval-file vendor/bin/snippet-app <subcomando>` o con un `require` en
  Playground, y fuera de él salen con 2 (R-7.4).
- `src/Cli/` no depende de WordPress, y la suite `unit` sola cubre el 100 % de
  sus líneas (R-2.3.3, R-13.1.5) y, desde el PR #14, de sus ramas y caminos.
- El adaptador, `src/Dev/CodeSnippets.php`, solo se compila bajo WordPress. Si
  se compila sin él, sus llamadas a funciones de Code Snippets dan otros
  códigos de operación, y sus ramas no casan con las de la suite `wordpress` al
  unir los informes (ADR-0008).

Además, R-4.5.1 pide `php -l` con el PHP que ejecuta la CLI antes de escribir
un bundle, R-2.5.4 que la escritura sea atómica y no deje nada si hay
diagnósticos, y R-2.5.2 una salida 3 para un error interno que ninguna entrada
alcanza, porque cada entrada tiene su diagnóstico.

## Problema

¿Cómo sabe la CLI que está dentro de WordPress y cómo obtiene Code Snippets,
sin una rama en `src/Cli/` que la suite `unit` no pueda recorrer y sin nombrar
el adaptador fuera de WordPress?

## Factores de decisión

- Cobertura de ramas y caminos de `src/Cli/` con la suite `unit` sola.
- El adaptador no se compila fuera de WordPress (ADR-0008).
- `bin/snippet-app` no tiene lógica propia (R-7.1).
- Lo mismo dentro de `wp eval-file` que en Playground.

## Alternativas consideradas

### 1. Preguntar a PHP: `defined( 'ABSPATH' )` o `function_exists()`

- **Pros.** Es lo que haría cualquier script.
- **Contras.** La rama de «dentro» solo se recorre con WordPress cargado, así
  que la suite `unit` no la cubre. Además, para construir el adaptador
  `src/Cli/` tendría que nombrarlo. Con `defined()` hay otro riesgo: PHP puede
  resolver la constante al compilar si ya existe, y entonces el fichero da
  otros códigos de operación según dónde se compile, el mismo problema que
  con el adaptador.

### 2. Que `bin/snippet-app` decida y pase el resultado

- **Pros.** `src/Cli/` no necesitaría saber nada.
- **Contras.** Es lógica en `bin/`, que R-7.1 prohíbe, y nadie la cubre.

### 3. `$args` y `load.php` (elegida)

`wp eval-file` deja los argumentos que van tras el fichero en la global
`$args` (`global $args;` en `EvalFile_Command::execute_eval()` de
`wp-cli/eval-command`, dentro de WP-CLI 3.0.1, líneas 86 a 89), y en
Playground hay que definirla antes del `require`. Antes del `eval()`, WP-CLI
cambia `__DIR__` y `__FILE__` por los del fichero, así que el proxy que
Composer pone en `vendor/bin/` encuentra el autoload del aplicativo. Solo dentro de WordPress existe. `main()` la mira en `$GLOBALS`, y
fuera de ella usa `$argv`. Un test de la suite `unit` recorre los dos caminos
cambiando `$GLOBALS`.

Code Snippets llega de `src/Dev/load.php`, que ahora termina con `return new
CodeSnippets();`. `run()` recibe la ruta del fichero que lo devuelve
(`Application::LOADER`), y los tests le pasan uno que devuelve el doble. Así,
`src/Cli/` no nombra el adaptador y solo lo carga dentro de WordPress.

## Decisión

Alternativa 3, con estas piezas:

- **Salida.** `run()` devuelve el código y lo que va a `STDOUT` y a `STDERR`,
  y `main()` lo imprime. Los tests corren `run()` en el mismo proceso, y la
  suite `cli` lanza `bin/snippet-app` como proceso (R-7.6).
- **Proyecto.** El proyecto es el directorio actual. En wp-env, `--env-cwd`
  apunta al aplicativo, como ya hacen los tests del kit.
- **Escritura.** Cada bundle va a `<salida>.tmp`, en su mismo directorio.
  Después, cada temporal pasa `php -l` con `PHP_BINARY -n -d log_errors=0`, y
  solo si todos lo pasan se renombran. Si falla uno, se borran todos. Sin
  `php.ini` no se carga Xdebug, que cambiaría el mensaje, y el error sale solo
  por `STDOUT`.
- **`php -l` y no `token_get_all()`.** `TOKEN_PARSE` solo analiza, y
  `php -l` además compila: un `break;` fuera de un bucle pasa el análisis y
  falla al compilar («'break' not in the 'loop' or 'switch' context», probado
  con PHP 8.3 y 8.6).
- **Salida 3.** El empaquetador lanza `RuntimeException` si un bundle sin
  diagnósticos rompe una postcondición (R-4.5.4), y `run()` la convierte en 3.
  Como ninguna entrada llega ahí, `run()` recibe el empaquetador, y un doble
  que lanza la excepción prueba la salida.
- **Cobertura.** La suite `wordpress` solo mide `src/Dev/`. Lo demás lo
  cubre la suite `unit` sola, y unir dos informes del mismo fichero falla si
  no se compiló igual: PHP pone el valor de la constante de otra clase
  (`ManifestValidator::SCHEMA`) al compilar solo si esa clase ya está
  cargada, y entonces numera las ramas de otra manera. Tampoco se pasa un
  método como `self::metodo( ... )` si solo se llama así: Xdebug apunta esas
  llamadas a `metodo`, sin la clase, y el método sale sin cubrir.
- **Dos subcomandos en WordPress.** La comprobación necesita una petición que
  haya cargado el código recién sincronizado, así que `check-snippets` va
  aparte de `sync-snippets` (pregunta abierta 6, PR #18).

## Consecuencias

### Positivas

- La suite `unit` cubre `src/Cli/` entera, ramas y caminos incluidos, sin
  WordPress.
- `tests/WordPress/CliTest.php` lanza `wp eval-file bin/snippet-app` de verdad
  en wp-env, con las dos versiones de Code Snippets. A mano, en el mismo
  contenedor, también funciona con el proxy de Composer de un aplicativo que
  instala el kit.
- Un bundle a medio escribir nunca sustituye al anterior.

### Negativas

- Quien use Playground tiene que definir `$args` antes del `require`. Sin ella,
  la CLI cree que está fuera de WordPress y `sync-snippets` sale con 2.
- `exec()` puede estar desactivado en algún PHP (`disable_functions`). Entonces
  `bundle` acaba con un error de PHP al pasar `php -l`: no sustituye ningún
  bundle, pero deja los temporales `.tmp`.
- `wp eval-file --skip-wordpress` también define `$args`, así que la CLI cree
  que está dentro de WordPress, y `sync-snippets` falla al no encontrar las
  funciones de Code Snippets.
- Si el proceso muere entre los temporales y los renombrados, quedan ficheros
  `.tmp` junto a los bundles. La sincronización solo lee `*.php`, así que no
  los sube, pero hay que borrarlos a mano.
- Lanzada desde un subdirectorio, la CLI no encuentra `snippet-app.json` y sale
  con 1. No busca hacia arriba, como sí hace Composer.
- `load.php` devuelve ahora un objeto. Quien lo cargue con `require_once` dos
  veces recibe `true` la segunda.
- Que la suite `wordpress` no mida `src/Build/`, `src/Manifest/` ni
  `src/Cli/` obliga a que la suite `unit` los cubra enteros, como ya pedían
  R-13.1.5 para las líneas y el job `verify` para las ramas y los caminos, y
  deja sin medir dentro de WordPress lo que de ellos corra allí.

## Fuentes

- `wp-cli/eval-command`, `src/EvalFile_Command.php`, en el phar de WP-CLI
  3.0.1 de wp-env: `$args` global, `Path::replace_path_consts()` y el
  `eval()` del fichero sin la primera línea `#!`.
- Aplicativo de prueba en el contenedor `tests-cli` que instala el kit con un
  repositorio `path`: `wp eval-file vendor/bin/snippet-app help` sale con 0,
  `sync-snippets` sin manifiesto con 1 y, fuera de WordPress, con 2.
- Informes de caminos de `unit` y de `wordpress` comparados función a
  función: `validated()` y `Packer::development()` tienen una operación más
  en el segundo, y `stage()` y `lint()` solo aparecen sin la clase.
- Composer, «Vendor binaries»: `$_composer_autoload_path` lo define el proxy
  de `vendor/bin/` desde Composer 2.2, y para el propio paquete hace falta otra
  ruta.
- Salida de `php -l` con un `break;` fuera de un bucle y con un error de
  sintaxis, en PHP 8.3 (imagen del kit) y 8.6.
- PR #18: la decisión sobre la pregunta abierta 6.
