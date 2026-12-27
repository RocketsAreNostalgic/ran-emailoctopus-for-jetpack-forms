<?php
/**
 * Renders a saved form the way WordPress does.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

use RAN\EmailOctopusJetpackForms\JetpackForms;

/**
 * Checks whether the plugin takes over a form while Jetpack builds it.
 */
trait RAN_EmailOctopus_Jetpack_Forms_Rendered_Form {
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
}
