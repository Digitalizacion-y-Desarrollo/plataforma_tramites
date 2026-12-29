import test from 'node:test';
import assert from 'node:assert/strict';

test('muestra y limpia los detalles independientemente en ambos formularios', async () => {
    const crearFormulario = () => {
        const campos = ['nombre_oficina', 'titular', 'cp'].map((nombre) => ({ dataset: { direccionCampo: nombre }, value: '' }));
        const detalles = { hidden: true, classList: { toggle: (clase, oculto) => { detalles.hidden = oculto; } } };
        const selector = { value: '', selectedOptions: [{ dataset: {} }], addEventListener: (evento, callback) => { selector.actualizar = callback; } };
        return { selector, detalles, campos, querySelector: (consulta) => consulta === '[data-direccion-select]' ? selector : detalles, querySelectorAll: () => campos };
    };
    const crear = crearFormulario();
    const editar = crearFormulario();
    const botonEdicion = { dataset: { tramiteDireccion: 'id' } };
    globalThis.document = { querySelectorAll: (consulta) => consulta === '[data-direccion-atencion]' ? [crear, editar] : [botonEdicion] };
    await import('../../resources/js/tramite-direccion-atencion.js');
    crear.selector.value = 'id';
    crear.selector.selectedOptions = [{ dataset: { direccion: JSON.stringify({ nombre_oficina: 'Oficina central', titular: 'Ana', cp: '01234' }) } }];
    crear.selector.actualizar();
    assert.equal(crear.detalles.hidden, false);
    assert.deepEqual(crear.campos.map((campo) => campo.value), ['Oficina central', 'Ana', '01234']);
    assert.equal(editar.detalles.hidden, true);
    crear.selector.value = '';
    crear.selector.selectedOptions = [{ dataset: {} }];
    crear.selector.actualizar();
    assert.equal(crear.detalles.hidden, true);
    assert.deepEqual(crear.campos.map((campo) => campo.value), ['', '', '']);
});
