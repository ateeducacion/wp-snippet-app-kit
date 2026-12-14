---
id: ADR-0017
title: "Umbrales de cobertura y mutación medidos, en vez del cien por cien en todo"
status: Aceptada
date: 2026-12-12
related:
  issues: [36]
  prs: [32, 41]
  adrs: [ADR-0005, ADR-0008, ADR-0016]
supersedes: [ADR-0005]
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0017: Umbrales de cobertura y mutación medidos, en vez del cien por cien en todo

## Estado

Aceptada. Aprobada por quien mantiene el kit y publicada en `main` con el
PR #41 (issue #36).

## Contexto

La [ADR-0005](ADR-0005-cobertura-y-mutacion-al-cien-por-cien.md) puso el
listón en el 100 % de líneas, métodos, ramas y caminos de `src/`, y en el
100 % de MSI. Mientras `src/` fue sobre todo código puro (el empaquetador y el
validador) el listón se cumplió: `main` en `f795af2` está al 100 % en todo.

El endurecimiento de la escritura en disco del PR #32 añadió lo que un
sistema de ficheros real puede hacer mal: un `rename()` que falla, un
`unlink()` que no borra, un `flock()` que no bloquea, un disco lleno a mitad
de una escritura. Ese manejo de errores es justo lo que pide AGENTS.md («no
quitar el manejo de errores para cumplir la cobertura»), y parte de él no se
puede provocar desde un test sin root, sin un disco lleno o sin meter en
`src/` una costura solo para los tests.

### Medidas

Medido con PHP 8.3.37, PCOV y Xdebug 3.5 en un contenedor,
`SNIPPET_APP_FUZZ_SEED=1`, con los mismos filtros de `ci.yml`, salvo «unión»,
que es lo que mide el job `verify` del CI, con la suite `wordpress` dentro
(ejecuciones 49025535015 y 49037105445). El MSI cuenta como muertos los
mutantes con error, error de sintaxis o fuera de tiempo, como Infection.
`682ac98` incluye los tests que mataron 22 mutantes de `src/Build/` que el PR
había dejado vivos: el listón de mutación sí encontró huecos reales en el
confinamiento de rutas.

| | `main` `f795af2` | PR #32 `8337d31` | PR #32 `682ac98` |
|---|---|---|---|
| Líneas, unión (CI) | 100 % | 1369/1381 (99,13 %) | 1396/1402 (99,57 %) |
| Métodos, unión (CI) | 100 % | 305/311 (98,07 %) | 312/315 (99,05 %) |
| Líneas, unit sin el adaptador | 1051/1051 | 1317/1329 (99,10 %) | 1344/1350 (99,56 %) |
| Ramas, unit sin el adaptador | 886/886 | 1204/1228 (98,05 %) | 1252/1275 (98,20 %) |
| Caminos, unit sin el adaptador | 509/509 | 623/793 (78,56 %) | 641/837 (76,58 %) |
| Mutantes generados | 2573 | 3088 | 3147 |
| Mutantes vivos (cubiertos) | 0 | 75 | 41 |
| MSI y Covered MSI | 100 % | 97,5 % | 98,70 % |
| Paso de Xdebug en CI (`verify`) | 233 s | — | 1005 s |
| Infection, local | 263 s | 346 s | 287 s |

En CI, el paso de Xdebug de `verify` en `main` tarda 233 s e Infection entre
129 y 226 s (ejecuciones 48976746071, 48665844889 y 48433479690).

Lo que dicen los números:

- **Los caminos no escalan.** En `682ac98` quedan 6 líneas sin cubrir y 196
  caminos sin recorrer. Cada condición independiente multiplica los caminos
  de su función: una con cuatro comprobaciones de error de disco tiene
  dieciséis, y la mayoría solo existen si fallan dos llamadas al sistema
  seguidas. El paso de Xdebug del CI pasó de 233 s a 1005 s (ejecución
  49037105445) con un 19 % más de código en `src/`.
- **Lo que queda sin cubrir es defensivo.** En el HEAD del PR, las líneas sin
  cubrir son el `flock()` que falla (`Lock`), el `unlink()` que falla al
  deshacer `init`, y en `Sync`, `tempnam()` que falla y `file_put_contents()`
  que lanza. Ninguna se provoca sin root o sin una costura en `src/`.
- **La forma del código ya paga el listón.** La adenda de la ADR-0005 prohíbe
  `foreach` y obliga a cerrar cada `match` con `default` porque Xdebug no
  puede marcar todos sus caminos. En `main` no hay ningún bucle `foreach` en
  `src/` y 33 de 37 `match` acaban en `default`; en el PR, 40 de 44, y 12
  bucles `for ( $i = 0; … )` que serían `foreach`. El docblock de
  `ManifestValidator` lo explica, y la propia adenda admite que
  `array_merge(...array_map(...))` se lee peor.

### Inyección de fallos

El PR #32 prueba la escritura a medias y el borrado que falla con
`tests/Support/FaultyStream.php`: un *stream wrapper* `faulty://` sobre el
disco real que, a petición del test, corta una escritura a la mitad o hace
fallar `unlink()` o `rename()`. No toca `src/`: `Disk` usa `fopen`, `fwrite`,
`unlink` y `rename`, que PHP pasa por el wrapper.

Su límite es el de PHP: `link()`, `realpath()`, `tempnam()` y `flock()` no
pasan por un wrapper de la misma forma, y `Files::confined()` resuelve rutas
reales. Para esas llamadas haría falta una costura en `src/` (un objeto de
sistema de ficheros inyectable), que es otra abstracción que mantener y que
el issue #37 quiere reducir, no ampliar.

## Problema

¿Qué listón protege de verdad lo que importa (que un bundle sea idéntico, que
no se pierdan datos al escribir, que no se salga del proyecto, que la
activación sea la correcta) sin obligar a deformar el código ni a quitar
manejo de errores?

## Factores de decisión

- **Lo crítico tiene tests de regresión con nombre**, no un porcentaje: los
  golden byte a byte (R-4.7), los mutantes con nombre (R-13.2.3), los tests de
  `Disk`, `Place`, `Files::confined()` y de la decisión de `Sync`.
- **El código puro sí puede estar al 100 %.** `src/Build/` y `src/Manifest/`
  no tocan el disco más que para leer y lo están hoy.
- **Un umbral en un porcentaje tiene que ser estricto en el total**, o deja
  entrar un módulo nuevo sin tests. Con 1400 líneas, un 2 % son 28.
- **Ninguna puerta se afloja en silencio** (AGENTS.md): cada mínimo vive en
  `ci.yml` o en `infection.json5`, y un test lo fija.

## Alternativas consideradas

### Opción 1: dejarlo como está

- **Pros:** el listón más alto, ya probado.
- **Contras:** el PR #32 no puede mezclarse sin quitar manejo de errores o sin
  una costura en `src/`; el código sigue sin `foreach`; los caminos y su
  tiempo de CI crecen con cada comprobación nueva.

### Opción 2: 100 % de líneas, métodos y mutación; caminos informativos

La del issue #36.

- **Pros:** retira la regla de `foreach` y de `default` sin bajar casi nada.
- **Contras:** no resuelve el PR #32: las líneas defensivas siguen sin
  cubrir, y el MSI al 100 % obliga a matar mutantes equivalentes del manejo
  de errores (quitar un `@`, cambiar `LOCK_EX`) o a ignorarlos uno a uno.

### Opción 3: la propuesta del issue, tal cual

98 % de líneas y de métodos, 95 % de ramas, caminos informativos, MSI ≥ 95 %
y Covered MSI ≥ 98 %, mutantes con nombre al 100 %, golden e integración
obligatorios, PHPStan `max`, PHPCS limpio, sin exclusiones generales.

- **Pros:** cabe el manejo de errores que no se puede provocar; quita la
  presión de forma de los caminos.
- **Contras:** un total del 98 % deja que el código puro, el más crítico,
  pierda tests sin que la puerta lo vea, mientras otra parte compense.

### Opción 4: la opción 3, con el código puro al 100 %

La opción 3, y además `src/Build/` y `src/Manifest/` al 100 % de líneas,
métodos y ramas con la suite `unit` sola.

- **Pros:** lo que genera los bundles no baja nada; el resto tiene el margen
  del manejo de errores; una línea más en `ci.yml`.
- **Contras:** dos listones que explicar en vez de uno.

## Decisión

Haremos la opción 4, si quien mantiene el kit la aprueba:

| Puerta | Ámbito | Mínimo |
|---|---|---|
| Líneas y métodos | `src/`, unión de suites (PCOV y Xdebug) | 98 % del total |
| Líneas y métodos | `src/Build`, `src/Manifest`, `src/Cli`, suite `unit` sola (R-2.3.3) | 98 % del total |
| Líneas, métodos y ramas | `src/Build`, `src/Manifest`, suite `unit` sola | 100 %, fichero a fichero |
| Ramas | `src/`, unión | 95 % del total |
| Caminos | `src/`, unión | se informa, no bloquea |
| MSI / Covered MSI | `src/` salvo el adaptador | 95 % / 98 % |
| Mutantes con nombre | `scripts/mutation.php` | todos muertos |
| Golden, `wordpress`, PHPStan `max`, PHPCS | — | sin cambios |

Lo que no cambia de la ADR-0005: los umbrales los aplica
`scripts/coverage-gate.php` leyendo el `.cov`, no una opción de
configuración; la puerta tiene tests que la hacen fallar; no hay
`@codeCoverageIgnore` ni `@infection-ignore-all`; cada `ignore` de
`infection.json5` lleva su motivo; la cobertura es la unión de las suites.

`scripts/coverage-gate.php` gana `--min=métrica:N`. Sin `--min`, una métrica
sigue al 100 % y fichero a fichero, como antes. Con él, se compara el total, y
por debajo del mínimo dice el total y cada fichero que falla; por encima,
sigue diciendo en el registro qué falta. `--min=paths:0` solo informa. El paso
de CI ejecuta las cuatro comprobaciones aunque falle una, para que el
registro tenga todas las cifras.

La regla de la adenda de la ADR-0005 (sin `foreach`, cada `match` con
`default`) deja de regir: existía por la puerta de caminos. Un `foreach` o un
`match` exhaustivo sin `default` vuelven a ser válidos donde se lean mejor; el
código que ya existe no se reescribe por esto.

La regla de la [ADR-0016](ADR-0016-una-closure-de-src-no-lleva-ramas.md) (una
closure no lleva ramas) se mantiene: protege la medida de ramas, que sigue
bloqueando, no la de caminos.

La inyección de fallos se queda en los tests, con wrappers de stream como
`FaultyStream`, sin costuras en `src/`.

## Consecuencias

### Positivas

- El PR #32 puede mezclarse sin quitar manejo de errores; el que no se puede
  provocar queda nombrado en el registro de CI, no escondido.
- El código vuelve a poder usar `foreach` y `match` exhaustivos.
- El coste de los caminos deja de bloquear; se sigue viendo.

### Negativas

- Un 2 % del total de líneas puede quedar sin tests sin que la puerta falle.
  Lo acotan el 100 % del código puro, el MSI, que cuenta los mutantes sin
  cubrir, y los tests de regresión con nombre. El registro de CI dice qué
  falta en cada ejecución, pero nadie lo lee si está en verde.
- Un 2 % de los mutantes cubiertos puede sobrevivir. Un mutante vivo en
  código crítico solo se detecta si un mutante con nombre o un test de
  regresión lo cubre.
- Infection no puede fijar un listón por directorio en una sola pasada; el
  código puro tiene el 100 % de cobertura, pero no un MSI propio.
- Los porcentajes pueden bajar poco a poco. Bajarlos más exige otra ADR, y
  `WorkflowPolicyTest` y `SourcePolicyTest` fijan los valores.

### Neutras

- El tiempo de CI no cambia: se ejecutan las mismas suites y herramientas.
- `tests/Xdebug`, que vigila lo que Xdebug cuenta, sigue igual.

## Plan de implementación

1. `scripts/coverage-gate.php` con `--min` y sus tests
   (`CoverageGateTest::test_minimums`, `test_script_minimums`).
2. `ci.yml` con las cuatro comprobaciones y `WorkflowPolicyTest` que las fija.
3. `infection.json5` con 95 / 98 y `SourcePolicyTest` que los fija.
4. R-13.1.1, R-13.1.2, R-13.1.5, R-13.2.1, R-13.4.1, R-2.1.2 y R-2.3.3 de
   `REQUIREMENTS.md`; la pregunta 11 queda resuelta.
5. `AGENTS.md`, `README.md` y el docblock de `ManifestValidator`.
6. La ADR-0005 pasa a `Sustituida`.

## Referencias

- Issue #36; PR #32.
- [ADR-0005](ADR-0005-cobertura-y-mutacion-al-cien-por-cien.md) y su adenda
  sobre los caminos que Xdebug no puede marcar.
- [ADR-0016](ADR-0016-una-closure-de-src-no-lleva-ramas.md).
- Ejecución de CI 49025535015 (PR #32, `8337d31`): la puerta de líneas falla
  en 1369/1381.

## Adenda: la cobertura de métodos se mide con PCOV

Aprobada por quien mantiene el kit el 2026-12-14 (opción A de la revisión
del PR #32). No cambia la decisión: aclara con qué driver se aplica cada
umbral.

El mínimo del 98 % de métodos se aplica al informe de PCOV
(`build/coverage/lines.cov`), no al de Xdebug. La razón está en
php-code-coverage: al calcular la cobertura de un método hace

```php
$method->coverage = $methodBranchCoverage > 0 ? $methodBranchCoverage : $methodLineCoverage;
```

Con PCOV no hay datos de ramas, así que un método cuenta como cubierto
cuando se ejecutaron todas sus líneas. Con Xdebug y `--path-coverage` sí los
hay, y el método solo cuenta si además se recorrieron todas sus ramas: es una
medida más estricta de lo mismo, no un defecto del código. En la ejecución del
PR #32 que motivó la adenda, PCOV daba 312/315 métodos (99,05 %) y Xdebug
306/315, con la diferencia en `src/Cli/Place.php` (10/14),
`src/Cli/Init.php` (6/8), `src/Cli/Lock.php` (2/3) y `src/Dev/Sync.php`
(18/20).

Por eso la puerta global de Xdebug comprueba líneas, ramas (95 %) y caminos
(informativo), y no métodos. La puerta de la suite `unit` sobre `src/Build/`
y `src/Manifest/` mantiene métodos al 100 % también con Xdebug: allí no hay
diferencia (188/188) y el código puro sigue sin margen. Ningún umbral
numérico baja: métodos sigue al 98 %, medido con PCOV, y ramas al 95 %.
