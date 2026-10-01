const booking = document.querySelector('#booking-form');
if (booking) {
  const location = booking.elements.location_id;
  const seating = booking.elements.seating;
  const result = document.querySelector('#availability-result');
  const check = document.querySelector('#check-availability');
  let version = 0;
  function refresh() {
    version++;
    const patio = location.selectedOptions[0].dataset.patio === '1';
    seating.querySelector('[value="outdoor"]').disabled = !patio;
    if (!patio) seating.value = 'indoor';
    document.querySelector('.weather').hidden = seating.value !== 'outdoor';
    result.textContent = '';
  }
  booking.addEventListener('change', refresh);
  refresh();
  check.addEventListener('click', async () => {
    if (!booking.elements.date.reportValidity()) return;
    const requestVersion = version;
    check.disabled = true;
    const query = new URLSearchParams({location: location.value, seating: seating.value, date: booking.elements.date.value, time: booking.elements.time.value});
    try {
      const response = await fetch(`${booking.dataset.api}?${query}`);
      const data = await response.json();
      if (requestVersion === version) result.textContent = response.ok ? `${booking.dataset.available}: ${data.available}` : booking.dataset.invalid;
    } catch {
      if (requestVersion === version) result.textContent = booking.dataset.error;
    } finally { check.disabled = false; }
  });
}
