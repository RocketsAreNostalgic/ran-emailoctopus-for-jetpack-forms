<?php
/**
 * Jetpack Feedback contract used by portable integration tests.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace Automattic\Jetpack\Forms\ContactForm; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- Stands in for Jetpack's own class.

if ( ! class_exists( Feedback::class ) ) {
	/**
	 * Minimal Jetpack 15.5 Feedback contract used by integration tests.
	 */
	final class Feedback {
		/**
		 * Authoritative form IDs keyed by feedback post ID.
		 *
		 * @var array<int,int>
		 */
		public static $form_ids = array();

		/**
		 * Feedback post IDs sent from Jetpack's form preview.
		 *
		 * @var array<int,int>
		 */
		public static $tests = array();

		/**
		 * Feedback post ID.
		 *
		 * @var int
		 */
		private $post_id;

		/**
		 * Build a feedback record.
		 *
		 * @param int $post_id Feedback post ID.
		 */
		private function __construct( $post_id ) {
			$this->post_id = $post_id;
		}

		/**
		 * Load a feedback record.
		 *
		 * @param int $post_id Feedback post ID.
		 * @return self
		 */
		public static function get( $post_id ) {
			return new self( (int) $post_id );
		}

		/**
		 * Get the saved form the submission came from.
		 *
		 * @return int Form ID, or 0 if the test set none.
		 */
		public function get_form_id() {
			return (int) ( self::$form_ids[ $this->post_id ] ?? 0 );
		}

		/**
		 * Whether the form was sent from its preview. Jetpack 15.5 has no preview, or this method.
		 *
		 * @return bool
		 */
		public function is_test() {
			return in_array( $this->post_id, self::$tests, true );
		}
	}
}
