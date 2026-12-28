const site = encodeURIComponent('https://lawqik.com/');

const networks = [
  {
    key: 'facebook', label: 'Facebook', hosts: ['facebook.com', 'fb.com', 'fb.me'],
    share: `https://www.facebook.com/sharer/sharer.php?u=${site}`,
    icon: '<path d="M14 21v-8h3l.5-4H14V7c0-1 .4-2 2-2h2V2.2L15.4 2C12 2 10 4 10 7.5V9H7v4h3v8z" fill="currentColor" stroke="none"/>',
  },
  {
    key: 'instagram', label: 'Instagram', hosts: ['instagram.com'],
    icon: '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.8" r="1" fill="currentColor" stroke="none"/>',
  },
  {
    key: 'linkedin', label: 'LinkedIn', hosts: ['linkedin.com'],
    share: `https://www.linkedin.com/sharing/share-offsite/?url=${site}`,
    icon: '<path fill="currentColor" stroke="none" d="M4 9h4v12H4zM6 3a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm8 8.4V9h-4v12h4v-6.8c0-1.6.8-2.4 2-2.4s2 .8 2 2.4V21h4v-7.4c0-3.3-1.7-4.9-4.1-4.9-1.8 0-3.1 1-3.9 2.7z"/>',
  },
  {
    key: 'youtube', label: 'YouTube', hosts: ['youtube.com', 'youtu.be'],
    icon: '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z" fill="currentColor" stroke="none"/>',
  },
  {
    key: 'x', label: 'X', hosts: ['x.com', 'twitter.com'],
    share: `https://twitter.com/intent/tweet?url=${site}`,
    icon: '<path stroke-width="1.5" d="M4 3h4l12 18h-4zM20 3 13 11M11 13l-7 8"/>',
  },
  {
    key: 'whatsapp', label: 'WhatsApp',
    share: `https://wa.me/?text=${site}`,
    icon: '<path d="M5 17.5a9 9 0 1 1 3 2.8L3 22z"/><path d="M8.3 7.9c-.7.5-.9 1.5-.4 2.6 1 2.3 2.6 3.8 4.9 4.8 1.1.5 2.1.3 2.6-.4l.7-1.2-2.2-1.1-.8 1c-1.3-.6-2.1-1.4-2.7-2.7l1-.8-1.1-2.2z" fill="currentColor" stroke="none"/>',
  },
];

function profileUrl(network, value) {
  if (typeof value !== 'string' || !value) return null;
  if (network.key === 'whatsapp') {
    const digits = value.replace(/[\s()+.-]/g, '');
    const international = /^[6-9]\d{9}$/.test(digits) ? '91' + digits : digits;
    return /^[1-9]\d{9,14}$/.test(international) ? `https://wa.me/${international}` : null;
  }

  try {
    const url = new URL(value);
    if (url.protocol !== 'https:' || url.username || url.password || !network.hosts.some(host =>
      url.hostname === host || url.hostname.endsWith('.' + host))) return null;
    return url.href;
  } catch {
    return null;
  }
}

export function renderFooterSocial(container, contacts) {
  const links = networks.flatMap(network => {
    const profile = profileUrl(network, contacts?.[network.key]);
    const href = profile || network.share;
    if (!href) return [];

    const label = profile
      ? (network.key === 'whatsapp' ? 'Contact LawQik on WhatsApp' : `LawQik on ${network.label}`)
      : `Share LawQik on ${network.label}`;
    const link = document.createElement('a');
    link.href = href;
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.setAttribute('aria-label', label);
    link.title = label;
    link.innerHTML = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${network.icon}</svg>`;
    return [link];
  });

  container.replaceChildren(...links);
}

const standalone = document.querySelector('[data-footer-social-standalone]');
if (standalone) {
  renderFooterSocial(standalone, null);
  fetch('/api/v1/apps/client/contacts', { headers: { Accept: 'application/json' } })
    .then(response => response.ok ? response.json() : null)
    .then(response => { if (response?.data) renderFooterSocial(standalone, response.data); })
    .catch(() => {});
}
