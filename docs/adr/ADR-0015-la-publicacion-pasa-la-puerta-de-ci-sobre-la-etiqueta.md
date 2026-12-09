---
id: ADR-0015
title: "La publicación pasa la puerta de ci.yml sobre la etiqueta antes de crear la Release"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: [27]
  adrs: [ADR-0002, ADR-0005, ADR-0014]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0015: La publicación pasa la puerta de ci.yml sobre la etiqueta antes de crear la Release

## Estado

Propuesta

## Contexto

R-15.2 pide que `release.yml`, al recibir una etiqueta `v*`, compruebe que
coincide con la primera versión del CHANGELOG, ejecute la puerta completa y
cree la GitHub Release con la sección del CHANGELOG. R-15.3 pide que una
versión de parche no cambie ningún `expected.diff` de los aplicativos, R-15.4
que el CHANGELOG siga Keep a Changelog y R-15.5 que el zip no lleve `tests/`,
`docs/` ni `.github/`.

La puerta completa ya está escrita: es `ci.yml`, con la cobertura, Infection,
los mutantes con nombre, el golden de los aplicativos (el privado con su
token) y la integración con Code Snippets. Usa cuatro secretos.

## Problema

¿Cómo corre `release.yml` la puerta sin escribirla dos veces, y qué comprueba
antes de publicar?

## Factores de decisión

- Una sola definición de la puerta (ADR-0005).
- Que la Release solo exista si la puerta pasó sobre el commit de la etiqueta.
- Que una etiqueta equivocada falle en segundos, no tras media hora de CI.
- Que zizmor siga sin hallazgos.

## Alternativas consideradas

- **Copiar los jobs de `ci.yml` en `release.yml`.** Dos puertas que acaban
  siendo distintas.
- **`workflow_run` tras el CI de la etiqueta.** zizmor lo marca
  (`dangerous-triggers`): corre con los permisos de la rama por defecto sobre
  lo que produjo otro workflow.
- **`ci.yml` como workflow reutilizable (`workflow_call`).** Es la elegida.
  Los secretos pasan uno a uno, porque `secrets: inherit` le daría a `ci.yml`
  todos los del repositorio, y zizmor también lo marca (`secrets-inherit`).
  `release.yml` no tiene concurrencia propia, así que no choca con el grupo de
  `ci.yml`, que GitHub calcula con el nombre del workflow que llama.

Para R-15.3, la etiqueta anterior es exactamente `vX.Y.(Z-1)`, y si no existe
la publicación falla: con semver estricto no se salta un parche. La
comparación es la de R-15.3, los `expected.diff`. Si se refresca la copia de
un aplicativo (`update-consumers.php`), su `expected.diff` puede cambiar sin
que cambie el kit, y esa versión ya no puede ser de parche.

## Decisión

- `release.yml` tiene tres jobs. `check` corre `scripts/release.php` sobre la
  etiqueta, `gate` llama a `ci.yml` con sus cuatro secretos y `publish`, el
  único con `contents: write`, crea la Release con las notas que vuelve a
  sacar el mismo script.
- `scripts/release.php vX.Y.Z` comprueba que la etiqueta es la primera
  versión del CHANGELOG. Si es de parche, comprueba también que ningún
  `tests/fixtures/consumers/*/expected.diff` cambia desde `vX.Y.(Z-1)`. Si
  todo cuadra, imprime la sección de esa versión.
- `ChangelogTest` comprueba la forma del CHANGELOG, y que su primera versión
  es `Init::VERSION`. Con eso, la etiqueta que acepta `release.php` es también
  la que escribe `init` y la de `KIT_WORKFLOW_VERSION` (ADR-0014).
- Los tipos de cambio son los seis de Keep a Changelog en castellano (la
  página en español los deja en inglés). Además, una versión puede llevar
  «Limitaciones conocidas», explicado en el preámbulo del CHANGELOG.
- `.gitattributes` deja fuera del zip `tests/`, `docs/` y `.github/`, y
  también `AGENTS.md` y `CLAUDE.md`: son instrucciones para quien cambia el
  kit, y un agente que trabaja en un aplicativo podría leerlas en `vendor/`
  como si fueran del aplicativo.

## Consecuencias

### Positivas

- La Release solo aparece si la puerta pasó sobre el commit de la etiqueta.
- Una etiqueta que no es la del CHANGELOG falla en el primer job.

### Negativas

- `ci.yml` declara sus secretos en `workflow_call`, y cada secreto nuevo hay
  que añadirlo en los dos ficheros. `WorkflowPolicyTest` falla si falta.
- La etiqueta ya está empujada cuando la puerta corre: si falla, se arregla
  en `main` y se publica otra versión. Mover la etiqueta no está permitido.
- Composer lee la etiqueta, no la Release: un aplicativo puede instalar una
  versión cuya puerta falló. Por eso solo se etiqueta un commit de `main` con
  el CI en verde.

### Neutras

- El script corre con el PHP 8.3 que trae la imagen `ubuntu-24.04`, sin
  `setup-php`.

## Fuentes

- GitHub Docs, «Reusing workflows»: los secretos de un workflow llamado y el
  contexto `github` del que llama.
- zizmor 1.33.1, auditorías `dangerous-triggers` y `secrets-inherit`;
  `uvx zizmor@1.33.1 --offline .github/workflows`, sin hallazgos.
- Keep a Changelog 1.1.0 en español, https://keepachangelog.com/es-ES/1.1.0/.
