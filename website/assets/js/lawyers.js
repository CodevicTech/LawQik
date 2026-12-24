/* LawQik website — advocate directory. */
(() => {
  'use strict';

  const { api, Auth, $, $$, esc, icon, debounce, loadCatalog, lawyerCard, bindSaveButtons, emptyState, initReveal } = window.App;

  const PER_PAGE = 6;
  const FILTER_KEYS = [
    'search',
    'category_id',
    'subcategory_id',
    'state_id',
    'city_id',
    'language_code',
    'min_experience_years',
    'min_rating',
    'sort',
  ];

  function init() {
    window.App.mountChrome({ active: 'lawyers' });
    initReveal();

    const grid = $('#lawyerGrid');
    if (!grid) return;

    const el = {
      search: $('#fSearch'),
      category: $('#fCategory'),
      subcategory: $('#fSubcategory'),
      state: $('#fState'),
      city: $('#fCity'),
      language: $('#fLanguage'),
      experience: $('#fExperience'),
      rating: $('#fRating'),
      sort: $('#fSort'),
      clear: $('#clearFilters'),
      count: $('#resultCount'),
      pagination: $('#pagination'),
    };

    const state = {
      catalog: null,
      filters: {
        search: '',
        category_id: '',
        subcategory_id: '',
        state_id: '',
        city_id: '',
        language_code: '',
        min_experience_years: '',
        min_rating: '',
        sort: 'rating',
      },
      page: 1,
      seq: 0,
      loading: false,
    };

    /* ----------------------------- URL sync -------------------------- */
    function readUrl() {
      const params = new URLSearchParams(window.location.search);
      FILTER_KEYS.forEach((key) => {
        const value = params.get(key);
        if (value !== null && value !== '') state.filters[key] = value;
      });
      if (!['rating', 'experience'].includes(state.filters.sort)) state.filters.sort = 'rating';
      const page = Number(params.get('page') || 1);
      state.page = Number.isFinite(page) && page >= 1 ? Math.floor(page) : 1;
    }

    function writeUrl() {
      const params = new URLSearchParams();
      FILTER_KEYS.forEach((key) => {
        const value = state.filters[key];
        if (value !== '' && value !== null && value !== undefined) params.set(key, value);
      });
      if (state.page > 1) params.set('page', String(state.page));
      const qs = params.toString();
      const url = `${window.location.pathname}${qs ? `?${qs}` : ''}`;
      window.history.replaceState(null, '', url);
    }

    /* ----------------------------- Catalog --------------------------- */
    function fillCategories() {
      const catalog = state.catalog || {};
      const categories = catalog.categories || [];
      el.category.innerHTML =
        '<option value="">All practice areas</option>' +
        categories.map((cat) => `<option value="${esc(cat.id)}">${esc(cat.name)}</option>`).join('');
      el.category.value = String(state.filters.category_id || '');
      if (el.category.value !== String(state.filters.category_id || '')) el.category.value = '';
    }

    function fillSubcategories() {
      const catalog = state.catalog || {};
      const categories = catalog.categories || [];
      const catId = String(state.filters.category_id || '');
      let html = '<option value="">All specialisations</option>';
      let available = [];

      if (catId) {
        const category = categories.find((cat) => String(cat.id) === catId);
        available = (category && category.subcategories) || [];
        html += available.map((sub) => `<option value="${esc(sub.id)}">${esc(sub.name)}</option>`).join('');
      } else {
        categories.forEach((category) => {
          const subs = category.subcategories || [];
          if (!subs.length) return;
          html += `<optgroup label="${esc(category.name)}">`;
          html += subs.map((sub) => `<option value="${esc(sub.id)}">${esc(sub.name)}</option>`).join('');
          html += '</optgroup>';
          available = available.concat(subs);
        });
      }

      if (state.filters.subcategory_id && !available.some((sub) => String(sub.id) === String(state.filters.subcategory_id))) {
        state.filters.subcategory_id = '';
      }
      el.subcategory.innerHTML = html;
      el.subcategory.disabled = !available.length;
      el.subcategory.value = String(state.filters.subcategory_id || '');
    }

    function fillStates() {
      const states = (state.catalog && state.catalog.states) || [];
      el.state.innerHTML =
        '<option value="">All states</option>' + states.map((s) => `<option value="${esc(s.id)}">${esc(s.name)}</option>`).join('');
      el.state.value = String(state.filters.state_id || '');
      if (el.state.value !== String(state.filters.state_id || '')) el.state.value = '';
    }

    function fillCities() {
      const cities = (state.catalog && state.catalog.cities) || [];
      const states = (state.catalog && state.catalog.states) || [];
      const stateNames = Object.fromEntries(states.map((s) => [String(s.id), s.name]));
      const stateId = String(state.filters.state_id || '');
      const list = stateId ? cities.filter((city) => String(city.state_id) === stateId) : cities;

      if (state.filters.city_id && !list.some((city) => String(city.id) === String(state.filters.city_id))) {
        state.filters.city_id = '';
      }
      el.city.innerHTML =
        '<option value="">All cities</option>' +
        list
          .map((city) => {
            const suffix = !stateId && stateNames[String(city.state_id)] ? ` (${stateNames[String(city.state_id)]})` : '';
            return `<option value="${esc(city.id)}">${esc(city.name)}${esc(suffix)}</option>`;
          })
          .join('');
      el.city.disabled = !list.length;
      el.city.value = String(state.filters.city_id || '');
    }

    function fillLanguages() {
      const languages = (state.catalog && state.catalog.languages) || [];
      el.language.innerHTML =
        '<option value="">Any language</option>' +
        languages.map((lang) => `<option value="${esc(lang.code)}">${esc(lang.name)}</option>`).join('');
      el.language.value = String(state.filters.language_code || '');
      if (el.language.value !== String(state.filters.language_code || '')) el.language.value = '';
    }

    function hydrateControls() {
      el.search.value = state.filters.search || '';
      el.experience.value = String(state.filters.min_experience_years || '');
      el.rating.value = String(state.filters.min_rating || '');
      el.sort.value = state.filters.sort || 'rating';
      fillCategories();
      fillSubcategories();
      fillStates();
      fillCities();
      fillLanguages();
    }

    /* ------------------------------ Render --------------------------- */
    function renderSkeletons() {
      grid.innerHTML = Array.from({ length: 4 })
        .map(() => '<div class="skeleton skeleton-card" style="height:250px"></div>')
        .join('');
      el.pagination.innerHTML = '';
      el.count.textContent = 'Finding advocates…';
    }

    function renderPagination(meta) {
      const current = Number(meta.current_page || state.page || 1);
      const last = Number(meta.last_page || 1);
      if (last <= 1) {
        el.pagination.innerHTML = '';
        return;
      }
      const pages = [];
      const start = Math.max(1, Math.min(current - 2, last - 4));
      const end = Math.min(last, Math.max(start + 4, 1));
      for (let i = start; i <= end; i += 1) pages.push(i);

      el.pagination.innerHTML = `
        <button type="button" data-page="${current - 1}" ${current <= 1 ? 'disabled' : ''} aria-label="Previous page">${icon('chevron-left')}</button>
        ${pages.map((p) => `<button type="button" data-page="${p}" class="${p === current ? 'is-active' : ''}" aria-label="Page ${p}" ${p === current ? 'aria-current="page"' : ''}>${p}</button>`).join('')}
        <button type="button" data-page="${current + 1}" ${current >= last ? 'disabled' : ''} aria-label="Next page">${icon('chevron-right')}</button>`;

      $$('button[data-page]', el.pagination).forEach((button) => {
        button.addEventListener('click', () => {
          const page = Number(button.dataset.page);
          if (!page || page === current || page < 1 || page > last) return;
          state.page = page;
          writeUrl();
          load();
          const top = $('.directory-toolbar');
          if (top) top.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
      });
    }

    function renderResults(result) {
      const rows = (result && Array.isArray(result.data) && result.data) || [];
      const meta = (result && result.meta) || {};
      const total = Number(meta.total ?? rows.length);
      state.page = Number(meta.current_page || state.page || 1);

      const hasFilters = FILTER_KEYS.some((key) => key !== 'sort' && state.filters[key] !== '' && state.filters[key] !== null);
      el.count.innerHTML = `<strong>${total}</strong> verified advocate${total === 1 ? '' : 's'} found${hasFilters ? ' matching your filters' : ''}`;

      if (!rows.length) {
        grid.innerHTML = emptyState({
          iconName: 'users',
          title: 'No advocates match these filters',
          text: 'Try widening your search — remove a filter or two, or browse all practice areas.',
          action: '<button class="btn btn-navy" type="button" id="emptyClear">Clear all filters</button>',
        });
        const emptyBtn = $('#emptyClear');
        if (emptyBtn) emptyBtn.addEventListener('click', clearAll);
        el.pagination.innerHTML = '';
        return;
      }

      grid.innerHTML = rows.map((lawyer) => lawyerCard(lawyer)).join('');
      bindSaveButtons(grid);
      renderPagination(meta);
    }

    async function load() {
      const seq = ++state.seq;
      renderSkeletons();
      const query = { page: state.page, per_page: PER_PAGE, sort: state.filters.sort || 'rating' };
      FILTER_KEYS.forEach((key) => {
        if (key === 'sort') return;
        const value = state.filters[key];
        if (value !== '' && value !== null && value !== undefined) query[key] = key === 'search' ? String(value).trim() : value;
      });
      if (query.search === '') delete query.search;

      try {
        const result = await api.get('/lawyers/search', { auth: Auth.isLoggedIn(), query });
        if (seq !== state.seq) return;
        state.loading = false;
        renderResults(result);
      } catch (error) {
        if (seq !== state.seq) return;
        state.loading = false;
        el.count.textContent = 'Search unavailable';
        grid.innerHTML = emptyState({
          iconName: 'alert-circle',
          title: 'We could not load advocates right now',
          text: error.message || 'Please check your connection and try again.',
          action: '<button class="btn btn-navy" type="button" id="retrySearch">Try again</button>',
        });
        const retry = $('#retrySearch');
        if (retry) retry.addEventListener('click', load);
        el.pagination.innerHTML = '';
      }
    }

    function applyChange() {
      state.page = 1;
      writeUrl();
      load();
    }

    function clearAll() {
      state.filters = {
        search: '',
        category_id: '',
        subcategory_id: '',
        state_id: '',
        city_id: '',
        language_code: '',
        min_experience_years: '',
        min_rating: '',
        sort: 'rating',
      };
      state.page = 1;
      hydrateControls();
      writeUrl();
      load();
    }

    /* ------------------------------ Events --------------------------- */
    const debouncedSearch = debounce(() => {
      const value = el.search.value.trim();
      if (value === state.filters.search) return;
      state.filters.search = value;
      applyChange();
    }, 350);

    el.search.addEventListener('input', debouncedSearch);
    el.search.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        state.filters.search = el.search.value.trim();
        applyChange();
      }
    });

    el.category.addEventListener('change', () => {
      state.filters.category_id = el.category.value;
      state.filters.subcategory_id = '';
      fillSubcategories();
      applyChange();
    });

    el.subcategory.addEventListener('change', () => {
      state.filters.subcategory_id = el.subcategory.value;
      applyChange();
    });

    el.state.addEventListener('change', () => {
      state.filters.state_id = el.state.value;
      state.filters.city_id = '';
      fillCities();
      applyChange();
    });

    el.city.addEventListener('change', () => {
      state.filters.city_id = el.city.value;
      applyChange();
    });

    el.language.addEventListener('change', () => {
      state.filters.language_code = el.language.value;
      applyChange();
    });

    el.experience.addEventListener('change', () => {
      state.filters.min_experience_years = el.experience.value;
      applyChange();
    });

    el.rating.addEventListener('change', () => {
      state.filters.min_rating = el.rating.value;
      applyChange();
    });

    el.sort.addEventListener('change', () => {
      state.filters.sort = el.sort.value === 'experience' ? 'experience' : 'rating';
      applyChange();
    });

    el.clear.addEventListener('click', clearAll);

    /* ------------------------------ Boot ----------------------------- */
    readUrl();
    hydrateControls();
    load();

    loadCatalog()
      .then((catalog) => {
        state.catalog = catalog;
        hydrateControls();
      })
      .catch(() => {
        /* Filters that depend on the catalogue stay disabled; search still works. */
      });
  }

  document.addEventListener('DOMContentLoaded', init);
})();
