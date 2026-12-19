<?php
/**
 * Input shaping tests.
 *
 * @package SugarCommerce\Sanitize
 */

declare( strict_types=1 );

namespace SugarCommerce\Sanitize\Tests;

use SugarCommerce\Sanitize\Input;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

/**
 * Each of these is asked three things: something good, something messy and
 * something that is not the kind of value at all. The third must come back
 * as the clean empty value and never as an error.
 */
final class InputTest extends TestCase {

	/**
	 * The cut counts characters, so it cannot land inside one.
	 */
	public function test_truncate_counts_characters_not_bytes(): void {
		$name = str_repeat( 'あ', 300 );
		$cut  = Input::truncate( $name, 255 );

		$this->assertSame( 255, mb_strlen( $cut ) );
		$this->assertTrue( mb_check_encoding( $cut, 'UTF-8' ) );
		$this->assertSame( 'abc', Input::truncate( '  abc  ', 10 ) );
		$this->assertSame( 'a  b', Input::truncate( 'a  b' ), 'The inside is left alone.' );
		$this->assertSame( 'abcdef', Input::truncate( 'abcdef', 0 ) );
		$this->assertSame( '42', Input::truncate( 42, 5 ) );
		$this->assertSame( '', Input::truncate( [ 'a' ], 5 ) );
		$this->assertSame( '', Input::truncate( null, 5 ) );
	}

	/**
	 * A key is lower-case letters, digits, dashes and underscores.
	 */
	public function test_key(): void {
		$this->assertSame( 'one_time', Input::key( 'one_time' ) );
		$this->assertSame( 'partially_refunded', Input::key( ' Partially_Refunded! ' ) );
		$this->assertSame( 'eu-vat', Input::key( 'EU-VAT' ) );
		$this->assertSame( 'chargesucceeded', Input::key( 'charge.succeeded' ) );
		$this->assertSame( 'abc', Input::key( 'abcdef', 3 ) );
		$this->assertSame( '', Input::key( [ 'status' ] ) );
		$this->assertSame( '', Input::key( null ) );
	}

	/**
	 * Digits and nothing else, leading noughts kept.
	 */
	public function test_digits(): void {
		$this->assertSame( '4242', Input::digits( '4242' ) );
		$this->assertSame( '0042', Input::digits( '**** 0042' ) );
		$this->assertSame( '1234', Input::digits( '1234 5678', 4 ) );
		$this->assertSame( '', Input::digits( 'visa' ) );
		$this->assertSame( '', Input::digits( true ) );
		$this->assertSame( '', Input::digits( [ 1 ] ) );
	}

	/**
	 * What a switch reads as: the one rule, CastTest's table.
	 *
	 * @param mixed $value  The value.
	 * @param bool  $expect What it is.
	 */
	#[DataProviderExternal( CastTest::class, 'boolProvider' )]
	public function test_bool( mixed $value, bool $expect ): void {
		$this->assertSame( $expect, Input::bool( $value ) );
		$this->assertSame( $expect ? 1 : 0, Input::flag( $value ) );
	}

	/**
	 * Something that is not a switch is the default, either way.
	 */
	public function test_bool_falls_back_to_the_default(): void {
		$this->assertTrue( Input::bool( 'banana', true ) );
		$this->assertTrue( Input::bool( 2, true ) );
		$this->assertFalse( Input::bool( 'no', true ) );
		$this->assertFalse( Input::bool( 'n', true ) );
		$this->assertFalse( Input::bool( null, true ), 'Nothing at all is off, not the default.' );
		$this->assertTrue( Input::bool( 'y' ) );
	}

	/**
	 * A whole number, held between its bounds.
	 */
	public function test_int(): void {
		$this->assertSame( 5, Input::int( 5 ) );
		$this->assertSame( 5, Input::int( '5' ) );
		$this->assertSame( 0, Input::int( -5 ) );
		$this->assertSame( 0, Input::int( '-5' ) );
		$this->assertSame( 3, Input::int( '3.9' ) );
		$this->assertSame( 0, Input::int( 'many' ) );
		$this->assertSame( 0, Input::int( null ) );
		$this->assertSame( 0, Input::int( [ 5 ] ) );
		$this->assertSame( 7, Input::int( 'many', 0, 10, 7 ) );
		$this->assertSame( 10, Input::int( 99, 0, 10 ) );
		$this->assertSame( -3, Input::int( -3, -10, 10 ) );
		$this->assertSame( PHP_INT_MAX, Input::int( '1e30' ) );
		$this->assertSame( 9007199254740993, Input::int( '9007199254740993' ), 'A long run of digits is not sent through a float.' );
	}

	/**
	 * A limit is between one and its ceiling; an offset is nought or more.
	 */
	public function test_limit_and_offset(): void {
		$this->assertSame( 10, Input::limit( 10 ) );
		$this->assertSame( 10, Input::limit( '10' ) );
		$this->assertSame( 100, Input::limit( 5000 ) );
		$this->assertSame( 30, Input::limit( null ) );
		$this->assertSame( 30, Input::limit( 0 ) );
		$this->assertSame( 30, Input::limit( -4 ) );
		$this->assertSame( 30, Input::limit( 'all' ) );
		$this->assertSame( 20, Input::limit( '', 20, 50 ) );
		$this->assertSame( 50, Input::limit( 80, 20, 50 ) );
		$this->assertSame( 5, Input::limit( null, 20, 5 ), 'The default cannot be past the ceiling.' );

		$this->assertSame( 40, Input::offset( '40' ) );
		$this->assertSame( 0, Input::offset( -1 ) );
		$this->assertSame( 0, Input::offset( null ) );
		$this->assertSame( 0, Input::offset( 'next' ) );
	}

	/**
	 * Arrays are encoded, JSON is left as it was, the rest is nothing.
	 */
	public function test_json(): void {
		$this->assertSame( '[1,2,3]', Input::json( [ 1, 2, 3 ] ) );
		$this->assertSame( '{"a":"b"}', Input::json( [ 'a' => 'b' ] ) );
		$this->assertSame( '{"a":"b"}', Input::json( (object) [ 'a' => 'b' ] ) );

		// Byte for byte: the spacing and the escaping are whoever sent it's.
		$sent = '{ "url": "https:\/\/example.com\/?a=1&b=2", "n": 1.0 }';
		$this->assertSame( $sent, Input::json( $sent ) );

		$this->assertSame( '[]', Input::json( [] ) );
		$this->assertSame( '', Input::json( '' ) );
		$this->assertSame( '', Input::json( '   ' ) );
		$this->assertSame( '', Input::json( '{not json' ) );
		$this->assertSame( '', Input::json( null ) );
		$this->assertSame( '', Input::json( 12 ) );
		$this->assertSame( '', Input::json( [ "\xB1\x31" ] ), 'What cannot be encoded is nothing, not false.' );
	}

	/**
	 * A hash of the right length, or nothing.
	 */
	public function test_hex(): void {
		$hash = hash( 'sha256', 'x' );

		$this->assertSame( $hash, Input::hex( $hash, 64 ) );
		$this->assertSame( $hash, Input::hex( ' ' . strtoupper( $hash ) . ' ', 64 ) );
		$this->assertSame( '', Input::hex( substr( $hash, 1 ), 64 ) );
		$this->assertSame( '', Input::hex( str_repeat( 'z', 64 ), 64 ) );
		$this->assertSame( '', Input::hex( 12, 2 ) );
	}

	public function test_base64url_is_kept_whole_or_not_at_all(): void {
		$this->assertSame( 'AbC-_09', Input::base64url( 'AbC-_09' ) );
		$this->assertSame( '', Input::base64url( '' ) );
		$this->assertSame( '', Input::base64url( 'AbC+/09' ), 'Standard base64 is not this.' );
		$this->assertSame( '', Input::base64url( 'AbC=' ), 'Padding is not this.' );
		$this->assertSame( '', Input::base64url( "AbC\n" ), 'A trailing new line is not this.' );
		$this->assertSame( '', Input::base64url( 'Ab C' ) );
		$this->assertSame( '', Input::base64url( [ 'AbC' ] ) );
		$this->assertSame( 'AbCd', Input::base64url( 'AbCd', 4 ) );
		$this->assertSame( '', Input::base64url( 'AbCde', 4 ), 'Too long is not cut: cut is different bytes.' );
	}

	/**
	 * Every kind of thing that changes how text shows without being seen.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function invisibles(): array {
		return array(
			'right-to-left override' => array( "\u{202E}" ),
			'left-to-right embed'    => array( "\u{202A}" ),
			'first isolate'          => array( "\u{2068}" ),
			'pop isolate'            => array( "\u{2069}" ),
			'zero-width space'       => array( "\u{200B}" ),
			'zero-width joiner'      => array( "\u{200D}" ),
			'right-to-left mark'     => array( "\u{200F}" ),
			'arabic letter mark'     => array( "\u{061C}" ),
			'word joiner'            => array( "\u{2060}" ),
			'soft hyphen'            => array( "\u{00AD}" ),
			'byte-order mark'        => array( "\u{FEFF}" ),
			'hangul filler'          => array( "\u{3164}" ),
			'tag letter'             => array( "\u{E0041}" ),
			'tag cancel'             => array( "\u{E007F}" ),
			'null byte'              => array( "\0" ),
			'escape'                 => array( "\x1B" ),
			'delete'                 => array( "\x7F" ),
			'C1 control'             => array( "\u{0085}" ),
		);
	}

	/**
	 * `exe.txt` cannot be made to look like `txt.exe`.
	 *
	 * @param string $character The character.
	 */
	#[DataProvider( 'invisibles' )]
	public function test_visible_takes_out_what_cannot_be_seen( string $character ): void {
		$this->assertSame( 'invoice.exe.txt', Input::visible( "invoice{$character}.exe.txt" ) );
		$this->assertSame( 'Ada', Input::text( "{$character}Ada{$character}" ) );
		$this->assertSame( "a\nb", Input::multiline( "a{$character}\nb" ) );
	}

	/**
	 * What can be seen stays, and so do the ends of the ranges' neighbours.
	 */
	public function test_visible_keeps_what_can_be_seen(): void {
		$kept = "Zoë Ölçer 李小龍 ❤ a\tb\nc\rd \u{2010} \u{2070} \u{2027} \u{200A}";

		$this->assertSame( $kept, Input::visible( $kept ) );
		$this->assertSame( '', Input::visible( "bad \xB1\x31" ), 'Not UTF-8 is nothing.' );
		$this->assertSame( '', Input::visible( array( 'a' ) ) );
		$this->assertSame( '12', Input::visible( 12 ) );
	}

	/**
	 * One line: whitespace collapsed, ends trimmed, capped by character.
	 */
	public function test_text(): void {
		$this->assertSame( 'Ada Lovelace', Input::text( "  Ada \t\n Lovelace  " ) );
		$this->assertSame( 'Ada', Input::text( 'Ada Lovelace', 4 ), 'A cut that ends on a space is trimmed.' );
		$this->assertSame( 'あい', Input::text( 'あいう', 2 ) );
		$this->assertSame( '', Input::text( null ) );
		$this->assertSame( '', Input::text( "\u{200B}\u{202E}" ) );
	}

	/**
	 * Lines kept, blank runs one blank line, CRs gone, capped.
	 */
	public function test_multiline(): void {
		$this->assertSame( "one\ntwo", Input::multiline( "one\r\ntwo" ) );
		$this->assertSame( "one\ntwo", Input::multiline( "one\rtwo" ) );
		$this->assertSame( "one\n\ntwo", Input::multiline( "one\n\n\n\n\ntwo" ) );
		$this->assertSame( "one\n\ntwo", Input::multiline( "one \n \n \n two" ), 'Spaces cannot hide a run of blank lines.' );
		$this->assertSame( "a b\nc", Input::multiline( "  a \t  b  \n  c  " ) );
		$this->assertSame( "one\ntwo", Input::multiline( "one\ntwo\nthree", 0, 2 ) );
		$this->assertSame( 'one', Input::multiline( "one\ntwo", 4 ) );
		$this->assertSame( '', Input::multiline( array() ) );
	}

	public function test_plain_takes_out_markup_and_keeps_lines(): void {
		$this->assertSame( "Great kit.\n\nWorth it", Input::plain( "<p>Great <b>kit</b>.</p>\n\n\n\n<script>alert(1)</script>Worth it" ) );
		$this->assertSame( 'Five', Input::plain( 'Five stars', 4 ) );
		$this->assertSame( '', Input::plain( array( 'x' ) ) );
		$this->assertSame( 'a < b', Input::plain( 'a < b' ) );
	}

	/**
	 * An id list is whole numbers above zero, each once, in order.
	 *
	 * @return void
	 */
	public function test_id_list(): void {
		$this->assertSame( array( 3, 7 ), Input::id_list( array( '3', 0, 3, -1, 'x', 7, '7' ) ) );
		$this->assertSame( array( 3, 7 ), Input::id_list( '3, 7, 3' ) );
		$this->assertSame( array(), Input::id_list( null ) );
	}

	/**
	 * A key list is cleaned keys, joined, and never a key cut in half.
	 *
	 * @return void
	 */
	public function test_key_list(): void {
		$this->assertSame( 'internal,hybrid', Input::key_list( array( 'internal', 'Hybrid', '', 'internal' ) ) );
		$this->assertSame( 'usb,nfc', Input::key_list( 'usb, nfc' ) );
		$this->assertSame( 'internal', Input::key_list( 'internal,hybrid', 12 ), 'hybrid would not fit whole.' );
		$this->assertSame( '', Input::key_list( null ) );
	}

	public function test_lines_are_trimmed_and_blank_ones_dropped(): void {
		$this->assertSame( array( 'one', 'two  three' ), Input::lines( "  one \r\n\n two  three\n" ) );
	}

	/**
	 * A list from a form field drops blanks and repeats, keeps a zero, and
	 * comes back as a list (no gaps in its keys) so it encodes as an array.
	 */
	public function test_lists_drop_blanks_and_keep_a_zero(): void {
		$this->assertSame( [ 'a', 'b' ], Input::list( 'a, ,b,a' ) );
		$this->assertSame( [ 'a', 'b' ], Input::lines( "a\n\nb\n" ) );
		$this->assertSame( [ 'a', '0', 'b' ], Input::lines( "a\n0\nb" ) );
	}
}
