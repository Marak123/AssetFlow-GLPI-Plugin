<?php

/**
 * AssetFlow - AJAX search across SEVERAL item types at once (unified picker).
 * Powers the "one field, all tabs" combined search in the runner.
 * Returns select2 JSON: {"results":[{"id":"Itemtype:id","text":"…"}]}.
 */

use GlpiPlugin\Assetflow\Form;

Session::checkLoginUser();

header('Content-Type: application/json; charset=UTF-8');

if (!Session::haveRight('plugin_assetflow_run', CREATE) && !Session::haveRight('plugin_assetflow_form', READ)) {
    echo json_encode(['results' => []]);
    return;
}

global $DB;

$typesRaw = (string)($_GET['types'] ?? '');
$q        = trim((string)($_GET['q'] ?? ''));
$allowed  = array_keys(Form::getInputTypeChoices());

// Only honour types the form builder can actually offer.
$types = [];
foreach (explode(',', $typesRaw) as $t) {
    $t = trim($t);
    if ($t !== '' && in_array($t, $allowed, true) && class_exists($t)) {
        $types[] = $t;
    }
}

$results      = [];
$limitPerType = 20;

foreach ($types as $itemtype) {
    $table = getTableForItemType($itemtype);
    if ($table === '' || !$DB->tableExists($table)) {
        continue;
    }

    // Searchable text columns actually present on this table.
    $textCols = [];
    foreach (['name', 'serial', 'otherserial', 'realname', 'firstname'] as $c) {
        if ($DB->fieldExists($table, $c)) {
            $textCols[] = $c;
        }
    }

    $where = [];
    if ($q !== '' && !empty($textCols)) {
        $or = [];
        foreach ($textCols as $c) {
            $or[] = [$c => ['LIKE', '%' . $q . '%']];
        }
        $where[] = ['OR' => $or];
    }
    if ($DB->fieldExists($table, 'is_deleted')) {
        $where['is_deleted'] = 0;
    }
    if ($DB->fieldExists($table, 'is_template')) {
        $where['is_template'] = 0;
    }

    // Custom assets share glpi_assets_assets — restrict to this definition.
    if (preg_match('/^Glpi\\\\CustomAsset\\\\(.+)Asset$/', $itemtype, $m)
        && $DB->fieldExists($table, 'assets_assetdefinitions_id')) {
        $defRow = $DB->request([
            'SELECT' => 'id',
            'FROM'   => 'glpi_assets_assetdefinitions',
            'WHERE'  => ['system_name' => $m[1]],
            'LIMIT'  => 1,
        ])->current();
        if ($defRow) {
            $where['assets_assetdefinitions_id'] = (int)$defRow['id'];
        }
    }

    // Entity scope (when the table is entity-aware).
    if ($DB->fieldExists($table, 'entities_id')) {
        $ent = getEntitiesRestrictCriteria($table);
        if (!empty($ent)) {
            $where[] = $ent;
        }
    }

    $orderCol  = $DB->fieldExists($table, 'name') ? 'name' : 'id';
    $typeLabel = $itemtype::getTypeName(1);

    foreach ($DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => $orderCol, 'LIMIT' => $limitPerType]) as $row) {
        $label = trim((string)($row['name'] ?? ''));
        if ($label === '' && isset($row['realname'])) {
            $label = trim((string)($row['realname'] ?? '') . ' ' . (string)($row['firstname'] ?? ''));
        }
        if ($label === '') {
            $label = '#' . (int)$row['id'];
        }
        if (!empty($row['serial'])) {
            $label .= ' · ' . $row['serial'];
        } elseif (!empty($row['otherserial'])) {
            $label .= ' · ' . $row['otherserial'];
        }
        $results[] = [
            'id'   => $itemtype . ':' . (int)$row['id'],
            'text' => $label . '  —  ' . $typeLabel,
        ];
    }
}

echo json_encode(['results' => $results]);
