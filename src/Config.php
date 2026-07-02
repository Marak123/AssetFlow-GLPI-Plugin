<?php

namespace GlpiPlugin\Assetflow;

/**
 * Plugin settings, persisted via GLPI's core config store (glpi_configs)
 * under the context "plugin:assetflow".
 */
class Config
{
    public const CONTEXT = 'plugin:assetflow';

    /** @return array<string,mixed> */
    public static function getAll(): array
    {
        $values = \Config::getConfigurationValues(self::CONTEXT);
        return is_array($values) ? $values : [];
    }

    public static function get(string $key, $default = null)
    {
        $all = self::getAll();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** @param array<string,mixed> $values */
    public static function set(array $values): void
    {
        \Config::setConfigurationValues(self::CONTEXT, $values);
    }

    /** Master switch for the protocol (protokoly) integration. */
    public static function protocolIntegrationEnabled(): bool
    {
        return (int)self::get('protocol_integration', 1) === 1;
    }

    /** Whether running a form asks for confirmation summary before applying. */
    public static function confirmBeforeApply(): bool
    {
        return (int)self::get('confirm_before_apply', 1) === 1;
    }

    /** Whether the protokoly plugin is available for protocols. */
    public static function documentGeneratorAvailable(): bool
    {
        return \Plugin::isPluginActive('protokoly')
            && class_exists('GlpiPlugin\\Protokoly\\Template');
    }
}
