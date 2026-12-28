<?php
/**
 * EmailOctopus field mapping helpers.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace RAN\EmailOctopusForJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps submitted Jetpack form fields to EmailOctopus list fields.
 */
final class EmailOctopusFieldMapper {
	/**
	 * Jetpack field types that can represent a newsletter opt-in.
	 *
	 * @var array<int,string>
	 */
	const NEWSLETTER_SOURCE_FIELD_TYPES = array( 'checkbox', 'consent' );

	/**
	 * Jetpack field types that can supply EmailOctopus email_address.
	 *
	 * @var array<int,string>
	 */
	const EMAIL_SOURCE_FIELD_TYPES = array( 'email' );

	/**
	 * Jetpack field types whose answers are files or pictures, which EmailOctopus can't use.
	 *
	 * @var array<int,string>
	 */
	const UNSENDABLE_FIELD_TYPES = array( 'file', 'image-select' );

	/**
	 * Start of the key given to a label with letters from another alphabet, or with no letters or digits.
	 */
	const HASHED_KEY_PREFIX = 'label_';

	/**
	 * Get the ways a submitted value can be changed before it's sent.
	 *
	 * @return array<string,string> Translated labels keyed by transform.
	 */
	public static function get_transform_options(): array {
		return array(
			'as_is'           => __( 'The whole answer', 'ran-emailoctopus-for-jetpack-forms' ),
			'first_word'      => __( 'First word only', 'ran-emailoctopus-for-jetpack-forms' ),
			'remaining_words' => __( 'Everything after the first word', 'ran-emailoctopus-for-jetpack-forms' ),
			'lowercase'       => __( 'The whole answer, in lowercase', 'ran-emailoctopus-for-jetpack-forms' ),
		);
	}

	/**
	 * Get the fields that have the same key and type on every valid form, for the mapping menus.
	 *
	 * A key that two fields on one form share is left out, because it can't say which is meant.
	 * So are file and image choice fields, because build_fields_payload() sends nothing for them.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,refusal:string,ambiguous:string}> Fields.
	 */
	public static function get_source_fields( $form_ids ): array {
		return self::get_compatible_source_fields( $form_ids, static fn( $field ) => ! in_array( $field['type'], self::UNSENDABLE_FIELD_TYPES, true ), false );
	}

	/**
	 * List the fields found on each selected form.
	 *
	 * A form that is unavailable or invalid keeps its place with no fields, so the health
	 * check can still name it.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return array<int,list<array{key:string,label:string,type:string,refusal:string,ambiguous:string}>> Fields keyed by form ID.
	 */
	public static function get_source_field_matrix( $form_ids ): array {
		$form_ids = Settings::normalize_form_ids( $form_ids );
		$matrix   = array();

		foreach ( $form_ids as $form_id ) {
			$matrix[ $form_id ] = self::get_source_fields_for_saved_form( $form_id );
		}

		return $matrix;
	}

	/**
	 * Get the fields on one saved Jetpack form.
	 *
	 * `ambiguous` is `1` if two fields on the form have the same key, otherwise `0`. `refusal`
	 * is the result of get_consent_refusal().
	 *
	 * @param int $form_id Saved Jetpack form ID.
	 * @return list<array{key:string,label:string,type:string,refusal:string,ambiguous:string}> Fields, or none if the form isn't published or valid.
	 */
	private static function get_source_fields_for_saved_form( int $form_id ): array {
		return array() !== Settings::get_usable_form_ids( array( $form_id ) ) ? self::get_source_fields_from_content( (string) get_post_field( 'post_content', $form_id, 'raw' ) ) : array();
	}

	/**
	 * Get the consent fields that every valid form has in common.
	 *
	 * A checkbox on one form matches a consent field on another if they have the same key.
	 * Boxes that can't record a free choice are left out, as get_consent_refusal() explains.
	 * Radio and select fields need an affirmative option to be configured separately, so
	 * they are not supported.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,refusal:string,ambiguous:string}> Checkbox and consent fields.
	 */
	public static function get_newsletter_source_fields( $form_ids ): array {
		return self::get_compatible_source_fields( $form_ids, array( __CLASS__, 'is_supported_newsletter_source_field' ), true );
	}

	/**
	 * Get the email fields that every valid form has in common.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,refusal:string,ambiguous:string}> Email fields.
	 */
	public static function get_email_source_fields( $form_ids ): array {
		return self::get_compatible_source_fields( $form_ids, array( __CLASS__, 'is_supported_email_source_field' ), false );
	}

	/**
	 * Whether a field can record consent: a box with a key of its own that people are free to tick.
	 *
	 * @param array<string,string> $field Field found on a form.
	 * @return bool True if it can be used.
	 */
	public static function is_supported_newsletter_source_field( $field ): bool {
		return empty( $field['ambiguous'] ) && empty( $field['refusal'] ) && in_array( (string) ( $field['type'] ?? '' ), self::NEWSLETTER_SOURCE_FIELD_TYPES, true );
	}

	/**
	 * Decide whether ticking a box would be a free choice, from how it's set up in Jetpack.
	 *
	 * Every place that offers, checks or acts on a consent field relies on this answer. A
	 * consent field is only a box when its type is exactly `explicit`. Jetpack treats anything
	 * else as implicit, and WordPress leaves the type out of the saved block when it is.
	 *
	 * @param string              $type Jetpack field type.
	 * @param array<string,mixed> $attributes Attributes saved on the field's block. The label or option inside it never says if it's ticked or required.
	 * @return string `implicit`, `required` or `preticked`, or an empty string if the box can be used or isn't one.
	 */
	public static function get_consent_refusal( string $type, array $attributes ): string {
		if ( ! in_array( $type, self::NEWSLETTER_SOURCE_FIELD_TYPES, true ) ) {
			return '';
		}

		// Jetpack ignores the case of these names, so a block can hold one of them twice. Every copy counts.
		$get      = static fn( string ...$names ) => array_filter( $attributes, static fn( $name ) => in_array( strtolower( (string) $name ), $names, true ), ARRAY_FILTER_USE_KEY );
		$consents = $get( 'consenttype' );

		if ( 'consent' === $type && ( array() === $consents || array() !== array_filter( $consents, static fn( $value ) => 'explicit' !== $value ) ) ) {
			return 'implicit';
		}

		if ( array() !== array_filter( $get( 'required' ) ) ) {
			return 'required';
		}

		// Jetpack never ticks a consent field in advance, but any value ticks a checkbox.
		if ( 'checkbox' === $type && array() !== array_filter( $get( 'default', 'defaultvalue' ) ) ) {
			return 'preticked';
		}

		return '';
	}

	/**
	 * Explain why a box can't be used, in the words Jetpack uses for its settings.
	 *
	 * @param string $label Box's label.
	 * @param string $refusal Result of get_consent_refusal().
	 * @return string Translated explanation, or an empty string if the box can be used.
	 */
	public static function describe_consent_refusal( string $label, string $refusal ): string {
		$messages = array(
			/* translators: %s: label of a consent field. */
			'implicit'  => __( '“%s” can\'t be used because it has no box to tick. In the form, set its “Permission to email” to “Add a privacy checkbox”, or add a checkbox instead.', 'ran-emailoctopus-for-jetpack-forms' ),
			/* translators: %s: label of a checkbox. */
			'required'  => __( '“%s” can\'t be used because it\'s required. Make it optional in the form, or add another checkbox.', 'ran-emailoctopus-for-jetpack-forms' ),
			/* translators: %s: label of a checkbox. */
			'preticked' => __( '“%s” can\'t be used because it\'s already ticked. Turn off “Checked by default” in the form, or add another checkbox.', 'ran-emailoctopus-for-jetpack-forms' ),
		);

		return isset( $messages[ $refusal ] ) ? sprintf( $messages[ $refusal ], $label ) : '';
	}

	/**
	 * Whether a field can supply the address to sign up: an email field with a key of its own.
	 *
	 * @param array<string,string> $field Field found on a form.
	 * @return bool True if it can be used.
	 */
	public static function is_supported_email_source_field( $field ): bool {
		return empty( $field['ambiguous'] ) && in_array( (string) ( $field['type'] ?? '' ), self::EMAIL_SOURCE_FIELD_TYPES, true );
	}

	/**
	 * Get the label of a form field, for showing a saved choice.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @param string         $source Key of the field.
	 * @return string Label on the first form that has the field. If none does, a description of the key.
	 */
	public static function get_source_label( $form_ids, string $source ): string {
		foreach ( self::get_source_field_matrix( $form_ids ) as $fields ) {
			foreach ( $fields as $field ) {
				if ( $source === $field['key'] ) {
					return $field['label'];
				}
			}
		}

		return self::describe_missing_source( $source );
	}

	/**
	 * Name a saved field that isn't on a form any more, from its key.
	 *
	 * @param string $source Key of the field.
	 * @return string The key in words, or a translated description if the key is a hash.
	 */
	private static function describe_missing_source( string $source ): string {
		return self::is_hashed_key( $source ) ? __( 'renamed or removed field', 'ran-emailoctopus-for-jetpack-forms' ) : str_replace( '_', ' ', $source );
	}

	/**
	 * Whether a key is a hash, which says nothing about the label it came from.
	 *
	 * @param string $source Key of a field.
	 * @return bool True for a key that normalize_source_key() made as a hash.
	 */
	public static function is_hashed_key( string $source ): bool {
		return 1 === preg_match( '/^' . self::HASHED_KEY_PREFIX . '[0-9a-f]{12}$/', $source );
	}

	/**
	 * Find the fields a profile uses that each form can't supply.
	 *
	 * This looks only at the fields, so it also works before the profile has a success page.
	 *
	 * @param array<int,int>      $form_ids Saved form IDs.
	 * @param array<string,mixed> $configuration Effective profile settings.
	 * @return array<int,list<array{kind:string,tag:string,source:string,label:string,reason:string,expected_type:string,actual_type:string}>> Failures keyed by form ID.
	 */
	public static function get_source_failures( $form_ids, $configuration ): array {
		$form_ids      = Settings::normalize_form_ids( $form_ids );
		$configuration = is_array( $configuration ) ? $configuration : array();
		$matrix        = self::get_source_field_matrix( $form_ids );
		$email_source  = self::normalize_source_key( (string) ( $configuration['emailoctopus_email_source'] ?? '' ) );
		$newsletter    = self::normalize_source_key( (string) ( $configuration['newsletter_source'] ?? '' ) );
		$field_map     = is_array( $configuration['emailoctopus_field_map'] ?? null ) ? $configuration['emailoctopus_field_map'] : array();
		$custom_types  = self::get_expected_custom_source_types( $matrix, $field_map );
		$results       = array();

		foreach ( $form_ids as $form_id ) {
			$failures = array(
				self::get_source_failure( $matrix[ $form_id ], 'email', '', $email_source, self::EMAIL_SOURCE_FIELD_TYPES, '' ),
				self::get_source_failure( $matrix[ $form_id ], 'newsletter', '', $newsletter, self::NEWSLETTER_SOURCE_FIELD_TYPES, '' ),
			);

			foreach ( $field_map as $tag => $mapping ) {
				$source = is_array( $mapping ) ? self::normalize_source_key( (string) ( $mapping['source'] ?? '' ) ) : '';

				if ( '' !== $source ) {
					$failures[] = self::get_source_failure( $matrix[ $form_id ], 'custom', sanitize_text_field( (string) $tag ), $source, array(), $custom_types[ $source ] ?? '' );
				}
			}

			$results[ $form_id ] = array_values( array_filter( $failures ) );
		}

		return $results;
	}

	/**
	 * Check, form by form, that every field a profile uses is there and has the right type.
	 *
	 * One form that fails can't send signups, but the profile's other forms still can.
	 *
	 * @param array<int,int>      $form_ids Saved form IDs.
	 * @param array<string,mixed> $configuration Effective profile settings.
	 * @return array<int,array{eligible:bool,routing_reason:string,reasons:list<string>,source_failures:list<array{kind:string,tag:string,source:string,label:string,reason:string,expected_type:string,actual_type:string}>}> Results keyed by form ID.
	 */
	public static function get_subscription_compatibility( $form_ids, $configuration ): array {
		$routing  = array();
		$results  = array();
		$prefixes = array(
			'email'      => 'email_source_',
			'newsletter' => 'newsletter_source_',
			'custom'     => 'custom_source_',
		);

		foreach ( Settings::normalize_form_ids( $form_ids ) as $form_id ) {
			$routing[ $form_id ] = IntegrationResolver::get_target_form_reason( $form_id );
		}

		$failures = self::get_source_failures( array_keys( $routing, '', true ), $configuration );

		foreach ( $routing as $form_id => $routing_reason ) {
			$source_failures = $failures[ $form_id ] ?? array();
			$reasons         = '' !== $routing_reason ? array( 'routing_ineligible' ) : array();

			foreach ( $source_failures as $failure ) {
				$reasons[] = $prefixes[ $failure['kind'] ] . ( in_array( $failure['reason'], array( 'missing', 'type_mismatch' ), true ) ? $failure['reason'] : 'invalid' );
			}

			$results[ $form_id ] = array(
				'eligible'        => array() === $reasons,
				'routing_reason'  => $routing_reason,
				'reasons'         => array_values( array_unique( $reasons ) ),
				'source_failures' => $source_failures,
			);
		}

		return $results;
	}

	/**
	 * Get a list's custom fields, leaving out the email address, which has its own setting.
	 *
	 * @param array<mixed> $emailoctopus_list List as returned by EmailOctopus.
	 * @return list<array{tag:string,type:string,label:string}> Custom fields.
	 */
	public static function get_custom_fields( $emailoctopus_list ): array {
		$fields = isset( $emailoctopus_list['fields'] ) && is_array( $emailoctopus_list['fields'] ) ? $emailoctopus_list['fields'] : array();
		$custom = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$tag = sanitize_text_field( (string) ( $field['tag'] ?? '' ) );

			if ( '' === $tag || 'emailaddress' === strtolower( $tag ) ) {
				continue;
			}

			$custom[] = array(
				'tag'   => $tag,
				'type'  => sanitize_text_field( (string) ( $field['type'] ?? '' ) ),
				'label' => sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
			);
		}

		return $custom;
	}

	/**
	 * Build the custom fields to send with a signup.
	 *
	 * Fields the administrator didn't match, and values that end up empty, are left out.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param array<int|string,mixed> $field_map Profile's field mapping, keyed by EmailOctopus tag.
	 * @return array<int|string,list<string>> Values keyed by EmailOctopus tag. Only a field with several choices has more than one.
	 */
	public static function build_fields_payload( $all_values, $field_map ): array {
		$field_map = is_array( $field_map ) ? $field_map : array();
		$payload   = array();

		foreach ( $field_map as $tag => $mapping ) {
			$source = self::normalize_source_key( (string) ( $mapping['source'] ?? '' ) );

			if ( '' === $source ) {
				continue;
			}

			$transform = (string) ( $mapping['transform'] ?? 'as_is' );
			$submitted = (array) self::get_submitted_value_raw( $all_values, $source );
			$values    = array();

			// Jetpack describes an upload or image choice in named parts. Answers people can read are a plain list.
			if ( array_values( $submitted ) !== $submitted ) {
				continue;
			}

			foreach ( $submitted as $value ) {
				$value = is_scalar( $value ) ? self::transform_value( sanitize_text_field( (string) $value ), $transform ) : '';

				if ( '' !== $value ) {
					$values[] = $value;
				}
			}

			if ( array() !== $values ) {
				$payload[ $tag ] = $values;
			}
		}

		return $payload;
	}

	/**
	 * Convert values to the types the list's fields expect, leaving out any that don't fit.
	 *
	 * EmailOctopus refuses the whole signup if one value has the wrong type, so a bad value
	 * is dropped to keep the person.
	 *
	 * @param array<int|string,list<string>> $values Submitted values keyed by EmailOctopus tag.
	 * @param array<mixed>                   $emailoctopus_list List as returned by EmailOctopus.
	 * @return array<string,string|int|list<string>> Values EmailOctopus can accept.
	 */
	public static function match_list_fields( array $values, array $emailoctopus_list ): array {
		$matched = array();

		foreach ( is_array( $emailoctopus_list['fields'] ?? null ) ? $emailoctopus_list['fields'] : array() as $field ) {
			$tag = is_array( $field ) && is_string( $field['tag'] ?? null ) ? $field['tag'] : '';

			if ( ! isset( $values[ $tag ] ) ) {
				continue;
			}

			$converted = self::convert_values( $values[ $tag ], $field );

			if ( null !== $converted ) {
				$matched[ $tag ] = $converted;
			}
		}

		return $matched;
	}

	/**
	 * Convert a field's values to the type EmailOctopus expects.
	 *
	 * @param array<int,string> $values Submitted values, with at least one.
	 * @param array<mixed>      $field Field as described by EmailOctopus.
	 * @return string|int|list<string>|null Converted value, or null if it doesn't fit.
	 */
	private static function convert_values( array $values, array $field ): string|int|array|null {
		$value = $values[0];

		switch ( $field['type'] ?? '' ) {
			case 'number':
				return 1 === preg_match( '/^[+-]?\d{1,18}$/D', $value ) ? (int) $value : null;

			case 'date':
				$is_date = 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $date ) && checkdate( (int) $date[2], (int) $date[3], (int) $date[1] );
				return $is_date ? $value : null;

			case 'choice_single':
			case 'choice_multiple':
				// Jetpack encodes some characters in the answer, such as < and >.
				$choices = array_values( array_intersect( (array) ( $field['choices'] ?? array() ), array_map( array( self::class, 'decode_label' ), $values ) ) );

				if ( array() === $choices ) {
					return null;
				}

				return 'choice_single' === $field['type'] ? $choices[0] : $choices;

			default:
				return implode( ', ', $values );
		}
	}

	/**
	 * Get the address the visitor submitted in the chosen email field.
	 *
	 * No other field is ever tried, so an address given for another reason isn't signed up.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param string                  $email_source Key of the profile's email field.
	 * @return string Email address, or an empty string if it's missing or invalid.
	 */
	public static function get_email_address( $all_values, $email_source ) {
		$email_source = self::normalize_source_key( $email_source );

		if ( '' === $email_source ) {
			return '';
		}

		$email = sanitize_email( self::get_submitted_value( $all_values, $email_source ) );

		return is_email( $email ) ? $email : '';
	}

	/**
	 * Whether the visitor ticked the configured checkbox or consent field, as a free choice.
	 *
	 * Jetpack submits its translation of "Yes" for a ticked box and nothing for an
	 * unticked one, so the answer can be in any language. That is only safe for these
	 * field types: a "No" typed or chosen in another field must never count. The source
	 * must therefore match exactly one field on the form that was sent, and that field must
	 * be one the settings would accept. Jetpack numbers the answers. The values it adds itself,
	 * such as `email_marketing_consent`, have no number, so a field with the same label still works.
	 *
	 * @param array<int|string,mixed>               $all_values Submitted Jetpack values.
	 * @param array<int|string,array<string,mixed>> $fields Jetpack's settings for each field on the form that was sent.
	 * @param string                                $source Key of the profile's consent field.
	 * @return bool True only for a ticked box. Anything uncertain counts as no.
	 */
	public static function has_submitted_consent( $all_values, $fields, $source ): bool {
		$source  = self::normalize_source_key( $source );
		$boxes   = array_values( array_filter( $fields, static fn( $field ) => self::is_source_label( (string) ( $field['label'] ?? '' ), $source ) ) );
		$answers = array_values( array_filter( $all_values, static fn( $key ) => self::is_submitted_field( $key, $source ), ARRAY_FILTER_USE_KEY ) );
		$type    = (string) ( $boxes[0]['type'] ?? '' );

		if ( 1 !== count( $boxes ) || 1 !== count( $answers ) || ! in_array( $type, self::NEWSLETTER_SOURCE_FIELD_TYPES, true ) || '' !== self::get_consent_refusal( $type, $boxes[0] ) ) {
			return false;
		}

		$value = $answers[0];

		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		return ! in_array( strtolower( trim( (string) $value ) ), array( '', '0', 'no', 'false', 'off' ), true );
	}

	/**
	 * Turn a label or key into the plain form used to compare them.
	 *
	 * Only the letters a to z and digits are kept. A label with letters from another alphabet
	 * gets a short hash of all its letters instead. Otherwise, two boxes that share only the
	 * word "e-mail" would count as the same one, and a tick in either could sign people up.
	 *
	 * @param string $value Label or key. A key stays as it is.
	 * @return string Lowercase key with underscores, or an empty string if there was nothing in the label.
	 */
	public static function normalize_source_key( $value ): string {
		$value = trim( $value );
		$key   = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( $value ) ), '_' );

		if ( '' === $value || ( '' !== $key && 1 !== preg_match( '/(?!\p{Latin})\p{L}/u', $value ) ) ) {
			return $key;
		}

		// Spaces and punctuation don't count here either, unless the label has nothing else.
		$letters = trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', '_', $value ), '_' );

		return self::HASHED_KEY_PREFIX . substr( md5( '' !== $letters ? $letters : $value ), 0, 12 );
	}

	/**
	 * Find the fields that every valid selected form has in common.
	 *
	 * Forms that aren't published or valid are ignored.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @param callable|null  $is_supported Says whether a field can be used. Null accepts any.
	 * @param bool           $type_family Whether a field may have different supported types on different forms.
	 * @return list<array{key:string,label:string,type:string,refusal:string,ambiguous:string}> Fields, described as they are on the first form.
	 */
	private static function get_compatible_source_fields( $form_ids, ?callable $is_supported, bool $type_family ): array {
		$form_ids = Settings::get_usable_form_ids( $form_ids );

		if ( empty( $form_ids ) ) {
			return array();
		}

		$matrix     = self::get_source_field_matrix( $form_ids );
		$candidates = self::index_unambiguous_fields( $matrix[ $form_ids[0] ] );

		foreach ( $candidates as $key => $field ) {
			if ( null !== $is_supported && ! $is_supported( $field ) ) {
				unset( $candidates[ $key ] );
			}
		}

		foreach ( array_slice( $form_ids, 1 ) as $form_id ) {
			$fields = self::index_unambiguous_fields( $matrix[ $form_id ] );

			foreach ( $candidates as $key => $candidate ) {
				if ( ! isset( $fields[ $key ] ) || ( null !== $is_supported && ! $is_supported( $fields[ $key ] ) ) ) {
					unset( $candidates[ $key ] );
					continue;
				}

				if ( ! $type_family && ( $candidate['type'] ?? '' ) !== ( $fields[ $key ]['type'] ?? '' ) ) {
					unset( $candidates[ $key ] );
				}
			}
		}

		return array_values( $candidates );
	}

	/**
	 * Key a form's fields for lookup, leaving out any key that two fields share.
	 *
	 * @param array<int,array<string,string>> $fields Fields found on a form.
	 * @return array<int|string,array<string,string>> Fields by key.
	 */
	private static function index_unambiguous_fields( array $fields ): array {
		$indexed = array();

		foreach ( $fields as $field ) {
			$key = (string) ( $field['key'] ?? '' );

			if ( '' !== $key && empty( $field['ambiguous'] ) ) {
				$indexed[ $key ] = $field;
			}
		}

		return $indexed;
	}

	/**
	 * Decide which type each mapped field should have on all of a profile's forms.
	 *
	 * The first form that has the field sets its type. A later form that uses the
	 * same key for another type of field is then the one reported.
	 *
	 * @param array<int,list<array<string,string>>> $matrix Fields keyed by form ID, in ascending order.
	 * @param array<int|string,mixed>               $field_map Profile's field mapping.
	 * @return array<int|string,string> Field types by key.
	 */
	private static function get_expected_custom_source_types( array $matrix, array $field_map ): array {
		$expected = array();

		foreach ( $field_map as $mapping ) {
			if ( ! is_array( $mapping ) ) {
				continue;
			}

			$source = self::normalize_source_key( (string) ( $mapping['source'] ?? '' ) );

			if ( '' === $source || isset( $expected[ $source ] ) ) {
				continue;
			}

			foreach ( $matrix as $form_fields ) {
				$fields = self::index_unambiguous_fields( $form_fields );

				if ( isset( $fields[ $source ] ) ) {
					$expected[ $source ] = (string) ( $fields[ $source ]['type'] ?? '' );
					break;
				}
			}
		}

		return $expected;
	}

	/**
	 * Explain why a form can't supply one of the fields a profile uses.
	 *
	 * @param list<array<string,string>> $fields Fields found on the form.
	 * @param string                     $kind What the field is for: `email`, `newsletter` or `custom`.
	 * @param string                     $tag EmailOctopus tag for a custom field, otherwise empty.
	 * @param string                     $source Key of the field to look for.
	 * @param array<int,string>          $allowed_types Field types to accept. Empty accepts any.
	 * @param string                     $expected_type Type the field must have, or empty to skip that check.
	 * @return array{kind:string,tag:string,source:string,label:string,reason:string,expected_type:string,actual_type:string}|null Failure, or null if the field can be used.
	 */
	private static function get_source_failure( array $fields, string $kind, $tag, string $source, array $allowed_types, string $expected_type ): ?array {
		$indexed        = array();
		$expected_label = '' !== $expected_type ? $expected_type : implode( '|', $allowed_types );

		foreach ( $fields as $field ) {
			$key = (string) ( $field['key'] ?? '' );

			if ( '' !== $key ) {
				$indexed[ $key ] = $field;
			}
		}

		if ( '' === $source || ! isset( $indexed[ $source ] ) ) {
			$reason      = 'missing';
			$actual_type = '';
		} else {
			$field       = $indexed[ $source ];
			$actual_type = (string) ( $field['type'] ?? '' );

			if ( ! empty( $field['ambiguous'] ) ) {
				$reason = 'ambiguous';
			} elseif ( ! empty( $allowed_types ) && ! in_array( $actual_type, $allowed_types, true ) ) {
				$reason = 'wrong_type';
			} elseif ( '' !== $expected_type && $actual_type !== $expected_type ) {
				$reason = 'type_mismatch';
			} elseif ( 'newsletter' === $kind && ! empty( $field['refusal'] ) ) {
				$reason = $field['refusal'];
			} else {
				return null;
			}
		}

		return array(
			'kind'          => $kind,
			'tag'           => $tag,
			'source'        => $source,
			'label'         => $indexed[ $source ]['label'] ?? self::describe_missing_source( $source ),
			'reason'        => $reason,
			'expected_type' => $expected_label,
			'actual_type'   => $actual_type,
		);
	}

	/**
	 * Find the Jetpack fields in a saved form's content.
	 *
	 * @param string $content Serialized block content.
	 * @return list<array{key:string,label:string,type:string,refusal:string,ambiguous:string}> Fields in the order they appear.
	 */
	private static function get_source_fields_from_content( string $content ): array {
		$fields = array();

		if ( '' === $content ) {
			return $fields;
		}

		foreach ( parse_blocks( $content ) as $block ) {
			self::collect_source_fields( $block, $fields );
		}

		return array_values( $fields );
	}

	/**
	 * Add the fields in a block, and in the blocks inside it, to the ones found so far.
	 *
	 * A field without a label is skipped, so it can't be chosen in the settings.
	 *
	 * @param array<string,mixed>                                                                          $block Parsed block data.
	 * @param array<int|string,array{key:string,label:string,type:string,refusal:string,ambiguous:string}> $fields Fields found so far, by key.
	 * @return void
	 */
	private static function collect_source_fields( $block, array &$fields ): void {
		$block_name = (string) ( $block['blockName'] ?? '' );

		if ( 0 === strpos( $block_name, 'jetpack/field-' ) ) {
			$label = self::get_field_label( $block );
			$type  = str_replace( 'jetpack/field-', '', $block_name );
			$key   = self::normalize_label( self::clean_saved_label( $label ) );

			if ( '' !== $key ) {
				if ( isset( $fields[ $key ] ) ) {
					$fields[ $key ]['ambiguous'] = '1';
				} else {
					$fields[ $key ] = array(
						'key'       => $key,
						'label'     => $label,
						'type'      => $type,
						'refusal'   => self::get_consent_refusal( $type, (array) ( $block['attrs'] ?? array() ) ),
						'ambiguous' => '0',
					);
				}
			}
		}

		if ( empty( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
			return;
		}

		foreach ( $block['innerBlocks'] as $inner_block ) {
			self::collect_source_fields( $inner_block, $fields );
		}
	}

	/**
	 * Get the label a visitor sees on a Jetpack field.
	 *
	 * @param array<string,mixed> $block Field block.
	 * @return string Label, or an empty string if there isn't one in the block.
	 */
	private static function get_field_label( $block ) {
		return self::find_nested_label( $block );
	}

	/**
	 * Find the first label in a block or the blocks inside it.
	 *
	 * A checkbox keeps its label in an option block, and other fields use a label block.
	 *
	 * @param array<string,mixed> $block Parsed block data.
	 * @return string Label, or an empty string if there isn't one.
	 */
	private static function find_nested_label( $block ) {
		if ( in_array( (string) ( $block['blockName'] ?? '' ), array( 'jetpack/label', 'jetpack/option' ), true ) ) {
			$label = sanitize_text_field( (string) ( $block['attrs']['label'] ?? '' ) );

			if ( '' !== $label ) {
				return $label;
			}
		}

		if ( empty( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
			return '';
		}

		foreach ( $block['innerBlocks'] as $inner_block ) {
			$label = self::find_nested_label( $inner_block );

			if ( '' !== $label ) {
				return $label;
			}
		}

		return '';
	}

	/**
	 * Get what the visitor entered in one field, as clean text.
	 *
	 * If the field has several values, only the first is used.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param string                  $source Key of the field.
	 * @return string Value, or an empty string if it wasn't submitted.
	 */
	private static function get_submitted_value( $all_values, string $source ) {
		$value = self::get_submitted_value_raw( $all_values, $source );

		if ( null === $value ) {
			return '';
		}

		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Find the first submitted value whose key matches a field.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param string                  $source Key of the field.
	 * @return mixed Value as submitted, or null if there isn't one.
	 */
	private static function get_submitted_value_raw( $all_values, string $source ): mixed {
		foreach ( $all_values as $key => $value ) {
			if ( self::is_submitted_field( $key, $source ) ) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * Whether a submitted key belongs to a field on the form.
	 *
	 * Jetpack numbers those, as in `2_Consent`. It also adds keys of its own, such as
	 * `entry_title`, which aren't numbered.
	 *
	 * @param int|string $key Submitted key.
	 * @param string     $source Key of the field.
	 * @return bool True if the key is numbered and matches the field.
	 */
	private static function is_submitted_field( int|string $key, string $source ): bool {
		return 1 === preg_match( '/^\d+_/', (string) $key ) && self::normalize_submitted_key( $key ) === $source;
	}

	/**
	 * Normalize a submitted key, without the position Jetpack puts before the label.
	 *
	 * It's cleaned like the labels in the settings, which lose some characters, such as `%50`.
	 *
	 * @param int|string $key Submitted key, such as `2_Consent`.
	 * @return string Key as used in profile settings.
	 */
	private static function normalize_submitted_key( int|string $key ): string {
		return self::normalize_label( sanitize_text_field( (string) preg_replace( '/^\d+_/', '', (string) $key ) ) );
	}

	/**
	 * Whether a label on a rendered form belongs to the field a profile uses.
	 *
	 * HTML is removed first, as it is when the settings read the saved form.
	 *
	 * @param string $label Field label.
	 * @param string $source Key of the profile's field.
	 * @return bool True if they're the same field.
	 */
	public static function is_source_label( string $label, string $source ): bool {
		return '' !== $source && self::normalize_label( sanitize_text_field( $label ) ) === self::normalize_source_key( $source );
	}

	/**
	 * Turn a field label into the key used in profile settings.
	 *
	 * Jetpack and WordPress encode some characters in labels, such as commas and
	 * ampersands, differently in the saved form and the submission.
	 *
	 * @param string $label Field label.
	 * @return string Key as used in profile settings.
	 */
	private static function normalize_label( $label ): string {
		return self::normalize_source_key( self::decode_label( $label ) );
	}

	/**
	 * Remove what Jetpack removes from a saved label before it submits the field.
	 *
	 * Jetpack decodes the label once, then WordPress drops whatever looks like an HTML tag. That
	 * can be text people see, such as the address in `Mail from <news@example.com>`.
	 *
	 * @param string $label Label from the saved form.
	 * @return string Label as Jetpack submits it, apart from HTML entities.
	 */
	private static function clean_saved_label( string $label ): string {
		return wp_strip_all_tags( wp_kses_post( htmlspecialchars_decode( $label, ENT_QUOTES ) ) );
	}

	/**
	 * Decode the HTML entities in a label, so that both copies of it compare as equal.
	 *
	 * @param string $label Field label.
	 * @return string Decoded label.
	 */
	private static function decode_label( $label ): string {
		return html_entity_decode( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Change a value in the way the administrator chose, such as keeping only the first word.
	 *
	 * @param string $value Submitted value.
	 * @param string $transform Transform key. An unknown one only trims the value.
	 * @return string Value to send, or an empty string if nothing is left.
	 */
	private static function transform_value( $value, string $transform ): string {
		$value = trim( $value );

		if ( 'first_word' === $transform ) {
			$parts = preg_split( '/\s+/', $value );
			return is_array( $parts ) ? (string) reset( $parts ) : $value;
		}

		if ( 'remaining_words' === $transform ) {
			$parts = preg_split( '/\s+/', $value );

			if ( ! is_array( $parts ) || 2 > count( $parts ) ) {
				return '';
			}

			array_shift( $parts );
			return implode( ' ', $parts );
		}

		if ( 'lowercase' === $transform ) {
			return strtolower( $value );
		}

		return $value;
	}
}
