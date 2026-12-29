/* LawQik website — Business Services application page. */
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
    setBusy,
    showFormError,
    clearFormError,
    loginUrl,
    queryParam,
  } = window.App;

  function errorText(error) {
    return window.Checkout ? window.Checkout.gatewayErrorMessage(error) : (error && error.message) || 'Something went wrong.';
  }

  function init() {
    window.App.mountChrome({ active: 'services' });
    window.App.initReveal();

    const form = $('#bizForm');
    if (!form) return;

    const fixedService = form.dataset.serviceId;
    const state = { services: [], selected: fixedService || queryParam('service') || null, submitting: false, loadError: '' };

    const grid = $('#serviceGrid');
    const filters = $('#businessGroups');
    let activeGroup;
    filters?.addEventListener('click', event => {
      const button = event.target.closest('[data-group]');
      if (!button || button.dataset.group === activeGroup) return;
      activeGroup = button.dataset.group;
      clearFormError(errorBox);
      state.selected = null;
      renderGrid();
      renderBooking();
      filters.querySelector('[aria-pressed="true"]')?.focus({ preventScroll: true });
    });
    const titleEl = $('#bizTitle');
    const subtitleEl = $('#bizSubtitle');
    const introEl = $('#bizIntro');
    const fieldsEl = $('#bizFields');
    const priceBox = $('#priceBox');
    const errorBox = $('#bizError');
    const submitButton = $('#submitButton');
    const submitLabel = $('#submitLabel');

    function selectedService() {
      return state.services.find((svc) => svc.public_id === state.selected) || null;
    }

    /* ----------------------------- Grid ------------------------------ */
    function renderGrid() {
      if (fixedService) {
        grid.textContent = state.loadError || (!selectedService() ? 'This service is currently unavailable.' : '');
        if (grid.textContent) {
          submitButton.disabled = true;
          fieldsEl.innerHTML = '';
          priceBox.innerHTML = '';
          subtitleEl.textContent = '';
          introEl.innerHTML = '';
        }
        return;
      }
      if (filters) filters.innerHTML = '';
      if (state.loadError) {
        grid.innerHTML = `<div class="notice notice-warning" style="grid-column:1/-1">${icon('alert-circle')}<span>${esc(state.loadError)}</span></div>`;
        return;
      }
      if (!state.services.length) {
        grid.innerHTML = `<div class="notice" style="grid-column:1/-1">${icon('info')}<span>Business services are not available right now. Please try again shortly.</span></div>`;
        return;
      }
      const groups = window.App.businessGroups(state.services.filter(svc => svc.featured_business));
      const other = state.services.filter(svc => !svc.featured_business);
      if (other.length) groups.push({ name: 'Drafting and specialist services', items: other });
      if (filters) {
        if (!groups.some(group => group.name === activeGroup)) {
          activeGroup = groups.find(group => group.items.includes(selectedService()))?.name;
        }
        filters.innerHTML = groups.map(group => `<button type="button" data-group="${esc(group.name)}"
          aria-pressed="${group.name === activeGroup}">${esc(group.name)}</button>`).join('');
      }
      grid.innerHTML = groups.filter(group => !filters || group.name === activeGroup).map(group => `<h3 class="business-group-title">${esc(group.name)}</h3>` +
        group.items.map((svc) => {
          const active = svc.public_id === state.selected;
          return `<button type="button" class="value-card biz-card reveal ${active ? 'is-selected' : ''}" data-service="${esc(svc.public_id)}" aria-pressed="${active ? 'true' : 'false'}">
            ${window.App.businessHeading(svc)}
            <p>${esc(svc.description || '')}</p>
            <span class="biz-card-foot">
              <span class="biz-price">${esc(money(Number(svc.total_minor || 0), 'INR'))}</span>
              <span class="biz-pick">${active ? `${icon('check')} Selected` : `Select ${icon('arrow-right')}`}</span>
            </span>
          </button>`;
        })
        .join('')).join('');
      window.App.initReveal();
    }

    grid.addEventListener('click', (event) => {
      const button = event.target.closest('[data-service]');
      if (!button) return;
      const id = button.dataset.service;
      if (state.selected === id) return;
      state.selected = id;
      clearFormError(errorBox);
      renderGrid();
      renderBooking();
      if (window.matchMedia('(max-width: 980px)').matches) {
        const card = $('#businessCard');
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });

    /* --------------------------- Booking form ------------------------ */
    function fieldControl(field, index) {
      const id = `bizField-${index}`;
      const label = esc(field.label || `Detail ${index + 1}`);
      const required = field.required ? 'required' : '';
      const star = field.required ? ' <span style="color:#b42318" aria-hidden="true">*</span>' : ' <span class="muted" style="font-weight:500">(optional)</span>';

      if (Array.isArray(field.options) && field.options.length) {
        return `<div class="field">
          <label for="${id}">${label}${star}</label>
          <select class="select" id="${id}" data-field-index="${index}" ${required}>
            <option value="">Select an option</option>
            ${field.options.map((opt) => `<option value="${esc(String(opt))}">${esc(String(opt))}${field.unit ? ` ${esc(field.unit)}` : ''}</option>`).join('')}
          </select>
        </div>`;
      }
      if (field.kind === 'description') {
        return `<div class="field">
          <label for="${id}">${label}${star}</label>
          <textarea class="textarea" id="${id}" rows="3" maxlength="2000" data-field-index="${index}" ${required}></textarea>
        </div>`;
      }
      if (field.input === 'pages') {
        return `<div class="field">
          <label for="${id}">${label}${star}</label>
          <input class="input" type="number" min="1" max="100000" step="1" id="${id}" data-field-index="${index}" ${required}>
        </div>`;
      }
      return `<div class="field">
        <label for="${id}">${label}${star}</label>
        <input class="input" type="text" maxlength="2000" id="${id}" data-field-index="${index}" autocomplete="off" ${required}>
      </div>`;
    }

    function renderBooking() {
      const svc = selectedService();
      if (fixedService && !svc) return;
      if (!svc) {
        titleEl.textContent = 'Tell us about your business';
        subtitleEl.textContent = 'Pick a service on the left to get started.';
        introEl.innerHTML = '';
        fieldsEl.innerHTML = `<div class="empty-state" style="padding:26px 14px">
          <span class="es-ico">${icon('briefcase')}</span>
          <h3 style="font-size:1.05rem">No service selected yet</h3>
          <p>Choose one of the business services and the questions we need answered will appear here.</p>
        </div>`;
        priceBox.innerHTML = `<div class="price-line"><span>Select a service to see the fee</span><span></span></div>`;
        submitButton.disabled = true;
        submitLabel.textContent = 'Choose a service to continue';
        return;
      }

      const fee = Number(svc.total_minor || 0);
      titleEl.textContent = svc.title;
      subtitleEl.textContent = `Service fee ${money(fee, 'INR')}${svc.expertise ? ` · ${svc.expertise}` : ''}`;
      introEl.innerHTML = `${svc.title === 'Udyam Document Review'
        ? '<p>Registration is free on the <a class="text-link" href="https://udyamregistration.gov.in/" target="_blank" rel="noopener">official Udyam portal</a>. This fee covers optional document review.</p>'
        : ''}${
        svc.payment_note
          ? `<div class="notice notice-navy" style="margin-bottom:18px;font-size:0.85rem">${icon('phone-call')}<span>${esc(svc.payment_note)}</span></div>`
          : ''
      }`;

      const fields = Array.isArray(svc.fields) ? svc.fields : [];
      fieldsEl.innerHTML = fields.length
        ? `<div class="booking-step"><div class="bs-label"><span class="n">${icon('clipboard-check')}</span> Your details</div>${fields.map(fieldControl).join('')}</div>`
        : '';

      priceBox.innerHTML = `
        <div class="price-line"><span>${esc(svc.title)} — service fee</span><span>${esc(money(fee, 'INR'))}</span></div>
        <div class="price-line"><span>Government / statutory fees</span><span>Separate</span></div>
        <div class="price-line is-total"><span>Total payable now</span><strong>${esc(money(fee, 'INR'))}</strong></div>
        <p class="hint" style="margin:8px 0 0">Includes applicable taxes on the LawQik service fee. Any eligible coupon can be applied on the checkout step.</p>`;

      submitButton.disabled = false;
      submitLabel.textContent = Auth.isLoggedIn() ? `Continue to payment · ${money(fee, 'INR')}` : 'Sign in to continue';
    }

    /* ----------------------------- Submit ---------------------------- */
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (state.submitting) return;
      clearFormError(errorBox);

      if (!Auth.isLoggedIn()) {
        window.location.href = loginUrl();
        return;
      }
      const svc = selectedService();
      if (!svc) {
        showFormError(errorBox, 'Choose a business service first.');
        return;
      }

      const fields = Array.isArray(svc.fields) ? svc.fields : [];
      const answers = [];
      let firstInvalid = null;
      fields.forEach((field, index) => {
        const control = $(`[data-field-index="${index}"]`, fieldsEl);
        const value = control ? String(control.value || '').trim() : '';
        answers.push(value);
        if (field.required && !value && !firstInvalid) firstInvalid = control;
        if (field.input === 'pages' && value && !(Number(value) >= 1)) {
          if (!firstInvalid) firstInvalid = control;
        }
      });
      if (firstInvalid) {
        const idx = Number(firstInvalid.dataset.fieldIndex);
        const label = fields[idx] ? fields[idx].label : 'this field';
        showFormError(errorBox, `Please fill in “${label}”.`);
        firstInvalid.focus();
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }

      state.submitting = true;
      setBusy(submitButton, true, '<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Creating your request…');
      try {
        const payload = {
          consultation_type_code: 'chat',
          subcategory_id: Number(svc.subcategory_id),
          custom_service: svc.public_id,
          service_form_revision: svc.form_revision,
          service_answers: answers,
        };
        const consultation = await api.post('/consultations/instant', payload, { idempotency: true });
        if (consultation && consultation.status === 'pending_payment') {
          window.App.goToCheckout(
            window.App.consultationCheckout(consultation, svc.title, `Business service${svc.expertise ? ` · ${svc.expertise}` : ''}`),
          );
          return;
        }
        toast('Your request has been created. Track it from your dashboard.', 'success');
        setTimeout(() => {
          window.location.href = '/dashboard/#consultations';
        }, 600);
      } catch (error) {
        state.submitting = false;
        setBusy(submitButton, false);
        if (error.status === 401) {
          window.location.href = loginUrl();
          return;
        }
        if (error.code === 'SERVICE_FORM_CHANGED') {
          showFormError(errorBox, 'This service form was just updated. We have refreshed it — please review your answers and submit again.');
          loadServices(true);
          return;
        }
        showFormError(errorBox, errorText(error));
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });

    /* ------------------------------ Boot ----------------------------- */
    function loadServices(keepSelection = false) {
      const previous = keepSelection ? state.selected : null;
      return api
        .get('/apps/client/contacts', { auth: false })
        .then((data) => {
          state.services = (data && Array.isArray(data.custom_services) ? data.custom_services : []).filter(Boolean);
          if (fixedService) state.services = state.services.filter(s => s.public_id === fixedService);
          state.loadError = '';
          if (previous && state.services.some((svc) => svc.public_id === previous)) {
            state.selected = previous;
          } else if (state.selected && state.services.some((svc) => svc.public_id === state.selected)) {
            /* Keep a service picked from a home-page directory link (?service=public_id). */
          } else if (state.services.length) {
            state.selected = state.services[0].public_id;
          } else {
            state.selected = null;
          }
          renderGrid();
          renderBooking();
        })
        .catch((error) => {
          state.loadError = `We could not load the business services right now. ${errorText(error)}`;
          renderGrid();
        });
    }

    loadServices(false);
  }

  document.addEventListener('DOMContentLoaded', init);
})();
