<?php
/**
 * Settings helper for ForgeHub AI Content Translator.
 *
 * @package ForgeHub_AI_Translator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIT_Settings
 */
class WPFH_AIT_Settings {

	const OPTION_NAME = 'wpfh_ait_settings';

	/**
	 * Supported AI providers and preset models.
	 *
	 * @return array
	 */
	public static function get_providers() {
		return array(
			'openai'    => array(
				'label'         => 'OpenAI (GPT-4o)',
				'default_model' => 'gpt-4o-mini',
				'models'        => array( 'gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini', 'gpt-4.1' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'endpoint'      => 'https://api.openai.com/v1/chat/completions',
			),
			'anthropic' => array(
				'label'         => 'Anthropic Claude',
				'default_model' => 'claude-3-5-haiku-latest',
				'models'        => array( 'claude-3-5-haiku-latest', 'claude-3-5-sonnet-latest', 'claude-sonnet-4-20250514' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'endpoint'      => 'https://api.anthropic.com/v1/messages',
			),
			'gemini'    => array(
				'label'         => 'Google Gemini',
				'default_model' => 'gemini-2.5-flash',
				'models'        => array( 'gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-2.5-pro' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'endpoint'      => 'https://generativelanguage.googleapis.com/v1beta/models/',
			),
			'custom'    => array(
				'label'         => 'Custom OpenAI-Compatible (OpenRouter, DeepSeek, Ollama)',
				'default_model' => 'gpt-4o-mini',
				'models'        => array( 'gpt-4o-mini', 'deepseek-chat' ),
				'endpoint'      => '',
			),
		);
	}

	/**
	 * Supported target languages.
	 *
	 * @return array
	 */
	public static function get_languages() {
		return array(
			'English'    => __( 'English', 'forgehub-ai-translator' ),
			'Spanish'    => __( 'Spanish (Espanol)', 'forgehub-ai-translator' ),
			'French'     => __( 'French (Francais)', 'forgehub-ai-translator' ),
			'German'     => __( 'German (Deutsch)', 'forgehub-ai-translator' ),
			'Turkish'    => __( 'Turkish (Turkce)', 'forgehub-ai-translator' ),
			'Italian'    => __( 'Italian (Italiano)', 'forgehub-ai-translator' ),
			'Portuguese' => __( 'Portuguese (Portugues)', 'forgehub-ai-translator' ),
			'Dutch'      => __( 'Dutch (Nederlands)', 'forgehub-ai-translator' ),
			'Polish'     => __( 'Polish (Polski)', 'forgehub-ai-translator' ),
			'Japanese'   => __( 'Japanese', 'forgehub-ai-translator' ),
			'Korean'     => __( 'Korean', 'forgehub-ai-translator' ),
			'Chinese'    => __( 'Chinese (Simplified)', 'forgehub-ai-translator' ),
			'Arabic'     => __( 'Arabic', 'forgehub-ai-translator' ),
			'Russian'    => __( 'Russian', 'forgehub-ai-translator' ),
			'Hindi'      => __( 'Hindi', 'forgehub-ai-translator' ),
			'Swedish'    => __( 'Swedish (Svenska)', 'forgehub-ai-translator' ),
		);
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'provider'             => 'openai',
			'api_key'              => '',
			'model'                => 'gpt-4o-mini',
			'custom_model'         => '',
			'custom_endpoint'      => '',
			'default_target_lang'  => 'Spanish',
			'tone'                 => 'natural',
			'preserve_shortcodes'  => 1,
			'copy_featured_image'  => 1,
			'copy_taxonomies'      => 1,
			'append_lang_to_title' => 0,
			'post_types'           => array( 'post', 'page' ),
			'auto_translate_on_pub' => 0,
			'auto_target_langs'    => array( 'Spanish' ),
			'auto_post_types'      => array( 'post' ),
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Get active model ID (custom override wins over dropdown).
	 *
	 * @param array|null $settings Settings array.
	 * @return string
	 */
	public static function get_active_model( $settings = null ) {
		if ( null === $settings ) {
			$settings = self::get_all();
		}
		if ( ! empty( $settings['custom_model'] ) ) {
			return trim( (string) $settings['custom_model'] );
		}
		$providers = self::get_providers();
		$provider  = isset( $settings['provider'] ) ? $settings['provider'] : 'openai';
		if ( ! empty( $settings['model'] ) ) {
			return trim( (string) $settings['model'] );
		}
		return isset( $providers[ $provider ]['default_model'] ) ? $providers[ $provider ]['default_model'] : 'gpt-4o-mini';
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $raw Raw submitted input.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$defaults  = self::get_defaults();
		$existing  = self::get_all();
		$providers = self::get_providers();
		$raw       = is_array( $raw ) ? $raw : array();

		$provider = isset( $raw['provider'] ) ? sanitize_key( $raw['provider'] ) : $defaults['provider'];
		if ( ! isset( $providers[ $provider ] ) ) {
			$provider = 'openai';
		}

		$api_key = isset( $raw['api_key'] ) ? trim( sanitize_text_field( $raw['api_key'] ) ) : '';
		if ( '' === $api_key && ! empty( $raw['keep_existing_key'] ) && ! empty( $existing['api_key'] ) ) {
			$api_key = $existing['api_key'];
		}

		$model        = isset( $raw['model'] ) ? sanitize_text_field( $raw['model'] ) : $providers[ $provider ]['default_model'];
		$custom_model = isset( $raw['custom_model'] ) ? sanitize_text_field( $raw['custom_model'] ) : '';
		$custom_ep    = isset( $raw['custom_endpoint'] ) ? esc_url_raw( $raw['custom_endpoint'] ) : '';

		$target_lang = isset( $raw['default_target_lang'] ) ? sanitize_text_field( $raw['default_target_lang'] ) : $defaults['default_target_lang'];
		if ( '' === $target_lang ) {
			$target_lang = 'Spanish';
		}

		$allowed_tones = array( 'natural', 'formal', 'casual', 'technical', 'marketing' );
		$tone          = isset( $raw['tone'] ) ? sanitize_key( $raw['tone'] ) : 'natural';
		if ( ! in_array( $tone, $allowed_tones, true ) ) {
			$tone = 'natural';
		}

		$post_types = array( 'post', 'page' );
		if ( ! empty( $raw['post_types'] ) && is_array( $raw['post_types'] ) ) {
			$post_types = array_values( array_filter( array_map( 'sanitize_key', $raw['post_types'] ) ) );
		}
		if ( empty( $post_types ) ) {
			$post_types = array( 'post', 'page' );
		}

		$auto_langs = array();
		if ( ! empty( $raw['auto_target_langs'] ) && is_array( $raw['auto_target_langs'] ) ) {
			$auto_langs = array_values( array_filter( array_map( 'sanitize_text_field', $raw['auto_target_langs'] ) ) );
		}
		if ( empty( $auto_langs ) ) {
			$auto_langs = array( $target_lang );
		}

		$auto_post_types = array( 'post' );
		if ( ! empty( $raw['auto_post_types'] ) && is_array( $raw['auto_post_types'] ) ) {
			$auto_post_types = array_values( array_filter( array_map( 'sanitize_key', $raw['auto_post_types'] ) ) );
		}

		return array(
			'provider'              => $provider,
			'api_key'               => $api_key,
			'model'                 => $model,
			'custom_model'          => $custom_model,
			'custom_endpoint'       => $custom_ep,
			'default_target_lang'   => $target_lang,
			'tone'                  => $tone,
			'preserve_shortcodes'   => ! empty( $raw['preserve_shortcodes'] ) ? 1 : 0,
			'copy_featured_image'   => ! empty( $raw['copy_featured_image'] ) ? 1 : 0,
			'copy_taxonomies'       => ! empty( $raw['copy_taxonomies'] ) ? 1 : 0,
			'append_lang_to_title'  => ! empty( $raw['append_lang_to_title'] ) ? 1 : 0,
			'post_types'            => $post_types,
			'auto_translate_on_pub' => ! empty( $raw['auto_translate_on_pub'] ) ? 1 : 0,
			'auto_target_langs'     => $auto_langs,
			'auto_post_types'       => $auto_post_types,
		);
	}
}
