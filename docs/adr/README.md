---
id: GUIA-ADR
title: "Guía de los registros de decisiones de arquitectura"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: []
  adrs: []
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# Registros de decisiones de arquitectura (ADR)

Esta guía es la de los aplicativos que usan el kit, adaptada. Así una ADR se
lee igual aquí que en cualquiera de ellos.

## Propósito

Una **ADR** recoge una decisión de arquitectura duradera con su razonamiento:
el contexto, el problema, las alternativas, la decisión y sus consecuencias.
Existe para que quien llegue después, persona o agente, pueda responder a «¿por
qué está hecho así?» sin buscar en hilos de PR.

Principios:

- **Evidencia antes que preferencia.** Cada afirmación técnica cita una fuente
  verificable.
- **Separar hechos, interpretación y decisión.** Los hechos del kit sobre los
  aplicativos están en el [inventario](../inventario-empaquetadores.md); las
  ADR los interpretan y deciden.
- **IDs estables y monótonos.** Un ID nunca se reutiliza.
- **Append-only.** Una decisión aceptada no se reescribe: se sustituye.

## Cuándo hace falta una ADR

Cuando un cambio introduce o modifica una decisión que quien venga después no
debería tener que volver a discutir. En este repositorio, por ejemplo:

- qué entra en el kit y qué se queda en cada aplicativo;
- la forma del manifiesto, de la CLI, de los objetivos de `make` o del
  workflow reutilizable, que son el contrato con los aplicativos;
- qué hace el empaquetador con el código de un aplicativo;
- la distribución y la política de versiones;
- el listón de pruebas y las puertas de CI.

**Política obligatoria:** toda decisión no trivial tomada con ayuda de una IA
se registra aquí con `ai_assistance` relleno (ver [AGENTS.md](../../AGENTS.md)).

## Cuándo no hace falta

- Corregir un error que devuelve el comportamiento previsto.
- Refactorizar sin cambio observable desde fuera.
- Actualizar dependencias, formato o textos.
- Cambios que solo tocan tests.

## Ubicación y nomenclatura

- Las ADR viven en `docs/adr/` y se llaman
  `ADR-NNNN-titulo-corto-en-kebab-case.md`.
- El siguiente ID es `max(existentes) + 1`, con ceros a la izquierda.
- [`plantilla.md`](plantilla.md) es la plantilla y [`registro.md`](registro.md)
  el índice, que se mantiene a mano.

## Estados

| Estado | Significado |
|--------|-------------|
| `Propuesta` | En discusión; todavía no acordada. |
| `Aceptada` | Acordada y en vigor. |
| `Rechazada` | Considerada y descartada. Se conserva como registro. |
| `Sustituida` | Reemplazada por una ADR posterior (ver `superseded_by`). |

## Asistencia de IA

```yaml
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
```

Si no intervino ninguna IA, `none` en los dos campos. El frontmatter registra
herramientas y enlaces, **no** nombres de personas: para la atribución están
las issues y los PR.

## Sustituir una ADR

1. Crea una ADR nueva con el siguiente ID y `supersedes: [ADR-XXXX]`.
2. En la antigua, `status: Sustituida` y `superseded_by: [ADR-YYYY]`.
3. Actualiza [`registro.md`](registro.md).

Para un matiz que no cambia la decisión basta una
`## Adenda — AAAA-MM-DD: <qué>` al final, con su línea de asistencia de IA.

Todo esto rige desde que la ADR se publica, y publicar es el commit en `main`.
Mientras el PR está abierto, la ADR se corrige en su propio texto.

## Lista de comprobación para revisión

- [ ] ID único y monótono, título en kebab-case.
- [ ] Contexto, problema, factores, alternativas, decisión y consecuencias.
- [ ] Consecuencias positivas, negativas y neutras declaradas con la misma
      dureza.
- [ ] Cada afirmación sobre un aplicativo cita ruta, commit y, si cabe, línea.
      Del aplicativo privado solo se citan comportamientos y cifras.
- [ ] `status` refleja la realidad y `ai_assistance` está relleno.
- [ ] [`registro.md`](registro.md) actualizado.
