<?php
/**
 * Conflict-safe profile administration.
 *
 * @package RAN_EmailOctopus_For_Jetpack_Forms
 */

namespace RAN\EmailOctopusForJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the settings page and handles its forms.
 */
final class Admin {
	/** Settings page slug. */
	const PAGE_SLUG = 'ran-emailoctopus-for-jetpack-forms';

	/** Shared shell stylesheet handle. */
	const SHELL_STYLE_HANDLE = 'ran-emailoctopus-for-jetpack-forms-admin-shell';

	/** Handle of the stylesheet that slides the tab underline from one page to the next. */
	const TRANSITIONS_STYLE_HANDLE = 'ran-emailoctopus-for-jetpack-forms-admin-shell-transitions';

	/** Card stylesheet handle. */
	const UI_STYLE_HANDLE = 'ran-emailoctopus-for-jetpack-forms-ui';

	/** Handle of the collapsible card's stylesheet and script. */
	const CARD_HANDLE = 'ran-emailoctopus-for-jetpack-forms-collapsible-card';

	/** Consumer admin stylesheet handle. */
	const ADMIN_STYLE_HANDLE = 'ran-emailoctopus-for-jetpack-forms-admin';

	/** Per-user health result prefix. */
	private const HEALTH_TRANSIENT_PREFIX = 'ran_emailoctopus_for_jetpack_forms_health_';

	/** Per-user rejected-input prefix. */
	private const INPUT_TRANSIENT_PREFIX = 'ran_emailoctopus_for_jetpack_forms_admin_input_';

	/**
	 * Add the hooks for the settings page, its forms and the links on the Plugins screen.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_ran_emailoctopus_for_jetpack_forms_create_profile', array( __CLASS__, 'create_profile' ) );
		add_action( 'admin_post_ran_emailoctopus_for_jetpack_forms_save_step', array( __CLASS__, 'save_step' ) );
		add_action( 'admin_post_ran_emailoctopus_for_jetpack_forms_delete_profile', array( __CLASS__, 'delete_profile' ) );
		add_action( 'admin_post_ran_emailoctopus_for_jetpack_forms_run_health_check', array( __CLASS__, 'run_health_check' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_FILE ), array( __CLASS__, 'plugin_action_links' ) );
	}

	/**
	 * Load the styles and the collapsible card, but only on this plugin's settings page.
	 *
	 * @param string $hook_suffix Current admin page, from WordPress.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ): void {
		if ( ! str_ends_with( (string) $hook_suffix, '_page_' . self::PAGE_SLUG ) ) {
			return;
		}

		wp_enqueue_style( self::SHELL_STYLE_HANDLE, RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-admin-shell.css', array(), RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_VERSION );
		wp_enqueue_style( self::TRANSITIONS_STYLE_HANDLE, RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-admin-shell-transitions.css', array( self::SHELL_STYLE_HANDLE ), RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_VERSION );
		wp_enqueue_style( self::UI_STYLE_HANDLE, RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-emailoctopus-ui.css', array(), RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_VERSION );
		wp_enqueue_style( self::CARD_HANDLE, RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-collapsible-card.css', array(), RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_VERSION );
		wp_enqueue_script( self::CARD_HANDLE, RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-collapsible-card.js', array( 'wp-compose', 'wp-element', 'wp-primitives' ), RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_VERSION, true );
		wp_enqueue_style( self::ADMIN_STYLE_HANDLE, RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/admin.css', array( self::SHELL_STYLE_HANDLE, self::UI_STYLE_HANDLE, self::CARD_HANDLE ), RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_VERSION );
	}

	/**
	 * Add the page under Settings, or under RAN Apps for people with other RAN pages. It's for administrators only.
	 *
	 * @return void
	 */
	public static function add_page(): void {
		$ran_admin_shell_menu_page = array(
			'slug'        => self::PAGE_SLUG,
			'title'       => __( 'RAN EmailOctopus for Jetpack Forms', 'ran-emailoctopus-for-jetpack-forms' ),
			'short_title' => __( 'EmailOctopus', 'ran-emailoctopus-for-jetpack-forms' ),
			'menu_title'  => __( 'RAN Apps', 'ran-emailoctopus-for-jetpack-forms' ),
			'capability'  => 'manage_options',
			'callback'    => array( __CLASS__, 'render_page' ),
			'parent'      => 'options-general.php',
		);
		include RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_DIR . 'includes/generated/ran-admin-shell-menu.php';
	}

	/**
	 * Add a Settings link beside the plugin on the Plugins screen.
	 *
	 * Another plugin's filter can pass on something unexpected, so there are no native types.
	 *
	 * @param array<int|string,string> $links Existing links.
	 * @return array<int|string,string> Links with Settings first.
	 */
	public static function plugin_action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'ran-emailoctopus-for-jetpack-forms' ) )
		);
		return $links;
	}

	/**
	 * Show the settings page, in the tab and view named in the address.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		self::require_capability();

		$view            = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'index'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing.
		$active_tab      = self::get_active_tab();
		$profile_id      = self::request_profile_id( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing.
		$overview_url    = self::page_url( array( 'tab' => 'overview' ) );
		$settings_url    = self::page_url( array( 'tab' => 'settings' ) );
		$ran_admin_shell = array(
			'name'               => __( 'RAN EmailOctopus for Jetpack Forms', 'ran-emailoctopus-for-jetpack-forms' ),
			'home_url'           => $overview_url,
			'strapline'          => __( 'Rockets Are Nostalgic', 'ran-emailoctopus-for-jetpack-forms' ),
			'logo'               => array(
				'url'    => RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-emailoctopus-mark.svg',
				'width'  => 40,
				'height' => 40,
			),
			'background'         => array(
				'url'    => RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-emailoctopus-header.svg',
				'width'  => 1200,
				'height' => 84,
			),
			'navigation_label'   => __( 'RAN EmailOctopus', 'ran-emailoctopus-for-jetpack-forms' ),
			'navigation_variant' => 'thick',
			'navigation'         => array(
				array(
					'label'   => __( 'Overview', 'ran-emailoctopus-for-jetpack-forms' ),
					'url'     => $overview_url,
					'current' => 'overview' === $active_tab,
				),
				array(
					'label'   => __( 'Settings', 'ran-emailoctopus-for-jetpack-forms' ),
					'url'     => $settings_url,
					'current' => 'settings' === $active_tab,
				),
			),
		);
		?>
		<div class="ran-admin-shell-notices"><hr class="wp-header-end"></div>
		<?php include RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_DIR . 'includes/generated/ran-admin-shell.php'; ?>
		<div class="wrap ran-emailoctopus-for-jetpack-forms-admin">
			<?php
			if ( 'overview' === $active_tab ) {
				self::render_overview();
			} else {
				$is_editor = 'create' === $view || ( 'edit' === $view && null !== Settings::get_profile( $profile_id ) );

				if ( ! $is_editor ) {
					self::render_notice();
				}
				if ( $is_editor ) {
					self::render_editor( 'edit' === $view ? $profile_id : '' );
				} elseif ( 'edit' === $view ) {
					self::render_error_box( __( 'That signup no longer exists.', 'ran-emailoctopus-for-jetpack-forms' ) );
				} elseif ( 'delete' === $view ) {
					self::render_delete_confirmation( $profile_id );
				} elseif ( 'health' === $view ) {
					self::render_health_view( $profile_id );
				} else {
					self::render_index();
				}
			}

			$ran_admin_shell_footer = array(
				'name'    => __( 'EmailOctopus for Jetpack Forms', 'ran-emailoctopus-for-jetpack-forms' ),
				'version' => RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_VERSION,
			);
			include RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_DIR . 'includes/generated/ran-admin-shell-footer.php';
			?>
		</div>
		<?php
	}

	/**
	 * Get the tab named in the address, or Overview if it isn't Settings.
	 *
	 * @return string `overview` or `settings`.
	 */
	private static function get_active_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.

		return 'settings' === $tab ? 'settings' : 'overview';
	}

	/**
	 * Show the Overview tab, with what the plugin does and where to find help.
	 *
	 * @return void
	 */
	private static function render_overview(): void {
		?>
		<section class="ran-emailoctopus-ui-card ran-emailoctopus-ui-box-sizing ran-emailoctopus-overview" aria-labelledby="ran-emailoctopus-overview-title">
			<div class="ran-emailoctopus-ui-card__content">
				<header>
					<img src="<?php echo esc_url( RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-emailoctopus-mark.svg' ); ?>" width="48" height="48" alt="" />
					<h2 id="ran-emailoctopus-overview-title"><?php esc_html_e( 'Add a mailing list signup to your Jetpack forms', 'ran-emailoctopus-for-jetpack-forms' ); ?></h2>
				</header>
				<div>
					<img src="<?php echo esc_url( RAN_EMAILOCTOPUS_FOR_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-emailoctopus-signup.svg' ); ?>" width="1200" height="676" alt="" />
					<p><?php esc_html_e( 'Put a box to tick on your Jetpack form, and anyone who ticks it is added to your EmailOctopus list when they press Send. Everyone else\'s message reaches you as usual, and their address stays out of your list.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
				</div>
			</div>
		</section>
		<section class="ran-emailoctopus-ui-card ran-emailoctopus-ui-box-sizing" aria-labelledby="ran-emailoctopus-resources-title">
			<div class="ran-emailoctopus-ui-card__content">
				<h2 id="ran-emailoctopus-resources-title"><?php esc_html_e( 'Documentation and support', 'ran-emailoctopus-for-jetpack-forms' ); ?></h2>
				<ul>
					<li><a href="https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms#readme"><?php esc_html_e( 'Read the documentation', 'ran-emailoctopus-for-jetpack-forms' ); ?></a></li>
					<li><a href="https://jetpack.com/support/jetpack-blocks/contact-form/"><?php esc_html_e( 'Jetpack Form block support', 'ran-emailoctopus-for-jetpack-forms' ); ?></a></li>
					<li><a href="https://help.emailoctopus.com/article/92-integrating-with-wordpress"><?php esc_html_e( 'Integrating EmailOctopus with WordPress', 'ran-emailoctopus-for-jetpack-forms' ); ?></a></li>
					<li><a href="https://github.com/RocketsAreNostalgic/ran-emailoctopus-for-jetpack-forms/issues"><?php esc_html_e( 'Report an issue on GitHub', 'ran-emailoctopus-for-jetpack-forms' ); ?></a></li>
				</ul>
			</div>
		</section>
		<?php
	}

	/**
	 * Handle step 1 of a new profile, which creates it.
	 *
	 * @return void
	 */
	public static function create_profile(): void {
		self::require_capability();
		check_admin_referer( 'ran_emailoctopus_for_jetpack_forms_create_profile' );
		$input = self::posted_profile_input();
		self::finish_step( 'forms', '', $input, Settings::create_profile( self::forms_input( $input ) ) );
	}

	/**
	 * Handle one step of a saved profile. The nonce is for that step, so it can't save another one.
	 *
	 * @return void
	 */
	public static function save_step(): void {
		self::require_capability();
		$step       = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Step selects the nonce action verified immediately below.
		$profile_id = self::request_profile_id( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID selects the nonce action verified immediately below.
		check_admin_referer( 'ran_emailoctopus_for_jetpack_forms_save_' . $step . '_' . $profile_id );

		if ( ! in_array( $step, SetupSteps::STEPS, true ) ) {
			wp_die( esc_html__( 'The change was not saved.', 'ran-emailoctopus-for-jetpack-forms' ), '', array( 'response' => 400 ) );
		}

		$input  = self::posted_profile_input();
		$result = Settings::update_profile_step( $profile_id, self::posted_revision(), $step, 'forms' === $step ? self::forms_input( $input ) : $input );
		self::finish_step( $step, $profile_id, $input, is_wp_error( $result ) ? $result : $profile_id );
	}

	/**
	 * Go back to the editor after a save, or after a refused one.
	 *
	 * The address ends with the step to work on next, so the browser moves there by itself.
	 *
	 * @param 'forms'|'fields'|'outcome' $step Step that was saved.
	 * @param string                     $profile_id Profile UUID, or an empty string for a new profile.
	 * @param array<int|string,mixed>    $input Values from posted_profile_input().
	 * @param string|\WP_Error           $result UUID of the saved profile, or why it wasn't saved.
	 * @return void
	 */
	private static function finish_step( string $step, string $profile_id, array $input, string|\WP_Error $result ): void {
		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, $profile_id, $step, $input, '' === $profile_id ? 'create' : 'edit' );
			return;
		}

		self::redirect(
			array(
				'view'       => 'edit',
				'profile_id' => $result,
				'notice'     => 'step_saved',
				'step'       => $step,
			)
		);
	}

	/**
	 * Handle the delete confirmation. The profile stays if it has changed since the page was opened.
	 *
	 * @return void
	 */
	public static function delete_profile(): void {
		self::require_capability();
		$profile_id = self::request_profile_id( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID selects the nonce action verified immediately below.
		check_admin_referer( 'ran_emailoctopus_for_jetpack_forms_delete_profile_' . $profile_id );
		$result = Settings::delete_profile( $profile_id, self::posted_revision() );

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, $profile_id, 'delete', array(), 'delete' );
			return;
		}

		delete_transient( self::health_transient_key( $profile_id ) );
		self::redirect( array( 'notice' => 'deleted' ) );
	}

	/**
	 * Handle the Health button, and keep the result for 30 minutes for this administrator.
	 *
	 * @return void
	 */
	public static function run_health_check(): void {
		self::require_capability();
		$profile_id = self::request_profile_id( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID selects the nonce action verified immediately below.
		check_admin_referer( 'ran_emailoctopus_for_jetpack_forms_health_' . $profile_id );
		$profile = Settings::get_profile( $profile_id );

		if ( null === $profile || self::posted_revision() !== (int) $profile['revision'] ) {
			self::redirect_with_error(
				new \WP_Error( 'ran_emailoctopus_for_jetpack_forms_profile_conflict', __( 'This signup changed before the health check ran. Reload and try again.', 'ran-emailoctopus-for-jetpack-forms' ) ),
				$profile_id,
				'health',
				array(),
				'health'
			);
			return;
		}

		$result = HealthCheck::run( $profile_id );

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, $profile_id, 'health', array(), 'health' );
			return;
		}

		set_transient( self::health_transient_key( $profile_id ), $result, 30 * MINUTE_IN_SECONDS );
		self::redirect(
			array(
				'view'       => 'health',
				'profile_id' => $profile_id,
				'notice'     => 'health_complete',
			)
		);
	}

	/**
	 * Show the list of profiles, without contacting EmailOctopus.
	 *
	 * @return void
	 */
	private static function render_index(): void {
		$store    = Settings::get_store();
		$profiles = is_wp_error( $store ) ? array() : IntegrationResolver::get_profiles();
		$is_empty = empty( $profiles ) && ! is_wp_error( $store );
		?>
		<section class="ran-emailoctopus-ui-card ran-emailoctopus-ui-box-sizing" aria-labelledby="ran-profiles-title">
			<div class="ran-emailoctopus-ui-card__content">
				<h2 id="ran-profiles-title"><?php echo esc_html( $is_empty ? __( 'No signups yet', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'Signups', 'ran-emailoctopus-for-jetpack-forms' ) ); ?></h2>
				<p><?php esc_html_e( 'Each signup adds people from your saved Jetpack forms to an EmailOctopus list. It has its own fields, success page and messages.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
				<?php if ( $is_empty ) : ?>
					<p><?php esc_html_e( 'Add a signup to choose the forms, and the list people join.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
				<?php endif; ?>
				<p><a class="button button-primary" href="<?php echo esc_url( self::page_url( array( 'view' => 'create' ) ) ); ?>"><?php esc_html_e( 'Add a signup', 'ran-emailoctopus-for-jetpack-forms' ); ?></a></p>
				<?php
				if ( is_wp_error( $store ) ) {
					self::render_error_box( $store->get_error_message() );
				} elseif ( ! $is_empty ) {
					self::render_profile_table( $profiles );
				}
				?>
			</div>
		</section>
		<?php
	}

	/**
	 * Show the profiles in a table. On a narrow screen each row becomes a block, labeled by `data-colname`.
	 *
	 * @param array<int|string,IntegrationProfile> $profiles Profiles to list.
	 * @return void
	 */
	private static function render_profile_table( array $profiles ): void {
		$columns = array(
			'forms'       => __( 'Assigned forms', 'ran-emailoctopus-for-jetpack-forms' ),
			'destination' => __( 'EmailOctopus destination', 'ran-emailoctopus-for-jetpack-forms' ),
			'coverage'    => __( 'Coverage', 'ran-emailoctopus-for-jetpack-forms' ),
			'health'      => __( 'Last health result', 'ran-emailoctopus-for-jetpack-forms' ),
			'actions'     => __( 'Actions', 'ran-emailoctopus-for-jetpack-forms' ),
		);
		?>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Signup', 'ran-emailoctopus-for-jetpack-forms' ); ?></th>
				<?php foreach ( $columns as $column ) : ?>
					<th scope="col"><?php echo esc_html( $column ); ?></th>
				<?php endforeach; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $profiles as $profile ) : ?>
				<?php
				$profile_id = $profile->get_id();
				$summary    = HealthCheck::get_profile_summary( $profile_id );
				$health     = get_transient( self::health_transient_key( $profile_id ) );
				$current    = HealthCheck::is_current_result( $health, $profile_id );
				$name       = $profile->get_label();
				$unfinished = ! is_wp_error( $summary ) && 'incomplete' === $summary['overall'];
				// The error leaves out the check of the list's fields, which would have to ask EmailOctopus.
				$needs_care = ! $unfinished && in_array( 'attention', array_column( SetupSteps::get( $profile, new \WP_Error() ), 'state' ), true );
				?>
				<tr>
					<th scope="row">
						<?php echo esc_html( $name ); ?>
						<?php if ( $unfinished || $needs_care ) : ?>
							<span class="ran-tag"><?php echo esc_html( $unfinished ? __( 'Setup not finished', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'Needs attention', 'ran-emailoctopus-for-jetpack-forms' ) ); ?></span>
						<?php endif; ?>
					</th>
					<td data-colname="<?php echo esc_attr( $columns['forms'] ); ?>"><?php echo esc_html( self::saved_forms_label( $profile->get_form_ids() ) ); ?></td>
					<td data-colname="<?php echo esc_attr( $columns['destination'] ); ?>"><?php echo esc_html( self::destination_label( $profile->get_configuration() ) ); ?></td>
					<td data-colname="<?php echo esc_attr( $columns['coverage'] ); ?>">
						<?php
						if ( is_wp_error( $summary ) ) {
							echo esc_html( $summary->get_error_message() );
						} else {
							echo esc_html( sprintf( /* translators: 1: routing count, 2: selected count, 3: subscription count. */ __( '%1$d/%2$d routed; %3$d subscribed', 'ran-emailoctopus-for-jetpack-forms' ), $summary['routing_count'], $summary['selected_count'], $summary['subscription_count'] ) );
						}
						?>
					</td>
					<td data-colname="<?php echo esc_attr( $columns['health'] ); ?>"><?php echo esc_html( $current ? self::health_state( (string) $health['overall'] ) : ( false === $health ? __( 'Not checked', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'Stale', 'ran-emailoctopus-for-jetpack-forms' ) ) ); ?></td>
					<td data-colname="<?php echo esc_attr( $columns['actions'] ); ?>"><div class="ran-actions">
						<?php
						self::render_row_link(
							'edit',
							$profile_id,
							$unfinished ? __( 'Finish setup', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'Edit', 'ran-emailoctopus-for-jetpack-forms' ),
							/* translators: %s: signup name. */
							sprintf( $unfinished ? __( 'Finish setup of %s', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'Edit %s', 'ran-emailoctopus-for-jetpack-forms' ), $name )
						);
						self::render_health_form( $profile );
						/* translators: %s: signup name. */
						self::render_row_link( 'delete', $profile_id, __( 'Delete', 'ran-emailoctopus-for-jetpack-forms' ), sprintf( __( 'Delete %s', 'ran-emailoctopus-for-jetpack-forms' ), $name ) );
						?>
					</div></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Show one link in a profile's row, named after the profile for screen readers.
	 *
	 * @param string $view View to open.
	 * @param string $profile_id Profile UUID.
	 * @param string $text Text to show.
	 * @param string $name Name for screen readers, which includes the text.
	 * @return void
	 */
	private static function render_row_link( string $view, string $profile_id, string $text, string $name ): void {
		$url = self::page_url(
			array(
				'view'       => $view,
				'profile_id' => $profile_id,
			)
		);
		?>
		<a class="button button-small" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $text ); ?></a>
		<?php
	}

	/**
	 * Show the three steps of a new or saved profile, with the one to work on open.
	 *
	 * @param string $profile_id UUID of a saved profile, or an empty string for a new one.
	 * @return void
	 */
	private static function render_editor( string $profile_id ): void {
		$profile  = IntegrationResolver::get_profile( $profile_id );
		$lists    = EmailOctopusApi::get_lists();
		$fields   = is_wp_error( $lists ) ? $lists : self::get_remote_custom_fields( $profile );
		$steps    = SetupSteps::get( $profile, $fields );
		$rejected = self::take_rejected_step( $profile_id );
		$open     = null !== $rejected && 'later' !== $steps[ $rejected['section'] ]['state'] ? $rejected['section'] : '';
		$notice   = null !== $rejected || in_array( self::requested_notice(), array( 'error', 'step_saved' ), true );
		$started  = null !== $profile && array() === $steps['outcome']['missing'];

		foreach ( $steps as $step => $check ) {
			if ( '' === $open && 'finished' !== $check['state'] ) {
				$open = $step;
			}
		}
		?>
		<h2><?php echo esc_html( null === $profile ? __( 'Add a signup', 'ran-emailoctopus-for-jetpack-forms' ) : $profile->get_label() ); ?></h2>
		<?php if ( ! $started ) : ?>
			<p><?php esc_html_e( 'Three short steps. Nobody is added to your list until the last one is saved.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Back to signups', 'ran-emailoctopus-for-jetpack-forms' ); ?></a></p>
		<?php
		if ( $notice && '' === $open ) {
			self::render_editor_notice( $rejected, $profile, $steps, $fields );
		}

		foreach ( $steps as $step => $check ) {
			$is_open = $open === $step;
			$input   = $is_open && null !== $rejected && $rejected['section'] === $step ? $rejected['input'] : null;
			$target  = '';

			if ( $is_open && $notice ) {
				self::render_editor_notice( $rejected, $profile, $steps, $fields );
				// These are inside the card, because the script that replaces the details drops what's on the summary.
				$target = sprintf( 'id="ran-next" tabindex="-1" role="group" aria-labelledby="ran-step-%s" aria-describedby="ran-step-notice"', $step );
			}

			if ( 'later' === $check['state'] ) :
				?>
				<div class="ran-emailoctopus-ui-card ran-emailoctopus-ui-box-sizing ran-step"><div class="ran-emailoctopus-ui-card__header"><?php self::render_step_head( $step, $check, $profile, $fields ); ?></div></div>
			<?php else : ?>
				<details class="ran-step" data-ran-collapsible-card <?php echo $is_open ? 'open' : ''; ?>>
					<summary><?php self::render_step_head( $step, $check, $profile, $fields ); ?></summary>
					<div <?php echo $target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attributes, with a step from SetupSteps::STEPS. ?>><?php self::render_step_form( $step, $check, $profile, $lists, $fields, $input ); ?></div>
				</details>
				<?php
			endif;
		}
	}

	/**
	 * Get the name of a step.
	 *
	 * @param 'forms'|'fields'|'outcome' $step Step from SetupSteps::STEPS.
	 * @return string Translated name.
	 */
	private static function step_title( string $step ): string {
		return match ( $step ) {
			'forms'   => __( 'Form and list', 'ran-emailoctopus-for-jetpack-forms' ),
			'fields'  => __( 'Match the fields', 'ran-emailoctopus-for-jetpack-forms' ),
			'outcome' => __( 'After they sign up', 'ran-emailoctopus-for-jetpack-forms' ),
		};
	}

	/**
	 * Show a step's number or mark, name, state and summary. This is all that shows when it's folded.
	 *
	 * @param 'forms'|'fields'|'outcome'                                                                $step Step from SetupSteps::STEPS.
	 * @param array{state:string,missing:list<string>,problems:list<array{message:string,form_id:int}>} $check State of the step.
	 * @param IntegrationProfile|null                                                                   $profile Profile, or null for a new one.
	 * @param list<array{tag:string,type:string,label:string}>|\WP_Error                                $custom_fields Fields in the list, or why they couldn't be read.
	 * @return void
	 */
	private static function render_step_head( string $step, array $check, ?IntegrationProfile $profile, array|\WP_Error $custom_fields ): void {
		$state  = $check['state'];
		$number = 1 + (int) array_search( $step, SetupSteps::STEPS, true );
		$marks  = array(
			'finished'  => '✓',
			'attention' => '!',
		);
		$states = array(
			'finished'  => __( 'Finished', 'ran-emailoctopus-for-jetpack-forms' ),
			'attention' => __( 'Needs attention', 'ran-emailoctopus-for-jetpack-forms' ),
			'next'      => __( 'Next', 'ran-emailoctopus-for-jetpack-forms' ),
			'later'     => __( 'Later', 'ran-emailoctopus-for-jetpack-forms' ),
		);
		?>
		<h3 id="ran-step-<?php echo esc_attr( $step ); ?>"><span class="ran-step__title">
			<span class="ran-step__mark" data-state="<?php echo esc_attr( $state ); ?>" aria-hidden="true"><?php echo esc_html( $marks[ $state ] ?? (string) $number ); ?></span>
			<span>
				<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %d: step number. */ __( 'Step %d:', 'ran-emailoctopus-for-jetpack-forms' ), $number ) ); ?></span>
				<?php echo esc_html( self::step_title( $step ) ); ?>
				<span class="<?php echo 'attention' === $state ? 'ran-tag' : 'screen-reader-text'; ?>"><?php echo esc_html( $states[ $state ] ); ?></span>
			</span>
		</span></h3>
		<span class="ran-step__line"><?php echo esc_html( null === $profile || array() !== $check['missing'] || 'later' === $state ? self::waiting_line( $step ) : self::finished_line( $step, $profile, $custom_fields ) ); ?></span>
		<?php
	}

	/**
	 * Say what a step that isn't filled in is for.
	 *
	 * @param 'forms'|'fields'|'outcome' $step Step from SetupSteps::STEPS.
	 * @return string Translated sentence.
	 */
	private static function waiting_line( string $step ): string {
		return match ( $step ) {
			'forms'   => __( 'Choose the form, and the list people join.', 'ran-emailoctopus-for-jetpack-forms' ),
			'fields'  => __( 'Say which answers go to EmailOctopus, and which box means yes.', 'ran-emailoctopus-for-jetpack-forms' ),
			'outcome' => __( 'Choose the page they land on and what it says.', 'ran-emailoctopus-for-jetpack-forms' ),
		};
	}

	/**
	 * Sum up what a step is set to, after the plugin's filters.
	 *
	 * @param 'forms'|'fields'|'outcome'                                 $step Step from SetupSteps::STEPS.
	 * @param IntegrationProfile                                         $profile Profile to describe.
	 * @param list<array{tag:string,type:string,label:string}>|\WP_Error $custom_fields Fields in the list, or why they couldn't be read.
	 * @return string Translated summary.
	 */
	private static function finished_line( string $step, IntegrationProfile $profile, array|\WP_Error $custom_fields ): string {
		$form_ids      = $profile->get_form_ids();
		$configuration = $profile->get_configuration();

		if ( 'forms' === $step ) {
			$list_id = trim( (string) $configuration['emailoctopus_list_id'] );
			$forms   = 3 < count( $form_ids )
				/* translators: %s: number of forms. */
				? sprintf( _n( '%s form', '%s forms', count( $form_ids ), 'ran-emailoctopus-for-jetpack-forms' ), number_format_i18n( count( $form_ids ) ) )
				: implode( wp_get_list_item_separator(), self::name_forms( $form_ids ) );
			/* translators: 1: names of forms, 2: name of an EmailOctopus list. */
			return sprintf( __( '%1$s → %2$s', 'ran-emailoctopus-for-jetpack-forms' ), $forms, EmailOctopusApi::get_known_names()[ $list_id ] ?? $list_id );
		}

		if ( 'fields' === $step ) {
			$names = SetupSteps::get_list_field_names( $custom_fields );
			$sent  = array( __( 'Email address', 'ran-emailoctopus-for-jetpack-forms' ) );

			foreach ( array_keys( $configuration['emailoctopus_field_map'] ) as $tag ) {
				$sent[] = $names[ $tag ] ?? (string) $tag;
			}

			/* translators: 1: list of EmailOctopus fields, 2: label of a checkbox. */
			return sprintf( __( '%1$s. They tick “%2$s”.', 'ran-emailoctopus-for-jetpack-forms' ), wp_sprintf( '%l', $sent ), EmailOctopusFieldMapper::get_source_label( $form_ids, $configuration['newsletter_source'] ) );
		}

		$page = get_the_title( $profile->get_success_page_id() );

		return Settings::get_profile_defaults()['messages'] === $profile->get_stored_profile()['messages']
			/* translators: %s: page title. */
			? sprintf( __( 'The page %s, with the standard messages.', 'ran-emailoctopus-for-jetpack-forms' ), $page )
			/* translators: %s: page title. */
			: sprintf( __( 'The page %s, with your own messages.', 'ran-emailoctopus-for-jetpack-forms' ), $page );
	}

	/**
	 * Say what happened to the step that was just sent, and what's left to do.
	 *
	 * The signup is only called on if the health check agrees for every form.
	 *
	 * @param array{message:string}|null                                                                              $rejected Refused save, or null if the last one was saved.
	 * @param IntegrationProfile|null                                                                                 $profile Profile, or null for a new one.
	 * @param array<string,array{state:string,missing:list<string>,problems:list<array{message:string,form_id:int}>}> $steps State of every step.
	 * @param list<array{tag:string,type:string,label:string}>|\WP_Error                                              $custom_fields Fields in the list, or why they couldn't be read.
	 * @return void
	 */
	private static function render_editor_notice( ?array $rejected, ?IntegrationProfile $profile, array $steps, array|\WP_Error $custom_fields ): void {
		$step   = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin notice.
		$number = array_search( $step, SetupSteps::STEPS, true );
		$left   = array();
		$type   = 'warning';

		foreach ( $steps as $name => $check ) {
			if ( 'finished' !== $check['state'] ) {
				$left[] = self::step_title( $name );
			}
		}

		if ( null !== $rejected || null === $profile || false === $number ) {
			$type    = 'error';
			$message = $rejected['message'] ?? __( 'The change was not saved.', 'ran-emailoctopus-for-jetpack-forms' );
		} elseif ( 'finished' !== $steps[ $step ]['state'] ) {
			/* translators: 1: step number, 2: what to do. */
			$message = sprintf( __( 'Step %1$d is saved, but it isn\'t finished. %2$s', 'ran-emailoctopus-for-jetpack-forms' ), $number + 1, $steps[ $step ]['problems'][0]['message'] ?? $steps[ $step ]['missing'][0] );
		} elseif ( array() !== $left ) {
			$type = in_array( 'attention', array_column( $steps, 'state' ), true ) ? 'warning' : 'success';
			/* translators: 1: step number, 2: names of other steps. */
			$message = sprintf( __( 'Step %1$d is saved. Still to do: %2$s.', 'ran-emailoctopus-for-jetpack-forms' ), $number + 1, implode( wp_get_list_item_separator(), $left ) );
		} else {
			$problem = is_wp_error( $custom_fields ) ? $custom_fields->get_error_message() : self::get_health_problem( $profile );
			$type    = '' === $problem ? 'success' : 'warning';
			$message = '' === $problem
				/* translators: %d: step number. */
				? sprintf( __( 'Step %d is saved. This signup is on.', 'ran-emailoctopus-for-jetpack-forms' ), $number + 1 )
				/* translators: 1: step number, 2: what's wrong. */
				: sprintf( __( 'Step %1$d is saved, but people can\'t join yet. %2$s', 'ran-emailoctopus-for-jetpack-forms' ), $number + 1, $problem );
		}
		?>
		<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible inline" <?php echo array() === $left && null === $rejected ? 'id="ran-next" tabindex="-1"' : 'id="ran-step-notice"'; ?>><p><?php echo wp_kses_post( make_clickable( esc_html( $message ) ) ); ?></p></div>
		<?php
	}

	/**
	 * Find why a finished profile still can't sign people up from every form.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return string Translated explanation, or an empty string if nothing is wrong.
	 */
	private static function get_health_problem( IntegrationProfile $profile ): string {
		$summary = HealthCheck::get_profile_summary( $profile->get_id() );

		if ( is_wp_error( $summary ) ) {
			return $summary->get_error_message();
		}

		// A warning can be about a field that isn't sent, which doesn't stop anyone from joining.
		if ( 0 < $summary['selected_count'] && $summary['subscription_count'] === $summary['selected_count'] && ! in_array( 'error', array_column( $summary['checks'], 'status' ), true ) ) {
			return '';
		}

		$failed = array_filter( $summary['checks'], static fn( $check ) => 'pass' !== $check['status'] );

		return (string) ( reset( $failed )['message'] ?? __( 'Go back to the list and press Health to see why.', 'ran-emailoctopus-for-jetpack-forms' ) );
	}

	/**
	 * Show the form for one step. Each has its own Save, and never changes the other two.
	 *
	 * @param 'forms'|'fields'|'outcome'                                                                $step Step from SetupSteps::STEPS.
	 * @param array{state:string,missing:list<string>,problems:list<array{message:string,form_id:int}>} $check State of the step.
	 * @param IntegrationProfile|null                                                                   $profile Profile, or null for a new one.
	 * @param list<array{id:string,name:string,single_opt_in:bool}>|\WP_Error                           $lists EmailOctopus lists, or why they couldn't be read.
	 * @param list<array{tag:string,type:string,label:string}>|\WP_Error                                $custom_fields Fields in the profile's list, or why they couldn't be read.
	 * @param array<int|string,mixed>|null                                                              $input Values that were just refused, or null.
	 * @return void
	 */
	private static function render_step_form( string $step, array $check, ?IntegrationProfile $profile, array|\WP_Error $lists, array|\WP_Error $custom_fields, ?array $input ): void {
		$values = null !== $profile ? $profile->get_stored_profile() : Settings::get_profile_defaults();
		$button = 'outcome' === $step ? __( 'Save and turn on', 'ran-emailoctopus-for-jetpack-forms' ) : __( 'Save and continue', 'ran-emailoctopus-for-jetpack-forms' );
		$action = null === $profile ? 'ran_emailoctopus_for_jetpack_forms_create_profile' : 'ran_emailoctopus_for_jetpack_forms_save_step';

		if ( null !== $input ) {
			$values = array_replace( $values, 'forms' === $step ? self::forms_input( $input ) : $input );
		}

		if ( null !== $profile && array() === $check['missing'] ) {
			$button = __( 'Save', 'ran-emailoctopus-for-jetpack-forms' );
		}

		$can_save = true;
		self::render_fixes( $check['problems'] );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php
			if ( null === $profile ) {
				wp_nonce_field( $action );
			} else {
				?>
				<input type="hidden" name="step" value="<?php echo esc_attr( $step ); ?>" />
				<input type="hidden" name="profile_id" value="<?php echo esc_attr( $profile->get_id() ); ?>" />
				<input type="hidden" name="profile_revision" value="<?php echo esc_attr( (string) $profile->get_revision() ); ?>" />
				<?php
				wp_nonce_field( 'ran_emailoctopus_for_jetpack_forms_save_' . $step . '_' . $profile->get_id() );
			}

			if ( 'forms' === $step ) {
				$can_save = self::render_forms_step( null !== $profile ? $profile->get_id() : '', $values, $lists );
			} elseif ( null !== $profile && 'fields' === $step ) {
				self::render_fields_step( $profile, $values, $custom_fields, null === $input && 'next' === $check['state'] );
			} else {
				self::render_outcome_step( $values );
			}

			if ( $can_save ) :
				?>
				<div class="ran-card-footer"><?php submit_button( $button, 'primary', 'submit', false, array( 'id' => 'ran-save-' . $step ) ); ?></div>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * List things to fix, each with a link to the form it's in.
	 *
	 * @param list<array{message:string,form_id:int}> $items Lines from SetupSteps.
	 * @return void
	 */
	private static function render_fixes( array $items ): void {
		if ( array() === $items ) {
			return;
		}
		?>
		<div class="notice notice-warning inline"><?php self::render_fix_list( $items ); ?></div>
		<?php
	}

	/**
	 * Show lines from SetupSteps as a list.
	 *
	 * @param list<array{message:string,form_id:int}> $items Lines, each with the form to edit or 0.
	 * @return void
	 */
	private static function render_fix_list( array $items ): void {
		?>
		<ul>
			<?php foreach ( $items as $item ) : ?>
				<?php $url = 0 < $item['form_id'] ? (string) get_edit_post_link( $item['form_id'], '' ) : ''; ?>
				<li>
					<?php echo esc_html( $item['message'] ); ?>
					<?php if ( '' !== $url ) : ?>
						<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( sprintf( /* translators: %s: form name. */ __( 'Edit “%s”', 'ran-emailoctopus-for-jetpack-forms' ), Settings::get_form_name( $item['form_id'] ) ) ); ?></a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Show the page to land on, the messages and the shortcode that shows them.
	 *
	 * @param array<string,mixed> $values Profile values being edited.
	 * @return void
	 */
	private static function render_outcome_step( array $values ): void {
		$page_id = absint( $values['success_page_id'] ?? 0 );
		$page    = 0 < $page_id ? get_post( $page_id ) : null;
		$menu    = wp_dropdown_pages(
			array(
				'name'              => 'profile[success_page_id]',
				'id'                => 'ran-success-page',
				'selected'          => absint( $page_id ),
				'show_option_none'  => esc_html__( '— Choose a page —', 'ran-emailoctopus-for-jetpack-forms' ),
				'option_none_value' => '0',
				'post_status'       => 'publish',
				'echo'              => false,
			)
		);
		?>
		<div class="ran-group">
			<p>
				<label for="ran-success-page"><strong><?php esc_html_e( 'Which page do they land on?', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong></label><br />
				<?php if ( '' !== $menu ) : ?>
					<?php echo $menu; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress builds and escapes the menu. ?>
				<?php else : ?>
					<?php esc_html_e( 'You have no published pages yet.', 'ran-emailoctopus-for-jetpack-forms' ); ?>
					<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Make a page', 'ran-emailoctopus-for-jetpack-forms' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<div class="ran-group" role="group" aria-labelledby="ran-messages">
			<h4 id="ran-messages"><?php esc_html_e( 'What does it say?', 'ran-emailoctopus-for-jetpack-forms' ); ?></h4>
			<p class="description"><?php esc_html_e( 'You can use these messages as they are, or change them.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
			<?php self::render_message_fields( $values['messages'] ?? array() ); ?>
		</div>
		<div class="ran-group">
			<?php if ( $page instanceof \WP_Post && has_shortcode( $page->post_content, SubmissionMessages::SHORTCODE ) ) : ?>
				<p><?php echo esc_html( sprintf( /* translators: %s: page title. */ __( 'The page %s already has the shortcode that shows the message.', 'ran-emailoctopus-for-jetpack-forms' ), get_the_title( $page ) ) ); ?></p>
			<?php else : ?>
				<p>
					<label for="ran-success-page-shortcode"><strong><?php esc_html_e( 'Shortcode', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong></label><br />
					<input aria-describedby="ran-success-page-shortcode-description" class="large-text code" id="ran-success-page-shortcode" readonly type="text" value="[<?php echo esc_attr( SubmissionMessages::SHORTCODE ); ?>]" />
				</p>
				<p class="description" id="ran-success-page-shortcode-description"><?php esc_html_e( 'Put this in a Shortcode block on that page, so the message shows.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Ask before deleting a profile, and show what it handles.
	 *
	 * @param string $profile_id Profile UUID, or an empty string.
	 * @return void
	 */
	private static function render_delete_confirmation( string $profile_id ): void {
		$profile = IntegrationResolver::get_profile( $profile_id );
		if ( null === $profile ) {
			self::render_error_box( __( 'That signup no longer exists.', 'ran-emailoctopus-for-jetpack-forms' ) );
			return;
		}
		$form_summary        = self::saved_forms_label( $profile->get_form_ids() );
		$destination_summary = self::destination_label( $profile->get_configuration() );
		?>
		<section class="ran-emailoctopus-ui-card ran-emailoctopus-ui-box-sizing" aria-labelledby="ran-delete-title">
			<div class="ran-emailoctopus-ui-card__content">
				<h2 id="ran-delete-title"><?php esc_html_e( 'Delete signup', 'ran-emailoctopus-for-jetpack-forms' ); ?></h2>
				<p><?php echo esc_html( sprintf( /* translators: %s: signup name. */ __( 'Delete “%s”? Its assigned forms will return to native Jetpack handling. People already on your list stay there.', 'ran-emailoctopus-for-jetpack-forms' ), $profile->get_label() ) ); ?></p>
				<p><strong><?php esc_html_e( 'Assigned forms:', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong> <?php echo esc_html( $form_summary ); ?></p>
				<p><strong><?php esc_html_e( 'EmailOctopus destination:', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong> <?php echo esc_html( $destination_summary ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ran_emailoctopus_for_jetpack_forms_delete_profile" />
					<input type="hidden" name="profile_id" value="<?php echo esc_attr( $profile_id ); ?>" />
					<input type="hidden" name="profile_revision" value="<?php echo esc_attr( (string) $profile->get_revision() ); ?>" />
					<?php wp_nonce_field( 'ran_emailoctopus_for_jetpack_forms_delete_profile_' . $profile_id ); ?>
					<div class="ran-card-footer ran-actions">
						<?php submit_button( __( 'Delete signup', 'ran-emailoctopus-for-jetpack-forms' ), 'delete', 'submit', false, array( 'id' => 'ran-delete-profile' ) ); ?>
						<a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Cancel', 'ran-emailoctopus-for-jetpack-forms' ); ?></a>
					</div>
				</form>
			</div>
		</section>
		<?php
	}

	/**
	 * Show the last health result, or the local checks if the settings have changed since.
	 *
	 * @param string $profile_id Profile UUID, or an empty string.
	 * @return void
	 */
	private static function render_health_view( string $profile_id ): void {
		$profile = IntegrationResolver::get_profile( $profile_id );
		if ( null === $profile ) {
			self::render_error_box( __( 'That signup no longer exists.', 'ran-emailoctopus-for-jetpack-forms' ) );
			return;
		}

		$cached = get_transient( self::health_transient_key( $profile_id ) );
		$health = HealthCheck::is_current_result( $cached, $profile_id ) ? $cached : HealthCheck::get_profile_summary( $profile_id );
		?>
		<section class="ran-emailoctopus-ui-card ran-emailoctopus-ui-box-sizing" aria-labelledby="ran-health-title">
			<div class="ran-emailoctopus-ui-card__content">
				<h2 id="ran-health-title"><?php echo esc_html( sprintf( /* translators: %s: signup name. */ __( 'Health — %s', 'ran-emailoctopus-for-jetpack-forms' ), $profile->get_label() ) ); ?></h2>
				<?php if ( is_wp_error( $health ) ) : ?>
					<?php self::render_error_box( $health->get_error_message() ); ?>
				<?php else : ?>
					<p><strong><?php esc_html_e( 'State:', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong> <?php echo esc_html( self::health_state( (string) $health['overall'] ) ); ?></p>
					<ul>
					<?php foreach ( (array) $health['checks'] as $check ) : ?>
						<li class="ran-health-<?php echo esc_attr( sanitize_html_class( (string) ( $check['status'] ?? '' ) ) ); ?>"><strong><?php echo esc_html( (string) ( $check['label'] ?? '' ) ); ?>:</strong> <?php echo wp_kses_post( make_clickable( esc_html( (string) ( $check['message'] ?? '' ) ) ) ); ?></li>
					<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php self::render_health_form( $profile ); ?>
				<p><a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Back to signups', 'ran-emailoctopus-for-jetpack-forms' ); ?></a></p>
			</div>
		</section>
		<?php
	}

	/**
	 * Get the word for a health state.
	 *
	 * @param string $state State from HealthCheck.
	 * @return string Translated word.
	 */
	private static function health_state( string $state ): string {
		return match ( $state ) {
			'healthy'    => _x( 'Healthy', 'health of a signup', 'ran-emailoctopus-for-jetpack-forms' ),
			'degraded'   => _x( 'Degraded', 'health of a signup', 'ran-emailoctopus-for-jetpack-forms' ),
			'incomplete' => _x( 'Incomplete', 'health of a signup', 'ran-emailoctopus-for-jetpack-forms' ),
			default      => _x( 'Broken', 'health of a signup', 'ran-emailoctopus-for-jetpack-forms' ),
		};
	}

	/**
	 * Show the button that runs a health check.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return void
	 */
	private static function render_health_form( IntegrationProfile $profile ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ran_emailoctopus_for_jetpack_forms_run_health_check" />
			<input type="hidden" name="profile_id" value="<?php echo esc_attr( $profile->get_id() ); ?>" />
			<input type="hidden" name="profile_revision" value="<?php echo esc_attr( (string) $profile->get_revision() ); ?>" />
			<?php wp_nonce_field( 'ran_emailoctopus_for_jetpack_forms_health_' . $profile->get_id() ); ?>
			<button class="button button-small" type="submit" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: signup name. */ __( 'Health of %s', 'ran-emailoctopus-for-jetpack-forms' ), $profile->get_label() ) ); ?>"><?php esc_html_e( 'Health', 'ran-emailoctopus-for-jetpack-forms' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Show the forms to choose from, the list people join and the profile's name.
	 *
	 * @param string                                                          $profile_id Profile UUID, or an empty string for a new profile.
	 * @param array<string,mixed>                                             $values Profile values being edited.
	 * @param list<array{id:string,name:string,single_opt_in:bool}>|\WP_Error $lists EmailOctopus lists, or why they couldn't be read.
	 * @return bool False if there is nothing to save, because a new profile has no form to choose.
	 */
	private static function render_forms_step( string $profile_id, array $values, array|\WP_Error $lists ): bool {
		if ( ! self::render_saved_form_choices( $profile_id, Settings::normalize_form_ids( $values['form_ids'] ?? array() ) ) && '' === $profile_id ) {
			return false;
		}
		?>
		<div class="ran-group"><?php self::render_destination_choice( $values['destination'] ?? array(), $lists ); ?></div>
		<div class="ran-group">
			<p>
				<label for="ran-profile-label"><strong><?php esc_html_e( 'Signup name', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong></label><br />
				<input aria-describedby="ran-profile-label-description" class="regular-text" id="ran-profile-label" name="profile[label]" type="text" value="<?php echo esc_attr( (string) ( $values['label'] ?? '' ) ); ?>" />
			</p>
			<p class="description" id="ran-profile-label-description"><?php esc_html_e( 'Leave blank to use the form\'s name.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
		</div>
		<?php
		return true;
	}

	/**
	 * Show a checkbox for each form this profile can have, then the forms in other profiles.
	 *
	 * A chosen form that's no longer published keeps its checkbox, so that it can be removed.
	 *
	 * @param string         $profile_id Profile UUID, or an empty string for a new profile.
	 * @param array<int,int> $selected Form IDs chosen in this profile.
	 * @return bool Whether there is a form to choose.
	 */
	private static function render_saved_form_choices( string $profile_id, array $selected ): bool {
		$form_ids  = wp_list_pluck(
			get_posts(
				array(
					'post_type'   => 'jetpack_form',
					'post_status' => 'publish',
					'numberposts' => -1,
					'orderby'     => 'title',
					'order'       => 'ASC',
				)
			),
			'ID'
		);
		$locations = self::get_saved_form_locations( $form_ids );
		$gone      = array_diff( $selected, $form_ids );
		$names     = self::name_forms( array_merge( $form_ids, $gone ) );
		$profiles  = Settings::get_profiles();
		$owners    = array();

		foreach ( $profiles as $other_id => $other ) {
			if ( $other_id !== $profile_id ) {
				$owners += array_fill_keys( $other['form_ids'], $other_id );
			}
		}

		$taken = array_intersect( $form_ids, array_keys( $owners ) );
		$free  = array_merge( array_diff( $form_ids, $taken ), $gone );
		?>
		<div class="ran-group">
			<?php if ( array() !== $free ) : ?>
				<fieldset>
					<legend><?php esc_html_e( 'Which forms?', 'ran-emailoctopus-for-jetpack-forms' ); ?></legend>
					<ul class="ran-form-rows">
						<?php foreach ( $free as $form_id ) : ?>
							<li>
								<label>
									<input name="profile[form_ids][]" type="checkbox" value="<?php echo esc_attr( (string) $form_id ); ?>" <?php checked( in_array( $form_id, $selected, true ) ); ?> />
									<span><?php echo esc_html( $names[ $form_id ] ); ?></span>
								</label>
								<span class="description">
									<?php
									if ( in_array( $form_id, $gone, true ) ) {
										esc_html_e( 'Not published any more. Untick it to remove it.', 'ran-emailoctopus-for-jetpack-forms' );
									} else {
										self::render_saved_form_locations( $locations[ $form_id ] ?? array() );
									}
									?>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				</fieldset>
			<?php elseif ( defined( 'JETPACK__VERSION' ) && ! IntegrationResolver::are_forms_on() ) : ?>
				<p>
					<strong><?php esc_html_e( 'Jetpack’s forms are turned off.', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong>
					<?php esc_html_e( 'Activate Forms in Jetpack’s list of modules, then come back here.', 'ran-emailoctopus-for-jetpack-forms' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=jetpack_modules' ) ); ?>"><?php esc_html_e( 'Open the list of modules', 'ran-emailoctopus-for-jetpack-forms' ); ?></a>
				</p>
			<?php elseif ( ! post_type_exists( 'jetpack_form' ) ) : ?>
				<p>
					<strong><?php esc_html_e( 'This plugin needs Jetpack 15.7.1 or newer.', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong>
					<?php esc_html_e( 'Install or update Jetpack, then come back here.', 'ran-emailoctopus-for-jetpack-forms' ); ?>
					<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Open Plugins', 'ran-emailoctopus-for-jetpack-forms' ); ?></a>
				</p>
			<?php elseif ( array() !== $taken ) : ?>
				<p><?php esc_html_e( 'All your forms are already set up. Edit one below, or add a new form to a page first.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
			<?php else : ?>
				<p>
					<strong><?php esc_html_e( 'You have no saved Jetpack forms yet.', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong>
					<?php esc_html_e( 'In Jetpack → Forms, make a form with an email field and a checkbox, and publish it. Then come back here.', 'ran-emailoctopus-for-jetpack-forms' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=jetpack-forms-admin' ) ); ?>"><?php esc_html_e( 'Open Jetpack → Forms', 'ran-emailoctopus-for-jetpack-forms' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php if ( array() !== $taken ) : ?>
			<div class="ran-group">
				<h4 id="ran-taken-forms"><?php esc_html_e( 'Already set up', 'ran-emailoctopus-for-jetpack-forms' ); ?></h4>
				<ul class="ran-form-rows" aria-labelledby="ran-taken-forms">
					<?php foreach ( $taken as $form_id ) : ?>
						<?php
						$url = self::page_url(
							array(
								'view'       => 'edit',
								'profile_id' => $owners[ $form_id ],
							)
						);
						?>
						<li class="ran-form-rows__taken">
							<div>
								<?php echo esc_html( $names[ $form_id ] ); ?>
								<span class="description"><?php self::render_saved_form_locations( $locations[ $form_id ] ?? array() ); ?></span>
							</div>
							<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( sprintf( /* translators: %s: signup name. */ __( 'Edit %s', 'ran-emailoctopus-for-jetpack-forms' ), $profiles[ $owners[ $form_id ] ]['label'] ) ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
		<?php
		return array() !== $free;
	}

	/**
	 * Say where a form is used, with links to edit each place.
	 *
	 * @param list<array{label:string,url:string,is_page:bool}> $locations Where the form is used.
	 * @return void
	 */
	private static function render_saved_form_locations( array $locations ): void {
		if ( empty( $locations ) ) {
			esc_html_e( 'Not used anywhere yet.', 'ran-emailoctopus-for-jetpack-forms' );
			return;
		}

		$links = array();
		foreach ( $locations as $location ) {
			$links[] = '' !== $location['url'] ? sprintf( '<a href="%s">%s</a>', esc_url( $location['url'] ), esc_html( $location['label'] ) ) : esc_html( $location['label'] );
		}

		$text = in_array( false, array_column( $locations, 'is_page' ), true )
			/* translators: %s: titles of posts and pages. */
			? __( 'On %s', 'ran-emailoctopus-for-jetpack-forms' )
			/* translators: %s: page titles. */
			: _n( 'On the page %s', 'On the pages %s', count( $locations ), 'ran-emailoctopus-for-jetpack-forms' );

		echo wp_kses_post( sprintf( esc_html( $text ), implode( wp_get_list_item_separator(), $links ) ) );
	}

	/**
	 * Find the content that uses each of these saved forms, as a block or a shortcode.
	 *
	 * @param array<int,int|string> $form_ids Saved form IDs.
	 * @return array<int,list<array{label:string,url:string,is_page:bool}>> Locations by saved form ID. `is_page` is true for a published page.
	 */
	private static function get_saved_form_locations( array $form_ids ): array {
		$form_ids = Settings::normalize_form_ids( $form_ids );

		if ( empty( $form_ids ) ) {
			return array();
		}

		$wanted = array_fill_keys( $form_ids, true );
		$found  = array();

		global $wpdb;
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type != %s AND post_status IN ('publish', 'future', 'draft', 'pending', 'private') AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_type ASC, post_title ASC, ID ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core posts table name is trusted.
				'jetpack_form',
				'%' . $wpdb->esc_like( 'wp:jetpack/contact-form' ) . '%',
				'%' . $wpdb->esc_like( '[contact-form' ) . '%'
			)
		);

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$referenced = array();
			foreach ( parse_blocks( (string) $post->post_content ) as $block ) {
				self::collect_saved_form_references( $block, $wanted, $referenced );
			}
			self::collect_saved_form_shortcode_references( (string) $post->post_content, $wanted, $referenced );

			if ( empty( $referenced ) ) {
				continue;
			}

			$post_type = get_post_type_object( $post->post_type );
			$status    = get_post_status_object( $post->post_status );
			$title     = '' !== trim( (string) $post->post_title ) ? $post->post_title : __( 'Untitled content', 'ran-emailoctopus-for-jetpack-forms' );
			$is_page   = 'page' === $post->post_type && 'publish' === $post->post_status;
			$label     = $is_page ? $title : sprintf(
				/* translators: 1: content title, 2: content type, 3: content status. */
				__( '%1$s (%2$s, %3$s)', 'ran-emailoctopus-for-jetpack-forms' ),
				$title,
				$post_type ? $post_type->labels->singular_name : $post->post_type,
				$status ? $status->label : $post->post_status
			);

			foreach ( array_keys( $referenced ) as $form_id ) {
				$found[ $form_id ][] = array(
					'label'   => $label,
					'url'     => (string) get_edit_post_link( $post->ID, '' ),
					'is_page' => $is_page,
				);
			}
		}

		return $found;
	}

	/**
	 * Note which saved forms a block uses, including the blocks inside it.
	 *
	 * @param array<string,mixed> $block Parsed block data.
	 * @param array<int,bool>     $wanted Form IDs to look for.
	 * @param array<int,bool>     $referenced Form IDs found so far.
	 * @return void
	 */
	private static function collect_saved_form_references( $block, array $wanted, array &$referenced ): void {
		if ( 'jetpack/contact-form' === (string) ( $block['blockName'] ?? '' ) ) {
			$form_id = absint( $block['attrs']['ref'] ?? 0 );

			if ( isset( $wanted[ $form_id ] ) ) {
				$referenced[ $form_id ] = true;
			}
		}

		foreach ( (array) ( $block['innerBlocks'] ?? array() ) as $inner_block ) {
			self::collect_saved_form_references( $inner_block, $wanted, $referenced );
		}
	}

	/**
	 * Note which saved forms are used through Jetpack's older contact-form shortcode.
	 *
	 * @param string          $content Post content.
	 * @param array<int,bool> $wanted Form IDs to look for.
	 * @param array<int,bool> $referenced Form IDs found so far.
	 * @return void
	 */
	private static function collect_saved_form_shortcode_references( string $content, array $wanted, array &$referenced ): void {
		$pattern = get_shortcode_regex( array( 'contact-form' ) );

		if ( ! preg_match_all( '/' . $pattern . '/', $content, $matches, PREG_SET_ORDER ) ) {
			return;
		}

		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[3] ?? '' );
			$form_id    = absint( is_array( $attributes ) ? ( $attributes['ref'] ?? 0 ) : 0 );

			if ( isset( $wanted[ $form_id ] ) ) {
				$referenced[ $form_id ] = true;
			}
		}
	}

	/**
	 * Show the menu of EmailOctopus lists. If they couldn't be read, the saved choice stays in it.
	 *
	 * The stylesheet shows the note about single opt-in only while a list that uses it is chosen.
	 *
	 * @param mixed                                                           $destination Saved destination, with a `type` and `id`.
	 * @param list<array{id:string,name:string,single_opt_in:bool}>|\WP_Error $lists EmailOctopus lists, or why they couldn't be read.
	 * @return void
	 */
	private static function render_destination_choice( mixed $destination, array|\WP_Error $lists ): void {
		$selected = self::destination_value( $destination );
		$names    = array();
		$single   = is_wp_error( $lists ) ? array() : array_filter( array_column( $lists, 'single_opt_in', 'id' ) );

		foreach ( is_wp_error( $lists ) ? array() : $lists as $list ) {
			/* translators: Shown in place of an EmailOctopus list name that is empty. */
			$names[ $list['id'] ] = '' !== $list['name'] ? $list['name'] : __( 'Untitled', 'ran-emailoctopus-for-jetpack-forms' );
		}

		$names = self::tell_apart( $names );
		$id    = (string) preg_replace( '/^list:/', '', $selected );

		if ( '' !== $id && ! isset( $names[ $id ] ) ) {
			/* translators: %s: name of the saved EmailOctopus list, or its ID. */
			$names[ $id ] = sprintf( __( '%s (not available now)', 'ran-emailoctopus-for-jetpack-forms' ), EmailOctopusApi::get_known_names()[ $id ] ?? $id );
		}
		?>
		<p><label for="ran-profile-destination"><strong><?php esc_html_e( 'Which EmailOctopus list?', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong></label><br />
		<select aria-describedby="ran-profile-destination-description" id="ran-profile-destination" name="profile[destination_value]">
			<option value=""><?php esc_html_e( '— Choose a list —', 'ran-emailoctopus-for-jetpack-forms' ); ?></option>
			<?php foreach ( $names as $list_id => $name ) : ?>
				<option value="<?php echo esc_attr( 'list:' . $list_id ); ?>" <?php selected( $id, (string) $list_id ); ?><?php echo isset( $single[ $list_id ] ) ? ' data-single-opt-in' : ''; ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select></p>
		<p class="description" id="ran-profile-destination-description"><?php esc_html_e( 'Turn on double opt-in for your list in EmailOctopus if you want people to confirm by email before they’re subscribed. We recommend it if you have readers in the UK or EU, and to stop someone signing up another person’s address.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
		<div class="ran-single-opt-in" role="status">
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'This list uses single opt-in, so anyone who types in an address can add it back, even if its owner unsubscribed. Double opt-in is safer, because EmailOctopus asks the owner first.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p></div>
		</div>
		<?php if ( is_wp_error( $lists ) ) : ?>
			<p class="description"><?php echo wp_kses_post( make_clickable( esc_html( $lists->get_error_message() ) ) ); ?></p>
			<?php
		endif;
	}

	/**
	 * Show which form field goes to each EmailOctopus field, and the box that means yes.
	 *
	 * The first time, the menus start on the plugin's suggestions. Those are only shown, and
	 * nothing is stored until the administrator saves.
	 *
	 * @param IntegrationProfile                                         $profile Profile as saved.
	 * @param array<string,mixed>                                        $values Profile values being edited.
	 * @param list<array{tag:string,type:string,label:string}>|\WP_Error $custom_fields Fields in the list, or why they couldn't be read.
	 * @param bool                                                       $is_waiting Whether the step still has to be filled in.
	 * @return void
	 */
	private static function render_fields_step( IntegrationProfile $profile, array $values, array|\WP_Error $custom_fields, bool $is_waiting ): void {
		$form_ids  = $profile->get_form_ids();
		$emails    = EmailOctopusFieldMapper::get_email_source_fields( $form_ids );
		$boxes     = EmailOctopusFieldMapper::get_newsletter_source_fields( $form_ids );
		$sources   = EmailOctopusFieldMapper::get_source_fields( $form_ids );
		$refusals  = SetupSteps::get_refusals( $form_ids );
		$suggested = array();

		if ( $is_waiting && ! SetupSteps::has_saved_values( 'fields', $profile->get_stored_profile() ) ) {
			$suggested = array_filter( FieldSuggestions::get( $form_ids, is_wp_error( $custom_fields ) ? array() : $custom_fields ) );
			$values    = array_replace( $values, $suggested );
		}

		$map   = is_array( $values['field_map'] ?? null ) ? $values['field_map'] : array();
		$email = (string) ( $values['email_source'] ?? '' );
		$box   = (string) ( $values['consent_source'] ?? '' );
		$names = SetupSteps::get_list_field_names( $custom_fields );

		if ( is_wp_error( $custom_fields ) ) {
			$names = array_combine( array_keys( $map ), array_map( 'strval', array_keys( $map ) ) );
		}

		if ( array() !== $suggested ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'We matched these from your form. Check them before you save.', 'ran-emailoctopus-for-jetpack-forms' ) . '</p></div>';
		}

		if ( is_wp_error( $custom_fields ) ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( make_clickable( esc_html( $custom_fields->get_error_message() ) ) ) . ' ' . esc_html__( 'Your saved matches haven\'t changed.', 'ran-emailoctopus-for-jetpack-forms' ) . '</p></div>';
		}

		if ( '' === $email ) {
			self::render_fixes( SetupSteps::get_field_gaps( $form_ids, 'email' ) );
		}
		?>
		<fieldset class="ran-group">
			<legend><?php esc_html_e( 'Which answers go to EmailOctopus?', 'ran-emailoctopus-for-jetpack-forms' ); ?></legend>
			<?php if ( array() !== $names ) : ?>
				<p class="description"><?php esc_html_e( 'The second menu chooses how much of an answer to send. If your form has one name field, send the first word as the first name, and everything after it as the last name.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
			<?php endif; ?>
			<div class="ran-map__row ran-map__head" aria-hidden="true"><span><?php esc_html_e( 'On your form', 'ran-emailoctopus-for-jetpack-forms' ); ?></span><span><?php esc_html_e( 'In EmailOctopus', 'ran-emailoctopus-for-jetpack-forms' ); ?></span></div>
			<?php if ( array() !== $emails || '' !== $email ) : ?>
				<div class="ran-map__row">
					<span><?php self::render_source_select( 'ran-email_source', 'profile[email_source]', $emails, $email, __( '— Choose a field —', 'ran-emailoctopus-for-jetpack-forms' ), $form_ids ); ?></span>
					<label for="ran-email_source"><?php esc_html_e( 'Email address', 'ran-emailoctopus-for-jetpack-forms' ); ?></label>
				</div>
			<?php endif; ?>
			<?php foreach ( $names as $tag => $name ) : ?>
				<?php $mapping = is_array( $map[ $tag ] ?? null ) ? $map[ $tag ] : array(); ?>
				<div class="ran-map__row">
					<span>
						<?php self::render_source_select( 'ran-field-' . $tag, 'profile[field_map][' . $tag . '][source]', $sources, (string) ( $mapping['source'] ?? '' ), __( '— Don\'t send —', 'ran-emailoctopus-for-jetpack-forms' ), $form_ids ); ?>
						<select aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name of an EmailOctopus field. */ __( 'How much to send as %s', 'ran-emailoctopus-for-jetpack-forms' ), $name ) ); ?>" name="profile[field_map][<?php echo esc_attr( (string) $tag ); ?>][transform]">
							<?php foreach ( EmailOctopusFieldMapper::get_transform_options() as $value => $option_label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) ( $mapping['transform'] ?? 'as_is' ), $value ); ?>><?php echo esc_html( $option_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<label for="ran-field-<?php echo esc_attr( (string) $tag ); ?>"><?php echo esc_html( $name ); ?></label>
				</div>
			<?php endforeach; ?>
		</fieldset>
		<div class="ran-group">
			<?php if ( array() === $boxes && '' === $box ) : ?>
				<?php self::render_fixes( SetupSteps::get_field_gaps( $form_ids, 'newsletter' ) ); ?>
			<?php else : ?>
				<p>
					<label for="ran-consent_source"><strong><?php esc_html_e( 'Which box do people tick to join?', 'ran-emailoctopus-for-jetpack-forms' ); ?></strong></label><br />
					<?php self::render_source_select( 'ran-consent_source', 'profile[consent_source]', $boxes, $box, __( '— Choose a box —', 'ran-emailoctopus-for-jetpack-forms' ), $form_ids, isset( $suggested['consent_source'] ) ? 'ran-consent_source-description' : '' ); ?>
				</p>
				<?php if ( isset( $suggested['consent_source'] ) ) : ?>
					<p class="description" id="ran-consent_source-description"><?php echo esc_html( sprintf( /* translators: %s: label of a checkbox. */ __( 'We picked “%s”. Make sure this is the box people tick to join your list.', 'ran-emailoctopus-for-jetpack-forms' ), EmailOctopusFieldMapper::get_source_label( $form_ids, $box ) ) ); ?></p>
				<?php endif; ?>
				<?php if ( array() !== $boxes && array() !== $refusals ) : ?>
					<?php self::render_fix_list( $refusals ); ?>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Show a menu of form fields. A saved field that can't be used any more stays in the menu.
	 *
	 * @param string                     $id Element ID.
	 * @param string                     $name Field name.
	 * @param list<array<string,string>> $fields Fields to choose from.
	 * @param string                     $selected Key of the chosen field.
	 * @param string                     $none Text for choosing nothing.
	 * @param array<int,int>             $form_ids Forms the profile uses, to name a field that isn't in the menu.
	 * @param string                     $description_id ID of the text that describes the menu, if any.
	 * @return void
	 */
	private static function render_source_select( string $id, string $name, array $fields, string $selected, string $none, array $form_ids, string $description_id = '' ): void {
		$options = array_column( $fields, 'label', 'key' );

		if ( '' !== $selected && ! isset( $options[ $selected ] ) ) {
			/* translators: %s: label of a form field. */
			$options[ $selected ] = sprintf( __( '%s (can\'t be used now)', 'ran-emailoctopus-for-jetpack-forms' ), EmailOctopusFieldMapper::get_source_label( $form_ids, $selected ) );
		}
		?>
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php echo '' !== $description_id ? 'aria-describedby="' . esc_attr( $description_id ) . '"' : ''; ?>>
			<option value=""><?php echo esc_html( $none ); ?></option>
			<?php foreach ( $options as $key => $label ) : ?>
				<option value="<?php echo esc_attr( (string) $key ); ?>" <?php selected( $selected, (string) $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Show a text box for each visitor message.
	 *
	 * @param mixed $messages Messages keyed by signup result.
	 * @return void
	 */
	private static function render_message_fields( mixed $messages ): void {
		$messages = is_array( $messages ) ? $messages : array();
		$labels   = array(
			'pending'    => __( 'Pending confirmation message', 'ran-emailoctopus-for-jetpack-forms' ),
			'subscribed' => __( 'Subscribed message', 'ran-emailoctopus-for-jetpack-forms' ),
			'existing'   => __( 'Existing subscriber message', 'ran-emailoctopus-for-jetpack-forms' ),
			'failed'     => __( 'Subscription failed message', 'ran-emailoctopus-for-jetpack-forms' ),
		);
		foreach ( $labels as $key => $label ) {
			?>
			<p><label for="ran-message-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br /><textarea class="large-text" id="ran-message-<?php echo esc_attr( $key ); ?>" name="profile[messages][<?php echo esc_attr( $key ); ?>]" rows="3"<?php echo 'existing' === $key ? ' aria-describedby="ran-message-existing-description"' : ''; ?>><?php echo esc_textarea( (string) ( $messages[ $key ] ?? '' ) ); ?></textarea></p>
			<?php if ( 'existing' === $key ) : ?>
				<p class="description" id="ran-message-existing-description"><?php esc_html_e( 'Leave this empty to show the same message as someone new sees. A different message can reveal who’s on your mailing list, because a malicious actor only has to sign up with someone else’s address to find out. This is called enumeration.', 'ran-emailoctopus-for-jetpack-forms' ); ?></p>
			<?php endif; ?>
			<?php
		}
	}

	/**
	 * Ask EmailOctopus for the custom fields in a profile's list.
	 *
	 * @param IntegrationProfile|null $profile Profile, or null for a new one.
	 * @return list<array{tag:string,type:string,label:string}>|\WP_Error Custom fields, or why they couldn't be read. Empty if there is no list yet.
	 */
	private static function get_remote_custom_fields( ?IntegrationProfile $profile ): array|\WP_Error {
		$list_id = null !== $profile ? trim( (string) $profile->get_configuration()['emailoctopus_list_id'] ) : '';

		if ( '' === $list_id ) {
			return array();
		}

		$list = EmailOctopusApi::get_list( $list_id );
		return is_wp_error( $list ) ? $list : EmailOctopusFieldMapper::get_custom_fields( $list );
	}

	/**
	 * Pick out the step 1 values, and split the destination menu's value into a type and ID.
	 *
	 * @param array<int|string,mixed> $input Values from posted_profile_input().
	 * @return array{label:string,form_ids:mixed,destination:array{type:string,id:string}} Step 1 values.
	 */
	private static function forms_input( array $input ): array {
		$type = '';
		$id   = '';
		if ( preg_match( '/^list:(.+)$/', $input['destination_value'], $matches ) ) {
			$type = 'list';
			$id   = $matches[1];
		}
		return array(
			'label'       => $input['label'],
			'form_ids'    => $input['form_ids'],
			'destination' => array(
				'type' => $type,
				'id'   => $id,
			),
		);
	}

	/**
	 * Get the transient key for the current user's rejected request.
	 *
	 * @return string Key, or an empty string without a valid token in the address.
	 */
	private static function rejected_state_key(): string {
		$token = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Opaque admin-only display token.
		return preg_match( '/^[a-f0-9]{32}$/', $token ) ? self::INPUT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token : '';
	}

	/**
	 * Get the record of the current user's rejected request.
	 *
	 * @return array{profile_id:string,section:string,input:array<int|string,mixed>,message:string}|null Record, or null if there isn't one for this user.
	 */
	private static function rejected_state(): ?array {
		$key   = self::rejected_state_key();
		$state = '' !== $key ? get_transient( $key ) : false;
		return is_array( $state ) && isset( $state['profile_id'], $state['section'], $state['message'] ) && is_array( $state['input'] ?? null ) ? $state : null;
	}

	/**
	 * Get the step and values from a save that was refused, once, so they don't have to be typed again.
	 *
	 * @param string $profile_id Profile UUID, or an empty string for a new profile.
	 * @return array{profile_id:string,section:string,input:array<int|string,mixed>,message:string}|null Record, or null if there is none.
	 */
	private static function take_rejected_step( string $profile_id ): ?array {
		$state = self::rejected_state();
		if ( null === $state || $profile_id !== $state['profile_id'] || ! in_array( $state['section'], SetupSteps::STEPS, true ) ) {
			return null;
		}
		delete_transient( self::rejected_state_key() );
		return $state;
	}

	/**
	 * Keep a refused request for 10 minutes and go back to the page, without changing any settings.
	 *
	 * @param \WP_Error               $error Why it was refused.
	 * @param string                  $profile_id Profile UUID, or an empty string for a new profile.
	 * @param string                  $section Part of the page it came from.
	 * @param array<int|string,mixed> $input Values from posted_profile_input().
	 * @param string                  $view View to return to.
	 * @return void
	 */
	private static function redirect_with_error( \WP_Error $error, string $profile_id, string $section, array $input, string $view ): void {
		$token = md5( wp_generate_uuid4() . wp_rand() );
		set_transient(
			self::INPUT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token,
			array(
				'profile_id' => $profile_id,
				'section'    => $section,
				'input'      => $input,
				'message'    => $error->get_error_message(),
			),
			10 * MINUTE_IN_SECONDS
		);
		self::redirect(
			array(
				'view'       => $view,
				'profile_id' => $profile_id,
				'notice'     => 'error',
				'state'      => $token,
			)
		);
	}

	/**
	 * Show the result of the last action. Text in the address is never shown.
	 *
	 * @return void
	 */
	private static function render_notice(): void {
		$notice   = self::requested_notice();
		$messages = array(
			'deleted'         => __( 'Signup deleted.', 'ran-emailoctopus-for-jetpack-forms' ),
			'health_complete' => __( 'Health check completed.', 'ran-emailoctopus-for-jetpack-forms' ),
		);
		if ( 'error' === $notice ) {
			self::render_error_box( self::rejected_state()['message'] ?? __( 'The change was not saved.', 'ran-emailoctopus-for-jetpack-forms' ) );
		} elseif ( isset( $messages[ $notice ] ) ) {
			echo '<div class="notice notice-success is-dismissible inline"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>';
		}
	}

	/**
	 * Read which result to show from the address.
	 *
	 * @return string Notice key, or an empty string.
	 */
	private static function requested_notice(): string {
		return isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin notice.
	}

	/**
	 * Read and clean the profile values an administrator submitted.
	 *
	 * Only the fields on the three steps are read. A list sent in place of text counts as empty.
	 *
	 * @return array{label:string,form_ids:list<int>,destination_value:string,email_source:string,consent_source:string,field_map:array<int|string,array{source:string,transform:string}>,success_page_id:int,messages:array{pending:string,subscribed:string,existing:string,failed:string}} Values, empty where a step doesn't have the field.
	 */
	private static function posted_profile_input(): array {
		$posted    = isset( $_POST['profile'] ) && is_array( $_POST['profile'] ) ? map_deep( wp_unslash( $_POST['profile'] ), 'sanitize_textarea_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller verifies its action-specific nonce first.
		$text      = static fn( string $name ) => sanitize_text_field( $posted[ $name ] ?? '' );
		$message   = static fn( string $name ) => sanitize_textarea_field( $posted['messages'][ $name ] ?? '' );
		$field_map = array();

		foreach ( is_array( $posted['field_map'] ?? null ) ? $posted['field_map'] : array() as $tag => $mapping ) {
			$field_map[ sanitize_text_field( (string) $tag ) ] = array(
				'source'    => sanitize_text_field( $mapping['source'] ?? '' ),
				'transform' => sanitize_text_field( $mapping['transform'] ?? '' ),
			);
		}

		return array(
			'label'             => $text( 'label' ),
			'form_ids'          => array_values( wp_parse_id_list( $posted['form_ids'] ?? array() ) ),
			'destination_value' => $text( 'destination_value' ),
			'email_source'      => $text( 'email_source' ),
			'consent_source'    => $text( 'consent_source' ),
			'field_map'         => $field_map,
			'success_page_id'   => absint( $text( 'success_page_id' ) ),
			'messages'          => array(
				'pending'    => $message( 'pending' ),
				'subscribed' => $message( 'subscribed' ),
				'existing'   => $message( 'existing' ),
				'failed'     => $message( 'failed' ),
			),
		);
	}

	/**
	 * Get the revision the submitted page was opened with.
	 *
	 * @return int Revision, or 0 if it isn't a positive whole number.
	 */
	private static function posted_revision(): int {
		$value = isset( $_POST['profile_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['profile_revision'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller verifies its action-specific nonce first.
		return preg_match( '/^[1-9]\d*$/', $value ) ? (int) $value : 0;
	}

	/**
	 * Read the profile UUID from a request.
	 *
	 * @param array<int|string,mixed> $request `$_GET` or `$_POST`.
	 * @return string Lowercase UUID, or an empty string if it isn't valid.
	 */
	private static function request_profile_id( $request ): string {
		$value = is_array( $request ) && isset( $request['profile_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $request['profile_id'] ) ) ) : '';
		return Settings::is_valid_profile_id( $value ) ? $value : '';
	}

	/**
	 * Stop with a 403 error unless the user can manage the site's options.
	 *
	 * @return void
	 */
	private static function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You are not allowed to manage signups.', 'ran-emailoctopus-for-jetpack-forms' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Go back to the settings page. This doesn't end the request, so callers must return next.
	 *
	 * In the editor, `#ran-next` is what the person should see and use next.
	 *
	 * @param array<string,string> $args Query arguments to add.
	 * @return void
	 */
	private static function redirect( array $args = array() ): void {
		$is_editor = in_array( $args['view'] ?? '', array( 'create', 'edit' ), true );
		wp_safe_redirect( self::page_url( $args ) . ( $is_editor ? '#ran-next' : '' ) );
	}

	/**
	 * Build an address on the settings page. It opens the Settings tab unless told otherwise.
	 *
	 * @param array<string,string> $args Query arguments to add.
	 * @return string Unescaped address.
	 */
	private static function page_url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'settings',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Get the key that holds the current user's health result for a profile.
	 *
	 * @param string $profile_id Profile UUID.
	 * @return string Transient key.
	 */
	private static function health_transient_key( string $profile_id ): string {
		return self::HEALTH_TRANSIENT_PREFIX . get_current_user_id() . '_' . sanitize_key( $profile_id );
	}

	/**
	 * Turn a destination into the value the menu uses, such as `list:` and its ID.
	 *
	 * @param mixed $destination Destination with a `type` and `id`.
	 * @return string Menu value, or an empty string if none is chosen.
	 */
	private static function destination_value( mixed $destination ): string {
		$type = is_array( $destination ) ? (string) ( $destination['type'] ?? '' ) : '';
		$id   = is_array( $destination ) ? (string) ( $destination['id'] ?? '' ) : '';
		return 'list' === $type && '' !== $id ? 'list:' . $id : '';
	}

	/**
	 * Describe a profile's destination by name, or by ID if the name isn't known yet.
	 *
	 * @param array<string,mixed> $configuration Effective profile settings.
	 * @return string Translated description.
	 */
	private static function destination_label( array $configuration ) {
		$list_id = trim( (string) ( $configuration['emailoctopus_list_id'] ?? '' ) );
		$names   = EmailOctopusApi::get_known_names();
		if ( '' !== $list_id ) {
			/* translators: %s: EmailOctopus list name, or its ID when the name is not known. */
			return sprintf( __( 'List: %s', 'ran-emailoctopus-for-jetpack-forms' ), $names[ $list_id ] ?? $list_id );
		}
		return __( 'Not configured', 'ran-emailoctopus-for-jetpack-forms' );
	}

	/**
	 * Name every assigned form, marking any that can't be used now.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return string Names separated by commas, or a translated "None".
	 */
	private static function saved_forms_label( array $form_ids ) {
		$labels = array();
		foreach ( self::name_forms( Settings::normalize_form_ids( $form_ids ) ) as $form_id => $name ) {
			$labels[] = Settings::is_valid_published_saved_form( $form_id )
				? $name
				/* translators: %d: ID of a saved form that is deleted, in the Trash or not published. */
				: sprintf( __( 'Unavailable form (#%d)', 'ran-emailoctopus-for-jetpack-forms' ), $form_id );
		}
		return empty( $labels ) ? __( 'None', 'ran-emailoctopus-for-jetpack-forms' ) : implode( wp_get_list_item_separator(), $labels );
	}

	/**
	 * Name some saved forms, adding the ID only where two have the same name.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return array<int,string> Names by form ID.
	 */
	private static function name_forms( array $form_ids ): array {
		return self::tell_apart( array_combine( $form_ids, array_map( array( Settings::class, 'get_form_name' ), $form_ids ) ) );
	}

	/**
	 * Add the ID to each name that something else in the same menu or list also has.
	 *
	 * @param array<int|string,string> $names Names by ID.
	 * @return array<int|string,string> Names that can all be told apart.
	 */
	private static function tell_apart( array $names ): array {
		$counts = array_count_values( $names );
		foreach ( $names as $id => $name ) {
			$names[ $id ] = 1 < $counts[ $name ] ? sprintf( '%s (#%s)', $name, $id ) : $name;
		}
		return $names;
	}

	/**
	 * Show an error message on the page.
	 *
	 * @param string $message Message, escaped here. An address in it becomes a link.
	 * @return void
	 */
	private static function render_error_box( $message ): void {
		echo '<div class="notice notice-error inline"><p>' . wp_kses_post( make_clickable( esc_html( $message ) ) ) . '</p></div>';
	}
}
