<?php

/**
 * AssetFlow - form template create/edit handler.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Form;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_form', READ)) {
    throw new AccessDeniedHttpException();
}

$form = new Form();

if (isset($_POST['add'])) {
    $form->check(-1, CREATE, $_POST);
    $newID = $form->add($_POST);
    if ($newID) {
        Html::redirect($form->getFormURLWithID($newID));
    }
    Html::back();

} else if (isset($_POST['update'])) {
    $form->check($_POST['id'], UPDATE);
    $form->update($_POST);
    Html::back();

} else if (isset($_POST['delete'])) {
    $form->check($_POST['id'], DELETE);
    $form->delete($_POST);
    $form->redirectToList();

} else if (isset($_POST['purge'])) {
    $form->check($_POST['id'], PURGE);
    $form->delete($_POST, 1);
    $form->redirectToList();

} else {
    if (!isset($_GET['id'])) {
        $_GET['id'] = '';
    }
    Html::header(Form::getTypeName(2), $_SERVER['PHP_SELF'], 'tools', Menu::class, 'form');
    $form->display($_GET);
    Html::footer();
}
