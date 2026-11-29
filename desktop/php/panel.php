<?php
// Native Jeedom desktop panel: Home > Sector Alarm.
if (!isConnect()) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
$sectorPanelWidgets = array();
foreach ((array)eqLogic::byType('sectoralarm') as $eq) {
    if (!is_object($eq) || $eq->getConfiguration('sector_kind', 'panel') !== 'panel') continue;
    if (!$eq->getIsEnable() || !$eq->getIsVisible()) continue;
    if (!isConnect('admin') && !$eq->hasRight('r')) continue;
    $objectFilter = intval(init('object_id', 0));
    if ($objectFilter > 0 && intval($eq->getObject_id()) !== $objectFilter) continue;
    $sectorPanelWidgets[] = $eq->toHtml('dashboard');
}
?>
<div class="row row-overflow">
    <div class="col-xs-12">
        <h3><i class="fas fa-shield-alt"></i> {{Sector Alarm}}</h3>
        <!-- This is a plugin panel, not a dashboard object container managed by Packery. -->
        <div id="sectoralarmPanelWidgets" style="display:flex;flex-wrap:wrap;align-items:flex-start">
            <?php foreach ($sectorPanelWidgets as $widget) { echo $widget; } ?>
        </div>
        <?php if (count($sectorPanelWidgets) === 0) { ?>
          <div class="alert alert-info">{{Aucune centrale Sector Alarm visible pour cet utilisateur.}}</div>
        <?php } ?>
    </div>
</div>
