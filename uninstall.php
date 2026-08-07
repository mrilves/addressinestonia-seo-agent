<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('aisea_settings');
delete_option('aisea_log_entries');
delete_option('aisea_version');
delete_option('aisea_last_health_snapshot');
