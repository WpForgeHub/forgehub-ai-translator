<?php
/**
 * Uninstall cleanup for ForgeHub AI Content Translator.
 *
 * @package ForgeHub_AI_Translator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_ait_settings' );
delete_option( 'wpfh_ait_glossary' );
delete_option( 'wpfh_ait_auto_log' );
delete_option( 'wpfh_ait_review_nudge' );
