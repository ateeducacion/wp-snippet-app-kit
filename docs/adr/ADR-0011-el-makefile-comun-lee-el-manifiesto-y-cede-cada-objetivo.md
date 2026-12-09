---
id: ADR-0011
title: "El Makefile común lee el manifiesto y cede cada objetivo al aplicativo"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [21]
  adrs: [ADR-0006, ADR-0009]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0011: El Makefile común lee el manifiesto y cede cada objetivo al aplicativo

## Estado

Propuesta

## Contexto

Los cuatro aplicativos públicos tienen el mismo `Makefile` con el prefijo
cambiado: `EVT_DEV`, `FMC_DEV`, etc. para el montaje, el puerto escrito a mano
en `start-if-not-running` y en `up`, y `scripts/sync-snippets.php` y
`scripts/snippet-check.php` propios. Lo que cambia de verdad entre ellos es
poco:

- **formación**: `bundle` también genera la ayuda, y antes de arrancar
  wp-env abre su almacén de documentos.
- **procedimientos**: `skills-sync` y `check-skills` copian y comparan el árbol
  entero, no carpeta a carpeta.
- **Cada uno**: los scripts que `provision` ejecuta tras los snippets, las
  líneas que `up` imprime y las comprobaciones propias de `check`
  (`check-public`, `check-provision`, `test-js`).

R-8.1 pide esos objetivos en `make/common.mk`, R-8.2 que cada uno se pueda
redefinir sin avisos, R-8.3 que un clon limpio instale y siga, y R-8.4 que el
montaje y los puertos salgan del manifiesto. R-9.1 a R-9.3 piden los presets de
PHPCS, PHPMD y PHPUnit.

## Problema

¿Cómo lee `make` el manifiesto, cómo cede un objetivo sin avisos y dónde pone
cada aplicativo lo suyo? ¿Qué parte de cada preset sobrevive a una referencia?

## Factores de decisión

- GNU Make 3.81, el de macOS, y las versiones 4.x de los runners.
- Nada que instalar: los aplicativos ya necesitan PHP y Composer.
- El comportamiento de hoy, salvo lo que R-8.1 cambia.

## Alternativas consideradas

### Leer el manifiesto

1. **`jq`.**
   - **Pros:** es corto.
   - **Contras:** no viene con macOS antes de Sequoia ni en la imagen oficial
     de PHP.
2. **`$(shell php -r …)` (elegida).**
   - **Pros:** PHP ya hace falta para Composer.
   - **Contras:** cada `make` arranca PHP una vez, y `make up` se llama a sí
     mismo cuatro veces más.

### Ceder un objetivo

1. **Que el aplicativo lo redefina tras el `include`.**
   - **Contras:** `make` avisa «overriding commands for target», y R-8.2 lo
     prohíbe.
2. **Un `ifeq ($(filter …,$(SNIPPET_APP_OVERRIDES)),)` alrededor de cada
   objetivo (elegida).**
   - **Pros:** funciona en 3.81 y un test comprueba que ningún objetivo queda
     fuera.
   - **Contras:** cada objetivo lleva dos líneas más.

## Decisión

- **El manifiesto lo lee PHP.** `wp_env.mount`, `wp_env.port`,
  `wp_env.tests_port`, `source` y `provision` salen de `snippet-app.json`, y el
  `Makefile` del aplicativo no los repite. `APP_URL=` se convierte en
  `--url=`, y sustituye a `EVT_URL=` y los demás.
- **Lo propio de cada aplicativo:**
  - Los objetivos que nombra en `SNIPPET_APP_OVERRIDES` los define él.
  - `up` termina con `up-info::`, una regla de dos puntos dobles que el
    aplicativo amplía con sus pantallas y sus usuarios de demostración.
  - `SNIPPET_APP_CHECK` son sus comprobaciones, que `check` lanza antes de los
    tests. Va antes del `include` porque `make` lee los prerrequisitos al leer
    la regla.
  - `provision` ejecuta los scripts de `provision[]` en orden, y solo el idioma
    puede fallar.
- **La CLI en WordPress** corre con `wp-env run cli --env-cwd=<montaje>`. WP-CLI
  encuentra WordPress desde ahí, y `vendor/bin/snippet-app` y
  `snippet-app.json` se resuelven en la raíz del aplicativo.
- **`check`** añade `check-bundles`, que lanza `snippet-app check` (manifiesto,
  bundles al día y `.wp-env.json`).
- **`check-skills`** nombra una vez cada skill distinta y no falla si no hay
  ninguna. Hoy la nombra dos veces, y con `.agents/skills/` vacío falla por el
  patrón sin expandir.
- **Los presets:**
  - **PHPCS:** lleva todo lo común, también `switch_users`. Las rutas de
    `<file>` se resuelven desde el fichero que las nombra, así que se quedan en
    el aplicativo. Sus capacidades se añaden con `extend="true"`.
  - **PHPMD:** lleva solo los umbrales, porque PHPMD lee `exclude-pattern` solo
    del fichero que recibe.
  - **PHPUnit:** el kit publica la plantilla y un bootstrap que lee el
    manifiesto y carga el código, los snippets sueltos y ningún bundle de
    `bundles[]`.

## Consecuencias

### Positivas

- El `Makefile` de un aplicativo nuevo es la plantilla: dos variables, el
  `include` y la regla que lo rehace.
- `make provision` ya comprueba que los snippets sobreviven al guardado, en
  una petición aparte (R-6.9).

### Negativas

- Cada `scripts/check-provision.mjs` espera los pasos de su `provision` de hoy
  y tendrá que cambiar en el PR que adopte el kit.
- Formación tendrá que redefinir `start-if-not-running` y procedimientos
  `skills-sync` y `check-skills`, o aceptar el comportamiento común.
- Las líneas propias de `up` salen después de las credenciales, no entre la
  administración y el entorno de tests.
- La `<config name="testVersion">` del preset gana a la del aplicativo, porque
  PHPCS lee el fichero incluido después. Para cambiarla hay que usar
  `--runtime-set`.
- El bootstrap usa `yoast/wp-test-utils` del aplicativo, que no es dependencia
  del kit, y su test lo sustituye por un doble.

## Fuentes

- Los `Makefile` de los cuatro aplicativos públicos en su `main` del
  2026-12-09.
- `tests/Make/CommonMkTest.php`, con Make 3.81 (macOS) y 4.4.1 (imagen de PHP
  8.3 del kit).
- `tests/Unit/Config/PresetsTest.php`. Con PHPCompatibility 9.3.5 y sin
  `testVersion`, PHPCS aborta en PHP 8.3. Con el preset no avisa de `??=`, y
  con `--runtime-set testVersion 7.3-` sí. PHPMD 3.0.0 aplica los umbrales de
  un fichero referenciado, pero no sus `exclude-pattern`.
- `wp-env run cli --env-cwd=wp-content/snippet-app-kit wp eval 'echo ABSPATH;'`
  devuelve `/var/www/html/`.
