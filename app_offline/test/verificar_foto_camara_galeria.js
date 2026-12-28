// PRUEBA DEL SELECTOR DE FOTO (sin navegador).
//
// La foto del animal debe poder venir de la cámara o de la galería:
//   - botón de cámara  → input con capture="environment"
//   - botón de galería → input SIN capture (el navegador muestra la galería)
//   - cancelar         → resuelve null y limpia el input temporal
//
// Uso (desde la raíz del proyecto):
//   node app_offline/test/verificar_foto_camara_galeria.js
const fs = require('fs');
const vm = require('vm');
const path = require('path');

function cargarFotos() {
  const creados = [];

  class InputFalso {
    constructor() {
      this.attributes = {};
      this.listeners = {};
      this.style = {};
      this.files = null;
      this.parentNode = null;
    }
    setAttribute(nombre, valor) { this.attributes[nombre] = String(valor); }
    addEventListener(evento, fn) { this.listeners[evento] = fn; }
    removeEventListener(evento) { delete this.listeners[evento]; }
    click() { /* el test dispara los eventos a mano */ }
    disparar(evento) {
      if (this.listeners[evento]) this.listeners[evento]();
    }
  }

  const body = {
    appendChild(elemento) { elemento.parentNode = body; },
    removeChild(elemento) { elemento.parentNode = null; },
  };

  const document = {
    createElement(tag) {
      if (tag !== 'input') throw new Error('Solo se esperaba crear un input');
      const input = new InputFalso();
      creados.push(input);
      return input;
    },
    body,
  };

  const contexto = { document, window: {}, console };
  vm.createContext(contexto);
  vm.runInContext(
    fs.readFileSync(path.join(__dirname, '..', 'js', 'fotos.js'), 'utf8'),
    contexto
  );

  return { Fotos: contexto.window.Fotos, creados };
}

async function main() {
  let correctas = 0;
  let fallas = 0;

  function probar(descripcion, condicion, detalle = '') {
    if (condicion) {
      correctas++;
      console.log('  OK    ' + descripcion + (detalle ? '  ' + detalle : ''));
    } else {
      fallas++;
      console.log('  FALLA ' + descripcion + (detalle ? '  ' + detalle : ''));
    }
  }

  console.log('=== 1. Galería: el input no fuerza la cámara ===');
  {
    const { Fotos, creados } = cargarFotos();
    const pendiente = Fotos.elegirArchivo(false);
    const input = creados[0];
    probar('No lleva capture', !('capture' in input.attributes),
      JSON.stringify(input.attributes));
    probar('Acepta imágenes', input.accept === 'image/*', input.accept);
    const archivo = { name: 'foto.jpg' };
    input.files = [archivo];
    input.disparar('change');
    const resultado = await pendiente;
    probar('Devuelve el archivo elegido', resultado === archivo);
    probar('Quita el input temporal del DOM', input.parentNode === null);
  }

  console.log('=== 2. Cámara: el input abre la cámara trasera ===');
  {
    const { Fotos, creados } = cargarFotos();
    const pendiente = Fotos.elegirArchivo(true);
    const input = creados[0];
    probar('Lleva capture=environment', input.attributes.capture === 'environment',
      input.attributes.capture);
    input.disparar('cancel');
    const resultado = await pendiente;
    probar('Cancelar devuelve null', resultado === null);
    probar('Quita el input temporal del DOM', input.parentNode === null);
  }

  console.log('\nResultado: ' + correctas + ' correctas, ' + fallas + ' con falla.');
  process.exit(fallas ? 1 : 0);
}

main().catch((error) => {
  console.error(error);
  process.exit(1);
});
