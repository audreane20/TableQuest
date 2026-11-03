(() => {
  const form = document.querySelector('[data-admin-booking]');
  if (!form) return;
  const field = (name) => form.elements.namedItem(name);
  const results = form.querySelector('[data-customer-results]');
  const message = form.querySelector('[data-time-message]');
  let customerVersion = 0,
    timeVersion = 0,
    timer;
  const get = async (kind, params) => {
    const response = await fetch(
      `${form.dataset.optionsUrl}/${kind}?${new URLSearchParams(params)}`,
      { headers: { Accept: 'application/json' } }
    );
    if (!response.ok || !response.headers.get('content-type')?.includes('application/json'))
      throw new Error();
    return response.json();
  };
  for (const name of ['name', 'email', 'phone']) {
    field(name).addEventListener('input', () => {
      field('user_id').value = '';
      const version = ++customerVersion;
      clearTimeout(timer);
      results.replaceChildren();
      const q = field(name).value.trim();
      if (q.length < 2) return;
      timer = setTimeout(async () => {
        try {
          const customers = await get('customers', { q });
          if (version !== customerVersion) return;
          results.replaceChildren();
          if (!customers.length) results.textContent = form.dataset.noCustomers;
          for (const customer of customers) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'button outline small';
            button.textContent = `${customer.name} · ${customer.email} · ${customer.phone || ''}`;
            button.addEventListener('click', () => {
              ++customerVersion;
              for (const key of ['name', 'email', 'phone']) field(key).value = customer[key] || '';
              field('user_id').value = customer.id;
              results.textContent = `${customer.name} · ${customer.email} ✓`;
            });
            results.append(button);
          }
        } catch {
          if (version === customerVersion) results.textContent = form.dataset.error;
        }
      }, 250);
    });
  }
  async function loadTimes() {
    const version = ++timeVersion;
    const time = field('time');
    const selected = time.value || time.dataset.selected;
    time.dataset.selected = '';
    time.replaceChildren(new Option('', ''));
    time.disabled = true;
    message.textContent = '';
    if (!field('date').value) return;
    message.textContent = form.dataset.loading;
    const params = {};
    for (const key of ['date', 'location_id', 'seating', 'guests']) params[key] = field(key).value;
    if (form.dataset.recordId !== 'new') params.id = form.dataset.recordId;
    try {
      const times = await get('times', params);
      if (version !== timeVersion) return;
      for (const slot of times) time.add(new Option(slot, slot));
      if (times.includes(selected)) time.value = selected;
      time.disabled = !times.length;
      message.textContent = times.length ? '' : form.dataset.empty;
    } catch {
      if (version === timeVersion) message.textContent = form.dataset.error;
    }
  }
  for (const key of ['date', 'location_id', 'seating', 'guests'])
    field(key).addEventListener('change', loadTimes);
  form.addEventListener('submit', (event) => {
    if (field('time').disabled || !field('time').value) {
      event.preventDefault();
      message.textContent = form.dataset.empty;
    }
  });
  loadTimes();
})();
