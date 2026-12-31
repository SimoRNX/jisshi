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

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('?route=sw.js').catch(() => {});
  }
})();
