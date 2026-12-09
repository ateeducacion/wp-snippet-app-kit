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
> y el `Makefile` común con los presets de PHPCS, PHPMD y PHPUnit (hito 8 de 11).
> El workflow reutilizable llega en el siguiente de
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
