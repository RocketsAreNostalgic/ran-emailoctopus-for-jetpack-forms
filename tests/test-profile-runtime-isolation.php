<?php
/**
 * Profile-explicit rendering and submission coverage.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

use Automattic\Jetpack\Forms\ContactForm\Feedback;
use RAN\EmailOctopusForJetpackForms\JetpackForms;
use RAN\EmailOctopusForJetpackForms\Settings;
use RAN\EmailOctopusForJetpackForms\SubmissionMessages;

/**
 * Prove independent profiles cannot bleed or forge runtime context.
 */
class RAN_EmailOctopus_For_Jetpack_Forms_Profile_Runtime_Isolation_Test extends WP_UnitTestCase {
	use RAN_EmailOctopus_For_Jetpack_Forms_Rendered_Form;

	/**
	 * First immutable profile UUID.
	 */
	const PROFILE_A = '11111111-1111-4111-8111-111111111111';

	/**
	 * Second immutable profile UUID.
	 */
	const PROFILE_B = '22222222-2222-4222-8222-222222222222';

	/**
	 * Where Jetpack sends the visitor if the plugin leaves the form alone.
	 */
	const NATIVE_URL = 'https://example.org/native/';

	/**
	 * Reset integration and request state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION_NAME );
		delete_option( 'emailoctopus_api_key' );
		Feedback::$form_ids = array();
		Feedback::$tests    = array();
		$_GET               = array();
		$_POST              = array();
	}

	/**
	 * Unassigned forms retain native Jetpack markup and AJAX behavior.
	 *
	 * @return void
	 */
	public function test_unassigned_form_is_untouched_and_render_context_resets() {
		$form_id    = $this->create_saved_form();
		$unassigned = $this->create_saved_form();
		$success    = $this->create_success_page();

		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $success, 'list-alpha' ) ) );

		$this->assertTrue( $this->is_handled_when_rendered( $form_id ) );
		$this->assertFalse( $this->is_handled_when_rendered( $unassigned ) );
	}

	/**
	 * Corrupt duplicate ownership fails closed only for the shared form.
	 *
	 * @return void
	 */
	public function test_duplicate_ownership_isolates_only_conflicted_form() {
		$shared_form = $this->create_saved_form();
		$form_a      = $this->create_saved_form();
		$form_b      = $this->create_saved_form();
		$success     = $this->create_success_page();

		$this->store_profiles(
			array(
				self::PROFILE_A => $this->profile( 'Alpha', array( $shared_form, $form_a ), $success, 'list-alpha' ),
				self::PROFILE_B => $this->profile( 'Bravo', array( $shared_form, $form_b ), $success, 'list-bravo' ),
			)
		);

		$this->assertFalse( $this->is_handled_when_rendered( $shared_form ) );
		$this->assertSame( self::NATIVE_URL, $this->redirect( $shared_form ) );

		foreach ( array( $form_a, $form_b ) as $form_id ) {
			$this->assertTrue( $this->is_handled_when_rendered( $form_id ) );
			$this->assertStringStartsWith( get_permalink( $success ), $this->redirect( $form_id ) );
		}
	}

	/**
	 * A form from a page saved before the signup existed still signs the visitor up.
	 *
	 * The visitor's copy can come from a page cache, so it has nothing from this plugin in it.
	 *
	 * @return void
	 */
	public function test_form_from_a_page_older_than_the_signup_is_accepted() {
		$form_id = $this->create_saved_form();
		$this->assertFalse( $this->is_handled_when_rendered( $form_id ), 'The visitor opens the page.' );

		$success = $this->create_success_page();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $success, 'list-alpha' ) ) );
		$api      = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'list-alpha' );
		$feedback = $this->submit(
			$form_id,
			array(
				'1_Email'   => 'reader@example.com',
				'2_Consent' => 'Yes',
			)
		);
		$api->stop();

		$this->assertCount( 1, $api->contacts() );
		$this->assertSame( 'subscribed', get_post_meta( $feedback, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertStringStartsWith( get_permalink( $success ), JetpackForms::redirect_contact_form( self::NATIVE_URL, 0, $feedback ) );
	}

	/**
	 * Trying out a form in Jetpack's preview adds nobody, and stays on Jetpack's own page.
	 *
	 * @return void
	 */
	public function test_form_preview_signs_nobody_up() {
		$form_id = $this->create_saved_form();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' ) ) );
		$api         = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'list-alpha' );
		$feedback_id = self::factory()->post->create();

		Feedback::$form_ids[ $feedback_id ] = $form_id;
		Feedback::$tests                    = array( $feedback_id );
		$this->send_fields(
			$feedback_id,
			array(
				array(
					'label' => 'Consent',
					'type'  => 'checkbox',
				),
			)
		);
		JetpackForms::subscribe_newsletter_opt_in(
			$feedback_id,
			array(),
			'',
			'',
			array(),
			array(
				'1_Email'   => 'reader@example.com',
				'2_Consent' => 'Yes',
			),
			array()
		);
		$api->stop();

		$this->assertSame( array(), $api->contacts() );
		$this->assertSame( self::NATIVE_URL, JetpackForms::redirect_contact_form( self::NATIVE_URL, 0, $feedback_id ) );
	}

	/**
	 * Only Jetpack's record says which form was sent, whatever else is in the request.
	 *
	 * @return void
	 */
	public function test_response_without_a_saved_form_is_left_to_jetpack() {
		$form_id = $this->create_saved_form();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' ) ) );
		$_POST = array(
			'ran_emailoctopus_for_jetpack_forms_profile'  => self::PROFILE_A,
			'ran_emailoctopus_for_jetpack_forms_form_ref' => (string) $form_id,
		);

		$this->assertSame( self::NATIVE_URL, $this->redirect( 0 ) );
		$this->assertSame( self::NATIVE_URL, JetpackForms::redirect_contact_form( self::NATIVE_URL, 0, 0 ) );
	}

	/**
	 * A form is left to Jetpack once its profile, ownership or target disappears.
	 *
	 * @dataProvider stale_context_provider
	 *
	 * @param string $mutation Stored state mutation.
	 * @return void
	 */
	public function test_form_without_a_working_signup_is_left_to_jetpack( $mutation ) {
		$form_id = $this->create_saved_form();
		$success = $this->create_success_page();
		$profile = $this->profile( 'Alpha', array( $form_id ), $success, 'list-alpha' );

		$this->store_profiles( array( self::PROFILE_A => $profile ) );
		$this->assertStringStartsWith( get_permalink( $success ), $this->redirect( $form_id ) );

		if ( 'deleted_profile' === $mutation ) {
			$this->store_profiles( array() );
		} elseif ( 'removed_form' === $mutation ) {
			$profile['form_ids'] = array();
			$this->store_profiles( array( self::PROFILE_A => $profile ) );
		} elseif ( 'draft_form' === $mutation ) {
			wp_update_post(
				array(
					'ID'          => $form_id,
					'post_status' => 'draft',
				)
			);
		} else {
			wp_update_post(
				array(
					'ID'           => $form_id,
					'post_content' => '<!-- wp:paragraph --><p>Broken</p><!-- /wp:paragraph -->',
				)
			);
		}

		$this->assertSame( self::NATIVE_URL, $this->redirect( $form_id ) );
	}

	/**
	 * Stored state invalidations rejected by the runtime.
	 *
	 * @return array<string,array{string}>
	 */
	public function stale_context_provider() {
		return array(
			'deleted profile' => array( 'deleted_profile' ),
			'removed form'    => array( 'removed_form' ),
			'draft form'      => array( 'draft_form' ),
			'malformed form'  => array( 'malformed_form' ),
		);
	}

	/**
	 * Destinations, field mappings, consent, and redirects stay profile-local.
	 *
	 * @return void
	 */
	public function test_distinct_profile_subscription_configuration_does_not_bleed() {
		$form_a    = $this->create_saved_form( 'Email Alpha', 'Consent Alpha', 'Name Alpha' );
		$form_b    = $this->create_saved_form( 'Email Bravo', 'Consent Bravo', 'Name Bravo' );
		$success_a = $this->create_success_page();
		$success_b = $this->create_success_page();
		$profile_a = $this->profile( 'Alpha', array( $form_a ), $success_a, 'list-alpha', 'email_alpha', 'consent_alpha', 'name_alpha', 'AlphaName' );
		$profile_b = $this->profile( 'Bravo', array( $form_b ), $success_b, 'list-bravo', 'email_bravo', 'consent_bravo', 'name_bravo', 'BravoName' );

		$this->store_profiles(
			array(
				self::PROFILE_A => $profile_a,
				self::PROFILE_B => $profile_b,
			)
		);
		$api = new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double();
		$api->with_list(
			'list-alpha',
			'List',
			true,
			array(
				array(
					'tag'  => 'AlphaName',
					'type' => 'text',
				),
			)
		);
		$api->with_list(
			'list-bravo',
			'List',
			true,
			array(
				array(
					'tag'  => 'BravoName',
					'type' => 'text',
				),
			)
		);

		$feedback_a = $this->submit(
			$form_a,
			array(
				'1_Email Alpha'   => 'alpha@example.com',
				'2_Consent Alpha' => 'Yes',
				'3_Name Alpha'    => 'Alice Alpha',
			)
		);
		$feedback_b = $this->submit(
			$form_b,
			array(
				'1_Email Bravo'   => 'bravo@example.com',
				'2_Consent Bravo' => 'Yes',
				'3_Name Bravo'    => 'Bob Bravo',
			)
		);

		$api->stop();

		$requests = $api->contacts();
		$this->assertCount( 2, $requests );
		$this->assertStringContainsString( '/lists/list-alpha/contacts', $requests[0]['path'] );
		$this->assertSame( 'alpha@example.com', $requests[0]['body']['email_address'] );
		$this->assertSame( array( 'AlphaName' => 'Alice Alpha' ), $requests[0]['body']['fields'] );
		$this->assertStringContainsString( '/lists/list-bravo/contacts', $requests[1]['path'] );
		$this->assertSame( 'bravo@example.com', $requests[1]['body']['email_address'] );
		$this->assertSame( array( 'BravoName' => 'Bob Bravo' ), $requests[1]['body']['fields'] );

		$this->assertStringStartsWith( get_permalink( $success_a ), JetpackForms::redirect_contact_form( self::NATIVE_URL, 0, $feedback_a ) );
		$this->assertStringStartsWith( get_permalink( $success_b ), JetpackForms::redirect_contact_form( self::NATIVE_URL, 0, $feedback_b ) );
	}

	/**
	 * A response keeps the list its sender agreed to join, even if the signup's list changes later.
	 *
	 * @return void
	 */
	public function test_response_keeps_the_list_its_sender_agreed_to_join() {
		$form_id = $this->create_saved_form();
		$success = $this->create_success_page();
		$values  = array(
			'1_Email'   => 'reader@example.com',
			'2_Consent' => 'Yes',
		);
		$api     = new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double();
		$api->with_list( 'list-alpha' );
		$api->with_list( 'list-bravo' );

		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $success, 'list-alpha' ) ) );
		$first    = $this->submit( $form_id, $values );
		$no_email = $this->submit( $form_id, array( '2_Consent' => 'Yes' ) );
		$unticked = $this->submit( $form_id, array( '1_Email' => 'reader@example.com' ) );

		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $success, 'list-bravo' ) ) );
		$second = $this->submit( $form_id, $values );
		$api->stop();

		$this->assertSame( 'list-alpha', get_post_meta( $first, '_ran_emailoctopus_subscription_list_id', true ) );
		$this->assertSame( 'list-alpha', get_post_meta( $no_email, '_ran_emailoctopus_subscription_list_id', true ) );
		$this->assertFalse( metadata_exists( 'post', $unticked, '_ran_emailoctopus_subscription_list_id' ) );
		$this->assertSame( 'list-bravo', get_post_meta( $second, '_ran_emailoctopus_subscription_list_id', true ) );
	}

	/**
	 * A missing required source prevents only that form's EmailOctopus request.
	 *
	 * @return void
	 */
	public function test_missing_configured_source_blocks_only_affected_form() {
		$broken_form = $this->create_saved_form( 'Email', 'Consent', 'Other name' );
		$valid_form  = $this->create_saved_form( 'Email', 'Consent', 'Name' );
		$success     = $this->create_success_page();
		$profile_a   = $this->profile( 'Broken', array( $broken_form ), $success, 'list-broken', 'email', 'consent', 'name', 'Name' );
		$profile_b   = $this->profile( 'Valid', array( $valid_form ), $success, 'list-valid', 'email', 'consent', 'name', 'Name' );

		$this->store_profiles(
			array(
				self::PROFILE_A => $profile_a,
				self::PROFILE_B => $profile_b,
			)
		);
		$api = new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double();
		$api->with_list(
			'list-broken',
			'List',
			false,
			array(
				array(
					'tag'  => 'Name',
					'type' => 'text',
				),
			)
		);
		$api->with_list(
			'list-valid',
			'List',
			false,
			array(
				array(
					'tag'  => 'Name',
					'type' => 'text',
				),
			)
		);

		$broken_feedback = $this->submit(
			$broken_form,
			array(
				'1_Email'      => 'broken@example.com',
				'2_Consent'    => 'Yes',
				'3_Other name' => 'No Mapping',
			)
		);
		$valid_feedback  = $this->submit(
			$valid_form,
			array(
				'1_Email'   => 'valid@example.com',
				'2_Consent' => 'Yes',
				'3_Name'    => 'Valid Mapping',
			)
		);

		$api->stop();

		$this->assertCount( 1, $api->contacts() );
		$this->assertSame( '', get_post_meta( $broken_feedback, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertFalse( metadata_exists( 'post', $broken_feedback, '_ran_emailoctopus_subscription_list_id' ) );
		$this->assertSame( 'subscribed', get_post_meta( $valid_feedback, '_ran_emailoctopus_subscription_status', true ) );
	}

	/**
	 * A missing source isolates one form without pausing a compatible profile peer.
	 *
	 * @return void
	 */
	public function test_missing_source_blocks_only_affected_form_inside_one_profile() {
		$broken_form = $this->create_saved_form( 'Email', 'Consent', 'Other name' );
		$valid_form  = $this->create_saved_form( 'Email', 'Consent', 'Name' );
		$success     = $this->create_success_page();
		$profile     = $this->profile( 'Shared', array( $broken_form, $valid_form ), $success, 'list-shared', 'email', 'consent', 'name', 'Name' );

		$this->store_profiles( array( self::PROFILE_A => $profile ) );
		$api = new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double();
		$api->with_list(
			'list-shared',
			'List',
			false,
			array(
				array(
					'tag'  => 'Name',
					'type' => 'text',
				),
			)
		);

		$broken_feedback = $this->submit(
			$broken_form,
			array(
				'1_Email'      => 'broken@example.com',
				'2_Consent'    => 'Yes',
				'3_Other name' => 'No Mapping',
			)
		);
		$valid_feedback  = $this->submit(
			$valid_form,
			array(
				'1_Email'   => 'valid@example.com',
				'2_Consent' => 'Yes',
				'3_Name'    => 'Valid Mapping',
			)
		);

		$api->stop();

		$this->assertCount( 1, $api->contacts() );
		$this->assertSame( '', get_post_meta( $broken_feedback, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertSame( 'subscribed', get_post_meta( $valid_feedback, '_ran_emailoctopus_subscription_status', true ) );
	}

	/**
	 * Blank optional mapped values are omitted without blocking subscription.
	 *
	 * @return void
	 */
	public function test_blank_optional_mapped_value_is_omitted_from_payload() {
		$form_id = $this->create_saved_form();
		$success = $this->create_success_page();
		$profile = $this->profile( 'Alpha', array( $form_id ), $success, 'list-alpha' );

		$this->store_profiles( array( self::PROFILE_A => $profile ) );
		$api = new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double();
		$api->with_list(
			'list-alpha',
			'List',
			true,
			array(
				array(
					'tag'  => 'Name',
					'type' => 'text',
				),
			)
		);
		$this->submit(
			$form_id,
			array(
				'1_Email'   => 'reader@example.com',
				'2_Consent' => 'Yes',
				'3_Name'    => '',
			)
		);
		$api->stop();

		$this->assertCount( 1, $api->contacts() );
		$this->assertArrayNotHasKey( 'fields', $api->contacts()[0]['body'] );
	}

	/**
	 * When EmailOctopus refuses a field, the response records both the signup and the reason.
	 *
	 * @return void
	 */
	public function test_refused_field_is_recorded_with_the_signup() {
		$form_id = $this->create_saved_form();
		$profile = $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' );
		$this->store_profiles( array( self::PROFILE_A => $profile ) );
		$fields = array(
			array(
				'tag'  => array_key_first( $profile['field_map'] ),
				'type' => 'text',
			),
		);
		$api    = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'list-alpha', 'List', false, $fields );
		$refuse = static fn( $response, $args ) => str_contains( (string) ( $args['body'] ?? '' ), '"fields"' ) ? RAN_EmailOctopus_For_Jetpack_Forms_Api_Double::problem( 422, 'Unprocessable content.', '/fields/Name' ) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 2 );

		$feedback = $this->submit(
			$form_id,
			array(
				'1_Email'   => 'reader@example.com',
				'2_Consent' => 'Yes',
				'3_Name'    => 'Ada',
			)
		);

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertSame( 'subscribed', get_post_meta( $feedback, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertStringContainsString( '/fields/Name', get_post_meta( $feedback, '_ran_emailoctopus_subscription_error', true )['message'] );
	}

	/**
	 * A ticked box without a usable address records a failure and its reason, and contacts nobody.
	 *
	 * @testWith [""]
	 *           ["not an address"]
	 *
	 * @param string $email Submitted email address.
	 * @return void
	 */
	public function test_missing_email_address_is_recorded_as_the_reason( $email ) {
		$form_id = $this->create_saved_form();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' ) ) );
		$api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'list-alpha' );

		$feedback = $this->submit(
			$form_id,
			array(
				'1_Email'   => $email,
				'2_Consent' => 'Yes',
				'3_Name'    => 'Ada',
			)
		);

		$api->stop();
		$this->assertSame( array(), $api->requests );
		$this->assertSame( 'failed', get_post_meta( $feedback, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertSame(
			array(
				'code'    => 'ran_emailoctopus_for_jetpack_forms_invalid_email',
				'message' => 'The form was sent without a valid email address.',
			),
			get_post_meta( $feedback, '_ran_emailoctopus_subscription_error', true )
		);
	}

	/**
	 * An incomplete destination skips EmailOctopus without recording an outcome.
	 *
	 * @return void
	 */
	public function test_missing_effective_destination_has_no_emailoctopus_side_effect() {
		$form_id                = $this->create_saved_form();
		$success                = $this->create_success_page();
		$profile                = $this->profile( 'Incomplete', array( $form_id ), $success, 'unused-list' );
		$profile['destination'] = array(
			'type' => '',
			'id'   => '',
		);

		$this->store_profiles( array( self::PROFILE_A => $profile ) );
		update_option( 'emailoctopus_api_key', 'test-api-key' );
		$request_count = 0;
		$http_mock     = static function ( $preempt ) use ( &$request_count ) {
			++$request_count;
			return $preempt;
		};
		add_filter( 'pre_http_request', $http_mock );

		$feedback_id = $this->submit(
			$form_id,
			array(
				'1_Email'   => 'reader@example.com',
				'2_Consent' => 'Yes',
				'3_Name'    => 'Reader',
			)
		);

		remove_filter( 'pre_http_request', $http_mock );
		$this->assertSame( 0, $request_count );
		$this->assertSame( '', get_post_meta( $feedback_id, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertSame( '', get_post_meta( $feedback_id, '_ran_emailoctopus_subscription_error', true ) );
	}

	/**
	 * An invalid success target leaves Jetpack rendering and AJAX untouched.
	 *
	 * @dataProvider invalid_success_target_provider
	 *
	 * @param string $invalidity Invalid success target kind.
	 * @return void
	 */
	public function test_invalid_success_target_preserves_native_jetpack_handling( $invalidity ) {
		$form_id = $this->create_saved_form();

		if ( 'draft' === $invalidity ) {
			$success_id = self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_status' => 'draft',
				)
			);
		} else {
			$success_id = self::factory()->post->create(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
				)
			);
		}

		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Invalid success', array( $form_id ), $success_id, 'list-alpha' ) ) );

		$this->assertFalse( $this->is_handled_when_rendered( $form_id ) );
		$this->assertSame( self::NATIVE_URL, $this->redirect( $form_id ) );
	}

	/**
	 * Invalid success target fixtures.
	 *
	 * @return array<string,array{string}>
	 */
	public function invalid_success_target_provider() {
		return array(
			'draft page'         => array( 'draft' ),
			'published non-page' => array( 'wrong_type' ),
		);
	}

	/**
	 * An answer given on an older copy of the form isn't read as a ticked box.
	 *
	 * The saved form now has a checkbox, but the visitor's copy had a radio field.
	 *
	 * @return void
	 */
	public function test_answer_from_an_older_form_is_not_consent() {
		$form_id = $this->create_saved_form();
		$success = $this->create_success_page();

		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $success, 'list-alpha' ) ) );
		update_option( 'emailoctopus_api_key', 'test-api-key' );
		$request_count = 0;
		$http_mock     = static function () use ( &$request_count ) {
			++$request_count;
			return new WP_Error( 'unexpected_request' );
		};
		add_filter( 'pre_http_request', $http_mock );
		$values = array(
			'1_Email'   => 'reader@example.com',
			'2_Consent' => 'Nein',
		);
		$this->submit( $form_id, $values, 'publish', 'radio' );
		$this->assertSame( 0, $request_count );

		$this->submit( $form_id, array_merge( $values, array( '2_Consent' => 'Ja' ) ) );
		$this->assertSame( 1, $request_count );
		remove_filter( 'pre_http_request', $http_mock );
	}

	/**
	 * Spam and trash feedback never reach EmailOctopus.
	 *
	 * @dataProvider rejected_status_provider
	 *
	 * @param string $status Rejected feedback status.
	 * @return void
	 */
	public function test_spam_and_trash_feedback_never_reach_emailoctopus( $status ) {
		$form_id = $this->create_saved_form();
		$success = $this->create_success_page();

		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $success, 'list-alpha' ) ) );
		update_option( 'emailoctopus_api_key', 'test-api-key' );
		$request_count = 0;
		$http_mock     = static function ( $preempt ) use ( &$request_count ) {
			++$request_count;
			return $preempt;
		};
		add_filter( 'pre_http_request', $http_mock );

		$feedback = $this->submit(
			$form_id,
			array(
				'1_Email'   => 'reader@example.com',
				'2_Consent' => 'Yes',
			),
			$status
		);

		remove_filter( 'pre_http_request', $http_mock );
		$this->assertSame( 0, $request_count );
		$this->assertFalse( metadata_exists( 'post', $feedback, '_ran_emailoctopus_subscription_list_id' ) );
	}

	/**
	 * Rejected Jetpack feedback statuses.
	 *
	 * @return array<string,array{string}>
	 */
	public function rejected_status_provider() {
		return array(
			'Akismet spam' => array( 'spam' ),
			'trash'        => array( 'trash' ),
		);
	}

	/**
	 * Persist a canonical profile store.
	 *
	 * @param array<string,array<string,mixed>> $profiles Profiles keyed by UUID.
	 * @return void
	 */
	private function store_profiles( $profiles ) {
		update_option(
			Settings::OPTION_NAME,
			array(
				'schema_version' => 1,
				'revision'       => 1,
				'profiles'       => $profiles,
			)
		);
	}

	/**
	 * Build one canonical profile fixture.
	 *
	 * @param string         $label          Profile label.
	 * @param array<int,int> $form_ids       Saved forms.
	 * @param int            $success_page   Success page.
	 * @param string         $list_id        Destination list.
	 * @param string         $email_source   Email source.
	 * @param string         $consent_source Consent source.
	 * @param string         $custom_source  Custom source.
	 * @param string         $custom_tag     Destination field tag.
	 * @return array<string,mixed>
	 */
	private function profile( $label, $form_ids, $success_page, $list_id, $email_source = 'email', $consent_source = 'consent', $custom_source = 'name', $custom_tag = 'Name' ) {
		return array(
			'revision'        => 1,
			'label'           => $label,
			'form_ids'        => $form_ids,
			'destination'     => array(
				'type' => 'list',
				'id'   => $list_id,
			),
			'email_source'    => $email_source,
			'consent_source'  => $consent_source,
			'field_map'       => array(
				$custom_tag => array(
					'source'    => $custom_source,
					'transform' => 'as_is',
				),
			),
			'success_page_id' => $success_page,
			'messages'        => array(
				'pending'    => $label . ' pending',
				'subscribed' => $label . ' subscribed',
				'existing'   => $label . ' existing',
				'failed'     => $label . ' failed',
			),
		);
	}

	/**
	 * Create a structurally valid saved Jetpack form.
	 *
	 * @param string $email_label   Email label.
	 * @param string $consent_label Consent label.
	 * @param string $custom_label  Custom field label.
	 * @return int
	 */
	private function create_saved_form( $email_label = 'Email', $consent_label = 'Consent', $custom_label = 'Name' ) {
		$fields = '<!-- wp:jetpack/field-email --><div><!-- wp:jetpack/label {"label":"' . esc_attr( $email_label ) . '"} /--></div><!-- /wp:jetpack/field-email -->'
			. '<!-- wp:jetpack/field-checkbox --><div><!-- wp:jetpack/label {"label":"' . esc_attr( $consent_label ) . '"} /--></div><!-- /wp:jetpack/field-checkbox -->'
			. '<!-- wp:jetpack/field-name --><div><!-- wp:jetpack/label {"label":"' . esc_attr( $custom_label ) . '"} /--></div><!-- /wp:jetpack/field-name -->';

		return self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:jetpack/contact-form --><div class="wp-block-jetpack-contact-form">' . $fields . '</div><!-- /wp:jetpack/contact-form -->',
			)
		);
	}

	/**
	 * Create one published success page.
	 *
	 * @return int
	 */
	private function create_success_page() {
		return self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Get the address a visitor is sent to after sending a form.
	 *
	 * @param int $form_id Saved form ID that Jetpack recorded.
	 * @return string
	 */
	private function redirect( $form_id ) {
		$feedback_id                        = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Feedback::$form_ids[ $feedback_id ] = $form_id;

		return JetpackForms::redirect_contact_form( self::NATIVE_URL, 0, $feedback_id );
	}

	/**
	 * Submit one form through the post-send hook.
	 *
	 * @param int                 $form_id      Saved form ID.
	 * @param array<string,mixed> $values       Submitted values.
	 * @param string              $status       Feedback status.
	 * @param string              $consent_type Type of the submitted consent field.
	 * @return int
	 */
	private function submit( $form_id, $values, $status = 'publish', $consent_type = 'checkbox' ) {
		$feedback_id = self::factory()->post->create( array( 'post_status' => $status ) );

		Feedback::$form_ids[ $feedback_id ] = $form_id;
		$this->send_fields(
			$feedback_id,
			array_map(
				static fn( $key ) => array(
					'label' => substr( $key, 2 ),
					'type'  => 0 === strpos( $key, '2_' ) ? $consent_type : 'text',
				),
				array_keys( $values )
			)
		);
		JetpackForms::subscribe_newsletter_opt_in( $feedback_id, array(), '', '', array(), $values, array() );

		return $feedback_id;
	}
}
