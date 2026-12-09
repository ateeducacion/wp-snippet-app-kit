# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y versionado [SemVer](https://semver.org/lang/es/).

Cada entrada está escrita para quien mantiene un aplicativo y decide si
actualizar. Qué cuenta como versión mayor está en `REQUIREMENTS.md` (R-15.3).
Los tipos de cambio son los seis de Keep a Changelog en castellano (Añadido,
Cambiado, Obsoleto, Eliminado, Corregido y Seguridad), y una versión puede
llevar además Limitaciones conocidas: lo que el kit todavía no resuelve y
conviene saber antes de actualizar.

## [Unreleased]

### Añadido

- Requisitos, inventario de los empaquetadores de los aplicativos y ADR-0001
  a ADR-0006.
- El esquema del manifiesto, `schema/snippet-app.schema.json` (JSON Schema
  2020-12). Un aplicativo puede apuntar a él con `"$schema"` en su
  `snippet-app.json` para que el editor lo valide mientras escribe. Ningún
  subcomando lo usa todavía: la CLI llega en el hito 7.
- El empaquetador, `SnippetAppKit\Build\Packer`, todavía sin CLI que lo
  llame. Junta las unidades de `src/<Ns>/` en el orden de `load-order.php`,
  quita los comentarios sin unir dos tokens, envuelve cada clase y cada función
  en su `class_exists()` o `function_exists()`, pone `ABSPATH` y la guarda de
  doble evaluación tras el primer `namespace` y añade los assets y el arranque.
  También genera bundles `html` como la ayuda de formación. Cada bundle pasa
  los validadores de Code Snippets 3.9.6 y 4.2.0, con nada declarado y al
  volver a guardarlo, y se puede evaluar dos veces.
- El empaquetador rechaza, con fichero y línea, lo que hoy rompe un bundle sin
  avisar (R-4.1.3): BOM o texto antes de `<?php`, `?>` final seguido de algo o
  que hace de `;`, `declare()`, `__halt_compiler()`, unidades sin `namespace`
  o con llaves, interpolación con llaves, métodos en interfaces, traits y
  enums, `use function` (también dentro de un `use` agrupado),
  `class_exists()` o `function_exists()` sin un nombre entre comillas fuera de
  un cuerpo de clase, que hace que Code Snippets tome la guarda siguiente por
  ese nombre (se arregla
  escribiendo `\class_exists()`), un `return` fuera de una función, que en
  el bundle acabaría el snippet entero y no solo su unidad, HTML entre `?>` y
  `<?php` fuera de una función, clases
  anónimas con un nombre sin cualificar o una llave (la de un cierre) entre
  `class` y `{`, código antes del
  `namespace`, un `namespace` cerrado con `?>`, finales de línea CRLF o CR
  (también en la página `html` y en los assets) y el namespace `<Ns>\Kit`.
  También avisa de dos clases o dos funciones con el mismo nombre corto en
  unidades distintas, que Code Snippets 3.9.6 confunde, de dos del mismo
  namespace cuyo nombre solo cambia en mayúsculas, que la guarda dejaría en
  una, de una clase que extiende otra declarada más abajo en el bundle, que con
  la guarda pararía el sitio con «Class not found» (no de una declarada dentro
  de una función, que no existe hasta que esta se ejecuta), de una entrada de
  `load-order.php` con `./` o `//`, de un CHANGELOG que no existe, de dos
  bundles con la misma salida, aunque la escriban distinto, y de un segundo
  bundle `src`, que compartiría la guarda `<PREFIJO>_BUNDLE_LOADED` con el
  primero y no cargaría nunca. También avisa,
  en su línea, de lo que nombre el código de desarrollo del kit en una
  unidad (aunque sea con un `use` agrupado, un alias o un nombre relativo), en
  la página `html`, en un
  asset o en su nombre, o en el manifiesto, también si lo escribe ya como
  `<Ns>\Kit\Build…`, donde lo dejaría la reescritura. Cada aviso sale una vez, aunque
  dos bundles lean las mismas unidades. Un aplicativo que tenga alguno lo verá
  al adoptar el kit.
- El empaquetador lleva cada nombre del kit, `SnippetAppKit\…`, a
  `<Ns>\Kit\…`, para que dos aplicativos del mismo sitio compilados con
  versiones distintas del kit no compartan sus clases (§5, ADR-0003). Cambia
  los nombres del código, los de `namespace` y `use` (también el prefijo de un
  `use` agrupado), `boot` y `assets.setter`, y las cadenas cuyo contenido
  entero es un nombre del kit, con `::método` o sin él (en comillas dobles,
  `"SnippetAppKit\Foo"` también lo es, porque `\F` no es un escape). No toca
  comentarios, heredoc ni nowdoc, nombres relativos
  (`namespace\SnippetAppKit\…`) ni parecidos (`SnippetAppKitX`), alias,
  propiedades, métodos ni la clave de array `'SnippetAppKit'` (una clave que
  sea un nombre completo del kit sí cambia, como cualquier otra cadena). Si
  después queda algún nombre del kit, el empaquetador se para sin escribir.
  Como la reescritura mira el texto y no a qué apunta cada nombre, rechaza con
  fichero y línea las dos formas en que cambiaría su significado:
  `use SnippetAppKit;` sin `as`, que en el bundle importaría `Kit`, y
  `SnippetAppKit\Foo` sin `\` delante fuera de un `use`, que PHP resuelve
  contra el namespace de la unidad. Una unidad del aplicativo tampoco puede
  declarar `namespace SnippetAppKit\…`, que acabaría en `<Ns>\Kit`, reservado
  para el kit. También rechaza un asset o una página
  `html` que solo contenga un nombre del kit, porque el bundle lo llevaría
  como una cadena sin reescribir. Como el kit
  todavía no tiene código de ejecución, los bundles de los aplicativos no
  cambian.
- El tiempo de empaquetar crece en proporción al tamaño de cada unidad: una
  de 16 000 líneas con 8000 declaraciones se lee y se comprueba en menos de
  medio segundo.
- En `html`, `src` vale con comillas dobles, simples o sin ellas, y `./img/`,
  `img/`, `x/../img` e `img` son la misma carpeta. Una ruta absoluta, una URL o
  una ruta que sale de la carpeta de imágenes se rechaza, y también una imagen
  nombrada fuera de un `src` (en un `srcset`, un enlace o un estilo), que en
  producción sería una ruta rota. El espacio o el salto de línea que hay
  delante de cada `src` se conserva. Las imágenes pueden estar junto a la
  página, también en la raíz del proyecto: solo cuentan como imágenes sin usar
  los `.webp`, `.png` y `.jpg`, con la extensión en mayúsculas o minúsculas. Una subcarpeta de las
  imágenes, o de `assets/css` o `assets/js`, ya no cuenta como un fichero.
- `load-order.php` nunca es una unidad, aunque `ignore` no lo nombre, y
  tampoco lo son los ficheros ni las carpetas ocultos de `source`. Un `.PHP`
  sí es una unidad, y las entradas de `ignore` se comparan normalizadas.
- Los ficheros de una carpeta se recorren ordenados por bytes, así que los
  avisos de las imágenes salen en el mismo orden en cualquier sistema.
- La sincronización con Code Snippets, en `src/Dev/` y todavía sin el
  adaptador que habla con WordPress ni la CLI que la llama. Lee la cabecera y
  calcula el estado gestionado y su huella como `wp-eventos`, así que la
  primera sincronización tras migrar no guarda nada que no haya cambiado. Un
  snippet existente se reconoce por su nombre exacto y solo se guarda si su
  huella cambió; uno bloqueado cuyo código cambió da error sin tocarse. Un
  nombre que comparten dos ficheros, o dos snippets de la tabla, también es un
  error, porque no dice cuál es cuál (hoy gana el último sin avisar), y lo
  mismo un fichero que no está en UTF-8, que WordPress no guardaría (ADR-0007).
  Cada fichero va por separado, y un error en uno no deshace los demás. Se carga
  con un solo `require` de `src/Dev/load.php`, sin el autoload de Composer.
- El adaptador de la sincronización a WordPress, `SnippetAppKit\Dev\CodeSnippets`,
  todavía sin la CLI que lo llama. Funciona con Code Snippets 3.9.6 y 4.2.0:
  guarda sobre un clon del snippet para conservar lo que el repositorio no
  gestiona (activo, bloqueo, condición, revisión y `cloud_id`), relee la fila
  tras guardar y, si el validador del plugin rechaza activar un snippet que PHP
  acepta, lo activa en la tabla, lo avisa y lanza la misma acción que el plugin
  al activar, para que los ficheros planos de Code Snippets, si están puestos,
  también lo ejecuten. Con la 3.9.6, un snippet cuyo código lanza un error al
  ejecutarse da error en su línea y la sincronización sigue con los demás, en
  vez de pararse; la comprobación lo muestra como lo muestra la 4.2.0. Se
  prueba contra el plugin real en wp-env, en las dos versiones y con WordPress
  6.9.5, el de producción (ADR-0008).
- Si Code Snippets tiene dos snippets con el nombre de un fichero, el error
  recuerda que también cuentan los de la papelera.
- La CLI, `vendor/bin/snippet-app`, con `bundle`, `bundle --check`, `check`,
  `sync-snippets`, `check-snippets` y `help` (ADR-0009). `bundle` escribe
  todos los bundles o ninguno: cada uno pasa antes `php -l` con el PHP que
  ejecuta la CLI, y un error sale con su línea del bundle. `bundle --check` y
  `check` no escriben nada y nombran cada bundle versionado que no es el que
  generan las fuentes, en la primera línea en que se separan; `check` dice
  además qué clave de `.wp-env.json` no coincide con el manifiesto. Antes de
  nada, cada subcomando valida `snippet-app.json` y, si no es válido, solo
  informa de eso. Sale con 0 sin errores, 1 con problemas del proyecto, 2 con
  un uso incorrecto y 3 con un error interno del kit.
- `sync-snippets` y `check-snippets` corren dentro de WordPress, con `wp
  eval-file vendor/bin/snippet-app <subcomando>`, y cada uno en su petición: la
  comprobación mira lo que los snippets dejaron al cargar WordPress, y en la
  petición que los sincronizó todavía corre el código de antes. Son los
  `sync-snippets` y `snippet-check` de hoy. `skills:sync`, `skills:check` e
  `init` llegarán con las skills y las plantillas.
- En cada PR del kit, el CI genera con ese kit los bundles del `main` de cada
  aplicativo (job `consumers`, ADR-0010). Mientras un aplicativo no tenga su
  `snippet-app.json`, el resultado solo se informa en el resumen. Cuando lo
  tenga, un cambio del kit que impida generar sus bundles no se podrá mezclar.
- `make/common.mk`, el `Makefile` que cada aplicativo incluye con los
  objetivos de hoy: `help`, `install`, `bundle`, `up`, `down`, `provision`,
  `sync-snippets`, `test`, `coverage`, `lint`, `fix`, `phpmd`, `check`,
  `playground`, `skills-sync` y `check-skills`. El montaje y los puertos de
  wp-env salen de `snippet-app.json`, y la URL de un subsitio se pasa con
  `APP_URL=` en lugar de `EVT_URL=` y los demás. Diferencias con los de hoy:
  - `sync-snippets` comprueba los snippets en una petición aparte, así que
    `make provision` se para si alguno no sobrevive al guardado.
  - `provision` ejecuta los scripts de `provision[]` del manifiesto.
  - `check` también comprueba que los bundles están al día
    (`check-bundles`).
  - Las comprobaciones propias del aplicativo van en `SNIPPET_APP_CHECK`, y las
    líneas propias de `make up` en una regla `up-info::`.
  - Un objetivo nombrado en `SNIPPET_APP_OVERRIDES` lo define el aplicativo,
    sin avisos de `make`.

  `templates/consumer/Makefile` es el de un aplicativo nuevo, y desde un clon
  sin `vendor/` instala las dependencias antes de seguir (ADR-0011).
- Presets en `config/`:
  - `phpcs.xml`: WPCS 3 y PHPCompatibilityWP con PHP 8.3 como suelo.
  - `phpmd.xml`: los umbrales de los aplicativos.
  - `phpunit.xml.dist`: la plantilla, con un bootstrap que carga el código y los
    snippets sueltos, sin los bundles del manifiesto.

  Un aplicativo referencia los dos primeros desde los suyos. Las rutas de
  `<file>` y las exclusiones de PHPMD se quedan en el aplicativo, porque se
  resuelven desde el fichero que las nombra.
- `.github/workflows/app-ci.yml`, el CI que llama cada aplicativo, con los
  jobs `lint` y `test` y las entradas `php-version`, `runner` y `path`. Corre
  los objetivos de `make`, así que un objetivo que el aplicativo redefine
  también se redefine en CI. No necesita secretos. Las comprobaciones propias
  y la subida a Codecov se quedan en el `ci.yml` del aplicativo, que recibe
  `coverage.xml` como artefacto. Si el kit instalado es más viejo que el
  workflow, falla y dice qué actualizar (ADR-0012).
- `skills/`, diez de las once skills de terceros que hoy tienen idénticas los
  cuatro aplicativos públicos, tal cual, con su origen y su licencia en
  `skills/README.md`. Un workflow semanal las actualiza desde su origen y abre
  un PR (ADR-0013).
- `snippet-app skills:sync`, que copia las skills del kit en `.agents/skills/`
  y `.claude/skills/` sin tocar las del aplicativo, y `snippet-app
  skills:check`, que falla si una copia no es la del kit o si las dos carpetas
  no coinciden en una skill del aplicativo (R-11.3).
- `snippet-app init --name= --slug= --prefix= --namespace=`, que empieza un
  aplicativo desde `templates/consumer/`. Escribe `snippet-app.json`, el
  `Makefile`, `dependabot.yml`, `zizmor.yml` y los workflows `ci.yml` y
  `dependabot-auto-merge.yml`, todos o ninguno, y no sobrescribe nada: si
  alguno existe, sale con 1 y los nombra. `ci.yml` llama a `app-ci.yml` por la
  etiqueta de esta versión del kit, no por SHA, y `zizmor.yml` lo admite solo
  para ese workflow (ADR-0014).
- `templates/consumer/composer.json`, el fragmento que un aplicativo copia en
  su `composer.json` para instalar el kit desde su repositorio de GitHub
  (`^1.0`) con las herramientas que corre `app-ci.yml`.
- La plantilla de Dependabot revisa a diario Composer y las acciones, y la de
  mezcla automática deja en cola, con `gh pr merge --auto --squash`, un PR que
  solo sube el kit en una versión de parche. Lo de terceros espera siete días
  y se revisa a mano.

- El zip de cada versión, el que instala Composer, ya no lleva `tests/`,
  `docs/`, `.github/`, `AGENTS.md` ni `CLAUDE.md`: solo lo que usa un
  aplicativo (R-15.5).
- Cada versión tiene su GitHub Release, con su sección de este CHANGELOG como
  notas. Solo se crea si la puerta completa pasa sobre la etiqueta, y una
  versión de parche no puede cambiar ningún bundle golden (R-15.3, ADR-0015).

### Limitaciones conocidas

- Una función que el bundle envuelve en `function_exists()` no existe hasta
  que se ejecuta su `if`. Si al cargarse una unidad llama a una función
  declarada más abajo en el bundle, sin el kit PHP la encuentra y con el kit
  da «Call to undefined function». Una llamada desde dentro de otra función o
  de un hook no tiene el problema. El empaquetador no lo detecta, así que
  `load-order.php` tiene que poner la declaración antes de esa llamada. Con
  las clases sí avisa, pero solo del `extends`: una clase que se instancia al
  cargarse una unidad anterior tiene el mismo problema que una función. Una
  clase que implementa una interfaz o usa un trait declarados más abajo
  también falla («Interface not found», «Trait not found») si esa interfaz o
  ese trait dependen a su vez de otro, porque PHP ya no los adelanta, y el
  empaquetador tampoco lo detecta.
- La comprobación de nombres cortos solo mira el propio bundle. Code Snippets
  3.9.6 también rechaza una clase o función que se llame como una que ya
  existe en el sitio (por ejemplo `Exception` o `link`), y eso depende del
  sitio, no del código: el empaquetador no puede saberlo sin perder el
  determinismo de R-2.4.

### Corregido

- `make phpmd` no terminaba en un aplicativo que instala el kit como
  repositorio Composer `path`. PHPMD seguía el enlace del kit desde `vendor/`
  hasta el propio aplicativo. Ahora recibe las carpetas de primer nivel sin
  `vendor/`, `node_modules/`, `wp/` ni `.local/`.

- `scripts/coverage-gate.php` daba por bueno un informe medido en otro
  directorio si su ruta tenía el mismo número de caracteres que la del
  checkout. Ahora solo cuenta los ficheros que están bajo la raíz.

### Cambiado

- El kit exige PHP 8.3 o posterior, y los bundles se comprueban con 8.3
  (ADR-0006). Al adoptarlo, un aplicativo tiene que subir
  `config.platform.php` de su `composer.json` a `8.3.0`, o Composer no lo
  instala, y alinear en 8.3 `require.php`, `testVersion`, el `php` del
  manifiesto y sus blueprints.
- `snippet-app check` también corre `skills:check` (R-7.2): un aplicativo que
  adopte esta versión del kit tiene que correr antes `skills:sync`.
