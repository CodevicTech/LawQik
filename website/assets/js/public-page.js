document.addEventListener('DOMContentLoaded', () => {
  window.App.mountChrome({ active: location.pathname.startsWith('/services/') ? 'services' : '' });
  window.App.initReveal();
});
