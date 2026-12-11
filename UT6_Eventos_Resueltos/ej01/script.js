// ej01 · Marcador de baloncesto

// 1. ESTADO: toda la información vive aquí, no en el HTML.
const puntos = { local: 0, visitante: 0 };
const historial = []; // cada canasta: { equipo, puntos } (para poder deshacer)

// Referencias al DOM (se buscan una sola vez)
const spanLocal = document.getElementById('puntos-local');
const spanVisitante = document.getElementById('puntos-visitante');
const cajaLocal = document.getElementById('equipo-local');
const cajaVisitante = document.getElementById('equipo-visitante');
const btnDeshacer = document.getElementById('deshacer');
const btnReiniciar = document.getElementById('reiniciar');
const aviso = document.getElementById('aviso');

// 2. pintar(): lee el estado y actualiza la pantalla.
// Los manejadores solo cambian el estado y llaman a pintar().
function pintar() {
  spanLocal.textContent = puntos.local;
  spanVisitante.textContent = puntos.visitante;
  // classList.toggle(clase, condición): añade la clase si es true y la quita si es false
  cajaLocal.classList.toggle('gana', puntos.local > puntos.visitante);
  cajaVisitante.classList.toggle('gana', puntos.visitante > puntos.local);
  // Sin historial no hay nada que deshacer
  btnDeshacer.disabled = historial.length === 0;
}

// 3. Seis botones que hacen lo mismo con datos distintos → un bucle.
// Los datos salen de data-equipo y data-puntos de cada botón.
document.querySelectorAll('[data-puntos]').forEach(boton => {
  boton.addEventListener('click', () => {
    const equipo = boton.dataset.equipo;
    const cantidad = Number(boton.dataset.puntos); // dataset siempre devuelve texto
    puntos[equipo] += cantidad;
    historial.push({ equipo, puntos: cantidad });
    aviso.textContent = `Canasta de ${cantidad} para ${equipo}.`;
    pintar();
  });
});

// 4a. Deshacer: saca la última canasta y la resta.
btnDeshacer.addEventListener('click', () => {
  const ultima = historial.pop();
  if (!ultima) return; // por seguridad (el botón ya estaría deshabilitado)
  puntos[ultima.equipo] -= ultima.puntos;
  aviso.textContent = `Deshecha la canasta de ${ultima.puntos} de ${ultima.equipo}.`;
  pintar();
});

// 4b. Reiniciar: todo a cero y se vacía el historial.
btnReiniciar.addEventListener('click', () => {
  puntos.local = 0;
  puntos.visitante = 0;
  historial.length = 0; // vacía el array sin crear otro
  aviso.textContent = 'Marcador reiniciado.';
  pintar();
});

pintar(); // estado inicial
