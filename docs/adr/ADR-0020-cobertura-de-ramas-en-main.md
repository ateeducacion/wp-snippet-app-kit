---
id: ADR-0020
title: "La cobertura de ramas y caminos de Xdebug se mide en main, no en cada PR"
status: Propuesta
date: 2026-12-14
related:
  issues: [52]
  prs: []
  adrs: [ADR-0008, ADR-0017]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "SubQ Savant 1.4 Free"
---

# ADR-0020: La cobertura de ramas y caminos de Xdebug se mide en main, no en cada PR

## Estado

Propuesta. Necesita la aprobación de quien mantiene el kit: cambia cuándo se
aplica un mínimo ya aprobado, no su valor.

## Contexto

La [ADR-0017](ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md) aprobó los
mínimos actuales: con PCOV, 98 % de líneas y métodos en `src/`; con Xdebug, 95 %
de ramas, los caminos solo informativos y el 100 % de líneas, métodos y ramas en
`src/Build` y `src/Manifest`; y MSI 95 %, Covered MSI 98 % con mutantes con
nombre muertos.

El job `verify` de `.github/workflows/ci.yml` ejecuta, además de las suites con
PCOV, dos pasos con Xdebug y `--path-coverage` (la suite `unit` y
`phpunit.xdebug.xml.dist`), y el job `wordpress` repite `--path-coverage` dentro
de wp-env. El paso de Xdebug se midió en 1005 s en CI
([ADR-0017](ADR-0017-umbrales-de-cobertura-y-mutacion-medidos.md), ejecución
49037105445) y el job `verify` tiene un tope de 40 minutos.

La investigación del issue #52 comprobó que TurboCov no puede sustituir a
Xdebug en esta puerta: su modo de ramas son bloques básicos sin salidas ni
caminos, y el driver de PHPUnit solo entrega líneas a php-code-coverage. No hay
hoy un driver más barato que dé ramas y caminos.

### Medidas

macOS arm64, PHP 8.3.37, PHPUnit 12.5.48, Xdebug 3.5.3, suite `unit` (575
tests), informe del issue #52 y repetidas el 2026-12-14:

| Ejecución | Tiempo de pared | Memoria pico |
|---|---|---|
| Xdebug, solo líneas | 4,90 s | 82,1 MB |
| Xdebug, `--path-coverage` | **695,67 s** (mediana de 3) | 569,6 MB |
| Xdebug, `--path-coverage` limitado a `src/Build` y `src/Manifest` | 644,85 s | 594,9 MB |
| PCOV | 2,62 s | 66,9 MB |
| TurboCov en modo PCOV | 2,39 s | 77,2 MB |

Lo que dicen los números:

- **Las ramas solo llegan con `--path-coverage`.** Una ejecución con Xdebug sin
  esa opción tarda 5,32 s, pero su informe no tiene ramas ni caminos:
  `coverage-gate.php` responde «no tiene ramas ni caminos; genéralo con Xdebug
  y --path-coverage». PHPUnit 12 no tiene una opción de ramas separada.
- **El filtro no evita el coste.** Limitar la cobertura a `src/Build` y
  `src/Manifest` ahorra un 7 %, porque Xdebug instrumenta lo que se ejecuta
  igualmente.
- **Los caminos son el coste entero.** Quitar el paso con Xdebug de cada PR
  ahorra del orden de 11–17 minutos por ejecución (1005 s en CI, más la parte
  de wp-env), frente a los ~6 s que ahorraría cambiar PCOV por TurboCov.
- **Los caminos ya no bloquean:** su mínimo es `paths:0` y solo se informa.

## Problema

¿Cuándo se aplica la puerta de ramas de Xdebug: antes de mezclar cada PR, o en
`main` y en una ejecución programada, cuando el dato cuesta 11–17 minutos por
PR?

## Factores de decisión

- **Lo que bloquea es un mínimo, no un informe.** El 95 % de ramas y el 100 %
  de ramas de `src/Build` y `src/Manifest` son garantías aprobadas; moverlas de
  sitio cambia cuándo se aplican, no cuánto valen.
- **El PR ya paga la cobertura de líneas y métodos** con PCOV (2,62 s) y toda
  la mutación, que es lo que más señala una regresión de comportamiento.
- **Los caminos son informativos** desde la ADR-0017; hoy se calculan en cada
  PR aunque nadie los mire para bloquear.
- **Una rama sin cubrir suele verse antes** como línea o método sin cubrir, o
  como un mutante vivo, pero no siempre: una rama puede bajar de cobertura con
  el 98 % de líneas intacto.
- **El CI de main sigue siendo obligatorio**: una regresión que se cuele se ve
  en el siguiente push a main, y main protegida obliga a arreglarla antes de
  mezclar otra cosa.
- **La cola de runners**: 11–17 minutos por PR multiplican el coste de todo el
  repositorio, no solo de un PR.

## Alternativas consideradas

### Opción 1: como hoy

- **Pros:** ninguna regresión de ramas llega a main; un solo sitio donde se
  aplican todos los mínimos.
- **Contras:** cada PR paga ~700 s locales / ~1000 s en CI por una señal que
  cambia poco; el tope de 40 minutos queda cerca con la suite `wordpress`.

### Opción 2: el PR conserva PCOV y la mutación; Xdebug corre en main y a diario

- **Pros:** quita el paso más caro de cada PR; el mínimo de ramas sigue
  aplicándose en main y en una ejecución programada; no baja ningún umbral.
- **Contras:** una regresión de ramas puede mezclarse y se descubre después;
  main puede quedarse roja; la puerta de ramas de `src/Build` y `src/Manifest`
  deja de bloquear el PR.

### Opción 3: Xdebug en el PR con la suite reducida o un tope de tiempo

- **Pros:** conserva algo de señal antes de mezclar.
- **Contras:** una suite reducida no cubre todas las ramas y el resultado no
  decide lo mismo que hoy; un tope que se cumple «matando» la ejecución puede
  dar un informe parcial que parezca válido.

### Opción 4: sustituir Xdebug por TurboCov

- Descartada con las medidas del issue #52: no da ramas con salidas ni caminos,
  y el driver oficial no los expone a php-code-coverage.

## Decisión

Se propone la **opción 2**:

- El job `verify` del PR conserva las suites con PCOV, la puerta de líneas y
  métodos (global y el 100 % de `src/Build`, `src/Manifest` y `src/Cli`), los
  mutantes con nombre e Infection.
- La ejecución con Xdebug y `--path-coverage`, la puerta de ramas al 95 %, los
  caminos informativos y el 100 % de ramas de `src/Build` y `src/Manifest` se
  ejecutan en `main` tras mezclar y en una ejecución programada (y a mano
  cuando se investigue una caída), no en cada PR.
- Nada más cambia: ni los umbrales, ni los mutantes, ni la suite `wordpress`,
  que sigue corriendo en cada PR con su cobertura de líneas.

## Consecuencias

### Positivas

- Cada PR ahorra del orden de 11–17 minutos de CI, más la parte de wp-env.
- Se mantienen todas las garantías aprobadas, en otro sitio.
- El modo Xdebug de wp-env deja de necesitarse en cada PR.

### Negativas

- Una regresión de ramas puede entrar en main y descubrirse en el siguiente
  push o en la ejecución programada.
- Hay dos sitios donde se aplican mínimos de cobertura, y hay que saber cuál
  aplica a cada PR.
- El 100 % de ramas de `src/Build` y `src/Manifest` deja de bloquear antes de
  mezclar.

### Neutras

- PCOV sigue siendo el driver de líneas y métodos; TurboCov no entra.
- El tope de 40 minutos del job `verify` puede bajar cuando se mida el nuevo
  tiempo.
