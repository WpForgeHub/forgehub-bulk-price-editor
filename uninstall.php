<?php
/**
 * Uninstall cleanup for ForgeHub Bulk Price Editor.
 *
 * @package ForgeHub_Bulk_Price_Editor
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_bpe_settings' );
delete_option( 'wpfh_bpe_last_snapshot' );
delete_option( 'wpfh_bpe_campaigns' );
delete_option( 'wpfh_bpe_review_nudge' );
wp_clear_scheduled_hook( 'wpfh_bpe_campaign_tick' );
