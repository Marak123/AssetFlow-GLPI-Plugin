-- AssetFlow plugin - Database schema v1.0.0

-- Forms: a configurable action-form applied to assets
CREATE TABLE IF NOT EXISTS `glpi_plugin_assetflow_forms` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(255) NOT NULL,
    `comment` text,
    `entities_id` int unsigned NOT NULL DEFAULT 0,
    `is_recursive` tinyint NOT NULL DEFAULT 1,
    `itemtypes` text,
    `allow_multiple` tinyint NOT NULL DEFAULT 1,
    `icon` varchar(50) DEFAULT 'ti ti-clipboard-check',
    `color` varchar(20) DEFAULT '#4f46e5',
    `is_active` tinyint NOT NULL DEFAULT 1,
    `generate_protocol` tinyint NOT NULL DEFAULT 0,
    `protocol_template_id` int unsigned NOT NULL DEFAULT 0,
    `protocol_split` tinyint NOT NULL DEFAULT 0,
    `users_id` int unsigned NOT NULL DEFAULT 0,
    `date_creation` timestamp NULL DEFAULT NULL,
    `date_mod` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `name` (`name`),
    KEY `entities_id` (`entities_id`),
    KEY `is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- Fields: each field collects an input AND maps to an asset attribute (action)
CREATE TABLE IF NOT EXISTS `glpi_plugin_assetflow_fields` (
    `id` int unsigned NOT NULL AUTO_INCREMENT,
    `plugin_assetflow_forms_id` int unsigned NOT NULL DEFAULT 0,
    `label` varchar(255) DEFAULT NULL,
    `field_kind` varchar(20) NOT NULL DEFAULT 'attribute',
    `target_itemtype` varchar(100) DEFAULT NULL,
    `target_itemtypes` text DEFAULT NULL,
    `maps_to` varchar(80) NOT NULL DEFAULT 'none',
    `input_mode` varchar(20) NOT NULL DEFAULT 'select',
    `fixed_value` varchar(255) DEFAULT NULL,
    `allow_multiple` tinyint NOT NULL DEFAULT 1,
    `display_format` varchar(255) DEFAULT NULL,
    `is_required` tinyint NOT NULL DEFAULT 0,
    `feeds_recipient` tinyint NOT NULL DEFAULT 0,
    `protocol_token` varchar(100) DEFAULT NULL,
    `help_text` varchar(255) DEFAULT NULL,
    `var_name` varchar(60) DEFAULT NULL,
    `cond_var` varchar(60) DEFAULT NULL,
    `cond_op` varchar(20) DEFAULT NULL,
    `sort_order` int unsigned NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `plugin_assetflow_forms_id` (`plugin_assetflow_forms_id`),
    KEY `sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- Runs: an audit trail of every form execution (who, when, what changed)
CREATE TABLE IF NOT EXISTS `glpi_plugin_assetflow_runs` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;
