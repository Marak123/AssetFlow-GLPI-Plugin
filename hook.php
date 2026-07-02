<?php

/**
 * AssetFlow plugin - install / uninstall
 */

use GlpiPlugin\Assetflow\Profile;
use GlpiPlugin\Assetflow\Form;

/**
 * Idempotent schema migrations (safe to run every install/update).
 */
function plugin_assetflow_migrate()
{
    global $DB;

    $table = 'glpi_plugin_assetflow_fields';
    if (!$DB->tableExists($table)) {
        return;
    }

    $cols = [
        'field_kind'      => "ADD `field_kind` varchar(20) NOT NULL DEFAULT 'attribute' AFTER `label`",
        'target_itemtype' => "ADD `target_itemtype` varchar(100) DEFAULT NULL AFTER `field_kind`",
        'allow_multiple'  => "ADD `allow_multiple` tinyint NOT NULL DEFAULT 1 AFTER `fixed_value`",
        'display_format'  => "ADD `display_format` varchar(255) DEFAULT NULL AFTER `allow_multiple`",
        // Protocol mapping: this field feeds the protocol recipient ({{user.*}}),
        // and/or its value is exposed as a protocol token ({{cf.<token>}}).
        'feeds_recipient' => "ADD `feeds_recipient` tinyint NOT NULL DEFAULT 0 AFTER `is_required`",
        'protocol_token'  => "ADD `protocol_token` varchar(100) DEFAULT NULL AFTER `feeds_recipient`",
        'help_text'       => "ADD `help_text` varchar(255) DEFAULT NULL AFTER `protocol_token`",
        // JSON list of item types a single picker field offers (multi-type).
        'target_itemtypes' => "ADD `target_itemtypes` text DEFAULT NULL AFTER `target_itemtype`",
        // Variable name an input field exposes; conditions on an action.
        'var_name' => "ADD `var_name` varchar(60) DEFAULT NULL AFTER `help_text`",
        'cond_var' => "ADD `cond_var` varchar(60) DEFAULT NULL AFTER `var_name`",
        'cond_op'  => "ADD `cond_op` varchar(20) DEFAULT NULL AFTER `cond_var`",
    ];
    foreach ($cols as $col => $alter) {
        if (!$DB->fieldExists($table, $col)) {
            $DB->doQuery("ALTER TABLE `$table` $alter");
        }
    }

    // Run audit-log table (added in 1.8.0) — create on update if missing.
    if (!$DB->tableExists('glpi_plugin_assetflow_runs')) {
        $DB->doQuery(
            "CREATE TABLE `glpi_plugin_assetflow_runs` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `plugin_assetflow_forms_id` int unsigned NOT NULL DEFAULT 0,
                `users_id` int unsigned NOT NULL DEFAULT 0,
                `items` text,
                `changes` longtext,
                `protocol_ids` varchar(255) DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_assetflow_forms_id` (`plugin_assetflow_forms_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC"
        );
    }

    // Form-level columns added after the initial release.
    $forms = 'glpi_plugin_assetflow_forms';
    if ($DB->tableExists($forms)) {
        $fcols = [
            // 0 = one protocol for all selected assets; 1 = one protocol per asset.
            'protocol_split' => "ADD `protocol_split` tinyint NOT NULL DEFAULT 0 AFTER `protocol_template_id`",
        ];
        foreach ($fcols as $col => $alter) {
            if (!$DB->fieldExists($forms, $col)) {
                $DB->doQuery("ALTER TABLE `$forms` $alter");
            }
        }
    }
}

function plugin_assetflow_install()
{
    global $DB;

    if (!$DB->tableExists('glpi_plugin_assetflow_forms')) {
        $sql_file = PLUGIN_ASSETFLOW_DIR . '/install/sql/empty-1.0.0.sql';
        if (file_exists($sql_file)) {
            $DB->runFile($sql_file);
        } else {
            return false;
        }
    }

    plugin_assetflow_migrate();

    // Profile rights
    Profile::createFirstAccess();
    Profile::initProfile();

    // Default visible columns for the Forms search list
    $pref = new \DisplayPreference();
    if (countElementsInTable('glpi_displaypreferences', ['itemtype' => Form::class]) === 0) {
        // Option 1 (name) is always shown.
        $fields = [
            2 => 1,  // is_active
            3 => 2,  // generate_protocol
        ];
        foreach ($fields as $num => $rank) {
            $pref->add([
                'itemtype' => Form::class,
                'num'      => $num,
                'rank'     => $rank,
                'users_id' => 0,
            ]);
        }
    }

    return true;
}

function plugin_assetflow_uninstall()
{
    global $DB;

    $tables = [
        'glpi_plugin_assetflow_runs',
        'glpi_plugin_assetflow_fields',
        'glpi_plugin_assetflow_forms',
    ];
    foreach ($tables as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQuery("DROP TABLE `$table`");
        }
    }

    // Profile rights
    $rights = ['plugin_assetflow_form', 'plugin_assetflow_run'];
    foreach ($rights as $right) {
        $DB->delete('glpi_profilerights', ['name' => $right]);
    }

    // Display preferences
    $DB->delete('glpi_displaypreferences', [
        'itemtype' => ['LIKE', 'GlpiPlugin\\\\Assetflow\\\\%'],
    ]);

    // Settings
    if ($DB->tableExists('glpi_configs')) {
        $DB->delete('glpi_configs', ['context' => 'plugin:assetflow']);
    }

    return true;
}
