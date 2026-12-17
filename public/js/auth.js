// Pantallas de cuenta: mostrar/ocultar contraseña y evitar enviar el formulario dos veces.
(() => {
  document.querySelectorAll('[data-ver]').forEach((boton) => {
    boton.addEventListener('click', () => {
      const input = boton.parentElement.querySelector('input');
      const mostrar = input.type === 'password';
      input.type = mostrar ? 'text' : 'password';
      boton.textContent = mostrar ? 'Ocultar' : 'Ver';
      boton.setAttribute('aria-label', mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña');
    });
  });

  document.querySelectorAll('.auth-form').forEach((form) => {
    form.addEventListener('submit', () => {
      const enviar = form.querySelector('[type="submit"]');
      enviar.disabled = true;
      enviar.textContent = 'Un momento…';
    });
  });
})();
