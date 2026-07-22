document.querySelectorAll('[data-toggle-secret]').forEach((button) => {
  button.addEventListener('click', () => {
    const code = button.parentElement.querySelector('[data-secret]');
    const visible = code.dataset.visible === '1';

    code.textContent = visible ? '********' : code.dataset.secret;
    code.dataset.visible = visible ? '0' : '1';
    button.textContent = visible ? 'Mostrar' : 'Ocultar';
  });
});
