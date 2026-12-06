<?php
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/sectoralarmImageStorage.class.php';
require_once dirname(__FILE__) . '/sectoralarmCameraQueue.class.php';
require_once dirname(__FILE__) . '/sectoralarmRemovalContext.class.php';
class sectoralarm extends eqLogic {
  // Previous saved state, used to apply a change of the central-only setting
  // once, without re-enabling peripheral devices on unrelated panel saves.
  private $previousDeviceDiscoveryDisabled = null;
  /**
   * Delete a central and its Jeedom children, optionally preserving its LOCAL
   * photo archive. Core Jeedom remove() calls still use the historical purge.
   * Preservation is scoped to this single synchronous PHP request.
   */
  public function removePanelWithPhotoPolicy($deletePhotos) {
    if ($this->getEqType_name()!=='sectoralarm'
        || $this->getConfiguration('sector_kind','panel')!=='panel'
        || !intval($this->getId())) throw new Exception('Centrale invalide');
    $id=intval($this->getId());
    if (!$deletePhotos) sectoralarmRemovalContext::setPreservePhotos($id);
    try { $this->remove(); }
    finally { sectoralarmRemovalContext::clear($id); }
  }

  /**
   * Private filesystem path of this central's local photo archive.
   * Only expose this path through administrator-only endpoints.
   * Never derive a path from a client-supplied namespace.
   */
  public function getLocalPhotoArchivePath() {
    if ($this->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale requise');
    $namespace=trim(strval($this->getConfiguration('storage_namespace','')));
    if (!preg_match('/^[a-f0-9]{32}$/D',$namespace)) return '';
    return sectoralarmImageStorage::root().'/'.$namespace;
  }

  /** Number of actual local archived photographs for this installation. */
  public function getLocalPhotoArchiveCount() {
    if ($this->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale requise');
    $namespace=trim(strval($this->getConfiguration('storage_namespace','')));
    if (!preg_match('/^[a-f0-9]{32}$/D',$namespace)) return 0;
    return sectoralarmImageStorage::countInstallationImages($namespace);
  }

  /** Generate a private download for this central only (including orphan camera folders). */
  public function buildPanelPhotoExport() {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='panel')
      throw new Exception('Opération réservée à une centrale');
    $namespace=trim(strval($this->getConfiguration('storage_namespace','')));
    if (!preg_match('/^[a-f0-9]{32}$/D',$namespace)) throw new Exception('Archive centrale non initialisée');
    foreach ((array)self::byType('sectoralarm') as $other) {
      if (is_object($other) && intval($other->getId())!==intval($this->getId())
          && $other->getConfiguration('sector_kind','panel')==='panel'
          && strval($other->getConfiguration('storage_namespace',''))===$namespace)
        throw new Exception('Identifiant de stockage partagé entre centrales');
    }
    return sectoralarmImageStorage::buildInstallationPhotoZip($namespace);
  }

  /** Encrypted per-panel PIN, never exposed by AJAX or logs. */
  public function hasStoredPinMode() {
    return $this->getConfiguration('sector_kind','panel')==='panel'
      && strval($this->getConfiguration('no_pin_prompt',0))==='1' && $this->hasSecurePin();
  }
  private static function pinCipherKey($create=false) {
    $stored=strval(config::byKey('stored_pin_key','sectoralarm',''));
    if ($stored==='') {
      if (!$create) throw new Exception('Clé de chiffrement PIN absente : reconfigurez le PIN');
      $stored=base64_encode(random_bytes(32));
      config::save('stored_pin_key',$stored,'sectoralarm');
    }
    $key=base64_decode($stored,true);
    if ($key===false || strlen($key)!==32) throw new Exception('Clé de chiffrement PIN invalide');
    return $key;
  }
  public function storeSecurePin($pin) {
    if ($this->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale requise');
    if (!is_string($pin) || !preg_match('/^[0-9]{4,10}$/D',$pin)) throw new Exception('PIN : 4 à 10 chiffres');
    if (!function_exists('openssl_encrypt')) throw new Exception('Chiffrement OpenSSL indisponible');
    $iv=random_bytes(12);$tag='';
    $cipher=openssl_encrypt($pin,'aes-256-gcm',self::pinCipherKey(true),OPENSSL_RAW_DATA,$iv,$tag,'sectoralarm-pin-v1|'.$this->getId(),16);
    if ($cipher===false || strlen($tag)!==16) throw new Exception('Chiffrement PIN impossible');
    // Store outside eqLogic.configuration: Jeedom may serialize equipment config to the browser.
    config::save('secure_pin_panel_'.intval($this->getId()),'v1:'.base64_encode($iv.$tag.$cipher),'sectoralarm');
    $this->setConfiguration('stored_pin_secret','');
  }
  public function hasSecurePin() {
    if (!$this->getId()) return false;
    return strval(config::byKey('secure_pin_panel_'.intval($this->getId()),'sectoralarm',''))!=='';
  }
  public function clearSecurePin() {
    if ($this->getId()) config::remove('secure_pin_panel_'.intval($this->getId()),'sectoralarm');
    $this->setConfiguration('stored_pin_secret','');
    $this->setConfiguration('no_pin_prompt',0);
  }
  private function decryptSecurePin() {
    if (!$this->hasStoredPinMode()) throw new Exception('Saisie du PIN requise');
    $stored=strval(config::byKey('secure_pin_panel_'.intval($this->getId()),'sectoralarm',''));
    if (substr($stored,0,3)!=='v1:') throw new Exception('PIN enregistré absent : reconfigurez la centrale');
    $raw=base64_decode(substr($stored,3),true);
    if ($raw===false || strlen($raw)<29) throw new Exception('PIN enregistré illisible');
    $pin=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::pinCipherKey(false),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'sectoralarm-pin-v1|'.$this->getId());
    if (!is_string($pin) || !preg_match('/^[0-9]{4,10}$/D',$pin)) throw new Exception('PIN enregistré invalide : reconfigurez la centrale');
    return $pin;
  }
  public function executeStoredPinAction($action) {
    if (!in_array($action,array('arm','partial','disarm'),true)) throw new Exception('Action interdite');
    if (!$this->hasStoredPinMode()) throw new Exception('Commande protégée : utilisez le pavé PIN');
    if (!$this->getIsEnable()) throw new Exception('Centrale désactivée');
    $pin=$this->decryptSecurePin();
    try { return $this->callSector($action,$pin); }
    finally { unset($pin); }
  }
  /**
   * Read-only plugin health snapshot. No Python process or Sector Alarm API calls.
   * Unknown connectivity is never treated as online or offline. The central's
   * IsOnline field must not be propagated to its peripherals.
   */
  public static function healthReport() {
    $panels=array(); $byPanel=array();
    foreach ((array)self::byType('sectoralarm') as $eq) {
      if (!is_object($eq)) continue;
      if ($eq->getConfiguration('sector_kind','panel')==='device') continue;
      $pid=intval($eq->getId());
      $p=self::healthEntry($eq);
      $p['devices']=array();
      $panels[$pid]=$p;
      $byPanel[$pid]=strval($eq->getConfiguration('panel_id',''));
    }
    foreach ((array)self::byType('sectoralarm') as $eq) {
      if (!is_object($eq) || $eq->getConfiguration('sector_kind','panel')!=='device') continue;
      $parentId=intval($eq->getConfiguration('parent_panel',0));
      if (!isset($panels[$parentId])) continue;
      if ($byPanel[$parentId]==='' || $byPanel[$parentId]!==strval($eq->getConfiguration('panel_id',''))) continue;
      $panels[$parentId]['devices'][]=self::healthEntry($eq);
    }
    foreach ($panels as &$panel) {
      usort($panel['devices'],function($a,$b){return strcasecmp($a['name'],$b['name']);});
    }
    unset($panel);
    return array('panels'=>array_values($panels),'source'=>'jeedom_cache');
  }
  private static function healthInfo($eq,$logicalId) {
    $cmd=$eq->getCmd(null,$logicalId);
    if (!is_object($cmd) || $cmd->getType()!=='info') return array('value'=>null,'collected'=>'','value_date'=>'');
    $collected=method_exists($cmd,'getCollectDate') ? strval($cmd->getCollectDate()) : '';
    $valueDate=method_exists($cmd,'getValueDate') ? strval($cmd->getValueDate()) : '';
    try {
      $value=$cmd->execCmd();
    } catch (Throwable $err) { return array('value'=>null,'collected'=>$collected,'value_date'=>$valueDate); }
    if ($value===null || $value==='') return array('value'=>null,'collected'=>$collected,'value_date'=>$valueDate);
    return array('value'=>$value,'collected'=>$collected,'value_date'=>$valueDate);
  }
  private static function resolveHealthOnline($rawOnline,$conn) {
    $online=null;
    // A source conflict ('Inconnu') must not be overridden by an older
    // cached binary value. Conversely, the panel uses only its own IsOnline.
    if ($conn['value']==='En ligne') $online=true;
    elseif ($conn['value']==='Hors ligne') $online=false;
    elseif ($conn['value']==='Inconnu' || strpos(strval($conn['value']),'(estimé)')!==false || strpos(strval($conn['value']),'(probable)')!==false || $conn['value']==='Présent dans l’API (radio non confirmée)' || $conn['value']==='Hors ligne (estimation non confirmée)') $online=null;
    elseif ($rawOnline['value']!==null) {
      if (in_array($rawOnline['value'],array(1,'1',true),true)) $online=true;
      elseif (in_array($rawOnline['value'],array(0,'0',false),true)) $online=false;
    }
    return $online;
  }
  private static function healthEntry($eq) {
    $kind=$eq->getConfiguration('sector_kind','panel');
    $rawOnline=self::healthInfo($eq,'online');
    $conn=self::healthInfo($eq,'connection_status');
    $online=self::resolveHealthOnline($rawOnline,$conn);
    $humidity=self::healthInfo($eq,'humidity');
    $temp=self::healthInfo($eq,'temperature');
    $error=self::healthInfo($eq,'error');
    $state=self::healthInfo($eq,'state');
    // Show the date which actually explains the displayed connection state.
    // For estimated states this is the last independently observed change,
    // never the date of a repeated API poll or a Jeedom command refresh.
    // For explicit radio verdicts Jeedom's value date is the time that
    // verdict last changed in Jeedom (the API does not supply a radio date).
    $connectionDate=''; $connectionDateLabel='';
    $connectionText=strval($conn['value'] ?? '');
    $isEstimated=in_array($connectionText,array(
      'En ligne (estimé)','Potentiellement en ligne (estimé)',
      'Hors ligne (estimation non confirmée)',
      'Données API récentes (estimé)','Données API anciennes (probable)'
    ),true);
    if ($isEstimated) {
      $evidence=(array)$eq->getConfiguration('api_estimate_evidence',array());
      $timestamp=strtotime(strval($evidence['changed_at'] ?? ''));
      if ($timestamp!==false && $timestamp>0 && $timestamp<=time()+60) {
        $connectionDate=date('Y-m-d H:i:s',$timestamp);
        $connectionDateLabel='Dernière variation API observée';
      }
    } elseif ($connectionText==='Présent dans l’API (radio non confirmée)') {
      $timestamp=strtotime(strval($eq->getConfiguration('api_last_observed_at','')));
      if ($timestamp!==false && $timestamp>0 && $timestamp<=time()+60) {
        $connectionDate=date('Y-m-d H:i:s',$timestamp);
        $connectionDateLabel='Dernière présence dans l’API (radio non confirmée)';
      }
    } elseif ($connectionText==='En ligne' || $connectionText==='Hors ligne' ||
              ($connectionText==='' && $online!==null)) {
      $rawDate=($connectionText==='') ? $rawOnline['value_date'] : $conn['value_date'];
      $timestamp=strtotime(strval($rawDate));
      if ($timestamp!==false && $timestamp>0 && $timestamp<=time()+60) {
        $connectionDate=date('Y-m-d H:i:s',$timestamp);
        $connectionDateLabel='Dernier changement de statut dans Jeedom';
      }
    }
    return array(
      'id'=>intval($eq->getId()),'name'=>strval($eq->getName()),
      'type'=>strval($eq->getConfiguration('device_type',$kind)),
      'enabled'=>intval($eq->getIsEnable())===1,
      'online'=>$online,'connection_status'=>$conn['value'],
      'online_collected'=>$conn['collected'] ?: $rawOnline['collected'],
      'connection_date'=>$connectionDate,'connection_date_label'=>$connectionDateLabel,
      'state'=>$state['value'],'error'=>$error['value'],
      'humidity'=>($humidity['value']!==null && is_numeric($humidity['value'])) ? floatval($humidity['value']) : null,
      'temperature'=>($temp['value']!==null && is_numeric($temp['value']) ) ? floatval($temp['value']) : null,
      'api_sources'=>array_keys((array)$eq->getConfiguration('api_source_observations',array()))
    );
  }
  /**
   * Archive an image received from a trusted Sector Alarm API adapter.
   * Only archives bytes after a successful, authenticated TakePicture response.
   * Never accept a panel id, namespace or camera serial from the web client.
   */
  public function archiveCameraImage($binaryImage) {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='device'
        || $this->getConfiguration('device_type','')!=='camera')
      throw new Exception('Archivage réservé aux caméras Sector Alarm');
    $panel=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($panel) || $panel->getConfiguration('sector_kind','panel')!=='panel'
        || $panel->getEqType_name()!=='sectoralarm'
        || strval($panel->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id','')))
      throw new Exception('Association caméra / centrale incohérente');
    $namespace=strval($panel->getConfiguration('storage_namespace',''));
    foreach ((array)self::byType('sectoralarm') as $other) {
      if (!is_object($other) || intval($other->getId())===intval($panel->getId())
          || $other->getConfiguration('sector_kind','panel')!=='panel') continue;
      if ($namespace===strval($other->getConfiguration('storage_namespace','')))
        throw new Exception('Espace image non unique entre les centrales');
    }
    $serial=strval($this->getConfiguration('serial_no',''));
    if ($serial==='') throw new Exception('Numéro de série absent');
    // Avoid combining two camera eqLogics with identical serials on one panel.
    foreach ((array)self::byType('sectoralarm') as $other) {
      if (!is_object($other) || intval($other->getId())===intval($this->getId())
          || $other->getConfiguration('sector_kind','panel')!=='device') continue;
      if (intval($other->getConfiguration('parent_panel',0))===intval($panel->getId())
          && strval($other->getConfiguration('serial_no',''))===$serial)
        throw new Exception('Numéro de série déjà utilisé par un autre périphérique de cette centrale');
    }
    return sectoralarmImageStorage::save($namespace,$serial,$binaryImage);
  }


  /** Return filenames only after validating the persisted camera and its central. */
  public function cameraArchiveList() {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='device'
        || $this->getConfiguration('device_type','')!=='camera') throw new Exception('Périphérique caméra invalide');
    $panel=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm'
        || $panel->getConfiguration('sector_kind','panel')!=='panel'
        || strval($panel->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id','')))
      throw new Exception('Association caméra et centrale invalide');
    $namespace=strval($panel->getConfiguration('storage_namespace',''));
    $serial=strval($this->getConfiguration('serial_no',''));
    return sectoralarmImageStorage::listImages($namespace,$serial);
  }

  /** Validated photo namespace/serial from this equipment, with uniqueness checks. */
  public function validatedCameraPhotoScope() {
    if ($this->getEqType_name()!=='sectoralarm'
        || $this->getConfiguration('sector_kind','panel')!=='device'
        || $this->getConfiguration('device_type','')!=='camera') throw new Exception('Caméra invalide');
    $parent=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($parent) || $parent->getEqType_name()!=='sectoralarm'
        || $parent->getConfiguration('sector_kind','panel')!=='panel'
        || strval($parent->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id','')))
      throw new Exception('Association caméra / centrale invalide');
    $namespace=strval($parent->getConfiguration('storage_namespace',''));
    $serial=strval($this->getConfiguration('serial_no',''));
    foreach ((array)self::byType('sectoralarm') as $other) {
      if (!is_object($other) || intval($other->getId())===intval($this->getId())) continue;
      if ($other->getConfiguration('sector_kind','panel')==='panel'
          && intval($other->getId())!==intval($parent->getId())
          && strval($other->getConfiguration('storage_namespace',''))===$namespace)
        throw new Exception('Namespace partagé entre centrales');
      if ($other->getConfiguration('sector_kind','panel')==='device'
          && intval($other->getConfiguration('parent_panel',0))===intval($parent->getId())
          && strval($other->getConfiguration('serial_no',''))===$serial)
        throw new Exception('Numéro de série caméra ambigu');
    }
    return array($namespace,$serial);
  }
  /** Export only this camera's local photos, using exactly the same safety scope as deletion. */
  public function buildCameraPhotoExport() {
    list($namespace,$serial)=$this->validatedCameraPhotoScope();
    return sectoralarmImageStorage::buildCameraPhotoZip($namespace,$serial);
  }

  /** Archive-only deletion; never removes Jeedom equipment or photos from Sector Alarm. */
  public function deleteCameraPhotos($filename=null) {
    list($namespace,$serial)=$this->validatedCameraPhotoScope();
    $deleted=sectoralarmImageStorage::deleteImages($namespace,$serial,$filename);
    $this->restoreCameraArchiveState();
    log::add('sectoralarm','info','[CAMERA] Suppression locale caméra Jeedom '.$this->getId()
      .' : '.$deleted.' photo(s)'.($filename===null?' (archive entière)':' (photo unique)'));
    return array('deleted'=>$deleted,'remaining'=>count(sectoralarmImageStorage::listImages($namespace,$serial)));
  }
  /** Clear all local camera archives attached to this panel, including orphan serial folders. */
  public function deleteAllPanelCameraPhotos() {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='panel')
      throw new Exception('Opération réservée à une centrale');
    $namespace=strval($this->getConfiguration('storage_namespace',''));
    foreach ((array)self::byType('sectoralarm') as $other) {
      if (is_object($other) && intval($other->getId())!==intval($this->getId())
          && $other->getConfiguration('sector_kind','panel')==='panel'
          && strval($other->getConfiguration('storage_namespace',''))===$namespace)
        throw new Exception('Namespace partagé entre centrales');
    }
    $deleted=sectoralarmImageStorage::deleteInstallationImages($namespace);
    foreach ((array)self::byType('sectoralarm') as $camera) {
      if (!is_object($camera) || $camera->getConfiguration('sector_kind','panel')!=='device'
          || $camera->getConfiguration('device_type','')!=='camera'
          || intval($camera->getConfiguration('parent_panel',0))!==intval($this->getId())) continue;
      $camera->restoreCameraArchiveState();
    }
    log::add('sectoralarm','info','[CAMERA] Nettoyage global local centrale Jeedom '.$this->getId().' : '.$deleted.' photo(s)');
    return array('deleted'=>$deleted);
  }

  /**
   * Reconnect an existing private photo archive to a newly discovered camera.
   * Archive identity is the PANEL'S stable storage namespace + the real SerialNo,
   * never the transient Jeedom eqLogic ID or the human-readable device name.
   * Safe to call repeatedly after discovery, refresh, and plugin upgrades.
   * Does not move/delete files and never contacts the remote API.
   */
  public function restoreCameraArchiveState() {
    if ($this->getEqType_name()!=='sectoralarm'
        || $this->getConfiguration('sector_kind','panel')!=='device'
        || $this->getConfiguration('device_type','')!=='camera') return false;
    $panel=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm'
        || $panel->getConfiguration('sector_kind','panel')!=='panel'
        || strval($panel->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id','')))
      return false; // An incomplete discovery cannot attach an unrelated archive.
    $serial=trim(strval($this->getConfiguration('serial_no','')));
    $namespace=strval($panel->getConfiguration('storage_namespace',''));
    if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$serial)
        || !preg_match('/^[a-f0-9]{32}$/D',$namespace)) return false;
    // A shared namespace or duplicate hardware serial is ambiguous: refuse to bind.
    foreach ((array)self::byType('sectoralarm') as $other) {
      if (!is_object($other) || intval($other->getId())===intval($this->getId())) continue;
      if ($other->getConfiguration('sector_kind','panel')==='panel'
          && intval($other->getId())!==intval($panel->getId())
          && strval($other->getConfiguration('storage_namespace',''))===$namespace) return false;
      if ($other->getConfiguration('sector_kind','panel')==='device'
          && intval($other->getConfiguration('parent_panel',0))===intval($panel->getId())
          && strval($other->getConfiguration('serial_no',''))===$serial) return false;
    }
    // May also return [] for an archive folder not yet created.
    $images=sectoralarmImageStorage::listImages($namespace,$serial);
    $count=count($images);
    $latest=$count ? $images[0] : '';
    // The UTC timestamp is taken from the actual archived filename, NOT from
    // the rediscovery date. The filename is validated by the storage class.
    $captureDate='';
    if ($latest!=='' && preg_match('/^(\d{8})_(\d{6})_/', $latest,$match)) {
      $utc=DateTimeImmutable::createFromFormat('!Ymd_His',$match[1].'_'.$match[2],new DateTimeZone('UTC'));
      if ($utc!==false) $captureDate=$utc->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }
    $values=array('camera_image_count'=>$count,
                  'camera_image_file'=>$latest!=='' ? 'cameras/'.$serial.'/'.$latest : '',
                  'camera_image_date'=>$captureDate);
    $changed=false;
    foreach ($values as $logicalId=>$value) {
      $cmd=$this->getCmd(null,$logicalId);
      if (!is_object($cmd) || $cmd->getType()!=='info') continue;
      $previous=$cmd->execCmd();
      if ((string)$previous===(string)$value) continue;
      $this->checkAndUpdateCmd($logicalId,$value);
      $changed=true;
    }
    if ($changed && $count>0) log::add('sectoralarm','info',
      'Archive photo réassociée à la caméra Jeedom '.$this->getId().' : '.$count.' image(s) retrouvée(s)');
    return $count>0;
  }

  /** Manual, camera-only retrieval; panel/serial taken exclusively from saved Jeedom equipment. */
  public function retrieveCameraImage() {
    if ($this->getConfiguration('sector_kind','panel')!=='device'
        || $this->getConfiguration('device_type','')!=='camera')
      throw new Exception('Cette commande est réservée aux caméras');
    $serial=strval($this->getConfiguration('serial_no',''));
    if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$serial)) throw new Exception('Numéro de série caméra absent ou invalide');
    $parent=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($parent) || $parent->getEqType_name()!=='sectoralarm'
        || $parent->getConfiguration('sector_kind','panel')!=='panel'
        || strval($parent->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id','')))
      throw new Exception('Caméra non associée à la centrale attendue');
    $this->checkAndUpdateCmd('camera_image_status','Demande photo en cours');
    try {
      $data=$this->callSector('camera_image');
      if (!empty($data['capture_skipped'])) return $data;
      $diagnostic=self::validatedCameraDiagnostic($data['diagnostic'] ?? null);
      if ($diagnostic) {
        log::add('sectoralarm','info','[CAMERA] CAMERA-CAPTURE équipement Jeedom '.$this->getId().' : '.json_encode($diagnostic,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
      }
      if (!isset($data['image_base64']) && !empty($data['capture_accepted'])) {
        $this->checkAndUpdateCmd('camera_image_status','Demande acceptée : image absente de la réponse');
        return array('capture_accepted'=>true,'image_received'=>false);
      }
      $encoded=$data['image_base64'] ?? null;
      if (!is_string($encoded) || strlen($encoded)>7*1024*1024)
        throw new Exception('Contenu image absent ou trop volumineux');
      $binary=base64_decode($encoded,true);
      unset($encoded,$data);
      if (!is_string($binary)) throw new Exception('Encodage image invalide');
      $saved=$this->archiveCameraImage($binary);
      unset($binary);
      $this->checkAndUpdateCmd('camera_image_file',$saved['relative_path']);
      $this->checkAndUpdateCmd('camera_image_date',date('Y-m-d H:i:s'));
      $this->checkAndUpdateCmd('camera_image_count',$saved['count']);
      $this->checkAndUpdateCmd('camera_image_status',!empty($saved['duplicate'])?'Image déjà archivée':'Image enregistrée');
      log::add('sectoralarm','info','[CAMERA] Image caméra Jeedom '.$this->getId().': '.(!empty($saved['duplicate'])?'doublon':'stockée').', total='.$saved['count']);
      return $saved;
    } catch (Throwable $e) {
      $this->checkAndUpdateCmd('camera_image_status','Erreur : '.substr($e->getMessage(),0,120));
      log::add('sectoralarm','warning','[CAMERA] Récupération caméra Jeedom '.$this->getId().' : '.$e->getMessage());
      throw $e;
    }
  }

  /** Reuse the cached Jeedom connectivity verdict; never probe the API here. */
  private function cameraCaptureSkipReason() {
    if (!$this->getIsEnable()) return 'Caméra désactivée';
     $online=self::healthInfo($this,'online'); $conn=self::healthInfo($this,'connection_status');
    log::add('sectoralarm','debug','[CAMERA] Connectivité caméra '.$this->getId().' : '.json_encode(array('online'=>$online,'connection_status'=>$conn),JSON_UNESCAPED_UNICODE));
    if (self::resolveHealthOnline($online,$conn)===false)
      return 'Caméra hors ligne';
    return '';
  }
  private function reportCameraCaptureSkipped($reason) {
    $this->checkAndUpdateCmd('camera_image_status','Capture ignorée : '.$reason);
    log::add('sectoralarm','info','[CAMERA] CAMERA-QUEUE demande ignorée caméra '.$this->getId().' : '.$reason);
  }

  /** Queue one photo request; returns promptly even when another camera is busy. */
  public function queueCameraImage() {
    log::add('sectoralarm','debug','[CAMERA] Demande reçue caméra '.$this->getId().' centrale '.intval($this->getConfiguration('parent_panel',0)));
    if ($this->getConfiguration('sector_kind','panel')!=='device' || $this->getConfiguration('device_type','')!=='camera')
      throw new Exception('Commande réservée aux caméras');
    $panel=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm' || $panel->getConfiguration('sector_kind','panel')!=='panel'
        || strval($panel->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id','')))
      throw new Exception('Centrale associée invalide');
    $namespace=$panel->cameraQueueNamespace();
    if ($namespace==='') { $this->reportCameraCaptureSkipped('Espace de file non initialisé'); throw new Exception('Espace de file non initialisé'); }
    if (!$panel->getIsEnable() || intval($panel->getConfiguration('sector_auth_validated',0))!==1) {
      $this->reportCameraCaptureSkipped('Centrale désactivée ou connexion non validée');
      throw new Exception('Centrale désactivée ou connexion non validée');
    }
    $reason=$this->cameraCaptureSkipReason();
    if ($reason!=='') {
      $this->reportCameraCaptureSkipped($reason);
      return array('status'=>'skipped','reason'=>$reason);
    }
    $priority=sectoralarmCameraQueue::lock($namespace,'priority');
    if (!$priority) { $this->reportCameraCaptureSkipped('Commande alarme prioritaire'); return array('status'=>'skipped','reason'=>'Commande alarme prioritaire'); }
    try {
      if (self::healthInfo($panel,'state')['value']!=='armée') {
        $this->reportCameraCaptureSkipped('Activation totale requise');
        return array('status'=>'skipped','reason'=>'Activation totale requise');
      }
      $result=sectoralarmCameraQueue::enqueue($namespace,intval($this->getId()));
    } finally { sectoralarmCameraQueue::unlock($priority); }
    if ($result['status']==='full') {
      log::add('sectoralarm','info','[CAMERA] Demande refusée caméra '.$this->getId().' : file pleine');
      $this->checkAndUpdateCmd('camera_image_status','File photo pleine (5 demandes)');
      throw new Exception('File de prises de photo pleine : cinq demandes maximum par centrale');
    }
    if ($result['status']==='duplicate') {
      log::add('sectoralarm','info','[CAMERA] CAMERA-QUEUE demande déjà présente équipement '.$this->getId());
      self::startCameraWorker($panel->getId());
      return $result;
    }
    $this->checkAndUpdateCmd('camera_image_status','En attente (position '.$result['position'].')');
    log::add('sectoralarm','info','[CAMERA] CAMERA-QUEUE ajout caméra '.$this->getId().' position='.$result['position'].' total='.$result['count']);
    self::startCameraWorker($panel->getId());
    return $result;
  }

  /** Kick a short-lived CLI worker; the minute cron is the recovery path. */
  private static function startCameraWorker($panelId) {
    $script=dirname(__FILE__).'/../php/camera_worker.php';
    try {
      if (!function_exists('exec')) throw new Exception('exec indisponible');
      exec('php '.escapeshellarg($script).' '.intval($panelId).' > /dev/null 2>&1 < /dev/null &');
    } catch (Throwable $e) {
      log::add('sectoralarm','warning','[CAMERA] Démarrage immédiat indisponible ; reprise par cron');
    }
  }
  /** Native Jeedom startup hook: never replay old photo requests. */
  public static function start() {
    foreach (self::byType('sectoralarm') as $panel) {
      if ($panel->getConfiguration('sector_kind','panel')!=='panel') continue;
      try {
        $namespace=$panel->cameraQueueNamespace();
        if ($namespace==='') continue;
        $panel->cancelCameraRequests($namespace,'Redémarrage Jeedom');
        log::add('sectoralarm','info','[CAMERA] File annulée au démarrage Jeedom, centrale '.$panel->getId());
        if ($panel->getIsEnable() && intval($panel->getConfiguration('sector_auth_validated',0))===1) self::startCameraWorker($panel->getId());
      } catch (Throwable $e) { log::add('sectoralarm','error','[CAMERA] Initialisation file : '.$e->getMessage()); }
    }
  }
  /** The existing per-installation directory is exclusive to one Jeedom panel ID. */
  public function cameraQueueNamespace() {
    if ($this->getConfiguration('sector_kind','panel')!=='panel') throw new Exception('Centrale requise');
    $namespace=strval($this->getConfiguration('storage_namespace',''));
    if (!preg_match('/^[a-f0-9]{32}$/D',$namespace)) return '';
    foreach (self::byType('sectoralarm') as $other) {
      if (intval($other->getId())!==intval($this->getId()) && $other->getConfiguration('sector_kind','panel')==='panel' && strval($other->getConfiguration('storage_namespace',''))===$namespace)
        throw new Exception('File photo : espace partagé entre centrales, traitement refusé');
    }
    return $namespace;
  }
  public static function cron() {
    foreach (self::byType('sectoralarm',true) as $panel) {
      if ($panel->getConfiguration('sector_kind','panel')!=='panel') continue;
      if (intval($panel->getConfiguration('sector_auth_validated',0))!==1) continue;
      try {
        $namespace=$panel->cameraQueueNamespace();
        if ($namespace==='') continue;
        $q=sectoralarmCameraQueue::positions($namespace);
        if ($q['active'] || $q['pending'] || $q['resume']) self::startCameraWorker($panel->getId());
      } catch (Throwable $e) { log::add('sectoralarm','error','[CAMERA] File : '.$e->getMessage()); }
    }
  }
  public static function runCameraWorker($panelId) {
    $panel=self::byId(intval($panelId));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm' || !$panel->getIsEnable()
        || $panel->getConfiguration('sector_kind','panel')!=='panel'
        || intval($panel->getConfiguration('sector_auth_validated',0))!==1) return;
    $namespace=$panel->cameraQueueNamespace();
    sectoralarmCameraQueue::withWorker($namespace,function() use($namespace,$panel) {
      $recovery=sectoralarmCameraQueue::lock($namespace,'api');
      if (!$recovery) return;
      try { sectoralarmCameraQueue::recover($namespace); } finally { sectoralarmCameraQueue::unlock($recovery); }
      while (true) {
        $positions=sectoralarmCameraQueue::positions($namespace);
        if (sectoralarmCameraQueue::priorityBusy($namespace)) return;
        $delay=$positions['not_before']-time();
        if ($delay>0) { sleep(min($delay,2)); continue; }
        if (!$positions['pending']) {
          if ($positions['resume']) {
            try { $result=$panel->refreshSector(); if (empty($result['deferred'])) sectoralarmCameraQueue::resumed($namespace); }
            catch (Throwable $e) { log::add('sectoralarm','warning','[CAMERA] Reprise API : '.$e->getMessage()); }
          }
          return;
        }
        $api=sectoralarmCameraQueue::lock($namespace,'api');
        if (!$api) { sleep(1); continue; }
        // Serialize reservation against an arriving priority alarm command.
        $priority=sectoralarmCameraQueue::lock($namespace,'priority');
        if (!$priority) { sectoralarmCameraQueue::unlock($api); return; }
        try { $job=sectoralarmCameraQueue::reserve($namespace); } finally { sectoralarmCameraQueue::unlock($priority); }
        if (!is_array($job)) { sectoralarmCameraQueue::unlock($api); continue; }
        $camera=null; $status='error'; $message='';
        try {
          $camera=self::byId(intval($job['eq_id']));
          if (!is_object($camera) || $camera->getEqType_name()!=='sectoralarm'
              || $camera->getConfiguration('sector_kind','panel')!=='device'
              || $camera->getConfiguration('device_type','')!=='camera'
              || intval($camera->getConfiguration('parent_panel',0))!==intval($panel->getId())
              || strval($camera->getConfiguration('panel_id',''))!==strval($panel->getConfiguration('panel_id','')))
            throw new Exception('Caméra de la file non valide');
          $reason=$camera->cameraCaptureSkipReason();
          if (self::healthInfo($panel,'state')['value']!=='armée') { $reason='Activation totale requise'; }
          if ($reason!=='') {
            $status='skipped'; $message=$reason;
            $camera->reportCameraCaptureSkipped($reason);
            if ($reason==='Activation totale requise') $panel->cancelCameraRequests($namespace,$reason);
          } else {
            if (!empty(sectoralarmCameraQueue::positions($namespace)['active']['cancelled'])) { $status='cancelled'; $message='Commande alarme prioritaire'; continue; }
            $camera->checkAndUpdateCmd('camera_image_status','Capture en cours');
            log::add('sectoralarm','info','[CAMERA] CAMERA-QUEUE capture caméra '.$camera->getId());
            // Supervise the entire capture in a separate process group, including Python.
            $remaining=sectoralarmCameraQueue::JOB_TIMEOUT_SECONDS-(time()-intval($job['started']));
            if ($remaining<=1) throw new Exception('Timeout capture : '.sectoralarmCameraQueue::JOB_TIMEOUT_SECONDS.' secondes maximum', 124);
            $script=dirname(__FILE__).'/../php/camera_worker.php';
            log::add('sectoralarm','info','[CAMERA] Job '.$job['id'].' attente='.($job['started']-$job['created']).'s');
            $result=self::superviseCamera($namespace,$job,$script,$panel->getId(),$camera->getId(),$remaining,$api);
            $status=$result['status']; $message=$result['message'];
            if ($status==='cancelled') $camera->checkAndUpdateCmd('camera_image_status','Capture annulée');
            elseif ($status==='skipped') {
              $camera->reportCameraCaptureSkipped($message);
              if ($result['reason']==='arming_required') $panel->cancelCameraRequests($namespace,$message);
            } elseif (in_array($status,array('error','timeout'),true)) throw new Exception($message,$status==='timeout'?124:0);
          }
        } catch (Throwable $error) {
          $message=$error->getMessage();
          if (in_array($error->getCode(),array(124,125),true)) $status='timeout';
          if (!empty(sectoralarmCameraQueue::positions($namespace)['active']['cancelled'])) { $status='cancelled'; $message='Commande alarme prioritaire'; }
          if (is_object($camera)) $camera->checkAndUpdateCmd('camera_image_status',($status==='cancelled'?'Capture annulée : ':'Erreur : ').mb_substr($message,0,120));
          log::add('sectoralarm',$status==='cancelled'?'info':'error','[CAMERA] CAMERA-QUEUE '.$status.' caméra '.intval($job['eq_id']).' : '.$message);
        } finally {
          try { sectoralarmCameraQueue::complete($namespace,$job['id'],$status,$message); } finally { sectoralarmCameraQueue::unlock($api); }
          log::add('sectoralarm','info','[CAMERA] Job '.$job['id'].' '.$status.' exécution='.(time()-$job['started']).'s : '.$message);
        }
        $positions=sectoralarmCameraQueue::positions($namespace);
        foreach ($positions['pending'] as $i=>$pending) {
          $waiting=self::byId(intval($pending['eq_id']));
          if (is_object($waiting)) $waiting->checkAndUpdateCmd('camera_image_status','En attente (position '.($i+1).')');
        }
      }
    });
  }

  private function cancelCameraRequests($namespace,$reason) {
    foreach (sectoralarmCameraQueue::cancel($namespace,$reason) as $job) {
      $camera=self::byId(intval($job['eq_id']));
      if (is_object($camera) && intval($camera->getConfiguration('parent_panel',0))===intval($this->getId()))
        $camera->checkAndUpdateCmd('camera_image_status','Capture annulée : '.$reason);
    }
    log::add('sectoralarm','info','[CAMERA] File annulée : '.$reason);
  }
  private static function superviseCamera($namespace,$job,$script,$panelId,$cameraId,$remaining,$api) {
    if (!empty(sectoralarmCameraQueue::positions($namespace)['active']['cancelled'])) return array('status'=>'cancelled','message'=>'Commande alarme prioritaire');
    $proc=proc_open(array('timeout','--signal=TERM','--kill-after=1s',strval(max(1,$remaining-1)).'s','php',$script,strval($panelId),strval($cameraId),strval($job['started']+sectoralarmCameraQueue::JOB_TIMEOUT_SECONDS)),array(3=>$api,0=>array('file','/dev/null','r'),1=>array('pipe','w'),2=>array('file','/dev/null','w')),$pipes);
    if (!is_resource($proc)) throw new Exception('Worker photo indisponible');
    stream_set_blocking($pipes[1],false); $out=''; $cancelled=false; $exit=-1;
    $outputLimit=2048;
    try {
      do {
        $state=proc_get_status($proc);
        // Keep one extra byte to detect overflow, then drain without retaining output.
        $chunk=stream_get_contents($pipes[1],$out===null?8192:$outputLimit+1-strlen($out));
        if ($out!==null) {
          $out.=$chunk;
          if (strlen($out)>$outputLimit) $out=null;
        }
        if (!$state['running']) { $exit=$state['exitcode']; break; }
        $q=sectoralarmCameraQueue::positions($namespace);
        if (!$cancelled && !empty($q['active']['cancelled'])) {
          $cancelled=true; proc_terminate($proc,15);
        }
        usleep(100000);
      } while (true);
    } finally { fclose($pipes[1]); proc_close($proc); }
    if ($cancelled) return array('status'=>'cancelled','message'=>'Commande alarme prioritaire');
    if (in_array($exit,array(124,137),true)) return array('status'=>'timeout','message'=>'Timeout global : '.sectoralarmCameraQueue::JOB_TIMEOUT_SECONDS.' secondes maximum');
    if ($out===null) return array('status'=>'error','message'=>'Réponse worker trop volumineuse');
    $result=json_decode($out,true);
    $status=$result['status'] ?? null;
    $reason=$result['reason'] ?? null;
    $message=$result['message'] ?? null;
    $allowed=array(
      0=>array('success','accepted','skipped','cancelled'),
      1=>array('error','timeout'),
    );
    if (!in_array($status,$allowed[$exit] ?? array(),true) || !is_string($message)
        || ($status==='skipped' ? $reason!=='arming_required' : $reason!==null)) {
      return array('status'=>'error','message'=>'Réponse worker invalide (code '.$exit.')');
    }
    $message=preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u',' ',$message);
    return array('status'=>$status,'message'=>$message,'reason'=>$reason);
  }

  public static function cron5() {
    log::add('sectoralarm','debug','Début synchronisation cron5');
    foreach (self::byType('sectoralarm', true) as $eq) {
      if ($eq->getConfiguration('sector_kind','panel') !== 'panel') continue;
      if (!$eq->getConfiguration('panel_id','')) continue;
      if (intval($eq->getConfiguration('sector_auth_validated',0))!==1) continue;
      try {
        $refresh=$eq->refreshSector();
        if (!empty($refresh['deferred'])) continue;
        if (intval($eq->getConfiguration('api_estimate_failures',0))!==0) {
          $eq->setConfiguration('api_estimate_failures',0);
          $eq->save();
        }
      } catch (Exception $e) {
        $eq->setConfiguration('api_estimate_failures',min(3,intval($eq->getConfiguration('api_estimate_failures',0))+1));
        $eq->save();
        if (intval($eq->getConfiguration('api_estimate_failures',0))>=3) self::blockPanelEstimatedConnections($eq);
        log::add('sectoralarm','error','Actualisation échouée pour équipement '.$eq->getId().' : '.$e->getMessage());
      }
    }
    // A missing API update ages the collected data, without claiming radio offline.
    self::refreshAllEstimatedConnections();
  }
  public static function cron30() {
    foreach (self::byType('sectoralarm', true) as $panel) {
      if ($panel->getConfiguration('sector_kind','panel') !== 'panel' || !$panel->getConfiguration('panel_id','')) continue;
      if (intval($panel->getConfiguration('sector_auth_validated',0))!==1) continue;
      // In panel-only mode, periodic discovery has no work to perform.
      if (strval($panel->getConfiguration('disable_device_discovery',0))==='1') continue;
      try { self::discoverSector($panel->getId()); }
      catch (Throwable $e) {
        $panel->setConfiguration('api_estimate_failures',min(3,intval($panel->getConfiguration('api_estimate_failures',0))+1));
        $panel->save();
        if (intval($panel->getConfiguration('api_estimate_failures',0))>=3) self::blockPanelEstimatedConnections($panel);
        self::refreshAllEstimatedConnections();
        log::add('sectoralarm','warning','Synchronisation centrale '.$panel->getId().' : '.$e->getMessage());
      }
    }
  }
  // A deleted command stays absent during discovery/refresh. The explicit
  // non-destructive repair reauthorizes supported commands for this device.
  private function isDeviceCommandSuppressed($logicalId) {
    if ($this->getConfiguration('sector_kind','panel')!=='device') return false;
    return in_array(strval($logicalId),array_map('strval',(array)$this->getConfiguration('suppressed_command_ids',array())),true);
  }
  public function removeDeviceCommand($commandId) {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='device')
      throw new Exception('Suppression réservée aux commandes des périphériques');
    $cmd=cmd::byId(intval($commandId));
    if (!is_object($cmd) || intval($cmd->getEqLogic_id())!==intval($this->getId()))
      throw new Exception('Commande introuvable ou étrangère au périphérique');
    $logicalId=strval($cmd->getLogicalId());
    if ($logicalId==='') throw new Exception('Identifiant logique de commande manquant');
    $suppressed=array_map('strval',(array)$this->getConfiguration('suppressed_command_ids',array()));
    if (!in_array($logicalId,$suppressed,true)) $suppressed[]=$logicalId;
    // Persist suppression before deletion; postSave sees the command still
    // present and will not recreate it. Future refresh/discovery respects it.
    $this->setConfiguration('suppressed_command_ids',array_values($suppressed));
    $this->save();
    if ($cmd->getType()==='info') history::removes($cmd->getId());
    $cmd->remove();
    log::add('sectoralarm','info','Commande supprimée du périphérique '.$this->getId().' : '.$logicalId);
    return array('deleted'=>true,'cmd_id'=>intval($commandId));
  }
  /** Expected commands are identified by stable logical IDs. */
  private static function panelCommandDefinitions() {
    return array(
      'arm'=>array('Armement total','action','other'),
      'partial'=>array('Armement partiel','action','other'),
      'disarm'=>array('Désarmement','action','other'),
      'state'=>array('Etat','info','string'),
      'online'=>array('En ligne','info','binary'),
      'error'=>array('Erreur','info','string'),
      'refresh'=>array('Rafraîchir','action','other')
    );
  }
  /** A deleted central command stays absent until explicit repair. */
  public function removePanelCommand($commandId) {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='panel')
      throw new Exception('Suppression réservée aux commandes de la centrale');
    $cmd=cmd::byId(intval($commandId));
    if (!is_object($cmd) || intval($cmd->getEqLogic_id())!==intval($this->getId()))
      throw new Exception('Commande étrangère à cette centrale');
    $logicalId=strval($cmd->getLogicalId());
    if ($logicalId==='') throw new Exception('Identifiant logique manquant');
    $suppressed=array_map('strval',(array)$this->getConfiguration('suppressed_panel_command_ids',array()));
    if (!in_array($logicalId,$suppressed,true)) $suppressed[]=$logicalId;
    // Save exclusion before removing command: postSave must not recreate it.
    $this->setConfiguration('suppressed_panel_command_ids',array_values($suppressed));
    $this->save();
    if ($cmd->getType()==='info') history::removes($cmd->getId());
    $cmd->remove();
    log::add('sectoralarm','info','Commande supprimée de la centrale '.$this->getId().' : '.$logicalId);
    return array('deleted'=>true,'cmd_id'=>intval($commandId));
  }
  /**
   * Read persisted Jeedom commands by their logical ID. The repair procedure
   * deliberately does not rely on eqLogic::postSave() or an in-memory cmd list.
   */
  private function persistedPanelCommands() {
    $byLogicalId=array();
    foreach ((array)cmd::byEqLogicId($this->getId()) as $cmd) {
      if (!is_object($cmd) || intval($cmd->getEqLogic_id())!==intval($this->getId())) continue;
      $logicalId=strval($cmd->getLogicalId());
      if ($logicalId!=='' && !isset($byLogicalId[$logicalId])) $byLogicalId[$logicalId]=$cmd;
    }
    return $byLogicalId;
  }
  /**
   * Explicit, non-destructive repair of central commands. Missing commands
   * are created directly instead of depending on a subsequent postSave hook.
   * Existing IDs, histories, names, icons and display options are preserved.
   */
  public function repairPanelCommands() {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='panel')
      throw new Exception('Réparation réservée à une centrale Sector Alarm');
    $definitions=self::panelCommandDefinitions();
    $existing=$this->persistedPanelCommands();
    $created=0; $corrected=0; $unchanged=0;
    $createdLogicalIds=array();
    $defaultOrder=0;
    foreach ($definitions as $logicalId=>$spec) {
      $defaultOrder++;
      if (!isset($existing[$logicalId])) {
        // Always create missing definitions explicitly. A call to
        // eqLogic::save() does not necessarily invoke postSave on Jeedom 4.6.
        $cmd=new sectoralarmCmd();
        $cmd->setEqLogic_id($this->getId());
        $cmd->setLogicalId($logicalId);
        $cmd->setName($spec[0]);
        $cmd->setType($spec[1]);
        $cmd->setSubType($spec[2]);
        $cmd->setOrder($defaultOrder); // Only newly created commands get the default order.
        if (in_array($logicalId,array('arm','partial','disarm'),true)) {
          $cmd->setTemplate('dashboard','sectoralarm::pin');
          $cmd->setTemplate('mobile','sectoralarm::pin');
        }
        $cmd->save();
        $created++;
        $createdLogicalIds[]=$logicalId;
        continue;
      }
      $cmd=$existing[$logicalId];
      $changed=false;
      if ($cmd->getType()!==$spec[1]) { $cmd->setType($spec[1]); $changed=true; }
      if ($cmd->getSubType()!==$spec[2]) { $cmd->setSubType($spec[2]); $changed=true; }
      if (in_array($logicalId,array('arm','partial','disarm'),true)) {
        if ($cmd->getTemplate('dashboard')!=='sectoralarm::pin') {
          $cmd->setTemplate('dashboard','sectoralarm::pin'); $changed=true;
        }
        if ($cmd->getTemplate('mobile')!=='sectoralarm::pin') {
          $cmd->setTemplate('mobile','sectoralarm::pin'); $changed=true;
        }
      }
      if ($changed) { $cmd->save(); $corrected++; }
      else $unchanged++;
    }
    // Explicit repair reauthorizes the standard central commands only. Keep
    // exclusions for any custom commands previously deleted by the user.
    $suppressed=array_map('strval',(array)$this->getConfiguration('suppressed_panel_command_ids',array()));
    // Explicit repair reauthorizes temperature commands, but creation waits
    // for a proven reading if the old capability was never validated.
    $remaining=array_values(array_diff($suppressed,array_keys($definitions),self::temperatureCommandIds()));
    if ($remaining!==$suppressed) {
      $this->setConfiguration('suppressed_panel_command_ids',$remaining);
      $this->save();
    }
    // Verify persistence, not just PHP objects. An unsuccessful repair must
    // never report success with commands still missing.
    $persisted=$this->persistedPanelCommands();
    $missing=array();
    foreach (array_keys($definitions) as $logicalId) {
      if (!isset($persisted[$logicalId])) $missing[]=$logicalId;
    }
    if (count($missing)>0) {
      log::add('sectoralarm','error','Réparation incomplète de la centrale '.$this->getId().' : '.implode(',',$missing));
      throw new Exception('Réparation incomplète : '.implode(', ',$missing));
    }
    log::add('sectoralarm','info','Réparation des commandes de la centrale '.$this->getId().' : '.$created.' créées, '.$corrected.' corrigées');
    return array('created'=>$created,'corrected'=>$corrected,'unchanged'=>$unchanged,'created_logical_ids'=>$createdLogicalIds);
  }
  /**
   * Persistent namespace for files owned by ONE Jeedom alarm installation.
   * It is unrelated to a room/object_id, and must not change when a device is
   * moved, renamed or recreated. No files are created by this hook.
   */
  public static function applyEstimateSettings($eq,$values) {
    foreach ($values as $value) {
      if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D',strval($value))) throw new Exception('Les seuils doivent être des nombres entiers.');
    }
    list($recent,$unknown,$recovery)=array_map('intval',$values);
    if ($recent<15 || $recent>360 || $unknown<30 || $unknown>1440 || $unknown<$recent+15 || $recovery<1 || $recovery>3) throw new Exception('Seuils invalides : récent 15–360 min, inconnu 30–1440 min et écart minimal 15 min, retour 1–3 collectes.');
    $eq->setConfiguration('estimate_recent_minutes',$recent);
    $eq->setConfiguration('estimate_unknown_minutes',$unknown);
    $eq->setConfiguration('estimate_recovery_count',$recovery);
  }

  public function preSave() {
    if ($this->getConfiguration('sector_kind','panel')==='panel') {
      // Get the previous value from the persisted Jeedom equipment, not this
      // (already edited) instance. This also covers native advanced saves.
      $this->previousDeviceDiscoveryDisabled = null;
      if (intval($this->getId())>0) {
        $saved = DB::Prepare(
          'SELECT `configuration` FROM `eqLogic` WHERE `id` = :id LIMIT 1',
          array('id'=>intval($this->getId())), DB::FETCH_TYPE_ROW
        );
        if (is_array($saved) && isset($saved['configuration'])) {
          $savedConfig = json_decode(strval($saved['configuration']), true);
          if (is_array($savedConfig)) {
            $this->previousDeviceDiscoveryDisabled = strval($savedConfig['disable_device_discovery'] ?? 0)==='1';
          }
        }
      }
      // Same rule as Jeedom's equipment editor: an object/room cannot contain
      // two eqLogics with exactly the same name, regardless of plugin type.
      // Check in the lifecycle too, not only in our AJAX UI, so alternate
      // save paths cannot silently create a duplicate. NULL is a real room
      // value (equipment without parent); <=> is MySQL's NULL-safe equality.
      $name=trim(strval($this->getName()));
      if ($name==='') throw new Exception('Le nom de la centrale est obligatoire.');
      $objectId=$this->getObject_id();
      $objectId=($objectId===null || $objectId==='' || intval($objectId)===0) ? null : intval($objectId);
      $existing=DB::Prepare(
        'SELECT `id` FROM `eqLogic` WHERE `name` = :name AND `object_id` <=> :object_id AND `id` <> :current_id LIMIT 1',
        array('name'=>$name,'object_id'=>$objectId,'current_id'=>intval($this->getId())),
        DB::FETCH_TYPE_ROW
      );
      if (is_array($existing)) {
        throw new Exception('Un autre équipement Jeedom porte déjà le nom « '.$name.' » dans cet objet. Choisissez un autre nom ou un autre objet parent.');
      }
      // Sector Alarm additionally requires a unique name for each central
      // across ALL Jeedom objects. Peripheral names do not participate.
      // Keep this check in preSave() so it also covers non-UI saves.
      foreach ((array)eqLogic::byType('sectoralarm') as $other) {
        if (!is_object($other) || intval($other->getId())===intval($this->getId())) continue;
        if ($other->getConfiguration('sector_kind','panel')!=='panel') continue;
        if (strcasecmp(trim(strval($other->getName())),$name)===0) {
          throw new Exception('Une centrale Sector Alarm porte déjà le nom « '.$name.' », même dans un autre objet Jeedom. Choisissez un nom unique pour chaque centrale du plugin.');
        }
      }
      // Reject duplicate remote panel identities for all save paths, including
      // native Jeedom advanced configuration and automatic discovery saves.
      // An empty ID is allowed until the first successful discovery.
      $remotePanelId=trim(strval($this->getConfiguration('panel_id','')));
      if ($remotePanelId!=='') {
        foreach ((array)eqLogic::byType('sectoralarm') as $other) {
          if (!is_object($other) || intval($other->getId())===intval($this->getId())) continue;
          if ($other->getConfiguration('sector_kind','panel')!=='panel') continue;
          if (trim(strval($other->getConfiguration('panel_id','')))===$remotePanelId) {
            throw new Exception('Cet identifiant Sector Alarm est déjà associé à la centrale « '.$other->getName().' ». Une centrale ne peut pas être créée deux fois avec le même identifiant.');
          }
        }
      }
      if (trim(strval($this->getConfiguration('storage_namespace','')))==='') {
        $this->setConfiguration('storage_namespace',bin2hex(random_bytes(16)));
      }
    }
  }

  /**
   * Delete only files owned by the selected installation. Never remove Jeedom
   * objects (rooms), plugin source files, or another installation's data.
   * Current releases do not yet store camera images; this also prepares their
   * safe deletion once dedicated image storage is enabled.
   */
  private function purgeInstallationFiles() {
    $namespace=trim(strval($this->getConfiguration('storage_namespace','')));
    if (!preg_match('/^[a-f0-9]{32}$/D',$namespace)) return 0;
    $base=dirname(__FILE__,5).'/data/sectoralarm/installations';
    if (!file_exists($base)) return 0;
    if (!is_dir($base) || is_link($base)) throw new Exception('Stockage Sector Alarm invalide : suppression interrompue');
    $folder=$base.'/'.$namespace;
    if (!file_exists($folder) && !is_link($folder)) return 0;
    if (is_link($folder) || !is_dir($folder)) throw new Exception('Dossier de l’installation invalide : suppression interrompue');
    $removed=0;
    $files=new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($folder,FilesystemIterator::SKIP_DOTS),
      RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
      $path=$file->getPathname();
      if ($file->isLink() || $file->isFile()) {
        if (!@unlink($path)) throw new Exception('Impossible de supprimer un fichier de l’installation');
        $removed++;
      } elseif ($file->isDir()) {
        if (!@rmdir($path)) throw new Exception('Impossible de supprimer un dossier de l’installation');
      } else {
        throw new Exception('Type de fichier non pris en charge dans le stockage Sector Alarm');
      }
    }
    if (!@rmdir($folder)) throw new Exception('Impossible de terminer la purge des fichiers');
    return $removed;
  }

  public function remove() {
    if ($this->getConfiguration('sector_kind','panel')!=='panel') return parent::remove();
    // Jeedom removes this equipment's commands before DB::remove calls preRemove.
    $plan=$this->planPanelRemoval();
    sectoralarmRemovalContext::setPlan($this,$plan);
    try { return parent::remove(); }
    finally { sectoralarmRemovalContext::clearPlan($this); }
  }

  private function planPanelRemoval() {
    $panelId=trim(strval($this->getConfiguration('panel_id','')));
    $children=array();
    foreach ((array)self::byType('sectoralarm') as $candidate) {
      if (!is_object($candidate) || $candidate->getConfiguration('sector_kind','panel')!=='device') continue;
      if (intval($candidate->getConfiguration('parent_panel',0))!==intval($this->getId())) continue;
      $linkedPanelId=trim(strval($candidate->getConfiguration('panel_id','')));
      if ($panelId==='' || $linkedPanelId!==$panelId) {
        throw new Exception('Association incohérente sur un périphérique : suppression annulée pour protéger les autres installations');
      }
      $children[]=$candidate;
    }
    // Never delete files referenced by a second installation, including if
    // an administrator previously cloned a panel with its configuration.
    $namespace=trim(strval($this->getConfiguration('storage_namespace','')));
    if ($namespace!=='') {
      foreach ((array)self::byType('sectoralarm') as $other) {
        if (!is_object($other) || intval($other->getId())===intval($this->getId())
            || $other->getConfiguration('sector_kind','panel')!=='panel') continue;
        if (strval($other->getConfiguration('storage_namespace',''))===$namespace)
          throw new Exception('Espace de stockage partagé entre centrales : suppression annulée pour protéger les fichiers');
      }
    }
    // A broken or read-only storage path must not start a partial cascade.
    $base=dirname(__FILE__,5).'/data/sectoralarm/installations';
    if (preg_match('/^[a-f0-9]{32}$/D',$namespace) && (file_exists($base) || is_link($base))) {
      if (!is_dir($base) || is_link($base))
        throw new Exception('Dossier de stockage Sector Alarm invalide : suppression annulée');
      $folder=$base.'/'.$namespace;
      if (is_link($folder) || (file_exists($folder) && !is_dir($folder)))
        throw new Exception('Dossier de l’installation invalide : suppression annulée');
      if (is_dir($folder)) {
        $scan=new RecursiveIteratorIterator(
          new RecursiveDirectoryIterator($folder,FilesystemIterator::SKIP_DOTS),
          RecursiveIteratorIterator::CHILD_FIRST
        );
        if (!is_writable($folder)) throw new Exception('Stockage de l’installation non modifiable : suppression annulée');
        foreach ($scan as $file) {
          if (!is_writable(dirname($file->getPathname())))
            throw new Exception('Stockage de l’installation non modifiable : suppression annulée');
        }
      }
    }
    $preservePhotos=sectoralarmRemovalContext::shouldPreservePhotos($this->getId());
    return array(
      'children'=>$children,
      'preservePhotos'=>$preservePhotos,
      'preservedPhotoCount'=>$preservePhotos ? $this->getLocalPhotoArchiveCount() : 0
    );
  }

  public function preRemove() {
    if ($this->getConfiguration('sector_kind','panel')!=='panel') return;
    $plan=sectoralarmRemovalContext::getPlan($this) ?? $this->planPanelRemoval();
    $children=$plan['children'];
    foreach ($children as $child) {
      // Explicitly purge info histories; Jeedom then removes the commands and
      // their other configuration when eqLogic::remove() is called.
      foreach ((array)$child->getCmd('info') as $cmd) {
        if (is_object($cmd)) history::removes($cmd->getId());
      }
      $child->remove();
    }
    // The "simple" UI deletion deliberately retains the namespace archive.
    // Images become orphaned after panel deletion; they are NOT exposed by a
    // freshly created central, which receives a new storage namespace.
    $preservePhotos=$plan['preservePhotos'];
    $preservedPhotoCount=$plan['preservedPhotoCount'];
    $removedFiles=$preservePhotos ? 0 : $this->purgeInstallationFiles();
    foreach ((array)$this->getCmd('info') as $cmd) {
      if (is_object($cmd)) history::removes($cmd->getId());
    }
    if ($preservePhotos) {
      $archivePath=$this->getLocalPhotoArchivePath();
      log::add('sectoralarm','warning','[CENTRALE] Suppression simple de la centrale Jeedom '.$this->getId()
        .' ('.strval($this->getName()).') : '.$preservedPhotoCount.' photo(s) locale(s) conservée(s). Chemin des archives : '
        .($archivePath!==''?$archivePath:'indisponible (namespace absent ou invalide)')
        .'. Les archives ne sont plus accessibles dans la galerie après suppression.');
    }
    log::add('sectoralarm','info','[CENTRALE] Suppression centrale Jeedom '.$this->getId()
      .' : '.count($children).' périphérique(s), archives '.($preservePhotos?'conservées':'supprimées')
      .', '.$removedFiles.' fichier(s) purgés');
  }

  private static function deviceMeasurementFields() {
    return array(
      'state'=>array('État','string',array('state','State','Status','status'),''),
      'online'=>array('En ligne','binary',array('online','Online','IsOnline'),''),
      'connection_status'=>array('Connexion','string',array('connection_status'),''),
      // These fields originate from the camera housecheck response only.
      'supervision_alarm'=>array('Défaut de supervision','binary',array('supervision_alarm'),''),
      'device_active'=>array('Caméra active (API)','binary',array('device_active'),''),
      'device_bypass'=>array('Caméra exclue (API)','binary',array('device_bypass'),''),
      'temperature'=>array('Température','numeric',array('temperature','Temperature'),'°C'),
      'humidity'=>array('Humidité','numeric',array('humidity','Humidity'),'%'),
      'battery_low'=>array('Batterie faible','binary',array('battery_low'),''),
      'water_leak'=>array('Fuite d’eau détectée','binary',array('water_leak'),''),
      'contact_status'=>array('État contact','string',array('contact_status'),''),
      'smoke_status'=>array('État fumée','string',array('smoke_status'),''),
      'last_seen'=>array('Dernière communication','string',array('last_seen','LastSeen','lastSeen','LastCommunication','lastCommunication'),''),
      'open'=>array('Ouverture','binary',array('open','Open','IsOpen','isOpen','DoorOpen','doorOpen'),''),
      'motion'=>array('Mouvement','binary',array('motion','Motion','MotionDetected','motionDetected'),''),
      'smoke'=>array('Fumée détectée','binary',array('smoke','Smoke','SmokeDetected','smokeDetected'),''),
      'tamper'=>array('Sabotage','binary',array('tamper','Tamper','TamperDetected','tamperDetected'),''),
      'image'=>array('Image (référence)','string',array('image','ImageUrl','imageUrl','LastImageUrl'),'')
    );
  }
  private function deviceAllowedFields() {
    $kind=strtolower(strval($this->getConfiguration('device_type','unknown')));
    $common=array('online','connection_status','last_seen','temperature','humidity','battery_low');
    if (strpos($kind,'contact')!==false || strpos($kind,'door')!==false || strpos($kind,'window')!==false)
      $allowed=array_merge($common,array('open','contact_status','tamper'));
    elseif (strpos($kind,'smoke')!==false)
      $allowed=array_merge($common,array('smoke','smoke_status','tamper'));
    elseif (strpos($kind,'leak')!==false || strpos($kind,'flood')!==false)
      $allowed=array_merge($common,array('water_leak','tamper'));
    elseif (strpos($kind,'camera')!==false)
      $allowed=array_merge($common,array('motion','image','tamper','supervision_alarm','device_active','device_bypass'));
    elseif (strpos($kind,'keypad')!==false)
      $allowed=$common;
    elseif (strpos($kind,'motion')!==false || strpos($kind,'pir')!==false)
      $allowed=array_merge($common,array('motion','tamper'));
    elseif (strpos($kind,'temperature')!==false || strpos($kind,'humidity')!==false)
      $allowed=$common;
    else
      // Unknown hardware: avoid camera/contact/smoke commands until identified.
      $allowed=$common;
    return $allowed;
  }
  // spec: name, type, subtype, unit, default visibility, optional history default.
  private function deviceBaseDefinitions() {
    $defs=array(
      'refresh'=>array('Rafraîchir','action','other','',1,0),
      'serial_no'=>array('Numéro de série','info','string','',0,0),
      'sector_name'=>array('Nom Sector Alarm','info','string','',0,0),
      'connection_status'=>array('Connexion','info','string','',1,null)
    );
    if ($this->getConfiguration('device_type','')==='camera') {
      $defs+=array(
        'camera_image_status'=>array('Statut image','info','string','',0,0),
        'camera_image_file'=>array('Dernière image (fichier)','info','string','',1,0),
        'camera_image_date'=>array('Dernière capture reçue','info','string','',0,0),
        'camera_image_count'=>array('Images archivées','info','numeric','',0,0),
        'camera_image_get'=>array('Prendre une photo','action','other','',1,0),
        'camera_images_clear'=>array('Effacer les photos archivées','action','other','',0,0)
      );
    }
    return $defs;
  }
  private static function validDeviceTemperature($value) {
    return !is_bool($value) && is_numeric($value) && is_finite(floatval($value)) && floatval($value)!=0.0;
  }
  private static function temperatureCommandIds() {
    return array('temperature','temperature_api_panel','temperature_api_legacy');
  }
  /** Old versions recorded zero as a capability. Require positive evidence of
   * a nonzero reading before recreating a missing temperature command. Existing
   * commands remain intact, even when their historical data is now invalid. */
  private function repairableDeviceCapabilities($known,$existing) {
    $proven=(array)$this->getConfiguration('device_nonzero_temperature_capabilities',array());
    foreach ((array)$this->getConfiguration('api_source_observations',array()) as $source=>$observation) {
      $fields=(array)($observation['fields'] ?? array());
      if (!self::validDeviceTemperature($fields['temperature'] ?? null)) continue;
      $proven[]='temperature';
      if ($source==='panel') $proven[]='temperature_api_panel';
      if ($source==='temperatures') $proven[]='temperature_api_legacy';
    }
    return array_values(array_filter($known,function($id) use ($existing,$proven) {
      return !in_array($id,self::temperatureCommandIds(),true) || isset($existing[$id]) || in_array($id,$proven,true);
    }));
  }
  private function deviceOptionalDefinitions() {
    $defs=array();
    foreach (self::deviceMeasurementFields() as $id=>$spec) {
      if (in_array($id,$this->deviceAllowedFields(),true)) $defs[$id]=array($spec[0],'info',$spec[1],$spec[3],null,null);
    }
    foreach (array('LowBattery','BatteryLow','BatteryLevel') as $field)
      $defs['raw_'.$field]=array('API '.$field,'info','string','',null,null);
    $defs['temperature_api_panel']=array('Température API Panel','info','numeric','°C',0,0);
    $defs['temperature_api_legacy']=array('Température API Legacy','info','numeric','°C',0,0);
    return $defs;
  }
  public function expectedCommandType($id) {
    $defs=$this->getConfiguration('sector_kind','panel')==='device'
      ? $this->deviceBaseDefinitions()+$this->deviceOptionalDefinitions() : self::panelCommandDefinitions();
    return isset($defs[$id]) ? array($defs[$id][1],$defs[$id][2]) : null;
  }
  private function persistDeviceCommand($id,$spec,$existing=null) {
    $new=!is_object($existing); $cmd=$new ? new sectoralarmCmd() : $existing;
    if ($new) {
      $cmd->setEqLogic_id($this->getId()); $cmd->setLogicalId($id); $cmd->setName($spec[0]);
      if ($spec[3]!=='') $cmd->setUnite($spec[3]);
      if ($spec[4]!==null) $cmd->setIsVisible($spec[4]);
      if ($spec[5]!==null) $cmd->setIsHistorized($spec[5]);
    }
    $changed=$new || $cmd->getType()!==$spec[1] || $cmd->getSubType()!==$spec[2];
    if ($changed) {
      $cmd->setType($spec[1]); $cmd->setSubType($spec[2]);
      if ($spec[1]==='action') $cmd->setIsHistorized(0);
      $cmd->save();
    }
    return $new ? 'created' : ($changed ? 'corrected' : 'unchanged');
  }
  private function rememberDeviceCapabilities($ids) {
    $old=(array)$this->getConfiguration('device_command_capabilities',array());
    $new=array_values(array_unique(array_merge($old,array_values(array_intersect($ids,array_keys($this->deviceOptionalDefinitions()))))));
    if ($new!==$old) { $this->setConfiguration('device_command_capabilities',$new); $this->save(); }
  }
  /** Upgrade existing equipment without replaying intentionally removed commands. */
  public function upgradeDeviceCommands() {
    if ($this->getConfiguration('sector_kind','panel')!=='device') return;
    $existing=$this->persistedPanelCommands();
    $this->rememberDeviceCapabilities(array_merge(array_keys($existing),(array)$this->getConfiguration('suppressed_command_ids',array())));
    foreach ($this->deviceOptionalDefinitions() as $id=>$spec) {
      if (isset($existing[$id]) && !$this->isDeviceCommandSuppressed($id)) $this->persistDeviceCommand($id,$spec,$existing[$id]);
    }
    $this->postSave();
  }
  public function postSave() {
    $kind=$this->getConfiguration('sector_kind','panel');
    if ($kind==='device') {
      $existing=$this->persistedPanelCommands();
      foreach ($this->deviceBaseDefinitions() as $id=>$spec) {
        if (!$this->isDeviceCommandSuppressed($id)) $this->persistDeviceCommand($id,$spec,$existing[$id] ?? null);
      }
      return;
    }
    // Manage existing Jeedom peripherals when the panel-only option changes.
    // Enabling it disables children; unchecking it re-enables them, but only
    // when the saved value was actually enabled (never on unrelated saves).
    // Use native Jeedom eqLogic methods; never remove equipment or commands.
    $modeDisabled = strval($this->getConfiguration('disable_device_discovery',0))==='1';
    $restoreChildren = !$modeDisabled && $this->previousDeviceDiscoveryDisabled===true;
    if ($modeDisabled || $restoreChildren) {
      $changed=0;
      $panelId=trim(strval($this->getConfiguration('panel_id','')));
      foreach ((array)self::byType('sectoralarm') as $child) {
        if (!is_object($child) || $child->getConfiguration('sector_kind','panel')!=='device') continue;
        if (intval($child->getConfiguration('parent_panel',0))!==intval($this->getId())) continue;
        if ($panelId!=='' && strval($child->getConfiguration('panel_id',''))!==$panelId) continue;
        $targetEnable=$modeDisabled ? 0 : 1;
        if (intval($child->getIsEnable())===$targetEnable) continue;
        $child->setIsEnable($targetEnable);
        $child->save();
        $changed++;
      }
      if ($changed>0) log::add('sectoralarm','info','[CENTRALE] '.($modeDisabled?'Désactivation':'Réactivation')
        .' de '.$changed.' périphérique(s) Jeedom pour la centrale '.$this->getId());
    }
    $suppressed=array_map('strval',(array)$this->getConfiguration('suppressed_panel_command_ids',array()));
    foreach (self::panelCommandDefinitions() as $id=>$spec) {
      if (in_array($id,$suppressed,true)) continue;
      $cmd=$this->getCmd(null,$id);
      if (!is_object($cmd)) {
        $cmd=new sectoralarmCmd();
        $cmd->setEqLogic_id($this->getId());
        $cmd->setLogicalId($id);
        $cmd->setName($spec[0]);
        $cmd->setType($spec[1]);
        $cmd->setSubType($spec[2]);
        // Apply the standard ordering only at creation; preserve manual rearrangements.
        $cmd->setOrder(array_search($id,array_keys(self::panelCommandDefinitions()),true)+1);
      }
      // Protected actions use the native Jeedom command rendering pipeline.
      // The plugin template preserves the standard action button appearance.
      // Only these three commands use the PIN keypad.
      if (in_array($id,array('arm','partial','disarm'),true)) {
        if ($cmd->getType()!=='action') $cmd->setType('action');
        if ($cmd->getSubType()!=='other') $cmd->setSubType('other');
        if ($cmd->getTemplate('dashboard')!=='sectoralarm::pin') $cmd->setTemplate('dashboard','sectoralarm::pin');
        if ($cmd->getTemplate('mobile')!=='sectoralarm::pin') $cmd->setTemplate('mobile','sectoralarm::pin');
      }
      $cmd->save();
    }
  }
  private function ensureCommand($id,$name,$subtype,$unit='') {
    if ($this->isDeviceCommandSuppressed($id)) return;
    $defs=$this->deviceBaseDefinitions()+$this->deviceOptionalDefinitions();
    $spec=$defs[$id] ?? array($name,'info',$subtype,$unit,null,null);
    $cmd=cmd::byEqLogicIdAndLogicalId($this->getId(),$id);
    $this->persistDeviceCommand($id,$spec,$cmd);
  }
  /**
   * Jeedom identifies equipment names uniquely by (name, object_id).
   * A device may have been moved to a different Jeedom object than its panel:
   * always check the device's ACTUAL object and exclude its own eqLogic id.
   */
  private static function availableDeviceName($requestedName, $objectId, $currentEqId=0) {
    $base=trim(strval($requestedName));
    if ($base==='') throw new Exception('Nom de périphérique absent');
    $candidate=$base;
    for ($suffix=2; $suffix<=10000; $suffix++) {
      $existing=DB::Prepare(
        'SELECT `id` FROM `eqLogic` WHERE `name` = :name AND `object_id` <=> :object_id AND `id` <> :current_id LIMIT 1',
        array('name'=>$candidate,'object_id'=>$objectId,'current_id'=>intval($currentEqId)),
        DB::FETCH_TYPE_ROW
      );
      if (!is_array($existing)) return $candidate;
      $candidate=$base.' ('.$suffix.')';
    }
    throw new Exception('Impossible de générer un nom unique pour le périphérique');
  }

  /**
   * Create/update average humidity commands on THIS alarm's panel. Values are
   * section/place averages from the dedicated humidity API, NOT invented
   * humidity for cameras or door contacts. Stable IDs are derived in Python
   * from zone structural keys. Existing names, history and visibility survive.
   */
  public function updateAverageHumidity($averages) {
    if ($this->getConfiguration('sector_kind','panel')!=='panel' || !is_array($averages)) return 0;
    // Per-panel opt out. Do not create or update average commands while
    // disabled; pre-existing Jeedom commands/history are not deleted.
    if (strval($this->getConfiguration('disable_average_discovery',0))==='1') return 0;
    $suppressed=array_map('strval',(array)$this->getConfiguration('suppressed_panel_command_ids',array()));
    $updated=0;
    foreach (array_slice($averages,0,120) as $average) {
      if (!is_array($average)) continue;
      $logical=strval($average['logical_id'] ?? '');
      if (!preg_match('/^avg_humidity_(?:floor|room)_[a-f0-9]{20}$/D',$logical)) continue;
      // Explicitly enabled averages override a former manual suppression.
      // Do not modify suppression rules for unrelated commands.
      if (in_array($logical,$suppressed,true)) {
        $suppressed=array_values(array_diff($suppressed,array($logical)));
        $this->setConfiguration('suppressed_panel_command_ids',$suppressed);
        $this->save();
      }
      $reading=$average['humidity'] ?? null;
      if (is_bool($reading) || !is_scalar($reading) || !is_numeric($reading)) continue;
      $reading=floatval($reading);
      if (!is_finite($reading) || $reading<0 || $reading>100) continue;
      $cmd=$this->getCmd(null,$logical);
      if (!is_object($cmd)) {
        $name=trim(strip_tags(strval($average['name'] ?? '')));
        if ($name==='' || strlen($name)>300) continue;
        $cmd=new sectoralarmCmd();
        $cmd->setEqLogic_id($this->getId());
        $cmd->setLogicalId($logical);
        $cmd->setName($name);
        $cmd->setType('info');
        $cmd->setSubType('numeric');
        $cmd->setUnite('%');
        $cmd->setIsVisible(1);
        $cmd->setIsHistorized(0);
        $cmd->save();
      }
      $this->checkAndUpdateCmd($logical,$reading);
      $updated++;
    }
    // An unavailable endpoint never deletes previous data or user settings.
    return $updated;
  }

  public static function discoverSector($selectedEqId=null, $requestedPanelId=null, $includeRaw=false) {
    log::add('sectoralarm','info','Début découverte Sector Alarm');
    if ($selectedEqId === null || intval($selectedEqId) <= 0) throw new Exception('Sélectionnez une centrale Jeedom avant la découverte');
    $panel=self::byId(intval($selectedEqId));
    if (!is_object($panel) || $panel->getEqType_name() !== 'sectoralarm' || $panel->getConfiguration('sector_kind','panel') !== 'panel') throw new Exception('Centrale Jeedom invalide');
    $panelId=trim(strval($panel->getConfiguration('panel_id','')));
    // A blank remote ID is safe only if the account contains exactly one remote panel.
    $requestedPanelId=trim(strval($requestedPanelId ?? ''));
     if ($panelId!=='' && $requestedPanelId!=='' && $panelId!==$requestedPanelId) throw new Exception('Identifiant distant différent de celui déjà associé');
     $data=$panel->callSector('discover',null,$panelId!=='' ? $panelId : $requestedPanelId,$includeRaw ? array('include_raw'=>true) : array());
    if (!empty($data['deferred'])) return $data;
    $installations=$data['installations'] ?? array();
    if (count($installations)!==1) throw new Exception('Découverte ambiguë : sélectionnez une installation distante');
    $installation=$installations[0];
    $remoteId=strval($installation['id'] ?? '');
    if ($remoteId==='') throw new Exception('Identifiant Sector Alarm absent');
    if ($panelId!=='' && $panelId!==$remoteId) throw new Exception('La centrale sélectionnée ne correspond pas à la centrale distante');
    foreach (self::byType('sectoralarm') as $other) {
      if (intval($other->getId())===intval($panel->getId()) || $other->getConfiguration('sector_kind','panel')!=='panel') continue;
      if (strval($other->getConfiguration('panel_id',''))===$remoteId) throw new Exception('Cette installation Sector Alarm est déjà liée à une autre centrale Jeedom');
    }
    $panel->setEqType_name('sectoralarm');
    $panel->setConfiguration('sector_kind','panel');
    $panel->setConfiguration('panel_id',$remoteId);
    $panel->save();
    // Panel-only mode: link the central (including on first manual discovery),
    // but NEVER create/update child equipment, estimates or average commands.
    // Existing children and photo archives are deliberately left untouched.
    // cron30 skips such panels entirely; the manual path still binds a panel ID.
    if (strval($panel->getConfiguration('disable_device_discovery',0))==='1') {
      log::add('sectoralarm','info','[CENTRALE] Mode centrale seule : découverte des périphériques ignorée pour la centrale '.$panel->getId());
      $result=array('device_count'=>0,'panel_only'=>true,
        'installations'=>array(array('id'=>$remoteId,'name'=>strval($installation['name'] ?? ''))));
      // Even in panel-only mode, manual discovery must show the API diagnostic.
      // The raw snapshot is already redacted by Python and never persisted.
      if ($includeRaw) {
        $result['raw_api']=$installation['raw_api'] ?? array();
        $result['raw_api']['source_health']=$installation['source_health'] ?? array();
        $result['raw_api']['capabilities']=$installation['capabilities'] ?? array();
      }
      return $result;
    }
    $count=0;
    $observedDeviceIds=array();
    $observedSerials=array();
    $discoveryHealth=(array)($installation['source_health'] ?? array());
    $completeDiscovery=isset($discoveryHealth['panel']) && ($discoveryHealth['panel']['status'] ?? '')==='ok';
    foreach ($discoveryHealth as $detail) {
      if (!is_array($detail) || !in_array(strval($detail['status'] ?? ''),array('ok','unsupported'),true)) {
        $completeDiscovery=false; break;
      }
    }
    $suppressed=array_map('strval',(array)$panel->getConfiguration('excluded_devices',array()));
    foreach (($installation['devices'] ?? array()) as $device) {
      $deviceId=strval($device['id'] ?? ''); if ($deviceId==='' || in_array($deviceId,$suppressed,true)) continue;
      $observedDeviceIds[]=$deviceId;
      if (!empty($device['serial_no'])) $observedSerials[]=trim(strval($device['serial_no']));
      $logical='device:'.$remoteId.':'.$deviceId;
      $child=self::byLogicalId($logical,'sectoralarm');
      // A newer API variant may identify the same hardware by SerialString
      // instead of the older DeviceId. Recover the existing Jeedom equipment
      // by its real serial, within THIS panel only, rather than duplicating it.
      $remoteSerial=trim(strval($device['serial_no'] ?? ''));
      if (!is_object($child) && $remoteSerial!=='') {
        foreach ((array)self::byType('sectoralarm') as $candidate) {
          if (!is_object($candidate) || $candidate->getConfiguration('sector_kind','panel')!=='device'
              || intval($candidate->getConfiguration('parent_panel',0))!==intval($panel->getId())
              || strval($candidate->getConfiguration('panel_id',''))!==$remoteId) continue;
          if (trim(strval($candidate->getConfiguration('serial_no','')))===$remoteSerial) {
            $child=$candidate;
            break;
          }
        }
      }
      if (!is_object($child)) {
        $child=new self(); $child->setEqType_name('sectoralarm'); $child->setLogicalId($logical);
        // Jeedom requires unique equipment names within an object. Keep remote identity in logicalId.
        $baseName=trim(strval($device['name'] ?? ''));
        if ($baseName==='') $baseName='Périphérique '.$deviceId;
        // New devices inherit the panel's Jeedom object, so check that object.
        $candidate=self::availableDeviceName($baseName,$panel->getObject_id());
        $child->setName($candidate); $child->setIsEnable(1); $child->setIsVisible(1);
      }
      // Update only previously API-managed names, or recognizable generic names
      // from earlier plugin versions. Never overwrite a user-customized Jeedom name.
      $remoteName=trim(strval($device['name'] ?? ''));
      $remoteLabel=trim(strval($device['label'] ?? ''));
      $remoteApiName=trim(strval($device['api_name'] ?? ''));
      $remoteNameSource=trim(strval($device['name_source'] ?? ''));
      $customName=(bool)$child->getConfiguration('custom_device_name',false);
      $previousRemote=trim(strval($child->getConfiguration('remote_name','')));
      $currentName=trim(strval($child->getName()));
      $genericBefore=(bool) preg_match('/^(Contact and Shock Detector|Camera Motion Detector|Motion Detector|Smoke Detector|Périphérique)( \(\d+\))?$/iu', $currentName);
      $nameManaged=($previousRemote!=='' && ($currentName===$previousRemote || preg_match('/^'.preg_quote($previousRemote,'/').' \(\d+\)$/u',$currentName)));
      if (!$customName && $remoteName!=='' && $remoteName!==$currentName && ($nameManaged || ($previousRemote==='' && $remoteLabel!=='' && $genericBefore))) {
        // Existing devices may live under a different Jeedom object from the
        // panel (individual/bulk object assignment). Never use panel.object_id
        // here: it caused Duplicate entry 'name-objectId' on UPDATE.
        $targetObjectId=$child->getId() ? $child->getObject_id() : $panel->getObject_id();
        $candidate=self::availableDeviceName($remoteName,$targetObjectId,$child->getId());
        $child->setName($candidate);
      }
      if ($remoteName!=='') $child->setConfiguration('remote_name',$remoteName);
      if ($remoteLabel!=='') $child->setConfiguration('remote_label',$remoteLabel);
      if ($remoteApiName!=='') $child->setConfiguration('remote_api_name',$remoteApiName);
      if (in_array($remoteNameSource,array('label','name','fallback'),true))
        $child->setConfiguration('remote_name_source',$remoteNameSource);
      $child->setEqType_name('sectoralarm');
      $child->setConfiguration('sector_kind','device'); $child->setConfiguration('panel_id',$remoteId);
      $child->setConfiguration('parent_panel',$panel->getId()); $child->setConfiguration('device_id',$deviceId);
      $detectedKind=strval($device['kind'] ?? 'unknown');
      $previousKind=strval($child->getConfiguration('device_type','unknown'));
      // Climate endpoints describe measurements, not the device hardware.
      // Never downgrade a known camera/contact/smoke/keypad to a temperature
      // or humidity peripheral after an incomplete API response.
      if (in_array($detectedKind,array('unknown','temperature','humidity'),true)
          && !in_array($previousKind,array('unknown','temperature','humidity'),true)) {
        $detectedKind=$previousKind;
      }
      $child->setConfiguration('device_type',$detectedKind);
      if (isset($device['api_type']) && is_scalar($device['api_type']))
        $child->setConfiguration('api_device_type',strval($device['api_type']));
      if (isset($device['kind_origin']) && is_scalar($device['kind_origin']))
        $child->setConfiguration('api_device_type_origin',strval($device['kind_origin']));
      // Preserve Jeedom object/visibility/enabled choices after first discovery.
      if (!$child->getId()) $child->setObject_id($panel->getObject_id());
      $child->save();
      $deviceData=(array)($device['data'] ?? array());
      if (!empty($device['serial_no']) && !isset($deviceData['serial_no'])) $deviceData['serial_no']=strval($device['serial_no']);
      // Update the API name info without renaming user-customized equipment.
      // Do not turn a hardware-model label into a room name.
      if ($remoteName!=='' && $remoteNameSource==='label' && !$child->isDeviceCommandSuppressed('sector_name'))
        $child->checkAndUpdateCmd('sector_name',$remoteName);
      $child->updateDeviceData($deviceData);
      if ($child->getConfiguration('device_type','')!=='camera' && $completeDiscovery) {
        // Two complete discoveries are needed to restore confidence after an anomaly.
        $state=(array)$child->getConfiguration('api_estimate_state',array());
        $recovering=!empty($state['blocked']);
        $recoveryRequired=max(1,min(10,intval($panel->getConfiguration('estimate_recovery_count',2))));
        $successes=$recovering ? min($recoveryRequired,intval($state['successes'] ?? 0)+1) : $recoveryRequired;
        $state=array('blocked'=>$recovering && $successes<$recoveryRequired,'successes'=>$successes,'missing'=>0);
        $child->setConfiguration('api_estimate_state',$state);
        $child->save();
        $child->refreshEstimatedConnection();
      }
      if ($child->getConfiguration('device_type','')==='camera') $child->restoreCameraArchiveState();
      $count++;
    }
    // Never call a partial endpoint response a complete inventory. Missing
    // hardware is counted only after consecutive complete API discoveries.
    if ($completeDiscovery) {
      foreach ((array)self::byType('sectoralarm') as $existing) {
        if (!is_object($existing) || $existing->getConfiguration('sector_kind','panel')!=='device'
            || $existing->getConfiguration('device_type','')==='camera'
            || intval($existing->getConfiguration('parent_panel',0))!==intval($panel->getId())) continue;
        $id=strval($existing->getConfiguration('device_id',''));
        $serial=trim(strval($existing->getConfiguration('serial_no','')));
        if (in_array($id,$observedDeviceIds,true) || ($serial!=='' && in_array($serial,$observedSerials,true))) continue;
        $state=(array)$existing->getConfiguration('api_estimate_state',array());
        $missing=min(2,intval($state['missing'] ?? 0)+1);
        if ($missing>=2) { $state['blocked']=true; $state['successes']=0; }
        $state['missing']=$missing;
        $existing->setConfiguration('api_estimate_state',$state);
        $existing->save();
        $existing->refreshEstimatedConnection();
      }
    }
    if (intval($panel->getConfiguration('api_estimate_failures',0))!==0) {
      $panel->setConfiguration('api_estimate_failures',0); $panel->save();
    }
    $averagesEnabled=strval($panel->getConfiguration('disable_average_discovery',0))!=='1';
    $zoneCount=$averagesEnabled ? $panel->updateAverageHumidity($installation['humidity_averages'] ?? array()) : 0;
    log::add('sectoralarm','info','Découverte centrale '.$panel->getId().' : '.$count.' périphérique(s), '.($averagesEnabled ? $zoneCount.' humidité(s) moyenne(s)' : 'découverte des moyennes désactivée'));
    $result=array('device_count'=>$count,'installations'=>array($installation));
    if ($includeRaw) {
      // Include the normalized measurements alongside original API answers,
      // so administrators can see where a field was read or discarded.
      // The diagnostic is returned to this request only, never persisted.
      $normalized=array();
      foreach ((array)($installation['devices'] ?? array()) as $device) {
        if (!is_array($device)) continue;
        $normalized[]=array(
          'id'=>strval($device['id'] ?? ''),
          'serial_no'=>strval($device['serial_no'] ?? ''),
          'name'=>strval($device['name'] ?? ''),
          'kind'=>strval($device['kind'] ?? ''),
          'kind_origin'=>strval($device['kind_origin'] ?? ''),
          'api_type'=>strval($device['api_type'] ?? ''),
          'source_observations'=>$device['data']['source_observations'] ?? array(),
          'temperature_sources'=>$device['data']['temperature_sources'] ?? array(),
          'humidity_sources'=>$device['data']['humidity_sources'] ?? array()
        );
      }
      // Manual discovery only: temporary diagnostics returned to an admin browser.
      // No raw response is saved to Jeedom configuration, files or log.
      $result['raw_api']=$installation['raw_api'] ?? array();
      $result['raw_api']['normalized_devices']=$normalized;
      $result['raw_api']['source_health']=$installation['source_health'] ?? array();
      $result['raw_api']['capabilities']=$installation['capabilities'] ?? array();
      $result['raw_api']['humidity_averages']=$installation['humidity_averages'] ?? array();
      unset($result['installations'][0]['raw_api']);
    }
    return $result;
  }
  /**
   * Estimation de fraîcheur API, PAS une supervision radio.
   * Ne jamais convertir une simple réponse HTTP en preuve online/offline.
   * Les caméras conservent leur supervision native ; les indicateurs
   * explicites déjà fournis par le périphérique restent prioritaires.
   * L'horodatage est celui de NOTRE collecte, pas celui du capteur.
   */
  private function refreshEstimatedConnection() {
    if ($this->getConfiguration('sector_kind','panel')!=='device'
        || $this->getConfiguration('device_type','')==='camera') return;
    // Create the info text only if not intentionally removed by the administrator.
    $cmd=$this->getCmd(null,'connection_status');
    if (!is_object($cmd)) {
      if ($this->isDeviceCommandSuppressed('connection_status')) return;
      $this->ensureCommand('connection_status','Connexion','string');
      $cmd=$this->getCmd(null,'connection_status');
      if (!is_object($cmd)) return;
    }
    $current=strval($cmd->execCmd());
    // Never downgrade an explicit sensor-level radio verdict to an estimate.
    if ($current==='En ligne' || $current==='Hors ligne') return;
    // This timestamp changes only on independently observed evidence, not
    // whenever Sector Alarm repeats an unchanged, possibly cached value.
    $evidence=(array)$this->getConfiguration('api_estimate_evidence',array());
    $last=strtotime(strval($evidence['changed_at'] ?? ''));
    if ($last===false || $last>time()+60) $last=0;
    $panel=self::byId(intval($this->getConfiguration('parent_panel',0)));
    $blocked=!is_object($panel) || $panel->getConfiguration('sector_kind','panel')!=='panel'
      || strval($panel->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id',''));
    if (!$blocked) {
      $blocked=intval($panel->getConfiguration('api_estimate_failures',0))>=3;
      $panelOnline=$panel->getCmd(null,'online');
      if (is_object($panelOnline) && strval($panelOnline->execCmd())==='0') $blocked=true;
    }
    $state=(array)$this->getConfiguration('api_estimate_state',array());
    if (!empty($state['blocked']) || intval($state['missing'] ?? 0)>=2) $blocked=true;
    // Age is based on the last independently CHANGED per-device datum.
    // Still no proof of radio availability: a stable sensor may show Inconnu.
    $age=$last>0 ? time()-$last : PHP_INT_MAX;
    // A device included in a successful API response is present in the API,
    // but that response may be cached: it is NOT proof of radio connectivity.
    $apiObserved=strtotime(strval($this->getConfiguration('api_last_observed_at','')));
    if ($apiObserved===false || $apiObserved>time()+60) $apiObserved=0;
    // Per-central thresholds; safe defaults for installations upgraded from older versions.
    $recentMinutes=is_object($panel) ? max(1,min(1439,intval($panel->getConfiguration('estimate_recent_minutes',60)))) : 60;
    $unknownMinutes=is_object($panel) ? max($recentMinutes+1,min(1440,intval($panel->getConfiguration('estimate_unknown_minutes',180)))) : 180;
    if ($blocked) $estimated='Inconnu';
    elseif ($last>0 && $age<$recentMinutes*60) $estimated='En ligne (estimé)';
    elseif ($last>0 && $age<=$unknownMinutes*60) $estimated='Potentiellement en ligne (estimé)';
    elseif ($last>0 && $age>$unknownMinutes*60)
      $estimated='Hors ligne (estimation non confirmée)';
    elseif ($apiObserved>0 && time()-$apiObserved<=$unknownMinutes*60)
      $estimated='Présent dans l’API (radio non confirmée)';
    else $estimated='Inconnu';
    if ($current!==$estimated) $this->checkAndUpdateCmd('connection_status',$estimated);
  }
  /** Mark estimates untrusted after repeated panel-level API failures.
   * Requires two FULL successful inventories before restoring confidence.
   */
  private static function blockPanelEstimatedConnections($panel) {
    foreach ((array)self::byType('sectoralarm') as $device) {
      if (!is_object($device) || $device->getConfiguration('sector_kind','panel')!=='device'
          || $device->getConfiguration('device_type','')==='camera'
          || intval($device->getConfiguration('parent_panel',0))!==intval($panel->getId())) continue;
      $state=(array)$device->getConfiguration('api_estimate_state',array());
      if (!empty($state['blocked'])) continue;
      $state['blocked']=true;
      $state['successes']=0;
      $device->setConfiguration('api_estimate_state',$state);
      $device->save();
      $device->refreshEstimatedConnection();
    }
  }
  /** Re-evaluate age even when the API request has failed. */
  public static function refreshAllEstimatedConnections() {
    foreach ((array)self::byType('sectoralarm',true) as $eq) {
      if (is_object($eq) && $eq->getConfiguration('sector_kind','panel')==='device') {
        $eq->refreshEstimatedConnection();
      }
    }
  }
  public function updateDeviceData($raw) {
    if (!is_array($raw)) return;
    // Called only after the device has been matched in a successful API
    // discovery/refresh. Track that presence independently of radio evidence.
    $this->setConfiguration('api_last_observed_at',gmdate('c'));
    $this->save();
    $serial=isset($raw['serial_no']) && is_scalar($raw['serial_no']) ? trim(strval($raw['serial_no'])) : '';
    if ($serial!=='') {
      $stored=trim(strval($this->getConfiguration('serial_no','')));
      if ($stored!=='' && $stored!==$serial) {
        log::add('sectoralarm','warning','Numéro de série contradictoire pour le périphérique Jeedom '.$this->getId().'; identité conservée');
      } else {
        if ($stored==='') {
          $this->setConfiguration('serial_no',$serial);
          $this->save();
        }
        // postSave() guarantees this command exists on discovery and refresh.
        if (!$this->isDeviceCommandSuppressed('serial_no')) $this->checkAndUpdateCmd('serial_no',$serial);
      }
    }
    // Only *changed* device evidence renews the estimated availability clock.
    // Polling the same cached value repeatedly proves NOTHING about the radio.
    // Comparison is per API source so differing endpoints cannot fake changes.
    if (isset($raw['source_observations']) && is_array($raw['source_observations'])) {
      $observations=(array)$this->getConfiguration('api_source_observations',array());
      $previousEvidence=(array)$this->getConfiguration('api_estimate_evidence',array());
      $bestEvidence=$previousEvidence;
      $kind=strtolower(strval($this->getConfiguration('device_type','unknown')));
      // Never use nominal state, labels, battery flags, supervision, etc. as a
      // continuously changing heartbeat. Contact/smoke transitions are useful
      // but may remain stable for months: this intentionally yields Inconnu.
      $signalFields=array('temperature','humidity','closed','open','alarm','motion','tamper');
      if (strpos($kind,'keypad')!==false) $signalFields=array('temperature','humidity','tamper');
      foreach ($raw['source_observations'] as $source=>$observation) {
        if (!is_string($source) || !preg_match('/^[a-z_]{1,40}$/',$source) || !is_array($observation)) continue;
        $values=array();
        foreach ((array)($observation['fields'] ?? array()) as $key=>$value) {
          if (!is_string($key) || !preg_match('/^[a-zA-Z_]{1,40}$/',$key) || !is_scalar($value)) continue;
          if ($key==='temperature' && !self::validDeviceTemperature($value)) continue;
          if (count($values)>=18) break;
          $values[$key]=is_string($value) ? substr($value,0,120) : $value;
        }
        $at=strval($observation['collected_at'] ?? '');
        if (!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d/',$at)) continue;
        $old=(array)($observations[$source] ?? array());
        $oldFields=(array)($old['fields'] ?? array());
        $oldSeen=trim(strval($oldFields['last_seen'] ?? ''));
        $newSeen=trim(strval($values['last_seen'] ?? ''));
        $signal='';
        // A progressing device-reported time is stronger than a change in
        // an ambient value. Validate parseability and reject future dates.
        $seenTime=$newSeen!=='' ? strtotime($newSeen) : false;
        $previousSeenTime=$oldSeen!=='' ? strtotime($oldSeen) : false;
        if ($seenTime!==false && $seenTime>0 && $seenTime<=time()+60
            && $previousSeenTime!==false && $seenTime>$previousSeenTime) {
          $signal='last_seen';
        } elseif ($seenTime!==false && $seenTime>0 && $seenTime<=time()+60
            && $previousSeenTime===false && $seenTime>=time()-300) {
          // First *recent* device timestamp: unlike the first measurement,
          // its embedded time is an independent freshness indicator.
          $signal='last_seen';
        }
        if ($signal==='') {
          foreach ($signalFields as $key) {
            if (!array_key_exists($key,$values) || !array_key_exists($key,$oldFields)) continue;
            $oldValue=$oldFields[$key]; $newValue=$values[$key];
            if ($key==='temperature' && (!self::validDeviceTemperature($oldValue) || !self::validDeviceTemperature($newValue))) continue;
            if (($key==='temperature' || $key==='humidity') && is_numeric($oldValue) && is_numeric($newValue)) {
              // Round for noise; temperatures and humidity can genuinely stay
              // identical so they are never taken as a heartbeat on their own.
              $delta=($key==='temperature') ? 0.1 : 1.0;
              if (abs(floatval($newValue)-floatval($oldValue))>=$delta) { $signal=$key; break; }
            } elseif ($oldValue!==$newValue) { $signal=$key; break; }
          }
        }
        if ($signal!=='') {
          // Record local observation time, not timestamp of repeated HTTP
          // polling. Never re-date a signal when its value is unchanged.
          $collected=strtotime($at);
          if ($collected!==false && $collected<=time()+60 && $collected>=time()-600) {
            $existingTime=strtotime(strval($bestEvidence['changed_at'] ?? ''));
            if ($existingTime===false || $collected>$existingTime) {
              $bestEvidence=array('changed_at'=>$at,'source'=>$source,'field'=>$signal);
            }
          }
        }
        $observations[$source]=array('collected_at'=>$at,'fields'=>$values);
      }
      if ($observations!==$this->getConfiguration('api_source_observations',array())
          || $bestEvidence!==$previousEvidence) {
        $this->setConfiguration('api_source_observations',$observations);
        $this->setConfiguration('api_estimate_evidence',$bestEvidence);
        $this->save();
      }
    }
    // Diagnostic: keep per-source temperature values separate, with native
    // numeric info commands hidden on tiles by default. Never fabricate 0.
    $observedCommands=array();
    $sources=isset($raw['temperature_sources']) && is_array($raw['temperature_sources']) ? $raw['temperature_sources'] : array();
    foreach (array('panel'=>'temperature_api_panel','temperatures'=>'temperature_api_legacy') as $origin=>$logicalId) {
      $reading=$sources[$origin] ?? null;
      if (self::validDeviceTemperature($reading)) {
        $observedCommands[]=$logicalId;
        if ($this->isDeviceCommandSuppressed($logicalId)) continue;
        $this->ensureCommand($logicalId,'','numeric','°C');
        $this->checkAndUpdateCmd($logicalId,$reading);
      }
      // A failed or unsupported endpoint is not evidence that a previous
      // measurement has become invalid. Keep the existing command and history.
    }
    if (isset($sources['panel'],$sources['temperatures']) &&
        self::validDeviceTemperature($sources['panel']) && self::validDeviceTemperature($sources['temperatures']) &&
        floatval($sources['panel'])!==floatval($sources['temperatures'])) {
      // Log only a discrepancy, never credentials or raw API responses.
      log::add('sectoralarm','debug','Températures discordantes Panel/Legacy pour périphérique '.$this->getId().'; priorité V2 puis Legacy, Panel en dernier recours');
    }
    $fields=self::deviceMeasurementFields();
    // Raw API battery fields: three separate STRING commands, no boolean or
    // percentage interpretation. Missing values are not invented.
    foreach (array('LowBattery','BatteryLow','BatteryLevel') as $apiField) {
      $logical='raw_'.$apiField;
      if (array_key_exists($logical,$raw) && $raw[$logical]!==null && is_scalar($raw[$logical])) {
        $observedCommands[]=$logical;
        if ($this->isDeviceCommandSuppressed($logical)) continue;
        $this->ensureCommand($logical,'API '.$apiField,'string');
        $value=$raw[$logical];
        $this->checkAndUpdateCmd($logical,is_bool($value)?($value?'true':'false'):strval($value));
      }
      // Optional API omissions do not justify changing a user's visibility
      // choice or discarding the last collected battery field.
    }
    $kind=strtolower(strval($this->getConfiguration('device_type','unknown')));
    // Tri-state views use only actual updates; missing values never become 'closed'/'no smoke'.
    if (array_key_exists('open',$raw) && is_bool($raw['open']))
      $raw['contact_status']=$raw['open'] ? 'Ouvert' : 'Fermé';
    if (array_key_exists('smoke',$raw) && is_bool($raw['smoke']))
      $raw['smoke_status']=$raw['smoke'] ? 'Fumée détectée' : 'Pas de fumée détectée';
    // A type alone never proves a measurement exists. Real climate readings
    // can legitimately come from cameras, sirens, smoke sensors or keypads.
    // Reject unrelated event fields, but do not reject observed climate data.
    // Reject unrelated generic
    // fields when the device category is known, but accept real API fields otherwise.
    // Explicit capabilities per hardware family. The type is resolved in
    // Python from the real API Type/Name, not inferred blindly from the endpoint.
    // A field must still be actually present in the API response.
    $allowed=$this->deviceAllowedFields();
    $present=array();
    foreach ($fields as $logical=>$spec) {
      // Humidity and explicit online status may exist for any physical sensor.
      if (!in_array($logical,$allowed,true)) continue;
      foreach ($spec[2] as $key) {
        if (!array_key_exists($key,$raw) || $raw[$key]===null || !is_scalar($raw[$key]) || $raw[$key]==='') continue;
        $value=$raw[$key];
        if ($logical==='temperature' && !self::validDeviceTemperature($value)) continue;
        if (is_bool($value)) $value=$value?1:0;
        if ($spec[1]==='numeric' && !is_numeric($value)) continue;
        if ($spec[1]==='binary' && !in_array($value,array(0,1,'0','1'),true)) continue;
        $present[$logical]=true;
        $observedCommands[]=$logical;
        if ($this->isDeviceCommandSuppressed($logical)) break;
        $this->ensureCommand($logical,$spec[0],$spec[1],$spec[3]);
        $this->checkAndUpdateCmd($logical,$value);
        break;
      }
    }
    $previousTemperatureCapabilities=(array)$this->getConfiguration('device_nonzero_temperature_capabilities',array());
    $temperatureCapabilities=array_values(array_unique(array_merge($previousTemperatureCapabilities,array_intersect($observedCommands,self::temperatureCommandIds()))));
    if ($temperatureCapabilities!==$previousTemperatureCapabilities) {
      $this->setConfiguration('device_nonzero_temperature_capabilities',$temperatureCapabilities);
      $this->save();
    }
    $this->rememberDeviceCapabilities($observedCommands);
    // Keep the now-normalized battery_low visible if supported; only retire
    // legacy percentage 'battery' because no reliable percentage is provided.
    foreach (array('battery') as $oldBatteryId) {
      $old=$this->getCmd(null,$oldBatteryId);
      if (is_object($old) && intval($old->getIsVisible())!==0) {
        $old->setIsVisible(0); $old->save();
      }
    }
    $this->refreshEstimatedConnection();
    // Never hide a previously useful command merely because an optional API
    // endpoint failed during this refresh. Only explicit individual deletion
    // removes obsolete commands.
  }
  public function callSector($action='status',$pin=null,$panelIdOverride=null,$options=array()) {
    $account=$this->getConfiguration('sector_kind','panel')==='device'?self::byId(intval($this->getConfiguration('parent_panel',0))):$this;
    try { $namespace=is_object($account)?$account->cameraQueueNamespace():''; } catch (Throwable $e) {
      if (in_array($action,array('arm','partial','disarm'),true)) { log::add('sectoralarm','error','[CAMERA] '.$e->getMessage()); return $this->callSectorRaw($action,$pin,$panelIdOverride,$options); }
      throw $e;
    }
    if (!preg_match('/^[a-f0-9]{32}$/D',$namespace)) return $this->callSectorRaw($action,$pin,$panelIdOverride,$options);
    if (in_array($action,array('arm','partial','disarm'),true)) {
      try { $priority=sectoralarmCameraQueue::lock($namespace,'priority',true); }
      catch (Throwable $e) { log::add('sectoralarm','error','[CAMERA] Verrou prioritaire indisponible : '.$e->getMessage()); return $this->callSectorRaw($action,$pin,$panelIdOverride,$options); }
      try {
        if ($action!=='arm') {
          try { $account->cancelCameraRequests($namespace,'Commande '.$action); $account->checkAndUpdateCmd('state','inconnu'); }
          catch (Throwable $e) { log::add('sectoralarm','error','[CAMERA] Annulation incomplète : '.$e->getMessage()); }
        }
        return $this->callSectorRaw($action,$pin,$panelIdOverride,$options);
      } finally {
        sectoralarmCameraQueue::unlock($priority);
        self::startCameraWorker($account->getId());
      }
    }
    if (!in_array($action,array('status','discover','device_refresh','panels'),true)) return $this->callSectorRaw($action,$pin,$panelIdOverride,$options);
    $api=sectoralarmCameraQueue::lock($namespace,'api');
    try {
      if (!$api || sectoralarmCameraQueue::priorityBusy($namespace) || sectoralarmCameraQueue::busy(sectoralarmCameraQueue::positions($namespace))) {
        log::add('sectoralarm','debug','[CAMERA] Actualisation reportée : '.$action.' centrale '.$account->getId());
        return array('ok'=>true,'deferred'=>true);
      }
      return $this->callSectorRaw($action,$pin,$panelIdOverride,$options);
    } finally { sectoralarmCameraQueue::unlock($api); }
  }
  private static function runPythonClient($script,$input,$limit,$timeout) {
    if (!is_string($input) || strlen($input)>32768) throw new RuntimeException('Requête Python invalide ou trop volumineuse');
    $deadline=hrtime(true)+$timeout*1000000000;
    $process=proc_open(array('python3',$script),array(0=>array('pipe','r'),1=>array('pipe','w'),2=>array('pipe','w')),$pipes,null,null,array('bypass_shell'=>true));
    if (!is_resource($process)) throw new RuntimeException('Python indisponible');
    $output='';
    $finished=false;
    try {
      foreach ($pipes as $pipe) {
        if (!stream_set_blocking($pipe,false)) throw new RuntimeException('Flux Python indisponible');
      }
      while (true) {
        $remaining=$deadline-hrtime(true);
        if ($remaining<=0) throw new RuntimeException('Délai du client Python dépassé',125);
        if (!$pipes) {
          $status=proc_get_status($process);
          if (!$status['running']) {
            $finished=true;
            return array($output,$status['exitcode']);
          }
          usleep(min(20000,(int)ceil($remaining/1000)));
          continue;
        }
        $read=array_intersect_key($pipes,array(1=>true,2=>true));
        $write=array_intersect_key($pipes,array(0=>true));
        $except=null;
        if (stream_select($read,$write,$except,0,min(200000,(int)ceil($remaining/1000)))===false)
          throw new RuntimeException('Lecture des flux Python impossible');
        if (isset($write[0])) {
          $written=@fwrite($pipes[0],$input);
          if ($written===false) throw new RuntimeException('Transmission de la requête Python impossible');
          $input=substr($input,$written);
          if ($input==='') { fclose($pipes[0]); unset($pipes[0]); }
        }
        foreach ($read as $index=>$pipe) {
          $chunk=fread($pipe,8192);
          if ($chunk===false) throw new RuntimeException('Lecture des flux Python impossible');
          if ($index===1) {
            if (strlen($output)+strlen($chunk)>$limit) throw new RuntimeException('Réponse Python trop volumineuse');
            $output.=$chunk;
          }
          // Drain stderr to unblock Python without retaining or logging its contents.
          if (feof($pipe)) { fclose($pipe); unset($pipes[$index]); }
        }
      }
    } finally {
      if (!$finished) proc_terminate($process,9);
      foreach ($pipes as $pipe) fclose($pipe);
      proc_close($process);
    }
  }

  /** Keep only typed protocol metadata and locally defined diagnostic categories. */
  private static function validatedCameraDiagnostic($diagnostic) {
    if (!is_array($diagnostic)) return array();

    $safe=array();
    $trace=$diagnostic['trace'] ?? null;
    if (is_string($trace) && preg_match('/^[a-f0-9]{8}$/D',$trace)) $safe['trace']=$trace;
    $status=$diagnostic['http_status'] ?? null;
    if (is_int($status) && $status>=100 && $status<=599) $safe['http_status']=$status;

    foreach (array('duration_ms','body_sample_bytes','content_length','response_bytes') as $key) {
      $value=$diagnostic[$key] ?? null;
      if (is_int($value) && $value>=0) $safe[$key]=$value;
    }
    $categories=array(
      'method'=>array('GET','POST'),
      'endpoint'=>array('/api/Panel/TakePicture'),
      'content_type'=>array('application/json','application/problem+json','application/octet-stream',
        'image/jpeg','image/png','text/plain','text/html','non précisé'),
      'response_shape'=>array('object','array','scalar','invalid_json_or_truncated','non_json','empty','image_binary'),
      'failure'=>array('timeout','network'),
    );
    foreach ($categories as $key=>$allowed) {
      $value=$diagnostic[$key] ?? null;
      if (in_array($value,$allowed,true)) $safe[$key]=$value;
    }
    if (isset($diagnostic['content_type']) && !isset($safe['content_type'])) $safe['content_type']='autre';
    if (is_bool($diagnostic['image_received'] ?? null)) $safe['image_received']=$diagnostic['image_received'];
    return $safe;
  }

  private function callSectorRaw($action='status',$pin=null,$panelIdOverride=null,$options=array()) {
    $account=$this;
    if ($this->getConfiguration('sector_kind','panel')==='device') $account=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($account)) throw new Exception('Centrale associée introuvable');
    $payload=array('email'=>$account->getConfiguration('sector_email',''),'password'=>$account->getConfiguration('sector_password',''),'panel_id'=>$panelIdOverride!==null ? $panelIdOverride : $this->getConfiguration('panel_id',''),'action'=>$action);
    if ($payload['email']==='' || $payload['password']==='') throw new Exception('Identifiants manquants pour cette centrale : renseignez email et mot de passe dans Paramètres');
    if ($action==='camera_image') {
      if ($this->getConfiguration('sector_kind','panel')!=='device' || $this->getConfiguration('device_type','')!=='camera') throw new Exception('Action caméra non autorisée');
      $payload['serial_no']=$this->getConfiguration('serial_no','');
      $deadline=intval(getenv('SECTOR_CAMERA_DEADLINE'));
      $payload['camera_budget']=$deadline>0?$deadline-time():sectoralarmCameraQueue::JOB_TIMEOUT_SECONDS;
      if ($payload['camera_budget']<=0) throw new RuntimeException('Échéance de capture déjà dépassée',125);
    }
    if ($action==='device_refresh') {
      $payload['device_id']=$this->getConfiguration('device_id','');
      $payload['device_type']=$this->getConfiguration('device_type','unknown');
      $payload['serial_no']=$this->getConfiguration('serial_no','');
    }
    if (in_array($action,array('discover','device_refresh'),true)) {
      // Capability cache is local to the Sector Alarm panel. Manual discovery
      // can explicitly re-probe 404/400 endpoints; cron/refresh avoid them.
      if (empty($options['include_raw'])) {
        $payload['unsupported_sources']=(array)$account->getConfiguration('unsupported_api_sources',array());
      }
      $payload['endpoint_preferences']=(array)$account->getConfiguration('api_endpoint_preferences',array());
    }
    if ($pin!==null) $payload['pin']=$pin;
    if ($action==='discover' && !empty($options['include_raw'])) $payload['include_raw']=true;
    log::add($this->getConfiguration('sector_kind','panel')==='device' ? 'sectoralarm' : 'sectoralarm','debug','Appel API action='.$action.' équipement='.$this->getId());
    $python=dirname(__FILE__).'/../python/sector_client.py';
    // Multiple per-source values for eleven devices may exceed the old
    // 16 KiB JSON limit. Keep a bound, but do not truncate valid discovery.
    $limit=$action==='camera_image' ? 8*1024*1024 : (!empty($options['include_raw']) ? 1400000 : 262144);
    $timeout=$action==='camera_image' ? $payload['camera_budget'] : 300;
    try {
      list($result,$exit)=self::runPythonClient($python,json_encode($payload),$limit,$timeout);
      $data=$exit===0 ? json_decode($result,true) : array('error'=>'Échec du client Python (code '.$exit.')');
    } catch (RuntimeException $error) {
      $data=array('error'=>$error->getMessage());
      if ($error->getCode()===125) $data['diagnostic']=array('failure'=>'timeout');
    }
    if (!is_array($data) || empty($data['ok'])) {
      $message=is_array($data) ? ($data['error'] ?? 'Erreur API') : 'Réponse Python invalide';
      if ($action==='camera_image') {
        // Always log at ERROR: warning/debug messages may be filtered by Jeedom.
        // Do not leak URLs with query parameters, request bodies, panel IDs or serials.
        $safe=self::validatedCameraDiagnostic($data['diagnostic'] ?? null);
        if (count($safe)) {
          log::add('sectoralarm','error','[CAMERA] CAMERA-DIAG équipement Jeedom '.$this->getId().' : '.json_encode($safe,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        } else {
          log::add('sectoralarm','error','[CAMERA] CAMERA-DIAG équipement Jeedom '.$this->getId().' : diagnostic Python absent (contrôler mise à jour des fichiers, permissions et version Python)');
        }
        log::add('sectoralarm','error','API camera_image : '.$message);
      } else {
        log::add($this->getConfiguration('sector_kind','panel')==='device' ? 'sectoralarm' : 'sectoralarm','error','API '.$action.' équipement='.$this->getId().' : '.$message);
      }
      if ($this->getId()) $this->checkAndUpdateCmd('error',$message);
      throw new Exception($message,($action==='camera_image' && ($safe['failure'] ?? '')==='timeout')?125:0);
    }
    if ($this->getId()) $this->checkAndUpdateCmd('error','');
    if (in_array($action,array('discover','device_refresh'),true)) {
      $capabilities=$action==='discover'
        ? ($data['installations'][0] ?? array()) : $data;
      $support=$capabilities['endpoint_support'] ?? array();
      $preferences=$capabilities['endpoint_preferences'] ?? array();
      $sourceHealth=$capabilities['source_health'] ?? array();
      $capabilityList=$capabilities['capabilities'] ?? null;
      $isLegacy=$capabilities['is_legacy'] ?? null;
      if (is_array($support) && is_array($preferences)) {
        $disabled=(array)$account->getConfiguration('unsupported_api_sources',array());
        $preferred=(array)$account->getConfiguration('api_endpoint_preferences',array());
        $changed=false;
        foreach ($support as $source=>$available) {
          if ($source==='panel') continue;
          if ($available===false && !in_array($source,$disabled,true)) {
            $disabled[]=$source; $changed=true;
          } elseif ($available===true && in_array($source,$disabled,true)) {
            $disabled=array_values(array_diff($disabled,array($source))); $changed=true;
          }
        }
        foreach ($preferences as $source=>$variant) {
          if (is_int($variant) && (!isset($preferred[$source]) || intval($preferred[$source])!==$variant)) {
            $preferred[$source]=$variant; $changed=true;
          }
        }
        // Only actual attempts update health. Cached skips are not new
        // failures, and do not overwrite the last successful timestamp.
        $health=(array)$account->getConfiguration('api_source_health',array());
        if (is_array($sourceHealth)) {
          foreach ($sourceHealth as $source=>$detail) {
            if (!is_string($source) || !preg_match('/^[a-z_]{1,40}$/',$source) || !is_array($detail)) continue;
            $previous=(array)($health[$source] ?? array());
            $new=array(
              'status'=>strval($detail['status'] ?? 'unknown'),
              'last_attempt'=>strval($detail['last_attempt'] ?? ''),
              'last_success'=>strval($detail['last_success'] ?? ($previous['last_success'] ?? '')),
              'records'=>intval($detail['records'] ?? 0)
            );
            if (isset($detail['error'])) $new['error']=substr(strval($detail['error']),0,120);
            if ($previous!==$new) { $health[$source]=$new; $changed=true; }
          }
        }
        if (is_array($capabilityList) && $capabilityList!==$account->getConfiguration('api_capabilities',array())) {
          $account->setConfiguration('api_capabilities',$capabilityList); $changed=true;
        }
        if (is_bool($isLegacy) && $isLegacy!==$account->getConfiguration('api_is_legacy',null)) {
          $account->setConfiguration('api_is_legacy',$isLegacy); $changed=true;
        }
        if ($changed) {
          $account->setConfiguration('unsupported_api_sources',array_values($disabled));
          $account->setConfiguration('api_endpoint_preferences',$preferred);
          $account->setConfiguration('api_source_health',$health);
          $account->save();
        }
      }
    }
    if (isset($data['state']) && !in_array($action,array('discover','device_refresh','camera_image'),true)) $this->checkAndUpdateCmd('state',$data['state']);
    if (isset($data['online']) && $data['online']!==null) $this->checkAndUpdateCmd('online',$data['online'] ? 1 : 0);
    return $data;
  }
  /** Explicit, non-destructive repair; compatibility alias for old AJAX operation. */
  public function resetDeviceCommands() {
    if ($this->getEqType_name()!=='sectoralarm' || $this->getConfiguration('sector_kind','panel')!=='device' || intval($this->getId())<=0)
      throw new Exception('Réparation réservée aux périphériques Sector Alarm');
    $panel=self::byId(intval($this->getConfiguration('parent_panel',0)));
    if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm' || $panel->getConfiguration('sector_kind','panel')!=='panel'
        || strval($panel->getConfiguration('panel_id',''))!==strval($this->getConfiguration('panel_id','')))
      throw new Exception('Association à la centrale invalide');
    $existing=$this->persistedPanelCommands();
    $originalTypes=array();
    foreach ($existing as $id=>$cmd) $originalTypes[$id]=array($cmd->getType(),$cmd->getSubType());
    $optional=$this->deviceOptionalDefinitions();
    $suppressed=(array)$this->getConfiguration('suppressed_command_ids',array());
    $known=array_merge(array_keys($existing),$suppressed,(array)$this->getConfiguration('device_command_capabilities',array()));
    // Legacy installations already retain normalized source observations. Use field presence,
    // not an old value as a new measurement. No synthetic online or battery values.
    foreach ((array)$this->getConfiguration('api_source_observations',array()) as $observation) {
      $fields=(array)($observation['fields'] ?? array());
      foreach (self::deviceMeasurementFields() as $id=>$spec) foreach ($spec[2] as $key) {
        if (isset($fields[$key]) && is_scalar($fields[$key]) && $fields[$key]!=='') {
          if ($id==='temperature' && !self::validDeviceTemperature($fields[$key])) continue;
          if ($spec[1]==='numeric' && !is_numeric($fields[$key])) continue;
          if ($spec[1]==='binary' && !in_array($fields[$key],array(0,1,'0','1',true,false),true)) continue;
          $known[]=$id;
        }
      }
      if (in_array('open',$known,true)) $known[]='contact_status';
      if (in_array('smoke',$known,true)) $known[]='smoke_status';
    }
    $known=$this->repairableDeviceCapabilities($known,$existing);
    $definitions=$this->deviceBaseDefinitions()+array_intersect_key($optional,array_flip($known));
    $result=array('created'=>0,'corrected'=>0,'unchanged'=>0,'refresh'=>'not_requested');
    foreach ($definitions as $id=>$spec) {
      $status=$this->persistDeviceCommand($id,$spec,$existing[$id] ?? null);
      $result[$status]++;
    }
    // Explicit repair reauthorizes temperature commands, but creation waits
    // for a proven reading if the old capability was never validated.
    $remaining=array_values(array_diff($suppressed,array_keys($definitions),self::temperatureCommandIds()));
    $this->setConfiguration('suppressed_command_ids',$remaining);
    $this->rememberDeviceCapabilities($known);
    $this->save();
    // New instance avoids a stale getCmd() cache for restored info values.
    $fresh=self::byId($this->getId());
    if (!is_object($fresh)) throw new Exception('Périphérique introuvable après réparation');
    foreach (array('serial_no'=>'serial_no','sector_name'=>'remote_label') as $id=>$config) {
      $value=trim(strval($fresh->getConfiguration($config,'')));
      if ($value!=='') $fresh->checkAndUpdateCmd($id,$value);
    }
    $fresh->restoreCameraArchiveState();
    // Validate real persistence and types, not cached PHP objects.
    $persisted=$fresh->persistedPanelCommands();
    foreach ($definitions as $id=>$spec) {
      if (!isset($persisted[$id]) || $persisted[$id]->getType()!==$spec[1] || $persisted[$id]->getSubType()!==$spec[2])
        throw new Exception('Réparation incomplète : '.$id);
    }
    // Complete the inventory with an actual targeted read when available. The local repair
    // has already succeeded and remains valid if the API is unavailable or deferred.
    $result['refresh']='unavailable';
    if ($panel->getIsEnable() && intval($panel->getConfiguration('sector_auth_validated',0))===1
        && $fresh->getIsEnable() && strval($panel->getConfiguration('disable_device_discovery',0))!=='1') {
      try {
        $remote=$fresh->refreshSector();
        $result['refresh']=!empty($remote['deferred'])?'deferred':'ok';
      } catch (Throwable $e) {
        $result['refresh']='failed';
        log::add('sectoralarm','warning','Complément API après réparation périphérique '.$this->getId().' : '.$e->getMessage());
      }
    }
    $fresh=self::byId($this->getId());
    if (!is_object($fresh)) throw new Exception('Périphérique introuvable après réparation');
    $persisted=$fresh->persistedPanelCommands();
    $defs=$fresh->deviceBaseDefinitions()+array_intersect_key($fresh->deviceOptionalDefinitions(),array_flip($fresh->repairableDeviceCapabilities((array)$fresh->getConfiguration('device_command_capabilities',array()),$persisted)));
    $result['created']=0; $result['corrected']=0; $result['unchanged']=0;
    foreach ($defs as $id=>$spec) {
      if ($fresh->isDeviceCommandSuppressed($id)) continue;
      if (!isset($persisted[$id]) || $persisted[$id]->getType()!==$spec[1] || $persisted[$id]->getSubType()!==$spec[2])
        throw new Exception('Réparation incomplète après actualisation : '.$id);
      if (!isset($existing[$id])) $result['created']++;
      elseif ($existing[$id]->getId()!==$persisted[$id]->getId()) throw new Exception('Identifiant de commande modifié pendant la réparation : '.$id);
      else {
        // Existing command objects may have been mutated by persistDeviceCommand().
        // Use the snapshot taken before any modifications below.
        $oldType=$originalTypes[$id];
        if ($oldType!==array($spec[1],$spec[2])) $result['corrected']++; else $result['unchanged']++;
      }
    }
    log::add('sectoralarm','info','Commandes vérifiées périphérique '.$this->getId().' : '.$result['created'].' créées, '.$result['corrected'].' corrigées, '.$result['unchanged'].' conformes ; complément API='.$result['refresh']);
    return $result;
  }
  public function refreshSector() {
    if ($this->getConfiguration('sector_kind','panel')==='device') {
      $id=strval($this->getConfiguration('device_id',''));
      if ($id==='') throw new Exception('Identifiant périphérique manquant');
      $data=$this->callSector('device_refresh');
      if (!empty($data['deferred'])) return $data;
      if (!isset($data['device']) || !is_array($data['device'])) throw new Exception('Périphérique absent de la réponse API');
      if (strcasecmp(strval($data['device']['id'] ?? ''),$id)!==0 || strval($data['panel_id'] ?? '')!==strval($this->getConfiguration('panel_id','')))
        throw new Exception('Identité du périphérique ou de la centrale non confirmée');
      $raw=(array)($data['device']['data'] ?? array());
      $detectedKind=strval($data['device']['kind'] ?? 'unknown');
      if ($detectedKind!=='' && $detectedKind!=='unknown'
        && (!in_array($detectedKind,array('temperature','humidity'),true)
            || in_array($this->getConfiguration('device_type','unknown'),array('unknown','temperature','humidity'),true))
        && $detectedKind!==$this->getConfiguration('device_type','unknown')) {
        $this->setConfiguration('device_type',$detectedKind);
        $this->save();
      }
      $fresh=$data['device'];
      $freshName=trim(strval($fresh['name'] ?? ''));
      if ($freshName!=='' && strval($fresh['name_source'] ?? '')==='label') {
        $this->setConfiguration('remote_name',$freshName);
        $this->setConfiguration('remote_label',trim(strval($fresh['label'] ?? '')));
        $this->setConfiguration('remote_name_source','label');
        $this->save();
        if (!$this->isDeviceCommandSuppressed('sector_name')) $this->checkAndUpdateCmd('sector_name',$freshName);
      }
      if (!empty($data['device']['serial_no']) && !isset($raw['serial_no'])) $raw['serial_no']=strval($data['device']['serial_no']);
      $this->updateDeviceData($raw);
      $this->restoreCameraArchiveState();
      return $data;
    }
    return $this->callSector('status');
  }
}
class sectoralarmCmd extends cmd {
  /**
   * Translate only known default labels and values at widget-render time.
   * The command names, cached values, histories and user customizations stay
   * untouched. Unknown API values pass through exactly as received.
   */
  private function widgetDefaultName($eq) {
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm'
        || strval($this->getDisplay('icon'))!=='') return '';
    $kind=$eq->getConfiguration('sector_kind','panel');
    $id=strval($this->getLogicalId());
    $labels=array();
    if ($kind==='panel') {
      $labels=array(
        'arm'=>'Armement total','partial'=>'Armement partiel','disarm'=>'Désarmement',
        'state'=>'Etat','online'=>'En ligne','error'=>'Erreur','refresh'=>'Rafraîchir'
      );
    } elseif ($kind==='device') {
      $labels=array(
        'refresh'=>'Rafraîchir','serial_no'=>'Numéro de série',
        'sector_name'=>'Nom Sector Alarm','state'=>'État','online'=>'En ligne',
        'connection_status'=>'Connexion','supervision_alarm'=>'Défaut de supervision',
        'device_active'=>'Caméra active (API)','device_bypass'=>'Caméra exclue (API)',
        'temperature'=>'Température','humidity'=>'Humidité','battery_low'=>'Batterie faible',
        'water_leak'=>'Fuite d’eau détectée','contact_status'=>'État contact',
        'smoke_status'=>'État fumée','last_seen'=>'Dernière communication',
        'open'=>'Ouverture','motion'=>'Mouvement','smoke'=>'Fumée détectée',
        'tamper'=>'Sabotage','image'=>'Image (référence)',
        'camera_image_status'=>'Statut image','camera_image_file'=>'Dernière image (fichier)',
        'camera_image_date'=>'Dernière capture reçue','camera_image_count'=>'Images archivées',
        'camera_image_get'=>'Prendre une photo',
        'camera_images_clear'=>'Effacer les photos archivées'
      );
    }
    $source=strval($labels[$id] ?? '');
    $aliases=array(
      'arm'=>array('Armement total','Activer','Arm','Activar'),
      'partial'=>array('Armement partiel','Partial arm','Activación parcial'),
      'disarm'=>array('Désarmement','Désactiver','Disarm','Desactivar')
    );
    return ($source!=='' && in_array(strval($this->getName()),$aliases[$id] ?? array(),true)) ? $source : '';
  }
  private function widgetValueSources($eq) {
    if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm') return array();
    $kind=$eq->getConfiguration('sector_kind','panel');
    $id=strval($this->getLogicalId());
    if ($id==='connection_status') {
      return array(
        'En ligne'=>'En ligne','Hors ligne'=>'Hors ligne','Inconnu'=>'Inconnu',
        'En ligne (estimé)'=>'En ligne (estimé)',
        'Potentiellement en ligne (estimé)'=>'Potentiellement en ligne (estimé)',
        'Hors ligne (estimation non confirmée)'=>'Hors ligne (estimation non confirmée)',
        'Présent dans l’API (radio non confirmée)'=>'Présent dans l’API (radio non confirmée)'
      );
    }
    if ($kind==='panel' && $id==='state') {
      return array(
        'armée'=>'armée','désarmée'=>'désarmée','partielle'=>'partielle',
        'inconnu'=>'inconnu','En ligne'=>'En ligne','Hors ligne'=>'Hors ligne',
        'en ligne'=>'En ligne','hors ligne'=>'Hors ligne'
      );
    }
    if ($kind==='device' && $id==='contact_status') {
      return array('Ouvert'=>'Ouvert','Fermé'=>'Fermé');
    }
    if ($kind==='device' && $id==='smoke_status') {
      return array('Fumée détectée'=>'Fumée détectée','Pas de fumée détectée'=>'Pas de fumée détectée');
    }
    if ($id==='online' && $this->getSubType()==='binary') {
      return array('1'=>'En ligne','0'=>'Hors ligne');
    }
    if ($kind==='panel' && $id==='error') {
      $sources=array();
      foreach (array(400,401,403) as $code) $sources['Compte ou mot de passe refusé (HTTP '.$code.')']='Compte ou mot de passe refusé (HTTP '.$code.')';
      foreach (array(
        'Session expirée (HTTP 401)','Accès refusé (HTTP 403)','Requête refusée (HTTP 400)',
        'Fonction indisponible (HTTP 404)','Délai dépassé (HTTP 408)',
        'Action impossible (HTTP 409)','Service verrouillé (HTTP 423)',
        'Trop de tentatives (HTTP 429)','Service indisponible (HTTP 500)',
        'Service indisponible (HTTP 502)','Service indisponible (HTTP 503)',
        'Service indisponible (HTTP 504)','Erreur Sector Alarm (HTTP 501)'
      ) as $source) $sources[$source]=$source;
      return $sources;
    }
    return array();
  }
  private function localizeWidgetDisplay($widget,$eq,$version) {
    if (!is_array($widget) || !isset($widget['template']) || !is_object($eq)
        || $eq->getEqType_name()!=='sectoralarm'
        || !in_array($version,array('dashboard','mobile'),true)) return $widget;
    $path='plugins/sectoralarm/core/class/sectoralarm.class.php';
    $name=$this->widgetDefaultName($eq);
    if ($name!=='') {
      $translated=translate::exec('{{'.$name.'}}',$path);
      $escaped=htmlspecialchars($translated,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
      $widget['template']=str_replace(array('#name_display#','#name#'),array($escaped,$escaped),$widget['template']);
    }
    $sources=$this->widgetValueSources($eq);
    if (count($sources)===0) return $widget;
    $labels=array();
    foreach ($sources as $raw=>$source) $labels[strval($raw)]=translate::exec('{{'.$source.'}}',$path);
    $encoded=json_encode($labels,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
    if (!is_string($encoded)) return $widget;
    $id=intval($this->getId());
    $widget['template'].='<script>(function(){var id='.$id.',labels='.$encoded.';if(!window.jeedom||!jeedom.cmd||typeof jeedom.cmd.addUpdateFunction!==\'function\')return;jeedom.cmd.addUpdateFunction(id,function(options){var raw=options&&options.value!==undefined?String(options.value):String((options||{}).display_value||\'\');if(!Object.prototype.hasOwnProperty.call(labels,raw))return;var root=document.querySelector(\'.cmd[data-cmd_id="\'+id+\'"]\');var target=root&&(root.querySelector(\'.value\')||root.querySelector(\'.state\'));if(target)target.textContent=labels[raw];});jeedom.cmd.refreshValue([{cmd_id:id,value:\'#value#\',display_value:\'#state#\',valueDate:\'#valueDate#\',collectDate:\'#collectDate#\',alertLevel:\'#alertLevel#\',unit:\'#unite#\'}]);})();</script>';
    return $widget;
  }
  /**
   * Keep Jeedom's native cmd::toHtml() untouched. On some updated equipment,
   * the stored command template may be reset or stale; explicitly resolve
   * our PIN widget for the three protected actions when rendering the tile.
   * Other commands and scenario execution retain Jeedom's own renderer.
   */
  public function getWidgetTemplateCode($_version='dashboard', $_clean=true, $_widgetName='') {
    $version=jeedom::versionAlias($_version);
    if ($this->getType()==='info' && $this->getSubType()==='string'
        && $this->getLogicalId()==='camera_image_file'
        && in_array($version,array('dashboard','mobile'),true)) {
      $eq=$this->getEqLogic();
      if (is_object($eq) && $eq->getEqType_name()==='sectoralarm'
          && $eq->getConfiguration('device_type','')==='camera') {
        $path=dirname(__FILE__).'/../template/'.$version.'/cmd.info.string.photo.html';
        if (is_file($path)) {
          $template=file_get_contents($path);
          $template=translate::exec($template,'plugins/sectoralarm/core/template/'.$version.'/cmd.info.string.photo.html');
          if ($_clean) $template=$this->cleanWidgetCode($template);
          return array('template'=>$template,'isCoreWidget'=>false,
                       'widgetName'=>'sectoralarm::cmd.info.string.photo.html');
        }
      }
    }
    if ($this->getType()==='action' && $this->getSubType()==='other'
        && in_array($this->getLogicalId(),array('arm','partial','disarm'),true)
        && in_array($version,array('dashboard','mobile'),true)) {
      $eq=$this->getEqLogic();
      if (is_object($eq) && $eq->getEqType_name()==='sectoralarm'
          && $eq->getConfiguration('sector_kind','panel')==='panel') {
        // Configured PIN mode: keep Jeedom's native action widget and execute().
        // Its action text must stay neutral: green is often the theme's generic
        // hyperlink color, not an indication that the alarm is armed.
        if ($eq->hasStoredPinMode()) {
          $widget=parent::getWidgetTemplateCode($_version,$_clean,$_widgetName);
          if (is_array($widget) && isset($widget['template'])) {
            $widget['template'].='\n<style>.cmd[data-cmd_id="'.intval($this->getId()).'"] a.action, .cmd[data-cmd_id="'.intval($this->getId()).'"] button.action { color: var(--txt-color, #bfbfbf) !important; text-decoration: none !important; }</style>';
          }
          return $this->localizeWidgetDisplay($widget,$eq,$version);
        }
        $path=dirname(__FILE__).'/../template/'.$version.'/cmd.action.other.pin.html';
        if (is_file($path)) {
          $template=file_get_contents($path);
          $template=translate::exec($template,'plugins/sectoralarm/core/template/'.$version.'/cmd.action.other.pin.html');
          $widget=array('template'=>$template,'isCoreWidget'=>false,
                        'widgetName'=>'sectoralarm::cmd.action.other.pin.html');
          $widget=$this->localizeWidgetDisplay($widget,$eq,$version);
          if ($_clean) $widget['template']=$this->cleanWidgetCode($widget['template']);
          return $widget;
        }
        log::add('sectoralarm','error','Template PIN introuvable pour version '.$version);
        // Do not fall back to an unprotected standard action button.
        return array('template'=>'','isCoreWidget'=>false);
      }
    }
    $widget=parent::getWidgetTemplateCode($_version,$_clean,$_widgetName);
    return $this->localizeWidgetDisplay($widget,$this->getEqLogic(),$version);
  }
  public function execute($_options=array()) {
    $eq=$this->getEqLogic(); $action=$this->getLogicalId();
    if ($action==='refresh') return $eq->refreshSector();
    if ($action==='camera_image_get') {
      log::add('sectoralarm','debug','[CAMERA] Exécution commande '.$this->getId().' équipement '.$eq->getId().' type='.$this->getType().'/'.$this->getSubType());
      try { return $eq->queueCameraImage(); } catch (Throwable $e) { log::add('sectoralarm','warning','[CAMERA] Demande refusée équipement '.$eq->getId().' : '.$e->getMessage()); throw $e; }
    }
    if ($action==='camera_images_clear') return $eq->deleteCameraPhotos();
    if (!in_array($action,array('arm','partial','disarm'),true)) return null;
    // Explicit opt-in only. The caller never supplies a PIN in scenario options.
    if (is_object($eq) && $eq->hasStoredPinMode()) return $eq->executeStoredPinAction($action);
    throw new Exception('Commande protégée : utilisez le pavé PIN sur la tuile Jeedom');
  }
}
