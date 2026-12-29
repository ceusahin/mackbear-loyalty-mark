document.addEventListener('DOMContentLoaded', () => {
  const { api, toast } = window.MB;
  const cfg = window.PanelConfig;
  const $ = id => document.getElementById(id);
  const dialog = $('approval-dialog');
  const deferred = new Set();
  const known = new Set();
  let queue = [];
  let active = null;
  let busy = false;
  let polling = false;
  let goal = 10;
  let revision = null;
  let sound = false;
  let audio = null;
  let firstLoad = true;

  const sidebar = $('sidebar');
  const backdrop = $('sidebar-backdrop');
  function menu(open) {
    sidebar.classList.toggle('open', open);
    backdrop.hidden = !open;
  }
  $('menu-button').addEventListener('click', () => menu(!sidebar.classList.contains('open')));
  backdrop.addEventListener('click', () => menu(false));

  function beep() {
    if (!sound || !audio) return;
    try {
      const oscillator = audio.createOscillator();
      const gain = audio.createGain();
      oscillator.connect(gain);
      gain.connect(audio.destination);
      oscillator.frequency.value = 740;
      gain.gain.setValueAtTime(.08, audio.currentTime);
      gain.gain.exponentialRampToValueAtTime(.001, audio.currentTime + .35);
      oscillator.start();
      oscillator.stop(audio.currentTime + .35);
    } catch (_) {}
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('#sound-button');
    if (!button) return;
    sound = !sound;
    if (sound) {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (AudioCtx) {
        audio = audio || new AudioCtx();
        audio.resume();
      }
      beep();
    }
    button.querySelector('span').textContent = sound ? 'Sesi kapat' : 'Sesi aç';
  });

  function show(request) {
    active = request;
    const reward = request.type === 'reward';
    $('approval-title').textContent = reward ? 'Ödül onayı bekleniyor.' : 'Damga onayı bekleniyor.';
    $('approval-subtitle').textContent = reward
      ? 'Ödülü teslim etmeden önce müşterinin isteğini onaylayın.'
      : 'Müşterinin isteğini kontrol ederek işlemi tamamlayın.';
    $('approval-branch').textContent = 'Mackbear ' + request.branch;
    $('approval-initials').textContent = request.initials;
    $('approval-name').textContent = request.customer;
    $('approval-username').textContent = '@' + request.username;
    $('approval-stamps').textContent = `${request.stamps} / ${request.goal || goal}`;
    $('approval-type').textContent = reward ? `${request.reward_name} (−${request.stamp_cost} damga)` : '+1 damga';
    $('approval-time').textContent = request.created_at;
    $('approval-error').hidden = true;
    if (!dialog.open) dialog.showModal();
  }

  function renderList() {
    const list = $('pending-list');
    if (!list) return;
    list.replaceChildren();

    if (!queue.length) {
      const empty = document.createElement('div');
      empty.className = 'empty compact';
      const strong = document.createElement('strong');
      strong.textContent = 'Bekleyen istek yok';
      const p = document.createElement('p');
      p.textContent = 'Yeni müşteri istekleri otomatik olarak açılır.';
      empty.append(strong, p);
      list.appendChild(empty);
      return;
    }

    queue.forEach(request => {
      const row = document.createElement('div');
      row.className = 'pending-item';
      const user = document.createElement('div');
      user.className = 'table-user';
      const avatar = document.createElement('span');
      avatar.className = 'avatar small';
      avatar.textContent = request.initials;
      const copy = document.createElement('div');
      const name = document.createElement('strong');
      name.textContent = request.customer;
      const detail = document.createElement('small');
      detail.textContent = `@${request.username} · ${request.branch} · ${request.type === 'reward' ? 'Ödül' : '1 damga'}`;
      copy.append(name, detail);
      user.append(avatar, copy);
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn primary small';
      button.textContent = 'İncele';
      button.addEventListener('click', () => {
        deferred.delete(request.id);
        show(request);
        updateCounts();
      });
      row.append(user, button);
      list.appendChild(row);
    });
  }

  function updateCounts() {
    const badge = $('pending-badge');
    badge.hidden = queue.length === 0;
    badge.textContent = queue.length;
    $('approval-queue').textContent = queue.length > 1 ? `${queue.length} bekleyen istek` : '';
  }

  function next() {
    const candidate = queue.find(request => !deferred.has(request.id));
    if (candidate) show(candidate);
    else {
      active = null;
      if (dialog.open) dialog.close();
    }
    updateCounts();
  }

  function onDashboard() {
    return Boolean(document.getElementById('pending-list'));
  }

  async function refreshDashboard() {
    if (!onDashboard()) return;
    // Avoid interrupting an administrator who is entering a correction.
    if (document.querySelector('.row-details[open]')) return;
    try {
      const requestedUrl = location.href;
      window.MackbearNavigation?.clear();
      const response = await fetch(requestedUrl, { credentials: 'same-origin', cache: 'no-store' });
      if (!response.ok || response.redirected) return;
      const html = await response.text();
      if (location.href !== requestedUrl) return;
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const fresh = doc.getElementById('panel-main');
      const current = document.getElementById('panel-main');
      if (fresh && current) current.replaceChildren(...fresh.childNodes);
      renderList();
      updateCounts();
    } catch (_) {}
  }

  async function poll() {
    if (polling) return;
    polling = true;
    try {
      const data = await api(cfg.pending);
      queue = data.requests;
      goal = data.goal;
      const connection = $('connection');
      connection.className = 'connection online';
      connection.querySelector('span').textContent = 'Canlı bağlantı';

      const hasNew = queue.some(request => !known.has(request.id));
      queue.forEach(request => known.add(request.id));
      if (hasNew) beep();

      if (!busy) {
        if (active?.test) {
          if (queue.some(request => !deferred.has(request.id))) {
            next();
          }
        } else if (active && !queue.some(request => request.id === active.id)) {
          toast('Bu istek iptal edildi, süresi doldu veya başka bir ekranda sonuçlandırıldı.');
          next();
        } else if (!active) {
          next();
        }
      }
      renderList();
      updateCounts();

      if (!firstLoad && revision !== data.revision) await refreshDashboard();
      revision = data.revision;
      firstLoad = false;
    } catch (error) {
      const connection = $('connection');
      connection.className = 'connection offline';
      connection.querySelector('span').textContent = 'Bağlantı kesildi';
    } finally {
      polling = false;
    }
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('#test-popup-button');
    if (!button) return;
    if (active || busy) {
      toast('Test için önce açık olan isteği tamamlayın veya kapatın.');
      return;
    }
    button.disabled = true;
    toast('Test bildirimi 2 saniye içinde gösterilecek.');
    setTimeout(() => {
      button.disabled = false;
      if (active || busy) return;
      show({
        id: 'test',
        test: true,
        type: 'stamp',
        branch: button.dataset.branch || 'Serdivan',
        initials: 'TM',
        customer: 'Test Müşteri',
        username: 'test.musteri',
        stamps: 3,
        created_at: new Date().toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' }),
      });
      $('approval-title').textContent = 'Test: Damga onayı bekleniyor.';
      $('approval-subtitle').textContent = 'Bu bir deneme bildirimidir. Onaylama veya reddetme işlemi damga bakiyesini değiştirmez.';
      beep();
    }, 2000);
  });

  async function decide(decision) {
    if (!active || busy) return;
    if (active.test) {
      toast(decision === 'approve' ? 'Test bildirimi onaylandı.' : 'Test bildirimi reddedildi.');
      next();
      return;
    }
    busy = true;
    const id = active.id;
    $('approval-approve').disabled = true;
    $('approval-reject').disabled = true;
    try {
      await api(cfg.decide.replace('__ID__', encodeURIComponent(id)), {
        method: 'POST',
        body: { decision },
      });
      queue = queue.filter(request => request.id !== id);
      toast(decision === 'approve' ? 'İstek onaylandı.' : 'İstek reddedildi.');
      next();
      renderList();
      await refreshDashboard();
    } catch (error) {
      $('approval-error').textContent = error.message;
      $('approval-error').hidden = false;
    } finally {
      busy = false;
      $('approval-approve').disabled = false;
      $('approval-reject').disabled = false;
    }
  }

  function later() {
    if (busy) return;
    if (active) deferred.add(active.id);
    next();
  }

  $('approval-approve').addEventListener('click', () => decide('approve'));
  $('approval-reject').addEventListener('click', () => decide('reject'));
  $('approval-later').addEventListener('click', later);
  dialog.addEventListener('cancel', event => {
    event.preventDefault();
    later();
  });

  $('pending-button').addEventListener('click', () => {
    deferred.clear();
    if (queue.length) next();
    else toast('Onay bekleyen istek yok.');
  });

  function bindStaffForms() {
    document.querySelectorAll('[data-staff-form]').forEach(form => {
      if (form.dataset.bound === '1') return;
      form.dataset.bound = '1';
      const role = form.querySelector('[data-role]');
      const branch = form.querySelector('[data-staff-branch]');
      const sync = () => {
        branch.disabled = false;
        branch.required = true;
      };
      role.addEventListener('change', sync);
      sync();
    });
  }

  bindStaffForms();
  document.addEventListener('panel:navigated', () => {
    bindStaffForms();
    renderList();
    updateCounts();
    const soundButton = document.getElementById('sound-button');
    if (soundButton) soundButton.querySelector('span').textContent = sound ? 'Sesi kapat' : 'Sesi aç';
  });

  function schedule() {
    setTimeout(async () => {
      await poll();
      schedule();
    }, document.hidden ? 4000 : 1500);
  }

  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
  poll();
  schedule();
});
