<?php

/**
 * AssetFlow plugin for GLPI
 * Configurable action-forms for assets (handover / delivery / return ...).
 */

define('PLUGIN_ASSETFLOW_VERSION', '1.9.0');

use Glpi\Plugin\Hooks;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Profile;
use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\FormField;
use GlpiPlugin\Assetflow\RunLog;

if (!defined('PLUGIN_ASSETFLOW_DIR')) {
    define('PLUGIN_ASSETFLOW_DIR', Plugin::getPhpDir('assetflow'));
    define('PLUGIN_ASSETFLOW_WEBDIR', Plugin::getWebDir('assetflow'));
}

function plugin_init_assetflow()
{
    global $PLUGIN_HOOKS, $CFG_GLPI;

    $PLUGIN_HOOKS['csrf_compliant']['assetflow'] = true;

    if (Plugin::isPluginActive('assetflow')) {

        // CSS (served from the plugin's public/ directory in GLPI 11)
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['assetflow'] = ['assetflow.css'];

        // Table <-> class mapping (avoid GLPI's English singularization issues)
        $mappings = [
            'glpi_plugin_assetflow_forms'  => Form::class,
            'glpi_plugin_assetflow_fields' => FormField::class,
            'glpi_plugin_assetflow_runs'   => RunLog::class,
        ];
        foreach ($mappings as $table => $class) {
            $CFG_GLPI['glpiitemtypetables'][$table] = $class;
            $CFG_GLPI['glpitablesitemtype'][$class] = $table;
        }

        Plugin::registerClass(Form::class);
        Plugin::registerClass(FormField::class);
        Plugin::registerClass(RunLog::class);

        // Profile rights tab
        Plugin::registerClass(Profile::class, ['addtabon' => ['Profile']]);
        $PLUGIN_HOOKS[Hooks::CHANGE_PROFILE]['assetflow'] = [Profile::class, 'initProfile'];

        // Menu under ASSETS (Zasoby) - separate from Tools
        if (Session::haveRight('plugin_assetflow_form', READ)) {
            $PLUGIN_HOOKS['menu_toadd']['assetflow'] = ['tools' => Menu::class];
        }

        // Config page (wrench icon in Setup > Plugins)
        if (Session::haveRight('config', UPDATE)) {
            $PLUGIN_HOOKS['config_page']['assetflow'] = 'front/config.form.php';
        }
    }
}

function plugin_version_assetflow()
{
    return [
        'name'         => 'AssetFlow',
        'version'      => PLUGIN_ASSETFLOW_VERSION,
        'author'       => 'Marak123',
        'license'      => 'MIT',
        'homepage'     => 'https://github.com/Marak123',
        'requirements' => [
            'glpi' => [
                'min' => '11.0',
                'max' => '12.0',
            ],
            'php' => [
                'min' => '8.2',
            ],
        ],
    ];
}

function plugin_assetflow_check_prerequisites()
{
    return true;
}
