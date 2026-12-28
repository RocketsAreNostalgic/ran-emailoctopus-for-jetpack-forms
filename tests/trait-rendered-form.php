<?php
/**
 * Renders and sends a saved form the way Jetpack does.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

use RAN\EmailOctopusForJetpackForms\JetpackForms;

/**
 * Checks whether the plugin takes over a form, and sends one.
 */
trait RAN_EmailOctopus_For_Jetpack_Forms_Rendered_Form {
	/**
	 * Render one saved form, and see whether the plugin handles it.
	 *
	 * @param int $form_id Saved form ID.
	 * @return bool True if the plugin turned off Jetpack's AJAX for the form.
	 */
	private function is_handled_when_rendered( $form_id ) {
		$block = array(
			'blockName' => 'jetpack/contact-form',
			'attrs'     => array( 'ref' => $form_id ),
		);

		JetpackForms::before_render_block( null, $block );
		$handled = ! JetpackForms::disable_ajax_for_contact_form( true );
		$this->assertSame( '<form></form>', JetpackForms::finish_form( '<form></form>' ) );
		$this->assertTrue( JetpackForms::disable_ajax_for_contact_form( true ), 'The next form is not affected.' );

		return $handled;
	}

	/**
	 * Pass on the fields of a form that was sent, as Jetpack does before it sends the message.
	 *
	 * @param int                            $feedback_id Feedback post ID.
	 * @param array<int,array<string,mixed>> $fields Settings of each field.
	 * @return void
	 */
	private function send_fields( $feedback_id, $fields ) {
		do_action( 'grunion_after_feedback_post_inserted', $feedback_id, array_map( static fn( $attributes ) => (object) array( 'attributes' => $attributes ), $fields ), false, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Jetpack's own hook.
	}
}
