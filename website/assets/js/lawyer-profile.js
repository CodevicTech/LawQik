/* LawQik website — advocate profile + appointment booking. */
(() => {
  'use strict';

  const {
    api,
    Auth,
    $,
    $$,
    esc,
    money,
    icon,
    toast,
    formatDate,
    timeAgo,
    queryParam,
    loginUrl,
    lawyerPhoto,
    lawyerName,
    lawyerCity,
    stars,
    loadCatalog,
    setBusy,
    showFormError,
    clearFormError,
    emptyState,
    initReveal,
  } = window.App;

  const MODES = [
    { code: 'chat', label: 'Chat', icon: 'chat' },
    { code: 'voice', label: 'Voice', icon: 'phone' },
    { code: 'video', label: 'Video', icon: 'video' },
  ];
  const DURATIONS = [
    { value: 15, sub: 'Quick question' },
    { value: 30, sub: 'Full picture' },
    { value: 45, sub: 'Complex matter' },
  ];
  const LANG_NAMES = { en: 'English', hi: 'Hindi' };

  function pad(n) {
    return String(n).padStart(2, '0');
  }

  function dateStr(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  }

  function nextWeekday() {
    const d = new Date();
    d.setHours(12, 0, 0, 0);
    d.setDate(d.getDate() + 1);
    while (d.getDay() === 0 || d.getDay() === 6) d.setDate(d.getDate() + 1);
    return d;
  }

  function slotTime(iso) {
    try {
      return new Intl.DateTimeFormat('en-IN', { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'Asia/Kolkata' }).format(new Date(iso));
    } catch {
      return String(iso || '');
    }
  }

  function errorText(error) {
    return window.Checkout ? window.Checkout.gatewayErrorMessage(error) : (error && error.message) || 'Something went wrong.';
  }

  function init() {
    window.App.mountChrome({ active: 'lawyers' });
    initReveal();

    const hero = $('#profileHero');
    if (!hero) return;

    const state = {
      id: null,
      lawyer: null,
      catalog: null,
      reviews: [],
      reviewsPage: 1,
      reviewsLast: 1,
      reviewsTotal: 0,
      reviewsLoading: false,
      mode: 'video',
      duration: 30,
      date: dateStr(nextWeekday()),
      slots: [],
      slot: '',
      slotsLoading: false,
      slotsError: '',
      slotSeq: 0,
      subcategoryId: '',
      quote: null,
      quoteError: '',
      quoteSeq: 0,
      notes: '',
      submitting: false,
      saveBusy: false,
    };

    const rawId = location.pathname.match(/^\/lawyers\/(\d+)\/$/)?.[1] || queryParam('id');
    if (!rawId || !/^\d+$/.test(String(rawId).trim())) {
      showNotFound();
      return;
    }
    state.id = Number(String(rawId).trim());

    /* ----------------------------- Not found ------------------------- */
    function showNotFound() {
      hero.classList.add('hide');
      const body = $('#profileBody');
      if (body) body.classList.add('hide');
      const nf = $('#notFoundSection');
      if (nf) {
        nf.classList.remove('hide');
        window.App.hydrateIcons(nf);
      }
      document.title = 'Advocate not found | LawQik';
    }

    /* ----------------------------- Hero ------------------------------ */
    function availableModes() {
      const lawyer = state.lawyer || {};
      const allowed = Array.isArray(lawyer.consultation_modes) && lawyer.consultation_modes.length ? lawyer.consultation_modes : MODES.map((m) => m.code);
      const list = MODES.filter((m) => allowed.includes(m.code));
      return list.length ? list : MODES.slice();
    }

    function modeLabel(code) {
      const found = MODES.find((m) => m.code === code);
      return found ? found.label : code;
    }

    function renderHero() {
      const lawyer = state.lawyer;
      const name = lawyerName(lawyer);
      const rating = Number(lawyer.average_rating || 0);
      const reviewsCount = Number(lawyer.reviews_count || lawyer.total_reviews || 0);
      const city = lawyerCity(lawyer);
      const expertise = (lawyer.expertise || []).map((item) => item.subcategory_name).filter(Boolean);
      const langs = (lawyer.languages || []).map((code) => LANG_NAMES[code] || code).filter(Boolean);

      document.title = `${name}${expertise.length ? ` — ${expertise.slice(0, 2).join(', ')}` : ''} | LawQik`;
      const crumb = $('#crumbName');
      if (crumb) crumb.textContent = name;

      const avatar = $('#heroAvatar');
      if (avatar) {
        avatar.classList.remove('skeleton');
        avatar.innerHTML = `<img data-lawyer-photo src="${esc(lawyerPhoto(lawyer))}" alt="${esc(name)}" width="132" height="132">`;
      }

      const nameEl = $('#heroName');
      if (nameEl) nameEl.textContent = name;

      const sub = $('#heroSub');
      if (sub) {
        const ratingChip =
          reviewsCount > 0
            ? `<span class="rating" style="color:var(--gold)">${icon('star-filled')} <strong style="color:#fff">${rating ? rating.toFixed(1) : '—'}</strong> (${reviewsCount} review${reviewsCount === 1 ? '' : 's'})</span>`
            : `<span>${icon('star')} No reviews yet</span>`;
        const chips = [
          ratingChip,
          `<span>${icon('briefcase')} ${Number(lawyer.experience_years || 0)} years’ experience</span>`,
          city ? `<span>${icon('map-pin')} ${esc(city)}</span>` : '',
          langs.length ? `<span>${icon('globe')} ${esc(langs.join(', '))}</span>` : '',
        ].filter(Boolean);
        sub.innerHTML = chips.join('') + (expertise.length ? `<div class="chip-row" style="margin-top:12px;flex-basis:100%">${expertise.map((tag) => `<span class="badge" style="background:rgba(255,255,255,.1);color:#e6eef8;border-color:rgba(255,255,255,.14)">${esc(tag)}</span>`).join('')}</div>` : '');
      }

      const actions = $('#heroActions');
      if (actions) {
        actions.innerHTML = `
          ${
            (lawyer.can_consult_now ?? (lawyer.is_online && lawyer.accepts_instant))
              ? `<a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/?lawyer=${encodeURIComponent(lawyer.id)}">${icon('chat')} Instant consult</a>`
              : ''
          }
          <button class="btn btn-outline-light btn-sm" type="button" id="saveBtn" aria-pressed="${lawyer.is_saved ? 'true' : 'false'}">
            ${icon('bookmark')} <span id="saveBtnLabel">${lawyer.is_saved ? 'Saved' : 'Save advocate'}</span>
          </button>`;
        const saveBtn = $('#saveBtn');
        if (saveBtn) saveBtn.addEventListener('click', toggleSave);
      }
    }

    async function toggleSave() {
      if (state.saveBusy) return;
      if (!Auth.isLoggedIn()) {
        toast('Log in to save advocates to your account.', 'info');
        setTimeout(() => {
          window.location.href = loginUrl();
        }, 700);
        return;
      }
      const lawyer = state.lawyer;
      const next = !lawyer.is_saved;
      state.saveBusy = true;
      try {
        await api.put(`/customer/saved-lawyers/${lawyer.id}`, { saved: next });
        lawyer.is_saved = next;
        const btn = $('#saveBtn');
        const label = $('#saveBtnLabel');
        if (btn) btn.setAttribute('aria-pressed', next ? 'true' : 'false');
        if (label) label.textContent = next ? 'Saved' : 'Save advocate';
        toast(next ? 'Advocate saved to your account.' : 'Removed from saved advocates.', 'success');
      } catch (error) {
        toast(error.message || 'Could not update saved advocates.', 'error');
      } finally {
        state.saveBusy = false;
      }
    }

    /* ----------------------------- About ----------------------------- */
    function renderAbout() {
      const panel = $('#aboutPanel');
      if (!panel) return;
      const lawyer = state.lawyer;
      const courts = Array.isArray(lawyer.practice_courts)
        ? lawyer.practice_courts.map((c) => (typeof c === 'string' ? c : c && (c.name || c.court || c.label) ? c.name || c.court || c.label : '')).filter(Boolean)
        : [];
      const langs = (lawyer.languages || []).map((code) => LANG_NAMES[code] || code).filter(Boolean);
      const reviewsCount = Number(lawyer.reviews_count || lawyer.total_reviews || 0);
      const facts = [
        ['District', lawyer.district_name || lawyer.court_district || '—'],
        ['State', lawyer.state_name || lawyer.practice_state?.name || '—'],
        ['Experience', `${Number(lawyer.experience_years || 0)} years`],
        ['Languages', langs.length ? langs.join(', ') : '—'],
        ['Published reviews', String(reviewsCount)],
      ];
      if (courts.length) facts.push(['Practice courts', courts.join(', ')]);
      if (lawyer.high_court) facts.push(['High court', lawyer.high_court]);

      panel.innerHTML = `
        <div class="panel-head">
          <h2>About ${esc(lawyerName(lawyer))}</h2>
          <span class="badge badge-success">${icon('shield-check')} Verified advocate</span>
        </div>
        <p style="color:var(--text-2);line-height:1.7;margin-bottom:22px">${esc(lawyer.bio || 'This advocate is verified on LawQik.')}</p>
        <div class="form-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));gap:14px 20px">
          ${facts
            .map(
              ([label, value]) => `<div>
                <div class="tiny muted" style="font-weight:700;text-transform:uppercase;letter-spacing:.06em;font-size:.68rem;margin-bottom:3px">${esc(label)}</div>
                <div style="font-weight:600;color:var(--navy);font-size:.92rem">${esc(value)}</div>
              </div>`,
            )
            .join('')}
        </div>`;
    }

    function renderExpertise() {
      const panel = $('#expertisePanel');
      if (!panel) return;
      const list = state.lawyer.expertise || [];
      if (!list.length) {
        panel.classList.add('hide');
        return;
      }
      panel.classList.remove('hide');
      panel.innerHTML = `
        <div class="panel-head"><h2>Practice areas</h2></div>
        <div class="chip-row">
          ${list
            .map(
              (item) => `<span class="badge ${item.is_primary ? 'badge-navy' : ''}" style="padding:8px 13px;font-size:.84rem">
                ${item.is_primary ? icon('star-filled') + ' ' : ''}${esc(item.subcategory_name || item.name || '')}${item.is_primary ? ' · Primary' : ''}
              </span>`,
            )
            .join('')}
        </div>`;
    }

    /* ------------------------------ Side ----------------------------- */
    function renderSide() {
      const side = $('#profileSide');
      if (!side) return;
      const lawyer = state.lawyer;
      const rating = Number(lawyer.average_rating || 0);
      const reviewsCount = Number(lawyer.reviews_count || lawyer.total_reviews || 0);
      side.innerHTML = `
        <div class="panel">
          <div class="panel-head" style="margin-bottom:12px"><h3>At a glance</h3></div>
          <div class="row-between" style="padding:10px 0;border-bottom:1px dashed var(--border)"><span class="small muted">Client rating</span>${reviewsCount > 0 && rating ? `<span class="row" style="gap:5px"><span class="stars" style="color:var(--gold);display:inline-flex">${stars(rating)}</span> <strong style="color:var(--navy)">${rating.toFixed(1)}</strong></span>` : '<strong style="color:var(--navy);font-weight:600">No reviews yet</strong>'}</div>
          <div class="row-between" style="padding:10px 0;border-bottom:1px dashed var(--border)"><span class="small muted">Published reviews</span><strong style="color:var(--navy)">${reviewsCount}</strong></div>
          <div class="row-between" style="padding:10px 0;border-bottom:1px dashed var(--border)"><span class="small muted">Experience</span><strong style="color:var(--navy)">${Number(lawyer.experience_years || 0)} years</strong></div>
          <div class="row-between" style="padding:10px 0"><span class="small muted">Profile review</span><strong style="color:var(--navy)">Verified</strong></div>
          <div class="stack mt-3" style="gap:10px">
            ${lawyer.accepts_instant ? `<a class="btn btn-gold btn-block" href="/services/instant-legal-advice/?lawyer=${encodeURIComponent(lawyer.id)}">${icon('chat')} Book instant consultation</a>` : ''}
            <button class="btn btn-navy btn-block" type="button" id="sideBookBtn">${icon('calendar')} Book an appointment</button>
            <a class="btn btn-outline btn-block" href="/lawyers/">${icon('users')} Browse all advocates</a>
          </div>
          <p class="tiny muted" style="margin:14px 0 0">Consultation fees are set from the advocate’s approved rates. Sign in to see the exact fee for your mode and session length before you pay.</p>
        </div>
        <div class="panel" style="background:linear-gradient(160deg,#0a2f5c,#011f42);border-color:rgba(255,255,255,.12);color:#c9d9ec">
          <span class="eyebrow eyebrow-light">Booking with confidence</span>
          <ul class="check-list is-light mt-2" style="gap:10px;font-size:.86rem">
            <li>${icon('shield-check')} <span>Every advocate is verified before going live</span></li>
            <li>${icon('clock')} <span>Fixed 15, 30 or 45-minute sessions — no per-minute billing</span></li>
            <li>${icon('lock')} <span>Secure payment and private notes</span></li>
            <li>${icon('receipt')} <span>Price, taxes and any coupon confirmed before you pay</span></li>
          </ul>
        </div>`;

      const sideBook = $('#sideBookBtn');
      if (sideBook) {
        sideBook.addEventListener('click', () => {
          const panel = $('#bookPanel');
          if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
      }
      window.App.hydrateIcons(side);
    }

    /* --------------------------- Booking panel ----------------------- */
    function priceMarkup() {
      if (!Auth.isLoggedIn()) {
        return `
          <div class="price-line"><span>Appointment fee</span><span>Sign in to view fee</span></div>
          <div class="price-line"><span>Taxes &amp; total</span><span>Shown after sign-in</span></div>
          <div class="price-line is-total"><span>Fixed session fee</span><strong>Sign in</strong></div>
          <p class="hint" style="margin:8px 0 0">Sign in or create a free account to see the exact fee for this advocate, mode and session length.</p>`;
      }
      if (state.quoteError) {
        return `<div class="price-line"><span>Appointment fee</span><span>Unavailable</span></div><p class="hint" style="margin:8px 0 0">${esc(state.quoteError)}</p>`;
      }
      if (!state.quote) {
        return `<div class="price-line"><span>Calculating the fee for this advocate…</span><span><span class="spinner" style="width:16px;height:16px;border-width:2px"></span></span></div>`;
      }
      const q = state.quote;
      const base = Number(q.base_minor || 0);
      const tax = Number(q.tax_minor || 0);
      const total = Number(q.total_minor || base + tax);
      const cur = q.currency || 'INR';
      const taxLabel = base > 0 && tax > 0 ? `GST (${Math.round((tax / base) * 100)}%)` : 'Taxes';
      return `
        <div class="price-line"><span>${esc(modeLabel(state.mode))} consultation · ${state.duration} minutes</span><span>${esc(money(base, cur))}</span></div>
        <div class="price-line"><span>${esc(taxLabel)}</span><span>${esc(money(tax, cur))}</span></div>
        <div class="price-line is-total"><span>Total payable</span><strong>${esc(money(total, cur))}</strong></div>
        <p class="hint" style="margin:8px 0 0">You can apply an eligible coupon on the checkout step before paying.</p>`;
    }

    function submitLabelText() {
      if (!Auth.isLoggedIn()) return 'Sign in to book this appointment';
      if (state.quote) return `Continue to payment · ${money(Number(state.quote.total_minor || 0), state.quote.currency || 'INR')}`;
      return 'Continue to payment';
    }

    function renderPriceInto() {
      const box = $('#priceBox');
      if (box) box.innerHTML = priceMarkup();
      const label = $('#apptSubmitLabel');
      if (label) label.textContent = submitLabelText();
    }

    function slotsMarkup() {
      if (state.slotsLoading) {
        return `<div class="loading-block" style="padding:16px"><span class="spinner"></span><span>Checking available slots…</span></div>`;
      }
      if (state.slotsError) {
        return `<div class="notice notice-warning" style="font-size:.85rem">${icon('alert-circle')}<span>${esc(state.slotsError)}</span></div>`;
      }
      if (!state.date) {
        return '<p class="hint" style="margin:0">Choose a date to see available appointment slots.</p>';
      }
      if (!state.slots.length) {
        return `<div class="notice" style="font-size:.85rem">${icon('calendar')}<span>No open slots on ${esc(formatDate(state.date, { short: false }))} for a ${state.duration}-minute session. Try another date or a different session length.</span></div>`;
      }
      return `<div class="slot-grid" role="listbox" aria-label="Available appointment slots">
        ${state.slots
          .map(
            (slot) => `<button type="button" class="slot-btn ${state.slot === slot.start ? 'is-active' : ''}" data-slot="${esc(slot.start)}" role="option" aria-selected="${state.slot === slot.start ? 'true' : 'false'}">${esc(slotTime(slot.start))}</button>`,
          )
          .join('')}
      </div>
      <p class="hint" style="margin:8px 0 0">Times shown in IST. ${state.slots.length} slot${state.slots.length === 1 ? '' : 's'} available on ${esc(formatDate(state.date))}.</p>`;
    }

    function renderSlotsInto() {
      const target = $('#slotWrap');
      if (!target) return;
      target.innerHTML = slotsMarkup();
      $$('[data-slot]', target).forEach((button) => {
        button.addEventListener('click', () => {
          state.slot = button.dataset.slot || '';
          clearFormError($('#apptError'));
          renderSlotsInto();
        });
      });
    }

    function bindBookingEvents() {
      const panel = $('#bookPanel');
      if (!panel) return;

      panel.addEventListener('change', (event) => {
        const mode = event.target.closest('input[name="appt_mode"]');
        if (mode) {
          state.mode = mode.value;
          state.quote = null;
          renderBookPanel();
          refreshQuote();
          return;
        }
        const dur = event.target.closest('input[name="appt_duration"]');
        if (dur) {
          state.duration = Number(dur.value);
          state.slot = '';
          state.quote = null;
          renderBookPanel();
          refreshSlots();
          refreshQuote();
          return;
        }
        const sub = event.target.closest('#apptSubcategory');
        if (sub) {
          state.subcategoryId = sub.value;
          state.quote = null;
          refreshQuote();
        }
      });

      const dateInput = $('#apptDate', panel);
      if (dateInput) {
        dateInput.addEventListener('change', () => {
          state.date = dateInput.value || '';
          state.slot = '';
          renderBookPanel();
          refreshSlots();
        });
      }

      const notes = $('#apptNotes', panel);
      if (notes) {
        notes.addEventListener('input', () => {
          state.notes = notes.value;
        });
      }

      const form = $('#apptForm', panel);
      if (form) {
        form.addEventListener('submit', (event) => {
          event.preventDefault();
          submitAppointment();
        });
      }
    }

    function renderBookPanel() {
      const panel = $('#bookPanel');
      if (!panel) return;
      const lawyer = state.lawyer;
      const name = lawyerName(lawyer);
      const modes = availableModes();
      if (!modes.some((m) => m.code === state.mode)) state.mode = modes[0].code;
      const expertise = lawyer.expertise || [];
      if (!state.subcategoryId && expertise.length) {
        const primary = expertise.find((item) => item.is_primary) || expertise[0];
        state.subcategoryId = String(primary.subcategory_id);
      }
      const minDate = dateStr(new Date());
      const selectedSlotLabel = state.slot ? slotTime(state.slot) : '';

      panel.innerHTML = `
        <div class="bc-head">
          <div>
            <h3>Book a consultation</h3>
            <p>Choose how and when you want to talk to ${esc(name)}.</p>
          </div>
          <span class="badge badge-gold">${icon('calendar')} Appointment</span>
        </div>

        ${
          lawyer.accepts_instant
            ? `<div class="notice notice-navy" style="margin-bottom:22px;align-items:center">
                ${icon('chat')}
                <span style="flex:1;min-width:0"><strong>Available for instant consultation.</strong> Need to talk sooner? Skip scheduling and get matched with ${esc(name)} right away.</span>
                <a class="btn btn-gold btn-sm" href="/services/instant-legal-advice/?lawyer=${encodeURIComponent(lawyer.id)}">Instant consult ${icon('arrow-right')}</a>
              </div>`
            : `<div class="notice" style="margin-bottom:22px;align-items:center">
                ${icon('calendar')}
                <span><strong>Scheduled appointments only.</strong> ${esc(name)} isn’t accepting instant consultations right now — pick a date and time below.</span>
              </div>`
        }

        <form id="apptForm" novalidate>
          <div class="booking-step">
            <div class="bs-label"><span class="n">1</span> How would you like to talk?</div>
            <div class="option-grid cols-3" role="radiogroup" aria-label="Consultation mode">
              ${modes
                .map(
                  (m) => `<label class="option-tile">
                    <input type="radio" name="appt_mode" value="${m.code}" ${state.mode === m.code ? 'checked' : ''}>
                    <span class="ot-top"><span class="ot-title">${icon(m.icon)} ${esc(m.label)}</span><span class="ot-check">${icon('check')}</span></span>
                  </label>`,
                )
                .join('')}
            </div>
          </div>

          <div class="booking-step">
            <div class="bs-label"><span class="n">2</span> Session length</div>
            <div class="option-grid cols-3" role="radiogroup" aria-label="Session length">
              ${DURATIONS.map(
                (d) => `<label class="option-tile">
                  <input type="radio" name="appt_duration" value="${d.value}" ${Number(state.duration) === d.value ? 'checked' : ''}>
                  <span class="ot-top"><span class="ot-title">${d.value} min</span><span class="ot-check">${icon('check')}</span></span>
                  <span class="ot-sub">${esc(d.sub)}</span>
                </label>`,
              ).join('')}
            </div>
          </div>

          <div class="booking-step">
            <div class="bs-label"><span class="n">3</span> Pick a date and time</div>
            <div class="form-grid" style="grid-template-columns:1fr;gap:12px">
              <div class="field" style="margin-bottom:0">
                <label for="apptDate">Preferred date</label>
                <input class="input" type="date" id="apptDate" min="${esc(minDate)}" value="${esc(state.date)}">
              </div>
              <div>
                <div class="field-label" style="margin-bottom:8px">Available slots${selectedSlotLabel ? ` · <span style="color:var(--success)">${esc(selectedSlotLabel)} IST selected</span>` : ''}</div>
                <div id="slotWrap">${slotsMarkup()}</div>
              </div>
            </div>
          </div>

          <div class="booking-step">
            <div class="bs-label"><span class="n">4</span> What is this about?</div>
            <div class="field">
              <label class="sr-only" for="apptSubcategory">Legal issue</label>
              <select class="select" id="apptSubcategory" aria-label="Legal issue">
                ${expertise
                  .map(
                    (item) => `<option value="${esc(String(item.subcategory_id))}" ${String(state.subcategoryId) === String(item.subcategory_id) ? 'selected' : ''}>${esc(item.subcategory_name || item.name || 'General')}${item.is_primary ? ' (Primary)' : ''}</option>`,
                  )
                  .join('')}
              </select>
              <span class="hint">Pick the practice area closest to your matter.</span>
            </div>
            <div class="field" style="margin-bottom:0">
              <label for="apptNotes">Brief the advocate <span class="muted" style="font-weight:500">(optional)</span></label>
              <textarea class="textarea" id="apptNotes" rows="3" maxlength="4000" placeholder="Share a short summary — key dates, what happened and what you want to achieve. Never share passwords, OTPs or card details.">${esc(state.notes)}</textarea>
            </div>
          </div>

          <div class="price-box" id="priceBox" aria-live="polite">${priceMarkup()}</div>

          <div class="form-error" id="apptError" role="alert"></div>

          <button class="btn btn-gold btn-lg btn-block" type="submit" id="apptSubmit">
            ${icon('lock')} <span id="apptSubmitLabel">${esc(submitLabelText())}</span>
          </button>
          <div class="secure-note">${icon('shield-check')} The slot is held for you only after payment is verified</div>
        </form>`;

      bindBookingEvents();
      renderSlotsInto();
    }

    /* ------------------------------ Slots ---------------------------- */
    async function refreshSlots() {
      const seq = ++state.slotSeq;
      state.slot = '';
      state.slots = [];
      state.slotsError = '';
      if (!state.date) {
        state.slotsLoading = false;
        renderSlotsInto();
        return;
      }
      state.slotsLoading = true;
      renderSlotsInto();
      try {
        const data = await api.get(`/lawyers/${state.id}/availability`, {
          auth: false,
          query: { date: state.date, duration_minutes: state.duration },
        });
        if (seq !== state.slotSeq) return;
        state.slots = (data && Array.isArray(data.slots) && data.slots) || [];
        state.slotsLoading = false;
        state.slotsError = '';
      } catch (error) {
        if (seq !== state.slotSeq) return;
        state.slots = [];
        state.slotsLoading = false;
        state.slotsError = error.message || 'Available slots could not be loaded. Try another date.';
      }
      renderSlotsInto();
    }

    /* ------------------------------ Quote ---------------------------- */
    async function refreshQuote() {
      const seq = ++state.quoteSeq;
      state.quote = null;
      state.quoteError = '';
      if (!Auth.isLoggedIn()) {
        renderPriceInto();
        return;
      }
      if (!state.subcategoryId) {
        state.quoteError = 'Choose the legal issue for this appointment.';
        renderPriceInto();
        return;
      }
      renderPriceInto();
      try {
        const quote = await api.post('/pricing/quote', {
          consultation_type_code: state.mode,
          subcategory_id: Number(state.subcategoryId),
          lawyer_profile_id: Number(state.id),
          duration_minutes: Number(state.duration),
        });
        if (seq !== state.quoteSeq) return;
        state.quote = quote;
        state.quoteError = '';
      } catch (error) {
        if (seq !== state.quoteSeq) return;
        state.quote = null;
        state.quoteError = error.message || 'The fee for this appointment could not be calculated.';
      }
      renderPriceInto();
    }

    /* ------------------------------ Submit --------------------------- */
    async function submitAppointment() {
      if (state.submitting) return;
      const errorBox = $('#apptError');
      clearFormError(errorBox);

      if (!Auth.isLoggedIn()) {
        window.location.href = loginUrl();
        return;
      }
      if (!state.date) {
        showFormError(errorBox, 'Choose a date for your appointment.');
        return;
      }
      if (!state.slot) {
        showFormError(errorBox, 'Pick one of the available time slots.');
        const wrap = $('#slotWrap');
        if (wrap) wrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      if (!state.subcategoryId) {
        showFormError(errorBox, 'Choose the legal issue for this appointment.');
        return;
      }

      const button = $('#apptSubmit');
      state.submitting = true;
      setBusy(button, true, '<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Reserving your slot…');
      try {
        const payload = {
          lawyer_profile_id: Number(state.id),
          consultation_type_code: state.mode,
          subcategory_id: Number(state.subcategoryId),
          scheduled_at: state.slot,
          duration_minutes: Number(state.duration),
        };
        const notes = state.notes.trim();
        if (notes) payload.notes = notes;
        const consultation = await api.post('/consultations/appointments', payload, { idempotency: true });
        if (consultation && consultation.status === 'pending_payment') {
          window.App.goToCheckout(
            window.App.consultationCheckout(
              consultation,
              'Scheduled consultation',
              [lawyerName(state.lawyer), `${modeLabel(state.mode)} · ${state.duration} minutes`, `${formatDate(state.date)} at ${slotTime(state.slot)} IST`].join(' · '),
            ),
          );
          return;
        }
        toast('Your appointment request has been created. Track it from your dashboard.', 'success');
        setTimeout(() => {
          window.location.href = '/dashboard/#consultations';
        }, 600);
      } catch (error) {
        state.submitting = false;
        setBusy(button, false);
        if (error.status === 401) {
          window.location.href = loginUrl();
          return;
        }
        showFormError(errorBox, errorText(error));
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        /* Slot may have just been taken — refresh availability. */
        if (error.code === 'SLOT_UNAVAILABLE' || error.status === 409) refreshSlots();
      }
    }

    /* ----------------------------- Reviews --------------------------- */
    function renderReviews() {
      const panel = $('#reviewsPanel');
      if (!panel) return;
      const rating = Number(state.lawyer.average_rating || 0);
      const count = Number(state.lawyer.reviews_count || state.lawyer.total_reviews || state.reviewsTotal || 0);
      let body = '';
      if (state.reviewsLoading && !state.reviews.length) {
        body = '<div class="loading-block"><span class="spinner"></span><span>Loading reviews…</span></div>';
      } else if (!state.reviews.length) {
        body = emptyState({
          iconName: 'star',
          title: 'No reviews yet',
          text: 'This advocate hasn’t received any published reviews yet. Be the first to share your experience after a consultation.',
        });
      } else {
        body = state.reviews
          .map((review) => {
            const who = review.customer && review.customer.name ? review.customer.name : 'Verified client';
            return `<div class="review-card">
              <div class="row-between" style="margin-bottom:8px;gap:10px">
                <span class="stars" aria-label="${Number(review.rating || 0)} out of 5">${stars(review.rating)}</span>
                <span class="tiny muted">${esc(timeAgo(review.created_at))}</span>
              </div>
              ${review.comment ? `<p style="margin:0 0 10px;color:var(--text);font-size:.93rem;line-height:1.6">${esc(review.comment)}</p>` : ''}
              <div class="tiny muted"><strong style="color:var(--navy-soft)">${esc(who)}</strong> · Verified consultation</div>
            </div>`;
          })
          .join('');
        if (state.reviewsPage < state.reviewsLast) {
          body += `<div class="text-center mt-3"><button class="btn btn-outline" type="button" id="moreReviews" ${state.reviewsLoading ? 'disabled' : ''}>${state.reviewsLoading ? 'Loading…' : 'Show more reviews'}</button></div>`;
        }
      }
      panel.innerHTML = `
        <div class="panel-head">
          <div>
            <h2>Client reviews</h2>
            <p class="tiny muted" style="margin:4px 0 0">${count ? `${count} published review${count === 1 ? '' : 's'}${rating ? ` · average ${rating.toFixed(1)} out of 5` : ''}` : 'Reviews come from completed consultations only'}</p>
          </div>
          ${count > 0 && rating ? `<span class="badge badge-gold">${icon('star-filled')} ${rating.toFixed(1)} / 5</span>` : ''}
        </div>
        ${body}`;
      const more = $('#moreReviews');
      if (more) {
        more.addEventListener('click', () => {
          if (state.reviewsLoading) return;
          loadReviews(state.reviewsPage + 1);
        });
      }
    }

    async function loadReviews(page = 1) {
      state.reviewsLoading = true;
      if (page === 1) {
        state.reviews = [];
        state.reviewsPage = 1;
        state.reviewsLast = 1;
      }
      renderReviews();
      try {
        const data = await api.get(`/lawyers/${state.id}/reviews`, { auth: false, query: { page } });
        const rows = (data && Array.isArray(data.data) && data.data) || [];
        state.reviews = page === 1 ? rows : state.reviews.concat(rows);
        state.reviewsPage = Number(data.current_page || page);
        state.reviewsLast = Number(data.last_page || 1);
        state.reviewsTotal = Number(data.total || state.reviews.length);
      } catch {
        if (page === 1) {
          state.reviews = [];
          state.reviewsTotal = 0;
        }
      }
      state.reviewsLoading = false;
      renderReviews();
    }

    /* ------------------------------ Boot ----------------------------- */
    async function loadLawyer() {
      try {
        const lawyer = await api.get(`/lawyers/${state.id}`, { auth: Auth.isLoggedIn() });
        if (!lawyer || !lawyer.id) throw new Error('not-found');
        state.lawyer = lawyer;
      } catch {
        showNotFound();
        return;
      }

      renderHero();
      renderSide();
      renderBookPanel();
      renderAbout();
      renderExpertise();
      loadReviews(1);

      refreshSlots();
      refreshQuote();
    }

    loadLawyer();
  }

  document.addEventListener('DOMContentLoaded', init);
})();
