<?php
/**
 * Tests for the managed state and its fingerprint (R-6.2, R-6.3).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Dev;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Dev\ManagedState;
use SnippetAppKit\Dev\SnippetHeader;

/**
 * The kit computes what `wp-eventos` computes, so that the first sync after
 * migrating saves nothing that did not change.
 *
 * @phpstan-type Vector array{input: array{code: string, desc: string, scope: string, priority: int, tags: list<string>}, state: array<string, mixed>, fingerprint: string, header: array<string, mixed>}
 */
final class ManagedStateTest extends TestCase {

	/**
	 * The vectors computed with the functions of `wp-eventos`.
	 *
	 * @return array<string, array{Vector}> Name => vector.
	 */
	public static function vectors(): array {
		/**
		 * The fixture.
		 *
		 * @var array{source: string, vectors: array<string, Vector>} $fixture
		 */
		$fixture = json_decode( (string) file_get_contents( __DIR__ . '/../../fixtures/managed-state/vectors.json' ), true, 512, JSON_THROW_ON_ERROR );
		return array_map( static fn ( array $vector ): array => array( $vector ), $fixture['vectors'] );
	}

	/**
	 * R-6.3: the same state and the same fingerprint, and R-6.2: the same
	 * header, for each vector.
	 *
	 * @param Vector $vector Input, state, fingerprint and header.
	 */
	#[DataProvider( 'vectors' )]
	public function test_as_wp_eventos( array $vector ): void {
		$in    = $vector['input'];
		$state = ManagedState::of( $in['code'], $in['desc'], $in['scope'], $in['priority'], $in['tags'] );
		$this->assertSame( $vector['state'], $state );
		$this->assertSame( $vector['fingerprint'], ManagedState::fingerprint( $state ) );
		$this->assertSame( $vector['header'], SnippetHeader::parse( $in['code'] ) );
	}

	/**
	 * A tag that comes as a number counts as its text, and the tags are
	 * sorted by bytes, not as numbers.
	 */
	public function test_tags(): void {
		$this->assertSame( array( '10', '9', 'evt' ), ManagedState::of( '', '', 'global', 10, array( 'evt', 9, '10', '9' ) )['tags'] );
	}

	/**
	 * ADR-0007: text that is not UTF-8 has a fingerprint that tells a change
	 * apart, and does not stop the sync.
	 */
	public function test_not_utf8(): void {
		$fingerprint = static fn ( string $code ): string => ManagedState::fingerprint( ManagedState::of( $code, '', 'global', 10, array( 'evt' ) ) );
		$this->assertSame( $fingerprint( "echo '\xe9';" ), $fingerprint( "<?php\necho '\xe9';\n" ) );
		$this->assertNotSame( $fingerprint( "echo '\xe9';" ), $fingerprint( "echo '\xf1';" ) );
	}
}
