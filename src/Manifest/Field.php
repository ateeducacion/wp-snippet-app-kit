<?php
/**
 * Typed reads from a decoded manifest.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Manifest;

/**
 * Reads the values of a manifest that the validator has already accepted.
 *
 * JSON decodes to `mixed`. These reads give each value its type, and fail if
 * it does not have it: that only happens with a manifest nobody validated
 * (R-3.2), which is a bug in the caller.
 */
final class Field {

	/**
	 * A string.
	 *
	 * @param array<mixed> $data Decoded object.
	 * @param string       $key  Its key.
	 * @return string The value.
	 * @throws \UnexpectedValueException If it is not a string.
	 */
	public static function text( array $data, string $key ): string {
		return is_string( $data[ $key ] ?? null ) ? $data[ $key ] : throw self::wrong( $key, 'una cadena' );
	}

	/**
	 * A number.
	 *
	 * @param array<mixed> $data Decoded object.
	 * @param string       $key  Its key.
	 * @return int|float The value; JSON may write an integer as `15.0`.
	 * @throws \UnexpectedValueException If it is not a number.
	 */
	public static function number( array $data, string $key ): int|float {
		$value = $data[ $key ] ?? null;
		return match ( true ) {
			is_int( $value ), is_float( $value ) => $value,
			default => throw self::wrong( $key, 'un número' ),
		};
	}

	/**
	 * A list of strings, or a default if the key is absent.
	 *
	 * @param array<mixed> $data     Decoded object.
	 * @param string       $key      Its key.
	 * @param list<string> $fallback Value when the key is absent.
	 * @return list<string> The value.
	 * @throws \UnexpectedValueException If it is not a list of strings.
	 */
	public static function texts( array $data, string $key, array $fallback ): array {
		$value = $data[ $key ] ?? $fallback;
		return self::is_list_of( $value, 'is_string' ) ? $value : throw self::wrong( $key, 'una lista de cadenas' );
	}

	/**
	 * An object, or null if the key is absent.
	 *
	 * @param array<mixed> $data Decoded object.
	 * @param string       $key  Its key.
	 * @return array<mixed>|null The value.
	 * @throws \UnexpectedValueException If it is something else.
	 */
	public static function optional( array $data, string $key ): ?array {
		$value = $data[ $key ] ?? null;
		return match ( true ) {
			null === $value, is_array( $value ) => $value,
			default => throw self::wrong( $key, 'un objeto' ),
		};
	}

	/**
	 * An object.
	 *
	 * @param array<mixed> $data Decoded object.
	 * @param string       $key  Its key.
	 * @return array<mixed> The value.
	 * @throws \UnexpectedValueException If it is not an object.
	 */
	public static function object( array $data, string $key ): array {
		return self::optional( $data, $key ) ?? throw self::wrong( $key, 'un objeto' );
	}

	/**
	 * A list of objects.
	 *
	 * @param array<mixed> $data Decoded object.
	 * @param string       $key  Its key.
	 * @return list<array<mixed>> The value.
	 * @throws \UnexpectedValueException If it is not a list of objects.
	 */
	public static function objects( array $data, string $key ): array {
		$value = $data[ $key ] ?? null;
		return self::is_list_of( $value, 'is_array' ) ? $value : throw self::wrong( $key, 'una lista de objetos' );
	}

	/**
	 * Whether a value is a list whose items all pass a check.
	 *
	 * @param mixed                  $value Decoded JSON.
	 * @param 'is_string'|'is_array' $check The check.
	 * @return bool True if it is.
	 * @phpstan-assert-if-true ($check is 'is_string' ? list<string> : list<array<mixed>>) $value
	 */
	private static function is_list_of( mixed $value, string $check ): bool {
		return match ( true ) {
			! is_array( $value ), ! array_is_list( $value ) => false,
			default => array_filter( $value, $check ) === $value,
		};
	}

	/**
	 * The error for a value of the wrong type.
	 *
	 * @param string $key      Its key.
	 * @param string $expected What it should be.
	 * @return \UnexpectedValueException The error.
	 */
	private static function wrong( string $key, string $expected ): \UnexpectedValueException {
		return new \UnexpectedValueException( '`' . $key . '` del manifiesto tendría que ser ' . $expected . '; ¿se validó el manifiesto antes?' );
	}
}
