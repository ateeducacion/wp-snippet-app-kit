# Dependencias de desarrollo

El kit no tiene dependencias de ejecución (R-2.2.1). Cada paquete de
desarrollo tiene aquí su motivo: por qué lo que ya hay no basta (R-2.2.2).
`tests/Infra/ComposerPolicyTest.php` falla si falta una entrada o sobra una.

| Paquete | Por qué lo existente no basta |
|---|---|
| `phpunit/phpunit` | Ejecuta las suites y escribe el informe `.cov` que lee la puerta de cobertura. La 12 es la última que funciona con PHP 8.3, el mínimo del kit (ADR-0006). |
| `phpstan/phpstan` | `php -l` solo mira la sintaxis. PHPStan al nivel `max` comprueba los tipos de `src/`, `scripts/` y `tests/` (R-2.6.2). |
| `wp-coding-standards/wpcs` | El estilo de los aplicativos es WPCS 3 (R-2.6.1). Trae PHP_CodeSniffer. |
| `phpcompatibility/phpcompatibility-wp` | Es la regla de compatibilidad que usan los aplicativos y que propone el preset (R-9.1). Con la 9.3.5 sus reglas acaban en PHP 7.4; las de PHP 8 llegan con la 10, todavía en alfa (pregunta abierta 16). En el kit, el suelo de 8.3 lo garantiza la matriz (R-2.1.2). |
| `phpmd/phpmd` | Mide el tamaño y la complejidad y encuentra código sin usar, que ni PHPCS ni PHPStan miran. Los aplicativos también lo pasan. |
| `infection/infection` | La cobertura dice qué líneas se ejecutan, no si un test fallaría al cambiarlas (R-13.2.1). Los mutantes con nombre de `scripts/mutation.php` solo cubren los contratos que alguien ha escrito a mano. |
| `justinrainbow/json-schema` | El validador del manifiesto es propio porque los aplicativos no tienen Composer en producción y el kit no tiene dependencias de ejecución (R-2.2.1). Un segundo validador independiente da el veredicto con el que se compara el propio sobre el corpus de manifiestos (R-3.4). La versión 6 no conoce el borrador 2020-12, así que lee el esquema como 2019-09, que para las palabras clave del kit significa lo mismo. |
