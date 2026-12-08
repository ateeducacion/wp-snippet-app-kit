---
id: ADR-0006
title: "PHP 8.3 como mínimo del kit y de los bundles"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: [2]
  adrs: [ADR-0002, ADR-0004, ADR-0005]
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
fijan `phpVersion` `8.3`, sus `blueprint.json` y `blueprint-local.json` de
WordPress Playground fijan `preferredVersions.php` `8.3`, y sus workflows
instalan `php-version: '8.3'`.

Según php.net (`releases/states.php`, consultado el 2026-12-08), la 8.1 no tiene
soporte desde el 2025-12-31, la 8.2 deja de tenerlo el 2026-12-31 y la 8.3 lo
tiene hasta el 2027-12-31.

La versión de PHP de producción no es pública (pregunta abierta 15), y leerla
exige ejecutar código en el sitio, lo que no se ha hecho. Quien mantiene el kit
confirma que es la 8.3 o posterior. Es una confirmación, no una medida.

Con PHP 8.1 como mínimo, Infection obligaba a dos cosas raras. Su versión
actual, la 0.35, pide PHP 8.3, así que tenía que ir aislado en
`tools/infection/` y correr con otro PHP, y el kit se quedaba en PHPUnit 10.5,
el último que funciona con 8.1 (ADR-0005).

## Problema

¿Qué versión de PHP exige el kit para su propio código, y con cuál se comprueba
que un bundle carga?

## Factores de decisión

- **El kit no llega a producción.** Su código corre en el portátil, en CI, en
  wp-env y, `src/Dev/`, en WordPress Playground (R-6.1). A producción solo
  llega el bundle.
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

Es la versión con la que ya trabajan los cinco aplicativos en wp-env, en
Playground y en CI, y la que según quien mantiene el kit tiene producción.
Tiene soporte hasta el 2027-12-31.

## Decisión

Se elige la **opción 3**.

- El kit exige PHP 8.3: `"php": ">=8.3"` y `config.platform.php` en `8.3.0`
  (R-2.1.1).
- El campo `php` del manifiesto empieza en `"8.3"` (R-3.5), y `app-ci.yml`
  pasa `php -l` a cada bundle con esa versión (R-10.2). La CI del kit lo hace
  con 8.3 (R-2.1.2).
- El preset de PHPCS pasa a `testVersion` `8.3-` (R-9.1). Con PHPCompatibility
  9.3.5 eso no comprueba nada de PHP 8, porque sus reglas acaban en 7.4, y la
  versión 10 sigue en alfa (pregunta abierta 16). En el kit, el suelo lo
  garantiza la matriz: la suite `unit` cubre `src/` al 100 % y corre con 8.3,
  así que una función de 8.4 falla allí.
- La matriz de CI es 8.3, 8.4, 8.5 y 8.6 (R-14.2). setup-php 2.40.0 instala la
  8.6 desde su rama de PHP.
- PHPUnit 12 e Infection 0.35 van juntos en `require-dev`, y `tools/infection/`
  desaparece. Las puertas de cobertura y mutación corren con 8.3, el mínimo.
- El job `consumers` fija `config.platform.php` a `8.3.0` en su clon de cada
  aplicativo antes de instalar el kit, para que la comparación funcione antes
  de que el aplicativo migre (R-14.3).
- Al migrar, cada aplicativo alinea cinco valores: `require.php`,
  `config.platform.php`, `testVersion`, el `php` del manifiesto y el
  `preferredVersions.php` de sus blueprints (R-12.3).

## Consecuencias

### Positivas

- El kit no depende de ninguna versión de PHP sin soporte.
- Infection y PHPUnit comparten versión de PHP y de `vendor/`, y desaparece la
  carpeta `tools/`.
- Una versión de PHP menos que probar.
- El código del kit puede usar clases `readonly`, constantes de clase con tipo
  y `json_validate()`.

### Negativas

- Composer no instalará el kit en un aplicativo que siga fijando
  `config.platform.php` en `8.1.0`. Cada aplicativo tiene que subirlo a `8.3.0`
  en su PR de migración, y `docs/MIGRATION.md` lo dirá. No afecta a
  producción, donde no hay Composer.
- Si producción tuviera menos de 8.3, el kit no lo notaría: comprueba los
  bundles con 8.3. El mínimo descansa en una confirmación, no en una medida;
  mirarlo en «Salud del sitio» de cada destino lo convertiría en medida.
- La cobertura y la mutación corren solo con 8.3. Un mutante o una rama que se
  comporte distinto solo en 8.4 o posterior no se detectaría; lo cubren la
  matriz y las pruebas golden.
- Ninguna herramienta estática detecta en el código de un aplicativo una
  función de PHP 8.4 o posterior mientras PHPCompatibility 10 no sea estable.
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
- `blueprint.json` y `blueprint-local.json` de los cinco aplicativos:
  `preferredVersions.php` `8.3`.
- `README.md` de `shivammathur/setup-php` en la versión 2.40.0: instala la 8.6
  desde la rama de PHP 8.6.
- Packagist, 2026-12-08: `phpcompatibility/php-compatibility` 9.3.5 es la última
  estable; la 10 está en `10.0.0-alpha3`.
- Resolución de Composer con `config.platform.php` `8.3.0` el 2026-12-08:
  PHPUnit 12.5.48 e Infection 0.35.15 instalan juntos.
