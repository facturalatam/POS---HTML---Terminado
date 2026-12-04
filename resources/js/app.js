// Formularios con data-confirmar piden confirmación y bloquean el botón mientras se envían
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (form.dataset.confirmar && !window.confirm(form.dataset.confirmar)) {
    e.preventDefault();
    return;
  }
  form.querySelectorAll('button[type="submit"], button:not([type])').forEach((b) => {
    b.disabled = true;
    if (b.dataset.enviando) b.textContent = b.dataset.enviando;
  });
});

// Botones con data-imprimir abren el diálogo de impresión
document.addEventListener('click', (e) => {
  if (e.target.closest('[data-imprimir]')) window.print();
});

window.addEventListener('pageshow', (e) => {
  if (!e.persisted) return;
  document.querySelectorAll('form button[disabled]').forEach((b) => { b.disabled = false; });
});
