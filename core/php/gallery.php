<?php
require_once __DIR__.'/camera_access.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
try {
  $eq=sectoralarmPhotoCamera();
  list($namespace,$serial)=$eq->validatedCameraPhotoScope();
  $files=sectoralarmImageStorage::listImages($namespace,$serial);
} catch (Throwable $e) { http_response_code(404); exit; }
function galleryEscape($str) { return htmlspecialchars(strval($str),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function galleryTranslate($source) { return translate::exec('{{'.$source.'}}','plugins/sectoralarm/core/php/gallery.php'); }
$prefix='photo.php?eq_id='.intval($eq->getId()).'&file=';
echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.galleryEscape(galleryTranslate('Photos Sector Alarm')).'</title><style>body{font:15px sans-serif;background:#171a1d;color:#f6f6f6;margin:20px}h1{font-size:21px}small{color:#ccc}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.photo{border:1px solid #444;border-radius:var(--border-radius, 0px);padding:9px;background:#262b30}.photo img{width:100%;height:190px;object-fit:contain;background:#000;border-radius:var(--border-radius, 0px)}.photo a{color:#b8d8ff}.photo div{margin-top:9px;word-wrap:break-word}</style></head><body>';
echo '<h1>'.galleryEscape(galleryTranslate('Photos')).' — '.galleryEscape($eq->getName()).'</h1><p>'.count($files).' / 10 '.galleryEscape(galleryTranslate('images retained — newest first')).'</p><div class="grid">';
foreach ($files as $f) {
  $stamp=substr($f,0,8).' '.substr($f,9,2).':'.substr($f,11,2).':'.substr($f,13,2).' UTC';
  $url=galleryEscape($prefix.rawurlencode($f));
  echo '<div class="photo"><a href="'.$url.'" target="_blank" rel="noopener"><img loading="lazy" src="'.$url.'" alt="'.galleryEscape(galleryTranslate('Photo taken at')).' '.galleryEscape($stamp).'"></a><div>'.galleryEscape($stamp).' · <a href="'.$url.'" target="_blank" rel="noopener">'.galleryEscape(galleryTranslate('Open')).'</a> · <a href="'.$url.'&amp;download=1" download="'.galleryEscape($f).'">'.galleryEscape(galleryTranslate('Download')).'</a></div></div>';
}
echo '</div></body></html>';
