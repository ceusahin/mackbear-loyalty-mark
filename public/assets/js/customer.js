document.addEventListener('DOMContentLoaded', () => {
  const { api, toast } = window.MB;
  const cfg = window.CustomerConfig;
  const $ = id => document.getElementById(id);
  const scanner = $('scanner-dialog');
  const requestDialog = $('request-dialog');
  const video = $('camera');
  const canvas = $('qr-canvas');

  let state = cfg.initial;
  let stream = null;
  let scanTimer = null;
  let scanSession = 0;
  let scanType = 'stamp';
  let submitting = false;
  let currentRequest = null;
  let deadline = 0;
  let decoderPromise = null;
  let polling = false;
  let revision = 0;
  const acknowledged = new Set();

  const endpoint = (template, id) => template.replace('__ID__', encodeURIComponent(id));
  const clone = name => $('tpl-' + name).content.cloneNode(true);

  function loadDecoder() {
    if (window.jsQR) return Promise.resolve();
    if (!decoderPromise) {
      decoderPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = window.Mackbear.decoder;
        script.onload = resolve;
        script.onerror = () => {
          decoderPromise = null;
          script.remove();
          reject(new Error('QR okuyucu yüklenemedi. Lütfen tekrar deneyin.'));
        };
        document.head.appendChild(script);
      });
    }
    return decoderPromise;
  }

  function showError(id, message) {
    const el = $(id);
    el.textContent = message || '';
    el.hidden = !message;
  }

  function stopCamera() {
    scanSession++;
    clearTimeout(scanTimer);
    if (stream) {
      stream.getTracks().forEach(track => track.stop());
      stream = null;
    }
    video.srcObject = null;
  }

  function closeScanner() {
    stopCamera();
    if (scanner.open) scanner.close();
  }

  async function decode(source, width, height) {
    await loadDecoder();
    const scale = Math.min(1, 1000 / Math.max(width, height));
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
    const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const result = window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' });
    return result ? result.data : null;
  }

  async function submitCode(code) {
    if (submitting || !scanner.open) return;
    submitting = true;
    stopCamera();
    try {
      const result = await api(cfg.scan, { method: 'POST', body: { qr: code, type: scanType } });
      revision++;
      closeScanner();
      showRequest(result.request);
      if (navigator.vibrate) navigator.vibrate(60);
      poll();
    } catch (error) {
      showError('scanner-error', error.message);
      setPlaceholder('Kamera kapatıldı. Tekrar denemek için bu pencereyi kapatıp QR Okut butonuna basın.');
    } finally {
      submitting = false;
    }
  }

  function setPlaceholder(message) {
    const el = $('camera-placeholder');
    el.hidden = !message;
    el.querySelector('span').textContent = message || '';
  }

  async function openScanner(type) {
    if (currentRequest) {
      if (!requestDialog.open) requestDialog.showModal();
      return;
    }
    if (scanner.open || submitting) return;

    scanType = type === 'reward' ? 'reward' : 'stamp';
    $('scanner-title').textContent = scanType === 'reward' ? 'Ödülünü kullan' : 'QR kod okut';
    $('scanner-description').textContent = scanType === 'reward'
      ? 'Ödülünü alacağın şubenin kasasındaki QR kodu okut.'
      : 'Kameranı kasada bulunan Mackbear QR koduna doğrult.';
    showError('scanner-error', '');
    setPlaceholder('Kamera açılıyor…');
    $('qr-file').value = '';
    scanner.showModal();

    const session = ++scanSession;
    try {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        throw new Error(window.isSecureContext
          ? 'Bu tarayıcıda kamera kullanılamıyor. QR kod görseli seçerek devam edebilirsin.'
          : 'Kamera için güvenli bağlantı (HTTPS) gerekiyor.');
      }
      const media = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
      });
      if (session !== scanSession || !scanner.open) {
        media.getTracks().forEach(track => track.stop());
        return;
      }
      stream = media;
      video.srcObject = media;
      await video.play();
      if (session !== scanSession) return;
      setPlaceholder('');
      await loadDecoder();

      const scan = async () => {
        if (session !== scanSession || !scanner.open) return;
        try {
          if (video.readyState >= 2 && video.videoWidth) {
            const code = await decode(video, video.videoWidth, video.videoHeight);
            if (code && session === scanSession) {
              await submitCode(code);
              return;
            }
          }
        } catch (error) {
          showError('scanner-error', error.message);
          stopCamera();
          return;
        }
        scanTimer = setTimeout(scan, 220);
      };
      scan();
    } catch (error) {
      if (session !== scanSession) return;
      stopCamera();
      const message = error.name === 'NotAllowedError'
        ? 'Kamera izni verilmedi. Tarayıcı ayarlarından kameraya izin verip tekrar deneyebilirsin.'
        : error.name === 'NotFoundError'
          ? 'Bu cihazda kamera bulunamadı.'
          : error.message;
      setPlaceholder('Kamera kullanılamıyor');
      showError('scanner-error', message);
    }
  }

  $('qr-file').addEventListener('change', async event => {
    const file = event.target.files[0];
    if (!file) return;
    showError('scanner-error', '');
    const url = URL.createObjectURL(file);
    try {
      const img = new Image();
      img.src = url;
      await img.decode();
      const code = await decode(img, img.naturalWidth, img.naturalHeight);
      if (!code) throw new Error('Görselde QR kod bulunamadı. Başka bir görsel seç.');
      await submitCode(code);
    } catch (error) {
      showError('scanner-error', error.message || 'Görsel okunamadı.');
    } finally {
      URL.revokeObjectURL(url);
    }
  });

  function bindContent() {
  [
    { button: 'manual-request-button', error: 'manual-request-error', type: 'stamp', branch: () => Number($('manual-request-branch').value) },
    { button: 'manual-reward-button', error: 'manual-reward-error', type: 'reward', branch: () => Number($('manual-request-branch')?.value || state?.branch_id) },
  ].forEach(test => {
    $(test.button)?.addEventListener('click', async () => {
      if (currentRequest) {
        if (!requestDialog.open) requestDialog.showModal();
        return;
      }
      if (submitting) return;
      const button = $(test.button);
      submitting = true;
      button.disabled = true;
      showError(test.error, '');
      try {
        const result = await api(cfg.testRequest, {
          method: 'POST',
          body: { branch_id: test.branch(), type: test.type },
        });
        revision++;
        showRequest(result.request);
        poll();
      } catch (error) {
        showError(test.error, error.message);
      } finally {
        submitting = false;
        button.disabled = false;
      }
    });
  });

  document.querySelectorAll('.customer-main [data-branch-dialog]').forEach(button => {
    button.addEventListener('click', () => {
      const dialog = $(button.dataset.branchDialog);
      if (dialog && !dialog.open) dialog.showModal();
    });
  });

  document.querySelectorAll('.customer-main .branch-dialog').forEach(dialog => {
    dialog.addEventListener('click', event => {
      if (event.target !== dialog) return;
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right ||
          event.clientY < rect.top || event.clientY > rect.bottom) {
        dialog.close();
      }
    });
  });

  document.querySelectorAll('.customer-main [data-scan]').forEach(button => {
    button.addEventListener('click', () => openScanner(button.dataset.scan));
  });
  }

  function updateTimer() {
    if (!currentRequest || currentRequest.status !== 'pending') {
      $('request-timer').textContent = '';
      return;
    }
    const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
    $('request-timer').textContent = seconds > 0
      ? `Kalan süre: ${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
      : 'İstek durumu kontrol ediliyor…';
  }

  function showRequest(request) {
    const changed = !currentRequest || currentRequest.id !== request.id || currentRequest.status !== request.status;
    currentRequest = request;
    if (changed) deadline = Date.now() + request.remaining_seconds * 1000;

    const reward = request.type === 'reward';
    const symbol = $('request-symbol');
    $('request-branch').textContent = 'MACKBEAR ' + request.branch.toLocaleUpperCase('tr-TR');

    let title, description, icon, style;
    switch (request.status) {
      case 'pending':
        title = 'Onay bekleniyor';
        description = reward
          ? `${request.reward_name} ödülün için kasiyerin onayı bekleniyor.`
          : 'Damga isteğin kasiyere iletildi. Lütfen onaylanmasını bekle.';
        icon = 'clock'; style = 'pending';
        break;
      case 'approved':
        title = 'Onaylandı';
        description = reward
          ? `${request.reward_name} ödülün onaylandı. Afiyet olsun!`
          : 'Kartına 1 damga eklendi. Afiyet olsun!';
        icon = 'check'; style = 'success';
        break;
      case 'rejected':
        title = 'İstek reddedildi';
        description = request.reason || 'Kasiyer isteğini onaylamadı. Bilgi almak için kasadaki çalışana danışabilirsin.';
        icon = 'close'; style = 'danger';
        break;
      case 'expired':
        title = 'Süre doldu';
        description = 'İsteğin zamanında yanıtlanmadı. QR kodu tekrar okutarak yeni bir istek gönderebilirsin.';
        icon = 'clock'; style = 'danger';
        break;
      default:
        title = 'İstek iptal edildi';
        description = 'Bu istek iptal edildi.';
        icon = 'close'; style = 'danger';
    }

    if (changed || !symbol.childElementCount) {
      symbol.className = 'status-symbol ' + style;
      if (request.status === 'approved' && !reward) {
        symbol.classList.add('stamp-approval');
        const ghost = clone('stamp');
        ghost.querySelector('img').classList.add('approval-stamp-ghost');
        const ink = document.createElement('span');
        ink.className = 'approval-stamp-ink';
        const impression = clone('stamp');
        impression.querySelector('img').classList.add('approval-stamp-image');
        const plus = document.createElement('span');
        plus.className = 'approval-stamp-plus';
        plus.textContent = '+1';
        symbol.setAttribute('aria-hidden', 'true');
        symbol.replaceChildren(ghost, ink, impression, plus);
      } else {
        symbol.removeAttribute('aria-hidden');
        symbol.replaceChildren(clone(icon));
      }
    }
    $('request-title').textContent = title;
    $('request-description').textContent = description;
    $('request-cancel').hidden = request.status !== 'pending';
    $('request-done').hidden = request.status === 'pending';
    showError('request-error', '');
    updateTimer();

    if (scanner.open) closeScanner();
    if (!requestDialog.open) requestDialog.showModal();

    if (changed && request.status === 'approved' && navigator.vibrate) navigator.vibrate([60, 40, 60]);
  }

  function render(next) {
    const previous = state ? state.stamps : next.stamps;
    state = next;

    if ($('stamp-grid')) {
      $('stamp-count').textContent = next.stamps;
      $('stamp-goal').textContent = `/ ${next.goal} damga`;
      const grid = $('stamp-grid');
      const gridKey = `${next.stamps}/${next.goal}`;
      if (grid.dataset.state !== gridKey) {
        grid.dataset.state = gridKey;
        grid.replaceChildren();
        for (let i = 1; i <= next.goal; i++) {
          const el = document.createElement('div');
          const filled = i <= next.stamps;
          el.className = 'stamp' + (filled ? ' filled' : '') + (i === next.goal ? ' final' : '') +
            (filled && i > previous ? ' new' : '');
          el.setAttribute('aria-label', `${i}. damga ${filled ? 'dolu' : 'boş'}`);
          el.appendChild(clone('stamp'));
          grid.appendChild(el);
      }
      }
      $('stamp-progress').style.width = Math.min(100, next.stamps / next.goal * 100) + '%';
      $('remaining-text').textContent = next.stamps >= next.goal
        ? 'Ödülün seni bekliyor!'
        : `Ödülüne ${next.goal - next.stamps} damga kaldı.`;
      $('reward-name').textContent = next.reward_name;
      $('reward-goal').textContent = next.goal;
      $('redeem-button').hidden = next.stamps < next.goal;
      if ($('manual-reward-button')) {
        $('manual-reward-button').hidden = next.stamps < next.goal;
      }
      $('total-stamps').textContent = next.total_stamps;
      $('total-rewards').textContent = next.total_rewards;

      const history = $('customer-history');
      history.replaceChildren();
      if (!next.transactions.length) {
        const empty = document.createElement('div');
        empty.className = 'empty compact';
        empty.appendChild(clone('coffee'));
        const strong = document.createElement('strong');
        strong.textContent = 'İlk damgan seni bekliyor';
        const p = document.createElement('p');
        p.textContent = 'Kasadaki QR kodu okutarak kartını doldurmaya başla.';
        empty.append(strong, p);
        history.appendChild(empty);
      } else {
        next.transactions.forEach(t => {
          const row = document.createElement('div');
          row.className = 'history-item';
          const icon = document.createElement('span');
          icon.className = 'history-icon ' + t.type;
          icon.appendChild(clone(t.type === 'reward' ? 'gift' : 'coffee'));
          const copy = document.createElement('div');
          copy.className = 'history-copy';
          const strong = document.createElement('strong');
          strong.textContent = t.description;
          const small = document.createElement('small');
          small.textContent = `${t.branch} · ${t.date}`;
          copy.append(strong, small);
          const amount = document.createElement('b');
          amount.className = 'amount' + (t.amount > 0 ? ' positive' : '');
          amount.textContent = (t.amount > 0 ? '+' : '') + t.amount;
          row.append(icon, copy, amount, );
          history.appendChild(row);
        });
      }
    }

    if (next.request && !acknowledged.has(next.request.id)) {
      showRequest(next.request);
    } else if (!next.request && currentRequest && currentRequest.status === 'pending') {
      currentRequest = null;
      if (requestDialog.open) requestDialog.close();
    }
  }

  let pollAgain = false;
  async function poll() {
    if (polling) {
      pollAgain = true;
      return;
    }
    polling = true;
    const started = revision;
    try {
      const next = await api(cfg.state);
      if (started === revision) render(next);
    } catch (error) {
      if (currentRequest && currentRequest.status === 'pending') {
        showError('request-error', error.message);
      }
    } finally {
      polling = false;
      if (pollAgain) {
        pollAgain = false;
        poll();
      }
    }
  }

  async function dismiss() {
    if (!currentRequest || currentRequest.status === 'pending') return;
    const id = currentRequest.id;
    const stamped = currentRequest.status === 'approved' && currentRequest.type !== 'reward';
    acknowledged.add(id);
    revision++;
    currentRequest = null;
    requestDialog.close();
    if (stamped) {
      const latest = [...document.querySelectorAll('#stamp-grid .stamp.filled')].pop();
      if (latest) {
        latest.classList.remove('new');
        void latest.offsetWidth;
        latest.classList.add('new');
      }
    }
    try {
      await api(endpoint(cfg.seen, id), { method: 'POST' });
    } catch (_) {
      toast('Bağlantı hatası. İşlem sonucun kaydedildi.');
    }
  }

  document.querySelectorAll('[data-scan]').forEach(button => {
    if (!button.closest('.customer-main')) {
      button.addEventListener('click', () => openScanner(button.dataset.scan));
    }
  });

  $('scanner-close').addEventListener('click', closeScanner);
  scanner.addEventListener('close', () => { if (!scanner.open) stopCamera(); });
  scanner.addEventListener('cancel', stopCamera);

  $('request-cancel').addEventListener('click', async () => {
    if (!currentRequest) return;
    const button = $('request-cancel');
    button.disabled = true;
    revision++;
    try {
      const next = await api(endpoint(cfg.cancel, currentRequest.id), { method: 'POST' });
      revision++;
      currentRequest = null;
      requestDialog.close();
      render(next);
      toast('İstek iptal edildi.');
    } catch (error) {
      showError('request-error', error.message);
      poll();
    } finally {
      button.disabled = false;
    }
  });

  $('request-done').addEventListener('click', dismiss);
  requestDialog.addEventListener('cancel', event => {
    event.preventDefault();
    if (currentRequest && currentRequest.status !== 'pending') dismiss();
  });

  function schedule() {
    const delay = document.hidden ? 6000 : (currentRequest?.status === 'pending' ? 1200 : 3500);
    setTimeout(async () => {
      if (!document.hidden || currentRequest?.status === 'pending') await poll();
      schedule();
    }, delay);
  }

  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) poll();
    else if (scanner.open && stream) {
      // Keep the camera while visible; release it when the app goes to background.
      closeScanner();
    }
  });
  window.addEventListener('pagehide', stopCamera);
  window.addEventListener('pageshow', event => { if (event.persisted) poll(); });

  bindContent();

  document.addEventListener('customer:navigated', event => {
    revision++;
    const initial = event.detail?.initial;
    if (initial) {
      state = initial;
    }
    bindContent();
    if (initial) render(initial);
    else poll();
  });

  if (state) render(state);
  else poll();

  setInterval(updateTimer, 1000);
  schedule();
});
