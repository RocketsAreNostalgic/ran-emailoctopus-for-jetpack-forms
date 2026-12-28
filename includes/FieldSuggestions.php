<?php
/**
 * Starting choices for the field menus of a new profile.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace RAN\EmailOctopusForJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guesses which form fields go where, for an administrator to check.
 *
 * A guess only sets what a menu shows at first. It's never saved or used by itself, and anything
 * uncertain is left for the administrator to choose.
 */
final class FieldSuggestions {
	/**
	 * Labels of name fields that hold only part of a name, so they can't be split.
	 *
	 * @var array<int,string>
	 */
	private const PART_NAMES = array( 'firstname', 'lastname', 'givenname', 'familyname', 'forename', 'surname' );

	/**
	 * Suggest a choice for each menu that has one clear answer.
	 *
	 * A box is only ever suggested if people are free to leave it empty on every form, because
	 * EmailOctopusFieldMapper offers no other kind.
	 *
	 * @param array<int,int>                                        $form_ids Saved form IDs.
	 * @param array<int,array{tag:string,type:string,label:string}> $custom_fields Fields in the EmailOctopus list, without the email address.
	 * @return array{email_source:string,consent_source:string,field_map:array<int|string,array{source:string,transform:string}>} Values for the menus, in the format a profile uses. Empty where there is no clear answer.
	 */
	public static function get( array $form_ids, array $custom_fields ): array {
		$emails    = EmailOctopusFieldMapper::get_email_source_fields( $form_ids );
		$boxes     = EmailOctopusFieldMapper::get_newsletter_source_fields( $form_ids );
		$fields    = EmailOctopusFieldMapper::get_source_fields( $form_ids );
		$names     = array_values( array_filter( $fields, static fn( $field ) => 'name' === $field['type'] ) );
		$full_name = 1 === count( $names ) && ! in_array( self::simplify( $names[0]['label'] ), self::PART_NAMES, true ) ? $names[0]['key'] : '';
		$field_map = array();

		foreach ( $custom_fields as $custom_field ) {
			$wanted  = array_filter( array( self::simplify( $custom_field['tag'] ), self::simplify( $custom_field['label'] ) ) );
			$matches = array_values( array_filter( $fields, static fn( $field ) => in_array( self::simplify( $field['label'] ), $wanted, true ) ) );

			if ( 1 === count( $matches ) ) {
				$field_map[ $custom_field['tag'] ] = array(
					'source'    => $matches[0]['key'],
					'transform' => 'as_is',
				);
			} elseif ( array() === $matches && '' !== $full_name && array() !== array_intersect( array( 'firstname', 'lastname' ), $wanted ) ) {
				$field_map[ $custom_field['tag'] ] = array(
					'source'    => $full_name,
					'transform' => in_array( 'firstname', $wanted, true ) ? 'first_word' : 'remaining_words',
				);
			}
		}

		return array(
			'email_source'   => 1 === count( $emails ) ? $emails[0]['key'] : '',
			'consent_source' => 1 === count( $boxes ) ? $boxes[0]['key'] : '',
			'field_map'      => $field_map,
		);
	}

	/**
	 * Reduce a label to its letters and digits, so that case, spaces and punctuation don't matter.
	 *
	 * @param string $label Label or tag.
	 * @return string Letters and digits, which may be in any alphabet.
	 */
	private static function simplify( string $label ): string {
		return strtolower( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', '', html_entity_decode( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}
}
