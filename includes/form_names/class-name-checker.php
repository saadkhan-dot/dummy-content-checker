<?php
/**
 * Decides whether a form name is a placeholder.
 *
 * @package Form_Name_Fixer
 */

namespace Form_Name_Fixer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Name_Checker {

	const PLACEHOLDERS = array(
		'form', 'new form', 'test form', 'test', 'testing', 'sample form', 'sample', 'demo form', 'demo', 'my form',
		'default form', 'contact form', 'elementor form', 'web form', 'custom form', 'untitled', 'untitled form',
		'no name', 'form name', 'placeholder', 'dummy', 'dummy form', 'temp', 'temp form', 'temporary form',
	);

	/**
	 * Explains why a name is unsuitable.
	 *
	 * @param string $name Form name.
	 * @return string Reason, or an empty string when the name is fine.
	 */
	public static function problem( $name ) {
		$clean = strtolower( trim( preg_replace( '/\s+/u', ' ', (string) $name ) ) );
		if ( '' === $clean ) {
			return __( 'The form has no name.', 'form-name-fixer' );
		}

		// "Copy of Form 1" and "New Form (Copy)" are judged by the name that was copied.
		$clean = preg_replace( '/^(?:copy of\s+)+/', '', $clean );
		$clean = trim( preg_replace( '/(?:\s*\(copy(?:\s+\d+)?\)|\s+copy(?:\s+\d+)?)$/', '', $clean ) );

		if ( in_array( $clean, self::PLACEHOLDERS, true ) ) {
			return __( 'This is a placeholder name.', 'form-name-fixer' );
		}

		$words = '(?:new|test|testing|sample|demo|my|default|contact|elementor|web|custom|untitled|dummy|temp|form|name)';
		if ( preg_match( '/^' . $words . '(?:[\s_-]+' . $words . ')*[\s_#:.-]*\d+(?:[\s_#:.-]*\d+)*$/', $clean ) ) {
			return __( 'This is a placeholder name with a number.', 'form-name-fixer' );
		}
		if ( preg_match( '/^[\d\s_#.-]+$/', $clean ) || preg_match( '/^form[-_](?=[a-f]*\d)[a-f0-9]{5,}$/', $clean ) ) {
			return __( 'This is a number or an automatic ID.', 'form-name-fixer' );
		}
		return '';
	}
}
