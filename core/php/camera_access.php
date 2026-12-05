<?php
require_once dirname(__FILE__).'/../../../../core/php/core.inc.php';
include_file('core','authentification','php');
require_once dirname(__FILE__).'/../class/sectoralarmImageStorage.class.php';
function sectoralarmPhotoCamera() {
  if (($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='GET') { http_response_code(405); exit; }
  if (!isConnect()) { http_response_code(403); exit; }
  $id=filter_input(INPUT_GET,'eq_id',FILTER_VALIDATE_INT);
  if (!$id || $id<1) { http_response_code(400); exit; }
  $eq=sectoralarm::byId($id);
  if (!is_object($eq) || $eq->getEqType_name()!=='sectoralarm'
      || $eq->getConfiguration('sector_kind','panel')!=='device'
      || $eq->getConfiguration('device_type','')!=='camera'
      || (!$eq->getIsEnable())
      || (!isConnect('admin') && !$eq->hasRight('r'))) { http_response_code(403); exit; }
  return $eq;
}
