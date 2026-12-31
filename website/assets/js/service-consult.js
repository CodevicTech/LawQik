/* LawQik website — Instant Legal Advice booking page. */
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
    loadCatalog,
    subcategoryOptions,
    findSubcategory,
    setBusy,
    showFormError,
    clearFormError,
    queryParam,
    loginUrl,
    lawyerName,
    lawyerPhoto,
    lawyerCity,
  } = window.App;

  const TYPE_ORDER = ['chat', 'voice', 'video'];
  const TYPE_ICON = { chat: 'chat', voice: 'phone', video: 'video' };
  const DURATIONS = [
    { value: 15, title: '15 min', sub: 'A quick, pointed question' },
    { value: 30, title: '30 min', sub: 'Time to explain the full picture' },
    { value: 45, title: '45 min', sub: 'Complex matters and documents' },
  ];
  const TYPE_COPY = {
    chat: { blurb: 'Text conversation with your advocate, inside LawQik.', points: ['Ask a focused question and get a written reply', 'Easy to share dates, names and document details', 'Come back to the conversation in your dashboard'] },
    voice: { blurb: 'A direct audio call with your advocate.', points: ['Talk through the facts at your own pace', 'Good when the matter is easier to explain aloud', 'Fixed session length — no per-minute surprises'] },
    video: { blurb: 'Face-to-face video consultation with your advocate.', points: ['Share documents on screen during the call', 'Best for detailed, high-stakes matters', 'Fixed session length — no per-minute surprises'] },
  };

  function init() {
    window.App.mountChrome({ active: 'services' });
    window.App.initReveal();

    const card = $('#bookingCard');
    if (!card) return;

    const state = {
      packages: [],
      loadingPackages: true,
      catalog: null,
      typeCode: ['chat', 'voice', 'video'].includes(queryParam('type')) ? queryParam('type') : 'chat',
      duration: 15,
      subcategoryId: queryParam('subcategory') || '',
      preferredLawyer: null,
      quote: null,
      quoteError: '',
      quoteSeq: 0,
      submitting: false,
    };

    const errorBox = $('#bookingError');
    const typeTiles = $('#typeTiles');
    const durationTiles = $('#durationTiles');
    const issueSelect = $('#issueSelect');
    const priceBox = $('#priceBox');
    const bookButton = $('#bookButton');
    const bookLabel = $('#bookButtonLabel');
    const notesInput = $('#notesInput');
    const preferredBox = $('#preferredBox');
    const modePricing = $('#modePricing');

    const errorText = (error) => window.Checkout.gatewayErrorMessage(error);

    function typeName(code) {
      const pkg = state.packages.find((item) => item.type_code === code);
      return pkg ? pkg.type_name : code.charAt(0).toUpperCase() + code.slice(1);
    }

    function priceFor(code, duration) {
      const pkg = state.packages.find((item) => item.type_code === code && Number(item.duration_minutes) === Number(duration));
      return pkg ? Number(pkg.price_minor) : null;
    }

    function currency() {
      const pkg = state.packages[0];
      return pkg ? pkg.currency || 'INR' : 'INR';
    }

    /* ----------------------------- Tiles ----------------------------- */
    function renderTypeTiles() {
      if (!typeTiles) return;
      if (state.loadingPackages) {
        typeTiles.innerHTML = '<p role="status" style="grid-column:1/-1">Loading consultation prices…</p>';
        return;
      }
      if (!state.packages.length) {
        typeTiles.innerHTML = `<div class="notice notice-warning" style="grid-column:1/-1">${icon('alert-circle')}<span>Consultation packages could not be loaded. Please refresh the page.</span></div>`;
        return;
      }
      typeTiles.innerHTML = TYPE_ORDER.map((code) => {
        const price = priceFor(code, state.duration);
        return `<label class="option-tile">
          <input type="radio" name="consult_type" value="${code}" ${state.typeCode === code ? 'checked' : ''}>
          <span class="ot-top">
            <span class="ot-title">${icon(TYPE_ICON[code])} ${esc(typeName(code))}</span>
            <span class="ot-check">${icon('check')}</span>
          </span>
          <span class="ot-sub">${state.duration} minutes${price !== null ? ` · <strong style="color:var(--navy)">${esc(money(price, currency()))}</strong>` : ''}</span>
        </label>`;
      }).join('');
    }

    function renderDurationTiles() {
      if (!durationTiles) return;
      durationTiles.innerHTML = DURATIONS.map(
        (item) => `<label class="option-tile">
          <input type="radio" name="consult_duration" value="${item.value}" ${state.duration === item.value ? 'checked' : ''}>
          <span class="ot-top">
            <span class="ot-title">${item.title}</span>
            <span class="ot-check">${icon('check')}</span>
          </span>
          <span class="ot-sub">${item.sub}</span>
        </label>`,
      ).join('');
    }

    /* -------------------------- Preferred lawyer --------------------- */
    function renderPreferred() {
      if (!preferredBox) return;
      const lawyer = state.preferredLawyer;
      if (!lawyer) {
        preferredBox.innerHTML = '';
        return;
      }
      const expertise = (lawyer.expertise || []).map((item) => item.subcategory_name).filter(Boolean).slice(0, 2).join(', ');
      preferredBox.innerHTML = `<div class="notice notice-navy" style="margin-bottom:20px;align-items:center">
        <img src="${esc(lawyerPhoto(lawyer))}" alt="" width="46" height="46" style="width:46px;height:46px;border-radius:50%;object-fit:cover;flex:none;border:2px solid #fff">
        <span style="flex:1;min-width:0">
          <strong>Requesting ${esc(lawyerName(lawyer))}</strong>
          <span style="display:block;font-size:0.82rem;opacity:.85">${esc([expertise, lawyerCity(lawyer)].filter(Boolean).join(' · ') || 'Verified advocate')} — your request will be offered to this advocate first.</span>
        </span>
        <button class="btn btn-outline btn-sm" type="button" id="removePreferred">Remove</button>
      </div>`;
      const remove = $('#removePreferred');
      if (remove) {
        remove.addEventListener('click', () => {
          state.preferredLawyer = null;
          renderPreferred();
          refreshQuote();
        });
      }
    }

    async function loadPreferredLawyer() {
      const id = queryParam('lawyer');
      if (!id) return;
      try {
        const lawyer = await api.get(`/lawyers/${encodeURIComponent(id)}`, { auth: Auth.isLoggedIn() });
        if (lawyer && lawyer.id) {
          state.preferredLawyer = lawyer;
          renderPreferred();
          refreshQuote();
        }
      } catch {
        /* Unknown or unavailable advocate — fall back to instant matching. */
      }
    }

    /* ------------------------------ Quote ---------------------------- */
    function renderPrice() {
      if (!priceBox) return;
      const pkgPrice = priceFor(state.typeCode, state.duration);
      const cur = currency();
      const loggedIn = Auth.isLoggedIn();

      if (!loggedIn) {
        const priceLabel = pkgPrice !== null ? esc(money(pkgPrice, cur)) : (state.loadingPackages ? 'Loading price…' : 'Price unavailable');
        const totalLabel = pkgPrice !== null ? `${esc(money(pkgPrice, cur))} + GST` : (state.loadingPackages ? 'Loading price…' : 'Price unavailable');
        priceBox.innerHTML = `
          <div class="price-line"><span>${esc(typeName(state.typeCode))} &middot; ${state.duration} minutes</span><span>${priceLabel}</span></div>
          <div class="price-line"><span>GST</span><span>Shown before payment</span></div>
          <div class="price-line is-total"><span>Estimated price</span><strong>${totalLabel}</strong></div>
          <p class="hint" style="margin:8px 0 0">Sign in or create a free account to see the exact fee, GST and any eligible coupon before you pay.</p>`;
        return;
      }

      if (!state.subcategoryId) {
        priceBox.innerHTML = `
          <div class="price-line"><span>${esc(typeName(state.typeCode))} · ${state.duration} minutes</span><span>${pkgPrice !== null ? esc(money(pkgPrice, cur)) : '—'}</span></div>
          <div class="price-line"><span>GST &amp; total</span><span>Select your legal issue</span></div>
          <p class="hint" style="margin:8px 0 0">Pick the legal issue above and the exact fee, including taxes, will appear here.</p>`;
        return;
      }

      if (state.quoteError) {
        priceBox.innerHTML = `<div class="price-line"><span>Exact fee</span><span>Unavailable</span></div><p class="hint" style="margin:8px 0 0">${esc(state.quoteError)}</p>`;
        return;
      }

      if (!state.quote) {
        priceBox.innerHTML = `<div class="price-line"><span>Calculating your fee…</span><span><span class="spinner" style="width:16px;height:16px;border-width:2px"></span></span></div>`;
        return;
      }

      const q = state.quote;
      const base = Number(q.base_minor || 0);
      const tax = Number(q.tax_minor || 0);
      const total = Number(q.total_minor || base + tax);
      const taxLabel = base > 0 && tax > 0 ? `GST (${Math.round((tax / base) * 100)}%)` : 'Taxes';
      priceBox.innerHTML = `
        <div class="price-line"><span>${esc(typeName(state.typeCode))} · ${state.duration} minutes</span><span>${esc(money(base, q.currency || cur))}</span></div>
        <div class="price-line"><span>${taxLabel}</span><span>${esc(money(tax, q.currency || cur))}</span></div>
        <div class="price-line is-total"><span>Total payable</span><strong>${esc(money(total, q.currency || cur))}</strong></div>
        <p class="hint" style="margin:8px 0 0">Coupons can be applied on the next step before you pay.</p>`;
    }

    async function refreshQuote() {
      state.quote = null;
      state.quoteError = '';
      if (!Auth.isLoggedIn() || !state.subcategoryId) {
        renderPrice();
        return;
      }
      const seq = ++state.quoteSeq;
      renderPrice();
      try {
        const payload = {
          consultation_type_code: state.typeCode,
          subcategory_id: Number(state.subcategoryId),
          duration_minutes: state.duration,
        };
        if (state.preferredLawyer) payload.lawyer_profile_id = Number(state.preferredLawyer.id);
        else payload.instant = true;
        const quote = await api.post('/pricing/quote', payload);
        if (seq !== state.quoteSeq) return;
        state.quote = quote;
        state.quoteError = '';
      } catch (error) {
        if (seq !== state.quoteSeq) return;
        state.quote = null;
        state.quoteError = error.message || 'The exact fee could not be calculated for this selection.';
      }
      renderPrice();
    }

    /* --------------------------- Pricing cards ----------------------- */
    function renderModePricing() {
      if (!modePricing) return;
      if (!state.packages.length) {
        modePricing.innerHTML = `<div class="notice notice-warning" style="grid-column:1/-1">${icon('alert-circle')}<span>Live pricing is unavailable right now. Please try again shortly.</span></div>`;
        return;
      }
      const cur = currency();
      modePricing.innerHTML = TYPE_ORDER.map((code, index) => {
        const copy = TYPE_COPY[code];
        const price15 = priceFor(code, 15);
        const price30 = priceFor(code, 30);
        const price45 = priceFor(code, 45);
        const featured = code === 'video';
        return `<article class="pkg-card ${featured ? 'is-featured' : ''} reveal">
          ${featured ? '<span class="pkg-ribbon">Most complete</span>' : ''}
          <div class="row-between">
            <h3>${esc(typeName(code))}</h3>
            <span style="width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:var(--navy-100);color:var(--navy-soft);flex:none">${icon(TYPE_ICON[code])}</span>
          </div>
          <p class="small muted" style="margin:0">${esc(copy.blurb)}</p>
          <div class="pkg-price">${price15 !== null ? esc(money(price15, cur)) : '—'} <small>/ 15 min</small></div>
          <p class="pkg-note">Service fee before GST · GST added at checkout</p>
          <ul>
            ${copy.points.map((point) => `<li>${icon('check')} <span>${esc(point)}</span></li>`).join('')}
            ${price30 !== null ? `<li>${icon('clock')} <span><strong>30 minutes</strong> — ${esc(money(price30, cur))}</span></li>` : ''}
            ${price45 !== null ? `<li>${icon('clock')} <span><strong>45 minutes</strong> — ${esc(money(price45, cur))}</span></li>` : ''}
          </ul>
          <button class="btn ${featured ? 'btn-gold' : 'btn-navy'} btn-block" type="button" data-pick-type="${code}">Choose ${esc(typeName(code).toLowerCase())}</button>
        </article>`;
      }).join('');
      $$('[data-pick-type]', modePricing).forEach((button) => {
        button.addEventListener('click', () => {
          state.typeCode = button.dataset.pickType;
          renderTypeTiles();
          renderPrice();
          refreshQuote();
          const target = $('#book');
          if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
      });
      window.App.initReveal();
    }

    /* ----------------------------- Events ---------------------------- */
    typeTiles.addEventListener('change', (event) => {
      const input = event.target.closest('input[name="consult_type"]');
      if (!input) return;
      state.typeCode = input.value;
      renderTypeTiles();
      renderPrice();
      refreshQuote();
    });

    durationTiles.addEventListener('change', (event) => {
      const input = event.target.closest('input[name="consult_duration"]');
      if (!input) return;
      state.duration = Number(input.value);
      renderTypeTiles();
      renderPrice();
      refreshQuote();
    });

    issueSelect.addEventListener('change', () => {
      state.subcategoryId = issueSelect.value;
      clearFormError(errorBox);
      refreshQuote();
    });

    bookButton.addEventListener('click', async () => {
      if (state.submitting) return;
      clearFormError(errorBox);

      if (!Auth.isLoggedIn()) {
        window.location.href = loginUrl();
        return;
      }
      if (!state.subcategoryId) {
        showFormError(errorBox, 'Choose the legal issue this consultation is about.');
        issueSelect.focus();
        return;
      }
      if (state.preferredLawyer && !(state.preferredLawyer.can_consult_now ?? (state.preferredLawyer.is_online && state.preferredLawyer.accepts_instant))) {
        showFormError(errorBox, 'This lawyer is unavailable for instant consultations. Open their profile to schedule an appointment.');
        return;
      }

      state.submitting = true;
      setBusy(bookButton, true, `<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Creating your request…`);
      try {
        const payload = {
          consultation_type_code: state.typeCode,
          subcategory_id: Number(state.subcategoryId),
          duration_minutes: state.duration,
        };
        const notes = notesInput ? notesInput.value.trim() : '';
        if (notes) payload.notes = notes;
        if (state.preferredLawyer) payload.preferred_lawyer_profile_id = Number(state.preferredLawyer.id);

        const consultation = await api.post('/consultations/instant', payload, { idempotency: true });
        if (consultation && consultation.status === 'pending_payment') {
          const title = `Instant ${typeName(state.typeCode).toLowerCase()} consultation`;
          window.App.goToCheckout(window.App.consultationCheckout(consultation, title));
          return;
        }
        toast('Your request has been created. Track it from your dashboard.', 'success');
        setTimeout(() => {
          window.location.href = '/dashboard/#consultations';
        }, 600);
      } catch (error) {
        state.submitting = false;
        setBusy(bookButton, false);
        if (error.status === 401) {
          window.location.href = loginUrl();
          return;
        }
        showFormError(errorBox, errorText(error));
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });

    /* ------------------------------ Boot ----------------------------- */
    renderDurationTiles();
    renderTypeTiles();
    renderPrice();

    Promise.all([
      window.App.consultationPackages().catch(() => null),
      loadCatalog().catch(() => null),
    ]).then(([packages, catalog]) => {
      state.loadingPackages = false;
      state.packages = Array.isArray(packages) ? packages : [];
      state.catalog = catalog;
      renderTypeTiles();
      renderModePricing();
      renderPrice();

      if (catalog) {
        const known = state.subcategoryId && findSubcategory(catalog.categories || catalog, state.subcategoryId);
        if (!known) state.subcategoryId = '';
        issueSelect.innerHTML = subcategoryOptions(catalog.categories || catalog, state.subcategoryId);
        issueSelect.disabled = false;
      } else {
        issueSelect.innerHTML = '<option value="">Legal issues could not be loaded</option>';
        showFormError(errorBox, 'We could not load the list of legal issues. Refresh the page to try again.');
      }

      loadPreferredLawyer();
      refreshQuote();
    });
  }

  document.addEventListener('DOMContentLoaded', init);
})();
