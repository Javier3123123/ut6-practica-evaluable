// ej02 · Panel de eventos del lienzo

const lienzo = document.getElementById('lienzo');
const tipo = document.getElementById('tipo');
const ventana = document.getElementById('ventana');
const dentro = document.getElementById('dentro');
const ultimo = document.getElementById('ultimo');
const tecla = document.getElementById('tecla');
const form = document.getElementById('formBusqueda');
const buscador = document.getElementById('buscador');
const resultado = document.getElementById('resultado');

// 1. mousemove: clientX/Y es la posición respecto a la VENTANA;
// offsetX/Y es respecto al propio elemento (el lienzo). Por eso en la
// esquina superior izquierda del lienzo offset ≈ 0,0 y client no.
lienzo.addEventListener('mousemove', e => {
  tipo.textContent = e.type;
  ventana.textContent = `${e.clientX}, ${e.clientY}`;
  dentro.textContent = `${e.offsetX}, ${e.offsetY}`;
});

// 2. dblclick: alterna la clase "resaltado" (toggle la pone o la quita).
lienzo.addEventListener('dblclick', () => {
  lienzo.classList.toggle('resaltado');
  ultimo.textContent = 'dblclick';
});

// 3. click con tecla modificadora: e.altKey es true si Alt estaba pulsada.
lienzo.addEventListener('click', e => {
  if (e.altKey) ultimo.textContent = 'Alt + clic';
});

// 4. keydown en el documento: muestra key / code; Escape limpia el panel.
document.addEventListener('keydown', e => {
  // Si el foco está en un campo (el buscador) no hacemos nada,
  // para no interferir con lo que el usuario escribe.
  if (e.target.tagName === 'INPUT') return;
  if (e.key === 'Escape') {
    tipo.textContent = ventana.textContent = dentro.textContent =
      ultimo.textContent = tecla.textContent = '—';
    return;
  }
  // key = carácter producido ("a"), code = tecla física ("KeyA")
  tecla.textContent = `${e.key} / ${e.code}`;
});

// 5. submit: la acción por defecto recarga la página → preventDefault().
form.addEventListener('submit', e => {
  e.preventDefault();
  const texto = buscador.value.trim();
  // textContent (no innerHTML): el texto del usuario nunca se interpreta como HTML
  resultado.textContent = texto ? `Buscarías: ${texto}` : 'Escribe algo para buscar.';
});
