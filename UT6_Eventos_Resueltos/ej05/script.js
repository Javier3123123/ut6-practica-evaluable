// ej05 · Películas favoritas (delegación de eventos)

const lista = document.getElementById('peliculas');
const form = document.getElementById('formPelicula');
const titulo = document.getElementById('titulo');
const contador = document.getElementById('contador');

// Crea un botón de acción. data-accion indica qué hace;
// el manejador de la lista lo leerá con dataset.
function crearBoton(accion, texto, etiqueta) {
  const b = document.createElement('button');
  b.type = 'button';
  b.dataset.accion = accion;
  b.textContent = texto;
  b.setAttribute('aria-label', etiqueta);
  if (accion === 'favorita') b.setAttribute('aria-pressed', 'false');
  return b;
}

// Crea un <li> con createElement + textContent (nunca innerHTML)
function crearPelicula(texto) {
  const li = document.createElement('li');
  const span = document.createElement('span');
  span.className = 'titulo';
  span.textContent = texto;
  li.append(
    span,
    crearBoton('favorita', '★', `Marcar ${texto} como favorita`),
    crearBoton('subir', '↑', `Subir ${texto}`),
    crearBoton('quitar', '✕', `Quitar ${texto}`)
  );
  return li;
}

function actualizarContador() {
  contador.textContent = lista.querySelectorAll('li.fav').length;
}

// UN SOLO manejador en la <ul> (delegación). Los clics en los botones
// burbujean hasta aquí; closest() encuentra el botón aunque se pulse
// sobre un hijo. Funciona también con las películas añadidas después,
// sin registrar nada nuevo.
lista.addEventListener('click', e => {
  const b = e.target.closest('[data-accion]');
  if (!b) return;                 // clic fuera de un botón de acción
  const li = b.closest('li');

  switch (b.dataset.accion) {
    case 'favorita': {
      const activa = li.classList.toggle('fav');          // alterna la clase
      b.setAttribute('aria-pressed', String(activa));     // y el estado accesible
      break;
    }
    case 'subir': {
      const anterior = li.previousElementSibling;
      if (anterior) {             // si es la primera, no hace nada
        anterior.before(li);      // mueve el li un puesto arriba
        b.focus();                // mover elementos puede perder el foco: se devuelve
      }
      break;
    }
    case 'quitar':
      li.remove();
      break;
  }
  actualizarContador();
});

// Añadir película nueva
form.addEventListener('submit', e => {
  e.preventDefault();
  const texto = titulo.value.trim();
  if (!texto) return;
  lista.append(crearPelicula(texto));
  form.reset();
  titulo.focus();
});

// Películas iniciales
['El Padrino', 'Matrix', 'Amélie'].forEach(t => lista.append(crearPelicula(t)));
actualizarContador();
