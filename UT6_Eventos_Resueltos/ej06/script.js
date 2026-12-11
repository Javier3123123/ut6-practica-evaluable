// ej06 · Autoguardado con antirrebote (debounce)

const apuntes = document.getElementById('apuntes');
const spanPulsaciones = document.getElementById('pulsaciones');
const spanGuardados = document.getElementById('guardados');
const estado = document.getElementById('estado');
const btnGuardar = document.getElementById('guardarAhora');

let pulsaciones = 0;
let guardados = 0;
let textoGuardado = '';   // último texto guardado (simula el almacenamiento)
let temporizador = null;  // id del setTimeout pendiente

// Lo CARO: guardar. Solo se ejecuta cuando el usuario se detiene.
function guardar() {
  clearTimeout(temporizador);   // cancela lo pendiente para no guardar dos veces
  temporizador = null;

  // Si el texto no ha cambiado desde el último guardado, no cuenta
  if (apuntes.value === textoGuardado) {
    estado.textContent = 'Sin cambios nuevos que guardar.';
    return;
  }
  textoGuardado = apuntes.value;
  guardados++;
  spanGuardados.textContent = guardados;
  estado.textContent = `Guardado a las ${new Date().toLocaleTimeString('es-ES')}`;
}

// Lo BARATO (contar) se hace en cada evento input.
apuntes.addEventListener('input', () => {
  pulsaciones++;
  spanPulsaciones.textContent = pulsaciones;
  estado.textContent = 'Cambios sin guardar…';

  // Antirrebote: cada pulsación reinicia la cuenta atrás de 800 ms.
  // Solo la última pulsación llega a ejecutar guardar().
  clearTimeout(temporizador);
  temporizador = setTimeout(guardar, 800);
});

// «Guardar ahora»: guarda en el momento; guardar() ya cancela el temporizador.
btnGuardar.addEventListener('click', guardar);
