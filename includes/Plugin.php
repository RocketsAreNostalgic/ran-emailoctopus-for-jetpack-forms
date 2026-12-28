<?php
/**
 * RAN EmailOctopus for Jetpack Forms plugin coordinator.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace RAN\EmailOctopusForJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts each part of the plugin.
 */
final class Plugin {
	/**
	 * Save an empty set of profiles on first activation, and leave any existing settings alone.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Settings::initialize_store();
	}

	/**
	 * Add every WordPress hook this plugin uses, for the pattern, the forms and the settings page.
	 *
	 * @return void
	 */
	public static function register(): void {
		Patterns::register();
		JetpackForms::register();
		Admin::register();
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
	}

	/**
	 * Suggest wording for the site's privacy policy, under Settings → Privacy → Policy Guide.
	 *
	 * @return void
	 */
	public static function add_privacy_policy_content(): void {
		$content = '<p class="privacy-policy-tutorial">' .
			esc_html__( 'This plugin adds people to your EmailOctopus list when they tick a box on your Jetpack form. Change the wording below to list the details you send, and leave out the part about confirming if your list doesn’t ask people to. Your site’s record of each signup is kept with the form response, so deleting the response deletes that record too.', 'ran-emailoctopus-for-jetpack-forms' ) .
			'</p><p><strong class="privacy-policy-tutorial">' .
			esc_html__( 'Suggested text:', 'ran-emailoctopus-for-jetpack-forms' ) .
			'</strong> ' .
			esc_html__( 'If you tick the box to join our newsletter, we send your email address and name to EmailOctopus, the service that sends it for us. If you leave the box empty, nothing is sent to EmailOctopus. You may get an email asking you to confirm that you want to join. With the message you sent us, we keep a note of which list you asked to join and whether the signup worked.', 'ran-emailoctopus-for-jetpack-forms' ) .
			'</p><p>' .
			sprintf(
				/* translators: 1: EmailOctopus privacy policy address, 2: EmailOctopus terms address. */
				wp_kses_post( __( 'You can unsubscribe at any time, using the link in any newsletter. See EmailOctopus’s <a href="%1$s">privacy policy</a> and <a href="%2$s">terms</a>.', 'ran-emailoctopus-for-jetpack-forms' ) ),
				'https://emailoctopus.com/legal/privacy',
				'https://emailoctopus.com/legal/terms'
			) .
			'</p>';

		wp_add_privacy_policy_content( __( 'RAN EmailOctopus for Jetpack Forms', 'ran-emailoctopus-for-jetpack-forms' ), $content );
	}
}
