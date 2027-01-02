# Migrar un aplicativo al kit

El objetivo es sustituir las herramientas de desarrollo de un aplicativo
existente y conservar lo que ejecuta WordPress. Haga la migración en un PR
del aplicativo. Producción sigue recibiendo los snippets, incluidos los
sueltos, sin Composer ni `vendor/`. Para empezar un aplicativo nuevo,
vea [el README](../README.md).

El piloto fue [Psicología educativa](https://github.com/ateeducacion/wp-psicologia-educativa/pull/37).
La primera prueba en seco terminó con `make check` y `make up` en verde en
una rama local sin publicar. Los ejemplos siguientes incorporan también
lo aprendido en los otros cinco consumidores.

> **Elija la referencia antes de empezar.** La etiqueta `v1.0.0` permite
> migrar el empaquetado y la sincronización. La selección de salidas, los
> shortcodes del manifiesto, `wp-env-checks`, `check-plugin` y `check-kit`
> se incorporan en el código de `1.1.0`. Verifique que la etiqueta existe
> antes de usarla. El paso 2 explica cómo ensayar una revisión integrada
> mientras falta su etiqueta.

## 0. Registrar el punto de partida

1. Reserve un entorno de datos sintéticos. Un worktree no reserva ni los
   puertos ni la base de datos. Verifique la URL y el propietario de los
   contenedores antes de provisionar. Intercepte el correo. Deje al margen
   las credenciales, los datos de despliegue y las órdenes de publicación.
2. Anote el SHA de la rama principal, las versiones de PHP, Composer, Node,
   wp-env, WordPress y Code Snippets, y el resultado de `make check`. Si hay
   fallos, reprodúzcalos en esa revisión con el mismo analizador. Guarde la
   salida para distinguirlos de las regresiones.
3. En un checkout limpio, regenere los bundles con el empaquetador anterior.
   Compare los ficheros versionados y guarde una copia de **todo** `snippets/`
   fuera del proyecto. Anote las cabeceras, el orden de carga y qué código
   comprueba cada registro de WordPress.
4. Inventaríe las recetas, los tests, las skills con sus licencias, las tareas
   periódicas y los controles obligatorios de GitHub (paso 10). Compruebe
   también los PR abiertos que cambian las mismas salidas.

## 1. PHP 8.3 en cinco sitios

Use Composer 2 y PHP 8.3 para comparar los dos entornos. El kit requiere al
menos esa versión (ADR-0006). Alinee los siguientes valores con el mínimo de
producción y revise también el `phpVersion` de `.wp-env.json`. En los runners
de GitHub, `app-ci.yml` comprueba cada bundle con el PHP del manifiesto.

| Dónde | Clave | Valor |
|---|---|---|
| `composer.json` | `require.php` | `>=8.3` |
| `composer.json` | `config.platform.php` | `8.3.0` |
| `.phpcs.xml.dist` | `testVersion` | `8.3-` |
| `snippet-app.json` (paso 3) | `php` | `8.3` |
| `blueprint*.json` | `preferredVersions.php` | `8.3` |

Tras el paso 6 manda el `testVersion` del preset del kit, que es `8.3-`, pero
conviene que el del aplicativo no diga otra cosa. Busque también otros
`8.1` que queden en el repositorio (`git grep -n '8\.1'`). En el piloto, los
dos de `composer.json` estaban en 8.1 y `testVersion` en `8.1-`, y los
blueprints ya iban en 8.3. Además quedaban la cabecera `Requires PHP` del
envoltorio de Plugin Check y la documentación para quien empieza.

## 2. Instalar el kit

Copie en el `composer.json` del aplicativo lo que trae
`templates/consumer/composer.json` del kit: el repositorio `vcs`, el kit en
`require-dev` con `^1.0` y las versiones de las herramientas que corre el CI.
No hace falta Packagist (ADR-0002).

```sh
composer config repositories.kit vcs https://github.com/ateeducacion/wp-snippet-app-kit
composer require --dev 'ateeducacion/wp-snippet-app-kit:^1.0'
```

Conserve las herramientas propias y las entradas de `repositories` y
`allow-plugins` que necesiten. Versione `composer.lock`. Compruebe qué versión
resolvió Composer con `composer show ateeducacion/wp-snippet-app-kit`.
En los jobs que instalan las dependencias, limite `COMPOSER_AUTH` al paso que
lo necesita, con el token de lectura del job. Así se evitan los límites de
la API anónima. No guarde credenciales en el repositorio.

En su equipo puede ver este error aunque la versión exista:

```text
Root composer.json requires ateeducacion/wp-snippet-app-kit ^1.0, found
ateeducacion/wp-snippet-app-kit[dev-main] but it does not match the constraint.
```

Aparece cuando se agota el límite de la API de GitHub para peticiones sin
identificar, 60 por hora y dirección IP. Composer pasa a leer el repositorio
con git y por esa vía no encuentra las etiquetas del kit. Espere a que se
renueve el límite o dé un token a Composer, una sola vez por equipo:

```sh
composer config --global github-oauth.github.com "$(gh auth token)"
```

El token queda en texto plano en el `auth.json` global de Composer. Como el
kit es público, basta uno propio sin permisos en lugar del de `gh`.

### Mientras se prepara una versión

La política normal es usar etiquetas. La excepción de
[R-10.4 y R-15.1](../REQUIREMENTS.md) se limita a probar una migración en
borrador. Antes de usarla, verifique en una instalación limpia y en CI
que las tres fuentes permiten fijar el **mismo commit ya integrado** en
`main` del kit. Use su SHA-256 completo, de 64 caracteres.

| Referencia | Versión publicada | Ensayo de un borrador |
|---|---|---|
| `require-dev` | `^1.0` con el lock actualizado | `dev-main#<SHA>` |
| `composer.lock` e instalación | versión resuelta y sus referencias | `dev-main` con ese SHA en `source` y `dist` |
| `app-ci.yml` | `@vX.Y.Z` compatible | `@<SHA>` literal |
| ZIP de Playground, si existe | `/archive/refs/tags/vX.Y.Z.zip` del lock | `/archive/<SHA>.zip` |

Si ha copiado el workflow de `init`, sustituya la etiqueta que escribe por
el SHA verificado. Compruebe la descarga del ZIP y el SHA del workflow que
registró la ejecución. Un `dev-main` sin commit, una rama de trabajo y un
repositorio Composer de tipo `path` dejan la prueba sin una referencia
reproducible.
Si falla alguna de las tres vías, conserve el código local y detalle qué
versión hace falta. Al publicarse la versión, vuelva a las etiquetas
siguiendo el paso 8.

## 3. El manifiesto, `snippet-app.json`

El manifiesto es el contrato del aplicativo (§3 de `REQUIREMENTS.md`).
Puede generarlo con `init` o prepararlo a mano.

- Para aprovechar la plantilla, ejecute `init` en un directorio vacío y copie
  el `snippet-app.json` que valide contra el esquema.

  ```sh
  cli="$PWD/vendor/bin/snippet-app"
  plantilla=$(mktemp -d)
  (cd "$plantilla" && "$cli" init --name='Mi aplicativo' --slug=mi-aplicativo --prefix=mia --namespace=Mia)
  ```

  En el propio aplicativo, `init` se niega si ya existe alguno de sus
  ficheros, como `.github/dependabot.yml`, porque no sobrescribe nada. Lo que
  escribe en el directorio vacío sirve también para los pasos 5 y 7.
- A mano, con `"$schema": "vendor/ateeducacion/wp-snippet-app-kit/schema/snippet-app.schema.json"`
  para que el editor lo valide.

Revise las claves con el empaquetador y la provisión actuales a la vista.

- `source`, la carpeta de `src/` con el código, y `bundles`, uno por cada
  fichero que genera. Conserve la cabecera de Code Snippets (`header`).
  Para el código revise `boot`, `ignore` y los assets. Para la ayuda HTML
  revise `html`, `images` y `function`.
- `snippets`, la carpeta de los snippets sueltos y su etiqueta en Code
  Snippets.
- `wp_env`, el montaje del repositorio en wp-env y sus dos puertos. Tienen que
  ser los de `.wp-env.json`, y `snippet-app check` lo comprueba.
- `provision`, los scripts que `make provision` ejecuta en orden con
  `wp eval-file`, después de sincronizar los snippets.
- `check`, las clases, funciones, constantes, tipos de contenido, taxonomías
  y shortcodes que deben existir tras la carga. Use solo nombres. Las rutas
  REST, los hooks y las decisiones de autorización se prueban en el aplicativo.

En Formación, el sincronizador anterior comprobaba `fmc_scope` además de
`fmc_design` y `fmc_register_roles`. Una prueba de la clase principal por sí
sola habría perdido ese control. En Dotaciones, la verificación de
`Dot\PublicFront\Page` y del shortcode se declara así dentro de `check`,
junto a los demás registros.

```json
{
  "classes": ["Dot\\App", "Dot\\PublicFront\\Page"],
  "functions": ["dot_register_roles"],
  "shortcodes": ["dot_allocations"]
}
```

`make sync-snippets` guarda los snippets y ejecuta `check-snippets` en otra
petición de WordPress. Así se comprueba lo que se acaba de activar, después
de `init`, antes de ejecutar los scripts de `provision`. Un registro ausente
debe detener la cadena.

Los manifiestos de prueba de los aplicativos públicos están en
`tests/fixtures/consumers/<aplicativo>/snippet-app.json` (el del piloto, en
`psicologia-educativa/`). No están en `vendor/`, porque el zip de una versión
no lleva `tests/`. Sirven de punto de partida para generar los bundles.
Tienen `provision` vacío y conservan la descripción de la revisión original.
En el piloto, `provision` quedó con
`scripts/provision-roles.php` y `scripts/seed-demo.php`, los dos pasos que su
`make provision` hacía después de los snippets. La descripción dejó de pedir
`php build/pack-snippet.php` y pasó a decir `make bundle`.

## 4. Generar los bundles con el kit

```sh
vendor/bin/snippet-app bundle
git diff --stat snippets/
```

Compare, fichero por fichero, con las copias del paso 0. Inspeccione la
cabecera de Code Snippets, las guardas de carga, los recursos incrustados,
el orden del código, los tipos de fin de línea y los ficheros que ya no se
generan. Compruebe por separado los snippets sueltos. Si compara tokens de
PHP, conserve las cadenas y el contenido de los comentarios relevantes.
Un diff de espacios no demuestra por sí solo el comportamiento.

Los `expected.diff` de `tests/fixtures/consumers/` corresponden a revisiones
concretas. En el piloto la descripción pasó a indicar `make bundle` y hubo
dos cambios de espacios. En [Formación](https://github.com/ateeducacion/wp-formacion/pull/136)
la ayuda HTML con sus imágenes coincidió byte a byte. La [comparación de
Dotaciones](../tests/fixtures/consumers/dotaciones/expected.diff) conserva
la descripción del commit de origen y declara siete espacios finales y una
línea en blanco eliminados. Si cambia la descripción para explicar el nuevo
proceso de generación, compruebe esa diferencia aparte. Pruebe también la
activación, el guardado y una segunda sincronización.

Genere dos veces, compare las sumas de cada salida y ejecute
`vendor/bin/snippet-app bundle --check`. Si el aplicativo prepara sus propias
capturas, pruebe también el caso de una imagen nueva que aún falta.

```sh
vendor/bin/snippet-app bundle --only=snippets/fmc-formacion-app.bundle.php
vendor/bin/snippet-app bundle --check --only=snippets/fmc-formacion-app.bundle.php
# Arranque Playground, tome las capturas y después regenere todo.
make bundle
vendor/bin/snippet-app bundle --check
```

`--only` se puede repetir. Indica una ruta de salida exacta del manifiesto.
Con `--check` solo se comparan las salidas elegidas y nunca se escribe.
Una ruta desconocida falla. Se conservan las comprobaciones estructurales y
de colisiones de todo el manifiesto. La ayuda sin seleccionar puede carecer
de imágenes y queda intacta. El último paso completo sí exige cada imagen.

Si `bundle` falla, cada diagnóstico dice fichero, línea y qué hacer. Lo más
habitual es algo que el empaquetador propio dejaba pasar sin avisar (R-4.1.3).

El kit lee `load-order.php` como lista literal (ADR-0018).
Si el diagnóstico dice `tiene que ser una lista literal; aquí hay …`,
escríbalo como una lista de cadenas, `return array( 'A.php', 'B.php' );` o
`return [ 'A.php', 'B.php' ];`, en el mismo orden. El `bootstrap.php` lo sigue
cargando.

Localice los usos del empaquetador anterior con `git grep -n pack-snippet`.
Sustituya los que sigan ejecutándolo, incluidos los de las capturas y los
blueprints. Retire los scripts locales una vez probados los sustitutos.
Actualice las instrucciones y documente la decisión con una adenda si la
ADR anterior ya está aceptada.

## 5. El `Makefile`

Los objetivos comunes vienen del kit. El `Makefile` del aplicativo empieza
como `templates/consumer/Makefile` y conserva después del `include` solo
las recetas específicas del aplicativo.

```make
SNIPPET_APP_OVERRIDES =
SNIPPET_APP_CHECK = check-public check-provision test-js

include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk
```

- Compruebe `make help` y retire las recetas que el kit ya ejecuta por el
  aplicativo, por ejemplo `bundle`, `provision`, `sync-snippets`,
  `check-snippets`, `test` y `coverage`.
- Uno que el aplicativo hace distinto se nombra en `SNIPPET_APP_OVERRIDES` y
  se escribe después del `include`.
- Las comprobaciones propias que `make check` debe correr antes de los tests
  van en `SNIPPET_APP_CHECK`.
- Lo que `make up` imprimía de más va en un objetivo `up-info::`, con dos
  puntos dobles, que el `up` del kit llama al final.
- `APP_URL` sustituye a la variable propia de la dirección de un subsitio, que
  en el piloto era `PSE_URL`.

En Formación, `start-if-not-running` abre el almacén local para que wp-env
pueda copiar los ficheros de prueba. `test` y `coverage` añaden ese mismo
prerrequisito sin copiar la receta del kit. El generador de un PDF, sus
fuentes, licencias y orden de carga también pueden pertenecer al aplicativo.
Conserve sus objetivos y pruebas específicas.

### Plugin Check y pruebas sobre el entorno provisionado

Para un aplicativo que ya pasa Plugin Check, asigne un identificador
exclusivo antes del `include` y defina el objetivo que llama el CI después.

```make
PLUGIN_CHECK_SLUG = mia-snippets
include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk

.PHONY: check-wp-env
check-wp-env: check-plugin
```

El kit instala o activa Plugin Check, prepara un envoltorio temporal y
comprueba la salida estándar de una sola ejecución. Un error de la orden,
un informe vacío, incoherente o desconocido, o hallazgos de error o aviso
hacen fallar el objetivo. Solo si la política existente ya omite avisos,
`PLUGIN_CHECK_IGNORE_WARNINGS = 1` pasa `--ignore-warnings` a WP-CLI.
Revise las exclusiones y la matriz de pruebas de `tests/Make/` antes de
retirar el antiguo analizador.

Añada a `check-wp-env` las pruebas de ámbito o navegador obligatorias.
Declare el orden si comparten estado. En una prueba de provisión, sustituya
`WP_ENV` y `SNIPPET_APP` por dobles y permita que el `make` recursivo se
ejecute. Fallar `check-snippets` debe impedir que se creen datos de muestra.
Compruebe el orden de los dos blueprints por separado.

## 6. Presets de calidad

- En `.phpcs.xml.dist` conserve las rutas de código y las capacidades
  propias con `extend="true"`. Referencie
  `vendor/ateeducacion/wp-snippet-app-kit/config/phpcs.xml`. Quite una ruta
  solo cuando se haya retirado el último fichero que analizaba.
- En `phpmd.xml` mantenga las exclusiones propias y referencie
  `vendor/ateeducacion/wp-snippet-app-kit/config/phpmd.xml`. Justifique
  cualquier entrada de `phpmd.baseline.xml` con el mismo aviso sobre el
  código anterior, la misma versión del analizador y las mismas reglas.
  Elimine las de los scripts que hayan desaparecido.
- Copie `config/phpunit.xml.dist` y conserve las suites del aplicativo. Si el
  bootstrap local solo cargaba el código y los snippets sueltos, puede usar
  el del kit. Si preparaba datos o dobles, requiera el del kit primero y
  conserve esa preparación. Compare las pruebas ejecutadas y las omitidas.
  Para retirar una prueba indique qué caso del kit asume su responsabilidad
  y qué prueba de integración queda en el aplicativo.

## 7. CI y Playground

### Qué se ejecuta en cada job

Use el `ci.yml` generado por `init` como referencia. El workflow común corre
`composer validate`, PHPCS, PHPMD, `php -l`, `bundle --check` y PHPUnit con
cobertura en wp-env. Las entradas y sus valores por defecto están en el
[README](../README.md#ci-de-un-aplicativo). Los objetivos añadidos localmente
a `SNIPPET_APP_CHECK` necesitan también una llamada explícita en CI.

| Tarea | Dónde ejecutarla |
|---|---|
| `make check-kit`, privacidad, orden de provisión, JSON y JavaScript | Job propio tras instalar dependencias |
| Plugin Check y pruebas de acceso con datos de demostración | `make check-wp-env`, con `wp-env-checks: true` en la llamada común |
| PHPUnit y cobertura PHP | Job `test` del workflow común |
| Informe SARIF y comparación con `main` | Conservar el informe, la categoría de Code Scanning y la ejecución periódica si existían |
| Vista previa y publicación de capturas | Workflows separados, con los permisos mínimos de cada operación |

Al compartir el job, PHPUnit y Plugin Check necesitan una sola provisión.
`make coverage` puede volver a llamar a `wp-env start` para activar Xdebug.
El sitio con la demostración y la base de pruebas de `tests-cli` son distintos.
Una captura independiente puede seguir necesitando su propio entorno.

### Un resumen que falle cuando debe

El `summary` de la plantilla se ejecuta con `if: always()` y solo pasa si
el workflow común termina en `success`. Añada los jobs propios obligatorios
a `needs` y `env` y compruebe cada resultado en `run`. Este ejemplo recorre
los resultados de dos jobs obligatorios, `ci` y `checks`.

```yaml
  summary:
    name: summary
    if: always()
    needs: [ci, checks]
    runs-on: ubuntu-latest
    timeout-minutes: 5
    permissions: {}
    steps:
      - name: Comprobar resultados
        env:
          CI: ${{ needs.ci.result }}
          CHECKS: ${{ needs.checks.result }}
        run: |
          for result in "$CI" "$CHECKS"; do
            [ "$result" = success ] || exit 1
          done
```

Pruebe `failure`, `cancelled` y `skipped` de cada dependencia. Un job con
`if` que lo omite en borradores o un filtro de rutas puede dejar sin prueba
el PR. Si una comprobación es obligatoria, debe ejecutarse también ahí. El
resumen solo ve las dependencias de su propio workflow.

**Cobertura.** Exija que las pruebas pasen, que los informes sean válidos
y tengan contenido, y que se guarden los artefactos con
`if-no-files-found: error`. Si la publicación en Codecov es informativa,
limite `continue-on-error` y `fail_ci_if_error: false` al envío. Mantenga los
umbrales y las entregas obligatorias que ya tenga el aplicativo. Un estado
externo como `codecov/patch` tiene su propia política, fuera del resumen.

### Runners y limpieza

En los runners de GitHub cada job tiene su máquina. En una máquina propia,
coordine todos los jobs que compartan puertos, incluido el de capturas.
El grupo por número de PR solo evita solapamientos del mismo PR. Si la
etiqueta propia incluye `self-hosted`, esta llamada a nivel de job reserva
el grupo para todo el repositorio. Repita el mismo grupo en las capturas.

```yaml
  ci:
    concurrency:
      group: ${{ contains(vars.PSE_RUNNER || '', 'self-hosted') && !github.event.pull_request.head.repo.fork && format('wp-env-{0}', github.repository) || format('wp-env-{0}-{1}', github.repository, github.run_id) }}
      cancel-in-progress: false
    uses: ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml@vX.Y.Z
    permissions:
      contents: read
    with:
      runner: ${{ github.event.pull_request.head.repo.fork && 'ubuntu-latest' || vars.PSE_RUNNER || 'ubuntu-latest' }}
      wp-env-checks: true
```

Sustituya `vX.Y.Z` por una revisión con esa entrada. Si usa otra etiqueta
para una máquina propia, adapte la condición. Una variable configurada
también puede señalar a `ubuntu-latest`. Los PR externos deben ejecutarse
en máquinas aisladas, incluidos los jobs propios. En un runner persistente
evite también la cancelación automática a nivel de workflow. Si dos jobs
de una ejecución comparten entorno, use `needs` para ordenar su trabajo.

El grupo admite una ejecución pendiente por defecto. Si se reemplaza una
pendiente, relance el control del commit afectado. El workflow intenta
`make down` si llegó a intentar el arranque. Una cancelación forzada puede
impedirlo. Compruebe entonces a qué ejecución pertenece cada contenedor
antes de intervenir. Los grupos de repositorios distintos no coordinan
los mismos puertos entre sí.

### Capturas y vistas previas

En [Dotaciones](https://github.com/ateeducacion/wp-dotaciones/pull/18),
`make check-scope` comprueba que cada perfil solo ve sus centros, también
por URL directa. Esa comprobación es obligatoria aunque no se publiquen
imágenes. Instale antes las dependencias, incluido Chromium cuando proceda.

Capture el código del PR con permiso de lectura. Para publicar y retirar la
galería, use código de confianza de la rama principal y un runner aislado
que no haya ejecutado el PR. Trate el ZIP como datos. Valide los nombres,
los tipos y tamaños, la lista de imágenes permitidas y el formato real.
Comprobar estructura y CRC de un PNG no equivale a decodificar sus píxeles.
Compruebe el PR y el SHA de la captura antes de escribir, conserve el texto
ajeno a la galería y enlace la ejecución que **tomó** las imágenes. Descarte
resultados antiguos y retire la galería al cerrar. Un workflow de publicación
nuevo con `workflow_run` necesita estar en la rama predeterminada. Pruebe el
procesamiento localmente y deje pendiente la verificación remota hasta
que se active.

### Dos peticiones de Playground

En `blueprint-local.json` monte el aplicativo con `vendor/`. En `blueprint.json`
descargue los directorios y `snippet-app.json` del mismo commit del PR.
Obtenga el kit mediante `unzip` del ZIP del lock en
`/wordpress/wp-content/snippet-app-kit`. Para el piloto, este primer paso
`runPHP` local sincroniza el contenido.

```php
<?php
require_once '/wordpress/wp-load.php';
$root = '/wordpress/wp-content/pse-dev';
$plugin = require $root . '/vendor/ateeducacion/wp-snippet-app-kit/src/Dev/load.php';
$manifest = json_decode( file_get_contents( $root . '/snippet-app.json' ), true, 512, JSON_THROW_ON_ERROR );
[ $lines, $failed ] = \SnippetAppKit\Dev\Report::of(
    \SnippetAppKit\Dev\Sync::run( $plugin, $root . '/' . $manifest['snippets']['dir'], $manifest['snippets']['tag'] )
);
if ( $failed ) {
    throw new Exception( implode( "\n", $lines ) );
}
```

En otra petición `runPHP` vuelva a cargar WordPress, el adaptador y el
manifiesto con las mismas cuatro líneas. Reemplace la llamada anterior por
la siguiente y conserve el mismo control de `$failed`.

```php
[ $lines, $failed ] = \SnippetAppKit\Dev\Check::run( $plugin, $manifest['check'], $manifest['prefix'] );
```

En el blueprint remoto el cargador se obtiene en los **dos** pasos con
`require glob( '/wordpress/wp-content/snippet-app-kit/*/src/Dev/load.php' )[0]`.
Ejecute después cada script de `provision`, en orden y en su propia petición.
Compruebe tanto la primera instalación como la actualización de snippets
activos.

## 8. Mantener el kit y las skills

1. Revise las notas de la versión y los cambios de `composer.json`. Ejecute
   `composer update ateeducacion/wp-snippet-app-kit`. Inspeccione el lock y
   compruebe que una instalación limpia reproduce la versión.
2. En `.github/workflows/ci.yml` deje la llamada literal a `app-ci.yml` con
   `uses:` a cuatro espacios, como en la plantilla. Puede usar la etiqueta
   instalada o una anterior de la misma versión mayor. Si necesita una
   entrada nueva, el workflow elegido tiene que incluirla. En
   `.github/zizmor.yml` la excepción de etiqueta solo corresponde a esa ruta.
3. Si existe `blueprint.json`, el `unzip` del kit debe usar la etiqueta exacta
   del lock. Para `v1.0.0` sería
   `https://github.com/ateeducacion/wp-snippet-app-kit/archive/refs/tags/v1.0.0.zip`.
   La actualización de Composer o GitHub Actions de Dependabot no modifica
   esa URL. Conserve las entradas, los grupos y las exclusiones propios del
   aplicativo al incorporar `dependabot.yml`.
4. Revise los nombres y licencias antes de sincronizar. `make skills-sync`
   copia las skills del kit y sincroniza las propias desde `.agents/skills/`
   con `.claude/skills/`. Las del kit se sustituyen. Si alguna deja de venir,
   revise su uso antes de retirarla. Mantenga cada licencia, el origen y la
   autoría de las locales. Actualice las de terceros ajenas al kit una a una.
   Evite `gh skill update --all` sobre las copias gestionadas.
   Si el aplicativo tiene un workflow propio que actualiza las skills,
   retírelo cuando todas las que actualiza vengan con el kit. Si hay otras de
   terceros, déjelo limitado a ellas ([ADR-0013](adr/ADR-0013-el-kit-lleva-las-skills-de-terceros-que-comparten-los-aplicativos.md))
   o retírelo y actualícelas a mano. Mientras el PR de migración siga
   abierto, la rama principal puede cambiar ese workflow y al incorporarla
   habrá un conflicto. Si lo ha retirado, déjelo borrado con `git rm`. Si lo
   conserva, tome los cambios de la rama principal sin volver a añadir las
   skills del kit. Después ejecute `make skills-sync`.
5. Ejecute `make bundle` y `make check-kit`, revise el diff y confirme juntos
   los cambios. `check-kit` valida Composer, la instalación, las referencias,
   el manifiesto, los bundles, wp-env y las skills sin regenerarlos. No
   consulta GitHub para decidir si un SHA está integrado. Ese dato se
   comprueba aparte en el paso 2.

## 9. Validación y reversión

En un entorno reservado, con las dependencias instaladas, ejecute los
objetivos aplicables. Conserve el resultado junto al SHA del PR.

```sh
make check-kit
make up
make check-snippets
make check-wp-env
make check
make coverage
make provision
make check-snippets
make down
```

- Compare en ambas pasadas los IDs de los snippets, su estado, las etiquetas,
  el ámbito, la prioridad y los registros. Compruebe que la segunda
  sincronización no vuelve a escribir y que los datos sintéticos no crecen.
- Pruebe los dos blueprints con la CLI de Playground y el navegador con las
  cuentas de ejemplo. En [Eventos](https://github.com/ateeducacion/wp-eventos/pull/173)
  compruebe inscripción, confirmación y permisos con correo interceptado.
  En [Procedimientos](https://github.com/ateeducacion/wp-procedimientos/pull/150)
  cubra el ámbito organizativo, los plazos, la validación y los adjuntos.
- Mantenga las pruebas específicas, por ejemplo las de documentos privados
  en Formación y la última instantánea válida ante fallos de sincronización
  en Dotaciones. Si hay artefactos especializados compruebe sus licencias,
  sus cálculos, las integraciones heredadas y el orden de carga.
- Actualice `AGENTS.md`, los README de las skills, las decisiones de
  arquitectura y `CHANGELOG.md`. Enumere en el PR lo que se retiró y las
  pruebas que lo sustituyen. Revertir el PR restaura las herramientas de
  desarrollo. Un cambio en un sitio desplegado exige su propio procedimiento.

## 10. Revisar la regla de la rama

Compruebe el estado real al empezar y al cerrar el PR. Estas consultas son
de lectura. Sustituya `ORG/REPO` y `main` por el repositorio y su rama.

```sh
gh api repos/ORG/REPO/branches/main --jq .protected
gh api repos/ORG/REPO/rules/branches/main
gh api repos/ORG/REPO/rulesets
```

El kit exige `summary` en la rama principal. Compare las reglas del
aplicativo con los nombres que devuelve el último commit. Al llamar al
workflow del kit, `lint` y `test` pueden figurar como `ci / lint` y
`ci / test`. Si la regla sigue exigiendo los nombres antiguos, proponga
sustituirlos por `summary` una vez verificado el resumen. Si no hay regla,
proponga exigir PR, `summary` y protección frente a borrados y envíos
forzados. Conserve las revisiones exigidas y los controles independientes
que sigan siendo obligatorios. Un error de permisos al leer la regla deja
el estado sin confirmar.

Anote en el PR el ajuste propuesto y quién puede aplicarlo. Una plantilla
de CI no cambia la protección del repositorio.

### Qué comprueba después el kit

En el repositorio del kit, revise el job `consumers` de
[`ci.yml`](../.github/workflows/ci.yml) y su resumen (R-14.3). El job lee
el `main` de cada aplicativo. Mientras el manifiesto solo exista en el PR,
la prueba del kit usa el de reserva si lo hay y el resultado es informativo.
Cuando `snippet-app.json` llegue a `main`, el job detectará la migración y
exigirá que se puedan generar los bundles con el kit del checkout. Una
diferencia de bytes se informa por separado. El PR del aplicativo debe seguir
comprobando sus propios bundles con la versión instalada.

Si un consumidor requiere acceso privado, la falta del token de lectura se
refleja en el resumen. Una ejecución sin ese acceso no demuestra que se haya
probado el aplicativo. Mantenga el código y los datos en su repositorio.
