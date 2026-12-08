---
id: ADR-0004
title: "Un solo empaquetador con la unión de los arreglos de los cinco"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: [ADR-0001, ADR-0003, ADR-0005, ADR-0006]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0004: Un solo empaquetador con la unión de los arreglos de los cinco

## Estado

Propuesta

## Contexto

Los cinco aplicativos tienen su propio `build/pack-snippet.php`. Comparten una
base (C-01 a C-10 del [inventario](../inventario-empaquetadores.md)), pero cada
uno ha ido incorporando arreglos que los demás no tienen (D-01 a D-08), y hay
casos que no cubre ninguno (G-01 a G-14). Todos se han reproducido con un
fragmento mínimo y `php -l`.

Casi todos los arreglos responden al validador que Code Snippets pasa al
guardar un snippet, leído en las versiones 3.9.6 y 4.2.0 (inventario, «El
validador de Code Snippets»). El validador tokeniza sin `TOKEN_PARSE`, solo mira
`class` y `function`, cuenta llaves de un carácter para saltarse los cuerpos de
las clases y, desde la 4.x, compara los nombres cualificados con lo ya
declarado. Lo que PHP acepta y el validador rechaza no se ve hasta que
alguien guarda el snippet en producción.

Los cinco bundles versionados se reproducen byte a byte con su empaquetador, de
modo que son una referencia fiable para comparar.

## Problema

Con un solo empaquetador para los cinco, ¿qué hace ante cada diferencia y cada
hueco del inventario, y cómo se comprueba que no rompe lo que hoy funciona?

## Factores de decisión

- **Que el snippet se pueda guardar.** Todo bundle tiene que pasar el
  validador de 3.9.6 y de 4.2.0, tanto en la primera activación como al volver
  a guardarlo activo.
- **No cambiar el significado del código.** Quitar comentarios o espacios nunca
  puede alterar tokens, cadenas ni HTML.
- **Mejor un error al construir que uno al desplegar.** Lo que se pueda
  detectar en el empaquetador se detecta ahí, con fichero y línea.
- **Diferencias pequeñas y explicadas** frente a los bundles actuales. Cada
  línea distinta tiene que pertenecer a un arreglo de este documento.
- **Sin opciones de compatibilidad.** Una opción para cada comportamiento
  antiguo devuelve cinco empaquetadores dentro de uno.

## Alternativas consideradas

### Opción 1: el empaquetador de un aplicativo, tal cual

El de formación es el más completo (guardas con el tokenizador, rechazo de
interpolaciones, assets opcionales). Pero deja sin cubrir G-01 a G-14, y su
limpieza de espacios toca las cadenas (D-03).

### Opción 2: la unión de los arreglos, con opciones por aplicativo

Cada diferencia queda como una opción del manifiesto, con el valor que hoy usa
cada uno. Los bundles no cambiarían, pero eventos y el privado seguirían sin
guardas, y habría cinco combinaciones que probar.

### Opción 3: la unión de los arreglos, sin opciones

Un solo comportamiento, el más estricto de cada diferencia, más el arreglo de
cada hueco. Los bundles cambian en lo que el inventario ha medido.

## Decisión

Haremos la opción 3. El orden de las transformaciones es fijo:

1. Leer cada unidad, tokenizarla con `TOKEN_PARSE` y validarla (R-4.1).
2. Reescribir el namespace del kit (ADR-0003).
3. Poner las guardas por declaración, ya con el nombre definitivo.
4. Concatenar las unidades con su marcador.
5. Poner `ABSPATH` y la guarda del bundle tras el primer `namespace`.
6. Añadir los assets.
7. Quitar los comentarios.
8. Poner cabecera y pie.
9. Comprobar las postcondiciones (R-4.5.4).
10. Pasar `php -l` y, solo si todo ha ido bien, escribir.

Qué se hace con cada punto del inventario:

| ID | Decisión |
|---|---|
| C-01 a C-08 | Se conservan. Lo que cambia de cada uno está en las filas de abajo. |
| C-09 | `php -l` se pasa **antes** de escribir, sobre un fichero temporal (G-13). |
| C-10 | Errores en `STDERR` con `ruta:línea:`, todos a la vez y en castellano (R-2.5). |
| D-01 | Guarda `class_exists( '…', false )` en **toda** clase con nombre, a cualquier profundidad, hecha con el tokenizador. Los atributos quedan dentro (G-05) y se cubren las clases anidadas (G-06). Se descarta la expresión regular de procedimientos, que exige una clase `final` por fichero y en columna 0. |
| D-02 | Se rechazan `{$x}` y `${x}` en todas las unidades, con fichero y línea. Sin opción para desactivarlo. |
| D-03 | Al quitar un comentario solo se quitan los espacios y tabuladores del `T_WHITESPACE` inmediatamente anterior. Desaparece la expresión regular global, que también tocaba cadenas y heredoc. |
| D-04 | Guarda con 4 + 3 líneas de comentario, como eventos, procedimientos y el privado. Solo afecta a la numeración de líneas. |
| D-05 | Un directorio de assets que no existe cuenta como vacío, y sin assets no se escribe la llamada (comportamiento de formación). |
| D-06 | Tipo de bundle `html`, con el comportamiento de `pack-help.php` de formación (R-4.6.2). |
| D-07 | Fuera de 1.x. El aplicativo privado conserva su script y redefine su objetivo de `make`. |
| D-08 | La limpieza de comentarios es una clase de `src/Build/` con pruebas propias, no una función dentro del script. |
| G-01 | Si quitar un comentario sin saltos de línea dejara juntos dos caracteres que no son espacio, se pone un espacio entre ellos, salvo delante de `?>`. Cubre `new/**/Foo` y `new /* c */Foo`, y no cambia ninguna cifra medida. |
| G-02 | Nunca se toca el espacio que forma parte de un `T_OPEN_TAG`. |
| G-03 | Un `?>` final seguido solo de espacio se quita; seguido de cualquier otra cosa, es un error. |
| G-04 | Un BOM es un error en `ruta:1`. |
| G-05, G-06 | Cubiertos por D-01. |
| G-07 | Guarda `function_exists( '…' )` en toda función con nombre que no sea un método. |
| G-08 | Error si una `interface`, `trait` o `enum` declara métodos. No hay ninguna en los cinco. Emular el validador para aceptar las que no chocan sería más código para un caso que nadie usa. |
| G-09 | Error ante `use function` y ante una clase anónima que extiende o implementa un nombre sin cualificar. |
| G-10 | Todo el empaquetador tokeniza con `TOKEN_PARSE`, y un test lo exige (R-4.1.2). |
| G-11 | Error si una unidad no vacía no declara `namespace`, y también si lo declara con llaves: el pie y la llamada de los assets quedarían fuera de todo namespace. Ningún aplicativo usa llaves. |
| G-12 | Error ante `declare(...)` y `__halt_compiler()`. |
| G-13 | Cubierto por C-09. |
| G-14 | `php -l` del bundle con PHP 8.1 en la CI del kit y en `app-ci.yml` (R-2.1.2, R-10.2). |

**Cómo se comprueba que no rompe nada.** Las pruebas golden comparan, para cada
aplicativo público, el bundle que genera el kit con el bundle versionado en un
commit fijo. Cada diferencia está declarada en `expected.diff` con el ID de esta
tabla que la justifica, y el test comprueba que el bloque es de esa clase
(R-4.7.1). Las diferencias esperadas son las medidas en el inventario: 528
líneas en eventos, 53 en formación, 3 en psicología y 92 en procedimientos. Las
interpolaciones de eventos (6) y procedimientos (7) se declaran como
diagnósticos esperados hasta que cada aplicativo las quite.

## Consecuencias

### Positivas

- Los cinco reciben todos los arreglos, y los dos que no tenían guardas dejan
  de depender de que nadie vuelva a guardar el snippet en Code Snippets 4.
- Los huecos G-01 a G-14 se convierten en errores con fichero y línea, o en
  transformaciones que no cambian el significado.
- Una sola implementación que probar, y probada contra los bundles de
  producción.

### Negativas

- Eventos, procedimientos y el privado no pueden generar su bundle con el kit
  hasta que quiten sus interpolaciones: 6, 7 y 4 casos.
- Todos los bundles cambian y hay que volver a desplegarlos enteros. En
  eventos el `diff` tiene 299 bloques, casi todos de espacios, lo que hace
  pesada la revisión del primer despliegue.
- Las guardas por clase añaden dos líneas por clase al bundle.
- Prohibir `interface`, `trait` y `enum` con métodos, `use function` y
  `declare` limita lo que se puede escribir en los aplicativos. Hoy no se usa
  ninguno, y el día que haga falta se revisa con una ADR.

### Neutras

- Los números de línea del bundle siguen correspondiendo a los de las unidades,
  desplazados, porque los comentarios dejan sus saltos de línea.
- El empaquetador de la librería de terceros del aplicativo privado no cambia.

## Adenda — 2026-12-08: `php -l` con la versión del manifiesto

G-14 se resuelve pasando `php -l` a cada bundle con la versión `php` que
declara el manifiesto, que es 8.3 o posterior
([ADR-0006](ADR-0006-php-8-3-como-minimo.md), R-3.5, R-10.2). La CI del kit lo
hace con 8.3 (R-2.1.2).

*Asistencia de IA: Claude Code (claude-opus-5-5).*
