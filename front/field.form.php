<?php

/**
 * AssetFlow - field/action create/edit handler. Redirects back to the parent form.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\FormField;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_form', READ)) {
    throw new AccessDeniedHttpException();
}

$field = new FormField();

$formId = (int)($_POST['plugin_assetflow_forms_id'] ?? $_GET['plugin_assetflow_forms_id'] ?? 0);
if ($formId === 0 && isset($_POST['id']) && $field->getFromDB((int)$_POST['id'])) {
    $formId = (int)$field->fields['plugin_assetflow_forms_id'];
}
$backUrl = $formId > 0 ? Form::getFormURLWithID($formId) : Form::getSearchURL();

if (isset($_POST['add'])) {
    $field->check(-1, CREATE, $_POST);
    $field->add($_POST);
    Html::redirect($backUrl);

} else if (isset($_POST['update'])) {
    $field->check($_POST['id'], UPDATE);
    $field->update($_POST);
    Html::redirect($backUrl);

} else if (isset($_POST['delete'])) {
    $field->check($_POST['id'], DELETE);
    $field->delete($_POST);
    Html::redirect($backUrl);

} else if (isset($_POST['purge'])) {
    $field->check($_POST['id'], PURGE);
    $field->delete($_POST, 1);
    Html::redirect($backUrl);

} else {
    if (!isset($_GET['id'])) {
        $_GET['id'] = '';
    }
    Html::header(FormField::getTypeName(2), $_SERVER['PHP_SELF'], 'tools', Menu::class, 'form');
    $field->display($_GET);
    Html::footer();
}
