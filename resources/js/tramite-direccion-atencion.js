document.querySelectorAll('[data-direccion-atencion]').forEach((contenedor) => {
    const selector = contenedor.querySelector('[data-direccion-select]');
    const detalles = contenedor.querySelector('[data-direccion-detalles]');
    if (!selector || !detalles) return;

    const actualizar = () => {
        let datos = {};
        try { datos = JSON.parse(selector.selectedOptions[0]?.dataset.direccion || '{}'); } catch { datos = {}; }
        detalles.classList.toggle('hidden', !selector.value);
        contenedor.querySelectorAll('[data-direccion-campo]').forEach((campo) => { campo.value = datos[campo.dataset.direccionCampo] ?? ''; });
    };
    selector.addEventListener('change', actualizar);
    actualizar();
});
