/* LawQik website — mobile app download page. */
(() => {
  'use strict';

  const { api, $, esc, icon } = window.App;

  async function loadDownloadLink() {
    const box = $('#appDownloadBox');
    if (!box) return;
    try {
      const contacts = await api.get('/apps/client/contacts', { auth: false });
      const url = contacts && typeof contacts.download_url === 'string' ? contacts.download_url : '';
      if (!/^https:\/\//i.test(url)) return;
      box.innerHTML = `<div class="notice notice-navy" style="align-items:center;flex-wrap:wrap">
        ${icon('download')}
        <span style="flex:1;min-width:200px"><strong>Download the LawQik client app</strong> on your phone and sign in with your LawQik account.</span>
        <a class="btn btn-gold" href="${esc(url)}" target="_blank" rel="noopener noreferrer">Get the LawQik app ${icon('arrow-up-right')}</a>
      </div>`;
    } catch {
      /* Keep the "installation link is currently unavailable" notice. */
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    window.App.mountChrome({ active: '' });
    window.App.initReveal();
    loadDownloadLink();
  });
})();
