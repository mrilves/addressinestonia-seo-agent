<?php

namespace AddressInEstoniaSEOAgent\Support;

final class Options
{
    public const SETTINGS_KEY = 'aisea_settings';
    public const VERSION_KEY = 'aisea_version';
    public const LAST_HEALTH_KEY = 'aisea_last_health_snapshot';

    public static function get_option(string $key, mixed $default = null): mixed
    {
        $value = get_option($key, $default);

        return false === $value ? $default : $value;
    }

    public static function update_option(string $key, mixed $value, bool $autoload = false): bool
    {
        return update_option($key, $value, $autoload);
    }

    public static function delete_option(string $key): bool
    {
        return delete_option($key);
    }

    public static function get_settings(): array
    {
        $settings = self::get_option(self::SETTINGS_KEY, []);

        return is_array($settings) ? $settings : [];
    }

    public static function update_settings(array $settings): bool
    {
        return self::update_option(self::SETTINGS_KEY, $settings, false);
    }

    public static function update_version(string $version): bool
    {
        return self::update_option(self::VERSION_KEY, $version, false);
    }
}
