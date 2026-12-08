# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y versionado [SemVer](https://semver.org/lang/es/).

Cada entrada está escrita para quien mantiene un aplicativo y decide si
actualizar. Qué cuenta como versión mayor está en `REQUIREMENTS.md` (R-15.3).

## [Unreleased]

### Añadido

- Requisitos, inventario de los empaquetadores de los aplicativos y ADR-0001
  a ADR-0006.
- El esquema del manifiesto, `schema/snippet-app.schema.json` (JSON Schema
  2020-12). Un aplicativo puede apuntar a él con `"$schema"` en su
  `snippet-app.json` para que el editor lo valide mientras escribe. Ningún
  subcomando lo usa todavía: la CLI llega en el hito 7.

### Cambiado

- El kit exige PHP 8.3 o posterior, y los bundles se comprueban con 8.3
  (ADR-0006). Al adoptarlo, un aplicativo tiene que subir
  `config.platform.php` de su `composer.json` a `8.3.0`, o Composer no lo
  instala, y alinear en 8.3 `require.php`, `testVersion`, el `php` del
  manifiesto y sus blueprints.
