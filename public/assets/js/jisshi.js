(() => {
  document.querySelectorAll('[data-autosubmit]').forEach((element) => {
    element.addEventListener('change', () => element.form?.requestSubmit());
  });

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });

  document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;
    button.addEventListener('click', () => {
      const visible = input.type === 'text';
      input.type = visible ? 'password' : 'text';
      button.textContent = visible ? 'Mostra' : 'Nascondi';
      button.setAttribute('aria-pressed', String(!visible));
      input.focus();
    });
  });

  const activeMobileLink = document.querySelector('.mobile-nav a.active');
  activeMobileLink?.scrollIntoView({ block: 'nearest', inline: 'center' });

  document.querySelectorAll('.attendance-options input').forEach((input) => {
    input.addEventListener('change', () => {
      const row = input.closest('tr');
      if (row) row.dataset.attendance = input.value;
    });
  });

  const pollReference = async (element, mode) => {
    const body = new FormData();
    body.append('_csrf', element.dataset.csrf || '');
    body.append('mode', mode);
    if (mode === 'single') body.append('dataset_code', element.dataset.referenceProgress || '');
    try {
      const response = await fetch('?route=reference_progress', { method: 'POST', body, credentials: 'same-origin' });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.error || 'polling');
      if (mode === 'all') {
        const all = data.update_all || {};
        const bar = element.querySelector('[data-update-all-bar]');
        const text = element.querySelector('[data-update-all-text]');
        const status = element.querySelector('[data-update-all-status]');
        if (bar) bar.style.width = `${all.progress_percent || 0}%`;
        if (status) status.textContent = all.status || '';
        if (text) text.textContent = `${all.done || 0}/${all.total || 0} dataset · ${all.progress_percent || 0}%${all.current ? ` · in corso: ${all.current}` : ''}${data.current ? ` · ${data.current.processed_records || 0} record` : ''}`;
        if (all.status === 'running') { window.setTimeout(() => pollReference(element, mode), 600); return; }
        window.location.reload(); return;
      }
      const bar = element.querySelector('[data-progress-bar]');
      const text = element.querySelector('[data-progress-text]');
      if (bar && data.progress_percent !== null) bar.style.width = `${data.progress_percent}%`;
      if (text) text.textContent = `${data.progress_percent === null ? 'Avanzamento in corso' : `${String(data.progress_percent).replace('.', ',')}%`} · ${data.processed_records || 0} record · ${String(data.elapsed_seconds || 0).replace('.', ',')} s · automatico, nessun click necessario`;
      if (data.phase === 'processing') { window.setTimeout(() => pollReference(element, mode), 600); return; }
      window.location.reload();
    } catch (error) {
      window.setTimeout(() => pollReference(element, mode), 3000);
    }
  };
  document.querySelectorAll('[data-reference-progress]').forEach((element) => pollReference(element, 'single'));
  document.querySelectorAll('[data-reference-update-all]').forEach((element) => {
    const status = element.querySelector('[data-update-all-status]')?.textContent;
    if (status === 'running') pollReference(element, 'all');
  });

  document.querySelectorAll('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));


  const b64urlToBuffer = (value) => {
    const padded = value.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - value.length % 4) % 4);
    const raw = atob(padded); const bytes = new Uint8Array(raw.length);
    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
    return bytes.buffer;
  };
  const bufferToB64url = (buffer) => {
    const bytes = new Uint8Array(buffer); let raw = '';
    bytes.forEach((b) => { raw += String.fromCharCode(b); });
    return btoa(raw).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  };
  const postJson = async (route, csrf, payload = {}) => {
    const response = await fetch(`?route=${route}`, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(payload) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.ok) throw new Error(data.error || 'Operazione non riuscita.');
    return data;
  };
  const passkeyStatus = (text) => document.querySelectorAll('[data-passkey-status]').forEach((el) => { el.textContent = text; });
  document.querySelectorAll('[data-passkey-register]').forEach((button) => button.addEventListener('click', async () => {
    try {
      if (!window.PublicKeyCredential) throw new Error('Passkey non supportata da questo browser.');
      passkeyStatus('Segui le istruzioni del dispositivo…');
      const options = await postJson('webauthn_register_options', button.dataset.csrf);
      const credential = await navigator.credentials.create({ publicKey: {
        challenge: b64urlToBuffer(options.challenge), rp: options.rp,
        user: { id: b64urlToBuffer(options.user.id), name: options.user.name, displayName: options.user.displayName },
        pubKeyCredParams: options.pubKeyCredParams, timeout: options.timeout, attestation: options.attestation,
        authenticatorSelection: options.authenticatorSelection,
        excludeCredentials: (options.excludeCredentials || []).map((c) => ({ type: c.type, id: b64urlToBuffer(c.id) })),
      }});
      await postJson('webauthn_register_verify', button.dataset.csrf, {
        label: document.getElementById('passkey-label')?.value || 'Passkey',
        clientDataJSON: bufferToB64url(credential.response.clientDataJSON),
        attestationObject: bufferToB64url(credential.response.attestationObject),
      });
      passkeyStatus('Passkey registrata.'); window.location.reload();
    } catch (error) { passkeyStatus(error.message || 'Registrazione passkey non riuscita.'); }
  }));
  document.querySelectorAll('[data-passkey-login]').forEach((button) => button.addEventListener('click', async () => {
    try {
      if (!window.PublicKeyCredential) throw new Error('Passkey non supportata da questo browser.');
      passkeyStatus('Segui le istruzioni del dispositivo…');
      const options = await postJson('webauthn_login_options', button.dataset.csrf);
      const credential = await navigator.credentials.get({ publicKey: { challenge: b64urlToBuffer(options.challenge), rpId: options.rpId, timeout: options.timeout, userVerification: options.userVerification, allowCredentials: [] } });
      const result = await postJson('webauthn_login_verify', button.dataset.csrf, {
        credentialId: bufferToB64url(credential.rawId),
        clientDataJSON: bufferToB64url(credential.response.clientDataJSON),
        authenticatorData: bufferToB64url(credential.response.authenticatorData),
        signature: bufferToB64url(credential.response.signature),
      });
      window.location.href = result.redirect || '?page=dashboard';
    } catch (error) { passkeyStatus(error.message || 'Accesso con passkey non riuscito.'); }
  }));

  const themeSelect = document.querySelector('[data-theme-select]');
  const applyTheme = (theme) => {
    if (theme === 'dark' || theme === 'light') document.documentElement.dataset.theme = theme;
    else delete document.documentElement.dataset.theme;
    if (themeSelect) themeSelect.value = theme;
  };
  try { applyTheme(localStorage.getItem('jisshi-theme') || 'auto'); } catch (_) { applyTheme('auto'); }
  themeSelect?.addEventListener('change', () => {
    applyTheme(themeSelect.value);
    try { localStorage.setItem('jisshi-theme', themeSelect.value); } catch (_) {}
  });

  let installPrompt = null;
  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault(); installPrompt = event;
    document.querySelectorAll('[data-install-app]').forEach((button) => { button.hidden = false; });
  });
  document.querySelectorAll('[data-install-app]').forEach((button) => button.addEventListener('click', async () => {
    if (!installPrompt) return; await installPrompt.prompt(); installPrompt = null; button.hidden = true;
  }));
  const pwaStatus = (text) => document.querySelectorAll('[data-pwa-status]').forEach((el) => { el.textContent = text; });
  document.querySelectorAll('[data-push-subscribe]').forEach((button) => button.addEventListener('click', async () => {
    try {
      if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) throw new Error('Notifiche push non supportate da questo browser.');
      const permission = await Notification.requestPermission();
      if (permission !== 'granted') throw new Error('Permesso notifiche non concesso.');
      const registration = await navigator.serviceWorker.ready;
      const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64urlToBuffer(button.dataset.vapid) });
      const json = subscription.toJSON();
      await postJson('push_subscribe', button.dataset.csrf, { endpoint: json.endpoint, p256dh: json.keys?.p256dh, auth: json.keys?.auth, label: navigator.platform || 'Dispositivo' });
      pwaStatus('Notifiche attivate su questo dispositivo con testi generici.');
    } catch (error) { pwaStatus(error.message || 'Attivazione notifiche non riuscita.'); }
  }));
  document.querySelectorAll('[data-push-test]').forEach((button) => button.addEventListener('click', async () => {
    try {
      if (!('serviceWorker' in navigator) || !('Notification' in window)) throw new Error('Notifiche non supportate.');
      if (await Notification.requestPermission() !== 'granted') throw new Error('Permesso notifiche non concesso.');
      const registration = await navigator.serviceWorker.ready;
      await registration.showNotification('Jisshi', { body: 'Hai un aggiornamento da verificare.', icon: '?route=pwa_icon&size=192' });
      pwaStatus('Notifica locale di prova inviata.');
    } catch (error) { pwaStatus(error.message || 'Prova notifica non riuscita.'); }
  }));

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('?route=sw.js').then((registration) => {
      registration.addEventListener('updatefound', () => {
        const worker = registration.installing;
        worker?.addEventListener('statechange', () => {
          if (worker.state === 'installed' && navigator.serviceWorker.controller) {
            pwaStatus('Nuova versione dell’interfaccia disponibile: ricarica la pagina per aggiornarla.');
          }
        });
      });
    }).catch(() => {});
  }
})();
