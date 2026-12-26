<?php
/**
 * Coverage for the boxes that can and can't record consent.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

use Automattic\Jetpack\Forms\ContactForm\Feedback;
use RAN\EmailOctopusJetpackForms\EmailOctopusFieldMapper;
use RAN\EmailOctopusJetpackForms\HealthCheck;
use RAN\EmailOctopusJetpackForms\IntegrationResolver;
use RAN\EmailOctopusJetpackForms\JetpackForms;
use RAN\EmailOctopusJetpackForms\Settings;

/**
 * Prove that only a box people are free to leave empty can sign anyone up.
 */
class RAN_EmailOctopus_Jetpack_Forms_Consent_Boxes_Test extends WP_UnitTestCase {
	use RAN_EmailOctopus_Jetpack_Forms_Rendered_Form;

	/**
	 * Immutable test profile UUID.
	 */
	const PROFILE_ID = '99999999-9999-4999-8999-999999999999';

	/**
	 * Clear request state left by a submission.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST                 = array();
		Feedback::$form_ids    = array();
		Feedback::$field_types = array();
		parent::tear_down();
	}

	/**
	 * Boxes as Jetpack saves them, and why each is refused.
	 *
	 * WordPress leaves an attribute out when it has its default value, so implicit consent is
	 * normally saved with no consent type at all.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public function provide_boxes() {
		return array(
			'consent, type left out'       => array( 'consent', '', 'implicit' ),
			'consent, other settings only' => array( 'consent', '{"implicitConsentMessage":"We may email you."}', 'implicit' ),
			'consent, implicit'            => array( 'consent', '{"consentType":"implicit"}', 'implicit' ),
			'consent, unknown type'        => array( 'consent', '{"consentType":"Explicit"}', 'implicit' ),
			'consent, explicit'            => array( 'consent', '{"consentType":"explicit"}', '' ),
			'consent, lowercase name'      => array( 'consent', '{"consenttype":"explicit"}', '' ),
			'consent, required'            => array( 'consent', '{"consentType":"explicit","required":true}', 'required' ),
			'checkbox'                     => array( 'checkbox', '', '' ),
			'checkbox, not required'       => array( 'checkbox', '{"required":false}', '' ),
			'checkbox, required'           => array( 'checkbox', '{"required":true}', 'required' ),
			'checkbox, not ticked'         => array( 'checkbox', '{"defaultValue":""}', '' ),
			'checkbox, ticked'             => array( 'checkbox', '{"defaultValue":"true"}', 'preticked' ),
			'checkbox, any default'        => array( 'checkbox', '{"defaultValue":"false"}', 'preticked' ),
			'checkbox, older default'      => array( 'checkbox', '{"default":"1"}', 'preticked' ),
			'checkbox, ticked, then not'   => array( 'checkbox', '{"defaultValue":"true","defaultvalue":""}', 'preticked' ),
			'checkbox, two older defaults' => array( 'checkbox', '{"defaultvalue":"","default":"1"}', 'preticked' ),
			'checkbox, required, then not' => array( 'checkbox', '{"Required":true,"required":false}', 'required' ),
			'consent, two types'           => array( 'consent', '{"consentType":"implicit","consenttype":"explicit"}', 'implicit' ),
			'checkbox, required, ticked'   => array( 'checkbox', '{"required":true,"defaultValue":"true"}', 'required' ),
		);
	}

	/**
	 * One decision reaches the menu, the eligibility check, the health check and the signup.
	 *
	 * The profile's choice is already saved and the submission says yes, so only the form's
	 * current settings can stop the signup.
	 *
	 * @dataProvider provide_boxes
	 *
	 * @param string $type Field type.
	 * @param string $attributes Block attributes as JSON, or an empty string.
	 * @param string $refusal Expected reason, or an empty string if the box can be used.
	 * @return void
	 */
	public function test_only_a_free_choice_can_sign_anyone_up( $type, $attributes, $refusal ) {
		$form_id = $this->create_form( $type, $attributes );
		$this->store_profile( array( $form_id ) );
		$api         = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'list-one' );
		$allowed     = '' === $refusal;
		$feedback_id = $this->submit( $form_id, $type );
		$summary     = HealthCheck::get_profile_summary( self::PROFILE_ID );
		$rows        = array_column( $summary['checks'], 'message', 'label' );
		$api->stop();

		$this->assertSame( $refusal, EmailOctopusFieldMapper::get_consent_refusal( $type, (array) json_decode( $attributes, true ) ) );
		$this->assertSame( $allowed ? array( 'news' ) : array(), array_column( EmailOctopusFieldMapper::get_newsletter_source_fields( array( $form_id ) ), 'key' ) );
		$this->assertSame( $allowed, IntegrationResolver::is_subscription_eligible_form_id( $form_id, self::PROFILE_ID ) );
		$this->assertCount( $allowed ? 1 : 0, $api->contacts() );
		$this->assertSame( $allowed ? 'subscribed' : '', get_post_meta( $feedback_id, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertSame( $allowed ? 'healthy' : 'degraded', $summary['overall'] );

		if ( ! $allowed ) {
			$this->assertSame( EmailOctopusFieldMapper::describe_consent_refusal( 'News', $refusal ), $rows['Consent source'] );
			$this->assertStringContainsString( 'free to leave empty', $rows[ 'Subscription mapping for form #' . $form_id ] );
		}
	}

	/**
	 * A box has to be a free choice on every form that shares the profile.
	 *
	 * @return void
	 */
	public function test_one_refused_form_takes_the_box_off_the_shared_menu() {
		$good = $this->create_form( 'checkbox', '' );

		foreach ( array( array( 'consent', '' ), array( 'checkbox', '{"required":true}' ) ) as $box ) {
			$bad = $this->create_form( $box[0], $box[1] );

			$this->assertCount( 1, EmailOctopusFieldMapper::get_newsletter_source_fields( array( $good ) ) );
			$this->assertSame( array(), EmailOctopusFieldMapper::get_newsletter_source_fields( array( $good, $bad ) ) );
			$this->assertSame( array(), EmailOctopusFieldMapper::get_newsletter_source_fields( array( $bad, $good ) ) );
		}
	}

	/**
	 * The rule is only about consent, so a required email field can still be used.
	 *
	 * @return void
	 */
	public function test_other_required_fields_are_not_refused() {
		$this->assertSame( '', EmailOctopusFieldMapper::get_consent_refusal( 'email', array( 'required' => true ) ) );
	}

	/**
	 * Boxes that couldn't be used, and what an editor changed them to.
	 *
	 * @return array<string,array{0:string,1:string,2:string,3:string}>
	 */
	public function provide_corrections() {
		return array(
			'ticked, then not'          => array( 'checkbox', '{"defaultValue":"true"}', 'checkbox', '' ),
			'required, then optional'   => array( 'checkbox', '{"required":true}', 'checkbox', '' ),
			'implicit, then explicit'   => array( 'consent', '', 'consent', '{"consentType":"explicit"}' ),
			'implicit, then a checkbox' => array( 'consent', '', 'checkbox', '' ),
		);
	}

	/**
	 * A page opened before the form was corrected can't sign anyone up.
	 *
	 * Jetpack handles the copy of the form in that page, so the visitor never had the new choice.
	 *
	 * @dataProvider provide_corrections
	 *
	 * @param string $old_type Field type in the page.
	 * @param string $old_attributes Block attributes in the page, as JSON.
	 * @param string $new_type Field type saved since.
	 * @param string $new_attributes Block attributes saved since, as JSON.
	 * @return void
	 */
	public function test_page_from_before_a_correction_signs_nobody_up( $old_type, $old_attributes, $new_type, $new_attributes ) {
		$form_id = $this->create_form( $old_type, $old_attributes );
		$this->store_profile( array( $form_id ) );
		$api      = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'list-one' );
		$old_page = $this->context_from_html( $this->render_form_html( $form_id ) );

		wp_update_post(
			array(
				'ID'           => $form_id,
				'post_content' => $this->form_content( $new_type, $new_attributes ),
			)
		);
		$feedback_id = $this->submit( $form_id, $old_type, $old_page );
		$this->assertSame( array(), $api->contacts() );
		$this->assertSame( '', get_post_meta( $feedback_id, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertSame( 'https://example.com/jetpack', JetpackForms::redirect_contact_form( 'https://example.com/jetpack', $form_id, $feedback_id ), 'Jetpack shows its own confirmation.' );

		$this->submit( $form_id, $new_type );
		$api->stop();
		$this->assertCount( 1, $api->contacts(), 'A new copy of the page works.' );
	}

	/**
	 * A link can't tick the box, but a visitor's own tick survives a form that needs correcting.
	 *
	 * Jetpack ticks a box when the page's address names it, whatever the saved form says.
	 *
	 * @return void
	 */
	public function test_box_is_ticked_only_by_the_visitor() {
		$form_id = $this->create_form( 'checkbox', '' );
		$this->store_profile( array( $form_id ) );
		$ticked = "<input id='g1-news' type='checkbox' name='g1-news' value='Yes' checked='checked' />";
		$block  = array(
			'blockName' => 'jetpack/contact-form',
			'attrs'     => array( 'ref' => $form_id ),
		);
		$page   = $this->context_from_html( $this->render_form_html( $form_id ) );

		$this->assertSame( $ticked, apply_filters( 'grunion_contact_form_field_html', $ticked, 'News', null ), 'A form the plugin does not handle.' );

		JetpackForms::before_render_block( null, $block );
		$this->assertStringNotContainsString( 'checked', apply_filters( 'grunion_contact_form_field_html', $ticked, 'News', null ) );
		$this->assertStringNotContainsString( 'checked', apply_filters( 'grunion_contact_form_field_html', $ticked, '<strong>N&#101;ws</strong>', null ), 'The label has HTML in it.' );
		$this->assertSame( $ticked, apply_filters( 'grunion_contact_form_field_html', $ticked, 'Brochure', null ), 'Another box on the form.' );
		$this->assertFalse( EmailOctopusFieldMapper::is_source_label( '!', '' ), 'No box is chosen yet.' );

		$_POST = $page;
		$this->assertStringNotContainsString( 'checked', apply_filters( 'grunion_contact_form_field_html', $ticked, 'News', null ), 'Sent without a tick.' );

		$_POST = array( 'g1-news' => 'Yes' );
		$this->assertStringNotContainsString( 'checked', apply_filters( 'grunion_contact_form_field_html', $ticked, 'News', null ), 'Posted from another site.' );

		$_POST = $page + array( 'g1-news' => 'Yes' );
		$this->assertSame( $ticked, apply_filters( 'grunion_contact_form_field_html', $ticked, 'News', null ), 'The visitor ticked it.' );
		JetpackForms::after_render_block( '', $block );
	}

	/**
	 * Send one form in which the box counts as ticked.
	 *
	 * @param int                       $form_id Saved form ID.
	 * @param string                    $type Type Jetpack recorded for the box.
	 * @param array<string,string>|null $page Hidden fields in the visitor's page, or null for a page opened now.
	 * @return int Feedback ID.
	 */
	private function submit( $form_id, $type, $page = null ) {
		$feedback_id = self::factory()->post->create();
		$_POST       = $page ?? $this->context_from_html( $this->render_form_html( $form_id ) );

		Feedback::$form_ids[ $feedback_id ]    = $form_id;
		Feedback::$field_types[ $feedback_id ] = array(
			'1_Email' => 'email',
			'2_News'  => $type,
		);
		JetpackForms::subscribe_newsletter_opt_in(
			$feedback_id,
			array(),
			'',
			'',
			array(),
			array(
				'1_Email' => 'ada@example.com',
				'2_News'  => 'Yes',
			),
			array()
		);

		return $feedback_id;
	}

	/**
	 * Create a saved form with an email field and one box.
	 *
	 * @param string $type Box's field type.
	 * @param string $attributes Block attributes as JSON, or an empty string.
	 * @return int Form ID.
	 */
	private function create_form( $type, $attributes ) {
		return self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_content' => $this->form_content( $type, $attributes ),
			)
		);
	}

	/**
	 * Build a form with an email field and one box, ready for WordPress to save.
	 *
	 * @param string $type Box's field type.
	 * @param string $attributes Block attributes as JSON, or an empty string.
	 * @return string Slashed block markup.
	 */
	private function form_content( $type, $attributes ) {
		$box = 'jetpack/field-' . $type;

		return wp_slash(
			'<!-- wp:jetpack/contact-form --><div><!-- wp:jetpack/field-email {"required":true} --><div><!-- wp:jetpack/label {"label":"Email"} /--></div><!-- /wp:jetpack/field-email -->'
			. '<!-- wp:' . $box . ' ' . $attributes . ' --><div><!-- wp:jetpack/option {"label":"News","isStandalone":true} /--></div><!-- /wp:' . $box . ' --></div><!-- /wp:jetpack/contact-form -->'
		);
	}

	/**
	 * Store one finished profile that uses the box.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return void
	 */
	private function store_profile( $form_ids ) {
		update_option(
			Settings::OPTION_NAME,
			array(
				'schema_version' => Settings::SCHEMA_VERSION,
				'revision'       => 1,
				'profiles'       => array(
					self::PROFILE_ID => array_replace(
						Settings::get_profile_defaults(),
						array(
							'revision'        => 1,
							'label'           => 'Consent',
							'form_ids'        => $form_ids,
							'destination'     => array(
								'type' => 'list',
								'id'   => 'list-one',
							),
							'email_source'    => 'email',
							'consent_source'  => 'news',
							'success_page_id' => self::factory()->post->create( array( 'post_type' => 'page' ) ),
						)
					),
				),
			),
			false
		);
	}
}
