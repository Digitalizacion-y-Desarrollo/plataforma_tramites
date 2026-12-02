const formulario = document.querySelector('[data-listas-tramites]');

if (formulario) {
    const disponibles = formulario.querySelector('[data-lista-disponibles]');
    const seleccionados = formulario.querySelector('[data-lista-seleccionados]');
    const buscador = formulario.querySelector('[data-buscar-tramites]');
    const anuncio = formulario.querySelector('[data-anuncio-listas]');
    let arrastrado = null;

    const normalizar = (texto) => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
    const elementos = (lista) => [...lista.querySelectorAll(':scope > [data-tramite-item]')];

    const actualizar = () => {
        const busqueda = normalizar(buscador.value.trim());
        let visibles = 0;
        elementos(disponibles).forEach((item) => {
            item.hidden = !normalizar(item.dataset.nombre).includes(busqueda);
            if (!item.hidden) visibles++;
        });
        const elegidos = elementos(seleccionados);
        formulario.querySelector('[data-conteo-disponibles]').textContent = `${visibles} disponibles`;
        formulario.querySelector('[data-conteo-seleccionados]').textContent = `${elegidos.length} seleccionados`;
        formulario.querySelector('[data-sin-resultados]').classList.toggle('hidden', visibles > 0);
        formulario.querySelector('[data-sin-seleccion]').classList.toggle('hidden', elegidos.length > 0);
        [...elementos(disponibles), ...elegidos].forEach((item) => {
            const seleccionado = item.parentElement === seleccionados;
            const input = item.querySelector('[data-tramite-id]');
            if (seleccionado) input.name = 'tramites[]';
            else input.removeAttribute('name');
            const boton = item.querySelector('[data-mover]');
            boton.textContent = seleccionado ? 'Quitar' : 'Agregar';
            boton.setAttribute('aria-label', `${seleccionado ? 'Quitar' : 'Agregar'} ${item.dataset.nombre}`);
            item.querySelector('[data-subir]').classList.toggle('hidden', !seleccionado);
            item.querySelector('[data-bajar]').classList.toggle('hidden', !seleccionado);
            if (seleccionado) item.hidden = false;
        });
    };

    const mover = (item, lista, antes = null) => {
        lista.insertBefore(item, antes);
        actualizar();
        anuncio.textContent = `${item.dataset.nombre}: ${lista === seleccionados ? 'en la categoría' : 'en disponibles'}.`;
    };

    formulario.addEventListener('click', (evento) => {
        const boton = evento.target.closest('button');
        const item = boton?.closest('[data-tramite-item]');
        if (!item) return;
        if (boton.matches('[data-mover]')) {
            mover(item, item.parentElement === seleccionados ? disponibles : seleccionados);
            boton.focus();
        } else if (boton.matches('[data-subir]') && item.previousElementSibling) {
            mover(item, seleccionados, item.previousElementSibling);
            boton.focus();
        } else if (boton.matches('[data-bajar]') && item.nextElementSibling) {
            mover(item, seleccionados, item.nextElementSibling.nextElementSibling);
            boton.focus();
        }
    });

    [disponibles, seleccionados].forEach((lista) => {
        lista.addEventListener('dragstart', (evento) => {
            arrastrado = evento.target.closest('[data-tramite-item]');
            if (arrastrado) evento.dataTransfer.effectAllowed = 'move';
        });
        lista.addEventListener('dragover', (evento) => {
            if (arrastrado) {
                evento.preventDefault();
                evento.dataTransfer.dropEffect = 'move';
            }
        });
        lista.addEventListener('drop', (evento) => {
            if (!arrastrado) return;
            evento.preventDefault();
            const destino = evento.target.closest('[data-tramite-item]');
            if (destino === arrastrado) return;
            const antes = destino && destino.parentElement === lista
                ? (evento.clientY < destino.getBoundingClientRect().top + destino.offsetHeight / 2 ? destino : destino.nextElementSibling)
                : null;
            mover(arrastrado, lista, antes);
            arrastrado = null;
        });
        lista.addEventListener('dragend', () => { arrastrado = null; });
    });

    buscador.addEventListener('input', actualizar);
    formulario.querySelector('[data-guardar-listas]').disabled = false;
    actualizar();
}
