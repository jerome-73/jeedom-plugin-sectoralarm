<?php
// CLI only: never expose a worker entry point through HTTP.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__FILE__).'/../../../../core/php/core.inc.php';
require_once dirname(__FILE__).'/../class/sectoralarm.class.php';
try {
  if (isset($argv[2])) {
    $panel=sectoralarm::byId(intval($argv[1]));
    $camera=sectoralarm::byId(intval($argv[2]));
    if (!is_object($panel) || !is_object($camera) || $panel->getEqType_name()!=='sectoralarm'
        || $camera->getEqType_name()!=='sectoralarm' || !$panel->getIsEnable() || !$camera->getIsEnable()
        || $panel->getConfiguration('sector_kind','panel')!=='panel'
        || intval($panel->getConfiguration('sector_auth_validated',0))!==1
        || intval($camera->getConfiguration('parent_panel',0))!==intval($panel->getId())
        || strval($camera->getConfiguration('panel_id',''))!==strval($panel->getConfiguration('panel_id','')))
      throw new Exception('Contexte de capture invalide');
    putenv('SECTOR_CAMERA_DEADLINE='.intval($argv[3] ?? time()+sectoralarmCameraQueue::JOB_TIMEOUT_SECONDS));
    $namespace=$panel->cameraQueueNamespace();
    $q=sectoralarmCameraQueue::positions($namespace);
    if (empty($q['active']) || intval($q['active']['eq_id'])!==intval($camera->getId()) || !empty($q['active']['cancelled'])) {
      echo json_encode(array('status'=>'cancelled','message'=>'Commande alarme prioritaire')); exit(0);
    }
    $result=$camera->retrieveCameraImage();
    if (!empty($result['capture_skipped'])) {
      $panel->checkAndUpdateCmd('state',$result['state'] ?? 'inconnu');
      echo json_encode(array('status'=>'skipped','reason'=>'arming_required','message'=>'Activation totale requise')); exit(0);
    }
    echo json_encode(array('status'=>!empty($result['capture_accepted']) && empty($result['image_received'])?'accepted':'success','message'=>'')); exit(0);
  }
  sectoralarm::runCameraWorker(intval($argv[1] ?? 0));
}
catch (Throwable $e) { log::add('sectoralarm','error','[CAMERA] Worker : '.$e->getMessage()); if (isset($argv[2])) echo json_encode(array('status'=>$e->getCode()===125?'timeout':'error','message'=>substr($e->getMessage(),0,180)),JSON_INVALID_UTF8_SUBSTITUTE); exit(1); }
