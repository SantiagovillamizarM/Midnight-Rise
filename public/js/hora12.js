// Hora en formato de 12 horas (a. m. / p. m.) en toda la app. El campo nativo de hora muestra la
// hora "militar" según el idioma del sistema y no se puede cambiar, así que cada <input type="time">
// se esconde y en su lugar se ponen tres listas: hora, minutos y a. m./p. m. El valor sigue
// guardándose en el input original (HH:MM), con sus eventos input/change: el resto del código
// no cambia. Si el código le pone un valor al input, las listas se actualizan solas.
(() => {
  const dos = (n) => String(n).padStart(2, '0');
  const MINUTOS = Array.from({ length: 12 }, (_, i) => dos(i * 5));
  const nativo = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

  function mejorar(input) {
    if (input.dataset.hora12 !== undefined || input.dataset.hora24 !== undefined) return;
    input.dataset.hora12 = '';

    const caja = document.createElement('span');
    caja.className = 'hora12';
    const etiqueta = input.getAttribute('aria-label') || input.closest('label')?.textContent.trim() || 'Hora';
    caja.innerHTML = `
      <select class="hora12-h" aria-label="${etiqueta}: hora"><option value="">--</option>${Array.from({ length: 12 }, (_, i) => `<option value="${i + 1}">${i + 1}</option>`).join('')}</select>
      <span class="hora12-dos" aria-hidden="true">:</span>
      <select class="hora12-m" aria-label="${etiqueta}: minutos"><option value="">--</option>${MINUTOS.map((m) => `<option value="${m}">${m}</option>`).join('')}</select>
      <select class="hora12-ap" aria-label="${etiqueta}: a. m. o p. m."><option value="am">a. m.</option><option value="pm">p. m.</option></select>`;
    input.after(caja);
    input.classList.add('hora12-nativo');
    input.tabIndex = -1;
    const [h, m, ap] = caja.querySelectorAll('select');
    if (input.required) { h.required = true; input.required = false; }
    if (input.disabled) caja.querySelectorAll('select').forEach((s) => { s.disabled = true; });

    // Del valor HH:MM a las listas
    function pintar() {
      const v = nativo.get.call(input);
      caja.classList.toggle('vacia', !v);
      if (!v) {
        h.value = ''; m.value = '';
        ap.value = new Date().getHours() >= 12 ? 'pm' : 'am';
        return;
      }
      const [hh, mm] = v.split(':').map(Number);
      h.value = String(hh % 12 || 12);
      const mmTxt = dos(mm);
      // Si los minutos no son de 5 en 5 (p. ej. 7:43), se agregan a la lista para no perderlos
      if (![...m.options].some((o) => o.value === mmTxt)) {
        const o = new Option(mmTxt, mmTxt);
        const despues = [...m.options].find((x) => x.value && x.value > mmTxt);
        m.insertBefore(o, despues || null);
      }
      m.value = mmTxt;
      ap.value = hh >= 12 ? 'pm' : 'am';
    }

    // De las listas al valor HH:MM (y se avisa como si la persona hubiera escrito)
    function guardar(origen) {
      let v = '';
      if (h.value) {
        if (!m.value) m.value = '00';
        let hh = +h.value % 12;
        if (ap.value === 'pm') hh += 12;
        v = `${dos(hh)}:${m.value}`;
      } else if (origen === m && m.value) {
        // Eligió minutos sin hora: se toma la hora de ahora
        const ahora = new Date().getHours();
        h.value = String(ahora % 12 || 12);
        ap.value = ahora >= 12 ? 'pm' : 'am';
        return guardar();
      }
      nativo.set.call(input, v);
      caja.classList.toggle('vacia', !v);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    [h, m, ap].forEach((s) => s.addEventListener('change', (e) => { e.stopPropagation(); guardar(s); }));
    // Que el clic en una lista no active la etiqueta que la contiene (p. ej. el chip)
    caja.addEventListener('click', (e) => e.stopPropagation());

    // Si el código cambia input.value, se actualizan las listas
    Object.defineProperty(input, 'value', {
      configurable: true,
      get: () => nativo.get.call(input),
      set: (v) => { nativo.set.call(input, v); pintar(); },
    });
    pintar();
  }

  const revisar = (raiz) => raiz.querySelectorAll?.('input[type="time"]').forEach(mejorar);
  revisar(document);
  new MutationObserver((cambios) => cambios.forEach((c) => c.addedNodes.forEach((n) => {
    if (n.nodeType !== 1) return;
    if (n.matches('input[type="time"]')) mejorar(n); else revisar(n);
  }))).observe(document.documentElement, { childList: true, subtree: true });
})();
