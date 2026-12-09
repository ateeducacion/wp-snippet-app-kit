---
id: ADR-0008
title: "La suite wordpress corre en wp-env y su cobertura se une a la del anfitrión"
status: Propuesta
date: 2026-12-09
related:
  issues: [15]
  prs: [14]
  adrs: [ADR-0005, ADR-0007]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0008: La suite wordpress corre en wp-env y su cobertura se une a la del anfitrión

## Estado

Propuesta

## Contexto

El adaptador de R-6.11, `src/Dev/CodeSnippets.php`, es la única clase de `src/`
que llama a WordPress y a Code Snippets. Lo que pide de él el contrato:

- La suite `wordpress` lo prueba contra el plugin real, en la 3.9.6 y en la
  4.2.0 (R-6.7, R-4.4.1).
- Su cobertura entra en la de `src/`, que es la unión de todas las suites,
  hecha con `phpcov merge` y con el mismo PHPUnit del kit (R-13.1.3).
- Infection no lo muta. Sus mutantes con nombre van en `scripts/mutation.php`
  y corren contra la suite `wordpress` (R-13.2.1).

Los aplicativos ya miden así: `make coverage` arranca wp-env con
`--xdebug=coverage` y lanza el PHPUnit de su `vendor/` en el contenedor
`tests-cli` (`Makefile` de `wp-eventos`, commit `eb9df50`, líneas 165 a 175).
Lo que no hacen es unir ese informe con otro. Al montarlo en el kit salieron
cuatro problemas, cada uno con su experimento:

1. **Las rutas.** wp-env monta el kit en
   `/var/www/html/wp-content/snippet-app-kit`, y `phpcov merge` une los ficheros
   por su ruta absoluta, que es la clave de cada uno en el informe `.cov`, un
   objeto serializado. Sin cambiar esas rutas, la unión tiene cada fichero dos
   veces, una cubierta por cada lado.
2. **Los métodos.** php-code-coverage 12.5.8 da un método por probado según sus
   ramas si el informe las tiene, y si no, según sus líneas
   (`src/Node/File.php`, línea 393). Al unir el informe de PCOV, que no tiene
   ramas, con uno de Xdebug con `--path-coverage`, los métodos de `Check`,
   `Report` o `Sync` pasan a contarse por las ramas que recorrió la suite
   `wordpress`, que no son todas, y la puerta de líneas y métodos falla aunque
   la suite `unit` los cubra enteros.
3. **Los números de rama.** Una rama de Xdebug se identifica por la posición de
   su primer opcode, y `merge()` une las ramas por ese número
   (`src/Data/ProcessedCodeCoverageData.php`, líneas 188 a 202). Cuando la suite
   `unit` cargaba el adaptador sin WordPress (en `LoadTest`), `verdict()` salía
   con las ramas 0, 8, 10 y 19, y en wp-env con 0, 8, 10 y 18. En la unión
   quedaba una rama que nadie podía recorrer.
4. **Node.** Con Node 26, `wp-env` 11.3.0 se corta a mitad de descomprimir el
   plugin y termina con 0. El entorno arranca sin Code Snippets, o con el de la
   versión anterior.

## Problema

¿Cómo corre la suite `wordpress`, y cómo entra su cobertura en las puertas de
R-13.1 sin aflojarlas?

## Factores de decisión

- **Las puertas no se aflojan** (ADR-0005): ni exclusiones ni umbrales más bajos
  para el adaptador.
- **El mismo entorno que los aplicativos**: wp-env, `tests-cli` y el PHPUnit del
  `vendor/` montado.
- **Una sola dependencia nueva, y con motivo** (R-2.2.2).
- **Que la matriz de Code Snippets diga qué versión probó.**

## Alternativas consideradas

### Opción 1: la suite de tests de WordPress (`WP_UnitTestCase`)

Es lo que usan los plugins. Trae su propio arranque, una base de datos de pruebas
y `install-wp-tests.sh`. Los aplicativos no la usan, porque sus tests corren
contra el WordPress de wp-env, y el kit tendría que mantener las dos formas.

### Opción 2: medir el adaptador solo con la suite `wordpress` y excluirlo del resto

Pedir el 100 % de `src/` en cada suite por separado, salvo el adaptador. Es
justo lo que prohíbe R-13.1.3: la cobertura es la unión. Y deja dos puertas
donde el contrato pide una.

### Opción 3: wp-env en matriz, dos informes por versión y unión por tipo

- El job `wordpress` arranca wp-env con la versión de Code Snippets de la matriz,
  escrita en `.wp-env.override.json`, y antes de seguir comprueba con
  `wp plugin get` que es la que pidió.
- Corre la suite dos veces con Xdebug: una con cobertura de líneas y otra con
  `--path-coverage`. Cada informe se une con los de su tipo: el de líneas con el
  de PCOV y el de caminos con el de Xdebug de la suite `unit`. Así no se cruzan
  el problema 2 ni el criterio con el que cada extensión cuenta las líneas.
- `scripts/coverage-rebase.php` reescribe en cada informe la ruta del contenedor
  por la del checkout, cadena a cadena y con su longitud nueva.
- El adaptador solo se compila bajo WordPress. `LoadTest` comprueba en un
  subproceso que `load.php` no declara nada dos veces tras el autoload, y
  `SnippetSyncTest` lo hace dentro de WordPress.
- Los mutantes con nombre del adaptador corren dentro del contenedor, con
  `scripts/mutation.php --wordpress`.
- `verify` espera a las dos patas, baja sus informes y aplica las puertas a la
  unión. La de ramas y caminos se aplica también a la suite `unit` sola, sobre
  todo `src/` menos el adaptador y `load.php`, que solo se cargan bajo
  WordPress. Así las decisiones de `src/Dev/` siguen teniendo que cubrirse con
  el doble del adaptador (R-6.11), y la suite `wordpress` no puede tapar una
  rama que les falte.

### Opción 4: turbocov en vez de PCOV

`shipmonk-rnd/turbocov` mide líneas más deprisa que PCOV. Se descarta por
ahora:

- Pide PHP 8.4 y PHPUnit 13.3, y el kit está en 8.3 y PHPUnit 12 (ADR-0006).
  Fuera de eso solo ofrece un modo que su propia documentación da por apaño.
- Solo mide líneas, así que Xdebug sigue haciendo falta para ramas y caminos.
- No convive con Xdebug cargado, que es como corre la suite `wordpress` en
  wp-env.
- Cuenta líneas con otro criterio que PCOV y Xdebug (el `default` de un
  `match`, por ejemplo), y la unión de R-13.1.3 mezclaría los dos.
- Lo que ahorraría sale de la medición de PCOV, unos 29 s de los 226 s de
  `verify`. El tiempo se va en Infection (101 s) y en los mutantes con nombre
  (32 s).

## Decisión

Se elige la **opción 3**, con estos detalles:

- La dependencia nueva es `phpunit/phpcov` 11.0.4, la que va con PHPUnit 12 y
  PHP 8.3 (`docs/dependencias.md`).
- El job `wordpress` fija Node 22 por el problema 4.
- `.wp-env.json` fija Code Snippets 3.9.6 y WordPress 6.9.5, las versiones de
  producción (pregunta abierta 1), hasta que producción se actualice: así lo
  decidió quien mantiene el kit en el PR #14. Cada pata comprueba las dos
  versiones antes de seguir, y `.wp-env.override.json`, que cambia la del
  plugin en la matriz, queda fuera de git.
- Los tipos de WordPress y de Code Snippets que lee PHPStan están en
  `tests/Support/WordPress.stub`, escrito a mano y solo con lo que usa el
  adaptador. No hay stubs publicados de Code Snippets, y los de WordPress
  (`php-stubs/wordpress-stubs`) serían una dependencia más para nueve funciones.
  El stub declara las dos clases del modelo sin relación entre sí, como son en
  la 4.2.0.
- `scripts/coverage-gate.php` solo cuenta los ficheros que están bajo la raíz
  del checkout. Al probar la unión apareció que un informe medido en otra raíz
  con el mismo número de caracteres pasaba la puerta.

## Consecuencias

### Positivas

- El adaptador cumple las mismas puertas que el resto de `src/`, contra las dos
  versiones del plugin.
- Un informe sin mover, o movido a otra raíz, hace fallar la puerta en vez de
  pasarla.
- Las versiones de Code Snippets y de WordPress de cada pata se comprueban, no
  se suponen, y una versión nueva de WordPress no pone la CI en rojo sin un
  cambio en el repositorio.

### Negativas

- `verify` ya no empieza hasta que terminan las dos patas de `wordpress`, y cada
  pata arranca wp-env y corre la suite dos veces.
- `coverage-rebase.php` depende del formato serializado de php-code-coverage.
  Si cambia, la unión falla (la puerta no encuentra los ficheros) y hay que
  rehacer el script.
- El stub de PHPStan puede quedarse atrás respecto a WordPress o a Code
  Snippets. Si lo hace, PHPStan no se entera, y es la suite `wordpress` la que
  falla.
- La rama exclusiva de cada versión (la clase del modelo, el bloqueo, el error
  que 3.9.6 deja escapar) solo se cubre con la unión de las dos patas. Una pata
  sola no pasa la puerta de caminos.
- Mientras WordPress esté fijado, la suite no se entera de lo que cambie una
  versión nueva. Hay que subirlo a mano cuando suba producción.

### Neutras

- Para quien desarrolla, `make`, la CLI y los aplicativos no cambian: esto solo
  toca la CI del kit.
- La puerta de ramas y caminos no cuenta las de las closures, con o sin la suite
  `wordpress`, porque php-code-coverage junta todas las de un fichero bajo un
  mismo nombre. Se estudia aparte, en la issue #15.

## Fuentes

- `Makefile` de `wp-eventos`, commit
  `eb9df5004be58b30066ab83cd79a6bf710fae31a`, líneas 165 a 175.
- php-code-coverage 12.5.8: `src/Node/File.php`, línea 393, y
  `src/Data/ProcessedCodeCoverageData.php`, líneas 157 a 202.
- Experimento reproducible: `vendor/bin/phpunit --testsuite=unit
  --path-coverage` en la imagen de PHP 8.3 y la suite `wordpress` en wp-env, con
  las ramas de `CodeSnippets::verdict()` de cada informe.
- `shipmonk-rnd/turbocov`, `README.md` (requisitos y modos).
- `@wordpress/env` 11.3.0 con Node 26.0 y 22: el arranque con
  `code-snippets.4.2.0.zip` en cada uno.
