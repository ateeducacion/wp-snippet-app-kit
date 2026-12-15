<?php
/**
 * Tests for reading units (R-2.5.3, R-4.1.2, R-4.1.3, R-4.1.4, R-5.8).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\UnitReader;
use SnippetAppKit\Manifest\Diagnostic;

/**
 * One case per construction of R-4.1.3, and what a good unit becomes.
 */
final class UnitReaderTest extends TestCase {

	/**
	 * Reads a unit of the app `Evt`.
	 *
	 * @param string $code Contents of the unit.
	 * @return array{string, list<string>} Its code and its formatted diagnostics.
	 */
	private static function read( string $code ): array {
		[ $body, $diagnostics ] = UnitReader::read( 'src/Evt/Unit.php', $code, 'Evt' );
		return array( $body, array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics ) );
	}

	/**
	 * Units that R-4.1.3 rejects, and the diagnostic each gives.
	 *
	 * @return array<string, array{string, string}> Row => unit and diagnostic.
	 */
	public static function rejected(): array {
		$p = 'src/Evt/Unit.php:';
		return array(
			'BOM (G-04)'                             => array( "\u{FEFF}<?php\nnamespace Evt;\n", $p . '1: empieza por una marca de orden de bytes (BOM), que dejaría un `<?php` en medio del bundle' ),
			'something before <?php'                 => array( "\n<?php\nnamespace Evt;\n", $p . '1: no empieza por `<?php`: lo que vaya delante, también `<?=`, saldría como HTML al cargar el snippet' ),
			'<?= at the start'                       => array( "<?= 1 ?>\n<?php\nnamespace Evt;\n", $p . '1: no empieza por `<?php`: lo que vaya delante, también `<?=`, saldría como HTML al cargar el snippet' ),
			'?> and HTML at the end (G-03)'          => array( "<?php\nnamespace Evt;\n\$a = 1;\n?>\n<p>x</p>\n", $p . '4: acaba en `?>` seguido de HTML, y la unidad siguiente quedaría en modo HTML' ),
			'declare (G-12)'                         => array( "<?php\nnamespace Evt;\ndeclare(ticks=1);\n", $p . '3: usa `declare(...)`, que no puede ir en medio de un fichero concatenado' ),
			'__halt_compiler (G-12)'                 => array( "<?php\nnamespace Evt;\n__halt_compiler();\ndata", $p . '3: usa `__halt_compiler()`, que no puede ir en medio de un fichero concatenado' ),
			'no namespace (G-11)'                    => array( "<?php\n// Comment.\n\$a\n\t= 1;\n", $p . '3: no declara `namespace` y heredaría el de la unidad anterior' ),
			'namespace with braces (G-11)'           => array( "<?php\nnamespace Evt {\n}\n", $p . '2: declara el `namespace` con llaves; el bundle solo admite `namespace X;`, porque su pie tiene que quedar dentro del último' ),
			'global namespace with braces'           => array( "<?php\nnamespace {\n}\n", $p . '2: declara el `namespace` con llaves; el bundle solo admite `namespace X;`, porque su pie tiene que quedar dentro del último' ),
			'{$x} (D-02)'                            => array( "<?php\nnamespace Evt;\n\$a = \"x{\$b}\";\n", $p . '3: interpolación con llaves («{$…}» o «${…}»): Code Snippets cuenta mal las llaves y no dejaría guardar el bundle; escríbala sin llaves o concatenando' ),
			'${x} in a heredoc (D-02)'               => array( "<?php\nnamespace Evt;\n\$a = <<<EOT\n\${b}\nEOT;\n", $p . '4: interpolación con llaves («{$…}» o «${…}»): Code Snippets cuenta mal las llaves y no dejaría guardar el bundle; escríbala sin llaves o concatenando' ),
			'interface with methods (G-08)'          => array( "<?php\nnamespace Evt;\ninterface Shape {\n\tconst A = 1;\n\tpublic function area(): int;\n}\n", $p . '3: la interfaz `Shape` declara métodos, y el validador de Code Snippets los vería como funciones sueltas' ),
			'trait with methods (G-08)'              => array( "<?php\nnamespace Evt;\ntrait Named {\n\tpublic function &name(): string {}\n}\n", $p . '3: el trait `Named` declara métodos, y el validador de Code Snippets los vería como funciones sueltas' ),
			'enum with methods (G-08)'               => array( "<?php\nnamespace Evt;\nenum Suit: string {\n\tcase A = 'a';\n\tpublic function label(): string { return 'x'; }\n}\n", $p . '3: el enum `Suit` declara métodos, y el validador de Code Snippets los vería como funciones sueltas' ),
			'exists() without a quoted name'         => array( "<?php\nnamespace Evt;\nif ( class_exists( A::class ) ) {}\n", $p . '3: llama a `class_exists` sin un nombre entre comillas, y Code Snippets tomaría por nombre la siguiente cadena del bundle, que puede ser la guarda de otra declaración, y no dejaría guardarlo; escriba `\\class_exists`, que no interpreta' ),
			'exists() at the end'                    => array( "<?php\nnamespace Evt;\nfunction_exists;\n", $p . '3: llama a `function_exists` sin un nombre entre comillas, y Code Snippets tomaría por nombre la siguiente cadena del bundle, que puede ser la guarda de otra declaración, y no dejaría guardarlo; escriba `\\function_exists`, que no interpreta' ),
			'the kit, twice on one line'             => array( "<?php\nnamespace Evt;\nuse SnippetAppKit\\Build\\Packer;\n", $p . '3: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción' ),
			'a return outside a function'            => array( "<?php\nnamespace Evt;\nif ( ! class_exists( 'W' ) ) {\n\treturn;\n}\n", $p . '4: tiene un `return` fuera de una función: sola, la unidad acaba ahí, pero en el bundle acabaría el snippet entero y lo que va detrás no cargaría; meta lo que sigue en un `if`' ),
			'HTML between ?> and <?php'              => array( "<?php\nnamespace Evt;\n?>\nHELLO\n<?php\n\$a = 1;\n", $p . '4: tiene HTML entre `?>` y `<?php` fuera de una función, que saldría en cada petición al cargar el snippet' ),
			'R-5.8 the kit\'s own namespace'         => array( "<?php\nnamespace SnippetAppKit;\nclass Build {\n\tpublic function cli() {}\n}\n", $p . '2: declara `SnippetAppKit`, que en el bundle es `Evt\\Kit`, y `Evt\\Kit` y lo que cuelga de él están reservados para el kit' ),
			'R-5.8 below the kit, any case'          => array( "<?php\nnamespace snippetappkit\\Util;\nfunction dev() {}\n", $p . '2: declara `snippetappkit\\Util`, que en el bundle es `Evt\\Kit\\Util`, y `Evt\\Kit` y lo que cuelga de él están reservados para el kit' ),
			'a closure in anonymous class arguments' => array( "<?php\nnamespace Evt;\n\$a = new class( function () {} ) {\n\tpublic function run() {}\n};\n", $p . '3: la clase anónima lleva una llave entre `class` y su cuerpo, y el validador de Code Snippets tomaría ese cuerpo por código suelto y sus métodos por funciones; pase los argumentos en variables' ),
			'use function (G-09)'                    => array( "<?php\nnamespace Evt;\nuse function strlen;\n", $p . '3: usa `use function`, también dentro de un `use` agrupado, que el validador de Code Snippets toma por una declaración; llame a la función por su nombre completo' ),
			'anonymous class arguments'              => array( "<?php\nnamespace Evt;\n\$a = new class( LIMIT ) {};\n", $p . '3: la clase anónima lleva `LIMIT` sin cualificar entre `class` y `{`, y el validador de Code Snippets lo tomaría por una clase nueva; escriba el nombre completo o pase los argumentos en variables' ),
			'anonymous class extends (G-09)'         => array( "<?php\nnamespace Evt;\n\$a = new class( \\foo() ) extends Base {};\n", $p . '3: la clase anónima lleva `Base` sin cualificar entre `class` y `{`, y el validador de Code Snippets lo tomaría por una clase nueva; escriba el nombre completo o pase los argumentos en variables' ),
			'anonymous class implements'             => array( "<?php\nnamespace Evt;\n\$a = new class implements \\Countable, Shape {\n\tpublic function count(): int { return 0; }\n};\n", $p . '3: la clase anónima lleva `Shape` sin cualificar entre `class` y `{`, y el validador de Code Snippets lo tomaría por una clase nueva; escriba el nombre completo o pase los argumentos en variables' ),
			'R-5.8 the kit namespace'                => array( "<?php\nnamespace Evt\\Kit;\n", $p . '2: declara `Evt\\Kit`, y `Evt\\Kit` y lo que cuelga de él están reservados para el kit' ),
			'use of the kit without as'              => array( "<?php\nnamespace Evt;\nuse Other\\A, \\SnippetAppKit;\n", $p . '3: importa `SnippetAppKit` sin `as`, y en el bundle importaría `Kit` en su lugar; póngale un alias o importe el namespace que use' ),
			'use const of the kit without as'        => array( "<?php\nnamespace Evt;\nuse const snippetappkit;\n", $p . '3: importa `snippetappkit` sin `as`, y en el bundle importaría `Kit` en su lugar; póngale un alias o importe el namespace que use' ),
			'a qualified name of the kit'            => array( "<?php\nnamespace Evt;\nSnippetAppKit\\Runtime\\Clock::now();\n", $p . '3: escribe `SnippetAppKit\\Runtime\\Clock` sin `\\` delante, y PHP lo resuelve contra el namespace de la unidad, así que en el bundle apuntaría a otro nombre; escriba `\\SnippetAppKit\\Runtime\\Clock`' ),
			'a trait of the kit without \\'          => array( "<?php\nnamespace Evt;\nfinal class A {\n\tuse SnippetAppKit\\Clock;\n}\n", $p . '4: escribe `SnippetAppKit\\Clock` sin `\\` delante, y PHP lo resuelve contra el namespace de la unidad, así que en el bundle apuntaría a otro nombre; escriba `\\SnippetAppKit\\Clock`' ),
			'R-5.8 a development namespace'          => array( "<?php\nnamespace Evt\\Kit\\Build;\n", $p . '2: declara `Evt\\Kit\\Build`, y `Evt\\Kit` y lo que cuelga de él están reservados para el kit' ),
			'a relative name of development code'    => array( "<?php\nnamespace Evt;\n\$x = new namespace\\Kit\\Build\\Packer();\n", $p . '3: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción' ),
			'the kit aliased as itself'              => array( "<?php\nnamespace Evt;\nuse SnippetAppKit as SnippetAppKit;\n\$x = new SnippetAppKit\\Runtime\\Foo();\n", $p . '4: escribe `SnippetAppKit\\Runtime\\Foo` sin `\\` delante, y PHP lo resuelve contra el namespace de la unidad, así que en el bundle apuntaría a otro nombre; escriba `\\SnippetAppKit\\Runtime\\Foo`' ),
			'a qualified name of development code'   => array( "<?php\nnamespace Evt;\nSnippetAppKit\\Build\\Packer::pack();\n", $p . '3: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción' ),
			'R-5.8 below it, any case'               => array( "<?php\nnamespace evt\\KIT\\Util;\n", $p . '2: declara `evt\\KIT\\Util`, y `Evt\\Kit` y lo que cuelga de él están reservados para el kit' ),
			'group use function (G-09)'              => array( "<?php\nnamespace Evt;\nuse Evt\\Helpers\\{Shape, function bold};\n", $p . '3: usa `use function`, también dentro de un `use` agrupado, que el validador de Code Snippets toma por una declaración; llame a la función por su nombre completo' ),
			'R-2.4.3 CRLF'                           => array( "<?php\nnamespace Evt;\r\n\$a = 1;\r\n", $p . '2: tiene finales de línea CRLF o CR, y el bundle solo lleva LF; guárdelo con LF' ),
			'R-2.4.3 CRLF from the start'            => array( "<?php\r\nnamespace Evt;\r\n", $p . '1: tiene finales de línea CRLF o CR, y el bundle solo lleva LF; guárdelo con LF' ),
			'code before namespace'                  => array( "<?php\n\$a = 1;\nnamespace Evt;\n", $p . '2: tiene código antes de su `namespace`, y PHP solo lo acepta como primera sentencia' ),
			'namespace ended by ?>'                  => array( "<?php\nnamespace Evt ?>\n<?php\n\$a = 1;\n", $p . '2: cierra el `namespace` con `?>` en lugar de `;`, y el bundle no sabría dónde poner su guarda' ),
		);
	}

	/**
	 * R-4.1.3, R-5.8: each construction is one diagnostic, with its line.
	 *
	 * @param string $code       Unit.
	 * @param string $diagnostic Expected diagnostic.
	 */
	#[DataProvider( 'rejected' )]
	public function test_rejected( string $code, string $diagnostic ): void {
		$this->assertSame( array( $diagnostic ), self::read( $code )[1] );
	}

	/**
	 * Units that PHP does not parse, and the line of the parser's error.
	 *
	 * @return array<string, array{string, int}> Row => unit and line.
	 */
	public static function rejected_by_php(): array {
		return array(
			'R-4.1.2 not PHP'         => array( "<?php\nnamespace Evt;\n\$a = ;\n", 3 ),
			'R-4.1.2 a compile error' => array( "<?php\nnamespace Evt;\nfinal final class A {}\n", 3 ),
		);
	}

	/**
	 * R-2.5.1, R-4.1.2: the kit gives the path and the parser's line, and the
	 * text after the prefix is PHP's, which another version may word
	 * differently.
	 *
	 * @param string $code Unit.
	 * @param int    $line Expected line.
	 */
	#[DataProvider( 'rejected_by_php' )]
	public function test_rejected_by_php( string $code, int $line ): void {
		$diagnostics = UnitReader::read( 'src/Evt/Unit.php', $code, 'Evt' )[1];
		$this->assertCount( 1, $diagnostics );
		$this->assertSame( 'src/Evt/Unit.php', $diagnostics[0]->path );
		$this->assertSame( $line, $diagnostics[0]->location );
		$this->assertStringStartsWith( 'no es PHP válido: ', $diagnostics[0]->message );
		$this->assertNotSame( 'no es PHP válido: ', $diagnostics[0]->message, 'lleva el texto del analizador' );
	}

	/**
	 * Units that R-4.1.3 accepts, and the code each gives.
	 *
	 * @return array<string, array{string, string}> Name => unit and code.
	 */
	public static function accepted(): array {
		return array(
			'exists() with a quoted name, or qualified' => array( "<?php\nnamespace Evt;\nclass_exists( /* A */ 'A' );\n\\function_exists( \$f );\n", "namespace Evt;\nclass_exists( /* A */ 'A' );\n\\function_exists( \$f );" ),
			'the kit with an alias or a leading \\'     => array( "<?php\nnamespace Evt;\nuse SnippetAppKit as K, \\SnippetAppKit\\Runtime\\B;\nuse SnippetAppKit\\{Runtime\\A};\nuse Vendor\\{SnippetAppKit\\C};\nuse Vendor\\Lib as SnippetAppKit;\nSnippetAppKit::run( K\\D::class, \\SnippetAppKit\\E::class, 'SnippetAppKit\\F' );\n", "namespace Evt;\nuse SnippetAppKit as K, \\SnippetAppKit\\Runtime\\B;\nuse SnippetAppKit\\{Runtime\\A};\nuse Vendor\\{SnippetAppKit\\C};\nuse Vendor\\Lib as SnippetAppKit;\nSnippetAppKit::run( K\\D::class, \\SnippetAppKit\\E::class, 'SnippetAppKit\\F' );" ),
			'a name that ends in SnippetAppKit'         => array( "<?php\nnamespace Evt;\n\\MySnippetAppKit\\Dev\\x();\n", "namespace Evt;\n\\MySnippetAppKit\\Dev\\x();" ),
			'return and HTML inside a function'         => array( "<?php\nnamespace Evt;\nfunction f() { return 1; }\nfunction g() { ?>\n<p>x</p>\n<?php }\n\$c = function () { return 2; };\n", "namespace Evt;\nfunction f() { return 1; }\nfunction g() { ?>\n<p>x</p>\n<?php }\n\$c = function () { return 2; };" ),
			'a use closed with ?>'                      => array( "<?php\nnamespace Evt;\nuse Foo\\Bar ?>\n<?php\nfunction helper() { return 1; }\n", "namespace Evt;\nuse Foo\\Bar ?>\n<?php\nfunction helper() { return 1; }" ),
			'exists without a name, in methods'         => array( "<?php\nnamespace Evt;\nclass A {\n\tpublic function has( \$c ) {\n\t\treturn class_exists( \$c ) || function_exists( \$c );\n\t}\n}\n\$o = new class {\n\tpublic function has( \$c ) {\n\t\treturn class_exists( \$c );\n\t}\n};\n", "namespace Evt;\nclass A {\n\tpublic function has( \$c ) {\n\t\treturn class_exists( \$c ) || function_exists( \$c );\n\t}\n}\n\$o = new class {\n\tpublic function has( \$c ) {\n\t\treturn class_exists( \$c );\n\t}\n};" ),
			'anonymous class arguments without braces'  => array( "<?php\nnamespace Evt;\n\$a = new class( fn () => 1, array( 1 ) ) {};\n\$b = new class {};\n", "namespace Evt;\n\$a = new class( fn () => 1, array( 1 ) ) {};\n\$b = new class {};" ),
			'plain unit'                                => array( "<?php\n\nnamespace Evt;\n\nfinal class A {}\n\n", "namespace Evt;\n\nfinal class A {}" ),
			'R-4.1.4 final ?> and whitespace'           => array( "<?php\nnamespace Evt;\n\$a = 1;\n?>\n\n", "namespace Evt;\n\$a = 1;" ),
			'R-4.1.4 final ?> alone'                    => array( "<?php\nnamespace Evt;\n\$a = 1; ?>", "namespace Evt;\n\$a = 1;" ),
			'empty unit'                                => array( "<?php\n// Nothing yet.\n", '// Nothing yet.' ),
			'empty file'                                => array( '', '' ),
			'interpolation without braces'              => array( "<?php\nnamespace Evt;\n\$a = \"x \$b \$c->d\";\n", "namespace Evt;\n\$a = \"x \$b \$c->d\";" ),
			'interface without methods'                 => array( "<?php\nnamespace Evt;\ninterface Marker {\n\tconst A = 1;\n}\n", "namespace Evt;\ninterface Marker {\n\tconst A = 1;\n}" ),
			'enum without methods, closure'             => array( "<?php\nnamespace Evt;\nenum Flag {\n\tcase On;\n}\n\$f = function () {};\n", "namespace Evt;\nenum Flag {\n\tcase On;\n}\n\$f = function () {};" ),
			'use for classes and closures'              => array( "<?php\nnamespace Evt;\nuse Evt\\B;\n\$f = function () use ( \$a ) {\n\treturn function () {};\n};\n", "namespace Evt;\nuse Evt\\B;\n\$f = function () use ( \$a ) {\n\treturn function () {};\n};" ),
			'qualified anonymous class'                 => array( "<?php\nnamespace Evt;\n\$a = new class extends \\Evt\\Base implements Sub\\Shape {};\n", "namespace Evt;\n\$a = new class extends \\Evt\\Base implements Sub\\Shape {};" ),
			'anonymous class without parents'           => array( "<?php\nnamespace Evt;\n\$a = new class( \$b, \\Evt\\Foo::CLASS ) {};\n", "namespace Evt;\n\$a = new class( \$b, \\Evt\\Foo::CLASS ) {};" ),
			'::class is not a class'                    => array( "<?php\nnamespace Evt;\n\$a = Foo::class;\n", "namespace Evt;\n\$a = Foo::class;" ),
			'G-10 a constant named NAMESPACE'           => array( "<?php\nnamespace Evt;\nfinal class A {\n\tconst NAMESPACE = 'x';\n}\n\$b = A::NAMESPACE;\n", "namespace Evt;\nfinal class A {\n\tconst NAMESPACE = 'x';\n}\n\$b = A::NAMESPACE;" ),
			'a namespace like the kit one'              => array( "<?php\nnamespace Evt\\Kitchen;\n", 'namespace Evt\\Kitchen;' ),
			'a trait used with an empty block'          => array( "<?php\nnamespace Evt;\nfinal class A {\n\tuse Named {}\n\tpublic function f() {}\n}\n", "namespace Evt;\nfinal class A {\n\tuse Named {}\n\tpublic function f() {}\n}" ),
			'a trait used in a class'                   => array( "<?php\nnamespace Evt;\nfinal class A {\n\tuse Named;\n\tpublic function f() {}\n}\n", "namespace Evt;\nfinal class A {\n\tuse Named;\n\tpublic function f() {}\n}" ),
		);
	}

	/**
	 * R-4.1.4: a good unit loses its `<?php`, a final `?>` and the space around them.
	 *
	 * @param string $code Unit.
	 * @param string $body Expected code.
	 */
	#[DataProvider( 'accepted' )]
	public function test_accepted( string $code, string $body ): void {
		$this->assertSame( array( $body, array() ), self::read( $code ) );
	}

	/**
	 * Rejected units whose code still goes into the bundle, and units that lose it.
	 *
	 * @return array<string, array{string, string}> Name => unit and code.
	 */
	public static function kept(): array {
		return array(
			'after a BOM'               => array( "\u{FEFF}<?php\nnamespace Evt;\n", 'namespace Evt;' ),
			'after <?='                 => array( "<?= 1 ?>\n<?php\nnamespace Evt;\n", 'namespace Evt;' ),
			'before ?> and HTML'        => array( "<?php\nnamespace Evt;\n\$a = 1;\n?>\n<p>x</p>\n", "namespace Evt;\n\$a = 1;" ),
			'with {$x}'                 => array( "<?php\nnamespace Evt;\n\$a = \"{\$b}\";\n", "namespace Evt;\n\$a = \"{\$b}\";" ),
			'only HTML'                 => array( 'hola', '' ),
			'not PHP'                   => array( "<?php\nnamespace Evt;\n\$a = ;\n", '' ),
			'?> that was the semicolon' => array( "<?php\nnamespace Evt;\n\$a = 1 ?>\n", '' ),
		);
	}

	/**
	 * R-4.5.3: a rejected unit keeps its code when it is still PHP, so the
	 * golden tests can compare the bundle and the diagnostics together.
	 *
	 * @param string $code Unit.
	 * @param string $body Expected code.
	 */
	#[DataProvider( 'kept' )]
	public function test_code_of_rejected_units( string $code, string $body ): void {
		[ $read, $diagnostics ] = self::read( $code );
		$this->assertSame( $body, $read );
		$this->assertNotSame( array(), $diagnostics );
	}

	/**
	 * Removing a final `?>` that ended a statement is a diagnostic on its line.
	 */
	public function test_final_close_tag_without_semicolon(): void {
		$this->assertSame(
			array( 'src/Evt/Unit.php:3: el `?>` final cierra una sentencia sin `;`, y sin él la unidad deja de ser PHP válido; escriba el `;`' ),
			self::read( "<?php\nnamespace Evt;\n\$a = 1 ?>\n" )[1]
		);
	}

	/**
	 * A `namespace` that only its final `?>` ends is two problems, not a crash.
	 */
	public function test_namespace_closed_at_the_end(): void {
		$this->assertSame(
			array(
				'src/Evt/Unit.php:2: el `?>` final cierra una sentencia sin `;`, y sin él la unidad deja de ser PHP válido; escriba el `;`',
				'src/Evt/Unit.php:2: cierra el `namespace` con `?>` en lugar de `;`, y el bundle no sabría dónde poner su guarda',
			),
			self::read( "<?php\nnamespace Evt ?>\n" )[1]
		);
	}

	/**
	 * Code before `<?php` whose body does not parse alone is opening()'s
	 * problem, and the unit gives no code.
	 */
	public function test_code_before_open_tag_that_does_not_parse_alone(): void {
		$this->assertSame(
			array(
				array(
					'src/Evt/Unit.php:1: no empieza por `<?php`: lo que vaya delante, también `<?=`, saldría como HTML al cargar el snippet',
					'src/Evt/Unit.php:1: tiene HTML entre `?>` y `<?php` fuera de una función, que saldría en cada petición al cargar el snippet',
					'src/Evt/Unit.php:1: no declara `namespace` y heredaría el de la unidad anterior',
				),
				'',
			),
			array( self::read( '<?= 1; if (true) { ?>x<?php }' )[1], UnitReader::read( 'src/Evt/Unit.php', '<?= 1; if (true) { ?>x<?php }', 'Evt' )[0] )
		);
	}

	/**
	 * A braced declaration of the kit's namespace breaks both rules.
	 */
	public function test_braced_kit_namespace(): void {
		$this->assertSame(
			array(
				'src/Evt/Unit.php:2: declara el `namespace` con llaves; el bundle solo admite `namespace X;`, porque su pie tiene que quedar dentro del último',
				'src/Evt/Unit.php:2: declara `Evt\\Kit`, y `Evt\\Kit` y lo que cuelga de él están reservados para el kit',
			),
			self::read( "<?php\nnamespace Evt\\Kit {\n}\n" )[1]
		);
	}

	/**
	 * R-2.3.2, R-4.1.3: a name that reads as the kit's development code is a
	 * problem even when an alias makes it point elsewhere, and the only one of
	 * its line; any other name through an alias called like the kit is one
	 * too, as a leading `\` would point at the kit.
	 */
	public function test_kit_through_another_alias(): void {
		$this->assertSame(
			array(
				'src/Evt/Unit.php:4: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'src/Evt/Unit.php:5: escribe `SnippetAppKit\\Util\\Thing` con un alias que se llama como el kit, y en el bundle apuntaría a otro nombre; cambie el alias',
			),
			self::read( "<?php\nnamespace Evt;\nuse Vendor\\Lib as SnippetAppKit;\n\$x = SnippetAppKit\\Build\\Thing::class;\n\$y = SnippetAppKit\\Util\\Thing::class;\n" )[1]
		);
	}

	/**
	 * R-2.5.3: every problem at once, sorted by line.
	 */
	public function test_every_problem_sorted(): void {
		$this->assertSame(
			array(
				'src/Evt/Unit.php:2: usa `declare(...)`, que no puede ir en medio de un fichero concatenado',
				'src/Evt/Unit.php:2: no declara `namespace` y heredaría el de la unidad anterior',
				'src/Evt/Unit.php:3: interpolación con llaves («{$…}» o «${…}»): Code Snippets cuenta mal las llaves y no dejaría guardar el bundle; escríbala sin llaves o concatenando',
			),
			self::read( "<?php\ndeclare(ticks=1);\n\$a = \"{\$b}\";\n" )[1]
		);
	}
}
