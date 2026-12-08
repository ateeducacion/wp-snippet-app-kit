---
id: ADR-0001
title: "El kit sustituye al andamiaje copiado entre aplicativos"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: [ADR-0002, ADR-0003, ADR-0004, ADR-0005]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0001: El kit sustituye al andamiaje copiado entre aplicativos

## Estado

Propuesta

## Contexto

Cinco aplicativos de WordPress comparten la misma forma de trabajar. En
producción solo se puede pegar código en el plugin Code Snippets: no hay
plugins propios, ni mu-plugins, ni Composer, ni subida de ficheros, y por tanto
tampoco `vendor/` (ADR-0001 de `wp-eventos`,
`docs/adr/ADR-0001-repo-entorno-desarrollo-no-plugin.md` en `8912227992b9`).
Cada repositorio es un entorno de desarrollo que genera uno o varios snippets
y los sincroniza con un WordPress local.

El andamiaje que lo hace posible (empaquetador, sincronización, comprobaciones,
`Makefile`, CI, skills de agentes) ha pasado de un repositorio a otro por
copia. Formación lo copió de eventos y psicología de formación, y cada uno lo
dejó escrito en su ADR-0002 (`wp-formacion` en `5f7529a36fd3`,
`wp-psicologia-educativa` en `bf0c12aa8f2f`). La de psicología anota el precio
entre sus consecuencias negativas: «las mejoras de la plataforma hay que
llevarlas a mano de un repositorio a otro».

Ese precio está medido en el
[inventario de los empaquetadores](../inventario-empaquetadores.md):

- La guarda por clase que exige Code Snippets 4 al volver a guardar un snippet
  activo (ADR-0046 de `wp-procedimientos`) está en tres de los cinco
  empaquetadores, con dos implementaciones distintas. Eventos y el aplicativo
  privado no la tienen (D-01).
- El rechazo de las interpolaciones `{$x}`, que el validador de Code Snippets
  no sabe contar, solo está en dos (D-02). Los otros tres tienen hoy 17
  interpolaciones en su código.
- Hay tres formas de limpiar los espacios que deja un comentario (D-03), y dos
  de ellas pueden pegar `<?php` con `?>` (G-02).
- `scripts/lib/snippet-sync.php` es la misma biblioteca en cuatro repositorios,
  con el prefijo cambiado.

Ninguna de esas piezas tiene pruebas propias. Solo se prueban de forma
indirecta, cuando el bundle generado funciona en wp-env.

## Problema

¿Cómo se comparte el andamiaje entre los aplicativos para que un arreglo
llegue a todos con una revisión, sin romper la regla de que en producción solo
hay Code Snippets?

## Factores de decisión

- **Producción no tiene Composer.** Nada de lo compartido puede ser una
  dependencia del bundle al ejecutarse. Si algún día se comparte código de
  ejecución, tendrá que viajar dentro del bundle (ADR-0003).
- **Un arreglo, una revisión.** Un cambio en el empaquetador se revisa y se
  prueba una vez, no cinco.
- **Cada aplicativo sigue mandando en lo suyo.** Tiene que poder redefinir un
  objetivo de `make` o conservar un script propio.
- **El kit es público** y uno de los aplicativos no lo es. Nada del privado
  puede acabar en este repositorio.
- **La migración cuesta.** El primer bundle que genere el kit no será idéntico
  al actual en ningún aplicativo (inventario, «Cuánto cambiaría cada bundle»).
- **Quien trabaja en los aplicativos no siempre viene de desarrollo**, y lo
  hace desde macOS o Windows. Una orden más (`composer install`) es asumible;
  un flujo nuevo con submódulos, no.

## Alternativas consideradas

### Opción 1: seguir copiando

No cuesta migrar. Cada mejora se lleva a mano y, como muestra el inventario,
unas veces llega y otras no. Con cada aplicativo nuevo hay una copia más que
mantener.

### Opción 2: submódulo o subtree de git

Comparte el código sin un gestor de paquetes. Pero fija las versiones por
commit en lugar de por número, un clon sin `--recurse-submodules` queda roto, y
tanto la vista previa de Playground como la CI tendrían que aprender a
inicializarlo. El subtree evita eso a cambio de devolver la copia, solo que
mejor organizada.

### Opción 3: paquete de Composer de desarrollo

Un repositorio con el empaquetador, la sincronización, una línea de órdenes, un
`Makefile` común, presets de calidad, un workflow reutilizable, las skills
transversales y las plantillas de un aplicativo nuevo. Cada aplicativo lo
declara en `require-dev` y lo actualiza como cualquier otra dependencia, con
Dependabot. Los aplicativos ya usan Composer en desarrollo para PHPUnit y
PHPCS, así que no añade herramientas.

Contras: es un repositorio más, con versiones y CI propios, y un fallo suyo
llega a cinco CI a la vez. Por eso la ADR-0005 le pide un listón de pruebas más
alto que el de los aplicativos.

### Opción 4: plugin o mu-plugin compartido

Producción no los admite. Descartada sin más.

### Opción 5: paquete de npm

Los aplicativos ya tienen `package.json`, pero todo el andamiaje está escrito
en PHP y el encargo lo excluye.

## Decisión

Haremos la opción 3: `ateeducacion/wp-snippet-app-kit`, un paquete de Composer
de desarrollo con licencia GPL-3.0, que no es un plugin de WordPress.

En 1.x el kit contiene solo código de construcción y de desarrollo. Lo que se
ejecuta en producción y hoy está repetido en los aplicativos (roles, el marco
de la página, assets, bloqueo de edición) se queda en cada aplicativo hasta que
una ADR decida otra cosa. La ADR-0003 deja preparado el camino para
compartirlo.

El alcance de 1.x y sus límites son los de [`REQUIREMENTS.md`](../../REQUIREMENTS.md).
Se quedan fuera, y siguen en cada aplicativo: el catálogo de centros, las
comprobaciones de publicación con sus reglas privadas, las skills propias
(`changelog`, `profiler` y las del privado) y el empaquetador de una librería
de terceros del aplicativo privado (D-07).

Cada aplicativo deja constancia de la migración en su propio PR, porque este
repositorio no los modifica. En formación y psicología, la ADR-0002 («se hereda
la plataforma») pasa a estar sustituida por una ADR nueva que remite a esta.
En eventos y procedimientos, la ADR-0002 trata del mecanismo de sincronización,
que el kit conserva. Recibe una adenda que dice que la implementación pasa al
kit.

## Consecuencias

### Positivas

- Un arreglo del empaquetador llega a todos los aplicativos con una versión
  del kit y un PR de Dependabot en cada uno.
- Eventos y el privado reciben las guardas por clase que hoy les faltan, y los
  cinco, los arreglos de G-01 a G-14 del inventario.
- El empaquetador y la sincronización pasan a tener pruebas propias: golden
  contra los bundles de producción, propiedades, mutación e integración con
  Code Snippets (ADR-0005).
- Un aplicativo nuevo empieza con `snippet-app init` en vez de copiar el
  último.

### Negativas

- Hay un repositorio más que mantener y versionar, y un fallo del kit rompe la
  CI de cinco repositorios. Lo mitigan el semver estricto (ADR-0002) y el job
  `consumers`, que prueba cada aplicativo antes de publicar una versión.
- El primer bundle que genera el kit cambia en todos los aplicativos y obliga a
  un despliegue completo de cada uno.
- Eventos, procedimientos y el privado tienen que quitar sus interpolaciones
  `{$x}` antes de poder generar el bundle con el kit (pregunta abierta 2 de
  `REQUIREMENTS.md`).
- Si los aplicativos adoptan el workflow reutilizable, los checks obligatorios
  de su regla de rama (ADR-0034 de `wp-eventos`) cambian de nombre y hay que
  actualizar la regla en cada uno.
- La vista previa de Playground de cada aplicativo tendrá que cargar también
  los ficheros del kit.

### Neutras

- Lo que no se comparte no cambia: cada aplicativo conserva su código, sus
  snippets sueltos, sus tests y sus ADR.
- El kit no cambia lo que se despliega ni cómo se despliega (Code Snippets y
  `@erseco/code-snippets-client`).
