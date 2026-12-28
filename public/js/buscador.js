// Buscador para listas largas (monedas, zonas horarias): una hoja con campo de búsqueda.
//  - MRBuscador.abrir({ titulo, opciones, valor, pista }) → promesa con el valor elegido (o undefined).
//    opciones: [{ v, t, s, der, grupo, busca }] = valor, título, línea de abajo, texto a la derecha,
//    encabezado del grupo y palabras extra para encontrarla.
//  - Un <select data-buscar="Título"> se cambia solo por un botón que abre el buscador. El valor sigue
//    en el <select> con su evento change, así que el resto del código no cambia. En cada <option>:
//    data-corto (lo que dice el botón), data-der, data-s, data-busca y data-pais (código: se muestra y
//    se busca con su nombre en español).
(() => {
  const nativo = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
  const quieto = matchMedia('(prefers-reduced-motion: reduce)');
  const escapar = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const normal = (s) => String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[_/]/g, ' ');
  const icono = (n) => `<svg aria-hidden="true"><use href="#i-${n}"/></svg>`;
  const paises = (() => { try { return new Intl.DisplayNames(['es'], { type: 'region' }); } catch { return null; } })();
  const pais = (c) => { try { return c ? paises?.of(c) ?? '' : ''; } catch { return ''; } };
  let dlg = null;
  let act = null; // { op, valor, listo }
  let ver = [];
  let foco = -1;

  function crear() {
    dlg = document.createElement('dialog');
    dlg.className = 'bus';
    dlg.setAttribute('aria-labelledby', 'bus-t');
    dlg.innerHTML = `
      <div class="bus-cab"><h2 id="bus-t"></h2><button type="button" class="bus-x" data-bus-cerrar aria-label="Cerrar">${icono('cerrar')}</button></div>
      <label class="bus-campo">${icono('buscar')}<input type="search" autocomplete="off" spellcheck="false" enterkeyhint="done" role="combobox" aria-expanded="true" aria-controls="bus-lista" aria-autocomplete="list" aria-label="Buscar"></label>
      <div class="bus-lista" id="bus-lista" role="listbox" aria-labelledby="bus-t"></div>`;
    document.body.append(dlg);
    const campo = dlg.querySelector('input');
    campo.addEventListener('input', () => { pintar(campo.value); });
    campo.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); enfocar(Math.max(0, Math.min(ver.length - 1, foco + (e.key === 'ArrowDown' ? 1 : -1)))); }
      if (e.key === 'Enter') { e.preventDefault(); if (ver[foco]) cerrar(ver[foco].v); }
    });
    dlg.addEventListener('cancel', (e) => { e.preventDefault(); cerrar(); });
    dlg.addEventListener('click', (e) => {
      if (e.target === dlg || e.target.closest('[data-bus-cerrar]')) return cerrar();
      const b = e.target.closest('[data-i]');
      if (b) cerrar(ver[+b.dataset.i].v);
    });
  }

  function enfocar(i, mover = true) {
    dlg.querySelector('.bus-op.foco')?.classList.remove('foco');
    foco = i;
    const b = dlg.querySelector(`[data-i="${i}"]`);
    dlg.querySelector('input')[b ? 'setAttribute' : 'removeAttribute']('aria-activedescendant', `bus-op-${i}`);
    b?.classList.add('foco');
    if (mover) b?.scrollIntoView({ block: 'nearest' });
  }

  function pintar(texto = '') {
    const palabras = normal(texto).split(/\s+/).filter(Boolean);
    ver = act.op.filter((o) => palabras.every((p) => o._n.includes(p)));
    let grupo = null;
    const lista = dlg.querySelector('.bus-lista');
    lista.innerHTML = ver.map((o, i) => {
      const cab = o.grupo && o.grupo !== grupo ? `<p class="bus-grupo" role="presentation">${escapar(o.grupo)}</p>` : '';
      grupo = o.grupo;
      const si = o.v === act.valor;
      return `${cab}<button type="button" class="bus-op" role="option" tabindex="-1" id="bus-op-${i}" data-i="${i}" aria-selected="${si}" style="--n:${Math.min(i, 12)}">
        <span class="bus-txt"><strong>${escapar(o.t)}</strong>${o.s ? `<small>${escapar(o.s)}</small>` : ''}</span>
        ${o.der ? `<span class="bus-der">${escapar(o.der)}</span>` : ''}${si ? icono('chulo') : ''}</button>`;
    }).join('') || '<p class="bus-nada">No hay nada con ese nombre.</p>';
    lista.scrollTop = 0;
    const elegido = ver.findIndex((o) => o.v === act.valor);
    enfocar(palabras.length ? 0 : elegido, false);
    if (!palabras.length && elegido >= 0) dlg.querySelector(`[data-i="${elegido}"]`).scrollIntoView({ block: 'center' });
  }

  function abrir({ titulo, opciones, valor = null, pista = 'Buscar…' }) {
    if (!dlg) crear();
    if (dlg.open) return Promise.resolve();
    return new Promise((listo) => {
      act = { valor, listo, op: opciones.map((o) => ({ ...o, _n: normal(`${o.t} ${o.s ?? ''} ${o.der ?? ''} ${o.busca ?? ''}`) })) };
      dlg.querySelector('h2').textContent = titulo;
      const campo = dlg.querySelector('input');
      campo.value = '';
      campo.placeholder = pista;
      dlg.classList.remove('cerrando');
      dlg.showModal();
      pintar();
      campo.focus({ preventScroll: true });
    });
  }

  function cerrar(v) {
    if (!act) return;
    const { listo } = act;
    act = null;
    const fin = () => { dlg.close(); dlg.classList.remove('cerrando'); };
    if (quieto.matches) fin(); else { dlg.classList.add('cerrando'); setTimeout(fin, 230); }
    listo(v);
  }

  // ---------- <select data-buscar> ----------
  function mejorar(sel) {
    const leer = () => nativo.get.call(sel);
    const b = document.createElement('button');
    b.type = 'button';
    b.className = `${sel.className || 'sel-campo'} bus-boton`;
    b.setAttribute('aria-haspopup', 'dialog');
    const pintarBoton = () => {
      const o = sel.selectedOptions[0];
      b.innerHTML = `<span class="sel-valor">${escapar(o?.dataset.corto || o?.textContent || 'Elegir')}</span>`;
      b.setAttribute('aria-label', `${sel.dataset.buscar}: ${o?.textContent.trim() ?? ''}`);
    };
    Object.defineProperty(sel, 'value', { configurable: true, get: leer, set: (v) => { nativo.set.call(sel, v); pintarBoton(); } });
    sel.classList.add('sel-nativo');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');
    sel.after(b);
    sel.addEventListener('focus', () => b.focus());
    b.addEventListener('click', async (e) => {
      e.preventDefault();
      const v = await abrir({
        titulo: sel.dataset.buscar, valor: leer(), pista: sel.dataset.pista,
        opciones: [...sel.options].map((o) => ({ v: o.value, t: o.textContent.trim(), s: [o.dataset.s, pais(o.dataset.pais)].filter(Boolean).join(' · '), busca: o.dataset.busca, der: o.dataset.der, grupo: o.parentElement.label })),
      });
      if (v === undefined || v === leer()) return;
      sel.value = v;
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    });
    pintarBoton();
  }
  document.querySelectorAll('select[data-buscar]').forEach(mejorar);

  window.MRBuscador = { abrir };
})();
