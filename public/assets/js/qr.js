(() => {
  function renderQrCodes() {
    if (typeof qrcode !== 'function') return;

    document.querySelectorAll('canvas[data-qr]').forEach(canvas => {
      const qr = qrcode(0, 'M');
      qr.addData(canvas.dataset.qr);
      qr.make();
      const count = qr.getModuleCount();
      const margin = 4;
      const scale = 12;
      canvas.width = canvas.height = (count + margin * 2) * scale;
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.fillStyle = '#000000';
      for (let row = 0; row < count; row++) {
        for (let col = 0; col < count; col++) {
          if (qr.isDark(row, col)) {
            ctx.fillRect((col + margin) * scale, (row + margin) * scale, scale, scale);
          }
        }
      }
    });

    document.querySelectorAll('[data-download-qr]').forEach(button => {
      if (button.dataset.qrBound === '1') return;
      button.dataset.qrBound = '1';
      button.addEventListener('click', () => {
        const canvas = button.closest('.branch-card').querySelector('canvas[data-qr]');
        const link = document.createElement('a');
        link.download = button.dataset.downloadQr;
        link.href = canvas.toDataURL('image/png');
        link.click();
      });
    });
  }

  window.renderMackbearQr = renderQrCodes;
  document.addEventListener('DOMContentLoaded', renderQrCodes);
  document.addEventListener('panel:navigated', renderQrCodes);
})();
