/* Zoom de la galerie Sector Alarm. Utilise Panzoom 4.6.2, fourni dans vendor/panzoom.min.js.
 * Aucune donnée photo ni aucun PIN ne sort du navigateur via ce module.
 */
(function (root) {
  'use strict';
  root.sectoralarmInitPhotoZoom = function (gallery) {
    if (!gallery || gallery.dataset.zoomInitialized === '1') return;
    if (typeof root.Panzoom !== 'function') return; // ne pas casser la galerie si la dépendance est absente
    var stage = gallery.querySelector('.sa-stage');
    var photo = gallery.querySelector('.sa-viewer-image');
    if (!stage || !photo) return;
    gallery.dataset.zoomInitialized = '1';

    // Panzoom est attaché à la seule image agrandie, jamais aux miniatures.
    var zoom = root.Panzoom(photo, {
      minScale: 1,
      maxScale: 2,
      step: 0.42,
      panOnlyWhenZoomed: true,
      noBind: true,
      cursor: '',
      touchAction: 'none',
      // Les événements restent limités à cette modale.
      handleStartEvent: function () {},
      setTransform: function (image, transform) {
        var scale = transform.scale;
        var width = stage.clientWidth, height = stage.clientHeight;
        // Panzoom mesure le cadre CSS. Utiliser les dimensions de la photo
        // ajustée dans ce cadre pour limiter le déplacement réellement visible.
        var ratio = Math.min(width / (image.naturalWidth || width || 1),
          height / (image.naturalHeight || height || 1));
        var fittedWidth = image.naturalWidth ? image.naturalWidth * ratio : width;
        var fittedHeight = image.naturalHeight ? image.naturalHeight * ratio : height;
        var maxX = Math.max(0, (fittedWidth * scale - width) / (2 * scale));
        var maxY = Math.max(0, (fittedHeight * scale - height) / (2 * scale));
        var x = Math.max(-maxX, Math.min(maxX, transform.x));
        var y = Math.max(-maxY, Math.min(maxY, transform.y));
        image.style.transform = 'scale(' + scale + ') translate(' + x + 'px, ' + y + 'px)';
      }
    });
    var scaleOutput = gallery.querySelector('.sa-zoom-value');
    function currentScale() { return zoom.getScale(); }
    function displayScale() {
      if (scaleOutput) scaleOutput.textContent = currentScale().toFixed(1).replace('.', ',') + '×';
      stage.classList.toggle('sa-zoomed', currentScale() > 1.01);
    }
    function resetZoom() {
      zoom.reset({ animate: false });
      displayScale();
    }
    photo.addEventListener('panzoomchange', displayScale);
    stage.addEventListener('wheel', function (ev) {
      // Panzoom bloque le défilement pendant le zoom sur la photo.
      zoom.zoomWithWheel(ev);
    }, { passive: false });

    var controls = gallery.querySelector('.sa-controls');
    if (controls) {
      var inButton = controls.querySelector('.sa-zoom-in');
      var outButton = controls.querySelector('.sa-zoom-out');
      var resetButton = controls.querySelector('.sa-zoom-reset');
      if (inButton) inButton.addEventListener('click', function () { zoom.zoom(currentScale() + 0.15); });
      if (outButton) outButton.addEventListener('click', function () { zoom.zoom(currentScale() - 0.15); });
      if (resetButton) resetButton.addEventListener('click', resetZoom);
    }

    // La navigation existante (boutons précédent/suivant/miniatures) reste inchangée.
    // Le retour à 1× intervient avant tout remplacement de la photo.
    gallery.addEventListener('click', function (ev) {
      if (ev.target.closest('.sa-prev, .sa-next, .sa-photo .sa-open-photo, .sa-return')) resetZoom();
    }, true);

    // Navigation par glissement à 1× uniquement. À 2×, les événements sont
    // transmis au moteur de zoom pour le déplacement souris/tactile.
    var swipe = null;
    var activePointers = new Set();
    stage.addEventListener('pointerdown', function(ev) {
      if (ev.pointerType === 'mouse' && ev.button !== 0) return;
      activePointers.add(ev.pointerId);
      stage.setPointerCapture(ev.pointerId);
      zoom.handleDown(ev);
      if (activePointers.size > 1 || currentScale() > 1.01) {
        swipe = null;
        return;
      }
      swipe = { id: ev.pointerId, x: ev.clientX, y: ev.clientY };
    });
    stage.addEventListener('pointermove', function(ev) {
      if (!activePointers.has(ev.pointerId)) return;
      zoom.handleMove(ev);
      if (swipe && swipe.id === ev.pointerId && currentScale() > 1.01) swipe = null;
    });
    function clearSwipe(ev) {
      if (!activePointers.delete(ev.pointerId)) return;
      zoom.handleUp(ev);
      if (!swipe || swipe.id !== ev.pointerId) return;
      var dx = ev.clientX - swipe.x;
      var dy = ev.clientY - swipe.y;
      swipe = null;
      if (currentScale() > 1.01 || activePointers.size || Math.abs(dx) < 55 || Math.abs(dx) < Math.abs(dy)*1.25) return;
      var buttons = gallery.querySelectorAll('.sa-photo .sa-open-photo');
      var index = Number(gallery.dataset.currentIndex) + (dx < 0 ? 1 : -1);
      if (index < 0 || index >= buttons.length) return;
      var b = buttons[index];
      gallery.dataset.currentIndex = String(index);
      photo.src = b.dataset.photoUrl;
      gallery.querySelector('.sa-viewer-time').textContent = b.querySelector('time').textContent;
      var prev = gallery.querySelector('.sa-prev'), next = gallery.querySelector('.sa-next');
      if (prev) prev.disabled = index === 0;
      if (next) next.disabled = index === buttons.length-1;
      resetZoom();
    }
    stage.addEventListener('pointerup', clearSwipe);
    function cancelSwipe(ev) {
      if (!activePointers.has(ev.pointerId)) return;
      swipe = null;
      clearSwipe(ev);
    }
    stage.addEventListener('pointercancel', cancelSwipe);
    stage.addEventListener('lostpointercapture', cancelSwipe);
    // Mise à jour du compteur aussi pour les clics des flèches/miniatures.
    var position = gallery.querySelector('.sa-position');
    function refreshPosition() {
      if (!position) return;
      var count = gallery.querySelectorAll('.sa-photo .sa-open-photo').length;
      var idx = Number(gallery.dataset.currentIndex);
      position.textContent = count ? (idx+1) + ' / ' + count : '';
    }
    new MutationObserver(refreshPosition).observe(gallery, { attributes:true, attributeFilter:['data-current-index'] });
    refreshPosition();

    // Double-clic/double-tap : revenir à l'image entière.
    stage.addEventListener('dblclick', function (ev) {
      ev.preventDefault();
      if (currentScale() > 1.01) resetZoom();
      else zoom.zoom(2, { animate: true });
    });

    displayScale();
  };
})(window);
