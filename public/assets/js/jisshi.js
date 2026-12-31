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

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('?route=sw.js').catch(() => {});
  }
})();
