/* Sector Alarm native Jeedom mobile WebApp panel. No desktop dialog. */
function initSectoralarmPanel(_object_id) {
  var objectId = parseInt(_object_id, 10) || 0;
  if (typeof jeedom !== 'undefined' && jeedom.object && typeof jeedom.object.all === 'function' &&
      typeof jeedomUtils !== 'undefined' && typeof jeedomUtils.loadPanel === 'function') {
    jeedom.object.all({
      onlyHasEqLogic: 'sectoralarm',
      error: function (error) {
        if (jeedomUtils.showAlert) jeedomUtils.showAlert({message: error.message, level: 'danger'});
      },
      success: function (objects) {
        var links = '<ul data-role="listview">';
        links += '<li><a href="#" class="link" data-page="panel" data-plugin="sectoralarm" data-title="Sector Alarm" data-option="">{{Toutes les centrales}}</a></li>';
        objects.forEach(function (item) {
          if (item.isVisible != 1) return;
          var id = parseInt(item.id, 10);
          if (!id) return;
          var label = String(item.name || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
          links += '<li><a href="#" class="link" data-page="panel" data-plugin="sectoralarm" data-title="Sector Alarm" data-option="' + id + '">' + label + '</a></li>';
        });
        jeedomUtils.loadPanel(links + '</ul>');
      }
    });
  }
  displaySectoralarmPanel(objectId);
}
function displaySectoralarmPanel(objectId) {
  var $target = $('#sectoralarmMobilePanel');
  if (!$target.length) return;
  if (typeof $.showLoading === 'function') $.showLoading();
  $.ajax({
    type: 'POST',
    url: 'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',
    dataType: 'json',
    data: {operation: 'panelWidgets', object_id: objectId || 0},
    error: function (request, status, error) {
      if (typeof $.hideLoading === 'function') $.hideLoading();
      if (typeof handleAjaxError === 'function') handleAjaxError(request, status, error);
    },
    success: function (data) {
      if (typeof $.hideLoading === 'function') $.hideLoading();
      if (!data || data.state !== 'ok') {
        if (typeof jeedomUtils !== 'undefined' && jeedomUtils.showAlert)
          jeedomUtils.showAlert({message: (data && data.result) || '{{Erreur chargement du panneau}}', level: 'danger'});
        return;
      }
      $target.empty();
      var widgets = data.result && data.result.widgets || [];
      widgets.forEach(function (html) { $target.append(html).trigger('create'); });
      if (!widgets.length) $target.append('<p>{{Aucune centrale Sector Alarm visible.}}</p>');
      if (typeof jeedomUtils !== 'undefined' && typeof jeedomUtils.setTileSize === 'function')
        jeedomUtils.setTileSize('.eqLogic');
      if (typeof $target.packery === 'function') $target.packery({gutter: 0});
    }
  });
}
