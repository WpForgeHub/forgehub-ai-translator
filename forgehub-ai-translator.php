<?php
/**
 * Plugin Name:       ForgeHub AI Content Translator
 * Plugin URI:        https://wpforgehub.com/product/ai-translator/
 * Description:       BYOK AI content translator. Translate posts and pages into any language as new drafts while preserving HTML markup, plus Pro bulk translation queue, auto-translate on publish, and Brand Glossary.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-ai-translator
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_AIT_VERSION', '1.0.0' );
define( 'WPFH_AIT_FILE', __FILE__ );
define( 'WPFH_AIT_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_AIT_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_ait_fs' ) ) {
	function wpfh_ait_fs() {
		global $wpfh_ait_fs;

		if ( ! isset( $wpfh_ait_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_ait_fs_config',
				array(
					'id'         => get_option( 'wpfh_ait_fs_id', '46583' ),
					'public_key' => get_option( 'wpfh_ait_fs_public_key', 'pk_25d3449da7bf68d4dc0c49484c60a' ),
				)
			);
			$force_pro = defined( 'WPFH_AIT_FORCE_PRO' ) && WPFH_AIT_FORCE_PRO;
			$fs_path   = WPFH_AIT_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_ait_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-ai-translator',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-ai-translator',
							'first-path' => 'options-general.php?page=forgehub-ai-translator',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_ait_fs->add_action( 'after_uninstall', 'wpfh_ait_uninstall_cleanup' );
			} else {
				$wpfh_ait_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-ai-translator', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-ai-translator', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/ai-translator/#pricing';
					}
				};
			}
		}

		return $wpfh_ait_fs;
	}

	wpfh_ait_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_ait_uninstall_cleanup() {
	delete_option( 'wpfh_ait_settings' );
	delete_option( 'wpfh_ait_glossary' );
	delete_option( 'wpfh_ait_auto_log' );
	delete_option( 'wpfh_ait_review_nudge' );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_ait_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/ai-translator/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_ait_fs' ) ) {
		$url = wpfh_ait_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_ait_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_AIT_PATH . 'includes/pro/class-wpfh-ait-pro.php' )
		&& function_exists( 'wpfh_ait_fs' )
		&& wpfh_ait_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_AI_Translator {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AI_Translator|null
	 */
	private static $instance = null;

	/**
	 * Review nudge instance.
	 *
	 * @var WPFH_Review_Nudge|null
	 */
	private $review_nudge = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AI_Translator
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_AIT_FILE ), array( $this, 'action_links' ) );
		register_activation_hook( WPFH_AIT_FILE, array( $this, 'on_activate' ) );
	}

	/**
	 * Initialize default options on first activation.
	 *
	 * @return void
	 */
	public function on_activate() {
		require_once WPFH_AIT_PATH . 'includes/class-wpfh-ait-settings.php';
		if ( false === get_option( WPFH_AIT_Settings::OPTION_NAME, false ) ) {
			add_option( WPFH_AIT_Settings::OPTION_NAME, WPFH_AIT_Settings::get_defaults() );
		}
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_AIT_PATH . 'includes/class-wpfh-review-nudge.php';
		require_once WPFH_AIT_PATH . 'includes/class-wpfh-ait-settings.php';
		require_once WPFH_AIT_PATH . 'includes/class-wpfh-ait-ai.php';
		require_once WPFH_AIT_PATH . 'includes/class-wpfh-ait-admin.php';

		$this->review_nudge = new WPFH_Review_Nudge(
			array(
				'plugin_slug'   => 'forgehub-ai-translator',
				'plugin_name'   => 'ForgeHub AI Content Translator',
				'option_prefix' => 'wpfh_ait',
				'github_url'    => 'https://github.com/WpForgeHub/forgehub-ai-translator',
				'min_actions'   => 5,
				'min_days'      => 7,
				'trigger_mode'  => 'or',
				'screens'       => array( 'settings_page_forgehub-ai-translator', 'post', 'page' ),
			)
		);
		$this->review_nudge->register();

		WPFH_AIT_Admin::get_instance();

		// <wpfh-pro-only>
		if ( wpfh_ait_is_pro() ) {
			$pro_file = WPFH_AIT_PATH . 'includes/pro/class-wpfh-ait-pro.php';
			if ( file_exists( $pro_file ) ) {
				require_once $pro_file;
				WPFH_AIT_Pro::get_instance();
			}
		}
		// </wpfh-pro-only>
	}

	/**
	 * Return review nudge instance.
	 *
	 * @return WPFH_Review_Nudge|null
	 */
	public function get_review_nudge() {
		return $this->review_nudge;
	}

	/**
	 * Add Settings and calm Priority Support & Pro links to the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url = admin_url( 'options-general.php?page=forgehub-ai-translator' );
		$custom_links = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-ai-translator' ) . '</a>',
		);

		if ( ! wpfh_ait_is_pro() ) {
			$custom_links[] = '<a href="' . esc_url( wpfh_ait_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Priority Support & Pro', 'forgehub-ai-translator' ) . '</a>';
		}

		return array_merge( $custom_links, $links );
	}
}

WPFH_AI_Translator::get_instance();
