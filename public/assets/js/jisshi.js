document.querySelectorAll('[data-autosubmit]').forEach((element) => {
  element.addEventListener('change', () => element.form?.submit());
});
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('?route=sw.js').catch(() => {});
}
