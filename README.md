# wp-snippet-app-kit

[![CI](https://github.com/ateeducacion/wp-snippet-app-kit/actions/workflows/ci.yml/badge.svg)](https://github.com/ateeducacion/wp-snippet-app-kit/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/ateeducacion/wp-snippet-app-kit/graph/badge.svg)](https://codecov.io/gh/ateeducacion/wp-snippet-app-kit)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](docs/adr/ADR-0006-php-8-3-como-minimo.md)
[![Licencia: GPL-3.0](https://img.shields.io/badge/licencia-GPL--3.0-blue)](LICENSE)
[![PHPStan: max](https://img.shields.io/badge/PHPStan-max-brightgreen)](phpstan.neon.dist)
[![Infection: MSI 100 %](https://img.shields.io/badge/Infection-MSI%20100%20%25-brightgreen)](infection.json5)
[![Estilo: WPCS 3](https://img.shields.io/badge/estilo-WPCS%203-21759B?logo=wordpress&logoColor=white)](phpcs.xml.dist)

Base de desarrollo compartida para los aplicativos de WordPress que se
despliegan solo con [Code Snippets](https://wordpress.org/plugins/code-snippets/).

> **Estado: en construcción.** Están el andamiaje, las puertas de calidad, el
> esquema del manifiesto y el empaquetador como biblioteca, comparado byte a
> byte con los bundles de los cuatro aplicativos públicos y con la reescritura
> del namespace del kit, la sincronización con Code Snippets, probada contra
> el plugin real en sus versiones 3.9.6 y 4.2.0, la CLI, `vendor/bin/snippet-app`,
> el `Makefile` común con los presets de PHPCS, PHPMD y PHPUnit, el workflow
> reutilizable y las skills de agentes (hito 10 de 11). `snippet-app init`, las
> plantillas y la publicación llegan en el último de
> [`REQUIREMENTS.md`](REQUIREMENTS.md#17-hitos).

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

Se llama por SHA completo, con la etiqueta en un comentario en la misma línea:

```yaml
jobs:
  ci:
    uses: ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml@<sha> # v1.0.0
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

CI pasa además la cobertura al 100 % de líneas, métodos, ramas y caminos,
Infection al 100 % y los mutantes con nombre
([ADR-0005](docs/adr/ADR-0005-cobertura-y-mutacion-al-cien-por-cien.md)).

## Licencia

[GPL-3.0](LICENSE).
