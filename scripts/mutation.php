<?php
/**
 * Named-mutant gate (R-13.2.2, R-13.2.3).
 *
 * Infection mutates operators; it does not know which lines carry a contract.
 * Each mutant here breaks one requirement on purpose and names the tests that
 * must catch it. The gate fails if any of them survives.
 *
 * Usage: php scripts/mutation.php [--wordpress]
 *
 * Any other argument is a usage error (exit 2): a mistyped option must not
 * run the default mutants and pass.
 *
 * Without options it runs the mutants against the suites of phpunit.xml.dist.
 * With --wordpress it runs the mutants of the suite `wordpress`, those of the
 * adapter of Code Snippets, with the PHPUnit configuration of that suite,
 * inside wp-env (R-13.2.1). Either way, every module of src/ needs a mutant.
 *
 * Exit codes: 0 every mutant killed, 1 a mutant survived, 2 the gate cannot
 * run (bad definition, a listed test that does not exist, failing suites, a
 * mutant that does not load). A mutant that makes PHPUnit die, or run past
 * TIMEOUT, counts as killed.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Scripts\Mutation;

/**
 * Files of src/ without logic to mutate, with the reason.
 */
const EXEMPT = array(
	'src/Build/InternalFailure.php' => 'Una excepción sin cuerpo: no tiene código que mutar.',
	'src/Dev/Plugin.php'            => 'Una interfaz: no tiene código que mutar.',
	'src/Dev/load.php'              => 'Carga los demás ficheros de src/Dev y devuelve el adaptador; LoadTest comprueba que los declara todos, y la CLI dentro de WordPress, que devuelve Code Snippets.',
);

/**
 * The option of each suite with its own mutants: the suite, and its PHPUnit
 * configuration.
 */
const SUITES = array(
	'--wordpress' => array( 'wordpress', 'phpunit.wordpress.xml.dist' ),
);

/**
 * Seconds a mutant's tests may run; a run that takes longer counts as killed.
 */
const TIMEOUT = 120;

/**
 * The named mutants.
 *
 * Each one is an exact replacement that occurs once in its file, is named
 * after the property it breaks, and lists the tests that must fail.
 */
const MUTANTS = array(
	array(
		'name'   => 'líneas de los diagnósticos ordenadas como texto',
		'breaks' => 'R-2.5.3',
		'file'   => 'src/Manifest/Diagnostic.php',
		'from'   => "sprintf( '%020d', \$location )",
		'to'     => '(string) $location',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\DiagnosticTest::test_sort_by_path_then_line' ),
	),
	array(
		'name'   => 'el manifiesto admite claves que el esquema no declara',
		'breaks' => 'R-3.6',
		'file'   => 'src/Manifest/ManifestValidator.php',
		'from'   => "'additionalProperties' => self::additional( \$node['properties'], \$value, \$pointer ),",
		'to'     => "'additionalProperties' => array(),",
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\ManifestValidatorTest::test_corpus' ),
	),
	array(
		'name'   => 'solo se informa de la primera clave obligatoria que falta',
		'breaks' => 'R-3.3',
		'file'   => 'src/Manifest/ManifestValidator.php',
		'from'   => 'array_keys( $missing )',
		'to'     => 'array_slice( array_keys( $missing ), 0, 1 )',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\ManifestValidatorTest::test_corpus' ),
	),
	array(
		'name'   => 'un patrón del esquema acepta un salto de línea al final',
		'breaks' => 'R-3.5',
		'file'   => 'src/Manifest/ManifestValidator.php',
		'from'   => "'~uD', \$value )",
		'to'     => "'~u', \$value )",
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\ManifestValidatorTest::test_trailing_newline_breaks_a_pattern' ),
	),
	array(
		'name'   => 'un puerto escrito como texto en .wp-env.json pasa por bueno',
		'breaks' => 'R-3.7',
		'file'   => 'src/Manifest/WpEnvCoherence.php',
		'from'   => 'default => false,',
		'to'     => 'default => $value == $expected,',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\WpEnvCoherenceTest::test_differences' ),
	),
	array(
		'name'   => 'se compara la raíz de .wp-env.json aunque env.development o env.tests la sobrescriban',
		'breaks' => 'R-3.7',
		'file'   => 'src/Manifest/WpEnvCoherence.php',
		'from'   => 'null === self::at( $wp_env, $keys ) ? $root : $keys',
		'to'     => '$root',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\WpEnvCoherenceTest::test_differences' ),
	),
	array(
		'name'   => 'guarda de doble evaluación eliminada',
		'breaks' => 'R-4.2.4',
		'file'   => 'src/Build/Assembler.php',
		'from'   => '\\n\\treturn;\\n}',
		'to'     => '\\n}',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\AssemblerTest::test_src_bundle', 'SnippetAppKit\\Tests\\Unit\\Build\\PackerTest::test_example_app' ),
	),
	array(
		'name'   => '`ABSPATH` antes del `namespace`',
		'breaks' => 'R-4.2.4',
		'file'   => 'src/Build/Assembler.php',
		'from'   => 'return Tokens::text( array_slice( $tokens, 1, $end ) ) . sprintf( self::GUARD, $prefix ) . Tokens::text( array_slice( $tokens, $end + 1 ) );',
		'to'     => 'return sprintf( self::GUARD, $prefix ) . Tokens::text( array_slice( $tokens, 1 ) );',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\AssemblerTest::test_src_bundle', 'SnippetAppKit\\Tests\\Unit\\Build\\PackerTest::test_example_app' ),
	),
	array(
		'name'   => 'comentarios no eliminados',
		'breaks' => 'R-4.3.1',
		'file'   => 'src/Build/CommentStripper.php',
		'from'   => '$token->is( self::COMMENTS ) => self::replacement( $tokens, $i, $last ),',
		'to'     => '$token->is( self::COMMENTS ) => $token->text,',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\CommentStripperTest::test_strip' ),
	),
	array(
		'name'   => 'interpolación con llaves aceptada',
		'breaks' => 'R-4.1.3',
		'file'   => 'src/Build/UnitReader.php',
		'from'   => '$tokens[ $i ]->is( array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) =>',
		'to'     => 'false =>',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\UnitReaderTest::test_rejected' ),
	),
	array(
		'name'   => 'código de desarrollo dentro del bundle',
		'breaks' => 'R-2.3.2',
		'file'   => 'src/Build/Postconditions.php',
		'from'   => '\'nombra código de desarrollo del kit (R-2.3.2)\' => 1 === preg_match( self::development( $space ), $bundle ),',
		'to'     => '\'nombra código de desarrollo del kit (R-2.3.2)\' => 2 === preg_match( self::development( $space ), $bundle ),',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\RuntimeSeparationTest::test_rejected', 'SnippetAppKit\\Tests\\Unit\\Build\\RuntimeSeparationTest::test_packer_stops' ),
	),
	array(
		'name'   => 'identificador del kit sin reescribir',
		'breaks' => 'R-5.1',
		'file'   => 'src/Build/NamespaceRewriter.php',
		'from'   => 'return self::KIT === strtolower( $first ) ?',
		'to'     => 'return false ?',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\NamespaceRewriterTest::test_rewritten', 'SnippetAppKit\\Tests\\Unit\\Build\\PackerTest::test_kit_names' ),
	),
	array(
		'name'   => 'la versión del bundle sale de `## [Unreleased]`',
		'breaks' => 'R-4.2.2',
		'file'   => 'src/Build/ChangelogVersion.php',
		'from'   => '\'/^## \\[(\\d+\\.\\d+\\.\\d+)\\]/m\'',
		'to'     => '\'/^## \\[([^\\]]+)\\]/m\'',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\ChangelogVersionTest::test_version', 'SnippetAppKit\\Tests\\Unit\\Build\\ChangelogVersionTest::test_without_version' ),
	),
	array(
		'name'   => 'clase con nombre sin su guarda',
		'breaks' => 'R-4.2.5',
		'file'   => 'src/Build/DeclarationGuard.php',
		'from'   => 'self::is_named_class( $tokens, $keyword ) =>',
		'to'     => 'false =>',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\DeclarationGuardTest::test_guards' ),
	),
	array(
		'name'   => 'un directorio de assets que falta tumba el empaquetador',
		'breaks' => 'R-4.2.6',
		'file'   => 'src/Build/Files.php',
		'from'   => "if ( ! is_dir( \$dir ) ) {\n\t\t\treturn array();\n\t\t}\n\t\t\$names = array_keys(",
		'to'     => '$names = array_keys(',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\PackerTest::test_assets', 'SnippetAppKit\\Tests\\Unit\\Build\\FilesTest::test_names' ),
	),
	array(
		'name'   => 'una llave en la página de ayuda pasa por buena',
		'breaks' => 'R-4.6.2',
		'file'   => 'src/Build/HtmlBundle.php',
		'from'   => 'preg_match_all( \'/[{}]/\', $page,',
		'to'     => 'preg_match_all( \'/[^\\s\\S]/\', $page,',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\HtmlBundleTest::test_problems' ),
	),
	array(
		'name'   => 'una ruta absoluta en load-order.php pasa por relativa',
		'breaks' => 'R-4.1.1',
		'file'   => 'src/Build/LoadOrder.php',
		'from'   => 'str_starts_with( $path, \'/\' ), 1 === preg_match( \'/^[A-Za-z]:/\', $path ) =>',
		'to'     => 'str_starts_with( $path, \'//\' ) =>',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\LoadOrderTest::test_bad_entries' ),
	),
	array(
		'name'   => 'la selección ignora las imágenes protegidas de las demás salidas',
		'breaks' => 'R-4.5.5',
		'file'   => 'src/Build/BundleInputs.php',
		'from'   => "\$dirs[]  = Field::text( \$bundles[ \$i ], 'images' );",
		'to'     => '// Do not protect the images.',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_images_protect_their_directory' ),
	),
	array(
		'name'   => 'la CLI descarta la selección de salidas',
		'breaks' => 'R-4.5.5',
		'file'   => 'src/Cli/BundleOptions.php',
		'from'   => 'return array( $check, $only );',
		'to'     => 'return array( $check, array() );',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_only' ),
	),
	array(
		'name'   => 'los assets salen en el orden de assets.dirs y no por bytes',
		'breaks' => 'R-4.2.6',
		'file'   => 'src/Build/Packer.php',
		'from'   => 'ksort( $assets, SORT_STRING );',
		'to'     => '// No sort.',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\PackerTest::test_assets' ),
	),
	array(
		'name'   => 'HTML en línea que dice `;` pasa por el `;` del código',
		'breaks' => 'R-4.2.4',
		'file'   => 'src/Build/Tokens.php',
		'from'   => '$ids = array_map( static fn ( string|int $kind ): int => self::id( $kind ), (array) $text );',
		'to'     => '$ids = (array) $text;',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\TokensTest::test_find_skips_html' ),
	),
	array(
		'name'   => 'dos clases con el mismo nombre corto pasan por buenas',
		'breaks' => 'R-4.4.1',
		'file'   => 'src/Build/ShortNames.php',
		'from'   => 'if ( $short_firsts[ $declaration[1] ] !== $i ) {',
		'to'     => 'if ( false ) {',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\ShortNamesTest::test_repeated', 'SnippetAppKit\\Tests\\Unit\\Build\\PackerTest::test_repeated_names_and_outputs' ),
	),
	array(
		'name'   => 'una clase antes que su padre pasa por buena',
		'breaks' => 'R-4.2.5',
		'file'   => 'src/Build/ClassOrder.php',
		'from'   => '( $firsts[ $declared[1][0] ] ?? $i ) > $i',
		'to'     => 'false',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\ClassOrderTest::test_late', 'SnippetAppKit\\Tests\\Unit\\Build\\PackerTest::test_repeated_names_and_outputs' ),
	),
	array(
		'name'   => 'el `function` de un `use` pasa por una declaración',
		'breaks' => 'R-4.2.5',
		'file'   => 'src/Build/Scopes.php',
		'from'   => "! \$tokens[ Tokens::next( \$tokens, \$i ) ]->is( '(' )",
		'to'     => 'false',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Build\\DeclarationGuardTest::test_guards', 'SnippetAppKit\\Tests\\Unit\\Build\\UnitReaderTest::test_rejected' ),
	),
	array(
		'name'   => 'bundle golden alterado',
		'breaks' => 'R-4.7.1',
		'file'   => 'tests/fixtures/consumers/psicologia-educativa/snippets/pse-psicologia-app.bundle.php',
		'from'   => ' * Priority: 15',
		'to'     => ' * Priority: 16',
		'tests'  => array( 'SnippetAppKit\\Tests\\Golden\\ConsumerBundleTest::test_bundle' ),
	),
	array(
		'name'   => 'un objeto del manifiesto pasa por lista',
		'breaks' => 'R-3.2',
		'file'   => 'src/Manifest/Field.php',
		'from'   => '! is_array( $value ), ! array_is_list( $value ) => false,',
		'to'     => '! is_array( $value ) => false,',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\FieldTest::test_wrong_type' ),
	),
	array(
		'name'   => 'la comparación de contenido siempre dice cambiado',
		'breaks' => 'R-6.4',
		'file'   => 'src/Dev/Sync.php',
		'from'   => '$same = hash_equals( self::fingerprint( $current ), self::fingerprint( $fields ) );',
		'to'     => '$same = false;',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Dev\\SyncDecisionTest::test_table' ),
	),
	array(
		'name'   => 'un `Scope:` vacío no vuelve a `global`',
		'breaks' => 'R-6.2',
		'file'   => 'src/Dev/SnippetHeader.php',
		'from'   => "'scope'    => '' === \$scope ? 'global' : \$scope,",
		'to'     => "'scope'    => \$scope,",
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Dev\\SnippetHeaderTest::test_defaults', 'SnippetAppKit\\Tests\\Unit\\Dev\\ManagedStateTest::test_as_wp_eventos' ),
	),
	array(
		'name'   => 'las etiquetas llegan a la huella sin ordenar',
		'breaks' => 'R-6.3',
		'file'   => 'src/Dev/ManagedState.php',
		'from'   => 'sort( $tags, SORT_STRING );',
		'to'     => '$tags = array_values( $tags );',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Dev\\ManagedStateTest::test_as_wp_eventos', 'SnippetAppKit\\Tests\\Unit\\Dev\\ManagedStateTest::test_tags' ),
	),
	array(
		'name'   => 'un snippet que se queda sin activar no cuenta como error',
		'breaks' => 'R-6.8',
		'file'   => 'src/Dev/Report.php',
		'from'   => "return ! isset( self::ACTIONS[ \$result['status'] ] ) || ! \$result['active'];",
		'to'     => "return ! isset( self::ACTIONS[ \$result['status'] ] );",
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Dev\\ReportTest::test_lines' ),
	),
	array(
		'name'   => 'la segunda pasada busca los snippets con el prefijo en minúsculas',
		'breaks' => 'R-6.9',
		'file'   => 'src/Dev/Check.php',
		'from'   => '$plugin->verdicts( strtoupper( $prefix ) )',
		'to'     => '$plugin->verdicts( $prefix )',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Dev\\CheckTest::test_failures' ),
	),
	array(
		'name'   => 'un manifiesto inválido no detiene bundle',
		'breaks' => 'R-3.2',
		'file'   => 'src/Cli/Application.php',
		'from'   => "return array() === \$problems ? self::packed( \$root, \$pack( \$root, \$manifest, \$only ), \$check ) : self::outcome( \$problems, '' );",
		'to'     => 'return self::packed( $root, $pack( $root, $manifest, $only ), $check );',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_manifest_first' ),
	),
	array(
		'name'   => 'un bundle que no pasa php -l se escribe igual',
		'breaks' => 'R-4.5.1',
		'file'   => 'src/Cli/Application.php',
		'from'   => 'return array() === $problems ? self::commit( $outputs, $paths, $staged ) : self::discarded( $outputs, $staged, $problems );',
		'to'     => 'return self::commit( $outputs, $paths, $staged );',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_lint' ),
	),
	array(
		'name'   => 'bundle --check escribe los bundles',
		'breaks' => 'R-4.5.2',
		'file'   => 'src/Cli/Application.php',
		'from'   => '$check => self::outcome( self::differences( $root, $bundles ), "Los bundles están al día.\\n" ),',
		'to'     => '$check => self::write( $root, $bundles ),',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_check_option' ),
	),
	array(
		'name'   => 'los ficheros temporales de una escritura fallida se quedan',
		'breaks' => 'R-2.5.4',
		'file'   => 'src/Cli/Application.php',
		'from'   => 'Disk::discard( $staged )',
		'to'     => 'array()',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_unwritable', 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_lint' ),
	),
	array(
		'name'   => 'el error interno sale con 1, como un problema del proyecto',
		'breaks' => 'R-2.5.2',
		'file'   => 'src/Cli/Application.php',
		'from'   => "return array( 3, '', 'snippet-app: error interno del kit: '",
		'to'     => "return array( 1, '', 'snippet-app: error interno del kit: '",
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_internal_error' ),
	),
	array(
		'name'   => 'sync-snippets y check-snippets corren fuera de WordPress',
		'breaks' => 'R-7.4',
		'file'   => 'src/Cli/Application.php',
		'from'   => '=> $wordpress ? self::snippets(',
		'to'     => '=> true ? self::snippets(',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_outside_wordpress' ),
	),
	array(
		'name'   => 'skills:sync escribe las skills que puede aunque falle otra',
		'breaks' => 'R-2.5.4',
		'file'   => 'src/Cli/Skills.php',
		'from'   => 'self::discard( $root, $staged, $fresh, $problems )',
		'to'     => 'array_merge( self::place( $root, $staged, $fresh ), $problems )',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\SkillsTest::test_sync_all_or_nothing', 'SnippetAppKit\\Tests\\Cli\\CliProcessTest::test_skills_sync' ),
	),
	array(
		'name'   => 'skills:sync sigue un enlace al borrar lo que había',
		'breaks' => 'R-11.3',
		'file'   => 'src/Cli/Disk.php',
		'from'   => 'if ( is_dir( $path ) && ! is_link( $path ) ) {',
		'to'     => 'if ( is_dir( $path ) ) {',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\SkillsTest::test_sync' ),
	),
	array(
		'name'   => 'el bloqueo del proyecto no espera',
		'breaks' => 'R-2.5.4',
		'file'   => 'src/Cli/Lock.php',
		'from'   => 'flock( $handle, LOCK_EX )',
		'to'     => 'true',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\LockTest::test_two_commands_do_not_write_at_once' ),
	),
	array(
		'name'   => 'un fichero se pone sobre un directorio',
		'breaks' => 'R-2.5.4',
		'file'   => 'src/Cli/Place.php',
		'from'   => "'dir'  => array( 'dir' ),",
		'to'     => "'dir'  => array( 'file', 'dir' ),",
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\DiskTest::test_a_directory_is_not_replaced_by_a_file' ),
	),
	array(
		'name'   => 'skills:check no compara las dos copias de una skill del aplicativo',
		'breaks' => 'R-11.3',
		'file'   => 'src/Cli/Skills.php',
		'from'   => 'foreach ( array_keys( $own ) as $skill ) {',
		'to'     => 'foreach ( array() as $skill ) {',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\SkillsTest::test_check', 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_skills' ),
	),
	array(
		'name'   => 'init escribe sobre un fichero que ya existe',
		'breaks' => 'R-7.5',
		'file'   => 'src/Cli/Init.php',
		'from'   => 'array_filter( self::FILES, static fn ( string $file ): bool => self::taken( "{$root}/{$file}" ) )',
		'to'     => 'array()',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\InitTest::test_writes_nothing_over' ),
	),
	array(
		'name'   => 'init escribe a través de un enlace roto y luego lo borra',
		'breaks' => 'R-7.5',
		'file'   => 'src/Cli/Init.php',
		'from'   => 'return file_exists( $path ) || is_link( $path );',
		'to'     => 'return file_exists( $path );',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\InitTest::test_writes_nothing_over' ),
	),
	array(
		'name'   => 'init escribe un manifiesto inválido',
		'breaks' => 'R-7.5',
		'file'   => 'src/Cli/Init.php',
		'from'   => '( new ManifestValidator( Files::read( ManifestValidator::SCHEMA ) ) )->validate( self::FILES[0], $texts[0] )',
		'to'     => 'array()',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\InitTest::test_writes_nothing_over', 'SnippetAppKit\\Tests\\Unit\\Cli\\CliTest::test_main' ),
	),
	array(
		'name'   => 'init deja escrito lo que pudo cuando falla otro fichero',
		'breaks' => 'R-2.5.4',
		'file'   => 'src/Cli/Init.php',
		'from'   => 'self::undo( $paths, $written, $problems )',
		'to'     => '$problems',
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\InitTest::test_all_or_nothing' ),
	),
	array(
		'name'   => 'init llama al workflow del kit por una rama y no por la etiqueta de la versión',
		'breaks' => 'R-10.4',
		'file'   => 'src/Cli/Init.php',
		'from'   => "'{{kit_version}}' => 'v' . self::VERSION,",
		'to'     => "'{{kit_version}}' => 'main',",
		'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Cli\\InitTest::test_init', 'SnippetAppKit\\Tests\\Cli\\CliProcessTest::test_init' ),
	),
	array(
		'name'   => 'al actualizar se guarda un snippet nuevo en vez del que hay',
		'breaks' => 'R-6.5',
		'file'   => 'src/Dev/CodeSnippets.php',
		'from'   => ': self::updated( \\Code_Snippets\\get_snippet( $id ), $fields );',
		'to'     => ': self::saved( self::model( $fields ), $fields );',
		'tests'  => array( 'SnippetAppKit\\Tests\\WordPress\\SnippetSyncTest::test_kept_fields', 'SnippetAppKit\\Tests\\WordPress\\SnippetSyncTest::test_states' ),
		'suite'  => 'wordpress',
	),
	array(
		'name'   => 'tras guardar no se relee la fila y se da por activa',
		'breaks' => 'R-6.4',
		'file'   => 'src/Dev/CodeSnippets.php',
		'from'   => 'return self::stored_active( $id );',
		'to'     => 'return true;',
		'tests'  => array( 'SnippetAppKit\\Tests\\WordPress\\SnippetSyncTest::test_states' ),
		'suite'  => 'wordpress',
	),
	array(
		'name'   => 'un snippet con condición se da por inactivo',
		'breaks' => 'R-6.6',
		'file'   => 'src/Dev/CodeSnippets.php',
		'from'   => "return '1' === \$wpdb->get_var( \$wpdb->prepare( 'SELECT active FROM %i WHERE id = %d', \$table, \$id ) );",
		'to'     => 'return false;',
		'tests'  => array( 'SnippetAppKit\\Tests\\WordPress\\SnippetSyncTest::test_a_condition_is_activated' ),
		'suite'  => 'wordpress',
	),
	array(
		'name'   => 'la activación forzada no activa el snippet en la tabla',
		'breaks' => 'R-6.6',
		'file'   => 'src/Dev/CodeSnippets.php',
		'from'   => "array( 'active' => 1 )",
		'to'     => "array( 'active' => 0 )",
		'tests'  => array( 'SnippetAppKit\\Tests\\WordPress\\SnippetSyncTest::test_forced' ),
		'suite'  => 'wordpress',
	),
	array(
		'name'   => 'la primera pasada acepta un shortcode que aún no está registrado',
		'breaks' => 'R-6.9',
		'file'   => 'src/Dev/CodeSnippets.php',
		'from'   => '\\shortcode_exists( $name )',
		'to'     => 'true',
		'tests'  => array( 'SnippetAppKit\\Tests\\WordPress\\CliTest::test_same_request' ),
		'suite'  => 'wordpress',
	),
	array(
		'name'   => 'la segunda pasada no lee el veredicto de Code Snippets',
		'breaks' => 'R-6.9',
		'file'   => 'src/Dev/CodeSnippets.php',
		'from'   => "return empty( \$snippet->code_error ) ? '' :",
		'to'     => "return true ? '' :",
		'tests'  => array( 'SnippetAppKit\\Tests\\WordPress\\SnippetSyncTest::test_check' ),
		'suite'  => 'wordpress',
	),
);

/**
 * The named mutants.
 *
 * @return list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string}> Mutants.
 */
function mutants(): array {
	return MUTANTS;
}

/**
 * Checks the definitions before anything runs.
 *
 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string}> $mutants   Mutants.
 * @param string                                                                                                                 $root      Project root.
 * @param list<string>                                                                                                           $src_files Relative paths of the PHP files of src/.
 * @param array<string, string>                                                                                                  $exempt    Relative path => reason.
 * @return list<string> Problems, empty when the definitions are usable.
 */
function definition_problems( array $mutants, string $root, array $src_files, array $exempt ): array {
	$problems = array();
	$names    = array();
	foreach ( $mutants as $mutant ) {
		$problems                 = array_merge( $problems, mutant_problems( $mutant, $root, isset( $names[ $mutant['name'] ] ) ) );
		$names[ $mutant['name'] ] = true;
	}
	$covered = array_flip( array_column( $mutants, 'file' ) );
	foreach ( array_diff( $src_files, array_keys( $covered ), array_keys( $exempt ) ) as $file ) {
		$problems[] = "{$file}: no tiene ningún mutante con nombre ni está en EXEMPT";
	}
	foreach ( array_diff( array_keys( $exempt ), $src_files ) as $file ) {
		$problems[] = "{$file}: está en EXEMPT pero no existe";
	}
	return $problems;
}

/**
 * Checks one mutant.
 *
 * @param array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string} $mutant    Mutant.
 * @param string                                                                                                           $root      Project root.
 * @param bool                                                                                                             $repeated  Whether an earlier mutant has the same name.
 * @return list<string> Problems.
 */
function mutant_problems( array $mutant, string $root, bool $repeated ): array {
	$label    = "mutante «{$mutant['name']}»";
	$path     = $root . '/' . $mutant['file'];
	$count    = substr_count( is_file( $path ) ? (string) file_get_contents( $path ) : '', $mutant['from'] );
	$problems = $repeated ? array( "{$label}: nombre repetido" ) : array();
	if ( 1 !== $count ) {
		$problems[] = "{$label}: `from` aparece {$count} veces en {$mutant['file']}, y debe aparecer una";
	}
	if ( array() === $mutant['tests'] ) {
		$problems[] = "{$label}: no lista ningún test";
	}
	if ( isset( $mutant['suite'] ) && ! in_array( $mutant['suite'], array_column( SUITES, 0 ), true ) ) {
		$problems[] = "{$label}: la suite «{$mutant['suite']}» no tiene opción en SUITES";
	}
	return $problems;
}

/**
 * Builds a PHPUnit --filter that matches exactly the given tests.
 *
 * @param list<string> $tests `Class::method` names.
 * @return string Regular expression.
 */
function filter_for( array $tests ): string {
	$quoted = array_map( static fn ( string $test ): string => preg_quote( $test, '/' ), $tests );
	return '/^(?:' . implode( '|', $quoted ) . ')(?: with data set .*)?$/';
}

/**
 * Reads the totals of a JUnit report.
 *
 * @param string $junit Path of the report.
 * @return array{tests: int, failed: int} Tests run and tests failed; zeros when the report is missing or empty.
 */
function junit_totals( string $junit ): array {
	$previous = libxml_use_internal_errors( true );
	$xml      = simplexml_load_string( (string) file_get_contents( $junit ) );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	if ( false === $xml || ! isset( $xml->testsuite ) ) {
		return array(
			'tests'  => 0,
			'failed' => 0,
		);
	}
	$suite = $xml->testsuite->attributes();
	return array(
		'tests'  => (int) ( $suite['tests'] ?? 0 ),
		'failed' => (int) ( $suite['failures'] ?? 0 ) + (int) ( $suite['errors'] ?? 0 ),
	);
}

/**
 * Runs a command, killing it when it runs out of time.
 *
 * @param list<string> $command Command and arguments.
 * @param string       $cwd     Working directory.
 * @param int          $timeout Seconds.
 * @return int|null Exit code, or null if it ran out of time.
 */
function run_with_timeout( array $command, string $cwd, int $timeout ): ?int {
	$pipes   = array();
	$process = proc_open(
		$command,
		array(
			1 => array( 'file', '/dev/null', 'w' ),
			2 => array( 'file', '/dev/null', 'w' ),
		),
		$pipes,
		$cwd
	);
	if ( ! is_resource( $process ) ) {
		return 127;
	}
	$deadline = microtime( true ) + $timeout;
	$status   = proc_get_status( $process );
	while ( $status['running'] ) {
		if ( microtime( true ) > $deadline ) {
			proc_terminate( $process, 9 );
			proc_close( $process );
			return null;
		}
		usleep( 20000 );
		$status = proc_get_status( $process );
	}
	proc_close( $process );
	return $status['exitcode'];
}

/**
 * Runs tests and says how it went.
 *
 * @param list<string> $phpunit PHPUnit command.
 * @param string       $root    Project root.
 * @param list<string> $tests   Tests to run, as `Class::method`; empty for all.
 * @param int          $timeout Seconds.
 * @return array{string, list<string>} `passed`, `failed`, `timeout`, `crashed`
 *                                     (PHPUnit died without a report, as with
 *                                     a fatal error) or `empty` (it ran no
 *                                     test), and the tests that failed.
 */
function run_tests( array $phpunit, string $root, array $tests, int $timeout ): array {
	$junit   = (string) tempnam( sys_get_temp_dir(), 'snippet-app-mutation-' );
	$command = array_merge( $phpunit, array( '--log-junit', $junit, '--do-not-cache-result' ) );
	if ( array() !== $tests ) {
		$command = array_merge( $command, array( '--filter', filter_for( $tests ) ) );
	}
	$code     = run_with_timeout( $command, $root, $timeout );
	$totals   = junit_totals( $junit );
	$failures = junit_failures( $junit );
	unlink( $junit );
	if ( null === $code ) {
		return array( 'timeout', $failures );
	}
	if ( 0 === $totals['tests'] ) {
		return array( 0 === $code ? 'empty' : 'crashed', $failures );
	}
	return array( $totals['failed'] > 0 ? 'failed' : 'passed', $failures );
}

/**
 * The tests of a JUnit report that failed or errored.
 *
 * @param string $junit Its path.
 * @return list<string> `Class::method` of each, or none if it cannot be read.
 */
function junit_failures( string $junit ): array {
	$previous = libxml_use_internal_errors( true );
	$xml      = simplexml_load_string( (string) file_get_contents( $junit ) );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	if ( false === $xml ) {
		return array();
	}
	$names = array();
	foreach ( (array) $xml->xpath( '//testcase[failure or error]' ) as $case ) {
		$names[] = (string) ( $case['class'] ?? '' ) . '::' . (string) ( $case['name'] ?? '' );
	}
	return $names;
}

/**
 * Lists the tests of the suites.
 *
 * @param list<string> $phpunit PHPUnit command.
 * @param string       $root    Project root.
 * @return list<string> Each test as `Class::method`.
 */
function test_names( array $phpunit, string $root ): array {
	$list = (string) tempnam( sys_get_temp_dir(), 'snippet-app-tests-' );
	run_with_timeout( array_merge( $phpunit, array( '--list-tests-xml', $list ) ), $root, TIMEOUT );
	preg_match_all( '/<testMethod id="([^"#]+)/', (string) file_get_contents( $list ), $matches );
	unlink( $list );
	return array_map( static fn ( string $id ): string => html_entity_decode( $id, ENT_XML1 ), $matches[1] );
}

/**
 * Runs a function if the gate is interrupted, so that a mutant never stays in src/.
 *
 * @param callable|null $handler Function to run, or null to go back to the default.
 */
function on_interrupt( ?callable $handler ): void {
	if ( ! function_exists( 'pcntl_signal' ) ) {
		return;
	}
	pcntl_async_signals( true );
	foreach ( array( SIGINT, SIGTERM ) as $signal ) {
		pcntl_signal( $signal, $handler ?? SIG_DFL );
	}
}

/**
 * Applies a mutant, runs its tests and restores the file, even if interrupted.
 *
 * @param array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string} $mutant  Mutant.
 * @param string                                                                                                           $root    Project root.
 * @param list<string>                                                                                                     $phpunit PHPUnit command.
 * @param int                                                                                                              $timeout Seconds.
 * @return string `killed`, `survived`, `unloadable` or `empty`.
 */
function try_mutant( array $mutant, string $root, array $phpunit, int $timeout ): string {
	$path     = $root . '/' . $mutant['file'];
	$original = (string) file_get_contents( $path );
	on_interrupt(
		static function () use ( $path, $original ): void {
			file_put_contents( $path, $original );
			exit( 130 );
		}
	);
	file_put_contents( $path, str_replace( $mutant['from'], $mutant['to'], $original ) );
	try {
		if ( ! lints( $path ) ) {
			return 'unloadable';
		}
		[ $result ] = run_tests( $phpunit, $root, $mutant['tests'], $timeout );
	} finally {
		file_put_contents( $path, $original );
		on_interrupt( null );
	}
	$verdicts = array(
		'failed'  => 'killed',
		'timeout' => 'killed',
		'crashed' => 'killed',
		'passed'  => 'survived',
	);
	return $verdicts[ $result ] ?? 'empty';
}

/**
 * Whether a file passes `php -l`.
 *
 * @param string $path File.
 * @return bool True when it parses.
 */
function lints( string $path ): bool {
	$output = array();
	$code   = 0;
	exec( escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $path ) . ' 2>&1', $output, $code );
	return 0 === $code;
}

/**
 * Lists the PHP files of src/, relative to the root.
 *
 * @param string $root Project root.
 * @return list<string> Sorted paths.
 */
function src_files( string $root ): array {
	$files = array();
	if ( is_dir( $root . '/src' ) ) {
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = substr( $file->getPathname(), strlen( $root ) + 1 );
			}
		}
	}
	sort( $files, SORT_STRING );
	return $files;
}

/**
 * Checks everything that must hold before any mutant is applied.
 *
 * The suites get TIMEOUT seconds, not a mutant's limit.
 *
 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string}> $mutants Every mutant, for the definitions.
 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string}> $chosen  The mutants of this run, whose tests must exist.
 * @param array<string, string>                                                                                                  $exempt  Relative path => reason.
 * @param string                                                                                                                 $root    Project root.
 * @param list<string>                                                                                                           $phpunit PHPUnit command.
 * @return list<string> Problems, empty when the gate can run.
 */
function preflight_problems( array $mutants, array $chosen, array $exempt, string $root, array $phpunit ): array {
	$problems = definition_problems( $mutants, $root, src_files( $root ), $exempt );
	$names    = array() === $problems ? test_names( $phpunit, $root ) : array();
	foreach ( array() === $problems ? $chosen : array() as $mutant ) {
		foreach ( array_diff( $mutant['tests'], $names ) as $test ) {
			$problems[] = "mutante «{$mutant['name']}»: el test {$test} no existe";
		}
	}
	[ $result, $failures ] = array() === $problems ? run_tests( $phpunit, $root, array(), TIMEOUT ) : array( 'passed', array() );
	$failing               = array() === $failures ? '' : ' Fallan: ' . implode( ', ', $failures ) . '.';
	$why                   = array(
		'timeout' => 'Las suites tardan más de ' . TIMEOUT . ' s sin mutantes.',
		'failed'  => 'Las suites no pasan sin mutantes: arréglalas antes de medir nada.' . $failing,
		'crashed' => 'Las suites no pasan sin mutantes: arréglalas antes de medir nada.' . $failing,
		'empty'   => 'Las suites no tienen ningún test.',
	);
	return isset( $why[ $result ] ) ? array( ...$problems, $why[ $result ] ) : $problems;
}

/**
 * Runs the gate.
 *
 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string}> $mutants Mutants.
 * @param array<string, string>                                                                                                  $exempt  Relative path => reason.
 * @param string                                                                                                                 $root    Project root.
 * @param list<string>                                                                                                           $phpunit PHPUnit command.
 * @param int                                                                                                                    $timeout Seconds per run.
 * @param resource                                                                                                               $out     Stream for the results.
 * @param resource                                                                                                               $err     Stream for the problems.
 * @param string                                                                                                                 $suite   The suite of the mutants to run: '' for those without one.
 * @return int Exit code.
 */
function run_gate( array $mutants, array $exempt, string $root, array $phpunit, int $timeout, $out = STDOUT, $err = STDERR, string $suite = '' ): int {
	$all      = $mutants;
	$mutants  = array_values( array_filter( $all, static fn ( array $mutant ): bool => ( $mutant['suite'] ?? '' ) === $suite ) );
	$problems = array() === $mutants ? array( 'Ningún mutante con nombre es de esta suite: la puerta no mediría nada.' ) : preflight_problems( $all, $mutants, $exempt, $root, $phpunit );
	fwrite( $err, implode( '', array_map( static fn ( string $problem ): string => $problem . "\n", $problems ) ) );
	if ( array() !== $problems ) {
		return 2;
	}
	$why      = array(
		'unloadable' => 'deja un fichero que no carga',
		'empty'      => 'no ejecuta ningún test',
	);
	$survived = 0;
	foreach ( $mutants as $mutant ) {
		$verdict = try_mutant( $mutant, $root, $phpunit, $timeout );
		if ( isset( $why[ $verdict ] ) ) {
			fwrite( $err, "Mutante «{$mutant['name']}»: {$why[ $verdict ]}. Corrige su definición.\n" );
			return 2;
		}
		fwrite( $out, ( 'killed' === $verdict ? 'muerto     ' : 'SOBREVIVE  ' ) . "{$mutant['name']} ({$mutant['breaks']})\n" );
		$survived += 'survived' === $verdict ? 1 : 0;
	}
	fwrite( $out, count( $mutants ) - $survived . ' de ' . count( $mutants ) . " mutantes con nombre muertos.\n" );
	return 0 === $survived ? 0 : 1;
}

if ( isset( $argv ) && realpath( $argv[0] ) === __FILE__ ) {
	$kit_root = dirname( __DIR__ );
	if ( count( $argv ) > 2 || ( isset( $argv[1] ) && ! isset( SUITES[ $argv[1] ] ) ) ) {
		fwrite( STDERR, 'Uso: php scripts/mutation.php [' . implode( '|', array_keys( SUITES ) ) . "]\n" );
		exit( 2 );
	}
	[ $suite, $config ] = SUITES[ $argv[1] ?? '' ] ?? array( '', 'phpunit.xml.dist' );
	exit( run_gate( mutants(), EXEMPT, $kit_root, array( PHP_BINARY, $kit_root . '/vendor/bin/phpunit', '-c', $kit_root . '/' . $config ), TIMEOUT, STDOUT, STDERR, $suite ) );
}
