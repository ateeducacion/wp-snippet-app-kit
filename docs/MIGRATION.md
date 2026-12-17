# Migrar un aplicativo al kit

Esta guía lleva al kit un aplicativo que ya existe, con su propio
empaquetador, su `Makefile` y su CI. Un aplicativo nuevo no la necesita:
empieza con `snippet-app init`, como cuenta el README. El piloto fue
`wp-psicologia-educativa`, y cada paso dice qué pasó en él. Se probó en seco
en una rama local del piloto, sin empujarla, con `make check` y `make up` en
verde al final.

La migración es un solo PR en el aplicativo. Lo único que llega a producción
es el bundle, y el paso 4 enseña a revisar sus diferencias.

## 0. Antes de empezar

- Parta de `main` con `make check` en verde, para poder comparar después.
- Guarde los bundles versionados de hoy, por ejemplo con
  `cp -r snippets /tmp/snippets-antes`.
- Anote cómo está protegida la rama antes de tocar nada:
  `gh api repos/<org>/<repo>/branches/main --jq .protected` y
  `gh api repos/<org>/<repo>/rulesets`. Lo que la documentación diga puede no
  ser lo que hay: en el primer consumidor decía que exigía `lint` y `test` y no
  había ninguna protección. El paso 10 lo deja configurado.
- Necesita Composer 2 y PHP 8.3, 8.4 u 8.5. Con PHP 8.6, PHPMD 3.0.0 falla
  por un aviso de pdepend («Corrupt worker stream»). En ese caso, corra
  `make phpmd` en un contenedor con PHP 8.3; el CI ya usa 8.3.

## 1. PHP 8.3 en cinco sitios

El kit exige PHP 8.3, y en los runners de GitHub `app-ci.yml` pasa `php -l`
a cada bundle con el `php` del manifiesto (ADR-0006). Hay que alinear cinco valores, para que todos digan lo
mismo que producción. Con `config.platform.php` en 8.1, Composer no instala el
kit; el esquema del manifiesto no admite un `php` anterior a 8.3; y un
blueprint en 8.1 no podría ejecutar un bundle que use sintaxis de 8.2 u 8.3.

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

Mientras el kit no tenga publicada la etiqueta `v1.0.0`, `^1.0` no se puede
instalar («found … [dev-main] but it does not match the constraint»): pida
`dev-main`, o la rama que toque, y vuelva a `^1.0` cuando exista la etiqueta.

Composer pregunta a la API de GitHub por las etiquetas, y sin token puede
llegar al límite de peticiones. `composer config --global github-oauth.github.com <token>`
lo evita en local; en CI ya va el del job.

Ponga las herramientas en las versiones del fragmento: el piloto las tenía en
`*`, y `app-ci.yml` se prueba con las del fragmento. Las que el fragmento no
trae y el aplicativo usa, como `wp-phpunit/wp-phpunit` en el piloto, pueden
quedarse.

## 3. El manifiesto, `snippet-app.json`

Todo lo que el kit sabe del aplicativo sale de aquí (§3 de `REQUIREMENTS.md`).
Hay dos formas de empezarlo:

- Con `init` en un directorio vacío, que valida el resultado contra el
  esquema, y copiando de ahí `snippet-app.json`:

  ```sh
  mkdir /tmp/plantilla && cd /tmp/plantilla
  /ruta/al/aplicativo/vendor/bin/snippet-app init --name='Mi aplicativo' --slug=mi-aplicativo --prefix=mia --namespace=Mia
  ```

  En el propio aplicativo, `init` se niega si ya existe alguno de sus
  ficheros, como `.github/dependabot.yml`, porque no sobrescribe nada. Lo que
  escribe en el directorio vacío sirve también para los pasos 5 y 7.
- A mano, con `"$schema": "vendor/ateeducacion/wp-snippet-app-kit/schema/snippet-app.schema.json"`
  para que el editor lo valide.

Después, rellénelo con lo que hoy hace el empaquetador propio:

- `source`, la carpeta de `src/` con el código, y `bundles`, uno por cada
  fichero que genera. Cada bundle lleva la cabecera de Code Snippets
  (`header`), el arranque (`boot`), lo que no entra (`ignore`) y los assets.
- `snippets`, la carpeta de los snippets sueltos y su etiqueta en Code
  Snippets.
- `wp_env`, el montaje del repositorio en wp-env y sus dos puertos. Tienen que
  ser los de `.wp-env.json`, y `snippet-app check` lo comprueba.
- `provision`, los scripts que `make provision` ejecuta en orden con
  `wp eval-file`, después de sincronizar los snippets.
- `check`, lo que tiene que existir tras cargar los snippets: clases,
  funciones, constantes, tipos de contenido o taxonomías. No es un catálogo de
  todo: un shortcode, una ruta REST o un hook no caben ahí y se comprueban con
  un test del aplicativo (ateeducacion/wp-snippet-app-kit#77).

El repositorio del kit guarda un manifiesto de cada aplicativo público en
`tests/fixtures/consumers/<aplicativo>/snippet-app.json` (el del piloto, en
`psicologia-educativa/`). No están en `vendor/`, porque el zip de una versión
no lleva `tests/`. Sirven de punto de partida, pero se hicieron solo para
generar el bundle: llevan `provision`
vacío y la descripción antigua del bundle. En el piloto, `provision` quedó con
`scripts/provision-roles.php` y `scripts/seed-demo.php`, los dos pasos que su
`make provision` hacía después de los snippets. La descripción dejó de pedir
`php build/pack-snippet.php` y pasó a decir `make bundle`.

## 4. Generar los bundles con el kit

```sh
vendor/bin/snippet-app bundle
git diff --stat snippets/
```

El bundle del kit no es byte a byte el de un empaquetador propio. Revise el
`git diff` de `snippets/`. Las diferencias que el kit espera en cada
aplicativo público están en `tests/fixtures/consumers/<aplicativo>/expected.diff`,
en el repositorio del kit, y cualquier otra hay
que entenderla antes de seguir. El `expected.diff` es una referencia, no una
prueba: el de formación preveía sus espacios finales y su línea en blanco, pero
no la línea de la descripción, que cambia al decir `make bundle`; y en
psicología educativa aparecieron exactamente las tres líneas previstas. En Code
Snippets solo cambia el código del bundle; el nombre, el ámbito, la prioridad,
las etiquetas y el estado tienen que quedar igual.

Con varios bundles, compárelos todos. El de la ayuda HTML de formación
(`assets/help/ayuda.html` con sus capturas) quedó **idéntico byte a byte** con
el empaquetador del kit; si el suyo cambia, entienda cada diferencia antes de
seguir.

Si `bundle` falla, cada diagnóstico dice fichero, línea y qué hacer. Lo más
habitual es algo que el empaquetador propio dejaba pasar sin avisar (R-4.1.3).

`load-order.php` no se ejecuta: el kit lo lee como lista literal (ADR-0018).
Si el diagnóstico dice `tiene que ser una lista literal; aquí hay …`,
escríbalo como una lista de cadenas, `return array( 'A.php', 'B.php' );` o
`return [ 'A.php', 'B.php' ];`, en el mismo orden; su `bootstrap.php` no cambia
y lo sigue cargando.

Cuando los bundles cuadren, borre el empaquetador propio (en el piloto,
`build/pack-snippet.php`) y busque quién lo nombra (`git grep -n pack-snippet`):
en el piloto quedaban comentarios en `src/`, una ADR y `AGENTS.md`.

## 5. El `Makefile`

Los objetivos comunes vienen del kit. El `Makefile` del aplicativo empieza
como `templates/consumer/Makefile` y conserva después del `include` solo lo
que es suyo:

```make
SNIPPET_APP_OVERRIDES =
SNIPPET_APP_CHECK = check-public check-provision test-js

include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk
```

- Un objetivo que el kit ya tiene y el aplicativo hace igual se borra:
  `help`, `install`, `bundle`, `up`, `down`, `provision`, `sync-snippets`,
  `check-snippets`, `test`, `coverage`, `lint`, `fix`, `phpmd`,
  `check-bundles`, `check`, `playground`, `skills-sync` y `check-skills`.
- Uno que el aplicativo hace distinto se nombra en `SNIPPET_APP_OVERRIDES` y
  se escribe después del `include`.
- Las comprobaciones propias que `make check` debe correr antes de los tests
  van en `SNIPPET_APP_CHECK`.
- Lo que `make up` imprimía de más va en un objetivo `up-info::`, con dos
  puntos dobles, que el `up` del kit llama al final.
- `APP_URL` sustituye a la variable propia de la dirección de un subsitio, que
  en el piloto era `PSE_URL`.

En el piloto quedaron como propios `clean`, `destroy`, `logs`, `shell`,
`seed-demo`, `release`, `test-js`, `check-public`, `check-provision` y
`check-plugin`. Su `snippet-check` es ahora el `check-snippets` del kit, y
hubo que cambiar ese nombre en la documentación.

Los scripts que ahora hace la CLI del kit se borran, después de buscar quién
más los usa. En el piloto, `scripts/snippet-check.php` solo lo usaba el
`Makefile`. `scripts/sync-snippets.php` lo usaban también los dos blueprints
de Playground, que cambian como dice el paso 7. Con él se fueron
`scripts/lib/snippet-sync.php`, su test y sus dos entradas en
`phpmd.baseline.xml`.

Las comprobaciones propias que leen lo que esta migración cambia también hay
que repasarlas. En el piloto, `check-provision.mjs` seguía pasando con el
`provision` del kit, que respeta el orden y se para en el primer fallo. Pero
leía `.github/workflows/phpmd.yml` y exigía un bloque `script: |` en los
workflows, y los dos desaparecen en el paso 7: hubo que quitar esas dos
comprobaciones.

## 6. PHPCS, PHPMD y PHPUnit

- **`.phpcs.xml.dist`** conserva sus `<file>` y sus capacidades, y en lugar
  de las reglas de WordPress y de PHPCompatibility referencia
  `vendor/ateeducacion/wp-snippet-app-kit/config/phpcs.xml`. Las capacidades
  propias van con `extend="true"`, como muestra el comentario de ese fichero.
- **`phpmd.xml`** conserva sus `exclude-pattern` y referencia
  `vendor/ateeducacion/wp-snippet-app-kit/config/phpmd.xml`. Una
  `phpmd.baseline.xml` sigue valiendo: en el piloto, sin ella salían sus tres
  avisos de siempre.
- **`phpunit.xml.dist`** es una copia de `config/phpunit.xml.dist` del kit,
  porque PHPUnit no hereda configuraciones. Su `bootstrap` es el del kit, que
  carga el código y los snippets sueltos que dice el manifiesto. Si el
  bootstrap del aplicativo no hacía más que eso, como en el piloto, se borra;
  si hacía algo más, requiere primero el del kit. En el piloto, los tests
  dieron lo mismo antes y después: 113, con uno omitido.

## 7. CI, Dependabot, zizmor y Playground

**CI.** El `ci.yml` de la plantilla llama a `app-ci.yml` del kit por la
etiqueta de su versión, `@vX.Y.Z` (R-10.4, ADR-0014), que no puede ser
posterior a la que instala Composer (R-10.5). Cópielo del directorio del
paso 3 o cambie `{{kit_version}}` por esa etiqueta.

`app-ci.yml` corre `composer validate`, PHPCS, PHPMD, `php -l`,
`snippet-app bundle --check` y los tests con cobertura en wp-env (R-10.2);
el [README](../README.md#ci-de-un-aplicativo) detalla cada paso y las
entradas del workflow. No corre `make check` ni nada de `SNIPPET_APP_CHECK`.
Lo que el CI antiguo hacía de más va en un job propio del mismo `ci.yml`,
junto al job `ci`. En el piloto eran los tests de JavaScript,
`check-provision`, Plugin Check y los dos informes a Codecov. Si el
aplicativo elige runner con una variable, pásela:
`with: runner: ${{ vars.PSE_RUNNER || 'ubuntu-latest' }}`. Antes de borrar un
workflow propio, mire qué comprobaba: `playground-preview.yml`, `capturas.yml`
o `phpmd.yml` pueden seguir haciendo falta, y la comprobación que leía su
fichero (paso 5) se va con él.

**El check obligatorio: `summary`.** La regla de la rama no debería nombrar
cada job: con un único check, `summary`, que los agrega, basta. Pero el resumen
solo agrega los jobs de **su** workflow: un check obligatorio que vive en otro
—el enlace de Playground, las capturas, un escaneo de seguridad— no entra. Si
tiene que ser obligatorio, la regla lo nombra aparte o se unifica en el mismo
workflow; no suponga que un `summary` verde lo cubre todo. No puede dar
verde si uno de los obligatorios falla o se queda sin ejecutar: `if: always()`
lo corre aunque una dependencia falle, y `needs.<job>.result` vale `success`
solo si el job terminó bien; `skipped`, `failure` o `cancelled` lo tumban.
Añada a `needs` y al bucle los jobs propios. La plantilla de `ci.yml` ya trae
uno mínimo.

**Codecov es informativo.** Si la subida de cobertura puede tumbar un job
obligatorio, una caída de Codecov impide mezclar un PR válido: use
`fail_ci_if_error: false` y `continue-on-error: true`. Lo que sigue siendo
obligatorio es correr los tests, generar la cobertura y guardar el artefacto.

**Runner propio y puertos fijos.** wp-env usa los puertos de
`snippet-app.json`, y dos jobs o dos ejecuciones a la vez en la misma máquina
se pisan. En los runners de GitHub cada job tiene su máquina; en uno propio,
no. Dentro de una ejecución, haga que el segundo job de wp-env dependa del
primero (`needs`). Entre ejecuciones distintas, el grupo de concurrencia por
PR no las serializa. Una estrategia que sirve en los dos casos es compartir el
grupo solo cuando hay runner propio y dejar uno único por ejecución cuando no:

```yaml
concurrency:
  group: ${{ vars.PSE_RUNNER != '' && format('wp-env-{0}', github.repository) || format('wp-env-{0}-{1}', github.repository, github.run_id) }}
  cancel-in-progress: false
```

`concurrency` como clave de un job que llama a un workflow reutilizable lo acepta GitHub. Dos avisos: con `cancel-in-progress: false` GitHub conserva **un solo job pendiente por grupo**, así que con muchos PR a la vez alguno puede quedar cancelado (su resumen sale en rojo y hay que relanzarlo); y los pasos con `if: always()` limpian el entorno tras un fallo, pero una cancelación forzada puede no llegar a ejecutarlos.

Un workflow aparte para PHPMD sobra, porque `app-ci.yml` corre `make phpmd`.
Se pierde su informe SARIF para code scanning, si lo subía: los avisos se ven
en el log del job.

Los workflows de capturas (`capturas.yml`, `make capturas`) también necesitan
`composer install` en el host: corren la CLI del kit o un empaquetador selectivo
que lee `vendor/autoload.php`. En CI, instale las dependencias de Composer antes
de ellos, como en cualquier otro job. Y dos cosas más: un workflow de capturas
puede llevar **pruebas de autorización de verdad** (que una asesoría no vea lo
de otra), no solo fotos, y entonces sus comprobaciones cuentan; y la
**publicación de la galería va separada de la ejecución**, para que lo que corre
en un PR no confiable no publique nada (se publica desde una ejecución de
confianza: rama principal o aprobación). Si la captura nueva aún no existe,
`bundle` falla antes de arrancar Playground; empaquete solo el bundle del
aplicativo para el primer arranque y deje la validación de la ayuda para el
final (es lo que hace formación con `build/pack-app.php`, a la espera de la
selección de bundles, ateeducacion/wp-snippet-app-kit#72).

**Dependabot.** `dependabot.yml` se fusiona con el del aplicativo, no lo
sustituye. De la plantilla salen las entradas de Composer y de las acciones,
con la espera de siete días que no se aplica al kit. Del aplicativo se quedan
las suyas, como npm con sus grupos y sus `ignore` en el piloto.
`dependabot-auto-merge.yml` se copia tal cual: mezcla sola una versión de
parche del kit cuando su CI pasa. El kit llega en tres sitios que tienen que
ir juntos: el paquete de Composer, la etiqueta de `app-ci.yml` y la etiqueta
del zip en `blueprint.json`, que Dependabot no sube. `app-ci.yml` comprueba
que el kit instalado no es anterior al workflow, así que subir antes el
workflow deja el PR en rojo hasta que suba el paquete; al revés, no. Tras
subir el kit hay que correr `make skills-sync` y `make bundle` y confirmar el
resultado: `check-skills` y `bundle --check` dejan el PR en rojo si no. El
auto-merge espera a los checks obligatorios, así que no salta la puerta.

**zizmor.** `.github/zizmor.yml` admite la etiqueta solo para `app-ci.yml`
del kit.

**Playground.** Un blueprint que sincronizaba los snippets con el script
propio pasa a usar el del kit, `src/Dev/load.php`, que se carga con un solo
`require` y sin Composer (R-6.1). Lo que cambia es de dónde sale el kit:

- En `blueprint-local.json`, el de `make playground`, el repositorio está
  montado, y el kit es el de `vendor/`, en la versión que fija `composer.lock`:

  ```php
  <?php require_once '/wordpress/wp-load.php';
  $plugin = require '/wordpress/wp-content/pse-dev/vendor/ateeducacion/wp-snippet-app-kit/src/Dev/load.php';
  [ $lines, $failed ] = \SnippetAppKit\Dev\Report::of( \SnippetAppKit\Dev\Sync::run( $plugin, '/wordpress/wp-content/pse-dev/snippets', 'pse' ) );
  if ( $failed ) { throw new Exception( implode( "\n", $lines ) ); }
  ```

- En `blueprint.json`, el de la vista previa, el aplicativo llega desde git,
  sin `vendor/`. El kit hay que traerlo con un paso `unzip` del zip de su
  etiqueta, y el `require` de arriba pasa a ser
  `require glob( '/wordpress/wp-content/snippet-app-kit/*/src/Dev/load.php' )[0];`:

  ```json
  {
    "step": "unzip",
    "zipFile": { "resource": "url", "url": "https://github.com/ateeducacion/wp-snippet-app-kit/archive/refs/tags/v1.0.0.zip" },
    "extractToPath": "/wordpress/wp-content/snippet-app-kit"
  }
  ```

  `git:directory` no sirve aquí, porque Playground no lee un repositorio con
  SHA-256 como el del kit («Git ref not found»). Dependabot no sube esta
  etiqueta: hay que subirla a mano con la de `ci.yml`.

Los dos se probaron en el piloto con `npx @wp-playground/cli run-blueprint`,
con un paso final que comprueba que los snippets del aplicativo quedan
activos. Los workflows que no tienen que ver con el kit, como
`cancelar-al-cerrar.yml` y `playground-preview.yml` en el piloto, se quedan.

## 8. Skills

```sh
vendor/bin/snippet-app skills:sync
```

Copia las skills de terceros que trae el kit en `.agents/skills/` y
`.claude/skills/` (R-11); el [`README` de las skills](../skills/README.md)
explica el detalle, las licencias y en qué se diferencian de `make
skills-sync`. Necesita el manifiesto, como los demás subcomandos salvo `init`
y `help`. Si el aplicativo tenía su propio workflow para actualizar skills,
como `update-agent-skills.yml` en el piloto, sobra para las que trae el kit.
Una de terceros que el kit no trae deja de actualizarse sola, y una que el kit
quite no se borra del aplicativo: las copias ya sincronizadas siguen ahí hasta
que el aplicativo decida borrarlas. Las skills propias, como `changelog` en el
piloto, se quedan como estaban. Revise también el `README.md` de las skills,
si nombra el workflow que se borra.

Las que vienen del kit **no** se actualizan con `gh skill update`: se actualizan
subiendo el kit con Composer y ejecutando `make skills-sync`. Las de terceros
que el aplicativo mantiene por su cuenta se actualizan una a una desde su
origen. Cada una conserva su `LICENSE`; no reformatee las de terceros.

## 9. Comprobar

```sh
vendor/bin/snippet-app check   # manifiesto, bundles al día, .wp-env.json y skills
make check                     # lint, phpmd, check-bundles, check-skills, lo propio y los tests
make up                        # el sitio local, con los snippets sincronizados
```

En el piloto, `snippet-app check` dijo «Todo en orden: el manifiesto, los
bundles, .wp-env.json y las skills», `make check` pasó entero, y `make up`
actualizó el bundle, dejó igual el otro snippet y ejecutó los dos scripts de
`provision`. Para cerrar, añada la entrada al `CHANGELOG.md` del aplicativo:
cambia cómo se desarrolla, no lo que llega a producción, salvo las
diferencias del bundle del paso 4.

Antes de dar el PR por listo, además:

- `make check-snippets`, con el entorno arrancado: los snippets cargan y
  sobreviven al guardado de Code Snippets.
- Plugin Check, si el aplicativo lo tiene.
- `make capturas`, si el aplicativo genera capturas: el flujo tiene que
  funcionar también cuando la ayuda nombra una captura nueva que aún no
  existe. Si `bundle` empaqueta todos los bundles y falla por eso, vea la
  issue de la selección de bundles.
- Los dos blueprints con `npx @wp-playground/cli run-blueprint`: el local con
  sus montajes, y el remoto con la rama del PR (el workflow de vista previa la
  sustituye en el JSON).
- La regla de la rama (paso 10) apuntando a un check que de verdad existe.

**Reversión.** Revertir el PR devuelve los empaquetadores y los scripts; los
snippets de producción no cambian hasta que se despliegue el bundle nuevo, y
su comportamiento es el mismo.

## 10. La protección de la rama

`main` tiene que exigir PR y el check `summary`, sin borrado ni reescritura.
Con un solo mantenedor, el modelo práctico del kit es **cero aprobaciones
obligatorias**. El ruleset del kit, que sirve de plantilla:

```json
{
  "name": "main: pull request, summary y sin reescritura",
  "target": "branch",
  "enforcement": "active",
  "conditions": { "ref_name": { "include": ["refs/heads/main"], "exclude": [] } },
  "rules": [
    {
      "type": "pull_request",
      "parameters": {
        "required_approving_review_count": 0,
        "dismiss_stale_reviews_on_push": true,
        "required_reviewers": [],
        "require_code_owner_review": false,
        "require_last_push_approval": false,
        "required_review_thread_resolution": false,
        "allowed_merge_methods": ["merge", "squash", "rebase"]
      }
    },
    {
      "type": "required_status_checks",
      "parameters": {
        "strict_required_status_checks_policy": false,
        "required_status_checks": [ { "context": "summary" } ]
      }
    },
    { "type": "non_fast_forward" },
    { "type": "deletion" }
  ]
}
```

Se crea con `gh api -X POST repos/<org>/<repo>/rulesets --input ruleset.json`
y se comprueba con:

```sh
gh api repos/<org>/<repo>/branches/main --jq .protected   # true
gh api repos/<org>/<repo>/rulesets                        # el ruleset activo
gh api repos/<org>/<repo>/branches/main/protection         # si había regla clásica
```

No desactive la protección para que pase un PR, ni siquiera uno de reversión:
si el check obligatorio no existe, es que el workflow del PR no lo genera. En
ese caso, el PR que revierte deja un `summary` que agregue los jobs que quedan.
