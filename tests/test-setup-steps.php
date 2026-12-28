<?php
/**
 * Coverage for the three setup steps and the choices they start with.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

use Automattic\Jetpack\Forms\ContactForm\Feedback;
use RAN\EmailOctopusForJetpackForms\Admin;
use RAN\EmailOctopusForJetpackForms\EmailOctopusFieldMapper;
use RAN\EmailOctopusForJetpackForms\FieldSuggestions;
use RAN\EmailOctopusForJetpackForms\IntegrationResolver;
use RAN\EmailOctopusForJetpackForms\JetpackForms;
use RAN\EmailOctopusForJetpackForms\Settings;
use RAN\EmailOctopusForJetpackForms\SetupSteps;
use RAN\EmailOctopusForJetpackForms\SubmissionMessages;

/**
 * Prove that suggestions are never used until saved, and that a save never claims too much.
 */
class RAN_EmailOctopus_For_Jetpack_Forms_Setup_Steps_Test extends WP_UnitTestCase {
	use RAN_EmailOctopus_For_Jetpack_Forms_Rendered_Form;

	/**
	 * Stand-in for EmailOctopus, with a list called News.
	 *
	 * @var RAN_EmailOctopus_For_Jetpack_Forms_Api_Double
	 */
	private $api;

	/**
	 * Address the last request tried to redirect to.
	 *
	 * @var string
	 */
	private $redirect = '';

	/**
	 * Sign in as an administrator and stand in for EmailOctopus.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION_NAME );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
		$this->api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list(
			'list-one',
			'News',
			false,
			$this->custom_fields()
		);
	}

	/**
	 * Clear request state.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->api->stop();
		$_GET               = array();
		$_POST              = array();
		$_REQUEST           = array();
		Feedback::$form_ids = array();
		parent::tear_down();
	}

	/**
	 * Keep a redirect's address without sending it.
	 *
	 * @param string $location Redirect address.
	 * @return bool Always false, which stops the redirect.
	 */
	public function capture_redirect( $location ) {
		$this->redirect = $location;
		return false;
	}

	/**
	 * Forms, the list's fields, and what the menus should start on.
	 *
	 * @return array<string,array{0:list<string>,1:array<string,string>,2:string,3:string,4:array<string,array{0:string,1:string}>}>
	 */
	public function provide_suggestions() {
		$name  = $this->field( 'name', 'Your name' );
		$email = $this->field( 'email', 'Email' );
		$box   = $this->field( 'checkbox', 'Send me news' );
		$tags  = array(
			'FirstName' => 'First name',
			'LastName'  => 'Last name',
		);
		$split = array(
			'FirstName' => array( 'your_name', 'first_word' ),
			'LastName'  => array( 'your_name', 'remaining_words' ),
		);

		return array(
			'one of each'                    => array( array( $name . $email . $box ), $tags, 'email', 'send_me_news', $split ),
			'two emails'                     => array( array( $email . $this->field( 'email', 'Work email' ) . $box ), array(), '', 'send_me_news', array() ),
			'two boxes'                      => array( array( $email . $box . $this->field( 'checkbox', 'I agree' ) ), array(), 'email', '', array() ),
			'implicit consent, type missing' => array( array( $email . $this->field( 'consent', 'Consent' ) ), array(), 'email', '', array() ),
			'explicit consent'               => array( array( $email . $this->field( 'consent', 'Consent', '{"consentType":"explicit"}' ) ), array(), 'email', 'consent', array() ),
			'nothing shared'                 => array( array( $email . $box, $this->field( 'email', 'Mail' ) . $this->field( 'checkbox', 'Join' ) ), array(), '', '', array() ),
			'no fields'                      => array( array( $this->field( 'text', 'Subject' ) ), array(), '', '', array() ),
			'separate name fields'           => array(
				array( $this->field( 'name', 'First name' ) . $this->field( 'name', 'Last name' ) ),
				$tags,
				'',
				'',
				array(
					'FirstName' => array( 'first_name', 'as_is' ),
					'LastName'  => array( 'last_name', 'as_is' ),
				),
			),
			'two unmatched name fields'      => array( array( $name . $this->field( 'name', 'Guest' ) ), $tags, '', '', array() ),
			'only a last name'               => array( array( $this->field( 'name', 'Surname' ) ), $tags, '', '', array() ),
			'case, spaces and punctuation'   => array( array( $this->field( 'text', 'Post-Code:' ) ), array( 'POSTCODE' => 'Where you live' ), '', '', array( 'POSTCODE' => array( 'post_code', 'as_is' ) ) ),
			'label instead of tag'           => array( array( $this->field( 'text', 'Town' ) ), array( 'Field4' => 'TOWN' ), '', '', array( 'Field4' => array( 'town', 'as_is' ) ) ),
			'nearly the same'                => array( array( $this->field( 'text', 'Home town' ) ), array( 'Town' => 'Town' ), '', '', array() ),
			'files and pictures'             => array(
				array( $this->field( 'file', 'CV' ) . $this->field( 'image-select', 'Seat' ) ),
				array(
					'CV'   => 'CV',
					'Seat' => 'Seat',
				),
				'',
				'',
				array(),
			),
			'two exact matches'              => array( array( $this->field( 'text', 'Town' ) . $this->field( 'text', 'Place' ) ), array( 'Town' => 'Place' ), '', '', array() ),
		);
	}

	/**
	 * The menus start on a choice only when there is one clear answer.
	 *
	 * @dataProvider provide_suggestions
	 *
	 * @param list<string>                           $forms Fields on each form, as blocks.
	 * @param array<string,string>                   $tags Labels of the list's fields by tag.
	 * @param string                                 $email Expected email field.
	 * @param string                                 $box Expected box.
	 * @param array<string,array{0:string,1:string}> $field_map Expected field and transform by tag.
	 * @return void
	 */
	public function test_suggests_only_clear_answers( $forms, $tags, $email, $box, $field_map ) {
		$custom_fields = array();

		foreach ( $tags as $tag => $label ) {
			$custom_fields[] = array(
				'tag'   => $tag,
				'type'  => 'text',
				'label' => $label,
			);
		}

		foreach ( $field_map as $tag => $mapping ) {
			$field_map[ $tag ] = array(
				'source'    => $mapping[0],
				'transform' => $mapping[1],
			);
		}

		$this->assertSame(
			array(
				'email_source'   => $email,
				'consent_source' => $box,
				'field_map'      => $field_map,
			),
			FieldSuggestions::get( array_map( array( $this, 'create_form' ), $forms ), $custom_fields )
		);
	}

	/**
	 * Someone can sign up only once the last step is saved, and the notice then says so.
	 *
	 * @return void
	 */
	public function test_setup_from_a_blank_page_to_the_first_signup() {
		$form_id = $this->create_form( $this->full_form(), 'Booking inquiry' );
		$markup  = $this->render( array( 'view' => 'create' ) );
		$this->assertStringContainsString( '<h2>Add a signup</h2>', $markup );
		$this->assertStringContainsString( 'Nobody is added to your list until the last one is saved.', $markup );
		$this->assertStringContainsString( '<option value="list:list-one"  data-single-opt-in>News</option>', $markup );
		$this->assertSame( array( 'next', 'later', 'later' ), $this->states( $markup ) );
		$this->assertSame( 1, substr_count( $markup, '<details' ), 'A step that has to wait is not a control.' );

		$markup     = $this->submit(
			'create_profile',
			array(
				'label'             => '',
				'form_ids'          => array( $form_id ),
				'destination_value' => 'list:list-one',
			)
		);
		$profile_id = (string) array_key_first( Settings::get_profiles() );
		$this->assertStringEndsWith( '#ran-next', $this->redirect );
		$this->assertStringContainsString( '<h2>Booking inquiry</h2>', $markup );
		$this->assertStringContainsString( 'Step 1 is saved. Still to do: Match the fields, After they sign up.', $markup );
		$this->assertStringContainsString( 'Booking inquiry → News', $markup );
		$this->assertSame( array( 'finished', 'next', 'later' ), $this->states( $markup ) );
		$this->assertStringContainsString( 'We matched these from your form.', $markup );
		$this->assertStringContainsString( 'We picked “Send me news”. Make sure this is the box people tick to join your list.', $markup );
		$this->assertMatchesRegularExpression( '#<details class="ran-step" data-ran-collapsible-card open>\s*<summary>\s*<h3 id="ran-step-fields">.*?</summary>\s*<div id="ran-next" tabindex="-1" role="group" aria-labelledby="ran-step-fields" aria-describedby="ran-step-notice">#s', $markup, 'The script keeps only what is inside the summary and the content.' );
		$this->assertMatchesRegularExpression( '#<div class="ran-card-footer"><input type="submit" name="submit" id="ran-save-fields"[^>]*value="Save and continue"[^>]*></div>\s*</form>#', $markup );

		$stored = Settings::get_profile( $profile_id );
		$this->assertSame( array( '', '', array() ), array( $stored['email_source'], $stored['consent_source'], $stored['field_map'] ), 'A suggestion is only shown.' );
		$this->assert_signups( $form_id, 0 );

		$markup = $this->submit( 'fields', $this->field_choices(), $profile_id );
		$this->assertStringContainsString( 'Step 2 is saved. Still to do: After they sign up.', $markup );
		$this->assertStringContainsString( 'Email address, First name, and Last name. They tick “Send me news”.', $markup );
		$this->assertStringContainsString( 'Nobody is added to your list', $markup );
		$this->assertStringContainsString( 'value="Save and turn on"', $markup );
		$this->assertSame( array( 'finished', 'finished', 'next' ), $this->states( $markup ) );
		$this->assert_signups( $form_id, 0 );

		$markup = $this->submit( 'outcome', $this->outcome_choices(), $profile_id );
		$this->assertStringContainsString( 'id="ran-next" tabindex="-1"><p>Step 3 is saved. This signup is on.</p>', $markup );
		$this->assertStringContainsString( 'The page Thank you, with the standard messages.', $markup );
		$this->assertStringNotContainsString( 'Nobody is added to your list', $markup );
		$this->assertStringNotContainsString( 'data-ran-collapsible-card open', $markup );
		$this->assertSame( array( 'finished', 'finished', 'finished' ), $this->states( $markup ) );
		$this->assertSame( 3, substr_count( $markup, 'value="Save"' ) );
		$this->assertDoesNotMatchRegularExpression( '#<(input|select|textarea)[^>]* (required|pattern=|type="(email|number|url)")#', $markup, 'Without the script, a field the browser refuses in a closed step would stop the save without saying why.' );
		$this->assert_signups( $form_id, 1 );
	}

	/**
	 * Once part of step 2 is saved, nothing is suggested for the rest.
	 *
	 * @return void
	 */
	public function test_suggestions_stop_once_a_choice_is_saved() {
		$profile_id = $this->create_profile( array( $this->create_form( $this->full_form() ) ) );
		$this->submit( 'fields', array( 'email_source' => 'email' ), $profile_id );
		$markup = $this->render_profile( $profile_id );

		$this->assertStringNotContainsString( 'We matched these', $markup );
		$this->assertStringNotContainsString( 'We picked', $markup );
		$this->assertStringContainsString( 'Step 2 is saved, but it isn\'t finished. Choose the box people tick to join.', html_entity_decode( $this->render_redirect(), ENT_QUOTES ) );
	}

	/**
	 * When nothing matches, the page says what to add to the form instead of claiming a match.
	 *
	 * @return void
	 */
	public function test_step_two_says_what_the_form_needs() {
		$markup = $this->render_profile( $this->create_profile( array( $this->create_form( $this->field( 'text', 'Subject' ), 'Short form' ) ), '' ) );
		$this->assertStringNotContainsString( 'We matched these', $markup );

		$markup = $this->render_profile( $this->create_profile( array( $this->create_form( $this->field( 'text', 'Subject' ), 'Bare form' ) ) ) );
		$this->assertStringNotContainsString( 'We matched these', $markup );
		$this->assertStringContainsString( '“Bare form” has no email field to use.', $markup );
		$this->assertStringContainsString( '“Bare form” has no box to tick.', $markup );
		$this->assertStringNotContainsString( 'id="ran-email_source"', $markup );
		$this->assertStringNotContainsString( 'id="ran-consent_source"', $markup );

		$markup = $this->render_profile( $this->create_profile( array( $this->create_form( $this->field( 'email', 'Email' ) . $this->field( 'consent', 'Permission' ), 'Consent form' ) ) ) );
		$this->assertStringContainsString( EmailOctopusFieldMapper::describe_consent_refusal( 'Permission', 'implicit' ), html_entity_decode( $markup, ENT_QUOTES ) );
		$this->assertStringNotContainsString( 'We picked', $markup );

		$markup = $this->render_profile( $this->create_profile( array( $this->create_form( $this->full_form() . $this->field( 'checkbox', 'I agree', '{"required":true}' ) ) ) ) );
		$this->assertStringContainsString( 'We picked “Send me news”.', $markup );
		$this->assertStringContainsString( EmailOctopusFieldMapper::describe_consent_refusal( 'I agree', 'required' ), html_entity_decode( $markup, ENT_QUOTES ), 'A box that is left out of the menu is explained.' );
	}

	/**
	 * A form that no longer fits its matches opens step 2, which keeps the saved choices.
	 *
	 * @return void
	 */
	public function test_step_two_needs_attention_after_the_form_changes() {
		$form_id    = $this->create_form( $this->full_form(), 'Booking inquiry' );
		$profile_id = $this->create_finished_profile( $form_id );
		$other_id   = $this->create_form( $this->field( 'email', 'Email' ) . $this->field( 'checkbox', 'Send me news' ), 'School visit' );
		$before     = Settings::get_profile( $profile_id );
		$markup     = $this->submit(
			'forms',
			array(
				'label'             => 'Bookings',
				'form_ids'          => array( $other_id ),
				'destination_value' => 'list:list-one',
			),
			$profile_id
		);

		$this->assertSame( array( 'finished', 'attention', 'finished' ), $this->states( $markup ) );
		$this->assertStringContainsString( 'Step 1 is saved. Still to do: Match the fields.', $markup );
		$this->assertStringContainsString( '“School visit” no longer has a field called “your name”. Choose again what to send as “First name”.', $markup );
		$this->assertStringContainsString( 'your name (can&#039;t be used now)', $markup );
		$this->assertStringNotContainsString( 'We matched these', $markup );
		$this->assertSame( $before['field_map'], Settings::get_profile( $profile_id )['field_map'] );
	}

	/**
	 * File and image choice fields aren't offered, but one that was matched before stays visible.
	 *
	 * @return void
	 */
	public function test_files_and_pictures_are_not_offered() {
		$form_id    = $this->create_form( $this->full_form() . $this->field( 'file', 'CV' ) . $this->field( 'image-select', 'Seat' ) );
		$profile_id = $this->create_finished_profile( $form_id );
		$markup     = $this->render_profile( $profile_id );

		$this->assertStringNotContainsString( '>CV', $markup );
		$this->assertStringNotContainsString( '>Seat', $markup );

		$store = Settings::get_store();
		$store['profiles'][ $profile_id ]['field_map']['FirstName']['source'] = 'cv';
		update_option( Settings::OPTION_NAME, $store );

		$this->assertStringContainsString( '>CV (can&#039;t be used now)</option>', $this->render_profile( $profile_id ) );
		$this->assertStringContainsString( 'This signup is on.', $this->submit( 'outcome', $this->outcome_choices(), $profile_id ), 'People can still join.' );
	}

	/**
	 * A box that became required is named, and stays chosen until an administrator changes it.
	 *
	 * @return void
	 */
	public function test_step_two_needs_attention_after_the_box_is_refused() {
		$form_id    = $this->create_form( $this->full_form() );
		$profile_id = $this->create_finished_profile( $form_id );
		wp_update_post(
			array(
				'ID'           => $form_id,
				'post_content' => $this->form( $this->field( 'name', 'Your name' ) . $this->field( 'email', 'Email' ) . $this->field( 'checkbox', 'Send me news', '{"required":true}' ) ),
			)
		);
		$markup = $this->render_profile( $profile_id );

		$this->assertSame( array( 'finished', 'attention', 'finished' ), $this->states( $markup ) );
		$this->assertStringContainsString( EmailOctopusFieldMapper::describe_consent_refusal( 'Send me news', 'required' ), html_entity_decode( $markup, ENT_QUOTES ) );
		$this->assertStringContainsString( 'Send me news (can&#039;t be used now)', $markup );
		$this->assertSame( 'send_me_news', Settings::get_profile( $profile_id )['consent_source'] );
		$this->assert_signups( $form_id, 0 );
	}

	/**
	 * A list without the matched fields opens step 2 and says what will be removed.
	 *
	 * @return void
	 */
	public function test_step_two_needs_attention_after_the_list_changes() {
		$form_id    = $this->create_form( $this->full_form() );
		$profile_id = $this->create_finished_profile( $form_id );
		$this->api->with_list( 'list-two', 'Schools' );
		$markup = $this->submit(
			'forms',
			array(
				'form_ids'          => array( $form_id ),
				'destination_value' => 'list:list-two',
			),
			$profile_id
		);

		$this->assertSame( array( 'finished', 'attention', 'finished' ), $this->states( $markup ) );
		$this->assertStringContainsString( 'Your list has no “FirstName” field, so “Your name” isn&#039;t sent.', $markup );
		$this->assertCount( 2, Settings::get_profile( $profile_id )['field_map'] );

		$markup = $this->submit( 'fields', array( 'email_source' => 'email' ), $profile_id );
		$this->assertSame( array( 'finished', 'next', 'finished' ), $this->states( $markup ) );
		$this->assertStringNotContainsString( 'until the last one is saved', $markup, 'The last step is saved already.' );
	}

	/**
	 * Without EmailOctopus the saved matches stay on the page, and nothing is called on.
	 *
	 * @return void
	 */
	public function test_unreachable_emailoctopus_keeps_the_saved_matches() {
		$form_id    = $this->create_form( $this->full_form() );
		$profile_id = $this->create_finished_profile( $form_id );
		$this->api->stop();
		delete_option( 'emailoctopus_api_key' );
		$markup = $this->submit( 'outcome', $this->outcome_choices(), $profile_id );

		$this->assertStringContainsString( 'Step 3 is saved, but people can\'t join yet. Your EmailOctopus API key is missing.', html_entity_decode( $markup, ENT_QUOTES ) );
		$this->assertMatchesRegularExpression( '#API key is missing\.[^<]+<a href="[^"]+=emailoctopus[^"]*"#', $markup );
		$this->assertStringContainsString( 'Your saved matches haven&#039;t changed.', $markup );
		$this->assertMatchesRegularExpression( '#name="profile\[field_map\]\[FirstName\]\[source\]".*?<option value="your_name"  selected=.selected.>#s', $markup );
	}

	/**
	 * A refused save opens its own step again, with what was typed.
	 *
	 * @return void
	 */
	public function test_refused_step_opens_again() {
		$profile_id = $this->create_finished_profile( $this->create_form( $this->full_form() ) );
		$input      = $this->outcome_choices();

		$input['messages']['subscribed'] = 'Welcome!';

		$markup = $this->submit( 'outcome', $input, $profile_id, 1 );
		$this->assertStringContainsString( 'Check your changes, then save again.', $markup );
		$this->assertMatchesRegularExpression( '#data-ran-collapsible-card open>\s*<summary>\s*<h3 id="ran-step-outcome">#', $markup );
		$this->assertStringContainsString( '>Welcome!</textarea>', $markup );
		$this->assertSame( 3, substr_count( $markup, '<details' ), 'Only the steps fold.' );
	}

	/**
	 * Everything that changes the settings, and whether its nonce or its user is wrong.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public function provide_unauthorized_changes() {
		$cases = array();

		foreach ( array( 'create_profile', 'forms', 'fields', 'outcome', 'delete_profile' ) as $action ) {
			$cases[ $action . ', not an administrator' ] = array( $action, true );
			$cases[ $action . ', wrong nonce' ]          = array( $action, false );
		}

		return $cases;
	}

	/**
	 * Only an administrator who sent the form from this page can change the settings.
	 *
	 * @dataProvider provide_unauthorized_changes
	 *
	 * @param string $action Admin method to call, or the step to save.
	 * @param bool   $is_signed Whether the nonce is right, so that only the user is wrong.
	 * @return void
	 */
	public function test_unauthorized_changes_are_refused( $action, $is_signed ) {
		$form_id    = $this->create_form( $this->full_form() );
		$profile_id = $this->create_profile( array( $form_id ) );
		$before     = Settings::get_profiles();
		$input      = array_merge( array( 'label' => 'Changed' ), $this->field_choices(), $this->outcome_choices() );
		$refused    = false;

		if ( $is_signed ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		}

		try {
			$this->submit( $action, $input, 'create_profile' === $action ? '' : $profile_id, 0, $is_signed );
		} catch ( WPDieException $exception ) {
			$refused = true;
		}

		$this->assertTrue( $refused );
		$this->assertSame( $before, Settings::get_profiles() );
	}

	/**
	 * Finished steps aren't enough to say that a signup is on. The health check has to agree.
	 *
	 * @return void
	 */
	public function test_signup_is_not_called_on_if_the_health_check_disagrees() {
		$form_id    = $this->create_form( $this->full_form() );
		$profile_id = $this->create_finished_profile( $form_id );
		$other_id   = $this->create_profile( array() );
		$store      = get_option( Settings::OPTION_NAME );

		// Two profiles can only have the same form if the saved settings are damaged.
		$store['profiles'][ $other_id ]['form_ids'] = array( $form_id );
		update_option( Settings::OPTION_NAME, $store );
		$markup = $this->submit( 'outcome', $this->outcome_choices(), $profile_id );

		$this->assertSame( array( 'finished', 'finished', 'finished' ), $this->states( $markup ) );
		$this->assertStringContainsString( 'Step 3 is saved, but people can\'t join yet. This form is assigned to more than one', html_entity_decode( $markup, ENT_QUOTES ) );
		$this->assertStringNotContainsString( 'This signup is on.', $markup );
	}

	/**
	 * A page to land on that's no longer published needs attention, here and in the list.
	 *
	 * @return void
	 */
	public function test_unpublished_success_page_needs_attention() {
		$profile_id = $this->create_finished_profile( $this->create_form( $this->full_form() ) );
		$this->assertStringNotContainsString( 'Needs attention', $this->render( array() ) );

		wp_update_post(
			array(
				'ID'          => Settings::get_profile( $profile_id )['success_page_id'],
				'post_status' => 'draft',
			)
		);
		$markup = $this->render_profile( $profile_id );

		$this->assertSame( array( 'finished', 'finished', 'attention' ), $this->states( $markup ) );
		$this->assertStringContainsString( 'The page people land on isn&#039;t published any more.', $markup );
		$this->assertSame( 1, substr_count( $this->render( array() ), 'Needs attention' ) );
	}

	/**
	 * Changes that stop a form from being used, and what step 1 says about each.
	 *
	 * @return array<string,array{0:array{post_status?:string,post_content?:string},1:string}>
	 */
	public function provide_unusable_forms() {
		$form = '<!-- wp:jetpack/contact-form --><div></div><!-- /wp:jetpack/contact-form -->';

		return array(
			'not published' => array( array( 'post_status' => 'draft' ), '“Bookings” isn&#039;t published any more.' ),
			'two forms'     => array( array( 'post_content' => $form . $form ), '“Bookings” can&#039;t be used, because it isn&#039;t a single form.' ),
		);
	}

	/**
	 * Without a form that can be used, neither step 1 nor the choices that depend on it are finished.
	 *
	 * @dataProvider provide_unusable_forms
	 *
	 * @param array{post_status?:string,post_content?:string} $change Change to the form.
	 * @param string                                          $message Expected explanation.
	 * @return void
	 */
	public function test_unusable_form_needs_attention( $change, $message ) {
		$form_id    = $this->create_form( $this->full_form(), 'Bookings' );
		$profile_id = $this->create_finished_profile( $form_id );
		wp_update_post( array( 'ID' => $form_id ) + $change );
		$markup = $this->render_profile( $profile_id );

		$this->assertSame( array( 'attention', 'attention', 'finished' ), $this->states( $markup ) );
		$this->assertStringContainsString( $message, $markup );
		$this->assertStringContainsString( 'Finish step 1 first.', $markup );
		$this->assertSame( 'send_me_news', Settings::get_profile( $profile_id )['consent_source'] );
	}

	/**
	 * Names are shown as text, even if they look like HTML, and HTML is taken out of messages.
	 *
	 * @return void
	 */
	public function test_names_and_messages_are_escaped() {
		$form_id    = $this->create_form( $this->full_form(), 'Tea <b>& cake</b>' );
		$profile_id = $this->create_finished_profile( $form_id );
		$input      = $this->outcome_choices();

		$input['messages']['subscribed'] = '</textarea><b>Hello</b>';

		$editor = $this->submit( 'outcome', $input, $profile_id, 1 );
		$this->assertStringContainsString( '<span>Tea &lt;b&gt;&amp; cake&lt;/b&gt;</span>', $editor );
		$this->assertStringContainsString( '>Hello</textarea>', $editor );

		foreach ( array( $editor, $this->render( array() ) ) as $markup ) {
			$this->assertStringContainsString( 'Tea &lt;b&gt;', $markup );
			$this->assertStringNotContainsString( '<b>', $markup );
		}
	}

	/**
	 * The finished step says if any message has been changed.
	 *
	 * @return void
	 */
	public function test_changed_messages_are_noticed() {
		$profile_id = $this->create_finished_profile( $this->create_form( $this->full_form() ) );
		$input      = $this->outcome_choices();

		$this->assertSame( '', $input['messages']['existing'], 'It starts empty, and that still counts as standard.' );
		$markup = $this->submit( 'outcome', $input, $profile_id );
		$this->assertStringContainsString( 'with the standard messages.', $markup );

		// The message for people already on the list says why it's best left empty.
		$this->assertMatchesRegularExpression( '#<textarea[^>]* id="ran-message-existing"[^>]* aria-describedby="ran-message-existing-description"></textarea>#', $markup );
		$this->assertStringContainsString( 'id="ran-message-existing-description">Leave this empty to show the same message as someone new sees. A different message can reveal who’s on your mailing list,', $markup );

		$input['messages']['existing'] = 'You are already on the list.';
		$this->assertStringContainsString( 'with your own messages.', $this->submit( 'outcome', $input, $profile_id ) );
	}

	/**
	 * The page says if it already has the shortcode that shows the message.
	 *
	 * @return void
	 */
	public function test_shortcode_hint_knows_the_chosen_page() {
		$profile_id = $this->create_finished_profile( $this->create_form( $this->full_form() ) );
		$this->assertStringContainsString( 'Put this in a Shortcode block on that page', $this->render_profile( $profile_id ) );

		wp_update_post(
			array(
				'ID'           => Settings::get_profile( $profile_id )['success_page_id'],
				'post_content' => '[' . SubmissionMessages::SHORTCODE . ']',
			)
		);
		$this->assertStringContainsString( 'The page Thank you already has the shortcode', $this->render_profile( $profile_id ) );
	}

	/**
	 * A form in another profile leads to that profile instead of having a checkbox.
	 *
	 * An ID shows only where two forms share a name.
	 *
	 * @return void
	 */
	public function test_forms_in_other_profiles_link_to_them() {
		$taken    = $this->create_form( $this->full_form(), 'A taken form' );
		$owner_id = $this->create_profile( array( $taken ), 'list-one', 'Bookings & <b>visits</b>' );
		$twin     = $this->create_form( $this->full_form(), 'Contact' );
		$other    = $this->create_form( $this->full_form(), 'Contact' );
		$single   = $this->create_form( $this->full_form(), 'Visit' );
		$markup   = $this->render( array( 'view' => 'create' ) );

		$this->assertSame( array( $twin, $other, $single ), $this->choices( $markup ) );
		$this->assertStringContainsString( ">Contact (#$twin)", $markup );
		$this->assertStringContainsString( ">Contact (#$other)", $markup );
		$this->assertStringNotContainsString( "(#$single)", $markup );
		$this->assertStringContainsString( 'value="Save and continue"', $markup );
		$this->assertMatchesRegularExpression( '#>Visit<.*>Already set up</h4>.*A taken form.*<a href="[^"]*view=edit&\#038;profile_id=' . $owner_id . '">Edit Bookings &amp; visits</a>#s', $markup );

		$this->assertSame( array( $taken, $twin, $other, $single ), $this->choices( $this->render_profile( $owner_id ) ) );
		$this->assertStringNotContainsString( 'Already set up', $this->render_profile( $owner_id ) );
	}

	/**
	 * With every form in a profile, a new signup leads to those profiles and has nothing to save.
	 *
	 * @return void
	 */
	public function test_no_free_form_leaves_nothing_to_save() {
		$this->create_profile( array( $this->create_form( $this->full_form() ) ), 'list-one', 'Bookings' );
		$empty_id = $this->create_profile( array(), 'list-one', 'Schools' );
		$markup   = $this->render( array( 'view' => 'create' ) );

		$this->assertStringContainsString( 'All your forms are already set up. Edit one below, or add a new form to a page first.', $markup );
		$this->assertStringContainsString( '>Edit Bookings</a>', $markup );
		$this->assertSame( array(), $this->choices( $markup ) );

		foreach ( array( 'type="submit"', 'ran-profile-destination', 'ran-profile-label', 'ran-card-footer' ) as $part ) {
			$this->assertStringNotContainsString( $part, $markup );
			$this->assertStringContainsString( $part, $this->render_profile( $empty_id ), 'A saved profile can still change its list and name.' );
		}
	}

	/**
	 * With no form to choose, the page says how to make one.
	 *
	 * @return void
	 */
	public function test_no_forms_says_how_to_make_one() {
		$markup = $this->render( array( 'view' => 'create' ) );
		$this->assertStringContainsString( 'You have no saved Jetpack forms yet.', $markup );
		$this->assertStringContainsString( 'page=jetpack-forms-admin', $markup );
		$this->assertStringNotContainsString( 'type="submit"', $markup );

		$markup = $this->submit( 'create_profile', array( 'label' => ' ' ) );
		$this->assertStringContainsString( 'Choose a form, or enter a signup name.', $markup );
		$this->assertSame( array(), Settings::get_profiles() );
	}

	/**
	 * If Jetpack can't make saved forms, the page says what to change in Jetpack.
	 *
	 * @return void
	 */
	public function test_unavailable_saved_forms_say_what_to_change() {
		unregister_post_type( 'jetpack_form' );
		$old = $this->render( array( 'view' => 'create' ) );
		unregister_post_type( 'feedback' );
		$off = $this->render( array( 'view' => 'create' ) );
		register_post_type( 'feedback', array( 'public' => false ) );
		register_post_type( 'jetpack_form', array( 'public' => false ) );

		$this->assertStringContainsString( 'This plugin needs Jetpack 15.7.1 or newer.', $old );
		$this->assertStringContainsString( admin_url( 'plugins.php' ), $old );
		$this->assertStringContainsString( 'Activate Forms in Jetpack’s list of modules, then come back here.', $off );
		$this->assertStringContainsString( admin_url( 'admin.php?page=jetpack_modules' ), $off );

		foreach ( array( $old, $off ) as $markup ) {
			$this->assertStringNotContainsString( 'You have no saved Jetpack forms yet.', $markup );
			$this->assertStringNotContainsString( 'type="submit"', $markup );
		}
	}

	/**
	 * Rows in the list say what each button is for, and which setups aren't finished.
	 *
	 * @return void
	 */
	public function test_list_names_each_row_and_column() {
		$this->create_finished_profile( $this->create_form( $this->full_form() ) );
		$this->create_profile( array(), 'list-one', 'Schools' );
		$markup = $this->render( array() );

		foreach ( array( 'Edit Newsletter', 'Health of Newsletter', 'Delete Newsletter', 'Finish setup of Schools', 'Health of Schools', 'Delete Schools' ) as $name ) {
			$this->assertSame( 1, substr_count( $markup, 'aria-label="' . $name . '"' ), $name );
		}

		$this->assertSame( 1, substr_count( $markup, 'Setup not finished' ) );
		preg_match_all( '#<th scope="col">([^<]+)</th>#', $markup, $headings );
		preg_match_all( '#data-colname="([^"]+)"#', $markup, $labels );
		$this->assertSame( array_merge( array_slice( $headings[1], 1 ), array_slice( $headings[1], 1 ) ), $labels[1] );
	}

	/**
	 * Send one of the page's forms, and get the page it leads to.
	 *
	 * @param string              $action Admin method to call, or the step to save.
	 * @param array<string,mixed> $input Values for `profile`.
	 * @param string              $profile_id Profile UUID, or an empty string for a new profile.
	 * @param int                 $revision Revision to send, or 0 for the current one.
	 * @param bool                $is_signed Whether to send the right nonce.
	 * @return string Page markup.
	 */
	private function submit( $action, $input, $profile_id = '', $revision = 0, $is_signed = true ) {
		$is_step = in_array( $action, SetupSteps::STEPS, true );
		$nonce   = 'ran_emailoctopus_for_jetpack_forms_' . ( $is_step ? 'save_' : '' ) . $action;

		if ( '' !== $profile_id ) {
			$nonce   .= '_' . $profile_id;
			$revision = 0 !== $revision ? $revision : Settings::get_profile( $profile_id )['revision'];
		}

		$_POST    = array(
			'_wpnonce'         => $is_signed ? wp_create_nonce( $nonce ) : 'wrong',
			'step'             => $is_step ? $action : '',
			'profile_id'       => $profile_id,
			'profile_revision' => $revision,
			'profile'          => $input,
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test request mirrors the nonce-protected POST.
		call_user_func( array( Admin::class, $is_step ? 'save_step' : $action ) );

		return $this->render_redirect();
	}

	/**
	 * Render the page the last request redirected to.
	 *
	 * @return string Page markup.
	 */
	private function render_redirect() {
		parse_str( (string) wp_parse_url( $this->redirect, PHP_URL_QUERY ), $query );
		return $this->render( $query );
	}

	/**
	 * Render the editor of a saved profile.
	 *
	 * @param string $profile_id Profile UUID.
	 * @return string Page markup.
	 */
	private function render_profile( $profile_id ) {
		return $this->render(
			array(
				'view'       => 'edit',
				'profile_id' => $profile_id,
			)
		);
	}

	/**
	 * Render one Settings view.
	 *
	 * @param array<string,string> $query Query arguments, such as the view.
	 * @return string Page markup.
	 */
	private function render( $query ) {
		$_GET = array_merge(
			array(
				'page' => Admin::PAGE_SLUG,
				'tab'  => 'settings',
			),
			$query
		);
		ob_start();
		Admin::render_page();
		return (string) ob_get_clean();
	}

	/**
	 * Read which forms have a checkbox on the page.
	 *
	 * @param string $markup Page markup.
	 * @return list<int> Saved form IDs in order.
	 */
	private function choices( $markup ) {
		preg_match_all( '#type="checkbox" value="(\d+)"#', $markup, $choices );
		return array_map( 'intval', $choices[1] );
	}

	/**
	 * Read the state of each step from the page.
	 *
	 * @param string $markup Page markup.
	 * @return list<string> States in order.
	 */
	private function states( $markup ) {
		preg_match_all( '#data-state="([^"]+)"#', $markup, $states );
		return $states[1];
	}

	/**
	 * Send a ticked submission, and check whether anyone was added to the list.
	 *
	 * @param int $form_id Saved form ID.
	 * @param int $expected Number of people EmailOctopus should be sent.
	 * @return void
	 */
	private function assert_signups( $form_id, $expected ) {
		$feedback_id                        = self::factory()->post->create();
		$this->api->requests                = array();
		Feedback::$form_ids[ $feedback_id ] = $form_id;
		$this->send_fields(
			$feedback_id,
			array(
				array(
					'label' => 'Send me news',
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
				'1_Your name'    => 'Ada Lovelace',
				'2_Email'        => 'ada@example.com',
				'3_Send me news' => 'Yes',
			),
			array()
		);
		$this->assertCount( $expected, $this->api->contacts() );
	}

	/**
	 * Create a profile that has its first step saved.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @param string         $list_id EmailOctopus list ID.
	 * @param string         $label Profile name.
	 * @return string Profile UUID.
	 */
	private function create_profile( $form_ids, $list_id = 'list-one', $label = 'Newsletter' ) {
		$profile_id = Settings::create_profile(
			array(
				'label'       => $label,
				'form_ids'    => $form_ids,
				'destination' => array(
					'type' => 'list',
					'id'   => $list_id,
				),
			)
		);
		$this->assertIsString( $profile_id );
		return $profile_id;
	}

	/**
	 * Create a profile that has every step saved.
	 *
	 * @param int $form_id Saved form ID.
	 * @return string Profile UUID.
	 */
	private function create_finished_profile( $form_id ) {
		$profile_id = $this->create_profile( array( $form_id ) );
		$this->assertSame( 2, Settings::update_profile_step( $profile_id, 1, 'fields', $this->field_choices() ) );
		$this->assertSame( 3, Settings::update_profile_step( $profile_id, 2, 'outcome', $this->outcome_choices() ) );
		$this->assertSame( array( 'finished', 'finished', 'finished' ), array_values( array_column( SetupSteps::get( IntegrationResolver::get_profile( $profile_id ), $this->custom_fields() ), 'state' ) ) );
		return $profile_id;
	}

	/**
	 * Fields in the stand-in list, as the editor reads them.
	 *
	 * @return array<int,array{tag:string,type:string,label:string}>
	 */
	private function custom_fields() {
		$fields = array();

		foreach ( array(
			'FirstName' => 'First name',
			'LastName'  => 'Last name',
		) as $tag => $label ) {
			$fields[] = array(
				'tag'   => $tag,
				'type'  => 'text',
				'label' => $label,
			);
		}

		return $fields;
	}

	/**
	 * Values for step 2 that match full_form().
	 *
	 * @return array<string,mixed>
	 */
	private function field_choices() {
		return array(
			'email_source'   => 'email',
			'consent_source' => 'send_me_news',
			'field_map'      => array(
				'FirstName' => array(
					'source'    => 'your_name',
					'transform' => 'first_word',
				),
				'LastName'  => array(
					'source'    => 'your_name',
					'transform' => 'remaining_words',
				),
			),
		);
	}

	/**
	 * Values for step 3, with a new page and the standard messages.
	 *
	 * @return array<string,mixed>
	 */
	private function outcome_choices() {
		return array(
			'success_page_id' => self::factory()->post->create(
				array(
					'post_type'  => 'page',
					'post_title' => 'Thank you',
				)
			),
			'messages'        => Settings::get_profile_defaults()['messages'],
		);
	}

	/**
	 * A name, an email address and one box to tick.
	 *
	 * @return string Block markup.
	 */
	private function full_form() {
		return $this->field( 'name', 'Your name' ) . $this->field( 'email', 'Email' ) . $this->field( 'checkbox', 'Send me news' );
	}

	/**
	 * Build one field as Jetpack saves it.
	 *
	 * @param string $type Field type.
	 * @param string $label Field label.
	 * @param string $attributes Block attributes as JSON, or an empty string.
	 * @return string Block markup.
	 */
	private function field( $type, $label, $attributes = '' ) {
		return sprintf( '<!-- wp:jetpack/field-%1$s %3$s --><div><!-- wp:jetpack/label {"label":"%2$s"} /--></div><!-- /wp:jetpack/field-%1$s -->', $type, $label, $attributes );
	}

	/**
	 * Put fields in a form.
	 *
	 * @param string $fields Field blocks.
	 * @return string Block markup.
	 */
	private function form( $fields ) {
		return '<!-- wp:jetpack/contact-form --><div class="wp-block-jetpack-contact-form">' . $fields . '</div><!-- /wp:jetpack/contact-form -->';
	}

	/**
	 * Create a published saved form.
	 *
	 * @param string $fields Field blocks.
	 * @param string $title Form name.
	 * @return int Saved form ID.
	 */
	private function create_form( $fields, $title = 'Saved form' ) {
		return self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_title'   => $title,
				'post_content' => $this->form( $fields ),
			)
		);
	}
}
