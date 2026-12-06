<?php
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
if (!isConnect('admin')) throw new Exception('{{Accès administrateur requis}}');
$all=eqLogic::byType('sectoralarm'); $panels=array();$children=array();
foreach ($all as $e) {if ($e->getConfiguration('sector_kind','panel')==='device') $children[$e->getConfiguration('parent_panel','')][]=$e;else $panels[]=$e;}
function saEsc($s){return htmlspecialchars(strval($s),ENT_QUOTES,'UTF-8');}
// The native Jeedom tree is already ordered parent-before-child by position.
// Native Jeedom tree order is preserved; indented labels are only displayed while choosing.
$saObjectTree=jeeObject::buildTree(null,false);
// Catégories définies par le cœur Jeedom (libellés et ordre du profil courant).
$saCategoryData=array();
foreach (jeedom::getConfiguration('eqLogic:category') as $saCategoryKey=>$saCategoryInfo) {
  if (!is_array($saCategoryInfo) || !isset($saCategoryInfo['name'])) continue;
  $saCategoryData[]=array('key'=>strval($saCategoryKey),'name'=>strval($saCategoryInfo['name']));
}
$saObjectOptions='';
$saObjectData=array();
foreach ($saObjectTree as $saObject) {
  $depth=min(20,max(0,intval($saObject->parentNumber())));
  $saObjectOptions.='<option value="'.intval($saObject->getId()).'" data-plain-name="'.saEsc($saObject->getName()).'" data-depth="'.$depth.'">'.str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;',$depth).saEsc($saObject->getName()).'</option>';
  $saObjectData[]=array('id'=>$saObject->getId(),'name'=>$saObject->getName(),'depth'=>$depth,'label_html'=>$saObject->getHumanName(true, true));
}

?>
<div class="row row-overflow" id="sectorRoot">
<div class="col-xs-12" id="sectorHome">
<h3><i class="fas fa-cog"></i> {{Gestion}}</h3>
<div class="sector-toolbar">
<a class="sector-tool" id="bt_addSector"><i class="fas fa-plus-circle text-success" aria-hidden="true"></i><span>{{Ajouter}}</span></a>
<a class="sector-tool" href="index.php?v=d&p=plugin&id=sectoralarm"><i class="fas fa-wrench"></i><span>{{Configuration}}</span></a>
<a class="sector-tool" id="bt_discoverSector"><i class="fas fa-search"></i><span>{{Découverte}}</span></a>
<a class="sector-tool" id="bt_healthSector"><i class="fas fa-medkit"></i><span>{{Santé}}</span></a>
</div>
<h3><i class="fas fa-shield-alt"></i> {{Mes installations Sector Alarm}}</h3>
<div class="input-group sector-search-bar sector-search-controls" role="search">
  <input type="text" class="form-control roundedLeft" id="sectorFilter" placeholder="{{Rechercher une installation}}" aria-label="{{Rechercher une installation}}" />
  <div class="input-group-btn">
    <button id="bt_resetSearch" type="button" class="btn btn-default sector-search-action" title="{{Effacer la recherche}}" aria-label="{{Effacer la recherche}}"><i class="fas fa-times" aria-hidden="true"></i></button>
    <button id="bt_sectorDisplayAsTable" type="button" class="btn btn-default sector-search-action roundedRight" aria-pressed="false" title="{{Afficher les centrales en liste}}" aria-label="{{Afficher les centrales en liste}}"><i class="fas fa-grip-lines" aria-hidden="true"></i></button>
  </div>
</div>
<div id="sectorDiscoveryPicker" class="well" style="display:none;margin-bottom:15px"></div>
<!-- Temporary admin-only diagnostics: never persisted or loaded on dashboard. -->
<div id="sectorDiscoveryDiagnostics" class="well" style="display:none;margin-bottom:15px">
  <details id="sectorDiscoveryRawDetails">
    <summary style="cursor:pointer"><i class="fas fa-code"></i> {{Réponse API brute de la dernière découverte (diagnostic temporaire)}}</summary>
    <p class="text-warning" style="margin-top:10px"><i class="fas fa-exclamation-triangle"></i> {{Contient des informations sur vos équipements. Ne partagez pas ce contenu publiquement. Les secrets éventuels sont masqués.}}</p>
    <textarea id="sectorDiscoveryRawText" class="form-control" rows="18" readonly spellcheck="false" style="font-family:monospace;max-height:460px;resize:vertical"></textarea>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
      <button id="bt_copySectorRaw" type="button" class="btn btn-default btn-sm"><i class="fas fa-copy"></i> {{Copier le diagnostic}}</button>
      <button id="bt_reloadAfterDiscover" type="button" class="btn btn-primary btn-sm"><i class="fas fa-sync"></i> {{Recharger la liste des périphériques}}</button>
    </div>
  </details>
</div>
<div class="sector-grid eqLogicThumbnailContainer">
<?php foreach ($panels as $panel) { ?>
<?php
  // Reuse Jeedom's equipment image and object hierarchy; do not infer a room from the alarm name.
  $saPanelObject = $panel->getObject();
  $saObjectName = $saPanelObject ? $saPanelObject->getName() : '{{Sans pièce}}';
  $saDeviceCount = count($children[$panel->getId()] ?? array());
?>
<div class="sector-card sectorSelect eqLogicDisplayCard cursor<?php echo $panel->getIsEnable() ? '' : ' disableCard'; ?>" data-eqLogic_id="<?php echo intval($panel->getId()); ?>" data-id="<?php echo intval($panel->getId()); ?>">
  <img class="sector-card-icon" src="<?php echo saEsc($panel->getImage()); ?>" alt="" />
  <br>
  <span class="name sector-card-name"><?php echo $panel->getHumanName(true, true); ?></span>
  <?php if (strval($panel->getConfiguration('disable_device_discovery', 0)) !== '1') { ?>
  <span class="hidden hiddenAsCard displayTableRight sector-device-count" title="{{Nombre de périphériques liés à cette centrale dans Jeedom}}"><?php echo intval($saDeviceCount); ?> <?php echo $saDeviceCount>1 ? '{{périphériques}}' : '{{périphérique}}'; ?></span>
  <?php } ?>
</div>
<?php } ?>
</div>
<div class="sectorEdit" style="display:none;margin-top:24px">
<h3 id="sectorSelectedName">{{Installation}}</h3>
<!-- Onglets selon le template officiel Jeedom ; le retour reste géré par le plugin. -->
<ul class="nav nav-tabs" role="tablist">
  <li role="presentation"><a href="#" id="sectorBack" role="button" title="{{Retour aux installations}}" aria-label="{{Retour aux installations}}"><i class="fas fa-arrow-circle-left" aria-hidden="true"></i></a></li>
  <li role="presentation" class="active"><a href="#sectorEqTab" role="tab" aria-controls="sectorEqTab" data-toggle="tab"><i class="fas fa-tachometer-alt" aria-hidden="true"></i> {{Paramètres}}</a></li>
  <li role="presentation" id="sectorCommandsTabNav"><a href="#sectorCmdTab" role="tab" aria-controls="sectorCmdTab" data-toggle="tab"><i class="fas fa-list-alt" aria-hidden="true"></i> {{Commandes}}</a></li>
  <li role="presentation" id="sectorDevicesTabNav"><a href="#sectorDevicesTab" role="tab" aria-controls="sectorDevicesTab" data-toggle="tab"><i class="fas fa-list" aria-hidden="true"></i> {{Périphériques}}</a></li>
</ul>
<div class="tab-content sector-main-tab-content">
<div class="tab-pane active" id="sectorEqTab"><form class="form-horizontal">
  <div class="sector-equipment-actions sector-panel-inline-actions" aria-label="{{Actions de la centrale}}"><div class="btn-group sector-native-action-group" role="group" aria-label="{{Actions de la centrale}}">
    <button type="button" class="btn btn-default btn-sm" id="bt_advancedSector" title="{{Ouvrir la configuration avancée native Jeedom}}"><i class="fas fa-cogs" aria-hidden="true"></i> {{Configuration avancée}}</button>
    <button type="button" class="btn btn-success btn-sm" id="bt_saveSector"><i class="fas fa-check-circle" aria-hidden="true"></i> {{Sauvegarder}}</button>
    <button type="button" class="btn btn-danger btn-sm" id="bt_removeSector"><i class="fas fa-minus-circle" aria-hidden="true"></i> {{Supprimer}}</button>
  </div></div>
<div id="sectorFormAlert" class="alert alert-warning" role="alert" style="display:none;margin:8px 0 18px"></div>
<div class="form-group"><label class="col-sm-3 control-label">{{Nom}}</label><div class="col-sm-5"><input class="eqLogicAttr form-control" data-l1key="name" /></div></div>
<div class="form-group"><label class="col-sm-3 control-label">{{Objet parent}}</label><div class="col-sm-5"><select class="eqLogicAttr form-control" data-l1key="object_id"><option value="">{{Aucun}}</option><?php echo $saObjectOptions; ?></select></div></div>
<div class="form-group sector-advanced-setting sector-panel-category-group"><label class="col-sm-3 control-label">{{Catégorie}}</label><div class="col-sm-8"><div id="sectorPanelCategoryInputs" class="sector-panel-category-choices" aria-label="{{Catégories Jeedom de la centrale}}">
<?php foreach ($saCategoryData as $saCategory) { ?>
  <label class="checkbox-inline"><input type="checkbox" class="sa-panel-category" data-category="<?php echo saEsc($saCategory['key']); ?>" /> <?php echo saEsc($saCategory['name']); ?></label>
<?php } ?>
</div></div></div>
<div class="form-group"><label class="col-sm-3 control-label">{{Activer}}</label><div class="col-sm-5"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" /></div></div>
<div class="form-group"><label class="col-sm-3 control-label">{{Visible}}</label><div class="col-sm-5"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" /></div></div>
<div class="form-group"><label class="col-sm-3 control-label">{{Email Sector Alarm}}</label><div class="col-sm-5"><input id="sectorEmail" class="form-control" type="email" autocomplete="username" /></div></div>
<div class="form-group"><label class="col-sm-3 control-label" for="sectorPassword">{{Mot de passe Sector Alarm}} <sup><i class="fas fa-question-circle tooltips" title="{{Mot de passe propre à cette centrale. S’il est déjà enregistré, laisser le champ vide pour le conserver sans changement. Pour une nouvelle centrale, sa saisie est obligatoire.}}" tabindex="0" aria-label="{{Aide sur le mot de passe Sector Alarm}}"></i></sup></label><div class="col-sm-5"><input id="sectorPassword" class="form-control" type="password" autocomplete="new-password" placeholder="{{Saisir le mot de passe}}" /></div></div>
<div class="form-group sector-option-row"><label class="col-sm-3 control-label" for="sectorDisableDevices"><span id="sectorDisableDevicesLabel">{{Désactiver la découverte des périphériques}}</span> <sup><i id="sectorDisableDevicesHelp" class="fas fa-question-circle tooltips" title="{{Lors de la création, empêche l'import des périphériques. Après création, désactive les périphériques Jeedom déjà liés à cette centrale ; décocher puis sauvegarder les réactive. Les équipements, historiques et photos sont conservés. La découverte est également suspendue lorsque l'option est cochée.}}" tabindex="0" aria-label="{{Aide sur les périphériques de la centrale}}"></i></sup></label><div class="col-sm-8"><label class="checkbox-inline"><input type="checkbox" id="sectorDisableDevices" class="eqLogicAttr" data-l1key="configuration" data-l2key="disable_device_discovery" value="1" /> <span id="sectorDisableDevicesCaption">{{Centrale seule : ne pas découvrir les périphériques}}</span></label></div></div>
<div class="form-group sector-advanced-setting sector-option-row"><label class="col-sm-3 control-label" for="sectorNoPinPrompt">{{Activer le mode sans PIN}} <sup><i class="fas fa-question-circle tooltips" title="{{Option par centrale : le PIN est stocké chiffré pour permettre l'activation complète, partielle et la désactivation depuis Jeedom sans ouvrir le pavé PIN. Cette option autorise également l'exécution depuis les scénarios Jeedom. Décocher puis sauvegarder efface le PIN enregistré.}}" tabindex="0" aria-label="{{Aide mode sans saisie de PIN}}"></i></sup></label><div class="col-sm-5"><label class="checkbox-inline"><input id="sectorNoPinPrompt" type="checkbox" /> {{Exécuter les commandes sans demander le PIN}}</label></div></div>
<div class="form-group sector-advanced-setting" id="sectorStoredPinGroup" style="display:none"><label class="col-sm-3 control-label" for="sectorStoredPin">{{Code PIN enregistré}}</label><div class="col-sm-5"><input id="sectorStoredPin" class="form-control" type="password" autocomplete="new-password" inputmode="numeric" pattern="[0-9]{4,10}" maxlength="10" placeholder="{{4 à 10 chiffres}}" /><small id="sectorStoredPinHelp" class="help-block">{{La saisie est chiffrée sur Jeedom et n'est jamais réaffichée.}}</small></div></div>
<div class="form-group sector-advanced-setting sector-panel-id-row"><label class="col-sm-3 control-label">{{Identifiant centrale}}</label><div class="col-sm-5"><input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="panel_id" /><p id="sectorPanelIdDisplay" class="form-control-static" aria-live="polite" title="{{Identifiant attribué automatiquement lors de la découverte}}">{{Non attribué (découverte nécessaire)}}</p></div></div>
<div class="form-group sector-advanced-setting sector-option-row"><label class="col-sm-3 control-label" for="sectorDiscoverAverages">{{Désactiver la découverte des moyennes}} <sup><i class="fas fa-question-circle tooltips" title="{{Désactivée par défaut pour conserver le comportement existant. Concerne actuellement les moyennes d'humidité par étage/pièce ; aucune commande de température moyenne n'est actuellement créée. Cocher cette option empêche toute nouvelle création ou mise à jour, sans supprimer les commandes déjà présentes (suppression manuelle possible).}}" aria-label="{{Aide sur la découverte des moyennes}}" tabindex="0"></i></sup></label><div class="col-sm-8"><label class="checkbox-inline"><input type="checkbox" id="sectorDiscoverAverages" class="eqLogicAttr" data-l1key="configuration" data-l2key="disable_average_discovery" value="1" /> {{Ne pas créer les commandes de moyennes lors de la découverte}}</label></div></div>



</form>
<div id="sectorPanelImageHost" style="display:none"></div>
</div>
<div class="tab-pane" id="sectorCmdTab">
<div class="sector-equipment-actions sector-panel-inline-actions" aria-label="{{Actions}} des commandes de la centrale">
  <button type="button" class="btn btn-warning btn-sm" id="bt_repairSectorCommands" disabled><i class="fas fa-tools" aria-hidden="true"></i> {{Vérifier / Réparer les commandes}}</button>
  <i class="fas fa-info-circle tooltips sector-repair-info" title="{{La réparation recrée les commandes manquantes sans effacer les identifiants ni les historiques existants.}}" tabindex="0" role="img" aria-label="{{Aide sur la réparation des commandes}}"></i>
  <button type="button" class="btn btn-success btn-sm" id="bt_saveSectorCommands"><i class="fas fa-check-circle" aria-hidden="true"></i> {{Sauvegarder}}</button>
</div>
<h4><i class="fas fa-list"></i> {{Commandes de la centrale}}</h4>
<div class="table-responsive"><table class="table table-bordered table-condensed sector-native-cmd-table" id="sectorCommandTable"><thead><tr><th class="hidden-xs">{{ID}}</th><th>{{Nom}}</th><th>{{Type}}</th><th>{{Identifiant logique}}</th><th>{{Options}}</th><th>{{État}}</th><th>{{Actions}}</th></tr></thead><tbody id="sectorCommandList"></tbody></table></div>
</div>
<div class="tab-pane" id="sectorDevicesTab">
<div class="sector-device-estimation-settings form-horizontal" aria-label="{{Paramètres des périphériques}}">
<div class="sector-device-settings-heading clearfix">
  <div class="sector-device-settings-title"><legend><i class="fas fa-sliders-h" aria-hidden="true"></i> {{Paramètres des périphériques}} <sup><i class="fas fa-question-circle tooltips" title="{{Les trois paramètres ci-dessous concernent uniquement la connexion estimée des périphériques sans statut de connexion explicite fourni par l’API Sector Alarm (hors caméras). Ils ne confirment pas la connexion radio.}}" tabindex="0" aria-label="{{Aide sur les paramètres de connexion estimée des périphériques}}"></i></sup></legend></div>
  <div class="sector-device-settings-actions"><button type="button" class="btn btn-success btn-sm pull-right" id="bt_sectorSaveEstimate"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</button></div>
</div>
<div class="form-group"><label class="col-sm-3 control-label" for="sectorEstimateRecentMinutes">{{Connexion estimée : seuil récent}} <sup><i class="fas fa-question-circle tooltips" title="{{Concerne uniquement les périphériques sans vrai statut Online/Offline fourni par l’API Sector Alarm (contacts, fumée, claviers, etc.), hors caméras. Avant ce seuil, la commande Connexion affiche « En ligne (estimé) ». Au-delà, et jusqu’au second seuil, elle affiche « Potentiellement en ligne (estimé) ». Il s’agit de la fraîcheur des données Jeedom, pas de la liaison radio. Limites : 15 à 360 minutes. Valeur par défaut recommandée : 60 minutes.}}" tabindex="0" aria-label="{{Aide sur le seuil de données récentes}}"></i></sup></label><div class="col-sm-3"><div class="input-group"><input id="sectorEstimateRecentMinutes" class="form-control roundedLeft" type="number" min="15" max="360" step="1" value="60" /><span class="input-group-addon roundedRight">{{min}}</span></div></div></div>
<div class="form-group"><label class="col-sm-3 control-label" for="sectorEstimateUnknownMinutes">{{Connexion estimée : seuil inconnu}} <sup><i class="fas fa-question-circle tooltips" title="{{Concerne uniquement les périphériques sans statut Online/Offline réel dans l’API Sector Alarm, hors caméras. Entre le seuil récent et ce seuil, Connexion indique « Potentiellement en ligne (estimé) », sans présumer de la connexion radio. Au-delà de ce délai, si une variation antérieure est connue, elle indique « Hors ligne (estimation non confirmée) » (aucune panne radio prouvée). En cas d’anomalie bloquante, elle indique « Inconnu ». Limites : 30 à 1440 minutes. Ce seuil doit dépasser le précédent d’au moins 15 minutes. Valeur par défaut recommandée : 180 minutes.}}" tabindex="0" aria-label="{{Aide sur le seuil Inconnu}}"></i></sup></label><div class="col-sm-3"><div class="input-group"><input id="sectorEstimateUnknownMinutes" class="form-control roundedLeft" type="number" min="30" max="1440" step="1" value="180" /><span class="input-group-addon roundedRight">{{min}}</span></div></div></div>
<div class="form-group"><label class="col-sm-3 control-label" for="sectorEstimateRecoveryCount">{{Connexion estimée : retour normal}} <sup><i class="fas fa-question-circle tooltips" title="{{Concerne uniquement les périphériques sans statut Online/Offline réel fourni par Sector Alarm (contacts, fumée, claviers, etc.), hors caméras. Après une anomalie bloquante, Connexion reste « Inconnu » jusqu’au nombre indiqué de découvertes complètes réussies consécutives contenant le périphérique. Une collecte partielle ne suffit pas et ne confirme pas sa liaison radio. Limites : 1 à 3 collectes. Valeur par défaut recommandée : 2 collectes.}}" tabindex="0" aria-label="{{Aide sur le rétablissement de l’estimation}}"></i></sup></label><div class="col-sm-3"><div class="input-group"><input id="sectorEstimateRecoveryCount" class="form-control roundedLeft" type="number" min="1" max="3" step="1" value="2" /><span class="input-group-addon roundedRight">{{collectes}}</span></div></div></div>
</div>
<div class="sector-devices-section-heading"><legend><i class="fas fa-tools" aria-hidden="true"></i> {{Fonctions avancées}}</legend></div>
<div class="sector-bulk-grid sector-photo-cleanup">
  <section class="sector-bulk-section" aria-label="{{Gestion des photos archivées}}">
    <h5><i class="fas fa-images" aria-hidden="true"></i> {{Gestion des photos archivées}}</h5>
    <div class="sector-bulk-controls">
      <button type="button" class="btn btn-success btn-sm" id="bt_sectorDownloadPanelPhotos" style="display:none"><i class="fas fa-download" aria-hidden="true"></i> {{Télécharger les photos archivées}}</button>
      <span class="sector-inline-action"><button type="button" class="btn btn-danger btn-sm" id="bt_sectorClearPanelPhotos"><i class="fas fa-trash-alt" aria-hidden="true"></i> {{Effacer les photos archivées}}</button> <i class="fas fa-info-circle tooltips text-muted" tabindex="0" title="{{Photos locales de cette centrale uniquement. Ne supprime rien chez Sector Alarm.}}" aria-label="{{Photos locales de cette centrale uniquement. Ne supprime rien chez Sector Alarm.}}"></i></span>
    </div>
  </section>
  <section class="sector-bulk-section" id="sectorQueueSummary" aria-label="{{Gestion des files d’attente des jobs}}">
    <h5><i class="fas fa-list-ol" aria-hidden="true"></i> {{Gestion des files d’attente des jobs}}</h5>
    <div class="sector-bulk-controls"><button type="button" class="btn btn-primary btn-sm" id="bt_sectorQueueOpen"><i class="fas fa-camera" aria-hidden="true"></i> {{Jobs de prise de photos}}</button> <i id="sectorQueueSummaryApi" class="fas fa-info-circle tooltips text-muted" tabindex="0" title="Chargement…" aria-label="{{État}} des rafraîchissements API"></i> <small id="sectorQueueSummaryCount" class="text-muted" role="status">{{Chargement…}}</small></div>
  </section>
</div>
<div id="sectorQueueTemplate" style="display:none">
<section id="sectorCameraQueue" class="panel panel-default" aria-label="{{File d’attente des prises de photos}}">
  <div class="panel-heading" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
    <strong style="flex:1"><i class="fas fa-video" aria-hidden="true"></i> {{File d’attente des prises de photos}}</strong>
    <span id="sectorQueueState" class="label label-default" role="status">{{Chargement…}}</span>
    <button type="button" class="btn btn-default btn-sm" id="bt_sectorQueueRefresh"><i class="fas fa-sync-alt" aria-hidden="true"></i> {{Actualiser}}</button>
  </div>
  <div class="panel-body">
    <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:10px">
      <span class="label label-success"><i class="fas fa-play" aria-hidden="true"></i> <span id="sectorQueueActive">—</span> {{en cours}}</span>
      <span class="label label-info"><i class="fas fa-list" aria-hidden="true"></i> <span id="sectorQueuePending">—</span> {{en attente}}</span>
      <span class="label label-default"><i class="fas fa-layer-group" aria-hidden="true"></i> <span id="sectorQueueTotal">— / 5</span> {{demandes}}</span>
    </div>
    <p id="sectorQueueApiState" class="text-muted" role="status"></p>
    <div class="table-responsive"><table class="table table-bordered table-condensed" style="margin-bottom:8px"><thead><tr><th>{{Caméra}}</th><th>{{État}}</th><th>{{Attente}}</th><th>{{Exécution}}</th></tr></thead><tbody id="sectorQueueJobs"><tr><td colspan="4">{{Chargement…}}</td></tr></tbody></table></div>
    <small class="text-muted"><i class="fas fa-info-circle" aria-hidden="true"></i> {{Une seule capture à la fois}} · {{Ordre FIFO}} · Maximum 5 {{demandes}} · {{Actualisation automatique de la modale :}} 5 s</small>
  </div>
</section>
</div>
<div class="sector-devices-page-toolbar">
  <div class="sector-devices-section-heading"><legend><i class="fas fa-list" aria-hidden="true"></i> {{Liste des périphériques}}</legend></div>
</div>
<div id="sectorDeviceBulkTools" style="display:none" aria-label="{{Actions}} groupées sur les {{périphériques}} de cette installation">
  <div class="sector-bulk-grid">
    <section class="sector-bulk-section" aria-label="{{Visibilité groupée}}">
      <h5><i class="fas fa-eye"></i> {{Visibilité des périphériques}}</h5>
      <div class="sector-bulk-controls">
        <button type="button" id="bt_sectorShowDevices" class="btn btn-success btn-sm sector-bulk-action"><i class="fas fa-eye"></i> {{Tout rendre visible}}</button>
        <button type="button" id="bt_sectorHideDevices" class="btn btn-default btn-sm sector-bulk-action"><i class="fas fa-eye-slash"></i> {{Tout masquer}}</button>
      </div>
    </section>
    <section class="sector-bulk-section" aria-label="{{Affectation groupée à un objet parent}}">
      <h5><i class="fas fa-sitemap"></i> {{Objet parent des périphériques}}</h5>
      <div class="sector-bulk-controls">
        <label class="sr-only" for="sectorBulkObject">{{Choisir un objet parent Jeedom}}</label>
        <select id="sectorBulkObject" class="form-control input-sm">
          <option value="__choose__">{{— Choisir un objet —}}</option>
          <option value="">{{Aucun}} objet</option>
          <?php echo $saObjectOptions; ?>
        </select>
        <button type="button" id="bt_sectorApplyBulkObject" class="btn btn-primary btn-sm sector-bulk-action"><i class="fas fa-check"></i> {{Appliquer à tous}}</button>
      </div>
    </section>
  </div>
  <small class="text-muted sector-bulk-scope" id="sectorBulkScope">{{Actions limitées à l’installation sélectionnée.}}</small>
</div>
<div class="input-group sector-search-bar sector-search-controls" role="search">
  <input type="text" id="sectorDeviceFilter" class="form-control roundedLeft" placeholder="{{Rechercher}}" aria-label="{{Rechercher un périphérique}}" autocomplete="off" />
  <div class="input-group-btn">
    <button type="button" class="btn btn-default sector-search-action" id="bt_sectorResetDeviceFilter" aria-label="{{Effacer la recherche}}" title="{{Effacer la recherche}}"><i class="fas fa-times" aria-hidden="true"></i></button>
    <button type="button" class="btn btn-default sector-search-action roundedRight" id="bt_sectorDeviceDisplayAsTable" aria-pressed="false" aria-label="{{Afficher les périphériques en liste}}" title="{{Afficher les périphériques en liste}}"><i class="fas fa-grip-lines" aria-hidden="true"></i></button>
  </div>
</div>
<div id="sectorDeviceTree" class="sector-device-grid eqLogicThumbnailContainer"></div><div id="sectorExcludedDevices" style="margin-top:16px"></div></div>
</div><div id="sectorMessage" class="alert alert-info" style="display:none;margin-top:15px"></div>
</div></div>
<script>
window.sectorTree=<?php echo json_encode(array_map(function($p)use($children){return array('id'=>$p->getId(),'name'=>$p->getName(),'panel_id'=>$p->getConfiguration('panel_id',''),'image'=>$p->getImage(),'has_custom_image'=>($p->getCustomImage()!==null),'devices'=>array_map(function($d){return array('id'=>$d->getId(),'name'=>$d->getName(),'human_name_html'=>$d->getHumanName(true, true),'remote_name'=>$d->getConfiguration('remote_name',''),'remote_label'=>$d->getConfiguration('remote_label',''),'remote_api_name'=>$d->getConfiguration('remote_api_name',''),'remote_name_source'=>$d->getConfiguration('remote_name_source',''),'custom_name'=>(bool)$d->getConfiguration('custom_device_name',false),'kind'=>$d->getConfiguration('device_type','unknown'),'image'=>$d->getImage(),'has_custom_image'=>($d->getCustomImage()!==null),'object_id'=>$d->getObject_id(),'category'=>$d->getCategory(),'isVisible'=>$d->getIsVisible(),'isEnable'=>$d->getIsEnable());},$children[$p->getId()]??array()));},$panels),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
</script>
<script>window.sectorCategories=<?php echo json_encode($saCategoryData,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;</script>
<script>window.sectorObjects=<?php echo json_encode($saObjectData,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;</script>
<style>
/* Keep the action bar anchored to the full pane width; only constrain form fields. */
.sectorEdit #sectorEqTab > form.form-horizontal{width:100%;max-width:none}
.sectorEdit #sectorEqTab > form.form-horizontal > .form-group{max-width:1040px}
/* The existing form keeps its exact width and field grid. The image uses only
   spare space on wide panes; on narrower panes it follows the existing fields. */
#sectorEqTab{position:relative;container-type:inline-size}
#sectorPanelImageHost{max-width:300px;margin:20px 0 0;padding:0 15px}
@container (min-width:1360px){
  #sectorPanelImageHost{position:absolute;top:60px;right:0;width:300px;margin:0}
  #sectorEqTab:has(#sectorFormAlert:not([style*="display: none"]):not([style*="display:none"])) #sectorPanelImageHost{position:static;margin-top:20px}
}
/* Native Jeedom subsection moved to the Devices tab, above photo actions. */
/* Supprimer le cumul des espacements au-dessus du premier titre, uniquement dans cet onglet. */
.sectorEdit .sector-main-tab-content{padding-top:0}
.sectorEdit .sector-main-tab-content > #sectorEqTab,
.sectorEdit .sector-main-tab-content > #sectorCmdTab{padding-top:15px}
.sectorEdit .sector-main-tab-content > #sectorDevicesTab{padding-top:4px}
#sectorDevicesTab .sector-device-estimation-settings{margin:0 0 22px;width:100%;max-width:none}
#sectorDevicesTab .sector-device-estimation-settings > .form-group:not(.sector-device-settings-heading){max-width:1040px}
/* Separate the native legend from the action bar; no negative grid margins or absolute offsets. */
#sectorDevicesTab .sector-device-settings-heading{display:flex;align-items:center;flex-wrap:wrap;gap:6px 12px;margin:0 0 10px;padding:0 15px;box-sizing:border-box;width:100%;min-width:0}
#sectorDevicesTab .sector-device-settings-heading::before,#sectorDevicesTab .sector-device-settings-heading::after{display:none}
#sectorDevicesTab .sector-device-settings-title{flex:1 1 270px;min-width:0;max-width:100%}
#sectorDevicesTab .sector-device-settings-title legend{margin:0;width:auto;max-width:100%;box-sizing:border-box;overflow-wrap:anywhere}
#sectorDevicesTab .sector-device-settings-actions{flex:0 0 auto;margin-left:auto;max-width:100%;min-width:0}
#sectorDevicesTab .sector-device-settings-actions #bt_sectorSaveEstimate{position:static;max-width:100%;white-space:normal;box-sizing:border-box}
#sectorDevicesTab .sector-device-estimation-settings .form-group .form-control{max-width:100%}
@media(min-width:768px){
  #sectorDevicesTab .sector-device-estimation-settings .form-group > .col-sm-3:not(.control-label){max-width:195px}
}
@media(min-width:768px){
  .sectorEdit #sectorEqTab > form.form-horizontal > .form-group > .col-sm-5{max-width:405px}
  .sectorEdit #sectorEqTab > form.form-horizontal > .form-group > .col-sm-8{max-width:660px}
  .sectorEdit #sectorEqTab > form.form-horizontal > .form-group > .col-sm-3:not(.control-label){max-width:195px}
}
.sectorEdit #sectorEqTab > form.form-horizontal > .form-group .form-control{max-width:100%}
.sectorEdit #sectorEqTab > form.form-horizontal > .form-group .checkbox-inline{white-space:normal;line-height:1.5}
/* Valeur non éditable : aligner le numéro sur l'axe du libellé sans simuler une saisie. */
.sectorEdit #sectorEqTab .sector-panel-id-row #sectorPanelIdDisplay{
  padding:0;margin:0;min-height:0;line-height:1.42857143;
  overflow-wrap:anywhere;
}
@media(min-width:768px){
  .sectorEdit #sectorEqTab .sector-panel-id-row{display:flex;align-items:center}
  .sectorEdit #sectorEqTab .sector-panel-id-row > .control-label{padding-top:0;margin-bottom:0}
}
/* Options binaires : les libellés multi-lignes et leur option restent sur le même axe.
   Ne changer ni la grille Jeedom ni la taille/forme native des contrôles. */
@media(min-width:768px){
  .sectorEdit #sectorEqTab > form.form-horizontal > .sector-option-row{
    display:flex;align-items:center;
  }
  .sectorEdit #sectorEqTab .sector-option-row > .control-label{padding-top:0;margin-bottom:0}
  .sectorEdit #sectorEqTab .sector-option-row > div[class*="col-sm-"]{display:flex;align-items:center}
  .sectorEdit #sectorEqTab .sector-option-row .checkbox-inline{padding-top:0;margin:0}
}

/* Native Jeedom eqLogic advanced configuration; toolbar mirrors core plugin-template. */
.sector-equipment-actions{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:4px;margin-left:auto}
.sector-panel-inline-actions{width:100%;margin-bottom:14px;padding-right:0}.sector-repair-info{cursor:help;margin:0 5px;color:inherit;opacity:.75;font-size:14px}.sector-repair-info:focus{outline:2px solid currentColor;outline-offset:2px}
.sector-device-top-actions{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:5px;margin-bottom:14px}
/* Native Bootstrap/Jeedom button groups: controls touch, radius only on the outer edges. */
.sector-native-action-group{display:inline-flex;align-items:stretch;vertical-align:middle;gap:0;max-width:100%}
.sector-native-action-group>.btn{margin:0!important;float:none;white-space:nowrap}
.sector-native-action-group>.btn:not(:first-child){margin-left:-1px!important}
.sector-native-action-group>.btn:first-child:not(:last-child){border-top-right-radius:0!important;border-bottom-right-radius:0!important}
.sector-native-action-group>.btn:last-child:not(:first-child){border-top-left-radius:0!important;border-bottom-left-radius:0!important}
.sector-native-action-group>.btn:not(:first-child):not(:last-child){border-radius:0!important}
.sector-native-action-group>.btn:only-child{border-radius:var(--border-radius,5px)}
@media(max-width:760px){.sector-native-action-group{max-width:100%;overflow-x:auto}}
@media(max-width:760px){.sector-equipment-actions{margin-left:0}.sector-equipment-actions .btn,.sector-device-top-actions .btn{white-space:normal}}
.sector-toolbar{display:flex;flex-wrap:wrap;gap:28px;margin:18px 0 35px}.sector-tool{display:flex;flex-direction:column;align-items:center;gap:10px;width:125px;cursor:pointer;color:inherit!important}.sector-tool i{font-size:42px}.sector-tool span{font-size:15px}.sector-grid:not(.containerAsTable){display:flex;flex-wrap:wrap;gap:18px;margin-top:16px}
/* Icon-only card sizes; list/table mode is fully owned by the Jeedom Core. */
.sector-grid .sector-card:not(.displayAsTable){display:flex;flex-direction:column;align-items:center;justify-content:flex-start;gap:5px;width:165px;min-height:174px;padding:12px 9px;cursor:pointer;text-align:center;border-radius:var(--border-radius, 5px)}
.sector-grid .sector-card:not(.displayAsTable):hover{background:rgba(128,128,128,.12)}
.sector-grid .sector-card:not(.displayAsTable) .sector-card-icon{display:block;width:86px;height:86px;max-width:100%;object-fit:contain;margin:0 auto 3px;border:0}
/* L’objet parent est rendu par jeeObject::getHumanName(true, true) : couleurs, icône et label natifs Jeedom. */
.sector-grid .sector-card:not(.displayAsTable) .sector-object-label{display:block;max-width:100%;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sector-grid .sector-card:not(.displayAsTable) .sector-object-label .label{display:inline-block;max-width:100%;overflow:hidden;text-overflow:ellipsis;vertical-align:middle;white-space:nowrap}
/* Le Core conserve le <br> pour le mode liste ; en colonne flex il ajoute un espace inutile. */
#sectorHome .sector-grid > .sector-card:not(.displayAsTable) > br{display:none}
#sectorHome .sector-grid > .sector-card:not(.displayAsTable) > .sector-card-icon{flex-shrink:0;margin-bottom:0}
#sectorHome .sector-grid > .sector-card:not(.displayAsTable) > .sector-card-name{display:block;position:static;top:auto!important;flex:0 0 auto;padding:0;margin:0;font-weight:600;line-height:1.25;overflow-wrap:anywhere}
.sector-grid .sector-card:not(.displayAsTable) .sector-device-count{display:block;font-size:12px;opacity:.75;line-height:1.3;white-space:normal}
.sector-card.sector-active{outline:2px solid #91c521;background:rgba(145,197,33,.12)}
/* Two distinct administrative groups; adapt cleanly to mobile widths. */
/* Reuse Jeedom's table/card class conventions, with a dedicated accessible
   toggle: this custom page does not get the core template's button init. */
/* Le même input-group et les mêmes contrôles Jeedom/Bootstrap pour toutes les recherches.
   La hauteur, la taille de police et les coins proviennent du thème utilisateur. */
.sector-search-bar{margin:5px 0 12px}
.sector-search-controls{display:flex;align-items:stretch;width:100%;min-width:0}
.sector-search-controls > .form-control{flex:1 1 auto;width:1%;min-width:0;margin:0}
.sector-search-controls > .input-group-btn{position:relative;display:flex;flex:0 0 auto;align-items:stretch;width:auto;white-space:nowrap;vertical-align:middle}
.sector-search-controls > .input-group-btn > .sector-search-action{display:inline-flex;align-items:center;justify-content:center;align-self:stretch;min-width:38px;height:auto;margin:0;padding:0 10px;line-height:normal;vertical-align:middle}
.sector-search-controls > .input-group-btn > .sector-search-action + .sector-search-action{margin-left:-1px}
#sectorRoot .sector-search-controls > .input-group-btn > .sector-search-action:not(:last-child){border-radius:0}
/* Les coins sont gérés par le Core Jeedom : .input-group .roundedLeft / .roundedRight
   utilisent --border-radius défini dans la configuration du thème. */
/* Respect des préférences de forme Jeedom pour TOUS les contrôles du plugin.
   Les groupes conservent leurs jonctions; les classes native roundedLeft / roundedRight
   s'appliquent aux seuls bords externes. {{Aucun}} rayon constant. */
#sectorRoot input.form-control:not(.roundedLeft):not(.roundedRight),
#sectorRoot select.form-control,
#sectorRoot textarea.form-control,
#sectorRoot button.btn:not(.roundedLeft):not(.roundedRight),
#sectorRoot a.btn:not(.roundedLeft):not(.roundedRight),
#sectorRoot .sector-cmd-type-cell select,
#sectorRoot .sector-cmd-value-fields input.form-control {
  border-radius:var(--border-radius, 0px);
}
#sectorRoot .input-group > .form-control.roundedLeft {
  border-top-left-radius:var(--border-radius, 0px);
  border-bottom-left-radius:var(--border-radius, 0px);
  border-top-right-radius:0;
  border-bottom-right-radius:0;
}
#sectorRoot .input-group > .input-group-addon.roundedRight,
#sectorRoot .input-group > .input-group-btn:last-child > .roundedRight {
  border-top-right-radius:var(--border-radius, 0px);
  border-bottom-right-radius:var(--border-radius, 0px);
  border-top-left-radius:0;
  border-bottom-left-radius:0;
}
/* Composants générés après chargement : mêmes règles par héritage de sélecteur. */
/* Mode liste : balisage Jeedom natif eqLogicDisplayCard > img + br + span.name.
   Le Core gère displayAsTable, alignement, largeur du badge, hauteur, thèmes.
   {{Aucun}} grid/flex/hauteur/colonne spécifique en mode tableau. */
/* Native Core decides the appearance of .eqLogicThumbnailContainer.containerAsTable. */
#sectorHome .sector-grid > .sector-card.displayAsTable > .sector-device-count{display:none}
.sector-bulk-grid{display:grid;grid-template-columns:minmax(250px,0.95fr) minmax(340px,1.35fr);gap:16px;margin-bottom:12px}
.sector-bulk-section{min-width:0;border:1px solid rgba(128,128,128,.35);border-radius:var(--border-radius, 6px);padding:12px 15px;background:rgba(128,128,128,.045)}
.sector-bulk-section h5{font-size:15px;font-weight:600;margin:0 0 12px}
.sector-bulk-section h5 i{margin-right:7px}
.sector-bulk-controls{display:flex;flex-wrap:wrap;align-items:center;gap:9px}
.sector-bulk-controls .btn{white-space:nowrap}
#sectorBulkObject{flex:1 1 205px;min-width:170px;max-width:100%}
.sector-bulk-scope{display:block;margin:0 0 17px}
@media(max-width:760px){.sector-bulk-grid{grid-template-columns:minmax(0,1fr)}.sector-bulk-controls .btn{flex:1 1 auto}#sectorBulkObject{flex:1 1 100%;width:100%}}
/* Sous-onglets des périphériques : composants natifs Jeedom (nav-tabs/tab-content).
   La barre d'actions reste extérieure aux panneaux pour être toujours visible. */
#sectorDevicesTab .sector-devices-page-toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:6px}
#sectorDevicesTab .sector-devices-section-heading{flex:1 1 auto;min-width:0}
#sectorDevicesTab .sector-devices-section-heading legend{margin:0}
#sectorDevicesTab .sector-devices-page-toolbar .sector-devices-section-heading{flex:1 1 320px}
#sectorDevicesTab .sector-photo-cleanup{margin:4px 0 6px}
#sectorDevicesTab .sector-photo-cleanup .sector-bulk-section{padding:6px 10px}
#sectorDevicesTab .sector-photo-cleanup .sector-bulk-section h5{margin-bottom:4px}
#sectorDevicesTab .sector-photo-cleanup .sector-bulk-controls{gap:5px}
#sectorDevicesTab .sector-inline-action{display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
/* Espacements locaux uniquement : titres legend et boutons natifs conservés. */
#sectorDevicesTab .sector-bulk-grid{gap:12px}
#sectorDevicesTab .sector-bulk-section{padding-block:10px}
#sectorDevicesTab .sector-bulk-section h5{margin-bottom:8px}
#sectorDevicesTab .sector-photo-action-row{display:flex;align-items:center;justify-content:flex-start;flex-wrap:wrap;gap:10px}
#sectorDevicesTab .sector-photo-action-buttons{display:flex;align-items:center;flex-wrap:wrap;gap:0}
#sectorDevicesTab .sector-photo-help{display:block;margin-top:5px}
#sectorDeviceTree .sector-device-options{display:flex;flex-direction:column;align-items:flex-start;gap:10px;margin-bottom:12px}
#sectorDeviceTree .sector-device-object-row label{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0}
#sectorDeviceTree .sector-device-object-row select{max-width:100%}
#sectorRoot .sector-panel-category-choices{display:flex;flex-wrap:wrap;align-items:center;gap:8px 15px;max-width:720px}
#sectorRoot .sector-panel-category-choices .checkbox-inline{margin:0;padding-top:0;white-space:nowrap}
#sectorDeviceTree .sector-device-category-row{display:flex;align-items:flex-start;flex-wrap:wrap;gap:8px;max-width:100%}
#sectorDeviceTree .sector-device-category-title{font-weight:600;line-height:1.6}
#sectorDeviceTree .sector-device-category-choices{display:flex;flex-wrap:wrap;align-items:center;gap:8px 15px;max-width:720px}
#sectorDeviceTree .sector-device-category-choices .checkbox-inline{margin:0;padding-top:0;white-space:nowrap}
#sectorDeviceTree .sector-device-toggles{display:flex;align-items:center;flex-wrap:wrap;gap:18px}
#sectorDeviceTree .sector-device-toggles .checkbox-inline{margin:0;padding-top:0}
#sectorDeviceTree .sector-device-toolbar{display:flex;align-items:flex-end;justify-content:space-between;flex-wrap:wrap;column-gap:18px;row-gap:10px;margin-bottom:0;border-bottom:1px solid rgba(128,128,128,.22)}
#sectorDeviceTree .sector-device-top-actions{display:flex;justify-content:flex-end;align-items:center;flex-wrap:wrap;gap:8px;margin:0 0 8px auto;min-width:0}
#sectorDeviceTree .sector-device-top-actions .btn{margin:0!important}
#sectorDeviceTree .sector-device-tabs{margin:0 0 -1px;flex:0 0 auto;border-bottom:0}
@media(max-width:760px){#sectorDeviceTree .sector-device-toolbar{align-items:stretch}#sectorDeviceTree .sector-device-top-actions{justify-content:flex-start;margin:0 0 9px 0;order:2;width:100%}#sectorDeviceTree .sector-device-tabs{order:1}}
#sectorDeviceTree .sector-device-tab-content{padding:15px 0 5px;min-width:0}
#sectorDeviceTree .sector-device-tab-content .tab-pane{min-width:0}
#sectorDeviceTree .sector-device-command-tools{display:flex;justify-content:flex-end;gap:9px;align-items:center;flex-wrap:wrap;margin:0 0 14px}
#sectorDeviceTree .sector-device-command-tools .tooltips{cursor:help}
#sectorDeviceTree .sector-device-tab-content .table-responsive{max-width:100%}
@media(max-width:620px){#sectorDeviceTree .sector-device-top-actions{justify-content:flex-start}}
.sector-device-photo-cleanup{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin:17px 0 20px;padding:14px 16px;border:1px solid rgba(128,128,128,.28);border-radius:var(--border-radius, 6px);max-width:950px}
.sector-device-photo-cleanup-description{display:flex;flex-direction:column;gap:5px;flex:1;min-width:200px}
.sector-device-photo-cleanup-description small{display:block;line-height:1.45}
.sector-device-photo-cleanup .btn{white-space:normal}
@media(max-width:600px){.sector-device-photo-cleanup{align-items:stretch}.sector-device-photo-cleanup .btn{width:100%}}
#sectorCommandTable td{vertical-align:middle}#sectorCommandTable input[type=text]{min-width:105px}#sectorCommandTable .sector-unit{width:65px;min-width:65px}
/* API logical IDs: discreet, theme-aware code tokens on both panel and device tables. */
.sector-native-cmd-table code.sector-logical-id {
  display: inline-block;
  max-width: 100%;
  padding: 2px 6px;
  border: 1px solid rgba(var(--contrast-color, 30, 30, 30), .18);
  border-radius: var(--border-radius, 4px);
  background-color: rgba(var(--contrast-color, 30, 30, 30), .07) !important;
  color: rgb(var(--contrast-color, 30, 30, 30)) !important;
  font-family: ui-monospace, SFMono-Regular, Consolas, "Liberation Mono", monospace;
  font-size: .92em;
  line-height: 1.45;
  overflow-wrap: anywhere;
  white-space: normal;
}
/* Jeedom-native type/subtype selects, stacked in their original table column. */
.sector-native-cmd-table .sector-cmd-type-cell{min-width:125px;vertical-align:middle}
.sector-native-cmd-table .sector-cmd-type-cell .type,
.sector-native-cmd-table .sector-cmd-type-cell .subType{display:block}
.sector-native-cmd-table .sector-cmd-type-cell .type select,
.sector-native-cmd-table .sector-cmd-type-cell .subType select{display:block;width:100%;max-width:170px}
.sector-native-cmd-table .sector-cmd-type-cell .subType{margin-top:5px}
/* Tous les contrôles de commandes suivent l'arrondi configuré par le thème Jeedom.
   Les valeurs --border-radius proviennent du profil, sans constante propre au plugin.
   Portée commune : commandes de centrale et commandes de {{périphériques}}. */
.sector-native-cmd-table .sector-cmd-type-cell select.cmdAttr,
.sector-native-cmd-table .sector-cmd-value-fields > input.form-control{
  border-radius:var(--border-radius, 0px);
}
.sector-native-cmd-table .sector-cmd-value-fields .sa-cmd-min,
.sector-native-cmd-table .sector-cmd-value-fields .sa-cmd-max{width:75px}
.sector-native-cmd-table .sector-cmd-value-fields .sa-cmd-unit{width:80px}
/* Nom + icône : conserver des coins externes arrondis sans rupture du groupe. */
.sector-native-cmd-table .input-group > .sa-cmd-name{
  border-top-left-radius:var(--border-radius, 0px);
  border-bottom-left-radius:var(--border-radius, 0px);
  border-top-right-radius:0;
  border-bottom-right-radius:0;
}
.sector-native-cmd-table .input-group > .input-group-btn > .roundedRight{
  border-top-right-radius:var(--border-radius, 0px);
  border-bottom-right-radius:var(--border-radius, 0px);
  border-top-left-radius:0;
  border-bottom-left-radius:0;
}
/* Same action spacing for panel and peripheral command tables. */
.sector-native-cmd-table .sector-cmd-order-cell{white-space:nowrap;min-width:90px;vertical-align:middle}
.sector-native-cmd-table .sector-cmd-grip{display:inline-block;margin-right:10px;font-size:15px;cursor:grab;opacity:.68}
.sector-native-cmd-table tr.sector-cmd:active .sector-cmd-grip{cursor:grabbing}
.sector-native-cmd-table .sector-cmd-actions-cell{min-width:177px;vertical-align:middle;white-space:nowrap}
.sector-cmd-action-group{display:flex;align-items:center;justify-content:flex-start;gap:8px;min-height:31px}
.sector-cmd-action-group .btn{display:inline-flex;align-items:center;justify-content:center;min-height:29px}
.sector-cmd-action-group .sector-cmd-delete{display:inline-flex;align-items:center;justify-content:center;margin-left:auto;cursor:pointer;line-height:1.2}
.sector-cmd-action-group .sector-cmd-delete:hover,.sector-cmd-action-group .sector-cmd-delete:focus{text-decoration:none}
.sector-cmd-action-group .sector-cmd-delete.disabled{pointer-events:none;opacity:.5}
.sector-native-cmd-table .dragSelected{background:rgba(145,197,33,.12)}

@media(max-width:760px){.sector-native-cmd-table .sector-cmd-actions-cell{min-width:165px}.sector-cmd-action-group{gap:5px}}
/* Read-only plugin health dialog; no dynamic Sector API requests. */
/* La fenêtre Santé se ferme par la croix supérieure uniquement. */
#sectorHealthDialog .modal-footer{display:none!important}
.sector-health-overview{display:flex;gap:8px;flex-wrap:wrap;margin:13px 0 20px}
.sector-health-metric{background:rgba(128,128,128,.09);border:1px solid rgba(128,128,128,.2);padding:10px 12px;border-radius:var(--border-radius, 5px);display:flex;flex-direction:column;min-width:115px;flex:1}
.sector-health-metric strong{font-size:24px;line-height:1.2}.sector-health-metric span{font-size:12px}
.sector-health-panel{padding:14px 0;border-top:1px solid rgba(128,128,128,.28)}
.sector-health-panel-title{display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-size:17px;margin:0 0 12px}
.sector-health-status{display:inline-block;white-space:normal;overflow-wrap:anywhere;line-height:1.35;font-size:12px;text-align:left}
.sector-health-table th,.sector-health-table td{vertical-align:middle!important}
.sector-health-device-type,.sector-health-collected{display:block;font-size:11px;margin-top:3px}
/* Hierarchical health summary: panel left, peripheral families indented.
   Native table/label styles and user theme colours remain authoritative. */
.sector-health-root{align-items:center;gap:9px}
.sector-health-root > .fa-shield-alt{opacity:.7}
.sector-health-group-summary{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-left:auto;font-size:12px}
.sector-health-children{margin-left:24px;padding-left:16px;border-left:1px dashed rgba(var(--contrast-color, 30, 30, 30),.3)}
.sector-health-family{margin:9px 0 14px}
.sector-health-family-title{cursor:pointer;display:list-item;list-style:disclosure-closed inside;padding:7px 0;font-size:14px;user-select:none}
.sector-health-family[open] > .sector-health-family-title{list-style-type:disclosure-open}
.sector-health-family-title .fas{margin:0 9px 0 5px;opacity:.7}
.sector-health-family-contents{margin-left:19px;padding-left:13px;border-left:1px dashed rgba(var(--contrast-color, 30, 30, 30),.22)}
.sector-health-family-contents .sector-health-table{margin:0 0 8px}
.sector-health-family-contents .sector-health-table th{font-weight:600}
.sector-health-family-contents .sector-health-table td:first-child{padding-left:16px}
.sector-health-family-contents .sector-health-table td:first-child::before{content:' ';display:inline-block;width:10px;border-top:1px dashed rgba(var(--contrast-color, 30, 30, 30),.32);margin:0 8px 4px -16px}
.sector-health-empty{margin-left:24px}
@media(max-width:760px){.sector-health-children{margin-left:7px;padding-left:9px}.sector-health-family-contents{margin-left:6px;padding-left:7px}.sector-health-group-summary{width:100%;margin-left:0}.sector-health-family-contents .sector-health-table{min-width:470px}}

@media(max-width:760px){.sector-health-metric{min-width:100px}.sector-health-table{font-size:12px}}
/* Périphériques : miniatures Jeedom, recherche et bascule locale icônes / liste.
   La barre de recherche partage exactement .sector-search-bar avec les centrales. */
/* Les miniatures (icônes comme listes) sont mises en forme par le Core Jeedom.
   Structure identique au plugin Zigbee officiel : image, <br>, span.name avec
   eqLogic::getHumanName(true, true) (badge objet et nom sur deux lignes).
   {{Aucun}} dimensionnement, padding, fond ni grille personnalisés ici. */
#sectorDeviceTree .sector-device-card:focus-visible{outline:2px solid var(--logo-primary-color,currentColor);outline-offset:1px}

#sectorDeviceTree .sector-device-hidden-body{display:none}
/* Jeedom Core owns native jeeDialog chrome: title, maximize/restore, theme,
   user colors and borders. No custom header, title or close styles here. */
#saDeviceDialog.jeeDialog .jeeDialogContent,
#sectorHealthDialog.jeeDialog .jeeDialogContent {
  min-height:0;
  overflow-x:hidden;
  overflow-y:auto;
}
#saDeviceDialog.jeeDialog .sector-device-details,
#sectorHealthDialog.jeeDialog .sector-health-view {min-width:0}
/* Only legacy Bootstrap modals below need fallback layout rules. */
/* Legacy Bootstrap fallback; native jeeDialog controls its own geometry. */
/* Centrally scrollable device editor, without altering the theme's palette. */
#saDeviceDialog.in{display:flex!important;align-items:center;justify-content:center}
#saDeviceDialog .modal-dialog{width:calc(100% - 32px);max-width:1080px;margin:16px auto;flex:0 1 1080px;min-width:0}
#saDeviceDialog .modal-content{display:flex;flex-direction:column;max-height:calc(100vh - 32px);max-height:calc(100dvh - 32px);min-width:0;overflow:hidden}
#saDeviceDialog .modal-header{flex:0 0 auto}
#saDeviceDialog .modal-body{flex:1 1 auto;min-height:0;max-height:none;overflow-y:auto;overflow-x:hidden}
#saDeviceDialog .sector-device-toolbar{margin-bottom:12px}
@media(max-width:600px){#saDeviceDialog .modal-dialog{width:calc(100% - 16px);margin:8px auto}#saDeviceDialog .modal-content{max-height:calc(100vh - 16px);max-height:calc(100dvh - 16px)}}


/* Modale périphérique placée en fin de body : mêmes styles et préférences Jeedom que la liste. */
/* Vue Paramètres : grille Bootstrap Jeedom + aperçu de l'image de l'eqLogic.
   Les couleurs et bordures des boutons viennent exclusivement du thème Jeedom. */
#saDeviceDialog .sector-device-params-layout{margin-top:5px}
#saDeviceDialog .sector-device-image-panel, #sectorPanelImageHost .sector-device-image-panel{min-width:0;text-align:center}
#saDeviceDialog .sector-device-image-panel legend, #sectorPanelImageHost .sector-device-image-panel legend{text-align:left}
#saDeviceDialog .sector-device-image-preview-wrap, #sectorPanelImageHost .sector-device-image-preview-wrap{display:flex;align-items:center;justify-content:center;min-height:114px;margin:12px 0}
/* The image preview is 40% smaller (190px -> 114px), without changing eqLogic tiles. */
#saDeviceDialog .sector-device-image-preview, #sectorPanelImageHost .sector-device-image-preview{display:block;max-width:114px;max-height:114px;width:auto;height:auto;object-fit:contain}
#saDeviceDialog .sector-device-image-actions, #sectorPanelImageHost .sector-device-image-actions{display:flex;flex-direction:column;align-items:center;gap:9px;margin-bottom:7px}
#saDeviceDialog .sector-device-image-actions .btn, #sectorPanelImageHost .sector-device-image-actions .btn{max-width:100%;white-space:normal}
#saDeviceDialog .sector-device-image-reset, #sectorPanelImageHost .sector-device-image-reset{padding:3px 8px}
#saDeviceDialog .sector-device-options{display:flex;flex-direction:column;align-items:flex-start;gap:10px;margin-bottom:12px}
#saDeviceDialog .sector-device-name-row label{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0}
#saDeviceDialog .sector-device-name-row input{width:min(405px,100%);max-width:100%}
#saDeviceDialog .sector-device-object-row label{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0}
#saDeviceDialog .sector-device-object-row select{max-width:100%}
#saDeviceDialog .sector-device-category-row{display:flex;align-items:flex-start;flex-wrap:wrap;gap:8px;max-width:100%}
#saDeviceDialog .sector-device-category-title{font-weight:600;line-height:1.6}
#saDeviceDialog .sector-device-category-choices{display:flex;flex-wrap:wrap;align-items:center;gap:8px 15px;max-width:720px}
#saDeviceDialog .sector-device-category-choices .checkbox-inline{margin:0;padding-top:0;white-space:nowrap}
#saDeviceDialog .sector-device-toggles{display:flex;align-items:center;flex-wrap:wrap;gap:18px}
#saDeviceDialog .sector-device-toggles .checkbox-inline{margin:0;padding-top:0}
#saDeviceDialog .sector-device-toolbar{display:flex;align-items:flex-end;justify-content:space-between;flex-wrap:wrap;column-gap:18px;row-gap:10px;margin-bottom:0;border-bottom:1px solid rgba(128,128,128,.22)}
#saDeviceDialog .sector-device-top-actions{display:flex;justify-content:flex-end;align-items:center;flex-wrap:wrap;gap:0;margin:0 0 8px auto;min-width:0}
#saDeviceDialog .sector-device-top-actions .btn{margin:0!important}
#saDeviceDialog .sector-device-tabs{margin:0 0 -1px;flex:0 0 auto;border-bottom:0}
#saDeviceDialog .sector-device-tab-content{padding:15px 0 5px;min-width:0}
#saDeviceDialog .sector-device-tab-content .tab-pane{min-width:0}
#saDeviceDialog .sector-device-command-tools{display:flex;justify-content:flex-end;gap:9px;align-items:center;flex-wrap:wrap;margin:0 0 14px}
#saDeviceDialog .sector-device-command-tools .tooltips{cursor:help}
#saDeviceDialog .sector-device-tab-content .table-responsive{max-width:100%}

@media(max-width:760px){
  #saDeviceDialog .sector-device-toolbar{align-items:stretch}
  #saDeviceDialog .sector-device-top-actions{justify-content:flex-start;margin:0 0 9px 0;order:2;width:100%}
  #saDeviceDialog .sector-device-tabs{order:1}
}
/* Peripheral list: follow Jeedom 4.6 Light/Dark variables instead of Bootstrap's
   fixed panel-heading text color, which becomes unreadable in Dark mode.
   Scope narrowly to the plugin's device list; leave native command forms intact. */
#sectorDeviceTree .sector-device.panel.panel-default {
  margin: 0 0 12px;
  padding: 0;
  border: 1px solid rgba(var(--contrast-color, 30, 30, 30), .19) !important;
  border-radius: var(--border-radius, 6px);
  background-color: rgb(var(--panel-bg-color, 240, 241, 242)) !important;
  color: rgb(var(--contrast-color, 30, 30, 30)) !important;
  box-shadow: none;
  cursor: auto;
}
#sectorDeviceTree .sector-device.panel.panel-default > .panel-heading {
  padding: 14px 16px;
  border-bottom: 1px solid rgba(var(--contrast-color, 30, 30, 30), .15);
  border-radius: var(--border-radius, 6px) var(--border-radius, 6px) 0 0;
  background: rgba(var(--contrast-color, 30, 30, 30), .075) !important;
  color: rgb(var(--contrast-color, 30, 30, 30)) !important;
  font-size: 15px;
  font-weight: 600;
  line-height: 1.5;
}
#sectorDeviceTree .sector-device.panel.panel-default > .panel-heading:hover {
  background: rgba(var(--contrast-color, 30, 30, 30), .14) !important;
}
#sectorDeviceTree .sector-device.panel.panel-default > .panel-body {
  background: rgb(var(--panel-bg-color, 240, 241, 242)) !important;
  color: rgb(var(--contrast-color, 30, 30, 30)) !important;
  border-radius: 0 0 var(--border-radius, 6px) var(--border-radius, 6px);
}
#sectorDeviceTree .sector-device .panel-body > .form-inline,
#sectorDeviceTree .sector-device .panel-body > .sector-device-details {
  color: var(--txt-color, #666) !important;
}
#sectorDeviceTree .sector-device .panel-body h4,
#sectorDeviceTree .sector-device .panel-body label {
  color: rgb(var(--contrast-color, 30, 30, 30));
}
</style>
<?php include_file('desktop','sectoralarm-pin','js','sectoralarm'); ?>
<?php include_file('desktop','sectoralarm','js','sectoralarm'); ?>
