const locationEditor = document.querySelector('[data-location-editor]');
const dates = locationEditor.querySelector('[data-special-dates]');
// Keep counting after a row is removed so two dates never share a form field.
let nextRow = locationEditor.querySelectorAll('.hours-row').length;

function setClosed(row) {
  const closed = row.querySelector('[type="checkbox"]').checked;
  for (const input of row.querySelectorAll('[type="time"]')) {
    input.disabled = closed;
    input.required = !closed;
  }
}

locationEditor.querySelectorAll('.hours-row').forEach(setClosed);
locationEditor.addEventListener('change', event => {
  const row = event.target.closest('.hours-row');
  if (row) setClosed(row);
});

locationEditor.querySelector('[data-add-date]').addEventListener('click', () => {
  const row = document.querySelector('#special-date').content.firstElementChild.cloneNode(true);
  for (const field of row.querySelectorAll('[name]')) {
    field.name = field.name.replace('INDEX', nextRow);
  }
  nextRow++;
  dates.append(row);
  setClosed(row);
  row.querySelector('[type="date"]').focus();
});

dates.addEventListener('click', event => {
  if (event.target.matches('[data-remove-date]')) event.target.closest('.hours-row').remove();
});
