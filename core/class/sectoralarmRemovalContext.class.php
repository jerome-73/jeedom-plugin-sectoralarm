<?php
/**
 * Temporary per-PHP-request deletion policy.
 *
 * IMPORTANT: Never declare this state on sectoralarm (extends eqLogic):
 * Jeedom's persistence layer can mistake additional properties for SQL columns.
 * This helper is independent of eqLogic and has no persistence of its own.
 */
final class sectoralarmRemovalContext {
  private static $preservePhotosByPanel = array();

  public static function setPreservePhotos($panelId) {
    self::$preservePhotosByPanel[intval($panelId)] = true;
  }

  public static function shouldPreservePhotos($panelId) {
    return !empty(self::$preservePhotosByPanel[intval($panelId)]);
  }

  public static function clear($panelId) {
    unset(self::$preservePhotosByPanel[intval($panelId)]);
  }
}
