<?php

namespace AddressInEstoniaSEOAgent\Support;

final class Health
{
    public function snapshot(): array
    {
        $settings = Options::get_settings();
        $snapshot = [
            'status_label' => $this->status_label(),
            'status_detail' => 'Plugin foundation is installed. Task -1 tracking proof is the next manual gate.',
            'checks' => [
                [
                    'label' => 'Plugin bootstrap',
                    'state' => defined('AISEA_VERSION') ? 'OK' : 'MISSING',
                    'detail' => 'Main plugin constants are loaded.',
                ],
                [
                    'label' => 'Settings storage',
                    'state' => !empty($settings) ? 'OK' : 'EMPTY',
                    'detail' => 'Foundation options are available for the plugin.',
                ],
                [
                    'label' => 'Tracking proof',
                    'state' => 'READY',
                    'detail' => 'Dedicated Task -1 checklist is available in the admin menu.',
                ],
                [
                    'label' => 'Live integrations',
                    'state' => 'BLOCKED',
                    'detail' => 'No external APIs are connected in this scaffold.',
                ],
            ],
        ];

        Options::update_option(Options::LAST_HEALTH_KEY, $snapshot, false);

        return $snapshot;
    }

    public function status_label(): string
    {
        $settings = Options::get_settings();

        if (($settings['status'] ?? '') === 'ready-for-tracking-proof') {
            return 'Ready for tracking proof';
        }

        return 'Parked foundation';
    }
}
