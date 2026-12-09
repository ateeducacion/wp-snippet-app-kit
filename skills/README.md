# Skills de agentes

Las skills de terceros que hoy tienen idénticas los cuatro aplicativos
públicos, copiadas tal cual. Cada `SKILL.md` conserva en su frontmatter de
dónde sale (`metadata.github-repo`, `github-path` y `github-tree-sha`), y por
eso se puede actualizar con `gh skill update`.

`wp-plugin-security` también la comparten, pero todavía no está: un ejemplo
suyo usa una ruta de un directorio personal, que `scripts/check-public.php`
no deja publicar, y no se puede cambiar sin apartarse del origen. Entrará
cuando se resuelva
[fernandotellado/ai-skills#1](https://github.com/fernandotellado/ai-skills/issues/1).

Aquí solo hay skills de terceros. Las propias de un aplicativo se quedan en él,
aunque otro tenga una parecida, porque traen dentro su dominio: `changelog` y
`profiler` no están por eso, y además no son iguales en todos.

## Cómo llegan a un aplicativo

Con el kit. Al actualizarlo, el aplicativo recibe las versiones nuevas en
`vendor/ateeducacion/wp-snippet-app-kit/skills/`. `vendor/bin/snippet-app
skills:sync` las copia en `.agents/skills/` y `.claude/skills/`, y
`skills:check` falla si alguna copia difiere (R-11.3).

## Cómo se actualizan

`.github/workflows/update-skills.yml` las actualiza cada lunes desde su origen
y abre un PR con lo que haya cambiado. No se reformatean ni se corrigen aquí:
una skill que diverge de su origen ya no se puede actualizar. Si una necesita
un cambio, se propone en su repositorio.

## Las que hay

| Skill | Origen | Licencia |
|---|---|---|
| `blueprint` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `github-actions-hardening` | [`github/awesome-copilot`](https://github.com/github/awesome-copilot) | `MIT` |
| `playwright-cli` | [`microsoft/playwright-cli`](https://github.com/microsoft/playwright-cli) | `Apache-2.0` |
| `security-audit` | [`cloudflare/security-audit-skill`](https://github.com/cloudflare/security-audit-skill) | `MIT` |
| `wp-code-snippets` | [`erseco/code-snippets-client`](https://github.com/erseco/code-snippets-client) | `GPL-3.0-or-later` |
| `wp-performance` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `wp-playground` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `wp-plugin-development` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `wp-project-triage` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |
| `wp-wpcli-and-ops` | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) | `GPL-2.0-or-later` |

La licencia es la que declara la propia skill en su frontmatter
(`wp-code-snippets`) o, si no la declara, la del repositorio de origen. Todas se pueden redistribuir con el kit, que es
GPL-3.0-or-later: MIT y GPL-2.0-or-later son compatibles con ella, y
Apache-2.0 lo es con la versión 3 de la GPL.
