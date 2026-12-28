<?php
/**
 * Profile field mapping and provider destination coverage.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

use Automattic\Jetpack\Forms\ContactForm\Feedback;
use RAN\EmailOctopusForJetpackForms\EmailOctopusApi;
use RAN\EmailOctopusForJetpackForms\EmailOctopusFieldMapper;
use RAN\EmailOctopusForJetpackForms\EmailOctopusSubscriber;
use RAN\EmailOctopusForJetpackForms\FieldSuggestions;
use RAN\EmailOctopusForJetpackForms\HealthCheck;
use RAN\EmailOctopusForJetpackForms\IntegrationResolver;
use RAN\EmailOctopusForJetpackForms\JetpackForms;
use RAN\EmailOctopusForJetpackForms\Settings;

/**
 * Prove mappings and provider resolution remain profile-local.
 */
class RAN_EmailOctopus_For_Jetpack_Forms_Profile_Field_Mapping_Test extends WP_UnitTestCase {
	use RAN_EmailOctopus_For_Jetpack_Forms_Rendered_Form;

	/**
	 * Immutable test profile UUID.
	 */
	const PROFILE_ID = '77777777-7777-4777-8777-777777777777';

	/**
	 * Reset provider and profile state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION_NAME );
		delete_option( 'emailoctopus_api_key' );
	}

	/**
	 * Every advertised transform produces its documented payload value.
	 *
	 * @return void
	 */
	public function test_every_supported_transform_is_applied() {
		$this->assertSame( Settings::TRANSFORMS, array_keys( EmailOctopusFieldMapper::get_transform_options() ) );

		$payload = EmailOctopusFieldMapper::build_fields_payload(
			array( '1_Full Name' => '  Ada Augusta Lovelace  ' ),
			array(
				'AsIs'      => array(
					'source'    => 'full_name',
					'transform' => 'as_is',
				),
				'First'     => array(
					'source'    => 'full_name',
					'transform' => 'first_word',
				),
				'Remaining' => array(
					'source'    => 'full_name',
					'transform' => 'remaining_words',
				),
				'Lower'     => array(
					'source'    => 'full_name',
					'transform' => 'lowercase',
				),
			)
		);

		$this->assertSame(
			array(
				'AsIs'      => array( 'Ada Augusta Lovelace' ),
				'First'     => array( 'Ada' ),
				'Remaining' => array( 'Augusta Lovelace' ),
				'Lower'     => array( 'ada augusta lovelace' ),
			),
			$payload
		);
	}

	/**
	 * Only a ticked box counts, in any language, and only if the form that was sent left it to the visitor.
	 *
	 * @dataProvider provide_consent_values
	 *
	 * @param array<string,mixed>            $all_values Submitted Jetpack values.
	 * @param array<int,array<string,mixed>> $fields     Settings of the fields on the form that was sent.
	 * @param bool                           $expected   Whether the visitor opted in.
	 * @return void
	 */
	public function test_only_a_ticked_box_is_consent( $all_values, $fields, $expected ) {
		$this->assertSame( $expected, EmailOctopusFieldMapper::has_submitted_consent( $all_values, $fields, 'consent' ) );
	}

	/**
	 * Submitted consent values.
	 *
	 * @return array<string,array{array<string,mixed>,array<int,array<string,mixed>>,bool}>
	 */
	public function provide_consent_values() {
		$box     = array(
			'label' => 'Consent',
			'type'  => 'checkbox',
		);
		$consent = array(
			'label'       => 'Consent',
			'type'        => 'consent',
			'consenttype' => 'explicit',
		);

		return array(
			'English'              => array( array( '2_Consent' => 'Yes' ), array( $box ), true ),
			'German'               => array( array( '2_Consent' => 'Ja' ), array( $box ), true ),
			'Japanese'             => array( array( '2_Consent' => 'はい' ), array( $box ), true ),
			'consent field'        => array( array( '2_Consent' => 'Ja' ), array( $consent ), true ),
			'label Jetpack uses'   => array(
				array(
					'2_Consent' => 'Yes',
					'consent'   => false,
				),
				array( $box ),
				true,
			),
			'unticked'             => array( array( '2_Consent' => '' ), array( $box ), false ),
			'only spaces'          => array( array( '2_Consent' => '  ' ), array( $box ), false ),
			'empty list'           => array( array( '2_Consent' => array() ), array( $box ), false ),
			'zero'                 => array( array( '2_Consent' => '0' ), array( $box ), false ),
			'no'                   => array( array( '2_Consent' => 'No' ), array( $box ), false ),
			'not submitted'        => array( array( '1_Email' => 'reader@example.com' ), array( $box ), false ),
			'unknown fields'       => array( array( '2_Consent' => 'Yes' ), array(), false ),
			'radio answered no'    => array( array( '2_Consent' => 'Nein' ), array( array( 'type' => 'radio' ) + $box ), false ),
			'was implicit'         => array( array( '2_Consent' => 'Yes' ), array( array( 'consenttype' => null ) + $consent ), false ),
			'was required'         => array( array( '2_Consent' => 'Yes' ), array( array( 'required' => true ) + $box ), false ),
			'was ticked for them'  => array( array( '2_Consent' => 'Yes' ), array( array( 'default' => 'true' ) + $box ), false ),
			'text with same label' => array(
				array(
					'1_Consent' => 'no thanks',
					'2_Consent' => '',
				),
				array( array( 'type' => 'text' ) + $box, $box ),
				false,
			),
		);
	}

	/**
	 * The key offered in the settings matches the one Jetpack submits.
	 *
	 * Jetpack encodes commas and some other characters only in the submission.
	 *
	 * @dataProvider provide_encoded_labels
	 *
	 * @param string $label         Label in the saved form.
	 * @param string $submitted_key Key in Jetpack's submitted values.
	 * @return void
	 */
	public function test_label_punctuation_does_not_block_consent( $label, $submitted_key ) {
		$form_id = $this->create_form_with_boxes( array( $label ) );
		$fields  = EmailOctopusFieldMapper::get_newsletter_source_fields( array( $form_id ) );
		$box     = array(
			'label' => substr( $submitted_key, 2 ),
			'type'  => 'checkbox',
		);

		$this->assertCount( 1, $fields );
		$this->assertTrue( EmailOctopusFieldMapper::has_submitted_consent( array( $submitted_key => 'Yes' ), array( $box ), $fields[0]['key'] ) );
	}

	/**
	 * Two labels that Jetpack submits as the same text aren't offered, and a tick in either isn't consent.
	 *
	 * @testWith ["Mail from &lt;a@example.com&gt;", "Mail from &lt;b@example.com&gt;"]
	 *           ["Mail from &lt;a@example.com&gt;", "Mail from"]
	 *
	 * @param string $first  Label of the first box in the saved form.
	 * @param string $second Label of the second box.
	 * @return void
	 */
	public function test_labels_that_differ_only_in_angle_brackets_are_ambiguous( $first, $second ) {
		$box = array(
			'label' => 'Mail from ',
			'type'  => 'checkbox',
		);

		$this->assertSame( array(), EmailOctopusFieldMapper::get_newsletter_source_fields( array( $this->create_form_with_boxes( array( $first, $second ) ) ) ) );
		$this->assertFalse( EmailOctopusFieldMapper::has_submitted_consent( array( '2_Mail from ' => 'Yes' ), array( $box, $box ), 'mail_from' ) );
	}

	/**
	 * A label with letters from any alphabet gets a key from all of them, and saving the key keeps it.
	 *
	 * @return void
	 */
	public function test_labels_in_any_alphabet_have_their_own_key() {
		$labels = array( 'Новости', 'Имя', 'ニュースレター', 'お名前', '★', '☆', 'Ваш e-mail', 'Новости на e-mail', 'Имя 2' );
		$keys   = array_map( array( EmailOctopusFieldMapper::class, 'normalize_source_key' ), $labels );

		$this->assertCount( count( $labels ), array_unique( $keys ) );

		foreach ( $keys as $key ) {
			$this->assertMatchesRegularExpression( '/^label_[0-9a-f]{12}$/', $key );
			$this->assertSame( $key, EmailOctopusFieldMapper::normalize_source_key( $key ) );
		}

		$this->assertSame( 'renamed or removed field', EmailOctopusFieldMapper::get_source_label( array(), $keys[0] ) );
	}

	/**
	 * Saved profiles depend on these keys, so they can't change.
	 *
	 * @return void
	 */
	public function test_other_labels_keep_their_key() {
		$keys = array(
			'First name' => 'first_name',
			' E-mail: '  => 'e_mail',
			'Prénom'     => 'pr_nom',
			'Größe 2 ©'  => 'gr_e_2',
			'label_news' => 'label_news',
			'  '         => '',
			''           => '',
		);

		foreach ( $keys as $label => $key ) {
			$this->assertSame( $key, EmailOctopusFieldMapper::normalize_source_key( (string) $label ), 'Label: ' . $label );
		}
	}

	/**
	 * A form with labels in another alphabet, or with a percent sign, signs people up, from the settings to EmailOctopus.
	 *
	 * @dataProvider provide_form_labels
	 *
	 * @param array<int,string> $labels Labels of the name field, the email field and the box.
	 * @return void
	 */
	public function test_form_in_another_alphabet_signs_people_up( $labels ) {
		$fields     = array(
			'name'     => 'label',
			'email'    => 'label',
			'checkbox' => 'option',
		);
		$blocks     = '';
		$all_values = array();
		$sent       = array();

		foreach ( array_keys( $fields ) as $index => $type ) {
			$blocks .= '<!-- wp:jetpack/field-' . $type . ' --><div><!-- wp:jetpack/' . $fields[ $type ] . ' ' . serialize_block_attributes( array( 'label' => $labels[ $index ] ) ) . ' /--></div><!-- /wp:jetpack/field-' . $type . ' -->';
			$sent[]  = array(
				'label' => $labels[ $index ],
				'type'  => $type,
			);

			$all_values[ ( $index + 1 ) . '_' . esc_html( $labels[ $index ] ) ] = array( 'Ada', 'ada@example.com', 'Yes' )[ $index ];
		}

		$form_id    = self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_content' => wp_slash( '<!-- wp:jetpack/contact-form --><div>' . $blocks . '</div><!-- /wp:jetpack/contact-form -->' ),
			)
		);
		$custom     = array(
			'tag'   => 'Name',
			'type'  => 'text',
			'label' => $labels[0],
		);
		$profile_id = Settings::create_profile(
			array(
				'label'       => $labels[0],
				'form_ids'    => array( $form_id ),
				'destination' => array(
					'type' => 'list',
					'id'   => 'list-one',
				),
			)
		);
		Settings::update_profile_step( $profile_id, 1, 'fields', FieldSuggestions::get( array( $form_id ), array( $custom ) ) );
		Settings::update_profile_step( $profile_id, 2, 'outcome', array( 'success_page_id' => self::factory()->post->create( array( 'post_type' => 'page' ) ) ) );

		$api         = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'list-one', 'List', false, array( $custom ) );
		$feedback_id = self::factory()->post->create();

		Feedback::$form_ids[ $feedback_id ] = $form_id;
		$this->send_fields( $feedback_id, $sent );
		JetpackForms::subscribe_newsletter_opt_in( $feedback_id, array(), '', '', array(), $all_values, array() );
		$api->stop();

		$this->assertSame( 'subscribed', get_post_meta( $feedback_id, '_ran_emailoctopus_subscription_status', true ) );
		$this->assertCount( 1, $api->contacts() );
		$this->assertSame( array( 'Name' => 'Ada' ), $api->contacts()[0]['body']['fields'] );
		$this->assertContains( 'Configured source "' . html_entity_decode( sanitize_text_field( $labels[2] ), ENT_QUOTES ) . '" is compatible with every routable form in this signup.', array_map( 'html_entity_decode', array_column( HealthCheck::get_profile_summary( $profile_id )['checks'], 'message' ) ) );
	}

	/**
	 * Labels of a name field, an email field and a box, with punctuation that Jetpack encodes.
	 *
	 * @return array<string,array{array<int,string>}>
	 */
	public function provide_form_labels() {
		return array(
			'Russian'  => array( array( 'Имя', 'Эл. почта', 'Подпишите меня на новости, «театр» & кино!' ) ),
			'Japanese' => array( array( 'お名前', 'メールアドレス', 'ニュースレターを受け取る（無料）' ) ),
			'mixed'    => array( array( 'Имя', 'Ваш e-mail', 'Новости на e-mail, скидка %50' ) ),
			'Turkish'  => array( array( 'Name', 'E-posta', 'Haberler ve %20 indirim istiyorum' ) ),
		);
	}

	/**
	 * Saved labels and the keys Jetpack submits for them.
	 *
	 * @return array<string,array{string,string}>
	 */
	public function provide_encoded_labels() {
		return array(
			'comma'     => array( 'Yes, sign me up', '2_Yes&#44; sign me up' ),
			'brackets'  => array( 'News [monthly]', '2_News &#91;monthly&#93;' ),
			'ampersand' => array( 'News &amp; offers', '2_News & offers' ),
			'space'     => array( 'News&nbsp;letter', '2_News&nbsp;letter' ),
			'address'   => array( 'Mail from &lt;news@example.com&gt;', '2_Mail from ' ),
			'tags'      => array( 'Use &lt;b&gt;bold&lt;/b&gt; words', '2_Use bold words' ),
			'less than' => array( 'Kids &lt;12 news', '2_Kids &lt;12 news' ),
			'encoded'   => array( 'Tea &amp;amp; cake', '2_Tea & cake' ),
		);
	}

	/**
	 * Answers to file and image choice fields, as Jetpack submits them.
	 *
	 * @return array<string,array{array<string,mixed>}>
	 */
	public function provide_unsendable_answers() {
		return array(
			'file'         => array(
				array(
					'field_id' => 'g12-upload',
					'files'    => array( array( 'name' => 'a.pdf' ) ),
				),
			),
			'no file'      => array(
				array(
					'field_id' => 'g12-upload',
					'files'    => array(),
				),
			),
			'image choice' => array(
				array(
					'type'    => 'image-select',
					'choices' => array( array( 'selected' => 'A' ) ),
				),
			),
		);
	}

	/**
	 * Nothing is sent for a file or image choice field that was matched before.
	 *
	 * @dataProvider provide_unsendable_answers
	 *
	 * @param array<string,mixed> $answer Submitted answer.
	 * @return void
	 */
	public function test_files_and_pictures_are_not_sent( $answer ) {
		$this->assertSame(
			array( 'Days' => array( 'Monday', 'Friday' ) ),
			EmailOctopusFieldMapper::build_fields_payload(
				array(
					'1_File' => $answer,
					'2_Days' => array( 'Monday', 'Friday' ),
				),
				array(
					'File' => array( 'source' => 'file' ),
					'Days' => array( 'source' => 'days' ),
				)
			)
		);
	}

	/**
	 * A one-word value is intentionally omitted by remaining_words.
	 *
	 * @return void
	 */
	public function test_empty_transform_result_is_omitted() {
		$this->assertSame(
			array(),
			EmailOctopusFieldMapper::build_fields_payload(
				array( 'Name' => 'Ada' ),
				array(
					'LastName' => array(
						'source'    => 'name',
						'transform' => 'remaining_words',
					),
				)
			)
		);
	}

	/**
	 * Values take the type of the list's field, and one that doesn't fit is left out.
	 *
	 * @return void
	 */
	public function test_values_are_converted_to_the_types_of_the_list_fields() {
		$list = array(
			'fields' => array(
				array(
					'tag'  => 'Town',
					'type' => 'text',
				),
				array(
					'tag'  => 'Pets',
					'type' => 'number',
				),
				array(
					'tag'  => 'BadNumber',
					'type' => 'number',
				),
				array(
					'tag'  => 'Decimal',
					'type' => 'number',
				),
				array(
					'tag'  => 'Birthday',
					'type' => 'date',
				),
				array(
					'tag'  => 'BadDate',
					'type' => 'date',
				),
				array(
					'tag'  => 'LocalDate',
					'type' => 'date',
				),
				array(
					'tag'     => 'Size',
					'type'    => 'choice_single',
					'choices' => array( 'Small', 'Large' ),
				),
				array(
					'tag'     => 'BadSize',
					'type'    => 'choice_single',
					'choices' => array( 'Small', 'Large' ),
				),
				array(
					'tag'     => 'Topics',
					'type'    => 'choice_multiple',
					'choices' => array( 'Music', 'Film', '> 18' ),
				),
				array(
					'tag'  => 'Notes',
					'type' => 'text',
				),
			),
		);

		$this->assertSame(
			array(
				'Town'     => '42',
				'Pets'     => 2,
				'Birthday' => '2024-02-29',
				'Size'     => 'Large',
				'Topics'   => array( 'Film', '> 18' ),
				'Notes'    => 'One, Two',
			),
			EmailOctopusFieldMapper::match_list_fields(
				array(
					'Town'      => array( '42' ),
					'Pets'      => array( '02' ),
					'BadNumber' => array( 'two' ),
					'Decimal'   => array( '1.5' ),
					'Birthday'  => array( '2024-02-29' ),
					'BadDate'   => array( '2023-02-29' ),
					'LocalDate' => array( '29/02/2024' ),
					'Size'      => array( 'Large' ),
					'BadSize'   => array( 'Medium' ),
					'Topics'    => array( '&gt; 18', 'Film', 'Unknown' ),
					'Notes'     => array( 'One', 'Two' ),
					'Deleted'   => array( 'No longer in the list' ),
				),
				$list
			)
		);
	}

	/**
	 * The signup follows the list's own setting for confirming by email.
	 *
	 * @testWith [true, "pending"]
	 *           [false, "subscribed"]
	 *
	 * @param bool   $double_opt_in Whether the list asks people to confirm.
	 * @param string $status Status sent, and the result.
	 * @return void
	 */
	public function test_signup_follows_the_double_opt_in_setting( $double_opt_in, $status ) {
		$this->store_profile( 'my-list' );
		$api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', $double_opt_in );

		$result = $this->subscribe();

		$api->stop();
		$this->assertSame( array( 'outcome' => $status ), $result );
		$this->assertSame(
			array(
				array(
					'method' => 'GET',
					'path'   => '/lists/my-list',
					'body'   => null,
				),
				array(
					'method' => 'POST',
					'path'   => '/lists/my-list/contacts',
					'body'   => array(
						'email_address' => 'Ada@example.com',
						'status'        => $status,
					),
				),
			),
			$api->requests
		);
	}

	/**
	 * Nobody is added when the list's setting is unknown.
	 *
	 * @return void
	 */
	public function test_unknown_double_opt_in_setting_sends_no_contact() {
		$this->store_profile( 'my-list' );
		$api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		unset( $api->lists['my-list']['double_opt_in'] );

		$result = $this->subscribe();

		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( 'ran_emailoctopus_for_jetpack_forms_emailoctopus_unknown_opt_in', $result->get_error_code() );
		$this->assertSame( array(), $api->contacts() );
	}

	/**
	 * Someone already on the list is not an error, and the result says what a new signup would get.
	 *
	 * @dataProvider data_opt_in_settings
	 * @param bool   $double_opt_in Whether the list asks people to confirm.
	 * @param string $outcome       Expected result.
	 * @return void
	 */
	public function test_someone_already_on_the_list_is_reported_as_existing( $double_opt_in, $outcome ) {
		$this->store_profile( 'my-list' );
		$api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );

		$api->lists['my-list']['double_opt_in'] = $double_opt_in;
		$api->existing                          = array( 'ada@example.com' => 'subscribed' );

		$result = $this->subscribe();

		$api->stop();
		$this->assertSame( array( 'outcome' => $outcome ), $result );
	}

	/**
	 * Both kinds of list.
	 *
	 * @return array<string,array{0:bool,1:string}>
	 */
	public static function data_opt_in_settings() {
		return array(
			'asks people to confirm' => array( true, 'existing_pending' ),
			'adds people at once'    => array( false, 'existing_subscribed' ),
		);
	}

	/**
	 * Someone who unsubscribed and ticks the box again is added back, as the list's own setting says.
	 *
	 * @dataProvider data_opt_in_settings
	 *
	 * @param bool   $double_opt_in Whether the list asks people to confirm.
	 * @param string $outcome Result for someone already on the list.
	 * @return void
	 */
	public function test_someone_who_unsubscribed_can_join_again( $double_opt_in, $outcome ) {
		$status = str_replace( 'existing_', '', $outcome );
		$this->store_profile( 'my-list' );
		$api           = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', $double_opt_in );
		$api->existing = array( 'ada@example.com' => 'unsubscribed' );

		$result = $this->subscribe();

		$api->stop();
		$this->assertSame( array( 'outcome' => $status ), $result );
		$this->assertSame( array( 'ada@example.com' => $status ), $api->existing );
	}

	/**
	 * Someone who hasn't confirmed yet still has to, even if the list has since stopped asking.
	 *
	 * @return void
	 */
	public function test_someone_waiting_to_confirm_is_left_waiting() {
		$this->store_profile( 'my-list' );
		$api           = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		$api->existing = array( 'ada@example.com' => 'pending' );

		$this->subscribe();

		$api->stop();
		$this->assertSame( array( 'ada@example.com' => 'pending' ), $api->existing );
	}

	/**
	 * If EmailOctopus can't find out about someone, or add them back, the result says so.
	 *
	 * @testWith ["GET"]
	 *           ["PUT"]
	 *
	 * @param string $refused Request that fails.
	 * @return void
	 */
	public function test_failing_to_add_someone_back_is_a_failure( $refused ) {
		$this->store_profile( 'my-list' );
		$api           = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		$api->existing = array( 'ada@example.com' => 'unsubscribed' );
		$refuse        = static fn( $response, $args, $url ) => $refused === $args['method'] && str_contains( $url, '/contacts/' ) ? RAN_EmailOctopus_For_Jetpack_Forms_Api_Double::problem( 500, 'Server error.' ) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 3 );

		$result = $this->subscribe();

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertWPError( $result );
	}

	/**
	 * A key EmailOctopus refuses gets an explanation, and nobody is sent.
	 *
	 * @return void
	 */
	public function test_refused_api_key_is_explained() {
		$this->store_profile( 'my-list' );
		$api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		update_option( 'emailoctopus_api_key', '00000000-0000-0000-0000-000000000000' );

		$result = $this->subscribe();

		$api->stop();
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'legacy', $result->get_error_message() );
		$this->assertStringNotContainsString( '00000000', $result->get_error_message() );
		$this->assertSame( array(), $api->contacts() );
	}

	/**
	 * A deleted list, or a failed connection, never leads to a contact request.
	 *
	 * @return void
	 */
	public function test_unreadable_list_sends_no_contact() {
		$this->store_profile( 'deleted-list' );
		$api = new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double();

		$result = $this->subscribe();

		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( 'ran_emailoctopus_for_jetpack_forms_emailoctopus_not_found', $result->get_error_code() );
		$this->assertCount( 1, $api->requests );

		$timeout = 0;
		$fail    = static function ( $preempt, $args ) use ( &$timeout ) {
			$timeout = $args['timeout'];
			return new WP_Error( 'provider_unavailable', 'Provider unavailable.' );
		};
		add_filter( 'pre_http_request', $fail, 10, 2 );
		$result = $this->subscribe();
		remove_filter( 'pre_http_request', $fail );
		$this->assertSame( 'provider_unavailable', $result->get_error_code() );
		$this->assertSame( 5, $timeout, 'The visitor waits for this request.' );
	}

	/**
	 * A real signup sends typed values, and keeps every ticked choice.
	 *
	 * @return void
	 */
	public function test_signup_sends_typed_values() {
		$this->store_profile( 'my-list', array( 'Pets', 'Topics' ) );
		$api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', false, $this->typed_fields() );

		$result = $this->subscribe(
			array(
				'1_Pets'   => '2',
				'2_Topics' => array( 'Music', 'Film' ),
			)
		);

		$api->stop();
		$this->assertSame( array( 'outcome' => 'subscribed' ), $result );
		$this->assertCount( 1, $api->contacts() );
		$this->assertSame(
			array(
				'Pets'   => 2,
				'Topics' => array( 'Music', 'Film' ),
			),
			$api->contacts()[0]['body']['fields']
		);
	}

	/**
	 * If EmailOctopus refuses a field, the person is still added, once and without the fields.
	 *
	 * @return void
	 */
	public function test_refused_field_does_not_lose_the_signup() {
		$this->store_profile( 'my-list', array( 'Pets' ) );
		$api    = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', true, $this->typed_fields() );
		$refuse = static fn( $response, $args ) => str_contains( (string) ( $args['body'] ?? '' ), '"fields"' ) ? RAN_EmailOctopus_For_Jetpack_Forms_Api_Double::problem( 422, 'Unprocessable content.', '/fields/Pets' ) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 2 );

		$result = $this->subscribe( array( '1_Pets' => '2' ) );

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertSame( 'pending', $result['outcome'] );
		$this->assertSame( 'Unprocessable content. /fields/Pets This value is not valid.', $result['fields_error']->get_error_message() );
		$this->assertCount( 2, $api->contacts() );
		$this->assertSame(
			array(
				'email_address' => 'Ada@example.com',
				'status'        => 'pending',
			),
			$api->contacts()[1]['body']
		);
	}

	/**
	 * A refused field doesn't give away that someone is already on the list.
	 *
	 * @return void
	 */
	public function test_refused_field_for_someone_already_on_the_list_is_existing() {
		$this->store_profile( 'my-list', array( 'Pets' ) );
		$api           = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', true, $this->typed_fields() );
		$api->existing = array( 'ada@example.com' => 'pending' );
		$refuse        = static fn( $response, $args ) => str_contains( (string) ( $args['body'] ?? '' ), '"fields"' ) ? RAN_EmailOctopus_For_Jetpack_Forms_Api_Double::problem( 422, 'Unprocessable content.', '/fields/Pets' ) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 2 );

		$result = $this->subscribe( array( '1_Pets' => '2' ) );

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertCount( 2, $api->contacts() );
		$this->assertSame( array( 'outcome' => 'existing_pending' ), $result );
	}

	/**
	 * Jetpack's own details about a message are never sent in place of a field.
	 *
	 * @return void
	 */
	public function test_values_jetpack_adds_are_not_fields() {
		$field_map = array( 'Title' => array( 'source' => 'entry_title' ) );
		$details   = array( 'entry_title' => 'Contact page' );

		$this->assertSame( array(), EmailOctopusFieldMapper::build_fields_payload( $details, $field_map ) );
		$this->assertSame( array( 'Title' => array( 'My story' ) ), EmailOctopusFieldMapper::build_fields_payload( $details + array( '3_Entry title' => 'My story' ), $field_map ) );
	}

	/**
	 * A refusal without fields isn't retried, and names what EmailOctopus objected to.
	 *
	 * @return void
	 */
	public function test_refused_address_is_named_in_the_error() {
		$this->store_profile( 'my-list' );
		$api    = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		$refuse = static fn( $response, $args ) => 'POST' === $args['method'] ? RAN_EmailOctopus_For_Jetpack_Forms_Api_Double::problem( 422, 'Unprocessable content.', '/email_address' ) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 2 );

		$result = $this->subscribe();

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( 'Unprocessable content. /email_address This value is not valid.', $result->get_error_message() );
		$this->assertCount( 1, $api->contacts() );
	}

	/**
	 * The result comes from the status EmailOctopus saved, not the one that was sent.
	 *
	 * @testWith ["pending", "pending"]
	 *           ["unsubscribed", ""]
	 *
	 * @param string $saved Status EmailOctopus returns.
	 * @param string $outcome Expected result, or an empty string for an error.
	 * @return void
	 */
	public function test_result_uses_the_status_emailoctopus_saved( $saved, $outcome ) {
		$this->store_profile( 'my-list' );
		$api    = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		$change = static fn( $response, $args ) => 'POST' === $args['method'] ? array_merge( $response, array( 'body' => (string) wp_json_encode( array( 'status' => $saved ) ) ) ) : $response;
		add_filter( 'pre_http_request', $change, 20, 2 );

		$result = $this->subscribe();

		remove_filter( 'pre_http_request', $change, 20 );
		$api->stop();

		if ( '' === $outcome ) {
			$this->assertWPError( $result );
			return;
		}

		$this->assertSame( array( 'outcome' => $outcome ), $result );
	}

	/**
	 * Refusals an administrator can act on are explained.
	 *
	 * @testWith [403, "ran_emailoctopus_for_jetpack_forms_emailoctopus_not_found"]
	 *           [422, "ran_emailoctopus_for_jetpack_forms_emailoctopus_refused"]
	 *           [429, "ran_emailoctopus_for_jetpack_forms_emailoctopus_rate_limited"]
	 *           [500, "ran_emailoctopus_for_jetpack_forms_emailoctopus_bad_status"]
	 *
	 * @param int    $status HTTP status.
	 * @param string $code Expected error code.
	 * @return void
	 */
	public function test_refusals_have_their_own_error( $status, $code ) {
		$api    = new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double();
		$refuse = static fn() => RAN_EmailOctopus_For_Jetpack_Forms_Api_Double::problem( $status, 'Refused.' );
		add_filter( 'pre_http_request', $refuse, 20 );

		$result = EmailOctopusApi::get_list( 'my-list' );

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
	}

	/**
	 * Every page of lists is read, and the key only ever goes in the header.
	 *
	 * @return void
	 */
	public function test_all_pages_of_lists_are_read() {
		$api = ( new RAN_EmailOctopus_For_Jetpack_Forms_Api_Double() )->with_list( 'one', 'One' )->with_list( 'two', 'Two', true )->with_list( 'three', '' );
		unset( $api->lists['three']['double_opt_in'] );
		$api->page_size = 2;
		$seen           = array();
		$record         = static function ( $response, $args, $url ) use ( &$seen ) {
			$seen[] = array( $url, $args['redirection'] );
			return $response;
		};
		add_filter( 'pre_http_request', $record, 20, 3 );

		$lists = EmailOctopusApi::get_lists();

		remove_filter( 'pre_http_request', $record, 20 );
		$api->stop();
		$this->assertSame(
			array(
				array(
					'id'            => 'one',
					'name'          => 'One',
					'single_opt_in' => true,
				),
				array(
					'id'            => 'two',
					'name'          => 'Two',
					'single_opt_in' => false,
				),
				array(
					'id'            => 'three',
					'name'          => '',
					'single_opt_in' => false,
				),
			),
			$lists
		);
		$this->assertSame(
			array(
				array( 'https://api.emailoctopus.com/lists', 0 ),
				array( 'https://api.emailoctopus.com/lists?starting_after=a%2B%2F%3D2', 0 ),
			),
			$seen
		);
		$this->assertSame(
			array(
				'one' => 'One',
				'two' => 'Two',
			),
			EmailOctopusApi::get_known_names()
		);
	}

	/**
	 * Sign up one address with the stored profile.
	 *
	 * @param array<string,mixed> $all_values Submitted values.
	 * @return array{outcome:string}|WP_Error Result.
	 */
	private function subscribe( $all_values = array() ) {
		return ( new EmailOctopusSubscriber( IntegrationResolver::get_profile( self::PROFILE_ID ) ) )->subscribe( 'Ada@example.com', $all_values );
	}

	/**
	 * List fields that don't hold text.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function typed_fields() {
		return array(
			array(
				'tag'  => 'Pets',
				'type' => 'number',
			),
			array(
				'tag'     => 'Topics',
				'type'    => 'choice_multiple',
				'choices' => array( 'Music', 'Film' ),
			),
		);
	}

	/**
	 * Create a saved Jetpack form with a checkbox for each label.
	 *
	 * @param array<int,string> $labels Labels as the editor saves them.
	 * @return int Form ID.
	 */
	private function create_form_with_boxes( $labels ) {
		$boxes = '';

		foreach ( $labels as $label ) {
			$boxes .= '<!-- wp:jetpack/field-checkbox --><div><!-- wp:jetpack/option ' . serialize_block_attributes( array( 'label' => $label ) ) . ' /--></div><!-- /wp:jetpack/field-checkbox -->';
		}

		return self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_content' => wp_slash( '<!-- wp:jetpack/contact-form --><div class="wp-block-jetpack-contact-form">' . $boxes . '</div><!-- /wp:jetpack/contact-form -->' ),
			)
		);
	}

	/**
	 * Store one canonical profile.
	 *
	 * @param string       $list_id EmailOctopus list ID.
	 * @param list<string> $tags EmailOctopus tags, each matched to the form field with the same name.
	 * @return void
	 */
	private function store_profile( $list_id, $tags = array() ) {
		$profile                = Settings::get_profile_defaults();
		$profile['revision']    = 1;
		$profile['label']       = 'Provider profile';
		$profile['destination'] = array(
			'type' => 'list',
			'id'   => $list_id,
		);

		foreach ( $tags as $tag ) {
			$profile['field_map'][ $tag ] = array(
				'source'    => strtolower( $tag ),
				'transform' => 'as_is',
			);
		}

		update_option(
			Settings::OPTION_NAME,
			array(
				'schema_version' => Settings::SCHEMA_VERSION,
				'revision'       => 1,
				'profiles'       => array( self::PROFILE_ID => $profile ),
			),
			false
		);
	}
}
