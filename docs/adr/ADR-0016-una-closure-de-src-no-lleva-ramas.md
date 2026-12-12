---
id: ADR-0016
title: "Una closure de src/ no lleva ramas: se extraen a un método con nombre"
status: Propuesta
date: 2026-12-12
related:
  issues: [15]
  prs: []
  adrs: [ADR-0005, ADR-0006]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "SubQ Savant 1.4 Free"
---

# ADR-0016: Una closure de src/ no lleva ramas: se extraen a un método con nombre

## Contexto

R-13.1.2 pide el 100 % de las ramas y los caminos de `src/`, medido con
Xdebug y `--path-coverage`, y la puerta es `scripts/coverage-gate.php` sobre el
informe `.cov` de PHPUnit (ADR-0005).

Xdebug llama a cada closure `Espacio\{closure:/ruta/Fichero.php:inicio-fin}`.
php-code-coverage 12.5.8 quita todo lo que va entre llaves al final de un
nombre de función (`vendor/phpunit/php-code-coverage/src/Data/RawCodeCoverageData.php`,
líneas 72 a 79): lo hace por la anotación que Xdebug pone a los métodos de los
traits, pero también se lleva la de las closures. Todas las closures de un
fichero quedan bajo la misma clave, `SnippetAppKit\Build\`, y cada una pisa a
la anterior. `src/Node/File.php` de php-code-coverage solo cuenta las ramas y
caminos de las funciones y métodos que encuentra su análisis estático, y esa
clave no es ninguno de los dos.

Por eso el informe guarda los datos de una sola closure por fichero, la
última, y la puerta no los mira: hoy da «Cobertura al 100 %» aunque en
`src/Build/Tokens.php`, línea 100, y en `src/Build/NamespaceRewriter.php`,
línea 181, haya ramas sin recorrer. Las líneas de las closures sí se cuentan;
lo que se pierde son las ramas y los caminos.

En `main` de php-code-coverage sigue igual (commit `cb177f7`, de septiembre de
2026, líneas 504 a 511 del mismo fichero), así que subir de versión no lo
arregla, y el kit está en PHPUnit 12 (ADR-0006).

## Problema

¿Cómo se cumple R-13.1.2 también en el código que va dentro de una closure,
sin depender de que lo arreglen aguas arriba?

## Factores de decisión

- **La puerta no puede ver lo que el informe no lleva.** Si el dato se pierde
  antes de escribir el `.cov`, ningún cambio en `coverage-gate.php` lo
  recupera.
- **El arreglo de verdad está aguas arriba**, en php-code-coverage, y no
  depende de este repositorio.
- **Infection ya muta el código de las closures** (MSI del 100 %), así que
  parte de lo que se pierde lo vigila otra puerta; pero no hay mutador para
  cada forma de rama.
- **El coste se paga una vez**: mover una rama a un método con nombre es
  mecánico y no cambia el comportamiento.

## Alternativas consideradas

### Opción 1: la rama va a un método con nombre, y una regla lo exige

Una closure de `src/` no lleva ramas: `if`, ternario, `??`, `&&`, `||`, `and`,
`or`, `xor`, `match`, bucles o `switch` se extraen a un método privado con
nombre, y la closure solo lo llama. `tests/Infra/SourcePolicyTest.php` lo
comprueba fichero a fichero con `tests/Support/Closures.php`.

- **Pros:** no depende de nadie; la puerta cuenta la rama como la de cualquier
  método; la regla impide que vuelva a escaparse; se puede hacer hoy.
- **Contras:** obliga a reescribir parte de `src/` (25 closures con ramas en 11
  ficheros) y añade una regla más que aprender.

### Opción 2: contar las closures en `scripts/coverage-gate.php`

- **Pros:** no toca `src/`.
- **Contras:** imposible con el informe de hoy: los datos se pierden en
  `RawCodeCoverageData` antes de que se escriba el `.cov`, y la clave colapsada
  no dice de qué closure son ni cuántas había.

### Opción 3: proponer el arreglo en php-code-coverage

Que solo quite la anotación de los traits y respete la de las closures.

- **Pros:** arregla la causa para todo el mundo.
- **Contras:** no depende de este repositorio, no hay plazo, y el kit está en
  PHPUnit 12, así que la versión arreglada tardaría en llegarle. Mientras
  tanto la puerta seguiría diciendo «100 %» sin medirlo.

### Opción 4: solo documentar la limitación

- **Pros:** coste cero.
- **Contras:** R-13.1.2 seguiría sin cumplirse en las closures y la puerta
  seguiría dando una falsa seguridad.

## Decisión

Haremos la opción 1: ninguna closure de `src/` lleva ramas. La rama se extrae
a un método privado con nombre, que la puerta sí cuenta, y
`tests/Infra/SourcePolicyTest.php` rechaza una closure con rama. A la vez se
propone la opción 3 aguas arriba (issue #15), sin que el kit dependa de ella.

## Consecuencias

### Positivas

- R-13.1.2 se cumple también en las closures, sin esperar a nadie.
- La regla se comprueba en la suite `infra`, que corre sin Xdebug, así que un
  descuido se ve antes de la puerta cara.
- Los métodos extraídos tienen nombre y se mutan y se leen como cualquier otro.

### Negativas

- `src/` gana métodos pequeños y algunos parámetros que antes capturaba la
  closure.
- La regla es una limitación conocida del ecosistema trasladada al estilo del
  código; el día que php-code-coverage lo arregle, se puede retirar.

### Neutras

- El comportamiento de los bundles no cambia: es un refactor sin cambio
  observable.
