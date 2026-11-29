<?php
/** Administrator-only POST export of local photos for one panel or camera. */
require_once dirname(__FILE__).'/../../../../core/php/core.inc.php';
include_file('core','authentification','php');
require_once dirname(__FILE__).'/../class/sectoralarm.class.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
$temp=null;
try {
  if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') throw new Exception('Méthode non autorisée',405);
  if (!isConnect('admin')) throw new Exception('Accès administrateur requis',403);
  $id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);
  if (!$id || $id<1) throw new Exception('Centrale invalide',400);
  $panel=sectoralarm::byId($id);
  if (!is_object($panel) || $panel->getEqType_name()!=='sectoralarm')
    throw new Exception('Équipement introuvable',404);
  $kind=$panel->getConfiguration('sector_kind','panel');
  if ($kind==='panel') {
    $export=$panel->buildPanelPhotoExport();
    $filename='sectoralarm_photos_centrale_'.$id.'_'.date('Ymd_His').'.zip';
  } elseif ($kind==='device' && $panel->getConfiguration('device_type','')==='camera') {
    $export=$panel->buildCameraPhotoExport();
    $filename='sectoralarm_photos_camera_'.$id.'_'.date('Ymd_His').'.zip';
  } else throw new Exception('Équipement non compatible avec les archives photo',400);
  $temp=$export['path'];
  header('Content-Type: application/zip');
  header('Content-Disposition: attachment; filename="'.$filename.'"');
  header('Content-Length: '.intval($export['size']));
  header('X-Sectoralarm-Photo-Count: '.intval($export['count']));
  // End output buffers before streaming binary archive bytes.
  while (ob_get_level()>0) ob_end_clean();
  $stream=fopen($temp,'rb');
  if (!$stream) throw new Exception('Archive temporaire indisponible');
  fpassthru($stream);
  fclose($stream);
} catch (Throwable $e) {
  if (!headers_sent()) {
    http_response_code(($e->getCode()>=400 && $e->getCode()<500)?$e->getCode():500);
    header('Content-Type: text/plain; charset=UTF-8');
  }
  echo 'Téléchargement impossible : '.$e->getMessage();
} finally {
  if ($temp!==null && is_file($temp)) @unlink($temp);
}
