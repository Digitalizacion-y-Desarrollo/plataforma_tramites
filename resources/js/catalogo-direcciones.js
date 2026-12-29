const normalizar = (valor) => String(valor ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().replace(/\s+/g, ' ').toLocaleUpperCase();

export function iniciarCatalogoDomicilio(formulario) {
    const cp = formulario.querySelector('[name="cp"]');
    const colonia = formulario.querySelector('[name="colonia"]');
    const calle = formulario.querySelector('[name="domicilio"]');
    const numero = formulario.querySelector('[name="numero"]');
    const latitud = formulario.querySelector('[name="latitud"]');
    const longitud = formulario.querySelector('[name="longitud"]');
    const colonias = formulario.querySelector('#catalogo-colonias');
    const calles = formulario.querySelector('#catalogo-calles');
    const numeros = formulario.querySelector('#catalogo-numeros');
    const mensaje = formulario.querySelector('[data-catalogo-domicilio-mensaje]');
    const { indiceUrl, coordenadasUrl } = formulario.dataset;
    if (!cp || !colonia || !calle || !numero || !latitud || !longitud || !colonias || !calles || !numeros || !mensaje || !indiceUrl || !coordenadasUrl) return;

    let cargaIndice;
    let cargaPuntos;
    let revision = 0;
    const opciones = (lista, valores) => lista.replaceChildren(...[...new Set(valores.filter(Boolean).map(String))]
        .sort((a, b) => a.localeCompare(b, 'es', { numeric: true }))
        .map((valor) => Object.assign(document.createElement('option'), { value: valor })));
    const cargar = (url) => fetch(url, { headers: { Accept: 'application/json' } }).then((respuesta) => {
        if (!respuesta.ok) throw new Error('No se pudo cargar la capa');
        return respuesta.json();
    });
    const indice = () => cargaIndice ??= cargar(indiceUrl).then((datos) => datos.porCP ?? {}).catch((error) => { cargaIndice = null; throw error; });
    const puntos = () => cargaPuntos ??= cargar(coordenadasUrl).then((datos) => datos.features ?? []).catch((error) => { cargaPuntos = null; throw error; });
    const limpiarCoordenadas = () => { latitud.value = ''; longitud.value = ''; };
    const actualizar = async ({ limpiar = false, completar = true, autocolonia = false } = {}) => {
        const actual = ++revision;
        if (limpiar) limpiarCoordenadas();
        opciones(colonias, []); opciones(calles, []); opciones(numeros, []);
        const codigo = cp.value.trim();
        if (!/^\d{5}$/.test(codigo)) {
            mensaje.textContent = 'Ingresa los cinco dígitos del código postal para consultar sugerencias.';
            return;
        }
        try {
            const disponibles = (await indice())[codigo] ?? {};
            if (actual !== revision) return;
            const nombres = Object.keys(disponibles);
            opciones(colonias, nombres);
            if (autocolonia && nombres.length === 1 && !colonia.value.trim()) colonia.value = nombres[0];
            const nombre = nombres.find((valor) => normalizar(valor) === normalizar(colonia.value));
            if (!nombre) {
                mensaje.textContent = nombres.length ? 'Selecciona una colonia sugerida o escríbela manualmente.' : 'No hay sugerencias para este código postal. Puedes capturar la dirección manualmente.';
                return;
            }
            const datosColonia = disponibles[nombre];
            opciones(calles, datosColonia.calles ?? []);
            const nombreCalle = (datosColonia.calles ?? []).find((valor) => normalizar(valor) === normalizar(calle.value));
            if (!nombreCalle) {
                mensaje.textContent = 'Selecciona una calle sugerida. La colonia procede de una capa provisional; verifica los datos.';
                return;
            }
            const origenes = (datosColonia.cuadrantesOrigen ?? [nombre]).map(normalizar);
            const coincidencias = (await puntos()).filter(({ properties }) => properties
                && normalizar(properties.CP) === normalizar(codigo)
                && normalizar(properties.NOMVIAL) === normalizar(nombreCalle)
                && origenes.includes(normalizar(properties.NOMBRE_CUA)));
            if (actual !== revision) return;
            opciones(numeros, coincidencias.map(({ properties }) => properties.NUMEXT));
            if (!numero.value.trim()) {
                mensaje.textContent = 'Selecciona o escribe el número exterior para localizar las coordenadas.';
                return;
            }
            const ubicaciones = new Map();
            coincidencias.filter(({ properties }) => normalizar(properties.NUMEXT) === normalizar(numero.value)).forEach(({ properties, geometry }) => {
                const lat = properties.latitud ?? geometry?.coordinates?.[1];
                const lon = properties.longitud ?? geometry?.coordinates?.[0];
                if (lat !== undefined && lat !== null && lon !== undefined && lon !== null && Number.isFinite(Number(lat)) && Number.isFinite(Number(lon))) ubicaciones.set(`${lat},${lon}`, [lat, lon]);
            });
            if (ubicaciones.size === 1) {
                if (completar) [latitud.value, longitud.value] = [...ubicaciones.values()][0].map(String);
                mensaje.textContent = completar ? 'Coordenadas completadas con la capa. Verifica el domicilio y la ubicación.' : 'Sugerencias disponibles. Verifica el domicilio y las coordenadas guardadas.';
            } else {
                mensaje.textContent = ubicaciones.size ? 'Hay varias ubicaciones para este domicilio. Captura las coordenadas manualmente.' : 'No se encontraron coordenadas para este domicilio. Puedes capturarlas manualmente.';
            }
        } catch {
            if (actual === revision) mensaje.textContent = 'No fue posible cargar la capa. Puedes capturar el domicilio y las coordenadas manualmente.';
        }
    };
    cp.addEventListener('input', () => { colonia.value = ''; actualizar({ limpiar: true, autocolonia: true }); });
    [colonia, calle, numero].forEach((campo) => campo.addEventListener('input', () => actualizar({ limpiar: true })));
    [latitud, longitud].forEach((campo) => campo.addEventListener('input', () => { revision++; }));
    formulario.addEventListener('catalogo-domicilio:seleccionado', () => actualizar({ completar: false }));
    if (cp.value) actualizar({ completar: false });
}

document.querySelectorAll('[data-catalogo-domicilio]').forEach(iniciarCatalogoDomicilio);
