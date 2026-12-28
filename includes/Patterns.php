<?php
/**
 * Block pattern registration.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace RAN\EmailOctopusForJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Offers a starter contact form with a newsletter checkbox.
 */
final class Patterns {
	/**
	 * Pattern slug.
	 */
	private const CONTACT_FORM_PATTERN = 'ran-emailoctopus-for-jetpack-forms/contact-form';

	/**
	 * Pattern category owned by this plugin.
	 */
	private const PATTERN_CATEGORY = 'ran-emailoctopus-for-jetpack-forms';

	/**
	 * Register the pattern on `init`, or at once if `init` has already run.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
			self::register_patterns();
			return;
		}

		add_action( 'init', array( __CLASS__, 'register_patterns' ), 20 );
	}

	/**
	 * Add the starter form and its category to the block inserter.
	 *
	 * A pattern already registered under the same name is replaced, so calling this twice is safe.
	 *
	 * @return void
	 */
	public static function register_patterns(): void {
		register_block_pattern_category(
			self::PATTERN_CATEGORY,
			array(
				'label' => __( 'RAN EmailOctopus Forms', 'ran-emailoctopus-for-jetpack-forms' ),
			)
		);

		if ( \WP_Block_Patterns_Registry::get_instance()->is_registered( self::CONTACT_FORM_PATTERN ) ) {
			unregister_block_pattern( self::CONTACT_FORM_PATTERN );
		}

		register_block_pattern(
			self::CONTACT_FORM_PATTERN,
			array(
				'title'         => __( 'Contact Newsletter Form', 'ran-emailoctopus-for-jetpack-forms' ),
				'description'   => __( 'Jetpack contact form with name, email, message, and newsletter opt-in checkbox.', 'ran-emailoctopus-for-jetpack-forms' ),
				'categories'    => array( self::PATTERN_CATEGORY ),
				'keywords'      => array( 'contact', 'form', 'newsletter', 'emailoctopus' ),
				'content'       => self::get_contact_form_content(),
				'viewportWidth' => 720,
			)
		);
	}

	/**
	 * Build the starter form's block markup, with its labels in the site's language.
	 *
	 * The privacy note is a separate paragraph, because the checkbox's label is also its key.
	 *
	 * @return string Serialized Jetpack form block with name, email, message and newsletter fields.
	 */
	public static function get_contact_form_content(): string {
		$name_label        = wp_json_encode( __( 'Name', 'ran-emailoctopus-for-jetpack-forms' ) );
		$email_label       = wp_json_encode( __( 'Email', 'ran-emailoctopus-for-jetpack-forms' ) );
		$message_label     = wp_json_encode( __( 'Message', 'ran-emailoctopus-for-jetpack-forms' ) );
		$newsletter_label  = wp_json_encode( __( 'Join our newsletter!', 'ran-emailoctopus-for-jetpack-forms' ) );
		$label_placeholder = wp_json_encode( __( 'Add label...', 'ran-emailoctopus-for-jetpack-forms' ) );
		$submit_label      = esc_html__( 'Contact us', 'ran-emailoctopus-for-jetpack-forms' );
		$privacy_note      = esc_html__( 'We use EmailOctopus to send our newsletter. You can unsubscribe at any time.', 'ran-emailoctopus-for-jetpack-forms' );
		$privacy_url       = get_privacy_policy_url();

		if ( '' !== $privacy_url ) {
			/* translators: %s: address of the site's privacy policy. */
			$privacy_note = sprintf( wp_kses_post( __( 'We use EmailOctopus to send our newsletter. You can unsubscribe at any time. <a href="%s">Read our privacy policy</a>', 'ran-emailoctopus-for-jetpack-forms' ) ), esc_url( $privacy_url ) );
		}

		return trim(
			sprintf(
				'<!-- wp:jetpack/contact-form {"jetpackCRM":false,"variationName":"default","salesforceData":{"organizationId":"","sendToSalesforce":false},"mailpoet":{"listId":null,"listName":null,"enabledForForm":false},"layout":{"type":"flex","flexWrap":"nowrap","orientation":"vertical","justifyContent":"left","verticalAlignment":"top"}} -->
	<div class="wp-block-jetpack-contact-form"><!-- wp:jetpack/field-name {"required":true,"fieldVariant":"name"} -->
	<div><!-- wp:jetpack/label {"label":%1$s} /-->

<!-- wp:jetpack/input /--></div>
<!-- /wp:jetpack/field-name -->

<!-- wp:jetpack/field-email {"required":true} -->
<div><!-- wp:jetpack/label {"label":%2$s} /-->

<!-- wp:jetpack/input /--></div>
<!-- /wp:jetpack/field-email -->

<!-- wp:jetpack/field-textarea -->
<div><!-- wp:jetpack/label {"label":%3$s} /-->

<!-- wp:jetpack/input {"type":"textarea"} /--></div>
<!-- /wp:jetpack/field-textarea -->

<!-- wp:jetpack/field-checkbox {"className":"is-style-list"} -->
<div><!-- wp:jetpack/option {"placeholder":%4$s,"label":%5$s,"isStandalone":true} /--></div>
<!-- /wp:jetpack/field-checkbox -->

<!-- wp:paragraph {"fontSize":"small"} -->
<p class="has-small-font-size">%7$s</p>
<!-- /wp:paragraph -->

<!-- wp:button {"tagName":"button","type":"submit"} -->
<div class="wp-block-button"><button type="submit" class="wp-block-button__link wp-element-button">%6$s</button></div>
<!-- /wp:button --></div>
				<!-- /wp:jetpack/contact-form -->',
				$name_label,
				$email_label,
				$message_label,
				$label_placeholder,
				$newsletter_label,
				$submit_label,
				$privacy_note
			)
		);
	}
}
