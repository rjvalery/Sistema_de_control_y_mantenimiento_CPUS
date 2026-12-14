let fotoOptimBlob = null;
let archivoOriginalSeleccionado = null;
let optimizacionPromesa = null;
let previewObjectUrl = null;
let debounceTimer = null;
let enfocarPlacaAlCerrarModal = false;
const MAX_BYTES_SUBIDA_PORTATIL = 1.5 * 1024 * 1024;

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[&<>"']/g, function (m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });
}

document.addEventListener('DOMContentLoaded', () => {
    if (window.CsrfHelper && typeof window.CsrfHelper.iniciarHeartbeat === 'function') {
        window.CsrfHelper.iniciarHeartbeat(window.AppUrls.refreshCsrf);
    }

    const placaInput = document.getElementById('placa_id_equipo');
    const trasladoInput = document.getElementById('numero_traslado');
    const modalEl = document.getElementById('modalEmergente');

    if (trasladoInput) {
        trasladoInput.addEventListener('input', () => {
            trasladoInput.dataset.manual = trasladoInput.value.trim() !== '' ? 'true' : 'false';
            trasladoInput.dataset.autofilled = 'false';
        });
    }

    if (placaInput) {
        placaInput.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            const val = placaInput.value.trim();

            if (val.length < 3) {
                limpiarFeedbackInventario();
                return;
            }

            debounceTimer = setTimeout(() => {
                buscarEquipoInventario(val);
            }, 350);
        });

        // Soporte rápido para lector de código de barras (Enter)
        placaInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(debounceTimer);
                const val = placaInput.value.trim();
                if (val.length >= 2) buscarEquipoInventario(val);
                if (trasladoInput && !trasladoInput.value.trim()) {
                    trasladoInput.focus();
                }
            }
        });
    }

    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', () => {
            if (enfocarPlacaAlCerrarModal && placaInput) {
                enfocarPlacaAlCerrarModal = false;
                placaInput.focus();
            }
        });
    }

    const estadoInicial = document.querySelector('input[name="estado_actual_equipo"]:checked');
    evaluarEstadoEquipo(estadoInicial ? estadoInicial.value : '');
});

function limpiarFeedbackInventario() {
    const feedback = document.getElementById('inventario_feedback');
    const spinner = document.getElementById('spinner_placa');
    const serialInput = document.getElementById('serial');
    const trasladoInput = document.getElementById('numero_traslado');

    if (feedback) feedback.innerHTML = '';
    if (spinner) spinner.classList.add('d-none');
    if (serialInput) serialInput.value = '';

    if (trasladoInput && trasladoInput.dataset.autofilled === 'true' && trasladoInput.dataset.manual !== 'true') {
        trasladoInput.value = '';
        trasladoInput.dataset.autofilled = 'false';
    }
}

async function buscarEquipoInventario(query) {
    const spinner = document.getElementById('spinner_placa');
    const feedback = document.getElementById('inventario_feedback');
    const serialInput = document.getElementById('serial');
    const trasladoInput = document.getElementById('numero_traslado');

    if (spinner) spinner.classList.remove('d-none');

    try {
        // TrazabilidadService::evaluarAlertaPorModulo evalúa 'soplado' y 'diagnostico' (incluye portátiles)
        const url = `${window.AppUrls.buscarEquipo}?query=${encodeURIComponent(query)}&modulo=diagnostico`;
        const response = await fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        const res = await response.json();

        if (res.encontrado && res.equipo) {
            const eq = res.equipo;
            if (serialInput) serialInput.value = eq.serial || '';

            if (trasladoInput && eq.num_traslado && trasladoInput.dataset.manual !== 'true') {
                trasladoInput.value = eq.num_traslado;
                trasladoInput.dataset.autofilled = 'true';
                trasladoInput.classList.add('is-valid');
                setTimeout(() => trasladoInput.classList.remove('is-valid'), 2500);
            }

            if (feedback) {
                if (eq.intervenido) {
                    feedback.innerHTML = `
                        <div class="alert alert-warning py-2 px-3 mb-0 d-flex align-items-center gap-2 small">
                            <i class="fas fa-exclamation-triangle"></i>
                            <div><strong>Portátil ya intervenido:</strong> ${escapeHtml(eq.modelo || 'Portátil')} (Serial: ${escapeHtml(eq.serial || 'N/A')})</div>
                        </div>`;
                } else {
                    feedback.innerHTML = `
                        <div class="alert alert-success py-2 px-3 mb-0 d-flex align-items-center gap-2 small">
                            <i class="fas fa-check-circle"></i>
                            <div><strong>Portátil encontrado:</strong> ${escapeHtml(eq.modelo || 'Portátil')} • Serial: ${escapeHtml(eq.serial || 'N/A')}</div>
                        </div>`;
                }
            }
        } else {
            if (serialInput) serialInput.value = '';
            if (feedback) {
                feedback.innerHTML = `
                    <div class="alert alert-secondary py-2 px-3 mb-0 d-flex align-items-center gap-2 small">
                        <i class="fas fa-info-circle"></i>
                        <div>Equipo no registrado previamente en inventario (se guardará como nuevo).</div>
                    </div>`;
            }
        }
    } catch (error) {
        if (feedback) {
            feedback.innerHTML = `
                <div class="alert alert-light border py-2 px-3 mb-0 small text-muted">
                    <i class="fas fa-wifi me-1"></i> No se pudo consultar el inventario en este momento.
                </div>`;
        }
    } finally {
        if (spinner) spinner.classList.add('d-none');
    }
}

// ==========================================
// CONTROL DE SECCIONES CONDICIONALES
// ==========================================

function toggleBloqueCondicional(id, mostrar) {
    const el = document.getElementById(id);
    if (!el) return;

    el.classList.toggle('d-none', !mostrar);
    el.querySelectorAll('input, textarea, select, button.btn-eliminar-pieza').forEach(ctrl => {
        ctrl.disabled = !mostrar;
        if (!mostrar) {
            if (ctrl.type === 'radio' || ctrl.type === 'checkbox') {
                ctrl.checked = false;
            } else if (ctrl.type !== 'hidden' && ctrl.tagName !== 'BUTTON') {
                ctrl.value = '';
            }
        }
    });
}

function evaluarEstadoEquipo(estado) {
    ['seccion_garantia', 'seccion_diagnostico', 'seccion_repuesto', 'seccion_baja', 'seccion_reparado'].forEach(id => {
        toggleBloqueCondicional(id, false);
    });

    const ticketInput = document.getElementById('numero_ticket');
    if (ticketInput) ticketInput.required = false;

    document.querySelectorAll('input[name="motivo_baja"]').forEach(r => r.required = false);
    document.querySelectorAll('input[name="reparado_por"]').forEach(r => r.required = false);

    evaluarMotivoBaja('');

    if (['Funcional', 'Donacion', 'Donación', 'Novedad'].includes(estado)) {
        toggleBloqueCondicional('seccion_diagnostico', true);
        const lbl = document.getElementById('lbl_diagnostico_laptop');
        if (lbl) {
            lbl.innerHTML = estado === 'Novedad'
                ? 'Detalle de la novedad encontrada <span class="text-muted fw-normal">(Opcional)</span>'
                : 'Observaciones / Diagnóstico Técnico <span class="text-muted fw-normal">(Opcional)</span>';
        }
    } else if (estado === 'Pendiente repuesto') {
        toggleBloqueCondicional('seccion_diagnostico', true);
        toggleBloqueCondicional('seccion_repuesto', true);
        actualizarBotonesEliminarPieza();
    } else if (estado === 'Garantia') {
        toggleBloqueCondicional('seccion_garantia', true);
        const garHidden = document.getElementById('garantia');
        if (garHidden) garHidden.value = 'Aplica';
        if (ticketInput) ticketInput.required = true;
    } else if (estado === 'Reparado') {
        toggleBloqueCondicional('seccion_reparado', true);
        document.querySelectorAll('input[name="reparado_por"]').forEach(r => r.required = true);
    } else if (estado === 'Baja') {
        toggleBloqueCondicional('seccion_baja', true);
        document.querySelectorAll('input[name="motivo_baja"]').forEach(r => r.required = true);
    }
}

function evaluarMotivoBaja(motivo) {
    const bloque = document.getElementById('bloque_comentario_baja');
    const ta = document.getElementById('comentario_baja');
    if (!bloque || !ta) return;

    const esBajaTotal = motivo === 'Baja total';
    bloque.classList.toggle('d-none', !esBajaTotal);
    ta.disabled = !esBajaTotal;
    ta.required = esBajaTotal;
    if (!esBajaTotal) ta.value = '';
}

// ==========================================
// FILAS DINÁMICAS DE PIEZAS / FRU
// ==========================================

function agregarFilaPieza() {
    const cont = document.getElementById('contenedor_piezas');
    if (!cont) return;

    const row = document.createElement('div');
    row.className = 'row g-2 fila-pieza mb-2';
    row.innerHTML = `
        <div class="col-6">
            <input type="text" name="indique_pieza[]" class="form-control form-control-sm bg-white" placeholder="Pieza (Ej: Pantalla, Flex)">
        </div>
        <div class="col-4">
            <input type="text" name="indique_fru[]" class="form-control form-control-sm bg-white" placeholder="FRU / Part Number">
        </div>
        <div class="col-2 d-grid">
            <button type="button" onclick="eliminarFilaPieza(this)" class="btn btn-sm btn-outline-danger bg-white btn-eliminar-pieza">
                <i class="fas fa-trash"></i>
            </button>
        </div>`;
    cont.appendChild(row);
    actualizarBotonesEliminarPieza();
}

function eliminarFilaPieza(btn) {
    const fila = btn.closest('.fila-pieza');
    if (fila) fila.remove();
    actualizarBotonesEliminarPieza();
}

function actualizarBotonesEliminarPieza() {
    const filas = document.querySelectorAll('#contenedor_piezas .fila-pieza');
    document.querySelectorAll('.btn-eliminar-pieza').forEach(btn => {
        btn.disabled = filas.length <= 1;
    });
}

function resetContenedorPiezas() {
    const cont = document.getElementById('contenedor_piezas');
    if (!cont) return;
    const filas = cont.querySelectorAll('.fila-pieza');
    filas.forEach((f, idx) => {
        if (idx === 0) {
            f.querySelectorAll('input').forEach(i => i.value = '');
        } else {
            f.remove();
        }
    });
    actualizarBotonesEliminarPieza();
}

// ==========================================
// MANEJO DE EVIDENCIA FOTOGRÁFICA Y COMPRESIÓN
// ==========================================

function manejarSeleccionFotoPortatil(input) {
    if (!input || !input.files || !input.files[0]) return;
    const file = input.files[0];
    archivoOriginalSeleccionado = file;

    const fotoEquipoInput = document.getElementById('foto_equipo');
    if (fotoEquipoInput && input !== fotoEquipoInput) {
        try {
            if (window.DataTransfer) {
                const dt = new DataTransfer();
                dt.items.add(file);
                fotoEquipoInput.files = dt.files;
            }
        } catch (e) {}
    }

    optimizacionPromesa = optimizarImagenPortatil(file);
}

async function comprimirCanvasPortatil(canvas) {
    const calidades = [0.72, 0.58, 0.45, 0.35];
    let ultimoBlob = null;
    for (const cal of calidades) {
        const b = await new Promise((resolve) => canvas.toBlob((blob) => resolve(blob && blob.size > 0 ? blob : null), 'image/jpeg', cal));
        if (b) {
            ultimoBlob = b;
            if (b.size <= MAX_BYTES_SUBIDA_PORTATIL) return b;
        }
    }
    return ultimoBlob;
}

async function optimizarImagenPortatil(file) {
    const preview = document.getElementById('preview');
    const previewContainer = document.getElementById('preview-container');
    const uploadLabel = document.getElementById('upload-label');

    if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
    previewObjectUrl = URL.createObjectURL(file);

    if (preview) preview.src = previewObjectUrl;
    if (previewContainer) previewContainer.classList.remove('d-none');

    const maxDim = 1000;
    let blobFinal = null;

    try {
        if ('createImageBitmap' in window) {
            try {
                const bitmap = await createImageBitmap(file);
                let width = bitmap.width;
                let height = bitmap.height;
                if (width > maxDim || height > maxDim) {
                    const ratio = Math.min(maxDim / width, maxDim / height);
                    width = Math.max(1, Math.round(width * ratio));
                    height = Math.max(1, Math.round(height * ratio));
                }
                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                canvas.getContext('2d').drawImage(bitmap, 0, 0, width, height);
                bitmap.close();
                blobFinal = await comprimirCanvasPortatil(canvas);
            } catch (e) {
                blobFinal = null;
            }
        }

        if (!blobFinal || blobFinal.size === 0) {
            blobFinal = await new Promise((resolve) => {
                const img = new Image();
                const tmpUrl = URL.createObjectURL(file);
                img.onload = async () => {
                    try {
                        let w = img.naturalWidth || img.width;
                        let h = img.naturalHeight || img.height;
                        if (w > maxDim || h > maxDim) {
                            const ratio = Math.min(maxDim / w, maxDim / h);
                            w = Math.max(1, Math.round(w * ratio));
                            h = Math.max(1, Math.round(h * ratio));
                        }
                        const canvas = document.createElement('canvas');
                        canvas.width = w;
                        canvas.height = h;
                        canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                        URL.revokeObjectURL(tmpUrl);
                        resolve(await comprimirCanvasPortatil(canvas));
                    } catch (err) {
                        URL.revokeObjectURL(tmpUrl);
                        resolve(null);
                    }
                };
                img.onerror = () => {
                    URL.revokeObjectURL(tmpUrl);
                    resolve(null);
                };
                img.src = tmpUrl;
            });
        }

        fotoOptimBlob = (blobFinal && blobFinal.size > 0) ? blobFinal : file;
        const kb = Math.max(1, Math.round(fotoOptimBlob.size / 1024));
        if (uploadLabel) {
            uploadLabel.innerHTML = `<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i> Evidencia lista (${kb} KB)</span>`;
        }
    } catch (e) {
        fotoOptimBlob = file;
        if (uploadLabel) {
            uploadLabel.innerHTML = `<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i> Evidencia adjunta</span>`;
        }
    }
}

function limpiarPrevisualizacion() {
    fotoOptimBlob = null;
    archivoOriginalSeleccionado = null;
    optimizacionPromesa = null;

    if (previewObjectUrl) {
        URL.revokeObjectURL(previewObjectUrl);
        previewObjectUrl = null;
    }

    const fotoEquipoInput = document.getElementById('foto_equipo');
    const fotoCamaraInput = document.getElementById('foto_camara_portatil');
    const preview = document.getElementById('preview');
    const previewContainer = document.getElementById('preview-container');
    const uploadLabel = document.getElementById('upload-label');

    if (fotoEquipoInput) fotoEquipoInput.value = '';
    if (fotoCamaraInput) fotoCamaraInput.value = '';
    if (preview) preview.src = '#';
    if (previewContainer) previewContainer.classList.add('d-none');
    if (uploadLabel) uploadLabel.textContent = 'Toca para capturar con cámara o seleccionar imagen';
}

// ==========================================
// ENVÍO DE FORMULARIO AJAX CON REINTENTO CSRF
// ==========================================

async function enviarFormulario() {
    const form = document.getElementById('formPortatiles');
    const btnGuardar = document.getElementById('btnGuardar');

    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }

    const textoOriginal = btnGuardar.innerHTML;
    btnGuardar.disabled = true;
    btnGuardar.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span> Guardando...`;

    try {
        if (optimizacionPromesa) {
            await optimizacionPromesa;
        }

        const placaVal = document.getElementById('placa_id_equipo').value.trim();
        const serialVal = document.getElementById('serial').value.trim();

        const construirFormData = () => {
            const fd = new FormData(form);
            fd.set('placa', placaVal);
            fd.set('placa_id_equipo', placaVal);
            if (serialVal) fd.set('serial', serialVal);

            const archivoFinal = (fotoOptimBlob && fotoOptimBlob.size > 0)
                ? fotoOptimBlob
                : (archivoOriginalSeleccionado || null);
            if (archivoFinal) {
                fd.set('foto_equipo', archivoFinal, 'evidencia_laptop.jpg');
            }
            fd.delete('evidencia');
            fd.delete('foto');
            fd.delete('foto_ruta');
            return fd;
        };

        const { response, data } = await window.CsrfHelper.postConReintentoCsrf(
            window.AppUrls.guardarPortatiles,
            construirFormData,
            {
                form: form,
                refreshUrl: window.AppUrls.refreshCsrf,
                onReintento: () => {
                    btnGuardar.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span> Sincronizando sesión...`;
                }
            }
        );

        if (response.status === 422) {
            let detalle = data.message || 'Verifica los datos ingresados.';
            if (data.errors && typeof data.errors === 'object') {
                const msgs = Object.values(data.errors).flat().filter(Boolean);
                if (msgs.length > 0) detalle = msgs.join(' ');
            }
            mostrarModal('error', 'Error de Validación', detalle);
            return;
        }

        if (response.ok && (data.status === 'success' || data.message === 'Guardado correctamente')) {
            const btnEv = document.getElementById('btnIrEvidencia');
            if (btnEv && window.AppUrls.evidenciaPortatiles) {
                btnEv.href = `${window.AppUrls.evidenciaPortatiles}?placa=${encodeURIComponent(placaVal)}`;
            }

            enfocarPlacaAlCerrarModal = true;
            mostrarModal('success', '¡Portátil Registrado!', data.message || 'El registro del portátil se guardó correctamente.');
            resetearFormularioPostGuardado();
        } else {
            mostrarModal('error', 'Error de Validación', data.error || data.message || 'Verifica los datos ingresados.');
        }
    } catch (error) {
        mostrarModal('error', 'Error de Conexión', error.message || 'No se pudo guardar el registro del portátil.');
    } finally {
        btnGuardar.disabled = false;
        btnGuardar.innerHTML = textoOriginal;
    }
}

function resetearFormularioPostGuardado() {
    const form = document.getElementById('formPortatiles');
    const trasladoInput = document.getElementById('numero_traslado');
    const analistaInput = document.getElementById('nombre_analista');

    const trasladoPrevio = trasladoInput ? trasladoInput.value : '';
    const analistaPrevio = analistaInput ? analistaInput.value : '';

    form.reset();

    if (analistaInput) analistaInput.value = analistaPrevio;
    if (trasladoInput) {
        trasladoInput.value = trasladoPrevio;
        trasladoInput.dataset.manual = 'false';
        trasladoInput.dataset.autofilled = 'false';
    }

    limpiarFeedbackInventario();
    resetContenedorPiezas();
    evaluarEstadoEquipo('');
    limpiarPrevisualizacion();
}

function mostrarModal(tipo, titulo, mensaje) {
    const modalEl = document.getElementById('modalEmergente');
    const iconoEl = document.getElementById('modalIcono');
    const tituloEl = document.getElementById('modalTitulo');
    const mensajeEl = document.getElementById('modalMensaje');
    const botonesExito = document.getElementById('modalBotonesExito');
    const botonesError = document.getElementById('modalBotonesError');

    if (!modalEl) return;

    if (tipo === 'success') {
        iconoEl.innerHTML = '<i class="fas fa-check-circle text-success fa-3x"></i>';
        if (botonesExito) botonesExito.classList.remove('d-none');
        if (botonesError) botonesError.classList.add('d-none');
    } else {
        iconoEl.innerHTML = '<i class="fas fa-times-circle text-danger fa-3x"></i>';
        if (botonesExito) botonesExito.classList.add('d-none');
        if (botonesError) botonesError.classList.remove('d-none');
    }

    tituloEl.textContent = titulo;
    mensajeEl.textContent = mensaje;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
