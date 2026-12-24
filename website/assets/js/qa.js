/* LawQik website — free Community Q&A. */
(() => {
  'use strict';

  const {
    api,
    Auth,
    $,
    $$,
    esc,
    icon,
    toast,
    formatDate,
    timeAgo,
    initials,
    debounce,
    queryParam,
    loginUrl,
    setBusy,
    showFormError,
    clearFormError,
    emptyState,
    modal,
    initReveal,
    mediaUrl,
  } = window.App;

  const CATEGORIES = ['Civil', 'Family Matter', 'Criminal', 'Property', 'Consumer', 'Employment', 'Taxation', 'Other'];
  const CACHE_KEY = 'lawqik.qa.posts.v1';
  const POST_SCAN_LIMIT = 10;

  const state = {
    page: 1,
    q: '',
    status: '',
    loading: false,
    listSeq: 0,
    dirty: false,
    detail: null,
    detailId: null,
    detailLoading: false,
    detailSeq: 0,
    answers: [],
    answersPage: 1,
    answersNext: false,
    answersLoading: false,
    answerSubmitting: false,
    askOpen: false,
  };

  let els = {};
  const publicState = { page: 1, seq: 0, loading: false };
  let publicDetailSeq = 0;

  /* ------------------------------ Cache ------------------------------ */
  function readCache() {
    try {
      const raw = sessionStorage.getItem(CACHE_KEY);
      return raw ? JSON.parse(raw) : {};
    } catch {
      return {};
    }
  }

  function cachePost(post) {
    if (!post || !post.id) return;
    try {
      const cache = readCache();
      cache[post.id] = post;
      const keys = Object.keys(cache);
      if (keys.length > 120) delete cache[keys[0]];
      sessionStorage.setItem(CACHE_KEY, JSON.stringify(cache));
    } catch {
      /* ignore */
    }
  }

  function cachedPost(id) {
    const cache = readCache();
    return cache[id] || null;
  }

  /* ----------------------------- Helpers ----------------------------- */
  function user() {
    return Auth.user || {};
  }

  function isCustomer() {
    const u = user();
    return u.account_type === 'customer' || (Array.isArray(u.roles) && u.roles.includes('customer'));
  }

  function isLawyer() {
    const u = user();
    return u.account_type === 'lawyer' || (Array.isArray(u.roles) && u.roles.includes('lawyer'));
  }

  function excerpt(text, limit = 220) {
    const value = String(text || '').replace(/\s+/g, ' ').trim();
    return value.length > limit ? `${value.slice(0, limit).trimEnd()}…` : value;
  }

  function answered(post) {
    return Number(post.response_count || 0) > 0;
  }

  function statusBadge(post) {
    return answered(post)
      ? `<span class="badge badge-success">${icon('check-circle')} Answered</span>`
      : `<span class="badge badge-warning">${icon('clock')} Unanswered</span>`;
  }

  function avatarMarkup(item) {
    const path = item && item.avatar_path ? String(item.avatar_path) : '';
    if (path) {
      const src = /^https?:\/\//i.test(path) || path.startsWith('/') ? mediaUrl(path) : `/storage/${path.replace(/^\/+/, '')}`;
      return `<span class="qa-avatar"><img src="${esc(src)}" alt="" loading="lazy" onerror="this.parentNode.textContent='${esc(initials(item.author))}'"></span>`;
    }
    return `<span class="qa-avatar" aria-hidden="true">${esc(initials(item && item.author))}</span>`;
  }

  /* ------------------------------ Views ------------------------------ */
  function showView(name) {
    ['guest', 'authed', 'detail'].forEach((key) => {
      const node = els[key];
      if (node) node.classList.toggle('hide', key !== name);
    });
  }

  function showGuest() {
    showView('guest');
    state.detail = null;
    state.detailId = null;
  }

  function showAuthed() {
    showView('authed');
  }

  /* --------------------------- Public view --------------------------- */
  function publicCard(post) {
    const id = encodeURIComponent(post.id);
    const count = Number(post.response_count || 0);
    return `<article class="qa-card public-question-card">
      <div class="qa-card-top">
        ${post.category ? `<span class="badge badge-outline">${esc(post.category)}</span>` : ''}
        ${count
          ? `<span class="badge badge-success">${icon('check-circle')} Answered</span>`
          : `<span class="badge badge-warning">${icon('clock')} Unanswered</span>`}
      </div>
      <h3><a href="/qa/${id}/" data-public-post="${esc(post.id)}">${esc(post.title)}</a></h3>
      <p class="qa-body">${esc(excerpt(post.answer_body || post.body, 200))}</p>
      <div class="qa-meta">
        <span>${icon('clock')} ${esc(timeAgo(post.created_at))}</span>
        <span>${icon('message-circle')} ${count} ${count === 1 ? 'answer' : 'answers'}</span>
        ${post.answer_author ? `<span>${icon('user-check')} Answered by ${esc(post.answer_author)}</span>` : ''}
      </div>
      <a class="link-arrow public-question-link" href="/qa/${id}/" data-public-post="${esc(post.id)}">${count ? 'Read full answer' : 'Read question'} ${icon('arrow-right')}</a>
    </article>`;
  }



  function renderPublicList(payload) {
    const rows = (payload && Array.isArray(payload.data) && payload.data) || [];
    const currentPage = Number((payload && payload.current_page) || publicState.page || 1);
    const hasNext = Boolean(payload && payload.next_page_url);
    publicState.page = currentPage;

    if (!rows.length) {
      els.publicList.innerHTML = `<div class="notice" style="grid-column:1/-1">
        ${icon('message-circle')}
        <span>Recent advocate answers will appear here. You can still <a href="/login/?next=%2Fqa%2F"><strong>sign in to post a question</strong></a>.</span>
      </div>`;
      els.publicPagination.innerHTML = '';
      return;
    }

    els.publicList.innerHTML = rows.map(publicCard).join('');
    // Public cards use the permanent question page. Member links keep the interactive thread.

    els.publicPagination.innerHTML = currentPage > 1 || hasNext
      ? `<button type="button" data-public-page="${currentPage - 1}" ${currentPage <= 1 ? 'disabled' : ''} aria-label="Previous page">${icon('chevron-left')}</button>
         <span class="pagination-label">Page ${currentPage}</span>
         <button type="button" data-public-page="${currentPage + 1}" ${hasNext ? '' : 'disabled'} aria-label="Next page">${icon('chevron-right')}</button>`
      : '';

    $$('button[data-public-page]', els.publicPagination).forEach((button) => {
      button.addEventListener('click', () => {
        const page = Number(button.dataset.publicPage);
        if (!page || page < 1 || page === currentPage) return;
        loadPublicList(page);
        els.publicBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });
  }

  async function loadPublicList(page = 1) {
    if (!els.publicList || Auth.isLoggedIn()) return;
    const seq = ++publicState.seq;
    publicState.loading = true;
    publicState.page = page;
    if (!els.publicList.querySelector('.qa-card')) {
      els.publicList.innerHTML = '<div class="qa-card"><div class="skeleton skeleton-line w-60"></div><div class="skeleton skeleton-line w-80"></div><div class="skeleton skeleton-line w-40"></div></div><div class="qa-card"><div class="skeleton skeleton-line w-60"></div><div class="skeleton skeleton-line w-80"></div><div class="skeleton skeleton-line w-40"></div></div>';
    }
    try {
      const payload = await api.get('/community/public-posts', { auth: false, query: { page } });
      if (seq !== publicState.seq) return;
      publicState.loading = false;
      renderPublicList(payload);
    } catch (error) {
      if (seq !== publicState.seq) return;
      publicState.loading = false;
      els.publicList.innerHTML = `<div class="notice notice-warning" style="grid-column:1/-1">${icon('alert-circle')}<span>Public questions are temporarily unavailable. Please try again shortly.</span></div>`;
      els.publicPagination.innerHTML = '';
    }
  }

  function renderPublicDetail(post) {
    const answers = Array.isArray(post.answers) ? post.answers : [];
    const count = answers.length;
    els.detailBody.innerHTML = `
      <article class="qa-question">
        <div class="qa-card-top">
          ${post.category ? `<span class="badge badge-outline">${esc(post.category)}</span>` : ''}
          ${count
            ? `<span class="badge badge-success">${icon('check-circle')} Answered</span>`
            : `<span class="badge badge-warning">${icon('clock')} Unanswered</span>`}
        </div>
        <h1>${esc(post.title)}</h1>
        <div class="qa-meta" style="margin-bottom:18px">
          <span>${icon('calendar')} ${esc(formatDate(post.created_at))}</span>
          <span>${icon('message-circle')} ${count} ${count === 1 ? 'answer' : 'answers'}</span>
        </div>
        <div class="qa-question-text">${esc(post.body)}</div>
      </article>

      <div class="qa-detail-grid">
        <div>
          <div class="qa-answers-head">
            <h2>${count} ${count === 1 ? 'answer' : 'answers'}</h2>
            <span class="tiny muted">${icon('shield-check')} Answers from verified advocates</span>
          </div>
          ${
            count
              ? answers
                  .map((answer) => {
                    const name = answer.advocate || 'Verified advocate';
                    const link = answer.lawyer_profile_id
                      ? `<a class="qa-answer-name" href="/lawyers/${encodeURIComponent(answer.lawyer_profile_id)}/">${esc(name)}</a>`
                      : `<span class="qa-answer-name">${esc(name)}</span>`;
                    return `<article class="qa-answer">
                      <span class="qa-avatar" aria-hidden="true">${esc(initials(name))}</span>
                      <div class="qa-answer-body">
                        <div class="qa-answer-head">
                          ${link}
                          <span class="badge badge-success">${icon('shield-check')} Verified advocate</span>
                          <span class="tiny muted" style="margin-left:auto">${esc(timeAgo(answer.created_at))}</span>
                        </div>
                        <div class="qa-answer-text">${esc(answer.body)}</div>
                      </div>
                    </article>`;
                  })
                  .join('')
              : `<div class="qa-no-answer">
                  <span class="v-ico">${icon('message-circle')}</span>
                  <div>
                    <h4>No answers yet</h4>
                    <p>Verified advocates answer open questions. Sign in to ask a question or join the community discussion.</p>
                  </div>
                </div>`
          }
          <div class="notice notice-navy mt-4" style="align-items:flex-start">
            ${icon('lock')}
            <span><strong>Sign in to ask your own question or join the discussion.</strong> Reading public questions and answers is free for everyone. <a href="/login/?next=%2Fqa%2F"><strong>Sign in</strong></a> or <a href="/register/?next=%2Fqa%2F"><strong>create a free account</strong></a>.</span>
          </div>
        </div>

        <aside class="stack" style="gap:18px">
          <div class="panel">
            <div class="panel-head" style="margin-bottom:10px"><h3>Your matter is specific?</h3></div>
            <p class="small muted" style="margin:0 0 14px">Community answers are general information for everyone reading. For advice on your documents, deadlines or dispute, talk privately to an advocate.</p>
            <div class="stack" style="gap:10px">
              <a class="btn btn-gold btn-block" href="/services/instant-legal-advice/">${icon('chat')} Book a consultation</a>
              <a class="btn btn-outline btn-block" href="/services/written-advice/">Get written advice</a>
            </div>
          </div>
          <div class="notice notice-gold" style="align-items:flex-start">
            ${icon('lock')}
            <span><strong>Keep it public-safe.</strong> Never add names, addresses, phone numbers, case numbers, OTPs or card details to a public question or answer.</span>
          </div>
        </aside>
      </div>`;
  }

  async function openPublicDetail(id, { push = false } = {}) {
    if (Auth.isLoggedIn()) {
      openDetail(id, { push });
      return;
    }
    const numeric = Number(id);
    if (!numeric || numeric < 1) {
      showView('detail');
      els.detailBody.innerHTML = `<div class="panel">${emptyState({
        iconName: 'alert-circle',
        title: 'Question unavailable',
        text: 'This question link is not valid.',
        action: '<button class="btn btn-navy" type="button" id="qaDetailBack">Back to all questions</button>',
      })}</div>`;
      const back = $('#qaDetailBack');
      if (back) back.addEventListener('click', goBackToList);
      return;
    }
    if (push) {
      window.history.pushState({ post: numeric }, '', `${window.location.pathname}?post=${encodeURIComponent(numeric)}`);
    }
    const seq = ++publicDetailSeq;
    showView('detail');
    els.detailBody.innerHTML = '<div class="loading-block"><span class="spinner"></span><span>Loading question…</span></div>';
    try {
      const post = await api.get(`/community/public-posts/${encodeURIComponent(numeric)}`, { auth: false });
      if (seq !== publicDetailSeq) return;
      renderPublicDetail(post);
    } catch (error) {
      if (seq !== publicDetailSeq) return;
      els.detailBody.innerHTML = `<div class="panel">${emptyState({
        iconName: 'alert-circle',
        title: 'Question unavailable',
        text: 'This question could not be found. It may have been removed, or the link may be incomplete.',
        action: '<button class="btn btn-navy" type="button" id="qaDetailBack">Back to all questions</button>',
      })}</div>`;
      const back = $('#qaDetailBack');
      if (back) back.addEventListener('click', goBackToList);
    }
  }

  /* ------------------------------- List ------------------------------ */
  function renderList(payload) {
    const rows = (payload && Array.isArray(payload.data) && payload.data) || [];
    const currentPage = Number((payload && payload.current_page) || state.page || 1);
    const hasNext = Boolean(payload && payload.next_page_url);
    state.page = currentPage;

    rows.forEach(cachePost);

    const filtersOn = Boolean(state.q || state.status);
    els.count.innerHTML = rows.length
      ? `<strong>${rows.length}</strong> question${rows.length === 1 ? '' : 's'} on this page${filtersOn ? ' matching your filters' : ''}${hasNext ? ' · more available' : ''}`
      : filtersOn
        ? 'No questions match these filters'
        : 'No questions yet';

    if (!rows.length) {
      els.list.innerHTML = emptyState({
        iconName: 'help-circle',
        title: filtersOn ? 'No questions match your filters' : 'Be the first to ask a question',
        text: filtersOn
          ? 'Try different words, or switch the answer filter back to all questions.'
          : 'Community Q&A is just getting started here. Ask a general legal question and verified advocates can answer it publicly.',
        action: isCustomer()
          ? `<button class="btn btn-gold" type="button" id="qaEmptyAsk">${icon('pen')} Ask a free question</button>`
          : '',
      });
      const emptyAsk = $('#qaEmptyAsk');
      if (emptyAsk) emptyAsk.addEventListener('click', openAsk);
    } else {
      els.list.innerHTML = rows
        .map((post) => {
          const category = post.category ? `<span class="badge badge-outline">${esc(post.category)}</span>` : '';
          return `<article class="qa-card">
            <div class="qa-card-top">
              ${category}
              ${statusBadge(post)}
            </div>
            <h3><a href="/qa/?post=${encodeURIComponent(post.id)}" data-post="${esc(post.id)}">${esc(post.title)}</a></h3>
            <p class="qa-body">${esc(excerpt(post.body))}</p>
            <div class="qa-meta">
              <span>${icon('user')} ${esc(post.author || 'LawQik member')}</span>
              <span>${icon('clock')} ${esc(timeAgo(post.created_at))}</span>
              <span>${icon('eye')} ${Number(post.views || 0)} view${Number(post.views || 0) === 1 ? '' : 's'}</span>
              <span>${icon('message-circle')} ${Number(post.response_count || 0)} answer${Number(post.response_count || 0) === 1 ? '' : 's'}</span>
              ${post.answer_author ? `<span>${icon('user-check')} Answered by ${esc(post.answer_author)}</span>` : ''}
            </div>
          </article>`;
        })
        .join('');
    }

    els.pagination.innerHTML = currentPage > 1 || hasNext
      ? `<button type="button" data-page="${currentPage - 1}" ${currentPage <= 1 ? 'disabled' : ''} aria-label="Previous page">${icon('chevron-left')}</button>
         <span class="pagination-label">Page ${currentPage}</span>
         <button type="button" data-page="${currentPage + 1}" ${hasNext ? '' : 'disabled'} aria-label="Next page">${icon('chevron-right')}</button>`
      : '';

    $$('button[data-page]', els.pagination).forEach((button) => {
      button.addEventListener('click', () => {
        const page = Number(button.dataset.page);
        if (!page || page < 1 || page === currentPage) return;
        loadList(page);
      });
    });

    $$('a[data-post]', els.list).forEach((link) => {
      link.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
        event.preventDefault();
        openDetail(Number(link.dataset.post), { push: true });
      });
    });

    state.dirty = false;
  }

  async function loadList(page = 1) {
    if (!Auth.isLoggedIn()) {
      showGuest();
      return;
    }
    const seq = ++state.listSeq;
    state.loading = true;
    state.page = page;
    if (!els.list.querySelector('.qa-card')) {
      els.list.innerHTML = '<div class="skeleton skeleton-card" style="height:120px;margin-bottom:14px"></div><div class="skeleton skeleton-card" style="height:120px"></div>';
    }
    els.count.textContent = 'Loading questions…';
    const query = { section: 'advice', page };
    if (state.q.trim()) query.q = state.q.trim();
    if (state.status) query.status = state.status;
    try {
      const payload = await api.get('/community/posts', { query });
      if (seq !== state.listSeq) return;
      state.loading = false;
      renderList(payload);
    } catch (error) {
      if (seq !== state.listSeq) return;
      state.loading = false;
      if (error.status === 401) {
        Auth.clear();
        showGuest();
        return;
      }
      els.count.textContent = 'Questions unavailable';
      els.list.innerHTML = emptyState({
        iconName: 'alert-circle',
        title: 'We could not load the questions',
        text: error.message || 'Please check your connection and try again.',
        action: '<button class="btn btn-navy" type="button" id="qaRetry">Try again</button>',
      });
      const retry = $('#qaRetry');
      if (retry) retry.addEventListener('click', () => loadList(page));
      els.pagination.innerHTML = '';
    }
  }

  /* ------------------------------ Detail ----------------------------- */
  function detailError(message) {
    els.detailBody.innerHTML = `<div class="panel">${emptyState({
      iconName: 'alert-circle',
      title: 'Question unavailable',
      text: message,
      action: '<button class="btn btn-navy" type="button" id="qaDetailBack">Back to all questions</button>',
    })}</div>`;
    const back = $('#qaDetailBack');
    if (back) back.addEventListener('click', goBackToList);
  }

  async function findPost(id, { fresh = false } = {}) {
    const cached = cachedPost(id);
    if (cached && !fresh) return cached;
    let page = 1;
    while (page <= POST_SCAN_LIMIT) {
      try {
        const payload = await api.get('/community/posts', { query: { section: 'advice', page } });
        const rows = (payload && Array.isArray(payload.data) && payload.data) || [];
        rows.forEach(cachePost);
        const found = rows.find((row) => Number(row.id) === Number(id));
        if (found) return found;
        if (!payload || !payload.next_page_url || !rows.length) return cached;
        page += 1;
      } catch {
        return cached;
      }
    }
    return cached;
  }

  function answersMarkup() {
    if (state.answersLoading && !state.answers.length) {
      return '<div class="loading-block"><span class="spinner"></span><span>Loading answers…</span></div>';
    }
    if (!state.answers.length) {
      return `<div class="qa-no-answer">
        <span class="v-ico"><span data-icon="message-circle"></span></span>
        <div>
          <h4>No answers yet</h4>
          <p>${isLawyer() ? 'Be the first advocate to answer this question.' : 'Verified advocates answer open questions. You will see the answer here once it is posted.'}</p>
        </div>
      </div>`;
    }
    return state.answers
      .map((answer) => {
        const advocate = answer.role === 'lawyer';
        const name = answer.author || (advocate ? 'Verified advocate' : 'LawQik member');
        const link =
          advocate && answer.lawyer_profile_id
            ? `<a class="qa-answer-name" href="/lawyers/${encodeURIComponent(answer.lawyer_profile_id)}/">${esc(name)}</a>`
            : `<span class="qa-answer-name">${esc(name)}</span>`;
        return `<article class="qa-answer">
          ${avatarMarkup(answer)}
          <div class="qa-answer-body">
            <div class="qa-answer-head">
              ${link}
              ${advocate ? `<span class="badge badge-success">${icon('shield-check')} Verified advocate</span>` : '<span class="badge badge-outline">Member</span>'}
              <span class="tiny muted" style="margin-left:auto">${esc(timeAgo(answer.created_at))}</span>
            </div>
            ${answer.reply_to ? `<div class="tiny muted" style="margin-bottom:6px">Replying to ${esc(answer.reply_to)}</div>` : ''}
            <div class="qa-answer-text">${esc(answer.body)}</div>
          </div>
        </article>`;
      })
      .join('');
  }

  function answerComposerMarkup() {
    if (isLawyer()) {
      return `<div class="panel qa-composer" id="qaAnswerPanel">
        <div class="panel-head" style="margin-bottom:10px">
          <h3>Write an answer</h3>
          <span class="badge badge-navy">Advocate answer</span>
        </div>
        <p class="hint" style="margin:0 0 12px">Your answer is public and general. Do not include the member’s private details or promise a specific outcome.</p>
        <form id="qaAnswerForm" novalidate>
          <div class="field">
            <label for="qaAnswerBody">Your answer</label>
            <textarea class="textarea" id="qaAnswerBody" rows="5" maxlength="5000" placeholder="Explain the general position, the usual process and what the person should check next."></textarea>
          </div>
          <div class="form-error" id="qaAnswerError" role="alert"></div>
          <button class="btn btn-gold" type="submit" id="qaAnswerSubmit">${icon('send')} Post answer</button>
        </form>
      </div>`;
    }
    return `<div class="notice notice-navy" style="align-items:flex-start">
      ${icon('info')}
      <span><strong>Answers are written by verified advocates.</strong> Only advocates can post an answer here. If you need advice on your own matter, <a href="/services/instant-legal-advice/"><strong>book a private consultation</strong></a> — community answers are general information, not legal advice.</span>
    </div>`;
  }

  function renderDetail() {
    const post = state.detail;
    if (!post) {
      detailError('This question could not be found. It may have been removed, or the link may be incomplete.');
      return;
    }
    const views = Number(post.views || 0) + (state.viewCounted ? 1 : 0);
    els.detailBody.innerHTML = `
      <article class="qa-question">
        <div class="qa-card-top">
          ${post.category ? `<span class="badge badge-outline">${esc(post.category)}</span>` : ''}
          ${statusBadge(post)}
        </div>
        <h1>${esc(post.title)}</h1>
        <div class="qa-meta" style="margin-bottom:18px">
          <span>${icon('user')} ${esc(post.author || 'LawQik member')}</span>
          <span>${icon('calendar')} ${esc(formatDate(post.created_at))}</span>
          <span>${icon('eye')} ${views} view${views === 1 ? '' : 's'}</span>
          <span>${icon('message-circle')} ${Number(post.response_count || 0)} answer${Number(post.response_count || 0) === 1 ? '' : 's'}</span>
        </div>
        <div class="qa-question-text">${esc(post.body)}</div>
      </article>

      <div class="qa-detail-grid">
        <div>
          <div class="qa-answers-head">
            <h2>${Number(post.response_count || 0)} answer${Number(post.response_count || 0) === 1 ? '' : 's'}</h2>
            <span class="tiny muted">${icon('shield-check')} Answers from verified advocates are marked</span>
          </div>
          <div id="qaAnswers">${answersMarkup()}</div>
          ${
            state.answersNext
              ? `<div class="text-center mt-3"><button class="btn btn-outline" type="button" id="qaMoreAnswers" ${state.answersLoading ? 'disabled' : ''}>${state.answersLoading ? 'Loading…' : 'Show more answers'}</button></div>`
              : ''
          }
          <div class="mt-4">${answerComposerMarkup()}</div>
        </div>

        <aside class="stack" style="gap:18px">
          <div class="panel">
            <div class="panel-head" style="margin-bottom:10px"><h3>Your matter is specific?</h3></div>
            <p class="small muted" style="margin:0 0 14px">Community answers are general information for everyone reading. For advice on your documents, deadlines or dispute, talk privately to an advocate.</p>
            <div class="stack" style="gap:10px">
              <a class="btn btn-gold btn-block" href="/services/instant-legal-advice/">${icon('chat')} Book a consultation</a>
              <a class="btn btn-outline btn-block" href="/services/written-advice/">Get written advice</a>
            </div>
          </div>
          <div class="notice notice-gold" style="align-items:flex-start">
            ${icon('lock')}
            <span><strong>Keep it public-safe.</strong> Never add names, addresses, phone numbers, case numbers, OTPs or card details to a public question or answer.</span>
          </div>
        </aside>
      </div>`;

    const more = $('#qaMoreAnswers');
    if (more) {
      more.addEventListener('click', () => loadAnswers(state.answersPage + 1, false));
    }

    const form = $('#qaAnswerForm');
    if (form) {
      form.addEventListener('submit', submitAnswer);
    }
  }

  async function loadAnswers(page = 1, replace = true) {
    if (!state.detail) return;
    const seq = state.detailSeq;
    state.answersLoading = true;
    if (replace) {
      state.answers = [];
      state.answersPage = 1;
      state.answersNext = false;
    }
    renderDetail();
    try {
      const payload = await api.get(`/community/posts/${state.detail.id}/responses`, { query: { page } });
      if (seq !== state.detailSeq) return;
      const rows = (payload && Array.isArray(payload.data) && payload.data) || [];
      state.answers = replace ? rows : state.answers.concat(rows);
      state.answersPage = Number((payload && payload.current_page) || page);
      state.answersNext = Boolean(payload && payload.next_page_url);
      /* The list cache can lag behind new answers; the first answers page is authoritative. */
      if (replace && !state.answersNext && state.detail && Number(state.detail.response_count || 0) !== rows.length) {
        state.detail.response_count = rows.length;
        cachePost(state.detail);
      }
    } catch (error) {
      if (seq !== state.detailSeq) return;
      state.answers = [];
      state.answersNext = false;
      if (error.status === 401) {
        Auth.clear();
        showGuest();
        return;
      }
    }
    state.answersLoading = false;
    renderDetail();
  }

  async function openDetail(id, { push = false } = {}) {
    if (!Auth.isLoggedIn()) {
      openPublicDetail(id, { push });
      return;
    }
    const numeric = Number(id);
    if (!numeric || numeric < 1) {
      showView('detail');
      state.detail = null;
      state.detailId = null;
      detailError('This question link is not valid.');
      return;
    }
    if (push) {
      const url = `${window.location.pathname}?post=${encodeURIComponent(numeric)}`;
      window.history.pushState({ post: numeric }, '', url);
    }

    state.detailId = numeric;
    state.detail = cachedPost(numeric);
    state.detailSeq += 1;
    state.answers = [];
    state.answersPage = 1;
    state.answersNext = false;
    state.answersLoading = true;
    state.viewCounted = false;
    showView('detail');
    if (!state.detail) {
      els.detailBody.innerHTML = '<div class="loading-block"><span class="spinner"></span><span>Loading question…</span></div>';
    } else {
      renderDetail();
    }

    if (!state.detail) {
      const post = await findPost(numeric);
      if (state.detailId !== numeric) return;
      if (!post) {
        state.answersLoading = false;
        detailError('This question could not be found. It may have been removed, or the link may be incomplete.');
        return;
      }
      state.detail = post;
    } else {
      /* Refresh the cached copy in the background so counts, views and status stay current. */
      const seq = state.detailSeq;
      findPost(numeric, { fresh: true }).then((post) => {
        if (!post || seq !== state.detailSeq || state.detailId !== numeric || !state.detail) return;
        state.detail = { ...state.detail, ...post };
        if (!state.answersNext && !state.answersLoading) {
          state.detail.response_count = Math.max(Number(state.detail.response_count || 0), state.answers.length);
        }
        cachePost(state.detail);
        renderDetail();
      });
    }

    /* Count the view once per open. */
    api
      .post(`/community/posts/${numeric}/view`, {}, { auth: true })
      .then(() => {
        if (state.detailId === numeric) {
          state.viewCounted = true;
          renderDetail();
        }
      })
      .catch(() => {
        /* View counting is best-effort. */
      });

    loadAnswers(1, true);
  }

  function goBackToList() {
    const url = window.location.pathname;
    window.history.pushState({}, '', url);
    state.detail = null;
    state.detailId = null;
    state.answers = [];
    if (!Auth.isLoggedIn()) {
      showGuest();
      loadPublicList(1);
      return;
    }
    showAuthed();
    if (state.dirty) loadList(1);
  }

  /* ------------------------------- Ask ------------------------------- */
  function openAsk() {
    if (state.askOpen) return;
    if (!Auth.isLoggedIn()) {
      window.location.href = loginUrl();
      return;
    }
    if (!isCustomer()) {
      toast('Only customer accounts can ask a community question.', 'info');
      return;
    }
    state.askOpen = true;
    const dialog = modal({
      title: 'Ask a free legal question',
      wide: true,
      body: `<form id="qaAskForm" novalidate>
        <p class="hint" style="margin:0 0 16px">Keep it general. Your question and its answers are visible to signed-in members — never include names, contact details, case numbers or anything confidential.</p>
        <div class="field">
          <label for="qaAskTitle">Your question</label>
          <input class="input" type="text" id="qaAskTitle" maxlength="200" placeholder="e.g. Can my employer withhold my salary during the notice period?" autocomplete="off">
        </div>
        <div class="field">
          <label for="qaAskCategory">Topic</label>
          <select class="select" id="qaAskCategory">
            ${CATEGORIES.map((category) => `<option value="${esc(category)}">${esc(category)}</option>`).join('')}
          </select>
        </div>
        <div class="field" style="margin-bottom:10px">
          <label for="qaAskBody">Background</label>
          <textarea class="textarea" id="qaAskBody" rows="5" maxlength="5000" placeholder="What happened, what documents are involved and what you want to understand. Leave out identifying details."></textarea>
        </div>
        <div class="form-error" id="qaAskError" role="alert"></div>
      </form>`,
      footer: `<button class="btn btn-outline" type="button" data-close>Cancel</button>
               <button class="btn btn-gold" type="button" id="qaAskSubmit">${icon('send')} Post question</button>`,
    });
    const close = () => {
      state.askOpen = false;
      dialog.close();
    };
    $('[data-close]', dialog.element).addEventListener('click', close);
    const titleInput = $('#qaAskTitle', dialog.element);
    if (titleInput) titleInput.focus();
    const submit = $('#qaAskSubmit', dialog.element);
    submit.addEventListener('click', async () => {
      const errorBox = $('#qaAskError', dialog.element);
      clearFormError(errorBox);
      const title = String($('#qaAskTitle', dialog.element).value || '').trim();
      const body = String($('#qaAskBody', dialog.element).value || '').trim();
      const category = String($('#qaAskCategory', dialog.element).value || 'Other');

      if (title.length < 10) {
        showFormError(errorBox, 'Write your question in at least 10 characters.');
        titleInput.focus();
        return;
      }
      if (body.length < 20) {
        showFormError(errorBox, 'Add a little more background — at least 20 characters.');
        $('#qaAskBody', dialog.element).focus();
        return;
      }

      setBusy(submit, true, '<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Posting…');
      try {
        const result = await api.post('/community/questions', { title, body, category }, { idempotency: true });
        close();
        toast('Your question is live. Verified advocates can now answer it.', 'success');
        state.dirty = true;
        if (result && result.id) {
          cachePost({ id: result.id, title, body, category, author: user().name || 'You', created_at: new Date().toISOString(), views: 0, response_count: 0 });
          openDetail(result.id, { push: true });
        } else {
          loadList(1);
        }
      } catch (error) {
        setBusy(submit, false);
        if (error.status === 401) {
          close();
          Auth.clear();
          showGuest();
          return;
        }
        showFormError(errorBox, error.message || 'Your question could not be posted. Please try again.');
      }
    });
  }

  async function submitAnswer(event) {
    event.preventDefault();
    if (state.answerSubmitting || !state.detail) return;
    const errorBox = $('#qaAnswerError');
    clearFormError(errorBox);
    const body = String(($('#qaAnswerBody') || {}).value || '').trim();
    if (body.length < 20) {
      showFormError(errorBox, 'Write an answer of at least 20 characters.');
      const field = $('#qaAnswerBody');
      if (field) field.focus();
      return;
    }
    const button = $('#qaAnswerSubmit');
    state.answerSubmitting = true;
    setBusy(button, true, '<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Posting…');
    try {
      await api.post(`/community/posts/${state.detail.id}/responses`, { body }, { idempotency: true });
      state.answerSubmitting = false;
      toast('Your answer has been posted.', 'success');
      state.detail.response_count = Number(state.detail.response_count || 0) + 1;
      cachePost(state.detail);
      loadAnswers(1, true);
    } catch (error) {
      state.answerSubmitting = false;
      setBusy(button, false);
      if (error.status === 401) {
        Auth.clear();
        showGuest();
        return;
      }
      showFormError(errorBox, error.message || 'Your answer could not be posted. Please try again.');
    }
  }

  /* ------------------------------- Boot ------------------------------ */
  function route() {
    const post = queryParam('post') || queryParam('id');
    const asking = !post && queryParam('ask') === '1';
    if (asking && !Auth.isLoggedIn()) {
      window.location.replace('/login/?next=' + encodeURIComponent('/qa/?ask=1'));
      return;
    }
    if (!Auth.isLoggedIn()) {
      showGuest();
      if (post) {
        openPublicDetail(post, { push: false });
      } else {
        loadPublicList(1);
      }
      return;
    }
    if (post) {
      openDetail(post, { push: false });
    } else {
      showAuthed();
      loadList(1);
      if (asking) {
        history.replaceState(null, '', '/qa/');
        openAsk();
      }
    }
  }

  function init() {
    window.App.mountChrome({ active: 'qa' });
    initReveal();

    els = {
      guest: $('#qaGuest'),
      authed: $('#qaAuthed'),
      detail: $('#qaDetail'),
      detailBody: $('#qaDetailBody'),
      list: $('#qaList'),
      count: $('#qaCount'),
      pagination: $('#qaPagination'),
      search: $('#qaSearch'),
      status: $('#qaStatus'),
      publicBox: $('#qaPublic'),
      publicList: $('#qaPublicList'),
      publicPagination: $('#qaPublicPagination'),
    };
    if (!els.guest) return;

    const ask = () => openAsk();
    ['askButton', 'askButtonTop'].forEach((id) => {
      const button = document.getElementById(id);
      if (button) button.addEventListener('click', ask);
    });

    if (!isCustomer()) {
      ['askButton', 'askButtonTop'].forEach((id) => {
        const button = document.getElementById(id);
        if (button) button.classList.add('hide');
      });
    }

    const back = $('#qaBack');
    if (back) back.addEventListener('click', goBackToList);

    const debounced = debounce(() => {
      state.q = els.search.value;
      loadList(1);
    }, 350);

    if (els.search) {
      els.search.addEventListener('input', debounced);
      els.search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
          event.preventDefault();
          state.q = els.search.value;
          loadList(1);
        }
      });
    }

    if (els.status) {
      els.status.addEventListener('change', () => {
        state.status = els.status.value;
        loadList(1);
      });
    }

    window.addEventListener('popstate', route);
    window.addEventListener('lawqik:auth', () => {
      if (!Auth.isLoggedIn()) {
        showGuest();
        loadPublicList(1);
      } else if (els.authed.classList.contains('hide')) {
        route();
      }
    });

    route();
  }

  document.addEventListener('DOMContentLoaded', init);
})();
