---
id: ADR-0018
title: "El empaquetador lee load-order.php como lista literal, sin ejecutarlo"
status: Propuesta
date: 2026-12-13
related:
  issues: [33]
  prs: [32]
  adrs: [ADR-0004, ADR-0010, ADR-0011]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0018: El empaquetador lee load-order.php como lista literal, sin ejecutarlo

## Estado

Propuesta. Necesita la aprobación explícita de quien mantiene el kit antes
de mezclarse y antes de implementarla (issue #33).

## Contexto

`LoadOrder::read()` obtiene las unidades de un bundle haciendo `require` del
`load-order.php` del aplicativo (`src/Build/LoadOrder.php`, método `load()`,
en `e170764`). Es decir, el empaquetador ejecuta código del aplicativo al
construir solo para conseguir una lista de rutas. Ya tokeniza el mismo
fichero con `Tokens::parse()` para dar la línea de cada entrada (método
`line()`): el tokenizador está en el camino, pero solo para los mensajes.

R-4.1.1 solo pide una lista de rutas relativas a `source`. Ejecutar el
fichero da más de lo que pide:

- **Determinismo (R-2.4).** `src/Build/` no lee reloj, azar, locale ni
  entorno, pero un `load-order.php` puede hacer cualquiera de las cuatro cosas
  y el empaquetador lo aceptaría.
- **Efectos.** El `require` corre en el proceso de la CLI: un `exit`, una
  salida por pantalla o una función declarada en el fichero cambian lo que
  hace `snippet-app bundle`. El PR #32 confina la ruta del fichero al
  proyecto, pero no lo que hace al ejecutarse.
- **Diagnósticos.** Si una entrada se construye en tiempo de ejecución, no
  tiene línea propia y el mensaje cae en la línea 1
  (`tests/Unit/Build/LoadOrderTest.php`, `test_entry_without_literal`).

### Qué escriben hoy los aplicativos

Las seis copias versionadas en el kit son listas literales. Medido con
`PhpToken::tokenize(..., TOKEN_PARSE)`, quitando espacios y comentarios, los
únicos tokens de cada fichero son `T_RETURN T_ARRAY ( T_CONSTANT_ENCAPSED_STRING , ) ;`,
todas las cadenas con comillas simples y con coma final:

| Fichero | Origen | Entradas |
|---|---|---|
| `tests/fixtures/consumers/eventos/src/Evt/load-order.php` | `ateeducacion/wp-eventos` `8912227` | 71 |
| `tests/fixtures/consumers/formacion/src/Fmc/load-order.php` | `ateeducacion/wp-formacion` `5f7529a` | 31 |
| `tests/fixtures/consumers/procedimientos/src/Prc/load-order.php` | `ateeducacion/wp-procedimientos` `7ed046b` | 92 |
| `tests/fixtures/consumers/psicologia-educativa/src/Pse/load-order.php` | `ateeducacion/wp-psicologia-educativa` `bf0c12a` | 14 |
| `tests/fixtures/apps/eje/src/Eje/load-order.php` | el kit | 5 |
| `tests/fixtures/apps/ci/src/Aci/load-order.php` | el kit | 1 |

Ninguno usa `__DIR__`, constantes, concatenación, condiciones, `[...]` ni
comillas dobles. Del aplicativo privado el kit no tiene copia: no se sabe
cómo está escrito el suyo.

El fichero tiene un segundo lector que no es el kit: el `bootstrap.php` de
cada aplicativo lo carga con `require __DIR__ . '/load-order.php'` para los
tests y el entorno de desarrollo (línea 18 del `bootstrap.php` de los cuatro
públicos; línea 8 en los de `eje` y `ci`). El docblock de cada
`load-order.php` lo llama «única fuente de verdad» del orden.

Ninguna etiqueta del kit está publicada todavía (`git ls-remote --tags origin`
no devuelve nada el 2026-12-13), aunque `CHANGELOG.md` ya tiene la entrada
`1.0.0`. R-15.3 dice que es versión mayor todo cambio que obligue a tocar un
aplicativo.

## Problema

¿Cómo obtiene el empaquetador la lista de unidades sin ejecutar código del
aplicativo, y qué hace un aplicativo cuyo `load-order.php` no sea literal?

## Factores de decisión

- **No ejecutar código del aplicativo al construir.**
- **No tocar los aplicativos.** El kit no los modifica (AGENTS.md); cada uno
  adopta los cambios en su propio PR, y las copias de `tests/fixtures/consumers/`
  solo se refrescan con `update-consumers.php` (R-4.7.2).
- **Una sola fuente del orden**, que siga sirviendo al `bootstrap.php` de
  cada aplicativo.
- **Diagnósticos con `ruta:línea`** (R-2.5.1) para cada entrada mal escrita.
- **Sin opciones de compatibilidad** (factor de la ADR-0004).
- **Poco código nuevo**, que tiene que pasar las puertas de cobertura y
  mutación (ADR-0017).

## Alternativas consideradas

### Opción 1: JSON (`load-order.json` o una clave de `snippet-app.json`)

La lista pasa a un fichero JSON o a una clave del manifiesto, que se lee con
`json_decode()`.

- **Pros.** Es un formato de datos: no hay nada que ejecutar ni gramática que
  mantener. Con una clave en `snippet-app.json` lo valida el esquema y el
  editor (`"$schema"`), y los diagnósticos ya tienen forma:
  `snippet-app.json:/puntero/json: mensaje` (R-2.5.1, `Diagnostic::pointer()`).
- **Contras.** Obliga a tocar todos los aplicativos: su `bootstrap.php` deja
  de poder hacer `require` y tiene que leer y decodificar JSON, o mantener
  dos copias del orden, una para el kit y otra para los tests, que se
  desincronizan. Es versión mayor (R-15.3) si se quita `load-order.php`, y con
  una clave nueva en el esquema hay que tocar `schema/`, el validador y el
  corpus de manifiestos. Un `load-order.json` aparte no tiene puntero de
  manifiesto ni línea: haría falta una tercera forma de diagnóstico o
  calcular líneas de JSON a mano, porque `json_decode()` no las da. Mientras
  un aplicativo no migre, su copia golden seguiría con `load-order.php` y el
  job `consumers` fallaría (ADR-0010).

### Opción 2: lista literal leída con el tokenizador

`load-order.php` sigue siendo el mismo fichero PHP, pero el empaquetador no lo
ejecuta: lo tokeniza con `PhpToken::tokenize()` y `TOKEN_PARSE`, ya hecho en
`Tokens::parse()`, y acepta solo esta forma, ignorando espacios y
comentarios:

```
<?php return array( 'ruta', 'ruta', ... [,] );
<?php return [ 'ruta', 'ruta', ... [,] ];
```

Cada entrada es un `T_CONSTANT_ENCAPSED_STRING`. Cualquier otro token
(`__DIR__`, una constante, `.`, una llamada, una clave `=>`, una
interpolación) es un diagnóstico con su línea: «`load-order.php` tiene que
ser una lista literal; aquí hay `<token>`».

- **Pros.** Los seis ficheros conocidos ya cumplen: ningún aplicativo público
  tiene que cambiar nada, y su `bootstrap.php` sigue haciendo `require` del
  mismo fichero. Cada entrada tiene su línea, también las que hoy caen en la
  línea 1. Sigue habiendo una sola fuente del orden. No cambia `schema/` ni
  el manifiesto. Se quitan `load()`, el `try` y el `require`, y el
  tokenizador y el cálculo de líneas ya están en `LoadOrder`.
- **Contras.** El kit mantiene una gramática propia, pequeña pero suya, y la
  tiene que probar entera: cada token rechazado es un mutante posible.
  Decodificar una cadena PHP no es trivial: con comillas simples solo hay
  `\\` y `\'`, pero las dobles admiten `\n`, `\x41`, `\u{...}` y más, y
  reproducir eso es código que nadie usa hoy. La regla tiene que decir qué
  pasa con ellas. Un aplicativo con un `load-order.php` no literal (quizá el
  privado) deja de construir hasta que lo reescriba. El fichero sigue
  pareciendo PHP, y nada impide a quien lo edita añadir lógica que solo
  descubrirá al construir.

### Opción 3: aceptar los dos durante una ventana

Se prueba primero la lista literal; si no lo es, se ejecuta como hasta ahora y
se avisa de que en la próxima mayor dejará de funcionar.

- **Pros.** Nadie se rompe el día que se publica.
- **Contras.** El kit no tiene avisos: un diagnóstico es un error, y con
  cualquiera la CLI no escribe nada (R-2.5). Haría falta un canal nuevo de
  avisos que no rompan, que hoy no existe ni está en los requisitos. Mientras
  dure la ventana se sigue ejecutando código del aplicativo, que es lo que
  la issue quiere quitar, y hay dos caminos que probar al 100 %. Es la clase
  de opción de compatibilidad que descarta la ADR-0004.

## Decisión

Haremos la opción 2: el empaquetador lee `load-order.php` como lista literal
con el tokenizador y no lo ejecuta nunca. La forma aceptada es la de arriba,
con `array(...)` o `[...]`, coma final opcional, y cadenas entre comillas
simples, o dobles sin `\` (una doble con `\` es un diagnóstico que pide
comillas simples). Lo que no encaje es un diagnóstico con `ruta:línea` del
primer token que sobra.

Sin ventana ni aviso (opción 3 descartada). La migración es esta:

- **Si entra antes de publicar `v1.0.0`**, que es lo propuesto, no hay cambio
  de versión que gestionar: `1.0.0` sale ya con la regla. Va en la entrada
  `1.0.0` de `CHANGELOG.md`, en «Añadido», junto al empaquetador.
- **Si `v1.0.0` se publica antes**, la regla obliga a tocar un aplicativo con
  un fichero no literal, así que es versión mayor (R-15.3): `2.0.0`, con su
  entrada en «Cambiado».
- **Para un aplicativo**, en los dos casos: si `snippet-app bundle` da el
  diagnóstico, se escribe la lista con sus rutas literales, en el mismo
  orden; su `bootstrap.php` no cambia. `docs/MIGRATION.md` lo explicará en el
  PR que lo implemente, con el mensaje exacto.

La implementación va en un PR aparte, después de este, con tests de una lista
literal (`array(...)` y `[...]`), de cada forma rechazada con su línea y de
los seis ficheros reales, y sin cambiar ningún bundle golden.

## Consecuencias

### Positivas

- El empaquetador no ejecuta código del aplicativo en ningún paso.
- Ningún aplicativo público tiene que tocar nada.
- Todas las entradas mal escritas tienen su línea.

### Negativas

- El kit mantiene una gramática propia y sus tests.
- Las comillas dobles con escapes se rechazan aunque PHP las acepte.
- Un aplicativo con un `load-order.php` no literal no construye hasta que lo
  reescriba, y el kit no puede comprobar de antemano el privado.

### Neutras

- `load-order.php` sigue siendo PHP válido: el `bootstrap.php` del aplicativo
  lo sigue ejecutando, fuera del kit.
- `schema/` y el manifiesto no cambian.
