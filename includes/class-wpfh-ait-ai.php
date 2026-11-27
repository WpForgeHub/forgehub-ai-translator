<?php
/**
 * BYOK Multi-AI Translation Engine for ForgeHub AI Content Translator.
 *
 * Supports OpenAI, Anthropic Claude, Google Gemini, and Custom OpenAI-Compatible
 * endpoints while strictly preserving HTML tags, Gutenberg block comments,
 * shortcodes, and Brand Glossary rules.
 *
 * @package ForgeHub_AI_Translator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_AIT_AI
 */
class WPFH_AIT_AI {

	/**
	 * Test the configured BYOK AI API connection.
	 *
	 * @param array|null $override Optional unsaved settings override.
	 * @return array|WP_Error
	 */
	public static function test_connection( $override = null ) {
		$settings = is_array( $override ) ? wp_parse_args( $override, WPFH_AIT_Settings::get_all() ) : WPFH_AIT_Settings::get_all();
		if ( empty( $settings['api_key'] ) ) {
			return new WP_Error( 'wpfh_ait_no_key', __( 'Please enter an API key before testing the connection.', 'forgehub-ai-translator' ) );
		}

		$system = 'You are a concise translation test responder. Reply strictly with valid JSON: {"status":"ok","sample":"Hola"}';
		$user   = 'Translate "Hello" to Spanish and return JSON.';
		$resp   = self::call_provider( $settings, $system, $user, 120 );

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		return array(
			'provider' => $settings['provider'],
			'model'    => WPFH_AIT_Settings::get_active_model( $settings ),
			'reply'    => wp_trim_words( wp_strip_all_tags( $resp ), 20 ),
		);
	}

	/**
	 * Translate a WordPress post and create a new draft post.
	 *
	 * @param int    $post_id     Source post ID.
	 * @param string $target_lang Target language name.
	 * @param array  $options     Optional overrides (tone, glossary, skip_existing).
	 * @return array|WP_Error
	 */
	public static function translate_post_to_draft( $post_id, $target_lang, $options = array() ) {
		$post = get_post( absint( $post_id ) );
		if ( ! $post ) {
			return new WP_Error( 'wpfh_ait_invalid_post', __( 'Source post could not be found.', 'forgehub-ai-translator' ) );
		}

		$target_lang = trim( sanitize_text_field( $target_lang ) );
		if ( '' === $target_lang ) {
			return new WP_Error( 'wpfh_ait_no_lang', __( 'Please select or enter a target language.', 'forgehub-ai-translator' ) );
		}

		$settings = WPFH_AIT_Settings::get_all();
		if ( empty( $settings['api_key'] ) ) {
			return new WP_Error( 'wpfh_ait_no_key', __( 'API key is not configured. Open Settings > AI Content Translator to add your BYOK API key.', 'forgehub-ai-translator' ) );
		}

		$tone = ! empty( $options['tone'] ) ? sanitize_key( $options['tone'] ) : $settings['tone'];

		$glossary = array();
		if ( isset( $options['glossary'] ) && is_array( $options['glossary'] ) ) {
			$glossary = $options['glossary'];
		} else {
			/**
			 * Filter glossary terms injected into the translation prompt (used by Pro Brand Glossary).
			 *
			 * @param array  $glossary    List of glossary rules.
			 * @param string $target_lang Target language.
			 * @param WP_Post $post       Source post.
			 */
			$glossary = apply_filters( 'wpfh_ait_glossary_terms', array(), $target_lang, $post );
		}

		$translated = self::translate_fields(
			array(
				'title'   => (string) $post->post_title,
				'excerpt' => (string) $post->post_excerpt,
				'content' => (string) $post->post_content,
			),
			$target_lang,
			$tone,
			$glossary,
			$settings
		);

		if ( is_wp_error( $translated ) ) {
			$nudge = WPFH_AI_Translator::get_instance()->get_review_nudge();
			if ( $nudge ) {
				$nudge->record_error();
			}
			return $translated;
		}

		$new_title = $translated['title'];
		if ( ! empty( $settings['append_lang_to_title'] ) ) {
			$new_title = sprintf( '[%s] %s', $target_lang, $new_title );
		}

		$draft_data = array(
			'post_type'    => $post->post_type,
			'post_status'  => 'draft',
			'post_title'   => $new_title,
			'post_excerpt' => $translated['excerpt'],
			'post_content' => $translated['content'],
			'post_author'  => get_current_user_id() ? get_current_user_id() : (int) $post->post_author,
			'post_parent'  => (int) $post->post_parent,
		);

		$new_post_id = wp_insert_post( wp_slash( $draft_data ), true );
		if ( is_wp_error( $new_post_id ) ) {
			return $new_post_id;
		}

		update_post_meta( $new_post_id, '_wpfh_ait_source_post_id', (int) $post->ID );
		update_post_meta( $new_post_id, '_wpfh_ait_target_lang', $target_lang );
		update_post_meta( $new_post_id, '_wpfh_ait_translated_at', current_time( 'mysql' ) );

		if ( ! empty( $settings['copy_featured_image'] ) ) {
			$thumb_id = get_post_thumbnail_id( $post->ID );
			if ( $thumb_id ) {
				set_post_thumbnail( $new_post_id, (int) $thumb_id );
			}
		}

		if ( ! empty( $settings['copy_taxonomies'] ) ) {
			$taxonomies = get_object_taxonomies( $post->post_type );
			if ( ! empty( $taxonomies ) ) {
				foreach ( $taxonomies as $tax ) {
					$terms = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
						wp_set_object_terms( $new_post_id, $terms, $tax, false );
					}
				}
			}
		}

		/**
		 * Fires after a translated draft post is created.
		 *
		 * @param int     $new_post_id Newly created draft ID.
		 * @param WP_Post $post        Original source post.
		 * @param string  $target_lang Target language.
		 */
		do_action( 'wpfh_ait_after_translate_post', $new_post_id, $post, $target_lang );

		$nudge = WPFH_AI_Translator::get_instance()->get_review_nudge();
		if ( $nudge ) {
			$nudge->record_success();
		}

		return array(
			'draft_id'    => (int) $new_post_id,
			'draft_title' => $new_title,
			'edit_url'    => get_edit_post_link( $new_post_id, 'raw' ),
			'target_lang' => $target_lang,
			'source_id'   => (int) $post->ID,
		);
	}

	/**
	 * Translate title, excerpt, and HTML content while strictly preserving markup.
	 *
	 * @param array  $fields      Associative array with title, excerpt, content.
	 * @param string $target_lang Target language.
	 * @param string $tone        Writing tone.
	 * @param array  $glossary    Optional glossary rules.
	 * @param array  $settings    Plugin settings.
	 * @return array|WP_Error
	 */
	public static function translate_fields( $fields, $target_lang, $tone, $glossary, $settings ) {
		$shortcode_map = array();
		$content       = isset( $fields['content'] ) ? (string) $fields['content'] : '';

		if ( ! empty( $settings['preserve_shortcodes'] ) && '' !== $content ) {
			$content = preg_replace_callback(
				'/\[(\/?[a-zA-Z0-9_-]+(?:\s[^\]]*)?)\]/',
				function ( $matches ) use ( &$shortcode_map ) {
					$token                   = '__WPFH_SC_' . count( $shortcode_map ) . '__';
					$shortcode_map[ $token ] = $matches[0];
					return $token;
				},
				$content
			);
		}

		$glossary_lines = array();
		foreach ( $glossary as $rule ) {
			if ( empty( $rule['source'] ) ) {
				continue;
			}
			$src  = sanitize_text_field( $rule['source'] );
			$mode = isset( $rule['mode'] ) ? sanitize_key( $rule['mode'] ) : 'preserve';
			$tgt  = isset( $rule['target'] ) ? sanitize_text_field( $rule['target'] ) : '';
			if ( 'replace' === $mode && '' !== $tgt ) {
				$glossary_lines[] = sprintf( '- Always translate "%s" as "%s".', $src, $tgt );
			} else {
				$glossary_lines[] = sprintf( '- Never translate "%s"; keep it verbatim.', $src );
			}
		}

		$system_prompt  = "You are an expert WordPress content translator. Translate the provided JSON fields into {$target_lang} using a {$tone} tone.\n";
		$system_prompt .= "CRITICAL RULES:\n";
		$system_prompt .= "1. Preserve ALL HTML tags, attributes, classes, inline styles, URLs, image src/alt structure, and Gutenberg block comments (<!-- wp:... -->) EXACTLY intact.\n";
		$system_prompt .= "2. Never modify placeholder tokens like __WPFH_SC_0__.\n";
		$system_prompt .= "3. Translate only human-readable text nodes, headings, link labels, alt attributes, title, and excerpt.\n";
		$system_prompt .= "4. Return ONLY a raw valid JSON object with exact keys: {\"title\":\"...\",\"excerpt\":\"...\",\"content\":\"...\"}. Do not wrap in markdown fences.\n";
		if ( ! empty( $glossary_lines ) ) {
			$system_prompt .= "BRAND GLOSSARY RULES (STRICT):\n" . implode( "\n", $glossary_lines ) . "\n";
		}

		$payload = wp_json_encode(
			array(
				'title'   => isset( $fields['title'] ) ? (string) $fields['title'] : '',
				'excerpt' => isset( $fields['excerpt'] ) ? (string) $fields['excerpt'] : '',
				'content' => $content,
			),
			JSON_UNESCAPED_UNICODE
		);

		$raw_reply = self::call_provider( $settings, $system_prompt, (string) $payload, 4096 );
		if ( is_wp_error( $raw_reply ) ) {
			return $raw_reply;
		}

		$parsed = self::parse_json_response( $raw_reply );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$out_content = isset( $parsed['content'] ) ? (string) $parsed['content'] : $content;
		if ( ! empty( $shortcode_map ) ) {
			$out_content = str_replace( array_keys( $shortcode_map ), array_values( $shortcode_map ), $out_content );
		}

		return array(
			'title'   => isset( $parsed['title'] ) && '' !== trim( (string) $parsed['title'] ) ? sanitize_text_field( $parsed['title'] ) : sanitize_text_field( $fields['title'] ),
			'excerpt' => isset( $parsed['excerpt'] ) ? sanitize_textarea_field( $parsed['excerpt'] ) : '',
			'content' => $out_content,
		);
	}

	/**
	 * Parse JSON response from LLM output (tolerant of accidental code fences).
	 *
	 * @param string $raw Raw model response text.
	 * @return array|WP_Error
	 */
	private static function parse_json_response( $raw ) {
		$clean = trim( (string) $raw );
		$clean = preg_replace( '/^```(?:json)?\s*/i', '', $clean );
		$clean = preg_replace( '/\s*```$/', '', $clean );
		$clean = trim( $clean );

		$decoded = json_decode( $clean, true );
		if ( is_array( $decoded ) && ( isset( $decoded['title'] ) || isset( $decoded['content'] ) ) ) {
			return $decoded;
		}

		$start = strpos( $clean, '{' );
		$end   = strrpos( $clean, '}' );
		if ( false !== $start && false !== $end && $end > $start ) {
			$slice   = substr( $clean, $start, $end - $start + 1 );
			$decoded = json_decode( $slice, true );
			if ( is_array( $decoded ) && ( isset( $decoded['title'] ) || isset( $decoded['content'] ) ) ) {
				return $decoded;
			}
		}

		return new WP_Error( 'wpfh_ait_bad_json', __( 'The AI provider returned an unexpected response format. Please retry or switch models.', 'forgehub-ai-translator' ) );
	}

	/**
	 * Execute an HTTP request against the configured BYOK AI provider.
	 *
	 * @param array  $settings      Settings array.
	 * @param string $system_prompt System instruction.
	 * @param string $user_prompt   User content payload.
	 * @param int    $max_tokens    Max output tokens.
	 * @return string|WP_Error
	 */
	private static function call_provider( $settings, $system_prompt, $user_prompt, $max_tokens = 4096 ) {
		$provider = isset( $settings['provider'] ) ? $settings['provider'] : 'openai';
		$api_key  = trim( (string) $settings['api_key'] );
		$model    = WPFH_AIT_Settings::get_active_model( $settings );

		if ( 'anthropic' === $provider ) {
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
			$endpoint = 'https://api.anthropic.com/v1/messages';
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 90,
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $api_key,
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'      => $model,
							'max_tokens' => (int) $max_tokens,
							'system'     => $system_prompt,
							'messages'   => array(
								array(
									'role'    => 'user',
									'content' => $user_prompt,
								),
							),
						)
					),
				)
			);
			return self::extract_http_reply( $response, 'anthropic' );
		}

		if ( 'gemini' === $provider ) {
			$endpoint = sprintf(
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
				'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
				rawurlencode( $model ),
				rawurlencode( $api_key )
			);
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 90,
					'headers' => array(
						'Content-Type' => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'system_instruction' => array(
								'parts' => array(
									array( 'text' => $system_prompt ),
								),
							),
							'contents'           => array(
								array(
									'role'  => 'user',
									'parts' => array(
										array( 'text' => $user_prompt ),
									),
								),
							),
							'generationConfig'   => array(
								'temperature'      => 0.2,
								'responseMimeType' => 'application/json',
							),
						)
					),
				)
			);
			return self::extract_http_reply( $response, 'gemini' );
		}

		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- BYOK multi-provider client supports WP 6.0+.
		$endpoint = 'https://api.openai.com/v1/chat/completions';
		if ( 'custom' === $provider ) {
			$custom_ep = isset( $settings['custom_endpoint'] ) ? trim( (string) $settings['custom_endpoint'] ) : '';
			if ( '' === $custom_ep ) {
				return new WP_Error( 'wpfh_ait_no_endpoint', __( 'Please enter a Custom API Endpoint URL in Settings.', 'forgehub-ai-translator' ) );
			}
			$endpoint = $custom_ep;
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 90,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'    => wp_json_encode(
					array(
						'model'       => $model,
						'temperature' => 0.2,
						'max_tokens'  => (int) $max_tokens,
						'messages'    => array(
							array(
								'role'    => 'system',
								'content' => $system_prompt,
							),
							array(
								'role'    => 'user',
								'content' => $user_prompt,
							),
						),
					)
				),
			)
		);

		return self::extract_http_reply( $response, 'openai' );
	}

	/**
	 * Extract text reply or return clear WP_Error from wp_remote_post response.
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @param string         $provider Provider key.
	 * @return string|WP_Error
	 */
	private static function extract_http_reply( $response, $provider ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) ) {
				if ( isset( $data['error']['message'] ) ) {
					$msg = (string) $data['error']['message'];
				} elseif ( isset( $data['message'] ) ) {
					$msg = (string) $data['message'];
				}
			}
			if ( '' === $msg ) {
				/* translators: %d: HTTP status code */
				$msg = sprintf( __( 'AI provider returned HTTP %d.', 'forgehub-ai-translator' ), $code );
			}
			return new WP_Error( 'wpfh_ait_api_error', $msg );
		}

		if ( 'anthropic' === $provider ) {
			if ( ! empty( $data['content'][0]['text'] ) ) {
				return (string) $data['content'][0]['text'];
			}
		} elseif ( 'gemini' === $provider ) {
			if ( ! empty( $data['candidates'][0]['content']['parts'][0]['text'] ) ) {
				return (string) $data['candidates'][0]['content']['parts'][0]['text'];
			}
		} else {
			if ( ! empty( $data['choices'][0]['message']['content'] ) ) {
				return (string) $data['choices'][0]['message']['content'];
			}
		}

		return new WP_Error( 'wpfh_ait_empty_reply', __( 'The AI provider returned an empty response.', 'forgehub-ai-translator' ) );
	}
}
