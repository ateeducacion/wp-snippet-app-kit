---
id: ADR-0006
title: "PHP 8.3 como mínimo del kit y de los bundles"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: [ADR-0004, ADR-0005]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0006: PHP 8.3 como mínimo del kit y de los bundles

## Estado

Propuesta

## Contexto

El contrato del kit pedía PHP 8.1, porque es lo que declaran los cinco
aplicativos: `"php": ">=8.1"`, `config.platform.php` en `8.1.0` y
PHPCompatibility con `testVersion` `8.1-` en su `composer.json` y su
`.phpcs.xml.dist`. Pero ninguno trabaja con 8.1: sus cinco `.wp-env.json`
fijan `phpVersion` `8.3`, y sus workflows instalan `php-version: '8.3'`.

Según php.net (`releases/states.php`, consultado el 2026-12-08), la 8.1 no tiene
soporte desde el 2025-12-31, la 8.2 deja de tenerlo el 2026-12-31 y la 8.3 lo
tiene hasta el 2027-12-31.

La versión de PHP de producción no es pública (pregunta abierta 15). Quien
mantiene el kit confirma que es la 8.3 o posterior.

Con PHP 8.1 como mínimo, Infection obligaba a dos cosas raras. Su versión
actual, la 0.35, pide PHP 8.3, así que tenía que ir aislado en
`tools/infection/` y correr con otro PHP, y el kit se quedaba en PHPUnit 10.5,
el último que funciona con 8.1 (ADR-0005).

## Problema

¿Qué versión de PHP exige el kit para su propio código, y con cuál se comprueba
que un bundle carga?

## Factores de decisión

- **El kit no llega a producción.** Su código corre en el portátil, en CI y en
  wp-env. A producción solo llega el bundle.
- **El bundle sí llega**, y tiene que cargar con el PHP del servidor.
- **Una versión sin soporte no recibe parches de seguridad.**
- **Menos piezas.** Cada versión de PHP de más en la matriz y cada herramienta
  aislada son algo más que mantener.

## Alternativas consideradas

### Opción 1: PHP 8.1, lo que dicen hoy los aplicativos

No cambia nada en los aplicativos. A cambio, el kit se compromete con una
versión sin soporte desde hace casi un año, en la que no trabaja nadie, y
mantiene Infection aislado y PHPUnit 10.5.

### Opción 2: PHP 8.2

Su soporte acaba dentro de 23 días. Habría que volver a subir el mínimo
enseguida, e Infection seguiría necesitando 8.3.

### Opción 3: PHP 8.3

Es la versión con la que ya trabajan los cinco aplicativos y la de producción.
Tiene soporte hasta el 2027-12-31.

## Decisión

Se elige la **opción 3**.

- El kit exige PHP 8.3: `"php": ">=8.3"` y `config.platform.php` en `8.3.0`
  (R-2.1.1).
- Cada bundle se comprueba con `php -l` en PHP 8.3, el mínimo de producción
  (R-2.1.2, R-10.2). El preset de PHPCS pasa a `testVersion` `8.3-` (R-9.1).
- La matriz de CI es 8.3, 8.4 y 8.5 (R-14.2). La 8.6 entra cuando setup-php la
  dé por estable: la versión fijada hoy la instala como *nightly*.
- PHPUnit 12 e Infection 0.35 van juntos en `require-dev`, y `tools/infection/`
  desaparece. Las puertas de cobertura y mutación corren con 8.3, el mínimo.

## Consecuencias

### Positivas

- El kit no depende de ninguna versión de PHP sin soporte.
- Infection y PHPUnit comparten versión de PHP y de `vendor/`. Desaparece la
  carpeta `tools/`, y con ella el caso de un mutante que solo se comporta
  distinto en el PHP mínimo.
- Una versión de PHP menos que probar.
- El código del kit puede usar clases `readonly`, constantes de clase con tipo
  y `json_validate()`.

### Negativas

- Composer no instalará el kit en un aplicativo que siga fijando
  `config.platform.php` en `8.1.0`. Cada aplicativo tiene que subirlo a `8.3.0`
  en su PR de migración, y `docs/MIGRATION.md` lo dirá. No afecta a
  producción, donde no hay Composer.
- Si producción bajara de 8.3, el kit no lo notaría: comprueba los bundles con
  8.3. Depende de lo que confirma quien mantiene el kit, no de una medida.
- El 2027-12-31 la 8.3 se queda sin soporte y habrá que repetir esta decisión.

### Neutras

- Los aplicativos deciden su `testVersion`. El preset del kit propone `8.3-`,
  y un aplicativo que quiera seguir comprobando 8.1 puede cambiarlo en su
  `.phpcs.xml.dist`.

## Fuentes

- php.net, `https://www.php.net/releases/states.php`, consultado el
  2026-12-08.
- `composer.json`, `.wp-env.json`, `.phpcs.xml.dist` y `.github/workflows/` de
  `wp-eventos`, `wp-formacion`, `wp-procedimientos` y
  `wp-psicologia-educativa` en los commits del
  [inventario](../inventario-empaquetadores.md). El privado declara lo mismo.
- `README.md` de `shivammathur/setup-php` en la versión 2.40.0: 8.5 estable y
  8.6 *nightly*.
- Resolución de Composer con `config.platform.php` `8.3.0` el 2026-12-08:
  PHPUnit 12.5.48 e Infection 0.35.15 instalan juntos.
