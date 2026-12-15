(() => {
  'use strict';
  const list = document.querySelector('[data-admin-games]');
  const editor = document.querySelector('[data-game-editor]');
  if (!list && !editor) return;
  const root = list || editor;
  const api = root.dataset.api;
  const admin = root.dataset.admin;
  const fr = document.documentElement.lang === 'fr';
  const words = fr
    ? {
        loading: 'Chargement…',
        empty: 'Aucun jeu ne correspond à ces critères.',
        failed: 'Impossible de terminer la demande. Réessayez.',
        edit: 'Modifier',
        stock: 'Stock',
        save: 'Enregistrer',
        low: 'Stock faible',
        out: 'Rupture de stock',
        good: 'En stock',
        previous: 'Précédent',
        next: 'Suivant',
        page: 'Page',
        games: 'jeux',
        saved: 'Modifications enregistrées.',
        alerts: 'Alertes de stock',
        invalid: 'Le stock doit être un entier entre 0 et 100000.',
        saving: 'Enregistrement…',
        image:
          'Le jeu est enregistré, mais la photo n’a pas été enregistrée. Réessayez sans recréer le jeu.',
        removed: 'Jeu supprimé.',
        confirm: 'Confirmez la suppression.',
        reload: 'Votre session a peut-être expiré. Actualisez la page et reconnectez-vous.',
      }
    : {
        loading: 'Loading…',
        empty: 'No games match these filters.',
        failed: 'Could not complete the request. Please try again.',
        edit: 'Edit',
        stock: 'Stock',
        save: 'Save',
        low: 'Low stock',
        out: 'Out of stock',
        good: 'In stock',
        previous: 'Previous',
        next: 'Next',
        page: 'Page',
        games: 'games',
        saved: 'Changes saved.',
        alerts: 'Stock alerts',
        invalid: 'Stock must be a whole number between 0 and 100000.',
        saving: 'Saving…',
        image:
          'The game is saved, but its photo could not be saved. Retry without creating the game again.',
        removed: 'Game removed.',
        confirm: 'Confirm deletion.',
        reload: 'Your session may have expired. Refresh the page and sign in again.',
      };
  const node = (tag, text, className) => {
    const element = document.createElement(tag);
    if (text !== undefined) element.textContent = text;
    if (className) element.className = className;
    return element;
  };
  const csrf = () => (list ? list.dataset.csrf : editor.elements.csrf.value);
  async function request(path, options = {}) {
    const headers = { Accept: 'application/json', ...options.headers };
    if (options.method && options.method !== 'GET') headers['X-CSRF-Token'] = csrf();
    const response = await fetch(api + path, { ...options, credentials: 'same-origin', headers });
    if (response.status === 204) return null;
    let data;
    try {
      data = await response.json();
    } catch {
      throw new Error(words.failed);
    }
    if (!response.ok) {
      const detail = Object.values(data.details || {}).join(' ');
      throw new Error(
        [
          response.status === 401 || response.status === 403
            ? words.reload
            : data.error || words.failed,
          detail,
        ]
          .filter(Boolean)
          .join(' ')
      );
    }
    return data;
  }
  const jsonRequest = (path, method, value) =>
    request(path, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(value),
    });
  // Remember the filters and page so Save can take staff back to the same list.
  const storageKey = 'tablequest-admin-games:' + admin;
  function remember(url) {
    try {
      sessionStorage.setItem(storageKey, url);
    } catch {}
  }
  function returnUrl() {
    try {
      const saved = new URL(
        sessionStorage.getItem(storageKey) || admin + '?tab=games',
        location.origin
      );
      if (
        saved.origin === location.origin &&
        saved.pathname === admin &&
        saved.searchParams.get('tab') === 'games'
      )
        return saved.href;
    } catch {}
    return admin + '?tab=games';
  }
  if (list) {
    const form = list.querySelector('[data-game-filters]');
    const rows = list.querySelector('[data-game-rows]');
    const message = list.querySelector('[data-game-message]');
    const pages = list.querySelector('[data-game-pages]');
    let version = 0;
    let parameters;
    const fields = ['name', 'genre', 'sort', 'direction', 'limit'];
    const announce = (text, error = false) => {
      message.textContent = text;
      message.setAttribute('role', error ? 'alert' : 'status');
    };
    function initial() {
      const search = new URL(location.href).searchParams;
      parameters = new URLSearchParams();
      for (const key of fields) {
        const field = form.elements[key];
        const fallback =
          key === 'limit' ? '25' : key === 'sort' ? 'name' : key === 'direction' ? 'asc' : '';
        const value = search.get(key) ?? fallback;
        field.value = value;
        parameters.set(key, value);
      }
      parameters.set('page', search.get('page') || '1');
    }
    function websiteUrl(params) {
      const url = new URL(admin, location.origin);
      url.search = new URLSearchParams({ tab: 'games', ...Object.fromEntries(params) }).toString();
      return url;
    }
    async function warnings() {
      try {
        const games = await request('/games');
        const box = list.querySelector('[data-game-warnings]');
        const low = games.filter((game) => game.stock < 5);
        const section = node('section');
        section.setAttribute('aria-label', words.alerts);
        section.append(node('h2', words.alerts));
        const links = node('div', undefined, 'admin-stock-alerts');
        for (const game of low) {
          const link = node(
            'a',
            `${game.name} — ${game.stock === 0 ? words.out : words.low} (${game.stock})`,
            'stock-warning ' + (game.stock === 0 ? 'stock-out' : 'stock-low')
          );
          link.href = admin + '/games/' + game.id;
          links.append(link);
        }
        section.append(links);
        box.replaceChildren(...(low.length ? [section] : []));
      } catch {
        // The main games list already shows the connection error.
      }
    }
    function pageLink(label, target) {
      const link = node('a', label, 'button outline');
      const url = new URL(target, location.origin);
      const params = new URLSearchParams(url.search);
      link.href = websiteUrl(params).href;
      link.addEventListener('click', (event) => {
        event.preventDefault();
        parameters = params;
        load(true);
      });
      return link;
    }
    async function load(push = false) {
      const current = ++version;
      announce(words.loading);
      list.querySelector('[data-game-table]').setAttribute('aria-busy', 'true');
      const query = new URLSearchParams(parameters);
      try {
        const result = await request('/games?' + query.toString());
        if (current !== version) return;
        const output = [];
        for (const game of result.data) {
          const row = node('tr');
          const nameCell = node('td');
          const name = node('a', game.name);
          name.href = admin.replace(/\/admin$/, '') + '/games/' + game.id;
          nameCell.append(name);
          const price = node(
            'td',
            new Intl.NumberFormat(fr ? 'fr-CA' : 'en-CA', {
              style: 'currency',
              currency: 'CAD',
            }).format(game.priceCents / 100)
          );
          const stockCell = node('td');
          stockCell.append(
            node(
              'span',
              `${game.stock} · ${game.stock === 0 ? words.out : game.stock < 5 ? words.low : words.good}`,
              'stock-warning ' +
                (game.stock === 0 ? 'stock-out' : game.stock < 5 ? 'stock-low' : 'stock-good')
            )
          );
          const update = node('form', undefined, 'admin-inline-stock');
          const input = node('input');
          input.type = 'number';
          input.min = '0';
          input.max = '100000';
          input.step = '1';
          input.value = game.stock;
          input.required = true;
          input.setAttribute('aria-label', words.stock + ' · ' + game.name);
          const save = node('button', words.save, 'button small outline');
          save.type = 'submit';
          update.append(input, save);
          update.addEventListener('submit', async (event) => {
            event.preventDefault();
            const stock = Number(input.value);
            if (!input.value || !Number.isSafeInteger(stock) || stock < 0 || stock > 100000) {
              announce(words.invalid, true);
              return;
            }
            save.disabled = true;
            input.disabled = true;
            try {
              // Send just the stock count so we don't overwrite edits to the game details.
              await jsonRequest('/games/' + game.id, 'PATCH', { stock });
              await load();
              await warnings();
              announce(words.saved);
            } catch (error) {
              announce(error.message, true);
              save.disabled = false;
              input.disabled = false;
            }
          });
          stockCell.append(update);
          const actions = node('td');
          const edit = node('a', words.edit, 'button small outline');
          edit.href = admin + '/games/' + game.id;
          actions.append(edit);
          row.append(nameCell, price, stockCell, actions);
          output.push(row);
        }
        if (!output.length) {
          const row = node('tr');
          const cell = node('td', words.empty);
          cell.colSpan = 4;
          row.append(cell);
          output.push(row);
        }
        rows.replaceChildren(...output);
        pages.replaceChildren();
        if (result.links.previous)
          pages.append(pageLink('← ' + words.previous, result.links.previous));
        pages.append(
          node(
            'span',
            `${words.page} ${result.metadata.current_page} / ${Math.max(1, result.metadata.total_pages)} · ${result.metadata.total_items} ${words.games}`
          )
        );
        if (result.links.next) pages.append(pageLink(words.next + ' →', result.links.next));
        const url = websiteUrl(query);
        if (push) history.pushState(null, '', url);
        remember(url.href);
        announce(
          result.data.length ? `${result.metadata.total_items} ${words.games}` : words.empty
        );
      } catch (error) {
        if (current === version) announce(error.message, true);
      } finally {
        if (current === version)
          list.querySelector('[data-game-table]').setAttribute('aria-busy', 'false');
      }
    }
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      parameters = new URLSearchParams();
      for (const key of fields) parameters.set(key, form.elements[key].value);
      parameters.set('page', '1');
      load(true);
    });
    list.querySelector('[data-game-reset]').addEventListener('click', (event) => {
      event.preventDefault();
      history.pushState(null, '', admin + '?tab=games');
      initial();
      load();
    });
    addEventListener('popstate', () => {
      initial();
      load();
    });
    initial();
    load();
  }
  if (editor) {
    const message = editor.querySelector('[data-game-editor-message]');
    const submit = editor.querySelector('button[name="action"]');
    const announce = (text, error = false) => {
      message.textContent = text;
      message.setAttribute('role', error ? 'alert' : 'status');
    };
    let id = editor.dataset.recordId === 'new' ? null : Number(editor.dataset.recordId);
    let locations = JSON.parse(editor.dataset.locationIds || '[]');
    let ready = !id;
    if (id) {
      submit.disabled = true;
      announce(words.loading);
      request('/games/' + id + '/editor')
        .then((game) => {
          for (const [key, value] of Object.entries(game)) {
            if (editor.elements[key] && !['id', 'locations', 'image'].includes(key))
              editor.elements[key].value = value;
          }
          locations = game.locations || [];
          for (const checkbox of editor.querySelectorAll('[name^="location_"]'))
            checkbox.checked = locations.includes(Number(checkbox.name.slice(9)));
          ready = true;
          submit.disabled = false;
          announce('');
        })
        .catch((error) => announce(error.message, true));
    }
    editor.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!ready) return;
      const data = new FormData(editor);
      const details = {};
      for (const key of [
        'players',
        'duration',
        'publisher',
        'languages',
        'description_en',
        'description_fr',
        'contents_en',
        'contents_fr',
        'new_genre',
        'new_genre_fr',
      ])
        details[key] = String(data.get(key) || '').trim();
      details.age = Number(data.get('age'));
      const choices = [...editor.querySelectorAll('[name^="location_"]')];
      details.locations = choices.length
        ? choices.filter((field) => field.checked).map((field) => Number(field.name.slice(9)))
        : locations;
      const payload = {
        name: String(data.get('name')).trim(),
        genre: String(data.get('genre') || 'family'),
        priceCents: Number(data.get('price')),
        stock: Number(data.get('stock')),
        details,
      };
      submit.disabled = true;
      announce(words.saving);
      const creating = !id;
      let saved = false;
      try {
        const game = await jsonRequest(
          '/games' + (id ? '/' + id : ''),
          id ? 'PUT' : 'POST',
          payload
        );
        // Keep the new ID in case the upload fails and we need to retry just the photo.
        id = game.id;
        editor.dataset.recordId = String(id);
        saved = true;
        const picture = data.get('game_image');
        if (picture instanceof File && picture.size > 0) {
          const image = new FormData();
          image.append('game_image', picture);
          await request('/games/' + id + '/image', { method: 'POST', body: image });
        }
        location.assign(
          creating ? admin + '?tab=games&sort=id&direction=desc&limit=25&page=1' : returnUrl()
        );
      } catch (error) {
        announce((saved ? words.image + ' ' : '') + error.message, true);
        submit.disabled = false;
      }
    });
    const deletion = document.querySelector('[data-game-delete]');
    if (deletion)
      deletion.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!deletion.querySelector('[name="confirm"]').checked) {
          announce(words.confirm, true);
          return;
        }
        const button = deletion.querySelector('button');
        button.disabled = true;
        try {
          await request('/games/' + id, { method: 'DELETE' });
          location.assign(returnUrl());
        } catch (error) {
          announce(error.message, true);
          button.disabled = false;
        }
      });
  }
})();
