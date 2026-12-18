# Requisitos de `ateeducacion/wp-snippet-app-kit`

Este fichero es el contrato del kit. Cada pull request se revisa contra él, y
cambiarlo es un pull request a este fichero que se revisa antes de que ningún
código dé por buena la respuesta.

Los verbos en mayúsculas siguen el RFC 2119: **DEBE** (MUST), **NO DEBE** (MUST
NOT), **DEBERÍA** (SHOULD), **NO DEBERÍA** (SHOULD NOT) y **PUEDE** (MAY), en plural cuando toca. Lo que
no lleva uno de ellos es contexto o definición. Cada
requisito tiene un identificador estable `R-x.y.z` y cita, tras *Prueba*, el
test que falla si se incumple.

Las pruebas citadas se comprueban en CI (R-16.4). Los hitos de la §17
terminaron con `tests/pending-requirements.list` vacío en `v1.0.0`.

El razonamiento de las decisiones está en las ADR de [`docs/adr/`](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/registro.md),
y los hechos de partida, en el [inventario de los empaquetadores](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/inventario-empaquetadores.md).

---

## 1. Propósito y alcance

**R-1.1** El kit **DEBE** sustituir el código de infraestructura que hoy está
copiado en cada aplicativo hermano: el empaquetador, la sincronización de
snippets, la línea de órdenes, los objetivos comunes de `make`, los presets de
calidad, el workflow de CI, las skills de agentes transversales y las
plantillas de un aplicativo nuevo
([ADR-0001](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0001-el-kit-sustituye-al-andamiaje-copiado.md)).
*Prueba:* revisión; cada pieza tiene sus propios requisitos en §3 a §12.

**R-1.2** El kit **DEBE** ser una dependencia de desarrollo de Composer y **NO
DEBE** ser un plugin de WordPress: ningún fichero lleva cabecera de plugin ni
`readme.txt`, y nada usa `register_activation_hook()` ni `plugins_url()`.
*Prueba:* `tests/Infra/SourcePolicyTest.php`.

**R-1.3** El kit **NO DEBE** contener nada de esto, y un pull request que lo
traiga se cierra sin revisar:

- código que se ejecute en producción extraído de los aplicativos (roles,
  chrome, assets, bloqueo de edición) mientras no haya una ADR que lo decida;
- el catálogo de centros o cualquier dato de un despliegue concreto;
- paquete de npm, servidor Node.js, PHP-Scoper, Strauss y Packagist;
- nada que convierta el kit en un plugin.

*Prueba:* `tests/Infra/SourcePolicyTest.php` (sin `package.json`, sin configuración de PHP-Scoper o Strauss, sin `src/Runtime/` en 1.x) y revisión.

---

## 2. Invariantes

### 2.1 Plataforma

**R-2.1.1** El kit **DEBE** funcionar con PHP 8.3 o posterior (ADR-0006).
`composer.json` **DEBE** declarar `"php": ">=8.3"` en `require` y fijar
`config.platform.php` en `8.3.0`.
*Prueba:* `tests/Infra/ComposerPolicyTest.php` y la matriz 8.3–8.6 de `ci.yml`.

**R-2.1.2** `src/` y `bin/` **NO DEBEN** usar sintaxis ni funciones posteriores
a PHP 8.3, y todo bundle que genere el kit **DEBE** pasar `php -l` con PHP 8.3,
el mínimo que confirma quien mantiene el kit para producción (pregunta 15).
*Prueba:* el job `matrix` de `ci.yml` con PHP 8.3, que pasa `php -l` y la suite
`unit`, que cubre `src/` (R-13.1), y el job `golden` de `ci.yml`, que corre en
la matriz de PHP 8.3 a 8.6.

### 2.2 Dependencias

**R-2.2.1** `require` **DEBE** contener solo `php` y extensiones
(`ext-tokenizer`, `ext-json`): el kit **NO DEBE** tener dependencias de
ejecución.
*Prueba:* `tests/Infra/ComposerPolicyTest.php`.

**R-2.2.2** Cada paquete de `require-dev` **DEBE** tener una entrada en
`docs/dependencias.md` que dice por qué lo existente no basta. Un paquete sin
entrada, o una entrada sin paquete, hace fallar el test.
*Prueba:* `tests/Infra/ComposerPolicyTest.php`.

### 2.3 Separación entre construcción, desarrollo y ejecución

**R-2.3.1** El código del kit **DEBE** repartirse así, cada directorio con su
namespace bajo `SnippetAppKit\`:

| Directorio | Qué | ¿Puede acabar en un bundle? |
|---|---|---|
| `src/Build/` | Empaquetador y reescritura de namespace | No |
| `src/Dev/` | Sincronización y comprobación en WordPress | No |
| `src/Manifest/` | Lectura y validación del manifiesto | No |
| `src/Cli/` | Línea de órdenes | No |
| `src/Runtime/` | Código para producción. **No existe en 1.x** (R-1.3) | Sí, reescrito (§5) |

*Prueba:* `tests/Infra/SourcePolicyTest.php` (cada fichero de `src/` declara el namespace de su directorio).

**R-2.3.2** Los ficheros de `src/Build/`, `src/Dev/`, `src/Manifest/` y
`src/Cli/` **NO DEBEN** acabar dentro de un bundle, y un bundle **NO DEBE**
nombrar esos namespaces. El empaquetador **DEBE** comprobarlo sobre cada bundle
antes de escribirlo (R-4.5.4).
*Prueba:* `tests/Unit/Build/RuntimeSeparationTest.php`; mutante con nombre
«código de desarrollo dentro del bundle» (R-13.2.3).

**R-2.3.3** `src/Build/`, `src/Manifest/` y `src/Cli/` **NO DEBEN** depender de
WordPress. La suite `unit` corre sin WordPress y **DEBE** cubrir por sí sola
esos directorios (R-13.1.5), así que un camino que necesitara WordPress
quedaría sin cubrir y la puerta fallaría.
*Prueba:* `tests/Infra/CoverageGateTest.php` y el job `verify` de `ci.yml`.

### 2.4 Determinismo

**R-2.4.1** Las mismas entradas **DEBEN** producir los mismos bytes con
independencia de la fecha, la zona horaria, el locale, el directorio de
trabajo, la ruta absoluta del proyecto, el orden en que el sistema de ficheros
enumera los ficheros y la versión de PHP entre 8.3 y 8.6.
*Prueba:* `tests/Unit/Build/DeterminismTest.php` (dos copias en rutas
distintas, ficheros creados en orden inverso, `TZ` y `LC_ALL` distintos en
subprocesos) y el job `golden` en la matriz de PHP.

**R-2.4.2** `src/Build/` y `src/Manifest/` **NO DEBEN** llamar a funciones de
reloj, azar ni entorno (`time`, `date`, `microtime`, `hrtime`, `rand`,
`mt_rand`, `random_*`, `uniqid`, `getcwd`, `getenv`, `setlocale`) y **DEBEN**
ordenar con comparación de bytes (`strcmp`).
*Prueba:* `tests/Infra/SourcePolicyTest.php`.

**R-2.4.3** Los ficheros que genera el kit **DEBEN** usar saltos de línea LF y
terminar en un salto de línea.
*Prueba:* `tests/Unit/Build/AssemblerTest.php`.

### 2.5 Errores

**R-2.5.1** Cada diagnóstico **DEBE** escribirse en `STDERR`, en castellano,
con la forma `ruta:línea: mensaje`. La ruta es relativa a la raíz del proyecto
y usa `/`. Los del manifiesto usan `snippet-app.json:/puntero/json: mensaje`.
*Prueba:* `tests/Unit/Cli/CliTest.php`, `tests/Cli/CliProcessTest.php`.

**R-2.5.2** Los códigos de salida **DEBEN** ser estos: `0` sin errores; `1`
problemas en la entrada del proyecto (manifiesto, fuentes, bundles
desactualizados, comprobaciones) o del entorno que impiden la operación (el
bloqueo del proyecto); `2` uso incorrecto (subcomando u opción
desconocidos, subcomando que necesita WordPress fuera de él); `3` error interno
(una postcondición de R-4.5.4 rota).
*Prueba:* `tests/Cli/CliProcessTest.php`.

**R-2.5.3** Una ejecución **DEBE** informar de todos sus diagnósticos a la vez,
ordenados por ruta y línea, no solo del primero.
*Prueba:* `tests/Unit/Build/UnitReaderTest.php`.

**R-2.5.4** Los subcomandos que escriben ficheros en el anfitrión (`bundle`,
`init` y `skills:sync`) **NO DEBEN** escribir nada ni tocar los ficheros que ya
había si terminan con diagnósticos, y sus escrituras **DEBEN** ser atómicas
(fichero temporal en el mismo directorio y `rename()`). `sync-snippets` escribe
en la base de datos snippet a snippet y se rige por R-6.8.
*Prueba:* `tests/Cli/CliProcessTest.php`.

### 2.6 Estilo y análisis estático

**R-2.6.1** El código PHP **DEBE** seguir WordPress Coding Standards 3, con
tabuladores, en inglés y con docblock antes de cada función y método: `phpcs`
sin avisos y `phpcbf` sin cambios.
*Prueba:* job `verify` de `ci.yml`.

**R-2.6.2** PHPStan **DEBE** analizar `src/`, `bin/`, `scripts/` y `tests/` al
nivel `max`, sin baseline. Cada `@phpstan-ignore` **DEBE** llevar al lado el
motivo.
*Prueba:* job `verify` de `ci.yml`; `tests/Infra/SourcePolicyTest.php` para los
motivos.

---

## 3. Manifiesto `snippet-app.json`

**R-3.1** Cada aplicativo **DEBE** describir su proyecto en `snippet-app.json`,
en su raíz. El esquema **DEBE** publicarse en `schema/snippet-app.schema.json`
(JSON Schema 2020-12) dentro del paquete.
*Prueba:* `tests/Infra/PackageContentsTest.php` y
`tests/Unit/Manifest/ManifestValidatorTest.php`.

**R-3.2** Todo subcomando salvo `init` y `help` **DEBE** validar el manifiesto
antes de hacer nada más que comprobar su propio uso: los errores de uso (R-7.3,
R-7.4) salen antes, con `2`. Con el manifiesto inválido **DEBE** salir con `1`
sin leer fuentes ni escribir ficheros.
*Prueba:* `tests/Unit/Cli/CliTest.php` (un caso por subcomando).

**R-3.3** Cada diagnóstico del manifiesto **DEBE** nombrar la clave con un
puntero JSON y la regla incumplida, por ejemplo
`snippet-app.json:/bundles/0/header/priority: debe ser un entero entre 1 y
100`. Se informa de todos a la vez.
*Prueba:* `tests/Unit/Manifest/ManifestValidatorTest.php`.

**R-3.4** La validación **DEBE** interpretar el propio
`schema/snippet-app.schema.json`, que es la única fuente de las reglas. El
validador **PUEDE** admitir solo las palabras clave que el esquema usa, y
entonces un test **DEBE** fallar si el esquema empieza a usar otra. Un segundo
test **DEBE** comprobar que el validador propio y `justinrainbow/json-schema`
dan el mismo veredicto sobre el corpus `tests/fixtures/manifests/`.
*Prueba:* `tests/Unit/Manifest/SchemaKeywordsTest.php`,
`tests/Unit/Manifest/SchemaDifferentialTest.php`.

**R-3.5** El manifiesto **DEBE** contener como mínimo:

| Clave | Tipo y regla |
|---|---|
| `name` | Nombre legible del aplicativo. |
| `slug` | `^[a-z][a-z0-9-]*$` |
| `prefix` | `^[a-z]{2,5}$`. De él salen la constante `<PREFIJO>_BUNDLE_LOADED` y la etiqueta por defecto de los snippets. |
| `namespace` | `^[A-Z][A-Za-z0-9]*$`, y distinto de `SnippetAppKit` sin distinguir mayúsculas (R-5.1). Namespace raíz del aplicativo y `@package` del bundle. |
| `php` | Versión mínima de PHP del aplicativo, `"8.3"` o posterior. |
| `source` | Directorio de las fuentes, p. ej. `src/Evt`. |
| `changelog` | Ruta del `CHANGELOG.md`. |
| `snippets.dir`, `snippets.tag` | Directorio de los snippets y etiqueta con la que se sincronizan. |
| `bundles[]` | Cada bundle: `type` (`src` o `html`), `output`, cabecera (`name`, `description`, `scope`, `priority`) y los campos de su tipo (R-4.6). Los textos de la cabecera no admiten `*/` ni saltos de línea. |
| `wp_env.mount`, `wp_env.port`, `wp_env.tests_port` | Montaje del repositorio en wp-env y puertos. |
| `provision[]` | Scripts que se ejecutan con `wp eval-file` al aprovisionar, en orden. |
| `check` | Qué debe existir tras cargar los snippets: `post_types`, `taxonomies`, `functions`, `constants`, `classes` y `shortcodes`. Esta última lista opcional contiene nombres válidos para `add_shortcode()`. |

*Prueba:* `tests/Unit/Manifest/ManifestValidatorTest.php` y el corpus de
`tests/fixtures/manifests/`.

**R-3.6** Los objetos del esquema **NO DEBEN** admitir claves que no declaren
(`additionalProperties: false`), para que una errata sea un error. En la raíz
**PUEDE** aparecer `$schema`.
*Prueba:* `tests/Unit/Manifest/ManifestValidatorTest.php`.

**R-3.7** `check` **DEBE** informar de cualquier diferencia entre el manifiesto
y `.wp-env.json` (el montaje `wp_env.mount` apunta a `./`, `port` y
`testsPort`).
*Prueba:* `tests/Unit/Manifest/WpEnvCoherenceTest.php`.

---

## 4. Empaquetador

### 4.1 Entrada

**R-4.1.1** `load-order.php` **DEBE** ser una lista literal: fuera de
espacios y comentarios, solo `<?php`, `return`, `array(` o `[`, cadenas
literales separadas por comas, una coma final opcional, el cierre y `;`. Las
cadenas van entre comillas simples, o dobles sin `\`. El empaquetador **NO
DEBE** ejecutarlo: lo tokeniza con `TOKEN_PARSE`, como una unidad (R-4.1.2), y
cualquier otro token es un diagnóstico con su línea (ADR-0018). La lista
**DEBE** tener rutas relativas a `source`, con `/`, sin `..`, sin rutas
absolutas y sin repetidas. Cada ruta **DEBE** existir y poder leerse, y cada
`.php` de `source` **DEBE** estar en la lista salvo los de `bundles[].ignore`
(por defecto `bootstrap.php` y `load-order.php`).
*Prueba:* `tests/Unit/Build/LoadOrderTest.php`.

**R-4.1.2** Cada unidad **DEBE** tokenizarse con `TOKEN_PARSE`, sea con
`token_get_all()` o con `PhpToken::tokenize()`, que comparten el analizador
léxico y las opciones. Un error de sintaxis es un diagnóstico con su fichero y
línea. El empaquetador **NO DEBE** tokenizar una unidad sin `TOKEN_PARSE`
(inventario, G-10).
*Prueba:* `tests/Unit/Build/UnitReaderTest.php`;
`tests/Infra/SourcePolicyTest.php`.

**R-4.1.3** El empaquetador **DEBE** rechazar, con fichero y línea, cada una de
estas construcciones en una unidad (los identificadores son los del
[inventario](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/inventario-empaquetadores.md)):

| Construcción | Por qué |
|---|---|
| BOM al principio (G-04) | Deja un `<?php` en medio del bundle. |
| Cualquier cosa antes del `<?php` inicial, incluido `<?=` | Saldría como HTML al cargar el snippet. |
| `?>` final seguido de algo que no sea espacio (G-03) | La unidad siguiente quedaría en modo HTML. |
| `?>` final que cierra una sentencia sin `;` | Al quitarlo (R-4.1.4), la unidad deja de ser PHP válido. |
| `declare(...)` y `__halt_compiler()` (G-12) | No pueden ir en medio de un fichero concatenado. |
| Unidad no vacía sin `namespace` (G-11) | Heredaría el de la unidad anterior. |
| `namespace` con llaves (G-11) | El pie con el arranque y la llamada de los assets quedarían fuera de todo namespace, y PHP no lo admite. Ningún aplicativo los usa. |
| Interpolación `{$x}` o `${x}`, en cadenas y heredoc (D-02) | El validador de Code Snippets cuenta mal las llaves. |
| `interface`, `trait` o `enum` que declare métodos (G-08) | El validador ve sus métodos como funciones sueltas. |
| `use function` (G-09) | El validador lo toma por una declaración. |
| Clase anónima que extiende o implementa un nombre no cualificado (G-09) | El validador toma ese nombre por una clase nueva. |
| `namespace <Ns>\Kit` o inferior en el aplicativo, o `namespace SnippetAppKit` o inferior, que la reescritura lleva ahí | Está reservado para el kit (R-5.8). |
| `use SnippetAppKit` sin `as`, también con `const` o dentro de una lista | La reescritura (R-5.1) lo deja en `use <Ns>\Kit`, que importa `Kit` y no `SnippetAppKit`: los nombres que dependían de él dejan de resolverse y el nuevo `Kit` puede chocar con otro. Se escribe con alias o se importa el namespace concreto. |
| Nombre cualificado que empieza por `SnippetAppKit\` sin `\` delante, fuera de un `use` y de la declaración `namespace` | PHP lo resuelve contra el namespace de la unidad, y la reescritura (R-5.1), que mira el texto, lo llevaría a otro nombre. Se escribe `\SnippetAppKit\…`. |

*Prueba:* `tests/Unit/Build/UnitReaderTest.php`, un caso por fila.

**R-4.1.4** Un `?>` final seguido solo de espacio en blanco **DEBE** quitarse.
*Prueba:* `tests/Unit/Build/UnitReaderTest.php`.

### 4.2 Ensamblado

**R-4.2.1** Cada bundle de tipo `src` **DEBE** empezar exactamente así, con los
valores del manifiesto y la versión de R-4.2.2:

```php
<?php
/**
 * Snippet Name: {header.name}
 * Description: {header.description}
 * Scope: {header.scope}
 * Priority: {header.priority}
 *
 * @package {namespace}
 * @version {versión}
 */

// phpcs:disable
```

Y **DEBE** terminar con el arranque de `boot` dentro de un `\class_exists()` y
`// phpcs:enable`. Ningún valor de la cabecera puede contener `*/` ni saltos de
línea (R-3.5).
*Prueba:* `tests/Unit/Build/AssemblerTest.php`.

**R-4.2.2** La versión **DEBE** ser la del primer encabezado `## [X.Y.Z]` del
CHANGELOG. `## [Unreleased]` no cuenta. Sin versión, diagnóstico en la línea 1
del fichero de `changelog` del manifiesto.
*Prueba:* `tests/Unit/Build/ChangelogVersionTest.php`.

**R-4.2.3** Las unidades **DEBEN** ir en el orden de `load-order.php`, sin su
`<?php`.
*Prueba:* `tests/Unit/Build/AssemblerTest.php`.

**R-4.2.4** Justo después de la primera declaración de `namespace` del bundle
(tras su `;`) y antes de cualquier otra
sentencia **DEBEN** ir, en este orden, `defined( 'ABSPATH' ) || exit;` y la
guarda:

```php
if ( \defined( '<PREFIJO>_BUNDLE_LOADED' ) ) {
	return;
}
\define( '<PREFIJO>_BUNDLE_LOADED', true );
```

*Prueba:* `tests/Unit/Build/AssemblerTest.php`; mutantes con nombre «guarda de
doble evaluación eliminada» y «`ABSPATH` antes del `namespace`» (R-13.2.3).

**R-4.2.5** Cada declaración de clase con nombre (`abstract`, `final` o
`readonly` incluidos), a cualquier profundidad, **DEBE** ir dentro de `if ( !
class_exists( '<FQCN>', false ) ) { … }`, y cada función con nombre declarada
fuera del cuerpo de una clase, interfaz, trait o enum, dentro de `if ( !
function_exists( '<FQFN>' ) ) { … }`. Los atributos de la declaración **DEBEN**
quedar dentro de la guarda (G-05, G-06, G-07). El nombre que aparece en la
guarda **DEBE** ser el definitivo, después de la reescritura de §5.
*Prueba:* `tests/Unit/Build/DeclarationGuardTest.php`.

**R-4.2.6** Los assets de un bundle `src` son los ficheros
`assets/<dir>/*.<dir>` de cada directorio de `bundles[].assets.dirs` (por
defecto `css` y `js`), y **DEBEN** pasarse, ordenados por bytes y con
`var_export()`, al método de `bundles[].assets.setter`. Si no hay ninguno, la
llamada **NO DEBE** escribirse, y un directorio que no existe cuenta como vacío
(D-05).
*Prueba:* `tests/Unit/Build/AssemblerTest.php`.

**R-4.2.7** El orden de las transformaciones **DEBE** ser el de la
[ADR-0004](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0004-un-solo-empaquetador-con-la-union-de-los-arreglos.md):
leer y validar cada unidad, reescribir el namespace del kit, poner las guardas
por declaración, concatenar, poner la guarda del bundle, añadir los assets,
quitar los comentarios, poner cabecera y pie, comprobar las postcondiciones,
pasar `php -l` y escribir.
*Prueba:* `tests/Unit/Build/PackerTest.php`.

### 4.3 Comentarios

**R-4.3.1** El bundle **NO DEBE** contener ningún `T_COMMENT` ni
`T_DOC_COMMENT` fuera del docblock de la cabecera y de las líneas `//
phpcs:disable` y `// phpcs:enable`.
*Prueba:* `tests/Unit/Build/CommentStripperTest.php`; mutante con nombre
«comentarios no eliminados» (R-13.2.3).

**R-4.3.2** Cada comentario **DEBE** sustituirse por los saltos de línea que
contenía, para que los números de línea sigan significando algo.
*Prueba:* `tests/Unit/Build/CommentStripperTest.php`,
`tests/Property/CommentStripperPropertyTest.php`.

**R-4.3.3** Al quitar un comentario **DEBEN** quitarse también los espacios y
tabuladores que lo precedían, pero solo los del token `T_WHITESPACE`
inmediatamente anterior. **NO DEBE** tocarse el espacio de un `T_OPEN_TAG`, de
una cadena, de un heredoc o nowdoc ni del HTML en línea (D-03, G-02).
*Prueba:* `tests/Unit/Build/CommentStripperTest.php`.

**R-4.3.4** Las cadenas, los heredoc y nowdoc y el HTML en línea **DEBEN**
salir byte a byte iguales que en la unidad.
*Prueba:* `tests/Property/CommentStripperPropertyTest.php`.

**R-4.3.5** Si un comentario sin saltos de línea, una vez aplicado R-4.3.3,
dejara juntos dos caracteres que no son espacio en blanco, **DEBE** ponerse un
espacio entre ellos, salvo delante de `?>`, que no se une a nada. Así quitar un
comentario nunca une dos tokens (G-01): `new/**/Foo` y `new /* c */Foo` dan
`new Foo`, y `$a + /**/+$b` da `$a + +$b`.
*Prueba:* `tests/Unit/Build/CommentStripperTest.php`,
`tests/Property/CommentStripperPropertyTest.php`.

### 4.4 Compatibilidad con Code Snippets

**R-4.4.1** Todo bundle **DEBE** pasar el validador de Code Snippets 3.9.6 y
4.2.0 en dos situaciones: con nada declarado (primera activación) y con todo lo
del bundle ya declarado (volver a guardar un snippet activo). Los tests usan
copias versionadas de los dos validadores en `tests/fixtures/code-snippets/`,
con su licencia y su procedencia.
*Prueba:* `tests/Unit/Build/CodeSnippetsValidatorTest.php`; además
`tests/WordPress/BundleSaveTest.php` contra el plugin real, en las dos
versiones.

**R-4.4.2** Evaluar el bundle dos veces en el mismo proceso **NO DEBE** dar
errores ni avisos, y la segunda evaluación **NO DEBE** declarar nada.
*Prueba:* `tests/Unit/Build/DoubleEvaluationTest.php` (subproceso con `ABSPATH`
definido).

### 4.5 Salida

**R-4.5.1** El bundle **DEBE** pasar `php -l` con el PHP que ejecuta la CLI
antes de escribirse. Si no lo pasa, es un diagnóstico y **NO DEBE** escribirse
(G-13).
*Prueba:* `tests/Cli/CliProcessTest.php`.

**R-4.5.2** `snippet-app bundle --check` **DEBE** generar los bundles en
memoria, **NO DEBE** escribir nada y **DEBE** salir con `1` nombrando cada
bundle versionado que difiere del generado.
*Prueba:* `tests/Cli/CliProcessTest.php`.

**R-4.5.3** El empaquetador **DEBE** devolver siempre el bundle completo y la
lista de diagnósticos. La CLI **NO DEBE** escribir si la lista no está vacía,
pero las pruebas golden pueden comparar los bytes y los diagnósticos a la vez
(R-4.7.1).
*Prueba:* `tests/Unit/Build/PackerTest.php`.

**R-4.5.4** Antes de escribir, el empaquetador **DEBE** comprobar sobre el
bundle final que la cabecera y las guardas están, que no quedan comentarios
(R-4.3.1), que no queda ningún identificador del kit sin reescribir (R-5.7) y
que no hay código de `src/Build/`, `src/Dev/`, `src/Manifest/` ni `src/Cli/`
(R-2.3.2). Si una postcondición falla, **DEBE** salir con `3`.
*Prueba:* `tests/Unit/Build/PostconditionTest.php`.

**R-4.5.5** Cada `--only=RUTA` de `bundle` selecciona un `output` literal
del manifiesto. Sin selección se procesan todos. Con selección **DEBE**
generar o, con `--check`, comparar solo los elegidos, una vez cada uno en
orden de manifiesto. **DEBE** validar el manifiesto entero, incluidas las
guardas, el confinamiento y los conflictos entre todas las salidas y entradas
declaradas. Una ruta desconocida **DEBE** dar un diagnóstico sin escribir.
**NO DEBE** necesitar los recursos exclusivos de otro bundle ni modificar su
salida. Se conservan el bloqueo, los temporales, `php -l` y la vuelta atrás
(R-2.5.4, R-4.5.1).
*Prueba:* `tests/Unit/Build/PackerTest.php` y `tests/Cli/CliProcessTest.php`.

### 4.6 Tipos de bundle

**R-4.6.1** `bundles[].type` **DEBE** ser `src` (unidades de `source`, R-4.1 a
R-4.5) o `html` (una página HTML convertida en snippet). No hay más tipos en
1.x: un aplicativo que necesite otro **PUEDE** mantener su propio script y
redefinir su objetivo de `make` (R-8.2).
*Prueba:* `tests/Unit/Manifest/ManifestValidatorTest.php`.

**R-4.6.2** Un bundle `html` **DEBE** reproducir lo que hace hoy
`build/pack-help.php` de formación (D-06). Sus campos en el manifiesto son
`html` (el fichero HTML), `images` (el directorio de imágenes) y `function` (la
función que devuelve el HTML). Rechaza cualquier `{` o `}` en el
HTML. Incrusta como URI `data:` las imágenes `webp`, `png` y `jpg` del
directorio de imágenes. Falla si una imagen referenciada falta, si una imagen
del directorio no se usa o si un `src` apunta fuera de él. Envuelve el HTML en
la función del manifiesto dentro de un `function_exists()`, detrás de `defined(
'ABSPATH' ) || exit;`.
*Prueba:* `tests/Unit/Build/HtmlBundleTest.php` y la fixture golden de la ayuda
de formación.

### 4.7 Equivalencia con los bundles de producción

**R-4.7.1** Para cada aplicativo público con fixture en
`tests/fixtures/consumers/<slug>/`, el bundle que genera el kit **DEBE** ser
idéntico byte a byte al bundle versionado de ese commit, salvo los bloques que
declare `tests/fixtures/consumers/<slug>/expected.diff`. Cada bloque de ese
fichero **DEBE** llevar el identificador de la diferencia del inventario que lo
justifica (`D-xx` o `G-xx`), y el test comprueba que el bloque es de verdad de
esa clase: un bloque `D-01` solo añade o quita líneas de guarda y líneas en
blanco; uno `D-03`, solo quita espacios y tabuladores antes de un fin de línea o
de un `?>`; uno `D-04`, solo añade o quita líneas en blanco. Los diagnósticos
esperados (por ejemplo, las interpolaciones de D-02) se declaran en
`expected-diagnostics.txt`. Una diferencia sin declarar, un bloque declarado
que ya no aparece o un diagnóstico distinto hacen fallar el test.
*Prueba:* `tests/Golden/ConsumerBundleTest.php`; mutante con nombre «bundle
golden alterado» en `tests/Infra/GoldenHarnessTest.php`.

**R-4.7.2** Las fixtures **DEBEN** fijarse en un commit y solo **PUEDEN**
refrescarse con `php tests/fixtures/update-consumers.php <slug> <commit>`, que
clona el repositorio, copia `source`, `load-order.php`, los assets, el
CHANGELOG y los bundles, y escribe `source.json` con el repositorio, el commit
y el SHA-256 de cada fichero copiado. Ese script **DEBE** negarse a trabajar
con un repositorio privado.
*Prueba:* `tests/Infra/GoldenHarnessTest.php`.

**R-4.7.3** El código de un aplicativo privado **NO DEBE** copiarse nunca a
este repositorio público. Esos aplicativos solo se comparan en el job
`consumers` (R-14.3), cuya salida **DEBE** limitarse al veredicto y a los
recuentos, sin contenido.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php` (el job no imprime `diff`).

---

## 5. Reescritura del namespace del kit

La razón y los límites están en la
[ADR-0003](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0003-el-empaquetador-reescribe-el-namespace-del-kit.md).

**R-5.1** Todo nombre cuyo primer segmento sea `SnippetAppKit`, sin distinguir
mayúsculas, **DEBE** pasar a empezar por `<Ns>\Kit` dentro del bundle. Cubre
los tokens `T_NAME_QUALIFIED` y `T_NAME_FULLY_QUALIFIED` y el `T_STRING`
`SnippetAppKit` cuando es un nombre: declaraciones `namespace`, `use` (también
el prefijo de un `use` agrupado), atributos, tipos de parámetros, retornos y
propiedades, `instanceof`, `catch`, `new`, llamadas estáticas, `::class`,
constantes y funciones. El `T_STRING` solo es un nombre del kit en la
declaración `namespace` y en un `use`, como nombre importado o como prefijo de
un grupo. En cualquier otro sitio, también como alias tras `as`, es un nombre
relativo y no se toca, igual que los nombres dentro de las llaves de un `use`
agrupado, que son relativos a su prefijo. También cubre `boot` y
`assets.setter` del manifiesto, que el pie del bundle llama con su nombre
completo. La reescritura mira el texto de cada nombre, no a qué apunta;
R-4.1.3 rechaza las dos formas en que eso cambiaría su significado.
*Prueba:* `tests/Unit/Build/NamespaceRewriterTest.php`, un caso por
construcción; mutante con nombre «identificador del kit sin reescribir»
(R-13.2.3).

**R-5.2** Un nombre relativo (`namespace\Foo`) **NO DEBE** tocarse: se resuelve
contra el namespace ya reescrito.
*Prueba:* `tests/Unit/Build/NamespaceRewriterTest.php`.

**R-5.3** Un literal de cadena entre comillas simples, o dobles sin
interpolación, cuyo contenido completo es un nombre del kit (con o sin `\`
inicial y con un `::método` opcional) **DEBE** reescribirse. Cuenta lo que vale
la cadena: en comillas dobles un separador es `\\`, o una `\` que no empieza
una secuencia de escape (`\e`, `\f`, `\n`, `\r`, `\t`, `\v`, `\x41`, `\X41`
o `\u{41}`). Cubre `class_exists( 'SnippetAppKit\Foo' )` y los callables
de cadena. Cualquier otra cadena **NO DEBE** cambiar, ni ningún heredoc o
nowdoc.
*Prueba:* `tests/Unit/Build/NamespaceRewriterTest.php`.

**R-5.4** La reescritura **NO DEBE** tocar comentarios ni nombres parecidos:
`SnippetAppKitX\Foo`, `MySnippetAppKit\Foo`, `Foo\SnippetAppKit\Bar`,
`$SnippetAppKit`, `->SnippetAppKit`, `::SnippetAppKit` ni una clave de array
`'SnippetAppKit'`.
*Prueba:* `tests/Unit/Build/NamespaceRewriterTest.php`.

**R-5.5** Los nombres que se construyen al ejecutar (concatenación, `sprintf`,
variables, cadenas interpoladas) no se pueden detectar y la ADR-0003 los
enumera. Para que no aparezcan, toda cadena de `src/Runtime/` que contenga
`SnippetAppKit` **DEBE** ser un nombre completo de R-5.3.
*Prueba:* `tests/Infra/SourcePolicyTest.php`.

**R-5.6** La reescritura **DEBE** ser idempotente, cambiar solo el valor de los
tokens reescritos (mismo número de tokens y del mismo tipo, salvo un
`T_STRING` `SnippetAppKit` reescrito, que pasa a `T_NAME_QUALIFIED`) y dar un
resultado que pase `php -l`.
*Prueba:* `tests/Property/NamespaceRewriterPropertyTest.php`.

**R-5.7** Tras reescribir, el bundle **NO DEBE** contener ningún nombre ni
cadena de R-5.1 y R-5.3 que empiece por `SnippetAppKit`. Si queda alguno, el
empaquetador **DEBE** salir con `3` (R-4.5.4). Un asset o la página de un
bundle `html` que solo contenga un nombre del kit no llega ahí: el bundle lo
lleva como una cadena que no se reescribe, así que **DEBE** ser un diagnóstico
de ese fichero, en la línea del nombre (R-2.5).
*Prueba:* `tests/Unit/Build/PostconditionTest.php`, y para el asset y la
página `tests/Unit/Build/PackerTest.php` y `tests/Unit/Build/HtmlBundleTest.php`.

**R-5.8** El namespace `<Ns>\Kit` y los que cuelgan de él, sin distinguir
mayúsculas, están reservados: una unidad del aplicativo **NO DEBE** declararlos,
ni declarar `SnippetAppKit` o uno que cuelgue de él, que la reescritura
llevaría ahí (R-5.1). Si lo hace es un diagnóstico (R-4.1.3). El código del
kit que llegue a un bundle sale de `src/Runtime/` (R-2.3.1), no del
aplicativo.
*Prueba:* `tests/Unit/Build/UnitReaderTest.php`.

---

## 6. Sincronización de snippets

Mantiene la decisión de la ADR-0035 de `wp-eventos` (sincronización por
contenido) y sus dos adendas.

**R-6.1** La biblioteca de `src/Dev/` **DEBE** cargarse con un único `require`,
sin el autoload de Composer, y funcionar bajo `wp eval-file` y bajo `runPHP` de
WordPress Playground. **NO DEBE** depender de `WP_CLI`.
*Prueba:* `tests/WordPress/SnippetSyncTest.php` (carga sin autoload) y
`tests/Infra/SourcePolicyTest.php` (sin `WP_CLI`).

**R-6.2** La sincronización **DEBE** llevar cada `*.php` de `snippets.dir` a
Code Snippets con la etiqueta `snippets.tag`, reconocer un snippet existente
por su nombre exacto (el de la cabecera `Snippet Name:`) y leer `Description`,
`Scope` (por defecto `global`) y `Priority` (por defecto 10) como hoy.
*Prueba:* `tests/Unit/Dev/SnippetHeaderTest.php`.

**R-6.3** El estado gestionado (código sin etiquetas PHP, descripción, ámbito,
prioridad y etiquetas ordenadas y sin repetir) y su huella SHA-256 **DEBEN**
calcularse igual que hoy, de modo que la primera sincronización tras migrar no
actualice nada que no haya cambiado. Si un texto del estado no es UTF-8, la
huella **DEBE** calcularse sobre sus bytes, sin convertirlos, porque no se
guarda y solo tiene que distinguir dos estados (ADR-0007). Un fichero así es
un error (R-6.4), así que solo puede venir de una fila que no escribió `wpdb`,
y la regla es defensiva.
*Prueba:* `tests/Unit/Dev/ManagedStateTest.php`, con vectores calculados con
las funciones de `wp-eventos` en el commit de la fixture.

**R-6.4** Cada snippet **DEBE** acabar en uno de estos estados, y solo con
estas llamadas al plugin. Las dos primeras filas se comprueban antes que las
demás y en su orden. En la segunda cuenta todo fichero que se pudo leer,
aunque no sea UTF-8, y el nombre se busca entre todos los snippets de la
tabla, de cualquier etiqueta, como hoy (ADR-0007):

| Situación | Llamadas | Resultado |
|---|---|---|
| El fichero no es UTF-8 | ninguna | `error`, sin tocar nada |
| Su nombre lo llevan otro fichero, o más de un snippet de la tabla | ninguna | `error`, sin tocar nada |
| No existe | `save_snippet()` y, si la fila releída no está activa, activar | `created` |
| Existe y la huella difiere | `save_snippet()` sobre un **clon** con solo los campos gestionados cambiados; después, igual que arriba | `updated` |
| Existe, misma huella, activo | ninguna | `unchanged` |
| Existe, misma huella, inactivo | solo activar | `unchanged`, `reactivated` cierto solo si se activó |
| Bloqueado y el código difiere | ninguna | `error`, sin tocar nada |
| Bloqueado y solo cambian los metadatos | `save_snippet()` como en `updated` | `updated`, sigue bloqueado |

Tras guardar, **DEBE** mandar la fila releída de la base de datos, no el objeto
que devuelve `save_snippet()`.
*Prueba:* `tests/Unit/Dev/SyncDecisionTest.php` y
`tests/WordPress/SnippetSyncTest.php`; mutante con nombre «la comparación de
contenido siempre dice cambiado» (R-13.2.3).

**R-6.5** Al actualizar **DEBEN** conservarse los campos que el repositorio no
gestiona: `active`, `locked`, `condition_id`, `revision` y `cloud_id`.
*Prueba:* `tests/WordPress/SnippetSyncTest.php`.

**R-6.6** Si el validador del plugin rechaza activar un snippet que PHP acepta,
la sincronización **PUEDE** activarlo en la tabla directamente, y en ese caso
**DEBE** informar con un aviso. Es el mismo recurso de desarrollo que hoy.
*Prueba:* `tests/WordPress/SnippetSyncTest.php`.

**R-6.7** La clase del modelo **DEBE** buscarse en
`Code_Snippets\Model\Snippet` y después en `Code_Snippets\Snippet`. Se prueba
contra Code Snippets 3.9.6 y 4.2.0 (pregunta abierta 1).
*Prueba:* job `wordpress` de `ci.yml`, en matriz.

**R-6.8** La salida **DEBE** dar una línea por snippet y un resumen con
creados, actualizados, sin cambios y errores. Un error o un estado desconocido
**DEBEN** hacer que la sincronización falle, después de informar de todos. Cada snippet se aplica
por separado: un error en uno no deshace los que ya se guardaron.
*Prueba:* `tests/WordPress/SnippetSyncTest.php`.

**R-6.9** Tras sincronizar **DEBE** comprobarse que los snippets sobreviven al
guardado: primero lo que exige `check` del manifiesto (tipos de contenido,
taxonomías, funciones, constantes, clases y shortcodes registrados según
`shortcode_exists()`) y después `test_snippet_code()`
sobre cada snippet cuyo nombre empieza por el prefijo en mayúsculas. Es lo que
hoy hace `scripts/snippet-check.php`. Lo hace `check-snippets`, que **DEBE**
correr en una petición distinta de la que sincronizó: la primera pasada mira lo
que los snippets dejaron al cargar WordPress, y en la petición de la
sincronización todavía corre el código de antes (pregunta abierta 6).
*Prueba:* `tests/WordPress/SnippetSyncTest.php` y `tests/WordPress/CliTest.php`.

**R-6.10** Contra WordPress y Code Snippets reales: una segunda sincronización
sin cambios **NO DEBE** tocar `modified` ni `revision`, y un cambio real
**DEBE** actualizar el snippet.
*Prueba:* `tests/WordPress/SnippetSyncTest.php`.

**R-6.11** `src/Dev/` **DEBE** separar las decisiones (qué hacer con cada
snippet, R-6.4) de las llamadas a WordPress y a Code Snippets, que van en una
sola clase adaptadora. Las decisiones se prueban en la suite `unit` con un
doble del adaptador. El adaptador se prueba en la suite `wordpress` y es la
única parte de `src/` que queda fuera de Infection (R-13.2.1).
*Prueba:* `tests/Unit/Dev/SyncDecisionTest.php`,
`tests/WordPress/SnippetSyncTest.php` y `tests/Infra/SourcePolicyTest.php`
(solo el adaptador llama a funciones de WordPress).

---

## 7. Línea de órdenes

**R-7.1** `bin/snippet-app` **DEBE** declararse en `bin` de `composer.json`,
para quedar en `vendor/bin/snippet-app`, y **NO DEBE** tener lógica propia:
carga el autoload y llama a `SnippetAppKit\Cli\Application`, que es lo que
prueban los tests en proceso.
*Prueba:* `tests/Infra/SourcePolicyTest.php`.

**R-7.2** La CLI **DEBE** ofrecer estos subcomandos:

| Subcomando | Dónde corre | Qué hace |
|---|---|---|
| `bundle [--check] [--only=RUTA]…` | anfitrión | Genera los bundles seleccionados o todos por defecto. Con `--check`, compara sin escribir (R-4.5.2 y R-4.5.5). |
| `check` | anfitrión | Manifiesto válido, bundles al día, `.wp-env.json` coherente (R-3.7) y `skills:check`. |
| `sync-snippets` | WordPress | Sincroniza (§6). |
| `check-snippets` | WordPress | Comprueba que los snippets cargan y sobreviven al guardado (R-6.9). |
| `skills:sync` | anfitrión | R-11.3. |
| `skills:check` | anfitrión | R-11.3. |
| `init` | anfitrión | R-7.5. |

*Prueba:* `tests/Unit/Cli/CliTest.php`, `tests/Cli/CliProcessTest.php`.

**R-7.3** Sin argumentos, o con un subcomando u opción desconocidos, **DEBE**
imprimir el uso y salir con `2`. `help` **DEBE** imprimir el uso y salir con
`0`.
*Prueba:* `tests/Cli/CliProcessTest.php`.

**R-7.4** `sync-snippets` y `check-snippets` **DEBEN** ejecutarse con `wp
eval-file vendor/bin/snippet-app <subcomando>` (o con `$args` definido y un
`require` en Playground). Fuera de WordPress **DEBEN** salir con `2` y decir
cómo lanzarlos.
*Prueba:* `tests/Cli/CliProcessTest.php`.

**R-7.5** `init --name --slug --prefix --namespace` **DEBE** crear
`snippet-app.json`, el `Makefile` y los workflows a partir de
`templates/consumer/`. **NO DEBE** sobrescribir nada: si alguno existe, sale
con `1` y los nombra. El manifiesto que genera **DEBE** ser válido.
*Prueba:* `tests/Unit/Cli/InitTest.php`.

**R-7.6** Los tests de proceso **DEBEN** lanzar `bin/snippet-app` en un
directorio temporal y comprobar el código de salida, `STDOUT`, `STDERR` y los
ficheros resultantes.
*Prueba:* `tests/Cli/CliProcessTest.php`.

---

## 8. Makefile común

**R-8.1** `make/common.mk` **DEBE** definir, para que el `Makefile` de cada
aplicativo lo incluya, los objetivos `help`, `install`, `bundle`, `up`, `down`,
`provision`, `sync-snippets`, `test`, `coverage`, `lint`, `fix`, `phpmd`,
`check`, `playground`, `skills-sync` y `check-skills`, con el comportamiento
que tienen hoy en los aplicativos, salvo `sync-snippets`, que además lanza
`check-snippets` en su propio `wp eval-file` (R-6.9).
*Prueba:* `tests/Make/CommonMkTest.php` (`make -n` sobre un proyecto de
prueba).

**R-8.2** Cada objetivo **PUEDE** redefinirse en el aplicativo nombrándolo en
`SNIPPET_APP_OVERRIDES` antes del `include`, y `make` **NO DEBE** avisar
entonces de una receta redefinida.
*Prueba:* `tests/Make/CommonMkTest.php`.

**R-8.3** Desde un clon limpio, sin `vendor/`, `make <objetivo>` **DEBE**
instalar las dependencias y seguir: la plantilla del `Makefile` incluye una
regla que rehace `common.mk` con `composer install`.
*Prueba:* `tests/Make/CommonMkTest.php` (con un `composer` de prueba en el
`PATH`).

**R-8.4** El montaje y los puertos de wp-env **DEBEN** salir del manifiesto y
**NO DEBEN** repetirse en el `Makefile`. La URL de un subsitio **PUEDE**
pasarse con `APP_URL=`, que se convierte en `--url=` para WP-CLI.
*Prueba:* `tests/Make/CommonMkTest.php`.

**R-8.5** Un aplicativo **PUEDE** optar por `make check-plugin`. El kit
**DEBE** preparar Plugin Check y un envoltorio temporal para los snippets en
wp-env, ejecutar una sola comprobación y limpiar lo que creó aunque falle.
Solo cuenta la salida estándar del comando. Con estado cero se admite una
línea de éxito de WP-CLI o un informe CTRF de Plugin Check con contadores
coherentes y hallazgos de severidad conocida. Los errores y avisos bloquean
por defecto. Un aplicativo que ya excluye avisos **PUEDE** conservar esa
política al invocar Plugin Check. Un fallo de ejecución o un informe ausente,
ilegible, vacío o no reconocido **DEBE** hacer fallar el objetivo.
*Prueba:* `tests/Make/CommonMkTest.php`, `tests/Make/PluginCheckTest.php`,
`tests/Make/PluginReportTest.php` y el job `app-ci` de `ci.yml`.

**R-8.6** `make check-kit` **DEBE** comprobar la coherencia de la dependencia
de desarrollo de Composer, su lock y la instalación, la referencia a
`app-ci.yml` y el archivo del kit que use el blueprint remoto. Un workflow
anterior de la misma versión mayor sigue siendo válido (R-10.5). El
blueprint **DEBE** cargar el kit del lock. La comprobación **DEBE** incluir
las skills y los bundles sin regenerarlos.
*Prueba:* `tests/Make/CommonMkTest.php` y `tests/Make/KitReferencesTest.php`.

---

## 9. Presets de configuración

**R-9.1** `config/phpcs.xml` **DEBE** contener las reglas comunes de los
aplicativos (WPCS 3, PHPCompatibilityWP con `testVersion` `8.3-`, que solo
comprueba algo de PHP 8 desde PHPCompatibility 10 (pregunta 16), exclusiones
de `build/`). Un aplicativo **PUEDE** usarlo con `<rule
ref="vendor/ateeducacion/wp-snippet-app-kit/config/phpcs.xml"/>` y añadir solo
lo suyo, como sus capacidades.
*Prueba:* `tests/Unit/Config/PresetsTest.php` (PHPCS sobre un proyecto de
prueba que referencia el preset).

**R-9.2** `config/phpmd.xml` **DEBE** contener los umbrales comunes de los
aplicativos y poder usarse por referencia.
*Prueba:* `tests/Unit/Config/PresetsTest.php`.

**R-9.3** PHPUnit no permite heredar un fichero de configuración. El kit
**DEBE** publicar `config/phpunit.xml.dist` como plantilla y un bootstrap común
(pregunta abierta 4).
*Prueba:* `tests/Unit/Config/PresetsTest.php`.

---

## 10. Workflow reutilizable

**R-10.1** `.github/workflows/app-ci.yml` **DEBE** dispararse con
`workflow_call`, y sus entradas (`php-version`, por defecto `"8.3"`; `runner`,
por defecto `ubuntu-latest`; `path`, el directorio del aplicativo dentro del
repositorio, por defecto `"."`, y `wp-env-checks`, booleano por defecto
`false`) **DEBEN** estar documentadas con tipo y valor por defecto en el README.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php`.

**R-10.2** **DEBE** ejecutar `composer validate`, PHPCS, PHPMD, `php -l` sobre
el código, PHPUnit con cobertura en wp-env, `snippet-app bundle --check` y `php
-l` sobre cada bundle con la versión `php` del manifiesto.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php` y el job `app-ci` de `ci.yml`,
que lo llama sobre el aplicativo de `tests/fixtures/apps/ci` con el kit del
propio checkout. El job `consumers` no puede llamarlo, porque un workflow
reutilizable trabaja sobre el repositorio que lo llama y no sobre un clon.

**R-10.3** Los nombres de sus jobs son parte del contrato, porque el aplicativo
los marca como comprobaciones obligatorias (ADR-0034 de los aplicativos).
Cambiarlos **DEBE** tratarse como versión mayor (R-15.3).
*Prueba:* `tests/Infra/WorkflowPolicyTest.php`.

**R-10.4** **DEBE** cumplir R-14.1 y **NO DEBE** necesitar secretos. Un
aplicativo **DEBE** referenciarlo por la etiqueta de una versión del kit,
`@vX.Y.Z` (ADR-0014). Solo para probar una migración en borrador antes de
publicar, se **PUEDE** ensayar el SHA-256 completo de un commit integrado en
`main` si la instalación limpia y la CI verifican ese mismo commit en
Composer, el workflow y el blueprint que lo descargue. Al publicar se vuelve
a las etiquetas. Las acciones de terceros siguen fijadas por SHA.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php` y
`tests/Templates/ConsumerTemplatesTest.php`.

**R-10.5** `app-ci.yml` **DEBE** comprobar al empezar que la versión del kit
que instaló Composer es al menos la del propio workflow y, si no, fallar con un
mensaje que diga qué actualizar (ADR-0002).
*Prueba:* `tests/Infra/WorkflowPolicyTest.php`.

**R-10.6** Con `wp-env-checks: true`, el job `test` **DEBE** ejecutar
`make check-wp-env` en el entorno que acaba de provisionar, antes de
desmontarlo. El aplicativo define ese objetivo. Si falta o falla, el job
**DEBE** fallar. Ninguna entrada del workflow admite órdenes. Sin la opción
se conserva el comportamiento anterior.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php` y el job `app-ci` de `ci.yml`.

---

## 11. Skills de agentes

**R-11.1** `skills/` **DEBE** contener solo skills de terceros, copiadas tal
cual, que hoy son idénticas en todos los aplicativos. Cada una **DEBE**
conservar en su frontmatter la procedencia (`github-repo`, `github-path`,
`github-tree-sha`), y `skills/README.md` **DEBE** dar su licencia SPDX,
compatible con GPL-3.0. Las propias de un aplicativo se quedan en él.
*Prueba:* `tests/Unit/Cli/SkillsTest.php` (toda skill tiene procedencia y fila
con licencia).

**R-11.2** El kit **DEBERÍA** actualizar sus skills con un workflow semanal que
abra un PR. Los aplicativos las reciben al actualizar el kit.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php` (el workflow semanal existe).

**R-11.3** `skills:sync` **DEBE** copiar cada skill del kit en
`.agents/skills/` y en `.claude/skills/` del aplicativo, sustituyendo esos
directorios, sin tocar las demás. `skills:check` **DEBE** fallar si una skill
del kit difiere en cualquiera de los dos, o si `.agents/skills/` y
`.claude/skills/` no coinciden en alguna skill.
*Prueba:* `tests/Unit/Cli/SkillsTest.php`.

---

## 12. Plantillas y guía de migración

**R-12.1** `templates/consumer/` **DEBE** contener el fragmento de
`composer.json`, el `Makefile`, `snippet-app.json`, `.github/workflows/ci.yml`
(que llama a `app-ci.yml`), `.github/dependabot.yml`,
`.github/workflows/dependabot-auto-merge.yml` y `.github/zizmor.yml`, que
admite la etiqueta de R-10.4 solo para el workflow del kit. Todo **DEBE** ser
válido: el JSON, el manifiesto contra el esquema, el `Makefile` con `make -n` y
los workflows con `actionlint` y `zizmor`.
*Prueba:* `tests/Templates/ConsumerTemplatesTest.php` y el job `workflows` de
`ci.yml`.

**R-12.2** La plantilla de Dependabot **DEBE** revisar a diario `composer` y
`github-actions`. La de mezcla automática **DEBE** usar
`dependabot/fetch-metadata` y `gh pr merge --auto --squash` solo para versiones
de parche de `ateeducacion/wp-snippet-app-kit`, con lo que GitHub sigue
esperando la revisión y las comprobaciones que exija la regla de la rama.
*Prueba:* `tests/Templates/ConsumerTemplatesTest.php`.

**R-12.3** `docs/MIGRATION.md` **DEBE** describir la migración paso a paso, con
`wp-psicologia-educativa` como piloto, y haberse probado en seco en una rama
local del piloto sin empujarla. Uno de los pasos **DEBE** ser alinear en 8.3
cinco valores del aplicativo: `require.php`, `config.platform.php` (con
`8.1.0`, Composer no instala el kit), `testVersion`, el `php` del manifiesto y
el `preferredVersions.php` de sus blueprints (ADR-0006). La guía **DEBE**
explicar cómo comparar cada bundle, conservar comprobaciones propias, aislar
entornos, mantener las licencias y actualizar las referencias del kit. La
plantilla **DEBE** incluir un `summary` que falle si una comprobación
obligatoria falla, se cancela o se omite. La guía **DEBE** distinguir la
generación de cobertura de su publicación y explicar qué exigir en la regla
de rama, incluidos los controles externos.
*Prueba:* revisión del PR del hito 11 con la salida de la prueba en seco,
revisión de la guía y `tests/Templates/ConsumerTemplatesTest.php`.

---

## 13. Puertas de calidad

Cada puerta corre en CI en cada pull request y una puerta en rojo bloquea la
mezcla. Los umbrales están en la
[ADR-0017](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md), que
sustituye a los de la
[ADR-0005](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0005-cobertura-y-mutacion-al-cien-por-cien.md).

### 13.1 Cobertura

**R-13.1.1** La cobertura de líneas de `src/`, medida con PCOV y con Xdebug
sobre la unión de las suites, y la de métodos, medida con PCOV, **DEBEN**
llegar cada una al 98 % del total. La de métodos no se fija con Xdebug: cuando
el informe trae ramas, php-code-coverage mide cada método por sus ramas y no
por sus líneas, así que cuenta menos métodos cubiertos con el mismo código
ejecutado (ADR-0017, adenda). Las de `src/Build/` y `src/Manifest/`, el código
puro que produce los bundles, **DEBEN** ser del 100 %.
*Prueba:* `tests/Infra/CoverageGateTest.php` y el job `verify` de `ci.yml`.

**R-13.1.2** La cobertura de ramas de `src/`, medida con Xdebug
(`--path-coverage`) en la verificación completa (main, ejecución manual y
publicación) y no en cada PR (ADR-0020), **DEBE** llegar al 95 % del total, y
la de `src/Build/` y `src/Manifest/` al 100 %. La de caminos se informa en el
registro de CI y no bloquea. Una rama inalcanzable se refactoriza, no se
excluye.
*Prueba:* `tests/Infra/CoverageGateTest.php` y el job `verify` de `ci.yml`.

**R-13.1.3** Los umbrales **DEBE** aplicarlos `scripts/coverage-gate.php`
leyendo el informe `.cov` de PHPUnit, no una opción de configuración ni la
costumbre. La cobertura **DEBE** ser la unión de las suites que ejecutan
`src/`, también la de WordPress, que se mide dentro de wp-env con Xdebug, como
hace hoy `make coverage` en los aplicativos, y se une a las demás con
`phpcov merge`. La suite de WordPress **DEBE** usar el mismo PHPUnit del kit,
porque `phpcov merge` solo une informes de la misma versión de
php-code-coverage. El informe de caminos se une solo en la verificación
completa: en el PR, WordPress mide líneas y no caminos (ADR-0020).
*Prueba:* `tests/Infra/CoverageGateTest.php` (falla una unidad por debajo de
cada mínimo y con un informe al 99,9 % cuando el mínimo es el 100 %) y
`tests/Infra/WorkflowPolicyTest.php`, que fija los mínimos de `ci.yml`.

**R-13.1.4** **NO DEBE** haber `@codeCoverageIgnore` de ningún tipo, ni tests
omitidos, incompletos o arriesgados, y PHPUnit **DEBE** fallar con ellos.
*Prueba:* `tests/Infra/SourcePolicyTest.php` y `phpunit.xml.dist`.

**R-13.1.5** La suite `unit` sola **DEBE** llegar a los mínimos de R-13.1.1 en
`src/Build/`, `src/Manifest/` y `src/Cli/` (R-2.3.3), y cubrir el 100 % de las
líneas y los métodos de `src/Build/` y `src/Manifest/` con PCOV, y el 100 % de
sus ramas en la verificación completa con Xdebug (ADR-0020). La CLI no
llama a WordPress: `sync-snippets` delega en `src/Dev/`.
*Prueba:* `tests/Infra/CoverageGateTest.php` y el job `verify` de `ci.yml`.

### 13.2 Mutación

**R-13.2.1** Infection **DEBE** correr sobre `src/`, salvo el adaptador de
R-6.11, con `minMsi: 95` y `minCoveredMsi: 98`. Los mutantes del adaptador van
en `scripts/mutation.php` y se ejecutan contra la suite `wordpress`. Cada
`ignore` de `infection.json5` **DEBE** llevar al lado un comentario que explica
por qué el mutante es equivalente. `@infection-ignore-all` **NO DEBE** aparecer
en `src/`.
*Prueba:* job `verify` de `ci.yml`; `tests/Infra/SourcePolicyTest.php` para los
comentarios y la anotación.

**R-13.2.2** `scripts/mutation.php` es la puerta de mutantes con nombre. Cada
mutante **DEBE** ser una sustitución exacta (`from` → `to`) que aparece una
sola vez en su fichero, lista los tests que deben fallar y se llama como la
propiedad que rompe. Las suites **DEBEN** pasar antes de aplicar ningún
mutante. Un mutante muere si falla alguno de sus tests, y una ejecución que
supera su tiempo cuenta como muerta. Una ejecución en la que no corre ningún
test o un fichero no carga detiene la puerta. Cada módulo de `src/` **DEBE**
tener al menos un mutante, salvo los de la lista `EXEMPT`, que no tienen
lógica.
*Prueba:* `tests/Infra/MutationGateTest.php`.

**R-13.2.3** **DEBEN** existir, como mínimo, estos mutantes con nombre:

| Nombre | Rompe |
|---|---|
| guarda de doble evaluación eliminada | R-4.2.4 |
| `ABSPATH` antes del `namespace` | R-4.2.4 |
| identificador del kit sin reescribir | R-5.1 |
| la comparación de contenido siempre dice cambiado | R-6.4 |
| comentarios no eliminados | R-4.3.1 |
| interpolación con llaves aceptada | R-4.1.3 |
| código de desarrollo dentro del bundle | R-2.3.2 |
| bundle golden alterado | R-4.7.1 |

*Prueba:* `tests/Infra/MutationGateTest.php` comprueba que la lista los
contiene.

### 13.3 Propiedades y fuzzing

**R-13.3.1** `tests/Property/` **DEBE** generar PHP sintácticamente válido al
azar a partir de una gramática (namespaces con y sin llaves, clases, funciones,
atributos, enums, heredoc, nowdoc, HTML en línea, comentarios en cualquier
hueco y nombres del kit). La semilla sale de `SNIPPET_APP_FUZZ_SEED`, que CI
fija y que en local es aleatoria, y **DEBE** imprimirse siempre.
*Prueba:* `tests/Property/GeneratorTest.php` (la gramática produce PHP válido y
la misma semilla da la misma entrada).

**R-13.3.2** Para cada entrada **DEBE** cumplirse que el resultado pasa `php
-l`, que quitar comentarios y reescribir no cambia los tokens no afectados y
que aplicar cada operación dos veces da lo mismo que una.
*Prueba:* `tests/Property/CommentStripperPropertyTest.php`,
`tests/Property/NamespaceRewriterPropertyTest.php`.

**R-13.3.3** Una entrada que falla **DEBE** guardarse como fixture en
`tests/fixtures/fuzz/` y pasar a la suite normal en el PR que la arregla.
*Prueba:* `tests/Infra/FuzzFixturesTest.php` (cada fixture de
`tests/fixtures/fuzz/` la ejecuta la suite normal).

### 13.4 Tests de la infraestructura de tests

**R-13.4.1** La puerta de cobertura **DEBE** fallar por debajo de cada mínimo, la
de mutación si sobrevive un mutante y la comparación golden ante un bundle
alterado.
*Prueba:* `tests/Infra/CoverageGateTest.php`,
`tests/Infra/MutationGateTest.php`, `tests/Infra/GoldenHarnessTest.php`.

---

## 14. CI del kit

**R-14.1** Cada workflow de `.github/workflows/` **DEBE** fijar sus acciones por
SHA completo con la versión en un comentario en la misma línea, declarar
`permissions` mínimos por job, usar `concurrency` con cancelación y poner
`timeout-minutes` en cada job, salvo en el que llama a un workflow reutilizable,
donde GitHub no lo admite y lo ponen los jobs del llamado. Hay dos excepciones
a la concurrencia:
`release.yml`, que no se cancela, y `app-ci.yml`, cuya concurrencia la pone el
workflow que lo llama. Dentro de un workflow reutilizable, el contexto `github`
es el del que llama, y el mismo grupo en los dos bloquearía la ejecución.
`actionlint` y `zizmor` **NO DEBEN** dar avisos.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php` y el job `workflows` de
`ci.yml`.

**R-14.2** `ci.yml` (empuje a `main` y PR) **DEBE** tener estos jobs: `matrix`
(PHP 8.3, 8.4, 8.5 y 8.6, `php -l` y suite `unit`), `verify` (PHPCS, PHPMD,
PHPStan, cobertura con PCOV y con Xdebug, Infection y mutantes con nombre),
`golden`, `wordpress` (wp-env con Code Snippets 3.9.6 y 4.2.0), `consumers`,
`app-ci`, `workflows` y un resumen en `$GITHUB_STEP_SUMMARY`. `dependency-review.yml`
**DEBE** correr en cada PR.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php`.

**R-14.3** El job `consumers` **DEBE** clonar el `main` de cada aplicativo,
instalar el kit desde el checkout del PR como repositorio Composer `path`,
generar su bundle con la CLI y compararlo con el bundle versionado de ese
aplicativo. Antes de instalar el kit, el job **DEBE** fijar
`config.platform.php` a `8.3.0` en su clon, porque los aplicativos sin migrar
lo tienen en `8.1.0` y Composer rechazaría el kit (ADR-0006). Hasta que un
aplicativo migra, todo su resultado es informativo.
Después, el job **DEBE** fallar si su bundle no se genera, tiene diagnósticos o
no pasa `php -l`. La diferencia de bytes con el bundle versionado solo se
informa en el resumen, porque un cambio intencionado del kit todavía no puede
estar en el `main` del aplicativo. `docs/MIGRATION.md` dice cómo se pasa de un
modo a otro.
Los aplicativos privados **DEBEN** clonarse con un token de solo lectura que no
reciben los PR desde forks, y su salida cumple R-4.7.3.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php`.

**R-14.4** `.github/dependabot.yml` **DEBE** revisar cada semana `composer` y
`github-actions`, con grupos.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php`.

---

## 15. Distribución y versiones

**R-15.1** El kit **DEBE** instalarse desde este repositorio de GitHub como
repositorio Composer de tipo `vcs`, en `require-dev` con `^1.0` salvo el
ensayo temporal de R-10.4 con `dev-main#<SHA completo>`. **NO DEBE**
publicarse en Packagist ni en GitHub Packages
([ADR-0002](https://github.com/ateeducacion/wp-snippet-app-kit/blob/main/docs/adr/ADR-0002-se-distribuye-por-repositorio-vcs-y-etiquetas.md)).
*Prueba:* `tests/Templates/ConsumerTemplatesTest.php` (el fragmento de
`composer.json` declara el repositorio `vcs` y `^1.0`).

**R-15.2** Las versiones **DEBEN** ser etiquetas `vX.Y.Z`. Una etiqueta **NO
DEBE** crearse ni empujarse sin autorización explícita de quien mantiene el
kit. `release.yml`, al recibir una etiqueta `v*`, **DEBE** comprobar que
coincide con la primera versión del CHANGELOG, ejecutar la puerta completa y
crear la GitHub Release con la sección del CHANGELOG como notas, todo sobre el
commit al que apuntaba la etiqueta al empujarse: si la etiqueta se mueve, no
se publica. La versión del CHANGELOG, `Init::VERSION` y `KIT_WORKFLOW_VERSION`
de `app-ci.yml` **DEBEN** coincidir.
*Prueba:* `tests/Infra/WorkflowPolicyTest.php` y `tests/Infra/ReleaseTest.php`
(la copia es el commit de la etiqueta; las tres fuentes de la versión
coinciden).

**R-15.3** Las versiones **DEBEN** seguir semver estricto. Es versión mayor
cualquier cambio que obligue a tocar un aplicativo: en el esquema del
manifiesto, en los subcomandos, opciones, códigos de salida o formato de
diagnósticos de la CLI, en los objetivos o variables de `make`, o en las
entradas, salidas o nombres de jobs de `app-ci.yml`. Una versión de parche **NO
DEBE** cambiar los bytes de ningún bundle golden.
*Prueba:* `tests/Infra/ReleaseTest.php`: para una versión de parche,
`release.yml` exige que `tests/fixtures/consumers/`, `tests/fixtures/apps/eje/`
y los bundles versionados de `tests/fixtures/apps/*/snippets/` sean los de la
etiqueta anterior. La suite golden comprueba, sobre ese mismo commit, que el
kit genera cada bundle versionado salvo `expected.diff`; con las fixtures
iguales, el parche genera los mismos bytes que la versión anterior. Un bundle
generado que cambie sin tocar `expected.diff` no se publica.

**R-15.4** `CHANGELOG.md` **DEBE** seguir Keep a Changelog, y cada cambio de
comportamiento **DEBE** tener su entrada, escrita para quien decide si
actualizar.
*Prueba:* `tests/Infra/ChangelogTest.php`.

**R-15.5** El zip de cada versión **NO DEBE** llevar `tests/`, `docs/`
ni `.github/` (`export-ignore` en `.gitattributes`), y **DEBE** llevar
todo lo que usa un aplicativo: `src/`, `bin/`, `schema/`, `make/`, `config/`,
`skills/`, `templates/`, `LICENSE` y `composer.json`.
*Prueba:* `tests/Infra/PackageContentsTest.php` (lista de `git archive HEAD`).

---

## 16. Proceso

**R-16.1** Todo cambio **DEBE** llegar por pull request, con título y
descripción en castellano y mensajes de commit en inglés, todo en Markdown. La
descripción **DEBE** citar los `R-…` que cumple y el test o mutante que lo
demuestra.
*Prueba:* revisión del PR.

**R-16.2** `main` **DEBE** estar protegida por una regla de rama o un ruleset:
todo cambio entra por pull request, los checks obligatorios (`summary`, que
agrega todos los jobs de `ci.yml`) pasan antes de mezclar, y no se permiten
push directo, force push ni borrado de la rama. La aprobación de otra persona
se recomienda, pero con un solo mantenedor no es obligatoria. Las etiquetas
`v*` solo las crea, mueve o borra quien mantiene el repositorio. La regla vive
fuera de git (pregunta abierta 8).
*Prueba:* revisión: la regla vive fuera de git y la comprueba quien administra
el repositorio.

**R-16.3** Una pregunta de diseño **DEBE** resolverse en el PR o en una issue
antes de que el código dé la respuesta por buena. Lo que no esté claro **DEBE**
escribirse como pregunta abierta y **NO DEBE** inventarse.
*Prueba:* revisión del PR.

**R-16.4** Cada `R-…` de este fichero **DEBE** citar al menos una prueba: un
test de `tests/`, un job de un workflow, un fichero de configuración versionado
o, si no se puede automatizar, «revisión». Todo test citado **DEBE** existir,
salvo que su requisito esté en `tests/pending-requirements.list`.
*Prueba:* `tests/Infra/RequirementsTraceTest.php`.

**R-16.5** Un resultado **NO DEBE** darse por hecho sin la salida del comando
que lo demuestra.
*Prueba:* revisión del PR.

**R-16.6** Lo que se versiona **NO DEBE** nombrar un repositorio privado, su
prefijo o su código, ni datos de un despliegue concreto.
`scripts/check-public.php` **DEBE** comprobarlo con reglas genéricas
versionadas y con las reglas privadas de `.local/check-public.rules.json` (en
CI, de un secreto), como hacen los aplicativos (ADR-0030 de `wp-eventos`). Las
reglas privadas no se versionan, porque publicarían lo que buscan.
*Prueba:* job `verify` de `ci.yml`; `tests/Infra/CheckPublicTest.php`.

---

## 17. Hitos

Cada hito es un pull request pequeño que deja `main` en verde con todas las
puertas activas desde su primer commit. Un subcomando llega con lo que copia,
porque sin ello no habría nada que probar: `skills:*` con las skills e `init`
con las plantillas.

| Hito | Contenido | Requisitos |
|---|---|---|
| 1 | Este documento, el inventario y las ADR 0001 a 0005 | — |
| 2 | Andamiaje y CI del kit | §2, §13, §14, R-16.4, R-16.6 |
| 3 | Manifiesto y esquema | §3 |
| 4 | Empaquetador con pruebas golden | §4 |
| 5 | Reescritura de namespace | §5 |
| 6 | Sincronización | §6 |
| 7 | CLI y job `consumers` | §7 salvo `skills:*` e `init`, R-14.2, R-14.3 |
| 8 | Makefile común y presets | §8, §9 |
| 9 | Workflow reutilizable | §10 |
| 10 | Skills | §11 y `skills:sync`, `skills:check` (R-7.2) |
| 11 | Plantillas y guía de migración | §12, §15 e `init` (R-7.5) |

Para proponer `v1.0.0`: `tests/pending-requirements.list` vacío; los mínimos de
la ADR-0017 (98 % de líneas y métodos con PCOV, 95 % de ramas con Xdebug, los
caminos solo informativos, el 100 % de líneas, métodos y ramas de
`src/Build/` y `src/Manifest/`, MSI 95 % y Covered MSI 98 %) y todos los
mutantes con nombre muertos; golden de los cuatro aplicativos públicos con cada
diferencia declarada; integración con Code Snippets en verde con las dos
versiones; CI en verde en PHP 8.3–8.6, incluida la verificación completa de la
ADR-0020 sobre el commit exacto que se publica; `MIGRATION.md` probado en seco;
entrada `1.0.0` del CHANGELOG preparada y la etiqueta **sin crear**.

---

## 18. Preguntas abiertas

1. **Versión de Code Snippets en producción.** *Resuelta:* los dos sitios de
   destino tienen Code Snippets 3.9.6 con WordPress 6.9.5 (comprobado el
   2026-12-08 en el `readme.txt` público del plugin y en el feed). wp-env
   instala la última estable, hoy 4.2.0. Se mantiene la matriz de R-6.7 con las
   dos versiones: 3.9.6 es la de producción y 4.2.0, la que llegará al
   actualizar. *Decidido* en el PR #14: el `.wp-env.json` del kit fija Code
   Snippets 3.9.6, y con ella WordPress 6.9.5 (ADR-0008), hasta que producción
   se actualice. La plantilla no lleva `.wp-env.json` (R-12.1); la versión que
   fija cada aplicativo queda para su PR de migración.
2. **Interpolaciones en eventos, procedimientos y el aplicativo privado (D-02).** Con el arreglo
   de formación, esos tres no pueden generar su bundle sin tocar antes su
   código (6, 7 y 4 casos). Propuesta: el golden las declara como diagnósticos
   esperados y cada aplicativo las corrige en su PR de migración. Se descarta
   una opción para desactivar el rechazo.
3. **La reescritura de namespace no tiene entrada real en 1.x.** Sin
   `src/Runtime/` (R-1.3), solo la ejercitan las fixtures. Propuesta: hacerla
   igualmente, como pide el encargo. La alternativa es aplazarla a la fase de
   runtime.
4. **PHPUnit no hereda configuración.** Propuesta: plantilla de
   `phpunit.xml.dist` de diez líneas y bootstrap común en el kit.
5. **Infection y PHP 8.1.** *Resuelta:* con PHP 8.3 como mínimo (ADR-0006),
   PHPUnit 12 e Infection 0.35 van juntos en `require-dev`, sin `tools/`.
6. **`snippet-check` dentro de `sync-snippets`.** Hoy son dos objetivos y la
   comprobación no corre en CI. *Resuelta:* siguen siendo dos subcomandos,
   `sync-snippets` y `check-snippets`, porque la comprobación necesita una
   petición nueva (R-6.9). El objetivo `sync-snippets` del `Makefile` común
   (R-8.1) lanza los dos seguidos, cada uno con su `wp eval-file`, y el
   workflow reutilizable (§10) puede correr la comprobación.
7. **Bundle de una librería de terceros (D-07).** Propuesta: fuera de 1.x. El
   aplicativo que lo necesita conserva su script y redefine su objetivo.
8. **Regla de rama del kit y nombres de los checks.** *Resuelta:* `main` tiene
   un ruleset con pull request obligatorio, el check `summary` y sin push
   directo, force push ni borrado; las etiquetas `v*` quedan restringidas a
   quien mantiene el repositorio (R-16.2). Al pasar a `app-ci.yml`, los checks
   obligatorios de cada aplicativo cambian de nombre (`lint` pasa a
   `ci / lint`) y hay que actualizar su regla: eso es de quien administra cada
   repositorio.
9. **Aplicativo privado en el job `consumers`.** Hace falta un token de solo
   lectura (una GitHub App o un token de grano fino) guardado como secreto del
   kit. ¿Se crea?
10. **Runners.** Los aplicativos eligen runner con una variable
    (`<PREFIJO>_RUNNER`) por si la facturación bloquea los de GitHub. El kit es
    público y un runner propio en un repositorio público ejecutaría código de
    forks. Propuesta: el CI del kit solo en runners de GitHub, y `runner` como
    entrada de `app-ci.yml` para los aplicativos.
11. **Cobertura de caminos al 100 %.** Con varios `if` independientes en una
    función, el número de caminos crece rápido y algunos pueden ser
    imposibles. Resuelta en la ADR-0017: los caminos se informan y no
    bloquean.
12. **Vista previa de Playground.** Hoy carga `scripts/` desde git, sin
    `vendor/`. Tras migrar, el blueprint tendrá que traer también `src/Dev/`
    del kit, en el commit que fija `composer.lock` (R-6.1). Lo resuelve
    `MIGRATION.md`.
13. **Dependabot y el repositorio `vcs`.** Falta comprobar en el piloto que
    Dependabot abre PR para un paquete de un repositorio `vcs` y para la
    referencia por etiqueta de un workflow reutilizable. Si no lo hace, la
    plantilla necesitará otro mecanismo de actualización.
14. **La ADR-0002 de cada aplicativo.** En formación y psicología dice «se
    hereda la plataforma» y quedaría sustituida; en eventos y procedimientos
    trata de la sincronización, que el kit conserva, y recibiría una adenda
    (ADR-0001). Lo hace cada aplicativo en su PR de migración.
15. **Versión de PHP en producción.** *Resuelta por confirmación, no por
    medida:* el servidor no la publica, y quien mantiene el kit confirma el
    2026-12-08 que es la 8.3 o posterior. El kit y los bundles toman 8.3 como
    mínimo (ADR-0006). Mirarla en «Salud del sitio» de cada destino la
    convertiría en medida.
16. **PHPCompatibility y PHP 8.** La última versión estable, la 9.3.5, no tiene
    reglas posteriores a PHP 7.4, así que `testVersion` `8.3-` no detecta una
    función de 8.4 en el código de un aplicativo. La 10 está en
    `10.0.0-alpha3`. Propuesta: seguir con la 9.3.5 y pasar a la 10 cuando sea
    estable; en el kit, el suelo lo garantiza la matriz (R-2.1.2).
