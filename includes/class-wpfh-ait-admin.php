<?php
/**
 * Admin Settings Page, Post Editor Metabox, and AJAX Handlers for ForgeHub AI Content Translator.
 *
 * @package ForgeHub_AI_Translator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIT_Admin
 */
class WPFH_AIT_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AIT_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AIT_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'wp_ajax_wpfh_ait_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_wpfh_ait_translate_single', array( $this, 'ajax_translate_single' ) );
	}

	/**
	 * Register Settings submenu page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'ForgeHub AI Content Translator', 'forgehub-ai-translator' ),
			__( 'AI Content Translator', 'forgehub-ai-translator' ),
			'manage_options',
			'forgehub-ai-translator',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register WordPress settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_ait_settings_group',
			WPFH_AIT_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_AIT_Settings', 'sanitize' ),
				'default'           => WPFH_AIT_Settings::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS with filemtime() cache busting.
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$allowed_hooks = array( 'settings_page_forgehub-ai-translator', 'post.php', 'post-new.php' );
		if ( ! in_array( $hook, $allowed_hooks, true ) ) {
			return;
		}

		$css_path = WPFH_AIT_PATH . 'assets/css/admin.css';
		$js_path  = WPFH_AIT_PATH . 'assets/js/admin.js';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_AIT_VERSION;
		$js_ver   = file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_AIT_VERSION;

		wp_enqueue_style( 'wpfh-ait-admin', WPFH_AIT_URL . 'assets/css/admin.css', array(), $css_ver );
		wp_enqueue_script( 'wpfh-ait-admin', WPFH_AIT_URL . 'assets/js/admin.js', array( 'jquery' ), $js_ver, true );

		wp_localize_script(
			'wpfh-ait-admin',
			'wpfhAitData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'wpfh_ait_ajax_nonce' ),
				'providers' => WPFH_AIT_Settings::get_providers(),
				'isPro'     => wpfh_ait_is_pro(),
				'i18n'      => array(
					'testing'      => __( 'Testing API connection...', 'forgehub-ai-translator' ),
					'translating'  => __( 'Translating content and creating draft...', 'forgehub-ai-translator' ),
					'editDraft'    => __( 'Open Translated Draft', 'forgehub-ai-translator' ),
					'bulkStarting' => __( 'Loading items for bulk translation...', 'forgehub-ai-translator' ),
					'bulkStopped'  => __( 'Bulk translation stopped by user.', 'forgehub-ai-translator' ),
					'bulkDone'     => __( 'Bulk translation queue completed.', 'forgehub-ai-translator' ),
					'errorGeneric' => __( 'An unexpected error occurred.', 'forgehub-ai-translator' ),
				),
			)
		);
	}

	/**
	 * Register editor metabox for enabled post types.
	 *
	 * @return void
	 */
	public function register_metabox() {
		$settings   = WPFH_AIT_Settings::get_all();
		$post_types = ! empty( $settings['post_types'] ) ? (array) $settings['post_types'] : array( 'post', 'page' );

		foreach ( $post_types as $pt ) {
			add_meta_box(
				'wpfh-ait-metabox',
				__( 'ForgeHub AI Content Translator (BYOK)', 'forgehub-ai-translator' ),
				array( $this, 'render_metabox' ),
				$pt,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render the post editor translation metabox.
	 *
	 * @param WP_Post $post Current post object.
	 * @return void
	 */
	public function render_metabox( $post ) {
		$settings  = WPFH_AIT_Settings::get_all();
		$languages = WPFH_AIT_Settings::get_languages();
		$has_key   = ! empty( $settings['api_key'] );

		$source_id = (int) get_post_meta( $post->ID, '_wpfh_ait_source_post_id', true );
		$lang_meta = (string) get_post_meta( $post->ID, '_wpfh_ait_target_lang', true );
		?>
		<div class="wpfh-ait-metabox">
			<?php if ( $source_id > 0 ) : ?>
				<p class="wpfh-ait-badge-info">
					<?php
					/* translators: 1: Target language, 2: Source post ID */
					echo esc_html( sprintf( __( 'Translated draft (%1$s) from Post #%2$d.', 'forgehub-ai-translator' ), $lang_meta, $source_id ) );
					?>
				</p>
			<?php endif; ?>

			<?php if ( ! $has_key ) : ?>
				<p class="wpfh-ait-notice-warn">
					<?php esc_html_e( 'Add your BYOK API key first in Settings > AI Content Translator.', 'forgehub-ai-translator' ); ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=forgehub-ai-translator' ) ); ?>">
						<?php esc_html_e( 'Configure API Key', 'forgehub-ai-translator' ); ?>
					</a>
				</p>
			<?php endif; ?>

			<p>
				<label for="wpfh-ait-target-lang"><strong><?php esc_html_e( 'Target Language', 'forgehub-ai-translator' ); ?></strong></label>
				<select id="wpfh-ait-target-lang" class="widefat">
					<?php foreach ( $languages as $lang_key => $lang_label ) : ?>
						<option value="<?php echo esc_attr( $lang_key ); ?>" <?php selected( $settings['default_target_lang'], $lang_key ); ?>>
							<?php echo esc_html( $lang_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label for="wpfh-ait-custom-lang"><?php esc_html_e( 'Or Custom Language (Optional)', 'forgehub-ai-translator' ); ?></label>
				<input type="text" id="wpfh-ait-custom-lang" class="widefat" placeholder="<?php esc_attr_e( 'e.g. Brazilian Portuguese', 'forgehub-ai-translator' ); ?>" />
			</p>

			<p>
				<button type="button" id="wpfh-ait-translate-btn" class="button button-primary widefat" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
					<?php esc_html_e( 'Translate & Create Draft', 'forgehub-ai-translator' ); ?>
				</button>
			</p>

			<div id="wpfh-ait-metabox-result" class="wpfh-ait-result" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * Render the Settings admin page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = WPFH_AIT_Settings::get_all();
		$providers = WPFH_AIT_Settings::get_providers();
		$languages = WPFH_AIT_Settings::get_languages();
		$is_pro    = wpfh_ait_is_pro();
		$has_key   = ! empty( $settings['api_key'] );
		?>
		<div class="wrap wpfh-ait-wrap">
			<div class="wpfh-ait-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub AI Content Translator', 'forgehub-ai-translator' ); ?></h1>
					<p class="wpfh-ait-subtitle">
						<?php esc_html_e( 'Translate posts and pages into any language as new drafts while preserving HTML tags, Gutenberg blocks, and shortcodes via your own AI API key (BYOK).', 'forgehub-ai-translator' ); ?>
					</p>
				</div>
				<span class="wpfh-ait-edition-pill <?php echo $is_pro ? 'is-pro' : 'is-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-ai-translator' ) : esc_html__( 'Free Edition', 'forgehub-ai-translator' ); ?>
				</span>
			</div>

			<form method="post" action="options.php" class="wpfh-ait-card">
				<?php settings_fields( 'wpfh_ait_settings_group' ); ?>
				<input type="hidden" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[keep_existing_key]" value="1" />

				<h2><?php esc_html_e( '1. BYOK AI Provider & Model Settings', 'forgehub-ai-translator' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wpfh-ait-provider"><?php esc_html_e( 'AI Provider', 'forgehub-ai-translator' ); ?></label></th>
						<td>
							<select id="wpfh-ait-provider" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[provider]" class="regular-text">
								<?php foreach ( $providers as $key => $info ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['provider'], $key ); ?>>
										<?php echo esc_html( $info['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-ait-api-key"><?php esc_html_e( 'API Key (BYOK)', 'forgehub-ai-translator' ); ?></label></th>
						<td>
							<input type="password" id="wpfh-ait-api-key" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[api_key]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( 'Saved (leave blank to keep current key)', 'forgehub-ai-translator' ) : esc_attr__( 'sk-... / AIza... / sk-ant-...', 'forgehub-ai-translator' ); ?>" />
							<button type="button" id="wpfh-ait-test-btn" class="button button-secondary">
								<?php esc_html_e( 'Test API Connection', 'forgehub-ai-translator' ); ?>
							</button>
							<span id="wpfh-ait-test-status" class="wpfh-ait-inline-status" aria-live="polite"></span>
							<p class="description">
								<?php esc_html_e( 'Stored locally in your database and sent directly to your chosen provider. Zero third-party proxy.', 'forgehub-ai-translator' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-ait-model"><?php esc_html_e( 'Preset Model', 'forgehub-ai-translator' ); ?></label></th>
						<td>
							<select id="wpfh-ait-model" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[model]" class="regular-text">
								<?php
								$cur_models = isset( $providers[ $settings['provider'] ]['models'] ) ? $providers[ $settings['provider'] ]['models'] : array( 'gpt-4o-mini' );
								foreach ( $cur_models as $m ) :
									?>
									<option value="<?php echo esc_attr( $m ); ?>" <?php selected( $settings['model'], $m ); ?>>
										<?php echo esc_html( $m ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-ait-custom-model"><?php esc_html_e( 'Custom Model Override', 'forgehub-ai-translator' ); ?></label></th>
						<td>
							<input type="text" id="wpfh-ait-custom-model" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[custom_model]" value="<?php echo esc_attr( $settings['custom_model'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Optional: enter any model ID (e.g. gpt-4.1-mini)', 'forgehub-ai-translator' ); ?>" />
						</td>
					</tr>
					<tr class="wpfh-ait-custom-ep-row" <?php echo 'custom' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
						<th scope="row"><label for="wpfh-ait-custom-endpoint"><?php esc_html_e( 'Custom Endpoint URL', 'forgehub-ai-translator' ); ?></label></th>
						<td>
							<input type="url" id="wpfh-ait-custom-endpoint" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[custom_endpoint]" value="<?php echo esc_attr( $settings['custom_endpoint'] ); ?>" class="regular-text" placeholder="https://openrouter.ai/api/v1/chat/completions" />
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( '2. Translation Behavior & HTML Protection', 'forgehub-ai-translator' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wpfh-ait-default-lang"><?php esc_html_e( 'Default Target Language', 'forgehub-ai-translator' ); ?></label></th>
						<td>
							<select id="wpfh-ait-default-lang" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[default_target_lang]" class="regular-text">
								<?php foreach ( $languages as $lang_key => $lang_label ) : ?>
									<option value="<?php echo esc_attr( $lang_key ); ?>" <?php selected( $settings['default_target_lang'], $lang_key ); ?>>
										<?php echo esc_html( $lang_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpfh-ait-tone"><?php esc_html_e( 'Translation Tone', 'forgehub-ai-translator' ); ?></label></th>
						<td>
							<select id="wpfh-ait-tone" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[tone]" class="regular-text">
								<option value="natural" <?php selected( $settings['tone'], 'natural' ); ?>><?php esc_html_e( 'Natural & Fluent', 'forgehub-ai-translator' ); ?></option>
								<option value="formal" <?php selected( $settings['tone'], 'formal' ); ?>><?php esc_html_e( 'Formal / Professional', 'forgehub-ai-translator' ); ?></option>
								<option value="casual" <?php selected( $settings['tone'], 'casual' ); ?>><?php esc_html_e( 'Casual & Friendly', 'forgehub-ai-translator' ); ?></option>
								<option value="technical" <?php selected( $settings['tone'], 'technical' ); ?>><?php esc_html_e( 'Technical / Precise', 'forgehub-ai-translator' ); ?></option>
								<option value="marketing" <?php selected( $settings['tone'], 'marketing' ); ?>><?php esc_html_e( 'Marketing / Persuasive', 'forgehub-ai-translator' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Draft Options', 'forgehub-ai-translator' ); ?></th>
						<td>
							<label class="wpfh-ait-check">
								<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[preserve_shortcodes]" value="1" <?php checked( $settings['preserve_shortcodes'], 1 ); ?> />
								<?php esc_html_e( 'Protect WordPress shortcodes ([...]) from modification during translation', 'forgehub-ai-translator' ); ?>
							</label>
							<label class="wpfh-ait-check">
								<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[copy_featured_image]" value="1" <?php checked( $settings['copy_featured_image'], 1 ); ?> />
								<?php esc_html_e( 'Copy featured image to translated draft', 'forgehub-ai-translator' ); ?>
							</label>
							<label class="wpfh-ait-check">
								<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[copy_taxonomies]" value="1" <?php checked( $settings['copy_taxonomies'], 1 ); ?> />
								<?php esc_html_e( 'Copy categories and tags to translated draft', 'forgehub-ai-translator' ); ?>
							</label>
							<label class="wpfh-ait-check">
								<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[append_lang_to_title]" value="1" <?php checked( $settings['append_lang_to_title'], 1 ); ?> />
								<?php esc_html_e( 'Prefix translated draft title with [Language]', 'forgehub-ai-translator' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php
				/**
				 * Allow Pro module to render additional settings fields inside the main settings form.
				 *
				 * @param array $settings Current plugin settings.
				 */
				do_action( 'wpfh_ait_settings_form_extra', $settings );
				?>

				<?php submit_button( __( 'Save Settings', 'forgehub-ai-translator' ) ); ?>
			</form>

			<?php
			/**
			 * Allow Pro module to render Bulk Translation Queue & Brand Glossary workspace panels.
			 *
			 * @param array $settings Current plugin settings.
			 */
			do_action( 'wpfh_ait_after_settings_form', $settings );
			?>

			<?php if ( ! $is_pro ) : ?>
				<div class="wpfh-ait-footer-note">
					<?php esc_html_e( 'Need bulk AJAX translation for all posts & WooCommerce products, automatic translation drafts on publish, a custom Brand Glossary, or priority support?', 'forgehub-ai-translator' ); ?>
					<a href="<?php echo esc_url( wpfh_ait_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Explore Optional Pro & Priority Support', 'forgehub-ai-translator' ); ?> &rarr;
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AJAX handler: Test API connection.
	 *
	 * @return void
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'wpfh_ait_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-translator' ) ), 403 );
		}

		$override = array();
		if ( isset( $_POST['provider'] ) ) {
			$override['provider'] = sanitize_key( wp_unslash( $_POST['provider'] ) );
		}
		if ( isset( $_POST['api_key'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) ) {
			$override['api_key'] = trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) );
		}
		if ( isset( $_POST['model'] ) ) {
			$override['model'] = sanitize_text_field( wp_unslash( $_POST['model'] ) );
		}
		if ( isset( $_POST['custom_model'] ) ) {
			$override['custom_model'] = sanitize_text_field( wp_unslash( $_POST['custom_model'] ) );
		}
		if ( isset( $_POST['custom_endpoint'] ) ) {
			$override['custom_endpoint'] = esc_url_raw( wp_unslash( $_POST['custom_endpoint'] ) );
		}

		$result = WPFH_AIT_AI::test_connection( $override );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				/* translators: 1: AI provider name, 2: Model ID */
				'message' => sprintf( __( 'Connected to %1$s (%2$s).', 'forgehub-ai-translator' ), strtoupper( $result['provider'] ), $result['model'] ),
			)
		);
	}

	/**
	 * AJAX handler: Translate a single post into a new draft from the editor metabox.
	 *
	 * @return void
	 */
	public function ajax_translate_single() {
		check_ajax_referer( 'wpfh_ait_ajax_nonce', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied or invalid post.', 'forgehub-ai-translator' ) ), 403 );
		}

		$target_lang = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : '';
		$result      = WPFH_AIT_AI::translate_post_to_draft( $post_id, $target_lang );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}
}
