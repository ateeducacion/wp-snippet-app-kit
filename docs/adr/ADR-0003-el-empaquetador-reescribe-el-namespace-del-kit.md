---
id: ADR-0003
title: "El empaquetador reescribe el namespace del kit al de cada aplicativo"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: [ADR-0001, ADR-0004]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0003: El empaquetador reescribe el namespace del kit al de cada aplicativo

## Estado

Propuesta

## Contexto

En 1.x el kit no lleva código que se ejecute en producción (ADR-0001). Pero los
aplicativos repiten piezas de ejecución que algún día pueden compartirse, y
cuando eso pase, el código del kit tendrá que viajar **dentro** de cada bundle,
porque en producción no hay Composer.

Un mismo sitio de WordPress puede tener activos los bundles de varios
aplicativos, cada uno compilado con una versión distinta del kit. Si los dos
declaran `SnippetAppKit\Algo`, el que carga primero gana. Con las guardas
`class_exists()` (ADR-0004) no hay error fatal, pero el segundo aplicativo
ejecuta la clase del primero, de otra versión, sin que nada lo avise. Sin
guardas, el error es fatal.

Es el problema que resuelven PHP-Scoper y Strauss en los plugins, pero el
encargo los excluye. Los dos necesitan además un `vendor/` y un autoload que el
bundle no tiene.

## Problema

¿Cómo puede el código de ejecución del kit ir dentro de varios bundles en el
mismo sitio sin que choquen?

## Factores de decisión

- Sin dependencias nuevas, sin PHP-Scoper ni Strauss.
- La reescritura tiene que ser exacta. Un nombre sin reescribir es un fallo
  silencioso, no un error.
- Lo que no se pueda reescribir con seguridad tiene que estar prohibido en el
  código del kit y comprobado por un test.
- Hoy no hay código que reescribir: lo que se construya no puede complicar el
  empaquetador para nada.

## Alternativas consideradas

### Opción 1: no reescribir y compartir un único namespace con guardas

Todos los bundles declaran `SnippetAppKit\…` y gana el primero. Funciona
mientras todos los aplicativos de un sitio usen exactamente la misma versión
del kit, y nadie puede asegurarlo.

### Opción 2: namespace versionado (`SnippetAppKit\V1_2_3\…`)

Evita el choque entre versiones, pero dos aplicativos con la misma versión
siguen compartiendo clases y estado estático. Además, el código del kit tendría
que escribir la versión en cada nombre.

### Opción 3: reescribir `SnippetAppKit\…` a `<Ns>\Kit\…` con el tokenizador

Cada aplicativo recibe su propia copia, en su propio namespace. Basta un
recorrido de `token_get_all()` sobre nombres y algunos literales.

### Opción 4: aplazar la reescritura hasta que haya código de ejecución

Menos código hoy. Pero el empaquetador, sus pruebas golden y la forma de
`src/Runtime/` se diseñarían sin contar con ella, y añadirla después tocaría
todo eso a la vez.

## Decisión

Haremos la opción 3. Si en la revisión se prefiere la 4, esta ADR pasa a
`Rechazada` y el hito 5 de `REQUIREMENTS.md` se aplaza (pregunta abierta 3).

**Qué se reescribe.** Todo nombre cuyo primer segmento sea `SnippetAppKit`, sin
distinguir mayúsculas. Cubre:

- los tokens `T_NAME_QUALIFIED` y `T_NAME_FULLY_QUALIFIED`;
- el `T_STRING` `SnippetAppKit` cuando es un nombre, como el prefijo de un `use`
  agrupado (`use SnippetAppKit\{A, B};`);
- las declaraciones `namespace`, los `use`, los atributos, los tipos,
  `instanceof`, `catch`, `new`, las llamadas estáticas y `::class`;
- los literales de cadena cuyo contenido **completo** es un nombre del kit, con
  o sin `\` inicial y con un `::método` opcional: `'SnippetAppKit\Foo'`,
  `"\\SnippetAppKit\\Foo"`, `'SnippetAppKit\Foo::bar'`. Son los que se usan en
  `class_exists()` y en los callables de cadena.

**Qué no se reescribe.** Los comentarios (el empaquetador los quita después);
los nombres parecidos (`SnippetAppKitX\…`, `Foo\SnippetAppKit\…`); las
variables, propiedades y métodos que se llamen así; las cadenas que solo
contienen un nombre como parte de un texto; los heredoc y nowdoc; y los nombres
relativos (`namespace\Foo`), que ya se resuelven contra el namespace
reescrito.

**Qué no se puede detectar,** y por tanto está prohibido en `src/Runtime/`:

- nombres construidos al ejecutar: `'SnippetAppKit\\' . $name`,
  `sprintf( '%s\Foo', … )`, `"SnippetAppKit\\$name"`;
- nombres en datos: JSON, opciones guardadas o metadatos serializados;
- la reflexión sobre el namespace, como comparar `__NAMESPACE__` con un
  literal.

`tests/Infra/SourcePolicyTest.php` exige que toda cadena de `src/Runtime/` que
contenga `SnippetAppKit` sea un nombre completo (R-5.5).

**Cómo se garantiza.** La reescritura va antes que las guardas por declaración,
para que la guarda lleve el nombre definitivo. Tras ensamblar, una
postcondición falla con código 3 si queda algún nombre o literal del kit sin
reescribir (R-5.7). `<Ns>\Kit` queda reservado: si un aplicativo declara algo
en ese namespace, es un error (R-5.8).

## Consecuencias

### Positivas

- Varios aplicativos en el mismo sitio, cada uno con su versión del kit, sin
  compartir clases ni estado.
- El código de ejecución del kit se escribe con nombres normales
  (`SnippetAppKit\…`) y se prueba como cualquier otra biblioteca.
- La reescritura es un paso del empaquetador, sin herramientas ni `vendor/`.

### Negativas

- En 1.x no hay código real que la use. Solo la ejercitan las fixtures y las
  pruebas de propiedades, y no tendrá un uso real hasta que exista
  `src/Runtime/`.
- Prohíbe construcciones normales de PHP en `src/Runtime/` (nombres dinámicos),
  y quien escriba ahí tiene que conocer la regla. El test de política la hace
  cumplir, pero no la explica.
- Los mensajes de error y las trazas de producción muestran `<Ns>\Kit\Foo`, no
  `SnippetAppKit\Foo`.

### Neutras

- Si algún día el kit se distribuyera de otra forma, la reescritura se
  desactivaría sin tocar el código de ejecución.
