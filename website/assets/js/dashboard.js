/* LawQik website — signed-in client dashboard.
   Hash-routed single page: overview, consultations, orders, payments, saved
   advocates, AI Lawyer, notifications and profile. Every amount, status and
   price comes from the API; nothing is calculated or hardcoded here. */
(() => {
  'use strict';

  const {
    api,
    Auth,
    $,
    $$,
    esc,
    money,
    formatDate,
    timeAgo,
    initials,
    icon,
    toast,
    modal,
    confirmDialog,
    emptyState,
    loadingBlock,
    statusBadge,
    setBusy,
    showFormError,
    clearFormError,
    mediaUrl,
    lawyerCard,
    consultationCheckout,
    goToCheckout,
    lawyerPhoto,
  } = window.App;

  /* ------------------------------------------------------------------ */
  /* Constants                                                           */
  /* ------------------------------------------------------------------ */
  const REVIEWED_KEY = 'lawqik.reviews.v1';

  const ROUTES = [
    {
      key: 'overview',
      label: 'Overview',
      icon: 'grid',
      title: 'Overview',
      subtitle: 'Your consultations, orders, payments and updates at a glance.',
    },
    {
      key: 'consultations',
      label: 'Consultations',
      icon: 'chat',
      title: 'My consultations',
      subtitle: 'Instant chats, calls and consultations with verified advocates.',
    },
    {
      key: 'orders',
      label: 'My orders',
      icon: 'file-text',
      title: 'My orders',
      subtitle: 'Written advice, document reviews and drafted documents.',
    },
    {
      key: 'payments',
      label: 'Payments',
      icon: 'receipt',
      title: 'Payments',
      subtitle: 'Every payment made through LawQik, with its current status.',
    },
    {
      key: 'saved',
      label: 'Saved advocates',
      icon: 'bookmark',
      title: 'Saved advocates',
      subtitle: 'Advocates you bookmarked to consult later.',
    },
    {
      key: 'ai',
      label: 'AI Lawyer',
      icon: 'sparkles',
      title: 'AI Lawyer',
      subtitle: 'Your AI questions, credit balance and history. AI output is general legal information, not advocate advice.',
    },
    {
      key: 'notifications',
      label: 'Notifications',
      icon: 'bell',
      title: 'Notifications',
      subtitle: 'Updates about your consultations, orders and payments.',
    },
    {
      key: 'profile',
      label: 'Profile & settings',
      icon: 'user',
      title: 'Profile & settings',
      subtitle: 'Manage your photo, contact details and preferences.',
    },
  ];

  const COUNT_KEYS = ['consultations', 'saved', 'notifications'];

  const CONSULT_ACTIVE = [
    'requested',
    'searching',
    'offered',
    'offer_sent',
    'waiting_customer_decision',
    'accepted',
    'active',
    'in_progress',
    'awaiting_assignment',
    'awaiting_lawyer',
    'callback_requested',
    'scheduled',
  ];
  const CONSULT_TERMINAL = ['completed', 'cancelled', 'expired', 'refunded', 'assignment_failed'];

  const CONSULT_FILTERS = [
    { key: 'all', label: 'All', test: () => true },
    { key: 'active', label: 'Active', test: (c) => CONSULT_ACTIVE.includes(c.status) },
    { key: 'pending', label: 'Payment pending', test: (c) => c.status === 'pending_payment' },
    { key: 'completed', label: 'Completed', test: (c) => c.status === 'completed' },
    {
      key: 'closed',
      label: 'Cancelled & closed',
      test: (c) => ['cancelled', 'expired', 'refunded', 'disputed', 'assignment_failed'].includes(c.status),
    },
  ];

  const WA_OPEN = ['awaiting_lawyer', 'assigned', 'in_progress', 'delivered'];
  const WA_CANCELLABLE_BLOCK = ['completed', 'cancelled', 'refunded', 'rejected', 'expired', 'disputed'];
  const DA_OPEN = ['processing'];
  const DRAFT_OPEN = ['ai_drafting', 'awaiting_review', 'lawyer_review', 'approved'];

  const ORDER_FILTERS = [
    { key: 'all', label: 'All' },
    { key: 'written_advice', label: 'Written advice' },
    { key: 'document_analysis', label: 'Document review' },
    { key: 'drafting', label: 'Drafting' },
  ];

  const SERVICE_LINKS = {
    written_advice: { href: '/services/written-advice/', label: 'Written legal advice' },
    document_analysis: { href: '/services/document-review/', label: 'Document review' },
    drafting: { href: '/services/legal-drafting/', label: 'Legal drafting' },
  };

  /* ------------------------------------------------------------------ */
  /* State + resource cache                                              */
  /* ------------------------------------------------------------------ */
  const loaders = {
    profile: () => api.get('/customer/profile'),
    consultations: (page) => api.get('/consultations', { query: { page } }),
    writtenAdvice: (page) => api.get('/written-advice/orders', { query: { page } }),
    documentAnalysis: (page) => api.get('/document-analysis/orders', { query: { page } }),
    drafting: (page) => api.get('/drafting/orders', { query: { page } }),
    payments: (page) => api.get('/payments', { query: { page } }),
    saved: () => api.get('/customer/saved-lawyers'),
    aiBalance: () => api.get('/ai/credits/balance'),
    aiHistory: (page) => api.get('/ai/credits/history', { query: { page } }),
    aiConversations: (page) => api.get('/ai/conversations', { query: { page } }),
    notifications: (page) => api.get('/notifications', { query: { page } }),
  };

  const cache = {};

  const state = {
    route: 'overview',
    isCustomer: false,
    catalog: null,
    catalogError: null,
    ui: {
      consultFilter: 'all',
      orderFilter: 'all',
      aiConvo: null,
      aiDetail: null,
      aiDetailError: null,
      aiDetailLoading: false,
      aiNew: false,
      aiLanguage: 'en',
      aiError: '',
      aiBusy: false,
    },
  };

  function entry(key) {
    if (!cache[key]) {
      cache[key] = { data: null, error: null, loading: false, loaded: false, promise: null };
    }
    return cache[key];
  }

  function authLost() {
    window.location.replace(window.App.loginUrl(`/dashboard/${window.location.hash}`));
  }

  function getResource(key, { force = false, page = 1, append = false } = {}) {
    const e = entry(key);
    if (!force && !append && e.loaded) return Promise.resolve(e);
    if (!force && !append && e.promise) return e.promise;
    e.loading = true;
    e.error = null;
    const request = Promise.resolve()
      .then(() => loaders[key](page))
      .then((data) => {
        if (append && e.data && Array.isArray(e.data.data) && data && Array.isArray(data.data)) {
          e.data = { ...data, data: [...e.data.data, ...data.data] };
        } else {
          e.data = data;
        }
        e.loaded = true;
        e.error = null;
        return e;
      })
      .catch((error) => {
        e.error = error;
        if (error && error.status === 401) authLost();
        return e;
      })
      .finally(() => {
        e.loading = false;
        if (e.promise === request) e.promise = null;
        updateCounts();
      });
    e.promise = request;
    return request;
  }

  function rows(key) {
    const data = entry(key).data;
    return data && Array.isArray(data.data) ? data.data : [];
  }

  function hasMore(key) {
    const data = entry(key).data;
    return Boolean(data && data.links && data.links.next);
  }

  function currentPage(key) {
    const data = entry(key).data;
    return Number((data && data.meta && data.meta.current_page) || 1);
  }

  function totalCount(key) {
    const data = entry(key).data;
    if (data && data.meta && typeof data.meta.total === 'number') return data.meta.total;
    if (Array.isArray(data)) return data.length;
    return rows(key).length;
  }

  function neededFor(route) {
    switch (route) {
      case 'overview':
        return ['consultations', 'writtenAdvice', 'documentAnalysis', 'drafting', 'aiBalance', 'notifications'];
      case 'consultations':
        return ['consultations'];
      case 'orders':
        return ['writtenAdvice', 'documentAnalysis', 'drafting'];
      case 'payments':
        return ['payments'];
      case 'saved':
        return ['saved'];
      case 'ai':
        return ['aiBalance', 'aiConversations', 'aiHistory'];
      case 'notifications':
        return ['notifications'];
      case 'profile':
        return ['profile'];
      default:
        return [];
    }
  }

  function loadCatalogSafe() {
    if (state.catalog) return Promise.resolve(state.catalog);
    return window.App.loadCatalog()
      .then((catalog) => {
        state.catalog = catalog;
        state.catalogError = null;
        return catalog;
      })
      .catch((error) => {
        state.catalogError = error;
        return null;
      });
  }

  /* ------------------------------------------------------------------ */
  /* Shared render helpers                                               */
  /* ------------------------------------------------------------------ */
  function panelError(error, keys) {
    return `<div class="panel">${emptyState({
      iconName: 'alert-circle',
      title: 'We could not load this right now',
      text: (error && error.message) || 'Please try again in a moment.',
      action: `<button class="btn btn-navy btn-sm" type="button" data-action="retry" data-keys="${esc(keys.join(','))}">${icon('refresh')} Try again</button>`,
    })}</div>`;
  }

  function loadingOrError(keys) {
    const failed = keys.map(entry).find((e) => e.error && !e.loaded);
    if (failed) return panelError(failed.error, keys);
    if (keys.map(entry).some((e) => !e.loaded)) return loadingBlock('Loading your account…');
    return '';
  }

  function moreButton(key, label = 'Load more') {
    if (!hasMore(key)) return '';
    const e = entry(key);
    return `<div class="row" style="justify-content:center;margin-top:18px">
      <button class="btn btn-outline btn-sm" type="button" data-action="more" data-key="${esc(key)}" data-label="${esc(label)}" ${e.loading ? 'disabled' : ''}>
        ${e.loading ? '<span class="spinner"></span> Loading…' : `${icon('chevron-down')} ${esc(label)}`}
      </button>
    </div>`;
  }

  function reviewedIds() {
    try {
      const raw = localStorage.getItem(REVIEWED_KEY);
      const parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      return [];
    }
  }

  function markReviewed(publicId) {
    try {
      const ids = reviewedIds();
      if (!ids.includes(publicId)) ids.push(publicId);
      localStorage.setItem(REVIEWED_KEY, JSON.stringify(ids.slice(-200)));
    } catch {
      /* storage may be unavailable */
    }
  }

  function serviceLink(orderId) {
    return window.Checkout && typeof window.Checkout.serviceLink === 'function'
      ? window.Checkout.serviceLink(orderId) || ''
      : '';
  }

  /* ------------------------------------------------------------------ */
  /* Navigation + routing                                                */
  /* ------------------------------------------------------------------ */
  function routeFromHash() {
    const raw = String(window.location.hash || '').replace(/^#\/?/, '').split(/[?/]/)[0].toLowerCase();
    return ROUTES.some((r) => r.key === raw) ? raw : 'overview';
  }

  function renderNav() {
    const nav = $('#dashNav');
    const tabs = $('#dashTabsMobile');
    if (nav) {
      nav.innerHTML = ROUTES.map(
        (r) => `<button type="button" data-route="${r.key}" class="${r.key === state.route ? 'is-active' : ''}">
          ${icon(r.icon)}<span>${esc(r.label)}</span>
          ${COUNT_KEYS.includes(r.key) ? '<span class="count-pill hide"></span>' : ''}
        </button>`,
      ).join('');
    }
    if (tabs) {
      tabs.innerHTML = ROUTES.map(
        (r) => `<button type="button" role="tab" data-route="${r.key}" class="${r.key === state.route ? 'is-active' : ''}">${icon(r.icon)} ${esc(r.label)}</button>`,
      ).join('');
    }
  }

  function syncNav() {
    $$('[data-route]').forEach((button) => {
      const active = button.dataset.route === state.route;
      button.classList.toggle('is-active', active);
      if (button.getAttribute('role') === 'tab') button.setAttribute('aria-selected', String(active));
      if (active && button.closest('.dash-tabs-mobile')) {
        button.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
      }
    });
  }

  function updateCounts() {
    if (!state.isCustomer) return;
    const counts = {};
    const c = entry('consultations');
    if (c.loaded) counts.consultations = rows('consultations').filter((x) => CONSULT_ACTIVE.includes(x.status)).length;
    const n = entry('notifications');
    if (n.loaded) counts.notifications = rows('notifications').filter((x) => !x.read_at).length;
    const s = entry('saved');
    if (s.loaded && Array.isArray(s.data)) counts.saved = s.data.length;

    $$('.dash-nav [data-route]').forEach((button) => {
      const pill = $('.count-pill', button);
      if (!pill) return;
      const value = counts[button.dataset.route] || 0;
      pill.textContent = value > 99 ? '99+' : String(value);
      pill.classList.toggle('hide', value <= 0);
    });
  }

  function updateSidebarUser() {
    const u = Auth.user || {};
    const avatar = $('#dashUserAvatar');
    const photo = u.profile_photo_url ? mediaUrl(u.profile_photo_url) : '';
    if (avatar) {
      avatar.innerHTML = photo
        ? `<img src="${esc(photo)}" alt="" onerror="this.parentNode.textContent='${esc(initials(u.name))}'">`
        : esc(initials(u.name));
    }
    const nameNode = $('#dashUserName');
    const emailNode = $('#dashUserEmail');
    if (nameNode) nameNode.textContent = u.name || 'Your account';
    if (emailNode) emailNode.textContent = u.email || u.phone_e164 || '';
  }

  function enterRoute() {
    if (!state.isCustomer) return;
    const route = routeFromHash();
    const changed = route !== state.route;
    state.route = route;
    const meta = ROUTES.find((r) => r.key === route) || ROUTES[0];
    const titleNode = $('#dashTitle');
    const subNode = $('#dashSubtitle');
    if (titleNode) titleNode.textContent = meta.title;
    if (subNode) subNode.textContent = meta.subtitle;

    $$('.dash-section').forEach((section) => section.classList.toggle('is-active', section.dataset.section === route));
    syncNav();

    const target = $(`#section-${route}`);
    const needs = neededFor(route);
    const stale = needs.map(entry).some((e) => !e.loaded && !e.error && !e.loading);
    if (target && stale && (!target.dataset.renderedRoute || target.dataset.renderedRoute !== route)) {
      target.innerHTML = loadingBlock('Loading your account…');
    }

    const jobs = needs.map((key) => getResource(key));
    if (route === 'profile') jobs.push(loadCatalogSafe());

    Promise.all(jobs).then(() => {
      if (state.route !== route) return;
      renderActive();
      if (route === 'ai' && state.ui.aiConvo && !state.ui.aiDetail && !state.ui.aiDetailLoading) {
        openConversation(state.ui.aiConvo);
      }
    });

    if (changed) window.scrollTo({ top: 0, behavior: 'auto' });
  }

  function renderActive() {
    const renderers = {
      overview: renderOverview,
      consultations: renderConsultations,
      orders: renderOrders,
      payments: renderPayments,
      saved: renderSaved,
      ai: renderAi,
      notifications: renderNotifications,
      profile: renderProfile,
    };
    const fn = renderers[state.route];
    if (fn) fn();
    updateCounts();
  }

  function refreshKeys(keys) {
    return Promise.all(keys.map((key) => getResource(key, { force: true }))).then(() => {
      renderActive();
    });
  }

  /* ------------------------------------------------------------------ */
  /* Overview                                                            */
  /* ------------------------------------------------------------------ */
  function orderAmount(order) {
    if (!order) return 0;
    if (order.service_order && typeof order.service_order.total_minor === 'number') return order.service_order.total_minor;
    if (order.price_snapshot && typeof order.price_snapshot.total_minor === 'number') return order.price_snapshot.total_minor;
    if (typeof order.total_minor === 'number') return order.total_minor;
    return 0;
  }

  function orderCurrency(order) {
    return (
      (order && order.service_order && order.service_order.currency) ||
      (order && order.price_snapshot && order.price_snapshot.currency) ||
      (order && order.currency) ||
      'INR'
    );
  }

  function pendingOrderItems() {
    const items = [];
    rows('writtenAdvice')
      .filter((o) => o.status === 'pending_payment')
      .forEach((o) => {
        items.push({
          kind: 'written_advice',
          id: o.public_id,
          serviceOrder: o.service_order_public_id || (o.service_order && o.service_order.public_id) || '',
          label: 'Written advice',
          detail: o.subject || (o.subcategory && o.subcategory.name) || '',
          amount: orderAmount(o),
          currency: orderCurrency(o),
        });
      });
    rows('drafting')
      .filter((o) => o.status === 'pending_payment')
      .forEach((o) => {
        items.push({
          kind: 'drafting',
          id: o.public_id,
          serviceOrder: serviceLink(o.public_id),
          label: 'Drafting',
          detail: o.draft_type || '',
          amount: 0,
          currency: 'INR',
        });
      });
    rows('documentAnalysis')
      .filter((o) => o.status === 'pending_payment')
      .forEach((o) => {
        items.push({
          kind: 'document_analysis',
          id: o.public_id,
          serviceOrder: serviceLink(o.public_id),
          label: 'Document review',
          detail: o.language === 'hi' ? 'Hindi' : 'English',
          amount: 0,
          currency: 'INR',
        });
      });
    return items;
  }

  function renderOverview() {
    const root = $('#section-overview');
    if (!root) return;
    root.dataset.renderedRoute = 'overview';
    const keys = neededFor('overview');
    const busy = loadingOrError(keys);
    if (busy) {
      root.innerHTML = busy;
      return;
    }

    const user = Auth.user || {};
    const hour = new Date().getHours();
    const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    const firstName = String(user.name || 'there').replace(/^Adv\.\s*/i, '').split(' ')[0];

    const consults = rows('consultations');
    const wa = rows('writtenAdvice');
    const da = rows('documentAnalysis');
    const drafts = rows('drafting');
    const notifications = rows('notifications');
    const balance = entry('aiBalance').data || {};

    const activeConsults = consults.filter((c) => CONSULT_ACTIVE.includes(c.status));
    const pendingConsults = consults.filter((c) => c.status === 'pending_payment');
    const pendingOrders = pendingOrderItems();
    const ordersOpen =
      wa.filter((o) => WA_OPEN.includes(o.status)).length +
      da.filter((o) => DA_OPEN.includes(o.status)).length +
      drafts.filter((o) => DRAFT_OPEN.includes(o.status)).length;
    const unread = notifications.filter((n) => !n.read_at).length;

    const pendingTotal = pendingConsults.length + pendingOrders.length;
    const pendingBanner = pendingTotal
      ? `<div class="notice notice-gold" style="margin-bottom:20px;align-items:center;flex-wrap:wrap">
          ${icon('alert-circle')}
          <div style="flex:1;min-width:220px">
            <strong>${pendingTotal} payment${pendingTotal === 1 ? '' : 's'} pending.</strong>
            Complete payment to confirm your booking or start your order.
          </div>
          <div class="row" style="gap:8px;flex-wrap:wrap">
            ${pendingConsults
              .map(
                (c) =>
                  `<button class="btn btn-gold btn-sm" type="button" data-action="consult-pay" data-id="${esc(c.public_id)}">Pay ${esc(money(c.total_minor, c.currency))}</button>`,
              )
              .join('')}
            ${pendingOrders
              .map((item) =>
                item.serviceOrder
                  ? `<button class="btn btn-gold btn-sm" type="button" data-action="order-pay" data-kind="${esc(item.kind)}" data-id="${esc(item.id)}" data-service-order="${esc(item.serviceOrder)}">Pay ${esc(item.label)}${item.amount ? ` · ${esc(money(item.amount, item.currency))}` : ''}</button>`
                  : `<a class="btn btn-outline btn-sm" href="${esc(SERVICE_LINKS[item.kind].href)}">Finish ${esc(item.label)}</a>`,
              )
              .join('')}
          </div>
        </div>`
      : '';

    const tiles = `
      <div class="dash-grid cols-4" style="margin-bottom:20px">
        <a class="stat-tile" href="#consultations" style="color:inherit;text-decoration:none">
          <div class="st-ico">${icon('chat')}</div>
          <strong>${activeConsults.length}</strong>
          <span>Active consultation${activeConsults.length === 1 ? '' : 's'}</span>
        </a>
        <a class="stat-tile" href="#orders" style="color:inherit;text-decoration:none">
          <div class="st-ico is-gold">${icon('file-text')}</div>
          <strong>${ordersOpen}</strong>
          <span>Order${ordersOpen === 1 ? '' : 's'} in progress</span>
        </a>
        <a class="stat-tile" href="#ai" style="color:inherit;text-decoration:none">
          <div class="st-ico is-purple">${icon('sparkles')}</div>
          <strong>${esc(String(balance.balance ?? 0))}</strong>
          <span>AI credits${balance.non_withdrawable ? ' · non-withdrawable' : ''}</span>
        </a>
        <a class="stat-tile" href="#notifications" style="color:inherit;text-decoration:none">
          <div class="st-ico is-green">${icon('bell')}</div>
          <strong>${unread}</strong>
          <span>Unread notification${unread === 1 ? '' : 's'}</span>
        </a>
      </div>`;

    const recentConsults = consults.slice(0, 4);
    const recentNotifications = notifications.slice(0, 4);

    const consultsPanel = `<div class="panel">
      <div class="panel-head">
        <h2>Recent consultations</h2>
        <a class="link-button" href="#consultations">View all ${icon('arrow-right')}</a>
      </div>
      ${
        recentConsults.length
          ? recentConsults.map((c) => consultationItem(c)).join('')
          : emptyState({
              iconName: 'chat',
              title: 'No consultations yet',
              text: 'Talk to a verified advocate about your legal issue.',
              action: '<a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/">Talk to a lawyer</a>',
            })
      }
    </div>`;

    const notifPanel = `<div class="panel">
      <div class="panel-head">
        <h2>Latest updates</h2>
        <a class="link-button" href="#notifications">View all ${icon('arrow-right')}</a>
      </div>
      ${
        recentNotifications.length
          ? recentNotifications.map((n) => notificationCompact(n)).join('')
          : emptyState({ iconName: 'bell', title: 'You are all caught up', text: 'Updates about your matters will appear here.' })
      }
    </div>`;

    const shortcuts = `<div class="panel" style="margin-top:20px">
      <div class="panel-head">
        <h2>Explore LawQik services</h2>
        <a class="link-button" href="/#services">All services ${icon('arrow-right')}</a>
      </div>
      <div class="dash-grid cols-3" style="gap:14px">
        ${window.App.SERVICES.map(
          (service) => `<a class="biz-card" href="${esc(service.href)}" style="text-decoration:none;color:inherit;display:block;padding:16px">
            <span class="li-ico" style="width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--navy-100);color:var(--navy-soft);margin-bottom:10px">${icon(service.icon)}</span>
            <strong style="display:block;color:var(--navy);font-size:0.95rem;margin-bottom:4px">${esc(service.name)}</strong>
            <span style="font-size:0.82rem;color:var(--text-2);line-height:1.45">${esc(service.desc)}</span>
          </a>`,
        ).join('')}
      </div>
    </div>`;

    root.innerHTML = `
      <div style="margin-bottom:20px">
        <h2 style="font-size:clamp(1.35rem,2.2vw,1.7rem);margin-bottom:4px">${esc(greeting)}, ${esc(firstName)}</h2>
        <p class="muted" style="margin:0">Here is what is happening with your legal matters on LawQik.</p>
      </div>
      ${pendingBanner}
      ${tiles}
      <div class="dash-grid cols-main">
        ${consultsPanel}
        ${notifPanel}
      </div>
      ${shortcuts}`;
  }

  /* ------------------------------------------------------------------ */
  /* Consultations                                                       */
  /* ------------------------------------------------------------------ */
  function consultIcon(typeCode) {
    if (typeCode === 'voice' || typeCode === 'audio' || typeCode === 'call') return 'phone';
    if (typeCode === 'video') return 'video';
    return 'chat';
  }

  function consultationTitle(c) {
    if (c.service_title) return c.service_title;
    const typeName = c.type && c.type.name ? c.type.name : 'Consultation';
    const sub = c.subcategory && c.subcategory.name ? c.subcategory.name : '';
    return sub ? `${typeName} · ${sub}` : typeName;
  }

  function consultationItem(c, { compact = false } = {}) {
    const status = c.status || '';
    const isPending = status === 'pending_payment';
    const active = CONSULT_ACTIVE.includes(status);
    const completed = status === 'completed';
    const lawyer = c.lawyer || null;
    const lawyerName = lawyer ? lawyer.display_name || (lawyer.user && lawyer.user.name) || 'Advocate' : '';
    const reviewed = reviewedIds().includes(c.public_id);
    const dateValue = c.scheduled_at || c.accepted_at || c.started_at || c.ended_at || c.expires_at || null;
    const dateLabel = dateValue ? `${c.scheduled_at ? 'Scheduled' : 'Updated'} ${formatDate(dateValue, { time: true })}` : '';
    const duration = c.expected_duration_minutes ? `${c.expected_duration_minutes} min` : '';
    const typeName = c.type && c.type.name ? c.type.name : 'Consultation';

    const actions = [];
    if (isPending) {
      actions.push(
        `<button class="btn btn-gold btn-sm" type="button" data-action="consult-pay" data-id="${esc(c.public_id)}">Pay now</button>`,
      );
    }
    if (status && !CONSULT_TERMINAL.includes(status) && status !== 'disputed') {
      actions.push(
        `<button class="btn btn-outline btn-sm" type="button" data-action="consult-cancel" data-id="${esc(c.public_id)}">Cancel</button>`,
      );
    }
    if (completed && lawyer && !reviewed) {
      actions.push(
        `<button class="btn btn-navy btn-sm" type="button" data-action="consult-review" data-id="${esc(c.public_id)}">Rate advocate</button>`,
      );
    }
    if (completed && lawyer && reviewed) {
      actions.push('<span class="badge badge-outline">Review submitted</span>');
    }
    if (!compact && (completed || ['cancelled', 'expired', 'refunded'].includes(status))) {
      actions.push('<a class="btn btn-ghost btn-sm" href="/services/instant-legal-advice/">Book again</a>');
    }

    const subline = lawyer
      ? `${esc(lawyerName)}${compact ? '' : ` · ${esc(typeName)}`}`
      : isPending
        ? 'Complete payment to confirm your booking.'
        : active
          ? 'We are connecting you with a verified advocate.'
          : esc(typeName);

    return `<div class="list-item" data-consult="${esc(c.public_id)}">
      <span class="li-ico ${active ? 'is-gold' : completed ? 'is-green' : ''}">${icon(consultIcon(c.type && c.type.code))}</span>
      <div class="li-body">
        <div class="li-title">${esc(consultationTitle(c))} ${statusBadge(status)}</div>
        <div class="li-sub">${subline}</div>
        <div class="li-meta">
          ${duration ? `<span>${icon('clock')} ${esc(duration)}</span>` : ''}
          ${dateLabel ? `<span>${icon('calendar')} ${esc(dateLabel)}</span>` : ''}
          ${status === 'disputed' ? `<span>${icon('alert-circle')} Under dispute review</span>` : ''}
          ${c.cancellation_reason ? `<span>Reason: ${esc(c.cancellation_reason)}</span>` : ''}
        </div>
      </div>
      <div class="li-side">
        <span class="li-amount">${esc(money(c.total_minor, c.currency))}</span>
        <div class="row" style="gap:6px;flex-wrap:wrap;justify-content:flex-end">${actions.join('')}</div>
      </div>
    </div>`;
  }

  function renderConsultations() {
    const root = $('#section-consultations');
    if (!root) return;
    root.dataset.renderedRoute = 'consultations';
    const busy = loadingOrError(['consultations']);
    if (busy) {
      root.innerHTML = busy;
      return;
    }
    const all = rows('consultations');
    const activeFilter = CONSULT_FILTERS.find((f) => f.key === state.ui.consultFilter) || CONSULT_FILTERS[0];
    const filtered = all.filter(activeFilter.test);
    const chips = CONSULT_FILTERS.map((f) => {
      const count = all.filter(f.test).length;
      return `<button class="chip ${f.key === activeFilter.key ? 'is-active' : ''}" type="button" data-action="consult-filter" data-filter="${f.key}">${esc(f.label)} <span style="opacity:.7">${count}</span></button>`;
    }).join('');
    const total = totalCount('consultations');

    root.innerHTML = `<div class="panel">
      <div class="panel-head">
        <div>
          <h2>Consultations</h2>
          <p class="muted" style="margin:2px 0 0;font-size:0.86rem">${all.length}${total > all.length ? ` of ${total}` : ''} consultation${all.length === 1 ? '' : 's'}</p>
        </div>
        <a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/">New consultation</a>
      </div>
      <div class="chip-row" style="margin-bottom:14px">${chips}</div>
      ${
        filtered.length
          ? filtered.map((c) => consultationItem(c)).join('')
          : emptyState({
              iconName: 'chat',
              title: activeFilter.key === 'all' ? 'No consultations yet' : 'Nothing in this filter',
              text:
                activeFilter.key === 'all'
                  ? 'Book a chat, voice or video consultation with a verified advocate.'
                  : 'Try a different filter to see your other consultations.',
              action:
                activeFilter.key === 'all'
                  ? '<a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/">Talk to a lawyer</a>'
                  : '',
            })
      }
      ${moreButton('consultations', 'Load older consultations')}
    </div>`;
  }

  function payConsultation(publicId) {
    const c = rows('consultations').find((x) => x.public_id === publicId);
    if (!c) {
      toast('We could not find that consultation. Refresh and try again.', 'error');
      return;
    }
    goToCheckout(consultationCheckout(c));
  }

  function openCancelConsultation(publicId) {
    const c = rows('consultations').find((x) => x.public_id === publicId);
    if (!c) {
      toast('We could not find that consultation. Refresh and try again.', 'error');
      return;
    }
    const dialog = modal({
      title: 'Cancel consultation',
      body: `<form id="cancelConsultForm" novalidate>
        <p class="muted" style="margin:0 0 14px;font-size:0.9rem">You are cancelling <strong>${esc(consultationTitle(c))}</strong>${c.lawyer ? ` with ${esc(c.lawyer.display_name || 'your advocate')}` : ''}. Paid consultations may be refunded to the original payment method as per LawQik policy.</p>
        <div class="field">
          <label for="cancelReasonCode">Why are you cancelling?</label>
          <select class="select" id="cancelReasonCode" name="reason_code" required>
            <option value="">Select a reason</option>
            <option value="customer_request">I no longer need this consultation</option>
            <option value="resolved_own">I resolved the issue myself</option>
            <option value="found_other_advocate">I found another advocate</option>
            <option value="scheduling_issue">I could not get a suitable time</option>
            <option value="other">Other reason</option>
          </select>
        </div>
        <div class="field">
          <label for="cancelReasonText">Anything else we should know? <span class="hint">Optional</span></label>
          <textarea class="textarea" id="cancelReasonText" name="reason_text" maxlength="500" placeholder="Tell us briefly why you are cancelling."></textarea>
        </div>
        <div class="form-error" id="cancelConsultError" role="alert"></div>
        <div class="row" style="justify-content:flex-end;gap:10px;margin-top:16px">
          <button class="btn btn-outline" type="button" data-close-modal>Keep consultation</button>
          <button class="btn btn-danger" type="submit" id="cancelConsultSubmit">Cancel consultation</button>
        </div>
      </form>`,
    });

    const form = $('#cancelConsultForm', dialog.element);
    const errorBox = $('#cancelConsultError', dialog.element);
    const closeBtn = $('[data-close-modal]', dialog.element);
    if (closeBtn) closeBtn.addEventListener('click', dialog.close);

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      clearFormError(errorBox);
      const reasonCode = form.elements.namedItem('reason_code').value;
      const reasonText = form.elements.namedItem('reason_text').value.trim();
      if (!reasonCode) {
        showFormError(errorBox, 'Please choose a reason for cancelling.');
        return;
      }
      const submit = $('#cancelConsultSubmit', dialog.element);
      setBusy(submit, true, 'Cancelling…');
      try {
        const payload = { reason_code: reasonCode };
        if (reasonText) payload.reason_text = reasonText;
        await api.post(`/consultations/${encodeURIComponent(publicId)}/cancel`, payload, { idempotency: true });
        dialog.close();
        toast('Consultation cancelled.', 'success');
        await refreshKeys(['consultations', 'notifications']);
      } catch (error) {
        setBusy(submit, false);
        showFormError(errorBox, error.message || 'We could not cancel this consultation.');
      }
    });
  }

  function openReviewModal(publicId) {
    const c = rows('consultations').find((x) => x.public_id === publicId);
    if (!c) {
      toast('We could not find that consultation. Refresh and try again.', 'error');
      return;
    }
    const lawyerName = (c.lawyer && c.lawyer.display_name) || 'your advocate';
    let rating = 0;

    const dialog = modal({
      title: 'Rate your consultation',
      body: `<form id="reviewForm" novalidate>
        <p class="muted" style="margin:0 0 14px;font-size:0.9rem">How was your consultation with <strong>${esc(lawyerName)}</strong> about ${esc(c.subcategory && c.subcategory.name ? c.subcategory.name : 'your matter')}? Reviews are moderated before they appear on the advocate's profile.</p>
        <div class="field">
          <span class="field-label" id="reviewStarsLabel">Your rating</span>
          <div class="star-picker" id="starPicker" role="radiogroup" aria-labelledby="reviewStarsLabel">
            ${[1, 2, 3, 4, 5]
              .map(
                (value) =>
                  `<button type="button" role="radio" aria-checked="false" aria-label="${value} star${value === 1 ? '' : 's'}" data-star="${value}">${icon('star')}</button>`,
              )
              .join('')}
            <span class="muted" id="starPickerText" style="font-size:0.84rem;margin-left:6px">Select a rating</span>
          </div>
        </div>
        <div class="field">
          <label for="reviewComment">Your review <span class="hint">Optional</span></label>
          <textarea class="textarea" id="reviewComment" name="comment" maxlength="2000" placeholder="Share what went well or what could be better."></textarea>
        </div>
        <div class="form-error" id="reviewError" role="alert"></div>
        <div class="row" style="justify-content:flex-end;gap:10px;margin-top:16px">
          <button class="btn btn-outline" type="button" data-close-modal>Not now</button>
          <button class="btn btn-gold" type="submit" id="reviewSubmit">Submit review</button>
        </div>
      </form>`,
    });

    const picker = $('#starPicker', dialog.element);
    const pickerText = $('#starPickerText', dialog.element);
    const labels = ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'];
    const paint = () => {
      $$('[data-star]', picker).forEach((button) => {
        const value = Number(button.dataset.star);
        button.classList.toggle('is-on', value <= rating);
        button.setAttribute('aria-checked', String(value === rating));
      });
      pickerText.textContent = rating ? labels[rating] : 'Select a rating';
    };
    picker.addEventListener('click', (event) => {
      const button = event.target.closest('[data-star]');
      if (!button) return;
      rating = Number(button.dataset.star);
      paint();
    });

    const form = $('#reviewForm', dialog.element);
    const errorBox = $('#reviewError', dialog.element);
    const closeBtn = $('[data-close-modal]', dialog.element);
    if (closeBtn) closeBtn.addEventListener('click', dialog.close);

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      clearFormError(errorBox);
      if (!rating) {
        showFormError(errorBox, 'Choose a star rating before submitting.');
        return;
      }
      const comment = form.elements.namedItem('comment').value.trim();
      const submit = $('#reviewSubmit', dialog.element);
      setBusy(submit, true, 'Submitting…');
      try {
        const payload = { rating };
        if (comment) payload.comment = comment;
        await api.post(`/consultations/${encodeURIComponent(publicId)}/review`, payload, { idempotency: true });
        markReviewed(publicId);
        dialog.close();
        toast('Thank you. Your review has been submitted for moderation.', 'success');
        renderActive();
      } catch (error) {
        setBusy(submit, false);
        showFormError(errorBox, error.message || 'We could not submit your review.');
      }
    });
  }

  /* ------------------------------------------------------------------ */
  /* Orders: written advice, document review, drafting                   */
  /* ------------------------------------------------------------------ */
  const ORDER_EMPTY = {
    all: {
      title: 'No orders yet',
      text: 'Request written advice, get a document reviewed or have an agreement drafted by an advocate.',
      action:
        '<div class="row" style="justify-content:center;gap:8px;flex-wrap:wrap"><a class="btn btn-gold btn-sm" href="/services/written-advice/">Written advice</a><a class="btn btn-outline btn-sm" href="/services/document-review/">Document review</a><a class="btn btn-outline btn-sm" href="/services/legal-drafting/">Legal drafting</a></div>',
    },
    written_advice: {
      title: 'No written advice requests yet',
      text: 'Get a considered written opinion from an advocate, with follow-ups included.',
      action: '<a class="btn btn-gold btn-sm" href="/services/written-advice/">Request written advice</a>',
    },
    document_analysis: {
      title: 'No document reviews yet',
      text: 'Upload a contract or legal document to understand the risks and next steps.',
      action: '<a class="btn btn-gold btn-sm" href="/services/document-review/">Review a document</a>',
    },
    drafting: {
      title: 'No drafting requests yet',
      text: 'Agreements, notices and petitions drafted and approved by an advocate before delivery.',
      action: '<a class="btn btn-gold btn-sm" href="/services/legal-drafting/">Start a draft</a>',
    },
  };

  function languageLabel(code) {
    return code === 'hi' ? 'Hindi' : 'English';
  }

  function writtenAdviceItem(o) {
    const status = o.status || '';
    const pending = status === 'pending_payment';
    const subName = o.subcategory && o.subcategory.name ? o.subcategory.name : '';
    const lawyerName = o.lawyer && o.lawyer.display_name ? o.lawyer.display_name : '';
    const serviceOrderId = o.service_order_public_id || (o.service_order && o.service_order.public_id) || '';
    const followups =
      typeof o.followups_remaining === 'number' ? `${o.followups_remaining} of ${o.followup_limit} follow-ups left` : '';
    const actions = [];
    if (pending) {
      actions.push(
        serviceOrderId
          ? `<button class="btn btn-gold btn-sm" type="button" data-action="order-pay" data-kind="written_advice" data-id="${esc(o.public_id)}" data-service-order="${esc(serviceOrderId)}">Pay now</button>`
          : '<a class="btn btn-gold btn-sm" href="/services/written-advice/">Complete payment</a>',
      );
    }
    if (status && !WA_CANCELLABLE_BLOCK.includes(status)) {
      actions.push(
        `<button class="btn btn-outline btn-sm" type="button" data-action="order-cancel" data-kind="written_advice" data-id="${esc(o.public_id)}">Cancel</button>`,
      );
    }
    if (['completed', 'delivered'].includes(status)) {
      actions.push('<a class="btn btn-ghost btn-sm" href="/services/written-advice/">New request</a>');
    }

    const subline = [
      'Written legal advice',
      subName,
      lawyerName || (pending ? '' : 'Awaiting advocate assignment'),
    ]
      .filter(Boolean)
      .join(' · ');

    return `<div class="list-item">
      <span class="li-ico ${['in_progress', 'assigned', 'delivered'].includes(status) ? 'is-gold' : status === 'completed' ? 'is-green' : ''}">${icon('file-text')}</span>
      <div class="li-body">
        <div class="li-title">${esc(o.subject || subName || 'Written legal advice')} ${statusBadge(status)}</div>
        <div class="li-sub">${esc(subline)}</div>
        <div class="li-meta">
          <span>${icon('calendar')} Requested ${esc(formatDate(o.created_at))}</span>
          ${followups ? `<span>${icon('message-circle')} ${esc(followups)}</span>` : ''}
          ${o.delivery_deadline_at && ['assigned', 'in_progress'].includes(status) ? `<span>${icon('clock')} Delivery by ${esc(formatDate(o.delivery_deadline_at, { time: true }))}</span>` : ''}
          ${o.cancellation_reason ? `<span>Reason: ${esc(o.cancellation_reason)}</span>` : ''}
        </div>
      </div>
      <div class="li-side">
        <span class="li-amount">${esc(money(orderAmount(o), orderCurrency(o)))}</span>
        <div class="row" style="gap:6px;flex-wrap:wrap;justify-content:flex-end">${actions.join('')}</div>
      </div>
    </div>`;
  }

  function documentAnalysisItem(o) {
    const status = o.status || '';
    const pending = status === 'pending_payment';
    const result = o.result || null;
    const serviceOrderId = serviceLink(o.public_id);
    const title = result && result.classification ? result.classification : 'Document review';
    const subParts = ['Document review', languageLabel(o.language)];
    if (o.lawyer_review_requested) subParts.push(result && result.advocate_reviewed ? 'Advocate reviewed' : 'Advocate review requested');
    else subParts.push('AI review');
    const actions = [];
    if (pending) {
      actions.push(
        serviceOrderId
          ? `<button class="btn btn-gold btn-sm" type="button" data-action="order-pay" data-kind="document_analysis" data-id="${esc(o.public_id)}" data-service-order="${esc(serviceOrderId)}">Pay now</button>`
          : '<a class="btn btn-gold btn-sm" href="/services/document-review/">Complete payment</a>',
      );
    }
    if (status && !['completed', 'cancelled', 'refunded', 'failed'].includes(status)) {
      actions.push(
        `<button class="btn btn-outline btn-sm" type="button" data-action="order-cancel" data-kind="document_analysis" data-id="${esc(o.public_id)}">Cancel</button>`,
      );
    }
    if (status === 'completed') {
      actions.push('<a class="btn btn-ghost btn-sm" href="/services/document-review/">New review</a>');
    }

    const risks = result && Array.isArray(result.risks) ? result.risks.length : 0;
    return `<div class="list-item">
      <span class="li-ico ${status === 'processing' ? 'is-gold' : status === 'completed' ? 'is-green' : ''}">${icon('file-search')}</span>
      <div class="li-body">
        <div class="li-title">${esc(title)} ${statusBadge(status)}</div>
        <div class="li-sub">${esc(subParts.join(' · '))}</div>
        <div class="li-meta">
          <span>${icon('calendar')} Requested ${esc(formatDate(o.created_at))}</span>
          ${risks ? `<span>${icon('alert-circle')} ${risks} risk${risks === 1 ? '' : 's'} flagged</span>` : ''}
          ${o.failure_reason ? `<span>Reason: ${esc(o.failure_reason)}</span>` : ''}
        </div>
      </div>
      <div class="li-side">
        <div class="row" style="gap:6px;flex-wrap:wrap;justify-content:flex-end">${actions.join('')}</div>
      </div>
    </div>`;
  }

  function draftingItem(o) {
    const status = o.status || '';
    const pending = status === 'pending_payment';
    const serviceOrderId = serviceLink(o.public_id);
    const version = o.latest_version || null;
    const versionText = version
      ? `Version ${version.version_number} · ${version.is_approved ? 'Advocate approved' : version.author_role === 'ai' ? 'AI draft, awaiting advocate review' : 'Advocate draft'}`
      : '';
    const actions = [];
    if (pending) {
      actions.push(
        serviceOrderId
          ? `<button class="btn btn-gold btn-sm" type="button" data-action="order-pay" data-kind="drafting" data-id="${esc(o.public_id)}" data-service-order="${esc(serviceOrderId)}">Pay now</button>`
          : '<a class="btn btn-gold btn-sm" href="/services/legal-drafting/">Complete payment</a>',
      );
    }
    if (status && !['delivered', 'completed', 'cancelled', 'refunded', 'failed'].includes(status)) {
      actions.push(
        `<button class="btn btn-outline btn-sm" type="button" data-action="order-cancel" data-kind="drafting" data-id="${esc(o.public_id)}">Cancel</button>`,
      );
    }
    if (['delivered', 'completed'].includes(status)) {
      actions.push('<a class="btn btn-ghost btn-sm" href="/services/legal-drafting/">New draft</a>');
    }

    const inputs = o.inputs && typeof o.inputs === 'object' ? Object.values(o.inputs).filter((v) => typeof v === 'string' && v.trim()) : [];
    return `<div class="list-item">
      <span class="li-ico ${['ai_drafting', 'awaiting_review', 'lawyer_review'].includes(status) ? 'is-gold' : ['approved', 'delivered', 'completed'].includes(status) ? 'is-green' : ''}">${icon('pen')}</span>
      <div class="li-body">
        <div class="li-title">${esc(o.draft_type || 'Legal drafting')} ${statusBadge(status)}</div>
        <div class="li-sub">${esc(['Advocate-approved drafting', languageLabel(o.language), versionText].filter(Boolean).join(' · '))}</div>
        <div class="li-meta">
          <span>${icon('calendar')} Requested ${esc(formatDate(o.created_at))}</span>
          ${inputs.length ? `<span>${icon('file-text')} ${inputs.length} detail${inputs.length === 1 ? '' : 's'} provided</span>` : ''}
          ${o.failure_reason ? `<span>Reason: ${esc(o.failure_reason)}</span>` : ''}
        </div>
      </div>
      <div class="li-side">
        <div class="row" style="gap:6px;flex-wrap:wrap;justify-content:flex-end">${actions.join('')}</div>
      </div>
    </div>`;
  }

  function renderOrders() {
    const root = $('#section-orders');
    if (!root) return;
    root.dataset.renderedRoute = 'orders';
    const keys = ['writtenAdvice', 'documentAnalysis', 'drafting'];
    const busy = loadingOrError(keys);
    if (busy) {
      root.innerHTML = busy;
      return;
    }

    const groups = {
      written_advice: rows('writtenAdvice').map((o) => ({ kind: 'written_advice', created: o.created_at, html: writtenAdviceItem(o) })),
      document_analysis: rows('documentAnalysis').map((o) => ({ kind: 'document_analysis', created: o.created_at, html: documentAnalysisItem(o) })),
      drafting: rows('drafting').map((o) => ({ kind: 'drafting', created: o.created_at, html: draftingItem(o) })),
    };
    const all = [...groups.written_advice, ...groups.document_analysis, ...groups.drafting].sort(
      (a, b) => new Date(b.created || 0).getTime() - new Date(a.created || 0).getTime(),
    );
    const counts = {
      all: all.length,
      written_advice: groups.written_advice.length,
      document_analysis: groups.document_analysis.length,
      drafting: groups.drafting.length,
    };
    const filter = ORDER_FILTERS.some((f) => f.key === state.ui.orderFilter) ? state.ui.orderFilter : 'all';
    const visible = filter === 'all' ? all : groups[filter];
    const empty = ORDER_EMPTY[filter] || ORDER_EMPTY.all;

    const chips = ORDER_FILTERS.map(
      (f) =>
        `<button class="chip ${f.key === filter ? 'is-active' : ''}" type="button" data-action="order-filter" data-filter="${f.key}">${esc(f.label)} <span style="opacity:.7">${counts[f.key]}</span></button>`,
    ).join('');

    const moreKeys = filter === 'all' ? keys : [{ written_advice: 'writtenAdvice', document_analysis: 'documentAnalysis', drafting: 'drafting' }[filter]];

    root.innerHTML = `<div class="panel">
      <div class="panel-head">
        <div>
          <h2>Orders</h2>
          <p class="muted" style="margin:2px 0 0;font-size:0.86rem">${all.length} order${all.length === 1 ? '' : 's'} across written advice, document review and drafting</p>
        </div>
        <a class="btn btn-outline btn-sm" href="/#services">Browse services</a>
      </div>
      <div class="chip-row" style="margin-bottom:14px">${chips}</div>
      ${
        visible.length
          ? visible.map((item) => item.html).join('')
          : emptyState({
              iconName: filter === 'drafting' ? 'pen' : filter === 'document_analysis' ? 'file-search' : 'file-text',
              title: empty.title,
              text: empty.text,
              action: empty.action,
            })
      }
      ${moreKeys.map((key) => moreButton(key, 'Load older orders')).join('')}
    </div>`;
  }

  async function payServiceOrder(kind, orderId, serviceOrderId, button) {
    const meta = {
      written_advice: {
        title: 'Written legal advice',
        subtitle: 'Written opinion from an advocate, with follow-ups included',
        orderLabel: 'written_advice',
      },
      document_analysis: {
        title: 'Document review',
        subtitle: 'Document analysis and risk report',
        orderLabel: 'document_analysis',
      },
      drafting: {
        title: 'Legal drafting',
        subtitle: 'Advocate-approved drafting before delivery',
        orderLabel: 'drafting',
      },
    }[kind];
    if (!meta) return;
    if (!serviceOrderId) {
      toast('Open the service page to complete this payment.', 'info');
      return;
    }
    setBusy(button, true, 'Preparing payment…');
    try {
      const result = await api.post(`/service-orders/${encodeURIComponent(serviceOrderId)}/payment-orders`, {}, { idempotency: true });
      if (!result || !result.payment || !result.checkout) {
        throw new Error('The server did not return a payment to continue with.');
      }
      window.Checkout.startServiceOrder({ ...meta, result });
    } catch (error) {
      setBusy(button, false);
      if (error && error.status === 401) {
        authLost();
        return;
      }
      toast(error.message || 'We could not start the payment. Please try again.', 'error');
    }
  }

  function openCancelOrder(kind, publicId) {
    const key = { written_advice: 'writtenAdvice', document_analysis: 'documentAnalysis', drafting: 'drafting' }[kind];
    if (!key) return;
    const order = rows(key).find((x) => x.public_id === publicId);
    if (!order) {
      toast('We could not find that order. Refresh and try again.', 'error');
      return;
    }
    const config = {
      written_advice: {
        title: 'Cancel written advice request',
        label: order.subject || 'Written legal advice',
        endpoint: `/written-advice/orders/${encodeURIComponent(publicId)}/cancel`,
        maxlength: 2000,
        required: true,
        placeholder: 'Tell us why you no longer need this written advice.',
        note: 'If you have already paid, the amount you paid is refunded to the original payment method. Once an advocate has started work, cancellation may be reviewed by support.',
        refresh: ['writtenAdvice', 'notifications'],
      },
      document_analysis: {
        title: 'Cancel document review',
        label: order.result && order.result.classification ? order.result.classification : 'Document review',
        endpoint: `/document-analysis/orders/${encodeURIComponent(publicId)}/cancel`,
        maxlength: 500,
        required: false,
        placeholder: 'Optional: tell us why you are cancelling.',
        note: 'Any generated report for this document is deleted when the review is cancelled and refunded.',
        refresh: ['documentAnalysis', 'notifications'],
      },
      drafting: {
        title: 'Cancel drafting request',
        label: order.draft_type || 'Legal drafting',
        endpoint: `/drafting/orders/${encodeURIComponent(publicId)}/cancel`,
        maxlength: 500,
        required: true,
        placeholder: 'Tell us why you no longer need this draft.',
        note: 'Until the draft is completed, the amount you paid is refunded to the original payment method when you cancel. A completed draft can no longer be cancelled.',
        refresh: ['drafting', 'notifications'],
      },
    }[kind];

    const dialog = modal({
      title: config.title,
      body: `<form id="cancelOrderForm" novalidate>
        <p class="muted" style="margin:0 0 14px;font-size:0.9rem">You are cancelling <strong>${esc(config.label)}</strong>. ${esc(config.note)}</p>
        <div class="field">
          <label for="cancelOrderReason">Reason for cancelling ${config.required ? '' : '<span class="hint">Optional</span>'}</label>
          <textarea class="textarea" id="cancelOrderReason" name="reason" maxlength="${config.maxlength}" placeholder="${esc(config.placeholder)}" ${config.required ? 'required' : ''}></textarea>
        </div>
        <div class="form-error" id="cancelOrderError" role="alert"></div>
        <div class="row" style="justify-content:flex-end;gap:10px;margin-top:16px">
          <button class="btn btn-outline" type="button" data-close-modal>Keep order</button>
          <button class="btn btn-danger" type="submit" id="cancelOrderSubmit">Cancel order</button>
        </div>
      </form>`,
    });

    const form = $('#cancelOrderForm', dialog.element);
    const errorBox = $('#cancelOrderError', dialog.element);
    const closeBtn = $('[data-close-modal]', dialog.element);
    if (closeBtn) closeBtn.addEventListener('click', dialog.close);

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      clearFormError(errorBox);
      const reason = form.elements.namedItem('reason').value.trim();
      if (config.required && reason.length < 3) {
        showFormError(errorBox, 'Please tell us briefly why you are cancelling.');
        return;
      }
      const submit = $('#cancelOrderSubmit', dialog.element);
      setBusy(submit, true, 'Cancelling…');
      try {
        const payload = reason ? { reason } : {};
        await api.post(config.endpoint, payload, { idempotency: true });
        dialog.close();
        toast('Order cancelled.', 'success');
        await refreshKeys(config.refresh);
      } catch (error) {
        setBusy(submit, false);
        showFormError(errorBox, error.message || 'We could not cancel this order.');
      }
    });
  }

  /* ------------------------------------------------------------------ */
  /* Payments                                                            */
  /* ------------------------------------------------------------------ */
  function paymentDate(p) {
    return p.captured_at || p.authorized_at || p.failed_at || null;
  }

  function shortRef(id) {
    const value = String(id || '');
    return value.length > 16 ? `${value.slice(0, 7)}…${value.slice(-6)}` : value;
  }

  function paymentFor(p) {
    if (p.consultation_id) return 'Consultation';
    if (p.service_order_id) return 'Service order';
    return 'LawQik payment';
  }

  function paymentMethod(p) {
    const provider = p.provider ? String(p.provider) : '';
    const method = p.method ? String(p.method).replace(/_/g, ' ') : '';
    const label = [provider, method].filter(Boolean).join(' · ');
    return label ? label.charAt(0).toUpperCase() + label.slice(1) : '—';
  }

  function renderPayments() {
    const root = $('#section-payments');
    if (!root) return;
    root.dataset.renderedRoute = 'payments';
    const busy = loadingOrError(['payments']);
    if (busy) {
      root.innerHTML = busy;
      return;
    }
    const list = rows('payments');
    const paidTotal = list.filter((p) => p.status === 'captured').reduce((sum, p) => sum + Number(p.total_minor || 0), 0);
    const refundedTotal = list.filter((p) => p.status === 'refunded').reduce((sum, p) => sum + Number(p.total_minor || 0), 0);
    const currency = (list[0] && list[0].currency) || 'INR';

    const table = list.length
      ? `<div class="table-wrap">
          <table class="data-table payments-table">
            <thead>
              <tr>
                <th>Reference</th>
                <th>For</th>
                <th>Method</th>
                <th>Status</th>
                <th>Date</th>
                <th style="text-align:right">Amount</th>
              </tr>
            </thead>
            <tbody>
              ${list
                .map((p) => {
                  const date = paymentDate(p);
                  return `<tr>
                    <td><strong title="${esc(p.public_id)}" style="white-space:nowrap;font-size:0.82rem">${esc(shortRef(p.public_id))}</strong></td>
                    <td>${esc(paymentFor(p))}</td>
                    <td>${esc(paymentMethod(p))}</td>
                    <td>${statusBadge(p.status)}</td>
                    <td>${date ? `${esc(formatDate(date))}<span class="tiny" style="display:block">${esc(formatDate(date, { time: true }).replace(/^\d+\s+\w+\s+\d{4},?\s*/, ''))}</span>` : '—'}</td>
                    <td style="text-align:right;white-space:nowrap">
                      <strong>${esc(money(p.total_minor, p.currency))}</strong>
                      ${Number(p.discount_minor || 0) > 0 ? `<span class="tiny" style="display:block">Discount −${esc(money(p.discount_minor, p.currency))}</span>` : ''}
                      ${Number(p.tax_minor || 0) > 0 ? `<span class="tiny" style="display:block">incl. GST ${esc(money(p.tax_minor, p.currency))}</span>` : ''}
                    </td>
                  </tr>`;
                })
                .join('')}
            </tbody>
          </table>
        </div>
        ${moreButton('payments', 'Load older payments')}`
      : emptyState({
          iconName: 'receipt',
          title: 'No payments yet',
          text: 'When you pay for a consultation or order, the receipt and status appear here.',
          action: '<a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/">Talk to a lawyer</a>',
        });

    root.innerHTML = `<div class="dash-grid cols-4" style="margin-bottom:20px">
        <div class="stat-tile">
          <div class="st-ico is-green">${icon('wallet')}</div>
          <strong>${esc(money(paidTotal, currency))}</strong>
          <span>Paid${hasMore('payments') ? ' (loaded payments)' : ''}</span>
        </div>
        <div class="stat-tile">
          <div class="st-ico">${icon('receipt')}</div>
          <strong>${esc(String(totalCount('payments')))}</strong>
          <span>Payment record${totalCount('payments') === 1 ? '' : 's'}</span>
        </div>
        <div class="stat-tile">
          <div class="st-ico is-gold">${icon('refresh')}</div>
          <strong>${esc(money(refundedTotal, currency))}</strong>
          <span>Refunded</span>
        </div>
        <div class="stat-tile">
          <div class="st-ico is-purple">${icon('shield-check')}</div>
          <strong>Secure</strong>
          <span>Payments processed by verified gateways</span>
        </div>
      </div>
      <div class="panel">
        <div class="panel-head">
          <h2>Payment history</h2>
          <span class="badge badge-outline">${icon('lock')} Private to your account</span>
        </div>
        ${table}
      </div>`;
  }

  /* ------------------------------------------------------------------ */
  /* Saved advocates                                                     */
  /* ------------------------------------------------------------------ */
  function renderSaved() {
    const root = $('#section-saved');
    if (!root) return;
    root.dataset.renderedRoute = 'saved';
    const busy = loadingOrError(['saved']);
    if (busy) {
      root.innerHTML = busy;
      return;
    }
    const list = Array.isArray(entry('saved').data) ? entry('saved').data : [];

    root.innerHTML = `<div class="panel">
      <div class="panel-head">
        <div>
          <h2>Saved advocates</h2>
          <p class="muted" style="margin:2px 0 0;font-size:0.86rem">${list.length} saved advocate${list.length === 1 ? '' : 's'}</p>
        </div>
        <a class="btn btn-outline btn-sm" href="/lawyers/">Find lawyers</a>
      </div>
      ${
        list.length
          ? `<div class="lawyer-grid">${list.map((lawyer) => lawyerCard({ ...lawyer, is_saved: true })).join('')}</div>`
          : emptyState({
              iconName: 'bookmark',
              title: 'No saved advocates yet',
              text: 'Tap the bookmark icon on any advocate card to keep them here for later.',
              action: '<a class="btn btn-gold btn-sm" href="/lawyers/">Browse advocates</a>',
            })
      }
    </div>`;
  }

  async function removeSavedLawyer(lawyerId, button) {
    if (!lawyerId) return;
    button.disabled = true;
    try {
      await api.put(`/customer/saved-lawyers/${encodeURIComponent(lawyerId)}`, { saved: false });
      toast('Removed from saved advocates.', 'success');
      await refreshKeys(['saved']);
    } catch (error) {
      button.disabled = false;
      toast(error.message || 'Could not update saved advocates.', 'error');
    }
  }

  /* ------------------------------------------------------------------ */
  /* AI Lawyer                                                           */
  /* ------------------------------------------------------------------ */
  const AI_SAMPLES = [
    'What is the process to send a legal notice for unpaid salary?',
    'My landlord is not returning my security deposit. What are my options?',
    'How does a cheque bounce case under Section 138 work?',
  ];

  function aiErrorMarkup() {
    const message = state.ui.aiError;
    if (!message) return '';
    const code = state.ui.aiErrorCode;
    const buy =
      code === 'INSUFFICIENT_CREDITS'
        ? ' <a href="/services/ai-lawyer/" style="font-weight:800;text-decoration:underline">Buy AI credits</a>'
        : '';
    const fallback =
      code === 'AI_NOT_CONFIGURED' || code === 'AI_PROVIDER_FAILED'
        ? ' You can still read your earlier conversations, or consult a verified advocate for advice on this question.'
        : '';
    return `${icon('alert-circle')}<span>${esc(message)}${fallback}${buy}</span>`;
  }

  function paintAiError() {
    const box = $('#aiError');
    if (!box) return;
    const html = aiErrorMarkup();
    box.innerHTML = html;
    box.classList.toggle('is-visible', Boolean(html));
  }

  function paintAiBusy(busy) {
    const form = $('#aiForm');
    if (!form) return;
    const button = $('#aiSubmit', form);
    const area = form.elements.namedItem('question');
    if (area) area.disabled = busy;
    if (button) {
      button.disabled = busy;
      button.innerHTML = busy ? '<span class="spinner"></span> Asking…' : `${icon('send')} Ask`;
    }
  }

  function conversationLimitReached(conversation) {
    if (!conversation) return false;
    return (
      conversation.status !== 'active' ||
      Number(conversation.message_count || 0) > Number(conversation.followup_limit || 0)
    );
  }

  function openConversation(publicId) {
    if (!publicId) return;
    state.ui.aiTouched = true;
    state.ui.aiConvo = publicId;
    state.ui.aiDetail = null;
    state.ui.aiDetailError = null;
    state.ui.aiError = '';
    state.ui.aiErrorCode = '';
    loadConversation(publicId);
  }

  function loadConversation(publicId, { silent = false } = {}) {
    if (!publicId) return Promise.resolve();
    state.ui.aiDetailLoading = true;
    if (!silent) state.ui.aiDetail = null;
    state.ui.aiDetailError = null;
    if (!silent && state.route === 'ai') renderAi();
    return api
      .get(`/ai/conversations/${encodeURIComponent(publicId)}`)
      .then((data) => {
        if (state.ui.aiConvo !== publicId) return;
        state.ui.aiDetail = data;
        state.ui.aiDetailError = null;
      })
      .catch((error) => {
        if (state.ui.aiConvo !== publicId) return;
        if (error && error.status === 401) {
          authLost();
          return;
        }
        state.ui.aiDetail = null;
        state.ui.aiDetailError = error;
      })
      .finally(() => {
        if (state.ui.aiConvo !== publicId) return;
        state.ui.aiDetailLoading = false;
        if (state.route === 'ai') renderAi();
      });
  }

  function aiSourcesMarkup(sources) {
    const list = Array.isArray(sources)
      ? sources.filter((s) => s && typeof s === 'object' && (s.title || s.url))
      : [];
    if (!list.length) return '';
    return `<div class="ai-sources"><strong>${icon('book-open')} Sources</strong>${list
      .map((source) => {
        const title = esc(source.title || source.url || 'Source');
        const url = typeof source.url === 'string' && /^https?:\/\//i.test(source.url) ? source.url : '';
        return url
          ? `<div><a href="${esc(url)}" target="_blank" rel="noopener noreferrer" style="color:var(--navy-soft);text-decoration:underline">${title}</a></div>`
          : `<div>${title}</div>`;
      })
      .join('')}</div>`;
  }

  function aiMessageMarkup(message) {
    const isUser = message.role === 'user';
    if (isUser) {
      return `<div class="ai-msg is-user">${esc(message.body || '')}</div>`;
    }
    return `<div class="ai-msg is-ai">
      <div class="ai-msg-tag">${icon('sparkles')} AI generated — not advocate advice</div>
      ${esc(message.body || '')}
      ${aiSourcesMarkup(message.sources)}
    </div>`;
  }

  function aiConversationButton(convo) {
    const active = state.ui.aiConvo === convo.public_id;
    const closed = conversationLimitReached(convo);
    const answers = Number(convo.message_count || 0);
    return `<button class="ai-convo ${active ? 'is-active' : ''}" type="button" data-action="ai-open" data-id="${esc(convo.public_id)}">
      ${esc(convo.title || 'AI conversation')}
      <span>${answers} answer${answers === 1 ? '' : 's'} · ${esc(timeAgo(convo.created_at))} · ${closed ? 'Closed' : 'Open'}</span>
    </button>`;
  }

  function aiHistoryMarkup() {
    const list = rows('aiHistory');
    if (!list.length) return '<p class="muted" style="font-size:0.82rem;margin:0">No credit activity yet.</p>';
    return list
      .map((item) => {
        const used = item.type === 'debit' || Number(item.credits) < 0;
        const reason = item.reason || (used ? 'AI question' : 'Credits added');
        const credits = Math.abs(Number(item.credits || 0));
        return `<div class="list-item" style="padding:10px 0;gap:10px">
          <span class="li-ico ${used ? 'is-gold' : 'is-green'}" style="width:32px;height:32px;border-radius:10px">${icon(used ? 'sparkles' : 'gift')}</span>
          <div class="li-body">
            <div class="li-title" style="font-size:0.83rem">${esc(reason)}</div>
            <div class="li-meta" style="margin-top:2px"><span>${esc(formatDate(item.created_at))}</span><span>Balance ${esc(String(item.balance_after ?? '—'))}</span></div>
          </div>
          <div class="li-side"><span class="li-amount" style="font-size:0.84rem;color:${used ? 'var(--navy)' : 'var(--success)'}">${used ? '−' : '+'}${esc(String(credits))}</span></div>
        </div>`;
      })
      .join('');
  }

  function aiChatBody(conversation) {
    if (state.ui.aiDetailLoading && !state.ui.aiDetail) return loadingBlock('Loading conversation…');
    if (state.ui.aiDetailError) {
      return emptyState({
        iconName: 'alert-circle',
        title: 'We could not open this conversation',
        text: state.ui.aiDetailError.message || 'Please try again.',
        action: `<button class="btn btn-navy btn-sm" type="button" data-action="ai-open" data-id="${esc(state.ui.aiConvo || '')}">${icon('refresh')} Try again</button>`,
      });
    }
    const detail = state.ui.aiDetail;
    if (detail && Array.isArray(detail.messages) && detail.messages.length) {
      return detail.messages.map(aiMessageMarkup).join('');
    }
    return emptyState({
      iconName: 'sparkles',
      title: 'No messages in this conversation',
      text: 'Start a new question to ask the AI Lawyer.',
    });
  }

  function aiNewIntro() {
    return `<div class="ai-msg is-ai" style="max-width:100%">
        <div class="ai-msg-tag">${icon('sparkles')} AI Lawyer — general legal information</div>
        Ask a question about Indian law and get an instant, plain-language answer. AI Lawyer is separate from consultations with real advocates: its answers are generated by AI, are never reviewed or approved by an advocate, and are not a substitute for legal advice about your specific case.
      </div>
      <div class="ai-msg is-ai" style="max-width:100%">
        <div class="ai-msg-tag">${icon('help-circle')} Try asking</div>
        <div class="stack" style="gap:8px">
          ${AI_SAMPLES.map(
            (sample) => `<button class="chip" type="button" style="justify-content:flex-start;text-align:left;white-space:normal;height:auto;padding:9px 12px" data-action="ai-prompt" data-text="${esc(sample)}">${esc(sample)}</button>`,
          ).join('')}
        </div>
      </div>`;
  }

  function renderAi() {
    const root = $('#section-ai');
    if (!root) return;
    root.dataset.renderedRoute = 'ai';
    const busy = loadingOrError(['aiBalance', 'aiConversations', 'aiHistory']);
    if (busy) {
      root.innerHTML = busy;
      return;
    }

    const balance = entry('aiBalance').data || {};
    const conversations = rows('aiConversations');
    const history = rows('aiHistory');

    if (!state.ui.aiTouched && !state.ui.aiConvo && conversations.length) {
      state.ui.aiTouched = true;
      state.ui.aiConvo = conversations[0].public_id;
      state.ui.aiDetailLoading = true;
      state.ui.aiDetail = null;
      const autoId = state.ui.aiConvo;
      Promise.resolve().then(() => loadConversation(autoId));
    }

    const detail = state.ui.aiDetail;
    const conversation = (detail && detail.conversation) || conversations.find((c) => c.public_id === state.ui.aiConvo) || null;
    const inConversation = Boolean(state.ui.aiConvo);
    const closed = inConversation && conversationLimitReached(conversation);
    const panelTitle = inConversation
      ? conversation
        ? esc(conversation.title || 'AI conversation')
        : 'AI conversation'
      : 'New AI question';
    const panelSub = inConversation && conversation
      ? `${languageLabel(conversation.language)} · ${conversation.status === 'active' ? 'Open' : 'Closed'} · ${Number(conversation.message_count || 0)} of ${Number(conversation.followup_limit || 0)} follow-ups used`
      : 'Choose a language and ask your question';

    const closedReason = closed
      ? conversation && conversation.status !== 'active'
        ? 'This conversation is closed.'
        : 'This conversation has reached its follow-up limit.'
      : '';

    const composer = closed
      ? `<div style="padding:16px 20px;border-top:1px solid var(--border);background:#fff">
          <div class="notice notice-navy" style="margin-bottom:12px">${icon('info')}<span>${esc(closedReason)} Start a new question to keep going, or talk to a verified advocate for advice on your matter.</span></div>
          <div class="row" style="gap:8px;flex-wrap:wrap">
            <button class="btn btn-gold btn-sm" type="button" data-action="ai-new">${icon('plus')} New question</button>
            <a class="btn btn-outline btn-sm" href="/services/instant-legal-advice/">Talk to a lawyer</a>
          </div>
        </div>`
      : `<form class="ai-composer" id="aiForm" novalidate>
          ${
            inConversation
              ? ''
              : `<select class="select" name="language" aria-label="Answer language" style="width:auto;flex:none;padding:12px 34px 12px 12px">
                  <option value="en" ${state.ui.aiLanguage === 'en' ? 'selected' : ''}>English</option>
                  <option value="hi" ${state.ui.aiLanguage === 'hi' ? 'selected' : ''}>हिंदी</option>
                </select>`
          }
          <textarea name="question" rows="2" maxlength="4000" placeholder="${inConversation ? 'Ask a follow-up question…' : 'Describe your legal question…'}" aria-label="Your question" ${state.ui.aiBusy ? 'disabled' : ''}></textarea>
          <button class="btn btn-gold" type="submit" id="aiSubmit" ${state.ui.aiBusy ? 'disabled' : ''}>${state.ui.aiBusy ? '<span class="spinner"></span> Asking…' : `${icon('send')} Ask`}</button>
        </form>
        <div class="form-error ${state.ui.aiError ? 'is-visible' : ''}" id="aiError" role="alert" style="margin:0 16px 14px">${aiErrorMarkup()}</div>`;

    root.innerHTML = `<div class="dash-grid cols-4" style="margin-bottom:20px">
        <div class="stat-tile">
          <div class="st-ico is-purple">${icon('sparkles')}</div>
          <strong>${esc(String(balance.balance ?? 0))}</strong>
          <span>AI credits${balance.non_withdrawable ? ' · non-withdrawable' : ''}</span>
        </div>
        <div class="stat-tile">
          <div class="st-ico is-green">${icon('gift')}</div>
          <strong>${esc(String(balance.free_questions_remaining ?? 0))}</strong>
          <span>Free questions remaining</span>
        </div>
        <div class="stat-tile">
          <div class="st-ico">${icon('message-circle')}</div>
          <strong>${esc(String(totalCount('aiConversations')))}</strong>
          <span>AI conversation${totalCount('aiConversations') === 1 ? '' : 's'}</span>
        </div>
        <div class="stat-tile">
          <div class="st-ico is-gold">${icon('wallet')}</div>
          <strong style="font-size:1.1rem;line-height:1.35;margin-top:4px">Need more credits?</strong>
          <span>Credits are added to your account after payment and cannot be withdrawn as cash.</span>
          <a class="btn btn-outline btn-sm" style="margin-top:12px" href="/services/ai-lawyer/">Buy AI credits</a>
        </div>
      </div>

      <div class="ai-chat">
        <aside class="ai-side" aria-label="AI conversations and credit history">
          <div class="row-between" style="margin-bottom:10px">
            <h3 style="margin:0">Conversations</h3>
            <button class="btn btn-gold btn-sm" type="button" data-action="ai-new">${icon('plus')} New</button>
          </div>
          ${conversations.length ? conversations.map(aiConversationButton).join('') : '<p class="muted" style="font-size:0.84rem;margin:0 0 8px">No AI conversations yet. Ask your first question to get started.</p>'}
          ${moreButton('aiConversations', 'Load more conversations')}
          <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--border)">
            <h3 style="font-size:0.95rem">Credit history</h3>
            ${aiHistoryMarkup()}
            ${moreButton('aiHistory', 'Load more history')}
          </div>
        </aside>

        <section class="ai-chat-panel" aria-label="AI conversation">
          <div class="ai-chat-head">
            <div style="min-width:0">
              <strong>${icon('sparkles')} ${panelTitle}</strong>
              <div style="font-size:0.78rem;color:#b9cde4;margin-top:3px">${esc(panelSub)}</div>
            </div>
            <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap">
              <span class="badge">${icon('shield')} AI generated — not advocate advice</span>
              ${inConversation && conversation && conversation.status === 'active' && !closed ? `<button class="btn btn-outline-light btn-sm" type="button" data-action="ai-close" data-id="${esc(conversation.public_id)}" style="padding:6px 11px;font-size:0.78rem">${icon('x')} Close</button>` : ''}
            </div>
          </div>
          <div class="ai-messages" id="aiMessages" aria-live="polite">
            ${inConversation ? aiChatBody(conversation) : aiNewIntro()}
          </div>
          ${composer}
        </section>
      </div>

      <div class="notice notice-navy" style="margin-top:18px">
        ${icon('info')}
        <span><strong>AI Lawyer is not an advocate.</strong> Answers are generated by AI and are never reviewed or approved by an advocate. For advice on your specific matter, <a href="/services/instant-legal-advice/" style="text-decoration:underline;font-weight:700">talk to a verified advocate</a> or <a href="/services/written-advice/" style="text-decoration:underline;font-weight:700">request written advice</a>.</span>
      </div>`;

    const box = $('#aiMessages');
    if (box) box.scrollTop = box.scrollHeight;
  }

  async function submitAiForm(form) {
    if (state.ui.aiBusy) return;
    const area = form.elements.namedItem('question');
    const question = area ? area.value.trim() : '';
    if (question.length < 5) {
      state.ui.aiError = 'Please describe your question in a little more detail.';
      state.ui.aiErrorCode = '';
      paintAiError();
      if (area) area.focus();
      return;
    }
    const languageField = form.elements.namedItem('language');
    if (languageField) state.ui.aiLanguage = languageField.value === 'hi' ? 'hi' : 'en';

    const inConversation = Boolean(state.ui.aiConvo);
    const convoId = state.ui.aiConvo;
    state.ui.aiBusy = true;
    state.ui.aiError = '';
    state.ui.aiErrorCode = '';
    paintAiError();
    paintAiBusy(true);

    try {
      const result = inConversation
        ? await api.post(`/ai/conversations/${encodeURIComponent(convoId)}/messages`, { question }, { idempotency: true })
        : await api.post('/ai/conversations', { language: state.ui.aiLanguage, question }, { idempotency: true });

      state.ui.aiBusy = false;
      state.ui.aiTouched = true;
      state.ui.aiDetail = null;
      if (result && result.conversation && result.conversation.public_id) {
        state.ui.aiConvo = result.conversation.public_id;
      }
      const debited = Number((result && result.credits_debited) || 0);
      const message =
        result && result.free_question
          ? 'Free question answered.'
          : debited > 0
            ? `Answer ready. ${debited} AI credit${debited === 1 ? '' : 's'} used.`
            : 'Answer ready.';
      toast(message, 'success');

      await Promise.all([
        getResource('aiBalance', { force: true }),
        getResource('aiHistory', { force: true }),
        getResource('aiConversations', { force: true }),
      ]);
      if (state.ui.aiConvo) {
        state.ui.aiDetailLoading = true;
        renderAi();
        await loadConversation(state.ui.aiConvo, { silent: true });
      } else if (state.route === 'ai') {
        renderAi();
      }
    } catch (error) {
      state.ui.aiBusy = false;
      if (error && error.status === 401) {
        authLost();
        return;
      }
      state.ui.aiError = (error && error.message) || 'We could not get an answer right now. Please try again.';
      state.ui.aiErrorCode = (error && error.code) || '';
      const code = state.ui.aiErrorCode;
      if (['INSUFFICIENT_CREDITS', 'AI_FOLLOWUP_LIMIT', 'AI_CONVERSATION_CLOSED'].includes(code)) {
        await Promise.all([
          getResource('aiBalance', { force: true }),
          getResource('aiConversations', { force: true }),
          getResource('aiHistory', { force: true }),
        ]);
        if (state.ui.aiConvo) {
          await loadConversation(state.ui.aiConvo, { silent: true });
        } else if (state.route === 'ai') {
          renderAi();
        }
      } else {
        paintAiBusy(false);
        paintAiError();
      }
    }
  }

  async function closeAiConversation(publicId) {
    const ok = await confirmDialog({
      title: 'Close this conversation?',
      message: 'You will not be able to ask more follow-up questions in this AI conversation. You can still read it later, or start a new question.',
      confirmLabel: 'Close conversation',
    });
    if (!ok) return;
    try {
      await api.post(`/ai/conversations/${encodeURIComponent(publicId)}/close`, {}, { idempotency: true });
      toast('Conversation closed.', 'success');
      state.ui.aiError = '';
      state.ui.aiErrorCode = '';
      await getResource('aiConversations', { force: true });
      if (state.ui.aiConvo === publicId) await loadConversation(publicId, { silent: true });
      else if (state.route === 'ai') renderAi();
    } catch (error) {
      if (error && error.status === 401) {
        authLost();
        return;
      }
      toast(error.message || 'We could not close this conversation.', 'error');
    }
  }

  /* ------------------------------------------------------------------ */
  /* Notifications                                                       */
  /* ------------------------------------------------------------------ */
  function notifIcon(type) {
    const value = String(type || '');
    if (value.startsWith('consultation')) return value.includes('message') ? 'chat' : 'calendar';
    if (value.startsWith('review')) return 'star';
    if (value.startsWith('document_analysis')) return 'file-search';
    if (value.startsWith('written_advice')) return 'file-text';
    if (value.startsWith('drafting')) return 'pen';
    if (value.startsWith('payment') || value.startsWith('refund')) return 'credit-card';
    if (value.startsWith('ai')) return 'sparkles';
    return 'bell';
  }

  function notifTarget(n) {
    const type = String((n && n.event_type) || '');
    if (type.startsWith('consultation') || type.startsWith('review')) return { route: 'consultations', label: 'View consultations' };
    if (type.startsWith('document_analysis') || type.startsWith('written_advice') || type.startsWith('drafting')) {
      return { route: 'orders', label: 'View orders' };
    }
    if (type.startsWith('payment') || type.startsWith('refund')) return { route: 'payments', label: 'View payments' };
    if (type.startsWith('ai')) return { route: 'ai', label: 'Open AI Lawyer' };
    return null;
  }

  function excerpt(text, limit = 130) {
    const value = String(text || '').replace(/\s+/g, ' ').trim();
    return value.length > limit ? `${value.slice(0, limit).trimEnd()}…` : value;
  }

  /* Compact notification row used in the overview's narrower column. */
  function notificationCompact(n) {
    const unread = !n.read_at;
    return `<a class="list-item ${unread ? 'is-unread' : ''}" href="#notifications" style="text-decoration:none;color:inherit;align-items:center">
      <span class="li-ico ${unread ? 'is-gold' : ''}">${icon(notifIcon(n.event_type))}</span>
      <div class="li-body">
        <div class="li-title">${esc(n.title || 'Notification')} ${unread ? '<span class="badge badge-gold">New</span>' : ''}</div>
        <div class="li-sub">${esc(excerpt(n.body))}</div>
        <div class="li-meta"><span>${icon('clock')} ${esc(timeAgo(n.created_at))}</span></div>
      </div>
    </a>`;
  }

  function notificationItem(n) {
    const unread = !n.read_at;
    const target = notifTarget(n);
    return `<div class="list-item ${unread ? 'is-unread' : ''}">
      <span class="li-ico ${unread ? 'is-gold' : ''}">${icon(notifIcon(n.event_type))}</span>
      <div class="li-body">
        <div class="li-title">${esc(n.title || 'Notification')} ${unread ? '<span class="badge badge-gold">New</span>' : ''}</div>
        <div class="li-sub">${esc(n.body || '')}</div>
        <div class="li-meta">
          <span>${icon('clock')} ${esc(timeAgo(n.created_at))}</span>
          ${n.event_type ? `<span>${esc(String(n.event_type).replace(/[._]/g, ' '))}</span>` : ''}
        </div>
      </div>
      <div class="li-side">
        <div class="row" style="gap:6px;flex-wrap:wrap;justify-content:flex-end">
          ${target ? `<a class="btn btn-outline btn-sm" href="#${target.route}">${esc(target.label)}</a>` : ''}
          ${unread ? `<button class="btn btn-navy btn-sm" type="button" data-action="notif-read" data-id="${esc(String(n.id))}">Mark as read</button>` : ''}
        </div>
      </div>
    </div>`;
  }

  function renderNotifications() {
    const root = $('#section-notifications');
    if (!root) return;
    root.dataset.renderedRoute = 'notifications';
    const busy = loadingOrError(['notifications']);
    if (busy) {
      root.innerHTML = busy;
      return;
    }
    const list = rows('notifications');
    const unread = list.filter((n) => !n.read_at).length;
    const total = totalCount('notifications');

    root.innerHTML = `<div class="panel">
      <div class="panel-head">
        <div>
          <h2>Notifications</h2>
          <p class="muted" style="margin:2px 0 0;font-size:0.86rem">${unread ? `${unread} unread` : 'You are all caught up'}${total ? ` · ${total} total` : ''}</p>
        </div>
        <button class="btn btn-outline btn-sm" type="button" data-action="notif-read-all" ${unread ? '' : 'disabled'}>${icon('check-circle')} Mark all as read</button>
      </div>
      ${
        list.length
          ? list.map((n) => notificationItem(n)).join('')
          : emptyState({
              iconName: 'bell',
              title: 'No notifications yet',
              text: 'Updates about your consultations, orders and payments will appear here.',
            })
      }
      ${moreButton('notifications', 'Load older notifications')}
    </div>`;
  }

  async function markNotificationRead(id, button) {
    setBusy(button, true, 'Saving…');
    try {
      const updated = await api.post(`/notifications/${encodeURIComponent(id)}/read`, {});
      const item = rows('notifications').find((n) => String(n.id) === String(id));
      if (item) item.read_at = (updated && updated.read_at) || new Date().toISOString();
      window.App.updateBell();
      renderActive();
    } catch (error) {
      setBusy(button, false);
      if (error && error.status === 401) {
        authLost();
        return;
      }
      toast(error.message || 'We could not update this notification.', 'error');
    }
  }

  async function markAllNotificationsRead(button) {
    setBusy(button, true, 'Marking…');
    try {
      await api.post('/notifications/read-all', {});
      const now = new Date().toISOString();
      rows('notifications').forEach((n) => {
        if (!n.read_at) n.read_at = now;
      });
      window.App.updateBell();
      renderActive();
      toast('All notifications marked as read.', 'success');
    } catch (error) {
      setBusy(button, false);
      if (error && error.status === 401) {
        authLost();
        return;
      }
      toast(error.message || 'We could not mark your notifications as read.', 'error');
    }
  }

  /* ------------------------------------------------------------------ */
  /* Profile & settings                                                  */
  /* ------------------------------------------------------------------ */
  function showSuccess(box, message) {
    if (!box) return;
    box.innerHTML = `${icon('check-circle')}<span>${esc(message)}</span>`;
    box.classList.add('is-visible');
  }

  function hideSuccess(box) {
    if (!box) return;
    box.classList.remove('is-visible');
    box.innerHTML = '';
  }

  function cityOptions(catalog, stateId, selectedCityId) {
    const cities = (catalog.cities || []).filter((city) => !stateId || String(city.state_id) === String(stateId));
    return (
      '<option value="">Select city</option>' +
      cities
        .map(
          (city) =>
            `<option value="${esc(String(city.id))}" ${String(selectedCityId || '') === String(city.id) ? 'selected' : ''}>${esc(city.name)}</option>`,
        )
        .join('')
    );
  }

  function renderProfile() {
    const root = $('#section-profile');
    if (!root) return;
    root.dataset.renderedRoute = 'profile';
    const busy = loadingOrError(['profile']);
    if (busy) {
      root.innerHTML = busy;
      return;
    }
    if (!state.catalog) {
      root.innerHTML = `<div class="panel">${emptyState({
        iconName: 'alert-circle',
        title: 'We could not load your profile options',
        text: (state.catalogError && state.catalogError.message) || 'Please try again in a moment.',
        action: `<button class="btn btn-navy btn-sm" type="button" data-action="retry-profile">${icon('refresh')} Try again</button>`,
      })}</div>`;
      return;
    }

    const catalog = state.catalog;
    const profile = entry('profile').data || {};
    const user = profile.user || Auth.user || {};
    const photo = user.profile_photo_url ? mediaUrl(user.profile_photo_url) : '';
    const dob = profile.date_of_birth ? String(profile.date_of_birth).slice(0, 10) : '';
    const today = new Date().toISOString().slice(0, 10);

    const genders = [
      ['', 'Select gender'],
      ['female', 'Female'],
      ['male', 'Male'],
      ['other', 'Other'],
      ['prefer_not_to_say', 'Prefer not to say'],
    ];
    if (profile.gender && !genders.some((g) => g[0] === profile.gender)) genders.push([profile.gender, profile.gender]);
    const genderOptions = genders
      .map(([value, label]) => `<option value="${esc(value)}" ${String(profile.gender || '') === value ? 'selected' : ''}>${esc(label)}</option>`)
      .join('');

    const stateOptions =
      '<option value="">Select state</option>' +
      (catalog.states || [])
        .map(
          (s) =>
            `<option value="${esc(String(s.id))}" ${String(profile.preferred_state_id || '') === String(s.id) ? 'selected' : ''}>${esc(s.name)}</option>`,
        )
        .join('');

    const languages = (catalog.languages && catalog.languages.length ? catalog.languages : [{ code: 'en', name: 'English' }, { code: 'hi', name: 'Hindi' }]).slice();
    if (user.preferred_language && !languages.some((l) => l.code === user.preferred_language)) {
      languages.push({ code: user.preferred_language, name: String(user.preferred_language).toUpperCase() });
    }
    const languageOptions = languages
      .map((l) => `<option value="${esc(l.code)}" ${user.preferred_language === l.code ? 'selected' : ''}>${esc(l.name)}</option>`)
      .join('');

    root.innerHTML = `<div class="dash-grid cols-main">
      <div class="stack" style="gap:20px">
        <div class="panel">
          <div class="panel-head">
            <h2>Account details</h2>
            <span class="badge badge-outline">${esc(user.account_type || 'customer')}</span>
          </div>
          <form id="accountForm" novalidate>
            <div class="form-grid">
              <div class="field">
                <label for="accName">Full name</label>
                <input class="input" id="accName" name="name" type="text" maxlength="150" required autocomplete="name" value="${esc(user.name || '')}">
              </div>
              <div class="field">
                <label for="accEmail">Email address</label>
                <input class="input" id="accEmail" type="email" value="${esc(user.email || '')}" disabled>
                <span class="hint">Email changes need verification, so this is read-only here.</span>
              </div>
              <div class="field">
                <label for="accPhone">Phone number</label>
                <input class="input" id="accPhone" name="phone_e164" type="tel" maxlength="20" autocomplete="tel" placeholder="+919810000001" value="${esc(user.phone_e164 || '')}">
                <span class="hint">Include the country code, e.g. +919810000001.</span>
              </div>
              <div class="field">
                <label for="accLanguage">Preferred language</label>
                <select class="select" id="accLanguage" name="preferred_language">${languageOptions}</select>
                <span class="hint">LawQik is available in English and Hindi.</span>
              </div>
              <div class="field span-2">
                <label for="accTimezone">Timezone</label>
                <input class="input" id="accTimezone" name="timezone" type="text" maxlength="64" placeholder="Asia/Kolkata" value="${esc(user.timezone || 'Asia/Kolkata')}">
              </div>
            </div>
            <div class="form-error" id="accountError" role="alert"></div>
            <div class="form-success" id="accountSuccess" role="status"></div>
            <div class="row" style="justify-content:flex-end">
              <button class="btn btn-navy" type="submit" id="accountSubmit">Save account details</button>
            </div>
          </form>
        </div>

        <div class="panel">
          <div class="panel-head">
            <h2>Personal &amp; address details</h2>
          </div>
          <form id="customerForm" novalidate>
            <div class="form-grid">
              <div class="field">
                <label for="custDob">Date of birth</label>
                <input class="input" id="custDob" name="date_of_birth" type="date" max="${esc(today)}" value="${esc(dob)}">
              </div>
              <div class="field">
                <label for="custGender">Gender</label>
                <select class="select" id="custGender" name="gender">${genderOptions}</select>
              </div>
              <div class="field">
                <label for="custState">Preferred state</label>
                <select class="select" id="custState" name="preferred_state_id">${stateOptions}</select>
              </div>
              <div class="field">
                <label for="custCity">Preferred city</label>
                <select class="select" id="custCity" name="preferred_city_id">${cityOptions(catalog, profile.preferred_state_id, profile.preferred_city_id)}</select>
              </div>
              <div class="field span-2">
                <label for="custAddress">Address <span class="hint">Optional</span></label>
                <textarea class="textarea" id="custAddress" name="address" maxlength="500" placeholder="House, street, area, city, PIN code">${esc(profile.address || '')}</textarea>
              </div>
            </div>
            <div class="form-error" id="customerError" role="alert"></div>
            <div class="form-success" id="customerSuccess" role="status"></div>
            <div class="row" style="justify-content:flex-end">
              <button class="btn btn-navy" type="submit" id="customerSubmit">Save personal details</button>
            </div>
          </form>
        </div>
      </div>

      <div class="stack" style="gap:20px">
        <div class="panel">
          <div class="panel-head">
            <h2>Profile photo</h2>
          </div>
          <div class="row" style="gap:16px;align-items:center;flex-wrap:wrap">
            <span class="avatar avatar-xl" id="profilePhotoPreview">${photo ? `<img src="${esc(photo)}" alt="Your profile photo" onerror="this.parentNode.textContent='${esc(initials(user.name))}'">` : esc(initials(user.name))}</span>
            <div class="stack" style="gap:8px;flex:1;min-width:170px">
              <input type="file" id="avatarInput" accept="image/jpeg,image/png,image/webp" class="hide">
              <button class="btn btn-gold btn-sm" type="button" id="avatarChoose">${icon('camera')} Change photo</button>
              <span class="hint" style="font-size:0.78rem;color:var(--text-3);line-height:1.45">JPG, PNG or WebP, up to 5 MB. Your photo appears in the header, on your dashboard and next to your community questions.</span>
            </div>
          </div>
          <div class="form-error" id="avatarError" role="alert" style="margin-top:12px"></div>
        </div>

        <div class="panel">
          <div class="panel-head">
            <h3>Account overview</h3>
          </div>
          <div class="list-item">
            <span class="li-ico">${icon('mail')}</span>
            <div class="li-body">
              <div class="li-title">${esc(user.email || '—')}</div>
              <div class="li-sub">${user.email_verified_at ? 'Email verified' : 'Email not verified'}</div>
            </div>
          </div>
          <div class="list-item">
            <span class="li-ico">${icon('phone')}</span>
            <div class="li-body">
              <div class="li-title">${esc(user.phone_e164 || 'No phone number added')}</div>
              <div class="li-sub">${user.phone_verified_at ? 'Phone verified' : 'Phone not verified yet'}</div>
            </div>
          </div>
          <div class="list-item">
            <span class="li-ico">${icon('shield-check')}</span>
            <div class="li-body">
              <div class="li-title">Account type</div>
              <div class="li-sub">${esc(user.account_type || 'customer')} · Member since ${esc(formatDate(user.created_at))}</div>
            </div>
          </div>
        </div>
      </div>
    </div>`;

    bindProfileForms();
  }

  function bindProfileForms() {
    const accountForm = $('#accountForm');
    if (accountForm) {
      const errBox = $('#accountError');
      const okBox = $('#accountSuccess');
      accountForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormError(errBox);
        hideSuccess(okBox);
        const current = Auth.user || {};
        const name = accountForm.elements.namedItem('name').value.trim();
        const phone = accountForm.elements.namedItem('phone_e164').value.trim();
        const language = accountForm.elements.namedItem('preferred_language').value;
        const timezone = accountForm.elements.namedItem('timezone').value.trim();
        if (name.length < 2) {
          showFormError(errBox, 'Please enter your full name.');
          return;
        }
        if (phone && !/^\+[1-9]\d{6,14}$/.test(phone)) {
          showFormError(errBox, 'Enter your phone number in international format, e.g. +919810000001.');
          return;
        }
        if (!phone && current.phone_e164) {
          showFormError(errBox, 'Enter your phone number in international format, e.g. +919810000001.');
          return;
        }
        if (!timezone) {
          showFormError(errBox, 'Please enter your timezone, e.g. Asia/Kolkata.');
          return;
        }
        const payload = {};
        if (name !== (current.name || '')) payload.name = name;
        if (phone !== (current.phone_e164 || '')) payload.phone_e164 = phone;
        if (language && language !== (current.preferred_language || '')) payload.preferred_language = language;
        if (timezone !== (current.timezone || '')) payload.timezone = timezone;
        if (!Object.keys(payload).length) {
          showSuccess(okBox, 'Everything is already up to date.');
          return;
        }
        const submit = $('#accountSubmit');
        setBusy(submit, true, 'Saving…');
        try {
          const updated = await api.patch('/auth/me', payload);
          if (updated && updated.public_id) {
            Auth.setUser(updated);
            const e = entry('profile');
            if (e.data && e.data.user) e.data = { ...e.data, user: { ...e.data.user, ...updated } };
          }
          updateSidebarUser();
          showSuccess(okBox, 'Account details saved.');
          toast('Account details saved.', 'success');
        } catch (error) {
          if (error && error.status === 401) {
            authLost();
            return;
          }
          showFormError(errBox, error.message || 'We could not save your account details.');
        } finally {
          setBusy(submit, false);
        }
      });
    }

    const customerForm = $('#customerForm');
    if (customerForm) {
      const errBox = $('#customerError');
      const okBox = $('#customerSuccess');
      const stateSelect = $('#custState');
      const citySelect = $('#custCity');
      if (stateSelect && citySelect) {
        stateSelect.addEventListener('change', () => {
          const keep = citySelect.value;
          citySelect.innerHTML = cityOptions(state.catalog, stateSelect.value, keep);
        });
      }
      customerForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearFormError(errBox);
        hideSuccess(okBox);
        const dobValue = customerForm.elements.namedItem('date_of_birth').value;
        const genderValue = customerForm.elements.namedItem('gender').value;
        const addressValue = customerForm.elements.namedItem('address').value.trim();
        const stateValue = customerForm.elements.namedItem('preferred_state_id').value;
        const cityValue = customerForm.elements.namedItem('preferred_city_id').value;
        if (dobValue && dobValue >= new Date().toISOString().slice(0, 10)) {
          showFormError(errBox, 'Date of birth must be in the past.');
          return;
        }
        const payload = {
          date_of_birth: dobValue || null,
          gender: genderValue || null,
          address: addressValue || null,
          preferred_state_id: stateValue ? Number(stateValue) : null,
          preferred_city_id: cityValue ? Number(cityValue) : null,
        };
        const submit = $('#customerSubmit');
        setBusy(submit, true, 'Saving…');
        try {
          const updated = await api.put('/customer/profile', payload);
          if (updated) entry('profile').data = updated;
          updateSidebarUser();
          renderProfile();
          const freshOk = $('#customerSuccess');
          showSuccess(freshOk, 'Personal details saved.');
          toast('Personal details saved.', 'success');
        } catch (error) {
          if (error && error.status === 401) {
            authLost();
            return;
          }
          setBusy(submit, false);
          showFormError(errBox, error.message || 'We could not save your personal details.');
        }
      });
    }

    const avatarInput = $('#avatarInput');
    const avatarChoose = $('#avatarChoose');
    const avatarError = $('#avatarError');
    if (avatarInput && avatarChoose) {
      avatarChoose.addEventListener('click', () => avatarInput.click());
      avatarInput.addEventListener('change', async () => {
        const file = avatarInput.files && avatarInput.files[0];
        if (!file) return;
        clearFormError(avatarError);
        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowed.includes(file.type)) {
          showFormError(avatarError, 'Choose a JPG, PNG or WebP image.');
          avatarInput.value = '';
          return;
        }
        if (file.size > 5 * 1024 * 1024) {
          showFormError(avatarError, 'Choose an image smaller than 5 MB.');
          avatarInput.value = '';
          return;
        }
        setBusy(avatarChoose, true, 'Uploading…');
        try {
          const body = new FormData();
          body.append('photo', file);
          await api('/auth/avatar', { method: 'POST', body, form: true });
          const me = await api.get('/auth/me');
          if (me && me.user) Auth.setUser(me.user);
          await getResource('profile', { force: true });
          updateSidebarUser();
          renderProfile();
          toast('Profile photo updated.', 'success');
        } catch (error) {
          if (error && error.status === 401) {
            authLost();
            return;
          }
          setBusy(avatarChoose, false);
          showFormError(avatarError, error.message || 'We could not upload your photo. Please try again.');
        } finally {
          avatarInput.value = '';
        }
      });
    }
  }

  /* ------------------------------------------------------------------ */
  /* Delegated events for dashboard content                              */
  /* ------------------------------------------------------------------ */
  function onContentClick(event) {
    const actionEl = event.target.closest('[data-action]');
    if (actionEl && !actionEl.disabled) {
      const action = actionEl.dataset.action;
      switch (action) {
        case 'retry': {
          const keys = (actionEl.dataset.keys || '').split(',').filter(Boolean);
          setBusy(actionEl, true, 'Retrying…');
          refreshKeys(keys);
          return;
        }
        case 'retry-profile': {
          setBusy(actionEl, true, 'Retrying…');
          state.catalog = null;
          state.catalogError = null;
          loadCatalogSafe().then(() => renderActive());
          return;
        }
        case 'more': {
          const key = actionEl.dataset.key;
          if (!key || !loaders[key]) return;
          actionEl.disabled = true;
          actionEl.innerHTML = '<span class="spinner"></span> Loading…';
          getResource(key, { page: currentPage(key) + 1, append: true }).then(() => renderActive());
          return;
        }
        case 'consult-filter':
          state.ui.consultFilter = actionEl.dataset.filter || 'all';
          renderConsultations();
          return;
        case 'consult-pay':
          payConsultation(actionEl.dataset.id);
          return;
        case 'consult-cancel':
          openCancelConsultation(actionEl.dataset.id);
          return;
        case 'consult-review':
          openReviewModal(actionEl.dataset.id);
          return;
        case 'order-filter':
          state.ui.orderFilter = actionEl.dataset.filter || 'all';
          renderOrders();
          return;
        case 'order-pay':
          payServiceOrder(actionEl.dataset.kind, actionEl.dataset.id, actionEl.dataset.serviceOrder, actionEl);
          return;
        case 'order-cancel':
          openCancelOrder(actionEl.dataset.kind, actionEl.dataset.id);
          return;
        case 'notif-read':
          markNotificationRead(actionEl.dataset.id, actionEl);
          return;
        case 'notif-read-all':
          markAllNotificationsRead(actionEl);
          return;
        case 'ai-new': {
          state.ui.aiTouched = true;
          state.ui.aiConvo = null;
          state.ui.aiDetail = null;
          state.ui.aiDetailError = null;
          state.ui.aiDetailLoading = false;
          state.ui.aiError = '';
          state.ui.aiErrorCode = '';
          state.ui.aiBusy = false;
          renderAi();
          const area = $('#aiForm textarea[name="question"]');
          if (area) area.focus();
          return;
        }
        case 'ai-open':
          openConversation(actionEl.dataset.id);
          return;
        case 'ai-close':
          closeAiConversation(actionEl.dataset.id);
          return;
        case 'ai-prompt': {
          const form = $('#aiForm');
          const area = form ? form.elements.namedItem('question') : null;
          if (area) {
            area.value = actionEl.dataset.text || '';
            area.focus();
          }
          return;
        }
        default:
          break;
      }
    }

    const saveButton = event.target.closest('[data-save-lawyer]');
    if (saveButton && saveButton.closest('#section-saved')) {
      event.preventDefault();
      removeSavedLawyer(saveButton.dataset.saveLawyer, saveButton);
    }
  }

  function onContentSubmit(event) {
    const form = event.target;
    if (!form || form.id !== 'aiForm') return;
    event.preventDefault();
    submitAiForm(form);
  }

  /* ------------------------------------------------------------------ */
  /* Init                                                                */
  /* ------------------------------------------------------------------ */
  function showGate() {
    const content = $('#dashContent');
    const tabs = $('#dashTabsMobile');
    const gate = $('#dashGate');
    if (content) content.classList.add('hide');
    if (tabs) tabs.classList.add('hide');
    if (gate) {
      gate.classList.remove('hide');
      const user = Auth.user || {};
      const role = user.account_type || 'non-client';
      gate.innerHTML = `<div class="panel" style="max-width:640px">
        ${emptyState({
          iconName: 'lock',
          title: 'This dashboard is for client accounts',
          text: `You are signed in as ${role}. Client consultations, orders and payments live here — please use the matching LawQik app for your role.`,
          action: '<div class="row" style="justify-content:center;gap:10px;flex-wrap:wrap"><a class="btn btn-navy btn-sm" href="/">Back to home</a><a class="btn btn-outline btn-sm" href="/lawyers/">Browse advocates</a></div>',
        })}
      </div>`;
    }
    const titleNode = $('#dashTitle');
    const subNode = $('#dashSubtitle');
    if (titleNode) titleNode.textContent = 'My dashboard';
    if (subNode) subNode.textContent = 'Client accounts only';
    const refresh = $('#dashRefresh');
    if (refresh) refresh.classList.add('hide');
  }

  function bindGlobalEvents() {
    const nav = $('#dashNav');
    if (nav) {
      nav.addEventListener('click', (event) => {
        const button = event.target.closest('[data-route]');
        if (!button) return;
        const next = `#${button.dataset.route}`;
        if (window.location.hash === next) enterRoute();
        else window.location.hash = next;
      });
    }
    const tabs = $('#dashTabsMobile');
    if (tabs) {
      tabs.addEventListener('click', (event) => {
        const button = event.target.closest('[data-route]');
        if (!button) return;
        const next = `#${button.dataset.route}`;
        if (window.location.hash === next) enterRoute();
        else window.location.hash = next;
      });
    }

    const refresh = $('#dashRefresh');
    if (refresh) {
      refresh.addEventListener('click', () => {
        if (!state.isCustomer) return;
        const keys = neededFor(state.route).slice();
        if (state.route === 'profile') loadCatalogSafe();
        if (state.route === 'ai' && state.ui.aiConvo) loadConversation(state.ui.aiConvo, { silent: true });
        setBusy(refresh, true, 'Refreshing…');
        refreshKeys(keys).finally(() => setBusy(refresh, false));
      });
    }

    window.addEventListener('hashchange', enterRoute);

    const content = $('#dashContent');
    if (content) {
      content.addEventListener('click', onContentClick);
      content.addEventListener('submit', onContentSubmit);
    }
  }

  function init() {
    window.App.mountChrome({ active: '' });
    const user = Auth.user || {};
    const isCustomer = user.account_type === 'customer' || (Array.isArray(user.roles) && user.roles.includes('customer'));
    if (!isCustomer) {
      state.isCustomer = false;
      renderNav();
      updateSidebarUser();
      showGate();
      return;
    }
    state.isCustomer = true;
    state.route = routeFromHash();
    renderNav();
    updateSidebarUser();
    bindGlobalEvents();
    enterRoute();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
      if (!window.App.requireAuth(`/dashboard/${window.location.hash}`)) return;
      init();
    });
  } else if (window.App.requireAuth(`/dashboard/${window.location.hash}`)) {
    init();
  }
})();
