<?php
/**
 * Progress through the three steps of setting up a profile.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out which steps are finished, and what the others still need.
 *
 * It judges the settings in effect after filters, as the signup does. It never decides whether
 * someone is signed up. IntegrationResolver does that.
 */
final class SetupSteps {
	/**
	 * Steps in order: the forms and list, the fields to send, and what people see afterwards.
	 *
	 * @var list<'forms'|'fields'|'outcome'>
	 */
	const STEPS = array( 'forms', 'fields', 'outcome' );

	/**
	 * Get the state of every step.
	 *
	 * `next` is a step to fill in, `later` one that has to wait for an earlier step, and
	 * `attention` one whose saved values no longer work. `missing` says what hasn't been chosen,
	 * and `problems` what has stopped working.
	 *
	 * @param IntegrationProfile|null                                         $profile Profile, or null for a new one.
	 * @param array<int,array{tag:string,type:string,label:string}>|\WP_Error $custom_fields Fields in the profile's list, or why they couldn't be read.
	 * @return array<'forms'|'fields'|'outcome',array{state:string,missing:list<string>,problems:list<array{message:string,form_id:int}>}> Steps in order.
	 */
	public static function get( ?IntegrationProfile $profile, array|\WP_Error $custom_fields ): array {
		$steps   = array();
		$waiting = false;

		foreach ( self::STEPS as $step ) {
			$check = array(
				'state'    => 'next',
				'missing'  => array(),
				'problems' => array(),
			);

			if ( null !== $profile ) {
				$check = array_replace( $check, self::check_step( $step, $profile, $custom_fields ) );
			}

			if ( array() !== $check['problems'] ) {
				$check['state'] = 'attention';
			} elseif ( null !== $profile && array() === $check['missing'] ) {
				$check['state'] = 'finished';
			} elseif ( $waiting && ( null === $profile || ! self::has_saved_values( $step, $profile->get_stored_profile() ) ) ) {
				$check['state'] = 'later';
			}

			$waiting        = $waiting || 'finished' !== $check['state'];
			$steps[ $step ] = $check;
		}

		return $steps;
	}

	/**
	 * Whether anything that step 2 or 3 saves is filled in.
	 *
	 * Creating a profile fills in the messages, so they don't count.
	 *
	 * @param 'forms'|'fields'|'outcome' $step Step to check.
	 * @param array<string,mixed>        $stored Profile as saved.
	 * @return bool False if the step was never saved, or was saved empty.
	 */
	public static function has_saved_values( string $step, array $stored ): bool {
		$values = array(
			'fields'  => array( 'email_source', 'consent_source', 'field_map' ),
			'outcome' => array( 'success_page_id' ),
		);

		return array() !== array_filter( array_intersect_key( $stored, array_flip( $values[ $step ] ?? array() ) ) );
	}

	/**
	 * Explain why a profile's forms have no email field, or no box, to choose from.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @param string         $kind `email` or `newsletter`.
	 * @return list<array{message:string,form_id:int}> What to change, and the form to change it in. Empty if there is something to choose.
	 */
	public static function get_field_gaps( array $form_ids, string $kind ): array {
		$is_email = 'email' === $kind;
		$shared   = $is_email ? EmailOctopusFieldMapper::get_email_source_fields( $form_ids ) : EmailOctopusFieldMapper::get_newsletter_source_fields( $form_ids );
		$gaps     = array();

		if ( array() !== $shared ) {
			return $gaps;
		}

		foreach ( self::get_usable_form_ids( $form_ids ) as $form_id ) {
			$name = self::get_form_name( $form_id );

			if ( $is_email ) {
				if ( array() === EmailOctopusFieldMapper::get_email_source_fields_for_saved_form( $form_id ) ) {
					/* translators: %s: form name. */
					$gaps[] = self::item( sprintf( __( '“%s” has no email field to use. Add one, with a label that no other field on the form has.', 'ran-emailoctopus-jetpack-forms' ), $name ), $form_id );
				}
				continue;
			}

			if ( array() !== EmailOctopusFieldMapper::get_newsletter_source_fields_for_saved_form( $form_id ) ) {
				continue;
			}

			$refusals = self::get_refusals( array( $form_id ) );
			/* translators: %s: form name. */
			$gaps = array_merge( $gaps, array() !== $refusals ? $refusals : array( self::item( sprintf( __( '“%s” has no box to tick. Add a checkbox, with a label that no other field on the form has.', 'ran-emailoctopus-jetpack-forms' ), $name ), $form_id ) ) );
		}

		if ( array() === $gaps ) {
			$gaps[] = self::item(
				$is_email
					? __( 'These forms don\'t share an email field. Give it the same label on each form.', 'ran-emailoctopus-jetpack-forms' )
					: __( 'These forms don\'t share a box to tick. Give it the same label on each form.', 'ran-emailoctopus-jetpack-forms' )
			);
		}

		return $gaps;
	}

	/**
	 * Explain why each box that can't be used was refused.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{message:string,form_id:int}> Explanations, and the form each box is on.
	 */
	public static function get_refusals( array $form_ids ): array {
		$refusals = array();

		foreach ( EmailOctopusFieldMapper::get_source_field_matrix( $form_ids ) as $form_id => $fields ) {
			foreach ( $fields as $field ) {
				if ( '' !== $field['refusal'] ) {
					$refusals[] = self::item( EmailOctopusFieldMapper::describe_consent_refusal( $field['label'], $field['refusal'] ), $form_id );
				}
			}
		}

		return $refusals;
	}

	/**
	 * Name the fields in a list, for showing to an administrator.
	 *
	 * @param array<int,array{tag:string,type:string,label:string}>|\WP_Error $custom_fields Fields in the list, or why they couldn't be read.
	 * @return array<int|string,string> Labels by tag. The tag stands in for an empty label.
	 */
	public static function get_list_field_names( array|\WP_Error $custom_fields ): array {
		$names = array();

		foreach ( is_wp_error( $custom_fields ) ? array() : $custom_fields as $field ) {
			$names[ $field['tag'] ] = '' !== $field['label'] ? $field['label'] : $field['tag'];
		}

		return $names;
	}

	/**
	 * Get a saved form's name.
	 *
	 * @param int $form_id Saved form ID.
	 * @return string Name, or its ID if the form is gone.
	 */
	public static function get_form_name( int $form_id ): string {
		$form = get_post( $form_id );

		if ( ! $form instanceof \WP_Post || 'jetpack_form' !== $form->post_type ) {
			/* translators: %d: ID of a saved form that was deleted. */
			return sprintf( __( 'Deleted form (#%d)', 'ran-emailoctopus-jetpack-forms' ), $form_id );
		}

		return '' !== trim( $form->post_title ) ? $form->post_title : __( 'Untitled saved form', 'ran-emailoctopus-jetpack-forms' );
	}

	/**
	 * Find what one step of a saved profile still needs.
	 *
	 * @param 'forms'|'fields'|'outcome'                                      $step Step to check.
	 * @param IntegrationProfile                                              $profile Profile to check.
	 * @param array<int,array{tag:string,type:string,label:string}>|\WP_Error $custom_fields Fields in the profile's list, or why they couldn't be read.
	 * @return array{missing:list<string>,problems:list<array{message:string,form_id:int}>} What to choose, and what to fix.
	 */
	private static function check_step( string $step, IntegrationProfile $profile, array|\WP_Error $custom_fields ): array {
		return match ( $step ) {
			'forms'   => self::check_forms( $profile ),
			'fields'  => self::check_fields( $profile, $custom_fields ),
			'outcome' => self::check_outcome( $profile ),
		};
	}

	/**
	 * Check that a form and a list are chosen, and that every form can still be used.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return array{missing:list<string>,problems:list<array{message:string,form_id:int}>} What to choose, and what to fix.
	 */
	private static function check_forms( IntegrationProfile $profile ): array {
		$form_ids = $profile->get_form_ids();
		$missing  = array();
		$problems = array();

		if ( array() === $form_ids ) {
			$missing[] = __( 'Choose a form.', 'ran-emailoctopus-jetpack-forms' );
		}

		if ( '' === self::setting( $profile, 'emailoctopus_list_id' ) ) {
			$missing[] = __( 'Choose an EmailOctopus list.', 'ran-emailoctopus-jetpack-forms' );
		}

		foreach ( array_diff( $form_ids, self::get_usable_form_ids( $form_ids ) ) as $form_id ) {
			$problems[] = self::item(
				sprintf(
					Settings::is_valid_published_saved_form( $form_id )
						/* translators: %s: form name. */
						? __( '“%s” can\'t be used, because it isn\'t a single form. Untick it, or remove the extra form from it.', 'ran-emailoctopus-jetpack-forms' )
						/* translators: %s: form name. */
						: __( '“%s” isn\'t published any more. Untick it, or publish it again.', 'ran-emailoctopus-jetpack-forms' ),
					self::get_form_name( $form_id )
				),
				$form_id
			);
		}

		return array(
			'missing'  => $missing,
			'problems' => $problems,
		);
	}

	/**
	 * Check that the email field and box are chosen, and that every match still works.
	 *
	 * @param IntegrationProfile                                              $profile Profile to check.
	 * @param array<int,array{tag:string,type:string,label:string}>|\WP_Error $custom_fields Fields in the profile's list, or why they couldn't be read.
	 * @return array{missing:list<string>,problems:list<array{message:string,form_id:int}>} What to choose, and what to fix.
	 */
	private static function check_fields( IntegrationProfile $profile, array|\WP_Error $custom_fields ): array {
		$form_ids = self::get_usable_form_ids( $profile->get_form_ids() );
		$missing  = array();
		$problems = array();
		$names    = self::get_list_field_names( $custom_fields );

		if ( '' === self::setting( $profile, 'emailoctopus_email_source' ) ) {
			$missing[] = self::get_field_gaps( $form_ids, 'email' )[0]['message'] ?? __( 'Choose the email field.', 'ran-emailoctopus-jetpack-forms' );
		}

		if ( '' === self::setting( $profile, 'newsletter_source' ) ) {
			$missing[] = self::get_field_gaps( $form_ids, 'newsletter' )[0]['message'] ?? __( 'Choose the box people tick to join.', 'ran-emailoctopus-jetpack-forms' );
		}

		foreach ( EmailOctopusFieldMapper::get_source_failures( $form_ids, $profile->get_configuration() ) as $form_id => $failures ) {
			foreach ( $failures as $failure ) {
				if ( '' !== $failure['source'] ) {
					$problems[] = self::item( self::describe_failure( $failure, self::get_form_name( $form_id ), $names ), $form_id );
				}
			}
		}

		if ( ! is_wp_error( $custom_fields ) && '' !== self::setting( $profile, 'emailoctopus_list_id' ) ) {
			foreach ( array_diff_key( (array) $profile->get_stored_profile()['field_map'], $names ) as $tag => $mapping ) {
				$problems[] = self::item(
					sprintf(
						/* translators: 1: EmailOctopus field tag, 2: label of a field on the form. */
						__( 'Your list has no “%1$s” field, so “%2$s” isn\'t sent. Save this step to remove that match.', 'ran-emailoctopus-jetpack-forms' ),
						$tag,
						EmailOctopusFieldMapper::get_source_label( $form_ids, $mapping['source'] )
					)
				);
			}
		}

		return array(
			'missing'  => $missing,
			'problems' => $problems,
		);
	}

	/**
	 * Check that the success page is chosen and still published.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return array{missing:list<string>,problems:list<array{message:string,form_id:int}>} What to choose, and what to fix.
	 */
	private static function check_outcome( IntegrationProfile $profile ): array {
		$page_id  = $profile->get_success_page_id();
		$page     = get_post( $page_id );
		$missing  = array();
		$problems = array();

		if ( 0 === $page_id ) {
			$missing[] = __( 'Choose the page people land on.', 'ran-emailoctopus-jetpack-forms' );
		} elseif ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			$problems[] = self::item( __( 'The page people land on isn\'t published any more. Choose another, or publish it again.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		return array(
			'missing'  => $missing,
			'problems' => $problems,
		);
	}

	/**
	 * Say what's wrong with a field on one form, and what to choose again.
	 *
	 * @param array{kind:string,tag:string,source:string,label:string,reason:string,expected_type:string,actual_type:string} $failure Failure from EmailOctopusFieldMapper::get_source_failures().
	 * @param string                                                                                                         $form_name Form it was found on.
	 * @param array<int|string,string>                                                                                       $names Result of get_list_field_names().
	 * @return string Translated explanation.
	 */
	private static function describe_failure( array $failure, string $form_name, array $names ): string {
		$refusal = EmailOctopusFieldMapper::describe_consent_refusal( $failure['label'], $failure['reason'] );

		if ( '' !== $refusal ) {
			return $refusal;
		}

		$problems = array(
			/* translators: 1: form name, 2: label of a field on the form. */
			'missing'   => __( '“%1$s” no longer has a field called “%2$s”.', 'ran-emailoctopus-jetpack-forms' ),
			/* translators: 1: form name, 2: label of a field on the form. */
			'ambiguous' => __( '“%1$s” has more than one field called “%2$s”.', 'ran-emailoctopus-jetpack-forms' ),
		);
		/* translators: 1: form name, 2: label of a field on the form. */
		$problem = $problems[ $failure['reason'] ] ?? __( 'On “%1$s”, “%2$s” is the wrong kind of field.', 'ran-emailoctopus-jetpack-forms' );
		$remedy  = match ( $failure['kind'] ) {
			'email'      => __( 'Choose the email field again.', 'ran-emailoctopus-jetpack-forms' ),
			'newsletter' => __( 'Choose the box again.', 'ran-emailoctopus-jetpack-forms' ),
			/* translators: %s: name of an EmailOctopus field. */
			default      => sprintf( __( 'Choose again what to send as “%s”.', 'ran-emailoctopus-jetpack-forms' ), $names[ $failure['tag'] ] ?? $failure['tag'] ),
		};

		return sprintf( $problem, $form_name, $failure['label'] ) . ' ' . $remedy;
	}

	/**
	 * Keep the forms that are published and hold exactly one form.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<int> Forms whose fields can be read.
	 */
	private static function get_usable_form_ids( array $form_ids ): array {
		return array_values(
			array_filter(
				Settings::normalize_form_ids( $form_ids ),
				static fn( $form_id ) => Settings::is_valid_published_saved_form( $form_id ) && Settings::has_valid_saved_form_structure( $form_id )
			)
		);
	}

	/**
	 * Get one text setting that's in effect after the plugin's filters.
	 *
	 * @param IntegrationProfile $profile Profile to read.
	 * @param string             $key Key in the profile's configuration.
	 * @return string Value without surrounding spaces.
	 */
	private static function setting( IntegrationProfile $profile, string $key ): string {
		return trim( (string) ( $profile->get_configuration()[ $key ] ?? '' ) );
	}

	/**
	 * Build one line about something to fix.
	 *
	 * @param string $message Translated text.
	 * @param int    $form_id Form to edit, or 0 if the fix isn't in a form.
	 * @return array{message:string,form_id:int} Line.
	 */
	private static function item( string $message, int $form_id = 0 ): array {
		return array(
			'message' => $message,
			'form_id' => $form_id,
		);
	}
}
