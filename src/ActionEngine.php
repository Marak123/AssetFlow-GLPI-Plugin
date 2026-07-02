<?php

namespace GlpiPlugin\Assetflow;

use Session;

/**
 * ActionEngine - applies an AssetFlow form's ATTRIBUTE fields to a target asset.
 * Each attribute field maps to an asset column (maps_to); the value comes from
 * the operator (select mode) or the field's fixed_value (fixed mode).
 * GLPI's own history records the changes.
 */
class ActionEngine
{
    /**
     * Apply the form's actions to a single asset.
     *
     * @param array $values    field_id => operator-posted value (select-mode actions)
     * @param array $variables var_name => value picked in an input field
     * @return array|null      list of applied changes [['label'=>,'value'=>], ...]
     *                         (empty = nothing to change); null on error/denied
     */
    public static function applyToAsset(Form $form, string $itemtype, int $itemsId, array $values, array $variables = []): ?array
    {
        global $DB;

        if (!is_string($itemtype) || !class_exists($itemtype) || $itemsId <= 0) {
            return null;
        }

        $asset = new $itemtype();
        if (!$asset->getFromDB($itemsId)) {
            return null;
        }

        if (!$asset->can($itemsId, UPDATE)) {
            Session::addMessageAfterRedirect(
                sprintf(__('Brak uprawnień do modyfikacji: %s (#%d)', 'assetflow'), $itemtype::getTypeName(1), $itemsId),
                false,
                ERROR
            );
            return null;
        }

        $table  = $asset->getTable();
        $fields = (new FormField())->find(['plugin_assetflow_forms_id' => $form->getID()], 'sort_order ASC');

        $update       = ['id' => $itemsId];
        $groupActions = []; // Group_Item type => groups_id
        $changes      = []; // for the result summary

        foreach ($fields as $f) {
            if (($f['field_kind'] ?? 'attribute') === 'target') {
                continue;
            }

            // Condition: run this action only if a variable is filled / empty.
            $condVar = trim((string)($f['cond_var'] ?? ''));
            $condOp  = (string)($f['cond_op'] ?? '');
            if ($condVar !== '' && $condOp !== '') {
                $cv     = $variables[$condVar] ?? '';
                $filled = ($cv !== '' && $cv !== '0' && $cv !== 0 && $cv !== null);
                if (($condOp === 'filled' && !$filled) || ($condOp === 'empty' && $filled)) {
                    continue;
                }
            }

            // Value source: fixed / from a variable / operator-picked.
            $mode = $f['input_mode'] ?? 'select';
            if ($mode === 'fixed') {
                $val = $f['fixed_value'] ?? '';
            } elseif ($mode === 'variable') {
                $val = $variables[trim((string)($f['fixed_value'] ?? ''))] ?? null;
            } else {
                $val = $values[$f['id']] ?? null;
            }
            if ($val === null || $val === '') {
                continue;
            }

            $maps = $f['maps_to'] ?? '';

            // Virtual group actions (GLPI 11 glpi_groups_items relation).
            if (isset(FormField::VIRTUAL[$maps])) {
                $gid = (int)$val;
                if ($gid > 0) {
                    $type = ($maps === '__group_tech__') ? 2 : 1;
                    $groupActions[$type] = $gid;
                    $changes[] = [
                        'label' => ($f['label'] ?? '') !== '' ? $f['label'] : FormField::labelForColumn($maps),
                        'value' => (string)\Dropdown::getDropdownName('glpi_groups', $gid),
                    ];
                }
                continue;
            }

            $col = FormField::column($maps);
            if ($col === '' || $col === 'none' || !$DB->fieldExists($table, $col)) {
                continue;
            }

            $wkind = FormField::widgetKind($form, $col);
            if ($wkind === 'fk' || $wkind === 'bool') {
                $val = (int)$val;
            }
            if ($col === 'comment') {
                $existing = (string)($asset->fields['comment'] ?? '');
                $val = ($existing !== '') ? ($existing . "\n" . $val) : $val;
            }

            $update[$col] = $val;
            $changes[] = [
                'label' => ($f['label'] ?? '') !== '' ? $f['label'] : FormField::labelForColumn($col),
                'value' => self::displayValue($col, $wkind, $val),
            ];
        }

        $ok = true;
        if (count($update) > 1) {
            $ok = (bool)$asset->update($update);
        }
        foreach ($groupActions as $type => $gid) {
            self::assignGroup($itemtype, $itemsId, $gid, (int)$type);
        }

        // Stamp the asset's native history so it's clear the change came from a form
        // (alongside GLPI's own per-field history from update()).
        if ($ok && (count($update) > 1 || !empty($groupActions))) {
            \Log::history(
                $itemsId,
                $itemtype,
                [0, '', sprintf(__('Zmiana wykonana przez formularz AssetFlow: %s', 'assetflow'), (string)($form->fields['name'] ?? ''))],
                '',
                \Log::HISTORY_LOG_SIMPLE_MESSAGE
            );
        }

        return $ok ? $changes : null;
    }

    /** Human-readable value for the summary (FK → name). */
    private static function displayValue(string $col, string $wkind, $val): string
    {
        if ($wkind === 'fk') {
            $cls = FormField::fkClass($col);
            if ($cls && class_exists($cls)) {
                return (string)\Dropdown::getDropdownName(getTableForItemType($cls), (int)$val);
            }
        }
        if ($wkind === 'bool') {
            return (int)$val ? __('Tak') : __('Nie');
        }
        return (string)$val;
    }

    /**
     * Assign an asset to a group (GLPI 11 glpi_groups_items relation), replacing
     * any existing group of the same type ($type: 1 = group, 2 = responsible group).
     */
    private static function assignGroup(string $itemtype, int $itemsId, int $groupId, int $type): void
    {
        $gi = new \Group_Item();
        foreach ($gi->find(['itemtype' => $itemtype, 'items_id' => $itemsId, 'type' => $type]) as $row) {
            $gi->delete(['id' => (int)$row['id']], true);
        }
        $gi->add([
            'groups_id' => $groupId,
            'itemtype'  => $itemtype,
            'items_id'  => $itemsId,
            'type'      => $type,
        ]);
    }
}
