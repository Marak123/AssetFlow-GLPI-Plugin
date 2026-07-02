<?php

/**
 * AssetFlow - execute a form: collect target asset(s), apply attribute actions,
 * optionally hand off to the Protokoły plugin. CSRF handled by GLPI's listener.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\FormField;
use GlpiPlugin\Assetflow\ActionEngine;
use GlpiPlugin\Assetflow\Config;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_run', CREATE)) {
    throw new AccessDeniedHttpException();
}

if (!isset($_POST['run'])) {
    Html::back();
}

$formId = (int)($_POST['forms_id'] ?? 0);
$form = new Form();
if ($formId <= 0 || !$form->getFromDB($formId) || !$form->fields['is_active']) {
    Session::addMessageAfterRedirect(__('Nieprawidłowy formularz.', 'assetflow'), false, ERROR);
    Html::back();
}

$fields = (new FormField())->find(['plugin_assetflow_forms_id' => $formId], 'sort_order ASC');

// Target/input fields keyed by id; the POST is target[fid][itemtype][] now.
$targetFields = [];
foreach ($fields as $f) {
    if (($f['field_kind'] ?? 'attribute') === 'target') {
        $targetFields[(int)$f['id']] = $f;
    }
}
$assetTypeKeys = array_keys(Form::getAssetTypeChoices());

// The unified search field posts "Itemtype:id" in combo[fid][]; fold it into the
// per-type target[fid][itemtype][] structure so the rest handles it uniformly.
if (isset($_POST['combo']) && is_array($_POST['combo'])) {
    foreach ($_POST['combo'] as $fid => $vals) {
        foreach ((array)$vals as $val) {
            if (!is_string($val) || strpos($val, ':') === false) {
                continue;
            }
            [$it, $iid] = explode(':', $val, 2);
            if ($it !== '' && (int)$iid > 0) {
                $_POST['target'][(int)$fid][$it][] = (int)$iid;
            }
        }
    }
}

$assets             = [];
$inputUserRecipient = 0; // a User picker flagged "feeds recipient"
$inputUserFirst     = 0; // first User picked (fallback recipient)
$inputCf            = []; // protocol tokens from input pickers (User/Group/...)

if (isset($_POST['target']) && is_array($_POST['target'])) {
    foreach ($_POST['target'] as $fid => $byType) {
        $fid = (int)$fid;
        if (!isset($targetFields[$fid]) || !is_array($byType)) {
            continue;
        }
        $row     = $targetFields[$fid];
        $allowed = Form::fieldItemtypes($row);
        $tok     = trim((string)($row['protocol_token'] ?? ''));

        foreach ($byType as $itemtype => $ids) {
            if (!is_string($itemtype) || !in_array($itemtype, $allowed, true)) {
                continue;
            }
            foreach ((array)$ids as $iid) {
                $iid = (int)$iid;
                if ($iid <= 0) {
                    continue;
                }
                if (in_array($itemtype, $assetTypeKeys, true)) {
                    $assets[] = ['itemtype' => $itemtype, 'items_id' => $iid];
                } elseif ($itemtype === 'User') {
                    if ($inputUserFirst === 0) {
                        $inputUserFirst = $iid;
                    }
                    if ((int)($row['feeds_recipient'] ?? 0) === 1 && $inputUserRecipient === 0) {
                        $inputUserRecipient = $iid;
                    }
                }
                if ($tok !== '' && class_exists($itemtype) && !isset($inputCf[$tok])) {
                    $inputCf[$tok] = (string)\Dropdown::getDropdownName(getTableForItemType($itemtype), $iid);
                }
            }
        }
    }
}
if (isset($_POST['assets']) && is_array($_POST['assets'])) {
    $allowed = $form->getAllowedItemtypes();
    foreach ($_POST['assets'] as $type => $ids) {
        if (!in_array($type, $allowed, true)) {
            continue;
        }
        foreach ((array)$ids as $itemId) {
            $itemId = (int)$itemId;
            if ($itemId > 0) {
                $assets[] = ['itemtype' => $type, 'items_id' => $itemId];
            }
        }
    }
}

if (empty($assets)) {
    Session::addMessageAfterRedirect(__('Wybierz co najmniej jeden sprzęt.', 'assetflow'), false, ERROR);
    Html::back();
}

// Operator-chosen attribute values
$values = [];
if (isset($_POST['field']) && is_array($_POST['field'])) {
    foreach ($_POST['field'] as $fid => $val) {
        $values[(int)$fid] = is_array($val) ? reset($val) : $val;
    }
}

// Validate required fields (targets + select attributes)
foreach ($fields as $f) {
    if ((int)($f['is_required'] ?? 0) !== 1) {
        continue;
    }
    $fid = (int)$f['id'];
    if (($f['field_kind'] ?? 'attribute') === 'target') {
        $picked = 0;
        foreach ((array)($_POST['target'][$fid] ?? []) as $ids) {
            foreach ((array)$ids as $v) {
                if ((int)$v > 0) {
                    $picked++;
                }
            }
        }
        if ($picked === 0) {
            Session::addMessageAfterRedirect(sprintf(__('Pole wymagane: %s', 'assetflow'), $f['label']), false, ERROR);
            Html::back();
        }
    } elseif (($f['input_mode'] ?? 'select') === 'select') {
        $v = $values[$fid] ?? '';
        if ($v === '' || $v === '0' || $v === null) {
            $lbl = $f['label'] !== '' ? $f['label'] : FormField::labelForColumn(FormField::column($f['maps_to'] ?? ''));
            Session::addMessageAfterRedirect(sprintf(__('Pole wymagane: %s', 'assetflow'), $lbl), false, ERROR);
            Html::back();
        }
    }
}

// Build variables (var_name => picked value) from the input/picker fields.
$variables = [];
foreach ($targetFields as $fid => $row) {
    $vn = trim((string)($row['var_name'] ?? ''));
    if ($vn === '' || isset($variables[$vn])) {
        continue;
    }
    foreach ((array)($_POST['target'][$fid] ?? []) as $ids) {
        foreach ((array)$ids as $v) {
            if ((int)$v > 0) {
                $variables[$vn] = (int)$v;
                break 2;
            }
        }
    }
}

// Apply the form's actions to each asset; collect a change summary.
$applied = 0;
$summary = [];
foreach ($assets as $a) {
    $changes = ActionEngine::applyToAsset($form, $a['itemtype'], (int)$a['items_id'], $values, $variables);
    if ($changes === null) {
        continue;
    }
    $applied++;
    $summary[] = ['itemtype' => $a['itemtype'], 'items_id' => (int)$a['items_id'], 'changes' => $changes];
}

if ($applied === 0) {
    Session::addMessageAfterRedirect(__('Nie udało się wykonać formularza (sprawdź uprawnienia do sprzętu).', 'assetflow'), false, ERROR);
    Html::back();
}

// Determine the protocol recipient + custom tokens from the form's fields.
//  - recipient: a field flagged "feeds_recipient" wins, else the first users_id.
//  - protocol_token: each field's value is exposed as {{cf.<token>}} (FK → name).
$recipientId       = 0;
$recipientFromFlag = 0;
$protocolCf        = [];
foreach ($fields as $f) {
    if (($f['field_kind'] ?? 'attribute') === 'target') {
        continue;
    }
    $col  = FormField::column($f['maps_to'] ?? '');
    $mode = $f['input_mode'] ?? 'select';
    if ($mode === 'fixed') {
        $val = $f['fixed_value'] ?? '';
    } elseif ($mode === 'variable') {
        $val = $variables[trim((string)($f['fixed_value'] ?? ''))] ?? '';
    } else {
        $val = $values[(int)$f['id']] ?? '';
    }

    if ($col === 'users_id' && (int)$val > 0) {
        if ((int)($f['feeds_recipient'] ?? 0) === 1 && $recipientFromFlag === 0) {
            $recipientFromFlag = (int)$val;
        }
        if ($recipientId === 0) {
            $recipientId = (int)$val;
        }
    }

    $token = trim((string)($f['protocol_token'] ?? ''));
    if ($token !== '' && $val !== '' && $val !== null) {
        if (FormField::widgetKind($form, $col) === 'fk') {
            $cls = FormField::fkClass($col);
            if ($cls && class_exists($cls)) {
                $val = (string)\Dropdown::getDropdownName(getTableForItemType($cls), (int)$val);
            }
        }
        $protocolCf[$token] = (string)$val;
    }
}
if ($recipientFromFlag > 0) {
    $recipientId = $recipientFromFlag;
}

// User PICKER fields also feed the recipient + custom tokens.
if ($recipientFromFlag === 0 && $inputUserRecipient > 0) {
    $recipientId = $inputUserRecipient;
} elseif ($recipientId === 0 && $inputUserFirst > 0) {
    $recipientId = $inputUserFirst;
}
$protocolCf = $protocolCf + $inputCf;

// Last resort: the user now assigned on the first asset (a handover just set it)
// becomes the recipient (the person taking over), whatever path put it there.
if ($recipientId === 0 && !empty($assets)) {
    $fa = $assets[0];
    if (class_exists($fa['itemtype'])) {
        $obj = new $fa['itemtype']();
        if ($obj->getFromDB((int)$fa['items_id']) && !empty($obj->fields['users_id'])) {
            $recipientId = (int)$obj->fields['users_id'];
        }
    }
}

// Group for the protocol ({{group.name}} / {{group.completename}}): the
// document tokens are fed from customFields, NOT auto-read from the asset. So for
// a departmental handover, read the group now on the first asset (NORMAL, else TECH)
// and expose it. A protocol field with token "group_name" still wins (set above).
if (!isset($protocolCf['group_name']) && !empty($assets)) {
    $fa = $assets[0];
    $gi = new \Group_Item();
    foreach ([\Group_Item::GROUP_TYPE_NORMAL, \Group_Item::GROUP_TYPE_TECH] as $gtype) {
        foreach ($gi->find(['itemtype' => $fa['itemtype'], 'items_id' => (int)$fa['items_id'], 'type' => $gtype]) as $lnk) {
            $g = new \Group();
            if ($g->getFromDB((int)$lnk['groups_id'])) {
                $protocolCf['group_name']         = (string)($g->fields['name'] ?? '');
                $protocolCf['group_completename'] = (string)($g->fields['completename'] ?? $g->fields['name'] ?? '');
                break 2;
            }
        }
    }
}

// Optional protocol generation — INLINE via the Protokoły "Generator" service.
// The document is created automatically (no hand-off to the wizard). Because the
// asset attributes were already applied above, the protocol reflects the NEW
// state (e.g. the just-set user / location).
$wantsProtocol = isset($_POST['generate_protocol'])
    && (int)($form->fields['generate_protocol'] ?? 0) === 1
    && Config::protocolIntegrationEnabled()
    && Config::documentGeneratorAvailable();

$docIds = [];
if ($wantsProtocol) {
    $docDate = (string)($_POST['document_date'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $docDate)) {
        $docDate = date('Y-m-d');
    }

    $templateId = (int)($form->fields['protocol_template_id'] ?? 0);
    $tpl = new \GlpiPlugin\Protokoly\Template();
    if ($templateId > 0 && $tpl->getFromDB($templateId) && $tpl->fields['is_active']) {
        $tfields = (new \GlpiPlugin\Protokoly\TemplateField())->find(
            ['plugin_protokoly_templates_id' => $templateId],
            'sort_order ASC'
        );
        $issuerId = (int)Session::getLoginUserID();
        $perAsset = (int)($form->fields['protocol_split'] ?? 0) === 1;

        // For RETURN templates, auto-resolve the handover protocol number(s) of the
        // returned assets → {{previous_protocol}} (same lookup as the Protokoły wizard).
        $isReturn = ($tpl->fields['document_type'] ?? '') === 'return';

        // One document for all assets, or one per asset.
        $batches = $perAsset ? array_map(fn($a) => [$a], $assets) : [$assets];
        foreach ($batches as $batch) {
            $prev = '';
            if ($isReturn) {
                $nums = [];
                foreach ($batch as $a) {
                    $h = \GlpiPlugin\Protokoly\PluginDocument::findHandoverProtocolForAsset(
                        $a['itemtype'],
                        (int)$a['items_id']
                    );
                    if ($h !== null && $h !== '') {
                        $nums[] = $h;
                    }
                }
                $prev = \GlpiPlugin\Protokoly\Generator::formatPreviousProtocol($tpl, $nums);
            }
            $newId = \GlpiPlugin\Protokoly\Generator::generate(
                $tpl, $tfields, $batch, $recipientId, $issuerId, $docDate, '', $prev, $protocolCf
            );
            if ($newId) {
                $docIds[] = (int)$newId;
            }
        }
    } else {
        Session::addMessageAfterRedirect(__('Nie wskazano aktywnego szablonu protokołu.', 'assetflow'), false, WARNING);
    }
}

// Audit trail: who ran the form, on what, what changed, which protocols.
\GlpiPlugin\Assetflow\RunLog::record($form->getID(), (int)Session::getLoginUserID(), $assets, $summary, $docIds);

// ---- Result page: summary of what changed + the protocol (no jump to the asset) ----
Html::header($form->fields['name'], $_SERVER['PHP_SELF'], 'tools', \GlpiPlugin\Assetflow\Menu::class, 'run');

echo "<div class='af-result' style='max-width:1000px;margin:16px auto;'>";

echo "<div class='card mb-3'><div class='card-body'>";
echo "<div class='d-flex align-items-center justify-content-between flex-wrap' style='gap:10px;'>";
echo "<h2 class='m-0'><i class='ti ti-circle-check text-green'></i> "
    . sprintf(__('Wykonano: %s', 'assetflow'), htmlspecialchars($form->fields['name'])) . "</h2>";
echo "<div class='btn-list'>";
echo "<a href='" . PLUGIN_ASSETFLOW_WEBDIR . "/front/run.php?id=" . (int)$form->getID()
    . "' class='btn btn-primary'><i class='ti ti-rotate'></i> " . __('Wypełnij ponownie', 'assetflow') . "</a>";
echo "<a href='" . PLUGIN_ASSETFLOW_WEBDIR . "/front/menu.php' class='btn btn-outline-secondary'><i class='ti ti-list'></i> "
    . __('Inny formularz', 'assetflow') . "</a>";
echo "</div></div>";
echo "<p class='text-secondary mt-2 mb-0'>"
    . sprintf(_n('Zmieniono %d sprzęt.', 'Zmieniono %d sprzętów.', $applied, 'assetflow'), $applied) . "</p>";
echo "</div></div>";

foreach ($summary as $s) {
    $cls       = $s['itemtype'];
    $assetName = '#' . $s['items_id'];
    $assetUrl  = '';
    $typeName  = $cls;
    if (class_exists($cls)) {
        $typeName = $cls::getTypeName(1);
        $obj = new $cls();
        if ($obj->getFromDB($s['items_id'])) {
            $assetName = (string)($obj->fields['name'] ?? $assetName);
            $assetUrl  = $cls::getFormURLWithID($s['items_id']);
        }
    }

    echo "<div class='card mb-2'><div class='card-body'>";
    echo "<div style='font-weight:700;margin-bottom:6px;'><i class='ti ti-device-desktop'></i> ";
    echo $assetUrl ? ("<a href='" . $assetUrl . "'>" . htmlspecialchars($assetName) . "</a>") : htmlspecialchars($assetName);
    echo " <span class='text-secondary' style='font-weight:400;'>(" . htmlspecialchars($typeName) . ")</span></div>";
    if (empty($s['changes'])) {
        echo "<div class='text-secondary'>" . __('Brak zmian (sprawdź akcje formularza).', 'assetflow') . "</div>";
    } else {
        echo "<table class='table table-sm mb-0'><tbody>";
        foreach ($s['changes'] as $c) {
            echo "<tr><td style='width:40%;font-weight:600;'>" . htmlspecialchars($c['label']) . "</td>";
            echo "<td><i class='ti ti-arrow-right text-secondary'></i> " . htmlspecialchars($c['value']) . "</td></tr>";
        }
        echo "</tbody></table>";
    }
    echo "</div></div>";
}

if (!empty($docIds)) {
    $dgWeb = \Plugin::getWebDir('protokoly');
    echo "<div class='card mb-2'><div class='card-body'>";
    echo "<h3 class='mb-2'><i class='ti ti-file-text'></i> "
        . _n('Wygenerowany protokół', 'Wygenerowane protokoły', count($docIds), 'assetflow') . "</h3>";
    foreach ($docIds as $did) {
        $docUrl = \GlpiPlugin\Protokoly\PluginDocument::getFormURLWithID($did);
        $dlUrl  = $dgWeb . '/front/download.php?id=' . $did;
        echo "<div class='mb-2 btn-list'>";
        echo "<a href='" . $docUrl . "' class='btn btn-sm btn-outline-primary'><i class='ti ti-external-link'></i> "
            . __('Otwórz dokument', 'assetflow') . "</a>";
        echo "<a href='" . $dlUrl . "' target='_blank' class='btn btn-sm btn-outline-secondary'><i class='ti ti-download'></i> PDF</a>";
        echo "</div>";
        echo "<iframe src='" . htmlspecialchars($dlUrl) . "' title='protokół' "
            . "style='width:100%;height:70vh;min-height:480px;border:1px solid var(--tblr-border-color,#d1d5db);border-radius:8px;background:#525659;'></iframe>";
    }
    echo "</div></div>";
} elseif ($wantsProtocol) {
    echo "<div class='alert alert-warning'>"
        . __('Protokół nie został wygenerowany — sprawdź szablon w ustawieniach formularza.', 'assetflow') . "</div>";
}

echo "</div>";
Html::footer();
