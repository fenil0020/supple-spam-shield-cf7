<?php
/**
 * Supple Spam Shield for CF7
 *
 * @package           SSCF7_Plugin
 * @author            Supple
 * @copyright         2026 Supple
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Supple Spam Shield for CF7
 * Plugin URI:        https://supple.com.au/supple-spam-shield-cf7
 * Description:       Advanced anti-spam protection for Contact Form 7 — time-based check, hidden field trap, URL limit, disallowed words, and rate limiting. No external APIs required.
 * Version:           1.1.0
 * Requires at least: 5.5
 * Requires PHP:      7.4
 * Requires Plugins:  contact-form-7
 * Author:            Supple
 * Author URI:        https://supple.com.au
 * Text Domain:       supple-spam-shield-cf7
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin constants.
 */
define( 'SSCF7_VERSION', '1.1.0' );
define( 'SSCF7_PLUGIN_FILE', __FILE__ );
define( 'SSCF7_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SSCF7_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SSCF7_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Load plugin files.
 */
require_once SSCF7_PLUGIN_DIR . 'includes/class-sscf7-checks.php';
require_once SSCF7_PLUGIN_DIR . 'includes/class-sscf7-form.php';
require_once SSCF7_PLUGIN_DIR . 'includes/class-sscf7-logger.php';
require_once SSCF7_PLUGIN_DIR . 'includes/class-sscf7-settings.php';

/**
 * Main plugin class.
 */
final class SSCF7_Plugin {

	/**
	 * Single instance.
	 *
	 * @var SSCF7_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return SSCF7_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
		add_action( 'activated_plugin', array( $this, 'check_dependency' ) );

		register_activation_hook( SSCF7_PLUGIN_FILE, array( $this, 'activate' ) );
	}

	/**
	 * Initialize the plugin after all plugins have loaded.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'plugin_action_links_' . SSCF7_PLUGIN_BASENAME, array( $this, 'action_links' ) );
		SSCF7_Settings::init();

		if ( ! class_exists( 'WPCF7' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_cf7_notice' ) );
			return;
		}

		SSCF7_Form::init();

		/**
		 * Fires after Supple Spam Shield for CF7 is fully loaded.
		 *
		 * Use this hook to extend the plugin with custom checks or integrations.
		 *
		 * @since 1.0.0
		 */
		do_action( 'sscf7_loaded' );
	}

	/**
	 * Plugin activation.
	 *
	 * @return void
	 */
	public function activate() {
		self::maybe_migrate_from_cf7as();

		$defaults = SSCF7_Settings::get_defaults();
		if ( false === get_option( 'sscf7_options' ) ) {
			add_option( 'sscf7_options', $defaults );
		}
	}

	/**
	 * Migrate options from the old cf7as_ prefix if they exist.
	 *
	 * @return void
	 */
	private static function maybe_migrate_from_cf7as() {
		$old_options = get_option( 'cf7as_options' );
		if ( false === $old_options ) {
			return;
		}

		// Migrate settings.
		if ( false === get_option( 'sscf7_options' ) ) {
			add_option( 'sscf7_options', $old_options );
		}

		// Migrate spam log.
		$old_log = get_option( 'cf7as_spam_log' );
		if ( false !== $old_log && false === get_option( 'sscf7_spam_log' ) ) {
			add_option( 'sscf7_spam_log', $old_log, '', false );
		}

		// Clean up old options.
		delete_option( 'cf7as_options' );
		delete_option( 'cf7as_spam_log' );

		// Clean up old rate-limiting transients.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration cleanup.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'%cf7as_rate_%',
				'%_transient_cf7as_rate_%'
			)
		);
	}

	/**
	 * Check if CF7 is active after a plugin is activated.
	 *
	 * @param string $plugin Activated plugin basename.
	 * @return void
	 */
	public function check_dependency( $plugin ) {
		if ( SSCF7_PLUGIN_BASENAME === $plugin && ! class_exists( 'WPCF7' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_cf7_notice' ) );
		}
	}

	/**
	 * Show admin notice if CF7 is not active.
	 *
	 * @return void
	 */
	public function missing_cf7_notice() {
		?>
		<div class="notice notice-error">
			<p>
				<?php
				printf(
					/* translators: %s: Contact Form 7 plugin name. */
					esc_html__( '%s requires Contact Form 7 to be installed and activated.', 'supple-spam-shield-cf7' ),
					'<strong>Supple Spam Shield for CF7</strong>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Add settings link to plugins page.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=supple-spam-shield-cf7' ) ),
			esc_html__( 'Settings', 'supple-spam-shield-cf7' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}
}

SSCF7_Plugin::instance();
