# wp-snippet-app-kit

[![CI](https://github.com/ateeducacion/wp-snippet-app-kit/actions/workflows/ci.yml/badge.svg)](https://github.com/ateeducacion/wp-snippet-app-kit/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/ateeducacion/wp-snippet-app-kit/graph/badge.svg)](https://codecov.io/gh/ateeducacion/wp-snippet-app-kit)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](docs/adr/ADR-0006-php-8-3-como-minimo.md)
[![Licencia: GPL-3.0](https://img.shields.io/badge/licencia-GPL--3.0-blue)](LICENSE)
[![PHPStan: max](https://img.shields.io/badge/PHPStan-max-brightgreen)](phpstan.neon.dist)
[![Infection: MSI ≥ 95 %](https://img.shields.io/badge/Infection-MSI%20%E2%89%A5%2095%20%25-brightgreen)](infection.json5)
[![Estilo: WPCS 3](https://img.shields.io/badge/estilo-WPCS%203-21759B?logo=wordpress&logoColor=white)](phpcs.xml.dist)

Base de desarrollo compartida para los aplicativos de WordPress que se
despliegan solo con [Code Snippets](https://wordpress.org/plugins/code-snippets/).

> **Estado: 1.0.0 preparada, sin publicar.** Están los once hitos de
> [`REQUIREMENTS.md`](REQUIREMENTS.md#17-hitos), y la entrada `1.0.0` del
> [CHANGELOG](CHANGELOG.md) dice qué trae. Falta que quien mantiene el kit
> cree la etiqueta `v1.0.0`; hasta entonces, `^1.0` no se puede instalar.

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
llama al workflow común por la etiqueta de esta versión del kit. Falta escribir
`.wp-env.json`, que monte el
repositorio donde dice `wp_env.mount` con los dos puertos del manifiesto, y
copiar las skills con `vendor/bin/snippet-app skills:sync`.

Dependabot revisa a diario Composer y las acciones. Una versión de parche del
kit se mezcla sola en cuanto pasa lo que pide la regla de la rama, y todo lo
demás se revisa a mano.

Un aplicativo que ya existe, con su empaquetador y su CI, no empieza con
`init`: [`docs/MIGRATION.md`](docs/MIGRATION.md) lo lleva al kit paso a paso.

## CI de un aplicativo

`.github/workflows/app-ci.yml` es el CI que llama cada aplicativo. Tiene dos
jobs, `lint` y `test`, y sus nombres son contrato: el aplicativo los marca como
comprobaciones obligatorias, y cambiarlos sería una versión mayor.

- `lint`: `composer validate`, `make lint`, `make phpmd`, `php -l` sobre el
  código, `snippet-app bundle --check` y `php -l` sobre cada bundle con el PHP
  que pide el manifiesto.
- `test`: `make up`, que arranca wp-env y aprovisiona, y `make coverage`, que
  deja `coverage.xml` como artefacto `coverage`.

Los dos empiezan comprobando que el kit que instaló Composer es al menos la
versión del workflow, y si no lo es fallan diciendo qué actualizar. Usan los
objetivos de `make`, así que un objetivo que el aplicativo redefine en
`SNIPPET_APP_OVERRIDES` también se redefine aquí. El workflow no necesita
secretos, y la concurrencia la pone el workflow que lo llama.

Se llama por la etiqueta de una versión del kit, no por SHA. El repositorio del
kit usa SHA-256, y ni zizmor ni Dependabot reconocen todavía un commit de 64
caracteres. `.github/zizmor.yml` del aplicativo admite la etiqueta solo para
este workflow:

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

## Skills de agentes

`skills/` lleva las skills de terceros que comparten los aplicativos, cada una
con [su origen y su licencia](skills/README.md). `vendor/bin/snippet-app
skills:sync` las copia en `.agents/skills/` y `.claude/skills/` del aplicativo
sin tocar las suyas. `skills:check`, que también corre `snippet-app check`,
falla si alguna copia no es la del kit o si las dos carpetas no coinciden en
una skill del aplicativo.

## Documentación

- [`docs/MIGRATION.md`](docs/MIGRATION.md): cómo se lleva al kit un aplicativo
  que ya existe, paso a paso.
- [`REQUIREMENTS.md`](REQUIREMENTS.md): qué tiene que cumplir el kit y qué test
  lo comprueba.
- [`docs/inventario-empaquetadores.md`](docs/inventario-empaquetadores.md): qué
  hacen hoy los empaquetadores de los aplicativos y en qué se diferencian.
- [`docs/adr/`](docs/adr/registro.md): las decisiones de arquitectura.

## Desarrollo

Hace falta PHP 8.3 o posterior y Composer.

```sh
composer install
composer test           # las suites unit e infra
composer lint           # PHPCS, PHPMD y PHPStan al nivel max
composer check-public   # que nada privado acabe en el repositorio
```

CI pasa además la cobertura (98 % de líneas y de métodos, 95 % de ramas y el
100 % del código que produce los bundles; los caminos solo se informan),
Infection (MSI del 95 % y del 98 % sobre el código cubierto) y los mutantes con
nombre, todos muertos
([ADR-0017](docs/adr/ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md)).

### Publicar una versión

Solo crea y empuja una etiqueta quien mantiene el kit (R-15.2). Antes, un PR
sube la misma versión en tres sitios: el encabezado `## [X.Y.Z] - fecha` del
CHANGELOG, `Init::VERSION` y `KIT_WORKFLOW_VERSION` de `app-ci.yml`; los tests
fallan si no coinciden. Con ese PR mezclado y `main` en verde, la etiqueta
`vX.Y.Z` lanza `release.yml`. Comprueba la etiqueta contra el CHANGELOG, y en
una versión de parche que no cambie ningún bundle golden (R-15.3). Después
pasa la puerta completa de `ci.yml` y crea la GitHub Release con la sección
del CHANGELOG ([ADR-0015](docs/adr/ADR-0015-la-publicacion-pasa-la-puerta-de-ci-sobre-la-etiqueta.md)).

## Licencia

[GPL-3.0](LICENSE).
