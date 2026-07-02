<?php

/**
 * AssetFlow - forms list (management).
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Form;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_form', READ)) {
    throw new AccessDeniedHttpException();
}

Html::header(Form::getTypeName(2), $_SERVER['PHP_SELF'], 'tools', Menu::class, 'form');

Search::show(Form::class);

Html::footer();
