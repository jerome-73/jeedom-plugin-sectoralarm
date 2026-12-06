<?php
/** Sector Alarm mobile gallery: standalone, session-authenticated Jeedom view. */
require_once __DIR__.'/camera_access.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; connect-src 'self'; base-uri 'none'; form-action 'none'");
try {
  $eq=sectoralarmPhotoCamera();
  list($namespace,$serial)=$eq->validatedCameraPhotoScope();
  $files=sectoralarmImageStorage::listImages($namespace,$serial);
} catch (Throwable $e) { http_response_code(403); exit(translate::exec('{{Accès aux photographies indisponible}}','plugins/sectoralarm/core/php/gallery_mobile.php')); }
$eqId=intval($eq->getId());
$selected=strval($_GET['file']??'');
if ($selected==='latest') $selected=$files[0]??'';
if ($selected!=='' && !in_array($selected,$files,true)) $selected='';
function saMobileHtml($value){return htmlspecialchars(strval($value),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function saMobileTranslate($source){return translate::exec('{{'.$source.'}}','plugins/sectoralarm/core/php/gallery_mobile.php');}
function saMobileText($source){return saMobileHtml(saMobileTranslate($source));}
function saMobileJs($source){return json_encode(saMobileTranslate($source),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
$photoBase='photo.php?eq_id='.$eqId.'&file=';
$canDelete=isConnect('admin');
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,viewport-fit=cover"><meta name="theme-color" content="#15191c"><title><?php echo saMobileText('Photos Sector Alarm'); ?></title>
<style>
:root{color-scheme:dark;--sa-radius:var(--border-radius, 0px);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}html,body{margin:0;min-height:100%;background:#15191c;color:#f3f5f7}button{font:inherit;cursor:pointer;touch-action:manipulation}button:disabled{opacity:.35}button:focus-visible{outline:2px solid #80aeff;outline-offset:2px}[hidden]{display:none!important}
.sa-page{height:100vh;height:100dvh;display:flex;flex-direction:column;overflow:hidden;padding-top:env(safe-area-inset-top,0px);padding-bottom:env(safe-area-inset-bottom,0px)}
.sa-top{display:flex;flex:0 0 auto;align-items:center;gap:9px;padding:12px;min-height:60px;border-bottom:1px solid #ffffff25}.sa-top .sa-title{flex:1;min-width:0;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.sa-muted{color:#b9c1cc;font-size:12px}.sa-btn{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;border:1px solid #ffffff3b;border-radius:var(--sa-radius);background:#333941;color:inherit;padding:10px 13px;min-height:44px;min-width:44px}.sa-btn-danger{background:#8a292e;border-color:#bd4b51}.sa-grid{flex:1 1 auto;min-height:0;overflow-y:auto;padding:12px;display:grid;align-content:start;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;-webkit-overflow-scrolling:touch}.sa-thumb{border:1px solid #ffffff27;border-radius:var(--sa-radius);padding:7px;min-width:0;background:#232930}.sa-thumb-open{display:block;border:0;padding:0;background:transparent;width:100%;color:inherit}.sa-thumb img{width:100%;aspect-ratio:4/3;object-fit:contain;background:#080b0d;border-radius:var(--sa-radius)}.sa-thumb time{display:block;font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding:6px 2px}.sa-thumb-actions{display:flex;justify-content:center;gap:8px;flex-wrap:wrap}.sa-thumb-actions .sa-btn{min-height:38px;font-size:12px;padding:5px 12px}.sa-view{flex:1 1 auto;min-height:0;display:flex;flex-direction:column}.sa-canvas{flex:1 1 auto;min-height:0;position:relative;overflow:hidden;background:#07090b;touch-action:none;display:flex;align-items:center;justify-content:center}.sa-canvas img{display:block;max-width:100%;max-height:100%;width:100%;height:100%;object-fit:contain;user-select:none;-webkit-user-select:none;-webkit-user-drag:none;transform-origin:center center;pointer-events:none}.sa-controls{display:flex;flex:0 0 auto;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;border-top:1px solid #ffffff25}.sa-controls .sa-btn{font-size:20px;min-width:52px;min-height:48px}.sa-controls .sa-counter{font-weight:600;font-size:13px;white-space:nowrap}.sa-zoom{display:flex;align-items:center;justify-content:center;gap:14px;padding:0 12px 12px;flex:0 0 auto}.sa-zoom .sa-btn{min-height:44px}.sa-zoom-output{min-width:46px;text-align:center}.sa-hint{padding:6px 12px;text-align:center;color:#aeb8c2;font-size:12px}.sa-empty{padding:25px;text-align:center;color:#bbc3cc}
@media(min-width:650px){.sa-grid{grid-template-columns:repeat(auto-fill,minmax(190px,1fr))}.sa-page{max-width:1000px;margin:0 auto;border-left:1px solid #ffffff22;border-right:1px solid #ffffff22}}
</style></head><body><div class="sa-page" id="saMobileGallery" data-camera-id="<?php echo $eqId; ?>" data-selected="<?php echo saMobileHtml($selected); ?>">
<header class="sa-top"><button type="button" class="sa-btn" id="saBack" aria-label="<?php echo saMobileText('Retour'); ?>">←</button><div class="sa-title"><?php echo saMobileHtml($eq->getName()); ?><div class="sa-muted"><span id="saCount"><?php echo count($files); ?></span> / 10 photos</div></div><button type="button" class="sa-btn" id="saShowGrid" hidden><?php echo saMobileText('Galerie'); ?></button></header>
<div class="sa-grid" id="saGrid">
<?php foreach($files as $file): $url=$photoBase.rawurlencode($file); $date=substr($file,0,8).' '.substr($file,9,2).':'.substr($file,11,2).':'.substr($file,13,2); ?>
  <article class="sa-thumb" data-file="<?php echo saMobileHtml($file); ?>"><button type="button" class="sa-thumb-open" aria-label="<?php echo saMobileText('Afficher la photo'); ?>"><img src="<?php echo saMobileHtml($url); ?>" loading="lazy" alt="<?php echo saMobileText('Photo caméra'); ?>"><time><?php echo saMobileHtml($date); ?></time></button><div class="sa-thumb-actions"><a class="sa-btn sa-download" href="<?php echo saMobileHtml($url.'&download=1'); ?>" download="<?php echo saMobileHtml($file); ?>"><?php echo saMobileText('Télécharger'); ?></a><?php if ($canDelete): ?><button type="button" class="sa-btn sa-btn-danger sa-delete"><?php echo saMobileText('Supprimer'); ?></button><?php endif; ?></div></article>
<?php endforeach; ?>
</div>
<div class="sa-view" id="saView" hidden><div class="sa-canvas" id="saCanvas"><img id="saLarge" alt="<?php echo saMobileText('Photographie Sector Alarm'); ?>" draggable="false"></div><div class="sa-controls"><button type="button" class="sa-btn" id="saPrev" aria-label="<?php echo saMobileText('Photo précédente'); ?>">‹</button><span class="sa-counter" id="saPosition"></span><button type="button" class="sa-btn" id="saNext" aria-label="<?php echo saMobileText('Photo suivante'); ?>">›</button></div><div class="sa-zoom"><button type="button" class="sa-btn" id="saMinus" aria-label="<?php echo saMobileText('Dézoomer'); ?>">−</button><span class="sa-zoom-output" id="saScale">1,0×</span><button type="button" class="sa-btn" id="saPlus" aria-label="<?php echo saMobileText('Zoomer'); ?>">+</button><button type="button" class="sa-btn" id="saReset"><?php echo saMobileText('Réinitialiser le zoom'); ?></button></div><div class="sa-hint"><?php echo saMobileText('Pincer pour zoomer · Glisser pour déplacer'); ?></div></div>
</div><script>
(function(){'use strict';
var root=document.getElementById('saMobileGallery'),grid=document.getElementById('saGrid'),view=document.getElementById('saView'),canvas=document.getElementById('saCanvas'),photo=document.getElementById('saLarge');
var back=document.getElementById('saBack'),showGrid=document.getElementById('saShowGrid'),prev=document.getElementById('saPrev'),next=document.getElementById('saNext'),scaleLabel=document.getElementById('saScale');
var current=-1,scale=1,panX=0,panY=0,drag=null,pinch=null,dragged=false;
function items(){return Array.from(grid.querySelectorAll('.sa-thumb'));}
function clamp(n,min,max){return Math.max(min,Math.min(max,n));}
function reset(){scale=1;panX=0;panY=0;paint();}
function paint(){var maxX=Math.max(0,(canvas.clientWidth*(scale-1))/2),maxY=Math.max(0,(canvas.clientHeight*(scale-1))/2);panX=clamp(panX,-maxX,maxX);panY=clamp(panY,-maxY,maxY);photo.style.transform='translate('+panX+'px,'+panY+'px) scale('+scale+')';scaleLabel.textContent=scale.toFixed(1).replace('.',',')+'×';document.getElementById('saMinus').disabled=scale<=1;document.getElementById('saPlus').disabled=scale>=2;}
function openAt(index){var all=items();if(index<0||index>=all.length)return;current=index;reset();photo.src=all[index].querySelector('img').src;grid.hidden=true;view.hidden=false;showGrid.hidden=false;document.getElementById('saPosition').textContent=(index+1)+' / '+all.length;prev.disabled=index===0;next.disabled=index===all.length-1;requestAnimationFrame(paint);}
function returnGrid(){view.hidden=true;grid.hidden=false;showGrid.hidden=true;photo.removeAttribute('src');current=-1;reset();}
function zoomTo(value){scale=clamp(value,1,2);if(scale===1){panX=0;panY=0;}paint();}
back.addEventListener('click',function(){if(!view.hidden){returnGrid();return;}if(window.history.length>1){window.history.back();}else{window.location.href='../../../../index.php';}});
showGrid.addEventListener('click',returnGrid);prev.addEventListener('click',function(){openAt(current-1);});next.addEventListener('click',function(){openAt(current+1);});
document.getElementById('saMinus').addEventListener('click',function(){zoomTo(scale-.25);});document.getElementById('saPlus').addEventListener('click',function(){zoomTo(scale+.25);});document.getElementById('saReset').addEventListener('click',reset);
grid.addEventListener('click',function(e){var del=e.target.closest('.sa-delete');if(del){e.preventDefault();var tile=del.closest('.sa-thumb'),file=tile.dataset.file;if(!confirm(<?php echo saMobileJs('Supprimer cette photo locale ?'); ?>))return;del.disabled=true;var form=new URLSearchParams({action:'deleteCameraPhoto',operation:'deleteCameraPhoto',id:root.dataset.cameraId,filename:file,confirm:'DELETE'});fetch('../ajax/sectoralarm.ajax.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:form.toString()}).then(function(r){if(!r.ok)throw Error('HTTP '+r.status);return r.json();}).then(function(r){if(r.state!=='ok')throw Error(r.result||<?php echo saMobileJs('Erreur'); ?>);tile.remove();document.getElementById('saCount').textContent=items().length;}).catch(function(err){alert(<?php echo saMobileJs('Suppression impossible :'); ?>+' '+err.message);}).finally(function(){del.disabled=false;});return;}
var opener=e.target.closest('.sa-thumb-open');if(opener){var all=items();openAt(all.indexOf(opener.closest('.sa-thumb')));}});
canvas.addEventListener('wheel',function(e){e.preventDefault();zoomTo(scale+(e.deltaY<0?.2:-.2));},{passive:false});
// iOS Safari and Jeedom V2 WebView: use Touch Events directly, avoiding desktop modal handlers.
function distance(a,b){return Math.hypot(a.clientX-b.clientX,a.clientY-b.clientY);}
canvas.addEventListener('touchstart',function(e){if(e.touches.length===2){pinch={distance:distance(e.touches[0],e.touches[1]),scale:scale};drag=null;}else if(e.touches.length===1){drag={x:e.touches[0].clientX,y:e.touches[0].clientY,startX:e.touches[0].clientX,startY:e.touches[0].clientY};dragged=false;}},{passive:true});
canvas.addEventListener('touchmove',function(e){if(e.touches.length===2&&pinch){e.preventDefault();zoomTo(pinch.scale*distance(e.touches[0],e.touches[1])/Math.max(1,pinch.distance));return;}if(e.touches.length===1&&drag){var x=e.touches[0].clientX,y=e.touches[0].clientY,dx=x-drag.x,dy=y-drag.y;drag.x=x;drag.y=y;if(Math.abs(x-drag.startX)>9||Math.abs(y-drag.startY)>9)dragged=true;if(scale>1){e.preventDefault();panX+=dx;panY+=dy;paint();}else if(dragged){e.preventDefault();}}},{passive:false});
canvas.addEventListener('touchend',function(e){if(pinch){if(e.touches.length<2)pinch=null;drag=null;return;}if(!drag||e.touches.length!==0)return;var dx=drag.x-drag.startX;if(scale===1&&Math.abs(dx)>55&&Math.abs(dx)>Math.abs(drag.y-drag.startY)*1.3)openAt(current+(dx<0?1:-1));drag=null;},{passive:true});
// Desktop mouse drag when enlarged (Touch Events already handle iOS).
canvas.addEventListener('mousedown',function(e){if(e.button!==0||scale<=1)return;drag={x:e.clientX,y:e.clientY,mouse:true};e.preventDefault();});
window.addEventListener('mousemove',function(e){if(!drag||!drag.mouse)return;panX+=e.clientX-drag.x;panY+=e.clientY-drag.y;drag.x=e.clientX;drag.y=e.clientY;paint();});window.addEventListener('mouseup',function(){if(drag&&drag.mouse)drag=null;});
window.addEventListener('keydown',function(e){if(view.hidden)return;if(e.key==='Escape'){returnGrid();}if(e.key==='ArrowLeft'){openAt(current-1);}if(e.key==='ArrowRight'){openAt(current+1);}});
window.addEventListener('resize',paint);
var selected=root.dataset.selected;if(selected){var at=items().findIndex(function(t){return t.dataset.file===selected;});if(at>=0)openAt(at);}
})();
</script></body></html>
