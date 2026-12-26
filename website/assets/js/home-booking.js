/* The home form collects booking and account details. Checkout owns payments. */
(() => {
  'use strict';

  const {
    $, $$, api, Auth, money, loadCatalog, subcategoryOptions, uuid,
    showFormError, clearFormError, errorText, setBusy, consultationCheckout, goToCheckout,
  } = window.App;
  const draftKey = 'lawqik.home_booking';
  const returnPath = '/?booking=account#instant-booking';
  const modes = new Map([['chat', 'Chat'], ['voice', 'Voice call'], ['video', 'Video call']]);
  const durations = [15, 30, 45];

  function readDraft() {
    try {
      const value = JSON.parse(sessionStorage.getItem(draftKey));
      return value && Date.now() - value.savedAt < 30 * 60 * 1000 ? value : null;
    } catch {
      return null;
    }
  }

  function saveDraft(value) {
    try {
      if (value) sessionStorage.setItem(draftKey, JSON.stringify({ ...value, savedAt: Date.now() }));
      else sessionStorage.removeItem(draftKey);
    } catch {
      // The inline account form still works when session storage is unavailable.
    }
  }

  function indianMobile(value) {
    const number = String(value || '').replace(/[\s()-]/g, '');
    const match = number.match(/^(?:\+?91)?([6-9]\d{9})$/);
    return match ? '+91' + match[1] : '';
  }

  function init() {
    const root = $('#instant-booking');
    if (!root) return;
    const detailsForm = $('#homeBookingDetails', root);
    const account = $('#homeBookingAccount', root);
    const signupForm = $('#homeBookingSignup', root);
    const checkoutForm = $('#homeBookingCheckout', root);
    const issue = detailsForm.elements.namedItem('issue');
    const mode = detailsForm.elements.namedItem('mode');
    const duration = detailsForm.elements.namedItem('duration');
    const fee = $('#homeBookingFee', root);
    const errorBox = $('#homeBookingError', root);
    const retry = $('#homeBookingRetry', root);
    const edit = $('#homeBookingEdit', root);
    const phoneField = checkoutForm.elements.namedItem('phone');
    const phoneGroup = $('#homeBookingExistingPhone', root);
    const accountTitle = $('#homeBookingAccountTitle', root);
    const summary = $('#homeBookingSummary', root);
    const continueButton = $('button[type="submit"]', detailsForm);
    let draft = readDraft();
    let packages = [];
    let sending = false;

    function selection() {
      return { subcategory_id: Number(issue.value), consultation_type_code: mode.value, duration_minutes: Number(duration.value) };
    }

    function selectedPackage() {
      return packages.find(row => row.type_code === mode.value && Number(row.duration_minutes) === Number(duration.value));
    }

    function renderFee() {
      const row = selectedPackage();
      fee.textContent = row
        ? `Published fee ${money(row.price_minor, row.currency)} before GST. Final total at checkout.`
        : 'Fees are unavailable for this selection.';
    }

    function renderDurations(preferred) {
      duration.replaceChildren(...durations.filter(length => packages.some(row =>
        row.type_code === mode.value && Number(row.duration_minutes) === length))
        .map(length => new Option(`${length} minutes`, String(length))));
      if ([...duration.options].some(option => option.value === String(preferred))) duration.value = String(preferred);
      renderFee();
    }

    function syncAccount(user = Auth.user) {
      const signedIn = Auth.isLoggedIn();
      signupForm.hidden = signedIn;
      checkoutForm.hidden = !signedIn;
      accountTitle.textContent = signedIn ? 'Your account' : 'Create your account';
      phoneGroup.hidden = !signedIn || Boolean(indianMobile(user?.phone_e164));
    }

    function showStep(step, focus = true) {
      const accountStep = step === 'account';
      detailsForm.hidden = accountStep;
      account.hidden = !accountStep;
      $$('[data-booking-step]', root).forEach(item => {
        if (item.dataset.bookingStep === step) item.setAttribute('aria-current', 'step');
        else item.removeAttribute('aria-current');
      });
      const url = new URL(window.location.href);
      if (accountStep) {
        url.searchParams.set('booking', 'account');
        syncAccount();
        const row = selectedPackage();
        summary.textContent = `${issue.selectedOptions[0].text} · ${modes.get(mode.value)} · ${duration.value} minutes · ${money(row.price_minor, row.currency)} before GST`;
      } else {
        url.searchParams.delete('booking');
      }
      url.hash = 'instant-booking';
      window.history.replaceState(null, '', url);
      if (focus) (accountStep ? accountTitle : issue).focus();
    }

    async function loadOptions() {
      retry.hidden = true;
      clearFormError(errorBox);
      fee.textContent = 'Loading consultation fees…';
      try {
        const [catalog, rows] = await Promise.all([loadCatalog(), api.get('/consultation-packages', { auth: false })]);
        const categories = catalog?.categories || catalog;
        packages = (Array.isArray(rows) ? rows : []).filter(row =>
          modes.has(row.type_code) && durations.includes(Number(row.duration_minutes))
            && Number.isInteger(Number(row.price_minor)) && row.price_minor !== null && Number(row.price_minor) >= 0);
        if (!Array.isArray(categories) || !categories.some(category => category.subcategories?.length) || !packages.length) {
          throw new Error('Instant consultation options are unavailable.');
        }
        issue.innerHTML = subcategoryOptions(categories, draft?.selection?.subcategory_id);
        mode.replaceChildren(...[...modes].filter(([code]) => packages.some(row => row.type_code === code))
          .map(([code, label]) => new Option(label, code)));
        const savedMode = draft?.selection?.consultation_type_code;
        if ([...mode.options].some(option => option.value === savedMode)) mode.value = savedMode;
        renderDurations(draft?.selection?.duration_minutes);
        for (const control of [issue, mode, duration, continueButton]) control.disabled = false;

        if (new URLSearchParams(window.location.search).get('booking') === 'account') {
          if (draft && issue.value && JSON.stringify(draft.selection) === JSON.stringify(selection())) showStep('account', false);
          else showFormError(errorBox, 'Your booking details expired or changed. Please choose your consultation again.');
        }
      } catch (error) {
        fee.textContent = 'Consultation options could not be loaded.';
        showFormError(errorBox, errorText(error, 'Please reload the consultation options.'));
        retry.hidden = false;
      }
    }

    async function createBooking(user) {
      if (draft.customer !== user.public_id || !draft.key) {
        draft = { ...draft, customer: user.public_id, key: uuid() };
        saveDraft(draft);
      }
      const booking = await api.post('/consultations/instant', draft.selection, { headers: { 'Idempotency-Key': draft.key } });
      saveDraft(null);
      if (booking.status === 'pending_payment') {
        goToCheckout(consultationCheckout(booking, 'Instant legal consultation'));
      } else {
        window.location.assign('/dashboard/#consultations');
      }
    }

    async function submitAccount(form, action) {
      if (sending || !draft) return;
      sending = true;
      edit.disabled = true;
      clearFormError(errorBox);
      const button = $('button[type="submit"]', form);
      setBusy(button, true, 'Preparing checkout…');
      try {
        await action();
      } catch (error) {
        syncAccount();
        showFormError(errorBox, errorText(error, 'We could not prepare checkout. Please try again.'));
      } finally {
        sending = false;
        edit.disabled = false;
        setBusy(button, false);
      }
    }

    detailsForm.addEventListener('submit', event => {
      event.preventDefault();
      if (!issue.value || !selectedPackage()) return;
      clearFormError(errorBox);
      const value = selection();
      if (JSON.stringify(draft?.selection) !== JSON.stringify(value)) draft = { selection: value };
      saveDraft(draft);
      showStep('account');
    });

    signupForm.addEventListener('submit', event => {
      event.preventDefault();
      submitAccount(signupForm, async () => {
        if (Auth.isLoggedIn()) {
          syncAccount();
          return;
        }
        const fields = new FormData(signupForm);
        const name = fields.get('name').trim();
        const phone = indianMobile(fields.get('phone'));
        const password = fields.get('password');
        const confirmation = fields.get('password_confirmation');
        if (name.length < 3) throw new Error('Enter your full name.');
        if (!phone) throw new Error('Enter a valid 10-digit Indian mobile number.');
        if (password !== confirmation) throw new Error('The passwords do not match.');
        const result = await api.post('/auth/register/customer', {
          name, email: fields.get('email').trim(), phone_e164: phone, password,
          password_confirmation: confirmation, preferred_language: 'en',
        }, { auth: false });
        Auth.setSession(result.token, result.user);
        signupForm.reset();
        syncAccount(result.user);
        await createBooking(result.user);
      });
    });

    checkoutForm.addEventListener('submit', event => {
      event.preventDefault();
      submitAccount(checkoutForm, async () => {
        let { user } = await api.get('/auth/me');
        Auth.setUser(user);
        if (!indianMobile(user.phone_e164)) {
          syncAccount(user);
          const phone = indianMobile(phoneField.value);
          if (!phone) {
            phoneField.focus();
            throw new Error('Enter a valid Indian mobile number to continue to payment.');
          }
          user = await api.patch('/auth/me', { phone_e164: phone });
          Auth.setUser(user);
        }
        await createBooking(user);
      });
    });

    $('#homeBookingLogin', root).href = window.App.loginUrl(returnPath);
    edit.addEventListener('click', () => { clearFormError(errorBox); showStep('details'); });
    retry.addEventListener('click', loadOptions);
    mode.addEventListener('change', () => renderDurations(duration.value));
    duration.addEventListener('change', renderFee);
    loadOptions();
  }

  document.addEventListener('DOMContentLoaded', init);
})();
