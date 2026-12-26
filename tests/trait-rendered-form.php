<?php
/**
 * Hidden fields from a rendered form.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

use RAN\EmailOctopusJetpackForms\JetpackForms;

/**
 * Gets what a visitor's browser would send back, from the page and not from a copy of the signing code.
 */
trait RAN_EmailOctopus_Jetpack_Forms_Rendered_Form {
	/**
	 * Render minimal form HTML inside one saved-form reference context.
	 *
	 * @param int $form_id Saved form ID.
	 * @return string
	 */
	private function render_form_html( $form_id ) {
		$block = array(
			'blockName' => 'jetpack/contact-form',
			'attrs'     => array( 'ref' => $form_id ),
		);

		JetpackForms::before_render_block( null, $block );
		$html = JetpackForms::mark_target_form_submission( '<form></form>' );
		JetpackForms::after_render_block( '', $block );

		return $html;
	}

	/**
	 * Extract hidden fields from rendered form HTML.
	 *
	 * @param string $html Form HTML.
	 * @return array<string,string>
	 */
	private function context_from_html( $html ) {
		preg_match_all( '/name="([^"]+)" value="([^"]*)"/', $html, $matches, PREG_SET_ORDER );
		$context = array();

		foreach ( $matches as $match ) {
			$context[ $match[1] ] = html_entity_decode( $match[2], ENT_QUOTES );
		}

		return $context;
	}
}
