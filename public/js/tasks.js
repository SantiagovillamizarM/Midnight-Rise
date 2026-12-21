// Lista de tareas: habla con la API de Laravel (/api/tasks).
(() => {
  const form = document.getElementById('task-form');
  const input = document.getElementById('task-input');
  const list = document.getElementById('task-list');
  const empty = document.getElementById('empty');
  const status = document.getElementById('status');
  const counter = document.getElementById('counter');
  const csrf = document.querySelector('meta[name="csrf-token"]').content;

  let tasks = [];

  async function api(method, url, body) {
    const res = await fetch(url, {
      method,
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrf,
      },
      body: body ? JSON.stringify(body) : undefined,
    });
    if (res.status === 401) {
      // La sesión se cerró (en otro dispositivo o expiró): volver a la pantalla de entrar
      location.href = '/app/entrar';
      throw new Error('Sin sesión');
    }
    if (res.status === 419) {
      // La sesión expiró: recargamos para obtener un token nuevo
      location.reload();
      throw new Error('Sesión expirada');
    }
    if (!res.ok) throw new Error(`Error ${res.status}`);
    return res.status === 204 ? null : res.json();
  }

  function showStatus(msg) {
    status.textContent = msg;
    status.hidden = !msg;
  }

  // Ícono SVG del sprite de la página (partials/app-iconos)
  function icono(nombre) {
    const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    svg.setAttribute("aria-hidden", "true");
    const use = document.createElementNS("http://www.w3.org/2000/svg", "use");
    use.setAttribute("href", "#i-" + nombre);
    svg.append(use);
    return svg;
  }

  function render() {
    list.innerHTML = '';
    for (const t of tasks) {
      const li = document.createElement('li');
      li.className = 'task' + (t.done ? ' done' : '');

      const check = document.createElement('button');
      check.className = 'check';
      check.setAttribute('aria-label', t.done ? 'Marcar como pendiente' : 'Marcar como hecha');
      check.append(icono('chulo'));
      check.onclick = () => toggle(t);

      const title = document.createElement('span');
      title.className = 'title';
      title.textContent = t.title;

      const del = document.createElement('button');
      del.className = 'delete';
      del.setAttribute('aria-label', 'Eliminar');
      del.append(icono('basura'));
      del.onclick = () => remove(t);

      li.append(check, title, del);
      list.append(li);
    }
    const pending = tasks.filter((t) => !t.done).length;
    const hechas = tasks.length - pending;
    counter.textContent = !tasks.length ? 'Aún no tienes recordatorios.'
      : pending === 0 ? 'Todo al día. Buen trabajo.'
      : `${pending} pendiente${pending === 1 ? '' : 's'}${hechas ? ` · ${hechas} hecho${hechas === 1 ? '' : 's'}` : ''}`;
    empty.hidden = tasks.length > 0;
  }

  function sort() {
    tasks.sort((a, b) => a.done - b.done || new Date(b.created_at) - new Date(a.created_at));
  }

  async function load() {
    try {
      tasks = await api('GET', '/api/tasks');
      showStatus('');
      render();
    } catch {
      showStatus('No se pudo conectar. Revisa tu internet.');
    }
  }

  async function toggle(t) {
    try {
      const updated = await api('PATCH', `/api/tasks/${t.id}`, { done: !t.done });
      Object.assign(t, updated);
      sort();
      render();
    } catch {
      showStatus('No se pudo actualizar la tarea.');
    }
  }

  async function remove(t) {
    try {
      await api('DELETE', `/api/tasks/${t.id}`);
      tasks = tasks.filter((x) => x.id !== t.id);
      render();
    } catch {
      showStatus('No se pudo eliminar la tarea.');
    }
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const title = input.value.trim();
    if (!title) return;
    try {
      const task = await api('POST', '/api/tasks', { title });
      tasks.push(task);
      sort();
      input.value = '';
      showStatus('');
      render();
    } catch {
      showStatus('No se pudo guardar la tarea.');
    }
  });

  // Al volver a la app (por ejemplo, después de usarla en el PC), recarga la lista
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') load();
  });

  load();
})();
