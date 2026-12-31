/* LawQik website — checkout runtime.
   Drives /checkout/ from the API-issued pending descriptor. No amount is
   ever calculated here: every figure comes from a payment / consultation
   payload returned by the API. */
(() => {
  'use strict';

  const { api, $, $$, esc, money, icon, toast, Pending, setBusy, showFormError, clearFormError, errorText, statusBadge } = window.App;

  function gatewayErrorMessage(error) {
    if (!error) return 'Something went wrong. Please try again.';
    if (error.code === 'PAYMENT_GATEWAY_NOT_CONFIGURED' || error.status === 503) {
      return 'Online payments are not configured on this server yet. Please try again later or contact support.';
    }
    if (error.code === 'NETWORK_ERROR') return error.message;
    return errorText(error, 'Payment could not be completed.');
  }

  function gatewayCode(error) {
    return error && error.code ? String(error.code) : '';
  }

  /* ------------------------------------------------------------------ */
  /* Checkout page controller                                            */
  /* ------------------------------------------------------------------ */
  function initCheckoutPage() {
    const root = $('#checkoutApp');
    if (!root) return;

    if (!window.App.Auth.isLoggedIn()) {
      window.location.href = window.App.loginUrl('/checkout/');
      return;
    }

    const stored = Pending.get();
    const state = {
      pending: stored,
      coupon: null,
      couponCode: '',
      /* Service pages create the order and payment before opening checkout, so
         the issued payment and gateway descriptor are already in the pending
         session. Consultations start with neither until the order is created. */
      payment: stored && stored.payment ? stored.payment : null,
      checkout: stored && stored.checkout ? stored.checkout : null,
      orderError: null,
      couponError: '',
      payError: '',
      busy: false,
      paying: false,
      success: null,
      method: 'upi',
    };

    function pendingKind() {
      return state.pending && state.pending.kind ? state.pending.kind : null;
    }

    function consultation() {
      return state.pending && state.pending.consultation ? state.pending.consultation : null;
    }

    /* Amounts for a consultation before a payment order exists. */
    function consultationTotals() {
      const c = consultation() || {};
      const tax = Number(c.tax_minor || 0);
      const base = Number(c.total_minor || 0) - tax;
      if (state.coupon) {
        const discount = Number(state.coupon.discount_minor || 0);
        const amount = Number(state.coupon.final_minor || base - discount);
        return { base, discount, amount, tax: amount === 0 ? 0 : tax, total: state.coupon.total_minor ?? (amount + tax), currency: c.currency || 'INR' };
      }
      return { base, discount: 0, amount: base, tax, total: base + tax, currency: c.currency || 'INR' };
    }

    /* Amounts from an API-issued payment once one exists. */
    function paymentTotals() {
      const p = state.payment || {};
      const amount = Number(p.amount_minor || 0);
      const tax = Number(p.tax_minor || 0);
      const discount = Number(p.discount_minor || 0);
      return {
        base: amount + discount,
        discount,
        amount,
        tax,
        total: Number(p.total_minor || amount + tax),
        currency: p.currency || 'INR',
      };
    }

    function totals() {
      return state.payment ? paymentTotals() : consultationTotals();
    }

    /* --------------------------- Rendering -------------------------- */
    /* Cancellation and refund terms shown before payment. Wording follows
       the verified cancel/refund behaviour of each paid service. */
    function refundTerms() {
      const label = (state.pending && state.pending.orderLabel) || pendingKind() || '';
      if (label === 'written_advice') {
        return {
          title: 'Cancellations & refunds',
          text: 'An eligible open written-advice request can be cancelled for a refund to the original payment method. Completed requests cannot be cancelled. Contact support about a missing refund or a delivery issue.',
        };
      }
      if (label === 'document_analysis' || label === 'document_analysis_review') {
        return {
          title: 'Cancellations & refunds',
          text: 'If you cancel a paid document review order, the amount you paid is refunded to your original payment method and any generated report is deleted. If payment has not been captured, cancelling simply closes the order.',
        };
      }
      if (label === 'drafting') {
        return {
          title: 'Cancellations & refunds',
          text: 'You can cancel a drafting order for a refund of the amount paid to your original payment method until the draft is completed. A completed draft can no longer be cancelled.',
        };
      }
      if (label === 'ai_credits') {
        return {
          title: 'AI credits',
          text: 'Credits are added to your account only after payment is verified. Credits are prepaid, non-withdrawable and can only be used inside AI Lawyer.',
        };
      }
      if (state.pending?.consultation?.is_service_order) {
        return {
          title: 'Specialist service cancellations',
          text: 'Check the order for cancellation options. If work or filing has begun, contact support promptly. Government fees and authorised third-party costs are separate.',
        };
      }
      if (label === 'consultation' || pendingKind() === 'consultation') {
        return {
          title: 'Cancellations & refunds',
          text: 'The default for eligible cancellation before a session starts is a full refund to the original payment method. Check any different rate or fee disclosed for your booking. Started sessions are not refunded for a change of mind. Report failed calls to support.',
        };
      }
      return {
        title: 'Cancellations & refunds',
        text: 'Cancellation and refund eligibility depends on the service and its current status. Read our <a href="/refund-policy/">cancellation &amp; refund page</a> for details.',
        html: true,
      };
    }

    function refundTermsMarkup() {
      const terms = refundTerms();
      const body = terms.html ? terms.text : esc(terms.text);
      return `<div class="notice" style="margin:0 0 14px;font-size:0.84rem;align-items:flex-start">${icon('info')}<span><strong>${esc(terms.title)}.</strong> ${body} <a href="/refund-policy/" target="_blank" rel="noopener"><strong>Read the refund policy</strong></a></span></div>`;
    }

    function summaryMarkup(t, { title, subtitle, extra = '' } = {}) {
      const discountLine =
        t.discount > 0
          ? `<div class="order-line is-discount"><span>Coupon discount (pre-tax)</span><span>− ${esc(money(t.discount, t.currency))}</span></div>`
          : '';
      const taxLine =
        t.tax > 0
          ? `<div class="order-line"><span>GST (18%)</span><span>${esc(money(t.tax, t.currency))}</span></div>`
          : `<div class="order-line"><span>Taxes</span><span>${esc(money(0, t.currency))}</span></div>`;
      return `
        <div class="checkout-summary">
          <div class="panel">
            <div class="panel-head">
              <h3>Order summary</h3>
              ${state.payment && state.payment.status ? statusBadge(state.payment.status) : '<span class="badge badge-outline">Awaiting payment</span>'}
            </div>
            <p class="strong" style="margin-bottom:2px;color:var(--navy)">${esc(title || '')}</p>
            ${subtitle ? `<p class="small muted" style="margin-bottom:14px">${esc(subtitle)}</p>` : '<div style="height:10px"></div>'}
            <div class="order-line"><span>Service fee</span><span>${esc(money(t.base, t.currency))}</span></div>
            ${discountLine}
            ${taxLine}
            <div class="order-line is-total"><span>Total payable</span><span>${esc(money(t.total, t.currency))}</span></div>
            ${extra}
          </div>
          <div class="notice notice-navy mt-2" style="font-size:0.82rem">
            ${icon('shield-check')}
            <span>The amount shown here is the exact amount issued for this order. Discounts are applied before tax, and your order is confirmed only after payment is verified.</span>
          </div>
        </div>`;
    }

    function stepper() {
      const done = Boolean(state.payment);
      return `
        <div class="row" style="gap:8px;margin-bottom:22px;font-size:0.8rem;font-weight:700;color:var(--text-3)">
          <span class="badge badge-success">${icon('check')} Details</span>
          <span class="icon" style="width:1em;height:1em">${icon('chevron-right')}</span>
          <span class="badge ${done ? 'badge-success' : 'badge-navy'}">${done ? icon('check') + ' ' : ''}Payment</span>
          <span class="icon" style="width:1em;height:1em">${icon('chevron-right')}</span>
          <span class="badge badge-outline">Confirmed</span>
        </div>`;
    }

    function couponMarkup() {
      if (state.payment) {
        return state.payment.discount_minor > 0
          ? `<div class="notice" style="margin-bottom:18px">${icon('percent')}<span><strong>Coupon applied.</strong> The discount was locked in when this payment order was created.</span></div>`
          : '';
      }
      return `
        <div class="booking-step">
          <div class="bs-label"><span class="n">${icon('percent')}</span> Have a coupon?</div>
          <div class="input-group">
            <input class="input" id="couponInput" type="text" placeholder="Enter coupon code" autocomplete="off" maxlength="40" value="${esc(state.coupon ? state.coupon.code : state.couponCode)}" ${state.coupon ? 'disabled' : ''}>
            ${
              state.coupon
                ? `<button class="btn btn-outline" type="button" id="couponRemove">Remove</button>`
                : `<button class="btn btn-navy" type="button" id="couponApply">Apply</button>`
            }
          </div>
          <div class="form-error mt-1" id="couponError" role="alert"></div>
          ${
            state.coupon
              ? `<div class="notice mt-1" style="background:var(--success-soft);border-color:#bfe6cc;color:#0e5a2e">${icon('check-circle')}<span><strong>${esc(state.coupon.code)}</strong> applied — you save ${esc(money(state.coupon.discount_minor, state.coupon.currency))}. ${esc(state.coupon.title || '')}</span></div>`
              : `<p class="hint" style="margin:8px 0 0">Discounts are applied before tax. Eligibility is checked against your account when you apply the code.</p>`
          }
        </div>`;
    }

    function paymentStepMarkup(t) {
      const descriptor = state.checkout || {};
      const type = descriptor.type || 'unknown';
      const err = state.orderError || state.payError;

      let body = '';
      if (type === 'manual') {
        body = `
          <div class="notice notice-gold" style="margin-bottom:18px">
            ${icon('info')}
            <span><strong>Test payment mode.</strong> This server is using the manual payment gateway. Clicking pay below confirms the order instantly with a simulated payment reference — no real money is charged.</span>
          </div>
          <div class="method-list">
            <label class="method-tile">
              <input type="radio" name="method" value="manual" checked>
              <span class="m-ico">${icon('wallet')}</span>
              <span><strong>Complete payment (manual gateway)</strong><span>Confirms immediately for testing and demos</span></span>
            </label>
          </div>`;
      } else if (type === 'cashfree_order') {
        body = '<div class="method-tile"><span><strong>Cashfree Payments</strong><span>Choose UPI, card or net banking in the secure checkout window.</span></span></div>';
      } else if (type === 'razorpay_order') {
        const methods = [
          ['upi', 'UPI', 'Google Pay, PhonePe, Paytm or any UPI app', 'phone'],
          ['card', 'Credit / debit card', 'Visa, Mastercard, RuPay and more', 'credit-card'],
          ['netbanking', 'Net banking', 'All major Indian banks', 'building'],
        ];
        body = `
          <div class="method-list" role="radiogroup" aria-label="Payment method">
            ${methods
              .map(
                ([value, label, sub, ico]) => `
              <label class="method-tile">
                <input type="radio" name="method" value="${value}" ${state.method === value ? 'checked' : ''}>
                <span class="m-ico">${icon(ico)}</span>
                <span><strong>${label}</strong><span>${sub}</span></span>
              </label>`,
              )
              .join('')}
          </div>
          <p class="small muted" style="margin-bottom:16px">You will complete the payment in the secure Razorpay window. Do not close this page until it finishes.</p>`;
      } else if (type === 'stripe_payment_intent') {
        body = `
          <div class="notice notice-warning" style="margin-bottom:18px">
            ${icon('alert-circle')}
            <span><strong>Card checkout is not available on the website yet.</strong> This server issues Stripe payment intents without a publishable key, so the secure card form cannot be opened here. Your order is saved with a pending payment — please complete it in the LawQik app, or contact support.</span>
          </div>`;
      } else {
        body = `
          <div class="notice notice-warning" style="margin-bottom:18px">
            ${icon('alert-circle')}
            <span><strong>Unsupported payment session.</strong> This payment session cannot be completed in the browser. Your order is saved — please try again from your dashboard.</span>
          </div>`;
      }

      const payable = type === 'cashfree_order' || type === 'manual' || type === 'razorpay_order';
      const payLabel =
        type === 'manual'
          ? `Pay ${money(t.total, t.currency)}`
          : `Pay ${money(t.total, t.currency)} securely`;

      return `
        <div class="booking-step">
          <div class="bs-label"><span class="n">${icon('credit-card')}</span> Payment</div>
          ${body}
          ${refundTermsMarkup()}
          <div class="form-error ${err ? 'is-visible' : ''}" id="payError" role="alert">${err ? `${icon('alert-circle')}<span>${esc(err)}</span>` : ''}</div>
          ${
            payable
              ? `<button class="btn btn-gold btn-lg btn-block ${state.paying ? 'is-loading' : ''}" type="button" id="payButton" ${state.paying ? 'disabled' : ''}>
                   ${icon('lock')} <span>${esc(payLabel)}</span>
                 </button>
                 <div class="secure-note">${icon('shield-check')} Your order is confirmed only after payment is verified</div>`
              : `<a class="btn btn-navy btn-block" href="/dashboard/#orders">Go to my orders</a>`
          }
        </div>`;
    }

    function consultationPanel() {
      const c = consultation() || {};
      const t = totals();
      const title = state.pending.title || 'Instant legal consultation';
      const subtitle = state.pending.subtitle || '';
      const summary = summaryMarkup(t, {
        title,
        subtitle,
        extra: c.public_id ? `<p class="tiny muted" style="margin:10px 0 0">Reference: <code>${esc(c.public_id)}</code></p>` : '',
      });

      let primary;
      if (state.payment) {
        primary = paymentStepMarkup(t);
      } else {
        const err = state.orderError;
        primary = `
          <div class="booking-step">
            <div class="bs-label"><span class="n">${icon('receipt')}</span> Review your order</div>
            <p class="small muted" style="margin-bottom:0">Confirm the service and pricing, apply a coupon if you have one, then continue to the secure payment step for exactly this amount.</p>
          </div>
          ${couponMarkup()}
          ${refundTermsMarkup()}
          <div class="form-error ${err ? 'is-visible' : ''}" id="orderError" role="alert">${err ? `${icon('alert-circle')}<span>${esc(err)}</span>` : ''}</div>
          <button class="btn btn-gold btn-lg btn-block ${state.busy ? 'is-loading' : ''}" type="button" id="createOrderButton" ${state.busy ? 'disabled' : ''}>
            ${icon('lock')} <span>Continue to payment · ${esc(money(t.total, t.currency))}</span>
          </button>
          <div class="secure-note">${icon('shield-check')} You will not be charged until you confirm on the payment step</div>`;
      }

      root.innerHTML = `
        <div class="checkout-layout">
          <div class="checkout-panel">
            ${stepper()}
            <h2 style="font-size:1.5rem">${esc(title)}</h2>
            <p class="muted small" style="margin-bottom:22px">${esc(subtitle)}</p>
            ${primary}
          </div>
          ${summary}
        </div>`;
    }

    function serviceOrderPanel() {
      const p = state.payment || {};
      const t = totals();
      const title = state.pending.title || 'LawQik order';
      const subtitle = state.pending.subtitle || '';
      const summary = summaryMarkup(t, {
        title,
        subtitle,
        extra: p.public_id ? `<p class="tiny muted" style="margin:10px 0 0">Payment reference: <code>${esc(p.public_id)}</code></p>` : '',
      });

      root.innerHTML = `
        <div class="checkout-layout">
          <div class="checkout-panel">
            ${stepper()}
            <h2 style="font-size:1.5rem">${esc(title)}</h2>
            <p class="muted small" style="margin-bottom:22px">${esc(subtitle)}</p>
            ${paymentStepMarkup(t)}
          </div>
          ${summary}
        </div>`;
    }

    function successPanel() {
      const s = state.success;
      const isConsultation = s.kind === 'consultation';
      root.innerHTML = `
        <div class="checkout-panel success-panel">
          <div class="checkout-success-box">
            <div class="success-mark">${icon('check')}</div>
            <span class="badge badge-success mb-1">${icon('shield-check')} Payment verified</span>
            <h2 style="margin-top:10px">${isConsultation ? 'Your consultation is confirmed' : 'Your order is confirmed'}</h2>
            <p class="muted">${esc(s.message || '')}</p>
            <div class="price-box" style="text-align:left;max-width:420px;margin:22px auto">
              <div class="price-line"><span>${esc(s.title || 'Order')}</span><span></span></div>
              ${s.subtitle ? `<div class="price-line"><span class="small">${esc(s.subtitle)}</span><span></span></div>` : ''}
              <div class="price-line is-total"><span>Amount paid</span><strong>${esc(money(s.total, s.currency))}</strong></div>
              <div class="price-line"><span class="small">Payment reference</span><strong class="small" style="font-family:ui-monospace,monospace">${esc(s.paymentPublicId || '—')}</strong></div>
            </div>
            <div class="row" style="justify-content:center">
              <a class="btn btn-navy" href="${isConsultation ? '/dashboard/#consultations' : '/dashboard/#orders'}">${icon('grid')} ${isConsultation ? 'Go to my consultations' : 'View my orders'}</a>
              <a class="btn btn-outline" href="/">Back to home</a>
            </div>
            <p class="tiny muted mt-3">A receipt and updates are available in your dashboard. For a consultation, an advocate will be matched or your appointment slot will be confirmed.</p>
          </div>
        </div>`;
    }

    function emptyPanel() {
      root.innerHTML = `
        <div class="checkout-panel">
          ${window.App.emptyState({
            iconName: 'receipt',
            title: 'Nothing to pay right now',
            text: 'Your checkout session has expired or was already completed. Start a service to create a new order.',
            action: `<div class="row" style="justify-content:center"><a class="btn btn-gold" href="/services/instant-legal-advice/">Talk to a lawyer</a><a class="btn btn-outline" href="/dashboard/#orders">View my orders</a></div>`,
          })}
        </div>`;
    }

    function render() {
      if (state.success) {
        successPanel();
        return;
      }
      if (!pendingKind()) {
        emptyPanel();
        return;
      }
      if (pendingKind() === 'consultation') consultationPanel();
      else serviceOrderPanel();
      bind();
    }

    /* --------------------------- Behaviour -------------------------- */
    async function applyCoupon() {
      const input = $('#couponInput');
      const code = (input ? input.value : '').trim();
      const errBox = $('#couponError');
      clearFormError(errBox);
      if (!code) {
        showFormError(errBox, 'Enter a coupon code first.');
        return;
      }
      const button = $('#couponApply');
      setBusy(button, true);
      try {
        const c = consultation();
        const preview = await api.post('/coupons/validate', { code, consultation_id: c.id });
        state.coupon = preview;
        state.couponCode = code;
        state.couponError = '';
        state.orderError = '';
        toast(`Coupon ${preview.code} applied.`, 'success');
        render();
      } catch (error) {
        showFormError(errBox, gatewayErrorMessage(error));
      } finally {
        setBusy(button, false);
      }
    }

    async function createOrder() {
      if (state.busy) return;
      state.busy = true;
      state.orderError = '';
      render();
      try {
        const c = consultation();
        const payload = { consultation_id: c.id };
        if (state.coupon) payload.coupon_code = state.coupon.code;
        const result = await api.post('/payments/orders', payload, { idempotency: true });
        state.payment = result.payment;
        if (state.payment.status === 'captured' && Number(state.payment.total_minor) === 0) {
          state.success = { kind: pendingKind(), title: state.pending.title || 'Consultation', subtitle: state.pending.subtitle || '',
            total: 0, currency: state.payment.currency, paymentPublicId: state.payment.public_id,
            message: 'Coupon redeemed. Your consultation has been booked.' };
          Pending.clear();
        }
        state.checkout = result.checkout || {};
        state.coupon = null;
        state.busy = false;
        render();
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } catch (error) {
        state.busy = false;
        state.orderError = gatewayErrorMessage(error);
        if (error.code === 'PAYMENT_ORDER_EXISTS' || error.code === 'COUPON_ALREADY_APPLIED' || error.status === 409) {
          /* Ask the customer to reload the order state. */
          state.orderError = `${error.message} Remove the coupon or refresh the page to continue.`;
        }
        render();
      }
    }

    function showPayError(message) {
      state.payError = message;
      const box = $('#payError');
      if (box) {
        box.innerHTML = `${icon('alert-circle')}<span>${esc(message)}</span>`;
        box.classList.add('is-visible');
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    }

    async function verifyPayment(verifyPayload) {
      try {
        const payment = await api.post(`/payments/${state.payment.public_id}/verify`, verifyPayload);
        const p = payment || state.payment;
        const title = state.pending.title || 'LawQik order';
        const subtitle = state.pending.subtitle || '';
        state.success = {
          kind: pendingKind(),
          title,
          subtitle,
          total: Number(p.total_minor || state.payment.total_minor || 0),
          currency: p.currency || state.payment.currency || 'INR',
          paymentPublicId: p.public_id || state.payment.public_id,
          message:
            pendingKind() === 'consultation'
              ? 'Payment received. Your consultation is now active — open your dashboard to continue.'
              : 'Payment received and your order is now being processed. Track progress from your dashboard.',
        };
        Pending.clear();
        render();
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } catch (error) {
        state.paying = false;
        render();
        showPayError(gatewayErrorMessage(error));
      }
    }

    function payManual() {
      if (state.paying) return;
      state.paying = true;
      state.payError = '';
      render();
      const reference = `manual_web_${Date.now().toString(36)}${Math.random().toString(36).slice(2, 8)}`;
      verifyPayment({ provider_payment_id: reference });
    }

    async function payCashfree() {
      if (state.paying) return;
      state.paying = true;
      state.payError = '';
      render();
      const {order_id, checkout_options} = state.checkout;
      try {
        if (!window.Cashfree) {
          await new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://sdk.cashfree.com/js/v3/cashfree.js';
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
          });
        }
        const gateway = window.Cashfree({ mode: checkout_options.mode });
        const result = await gateway.checkout({
          paymentSessionId: checkout_options.payment_session_id, redirectTarget: '_modal',
        });
        if (result?.error) throw new Error('Checkout interrupted');
        await verifyPayment({provider_order_id:order_id, provider_payment_id:order_id});
      } catch {
        state.paying = false;
        render();
        showPayError('Cashfree checkout did not finish. If money was deducted, check your order before retrying.');
      }
    }

    let razorpayLoading = null;
    function loadRazorpay() {
      if (window.Razorpay) return Promise.resolve(window.Razorpay);
      if (razorpayLoading) return razorpayLoading;
      razorpayLoading = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://checkout.razorpay.com/v1/checkout.js';
        script.async = true;
        script.onload = () => (window.Razorpay ? resolve(window.Razorpay) : reject(new Error('unavailable')));
        script.onerror = () => reject(new Error('unavailable'));
        document.head.appendChild(script);
      }).catch((error) => {
        razorpayLoading = null;
        throw error;
      });
      return razorpayLoading;
    }

    async function payRazorpay() {
      if (state.paying) return;
      state.paying = true;
      state.payError = '';
      render();
      let Razorpay;
      try {
        Razorpay = await loadRazorpay();
      } catch {
        state.paying = false;
        render();
        showPayError('The secure Razorpay window could not be loaded. Check your connection and try again.');
        return;
      }
      const descriptor = state.checkout || {};
      const options = { ...(descriptor.checkout_options || {}) };
      options.handler = (response) => {
        verifyPayment({
          provider_payment_id: response.razorpay_payment_id,
          provider_order_id: response.razorpay_order_id,
          signature: response.razorpay_signature,
          method: state.method,
        });
      };
      options.modal = {
        ondismiss: () => {
          state.paying = false;
          render();
          toast('Payment window closed. Your order is saved — you can try again.', 'info');
        },
      };
      try {
        const rzp = new Razorpay(options);
        rzp.on('payment.failed', (response) => {
          const desc = response && response.error ? response.error.description : 'The payment failed.';
          state.paying = false;
          render();
          showPayError(desc || 'The payment failed. Please try again.');
        });
        rzp.open();
      } catch {
        state.paying = false;
        render();
        showPayError('The secure payment window could not be opened. Please try again.');
      }
    }

    function bind() {
      const applyBtn = $('#couponApply');
      if (applyBtn) applyBtn.addEventListener('click', applyCoupon);
      const couponInput = $('#couponInput');
      if (couponInput) {
        couponInput.addEventListener('keydown', (event) => {
          if (event.key === 'Enter') {
            event.preventDefault();
            applyCoupon();
          }
        });
      }
      const removeBtn = $('#couponRemove');
      if (removeBtn) {
        removeBtn.addEventListener('click', () => {
          state.coupon = null;
          state.couponCode = '';
          render();
        });
      }
      const createBtn = $('#createOrderButton');
      if (createBtn) createBtn.addEventListener('click', createOrder);

      $$('input[name="method"]', root).forEach((input) => {
        input.addEventListener('change', () => {
          state.method = input.value;
        });
      });

      const payBtn = $('#payButton');
      if (payBtn) {
        payBtn.addEventListener('click', () => {
          const type = (state.checkout && state.checkout.type) || '';
          if (type === 'manual') payManual();
          else if (type === 'cashfree_order') payCashfree();
          else if (type === 'razorpay_order') payRazorpay();
        });
      }
    }

    render();
  }

  /* Remember which service order a customer order belongs to so the dashboard
     can resume a pending payment for the same order. */
  const SERVICE_LINKS_KEY = 'lawqik.service_links.v1';

  function rememberServiceLink(result) {
    try {
      const serviceOrderId = result && result.service_order && result.service_order.public_id;
      if (!serviceOrderId) return;
      const order = result.drafting_order || result.written_advice_order || result.document_analysis_order || result.order || null;
      const orderId = order && order.public_id;
      if (!orderId) return;
      const links = JSON.parse(localStorage.getItem(SERVICE_LINKS_KEY) || '{}');
      links[orderId] = serviceOrderId;
      const keys = Object.keys(links);
      if (keys.length > 100) delete links[keys[0]];
      localStorage.setItem(SERVICE_LINKS_KEY, JSON.stringify(links));
    } catch {
      /* storage may be unavailable */
    }
  }

  function serviceLink(orderId) {
    if (!orderId) return '';
    try {
      const links = JSON.parse(localStorage.getItem(SERVICE_LINKS_KEY) || '{}');
      return links[orderId] || '';
    } catch {
      return '';
    }
  }

  /* Service pages call this after the API returns {payment, checkout}. */
  function startServiceOrder({ title, subtitle, orderLabel, result, next }) {
    rememberServiceLink(result);
    const pending = window.App.paymentCheckout({
      title,
      subtitle,
      orderLabel,
      payment: result.payment,
      checkout: result.checkout,
    });
    Pending.set(pending);
    window.location.href = next || '/checkout/';
  }

  window.Checkout = { gatewayErrorMessage, gatewayCode, startServiceOrder, serviceLink };

  document.addEventListener('DOMContentLoaded', initCheckoutPage);
})();
