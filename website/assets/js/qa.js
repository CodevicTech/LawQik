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
    setBusy,
    showFormError,
    clearFormError,
    emptyState,
    initReveal,
    mediaUrl,
  } = window.App;

  const CATEGORIES = ['Civil', 'Bail', 'Family Matter', 'Criminal', 'Property', 'Consumer', 'Employment', 'Taxation', 'Other'];
  const CACHE_KEY = 'lawqik.qa.posts.v1';
  const POST_SCAN_LIMIT = 10;

  const state = {
    page: 1,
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
  function byline(post) {
    return [post.public_name || 'Anonymous', post.public_state].filter(Boolean).map(esc).join(' · ');
  }

  function questionCard(post, member) {
    const id = encodeURIComponent(post.id);
    const count = Number(post.response_count || 0);
    const link = member ? `href="/qa/?post=${id}" data-post="${esc(post.id)}"` : `href="/qa/${id}/"`;
    return `<article class="qa-card qa-thread">
      <div class="qa-card-top">
        <span class="qa-ribbon">${esc(post.category || 'Other')}</span>
        <span class="small muted">${esc(timeAgo(post.created_at))}</span>
      </div>
      <h3><a href="/qa/${id}/">${esc(post.title)}</a></h3>
      <div class="qa-meta"><span>${icon('user')} Asked by ${byline(post)}</span></div>
      <p class="qa-body">${esc(excerpt(post.body, 320))}</p>
      ${count ? `<div class="qa-preview">
        <strong>${icon('user-check')} Answered by ${esc(post.answer_author || 'a lawyer')}</strong>
        ${post.answer_body ? `<p>${esc(excerpt(post.answer_body, 380))}</p>` : ''}
      </div>` : '<p class="small muted">Waiting for a lawyer to answer</p>'}
      <div class="qa-thread-footer">
        <span>${icon('message-circle')} ${count} ${count === 1 ? 'reply' : 'replies'}</span>
        <a class="link-arrow" ${link}>${count ? 'Read full discussion' : 'View question'} ${icon('arrow-right')}</a>
      </div>
    </article>`;
  }

  function listQuery(page, prefix) {
    const query = { page };
    for (const [field, key] of Object.entries({ Search: 'q', Sort: 'sort', Status: 'status', Category: 'category' })) {
      const value = $('#' + prefix + field).value.trim();
      if (value) query[key] = value;
    }
    return query;
  }

  function renderPublicList(payload) {
    const rows = (payload && Array.isArray(payload.data) && payload.data) || [];
    const currentPage = Number((payload && payload.current_page) || publicState.page || 1);
    const hasNext = Boolean(payload && payload.next_page_url);
    publicState.page = currentPage;

    if (!rows.length) {
      els.publicList.innerHTML = `<div class="notice" style="grid-column:1/-1">
        ${icon('message-circle')}
        <span>No questions found. Try another search or <a href="/ask-a-free-question/"><strong>ask a question</strong></a>.</span>
      </div>`;
      els.publicPagination.innerHTML = '';
      return;
    }

    els.publicList.innerHTML = rows.map(post => questionCard(post, false)).join('');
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
      const payload = await api.get('/community/public-posts', { auth: false, query: listQuery(page, 'public') });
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
          <span>${icon('user')} Asked by ${byline(post)}</span>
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

    const filtersOn = Boolean(els.search.value || els.status.value || $('#qaCategory').value);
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
      els.list.innerHTML = rows.map(post => questionCard(post, true)).join('');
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
    const query = { section: 'advice', ...listQuery(page, 'qa') };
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
          <span>${icon('user')} ${byline(post)}</span>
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
    location.assign('/ask-a-free-question/');
  }

  async function loadQuestionGuide() {
    const [guide, directory] = await Promise.allSettled([
      api.get('/community/question-guide', { auth: false }),
      api.get('/lawyers/search', { auth: false, query: { per_page: 10, sort: 'rating' } }),
    ]);
    $('#askEmailInfo').textContent = guide.value?.email_enabled
      ? 'We also email each answer to your verified address when email notifications are enabled.'
      : 'Email delivery is currently unavailable. Check the discussion for replies.';
    const samples = guide.value?.sample_lawyers || [];
    const lawyers = directory.value?.data || [];
    if (!samples.length && !lawyers.length) return;
    const track = $('#askLawyerTrack');
    const previous = $('#lawyerPrev');
    const next = $('#lawyerNext');
    $('#askSampleNote').hidden = !samples.length;
    track.innerHTML = lawyers.map(item => window.App.lawyerCard(item, { showSave: false })).join('') +
      samples.map(item => `<article class="sample-profile">
        <div><span class="sample-initials" aria-hidden="true">${esc(initials(item.name))}</span><span class="sample-tag">Sample</span></div>
        <h3>${esc(item.name)}</h3><p>${esc(item.practice)}</p><span class="muted">${esc(item.city)}</span>
      </article>`).join('');
    $('#askLawyers').hidden = false;
    const update = () => {
      previous.disabled = track.scrollLeft < 2;
      next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
    };
    const move = direction => {
      const step = track.children[1]?.offsetLeft - track.children[0].offsetLeft || track.clientWidth;
      track.scrollBy({ left: direction * step, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
    };
    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    track.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  }

  function initQuestionForm(form) {
    loadQuestionGuide();
    const submit = $('#qaAskSubmit');
    const error = $('#qaAskError');
    const subject = $('#qaAskTitle');
    const region = $('#qaRegion');
    const updateCount = () => { $('#subjectCount').textContent = subject.value.length + ' / 70'; };
    subject.addEventListener('input', updateCount);
    updateCount();
    CATEGORIES.forEach(name => $('#qaAskCategory').add(new Option(name, name)));
    function showAccount() {
      const signedIn = Auth.isLoggedIn();
      $('#askAccount').hidden = signedIn;
      $('#askReady').hidden = !signedIn;
      $('#askIdentity').textContent = signedIn && isCustomer()
        ? 'Signed in as ' + (user().name || 'a LawQik customer') + '. Only your chosen nickname and state appear with your question.'
        : 'Please sign in with a customer account to publish a question.';
      submit.disabled = !signedIn || !isCustomer() || submit.classList.contains('is-loading');
      if (signedIn) {
        $('#loginForm').reset();
        $('#registerForm').reset();
      }
    }
    $('#switchAccount').addEventListener('click', () => {
      const create = $('#registerForm').hidden;
      $('#registerForm').hidden = !create;
      $('#loginForm').hidden = create;
      $('#switchAccount').textContent = create ? 'Already registered? Sign in' : 'New to LawQik? Create a free account';
      $(create ? '#name' : '#identifier').focus();
    });
    window.addEventListener('lawqik:auth', () => {
      showAccount();
      if (Auth.isLoggedIn()) {
        $('#askReady').focus();
        toast('Review your question before publishing.', 'success');
      }
    });
    showAccount();

    form.addEventListener('submit', async event => {
      event.preventDefault();
      if (submit.disabled || !Auth.isLoggedIn() || !isCustomer()) return;
      clearFormError(error);
      const title = subject.value.trim();
      const body = $('#qaAskBody').value.trim();
      if (title.length < 10 || body.length < 20) {
        showFormError(error, 'Use at least 10 characters for the subject and 20 for the question.');
        (title.length < 10 ? subject : $('#qaAskBody')).focus();
        return;
      }
      const question = { title, body, category: $('#qaAskCategory').value,
        public_name: $('#qaAlias').value.trim(), public_state: region.value };
      setBusy(submit, true, 'Posting…');
      try {
        const result = await api.post('/community/questions', question, { idempotency: true });
        if (result?.id) cachePost({ ...question, id: result.id, response_count: 0, created_at: new Date().toISOString() });
        form.reset();
        location.replace(result?.id ? '/qa/?post=' + encodeURIComponent(result.id) : '/qa/');
      } catch (err) {
        setBusy(submit, false);
        if (err.status === 401) Auth.clear();
        showFormError(error, err.status === 401 ? 'Sign in again to publish. Your question is still here.' : err.message || 'Please try again.');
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
    if (asking) {
      window.location.replace('/ask-a-free-question/');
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
    }
  }

  function init() {
    const askForm = $('#qaAskForm');
    window.App.mountChrome({ active: askForm ? 'ask' : 'qa' });
    if (askForm) return initQuestionForm(askForm);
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

    for (const [prefix, load] of [['qa', loadList], ['public', loadPublicList]]) {
      const category = $('#' + prefix + 'Category');
      CATEGORIES.forEach(name => category.add(new Option(name, name)));
      $('#' + prefix + 'Search').addEventListener('input', debounce(() => load(1), 350));
      for (const field of ['Category', 'Status', 'Sort']) {
        $('#' + prefix + field).addEventListener('change', () => load(1));
      }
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
