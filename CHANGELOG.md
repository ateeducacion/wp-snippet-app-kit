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

## [1.1.2] - 2027-01-02

### Cambiado

- La skill `wp-code-snippets` pasa a la versión 0.3.2 de
  `@erseco/code-snippets-client`. Antes de publicar compara el snippet del
  sitio con la última versión desplegada, para no pisar lo que alguien haya
  editado allí, y después comprueba que sigue activo y sin errores. Después de
  actualizar el kit hay que ejecutar `skills:sync`.
- La guía de migración explica cuándo retirar el workflow de skills del
  aplicativo, cuándo dejarlo limitado a las que no trae el kit y cómo resolver
  el conflicto si la rama principal lo cambia mientras el PR de migración
  sigue abierto (R-12.3).

## [1.1.1] - 2026-12-25

### Cambiado

- La skill `wp-code-snippets` pasa a la versión 0.3.1 de
  `@erseco/code-snippets-client` y explica cómo copiar los datos del
  aplicativo antes de desplegar con la orden `backup`, que necesita el
  cliente 0.3.0 o posterior. Después de actualizar el kit hay que ejecutar
  `skills:sync` (#86, #94).

### Seguridad

- La skill `wp-code-snippets` ya no propone `npx wp-code-snippets`. Ese
  nombre no es el del paquete del cliente: si no estaba instalado, npx podía
  descargar y ejecutar lo que hubiera publicado con él. Ahora usa el cliente
  instalado en el proyecto y se detiene si falta (#94).

## [1.1.0] - 2026-12-18

### Añadido

- La plantilla de CI que escribe `init` incorpora un job `summary` que exige
  el éxito del workflow común. La guía de migración explica cómo incluir
  los controles propios, comprobar los artefactos, actualizar el kit y
  configurar la regla de la rama (#71, R-12.3).
- `make check-kit` comprueba la dependencia de Composer, el lock, la
  instalación, la llamada a `app-ci.yml`, el ZIP del blueprint, las skills
  y los bundles antes de aceptar una actualización (#75, R-8.6).
- Con `PLUGIN_CHECK_SLUG` antes del `include`, `make check-plugin` instala
  Plugin Check en wp-env, analiza los PHP de los snippets y retira el
  envoltorio temporal. Un error de ejecución, un informe desconocido o
  un hallazgo hacen fallar el objetivo (#76, R-8.5).
- Con `wp-env-checks: true`, `app-ci.yml` ejecuta `make check-wp-env`
  después de provisionar y antes de medir la cobertura. La opción viene
  desactivada (#74, R-10.6).
- La lista opcional `check.shortcodes` del manifiesto exige que WordPress
  haya registrado esos nombres al cargar los snippets (#77, R-3.5 y R-6.9).
- `snippet-app bundle --only=RUTA` genera solo la salida indicada. Se puede
  repetir y combinar con `--check`. Así se prepara el aplicativo aunque
  falten capturas de la ayuda (#72, R-4.5.5).

### Cambiado

- En PR de forks, ambos jobs del workflow común se ejecutan en GitHub.
  La limpieza se intenta solo cuando se ha intentado arrancar wp-env
  y avisa si falla (#74).
- El job `test` falla también si el fichero de cobertura está vacío (R-10.2).

### Corregido

- `make check-plugin` admite identificadores cortos como `aci`. El nombre del
  envoltorio temporal cumple el mínimo de cinco letras o cifras que exige
  Plugin Check 2.2.0 (#76, R-8.5).
- El empaquetador detecta si una salida usaría como directorio un fichero
  declarado, ocuparía un directorio necesario para otra entrada o
  sobrescribiría un script de provisión, incluso con `--only` (#72).

## [1.0.0] - 2026-12-15

Primera versión. Sustituye el andamiaje que cada aplicativo copiaba y mantenía
a mano: el empaquetador, la sincronización con Code Snippets, el `Makefile`,
los presets de calidad, el CI y las skills (ADR-0001). Se instala en
`require-dev` desde este repositorio y no llega a producción: lo único que
llega es el bundle. Exige PHP 8.3 o posterior (ADR-0006): un aplicativo con
`config.platform.php` en `8.1.0` tiene que subirlo a `8.3.0`, o Composer no
instala el kit, y alinear en 8.3 `require.php`, `testVersion`, el `php` del
manifiesto y sus blueprints. Para adoptarla, `docs/MIGRATION.md` lo explica
paso a paso, con `wp-psicologia-educativa` como piloto.

### Añadido

- **El manifiesto**, `snippet-app.json`, con su esquema público en
  `schema/snippet-app.schema.json` (JSON Schema 2020-12). Es lo único que el
  kit lee del aplicativo: el código, los bundles, los snippets, wp-env, la
  provisión y las clases que deben existir. Apuntando a él con `"$schema"`, el
  editor lo valida mientras se escribe.
- **El empaquetador**, `snippet-app bundle`. Junta las unidades de
  `src/<Ns>/` en el orden de `load-order.php`, quita los comentarios sin unir
  dos tokens y envuelve cada clase y cada función en su `class_exists()` o
  `function_exists()`. Pone `ABSPATH` y la guarda de doble evaluación, añade
  los assets y el arranque, y genera también páginas `html` con sus imágenes.
  Escribe todos los bundles o ninguno, y cada uno pasa antes `php -l` con el
  PHP que ejecuta la CLI. La suite del kit comprueba que los bundles del
  aplicativo de ejemplo pasan los validadores de Code Snippets 3.9.6 y 4.2.0,
  y que su bundle de código se puede evaluar dos veces.
- **El empaquetador avisa, con fichero y línea, de lo que hoy rompe un bundle
  sin avisar** (R-4.1.3). Un aplicativo que tenga alguno lo verá al adoptar el
  kit. Son, entre otros:
  - BOM o texto antes de `<?php`, `declare()`, `__halt_compiler()`, código
    antes del `namespace` y unidades sin `namespace` o con llaves;
  - un `?>` final seguido de algo, un `return` o HTML fuera de una función,
    interpolación con llaves y finales de línea CRLF o CR;
  - dos clases o funciones con el mismo nombre corto en unidades distintas,
    que Code Snippets 3.9.6 confunde, o que solo cambian en mayúsculas;
  - una clase que extiende otra declarada más abajo, que pararía el sitio con
    «Class not found»;
  - `class_exists()` o `function_exists()` sin un nombre entre comillas fuera
    de una clase, que Code Snippets toma por la guarda siguiente;
  - imágenes de una página `html` con ruta absoluta, fuera de su carpeta o
    nombradas fuera de un `src`, e imágenes sin usar.
- **La reescritura del namespace del kit.** Cada nombre `SnippetAppKit\…`
  del código del aplicativo pasa a `<Ns>\Kit\…` en el bundle, para que dos
  aplicativos del mismo sitio con versiones distintas del kit no compartan
  clases (§5, ADR-0003). El kit no tiene todavía código de ejecución, así que
  hoy ningún bundle cambia por esto.
- **La sincronización con Code Snippets**, `sync-snippets` y
  `check-snippets`, que corren dentro de WordPress con
  `wp eval-file vendor/bin/snippet-app <subcomando>`.
  - Calcula el estado gestionado como `wp-eventos`, así que la primera
    sincronización tras migrar no guarda nada que no haya cambiado.
  - Conserva lo que el repositorio no gestiona, como el bloqueo, la condición
    y la revisión, y deja activo cada snippet: uno desactivado a mano vuelve a
    activarse, y si no puede, es un error.
  - Un nombre repetido, uno bloqueado cuyo código cambió o un fichero que no
    está en UTF-8 dan error sin tocar nada. Cada fichero va por separado.
  - `check-snippets` comprueba, en otra petición, que cada snippet del
    aplicativo, el que empieza por su prefijo en mayúsculas, sobrevive al
    guardado, y que existe lo que pide `check` del manifiesto: clases,
    funciones, constantes, tipos de contenido y taxonomías.

  Funciona con Code Snippets 3.9.6 y 4.2.0, y se prueba contra el plugin real
  en wp-env con WordPress 6.9.5 (ADR-0007, ADR-0008). `src/Dev/load.php` la
  carga con un solo `require`, sin Composer, también desde un blueprint de
  Playground.
- **La CLI**, `vendor/bin/snippet-app`, con `bundle`, `bundle --check`,
  `check`, `sync-snippets`, `check-snippets`, `skills:sync`, `skills:check`,
  `init` y `help` (ADR-0009). Todos salvo `init` y `help` validan antes el
  manifiesto (R-3.2). `check` comprueba que los bundles están al día, que
  `.wp-env.json` coincide con el manifiesto y que las skills son las del kit,
  así que un aplicativo tiene que correr antes `skills:sync`. Los errores
  salen como `ruta:línea: mensaje`, todos a la vez. Cuando el problema es una
  clave de `snippet-app.json` o de `.wp-env.json`, la línea es un puntero JSON. Sale con 0 sin errores, 1 con
  problemas del proyecto, 2 con un uso incorrecto y 3 con un error interno.
- **`make/common.mk`**, el `Makefile` común: `help`, `install`, `bundle`,
  `up`, `down`, `provision`, `sync-snippets`, `check-snippets`, `test`,
  `coverage`, `lint`, `fix`, `phpmd`, `check-bundles`, `check`, `playground`,
  `skills-sync` y `check-skills`. Respecto a los de cada aplicativo:
  - el montaje y los puertos de wp-env salen del manifiesto;
  - la URL de un subsitio se pasa con `APP_URL=`;
  - `provision` ejecuta los scripts de `provision` del manifiesto y se para si
    un snippet no sobrevive al guardado;
  - `check` comprueba también los bundles y corre las comprobaciones propias
    de `SNIPPET_APP_CHECK`;
  - un objetivo nombrado en `SNIPPET_APP_OVERRIDES` lo define el aplicativo, y
    las líneas propias de `make up` van en `up-info::` (ADR-0011).
- **Presets** en `config/`: PHPCS con WPCS 3 y PHPCompatibilityWP desde PHP
  8.3, los umbrales de PHPMD y la plantilla de `phpunit.xml.dist` con un
  bootstrap que carga el código y los snippets sueltos.
- **`app-ci.yml`**, el CI que llama cada aplicativo por la etiqueta de una
  versión del kit, con los jobs `lint` y `test` y las entradas `php-version`,
  `runner` y `path`. Corre `composer validate`, PHPCS, PHPMD, `php -l` (a los
  bundles versionados, con el `php` del manifiesto en los runners de GitHub),
  `bundle --check` y los tests con cobertura en wp-env, con los mismos
  objetivos de `make` que una persona, y deja `coverage.xml` como artefacto
  para que el aplicativo lo suba a Codecov. No necesita secretos. Si el kit
  instalado es más viejo que el workflow, falla y dice qué actualizar
  (ADR-0012, ADR-0014).
- **Skills de agentes**: once skills de terceros que comparten los
  aplicativos, tal cual y con su origen y su licencia, que un workflow semanal
  actualiza. `skills:sync` las copia en `.agents/skills/` y `.claude/skills/`
  sin tocar las del aplicativo (ADR-0013).
- **`snippet-app init`** y `templates/consumer/` para un aplicativo nuevo:
  el manifiesto, el `Makefile`, `dependabot.yml`, `zizmor.yml` y los workflows
  `ci.yml` y `dependabot-auto-merge.yml`, todos o ninguno, sin sobrescribir
  nada. Dependabot revisa a diario Composer y las acciones, con siete días de
  espera para lo de terceros, y una versión de parche del kit se mezcla sola
  cuando su CI pasa. `templates/consumer/composer.json` es el fragmento que se
  copia a mano para instalar el kit (ADR-0014).
- **Cada versión tiene su GitHub Release**, con su sección de este CHANGELOG.
  Solo se crea si la puerta completa pasa sobre la etiqueta, y una versión de
  parche no puede cambiar ningún bundle golden (R-15.3, ADR-0015). El zip de
  una versión, el que instala Composer, no lleva `tests/`, `docs/`,
  `.github/`, `AGENTS.md` ni `CLAUDE.md` (R-15.5).

- Cada skill de terceros lleva su `LICENSE` con el aviso de copyright y el
  texto de su licencia, porque se distribuye y se sincroniza sola, fuera del
  `LICENSE` del kit. `SkillsTest` lo comprueba.

### Cambiado

- **La cobertura de ramas y caminos de Xdebug sale de cada PR** (ADR-0020).
  Corre en la verificación completa: en `main`, a mano y al publicar una
  versión. El PR conserva PCOV (98 % de líneas y métodos, y 100 % de líneas y
  métodos en `src/Build` y `src/Manifest`), Infection y los mutantes con
  nombre. Ningún umbral baja; una regresión de ramas se ve al mezclar.
- **Un snippet con condición ya no se da por inactivo** (R-6.6). El modelo
  de Code Snippets 4.2.0 llama inactivo a un snippet condicional porque su
  condición puede no cumplirse ahora; el kit lee la columna `active`, que
  es el estado que gestiona, y deja de informar un error al activarlo.
- Las ADR aceptadas figuran como `Aceptada` en su frontmatter y en
  `docs/adr/registro.md`, comprobadas una a una contra la decisión en vigor:
  estar implementada no basta, y la guía dice que publicar es el commit en
  `main`. ADR-0005 sigue `Sustituida`, y ADR-0017 se reconcilia con su
  aprobación en el PR #41.
- Las instrucciones repetidas de `README.md`, `docs/MIGRATION.md`,
  `skills/README.md` y `AGENTS.md` se reducen a una explicación corta y un
  enlace a su fuente única. Los enlaces de los documentos que van en el
  paquete apuntan a GitHub, para que funcionen sin `docs/`.
  `docs/inventario-empaquetadores.md` queda marcado como instantánea del
  2026-12-08.
- El empaquetador ya no ejecuta `load-order.php`: lo lee como lista literal,
  `array( 'A.php', … )` o `[ 'A.php', … ]` (ADR-0018). Un aplicativo cuyo
  fichero no sea una lista de cadenas deja de construir hasta que lo
  reescriba; `docs/MIGRATION.md` dice cómo, y su `bootstrap.php` no cambia.
- `make/common.mk` fija las herramientas de Node: `WP_ENV` es ahora
  `npx @wordpress/env@11.3.0`, la misma versión que el CI, y `make playground`
  usa `@wp-playground/cli@3.1.54` en lugar de `@latest`, la última que funciona
  con Node 22. Un aplicativo que defina `WP_ENV` antes del include sigue
  usando la suya. Cómo se actualizan: `docs/dependencias.md` (#40).
- **`make skills-sync` y `make check-skills` llaman a `snippet-app skills:sync`
  y `snippet-app skills:check`**: el CLI es la única implementación. `skills:sync`
  ya no borra `.claude/skills/`; copia las skills del kit en las dos carpetas,
  iguala la copia de las skills propias del aplicativo con las canónicas de
  `.agents/skills/` y no borra lo que solo está en `.claude/`. Los valores del
  manifiesto se leen uno a uno y las recetas los entrecomillan, así que una ruta
  con espacios funciona; la lista `provision` sigue separándose por espacios
  (#35).
- **La sincronización solo salta el validador de Code Snippets cuando el error
  es del propio validador y `php -l` acepta el código** (R-6.6). Un fallo de la
  base de datos, de ejecución o de compilación se informa como error y no se
  activa nada; después se comprueba que el snippet quedó de verdad activo.
- **`snippet-app` rechaza las rutas del manifiesto que salen del proyecto**, por
  `..` o por un enlace simbólico, antes de leer o escribir nada: el manifiesto,
  `.wp-env.json`, `source`, `changelog`, `html`, `images`, `snippets.dir`,
  `assets` y `bundles[].output` tienen que ser rutas de dentro del aplicativo.
- **Dos salidas que el sistema de ficheros resuelve al mismo fichero**, o una
  dentro de otra, son un diagnóstico: antes solo se comparaba el texto.
- **`bundle`, `init` y `skills:sync` se serializan con `flock()`**, así que dos
  ejecuciones del kit no escriben a la vez, y `init` sigue sin sobrescribir nada.
- **`make install` y el CI de un aplicativo usan `npm ci`** cuando hay
  `package-lock.json`.

### Eliminado

- Las skills `security-audit` y `wp-project-triage`: la primera es genérica y
  ocupaba casi la mitad de `skills/`; la segunda no reconoce un aplicativo de
  snippets. Quitarlas del kit **no** borra las copias que un aplicativo ya
  sincronizó en `.agents/skills/` y `.claude/skills/`: las borra el aplicativo
  si quiere.

### Corregido

- **`skills:check` no pide una sincronización que no arregla nada**: una skill
  que solo está en `.claude/skills/` ya no se informa como «no coincide;
  ejecute skills:sync»; el diagnóstico dice que la mueva a `.agents/skills/`,
  la carpeta canónica, o la borre, porque `skills:sync` no la crea.
- **Un bundle nunca sustituye un directorio existente**: si la salida apunta a
  un directorio, o el tipo del temporal y el del destino no encajan, no se
  escribe nada y se conserva todo. La sustitución de un directorio solo se usa
  para las skills.
- **Un `rename()` fallido ya no se da por bueno**: cada fichero regular se
  sustituye con un único `rename()` atómico, conservando lo anterior en un
  enlace duro hasta que el conjunto termina; si algo falla se deshace lo hecho y
  se nombra cualquier respaldo que no se haya podido restaurar.
- **`skills:sync` no pierde una skill si falla el renombrado**, no escribe a
  través de enlaces (los rechaza) ni fuera del aplicativo, y no borra las
  carpetas temporales ni de respaldo de otra ejecución.
- **`init` solo borra los ficheros que escribió**, no los que se encontró en el camino.
- **Una escritura que falla a medias, como con el disco lleno, borra su
  temporal**, y si no puede borrarlo lo nombra en el diagnóstico.
- **Un fichero cuya sustitución falla no deja un `.old` al lado**: el respaldo
  era otro nombre del mismo fichero, y renombrar uno sobre otro lo dejaba.
- **Una vuelta atrás que no puede quitar lo nuevo lo dice**, en vez de darse
  por buena, y conserva el respaldo.
- **`skills:sync` lee todas las skills del kit antes de escribir**: una que no
  se puede leer ya no deja directorios temporales en el aplicativo.
- **`bundle` no deja directorios vacíos** cuando termina con diagnósticos: borra
  los que creó para escribir.
- **Sustituir un bundle funciona sin enlaces duros**, en discos que no los
  admiten o cuando el sistema rechaza uno a un fichero de otro usuario: el
  respaldo pasa a ser una copia.
- **Un bundle `html` con `images` en la raíz del proyecto** ya no bloquea
  todas las salidas.
- **`skills:check` informa de una skill que no puede leer**, o de un enlace que
  sale de ella, y sigue con las demás en vez de terminar con un error interno.
- **Los diagnósticos de `skills:sync` nombran la ruta relativa** al aplicativo,
  también cuando se ejecuta desde su raíz.
- **Un directorio que no se puede leer** al deshacer o al limpiar se nombra
  como resto, en vez de terminar con un error interno.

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
- PHPCompatibility 9.3.5, la última estable, no tiene comprobaciones de PHP 8:
  con `testVersion` en `8.3-` solo detecta lo que quitaron versiones
  anteriores (pregunta abierta 16 de `REQUIREMENTS.md`).
- Con PHP 8.6, `make phpmd` falla por un aviso de pdepend que PHPMD 3.0.0 no
  silencia en sus procesos hijos. `app-ci.yml` usa 8.3; en local hay que usar
  PHP 8.3 a 8.5.
- `app-ci.yml` no corre `make check`: las comprobaciones propias de
  `SNIPPET_APP_CHECK`, la subida a Codecov y los tests de JavaScript van en un
  job propio del `ci.yml` del aplicativo.
- Windows nativo no es un entorno soportado: se desarrolla en macOS o Linux y
  el CI corre en Ubuntu. En Windows, use WSL (ADR-0019).
- Playground no lee con `git:directory` el repositorio del kit, que usa
  SHA-256. Un blueprint que cargue el aplicativo desde git trae el kit con el
  zip de su etiqueta, y Dependabot no sube esa referencia.
