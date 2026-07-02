<?php

/**
 * AssetFlow builder - AJAX: return the "value" widget for a chosen action field
 * (mirrors how GLPI's rule editor swaps the value control per field/action).
 * Loaded via jQuery so select2 dropdowns initialise.
 */

use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\FormField;

Session::checkLoginUser();

header('Content-Type: text/html; charset=UTF-8');

if (!Session::haveRight('plugin_assetflow_form', UPDATE)) {
    echo '';
} else {
    $formId = (int)($_GET['form_id'] ?? 0);
    $maps   = (string)($_GET['maps_to'] ?? '');
    $mode   = (string)($_GET['mode'] ?? 'select');
    $idx    = (int)($_GET['idx'] ?? 0);
    $value  = (string)($_GET['value'] ?? '');

    $name = "action[$idx][fixed_value]";

    if ($mode === 'variable') {
        // The value comes from an input/picker field — list its variable names.
        $vars = [];
        foreach ((new FormField())->find(['plugin_assetflow_forms_id' => $formId, 'field_kind' => 'target']) as $tf) {
            $vn = trim((string)($tf['var_name'] ?? ''));
            if ($vn === '') {
                continue;
            }
            $desc = $tf['label'] ?: implode(' + ', array_map(
                fn($t) => class_exists($t) ? $t::getTypeName(1) : $t,
                Form::fieldItemtypes($tf)
            ));
            $vars[$vn] = $vn . ($desc !== '' ? " — $desc" : '');
        }
        if (empty($vars)) {
            echo "<input type='text' name='" . $name . "' value='" . htmlspecialchars($value) . "' class='form-control' placeholder='" . __('nazwa zmiennej', 'assetflow') . "'>";
            echo "<div class='text-secondary' style='font-size:.8em;'>" . __('Najpierw nadaj „zmienną” polu wyboru (przycisk ⋯).', 'assetflow') . "</div>";
        } else {
            Dropdown::showFromArray($name, $vars, ['value' => $value, 'display_emptychoice' => true]);
        }
    } elseif ($mode !== 'fixed' || $maps === '' || $maps === 'none') {
        // In "operator picks" mode there is no preset value.
        echo "<em class='text-secondary'>" . __('— operator wybierze przy wykonaniu —', 'assetflow') . "</em>";
    } else {
        $form = new Form();
        $form->getFromDB($formId);

        $col  = FormField::column($maps);
        $kind = FormField::widgetKind($form, $col);

        if ($kind === 'fk') {
            $cls = FormField::fkClass($col);
            if ($cls === 'User') {
                \User::dropdown(['name' => $name, 'value' => (int)$value, 'width' => '100%', 'right' => 'all']);
            } elseif ($cls && class_exists($cls)) {
                $cls::dropdown(['name' => $name, 'value' => (int)$value, 'width' => '100%']);
            } else {
                echo "<input type='text' name='" . $name . "' value='" . htmlspecialchars($value) . "' class='form-control'>";
            }
        } elseif ($kind === 'bool') {
            Dropdown::showFromArray($name, ['0' => __('Nie'), '1' => __('Tak')], ['value' => ($value === '' ? '0' : $value)]);
        } elseif ($kind === 'date') {
            echo "<input type='date' name='" . $name . "' value='" . htmlspecialchars($value) . "' class='form-control'>";
        } elseif ($kind === 'datetime') {
            echo "<input type='datetime-local' name='" . $name . "' value='" . htmlspecialchars($value) . "' class='form-control'>";
        } elseif ($kind === 'number') {
            echo "<input type='number' step='any' name='" . $name . "' value='" . htmlspecialchars($value) . "' class='form-control'>";
        } elseif ($kind === 'textarea') {
            echo "<textarea name='" . $name . "' class='form-control' rows='2'>" . htmlspecialchars($value) . "</textarea>";
        } else {
            echo "<input type='text' name='" . $name . "' value='" . htmlspecialchars($value) . "' class='form-control'>";
        }
    }
}
