---
id: ADR-0012
title: "El CI de un aplicativo es un workflow reutilizable que corre los objetivos de make"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [22, 23]
  adrs: [ADR-0002, ADR-0008, ADR-0011]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0012: El CI de un aplicativo es un workflow reutilizable que corre los objetivos de make

## Estado

Propuesta

## Contexto

Los aplicativos públicos tienen el mismo `ci.yml` con el prefijo cambiado.
Tiene un job `changes`, que salta el resto cuando el PR solo toca skills, y
dos jobs, `lint` y `test`, que son las comprobaciones obligatorias de la rama
(ADR-0034 de `wp-eventos`). En `wp-eventos`:

- **`lint`**: PHP 8.3, `composer install`, `composer validate`, `composer lint`
  (PHPCS), `make check-provision`, `make check-skills`, `php -l` sobre todo el
  código y `jq empty` sobre cada JSON versionado.
- **`test`**: Node desde `.nvmrc`, PHP 8.3, `npm run test:js`,
  `npx wp-env start --update`, `make provision`, `make snippet-check`,
  `make check-plugin`, `make coverage`, dos subidas a Codecov con su token y
  `npx wp-env stop` al final, también si algo falla.
- **El runner**: lo elige la variable `EVT_RUNNER`. En uno propio no se
  instala PHP, y si falta Composer se descarga en `RUNNER_TEMP`.

R-10 pide sacar de ahí un workflow reutilizable, `app-ci.yml`, con las
entradas `php-version` y `runner`, sin secretos, con los nombres de sus jobs
como contrato, y que al empezar compruebe que el kit instalado es al menos el
del workflow (ADR-0002).

Al escribirlo aparecieron tres cosas que el contrato no tenía en cuenta, y
cambiaron en su propio PR (#22):

1. R-10.2 se iba a probar con el job `consumers`, pero un workflow reutilizable
   hace el checkout del repositorio que lo llama, y `consumers` trabaja sobre
   clones de los aplicativos.
2. Un job que llama a un workflow reutilizable no admite `timeout-minutes`, y
   R-14.1 lo pedía en todos.
3. Con Node 26, `wp-env` 11.3.0 se corta a mitad de descomprimir WordPress y
   termina con 0 (lo mismo que ADR-0008 vio con el plugin).

## Problema

¿Qué hace `app-ci.yml`, qué se queda en el `ci.yml` de cada aplicativo y cómo
se demuestra que funciona antes de que un aplicativo lo use?

## Factores de decisión

- **Lo mismo en CI que en local.** Si un aplicativo redefine un objetivo
  (ADR-0011), CI tiene que correr el suyo, no una copia de los pasos del kit.
- **Contrato estable.** `lint` y `test` son comprobaciones obligatorias y no
  cambian de nombre ni de forma sin versión mayor (R-10.3).
- **Sin secretos** (R-10.4). Codecov necesita un token, así que no puede ir
  dentro.
- **Runners propios.** Hoy los aplicativos pueden correr en uno, y migrar al
  kit no puede quitarles esa opción.
- **Probado ejecutándolo**, no leyendo el YAML.

## Alternativas consideradas

### Qué ejecuta cada paso

- **Los objetivos de `make`.** `make lint`, `make phpmd`, `make up` y
  `make coverage`. Un objetivo de `SNIPPET_APP_OVERRIDES` vale también en CI.
  *En contra:* el workflow depende de que el aplicativo incluya
  `make/common.mk`. Uno que aún no lo incluye no puede usar `app-ci.yml`, pero
  tampoco tendría `snippet-app.json`.
- **Pasos propios del workflow.** Más fácil de leer en el YAML. *En contra:* un
  aplicativo que redefine `bundle` o `provision` pasaría en local y fallaría
  en CI, o al revés.

Se eligen los objetivos de `make`. Los pasos que no tienen objetivo
(`composer validate`, `php -l` y `snippet-app bundle --check`) van en el
workflow.

### Las comprobaciones propias de un aplicativo

`check-public`, `check-provision`, `test-js`, `check-plugin` y Codecov solo
existen en algunos aplicativos, y Codecov necesita un secreto. Un workflow
reutilizable no recibe pasos, solo entradas. Las alternativas eran una entrada
por comprobación o dejarlas fuera.

Se dejan fuera. Cada aplicativo las pone en jobs propios de su `ci.yml`, junto
al que llama a `app-ci.yml`, y el artefacto `coverage` de `test` le da el
informe para subirlo a Codecov. *En contra:* las comprobaciones obligatorias
`lint` y `test` cubren solo la parte común, y quien migra tiene que añadir las
suyas como obligatorias si quiere que lo sean.

### La versión del kit

La comprobación de R-10.5 está escrita dentro del workflow, no en un script del
kit, porque lo que detecta es un kit instalado más viejo que el workflow, que
puede no tener ese script. Compara con `KIT_WORKFLOW_VERSION`, una constante
del propio workflow, porque dentro de un workflow reutilizable el contexto
`github` es el del que llama y no dice qué versión del workflow corre. Solo
compara versiones publicadas (`1.2.3` o `v1.2.3`). Con una rama o un
repositorio `path`, que es como lo instala el CI del kit, avisa y sigue. Va en
los dos jobs porque corren a la vez.

### Cómo se prueba

- **Solo `WorkflowPolicyTest`.** Lee el YAML y ejecuta el script de la versión
  con un Composer falso. *En contra:* no demuestra que `make up` y
  `make coverage` funcionen en un runner limpio.
- **Un job `app-ci` en `ci.yml`** que lo llama con `path` sobre un aplicativo
  mínimo, `tests/fixtures/apps/ci`, que instala el kit del checkout como
  repositorio Composer `path`. *En contra:* hace falta la entrada `path`, que
  ningún aplicativo usa. Además, Composer instala el kit como un enlace
  relativo que sube cuatro directorios, y dentro de wp-env ese enlace solo se
  resuelve si el kit entero está montado. El `.wp-env.json` del aplicativo de
  prueba monta la raíz del kit en `wp-content/snippet-app-kit` y el aplicativo
  dentro, en su sitio.

Se hacen las dos cosas.

## Decisión

- `app-ci.yml` se dispara con `workflow_call` y tiene tres entradas:
  `php-version` (`8.3`), `runner` (`ubuntu-latest`) y `path` (`.`).
- **`lint`**: `composer install`, la versión del kit, `composer validate`,
  `make lint`, `make phpmd`, `php -l` sobre el código,
  `snippet-app bundle --check` y `php -l` sobre cada bundle con el PHP del
  manifiesto. En un runner de GitHub ese PHP lo instala `setup-php`, y en uno
  propio se usa el que haya, con un aviso si no coincide.
- **`test`**: Node 22, `composer install`, `npm install` si hay
  `package.json`, la versión del kit, `make up`, `make coverage`, el artefacto
  `coverage` y `make down` también si algo falla.
- **En un runner propio** no se instala PHP. Si falta Composer, se descarga en
  `RUNNER_TEMP` y se comprueba contra la firma publicada del instalador. Node
  22 se instala en todos, por el fallo de Node 26.
- **Composer** recibe el token del job en `COMPOSER_AUTH` para leer el kit de
  la API de GitHub (ADR-0002). No es un secreto: lo da GitHub a cada job.
- **PHPMD** recibe las carpetas y los ficheros de primer nivel del aplicativo
  menos `vendor/`, `node_modules/`, `wp/` y `.local/`, en lugar de `.`. PDepend
  recorre cada carpeta entera siguiendo los enlaces y aplica `--exclude`
  fichero a fichero, así que con `.` entraba en `vendor/`, donde el enlace del
  kit apunta a un directorio que contiene al aplicativo, y no terminaba.
- La concurrencia la pone quien lo llama (R-14.1).
- **El job `app-ci` de `ci.yml`** llama al workflow con `./`, con
  `# zizmor: ignore[self-repository]` y el motivo al lado. zizmor 1.33.1 pide la
  forma `$/` que GitHub admite desde julio de 2026, y `actionlint` 1.7.12, la
  última versión, la rechaza. El motivo de zizmor es que `./` puede cargar una
  acción que un paso anterior clonó en el runner. Aquí no hay pasos: GitHub lee
  el workflow llamado del mismo commit que el que llama. Con `./`, además,
  `actionlint` comprueba el `with:` contra las entradas de `app-ci.yml`.

## Consecuencias

### Positivas

- Un aplicativo pasa de unas 290 líneas de `ci.yml` a un job que llama al
  workflow más sus comprobaciones propias.
- Lo que corre en CI es lo que corre `make` en local, con los objetivos que el
  aplicativo redefine.
- El CI del kit ejecuta el workflow entero en cada PR, con wp-env y cobertura,
  sobre un aplicativo que instala el kit del propio PR.

### Negativas

- `KIT_WORKFLOW_VERSION` hay que subirla en cada versión. Si se olvida, el
  workflow compara con una versión vieja y deja pasar un kit que no tiene lo
  que el workflow usa. Nada lo comprueba todavía; `release.yml` llega en el
  hito 11 y es el sitio natural.
- El job `changes` de los aplicativos, que salta los dos jobs cuando el PR
  solo toca skills, no está en el workflow. Un aplicativo que lo quiera tiene
  que ponerlo en su `ci.yml` y condicionar la llamada, y entonces `lint` y
  `test` se saltan, que GitHub cuenta como éxito en una comprobación
  obligatoria.
- `make up` ejecuta también `provision` con los scripts del manifiesto, y un
  fallo en uno de ellos tumba `test`. Hoy los aplicativos ya lo hacen así.
- La comprobación de la versión está repetida en los dos jobs.
  `WorkflowPolicyTest` exige que las dos copias sean iguales.
- La entrada `path` existe solo para el CI del kit.
- `ci.yml` lleva una excepción de zizmor. Cuando `actionlint` acepte `$/`, se
  cambia la llamada y la excepción sobra.

## Fuentes

- `wp-eventos`, `.github/workflows/ci.yml`, commit
  `d79bd2b280a572543b75a3c6f139a045c9a8ed0d`: el job `lint` (líneas 69 a 150),
  el job `test` (líneas 152 a 290), la variable del runner (líneas 73 a 78) y
  Composer en un runner propio (líneas 95 a 110). `wp-formacion`, commit
  `0ddf015be8cdde454a83bfb7b9efdb104b501c9f`, tiene la misma estructura.
- Documentación de GitHub Actions, «Reusing workflows»: el contexto `github`
  de un workflow llamado es el del que llama, las claves que admite un job que
  llama a un workflow reutilizable y que, con `./`, el workflow llamado sale del
  mismo commit que el que llama.
- `actionlint` 1.7 sobre un job con `uses:` y `timeout-minutes`:
  `when a reusable workflow is called with "uses", "timeout-minutes" is not
  available`.
- Experimento reproducible: `extract-zip` 1.7.0, el que usa `@wordpress/env`
  11.3.0, con Node 26.14.0 sobre `wordpress-6.9.5.zip`: extrae 51 ficheros,
  no llama a su callback y el proceso termina con 0.
- Experimento reproducible: `make up` y `CI=1 make coverage` sobre
  `tests/fixtures/apps/ci` con wp-env y Node 22. El bundle se sincroniza, la
  comprobación pasa y queda `coverage.xml`.
- Experimento reproducible: el paso del runner propio en la imagen de PHP 8.3
  sin Composer lo instala (`Composer version 2.11.4`), y con el instalador
  alterado falla con «El instalador de Composer no coincide con su firma».
- zizmor 1.33.1, auditoría `self-repository` sobre el job `app-ci` de `ci.yml`
  (`use '$/...' instead of './...'`), y
  [su documentación](https://docs.zizmor.sh/audits/#self-repository).
  `actionlint` 1.7.12 sobre `uses: $/.github/workflows/app-ci.yml`:
  `is not following the format "owner/repo/path/to/workflow.yml@ref" nor
  "./path/to/workflow.yml"`. La última versión publicada de `actionlint` es
  la 1.7.12, del 30 de marzo de 2026.
- `pdepend/pdepend` 3.1.0: `src/Engine.php`, líneas 880 a 893
  (`RecursiveDirectoryIterator::FOLLOW_SYMLINKS`), y `src/Input/Iterator.php`,
  líneas 76 a 83, que filtra fichero a fichero.
- [Composer, «How do I install Composer programmatically?»](https://getcomposer.org/doc/faqs/how-to-install-composer-programmatically.md):
  la firma del instalador en `https://composer.github.io/installer.sig`.
