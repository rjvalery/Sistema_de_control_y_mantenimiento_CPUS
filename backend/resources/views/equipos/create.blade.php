@extends('layouts.app')

@section('title', 'Diagnóstico CPU')

@section('content')
<style>
    .gestion-card {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        padding: 0.85rem 0.5rem;
        border-radius: 0.75rem;
        border-width: 2px;
        min-height: 86px;
        transition: transform 0.12s ease, box-shadow 0.12s ease;
        font-weight: 600;
        line-height: 1.15;
    }
    .gestion-card i {
        font-size: 1.25rem;
    }
    .gestion-card:hover {
        transform: translateY(-1px);
    }
    .btn-check:checked + .gestion-card {
        box-shadow: 0 0.35rem 0.75rem rgba(13, 110, 253, 0.22);
        transform: translateY(-1px);
    }
    .btn-check:checked + .btn-outline-warning {
        color: #212529 !important;
    }
    .btn-check:checked + .btn-outline-info {
        color: #052c65 !important;
    }
    .grupo-invalido {
        border: 1.5px solid #dc3545 !important;
        border-radius: 0.65rem;
        padding: 0.5rem;
        background-color: rgba(220, 53, 69, 0.04);
    }
    .btn-tactil {
        font-weight: 600;
        border-width: 1.5px;
    }
</style>

<div class="row justify-content-center">
    <div class="col-xl-9 col-lg-10">
        <div class="card shadow-sm border-0 overflow-hidden">
            {{-- Encabezado principal --}}
            <div class="card-header bg-primary text-white py-3 px-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0 fw-bold fs-6">
                            <i class="fa-solid fa-microchip me-2"></i>Diagnóstico y Control de CPUs
                        </h5>
                        <small class="text-white-50">Registro rápido en taller — 1 clic para pruebas, intervención y garantías</small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-white text-primary px-3 py-2 rounded-pill shadow-sm" title="Equipos registrados en esta sesión">
                            <i class="fa-solid fa-layer-group me-1"></i>
                            Sesión: <strong id="contadorSesion">0</strong>
                        </span>
                        @can('cpus.ver_bitacora')
                            <a href="{{ route('equipos.index') }}" class="btn btn-sm btn-outline-light fw-semibold">
                                <i class="fa-solid fa-table-list me-1"></i> Bitácora
                            </a>
                        @endcan
                    </div>
                </div>
            </div>

            <div class="card-body p-4 bg-white">
                {{-- Contenedor inline para errores de validación (HTTP 422 / cliente) --}}
                <div id="erroresValidacionContainer" class="alert alert-danger border-danger shadow-sm d-none mb-4" role="alert">
                    <div class="d-flex align-items-start gap-2">
                        <i class="fa-solid fa-circle-exclamation fs-5 mt-1"></i>
                        <div class="flex-grow-1">
                            <div class="fw-bold mb-1">Revisa los campos antes de guardar:</div>
                            <ul id="listaErroresValidacion" class="mb-0 ps-3 small"></ul>
                        </div>
                        <button type="button" class="btn-close btn-sm" aria-label="Cerrar" onclick="ocultarResumenErrores()"></button>
                    </div>
                </div>

                <form id="formGarantias" enctype="multipart/form-data" novalidate onsubmit="event.preventDefault(); return false;">
                    @csrf
                    <input type="hidden" name="timestamp_registro" id="timestamp_registro" value="{{ old('timestamp_registro', now()->format('Y-m-d H:i:s')) }}">

                    {{-- SECCIÓN 1: IDENTIFICACIÓN UNIFICADA DEL EQUIPO --}}
                    <div class="border rounded-3 p-3 p-md-4 mb-4 bg-light bg-opacity-50">
                        <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                            <span class="badge bg-primary rounded-circle me-2 d-inline-flex align-items-center justify-content-center" style="width: 24px; height: 24px;">1</span>
                            <h6 class="mb-0 fw-bold text-dark">Identificación del Equipo</h6>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="nombre_analista">Nombre del analista <span class="text-danger">*</span></label>
                                @if (auth()->user() && auth()->user()->rol === 'analista')
                                    <div class="input-group">
                                        <span class="input-group-text bg-white text-primary"><i class="fa-solid fa-user-check"></i></span>
                                        <input type="text" name="nombre_analista" id="nombre_analista" class="form-control bg-light fw-semibold" value="{{ auth()->user()->nombre }}" readonly required>
                                    </div>
                                    <div class="form-text text-muted small">
                                        <i class="fa-solid fa-lock me-1 text-success"></i>Sincronizado con tu sesión activa.
                                    </div>
                                @else
                                    <select name="nombre_analista" id="nombre_analista" class="form-select" required>
                                        <option value="" disabled {{ old('nombre_analista') === null ? 'selected' : '' }}>-- Seleccione un analista --</option>
                                        @if (!empty($analistas))
                                            @foreach ($analistas as $a)
                                                <option value="{{ $a->nombre }}" {{ old('nombre_analista') == $a->nombre ? 'selected' : '' }}>
                                                    {{ $a->nombre }}
                                                </option>
                                            @endforeach
                                        @endif
                                    </select>
                                @endif
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="num_traslado">Número de Traslado <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white text-secondary"><i class="fa-solid fa-truck-ramp-box"></i></span>
                                    <input type="text" name="num_traslado" id="num_traslado" class="form-control" value="{{ old('num_traslado') }}" placeholder="Ej: 123456" autocomplete="off" required>
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold" for="placa_id">Placa / Serial del Equipo <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white text-primary"><i class="fa-solid fa-barcode"></i></span>
                                    <input type="text" name="placa_id" id="placa_id" class="form-control form-control-lg fw-semibold" value="{{ old('placa_id') }}" placeholder="Escanea o digita la Placa ID o el Serial..." required autocomplete="off" autofocus>
                                    <input type="hidden" name="serial" id="serial" value="{{ old('serial') }}">
                                    <span class="input-group-text bg-white d-none" id="spinner_placa">
                                        <i class="fa-solid fa-spinner fa-spin text-primary"></i>
                                    </span>
                                </div>
                                <div id="inventario_feedback" class="mt-2"></div>
                            </div>
                        </div>
                    </div>

                    {{-- SECCIÓN 2: TIPO DE GESTIÓN (5 TARJETAS INTERACTIVAS) --}}
                    <div class="border rounded-3 p-3 p-md-4 mb-4 bg-white">
                        <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                            <span class="badge bg-primary rounded-circle me-2 d-inline-flex align-items-center justify-content-center" style="width: 24px; height: 24px;">2</span>
                            <h6 class="mb-0 fw-bold text-dark">Tipo de Gestión <span class="text-danger">*</span></h6>
                        </div>

                        <div data-error-group="tipo_gestion">
                            <div class="row row-cols-2 row-cols-sm-3 row-cols-md-5 g-2">
                                <div class="col">
                                    <input type="radio" class="btn-check" name="tipo_gestion" id="gestion_diagnostico" value="Diagnostico" autocomplete="off" {{ old('tipo_gestion') == 'Diagnostico' ? 'checked' : '' }} onchange="evaluarGestion(true)">
                                    <label class="btn btn-outline-primary w-100 gestion-card" for="gestion_diagnostico">
                                        <i class="fa-solid fa-stethoscope"></i>
                                        <span class="small">Diagnóstico</span>
                                    </label>
                                </div>
                                <div class="col">
                                    <input type="radio" class="btn-check" name="tipo_gestion" id="gestion_intervencion" value="Intervencion" autocomplete="off" {{ old('tipo_gestion') == 'Intervencion' ? 'checked' : '' }} onchange="evaluarGestion(true)">
                                    <label class="btn btn-outline-primary w-100 gestion-card" for="gestion_intervencion">
                                        <i class="fa-solid fa-screwdriver-wrench"></i>
                                        <span class="small">Intervención</span>
                                    </label>
                                </div>
                                <div class="col">
                                    <input type="radio" class="btn-check" name="tipo_gestion" id="gestion_novedad" value="Novedad" autocomplete="off" {{ old('tipo_gestion') == 'Novedad' ? 'checked' : '' }} onchange="evaluarGestion(true)">
                                    <label class="btn btn-outline-warning w-100 gestion-card" for="gestion_novedad">
                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                        <span class="small">Novedad</span>
                                    </label>
                                </div>
                                <div class="col">
                                    <input type="radio" class="btn-check" name="tipo_gestion" id="gestion_baja" value="Baja" autocomplete="off" {{ old('tipo_gestion') == 'Baja' ? 'checked' : '' }} onchange="evaluarGestion(true)">
                                    <label class="btn btn-outline-danger w-100 gestion-card" for="gestion_baja">
                                        <i class="fa-solid fa-trash-can"></i>
                                        <span class="small">Baja</span>
                                    </label>
                                </div>
                                <div class="col">
                                    <input type="radio" class="btn-check" name="tipo_gestion" id="gestion_it" value="IT" autocomplete="off" {{ old('tipo_gestion') == 'IT' ? 'checked' : '' }} onchange="evaluarGestion(true)">
                                    <label class="btn btn-outline-info w-100 gestion-card" for="gestion_it">
                                        <i class="fa-solid fa-laptop-code"></i>
                                        <span class="small">IT</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- SECCIÓN 3: PRUEBAS BÁSICAS, ESTADO Y DESTINO (1 CLIC) --}}
                    <div class="border rounded-3 p-3 p-md-4 mb-4 bg-white">
                        <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                            <span class="badge bg-primary rounded-circle me-2 d-inline-flex align-items-center justify-content-center" style="width: 24px; height: 24px;">3</span>
                            <h6 class="mb-0 fw-bold text-dark">Pruebas Básicas, Estado y Destino</h6>
                        </div>

                        <div class="row g-3">
                            {{-- ¿Energiza? --}}
                            <div class="col-md-6">
                                <label class="form-label fw-semibold d-block">¿Energiza? <span class="text-danger">*</span></label>
                                <div class="d-flex gap-2" data-error-group="energiza">
                                    <input type="radio" class="btn-check" name="energiza" id="energiza_si" value="Si" autocomplete="off" {{ old('energiza') == 'Si' ? 'checked' : '' }}>
                                    <label class="btn btn-outline-success btn-tactil flex-fill py-2" for="energiza_si">
                                        <i class="fa-solid fa-bolt me-1"></i> Sí
                                    </label>

                                    <input type="radio" class="btn-check" name="energiza" id="energiza_no" value="No" autocomplete="off" {{ old('energiza') == 'No' ? 'checked' : '' }}>
                                    <label class="btn btn-outline-danger btn-tactil flex-fill py-2" for="energiza_no">
                                        <i class="fa-solid fa-power-off me-1"></i> No
                                    </label>
                                </div>
                            </div>

                            {{-- ¿Da Video? --}}
                            <div class="col-md-6">
                                <label class="form-label fw-semibold d-block">¿Da Video? <span class="text-danger">*</span></label>
                                <div class="d-flex gap-2" data-error-group="da_video">
                                    <input type="radio" class="btn-check" name="da_video" id="da_video_si" value="Si" autocomplete="off" {{ old('da_video') == 'Si' ? 'checked' : '' }}>
                                    <label class="btn btn-outline-success btn-tactil flex-fill py-2" for="da_video_si">
                                        <i class="fa-solid fa-display me-1"></i> Sí
                                    </label>

                                    <input type="radio" class="btn-check" name="da_video" id="da_video_no" value="No" autocomplete="off" {{ old('da_video') == 'No' ? 'checked' : '' }}>
                                    <label class="btn btn-outline-danger btn-tactil flex-fill py-2" for="da_video_no">
                                        <i class="fa-solid fa-ban me-1"></i> No
                                    </label>
                                </div>
                            </div>

                            {{-- Estado Actual --}}
                            <div class="col-12">
                                <label class="form-label fw-semibold d-block">Estado Actual del Equipo <span class="text-danger">*</span></label>
                                <div class="row row-cols-2 row-cols-md-4 g-2" data-error-group="estado_actual">
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="estado_actual" id="estado_funcional" value="Funcional" autocomplete="off" {{ old('estado_actual') === 'Funcional' ? 'checked' : '' }} onchange="evaluarEstado('Funcional', true)">
                                        <label class="btn btn-outline-success btn-tactil w-100 py-2" for="estado_funcional">
                                            <i class="fa-solid fa-circle-check me-1"></i> Funcional
                                        </label>
                                    </div>
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="estado_actual" id="estado_garantia" value="Garantia" autocomplete="off" {{ old('estado_actual') === 'Garantia' ? 'checked' : '' }} onchange="evaluarEstado('Garantia', true)">
                                        <label class="btn btn-outline-warning btn-tactil w-100 py-2" for="estado_garantia">
                                            <i class="fa-solid fa-shield-halved me-1"></i> Garantía
                                        </label>
                                    </div>
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="estado_actual" id="estado_pendiente" value="Pendiente Repuesto" autocomplete="off" {{ old('estado_actual') === 'Pendiente Repuesto' ? 'checked' : '' }} onchange="evaluarEstado('Pendiente Repuesto', true)">
                                        <label class="btn btn-outline-secondary btn-tactil w-100 py-2" for="estado_pendiente">
                                            <i class="fa-solid fa-clock me-1"></i> Pendiente Repuesto
                                        </label>
                                    </div>
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="estado_actual" id="estado_baja" value="Baja" autocomplete="off" {{ old('estado_actual') === 'Baja' ? 'checked' : '' }} onchange="evaluarEstado('Baja', true)">
                                        <label class="btn btn-outline-danger btn-tactil w-100 py-2" for="estado_baja">
                                            <i class="fa-solid fa-trash-can me-1"></i> Baja
                                        </label>
                                    </div>
                                </div>
                            </div>

                            {{-- Ubicación Destino --}}
                            <div class="col-12">
                                <label class="form-label fw-semibold d-block">Ubicación Destino <span class="text-danger">*</span></label>
                                <div class="row row-cols-2 row-cols-md-4 g-2" data-error-group="ubicacion_destino">
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="ubicacion_destino" id="destino_dban" value="Sala Dban" autocomplete="off" {{ old('ubicacion_destino') === 'Sala Dban' ? 'checked' : '' }}>
                                        <label class="btn btn-outline-primary btn-tactil w-100 py-2" for="destino_dban">
                                            <i class="fa-solid fa-hard-drive me-1"></i> Sala Dban
                                        </label>
                                    </div>
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="ubicacion_destino" id="destino_garantias" value="Sala Garantias" autocomplete="off" {{ old('ubicacion_destino') === 'Sala Garantias' ? 'checked' : '' }}>
                                        <label class="btn btn-outline-warning btn-tactil w-100 py-2" for="destino_garantias">
                                            <i class="fa-solid fa-shield-halved me-1"></i> Sala Garantías
                                        </label>
                                    </div>
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="ubicacion_destino" id="destino_almacen" value="Almacen" autocomplete="off" {{ old('ubicacion_destino') === 'Almacen' ? 'checked' : '' }}>
                                        <label class="btn btn-outline-success btn-tactil w-100 py-2" for="destino_almacen">
                                            <i class="fa-solid fa-warehouse me-1"></i> Almacén
                                        </label>
                                    </div>
                                    <div class="col">
                                        <input type="radio" class="btn-check" name="ubicacion_destino" id="destino_bajas" value="Sala Bajas" autocomplete="off" {{ old('ubicacion_destino') === 'Sala Bajas' ? 'checked' : '' }}>
                                        <label class="btn btn-outline-danger btn-tactil w-100 py-2" for="destino_bajas">
                                            <i class="fa-solid fa-box-archive me-1"></i> Sala Bajas
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- SECCIÓN 4: DETALLE TÉCNICO DE LA GESTIÓN (CONDICIONAL) --}}
                    <div id="bloque_detalle_tecnico" class="border rounded-3 p-3 p-md-4 mb-4 bg-white d-none">
                        <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                            <span class="badge bg-primary rounded-circle me-2 d-inline-flex align-items-center justify-content-center" style="width: 24px; height: 24px;">4</span>
                            <h6 class="mb-0 fw-bold text-dark">Detalle Técnico de la Gestión</h6>
                        </div>

                        <div class="row g-3">
                            {{-- CONDICIONAL A: GARANTÍA --}}
                            <div class="col-12 d-none" id="seccion_garantia">
                                <div class="p-3 bg-warning bg-opacity-10 rounded-3 border border-warning-subtle">
                                    <div class="fw-bold text-dark mb-2">
                                        <i class="fa-solid fa-shield-halved text-warning me-2"></i>Información de Solución / Trámite de Garantía
                                    </div>
                                    <label class="form-label fw-semibold small" for="solucion_garantias">
                                        Solución o Trámite de Garantías <span class="badge bg-secondary-subtle text-secondary fw-normal ms-1">Opcional</span>
                                    </label>
                                    <textarea name="solucion_garantias" id="solucion_garantias" class="form-control" rows="2" placeholder="Detalle la solución brindada o trámite de garantías...">{{ old('solucion_garantias') }}</textarea>
                                </div>
                            </div>

                            {{-- CONDICIONAL B: INTERVENCIÓN CON SUB-PANELES POR PIEZA --}}
                            <div class="col-12 d-none" id="seccion_intervencion">
                                <div class="p-3 bg-primary bg-opacity-10 rounded-3 border border-primary-subtle">
                                    <div class="fw-bold text-primary mb-2">
                                        <i class="fa-solid fa-screwdriver-wrench me-2"></i>Piezas a Intervenir <span class="text-danger">*</span>
                                    </div>
                                    <p class="small text-muted mb-3">Marca una o varias piezas para configurar su capacidad y condición (Nueva o Reacondicionada).</p>

                                    {{-- Inputs ocultos que reciben la serialización en tiempo real --}}
                                    <input type="hidden" name="que_va_intervenir" id="que_va_intervenir" disabled>
                                    <input type="hidden" name="origen_pieza" id="origen_pieza" disabled>

                                    {{-- Selector de piezas (checkboxes btn-check) --}}
                                    <div class="row row-cols-1 row-cols-sm-3 g-2 mb-3" data-error-group="que_va_intervenir">
                                        <div class="col">
                                            <input type="checkbox" class="btn-check" id="chk_pieza_disco" autocomplete="off" onchange="actualizarSubpanelesIntervencion()">
                                            <label class="btn btn-outline-primary btn-tactil w-100 py-2" for="chk_pieza_disco">
                                                <i class="fa-solid fa-hard-drive me-1"></i> Disco
                                            </label>
                                        </div>
                                        <div class="col">
                                            <input type="checkbox" class="btn-check" id="chk_pieza_ram" autocomplete="off" onchange="actualizarSubpanelesIntervencion()">
                                            <label class="btn btn-outline-primary btn-tactil w-100 py-2" for="chk_pieza_ram">
                                                <i class="fa-solid fa-memory me-1"></i> Memoria RAM
                                            </label>
                                        </div>
                                        <div class="col">
                                            <input type="checkbox" class="btn-check" id="chk_pieza_pila" autocomplete="off" onchange="actualizarSubpanelesIntervencion()">
                                            <label class="btn btn-outline-primary btn-tactil w-100 py-2" for="chk_pieza_pila">
                                                <i class="fa-solid fa-battery-full me-1"></i> Pila de BIOS
                                            </label>
                                        </div>
                                    </div>

                                    {{-- Contenedor de sub-paneles individuales --}}
                                    <div class="d-flex flex-column gap-3" data-error-group="origen_pieza">
                                        {{-- SUB-PANEL DISCO --}}
                                        <div id="subpanel_disco" class="card border-primary-subtle shadow-sm d-none">
                                            <div class="card-body p-3">
                                                <div class="fw-bold text-primary small mb-2">
                                                    <i class="fa-solid fa-hard-drive me-1"></i> Configuración de Disco
                                                </div>
                                                <div class="mb-2">
                                                    <div class="small fw-semibold text-muted mb-1">Capacidad</div>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        @foreach (['120 GB', '240 GB', '256 GB', '480 GB', '500 GB', '512 GB', '1 TB'] as $idx => $cap)
                                                            <input type="radio" class="btn-check aux-intervencion" name="aux_disco_cap" id="disco_cap_{{ $idx }}" value="{{ $cap }}" autocomplete="off" onchange="serializarIntervencion()">
                                                            <label class="btn btn-sm btn-outline-secondary fw-semibold" for="disco_cap_{{ $idx }}">{{ $cap }}</label>
                                                        @endforeach
                                                    </div>
                                                </div>
                                                <div>
                                                    <div class="small fw-semibold text-muted mb-1">Condición <span class="text-danger">*</span></div>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <input type="radio" class="btn-check aux-intervencion" name="aux_disco_cond" id="disco_cond_nueva" value="Nueva" autocomplete="off" onchange="serializarIntervencion()">
                                                        <label class="btn btn-sm btn-outline-success fw-semibold px-3" for="disco_cond_nueva">
                                                            <i class="fa-solid fa-sparkles me-1"></i>Nueva
                                                        </label>

                                                        <input type="radio" class="btn-check aux-intervencion" name="aux_disco_cond" id="disco_cond_reac" value="Reacondicionada" autocomplete="off" onchange="serializarIntervencion()">
                                                        <label class="btn btn-sm btn-outline-primary fw-semibold px-3" for="disco_cond_reac">
                                                            <i class="fa-solid fa-recycle me-1"></i>Reacondicionada
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- SUB-PANEL MEMORIA RAM --}}
                                        <div id="subpanel_ram" class="card border-primary-subtle shadow-sm d-none">
                                            <div class="card-body p-3">
                                                <div class="fw-bold text-primary small mb-2">
                                                    <i class="fa-solid fa-memory me-1"></i> Configuración de Memoria RAM
                                                </div>
                                                <div class="mb-2">
                                                    <div class="small fw-semibold text-muted mb-1">Capacidad</div>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        @foreach (['8 GB', '16 GB', '32 GB'] as $idx => $cap)
                                                            <input type="radio" class="btn-check aux-intervencion" name="aux_ram_cap" id="ram_cap_{{ $idx }}" value="{{ $cap }}" autocomplete="off" onchange="serializarIntervencion()">
                                                            <label class="btn btn-sm btn-outline-secondary fw-semibold" for="ram_cap_{{ $idx }}">{{ $cap }}</label>
                                                        @endforeach
                                                    </div>
                                                </div>
                                                <div>
                                                    <div class="small fw-semibold text-muted mb-1">Condición <span class="text-danger">*</span></div>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <input type="radio" class="btn-check aux-intervencion" name="aux_ram_cond" id="ram_cond_nueva" value="Nueva" autocomplete="off" onchange="serializarIntervencion()">
                                                        <label class="btn btn-sm btn-outline-success fw-semibold px-3" for="ram_cond_nueva">
                                                            <i class="fa-solid fa-sparkles me-1"></i>Nueva
                                                        </label>

                                                        <input type="radio" class="btn-check aux-intervencion" name="aux_ram_cond" id="ram_cond_reac" value="Reacondicionada" autocomplete="off" onchange="serializarIntervencion()">
                                                        <label class="btn btn-sm btn-outline-primary fw-semibold px-3" for="ram_cond_reac">
                                                            <i class="fa-solid fa-recycle me-1"></i>Reacondicionada
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- SUB-PANEL PILA DE BIOS --}}
                                        <div id="subpanel_pila" class="card border-primary-subtle shadow-sm d-none">
                                            <div class="card-body p-3">
                                                <div class="fw-bold text-primary small mb-2">
                                                    <i class="fa-solid fa-battery-full me-1"></i> Configuración de Pila de BIOS
                                                </div>
                                                <div>
                                                    <div class="small fw-semibold text-muted mb-1">Condición <span class="text-danger">*</span></div>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <input type="radio" class="btn-check aux-intervencion" name="aux_pila_cond" id="pila_cond_nueva" value="Nueva" autocomplete="off" onchange="serializarIntervencion()">
                                                        <label class="btn btn-sm btn-outline-success fw-semibold px-3" for="pila_cond_nueva">
                                                            <i class="fa-solid fa-sparkles me-1"></i>Nueva
                                                        </label>

                                                        <input type="radio" class="btn-check aux-intervencion" name="aux_pila_cond" id="pila_cond_reac" value="Reacondicionada" autocomplete="off" onchange="serializarIntervencion()">
                                                        <label class="btn btn-sm btn-outline-primary fw-semibold px-3" for="pila_cond_reac">
                                                            <i class="fa-solid fa-recycle me-1"></i>Reacondicionada
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Resumen en vivo de la serialización --}}
                                    <div id="resumen_intervencion_live" class="alert alert-light border mt-3 mb-0 py-2 px-3 small d-none">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                            <div>
                                                <strong class="text-primary">Resumen a guardar:</strong>
                                                <span id="txt_resumen_piezas" class="text-dark fw-semibold"></span>
                                            </div>
                                            <span id="badge_resumen_origen" class="badge bg-primary-subtle text-primary border border-primary-subtle"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- CONDICIONAL C: NOVEDAD --}}
                            <div class="col-12 d-none" id="seccion_novedad">
                                <div class="p-3 bg-warning bg-opacity-10 rounded-3 border border-warning-subtle">
                                    <label class="form-label fw-bold text-dark" for="descripcion_novedad">
                                        <i class="fa-solid fa-circle-exclamation text-warning me-1"></i> Descripción de la novedad <span class="text-danger">*</span>
                                    </label>
                                    <textarea name="descripcion_novedad" id="descripcion_novedad" class="form-control" rows="2" placeholder="Detalle la novedad encontrada en el equipo...">{{ old('descripcion_novedad') }}</textarea>
                                </div>
                            </div>

                            {{-- CONDICIONAL D: BAJA (BOTONES 1 CLIC, SIN SERIAL DE DISCO) --}}
                            <div class="col-12 d-none" id="seccion_baja">
                                <div class="p-3 bg-danger bg-opacity-10 rounded-3 border border-danger-subtle">
                                    <div class="fw-bold text-danger mb-2">
                                        <i class="fa-solid fa-trash-can me-2"></i>Motivo de Baja <span class="text-danger">*</span>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2" data-error-group="motivo_baja">
                                        @foreach (['Daño en Board', 'Cortocircuito', 'Daño Físico Severo', 'Obsolescencia', 'Otro'] as $idx => $motivo)
                                            <input type="radio" class="btn-check" name="motivo_baja" id="motivo_baja_{{ $idx }}" value="{{ $motivo }}" autocomplete="off" {{ old('motivo_baja') === $motivo ? 'checked' : '' }}>
                                            <label class="btn btn-outline-danger btn-tactil py-2 px-3" for="motivo_baja_{{ $idx }}">{{ $motivo }}</label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            {{-- CONDICIONAL E: GESTIÓN IT --}}
                            <div class="col-12 d-none" id="seccion_it">
                                <div class="p-3 bg-info bg-opacity-10 rounded-3 border border-info-subtle">
                                    <div class="fw-bold text-info-emphasis mb-2">
                                        <i class="fa-solid fa-laptop-code me-2"></i>Información de Gestión IT
                                    </div>
                                    <label class="form-label fw-semibold" for="novedad_it">Detalle de la gestión IT <span class="text-danger">*</span></label>
                                    <textarea name="novedad_it" id="novedad_it" class="form-control" rows="2" placeholder="Detalle la información o procedimiento realizado en IT...">{{ old('novedad_it') }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- SECCIÓN 5: EVIDENCIA FOTOGRÁFICA (Oculta en estado Garantía) --}}
                    <div id="seccion_evidencia_foto" class="border rounded-3 p-3 p-md-4 mb-4 bg-white">
                        <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                            <span class="badge bg-primary rounded-circle me-2 d-inline-flex align-items-center justify-content-center" style="width: 24px; height: 24px;">5</span>
                            <h6 class="mb-0 fw-bold text-dark">Evidencia Fotográfica</h6>
                        </div>

                        <div class="row g-3">
                            <x-captura-evidencia name="evidencia" label="Evidencia Fotográfica" />
                        </div>
                    </div>

                    {{-- ACCIONES --}}
                    <div class="d-flex flex-column flex-sm-row gap-2">
                        <button type="button" class="btn btn-primary btn-lg flex-grow-1 fw-bold shadow-sm" id="btnGuardar" onclick="enviarFormulario()">
                            <i class="fa-solid fa-floppy-disk me-2"></i>Guardar Registro de Diagnóstico
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-lg px-4" id="btnLimpiarFormulario" onclick="reiniciarFormularioOperativo(true)" title="Limpiar todos los campos">
                            <i class="fa-solid fa-eraser me-1"></i>Limpiar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<x-modal-emergente id="modalEmergente">
    <div id="modalAccionesExito" class="d-none">
        <div class="d-grid gap-2">
            <button type="button" class="btn btn-primary fw-bold" data-bs-dismiss="modal">
                <i class="fa-solid fa-plus me-1"></i> Registrar otro equipo
            </button>
            @can('cpus.ver_bitacora')
                <a href="{{ route('equipos.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="fa-solid fa-table-list me-1"></i> Ver en Bitácora
                </a>
            @endcan
        </div>
    </div>
    <div id="modalAccionesError">
        <button type="button" class="btn btn-primary w-100" data-bs-dismiss="modal">Entendido</button>
    </div>
</x-modal-emergente>
@endsection

@section('scripts')
<script>
    window.AppUrls = {
        buscarEquipo: '{{ route("inventario.buscar") }}',
        guardarEquipo: '{{ route("equipos.store") }}',
        refreshCsrf: '{{ route("csrf.refresh") }}'
    };
</script>
<script src="{{ asset('assets/js/csrf_helper.js') }}?v={{ time() }}"></script>
<script src="{{ asset('assets/js/equipos_formulario.js') }}?v={{ time() }}"></script>
@endsection
