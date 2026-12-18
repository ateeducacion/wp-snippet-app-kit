<?php
/**
 * Updating the kit in an application (R-8.6).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Make;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Check the files as they would be after a partial or complete upgrade.
 */
final class KitReferencesTest extends TestCase {

	private const KIT       = 'ateeducacion/wp-snippet-app-kit';
	private const SCRIPT    = __DIR__ . '/../../scripts/check-kit.php';
	private const WORKFLOW  = '.github/workflows/ci.yml';
	private const INSTALLED = 'vendor/composer/installed.json';

	/**
	 * A package, workflow and remote archive initially at the same revision.
	 *
	 * @param bool $draft Whether to use an immutable pre-release reference.
	 * @return array<string,string> Files by path.
	 */
	private static function project( bool $draft ): array {
		$sha        = str_repeat( 'a', 64 );
		$version    = $draft ? 'dev-main' : 'v1.2.0';
		$constraint = $draft ? 'dev-main#' . $sha : '^1.0';
		$ref        = $draft ? $sha : $version;
		$archive    = $draft ? $sha : 'refs/tags/' . $version;
		$package    = '{"name":"' . self::KIT . '","version":"' . $version . '","source":{"reference":"' . $sha . '"},"dist":{"reference":"' . $sha . '"}}';
		return array(
			'composer.json'  => '{"require-dev":{"' . self::KIT . '":"' . $constraint . '"}}',
			'composer.lock'  => '{"packages-dev":[{"name":"other/project"},' . $package . ']}',
			self::INSTALLED  => '{"packages":[' . $package . ']}',
			self::WORKFLOW   => "jobs:\n  ci:\n    uses: " . self::KIT . "/.github/workflows/app-ci.yml@{$ref} # CI\n",
			'blueprint.json' => '{"steps":[{"step":"unzip","zipFile":{"resource":"url","url":"https://github.com/' . self::KIT . '/archive/' . $archive . '.zip"}}]}',
		);
	}

	/**
	 * Partial changes including Composer upgrades without a new ZIP.
	 *
	 * @return iterable<string,array{array<string,string>,string}> Files and expected diagnostic.
	 */
	public static function cases(): iterable {
		$project = self::project( false );
		yield 'matching tags' => array( $project, '' );
		$local = $project;
		unset( $local['blueprint.json'] );
		yield 'no remote blueprint' => array( $local, '' );
		foreach ( array(
			'v1.1.9'       => '',
			'v1.10.0'      => self::WORKFLOW,
			'v0.9.9'       => self::WORKFLOW,
			'main'         => self::WORKFLOW,
			'v1.2.0#extra' => self::WORKFLOW,
		) as $ref => $error ) {
			yield $ref => array( array( self::WORKFLOW => str_replace( 'v1.2.0', $ref, $project[ self::WORKFLOW ] ) ) + $project, $error );
		}
		yield 'missing call' => array( array( self::WORKFLOW => str_replace( 'uses:', '# uses:', $project[ self::WORKFLOW ] ) ) + $project, self::WORKFLOW );
		$branch = "  probe:\n    uses: " . self::KIT . "/.github/workflows/app-ci.yml@feature/check\n";
		yield 'second call on a branch' => array( array( self::WORKFLOW => $project[ self::WORKFLOW ] . $branch ) + $project, self::WORKFLOW );
		$example = "jobs:\n  sample:\n    runs-on: ubuntu-latest\n    steps:\n      - run: |\n          cat <<EOF\n          uses: " . self::KIT . "/.github/workflows/app-ci.yml@v1.2.0\n          EOF\n";
		yield 'example in a shell script' => array( array( self::WORKFLOW => $example ) + $project, self::WORKFLOW );
		yield 'example with a real call' => array( array( self::WORKFLOW => $example . substr( $project[ self::WORKFLOW ], 6 ) ) + $project, '' );
		yield 'duplicate archives' => array( array( 'blueprint.json' => str_replace( ']}', ',{"step":"unzip","zipFile":{"resource":"url","url":"https://github.com/' . self::KIT . '/archive/main.zip"}}]}', $project['blueprint.json'] ) ) + $project, 'blueprint.json' );
		yield 'stale archive' => array( array( 'blueprint.json' => str_replace( 'v1.2.0', 'v1.1.9', $project['blueprint.json'] ) ) + $project, 'blueprint.json' );
		yield 'invalid JSON' => array( array( 'blueprint.json' => '{' ) + $project, 'blueprint.json' );
		yield 'missing unzip' => array( array( 'blueprint.json' => '{"steps":[]}' ) + $project, 'blueprint.json' );
		yield 'not a development dependency' => array( array( 'composer.json' => '{"require-dev":{}}' ) + $project, 'composer.json' );
		yield 'not in lock' => array( array( 'composer.lock' => '{"packages-dev":[]}' ) + $project, 'composer.lock' );
		yield 'not installed' => array( array_diff_key( $project, array( self::INSTALLED => '' ) ), self::INSTALLED );
		yield 'different installed version' => array( array( self::INSTALLED => str_replace( 'v1.2.0', 'v1.1.9', $project[ self::INSTALLED ] ) ) + $project, self::INSTALLED );
		$draft = self::project( true );
		yield 'matching commit' => array( $draft, '' );
		foreach ( $draft as $file => $body ) {
			$changed = str_replace( str_repeat( 'a', 64 ), str_repeat( 'b', 64 ), $body );
			yield 'inconsistent commit in ' . $file => array(
				array( $file => $changed ) + $draft,
				'composer.lock' === $file ? self::INSTALLED : $file,
			);
		}
	}

	/**
	 * R-8.6: only supported combinations pass. Name the file on failure.
	 *
	 * @param array<string,string> $files Consumer project.
	 * @param string               $error File named in the diagnostic, or empty.
	 */
	#[DataProvider( 'cases' )]
	public function test_references( array $files, string $error ): void {
		$root = TempDir::project( $files );
		$run  = Process::run( array( PHP_BINARY, self::SCRIPT ), $root );
		$this->assertSame( '' === $error ? 0 : 1, $run['code'], $run['stderr'] );
		if ( '' !== $error ) {
			$this->assertStringStartsWith( $error . ':1:', $run['stderr'] );
		}
	}
}
