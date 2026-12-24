/* LawQik website — AI Lawyer credit purchase page. */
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
  const { errorText, guestFeeMarkup, feeLines, createCoupon } = window.ServiceKit;

  const FALLBACK_PACKAGES = [
    { code: 'STARTER10', name: 'Starter', credits: 10, price_minor: null, currency: 'INR' },
    { code: 'STANDARD50', name: 'Standard', credits: 50, price_minor: null, currency: 'INR' },
    { code: 'PRO150', name: 'Pro', credits: 150, price_minor: null, currency: 'INR' },
  ];

  function init() {
    window.App.mountChrome({ active: 'services' });
    window.App.initReveal();

    const card = $('#aiCard');
    if (!card) return;

    const state = {
      packages: FALLBACK_PACKAGES.slice(),
      pricesLoaded: false,
      priceError: '',
      balance: null,
      packageCode: 'STANDARD50',
      submitting: false,
    };

    const errorBox = $('#aiError');
    const priceBox = $('#priceBox');
    const submitButton = $('#submitButton');
    const submitLabel = $('#submitLabel');
    const packageTiles = $('#packageTiles');
    const balanceBox = $('#balanceBox');
    const couponBox = $('#couponBox');

    function currentPackage() {
      return state.packages.find((pkg) => pkg.code === state.packageCode) || null;
    }

    function hasPrice() {
      const pkg = currentPackage();
      return !!(pkg && pkg.price_minor !== null && pkg.price_minor !== undefined);
    }

    const coupon = createCoupon({
      service: 'ai_credits',
      amountMinor: () => {
        const pkg = currentPackage();
        return pkg && pkg.price_minor !== null ? Number(pkg.price_minor) : 0;
      },
      onChange: () => renderPrice(),
    });

    /* ---------------------------- Balance ---------------------------- */
    function renderBalance() {
      if (!balanceBox) return;
      if (!Auth.isLoggedIn()) {
        balanceBox.innerHTML = '';
        return;
      }
      if (!state.balance) {
        balanceBox.innerHTML = '';
        return;
      }
      const b = state.balance;
      balanceBox.innerHTML = `<div class="notice notice-navy" style="margin-bottom:20px;align-items:center">
        ${icon('wallet')}
        <span style="flex:1;min-width:0"><strong>${esc(String(b.balance ?? 0))} AI credits available</strong> · ${Number(b.free_questions_remaining || 0)} free question${Number(b.free_questions_remaining || 0) === 1 ? '' : 's'} remaining${b.non_withdrawable ? ' · credits are non-withdrawable' : ''}</span>
        <a class="btn btn-outline btn-sm" href="/dashboard/#ai">Open AI Lawyer</a>
      </div>`;
    }

    /* ----------------------------- Tiles ----------------------------- */
    function renderTiles() {
      const loggedIn = Auth.isLoggedIn();
      packageTiles.innerHTML = state.packages
        .map((pkg) => {
          let price;
          if (pkg.price_minor !== null && pkg.price_minor !== undefined) {
            price = money(Number(pkg.price_minor), pkg.currency || 'INR');
          } else if (!state.pricesLoaded && !state.priceError) {
            price = 'Loading price…';
          } else {
            price = loggedIn ? 'Price unavailable' : 'Sign in to view fee';
          }
          return `<label class="option-tile">
            <input type="radio" name="package" value="${esc(pkg.code)}" ${state.packageCode === pkg.code ? 'checked' : ''}>
            <span class="ot-top">
              <span class="ot-title">${esc(pkg.name || pkg.code)}</span>
              <span class="ot-check">${icon('check')}</span>
            </span>
            <span class="ot-sub"><strong style="color:var(--navy)">${esc(String(pkg.credits))} question${Number(pkg.credits) === 1 ? '' : 's'}</strong></span>
            <span class="ot-sub">${esc(price)}</span>
          </label>`;
        })
        .join('');
    }

    packageTiles.addEventListener('change', (event) => {
      const input = event.target.closest('input[name="package"]');
      if (!input) return;
      state.packageCode = input.value;
      coupon.reset();
      renderCoupon();
      renderPrice();
      clearFormError(errorBox);
    });

    /* ----------------------------- Price ----------------------------- */
    function renderPrice() {
      const loggedIn = Auth.isLoggedIn();
      submitLabel.textContent = loggedIn ? 'Continue to payment' : 'Sign in to continue';
      if (state.priceError && !state.packages.some((pkg) => pkg.price_minor !== null && pkg.price_minor !== undefined)) {
        priceBox.innerHTML = loggedIn
          ? `<div class="price-line"><span>Credit pack</span><span>Unavailable</span></div><p class="hint" style="margin:8px 0 0">${esc(state.priceError)}</p>`
          : guestFeeMarkup();
        return;
      }
      const pkg = currentPackage();
      if (!pkg) {
        priceBox.innerHTML = `<div class="price-line"><span>Loading credit pack prices...</span><span><span class="spinner" style="width:16px;height:16px;border-width:2px"></span></span></div>`;
        return;
      }
      if (!hasPrice()) {
        priceBox.innerHTML = loggedIn
          ? `<div class="price-line"><span>Credit pack</span><span>Unavailable</span></div><p class="hint" style="margin:8px 0 0">${esc(state.priceError || 'This credit pack has no price right now. Refresh the page to try again.')}</p>`
          : guestFeeMarkup();
        return;
      }
      const base = Number(pkg.price_minor);
      const preview = loggedIn ? coupon.preview() : null;
      const discount = preview ? Math.min(base, Number(preview.discount_minor || 0)) : 0;
      const t = {
        base,
        discount,
        tax: 0,
        total: base - discount,
        currency: pkg.currency || 'INR',
      };
      const note = [
        `${pkg.credits} AI Lawyer question${Number(pkg.credits) === 1 ? '' : 's'} — credits are prepaid and non-withdrawable`,
        loggedIn ? '' : 'Sign in or create a free account to continue to payment.',
      ]
        .filter(Boolean)
        .join(' ');
      priceBox.innerHTML = feeLines(t, { taxLabel: 'Taxes', note });
    }

    /* ----------------------------- Coupon ---------------------------- */
    function renderCoupon() {
      if (!couponBox) return;
      if (!Auth.isLoggedIn() || !hasPrice()) {
        couponBox.innerHTML = '';
        return;
      }
      couponBox.innerHTML = coupon.markup();
      coupon.bind(couponBox);
    }

    /* ----------------------------- Submit ---------------------------- */
    submitButton.addEventListener('click', async () => {
      if (state.submitting) return;
      clearFormError(errorBox);

      if (!Auth.isLoggedIn()) {
        window.location.href = loginUrl();
        return;
      }
      const pkg = currentPackage();
      if (!pkg || !hasPrice()) {
        showFormError(errorBox, state.priceError || 'Credit pack prices could not be loaded. Refresh the page to try again.');
        return;
      }

      state.submitting = true;
      setBusy(submitButton, true, '<span class="spinner" style="width:16px;height:16px;border-width:2px"></span> Creating your order…');
      try {
        const payload = { package_code: pkg.code };
        const code = coupon.code();
        if (code) payload.coupon_code = code;
        const result = await api.post('/ai/credits/purchases', payload, { idempotency: true });
        window.Checkout.startServiceOrder({
          title: `AI Lawyer credits — ${pkg.name || pkg.code}`,
          subtitle: `${pkg.credits} AI question${Number(pkg.credits) === 1 ? '' : 's'} · general information only, not advocate advice`,
          orderLabel: 'ai_credits',
          result,
          next: '/checkout/',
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

    /* ------------------------------ Boot ----------------------------- */
    renderTiles();
    renderPrice();
    renderCoupon();

    const loggedIn = Auth.isLoggedIn();
    const packagesRequest = api.get('/ai/credits/packages', { auth: false });
    const balanceRequest = loggedIn ? api.get('/ai/credits/balance').catch(() => null) : Promise.resolve(null);
    Promise.allSettled([packagesRequest, balanceRequest]).then(([packagesRes, balanceRes]) => {
      state.pricesLoaded = true;
      if (packagesRes.status === 'fulfilled' && Array.isArray(packagesRes.value) && packagesRes.value.length) {
        state.packages = packagesRes.value;
        state.priceError = '';
        if (!state.packages.some((pkg) => pkg.code === state.packageCode)) {
          state.packageCode = state.packages[0].code;
        }
      } else if (packagesRes.status === 'rejected') {
        state.priceError = errorText(packagesRes.reason);
      }
      if (balanceRes.status === 'fulfilled' && balanceRes.value) {
        state.balance = balanceRes.value;
        renderBalance();
      }
      renderTiles();
      renderPrice();
      renderCoupon();
    });
  }

  document.addEventListener('DOMContentLoaded', init);
})();
