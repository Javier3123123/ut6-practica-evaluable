// ej03 · El recorrido en un menú

const registro = document.getElementById('registro');
const chkCaptura = document.getElementById('chkCaptura');
const chkDetener = document.getElementById('chkDetener');

// eventPhase devuelve un número: 1 = captura, 2 = objetivo, 3 = burbujeo
const FASES = { 1: 'captura', 2: 'objetivo', 3: 'burbujeo' };

// Añade una línea al registro. currentTarget = elemento cuyo manejador
// se ejecuta ahora; target = elemento donde se hizo clic realmente.
function anotar(e, extra = '') {
  const li = document.createElement('li');
  li.textContent =
    `currentTarget: ${e.currentTarget.id} | target: ${e.target.id} | fase: ${FASES[e.eventPhase]}${extra}`;
  registro.append(li);
}

// 1. Mismo manejador de burbujeo (click) en los cuatro niveles, con un bucle.
['enlace', 'item', 'lista', 'menu'].forEach(id => {
  const el = document.getElementById(id);
  el.addEventListener('click', e => {
    anotar(e);

    // 2. En el enlace: preventDefault evita navegar. NO detiene la propagación.
    if (id === 'enlace') e.preventDefault();

    // 4. En item: si la casilla está marcada, corta el recorrido hacia arriba.
    // (lista y menu ya no recibirán el evento en burbujeo.)
    if (id === 'item' && chkDetener.checked) {
      e.stopPropagation();
      anotar(e, ' → stopPropagation()');
    }
  });
});

// 3. Captura en menu: se registra SIEMPRE (tercer argumento true) y dentro
// se decide si anota según la casilla. En captura el recorrido va de arriba abajo,
// así que este manejador se ejecuta antes que todos los de burbujeo.
document.getElementById('menu').addEventListener('click', e => {
  if (chkCaptura.checked) anotar(e);
}, true);

document.getElementById('limpiar').addEventListener('click', () => {
  registro.textContent = '';
});
