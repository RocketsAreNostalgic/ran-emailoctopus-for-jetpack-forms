<?php
/**
 * Jetpack Forms integration.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace RAN\EmailOctopusForJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects Jetpack's forms to the profiles that own them, and decides who is signed up.
 */
final class JetpackForms {
	/**
	 * Form being rendered now, or null outside a form this plugin handles.
	 *
	 * @var array{form_ref:int,depth:int}|null
	 */
	private static ?array $portable_render_context = null;

	/**
	 * Settings of the fields on the form that was sent, by feedback post ID.
	 *
	 * @var array<int,array<int|string,array<string,mixed>>>
	 */
	private static array $submitted_fields = array();

	/**
	 * Add the hooks that mark a form, redirect the visitor and send the signup.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'pre_render_block', array( __CLASS__, 'before_render_block' ), 10, 2 );
		add_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'before_shortcode' ), 10, 3 );
		add_filter( 'render_block', array( __CLASS__, 'after_render_block' ), 10, 2 );
		add_filter( 'jetpack_forms_enable_ajax_submission', array( __CLASS__, 'disable_ajax_for_contact_form' ) );
		add_filter( 'grunion_contact_form_field_html', array( __CLASS__, 'untick_consent_box' ), 10, 2 );
		add_filter( 'jetpack_contact_form_html', array( __CLASS__, 'finish_form' ) );
		add_filter( 'grunion_contact_form_redirect_url', array( __CLASS__, 'redirect_contact_form' ), 10, 3 );
		add_action( 'grunion_after_feedback_post_inserted', array( __CLASS__, 'remember_submitted_fields' ), 10, 2 );
		add_action( 'grunion_after_message_sent', array( __CLASS__, 'subscribe_newsletter_opt_in' ), 10, 7 );
		SubmissionMessages::register();
	}

	/**
	 * Remember that a form a profile handles is about to be rendered.
	 *
	 * Filters `pre_render_block`. Parameters have no native types, because another plugin's
	 * filter can pass on something unexpected. The content is never changed.
	 *
	 * @param string|null         $pre_render Existing pre-rendered content.
	 * @param array<string,mixed> $parsed_block Parsed block data.
	 * @return string|null The content it was given.
	 */
	public static function before_render_block( $pre_render, $parsed_block ) {
		if ( is_admin() ) {
			return $pre_render;
		}

		self::start_form( self::get_block_form_ref( $parsed_block ) );

		return $pre_render;
	}

	/**
	 * Remember a form shown with Jetpack's shortcode, such as `[contact-form ref="12"]`.
	 *
	 * Filters `pre_do_shortcode_tag`, and leaves the output unchanged.
	 *
	 * @param string|false               $output Existing output.
	 * @param string                     $tag Shortcode name.
	 * @param array<string,string>|mixed $attributes Shortcode attributes. Older WordPress versions pass a string if there are none.
	 * @return string|false The output it was given.
	 */
	public static function before_shortcode( $output, $tag, $attributes ) {
		if ( 'contact-form' === $tag && is_array( $attributes ) ) {
			self::start_form( absint( $attributes['ref'] ?? 0 ) );
		}

		return $output;
	}

	/**
	 * Remember the form about to be rendered, if a profile handles it.
	 *
	 * @param int $form_ref Saved form ID, or 0 for none.
	 * @return void
	 */
	private static function start_form( int $form_ref ): void {
		$profile = IntegrationResolver::get_profile_for_form_id( $form_ref );

		if ( 0 < $form_ref && null !== $profile && IntegrationResolver::is_routing_eligible_form_id( $form_ref, $profile->get_id() ) ) {
			if ( null !== self::$portable_render_context && $form_ref === self::$portable_render_context['form_ref'] ) {
				++self::$portable_render_context['depth'];
			} else {
				self::$portable_render_context = array(
					'form_ref' => $form_ref,
					'depth'    => 1,
				);
			}
		}
	}

	/**
	 * Forget the form again once it has been rendered, so the next form isn't treated as the same one.
	 *
	 * Filters `render_block`, and leaves the content unchanged.
	 *
	 * @param string              $block_content Rendered block content.
	 * @param array<string,mixed> $parsed_block Parsed block data.
	 * @return string The content it was given.
	 */
	public static function after_render_block( $block_content, $parsed_block ) {
		$form_ref = self::get_block_form_ref( $parsed_block );

		if ( null !== self::$portable_render_context && $form_ref === self::$portable_render_context['form_ref'] ) {
			--self::$portable_render_context['depth'];

			if ( 0 >= self::$portable_render_context['depth'] ) {
				self::$portable_render_context = null;
			}
		}

		return $block_content;
	}

	/**
	 * Turn off Jetpack's AJAX submission for the forms this plugin handles.
	 *
	 * Filters `jetpack_forms_enable_ajax_submission`. Jetpack returns JSON for AJAX
	 * submissions before its redirect hook runs, so the success-page redirect requires a
	 * normal form post.
	 *
	 * @param bool $enabled Whether AJAX form submission is enabled.
	 * @return bool False for a form this plugin handles, otherwise the value it was given.
	 */
	public static function disable_ajax_for_contact_form( $enabled ) {
		if ( null !== self::$portable_render_context ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * Show the consent box empty, even if a link to the page asks for it to be ticked.
	 *
	 * Filters `grunion_contact_form_field_html`. Jetpack fills in fields from the page's address,
	 * so anyone's link could tick the box. A tick is kept only when a submission comes back
	 * with something to correct, because the visitor made that one.
	 *
	 * @param string $field_html Rendered field.
	 * @param string $label Field label.
	 * @return string Field HTML, unchanged unless it's the consent box of a form this plugin handles.
	 */
	public static function untick_consent_box( $field_html, $label ) {
		$profile = null === self::$portable_render_context ? null : IntegrationResolver::get_profile_for_form_id( self::$portable_render_context['form_ref'] );

		if ( null === $profile || ! EmailOctopusFieldMapper::is_source_label( (string) $label, (string) ( $profile->get_configuration()['newsletter_source'] ?? '' ) ) ) {
			return $field_html;
		}

		$tags = new \WP_HTML_Tag_Processor( (string) $field_html );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Jetpack has checked its own nonce by now if the visitor is logged in.
		$is_submission = isset( $_POST['contact-form-id'], $_POST['action'] ) && 'grunion-contact-form' === $_POST['action'];

		if ( ! $tags->next_tag( array( 'tag_name' => 'input' ) ) || ( $is_submission && isset( $_POST[ (string) $tags->get_attribute( 'name' ) ] ) ) ) {
			return $field_html;
		}
		// phpcs:enable

		$tags->remove_attribute( 'checked' );

		return $tags->get_updated_html();
	}

	/**
	 * Forget the form once Jetpack has built it, so the next form isn't treated as the same one.
	 *
	 * Filters `jetpack_contact_form_html`, and leaves the HTML unchanged. Jetpack renders saved forms
	 * by short-circuiting `pre_render_block`, so WordPress never runs `render_block` for them.
	 *
	 * @param string $form_html Rendered Jetpack form HTML.
	 * @return string Unchanged HTML.
	 */
	public static function finish_form( $form_html ) {
		self::$portable_render_context = null;

		return $form_html;
	}

	/**
	 * Send the visitor to the profile's success page after Jetpack accepts the form.
	 *
	 * Filters `grunion_contact_form_redirect_url`. Forms no profile handles keep Jetpack's own
	 * address.
	 *
	 * @param string $redirect Existing redirect URL.
	 * @param int    $id Jetpack contact form route ID. Not used.
	 * @param int    $post_id Feedback post ID.
	 * @return string Address to send the visitor to.
	 */
	public static function redirect_contact_form( $redirect, $id, $post_id ) {
		unset( $id );

		$form_ref = self::get_feedback_form_id( absint( $post_id ) );
		$profile  = IntegrationResolver::get_profile_for_form_id( $form_ref );

		if ( null === $profile || ! IntegrationResolver::is_routing_eligible_form_id( $form_ref, $profile->get_id() ) ) {
			return $redirect;
		}

		$configuration = $profile->get_configuration();
		$success_url   = (string) ( $configuration['success_url'] ?? '' );

		if ( '' === $success_url ) {
			return $redirect;
		}

		return SubmissionMessages::add_result_to_redirect( $success_url, $post_id, $profile );
	}

	/**
	 * Keep the settings of the fields that were sent, to judge the consent box by them.
	 *
	 * Runs on `grunion_after_feedback_post_inserted`, just before the signup. The page may be
	 * older than the saved form, and Jetpack's own record leaves these settings out.
	 *
	 * @param int                            $post_id Feedback post ID.
	 * @param array<int|string,object>|mixed $fields Jetpack's fields, without any its conditions hid.
	 * @return void
	 */
	public static function remember_submitted_fields( $post_id, $fields ): void {
		self::$submitted_fields = array( absint( $post_id ) => array_map( static fn( $field ) => (array) ( $field->attributes ?? array() ), (array) $fields ) );
	}

	/**
	 * Add the visitor to EmailOctopus if they asked for it.
	 *
	 * Runs on `grunion_after_message_sent`. Nothing is sent unless the form belongs to a profile, the
	 * response isn't spam or in the Trash, and the consent field is ticked. The result is saved with
	 * the feedback so the success page can show it. A failure never affects the message itself.
	 *
	 * @param int                     $post_id Feedback post ID.
	 * @param string|string[]         $to Email recipients. Not used.
	 * @param string                  $subject Email subject. Not used.
	 * @param string                  $message Email message. Not used.
	 * @param string|string[]         $headers Email headers. Not used.
	 * @param array<int|string,mixed> $all_values Submitted values keyed by position and label, such as `2_Consent`.
	 * @param array<int|string,mixed> $extra_values Extra contact form fields. Not used.
	 * @return void
	 */
	public static function subscribe_newsletter_opt_in( $post_id, $to, $subject, $message, $headers, $all_values, $extra_values ): void {
		unset( $to, $subject, $message, $headers, $extra_values );

		if ( in_array( get_post_status( $post_id ), array( 'spam', 'trash' ), true ) ) {
			return;
		}

		$form_ref = self::get_feedback_form_id( absint( $post_id ) );
		$profile  = IntegrationResolver::get_profile_for_form_id( $form_ref );

		if ( null === $profile || ! IntegrationResolver::is_subscription_eligible_form_id( $form_ref, $profile->get_id() ) ) {
			return;
		}

		$configuration = $profile->get_configuration();

		if ( ! EmailOctopusFieldMapper::has_submitted_consent( $all_values, self::$submitted_fields[ absint( $post_id ) ] ?? array(), (string) ( $configuration['newsletter_source'] ?? '' ) ) ) {
			return;
		}

		// The signup may use another list later, so keep the one this person agreed to join.
		update_post_meta( $post_id, '_ran_emailoctopus_subscription_list_id', sanitize_text_field( (string) ( $configuration['emailoctopus_list_id'] ?? '' ) ) );

		$email_address = EmailOctopusFieldMapper::get_email_address( $all_values, (string) ( $configuration['emailoctopus_email_source'] ?? '' ) );

		if ( '' === $email_address ) {
			update_post_meta( $post_id, '_ran_emailoctopus_subscription_status', 'failed' );
			return;
		}

		$result = ( new EmailOctopusSubscriber( $profile ) )->subscribe( $email_address, $all_values );

		$error = is_wp_error( $result ) ? $result : ( $result['fields_error'] ?? null );

		if ( null !== $error ) {
			update_post_meta(
				$post_id,
				'_ran_emailoctopus_subscription_error',
				array(
					'code'    => $error->get_error_code(),
					'message' => $error->get_error_message(),
				)
			);
		}

		update_post_meta( $post_id, '_ran_emailoctopus_subscription_status', is_wp_error( $result ) ? 'failed' : sanitize_key( $result['outcome'] ) );
	}

	/**
	 * Read which saved form Jetpack recorded for a submission.
	 *
	 * Jetpack puts this in the form itself, and it doesn't run out. A page from a cache can be older
	 * than the signup, so never look for anything this plugin added to the page.
	 *
	 * @param int $feedback_id Feedback post ID.
	 * @return int Form ID, or 0 if Jetpack recorded none, can't say, or the form was only tried out in its preview.
	 */
	private static function get_feedback_form_id( int $feedback_id ): int {
		$feedback = 0 < $feedback_id ? self::get_feedback( $feedback_id ) : null;

		if ( null === $feedback || ! method_exists( $feedback, 'get_form_id' ) || ( method_exists( $feedback, 'is_test' ) && $feedback->is_test() ) ) {
			return 0;
		}

		return absint( $feedback->get_form_id() );
	}

	/**
	 * Load Jetpack's record of a submission.
	 *
	 * @param int $feedback_id Feedback post ID.
	 * @return object|null Record, or null if Jetpack doesn't have one or fails to load it.
	 */
	private static function get_feedback( int $feedback_id ): ?object {
		$class_name = '\\Automattic\\Jetpack\\Forms\\ContactForm\\Feedback';

		if ( ! class_exists( $class_name ) || ! method_exists( $class_name, 'get' ) ) { // @phpstan-ignore function.alreadyNarrowedType (Analysis sees the test double. Older Jetpack versions lack this method.)
			return null;
		}

		try {
			$feedback = $class_name::get( $feedback_id );

			return is_object( $feedback ) ? $feedback : null;
		} catch ( \Throwable $exception ) {
			unset( $exception );
			return null;
		}
	}

	/**
	 * Get the saved form that a Jetpack form block shows.
	 *
	 * The parameter comes straight from a block filter, so it has no native type.
	 *
	 * @param array<string,mixed> $parsed_block Parsed block data.
	 * @return int Form ID, or 0 for any other block.
	 */
	private static function get_block_form_ref( $parsed_block ) {
		if ( 'jetpack/contact-form' !== ( $parsed_block['blockName'] ?? '' ) ) {
			return 0;
		}

		return absint( $parsed_block['attrs']['ref'] ?? 0 );
	}
}
