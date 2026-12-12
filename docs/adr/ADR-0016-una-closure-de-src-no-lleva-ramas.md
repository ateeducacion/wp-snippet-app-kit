---
id: ADR-0016
title: "Una closure de src/ no lleva ramas: se extraen a un método con nombre"
status: Propuesta
date: 2026-12-12
related:
  issues: [15]
  prs: [31]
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
nombre de función (`src/Data/RawCodeCoverageData.php`, método
`processXdebugPathAndBranchCoverage()`): lo hace por la anotación que Xdebug
pone a los métodos de los traits (`Foo->bar{trait-method:…}`), pero también se
lleva la de las closures, porque la clave empieza por el namespace y no por
`{`. Todas las closures de un fichero quedan bajo la misma clave,
`SnippetAppKit\Build\`, y cada una pisa a la anterior. En el namespace global
las claves empiezan por `{closure:` y no se tocan, así que el fallo solo se ve
dentro de un namespace.

`src/Node/File.php` de php-code-coverage solo cuenta las ramas y caminos de las
funciones y métodos que encuentra su análisis estático, y esa clave no es
ninguno de los dos. Por eso el informe guarda los datos de una sola closure
por fichero, la última, y la puerta no los mira: daba «Cobertura al 100 %»
aunque en `src/Build/Tokens.php`, línea 100, y en
`src/Build/NamespaceRewriter.php`, línea 181, hubiera ramas sin recorrer. Las
líneas de las closures sí se cuentan; lo que se pierde son las ramas y los
caminos.

En `main` de php-code-coverage sigue igual (comprobado el 2026-12-12 en
`processXdebugPathAndBranchCoverage()`), así que subir de versión no lo
arregla, y el kit está en PHPUnit 12 (ADR-0006).

No toda construcción que parece una rama lo es para Xdebug. Medido con Xdebug
3.5.3 sobre PHP 8.3, con `XDEBUG_CC_BRANCH_CHECK`, sí hay rama en `if`,
`elseif`, ternario completo, `&&`, `||`, `and`, `or`, `match`, `switch`,
bucles y `try`/`catch`; no la hay en `??`, `?:`, `??=`, `?->`, `xor`,
`instanceof` ni `<=>`. La regla solo prohíbe lo que Xdebug cuenta.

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

Una closure de `src/` no lleva rama: `if`, ternario completo, `&&`, `||`,
`and`, `or`, `match`, `switch`, bucles y `try`/`catch` se extraen a un método
privado con nombre, y la closure solo lo llama.
`tests/Infra/SourcePolicyTest.php` lo comprueba fichero a fichero con
`tests/Support/Closures.php`, sobre el AST de `nikic/php-parser`.

- **Pros:** no depende de nadie; la puerta cuenta la rama como la de cualquier
  método; la regla impide que vuelva a escaparse; se puede hacer hoy.
- **Contras:** obliga a reescribir parte de `src/` y añade una regla más que
  aprender.

### Opción 2: contar las closures en `scripts/coverage-gate.php`

- **Pros:** no toca `src/`.
- **Contras:** no es posible con el informe `.cov` de hoy: los datos se
  pierden en `RawCodeCoverageData` antes de que se escriba. En teoría sí se
  podrían recoger de la API de Xdebug antes de su transformación (un driver o
  un informe propio), pero eso es más código que mantener y duplica lo que ya
  hace php-code-coverage.

### Opción 3: proponer el arreglo en php-code-coverage

Que solo quite la anotación de los traits y respete la de las closures. Es el
[issue #1437](https://github.com/sebastianbergmann/php-code-coverage/issues/1437).

- **Pros:** arregla la causa para todo el mundo.
- **Contras:** no depende de este repositorio, no hay plazo, y el kit está en
  PHPUnit 12, así que la versión arreglada tardaría en llegarle. Mientras
  tanto la puerta seguiría diciendo «100 %» sin medirlo. Y conservar las
  claves puede no bastar: hay que comprobar que el análisis estático y
  `Node\File` las incorporan a los contadores.

### Opción 4: solo documentar la limitación

- **Pros:** coste cero.
- **Contras:** R-13.1.2 seguiría sin cumplirse en las closures y la puerta
  seguiría dando una falsa seguridad.

## Decisión

Haremos la opción 1, como arreglo temporal: ninguna closure de `src/` lleva
ramas. La rama se extrae a un método privado con nombre, que la puerta sí
cuenta, y `tests/Infra/SourcePolicyTest.php` rechaza una closure con rama.

Es un workaround de una limitación de las herramientas de cobertura, no una
recomendación de estilo: una closure con condiciones es PHP perfectamente
válido. Se retira cuando las ramas y caminos de las closures se cuenten de
verdad en el informe, no solo cuando desaparezca la colisión de claves: la
prueba es que la suite `xdebug` (`phpunit.xdebug.xml.dist`) vea contada la rama
de una closure, no solo la del método con nombre. Entonces esta ADR se
sustituye y la regla desaparece.

La suite `xdebug` corre en un paso de CI con Xdebug cargado y comprueba dos
cosas contra datos reales de Xdebug: que la regla rechaza exactamente las
construcciones que Xdebug cuenta como rama, y que hoy la rama de un método con
nombre se cuenta mientras la de una closure se pierde. Si la segunda deja de
ser cierta, el test falla y pide retirar la regla.

## Consecuencias

### Positivas

- Las ramas que hoy se pierden dentro de closures de `src/` quedan cubiertas
  por la puerta, sin esperar a nadie.
- La regla se comprueba en la suite `infra`, que corre sin Xdebug, así que un
  descuido se ve antes de la puerta cara.
- Los métodos extraídos tienen nombre y se mutan y se leen como cualquier otro.

### Negativas

- `src/` gana métodos pequeños y algunos parámetros que antes capturaba la
  closure.
- La regla es una limitación conocida del ecosistema trasladada al estilo del
  código, y no mide nada de lo que Xdebug no cuenta (`??`, `?:`, `?->`, `xor`).
- Mientras #1437 siga abierto, la puerta no ve las ramas de closures fuera de
  `src/` (los tests).

### Neutras

- El comportamiento de los bundles no cambia: es un refactor sin cambio
  observable.
