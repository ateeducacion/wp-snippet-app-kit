---
id: REGISTRO-ADR
title: "Índice de estados de las ADR"
status: Propuesta
date: 2026-12-08
related:
  issues: []
  prs: [1, 2]
  adrs: [ADR-0001, ADR-0002, ADR-0003, ADR-0004, ADR-0005, ADR-0006]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# Índice de ADR

La tabla es el registro único de estados. Ver la [guía](README.md) y la
[plantilla](plantilla.md).

Las cinco primeras se redactaron el 2026-12-08, antes de escribir código, a
partir del [inventario de los empaquetadores](../inventario-empaquetadores.md).

| ID | Título | Estado |
|----|--------|--------|
| [ADR-0001](ADR-0001-el-kit-sustituye-al-andamiaje-copiado.md) | El kit sustituye al andamiaje copiado entre aplicativos | Propuesta |
| [ADR-0002](ADR-0002-se-distribuye-por-repositorio-vcs-y-etiquetas.md) | El kit se distribuye desde GitHub con etiquetas semver | Propuesta |
| [ADR-0003](ADR-0003-el-empaquetador-reescribe-el-namespace-del-kit.md) | El empaquetador reescribe el namespace del kit al de cada aplicativo | Propuesta |
| [ADR-0004](ADR-0004-un-solo-empaquetador-con-la-union-de-los-arreglos.md) | Un solo empaquetador con la unión de los arreglos de los cinco | Propuesta |
| [ADR-0005](ADR-0005-cobertura-y-mutacion-al-cien-por-cien.md) | Cobertura y mutación al cien por cien, con puertas que se prueban | Sustituida por [ADR-0017](ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md) |
| [ADR-0006](ADR-0006-php-8-3-como-minimo.md) | PHP 8.3 como mínimo del kit y de los bundles | Propuesta |
| [ADR-0007](ADR-0007-la-sincronizacion-no-adivina.md) | La sincronización no adivina qué snippet es cuál ni cómo está codificado | Propuesta |
| [ADR-0008](ADR-0008-la-suite-wordpress-corre-en-wp-env.md) | La suite wordpress corre en wp-env y su cobertura se une a la del anfitrión | Propuesta |
| [ADR-0009](ADR-0009-la-cli-sabe-que-esta-en-wordpress-por-args.md) | La CLI sabe que está en WordPress por $args y recibe Code Snippets de load.php | Propuesta |
| [ADR-0010](ADR-0010-el-job-consumers-compila-el-main-de-cada-aplicativo.md) | El job consumers compila el main de cada aplicativo y solo falla cuando ha migrado | Propuesta |
| [ADR-0011](ADR-0011-el-makefile-comun-lee-el-manifiesto-y-cede-cada-objetivo.md) | El Makefile común lee el manifiesto y cede cada objetivo al aplicativo | Propuesta |
| [ADR-0012](ADR-0012-el-ci-de-un-aplicativo-corre-los-objetivos-de-make.md) | El CI de un aplicativo es un workflow reutilizable que corre los objetivos de make | Propuesta |
| [ADR-0013](ADR-0013-el-kit-lleva-las-skills-de-terceros-que-comparten-los-aplicativos.md) | El kit lleva las skills de terceros que comparten los aplicativos y las actualiza cada semana | Propuesta |
| [ADR-0014](ADR-0014-el-aplicativo-llama-al-kit-por-etiqueta.md) | El aplicativo llama al workflow del kit por etiqueta y Dependabot solo mezcla sus parches | Propuesta |
| [ADR-0015](ADR-0015-la-publicacion-pasa-la-puerta-de-ci-sobre-la-etiqueta.md) | La publicación pasa la puerta de ci.yml sobre la etiqueta antes de crear la Release | Propuesta |
| [ADR-0016](ADR-0016-una-closure-de-src-no-lleva-ramas.md) | Una closure de src/ no lleva ramas: se extraen a un método con nombre | Propuesta |
| [ADR-0017](ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md) | Umbrales de cobertura y mutación medidos, en vez del cien por cien en todo | Propuesta |
| [ADR-0018](ADR-0018-el-orden-de-carga-se-lee-sin-ejecutarlo.md) | El empaquetador lee load-order.php como lista literal, sin ejecutarlo | Propuesta |
