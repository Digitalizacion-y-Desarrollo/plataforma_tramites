document.querySelectorAll('[data-catalogo-domicilio]').forEach((formulario) => {
    const cp = formulario.querySelector('[name="cp"]');
    const colonia = formulario.querySelector('[name="colonia"]');
    const colonias = formulario.querySelector('#catalogo-colonias');
    const calles = formulario.querySelector('#catalogo-calles');
    const mensaje = formulario.querySelector('[data-catalogo-domicilio-mensaje]');
    const url = formulario.dataset.indiceUrl;
    if (!cp || !colonia || !colonias || !calles || !mensaje || !url) return;

    let carga;
    let consulta = 0;
    const normalizar = (valor) => valor.normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().replace(/\s+/g, ' ').toLocaleUpperCase();
    const opciones = (lista, valores) => {
        lista.replaceChildren(...[...new Set(valores)].sort((a, b) => a.localeCompare(b, 'es'))
            .map((valor) => Object.assign(document.createElement('option'), { value: valor })));
    };
    const cargar = () => {
        if (!carga) {
            carga = fetch(url, { headers: { Accept: 'application/json' } })
                .then((respuesta) => {
                    if (!respuesta.ok) throw new Error('No se pudo cargar la capa');
                    return respuesta.json();
                })
                .then((datos) => datos.porCP ?? {})
                .catch((error) => { carga = null; throw error; });
        }
        return carga;
    };
    const actualizar = async (cambioCp = false) => {
        const numeroConsulta = ++consulta;
        const codigo = cp.value.trim();
        opciones(colonias, []);
        opciones(calles, []);
        if (cambioCp) colonia.value = '';
        if (!/^[0-9]{5}$/.test(codigo)) {
            mensaje.textContent = 'Ingresa los cinco dígitos del código postal para consultar sugerencias.';
            return;
        }
        try {
            const indice = await cargar();
            if (numeroConsulta !== consulta) return;
            const disponibles = indice[codigo] ?? {};
            const nombres = Object.keys(disponibles);
            opciones(colonias, nombres);
            if (cambioCp && nombres.length === 1 && !colonia.value.trim()) {
                colonia.value = nombres[0];
            }
            const seleccion = nombres.find((nombre) => normalizar(nombre) === normalizar(colonia.value));
            opciones(calles, seleccion ? (disponibles[seleccion].calles ?? []) : []);
            mensaje.textContent = nombres.length === 0
                ? 'No hay sugerencias para este código postal. Puedes capturar la dirección manualmente.'
                : seleccion
                    ? 'Las sugerencias provienen de una capa provisional; verifica la colonia y captura el número por separado.'
                    : 'Selecciona una colonia sugerida o escríbela manualmente para continuar.';
        } catch {
            if (numeroConsulta === consulta) mensaje.textContent = 'No fue posible cargar las sugerencias. Puedes capturar la dirección manualmente.';
        }
    };
    cp.addEventListener('input', () => actualizar(true));
    colonia.addEventListener('input', () => actualizar());
    if (cp.value) actualizar();
});
