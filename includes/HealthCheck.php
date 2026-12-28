<?php
/**
 * Profile-explicit diagnostics for RAN EmailOctopus for Jetpack Forms.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace RAN\EmailOctopusForJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Explains whether each profile can sign people up, and what to fix if it can't.
 */
final class HealthCheck {
	/**
	 * Check one profile using only what's on this site.
	 *
	 * It never contacts EmailOctopus, so it's safe to call each time the profile list is shown.
	 * `checked_at` is 0, because run() is what checks the connection.
	 *
	 * @param string $profile_id Immutable profile UUID.
	 * @return array<string,mixed>|\WP_Error State, counts and check rows, or an error if the profile is missing.
	 */
	public static function get_profile_summary( $profile_id ): array|\WP_Error {
		$store = Settings::get_store();

		if ( is_wp_error( $store ) ) {
			return $store;
		}

		$profile = IntegrationResolver::get_profile( $profile_id );

		if ( null === $profile ) {
			return new \WP_Error( 'ran_emailoctopus_for_jetpack_forms_health_profile_missing', __( 'The signup no longer exists.', 'ran-emailoctopus-for-jetpack-forms' ) );
		}

		$global_checks = self::get_global_prerequisite_checks();
		$diagnostics   = self::get_profile_diagnostics( $profile );
		$overall       = self::get_overall_state( $diagnostics, $global_checks );

		// People are still signed up without the message, so this comes after the state and every real problem.
		$diagnostics['checks'] = array_merge( $diagnostics['checks'], self::check_success_message( $profile ) );

		return array(
			'overall'            => $overall,
			'profile_id'         => $profile->get_id(),
			'profile_revision'   => $profile->get_revision(),
			'store_revision'     => (int) $store['revision'],
			'settings_hash'      => Settings::get_health_hash(),
			'selected_count'     => $diagnostics['selected_count'],
			'routing_count'      => $diagnostics['routing_count'],
			'subscription_count' => $diagnostics['subscription_count'],
			'global_checks'      => $global_checks,
			'profile_checks'     => $diagnostics['checks'],
			'checks'             => array_merge( $global_checks, $diagnostics['checks'] ),
			'checked_at'         => 0,
		);
	}

	/**
	 * Check one profile and its connection to EmailOctopus.
	 *
	 * It only reads from EmailOctopus, and never adds anyone to a list.
	 *
	 * @param string $profile_id Immutable profile UUID.
	 * @return array<string,mixed>|\WP_Error State, counts and check rows, or an error if the profile is missing.
	 */
	public static function run( $profile_id ): array|\WP_Error {
		$result = self::get_profile_summary( $profile_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$profile = IntegrationResolver::get_profile( $profile_id );

		if ( null === $profile ) {
			return new \WP_Error( 'ran_emailoctopus_for_jetpack_forms_health_profile_missing', __( 'The signup no longer exists.', 'ran-emailoctopus-for-jetpack-forms' ) );
		}

		$provider = self::check_provider( $profile );

		$result['global_checks'] = array_merge( $result['global_checks'], $provider['checks'] );

		// A failure in the past doesn't change the state, which says whether people can sign up now.
		if ( 0 < $result['selected_count'] ) {
			$result['profile_checks'][] = self::check_recent_failures( $profile );
		}

		$result['checks']     = array_merge( $result['global_checks'], $result['profile_checks'] );
		$result['checked_at'] = time();

		if ( ! $provider['available'] && 0 < $result['routing_count'] && 'incomplete' !== $result['overall'] ) {
			$result['overall']            = 'degraded';
			$result['subscription_count'] = 0;
		} elseif ( ! $provider['available'] && 0 === $result['routing_count'] && 'incomplete' !== $result['overall'] ) {
			$result['overall']            = 'broken';
			$result['subscription_count'] = 0;
		}

		return $result;
	}

	/**
	 * Whether a saved health result still matches the settings.
	 *
	 * @param mixed  $result Saved result, or false if there isn't one.
	 * @param string $profile_id Profile it should be for.
	 * @return bool False if any profile has changed since the check.
	 */
	public static function is_current_result( $result, $profile_id ): bool {
		if ( ! is_array( $result ) ) {
			return false;
		}

		$summary = self::get_profile_summary( $profile_id );

		if ( is_wp_error( $summary ) ) {
			return false;
		}

		return 0 < absint( $result['checked_at'] ?? 0 )
			&& ( $result['profile_id'] ?? '' ) === $summary['profile_id']
			&& ( $result['profile_revision'] ?? null ) === $summary['profile_revision']
			&& ( $result['store_revision'] ?? null ) === $summary['store_revision']
			&& hash_equals( $summary['settings_hash'], (string) ( $result['settings_hash'] ?? '' ) );
	}

	/**
	 * Check what every profile needs: Jetpack's forms, a recent enough Jetpack and an EmailOctopus API key.
	 *
	 * @return list<array{status:string,label:string,message:string}> Check rows.
	 */
	private static function get_global_prerequisite_checks(): array {
		$forms_on = IntegrationResolver::are_forms_on();
		$portable = IntegrationResolver::supports_portable_forms();
		$api_key  = EmailOctopusApi::get_api_key();

		return array(
			self::row(
				$forms_on ? 'pass' : 'error',
				__( 'Jetpack Forms', 'ran-emailoctopus-for-jetpack-forms' ),
				$forms_on
					? __( 'Jetpack’s forms are turned on.', 'ran-emailoctopus-for-jetpack-forms' )
					/* translators: %s: address of Jetpack's list of modules. */
					: sprintf( __( 'Jetpack’s forms are turned off, so nobody can sign up. Activate Forms in Jetpack’s list of modules: %s', 'ran-emailoctopus-for-jetpack-forms' ), admin_url( 'admin.php?page=jetpack_modules' ) )
			),
			self::row(
				$portable ? 'pass' : 'error',
				__( 'Jetpack feedback identity', 'ran-emailoctopus-for-jetpack-forms' ),
				$portable
					? __( 'Jetpack can authoritatively identify the saved form behind a feedback submission.', 'ran-emailoctopus-for-jetpack-forms' )
					: __( 'Jetpack cannot authoritatively identify saved-form feedback. Signups are unavailable until Jetpack is updated.', 'ran-emailoctopus-for-jetpack-forms' )
			),
			self::row(
				'' !== $api_key ? 'pass' : 'error',
				__( 'EmailOctopus API key', 'ran-emailoctopus-for-jetpack-forms' ),
				'' !== $api_key
					? __( 'The EmailOctopus API key is available.', 'ran-emailoctopus-for-jetpack-forms' )
					: __( 'Your forms still work, but nobody is added to your list.', 'ran-emailoctopus-for-jetpack-forms' ) . ' ' . EmailOctopusApi::describe_missing_key()
			),
		);
	}

	/**
	 * Check one profile's forms, success page, destination and fields, without contacting EmailOctopus.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return array{selected_count:int,routing_count:int,subscription_count:int,incomplete:bool,checks:list<array{status:string,label:string,message:string}>} Counts and check rows.
	 */
	private static function get_profile_diagnostics( IntegrationProfile $profile ): array {
		$form_ids       = $profile->get_form_ids();
		$configuration  = $profile->get_configuration();
		$selected_count = count( $form_ids );
		$routable_ids   = array();
		$checks         = array();
		$incomplete     = false;

		$checks[] = self::row(
			0 < $selected_count ? 'pass' : 'skipped',
			__( 'Selected saved forms', 'ran-emailoctopus-for-jetpack-forms' ),
			0 < $selected_count
				? sprintf(
					/* translators: %d: number of selected forms. */
					_n( '%d saved form is assigned to this signup.', '%d saved forms are assigned to this signup.', $selected_count, 'ran-emailoctopus-for-jetpack-forms' ),
					$selected_count
				)
				: __( 'No saved forms are assigned. The signup is incomplete.', 'ran-emailoctopus-for-jetpack-forms' )
		);

		if ( 0 === $selected_count ) {
			$incomplete = true;
		}

		$success_check = self::check_success_page( $profile );
		$checks[]      = $success_check;

		if ( 'skipped' === $success_check['status'] ) {
			$incomplete = true;
		}

		$destination_check = self::check_destination( $configuration );
		$checks[]          = $destination_check;

		if ( 'skipped' === $destination_check['status'] ) {
			$incomplete = true;
		}

		foreach ( $form_ids as $form_id ) {
			$reason = IntegrationResolver::get_target_form_reason( $form_id, $profile->get_id() );

			if ( '' === $reason ) {
				$routable_ids[] = $form_id;
			}

			$checks[] = self::get_target_check( $form_id, $reason );
		}

		$compatibility  = EmailOctopusFieldMapper::get_subscription_compatibility( $form_ids, $configuration );
		$compatible_ids = array();

		foreach ( $compatibility as $form_id => $result ) {
			if ( ! empty( $result['eligible'] ) ) {
				$compatible_ids[] = absint( $form_id );
			}
		}

		$checks = array_merge(
			$checks,
			self::get_field_compatibility_checks( $routable_ids ),
			self::get_source_checks( $profile, $compatibility )
		);

		$email_source   = trim( (string) ( $configuration['emailoctopus_email_source'] ?? '' ) );
		$consent_source = trim( (string) ( $configuration['newsletter_source'] ?? '' ) );

		if ( '' === $email_source || '' === $consent_source ) {
			$incomplete = true;
		}

		$destination_ready = 'pass' === $destination_check['status'];
		$api_ready         = '' !== EmailOctopusApi::get_api_key();
		$subscription_ids  = $destination_ready && $api_ready ? array_values( array_intersect( $routable_ids, $compatible_ids ) ) : array();

		$checks[] = self::count_row(
			__( 'Routing coverage', 'ran-emailoctopus-for-jetpack-forms' ),
			count( $routable_ids ),
			$selected_count,
			__( 'selected form(s) can use this signup', 'ran-emailoctopus-for-jetpack-forms' )
		);
		$checks[] = self::count_row(
			__( 'Subscription coverage', 'ran-emailoctopus-for-jetpack-forms' ),
			count( $subscription_ids ),
			$selected_count,
			__( 'selected form(s) can send an EmailOctopus subscription', 'ran-emailoctopus-for-jetpack-forms' )
		);

		return array(
			'selected_count'     => $selected_count,
			'routing_count'      => count( $routable_ids ),
			'subscription_count' => count( $subscription_ids ),
			'incomplete'         => $incomplete,
			'checks'             => $checks,
		);
	}

	/**
	 * Check that the profile's success page is chosen and published.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return array{status:string,label:string,message:string} Check row.
	 */
	private static function check_success_page( IntegrationProfile $profile ): array {
		$page_id = $profile->get_success_page_id();

		if ( 0 === $page_id ) {
			return self::row( 'skipped', __( 'Success page', 'ran-emailoctopus-for-jetpack-forms' ), __( 'No success page is selected. Choose one in step 3 of the settings before routing can begin.', 'ran-emailoctopus-for-jetpack-forms' ) );
		}

		$page = get_post( $page_id );

		if ( ! $page instanceof \WP_Post ) {
			return self::row( 'error', __( 'Success page', 'ran-emailoctopus-for-jetpack-forms' ), sprintf( /* translators: %d: missing page ID. */ __( 'Success page #%d is unavailable.', 'ran-emailoctopus-for-jetpack-forms' ), $page_id ) );
		}

		if ( 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return self::row( 'error', __( 'Success page', 'ran-emailoctopus-for-jetpack-forms' ), sprintf( /* translators: 1: page ID, 2: post status. */ __( 'Success destination #%1$d is not a published page (status: %2$s).', 'ran-emailoctopus-for-jetpack-forms' ), $page_id, $page->post_status ) );
		}

		return self::row( 'pass', __( 'Success page', 'ran-emailoctopus-for-jetpack-forms' ), sprintf( /* translators: %d: published page ID. */ __( 'Published success page #%d is available.', 'ran-emailoctopus-for-jetpack-forms' ), $page_id ) );
	}

	/**
	 * Check that the profile's success page has the shortcode that shows the signup message.
	 *
	 * It's only a warning, because a template or synced pattern can hold the shortcode instead.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return list<array{status:string,label:string,message:string}> One check row, or none if there's no published page to check.
	 */
	private static function check_success_message( IntegrationProfile $profile ): array {
		$page = get_post( $profile->get_success_page_id() );

		if ( 'pass' !== self::check_success_page( $profile )['status'] || ! $page instanceof \WP_Post ) {
			return array();
		}

		$label = __( 'Message on the success page', 'ran-emailoctopus-for-jetpack-forms' );
		$title = get_the_title( $page );

		return array(
			has_shortcode( $page->post_content, SubmissionMessages::SHORTCODE )
				? self::row( 'pass', $label, sprintf( /* translators: %s: page title. */ __( 'The page “%s” has the shortcode that shows the message.', 'ran-emailoctopus-for-jetpack-forms' ), $title ) )
				: self::row( 'warning', $label, sprintf( /* translators: 1: page title, 2: shortcode, with its brackets. */ __( 'People may not see your message after they sign up, because the page “%1$s” doesn\'t have the shortcode that shows it. Put %2$s in a Shortcode block on that page. If it\'s already in a template or pattern that the page uses, you don\'t need to do anything.', 'ran-emailoctopus-for-jetpack-forms' ), $title, '[' . SubmissionMessages::SHORTCODE . ']' ) ),
		);
	}

	/**
	 * Check that the profile has a list, without contacting EmailOctopus.
	 *
	 * @param array<string,mixed> $configuration Effective profile settings.
	 * @return array{status:string,label:string,message:string} Check row.
	 */
	private static function check_destination( array $configuration ): array {
		$list_id = trim( (string) ( $configuration['emailoctopus_list_id'] ?? '' ) );

		if ( '' === $list_id ) {
			return self::row( 'skipped', __( 'EmailOctopus destination', 'ran-emailoctopus-for-jetpack-forms' ), __( 'No EmailOctopus list is selected. Routing can continue, but subscriptions are not configured.', 'ran-emailoctopus-for-jetpack-forms' ) );
		}

		return self::row( 'pass', __( 'EmailOctopus destination', 'ran-emailoctopus-for-jetpack-forms' ), sprintf( /* translators: %s: EmailOctopus list ID. */ __( 'EmailOctopus list "%s" is configured for this signup.', 'ran-emailoctopus-for-jetpack-forms' ), $list_id ) );
	}

	/**
	 * Explain whether one of the profile's forms is ready, and name it even if it's gone.
	 *
	 * @param int    $form_id Saved form ID.
	 * @param string $reason Reason code from IntegrationResolver::get_target_form_reason().
	 * @return array{status:string,label:string,message:string} Check row.
	 */
	private static function get_target_check( int $form_id, string $reason ): array {
		$label = sprintf( /* translators: %d: saved Jetpack form ID. */ __( 'Saved Jetpack form #%d', 'ran-emailoctopus-for-jetpack-forms' ), $form_id );

		if ( '' === $reason ) {
			$form  = get_post( $form_id );
			$title = $form instanceof \WP_Post && '' !== trim( (string) $form->post_title ) ? $form->post_title : __( 'Untitled saved form', 'ran-emailoctopus-for-jetpack-forms' );

			return self::row( 'pass', $label, sprintf( /* translators: %s: saved form title. */ __( 'Published saved form "%s" is structurally valid and routable.', 'ran-emailoctopus-for-jetpack-forms' ), $title ) );
		}

		$messages = array(
			'target_ownership_conflict'       => __( 'This form is assigned to more than one signup. Routing fails closed for this form only.', 'ran-emailoctopus-for-jetpack-forms' ),
			'target_profile_mismatch'         => __( 'This form is owned by another signup. Routing fails closed for this form.', 'ran-emailoctopus-for-jetpack-forms' ),
			'forms_off'                       => __( 'Jetpack’s forms are turned off, so this form doesn’t work.', 'ran-emailoctopus-for-jetpack-forms' ),
			'feedback_identity_unavailable'   => __( 'Jetpack cannot provide authoritative feedback identity for this saved form.', 'ran-emailoctopus-for-jetpack-forms' ),
			'success_destination_unavailable' => __( 'This signup does not have a valid published success page, so the form cannot be routed.', 'ran-emailoctopus-for-jetpack-forms' ),
			'target_missing'                  => __( 'The selected saved form was deleted or is unavailable. Its stored ID is preserved until an administrator removes it.', 'ran-emailoctopus-for-jetpack-forms' ),
			'target_wrong_type'               => __( 'The selected post is not a saved Jetpack form. Its stored ID is preserved for repair or removal.', 'ran-emailoctopus-for-jetpack-forms' ),
			'target_not_published'            => __( 'The selected saved Jetpack form is not published. Publish it or remove it from this signup.', 'ran-emailoctopus-for-jetpack-forms' ),
			'target_invalid_structure'        => __( 'The selected saved form must contain exactly one Jetpack contact-form block.', 'ran-emailoctopus-for-jetpack-forms' ),
		);

		return self::row( 'error', $label, $messages[ $reason ] ?? __( 'The selected saved form is unavailable for this signup.', 'ran-emailoctopus-for-jetpack-forms' ) );
	}

	/**
	 * Check that the profile's forms share an email field and a consent field.
	 *
	 * @param array<int,int> $form_ids Forms that are ready.
	 * @return list<array{status:string,label:string,message:string}> Check rows.
	 */
	private static function get_field_compatibility_checks( array $form_ids ): array {
		if ( empty( $form_ids ) ) {
			return array(
				self::row( 'skipped', __( 'Shared field compatibility', 'ran-emailoctopus-for-jetpack-forms' ), __( 'Shared fields cannot be evaluated until at least one selected form is routable.', 'ran-emailoctopus-for-jetpack-forms' ) ),
			);
		}

		$fields     = EmailOctopusFieldMapper::get_source_fields( $form_ids );
		$email      = EmailOctopusFieldMapper::get_email_source_fields( $form_ids );
		$newsletter = EmailOctopusFieldMapper::get_newsletter_source_fields( $form_ids );

		return array(
			self::row( ! empty( $fields ) ? 'pass' : 'warning', __( 'Shared field compatibility', 'ran-emailoctopus-for-jetpack-forms' ), ! empty( $fields ) ? sprintf( /* translators: %d: compatible shared fields. */ __( '%d unambiguous field(s) share the same normalized key and type across every routable form.', 'ran-emailoctopus-for-jetpack-forms' ), count( $fields ) ) : __( 'The routable forms do not share an unambiguous field with the same key and type.', 'ran-emailoctopus-for-jetpack-forms' ) ),
			self::row( ! empty( $email ) ? 'pass' : 'error', __( 'Shared email source choices', 'ran-emailoctopus-for-jetpack-forms' ), ! empty( $email ) ? __( 'At least one compatible email field is shared across every routable form.', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'No compatible email field is shared across every routable form.', 'ran-emailoctopus-for-jetpack-forms' ) ),
			self::row( ! empty( $newsletter ) ? 'pass' : 'error', __( 'Shared consent source choices', 'ran-emailoctopus-for-jetpack-forms' ), ! empty( $newsletter ) ? __( 'At least one compatible checkbox or consent field is shared across every routable form.', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'No compatible checkbox or consent field is shared across every routable form.', 'ran-emailoctopus-for-jetpack-forms' ) ),
		);
	}

	/**
	 * Report each field the profile uses, and the forms it can't be read from.
	 *
	 * @param IntegrationProfile             $profile Profile to check.
	 * @param array<int,array<string,mixed>> $compatibility Results from EmailOctopusFieldMapper::get_subscription_compatibility().
	 * @return list<array{status:string,label:string,message:string}> Check rows.
	 */
	private static function get_source_checks( IntegrationProfile $profile, array $compatibility ): array {
		$configuration = $profile->get_configuration();
		$form_ids      = $profile->get_form_ids();
		$sources       = array(
			'email'      => array(
				'label'  => __( 'Email source', 'ran-emailoctopus-for-jetpack-forms' ),
				'source' => (string) ( $configuration['emailoctopus_email_source'] ?? '' ),
			),
			'newsletter' => array(
				'label'  => __( 'Consent source', 'ran-emailoctopus-for-jetpack-forms' ),
				'source' => (string) ( $configuration['newsletter_source'] ?? '' ),
			),
		);

		foreach ( (array) ( $configuration['emailoctopus_field_map'] ?? array() ) as $tag => $mapping ) {
			if ( ! is_array( $mapping ) || '' === (string) ( $mapping['source'] ?? '' ) ) {
				continue;
			}

			$sources[ 'custom:' . $tag ] = array(
				'label'  => sprintf( /* translators: %s: EmailOctopus field tag. */ __( 'Custom source for %s', 'ran-emailoctopus-for-jetpack-forms' ), $tag ),
				'source' => (string) $mapping['source'],
			);
		}

		$checks     = array();
		$fields     = array_merge( ...array_values( EmailOctopusFieldMapper::get_source_field_matrix( $form_ids ) ) );
		$unsendable = array_column( array_filter( $fields, static fn( $field ) => in_array( $field['type'], EmailOctopusFieldMapper::UNSENDABLE_FIELD_TYPES, true ) ), 'key' );

		foreach ( $sources as $kind => $details ) {
			$source     = trim( $details['source'] );
			$failed_ids = array();
			$refusals   = array();

			if ( '' === $source ) {
				$failed_ids = $form_ids;
			} else {
				foreach ( $compatibility as $form_id => $result ) {
					foreach ( (array) ( $result['source_failures'] ?? array() ) as $failure ) {
						if ( ! is_array( $failure ) ) {
							continue;
						}

						$matches = 0 === strpos( $kind, 'custom:' )
							? 'custom' === ( $failure['kind'] ?? '' ) && ( $failure['tag'] ?? '' ) === substr( $kind, 7 )
							: ( $failure['kind'] ?? '' ) === $kind;

						if ( $matches && ( $failure['source'] ?? '' ) === $source ) {
							$failed_ids[] = absint( $form_id );
							$refusals[]   = EmailOctopusFieldMapper::describe_consent_refusal( (string) ( $failure['label'] ?? $source ), (string) ( $failure['reason'] ?? '' ) );
							break;
						}
					}
				}
			}

			$failed_ids = Settings::normalize_form_ids( $failed_ids );
			$name       = EmailOctopusFieldMapper::get_source_label( $form_ids, $source );

			if ( empty( $failed_ids ) && in_array( $source, $unsendable, true ) ) {
				$checks[] = self::row( 'warning', $details['label'], sprintf( /* translators: %s: label of a form field. */ __( '“%s” can\'t be used, because EmailOctopus doesn\'t take files or pictures. Nothing is sent for it, but people are still added. Choose another field, or “Don\'t send”.', 'ran-emailoctopus-for-jetpack-forms' ), $name ) );
				continue;
			}

			if ( empty( $failed_ids ) ) {
				$checks[] = self::row( 'pass', $details['label'], sprintf( /* translators: %s: label of a form field. */ __( 'Configured source "%s" is compatible with every routable form in this signup.', 'ran-emailoctopus-for-jetpack-forms' ), $name ) );
				continue;
			}

			$message = '' === $source
				? sprintf( /* translators: %s: comma-separated form IDs. */ __( 'No source is configured. Affected saved form(s): %s.', 'ran-emailoctopus-for-jetpack-forms' ), implode( ', ', $failed_ids ) )
				: sprintf( /* translators: 1: label of a form field, 2: comma-separated form IDs. */ __( 'Configured source "%1$s" is missing, ambiguous, or type-incompatible on saved form(s): %2$s.', 'ran-emailoctopus-for-jetpack-forms' ), $name, implode( ', ', $failed_ids ) );

			// A refused box is there and has the right type, so say what's wrong with it instead.
			if ( array() !== $refusals && ! in_array( '', $refusals, true ) ) {
				$message = implode( ' ', array_unique( $refusals ) );
			}

			$checks[] = self::row( count( $failed_ids ) < count( $form_ids ) ? 'warning' : 'error', $details['label'], $message );
		}

		foreach ( $compatibility as $form_id => $result ) {
			if ( ! empty( $result['eligible'] ) ) {
				$checks[] = self::row( 'pass', sprintf( /* translators: %d: saved form ID. */ __( 'Subscription mapping for form #%d', 'ran-emailoctopus-for-jetpack-forms' ), $form_id ), __( 'This form has everything a signup needs.', 'ran-emailoctopus-for-jetpack-forms' ) );
				continue;
			}

			$checks[] = self::row( 'error', sprintf( /* translators: %d: saved form ID. */ __( 'Subscription mapping for form #%d', 'ran-emailoctopus-for-jetpack-forms' ), $form_id ), self::get_source_failure_message( $result ) );
		}

		return $checks;
	}

	/**
	 * Ask EmailOctopus whether the profile's list exists.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return array{available:bool,checks:list<array{status:string,label:string,message:string}>} Whether signups could be sent, and check rows.
	 */
	private static function check_provider( IntegrationProfile $profile ): array {
		$configuration = $profile->get_configuration();
		$list_id       = trim( (string) ( $configuration['emailoctopus_list_id'] ?? '' ) );

		if ( '' === EmailOctopusApi::get_api_key() ) {
			return array(
				'available' => false,
				'checks'    => array( self::row( 'skipped', __( 'EmailOctopus provider reachability', 'ran-emailoctopus-for-jetpack-forms' ), __( 'Provider reachability was not tested because the API key is missing.', 'ran-emailoctopus-for-jetpack-forms' ) ) ),
			);
		}

		if ( '' === $list_id ) {
			return array(
				'available' => false,
				'checks'    => array( self::row( 'skipped', __( 'EmailOctopus provider reachability', 'ran-emailoctopus-for-jetpack-forms' ), __( 'Provider reachability was not tested because this signup has no destination.', 'ran-emailoctopus-for-jetpack-forms' ) ) ),
			);
		}

		$list = EmailOctopusApi::get_list( $list_id );

		return array(
			'available' => ! is_wp_error( $list ),
			'checks'    => array(
				is_wp_error( $list )
					? self::row( 'error', __( 'EmailOctopus provider reachability', 'ran-emailoctopus-for-jetpack-forms' ), $list->get_error_message() )
					: self::row( 'pass', __( 'EmailOctopus provider reachability', 'ran-emailoctopus-for-jetpack-forms' ), __( 'The configured EmailOctopus list resolves through the provider API.', 'ran-emailoctopus-for-jetpack-forms' ) ),
			),
		);
	}

	/**
	 * Count the signups that failed in the last 30 days, and explain the latest.
	 *
	 * Jetpack saves the form as each response's parent, and a form belongs to only one profile. The
	 * list saved with the response wouldn't do, because two profiles can share one. Spam and
	 * responses in the Trash aren't counted. A form that doesn't save responses keeps each one for
	 * about a day, as `jp-temp-feedback`, so its failures are only counted that long.
	 *
	 * @param IntegrationProfile $profile Profile with at least one form.
	 * @return array{status:string,label:string,message:string} Check row.
	 */
	private static function check_recent_failures( IntegrationProfile $profile ): array {
		$label = __( 'Recent signups', 'ran-emailoctopus-for-jetpack-forms' );
		$query = new \WP_Query(
			array(
				'post_type'       => 'feedback',
				'post_status'     => array( 'publish', 'jp-temp-feedback' ),
				'post_parent__in' => $profile->get_form_ids(),
				'posts_per_page'  => 1,
				'orderby'         => 'date ID',
				'date_query'      => array( array( 'after' => '30 days ago' ) ),
				'meta_key'        => '_ran_emailoctopus_subscription_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs only when an administrator presses Health, on this profile's own responses.
				'meta_value'      => 'failed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);

		if ( ! $query->posts ) {
			return self::row( 'pass', $label, __( 'None of the form responses saved in the last 30 days has a failed signup.', 'ran-emailoctopus-for-jetpack-forms' ) );
		}

		$message = sprintf(
			/* translators: 1: number of signups, 2: date of the latest one, 3: why it failed, as a sentence. */
			_n( '%1$s signup failed in the last 30 days, on %2$s. %3$s', '%1$s signups failed in the last 30 days. The latest was on %2$s. %3$s', $query->found_posts, 'ran-emailoctopus-for-jetpack-forms' ),
			number_format_i18n( $query->found_posts ),
			get_the_date( '', $query->posts[0] ),
			self::describe_failure( get_post_meta( $query->posts[0]->ID, '_ran_emailoctopus_subscription_error', true ) )
		);

		return self::row( 'warning', $label, $message . ' ' . __( 'Anyone affected ticked the box but may not be on your list. If the form saves responses, look for their address in Jetpack’s form responses and add them to the list yourself.', 'ran-emailoctopus-for-jetpack-forms' ) );
	}

	/**
	 * Explain a saved failure without repeating text from EmailOctopus or a connection error.
	 *
	 * That text could include the visitor's email address. This plugin's own messages never do.
	 *
	 * @param mixed $error Error saved with the response, with a `code` and a `message`.
	 * @return string Translated sentence.
	 */
	private static function describe_failure( $error ): string {
		$code = is_array( $error ) ? (string) ( $error['code'] ?? '' ) : '';

		return match ( true ) {
			'ran_emailoctopus_for_jetpack_forms_emailoctopus_refused' === $code => __( 'EmailOctopus refused the signup, most likely because of the email address.', 'ran-emailoctopus-for-jetpack-forms' ),
			'ran_emailoctopus_for_jetpack_forms_emailoctopus_bad_status' === $code => __( 'EmailOctopus had a problem and didn\'t save the signup.', 'ran-emailoctopus-for-jetpack-forms' ),
			str_starts_with( $code, 'ran_emailoctopus_for_jetpack_forms_' ) => (string) ( $error['message'] ?? '' ),
			str_starts_with( $code, 'http_' ) => __( 'This site couldn\'t connect to EmailOctopus.', 'ran-emailoctopus-for-jetpack-forms' ),
			default => __( 'The reason isn\'t known.', 'ran-emailoctopus-for-jetpack-forms' ),
		};
	}

	/**
	 * Explain why one form can't send signups.
	 *
	 * @param array<string,mixed> $result One form's result from EmailOctopusFieldMapper::get_subscription_compatibility().
	 * @return string Translated explanation.
	 */
	private static function get_source_failure_message( $result ) {
		$messages = array();

		foreach ( (array) ( $result['source_failures'] ?? array() ) as $failure ) {
			if ( ! is_array( $failure ) ) {
				continue;
			}

			$source = (string) ( $failure['label'] ?? '' );
			$tag    = (string) ( $failure['tag'] ?? '' );
			$name   = '' !== $tag ? sprintf( '%s (%s)', $source, $tag ) : $source;
			$reason = (string) ( $failure['reason'] ?? '' );

			if ( 'missing' === $reason ) {
				$messages[] = sprintf( /* translators: %s: label of a form field. */ __( 'source "%s" is missing', 'ran-emailoctopus-for-jetpack-forms' ), $name );
			} elseif ( 'ambiguous' === $reason ) {
				$messages[] = sprintf( /* translators: %s: label of a form field. */ __( 'source "%s" is ambiguous', 'ran-emailoctopus-for-jetpack-forms' ), $name );
			} elseif ( in_array( $reason, array( 'implicit', 'required', 'preticked' ), true ) ) {
				$messages[] = sprintf( /* translators: %s: label of a form field. */ __( 'source "%s" is a box that people aren\'t free to leave empty', 'ran-emailoctopus-for-jetpack-forms' ), $name );
			} else {
				$messages[] = sprintf( /* translators: %s: label of a form field. */ __( 'source "%s" has an incompatible field type', 'ran-emailoctopus-for-jetpack-forms' ), $name );
			}
		}

		if ( empty( $messages ) ) {
			$routing_reason = (string) ( $result['routing_reason'] ?? '' );
			return '' !== $routing_reason
				? sprintf( /* translators: %s: diagnostic reason code. */ __( 'EmailOctopus is skipped because routing is unavailable (%s).', 'ran-emailoctopus-for-jetpack-forms' ), $routing_reason )
				: __( 'EmailOctopus is skipped because the configured mapping is incomplete.', 'ran-emailoctopus-for-jetpack-forms' );
		}

		return sprintf( /* translators: %s: semicolon-separated failure descriptions. */ __( 'EmailOctopus is skipped because %s.', 'ran-emailoctopus-for-jetpack-forms' ), implode( '; ', $messages ) );
	}

	/**
	 * Sum up a profile's checks in one word for the profile list.
	 *
	 * @param array<string,mixed>                                    $diagnostics Results from get_profile_diagnostics().
	 * @param list<array{status:string,label:string,message:string}> $global_checks Rows from get_global_prerequisite_checks().
	 * @return string `incomplete`, `broken`, `degraded` or `healthy`.
	 */
	private static function get_overall_state( array $diagnostics, array $global_checks ): string {
		if ( ! empty( $diagnostics['incomplete'] ) ) {
			return 'incomplete';
		}

		$selected     = (int) $diagnostics['selected_count'];
		$routing      = (int) $diagnostics['routing_count'];
		$subscription = (int) $diagnostics['subscription_count'];

		if ( 0 === $routing ) {
			return 'broken';
		}

		$global_error = false;

		foreach ( $global_checks as $check ) {
			if ( 'error' === $check['status'] ) {
				$global_error = true;
				break;
			}
		}

		// A field that can't be sent is only a warning, because people are still added.
		if ( $global_error || $routing < $selected || $subscription < $selected || in_array( 'warning', array_column( $diagnostics['checks'], 'status' ), true ) ) {
			return 'degraded';
		}

		return 'healthy';
	}

	/**
	 * Build a check row that says how many of the profile's forms are covered.
	 *
	 * @param string $label Translated name of the check.
	 * @param int    $active Number of forms covered.
	 * @param int    $total Number of forms in the profile.
	 * @param string $description Translated text that follows the numbers.
	 * @return array{status:string,label:string,message:string} Check row.
	 */
	private static function count_row( $label, int $active, int $total, $description ): array {
		$status = 0 === $total ? 'skipped' : ( $active === $total ? 'pass' : ( 0 < $active ? 'warning' : 'error' ) );

		return self::row( $status, $label, sprintf( /* translators: 1: active count, 2: selected count, 3: coverage description. */ __( '%1$d of %2$d %3$s.', 'ran-emailoctopus-for-jetpack-forms' ), $active, $total, $description ) );
	}

	/**
	 * Build one check row.
	 *
	 * @param string $status `pass`, `warning`, `error` or `skipped`.
	 * @param string $label Translated name of the check.
	 * @param string $message Translated result.
	 * @return array{status:string,label:string,message:string} Check row.
	 */
	private static function row( string $status, $label, $message ): array {
		return array(
			'status'  => $status,
			'label'   => $label,
			'message' => $message,
		);
	}
}
