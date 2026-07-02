<?php

namespace GlpiPlugin\Assetflow;

use CommonDBTM;
use Dropdown;
use Html;
use Session;

/**
 * Form - a configurable action-form applied to assets.
 * Table: glpi_plugin_assetflow_forms (auto-derived).
 */
class Form extends CommonDBTM
{
    static $rightname = 'plugin_assetflow_form';
    public $dohistory = true;

    static function getTypeName($nb = 0)
    {
        return _n('Formularz', 'Formularze', $nb, 'assetflow');
    }

    static function getIcon()
    {
        return 'ti ti-clipboard-check';
    }

    function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(FormField::class, $ong, $options);
        $this->addStandardTab(RunLog::class, $ong, $options);
        return $ong;
    }

    /**
     * Issuable asset types (core + user-assignable), [itemtype => label].
     */
    static function getAssetTypeChoices(): array
    {
        global $CFG_GLPI, $DB;

        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $candidates = ['Computer', 'Monitor', 'Phone', 'Printer', 'Peripheral', 'NetworkEquipment'];
        foreach (($CFG_GLPI['linkuser_types'] ?? []) as $itemtype) {
            if (is_string($itemtype) && !in_array($itemtype, $candidates, true)) {
                $candidates[] = $itemtype;
            }
        }

        $choices = [];
        foreach ($candidates as $itemtype) {
            if (is_string($itemtype) && class_exists($itemtype) && is_subclass_of($itemtype, CommonDBTM::class)) {
                $choices[$itemtype] = $itemtype::getTypeName(1);
            }
        }

        // GLPI 11 custom assets (Glpi\CustomAsset\<system_name>Asset) — these are
        // separate "tabs" not present in linkuser_types; offer them too.
        if (isset($DB) && $DB->tableExists('glpi_assets_assetdefinitions')) {
            foreach ($DB->request(['FROM' => 'glpi_assets_assetdefinitions']) as $def) {
                $sys = (string)($def['system_name'] ?? '');
                if ($sys === '') {
                    continue;
                }
                $cls = 'Glpi\\CustomAsset\\' . $sys . 'Asset';
                if (class_exists($cls) && !isset($choices[$cls])) {
                    $choices[$cls] = $cls::getTypeName(1);
                }
            }
        }

        $cache = $choices;
        return $cache;
    }

    /**
     * Choices for an input/picker field: asset types PLUS common GLPI item types
     * (User, Group, Location, ...). Lets a form field pick anything selectable.
     *
     * @return array<string,string> [itemtype => label]
     */
    static function getInputTypeChoices(): array
    {
        $choices = self::getAssetTypeChoices();
        $extra = ['User', 'Group', 'Location', 'Manufacturer', 'Supplier', 'State', 'Budget', 'Contract', 'Entity'];
        foreach ($extra as $itemtype) {
            if (class_exists($itemtype) && is_subclass_of($itemtype, CommonDBTM::class) && !isset($choices[$itemtype])) {
                $choices[$itemtype] = $itemtype::getTypeName(1);
            }
        }
        return $choices;
    }

    /**
     * The item types a target/input field offers (supports several at once).
     * Reads the JSON `target_itemtypes`; falls back to the single legacy column.
     *
     * @return string[]
     */
    static function fieldItemtypes(array $field): array
    {
        $raw  = (string)($field['target_itemtypes'] ?? '');
        $list = $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($list) || empty($list)) {
            $single = (string)($field['target_itemtype'] ?? '');
            $list = $single !== '' ? [$single] : [];
        }
        return array_values(array_filter($list, fn($t) => is_string($t) && class_exists($t)));
    }

    /**
     * Fillable protocol tokens for a "protocol-only" field, keyed by the
     * protokoly customFields KEY → friendly label. The well-known tokens
     * are always offered; any {{cf.<x>}} actually used in the selected template is
     * added so the list reflects that template.
     *
     * @return array<string,string>
     */
    static function protocolTokenChoices(int $templateId = 0): array
    {
        $choices = [
            'damage_description' => 'Opis uszkodzenia  ({{damage_description}})',
            'activity'           => 'Wykonywana czynność  ({{activity}})',
            'event_date'         => 'Data zdarzenia  ({{event_date}})',
            'contact_name'       => 'Kontakt — nazwa  ({{contact.name}})',
            'contact_phone'      => 'Kontakt — telefon  ({{contact.phone}})',
            'contact_email'      => 'Kontakt — e-mail  ({{contact.email}})',
            'operator'           => 'Operator / pracownik  ({{operator}})',
            'photo_doc'          => 'Dokumentacja foto  ({{photo_doc}})',
            'group_name'         => 'Grupa / dział  ({{group.name}})',
            'group_completename' => 'Grupa — pełna nazwa  ({{group.completename}})',
        ];

        // Add any custom {{cf.<key>}} that the chosen template actually uses.
        if ($templateId > 0 && class_exists('GlpiPlugin\\Protokoly\\TemplateField')) {
            $tf = new \GlpiPlugin\Protokoly\TemplateField();
            foreach ($tf->find(['plugin_protokoly_templates_id' => $templateId]) as $row) {
                $text = (string)($row['token'] ?? '') . ' ' . (string)($row['default_value'] ?? '');
                if (preg_match_all('/\{\{\s*cf\.([a-zA-Z0-9_]+)\s*\}\}/', $text, $m)) {
                    foreach ($m[1] as $key) {
                        if (!isset($choices[$key])) {
                            $choices[$key] = $key . '  (własny: {{cf.' . $key . '}})';
                        }
                    }
                }
            }
        }
        return $choices;
    }

    /**
     * Item types this form applies to ([] = all detected).
     * @return string[]
     */
    function getAllowedItemtypes(): array
    {
        $raw = $this->fields['itemtypes'] ?? '';
        $list = $raw !== '' ? json_decode((string)$raw, true) : [];
        if (!is_array($list) || empty($list)) {
            return array_keys(self::getAssetTypeChoices());
        }
        return $list;
    }

    function getRunUrl(): string
    {
        return PLUGIN_ASSETFLOW_WEBDIR . '/front/run.php?id=' . (int)$this->getID();
    }

    function rawSearchOptions()
    {
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = ['id' => '1', 'table' => $this->getTable(), 'field' => 'name', 'name' => __('Nazwa', 'assetflow'), 'datatype' => 'itemlink', 'itemtype' => self::class, 'massiveaction' => false];
        $tab[] = ['id' => '2', 'table' => $this->getTable(), 'field' => 'is_active', 'name' => __('Aktywny', 'assetflow'), 'datatype' => 'bool'];
        $tab[] = ['id' => '3', 'table' => $this->getTable(), 'field' => 'generate_protocol', 'name' => __('Generuje protokół', 'assetflow'), 'datatype' => 'bool'];
        $tab[] = ['id' => '4', 'table' => $this->getTable(), 'field' => 'comment', 'name' => __('Komentarz', 'assetflow'), 'datatype' => 'text'];
        $tab[] = ['id' => '80', 'table' => 'glpi_entities', 'field' => 'completename', 'name' => \Entity::getTypeName(1), 'datatype' => 'dropdown'];
        $tab[] = ['id' => '30', 'table' => $this->getTable(), 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        return $tab;
    }

    function showForm($ID, $options = [])
    {
        $this->initForm($ID, $options);
        $this->showFormHeader($options);

        // Name + active
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Nazwa', 'assetflow') . "</td>";
        echo "<td>" . Html::input('name', ['value' => $this->fields['name'] ?? '', 'size' => 40]) . "</td>";
        echo "<td>" . __('Aktywny', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showYesNo('is_active', $this->fields['is_active'] ?? 1);
        echo "</td>";
        echo "</tr>";

        // Allowed itemtypes + allow multiple
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Typy sprzętu (puste = wszystkie)', 'assetflow') . "</td>";
        echo "<td>";
        $selected = ($ID > 0) ? $this->getAllowedItemtypesRaw() : [];
        Dropdown::showFromArray('itemtypes', self::getAssetTypeChoices(), [
            'values'   => $selected,
            'multiple' => true,
            'width'    => '100%',
        ]);
        echo "</td>";
        echo "<td>" . __('Wiele sztuk naraz', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showYesNo('allow_multiple', $this->fields['allow_multiple'] ?? 1);
        echo "</td>";
        echo "</tr>";

        // Icon + color
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Ikona (klasa Tabler)', 'assetflow') . "</td>";
        echo "<td>" . Html::input('icon', ['value' => $this->fields['icon'] ?? 'ti ti-clipboard-check', 'size' => 30]) . "</td>";
        echo "<td>" . __('Kolor', 'assetflow') . "</td>";
        echo "<td><input type='color' name='color' value='" . htmlspecialchars($this->fields['color'] ?? '#4f46e5') . "'></td>";
        echo "</tr>";

        // Protocol integration
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Generuj protokół (Protokoły)', 'assetflow') . "</td>";
        echo "<td>";
        if (Config::documentGeneratorAvailable()) {
            Dropdown::showYesNo('generate_protocol', $this->fields['generate_protocol'] ?? 0);
        } else {
            echo "<em>" . __('Plugin „Protokoły" nieaktywny', 'assetflow') . "</em>";
            echo Html::hidden('generate_protocol', ['value' => 0]);
        }
        echo "</td>";
        echo "<td>" . __('Szablon protokołu', 'assetflow') . "</td>";
        echo "<td>";
        if (Config::documentGeneratorAvailable()) {
            Dropdown::show(\GlpiPlugin\Protokoly\Template::class, [
                'name'                => 'protocol_template_id',
                'value'               => $this->fields['protocol_template_id'] ?? 0,
                'condition'           => ['is_active' => 1],
                'display_emptychoice' => true,
            ]);
        } else {
            echo "—";
        }
        echo "</td>";
        echo "</tr>";

        // Protocol options (only meaningful when generate_protocol = yes)
        if (Config::documentGeneratorAvailable()) {
            echo "<tr class='tab_bg_1'>";
            echo "<td>" . __('Protokół: osobny na każdy sprzęt', 'assetflow') . "</td>";
            echo "<td>";
            Dropdown::showYesNo('protocol_split', $this->fields['protocol_split'] ?? 0);
            echo " <span class='af-hint' style='opacity:.7;'>" . __('Nie = jeden protokół na cały formularz.', 'assetflow') . "</span>";
            echo "</td>";
            echo "<td>" . __('Generuje po wysłaniu', 'assetflow') . "</td>";
            echo "<td><em style='opacity:.7;'>" . __('Protokół powstaje automatycznie (bez przekierowania).', 'assetflow') . "</em></td>";
            echo "</tr>";
        }

        // Comment
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Komentarz', 'assetflow') . "</td>";
        echo "<td colspan='3'><textarea name='comment' cols='80' rows='2'>" . htmlspecialchars($this->fields['comment'] ?? '') . "</textarea></td>";
        echo "</tr>";

        // Builder + run links
        if ($ID > 0) {
            $builderUrl = PLUGIN_ASSETFLOW_WEBDIR . '/front/builder.php?id=' . (int)$ID;
            echo "<tr class='tab_bg_1'>";
            echo "<td>" . __('Kreator', 'assetflow') . "</td>";
            echo "<td colspan='3'>";
            echo "<a href='" . $builderUrl . "' class='btn btn-primary'><i class='ti ti-layout-grid-add'></i> "
                . __('Otwórz kreator (pola + akcje)', 'assetflow') . "</a> ";
            echo "<a href='" . $this->getRunUrl() . "' class='btn btn-outline-secondary'><i class='ti ti-player-play'></i> "
                . __('Uruchom', 'assetflow') . "</a>";
            echo "</td>";
            echo "</tr>";
        }

        $this->showFormButtons($options);
        return true;
    }

    /** Raw stored itemtypes array (for the multiselect 'values'). */
    private function getAllowedItemtypesRaw(): array
    {
        $raw = $this->fields['itemtypes'] ?? '';
        $list = $raw !== '' ? json_decode((string)$raw, true) : [];
        return is_array($list) ? $list : [];
    }

    function prepareInputForAdd($input)
    {
        $input['users_id'] = Session::getLoginUserID();
        $input['date_creation'] = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        return $this->normalize($input);
    }

    function prepareInputForUpdate($input)
    {
        return $this->normalize($input);
    }

    private function normalize(array $input): array
    {
        // itemtypes multiselect -> JSON
        if (array_key_exists('itemtypes', $input)) {
            $types = $input['itemtypes'];
            if (!is_array($types)) {
                $types = ($types === '' || $types === '0') ? [] : [$types];
            }
            $valid = array_keys(self::getAssetTypeChoices());
            $types = array_values(array_intersect($types, $valid));
            $input['itemtypes'] = json_encode($types);
        }
        foreach (['allow_multiple', 'is_active', 'generate_protocol', 'protocol_template_id', 'protocol_split'] as $k) {
            if (isset($input[$k]) && $input[$k] === '') {
                $input[$k] = 0;
            }
        }
        return $input;
    }

    function cleanDBonPurge()
    {
        (new FormField())->deleteByCriteria(['plugin_assetflow_forms_id' => $this->getID()]);
    }
}
