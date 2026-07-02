<?php

namespace GlpiPlugin\Assetflow;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Html;
use Session;

/**
 * FormField - one field of an AssetFlow form.
 *
 * Two kinds:
 *  - "target"    : picks the asset(s) the form acts on (target_itemtype).
 *  - "attribute" : sets an attribute (maps_to = asset column) on the targets,
 *                  either chosen by the operator (select) or preset (fixed).
 *
 * The attribute catalog is built dynamically from the columns of the form's
 * target item types (FK columns -> their dropdown, via getItemtypeForForeignKey;
 * plus common text columns). display_format enriches dropdown rendering.
 */
class FormField extends CommonDBTM
{
    static $rightname = 'plugin_assetflow_form';
    public $dohistory = true;

    /** Legacy short keys -> real asset column (backward compat). */
    const LEGACY = [
        'state'       => 'states_id',
        'user'        => 'users_id',
        'group'       => 'groups_id',
        'location'    => 'locations_id',
        'comment'     => 'comment',
        'contact'     => 'contact',
        'contact_num' => 'contact_num',
        'otherserial' => 'otherserial',
    ];

    /** Friendly Polish labels for common columns. */
    const FRIENDLY = [
        'states_id'        => 'Status',
        'users_id'         => 'Użytkownik',
        'users_id_tech'    => 'Technik',
        'groups_id'        => 'Grupa',
        'groups_id_tech'   => 'Grupa techniczna',
        'locations_id'     => 'Lokalizacja',
        'manufacturers_id' => 'Producent',
        'comment'          => 'Komentarz',
        'contact'          => 'Kontakt (osoba)',
        'contact_num'      => 'Kontakt (telefon)',
        'otherserial'      => 'Nr inwentarzowy',
        'name'             => 'Nazwa',
        'serial'           => 'Nr seryjny',
    ];

    const TEXT_WHITELIST = ['name', 'serial', 'otherserial', 'comment', 'contact', 'contact_num'];

    /**
     * Virtual attributes that are NOT asset columns (GLPI 11 stores them in
     * relation tables). Handled specially by ActionEngine. key => label.
     *  __group__      = group action (Group_Item type 1)
     *  __group_tech__ = responsible-group action (Group_Item type 2)
     */
    const VIRTUAL = [
        '__group__'      => 'Grupa (dział)',
        '__group_tech__' => 'Grupa odpowiedzialna',
    ];

    /** Internal columns never offered as settable attributes. */
    const SKIP_COLUMNS = [
        'id', 'entities_id', 'is_recursive', 'is_deleted', 'is_dynamic', 'is_template',
        'template_name', 'date_creation', 'date_mod', 'date_creation', 'ticket_tco',
        'assets_assetdefinitions_id', 'items_id', 'itemtype', 'sysdescr', 'uuid',
    ];

    static function getTable($classname = null)
    {
        return 'glpi_plugin_assetflow_fields';
    }

    static function getTypeName($nb = 0)
    {
        return _n('Pole / akcja', 'Pola / akcje', $nb, 'assetflow');
    }

    static function getIcon()
    {
        return 'ti ti-forms';
    }

    // ---- Column helpers ----

    static function column(string $maps_to): string
    {
        return self::LEGACY[$maps_to] ?? $maps_to;
    }

    static function kindOfColumn(string $column): string
    {
        if (str_ends_with($column, '_id')) {
            return 'fk';
        }
        if ($column === 'comment') {
            return 'textarea';
        }
        return 'text';
    }

    static function fkClass(string $column): ?string
    {
        // Virtual group attributes use the core Group dropdown.
        if (isset(self::VIRTUAL[$column])) {
            return 'Group';
        }
        if (!str_ends_with($column, '_id')) {
            return null;
        }
        if (function_exists('getItemtypeForForeignKey')) {
            try {
                $c = getItemtypeForForeignKey($column);
                if (is_string($c) && class_exists($c)) {
                    return $c;
                }
            } catch (\Throwable $e) {
                // fall through to the manual guess below
            }
        }
        // Fallback: GLPI convention <foo>s_id -> Foo (e.g. states_id -> State)
        $base = substr($column, 0, -3); // strip "_id"
        $base = rtrim($base, 's');
        $guess = ucfirst($base);
        return class_exists($guess) ? $guess : null;
    }

    static function labelForColumn(string $column): string
    {
        if (isset(self::VIRTUAL[$column])) {
            return self::VIRTUAL[$column];
        }
        if (isset(self::FRIENDLY[$column])) {
            return self::FRIENDLY[$column];
        }
        $c = self::fkClass($column);
        if ($c) {
            return $c::getTypeName(1);
        }
        return $column;
    }

    /** Item types used to build the attribute catalog (form's targets, else Computer). */
    static function catalogItemtypes(Form $form): array
    {
        $types = [];
        foreach ((new self())->find(['plugin_assetflow_forms_id' => $form->getID(), 'field_kind' => 'target']) as $f) {
            if (!empty($f['target_itemtype'])) {
                $types[] = $f['target_itemtype'];
            }
        }
        if (empty($types)) {
            // legacy fallback: form-level itemtypes, else a representative asset
            $raw = $form->fields['itemtypes'] ?? '';
            $legacy = $raw !== '' ? json_decode((string)$raw, true) : [];
            $types = (is_array($legacy) && !empty($legacy)) ? $legacy : ['Computer'];
        }
        return array_values(array_unique($types));
    }

    /**
     * Dynamic catalog of settable attributes for a form: column => label.
     *
     * UNION of columns across the form's target item types (so you can set any
     * value that exists on ANY target — including columns added by other
     * plugins). FK columns become searchable dropdowns; scalar columns become
     * text/number/date/checkbox inputs. Only obvious system columns are hidden.
     */
    static function getAttributeCatalog(Form $form): array
    {
        global $DB;

        $types   = self::catalogItemtypes($form);
        $columns = []; // column => itemtype that owns it (for type detection)

        foreach ($types as $itemtype) {
            if (!is_string($itemtype) || !class_exists($itemtype)) {
                continue;
            }
            $table = getTableForItemType($itemtype);
            if (!$table || !$DB->tableExists($table)) {
                continue;
            }
            foreach (array_keys($DB->listFields($table)) as $col) {
                if (!isset($columns[$col])) {
                    $columns[$col] = $itemtype;
                }
            }
        }
        if (empty($columns)) {
            return self::FRIENDLY;
        }

        $catalog = [];
        foreach (array_keys($columns) as $col) {
            if (in_array($col, self::SKIP_COLUMNS, true)) {
                continue;
            }
            if (str_ends_with($col, '_id')) {
                // FK only if it resolves to a real dropdown class.
                if (self::fkClass($col)) {
                    $catalog[$col] = self::labelForColumn($col);
                }
            } else {
                $catalog[$col] = self::labelForColumn($col);
            }
        }
        asort($catalog);
        // Virtual group actions first (they aren't columns but are common actions).
        return self::VIRTUAL + $catalog;
    }

    /**
     * Input widget kind for a column, detected from the real DB column type so
     * the operator gets the right control: fk | date | datetime | bool | number
     * | textarea | text.
     */
    static function widgetKind(Form $form, string $column): string
    {
        global $DB;

        if (isset(self::VIRTUAL[$column])) {
            return 'fk';
        }
        if (str_ends_with($column, '_id') && self::fkClass($column)) {
            return 'fk';
        }

        foreach (self::catalogItemtypes($form) as $itemtype) {
            if (!is_string($itemtype) || !class_exists($itemtype)) {
                continue;
            }
            $table = getTableForItemType($itemtype);
            if (!$table || !$DB->tableExists($table) || !$DB->fieldExists($table, $column)) {
                continue;
            }
            $type = strtolower((string)($DB->listFields($table)[$column]['Type'] ?? ''));
            if (str_starts_with($type, 'datetime') || str_starts_with($type, 'timestamp')) {
                return 'datetime';
            }
            if (str_starts_with($type, 'date')) {
                return 'date';
            }
            if (str_starts_with($type, 'tinyint(1)') || str_starts_with($column, 'is_')) {
                return 'bool';
            }
            if (preg_match('/^(int|bigint|smallint|mediumint|decimal|float|double)/', $type)) {
                return 'number';
            }
            if (str_contains($type, 'text')) {
                return 'textarea';
            }
            return 'text';
        }
        return self::kindOfColumn($column);
    }

    /** Parse a display format into existing extra columns for a dropdown's "displaywith". */
    static function displayWithFromFormat(?string $class, ?string $format): array
    {
        global $DB;

        if (!$class || !$format || !class_exists($class)) {
            return [];
        }
        $table = getTableForItemType($class);
        if (!$table || !$DB->tableExists($table)) {
            return [];
        }
        $map = [
            'nazwa' => 'name', 'name' => 'name',
            'numer_seryjny' => 'serial', 'nr_seryjny' => 'serial', 'serial' => 'serial', 'sn' => 'serial',
            'otherserial' => 'otherserial', 'inwentarz' => 'otherserial', 'nr_inwentarzowy' => 'otherserial',
            'kontakt' => 'contact', 'contact' => 'contact',
        ];
        $out = [];
        if (preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $format, $m)) {
            foreach ($m[1] as $tok) {
                $col = $map[strtolower($tok)] ?? strtolower($tok);
                if ($col !== 'name' && $DB->fieldExists($table, $col) && !in_array($col, $out, true)) {
                    $out[] = $col;
                }
            }
        }
        return $out;
    }

    // ---- Tab on the Form ----

    function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Form) {
            $count = countElementsInTable(self::getTable(), ['plugin_assetflow_forms_id' => $item->getID()]);
            return self::createTabEntry(self::getTypeName(2), $count, $item->getType(), 'ti ti-forms');
        }
        return '';
    }

    static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Form) {
            self::showForForm($item);
        }
        return true;
    }

    static function showForForm(Form $form): void
    {
        global $DB;

        $formId  = $form->getID();
        $canEdit = Session::haveRight('plugin_assetflow_form', UPDATE);

        $addUrl = self::getFormURL() . '?plugin_assetflow_forms_id=' . $formId;
        echo "<div class='spaced af-builder'>";
        if ($canEdit) {
            echo "<div class='center' style='margin-bottom:10px;'>";
            echo "<a href='" . PLUGIN_ASSETFLOW_WEBDIR . "/front/builder.php?id=" . $formId . "' class='btn btn-primary btn-lg'>"
                . "<i class='ti ti-layout-grid-add'></i> " . __('Otwórz KREATOR (pola + akcje na jednym ekranie)', 'assetflow') . "</a>";
            echo "</div>";
            echo "<div class='af-palette'>";
            echo "<a href='" . $addUrl . "&kind=target' class='btn btn-outline-info'><i class='ti ti-devices'></i> "
                . __('+ Sprzęt (cel)', 'assetflow') . "</a>";
            echo "<a href='" . $addUrl . "&kind=attribute' class='btn btn-outline-success'><i class='ti ti-adjustments'></i> "
                . __('+ Atrybut (akcja)', 'assetflow') . "</a>";
            echo "</div>";
        }

        $rows = iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['plugin_assetflow_forms_id' => $formId],
            'ORDER' => ['sort_order ASC', 'id ASC'],
        ]));

        if (empty($rows)) {
            echo "<div class='alert alert-info'>"
                . __('Brak pól. Dodaj „Sprzęt (cel)" oraz atrybuty (np. Status, Użytkownik).', 'assetflow')
                . "</div>";
        }

        foreach ($rows as $row) {
            $isTarget  = ($row['field_kind'] ?? 'attribute') === 'target';
            $kindClass = $isTarget ? 'af-kind-target' : 'af-kind-attribute';

            if ($isTarget) {
                $badge = "<span class='af-badge af-badge-target'>" . __('Sprzęt', 'assetflow') . "</span>";
                $what  = !empty($row['target_itemtype']) && class_exists($row['target_itemtype'])
                    ? $row['target_itemtype']::getTypeName(1) : ($row['target_itemtype'] ?? '');
                $meta  = $what . ' · ' . ((int)($row['allow_multiple'] ?? 1) ? __('wiele', 'assetflow') : __('jeden', 'assetflow'));
            } else {
                $badge = "<span class='af-badge af-badge-attr'>" . __('Atrybut', 'assetflow') . "</span>";
                $what  = self::labelForColumn(self::column($row['maps_to'] ?? ''));
                $mode  = (($row['input_mode'] ?? 'select') === 'fixed')
                    ? (__('stała:', 'assetflow') . ' ' . self::describeFixed($row))
                    : __('operator wybiera', 'assetflow');
                $meta  = $what . ' · ' . $mode;
                if ((int)($row['feeds_recipient'] ?? 0) === 1) {
                    $meta .= ' · ' . __('→ odbiorca protokołu', 'assetflow');
                }
                if (!empty($row['protocol_token'])) {
                    $meta .= ' · {{cf.' . $row['protocol_token'] . '}}';
                }
            }
            $label    = ($row['label'] !== '' && $row['label'] !== null) ? $row['label'] : $what;
            $reqBadge = (int)($row['is_required'] ?? 0)
                ? " <span class='af-badge af-badge-req'>" . __('wymagane', 'assetflow') . "</span>" : '';

            echo "<div class='af-field-card $kindClass'>";
            echo "<div class='af-fc-main'>";
            echo "<div class='af-fc-label'>" . htmlspecialchars($label) . " " . $badge . $reqBadge . "</div>";
            echo "<div class='af-fc-meta'>" . htmlspecialchars($meta) . "</div>";
            echo "</div>";
            if ($canEdit) {
                echo "<div class='af-fc-actions'>";
                echo "<a href='" . self::getFormURLWithID($row['id']) . "' class='btn btn-sm btn-outline-secondary' title='"
                    . __('Edytuj', 'assetflow') . "'><i class='ti ti-edit'></i></a>";
                echo "<a href='" . self::getFormURL() . "?purge=1&id=" . $row['id']
                    . "&plugin_assetflow_forms_id=" . $formId
                    . "&_glpi_csrf_token=" . Session::getNewCSRFToken() . "' "
                    . "class='btn btn-sm btn-outline-danger' onclick=\"return confirm('" . __('Usunąć?', 'assetflow') . "')\" title='"
                    . __('Usuń', 'assetflow') . "'><i class='ti ti-trash'></i></a>";
                echo "</div>";
            }
            echo "</div>";
        }

        echo "<div class='center' style='margin-top:16px;'>";
        echo "<a href='" . $form->getRunUrl() . "' class='btn btn-primary btn-lg'><i class='ti ti-player-play'></i> "
            . __('Uruchom formularz', 'assetflow') . "</a>";
        echo "</div>";

        echo "</div>";
    }

    static function describeFixed(array $row): string
    {
        $col = self::column($row['maps_to'] ?? '');
        $val = $row['fixed_value'] ?? '';
        if ($val === '' || $val === null) {
            return '';
        }
        $class = self::fkClass($col);
        if ($class) {
            return (string)Dropdown::getDropdownName(getTableForItemType($class), (int)$val);
        }
        return (string)$val;
    }

    function rawSearchOptions()
    {
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = ['id' => '1', 'table' => $this->getTable(), 'field' => 'label', 'name' => __('Etykieta', 'assetflow'), 'datatype' => 'itemlink', 'itemtype' => self::class];
        $tab[] = ['id' => '2', 'table' => $this->getTable(), 'field' => 'field_kind', 'name' => __('Rodzaj', 'assetflow'), 'datatype' => 'string'];
        $tab[] = ['id' => '30', 'table' => $this->getTable(), 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        return $tab;
    }

    function showForm($ID, $options = [])
    {
        $this->initForm($ID, $options);
        $this->showFormHeader($options);

        $formId = (int)($this->fields['plugin_assetflow_forms_id'] ?? ($_GET['plugin_assetflow_forms_id'] ?? 0));
        $form = new Form();
        $form->getFromDB($formId);

        $kind   = $this->fields['field_kind'] ?? ($_GET['kind'] ?? 'attribute');
        $mapsTo = self::column($this->fields['maps_to'] ?? 'states_id');
        $mode   = $this->fields['input_mode'] ?? 'select';
        $fixed  = $this->fields['fixed_value'] ?? '';

        // Row: label + parent form
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Etykieta', 'assetflow') . "</td>";
        echo "<td>" . Html::input('label', ['value' => $this->fields['label'] ?? '', 'size' => 40]) . "</td>";
        echo "<td>" . Form::getTypeName(1) . "</td>";
        echo "<td>";
        Dropdown::show(Form::class, ['name' => 'plugin_assetflow_forms_id', 'value' => $formId]);
        echo "</td>";
        echo "</tr>";

        // Row: field kind
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Rodzaj pola', 'assetflow') . "</td>";
        echo "<td colspan='3'>";
        Dropdown::showFromArray('field_kind', [
            'target'    => __('Sprzęt (cel formularza) — wybór urządzenia', 'assetflow'),
            'attribute' => __('Atrybut (akcja) — ustaw wartość na sprzęcie', 'assetflow'),
        ], ['value' => $kind]);
        echo "</td>";
        echo "</tr>";

        // Row: TARGET - itemtype + allow multiple
        echo "<tr class='tab_bg_1 af-row-target'>";
        echo "<td>" . __('Typ sprzętu', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showFromArray('target_itemtype', Form::getAssetTypeChoices(), [
            'value'               => $this->fields['target_itemtype'] ?? 'Computer',
            'display_emptychoice' => true,
        ]);
        echo "</td>";
        echo "<td>" . __('Wiele sztuk', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showYesNo('allow_multiple', $this->fields['allow_multiple'] ?? 1);
        echo "</td>";
        echo "</tr>";

        // Row: ATTRIBUTE - maps_to + input_mode
        $catalog = self::getAttributeCatalog($form);
        echo "<tr class='tab_bg_1 af-row-attr'>";
        echo "<td>" . __('Atrybut (co ustawia)', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showFromArray('maps_to', $catalog, ['value' => $mapsTo, 'width' => '100%']);
        echo "</td>";
        echo "<td>" . __('Tryb', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showFromArray('input_mode', [
            'select' => __('Operator wybiera', 'assetflow'),
            'fixed'  => __('Wartość stała', 'assetflow'),
        ], ['value' => $mode]);
        echo "</td>";
        echo "</tr>";

        // Row: ATTRIBUTE fixed value (widget matches loaded column)
        echo "<tr class='tab_bg_1 af-row-attr'>";
        echo "<td>" . __('Wartość stała', 'assetflow') . "</td>";
        echo "<td colspan='3'>";
        $wkind = self::widgetKind($form, $mapsTo);
        if ($wkind === 'fk') {
            $fkClass = self::fkClass($mapsTo);
            if ($fkClass) {
                $fkClass::dropdown(['name' => 'fixed_value', 'value' => (int)$fixed]);
            }
        } elseif ($wkind === 'bool') {
            Dropdown::showFromArray('fixed_value', ['0' => __('Nie'), '1' => __('Tak')], ['value' => (string)($fixed === '' ? '0' : $fixed)]);
        } elseif ($wkind === 'textarea') {
            echo "<textarea name='fixed_value' rows='3' cols='50'>" . htmlspecialchars($fixed) . "</textarea>";
        } elseif ($wkind === 'date') {
            echo "<input type='date' name='fixed_value' value='" . htmlspecialchars($fixed) . "'>";
        } elseif ($wkind === 'datetime') {
            echo "<input type='datetime-local' name='fixed_value' value='" . htmlspecialchars($fixed) . "'>";
        } elseif ($wkind === 'number') {
            echo "<input type='number' step='any' name='fixed_value' value='" . htmlspecialchars($fixed) . "'>";
        } else {
            echo "<input type='text' name='fixed_value' value='" . htmlspecialchars($fixed) . "' size='50'>";
        }
        echo "<div style='opacity:.7;font-size:.85em;margin-top:4px;'>"
            . __('Używane w trybie „Wartość stała". Po zmianie atrybutu zapisz i otwórz ponownie, aby dobrać właściwy widżet.', 'assetflow')
            . "</div>";
        echo "</td>";
        echo "</tr>";

        // Row: display format (both kinds)
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Format wyświetlania', 'assetflow') . "</td>";
        echo "<td colspan='3'>";
        echo "<input type='text' name='display_format' value='" . htmlspecialchars($this->fields['display_format'] ?? '') . "' size='50' placeholder='{{nazwa}} - {{numer_seryjny}}'>";
        echo "<div style='opacity:.7;font-size:.85em;margin-top:4px;'>"
            . __('Wzbogaca listę wyboru, np. {{nazwa}} - {{numer_seryjny}}. Dostępne: {{nazwa}}, {{numer_seryjny}}, {{otherserial}}.', 'assetflow')
            . "</div>";
        echo "</td>";
        echo "</tr>";

        // Row: required + order
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Wymagane', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showYesNo('is_required', $this->fields['is_required'] ?? 0);
        echo "</td>";
        echo "<td>" . __('Kolejność', 'assetflow') . "</td>";
        echo "<td>" . Html::input('sort_order', ['type' => 'number', 'value' => $this->fields['sort_order'] ?? 0, 'min' => 0]) . "</td>";
        echo "</tr>";

        // Row: help text (shown under the field in the runner)
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Podpowiedź (runner)', 'assetflow') . "</td>";
        echo "<td colspan='3'>";
        echo "<input type='text' name='help_text' value='" . htmlspecialchars($this->fields['help_text'] ?? '') . "' size='70' placeholder='" . __('Krótki opis pokazany pod polem…', 'assetflow') . "'>";
        echo "</td>";
        echo "</tr>";

        // Row: protocol mapping (attribute fields only)
        echo "<tr class='tab_bg_1 af-row-attr'>";
        echo "<td>" . __('Zasila odbiorcę protokołu', 'assetflow') . "</td>";
        echo "<td>";
        Dropdown::showYesNo('feeds_recipient', $this->fields['feeds_recipient'] ?? 0);
        echo " <span style='opacity:.7;font-size:.85em;'>" . __('Wartość (użytkownik) → odbiorca dokumentu.', 'assetflow') . "</span>";
        echo "</td>";
        echo "<td>" . __('Token protokołu', 'assetflow') . "</td>";
        echo "<td>";
        echo "<input type='text' name='protocol_token' value='" . htmlspecialchars($this->fields['protocol_token'] ?? '') . "' size='22' placeholder='np. lokalizacja'>";
        echo " <span style='opacity:.7;font-size:.85em;'>" . __('Na szablonie: {{cf.token}}.', 'assetflow') . "</span>";
        echo "</td>";
        echo "</tr>";

        // JS: toggle target/attribute rows by field_kind
        echo <<<'JS'
<script>
(function(){
    function refresh(){
        var el = document.querySelector("[name='field_kind']");
        if(!el) return;
        var isTarget = (el.value === 'target');
        document.querySelectorAll('.af-row-target').forEach(function(r){ r.style.display = isTarget ? '' : 'none'; });
        document.querySelectorAll('.af-row-attr').forEach(function(r){ r.style.display = isTarget ? 'none' : ''; });
    }
    document.addEventListener('change', function(e){ if(e.target && e.target.name==='field_kind') refresh(); });
    setTimeout(refresh, 300);
})();
</script>
JS;

        $this->showFormButtons($options);
        return true;
    }

    function prepareInputForAdd($input)
    {
        return $this->normalize($input);
    }

    function prepareInputForUpdate($input)
    {
        return $this->normalize($input);
    }

    private function normalize(array $input): array
    {
        foreach (['sort_order', 'is_required', 'allow_multiple', 'feeds_recipient'] as $k) {
            if (isset($input[$k])) {
                $input[$k] = ($input[$k] === '' ? 0 : (int)$input[$k]);
            }
        }
        if (($input['field_kind'] ?? 'attribute') === 'target') {
            // target fields don't use attribute settings
            $input['maps_to']     = 'none';
            $input['input_mode']  = 'select';
            $input['fixed_value'] = '';
        } else {
            $input['target_itemtype'] = null;
            // 'fixed' keeps a literal; 'variable' keeps the referenced var name.
            if (!in_array($input['input_mode'] ?? 'select', ['fixed', 'variable'], true)) {
                $input['fixed_value'] = '';
            }
        }
        return $input;
    }
}
