<?php
/** Galerie dans la modale native Jeedom; ne produit jamais une nouvelle fenêtre. */
require_once dirname(__FILE__).'/../../core/php/camera_access.php';
try {
  $eq=sectoralarmPhotoCamera();
  list($namespace,$serial)=$eq->validatedCameraPhotoScope();
  $files=sectoralarmImageStorage::listImages($namespace,$serial);
} catch (Throwable $e) {
  echo '<div class="alert alert-warning">Galerie photo indisponible ou accès refusé.</div>';
  return;
}
function sectoralarmGalleryEscape($value) {
  return htmlspecialchars(strval($value),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
$eqId=intval($eq->getId());
$requested=isset($_GET['file']) && is_string($_GET['file']) ? $_GET['file'] : '';
$selected='';
if ($requested==='latest' && count($files)) $selected=$files[0];
elseif ($requested!=='' && in_array($requested,$files,true)) $selected=$requested;
$photoBase='plugins/sectoralarm/core/php/photo.php?eq_id='.$eqId.'&file=';
?>
<style>
/* La modale est dimensionnée par Jeedom ; garder l'image dans l'espace VISIBLE. */
.sectoralarm-gallery{box-sizing:border-box;display:flex;flex-direction:column;width:100%;height:min(76dvh,calc(100vh - 150px));max-height:calc(100dvh - 120px);min-height:200px;min-width:0;overflow:hidden;padding:6px;gap:8px;color:var(--txt-color,inherit);font-size:14px}
.sectoralarm-gallery [hidden]{display:none!important}
/* Taille limitée à la seule confirmation de suppression photo native Jeedom. */
.jeeDialogMain:has(.sa-photo-delete-confirm),.ui-dialog:has(.sa-photo-delete-confirm),[role="dialog"]:has(.sa-photo-delete-confirm){width:min(420px,calc(100vw - 28px))!important;max-width:calc(100vw - 28px)!important;min-width:0!important;height:auto!important;min-height:0!important}
.jeeDialogMain:has(.sa-photo-delete-confirm) .jeeDialogContent,.ui-dialog:has(.sa-photo-delete-confirm) .ui-dialog-content{height:auto!important;min-height:0!important;max-height:fit-content!important}
.sa-photo-delete-confirm{font-size:14px;line-height:1.45;padding:4px 0}

.sectoralarm-gallery .sa-header,.sectoralarm-gallery .sa-controls,.sectoralarm-gallery .sa-viewer-time{flex:0 0 auto}
.sectoralarm-gallery .sa-photos{display:flex;flex:1 1 auto;min-height:0;min-width:0;overflow-x:auto;overflow-y:hidden;gap:12px;align-items:center;scroll-snap-type:x proximity;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch;touch-action:pan-x pan-y;padding:6px 3px 14px;cursor:grab}
.sectoralarm-gallery .sa-photos.sa-dragging{cursor:grabbing;scroll-snap-type:none;user-select:none}
.sectoralarm-gallery .sa-photo{display:flex;flex-direction:column;gap:5px;flex:0 0 clamp(160px,38vw,380px);max-width:85%;height:min(56dvh,470px);scroll-snap-align:start;border:1px solid #9995;border-radius:var(--border-radius, 0px);padding:6px;box-sizing:border-box}
.sectoralarm-gallery .sa-photo .sa-open-photo{display:flex;flex:1 1 auto;min-height:0;flex-direction:column;align-items:center;justify-content:center;gap:5px;width:100%;border:0;background:none;padding:0;cursor:zoom-in;color:inherit}
.sectoralarm-gallery .sa-photo img{min-height:0;flex:1 1 auto;width:100%;height:100%;object-fit:contain;border-radius:var(--border-radius, 0px);background:#171a1d;pointer-events:none}
.sectoralarm-gallery .sa-photo time{font-size:12px;flex:0 0 auto}
.sectoralarm-gallery .sa-photo .sa-photo-actions{display:flex;flex:0 0 auto;justify-content:center;align-items:center;gap:6px;flex-wrap:wrap}.sectoralarm-gallery .sa-photo .sa-photo-actions .btn{max-width:100%}
.sectoralarm-gallery .sa-viewer{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;min-width:0;gap:8px;text-align:center}
.sectoralarm-gallery .sa-controls{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:12px;padding:8px 12px;border:1px solid #9993;border-radius:var(--border-radius, 0px);background:rgba(127,127,127,.07)}
.sectoralarm-gallery .sa-toolbar-group{display:flex;align-items:center;gap:9px;min-width:0}
.sectoralarm-gallery .sa-toolbar-back{justify-content:flex-start}
.sectoralarm-gallery .sa-toolbar-nav{justify-content:center;gap:12px}
.sectoralarm-gallery .sa-toolbar-zoom{justify-content:flex-end;gap:7px}
.sectoralarm-gallery .sa-toolbar-nav .btn{min-width:46px;min-height:42px;font-size:25px;line-height:1;padding:5px 12px}
.sectoralarm-gallery .sa-toolbar-nav .sa-position{font-variant-numeric:tabular-nums;font-size:13px;min-width:52px;text-align:center;white-space:nowrap}
.sectoralarm-gallery .sa-toolbar-zoom .btn{min-width:35px;min-height:35px}
.sectoralarm-gallery .sa-toolbar-zoom .sa-zoom-value{font-variant-numeric:tabular-nums;white-space:nowrap;min-width:40px}
@media(max-width:950px){.sectoralarm-gallery .sa-controls{grid-template-columns:minmax(0,1fr) auto}.sectoralarm-gallery .sa-toolbar-zoom{grid-column:1/-1;justify-content:center;padding-top:6px;border-top:1px solid #9993}}
@media(max-width:500px){.sectoralarm-gallery .sa-controls{gap:8px;padding:7px}.sectoralarm-gallery .sa-toolbar-back{justify-content:flex-start}.sectoralarm-gallery .sa-toolbar-nav{justify-content:flex-end;gap:6px}.sectoralarm-gallery .sa-toolbar-nav .btn{min-width:40px;min-height:40px;font-size:23px;padding:4px 10px}}
.sectoralarm-gallery .sa-stage{display:flex;align-items:center;justify-content:center;flex:1 1 auto;min-width:0;min-height:0;overflow:hidden;touch-action:none;cursor:zoom-in}
.sectoralarm-gallery .sa-stage.sa-zoomed{cursor:grab}
.sectoralarm-gallery .sa-stage.sa-zoomed:active{cursor:grabbing;user-select:none}
.sectoralarm-gallery .sa-viewer-image{display:block;width:100%;height:100%;max-width:100%;max-height:100%;min-height:0;object-fit:contain;pointer-events:auto;touch-action:none;user-select:none;-webkit-user-drag:none}
.sectoralarm-gallery .sa-viewer-time{font-size:12px}
@media(max-width:600px){.sectoralarm-gallery{height:calc(100dvh - 150px);max-height:calc(100dvh - 120px);padding:3px}.sectoralarm-gallery .sa-photo{flex-basis:78vw;height:min(58dvh,440px)}.sectoralarm-gallery .sa-toolbar-back .btn,.sectoralarm-gallery .sa-toolbar-zoom .btn{padding:5px 8px}}
</style>
<?php $selectedIndex=$selected!=='' ? array_search($selected,$files,true) : -1; ?>
<div class="sectoralarm-gallery" data-current-index="<?php echo intval($selectedIndex); ?>">
  <div class="sa-header" data-camera-id="<?php echo $eqId; ?>"><strong><?php echo sectoralarmGalleryEscape($eq->getName()); ?></strong> — <span class="sa-photo-total"><?php echo count($files); ?></span> / 10 {{photos conservées (plus récentes en premier)}}</div>
  <div class="sa-viewer"<?php if($selected==='') echo ' hidden'; ?>>
    <div class="sa-controls" role="toolbar" aria-label="{{Commandes de la photo agrandie}}">
      <div class="sa-toolbar-group sa-toolbar-back">
        <button type="button" class="btn btn-default btn-sm sa-return" onclick="var g=this.closest('.sectoralarm-gallery');g.querySelector('.sa-viewer').hidden=true;g.querySelector('.sa-photos').hidden=false;return false;">← {{Retour à la galerie}}</button>
      </div>
      <div class="sa-toolbar-group sa-toolbar-nav" aria-label="{{Navigation entre photos}}">
      <?php if(count($files)>1): ?>
      <button type="button" class="btn btn-default btn-sm sa-prev" aria-label="{{Photo précédente}}" onclick="var g=this.closest('.sectoralarm-gallery'),n=Number(g.dataset.currentIndex)-1,b=g.querySelectorAll('.sa-photo .sa-open-photo')[n];if(b){g.dataset.currentIndex=String(n);g.querySelector('.sa-viewer-image').src=b.dataset.photoUrl;g.querySelector('.sa-viewer-time').textContent=b.querySelector('time').textContent;g.querySelector('.sa-prev').disabled=n===0;g.querySelector('.sa-next').disabled=n===g.querySelectorAll('.sa-photo .sa-open-photo').length-1;}return false;"<?php if($selectedIndex<=0) echo ' disabled'; ?>>‹</button>
      <button type="button" class="btn btn-default btn-sm sa-next" aria-label="{{Photo suivante}}" onclick="var g=this.closest('.sectoralarm-gallery'),n=Number(g.dataset.currentIndex)+1,b=g.querySelectorAll('.sa-photo .sa-open-photo')[n];if(b){g.dataset.currentIndex=String(n);g.querySelector('.sa-viewer-image').src=b.dataset.photoUrl;g.querySelector('.sa-viewer-time').textContent=b.querySelector('time').textContent;g.querySelector('.sa-prev').disabled=n===0;g.querySelector('.sa-next').disabled=n===g.querySelectorAll('.sa-photo .sa-open-photo').length-1;}return false;"<?php if($selectedIndex>=count($files)-1) echo ' disabled'; ?>>›</button>
      <?php endif; ?>
        <span class="sa-position" aria-live="polite"><?php echo count($files) ? ($selectedIndex+1).' / '.count($files) : ''; ?></span>
      </div>
      <div class="sa-toolbar-group sa-toolbar-zoom" aria-label="{{Zoom photo}}">
        <button type="button" class="btn btn-default btn-sm sa-zoom-out" title="{{Dézoomer}}" aria-label="{{Dézoomer}}">−</button>
        <span class="sa-zoom-value" aria-live="off">1,0×</span>
        <button type="button" class="btn btn-default btn-sm sa-zoom-in" title="{{Zoomer}}" aria-label="{{Zoomer}}">+</button>
        <button type="button" class="btn btn-default btn-sm sa-zoom-reset" title="{{Réinitialiser le zoom}}">1×</button>
      </div>
    </div>
    <div class="sa-stage" aria-label="{{Photo agrandie : glisser pour déplacer si zoomée, ou pour naviguer à taille normale}}">
      <img class="sa-viewer-image" alt="{{Photographie Sector Alarm agrandie}}" draggable="false" <?php if($selected!=='') echo 'src="'.sectoralarmGalleryEscape($photoBase.rawurlencode($selected)).'"'; ?>>
    </div>
    <div class="sa-viewer-time"><?php echo $selected!==''?sectoralarmGalleryEscape(substr($selected,0,8).' '.substr($selected,9,2).':'.substr($selected,11,2).':'.substr($selected,13,2).' UTC'):''; ?></div>
  </div>
  <?php if(!count($files)): ?>
    <p>{{Aucune photographie enregistrée pour cette caméra.}}</p>
  <?php else: ?>
  <div class="sa-photos"<?php if($selected!=='') echo ' hidden'; ?>
       onpointerdown="if(event.pointerType==='mouse'){this.dataset.dragStart=event.clientX;this.dataset.dragScroll=this.scrollLeft;this.dataset.dragMoved='0';}"
       onpointermove="if(this.dataset.dragStart===undefined)return;var dx=event.clientX-Number(this.dataset.dragStart);if(Math.abs(dx)>8){this.dataset.dragMoved='1';this.classList.add('sa-dragging');this.scrollLeft=Number(this.dataset.dragScroll)-dx;}"
       onpointerup="if(this.dataset.dragStart!==undefined){if(this.dataset.dragMoved==='1'){this.dataset.lastDragTime=String(Date.now());}delete this.dataset.dragStart;delete this.dataset.dragScroll;delete this.dataset.dragMoved;this.classList.remove('sa-dragging');}"
       onpointercancel="delete this.dataset.dragStart;delete this.dataset.dragScroll;delete this.dataset.dragMoved;this.classList.remove('sa-dragging');"
       onmouseleave="delete this.dataset.dragStart;delete this.dataset.dragScroll;delete this.dataset.dragMoved;this.classList.remove('sa-dragging');"
       onwheel="if(!event.ctrlKey&&Math.abs(event.deltaY)>Math.abs(event.deltaX)){this.scrollLeft+=event.deltaY;event.preventDefault();}">
    <?php foreach($files as $i=>$filename):
      $stamp=substr($filename,0,8).' '.substr($filename,9,2).':'.substr($filename,11,2).':'.substr($filename,13,2).' UTC';
      $url=sectoralarmGalleryEscape($photoBase.rawurlencode($filename));
    ?>
    <div class="sa-photo">
      <button type="button" class="sa-open-photo" data-index="<?php echo intval($i); ?>" data-photo-url="<?php echo $url; ?>" onclick="var g=this.closest('.sectoralarm-gallery'),rail=g.querySelector('.sa-photos');if(Date.now()-Number(rail.dataset.lastDragTime||0)<250)return false;var n=Number(this.dataset.index);g.dataset.currentIndex=String(n);var v=g.querySelector('.sa-viewer');v.querySelector('.sa-viewer-image').src=this.dataset.photoUrl;v.querySelector('.sa-viewer-time').textContent=this.querySelector('time').textContent;var prev=g.querySelector('.sa-prev'),next=g.querySelector('.sa-next');if(prev)prev.disabled=n===0;if(next)next.disabled=n===g.querySelectorAll('.sa-photo .sa-open-photo').length-1;rail.hidden=true;v.hidden=false;return false;" title="{{Afficher la photographie}}">
        <img loading="lazy" src="<?php echo $url; ?>" alt="Photo <?php echo sectoralarmGalleryEscape($stamp); ?>">
        <time><?php echo sectoralarmGalleryEscape($stamp); ?></time>
      </button>
      <div class="sa-photo-actions">
        <a class="btn btn-default btn-sm sa-download-photo" href="<?php echo $url; ?>&amp;download=1" download="<?php echo sectoralarmGalleryEscape($filename); ?>" onclick="event.stopPropagation();" aria-label="{{Télécharger cette photo}}"><i class="fas fa-download" aria-hidden="true"></i> {{Télécharger}}</a>
        <?php if(isConnect('admin')): ?>
        <button type="button" class="btn btn-danger btn-sm sa-delete-photo" data-filename="<?php echo sectoralarmGalleryEscape($filename); ?>" aria-label="{{Supprimer définitivement cette photo}}"><i class="fas fa-trash-alt" aria-hidden="true"></i> {{Supprimer}}</button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<script>
(function () {
  var galleries=document.querySelectorAll('.sectoralarm-gallery');
  var gallery=galleries[galleries.length-1];
  if (!gallery || gallery.dataset.deleteInitialized==='1') return;
  gallery.dataset.deleteInitialized='1';
  var cameraId=gallery.querySelector('.sa-header').dataset.cameraId;
  function confirmDelete(callback) {
    var msg='<span class="sa-photo-delete-confirm">{{Supprimer définitivement cette photo locale ?}}</span>';
    if (window.jeeDialog && typeof jeeDialog.confirm==='function') {
      jeeDialog.confirm(msg,function(ok){if(ok)callback();});
    } else if(window.confirm('{{Supprimer définitivement cette photo locale ?}}')) callback();
  }
  function updateAfterDeletion() {
    var buttons=Array.from(gallery.querySelectorAll('.sa-photo .sa-open-photo'));
    var viewer=gallery.querySelector('.sa-viewer');
    var rail=gallery.querySelector('.sa-photos');
    var previous=gallery.querySelector('.sa-prev'),next=gallery.querySelector('.sa-next');
    var index=Math.max(0,Math.min(Number(gallery.dataset.currentIndex)||0,buttons.length-1));
    gallery.dataset.currentIndex=String(index);
    var count=gallery.querySelector('.sa-photo-total');
    if(count)count.textContent=String(buttons.length);
    buttons.forEach(function(b,i){b.dataset.index=String(i);});
    if (!buttons.length) {
      viewer.hidden=true;rail.hidden=true;
      gallery.querySelector('.sa-viewer-image').removeAttribute('src');
      if(!gallery.querySelector('.sa-empty')) {
        var empty=document.createElement('p');empty.className='sa-empty';
        empty.textContent='{{Aucune photographie enregistrée pour cette caméra.}}';
        gallery.appendChild(empty);
      }
      return;
    }
    if(previous){previous.hidden=buttons.length<=1;previous.disabled=index===0;}
    if(next){next.hidden=buttons.length<=1;next.disabled=index===buttons.length-1;}
    gallery.querySelector('.sa-viewer-image').src=buttons[index].dataset.photoUrl;
    gallery.querySelector('.sa-viewer-time').textContent=buttons[index].querySelector('time').textContent;
    // La vue miniatures reste active après suppression.
    viewer.hidden=true;
    rail.hidden=false;
    var reset=gallery.querySelector('.sa-zoom-reset');if(reset)reset.click();
  }
  gallery.addEventListener('click',function(event){
    var button=event.target.closest('.sa-delete-photo');
    if(!button || !gallery.contains(button))return;
    event.preventDefault();event.stopPropagation();
    var filename=button.dataset.filename;
    var tile=button.closest('.sa-photo');
    if(!filename || !cameraId || !tile || button.disabled)return;
    confirmDelete(function(){
      button.disabled=true;
      jQuery.ajax({url:'plugins/sectoralarm/core/ajax/sectoralarm.ajax.php',type:'POST',dataType:'json',
        data:{action:'deleteCameraPhoto',operation:'deleteCameraPhoto',id:cameraId,filename:filename,confirm:'DELETE'},
        success:function(response){
          if(response.state!=='ok'){window.alert('{{Suppression impossible : }}'+String(response.result||'{{erreur}}'));return;}
          tile.remove();updateAfterDeletion();
        },
        error:function(){window.alert('{{La suppression de la photo a échoué.}}');},
        complete:function(){button.disabled=false;}
      });
    });
  });
})();
</script>
<!-- Zoom local intégré à la réponse modale : aucun chargement externe bloquant. -->
<script>
<?php readfile(__DIR__.'/../js/vendor/panzoom.min.js'); ?>
<?php readfile(__DIR__.'/../js/sectoralarm-gallery-zoom.js'); ?>
</script>
<script>
(function () {
  var galleries = document.querySelectorAll('.sectoralarm-gallery');
  var gallery = galleries[galleries.length - 1];
  if (gallery && typeof window.sectoralarmInitPhotoZoom === 'function') {
    window.sectoralarmInitPhotoZoom(gallery);
  }
})();
</script>
