<?php

/**
 * AssetFlow - dashboard: pick a form to run.
 * GLPI 11 bootstraps this via its router (no inc/includes.php).
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Form;

Session::checkLoginUser();

if (!Session::haveRight('plugin_assetflow_form', READ)) {
    throw new AccessDeniedHttpException();
}

Html::header('AssetFlow', $_SERVER['PHP_SELF'], 'tools', Menu::class, 'run');

global $DB;

$canRun    = Session::haveRight('plugin_assetflow_run', CREATE);
$canManage = Session::haveRight('plugin_assetflow_form', CREATE);

echo "<div style='max-width:880px; margin:16px auto;'>";

// Top bar: title + small management buttons (no big center button).
echo "<div class='d-flex align-items-center justify-content-between mb-2'>";
echo "<h2 class='m-0'><i class='ti ti-clipboard-check'></i> AssetFlow</h2>";
if ($canManage) {
    echo "<div class='btn-list'>";
    echo "<a href='" . Form::getSearchURL() . "' class='btn btn-sm btn-outline-secondary'><i class='ti ti-list'></i> "
        . __('Zarządzaj formularzami', 'assetflow') . "</a>";
    echo "<a href='" . Form::getFormURL() . "' class='btn btn-sm btn-outline-primary'><i class='ti ti-plus'></i> "
        . __('Nowy', 'assetflow') . "</a>";
    echo "</div>";
}
echo "</div>";
echo "<p class='text-secondary'>" . __('Wybierz formularz, aby wykonać akcję na sprzęcie.', 'assetflow') . "</p>";

$forms = iterator_to_array($DB->request([
    'FROM'  => Form::getTable(),
    'WHERE' => ['is_active' => 1],
    'ORDER' => 'name',
]));

if (empty($forms)) {
    echo "<div class='alert alert-info'>";
    echo __('Brak aktywnych formularzy.', 'assetflow') . ' ';
    if ($canManage) {
        echo "<a href='" . Form::getFormURL() . "'>" . __('Utwórz pierwszy formularz', 'assetflow') . "</a>.";
    }
    echo "</div>";
} else {
    echo "<div class='list-group'>";
    foreach ($forms as $f) {
        $color  = $f['color'] ?: '#4f46e5';
        $icon   = $f['icon'] ?: 'ti ti-clipboard-check';
        $runUrl = PLUGIN_ASSETFLOW_WEBDIR . '/front/run.php?id=' . (int)$f['id'];
        $href   = $canRun ? $runUrl : Form::getFormURLWithID((int)$f['id']);

        echo "<a href='" . htmlspecialchars($href) . "' class='list-group-item list-group-item-action d-flex align-items-center' style='gap:14px;'>";
        echo "<span style='font-size:1.7rem;line-height:1;color:" . htmlspecialchars($color) . ";'><i class='" . htmlspecialchars($icon) . "'></i></span>";
        echo "<span class='flex-fill'><span style='font-weight:700;'>" . htmlspecialchars($f['name']) . "</span>";
        if (!empty($f['comment'])) {
            echo "<div class='text-secondary small'>" . htmlspecialchars($f['comment']) . "</div>";
        }
        echo "</span>";
        if ((int)($f['generate_protocol'] ?? 0) === 1) {
            echo "<span class='badge bg-blue-lt'>" . __('protokół', 'assetflow') . "</span>";
        }
        echo "<i class='ti ti-chevron-right text-secondary'></i>";
        echo "</a>";
    }
    echo "</div>";
}

echo "</div>";

Html::footer();
