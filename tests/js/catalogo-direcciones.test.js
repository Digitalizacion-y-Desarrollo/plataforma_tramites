import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.document = { querySelectorAll: () => [], createElement: () => ({}) };
const { iniciarCatalogoDomicilio } = await import('../../resources/js/catalogo-direcciones.js');

function campo(value = '') {
    return { value, eventos: {}, addEventListener(tipo, fn) { this.eventos[tipo] = fn; }, emitir(tipo = 'input') { this.eventos[tipo]?.(); } };
}
function preparar(features) {
    const campos = Object.fromEntries(['cp', 'colonia', 'domicilio', 'numero', 'latitud', 'longitud'].map((nombre) => [nombre, campo()]));
    const listas = Object.fromEntries(['colonias', 'calles', 'numeros'].map((nombre) => [nombre, { replaceChildren(...opciones) { this.opciones = opciones; } }]));
    const mensaje = { textContent: '' };
    const formulario = { dataset: { indiceUrl: '/indice', coordenadasUrl: '/puntos' }, eventos: {}, addEventListener(tipo, fn) { this.eventos[tipo] = fn; }, querySelector(selector) {
        const nombre = selector.match(/^\[name="(.+)"\]$/)?.[1];
        return campos[nombre] ?? listas[selector.replace('#catalogo-', '')] ?? (selector === '[data-catalogo-domicilio-mensaje]' ? mensaje : null);
    } };
    globalThis.fetch = async (url) => ({ ok: true, json: async () => url === '/indice' ? { porCP: { '57820': { PERLA: { calles: ['OMBULES'], cuadrantesOrigen: ['LA PERLA - ORIENTE'] } } } } : { features } });
    iniciarCatalogoDomicilio(formulario);
    return { campos, listas, mensaje, formulario };
}
const punto = (numero, latitud, longitud) => ({ properties: { CP: '57820', NOMVIAL: 'OMBULES', NUMEXT: numero, NOMBRE_CUA: 'LA PERLA - ORIENTE', latitud, longitud } });
const esperar = () => new Promise((resolve) => setImmediate(resolve));

test('sugiere colonia, calle y número y completa solo una ubicación exacta', async () => {
    const { campos, listas } = preparar([punto('180', 19.389701, -98.99434)]);
    campos.cp.value = '57820'; campos.cp.emitir(); await esperar();
    assert.equal(campos.colonia.value, 'PERLA');
    assert.equal(listas.calles.opciones[0].value, 'OMBULES');
    campos.domicilio.value = 'OMBULES'; campos.domicilio.emitir(); await esperar();
    assert.equal(listas.numeros.opciones[0].value, '180');
    campos.numero.value = '180'; campos.numero.emitir(); await esperar();
    assert.equal(campos.latitud.value, '19.389701');
    assert.equal(campos.longitud.value, '-98.99434');
    campos.numero.value = '181'; campos.numero.emitir(); await esperar();
    assert.equal(campos.latitud.value, '');
    assert.equal(campos.longitud.value, '');
});

test('no asigna coordenadas cuando hay varias ubicaciones para el domicilio', async () => {
    const { campos, mensaje } = preparar([punto('180', 19.3, -98.9), punto('180', 19.4, -98.9)]);
    campos.cp.value = '57820'; campos.cp.emitir(); await esperar();
    campos.domicilio.value = 'OMBULES'; campos.domicilio.emitir(); await esperar();
    campos.numero.value = '180'; campos.numero.emitir(); await esperar();
    assert.equal(campos.latitud.value, '');
    assert.match(mensaje.textContent, /varias ubicaciones/);
});
