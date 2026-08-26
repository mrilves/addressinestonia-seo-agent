<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('aisea_settings');
delete_option('aisea_log_entries');
delete_option('aisea_version');
delete_option('aisea_last_health_snapshot');
delete_option('aisea_connector_settings');
delete_option('aisea_connector_snapshots');
delete_option('aisea_task_minus_one_decisions');
delete_option('aisea_phase_zero_decisions');
delete_option('aisea_scheduled_reports');
delete_option('aisea_google_oauth_connection');
delete_option('aisea_last_automatic_data_refresh');
delete_option('aisea_compact_evidence_summaries');
delete_option('aisea_top_three_action_history');
