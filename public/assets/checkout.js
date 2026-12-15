'use strict';
const sameBilling = document.getElementById('billing-same');
if (sameBilling) {
  const billing = document.getElementById('billing-fields');
  const updateBilling = () => {
    billing.disabled = sameBilling.checked;
    billing.hidden = sameBilling.checked;
  };
  sameBilling.addEventListener('change', updateBilling);
  updateBilling();
}
for (const picker of document.querySelectorAll('.address-picker')) {
  for (const key of ['address', 'city', 'province', 'postal']) {
    picker
      .querySelector(`[name="${picker.dataset.prefix}${key}"]`)
      .addEventListener('input', () => {
        picker.querySelector(`[name="${picker.dataset.prefix}place_id"]`).value = '';
      });
  }
  const search = picker.querySelector('.address-search');
  if (!search) continue;
  const button = picker.querySelector('.address-search-button');
  const results = picker.querySelector('.address-results');
  const message = picker.querySelector('.address-message');
  let version = 0;
  // Once the search changes, the previous address and place ID no longer match.
  const clear = () => {
    version++;
    results.replaceChildren();
    for (const key of ['address', 'city', 'province', 'postal', 'place_id'])
      picker.querySelector(`[name="${picker.dataset.prefix}${key}"]`).value = '';
  };
  search.addEventListener('input', clear);
  // Enter should look up the address before it submits the whole checkout form.
  search.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      button.click();
    }
  });
  async function call(mode, data) {
    const body = new URLSearchParams({
      ...data,
      slot: picker.dataset.slot,
      csrf: picker.closest('form').querySelector('[name="csrf"]').value,
    });
    const response = await fetch(picker.dataset.endpoint + '/' + mode, {
      method: 'POST',
      body,
      headers: { Accept: 'application/json' },
    });
    const payload = await response.json();
    if (!response.ok) throw new Error(payload.error || picker.dataset.error);
    return payload;
  }
  button.addEventListener('click', async () => {
    clear();
    const current = version;
    button.disabled = true;
    message.textContent = '';
    try {
      const items = await call('search', { q: search.value });
      if (current !== version) return;
      if (!items.length) message.textContent = picker.dataset.empty;
      for (const item of items) {
        const select = document.createElement('button');
        select.type = 'button';
        select.className = 'button outline small';
        select.textContent = item.label;
        select.addEventListener('click', async () => {
          const selection = ++version;
          results.replaceChildren();
          try {
            const address = await call('select', { id: item.id });
            if (selection !== version) return;
            for (const key of ['address', 'city', 'province', 'postal', 'place_id'])
              picker.querySelector(`[name="${picker.dataset.prefix}${key}"]`).value = address[key];
            search.value = item.label;
          } catch (e) {
            message.textContent = e.message || picker.dataset.error;
          }
        });
        results.append(select);
      }
    } catch (e) {
      message.textContent = e.message || picker.dataset.error;
    } finally {
      button.disabled = false;
    }
  });
}
