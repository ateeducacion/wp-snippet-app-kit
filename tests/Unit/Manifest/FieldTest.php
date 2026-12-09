<?php
/**
 * Tests for the typed reads of a manifest.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Manifest;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Manifest\Field;

/**
 * Each read gives the value with its type, or fails.
 */
final class FieldTest extends TestCase {

	private const DATA = array(
		'name'    => 'x',
		'int'     => 15,
		'float'   => 15.0,
		'list'    => array( 'a', 'b' ),
		'object'  => array( 'k' => 1 ),
		'objects' => array( array( 'k' => 1 ), array() ),
		'mixed'   => array( 'a', 1 ),
		'map'     => array( 'k' => 'a' ),
		'null'    => null,
	);

	/**
	 * Values of the right type.
	 */
	public function test_reads(): void {
		$this->assertSame( 'x', Field::text( self::DATA, 'name' ) );
		$this->assertSame( 15, Field::number( self::DATA, 'int' ) );
		$this->assertSame( 15.0, Field::number( self::DATA, 'float' ) );
		$this->assertSame( array( 'a', 'b' ), Field::texts( self::DATA, 'list', array() ) );
		$this->assertSame( array( 'c' ), Field::texts( self::DATA, 'absent', array( 'c' ) ) );
		$this->assertSame( array( 'k' => 1 ), Field::object( self::DATA, 'object' ) );
		$this->assertSame( array( 'k' => 1 ), Field::optional( self::DATA, 'object' ) );
		$this->assertNull( Field::optional( self::DATA, 'absent' ) );
		$this->assertSame( array( array( 'k' => 1 ), array() ), Field::objects( self::DATA, 'objects' ) );
	}

	/**
	 * Reads of the wrong type.
	 *
	 * @return array<string, array{callable(): mixed, string}> Name => read and the key it names.
	 */
	public static function wrong(): array {
		return array(
			'text of a number'     => array( static fn (): mixed => Field::text( self::DATA, 'int' ), '`int` del manifiesto tendría que ser una cadena' ),
			'text of nothing'      => array( static fn (): mixed => Field::text( self::DATA, 'absent' ), '`absent` del manifiesto tendría que ser una cadena' ),
			'number of a string'   => array( static fn (): mixed => Field::number( self::DATA, 'name' ), '`name` del manifiesto tendría que ser un número' ),
			'texts of a string'    => array( static fn (): mixed => Field::texts( self::DATA, 'name', array() ), '`name` del manifiesto tendría que ser una lista de cadenas' ),
			'texts with a number'  => array( static fn (): mixed => Field::texts( self::DATA, 'mixed', array() ), '`mixed` del manifiesto tendría que ser una lista de cadenas' ),
			'texts of a map'       => array( static fn (): mixed => Field::texts( self::DATA, 'map', array() ), '`map` del manifiesto tendría que ser una lista de cadenas' ),
			'object of nothing'    => array( static fn (): mixed => Field::object( self::DATA, 'null' ), '`null` del manifiesto tendría que ser un objeto' ),
			'optional of a string' => array( static fn (): mixed => Field::optional( self::DATA, 'name' ), '`name` del manifiesto tendría que ser un objeto' ),
			'objects of strings'   => array( static fn (): mixed => Field::objects( self::DATA, 'list' ), '`list` del manifiesto tendría que ser una lista de objetos' ),
			'objects of a map'     => array( static fn (): mixed => Field::objects( self::DATA, 'object' ), '`object` del manifiesto tendría que ser una lista de objetos' ),
			'objects of nothing'   => array( static fn (): mixed => Field::objects( self::DATA, 'absent' ), '`absent` del manifiesto tendría que ser una lista de objetos' ),
		);
	}

	/**
	 * A value of the wrong type is an error that names its key.
	 *
	 * @param callable(): mixed $read    The read.
	 * @param string            $message Start of the error.
	 */
	#[DataProvider( 'wrong' )]
	public function test_wrong_type( callable $read, string $message ): void {
		$this->expectException( \UnexpectedValueException::class );
		$this->expectExceptionMessage( $message . '; ¿se validó el manifiesto antes?' );
		$read();
	}
}
