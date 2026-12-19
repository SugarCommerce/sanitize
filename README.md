# Sanitize

Give a value from a form, a request or the options table the shape it is meant to have.

## What it does

Every form handler writes the same clean-up: a name with a zero-width space in it, `?per=100000`, `(bool) "false"`, a
pasted order number with "Order ID:" still on the front. And everything read back from the options table is a string,
so `"false"` switches a setting on. `Input` shapes what arrives and `Cast` reads back what was stored, both answering
rubbish with the empty value for its kind rather than an exception.

## Features

- Keep a line of text to a length with nothing invisible in it -- bidi overrides, zero-width characters, the tag block
- Clamp a number, cap a page size, and allow-list a column name before it reaches SQL
- Read a switch strictly: `"false"` is false, and a typo is the default you choose
- Refuse every URL scheme but http(s), and reduce a URL to its origin
- Take a code out of what somebody pasted, and check an id's prefix
- Split a typed list into unique entries, or keep one entry per line
- Read options and meta back as booleans, numbers, id lists and string lists
- Cast a CSV cell to its declared type without guessing: a price, a yes/no, a date in a given format

## Installation

```bash
composer require sugarcommerce/sanitize
```

## Quick start

```php
use SugarCommerce\Sanitize\Cast;
use SugarCommerce\Sanitize\Input;

// The form that edits an order note.
$note  = Input::multiline( $_POST['note'] ?? '', 2000, 50 );
$limit = Input::limit( $_GET['per_page'] ?? null, 20, 100 );

// A setting saved as "false" somewhere along the way.
$enabled = Cast::bool( get_option( 'myplugin_enabled' ) );
```

## Input

A value arrives from a form, a query string or a webhook, and what it is going to be is known before it gets there.
These make it that, and answer rubbish with the empty value for its kind -- `''`, `0`, `false` -- never an exception.
They take `mixed`, because `(string) $array` is the word "Array" and a warning.

```php
use SugarCommerce\Sanitize\Input;

Input::visible( "invoice\u{202E}txt.exe" );    // "invoicetxt.exe" -- bidi, zero-width, tag block out
Input::text( $name, 60 );                       // one line, nothing invisible, 60 characters at most
Input::multiline( $note, 2000, 50 );            // lines kept, blank runs one blank line
Input::plain( $review, 5000 );                  // multiline() with the tags (and <script>) taken out
Input::truncate( $html, 20000 );                // trimmed and capped, inside untouched
Input::key( $status );                          // sanitize_key() without WordPress
Input::digits( '+44 (0)20 7946' );              // "440207946"
Input::bool( $setting );                        // strict: "false" is false, "maybe" the default
Input::flag( $setting );                        // the same switch as the 1 or 0 a tinyint(1) column keeps
Input::int( $page, 1, 500, 1 );                 // clamped; 1e30 is 500, not a wrapped number
Input::int_or_null( $expiry_days, 1, 3650 );    // null for unset, 0 or ''
Input::limit( $_GET['per_page'] ?? null );      // 1 to 100, 30 by default
Input::one_of( $_GET['orderby'] ?? '', array( 'date', 'total' ), 'date' );
Input::one_of_int( $_GET['days'] ?? null, array( 7, 30, 90 ), 30 );
Input::url( $link, https_only: true );          // http(s) only; javascript: and data: are ''
Input::origin( 'https://Shop.example.com/x' );  // "https://shop.example.com"
Input::pasted_code( '“Order ID: 9AB 12”', 64, array( 'Order ID' ) ); // "9AB12"
Input::prefixed_id( $stripe_price, 'price' );   // "price_1A2b", or ''
Input::hex( $token, 64 );                       // a sha256, lower-cased, or ''
Input::base64url( $key, 1400 );                 // URL-safe base64 as it was, or '' -- never trimmed to fit
Input::json( $payload );                        // JSON kept byte for byte, or ''
Input::list( "a, b\nc" );                       // ['a', 'b', 'c'], duplicates gone
Input::key_list( [ 'internal', 'Hybrid' ], 100 ); // 'internal,hybrid', no key cut in half
Input::id_list( '3, 0, 7, 3' );                  // [3, 7], above zero, each once
Input::lines( $textarea );                      // one entry per line, commas kept
Input::number_list( $peaks, 0.0, 1.0, 4000, 2 );// clamped floats, or null
```

What is safe to print is WordPress's business (`esc_html()`, `wp_kses_post()`); this is about shape. An email address
is `sugarcommerce/network`'s.

Three go through WordPress's own form-field functions and then keep to a column's length, counting characters -- the
shape a value is given on its way into a database row (they need WordPress loaded):

```php
Input::text_field( $title, 255 );    // sanitize_text_field(), trimmed, 255 characters at most
Input::textarea_field( $note, 0 );   // sanitize_textarea_field(): the line breaks kept
Input::html( $message );             // wp_kses_post(): the markup a post may carry
```

## Stored values

Anything out of the options table is a string. `Cast` reads it back as what it
was meant to be:

```php
Cast::bool( 'false' );                 // false -- PHP says true
Cast::bool( 'banana' );                // false -- only a clear yes is true
Cast::int( get_option( 'limit' ), 5 );
Cast::ids( '[5,"7",0,5]' );            // [5, 7] from a JSON column
Cast::ids( '5, 7' );                   // [5, 7] from typed text
Cast::strings( $row->features, 'sanitize_text_field' );
```

`Cast::bool()` and `Input::bool()` are true only for a clear yes: true, 1, or
`"1"`, `"true"`, `"yes"`, `"y"`, `"on"` or `"t"` in any case, with space round
it. Anything else is false, `"banana"` and `2` included. The rule is
sugarcommerce/text's `Booleans::truthy()`, read there rather than copied.

| Method | Keeps | Drops |
|---|---|---|
| `Cast::array( $value )` | every entry, re-indexed | nothing (`null`, `''` and `false` are an empty list) |
| `Cast::ids( $value )` | positive whole numbers | zero, negatives (never made positive), duplicates, anything not a whole number |
| `Cast::strings( $value, $clean = null )` | trimmed, cleaned scalars | blanks, duplicates, nested arrays |

A string that opens with `[` or `{` is read as JSON. If that JSON is broken
the list is empty rather than a comma split of the brackets.

What somebody typed -- a CSV cell, a form field -- is cast to the type it is
declared as with `Cast::to()`: forgiving about how it is written, strict about
what it means. A value it cannot read is handed back untouched for the caller
to refuse, never turned into `0` or `false`; a yes/no that is neither is a
`WP_Error`. Dates are read and written in the site's timezone, and a declared
`date_format` is held to exactly (`2026-13-45` is not rolled into 2027).
sugarcommerce/imports casts every cell with it.

```php
Cast::to( '£1,299.00', 'number' );                                // 1299.0
Cast::to( '12.00', 'integer' );                                   // 12; '12.9' comes back as it was
Cast::to( 'Ys', 'boolean' );                                      // WP_Error invalid_boolean
Cast::to( '03/04/2026', 'date', [ 'date_format' => 'd/m/Y' ] );   // '2026-04-03'
Cast::to( ' gbp ', 'currency' );                                  // 'GBP'
Cast::SCALARS;                                                    // the types it knows
```

## Layout

* `src/Input.php`: what arrives in a request, with one trait per job in `src/Traits/Input/`.
* `src/Cast.php`: what comes back from the database, and a typed cell.

## Security

* Text that displays as something else is cleaned: `Input::visible()` and everything built on it take out control
  characters, bidirectional overrides and isolates, zero-width characters and the tag block, and refuse invalid UTF-8
* `Input::url()` refuses every scheme but http(s), so `javascript:` and `data:` never reach an href; `Input::origin()`
  refuses a URL with credentials in it and any host that is not plain letters, digits, dots and hyphens
* A number from a request cannot run past its bounds: `Input::int()` clamps (`1e30` is the maximum, not a wrapped
  number), `Input::limit()` caps a page size, and `Input::one_of()` is the allow-list for a column name that has to
  reach SQL
* What is safe to print is still WordPress's business: this is about shape, so escape where it is printed

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later

## License

GPL-2.0-or-later
