<?php
/**
 * Stored values read back as their type.
 *
 * @package SugarCommerce\Sanitize
 */

declare( strict_types=1 );

namespace SugarCommerce\Sanitize\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Sanitize\Cast;

/**
 * Options and meta come back as strings: Cast reads them as what they were.
 */
final class CastTest extends TestCase {

	/**
	 * A stored value reads back as a yes only when it clearly is one.
	 *
	 * Options and meta come back as strings, because that is how they went
	 * in. The one that catches people is "false" -- a non-empty string, so
	 * PHP reads it as true.
	 *
	 * @param mixed $stored What is in the database.
	 * @param bool  $expect What it means.
	 */
	#[DataProvider( 'boolProvider' )]
	public function test_a_stored_boolean_reads_back_correctly( mixed $stored, bool $expect ): void {
		$this->assertSame( $expect, Cast::bool( $stored ) );
	}

	/**
	 * The one rule for a yes, case by case.
	 *
	 * Text's Booleans::truthy() decides, and Cast::bool() and Input::bool()
	 * both read through it. Text's own suite does not ship with it, so the
	 * table is kept here too: change text's BooleansTest, change this, and
	 * fields' ValueTest.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function boolProvider(): array {
		return array(
			// A clear yes.
			'true'             => array( true, true ),
			'one'              => array( 1, true ),
			'one as a float'   => array( 1.0, true ),
			'the string one'   => array( '1', true ),
			'the string true'  => array( 'true', true ),
			'yes'              => array( 'yes', true ),
			'y'                => array( 'y', true ),
			'on, from a box'   => array( 'on', true ),
			't'                => array( 't', true ),
			'Yes, padded'      => array( ' Yes ', true ),
			'TRUE in caps'     => array( 'TRUE', true ),

			// A clear no.
			'false'            => array( false, false ),
			'zero'             => array( 0, false ),
			'the string zero'  => array( '0', false ),
			'the string false' => array( 'false', false ),
			'FALSE in caps'    => array( 'FALSE', false ),
			'no'               => array( 'no', false ),
			'n'                => array( 'n', false ),
			'off'              => array( 'off', false ),
			'empty'            => array( '', false ),
			'whitespace'       => array( '   ', false ),
			'null'             => array( null, false ),
			'the string null'  => array( 'null', false ),

			// Neither, which is no: a stored value nobody meant as yes.
			'banana'           => array( 'banana', false ),
			'any other word'   => array( 'enabled', false ),
			'two'              => array( 2, false ),
			'minus one'        => array( -1, false ),
			'a half'           => array( 0.5, false ),
			'an empty array'   => array( array(), false ),
			'an array'         => array( array( 1 ), false ),
			'an object'        => array( new \stdClass(), false ),
		);
	}

	/**
	 * A list reads back from an array or from what somebody typed.
	 */
	public function test_a_list_reads_back_from_either_shape(): void {
		$this->assertSame( array( 'a', 'b' ), Cast::array( array( 'a', 'b' ) ) );
		$this->assertSame( array( 'a', 'b' ), Cast::array( 'a, b' ) );
		$this->assertSame( array( 'a', 'b' ), Cast::array( ' a , b , ' ) );
		$this->assertSame( array(), Cast::array( '' ) );
		$this->assertSame( array(), Cast::array( null ) );
		$this->assertSame( array(), Cast::array( false ) );
	}

	/**
	 * A list of ids drops what is not one.
	 *
	 * Nought is not an id, and a duplicate makes a meta query do the same
	 * work twice.
	 */
	public function test_a_list_of_ids_is_cleaned(): void {
		$this->assertSame( array( 5, 7 ), Cast::ids( array( 5, '7', 0, '', 5, null ) ) );
		$this->assertSame( array( 5, 7 ), Cast::ids( '5,7,0,5' ) );
		$this->assertSame( array(), Cast::ids( '' ) );
	}

	/**
	 * A negative number is not an id, and is not turned into one.
	 *
	 * `absint( -7 )` is 7: a list naming -7 used to come back naming post 7.
	 */
	public function test_a_negative_is_dropped_not_made_positive(): void {
		$this->assertSame( array(), Cast::ids( array( -7 ) ) );
		$this->assertSame( array(), Cast::ids( '-7' ) );
		$this->assertSame( array( 3 ), Cast::ids( '[-7,3]' ) );
		$this->assertSame( array( 3 ), Cast::ids( array( '-7', ' 3 ' ) ) );
	}

	/**
	 * Only a whole number is an id.
	 */
	public function test_only_a_whole_number_is_an_id(): void {
		$this->assertSame( array( 9 ), Cast::ids( array( '7abc', 5.5, true, 9.0, '+4', '9' ) ) );
	}

	/**
	 * A JSON list reads back the same as the array that was encoded.
	 *
	 * A custom column holds `wp_json_encode()` output, and a field posts the
	 * array; both sides of that round trip must read back alike.
	 */
	public function test_a_json_list_reads_back_as_the_array(): void {
		$this->assertSame( array( 'a', 'b' ), Cast::array( '["a","b"]' ) );
		$this->assertSame( array( 'a', 'b' ), Cast::array( '  ["a","b"] ' ) );
		$this->assertSame( array( 1, 2 ), Cast::array( '{"x":1,"y":2}' ) );
		$this->assertSame( array(), Cast::array( '[]' ) );
	}

	/**
	 * Broken JSON is an empty list, not a comma split of the brackets.
	 */
	public function test_broken_json_is_an_empty_list(): void {
		$this->assertSame( array(), Cast::array( '["a","b"' ) );
		$this->assertSame( array(), Cast::ids( '[5, 7' ) );
	}

	/**
	 * Ids read back from a JSON column the same as from an array.
	 */
	public function test_ids_read_back_from_json(): void {
		$this->assertSame( array( 5, 7 ), Cast::ids( '[5,"7",0,5,null,-7]' ) );
		$this->assertSame( array( 12 ), Cast::ids( '[12]' ) );
		$this->assertSame( array(), Cast::ids( 'null' ) );
	}

	/**
	 * A nested array is not an id.
	 *
	 * PHP casts a non-empty array to 1, which would read as post 1.
	 */
	public function test_a_nested_array_is_not_an_id(): void {
		$this->assertSame( array( 3 ), Cast::ids( array( array( 9 ), 3 ) ) );
		$this->assertSame( array(), Cast::ids( '[[9]]' ) );
	}

	/**
	 * A list of strings is trimmed, deduplicated and has no blanks.
	 */
	public function test_a_list_of_strings_is_cleaned(): void {
		$this->assertSame( array( 'Fast', 'Free' ), Cast::strings( '[" Fast ","","Free","Fast",null]' ) );
		$this->assertSame( array( 'a', 'b' ), Cast::strings( array( 'a', ' ', 'b', array( 'c' ) ) ) );
		$this->assertSame( array( '1', '2' ), Cast::strings( array( 1, 2 ) ) );
		$this->assertSame( array(), Cast::strings( '' ) );
		$this->assertSame( array(), Cast::strings( '{broken' ) );
	}

	/**
	 * A cleaner runs before the blank check, so what cleans away is dropped.
	 */
	public function test_a_cleaner_runs_before_the_blank_check(): void {
		$strip = static fn( string $one ): string => strip_tags( $one );

		$this->assertSame( array( 'Bold', 'x' ), Cast::strings( array( '<b>Bold</b>', '<i></i>', '<b> </b>', '<b> x</b>' ), $strip ) );
		$this->assertSame( array( 'A' ), Cast::strings( array( 'a', 'A' ), 'strtoupper' ) );
	}

	/**
	 * Numbers read back as numbers, and nonsense reads back as the fallback.
	 */
	public function test_numbers_read_back_with_a_fallback(): void {
		$this->assertSame( 5, Cast::int( '5' ) );
		$this->assertSame( 0, Cast::int( 'abc' ) );
		$this->assertSame( -1, Cast::int( 'abc', -1 ) );

		$this->assertSame( 1.5, Cast::float( '1.5' ) );
		$this->assertSame( 0.0, Cast::float( array() ) );
	}

	/**
	 * Cast::ids keeps positive whole numbers, each once.
	 */
	public function test_ids_from_a_list(): void {
		$this->assertSame( array( 3, 1, 7 ), Cast::ids( array( '3', 1, 0, '', null, 3, '7', array( 9 ) ) ) );
	}
}
