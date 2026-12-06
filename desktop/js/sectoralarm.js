var sectorId = null;
var sectorKind = 'panel';
var saDeviceDisplayAsTable = false;
var sectorSelectionEpoch = 0; // Discard stale asynchronous equipment selections.
function saMessage(s) { $('#sectorMessage').text(s).show(); }
// Form validation: a warning must appear beside its field, never only at the
// bottom of the equipment pane (which can be below the viewport).
function saClearPanelFieldError() {
  $('#sectorEqTab .sector-inline-field-error').remove();
  $('#sectorEqTab .form-group.has-warning').removeClass('has-warning');
  $('#sectorFormAlert').hide().text('');
}
function saPanelValidationError(selector,message) {
  saClearPanelFieldError();
  var field=$(selector).first();
  if(!field.length) {$('#sectorFormAlert').text(message).show();return;}
  var group=field.closest('.form-group').addClass('has-warning');
  var container=field.closest('.col-sm-5, .col-sm-3, .col-sm-8');
  if(!container.length)container=group;
  $('<div class="alert alert-warning sector-inline-field-error" role="alert" />')
    .text(message).css({margin:'8px 0 0',padding:'8px 12px'}).appendTo(container);
  if(field[0].scrollIntoView)field[0].scrollIntoView({behavior:'auto',block:'center'});
  try { field[0].focus({preventScroll:true}); } catch(e) { field.trigger('focus'); }
}
function saPanelSaveError(message) {
  $('#sectorFormAlert').text(message).show();
  var el=$('#sectorFormAlert')[0];
  if(el && el.scrollIntoView)el.scrollIntoView({behavior:'auto',block:'center'});
}

function saNotify(message,level) {
  if (typeof $.fn.showAlert === 'function') { $.fn.showAlert({message:message,level:level||'success'}); }
  else { saMessage(message); }
}
try { var saSavedWarning=sessionStorage.getItem('sectoralarmSaveWarning'); if(saSavedWarning){sessionStorage.removeItem('sectoralarmSaveWarning');saNotify(saSavedWarning,'warning');} } catch(e) {}
function saApi(op, id, pin, done) {
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:op,operation:op,id:id||'',pin:pin||''},
    success:function(r){if(r.state!=='ok'){saMessage(typeof r.result==='string'?r.result:'{{Erreur API}}');return;}if(r.result&&r.result.deferred){saNotify('{{Actualisation reportée : traitement photo ou commande alarme en cours}}','info');return;}if(typeof done==='function')done(r.result||{});},
    error:function(xhr){saMessage('{{Erreur de communication HTTP}} '+xhr.status);}});
}
// Run exactly the same secure PIN keypad as the Sector Alarm dashboard widget.
// The shared initializer is loaded before this file. It uses pinAction and cmd_id,
// never the unrestricted generic action endpoint.
function saTestProtectedCommand(cmd) {
  if (!cmd || !/^(arm|partial|disarm)$/.test(String(cmd.logicalId || ''))
      || !/^\d+$/.test(String(cmd.id || ''))) return;
  if ($('#sectorNoPinPrompt').prop('checked') && sectorId && sectorKind==='panel') {
    jeedom.cmd.execute({id:cmd.id,success:function(){saNotify('{{Commande Sector Alarm exécutée}}','success');},
      error:function(err){saNotify((err&&err.message)||'{{Commande refusée}}','danger');}});
    return;
  }
  if (typeof window.sectoralarmPinOpen !== 'function') {
    saNotify('{{Pavé PIN indisponible : rechargez cette page}}','danger');
    return;
  }
  // The widget retrieves cmd_id through closest('.cmd[data-cmd_id]').
  // Supply the same structure without adding a persistent dashboard widget.
  var wrapper=document.createElement('div');
  wrapper.className='cmd';
  wrapper.setAttribute('data-cmd_id',String(cmd.id));
  var button=document.createElement('button');
  button.type='button';
  button.textContent=String(cmd.name || cmd.logicalId);
  wrapper.appendChild(button);
  window.sectoralarmPinOpen(button);
}
// Use Jeedom Core's own command update event mechanism (plugin.template.js).
// checkAndUpdateCmd('state', ...) emits cmd updates; our former plain text
// in the commands table never subscribed, so it stayed stale until a reload.
function saNativeCommandStateUpdate(options) {
  var cmdId=String(options && options.cmd_id || '');
  if (!/^\d+$/.test(cmdId)) return;
  var value=options.value;
  if (value===null || value===undefined) value=options.display_value;
  if (value===null || value===undefined) return;
  value=String(value).replace(/<[^>]*>?/g,'');
  $('.sector-native-cmd-table .sector-live-state[data-cmd_id="'+cmdId+'"]').each(function(){
    var state=$(this);
    var previous=state.attr('data-sector-value');
    var unit=(options.unit===null || options.unit===undefined)
      ? (state.attr('data-sector-unit')||'') : String(options.unit);
    state.attr('data-sector-unit',unit);
    state.attr('data-sector-value',value);
    state.text(value.substring(0,50)+(unit?' '+unit:''));
    var title='Date de collecte : '+String(options.collectDate||'')+'\nDate de valeur : '+String(options.valueDate||'');
    if(value.length>50)title+='\n'+value;
    state.attr('title',title);
    if(previous!==undefined && previous!==value) {
      // Same theme colour and short highlight as Jeedom's native command table.
      state.css('color','var(--logo-primary-color)');
      var prior=state.data('sectorFlashTimer');
      if(prior)clearTimeout(prior);
      state.data('sectorFlashTimer',setTimeout(function(){state.css('color','');},1000));
    }
  });
}
function saSubscribeNativeCommandState(cmdId) {
  if (!/^\d+$/.test(String(cmdId))) return;
  if(window.jeedom && jeedom.cmd && typeof jeedom.cmd.addUpdateFunction==='function') {
    // The Core deduplicates identical functions; reloading a command table
    // does not accumulate handlers. Existing dashboard handlers are preserved.
    jeedom.cmd.addUpdateFunction(String(cmdId),saNativeCommandStateUpdate);
  }
}
// Native Jeedom command conventions: cmdAttr bindings and core advanced modal.
// The command identity, type and logical ID are read-only: the plugin owns them.
function saAdvancedCommand(cmdId) {
  if (!/^\d+$/.test(String(cmdId))) return;
  var url='index.php?v=d&modal=cmd.configure&cmd_id='+encodeURIComponent(cmdId);
  // Jeedom 4.4+ uses jeeDialog; older Core versions use the jQuery UI modal.
  if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function') {
    jeeDialog.dialog({id:'jee_modal',title:'{{Configuration avancée de la commande}}',contentUrl:url});
  } else if ($('#md_modal').length && typeof $('#md_modal').dialog === 'function') {
    $('#md_modal').dialog({title:'{{Configuration avancée de la commande}}'}).load(url);
  } else {
    saNotify('{{Fenêtre avancée Jeedom indisponible : rechargez la page}}','danger');
  }
}
// Reuse the core equipment configuration dialog, never implement our own tabs.
// The eqLogic must already have a Jeedom ID (new unsaved central units cannot open it).
function saAdvancedEquipment(eqLogicId) {
  if (!/^\d+$/.test(String(eqLogicId || ''))) {
    saNotify('{{Sauvegardez d’abord cet équipement pour accéder à sa configuration avancée}}','info');
    return;
  }
  var url='index.php?v=d&modal=eqLogic.configure&eqLogic_id='+encodeURIComponent(eqLogicId);
  if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function') {
    jeeDialog.dialog({id:'jee_modal',title:'{{Configuration avancée de l’équipement}}',contentUrl:url});
  } else if ($('#md_modal').length && typeof $('#md_modal').dialog === 'function') {
    $('#md_modal').dialog({title:'{{Configuration avancée de l’équipement}}'}).load(url).dialog('open');
  } else {
    saNotify('{{Fenêtre avancée Jeedom indisponible : rechargez la page}}','danger');
  }
}
// Jeedom 4.6 orders commands with Sortable on tbody (core/js/plugin.template.js).
// Each Sector Alarm equipment has an independent tbody and an independent
// save button, so neither its order nor its changes can leak to another panel.
function saReleaseCommandSort(target) {
  var element=$(target)[0];
  if (!element) return;
  if (element._sectorSortable && typeof element._sectorSortable.destroy==='function') {
    element._sectorSortable.destroy();
  }
  element._sectorSortable=null;
  if (element._sectorJqSortable && typeof $.fn.sortable==='function') {
    $(element).sortable('destroy');
    element._sectorJqSortable=false;
  }
}
function saInitCommandSort(target) {
  var element=$(target)[0];
  if (!element) return;
  saReleaseCommandSort(element);
  if (typeof Sortable!=='undefined' && typeof Sortable.create==='function') {
    // Same SortableJS library and touch behavior as Jeedom 4.6's plugin template.
    element._sectorSortable=Sortable.create(element,{
      delay:100, delayOnTouchOnly:true, touchStartThreshold:20,
      draggable:'tr.sector-cmd', filter:'a, button, input, textarea, label, select',
      preventOnFilter:false, direction:'vertical', chosenClass:'dragSelected',
      onEnd:function(evt){
        if (evt.oldIndex!==evt.newIndex) $(element).attr('data-sector-order-modified','1');
      }
    });
  } else if (typeof $.fn.sortable==='function') {
    // Harmless fallback if a minor Jeedom build exposes jQuery UI instead.
    $(element).sortable({axis:'y',cursor:'move',items:'tr.sector-cmd',
      placeholder:'ui-state-highlight',tolerance:'intersect',forcePlaceholderSize:true,
      cancel:'a, button, input, textarea, label, select',
      update:function(){$(element).attr('data-sector-order-modified','1');}});
    element._sectorJqSortable=true;
  } else {
    saNotify('{{Glisser-déposer indisponible : module Sortable absent}}','warning');
  }
}
// Value metadata belongs to numeric INFO commands only. Numeric counters
// (e.g. camera_image_count) do not need measurement bounds or a unit.
function saCommandValueFields(c,type,subType){
  if(type!=='info' || subType!=='numeric')return {unit:false,bounds:false};
  var logical=String(c.logicalId||'').toLowerCase();
  var name=String(c.name||'').toLowerCase();
  var isCounter=/(?:^|_)(?:count|counter|total|number|quantity)(?:_|$)/.test(logical)
    || /(?:nombre|compteur|images archivées)/i.test(name);
  if(isCounter)return {unit:false,bounds:false};
  var isMeasure=/(?:temperature|humidity|humidite|pressure|pression|voltage|tension|current|courant|power|puissance|energy|energie|luminosity|luminosite|consumption|consommation|level|niveau|percent|percentage|battery_percent)/i.test(logical)
    || /(?:température|temperature|humidité|humidite|pression|tension|courant|puissance|énergie|energie|luminosité|luminosite|consommation|pourcentage)/i.test(name)
    || !!String(c.unite||'').trim();
  return {unit:true,bounds:isMeasure};
}
function saUpdateCommandValueFields(tr,c){
  var type=tr.find('select.cmdAttr[data-l1key="type"]').val();
  var subType=tr.find('select.cmdAttr[data-l1key="subType"]').val();
  var fields=saCommandValueFields(c,type,subType);
  var opts=tr.find('.sector-cmd-value-fields');
  // Keep unsaved input when a user switches among native Jeedom selectors.
  var min=opts.find('.sa-cmd-min').length ? opts.find('.sa-cmd-min').val() : (c.minValue==null?'':c.minValue);
  var max=opts.find('.sa-cmd-max').length ? opts.find('.sa-cmd-max').val() : (c.maxValue==null?'':c.maxValue);
  var unit=opts.find('.sa-cmd-unit').length ? opts.find('.sa-cmd-unit').val() : (c.unite||'');
  opts.empty();
  if(fields.bounds){
    opts.append($('<input type="number" step="any" class="cmdAttr form-control input-sm sa-cmd-min" placeholder="Min" title="Borne minimale">').val(min));
    opts.append($('<input type="number" step="any" class="cmdAttr form-control input-sm sa-cmd-max" placeholder="Max" title="Borne maximale">').val(max));
  }
  if(fields.unit)opts.append($('<input class="cmdAttr form-control input-sm sa-cmd-unit" placeholder="{{Unité}}" title="{{Unité de mesure}}">').val(unit));
  opts.toggle(fields.unit||fields.bounds);
}
function saCommandTable(cmds, target, eqId) {
  var tbody=$(target);
  saReleaseCommandSort(tbody);
  tbody.empty();
  (cmds||[]).forEach(function(c){
    var tr=$('<tr class="cmd sector-cmd">').attr('data-cmd_id',c.id).attr('data-id',c.id);
    var orderCell=$('<td class="hidden-xs sector-cmd-order-cell">');
    orderCell.append($('<i class="fas fa-grip-vertical sector-cmd-grip" aria-hidden="true" title="{{Glisser pour changer l’ordre}}">'));
    orderCell.append($('<span>').text(c.id));
    tr.append(orderCell);
    var name=$('<input class="cmdAttr form-control input-sm sa-cmd-name roundedLeft" data-l1key="name">').val(c.name||'');
    var icon=$('<a class="btn btn-default btn-sm roundedRight" title="{{Icône de la commande}}"><i class="fas fa-icons"></i></a>');
    icon.on('click',function(){saAdvancedCommand(c.id);});
    tr.append($('<td>').append($('<div class="input-group">').append(name,$('<span class="input-group-btn">').append(icon))));
    // Native Jeedom command type/subtype selectors: same markup and positioning
    // as the core command table, without custom colors or border radius.
    var typeHolder=$('<span class="type">').attr('type',c.type||'info');
    var subTypeHolder=$('<span class="subType">').attr('subType',c.subType||'string');
    typeHolder.html(jeedom.cmd.availableType());
    var typeCell=$('<td class="sector-cmd-type-cell">').append(typeHolder,subTypeHolder);
    tr.append(typeCell);
    typeHolder.find('select[data-l1key="type"]').val(c.type||'info');
    jeedom.cmd.changeType(tr,c.subType||'');
    // Le Core génère les sélecteurs : compléter leurs classes de formulaire
    // sans remplacer leur contenu ni le mécanisme natif de changement de type.
    typeCell.find('select.cmdAttr').addClass('form-control input-sm');
    // Keep options consistent with the user's current type selection.
    typeCell.on('change','.cmdAttr[data-l1key="type"]',function(){
      jeedom.cmd.changeType(tr,'');
      typeCell.find('select.cmdAttr').addClass('form-control input-sm');
      saUpdateCommandValueFields(tr,c);
    });
    typeCell.on('change','.cmdAttr[data-l1key="subType"]',function(){saUpdateCommandValueFields(tr,c);});
    if(c.expectedType){typeCell.find('select.cmdAttr').prop('disabled',true);
      if(c.type!==c.expectedType[0]||c.subType!==c.expectedType[1]) typeCell.append($('<span class="text-warning">').text('{{Type à réparer}}'));
    }
    tr.append($('<td>').append($('<code class="sector-logical-id">').text(c.logicalId||'')));
    var opts=$('<td>');
    function option(label,cls,checked){var cb=$('<input type="checkbox" class="cmdAttr">').addClass(cls).prop('checked',String(checked)==='1');return $('<label class="checkbox-inline">').append(cb,' '+label);}
    opts.append(option('{{Afficher}}','sa-cmd-visible',c.isVisible));
    if(c.type==='info')opts.append(option('{{Historiser}}','sa-cmd-history',c.isHistorized));
    if(c.type==='info' && c.subType==='binary')opts.append(option('{{Inverser}}','sa-cmd-invert',c.invertBinary));
    opts.append($('<div class="sector-cmd-value-fields" style="margin-top:6px;display:flex;gap:4px;flex-wrap:wrap">'));
    saUpdateCommandValueFields(tr,c);
    tr.append(opts);
    var state=$('<td>');
    if(c.type==='info') {
      var stateValue=c.state===null||c.state===undefined?'—':String(c.state);
      var stateSpan=$('<span class="cmdAttr cmdTableState sector-live-state" data-l1key="htmlstate">')
        .attr('data-cmd_id',String(c.id))
        .attr('data-sector-unit',String(c.unite||''))
        .attr('data-sector-value',stateValue)
        .text(stateValue.substring(0,50)+(c.unite?' '+c.unite:''));
      state.append(stateSpan);
      saSubscribeNativeCommandState(c.id);
    }
    tr.append(state);
    var actions=$('<td class="sector-cmd-actions-cell">');
    var actionGroup=$('<div class="sector-cmd-action-group">');
    var advanced=$('<a class="btn btn-default btn-xs sector-cmd-advanced" title="{{Configuration avancée}}" aria-label="{{Configuration avancée}}"><i class="fas fa-cogs"></i></a>');
    advanced.on('click',function(){saAdvancedCommand(c.id);});actionGroup.append(advanced);
    if(c.type==='action') {
    var test=$('<a class="btn btn-default btn-xs" title="{{Tester}}"><i class="fas fa-rss"></i> {{Tester}}</a>');
    test.on('click',function(){
      if(['arm','partial','disarm'].indexOf(c.logicalId)>=0){saTestProtectedCommand(c);return;}
      function executeNative(){
        jeedom.cmd.execute({id:c.id,success:function(result){
          if(result && result.status==='skipped'){saNotify('{{Capture ignorée :}} '+result.reason,'warning');return;}
          if(result && result.deferred){saNotify('{{Actualisation reportée}}','info');return;}
          saNotify('{{Commande exécutée}}','success');
          if(c.logicalId==='camera_image_get') $('#sectorQueueSummary').trigger('sectoralarm:queueRefresh');
        },error:function(err){saNotify((err&&err.message)||'{{Commande refusée}}','danger');}});
      }
      if(c.logicalId==='camera_images_clear'){
        saModal('{{Effacer les photos archivées}}','{{Confirmer la suppression des photos de cette caméra ?}}',
          [{label:'{{Effacer les photos}}',style:'btn-danger',value:'delete'}],executeNative);return;
      }
      if(c.subType==='other') executeNative();
      else if(typeof jeedom.cmd.test==='function') jeedom.cmd.test({id:c.id});
      else saNotify('{{Test natif indisponible pour cette commande}}','warning');
    });actionGroup.append(test);
    }
    // Central and peripheral commands have the same native-looking delete icon.
    // The server validates the exact equipment-command association.
    var isPanel=(window.sectorTree||[]).some(function(panel){return String(panel.id)===String(eqId);});
    var isDevice=(window.sectorTree||[]).some(function(panel){
      return (panel.devices||[]).some(function(dev){return String(dev.id)===String(eqId);});
    });
    if(isPanel || isDevice) {
      var del=$('<a class="sector-cmd-delete" title="{{Supprimer cette commande}}" aria-label="{{Supprimer cette commande}}" role="button" tabindex="0"><i class="fas fa-minus-circle"></i></a>');
      del.on('click keydown',function(event){
        if(event.type==='keydown' && event.key!=='Enter' && event.key!==' ') return;
        event.preventDefault();
        saModal('{{Supprimer une commande}}',
          '{{Supprimer définitivement «}} '+(c.name||c.logicalId)+' {{» et son historique ? Elle ne sera recréée que par «}} '+(isPanel?'{{Vérifier / Réparer les commandes}}':'{{Vérifier / Recréer les commandes}}')+' {{». Les scénarios utilisant cette commande peuvent être affectés.}}',
          [{label:'{{Supprimer la commande}}',style:'btn-danger',value:'delete'}],function(){
            del.addClass('disabled');
            $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
              data:{action:isPanel?'deletePanelCommand':'deleteDeviceCommand',operation:isPanel?'deletePanelCommand':'deleteDeviceCommand',id:eqId,cmd_id:c.id},
              success:function(r){if(r.state==='ok'){tr.remove();saNotify('{{Commande supprimée}}','success');}
                else saNotify(typeof r.result==='string'?r.result:'Suppression impossible','danger');},
              error:function(xhr){saNotify('{{Erreur HTTP}} '+xhr.status,'danger');},
              complete:function(){del.removeClass('disabled');}
            });
          });
      });
      actionGroup.append(del);
    }
    actions.append(actionGroup);tr.append(actions);tbody.append(tr);
  });
  if(!cmds||!cmds.length)tbody.append($('<tr>').append($('<td colspan="7">').text('Aucune commande disponible.')));
  saInitCommandSort(tbody);
}
function saCommands(id) {
  saReleaseCommandSort('#sectorCommandList');
  $('#sectorCommandList').empty();
  saApi('commands',id,null,function(cmds){saCommandTable(cmds,'#sectorCommandList',id);});
}
function saDeviceDetails(id, container) {
  var box=$('<div class="sector-device-details">');container.append(box);
  box.append($('<p class="text-muted">').text('Chargement des commandes…'));
  saApi('commands',id,null,function(cmds){
    box.empty();
    var table=$('<table class="table table-bordered table-condensed sector-native-cmd-table">');
    table.append('<thead><tr><th class="hidden-xs">{{ID}}</th><th>{{Nom}}</th><th>{{Type}}</th><th>{{Identifiant logique}}</th><th>{{Options}}</th><th>{{État}}</th><th>{{Actions}}</th></tr></thead>');
    var tbody=$('<tbody>');table.append(tbody);box.append($('<div class="table-responsive">').append(table));
    saCommandTable(cmds,tbody,id);

  });
}
function saSaveCommandTable(eqId,root,done,failed,silent){
  var changes=[];
  $(root).find('tr.sector-cmd').each(function(){var tr=$(this);
    changes.push({id:tr.attr('data-id'),order:changes.length,name:tr.find('.sa-cmd-name').val(),
      type:tr.find('select.cmdAttr[data-l1key="type"]').val(),
      subType:tr.find('select.cmdAttr[data-l1key="subType"]').val(),
      isVisible:tr.find('.sa-cmd-visible').prop('checked')?1:0,
      isHistorized:tr.find('.sa-cmd-history').prop('checked')?1:0,
      invertBinary:tr.find('.sa-cmd-invert').prop('checked')?1:0});
    // Omitted controls must not clear previously persisted Jeedom metadata.
    var change=changes[changes.length-1];
    if(tr.find('.sa-cmd-min').length)change.minValue=tr.find('.sa-cmd-min').val()||'';
    if(tr.find('.sa-cmd-max').length)change.maxValue=tr.find('.sa-cmd-max').val()||'';
    if(tr.find('.sa-cmd-unit').length)change.unite=tr.find('.sa-cmd-unit').val()||'';
  });
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:'saveCommands',operation:'saveCommands',id:eqId,commands:JSON.stringify(changes)},
    success:function(r){if(r.state==='ok'){$(root).removeAttr('data-sector-order-modified');if(done)done();}else {var msg=typeof r.result==='string'?r.result:'{{Échec de sauvegarde}}';if(!silent)saMessage(msg);if(failed)failed(msg);}},
    error:function(xhr){var msg='{{Erreur HTTP}} '+xhr.status;if(!silent)saMessage(msg);if(failed)failed(msg);}});
}
// Jeedom Core 4.4+: use jeeDialog for the complete native window chrome
// (title, maximize, resize, close and user theme). Never build a look-alike.
function saHasNativeDialog(){
  return typeof window.jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function';
}
function saDialogEscape(value){
  return String(value == null ? '' : value).replace(/[&<>"']/g,function(c){
    return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
  });
}
function saCloseDialog(id){
  var el=document.getElementById(id);
  if(!el)return;
  if(el._jeeDialog && typeof el._jeeDialog.close==='function')el._jeeDialog.close();
  else $(el).modal('hide');
}
// The Core keeps closed dialogs to reuse them: register an onClose callback,
// not the Bootstrap hidden event when jeeDialog owns the window.
function saOnDialogClose(id,callback){
  var el=document.getElementById(id);
  if(el && el._jeeDialog){
    var options=el._jeeDialog.options;
    var previous=options.onClose;
    options.onClose=function(){
      options.onClose=previous;
      if(typeof previous==='function')previous();
      callback();
    };
  }else $('#'+id).one('hidden.bs.modal',callback);
}
function saDeviceTitle(name){
  var title=$('#saDeviceDialog .jeeDialogTitle > span.title');
  if(title.length)title.text(name||'{{Périphérique}}');
  else $('#saDeviceDialogTitle').text(name||'{{Périphérique}}');
}
// A single Bootstrap/Jeedom-style modal hosts the existing device form. Moving
// the nodes (not cloning) preserves pending changes and the per-device save handlers.
function saOpenDeviceDetails(wrap,body,device){
  if(saHasNativeDialog()){
    var existing=document.getElementById('saDeviceDialog');
    if(existing && !existing.classList.contains('hidden') && existing.style.display!=='none')return;
    // Jeedom builds and owns the header, its Maximize button and its backdrop.
    // Restore the SAME form nodes before Jeedom clears the dialog on close.
    var modal=jeeDialog.dialog({
      id:'saDeviceDialog',title:saDialogEscape(device.name||'{{Périphérique}}'),
      width:'min(1080px,96vw)',height:'min(82vh,820px)',top:'6vh',
      backdrop:true,setFooter:false,
      beforeClose:function(){
        var current=$('#saDeviceDialog');
        var previous=current.data('sectorBody'),owner=current.data('sectorOwner');
        if(previous && owner && owner.length)previous.hide().appendTo(owner);
        current.removeData('sectorBody').removeData('sectorOwner');
      }
    });
    $(modal).data('sectorBody',body).data('sectorOwner',wrap);
    var content=$(modal).find('.jeeDialogContent');
    content.empty().append(body.show());
    // A Jeedom dialog may be moved/maximized; never impose Bootstrap geometry.
    return;
  }
  // Compatibility with older Jeedom releases that lack jeeDialog.
  var modal=$('#saDeviceDialog');
  if(!modal.length){
    modal=$('<div class="modal fade sector-device-dialog" id="saDeviceDialog" tabindex="-1" role="dialog" aria-labelledby="saDeviceDialogTitle">');
    var dialog=$('<div class="modal-dialog modal-lg" role="document">');
    var content=$('<div class="modal-content">');
    var header=$('<div class="modal-header">').append(
      $('<button type="button" class="close" data-dismiss="modal" aria-label="{{Fermer}}">').append($('<span aria-hidden="true">').text('×')),
      $('<h4 class="modal-title" id="saDeviceDialogTitle">'));
    content.append(header,$('<div class="modal-body" id="saDeviceDialogBody">'));
    dialog.append(content);modal.append(dialog);$('body').append(modal);
    modal.on('hidden.bs.modal',function(){
      if(modal.data('sectorSuspended'))return;
      var previous=modal.data('sectorBody'),owner=modal.data('sectorOwner');
      if(previous && owner && owner.length)previous.hide().appendTo(owner);
      modal.removeData('sectorBody').removeData('sectorOwner');
    });
  }
  if(modal.hasClass('in'))return;
  modal.data('sectorBody',body).data('sectorOwner',wrap);
  saDeviceTitle(device.name);
  body.show().appendTo(modal.find('#saDeviceDialogBody').empty());
  modal.modal('show');
}
// Le Core Jeedom conserve le mode tableau dans le cookie et le profil thème.
// Les deux listes de ce plugin partagent la même préférence d'affichage.
function saApplyJeedomListMode(enabled){
  saDeviceDisplayAsTable=!!enabled;
  var panelGrid=$('#sectorHome .sector-grid');
  panelGrid.toggleClass('containerAsTable',saDeviceDisplayAsTable);
  panelGrid.children('.sector-card').toggleClass('displayAsTable',saDeviceDisplayAsTable)
    .find('.hiddenAsCard').toggleClass('hidden',!saDeviceDisplayAsTable);
  var devices=$('#sectorDeviceTree');
  devices.toggleClass('containerAsTable',saDeviceDisplayAsTable);
  devices.children('.sector-device-card').toggleClass('displayAsTable',saDeviceDisplayAsTable);
  [['#bt_sectorDisplayAsTable','{{centrales}}'],['#bt_sectorDeviceDisplayAsTable','{{périphériques}}']].forEach(function(item){
    $(item[0]).attr({
      'aria-pressed':String(saDeviceDisplayAsTable),
      'aria-label':saDeviceDisplayAsTable?'{{Afficher les}} '+item[1]+' {{en icônes}}':'{{Afficher les}} '+item[1]+' {{en liste}}',
      'title':saDeviceDisplayAsTable?'{{Afficher les}} '+item[1]+' {{en icônes}}':'{{Afficher les}} '+item[1]+' {{en liste}}'
    }).find('i').toggleClass('fa-grip-lines',!saDeviceDisplayAsTable).toggleClass('fa-th-large',saDeviceDisplayAsTable);
  });
}
function saUpdateDeviceDisplay(){saApplyJeedomListMode(saDeviceDisplayAsTable);}
function saToggleJeedomListMode(){
  saApplyJeedomListMode(!saDeviceDisplayAsTable);
  if(typeof setCookie==='function')setCookie('jeedom_displayAsTable',String(saDeviceDisplayAsTable),2);
}
function saFilterDeviceCards(){
  var term=String($('#sectorDeviceFilter').val()||'').trim().toLocaleLowerCase();
  $('#sectorDeviceTree > .sector-device-card').each(function(){
    $(this).toggle(!term || String($(this).attr('data-device-search')||'').toLocaleLowerCase().indexOf(term)!==-1);
  });
}
$('#sectorDeviceFilter').on('input',saFilterDeviceCards);
$('#bt_sectorResetDeviceFilter').on('click',function(){$('#sectorDeviceFilter').val('').trigger('input').trigger('focus');});
$('#bt_sectorDeviceDisplayAsTable').on('click',saToggleJeedomListMode);
// Shared native Jeedom equipment image controls (panels and peripherals).
function saEquipmentImagePanel(d,equipmentLabel,onImageChange){
    // Jeedom Core owns the image library and the equipment image storage.
    // jeedomUtils.chooseIcon(..., {img:true}) -> Core uploadImage -> getImage().
    // No private image gallery, path in plugin configuration, or duplicate image file.
    var defaultEquipmentImage='plugins/sectoralarm/plugin_info/sectoralarm_icon.png';
    var currentImage=String(d.image||defaultEquipmentImage);
    var imagePanel=$('<section class="sector-device-image-panel">');
    var imageLegend=$('<legend>').append($('<i class="far fa-image" aria-hidden="true">'),' Image '+equipmentLabel);
    var imageHint=$('<p class="text-muted">').text('{{Cette image est utilisée dans les vues icônes et liste de Jeedom.}}');
    var imagePreview=$('<img class="sector-device-image-preview" alt="{{Aperçu de l’image de l’équipement}}">').attr('src',currentImage);
    var chooseImageButton=$('<button type="button" class="btn btn-primary">').append(
      $('<i class="far fa-images" aria-hidden="true">'),' {{Choisir dans la bibliothèque Jeedom}}');
    var resetImageButton=$('<button type="button" class="btn btn-link sector-device-image-reset">')
      .text('{{Rétablir l’image par défaut}}');
    var imageStatus=$('<div class="alert sector-device-image-status" role="status" aria-live="polite">').hide();
    var imageBusy=false;
    function setImageBusy(busy){
      imageBusy=busy;
      chooseImageButton.prop('disabled',busy);
      resetImageButton.prop('disabled',busy);
    }
    function reportImageStatus(message,isError){
      if(!isError){
        // Native Jeedom notification: short-lived, at the position selected
        // in the user's Jeedom notification preferences (e.g. bottom-right).
        // Never put a success banner inside the equipment parameter form.
        imageStatus.hide().text('');
        if(window.jeedomUtils && typeof jeedomUtils.showAlert==='function'){
          jeedomUtils.showAlert({message:message,level:'success'});
        }else{
          saNotify(message,'success');
        }
        return;
      }
      // Keep actionable errors visible inside the equipment dialog.
      imageStatus.removeClass('alert-success alert-danger')
        .addClass('alert-danger').text(message).show();
    }
    function updateImageView(path,hasCustom){
      currentImage=String(path||defaultEquipmentImage);
      d.image=currentImage;
      d.has_custom_image=!!hasCustom;
      imagePreview.attr('src',currentImage);
      onImageChange(currentImage);
      resetImageButton.toggle(!!hasCustom);
    }
    function nativeImageRequest(action,fileData,fileName){
      // Native Jeedom Core manages the eqLogic image: no plugin image storage.
      // uploadImage requires a multipart FILE, not an image filename as POST text.
      setImageBusy(true);
      function imageSucceeded(result){
        var imagePath=result&&typeof result.filepath==='string'?result.filepath:'';
        if(!imagePath || (action==='uploadImage' && imagePath===defaultEquipmentImage)){
          imageFailed('{{Jeedom n’a pas renvoyé la nouvelle image de l’équipement.}}');
          return;
        }
        updateImageView(imagePath,action==='uploadImage');
        reportImageStatus(action==='removeImage'?'{{Image par défaut rétablie}}':'Image '+equipmentLabel+' {{mise à jour}}',false);
        setImageBusy(false);
      }
      function imageFailed(message){
        reportImageStatus(message||'{{Erreur de mise à jour de l’image Jeedom}}',true);
        setImageBusy(false);
      }
      if(action==='removeImage' && typeof jeedom!=='undefined' && jeedom.eqLogic &&
          typeof jeedom.eqLogic.removeImage==='function'){
        jeedom.eqLogic.removeImage({id:d.id,
          success:function(result){imageSucceeded(result||{});},
          error:function(error){imageFailed(error&&error.message);}
        });
        return;
      }
      var payload={action:action,id:d.id};
      var requestOptions={url:'core/ajax/eqLogic.ajax.php',type:'POST',dataType:'json',
        success:function(response){
          if(!response||response.state!=='ok'){
            imageFailed(response&&response.result);
            return;
          }
          imageSucceeded(response.result||{});
        },
        error:function(xhr){imageFailed('{{Erreur Jeedom lors de la modification de l’image (HTTP}} '+xhr.status+')');}
      };
      if(action==='uploadImage'){
        if(!fileData || !fileName){imageFailed('Fichier image manquant');return;}
        // Core uploadImage reads $_FILES['file'] and checks the original extension.
        var upload=new FormData();
        upload.append('action','uploadImage');
        upload.append('id',String(d.id));
        upload.append('file',fileData,fileName);
        requestOptions.data=upload;
        requestOptions.processData=false;
        requestOptions.contentType=false;
      }else{
        requestOptions.data=payload;
      }
      $.ajax(requestOptions);
    }
    chooseImageButton.on('click',function(){
      if(imageBusy)return;
      if(typeof jeedomUtils==='undefined'||typeof jeedomUtils.chooseIcon!=='function'){
        reportImageStatus('{{La bibliothèque d’images native Jeedom n’est pas disponible sur cette version.}}',true);
        return;
      }
      jeedomUtils.chooseIcon(function(selectedHtml){
        // Jeedom's native image selector returns <img src="data/img/…">.
        // Unlike its background-image gallery, it does NOT set data-filename.
        var selected=$('<div>').html(selectedHtml||'').find('img').first();
        var src=String(selected.attr('src')||'');
        if(!src){
          reportImageStatus('{{Sélectionnez une image dans l’onglet Images de la bibliothèque Jeedom.}}',true);
          return;
        }
        var sourceUrl;
        try { sourceUrl=new URL(src,document.baseURI); }
        catch(e){ reportImageStatus('{{Chemin de l’image Jeedom invalide.}}',true);return; }
        // Only accept image files from the Jeedom-managed image library.
        // Fetch the image through the browser and send the binary to the native
        // eqLogic uploadImage endpoint: no guesswork about server filesystem paths.
        if(sourceUrl.origin!==window.location.origin ||
            !/(?:^|\/)data\/img\/.+\.(?:png|jpe?g|gif|svg|webp)$/i.test(sourceUrl.pathname)){
          reportImageStatus('{{L’image sélectionnée ne provient pas de la bibliothèque Jeedom.}}',true);
          return;
        }
        var fileName;
        try { fileName=decodeURIComponent(sourceUrl.pathname.split('/').pop()); }
        catch(e){ reportImageStatus('Nom de fichier image invalide.',true);return; }
        setImageBusy(true);
        imageStatus.hide();
        fetch(sourceUrl.href,{credentials:'same-origin'}).then(function(response){
          if(!response.ok)throw new Error('Image Jeedom inaccessible (HTTP '+response.status+')');
          var contentType=response.headers.get('Content-Type')||'';
          if(contentType && !/^(image\/|application\/octet-stream)/i.test(contentType))
            throw new Error('{{La bibliothèque Jeedom ne renvoie pas un fichier image.}}');
          return response.blob();
        }).then(function(blob){
          if(!blob.size || blob.size>5000000)
            throw new Error('{{Image vide ou supérieure à la limite Jeedom de 5 Mo.}}');
          nativeImageRequest('uploadImage',blob,fileName);
        }).catch(function(error){
          reportImageStatus((error&&error.message)||'{{Impossible de lire l’image sélectionnée.}}',true);
          setImageBusy(false);
        });
      },{img:true});
    });
    resetImageButton.on('click',function(){
      if(imageBusy||!d.has_custom_image)return;
      imageStatus.hide();
      nativeImageRequest('removeImage');
    });
    imagePanel.append(imageLegend,imageHint,
      $('<div class="sector-device-image-preview-wrap">').append(imagePreview),
      $('<div class="sector-device-image-actions">').append(chooseImageButton,resetImageButton),
      imageStatus,
      $('<small class="text-muted">').text('{{Choix appliqué immédiatement à cet équipement par Jeedom.}}'));
    updateImageView(currentImage,d.has_custom_image);
    return imagePanel;
}

function saRenderDeviceTree(tree) {
  var oldModal=$('#saDeviceDialog');
  if(oldModal.length){saCloseDialog('saDeviceDialog');if(!oldModal[0]._jeeDialog){oldModal.remove();if(!$('.modal.in').length){$('.modal-backdrop').remove();$('body').removeClass('modal-open');}}}
  var root=$('#sectorDeviceTree').empty();
  $('#sectorDeviceBulkTools').hide();
  $('#sectorBulkObject').val('__choose__');
  if(!tree){root.text('{{Aucun périphérique associé à cet équipement.}}');return;}
  if(!tree.devices||!tree.devices.length){root.text('{{Aucun périphérique découvert pour cette centrale.}}');return;}
  $('#sectorDeviceBulkTools').show();
  $('#sectorBulkScope').text('{{Actions limitées aux}} '+tree.devices.length+' {{périphériques de «}} '+tree.name+' {{». Les autres installations et les commandes sont conservées.}}');
  tree.devices.forEach(function(d){
    var wrap=$('<div class="sector-device sector-device-card eqLogicDisplayCard cursor" role="button" tabindex="0">')
      .attr('data-device-id',String(d.id)).attr('data-eqLogic_id',String(d.id)).attr('data-device-search',(d.name||'')+' '+(d.kind||'')+' '+(d.remote_name||''));
    var headTitle=$('<span class="name sector-device-card-name">');
    function updateObjectBadge(){
      // Native eqLogic::getHumanName(true, true) is generated on the server.
      // After a local rename / object change, use the native Jeedom object label.
      var selected=(window.sectorObjects||[]).find(function(o){return String(o.id)===String(d.object_id);});
      // Reconstituer la présentation de eqLogic::getHumanName(true, true) après
      // un changement local : badge natif Jeedom, <br>, nom en gras.
      // L'apparence du badge est produite côté PHP par jeeObject::getHumanName.
      headTitle.empty();
      if(selected && selected.label_html){headTitle.append(selected.label_html);}
      else{headTitle.append($('<span class="label labelObjectHuman">').text('Aucun'));}
      headTitle.append(document.createElement('br'),$('<strong>').text(' '+(d.name||'')));
    }
    function updateHeading(){
      updateObjectBadge();
      wrap.attr('data-device-search',(d.name||'')+' '+(d.kind||'')+' '+(d.remote_name||''));
      var activeModal=$('#saDeviceDialog');
      if(activeModal.data('sectorOwner') && activeModal.data('sectorOwner')[0]===wrap[0]){
        saDeviceTitle(d.name);
      }
      saFilterDeviceCards();
    }
    var body=$('<div class="sector-device-hidden-body" style="display:none">');
    // The API name remains available through the sector_name info command.
    // Le nom Jeedom est éditable dans Paramètres et enregistré avec les autres réglages.
    var localName=$('<input type="text" class="form-control input-sm sa-device-name" maxlength="190" autocomplete="off">')
      .val(d.name||'').attr('aria-label','{{Nom du périphérique}}');
    var nameRow=$('<div class="sector-device-name-row">')
      .append($('<label>').text('{{Nom}} ').append(localName));
    var restoreRequested=false;
    var options=$('<div class="sector-device-options">');
    var object=$('<select class="form-control input-sm sa-device-object">').append($('<option value="">').text('Aucun objet'));
    (window.sectorObjects||[]).forEach(function(o){object.append($('<option>').val(o.id).text('\u00a0'.repeat((Number(o.depth)||0)*4)+(o.name||'')));});
    object.val(d.object_id==null?'':String(d.object_id));
    // Exact native Jeedom categories; checkbox values are stored on the eqLogic.
    var categoryRow=$('<div class="sector-device-category-row">');
    var categoryChoices=$('<div class="sector-device-category-choices">');
    var categoryInputs={};
    (window.sectorCategories||[]).forEach(function(cat){
      var key=String(cat.key||'');
      if(!key)return;
      var checked=String((d.category||{})[key]||'0')==='1';
      var checkbox=$('<input type="checkbox" class="sa-device-category">').attr('data-category',key).prop('checked',checked);
      categoryInputs[key]=checkbox;
      categoryChoices.append($('<label class="checkbox-inline">').append(checkbox,' '+String(cat.name||key)));
    });
    categoryRow.append($('<span class="sector-device-category-title">').text('{{Catégorie}}'),categoryChoices);
    categoryRow.append($('<small class="text-muted sector-device-primary-category-help">').text('{{Couleur de la tuile : catégorie principale Jeedom (première catégorie active).}}'));
    function selectedCategories(){
      var result={};
      Object.keys(categoryInputs).forEach(function(key){result[key]=categoryInputs[key].prop('checked')?1:0;});
      return result;
    }
    var visible=$('<input type="checkbox" class="sa-device-visible">').prop('checked',String(d.isVisible)==='1');
    var enabled=$('<input type="checkbox" class="sa-device-enabled">').prop('checked',String(d.isEnable)==='1');
    updateHeading();
    var advanced=$('<button type="button" class="btn btn-default btn-sm" title="{{Configuration avancée native Jeedom}}">')
      .append($('<i class="fas fa-cogs" aria-hidden="true">'),' {{Configuration avancée}}');
    advanced.on('click',function(){saAdvancedEquipment(d.id);});
    var save=$('<button type="button" class="btn btn-success btn-sm">').append($('<i class="fas fa-check-circle" aria-hidden="true">'),' {{Sauvegarder}}');
    var refresh=$('<button type="button" class="btn btn-info btn-sm">').text('{{Rafraîchir}}');
    var reset=$('<button type="button" class="btn btn-warning btn-sm">')
      .append($('<i class="fas fa-redo">'),' {{Vérifier / Recréer les commandes}}');
    var resetHelp=$('<i class="fas fa-question-circle tooltips" tabindex="0" role="img" aria-label="{{Aide sur la vérification des commandes}}">')
      .attr('title','{{Recrée les commandes manquantes et répare leurs types, sans supprimer les commandes existantes ni leurs historiques. Les anciennes commandes déjà supprimées reçoivent un nouvel identifiant.}}');
    var remove=$('<button type="button" class="btn btn-danger btn-sm">').append($('<i class="fas fa-minus-circle" aria-hidden="true">'),' {{Supprimer}}');
    // The photo cleanup panel is opt-in by actual local archive content.
    // Keep it hidden while the count is unknown, including on HTTP errors.
    var photoCleanup=null;
    var photoCountRequest=0;
    function refreshCameraPhotoSection(){
      if(!photoCleanup)return;
      var request=++photoCountRequest;
      photoCleanup.hide();
      $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
        data:{action:'cameraPhotoCount',operation:'cameraPhotoCount',id:d.id},
        success:function(r){
          if(request!==photoCountRequest || !$.contains(document,photoCleanup[0]))return;
          var count=r.state==='ok'?Number((r.result||{}).photo_count):0;
          photoCleanup.toggle(Number.isFinite(count) && count>0);
        },
        error:function(){if(request===photoCountRequest)photoCleanup.hide();}
      });
    }
    if(d.kind==='camera') {
      var clearPhotos=$('<button type="button" class="btn btn-danger btn-sm">')
        .append($('<i class="fas fa-trash-alt" aria-hidden="true">'),' {{Effacer les photos de cette caméra}}');
      clearPhotos.on('click',function(){
        if(clearPhotos.prop('disabled'))return;
        var dialogBody=saModal('{{Supprimer les photos de cette caméra}}',
          '{{Supprimer définitivement toutes les photos archivées localement pour «}} '+d.name+' {{» ? Les photos Sector Alarm distantes ne sont pas affectées.}}',
          [{label:'{{Effacer toutes les photos}}',style:'btn-danger',value:'delete'}],function(choice){
            if(choice!=='delete' || clearPhotos.prop('disabled'))return;
            clearPhotos.prop('disabled',true);
            function eraseCameraPhotos(){
              $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
                data:{action:'clearCameraPhotos',operation:'clearCameraPhotos',id:d.id,confirm:'DELETE'},
                success:function(r){if(r.state==='ok'){saNotify((r.result.deleted||0)+' {{photo(s) supprimée(s)}}','success');refreshCameraPhotoSection();}else saMessage(r.result||'{{Erreur de suppression}}');},
                error:function(x){saMessage('{{Erreur HTTP}} '+x.status);},complete:function(){clearPhotos.prop('disabled',false);}
              });
            }
            if(!downloadCameraCheckbox.prop('checked')){eraseCameraPhotos();return;}
            var form=new URLSearchParams();form.set('id',String(d.id));
            fetch('plugins/sectoralarm/core/php/photo_export.php',{
              method:'POST',credentials:'same-origin',
              headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:form.toString()
            }).then(function(response){
              if(!response.ok)return response.text().then(function(msg){throw new Error(msg||('{{Erreur HTTP}} '+response.status));});
              if((response.headers.get('Content-Type')||'').indexOf('application/zip')<0)
                throw new Error('{{La réponse ne contient pas une archive ZIP}}');
              return response.blob();
            }).then(function(blob){
              saDownloadPhotoBlob(blob,'sectoralarm_photos_camera_'+d.id+'.zip');
              saModal('{{Confirmer l’effacement des photos de cette caméra}}',
                '{{Le téléchargement du ZIP de «}} '+d.name+' {{» a été lancé. Vérifiez qu’il est bien enregistré avant de supprimer ses photos locales.}}',
                [{label:'{{J’ai enregistré le ZIP : effacer les photos}}',style:'btn-danger',value:'confirmed'}],
                function(value){if(value==='confirmed')eraseCameraPhotos();else clearPhotos.prop('disabled',false);},
                function(){clearPhotos.prop('disabled',false);});
            }).catch(function(error){saMessage('{{Photos conservées :}} '+error.message);clearPhotos.prop('disabled',false);});
          });
        var downloadCameraCheckbox=$('<input type="checkbox">');
        dialogBody.append($('<div class="checkbox">').append(
          $('<label class="checkbox-inline">').append(downloadCameraCheckbox,' {{Télécharger les photos avant effacement}}')));
      });
    }

    var topActions=$('<div class="sector-device-top-actions" aria-label="{{Actions du périphérique}}">')
      .append($('<div class="btn-group sector-native-action-group" role="group" aria-label="{{Actions du périphérique}}">').append(advanced,save,remove));
    var objectRow=$('<div class="sector-device-object-row">')
      .append($('<label>').text('{{Objet parent}} ').append(object));
    var togglesRow=$('<div class="sector-device-toggles">')
      .append($('<label class="checkbox-inline">').append(enabled,' {{Activer}}'))
      .append($('<label class="checkbox-inline">').append(visible,' {{Visible}}'));
    options.append(nameRow,objectRow,categoryRow,togglesRow);
    var imagePanel=saEquipmentImagePanel(d,'{{du périphérique}}',function(path){wrap.children('img').first().attr('src',path);});
    var commandTools=$('<div class="sector-device-command-tools">').append(refresh,reset,resetHelp);
    // La modale enregistre uniquement le périphérique actuellement ouvert.
    // Do not reload command rows: doing so could discard in-progress edits.
    function saveThisDevice(done,failed,silent){
      if(save.prop('disabled')){if(failed)failed('{{Sauvegarde déjà en cours}}');return;}
      var pendingName=String(localName.val()||'').trim();
      if(!pendingName || pendingName.length>190){
        var invalidName='{{Le nom du périphérique est requis (190 caractères maximum)}}';
        if(!silent)saMessage(invalidName);
        if(failed)failed(invalidName);
        return;
      }
      save.prop('disabled',true);
      $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
        data:{action:'saveDevice',operation:'saveDevice',id:d.id,name:pendingName,use_remote_name:restoreRequested?1:0,
          object_id:object.val(),categories:JSON.stringify(selectedCategories()),isVisible:visible.prop('checked')?1:0,isEnable:enabled.prop('checked')?1:0},
        success:function(r){
          if(r.state!=='ok'){
            var message=typeof r.result==='string'?r.result:'{{Erreur de sauvegarde}}';
            save.prop('disabled',false);
            if(!silent)saMessage(message);
            if(failed)failed(message);
            return;
          }
          d.name=(r.result||{}).name||pendingName;d.custom_name=(r.result||{}).custom_name;
          localName.val(d.name);
          d.object_id=object.val();d.category=selectedCategories();d.isVisible=visible.prop('checked')?1:0;d.isEnable=enabled.prop('checked')?1:0;
          restoreRequested=false;updateHeading();
          var rows=commandsPane.find('.sector-device-details tbody');
          if(!rows.length){
            save.prop('disabled',false);
            if(!silent)saNotify('{{Périphérique sauvegardé (commandes non chargées)}}','success');
            if(done)done();
            return;
          }
          saSaveCommandTable(d.id,rows,function(){
            save.prop('disabled',false);
            if(!silent)saNotify('{{Périphérique et commandes sauvegardés}}','success');
            if(done)done();
          },function(message){
            save.prop('disabled',false);
            if(failed)failed(message||'{{Échec de sauvegarde des commandes}}');
          },silent);
        },error:function(x){
          save.prop('disabled',false);
          var message='{{Erreur HTTP}} '+x.status;
          if(!silent)saMessage(message);
          if(failed)failed(message);
        }
      });
    }
    save.on('click',function(){saveThisDevice();});
    refresh.on('click',function(){saApi('refreshDevice',d.id,null,function(){saNotify('{{Périphérique actualisé}}','success');commandsPane.find('.sector-device-details').remove();saDeviceDetails(d.id,commandsPane);});});
    reset.on('click',function(){
      saModal('{{Vérifier / Recréer les commandes}}',
        '{{Vérifier les commandes de «}} '+d.name+' {{» et recréer les commandes manquantes selon son type et les capacités déjà connues ? Les commandes existantes, leurs identifiants et historiques seront conservés. Un rafraîchissement ciblé complétera les mesures si l’API est disponible.}}',
        [{label:'{{Vérifier / Recréer}}',style:'btn-warning',value:'reset'}],function(){
          reset.prop('disabled',true);
          $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
            data:{action:'resetDeviceCommands',operation:'resetDeviceCommands',id:d.id},
            success:function(r){
              if(r.state==='ok'){
                var result=r.result||{};
                commandsPane.find('.sector-device-details').remove();
                saDeviceDetails(d.id,commandsPane);
                var msg='{{Commandes :}} '+(result.created||0)+' {{recréées,}} '+(result.corrected||0)+' {{réparées,}} '+(result.unchanged||0)+ ' {{conformes}}';
                var complete=result.refresh==='ok';
                if(!complete)msg+=' {{— complément API}} '+(result.refresh==='deferred'?'{{reporté}}':'{{indisponible}}')+' {{; utilisez Rafraîchir dès que possible.}}';
                saNotify(msg,complete?'success':'warning');
              } else saNotify(typeof r.result==='string'?r.result:'{{Réparation impossible}}','danger');
            },
            error:function(xhr){saNotify('{{Erreur HTTP}} '+xhr.status+' {{: réparation des commandes incomplète}}','danger');},
            complete:function(){reset.prop('disabled',false);}
          });
        });
    });
    remove.on('click',function(){
      saModal('{{Supprimer un périphérique}}', 'Que souhaitez-vous faire avec « '+d.name+' » ?', [
        {label:'{{Supprimer et autoriser la redécouverte}}',style:'btn-primary',value:0},
        {label:'{{Supprimer et exclure des découvertes}}',style:'btn-danger',value:1}
      ],function(exclude){
        $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',data:{action:'deleteDevice',operation:'deleteDevice',id:d.id,exclude:exclude},success:function(r){if(r.state==='ok'){saNotify('{{Périphérique supprimé}}','success');saCloseDialog('saDeviceDialog');wrap.remove();}else saMessage(r.result||'{{Erreur de suppression}}');},error:function(x){saMessage('{{Erreur HTTP}} '+x.status);}});
      });
    });
    // Sous-onglets locaux, limités à cette fiche périphérique : mêmes classes visuelles
    // que Jeedom, sans navigation ni activation des onglets de la centrale.
    var tabBase='sectorDevice'+String(d.id).replace(/[^a-zA-Z0-9_-]/g,'_');
    var tabs=$('<ul class="nav nav-tabs sector-device-tabs" role="tablist">');
    var paramsLink=$('<a href="#" role="tab" aria-selected="true">')
      .append($('<i class="fas fa-cog" aria-hidden="true">'),' {{Paramètres}}');
    var commandsLink=$('<a href="#" role="tab" aria-selected="false">')
      .append($('<i class="fas fa-list-alt" aria-hidden="true">'),' {{Commandes}}');
    var paramsTab=$('<li class="active" role="presentation">').append(paramsLink);
    var commandsTab=$('<li role="presentation">').append(commandsLink);
    tabs.append(paramsTab,commandsTab);
    var tabContent=$('<div class="tab-content sector-device-tab-content">');
    var paramsPane=$('<div class="tab-pane active" role="tabpanel">').attr('id',tabBase+'Params');
    var commandsPane=$('<div class="tab-pane" role="tabpanel">').attr('id',tabBase+'Commands');
    paramsLink.attr({'aria-controls':tabBase+'Params','aria-labelledby':tabBase+'ParamsLink','id':tabBase+'ParamsLink'});
    commandsLink.attr({'aria-controls':tabBase+'Commands','aria-labelledby':tabBase+'CommandsLink','id':tabBase+'CommandsLink'});
    function switchDeviceTab(toCommands){
      paramsTab.toggleClass('active',!toCommands);
      commandsTab.toggleClass('active',toCommands);
      paramsPane.toggleClass('active',!toCommands);
      commandsPane.toggleClass('active',toCommands);
      paramsLink.attr('aria-selected',String(!toCommands));
      commandsLink.attr('aria-selected',String(toCommands));
    }
    paramsLink.on('click',function(e){e.preventDefault();switchDeviceTab(false);});
    commandsLink.on('click',function(e){e.preventDefault();switchDeviceTab(true);});
    // Native Bootstrap / Jeedom grid: .container-fluid offsets the .row negative
    // gutters, otherwise the left-side labels are clipped by jeeDialog scrolling.
    paramsPane.append($('<div class="container-fluid">').append(
      $('<div class="row sector-device-params-layout">')
        .append($('<div class="col-xs-12 col-lg-6 sector-device-general-params">').append(options))
        .append($('<div class="col-xs-12 col-lg-6">').append(imagePanel))));
    commandsPane.append(commandTools);
    tabContent.append(paramsPane,commandsPane);
    var deviceToolbar=$('<div class="sector-device-toolbar">').append(tabs,topActions);
    body.append(deviceToolbar,tabContent);
    if(d.kind==='camera') {
      photoCleanup=$('<div class="sector-device-photo-cleanup" style="display:none">');
      var photoDescription=$('<div class="sector-device-photo-cleanup-description">')
        .append($('<strong>').text('{{Gestion des photos archivées}}'))
        .append($('<small class="text-muted">').text('{{Efface uniquement les photos stockées localement pour cette caméra, sans supprimer les photos sur Sector Alarm.}}'));
      // Reuse the existing guarded clearCameraPhotos handler and confirmation dialog.
      clearPhotos.empty().append($('<i class="fas fa-trash-alt" aria-hidden="true">'),' {{Effacer les photos}}');
      photoCleanup.append(photoDescription,clearPhotos);
      paramsPane.append(photoCleanup);
    }
    // Structure du plugin Zigbee officiel Jeedom : .eqLogicDisplayCard > img > br > span.name.
    // Pas de sous-titre "Caméra" : le Core affiche le badge de l'objet puis le nom.
    var img=$('<img alt="">').attr('src',d.image||'plugins/sectoralarm/plugin_info/sectoralarm_icon.png');
    if(d.human_name_html){headTitle.html(d.human_name_html);}else{updateObjectBadge();}
    wrap.append(img,document.createElement('br'),headTitle,body);root.append(wrap);
    function openDetails(){refreshCameraPhotoSection();if(!body.data('loaded')){body.data('loaded',true);saDeviceDetails(d.id,commandsPane);}saOpenDeviceDetails(wrap,body,d);}
    wrap.on('click',function(e){if($(e.target).closest('button,input,select,a').length)return;openDetails();});
    wrap.on('keydown',function(e){if((e.key==='Enter'||e.key===' ')&&e.target===wrap[0]){e.preventDefault();openDetails();}});
  });
  saUpdateDeviceDisplay();
  saFilterDeviceCards();
}
// Persist all changes on the server using a single selected parent-panel ID.
// The server independently verifies both the Jeedom parent and remote PanelId.
function saBulkDevices(mode,value){
  if(!sectorId || sectorKind!=='panel') {saNotify('{{Sélectionnez une centrale}}','danger');return;}
  var panelId=String(sectorId);
  var tree=(window.sectorTree||[]).find(function(t){return String(t.id)===panelId;});
  if(!tree || !tree.devices || !tree.devices.length){saNotify('{{Aucun périphérique dans cette installation}}','info');return;}
  $('.sector-bulk-action').prop('disabled',true);
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:'bulkUpdateDevices',operation:'bulkUpdateDevices',id:panelId,mode:mode,value:value},
    success:function(r){
      if(r.state!=='ok'){saNotify(typeof r.result==='string'?r.result:'Modification impossible','danger');return;}
      var result=r.result||{};
      var ids=(result.ids||[]).map(function(id){return String(id);});
      // Labels come straight from eqLogic::getHumanName(true, true) on the
      // server, so Jeedom controls the parent badge's icon and colours.
      var humanNames=result.human_names||{};
      tree.devices.forEach(function(d){
        var id=String(d.id);
        if(ids.indexOf(id)<0)return;
        if(mode==='visibility') d.isVisible=Number(value);
        if(mode==='object'){
          d.object_id=value===''?null:Number(value);
          if(Object.prototype.hasOwnProperty.call(humanNames,id)) d.human_name_html=humanNames[id];
        }
      });
      if(String(sectorId)===panelId){
        $('#sectorDeviceTree .sector-device').each(function(){
          var card=$(this),id=String(card.attr('data-device-id'));
          if(ids.indexOf(id)<0)return;
          if(mode==='visibility') card.find('.sa-device-visible').prop('checked',String(value)==='1');
          if(mode==='object'){
            card.find('.sa-device-object').val(value);
            // Refresh only the existing Jeedom card's native name element.
            // This works in icon AND list mode without reloading the page or
            // replacing a card whose settings dialog may already be open.
            if(Object.prototype.hasOwnProperty.call(humanNames,id)){
              card.children('.sector-device-card-name').html(humanNames[id]);
            }
          }
        });
      }
      var conflicts=result.conflicts||[], failures=result.failed||[];
      var msg=(result.total||0)+' {{périphérique(s) :}} '+(result.updated||0)+' {{déplacé(s)/modifié(s),}} '+
        (result.unchanged||0)+' {{déjà conforme(s),}} '+conflicts.length+' conflit(s), '+failures.length+' {{échec(s)}}';
      if(conflicts.length){
        msg+=' {{— non déplacés (nom déjà présent dans l’objet cible) :}} '+
          conflicts.map(function(c){return c.name+' (#'+c.id+')';}).join(', ');
      }
      if(failures.length) msg+=' {{— échecs :}} '+failures.map(function(f){return '#'+f.id;}).join(', ');
      saNotify(msg,(conflicts.length||failures.length)?'warning':'success');
    },
    error:function(xhr){saNotify('{{Modification groupée impossible (HTTP}} '+xhr.status+')','danger');},
    complete:function(){$('.sector-bulk-action').prop('disabled',false);}
  });
}
$('#bt_sectorShowDevices').on('click',function(){saBulkDevices('visibility','1');});
$('#bt_sectorHideDevices').on('click',function(){saBulkDevices('visibility','0');});
$('#bt_sectorApplyBulkObject').on('click',function(){
  var chosen=String($('#sectorBulkObject').val());
  if(chosen==='__choose__'){saNotify('{{Choisissez d’abord un objet parent}}','info');return;}
  saBulkDevices('object',chosen);
});
// Keep Jeedom object hierarchy indentation in the open list, not in the selected label.
// The native <select> and its object_id value are unchanged.
var saParentObjectSelect=$('#sectorEqTab .eqLogicAttr[data-l1key="object_id"]');
function saObjectOptionLabels(indented) {
  saParentObjectSelect.find('option[data-plain-name]').each(function(){
    var option=$(this), name=option.attr('data-plain-name')||'';
    var depth=Number(option.attr('data-depth'))||0;
    // Text nodes rather than HTML ensure object names cannot be interpreted as markup.
    option.text((indented?'\u00a0'.repeat(depth*8):'')+name);
  });
}
// Before opening the native menu, show hierarchical labels. Once closed, show plain names.
saParentObjectSelect.on('pointerdown mousedown keydown',function(){saObjectOptionLabels(true);});
saParentObjectSelect.on('change blur',function(){saObjectOptionLabels(false);});
saObjectOptionLabels(false);
// Hide the device tab in panel-only mode, including before saving a new choice.
function saUpdateDevicesTabVisibility() {
  var hidden=$('#sectorDisableDevices').prop('checked');
  $('#sectorDevicesTabNav').toggle(!hidden && !!sectorId);
  if(hidden && $('#sectorDevicesTab').hasClass('active')) {
    $('.sectorEdit a[href="#sectorEqTab"]').tab('show');
  }
}
$('#sectorDisableDevices').on('change',saUpdateDevicesTabVisibility);
// Keep the creation form limited to the seven essential setup fields.
// Commands and devices become available only after the first successful save.
function saSetPanelCreationMode(creating) {
  $('#sectorDisableDevicesLabel').text(creating?'{{Désactiver la découverte des périphériques}}':'{{Désactiver les périphériques}}');
  $('#sectorDisableDevicesCaption').text(creating?'{{Centrale seule : ne pas découvrir les périphériques}}':'{{Désactiver les périphériques de cette centrale}}');
  $('#sectorEqTab .sector-advanced-setting').toggle(!creating);
  if(creating)$('#sectorPanelImageHost').empty().hide();
  $('#sectorCommandsTabNav').toggle(!creating);
  $('#sectorDevicesTabNav').toggle(!creating && !$('#sectorDisableDevices').prop('checked'));
  if (creating || ( $('#sectorDevicesTab').hasClass('active') && $('#sectorDisableDevices').prop('checked'))) {
    $('.sectorEdit a[href="#sectorEqTab"]').tab('show');
  }
}
// Affichage en texte simple : le champ Jeedom caché reste la source de vérité.
function saUpdatePanelIdDisplay(){
  var value=String($('#sectorEqTab .eqLogicAttr[data-l2key="panel_id"]').val()||'').trim();
  $('#sectorPanelIdDisplay').text(value||'{{Non attribué (découverte nécessaire)}}');
}
// Show the global ZIP download only if this installation really has local photos.
// The server counts photographs across the central's archive namespace, including
// photo folders belonging to cameras that have since been removed.
function saRefreshPanelPhotoDownloadButton(panelId){
  var button=$('#bt_sectorDownloadPanelPhotos').hide();
  var selected=String(panelId||'');
  if(!selected || sectorKind!=='panel')return;
  var epoch=sectorSelectionEpoch;
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:'photoArchivePath',operation:'photoArchivePath',id:selected},
    success:function(response){
      if(epoch!==sectorSelectionEpoch || String(sectorId)!==selected || sectorKind!=='panel')return;
      var count=response.state==='ok'?parseInt((response.result||{}).photo_count,10):0;
      button.toggle(Number.isFinite(count) && count>0);
    },
    error:function(){button.hide();}
  });
}
function sectorSelect(id) {
  var epoch=++sectorSelectionEpoch;
  $('#sectorPanelImageHost').empty().hide();
  if(String(sectorId)===String(id)&&$('.sectorEdit').is(':visible')){$('.sectorEdit').hide();$('.sector-card').removeClass('sector-active');sectorId=null;return;}
  sectorId=id;
  $('#bt_sectorDownloadPanelPhotos').hide();
  jeedom.eqLogic.byId({id:id,success:function(data){
    if(epoch!==sectorSelectionEpoch)return;
    sectorKind=(data.configuration||{}).sector_kind||'panel';
    $('.sectorEdit').show();$('#sectorMessage').hide();saClearPanelFieldError();
    $('.sector-card').removeClass('sector-active');$('.sector-card[data-id="'+id+'"]').addClass('sector-active');
    $('#sectorPanelCategoryInputs .sa-panel-category').each(function(){
      var key=String($(this).attr('data-category')||'');
      $(this).prop('checked',String((data.category||{})[key]||'0')==='1');
    });
    $('#sectorEqTab').setValues(data,'.eqLogicAttr');saUpdatePanelIdDisplay();saObjectOptionLabels(false);$('#sectorSelectedName').text(data.name);
    // Existing panels without this option must keep the historical default.
    var deviceFlag=(data.configuration||{}).disable_device_discovery;
    $('#sectorDisableDevices').prop('checked', String(deviceFlag)==='1' || deviceFlag===true);
    saSetPanelCreationMode(false);
    saUpdateDevicesTabVisibility();
    $('.sectorEdit a[href="#sectorEqTab"]').tab('show');
    var avgFlag=(data.configuration||{}).disable_average_discovery;
    $('#sectorDiscoverAverages').prop('checked', String(avgFlag)==='1' || avgFlag===true);
    $('#sectorEstimateRecentMinutes').val((data.configuration||{}).estimate_recent_minutes || 60);
    $('#sectorEstimateUnknownMinutes').val((data.configuration||{}).estimate_unknown_minutes || 180);
    $('#sectorEstimateRecoveryCount').val((data.configuration||{}).estimate_recovery_count || 2);saEstimateValues();
    $('#sectorEmail').val('');$('#sectorPassword').val('');
    $('#sectorNoPinPrompt').prop('checked',false);$('#sectorStoredPin').val('');saPinModeToggle();
    saRefreshPanelPhotoDownloadButton(id);
    if(sectorKind==='panel'){
      saApi('accountStatus',id,null,function(a){if(epoch!==sectorSelectionEpoch)return;$('#sectorEmail').val(a.email||'');$('#sectorPassword').attr('placeholder',a.hasPassword?'{{Saisir le mot de passe (vide : inchangé)}}':'Saisir le mot de passe');$('#sectorNoPinPrompt').prop('checked',!!a.noPinPrompt);$('#sectorStoredPin').val('').attr('placeholder',a.hasStoredPin?'{{PIN sécurisé enregistré — laisser vide pour conserver}}':'{{PIN requis (4 à 10 chiffres)}}');saPinModeToggle();});
      saExcludedDevices(id);
    }
    $('#bt_removeSector').show();$('#bt_advancedSector').show().prop('disabled',false);$('#bt_repairSectorCommands').prop('disabled',sectorKind!=='panel');
    var tree=(window.sectorTree||[]).find(function(x){return String(x.id)===String(id);});
    if(tree && sectorKind==='panel'){
      var imageHost=$('#sectorPanelImageHost');
      imageHost.empty().append(saEquipmentImagePanel(tree,'{{de la centrale}}',function(path){
        $('.sector-card').filter(function(){return String($(this).attr('data-id'))===String(tree.id);})
          .children('img.sector-card-icon').attr('src',path);
      })).show();
    }
    saRenderDeviceTree(tree);
    saCommands(id);
  },error:function(e){saMessage((e&&e.message)||'{{Erreur de lecture}}');}});
}
$('.sectorSelect').on('click',function(){sectorSelect($(this).data('id'));});
$('#sectorBack').on('click',function(event){event.preventDefault();++sectorSelectionEpoch;sectorId=null;$('#bt_sectorDownloadPanelPhotos').hide();$('.sectorEdit').hide();$('#sectorDeviceBulkTools').hide();$('.sector-card').removeClass('sector-active');});
function saFilterPanelCards(){
  var q=String($('#sectorFilter').val()||'').trim().toLowerCase();
  $('.sector-card').each(function(){$(this).toggle($(this).text().toLowerCase().indexOf(q)>=0);});
}
$('#sectorFilter').on('input',saFilterPanelCards);
// Buttons are native HTML buttons: Enter/Space accessibility comes for free.
$('#bt_resetSearch').on('click',function(){
  $('#sectorFilter').val('').trigger('input').trigger('focus');
});
// Même préférence globale que les plugins Jeedom qui supportent le tableau.
$('#bt_sectorDisplayAsTable').on('click',saToggleJeedomListMode);
var saSavedTablePreference=(typeof getCookie==='function')?getCookie('jeedom_displayAsTable'):null;
var saThemeTablePreference=!!(window.jeedom && jeedom.theme &&
  (jeedom.theme.theme_displayAsTable===1 || jeedom.theme.theme_displayAsTable==='1'));
saApplyJeedomListMode(saSavedTablePreference==='true' ||
  (saSavedTablePreference!=='false' && saThemeTablePreference));

$('#bt_addSector').on('click',function(event){
  event.preventDefault();event.stopPropagation();event.stopImmediatePropagation();
  ++sectorSelectionEpoch;sectorId=null;sectorKind='panel';$('#bt_sectorDownloadPanelPhotos').hide();
  $('.sectorEdit').show();$('.sector-card').removeClass('sector-active');
  $('#bt_advancedSector').hide().prop('disabled',true);$('#bt_repairSectorCommands').prop('disabled',true);
  $('#sectorMessage').hide();saClearPanelFieldError();$('#sectorSelectedName').text('{{Nouvelle centrale}}');
  // Reset the previous equipment ID and every editable field before creating a new one.
  $('#sectorEqTab form')[0].reset();
  $('#sectorPanelCategoryInputs .sa-panel-category').prop('checked',false);
  $('#sectorEqTab .eqLogicAttr[data-l1key="name"]').val('Sector Alarm');
  $('#sectorEqTab .eqLogicAttr[data-l1key="object_id"]').val('');
  $('#sectorEqTab .eqLogicAttr[data-l1key="isEnable"]').prop('checked',true);
  $('#sectorEqTab .eqLogicAttr[data-l1key="isVisible"]').prop('checked',true);
  $('#sectorEqTab .eqLogicAttr[data-l2key="panel_id"]').val('');saUpdatePanelIdDisplay();
  $('#sectorDisableDevices').prop('checked',false);saSetPanelCreationMode(true);
  $('#sectorEstimateRecentMinutes').val(60);$('#sectorEstimateUnknownMinutes').val(180);$('#sectorEstimateRecoveryCount').val(2);saEstimateValues();
  $('#sectorEmail').val('');$('#sectorPassword').val('').attr('placeholder','Saisir le mot de passe');$('#sectorNoPinPrompt').prop('checked',false);$('#sectorStoredPin').val('');saPinModeToggle();$('#sectorExcludedDevices').empty();
  $('#bt_removeSector').hide();$('#bt_advancedSector').prop('disabled',true);$('#bt_repairSectorCommands').prop('disabled',true);$('#sectorDeviceBulkTools').hide();$('#sectorDeviceTree').empty();$('#sectorCommandList').empty();
  $('.sectorEdit a[href="#sectorEqTab"]').tab('show');
  return false;
});
$('#bt_advancedSector').on('click',function(){saAdvancedEquipment(sectorId);});
function saPinModeToggle() {
  var active=$('#sectorNoPinPrompt').prop('checked');
  $('#sectorStoredPinGroup').toggle(active);
  $('#sectorStoredPin').prop('disabled',!active);
}
$('#sectorNoPinPrompt').on('change',saPinModeToggle);
$('#bt_saveSector').on('click',function(){
  saClearPanelFieldError();
  var eq=$('#sectorEqTab').getValues('.eqLogicAttr')[0]||{};
  var name=String(eq.name||'').trim();if(!name){saPanelValidationError('#sectorEqTab .eqLogicAttr[data-l1key="name"]','{{Renseignez un nom pour la centrale.}}');return;}
  if(!sectorId&&!String($('#sectorEmail').val()||'').trim()){saPanelValidationError('#sectorEmail','{{Adresse email Sector Alarm obligatoire : renseignez ce champ avant de sauvegarder.}}');return;}
  if(!sectorId&&$('#sectorEmail')[0] && !$('#sectorEmail')[0].checkValidity()){saPanelValidationError('#sectorEmail','{{Adresse email Sector Alarm invalide : vérifiez son format.}}');return;}
  if(!sectorId&&!$('#sectorPassword').val()){saPanelValidationError('#sectorPassword','{{Mot de passe Sector Alarm obligatoire pour une nouvelle centrale.}}');return;}
  var noPin=$('#sectorNoPinPrompt').prop('checked');
  var savedPin=$('#sectorStoredPin').val();
  if(noPin && savedPin && !/^\d{4,10}$/.test(savedPin)){saPanelValidationError('#sectorStoredPin','{{Le code PIN doit comporter 4 à 10 chiffres.}}');return;}
  // Categories are an advanced option: never submit them while creating a panel.
  var panelCategories={};
  if(sectorId){
    $('#sectorPanelCategoryInputs .sa-panel-category').each(function(){
      var key=String($(this).attr('data-category')||'');
      if(key)panelCategories[key]=$(this).prop('checked')?1:0;
    });
  }
  var payload={id:sectorId||null,name:name,object_id:eq.object_id||'',isEnable:eq.isEnable,isVisible:eq.isVisible,disable_device_discovery:$('#sectorDisableDevices').prop('checked')?1:0,disable_average_discovery:$('#sectorDiscoverAverages').prop('checked')?1:0,sector_email:$('#sectorEmail').val(),sector_password:$('#sectorPassword').val(),no_pin_prompt:noPin?1:0,stored_pin_input:noPin?savedPin:'',categories:sectorId?panelCategories:null};
  // Setup save is independent from command editing; the command tab has its own save action.
  var saveButton=$('#bt_saveSector');
  if(saveButton.prop('disabled'))return;
  saveButton.prop('disabled',true);
  var originalId=sectorId;
  saMessage('{{Sauvegarde en cours...}}');
  function saveFailed(message){saveButton.prop('disabled',false);saPanelSaveError(message);}
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:'save',operation:'save',equipment:JSON.stringify(payload)},
    success:function(r){
      if(r.state!=='ok'){
        var error=typeof r.result==='string'?r.result:'{{Échec de sauvegarde}}';
        saveButton.prop('disabled',false);
        if(/porte déjà le nom|nom de la centrale est obligatoire/i.test(error)){
          saPanelValidationError('#sectorEqTab .eqLogicAttr[data-l1key="name"]',error);
        } else {saPanelSaveError(error);}
        return;
      }
      if(r.result && r.result.authenticationValidated===false){
        saveButton.prop('disabled',false);
        if(!originalId){try{sessionStorage.setItem('sectoralarmSaveWarning','{{Paramètres sauvegardés ; connexion Sector Alarm non validée. Les tâches automatiques restent suspendues.}}');}catch(e){}location.reload();return;}
        $('#sectorPassword,#sectorStoredPin').val('');
        saPanelSaveError('{{Paramètres sauvegardés.}} '+(r.result.authenticationError||'{{Connexion Sector Alarm non validée.}}')+' {{Les tâches automatiques restent suspendues pour cette centrale.}}');
        saNotify('{{Paramètres sauvegardés ; connexion Sector Alarm non validée.}}','warning');
        return;
      }
      // Setup and command edits have independent save actions in their own tabs.
      location.reload();
    },error:function(xhr){saveFailed('{{Erreur HTTP sauvegarde}} '+xhr.status);}
  });
});
function saEstimateValues(){
  var fields=['#sectorEstimateRecentMinutes','#sectorEstimateUnknownMinutes','#sectorEstimateRecoveryCount'];
  var values=fields.map(function(f){return Number($(f).val());});
  var valid=[Number.isInteger(values[0])&&values[0]>=15&&values[0]<=360,Number.isInteger(values[1])&&values[1]>=30&&values[1]<=1440&&values[1]>=values[0]+15,Number.isInteger(values[2])&&values[2]>=1&&values[2]<=3];
  var messages=['{{15 à 360 minutes.}}','{{30 à 1440 minutes et au moins 15 minutes de plus que le seuil récent.}}','{{1 à 3 collectes.}}'];
  fields.forEach(function(f,i){var el=$(f)[0];if(el){el.setCustomValidity(valid[i]?'':messages[i]);$(el).closest('.form-group').toggleClass('has-warning',!valid[i]);}});
  return {values:values,valid:valid.every(Boolean),fields:fields};
}
$('#sectorEstimateRecentMinutes,#sectorEstimateUnknownMinutes,#sectorEstimateRecoveryCount').on('input change',saEstimateValues);
$('#bt_sectorSaveEstimate').on('click',function(){
  if(!sectorId)return;
  var check=saEstimateValues();if(!check.valid){var field=check.fields.find(function(f){return !$(f)[0].checkValidity();});if(field)$(field)[0].reportValidity();return;}
  var btn=$(this),id=sectorId; if(btn.prop('disabled'))return;btn.prop('disabled',true);
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',data:{action:'saveEstimateSettings',operation:'saveEstimateSettings',id:id,recent:check.values[0],unknown:check.values[1],recovery:check.values[2]}}).done(function(r){saNotify(r.state==='ok'?'{{Paramètres des périphériques sauvegardés}}':String(r.result||'{{Sauvegarde impossible}}'),r.state==='ok'?'success':'danger');}).fail(function(){saNotify('{{Sauvegarde impossible}}','danger');}).always(function(){btn.prop('disabled',false);});
});
$('#bt_saveSectorCommands').on('click',function(){
  if(!sectorId || sectorKind!=='panel') {saNotify('{{Enregistrez d’abord la centrale}}','info');return;}
  var btn=$(this);
  if(btn.prop('disabled'))return;
  btn.prop('disabled',true);
  saSaveCommandTable(sectorId,'#sectorCommandList',function(){
    btn.prop('disabled',false);
    saNotify('{{Commandes de la centrale sauvegardées}}','success');
  },function(){
    btn.prop('disabled',false);
    saNotify('{{Sauvegarde des commandes impossible}}','danger');
  });
});
$('#bt_repairSectorCommands').on('click',function(){
  if(!sectorId || sectorKind!=='panel'){saNotify('{{Sélectionnez une centrale}}','danger');return;}
  var targetId=String(sectorId);
  saModal('{{Vérifier / Réparer les commandes}}',
    '{{Recréer les commandes manquantes et corriger les types ou le pavé PIN des commandes existantes ? Les identifiants, historiques et personnalisations des commandes présentes sont conservés.}}',
    [{label:'{{Vérifier et réparer}}',style:'btn-warning',value:'repair'}],function(){
      var btn=$('#bt_repairSectorCommands').prop('disabled',true);
      $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
        data:{action:'repairPanelCommands',operation:'repairPanelCommands',id:targetId},
        success:function(r){
          if(r.state!=='ok'){saNotify(typeof r.result==='string'?r.result:'{{Réparation impossible}}','danger');return;}
          var result=r.result||{};
          if(String(sectorId)===targetId)saCommands(targetId);
          var recreated=(result.created_logical_ids||[]);
          var label=(result.created||0)+' {{commande(s) recréée(s),}} '+(result.corrected||0)+' {{corrigée(s)}}';
          if(recreated.length)label+=' : '+recreated.join(', ');
          saNotify(label,'success');
        },
        error:function(xhr){saNotify('{{Réparation impossible (HTTP}} '+xhr.status+')','danger');},
        complete:function(){btn.prop('disabled',false);}
      });
    });
});

// Download all locally archived camera photographs for the selected panel,
// without invoking the delete flow. The server validates admin permissions
// and installation namespace, and builds the same scoped archive as backup.
$('#sectorDevicesTabNav a').on('shown.bs.tab',function(){if(sectorId)saRefreshPanelPhotoDownloadButton(sectorId);});

$('#bt_sectorDownloadPanelPhotos').on('click',function(){
  if(!sectorId || sectorKind!=='panel')return;
  var panelId=String(sectorId);
  var button=$(this);
  if(button.prop('disabled'))return;
  button.prop('disabled',true);
  var form=new URLSearchParams();
  form.set('id',panelId);
  fetch('plugins/sectoralarm/core/php/photo_export.php',{
    method:'POST',credentials:'same-origin',
    headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},
    body:form.toString()
  }).then(function(response){
    if(!response.ok)return response.text().then(function(message){throw new Error(message||('{{Erreur HTTP}} '+response.status));});
    if((response.headers.get('Content-Type')||'').indexOf('application/zip')<0)
      throw new Error('{{La réponse ne contient pas une archive ZIP}}');
    return response.blob();
  }).then(function(blob){
    saDownloadPhotoBlob(blob,'sectoralarm_photos_centrale_'+panelId+'.zip');
    saNotify('{{Téléchargement des photos lancé. Aucune photo supprimée.}}','success');
  }).catch(function(error){
    saNotify('{{Téléchargement des photos impossible :}} '+error.message,'danger');
  }).finally(function(){button.prop('disabled',false);});
});

$('#bt_sectorClearPanelPhotos').on('click',function(){
  var trigger=$(this);
  if(!sectorId || sectorKind!=='panel' || trigger.prop('disabled'))return;
  var panelId=String(sectorId), epoch=sectorSelectionEpoch;
  function samePanel(){return epoch===sectorSelectionEpoch && String(sectorId)===panelId && sectorKind==='panel';}
  // Reuse the existing server-side archive inventory (includes orphan cameras).
  // Never use a cached widget counter or start deletion when the count fails.
  trigger.prop('disabled',true);
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:'photoArchivePath',operation:'photoArchivePath',id:panelId},
    success:function(r){
      trigger.prop('disabled',false);
      if(!samePanel())return;
      var raw=r.result && r.result.photo_count;
      var count=Number(raw);
      if(r.state!=='ok' || raw===null || raw===undefined || raw==='' || !Number.isSafeInteger(count) || count<0){
        saMessage('{{Impossible de compter les photos archivées. Aucune suppression effectuée.}}');return;
      }
      openConfirmation(count);
    },
    error:function(x){trigger.prop('disabled',false);if(samePanel())saMessage('{{Impossible de compter les photos archivées (HTTP}} '+x.status+'{{). Aucune suppression effectuée.}}');}
  });
  function openConfirmation(count){
    var message='{{Cette opération supprime définitivement toutes les photos archivées sur Jeedom pour les caméras de cette centrale, y compris celles de caméras précédemment retirées. Aucun fichier distant Sector Alarm ne sera modifié.}}';
    var body=saModal('{{Effacer toutes les photos de la centrale}}',message,
      [{label:'{{Effacer toutes les photos locales}}',style:'btn-danger',value:'delete'}],function(choice){
        if(choice!=='delete' || !samePanel())return;
        var button=$('#bt_sectorClearPanelPhotos');
        if(button.prop('disabled'))return;
        button.prop('disabled',true);
        function erasePhotos(){
          if(!samePanel()){button.prop('disabled',false);saMessage('{{Centrale modifiée : suppression annulée}}');return;}
          $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
            data:{action:'clearPanelPhotos',operation:'clearPanelPhotos',id:panelId,confirm:'DELETE'},
            success:function(r){if(r.state==='ok'){saNotify((r.result.deleted||0)+' {{photo(s) supprimée(s) pour cette centrale}}','success');saRefreshPanelPhotoDownloadButton(panelId);}else saMessage(r.result||'{{Erreur de suppression}}');},
            error:function(x){saMessage('{{Erreur HTTP}} '+x.status);},complete:function(){button.prop('disabled',false);}
          });
        }
        if(!downloadCheckbox.prop('checked')){erasePhotos();return;}
        // Download the full archive first. No deletion on failed or empty download.
        var form=new URLSearchParams();form.set('id',String(panelId));
        fetch('plugins/sectoralarm/core/php/photo_export.php',{
          method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:form.toString()
        }).then(function(response){
          if(!response.ok)return response.text().then(function(msg){throw new Error(msg||('{{Erreur HTTP}} '+response.status));});
          if((response.headers.get('Content-Type')||'').indexOf('application/zip')<0)throw new Error('{{La réponse ne contient pas une archive ZIP}}');
          return response.blob();
        }).then(function(blob){
          saDownloadPhotoBlob(blob,'sectoralarm_photos_centrale_'+panelId+'.zip');
          // Browsers do not report that a user has saved a downloaded file.
          // Obtain a separate explicit confirmation before the irreversible deletion.
          saModal('{{Confirmer l’effacement des photos}}',
            '{{Le téléchargement de l’archive ZIP a été lancé. Vérifiez qu’elle est bien enregistrée avant de confirmer la suppression des photos locales.}}',
            [{label:'{{J’ai enregistré le ZIP : effacer les photos}}',style:'btn-danger',value:'confirmed'}],
            function(value){if(value==='confirmed')erasePhotos();else button.prop('disabled',false);},
            function(){button.prop('disabled',false);});
        }).catch(function(error){saMessage('{{Photos conservées :}} '+error.message);button.prop('disabled',false);});
      });
    body.append($('<p>').append($('<strong>').text('{{Nombre de photos à supprimer :}} '+count)));
    var downloadCheckbox=$('<input type="checkbox">').attr('id','saBackupPhotosBeforeClear');
    var label=$('<label class="checkbox-inline">').append(downloadCheckbox,' {{Télécharger les photos avant effacement}}');
    body.append($('<div class="checkbox">').append(label));
  }
});
$('#bt_removeSector').on('click',function(){
  if(!sectorId)return;
  var selectedPanel=sectorId;
  // Retrieve the path from the central's server-side namespace, never from
  // the browser. Only an authenticated administrator can query this endpoint.
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:'photoArchivePath',operation:'photoArchivePath',id:selectedPanel},
    success:function(r){
      if(r.state!=='ok') {saMessage(r.result||'{{Chemin des archives indisponible}}');return;}
      var archivePath=String((r.result&&r.result.path)||'');
      var archiveCount=Math.max(0,parseInt((r.result&&r.result.photo_count),10)||0);
      // Choose the available actions *after* the real photo count is known.
      // No archive means there is nothing to preserve: avoid a misleading choice.
      var hasPhotos=archiveCount>0;
      var intro=hasPhotos
        ? '{{Cette action supprime définitivement la centrale, ses périphériques, leurs commandes et historiques Jeedom. Choisissez si les}} '+archiveCount+' {{photo(s) locales doivent être conservées. Les photos sur Sector Alarm ne sont pas touchées.}}'
        : '{{Cette action supprime définitivement la centrale, ses périphériques, leurs commandes et historiques Jeedom.}}';
      var choices=hasPhotos
        ? [{label:'{{Supprimer, conserver les}} '+archiveCount+' photos',style:'btn-warning',value:'keep'},
           {label:'{{Tout supprimer, photos incluses}}',style:'btn-danger',value:'delete'}]
        : [{label:'{{Supprimer la centrale et ses périphériques}}',style:'btn-danger',value:'delete'}];
      var body=saModal('{{Supprimer cette installation}}',intro,choices,
        function(choice){
          if(choice!=='keep' && choice!=='delete')return;
          $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
            data:{action:'delete',operation:'delete',id:selectedPanel,photo_policy:choice,confirm:'DELETE_PANEL'},
            success:function(response){
              if(response.state==='ok'){
                saNotify(choice==='keep'?'{{Centrale supprimée, archives photo conservées sur le serveur}}':'{{Centrale et archives photo supprimées}}','success');
                location.reload();
              }else saMessage(response.result||'Suppression impossible');
            },
            error:function(xhr){saMessage('Suppression impossible (HTTP '+xhr.status+')');}
          });
        });
      if(hasPhotos){
        var detail=$('<div class="alert alert-warning" role="note">');
        detail.append($('<div>').text(archiveCount+' {{photo(s) archivées localement.}}'));
        detail.append($('<div>').text('{{Chemin des archives conservées :}}').css({marginTop:'8px'}));
        if(archivePath) detail.append($('<code>').text(archivePath).css({display:'block',marginTop:'6px',whiteSpace:'normal',overflowWrap:'anywhere'}));
        else detail.append($('<div>').text('{{Chemin des archives indisponible.}}'));
        detail.append($('<small>').text('{{Si vous choisissez de conserver les photos, le chemin et le nombre seront consignés dans le journal sectoralarm (warning).}}'));
        body.append(detail);
      }
    },
    error:function(xhr){saMessage('{{Impossible de récupérer le chemin des archives (HTTP}} '+xhr.status+')');}
  });
});
function saExcludedDevices(panelId){
  var root=$('#sectorExcludedDevices').empty();
  saApi('excludedDevices',panelId,null,function(result){
    var ids=result.ids||[];
    if(!ids.length)return;
    root.append($('<h4>').text('{{Périphériques exclus de la découverte}}'));
    ids.forEach(function(id){
      var line=$('<div style="margin-bottom:6px">').text('Identifiant '+id+' ');
      var btn=$('<button type="button" class="btn btn-default btn-xs">').text('{{Autoriser à nouveau}}');
      btn.on('click',function(){
        $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',data:{action:'allowDevice',operation:'allowDevice',id:panelId,device_id:id},success:function(r){if(r.state==='ok'){saNotify('{{Périphérique réautorisé : relancez la découverte}}','success');saExcludedDevices(panelId);}else saMessage(r.result||'Erreur');},error:function(x){saMessage('{{Erreur HTTP}} '+x.status);}});
      });
      line.append(btn);root.append(line);
    });
  });
}
// Bootstrap/Jeedom-style modal; all text is inserted as text, never HTML.
// Download ZIP blobs without letting Jeedom's delegated link handler turn a
// blob: URL into an AJAX page request (which appends &ajax=1 and breaks it).
// This uses the browser's native download behavior; it cannot prove that the
// user actually saved the file. Deletion always requires a second confirmation.
function saDownloadPhotoBlob(blob, filename) {
  if (!(blob instanceof Blob) || blob.size < 22) throw new Error('Archive ZIP vide');
  var url = URL.createObjectURL(blob);
  var link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.style.display = 'none';
  // Jeedom has a global/delegated AJAX navigation listener on anchor clicks.
  // Keep this synthetic download event local to the anchor itself.
  link.addEventListener('click', function(event) {
    event.stopPropagation();
    event.stopImmediatePropagation();
  });
  document.body.appendChild(link);
  try {
    link.click();
  } finally {
    link.remove();
    // Delay revocation: browsers (notably Safari) may start asynchronously.
    setTimeout(function() { URL.revokeObjectURL(url); }, 60000);
  }
}

function saModal(title,message,choices,callback,onDismiss){
  if(saHasNativeDialog()){
    // Footer listeners belong to each confirmation. The Core reuses dialog
    // nodes but does not rebuild their buttons, so destroy the previous closed
    // instance and create fresh native actions for every confirmation.
    var previousDialog=document.getElementById('saDialog');
    if(previousDialog && previousDialog._jeeDialog){
      if(!previousDialog.classList.contains('hidden'))previousDialog._jeeDialog.close();
      previousDialog._jeeDialog.destroy();
    }
    var selectedValue,actionSelected=false,finished=false;
    var buttons={
      cancel:{label:'<i class="fas fa-times"></i> {{Annuler}}',className:'default',callback:{
        click:function(){saCloseDialog('saDialog');}
      }}
    };
    choices.forEach(function(choice,index){
      var style=/^btn-(danger|warning|success|primary|info)$/.test(choice.style||'')
        ? choice.style.slice(4):'primary';
      buttons['sectorAction'+index]={
        label:saDialogEscape(choice.label),className:style,
        callback:{click:function(){
          if(finished || actionSelected)return;
          actionSelected=true;selectedValue=choice.value;
          saCloseDialog('saDialog');
        }}
      };
    });
    var modal=jeeDialog.dialog({
      id:'saDialog',title:saDialogEscape(title),width:'min(590px,96vw)',
      height:'auto',top:'22vh',backdrop:true,setFooter:true,
      defaultButtons:{},buttons:buttons,
      onClose:function(){
        if(finished)return;
        finished=true;
        var confirmed=actionSelected,value=selectedValue;
        actionSelected=false;selectedValue=undefined;
        // Core may close an already closed dialog. Consume confirmation first.
        var closedDialog=modal;
        setTimeout(function(){
          if(document.getElementById('saDialog')===closedDialog && closedDialog._jeeDialog)
            closedDialog._jeeDialog.destroy();
        },0);
        if(confirmed && typeof callback==='function')callback(value);
        else if(!confirmed && typeof onDismiss==='function')onDismiss();
      }
    });
    var body=$('<div class="sector-dialog-message">').append($('<p>').text(message));
    $(modal).find('.jeeDialogContent').empty().append(body);
    return body;
  }
  $('#saDialog').remove();
  var modal=$('<div class="modal fade" id="saDialog" tabindex="-1" role="dialog">');
  var dialog=$('<div class="modal-dialog" role="document">');
  var content=$('<div class="modal-content">');
  var header=$('<div class="modal-header">').append($('<button type="button" class="close" data-dismiss="modal" aria-label="{{Fermer}}">').append($('<span aria-hidden="true">').text('×')),$('<h4 class="modal-title">').text(title));
  var body=$('<div class="modal-body">').append($('<p>').text(message));
  var footer=$('<div class="modal-footer">');
  footer.append($('<button type="button" class="btn btn-default" data-dismiss="modal">').text('{{Annuler}}'));
  // Bootstrap closes modals asynchronously. Never open the next confirmation
  // (or start a long-running export) until the current modal and its backdrop
  // have been fully removed, otherwise an orphaned backdrop can grey the page.
  var selectedValue;
  var actionSelected=false;
  choices.forEach(function(choice){
    var btn=$('<button type="button" class="btn">').addClass(choice.style||'btn-primary').text(choice.label);
    btn.on('click',function(){
      if(actionSelected)return;
      actionSelected=true;
      selectedValue=choice.value;
      modal.modal('hide');
    });
    footer.append(btn);
  });
  content.append(header,body,footer);dialog.append(content);modal.append(dialog);$('body').append(modal);
  var deviceModal=$('#saDeviceDialog');
  var suspended=deviceModal.length && deviceModal.hasClass('in');
  modal.one('hidden.bs.modal',function(){
    modal.remove();
    var confirmed=actionSelected,value=selectedValue;
    actionSelected=false;selectedValue=undefined;
    if(confirmed && typeof callback==='function') callback(value);
    else if(!confirmed && typeof onDismiss==='function')onDismiss();
    // If a subsequent confirmation has not replaced this one, restore the
    // equipment editor after the previous dialog and its backdrop disappear.
    if(suspended && deviceModal.closest('body').length && !$('#saDialog').length){
      deviceModal.removeData('sectorSuspended');
      deviceModal.modal('show');
    }
  });
  if(suspended){
    deviceModal.data('sectorSuspended',true);
    deviceModal.one('hidden.bs.modal',function(){modal.modal('show');});
    deviceModal.modal('hide');
  }else modal.modal('show');
  return body;
}
function saDiscoveryPicker(title,choices,callback){
  if(choices.length===1){callback(String(choices[0].id));return;}
  var body=saModal(title,'{{Choisissez l’installation à découvrir.}}',[{label:'{{Découvrir}}',value:'select',style:'btn-primary'}],function(){callback(String(select.val()));});
  var select=$('<select class="form-control">');
  choices.forEach(function(c){select.append($('<option>').val(String(c.id)).text(c.name));});
  body.append(select);
}
function saDisplayDiscoveryRaw(selected, raw) {
  var holder=$('#sectorDiscoveryDiagnostics');
  var text={installation:selected.name,origine:'{{Réponses des endpoints consultés pendant cette découverte manuelle}}',sources:raw||{}};
  $('#sectorDiscoveryRawText').val(JSON.stringify(text,null,2));
  // An explicit manual discovery must display its diagnostic immediately.
  // Keep the collapsible Jeedom-friendly details for optional manual closing.
  $('#sectorDiscoveryRawDetails').prop('open',true);
  holder.show();
  // No automatic reload: it would immediately discard this transient extract.
}
$('#bt_copySectorRaw').on('click',function(){
  var field=$('#sectorDiscoveryRawText');
  field.trigger('focus');field.trigger('select');
  try { document.execCommand('copy');saNotify('{{Diagnostic copié}}','success'); }
  catch (e) { saNotify('{{Sélectionnez le texte pour le copier}}','info'); }
});
$('#bt_reloadAfterDiscover').on('click',function(){location.reload();});
function saDiscoverPanel(selected){
  $('#sectorDiscoveryDiagnostics').hide();$('#sectorDiscoveryRawText').val('');
  saNotify('Lecture des installations de « '+selected.name+' »…','info');
  saApi('panels',selected.id,null,function(result){
    var remote=result.panels||[];
    if(!remote.length){saMessage('{{Aucune installation distante}}');return;}
    function run(remoteId){
      saNotify('{{Découverte en cours pour «}} '+selected.name+' »…','info');
      $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',data:{action:'discover',operation:'discover',id:selected.id,remote_panel_id:remoteId,include_raw:1},success:function(r){
        if(r.state!=='ok'){saMessage(typeof r.result==='string'?r.result:'{{Échec de découverte}}');return;}
        if(r.result&&r.result.deferred){saNotify('{{Découverte reportée : traitement photo ou commande alarme en cours}}','info');return;}
        var count=Number((r.result||{}).device_count||0);
        if((r.result||{}).panel_only)saNotify('{{Centrale «}} '+selected.name+' {{» liée/confirmée : découverte des périphériques désactivée.}}','success');
        else saNotify('{{Découverte «}} '+selected.name+' » : '+count+' {{périphérique(s) traité(s). Ouvrez le diagnostic si nécessaire, puis rechargez la liste.}}','success');
        saDisplayDiscoveryRaw(selected,(r.result||{}).raw_api);
      },error:function(xhr){saMessage('{{Erreur HTTP découverte}} '+xhr.status);}});
    }
    var linked=String(selected.panel_id||'');
    if(linked){
      var match=remote.find(function(p){return String(p.id)===linked;});
      if(!match){saMessage('{{La centrale distante liée n’est pas accessible avec ce compte}}');return;}
      run(linked);
    } else if(remote.length===1)run(String(remote[0].id));
    else saDiscoveryPicker('Installation distante pour « '+selected.name+' » :',remote,function(id){run(id);});
  });
}
$('#bt_discoverSector').on('click',function(){
  var panels=window.sectorTree||[];
  if(!panels.length){saMessage('{{Créez d’abord une centrale Jeedom.}}');return;}
  if(panels.length===1){saDiscoverPanel(panels[0]);return;}
  // Sequential, one panel at a time, avoids accidental cross-account association.
  saDiscoveryPicker('{{Sélectionnez la centrale Jeedom :}}',panels,function(id){
    var selected=panels.find(function(p){return String(p.id)===String(id);});
    if(selected)saDiscoverPanel(selected);
  });
});
// Health is built from cached Jeedom commands only, never from a new Sector API call.
function saShowHealth() {
  var body=$('<div class="sector-health-view">').text('{{Chargement des valeurs Jeedom…}}');
  if(saHasNativeDialog()){
    var modal=jeeDialog.dialog({
      id:'sectorHealthDialog',
      title:'<i class="fas fa-heartbeat"></i> {{Santé Sector Alarm}}',
      width:'min(1150px,96vw)',height:'min(82vh,850px)',top:'6vh',
      backdrop:true,setFooter:false
    });
    $(modal).find('.jeeDialogContent').empty().append(body);
  }else{
    $('#sectorHealthDialog').remove();
    var modal=$('<div class="modal fade" id="sectorHealthDialog" tabindex="-1" role="dialog">');
    var dialog=$('<div class="modal-dialog modal-lg" role="document">');
    var content=$('<div class="modal-content">');
    var header=$('<div class="modal-header">').append(
      $('<button type="button" class="close" data-dismiss="modal" aria-label="{{Fermer}}">').append($('<span aria-hidden="true">').text('×')),
      $('<h4 class="modal-title">').append($('<i class="fas fa-heartbeat">'),' {{Santé Sector Alarm}}'));
    body.addClass('modal-body');
    content.append(header,body);dialog.append(content);modal.append(dialog);$('body').append(modal);
    modal.on('hidden.bs.modal',function(){modal.remove();});modal.modal('show');
  }
  function onlineText(entry) {
    if(!entry.enabled) return {text:'Désactivé',cls:'label-default',estimated:false};
    // The connection_status info command carries API-confirmed and estimated
    // text. A binary online command cannot represent those distinctions.
    var connection=typeof entry.connection_status==='string' ? entry.connection_status.trim() : '';
    if(connection==='En ligne') return {text:connection,cls:'label-success',estimated:false};
    if(connection==='Hors ligne') return {text:connection,cls:'label-danger',estimated:false};
    if(connection==='Inconnu') return {text:connection,cls:'label-default',estimated:false};
    if(connection==='En ligne (estimé)' || connection==='Données API récentes (estimé)') return {text:'En ligne (estimé)',cls:'label-success',estimated:true};
    if(connection==='Potentiellement en ligne (estimé)' || connection==='Données API anciennes (probable)') return {text:'Potentiellement en ligne (estimé)',cls:'label-warning',estimated:true};
    if(connection==='Hors ligne (estimation non confirmée)') return {text:connection,cls:'label-danger',estimated:true};
    if(connection==='Présent dans l’API (radio non confirmée)') return {text:connection,cls:'label-default',estimated:true};
    // Fallback for existing installations that have no text command yet.
    if(entry.online===true) return {text:'En ligne',cls:'label-success',estimated:false};
    if(entry.online===false) return {text:'Hors ligne',cls:'label-danger',estimated:false};
    return {text:'Inconnu',cls:'label-default',estimated:false};
  }
  function statusLabel(entry) {
    var v=onlineText(entry);
    var translated={ 'Désactivé':'{{Désactivé}}', 'En ligne':'{{En ligne}}', 'Hors ligne':'{{Hors ligne}}', 'Inconnu':'{{Inconnu}}', 'En ligne (estimé)':'{{En ligne (estimé)}}', 'Potentiellement en ligne (estimé)':'{{Potentiellement en ligne (estimé)}}', 'Hors ligne (estimation non confirmée)':'{{Hors ligne (estimation non confirmée)}}', 'Présent dans l’API (radio non confirmée)':'{{Présent dans l’API (radio non confirmée)}}' };
    var label=$('<span class="label sector-health-status">').addClass(v.cls).text(translated[v.text]||v.text);
    if(v.estimated) label.attr('title','{{Estimation de fraîcheur des données API, pas une preuve de connexion radio du capteur}}');
    return label;
  }
  $.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
    data:{action:'health',operation:'health'},
    success:function(response){
      if(response.state!=='ok') {body.text(typeof response.result==='string'?response.result:'{{Santé indisponible}}');return;}
      var panels=(response.result||{}).panels||[];
      body.empty();
      body.append($('<p class="text-muted">').text('{{Synthèse des dernières valeurs enregistrées dans Jeedom, sans nouvelle interrogation API. Les états estimés (vert, orange ou rouge) évaluent la fraîcheur de données API et ne prouvent pas l’état radio. « Hors ligne (estimation non confirmée) » signale une absence prolongée de variation, pas une déconnexion constatée. « Présent dans l’API » ne confirme pas la liaison radio ; « Inconnu » signale des données insuffisantes ou un blocage.}}'));
      if(!panels.length){body.append($('<p>').text('{{Aucune centrale configurée.}}'));return;}
      var allDevices=0,offline=0,unknown=0,disabled=0,estimated=0;
      panels.forEach(function(p){(p.devices||[]).forEach(function(d){allDevices++;var status=onlineText(d);if(!d.enabled)disabled++;else if(status.estimated)estimated++;else if(status.text==='Hors ligne')offline++;else if(status.text==='Inconnu')unknown++;});});
      var stats=$('<div class="sector-health-overview">');
      [['{{Centrales}}',panels.length],['{{Périphérique}}s',allDevices],['{{Hors ligne confirmés}}',offline],['{{Données estimées}}',estimated],['{{Statut inconnu}}',unknown],['{{Désactivé}}s',disabled]].forEach(function(info){
        stats.append($('<div class="sector-health-metric">').append($('<strong>').text(info[1]),$('<span>').text(info[0])));
      });body.append(stats);
      // Keep the alarm at the left edge and its children indented, grouped by
      // their Jeedom device kind. All values are taken from the health snapshot.
      function familyFor(device) {
        var kind=String(device.type||'').toLowerCase();
        if(kind==='camera' || kind.indexOf('camera')!==-1) return 'camera';
        if(/contact|door|window|smoke|motion|pir|leak|flood|detector|sensor/.test(kind)) return 'detector';
        return 'other';
      }
      var healthFamilies=[
        {key:'detector',name:'{{Détecteurs}}',icon:'fa-broadcast-tower'},
        {key:'camera',name:'{{Caméra}}s',icon:'fa-video'},
        {key:'other',name:'{{Autres}} {{périphériques}}',icon:'fa-cubes'}
      ];
      panels.forEach(function(p){
        var section=$('<section class="sector-health-panel">');
        var title=$('<div class="sector-health-panel-title sector-health-root">');
        title.append($('<i class="fas fa-shield-alt" aria-hidden="true">'),$('<strong>').text(p.name),statusLabel(p));
        if(p.state!==null&&p.state!==undefined) title.append($('<span class="text-muted">').text(' — '+p.state));
        section.append(title);
        if(p.error) section.append($('<p class="text-warning">').text('{{Dernière erreur :}} '+p.error));
        var devices=p.devices||[];
        if(!devices.length) section.append($('<p class="text-muted sector-health-empty">').text('{{Aucun périphérique lié à cette installation.}}'));
        else {
          var childTree=$('<div class="sector-health-children">');
          var counts={recent:0,possible:0,stale:0,other:0};
          devices.forEach(function(d){
            var value=onlineText(d).text;
            if(value==='En ligne (estimé)' || value==='En ligne') counts.recent++;
            else if(value==='Potentiellement en ligne (estimé)') counts.possible++;
            else if(value==='Hors ligne (estimation non confirmée)' || value==='Hors ligne') counts.stale++;
            else counts.other++;
          });
          var summary=$('<div class="sector-health-group-summary">');
          [['label-success',counts.recent,'{{En ligne}}'],['label-warning',counts.possible,'{{Potentiellement en ligne}}'],['label-danger',counts.stale,'{{Hors ligne}}']].forEach(function(item){
            if(item[1]) summary.append($('<span class="label sector-health-status">').addClass(item[0]).text(item[1]+' '+item[2]));
          });
          if(counts.other) summary.append($('<span class="label label-default sector-health-status">').text(counts.other+' {{autres états}}'));
          summary.append($('<span class="label label-default sector-health-status">').text(devices.length+' {{périphérique(s)}}'));
          title.append(summary);
          healthFamilies.forEach(function(family){
            var items=devices.filter(function(d){return familyFor(d)===family.key;});
            if(!items.length) return;
            var group=$('<details class="sector-health-family">').prop('open',true);
            var groupTitle=$('<summary class="sector-health-family-title">');
            groupTitle.append($('<i class="fas" aria-hidden="true">').addClass(family.icon),$('<strong>').text(family.name+' ('+items.length+')'));
            group.append(groupTitle);
            var table=$('<table class="table table-condensed sector-health-table">');
            table.append($('<thead>').append($('<tr>').append($('<th scope="col">').text('{{Périphérique}}'),$('<th scope="col">').text('{{Connexion}}'),$('<th scope="col">').text('{{Humidité}}'),$('<th scope="col">').text('{{Température}}'))));
            var tbody=$('<tbody>');
            items.forEach(function(d){
              var tr=$('<tr>');
              tr.append($('<td class="sector-health-device-name">').append($('<strong>').text(d.name),$('<small class="text-muted sector-health-device-type">').text(d.type||'')));
              var connection=$('<td>').append(statusLabel(d));
              if(d.connection_date && d.connection_date_label) {
                connection.append($('<small class="text-muted sector-health-collected">')
                  .text(d.connection_date_label+' : '+d.connection_date));
              }
              tr.append(connection);
              tr.append($('<td>').text(d.humidity===null?'—':String(d.humidity)+' %'));
              tr.append($('<td>').text(d.temperature===null?'—':String(d.temperature)+' °C'));
              tbody.append(tr);
            });
            table.append(tbody);
            group.append($('<div class="table-responsive sector-health-family-contents">').append(table));
            childTree.append(group);
          });
          section.append(childTree);
        }
        body.append(section);
      });
    },
    error:function(xhr){body.text('{{Vue Santé indisponible (HTTP}} '+xhr.status+').');}
  });
}
$('#bt_healthSector').on('click',saShowHealth);


// Remove a field warning as soon as its value is corrected.
$('#sectorEqTab').on('input change', 'input, select', function(){
  var group=$(this).closest('.form-group');
  group.removeClass('has-warning').find('.sector-inline-field-error').remove();
  $('#sectorFormAlert').hide();
});

// Camera queue: one local status request; detailed rendering only in the open dialog.
(function(){
  var root=$('#sectorQueueSummary'), template=$('#sectorQueueTemplate'), detail=$('#sectorCameraQueue'), request=null, timer=null, selection=null, opened=false, delay=60000, disposed=false;
  function visible(){return root.length && $.contains(document,root[0]) && root.is(':visible') && sectorId && sectorKind==='panel' && $('#sectorDevicesTab').hasClass('active');}
  function state(label,kind){detail.find('#sectorQueueState').attr('class','label label-'+kind).text(label);}
  function empty(label){detail.find('#sectorQueueJobs').empty().append($('<tr>').append($('<td colspan="4">').text(label)));}
  function reset(label){if(!opened){root.find('#sectorQueueSummaryCount').text(label);root.find('#sectorQueueSummaryApi').attr('class','fas fa-info-circle tooltips text-muted').attr('title',label).attr('data-original-title',label);}detail.find('#sectorQueueApiState').text('');state(label,'default');detail.find('#sectorQueueActive,#sectorQueuePending').text('—');detail.find('#sectorQueueTotal').text('— / 5');empty(label);}
  function duration(value){if(value==null)return '—';var n=Math.max(0,Number(value)||0);return n<60?n+' s':Math.floor(n/60)+' min '+(n%60)+' s';}
  function abort(){var old=request;request=null;if(old)old.abort();}
  function schedule(ms){clearTimeout(timer);if(!disposed)timer=setTimeout(tick,ms);}
  function tick(){
    if(!root.length || !$.contains(document,root[0])){disposed=true;clearTimeout(timer);close();abort();return;}
    if(visible())refresh();else{close();abort();selection=null;schedule(1000);}
  }
  function restore(){if(!opened)return;opened=false;detail.hide().appendTo(template);abort();if(!disposed)schedule(0);}
  function close(){if(opened){restore();saCloseDialog('sectorQueueDialog');}}
  function refresh(){
    if(!visible()){schedule(1000);return;}
    clearTimeout(timer);
    var id=String(sectorId), epoch=sectorSelectionEpoch, key=id+':'+epoch;
    if(selection!==key){if(selection!==null)close();selection=key;reset('{{Chargement…}}');abort();}
    if(request)return;
    request=$.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',timeout:10000,data:{action:'cameraQueueStatus',operation:'cameraQueueStatus',id:id}});
    var current=request;
    current.done(function(r){
      if(!visible()||epoch!==sectorSelectionEpoch||id!==String(sectorId))return;
      if(r.state!=='ok'||!r.result){delay=5000;reset('{{Lecture impossible}}');return;}
      var q=r.result, apiClass=(q.suspended||q.priority)?'text-warning':'text-success', apiText=q.priority?'{{Commande alarme prioritaire — rafraîchissements suspendus}}':q.suspended?'{{Rafraîchissements API suspendus}}'+(q.cooldown?'{{ — temporisation : }}'+duration(q.cooldown):''):q.resuming?'{{Rafraîchissements API autorisés — reprise en attente}}':'{{Rafraîchissements API actifs}}';
      var remaining=Number(q.cooldown)||0;
      delay=(opened||q.active)?5000:remaining>0?1000*Math.min(remaining,remaining<=10?10:remaining<=30?15:remaining<=60?30:60):(q.pending||q.priority||q.resuming)?5000:60000;
      if(!opened){
        root.find('#sectorQueueSummaryCount').text(q.active+' en cours · '+q.pending+' en attente');
        root.find('#sectorQueueSummaryApi').attr('class','fas fa-info-circle tooltips '+apiClass).attr('title',apiText).attr('data-original-title',apiText).attr('aria-label',apiText);
      }
      if(!opened)return;
      detail.find('#sectorQueueActive').text(q.active);detail.find('#sectorQueuePending').text(q.pending);detail.find('#sectorQueueTotal').text((q.active+q.pending)+' / '+q.capacity);
      if(!q.enabled)state('{{Centrale indisponible}}','warning');else if(q.active)state('{{Traitement en cours}}','success');else if(q.cooldown)state('{{Temporisation :}} '+duration(q.cooldown),'warning');else if(q.pending)state('{{En attente de traitement}}','info');else state('{{File disponible}}','default');
      detail.find('#sectorQueueApiState').attr('class',apiClass).text(q.suspended||q.priority||q.resuming?apiText:'').toggle(!!(q.suspended||q.priority||q.resuming));
      var body=detail.find('#sectorQueueJobs').empty();
      if(!q.jobs.length){empty('{{Aucune demande en cours ou en attente}}');return;}
      q.jobs.forEach(function(job){
        var status=$('<span>').addClass('label label-'+(job.active?'success':'default')).text(job.active?'{{En cours}}':'{{En attente · n°}}'+job.position);
        body.append($('<tr>').append($('<td>').append($('<i class="fas fa-video" aria-hidden="true">'),' ',document.createTextNode(job.name)),$('<td>').append($('<i class="fas fa-circle" aria-hidden="true">').addClass(job.active?'text-success':'text-muted'),' ',status),$('<td>').text(duration(job.wait)),$('<td>').text(duration(job.execution))));
      });
    }).fail(function(xhr,status){if(status!=='abort'&&visible()&&epoch===sectorSelectionEpoch&&id===String(sectorId)){delay=5000;reset('{{Actualisation impossible}}');}}).always(function(){if(request===current){request=null;schedule(delay);}});
  }
  root.find('#bt_sectorQueueOpen').on('click',function(){
    if(!visible()||opened)return;
    abort();
    if(saHasNativeDialog()){
      var modal=jeeDialog.dialog({id:'sectorQueueDialog',title:'{{File d’attente des prises de photos}}',width:'min(850px,96vw)',height:'auto',top:'15vh',backdrop:true,setFooter:false,beforeClose:restore,onClose:restore});
      $(modal).find('.jeeDialogContent').empty().append(detail.show());
    }else{
      $('#sectorQueueDialog').remove();
      var modal=$('<div class="modal fade" id="sectorQueueDialog" tabindex="-1" role="dialog">');
      var content=$('<div class="modal-content">');
      content.append($('<div class="modal-header">').append($('<button type="button" class="close" data-dismiss="modal" aria-label="{{Fermer}}">').text('×'),$('<h4 class="modal-title">').text('{{File d’attente des prises de photos}}')),$('<div class="modal-body">').append(detail.show()));
      modal.append($('<div class="modal-dialog modal-lg">').append(content)).appendTo('body');
      modal.on('hide.bs.modal',restore).on('hidden.bs.modal',function(){modal.remove();});modal.modal('show');
    }
    opened=true;state('{{Chargement…}}','default');empty('{{Chargement…}}');detail.find('#sectorQueueActive,#sectorQueuePending').text('—');detail.find('#sectorQueueTotal').text('— / 5');detail.find('#sectorQueueApiState').text('');refresh();
  });
  detail.find('#bt_sectorQueueRefresh').on('click',function(){abort();refresh();});
  root.on('sectoralarm:queueRefresh',function(){schedule(0);});
  $('.sectorEdit a[data-toggle=tab], #sectorDevicesTabNav a').on('shown.bs.tab',function(){schedule(0);});
  $('.sectorSelect,#sectorBack').on('click',function(){schedule(0);});
  schedule(0);
})();
