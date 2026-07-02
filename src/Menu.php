<?php

namespace GlpiPlugin\Assetflow;

use CommonGLPI;
use Session;

class Menu extends CommonGLPI
{
    public static $rightname = 'plugin_assetflow_form';

    public static function getMenuName()
    {
        return 'AssetFlow';
    }

    public static function getIcon()
    {
        return 'ti ti-clipboard-check';
    }

    public static function getTypeName($nb = 0)
    {
        return self::getMenuName();
    }

    public static function getSearchURL($full = true)
    {
        $dir = $full ? PLUGIN_ASSETFLOW_WEBDIR : '';
        return "$dir/front/menu.php";
    }

    public static function getMenuContent()
    {
        $menu = [
            'title' => self::getMenuName(),
            'page'  => PLUGIN_ASSETFLOW_WEBDIR . '/front/menu.php',
            'icon'  => self::getIcon(),
        ];

        // Run a form (default landing)
        $menu['options']['run'] = [
            'title' => __('Uruchom formularz', 'assetflow'),
            'page'  => PLUGIN_ASSETFLOW_WEBDIR . '/front/menu.php',
            'icon'  => 'ti ti-player-play',
        ];

        // Manage forms
        if (Session::haveRight('plugin_assetflow_form', READ)) {
            $menu['options']['form'] = [
                'title' => Form::getTypeName(2),
                'page'  => Form::getSearchURL(),
                'icon'  => Form::getIcon(),
                'links' => ['search' => Form::getSearchURL()],
            ];
            if (Session::haveRight('plugin_assetflow_form', CREATE)) {
                $menu['options']['form']['links']['add'] = Form::getFormURL();
            }
        }

        // Settings
        if (Session::haveRight('config', UPDATE) || Session::haveRight('plugin_assetflow_form', UPDATE)) {
            $menu['options']['config'] = [
                'title' => __('Ustawienia', 'assetflow'),
                'page'  => PLUGIN_ASSETFLOW_WEBDIR . '/front/config.form.php',
                'icon'  => 'ti ti-settings',
            ];
        }

        return $menu;
    }
}
