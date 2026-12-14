let fotoOptimBlob = null;
let archivoOriginalSeleccionado = null;
let optimizacionPromesa = null;
let previewObjectUrl = null;
let sopladoBloqueado = false;
let mensajeBloqueoSoplado = '';
const MAX_BYTES_SUBIDA_SOPLADO = 1.5 * 1024 * 1024;

function revocarPreviewUrl() {
    if (previewObjectUrl) {
        try {
            URL.revokeObjectURL(previewObjectUrl);
        } catch (e) {}
        previewObjectUrl = null;
    }
}

function toggleGelCucarachas() {
    const contenedorGel = document.getElementById('contenedor_gel_cucarachas');
    const gelSi = document.getElementById('gel_si');
    const gelNo = document.getElementById('gel_no');
    if (!contenedorGel) return;

    const seleccionada = document.querySelector('input[name="maquina_contenia"]:checked');
    const esCucaracha = Boolean(seleccionada && seleccionada.value === 'Cucaracha');

    if (esCucaracha) {
        contenedorGel.classList.remove('d-none');
        [gelSi, gelNo].forEach(function (radio) {
            if (radio) {
                radio.disabled = false;
                radio.required = true;
            }
        });
    } else {
        contenedorGel.classList.add('d-none');
        [gelSi, gelNo].forEach(function (radio) {
            if (radio) {
                radio.checked = false;
                radio.required = false;
                radio.disabled = true;
            }
        });
    }
}

function limpiarPrevisualizacion() {
    const principal = document.getElementById('foto_equipo');
    const previewContainer = document.getElementById('preview-container');
    const preview = document.getElementById('preview');
    const uploadPlaceholder = document.getElementById('upload-placeholder');
    const uploadLabel = document.getElementById('upload-label');

    revocarPreviewUrl();
    fotoOptimBlob = null;
    archivoOriginalSeleccionado = null;
    optimizacionPromesa = null;

    if (principal) {
        principal.value = '';
        principal.required = true;
    }
    if (preview) {
        preview.src = '';
    }
    if (previewContainer) {
        previewContainer.classList.add('d-none');
    }
    if (uploadPlaceholder) {
        uploadPlaceholder.classList.remove('d-none');
    }
    if (uploadLabel) {
        uploadLabel.innerHTML = 'Adjuntar evidencia <span class="text-danger">*</span>';
    }
}

function manejarSeleccionFotoSoplado(input) {
    if (!input || !input.files || !input.files[0]) {
        limpiarPrevisualizacion();
        return;
    }

    const file = input.files[0];
    if (file.type && !file.type.startsWith('image/')) {
        limpiarPrevisualizacion();
        mostrarModal('<i class="fa-solid fa-triangle-exclamation text-warning"></i>', 'Archivo no válido', 'Por favor selecciona una imagen válida (JPG, PNG o WEBP).');
        return;
    }

    archivoOriginalSeleccionado = file;
    optimizarImagen(file);
}

function optimizarImagen(file) {
    const previewContainer = document.getElementById('preview-container');
    const preview = document.getElementById('preview');
    const uploadPlaceholder = document.getElementById('upload-placeholder');
    const uploadLabel = document.getElementById('upload-label');

    if (!file) {
        limpiarPrevisualizacion();
        return;
    }

    revocarPreviewUrl();
    const instantUrl = URL.createObjectURL(file);
    previewObjectUrl = instantUrl;

    if (preview) {
        preview.src = instantUrl;
    }
    if (uploadPlaceholder) {
        uploadPlaceholder.classList.add('d-none');
    }
    if (previewContainer) {
        previewContainer.classList.remove('d-none');
    }

    optimizacionPromesa = (async () => {
        try {
            const maxDim = 1000;
            let canvas = document.createElement('canvas');
            let ctx = canvas.getContext('2d');
            let procesado = false;

            if ('createImageBitmap' in window) {
                try {
                    const bitmap = await createImageBitmap(file, { resizeWidth: maxDim, resizeQuality: 'medium' });
                    canvas.width = bitmap.width;
                    canvas.height = bitmap.height;
                    ctx.drawImage(bitmap, 0, 0);
                    bitmap.close();
                    procesado = true;
                } catch (e1) {
                    try {
                        const bitmap = await createImageBitmap(file);
                        let w = bitmap.width, h = bitmap.height;
                        if (w > h && w > maxDim) {
                            h = Math.round((h * maxDim) / w);
                            w = maxDim;
                        } else if (h > maxDim) {
                            w = Math.round((w * maxDim) / h);
                            h = maxDim;
                        }
                        canvas.width = w;
                        canvas.height = h;
                        ctx.drawImage(bitmap, 0, 0, w, h);
                        bitmap.close();
                        procesado = true;
                    } catch (e2) {
                        procesado = false;
                    }
                }
            }

            if (!procesado) {
                await new Promise((resolve) => {
                    const img = new Image();
                    img.onload = () => {
                        let w = img.width, h = img.height;
                        if (w > h && w > maxDim) {
                            h = Math.round((h * maxDim) / w);
                            w = maxDim;
                        } else if (h > maxDim) {
                            w = Math.round((w * maxDim) / h);
                            h = maxDim;
                        }
                        canvas.width = w;
                        canvas.height = h;
                        ctx.drawImage(img, 0, 0, w, h);
                        resolve();
                    };
                    img.onerror = () => resolve();
                    img.src = instantUrl;
                });
            }

            let blob = null;
            for (const cal of [0.72, 0.58, 0.45, 0.35]) {
                const intento = await new Promise((resolve) => {
                    canvas.toBlob((b) => resolve(b && b.size > 0 ? b : null), 'image/jpeg', cal);
                });
                if (intento) {
                    blob = intento;
                    if (intento.size <= MAX_BYTES_SUBIDA_SOPLADO) break;
                }
            }

            if (blob && blob.size > 0) {
                fotoOptimBlob = blob;
                if (uploadLabel) {
                    uploadLabel.innerHTML = `<i class="fa-solid fa-circle-check text-success me-1"></i> Foto lista (${(blob.size / 1024).toFixed(0)} KB)`;
                }
            } else {
                fotoOptimBlob = file;
                if (uploadLabel) {
                    uploadLabel.innerHTML = '<i class="fa-solid fa-circle-check text-success me-1"></i> Foto cargada.';
                }
            }
        } catch (err) {
            fotoOptimBlob = file;
            if (uploadLabel) {
                uploadLabel.innerHTML = '<i class="fa-solid fa-circle-check text-success me-1"></i> Foto lista.';
            }
        }
        return fotoOptimBlob;
    })();
}

function mostrarModal(icono, titulo, mensaje) {
    document.getElementById('modalIcono').innerHTML = icono;
    document.getElementById('modalTitulo').innerText = titulo;
    document.getElementById('modalMensaje').innerText = mensaje;
    new bootstrap.Modal(document.getElementById('modalEmergente')).show();
}

async function enviarFormulario() {
    if (sopladoBloqueado) {
        mostrarModal(
            '<i class="fa-solid fa-ban text-danger"></i>',
            'Soplado no autorizado',
            mensajeBloqueoSoplado || 'En diagnóstico no se indicó que este equipo debiera ser soplado o requerir cambio de pasta térmica.'
        );
        return;
    }

    const form = document.getElementById('formSoplado');
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }

    const btnSubmit = document.getElementById('btnGuardar');
    btnSubmit.disabled = true;
    btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Guardando...';

    if (optimizacionPromesa) {
        try {
            await optimizacionPromesa;
        } catch (e) {}
    }

    const placaInputEl = document.getElementById('placa_id');
    const placaVal = (placaInputEl && placaInputEl.value) ? placaInputEl.value.trim() : '';
    const inputSerialEl = document.getElementById('serial');
    const serialVal = (inputSerialEl && inputSerialEl.value) ? inputSerialEl.value.trim() : '';

    const construirFormData = () => {
        const formData = new FormData(form);
        formData.set('placa', placaVal);
        formData.set('placa_id', placaVal);
        if (serialVal) {
            formData.set('serial', serialVal);
        }

        const archivoFinal = (fotoOptimBlob && fotoOptimBlob.size > 0)
            ? fotoOptimBlob
            : (archivoOriginalSeleccionado || null);
        if (archivoFinal) {
            formData.set('foto_equipo', archivoFinal, 'foto_evidencia.jpg');
            formData.delete('evidencia');
            formData.delete('foto');
        }

        return formData;
    };

    try {
        const { response, data } = await window.CsrfHelper.postConReintentoCsrf(
            window.AppUrls.guardarSoplado,
            construirFormData,
            {
                form: form,
                refreshUrl: window.AppUrls.refreshCsrf,
                onReintento: () => {
                    btnSubmit.innerHTML = '<i class="fa-solid fa-rotate fa-spin me-1"></i> Sincronizando sesión...';
                }
            }
        );

        if (response.status === 422) {
            let detalle = data.message || 'Verifica los campos obligatorios del formulario.';
            if (data.errors && typeof data.errors === 'object') {
                const mensajes = Object.values(data.errors).flat().filter(Boolean);
                if (mensajes.length > 0) {
                    detalle = mensajes.join(' ');
                }
            }
            mostrarModal('<i class="fa-solid fa-triangle-exclamation text-warning"></i>', 'Datos incompletos o inválidos', detalle);
            return;
        }

        if (response.ok && (data.status === 'success' || data.message === 'Guardado correctamente')) {
            const analistaEl = document.getElementById('nombre_analista');
            const analistaPrevio = analistaEl ? analistaEl.value : '';

            form.reset();
            if (analistaEl && analistaPrevio) {
                analistaEl.value = analistaPrevio;
            }
            toggleGelCucarachas();
            limpiarPrevisualizacion();

            const inputSerial = document.getElementById('serial');
            if (inputSerial) inputSerial.value = '';
            const inputTraslado = document.getElementById('num_traslado');
            if (inputTraslado) {
                inputTraslado.dataset.manual = 'false';
                inputTraslado.dataset.autofilled = 'false';
            }
            const feedbackDiv = document.getElementById('inventario_feedback');
            if (feedbackDiv) feedbackDiv.innerHTML = '';
            sopladoBloqueado = false;
            mensajeBloqueoSoplado = '';

            const modalEl = document.getElementById('modalEmergente');
            if (modalEl && placaInputEl) {
                modalEl.addEventListener('hidden.bs.modal', function enfocarPlaca() {
                    placaInputEl.focus();
                }, { once: true });
            }

            mostrarModal('<i class="fa-solid fa-circle-check text-success"></i>', '¡Guardado con éxito!', data.message || 'El registro y la foto se han guardado correctamente.');
            if (placaInputEl) placaInputEl.focus();
        } else {
            mostrarModal('<i class="fa-solid fa-circle-xmark text-danger"></i>', 'Error al guardar', data.error || data.message || 'Ocurrió un error al guardar.');
        }
    } catch (err) {
        mostrarModal('<i class="fa-solid fa-triangle-exclamation text-warning"></i>', 'Aviso del sistema', (err && err.message) ? err.message : 'Ocurrió un error procesando el registro.');
    } finally {
        btnSubmit.disabled = sopladoBloqueado;
        btnSubmit.innerHTML = '<i class="fa-solid fa-floppy-disk me-1"></i> Guardar Registro de Soplado';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if (window.CsrfHelper) {
        window.CsrfHelper.iniciarHeartbeat(window.AppUrls && window.AppUrls.refreshCsrf);
    }
    const radiosMaquina = document.querySelectorAll('input[name="maquina_contenia"]');
    const formSoplado   = document.getElementById('formSoplado');

    if (radiosMaquina.length > 0) {
        radiosMaquina.forEach(function (radio) {
            radio.addEventListener('change', toggleGelCucarachas);
        });
        toggleGelCucarachas();
    }

    if (formSoplado) {
        formSoplado.addEventListener('reset', function() {
            setTimeout(function() {
                toggleGelCucarachas();
                limpiarPrevisualizacion();
                const inputSerial = document.getElementById('serial');
                if (inputSerial) inputSerial.value = '';
            }, 0);
        });
    }

    const placaInput = document.getElementById('placa_id');
    const spinnerPlaca = document.getElementById('spinner_placa');
    const feedbackDiv = document.getElementById('inventario_feedback');
    let debounceTimer = null;

    const inputTraslado = document.getElementById('num_traslado');
    if (inputTraslado) {
        inputTraslado.addEventListener('input', function() {
            this.dataset.manual = this.value.trim() !== '' ? 'true' : 'false';
        });
    }

    if (placaInput) {
        placaInput.addEventListener('input', function() {
            const val = this.value.trim();
            clearTimeout(debounceTimer);

            if (val.length < 3) {
                if (feedbackDiv) feedbackDiv.innerHTML = '';
                if (spinnerPlaca) spinnerPlaca.classList.add('d-none');
                const inputSerial = document.getElementById('serial');
                if (inputSerial) inputSerial.value = '';
                if (inputTraslado && inputTraslado.dataset.autofilled === 'true' && inputTraslado.dataset.manual !== 'true') {
                    inputTraslado.value = '';
                    inputTraslado.dataset.autofilled = 'false';
                }
                sopladoBloqueado = false;
                mensajeBloqueoSoplado = '';
                const btnGuardar = document.getElementById('btnGuardar');
                if (btnGuardar) btnGuardar.disabled = false;
                return;
            }

            if (spinnerPlaca) spinnerPlaca.classList.remove('d-none');

            debounceTimer = setTimeout(() => {
                fetch(window.AppUrls.buscarEquipo + '?query=' + encodeURIComponent(val) + '&modulo=soplado')
                    .then(r => r.json())
                    .then(res => {
                        if (spinnerPlaca) spinnerPlaca.classList.add('d-none');
                        if (!feedbackDiv) return;

                        const btnGuardar = document.getElementById('btnGuardar');

                        // Candado estricto de Máquina de Estados para Soplado
                        if (res.puede_soplar === false) {
                            sopladoBloqueado = true;
                            mensajeBloqueoSoplado = res.mensaje_soplado || 'En diagnóstico no se indicó que este equipo debiera ser soplado o requerir cambio de pasta térmica.';
                            if (btnGuardar) btnGuardar.disabled = true;

                            const eqBloq = res.equipo || null;
                            const inputSerial = document.getElementById('serial');
                            if (inputSerial) inputSerial.value = (eqBloq && eqBloq.serial) ? eqBloq.serial : '';

                            feedbackDiv.innerHTML = `
                                <div class="alert alert-danger py-2 px-3 mb-0 small border-danger shadow-sm">
                                    <div class="d-flex align-items-center mb-1">
                                        <i class="fa-solid fa-ban text-danger me-2 fs-5"></i>
                                        <strong>Registro bloqueado en Estación de Soplado</strong>
                                    </div>
                                    <div class="text-dark fw-semibold">${escapeHtml(mensajeBloqueoSoplado)}</div>
                                </div>
                            `;
                            return;
                        }

                        sopladoBloqueado = false;
                        mensajeBloqueoSoplado = '';
                        if (btnGuardar) btnGuardar.disabled = false;

                        if (res.encontrado && res.equipo) {
                            const eq = res.equipo;
                            const inputSerial = document.getElementById('serial');
                            if (inputSerial && eq.serial) {
                                inputSerial.value = eq.serial;
                            }

                            if (inputTraslado && inputTraslado.dataset.manual !== 'true' && eq.num_traslado) {
                                inputTraslado.value = eq.num_traslado;
                                inputTraslado.dataset.autofilled = 'true';
                                inputTraslado.classList.add('is-valid');
                                setTimeout(() => inputTraslado.classList.remove('is-valid'), 2500);
                            }

                            const trasladoBadge = eq.num_traslado ? `
                                <div class="mt-1 small text-primary fw-bold">
                                    <i class="fa-solid fa-truck-ramp-box me-1"></i>Traslado de Inventario: <span class="badge bg-primary fs-7 px-2 py-1">${escapeHtml(eq.num_traslado)}</span>
                                </div>
                            ` : '';

                            if (eq.intervenido) {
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
                                            <i class="fa-regular fa-clock me-1"></i>Intervenido el <strong>${escapeHtml(eq.fecha_intervencion || '')}</strong> en módulo <strong>${escapeHtml(eq.modulo_intervencion || '')}</strong> por <strong>${escapeHtml(eq.analista_intervencion || 'N/A')}</strong>.
                                        </div>
                                    </div>
                                `;
                            } else {
                                const historialMsg = eq.historial_previo ? `<div class="text-info mt-1 small fw-semibold"><i class="fa-solid fa-clock-rotate-left me-1"></i>${escapeHtml(eq.historial_previo)}</div>` : '';
                                feedbackDiv.innerHTML = `
                                    <div class="alert alert-success py-2 px-3 mb-0 small border-success shadow-sm">
                                        <div class="d-flex align-items-center mb-1">
                                            <i class="fa-solid fa-circle-check text-success me-2 fs-5"></i>
                                            <strong>${eq.mensaje ? escapeHtml(eq.mensaje) : 'Equipo sincronizado con Inventario General'}</strong>
                                        </div>
                                        <div class="text-dark">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1">${escapeHtml(eq.tipo_equipo || 'Equipo')}</span>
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
                            const inputSerial = document.getElementById('serial');
                            if (inputSerial) inputSerial.value = '';
                            feedbackDiv.innerHTML = `
                                <div class="alert alert-light border py-1 px-2 mb-0 small text-muted">
                                    <i class="fa-solid fa-info-circle me-1 text-secondary"></i> No registrado en cargue masivo previo. Se registrará como equipo nuevo.
                                </div>
                            `;
                        }
                    })
                    .catch(() => {
                        if (spinnerPlaca) spinnerPlaca.classList.add('d-none');
                    });
            }, 350);
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[m];
        });
    }
});
