<?php
/**
 * Settings page and options management.
 *
 * @package Supple_Spam_Shield_CF7
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the admin settings page and option retrieval.
 */
class SSCF7_Settings {

	/**
	 * Option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'sscf7_options';

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_sscf7_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueue admin CSS only on our settings page.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_supple-spam-shield-cf7' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'sscf7-admin',
			SSCF7_PLUGIN_URL . 'assets/css/sscf7-admin.css',
			array(),
			SSCF7_VERSION
		);
	}

	/**
	 * Get default option values.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'min_time'         => 3,
			'max_urls'         => 2,
			'rate_limit'       => 5,
			'block_cyrillic'   => false,
			'enable_logging'   => true,
			'disable_submit'   => false,
			'disallowed_words' => '',
		);
	}

	/**
	 * Get a single option value.
	 *
	 * @param string $key      Option key.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	public static function get( $key, $fallback = '' ) {
		$defaults = self::get_defaults();
		$options  = get_option( self::OPTION_KEY, $defaults );

		if ( isset( $options[ $key ] ) ) {
			return $options[ $key ];
		}

		if ( isset( $defaults[ $key ] ) ) {
			return $defaults[ $key ];
		}

		return $fallback;
	}

	/**
	 * Register the settings page under Settings menu.
	 *
	 * @return void
	 */
	public static function add_page() {
		add_options_page(
			__( 'Supple Spam Shield for CF7', 'supple-spam-shield-cf7' ),
			__( 'Supple Spam Shield', 'supple-spam-shield-cf7' ),
			'manage_options',
			'supple-spam-shield-cf7',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register setting.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'sscf7_settings',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Sanitize options on save.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults  = self::get_defaults();
		$sanitized = array();

		$sanitized['min_time']         = isset( $input['min_time'] ) ? absint( $input['min_time'] ) : $defaults['min_time'];
		$sanitized['max_urls']         = isset( $input['max_urls'] ) ? absint( $input['max_urls'] ) : $defaults['max_urls'];
		$sanitized['rate_limit']       = isset( $input['rate_limit'] ) ? absint( $input['rate_limit'] ) : $defaults['rate_limit'];
		$sanitized['block_cyrillic']   = ! empty( $input['block_cyrillic'] );
		$sanitized['disable_submit']   = ! empty( $input['disable_submit'] );
		$sanitized['enable_logging']   = ! empty( $input['enable_logging'] );
		$sanitized['disallowed_words'] = isset( $input['disallowed_words'] ) ? sanitize_textarea_field( $input['disallowed_words'] ) : '';

		// Clamp values to reasonable ranges.
		$sanitized['min_time']   = max( 1, min( 30, $sanitized['min_time'] ) );
		$sanitized['max_urls']   = max( 0, min( 20, $sanitized['max_urls'] ) );
		$sanitized['rate_limit'] = max( 1, min( 100, $sanitized['rate_limit'] ) );

		return $sanitized;
	}

	/**
	 * Handle clearing the spam log.
	 *
	 * @return void
	 */
	public static function handle_clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'supple-spam-shield-cf7' ) );
		}

		check_admin_referer( 'sscf7_clear_log' );

		SSCF7_Logger::clear_log();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => 'supple-spam-shield-cf7',
					'tab'         => 'log',
					'log_cleared' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		$options = get_option( self::OPTION_KEY, self::get_defaults() );
		$stats   = SSCF7_Logger::get_stats();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab selection only.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings';
		?>
		<div class="wrap sscf7-wrap">

			<div class="sscf7-header">
				<div class="sscf7-brand">
					<div class="sscf7-logo">S</div>
					<div>
						<h1 class="sscf7-title"><?php esc_html_e( 'Supple Spam Shield', 'supple-spam-shield-cf7' ); ?></h1>
						<p class="sscf7-subtitle"><?php esc_html_e( 'Advanced anti-spam protection for Contact Form 7', 'supple-spam-shield-cf7' ); ?></p>
					</div>
				</div>
				<span class="sscf7-version">v<?php echo esc_html( SSCF7_VERSION ); ?></span>
			</div>

			<?php if ( 'settings' === $active_tab && $stats['total'] > 0 ) : ?>
			<div class="sscf7-stats">
				<div class="sscf7-stat">
					<div class="sscf7-stat-label"><?php esc_html_e( 'Total blocked', 'supple-spam-shield-cf7' ); ?></div>
					<div class="sscf7-stat-value accent"><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></div>
				</div>
				<div class="sscf7-stat">
					<div class="sscf7-stat-label"><?php esc_html_e( 'Blocked today', 'supple-spam-shield-cf7' ); ?></div>
					<div class="sscf7-stat-value warning"><?php echo esc_html( number_format_i18n( $stats['today'] ) ); ?></div>
				</div>
			</div>
			<?php endif; ?>

			<nav class="sscf7-tabs">
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=supple-spam-shield-cf7&tab=settings' ) ); ?>"
					class="sscf7-tab <?php echo 'settings' === $active_tab ? 'active' : ''; ?>">
					<span class="dashicons dashicons-admin-settings"></span>
					<?php esc_html_e( 'Settings', 'supple-spam-shield-cf7' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=supple-spam-shield-cf7&tab=log' ) ); ?>"
					class="sscf7-tab <?php echo 'log' === $active_tab ? 'active' : ''; ?>">
					<span class="dashicons dashicons-shield"></span>
					<?php esc_html_e( 'Spam Log', 'supple-spam-shield-cf7' ); ?>
					<?php if ( $stats['total'] > 0 ) : ?>
						<span class="sscf7-tab-badge"><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></span>
					<?php endif; ?>
				</a>
			</nav>

			<?php
			if ( 'log' === $active_tab ) {
				self::render_log_tab();
			} else {
				self::render_settings_tab( $options );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render the settings tab.
	 *
	 * @param array $options Current options.
	 * @return void
	 */
	private static function render_settings_tab( $options ) {
		$defaults = self::get_defaults();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['settings-updated'] ) ) {
			echo '<div class="sscf7-notice success"><span class="dashicons dashicons-yes-alt"></span>' . esc_html__( 'Settings saved.', 'supple-spam-shield-cf7' ) . '</div>';
		}
		?>

		<form method="post" action="options.php">
			<?php settings_fields( 'sscf7_settings' ); ?>

			<div class="sscf7-card">
				<h2 class="sscf7-card-title">
					<span class="dashicons dashicons-clock"></span>
					<?php esc_html_e( 'Time & Rate Limits', 'supple-spam-shield-cf7' ); ?>
				</h2>

				<div class="sscf7-field">
					<div>
						<div class="sscf7-field-label"><?php esc_html_e( 'Minimum submit time', 'supple-spam-shield-cf7' ); ?></div>
						<div class="sscf7-field-desc"><?php esc_html_e( 'Reject submissions faster than this (seconds). Bots typically submit in under 1 second.', 'supple-spam-shield-cf7' ); ?></div>
					</div>
					<div>
						<input type="number" name="sscf7_options[min_time]"
							value="<?php echo esc_attr( isset( $options['min_time'] ) ? $options['min_time'] : $defaults['min_time'] ); ?>"
							min="1" max="30" />
					</div>
				</div>

				<div class="sscf7-field">
					<div>
						<div class="sscf7-field-label"><?php esc_html_e( 'Max URLs in message', 'supple-spam-shield-cf7' ); ?></div>
						<div class="sscf7-field-desc"><?php esc_html_e( 'Reject messages containing more than this many URLs.', 'supple-spam-shield-cf7' ); ?></div>
					</div>
					<div>
						<input type="number" name="sscf7_options[max_urls]"
							value="<?php echo esc_attr( isset( $options['max_urls'] ) ? $options['max_urls'] : $defaults['max_urls'] ); ?>"
							min="0" max="20" />
					</div>
				</div>

				<div class="sscf7-field">
					<div>
						<div class="sscf7-field-label"><?php esc_html_e( 'Rate limit', 'supple-spam-shield-cf7' ); ?></div>
						<div class="sscf7-field-desc"><?php esc_html_e( 'Block IPs exceeding this many form submissions per hour.', 'supple-spam-shield-cf7' ); ?></div>
					</div>
					<div>
						<input type="number" name="sscf7_options[rate_limit]"
							value="<?php echo esc_attr( isset( $options['rate_limit'] ) ? $options['rate_limit'] : $defaults['rate_limit'] ); ?>"
							min="1" max="100" />
					</div>
				</div>
			</div>

			<div class="sscf7-card">
				<h2 class="sscf7-card-title">
					<span class="dashicons dashicons-shield-alt"></span>
					<?php esc_html_e( 'Protection Options', 'supple-spam-shield-cf7' ); ?>
				</h2>

				<div class="sscf7-field">
					<div>
						<div class="sscf7-field-label"><?php esc_html_e( 'Block Cyrillic text', 'supple-spam-shield-cf7' ); ?></div>
						<div class="sscf7-field-desc"><?php esc_html_e( 'Block submissions containing Cyrillic characters.', 'supple-spam-shield-cf7' ); ?></div>
					</div>
					<div>
						<label class="sscf7-toggle">
							<input type="checkbox" name="sscf7_options[block_cyrillic]" value="1"
								<?php checked( ! empty( $options['block_cyrillic'] ) ); ?> />
							<span class="sscf7-toggle-switch"></span>
							<span class="sscf7-toggle-text"><?php esc_html_e( 'Enabled', 'supple-spam-shield-cf7' ); ?></span>
						</label>
					</div>
				</div>

				<div class="sscf7-field">
					<div>
						<div class="sscf7-field-label"><?php esc_html_e( 'Disable submit on click', 'supple-spam-shield-cf7' ); ?></div>
						<div class="sscf7-field-desc"><?php esc_html_e( 'Prevent double submissions by disabling the submit button while the form is being processed.', 'supple-spam-shield-cf7' ); ?></div>
					</div>
					<div>
						<label class="sscf7-toggle">
							<input type="checkbox" name="sscf7_options[disable_submit]" value="1"
								<?php checked( ! empty( $options['disable_submit'] ) ); ?> />
							<span class="sscf7-toggle-switch"></span>
							<span class="sscf7-toggle-text"><?php esc_html_e( 'Enabled', 'supple-spam-shield-cf7' ); ?></span>
						</label>
					</div>
				</div>

				<div class="sscf7-field">
					<div>
						<div class="sscf7-field-label"><?php esc_html_e( 'Log blocked submissions', 'supple-spam-shield-cf7' ); ?></div>
						<div class="sscf7-field-desc"><?php esc_html_e( 'Keep a record of blocked submissions in the Spam Log tab.', 'supple-spam-shield-cf7' ); ?></div>
					</div>
					<div>
						<label class="sscf7-toggle">
							<input type="checkbox" name="sscf7_options[enable_logging]" value="1"
								<?php checked( ! empty( $options['enable_logging'] ) || ! isset( $options['enable_logging'] ) ); ?> />
							<span class="sscf7-toggle-switch"></span>
							<span class="sscf7-toggle-text"><?php esc_html_e( 'Enabled', 'supple-spam-shield-cf7' ); ?></span>
						</label>
					</div>
				</div>
			</div>

			<div class="sscf7-card">
				<h2 class="sscf7-card-title">
					<span class="dashicons dashicons-list-view"></span>
					<?php esc_html_e( 'Disallowed Words', 'supple-spam-shield-cf7' ); ?>
				</h2>

				<div class="sscf7-field sscf7-field--full">
					<div>
						<div class="sscf7-field-desc sscf7-field-desc--lead"><?php esc_html_e( 'One word or phrase per line. Submissions containing any of these will be blocked. A built-in list of common spam terms is always active.', 'supple-spam-shield-cf7' ); ?></div>
						<textarea name="sscf7_options[disallowed_words]" rows="8"><?php echo esc_textarea( isset( $options['disallowed_words'] ) ? $options['disallowed_words'] : '' ); ?></textarea>
					</div>
				</div>
			</div>

			<div class="sscf7-submit-wrap">
				<button type="submit" class="button-primary"><?php esc_html_e( 'Save Changes', 'supple-spam-shield-cf7' ); ?></button>
			</div>
		</form>
		<?php
	}

	/**
	 * Render the spam log tab.
	 *
	 * @return void
	 */
	private static function render_log_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display notice only.
		if ( isset( $_GET['log_cleared'] ) ) {
			echo '<div class="sscf7-notice success"><span class="dashicons dashicons-yes-alt"></span>' . esc_html__( 'Spam log cleared.', 'supple-spam-shield-cf7' ) . '</div>';
		}

		$log = SSCF7_Logger::get_log( 100 );
		?>

		<div class="sscf7-card">
			<div class="sscf7-log-head">
				<h2 class="sscf7-card-title sscf7-card-title--bare">
					<span class="dashicons dashicons-shield"></span>
					<?php esc_html_e( 'Recent blocked submissions', 'supple-spam-shield-cf7' ); ?>
				</h2>
				<?php if ( ! empty( $log ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sscf7-inline-form">
					<?php wp_nonce_field( 'sscf7_clear_log' ); ?>
					<input type="hidden" name="action" value="sscf7_clear_log" />
					<button type="submit" class="button delete"
						onclick="return confirm('<?php echo esc_js( __( 'Are you sure you want to clear the spam log?', 'supple-spam-shield-cf7' ) ); ?>');">
						<span class="dashicons dashicons-trash"></span>
						<?php esc_html_e( 'Clear Log', 'supple-spam-shield-cf7' ); ?>
					</button>
				</form>
				<?php endif; ?>
			</div>

			<?php if ( empty( $log ) ) : ?>
				<div class="sscf7-empty">
					<div class="sscf7-empty-icon"><span class="dashicons dashicons-shield"></span></div>
					<div class="sscf7-empty-title"><?php esc_html_e( 'No spam blocked yet', 'supple-spam-shield-cf7' ); ?></div>
					<div class="sscf7-empty-desc"><?php esc_html_e( 'Entries will appear here when submissions are blocked.', 'supple-spam-shield-cf7' ); ?></div>
				</div>
			<?php else : ?>
				<table class="sscf7-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'supple-spam-shield-cf7' ); ?></th>
							<th><?php esc_html_e( 'Reason', 'supple-spam-shield-cf7' ); ?></th>
							<th><?php esc_html_e( 'IP Address', 'supple-spam-shield-cf7' ); ?></th>
							<th><?php esc_html_e( 'Page', 'supple-spam-shield-cf7' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '—' ); ?></td>
							<td><code><?php echo esc_html( isset( $entry['reason'] ) ? $entry['reason'] : '—' ); ?></code></td>
							<td><?php echo esc_html( isset( $entry['ip'] ) ? $entry['ip'] : '—' ); ?></td>
							<td><?php echo esc_html( isset( $entry['uri'] ) ? $entry['uri'] : '—' ); ?></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
