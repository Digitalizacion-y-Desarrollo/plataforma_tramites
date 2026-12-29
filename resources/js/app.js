import './bootstrap';
import './accessibility';
import Swal from 'sweetalert2';
import './catalogo-direcciones';
import './lugares-atencion';
import './tramite-direccion-atencion';
import 'sweetalert2/dist/sweetalert2.min.css';
import './categorias-tramites';

const overlayCarga = document.querySelector('[data-global-loading]');
const tituloCarga = overlayCarga?.querySelector('[data-global-loading-title]');
const mensajeCarga = overlayCarga?.querySelector('[data-global-loading-message]');
let solicitudesEnCurso = 0;

const mostrarCargaGlobal = (mensaje = 'Espera un momento, por favor.', titulo = 'Cargando información') => {
    if (!overlayCarga) return;
    if (tituloCarga) tituloCarga.textContent = titulo;
    if (mensajeCarga) mensajeCarga.textContent = mensaje;
    overlayCarga.hidden = false;
};

const ocultarCargaGlobal = () => {
    if (!overlayCarga || solicitudesEnCurso > 0) return;
    overlayCarga.hidden = true;
};

window.nezaLoading = {
    show: mostrarCargaGlobal,
    hide: ocultarCargaGlobal,
};

const fetchOriginal = window.fetch.bind(window);
window.fetch = async (...argumentos) => {
    const cargaTesoreriaVisible = document.querySelector('[data-tesoreria-loader]:not([hidden])');
    const mostrarOverlay = !cargaTesoreriaVisible;
    if (mostrarOverlay) {
        solicitudesEnCurso += 1;
        mostrarCargaGlobal('Estamos obteniendo la información solicitada.');
    }

    try {
        return await fetchOriginal(...argumentos);
    } finally {
        if (mostrarOverlay) {
            solicitudesEnCurso -= 1;
            ocultarCargaGlobal();
        }
    }
};

document.addEventListener('submit', (event) => {
    if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) return;

    const formulario = event.target;
    const esBusqueda = formulario.method.toLowerCase() === 'get';
    mostrarCargaGlobal(
        formulario.dataset.loadingMessage ?? (esBusqueda ? 'Estamos buscando la información solicitada.' : 'Estamos guardando la información.'),
        esBusqueda ? 'Buscando información' : 'Guardando información',
    );
});

document.querySelectorAll('[data-admin-navigation] a[href]').forEach((enlace) => {
    enlace.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (enlace.target === '_blank' || enlace.hasAttribute('download')) return;

        const destino = new URL(enlace.href, window.location.origin);
        if (destino.origin !== window.location.origin || destino.pathname === window.location.pathname && destino.search === window.location.search) return;

        mostrarCargaGlobal('Estamos preparando la sección seleccionada.', 'Cargando sección');
    });
});

const mensajeValidacionEnEspanol = (campo) => {
    if (!(campo instanceof HTMLInputElement || campo instanceof HTMLSelectElement || campo instanceof HTMLTextAreaElement)) return '';

    const { validity } = campo;
    if (validity.valid) {
        if (campo.dataset.mensajeValidacionNativo === 'true') {
            campo.setCustomValidity('');
            delete campo.dataset.mensajeValidacionNativo;
        }

        return '';
    }

    if (validity.customError && campo.dataset.mensajeValidacionNativo !== 'true') return campo.validationMessage;

    let mensaje = 'El valor ingresado no es válido.';
    if (validity.valueMissing) mensaje = 'Este campo es obligatorio.';
    else if (validity.typeMismatch && campo.type === 'email') mensaje = 'Ingresa un correo electrónico válido.';
    else if (validity.typeMismatch && campo.type === 'url') mensaje = 'Ingresa una URL válida.';
    else if (validity.patternMismatch) mensaje = 'El formato ingresado no es válido.';
    else if (validity.tooShort) mensaje = `Ingresa al menos ${campo.minLength} caracteres.`;
    else if (validity.tooLong) mensaje = `Ingresa como máximo ${campo.maxLength} caracteres.`;
    else if (validity.rangeUnderflow) mensaje = `Ingresa un valor mayor o igual a ${campo.min}.`;
    else if (validity.rangeOverflow) mensaje = `Ingresa un valor menor o igual a ${campo.max}.`;
    else if (validity.stepMismatch || validity.badInput) mensaje = 'Ingresa un valor válido.';

    campo.dataset.mensajeValidacionNativo = 'true';
    campo.setCustomValidity(mensaje);

    return mensaje;
};

document.addEventListener('invalid', (event) => {
    mensajeValidacionEnEspanol(event.target);
}, true);

document.addEventListener('input', (event) => {
    const campo = event.target;
    if (campo?.dataset?.mensajeValidacionNativo === 'true') {
        campo.setCustomValidity('');
        delete campo.dataset.mensajeValidacionNativo;
    }
});

document.querySelectorAll('[data-password-toggle]').forEach((boton) => {
    const campo = document.getElementById(boton.getAttribute('aria-controls'));
    if (!campo) return;

    boton.addEventListener('click', () => {
        const visible = campo.type === 'password';
        campo.type = visible ? 'text' : 'password';
        boton.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
        boton.setAttribute('aria-pressed', String(visible));
        boton.querySelector('[data-password-visible-icon]')?.classList.toggle('hidden', visible);
        boton.querySelector('[data-password-hidden-icon]')?.classList.toggle('hidden', !visible);
    });
});

document.querySelectorAll('[data-dismiss-public-notice]').forEach((button) => {
    button.addEventListener('click', () => {
        button.closest('[data-public-notice]')?.remove();
    });
});

document.querySelectorAll('[data-mapa-lectura]').forEach((lienzo) => {
    if (!window.L) return;
    const latitud = Number(lienzo.dataset.latitud);
    const longitud = Number(lienzo.dataset.longitud);
    if (!Number.isFinite(latitud) || !Number.isFinite(longitud)) return;
    const mapa = window.L.map(lienzo, { scrollWheelZoom: true, dragging: true, zoomControl: true }).setView([latitud, longitud], 18);
    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '&copy; OpenStreetMap contributors',
    }).addTo(mapa);
    window.L.marker([latitud, longitud]).addTo(mapa);
});

const cuerpo = document.body;

const apiKeyGenerada = document.querySelector('[data-api-key-generada]');

if (apiKeyGenerada?.dataset.apiKey) {
    const claveApi = apiKeyGenerada.dataset.apiKey;

    Swal.fire({
        icon: 'success',
        title: 'API Key creada',
        html: `
            <p class="mb-4 text-sm text-slate-600">Cópiala y guárdala ahora. Por seguridad no volverá a mostrarse.</p>
            <div class="rounded-lg border border-slate-200 bg-white p-4 text-left">
                <p class="text-xs font-semibold text-slate-700">API key</p>
                <div class="mt-2 flex items-center gap-2">
                    <input id="api-key-generada-input" class="min-w-0 flex-1 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-xs text-slate-700" type="text" value="${claveApi}" readonly aria-label="API Key generada">
                    <button id="api-key-copiar" type="button" class="inline-flex shrink-0 items-center gap-1.5 rounded-md border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">
                        <svg class="size-4" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v1.5a2.25 2.25 0 0 1-2.25 2.25h-9a2.25 2.25 0 0 1-2.25-2.25v-9A2.25 2.25 0 0 1 4.5 7.5H6m3-4.5h9a2.25 2.25 0 0 1 2.25 2.25v9a2.25 2.25 0 0 1-2.25 2.25H9A2.25 2.25 0 0 1 6.75 14.25v-9A2.25 2.25 0 0 1 9 3Z" /></svg>
                        <span data-api-key-copiar-texto>Copiar</span>
                    </button>
                </div>
            </div>
        `,
        confirmButtonText: 'Cerrar',
        confirmButtonColor: '#7f1d1d',
        didOpen: () => {
            const input = document.getElementById('api-key-generada-input');
            const copiar = document.getElementById('api-key-copiar');
            const textoCopiar = copiar?.querySelector('[data-api-key-copiar-texto]');

            copiar?.addEventListener('click', async () => {
                input?.select();
                input?.setSelectionRange(0, 99999);

                try {
                    await navigator.clipboard?.writeText(claveApi);
                    if (textoCopiar) textoCopiar.textContent = 'Copiada';
                } catch {
                    if (textoCopiar) textoCopiar.textContent = 'Selecciona la clave';
                }
            });
        },
    });
}

document.querySelectorAll('[data-referencia-pago-preview]').forEach((dialogo) => {
    const vistaPrevia = dialogo.querySelector('[data-referencia-pago-preview-frame]');
    const confirmar = dialogo.querySelector('[data-referencia-pago-confirmar]');
    const cargador = dialogo.querySelector('[data-referencia-pago-loader]');

    if (!vistaPrevia || !confirmar) return;

    vistaPrevia.addEventListener('load', () => {
        cargador?.setAttribute('hidden', '');
        confirmar.disabled = false;
    });

    vistaPrevia.addEventListener('error', () => {
        cargador?.setAttribute('hidden', '');
    });

    document.querySelectorAll('[data-modal-open="previsualizar-referencia-pago"]').forEach((boton) => {
        boton.addEventListener('click', () => {
            confirmar.disabled = true;
            cargador?.removeAttribute('hidden');
            vistaPrevia.src = vistaPrevia.dataset.referenciaPagoPreviewUrl;
        });
    });
});

const actualizarFormulariosDeTramite = (contenedor) => {
    if (!contenedor) return;

    const departamento = contenedor.querySelector('[data-tramite-departamento]');
    const formulario = contenedor.querySelector('[data-tramite-formulario]');
    if (!departamento || !formulario) return;
    [...formulario.options].forEach((opcion) => {
        if (!opcion.value) return;
        opcion.hidden = Boolean(departamento.value) && opcion.dataset.departamento !== departamento.value;
        opcion.disabled = opcion.hidden;
    });
    if (formulario.selectedOptions[0]?.disabled) formulario.value = '';
};

document.querySelectorAll('[data-tramite-departamento]').forEach((departamento) => {
    departamento.addEventListener('change', () => actualizarFormulariosDeTramite(departamento.closest('form')));
    actualizarFormulariosDeTramite(departamento.closest('form'));
});

document.querySelectorAll('[data-tesoreria-tramites-url]').forEach(async (campo) => {
    const lista = document.getElementById(campo.getAttribute('list'));
    const estado = document.getElementById(campo.dataset.tesoreriaTramitesStatus);
    if (!lista) return;

    try {
        const respuesta = await fetch(campo.dataset.tesoreriaTramitesUrl, { headers: { Accept: 'application/json' } });
        const contenido = await respuesta.json().catch(() => ({}));
        if (!respuesta.ok) throw new Error(contenido.message);

        const tramites = Array.isArray(contenido.data) ? contenido.data : [];
        const normalizarSeleccion = () => {
            const coincidencia = campo.value.match(/^([0-9]+)\s+-/);
            if (coincidencia) campo.value = coincidencia[1];
        };
        lista.replaceChildren(...tramites.map((tramite) => {
            const id = tramite.id ?? tramite.id_tramite ?? tramite.tramite_id;
            const nombre = tramite.nombre ?? tramite.descripcion ?? tramite.name ?? '';
            const opcion = document.createElement('option');
            opcion.value = nombre ? `${id} - ${nombre}` : String(id);
            opcion.label = tramite.area_nombre ? `${nombre} (${tramite.area_nombre})` : nombre;

            return opcion;
        }).filter((opcion) => opcion.value !== 'undefined'));
        campo.addEventListener('change', normalizarSeleccion);
        campo.closest('form')?.addEventListener('submit', normalizarSeleccion);
        if (estado) estado.textContent = tramites.length ? 'Escribe para buscar y selecciona un trámite de Tesorería.' : 'No hay trámites disponibles en Tesorería.';
    } catch {
        if (estado) estado.textContent = 'No fue posible cargar el catálogo de Tesorería. Puedes capturar el identificador manualmente.';
    }
});

const botonMenu = document.querySelector('[data-menu-movil-toggle]');
const menuMovil = document.querySelector('[data-menu-movil]');
const iconoMenuAbierto = document.querySelector('[data-menu-movil-abierto]');
const iconoMenuCerrado = document.querySelector('[data-menu-movil-cerrado]');

if (botonMenu && menuMovil && iconoMenuAbierto && iconoMenuCerrado) {
    const alternarMenu = () => {
        const abierto = menuMovil.classList.toggle('hidden') === false;
        botonMenu.setAttribute('aria-expanded', String(abierto));
        botonMenu.setAttribute('aria-label', abierto ? 'Cerrar menú de navegación' : 'Abrir menú de navegación');
        iconoMenuAbierto.classList.toggle('hidden', !abierto);
        iconoMenuCerrado.classList.toggle('hidden', abierto);
    };

    botonMenu.addEventListener('click', alternarMenu);
    menuMovil.querySelectorAll('[data-menu-movil-enlace]').forEach((enlace) => {
        enlace.addEventListener('click', () => {
            if (!menuMovil.classList.contains('hidden')) alternarMenu();
        });
    });
    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape' && !menuMovil.classList.contains('hidden')) {
            alternarMenu();
            botonMenu.focus();
        }
    });
}

document.querySelectorAll('form[data-envio-automatico]').forEach((formulario) => {
    formulario.addEventListener('change', () => formulario.requestSubmit());
});

const botonMenuAdministracion = document.querySelector('[data-admin-menu-toggle]');
const menuAdministracion = document.querySelector('#admin-sidebar');
const fondoMenuAdministracion = document.querySelector('[data-admin-menu-overlay]');

if (botonMenuAdministracion && menuAdministracion && fondoMenuAdministracion) {
    const cerrarMenuAdministracion = () => {
        cuerpo.classList.remove('admin-menu-open');
        botonMenuAdministracion.setAttribute('aria-expanded', 'false');
    };

    botonMenuAdministracion.addEventListener('click', () => {
        const abierto = cuerpo.classList.toggle('admin-menu-open');
        botonMenuAdministracion.setAttribute('aria-expanded', String(abierto));
    });

    fondoMenuAdministracion.addEventListener('click', cerrarMenuAdministracion);
    menuAdministracion.querySelectorAll('a').forEach((enlace) => enlace.addEventListener('click', cerrarMenuAdministracion));
    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape') cerrarMenuAdministracion();
    });
}

if (cuerpo.dataset.swalSuccess && !apiKeyGenerada?.dataset.apiKey) {
    Swal.fire({
        icon: 'success',
        title: 'Operación realizada',
        text: cuerpo.dataset.swalSuccess,
        confirmButtonColor: '#7f1d3f',
    });
}

if (cuerpo.dataset.swalError) {
    Swal.fire({
        icon: 'error',
        title: 'Revisa la información',
        text: cuerpo.dataset.swalError,
        confirmButtonColor: '#7f1d3f',
    });
}

if (cuerpo.dataset.solicitudActiva && cuerpo.dataset.solicitudActiva !== 'null') {
    const solicitudActiva = JSON.parse(cuerpo.dataset.solicitudActiva);

    Swal.fire({
        icon: 'info',
        title: 'Ya tienes un trámite en proceso',
        text: 'Ya existe una solicitud activa para este trámite. Consulta su estado antes de iniciar una nueva.',
        showCancelButton: true,
        confirmButtonText: 'Consultar trámite',
        cancelButtonText: 'Cerrar',
        confirmButtonColor: '#601633',
        cancelButtonColor: '#6b7280',
    }).then((resultado) => {
        if (resultado.isConfirmed && solicitudActiva.consulta_url) {
            window.location.assign(solicitudActiva.consulta_url);
        }
    });
}

const formatoTamano = (bytes) => {
    if (Number(bytes) >= 1048576) return `${(bytes / 1048576).toFixed(1)} MB`;
    if (Number(bytes) >= 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;

    return `${bytes} B`;
};

document.querySelectorAll('input[type="file"][data-file-input]').forEach((input) => {
    const contenedor = document.createElement('div');
    contenedor.className = 'mt-2 rounded-xl border border-neza-line bg-neza-canvas p-3';
    contenedor.setAttribute('data-file-preview', '');

    const renderizar = () => {
        contenedor.replaceChildren();
        const archivo = input.files?.[0];
        const limite = Number(input.dataset.maxBytes || 0);
        const excedeLimite = archivo && limite > 0 && archivo.size > limite;
        input.setCustomValidity(excedeLimite ? `El archivo no debe superar ${formatoTamano(limite)}.` : '');

        if (!archivo) {
            contenedor.classList.add('hidden');
            contenedor.removeAttribute('data-file-seleccionado');
            input.removeAttribute('aria-describedby-file');
            return;
        }

        contenedor.classList.remove('hidden');
        contenedor.setAttribute('data-file-seleccionado', '');

        const fila = document.createElement('div');
        fila.className = 'flex flex-wrap items-center justify-between gap-3';

        const descripcion = document.createElement('span');
        descripcion.className = 'flex min-w-0 items-center gap-2 text-sm text-neza-ink';
        const icono = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icono.setAttribute('class', 'size-5 shrink-0 text-neza-wine');
        icono.setAttribute('aria-hidden', 'true');
        icono.setAttribute('fill', 'none');
        icono.setAttribute('viewBox', '0 0 24 24');
        icono.setAttribute('stroke-width', '1.6');
        icono.setAttribute('stroke', 'currentColor');
        const ruta = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        ruta.setAttribute('stroke-linecap', 'round');
        ruta.setAttribute('stroke-linejoin', 'round');
        ruta.setAttribute('d', 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5V6.75a3.375 3.375 0 00-3.375-3.375H6.75A2.25 2.25 0 004.5 5.625v12.75a2.25 2.25 0 002.25 2.25h10.5a2.25 2.25 0 002.25-2.25v-4.125zM14.625 3.75V8.25h4.5');
        icono.append(ruta);
        const texto = document.createElement('span');
        texto.className = 'min-w-0 break-all';
        texto.textContent = `${archivo.name} (${formatoTamano(archivo.size)})`;
        descripcion.append(icono, texto);

        const acciones = document.createElement('div');
        acciones.className = 'flex shrink-0 gap-2';
        const quitar = document.createElement('button');
        quitar.type = 'button';
        quitar.className = 'rounded-lg border border-neza-line bg-white px-3 py-1.5 text-xs font-bold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine';
        quitar.textContent = 'Quitar archivo';
        quitar.setAttribute('aria-label', `Quitar el archivo ${archivo.name}`);
        quitar.addEventListener('click', () => {
            input.value = '';
            renderizar();
            input.focus();
        });
        acciones.append(quitar);

        fila.append(descripcion, acciones);
        contenedor.append(fila);
        if (excedeLimite) {
            const error = document.createElement('p');
            error.className = 'mt-2 text-sm text-rose-700';
            error.setAttribute('role', 'alert');
            error.textContent = input.validationMessage;
            contenedor.append(error);
        }
    };

    input.addEventListener('change', renderizar);
    input.insertAdjacentElement('afterend', contenedor);
    contenedor.classList.add('hidden');
});

const bloquearFormulario = (formulario) => {
    formulario.dataset.submitting = 'true';
    formulario.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((boton) => {
        boton.disabled = true;
        boton.setAttribute('aria-busy', 'true');

        if (boton.tagName === 'BUTTON' && !boton.querySelector('[data-submit-spinner]')) {
            const etiqueta = boton.getAttribute('aria-label') || boton.getAttribute('title') || boton.textContent.trim() || 'Enviar formulario';
            boton.classList.add('inline-flex', 'items-center', 'justify-center');
            boton.setAttribute('aria-label', `${etiqueta}. Enviando`);

            const indicador = document.createElement('span');
            indicador.dataset.submitSpinner = '';
            indicador.className = 'inline-block size-4 animate-spin rounded-full border-2 border-current border-t-transparent';
            indicador.setAttribute('aria-hidden', 'true');
            boton.replaceChildren(indicador);
        }
    });
};

document.querySelectorAll('[data-encuesta-form]').forEach((formulario) => {
    const problema = formulario.querySelector('#problema');
    const tipo = formulario.querySelector('#tipo_problema');
    const bloqueProblema = formulario.querySelector('[data-encuesta-problema]');
    const bloqueOtro = formulario.querySelector('[data-encuesta-otro]');
    const actualizar = () => {
        bloqueProblema.hidden = problema.value !== 'SI';
        bloqueOtro.hidden = problema.value !== 'SI' || tipo.value !== 'OTRO';
    };
    problema.addEventListener('change', actualizar);
    tipo.addEventListener('change', actualizar);
    actualizar();
});

document.querySelectorAll('form[method="POST"]').forEach((formulario) => {
    formulario.addEventListener('submit', async (evento) => {
        if (formulario.dataset.submitting === 'true') {
            evento.preventDefault();
            return;
        }

        if ((formulario.hasAttribute('data-confirm-delete') || formulario.hasAttribute('data-confirm-action')) && formulario.dataset.confirmed !== 'true') {
            evento.preventDefault();

            const dialogo = formulario.closest('dialog');
            const dialogoAbierto = dialogo && dialogo.open;

            if (dialogoAbierto) dialogo.close();

            const resultado = await Swal.fire({
                icon: 'warning',
                title: formulario.dataset.confirmTitle || '¿Confirmas la eliminación?',
                text: formulario.dataset.confirmText || 'Esta acción conservará el historial del registro.',
                showCancelButton: true,
                confirmButtonText: formulario.dataset.confirmButton || 'Sí, eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#b91c1c',
                cancelButtonColor: '#6b7280',
                reverseButtons: true,
            });

            if (!resultado.isConfirmed) {
                if (dialogoAbierto) dialogo.showModal();

                return;
            }

            formulario.dataset.confirmed = 'true';
            formulario.requestSubmit();
            return;
        }

        bloquearFormulario(formulario);
    });
});

document.querySelectorAll('[data-correccion-documento]').forEach((documento) => {
    const selector = documento.querySelector('[data-correccion-selector]');
    const contenedorMotivo = documento.querySelector('[data-correccion-motivo]');
    const motivo = contenedorMotivo?.querySelector('textarea');

    if (!selector || !contenedorMotivo || !motivo) {
        return;
    }

    const actualizar = () => {
        contenedorMotivo.classList.toggle('hidden', !selector.checked);
        motivo.disabled = !selector.checked;
        motivo.required = selector.checked;
    };

    selector.addEventListener('change', actualizar);
    actualizar();
});

document.querySelectorAll('[data-modal-open]').forEach((boton) => {
    boton.addEventListener('click', () => {
        const modal = document.getElementById(boton.dataset.modalOpen);

        if (!modal) return;

        if (boton.dataset.modalOpen === 'tramite-editar') {
            const formulario = modal.querySelector('#tramite-editar-form');
            const clave = modal.querySelector('#editar-clave');
            const nombre = modal.querySelector('#editar-nombre');
            const descripcion = modal.querySelector('#editar-descripcion');
            const activo = modal.querySelector('#editar-activo');

            formulario.action = boton.dataset.tramiteUpdateUrl;
            formulario.querySelector('[name="update_url"]').value = boton.dataset.tramiteUpdateUrl;
            formulario.querySelector('[name="clave_visual"]').value = boton.dataset.tramiteClave;
            clave.value = boton.dataset.tramiteClave;
            modal.querySelector('#editar-id-tramite-tesoreria').value = boton.dataset.tramiteIdTramiteTesoreria || '';
            nombre.value = boton.dataset.tramiteNombre;
            descripcion.value = boton.dataset.tramiteDescripcion;
            modal.querySelector('#editar-departamento').value = boton.dataset.tramiteDepartamento || '';
            modal.querySelector('#editar-formulario').value = boton.dataset.tramiteFormulario || '';
            const direcciones = JSON.parse(boton.dataset.tramiteDirecciones || '[]');
            modal.querySelectorAll('[name="direcciones_ids[]"]').forEach((campo) => { campo.checked = direcciones.includes(campo.value); });
            actualizarFormulariosDeTramite(formulario);
            activo.checked = boton.dataset.tramiteActivo === '1';

            modal.querySelector('#editar-duracion').value = boton.dataset.tramiteDuracion || '';
            modal.querySelector('#editar-costo').value = boton.dataset.tramiteCosto || '';
            modal.querySelector('#editar-tiempo').value = boton.dataset.tramiteTiempoEstimado || '';
            modal.querySelector('#editar-expira').value = boton.dataset.tramiteExpiraDias || '';
            modal.querySelector('#editar-flujo-pago').value = boton.dataset.tramiteFlujoPago || 'SIN_PAGO';
            modal.querySelector('#editar-origen-ficha-pago').value = boton.dataset.tramiteOrigenFichaPago || 'SISTEMA_EXTERNO';
            modal.querySelector('#editar-pago-vigencia').value = boton.dataset.tramitePagoVigencia || '';
            let detalleAdministrativo = {};
            try {
                detalleAdministrativo = JSON.parse(boton.dataset.tramiteDetalleAdministrativo || '{}');
            } catch {
                detalleAdministrativo = {};
            }
            Object.entries(detalleAdministrativo).forEach(([campo, valor]) => {
                const input = modal.querySelector(`#editar-${campo}`);
                if (input) input.value = valor || '';
            });
            modal.querySelectorAll('[name="modalidad"]').forEach((opcion) => {
                const guardadas = JSON.parse(boton.dataset.tramiteModalidades || '[]');
                const modalidad = guardadas.length > 1 ? 'MIXTO' : (guardadas[0] || '');
                opcion.checked = opcion.value === modalidad;
            });
            modal.querySelector('[name="modalidad"]:checked')?.dispatchEvent(new Event('change', { bubbles: true }));
            const requisitos = modal.querySelector('[data-requisitos-builder]');
            requisitos.dataset.requisitosInicial = boton.dataset.tramiteRequisitos || '[]';
            requisitos.dispatchEvent(new Event('requisitos-builder:reset'));
            modal.querySelectorAll('[data-list-builder]').forEach((builder) => {
                builder.dataset.listInicial = boton.dataset.tramiteProceso || '[]';
                builder.dispatchEvent(new Event('list-builder:reset'));
            });
            const faq = modal.querySelector('[data-faq-builder]');
            faq.dataset.faqInicial = boton.dataset.tramitePreguntasFrecuentes || '[]';
            faq.dispatchEvent(new Event('faq-builder:reset'));
        }

        if (boton.dataset.modalOpen === 'estado-editar') {
            const formulario = modal.querySelector('#estado-editar-form');

            formulario.action = boton.dataset.estadoUpdateUrl;
            formulario.querySelector('[name="update_url"]').value = boton.dataset.estadoUpdateUrl;
            formulario.querySelector('[name="clave_visual"]').value = boton.dataset.estadoClave;
            modal.querySelector('#estado-editar-clave').value = boton.dataset.estadoClave;
            modal.querySelector('#estado-editar-nombre').value = boton.dataset.estadoNombre;
            modal.querySelector('#estado-editar-descripcion').value = boton.dataset.estadoDescripcion;
            modal.querySelector('#estado-editar-orden').value = boton.dataset.estadoOrden;
            modal.querySelector('#estado-editar-final').checked = boton.dataset.estadoFinal === '1';
            modal.querySelector('#estado-editar-activo').checked = boton.dataset.estadoActivo === '1';
        }

        if (boton.dataset.modalOpen === 'formulario-estado-editar') {
            const formulario = modal.querySelector('#formulario-estado-editar-form');

            formulario.action = boton.dataset.feUpdateUrl;
            formulario.querySelector('[name="update_url"]').value = boton.dataset.feUpdateUrl;
            formulario.querySelector('[name="clave_visual"]').value = boton.dataset.feClave;
            modal.querySelector('#fe-editar-clave').value = boton.dataset.feClave;
            modal.querySelector('#fe-editar-nombre').value = boton.dataset.feNombre;
            modal.querySelector('#fe-editar-descripcion').value = boton.dataset.feDescripcion;
            modal.querySelector('#fe-editar-orden').value = boton.dataset.feOrden;
            modal.querySelector('#fe-editar-activo').checked = boton.dataset.feActivo === '1';
        }

        if (boton.dataset.catalogUpdateUrl) {
            const formulario = modal.querySelector('form');
            const prefijo = boton.dataset.modalOpen;

            formulario.action = boton.dataset.catalogUpdateUrl;
            formulario.querySelector('[name="update_url"]').value = boton.dataset.catalogUpdateUrl;
            formulario.querySelector('[name="clave_visual"]').value = boton.dataset.catalogClave;
            modal.querySelector(`#${prefijo}-clave`).value = boton.dataset.catalogClave;
            modal.querySelector(`#${prefijo}-nombre`).value = boton.dataset.catalogNombre;
            modal.querySelector(`#${prefijo}-orden`).value = boton.dataset.catalogOrden;
            modal.querySelector(`#${prefijo}-activo`).checked = boton.dataset.catalogActivo === '1';

            const descripcion = modal.querySelector(`#${prefijo}-descripcion`);
            if (descripcion) descripcion.value = boton.dataset.catalogDescripcion;
        }

        modal.showModal();
    });
});

document.querySelectorAll('form').forEach((formulario) => {
    const radios = formulario.querySelectorAll('[name="modalidad"]');
    const contenedor = formulario.querySelector('[data-expiracion-contenedor]');

    if (!radios.length || !contenedor) return;

    const actualizar = () => {
        const seleccion = formulario.querySelector('[name="modalidad"]:checked');
        contenedor.classList.toggle('hidden', seleccion?.value === 'PRESENCIAL');
    };

    radios.forEach((radio) => radio.addEventListener('change', actualizar));
    actualizar();
});

const leerJson = (valor, respaldo = []) => {
    try {
        const datos = JSON.parse(valor || '[]');
        return Array.isArray(datos) ? datos : respaldo;
    } catch {
        return respaldo;
    }
};

document.querySelectorAll('[data-requisitos-builder]').forEach((builder) => {
    const contenedor = builder.querySelector('[data-requisitos-secciones]');
    const ocultos = builder.querySelector('[data-requisitos-hidden]');
    const normalizar = (datos) => {
        if (datos.every((item) => typeof item === 'string')) {
            return datos.filter((item) => item.trim()).map((item) => item.trim()).length
                ? [{ titulo: 'Requisitos generales', requisitos: datos.filter((item) => item.trim()).map((item) => item.trim()) }]
                : [];
        }
        return datos.filter((item) => item && typeof item === 'object').map((item) => ({
            titulo: String(item.titulo ?? ''),
            requisitos: Array.isArray(item.requisitos) ? item.requisitos.filter((requisito) => typeof requisito === 'string' && requisito.trim()).map((requisito) => requisito.trim()) : [],
        }));
    };
    let secciones = normalizar(leerJson(builder.dataset.requisitosInicial));
    const boton = (texto, clase, accion) => {
        const elemento = document.createElement('button');
        elemento.type = 'button'; elemento.textContent = texto; elemento.className = clase; elemento.addEventListener('click', accion); return elemento;
    };
    const mover = (arreglo, indice, direccion) => {
        const destino = indice + direccion;
        if (destino < 0 || destino >= arreglo.length) return;
        [arreglo[indice], arreglo[destino]] = [arreglo[destino], arreglo[indice]];
        renderizar();
    };
    const renderizar = () => {
        contenedor.replaceChildren(); ocultos.replaceChildren();
        secciones.forEach((seccion, indiceSeccion) => {
            const tarjeta = document.createElement('article'); tarjeta.className = 'rounded-xl border border-neza-line bg-neza-canvas p-4';
            const cabecera = document.createElement('div'); cabecera.className = 'flex flex-wrap items-center gap-2';
            const titulo = document.createElement('input'); titulo.type = 'text'; titulo.placeholder = 'Título de la sección'; titulo.value = seccion.titulo; titulo.className = 'min-w-48 flex-1 rounded-lg border border-neza-line bg-white px-3 py-2 text-sm'; titulo.addEventListener('input', () => { seccion.titulo = titulo.value; const oculto = ocultos.querySelector(`[name="requisitos[${indiceSeccion}][titulo]"]`); if (oculto) oculto.value = titulo.value; });
            cabecera.append(titulo, boton('↑', 'rounded border border-neza-line px-2 py-1 text-sm', () => mover(secciones, indiceSeccion, -1)), boton('↓', 'rounded border border-neza-line px-2 py-1 text-sm', () => mover(secciones, indiceSeccion, 1)), boton('Eliminar sección', 'text-sm font-semibold text-rose-700 hover:text-rose-900', () => { secciones.splice(indiceSeccion, 1); renderizar(); }));
            tarjeta.append(cabecera);
            const requisitos = document.createElement('ul'); requisitos.className = 'mt-3 space-y-2';
            seccion.requisitos.forEach((requisito, indiceRequisito) => {
                const fila = document.createElement('li'); fila.className = 'flex items-center gap-2';
                const texto = document.createElement('span'); texto.className = 'min-w-0 flex-1 text-sm text-neza-ink'; texto.textContent = requisito;
                fila.append(texto, boton('↑', 'rounded border border-neza-line px-2 py-1 text-xs', () => mover(seccion.requisitos, indiceRequisito, -1)), boton('↓', 'rounded border border-neza-line px-2 py-1 text-xs', () => mover(seccion.requisitos, indiceRequisito, 1)), boton('Eliminar', 'text-xs font-semibold text-rose-700 hover:text-rose-900', () => { seccion.requisitos.splice(indiceRequisito, 1); renderizar(); }));
                requisitos.append(fila);
            });
            const entrada = document.createElement('input'); entrada.type = 'text'; entrada.placeholder = 'Agrega un requisito y presiona Enter'; entrada.className = 'mt-3 w-full rounded-lg border border-neza-line bg-white px-3 py-2 text-sm';
            const agregar = () => { const valor = entrada.value.trim(); if (!valor) return; seccion.requisitos.push(valor); renderizar(); };
            entrada.addEventListener('keydown', (evento) => { if (evento.key === 'Enter') { evento.preventDefault(); agregar(); } });
            tarjeta.append(requisitos, entrada, boton('Agregar requisito', 'mt-2 rounded-lg border border-neza-wine px-3 py-2 text-sm font-semibold text-neza-wine hover:bg-neza-wine-soft', agregar));
            contenedor.append(tarjeta);
            const ocultoTitulo = document.createElement('input'); ocultoTitulo.type = 'hidden'; ocultoTitulo.name = `requisitos[${indiceSeccion}][titulo]`; ocultoTitulo.value = seccion.titulo; ocultos.append(ocultoTitulo);
            seccion.requisitos.forEach((requisito, indiceRequisito) => { const oculto = document.createElement('input'); oculto.type = 'hidden'; oculto.name = `requisitos[${indiceSeccion}][requisitos][${indiceRequisito}]`; oculto.value = requisito; ocultos.append(oculto); });
        });
    };
    builder.querySelector('[data-requisitos-agregar-seccion]').addEventListener('click', () => { secciones.push({ titulo: '', requisitos: [] }); renderizar(); });
    builder.addEventListener('requisitos-builder:reset', () => { secciones = normalizar(leerJson(builder.dataset.requisitosInicial)); renderizar(); });
    renderizar();
});

document.querySelectorAll('[data-list-builder]').forEach((builder) => {
    const input = builder.querySelector('[data-list-input]');
    const agregar = builder.querySelector('[data-list-add]');
    const lista = builder.querySelector('[data-list-items]');
    const ocultos = builder.querySelector('[data-list-hidden]');
    const nombre = builder.dataset.listName;
    let elementos = leerJson(builder.dataset.listInicial).filter((elemento) => typeof elemento === 'string' && elemento.trim());

    const renderizar = () => {
        lista.replaceChildren();
        ocultos.replaceChildren();
        elementos.forEach((elemento, indice) => {
            const fila = document.createElement('li');
            fila.className = 'flex items-center justify-between gap-3 rounded-lg bg-neza-canvas px-3 py-2 text-sm text-neza-ink';
            fila.append(document.createTextNode(elemento));
            const eliminar = document.createElement('button');
            eliminar.type = 'button';
            eliminar.className = 'shrink-0 font-semibold text-rose-700 hover:text-rose-900';
            eliminar.textContent = 'Eliminar';
            eliminar.setAttribute('aria-label', `Eliminar ${elemento}`);
            eliminar.addEventListener('click', () => { elementos.splice(indice, 1); renderizar(); });
            fila.append(eliminar);
            lista.append(fila);
            const oculto = document.createElement('input');
            oculto.type = 'hidden';
            oculto.name = `${nombre}[]`;
            oculto.value = elemento;
            ocultos.append(oculto);
        });
    };
    const agregarElemento = () => {
        const valor = input.value.trim();
        if (!valor) return;
        elementos.push(valor);
        input.value = '';
        renderizar();
        input.focus();
    };
    agregar.addEventListener('click', agregarElemento);
    input.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter') { evento.preventDefault(); agregarElemento(); }
    });
    builder.addEventListener('list-builder:reset', () => { elementos = leerJson(builder.dataset.listInicial).filter((elemento) => typeof elemento === 'string' && elemento.trim()); renderizar(); });
    renderizar();
});

document.querySelectorAll('[data-faq-builder]').forEach((builder) => {
    const pregunta = builder.querySelector('[data-faq-question]');
    const respuesta = builder.querySelector('[data-faq-answer]');
    const agregar = builder.querySelector('[data-faq-add]');
    const lista = builder.querySelector('[data-faq-items]');
    const ocultos = builder.querySelector('[data-faq-hidden]');
    let elementos = leerJson(builder.dataset.faqInicial).filter((elemento) => elemento?.pregunta && elemento?.respuesta);

    const renderizar = () => {
        lista.replaceChildren();
        ocultos.replaceChildren();
        elementos.forEach((elemento, indice) => {
            const tarjeta = document.createElement('article');
            tarjeta.className = 'rounded-lg bg-neza-canvas p-3 text-sm';
            const titulo = document.createElement('p'); titulo.className = 'font-semibold text-neza-ink'; titulo.textContent = elemento.pregunta;
            const texto = document.createElement('p'); texto.className = 'mt-1 text-neza-muted'; texto.textContent = elemento.respuesta;
            const eliminar = document.createElement('button'); eliminar.type = 'button'; eliminar.className = 'mt-2 font-semibold text-rose-700 hover:text-rose-900'; eliminar.textContent = 'Eliminar';
            eliminar.addEventListener('click', () => { elementos.splice(indice, 1); renderizar(); });
            tarjeta.append(titulo, texto, eliminar); lista.append(tarjeta);
            ['pregunta', 'respuesta'].forEach((campo) => { const oculto = document.createElement('input'); oculto.type = 'hidden'; oculto.name = `preguntas_frecuentes[${indice}][${campo}]`; oculto.value = elemento[campo]; ocultos.append(oculto); });
        });
    };
    const agregarElemento = () => {
        if (!pregunta.value.trim() || !respuesta.value.trim()) return;
        elementos.push({ pregunta: pregunta.value.trim(), respuesta: respuesta.value.trim() });
        pregunta.value = ''; respuesta.value = ''; renderizar(); pregunta.focus();
    };
    agregar.addEventListener('click', agregarElemento);
    builder.addEventListener('faq-builder:reset', () => { elementos = leerJson(builder.dataset.faqInicial).filter((elemento) => elemento?.pregunta && elemento?.respuesta); renderizar(); });
    renderizar();
});

document.querySelectorAll('[data-modal-close]').forEach((boton) => {
    boton.addEventListener('click', () => document.getElementById(boton.dataset.modalClose)?.close());
});

const modalDocumento = document.querySelector('#documento-previsualizador');
const marcoDocumento = document.querySelector('#documento-previsualizador-marco');
const tituloDocumento = document.querySelector('#documento-previsualizador-titulo');
const imagenDocumento = document.querySelector('#documento-previsualizador-imagen');
const areaImagenDocumento = modalDocumento?.querySelector('[data-image-preview-stage]');
const controlesImagenDocumento = modalDocumento?.querySelector('[data-image-preview-controls]');
const valorZoomImagen = modalDocumento?.querySelector('[data-image-zoom-value]');

if (modalDocumento && marcoDocumento && tituloDocumento) {
    const escalasImagen = [100, 125, 150, 175, 200, 250];
    const clasesEscala = ['max-h-[calc(72vh-2rem)]', 'w-auto', 'max-w-full', 'h-auto', 'max-h-none', 'w-[125%]', 'w-[150%]', 'w-[175%]', 'w-[200%]', 'w-[250%]'];
    let indiceEscalaImagen = 0;
    const aplicarZoomImagen = () => {
        if (!imagenDocumento) return;
        imagenDocumento.classList.remove(...clasesEscala);
        if (indiceEscalaImagen === 0) {
            imagenDocumento.classList.add('max-h-[calc(72vh-2rem)]', 'w-auto', 'max-w-full');
        } else {
            imagenDocumento.classList.add('h-auto', 'max-h-none', `w-[${escalasImagen[indiceEscalaImagen]}%]`);
        }
        if (valorZoomImagen) valorZoomImagen.value = indiceEscalaImagen === 0 ? 'Ajustar' : `${escalasImagen[indiceEscalaImagen]}%`;
    };
    const restablecerZoomImagen = () => {
        indiceEscalaImagen = 0;
        aplicarZoomImagen();
        areaImagenDocumento?.scrollTo({ top: 0, left: 0 });
    };

    document.querySelectorAll('[data-document-preview]').forEach((boton) => {
        boton.addEventListener('click', () => {
            tituloDocumento.textContent = boton.dataset.documentName || 'Previsualización del documento';
            const esImagen = boton.dataset.documentIsImage === 'true';
            marcoDocumento.hidden = esImagen;
            areaImagenDocumento?.toggleAttribute('hidden', !esImagen);
            controlesImagenDocumento?.toggleAttribute('hidden', !esImagen);
            if (esImagen && imagenDocumento) {
                marcoDocumento.src = 'about:blank';
                imagenDocumento.src = boton.dataset.previewUrl || '';
                restablecerZoomImagen();
            } else {
                imagenDocumento?.removeAttribute('src');
                marcoDocumento.src = boton.dataset.previewUrl || 'about:blank';
            }
            modalDocumento.showModal();
        });
    });

    modalDocumento.querySelector('[data-image-zoom-in]')?.addEventListener('click', () => {
        indiceEscalaImagen = Math.min(indiceEscalaImagen + 1, escalasImagen.length - 1);
        aplicarZoomImagen();
    });
    modalDocumento.querySelector('[data-image-zoom-out]')?.addEventListener('click', () => {
        indiceEscalaImagen = Math.max(indiceEscalaImagen - 1, 0);
        aplicarZoomImagen();
    });
    modalDocumento.querySelector('[data-image-zoom-reset]')?.addEventListener('click', restablecerZoomImagen);

    const cerrarPrevisualizador = () => {
        marcoDocumento.src = 'about:blank';
        imagenDocumento?.removeAttribute('src');
        modalDocumento.close();
    };

    modalDocumento.querySelector('[data-document-preview-close]')?.addEventListener('click', cerrarPrevisualizador);
    modalDocumento.addEventListener('cancel', () => {
        marcoDocumento.src = 'about:blank';
        imagenDocumento?.removeAttribute('src');
    });
}

document.querySelectorAll('dialog[open]').forEach((modal) => {
    modal.removeAttribute('open');
    modal.showModal();
});

const departamentoInput = document.querySelector('[data-departamento-input]');
const departamentoIdInput = document.querySelector('[data-departamento-id]');
const subdepartamentoContenedor = document.querySelector('#subdepartamento-contenedor');
const subdepartamentoInput = document.querySelector('[data-subdepartamento-input]');
const subdepartamentoIdInput = document.querySelector('[data-subdepartamento-id]');
const subdepartamentosDestino = document.querySelector('#subdepartamentos-accesos');

if (departamentoInput && departamentoIdInput && subdepartamentoContenedor && subdepartamentoInput && subdepartamentoIdInput && subdepartamentosDestino) {
    const opcionesDepartamento = [...document.querySelectorAll('#departamentos-accesos option')];
    const opcionesSubdepartamento = [...document.querySelectorAll('#subdepartamentos-origen option')];

    const sincronizarDepartamento = (preservarSeleccionInicial = false) => {
        let departamento = opcionesDepartamento.find((opcion) => opcion.value === departamentoInput.value);

        if (!departamento && preservarSeleccionInicial && departamentoIdInput.value) {
            departamento = opcionesDepartamento.find((opcion) => opcion.dataset.departamentoId === departamentoIdInput.value);
            if (departamento) departamentoInput.value = departamento.value;
        }
        const departamentoId = departamento?.dataset.departamentoId ?? '';
        const subdepartamentos = opcionesSubdepartamento.filter((opcion) => opcion.dataset.parentId === departamentoId);

        departamentoIdInput.value = departamentoId;
        subdepartamentosDestino.replaceChildren(...subdepartamentos.map((opcion) => opcion.cloneNode(true)));
        subdepartamentoContenedor.classList.toggle('hidden', subdepartamentos.length === 0);

        if (subdepartamentos.length === 0) {
            subdepartamentoInput.value = '';
            subdepartamentoIdInput.value = '';
        }
    };

    const sincronizarSubdepartamento = (preservarSeleccionInicial = false) => {
        let subdepartamento = [...subdepartamentosDestino.options]
            .find((opcion) => opcion.value === subdepartamentoInput.value);

        if (!subdepartamento && preservarSeleccionInicial && subdepartamentoIdInput.value) {
            subdepartamento = [...subdepartamentosDestino.options]
                .find((opcion) => opcion.dataset.subdepartamentoId === subdepartamentoIdInput.value);
            if (subdepartamento) subdepartamentoInput.value = subdepartamento.value;
        }

        subdepartamentoIdInput.value = subdepartamento?.dataset.subdepartamentoId ?? '';
    };

    departamentoInput.addEventListener('input', () => sincronizarDepartamento());
    subdepartamentoInput.addEventListener('input', () => sincronizarSubdepartamento());
    sincronizarDepartamento(true);
    sincronizarSubdepartamento(true);
}

document.querySelectorAll('[data-opciones-builder]').forEach((builder) => {
    const formulario = builder.closest('form');
    const tipo = formulario?.querySelector('[data-tipo-campo]');
    const input = builder.querySelector('[data-opcion-input]');
    const botonAgregar = builder.querySelector('[data-agregar-opcion]');
    const lista = builder.querySelector('[data-opciones-lista]');
    const valor = builder.querySelector('[data-opciones-valor]');
    const tiposConOpciones = ['SELECT', 'MULTISELECT', 'RADIO'];

    if (!tipo || !input || !botonAgregar || !lista || !valor) {
        return;
    }

    let opciones = valor.value.split('\n').map((opcion) => opcion.trim()).filter(Boolean);

    const renderizarOpciones = () => {
        valor.value = opciones.join('\n');
        lista.replaceChildren();

        opciones.forEach((opcion, indice) => {
            const elemento = document.createElement('span');
            elemento.className = 'inline-flex items-center gap-2 rounded-full bg-neza-wine-soft px-3 py-1 text-sm text-neza-wine';
            elemento.append(document.createTextNode(opcion));

            const eliminar = document.createElement('button');
            eliminar.type = 'button';
            eliminar.className = 'text-xs font-semibold hover:text-rose-700';
            eliminar.setAttribute('aria-label', `Eliminar opción ${opcion}`);
            eliminar.textContent = 'Eliminar';
            eliminar.addEventListener('click', () => {
                opciones.splice(indice, 1);
                renderizarOpciones();
            });

            elemento.append(eliminar);
            lista.append(elemento);
        });
    };

    const agregarOpcion = () => {
        const opcion = input.value.trim();

        if (!opcion || opciones.includes(opcion)) {
            return;
        }

        opciones.push(opcion);
        input.value = '';
        renderizarOpciones();
    };

    const actualizarVisibilidad = () => {
        const mostrar = tiposConOpciones.includes(tipo.value);
        builder.classList.toggle('hidden', !mostrar);

        if (!mostrar) {
            opciones = [];
            renderizarOpciones();
        }
    };

    input.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter') {
            evento.preventDefault();
            agregarOpcion();
        }
    });
    botonAgregar.addEventListener('click', agregarOpcion);
    tipo.addEventListener('change', actualizarVisibilidad);

    renderizarOpciones();
    actualizarVisibilidad();
});

document.querySelectorAll('[data-plantillas-pregunta]').forEach((contenedor) => {
    const formulario = contenedor.closest('form');
    const etiqueta = formulario?.querySelector('input[name="etiqueta"]');
    const tipo = formulario?.querySelector('[data-tipo-campo]');

    if (!formulario || !etiqueta || !tipo) {
        return;
    }

    contenedor.querySelectorAll('button[data-etiqueta][data-tipo]').forEach((boton) => {
        boton.addEventListener('click', () => {
            etiqueta.value = boton.dataset.etiqueta;
            tipo.value = boton.dataset.tipo;
            tipo.dispatchEvent(new Event('change', { bubbles: true }));
            etiqueta.focus();
        });
    });
});

document.querySelectorAll('[data-orden-campos]').forEach((constructor) => {
    const listas = [...constructor.querySelectorAll('[data-campos-lista]')];
    const url = constructor.dataset.ordenUrl;
    const token = constructor.dataset.csrfToken;
    let campoArrastrado = null;
    const tarjetasDe = (lista) => [...lista.children].filter((elemento) => elemento.matches('[data-campo-id]'));

    const posicionPosterior = (lista, cursorY) => tarjetasDe(lista).find((tarjeta) => {
        const rectangulo = tarjeta.getBoundingClientRect();
        return cursorY < rectangulo.top + rectangulo.height / 2;
    });

    const guardarOrden = async () => {
        const campos = listas.flatMap((lista) => tarjetasDe(lista).map((tarjeta, indice) => ({ id: tarjeta.dataset.campoId, seccion_id: lista.dataset.seccionId, orden: indice + 1 })));
        const respuesta = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ campos }) });
        if (!respuesta.ok) window.location.reload();
    };

    constructor.querySelectorAll('[data-campo-id]').forEach((tarjeta) => {
        tarjeta.addEventListener('dragstart', (evento) => {
            if (evento.target.closest('button, input, select, textarea, summary, form')) {
                evento.preventDefault();
                return;
            }
            campoArrastrado = tarjeta;
            tarjeta.classList.add('opacity-50');
            evento.dataTransfer.effectAllowed = 'move';
        });
        tarjeta.addEventListener('dragend', () => {
            tarjeta.classList.remove('opacity-50');
            campoArrastrado = null;
        });
    });

    listas.forEach((lista) => {
        lista.addEventListener('dragover', (evento) => {
            if (!campoArrastrado) return;
            evento.preventDefault();
            lista.querySelector('[data-lista-vacia]')?.remove();
            const posterior = posicionPosterior(lista, evento.clientY);
            if (posterior) lista.insertBefore(campoArrastrado, posterior);
            else lista.append(campoArrastrado);
        });
        lista.addEventListener('drop', async (evento) => {
            if (!campoArrastrado) return;
            evento.preventDefault();
            await guardarOrden();
        });
    });
});

document.querySelectorAll('[data-formulario-preview]').forEach((vista) => {
    vista.closest('form')?.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter' && !evento.isComposing) evento.preventDefault();
    });
document.querySelectorAll('[data-domicilio]').forEach((domicilio) => {
    const codigoPostal = domicilio.querySelector('[data-domicilio-campo="codigo_postal"]');
    const colonia = domicilio.querySelector('[data-domicilio-campo="colonia"]');
    const calle = domicilio.querySelector('[data-domicilio-campo="calle"]');
    const numero = domicilio.querySelector('[data-domicilio-campo="numero"]');
    const colonias = domicilio.querySelector('[data-domicilio-colonias]');
    const calles = domicilio.querySelector('[data-domicilio-calles]');
    const numeros = domicilio.querySelector('[data-domicilio-numeros]');
    const latitud = domicilio.querySelector('[data-domicilio-latitud]');
    const longitud = domicilio.querySelector('[data-domicilio-longitud]');
    const mensaje = domicilio.querySelector('[data-domicilio-mensaje]');
    const url = domicilio.dataset.indiceUrl;
    const coordenadasUrl = domicilio.dataset.coordenadasUrl;
    let indice;
    let cargaIndice;
    let cargaCoordenadas;

    if (!codigoPostal || !colonia || !calle || !colonias || !calles || !latitud || !longitud || !url) return;

    const normalizar = (valor) => String(valor ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim()
        .replace(/\s+/g, ' ')
        .toLocaleUpperCase();
    const opciones = (lista, valores) => {
        if (!lista) return;
        const unicos = [...new Set(valores.map(String))].sort((a, b) => a.localeCompare(b, 'es'));
        lista.replaceChildren(...unicos.map((valor) => Object.assign(document.createElement('option'), { value: valor })));
    };
    const informar = (texto, estado = 'normal') => {
        if (!mensaje) return;
        mensaje.textContent = texto;
        mensaje.className = `mt-3 rounded-lg border px-3 py-2 text-sm ${estado === 'correcto' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-neza-line bg-white text-neza-muted'}`;
    };
    const limpiarUbicacion = () => { latitud.value = ''; longitud.value = ''; };
    const limpiarCalleYNumeros = () => {
        calle.value = '';
        if (numero) numero.value = '';
        opciones(calles, []);
        opciones(numeros, []);
        limpiarUbicacion();
    };
    let coloniaSeleccionada = '';
    let calleSeleccionada = '';
    const cargarIndice = async () => {
        if (indice) return indice;
        if (!cargaIndice) {
            cargaIndice = fetch(url, { headers: { Accept: 'application/json' } })
                .then((respuesta) => { if (!respuesta.ok) throw new Error(); return respuesta.json(); })
                .then((datos) => { indice = datos.porColonia ?? {}; return indice; });
        }
        return cargaIndice;
    };
    const actualizarColonia = async () => {
        try {
            const coloniasDisponibles = await cargarIndice();
            const nombre = Object.keys(coloniasDisponibles).find((clave) => normalizar(clave) === normalizar(colonia.value));
            if (!nombre) {
                if (coloniaSeleccionada) {
                    codigoPostal.value = '';
                    limpiarCalleYNumeros();
                    coloniaSeleccionada = '';
                }
                informar('Selecciona una colonia de la lista para completar automáticamente el código postal y las calles.');

                return;
            }
            const datos = coloniasDisponibles[nombre];
            if (coloniaSeleccionada === nombre) return;
            limpiarCalleYNumeros();
            coloniaSeleccionada = nombre;
            codigoPostal.value = (datos.codigosPostales ?? [])[0] ?? '';
            opciones(calles, datos.calles ?? []);
            informar(`Colonia seleccionada. Código postal ${codigoPostal.value || 'no disponible'} y ${datos.calles?.length ?? 0} calles disponibles.`, 'correcto');
        } catch {
            informar('No fue posible cargar las opciones de domicilio. Intenta nuevamente.', 'normal');
        }
    };
    const cargarCoordenadas = async () => {
        if (!coordenadasUrl) return [];
        if (!cargaCoordenadas) {
            cargaCoordenadas = fetch(coordenadasUrl, { headers: { Accept: 'application/json' } })
                .then((respuesta) => { if (!respuesta.ok) throw new Error(); return respuesta.json(); })
                .then((datos) => datos.features ?? []);
        }
        return cargaCoordenadas;
    };
    const actualizarCoordenadas = async () => {
        if (!calle.value || !numero?.value || !codigoPostal.value) return;
        try {
            const normalizarCoordenada = (valor) => String(valor ?? '').trim().toLocaleUpperCase();
            const punto = (await cargarCoordenadas()).find(({ properties }) =>
                normalizarCoordenada(properties.NOMVIAL) === normalizarCoordenada(calle.value)
                && normalizarCoordenada(properties.NUMEXT) === normalizarCoordenada(numero.value)
                && normalizarCoordenada(properties.CP) === normalizarCoordenada(codigoPostal.value));
            latitud.value = punto ? String(punto.properties.latitud ?? punto.geometry?.coordinates?.[1] ?? '') : '';
            longitud.value = punto ? String(punto.properties.longitud ?? punto.geometry?.coordinates?.[0] ?? '') : '';
        } catch { latitud.value = ''; longitud.value = ''; }
    };
    const actualizarCalle = async () => {
        if (!calle.value) return;
        const calleElegida = normalizar(calle.value);
        if (calleElegida === calleSeleccionada) return;
        calleSeleccionada = calleElegida;
        if (numero) numero.value = '';
        opciones(numeros, []);
        limpiarUbicacion();
        if (!codigoPostal.value) return;
        try {
            const numerosDisponibles = (await cargarCoordenadas())
                .filter(({ properties }) => normalizar(properties.NOMVIAL) === calleElegida
                    && normalizar(properties.CP) === normalizar(codigoPostal.value))
                .map(({ properties }) => properties.NUMEXT)
                .filter(Boolean);
            opciones(numeros, numerosDisponibles);
            informar(numerosDisponibles.length
                ? 'Calle seleccionada. Puedes elegir un número de la lista o escribirlo manualmente.'
                : 'Calle seleccionada. Escribe tu número exterior.', 'correcto');
        } catch {
            informar('Calle seleccionada. Escribe tu número exterior.', 'correcto');
        }
    };

    cargarIndice().then((coloniasDisponibles) => opciones(colonias, Object.keys(coloniasDisponibles))).catch(() => {});
    colonia.addEventListener('input', actualizarColonia);
    colonia.addEventListener('change', actualizarColonia);
    calle.addEventListener('input', actualizarCalle);
    calle.addEventListener('change', actualizarCalle);
    calle.addEventListener('input', actualizarCoordenadas);
    numero?.addEventListener('input', actualizarCoordenadas);
    if (colonia.value) actualizarColonia();
});

document.querySelectorAll('[data-mapa-ubicacion]').forEach((contenedor) => {
    if (!window.L) return;
    const lienzo = contenedor.querySelector('[data-mapa-lienzo]');
    const latitud = contenedor.querySelector('[name$="[latitud]"]');
    const longitud = contenedor.querySelector('[name$="[longitud]"]');
    const mensaje = contenedor.querySelector('[data-mapa-mensaje]');
    const domicilioId = contenedor.dataset.domicilioOrigen;
    if (!lienzo || !latitud || !longitud || !domicilioId) return;

    const mapa = window.L.map(lienzo).setView([19.4869, -99.1854], 13);
    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '&copy; OpenStreetMap contributors',
    }).addTo(mapa);
    let marcador;
    const fijar = (lat, lng) => {
        const punto = [Number(lat), Number(lng)];
        if (!marcador) marcador = window.L.marker(punto, { draggable: true }).addTo(mapa);
        else marcador.setLatLng(punto);
        marcador.on('dragend', () => fijar(marcador.getLatLng().lat, marcador.getLatLng().lng));
        latitud.value = punto[0].toFixed(7);
        longitud.value = punto[1].toFixed(7);
    };
    if (latitud.value && longitud.value) fijar(latitud.value, longitud.value);
    mapa.on('click', (evento) => fijar(evento.latlng.lat, evento.latlng.lng));
    contenedor.querySelector('[data-mapa-ubicar]')?.addEventListener('click', async () => {
        const origen = document.querySelector(`[data-campo-destino="${domicilioId}"]`);
        const latitudDomicilio = origen?.querySelector('[data-domicilio-latitud]')?.value;
        const longitudDomicilio = origen?.querySelector('[data-domicilio-longitud]')?.value;
        if (!latitudDomicilio || !longitudDomicilio) { mensaje.textContent = 'Completa calle, número y código postal con un domicilio localizado en la capa para ubicar el croquis.'; return; }
        fijar(latitudDomicilio, longitudDomicilio);
        mapa.setView([latitudDomicilio, longitudDomicilio], 18);
        mensaje.textContent = 'Ubicación obtenida del domicilio. Puedes ajustar el marcador.';
    });
});
    if (!vista.matches('form')) {
    const obtenerValor = (campoId) => {
        const controles = [...vista.querySelectorAll(`[data-campo-control="${campoId}"]`)];
        const control = controles[0];

        if (!control) {
            return '';
        }

        if (control.type === 'radio') {
            return controles.find((elemento) => elemento.checked)?.dataset.valorCondicional ?? '';
        }

        if (control.type === 'checkbox') {
            return control.checked ? 'true' : '';
        }

        if (control.tagName === 'SELECT') {
            return [...control.selectedOptions]
                .map((opcion) => opcion.dataset.valorCondicional ?? opcion.text)
                .join(', ');
        }

        return control.value ?? '';
    };

    const comparar = (valor, operador, esperado) => {
        const actual = String(valor).trim().toLocaleLowerCase();
        const comparado = String(esperado ?? '').trim().toLocaleLowerCase();

        switch (operador) {
            case 'EQUALS': return actual === comparado;
            case 'NOT_EQUALS': return actual !== comparado;
            case 'CONTAINS': return actual.includes(comparado);
            case 'GREATER_THAN': return Number(actual) > Number(comparado);
            case 'LESS_THAN': return Number(actual) < Number(comparado);
            case 'IS_EMPTY': return actual === '';
            case 'IS_NOT_EMPTY': return actual !== '';
            default: return false;
        }
    };

    const aplicarCondiciones = () => {
        vista.querySelectorAll('[data-campo-destino]').forEach((destino) => {
            const gruposDestino = (destino.dataset.gruposDestino ?? '').split(',').filter(Boolean);
            const condicionesGrupo = [...vista.querySelectorAll('[data-grupo-condicion]')]
                .filter((condicion) => gruposDestino.includes(condicion.dataset.grupoDestino));
            const condiciones = [...destino.querySelectorAll('[data-condicion]'), ...condicionesGrupo];
            const evaluar = (accion) => condiciones.filter((condicion) => condicion.dataset.accion === accion)
                .map((condicion) => comparar(obtenerValor(condicion.dataset.origen), condicion.dataset.operador, condicion.dataset.valor));
            const mostrar = evaluar('SHOW');
            const ocultar = evaluar('HIDE');
            const requerir = evaluar('REQUIRE');
            const opcional = evaluar('OPTIONAL');
            const visible = (mostrar.length === 0 || mostrar.every(Boolean)) && !ocultar.some(Boolean);
            let obligatorio = destino.dataset.requeridoInicial === 'true';

            if (requerir.length > 0) obligatorio = requerir.every(Boolean);
            if (opcional.some(Boolean)) obligatorio = false;

            destino.classList.toggle('hidden', !visible);
            destino.querySelectorAll('[data-campo-control]').forEach((control) => {
                control.required = obligatorio && visible;
                control.setAttribute('aria-required', obligatorio && visible ? 'true' : 'false');
            });
        });
    };

    vista.querySelectorAll('[data-campo-control]').forEach((control) => {
        control.addEventListener('input', aplicarCondiciones);
        control.addEventListener('change', aplicarCondiciones);
    });

    aplicarCondiciones();
    }
});

document.querySelectorAll('[data-reenviar-en]').forEach((boton) => {
    const disponibleEn = Number(boton.dataset.reenviarEn) * 1000;
    const etiqueta = boton.textContent.trim();
    const actualizar = () => {
        const segundos = Math.max(0, Math.ceil((disponibleEn - Date.now()) / 1000));
        boton.disabled = segundos > 0;
        boton.textContent = segundos > 0 ? `Reenviar código en ${segundos} s` : etiqueta;
        if (segundos > 0) window.setTimeout(actualizar, 1000);
    };
    actualizar();
});

document.querySelectorAll('[data-acta-ocr]').forEach((panel) => {
    const url = panel.dataset.actaOcrUrl;
    const token = panel.dataset.actaOcrToken;
    const boton = panel.querySelector('[data-acta-ocr-btn]');
    const etiqueta = panel.querySelector('[data-acta-ocr-label]');
    const contenedorCampos = document.getElementById(boton?.dataset.actaOcrPanel ?? '');
    const formulario = boton?.closest('form');

    if (!url || !token || !boton || !etiqueta || !formulario) return;

    const textoOriginal = etiqueta.textContent;
    const ocupar = () => {
        boton.disabled = true;
        etiqueta.textContent = 'Extrayendo datos…';
    };
    const liberar = () => {
        boton.disabled = false;
        etiqueta.textContent = textoOriginal;
    };

    const resaltadoOcr = ['ring-2', 'ring-amber-400', 'ring-offset-2'];

    const resaltar = (input) => {
        input.classList.add(...resaltadoOcr);
        window.setTimeout(() => input.classList.remove(...resaltadoOcr), 6000);
    };

    const establecer = (campoId, clave, valor) => {
        const sufijo = clave ? `[${clave}]` : '';
        const input = formulario.querySelector(`input[name="respuestas[${campoId}]${sufijo}"]`);

        if (!input) return null;

        input.value = valor ?? '';
        resaltar(input);
        input.dispatchEvent(new Event('change', { bubbles: true }));

        return input;
    };

    boton.addEventListener('click', async () => {
        ocupar();

        try {
            const respuesta = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
            });
            const datos = await respuesta.json().catch(() => ({}));

            if (!respuesta.ok) {
                Swal.fire({
                    icon: 'error',
                    title: 'No fue posible extraer los datos',
                    text: datos.message || 'Intenta de nuevo más tarde o captura los datos manualmente.',
                    confirmButtonColor: '#7f1d3f',
                });
                return;
            }

            if (!datos.es_acta_nacimiento) {
                Swal.fire({
                    icon: 'warning',
                    title: 'No parece un acta de nacimiento',
                    text: datos.motivo || 'Revisa el documento adjunto por el ciudadano y captura los datos manualmente.',
                    confirmButtonColor: '#7f1d3f',
                });
                return;
            }

            let rellenados = 0;
            let primerRellenado = null;
            Object.entries(datos.datos || {}).forEach(([campoId, valor]) => {
                if (valor !== null && typeof valor === 'object') {
                    Object.entries(valor).forEach(([clave, subvalor]) => {
                        const control = establecer(campoId, clave, subvalor);
                        if (control) {
                            rellenados++;
                            primerRellenado ??= control;
                        }
                    });
                } else {
                    const control = establecer(campoId, '', valor);
                    if (control) {
                        rellenados++;
                        primerRellenado ??= control;
                    }
                }
            });

            if (rellenados === 0) {
                Swal.fire({
                    icon: 'info',
                    title: 'Sin datos para prellenar',
                    text: 'No se detectaron datos capturables en el acta. Captúralos manualmente.',
                    confirmButtonColor: '#7f1d3f',
                });
                return;
            }

            primerRellenado?.scrollIntoView({ behavior: 'smooth', block: 'center' });

            Swal.fire({
                icon: 'success',
                title: 'Datos prellenados',
                text: `Se extrajeron ${rellenados} entradas de la captura (resaltadas en amarillo). Verifica cada campo contra el acta antes de guardar.`,
                confirmButtonColor: '#7f1d3f',
            });
        } catch {
            Swal.fire({
                icon: 'error',
                title: 'No fue posible extraer los datos',
                text: 'Ocurrió un problema de conexión. Intenta de nuevo o captura los datos manualmente.',
                confirmButtonColor: '#7f1d3f',
            });
        } finally {
            liberar();
        }
    });
});
