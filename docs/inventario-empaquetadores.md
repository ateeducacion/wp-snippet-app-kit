---
id: INVENTARIO-EMPAQUETADORES
title: "Inventario de diferencias entre los empaquetadores de los aplicativos"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: [ADR-0001, ADR-0004]
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# Inventario de diferencias entre los empaquetadores

> **Instantánea histórica del 2026-12-08.** Recoge lo que hacían los
> empaquetadores de los aplicativos ese día, tal como se leyó su `main`. No se
> actualiza: los aplicativos han seguido cambiando y algunos ya usan el kit.
> Para lo que hay hoy, mire cada repositorio; para las decisiones que se
> tomaron a partir de esto, las [ADR](adr/registro.md).

Este documento recoge **hechos**: qué hace hoy cada empaquetador, en qué se
diferencian y qué casos no cubre ninguno. Lo que el kit decide sobre cada
diferencia está en [ADR-0004](adr/ADR-0004-un-solo-empaquetador-con-la-union-de-los-arreglos.md).

## Material de partida

Se clonó la rama `main` de cada aplicativo el 2026-12-08 y se leyó sin
modificar nada:

| Aplicativo | Commit | Unidades en `load-order.php` | Bundle principal |
|---|---|---|---|
| `ateeducacion/wp-eventos` | `8912227992b9` | 71 | `snippets/evt-eventos-app.bundle.php` |
| `ateeducacion/wp-formacion` | `5f7529a36fd3` | 31 | `snippets/fmc-formacion-app.bundle.php` |
| `ateeducacion/wp-psicologia-educativa` | `bf0c12aa8f2f` | 14 | `snippets/pse-psicologia-app.bundle.php` |
| `ateeducacion/wp-procedimientos` | `7ed046b0e244` | 92 | `snippets/prc-procedimientos-app.bundle.php` |
| Un quinto aplicativo, privado | `main` del 2026-11-30 | 64 | — |

El quinto repositorio es **privado** y este es público. De él solo se recogen
aquí comportamientos y cifras: ni su nombre, ni su prefijo, ni rutas, ni
código. Es la misma regla de publicación que siguen los aplicativos públicos
(ADR-0030 de `wp-eventos`, comprobada con `make check-public`). En las tablas
aparece como **privado**.

### Los bundles versionados se reproducen

Antes de comparar nada se comprobó que cada bundle versionado es exactamente lo
que su propio empaquetador genera hoy. Ejecutando `php build/pack-snippet.php`
en una copia de cada repositorio, con PHP 8.6.0, `git status` no muestra ningún
cambio en `snippets/` en ninguno de los cinco. Lo mismo con
`build/pack-help.php` de formación. Es decir, los bundles de `main` son un
punto de partida fiable para las comparaciones golden.

### Tamaño de los empaquetadores

| Aplicativo | `build/pack-snippet.php` | Otros ficheros de `build/` que intervienen |
|---|---|---|
| eventos | 219 líneas | — |
| formación | 355 líneas | `pack-help.php` (120 líneas, bundle de ayuda) |
| psicología | 355 líneas | — |
| procedimientos | 232 líneas | — |
| privado | 162 líneas | una biblioteca aparte para quitar comentarios (75 líneas) y un segundo empaquetador para una librería de terceros |

Formación y psicología son el mismo fichero salvo el prefijo, el nombre del
bundle y la cabecera del snippet (`diff` tras normalizar el prefijo: cuatro
líneas).

## Lo que hacen los cinco (base común)

| ID | Comportamiento | Dónde (en `wp-eventos`) |
|---|---|---|
| C-01 | La versión sale del primer encabezado `## [X.Y.Z]` de `CHANGELOG.md`; sin él, error. | `build/pack-snippet.php:17-22` |
| C-02 | Todo `.php` de `src/<Ns>/` tiene que estar en `load-order.php`, salvo `bootstrap.php` y `load-order.php`; si falta uno, error. | `:26-38` |
| C-03 | Cabecera fija (`Snippet Name`, `Description`, `Scope`, `Priority`, `@package`, `@version`) seguida de `// phpcs:disable`; pie con `\<Ns>\App::boot()` dentro de un `class_exists()` y `// phpcs:enable`. | `:40-56`, `:191-199` |
| C-04 | Quita el `<?php` inicial de cada unidad con la expresión regular `/^\s*<\?php\s*/`. | `:71` |
| C-05 | Tras el primer `namespace X;` de la primera unidad inserta `defined( 'ABSPATH' ) \|\| exit;` y la guarda `<PREFIJO>_BUNDLE_LOADED`. Busca el `namespace` con `/^namespace [^;]+;/m`; si no lo encuentra, error. | `:77-89` |
| C-06 | Antes de cada unidad escribe un marcador `// ---- src/<Ns>/<ruta> ----` y la unidad recortada con `trim()`. | `:90-91` |
| C-07 | Lee `assets/css/*.css` y `assets/js/*.js`, los ordena y los pasa a `\<Ns>\PublicFront\Assets::set_inline()` con `var_export()`. | `:164-189` |
| C-08 | Quita los comentarios con `token_get_all()` y deja en su lugar los saltos de línea que tenían. Lo aplica a todo el cuerpo (unidades y assets), nunca a la cabecera. | `:128-162`, `:201` |
| C-09 | Escribe el fichero y **después** pasa `php -l` con el PHP del anfitrión; si falla, sale con 1. | `:203-217` |
| C-10 | Los errores van a `STDERR` y salen con código 1. Los mensajes están en inglés, salvo el de interpolación de formación. | todo el fichero |

## Diferencias entre empaquetadores

| ID | Qué | eventos | formación | psicología | procedimientos | privado |
|---|---|---|---|---|---|---|
| D-01 | Guarda `class_exists( 'Ns\Clase', false )` por clase | no | sí, con el tokenizador, solo a profundidad 0 | sí (igual) | sí, con `preg_match( '/^final class (\w+)/m' )`; exige una clase `final` con namespace por unidad y envuelve hasta el final del fichero | no |
| D-02 | Rechazar las interpolaciones `{$x}` y `${x}` | no | sí, con fichero y línea | sí | no | no |
| D-03 | Espacios que deja un comentario al quitarlo | `preg_replace( '/^[ \t]+$/m' )` sobre todo el cuerpo | igual | igual | igual, más un `rtrim()` antes de cada comentario salvo justo tras `<?php ` | solo `rtrim()` cuando el token anterior era `T_WHITESPACE`; sin expresión regular global |
| D-04 | Líneas de comentario dentro de la guarda insertada | 4 + 3 | 4 + 4 | 4 + 4 | 4 + 3 | 4 + 3 |
| D-05 | Sin `assets/css` o `assets/js` | `glob()` sin comprobar | `is_dir()` antes y no escribe `set_inline()` si no hay assets | igual que formación | como eventos | como eventos |
| D-06 | Bundle de ayuda HTML con capturas en `data:` | — | `build/pack-help.php` | — | — | — |
| D-07 | Bundle de una librería PHP de terceros | — | — | — | — | sí, con su propia versión y un hash del contenido |
| D-08 | Dónde vive la función que quita comentarios | en el empaquetador | ídem | ídem | ídem | en una biblioteca aparte, probada por separado |

Referencias de línea de cada diferencia:

- **D-01**: `wp-formacion/build/pack-snippet.php:102-224`;
  `wp-procedimientos/build/pack-snippet.php:157-164`. La ADR-0046 de
  procedimientos explica por qué: desde Code Snippets 4 el validador estático
  ve la clase ya declarada al volver a guardar un snippet activo.
- **D-02**: `wp-formacion/build/pack-snippet.php:90-100`. Hoy hay
  interpolaciones con llaves en eventos (6, en 2 ficheros), procedimientos
  (7, en 3 ficheros) y el privado (4, en 1 fichero), contadas como tokens
  `T_CURLY_OPEN` y `T_DOLLAR_OPEN_CURLY_BRACES` sobre las unidades de
  `load-order.php`. Con el arreglo de formación, esos tres aplicativos **no
  podrían generar su bundle** sin cambiar antes su código.
- **D-03**: `wp-eventos/build/pack-snippet.php:159`;
  `wp-procedimientos/build/pack-snippet.php:104-108` y `:120`.
- **D-04**: el texto de esos comentarios desaparece al quitar comentarios (C-08),
  pero sus saltos de línea no. Formación y psicología llevan una línea más.
- **D-05**: `wp-formacion/build/pack-snippet.php:298` y `:320-325`.
- **D-06**: `wp-formacion/build/pack-help.php`. Rechaza cualquier llave en el
  HTML, incrusta las capturas `webp`, `png` y `jpg` de `img/` como URI `data:`,
  falla si una captura falta o sobra, y envuelve el HTML en
  `fmc_help_html()` dentro de un `function_exists()`. Ámbito `front-end`,
  prioridad 10.

## Huecos que no cubre ninguno

Cada caso se ha reproducido con un fragmento mínimo pasado por las funciones de
quitar comentarios y de guardas tal como están en los empaquetadores, y
comprobado con `php -l`. Los fragmentos son los de la columna «Entrada».

| ID | Entrada | Qué pasa hoy | Apariciones en los cinco |
|---|---|---|---|
| G-01 | `$x = new/**/Foo();` y `$x = new /* c */Foo();` | Con la primera, los cinco dan `$x = newFoo();`. Con la segunda, lo mismo procedimientos y el privado, que quitan el espacio anterior al comentario. `php -l` lo acepta y el código pasa a llamar a la función `newFoo()`. | 0 |
| G-02 | `<p><?php  /* c */?></p>` (dos espacios) | Procedimientos y el privado dan `<?php?>`. Con `short_open_tag` desactivado se imprime tal cual en la página; activado, error fatal por la constante `php`. Eventos, formación y psicología conservan los espacios. | 0 |
| G-03 | Una unidad que acaba en `?>` | La unidad siguiente queda en modo HTML: el marcador y el código salen impresos como texto. `php -l` lo acepta. | 0 |
| G-04 | BOM antes de `<?php` | La expresión de C-04 no lo quita (`\s` no casa con el BOM) y el `<?php` queda en medio del bundle. Lo detecta `php -l`, con un mensaje que no dice qué fichero lo trae. | 0 |
| G-05 | `#[\Attribute]` antes de `final class X` | La guarda de formación queda entre el atributo y la clase: `php -l` falla. | 0 |
| G-06 | Una clase declarada dentro de un `if` | Formación solo protege las clases a profundidad 0 y procedimientos solo las que empiezan línea con `final class`. | 2 (privado) |
| G-07 | Una función con nombre fuera de una clase | Ninguno la envuelve en `function_exists()`. Code Snippets 4 la daría por redeclarada al volver a guardar. | 0 |
| G-08 | `interface`, `trait` o `enum` con métodos | El validador no se salta sus cuerpos: ve cada método como una función suelta y, si dos comparten nombre, rechaza el snippet. | 0 |
| G-09 | `use function strlen;` o `new class extends Foo {` | El validador toma `strlen` o `Foo` por una declaración nueva. | 0 |
| G-10 | `const NAMESPACE = 'x';` y `self::NAMESPACE` | Sin `TOKEN_PARSE`, `token_get_all()` devuelve `T_NAMESPACE` para las dos. Formación solo mira `namespace` a profundidad 0 y hoy no le afecta, pero cualquier lógica nueva con el tokenizador tiene que usar `TOKEN_PARSE`. | en un aplicativo |
| G-11 | Una unidad sin `namespace` | Al concatenar hereda el namespace de la unidad anterior. Solo procedimientos lo rechaza, como efecto de su expresión regular. | 0 |
| G-12 | `declare(strict_types=1);` en una unidad | `AGENTS.md` lo prohíbe, pero ningún empaquetador lo detecta; lo para `php -l` con un mensaje que no nombra la unidad. | 0 |
| G-13 | `php -l` falla | El fichero inválido ya está escrito en `snippets/`. | — |
| G-14 | Sintaxis de PHP 8.2 o posterior | `php -l` usa el PHP del anfitrión (8.3 en CI), no el mínimo de los aplicativos (8.1). | — |

## El validador de Code Snippets

La causa de D-01, D-02 y G-05 a G-09 es el validador que Code Snippets pasa al
guardar un snippet. Se ha leído en las etiquetas `v3.9.6`
(`src/php/class-validator.php`) y `v4.2.0` (`src/php/Utils/Validator.php`) del
repositorio `codesnippetspro/code-snippets`:

- Tokeniza con `token_get_all()` sin `TOKEN_PARSE` y solo mira las
  declaraciones `T_CLASS` y `T_FUNCTION`.
- Se salta el cuerpo de cada clase contando los tokens `{` y `}` de un solo
  carácter. El `{` de `{$x}` es un `T_CURLY_OPEN`, pero su `}` sí cuenta, así
  que sale de la clase antes de tiempo y toma los métodos siguientes por
  funciones sueltas. Pasa igual en 3.9.6 y en 4.2.0.
- Un `class_exists()` o `function_exists()` con un literal pone ese nombre en
  una lista de excepciones.
- **Solo 4.x** cualifica los nombres con el `namespace` en curso. En 3.9.6 una
  clase `Evt\App` se compara como `app` con la lista de clases declaradas y no
  coincide; en 4.x se compara como `evt\app` y, si el snippet ya está activo,
  coincide. Por eso las guardas por clase solo son imprescindibles en 4.x.

Las versiones importan porque no coinciden entre entornos. En los dos sitios
de destino de los cinco aplicativos hay **Code Snippets 3.9.6** y WordPress
6.9.5. Se comprobó el 2026-12-08 en el `readme.txt` público del plugin
instalado y en el generador del feed de cada sitio, y coincide con lo que dice
la ADR-0001 de `wp-eventos` (2026-09-12). En cambio, los cinco `.wp-env.json`
instalan `code-snippets.latest-stable.zip`, que hoy es la 4.2.0 (publicada el
2026-12-07 según la API de plugins de WordPress.org). Se desarrolla contra una
versión y se despliega contra otra. La versión de PHP no es pública: quien
mantiene el kit confirma que es la 8.3 o posterior, la misma que fijan los
`.wp-env.json` de los cinco (ADR-0006).

La consecuencia es doble. En producción, con 3.9.6, volver a guardar un
bundle sin guardas por clase no da error hoy. En wp-env, con 4.2.0, sí lo da,
y lo dará también en producción el día que se actualice el plugin.

## Cuánto cambiaría cada bundle con la unión de arreglos

Para medirlo se escribió un prototipo desechable, fuera de este repositorio,
que primero reproduce byte a byte los cinco bundles con la receta de cada uno
(5 de 5 idénticos) y después aplica la receta unificada: guardas por clase con
el tokenizador a profundidad 0 (D-01), rechazo de interpolaciones (D-02),
quitar solo los espacios del `T_WHITESPACE` inmediatamente anterior a cada
comentario (D-03) con el espacio de G-01, guarda con 4 + 3 líneas de
comentario, como eventos, procedimientos y el privado (D-04), y `set_inline()`
solo si hay assets (D-05). Resultado frente al bundle versionado:

| Aplicativo | Líneas distintas | Bloques de `diff` | Interpolaciones que el kit rechazaría |
|---|---|---|---|
| eventos | 528 | 299 | 6 |
| formación | 53 | 24 | 0 |
| psicología | 3 | 2 | 0 |
| procedimientos | 92 | 92 | 7 |
| privado | 124 + 4 | 124 + 4 | 4 |

Por partes:

- **Eventos**: 142 líneas por las guardas de 71 clases; 386 por D-03 (espacios
  finales antes de un comentario de línea, y `; ?>` que pasa a `;?>` cuando
  entre medias había un `// phpcs:ignore`).
- **Formación** y **psicología**: espacios finales antes de comentarios (D-03)
  y una línea por D-04.
- **Procedimientos**: la receta D-03 unificada da exactamente su salida
  actual; las 92 líneas vienen de cambiar su guarda por expresión regular por la
  del tokenizador (una línea en blanco menos por unidad).
- **Privado**: 124 líneas medidas por las guardas de 62 clases a profundidad
  0. Las guardas de sus dos clases anidadas (G-06) añaden 4 líneas y 4 bloques
  más. Están calculadas, no medidas: cada guarda son dos líneas en dos bloques,
  como en las otras 62 clases.

Todas las salidas del prototipo pasan `php -l`. El espacio de G-01 no cambia
ninguna cifra: la medición se repitió con él y dio las mismas. Salvo G-06, los
arreglos de G-01 a G-12 no cambian ningún bundle actual, porque esos casos no
aparecen hoy en el código (columna «Apariciones»).

## Otras piezas copiadas

Para el resto del andamiaje basta con las cifras, que sostienen la
[ADR-0001](adr/ADR-0001-el-kit-sustituye-al-andamiaje-copiado.md):

- `scripts/lib/snippet-sync.php`: 482 líneas en eventos, formación y
  psicología, 483 en procedimientos. Tras normalizar el prefijo solo cambian
  las referencias a ADR de tres comentarios. El privado (501 líneas) tiene los mismos
  caminos con otros comentarios; asigna los cinco campos gestionados uno a uno
  en vez de con `set_fields()` (equivalente) y lanza una excepción ante un
  estado desconocido en vez de contarlo como error.
- `scripts/snippet-check.php`: igual en todos salvo la «primera pasada», que
  comprueba el tipo de contenido, la taxonomía y la función de roles de cada
  aplicativo.
- `Makefile`: 282 a 340 líneas. Frente a eventos, tras normalizar el prefijo,
  cambian 141 líneas en formación, 96 en psicología, 78 en procedimientos y
  252 en el privado.
- `.github/workflows/ci.yml`: 240 a 287 líneas, distintos en los cinco. Fijan
  las acciones por etiqueta (`actions/checkout@v7`), no por SHA.
- Skills de agentes: diez skills de terceros son idénticas byte a byte en los
  cinco repositorios, cada una en dos copias (`.agents/skills/` y
  `.claude/skills/`). `changelog` y `profiler` difieren entre aplicativos.
