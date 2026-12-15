(() => {
  const cart = document.querySelector('[data-cart-stock-url]');
  if (!cart) return;
  let saving = false;
  for (const input of cart.querySelectorAll('[data-auto-quantity]')) {
    let delay;
    const save = () => {
      if (saving || !input.checkValidity()) return;
      saving = true;
      input.form.requestSubmit();
    };
    // Wait for the customer to finish typing before saving a quantity like 12.
    input.addEventListener('input', () => {
      clearTimeout(delay);
      delay = setTimeout(save, 600);
    });
    input.addEventListener('change', () => {
      clearTimeout(delay);
      save();
    });
  }
  let checking = false;
  async function checkStock() {
    if (checking || saving || document.hidden) return;
    checking = true;
    try {
      const response = await fetch(cart.dataset.cartStockUrl, {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      if (!response.ok) return;
      const items = await response.json();
      for (const item of items) {
        const row = cart.querySelector(`[data-game-id="${Number(item.id)}"]`);
        if (!row) continue;
        const input = row.querySelector('[data-auto-quantity]');
        input.max = item.stock;
        row.querySelector('[data-stock-count]').textContent = item.stock;
        const warning = row.querySelector('[data-stock-warning]');
        warning.hidden = Number(input.value) <= item.stock;
        warning.textContent =
          item.stock === 0
            ? cart.dataset.stockGone
            : cart.dataset.stockMessage.replace('{stock}', item.stock);
      }
    } catch {
      // Leave the cart as it is and try again on the next stock check.
    } finally {
      checking = false;
    }
  }
  checkStock();
  // Stock can change while the customer is on another tab.
  setInterval(checkStock, 15000);
  document.addEventListener('visibilitychange', checkStock);
  window.addEventListener('focus', checkStock);
})();
