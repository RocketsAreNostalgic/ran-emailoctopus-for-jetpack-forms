<?php
/**
 * Privacy wording coverage.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

use RAN\EmailOctopusForJetpackForms\Patterns;
use RAN\EmailOctopusForJetpackForms\Plugin;

/**
 * Check the wording offered for the privacy policy, and the note in the ready-made form.
 */
class RAN_EmailOctopus_For_Jetpack_Forms_Privacy_Text_Test extends WP_UnitTestCase {
	/**
	 * The Policy Guide gets this plugin's suggested text, with links to EmailOctopus's terms.
	 *
	 * @return void
	 */
	public function test_policy_guide_has_suggested_text() {
		$this->assertNotFalse( has_action( 'admin_init', array( Plugin::class, 'add_privacy_policy_content' ) ) );

		set_current_screen( 'dashboard' );
		$this->run_only( array( Plugin::class, 'add_privacy_policy_content' ) );

		$text = '';
		foreach ( WP_Privacy_Policy_Content::get_suggested_policy_text() as $section ) {
			if ( 'RAN EmailOctopus for Jetpack Forms' === $section['plugin_name'] ) {
				$text = $section['policy_text'];
			}
		}

		$this->assertStringContainsString( 'If you leave the box empty, nothing is sent to EmailOctopus.', $text );
		$this->assertStringContainsString( 'deleting the response deletes that record too.', $text );
		$this->assertStringContainsString( 'href="https://emailoctopus.com/legal/privacy"', $text );
		$this->assertStringContainsString( 'href="https://emailoctopus.com/legal/terms"', $text );
	}

	/**
	 * Without a privacy policy page, the note under the box has no link.
	 *
	 * @return void
	 */
	public function test_form_note_without_a_privacy_policy() {
		update_option( 'wp_page_for_privacy_policy', 0 );

		$note = $this->form_note();

		$this->assertStringContainsString( 'You can unsubscribe at any time.', $note );
		$this->assertStringNotContainsString( '<a ', $note );
	}

	/**
	 * A privacy policy that isn't published yet isn't linked.
	 *
	 * @return void
	 */
	public function test_form_note_ignores_a_draft_privacy_policy() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		update_option( 'wp_page_for_privacy_policy', $page_id );

		$this->assertStringNotContainsString( '<a ', $this->form_note() );
	}

	/**
	 * A published privacy policy is linked, and the checkbox keeps a plain label.
	 *
	 * @return void
	 */
	public function test_form_note_links_a_published_privacy_policy() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wp_page_for_privacy_policy', $page_id );

		$this->assertStringContainsString( 'You can unsubscribe at any time. <a href="' . esc_url( get_permalink( $page_id ) ) . '">Read our privacy policy</a>', $this->form_note() );
		$this->assertStringContainsString( '"label":"Join our newsletter!"', Patterns::get_contact_form_content() );
	}

	/**
	 * Run one callback as `admin_init`, which WordPress requires for policy text.
	 *
	 * @param callable $callback Callback.
	 * @return void
	 */
	private function run_only( $callback ) {
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', $callback );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
	}

	/**
	 * Get the paragraph that follows the checkbox inside the ready-made form.
	 *
	 * @return string
	 */
	private function form_note() {
		$form = parse_blocks( Patterns::get_contact_form_content() )[0];
		$last = '';

		foreach ( $form['innerBlocks'] as $block ) {
			if ( 'core/paragraph' === $block['blockName'] ) {
				$this->assertSame( 'jetpack/field-checkbox', $last );
				return $block['innerHTML'];
			}
			$last = $block['blockName'];
		}

		$this->fail( 'The form has no note.' );
	}
}
