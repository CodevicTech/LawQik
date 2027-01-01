/* LawQik website — shared runtime (API, auth, UI chrome, helpers). */
(() => {
  'use strict';

  const API_BASE = '/api/v1';
  const AUTH_EVENT = 'lawqik:auth';

  /* ------------------------------------------------------------------ */
  /* Auth store                                                          */
  /* ------------------------------------------------------------------ */
  const Auth = {
    tokenKey: 'lawqik.token',
    userKey: 'lawqik.user',

    get token() {
      try {
        return localStorage.getItem(this.tokenKey) || '';
      } catch {
        return '';
      }
    },

    get user() {
      try {
        const raw = localStorage.getItem(this.userKey);
        return raw ? JSON.parse(raw) : null;
      } catch {
        return null;
      }
    },

    isLoggedIn() {
      return Boolean(this.token);
    },

    setSession(token, user) {
      try {
        localStorage.setItem(this.tokenKey, token);
        if (user) {
          localStorage.setItem(this.userKey, JSON.stringify(user));
        }
      } catch {
        /* storage may be unavailable */
      }
      window.dispatchEvent(new CustomEvent(AUTH_EVENT));
    },

    setUser(user) {
      try {
        if (user) {
          localStorage.setItem(this.userKey, JSON.stringify(user));
        }
      } catch {
        /* ignore */
      }
      window.dispatchEvent(new CustomEvent(AUTH_EVENT));
    },

    clear() {
      try {
        localStorage.removeItem(this.tokenKey);
        localStorage.removeItem(this.userKey);
      } catch {
        /* ignore */
      }
      window.dispatchEvent(new CustomEvent(AUTH_EVENT));
    },
  };

  /* ------------------------------------------------------------------ */
  /* API client                                                          */
  /* ------------------------------------------------------------------ */
  class ApiError extends Error {
    constructor(message, { code = 'REQUEST_FAILED', status = 0, details = null } = {}) {
      super(message || 'Something went wrong. Please try again.');
      this.name = 'ApiError';
      this.code = code;
      this.status = status;
      this.details = details;
    }

    get fieldErrors() {
      if (!this.details) return [];
      if (Array.isArray(this.details)) return this.details.map(String);
      if (typeof this.details === 'object') {
        return Object.values(this.details).flat().map(String);
      }
      return [String(this.details)];
    }
  }

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    return `w-${Date.now()}-${Math.random().toString(16).slice(2)}`;
  }

  function buildQuery(query) {
    if (!query) return '';
    const params = new URLSearchParams();
    Object.entries(query).forEach(([key, value]) => {
      if (value === undefined || value === null || value === '') return;
      params.append(key, value);
    });
    const text = params.toString();
    return text ? `?${text}` : '';
  }

  async function api(path, options = {}) {
    const {
      method = 'GET',
      body,
      form = false,
      query,
      auth = true,
      idempotency = false,
      headers: extraHeaders = {},
      signal,
    } = options;

    const url = path.startsWith('http') ? path : `${API_BASE}${path}${buildQuery(query)}`;
    const headers = { Accept: 'application/json', ...extraHeaders };
    const token = Auth.token;
    if (auth && token) headers.Authorization = `Bearer ${token}`;
    if (idempotency) headers['Idempotency-Key'] = uuid();

    let payload;
    if (body !== undefined) {
      if (form) {
        payload = body;
      } else {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
      }
    }

    let response;
    try {
      response = await fetch(url, { method, headers, body: payload, signal });
    } catch (error) {
      if (error.name === 'AbortError') throw error;
      throw new ApiError('We could not reach the LawQik server. Check your connection and try again.', {
        code: 'NETWORK_ERROR',
        status: 0,
      });
    }

    const text = await response.text();
    let json = null;
    try {
      json = text ? JSON.parse(text) : null;
    } catch {
      json = null;
    }

    if (!response.ok || (json && json.success === false)) {
      const err = json && json.error ? json.error : {};
      const message =
        err.message ||
        (json && json.message) ||
        (response.status === 401
          ? 'Please log in to continue.'
          : response.status === 429
            ? 'Too many requests. Please wait a moment and try again.'
            : `Request failed (${response.status}).`);
      if (response.status === 401 && auth && Auth.isLoggedIn()) {
        Auth.clear();
      }
      throw new ApiError(message, {
        code: err.code || `HTTP_${response.status}`,
        status: response.status,
        details: err.details ?? (json && json.errors) ?? null,
      });
    }

    return json ? json.data : null;
  }

  api.get = (path, options = {}) => api(path, { ...options, method: 'GET' });
  api.post = (path, body, options = {}) => api(path, { ...options, method: 'POST', body });
  api.put = (path, body, options = {}) => api(path, { ...options, method: 'PUT', body });
  api.patch = (path, body, options = {}) => api(path, { ...options, method: 'PATCH', body });
  api.del = (path, options = {}) => api(path, { ...options, method: 'DELETE' });

  /* ------------------------------------------------------------------ */
  /* Small utilities                                                     */
  /* ------------------------------------------------------------------ */
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

  function esc(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function money(minor, currency = 'INR') {
    const amount = Number(minor || 0) / 100;
    const whole = Math.abs(amount - Math.round(amount)) < 0.001;
    try {
      return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: currency || 'INR',
        minimumFractionDigits: whole ? 0 : 2,
        maximumFractionDigits: 2,
      }).format(amount);
    } catch {
      return `₹${amount.toFixed(whole ? 0 : 2)}`;
    }
  }

  function moneyShort(minor, currency = 'INR') {
    return money(minor, currency).replace(/\.00$/, '');
  }

  function formatDate(value, { time = false, short = false } = {}) {
    if (!value) return '—';
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    const options = short
      ? { day: 'numeric', month: 'short' }
      : { day: 'numeric', month: 'short', year: 'numeric' };
    if (time) {
      options.hour = 'numeric';
      options.minute = '2-digit';
    }
    return new Intl.DateTimeFormat('en-IN', options).format(date);
  }

  function timeAgo(value) {
    if (!value) return '';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    const seconds = Math.round((Date.now() - date.getTime()) / 1000);
    if (seconds < 60) return 'just now';
    const minutes = Math.round(seconds / 60);
    if (minutes < 60) return `${minutes}m ago`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return `${hours}h ago`;
    const days = Math.round(hours / 24);
    if (days < 7) return `${days}d ago`;
    return formatDate(value, { short: true });
  }

  function initials(name) {
    const parts = String(name || '')
      .replace(/^Adv\.\s*/i, '')
      .trim()
      .split(/\s+/)
      .filter(Boolean);
    if (!parts.length) return 'LQ';
    return (parts[0][0] + (parts[1] ? parts[1][0] : '')).toUpperCase();
  }

  function debounce(fn, wait = 300) {
    let timer = null;
    return (...args) => {
      clearTimeout(timer);
      timer = setTimeout(() => fn(...args), wait);
    };
  }

  function queryParam(name) {
    return new URLSearchParams(window.location.search).get(name);
  }

  function safeNext(value, fallback = '/dashboard/') {
    if (typeof value !== 'string') return fallback;
    if (!value.startsWith('/') || value.startsWith('//')) return fallback;
    return value;
  }

  function loginUrl(next) {
    const target = next || `${window.location.pathname}${window.location.search}${window.location.hash}`;
    return `/login/?next=${encodeURIComponent(safeNext(target, '/dashboard/'))}`;
  }

  function requireAuth(next) {
    if (Auth.isLoggedIn()) return true;
    window.location.href = loginUrl(next);
    return false;
  }

  function setBusy(button, busy, label) {
    if (!button) return;
    if (busy) {
      button.dataset.originalHtml = button.innerHTML;
      button.classList.add('is-loading');
      button.disabled = true;
      if (label) button.innerHTML = label;
    } else {
      button.classList.remove('is-loading');
      button.disabled = false;
      if (button.dataset.originalHtml) {
        button.innerHTML = button.dataset.originalHtml;
        delete button.dataset.originalHtml;
      }
    }
  }

  /* Build a single, non-duplicated message from an ApiError. Validation errors
     from the API often repeat the same sentence in `message` and `details`. */
  function errorText(error, fallback = 'Something went wrong. Please try again.') {
    if (!error) return fallback;
    const message = String(error.message || fallback).trim();
    const detail = error.fieldErrors && error.fieldErrors.length ? String(error.fieldErrors[0]).trim() : '';
    if (!detail) return message;
    if (message.toLowerCase().includes(detail.toLowerCase())) return message;
    return `${message} ${detail}`;
  }

  function showFormError(container, message) {
    if (!container) return;
    const target = typeof container === 'string' ? $(container) : container;
    if (!target) return;
    target.innerHTML = `${icon('alert-circle')}<span>${esc(message)}</span>`;
    target.classList.add('is-visible');
  }

  function clearFormError(container) {
    if (!container) return;
    const target = typeof container === 'string' ? $(container) : container;
    if (!target) return;
    target.classList.remove('is-visible');
    target.innerHTML = '';
  }

  function fieldValue(form, name) {
    const field = form.elements.namedItem(name);
    if (!field) return '';
    return typeof field.value === 'string' ? field.value.trim() : '';
  }

  function toast(message, type = 'info', timeout = 4200) {
    let root = $('#toastRoot');
    if (!root) {
      root = document.createElement('div');
      root.id = 'toastRoot';
      root.className = 'toast-root';
      root.setAttribute('role', 'status');
      root.setAttribute('aria-live', 'polite');
      document.body.appendChild(root);
    }
    const node = document.createElement('div');
    node.className = `toast is-${type}`;
    node.innerHTML = `${icon(type === 'success' ? 'check-circle' : type === 'error' ? 'alert-circle' : 'info')}<span>${esc(message)}</span>`;
    root.appendChild(node);
    setTimeout(() => {
      node.style.transition = 'opacity .25s, transform .25s';
      node.style.opacity = '0';
      node.style.transform = 'translateY(8px)';
      setTimeout(() => node.remove(), 260);
    }, timeout);
  }

  function modal({ title = '', body = '', wide = false, footer = '' } = {}) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    backdrop.innerHTML = `
      <div class="modal ${wide ? 'is-wide' : ''}" role="dialog" aria-modal="true" aria-label="${esc(title)}">
        <div class="modal-head">
          <h3>${esc(title)}</h3>
          <button class="modal-close" type="button" aria-label="Close">${icon('x')}</button>
        </div>
        <div class="modal-body">${body}</div>
        ${footer ? `<div class="modal-foot" style="padding:0 24px 24px;display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap">${footer}</div>` : ''}
      </div>`;
    document.body.appendChild(backdrop);
    document.body.classList.add('no-scroll');
    const close = () => {
      backdrop.remove();
      if (!$('.modal-backdrop')) document.body.classList.remove('no-scroll');
      document.removeEventListener('keydown', onKey);
    };
    const onKey = (event) => {
      if (event.key === 'Escape') close();
    };
    document.addEventListener('keydown', onKey);
    backdrop.addEventListener('click', (event) => {
      if (event.target === backdrop) close();
    });
    $('.modal-close', backdrop).addEventListener('click', close);
    $('.modal-close', backdrop).focus();
    return { close, element: backdrop, body: $('.modal-body', backdrop) };
  }

  function confirmDialog({ title = 'Please confirm', message = '', confirmLabel = 'Confirm', danger = false } = {}) {
    return new Promise((resolve) => {
      const dialog = modal({
        title,
        body: `<p class="muted" style="margin:0">${esc(message)}</p>`,
        footer: `<button type="button" class="btn btn-outline" data-cancel>Cancel</button>
                 <button type="button" class="btn ${danger ? 'btn-danger' : 'btn-navy'}" data-confirm>${esc(confirmLabel)}</button>`,
      });
      const finish = (value) => {
        dialog.close();
        resolve(value);
      };
      $('[data-cancel]', dialog.element).addEventListener('click', () => finish(false));
      $('[data-confirm]', dialog.element).addEventListener('click', () => finish(true));
      dialog.element.addEventListener('click', (event) => {
        if (event.target === dialog.element) finish(false);
      });
    });
  }

  function emptyState({ iconName = 'search', title = 'Nothing here yet', text = '', action = '' } = {}) {
    return `<div class="empty-state">
      <div class="es-ico">${icon(iconName)}</div>
      <h3>${esc(title)}</h3>
      ${text ? `<p>${esc(text)}</p>` : ''}
      ${action || ''}
    </div>`;
  }

  function loadingBlock(label = 'Loading…') {
    return `<div class="loading-block"><span class="spinner"></span><span>${esc(label)}</span></div>`;
  }

  /* ------------------------------------------------------------------ */
  /* Icons                                                               */
  /* ------------------------------------------------------------------ */
  const ICONS = {
    'arrow-right': '<path d="M5 12h14M13 6l6 6-6 6"/>',
    'arrow-left': '<path d="M19 12H5M11 18l-6-6 6-6"/>',
    'chevron-down': '<path d="m6 9 6 6 6-6"/>',
    'chevron-up': '<path d="m18 15-6-6-6 6"/>',
    'chevron-left': '<path d="m15 18-6-6 6-6"/>',
    'chevron-right': '<path d="m9 18 6-6-6-6"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    'check-circle': '<circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.4 2.4 4.6-5.2"/>',
    x: '<path d="M18 6 6 18M6 6l12 12"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10.3 21a2 2 0 0 0 3.4 0"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
    grid: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    chat: '<path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/>',
    'message-circle': '<path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.5 8.5 8.5 0 0 1-3.8-.9L3 21l1.9-5.7a8.5 8.5 0 1 1 16.1-3.8z"/>',
    phone: '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.4 19.4 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.4 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>',
    'phone-call': '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.4 19.4 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.4 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/><path d="M14.1 6.1a4 4 0 0 1 3.8 3.8M14.1 2.1a8 8 0 0 1 7.8 7.8"/>',
    video: '<rect x="2" y="6" width="13" height="12" rx="3"/><path d="m15 10 5-3v10l-5-3z"/>',
    'file-text': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h6"/>',
    'file-check': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="m8 15 2 2 4-4"/>',
    'file-search': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><circle cx="11.5" cy="14.5" r="2.5"/><path d="m13.5 16.5 2 2"/>',
    pen: '<path d="m12 19 7-7 3 3-7 7-3-3z"/><path d="m18 13-1.5-7.5L2 2l3.5 14.5L13 18z"/><path d="m2 2 7.6 7.6"/><circle cx="11" cy="11" r="2"/>',
    sparkles: '<path d="m12 3 1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/><path d="M5 2l.7 1.8L7.5 4.5l-1.8.7L5 7l-.7-1.8L2.5 4.5l1.8-.7z"/>',
    briefcase: '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/><path d="M2 13h20"/>',
    scale: '<path d="M12 3v18M8 21h8"/><path d="m5 7 7-4 7 4"/><path d="M5 7 2 14h6zM19 7l-3 7h6z"/><path d="M2 14a3 3 0 0 0 6 0M16 14a3 3 0 0 0 6 0"/>',
    'shield-check': '<path d="M12 22s8-3.5 8-10V5l-8-3-8 3v7c0 6.5 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
    lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    'credit-card': '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/>',
    receipt: '<path d="M4 2v20l3-2 3 2 3-2 3 2 3-2V2l-3 2-3-2-3 2-3-2z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    bookmark: '<path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1z"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
    'map-pin': '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
    star: '<path d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z"/>',
    filter: '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
    upload: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 9 5-5 5 5"/><path d="M12 4v12"/>',
    'alert-circle': '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.1"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.1"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 7 10 6 10-6"/>',
    wallet: '<path d="M20 12V8a2 2 0 0 0-2-2H5a2 2 0 0 1 0-4h13v4"/><path d="M3 6v12a2 2 0 0 0 2 2h15a2 2 0 0 0 2-2v-6H16a2 2 0 0 0 0 4h6"/>',
    gift: '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
    'external-link': '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/>',
    trash: '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/>',
    refresh: '<path d="M3 12a9 9 0 0 1 15.5-6.3L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15.5 6.3L3 16"/><path d="M3 21v-5h5"/>',
    send: '<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>',
    'book-open': '<path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2z"/><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z"/>',
    gavel: '<path d="m14 13-8.5 8.5a2.1 2.1 0 0 1-3-3L11 10"/><path d="m16 16 6-6M8 8l6-6M9 7l8 8"/><path d="m21 11-8-8"/>',
    building: '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.1M12 6h.1M16 6h.1M8 10h.1M12 10h.1M16 10h.1M8 14h.1M12 14h.1M16 14h.1"/>',
    home: '<path d="m3 10 9-7 9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
    settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
    camera: '<path d="M4 7h3l2-3h6l2 3h3a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2z"/><circle cx="12" cy="13" r="4"/>',
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18z"/>',
    'help-circle': '<circle cx="12" cy="12" r="9"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17.5v.1"/>',
    percent: '<path d="M19 5 5 19"/><circle cx="7.5" cy="7.5" r="2.5"/><circle cx="16.5" cy="16.5" r="2.5"/>',
    play: '<path d="M8 5v14l11-7z"/>',
    quote: '<path d="M9 7H5a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2h4V7zM21 7h-4a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2h4V7z"/>',
    'thumbs-up': '<path d="M7 10v11H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3zM7 10l4-7a2 2 0 0 1 4 0v5h4.4a2 2 0 0 1 2 2.3l-1.2 7A2 2 0 0 1 18.2 21H7"/>',
    eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
    download: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
    'arrow-up-right': '<path d="M7 17 17 7M7 7h10v10"/>',
    'user-check': '<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 4.5 2"/><path d="m16 18 2 2 4-5"/>',
    'clipboard-check': '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2"/><path d="m8.5 13 2.5 2.5 5-5"/>',
    'shield': '<path d="M12 22s8-3.5 8-10V5l-8-3-8 3v7c0 6.5 8 10 8 10z"/>',
    'star-filled': '<path d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z" fill="currentColor" stroke="none"/>',
    'dot': '<circle cx="12" cy="12" r="4" fill="currentColor" stroke="none"/>',
  };

  function icon(name, className = 'icon') {
    const body = ICONS[name] || ICONS.info;
    return `<svg class="${className}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`;
  }

  /* ------------------------------------------------------------------ */
  /* Status helpers                                                      */
  /* ------------------------------------------------------------------ */
  const STATUS = {
    pending_payment: ['Payment pending', 'warning'],
    pending: ['Pending', 'warning'],
    requested: ['Finding advocate', 'info'],
    searching: ['Finding advocate', 'info'],
    offered: ['Advocate offered', 'info'],
    accepted: ['Accepted', 'info'],
    active: ['In progress', 'success'],
    in_progress: ['In progress', 'success'],
    awaiting_lawyer: ['Awaiting advocate', 'warning'],
    awaiting_review: ['Advocate review', 'info'],
    ai_drafting: ['Drafting', 'info'],
    completed: ['Completed', 'success'],
    delivered: ['Delivered', 'success'],
    cancelled: ['Cancelled', 'outline'],
    expired: ['Expired', 'outline'],
    disputed: ['Disputed', 'danger'],
    authorized: ['Authorized', 'info'],
    captured: ['Paid', 'success'],
    paid: ['Paid', 'success'],
    failed: ['Failed', 'danger'],
    refunded: ['Refunded', 'outline'],
    processing: ['Processing', 'info'],
    closed: ['Closed', 'outline'],
  };

  function statusLabel(status) {
    return STATUS[status] ? STATUS[status][0] : String(status || '—').replace(/_/g, ' ');
  }

  function statusBadge(status) {
    const [, tone] = STATUS[status] || ['outline'];
    const cls = tone === 'outline' ? 'badge-outline' : `badge-${tone}`;
    return `<span class="badge ${cls}">${esc(statusLabel(status))}</span>`;
  }

  /* ------------------------------------------------------------------ */
  /* Catalog                                                             */
  /* ------------------------------------------------------------------ */
  let catalogPromise = null;

  async function loadCatalog(force = false) {
    const cacheKey = 'lawqik.catalog.v1';
    if (!force) {
      try {
        const raw = sessionStorage.getItem(cacheKey);
        if (raw) {
          const cached = JSON.parse(raw);
          if (cached.at && Date.now() - cached.at < 10 * 60 * 1000 && cached.data) {
            return cached.data;
          }
        }
      } catch {
        /* ignore */
      }
    }
    if (catalogPromise && !force) return catalogPromise;
    catalogPromise = api
      .get('/catalog/directory', { auth: false })
      .then((data) => {
        try {
          sessionStorage.setItem(cacheKey, JSON.stringify({ at: Date.now(), data }));
        } catch {
          /* ignore */
        }
        return data;
      })
      .finally(() => {
        catalogPromise = null;
      });
    return catalogPromise;
  }

  function subcategoryOptions(categories, selected = '', placeholder = 'Select your legal issue') {
    let html = `<option value="">${esc(placeholder)}</option>`;
    (categories || []).forEach((category) => {
      html += `<optgroup label="${esc(category.name)}">`;
      (category.subcategories || []).forEach((sub) => {
        html += `<option value="${esc(sub.id)}" ${String(selected) === String(sub.id) ? 'selected' : ''}>${esc(sub.name)}</option>`;
      });
      html += '</optgroup>';
    });
    return html;
  }

  function findSubcategory(categories, id) {
    for (const category of categories || []) {
      const sub = (category.subcategories || []).find((item) => String(item.id) === String(id));
      if (sub) return { category, subcategory: sub };
    }
    return null;
  }

  function fillSelect(select, html) {
    if (!select) return;
    select.innerHTML = html;
  }

  /* The API returns some media URLs as absolute links to the API origin
     (profile photos, private documents). Route them through the site proxy
     so the browser keeps talking to a single origin. */
  function mediaUrl(url) {
    if (!url) return '';
    try {
      const parsed = new URL(url, window.location.origin);
      if (/^\/(api|storage|demo)\//.test(parsed.pathname)) {
        return `${parsed.pathname}${parsed.search}`;
      }
      return url;
    } catch {
      return url;
    }
  }

  function lawyerPhoto(lawyer) {
    if (lawyer && lawyer.profile_photo_url) return mediaUrl(lawyer.profile_photo_url);
    const id = lawyer && lawyer.id ? Number(lawyer.id) : null;
    const known = [8, 9, 10, 11, 12, 13];
    if (id && known.includes(id)) return `/assets/img/avatars/lawyer-${id}.svg`;
    return '/assets/img/avatars/lawyer-default.svg';
  }

  document.addEventListener('error', (event) => {
    const image = event.target;
    if (image?.tagName === 'IMG' && image.hasAttribute('data-lawyer-photo')) {
      image.removeAttribute('data-lawyer-photo');
      image.src = '/assets/img/avatars/lawyer-default.svg';
    }
  }, true);

  function lawyerName(lawyer) {
    if (!lawyer) return 'Advocate';
    return lawyer.display_name || lawyer.name || (lawyer.user && lawyer.user.name) || 'Advocate';
  }

  function lawyerCity(lawyer) {
    if (!lawyer) return '';
    const city = lawyer.practice_city && lawyer.practice_city.name;
    const state = lawyer.practice_state && lawyer.practice_state.name;
    return [city, state].filter(Boolean).join(', ');
  }

  function stars(rating) {
    const value = Math.round(Number(rating || 0));
    let html = '';
    for (let i = 1; i <= 5; i += 1) {
      html += icon('star-filled', `icon ${i <= value ? '' : 'is-off'}`);
    }
    return html;
  }

  function lawyerCard(lawyer, options = {}) {
    const { showSave = true } = options;
    const id = lawyer.id;
    const name = lawyerName(lawyer);
    const city = lawyerCity(lawyer);
    const expertise = (lawyer.expertise || [])
      .slice(0, 3)
      .map((item) => item.subcategory_name || item.name)
      .filter(Boolean);
    const rating = Number(lawyer.average_rating || 0);
    const reviewsCount = Number(lawyer.reviews_count ?? lawyer.total_reviews ?? 0);
    const hasRating = reviewsCount > 0 && rating > 0;
    const ratingLabel = hasRating
      ? `${rating.toFixed(1)} (${reviewsCount} ${reviewsCount === 1 ? 'review' : 'reviews'})`
      : 'No reviews yet';
    const saved = Boolean(lawyer.is_saved);
    return `<article class="lawyer-card">
      <div class="lawyer-head">
        <div class="lawyer-avatar"><img data-lawyer-photo src="${esc(lawyerPhoto(lawyer))}" alt="${esc(name)}" loading="lazy"></div>
        <div style="min-width:0">
          <h3><a href="/lawyers/${encodeURIComponent(id)}/" style="color:inherit">${esc(name)}</a></h3>
          <div class="lawyer-meta">
            <span class="rating">${icon(hasRating ? 'star-filled' : 'star')} ${esc(ratingLabel)}</span>
            <span>${Number(lawyer.experience_years || 0)} yrs exp.</span>
            ${city ? `<span>${icon('map-pin')} ${esc(city)}</span>` : ''}
          </div>
        </div>
      </div>
      <div class="lawyer-tags">
        ${lawyer.accepts_instant ? `<span class="badge badge-success">${icon('dot')} Available now</span>` : `<span class="badge badge-outline">Appointment</span>`}
        ${expertise.map((tag) => `<span class="badge">${esc(tag)}</span>`).join('')}
      </div>
      <p class="lawyer-bio">${esc(lawyer.bio || 'Verified advocate on LawQik.')}</p>
      <div class="lawyer-foot">
        <a class="btn btn-navy btn-sm" href="/lawyers/${encodeURIComponent(id)}/">View profile</a>
        <a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/?lawyer=${encodeURIComponent(id)}">Consult</a>
        ${showSave ? `<button class="icon-btn ${saved ? 'is-saved' : ''}" type="button" data-save-lawyer="${esc(id)}" aria-label="${saved ? 'Remove from saved advocates' : 'Save advocate'}" title="${saved ? 'Saved' : 'Save advocate'}">${icon('bookmark')}</button>` : ''}
      </div>
    </article>`;
  }

  function bindSaveButtons(root = document) {
    $$('[data-save-lawyer]', root).forEach((button) => {
      if (button.dataset.bound === '1') return;
      button.dataset.bound = '1';
      button.addEventListener('click', async (event) => {
        event.preventDefault();
        if (!Auth.isLoggedIn()) {
          toast('Log in to save advocates to your account.', 'info');
          setTimeout(() => {
            window.location.href = loginUrl();
          }, 700);
          return;
        }
        const id = button.dataset.saveLawyer;
        const next = !button.classList.contains('is-saved');
        button.disabled = true;
        try {
          await api.put(`/customer/saved-lawyers/${id}`, { saved: next });
          button.classList.toggle('is-saved', next);
          button.title = next ? 'Saved' : 'Save advocate';
          button.setAttribute('aria-label', next ? 'Remove from saved advocates' : 'Save advocate');
          toast(next ? 'Advocate saved to your account.' : 'Removed from saved advocates.', 'success');
        } catch (error) {
          toast(error.message || 'Could not update saved advocates.', 'error');
        } finally {
          button.disabled = false;
        }
      });
    });
  }

  /* ------------------------------------------------------------------ */
  /* Pending checkout storage                                            */
  /* ------------------------------------------------------------------ */
  const Pending = {
    key: 'lawqik.pending_checkout',
    set(payload) {
      try {
        sessionStorage.setItem(this.key, JSON.stringify(payload));
      } catch {
        /* ignore */
      }
    },
    get() {
      try {
        const raw = sessionStorage.getItem(this.key);
        return raw ? JSON.parse(raw) : null;
      } catch {
        return null;
      }
    },
    clear() {
      try {
        sessionStorage.removeItem(this.key);
      } catch {
        /* ignore */
      }
    },
  };

  function goToCheckout(payload) {
    Pending.set(payload);
    window.location.href = '/checkout/';
  }

  function consultationCheckout(consultation, title = 'Instant legal consultation', subtitle = '') {
    const typeName = consultation.type ? consultation.type.name : 'Consultation';
    const subName = consultation.subcategory ? consultation.subcategory.name : '';
    return {
      kind: 'consultation',
      title,
      subtitle:
        subtitle ||
        [typeName, subName, consultation.expected_duration_minutes ? `${consultation.expected_duration_minutes} minutes` : '']
          .filter(Boolean)
          .join(' · '),
      consultation: {
        id: consultation.id,
        public_id: consultation.public_id,
        total_minor: consultation.total_minor,
        tax_minor: consultation.tax_minor,
        currency: consultation.currency,
        expected_duration_minutes: consultation.expected_duration_minutes,
        type: consultation.type,
        subcategory: consultation.subcategory,
        service_title: consultation.service_title,
        is_service_order: consultation.is_service_order,
      },
    };
  }

  function paymentCheckout({ title, subtitle, payment, checkout, orderLabel }) {
    return {
      kind: 'payment',
      title,
      subtitle,
      orderLabel: orderLabel || '',
      payment,
      checkout,
    };
  }

  /* ------------------------------------------------------------------ */
  /* Header / footer chrome                                              */
  /* ------------------------------------------------------------------ */
  const SERVICES = [
    {
      name: 'Instant Legal Advice',
      href: '/services/instant-legal-advice/',
      icon: 'chat',
      desc: 'Chat, voice or video with a verified advocate.',
      tag: 'Live pricing',
    },
    {
      name: 'Document Review',
      href: '/services/document-review/',
      icon: 'file-search',
      desc: 'Understand risks in contracts and legal papers.',
      tag: 'AI + advocate',
    },
    {
      name: 'Legal Drafting',
      href: '/services/legal-drafting/',
      icon: 'pen',
      desc: 'Agreements, notices and petitions, advocate approved.',
      tag: 'Fixed fee',
    },
    {
      name: 'AI Lawyer',
      href: '/services/ai-lawyer/',
      icon: 'sparkles',
      desc: 'Instant legal information, clearly labelled as AI.',
      tag: 'Credits',
    },
    {
      name: 'Business Services',
      href: '/services/business-services/',
      icon: 'briefcase',
      desc: 'Registrations, GST, trademark and compliance help.',
      tag: 'Specialist help',
    },
  ];

  /* Every service offered on the site, grouped into the same categories as the
     app service catalogue. Each item may carry `appCard` (the admin-managed
     client service card that controls its label, visibility and order).
     Rendered in the "Services" main-menu dropdown (desktop) and as labelled
     groups in the mobile menu. */
  const SERVICE_CATEGORIES = [
    {
      title: 'Consult a lawyer',
      items: [
        { name: 'Chat with a lawyer', mode: 'chat', href: '/services/instant-legal-advice/?type=chat', icon: 'chat', desc: 'Start a private text consultation with an advocate.', appCard: 'Chat with a Lawyer' },
        { name: 'Audio consultation', mode: 'voice', href: '/services/instant-legal-advice/?type=voice', icon: 'phone', desc: 'Talk through your issue with an advocate by voice.', appCard: 'Voice Call' },
        { name: 'Video consultation', mode: 'video', href: '/services/instant-legal-advice/?type=video', icon: 'video', desc: 'Speak face to face with an advocate.', appCard: 'Video Call' },
        { name: 'Book a fixed session', href: '/services/instant-legal-advice/', icon: 'calendar', desc: 'Choose an advocate, appointment time, and chat duration.' },
        { name: 'Traffic challan review', href: '/services/instant-legal-advice/?type=chat', icon: 'scale', desc: 'Discuss a traffic challan with an advocate.', appCard: 'Traffic Challan Review' },
        { name: 'Lawyers online', href: '/lawyers/', icon: 'users', desc: 'Browse verified advocates and choose one for your matter.', appCard: 'Find a Lawyer' },
      ],
    },
    {
      title: 'Document review',
      items: [
        { name: 'AI document analysis', href: '/services/document-review/', icon: 'file-search', desc: 'Upload a document and receive an analysis report.', appCard: 'Document Analysis' },
        { name: 'Expert document review', href: '/services/document-review/', icon: 'user-check', desc: 'Request advocate review of your uploaded document.', appCard: 'Expert Review' },
        { name: 'Court order explanations', href: '/services/instant-legal-advice/?type=chat', icon: 'gavel', desc: 'Discuss a court order with an advocate.', appCard: 'Court Orders' },
      ],
    },
    {
      title: 'Property services',
      items: [
        { name: 'Property title review', href: '/services/document-review/', icon: 'home', desc: 'Discuss ownership and title documents.', appCard: 'Property Title Review' },
        { name: 'Sale deed review', href: '/services/document-review/', icon: 'file-text', desc: 'Get help reviewing a sale deed.', appCard: 'Sale Deed Review' },
        { name: 'Rental agreement', href: '/services/legal-drafting/', icon: 'file-text', desc: 'Ask about drafting or reviewing a rental agreement.', appCard: 'Rental Agreement' },
      ],
    },
    {
      title: 'Free help and orders',
      items: [
        { name: 'Free AI chat', href: '/services/ai-lawyer/', icon: 'sparkles', desc: 'Ask the AI Legal Assistant using your available free questions or credits.', appCard: 'AI Legal Assistant' },
        { name: 'AI credits', href: '/services/ai-lawyer/#credits', icon: 'credit-card', desc: 'View your allowance or purchase additional credits.' },
        { name: 'My consultations and orders', href: '/dashboard/#orders', icon: 'file-text', desc: 'Track services, open chats and retrieve deliverables.', appCard: 'Legal Services & Orders' },
        { name: 'Public questions and answers', href: '/qa/', icon: 'message-circle', desc: 'Read or ask a free question in the community.', appCard: 'Free Questions' },
        { name: 'Saved lawyers', href: '/dashboard/#saved', icon: 'bookmark', desc: 'View the advocates you saved to your account.', appCard: 'Saved Lawyers' },
        { name: 'Service guides', href: '/services/', icon: 'book-open', desc: 'Compare consultations, drafting and registration services.', appCard: 'Legal News & Updates' },
      ],
    },
  ];

  const CONTRACT_REVIEW = {
    name: 'Contract review', href: '/services/document-review/?document=Contract%20Review',
    icon: 'file-search', desc: 'Review the terms of a business contract.',
  };

  function isBusinessService(service) {
    return service.featured_business === true || /\b(gst|trademarks?|udyam|fssai|msme|incorporation|company|business|startup|corporate|vendor|shareholder|licences?|licenses?|llp|proprietorship|partnership firm|contract review)\b/i.test(service.title || '');
  }

  function businessGroups(services) {
    const groups = [
      ['Company registration', /company|proprietor|partnership|incorporation|\bllp\b/i],
      ['GST and tax', /gst|tax|tds|itr/i],
      ['Trademarks and IP', /trademark|trade mark|copyright|patent/i],
      ['Licences and permits', /licen|food|fssai|shops|import|export|permit/i],
      ['MSME and compliance', /udyam|msme|compliance/i],
      ['Business contracts', /contract|shareholder|founder|vendor/i],
      ['Other business services', /.*/],
    ].map(([name, pattern]) => ({ name, pattern, items: [] }));
    for (const service of services) {
      groups.find(group => group.pattern.test(service.title)).items.push(service);
    }
    return groups.filter(group => group.items.length);
  }

  function groupedMenu(groups, href, label) {
    return groups.map(group => `<details class="service-fold">
      <summary>${esc(group.name)}</summary>
      <div class="service-fold-links">${group.items.map(menuItemMarkup).join('')}</div>
    </details>`).join('') + `<a class="service-all" href="${href}">${label} ${icon('arrow-right')}</a>`;
  }

  function businessMenu(groups) {
    return groupedMenu(groups, '/services/business-services/', 'All business services');
  }

  function specialistIcon(title) {
    const t = String(title || '').toLowerCase();
    if (t.includes('trademark')) return 'shield-check';
    if (t.includes('udyam') || t.includes('msme')) return 'file-check';
    if (t.includes('company') || t.includes('partnership') || t.includes('proprietor')) return 'building';
    if (t.includes('gst') || t.includes('tax')) return 'receipt';
    if (t.includes('food')) return 'clipboard-check';
    if (t.includes('iso')) return 'shield-check';
    if (t.includes('rti')) return 'file-text';
    if (t.includes('notice')) return 'send';
    if (t.includes('agreement') || t.includes('deed') || t.includes('draft') || t.includes('petition') || t.includes('will')) return 'pen';
    if (t.includes('court') || t.includes('affidavit') || t.includes('attorney')) return 'gavel';
    if (t.includes('compliance') || t.includes('licen')) return 'clipboard-check';
    if (t.includes('startup')) return 'briefcase';
    return 'briefcase';
  }

  function documentTypeIcon(title) {
    const t = String(title || '').toLowerCase();
    if (t.includes('court') || t.includes('challan')) return 'gavel';
    if (t.includes('draft')) return 'pen';
    if (t.includes('title') || t.includes('deed') || t.includes('rental') || t.includes('agreement')) return 'file-text';
    if (t.includes('contract')) return 'file-search';
    if (t.includes('notice')) return 'send';
    return 'file-search';
  }

  function menuLabel(item) {
    const price = item.mode ? `<small class="menu-rate" data-menu-mode="${esc(item.mode)}"></small>` : '';
    return `<span>${esc(item.name)}${price}</span>`;
  }

  function menuItemMarkup(item) {
    return `<a href="${esc(item.href)}" title="${esc(item.desc || '')}">
      <span class="menu-ico${item.navy ? ' is-navy' : ''}">${icon(item.icon)}</span>
      ${menuLabel(item)}${item.fee ? `<small class="menu-fee">${esc(item.fee)}</small>` : ''}
    </a>`;
  }

  /* Combines the built-in services with the admin-managed catalogue:
     document types, label/visibility/order overrides for app service cards,
     business services, document drafting options and specialist services.
     Menus refresh from the public catalogue on every page load, so a service
     added or renamed in the admin portal shows up here without a site change. */
  function buildMenu(contacts) {
    const cards = contacts && contacts.service_cards && typeof contacts.service_cards === 'object' && !Array.isArray(contacts.service_cards) ? contacts.service_cards : {};
    const customServices = contacts && Array.isArray(contacts.custom_services) ? contacts.custom_services.filter((svc) => svc && svc.public_id) : [];
    const documentTypes = contacts && Array.isArray(contacts.document_types) ? contacts.document_types.filter((type) => type && typeof type.name === 'string' && type.name.trim()) : [];

    const baseNames = new Set(['contract review']);
    for (const category of SERVICE_CATEGORIES) {
      for (const item of category.items) baseNames.add(String(item.name || '').trim().toLowerCase());
    }

    const categories = SERVICE_CATEGORIES.map((category, categoryIndex) => {
      const items = category.items
        .map((item, index) => {
          const config = item.appCard && cards[item.appCard] && typeof cards[item.appCard] === 'object' ? cards[item.appCard] : null;
          if (config && config.active === false) return null;
          const label = config && typeof config.label === 'string' && config.label.trim() ? config.label.trim() : item.name;
          const position = config && Number.isFinite(Number(config.position)) ? Number(config.position) : index + 1;
          return { ...item, name: label, position, order: index };
        })
        .filter(Boolean)
        .sort((a, b) => a.position - b.position || a.order - b.order)
        .map(({ position, order, appCard, ...item }) => item);
      return { key: `category-${categoryIndex}`, title: category.title, items };
    }).filter((category) => category.items.length);

    const toCustomItem = (svc) => ({
      name: String(svc.title || 'Specialist service').trim(),
      href: `/services/${isBusinessService(svc) ? 'business-services' : 'legal-drafting'}/?service=${encodeURIComponent(svc.public_id)}`,
      icon: specialistIcon(svc.title),
      fee: Number(svc.total_minor) > 0 ? '₹' + (svc.total_minor / 100).toLocaleString('en-IN') : '',
      desc: String(svc.description || svc.expertise || 'Specialist service'),
    });

    const customTitles = new Set(customServices.map((svc) => String(svc.title || '').trim().toLowerCase()));
    const docTypeItems = [];
    const businessDocs = [];
    const contractConfig = cards['Contract Review'];
    if (contractConfig?.active !== false && !customTitles.has('contract review')) {
      businessDocs.push({ ...CONTRACT_REVIEW, name: contractConfig?.label?.trim() || CONTRACT_REVIEW.name });
    }
    const seenTypes = new Set();
    for (const type of documentTypes) {
      const name = type.name.trim();
      const key = name.toLowerCase();
      if (seenTypes.has(key) || baseNames.has(key) || customTitles.has(key)) continue;
      seenTypes.add(key);
      const isBusiness = isBusinessService({ title: name });
      (isBusiness ? businessDocs : docTypeItems).push({
        name,
        href: `/services/document-review/?document=${encodeURIComponent(name)}`,
        icon: documentTypeIcon(name),
        desc: `Document review or clarification for ${name}.`,
      });
    }

    const business = customServices.filter(isBusinessService);
    const legal = customServices.filter(service => !isBusinessService(service));
    const drafting = legal.filter(service => service.document_drafting === true);
    const specialists = legal.filter(service => !service.document_drafting);

    const extras = [];
    if (docTypeItems.length) {
      extras.push({ key: 'document-types', title: 'Document types', items: docTypeItems });
    }
    const groups = businessGroups([...business, ...businessDocs.map(item => ({ title: item.name, item }))]).map(group => ({
      name: group.name, items: group.items.map(service => service.item || toCustomItem(service)),
    }));
    const propertyIndex = categories.findIndex(category => category.title === 'Property services');
    if (propertyIndex >= 0) {
      const [property] = categories.splice(propertyIndex, 1);
      extras.unshift(property);
    }

    extras.push({
      key: 'document-drafting', title: 'Document drafting',
      items: [
        { name: 'Draft a document', href: '/services/legal-drafting/', icon: 'pen', desc: 'Order an advocate-drafted document.' },
        ...drafting.map(toCustomItem),
      ],
    });
    if (specialists.length) {
      extras.push({ key: 'specialists', title: 'Specialist services', items: specialists.map(toCustomItem) });
    }

    return { categories, extras, groups };
  }

  function serviceMenuMarkup(menu) {
    const sections = [...menu.categories, ...menu.extras];
    const groups = sections.filter(section => section.title !== 'Free help and orders')
      .concat(sections.filter(section => section.title === 'Free help and orders')).map(category => ({
      name: category.title, items: category.items,
    }));
    return groupedMenu(groups, '/services/instant-legal-advice/', 'Book a consultation');
  }

  function mobileServicesMarkup(menu) {
    return serviceMenuMarkup(menu);
  }

  let resolvedMenu = null;

  function isBusinessDetail(menu) {
    const id = $('#bizForm')?.dataset.serviceId;
    return id && menu?.groups.some(group => group.items.some(item => item.href.endsWith('service=' + encodeURIComponent(id))));
  }

  function headerMarkup(active) {
    const isLoggedIn = Auth.isLoggedIn();
    const user = Auth.user;
    const name = user ? user.name || 'My account' : '';
    const email = user ? user.email || user.phone_e164 || '' : '';
    const photo = user && user.profile_photo_url ? mediaUrl(user.profile_photo_url) : '';
    const businessActive = location.pathname.startsWith('/services/business-services/') || isBusinessDetail(resolvedMenu);
    const serviceActive = active === 'services' && !businessActive ? 'is-active' : '';
    const menu = resolvedMenu || buildMenu(null);

    const actions = isLoggedIn
      ? `<a class="icon-btn" href="/dashboard/#notifications" aria-label="Notifications" id="headerBell">
           ${icon('bell')}<span class="dot hide" id="headerBellDot">0</span>
         </a>
         <div class="nav-item user-menu" id="userMenu">
           <button class="user-chip" type="button" aria-expanded="false" aria-haspopup="true">
             <span class="avatar">${photo ? `<img src="${esc(photo)}" alt="">` : esc(initials(name))}</span>
             <span style="max-width:110px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(name.split(' ')[0])}</span>
             ${icon('chevron-down')}
           </button>
           <div class="dropdown-menu user-dropdown">
             <div class="user-meta"><strong>${esc(name)}</strong><span>${esc(email)}</span></div>
             <a href="/dashboard/">${icon('grid')} Dashboard</a>
             <a href="/dashboard/#consultations">${icon('chat')} My consultations</a>
             <a href="/dashboard/#orders">${icon('file-text')} My orders</a>
             <a href="/dashboard/#payments">${icon('receipt')} Payments</a>
             <a href="/dashboard/#ai">${icon('sparkles')} AI Lawyer &amp; credits</a>
             <div class="divider"></div>
             <a href="/dashboard/#profile">${icon('user')} Profile</a>
             <button type="button" class="danger-link" id="logoutButton">${icon('logout')} Log out</button>
           </div>
         </div>`
      : `<a class="nav-link" href="/login/">Log in</a>
         <a class="btn btn-gold btn-sm" href="/register/">Get started ${icon('arrow-right')}</a>`;

    const mobileActions = isLoggedIn
      ? `<a href="/dashboard/">${icon('grid')} Dashboard</a>
         <a href="/dashboard/#notifications">${icon('bell')} Notifications</a>
         <button type="button" class="btn btn-outline btn-sm" id="mobileLogout" style="justify-content:flex-start">${icon('logout')} Log out</button>`
      : `<a class="btn btn-outline btn-sm" href="/login/">Log in</a>
         <a class="btn btn-gold btn-sm" href="/register/">Create account</a>`;

    return `
      <div class="topbar">
        <div class="container topbar-inner">
          <span class="topbar-trust">${icon('shield-check')} <strong>Verified advocates</strong> · Transparent pricing · Secure payments</span>
          <ul class="topbar-list">
            <li><a href="/lawyers/" style="color:inherit">Find a lawyer</a></li>
            <li class="topbar-priority"><a href="/register-lawyer/" class="topbar-gold">Register as a lawyer</a></li>
            <li><a href="/qa/" style="color:inherit">Free legal Q&amp;A</a></li>
            <li>${icon('lock')} Private documents</li>
            <li class="topbar-priority"><a href="mailto:support@lawqik.com">Support: support@Lawqik.com</a></li>
          </ul>
        </div>
      </div>
      <header class="site-header" id="siteHeader">
        <div class="container header-inner">
          <a class="brand" href="/" aria-label="LawQik home">
            <img class="brand-logo" src="/assets/img/lawqik_wordmark.png" alt="LawQik">
          </a>
          <nav class="main-nav" aria-label="Primary">
            <div class="nav-item service-nav" id="servicesNav">
              <button class="nav-link nav-drop-btn ${serviceActive}" aria-controls="serviceMenu" type="button" aria-expanded="false" aria-haspopup="true">
                Legal Services ${icon('chevron-down')}
              </button>
              <div class="dropdown-menu service-menu" id="serviceMenu">
                ${serviceMenuMarkup(menu)}
              </div>
            </div>
            <div class="nav-item service-nav" id="businessNav">
              <button class="nav-link nav-drop-btn ${businessActive ? 'is-active' : ''}" type="button" aria-controls="businessMenu" aria-expanded="false">
                Business Services ${icon('chevron-down')}
              </button>
              <div class="dropdown-menu service-menu" id="businessMenu">${businessMenu(menu.groups)}</div>
            </div>
            <a class="nav-link ${active === 'lawyers' ? 'is-active' : ''}" href="/lawyers/">Lawyers online</a>
            <a class="nav-link ${active === 'qa' ? 'is-active' : ''}" href="/qa/">Free Q&amp;A</a>
            <a class="nav-link ${active === 'codes' ? 'is-active' : ''}" href="/bns-bnss-search/">BNS/BNSS Search</a>
            <a class="nav-link ask-nav" href="/ask-a-free-question/">Ask a Free Question</a>
          </nav>
          <div class="header-actions" id="headerActions">${actions}</div>
          <button class="nav-toggle" id="navToggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="mobileNav">${icon('menu')}</button>
        </div>
        <div class="mobile-nav" id="mobileNav">
          <a class="ask-nav" href="/ask-a-free-question/">${icon('message-circle')} Ask a Free Question</a>
          <details class="mobile-services">
            <summary>Legal Services ${icon('chevron-down')}</summary>
            <div id="mobileServiceGroups">${mobileServicesMarkup(menu)}</div>
          </details>
          <details class="mobile-services">
            <summary>Business Services ${icon('chevron-down')}</summary>
            <div id="mobileBusinessGroups">${businessMenu(menu.groups)}</div>
          </details>
          <p class="m-label">Explore</p>
          <div class="m-group">
            <a href="/lawyers/">${icon('users')} Lawyers online</a>
            <a href="/qa/">${icon('message-circle')} Free Q&amp;A</a>
            <a href="/bns-bnss-search/">${icon('book-open')} BNS/BNSS Search</a>
            <a href="/#how-it-works">${icon('help-circle')} How it works</a>
            <a href="/services/">${icon('book-open')} Service guides</a>
            <a href="/#get-the-app">${icon('download')} Get the LawQik app</a>
            <a href="/register-lawyer/">${icon('shield-check')} Register as a lawyer</a>
          </div>
          <div class="m-actions">${mobileActions}</div>
        </div>
      </header>`;
  }

  function footerMarkup() {
    const year = new Date().getFullYear();
    return `<footer class="site-footer">
      <div class="container">
        <div class="footer-top">
          <div class="footer-col">
            <a class="footer-brand" href="/">
              <img src="/assets/img/lawqik_wordmark.png" alt="LawQik">
            </a>
            <p>Clear legal help for real-life questions. Chat with advocates, review documents or ask a free public question.</p>
            <div class="footer-badges">
              <span>${icon('shield-check')} Verified advocates</span>
              <span>${icon('lock')} Private by design</span>
              <span>${icon('credit-card')} Secure payments</span>
            </div>
          </div>
          <div class="footer-col">
            <h4>Services</h4>
            <ul>
              ${SERVICES.map((service) => `<li><a href="${service.href}">${service.name}</a></li>`).join('')}
            </ul>
          </div>
          <div class="footer-col">
            <h4>Explore</h4>
            <ul>
              <li><a href="/lawyers/">Find a lawyer</a></li>
              <li><a href="/qa/">Free legal Q&amp;A</a></li>
              <li><a href="/#how-it-works">How it works</a></li>
              <li><a href="/services/">Service guides</a></li>
              <li><a href="/#get-the-app">Get the LawQik app</a></li>
              <li><a href="/register-lawyer/">Register as a lawyer</a></li>
              <li><a href="/login/">Log in</a></li>
              <li><a href="/register/">Create an account</a></li>
            </ul>
          </div>
          <div class="footer-col">
            <h4>Legal &amp; support</h4>
            <ul>
              <li><a href="/contact/">Contact &amp; support</a></li>
              <li><a href="mailto:support@lawqik.com">support@lawqik.com</a></li>
              <li><a href="/privacy/">Privacy policy</a></li>
              <li><a href="/terms/">Terms of use</a></li>
              <li><a href="/refund-policy/">Cancellation &amp; refunds</a></li>
              <li><a href="/grievance/">Grievance &amp; complaints</a></li>
            </ul>
          </div>
          <div class="footer-col">
            <h4>Need legal help?</h4>
            <p style="margin-bottom:16px">Start with a fixed-price consultation, or ask a free question and let advocates respond.</p>
            <div class="stack" style="gap:10px">
              <a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/">Talk to a lawyer ${icon('arrow-right')}</a>
              <a class="btn btn-outline-light btn-sm" href="/ask-a-free-question/">Ask a free question</a>
            </div>
          </div>
        </div>
        <div class="footer-bottom">
          <span class="footer-copyright">© ${year} LawQik. All rights reserved.</span>
          <span class="legal-note">LawQik is a technology platform that connects clients with independent advocates. It is not a law firm and does not itself provide legal advice. AI Lawyer output is general legal information, not advice from an advocate.</span>
          <nav class="footer-social" aria-label="Social media" data-footer-social></nav>
          <span class="footer-partner">Technology partner <a href="https://codevictech.in">Codevic Technologies</a></span>
        </div>
      </div>
    </footer>`;
  }

  function updateBell() {
    const dot = $('#headerBellDot');
    if (!dot || !Auth.isLoggedIn()) return;
    api
      .get('/notifications', { auth: true })
      .then((data) => {
        const rows = (data && data.data) || [];
        const unread = rows.filter((row) => !row.read_at).length;
        if (unread > 0) {
          dot.textContent = unread > 9 ? '9+' : String(unread);
          dot.classList.remove('hide');
        } else {
          dot.classList.add('hide');
        }
      })
      .catch(() => {
        dot.classList.add('hide');
      });
  }

  /* Document-level header listeners are registered once; bindHeader() may run
     again every time auth state changes and the header markup is replaced. */
  let headerGlobalsBound = false;

  function ensureHeaderGlobals() {
    if (headerGlobalsBound) return;
    headerGlobalsBound = true;

    function closeMenus(except) {
      for (const item of $$('.site-header .nav-item.is-open')) {
        if (except && item.contains(except)) continue;
        item.classList.remove('is-open');
        const trigger = $('button[aria-expanded]', item);
        trigger?.setAttribute('aria-expanded', 'false');
        if (!except && item.contains(document.activeElement)) trigger?.focus();
      }
    }
    document.addEventListener('click', event => closeMenus(event.target));
    document.addEventListener('focusin', event => closeMenus(event.target));
    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      closeMenus();
      if ($('#mobileNav.is-open')) {
        $('#navToggle')?.click();
        $('#navToggle')?.focus();
      }
    });

    window.matchMedia('(min-width: 1041px)').addEventListener('change', event => {
      if (event.matches && $('#mobileNav.is-open')) $('#navToggle')?.click();
    });

    window.addEventListener(
      'scroll',
      () => {
        const header = $('#siteHeader');
        if (header) header.classList.toggle('is-scrolled', window.scrollY > 8);
      },
      { passive: true },
    );

    window.addEventListener(AUTH_EVENT, () => {
      const header = $('#site-header');
      if (!header) return;
      const active = header.dataset.active || '';
      document.body.classList.remove('mobile-menu-open');
      header.innerHTML = headerMarkup(active);
      applyMenu(header);
      bindHeader();
      showMenuPrices();
    });
  }

  function bindHeader() {
    ensureHeaderGlobals();

    const navToggle = $('#navToggle');
    const mobileNav = $('#mobileNav');
    for (const item of $$('.site-header .nav-item')) {
      const button = $('button[aria-expanded]', item);
      button?.addEventListener('click', () => {
        button.setAttribute('aria-expanded', String(item.classList.toggle('is-open')));
      });
    }

    if (navToggle && mobileNav) {
      navToggle.addEventListener('click', () => {
        const open = mobileNav.classList.toggle('is-open');
        navToggle.setAttribute('aria-expanded', String(open));
        navToggle.innerHTML = open ? icon('x') : icon('menu');
        navToggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        document.body.classList.toggle('mobile-menu-open', open);
      });
      mobileNav.addEventListener('click', (event) => {
        if (!event.target.closest('a')) return;
        mobileNav.classList.remove('is-open');
        navToggle.setAttribute('aria-expanded', 'false');
        navToggle.setAttribute('aria-label', 'Open menu');
        navToggle.innerHTML = icon('menu');
        document.body.classList.remove('mobile-menu-open');
      });
    }

    const logout = async () => {
      try {
        await api.post('/auth/logout', {});
      } catch {
        /* token may already be invalid */
      }
      Auth.clear();
      toast('You have been logged out.', 'success');
      setTimeout(() => {
        window.location.href = '/';
      }, 450);
    };

    const logoutButton = $('#logoutButton');
    if (logoutButton) logoutButton.addEventListener('click', logout);
    const mobileLogout = $('#mobileLogout');
    if (mobileLogout) mobileLogout.addEventListener('click', logout);

    updateBell();
  }

  /* Replaces static <span data-icon="name"> placeholders with inline SVG. */
  function hydrateIcons(root = document) {
    $$('[data-icon]', root).forEach((node) => {
      const cls = ['icon', node.dataset.iconClass || ''].filter(Boolean).join(' ');
      const html = icon(node.dataset.icon, cls);
      const template = document.createElement('template');
      template.innerHTML = html;
      if (template.content.firstElementChild) node.replaceWith(template.content.firstElementChild);
    });
  }

  function whatsappNumber(value) {
    const digits = String(value || '').replace(/[\s()+.-]/g, '');
    if (/^[6-9]\d{9}$/.test(digits)) return '91' + digits;
    return /^[1-9]\d{9,14}$/.test(digits) ? digits : '919680118776';
  }

  function mountSupport(value) {
    let link = $('#whatsappSupport');
    if (!link) {
      link = document.createElement('a');
      link.id = 'whatsappSupport';
      link.className = 'whatsapp-support';
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      link.setAttribute('aria-label', 'Chat with LawQik support on WhatsApp');
      link.innerHTML = `<svg viewBox="0 0 32 32" aria-hidden="true">
        <path fill="none" stroke="currentColor" stroke-width="2.3" d="M5 22.5a13 13 0 1 1 4.6 4.6L3.5 29Z"/>
        <path fill="currentColor" d="M11 8.6c-.7 0-2.4 1.6-2.4 3.7 0 3.9 5.7 10.5 11.6 11.1 2.2.2 4.1-1.7 4.2-3.5 0-.5-.2-.7-.6-.9l-3.5-1.7c-.5-.2-.8-.1-1.1.3l-1.4 1.7c-.3.3-.6.3-1 .1a12 12 0 0 1-4.7-4.2c-.2-.4-.2-.6.1-.9l1-1.3c.3-.4.3-.7.1-1.1l-1.1-2.8c-.2-.5-.6-.5-1.2-.5Z"/>
      </svg><span>WhatsApp support</span>`;
      document.body.append(link);
    }
    link.href = 'https://wa.me/' + whatsappNumber(value);
    if ($('.auth-wrap') && $('#navToggle')) {
      const compact = link.cloneNode(true);
      compact.id = 'authSupport';
      const previous = $('#authSupport');
      if (previous) previous.replaceWith(compact);
      else $('#navToggle').before(compact);
    }
  }

  /* Adds the catalog services managed in the admin portal to the Services
     mega menu and the mobile menu so every service is reachable from the
     main menu. */
  let packageRequest;
  function consultationPackages() {
    return packageRequest ||= api.get('/consultation-packages', { auth: false }).catch(error => {
      packageRequest = null;
      throw error;
    });
  }

  async function showMenuPrices() {
    try {
      const packages = await consultationPackages();
      for (const row of packages) {
        if (Number(row.duration_minutes) !== 15 || !['chat', 'voice', 'video'].includes(row.type_code) || !(row.price_minor > 0)) continue;
        for (const fee of document.querySelectorAll(`[data-menu-mode="${row.type_code}"]`)) {
          fee.textContent = money(row.price_minor, row.currency || 'INR') + ' / 15 min + GST';
        }
      }
    } catch {
      // Booking will request a fresh quote if the public catalogue is unavailable.
    }
  }

  async function loadMenuServices() {
    if (!$('#serviceMenu') && !$('#mobileServiceGroups')) return;
    try {
      const contacts = await api.get('/apps/client/contacts', { auth: false });
      mountSupport(contacts?.whatsapp);
      mountFooterSocial(contacts);
      resolvedMenu = buildMenu(contacts);
      if (isBusinessDetail(resolvedMenu)) {
        $('#servicesNav button')?.classList.remove('is-active');
        $('#businessNav button')?.classList.add('is-active');
      }
      const desktop = $('#serviceMenu');
      if (desktop) desktop.innerHTML = serviceMenuMarkup(resolvedMenu);
      const mobile = $('#mobileServiceGroups');
      if (mobile) mobile.innerHTML = mobileServicesMarkup(resolvedMenu);
      for (const target of $$('#businessMenu, #mobileBusinessGroups')) {
        target.innerHTML = businessMenu(resolvedMenu.groups);
      }
      showMenuPrices();
    } catch {
      /* Keep the built-in menu and the "All business services" fallback link. */
    }
  }

  function mountFooterSocial(contacts) {
    const container = $('[data-footer-social]');
    if (!container) return;
    import('/assets/js/footer-social.js')
      .then(({ renderFooterSocial }) => renderFooterSocial(container, contacts))
      .catch(() => {});
  }

  const visuals = fetch('/api/v1/home-visuals')
    .then(response => response.ok ? response.json() : null).catch(() => null);
  window.lawqikVisuals = visuals;
  function applyMenu(header) {
    visuals.then(data => {
      const labels = data?.editor?.menu;
      if (!labels) return;
      const links = {'/lawyers/':'lawyers','/qa/':'qa','/#how-it-works':'process','/services/':'guides'};
      header.querySelectorAll('a.nav-link, #mobileNav a').forEach(link => {
        const label = labels[links[link.getAttribute('href')]];
        const node = Array.from(link.childNodes).find(n => n.nodeType === 3 && n.textContent.trim());
        if (node && label) node.textContent = ' ' + label;
      });
    });
  }

  function mountChrome({ active = '' } = {}) {
    const header = $('#site-header');
    const footer = $('#site-footer');
    if (header) {
      header.dataset.active = active;
      document.body.classList.remove('mobile-menu-open');
      header.innerHTML = headerMarkup(active);
      applyMenu(header);
    }
    if (footer) {
      footer.innerHTML = footerMarkup();
      mountFooterSocial(null);
    }
    hydrateIcons(document);
    bindHeader();
    mountSupport();
    loadMenuServices();
  }

  /* ------------------------------------------------------------------ */
  /* Reveal on scroll                                                    */
  /* ------------------------------------------------------------------ */
  function initReveal() {
    const nodes = $$('.reveal');
    if (!nodes.length) return;
    if (!('IntersectionObserver' in window)) {
      nodes.forEach((node) => node.classList.add('is-visible'));
      return;
    }
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
          }
        });
      },
      { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
    );
    nodes.forEach((node) => observer.observe(node));
  }

  /* ------------------------------------------------------------------ */
  /* Tiny carousel                                                       */
  /* ------------------------------------------------------------------ */
  function initCarousel(root) {
    if (!root) return;
    const track = $('.carousel-track', root);
    const slides = $$('.carousel-slide', root);
    const dots = $$('.carousel-dot', root);
    if (!track || slides.length < 2) return;
    let index = 0;
    let timer = null;
    const go = (next) => {
      index = (next + slides.length) % slides.length;
      track.style.transform = `translateX(-${index * 100}%)`;
      dots.forEach((dot, i) => dot.classList.toggle('is-active', i === index));
    };
    const start = () => {
      stop();
      timer = setInterval(() => go(index + 1), 6000);
    };
    const stop = () => {
      if (timer) clearInterval(timer);
      timer = null;
    };
    dots.forEach((dot, i) =>
      dot.addEventListener('click', () => {
        go(i);
        start();
      }),
    );
    const prev = $('[data-carousel-prev]', root);
    const next = $('[data-carousel-next]', root);
    if (prev)
      prev.addEventListener('click', () => {
        go(index - 1);
        start();
      });
    if (next)
      next.addEventListener('click', () => {
        go(index + 1);
        start();
      });
    root.addEventListener('mouseenter', stop);
    root.addEventListener('mouseleave', start);
    root.addEventListener('focusin', stop);
    root.addEventListener('focusout', start);
    go(0);
    start();
  }

  /* ------------------------------------------------------------------ */
  /* Password visibility                                                 */
  /* ------------------------------------------------------------------ */
  function bindPasswordToggles(root = document) {
    $$('[data-toggle-password]', root).forEach((button) => {
      if (button.dataset.bound === '1') return;
      button.dataset.bound = '1';
      button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.togglePassword);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.innerHTML = icon(show ? 'x' : 'eye');
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      });
    });
  }

  /* ------------------------------------------------------------------ */
  /* Misc                                                                */
  /* ------------------------------------------------------------------ */
  function formatBytes(bytes) {
    const value = Number(bytes || 0);
    if (value < 1024) return `${value} B`;
    if (value < 1024 * 1024) return `${(value / 1024).toFixed(0)} KB`;
    return `${(value / (1024 * 1024)).toFixed(1)} MB`;
  }

  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text);
    }
    const area = document.createElement('textarea');
    area.value = text;
    document.body.appendChild(area);
    area.select();
    try {
      document.execCommand('copy');
    } finally {
      area.remove();
    }
    return Promise.resolve();
  }

  document.addEventListener('DOMContentLoaded', () => {
    initReveal();
    bindPasswordToggles();
  });


  // The catalogue can change. Match subjects by title, independent of display order.
  function businessHeading(service) {
    const name = service.title || 'Specialist service';
    const paper = '<path fill="white" d="M22 10h30l12 12v43H22z"/><path d="M52 10v13h12M31 30h19M31 38h21M31 46h12"/>';
    const check = '<circle cx="62" cy="55" r="15" fill="#ffbe30"/><path d="m55 55 5 5 9-11" stroke-width="3.5"/>';
    const designs = [
      [/company/i, 'blue', '<path fill="white" d="M14 66V25L47 9v57z"/><path fill="currentColor" d="M47 66V28h20v38"/><path d="M23 30h4m8 0h4m-16 9h4m8 0h4m-16 9h4m8 0h4m16-10h5m-5 9h5M8 66h66"/><path fill="#ffbe30" d="M26 66V55h10v11"/>'],
      [/gst.*(fil|return)/i, 'violet', '<rect x="9" y="15" width="53" height="45" rx="5" fill="white"/><path fill="currentColor" d="M9 28v-8q0-5 5-5h43q5 0 5 5v8z"/><path d="M21 10v10m28-10v10M19 49l9-10 8 5 13-12"/>'+check],
      [/gst/i, 'mint', paper+check],
      [/food|fssai/i, 'peach', '<path fill="white" d="M23 47a15 15 0 1 1 2-29 17 17 0 0 1 32 0 15 15 0 1 1 2 29v16H23z"/><path fill="#ffbe30" d="M23 51h36v12H23z"/><path d="M41 50V34m-9 16-4-10m22 10 4-10"/>'],
      [/trade.?mark/i, 'rose', '<path fill="white" d="M39 7q14 9 29 10v18q0 22-29 34Q10 57 10 35V17Q25 16 39 7z"/><path stroke-width="3.3" d="M21 27h13m-6.5 0v17M40 44V27l7 11 7-11v17"/>'+check],
      [/udyam|msme/i, 'gold', '<path fill="white" d="M13 32h54v33H13z"/><path fill="currentColor" d="M9 28 17 12h46l8 16q0 14-15 6-8 7-16 0-8 7-16 0-15 8-15-6z"/><path d="m24 34 5-22m11 22V12m16 22-5-22"/><path fill="#ffbe30" d="M21 44h15v21H21z"/><path d="M44 45h15v10H44z"/>'],
    ];
    const [, tone, drawing] = designs.find(([match]) => match.test(name)) ||
      [null, 'blue', paper + '<path fill="#ffbe30" d="m40 61 2-10 26-26 8 8-26 26z"/>'];
    return `<span class="biz-heading biz-${tone}">
      <span class="biz-heading-copy"><span class="biz-category">${esc(service.expertise || 'Business service')}</span>
      <span class="biz-title">${esc(name)}</span></span>
      <svg aria-hidden="true" viewBox="0 0 84 78" fill="none" stroke="#102e50" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round">
        <circle cx="43" cy="41" r="35" fill="currentColor" opacity=".42" stroke="none"/>
        ${drawing}<path d="M72 7v10m-5-5h10" stroke="#bf7200"/>
      </svg>
    </span>`;
  }

  window.App = {
    whatsappNumber,
    businessHeading,
    API_BASE,
    AUTH_EVENT,
    Auth,
    ApiError,
    api,
    $,
    $$,
    esc,
    money,
    moneyShort,
    formatDate,
    timeAgo,
    initials,
    debounce,
    queryParam,
    safeNext,
    loginUrl,
    requireAuth,
    setBusy,
    showFormError,
    clearFormError,
    errorText,
    fieldValue,
    toast,
    modal,
    confirmDialog,
    emptyState,
    loadingBlock,
    icon,
    statusLabel,
    statusBadge,
    loadCatalog,
    subcategoryOptions,
    findSubcategory,
    fillSelect,
    mediaUrl,
    lawyerPhoto,
    lawyerName,
    lawyerCity,
    stars,
    lawyerCard,
    bindSaveButtons,
    Pending,
    goToCheckout,
    consultationCheckout,
    paymentCheckout,
    hydrateIcons,
    mountChrome,
    initReveal,
    initCarousel,
    bindPasswordToggles,
    formatBytes,
    copyText,
    SERVICES,
    businessGroups,
    isBusinessService,
    consultationPackages,
    uuid,
    updateBell,
  };

  document.addEventListener('DOMContentLoaded', () => {
    const badge = document.querySelector('.booking-live');
    if (!badge) return;
    const hero = document.getElementById('heroLawyerStatus');
    const sessions = document.getElementById('heroConsultationStatus');
    let timer;
    let sequence = 0;

    async function refreshAvailability() {
      clearTimeout(timer);
      const current = ++sequence;
      if (document.hidden) return;
      const options = { auth: false, signal: AbortSignal.timeout(6000) };
      const [lawyers, activity] = await Promise.allSettled([
        api.get('/lawyers/search', { ...options, query: { online_only: 1, per_page: 1 } }),
        sessions && api.get('/instant-consultation-activity', options),
      ]);
      if (current !== sequence) return;
      const count = lawyers.value?.meta?.total;
      const online = Number.isSafeInteger(count) && count > 0;
      for (const node of [badge, hero].filter(Boolean)) {
        node.hidden = !online;
        node.textContent = online ? `${count.toLocaleString('en-IN')} ${count === 1 ? 'lawyer' : 'lawyers'} online` : '';
      }
      if (sessions) {
        const ongoing = activity.value?.ongoing;
        sessions.textContent = Number.isSafeInteger(ongoing) && ongoing > 0
          ? `${ongoing.toLocaleString('en-IN')} instant ${ongoing === 1 ? 'consultation' : 'consultations'} in progress`
          : 'Consultations on LawQik';
      }
      timer = setTimeout(refreshAvailability, 30000);
    }
    document.addEventListener('visibilitychange', refreshAvailability);
    refreshAvailability();
  });
})();
