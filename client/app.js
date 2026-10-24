const API_BASE = new URL('../api/v1', document.currentScript.src).pathname;

let csrfToken = '';
let canEdit = false;

const resources = {
    games: {
        title: 'Games',
        columns: ['id', 'name', 'genre', 'priceCents', 'stock'],
        fields: [
            ['name', 'Name', 'text'],
            ['genre', 'Genre: strategy, family, or party', 'text'],
            ['priceCents', 'Price in cents', 'number'],
            ['stock', 'Stock', 'number']
        ],
        actionLabel: 'Add 1 stock'
    },

    locations: {
        title: 'Restaurant Locations',
        columns: ['id', 'name', 'area', 'address', 'patio'],
        fields: [
            ['name', 'Name', 'text'],
            ['area', 'Area / city', 'text'],
            ['address', 'Address', 'text'],
            ['patio', 'Patio available', 'checkbox']
        ],
        actionLabel: 'Toggle patio'
    }
};

const states = {};

function feedback(resource, message, isError = true, details = null) {
    const box = document.getElementById(`${resource}-feedback`);

    box.replaceChildren();
    box.hidden = false;
    box.className = `feedback ${isError ? 'error' : 'success'}`;

    const heading = document.createElement('strong');
    heading.textContent = message;
    box.appendChild(heading);

    if (details) {
        const list = document.createElement('ul');

        for (const [field, issue] of Object.entries(details)) {
            const item = document.createElement('li');
            item.textContent = `${field}: ${issue}`;
            list.appendChild(item);
        }

        box.appendChild(list);
    }
}

async function api(path, options = {}) {
    const response = await fetch(API_BASE + path, {
        ...options,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            ...(options.headers || {})
        }
    });

    const text = await response.text();
    if (response.status === 204) return {response, result:null};

    let result;

    try {
        result = JSON.parse(text);
    } catch {
        throw new Error(
            `The server returned HTTP ${response.status} without valid JSON.`
        );
    }

    return { response, result };
}

function createSection(resource, definition) {
    states[resource] = {
        page: 1,
        limit: 2,
        filter: '',
        totalPages: 0,
        selectedId: null,
        creating: false,
        sort: 'id',
        direction: 'asc'
    };

    const section = document.createElement('section');

    // Only fixed definitions are inserted as HTML.
    // API values are rendered separately using textContent.
    section.innerHTML = `
        <h2>${definition.title}</h2>

        <div class="filters">
            <label>
                Filter by name
                <input id="${resource}-filter" type="text">
            </label>
            <label>Sort
                <select id="${resource}-sort">${(resource === 'games' ? ['id','name','priceCents','stock'] : ['id','name','area']).map(key => `<option>${key}</option>`).join('')}</select>
            </label>
            <label>Direction <select id="${resource}-direction"><option>asc</option><option>desc</option></select></label>
            <button id="${resource}-search" type="button">Search</button>
            <button id="${resource}-reset" type="button">Reset</button>
        </div>

        <div id="${resource}-feedback"
             class="feedback"
             role="status"
             hidden></div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        ${definition.columns.map(
                            column => `<th>${column}</th>`
                        ).join('')}
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="${resource}-rows"></tbody>
            </table>
        </div>

        <div class="pagination">
            <button id="${resource}-previous" type="button">
                Previous
            </button>
            <span id="${resource}-page"></span>
            <button id="${resource}-next" type="button">
                Next
            </button>
        </div>

        <button id="${resource}-new" type="button">Create new ${resource === 'games' ? 'game' : 'location'}</button>
        <h3>Create or edit a record</h3>
        <p id="${resource}-selected">Click Edit on a record first.</p>

        <form id="${resource}-form" novalidate>
            ${definition.fields.map(([key, label, type]) => `
                <label class="${type === 'checkbox' ? 'checkbox' : ''}">
                    ${label}
                    <input
                        id="${resource}-${key}"
                        type="${type}"
                        ${type === 'number' ? 'min="0" step="1"' : ''}
                    >
                </label>
            `).join('')}

            <button id="${resource}-save" type="submit">
                Save changes
            </button>
        </form>
    `;

    document.getElementById('dashboard').appendChild(section);

    document.getElementById(`${resource}-search`)
        .addEventListener('click', () => {
            states[resource].filter = document
                .getElementById(`${resource}-filter`)
                .value.trim();

            states[resource].sort = document.getElementById(`${resource}-sort`).value;
            states[resource].direction = document.getElementById(`${resource}-direction`).value;
            states[resource].page = 1;
            loadCollection(resource);
        });

    document.getElementById(`${resource}-reset`)
        .addEventListener('click', () => {
            document.getElementById(`${resource}-filter`).value = '';
            states[resource].filter = '';
            states[resource].page = 1;
            loadCollection(resource);
        });

    document.getElementById(`${resource}-previous`)
        .addEventListener('click', () => {
            if (states[resource].page > 1) {
                states[resource].page--;
                loadCollection(resource);
            }
        });

    document.getElementById(`${resource}-next`)
        .addEventListener('click', () => {
            if (
                states[resource].page <
                states[resource].totalPages
            ) {
                states[resource].page++;
                loadCollection(resource);
            }
        });

    document.getElementById(`${resource}-form`)
        .addEventListener('submit', event => {
            event.preventDefault();
            saveRecord(resource);
        });

    const newButton = document.getElementById(`${resource}-new`);
    newButton.disabled = !canEdit;
    newButton.addEventListener('click', () => {
        states[resource].creating = true;
        states[resource].selectedId = null;
        document.getElementById(`${resource}-form`).reset();
        document.getElementById(`${resource}-selected`).textContent = 'Creating a new record';
    });
    document.getElementById(`${resource}-save`).disabled = !canEdit;
}

async function loadCollection(resource) {
    const state = states[resource];
    const definition = resources[resource];

    const previous = document.getElementById(`${resource}-previous`);
    const next = document.getElementById(`${resource}-next`);

    previous.disabled = true;
    next.disabled = true;

    try {
        const query = new URLSearchParams({
            page: String(state.page),
            limit: String(state.limit),
            name: state.filter,
            sort: state.sort,
            direction: state.direction
        });

        const { response, result } = await api(
            `/${resource}?${query}`
        );

        if (!response.ok) {
            feedback(resource, result.error || 'Cannot load records.');
            return;
        }

        const metadata = result.metadata;

        // Return to a valid page if the collection became smaller.
        if (
            state.page > 1 &&
            state.page > Math.max(1, metadata.total_pages)
        ) {
            state.page = Math.max(1, metadata.total_pages);
            await loadCollection(resource);
            return;
        }

        state.totalPages = metadata.total_pages;

        const tbody = document.getElementById(`${resource}-rows`);
        tbody.replaceChildren();

        for (const item of result.data) {
            const row = document.createElement('tr');

            for (const column of definition.columns) {
                const cell = document.createElement('td');
                const value = item[column];

                cell.textContent = typeof value === 'boolean'
                    ? (value ? 'Yes' : 'No')
                    : String(value);

                row.appendChild(cell);
            }

            const actions = document.createElement('td');

            const edit = document.createElement('button');
            edit.type = 'button';
            edit.textContent = 'Edit';
            edit.disabled = !canEdit;
            edit.addEventListener('click', () => {
                selectRecord(resource, item);
            });

            const change = document.createElement('button');
            change.type = 'button';
            change.textContent = definition.actionLabel;
            change.disabled = !canEdit;

            change.addEventListener('click', async () => {
                change.disabled = true;

                try {
                    await changeRecord(resource, item);
                } finally {
                    change.disabled = !canEdit;
                }
            });

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = 'Delete';
            remove.disabled = !canEdit;
            remove.addEventListener('click', async () => {
                if (!confirm(`Delete ${item.name}?`)) return;
                try {
                    const {response, result} = await api(`/${resource}/${item.id}`, {
                        method:'DELETE', headers:{'X-CSRF-Token':csrfToken}
                    });
                    if (!response.ok) throw new Error(result.error || 'Delete failed');
                    feedback(resource, `Deleted ID ${item.id}.`, false);
                    await loadCollection(resource);
                } catch (error) { feedback(resource,error.message); }
            });
            actions.append(edit, change, remove);
            row.appendChild(actions);
            tbody.appendChild(row);
        }

        if (result.data.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');

            cell.colSpan = definition.columns.length + 1;
            cell.textContent = 'No matching records.';

            row.appendChild(cell);
            tbody.appendChild(row);
        }

        document.getElementById(`${resource}-page`).textContent =
            `Page ${metadata.current_page} of ` +
            `${Math.max(1, metadata.total_pages)} ` +
            `— Total: ${metadata.total_items}`;

        previous.disabled = metadata.current_page <= 1;

        next.disabled =
            metadata.current_page >= metadata.total_pages;

    } catch (error) {
        feedback(resource, error.message);
    }
}

function selectRecord(resource, item) {
    states[resource].creating = false;
    states[resource].selectedId = item.id;

    document.getElementById(`${resource}-selected`).textContent =
        `Editing ID ${item.id}: ${item.name}`;

    for (const [key, , type] of resources[resource].fields) {
        const input = document.getElementById(`${resource}-${key}`);

        if (type === 'checkbox') {
            input.checked = item[key];
        } else {
            input.value = item[key];
        }
    }

    document.getElementById(`${resource}-feedback`).hidden = true;
}

async function saveRecord(resource) {
    const state = states[resource];

    if (!canEdit) {
        feedback(resource, 'Please log in as an administrator.');
        return;
    }

    if (state.selectedId === null && !state.creating) {
        feedback(resource, 'Click Edit on a record first.');
        return;
    }

    const payload = {};
    const errors = {};

    for (const [key, label, type] of resources[resource].fields) {
        const input = document.getElementById(`${resource}-${key}`);

        if (type === 'checkbox') {
            payload[key] = input.checked;
        } else if (type === 'number') {
            const value = input.value.trim();
            payload[key] = Number(value);

            if (
                value === '' ||
                !Number.isInteger(payload[key]) ||
                payload[key] < 0
            ) {
                errors[key] = `${label} must be a nonnegative integer.`;
            }
        } else {
            payload[key] = input.value.trim();

            // Intentionally checks empty text only.
            // The server also enforces a minimum of two characters.
            if (payload[key] === '') {
                errors[key] = `${label} is required (Client Check).`;
            }
        }
    }

    if (Object.keys(errors).length > 0) {
        feedback(
            resource,
            'Client-Side Validation Failed',
            true,
            errors
        );
        return;
    }

    const save = document.getElementById(`${resource}-save`);
    save.disabled = true;

    try {
        const { response, result } = await api(
            `/${resource}${state.creating ? '' : '/' + state.selectedId}`,
            {
                method: state.creating ? 'POST' : 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(payload)
            }
        );

        if (!response.ok) {
            feedback(
                resource,
                `Server Error (${response.status}): ${result.error}`,
                true,
                result.details
            );
            return;
        }

        selectRecord(resource, result);
        feedback(
            resource,
            `Saved ID ${result.id} successfully.`,
            false
        );

        await loadCollection(resource);

    } catch (error) {
        feedback(resource, error.message);
    } finally {
        save.disabled = !canEdit;
    }
}

async function changeRecord(resource, item) {
    const payload = resource === 'games'
        ? { stock: item.stock + 1 }
        : { patio: !item.patio };

    try {
        const { response, result } = await api(
            `/${resource}/${item.id}`,
            {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(payload)
            }
        );

        if (!response.ok) {
            feedback(
                resource,
                `Server Error (${response.status}): ${result.error}`,
                true,
                result.details
            );
            return;
        }

        feedback(
            resource,
            `PATCH completed for ID ${item.id}.`,
            false
        );

        // Refresh the form if it is editing the same record.
        if (states[resource].selectedId === item.id) {
            selectRecord(resource, result);

            feedback(
                resource,
                `PATCH completed for ID ${item.id}.`,
                false
            );
        }

        await loadCollection(resource);

    } catch (error) {
        feedback(resource, error.message);
    }
}

async function start() {
    const message = document.getElementById('sessionMessage');

    try {
        const { response, result } = await api('/client-session');

        if (response.ok) {
            csrfToken = result.csrf;
            canEdit = true;
            message.textContent =
                'Administrator session ready. Editing is enabled.';
        } else {
            message.textContent =
                `${result.error} Log in, then reload this client.`;
        }
    } catch (error) {
        message.textContent = error.message;
    }

    for (const [resource, definition] of Object.entries(resources)) {
        createSection(resource, definition);
        await loadCollection(resource);
    }
}

start();

// A JavaScript consumer of the composite resource; all upstream calls stay server-side.
const outingForm = document.getElementById('outing-form');
const dateInput = document.getElementById('outing-date');
const tomorrow = new Date(); tomorrow.setDate(tomorrow.getDate()+1);
dateInput.value = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth()+1).padStart(2,'0')}-${String(tomorrow.getDate()).padStart(2,'0')}`;
outingForm.addEventListener('submit', async event => {
    event.preventDefault();
    const output = document.getElementById('outing-output');
    output.textContent = 'Loading local restaurant and external forecast…';
    const query = new URLSearchParams(new FormData(outingForm));
    try {
        const {response,result} = await api('/outing?'+query);
        output.textContent = JSON.stringify(result,null,2);
        if (!response.ok) output.textContent = `HTTP ${response.status}: `+output.textContent;
    } catch (error) { output.textContent = error.message; }
});
