@extends('layouts.app')

@section('title', 'Intervención de Portátiles')

@section('content')
<div class="container py-3 py-md-4">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-9 col-xl-8">

            <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
                {{-- Header limpio homologado con Soplado y CPUs --}}
                <div class="card-header bg-primary text-white py-3 px-4 d-flex align-items-center gap-3 border-0">
                    <div class="bg-white bg-opacity-25 rounded-3 p-2 d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                        <i class="fas fa-laptop-medical fa-lg"></i>
                    </div>
                    <div>
                        <h1 class="h5 mb-0 fw-bold">Diagnóstico e Intervención de Portátiles</h1>
                        <small class="text-white-50">Control técnico, test Lenovo, repuestos y garantías</small>
                    </div>
                </div>

                <div class="card-body p-3 p-md-4 bg-white">
                    <form id="formPortatiles" enctype="multipart/form-data" onsubmit="event.preventDefault(); return false;">
                        @csrf
                        <input type="hidden" name="serial" id="serial" value="">

                        {{-- Analista: oculto para rol analista; selector solo para otros roles --}}
                        @if(auth()->user()->rol === 'analista')
                            <input type="hidden" name="nombre_analista" id="nombre_analista" value="{{ auth()->user()->nombre }}">
                        @else
                            <div class="mb-4 p-3 bg-light rounded-3 border">
                                <label for="nombre_analista" class="form-label fw-semibold small text-uppercase text-muted mb-1">
                                    Analista Responsable <span class="text-danger">*</span>
                                </label>
                                <select name="nombre_analista" id="nombre_analista" class="form-select" required>
                                    <option value="">-- Seleccione un analista --</option>
                                    @foreach($analistas ?? [] as $a)
                                        <option value="{{ $a->nombre }}" {{ auth()->user()->nombre === $a->nombre ? 'selected' : '' }}>
                                            {{ $a->nombre }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        {{-- SECCIÓN 1: IDENTIFICACIÓN DEL EQUIPO --}}
                        <div class="mb-4">
                            <div class="form-section-title">
                                <i class="fas fa-barcode me-1 text-primary"></i> Identificación del Equipo
                            </div>

                            <div class="row g-3">
                                {{-- Placa ID o Serial --}}
                                <div class="col-12 col-md-7">
                                    <label for="placa_id_equipo" class="form-label fw-semibold small mb-1">
                                        Placa ID o Serial <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted">
                                            <i class="fas fa-laptop"></i>
                                        </span>
                                        <input type="text"
                                               name="placa_id_equipo"
                                               id="placa_id_equipo"
                                               class="form-control fw-semibold text-uppercase"
                                               placeholder="Escanea o digita Placa ID o Serial..."
                                               autocomplete="off"
                                               autofocus
                                               required>
                                        <span class="input-group-text bg-white d-none" id="spinner_placa">
                                            <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
                                        </span>
                                    </div>
                                </div>

                                {{-- Número de Traslado --}}
                                <div class="col-12 col-md-5">
                                    <label for="numero_traslado" class="form-label fw-semibold small mb-1">
                                        Número de Traslado <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted">
                                            <i class="fas fa-truck-loading"></i>
                                        </span>
                                        <input type="text"
                                               name="numero_traslado"
                                               id="numero_traslado"
                                               class="form-control"
                                               placeholder="Ej: 123456"
                                               required>
                                    </div>
                                </div>

                                {{-- Feedback dinámico de inventario --}}
                                <div class="col-12 mt-2">
                                    <div id="inventario_feedback"></div>
                                </div>
                            </div>
                        </div>

                        {{-- SECCIÓN 2: TIPO DE GESTIÓN --}}
                        <div class="mb-4">
                            <div class="form-section-title">
                                <i class="fas fa-tasks me-1 text-primary"></i> Tipo de Gestión <span class="text-danger">*</span>
                            </div>

                            @php
                                $gestiones = [
                                    ['id' => 'gestion_diagnostico',   'val' => 'Diagnostico',   'label' => 'Diagnóstico',   'icon' => 'fa-stethoscope', 'style' => 'btn-outline-sky-soft'],
                                    ['id' => 'gestion_mantenimiento', 'val' => 'Mantenimiento', 'label' => 'Mantenimiento', 'icon' => 'fa-tools',       'style' => 'btn-outline-sky-soft'],
                                    ['id' => 'gestion_baja',          'val' => 'Baja',          'label' => 'Baja',          'icon' => 'fa-trash-alt',   'style' => 'btn-outline-danger-soft'],
                                ];
                            @endphp

                            <div class="row g-2 segmented-group">
                                @foreach($gestiones as $g)
                                    <div class="col-4">
                                        <input type="radio"
                                               class="btn-check"
                                               name="tipo_gestion"
                                               id="{{ $g['id'] }}"
                                               value="{{ $g['val'] }}"
                                               autocomplete="off"
                                               required>
                                        <label class="btn {{ $g['style'] }} w-100 h-100 d-flex align-items-center justify-content-center gap-2 py-2" for="{{ $g['id'] }}">
                                            <i class="fas {{ $g['icon'] }}"></i>
                                            <span class="small fw-semibold">{{ $g['label'] }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- SECCIÓN 3: PRUEBAS BÁSICAS Y DIAGNÓSTICO LENOVO --}}
                        <div class="mb-4">
                            <div class="form-section-title">
                                <i class="fas fa-clipboard-check me-1 text-primary"></i> Pruebas Básicas y Diagnóstico Lenovo
                            </div>

                            <div class="row g-3">
                                @php
                                    $pruebasPortatil = [
                                        ['name' => 'energiza',            'label' => '¿Energiza?',            'icon' => 'fa-bolt', 'id_prefix' => 'energiza'],
                                        ['name' => 'da_video',            'label' => '¿Da video?',            'icon' => 'fa-tv',   'id_prefix' => 'da_video'],
                                        ['name' => 'realizo_test_lenovo', 'label' => '¿Realizó test Lenovo?', 'icon' => 'fa-vial', 'id_prefix' => 'test_lenovo'],
                                    ];
                                @endphp

                                @foreach($pruebasPortatil as $p)
                                    <div class="col-12 col-md-4">
                                        <div class="p-3 border rounded-3 bg-light bg-opacity-50 h-100">
                                            <label class="form-label fw-semibold mb-2 small text-dark">
                                                <i class="fas {{ $p['icon'] }} text-muted me-1"></i> {{ $p['label'] }} <span class="text-danger">*</span>
                                            </label>
                                            <div class="btn-group w-100 segmented-group" role="group">
                                                <input type="radio" class="btn-check" name="{{ $p['name'] }}" id="{{ $p['id_prefix'] }}_si" value="Si" autocomplete="off" required>
                                                <label class="btn btn-outline-success-soft" for="{{ $p['id_prefix'] }}_si"><i class="fas fa-check me-1 small"></i> Sí</label>

                                                <input type="radio" class="btn-check" name="{{ $p['name'] }}" id="{{ $p['id_prefix'] }}_no" value="No" autocomplete="off" required>
                                                <label class="btn btn-outline-danger-soft" for="{{ $p['id_prefix'] }}_no"><i class="fas fa-times me-1 small"></i> No</label>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- SECCIÓN 4: ESTADO ACTUAL DEL EQUIPO --}}
                        <div class="mb-4">
                            <div class="form-section-title">
                                <i class="fas fa-flag-checkered me-1 text-primary"></i> Estado Actual del Equipo <span class="text-danger">*</span>
                            </div>

                            @php
                                $estadosPortatil = [
                                    ['id' => 'est_funcional', 'val' => 'Funcional',          'label' => 'Funcional',          'icon' => 'fa-check-circle',         'col' => 'col-6 col-sm-3', 'style' => 'btn-outline-success-soft'],
                                    ['id' => 'est_reparado',  'val' => 'Reparado',           'label' => 'Reparado',           'icon' => 'fa-wrench',               'col' => 'col-6 col-sm-3', 'style' => 'btn-outline-success-soft'],
                                    ['id' => 'est_garantia',  'val' => 'Garantia',           'label' => 'Garantía',           'icon' => 'fa-shield-alt',           'col' => 'col-6 col-sm-3', 'style' => 'btn-outline-warning-soft'],
                                    ['id' => 'est_pendiente', 'val' => 'Pendiente repuesto', 'label' => 'Pendiente repuesto', 'icon' => 'fa-clock',                'col' => 'col-6 col-sm-3', 'style' => 'btn-outline-warning-soft'],
                                    ['id' => 'est_novedad',   'val' => 'Novedad',            'label' => 'Novedad',            'icon' => 'fa-exclamation-triangle', 'col' => 'col-4 col-sm-4', 'style' => 'btn-outline-warning-soft'],
                                    ['id' => 'est_donacion',  'val' => 'Donacion',           'label' => 'Donación',           'icon' => 'fa-hand-holding-heart',   'col' => 'col-4 col-sm-4', 'style' => 'btn-outline-sky-soft'],
                                    ['id' => 'est_baja',      'val' => 'Baja',               'label' => 'Baja',               'icon' => 'fa-trash-alt',            'col' => 'col-4 col-sm-4', 'style' => 'btn-outline-danger-soft'],
                                ];
                            @endphp

                            <div class="row g-2 segmented-group">
                                @foreach($estadosPortatil as $est)
                                    <div class="{{ $est['col'] }}">
                                        <input type="radio"
                                               class="btn-check"
                                               name="estado_actual_equipo"
                                               id="{{ $est['id'] }}"
                                               value="{{ $est['val'] }}"
                                               onchange="evaluarEstadoEquipo(this.value)"
                                               autocomplete="off"
                                               required>
                                        <label class="btn {{ $est['style'] }} w-100 h-100 d-flex align-items-center justify-content-center gap-1 py-2" for="{{ $est['id'] }}">
                                            <i class="fas {{ $est['icon'] }} small"></i>
                                            <span class="small">{{ $est['label'] }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- SECCIONES CONDICIONALES SEGÚN ESTADO --}}

                        {{-- A. Garantía (#seccion_garantia) --}}
                        <div id="seccion_garantia" class="d-none mb-4 p-3 rounded-3 border border-warning bg-warning bg-opacity-10">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold small text-dark"><i class="fas fa-shield-alt text-warning me-1"></i> Gestión de Garantía Lenovo</span>
                                <span class="badge bg-warning text-dark">Garantía: Aplica (Automático)</span>
                            </div>
                            <input type="hidden" name="garantia" id="garantia" value="Aplica" disabled>

                            <div class="row g-3">
                                <div class="col-12 col-md-5">
                                    <label for="numero_ticket" class="form-label fw-semibold small mb-1">
                                        Número de Ticket Lenovo <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" name="numero_ticket" id="numero_ticket" class="form-control bg-white" placeholder="Ej: 2019485721" disabled>
                                </div>
                                <div class="col-12 col-md-7">
                                    <label for="porque_solicita_garantia" class="form-label fw-semibold small mb-1">
                                        Motivo / Falla reportada <span class="text-muted fw-normal">(Opcional)</span>
                                    </label>
                                    <textarea name="porque_solicita_garantia" id="porque_solicita_garantia" rows="1" class="form-control bg-white" placeholder="Ej: No da video por puerto HDMI ni pantalla..." disabled></textarea>
                                </div>
                            </div>
                        </div>

                        {{-- B. Diagnóstico / Observación (#seccion_diagnostico) --}}
                        <div id="seccion_diagnostico" class="d-none mb-4 p-3 rounded-3 border bg-light bg-opacity-75">
                            <label for="diagnostico_laptop_intervenido" id="lbl_diagnostico_laptop" class="form-label fw-semibold small mb-1">
                                Observaciones / Diagnóstico Técnico <span class="text-muted fw-normal">(Opcional)</span>
                            </label>
                            <textarea name="diagnostico_laptop_intervenido" id="diagnostico_laptop_intervenido" rows="2" class="form-control bg-white" placeholder="Describe hallazgos, pruebas realizadas o estado general..." disabled></textarea>
                        </div>

                        {{-- C. Pendiente Repuesto (#seccion_repuesto) --}}
                        <div id="seccion_repuesto" class="d-none mb-4 p-3 rounded-3 border border-warning bg-warning bg-opacity-10">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold small text-dark"><i class="fas fa-microchip text-warning me-1"></i> Solicitud de Piezas / FRU</span>
                                <button type="button" onclick="agregarFilaPieza()" class="btn btn-sm btn-outline-primary bg-white fw-semibold">
                                    <i class="fas fa-plus me-1"></i> Agregar pieza
                                </button>
                            </div>

                            <div id="contenedor_piezas" class="mb-3">
                                <div class="row g-2 fila-pieza mb-2">
                                    <div class="col-6">
                                        <input type="text" name="indique_pieza[]" class="form-control form-control-sm bg-white" placeholder="Pieza (Ej: Teclado, Batería)" disabled>
                                    </div>
                                    <div class="col-4">
                                        <input type="text" name="indique_fru[]" class="form-control form-control-sm bg-white" placeholder="FRU / Part Number" disabled>
                                    </div>
                                    <div class="col-2 d-grid">
                                        <button type="button" onclick="eliminarFilaPieza(this)" class="btn btn-sm btn-outline-danger bg-white btn-eliminar-pieza" disabled>
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-2">
                                <div class="col-12 col-md-5">
                                    <label for="pieza_intervenida" class="form-label fw-semibold small mb-1">Resumen pieza intervenida</label>
                                    <input type="text" name="pieza_intervenida" id="pieza_intervenida" class="form-control form-control-sm bg-white" placeholder="Opcional" disabled>
                                </div>
                                <div class="col-12 col-md-7">
                                    <label class="form-label fw-semibold small mb-1">Origen de la pieza</label>
                                    <div class="btn-group w-100 segmented-group" role="group">
                                        <input type="radio" class="btn-check" name="origen_pieza" id="orig_nuevo" value="Nuevo" disabled>
                                        <label class="btn btn-outline-success-soft py-1 small" for="orig_nuevo">Nuevo</label>

                                        <input type="radio" class="btn-check" name="origen_pieza" id="orig_reac" value="Reacondicionado" disabled>
                                        <label class="btn btn-outline-warning-soft py-1 small" for="orig_reac">Reacond.</label>

                                        <input type="radio" class="btn-check" name="origen_pieza" id="orig_lenovo" value="Garantía Lenovo" disabled>
                                        <label class="btn btn-outline-sky-soft py-1 small" for="orig_lenovo">Lenovo</label>

                                        <input type="radio" class="btn-check" name="origen_pieza" id="orig_desarme" value="Desarme" disabled>
                                        <label class="btn btn-outline-sky-soft py-1 small" for="orig_desarme">Desarme</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- D. Reparado (#seccion_reparado) --}}
                        <div id="seccion_reparado" class="d-none mb-4 p-3 rounded-3 border border-success bg-success bg-opacity-10">
                            <div class="row g-3 align-items-center">
                                <div class="col-12 col-md-5">
                                    <label class="form-label fw-semibold small mb-1">
                                        Reparado por <span class="text-danger">*</span>
                                    </label>
                                    <div class="btn-group w-100 segmented-group" role="group">
                                        <input type="radio" class="btn-check" name="reparado_por" id="rep_analista" value="Analista" disabled>
                                        <label class="btn btn-outline-sky-soft" for="rep_analista"><i class="fas fa-user-cog me-1"></i> Analista</label>

                                        <input type="radio" class="btn-check" name="reparado_por" id="rep_lenovo" value="Lenovo" disabled>
                                        <label class="btn btn-outline-sky-soft" for="rep_lenovo"><i class="fas fa-laptop me-1"></i> Lenovo</label>
                                    </div>
                                </div>
                                <div class="col-12 col-md-7">
                                    <label for="comentario_reparado" class="form-label fw-semibold small mb-1">
                                        Detalle de la reparación <span class="text-muted fw-normal">(Opcional)</span>
                                    </label>
                                    <textarea name="comentario_reparado" id="comentario_reparado" rows="1" class="form-control bg-white" placeholder="Ej: Cambio de flex de pantalla y ajuste de bisagras..." disabled></textarea>
                                </div>
                            </div>
                        </div>

                        {{-- E. Baja (#seccion_baja) --}}
                        <div id="seccion_baja" class="d-none mb-4 p-3 rounded-3 border border-danger bg-danger bg-opacity-10">
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-semibold small mb-1">
                                        Motivo de Baja <span class="text-danger">*</span>
                                    </label>
                                    <div class="btn-group w-100 segmented-group" role="group">
                                        <input type="radio" class="btn-check" name="motivo_baja" id="baja_obsoleto" value="Obsoleto" onchange="evaluarMotivoBaja(this.value)" disabled>
                                        <label class="btn btn-outline-danger-soft" for="baja_obsoleto">Obsoleto</label>

                                        <input type="radio" class="btn-check" name="motivo_baja" id="baja_total" value="Baja total" onchange="evaluarMotivoBaja(this.value)" disabled>
                                        <label class="btn btn-outline-danger-soft" for="baja_total">Baja total</label>
                                    </div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="serial_disco" class="form-label fw-semibold small mb-1">
                                        Serial del Disco Extraído <span class="text-muted fw-normal">(Opcional)</span>
                                    </label>
                                    <input type="text" name="serial_disco" id="serial_disco" class="form-control bg-white text-uppercase" placeholder="Ej: S4ENNX0M123456" disabled>
                                </div>
                                <div id="bloque_comentario_baja" class="col-12 d-none">
                                    <label for="comentario_baja" class="form-label fw-semibold small mb-1">
                                        Justificación de Baja Total <span class="text-danger">*</span>
                                    </label>
                                    <textarea name="comentario_baja" id="comentario_baja" rows="2" class="form-control bg-white" placeholder="Describe el daño físico o falla crítica que amerita baja total..." disabled></textarea>
                                </div>
                            </div>
                        </div>

                        {{-- SECCIÓN 5: EVIDENCIA FOTOGRÁFICA SUTIL --}}
                        <div class="mb-4">
                            <div class="form-section-title d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-camera me-1 text-primary"></i> Evidencia Fotográfica</span>
                                <span class="badge bg-light text-secondary fw-normal">Opcional</span>
                            </div>

                            <div class="upload-dropzone-subtle p-3 text-center position-relative">
                                <input type="file"
                                       name="foto_equipo"
                                       id="foto_equipo"
                                       class="position-absolute top-0 start-0 w-100 h-100 opacity-0"
                                       style="cursor: pointer; z-index: 2;"
                                       accept="image/*"
                                       onchange="manejarSeleccionFotoPortatil(this)">

                                <div class="d-flex flex-column align-items-center justify-content-center py-2 mb-0 w-100">
                                    <span class="text-secondary fw-medium small d-flex align-items-center gap-2">
                                        <i class="fas fa-paperclip text-muted"></i>
                                        <span>Adjuntar evidencia</span>
                                    </span>
                                    <span id="upload-label" class="text-muted mt-1" style="font-size: 0.75rem;">
                                        Toca para capturar o subir foto
                                    </span>
                                </div>

                                <div id="preview-container" class="d-none mt-2 pt-2 border-top position-relative d-inline-block" style="z-index: 3;">
                                    <img id="preview" src="#" alt="Vista previa" class="img-thumbnail rounded-3 shadow-sm" style="max-height: 160px; object-fit: cover;">
                                    <button type="button"
                                            onclick="limpiarPrevisualizacion()"
                                            class="btn btn-danger btn-sm rounded-circle position-absolute top-0 end-0 translate-middle shadow-sm"
                                            style="width: 26px; height: 26px; line-height: 1; padding: 0;"
                                            title="Quitar fotografía">
                                        &times;
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- BOTÓN PRINCIPAL DE GUARDADO --}}
                        <div class="d-grid pt-2">
                            <button type="button" id="btnGuardar" onclick="enviarFormulario()" class="btn btn-primary fw-bold py-2 shadow-sm">
                                <i class="fas fa-save me-2"></i> Guardar Registro de Portátil
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

{{-- Modal de feedback con el slot de botones original para #btnIrEvidencia --}}
<x-modal-emergente id="modalEmergente">
    <div id="modalBotonesExito" class="d-none d-grid gap-2">
        <a id="btnIrEvidencia" href="{{ route('portatiles.evidencia') }}" class="btn btn-outline-primary fw-semibold">
            <i class="fas fa-camera me-1"></i> Gestionar Evidencia
        </a>
        <button type="button" class="btn btn-primary fw-semibold" data-bs-dismiss="modal">
            Continuar con siguiente portátil
        </button>
    </div>
    <div id="modalBotonesError" class="d-none d-grid">
        <button type="button" class="btn btn-secondary fw-semibold" data-bs-dismiss="modal">
            Cerrar y corregir
        </button>
    </div>
</x-modal-emergente>
@endsection

@section('scripts')
<script>
    window.AppUrls = {
        buscarEquipo: "{{ route('inventario.buscar') }}",
        guardarPortatiles: "{{ route('portatiles.store') }}",
        evidenciaPortatiles: "{{ route('portatiles.evidencia') }}",
        refreshCsrf: "{{ route('csrf.refresh') }}"
    };
</script>
<script src="{{ asset('assets/js/csrf_helper.js') }}"></script>
<script src="{{ asset('assets/js/portatiles_formulario.js') }}?v={{ filemtime(public_path('assets/js/portatiles_formulario.js')) }}"></script>
@endsection
