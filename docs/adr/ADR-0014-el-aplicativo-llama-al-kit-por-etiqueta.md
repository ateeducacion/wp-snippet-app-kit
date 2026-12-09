---
id: ADR-0014
title: "El aplicativo llama al workflow del kit por etiqueta y Dependabot solo mezcla sus parches"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [25, 26]
  adrs: [ADR-0002, ADR-0006, ADR-0012]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0014: El aplicativo llama al workflow del kit por etiqueta y Dependabot solo mezcla sus parches

## Estado

Propuesta

## Contexto

El hito 11 trae `templates/consumer/` y `snippet-app init` (R-7.5, R-12.1,
R-12.2). La plantilla tiene que pasar actionlint y zizmor, y el `ci.yml` que
escribe llama a `app-ci.yml`, que falla si el kit que instaló Composer es más
viejo que el workflow (R-10.5). R-10.4 pedía referenciarlo por SHA completo,
con la etiqueta en un comentario.

Al escribir la plantilla aparecieron tres hechos:

- **El repositorio del kit usa SHA-256.** `git rev-parse --show-object-format`
  da `sha256`, y la API de GitHub devuelve los commits de `main` con 64
  caracteres.
- **zizmor solo da por fijada una referencia de 40 caracteres.**
  `ref_is_commit()` exige `len() == 40`
  (zizmorcore/zizmor@22b14419e0a7, `crates/zizmor/src/models/repo_ref.rs:203-205`).
  Con el SHA del kit, zizmor 1.33.1 da `unpinned-uses` de severidad alta.
- **Dependabot tampoco reconoce los SHA de 64.** `ref_looks_like_commit_sha?`
  es `/^[0-9a-f]{6,40}$/` (dependabot/dependabot-core@0aaa7c028bad,
  `common/lib/dependabot/git_commit_checker.rb:151-153`). Además llama a un
  workflow reutilizable `owner/repo` más la ruta del workflow
  (`github_actions/lib/dependabot/github_actions/file_parser.rb:168-171`), así
  que el kit llega en dos PR con dos nombres:
  `ateeducacion/wp-snippet-app-kit` (Composer) y
  `ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml` (acciones).

zizmor también avisa (`dependabot-cooldown`) de un `dependabot.yml` sin espera,
porque una versión recién publicada puede retirarse.

## Problema

¿Cómo referencia un aplicativo el workflow del kit, de dónde saca `init` esa
referencia y qué mezcla Dependabot sin revisión?

## Factores de decisión

- R-10.5: el workflow no puede ser más nuevo que el kit instalado.
- Que lo que escribe `init` funcione sin tocarlo y pase actionlint y zizmor.
- Que Dependabot pueda subir la referencia, y que una versión de parche del
  kit llegue sola pero no una de terceros.
- No aflojar una puerta sin explicarlo (AGENTS.md).

## Alternativas consideradas

### Cómo se referencia el workflow

- **Por SHA completo con `# zizmor: ignore[unpinned-uses]`.** Cumplía el
  R-10.4 original, pero cada aplicativo llevaría una excepción, y según su
  código Dependabot no subiría la referencia: habría que hacerlo a mano en cada
  versión. Fue la primera versión de #25.
- **Rehacer el repositorio del kit con SHA-1.** Lo arreglaría de raíz, pero
  cambia la historia y las URL de un repositorio público.
- **Por la etiqueta de una versión, `@vX.Y.Z`.** Es la elegida por quien
  mantiene el kit, en la revisión de #25. Dependabot sube una etiqueta de
  versión, y zizmor la admite con una política que solo afecta a este
  workflow. Como contra, una etiqueta se puede mover, y un SHA no. Aquí solo
  puede moverla quien mantiene el kit, que es quien crea las etiquetas
  (R-15.2).

### De dónde saca init la etiqueta

- **De Composer** (`InstalledVersions::getPrettyVersion()`). En un kit en
  desarrollo da `dev-main`, que no es una etiqueta, e `init` no podría
  escribir nada ni en el propio CI del kit.
- **De una constante del kit**, `Init::VERSION`. Un test la mantiene igual
  que el `KIT_WORKFLOW_VERSION` de `app-ci.yml`, así que la etiqueta que
  escribe `init` es la del workflow de esta versión, y R-10.5 se cumple con el
  kit que la instaló o con uno posterior.

### Cómo pasa zizmor la etiqueta

- **`# zizmor: ignore[unpinned-uses]` en la línea.** Apaga la regla para esa
  línea, sea cual sea la referencia.
- **`.github/zizmor.yml` con `ref-pin` para el workflow del kit.** La clave es
  la ruta exacta, `ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml`:
  con `ateeducacion/wp-snippet-app-kit/*` pasaría cualquier fichero del kit.
  Otro workflow del kit por rama y una acción de terceros sin hash siguen
  fallando (probado con `uvx zizmor@1.33.1 --offline`). Es la elegida, aunque
  es un fichero más en cada aplicativo, y zizmor no distingue una etiqueta de
  una rama: `app-ci.yml@main` también pasaría.

### La mezcla automática

- **`pull_request` con el autor del PR**, como en la documentación de GitHub
  (`automate-dependabot-with-actions.md`). `pull_request_target` corre con
  escritura y con los secretos, y zizmor lo marca (`dangerous-triggers`). En
  un PR de Dependabot, `github.actor` puede ser otra persona.
- **Los dos nombres del kit, solos y de parche.** `contains(fromJSON(...),
  dependency-names)` exige que el PR traiga solo el kit: un PR agrupado con
  otra dependencia no entra.

## Decisión

- R-10.4 pasa a pedir la etiqueta de una versión (#26).
- `init` escribe `snippet-app.json`, el `Makefile`, `dependabot.yml`,
  `zizmor.yml`, `ci.yml` y `dependabot-auto-merge.yml`, todos o ninguno, sin
  sobrescribir nada y con el manifiesto validado contra el esquema antes de
  escribir. No escribe el fragmento de `composer.json` (el aplicativo ya tiene
  uno, o no habría instalado el kit) ni `.wp-env.json` (§18.1).
- `ci.yml` llama a `app-ci.yml@v` más `Init::VERSION`, que un test mantiene
  igual que `KIT_WORKFLOW_VERSION`.
- Dependabot revisa a diario Composer y las acciones, con siete días de espera
  para todo menos el kit (`exclude: ateeducacion/wp-snippet-app-kit*`).
- `dependabot-auto-merge.yml` deja en cola con `gh pr merge --auto --squash` un
  PR de Dependabot que solo sube el kit y solo de parche. GitHub lo mezcla
  cuando tiene lo que pide la regla de la rama.
- El job `workflows` de `ci.yml` corre `init` y pasa actionlint y zizmor, con
  el `zizmor.yml` de la plantilla, sobre lo que escribe.

## Consecuencias

### Positivas

- Un aplicativo nuevo tiene CI y Dependabot sin escribir YAML, y Dependabot
  puede subir las dos referencias al kit.
- Las plantillas se prueban como las escribe `init`, no con marcadores.

### Negativas

- La referencia al workflow es una etiqueta y no un commit: si alguien moviera
  `v1.0.1`, los aplicativos correrían otro workflow sin enterarse. Y zizmor no
  impide `app-ci.yml@main`: eso lo ve quien revisa el PR.
- Hay que subir `Init::VERSION` y `KIT_WORKFLOW_VERSION` en cada versión; un
  test falla si no van juntas, y `release.yml` lo comprobará contra la
  etiqueta.
- Una versión de parche llega en dos PR. El de `ci.yml` falla R-10.5 mientras
  no se mezcle el de Composer, y después hay que volver a lanzarlo.
- GitHub mezcla en nombre del `GITHUB_TOKEN` del job, y lo que hace ese token
  no lanza workflows: tras una mezcla automática, `ci.yml` no corre en `main`.
  Ya corrió en el PR, sobre su mezcla con `main`; evitarlo pediría una
  GitHub App o un token personal guardado como secreto de Dependabot.
- Falta comprobar en el piloto que Dependabot abre los dos PR (§18.13).
- `init` se niega en un aplicativo que ya tiene `.github/dependabot.yml`, como
  los cuatro de hoy: esos migran a mano con `MIGRATION.md`.
- Con el disco lleno, un directorio que `init` creó puede quedarse vacío.

### Neutras

- `templates/consumer/composer.json` es un fragmento para copiar a mano, con
  las mismas herramientas que el aplicativo con el que el CI del kit prueba
  `app-ci.yml`, y un test lo mantiene igual.

## Fuentes

- zizmorcore/zizmor@22b14419e0a7, `crates/zizmor/src/models/repo_ref.rs:199-211`.
- dependabot/dependabot-core@0aaa7c028bad: `common/lib/dependabot/git_commit_checker.rb:151-153`
  y `github_actions/lib/dependabot/github_actions/file_parser.rb:161-175`.
- dependabot/fetch-metadata v3.1.0 (`25dd0e34f4fe68f24cc83900b1fe3fe149efef98`), `action.yml` y su README,
  «Enabling auto-merge».
- GitHub Docs, `content/code-security/tutorials/secure-your-dependencies/automate-dependabot-with-actions.md`.
- Experimento: `bin/snippet-app init` en un directorio vacío, y después
  `actionlint` y `uvx zizmor@1.33.1 --offline --config .github/zizmor.yml`
  sobre él; con una acción de terceros sin hash, zizmor sigue fallando.
