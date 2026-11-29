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
function sectoralarmPhotoScope($eq) {
  $parent=sectoralarm::byId(intval($eq->getConfiguration('parent_panel',0)));
  if (!is_object($parent) || $parent->getEqType_name()!=='sectoralarm'
      || $parent->getConfiguration('sector_kind','panel')!=='panel'
      || strval($parent->getConfiguration('panel_id',''))!==strval($eq->getConfiguration('panel_id','')))
    throw new Exception('Association centrale invalide');
  $namespace=strval($parent->getConfiguration('storage_namespace',''));
  foreach ((array)sectoralarm::byType('sectoralarm') as $other) {
    if (!is_object($other) || intval($other->getId())===intval($parent->getId())
        || $other->getConfiguration('sector_kind','panel')!=='panel') continue;
    if ($namespace===strval($other->getConfiguration('storage_namespace','')))
      throw new Exception('Identifiant de stockage partagé entre centrales');
  }
  return array($namespace,strval($eq->getConfiguration('serial_no','')));
}
