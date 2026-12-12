---
id: ADR-0005
title: "Cobertura y mutación al cien por cien, con puertas que se prueban"
status: Sustituida
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: [ADR-0001, ADR-0004, ADR-0006]
supersedes: []
superseded_by: [ADR-0017]
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0005: Cobertura y mutación al cien por cien, con puertas que se prueban

## Estado

Sustituida por la [ADR-0017](ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md).

## Contexto

Un fallo del kit llega a cinco aplicativos a la vez (ADR-0001), y algunos solo
se ven al guardar un snippet en producción: un bundle que pasa `php -l` pero
que el validador de Code Snippets rechaza, o que cambia el significado del
código sin dar error (G-01 y G-03 del
[inventario](../inventario-empaquetadores.md)).

Hoy los empaquetadores y la sincronización no tienen pruebas propias. Solo se
prueban de forma indirecta, cuando el bundle generado funciona en wp-env.

El kit tiene que funcionar con PHP 8.1, el mínimo de los aplicativos. Las
herramientas de prueba actuales no van todas a la par. PHPUnit 10.5 admite PHP
8.1. Infection, en cambio, pide PHP 8.3 desde hace tiempo, y la última versión
que admite 8.1 es la 0.29.9, de diciembre de 2024 (metadatos de Packagist,
consultados el 2026-12-08).

## Problema

¿Qué pruebas necesita el kit, con qué listón, y cómo se garantiza que el
listón no baja sin que nadie lo decida?

## Factores de decisión

- **El código es pequeño y crítico.** Un empaquetador, una biblioteca de
  sincronización y una CLI: unos miles de líneas en las que un fallo se
  multiplica por cinco.
- **Una línea ejecutada no es una línea probada.** La cobertura dice qué se
  ejecutó; la mutación dice qué comprobó alguna aserción.
- **Las puertas también fallan.** Un umbral que vive en una opción de
  configuración se cambia sin que nadie lo note, y un script que no detecta lo
  que debe da una falsa seguridad.
- **La realidad es Code Snippets**, no un doble de prueba.
- **Coste de CI razonable.** La mutación y la cobertura de caminos son caras, y
  van en jobs aparte que corren en paralelo.

## Alternativas consideradas

### Opción 1: el listón de los aplicativos

Tests de PHPUnit dentro de wp-env y la cobertura que salga, subida a Codecov.
Es lo que hay hoy, y deja sin probar los empaquetadores.

### Opción 2: un umbral alto pero no total (90 %)

Deja el 10 % a criterio de quien escribe, y ese 10 % suele ser el manejo de
errores, que es justo donde están los fallos del inventario.

### Opción 3: 100 % de cobertura y de mutación, con puertas probadas

Toda línea, rama y camino se ejecuta, todo mutante muere, y los umbrales los
aplican scripts versionados que a su vez tienen tests.

## Decisión

Haremos la opción 3. Los requisitos están en la §13 de
[`REQUIREMENTS.md`](../../REQUIREMENTS.md). Las piezas:

**Tipos de prueba.**

| Suite | Qué prueba | Dónde corre |
|---|---|---|
| `unit` | Cada clase de `src/Build/`, `src/Manifest/` y `src/Cli/`, sin WordPress | PHP 8.1 a 8.4 |
| `golden` | El bundle de cada aplicativo público contra su bundle de producción, con las diferencias declaradas (R-4.7) | PHP 8.1 a 8.4 |
| `property` | Propiedades del empaquetador y de la reescritura sobre PHP generado al azar, con semilla impresa (R-13.3) | PHP 8.4 |
| `cli` | `bin/snippet-app` como proceso: códigos de salida, salidas y ficheros (R-7.6) | PHP 8.1 a 8.4 |
| `wordpress` | La sincronización y el guardado de bundles contra WordPress y Code Snippets 3.9.6 y 4.2.0 reales, en wp-env (§6) | wp-env |
| `infra` | Las puertas: cobertura, mutación, golden y trazabilidad de requisitos (R-13.4, R-16.4) | PHP 8.4 |

**Cobertura.** El 100 % de líneas y métodos se mide con PCOV, y el de ramas y
caminos con Xdebug y `--path-coverage`, en un job aparte. La cobertura es la
unión de las suites, también la de WordPress, medida dentro de wp-env. Además,
la suite `unit` sola tiene que cubrir `src/Build/`, `src/Manifest/` y
`src/Cli/`, para que nada de eso dependa de WordPress sin que se note. Los
umbrales los aplica
`scripts/coverage-gate.php` leyendo el informe de PHPUnit, nunca una opción de
configuración. No hay `@codeCoverageIgnore`: una rama inalcanzable se quita.

**Mutación.** Infection con `minMsi` y `minCoveredMsi` a 100 sobre todo
`src/` menos la clase que habla con WordPress y Code Snippets (R-6.11), que
Infection no puede ejecutar fuera de wp-env. Sus mutantes van con nombre, contra
la suite `wordpress`. Cada mutante
ignorado lleva al lado un comentario que explica por qué es equivalente. Para
no atar el kit a una versión de Infection de 2024, Infection va aislado en
`tools/infection/composer.json` y se ejecuta con PHP 8.4. El kit usa PHPUnit
10.5, que funciona con PHP 8.1 y que Infection admite (pregunta abierta 5).

**Mutantes con nombre.** Infection aplica operadores genéricos y no sabe que
quitar la guarda `<PREFIJO>_BUNDLE_LOADED` es el fallo más caro del
empaquetador. `scripts/mutation.php` aplica sustituciones exactas, cada una con
el nombre de la propiedad que rompe y los tests que deben detectarla, y exige al
menos una por módulo de `src/` (R-13.2.2 y R-13.2.3).

**Puertas probadas.** `tests/Infra/` alimenta cada puerta con un caso que debe
rechazar: un informe al 99,9 %, un mutante que sobrevive o un bundle golden
alterado. Si la puerta lo deja pasar, el test falla.

**Análisis estático.** PHPStan al nivel `max` sin baseline, PHPCS con WPCS 3 y
PHPMD, como en los aplicativos.

## Consecuencias

### Positivas

- Un PR del kit que cambia el comportamiento sin cambiar un test no pasa: o un
  mutante sobrevive o una línea queda sin cubrir.
- Los fallos que hoy solo se ven en producción (G-01 a G-14) tienen un test que
  los reproduce.
- Las puertas no se pueden aflojar sin tocar un fichero versionado, y ese
  cambio se revisa.

### Negativas

- Escribir código en el kit cuesta más: cada rama necesita su test y cada
  mutante su aserción.
- La CI tarda más. La mutación y la cobertura de caminos son los jobs más
  lentos, y corren en paralelo con el resto.
- Con varios `if` independientes en una función, el número de caminos crece
  rápido y algunos pueden ser imposibles. La respuesta es refactorizar, lo que
  puede forzar funciones más pequeñas de lo natural (pregunta abierta 11).
- Infection corre con una versión de PHP distinta de la mínima. Un mutante que
  solo se comporte distinto en PHP 8.1 no se detectaría. Lo cubren la matriz de
  PHP 8.1 a 8.4 y las pruebas golden.

### Neutras

- Los aplicativos no heredan este listón: el kit les da presets de calidad,
  pero sus umbrales los deciden ellos.

## Adenda — 2026-12-08: PHP 8.3 como mínimo

La [ADR-0006](ADR-0006-php-8-3-como-minimo.md) sube el mínimo del kit a PHP 8.3,
y eso cambia tres piezas de esta decisión sin tocar el listón:

- **Herramientas.** PHPUnit 12 e Infection 0.35 van juntos en `require-dev`.
  Desaparecen `tools/infection/` y la pregunta abierta 5.
- **Versiones.** Las suites `unit`, `golden` y `cli` corren de 8.3 a 8.6.
  `property`, `infra`, la cobertura y la mutación corren con 8.3, el mínimo.
  La consecuencia negativa cambia de lado: un mutante o una rama que solo se
  comporte distinto en 8.4 o posterior no se detectaría. Lo cubren la matriz y
  las pruebas golden.
- **La suite `wordpress`.** Corre dentro de wp-env con el PHPUnit 12 del kit y
  arranca WordPress con `wp-load.php`, sin `WP_UnitTestCase`. Los cinco
  aplicativos usan la biblioteca de tests de WordPress con PHPUnit `^9`
  (`require-dev` de su `composer.json`), y `phpcov merge` solo une informes de
  la misma versión de php-code-coverage (R-13.1.3).

*Asistencia de IA: Claude Code (claude-opus-5-5).*

## Adenda — 2026-12-08: caminos que Xdebug no puede marcar

Al llevar `src/Manifest/` al 100 % de caminos aparecieron caminos que ningún
test recorre aunque el código no tenga ramas muertas. Con Xdebug 3.5.3, en PHP
8.3.37 y 8.4.28, esta función se queda en 2 de 3 caminos aunque se llame con
`[]`, `[1]` y `[1, 2]`:

```php
function plain( array $a ): int {
	$n = 0;
	foreach ( $a as $x ) {
		$n += $x;
	}
	return $n;
}
```

La misma suma escrita con `while`, con `for` o con `array_map` llega a todos sus
caminos con esas tres llamadas, y un `for` con un `if` dentro también (3 de 3).
Un `match` sin `default` suma otro camino, el del `UnhandledMatchError`, al que
solo llega un valor que el tipo del parámetro ya prohíbe.

Por eso, en `src/`:

- no hay `foreach`. Se recorre con `array_map`, `array_filter` o
  `array_merge(...)`, y con `for` o `while` cuando el recorrido lleva estado o
  mira hacia delante, como al leer tokens: `array_reduce` copiaría el
  acumulador en cada paso;
- cada `match` acaba en `default`, que se queda con el último caso, y el
  docblock de la función dice cuál es.

No hace falta una regla nueva, porque un `foreach` en `src/` ya hace fallar la
puerta de caminos. `scripts/` y `tests/` siguen igual: esa puerta solo mira
`src/`.

Los contras son reales. Un `array_merge(...array_map(...))` se lee peor que un
`foreach`. Y el `default` quita una red: si alguien añade una palabra clave al
validador y olvida su brazo en el `match`, la función la trata como el último
caso en vez de lanzar un error. Lo detecta el corpus de manifiestos solo si tiene
un caso para esa palabra, y `SchemaKeywordsTest` obliga a que el esquema la use.

*Asistencia de IA: Claude Code (claude-opus-5-5).*
