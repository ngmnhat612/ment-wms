

import initializePanZoom from 'panzoom-core';

export function initImageZoomModal({
  modalSelector = '#imageZoomModal',
  viewportSelector = '#imgZoomViewport',
  imgSelector = '#imgZoomModalImg',
  triggerSelector = '.img-zoomable',
  btnInSelector = '#imgZoomInBtn',
  btnOutSelector = '#imgZoomOutBtn',
  btnResetSelector = '#imgZoomResetBtn',
} = {}) {
  const modalEl = document.querySelector(modalSelector);
  const viewport = document.querySelector(viewportSelector);
  const zoomImg = document.querySelector(imgSelector);
  const btnIn = document.querySelector(btnInSelector);
  const btnOut = document.querySelector(btnOutSelector);
  const btnReset = document.querySelector(btnResetSelector);

  if (!modalEl || !viewport || !zoomImg) return null;

  const bsModal = new coreui.Modal(modalEl);

  const ZOOM_STEP = 0.25;
  const ZOOM_MIN = 0.5;
  const ZOOM_MAX = 8;

  let panZoom = initializePanZoom(viewport, {
    zoomInitial: 1,
    zoomMin: ZOOM_MIN,
    zoomMax: ZOOM_MAX,
    zoomSpeed: 1,
    disabledElements: true, 
    onContainerZoomChange: updateResetLabel,
  });

  function updateResetLabel() {
    if (!btnReset) return;
    const pct = Math.round(panZoom.getZoom() * 100);
    btnReset.textContent = `${pct}%`;
  }

  function resetView() {
    panZoom.reset();
    updateResetLabel();
  }

  document.addEventListener('click', function (e) {
    const thumb = e.target.closest(triggerSelector);
    if (!thumb) return;

    zoomImg.src = thumb.dataset.preview || thumb.src;
    resetView();
    bsModal.show();
  });

  btnIn?.addEventListener('click', () => {
    panZoom.zoomIn(ZOOM_STEP);
    updateResetLabel();
  });

  btnOut?.addEventListener('click', () => {
    panZoom.zoomOut(ZOOM_STEP);
    updateResetLabel();
  });

  btnReset?.addEventListener('click', resetView);

  modalEl.addEventListener('hidden.coreui.modal', () => {
    resetView();
  });

  return {
    destroy() {
      panZoom.destroy();
      panZoom = null;
    },
  };
}
