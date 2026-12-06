<?php
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
ajax::init();
try {
  // Dashboard/mobile PIN actions are available to authenticated users with execution rights.
  // All plugin administration remains admin-only.
  $postOperation=$_POST['operation'] ?? null;
  if ($postOperation==='pinAction' || init('operation')==='pinAction') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || $postOperation!=='pinAction')
      throw new Exception('Opération PIN attendue dans le corps POST',405);
    if (!isConnect()) throw new Exception('Authentification requise',401);
    $cmdId=filter_var($_POST['cmd_id'] ?? null,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
    if ($cmdId===false) throw new Exception('Commande invalide');
    $cmd=cmd::byId($cmdId);
    if (!is_object($cmd) || $cmd->getType()!=='action') throw new Exception('Commande invalide');
    $action=$cmd->getLogicalId();
    if (!in_array($action,array('arm','partial','disarm'),true)) throw new Exception('Action non autorisée');
    $eq=$cmd->getEqLogic();
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm' || $eq->getConfiguration('sector_kind','panel')!=='panel' || !$eq->getIsEnable()) throw new Exception('Centrale invalide ou désactivée');
    if (!isConnect('admin') && (!$eq->hasRight('x'))) throw new Exception('Droit d’exécution insuffisant',403);
    if ($eq->hasStoredPinMode()) {
      $result=$eq->executeStoredPinAction($action);
    } else {
      $pin=$_POST['pin'] ?? null;
      if (!is_string($pin) || !preg_match('/^[0-9]{4,10}$/D',$pin)) throw new Exception('PIN invalide');
      $result=$eq->callSector($action,$pin);
      unset($pin);
    }
    ajax::success(array('state'=>$result['state'] ?? 'inconnu','verification'=>$result['verification'] ?? 'Commande transmise'));
    return;
  }
  // Read-only mobile WebApp panel, using native Jeedom equipment widgets.
  if (init('operation')==='panelWidgets') {
    if (!isConnect()) throw new Exception('Authentification requise',401);
    $objectId=intval(init('object_id',0));
    $widgets=array();
    foreach ((array)eqLogic::byType('sectoralarm') as $eq) {
      if (!is_object($eq) || $eq->getConfiguration('sector_kind','panel')!=='panel') continue;
      if (!$eq->getIsEnable() || !$eq->getIsVisible()) continue;
      if (!isConnect('admin') && !$eq->hasRight('r')) continue;
      if ($objectId>0 && intval($eq->getObject_id())!==$objectId) continue;
      $widgets[]=$eq->toHtml('mobile');
    }
    ajax::success(array('widgets'=>$widgets)); return;
  }
  if (!isConnect('admin')) throw new Exception('Accès administrateur requis',401);
  $operation=init('operation');
  $photoDeletionOperations=array('deleteCameraPhoto','clearCameraPhotos','clearPanelPhotos');
  $destructiveOperations=array_merge($photoDeletionOperations,array('delete'));
  if (in_array($operation,$destructiveOperations,true) || in_array($postOperation,$destructiveOperations,true)) {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || $postOperation!==$operation)
      throw new Exception('Opération de suppression attendue dans le corps POST',405);
    $operation=$postOperation;
  }
  if ($operation==='cameraQueueStatus') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $panel=sectoralarm::byId(intval(init('id')));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm' || $panel->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale invalide');
    $namespace=$panel->cameraQueueNamespace();
    $q=preg_match('/^[a-f0-9]{32}$/D',$namespace) ? sectoralarmCameraQueue::positions($namespace) : array('active'=>null,'pending'=>array(),'not_before'=>0);
    $now=time(); $jobs=array();
    $items=$q['active'] ? array_merge(array($q['active']),$q['pending']) : $q['pending'];
    $position=0;
    foreach ($items as $job) {
      $active=isset($job['started']); $camera=sectoralarm::byId(intval($job['eq_id']));
      $name='Caméra #'.intval($job['eq_id']);
      if (is_object($camera) && $camera->getEqType_name()==='sectoralarm' && intval($camera->getConfiguration('parent_panel',0))===intval($panel->getId())) $name=$camera->getName();
      $jobs[]=array('name'=>$name,'active'=>$active,'position'=>$active?0:++$position,'wait'=>max(0,($active?intval($job['started']):$now)-intval($job['created'])),'execution'=>$active?max(0,$now-intval($job['started'])):null);
    }
    ajax::success(array('active'=>$q['active']?1:0,'pending'=>count($q['pending']),'capacity'=>sectoralarmCameraQueue::CAPACITY,'cooldown'=>max(0,intval($q['not_before'])-$now),'suspended'=>sectoralarmCameraQueue::busy($q),'resuming'=>!empty($q['resume']),'priority'=>preg_match('/^[a-f0-9]{32}$/D',$namespace)?sectoralarmCameraQueue::priorityBusy($namespace):false,'enabled'=>($panel->getIsEnable() && intval($panel->getConfiguration('sector_auth_validated',0))===1),'jobs'=>$jobs)); return;
  }
  if ($operation==='saveEstimateSettings') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm' || $eq->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale introuvable');
    sectoralarm::applyEstimateSettings($eq,array(init('recent'),init('unknown'),init('recovery')));
    $eq->save();
    ajax::success(); return;
  }
  if ($operation==='save') {
    $payload=json_decode(init('equipment'),true);
    if (!is_array($payload)) throw new Exception('Données équipement invalides');
    $id=intval($payload['id'] ?? 0);
    $eq=$id ? sectoralarm::byId($id) : new sectoralarm();
    if ($id && (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm' || $eq->getConfiguration('sector_kind','panel')!=='panel')) throw new Exception('Centrale introuvable');
    $name=trim(strval($payload['name'] ?? ''));
    if ($name==='') throw new Exception('Nom requis');
    $eq->setName($name);
    $eq->setEqType_name('sectoralarm');
    $eq->setObject_id(($payload['object_id'] ?? '') === '' ? null : intval($payload['object_id']));
    $eq->setIsEnable(!empty($payload['isEnable']) ? 1 : 0);
    $eq->setIsVisible(!empty($payload['isVisible']) ? 1 : 0);
    if (!$id) $eq->setConfiguration('sector_kind','panel');
    // Use Jeedom's native categories, only on already-created panels.
    // Creation stays limited to the essential fields; omitted categories never reset existing values.
    if ($id && array_key_exists('categories',$payload) && $payload['categories']!==null) {
      $categories=$payload['categories'];
      $allowedCategories=jeedom::getConfiguration('eqLogic:category');
      if (!is_array($categories) || !is_array($allowedCategories)) throw new Exception('Catégories Jeedom invalides');
      foreach ($categories as $key=>$value) {
        if (!array_key_exists($key,$allowedCategories) || !in_array($value,array(0,1,'0','1'),true))
          throw new Exception('Catégorie Jeedom non autorisée');
        $eq->setCategory($key,intval($value));
      }
    }

    // Persist explicitly: an unchecked checkbox must reset the per-panel option.
    $eq->setConfiguration('disable_average_discovery',!empty($payload['disable_average_discovery']) ? 1 : 0);
    $eq->setConfiguration('disable_device_discovery',!empty($payload['disable_device_discovery']) ? 1 : 0);
    // Existing panels save estimation settings via their dedicated action.
    if (!$id) sectoralarm::applyEstimateSettings($eq, array(60,180,2));
    // The remote identifier is assigned exclusively by discovery. Do not
    // accept modifications supplied by the equipment edit form or a POST.
    // Existing IDs stay unchanged; new panels start without a remote ID.

    if ($eq->getConfiguration('sector_kind','panel')==='panel') {
      // No global credential fallback: every central owns its own account.
      $email=trim(strval($payload['sector_email'] ?? ''));
      $password=strval($payload['sector_password'] ?? '');
      $existingEmail=trim(strval($eq->getConfiguration('sector_email','')));
      $existingPassword=strval($eq->getConfiguration('sector_password',''));
      if (!$id && !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new Exception('Email Sector Alarm valide requis pour une nouvelle centrale');
      if (!$id && $password==='') throw new Exception('Mot de passe Sector Alarm requis pour une nouvelle centrale');
      // Never reuse the old account password for a different email.
      if ($id && $email!==$existingEmail && $password==='') {
        $eq->setConfiguration('sector_password','');
        $existingPassword='';
      }
      // Changed credentials invalidate the previous successful authentication.
      $mustCheckAuth=(!$id || $existingEmail!==$email || ($password!=='' && $password!==$existingPassword)
        || !filter_var($email,FILTER_VALIDATE_EMAIL) || ($password==='' && $existingPassword==='')
        || intval($eq->getConfiguration('sector_auth_validated',0))!==1);
      if ($mustCheckAuth) $eq->setConfiguration('sector_auth_validated',0);
      $eq->setConfiguration('sector_email',$email);
      if ($password!=='') $eq->setConfiguration('sector_password',$password);
    }
    $enablePinMode=!empty($payload['no_pin_prompt']);
    $enteredPin=strval($payload['stored_pin_input'] ?? '');
    if ($enablePinMode) {
      if ($enteredPin==='' && !$eq->hasSecurePin())
        throw new Exception('Renseignez le code PIN avant d’activer le mode sans saisie');
      if ($enteredPin!=='' && !preg_match('/^[0-9]{4,10}$/D',$enteredPin))
        throw new Exception('PIN : 4 à 10 chiffres');
    }
    // Save first to establish the new eqLogic ID, used as AES-GCM associated data.
    // On a new panel, only the final saved record will contain the encrypted secret.
    if (!$enablePinMode) $eq->clearSecurePin();
    else if ($enteredPin==='') $eq->setConfiguration('no_pin_prompt',1);
    $eq->save();
    if ($enablePinMode && $enteredPin!=='') {
      $eq->storeSecurePin($enteredPin);
      $eq->setConfiguration('no_pin_prompt',1);
      $eq->save();
    }
    unset($enteredPin);
    $authenticationError='';
    if (!empty($mustCheckAuth)) {
      try {
        // Login-only API call: no panel list, status, discovery or sensor retrieval.
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || ($password==='' && $existingPassword==='')) throw new Exception('Identifiants absents ou adresse email invalide');
        $test=$eq->callSector('auth_test');
        if (empty($test['authenticated'])) throw new Exception('Réponse de validation inattendue');
        $eq->setConfiguration('sector_auth_validated',1);
        $eq->setConfiguration('sector_auth_validated_at',date('Y-m-d H:i:s'));
        log::add('sectoralarm','info','[CENTRALE] Authentification réussie pour centrale Jeedom '.$eq->getId());
      } catch (Throwable $error) {
        $authenticationError='Connexion Sector Alarm non validée : '.$error->getMessage();
        $eq->setConfiguration('sector_auth_validated',0);
        log::add('sectoralarm','warning','[CENTRALE] Test de connexion échoué pour centrale Jeedom '.$eq->getId().' ; Cron suspendus');
      }
      $eq->save();
    }
    log::add('sectoralarm','info','Équipement sauvegardé : '.$eq->getId());
    ajax::success(array('id'=>$eq->getId(),'authenticationValidated'=>intval($eq->getConfiguration('sector_auth_validated',0))===1,
      'authenticationError'=>$authenticationError)); return;
  }
  if (in_array($operation,$photoDeletionOperations,true)) {
    if (($_POST['confirm'] ?? null)!=='DELETE') throw new Exception('Confirmation de suppression manquante');
    $id=filter_var($_POST['id'] ?? null,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
    if ($id===false) throw new Exception('Équipement invalide');
    $eq=sectoralarm::byId($id);
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm') throw new Exception('Équipement invalide');
    if ($operation==='clearPanelPhotos') {
      ajax::success($eq->deleteAllPanelCameraPhotos()); return;
    }
    if ($operation==='clearCameraPhotos') {
      ajax::success($eq->deleteCameraPhotos()); return;
    }
    $filename=$_POST['filename'] ?? null;
    if (!is_string($filename) || !preg_match('/^\d{8}_\d{6}_(?:\d{6}_)?[a-f0-9]{24}\.(jpg|png)$/D',$filename))
      throw new Exception('Nom de photo invalide');
    ajax::success($eq->deleteCameraPhotos($filename)); return;
  }
  if ($operation==='health') {
    ajax::success(sectoralarm::healthReport()); return;
  }
  if ($operation==='accountStatus') {
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale introuvable');
    ajax::success(array('email'=>$eq->getConfiguration('sector_email',''),
      'hasPassword'=>($eq->getConfiguration('sector_password','')!==''),
      'noPinPrompt'=>$eq->hasStoredPinMode(),
      'hasStoredPin'=>$eq->hasSecurePin())); return;
  }
  if ($operation==='deletePanelCommand') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $panel=sectoralarm::byId(intval(init('id')));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm'
        || $panel->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale invalide');
    ajax::success($panel->removePanelCommand(intval(init('cmd_id')))); return;
  }
  if ($operation==='repairPanelCommands') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $panel=sectoralarm::byId(intval(init('id')));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm'
        || $panel->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale invalide');
    ajax::success($panel->repairPanelCommands()); return;
  }
  if ($operation==='resetDeviceCommands') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm'
        || $eq->getConfiguration('sector_kind','panel')!=='device') throw new Exception('Périphérique invalide');
    ajax::success($eq->resetDeviceCommands()); return;
  }
  if ($operation==='deleteDeviceCommand') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm'
        || $eq->getConfiguration('sector_kind','panel')!=='device') throw new Exception('Périphérique invalide');
    ajax::success($eq->removeDeviceCommand(intval(init('cmd_id')))); return;
  }
  if ($operation==='refreshDevice') {
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getConfiguration('sector_kind','panel')!=='device') throw new Exception('Périphérique invalide');
    ajax::success($eq->refreshSector()); return;
  }
  // Batch changes are limited to children of the selected Jeedom panel AND
  // the exact remote Sector Alarm installation. Never trust a browser-supplied
  // list of peripheral IDs for mass operations.
  if ($operation==='bulkUpdateDevices') {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $panel=sectoralarm::byId(intval(init('id')));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm'
        || $panel->getConfiguration('sector_kind','panel')!=='panel')
      throw new Exception('Centrale Sector Alarm invalide');
    $panelId=trim(strval($panel->getConfiguration('panel_id','')));
    if ($panelId==='') throw new Exception('Installation Sector Alarm non liée');
    $mode=strval(init('mode'));
    $value=strval(init('value'));
    if ($mode==='visibility') {
      if ($value!=='0' && $value!=='1') throw new Exception('Valeur de visibilité invalide');
    } elseif ($mode==='object') {
      if ($value!=='' && (!ctype_digit($value) || intval($value)<1 || !is_object(jeeObject::byId(intval($value)))))
        throw new Exception('Objet parent Jeedom inconnu');
    } else throw new Exception('Opération groupée interdite');
    // Each device is processed independently: an unchanged assignment needs no
    // SQL UPDATE; a duplicate name in the destination must never abort the batch.
    $affected=array(); $changed=0; $unchanged=0; $conflicts=array(); $failed=array();
    // Return the exact label generated by Jeedom for each successful parent
    // assignment; the frontend must not recreate the object's colours/icons.
    $humanNames=array();
    $targetObject=$mode==='object' ? ($value==='' ? null : intval($value)) : null;
    foreach (sectoralarm::byType('sectoralarm') as $device) {
      if (!is_object($device) || $device->getEqType_name()!=='sectoralarm'
          || $device->getConfiguration('sector_kind','panel')!=='device') continue;
      if (intval($device->getConfiguration('parent_panel',0))!==intval($panel->getId())
          || strval($device->getConfiguration('panel_id',''))!==$panelId) continue;
      $deviceId=intval($device->getId());
      try {
        if ($mode==='visibility') {
          $target=intval($value);
          if (intval($device->getIsVisible())===$target) {
            $unchanged++;
          } else {
            $device->setIsVisible($target);
            $device->save(); $changed++;
          }
        } else {
          $current=$device->getObject_id();
          $currentObject=($current===null || $current==='') ? null : intval($current);
          // Same object: do not call save() at all (and do not rewrite name).
          if ($currentObject===$targetObject) {
            $unchanged++;
          } else {
            // Jeedom enforces a unique (name, object_id) key, across plugins.
            // Exclude this eqLogic itself. SQL null-safe equality handles
            // the special 'no parent object' destination correctly.
            $duplicate=DB::Prepare(
              'SELECT `id` FROM `eqLogic` WHERE `name` = :name AND `object_id` <=> :object_id AND `id` <> :current_id LIMIT 1',
              array('name'=>$device->getName(), 'object_id'=>$targetObject, 'current_id'=>$deviceId),
              DB::FETCH_TYPE_ROW
            );
            if (is_array($duplicate)) {
              $conflicts[]=array('id'=>$deviceId,'name'=>$device->getName());
              log::add('sectoralarm','warning','Affectation groupée : périphérique Jeedom '.$deviceId.' ignoré (nom déjà utilisé dans l’objet cible)');
              continue;
            }
            $device->setObject_id($targetObject);
            $device->save(); $changed++;
          }
        }
        // Only successfully updated or already matching devices are reflected
        // on the browser side. Conflicts stay at their original object.
        $affected[]=$deviceId;
        if ($mode==='object') {
          $humanNames[strval($deviceId)]=$device->getHumanName(true,true);
        }
      } catch (Exception $e) {
        // A concurrent save may still race after the pre-check. Keep processing
        // the other devices rather than returning an SQL exception to the UI.
        $failed[]=array('id'=>$deviceId,'name'=>$device->getName());
        log::add('sectoralarm','warning','Affectation groupée : échec périphérique Jeedom '.$deviceId.' (traitement des suivants maintenu)');
      } catch (Throwable $e) {
        $failed[]=array('id'=>$deviceId,'name'=>$device->getName());
        log::add('sectoralarm','warning','Affectation groupée : échec périphérique Jeedom '.$deviceId.' (traitement des suivants maintenu)');
      }
    }
    $total=count($affected)+count($conflicts)+count($failed);
    log::add('sectoralarm','info','Action groupée '.$mode.' sur centrale Jeedom '.$panel->getId().' : '.$total.' périphérique(s), '.$changed.' modifié(s), '.$unchanged.' déjà conforme(s), '.count($conflicts).' conflit(s), '.count($failed).' échec(s)');
    ajax::success(array('updated'=>$changed,'unchanged'=>$unchanged,'total'=>$total,'ids'=>$affected,
      'human_names'=>$humanNames,'conflicts'=>$conflicts,'failed'=>$failed)); return;
  }
  if ($operation==='saveDevice') {
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm' || $eq->getConfiguration('sector_kind','panel')!=='device') throw new Exception('Périphérique invalide');
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode HTTP interdite',405);
    $name=trim(strval(init('name')));
    if ($name==='' || mb_strlen($name,'UTF-8')>190) throw new Exception('Nom Jeedom requis (190 caractères maximum)');
    $useRemote=strval(init('use_remote_name'))==='1';
    $remoteName=trim(strval($eq->getConfiguration('remote_name','')));
    if ($useRemote) {
      if ($remoteName==='') throw new Exception('Aucun nom Sector Alarm connu : lancer une découverte');
      $name=$remoteName;
    }
    $object=init('object_id');
    if ($object!=='' && (!ctype_digit(strval($object)) || !is_object(jeeObject::byId(intval($object)))))
      throw new Exception('Objet parent Jeedom invalide');
    $targetObject=$object==='' ? null : intval($object);
    $conflict=DB::Prepare(
      'SELECT `id` FROM `eqLogic` WHERE `name` = :name AND `object_id` <=> :object_id AND `id` <> :current_id LIMIT 1',
      array('name'=>$name,'object_id'=>$targetObject,'current_id'=>intval($eq->getId())),DB::FETCH_TYPE_ROW);
    if (is_array($conflict)) throw new Exception('Nom déjà utilisé dans cet objet Jeedom');
    $nameChanged=$name!==trim(strval($eq->getName()));
    $eq->setName($name);
    // Saving object/visibility without changing the name must not alter
    // whether the name is controlled by discovery or personalized.
    if ($nameChanged || $useRemote) $eq->setConfiguration('custom_device_name',!$useRemote);
    // Only the dedicated device settings form sends categories: quick rename keeps them intact.
    // Validate keys against the native Jeedom category configuration.
    $postedCategories=init('categories');
    if ($postedCategories!=='' && $postedCategories!==null) {
      $categories=json_decode(strval($postedCategories),true);
      if (!is_array($categories) || json_last_error()!==JSON_ERROR_NONE) throw new Exception('Catégories Jeedom invalides');
      $allowedCategories=jeedom::getConfiguration('eqLogic:category');
      if (!is_array($allowedCategories)) throw new Exception('Configuration des catégories Jeedom indisponible');
      foreach ($categories as $key=>$value) {
        if (!array_key_exists($key,$allowedCategories) || !in_array($value,array(0,1,'0','1'),true))
          throw new Exception('Catégorie Jeedom non autorisée');
        $eq->setCategory($key,intval($value));
      }
    }
    $eq->setObject_id($object==='' ? null : intval($object));
    $eq->setIsVisible(intval(init('isVisible')) ? 1 : 0);
    $eq->setIsEnable(intval(init('isEnable')) ? 1 : 0);
    $eq->save();
    // Let the native Jeedom dashboard widget recalculate its primary-category color.
    try { $eq->refreshWidget(); } catch (Throwable $refreshError) {
      log::add('sectoralarm','warning','Rafraîchissement du widget périphérique '.$eq->getId().' impossible : '.$refreshError->getMessage());
    }
    ajax::success(array('saved'=>true,'name'=>$eq->getName(),'custom_name'=>(bool)$eq->getConfiguration('custom_device_name',false),'primary_category'=>$eq->getPrimaryCategory())); return;
  }
  if ($operation==='deleteDevice') {
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm' || $eq->getConfiguration('sector_kind','panel')!=='device') throw new Exception('Périphérique invalide');
    $panel=sectoralarm::byId(intval($eq->getConfiguration('parent_panel',0)));
    if (!is_object($panel) || $panel->getConfiguration('sector_kind','panel')!=='panel' ||
        strval($panel->getConfiguration('panel_id',''))!==strval($eq->getConfiguration('panel_id','')))
      throw new Exception('Association périphérique / centrale invalide');
    $deviceId=strval($eq->getConfiguration('device_id',''));
    if ($deviceId==='') throw new Exception('Identifiant périphérique manquant');
    // Optional tombstone scoped strictly to the owning panel.
    if (intval(init('exclude'))===1) {
      $excluded=array_map('strval',(array)$panel->getConfiguration('excluded_devices',array()));
      if (!in_array($deviceId,$excluded,true)) $excluded[]=$deviceId;
      $panel->setConfiguration('excluded_devices',$excluded);
      $panel->save();
    }
    $eq->remove();
    ajax::success(array('deleted'=>true)); return;
  }
  if ($operation==='excludedDevices') {
    $panel=sectoralarm::byId(intval(init('id')));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm' || $panel->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale invalide');
    ajax::success(array('ids'=>array_values((array)$panel->getConfiguration('excluded_devices',array())))); return;
  }
  if ($operation==='allowDevice') {
    $panel=sectoralarm::byId(intval(init('id')));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm' || $panel->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale invalide');
    $deviceId=strval(init('device_id'));
    $excluded=array_values(array_filter(array_map('strval',(array)$panel->getConfiguration('excluded_devices',array())),function($id)use($deviceId){return $id!==$deviceId;}));
    $panel->setConfiguration('excluded_devices',$excluded); $panel->save();
    ajax::success(array('allowed'=>true)); return;
  }
  if ($operation==='commands') {
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm') throw new Exception('Équipement introuvable');
    $commands=array();
    $orderedCmds=(array)$eq->getCmd();
    // Jeedom's native cmd.order controls the display order on dashboard and in
    // configuration, independently for every eqLogic.
    usort($orderedCmds,function($a,$b) {
      $cmp=intval($a->getOrder()) <=> intval($b->getOrder());
      return $cmp!==0 ? $cmp : (intval($a->getId()) <=> intval($b->getId()));
    });
    foreach ($orderedCmds as $cmd) {
      $commands[]=array('order'=>intval($cmd->getOrder()),'id'=>$cmd->getId(),'name'=>$cmd->getName(),'type'=>$cmd->getType(),
        'subType'=>$cmd->getSubType(),'logicalId'=>$cmd->getLogicalId(),
        'expectedType'=>$eq->expectedCommandType($cmd->getLogicalId()),
        'isVisible'=>$cmd->getIsVisible(),'isHistorized'=>$cmd->getIsHistorized(),
        'unite'=>$cmd->getUnite(),
        'invertBinary'=>$cmd->getDisplay('invertBinary',0),
        'minValue'=>$cmd->getConfiguration('minValue',''),
        'maxValue'=>$cmd->getConfiguration('maxValue',''),
        'state'=>$cmd->getType()==='info' ? $cmd->execCmd() : null);
    }
    ajax::success($commands); return;
  }
  if ($operation==='saveCommands') {
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm') throw new Exception('Équipement introuvable');
    $changes=json_decode(init('commands'),true);
    if (!is_array($changes)) throw new Exception('Liste des commandes invalide');
    if (count($changes)>100) throw new Exception('Trop de commandes');
    $expectedIds=array();
    foreach ((array)$eq->getCmd() as $expectedCmd) $expectedIds[intval($expectedCmd->getId())]=true;
    $submittedIds=array();
    foreach ($changes as $item) {
      if (!is_array($item)) throw new Exception('Commande invalide');
      $commandId=intval($item['id'] ?? 0);
      if ($commandId<=0 || !isset($expectedIds[$commandId]) || isset($submittedIds[$commandId]))
        throw new Exception('Liste de commandes invalide : actualisez la page');
      if (trim(strval($item['name'] ?? ''))==='') throw new Exception('Nom de commande requis');
      $stored=cmd::byId($commandId);
      if (!is_object($stored) || intval($stored->getEqLogic_id())!==intval($eq->getId())) throw new Exception('Commande étrangère');
      $expected=$eq->expectedCommandType($stored->getLogicalId());
      if ($expected!==null && (strval($item['type'] ?? $stored->getType())!==$expected[0] || strval($item['subType'] ?? $stored->getSubType())!==$expected[1]))
        throw new Exception('Type de commande imposé : '.$stored->getName().' (utilisez Vérifier / Recréer les commandes)');
      $submittedIds[$commandId]=true;
    }
    if (count($submittedIds)!==count($expectedIds)) throw new Exception('Liste de commandes modifiée : rechargez la page');
    foreach ($changes as $index=>$item) {
      if (!is_array($item)) throw new Exception('Commande invalide');
      $cmd=cmd::byId(intval($item['id'] ?? 0));
      if (!is_object($cmd) || intval($cmd->getEqLogic_id())!==intval($eq->getId())) throw new Exception('Commande étrangère');
      $name=trim(strval($item['name'] ?? ''));
      if ($name==='') throw new Exception('Nom de commande requis');
      $type=strval($item['type'] ?? $cmd->getType());
      $subType=strval($item['subType'] ?? $cmd->getSubType());
      $allowed=array('info'=>array('binary','numeric','string','other'),
                     'action'=>array('other','slider','message','color','select'));
      if (!isset($allowed[$type]) || !in_array($subType,$allowed[$type],true))
        throw new Exception('Type ou sous-type de commande invalide');
      $cmd->setName($name);
      $cmd->setType($type);
      $cmd->setSubType($subType);
      $cmd->setOrder(intval($index));
      $cmd->setIsVisible(!empty($item['isVisible']) ? 1 : 0);
      if ($type==='info') $cmd->setIsHistorized(!empty($item['isHistorized']) ? 1 : 0);
      else $cmd->setIsHistorized(0);
      if ($cmd->getType()==='info') {
        if ($cmd->getSubType()==='binary') $cmd->setDisplay('invertBinary',!empty($item['invertBinary']) ? 1 : 0);
        if ($cmd->getSubType()==='numeric') {
          // Missing fields are intentionally preserved (actions, counters and
          // non-measurement information never send hidden controls).
          if (array_key_exists('unite',$item)) $cmd->setUnite(substr(strval($item['unite']),0,16));
          foreach (array('minValue','maxValue') as $bound) {
            if (!array_key_exists($bound,$item)) continue;
            $value=trim(strval($item[$bound]));
            if ($value!=='' && (!is_numeric($value) || !is_finite(floatval($value))))
              throw new Exception('Borne numérique invalide pour '.$name);
            $cmd->setConfiguration($bound,substr($value,0,32));
          }
        }
      }
      $cmd->save();
    }
    ajax::success(array('saved'=>count($changes))); return;
  }
  if ($operation==='cameraPhotoCount') {
    // Read-only, administrator-only check: the server resolves the camera's
    // installation and serial itself; never trust filesystem paths from JS.
    $camera=sectoralarm::byId(intval(init('id')));
    if (!is_object($camera) || $camera->getEqType_name()!=='sectoralarm'
        || $camera->getConfiguration('sector_kind','panel')!=='device'
        || $camera->getConfiguration('device_type','')!=='camera')
      throw new Exception('Caméra introuvable');
    ajax::success(array('photo_count'=>count($camera->cameraArchiveList()))); return;
  }
  if ($operation==='photoArchivePath') {
    // Filesystem paths are private diagnostic information for administrators.
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm'
        || $eq->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale introuvable');
    ajax::success(array('path'=>$eq->getLocalPhotoArchivePath(),'photo_count'=>$eq->getLocalPhotoArchiveCount())); return;
  }
  if ($operation==='delete') {
    $id=filter_var($_POST['id'] ?? null,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
    if ($id===false) throw new Exception('Centrale introuvable');
    $eq=sectoralarm::byId($id);
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm'
        || $eq->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale introuvable');
    // A distinct, explicit confirmation is required for each destructive choice.
    // Core Jeedom removal outside this route retains the historical full purge.
    $photoPolicy=$_POST['photo_policy'] ?? null;
    if (!in_array($photoPolicy,array('keep','delete'),true)
        || ($_POST['confirm'] ?? null)!=='DELETE_PANEL')
      throw new Exception('Choix de suppression et confirmation explicite requis');
    // preRemove() protects cross-installation ownership and removes the children.
    // Re-evaluate on the server: the archive can change after the dialog is shown.
    if ($photoPolicy==='keep' && $eq->getLocalPhotoArchiveCount()===0)
      throw new Exception('Aucune photo à conserver : relancez la suppression et choisissez la suppression complète');
    $eq->removePanelWithPhotoPolicy($photoPolicy==='delete');
    ajax::success(array('deleted'=>true,'photos_preserved'=>$photoPolicy==='keep')); return;
  }
  if ($operation==='panels') {
    $eq=sectoralarm::byId(intval(init('id')));
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm' || $eq->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale invalide');
    ajax::success($eq->callSector('panels')); return;
  }
  if ($operation==='discover') { log::add('sectoralarm','info','Découverte demandée'); ajax::success(sectoralarm::discoverSector(intval(init('id')),init('remote_panel_id'),intval(init('include_raw'))===1)); return; }
  $eq=sectoralarm::byId(init('id'));
  if (!is_object($eq)) throw new Exception('Equipement introuvable');
  if ($eq->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Commande réservée à la centrale');
  $action=init('operation');
  if (!in_array($action,array('status','arm','partial','disarm'),true)) throw new Exception('Action interdite');
  $pin=null;
  if ($action!=='status') {
    $pin=init('pin');
    if (!is_string($pin) || !preg_match('/^[0-9]{4,10}$/D',$pin)) throw new Exception('PIN invalide');
  }
  ajax::success($eq->callSector($action,$pin));
} catch (Throwable $e) {
  $message=$e->getMessage();
  $logMessage='Opération échouée : '.$message;
  if ($message==='Installation Sector Alarm non liée') {
    $translationPath='plugins/sectoralarm/core/ajax/sectoralarm.ajax.php';
    $message=translate::exec('{{Installation Sector Alarm non liée}}',$translationPath);
    $logMessage=translate::exec('{{Opération échouée : Installation Sector Alarm non liée}}',$translationPath);
  }
  log::add('sectoralarm','error',$logMessage);
  ajax::error($message);
}
