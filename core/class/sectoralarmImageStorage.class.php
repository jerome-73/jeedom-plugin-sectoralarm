<?php
/** Local image archive for Sector Alarm. No external API/network access here. */
class sectoralarmImageStorage {
  public static function root() {
    return dirname(__FILE__,5).'/data/sectoralarm/installations';
  }
  private static function safeDirectory($path) {
    if (is_link($path)) throw new Exception('Lien symbolique interdit dans le stockage des images');
    if (file_exists($path)) {
      if (!is_dir($path)) throw new Exception('Chemin de stockage non répertoire');
    } elseif (!@mkdir($path,0700)) {
      // A concurrent process may have created it.
      if (!is_dir($path) || is_link($path)) throw new Exception('Création du dossier images impossible');
    }
    @chmod($path,0700);
    if (!is_writable($path)) throw new Exception('Dossier images non accessible en écriture');
  }
  /** Only call from a verified camera eqLogic scoped to a verified panel. */
  public static function save($namespace,$serial,$contents) {
    if (!is_string($namespace) || !preg_match('/^[a-f0-9]{32}$/D',$namespace))
      throw new Exception('Identifiant de stockage installation invalide');
    if (!is_string($serial) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$serial))
      throw new Exception('Numéro de série caméra invalide');
    if (!is_string($contents) || strlen($contents)<32 || strlen($contents)>5*1024*1024)
      throw new Exception('Taille image invalide (maximum 5 Mio)');
    $jpeg=strncmp($contents,"\xff\xd8\xff",3)===0 && substr($contents,-2)==="\xff\xd9";
    $png=substr($contents,0,8)==="\x89PNG\r\n\x1a\n" && substr($contents,-8,4)==='IEND';
    if (!$jpeg && !$png) throw new Exception('Seules les images JPEG et PNG sont acceptées');
    $extension=$jpeg?'jpg':'png';
    $root=self::root();
    $pluginData=dirname($root); // .../data/sectoralarm
    $jeedomData=dirname($pluginData); // .../data
    if (is_link($jeedomData) || !is_dir($jeedomData)) {
      throw new Exception('Répertoire de données Jeedom invalide');
    }
    self::safeDirectory($pluginData);
    self::safeDirectory($root);
    // Apache is commonly used by Jeedom. Deny web reads; no direct image URL.
    foreach (array($pluginData,$root) as $protected) {
      $deny=$protected.'/.htaccess';
      if (!file_exists($deny)) @file_put_contents($deny,"Require all denied\nDeny from all\n",LOCK_EX);
    }
    $installation=$root.'/'.$namespace;
    self::safeDirectory($installation);
    self::safeDirectory($installation.'/cameras');
    $folder=$installation.'/cameras/'.$serial;
    self::safeDirectory($folder);
    // Serialize saves/pruning per installation and camera, including concurrent Jeedom actions.
    $lock=fopen($folder.'/.archive.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new Exception('Verrouillage archive images impossible');
    try {
      $items=self::imageFiles($folder);
      $sha=hash('sha256',$contents);
      foreach ($items as $existing) {
        if (hash_file('sha256',$existing)===$sha) {
          // Do not create an 11th image when the API returns the same last picture.
          $old=basename($existing);
          return array('filename'=>$old,'relative_path'=>'cameras/'.$serial.'/'.$old,
                       'sha256'=>$sha,'size'=>strlen($contents),'format'=>pathinfo($old,PATHINFO_EXTENSION),
                       'duplicate'=>true,'count'=>count($items));
        }
      }
    $now=microtime(true);
    $name=gmdate('Ymd_His',(int)$now).'_'.sprintf('%06d',((int)round(($now-floor($now))*1000000))%1000000).'_'.bin2hex(random_bytes(12)).'.'.$extension;
    $temp=$folder.'/.'.bin2hex(random_bytes(16)).'.tmp';
    $handle=@fopen($temp,'x');
    if (!$handle) throw new Exception('Création du fichier temporaire impossible');
    try {
      @chmod($temp,0600);
      $size=strlen($contents); $written=0;
      while ($written<$size) {
        $count=fwrite($handle,substr($contents,$written));
        if ($count===false || $count===0) throw new Exception('Écriture image incomplète');
        $written+=$count;
      }
      fflush($handle);
      fclose($handle); $handle=null;
      if (!@rename($temp,$folder.'/'.$name)) throw new Exception('Archivage image impossible');
    } finally {
      if (is_resource($handle)) fclose($handle);
      if (file_exists($temp)) @unlink($temp);
    }
      $files=self::imageFiles($folder);
      // Oldest archived files are deleted only after successful atomic write.
      while (count($files)>10) {
        $oldest=array_shift($files);
        if (!@unlink($oldest)) throw new Exception('Image enregistrée, mais suppression ancienne image impossible');
      }
      return array('filename'=>$name,'relative_path'=>'cameras/'.$serial.'/'.$name,
                   'sha256'=>$sha,'size'=>strlen($contents),'format'=>$extension,
                   'duplicate'=>false,'count'=>count($files));
    } finally {
      flock($lock,LOCK_UN);
      fclose($lock);
    }
  }
  /** Filenames from private archive, ordered newest first. Never returns a public filesystem path. */
  public static function listImages($namespace,$serial) {
    if (!is_string($namespace) || !preg_match('/^[a-f0-9]{32}$/D',$namespace)
        || !is_string($serial) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$serial))
      throw new Exception('Identifiant archive photo invalide');
    $root=self::root();
    $folder=$root.'/'.$namespace.'/cameras/'.$serial;
    // Refuse symlinks at every private path segment.
    foreach (array(dirname($root,2),dirname($root),$root,$root.'/'.$namespace,
                   $root.'/'.$namespace.'/cameras',$folder) as $dir) {
      if (is_link($dir)) throw new Exception('Chemin symbolique interdit');
      if (!is_dir($dir)) return array();
    }
    $files=self::imageFiles($folder);
    rsort($files,SORT_STRING);
    return array_map('basename',$files);
  }
  public static function readImage($namespace,$serial,$filename) {
    $names=self::listImages($namespace,$serial);
    if ($filename==='latest') $filename=count($names) ? $names[0] : '';
    if (!in_array($filename,$names,true)) throw new Exception('Image introuvable');
    $path=self::root().'/'.$namespace.'/cameras/'.$serial.'/'.$filename;
    if (!is_file($path) || is_link($path)) throw new Exception('Fichier image non disponible');
    $bytes=@file_get_contents($path);
    if (!is_string($bytes) || strlen($bytes)<32 || strlen($bytes)>5*1024*1024)
      throw new Exception('Image invalide');
    return array('bytes'=>$bytes,'mime'=>substr($bytes,0,3)==="\xff\xd8\xff"?'image/jpeg':'image/png',
                 'filename'=>$filename);
  }
  /** Delete one archived image or all photos for a single physical camera. */
  public static function deleteImages($namespace,$serial,$filename=null) {
    // listImages validates all identifiers and private path segments.
    $names=self::listImages($namespace,$serial);
    if ($filename!==null && !in_array($filename,$names,true)) throw new Exception('Photo introuvable dans cette caméra');
    if (!$names) return 0;
    $folder=self::root().'/'.$namespace.'/cameras/'.$serial;
    $lock=@fopen($folder.'/.archive.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new Exception('Verrouillage de suppression impossible');
    try {
      // Recheck names while holding the same lock used for image writes.
      $current=self::listImages($namespace,$serial);
      if ($filename!==null && !in_array($filename,$current,true)) throw new Exception('Photo déjà supprimée');
      $targets=$filename===null ? $current : array($filename);
      $deleted=0;
      foreach ($targets as $name) {
        $path=$folder.'/'.$name;
        if (!is_file($path) || is_link($path) || !@unlink($path))
          throw new Exception('Impossible de supprimer la photo '.$name);
        $deleted++;
      }
      return $deleted;
    } finally {
      flock($lock,LOCK_UN); fclose($lock);
    }
  }
  /** Delete all camera images within exactly one installation, including orphan archives. */
  public static function deleteInstallationImages($namespace) {
    if (!is_string($namespace) || !preg_match('/^[a-f0-9]{32}$/D',$namespace))
      throw new Exception('Identifiant installation invalide');
    $cameras=self::root().'/'.$namespace.'/cameras';
    if (is_link($cameras) || is_link(dirname($cameras))) throw new Exception('Chemin symbolique interdit');
    if (!is_dir($cameras)) return 0;
    $deleted=0;
    foreach (new DirectoryIterator($cameras) as $folder) {
      if ($folder->isDot() || !$folder->isDir() || $folder->isLink()) continue;
      $serial=$folder->getFilename();
      if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$serial)) continue;
      $deleted+=self::deleteImages($namespace,$serial);
    }
    return $deleted;
  }
  /** Prepare a private ZIP containing every archived photo for this installation.
   * The caller owns the temporary file and must unlink it after transfer.
   * No file is ever placed in a web-accessible directory.
   */
  public static function buildInstallationPhotoZip($namespace) {
    if (!is_string($namespace) || !preg_match('/^[a-f0-9]{32}$/D',$namespace))
      throw new Exception('Identifiant installation invalide');
    if (!class_exists('ZipArchive')) throw new Exception('Extension PHP ZIP indisponible');
    $root=self::root();
    $cameras=$root.'/'.$namespace.'/cameras';
    foreach (array(dirname($root,2),dirname($root),$root,$root.'/'.$namespace,$cameras) as $dir) {
      if (is_link($dir)) throw new Exception('Lien symbolique interdit');
      if (!is_dir($dir)) throw new Exception('Aucune archive photo à télécharger');
    }
    $tmp=tempnam(sys_get_temp_dir(),'sa_photos_');
    if ($tmp===false) throw new Exception('Création temporaire ZIP impossible');
    @chmod($tmp,0600);
    $zip=new ZipArchive();
    $opened=false;
    try {
      if ($zip->open($tmp,ZipArchive::OVERWRITE)!==true) throw new Exception('Ouverture ZIP impossible');
      $opened=true;
      $count=0;
      foreach (new DirectoryIterator($cameras) as $folder) {
        if ($folder->isDot() || !$folder->isDir() || $folder->isLink()) continue;
        $serial=$folder->getFilename();
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$serial)) continue;
        // listImages rejects symlinks and retains the exact archive naming rules.
        foreach (self::listImages($namespace,$serial) as $filename) {
          $file=$folder->getPathname().'/'.$filename;
          if (!is_file($file) || is_link($file)
              || !$zip->addFile($file,'cameras/'.$serial.'/'.$filename))
            throw new Exception('Photo indisponible pendant la préparation : '.$filename);
          $count++;
        }
      }
      if (!$count) throw new Exception('Aucune photo archivée à télécharger');
      if (!$zip->close()) throw new Exception('Finalisation ZIP impossible');
      $opened=false;
      if (!is_file($tmp) || filesize($tmp)<22) throw new Exception('ZIP photo vide ou invalide');
      return array('path'=>$tmp,'count'=>$count,'size'=>filesize($tmp));
    } catch (Throwable $error) {
      if ($opened) $zip->close();
      @unlink($tmp);
      throw $error;
    }
  }

  /** Build a ZIP exclusively for one camera inside a validated installation. */
  public static function buildCameraPhotoZip($namespace,$serial) {
    // listImages validates namespace/serial and rejects symbolic links on the full path.
    $names=self::listImages($namespace,$serial);
    if (!$names) throw new Exception('Aucune photo archivée pour cette caméra');
    if (!class_exists('ZipArchive')) throw new Exception('Extension PHP ZIP indisponible');
    $folder=self::root().'/'.$namespace.'/cameras/'.$serial;
    $tmp=tempnam(sys_get_temp_dir(),'sa_camera_');
    if ($tmp===false) throw new Exception('Création temporaire ZIP impossible');
    @chmod($tmp,0600);
    $zip=new ZipArchive(); $opened=false;
    try {
      if ($zip->open($tmp,ZipArchive::OVERWRITE)!==true) throw new Exception('Ouverture ZIP impossible');
      $opened=true;
      foreach ($names as $filename) {
        $file=$folder.'/'.$filename;
        if (!is_file($file) || is_link($file) || !$zip->addFile($file,'photos/'.$filename))
          throw new Exception('Photo indisponible pendant la préparation : '.$filename);
      }
      if (!$zip->close()) throw new Exception('Finalisation ZIP impossible');
      $opened=false;
      if (!is_file($tmp) || filesize($tmp)<22) throw new Exception('ZIP photo vide ou invalide');
      return array('path'=>$tmp,'count'=>count($names),'size'=>filesize($tmp));
    } catch (Throwable $error) {
      if ($opened) $zip->close();
      @unlink($tmp);
      throw $error;
    }
  }

  /** Count actual archived photos for a single installation, including orphan camera folders.
   * This read-only scan never creates directories and ignores locks/temp files.
   */
  public static function countInstallationImages($namespace) {
    if (!is_string($namespace) || !preg_match('/^[a-f0-9]{32}$/D',$namespace))
      throw new Exception('Identifiant installation invalide');
    $root=self::root();
    $cameras=$root.'/'.$namespace.'/cameras';
    foreach (array(dirname($root,2),dirname($root),$root,$root.'/'.$namespace,$cameras) as $dir) {
      if (is_link($dir)) throw new Exception('Chemin symbolique interdit');
      if (!is_dir($dir)) return 0;
    }
    $count=0;
    foreach (new DirectoryIterator($cameras) as $folder) {
      if ($folder->isDot() || !$folder->isDir() || $folder->isLink()) continue;
      $serial=$folder->getFilename();
      if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$serial)) continue;
      $count+=count(self::imageFiles($folder->getPathname()));
    }
    return $count;
  }
  /** Count ONLY regular archived pictures: ignore lock and temp files, reject symlinks. */
  private static function imageFiles($folder) {
    $files=array();
    foreach (new DirectoryIterator($folder) as $file) {
      if (!$file->isFile() || $file->isLink()) continue;
      if (!preg_match('/^\d{8}_\d{6}_(?:\d{6}_)?[a-f0-9]{24}\.(jpg|png)$/D',$file->getFilename())) continue;
      $files[]=$file->getPathname();
    }
    // filenames start with UTC timestamp and a random unique suffix.
    sort($files,SORT_STRING);
    return $files;
  }
}
