<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function sectoralarm_install() {
  sectoralarm_apply_pin_widgets();
  sectoralarm_add_serial_commands();
  sectoralarm_upgrade_device_commands();
  sectoralarm_cleanup_camera_test_docs();
}

function sectoralarm_update() {
  sectoralarm_apply_pin_widgets();
  sectoralarm_add_serial_commands();
  sectoralarm_upgrade_device_commands();
  sectoralarm_cleanup_camera_test_docs();
}

function sectoralarm_remove() {
  // Do not delete Sector Alarm equipment or credentials on plugin removal automatically.
}

function sectoralarm_apply_pin_widgets() {
  foreach (sectoralarm::byType('sectoralarm') as $panel) {
    if ($panel->getConfiguration('sector_kind','panel') !== 'panel') continue;
    foreach (array('arm','partial','disarm') as $logicalId) {
      $cmd=$panel->getCmd(null,$logicalId);
      if (!is_object($cmd) || $cmd->getType()!=='action' || $cmd->getSubType()!=='other') continue;
      $touched=false;
      if ($cmd->getTemplate('dashboard')!=='sectoralarm::pin') {
        $cmd->setTemplate('dashboard','sectoralarm::pin');
        $touched=true;
      }
      if ($cmd->getTemplate('mobile')!=='sectoralarm::pin') {
        $cmd->setTemplate('mobile','sectoralarm::pin');
        $touched=true;
      }
      if ($touched) $cmd->save();
    }
  }
}

/** Add missing SerialNo info commands to already discovered devices on update. */
function sectoralarm_add_serial_commands() {
  foreach (sectoralarm::byType('sectoralarm') as $device) {
    if ($device->getConfiguration('sector_kind','panel') !== 'device') continue;
    // Respect commands intentionally removed on this device.
    $suppressed=array_map('strval',(array)$device->getConfiguration('suppressed_command_ids',array()));
    if (in_array('serial_no',$suppressed,true)) continue;
    $cmd=$device->getCmd(null,'serial_no');
    if (!is_object($cmd)) {
      $cmd=new sectoralarmCmd();
      $cmd->setEqLogic_id($device->getId());
      $cmd->setLogicalId('serial_no');
      $cmd->setName('Numéro de série');
      $cmd->setType('info');
      $cmd->setSubType('string');
      $cmd->setIsVisible(0);
      $cmd->setIsHistorized(0);
      $cmd->save();
    }
    // Never guess a serial number. It will be populated on discovery/refresh.
    $known=trim(strval($device->getConfiguration('serial_no','')));
    if ($known!=='') $device->checkAndUpdateCmd('serial_no',$known);
  }
}

/** Repair the standard command definitions without removing user data or exclusions. */
function sectoralarm_upgrade_device_commands() {
  foreach (sectoralarm::byType('sectoralarm') as $device) {
    if ($device->getConfiguration('sector_kind','panel')!=='device') continue;
    try {
      $device->upgradeDeviceCommands();
      $fresh=sectoralarm::byId($device->getId());
      if (is_object($fresh)) $fresh->restoreCameraArchiveState();
    } catch (Throwable $e) {
      log::add('sectoralarm','error','Migration des commandes périphérique '.$device->getId().' : '.$e->getMessage());
    }
  }
}

/** One-time and repeatable cleanup; never deletes user photos or other docs. */
function sectoralarm_cleanup_camera_test_docs() {
  $docs=realpath(__DIR__.'/../docs');
  if ($docs===false || !is_dir($docs)) return;
  foreach (glob($docs.'/TEST_CAMERA*') ?: array() as $path) {
    if (!is_file($path) || is_link($path) || dirname($path)!==$docs) continue;
    if (@unlink($path)) log::add('sectoralarm','info','Ancien document de test caméra supprimé : '.basename($path));
  }
}
