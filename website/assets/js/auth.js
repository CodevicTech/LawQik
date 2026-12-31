/* LawQik website — login & registration pages. */
(() => {
  'use strict';

  const { api, Auth, $, toast, setBusy, showFormError, clearFormError, errorText, fieldValue, queryParam, safeNext, bindPasswordToggles } = window.App;

  const inlineAuth = Boolean(document.querySelector('[data-inline-auth]'));

  function isLocalHost() {
    return ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname);
  }

  function nextTarget() {
    return safeNext(queryParam('next'), '/dashboard/');
  }

  async function initGoogleAuthentication() {
    const button = $('[data-google-auth]');
    if (!button) return false;

    const next = nextTarget();
    button.href = `/customer/google/start/${button.dataset.googleAuth}?next=${encodeURIComponent(next)}`;
    const status = queryParam('google');
    const errorBox = $('#loginError') || $('#registerError');
    const messages = {
      unavailable: 'Google sign-in is currently unavailable. You can use the form below.',
      cancelled: 'Google sign-in was cancelled. Try again when you’re ready.',
      expired: 'Your Google sign-in expired. Please try again.',
      failed: 'Could not sign in with Google. Check that you chose the right Google account, then try again.',
      signup: 'This Google account has no LawQik account yet. Choose Create a free account to sign up.',
    };
    if (status !== 'complete') {
      if (Object.hasOwn(messages, status)) showFormError(errorBox, messages[status]);
      return false;
    }

    try {
      const response = await fetch('/customer/google/session', {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        cache: 'no-store',
      });
      const result = await response.json();
      if (!response.ok || !result.token || !result.user) throw new Error('Google sign-in expired.');
      Auth.setSession(result.token, result.user);
      window.location.replace(safeNext(result.next));
      return true;
    } catch (_) {
      window.history.replaceState(null, '', window.location.pathname);
      showFormError(errorBox, messages.expired);
      return false;
    }
  }

  function initLogin() {
    const form = $('#loginForm');
    if (!form) return;

    if (Auth.isLoggedIn() && !inlineAuth) {
      window.location.replace(nextTarget());
      return;
    }

    const errorBox = $('#loginError');
    const submit = $('#loginSubmit');
    const identifier = $('#identifier');
    if (identifier && !inlineAuth) identifier.focus();

    const registerLink = $('#registerLink');
    if (registerLink && queryParam('next')) {
      registerLink.href = `/register/?next=${encodeURIComponent(nextTarget())}`;
    }

    /* Local-only demo helper. Production hosts never see or prefill credentials. */
    const demoBox = $('#demoBox');
    if (demoBox && isLocalHost()) {
      demoBox.hidden = false;
      const fill = $('#demoFill');
      if (fill) {
        fill.addEventListener('click', () => {
          $('#identifier').value = 'customer@example.test';
          $('#password').value = 'Customer123!';
          $('#password').focus();
        });
      }
    }

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      clearFormError(errorBox);
      const ident = fieldValue(form, 'identifier');
      const password = fieldValue(form, 'password');
      if (!ident || !password) {
        showFormError(errorBox, 'Enter your email or phone number and your password.');
        return;
      }
      setBusy(submit, true, 'Signing in…');
      try {
        const result = await api.post(
          '/auth/login',
          { identifier: ident, password, expected_account_type: 'customer' },
          { auth: false },
        );
        Auth.setSession(result.token, result.user);
        if (inlineAuth) {
          form.reset();
          setBusy(submit, false);
          return;
        }
        toast('Welcome back!', 'success');
        const next = nextTarget();
        window.location.href = next === '/login/' ? '/dashboard/' : next;
      } catch (error) {
        setBusy(submit, false);
        showFormError(errorBox, errorText(error, 'Could not sign you in.'));
      }
    });
  }

  function initRegister() {
    const form = $('#registerForm');
    if (!form) return;

    if (Auth.isLoggedIn() && !inlineAuth) {
      window.location.replace(nextTarget());
      return;
    }

    const errorBox = $('#registerError');
    const submit = $('#registerSubmit');
    const loginLink = $('#loginLink');
    if (loginLink && queryParam('next')) {
      loginLink.href = `/login/?next=${encodeURIComponent(nextTarget())}`;
    }

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      clearFormError(errorBox);

      const name = fieldValue(form, 'name');
      const email = fieldValue(form, 'email');
      const phone = fieldValue(form, 'phone').replace(/\D/g, '');
      const password = fieldValue(form, 'password');
      const confirmation = fieldValue(form, 'password_confirmation');
      const language = fieldValue(form, 'preferred_language') || 'en';

      if (name.length < 2) {
        showFormError(errorBox, 'Please enter your full name.');
        return;
      }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showFormError(errorBox, 'Please enter a valid email address.');
        return;
      }
      if (phone && !/^[6-9]\d{9}$/.test(phone)) {
        showFormError(errorBox, 'Enter a valid 10-digit Indian mobile number, or leave the phone field empty.');
        return;
      }
      if (password.length < 8) {
        showFormError(errorBox, 'Your password must be at least 8 characters long.');
        return;
      }
      if (password !== confirmation) {
        showFormError(errorBox, 'The passwords do not match.');
        return;
      }

      const payload = {
        name,
        email,
        password,
        password_confirmation: confirmation,
        preferred_language: language,
      };
      if (phone) payload.phone_e164 = `+91${phone}`;

      setBusy(submit, true, 'Creating your account…');
      try {
        const result = await api.post('/auth/register/customer', payload, { auth: false });
        Auth.setSession(result.token, result.user);
        if (inlineAuth) {
          form.reset();
          setBusy(submit, false);
          return;
        }
        toast('Your LawQik account is ready.', 'success');
        window.location.href = nextTarget();
      } catch (error) {
        setBusy(submit, false);
        showFormError(errorBox, errorText(error, 'Could not create your account.'));
      }
    });
  }

  function initRegisterLawyer() {
    const form = $('#lawyerRegisterForm');
    if (!form) return;

    const errorBox = $('#lawyerRegisterError');
    const successBox = $('#lawyerRegisterSuccess');
    const submit = $('#lawyerRegisterSubmit');
    const identity = $('#lawyerIdentity'), practice = $('#lawyerPractice');
    const state = form.elements.practice_state_id, district = form.elements.court_district_id;
    const high = form.elements.high_court, toggleHigh = $('input[value="high"]', form);
    const step = second => {
      identity.hidden = second;
      practice.hidden = !second;
      form.scrollIntoView({block: 'start'});
    };
    $('#backToIdentity').onclick = () => step(false);
    async function populate(field, path) {
      field.replaceChildren(field.options[0]);
      field.dataset.path = path;
      if (!path) return;
      try {
        const rows = await api.get(path, {auth: false});
        if (field.dataset.path !== path) return;
        for (const item of rows) field.add(new Option(item.name ?? item, item.id ?? item));
      } catch (error) {
        showFormError(errorBox, 'Could not load practice details. Go back and continue to retry.');
      }
    }
    state.onchange = () => populate(district, state.value ? '/locations/states/' + state.value + '/districts' : '');
    toggleHigh.onchange = () => {
      high.hidden = !toggleHigh.checked;
      high.required = toggleHigh.checked;
      if (high.required && high.length === 1) populate(high, '/courts/high');
    };

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      clearFormError(errorBox);

      const name = fieldValue(form, 'name');
      const displayName = fieldValue(form, 'display_name');
      const username = fieldValue(form, 'username').toLowerCase();
      const email = fieldValue(form, 'email');
      const phoneRaw = fieldValue(form, 'phone_e164').replace(/[\s()-]/g, '');
      const barNumber = fieldValue(form, 'bar_registration_number');
      const barCouncil = fieldValue(form, 'bar_council');
      const password = fieldValue(form, 'password');
      const confirmation = fieldValue(form, 'password_confirmation');
      const language = fieldValue(form, 'preferred_language') || 'en';

      let phone = phoneRaw;
      if (/^[6-9]\d{9}$/.test(phoneRaw)) phone = `+91${phoneRaw}`;
      else if (/^0[6-9]\d{9}$/.test(phoneRaw)) phone = `+91${phoneRaw.slice(1)}`;

      if (name.length < 2) {
        showFormError(errorBox, 'Please enter your full name.');
        return;
      }
      if (displayName.length < 2) {
        showFormError(errorBox, 'Please enter the name you want clients to see.');
        return;
      }
      if (!/^[a-z][a-z0-9._]{2,29}$/.test(username)) {
        showFormError(errorBox, 'Choose a username of 3–30 characters, starting with a letter (letters, numbers, dots or underscores).');
        return;
      }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showFormError(errorBox, 'Please enter a valid email address.');
        return;
      }
      if (!/^\+[1-9]\d{7,14}$/.test(phone)) {
        showFormError(errorBox, 'Enter your phone number with the country code, for example +919810000000.');
        return;
      }
      if (password.length < 8) {
        showFormError(errorBox, 'Your password must be at least 8 characters long.');
        return;
      }
      if (password !== confirmation) {
        showFormError(errorBox, 'The passwords do not match.');
        return;
      }

      if (practice.hidden) {
        step(true);
        if (state.length === 1) populate(state, '/locations/states');
        if (state.value && district.length === 1) state.onchange();
        toggleHigh.onchange();
        return;
      }
      if (!form.reportValidity()) return;
      if (!$('input[name="practice_courts[]"]:checked', form)) {
        showFormError(errorBox, 'Select at least one practicing court.');
        return;
      }
      const payload = {
        name,
        display_name: displayName,
        username,
        email,
        phone_e164: phone,
        password,
        password_confirmation: confirmation,
        preferred_language: language,
      };
      if (barNumber) payload.bar_registration_number = barNumber;
      if (barCouncil) payload.bar_council = barCouncil;

      setBusy(submit, true, 'Creating your lawyer account…');
      try {
        const fields = new FormData(form);
        for (const [key, value] of Object.entries(payload)) fields.set(key, value);
        if (!toggleHigh.checked) fields.delete('high_court');
        await api.post('/auth/register/lawyer', fields, { auth: false, form: true });
        form.classList.add('hide');
        if (successBox) {
          successBox.classList.remove('hide');
          successBox.focus();
        }
        toast('Your lawyer account was created.', 'success');
      } catch (error) {
        setBusy(submit, false);
        showFormError(errorBox, errorText(error, 'Could not create your lawyer account.'));
      }
    });
  }

  document.addEventListener('DOMContentLoaded', async () => {
    if (!inlineAuth) window.App.mountChrome({ active: '' });
    bindPasswordToggles();
    if (await initGoogleAuthentication()) return;
    initLogin();
    initRegister();
    initRegisterLawyer();
  });
})();
