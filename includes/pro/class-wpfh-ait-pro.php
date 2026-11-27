<?php
/**
 * Pro Module for ForgeHub AI Content Translator.
 *
 * Provides:
 * 1. Bulk AJAX Translation Queue for blog posts, pages, and WooCommerce products.
 * 2. Automatic Translation Draft on Post Publish.
 * 3. Custom Brand Glossary (preserve brand terms or enforce exact translations).
 *
 * @package ForgeHub_AI_Translator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIT_Pro
 */
class WPFH_AIT_Pro {

	const GLOSSARY_OPTION = 'wpfh_ait_glossary';
	const LOG_OPTION      = 'wpfh_ait_auto_log';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AIT_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AIT_Pro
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
		add_filter( 'wpfh_ait_glossary_terms', array( $this, 'provide_glossary_terms' ), 10, 3 );
		add_action( 'wpfh_ait_settings_form_extra', array( $this, 'render_auto_translate_settings' ) );
		add_action( 'wpfh_ait_after_settings_form', array( $this, 'render_pro_workspace' ) );
		add_action( 'transition_post_status', array( $this, 'maybe_auto_translate_on_publish' ), 20, 3 );
		add_action( 'wpfh_ait_auto_translate_event', array( $this, 'run_scheduled_auto_translate' ), 10, 2 );

		add_action( 'wp_ajax_wpfh_ait_pro_get_queue', array( $this, 'ajax_get_bulk_queue' ) );
		add_action( 'wp_ajax_wpfh_ait_pro_process_item', array( $this, 'ajax_process_bulk_item' ) );
		add_action( 'wp_ajax_wpfh_ait_pro_save_glossary', array( $this, 'ajax_save_glossary' ) );
		add_action( 'wp_ajax_wpfh_ait_pro_delete_glossary', array( $this, 'ajax_delete_glossary' ) );
	}

	/**
	 * Return saved glossary rules.
	 *
	 * @return array
	 */
	public static function get_glossary() {
		$items = get_option( self::GLOSSARY_OPTION, array() );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * Inject Brand Glossary terms into the AI translation prompt.
	 *
	 * @param array   $glossary    Existing terms.
	 * @param string  $target_lang Target language.
	 * @param WP_Post $post        Source post.
	 * @return array
	 */
	public function provide_glossary_terms( $glossary, $target_lang, $post ) {
		unset( $target_lang, $post );
		return array_merge( $glossary, self::get_glossary() );
	}

	/**
	 * Render Auto-Translate on Publish settings inside the main settings form.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	public function render_auto_translate_settings( $settings ) {
		$languages = WPFH_AIT_Settings::get_languages();
		$selected  = ! empty( $settings['auto_target_langs'] ) ? (array) $settings['auto_target_langs'] : array();
		$auto_pts  = ! empty( $settings['auto_post_types'] ) ? (array) $settings['auto_post_types'] : array( 'post' );
		?>
		<h2><?php esc_html_e( '3. Pro Automation: Auto-Translate Draft on Publish', 'forgehub-ai-translator' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable Auto-Translate', 'forgehub-ai-translator' ); ?></th>
				<td>
					<label class="wpfh-ait-check">
						<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[auto_translate_on_pub]" value="1" <?php checked( ! empty( $settings['auto_translate_on_pub'] ), true ); ?> />
						<?php esc_html_e( 'Automatically queue translated draft(s) when a new post is published', 'forgehub-ai-translator' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-Translate Languages', 'forgehub-ai-translator' ); ?></th>
				<td>
					<div class="wpfh-ait-lang-grid">
						<?php foreach ( $languages as $lang_key => $lang_label ) : ?>
							<label class="wpfh-ait-check-inline">
								<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[auto_target_langs][]" value="<?php echo esc_attr( $lang_key ); ?>" <?php checked( in_array( $lang_key, $selected, true ), true ); ?> />
								<?php echo esc_html( $lang_label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Auto-Translate Post Types', 'forgehub-ai-translator' ); ?></th>
				<td>
					<label class="wpfh-ait-check-inline">
						<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[auto_post_types][]" value="post" <?php checked( in_array( 'post', $auto_pts, true ), true ); ?> />
						<?php esc_html_e( 'Posts', 'forgehub-ai-translator' ); ?>
					</label>
					<label class="wpfh-ait-check-inline">
						<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[auto_post_types][]" value="page" <?php checked( in_array( 'page', $auto_pts, true ), true ); ?> />
						<?php esc_html_e( 'Pages', 'forgehub-ai-translator' ); ?>
					</label>
					<?php if ( post_type_exists( 'product' ) ) : ?>
						<label class="wpfh-ait-check-inline">
							<input type="checkbox" name="<?php echo esc_attr( WPFH_AIT_Settings::OPTION_NAME ); ?>[auto_post_types][]" value="product" <?php checked( in_array( 'product', $auto_pts, true ), true ); ?> />
							<?php esc_html_e( 'WooCommerce Products', 'forgehub-ai-translator' ); ?>
						</label>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render Pro Bulk Translation Queue & Brand Glossary workspace cards.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	public function render_pro_workspace( $settings ) {
		$languages = WPFH_AIT_Settings::get_languages();
		$glossary  = self::get_glossary();
		$has_woo   = post_type_exists( 'product' );
		?>
		<div class="wpfh-ait-card" id="wpfh-ait-bulk-workspace">
			<h2><?php esc_html_e( 'Pro Bulk Translation AJAX Queue (Posts, Pages & WooCommerce Products)', 'forgehub-ai-translator' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Translate your catalog safely one item per AJAX request with live progress tracking and duplicate protection.', 'forgehub-ai-translator' ); ?>
			</p>
			<div class="wpfh-ait-bulk-controls">
				<div>
					<label for="wpfh-ait-bulk-post-type"><strong><?php esc_html_e( 'Content Type', 'forgehub-ai-translator' ); ?></strong></label>
					<select id="wpfh-ait-bulk-post-type">
						<option value="post"><?php esc_html_e( 'Blog Posts', 'forgehub-ai-translator' ); ?></option>
						<option value="page"><?php esc_html_e( 'Pages', 'forgehub-ai-translator' ); ?></option>
						<?php if ( $has_woo ) : ?>
							<option value="product"><?php esc_html_e( 'WooCommerce Products', 'forgehub-ai-translator' ); ?></option>
						<?php endif; ?>
					</select>
				</div>
				<div>
					<label for="wpfh-ait-bulk-lang"><strong><?php esc_html_e( 'Target Language', 'forgehub-ai-translator' ); ?></strong></label>
					<select id="wpfh-ait-bulk-lang">
						<?php foreach ( $languages as $lang_key => $lang_label ) : ?>
							<option value="<?php echo esc_attr( $lang_key ); ?>" <?php selected( $settings['default_target_lang'], $lang_key ); ?>>
								<?php echo esc_html( $lang_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="wpfh-ait-bulk-check">
					<label>
						<input type="checkbox" id="wpfh-ait-bulk-skip" value="1" checked="checked" />
						<?php esc_html_e( 'Skip items already translated into this language', 'forgehub-ai-translator' ); ?>
					</label>
				</div>
				<div class="wpfh-ait-bulk-actions">
					<button type="button" id="wpfh-ait-bulk-start" class="button button-primary">
						<?php esc_html_e( 'Start Bulk Translation', 'forgehub-ai-translator' ); ?>
					</button>
					<button type="button" id="wpfh-ait-bulk-stop" class="button button-secondary" disabled="disabled">
						<?php esc_html_e( 'Stop Queue', 'forgehub-ai-translator' ); ?>
					</button>
				</div>
			</div>

			<div class="wpfh-ait-progress-wrap" id="wpfh-ait-bulk-progress-wrap" style="display:none;">
				<div class="wpfh-ait-progress-bar"><div id="wpfh-ait-bulk-progress-fill" style="width:0%;"></div></div>
				<p id="wpfh-ait-bulk-status"></p>
				<ul id="wpfh-ait-bulk-log" class="wpfh-ait-log"></ul>
			</div>
		</div>

		<div class="wpfh-ait-card" id="wpfh-ait-glossary-workspace">
			<h2><?php esc_html_e( 'Pro Brand Glossary (Protected Terms & Fixed Translations)', 'forgehub-ai-translator' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Keep product names, trademarks, or domain terminology consistent across every single and bulk AI translation.', 'forgehub-ai-translator' ); ?>
			</p>
			<div class="wpfh-ait-glossary-form">
				<input type="text" id="wpfh-ait-gloss-source" placeholder="<?php esc_attr_e( 'Source term (e.g. Acme Cloud)', 'forgehub-ai-translator' ); ?>" />
				<select id="wpfh-ait-gloss-mode">
					<option value="preserve"><?php esc_html_e( 'Do Not Translate (Keep Verbatim)', 'forgehub-ai-translator' ); ?></option>
					<option value="replace"><?php esc_html_e( 'Always Translate As...', 'forgehub-ai-translator' ); ?></option>
				</select>
				<input type="text" id="wpfh-ait-gloss-target" placeholder="<?php esc_attr_e( 'Target term (if replacing)', 'forgehub-ai-translator' ); ?>" />
				<button type="button" id="wpfh-ait-gloss-add" class="button button-primary">
					<?php esc_html_e( 'Add Glossary Rule', 'forgehub-ai-translator' ); ?>
				</button>
			</div>

			<table class="widefat striped wpfh-ait-glossary-table" id="wpfh-ait-glossary-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Source Term', 'forgehub-ai-translator' ); ?></th>
						<th><?php esc_html_e( 'Rule', 'forgehub-ai-translator' ); ?></th>
						<th><?php esc_html_e( 'Target Replacement', 'forgehub-ai-translator' ); ?></th>
						<th><?php esc_html_e( 'Action', 'forgehub-ai-translator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $glossary ) ) : ?>
						<tr class="wpfh-ait-empty-row">
							<td colspan="4"><?php esc_html_e( 'No Brand Glossary rules defined yet.', 'forgehub-ai-translator' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $glossary as $idx => $rule ) : ?>
							<tr data-index="<?php echo esc_attr( (string) $idx ); ?>">
								<td><strong><?php echo esc_html( $rule['source'] ); ?></strong></td>
								<td><?php echo 'replace' === $rule['mode'] ? esc_html__( 'Fixed Translation', 'forgehub-ai-translator' ) : esc_html__( 'Do Not Translate', 'forgehub-ai-translator' ); ?></td>
								<td><?php echo 'replace' === $rule['mode'] ? esc_html( $rule['target'] ) : '&mdash;'; ?></td>
								<td>
									<button type="button" class="button button-small wpfh-ait-gloss-del" data-index="<?php echo esc_attr( (string) $idx ); ?>">
										<?php esc_html_e( 'Remove', 'forgehub-ai-translator' ); ?>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Schedule automatic translation draft when a new post is published.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Previous post status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public function maybe_auto_translate_on_publish( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof WP_Post ) {
			return;
		}
		if ( get_post_meta( $post->ID, '_wpfh_ait_source_post_id', true ) ) {
			return;
		}

		$settings = WPFH_AIT_Settings::get_all();
		if ( empty( $settings['auto_translate_on_pub'] ) || empty( $settings['api_key'] ) ) {
			return;
		}

		$allowed_pts = ! empty( $settings['auto_post_types'] ) ? (array) $settings['auto_post_types'] : array( 'post' );
		if ( ! in_array( $post->post_type, $allowed_pts, true ) ) {
			return;
		}

		$langs = ! empty( $settings['auto_target_langs'] ) ? (array) $settings['auto_target_langs'] : array();
		foreach ( $langs as $lang ) {
			$lang = trim( sanitize_text_field( $lang ) );
			if ( '' === $lang ) {
				continue;
			}
			if ( ! wp_next_scheduled( 'wpfh_ait_auto_translate_event', array( (int) $post->ID, $lang ) ) ) {
				wp_schedule_single_event( time() + 10, 'wpfh_ait_auto_translate_event', array( (int) $post->ID, $lang ) );
			}
		}
	}

	/**
	 * Execute scheduled auto-translation draft creation.
	 *
	 * @param int    $post_id     Source post ID.
	 * @param string $target_lang Target language.
	 * @return void
	 */
	public function run_scheduled_auto_translate( $post_id, $target_lang ) {
		$result = WPFH_AIT_AI::translate_post_to_draft( absint( $post_id ), sanitize_text_field( $target_lang ) );
		$log    = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'      => current_time( 'mysql' ),
				'source_id' => (int) $post_id,
				'lang'      => $target_lang,
				'status'    => is_wp_error( $result ) ? 'error' : 'ok',
				'message'   => is_wp_error( $result ) ? $result->get_error_message() : sprintf( 'Draft #%d created', (int) $result['draft_id'] ),
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, 50 ), false );
	}

	/**
	 * AJAX handler: Return eligible post IDs for bulk translation.
	 *
	 * @return void
	 */
	public function ajax_get_bulk_queue() {
		check_ajax_referer( 'wpfh_ait_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-translator' ) ), 403 );
		}

		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'post';
		$lang      = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : 'Spanish';
		$skip      = ! empty( $_POST['skip_existing'] );

		if ( ! in_array( $post_type, array( 'post', 'page', 'product' ), true ) ) {
			$post_type = 'post';
		}

		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$already_translated = array();
		if ( $skip ) {
			$translated_posts = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'draft', 'publish', 'pending' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'     => array(
						array(
							'key'   => '_wpfh_ait_target_lang',
							'value' => $lang,
						),
					),
				)
			);
			foreach ( $translated_posts as $tid ) {
				$src = (int) get_post_meta( $tid, '_wpfh_ait_source_post_id', true );
				if ( $src > 0 ) {
					$already_translated[ $src ] = true;
				}
			}
		}

		$queue = array();
		foreach ( $posts as $pid ) {
			if ( get_post_meta( $pid, '_wpfh_ait_source_post_id', true ) ) {
				continue;
			}
			if ( $skip && isset( $already_translated[ $pid ] ) ) {
				continue;
			}
			$queue[] = array(
				'id'    => (int) $pid,
				'title' => get_the_title( $pid ),
			);
		}

		wp_send_json_success(
			array(
				'items' => $queue,
				'total' => count( $queue ),
			)
		);
	}

	/**
	 * AJAX handler: Translate a single item from the bulk queue.
	 *
	 * @return void
	 */
	public function ajax_process_bulk_item() {
		check_ajax_referer( 'wpfh_ait_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-translator' ) ), 403 );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$lang    = isset( $_POST['target_lang'] ) ? sanitize_text_field( wp_unslash( $_POST['target_lang'] ) ) : 'Spanish';

		$result = WPFH_AIT_AI::translate_post_to_draft( $post_id, $lang );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler: Add a Brand Glossary rule.
	 *
	 * @return void
	 */
	public function ajax_save_glossary() {
		check_ajax_referer( 'wpfh_ait_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-translator' ) ), 403 );
		}

		$source = isset( $_POST['source'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['source'] ) ) ) : '';
		$mode   = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'preserve';
		$target = isset( $_POST['target'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['target'] ) ) ) : '';

		if ( '' === $source ) {
			wp_send_json_error( array( 'message' => __( 'Source term is required.', 'forgehub-ai-translator' ) ) );
		}
		if ( 'replace' === $mode && '' === $target ) {
			wp_send_json_error( array( 'message' => __( 'Target replacement is required for Fixed Translation rules.', 'forgehub-ai-translator' ) ) );
		}
		if ( ! in_array( $mode, array( 'preserve', 'replace' ), true ) ) {
			$mode = 'preserve';
		}

		$glossary   = self::get_glossary();
		$glossary[] = array(
			'source' => $source,
			'mode'   => $mode,
			'target' => 'replace' === $mode ? $target : '',
		);
		update_option( self::GLOSSARY_OPTION, array_values( $glossary ), false );

		wp_send_json_success( array( 'glossary' => array_values( $glossary ) ) );
	}

	/**
	 * AJAX handler: Delete a Brand Glossary rule by index.
	 *
	 * @return void
	 */
	public function ajax_delete_glossary() {
		check_ajax_referer( 'wpfh_ait_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-ai-translator' ) ), 403 );
		}

		$index    = isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : -1;
		$glossary = self::get_glossary();

		if ( isset( $glossary[ $index ] ) ) {
			unset( $glossary[ $index ] );
			$glossary = array_values( $glossary );
			update_option( self::GLOSSARY_OPTION, $glossary, false );
		}

		wp_send_json_success( array( 'glossary' => $glossary ) );
	}
}
