document.querySelectorAll('[data-lugares-url]').forEach((formulario) => {
    const selector = formulario.querySelector('[data-lugar-referencia]');
    const mensaje = formulario.querySelector('[data-lugar-mensaje]');
    if (!selector || !mensaje) return;
    let lugares = [];
    fetch(formulario.dataset.lugaresUrl)
        .then((respuesta) => { if (!respuesta.ok) throw new Error(); return respuesta.json(); })
        .then((datos) => {
            lugares = datos;
            lugares.forEach((lugar, indice) => selector.add(new Option(lugar.nombre, String(indice))));
        })
        .catch(() => { mensaje.textContent = 'No se pudieron cargar los lugares. Puedes capturar el domicilio manualmente.'; });
    selector.addEventListener('change', () => {
        if (selector.value === '') return;
        const lugar = lugares[Number(selector.value)];
        if (!lugar) return;
        const asignar = (campo, valor) => { const input = formulario.elements.namedItem(campo); if (input) input.value = valor ?? ''; };
        asignar('cp', lugar.cp);
        formulario.elements.namedItem('cp')?.dispatchEvent(new Event('input', { bubbles: true }));
        asignar('colonia', lugar.colonia);
        formulario.elements.namedItem('colonia')?.dispatchEvent(new Event('input', { bubbles: true }));
        asignar('domicilio', lugar.calle);
        asignar('numero', lugar.numero);
        asignar('latitud', lugar.latitud);
        asignar('longitud', lugar.longitud);
        formulario.dispatchEvent?.(new Event('catalogo-domicilio:seleccionado'));
        mensaje.textContent = 'La colonia proviene de una capa provisional. Revisa los datos; puedes modificarlos antes de guardar.';
    });
});
