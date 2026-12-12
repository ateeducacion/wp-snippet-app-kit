# Dependencias de desarrollo

El kit no tiene dependencias de ejecución (R-2.2.1). Cada paquete de
desarrollo tiene aquí su motivo: por qué lo que ya hay no basta (R-2.2.2).
`tests/Infra/ComposerPolicyTest.php` falla si falta una entrada o sobra una.

| Paquete | Por qué lo existente no basta |
|---|---|
| `phpunit/phpunit` | Ejecuta las suites y escribe el informe `.cov` que lee la puerta de cobertura. La 12 es la última que funciona con PHP 8.3, el mínimo del kit (ADR-0006). |
| `phpunit/phpcov` | La suite `wordpress` corre dentro de wp-env y escribe su propio informe `.cov`. PHPUnit no une informes de varios procesos, y `phpcov merge` sí, siempre que sean de la misma versión de php-code-coverage (R-13.1.3). La 11.0.4 es la que pide PHPUnit 12 y PHP 8.3; la 12 ya exige PHP 8.4 y PHPUnit 13. |
| `phpstan/phpstan` | `php -l` solo mira la sintaxis. PHPStan al nivel `max` comprueba los tipos de `src/`, `scripts/` y `tests/` (R-2.6.2). |
| `wp-coding-standards/wpcs` | El estilo de los aplicativos es WPCS 3 (R-2.6.1). Trae PHP_CodeSniffer. |
| `phpcompatibility/phpcompatibility-wp` | Es la regla de compatibilidad que usan los aplicativos y que propone el preset (R-9.1). Con la 9.3.5 sus reglas acaban en PHP 7.4; las de PHP 8 llegan con la 10, todavía en alfa (pregunta abierta 16). En el kit, el suelo de 8.3 lo garantiza la matriz (R-2.1.2). |
| `phpmd/phpmd` | Mide el tamaño y la complejidad y encuentra código sin usar, que ni PHPCS ni PHPStan miran. Los aplicativos también lo pasan. |
| `infection/infection` | La cobertura dice qué líneas se ejecutan, no si un test fallaría al cambiarlas (R-13.2.1). Los mutantes con nombre de `scripts/mutation.php` solo cubren los contratos que alguien ha escrito a mano. |
| `nikic/php-parser` | `tests/Support/Closures.php` tiene que saber qué ramas hay dentro de una closure para exigir que ninguna se pierda en la puerta de caminos (R-13.1.2, ADR-0016). Un AST lo dice sin reimplementar la gramática de PHP: `Closure` y `ArrowFunction` son nodos, `NullableType` no es una rama y `?->` no se confunde con un ternario. Ya venía como dependencia transitiva de Infection y php-code-coverage; declararlo evita depender de eso. |
| `justinrainbow/json-schema` | El validador del manifiesto es propio porque los aplicativos no tienen Composer en producción y el kit no tiene dependencias de ejecución (R-2.2.1). Un segundo validador independiente da el veredicto con el que se compara el propio sobre el corpus de manifiestos (R-3.4). La versión 6 no conoce el borrador 2020-12, así que lee el esquema como 2019-09, que para las palabras clave del kit significa lo mismo. |
