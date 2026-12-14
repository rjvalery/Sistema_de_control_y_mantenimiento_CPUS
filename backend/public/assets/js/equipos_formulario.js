let fotoOptimBlob = null;
let archivoOriginalSeleccionado = null;
let optimizacionPromesa = null;
let previewObjectUrl = null;
let busquedaAbortController = null;
let registrosSesion = 0;
let enfocarPlacaAlCerrarModal = false;

const MAX_BYTES_SUBIDA = 1.5 * 1024 * 1024; // 1.5 MB para respetar holgadamente upload_max_filesize=2M

const AUX_INTERVENCION_NAMES = [
    'aux_disco_cap',
    'aux_disco_cond',
    'aux_ram_cap',
    'aux_ram_cond',
    'aux_pila_cond'
];

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[&<>"']/g, function (m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });
}

function obtenerTimestampActual() {
    const d = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}

function obtenerValorRadio(name) {
    const checked = document.querySelector(`input[type="radio"][name="${name}"]:checked`);
    return checked ? checked.value : '';
}

function seleccionarRadio(name, valor) {
    const radios = document.querySelectorAll(`input[type="radio"][name="${name}"]`);
    radios.forEach(r => {
        r.checked = Boolean(valor && r.value === valor);
    });
    limpiarErrorGrupo(name);
}

function mostrarModal(icono, titulo, mensaje, esExito = false) {
    const modalEl = document.getElementById('modalEmergente');
    const elIcono = document.getElementById('modalIcono');
    const elTitulo = document.getElementById('modalTitulo');
    const elMensaje = document.getElementById('modalMensaje');
    const accionesExito = document.getElementById('modalAccionesExito');
    const accionesError = document.getElementById('modalAccionesError');

    if (elIcono) elIcono.innerHTML = icono;
    if (elTitulo) elTitulo.innerText = titulo;
    if (elMensaje) elMensaje.innerText = mensaje;

    if (accionesExito && accionesError) {
        accionesExito.classList.toggle('d-none', !esExito);
        accionesError.classList.toggle('d-none', esExito);
    }

    enfocarPlacaAlCerrarModal = Boolean(esExito);

    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function ocultarResumenErrores() {
    const cont = document.getElementById('erroresValidacionContainer');
    const lista = document.getElementById('listaErroresValidacion');
    if (cont) cont.classList.add('d-none');
    if (lista) lista.innerHTML = '';
}

function limpiarErrorGrupo(nombreGrupo) {
    if (!nombreGrupo) return;
    const grupo = document.querySelector(`[data-error-group="${nombreGrupo}"]`);
    if (!grupo) return;
    grupo.classList.remove('grupo-invalido');
    const siguiente = grupo.nextElementSibling;
    if (siguiente && siguiente.classList.contains('js-error-validacion')) {
        siguiente.remove();
    }
}

function limpiarErrorCampo(campo) {
    if (!campo) return;

    if (campo.name) {
        limpiarErrorGrupo(campo.name);
        if (AUX_INTERVENCION_NAMES.includes(campo.name)) {
            limpiarErrorGrupo('origen_pieza');
            limpiarErrorGrupo('que_va_intervenir');
        }
    }
    if (campo.id && campo.id.startsWith('chk_pieza_')) {
        limpiarErrorGrupo('que_va_intervenir');
        limpiarErrorGrupo('origen_pieza');
    }

    campo.classList.remove('is-invalid');
    const contenedor = campo.closest('.input-group') ? campo.closest('.input-group').parentElement : campo.parentElement;
    if (contenedor) {
        contenedor.querySelectorAll('.js-error-validacion').forEach(el => el.remove());
    }
}

function limpiarErrorEvidencia() {
    const zona = document.getElementById('zona_evidencia_drop');
    const err = document.getElementById('evidencia_error');
    if (zona) zona.classList.remove('border-danger');
    if (err) {
        err.textContent = '';
        err.classList.add('d-none');
    }
}

function mostrarErrorEvidencia(mensaje) {
    const zona = document.getElementById('zona_evidencia_drop');
    const err = document.getElementById('evidencia_error');
    if (zona) zona.classList.add('border-danger');
    if (err) {
        err.innerHTML = `<i class="fa-solid fa-circle-exclamation me-1"></i>${escapeHtml(mensaje)}`;
        err.classList.remove('d-none');
    }
}

function limpiarErroresValidacion() {
    const form = document.getElementById('formGarantias');
    if (form) {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.grupo-invalido').forEach(el => el.classList.remove('grupo-invalido'));
        form.querySelectorAll('.js-error-validacion').forEach(el => el.remove());
    }
    limpiarErrorEvidencia();
    ocultarResumenErrores();
}

function mostrarErroresValidacion(errorsObj, mensajeGeneral) {
    limpiarErroresValidacion();

    const cont = document.getElementById('erroresValidacionContainer');
    const lista = document.getElementById('listaErroresValidacion');
    const form = document.getElementById('formGarantias');
    let primerElementoInvalido = null;

    const entradas = (errorsObj && typeof errorsObj === 'object') ? Object.entries(errorsObj) : [];

    if (entradas.length > 0 && lista) {
        entradas.forEach(([campoNombre, mensajes]) => {
            const listaMsgs = Array.isArray(mensajes) ? mensajes : [String(mensajes)];
            listaMsgs.forEach(msg => {
                const li = document.createElement('li');
                li.textContent = msg;
                lista.appendChild(li);
            });

            if (['evidencia', 'foto_equipo', 'foto', 'foto_ruta'].includes(campoNombre)) {
                mostrarErrorEvidencia(listaMsgs[0]);
                if (!primerElementoInvalido) {
                    primerElementoInvalido = document.getElementById('zona_evidencia_drop');
                }
                return;
            }

            const nombreNormalizado = campoNombre === 'placa' ? 'placa_id' : campoNombre;
            const grupo = form ? form.querySelector(`[data-error-group="${nombreNormalizado}"]`) : null;

            if (grupo) {
                grupo.classList.add('grupo-invalido');
                const feedback = document.createElement('div');
                feedback.className = 'invalid-feedback d-block js-error-validacion mt-1';
                feedback.textContent = listaMsgs[0];
                grupo.insertAdjacentElement('afterend', feedback);
                if (!primerElementoInvalido) {
                    primerElementoInvalido = grupo;
                }
                return;
            }

            const input = form ? (form.querySelector(`[name="${nombreNormalizado}"]`) || document.getElementById(nombreNormalizado)) : null;

            if (input && input.type !== 'hidden' && input.type !== 'radio') {
                input.classList.add('is-invalid');
                const feedback = document.createElement('div');
                feedback.className = 'invalid-feedback d-block js-error-validacion';
                feedback.textContent = listaMsgs[0];

                const inputGroup = input.closest('.input-group');
                if (inputGroup) {
                    inputGroup.insertAdjacentElement('afterend', feedback);
                } else {
                    input.insertAdjacentElement('afterend', feedback);
                }

                if (!primerElementoInvalido) {
                    primerElementoInvalido = input;
                }
            }
        });
    } else if (lista) {
        const li = document.createElement('li');
        li.textContent = mensajeGeneral || 'Verifica los campos marcados e intenta nuevamente.';
        lista.appendChild(li);
    }

    if (cont) cont.classList.remove('d-none');

    const objetivoScroll = primerElementoInvalido || cont;
    if (objetivoScroll && typeof objetivoScroll.scrollIntoView === 'function') {
        objetivoScroll.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    if (primerElementoInvalido && typeof primerElementoInvalido.focus === 'function' && primerElementoInvalido.tabIndex >= 0) {
        primerElementoInvalido.focus({ preventScroll: true });
    }
}

function configurarSubpanelPieza(subpanelId, activo) {
    const panel = document.getElementById(subpanelId);
    if (!panel) return;
    panel.classList.toggle('d-none', !activo);
    panel.querySelectorAll('input[type="radio"]').forEach(radio => {
        radio.disabled = !activo;
        if (!activo) {
            radio.checked = false;
        }
    });
}

function actualizarSubpanelesIntervencion() {
    const chkDisco = document.getElementById('chk_pieza_disco');
    const chkRam   = document.getElementById('chk_pieza_ram');
    const chkPila  = document.getElementById('chk_pieza_pila');

    configurarSubpanelPieza('subpanel_disco', Boolean(chkDisco && chkDisco.checked));
    configurarSubpanelPieza('subpanel_ram',   Boolean(chkRam && chkRam.checked));
    configurarSubpanelPieza('subpanel_pila',  Boolean(chkPila && chkPila.checked));

    limpiarErrorGrupo('que_va_intervenir');
    limpiarErrorGrupo('origen_pieza');
    serializarIntervencion();
}

function serializarIntervencion() {
    const hiddenPiezas = document.getElementById('que_va_intervenir');
    const hiddenOrigen = document.getElementById('origen_pieza');
    const resumenBox   = document.getElementById('resumen_intervencion_live');
    const txtPiezas    = document.getElementById('txt_resumen_piezas');
    const badgeOrigen  = document.getElementById('badge_resumen_origen');

    const chkDisco = document.getElementById('chk_pieza_disco');
    const chkRam   = document.getElementById('chk_pieza_ram');
    const chkPila  = document.getElementById('chk_pieza_pila');

    const partes = [];
    const condiciones = new Set();

    if (chkDisco && chkDisco.checked) {
        const cap = obtenerValorRadio('aux_disco_cap');
        const cond = obtenerValorRadio('aux_disco_cond');
        if (cond) condiciones.add(cond);
        const detalle = [cap, cond].filter(Boolean).join(' - ');
        partes.push(detalle ? `Disco (${detalle})` : 'Disco');
    }

    if (chkRam && chkRam.checked) {
        const cap = obtenerValorRadio('aux_ram_cap');
        const cond = obtenerValorRadio('aux_ram_cond');
        if (cond) condiciones.add(cond);
        const detalle = [cap, cond].filter(Boolean).join(' - ');
        partes.push(detalle ? `RAM (${detalle})` : 'RAM');
    }

    if (chkPila && chkPila.checked) {
        const cond = obtenerValorRadio('aux_pila_cond');
        if (cond) condiciones.add(cond);
        partes.push(cond ? `Pila de BIOS (${cond})` : 'Pila de BIOS');
    }

    const valorPiezas = partes.join(';');
    let valorOrigen = '';
    if (condiciones.size === 1) {
        valorOrigen = Array.from(condiciones)[0];
    } else if (condiciones.size > 1) {
        valorOrigen = 'Mixto';
    }

    if (hiddenPiezas) hiddenPiezas.value = valorPiezas;
    if (hiddenOrigen) hiddenOrigen.value = valorOrigen;

    if (resumenBox && txtPiezas && badgeOrigen) {
        if (partes.length > 0) {
            resumenBox.classList.remove('d-none');
            txtPiezas.textContent = partes.join(' · ');
            if (valorOrigen) {
                badgeOrigen.textContent = `Condición: ${valorOrigen}`;
                badgeOrigen.className = 'badge bg-success-subtle text-success border border-success-subtle';
            } else {
                badgeOrigen.textContent = 'Falta condición (Nueva / Reacondicionada)';
                badgeOrigen.className = 'badge bg-warning-subtle text-dark border border-warning-subtle';
            }
        } else {
            resumenBox.classList.add('d-none');
            txtPiezas.textContent = '';
            badgeOrigen.textContent = '';
        }
    }
}

function limpiarSeccionIntervencion() {
    ['chk_pieza_disco', 'chk_pieza_ram', 'chk_pieza_pila'].forEach(id => {
        const chk = document.getElementById(id);
        if (chk) chk.checked = false;
    });
    configurarSubpanelPieza('subpanel_disco', false);
    configurarSubpanelPieza('subpanel_ram', false);
    configurarSubpanelPieza('subpanel_pila', false);

    const hiddenPiezas = document.getElementById('que_va_intervenir');
    const hiddenOrigen = document.getElementById('origen_pieza');
    if (hiddenPiezas) {
        hiddenPiezas.value = '';
        hiddenPiezas.disabled = true;
    }
    if (hiddenOrigen) {
        hiddenOrigen.value = '';
        hiddenOrigen.disabled = true;
    }

    const resumenBox = document.getElementById('resumen_intervencion_live');
    if (resumenBox) resumenBox.classList.add('d-none');
    limpiarErrorGrupo('que_va_intervenir');
    limpiarErrorGrupo('origen_pieza');
}

function configurarPanelTextarea(sectionId, textareaId, visible) {
    const sec = document.getElementById(sectionId);
    const ta  = document.getElementById(textareaId);
    if (sec) sec.classList.toggle('d-none', !visible);
    if (ta) {
        ta.disabled = !visible;
        if (!visible) {
            ta.value = '';
            limpiarErrorCampo(ta);
        }
    }
}

function configurarPanelBaja(visible) {
    const sec = document.getElementById('seccion_baja');
    if (sec) sec.classList.toggle('d-none', !visible);
    document.querySelectorAll('input[type="radio"][name="motivo_baja"]').forEach(r => {
        r.disabled = !visible;
        if (!visible) r.checked = false;
    });
    if (!visible) limpiarErrorGrupo('motivo_baja');
}

function actualizarVisibilidadBloqueTecnico() {
    const bloque = document.getElementById('bloque_detalle_tecnico');
    if (!bloque) return;

    const secciones = ['seccion_garantia', 'seccion_intervencion', 'seccion_novedad', 'seccion_baja', 'seccion_it'];
    const hayActiva = secciones.some(id => {
        const el = document.getElementById(id);
        return el && !el.classList.contains('d-none');
    });

    bloque.classList.toggle('d-none', !hayActiva);
}

function actualizarEstadoEvidencia() {
    const tipoGestion = obtenerValorRadio('tipo_gestion');
    const estadoAct   = obtenerValorRadio('estado_actual');
    const secFoto     = document.getElementById('seccion_evidencia_foto');
    const fotoPrincipal = document.getElementById('foto_equipo');
    const fotoAsterisco = document.getElementById('foto_asterisco');
    const badgeEvidencia = document.getElementById('badge_evidencia_estado');
    const uploadLabel   = document.getElementById('upload-label');

    const esGarantia = estadoAct === 'Garantia';
    const esBaja     = tipoGestion === 'Baja';

    if (fotoPrincipal) fotoPrincipal.required = false;

    if (esGarantia) {
        if (secFoto) secFoto.classList.add('d-none');
        limpiarErrorEvidencia();
        return;
    }

    if (secFoto) secFoto.classList.remove('d-none');

    if (esBaja) {
        if (fotoAsterisco) {
            fotoAsterisco.className = 'badge bg-secondary-subtle text-secondary fw-normal ms-1';
            fotoAsterisco.textContent = '(Opcional)';
        }
        if (badgeEvidencia) {
            badgeEvidencia.className = 'badge bg-secondary-subtle text-secondary fw-normal';
            badgeEvidencia.textContent = 'Opcional';
        }
        if (uploadLabel && !fotoOptimBlob) {
            uploadLabel.textContent = 'Para equipos en baja la fotografía es opcional.';
        }
        limpiarErrorEvidencia();
    } else {
        if (fotoAsterisco) {
            fotoAsterisco.className = 'text-danger';
            fotoAsterisco.textContent = '*';
        }
        if (badgeEvidencia) {
            badgeEvidencia.className = 'badge bg-light text-secondary fw-normal';
            badgeEvidencia.textContent = 'Obligatoria';
        }
        if (uploadLabel && !fotoOptimBlob) {
            uploadLabel.textContent = 'Toca para capturar o subir foto';
        }
    }
}

function evaluarEstado(estado, esCambioUsuario = true) {
    const esGarantia = estado === 'Garantia';

    configurarPanelTextarea('seccion_garantia', 'solucion_garantias', esGarantia);
    limpiarErrorGrupo('estado_actual');

    if (esGarantia) {
        if (esCambioUsuario) {
            seleccionarRadio('ubicacion_destino', 'Sala Garantias');
        }
        limpiarPrevisualizacion();
    }

    actualizarVisibilidadBloqueTecnico();
    actualizarEstadoEvidencia();
}

function evaluarGestion(esCambioUsuario = true) {
    const valor = obtenerValorRadio('tipo_gestion');
    limpiarErrorGrupo('tipo_gestion');

    // Intervención
    const secIntervencion = document.getElementById('seccion_intervencion');
    const esIntervencion = valor === 'Intervencion';
    if (secIntervencion) secIntervencion.classList.toggle('d-none', !esIntervencion);

    if (esIntervencion) {
        const hiddenPiezas = document.getElementById('que_va_intervenir');
        const hiddenOrigen = document.getElementById('origen_pieza');
        if (hiddenPiezas) hiddenPiezas.disabled = false;
        if (hiddenOrigen) hiddenOrigen.disabled = false;
        actualizarSubpanelesIntervencion();
    } else {
        limpiarSeccionIntervencion();
    }

    // Novedad, Baja, IT
    configurarPanelTextarea('seccion_novedad', 'descripcion_novedad', valor === 'Novedad');
    configurarPanelBaja(valor === 'Baja');
    configurarPanelTextarea('seccion_it', 'novedad_it', valor === 'IT');

    // Autosugerencias editables para Baja
    if (esCambioUsuario && valor === 'Baja') {
        seleccionarRadio('estado_actual', 'Baja');
        evaluarEstado('Baja', false);
        seleccionarRadio('ubicacion_destino', 'Sala Bajas');
    }

    actualizarVisibilidadBloqueTecnico();
    actualizarEstadoEvidencia();
}

function manejarSeleccionFoto(input) {
    if (!input || !input.files || !input.files[0]) return;
    const file = input.files[0];
    const principal = document.getElementById('foto_equipo');

    limpiarErrorEvidencia();
    archivoOriginalSeleccionado = file;

    if (principal && input !== principal) {
        principal.required = false;
        try {
            if (window.DataTransfer) {
                const dt = new DataTransfer();
                dt.items.add(file);
                principal.files = dt.files;
            }
        } catch (e) {}
    }

    optimizarImagen(file);
}

function canvasABlobCompresion(canvas, calidad) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => {
            resolve(blob && blob.size > 0 ? blob : null);
        }, 'image/jpeg', calidad);
    });
}

async function comprimirCanvasBajoLimite(canvas) {
    const calidades = [0.72, 0.58, 0.45, 0.35];
    let ultimoBlob = null;
    for (const cal of calidades) {
        const b = await canvasABlobCompresion(canvas, cal);
        if (b) {
            ultimoBlob = b;
            if (b.size <= MAX_BYTES_SUBIDA) {
                return b;
            }
        }
    }
    return ultimoBlob;
}

function optimizarConElementoImage(file, maxDim) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        const tempUrl = URL.createObjectURL(file);

        img.onload = async () => {
            try {
                let width = img.naturalWidth || img.width;
                let height = img.naturalHeight || img.height;
                if (!width || !height) {
                    URL.revokeObjectURL(tempUrl);
                    reject(new Error('Dimensiones de imagen inválidas'));
                    return;
                }
                if (width > maxDim || height > maxDim) {
                    const ratio = Math.min(maxDim / width, maxDim / height);
                    width = Math.max(1, Math.round(width * ratio));
                    height = Math.max(1, Math.round(height * ratio));
                }

                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);
                URL.revokeObjectURL(tempUrl);

                const blob = await comprimirCanvasBajoLimite(canvas);
                if (blob && blob.size > 0) resolve(blob);
                else reject(new Error('toBlob vacío'));
            } catch (err) {
                URL.revokeObjectURL(tempUrl);
                reject(err);
            }
        };

        img.onerror = (err) => {
            URL.revokeObjectURL(tempUrl);
            reject(err);
        };

        img.src = tempUrl;
    });
}

function optimizarImagen(file) {
    const previewContainer = document.getElementById('preview-container');
    const preview = document.getElementById('preview');
    const uploadLabel = document.getElementById('upload-label');

    if (!file) {
        fotoOptimBlob = null;
        archivoOriginalSeleccionado = null;
        optimizacionPromesa = null;
        return;
    }

    if (previewObjectUrl) {
        URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = null;
    }

    previewObjectUrl = URL.createObjectURL(file);
    if (preview) preview.src = previewObjectUrl;
    if (previewContainer) previewContainer.classList.remove('d-none');
    if (uploadLabel) uploadLabel.innerHTML = '<span class="spinner-border spinner-border-sm text-primary me-1"></span> Optimizando imagen...';

    optimizacionPromesa = (async () => {
        const maxDim = 1000;
        let blobFinal = null;

        try {
            if ('createImageBitmap' in window) {
                try {
                    const bitmap = await createImageBitmap(file);
                    let w = bitmap.width;
                    let h = bitmap.height;
                    if (w > maxDim || h > maxDim) {
                        const ratio = Math.min(maxDim / w, maxDim / h);
                        w = Math.max(1, Math.round(w * ratio));
                        h = Math.max(1, Math.round(h * ratio));
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(bitmap, 0, 0, w, h);
                    bitmap.close();
                    blobFinal = await comprimirCanvasBajoLimite(canvas);
                } catch (e) {
                    blobFinal = null;
                }
            }

            if (!blobFinal || blobFinal.size === 0) {
                try {
                    blobFinal = await optimizarConElementoImage(file, maxDim);
                } catch (e) {
                    blobFinal = null;
                }
            }

            if (blobFinal && blobFinal.size > 0) {
                fotoOptimBlob = blobFinal;
                if (uploadLabel) {
                    uploadLabel.innerHTML = `<i class="fa-solid fa-circle-check text-success me-1"></i> Foto lista (${(blobFinal.size / 1024).toFixed(0)} KB)`;
                }
            } else {
                fotoOptimBlob = file;
                if (uploadLabel) {
                    uploadLabel.innerHTML = `<i class="fa-solid fa-circle-check text-success me-1"></i> Foto cargada (${(file.size / 1024).toFixed(0)} KB).`;
                }
            }
        } catch (err) {
            fotoOptimBlob = file;
            if (uploadLabel) {
                uploadLabel.innerHTML = '<i class="fa-solid fa-circle-check text-success me-1"></i> Foto cargada (original).';
            }
        }

        return fotoOptimBlob;
    })();
}

function limpiarPrevisualizacion() {
    fotoOptimBlob = null;
    archivoOriginalSeleccionado = null;
    optimizacionPromesa = null;

    if (previewObjectUrl) {
        URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = null;
    }

    const cam = document.getElementById('foto_camara_diagnostico');
    const gal = document.getElementById('foto_galeria_diagnostico');
    const res = document.getElementById('foto_respaldo_diagnostico');
    const pri = document.getElementById('foto_equipo');
    const prv = document.getElementById('preview');
    const con = document.getElementById('preview-container');

    if (cam) cam.value = '';
    if (gal) gal.value = '';
    if (res) res.value = '';
    if (pri) {
        pri.value = '';
        pri.required = false;
    }
    if (prv) prv.src = '#';
    if (con) con.classList.add('d-none');

    actualizarEstadoEvidencia();
}

function reiniciarFormularioOperativo(limpiarTodo = false) {
    const form = document.getElementById('formGarantias');
    if (!form) return;

    const analistaEl = document.getElementById('nombre_analista');
    const analistaPrevio = analistaEl ? analistaEl.value : '';

    const inputTraslado = document.getElementById('num_traslado');
    const trasladoPrevio = (!limpiarTodo && inputTraslado) ? inputTraslado.value.trim() : '';

    form.reset();

    if (analistaEl) {
        if (analistaEl.tagName === 'INPUT' && analistaEl.type === 'hidden') {
            analistaEl.value = analistaPrevio;
        } else if (analistaEl.tagName === 'SELECT' && !limpiarTodo) {
            analistaEl.value = analistaPrevio;
        }
    }

    if (inputTraslado) {
        inputTraslado.value = limpiarTodo ? '' : trasladoPrevio;
        inputTraslado.dataset.manual = 'false';
        inputTraslado.dataset.autofilled = 'false';
        inputTraslado.classList.remove('is-valid');
    }

    const tsEl = document.getElementById('timestamp_registro');
    if (tsEl) tsEl.value = obtenerTimestampActual();

    const serialEl = document.getElementById('serial');
    if (serialEl) serialEl.value = '';

    const feedbackDiv = document.getElementById('inventario_feedback');
    if (feedbackDiv) feedbackDiv.innerHTML = '';

    limpiarErroresValidacion();
    limpiarPrevisualizacion();
    limpiarSeccionIntervencion();
    evaluarGestion(false);
    evaluarEstado('', false);

    if (limpiarTodo) {
        const placaInput = document.getElementById('placa_id');
        if (placaInput) placaInput.focus();
    }
}

function validarFormularioCliente() {
    const errores = {};
    const agregar = (campo, msg) => {
        if (!errores[campo]) errores[campo] = [];
        errores[campo].push(msg);
    };

    const analista = document.getElementById('nombre_analista');
    const traslado = document.getElementById('num_traslado');
    const placa = document.getElementById('placa_id');

    if (!analista || !analista.value.trim()) agregar('nombre_analista', 'Debes indicar el nombre del analista.');
    if (!traslado || !traslado.value.trim()) agregar('num_traslado', 'Debes ingresar el número de traslado.');
    if (!placa || placa.value.trim().length < 2) agregar('placa_id', 'Ingresa la Placa ID o Serial del equipo (mínimo 2 caracteres).');

    const tipoGestion    = obtenerValorRadio('tipo_gestion');
    const energiza       = obtenerValorRadio('energiza');
    const daVideo        = obtenerValorRadio('da_video');
    const estadoLimpieza = obtenerValorRadio('estado_limpieza');
    const requierePasta  = obtenerValorRadio('requiere_pasta_termica');
    const estadoAct      = obtenerValorRadio('estado_actual');
    const destino        = obtenerValorRadio('ubicacion_destino');

    if (!tipoGestion)    agregar('tipo_gestion', 'Selecciona el tipo de gestión.');
    if (!energiza)       agregar('energiza', 'Indica si el equipo energiza.');
    if (!daVideo)        agregar('da_video', 'Indica si el equipo da video.');
    if (!estadoLimpieza) agregar('estado_limpieza', 'Indica el estado de limpieza interna (Limpia o Sucia).');
    if (!requierePasta)  agregar('requiere_pasta_termica', 'Indica si requiere cambio de pasta térmica.');
    if (!estadoAct)      agregar('estado_actual', 'Selecciona el estado actual del equipo.');
    if (!destino)        agregar('ubicacion_destino', 'Selecciona la ubicación destino.');

    if (tipoGestion === 'Intervencion') {
        serializarIntervencion();
        const chkDisco = document.getElementById('chk_pieza_disco');
        const chkRam   = document.getElementById('chk_pieza_ram');
        const chkPila  = document.getElementById('chk_pieza_pila');
        const piezasMarcadas = [];
        if (chkDisco && chkDisco.checked) piezasMarcadas.push({ nombre: 'Disco', cond: obtenerValorRadio('aux_disco_cond') });
        if (chkRam && chkRam.checked)     piezasMarcadas.push({ nombre: 'Memoria RAM', cond: obtenerValorRadio('aux_ram_cond') });
        if (chkPila && chkPila.checked)   piezasMarcadas.push({ nombre: 'Pila de BIOS', cond: obtenerValorRadio('aux_pila_cond') });

        if (piezasMarcadas.length === 0) {
            agregar('que_va_intervenir', 'Selecciona al menos una pieza a intervenir (Disco, Memoria RAM o Pila de BIOS).');
        } else {
            const faltantes = piezasMarcadas.filter(p => !p.cond).map(p => p.nombre);
            if (faltantes.length > 0) {
                agregar('origen_pieza', `Selecciona la condición (Nueva o Reacondicionada) para: ${faltantes.join(', ')}.`);
            }
        }
    } else if (tipoGestion === 'Novedad') {
        const desc = document.getElementById('descripcion_novedad');
        if (!desc || !desc.value.trim()) agregar('descripcion_novedad', 'Debes describir la novedad del equipo.');
    } else if (tipoGestion === 'Baja') {
        if (!obtenerValorRadio('motivo_baja')) agregar('motivo_baja', 'Debes seleccionar el motivo de baja del equipo.');
    } else if (tipoGestion === 'IT') {
        const novIt = document.getElementById('novedad_it');
        if (!novIt || !novIt.value.trim()) agregar('novedad_it', 'Debes escribir el detalle de la gestión IT.');
    }

    const esGarantia = estadoAct === 'Garantia';
    const requiereFoto = !esGarantia && tipoGestion !== 'Baja';
    const principal = document.getElementById('foto_equipo');
    const camara = document.getElementById('foto_camara_diagnostico');
    const tieneFoto = Boolean(
        fotoOptimBlob ||
        archivoOriginalSeleccionado ||
        (principal && principal.files && principal.files.length > 0) ||
        (camara && camara.files && camara.files.length > 0)
    );

    if (requiereFoto && !tieneFoto) {
        agregar('evidencia', 'Debes capturar o seleccionar una fotografía como evidencia antes de guardar.');
    }

    return errores;
}

async function enviarFormulario() {
    const form = document.getElementById('formGarantias');
    if (!form) return;

    limpiarErroresValidacion();

    const erroresCliente = validarFormularioCliente();
    if (Object.keys(erroresCliente).length > 0) {
        mostrarErroresValidacion(erroresCliente);
        return;
    }

    const btnSubmit = document.getElementById('btnGuardar');
    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Guardando...';
    }

    if (optimizacionPromesa) {
        try { await optimizacionPromesa; } catch (e) {}
    }

    const tsEl = document.getElementById('timestamp_registro');
    if (tsEl && !tsEl.value) {
        tsEl.value = obtenerTimestampActual();
    }

    const placaInputEl = document.getElementById('placa_id');
    const placaVal = (placaInputEl && placaInputEl.value) ? placaInputEl.value.trim() : '';
    const inputSerialEl = document.getElementById('serial');
    const serialVal = (inputSerialEl && inputSerialEl.value) ? inputSerialEl.value.trim() : '';
    const esGarantia = obtenerValorRadio('estado_actual') === 'Garantia';

    const construirFormData = () => {
        const formData = new FormData(form);
        formData.set('placa', placaVal);
        formData.set('placa_id', placaVal);
        if (serialVal) {
            formData.set('serial', serialVal);
        }

        // Limpiar controles auxiliares de sub-paneles de intervención
        AUX_INTERVENCION_NAMES.forEach(aux => formData.delete(aux));

        if (esGarantia) {
            formData.delete('evidencia');
            formData.delete('foto');
            formData.delete('foto_equipo');
        } else {
            const principalEl = document.getElementById('foto_equipo');
            const camaraEl = document.getElementById('foto_camara_diagnostico');
            const archivoFinal = (fotoOptimBlob && fotoOptimBlob.size > 0)
                ? fotoOptimBlob
                : (archivoOriginalSeleccionado ||
                   (principalEl && principalEl.files && principalEl.files[0]) ||
                   (camaraEl && camaraEl.files && camaraEl.files[0]) ||
                   null);

            if (archivoFinal) {
                const nombreArchivo = (archivoFinal instanceof File && archivoFinal.name && fotoOptimBlob !== archivoFinal)
                    ? archivoFinal.name
                    : 'foto_diagnostico.jpg';
                formData.set('evidencia', archivoFinal, nombreArchivo);
                formData.delete('foto');
                formData.delete('foto_equipo');
            }
        }

        return formData;
    };

    try {
        const { response, data } = await window.CsrfHelper.postConReintentoCsrf(
            window.AppUrls.guardarEquipo,
            construirFormData,
            {
                form: form,
                refreshUrl: window.AppUrls.refreshCsrf,
                onReintento: () => {
                    if (btnSubmit) {
                        btnSubmit.innerHTML = '<i class="fa-solid fa-rotate fa-spin me-2"></i>Sincronizando sesión...';
                    }
                }
            }
        );

        if (response.ok && data && (data.status === 'success' || (data.message && !data.error))) {
            registrosSesion += 1;
            const contadorEl = document.getElementById('contadorSesion');
            if (contadorEl) contadorEl.textContent = String(registrosSesion);

            const placaGuardada = data.placa_id ? ` (Placa: ${data.placa_id})` : '';
            mostrarModal(
                '<i class="fa-solid fa-circle-check text-success"></i>',
                '¡Guardado con éxito!',
                `${data.message || 'Diagnóstico guardado correctamente'}${placaGuardada}`,
                true
            );

            reiniciarFormularioOperativo(false);
            return;
        }

        if (response.status === 422) {
            mostrarErroresValidacion(data && data.errors ? data.errors : null, data && data.message ? data.message : null);
            return;
        }

        mostrarModal(
            '<i class="fa-solid fa-circle-xmark text-danger"></i>',
            'Error al guardar',
            (data && (data.error || data.message)) || `El servidor respondió con código ${response.status}.`,
            false
        );
    } catch (err) {
        mostrarModal(
            '<i class="fa-solid fa-triangle-exclamation text-warning"></i>',
            'Aviso del sistema',
            (err && err.message) ? err.message : 'No se pudo conectar con el servidor.',
            false
        );
    } finally {
        if (btnSubmit) {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<i class="fa-solid fa-floppy-disk me-2"></i>Guardar Registro de Diagnóstico';
        }
    }
}

async function consultarInventarioPorPlaca(val) {
    const spinnerPlaca = document.getElementById('spinner_placa');
    const feedbackDiv = document.getElementById('inventario_feedback');
    const inputTraslado = document.getElementById('num_traslado');
    const inputSerial = document.getElementById('serial');

    if (busquedaAbortController) {
        busquedaAbortController.abort();
    }
    busquedaAbortController = new AbortController();

    if (spinnerPlaca) spinnerPlaca.classList.remove('d-none');

    try {
        const resHttp = await fetch(
            window.AppUrls.buscarEquipo + '?query=' + encodeURIComponent(val) + '&modulo=diagnostico',
            { signal: busquedaAbortController.signal, headers: { 'Accept': 'application/json' } }
        );

        if (!resHttp.ok) {
            throw new Error(`HTTP ${resHttp.status}`);
        }

        const res = await resHttp.json();
        if (spinnerPlaca) spinnerPlaca.classList.add('d-none');
        if (!feedbackDiv) return;

        if (res.encontrado && res.equipo) {
            const eq = res.equipo;
            if (inputTraslado && inputTraslado.dataset.manual !== 'true' && eq.num_traslado) {
                inputTraslado.value = eq.num_traslado;
                inputTraslado.dataset.autofilled = 'true';
                inputTraslado.classList.add('is-valid');
                limpiarErrorCampo(inputTraslado);
                setTimeout(() => inputTraslado.classList.remove('is-valid'), 2500);
            }

            if (inputSerial) {
                inputSerial.value = eq.serial || '';
            }

            const trasladoBadge = eq.num_traslado ? `
                <div class="mt-1 small text-primary fw-bold">
                    <i class="fa-solid fa-truck-ramp-box me-1"></i>Traslado de Inventario: <span class="badge bg-primary px-2 py-1">${escapeHtml(eq.num_traslado)}</span>
                </div>
            ` : '';

            if (eq.alerta === 'amarillo' || eq.intervenido) {
                feedbackDiv.innerHTML = `
                    <div class="alert alert-warning py-2 px-3 mb-0 small border-warning shadow-sm">
                        <div class="d-flex align-items-center mb-1">
                            <i class="fa-solid fa-triangle-exclamation text-warning me-2 fs-5"></i>
                            <strong>Equipo en Sistema — ¡YA INTERVENIDO PREVIAMENTE!</strong>
                        </div>
                        <div class="text-dark">
                            <strong>Serial:</strong> <code>${escapeHtml(eq.serial || 'N/A')}</code> |
                            <strong>Placa:</strong> <code>${escapeHtml(eq.placa_id || 'N/A')}</code> |
                            <strong>Equipo:</strong> ${escapeHtml(eq.marca || '')} ${escapeHtml(eq.modelo || '')}
                        </div>
                        ${trasladoBadge}
                        <div class="text-muted mt-1 small">
                            ${eq.mensaje ? `<strong>${escapeHtml(eq.mensaje)}</strong>` : `<i class="fa-regular fa-clock me-1"></i>Intervenido el <strong>${escapeHtml(eq.fecha_intervencion || '')}</strong> en módulo <strong>${escapeHtml(eq.modulo_intervencion || '')}</strong> por <strong>${escapeHtml(eq.analista_intervencion || 'N/A')}</strong>.`}
                        </div>
                    </div>
                `;
            } else {
                const historialMsg = eq.historial_previo
                    ? `<div class="text-info mt-1 small fw-semibold"><i class="fa-solid fa-clock-rotate-left me-1"></i>${escapeHtml(eq.historial_previo)}</div>`
                    : '';

                feedbackDiv.innerHTML = `
                    <div class="alert alert-success py-2 px-3 mb-0 small border-success shadow-sm">
                        <div class="d-flex align-items-center mb-1">
                            <i class="fa-solid fa-circle-check text-success me-2 fs-5"></i>
                            <strong>${eq.mensaje ? escapeHtml(eq.mensaje) : 'Equipo sincronizado con Inventario General'}</strong>
                        </div>
                        <div class="text-dark">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1">${escapeHtml(eq.tipo_equipo || 'CPU')}</span>
                            <strong>Serial:</strong> <code class="text-dark fw-bold">${escapeHtml(eq.serial || 'N/A')}</code> |
                            <strong>Placa:</strong> <code class="text-dark fw-bold">${escapeHtml(eq.placa_id || 'N/A')}</code>
                        </div>
                        <div class="text-muted mt-1">
                            <strong>Marca / Modelo:</strong> ${escapeHtml(eq.marca || '')} ${escapeHtml(eq.modelo || '')} |
                            <strong>Ubicación:</strong> ${escapeHtml(eq.ubicacion || 'Sede')}
                        </div>
                        ${trasladoBadge}
                        ${historialMsg}
                        <div class="text-success fw-semibold mt-1">
                            <i class="fa-solid fa-arrow-down-long me-1"></i> Se marcará como intervenido y se descontará del inventario pendiente al guardar.
                        </div>
                    </div>
                `;
            }
        } else {
            if (inputSerial) inputSerial.value = '';
            if (inputTraslado && inputTraslado.dataset.autofilled === 'true' && inputTraslado.dataset.manual !== 'true') {
                inputTraslado.value = '';
                inputTraslado.dataset.autofilled = 'false';
            }
            feedbackDiv.innerHTML = `
                <div class="alert alert-info py-2 px-3 mb-0 small border-info shadow-sm">
                    <div class="d-flex align-items-center mb-1">
                        <i class="fa-solid fa-circle-info text-info me-2 fs-5"></i>
                        <strong>Equipo no encontrado en inventario masivo previo</strong>
                    </div>
                    <div class="text-dark">
                        Se registrará como <strong>equipo nuevo</strong> con el ID/Placa: <code>${escapeHtml(val)}</code>.
                    </div>
                    <div class="text-muted mt-1 small">
                        <i class="fa-solid fa-pen-to-square me-1"></i> Completa el <strong>Número de Traslado</strong> manualmente y los datos del diagnóstico.
                    </div>
                </div>
            `;
        }
    } catch (err) {
        if (err && err.name === 'AbortError') return;
        if (spinnerPlaca) spinnerPlaca.classList.add('d-none');
        if (feedbackDiv) {
            feedbackDiv.innerHTML = `
                <div class="alert alert-warning py-2 px-3 mb-0 small border-warning">
                    <i class="fa-solid fa-wifi me-1"></i>
                    No se pudo consultar el inventario en este momento. Puedes continuar ingresando el traslado manualmente.
                </div>
            `;
        }
    }
}

document.addEventListener('DOMContentLoaded', function () {
    if (window.CsrfHelper) {
        window.CsrfHelper.iniciarHeartbeat(window.AppUrls && window.AppUrls.refreshCsrf);
    }

    evaluarGestion(false);
    evaluarEstado(obtenerValorRadio('estado_actual'), false);

    const form = document.getElementById('formGarantias');
    if (form) {
        form.addEventListener('input', (e) => limpiarErrorCampo(e.target));
        form.addEventListener('change', (e) => limpiarErrorCampo(e.target));
    }

    const modalEl = document.getElementById('modalEmergente');
    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            if (enfocarPlacaAlCerrarModal) {
                enfocarPlacaAlCerrarModal = false;
                const placaInput = document.getElementById('placa_id');
                if (placaInput) placaInput.focus();
            }
        });
    }

    const placaInput = document.getElementById('placa_id');
    const spinnerPlaca = document.getElementById('spinner_placa');
    const feedbackDiv = document.getElementById('inventario_feedback');
    const inputTraslado = document.getElementById('num_traslado');
    let debounceTimer = null;

    if (inputTraslado) {
        inputTraslado.addEventListener('input', function () {
            this.dataset.manual = this.value.trim() !== '' ? 'true' : 'false';
        });

        inputTraslado.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (placaInput && !placaInput.value.trim()) {
                    placaInput.focus();
                } else {
                    const primerGestion = document.getElementById('gestion_diagnostico');
                    if (primerGestion) primerGestion.focus();
                }
            }
        });
    }

    if (placaInput) {
        placaInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const val = this.value.trim();
                clearTimeout(debounceTimer);
                if (val.length >= 3) {
                    consultarInventarioPorPlaca(val);
                }
                if (inputTraslado && !inputTraslado.value.trim()) {
                    inputTraslado.focus();
                } else {
                    const primerGestion = document.getElementById('gestion_diagnostico');
                    if (primerGestion) primerGestion.focus();
                }
            }
        });

        placaInput.addEventListener('input', function () {
            const val = this.value.trim();
            clearTimeout(debounceTimer);

            if (val.length < 3) {
                if (busquedaAbortController) {
                    busquedaAbortController.abort();
                    busquedaAbortController = null;
                }
                if (feedbackDiv) feedbackDiv.innerHTML = '';
                if (spinnerPlaca) spinnerPlaca.classList.add('d-none');
                const inputSerial = document.getElementById('serial');
                if (inputSerial) inputSerial.value = '';
                if (inputTraslado && inputTraslado.dataset.autofilled === 'true' && inputTraslado.dataset.manual !== 'true') {
                    inputTraslado.value = '';
                    inputTraslado.dataset.autofilled = 'false';
                }
                return;
            }

            if (spinnerPlaca) spinnerPlaca.classList.remove('d-none');

            debounceTimer = setTimeout(() => {
                consultarInventarioPorPlaca(val);
            }, 350);
        });
    }
});
