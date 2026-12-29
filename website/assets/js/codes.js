document.addEventListener('DOMContentLoaded', () => {
  const { api, mountChrome } = window.App;
  mountChrome({ active: 'codes' });
  const form = document.querySelector('#codeSearch');
  const status = document.querySelector('#searchStatus');
  const results = document.querySelector('#sections');
  const more = document.querySelector('#moreCodes');
  let query, page, request = 0;

  async function search(next) {
    const id = ++request;
    more.hidden = true;
    status.textContent = 'Searching…';
    if (next === 1) results.replaceChildren();
    try {
      const data = await api.get('/community/codes', { auth: false, query: { ...query, page: next } });
      if (request !== id) return;
      for (const section of data.sections) {
        const row = document.createElement('details');
        const title = document.createElement('summary');
        const body = document.createElement('p');
        title.textContent = 'Preview';
        body.textContent = section.body;
        row.open = data.sections.length === 1 && next === 1;
        const link = document.createElement('a');
        link.href = '/bns-bnss-search/' + section.title.toLowerCase().replace(' section ', '/section-') + '/';
        link.textContent = section.title + ' →';
        title.prepend(link);
        row.append(title, body);
        results.append(row);
      }
      page = next;
      more.hidden = !data.more;
      status.textContent = results.childElementCount
        ? results.childElementCount + (results.childElementCount === 1 ? ' section shown' : ' sections shown')
        : 'No matching sections. Try another number or keyword.';
    } catch {
      if (request !== id) return;
      status.textContent = 'Could not load sections. Please try again.';
      more.hidden = next === 1;
    }
  }

  form.addEventListener('submit', event => {
    event.preventDefault();
    const q = form.elements.q.value.trim();
    if (!q) {
      form.elements.q.value = '';
      form.reportValidity();
      return;
    }
    query = { q, act: form.elements.act.value };
    search(1);
  });
  more.addEventListener('click', () => search(page + 1));
});
