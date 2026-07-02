<?php

/**
 * AssetFlow - run a form: pick target asset(s) + fill attributes, submit.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\FormField;
use GlpiPlugin\Assetflow\Config;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_run', CREATE)) {
    throw new AccessDeniedHttpException();
}

global $DB;

$id = (int)($_GET['id'] ?? 0);
$form = new Form();
if ($id <= 0 || !$form->getFromDB($id)) {
    Html::displayNotFoundError();
}
if (!$form->fields['is_active']) {
    Session::addMessageAfterRedirect(__('Ten formularz jest nieaktywny.', 'assetflow'), false, ERROR);
    Html::back();
}

Html::header($form->fields['name'], $_SERVER['PHP_SELF'], 'tools', Menu::class, 'run');

$fields  = (new FormField())->find(['plugin_assetflow_forms_id' => $id], 'sort_order ASC');
$targets = [];
$attrs   = [];
$protos  = [];
foreach ($fields as $f) {
    $k = $f['field_kind'] ?? 'attribute';
    if ($k === 'target') {
        $targets[] = $f;
    } elseif ($k === 'protocol') {
        $protos[] = $f;
    } else {
        $attrs[] = $f;
    }
}

$postUrl   = PLUGIN_ASSETFLOW_WEBDIR . '/front/run.form.php';
$searchUrl = PLUGIN_ASSETFLOW_WEBDIR . '/front/search_items.php';

echo "<div class='card af-run-card'><div class='card-body'>";
echo "<h2 class='mb-1'><i class='" . htmlspecialchars($form->fields['icon'] ?: 'ti ti-clipboard-check') . "'></i> "
    . htmlspecialchars($form->fields['name']) . "</h2>";
if (!empty($form->fields['comment'])) {
    echo "<p class='text-secondary'>" . htmlspecialchars($form->fields['comment']) . "</p>";
}

echo "<form method='post' action='" . htmlspecialchars($postUrl) . "'>";
echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
echo Html::hidden('forms_id', ['value' => $id]);

// --- Targets (equipment) ---
echo "<div class='af-step-header'><span class='af-step'>1</span> <i class='ti ti-devices'></i> " . __('Sprzęt', 'assetflow') . "</div>";

$renderPicker = function (string $itemtype, string $name, bool $multi, ?string $format) use ($DB) {
    if (!class_exists($itemtype)) {
        return;
    }
    $dw = FormField::displayWithFromFormat($itemtype, $format);
    if (empty($dw)) {
        $table = getTableForItemType($itemtype);
        foreach (['serial', 'otherserial'] as $c) {
            if ($table && $DB->fieldExists($table, $c)) {
                $dw[] = $c;
            }
        }
    }
    $opts = ['name' => $name, 'multiple' => $multi, 'width' => '100%'];
    if (!empty($dw)) {
        $opts['displaywith'] = $dw;
    }
    if ($itemtype === 'User') {
        // Show ALL users (incl. AD/LDAP-imported without a profile in this entity),
        // not just those holding rights here.
        $opts['right'] = 'all';
        \User::dropdown($opts);
    } else {
        Dropdown::show($itemtype, $opts);
    }
};

if (!empty($targets)) {
    foreach ($targets as $tf) {
        $types = Form::fieldItemtypes($tf);
        if (empty($types)) {
            continue;
        }
        $multi  = (int)($tf['allow_multiple'] ?? 1) === 1;
        $label  = ($tf['label'] !== '' && $tf['label'] !== null) ? $tf['label']
            : (count($types) === 1 ? $types[0]::getTypeName(1) : __('Wybór', 'assetflow'));
        $req    = (int)$tf['is_required'] ? " <span class='text-danger'>*</span>" : '';
        $fid    = (int)$tf['id'];

        echo "<div class='af-field-row'>";
        echo "<label>" . htmlspecialchars($label) . $req . "</label>";
        if (count($types) > 1) {
            // ONE unified search field across all chosen types ("all tabs in one").
            $name = 'combo[' . $fid . ']' . ($multi ? '[]' : '');
            echo "<select class='af-combined' name='" . $name . "'" . ($multi ? ' multiple' : '') . " style='width:100%;'"
                . " data-types='" . htmlspecialchars(implode(',', $types)) . "'"
                . " data-url='" . htmlspecialchars($searchUrl) . "'"
                . " data-multiple='" . ($multi ? '1' : '0') . "'"
                . " data-placeholder='" . htmlspecialchars(__('Szukaj: nazwa lub numer seryjny…', 'assetflow')) . "'></select>";
        } else {
            $itemtype = $types[0];
            if (class_exists($itemtype)) {
                $renderPicker($itemtype, 'target[' . $fid . '][' . $itemtype . ']', $multi, $tf['display_format'] ?? '');
            }
        }
        if (!empty($tf['help_text'])) {
            echo "<div class='af-help'>" . htmlspecialchars($tf['help_text']) . "</div>";
        }
        echo "</div>";
    }
} else {
    // Fallback: no target fields defined -> pick from the form's allowed types
    foreach ($form->getAllowedItemtypes() as $itemtype) {
        if (!class_exists($itemtype)) {
            continue;
        }
        echo "<div class='af-field-row'>";
        echo "<label>" . htmlspecialchars($itemtype::getTypeName(1)) . "</label>";
        $renderPicker($itemtype, 'assets[' . $itemtype . ']', (int)($form->fields['allow_multiple'] ?? 1) === 1, null);
        echo "</div>";
    }
}

// --- Attribute fields ---
$hasSelect = false;
$fixedSummary = [];
foreach ($attrs as $f) {
    $col = FormField::column($f['maps_to'] ?? '');
    if ($col === '' || $col === 'none') {
        continue;
    }
    $mode = $f['input_mode'] ?? 'select';
    if ($mode === 'fixed') {
        $fixedSummary[] = FormField::labelForColumn($col) . ' → ' . FormField::describeFixed($f);
        continue;
    }
    if ($mode === 'variable') {
        // Value comes from an input field (variable) — nothing for the operator to fill.
        $line = FormField::labelForColumn($col) . ' ← ' . sprintf(__('pole „%s”', 'assetflow'), (string)($f['fixed_value'] ?? ''));
        if (!empty($f['cond_var']) && !empty($f['cond_op'])) {
            $line .= ' (' . __('jeśli', 'assetflow') . ' ' . $f['cond_var'] . ' '
                . (($f['cond_op'] === 'filled') ? __('wypełniona', 'assetflow') : __('pusta', 'assetflow')) . ')';
        }
        $fixedSummary[] = $line;
        continue;
    }
    if (!$hasSelect) {
        echo "<div class='af-step-header'><span class='af-step'>2</span> <i class='ti ti-adjustments'></i> " . __('Dane', 'assetflow') . "</div>";
        $hasSelect = true;
    }
    $kind  = FormField::widgetKind($form, $col);
    $name  = 'field[' . (int)$f['id'] . ']';
    $label = ($f['label'] !== '' && $f['label'] !== null) ? $f['label'] : FormField::labelForColumn($col);
    $req   = (int)$f['is_required'] ? " <span class='text-danger'>*</span>" : '';

    echo "<div class='af-field-row'>";
    echo "<label>" . htmlspecialchars($label) . $req . "</label>";
    if ($kind === 'fk') {
        $cls = FormField::fkClass($col);
        $opts = ['name' => $name, 'value' => 0, 'width' => '100%'];
        $dw = FormField::displayWithFromFormat($cls, $f['display_format'] ?? '');
        if (!empty($dw)) {
            $opts['displaywith'] = $dw;
        }
        if ($cls === 'User') {
            $opts['right'] = 'all';
            \User::dropdown($opts);
        } elseif ($cls) {
            $cls::dropdown($opts);
        }
    } elseif ($kind === 'textarea') {
        echo "<textarea name='" . $name . "' class='form-control' rows='3'></textarea>";
    } elseif ($kind === 'bool') {
        Dropdown::showFromArray($name, ['' => __('— nie zmieniaj —', 'assetflow'), '0' => __('Nie'), '1' => __('Tak')], ['value' => '']);
    } elseif ($kind === 'date') {
        echo "<input type='date' name='" . $name . "' class='form-control' style='max-width:220px;'>";
    } elseif ($kind === 'datetime') {
        echo "<input type='datetime-local' name='" . $name . "' class='form-control' style='max-width:260px;'>";
    } elseif ($kind === 'number') {
        echo "<input type='number' step='any' name='" . $name . "' class='form-control' style='max-width:220px;'>";
    } else {
        echo "<input type='text' name='" . $name . "' class='form-control'>";
    }
    if (!empty($f['help_text'])) {
        echo "<div class='af-help'>" . htmlspecialchars($f['help_text']) . "</div>";
    }
    echo "</div>";
}

if (!empty($fixedSummary)) {
    echo "<div class='alert alert-secondary mt-2'><strong>" . __('Akcje automatyczne:', 'assetflow') . "</strong><br>"
        . htmlspecialchars(implode(' · ', $fixedSummary)) . "</div>";
}

// --- Protocol-only fields (operator-typed, go ONLY on the document) ---
$protoSelect = array_values(array_filter($protos, static fn($f) => ($f['input_mode'] ?? 'select') === 'select'));
if (!empty($protoSelect)) {
    echo "<div class='af-step-header'><span class='af-step'><i class='ti ti-file-pencil'></i></span> " . __('Dane do protokołu', 'assetflow') . "</div>";
    foreach ($protoSelect as $f) {
        $token = (string)($f['protocol_token'] ?? '');
        $label = ($f['label'] !== '' && $f['label'] !== null) ? $f['label'] : $token;
        $req   = (int)$f['is_required'] ? " <span class='text-danger'>*</span>" : '';
        $name  = 'field[' . (int)$f['id'] . ']';

        $isArea = in_array($token, ['damage_description', 'activity', 'photo_doc'], true)
            || stripos($token, 'opis') !== false || stripos($token, 'desc') !== false;
        $isDate = $token === 'event_date' || stripos($token, 'date') !== false || stripos($token, 'data') !== false;

        echo "<div class='af-field-row'>";
        echo "<label>" . htmlspecialchars($label) . $req . "</label>";
        if ($isArea) {
            echo "<textarea name='" . $name . "' class='form-control' rows='3'></textarea>";
        } elseif ($isDate) {
            echo "<input type='date' name='" . $name . "' class='form-control' style='max-width:220px;'>";
        } else {
            echo "<input type='text' name='" . $name . "' class='form-control'>";
        }
        if (!empty($f['help_text'])) {
            echo "<div class='af-help'>" . htmlspecialchars($f['help_text']) . "</div>";
        }
        echo "</div>";
    }
}

// --- Protocol option ---
$wantsProtocol = (int)($form->fields['generate_protocol'] ?? 0) === 1
    && Config::documentGeneratorAvailable()
    && Config::protocolIntegrationEnabled();
if ($wantsProtocol) {
    echo "<div class='af-step-header'><span class='af-step'>3</span> <i class='ti ti-file-text'></i> " . __('Protokół', 'assetflow') . "</div>";
    echo "<div class='form-check'>";
    echo "<input class='form-check-input' type='checkbox' id='af_genproto' name='generate_protocol' value='1' checked>";
    echo "<label class='form-check-label' for='af_genproto'>" . __('Wygeneruj protokół po wykonaniu', 'assetflow') . "</label>";
    echo "</div>";
    echo "<div class='af-field-row mt-2'>";
    echo "<label>" . __('Data dokumentu', 'assetflow') . "</label>";
    echo "<input type='date' name='document_date' value='" . date('Y-m-d') . "' class='form-control' style='max-width:220px;'>";
    echo "</div>";
}

echo "<div class='mt-3'>";
echo "<button type='submit' name='run' value='1' class='btn btn-primary btn-lg'><i class='ti ti-player-play'></i> "
    . __('Wykonaj', 'assetflow') . "</button> ";
echo "<a href='" . PLUGIN_ASSETFLOW_WEBDIR . "/front/menu.php' class='btn btn-outline-secondary'>" . __('Anuluj', 'assetflow') . "</a>";
echo "</div>";

echo "</form>";
echo "</div></div>";

echo "<script src='" . PLUGIN_ASSETFLOW_WEBDIR . "/js/run.js?v=" . PLUGIN_ASSETFLOW_VERSION . "'></script>";

Html::footer();
