# wp-snippet-app-kit

[![CI](https://github.com/ateeducacion/wp-snippet-app-kit/actions/workflows/ci.yml/badge.svg)](https://github.com/ateeducacion/wp-snippet-app-kit/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/ateeducacion/wp-snippet-app-kit/graph/badge.svg)](https://codecov.io/gh/ateeducacion/wp-snippet-app-kit)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0006-php-8-3-como-minimo.md)
[![Licencia: GPL-3.0](https://img.shields.io/badge/licencia-GPL--3.0-blue)](LICENSE)
[![PHPStan: max](https://img.shields.io/badge/PHPStan-max-brightgreen)](phpstan.neon.dist)
[![Infection: MSI ≥ 95 %](https://img.shields.io/badge/Infection-MSI%20%E2%89%A5%2095%20%25-brightgreen)](infection.json5)
[![Estilo: WPCS 3](https://img.shields.io/badge/estilo-WPCS%203-21759B?logo=wordpress&logoColor=white)](phpcs.xml.dist)

Base de desarrollo compartida para los aplicativos de WordPress que se
despliegan solo con [Code Snippets](https://wordpress.org/plugins/code-snippets/).

> La [versión 1.0.0](https://github.com/ateeducacion/wp-snippet-app-kit/releases/tag/v1.0.0) está publicada.
> Para usar las [novedades de 1.1.0](CHANGELOG.md), compruebe primero si
> ya existe la etiqueta. La [guía de migración](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/MIGRATION.md)
> explica cómo probar un commit integrado mientras se prepara la publicación.

Es un paquete de Composer de desarrollo (`require-dev`), no un plugin. Sustituye
el andamiaje que hoy se copia de un aplicativo a otro:

- un empaquetador que convierte `src/<Ns>/` en un snippet que Code Snippets
  acepta y se puede volver a guardar;
- la sincronización por contenido de `snippets/` con Code Snippets en wp-env y
  en WordPress Playground;
- la CLI `vendor/bin/snippet-app`, configurada con un manifiesto
  `snippet-app.json`;
- un `Makefile` común, presets de PHPCS, PHPMD y PHPUnit, un workflow
  reutilizable de GitHub Actions y las skills de agentes compartidas.

En producción no queda nada del kit: lo que se despliega es el snippet
generado.

## Empezar un aplicativo

El kit se instala en `require-dev` desde su repositorio de GitHub, sin
Packagist. [`templates/consumer/composer.json`](templates/consumer/composer.json)
es el fragmento que hay que copiar en el `composer.json` del aplicativo: el
repositorio `vcs`, el kit en `^1.0` y las herramientas que corre su CI. Después
de `composer install`:

```sh
vendor/bin/snippet-app init --name="Mi aplicativo" --slug=mi-aplicativo --prefix=mia --namespace=Mia
```

Escribe `snippet-app.json`, el `Makefile`, `.github/dependabot.yml`,
`.github/zizmor.yml` y los workflows `ci.yml` y `dependabot-auto-merge.yml`. No
sobrescribe nada: si alguno existe, no escribe ninguno y los nombra. `ci.yml`
llama al workflow común por la etiqueta de esta versión del kit. Si está
probando un commit anterior a la publicación, sustituya esa etiqueta en el
borrador por el SHA verificado según la [guía de migración](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/MIGRATION.md#2-instalar-el-kit).

Falta escribir `.wp-env.json`, que monte el repositorio donde dice
`wp_env.mount` con los dos puertos del manifiesto, y copiar las skills con
`vendor/bin/snippet-app skills:sync`. Falta también el
código del aplicativo en `source`, con un `load-order.php` que sea la lista
literal de los ficheros en orden
([ADR-0018](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0018-el-orden-de-carga-se-lee-sin-ejecutarlo.md)),
y su `CHANGELOG.md`: `bundle` falla si faltan.

Para generar la aplicación antes de capturar las imágenes de la ayuda, use
el valor literal de `bundles[].output` del manifiesto. Por ejemplo, en el
aplicativo de prueba se puede ejecutar
`vendor/bin/snippet-app bundle --only=snippets/eje-app.php`.
Con `--check` solo compara esas salidas, sin escribir. Puede repetir
`--only=RUTA` y cada salida se procesa una vez en el orden del manifiesto.
Una salida desconocida, una ruta fuera del proyecto o un conflicto con otro
bundle impiden escribir. Sin `--only`, tanto `bundle` como `bundle --check`
procesan todas las salidas. `snippet-app check` siempre comprueba el conjunto.

Un aplicativo que ya existe, con su empaquetador y su CI, no empieza con
`init`: [`docs/MIGRATION.md`](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/MIGRATION.md) lo lleva al kit paso a paso.

En `snippet-app.json`, `"check": { "shortcodes": ["eje_page"] }` exige que
WordPress reconozca ese nombre con `shortcode_exists()`. Escriba el nombre
sin corchetes. `make sync-snippets` ejecuta `check-snippets` en una petición
nueva tras sincronizar y antes de los scripts de `provision`. El shortcode
tiene que registrarse también en ese contexto de WP-CLI. El control de
registro se complementa con las pruebas del aplicativo sobre lo que muestra.

## Actualizar el kit

Actualice el kit en un solo PR. Ajuste `require-dev` si la nueva versión
queda fuera del intervalo y ejecute
`composer update ateeducacion/wp-snippet-app-kit`. Versione `composer.lock`.
En `.github/workflows/ci.yml`, la línea `uses:` que llama a `app-ci.yml`
admite la etiqueta del lock o una anterior de la misma versión mayor.
Si necesita una entrada nueva del workflow, actualice también esa etiqueta.

Si hay `blueprint.json`, el paso `unzip` del kit usa el ZIP de la etiqueta
del lock, por ejemplo
`https://github.com/ateeducacion/wp-snippet-app-kit/archive/refs/tags/v1.0.0.zip`.
Después ejecute `make skills-sync`, `make bundle` y `make check-kit`.
Revise el diff, incluidos los paquetes resueltos, las licencias y los bundles.

Con las dependencias instaladas, `make check-kit` comprueba los ficheros sin
regenerarlos. Ejecuta `snippet-app check` para el manifiesto, las skills y
los bundles, y `composer validate` para la restricción y el lock. Compara el lock con el registro de instalación de Composer, la
llamada literal al workflow y el ZIP. Busca la línea `uses:` del job a
cuatro espacios, como en la plantilla, para excluir ejemplos de los pasos
`run:`. No consulta GitHub ni comprueba si el commit se ha integrado.
La excepción temporal para borradores y sus pruebas están en [R-10.4](REQUIREMENTS.md) y [ADR-0021](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0021-comprobaciones-de-los-aplicativos.md).

La plantilla configura a Dependabot para revisar a diario Composer y las
acciones. El workflow solicita la fusión automática de los parches del kit.
Dependabot no actualiza la URL del ZIP ni los ficheros generados. Incluya
`make check-kit` entre las comprobaciones obligatorias para detectar una
actualización parcial.

## CI de un aplicativo

`.github/workflows/app-ci.yml` es el CI que llama cada aplicativo. Tiene dos
jobs, `lint` y `test`, cuyos nombres se conservan por compatibilidad. La
plantilla reúne el resultado de ambos en `summary`. Exija ese resumen en
la regla de la rama después de verificar que incluye los demás controles
obligatorios del aplicativo.

- `lint`: `composer validate`, `make lint`, `make phpmd`, `php -l` sobre el
  código, `snippet-app bundle --check` y `php -l` sobre cada bundle con el PHP
  que pide el manifiesto.
- `test`: `make up`, que arranca wp-env y aprovisiona, y `make coverage`, que
  comprueba que `coverage.xml` tiene contenido y lo guarda como artefacto `coverage`.

Con una versión publicada, ambos jobs comprueban que el kit instalado por
Composer sea al menos tan reciente como el workflow. Usan los objetivos de
`make`, incluidas las redefiniciones de `SNIPPET_APP_OVERRIDES`. El workflow
no necesita secretos. El aplicativo controla la concurrencia.

Use una etiqueta del kit en `uses:`. El repositorio emplea SHA-256 y algunas
herramientas esperan identificadores de 40 caracteres. La plantilla de
`.github/zizmor.yml` admite una etiqueta solo para este workflow. Para ensayar
un commit integrado en un borrador, siga [R-10.4](REQUIREMENTS.md) y ejecute
`make check-kit`. En ese caso Composer indica `dev-main` y los jobs omiten
la comparación de versiones. El ejemplo usa la versión publicada `v1.0.0`.
Para activar `wp-env-checks`, elija primero una revisión que incluya esa
entrada, incorporada en el código de `1.1.0`.

```yaml
jobs:
  ci:
    uses: ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml@v1.0.0
    permissions:
      contents: read
```

| Entrada | Tipo | Por defecto | Qué es |
|---|---|---|---|
| `php-version` | `string` | `8.3` | PHP del runner, con el que se instala el aplicativo y se pasan PHPCS, PHPMD y `php -l`. Los tests corren en wp-env con el PHP de `.wp-env.json`. |
| `runner` | `string` | `ubuntu-latest` | Runner de los dos jobs. En uno `self-hosted` se usa su PHP, y Composer solo se instala si falta. Node 22 se instala en todos. |
| `path` | `string` | `.` | Directorio del aplicativo dentro del repositorio. |
| `wp-env-checks` | `boolean` | `false` | Con `true`, ejecuta `make check-wp-env` en el job `test`, después de `make up` y antes de `make coverage`. |

Para aprovechar el WordPress que ya se ha provisionado, añada
`wp-env-checks: true` a `with` y defina un objetivo `.PHONY: check-wp-env`
en el Makefile del aplicativo. Si el objetivo falta o devuelve un error,
falla el job. El workflow solo recibe un booleano. Las órdenes y el orden
entre las comprobaciones son del aplicativo. Las que usen `cli` comparten
los datos de la provisión. PHPUnit usa la base de pruebas de `tests-cli`.
La cobertura puede volver a llamar a `wp-env start` para activar Xdebug,
sin repetir la provisión.

En un PR desde otro repositorio se usa `ubuntu-latest` aunque se haya indicado otro
runner. Reserve los runners propios para código de confianza y serialice
en el llamador los jobs que compartan entorno o puertos. El workflow intenta
`make down` al final si llegó a arrancar el entorno, también si falló el
arranque. Avisa si no puede pararlo. Una cancelación forzada puede impedir
ese paso. Antes de reutilizar un runner persistente compruebe qué contenedores
le pertenecen y su estado.

### Plugin Check en wp-env

Para analizar los snippets como un plugin, reserve un
nombre libre en el `Makefile` **antes** del `include` de `common.mk`.

```make
PLUGIN_CHECK_SLUG = mia-snippets
include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk

.PHONY: check-wp-env
check-wp-env: check-plugin
```

Con `wp-env-checks: true`, la CI usa ese objetivo en el entorno de las
pruebas. También puede ejecutar `make check-plugin` directamente.
Genera los bundles e instala o activa Plugin Check si hace falta. Dentro de
wp-env copia los PHP del directorio de snippets a un plugin temporal que
no se activa. Si el nombre ya está ocupado, falla sin borrar lo que había.
Al terminar retira el envoltorio y el informe. Plugin Check queda instalado.

Se excluyen `plugin_readme` y `offloading_files`. El analizador dispone de
1024 MiB durante esa ejecución. Tanto errores como avisos hacen fallar el
objetivo. Solo si la política del aplicativo ya excluía los avisos, conserve
esa configuración con `PLUGIN_CHECK_IGNORE_WARNINGS = 1`.

La comprobación se ha probado con Plugin Check 2.2.0. Exige estado cero y
una única línea de éxito de WP-CLI en la salida estándar. Si recibe un CTRF,
comprueba los contadores y muestra los hallazgos. Una salida vacía, ilegible
o desconocida falla. Los diagnósticos de stderr se muestran por separado.

## Skills de agentes

`skills/` lleva las skills de terceros que comparten los aplicativos, con su
origen y su licencia en [`skills/README.md`](skills/README.md). `make skills-sync` llama a
`snippet-app skills:sync`. Sustituye las copias del kit en `.agents/skills/`
y `.claude/skills/` y copia las skills locales de la primera carpeta a la
segunda. `make check-skills` y `snippet-app check` comprueban las copias.

## Documentación

- [`docs/MIGRATION.md`](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/MIGRATION.md): cómo se lleva al kit un aplicativo
  que ya existe, paso a paso.
- [`REQUIREMENTS.md`](REQUIREMENTS.md): qué tiene que cumplir el kit y qué test
  lo comprueba.
- [`docs/inventario-empaquetadores.md`](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/inventario-empaquetadores.md): qué
  hacen hoy los empaquetadores de los aplicativos y en qué se diferencian.
- [`docs/adr/`](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/registro.md): las decisiones de arquitectura.

## Desarrollo

Hace falta PHP 8.3 o posterior y Composer.

Se desarrolla en macOS o Linux; el CI corre en Ubuntu. Windows nativo no se
prueba: las rutas del kit se escriben con `/` y varios tests usan enlaces
simbólicos y permisos que Windows no da igual. En Windows, use WSL.

```sh
composer install
composer test           # todas las suites de phpunit.xml.dist
composer lint           # PHPCS, PHPMD y PHPStan al nivel max
composer check-public   # que nada privado acabe en el repositorio
```

`composer lint` y `composer check-public` son los mismos scripts que corre el
job `verify` de `ci.yml`; `ComposerPolicyTest` falla si el workflow vuelve a
escribir el comando por su cuenta. PHPMD corre en un solo proceso y sin
mostrar los avisos de PHP: PDepend 3.1, en el que se apoya, usa en PHP 8.6
funciones obsoletas, y sus procesos paralelos leen sus mensajes por la salida
estándar, donde PHP escribe esos avisos, así que PHPMD se rompía con «Corrupt
worker stream». Los procesos paralelos no heredan las opciones `-d`, por eso
hace falta `--threads 1` ([pdepend#996](https://github.com/pdepend/pdepend/issues/996)).

CI pasa además la cobertura (98 % de líneas y de métodos, 95 % de ramas y el
100 % del código que produce los bundles; los caminos solo se informan),
Infection (MSI del 95 % y del 98 % sobre el código cubierto) y los mutantes con
nombre, todos muertos
([ADR-0017](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md)).
La cobertura de ramas y caminos, que necesita Xdebug y cuesta minutos, corre
en la verificación completa: en `main`, a mano con
`gh workflow run ci.yml --ref <rama>` y al publicar una versión, no en cada PR
([ADR-0020](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0020-cobertura-de-ramas-en-main.md)).

### Cada job de CI en local

Los comandos son los de cada paso de
[`ci.yml`](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/.github/workflows/ci.yml); aquí solo se dice qué hace falta para
correrlos y qué no se puede reproducir.

| Job | Qué hace falta en local |
|---|---|
| `matrix`, `golden` | Cada PHP de la matriz, de 8.3 a 8.6. Con el que se tenga instalado basta para `vendor/bin/phpunit --testsuite=unit,cli` y `--testsuite=golden`; los demás, con la imagen `php:8.x-cli` de Docker. |
| `verify`: lint y publicación | Nada más: `composer lint` y `composer check-public`. Con `SNIPPET_APP_PUBLIC_RULES` se aplican también las reglas privadas, que solo tiene quien mantiene el kit. |
| `verify`: cobertura | En el PR, PHP 8.3 con PCOV: líneas y métodos. La verificación completa (main, manual o publicación) añade Xdebug para ramas y caminos. `composer install` no trae ninguno. Las puertas de `src/` entero necesitan además los informes de la suite `wordpress`; sin ellos, solo se pueden comprobar las de la suite unit. |
| `verify`: Infection y mutantes con nombre | PCOV o Xdebug. La suite `wordpress` tiene sus propios mutantes con nombre, que corren en wp-env (`scripts/mutation.php --wordpress`). |
| `wordpress` | Docker, Node 22 (con Node 26, wp-env deja el plugin a medio descomprimir y sale con 0, [ADR-0008](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0008-la-suite-wordpress-corre-en-wp-env.md)) y `npx`, que baja la versión de wp-env que fija `make/common.mk`. Cada versión de Code Snippets de la matriz se elige con un `.wp-env.override.json`, que no se versiona, y wp-env se arranca con `--xdebug=coverage`. |
| `consumers` | Acceso a los repositorios de los aplicativos; el privado, además, su token. No tiene sentido en local: compila el `main` de cada aplicativo con el kit del checkout. |
| `app-ci`, `workflows` | `app-ci` es `make` dentro de `tests/fixtures/apps/ci`, con wp-env. actionlint 1.7.12 y zizmor 1.33.1 tienen imagen de Docker y binario. |

Sin PCOV ni Xdebug en la máquina, una imagen con PHP 8.3, PCOV y Xdebug
reproduce `verify`. Hay que correrla con el usuario del anfitrión
(`-u "$(id -u):$(id -g)" -e HOME=/tmp`): como root, los tests que quitan
permisos a un fichero no fallan donde deben. Dentro de un `git worktree`, los
tests de infra que llaman a `git` fallan, porque `.git` apunta a una ruta del
anfitrión que el contenedor no ve.

### Publicar una versión

Solo crea y empuja una etiqueta quien mantiene el kit (R-15.2). Antes, un PR
sube la misma versión en tres sitios: el encabezado `## [X.Y.Z] - fecha` del
CHANGELOG, `Init::VERSION` y `KIT_WORKFLOW_VERSION` de `app-ci.yml`; los tests
fallan si no coinciden. Con ese PR mezclado y `main` en verde, la etiqueta
`vX.Y.Z` lanza `release.yml`. Comprueba la etiqueta contra el CHANGELOG, y en
una versión de parche que no cambie ningún bundle golden (R-15.3). Después
pasa la puerta completa de `ci.yml` y crea la GitHub Release con la sección
del CHANGELOG ([ADR-0015](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0015-la-publicacion-pasa-la-puerta-de-ci-sobre-la-etiqueta.md)).

## Licencia

[GPL-3.0](LICENSE).
