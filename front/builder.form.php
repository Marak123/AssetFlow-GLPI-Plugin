<?php

/**
 * AssetFlow builder - save handler. Updates the form header and REPLACES all of
 * its fields from the posted target[] / action[] rows (in DOM order = sort).
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\FormField;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_form', UPDATE)) {
    throw new AccessDeniedHttpException();
}
if (!isset($_POST['save'])) {
    Html::back();
}

$formId = (int)($_POST['forms_id'] ?? 0);
$form   = new Form();
if ($formId <= 0 || !$form->getFromDB($formId)) {
    Session::addMessageAfterRedirect(__('Nieprawidłowy formularz.', 'assetflow'), false, ERROR);
    Html::back();
}

// --- Header ---
$form->update([
    'id'                   => $formId,
    'name'                 => (string)($_POST['name'] ?? $form->fields['name']),
    'is_active'            => isset($_POST['is_active']) ? 1 : 0,
    'icon'                 => (string)($_POST['icon'] ?? 'ti ti-clipboard-check'),
    'color'                => (string)($_POST['color'] ?? '#4f46e5'),
    'comment'              => (string)($_POST['comment'] ?? ''),
    'generate_protocol'    => isset($_POST['generate_protocol']) ? 1 : 0,
    'protocol_template_id' => (int)($_POST['protocol_template_id'] ?? 0),
    'protocol_split'       => isset($_POST['protocol_split']) ? 1 : 0,
]);

// --- Replace fields ---
(new FormField())->deleteByCriteria(['plugin_assetflow_forms_id' => $formId]);

$order = 0;

$validInput = array_keys(Form::getInputTypeChoices());
if (isset($_POST['target']) && is_array($_POST['target'])) {
    foreach ($_POST['target'] as $row) {
        $types = (isset($row['itemtypes']) && is_array($row['itemtypes']))
            ? array_values(array_intersect($validInput, $row['itemtypes']))
            : [];
        if (empty($types)) {
            continue;
        }
        (new FormField())->add([
            'plugin_assetflow_forms_id' => $formId,
            'field_kind'                => 'target',
            'target_itemtype'           => $types[0],            // legacy single
            'target_itemtypes'          => json_encode($types),  // full list
            'allow_multiple'            => (int)($row['multiple'] ?? 1),
            'label'                     => (string)($row['label'] ?? ''),
            'is_required'               => isset($row['required']) ? 1 : 0,
            'feeds_recipient'           => isset($row['feeds_recipient']) ? 1 : 0,
            'protocol_token'            => (string)($row['protocol_token'] ?? ''),
            'help_text'                 => (string)($row['help_text'] ?? ''),
            'var_name'                  => (string)($row['var_name'] ?? ''),
            'maps_to'                   => 'none',
            'input_mode'                => 'select',
            'sort_order'                => $order++,
        ]);
    }
}

if (isset($_POST['action']) && is_array($_POST['action'])) {
    foreach ($_POST['action'] as $row) {
        $maps = (string)($row['maps_to'] ?? '');
        if ($maps === '' || $maps === 'none') {
            continue;
        }
        $mode = (string)($row['input_mode'] ?? 'select');
        if (!in_array($mode, ['select', 'fixed', 'variable'], true)) {
            $mode = 'select';
        }
        // 'fixed' stores a literal value; 'variable' stores the referenced var name.
        $stored = ($mode === 'fixed' || $mode === 'variable') ? (string)($row['fixed_value'] ?? '') : '';
        (new FormField())->add([
            'plugin_assetflow_forms_id' => $formId,
            'field_kind'                => 'attribute',
            'maps_to'                   => $maps,
            'input_mode'                => $mode,
            'fixed_value'               => $stored,
            'label'                     => (string)($row['label'] ?? ''),
            'is_required'               => isset($row['required']) ? 1 : 0,
            'feeds_recipient'           => isset($row['feeds_recipient']) ? 1 : 0,
            'protocol_token'            => (string)($row['protocol_token'] ?? ''),
            'help_text'                 => (string)($row['help_text'] ?? ''),
            'cond_var'                  => (string)($row['cond_var'] ?? ''),
            'cond_op'                   => (string)($row['cond_op'] ?? ''),
            'sort_order'                => $order++,
        ]);
    }
}

// Protocol-only fields (field_kind='protocol'): collected for the document, never
// written to the asset (maps_to stays 'none' so ActionEngine ignores them).
if (isset($_POST['protocol']) && is_array($_POST['protocol'])) {
    foreach ($_POST['protocol'] as $row) {
        $token = trim((string)($row['token'] ?? ''));
        if ($token === '') {
            continue;
        }
        $mode = (($row['input_mode'] ?? 'select') === 'fixed') ? 'fixed' : 'select';
        (new FormField())->add([
            'plugin_assetflow_forms_id' => $formId,
            'field_kind'                => 'protocol',
            'maps_to'                   => 'none',
            'protocol_token'            => $token,
            'input_mode'                => $mode,
            'fixed_value'               => ($mode === 'fixed') ? (string)($row['fixed_value'] ?? '') : '',
            'label'                     => (string)($row['label'] ?? ''),
            'is_required'               => isset($row['required']) ? 1 : 0,
            'help_text'                 => (string)($row['help_text'] ?? ''),
            'sort_order'                => $order++,
        ]);
    }
}

Session::addMessageAfterRedirect(__('Formularz zapisany.', 'assetflow'), false, INFO);
Html::redirect(PLUGIN_ASSETFLOW_WEBDIR . '/front/builder.php?id=' . $formId);
