# El validador de Code Snippets

Copias literales del validador que Code Snippets pasa al guardar un snippet, para
comprobar que todo bundle lo supera (R-4.4.1,
`tests/Unit/Build/CodeSnippetsValidatorTest.php`). Llevan la extensión `.inc`
para que PHPCS, PHPStan y las políticas del kit no las traten como código
propio.

| Fichero | Origen | Commit | SHA-256 |
|---|---|---|---|
| `validator-3.9.6.inc` | `src/php/class-validator.php` en la etiqueta `v3.9.6` | `44f672a9c08f17b3141d57282c0317566b7df673` | `d9f0f863e0484a18086102ec7839b8b0e007dab8cce6e6eb8789b729480f71d7` |
| `validator-4.2.0.inc` | `src/php/Utils/Validator.php` en la etiqueta `v4.2.0` | `11ee8f39e0354a4cef8aeef816bf0cb85ad66a16` | `9bcd8705e59e98ffbc4db8316195d416d87ffe00a374ae9e3666caaa23b313a9` |
| `license.txt` | `src/license.txt` en la etiqueta `v4.2.0` | `11ee8f39e0354a4cef8aeef816bf0cb85ad66a16` | `2d0dc0263e0cda6ad6a70ce972e3438654ab4bf1c56814e00c55d8d241a2cc87` |

El repositorio es [`codesnippetspro/code-snippets`](https://github.com/codesnippetspro/code-snippets).
Code Snippets se distribuye con la licencia GPL-2.0-or-later (cabecera de
`src/code-snippets.php` en las dos etiquetas), cuyo texto está en
`license.txt`. El kit es GPL-3.0-or-later, y la cláusula «or later» permite
redistribuir estas copias con él.

`i18n.inc` no es de Code Snippets: es la única función de WordPress que llaman
los validadores, `__()`, y devuelve el texto tal cual.

Para actualizar una copia, descárguela de la etiqueta nueva, cambie esta tabla
con su commit y su SHA-256 y añada la versión al test.
