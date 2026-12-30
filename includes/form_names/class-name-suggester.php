<?php
/**
 * Suggests a form name from the form's own heading, button and fields.
 *
 * Fixed rules, no AI and no outside service. When the evidence is missing or points to two purposes,
 * it suggests nothing. Ported from ruleset rules-2026-12-26.v2 of the Team Server.
 *
 * @package Form_Name_Fixer
 */

namespace Form_Name_Fixer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Name_Suggester {

	/**
	 * Suggests a name.
	 *
	 * @param array $form Keys: heading, button, page_title (strings) and fields (list of label/type arrays).
	 * @return array{name:string,category:string,reason:string}
	 */
	public static function suggest( array $form ) {
		$heading = trim( (string) ( $form['heading'] ?? '' ) );
		$button  = trim( (string) ( $form['button'] ?? '' ) );
		$title   = trim( (string) ( $form['page_title'] ?? '' ) );
		$fields  = array();
		$types   = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			$types[] = strtolower( (string) ( $field['type'] ?? 'text' ) );
			$label   = trim( (string) ( $field['label'] ?? '' ) );
			if ( '' !== $label && ! preg_match( '/^(?:field(?: \d+)?|input|text|item|submit|send)$/i', $label ) ) {
				$fields[] = $label;
			}
		}

		// Only the heading and button can state a purpose. Fields support one: a "Subscribe to our
		// newsletter" checkbox does not turn a contact form into a newsletter form.
		$intent = array_values( array_filter( array( $heading, $button ), 'strlen' ) );
		$says   = static function ( $pattern ) use ( $intent ) {
			return (bool) preg_grep( $pattern, $intent );
		};
		$asks   = static function ( $pattern ) use ( $fields ) {
			return (bool) preg_grep( $pattern, $fields );
		};

		if ( ! $intent && ! $fields ) {
			return self::nothing( __( 'The form has no heading, button text or field labels to go on.', 'form-name-fixer' ) );
		}
		if ( $says( '/\b(?:cancel|cancellation|reschedule|withdraw|terminate|close\s+(?:my|your)\s+account|delete)\b/i' ) ) {
			return self::nothing( __( 'The form cancels or changes something, which the rules do not cover.', 'form-name-fixer' ) );
		}

		$has_email   = in_array( 'email', $types, true ) || $asks( '/\be-?mail\b/i' );
		$has_phone   = in_array( 'tel', $types, true ) || $asks( '/\b(?:phone|mobile|telephone|tel)\b/i' );
		$has_message = in_array( 'textarea', $types, true ) || $asks( '/\b(?:message|enquiry|inquiry|details|description|comment|issue|requirements)\b/i' );
		$has_date    = array_intersect( array( 'date', 'time', 'datetime-local' ), $types ) || $asks( '/\b(?:date|time|slot|appointment)\b/i' );

		$found = array();

		// Newsletter signup.
		$newsletter = '/\b(?:newsletter|subscribe|subscription|mailing\s+list|monthly\s+insights|inbox\s+updates)\b/i';
		if ( $says( $newsletter ) && $has_email && ! $says( '/\b(?:unsubscribe|opt[\s-]?out|email\s+preferences)\b/i' ) ) {
			$footer           = preg_match( '/footer/i', $title );
			$found['Newsletter signup'] = $footer ? 'Footer Newsletter Signup Form' : 'Newsletter Signup Form';
		}

		// Callback request.
		$is_callback = $says( '/\b(?:call\s*back|call\s+me|request\s+a\s+call|phone\s+call|call\s+you\s+back)\b/i' ) && $has_phone;
		if ( $is_callback ) {
			$found['Callback request'] = 'Callback Request Form';
		}

		// Careers. "Apply" alone is not enough: loans, grants and memberships use the same word.
		$recruit = '/\b(?:careers?|resum(?:e|é)|cv|curriculum\s+vitae|applicants?|vacanc(?:y|ies)|hiring|open\s+(?:roles?|positions?)|current\s+(?:roles|positions|openings)|job(?!\s+title)s?|join\s+our\s+team|roles?\s+applying)\b/iu';
		$local   = array_merge( $intent, $fields );
		$strong  = preg_grep( $recruit, $local );
		$on_page = preg_match( $recruit, $title ) ? array( $title ) : array();
		$weak    = preg_grep( '/\b(?:apply|application|role|position|portfolio|experience|cover\s+letter)\b/i', $local );
		$signals = array_unique( array_map( 'strtolower', array_merge( $strong, $on_page, $weak ) ) );
		if (
			count( $signals ) >= 2
			&& ( $strong || ( $on_page && $says( '/\b(?:apply|application)\b/i' ) ) )
			&& ! $says( '/\b(?:loan|mortgage|credit|grant|funding|franchise|volunteer\w*|scholarship|warranty|insurance|membership|visa|permit|licen[cs]e|admissions?|tenancy|rental)\b/i' )
			&& ! $says( '/\b(?:post|advertise|list)\s+(?:a\s+|your\s+)?(?:job|vacancy|role)|\bhire\b/i' )
		) {
			$found['Careers application'] = 'Careers Application Form';
		}

		// Quote request.
		$quote = array_filter(
			preg_grep( '/\b(?:quote|quotation|estimate|(?:request|get|receive)\s+(?:a\s+|your\s+)?(?:\w+\s+)?proposal|project\s+proposal)\b/i', $intent ),
			static function ( $text ) {
				return ! preg_match( '/\b(?:favou?rite|inspir\w+|submit\s+(?:a|your))\s+(?:\w+\s+)?quotes?\b/i', $text );
			}
		);
		if ( $quote && ( $has_message || preg_grep( '/\b(?:budget|project|scope|timeline|requirements|service|quote|estimate|message)\b/i', $local ) ) ) {
			$found['Quote request'] = 'Project Quote Request Form';
		}

		// Appointment booking. "Schedule a call" beside a callback request is the same purpose.
		$booking = array_filter(
			preg_grep( '/\b(?:appointment|book\s+(?:a|an|now|your|consultation|session|meeting)|booking|schedule\s+(?:a|an)|consultation)\b/i', $intent ),
			static function ( $text ) use ( $is_callback ) {
				return ! ( $is_callback && preg_match( '/\bcall\b/i', $text ) );
			}
		);
		if ( $booking && ( $has_date || preg_grep( '/\b(?:service|date|time|slot|preferred)\b/i', $local ) ) ) {
			$found['Appointment booking'] = preg_grep( '/consultation/i', $booking ) ? 'Consultation Booking Form' : 'Appointment Booking Form';
		}

		// Support request, but not a donation appeal or a support group.
		if (
			$has_message
			&& $says( '/\b(?:support|help\s*desk|(?:support|submit|open|create|raise|log)\s+(?:an?\s+|your\s+)?ticket|report\s+(?:an\s+)?issue|troubleshoot|technical\s+issue)\b/i' )
			&& ! $says( '/\b(?:donat\w*|fundrais\w*|pledge|charity|cause|sponsor\w*|support\s+(?:us|our|the|a|local)\b(?!\s+(?:team|desk|staff))|support\s+(?:groups?|network|circle))\b/i' )
		) {
			$found['Support request'] = 'Customer Support Form';
		}

		// Feedback.
		if ( $says( '/\b(?:feedback|survey|rate\s+your|review\s+us|satisfaction)\b/i' ) && ( $has_message || preg_grep( '/\b(?:rating|score|stars|recommend|comment|feedback|review)\b/i', $local ) ) ) {
			$found['Feedback'] = 'Customer Feedback Form';
		}

		// Registration of a person, not of a product or a newsletter address.
		if (
			$has_email && count( $fields ) >= 2
			&& $says( '/\b(?:register|registration|enroll?|enroll?ment|create\s+account|workshop|webinar|event\s+signup)\b/i' )
			&& ! $says( '/\bregist\w+\s+(?:your\s+|a\s+|my\s+)?(?:\w+\s+)?(?:product|device|warranty|purchase|vehicle|pet|domain|complaint|interest)\b/i' )
			&& ! $says( '/\bregister\s+for\s+(?:our\s+|the\s+)?newsletter\b/i' )
		) {
			$found['Registration'] = 'Registration Form';
		}

		// General enquiry. A generic button such as "Send Message" counts only when nothing more specific fits.
		$enquiry = '/\b(?:general\s+enquir(?:y|ies)|enquir(?:y|ies|e)|inquir(?:y|ies|e)|get\s+in\s+touch|contact\s+(?:us|form)|send\s+(?:us\s+)?(?:a\s+)?(?:direct\s+|quick\s+)?message)\b/i';
		if ( $says( $enquiry ) && ( $has_email || $has_message ) && ( ! $found || preg_match( $enquiry, $heading ) ) ) {
			$found['General enquiry'] = $says( '/general\s+enquir(?:y|ies)/i' ) ? 'General Enquiry Form' : 'Contact Enquiry Form';
		}

		if ( count( $found ) > 1 ) {
			/* translators: %s: list of possible purposes. */
			return self::nothing( sprintf( __( 'The form could have more than one purpose: %s.', 'form-name-fixer' ), implode( ', ', array_keys( $found ) ) ) );
		}
		if ( ! $found ) {
			return self::nothing( __( 'The form content does not clearly show its purpose.', 'form-name-fixer' ) );
		}

		$evidence = array();
		if ( '' !== $heading ) {
			/* translators: %s: heading text. */
			$evidence[] = sprintf( __( 'heading “%s”', 'form-name-fixer' ), $heading );
		}
		if ( '' !== $button ) {
			/* translators: %s: button text. */
			$evidence[] = sprintf( __( 'button “%s”', 'form-name-fixer' ), $button );
		}
		return array(
			'name'     => reset( $found ),
			'category' => (string) key( $found ),
			/* translators: 1: purpose, 2: evidence. */
			'reason'   => sprintf( __( '%1$s, based on the %2$s.', 'form-name-fixer' ), key( $found ), implode( ' ' . __( 'and', 'form-name-fixer' ) . ' ', $evidence ) ),
		);
	}

	private static function nothing( $reason ) {
		return array( 'name' => '', 'category' => '', 'reason' => $reason );
	}
}
