<?php
require_once __DIR__.'/camera_access.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
try {
  $eq=sectoralarmPhotoCamera();
  list($namespace,$serial)=$eq->validatedCameraPhotoScope();
  $file=isset($_GET['file']) && is_string($_GET['file']) ? $_GET['file'] : 'latest';
  if ($file!=='latest' && !preg_match('/^\d{8}_\d{6}_(?:\d{6}_)?[a-f0-9]{24}\.(?:jpg|png)$/D',$file)) {
    http_response_code(400); exit;
  }
  $result=sectoralarmImageStorage::readImage($namespace,$serial,$file);
  header('Content-Type: '.$result['mime']);
  // Explicit attachment mode for an individual archive photo, same authenticated scope.
  $download=isset($_GET['download']) && $_GET['download']==='1';
  header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.$result['filename'].'"');
  header('Content-Length: '.strlen($result['bytes']));
  echo $result['bytes'];
} catch (Throwable $e) { http_response_code(404); }
