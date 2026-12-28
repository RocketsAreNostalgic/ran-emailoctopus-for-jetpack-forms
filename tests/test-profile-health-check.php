<?php
/**
 * Profile-explicit diagnostics and health-cache coverage.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

use RAN\EmailOctopusForJetpackForms\EmailOctopusApi;
use RAN\EmailOctopusForJetpackForms\HealthCheck;
use RAN\EmailOctopusForJetpackForms\Settings;
use RAN\EmailOctopusForJetpackForms\SubmissionMessages;

/**
 * Prove diagnostics remain isolated, explicit, and safe for index rendering.
 */
class RAN_EmailOctopus_For_Jetpack_Forms_Profile_Health_Check_Test extends WP_UnitTestCase {
	/**
	 * First immutable profile UUID.
	 */
	const PROFILE_A = '11111111-1111-4111-8111-111111111111';

	/**
	 * Second immutable profile UUID.
	 */
	const PROFILE_B = '22222222-2222-4222-8222-222222222222';

	/**
	 * Reset canonical and provider state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION_NAME );
		delete_option( 'emailoctopus_api_key' );
	}

	/**
	 * Index summaries are local and report complete per-profile coverage.
	 *
	 * @return void
	 */
	public function test_profile_summary_is_read_only_and_performs_no_remote_calls() {
		$form_id = $this->create_saved_form( 'Alpha form' );
		$page_id = $this->create_success_page();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $page_id, 'list-alpha' ) ) );
		update_option( 'emailoctopus_api_key', 'test-key' );

		$requests = 0;
		$filter   = static function ( $preempt ) use ( &$requests ) {
			++$requests;
			return $preempt;
		};
		add_filter( 'pre_http_request', $filter );
		$result = HealthCheck::get_profile_summary( self::PROFILE_A );
		remove_filter( 'pre_http_request', $filter );

		$this->assertIsArray( $result );
		$this->assertSame( 0, $requests );
		$this->assertSame( 'healthy', $result['overall'] );
		$this->assertSame( 1, $result['selected_count'] );
		$this->assertSame( 1, $result['routing_count'] );
		$this->assertSame( 1, $result['subscription_count'] );
		$this->assertSame( 0, $result['checked_at'] );
		$this->assertSame( 'pass', $this->find_row( $result['global_checks'], 'Jetpack feedback identity' )['status'] );
		$this->assertSame( 'pass', $this->find_row( $result['profile_checks'], 'EmailOctopus destination' )['status'] );
	}

	/**
	 * With Jetpack's forms turned off nobody can sign up, and the first problem says how to fix it.
	 *
	 * @return void
	 */
	public function test_forms_turned_off_is_reported() {
		$form_id = $this->create_saved_form( 'Alpha form' );
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' ) ) );
		update_option( 'emailoctopus_api_key', 'test-key' );
		$this->assertSame( 'pass', $this->find_row( HealthCheck::get_profile_summary( self::PROFILE_A )['checks'], 'Jetpack Forms' )['status'] );

		unregister_post_type( 'feedback' );
		$result = HealthCheck::get_profile_summary( self::PROFILE_A );
		register_post_type( 'feedback', array( 'public' => false ) );

		$this->assertSame( 'broken', $result['overall'] );
		$this->assertSame( 0, $result['subscription_count'] );
		$this->assertSame( 'error', $result['checks'][0]['status'] );
		$this->assertStringContainsString( 'Activate Forms in Jetpack’s list of modules: ' . admin_url( 'admin.php?page=jetpack_modules' ), $result['checks'][0]['message'] );
	}

	/**
	 * A missing API key says which plugin keeps it, and gives an address that suits whether it's active.
	 *
	 * @return void
	 */
	public function test_missing_api_key_says_where_to_add_it() {
		$this->assertStringContainsString( 'install and activate that, then add your key in its settings: ' . admin_url( 'plugin-install.php' ), EmailOctopusApi::describe_missing_key() );

		define( 'EMAILOCTOPUS_VERSION', '3.1.11' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Stands in for the official plugin.
		$this->assertStringEndsWith( 'settings: ' . admin_url( 'admin.php?page=emailoctopus-settings' ), EmailOctopusApi::describe_missing_key() );
		$this->assertSame( EmailOctopusApi::describe_missing_key(), EmailOctopusApi::get_lists()->get_error_message() );
	}

	/**
	 * An unavailable stored ID remains named while a valid peer stays active.
	 *
	 * @return void
	 */
	public function test_unavailable_form_is_reported_without_disabling_valid_peer() {
		$form_id = $this->create_saved_form( 'Working form' );
		$page_id = $this->create_success_page();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id, 999999 ), $page_id, 'list-alpha' ) ) );
		update_option( 'emailoctopus_api_key', 'test-key' );

		$result = HealthCheck::get_profile_summary( self::PROFILE_A );

		$this->assertSame( 'degraded', $result['overall'] );
		$this->assertSame( 2, $result['selected_count'] );
		$this->assertSame( 1, $result['routing_count'] );
		$this->assertSame( 1, $result['subscription_count'] );
		$this->assertSame( 'error', $this->find_row( $result['profile_checks'], 'Saved Jetpack form #999999' )['status'] );
		$this->assertStringContainsString( 'stored ID is preserved', $this->find_row( $result['profile_checks'], 'Saved Jetpack form #999999' )['message'] );
	}

	/**
	 * A broken profile does not alter a healthy peer's result.
	 *
	 * @return void
	 */
	public function test_broken_profile_does_not_affect_healthy_peer() {
		$form_a   = $this->create_saved_form( 'Alpha form' );
		$page_id  = $this->create_success_page();
		$broken_b = self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Malformed</p><!-- /wp:paragraph -->',
			)
		);
		$this->store_profiles(
			array(
				self::PROFILE_A => $this->profile( 'Alpha', array( $form_a ), $page_id, 'list-alpha' ),
				self::PROFILE_B => $this->profile( 'Bravo', array( $broken_b ), $page_id, 'list-bravo' ),
			)
		);
		update_option( 'emailoctopus_api_key', 'test-key' );

		$alpha = HealthCheck::get_profile_summary( self::PROFILE_A );
		$bravo = HealthCheck::get_profile_summary( self::PROFILE_B );

		$this->assertSame( 'healthy', $alpha['overall'] );
		$this->assertSame( 1, $alpha['subscription_count'] );
		$this->assertSame( 'broken', $bravo['overall'] );
		$this->assertSame( 0, $bravo['routing_count'] );
		$this->assertSame( 0, $bravo['subscription_count'] );
	}

	/**
	 * Missing shared sources identify exactly which forms are affected.
	 *
	 * @return void
	 */
	public function test_missing_configured_source_lists_affected_forms() {
		$form_a  = $this->create_saved_form( 'Alpha form' );
		$form_b  = $this->create_saved_form( 'Bravo form', 'other_email', 'other_consent' );
		$page_id = $this->create_success_page();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_a, $form_b ), $page_id, 'list-alpha' ) ) );
		update_option( 'emailoctopus_api_key', 'test-key' );

		$result  = HealthCheck::get_profile_summary( self::PROFILE_A );
		$email   = $this->find_row( $result['profile_checks'], 'Email source' );
		$mapping = $this->find_row( $result['profile_checks'], 'Subscription mapping for form #' . $form_b );

		$this->assertSame( 'degraded', $result['overall'] );
		$this->assertSame( 'warning', $email['status'] );
		$this->assertStringContainsString( (string) $form_b, $email['message'] );
		$this->assertStringNotContainsString( (string) $form_a, $email['message'] );
		$this->assertStringContainsString( 'source "email" is missing', $mapping['message'] );
	}

	/**
	 * A matched file field is reported, because nothing is sent for it. People are still added.
	 *
	 * @return void
	 */
	public function test_file_field_is_reported_as_unusable() {
		$form_id = $this->create_saved_form( 'Alpha form' );
		$file    = '<!-- wp:jetpack/field-file --><div><!-- wp:jetpack/label {"label":"CV"} /--></div><!-- /wp:jetpack/field-file -->';
		wp_update_post(
			array(
				'ID'           => $form_id,
				'post_content' => wp_slash( str_replace( '</div><!-- /wp:jetpack/contact-form -->', $file . '</div><!-- /wp:jetpack/contact-form -->', (string) get_post_field( 'post_content', $form_id, 'raw' ) ) ),
			)
		);
		$profile              = $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' );
		$profile['field_map'] = array(
			'Resume' => array(
				'source'    => 'cv',
				'transform' => 'as_is',
			),
		);
		$this->store_profiles( array( self::PROFILE_A => $profile ) );
		update_option( 'emailoctopus_api_key', 'test-key' );

		$result = HealthCheck::get_profile_summary( self::PROFILE_A );
		$row    = $this->find_row( $result['profile_checks'], 'Custom source for Resume' );

		$this->assertSame( 'degraded', $result['overall'] );
		$this->assertSame( 'warning', $row['status'] );
		$this->assertStringContainsString( '“CV” can\'t be used', $row['message'] );
		$this->assertSame( 1, $result['subscription_count'] );
	}

	/**
	 * New profiles remain incomplete until required behaviour is configured.
	 *
	 * @return void
	 */
	public function test_incomplete_profile_has_distinct_state() {
		$profile = array_replace(
			Settings::get_profile_defaults(),
			array(
				'revision' => 1,
				'label'    => 'Draft profile',
			)
		);
		$this->store_profiles( array( self::PROFILE_A => $profile ) );

		$result = HealthCheck::get_profile_summary( self::PROFILE_A );

		$this->assertSame( 'incomplete', $result['overall'] );
		$this->assertSame( 0, $result['selected_count'] );
		$this->assertSame( 'skipped', $this->find_row( $result['profile_checks'], 'Success page' )['status'] );
		$this->assertSame( 'skipped', $this->find_row( $result['profile_checks'], 'EmailOctopus destination' )['status'] );
	}

	/**
	 * A success page without the shortcode is a warning that never changes the state.
	 *
	 * @dataProvider provide_success_page_content
	 *
	 * @param string $content Content of the success page.
	 * @param string $status  Expected status.
	 * @return void
	 */
	public function test_success_page_without_the_message_is_a_warning( $content, $status ) {
		$form_id = $this->create_saved_form( 'Alpha form' );
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Thank you',
				'post_content' => $content,
			)
		);
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $page_id, 'list-alpha' ) ) );
		update_option( 'emailoctopus_api_key', 'test-key' );

		$result = HealthCheck::get_profile_summary( self::PROFILE_A );
		$row    = $this->find_row( $result['checks'], 'Message on the success page' );

		$this->assertSame( $status, $row['status'] );
		$this->assertStringContainsString( 'the page “Thank you”', lcfirst( $row['message'] ) );
		$this->assertSame( 'healthy', $result['overall'] );
		$this->assertSame( $row, end( $result['checks'] ), 'A real problem must come first.' );
	}

	/**
	 * Content of a success page, and whether it can show the message.
	 *
	 * @return array<string,array{string,string}>
	 */
	public function provide_success_page_content() {
		$block = '<!-- wp:shortcode -->[' . SubmissionMessages::SHORTCODE . ']<!-- /wp:shortcode -->';

		return array(
			'shortcode block' => array( $block, 'pass' ),
			'nested block'    => array( '<!-- wp:group --><div class="wp-block-group"><!-- wp:group --><div class="wp-block-group">' . $block . '</div><!-- /wp:group --></div><!-- /wp:group -->', 'pass' ),
			'no shortcode'    => array( '<!-- wp:paragraph --><p>Thanks!</p><!-- /wp:paragraph -->', 'warning' ),
			'old name'        => array( '<!-- wp:shortcode -->[ran_emailoctopus_jetpack_forms_subscription_message]<!-- /wp:shortcode -->', 'warning' ),
		);
	}

	/**
	 * On-demand checks contact only the explicit profile destination.
	 *
	 * @return void
	 */
	public function test_on_demand_check_is_profile_explicit_and_cache_keyed() {
		$form_a  = $this->create_saved_form( 'Alpha form' );
		$form_b  = $this->create_saved_form( 'Bravo form' );
		$page_id = $this->create_success_page();
		$this->store_profiles(
			array(
				self::PROFILE_A => $this->profile( 'Alpha', array( $form_a ), $page_id, 'list-alpha-health' ),
				self::PROFILE_B => $this->profile( 'Bravo', array( $form_b ), $page_id, 'list-bravo-health' ),
			)
		);

		$api    = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'list-alpha-health' )->with_list( 'list-bravo-health' );
		$result = HealthCheck::run( self::PROFILE_A );
		$api->stop();

		$this->assertSame( 'healthy', $result['overall'] );
		$this->assertSame( array( '/lists/list-alpha-health' ), array_column( $api->requests, 'path' ) );
		$this->assertTrue( HealthCheck::is_current_result( $result, self::PROFILE_A ) );

		$store = get_option( Settings::OPTION_NAME );
		++$store['revision'];
		++$store['profiles'][ self::PROFILE_B ]['revision'];
		update_option( Settings::OPTION_NAME, $store, false );

		$this->assertFalse( HealthCheck::is_current_result( $result, self::PROFILE_A ) );
	}

	/**
	 * A reachable route degrades, rather than disappearing, on provider failure.
	 *
	 * @return void
	 */
	public function test_provider_failure_degrades_routable_profile() {
		$form_id = $this->create_saved_form( 'Alpha form' );
		$page_id = $this->create_success_page();
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $page_id, 'list-provider-error' ) ) );
		update_option( 'emailoctopus_api_key', 'test-key' );

		$filter = static function () {
			return new WP_Error( 'provider_unreachable', 'Provider unavailable.' );
		};
		add_filter( 'pre_http_request', $filter );
		$result = HealthCheck::run( self::PROFILE_A );
		remove_filter( 'pre_http_request', $filter );

		$this->assertSame( 'degraded', $result['overall'] );
		$this->assertSame( 1, $result['routing_count'] );
		$this->assertSame( 0, $result['subscription_count'] );
		$this->assertSame( 'error', $this->find_row( $result['global_checks'], 'EmailOctopus provider reachability' )['status'] );
	}

	/**
	 * Only this profile's failures from the last 30 days count, even if another profile uses the same list.
	 *
	 * @return void
	 */
	public function test_recent_failures_are_counted_for_their_own_profile() {
		$form_a = $this->create_saved_form( 'Alpha form' );
		$form_b = $this->create_saved_form( 'Beta form' );
		$page   = $this->create_success_page();
		$mine   = array(
			'code'    => 'ran_emailoctopus_for_jetpack_forms_invalid_email',
			'message' => 'The form was sent without a valid email address.',
		);
		$this->store_profiles(
			array(
				self::PROFILE_A => $this->profile( 'Alpha', array( $form_a ), $page, 'shared-list' ),
				self::PROFILE_B => $this->profile( 'Beta', array( $form_b ), $page, 'shared-list' ),
			)
		);

		$this->create_response( $form_b, 'failed', $mine );
		$this->create_response( $form_a, 'failed', $mine, '-31 days' );
		$this->create_response( $form_a, 'failed', $mine, '-1 day', 'spam' );
		$this->create_response( $form_a, 'subscribed', array( 'code' => 'ran_emailoctopus_for_jetpack_forms_emailoctopus_refused' ) );
		$row = $this->run_and_find_failures();
		$this->assertSame( 'pass', $row['status'] );

		$this->create_response( $form_a, 'failed', array( 'code' => 'http_request_failed' ), '-29 days' );
		$this->create_response( $form_a, 'failed', array( 'code' => 'http_request_failed' ), '-2 days' );
		$latest = $this->create_response( $form_a, 'failed', $mine, '-2 days' );
		$row    = $this->run_and_find_failures();
		$this->assertSame( 'warning', $row['status'] );
		$this->assertStringStartsWith( '3 signups failed in the last 30 days. The latest was on ' . get_the_date( '', $latest ) . '. The form was sent without a valid email address. ', $row['message'] );
	}

	/**
	 * A failure counts while Jetpack still has the response, even if the form doesn't save responses.
	 *
	 * @return void
	 */
	public function test_failure_on_a_form_that_does_not_save_responses_is_counted() {
		register_post_status( 'jp-temp-feedback', array( 'exclude_from_search' => true ) );
		$form_id = $this->create_saved_form( 'Alpha form' );
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' ) ) );
		$this->create_response( $form_id, 'failed', array( 'code' => 'http_request_failed' ), '-1 minute', 'jp-temp-feedback' );

		$row = $this->run_and_find_failures();
		unset( $GLOBALS['wp_post_statuses']['jp-temp-feedback'] );

		$this->assertSame( 'warning', $row['status'] );
		$this->assertStringStartsWith( '1 signup failed in the last 30 days, on ', $row['message'] );
	}

	/**
	 * Text from EmailOctopus or a connection error is never shown, because it could have an address in it.
	 *
	 * @testWith ["ran_emailoctopus_for_jetpack_forms_emailoctopus_refused", "EmailOctopus refused the signup"]
	 *           ["ran_emailoctopus_for_jetpack_forms_emailoctopus_bad_status", "EmailOctopus had a problem"]
	 *           ["http_request_failed", "This site couldn't connect to EmailOctopus."]
	 *           ["other_plugin", "The reason isn't known."]
	 *
	 * @param string $code Saved error code.
	 * @param string $reason Reason to show.
	 * @return void
	 */
	public function test_failure_reason_never_shows_text_from_elsewhere( $code, $reason ) {
		$form_id = $this->create_saved_form( 'Alpha form' );
		$this->store_profiles( array( self::PROFILE_A => $this->profile( 'Alpha', array( $form_id ), $this->create_success_page(), 'list-alpha' ) ) );
		$this->create_response(
			$form_id,
			'failed',
			array(
				'code'    => $code,
				'message' => 'reader@example.com is not valid.',
			)
		);

		$message = $this->run_and_find_failures()['message'];

		$this->assertStringContainsString( $reason, $message );
		$this->assertStringNotContainsString( '@', $message );
	}

	/**
	 * Check the first profile, and get the row about failed signups.
	 *
	 * @return array<string,string>
	 */
	private function run_and_find_failures() {
		return $this->find_row( HealthCheck::run( self::PROFILE_A )['checks'], 'Recent signups' );
	}

	/**
	 * Create a form response with a saved signup result.
	 *
	 * @param int                  $form_id Saved form it came from.
	 * @param string               $result  Saved result.
	 * @param array<string,string> $error   Saved error.
	 * @param string               $when    When it was sent, compared with now.
	 * @param string               $status  Post status.
	 * @return int Response's post ID.
	 */
	private function create_response( $form_id, $result, $error, $when = '-1 minute', $status = 'publish' ) {
		return self::factory()->post->create(
			array(
				'post_type'   => 'feedback',
				'post_status' => $status,
				'post_parent' => $form_id,
				'post_date'   => current_datetime()->modify( $when )->format( 'Y-m-d H:i:s' ),
				'meta_input'  => array(
					'_ran_emailoctopus_subscription_status' => $result,
					'_ran_emailoctopus_subscription_error' => $error,
				),
			)
		);
	}

	/**
	 * Store canonical profiles without exercising the save repository.
	 *
	 * @param array<string,array<string,mixed>> $profiles Profiles by UUID.
	 * @return void
	 */
	private function store_profiles( $profiles ) {
		update_option(
			Settings::OPTION_NAME,
			array(
				'schema_version' => Settings::SCHEMA_VERSION,
				'revision'       => 1,
				'profiles'       => $profiles,
			),
			false
		);
	}

	/**
	 * Build one canonical profile fixture.
	 *
	 * @param string         $label    Label.
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @param int            $page_id  Success page ID.
	 * @param string         $list_id  EmailOctopus list ID.
	 * @return array<string,mixed>
	 */
	private function profile( $label, $form_ids, $page_id, $list_id ) {
		return array_replace(
			Settings::get_profile_defaults(),
			array(
				'revision'        => 1,
				'label'           => $label,
				'form_ids'        => Settings::normalize_form_ids( $form_ids ),
				'destination'     => array(
					'type' => 'list',
					'id'   => $list_id,
				),
				'email_source'    => 'email',
				'consent_source'  => 'consent',
				'success_page_id' => $page_id,
			)
		);
	}

	/**
	 * Create a saved Jetpack form.
	 *
	 * @param string $title          Form title.
	 * @param string $email_label    Email field label.
	 * @param string $consent_label  Consent field label.
	 * @return int
	 */
	private function create_saved_form( $title, $email_label = 'Email', $consent_label = 'Consent' ) {
		$content = '<!-- wp:jetpack/contact-form --><div>'
			. '<!-- wp:jetpack/field-email --><div><!-- wp:jetpack/label {"label":"' . esc_attr( $email_label ) . '"} /--></div><!-- /wp:jetpack/field-email -->'
			. '<!-- wp:jetpack/field-consent {"consentType":"explicit"} --><div><!-- wp:jetpack/label {"label":"' . esc_attr( $consent_label ) . '"} /--></div><!-- /wp:jetpack/field-consent -->'
			. '</div><!-- /wp:jetpack/contact-form -->';

		return self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
			)
		);
	}

	/**
	 * Create a published success page.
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
	 * Find one row by exact label.
	 *
	 * @param array<int,array<string,string>> $rows Rows.
	 * @param string                          $label Label.
	 * @return array<string,string>
	 */
	private function find_row( $rows, $label ) {
		foreach ( $rows as $row ) {
			if ( $label === $row['label'] ) {
				return $row;
			}
		}

		$this->fail( 'Health row not found: ' . $label );
	}
}
