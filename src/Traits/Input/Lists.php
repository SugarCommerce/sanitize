<?php
/**
 * A list typed into one field.
 *
 * @package   SugarCommerce\Sanitize
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Sanitize\Traits\Input;

/**
 * Entries split on commas, spaces and new lines, or one per line.
 *
 * @since 1.0.0
 */
trait Lists {

	/**
	 * A list typed into one field, or sent as an array.
	 *
	 * A metadata value or a textarea of origins is written with
	 * commas, spaces, new lines or all three; this reads them all the same
	 * way. Each entry is trimmed, empties and duplicates go, the order is
	 * kept. It does not judge the entries -- pass each through the validator
	 * for what it should be.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value A string, or an array of scalars. Anything else is
	 *                     empty.
	 * @param int   $max   Entries read at most, before duplicates are
	 *                     dropped. 0 for no limit.
	 *
	 * @return list<string>
	 */
	public static function list( mixed $value, int $max = 0 ): array {
		$parts = is_array( $value )
			? array_values( $value )
			: ( preg_split( '/[\s,]+/', is_scalar( $value ) ? (string) $value : '', -1, PREG_SPLIT_NO_EMPTY ) ?: array() );

		if ( $max > 0 ) {
			$parts = array_slice( $parts, 0, $max );
		}

		$list = array();

		foreach ( $parts as $part ) {
			$part = is_scalar( $part ) ? trim( (string) $part ) : '';

			if ( '' !== $part ) {
				$list[ $part ] = true;
			}
		}

		return array_map( strval( ... ), array_keys( $list ) );
	}

	/**
	 * One entry per line, from a textarea.
	 *
	 * For entries that can hold spaces or commas themselves -- file paths,
	 * addresses, titles -- where list() would split them apart. Lines are
	 * split on any line ending, each is trimmed, and blank ones go.
	 * Duplicates and order are kept: a position can mean something (a
	 * download link that points at "the second file"), so removing one is
	 * the caller's decision.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value A string; anything else is empty.
	 * @param int   $max   Entries kept at most, 0 for no limit.
	 *
	 * @return list<string>
	 */
	public static function lines( mixed $value, int $max = 0 ): array {
		if ( ! is_string( $value ) ) {
			return array();
		}

		$lines = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $value ) ?: array() as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$lines[] = $line;

			if ( $max > 0 && count( $lines ) >= $max ) {
				break;
			}
		}

		return $lines;
	}

	/**
	 * Machine keys kept as one comma-separated column -- `internal,hybrid`
	 * -- read from a list or from the column as it is kept.
	 *
	 * Each entry goes through key(); empties and duplicates go, the order
	 * is kept. With a length, keys are kept while the whole fits: a key
	 * that would not fit is dropped whole, never cut to a different word.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value      A list, or a comma-separated string.
	 * @param int   $max_length The column's length, 0 for no limit.
	 *
	 * @return string
	 */
	public static function key_list( mixed $value, int $max_length = 0 ): string {
		$kept = '';

		foreach ( array_unique( array_filter( array_map( array( self::class, 'key' ), self::list( $value ) ) ) ) as $key ) {
			$next = '' === $kept ? $key : $kept . ',' . $key;

			if ( $max_length > 0 && strlen( $next ) > $max_length ) {
				break;
			}

			$kept = $next;
		}

		return $kept;
	}

	/**
	 * Ids from a list -- `3,7` or `array( 3, '7' )` -- as whole numbers
	 * above zero, each once, in the order given.
	 *
	 *     Input::id_list( array( '3', 0, 3, -1, 7 ) ); // array( 3, 7 )
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value A string, or an array of scalars.
	 *
	 * @return list<int>
	 */
	public static function id_list( mixed $value ): array {
		return array_values( array_unique( array_filter( array_map( 'intval', self::list( $value ) ), static fn( int $id ): bool => $id > 0 ) ) );
	}
}
