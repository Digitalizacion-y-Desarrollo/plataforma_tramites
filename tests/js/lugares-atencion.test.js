import test from 'node:test';
import assert from 'node:assert/strict';

test('seleccionar un lugar completa domicilio y coordenadas sin cambiar la oficina', async () => {
    const campos = Object.fromEntries(['cp', 'colonia', 'domicilio', 'numero', 'latitud', 'longitud', 'nombre_oficina'].map((nombre) => [nombre, { value: '', dispatchEvent() {} }]));
    campos.nombre_oficina.value = 'Oficina existente';
    const selector = { value: '', opciones: [], add(opcion) { this.opciones.push(opcion); }, addEventListener(evento, callback) { this.cambiar = callback; } };
    const mensaje = { textContent: '' };
    globalThis.Option = class { constructor(texto, valor) { this.text = texto; this.value = valor; } };
    globalThis.fetch = async () => ({ ok: true, json: async () => [{ nombre: 'Palacio', cp: '57000', colonia: 'Centro', calle: 'Chimalhuacán', numero: 'SN', latitud: 19.4, longitud: -99.01 }] });
    const formulario = { dataset: { lugaresUrl: '/lugares.json' }, elements: { namedItem: (nombre) => campos[nombre] }, querySelector: (query) => query === '[data-lugar-referencia]' ? selector : mensaje };
    globalThis.document = { querySelectorAll: () => [formulario] };
    await import('../../resources/js/lugares-atencion.js');
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(selector.opciones[0].text, 'Palacio');
    selector.value = '0';
    selector.cambiar();
    assert.equal(campos.cp.value, '57000');
    assert.equal(campos.domicilio.value, 'Chimalhuacán');
    assert.equal(campos.colonia.value, 'Centro');
    assert.equal(campos.latitud.value, 19.4);
    assert.equal(campos.longitud.value, -99.01);
    assert.equal(campos.nombre_oficina.value, 'Oficina existente');
});
