<?php
/** Persistent, per-panel FIFO photo requests. Never persists credentials or image bytes. */
class sectoralarmCameraQueue {
  const JOB_TIMEOUT_SECONDS = 90;
  const CAPACITY = 5; // including one active request
  const RECOVERY_DELAY = 90; // uncertain remote capture after interruption or timeout
  const HISTORY_LIMIT = 30;
  const COOLDOWN_SECONDS = 10;
  private static function directory($namespace) {
    if (!is_string($namespace) || !preg_match('/^[a-f0-9]{32}$/D', $namespace)) throw new Exception('Identifiant centrale de file invalide');
    $root=sectoralarmImageStorage::root();
    $parents=array(dirname($root,2),dirname($root),$root,$root.'/'.$namespace);
    foreach ($parents as $path) {
      if (is_link($path)) throw new Exception('Chemin symbolique interdit');
      if (!is_dir($path) && !@mkdir($path,0700) && !is_dir($path)) throw new Exception('Création de la file photo impossible');
      if (!is_dir($path) || is_link($path)) throw new Exception('Répertoire de file invalide');
    }
    foreach (array(dirname($root,2),$root) as $p) {
      $deny=$p.'/.htaccess';
      if (!is_file($deny)) @file_put_contents($deny,"Require all denied\nDeny from all\n",LOCK_EX);
    }
    return end($parents);
  }
  // Kernel boot identity prevents a cron racing the Jeedom startup hook from replaying old jobs.
  private static function bootIdentity() {
    $id=trim(strval(@file_get_contents('/proc/sys/kernel/random/boot_id')));
    return preg_match('/^[a-f0-9-]{36}$/D',$id)?$id:'';
  }
  private static function transact($namespace,$operation,$write=true) {
    $folder=self::directory($namespace);
    $lock=@fopen($folder.'/.camera_queue.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new Exception('Verrou de file photo impossible');
    try {
      $file=$folder.'/.camera_queue.json';
      if (is_link($file)) throw new Exception('File symbolique interdite');
      $raw=is_file($file)?@file_get_contents($file):'';
      $queue=$raw!==''?json_decode($raw,true):null;
      if (!is_array($queue) || !isset($queue['pending']) || !is_array($queue['pending'])) $queue=array('pending'=>array(),'active'=>null,'last_end'=>0);
      $boot=self::bootIdentity();
      if ($boot!=='' && ($queue['boot_id'] ?? '')!==$boot) {
        $discarded=count($queue['pending'])+(!empty($queue['active'])?1:0);
        foreach ($queue['pending'] as $job) self::record($queue,$job,'cancelled','Redémarrage ou initialisation de la file');
        if (is_array($queue['active'])) self::record($queue,$queue['active'],'cancelled','Redémarrage ou initialisation de la file');
        $queue['pending']=array(); $queue['active']=null;
        $queue['last_end']=0; $queue['not_before']=0; $queue['resume']=$discarded>0 || !empty($queue['resume']);
        $queue['boot_id']=$boot; $write=true;
        if ($discarded && class_exists('log')) log::add('sectoralarm','info','[CAMERA] File vidée après redémarrage/initialisation : '.$discarded.' demande(s)');
      }
      $result=$operation($queue);
      if (!$write) return $result;
      $temp=$folder.'/.queue_'.bin2hex(random_bytes(12)).'.tmp';
      $json=json_encode($queue,JSON_UNESCAPED_SLASHES);
      if ($json===false || @file_put_contents($temp,$json,LOCK_EX)===false || !@rename($temp,$file)) {
        @unlink($temp); throw new Exception('Sauvegarde file photo impossible');
      }
      @chmod($file,0600);
      return $result;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
  }
  /** The execution lock must be held until the entire worker exits. */
  public static function withWorker($namespace,$operation) {
    $folder=self::directory($namespace);
    $lock=@fopen($folder.'/.camera_worker.lock','c');
    if (!$lock) throw new Exception('Verrou exécution photo impossible');
    if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return false; }
    try { $operation(); return true; }
    finally { flock($lock,LOCK_UN); fclose($lock); }
  }
  // Separate locks: ordinary API operations, and priority alarm commands.
  public static function lock($namespace,$kind,$blocking=false) {
    if (!in_array($kind,array('api','priority'),true)) throw new Exception('Verrou invalide');
    $h=fopen(self::directory($namespace).'/.camera_'.$kind.'.lock','c');
    if (!$h) throw new Exception('Verrou API indisponible');
    if (!flock($h,LOCK_EX|($blocking?0:LOCK_NB))) { fclose($h); return false; }
    return $h;
  }
  public static function unlock($h) { if (is_resource($h)) { flock($h,LOCK_UN); fclose($h); } }
  public static function busy($q) { return !empty($q['active']) || !empty($q['pending']) || intval($q['not_before'] ?? 0)>time(); }
  public static function priorityBusy($namespace) {
    $h=self::lock($namespace,'priority'); if (!$h) return true; self::unlock($h); return false;
  }
  public static function cancel($namespace,$reason) {
    return self::transact($namespace,function(&$q) use($reason) {
      $jobs=$q['pending'];
      foreach ($jobs as $job) self::record($q,$job,'cancelled',$reason);
      $q['pending']=array();
      if (is_array($q['active'])) $q['active']['cancelled']=true;
      $q['last_end']=0; $q['not_before']=0; $q['resume']=true;
      return $jobs;
    });
  }
  public static function resumed($namespace) {
    self::transact($namespace,function(&$q) { if (!self::busy($q)) $q['resume']=false; });
  }
  private static function record(&$q,$job,$status,$message='') {
    $job['ended']=time(); $job['status']=$status; $job['message']=$message;
    $q['history'][]=$job;
    $q['history']=array_slice($q['history'],-self::HISTORY_LIMIT);
  }
  /** Only called by the owner of the execution lock. */
  public static function recover($namespace) {
    self::transact($namespace,function(&$q) {
      if (is_array($q['active'])) {
        self::record($q,$q['active'],!empty($q['active']['cancelled'])?'cancelled':'interrupted','Traitement interrompu ; résultat distant inconnu');
        $cancelled=!empty($q['active']['cancelled']);
        $q['active']=null; $q['last_end']=$cancelled?0:time();
        $q['not_before']=$cancelled?0:time()+self::RECOVERY_DELAY; $q['resume']=true;
      }
    });
  }
  public static function enqueue($namespace,$eqId) {
    return self::transact($namespace,function(&$q) use($eqId) {
      if (is_array($q['active']) && intval($q['active']['eq_id'] ?? 0)===$eqId) return array('status'=>'duplicate','position'=>0);
      foreach ($q['pending'] as $index=>$item) if (intval($item['eq_id'] ?? 0)===$eqId) return array('status'=>'duplicate','position'=>$index+1);
      $size=count($q['pending'])+(is_array($q['active'])?1:0);
      if ($size>=self::CAPACITY) return array('status'=>'full','count'=>$size);
      $q['resume']=true;
      $q['pending'][]=array('id'=>bin2hex(random_bytes(12)),'eq_id'=>$eqId,'created'=>time());
      return array('status'=>'queued','position'=>count($q['pending']),'count'=>$size+1);
    });
  }
  public static function reserve($namespace) {
    return self::transact($namespace,function(&$q) {
      if (is_array($q['active']) || empty($q['pending']) || time()<max(intval($q['last_end'] ?? 0)+self::COOLDOWN_SECONDS,intval($q['not_before'] ?? 0))) return null;
      $item=array_shift($q['pending']);
      $item['started']=time(); $q['active']=$item;
      return $item;
    });
  }
  public static function complete($namespace,$id,$status,$message='') {
    self::transact($namespace,function(&$q) use($id,$status,$message) {
      if (is_array($q['active']) && ($q['active']['id'] ?? '')===$id) {
        if (!empty($q['active']['cancelled'])) { $status='cancelled'; $message='Changement du mode d’armement'; }
        self::record($q,$q['active'],$status,$message);
        $q['active']=null;
        // No remote request was made for a skipped job: preserve the prior cooldown.
        if ($status==='cancelled') { $q['last_end']=0; $q['not_before']=0; }
        elseif ($status!=='skipped') {
          $q['last_end']=time();
          $q['not_before']=time()+(in_array($status,array('error','accepted','timeout'),true)?self::RECOVERY_DELAY:self::COOLDOWN_SECONDS);
        }
      }
      return true;
    });
  }
  public static function positions($namespace) {
    return self::transact($namespace,function(&$q) {
      return array('active'=>$q['active'],'pending'=>$q['pending'],'history'=>$q['history'] ?? array(),'resume'=>!empty($q['resume']),'not_before'=>max(intval($q['last_end'] ?? 0)+self::COOLDOWN_SECONDS,intval($q['not_before'] ?? 0))); 
    },false);
  }
}
