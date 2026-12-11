// ej04 · Reserva de mesa

const form = document.getElementById('reserva');
const nombre = document.getElementById('nombre');
const contador = document.getElementById('contador');
const comensales = document.getElementById('comensales');
const mesa = document.getElementById('mesa');
const comentarios = document.getElementById('comentarios');
const lista = document.getElementById('lista');

// Funciones de pintado (se reutilizan tras reiniciar el formulario)
function pintarContador() {
  const n = nombre.value.length;
  contador.textContent = n;
  // A partir de 35 caracteres se avisa con la clase "limite"
  contador.classList.toggle('limite', n >= 35);
}
function pintarMesa() {
  mesa.textContent = `Mesa para ${comensales.value}`;
}

// 1. input: se dispara en CADA cambio del texto → ideal para contadores.
nombre.addEventListener('input', pintarContador);

// 2. change: se dispara al CONFIRMAR el valor (en un desplegable, al elegir).
comensales.addEventListener('change', pintarMesa);

// 3. keydown: Escape vacía los comentarios.
comentarios.addEventListener('keydown', e => {
  if (e.key === 'Escape') comentarios.value = '';
});

// 4. focusin/focusout SÍ burbujean (focus/blur no), así que un solo
// manejador en el formulario sirve para todos los campos.
// closest('.grupo') sube desde el campo hasta su contenedor.
form.addEventListener('focusin', e => {
  const grupo = e.target.closest('.grupo');
  if (grupo) grupo.classList.add('foco');
});
form.addEventListener('focusout', e => {
  const grupo = e.target.closest('.grupo');
  if (grupo) grupo.classList.remove('foco');
});

// 5. submit: lo primero es preventDefault (evita recargar la página).
form.addEventListener('submit', e => {
  e.preventDefault();
  const nom = nombre.value.trim();
  if (nom === '') {       // validación: el nombre es obligatorio
    nombre.focus();
    return;
  }
  const com = comentarios.value.trim();
  const li = document.createElement('li');
  // textContent: si el usuario escribe <b>, se muestra tal cual, sin interpretarse
  li.textContent = `[${comensales.value} pers.] ${nom}` + (com ? ` — ${com}` : '');
  lista.append(li);

  form.reset();           // reset() vacía los campos pero NO dispara input ni change…
  pintarContador();       // …así que repintamos a mano el contador
  pintarMesa();           // …y el texto de la mesa
  nombre.focus();
});

pintarContador();
pintarMesa();
