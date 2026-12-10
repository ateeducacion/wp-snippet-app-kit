---
id: ADR-0013
title: "El kit lleva las skills de terceros que comparten los aplicativos y las actualiza cada semana"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [24]
  adrs: [ADR-0001, ADR-0002, ADR-0012]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0013: El kit lleva las skills de terceros que comparten los aplicativos y las actualiza cada semana

## Estado

Propuesta

## Contexto

Cada aplicativo público guarda sus skills de agentes en `.agents/skills/`, con
una copia en `.claude/skills/` porque en Windows los enlaces simbólicos no
funcionan sin configurarlos. Las de terceros llevan en el frontmatter de su
`SKILL.md` de dónde salen (`metadata.github-repo`, `github-path`,
`github-tree-sha` y `github-ref`), y un workflow semanal,
`update-agent-skills.yml`, las actualiza con `erseco/update-agent-skills` y
abre un PR. Así, cada skill se actualiza cuatro veces, una por aplicativo, y
cada aplicativo revisa el mismo cambio.

R-11.1 pide que `skills/` del kit tenga solo las de terceros que hoy son
idénticas en todos, con su procedencia y su licencia SPDX. R-11.2 pide un
workflow semanal que abra un PR. R-11.3 pide `skills:sync`, que las copia en
las dos carpetas del aplicativo, y `skills:check`, que comprueba las copias, y
R-7.2 que `check` corra `skills:check`.

## Problema

¿Qué skills lleva el kit, cómo se sabe que se pueden redistribuir, cómo se
mantienen al día y cómo llegan a cada aplicativo?

## Factores de decisión

- **Verbatim.** Una skill que diverge de su origen ya no se puede actualizar
  con `gh skill update`.
- **Nada propio de un aplicativo** (AGENTS.md): una skill hecha a medida trae
  dentro su dominio.
- **Licencias.** El kit es GPL-3.0-or-later y redistribuye lo que lleva.
- **Sin secretos** en el CI del kit si se puede evitar.

## Alternativas consideradas

### Qué skills

Se compararon las de los cuatro aplicativos públicos, en su `main`, por el
contenido de cada fichero. Once son de terceros e idénticas en los cuatro:
seis de `WordPress/agent-skills`, `github-actions-hardening`,
`playwright-cli`, `security-audit`, `wp-code-snippets` y
`wp-plugin-security`. Quedan fuera `changelog` (propia, distinta en
procedimientos), `profiler` (propia, solo en dos y distinta) y
`manage-procedures` (propia de procedimientos).

La alternativa era llevar también las propias que se parecen. Se descarta:
cada una describe los objetivos y las decisiones de su aplicativo.

`wp-plugin-security` se quedó fuera al principio. Un ejemplo de
`references/secrets.md`, línea 61, ponía el secreto en una ruta dentro de un
directorio personal, y `scripts/check-public.php` no deja publicar rutas así.
Había tres salidas:

- **Que `check-public.php` no mire las skills de terceros**, como hace el
  `check-public.mjs` de los aplicativos con las que tienen `github-repo:`.
  *En contra:* afloja una puerta de publicación, y AGENTS.md no lo permite
  para que pase un PR.
- **Corregir la línea en el kit.** *En contra:* la skill se aparta de su
  origen y `gh skill update` ya no la actualiza.
- **Pedir el cambio en su origen y esperar.** Se abrió
  [fernandotellado/ai-skills#1](https://github.com/fernandotellado/ai-skills/issues/1).
  Mientras tanto, cada aplicativo sigue con su copia.

Se eligió la tercera: la decidió quien mantiene el kit. El origen cambió la
ruta por `/srv/secret-token/config.php` el 2026-12-10, y la skill entra como
las demás, instalada con `gh skill install` desde su origen.

### La licencia de cada una

La del `license:` del frontmatter cuando la skill la declara
(`wp-code-snippets`, `GPL-3.0-or-later`, y `wp-plugin-security`,
`GPL-2.0-or-later`), y si no, la del repositorio. En
`fernandotellado/ai-skills` no coinciden: su `LICENSE` es el texto de la GPL
versión 3, y su README y la skill dicen `GPL-2.0-or-later`. Las dos son
compatibles con el kit. La API de GitHub da
`NOASSERTION` para `WordPress/agent-skills`, pero su `LICENSE` es la GPL
versión 2 «o posterior» y su README dice `GPL-2.0-or-later`. Las demás son
MIT y Apache-2.0. Todas son compatibles con GPL-3.0-or-later (Apache-2.0, con
la versión 3).

### Cómo se actualizan

- **El mismo workflow que los aplicativos**: `erseco/update-agent-skills` sobre
  `skills/` y `peter-evans/create-pull-request`. *En contra:* un PR abierto con
  el token del job no arranca ningún workflow, así que llega sin CI. Hay que
  cerrarlo y volver a abrirlo para que corra.
- **Con un token propio** (una GitHub App o un token de grano fino), el PR
  arrancaría el CI. *En contra:* es un secreto más en un repositorio público,
  con permiso de escritura.

Se elige el token del job. El PR lo dice en su descripción.

### Cómo llegan al aplicativo

- **Que `make skills-sync` las traiga del kit.** *En contra:* R-8.1 pide que
  los objetivos de make se comporten como hoy en los aplicativos, donde
  `skills-sync` copia `.agents/skills/` en `.claude/skills/`.
- **Subcomandos de la CLI** (R-11.3), que tocan solo las skills del kit y se
  prueban sin make. `make check` ya llama a `snippet-app check`, que corre
  `skills:check`, así que avisa de una copia vieja.

## Decisión

- `skills/` lleva las once: diez copiadas byte a byte de `wp-eventos`, y
  `wp-plugin-security` instalada desde su origen cuando se corrigió el
  ejemplo. `skills/README.md` da el origen y la licencia SPDX de cada una.
- `tests/Unit/Cli/SkillsTest.php` comprueba que cada una tiene su nombre y su
  procedencia en el frontmatter y una fila en el README con una licencia
  compatible, la suya si la declara.
- `.github/workflows/update-skills.yml` corre cada lunes y a mano. Actualiza
  `skills/` y, si algo cambió, abre o actualiza el PR de la rama
  `deps/skills-update`. Su concurrencia se cancela, como pide R-14.1 a los
  workflows del kit. Los aplicativos usan `cancel-in-progress: false`, pero
  con un cron semanal dos ejecuciones solo coinciden si alguien lanza una a
  mano, y la nueva hace lo mismo que la cancelada.
- `skills:sync` escribe cada skill del kit en un directorio oculto junto a su
  sitio en las dos carpetas (`.<skill>.tmp`). Si alguna no se puede escribir,
  borra esos directorios y no toca nada más (R-2.5.4). Si se escriben todas, cada
  una pasa a su sitio con `rename()` y lo que hubiera allí (una copia vieja,
  un fichero o un enlace) se borra sin seguir enlaces. Las demás skills del
  aplicativo no se tocan. Si `.claude/skills` (o `.claude`) es un enlace a
  `.agents/skills`, las dos carpetas son una: cada skill se escribe una vez y
  el enlace se queda. Si algo falla, también se borran las carpetas que no
  estaban.
- `skills:check` da un diagnóstico por cada copia que difiere, en el primer
  fichero, ordenado por bytes, que falta, sobra o es distinto. Para una skill
  del kit propone `snippet-app skills:sync` y para una del aplicativo,
  `make skills-sync`. Los directorios ocultos y los ficheros sueltos, como el
  `README.md` de `.agents/skills/` de los aplicativos, no son skills.
- `skills/` no entra en PHPCS, PHPMD ni PHPStan del kit, que solo miran `src`,
  `bin`, `config`, `scripts` y `tests`: no es código del kit.

## Consecuencias

### Positivas

- Una skill se actualiza en un solo PR, en el kit, y llega a los aplicativos
  con el kit.
- La procedencia y la licencia de cada skill las comprueba un test.

### Negativas

- El PR semanal llega sin CI hasta que alguien lo cierra y lo vuelve a abrir.
- `skills/` pesa 900 KB y va en el paquete de Composer. ADR-0002 decide sacar
  `tests/` y `docs/` del zip, pero `skills/` tiene que ir.
- `skills:sync` copia el contenido, no los permisos. En su origen,
  `wp-plugin-security` tiene tres scripts ejecutables, pero `gh skill install`
  los escribe sin el bit, igual que estaban en los aplicativos, y la skill los
  llama siempre con su intérprete (`bash scripts/selftest.sh`). Una skill que
  necesite el bit obliga a copiarlo también.
- `snippet-app check` falla en un aplicativo que adopta el kit hasta que corre
  `skills:sync`.
- El CI común, `app-ci.yml`, no corre `make check` ni `skills:check`: una
  copia vieja solo la ve quien corre `make check`. Añadirlo es cambiar R-10.1.
- Solo se compararon los cuatro aplicativos públicos. Si el privado tiene una
  versión distinta de alguna, la recibirá al migrar.
- Los aplicativos siguen teniendo su `update-agent-skills.yml`. Al migrar, el
  suyo solo debe tocar sus skills propias, o el kit y el aplicativo
  actualizarían las mismas por dos caminos.

## Fuentes

- `main` de los cuatro aplicativos públicos: `wp-eventos`
  `d79bd2b280a572543b75a3c6f139a045c9a8ed0d`, `wp-formacion`
  `7661c7dc4206bfef70c525a0173744e3c40324b5`, `wp-procedimientos`
  `7ed046b0e2443324dd363273432820ca4eae2ea1` y `wp-psicologia-educativa`
  `3f763390b9d64e679d82d4ce227c012b810261db`. Experimento reproducible: el
  hash de los `shasum` de cada directorio de `.agents/skills/`, ordenados por
  ruta, en cada uno.
- `wp-eventos`, `.agents/skills/README.md` (por qué copia y no enlace, y cómo
  se instalan las de terceros) y `.github/workflows/update-agent-skills.yml`,
  líneas 12, 13 y 32, en el mismo commit.
- `gh api repos/<origen>/license`: `MIT` para `github/awesome-copilot` y
  `cloudflare/security-audit-skill`, `Apache-2.0` para
  `microsoft/playwright-cli`, `NOASSERTION` para `WordPress/agent-skills`, y su
  `LICENSE` y su README.
- [fernandotellado/ai-skills#1](https://github.com/fernandotellado/ai-skills/issues/1)
  y el commit `5ff4a904816696ad6f088c8ec4e5e481240de4f3` de ese repositorio,
  que cambia el ejemplo. `gh skill install fernandotellado/ai-skills
  wp-plugin-security --dir skills` lo instala con `github-tree-sha`
  `6d0d5e0584d76c70a7c9d0ea000cd6c87c4ecfe6`. Comparada con la copia de
  `wp-eventos`, solo cambian esa línea, el `github-tree-sha` y un
  `github-repo-id` nuevo en el frontmatter. Los modos de su árbol, con
  `gh api repos/fernandotellado/ai-skills/git/trees/<sha>?recursive=1`.
- `erseco/update-agent-skills` v1.2.0, `action.yml`: las entradas `dir` y
  `github-token` y las salidas `changed` y `updated-skills`.
- `peter-evans/create-pull-request` v8.1.3: `docs/concepts-guidelines.md`
  («Triggering further workflow runs») y `src/create-pull-request.ts`, línea
  100, que pone su propio token, así que el checkout puede ir con
  `persist-credentials: false`.
- `zizmor` 1.33.1 sobre `update-skills.yml`, con y sin `--offline`: sin
  hallazgos.
