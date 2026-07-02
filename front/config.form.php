<?php

/**
 * AssetFlow - settings.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Assetflow\Menu;
use GlpiPlugin\Assetflow\Form;
use GlpiPlugin\Assetflow\Config;

Session::checkLoginUser();

if (!Session::haveRight('config', UPDATE) && !Session::haveRight('plugin_assetflow_form', UPDATE)) {
    throw new AccessDeniedHttpException();
}

if (isset($_POST['update_config'])) {
    Config::set([
        'protocol_integration' => isset($_POST['protocol_integration']) ? 1 : 0,
    ]);
    Session::addMessageAfterRedirect(__('Ustawienia zostały zapisane.', 'assetflow'), false, INFO);
    Html::back();
}

Html::header(__('Ustawienia', 'assetflow') . ' — AssetFlow', $_SERVER['PHP_SELF'], 'tools', Menu::class, 'config');

$protoOn  = Config::protocolIntegrationEnabled();
$docGen   = Config::documentGeneratorAvailable();
$formCnt  = countElementsInTable(Form::getTable());
$activeCnt = countElementsInTable(Form::getTable(), ['is_active' => 1]);
$configUrl = PLUGIN_ASSETFLOW_WEBDIR . '/front/config.form.php';

echo "<div style='max-width:800px; margin:16px auto;'>";

// Settings form
echo "<form method='post' action='" . htmlspecialchars($configUrl) . "'>";
echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);

echo "<div class='card mb-3'><div class='card-body'>";
echo "<h3 class='mb-3'><i class='ti ti-adjustments'></i> " . __('Integracje', 'assetflow') . "</h3>";
echo "<div class='form-check'>";
echo "<input class='form-check-input' type='checkbox' id='af_proto' name='protocol_integration' value='1' " . ($protoOn ? 'checked' : '') . ($docGen ? '' : ' disabled') . ">";
echo "<label class='form-check-label' for='af_proto'>" . __('Włącz integrację z pluginem „Protokoły" (generowanie protokołów z formularzy)', 'assetflow') . "</label>";
echo "</div>";
if (!$docGen) {
    echo "<div class='text-secondary mt-1' style='font-size:.85em;'>" . __('Plugin „Protokoły" (protokoly) jest nieaktywny — integracja niedostępna.', 'assetflow') . "</div>";
}
echo "<div class='mt-3'>";
echo "<button type='submit' name='update_config' value='1' class='btn btn-primary'><i class='ti ti-device-floppy'></i> " . __('Zapisz ustawienia', 'assetflow') . "</button>";
echo "</div>";
echo "</div></div>";
echo "</form>";

// Info
echo "<div class='card'><div class='card-body'>";
echo "<h3 class='mb-3'><i class='ti ti-info-circle'></i> " . __('Informacje', 'assetflow') . "</h3>";
echo "<table class='table'>";
echo "<tr><td>" . __('Wersja', 'assetflow') . "</td><td>" . htmlspecialchars(PLUGIN_ASSETFLOW_VERSION) . "</td></tr>";
echo "<tr><td>" . __('Formularze (łącznie / aktywne)', 'assetflow') . "</td><td>" . (int)$formCnt . " / " . (int)$activeCnt . "</td></tr>";
echo "<tr><td>" . __('Plugin „Protokoły"', 'assetflow') . "</td><td>" . ($docGen ? __('aktywny', 'assetflow') : __('nieaktywny', 'assetflow')) . "</td></tr>";
echo "</table>";
echo "</div></div>";

echo "</div>";

Html::footer();
