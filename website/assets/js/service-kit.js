/* LawQik website — shared helpers for fixed-fee service pages. */
(() => {
  'use strict';

  const { api, Auth, $, esc, money, icon, setBusy, showFormError, clearFormError } = window.App;

  function errorText(error) {
    return window.Checkout ? window.Checkout.gatewayErrorMessage(error) : (error && error.message) || 'Something went wrong.';
  }

  /* Fallback price lines shown to guests when the live fee cannot be loaded. */
  function guestFeeMarkup() {
    return `
      <div class="price-line"><span>Service fee</span><span>Sign in to view fee</span></div>
      <div class="price-line"><span>Taxes &amp; total</span><span>Shown after sign-in</span></div>
      <div class="price-line is-total"><span>Fixed fee</span><strong>Sign in</strong></div>
      <p class="hint" style="margin:8px 0 0">Sign in or create a free account to continue to payment. The fixed fee and GST for this service are shown before you pay.</p>`;
  }

  /* Totals derived only from the API fee + API coupon preview. */
  function totalsFromFee(fee, preview) {
    const base = Number(fee.amount_minor || 0);
    const tax = Number(fee.tax_minor || 0);
    const discount = preview ? Math.min(base, Number(preview.discount_minor || 0)) : 0;
    const amount = base - discount;
    return {
      base,
      discount,
      amount,
      tax,
      total: amount + tax,
      currency: fee.currency || 'INR',
    };
  }

  function feeLines(t, { taxLabel = 'Taxes', note = '' } = {}) {
    const discountLine =
      t.discount > 0
        ? `<div class="price-line is-discount"><span>Coupon discount (pre-tax)</span><strong>− ${esc(money(t.discount, t.currency))}</strong></div>`
        : '';
    return `
      <div class="price-line"><span>Service fee</span><span>${esc(money(t.base, t.currency))}</span></div>
      ${discountLine}
      <div class="price-line"><span>${esc(taxLabel)}</span><span>${esc(money(t.tax, t.currency))}</span></div>
      <div class="price-line is-total"><span>Total payable</span><strong>${esc(money(t.total, t.currency))}</strong></div>
      ${note ? `<p class="hint" style="margin:8px 0 0">${esc(note)}</p>` : ''}`;
  }

  /* Coupon widget backed by POST /coupons/validate. */
  function createCoupon({ service, amountMinor, categoryId = null, onChange }) {
    const state = { code: '', preview: null, error: '', busy: false };

    function markup() {
      if (!Auth.isLoggedIn()) {
        return `<div class="notice" style="font-size:0.85rem">${icon('percent')}<span><a href="${esc(window.App.loginUrl())}"><strong>Log in</strong></a> to apply a coupon code — eligibility is checked against your account.</span></div>`;
      }
      return `
        <div class="booking-step" data-coupon-root>
          <div class="bs-label"><span class="n">${icon('percent')}</span> Have a coupon?</div>
          <div class="input-group">
            <input class="input" type="text" data-coupon-input placeholder="Enter coupon code" autocomplete="off" maxlength="40" value="${esc(state.preview ? state.preview.code : state.code)}" ${state.preview ? 'disabled' : ''} aria-label="Coupon code">
            ${
              state.preview
                ? '<button class="btn btn-outline" type="button" data-coupon-remove>Remove</button>'
                : `<button class="btn btn-navy" type="button" data-coupon-apply ${state.busy ? 'disabled' : ''}>${state.busy ? 'Checking…' : 'Apply'}</button>`
            }
          </div>
          <div class="form-error ${state.error ? 'is-visible' : ''}" data-coupon-error role="alert">${state.error ? `${icon('alert-circle')}<span>${esc(state.error)}</span>` : ''}</div>
          ${
            state.preview
              ? `<div class="notice mt-1" style="background:var(--success-soft);border-color:#bfe6cc;color:#0e5a2e">${icon('check-circle')}<span><strong>${esc(state.preview.code)}</strong> applied — you save ${esc(money(state.preview.discount_minor, state.preview.currency))}. ${esc(state.preview.title || '')}</span></div>`
              : '<p class="hint" style="margin:8px 0 0">Discounts are applied before tax. Eligibility is checked for your account when you apply the code.</p>'
          }
        </div>`;
    }

    async function apply(root) {
      const input = $('[data-coupon-input]', root);
      const code = (input ? input.value : '').trim();
      const errBox = $('[data-coupon-error]', root);
      clearFormError(errBox);
      if (!code) {
        state.error = 'Enter a coupon code first.';
        if (errBox) showFormError(errBox, state.error);
        return;
      }
      state.busy = true;
      state.error = '';
      const btn = $('[data-coupon-apply]', root);
      setBusy(btn, true, 'Checking…');
      try {
        const payload = { code, service, amount_minor: Number(amountMinor()) };
        if (categoryId) payload.category_id = Number(categoryId);
        const preview = await api.post('/coupons/validate', payload);
        state.preview = preview;
        state.code = preview.code || code;
        state.error = '';
        if (onChange) onChange(preview);
      } catch (error) {
        state.error = error.message || 'This coupon could not be applied.';
        state.busy = false;
        if (errBox) showFormError(errBox, state.error);
        const btnNow = $('[data-coupon-apply]', root);
        if (btnNow) setBusy(btnNow, false);
      }
    }

    function bind(root) {
      if (!root) return;
      const applyBtn = $('[data-coupon-apply]', root);
      if (applyBtn) applyBtn.addEventListener('click', () => apply(root));
      const input = $('[data-coupon-input]', root);
      if (input) {
        input.addEventListener('keydown', (event) => {
          if (event.key === 'Enter') {
            event.preventDefault();
            apply(root);
          }
        });
      }
      const removeBtn = $('[data-coupon-remove]', root);
      if (removeBtn) {
        removeBtn.addEventListener('click', () => {
          state.preview = null;
          state.code = '';
          state.error = '';
          state.busy = false;
          if (onChange) onChange(null);
        });
      }
    }

    return {
      state,
      markup,
      bind,
      code: () => (state.preview ? state.preview.code : null),
      preview: () => state.preview,
      reset: () => {
        state.preview = null;
        state.code = '';
        state.error = '';
        state.busy = false;
      },
    };
  }

  window.ServiceKit = { errorText, guestFeeMarkup, totalsFromFee, feeLines, createCoupon };
})();
