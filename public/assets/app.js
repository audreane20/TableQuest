// Refresh prices and stock when customers return to the shop with the back button.
const catalog = document.querySelector('[data-games-api]');
if (catalog) {
  const french = document.documentElement.lang === 'fr';
  const detailStock = catalog.querySelector('[data-game-stock]');
  const detailPrice = catalog.querySelector('.price');
  const price = new Intl.NumberFormat(french ? 'fr-CA' : 'en-US', {
    minimumFractionDigits: 2, maximumFractionDigits: 2,
  });
  window.addEventListener('pageshow', async () => {
    try {
      const response = await fetch(catalog.dataset.gamesApi, {
        headers: { Accept: 'application/json' }, cache: 'no-store',
      });
      if (!response.ok && !(detailStock && response.status === 404)) return;
      const data = response.ok ? await response.json() : [];
      const games = Array.isArray(data) ? data : [data];
      const byId = new Map(games.map(game => [game.id, game]));
      for (const card of catalog.querySelectorAll('[data-game-id]')) {
        const game = byId.get(Number(card.dataset.gameId));
        const available = game && game.stock > 0;
        const stock = card.querySelector('.stock');
        const unit = game?.stock === 1 ? catalog.dataset.stockOne : catalog.dataset.stock;
        stock.textContent = available ? game.stock + ' ' + unit : catalog.dataset.soldOut;
        stock.classList.toggle('sold-out', !available);
        card.querySelector('.game-card-bottom button').disabled = !available;
        if (detailStock) detailStock.textContent = stock.textContent;
        if (!game) continue;
        const amount = price.format(game.priceCents / 100);
        const label = french ? amount + ' $' : '$' + amount;
        card.querySelector('.game-card-title strong').textContent = label;
        if (detailPrice) detailPrice.textContent = label;
      }
    } catch {
      // Keep the prices and stock PHP rendered if the refresh fails.
    }
  });
}

const booking = document.querySelector('#booking-form');
if (booking) {
  const location = booking.elements.location_id;
  const seating = booking.elements.seating;
  const result = document.querySelector('#availability-result');
  const check = document.querySelector('#check-availability');
  const hoursLabel = booking.querySelector('[data-booking-hours]');
  const time = booking.elements.time;
  const starts = Array.from(time.options, option => option.value);
  function refreshHours() {
    // The admin form gets its time options directly from the reservation model.
    if (!hoursLabel) return;
    const date = booking.elements.date.value;
    const schedule = JSON.parse(location.selectedOptions[0].dataset.hours);
    const day = date && (new Date(date + 'T12:00:00').getDay() || 7);
    const hours = date && (schedule[date] || schedule[day] || JSON.parse(booking.dataset.week)[day]);
    const slots = starts.filter(start => {
      if (!hours) return true;
      const end = (parseInt(start, 10) + 2) + ':00';
      return hours[0] && start >= hours[0] && end <= hours[1];
    });
    const selected = time.value;
    time.replaceChildren(...slots.map(slot => new Option(slot, slot)));
    if (slots.includes(selected)) time.value = selected;
    time.disabled = !slots.length;
    check.disabled = time.disabled;
    booking.querySelector('[data-reserve]').disabled = time.disabled;
    const note = schedule[date] ? booking.dataset.special + ': ' : '';
    hoursLabel.textContent = hours
      ? ' — ' + note + (hours[0] ? hours.join(' – ') : booking.dataset.closed) : '';
  }
  let version = 0;
  function refresh() {
    version++;
    // Switch back to indoor seating when the new location has no patio.
    const patio = location.selectedOptions[0]?.dataset.patio === '1';
    seating.querySelector('[value="outdoor"]').disabled = !patio;
    if (!patio) seating.value = 'indoor';
    const preference = booking.elements.seating_preference;
    preference.disabled = seating.value === 'outdoor';
    if (preference.disabled) preference.value = 'none';
    result.textContent = '';
    result.classList.remove('is-error');
    refreshHours();
    if (hoursLabel && time.disabled) {
      result.textContent = booking.dataset.empty;
      result.classList.add('is-error');
    }
  }
  booking.addEventListener('change', refresh);
  refresh();
  const weather = booking.querySelector('.weather');
  const forecast = booking.querySelector('#weather-result');
  let weatherRequest;
  let weatherVersion = 0;
  let weatherKey = '';
  const french = weather.dataset.language === 'fr';
  const weatherDays = booking.querySelector('#weather-days');
  function friendlyDate(value) {
    const date = new Date(`${value}T12:00:00`);
    if (french)
      return date.toLocaleDateString('fr-CA', { weekday: 'short', month: 'long', day: 'numeric' });
    const day = date.getDate();
    const suffix =
      day % 100 >= 11 && day % 100 <= 13 ? 'th' : { 1: 'st', 2: 'nd', 3: 'rd' }[day % 10] || 'th';
    return `${date.toLocaleDateString('en-CA', { weekday: 'short' })}, ${date.toLocaleDateString('en-CA', { month: 'long' })} ${day}${suffix}`;
  }
  function renderDays(data) {
    weatherDays.replaceChildren();
    for (const day of data.days) {
      const card = document.createElement('article');
      card.className = `weather-day${day.selected ? ' is-selected' : ''}`;
      card.setAttribute('role', 'listitem');
      const add = (tag, text, className = '') => {
        const element = document.createElement(tag);
        element.textContent = text;
        element.className = className;
        card.append(element);
        return element;
      };
      add(
        'span',
        day.selected ? (french ? 'Votre réservation' : 'Your reservation') : '\u00a0',
        'weather-day-label'
      );
      add('time', friendlyDate(day.date), 'weather-day-date').dateTime = day.date;
      if (day.status === 'available') {
        const code = day.dailyWeatherCode ?? day.weatherCode;
        const icon =
          code === 0
            ? '☀️'
            : [1, 2].includes(code)
              ? '🌤️'
              : code === 3
                ? '☁️'
                : [45, 48].includes(code)
                  ? '🌫️'
                  : [71, 73, 75, 77, 85, 86].includes(code)
                    ? '🌨️'
                    : code >= 95
                      ? '⛈️'
                      : '🌧️';
        const iconElement = add('span', icon, 'weather-day-icon');
        iconElement.setAttribute('aria-hidden', 'true');
        if ([51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82].includes(code)) {
          iconElement.replaceChildren();
          const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
          svg.setAttribute('viewBox', '0 0 64 64');
          svg.setAttribute('width', '48');
          svg.setAttribute('height', '48');
          const cloud = document.createElementNS(svg.namespaceURI, 'path');
          cloud.setAttribute('d', 'M17 36a11 11 0 1 1 1-22 15 15 0 0 1 28 3 10 10 0 1 1 1 19Z');
          cloud.setAttribute('fill', '#8fa5ae');
          svg.append(cloud);
          const drops = [65, 67, 82].includes(code) ? 5 : 3;
          for (let index = 0; index < drops; index++) {
            const drop = document.createElementNS(svg.namespaceURI, 'line');
            const x = 32 + (index - (drops - 1) / 2) * 8;
            drop.setAttribute('x1', x);
            drop.setAttribute('x2', x - 3);
            drop.setAttribute('y1', '43');
            drop.setAttribute('y2', drops === 5 ? '54' : '50');
            drop.setAttribute('stroke', '#338bad');
            drop.setAttribute('stroke-width', '3');
            drop.setAttribute('stroke-linecap', 'round');
            svg.append(drop);
          }
          iconElement.append(svg);
        }
        const formatTime = (value) =>
          new Date(`2000-01-01T${value}`).toLocaleTimeString(french ? 'fr-CA' : 'en-CA', {
            hour: 'numeric',
            minute: '2-digit',
          });
        const endTime = `${String(Number(data.time.slice(0, 2)) + 2).padStart(2, '0')}:00`;
        add('span', `${formatTime(data.time)}–${formatTime(endTime)}`, 'weather-day-condition');
        // Use the temperatures during the two-hour booking instead of the whole day's high and low.
        if (Number.isFinite(day.reservationLowC) && Number.isFinite(day.reservationHighC)) {
          const average = (day.reservationLowC + day.reservationHighC) / 2;
          add('strong', `${Math.round(average)} °C`, 'weather-day-temperature');
        } else
          add(
            'span',
            french ? 'Min / max indisponibles' : 'Low / high unavailable',
            'weather-day-condition'
          );
        add('span', condition(code), 'weather-day-condition');
        if (Number.isFinite(day.dailyPrecipitationProbability))
          add(
            'span',
            `${day.dailyPrecipitationProbability}% ${french ? 'précipitations' : 'precipitation'}`,
            'weather-day-rain'
          );
        const details = add('div', '', 'weather-hourly');
        const heading = document.createElement('strong');
        heading.textContent = french ? 'Précipitations' : 'Precipitation';
        details.append(heading);
        const note = document.createElement('p');
        note.textContent = french ? 'Probabilité par heure' : 'Hourly chance';
        details.append(note);
        const graph = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        graph.setAttribute('viewBox', '30 24 148 90');
        graph.setAttribute('preserveAspectRatio', 'none');
        graph.setAttribute('class', 'weather-graph');
        graph.setAttribute('role', 'img');
        const hours = day.hours ?? [];
        graph.setAttribute(
          'aria-label',
          `${note.textContent}: ${hours.map((hour) => `${formatTime(hour.time)}: ${Number.isFinite(hour.precipitationProbability) ? `${hour.precipitationProbability}%` : french ? 'indisponible' : 'unavailable'}`).join(', ')}`
        );
        const draw = (tag, attributes, text) => {
          const element = document.createElementNS('http://www.w3.org/2000/svg', tag);
          for (const [key, value] of Object.entries(attributes)) element.setAttribute(key, value);
          if (text !== undefined) element.textContent = text;
          graph.append(element);
        };
        for (const percent of [0, 50, 100]) {
          const y = 112 - percent * 0.8;
          draw('line', { x1: 30, x2: 176, y1: y, y2: y, class: 'weather-graph-grid' });
        }
        // Each hour gets six pixels. A 100% chance of rain fills the 80-pixel chart.
        hours.forEach((hour) => {
          const startHour = Number(hour.time.slice(0, 2));
          const x = 32 + startHour * 6;
          const valid = Number.isFinite(hour.precipitationProbability);
          const chance = valid ? Math.max(0, Math.min(100, hour.precipitationProbability)) : null;
          if (valid) {
            draw('rect', {
              x,
              y: 112 - chance * 0.8,
              width: 5,
              height: Math.max(0.5, chance * 0.8),
              rx: 1,
              class: 'weather-graph-bar',
            });
            const title = document.createElementNS('http://www.w3.org/2000/svg', 'title');
            title.textContent = `${formatTime(hour.time)}: ${chance}%`;
            graph.lastChild.append(title);
          } else
            draw(
              'text',
              { x: x + 2, y: 106, 'text-anchor': 'middle', class: 'weather-graph-axis' },
              '-'
            );
        });
        const chart = document.createElement('div');
        chart.className = 'weather-chart';
        const yLabels = document.createElement('div');
        yLabels.className = 'weather-chart-y';
        yLabels.setAttribute('aria-hidden', 'true');
        for (const value of ['100%', '50%', '0%']) {
          const label = document.createElement('span');
          label.textContent = value;
          yLabels.append(label);
        }
        const xLabels = document.createElement('div');
        xLabels.className = 'weather-chart-x';
        xLabels.setAttribute('aria-hidden', 'true');
        for (const hour of [0, 6, 12, 18, 24]) {
          const label = document.createElement('span');
          label.textContent = french
            ? `${hour} h`
            : { 0: '12a', 6: '6a', 12: '12p', 18: '6p', 24: '12a' }[hour];
          xLabels.append(label);
        }
        chart.append(yLabels, graph, xLabels);
        details.append(chart);
      } else {
        add('span', '-', 'weather-day-icon').setAttribute('aria-hidden', 'true');
        add(
          'span',
          day.status === 'past'
            ? french
              ? 'Date passée'
              : 'Past date'
            : day.status === 'unavailable'
              ? french
                ? 'Indisponible'
                : 'Unavailable'
              : french
                ? 'Pas encore disponible'
                : 'Not available yet',
          'weather-day-condition'
        );
      }
      weatherDays.append(card);
    }
    weatherDays.hidden = false;
    forecast.textContent = `${data.area}${french ? ' : ' : ': '}${french ? 'Prévisions pour la journée' : 'Daily forecast'}`;
  }
  function condition(code) {
    const rainLabels = {
      51: ['Light drizzle', 'Bruine légère'],
      53: ['Drizzle', 'Bruine'],
      55: ['Heavy drizzle', 'Bruine forte'],
      56: ['Light freezing drizzle', 'Bruine verglaçante légère'],
      57: ['Heavy freezing drizzle', 'Bruine verglaçante forte'],
      61: ['Light rain', 'Pluie légère'],
      63: ['Moderate rain', 'Pluie modérée'],
      65: ['Heavy rain', 'Forte pluie'],
      66: ['Light freezing rain', 'Pluie verglaçante légère'],
      67: ['Heavy freezing rain', 'Forte pluie verglaçante'],
      80: ['Light rain showers', 'Averses légères'],
      81: ['Moderate rain showers', 'Averses modérées'],
      82: ['Heavy rain showers', 'Fortes averses'],
    };
    if (rainLabels[code]) return rainLabels[code][french ? 1 : 0];
    const labels = french
      ? [
          'Ensoleillé',
          'Partiellement nuageux',
          'Nuageux',
          'Brouillard',
          'Bruine',
          'Pluie',
          'Neige',
          'Averses',
          'Orage',
          'Conditions variables',
        ]
      : [
          'Sunny',
          'Partly cloudy',
          'Cloudy',
          'Fog',
          'Drizzle',
          'Rain',
          'Snow',
          'Showers',
          'Thunderstorm',
          'Variable conditions',
        ];
    const group =
      code === 0
        ? 0
        : [1, 2].includes(code)
          ? 1
          : code === 3
            ? 2
            : [45, 48].includes(code)
              ? 3
              : [51, 53, 55, 56, 57].includes(code)
                ? 4
                : [61, 63, 65, 66, 67].includes(code)
                  ? 5
                  : [71, 73, 75, 77, 85, 86].includes(code)
                    ? 6
                    : [80, 81, 82].includes(code)
                      ? 7
                      : [95, 96, 99].includes(code)
                        ? 8
                        : 9;
    return labels[group];
  }
  async function updateWeather() {
    const date = booking.elements.date;
    const query = new URLSearchParams({
      location: location.value,
      date: date.value,
      time: booking.elements.time.value,
    });
    // Changing the guest count doesn't affect the forecast.
    if (query.toString() === weatherKey) return;
    weatherKey = query.toString();
    const requestVersion = ++weatherVersion;
    weatherRequest?.abort();
    weatherDays.hidden = true;
    if (!time.value || !location.value) {
      forecast.textContent = weather.dataset.choose;
      return;
    }
    if (!date.value || !date.validity.valid) {
      forecast.textContent = date.value ? weather.dataset.invalid : weather.dataset.choose;
      return;
    }
    forecast.textContent = weather.dataset.loading;
    weatherRequest = new AbortController();
    try {
      const response = await fetch(`${weather.dataset.api}?${query}`, {
        signal: weatherRequest.signal,
      });
      const result = await response.json();
      // Ignore an older reply if the customer changed dates while it was loading.
      if (requestVersion !== weatherVersion) return;
      const data = result.weather;
      if (response.ok && !result.degraded && data && Array.isArray(data.days)) {
        renderDays(data);
        forecast.textContent = `${result.location.name}, ${forecast.textContent}`;
      } else
        forecast.textContent =
          response.status === 422
            ? weather.dataset.invalid
            : `${result.location?.name ? result.location.name + (french ? ' : ' : ': ') : ''}${weather.dataset.unavailable}`;
    } catch (error) {
      if (error.name !== 'AbortError' && requestVersion === weatherVersion)
        forecast.textContent = weather.dataset.unavailable;
    }
  }
  booking.addEventListener('change', updateWeather);
  updateWeather();
  check.addEventListener('click', async () => {
    if (booking.hasAttribute('data-admin-booking')) return;
    if (!booking.elements.date.reportValidity()) return;
    const requestVersion = version;
    check.disabled = true;
    const query = new URLSearchParams({
      location: location.value,
      seating: seating.value,
      date: booking.elements.date.value,
      time: booking.elements.time.value,
    });
    try {
      const response = await fetch(`${booking.dataset.api}?${query}`);
      const data = await response.json();
      // Only show the count if the form still matches the request.
      if (requestVersion === version) {
        result.classList.toggle('is-error', !response.ok || Number(data.available) === 0);
        result.textContent = response.ok
          ? `${booking.dataset.available}: ${data.available}`
          : booking.dataset.invalid;
      }
    } catch {
      if (requestVersion === version) {
        result.classList.add('is-error');
        result.textContent = booking.dataset.error;
      }
    } finally {
      check.disabled = time.disabled;
    }
  });
}
