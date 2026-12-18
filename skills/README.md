# Skills de agentes

El kit distribuye las skills de terceros que comparten los aplicativos.
Cada `SKILL.md` conserva los datos de su origen en el frontmatter
(`metadata.github-repo`, `github-path` y `github-tree-sha`). El kit usa
`gh skill update` para proponer las actualizaciones en un PR independiente.

Aquí solo hay skills de terceros. Las propias de un aplicativo se quedan en él,
aunque otro tenga una parecida, porque traen dentro su dominio: `changelog` y
`profiler` no están por eso, y además no son iguales en todos.

## Cómo llegan a un aplicativo

Con el kit. Al actualizarlo, el aplicativo recibe las versiones nuevas en
`vendor/ateeducacion/wp-snippet-app-kit/skills/`. `vendor/bin/snippet-app
skills:sync` las copia en `.agents/skills/` y `.claude/skills/`, y
`skills:check` falla si alguna copia difiere (R-11.3).

En el aplicativo, `make skills-sync` llama a `skills:sync` y `make check-skills`
a `skills:check`. Las skills propias se editan en `.agents/skills/` y la
sincronización actualiza su copia en `.claude/skills/`. Las que aporta el kit
se sustituyen en ambas carpetas. Revise las coincidencias de nombres antes
de sincronizar. Si el kit deja de traer una skill, el aplicativo decide si
conservarla y quién se hará cargo de actualizarla.

## Cómo se actualizan

`.github/workflows/update-skills.yml` las actualiza cada lunes desde su origen
y abre un PR con lo que haya cambiado. No se reformatean ni se corrigen aquí:
una skill que diverge de su origen ya no se puede actualizar. Si una necesita
un cambio, se propone en su repositorio.

Cada skill lleva su `LICENSE` con el aviso de copyright y el texto de su
licencia, porque se distribuye y se sincroniza sola, fuera del repositorio
donde está el `LICENSE` del kit. `SkillsTest` falla si una skill no lo lleva.

## Las que hay

| Skill | Origen | Licencia |
|---|---|---|
| `blueprint` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `github-actions-hardening` | [`github/awesome-copilot`](https://github.com/github/awesome-copilot) | `MIT` |
| `playwright-cli` | [`microsoft/playwright-cli`](https://github.com/microsoft/playwright-cli) | `Apache-2.0` |
| `wp-code-snippets` | [`erseco/code-snippets-client`](https://github.com/erseco/code-snippets-client) | `GPL-3.0-or-later` |
| `wp-performance` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `wp-playground` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `wp-plugin-development` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `wp-plugin-security` | [`fernandotellado/ai-skills`](https://github.com/fernandotellado/ai-skills) | `GPL-2.0-or-later` |
| `wp-wpcli-and-ops` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |

La licencia es la que declara la propia skill en su frontmatter
(`wp-code-snippets` y `wp-plugin-security`) o, si no la declara, la del
repositorio de origen. Todas se pueden redistribuir con el kit, que es
GPL-3.0-or-later: MIT y GPL-2.0-or-later son compatibles con ella, y
Apache-2.0 lo es con la versión 3 de la GPL.

## Las que se quitaron

`security-audit` (MIT, de `cloudflare/security-audit-skill`) y
`wp-project-triage` (GPL-2.0-or-later, de `WordPress/agent-skills`) ya no se
distribuyen con el kit: la primera es genérica y ocupa casi la mitad del
tamaño de las skills, y la segunda no reconoce un aplicativo de snippets.
Quitarlas del kit **no borra las copias que un aplicativo ya sincronizó** en
`.agents/skills/` y `.claude/skills/`: cada aplicativo decide si las conserva o
las borra. El kit no borra skills propias ni ajenas.

`wp-plugin-development` menciona en una instrucción
`skills/wp-project-triage/scripts/detect_wp_project.mjs`, que ya no viaja con el
kit. No se corrige aquí: una skill que diverge de su origen deja de poder
actualizarse, y el origen todavía tiene las dos.
