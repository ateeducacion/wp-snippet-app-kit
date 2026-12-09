---
id: ADR-0014
title: "init escribe la plantilla con el kit que instaló Composer y Dependabot solo mezcla sus parches"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: []
  adrs: [ADR-0002, ADR-0006, ADR-0012]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0014: init escribe la plantilla con el kit que instaló Composer y Dependabot solo mezcla sus parches

## Estado

Propuesta

## Contexto

El hito 11 trae `templates/consumer/` y `snippet-app init` (R-7.5, R-12.1,
R-12.2). La plantilla tiene que pasar actionlint y zizmor, y el `ci.yml` que
escribe tiene que llamar a `app-ci.yml` por SHA completo con la etiqueta en un
comentario (R-10.4). Además, `app-ci.yml` falla si el kit que instaló Composer
es más viejo que el workflow (R-10.5).

Al escribir la plantilla aparecieron tres hechos:

- **El repositorio del kit usa SHA-256.** `git rev-parse --show-object-format`
  da `sha256`, y la API de GitHub devuelve los commits de `main` con 64
  caracteres.
- **zizmor solo da por fijada una referencia de 40 caracteres.**
  `ref_is_commit()` exige `len() == 40`
  (zizmorcore/zizmor@22b14419e0a7, `crates/zizmor/src/models/repo_ref.rs:203-205`).
  Con el SHA del kit, zizmor 1.33.1 da `unpinned-uses` de severidad alta
  (probado con `uvx zizmor@1.33.1 --offline` sobre lo que escribe `init`).
- **Dependabot tampoco reconoce los SHA de 64.** `ref_looks_like_commit_sha?`
  es `/^[0-9a-f]{6,40}$/` (dependabot/dependabot-core@0aaa7c028bad,
  `common/lib/dependabot/git_commit_checker.rb:151-153`). Además, a un workflow
  reutilizable lo llama `owner/repo` más la ruta del workflow
  (`github_actions/lib/dependabot/github_actions/file_parser.rb:168-171`), así
  que el kit llega en dos PR con dos nombres:
  `ateeducacion/wp-snippet-app-kit` (Composer) y
  `ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml` (acciones).

zizmor también avisa (`dependabot-cooldown`) de un `dependabot.yml` sin espera,
porque una versión recién publicada puede retirarse.

## Problema

¿Con qué commit escribe `init` la llamada a `app-ci.yml`, cómo pasa zizmor con
un SHA que no reconoce y qué mezcla Dependabot sin revisión?

## Factores de decisión

- R-10.4 y R-10.5: el workflow va fijado por commit y no puede ser más nuevo
  que el kit instalado.
- Que lo que escribe `init` funcione sin tocarlo y pase las dos herramientas.
- No aflojar una puerta sin explicarlo (AGENTS.md).
- Que una versión de parche del kit llegue sola, pero no una de terceros.

## Alternativas consideradas

### El commit de ci.yml

- **El que da Composer.** `Composer\InstalledVersions` sabe la versión y el
  commit del kit instalado, que es el que corre `init`, así que R-10.5 se
  cumple desde el primer momento. Como contra, con un kit en desarrollo el
  comentario dice `dev-main` y no una etiqueta.
- **Uno fijo en la plantilla.** Caduca con cada versión, y la plantilla de la
  v1.0.0 no puede llevar el commit de la propia v1.0.0.
- **Un marcador para rellenar a mano.** Un paso más en cada aplicativo, y un
  `ci.yml` que no funciona hasta entonces.

### El SHA de 64 caracteres ante zizmor

- **Mantener el SHA completo con `# zizmor: ignore[unpinned-uses]`** en la
  misma línea, explicado en un comentario. Cumple R-10.4, y el comentario de
  la versión sigue antes de la excepción, donde Dependabot lo sustituye
  (`version_commenter.rb:34` solo cambia la versión dentro del comentario). Es
  un falso positivo y no una referencia móvil, pero sigue siendo una
  excepción.
- **Referenciar por etiqueta.** zizmor pasa sin excepción, pero incumple R-10.4,
  y una etiqueta se puede mover.
- **Rehacer el repositorio del kit con SHA-1.** Lo arreglaría todo de raíz,
  pero cambia la historia y las URL de un repositorio público, y es decisión
  de quien lo administra.

### La mezcla automática

- **`pull_request` con el autor del PR**, como en la documentación de GitHub
  (`automate-dependabot-with-actions.md`). `pull_request_target` corre con
  escritura y con los secretos, y zizmor lo marca (`dangerous-triggers`). En
  un PR de Dependabot, `github.actor` puede ser otra persona.
- **Los dos nombres del kit, solos y de parche.** `contains(fromJSON(...),
  dependency-names)` exige que el PR traiga solo el kit: un PR agrupado con
  otra dependencia no entra.

## Decisión

- `init` escribe `snippet-app.json`, el `Makefile`, `dependabot.yml`, `ci.yml` y
  `dependabot-auto-merge.yml`, todos o ninguno, sin sobrescribir nada y con el
  manifiesto validado contra el esquema antes de escribir. No escribe el
  fragmento de `composer.json` (el aplicativo ya tiene uno, o no habría
  instalado el kit) ni `.wp-env.json` (§18.1).
- `ci.yml` llama a `app-ci.yml` por el commit y la versión que da
  `InstalledVersions`, con `# zizmor: ignore[unpinned-uses]` detrás de la
  versión.
- Dependabot revisa a diario Composer y las acciones, con siete días de espera
  para todo menos el kit (`exclude: ateeducacion/wp-snippet-app-kit*`).
- `dependabot-auto-merge.yml` deja en cola con `gh pr merge --auto --squash` un
  PR de Dependabot que solo sube el kit y solo de parche. GitHub lo mezcla
  cuando tiene lo que pide la regla de la rama.
- El job `workflows` de `ci.yml` corre `init` y pasa actionlint y zizmor sobre
  lo que escribe.

## Consecuencias

### Positivas

- Un aplicativo nuevo tiene CI y Dependabot sin escribir YAML, fijados al kit
  que instaló.
- Las plantillas se prueban como las escribe `init`, no con marcadores.

### Negativas

- La excepción de zizmor está en cada aplicativo. Si zizmor llega a reconocer
  los SHA de 64, hay que quitarla a mano.
- Nadie ha comprobado todavía que Dependabot actualice un SHA de 64: según su
  código, no lo reconoce como commit. Si no lo actualiza, la mezcla automática
  solo llega al PR de Composer, y el de `ci.yml` se sube a mano. El piloto lo
  dirá (§18.13).
- Tampoco se ha comprobado que GitHub Actions acepte un SHA de 64 en `uses:`.
  El CI del kit llama a `app-ci.yml` por ruta local y no lo ejercita.
- Una versión de parche llega en dos PR. El de `ci.yml` falla R-10.5 mientras
  no se mezcle el de Composer, y después hay que volver a lanzarlo.
- `init` se niega en un aplicativo que ya tiene `.github/dependabot.yml`, como
  los cuatro de hoy: esos migran a mano con `MIGRATION.md`.
- Con el disco lleno, un directorio que `init` creó puede quedarse vacío.

### Neutras

- `templates/consumer/composer.json` es un fragmento para copiar a mano, con
  las mismas herramientas que el aplicativo con el que el CI del kit prueba
  `app-ci.yml`, y un test lo mantiene igual.

## Fuentes

- zizmorcore/zizmor@22b14419e0a7, `crates/zizmor/src/models/repo_ref.rs:199-211`.
- dependabot/dependabot-core@0aaa7c028bad: `common/lib/dependabot/git_commit_checker.rb:151-153`,
  `github_actions/lib/dependabot/github_actions/file_parser.rb:161-175`,
  `github_actions/lib/dependabot/github_actions/file_updater/workflow_updater/version_commenter.rb:24-35`.
- dependabot/fetch-metadata v3.1.0 (`25dd0e34f4fe68f24cc83900b1fe3fe149efef98`), `action.yml` y su README,
  «Enabling auto-merge».
- GitHub Docs, `content/code-security/tutorials/secure-your-dependencies/automate-dependabot-with-actions.md`.
- Experimento: `bin/snippet-app init` en un directorio vacío, y después
  `actionlint` y `uvx zizmor@1.33.1 --offline` sobre él.
