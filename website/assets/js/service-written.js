/* LawQik website — Written Legal Advice request page. */
(() => {
  'use strict';

  const {
    api,
    Auth,
    $,
    $$,
    esc,
    toast,
    loadCatalog,
    subcategoryOptions,
    findSubcategory,
    setBusy,
    showFormError,
    clearFormError,
    queryParam,
    loginUrl,
  } = window.App;
  const { errorText, guestFeeMarkup, totalsFromFee, feeLines } = window.ServiceKit;

  function init() {
    window.App.mountChrome({ active: 'services' });
    window.App.initReveal();

    const card = $('#writtenCard');
    if (!card) return;

    const state = { fee: null, feeError: '', catalog: null, submitting: false };

    const errorBox = $('#writtenError');
    const priceBox = $('#priceBox');
    const submitButton = $('#submitButton');
    const submitLabel = $('#submitLabel');
    const issueSelect = $('#issueSelect');
    const subjectInput = $('#subjectInput');
    const questionInput = $('#questionInput');
    const questionCount = $('#questionCount');

    function renderPrice() {
      const loggedIn = Auth.isLoggedIn();
      submitLabel.textContent = loggedIn ? 'Continue to payment' : 'Sign in to continue';
      if (state.feeError) {
        priceBox.innerHTML = loggedIn
          ? `<div class="price-line"><span>Fixed fee</span><span>Unavailable</span></div><p class="hint" style="margin:8px 0 0">${esc(state.feeError)}</p>`
          : guestFeeMarkup();
        return;
      }
      const fee = state.fee;
      if (!fee) {
        priceBox.innerHTML = `<div class="price-line"><span>Loading the fixed fee…</span><span><span class="spinner" style="width:16px;height:16px;border-width:2px"></span></span></div>`;
        return;
      }
      const t = totalsFromFee(fee, null);
      const meta = [
        fee.followup_limit ? `${fee.followup_limit} follow-up clarification${Number(fee.followup_limit) === 1 ? '' : 's'} included` : '',
        fee.response_deadline_hours ? `Advocate response within ${fee.response_deadline_hours}h` : '',
        fee.delivery_deadline_hours ? `Delivery within ${fee.delivery_deadline_hours}h` : '',
        loggedIn ? '' : 'Sign in or create a free account to continue to payment.',
      ]
        .filter(Boolean)
        .join(' · ');
      priceBox.innerHTML = feeLines(t, { note: meta });
    }

    async function loadFee() {
      try {
        const fees = await api.get('/written-advice/fees', { auth: false });
        const list = Array.isArray(fees) ? fees : [];
        state.fee = list.find((item) => item.is_active !== false) || list[0] || null;
        state.feeError = state.fee ? '' : 'No written advice fee is configured right now. Please try again later.';
      } catch (error) {
        state.feeError = errorText(error);
      }
      renderPrice();
    }

    if (questionInput && questionCount) {
      questionInput.addEventListener('input', () => {
        questionCount.textContent = String(questionInput.value.length);
      });
    }

    issueSelect.addEventListener('change', () => clearFormError(errorBox));

    submitButton.addEventListener('click', async () => {
      if (state.submitting) return;
      clearFormError(errorBox);

      if (!Auth.isLoggedIn()) {
        window.location.href = loginUrl();
        return;
      }

      const subcategoryId = issueSelect.value;
      const subject = subjectInput.value.trim();
      const question = questionInput.value.trim();
      const langInput = $('input[name="language"]:checked', card);
      const language = langInput ? langInput.value : 'en';

      if (!subcategoryId) {
        showFormError(errorBox, 'Choose the legal issue your question relates to.');
        issueSelect.focus();
        return;
      }
      if (subject.length < 3) {
        showFormError(errorBox, 'Add a short subject so the advocate knows what your question is about.');
        subjectInput.focus();
        return;
      }
      if (question.length < 20) {
        showFormError(errorBox, 'Please describe your question in a little more detail (at least 20 characters).');
        questionInput.focus();
        return;
      }

      state.submitting = true;
      setBusy(submitButton, true, '<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Creating your request…');
      try {
        const result = await api.post(
          '/written-advice/orders',
          { subcategory_id: Number(subcategoryId), subject, question, language },
          { idempotency: true },
        );
        const found = state.catalog ? findSubcategory(state.catalog.categories || state.catalog, subcategoryId) : null;
        const subtitle = [found ? found.subcategory.name : '', `Subject: ${subject}`].filter(Boolean).join(' · ');
        window.Checkout.startServiceOrder({
          title: 'Written legal advice',
          subtitle,
          orderLabel: 'written_advice',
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

    renderPrice();
    loadFee();

    loadCatalog()
      .then((catalog) => {
        state.catalog = catalog;
        const categories = catalog.categories || catalog;
        const preset = queryParam('subcategory');
        const selected = preset && findSubcategory(categories, preset) ? preset : '';
        issueSelect.innerHTML = subcategoryOptions(categories, selected);
      })
      .catch(() => {
        issueSelect.innerHTML = '<option value="">Legal issues could not be loaded</option>';
        showFormError(errorBox, 'We could not load the list of legal issues. Refresh the page to try again.');
      });
  }

  document.addEventListener('DOMContentLoaded', init);
})();
