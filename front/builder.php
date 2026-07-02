<?php

/**
 * AssetFlow form builder — a single-screen, GLPI-rule-style editor:
 * form header + a targets table + an actions table, inline rows, one save.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\FormField;
use GlpiPlugin\Assetflow\Config;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_form', UPDATE)) {
    throw new AccessDeniedHttpException();
}

$id   = (int)($_GET['id'] ?? 0);
$form = new Form();
if ($id <= 0 || !$form->getFromDB($id)) {
    Html::displayNotFoundError();
}

Html::header($form->fields['name'], $_SERVER['PHP_SELF'], 'tools', Menu::class, 'form');

$inputTypes = Form::getInputTypeChoices();
$catalog    = FormField::getAttributeCatalog($form);
$fields     = (new FormField())->find(['plugin_assetflow_forms_id' => $id], 'sort_order ASC');

$saveUrl  = PLUGIN_ASSETFLOW_WEBDIR . '/front/builder.form.php';
$valueUrl = PLUGIN_ASSETFLOW_WEBDIR . '/front/builder_value.php';

/** Render <option>s. */
$opts = function (array $map, string $current, ?string $placeholder = null): string {
    $h = '';
    if ($placeholder !== null) {
        $h .= "<option value=''" . ($current === '' ? ' selected' : '') . ">" . htmlspecialchars($placeholder) . "</option>";
    }
    foreach ($map as $v => $l) {
        $h .= "<option value='" . htmlspecialchars((string)$v) . "'" . ((string)$current === (string)$v ? ' selected' : '') . ">"
            . htmlspecialchars((string)$l) . "</option>";
    }
    return $h;
};

/** One "input/target" row — picks one or several item types (assets, User, Group, …). */
$targetRow = function ($idx, array $v = []) use ($inputTypes): string {
    $selected = Form::fieldItemtypes($v);

    $h  = "<tr class='af-target-row' data-idx='" . $idx . "'>";
    $h .= "<td><select class='form-select' name='target[" . $idx . "][itemtypes][]' multiple size='4' style='min-width:220px;'>";
    foreach ($inputTypes as $val => $lbl) {
        $sel = in_array($val, $selected, true) ? ' selected' : '';
        $h .= "<option value='" . htmlspecialchars((string)$val) . "'" . $sel . ">" . htmlspecialchars((string)$lbl) . "</option>";
    }
    $h .= "</select></td>";
    $h .= "<td><select class='form-select' name='target[" . $idx . "][multiple]'>"
        . "<option value='1'" . ((int)($v['allow_multiple'] ?? 1) === 1 ? ' selected' : '') . ">" . __('wiele', 'assetflow') . "</option>"
        . "<option value='0'" . ((int)($v['allow_multiple'] ?? 1) === 0 ? ' selected' : '') . ">" . __('jeden', 'assetflow') . "</option></select></td>";
    $h .= "<td><input class='form-control' name='target[" . $idx . "][label]' value='" . htmlspecialchars((string)($v['label'] ?? '')) . "' placeholder='" . __('Etykieta', 'assetflow') . "'></td>";
    $h .= "<td class='text-center'><input type='checkbox' name='target[" . $idx . "][required]' value='1'" . ((int)($v['is_required'] ?? 0) ? ' checked' : '') . "></td>";
    $h .= "<td class='text-center' style='white-space:nowrap;'>"
        . "<button type='button' class='af-adv-toggle btn btn-sm btn-ghost-secondary' title='" . __('Więcej', 'assetflow') . "'><i class='ti ti-dots'></i></button> "
        . "<button type='button' class='af-del btn btn-sm btn-ghost-danger'><i class='ti ti-trash'></i></button></td>";
    $h .= "</tr>";

    $h .= "<tr class='af-adv-row' data-for='" . $idx . "' style='display:none;'><td colspan='5'><div class='af-adv-grid'>";
    $h .= "<span><b>" . __('zmienna', 'assetflow') . "</b>: <input class='form-control d-inline-block' style='width:130px;' name='target[" . $idx . "][var_name]' value='" . htmlspecialchars((string)($v['var_name'] ?? '')) . "' placeholder='np. grupa'> "
        . "<small class='text-secondary'>" . __('(użyj w akcji)', 'assetflow') . "</small></span>";
    $h .= "<label><input type='checkbox' name='target[" . $idx . "][feeds_recipient]' value='1'" . ((int)($v['feeds_recipient'] ?? 0) ? ' checked' : '') . "> " . __('wybrany użytkownik = odbiorca protokołu', 'assetflow') . "</label>";
    $h .= "<span>" . __('token protokołu', 'assetflow') . ": <input class='form-control d-inline-block' style='width:150px;' name='target[" . $idx . "][protocol_token]' value='" . htmlspecialchars((string)($v['protocol_token'] ?? '')) . "'></span>";
    $h .= "<span>" . __('podpowiedź', 'assetflow') . ": <input class='form-control d-inline-block' style='width:260px;' name='target[" . $idx . "][help_text]' value='" . htmlspecialchars((string)($v['help_text'] ?? '')) . "'></span>";
    $h .= "</div></td></tr>";
    return $h;
};

/** One "action" row (+ its hidden advanced row). */
$actionRow = function ($idx, array $v = []) use ($catalog, $opts): string {
    $mode = (string)($v['input_mode'] ?? 'select');
    $h  = "<tr class='af-action-row' data-idx='" . $idx . "'>";
    $h .= "<td><select class='af-field form-select' name='action[" . $idx . "][maps_to]'>"
        . $opts($catalog, (string)($v['maps_to'] ?? ''), __('— wybierz pole —', 'assetflow')) . "</select></td>";
    $h .= "<td><select class='af-mode form-select' name='action[" . $idx . "][input_mode]'>"
        . "<option value='select'" . ($mode === 'select' ? ' selected' : '') . ">" . __('operator wybiera', 'assetflow') . "</option>"
        . "<option value='fixed'" . ($mode === 'fixed' ? ' selected' : '') . ">" . __('wartość stała', 'assetflow') . "</option>"
        . "<option value='variable'" . ($mode === 'variable' ? ' selected' : '') . ">" . __('z pola (zmienna)', 'assetflow') . "</option></select></td>";
    $h .= "<td class='af-value' data-value='" . htmlspecialchars((string)($v['fixed_value'] ?? '')) . "'></td>";
    $h .= "<td><input class='form-control' name='action[" . $idx . "][label]' value='" . htmlspecialchars((string)($v['label'] ?? '')) . "' placeholder='" . __('Etykieta', 'assetflow') . "'></td>";
    $h .= "<td class='text-center' style='white-space:nowrap;'>"
        . "<button type='button' class='af-adv-toggle btn btn-sm btn-ghost-secondary' title='" . __('Więcej', 'assetflow') . "'><i class='ti ti-dots'></i></button> "
        . "<button type='button' class='af-del btn btn-sm btn-ghost-danger'><i class='ti ti-trash'></i></button></td>";
    $h .= "</tr>";

    $h .= "<tr class='af-adv-row' data-for='" . $idx . "' style='display:none;'><td colspan='5'><div class='af-adv-grid'>";
    $h .= "<label><input type='checkbox' name='action[" . $idx . "][required]' value='1'" . ((int)($v['is_required'] ?? 0) ? ' checked' : '') . "> " . __('wymagane', 'assetflow') . "</label>";
    $h .= "<label><input type='checkbox' name='action[" . $idx . "][feeds_recipient]' value='1'" . ((int)($v['feeds_recipient'] ?? 0) ? ' checked' : '') . "> " . __('zasila odbiorcę protokołu', 'assetflow') . "</label>";
    $h .= "<span>" . __('token protokołu', 'assetflow') . ": <input class='form-control d-inline-block' style='width:150px;' name='action[" . $idx . "][protocol_token]' value='" . htmlspecialchars((string)($v['protocol_token'] ?? '')) . "'></span>";
    $h .= "<span>" . __('podpowiedź', 'assetflow') . ": <input class='form-control d-inline-block' style='width:260px;' name='action[" . $idx . "][help_text]' value='" . htmlspecialchars((string)($v['help_text'] ?? '')) . "'></span>";
    // Condition: run this action only if a variable is filled / empty.
    $co = (string)($v['cond_op'] ?? '');
    $h .= "<span><b>" . __('warunek', 'assetflow') . "</b>: " . __('jeśli zmienna', 'assetflow')
        . " <input class='form-control d-inline-block' style='width:110px;' name='action[" . $idx . "][cond_var]' value='" . htmlspecialchars((string)($v['cond_var'] ?? '')) . "' placeholder='nazwa'> "
        . "<select class='form-select d-inline-block' style='width:150px;' name='action[" . $idx . "][cond_op]'>"
        . "<option value=''" . ($co === '' ? ' selected' : '') . ">" . __('(zawsze)', 'assetflow') . "</option>"
        . "<option value='filled'" . ($co === 'filled' ? ' selected' : '') . ">" . __('jest wypełniona', 'assetflow') . "</option>"
        . "<option value='empty'" . ($co === 'empty' ? ' selected' : '') . ">" . __('jest pusta', 'assetflow') . "</option>"
        . "</select></span>";
    $h .= "</div></td></tr>";
    return $h;
};

/** One "protocol-only" field row (collects a value for the document, not the asset). */
$protocolRow = function ($idx, array $v = []): string {
    $mode = (string)($v['input_mode'] ?? 'select');
    $h  = "<tr class='af-protocol-row' data-idx='" . $idx . "'>";
    $h .= "<td><input class='form-control' list='af-proto-tokens' name='protocol[" . $idx . "][token]' value='"
        . htmlspecialchars((string)($v['protocol_token'] ?? '')) . "' placeholder='" . __('token, np. contact_phone', 'assetflow') . "'></td>";
    $h .= "<td><select class='form-select' name='protocol[" . $idx . "][input_mode]'>"
        . "<option value='select'" . ($mode === 'select' ? ' selected' : '') . ">" . __('operator wpisuje', 'assetflow') . "</option>"
        . "<option value='fixed'" . ($mode === 'fixed' ? ' selected' : '') . ">" . __('wartość stała', 'assetflow') . "</option></select></td>";
    $h .= "<td><input class='form-control' name='protocol[" . $idx . "][fixed_value]' value='"
        . htmlspecialchars((string)($v['fixed_value'] ?? '')) . "' placeholder='" . __('(dla trybu „stała”)', 'assetflow') . "'></td>";
    $h .= "<td><input class='form-control' name='protocol[" . $idx . "][label]' value='"
        . htmlspecialchars((string)($v['label'] ?? '')) . "' placeholder='" . __('Etykieta', 'assetflow') . "'></td>";
    $h .= "<td class='text-center' style='white-space:nowrap;'>"
        . "<button type='button' class='af-adv-toggle btn btn-sm btn-ghost-secondary' title='" . __('Więcej', 'assetflow') . "'><i class='ti ti-dots'></i></button> "
        . "<button type='button' class='af-del btn btn-sm btn-ghost-danger'><i class='ti ti-trash'></i></button></td>";
    $h .= "</tr>";
    $h .= "<tr class='af-adv-row' data-for='" . $idx . "' style='display:none;'><td colspan='5'><div class='af-adv-grid'>";
    $h .= "<label><input type='checkbox' name='protocol[" . $idx . "][required]' value='1'" . ((int)($v['is_required'] ?? 0) ? ' checked' : '') . "> " . __('wymagane', 'assetflow') . "</label>";
    $h .= "<span>" . __('podpowiedź', 'assetflow') . ": <input class='form-control d-inline-block' style='width:280px;' name='protocol[" . $idx . "][help_text]' value='"
        . htmlspecialchars((string)($v['help_text'] ?? '')) . "'></span>";
    $h .= "</div></td></tr>";
    return $h;
};

// Split existing fields into targets / actions / protocol-only
$targets   = [];
$actions   = [];
$protocols = [];
foreach ($fields as $f) {
    $k = $f['field_kind'] ?? 'attribute';
    if ($k === 'target') {
        $targets[] = $f;
    } elseif ($k === 'protocol') {
        $protocols[] = $f;
    } else {
        $actions[] = $f;
    }
}

echo "<div class='af-builder' style='max-width:1040px;margin:16px auto;'>";
echo "<form id='af-builder-form' method='post' action='" . htmlspecialchars($saveUrl) . "' "
    . "data-valueurl='" . htmlspecialchars($valueUrl) . "' data-formid='" . $id . "'>";
echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
echo Html::hidden('forms_id', ['value' => $id]);

// ---- Header ----
echo "<div class='card'><div class='card-body'>";
echo "<div class='row g-3'>";
echo "<div class='col-md-6'><label class='form-label'>" . __('Nazwa formularza', 'assetflow') . "</label>"
    . "<input class='form-control' name='name' value='" . htmlspecialchars((string)$form->fields['name']) . "' required></div>";
echo "<div class='col-md-2'><label class='form-label'>" . __('Aktywny', 'assetflow') . "</label><br>"
    . "<input type='checkbox' name='is_active' value='1'" . ((int)($form->fields['is_active'] ?? 1) ? ' checked' : '') . "></div>";
$iconChoices = [
    'ti ti-clipboard-check' => 'Domyślna (clipboard)', 'ti ti-login' => 'Wydanie (login)',
    'ti ti-logout' => 'Zwrot (logout)', 'ti ti-tool' => 'Uszkodzenie (tool)',
    'ti ti-package' => 'Paczka', 'ti ti-truck-delivery' => 'Dostawa',
    'ti ti-arrows-exchange' => 'Wymiana', 'ti ti-device-laptop' => 'Sprzęt',
    'ti ti-replace' => 'Podmiana', 'ti ti-archive' => 'Archiwum', 'ti ti-users-group' => 'Grupa',
];
$curIcon = (string)($form->fields['icon'] ?? 'ti ti-clipboard-check');
echo "<div class='col-md-3'><label class='form-label'>" . __('Ikona', 'assetflow') . "</label>";
echo "<select class='form-select' name='icon'>";
$iconFound = false;
foreach ($iconChoices as $cls => $lbl) {
    $sel = ($cls === $curIcon) ? ' selected' : '';
    if ($sel !== '') { $iconFound = true; }
    echo "<option value='" . htmlspecialchars($cls) . "'" . $sel . ">" . htmlspecialchars($lbl) . "</option>";
}
if (!$iconFound && $curIcon !== '') {
    echo "<option value='" . htmlspecialchars($curIcon) . "' selected>" . htmlspecialchars($curIcon) . "</option>";
}
echo "</select></div>";
echo "<div class='col-md-1'><label class='form-label'>" . __('Kolor', 'assetflow') . "</label><br>"
    . "<input type='color' name='color' value='" . htmlspecialchars((string)($form->fields['color'] ?? '#4f46e5')) . "'></div>";
echo "<div class='col-12'><label class='form-label'>" . __('Opis', 'assetflow') . "</label>"
    . "<input class='form-control' name='comment' value='" . htmlspecialchars((string)($form->fields['comment'] ?? '')) . "'></div>";

// Protocol
if (Config::documentGeneratorAvailable()) {
    echo "<div class='col-md-3'><label class='form-label'>" . __('Generuj protokół', 'assetflow') . "</label><br>"
        . "<input type='checkbox' name='generate_protocol' value='1'" . ((int)($form->fields['generate_protocol'] ?? 0) ? ' checked' : '') . "></div>";
    echo "<div class='col-md-6'><label class='form-label'>" . __('Szablon protokołu', 'assetflow') . "</label>";
    \GlpiPlugin\Protokoly\Template::dropdown([
        'name'                => 'protocol_template_id',
        'value'               => (int)($form->fields['protocol_template_id'] ?? 0),
        'condition'           => ['is_active' => 1],
        'display_emptychoice' => true,
    ]);
    echo "</div>";
    echo "<div class='col-md-3'><label class='form-label'>" . __('Osobny na każdy sprzęt', 'assetflow') . "</label><br>"
        . "<input type='checkbox' name='protocol_split' value='1'" . ((int)($form->fields['protocol_split'] ?? 0) ? ' checked' : '') . "></div>";
}
echo "</div></div></div>";

// ---- Targets ----
echo "<div class='card mt-3'><div class='card-body'>";
echo "<h3 class='mb-2'><i class='ti ti-list-check'></i> " . __('Pola wyboru (sprzęt, użytkownik, grupa…)', 'assetflow') . "</h3>";
echo "<p class='text-secondary' style='margin-top:-6px;'>" . __('Jedno pole może łączyć kilka typów (np. Komputer + Monitor + Telefon). Możesz też dodać wybór Użytkownika, Grupy, Lokalizacji itp.', 'assetflow') . "</p>";
echo "<table class='table af-table'><thead><tr>"
    . "<th>" . __('Typy (Ctrl = kilka)', 'assetflow') . "</th><th style='width:110px;'>" . __('Ilość', 'assetflow') . "</th>"
    . "<th>" . __('Etykieta', 'assetflow') . "</th><th style='width:80px;'>" . __('Wymag.', 'assetflow') . "</th><th style='width:90px;'></th>"
    . "</tr></thead><tbody id='af-targets-body'>";
foreach ($targets as $t) {
    echo $targetRow((int)$t['id'], $t);
}
echo "</tbody></table>";
echo "<button type='button' id='af-add-target' class='btn btn-outline-info btn-sm'><i class='ti ti-plus'></i> " . __('Dodaj sprzęt', 'assetflow') . "</button>";
echo "</div></div>";

// ---- Actions ----
echo "<div class='card mt-3'><div class='card-body'>";
echo "<h3 class='mb-2'><i class='ti ti-bolt'></i> " . __('Co zrobić po wysłaniu (akcje)', 'assetflow') . "</h3>";
echo "<table class='table af-table'><thead><tr>"
    . "<th>" . __('Pole / atrybut', 'assetflow') . "</th><th style='width:170px;'>" . __('Tryb', 'assetflow') . "</th>"
    . "<th>" . __('Wartość', 'assetflow') . "</th><th>" . __('Etykieta', 'assetflow') . "</th><th style='width:80px;'></th>"
    . "</tr></thead><tbody id='af-actions-body'>";
foreach ($actions as $a) {
    echo $actionRow((int)$a['id'], $a);
}
echo "</tbody></table>";
echo "<button type='button' id='af-add-action' class='btn btn-outline-success btn-sm'><i class='ti ti-plus'></i> " . __('Dodaj akcję', 'assetflow') . "</button>";
echo "</div></div>";

// ---- Protocol-only fields (collected for the document, NOT written to the asset) ----
if (Config::documentGeneratorAvailable()) {
    echo "<div class='card mt-3'><div class='card-body'>";
    echo "<h3 class='mb-2'><i class='ti ti-file-pencil'></i> " . __('Pola tylko na protokół (nie zapisują się w sprzęcie)', 'assetflow') . "</h3>";
    echo "<p class='text-secondary' style='margin-top:-6px;'>"
        . __('Operator wpisze te dane przy wykonaniu — trafią TYLKO na dokument (np. opis uszkodzenia, telefon kontaktowy). „Token” to pole na wybranym szablonie — podpowiedzi z listy.', 'assetflow') . "</p>";

    $protocolTokens = Form::protocolTokenChoices((int)($form->fields['protocol_template_id'] ?? 0));
    echo "<datalist id='af-proto-tokens'>";
    foreach ($protocolTokens as $key => $lbl) {
        echo "<option value='" . htmlspecialchars($key) . "'>" . htmlspecialchars($lbl) . "</option>";
    }
    echo "</datalist>";

    echo "<table class='table af-table'><thead><tr>"
        . "<th>" . __('Token / pole protokołu', 'assetflow') . "</th><th style='width:160px;'>" . __('Tryb', 'assetflow') . "</th>"
        . "<th>" . __('Wartość stała', 'assetflow') . "</th><th>" . __('Etykieta', 'assetflow') . "</th><th style='width:90px;'></th>"
        . "</tr></thead><tbody id='af-protocols-body'>";
    foreach ($protocols as $p) {
        echo $protocolRow((int)$p['id'], $p);
    }
    echo "</tbody></table>";
    echo "<button type='button' id='af-add-protocol' class='btn btn-outline-warning btn-sm'><i class='ti ti-plus'></i> " . __('Dodaj pole protokołu', 'assetflow') . "</button>";
    echo "</div></div>";
}

// ---- Save ----
echo "<div class='mt-3 d-flex gap-2'>";
echo "<button type='submit' name='save' value='1' class='btn btn-primary btn-lg'><i class='ti ti-device-floppy'></i> " . __('Zapisz formularz', 'assetflow') . "</button>";
echo "<a href='" . $form->getRunUrl() . "' class='btn btn-outline-secondary'><i class='ti ti-player-play'></i> " . __('Uruchom', 'assetflow') . "</a>";
echo "<a href='" . Form::getSearchURL() . "' class='btn btn-link'>" . __('Lista formularzy', 'assetflow') . "</a>";
echo "</div>";

echo "</form>";

// ---- Row templates (used by builder.js for new rows) ----
echo "<template id='af-target-template'>" . $targetRow('__IDX__') . "</template>";
echo "<template id='af-action-template'>" . $actionRow('__IDX__') . "</template>";
echo "<template id='af-protocol-template'>" . $protocolRow('__IDX__') . "</template>";

echo "</div>";

echo "<script src='" . PLUGIN_ASSETFLOW_WEBDIR . "/js/builder.js?v=" . PLUGIN_ASSETFLOW_VERSION . "'></script>";

Html::footer();
