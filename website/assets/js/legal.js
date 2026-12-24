/* LawQik website - shared behaviour for footer legal, privacy and support pages. */
(() => {
  'use strict';

  const { api, $, esc, icon } = window.App;

  const CHANNEL_FIELDS = [
    { key: 'email', label: 'Email', iconName: 'mail' },
    { key: 'whatsapp', label: 'WhatsApp', iconName: 'phone' },
  ];

  function safeHref(value) {
    const raw = String(value || '').trim();
    if (!raw) return '';
    if (/^https:\/\/[^\s]+$/i.test(raw)) return raw;
    if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(raw)) return `mailto:${raw}`;
    return '';
  }

  function renderContactChannels() {
    const root = $('[data-contact-channels]');
    if (!root) return;
    root.innerHTML = `<div class="price-line"><span>Loading published contact channels...</span><span><span class="spinner" style="width:16px;height:16px;border-width:2px"></span></span></div>`;

    api
      .get('/apps/client/contacts', { auth: false })
      .then((data) => {
        const rows = CHANNEL_FIELDS.map((field) => {
          const raw = data && typeof data[field.key] === 'string' ? data[field.key].trim() : '';
          if (field.key === 'whatsapp') {
            const number = window.App.whatsappNumber(raw);
            return { ...field, value: '+' + number, href: 'https://wa.me/' + number };
          }
          return raw ? { ...field, value: raw, href: safeHref(raw) } : null;
        }).filter(Boolean);

        if (!rows.length) {
          root.innerHTML = `<div class="notice notice-gold" role="status">${icon('info')}<span><strong>No contact channels are published yet.</strong> Email and WhatsApp details have not been configured in LawQik's published site settings. They will appear here once published. Do not send account passwords or one-time codes to any address you are unsure about.</span></div>`;
          return;
        }

        const items = rows
          .map((row) => {
            const value = row.href
              ? `<a href="${esc(row.href)}"${row.href.startsWith('https://') ? ' target="_blank" rel="noopener noreferrer"' : ''}>${esc(row.value)}</a>`
              : esc(row.value);
            return `<li>${icon(row.iconName)}<span><strong>${esc(row.label)}:</strong> ${value}</span></li>`;
          })
          .join('');

        root.innerHTML = `
          <ul class="check-list" style="margin-top:0">${items}</ul>
          <p class="hint" style="margin:12px 0 0">These channels are read from LawQik's published contact settings. Fields that are not configured are not shown with placeholder details.</p>`;
      })
      .catch(() => {
        root.innerHTML = `<div class="notice notice-gold" role="status">${icon('alert-circle')}<span><strong>Published contact channels could not be loaded.</strong> Refresh this page to try again. The rest of this page and the <a href="/grievance/">grievance page</a> remain available.</span></div>`;
      });
  }

  document.addEventListener('DOMContentLoaded', () => {
    window.App.mountChrome({ active: '' });
    window.App.initReveal();
    renderContactChannels();
  });
})();
