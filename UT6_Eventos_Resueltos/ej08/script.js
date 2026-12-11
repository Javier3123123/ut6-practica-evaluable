// ej08 · Centro de avisos con CustomEvent y AbortController

const modulos = document.getElementById('modulos');
const alternar = document.getElementById('alternar');
const contador = document.getElementById('contador');
const lista = document.getElementById('lista');
const primera = document.getElementById('primera');
const vivo = document.getElementById('vivo');

let total = 0;
let controlador = null; // AbortController activo (null = silenciado)

// PRODUCTORES. 1. Delegación en #modulos: cada botón lanza el evento
// personalizado "aviso:nuevo" con sus datos en detail. bubbles:true hace
// que el evento suba hasta document, donde escuchan los consumidores.
modulos.addEventListener('click', e => {
  const boton = e.target.closest('[data-tipo]');
  if (!boton) return;
  boton.dispatchEvent(new CustomEvent('aviso:nuevo', {
    bubbles: true,
    detail: {
      tipo: boton.dataset.tipo,
      texto: boton.dataset.texto,
      hora: new Date().toLocaleTimeString('es-ES')
    }
  }));
});

// CONSUMIDORES. 2. Todos se registran con la misma signal: un solo
// abort() los retira a la vez.
function registrarConsumidores(signal) {
  // Consumidor 1: contador
  document.addEventListener('aviso:nuevo', () => {
    total++;
    contador.textContent = total;
  }, { signal });

  // Consumidor 2: lista (el más reciente arriba → prepend)
  document.addEventListener('aviso:nuevo', e => {
    const { tipo, texto, hora } = e.detail;
    const li = document.createElement('li');
    li.textContent = `[${hora}] (${tipo}) ${texto}`;
    lista.prepend(li);
  }, { signal });

  // Consumidor 3: región aria-live, para lectores de pantalla
  document.addEventListener('aviso:nuevo', e => {
    vivo.textContent = `Aviso: ${e.detail.texto}`;
  }, { signal });

  // 3. Consumidor con once:true: se ejecuta una sola vez y se retira solo
  // (aviso de «primera vez»). Al reactivar se registra de nuevo.
  document.addEventListener('aviso:nuevo', e => {
    primera.textContent = `Primer aviso recibido: ${e.detail.texto}`;
  }, { signal, once: true });
}

// 4. Silenciar / reactivar con el mismo botón.
alternar.addEventListener('click', () => {
  if (controlador) {
    controlador.abort();      // retira todos los consumidores de golpe
    controlador = null;
    alternar.textContent = 'Reactivar avisos';
  } else {
    controlador = new AbortController(); // una señal abortada no se reutiliza: se crea otra
    registrarConsumidores(controlador.signal);
    alternar.textContent = 'Silenciar avisos';
  }
});

// Estado inicial: avisos activos
controlador = new AbortController();
registrarConsumidores(controlador.signal);
