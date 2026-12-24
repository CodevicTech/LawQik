/* LawQik website — Legal Drafting request page. */
(() => {
  'use strict';

  const {
    api,
    Auth,
    $,
    esc,
    money,
    icon,
    setBusy,
    showFormError,
    clearFormError,
    loginUrl,
  } = window.App;
  const { errorText, guestFeeMarkup, totalsFromFee, feeLines, createCoupon } = window.ServiceKit;

  const TYPE_LABELS = {
    rental_agreement: 'Rental Agreement',
    employment_agreement: 'Employment Agreement',
    service_agreement: 'Service Agreement',
    legal_notice: 'Legal Notice',
    affidavit: 'Affidavit',
    power_of_attorney: 'Power of Attorney',
    will: 'Will',
    petition: 'Petition',
  };

  function init() {
    window.App.mountChrome({ active: 'services' });
    window.App.initReveal();

    const card = $('#draftingCard');
    if (!card) return;

    const state = { types: Object.keys(TYPE_LABELS), fee: null, feeError: '', language: 'en', submitting: false };

    const errorBox = $('#draftingError');
    const priceBox = $('#priceBox');
    const submitButton = $('#submitButton');
    const submitLabel = $('#submitLabel');
    const typeSelect = $('#draftType');
    const couponBox = $('#couponBox');

    const coupon = createCoupon({
      service: 'drafting',
      amountMinor: () => (state.fee ? Number(state.fee.amount_minor || 0) : 0),
      onChange: () => renderPrice(),
    });

    function renderTypes() {
      const previous = typeSelect.value;
      const placeholder = '<option value="">Select a document type</option>';
      typeSelect.innerHTML =
        placeholder +
        state.types
          .map((code) => `<option value="${esc(code)}" ${previous === code ? 'selected' : ''}>${esc(TYPE_LABELS[code] || code)}</option>`)
          .join('');
    }

    function renderPrice() {
      const loggedIn = Auth.isLoggedIn();
      submitLabel.textContent = loggedIn ? 'Continue to payment' : 'Sign in to continue';
      if (state.feeError) {
        priceBox.innerHTML = loggedIn
          ? `<div class="price-line"><span>Fixed fee</span><span>Unavailable</span></div><p class="hint" style="margin:8px 0 0">${esc(state.feeError)}</p>`
          : guestFeeMarkup();
        return;
      }
      if (!state.fee) {
        priceBox.innerHTML = `<div class="price-line"><span>Loading the fixed fee…</span><span><span class="spinner" style="width:16px;height:16px;border-width:2px"></span></span></div>`;
        return;
      }
      const fee = state.fee;
      const t = totalsFromFee(fee, loggedIn ? coupon.preview() : null);
      const meta = [
        fee.followup_limit ? `${fee.followup_limit} follow-up clarification${Number(fee.followup_limit) === 1 ? '' : 's'} included` : '',
        fee.delivery_deadline_hours ? `Delivery within ${fee.delivery_deadline_hours}h` : '',
        loggedIn ? '' : 'Sign in or create a free account to continue to payment.',
      ]
        .filter(Boolean)
        .join(' · ');
      priceBox.innerHTML = feeLines(t, { note: meta });
    }

    function renderCoupon() {
      if (!couponBox) return;
      if (!Auth.isLoggedIn()) {
        couponBox.innerHTML = '';
        return;
      }
      couponBox.innerHTML = coupon.markup();
      coupon.bind(couponBox);
    }

    typeSelect.addEventListener('change', () => clearFormError(errorBox));

    card.addEventListener('change', (event) => {
      const lang = event.target.closest('input[name="language"]');
      if (lang) state.language = lang.value;
    });

    submitButton.addEventListener('click', async () => {
      if (state.submitting) return;
      clearFormError(errorBox);

      if (!Auth.isLoggedIn()) {
        window.location.href = loginUrl();
        return;
      }
      const draftType = typeSelect.value;
      if (!draftType) {
        showFormError(errorBox, 'Choose the type of document you need drafted.');
        typeSelect.focus();
        return;
      }
      if (!state.fee) {
        showFormError(errorBox, 'The drafting fee could not be loaded. Refresh the page to try again.');
        return;
      }

      const inputs = [];
      const push = (label, value) => {
        const text = value.trim();
        if (text) inputs.push(`${label}: ${text}`);
      };
      push('Parties involved', $('#partiesInput').value);
      push('Key terms, dates and amounts', $('#termsInput').value);
      push('Additional notes', $('#notesInput').value);

      state.submitting = true;
      setBusy(submitButton, true, '<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Creating your request…');
      try {
        const payload = { draft_type: draftType, language: state.language };
        if (inputs.length) payload.inputs = inputs;
        const code = coupon.code();
        if (code) payload.coupon_code = code;
        const result = await api.post('/drafting/orders', payload, { idempotency: true });
        window.Checkout.startServiceOrder({
          title: `Legal drafting — ${TYPE_LABELS[draftType] || draftType}`,
          subtitle: [state.language === 'hi' ? 'Hindi' : 'English', 'Advocate-approved before delivery'].join(' · '),
          orderLabel: 'drafting',
          result,
        });
      } catch (error) {
        state.submitting = false;
        setBusy(submitButton, false);
        if (error.status === 401) {
          window.location.href = loginUrl();
          return;
        }
        showFormError(errorBox, errorText(error));
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });

    renderTypes();
    renderPrice();
    renderCoupon();

    api
      .get('/drafting/types', { auth: false })
      .then((data) => {
        if (data && Array.isArray(data.types) && data.types.length) state.types = data.types;
        state.fee = data && data.fee ? data.fee : null;
        state.feeError = state.fee ? '' : 'Drafting fees are not configured right now. Please try again later.';
        renderTypes();
      })
      .catch((error) => {
        state.feeError = errorText(error);
      })
      .finally(() => renderPrice());
  }

  document.addEventListener('DOMContentLoaded', init);
})();
