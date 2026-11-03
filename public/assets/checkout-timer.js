// Shows how long the temporary checkout stock hold has left.
(() => {
  const timer = document.querySelector('[data-checkout-timer]');
  if (!timer) return;
  const end = Date.now() + Number(timer.dataset.seconds) * 1000;
  const tick = () => {
    const remaining = Math.max(0, Math.ceil((end - Date.now()) / 1000));
    timer.querySelector('[data-time-left]').textContent =
      `${Math.floor(remaining / 60)}:${String(remaining % 60).padStart(2, '0')}`;
    if (!remaining) window.location.replace(timer.dataset.expiryUrl);
  };
  tick();
  setInterval(tick, 1000);
  document.addEventListener('visibilitychange', tick);
  window.addEventListener('pageshow', tick);
})();
