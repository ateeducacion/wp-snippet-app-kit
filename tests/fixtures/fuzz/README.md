# Entradas de fuzz

Cada fichero es una unidad que alguna vez rompió una propiedad de
`CommentStripper` (R-13.3.3), con `<?php ` delante. Cuando la falla
`tests/Property/CommentStripperPropertyTest.php`, la deja aquí con el nombre
`seed-<semilla>-<número>.php`. El PR que la arregla la versiona, y a partir
de ahí `tests/Infra/FuzzFixturesTest.php` la ejecuta en la suite normal.

`g-01.php` y `g-02.php` son los casos G-01 y G-02 del inventario, que los
empaquetadores anteriores al kit rompían.
