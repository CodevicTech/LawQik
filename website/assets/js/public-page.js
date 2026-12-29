document.addEventListener('DOMContentLoaded', () => {
  window.App.mountChrome({ active: ({services:'services',qa:'qa','bns-bnss-search':'codes'})[location.pathname.split('/')[1]] || '' });
  window.App.initReveal();
});
