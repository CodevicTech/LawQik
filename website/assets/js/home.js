(() => {
  'use strict';

  const { api, Auth, $, esc, money, timeAgo, formatDate, icon, lawyerCard, bindSaveButtons, emptyState } = window.App;

  function excerpt(text, limit = 180) {
    const value = String(text || '').replace(/\s+/g, ' ').trim();
    return value.length > limit ? `${value.slice(0, limit).trimEnd()}…` : value;
  }

  async function loadPackages() {
    const target = $('#instantFromPrice');
    if (!target) return;
    try {
      const packages = await api.get('/consultation-packages', { auth: false });
      const prices = (packages || [])
        .map((pkg) => Number(pkg.price_minor))
        .filter((value) => Number.isFinite(value) && value > 0);
      if (prices.length) {
        target.textContent = `From ${money(Math.min(...prices))} + GST`;
      }
    } catch {
      /* Keep the static fallback. */
    }
  }

  /* Live "from" fees for the fixed-price service cards. Fees come from the
     public fee catalogues; nothing is hardcoded in the page. */
  async function loadServiceFees() {
    const set = (id, fee, currency = 'INR') => {
      const el = $(`#${id}`);
      if (!el || !fee) return;
      const amount = Number(fee.amount);
      const tax = Number(fee.tax || 0);
      const total = Number(fee.total || amount + tax);
      if (!Number.isFinite(amount) || amount <= 0) return;
      el.textContent = tax > 0
        ? `From ${money(amount, currency)} + GST`
        : `From ${money(Number.isFinite(total) && total > 0 ? total : amount, currency)}`;
    };
    await Promise.allSettled([
      api.get('/written-advice/fees', { auth: false }).then((res) => {
        const list = Array.isArray(res) ? res : [];
        const fee = list.find((item) => item && item.is_active !== false) || list[0];
        if (fee) set('writtenFromPrice', { amount: fee.amount_minor, tax: fee.tax_minor, total: fee.total_minor }, fee.currency || 'INR');
      }),
      api.get('/document-analysis/fees', { auth: false }).then((res) => {
        const fee = res && res.ai_only;
        if (fee) set('documentFromPrice', { amount: fee.base_minor ?? fee.amount_minor, tax: fee.tax_minor, total: fee.total_minor }, fee.currency || 'INR');
      }),
      api.get('/drafting/types', { auth: false }).then((res) => {
        const fee = res && res.fee;
        if (fee) set('draftingFromPrice', { amount: fee.amount_minor ?? fee.base_minor, tax: fee.tax_minor, total: fee.total_minor }, fee.currency || 'INR');
      }),
    ]);
  }

  async function loadLawyers() {
    const target = $('#homeLawyers');
    if (!target) return;
    try {
      const result = await api.get('/lawyers/search', {
        auth: false,
        query: { per_page: 4, sort: 'rating' },
      });
      const rows = (result && result.data) || [];

      if (!rows.length) {
        target.innerHTML = emptyState({
          iconName: 'users',
          title: 'Advocate profiles are being updated',
          text: 'Browse the full directory to see all available advocates.',
          action: '<a class="btn btn-navy btn-sm" href="/lawyers/">Open directory</a>',
        });
        return;
      }

      target.innerHTML = rows.slice(0, 4).map((lawyer) => lawyerCard(lawyer)).join('');
      bindSaveButtons(target);
    } catch {
      target.innerHTML = emptyState({
        iconName: 'users',
        title: 'Could not load advocates',
        text: 'The directory is temporarily unavailable. Please try again.',
        action: '<a class="btn btn-outline btn-sm" href="/lawyers/">Open directory</a>',
      });
    }
  }

  function questionCard(post) {
    const id = encodeURIComponent(post.id);
    const count = Number(post.response_count || 0);
    return `<article class="qa-card public-question-card">
      <div class="qa-card-top">
        <span class="badge badge-outline">${esc(post.category || 'Advice')}</span>
        <span class="badge ${count ? 'badge-success' : 'badge-warning'}">${count ? `${icon('check-circle')} Answered` : `${icon('clock')} Unanswered`}</span>
      </div>
      <h3><a href="/qa/${id}/">${esc(post.title)}</a></h3>
      <p class="qa-body">${esc(excerpt(post.answer_body || post.body, 180))}</p>
      <div class="qa-meta">
        ${post.answer_author ? `<span>${icon('user-check')} ${esc(post.answer_author)}</span>` : ''}
        ${post.answered_at ? `<span>${icon('calendar')} ${esc(formatDate(post.answered_at))}</span>` : `<span>${icon('clock')} ${esc(timeAgo(post.created_at))}</span>`}
        <span>${icon('message-circle')} ${count} ${count === 1 ? 'answer' : 'answers'}</span>
      </div>
      <a class="link-arrow public-question-link" href="/qa/${id}/">Read full answer ${icon('arrow-right')}</a>
    </article>`;
  }

  /* Home "Free questions and answers" section — public read-only API, visible to guests. */
  async function loadPublicQuestions() {
    const target = $('#publicQuestions');
    const section = $('#public-questions');
    if (!target || !section) return;
    try {
      const payload = await api.get('/community/public-posts', {
        auth: false,
        query: { answered: 1, per_page: 3 },
      });
      const rows = Array.isArray(payload?.data) ? payload.data : [];
      if (!rows.length) return;
      target.innerHTML = rows.slice(0, 3).map(questionCard).join('');
      section.hidden = false;
    } catch {
      // The separate Q&A entry point stays available without the answer feed.
    }
  }

  async function loadQuestions() {
    const target = $('#homeQuestions');
    if (!target) return;

    target.innerHTML = `<div class="loading-block" style="padding:12px 0"><span class="spinner"></span><span>Loading recent questions…</span></div>`;
    try {
      const result = Auth.isLoggedIn()
        ? await api.get('/community/posts', { query: { section: 'advice' } })
        : await api.get('/community/public-posts', { auth: false, query: { per_page: 2 } });
      const rows = (result && result.data) || [];
      if (!rows.length) {
        target.innerHTML = `<div class="notice">
          ${icon('message-circle')}
          <span>No community questions yet. <a href="/qa/?ask=1"><strong>Be the first to ask</strong></a>.</span>
        </div>`;
        return;
      }
      target.innerHTML = rows
        .slice(0, 2)
        .map(
          (post) => `<a class="qa-card" href="${Auth.isLoggedIn() ? '/qa/?post='+encodeURIComponent(post.id) : '/qa/'+encodeURIComponent(post.id)+'/'}" style="display:block;padding:16px 18px">
            <div class="row-between" style="gap:8px;margin-bottom:6px">
              <span class="badge badge-gold">${esc(post.category || 'Advice')}</span>
              <span class="tiny muted">${esc(timeAgo(post.created_at))}</span>
            </div>
            <strong style="display:block;color:var(--navy);font-size:0.95rem;line-height:1.35">${esc(post.title)}</strong>
            <div class="qa-meta" style="margin-top:6px">
              <span>${icon('message-circle')} ${Number(post.response_count || 0)} ${Number(post.response_count) === 1 ? 'answer' : 'answers'}</span>
              <span>${icon('eye')} ${Number(post.views || 0)} views</span>
            </div>
          </a>`,
        )
        .join('');
    } catch {
      target.textContent = 'Recent questions are unavailable right now.';
      target.classList.add('muted', 'small');
    }
  }

  function businessCard(service) {
    const id = encodeURIComponent(service.public_id || '');
    const fee = Number(service.total_minor || 0);
    const feeText = Number.isFinite(fee) && fee > 0 ? money(fee, 'INR') : 'See fee';
    return `<a class="service-card biz-service-card" href="/services/business-services/?service=${id}">
      ${window.App.businessHeading(service)}
      <div class="sc-body">
        <p>${esc(service.description || 'Specialist legal service')}</p>
        <div class="sc-foot"><span class="price">${esc(feeText)}</span><span class="biz-action">Get started ${icon('arrow-right')}</span></div>
      </div>
    </a>`;
  }

  /* Home "Business services" cards — specialist services from the public client contacts feed. */
  function renderBusinessServices(services) {
    const target = $('#homeBusinessServices');
    if (!target) return;
    if (!Array.isArray(services) || !services.length) {
      target.innerHTML = `<div class="notice" style="grid-column:1/-1">${icon('info')}<span>Specialist services are being updated. <a href="/services/business-services/"><strong>Open Business Services</strong></a> to see what is available.</span></div>`;
      return;
    }
    const keywords = ['company', 'gst', 'food', 'trademark', 'udyam', 'msme', 'licen', 'registration', 'compliance'];
    const rank = (svc) => {
      const title = String(svc.title || '').toLowerCase();
      return keywords.some((word) => title.includes(word)) ? 0 : 1;
    };
    const ranked = [...services].sort(
      (a, b) => Number(b.featured_business === true) - Number(a.featured_business === true) || rank(a) - rank(b),
    );
    target.innerHTML = ranked.slice(0, 6).map(businessCard).join('');
  }

  function applyAppDownload(downloadUrl) {
    const buttons = document.querySelectorAll('#appDownloadCta, #heroAppCta');
    if (typeof downloadUrl !== 'string' || !/^https:\/\//i.test(downloadUrl)) return;
    for (const cta of buttons) {
      cta.href = downloadUrl;
      cta.target = '_blank';
      cta.rel = 'noopener noreferrer';
      cta.innerHTML = `Download the LawQik app ${icon('arrow-up-right')}`;
    }
  }

  /* App download link and specialist services come from the same public client contacts feed. */
  async function loadAppContacts() {
    try {
      const contacts = await api.get('/apps/client/contacts', { auth: false });
      if (!contacts) return;
      renderBusinessServices(contacts.custom_services);
      applyAppDownload(contacts.download_url);
    } catch {
      /* Keep the static fallback and the app page link. */
    }
  }

  function loadHeroActivity() {
    const consultations = $('#heroConsultationStatus');
    const lawyers = $('#heroLawyerStatus');
    if (!consultations || !lawyers) return;

    async function refresh() {
      if (!document.hidden) {
        const options = { auth: false, signal: AbortSignal.timeout(6000) };
        const [sessions, advocates] = await Promise.allSettled([
          api.get('/instant-consultation-activity', options),
          api.get('/lawyers/search', { ...options, query: { online_only: 1, per_page: 1 } }),
        ]);
        const ongoing = sessions.value?.ongoing;
        const online = advocates.value?.meta?.total;
        consultations.textContent = Number.isSafeInteger(ongoing) && ongoing > 0
          ? `${ongoing.toLocaleString('en-IN')} instant ${ongoing === 1 ? 'consultation' : 'consultations'} in progress`
          : 'Consultations on LawQik';
        lawyers.hidden = !Number.isSafeInteger(online) || online <= 0;
        lawyers.textContent = Number.isSafeInteger(online) && online > 0
          ? `${online.toLocaleString('en-IN')} ${online === 1 ? 'advocate' : 'advocates'} online`
          : 'Chat, voice and video';
      }
      window.setTimeout(refresh, 30000);
    }

    refresh();
  }

  document.addEventListener('DOMContentLoaded', () => {
    window.App.mountChrome({ active: 'home' });
    loadHeroActivity();
    loadPackages();
    loadServiceFees();
    loadLawyers();
    loadQuestions();
    loadPublicQuestions();
    loadAppContacts();
  });
})();

// Retain the bundled hero when the catalogue is unavailable.
(window.lawqikVisuals || fetch('/api/v1/home-visuals').then(r => r.json())).then(({hero, banners, editor = {}}) => {
  for (const [id, text] of Object.entries(editor.sections || {})) {
    const section = document.getElementById(id);
    const title = section?.querySelector('h2');
    if (title) title.textContent = text;
    if (section && editor.hidden?.[id]) section.style.display = 'none';
  }
  if (editor.notice) {
    const bar = document.createElement('div');
    bar.style.cssText = 'background:#ffe6a6;color:#062448;text-align:center;padding:12px;font-weight:600;overflow-wrap:anywhere';
    bar.textContent = editor.notice;
    document.querySelector('.hero-home')?.before(bar);
  }
  if (editor.quote && editor.attribution) {
    const quote = document.createElement('blockquote');
    quote.className = 'container';
    quote.style.cssText = 'max-width:760px;margin:36px auto;text-align:center;font-size:1.3rem;overflow-wrap:anywhere';
    quote.textContent = '“' + editor.quote + '”';
    const credit = document.createElement('footer');
    credit.style.cssText = 'margin-top:12px;font-size:1rem;font-weight:600';
    credit.textContent = editor.attribution;
    quote.append(credit);
    document.querySelector('#common-questions')?.before(quote);
  }
  const section = document.querySelector('.hero-home');
  if (!section) return;
  if (hero) {
    const image = section.querySelector('.hero-banner-image');
    if (hero.image_url !== '/assets/img/advocate-video-consult.jpg') {
      image.src = hero.image_url;
      image.alt = hero.title;
    }
    if (hero.title !== 'Legal help is one step away.') section.querySelector('h1').textContent = hero.title;
    section.querySelector('.hero-lead').textContent = hero.subtitle || '';
  }
  const strip = document.createElement('div');
  strip.className = 'container';
  for (const banner of banners || []) {
    const img = new Image();
    img.src = banner.image_url;
    img.alt = banner.title;
    img.style.cssText = 'width:100%;display:block;margin:20px auto;border-radius:16px';
    const link = document.createElement('a');
    if (/^(https:\/\/|\/(?!\/))/i.test(banner.link_url || '')) link.href = banner.link_url;
    link.append(img);
    strip.append(link);
  }
  if (strip.childElementCount) section.after(strip);
}).catch(() => {});
