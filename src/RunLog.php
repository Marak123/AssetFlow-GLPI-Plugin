<?php

namespace GlpiPlugin\Assetflow;

use CommonDBTM;
use CommonGLPI;
use Html;
use Session;

/**
 * RunLog - audit trail of form executions: who ran which form, when, on what
 * assets, what changed and which protocol(s) were produced. Shown as a tab on
 * the Form ("Historia uruchomień").
 */
class RunLog extends CommonDBTM
{
    public static $rightname = 'plugin_assetflow_run';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_assetflow_runs';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Uruchomienie', 'Historia uruchomień', $nb, 'assetflow');
    }

    public static function getIcon()
    {
        return 'ti ti-history';
    }

    /**
     * Record one execution.
     *
     * @param array $assets  [['itemtype'=>, 'items_id'=>], ...]
     * @param array $summary [['itemtype'=>, 'items_id'=>, 'changes'=>[['label','value']]], ...]
     * @param int[] $docIds  generated protocol document ids
     */
    public static function record(int $formId, int $userId, array $assets, array $summary, array $docIds): void
    {
        global $DB;
        if (!$DB->tableExists(self::getTable())) {
            return;
        }
        $items = [];
        foreach ($assets as $a) {
            $items[] = $a['itemtype'] . ':' . (int)$a['items_id'];
        }
        (new self())->add([
            'plugin_assetflow_forms_id' => $formId,
            'users_id'                  => $userId,
            'items'                     => implode(', ', $items),
            'changes'                   => json_encode($summary, JSON_UNESCAPED_UNICODE),
            'protocol_ids'              => implode(',', array_map('intval', $docIds)),
            'date_creation'             => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Form) {
            $n = countElementsInTable(self::getTable(), ['plugin_assetflow_forms_id' => $item->getID()]);
            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $n);
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Form) {
            self::showForForm($item);
            return true;
        }
        return false;
    }

    /** Render the execution history table for a form. */
    public static function showForForm(Form $form): void
    {
        global $DB;

        $rows = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['plugin_assetflow_forms_id' => $form->getID()],
            'ORDER' => 'date_creation DESC',
            'LIMIT' => 300,
        ]);

        if (count($rows) === 0) {
            echo "<div class='alert alert-info'>" . __('Brak uruchomień tego formularza.', 'assetflow') . "</div>";
            return;
        }

        echo "<div class='table-responsive'><table class='tab_cadre_fixehov'>";
        echo "<tr>"
            . "<th>" . __('Data', 'assetflow') . "</th>"
            . "<th>" . __('Wykonał', 'assetflow') . "</th>"
            . "<th>" . __('Sprzęt', 'assetflow') . "</th>"
            . "<th>" . __('Zmiany', 'assetflow') . "</th>"
            . "<th>" . __('Protokół', 'assetflow') . "</th>"
            . "</tr>";

        foreach ($rows as $r) {
            echo "<tr>";
            echo "<td style='white-space:nowrap;'>" . Html::convDateTime($r['date_creation']) . "</td>";
            echo "<td>" . htmlspecialchars((string)getUserName((int)$r['users_id'])) . "</td>";
            echo "<td>" . self::renderItems((string)($r['items'] ?? '')) . "</td>";
            echo "<td>" . self::renderChanges((string)($r['changes'] ?? '')) . "</td>";
            echo "<td>" . self::renderProtocols((string)($r['protocol_ids'] ?? '')) . "</td>";
            echo "</tr>";
        }
        echo "</table></div>";
    }

    private static function renderItems(string $items): string
    {
        if ($items === '') {
            return '—';
        }
        $out = [];
        foreach (explode(',', $items) as $tok) {
            $tok = trim($tok);
            if ($tok === '' || strpos($tok, ':') === false) {
                continue;
            }
            [$itemtype, $iid] = explode(':', $tok, 2);
            $name = $itemtype;
            if (class_exists($itemtype)) {
                $obj = new $itemtype();
                if ($obj->getFromDB((int)$iid)) {
                    $link = method_exists($itemtype, 'getFormURLWithID') ? $itemtype::getFormURLWithID((int)$iid) : '';
                    $label = htmlspecialchars((string)($obj->fields['name'] ?? ('#' . (int)$iid)));
                    $out[] = $link ? "<a href='" . $link . "'>" . $label . "</a>" : $label;
                    continue;
                }
                $name = $itemtype::getTypeName(1);
            }
            $out[] = htmlspecialchars($name . ' #' . (int)$iid);
        }
        return implode('<br>', $out) ?: '—';
    }

    private static function renderChanges(string $json): string
    {
        $data = $json !== '' ? json_decode($json, true) : [];
        if (!is_array($data) || empty($data)) {
            return '—';
        }
        $out = [];
        foreach ($data as $asset) {
            foreach (($asset['changes'] ?? []) as $c) {
                $out[] = htmlspecialchars((string)($c['label'] ?? '')) . ': <b>' . htmlspecialchars((string)($c['value'] ?? '')) . '</b>';
            }
        }
        return $out ? implode('<br>', array_unique($out)) : '—';
    }

    private static function renderProtocols(string $ids): string
    {
        if ($ids === '') {
            return '—';
        }
        $out = [];
        foreach (explode(',', $ids) as $id) {
            $id = (int)$id;
            if ($id <= 0) {
                continue;
            }
            if (class_exists('GlpiPlugin\\Protokoly\\PluginDocument')) {
                $url = \GlpiPlugin\Protokoly\PluginDocument::getFormURLWithID($id);
                $out[] = "<a href='" . $url . "'><i class='ti ti-file-text'></i> #" . $id . "</a>";
            } else {
                $out[] = '#' . $id;
            }
        }
        return $out ? implode(' ', $out) : '—';
    }
}
