'use strict';
const demo = document.querySelector('#demo');
const fr = demo.dataset.lang === 'fr';
const el = (id) => document.getElementById(id);
async function request(suffix, kind) {
  el(kind + '-status').textContent = fr ? 'Chargement…' : 'Loading…';
  const response = await fetch(demo.dataset.api + suffix, {
    headers: { Accept: 'application/json' },
  });
  const data = await response.json();
  el(kind + '-status').textContent = `HTTP ${response.status} (${response.headers.get('content-type')?.split(';')[0]})`;
  el(kind + '-json').textContent = JSON.stringify(data, null, 2);
  return { response, data };
}
async function show(id) {
  el('detail').replaceChildren();
  try {
    const { response, data } = await request('/' + encodeURIComponent(id), 'item');
    el('detail').textContent = response.ok
      ? `${data.name} (#${data.id}) - ${(data.priceCents / 100).toFixed(2)} CAD, ${data.genre}, ${fr ? 'stock : ' : 'stock: '}${data.stock}`
      : fr
        ? 'Jeu introuvable. Essayez un autre identifiant.'
        : 'Game not found. Try another ID.';
  } catch {
    el('item-status').textContent = fr
      ? 'Impossible de charger le jeu.'
      : 'Could not load the game.';
  }
}
async function list() {
  el('games').replaceChildren();
  try {
    const { response, data } = await request('', 'list');
    if (!response.ok || !Array.isArray(data)) throw new Error('Invalid list');
    // An empty list is a successful request too. Show the message without adding any rows.
    if (!data.length)
      el('list-status').textContent += fr ? ' - Aucun jeu disponible.' : ' - No games available.';
    for (const game of data) {
      const row = document.createElement('li');
      const button = document.createElement('button');
      button.textContent = `#${game.id} ${game.name}`;
      button.addEventListener('click', () => {
        el('game-id').value = game.id;
        show(game.id);
      });
      row.append(button);
      el('games').append(row);
    }
  } catch {
    el('list-status').textContent = fr
      ? 'Impossible de charger les jeux.'
      : 'Could not load games.';
  }
}
el('reload').addEventListener('click', list);
el('lookup').addEventListener('submit', (event) => {
  event.preventDefault();
  show(el('game-id').value);
});
list();
