---
id: ADR-0002
title: "El kit se distribuye desde GitHub con etiquetas semver"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: [ADR-0001, ADR-0005, ADR-0006]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0002: El kit se distribuye desde GitHub con etiquetas semver

## Estado

Propuesta

## Contexto

Los aplicativos necesitan instalar el kit con Composer (ADR-0001) y recibir sus
actualizaciones. El encargo excluye Packagist. El repositorio es público en
GitHub.

Composer admite un repositorio de tipo `vcs`: lee las etiquetas del
repositorio, quita el prefijo `v` y trata cada una como una versión. Cuando el
repositorio está en GitHub, descarga el zip de la etiqueta, que respeta los
`export-ignore` de `.gitattributes` (documentación de Composer, artículos
«Versions and constraints» y «Libraries»).

Además del paquete, los aplicativos usarán el workflow reutilizable
`app-ci.yml` del kit. GitHub lo resuelve por su referencia en `uses:`, no por
Composer, así que el workflow y el paquete se fijan por separado.

## Problema

¿Cómo se publican las versiones del kit, cómo las fija cada aplicativo y cómo
le llegan las nuevas?

## Factores de decisión

- Sin Packagist ni otro registro que mantener.
- Que el aplicativo sepa qué cambia antes de actualizar.
- Que un aplicativo no reciba un cambio incompatible sin pedirlo.
- Que una actualización de parche pueda entrar sin trabajo, pero con revisión
  (ADR-0034 de los aplicativos).
- Que el workflow reutilizable no pueda cambiar por debajo de un aplicativo.

## Alternativas consideradas

### Opción 1: repositorio `vcs` y etiquetas `vX.Y.Z`

Cada aplicativo añade el repositorio a `repositories` y pide
`"ateeducacion/wp-snippet-app-kit": "^1.0"` en `require-dev`. Cada versión es
una etiqueta, con su GitHub Release. Dependabot abre los PR de actualización.

### Opción 2: Packagist

Simplifica el `composer.json` de cada aplicativo (sin `repositories`), pero
el encargo lo excluye y publica el paquete en un registro que no es del
equipo.

### Opción 3: repositorio Composer propio (Satis o Private Packagist)

Otro servicio que alojar y mantener para un solo paquete.

### Opción 4: rama `main` sin etiquetas (`dev-main`)

Cada aplicativo recibiría cualquier commit de `main`. Sin versiones no hay
semver, ni CHANGELOG por versión, ni forma de decir «solo parches».

## Decisión

Haremos la opción 1.

- **Versiones.** Cada versión es una etiqueta `vX.Y.Z` en `main`, con su
  GitHub Release. Semver estricto: es versión mayor todo lo que obligue a
  tocar un aplicativo, y una de parche no cambia ningún bundle golden
  (R-15.3). El CHANGELOG sigue Keep a Changelog.
- **Quién etiqueta.** Ninguna etiqueta se crea ni se empuja sin autorización
  explícita de quien mantiene el kit. `release.yml` no crea etiquetas: al
  recibir una, comprueba que coincide con el CHANGELOG, pasa la puerta completa
  y crea la Release.
- **El paquete.** `.gitattributes` saca del zip `tests/`, `docs/`, `tools/` y
  `.github/`. Las fixtures golden pesan varios megas y ningún aplicativo las
  necesita.
- **El workflow.** Cada aplicativo lo referencia por la etiqueta de una
  versión, `uses: ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml@v1.2.3`.
  Esta ADR decía «por SHA completo», pero el repositorio del kit usa SHA-256, y
  ni zizmor ni Dependabot lo reconocen como commit (ADR-0014).
  El workflow usa la CLI que instala Composer (`vendor/bin/snippet-app`), así
  que la lógica la fija `composer.lock` y el workflow solo orquesta.
- **Actualizaciones.** La plantilla de Dependabot revisa a diario `composer` y
  `github-actions`. La de mezcla automática activa `--auto` solo en los parches
  del kit. La regla de rama sigue pidiendo una aprobación humana y la CI en
  verde, así que nada entra sin revisión.

## Consecuencias

### Positivas

- Ningún servicio nuevo: GitHub aloja el código, las versiones y las notas.
- Un parche del kit llega a cada aplicativo como un PR que solo hay que
  aprobar.
- Un cambio mayor no llega solo: hay que cambiar `^1.0` a mano.

### Negativas

- Cada aplicativo repite el bloque `repositories` en su `composer.json`. Lo
  trae la plantilla.
- El workflow y el paquete pueden quedar en versiones distintas, porque
  Dependabot los actualiza en PR separados. Semver solo cubre un sentido: un
  kit más nuevo funciona con un workflow más viejo de la misma versión mayor,
  pero un workflow de la 1.3 puede usar una opción que el kit 1.2 no tiene.
  Por eso `app-ci.yml` comprueba al empezar la versión del kit instalada y
  falla con un mensaje que dice qué actualizar (R-10.5).
- Composer consulta la API de GitHub para leer las etiquetas, que tiene un
  límite para peticiones sin autenticar. En CI hay que darle un token; el
  `GITHUB_TOKEN` del job basta.
- Falta comprobar en el piloto que Dependabot actualiza un paquete de un
  repositorio `vcs` y la referencia por etiqueta de un workflow reutilizable
  (pregunta abierta 13 de `REQUIREMENTS.md`).

### Neutras

- Pasar a Packagist más adelante no rompe a nadie: basta con quitar el bloque
  `repositories`.

## Adenda — 2026-12-08: sin `tools/`

Con PHP 8.3 como mínimo ([ADR-0006](ADR-0006-php-8-3-como-minimo.md)),
Infection va en `require-dev` y el directorio `tools/` no existe. El zip excluye
`tests/`, `docs/` y `.github/` (R-15.5).

*Asistencia de IA: Claude Code (claude-opus-5-5).*
