/* Zoom de la galerie Sector Alarm. Utilise @panzoom/panzoom (MIT) lorsque chargé localement.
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
      step: 0.15,
      panOnlyWhenZoomed: true,
      contain: 'outside',
      touchAction: 'none'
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
    stage.addEventListener('panzoomchange', displayScale);
    stage.addEventListener('wheel', function (ev) {
      // Molette seule, sans maintenir un bouton. Le preventDefault natif de Panzoom
      // empêche le scroll de la page uniquement lorsque le pointeur est sur la photo.
      ev.preventDefault();
      zoom.zoomWithWheel(ev);
    }, { passive: false });

    var controls = gallery.querySelector('.sa-controls');
    if (controls) {
      var inButton = controls.querySelector('.sa-zoom-in');
      var outButton = controls.querySelector('.sa-zoom-out');
      var resetButton = controls.querySelector('.sa-zoom-reset');
      if (inButton) inButton.addEventListener('click', function () { zoom.zoomIn(); });
      if (outButton) outButton.addEventListener('click', function () { zoom.zoomOut(); });
      if (resetButton) resetButton.addEventListener('click', resetZoom);
    }

    // La navigation existante (boutons précédent/suivant/miniatures) reste inchangée.
    // Le retour à 1× intervient avant tout remplacement de la photo.
    gallery.addEventListener('click', function (ev) {
      if (ev.target.closest('.sa-prev, .sa-next, .sa-photo button, .sa-return')) resetZoom();
    }, true);

    // Ne pas déclencher de changement de photo sur un glissement servant à explorer
    // une image zoomée; bloquer le code de navigation présent dans la modale.
    var touchPointers = new Set();
    var wasPinching = false;
    stage.addEventListener('pointerdown', function (ev) {
      if (ev.pointerType === 'touch') {
        touchPointers.add(ev.pointerId);
        if (touchPointers.size > 1) wasPinching = true;
      }
      if (currentScale() > 1.01) {
        delete stage.dataset.startX;
        ev.stopPropagation();
      }
    }, true);
    stage.addEventListener('pointerup', function (ev) {
      if (ev.pointerType === 'touch') touchPointers.delete(ev.pointerId);
      if (currentScale() > 1.01 || wasPinching) {
        delete stage.dataset.startX;
        ev.stopPropagation();
      }
      if (!touchPointers.size) wasPinching = false;
    }, true);
    stage.addEventListener('pointercancel', function (ev) {
      touchPointers.delete(ev.pointerId);
      delete stage.dataset.startX;
      if (!touchPointers.size) wasPinching = false;
    }, true);

    // Double-clic/double-tap : revenir à l'image entière.
    stage.addEventListener('dblclick', function (ev) {
      ev.preventDefault();
      if (currentScale() > 1.01) resetZoom();
      else zoom.zoom(2, { animate: true });
    });

    // En cas d'ouverture de la même modale à nouveau, un autre noeud DOM est
    // initialisé. Le GC nettoie ses écouteurs lorsque Jeedom ferme la modale.
    displayScale();
  };
})(window);
