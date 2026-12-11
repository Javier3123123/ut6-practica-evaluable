// ej07 · Acordeón accesible (patrón Accordion de WAI-ARIA APG)

const faq = document.getElementById('faq');
const soloUna = document.getElementById('soloUna');

// Lista de preguntas (botones) en el orden del documento
const preguntas = () => [...faq.querySelectorAll('.pregunta')];

// Abre o cierra una pregunta. El ESTADO vive en aria-expanded;
// el panel (hidden) se ajusta en consecuencia.
function fijarEstado(boton, abrir) {
  boton.setAttribute('aria-expanded', String(abrir));
  const panel = document.getElementById(boton.getAttribute('aria-controls'));
  panel.hidden = !abrir;
}

// 1 y 2. Delegación: un solo click en #faq para todas las preguntas.
faq.addEventListener('click', e => {
  const boton = e.target.closest('.pregunta');
  if (!boton) return;
  // Se lee el estado desde aria-expanded
  const abierta = boton.getAttribute('aria-expanded') === 'true';

  // Con «solo una»: al abrir esta, se cierran las demás
  if (soloUna.checked && !abierta) {
    preguntas().forEach(b => { if (b !== boton) fijarEstado(b, false); });
  }
  fijarEstado(boton, !abierta);
});

// 3. Teclado: flechas (circulares), Inicio y Fin mueven el foco.
// Intro y Espacio ya activan un <button> sin código extra.
faq.addEventListener('keydown', e => {
  const boton = e.target.closest('.pregunta');
  if (!boton) return;
  const lista = preguntas();
  const i = lista.indexOf(boton);
  let destino;

  switch (e.key) {
    case 'ArrowDown': destino = lista[(i + 1) % lista.length]; break;                 // circular
    case 'ArrowUp':   destino = lista[(i - 1 + lista.length) % lista.length]; break;  // circular
    case 'Home':      destino = lista[0]; break;
    case 'End':       destino = lista[lista.length - 1]; break;
    default: return;  // otras teclas: no se interfiere
  }
  e.preventDefault(); // evita que la flecha/Inicio/Fin desplacen la página
  destino.focus();
});
