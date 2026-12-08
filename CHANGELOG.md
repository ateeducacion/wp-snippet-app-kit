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
  enums, `use function`, clases anónimas que extienden un nombre sin
  cualificar y el namespace `<Ns>\Kit`. Un aplicativo que tenga alguno lo verá
  al adoptar el kit.

### Cambiado

- El kit exige PHP 8.3 o posterior, y los bundles se comprueban con 8.3
  (ADR-0006). Al adoptarlo, un aplicativo tiene que subir
  `config.platform.php` de su `composer.json` a `8.3.0`, o Composer no lo
  instala, y alinear en 8.3 `require.php`, `testVersion`, el `php` del
  manifiesto y sus blueprints.
