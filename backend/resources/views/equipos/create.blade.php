@extends('layouts.app')

@section('title', 'Diagnóstico CPU')

@section('content')
<div class="container py-3 py-md-4">
    <div class="row justify-content-center">
        <div class="col-12 col-lg-9 col-xl-8">

            <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
                {{-- Header limpio homologado con Soplado --}}
                <div class="card-header bg-primary text-white py-3 px-4 d-flex align-items-center gap-3 border-0">
                    <div class="bg-white bg-opacity-25 rounded-3 p-2 d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                        <i class="fas fa-microchip fa-lg"></i>
                    </div>
                    <div>
                        <h1 class="h5 mb-0 fw-bold">Diagnóstico y Control de CPUs</h1>
                        <small class="text-white-50">Registro en taller: pruebas, intervención y garantías</small>
                    </div>
                </div>

                <div class="card-body p-3 p-md-4 bg-white">
                    <form id="formGarantias" enctype="multipart/form-data" novalidate onsubmit="event.preventDefault(); return false;">
                        @csrf
                        <input type="hidden" name="timestamp_registro" id="timestamp_registro" value="{{ old('timestamp_registro', now()->format('Y-m-d H:i:s')) }}">
                        <input type="hidden" name="serial" id="serial" value="">

                        {{-- Resumen visible de errores de validación cliente / servidor (422) --}}
                        <div id="erroresValidacionContainer" class="alert alert-danger d-none mb-4 shadow-sm" role="alert">
                            <div class="fw-bold small mb-1">
                                <i class="fas fa-exclamation-circle me-1"></i> Corrige los siguientes campos antes de guardar:
                            </div>
                            <ul id="listaErroresValidacion" class="mb-0 small ps-3"></ul>
                        </div>

                        {{-- Analista: oculto para rol analista; selector solo para otros roles --}}
                        @if(auth()->user()->rol === 'analista')
                            <input type="hidden" name="nombre_analista" id="nombre_analista" value="{{ auth()->user()->nombre }}">
                        @else
                            <div class="mb-4 p-3 bg-light rounded-3 border" data-error-group="nombre_analista">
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
                                <div class="col-12 col-md-7" data-error-group="placa_id">
                                    <label for="placa_id" class="form-label fw-semibold small mb-1">
                                        Placa ID o Serial <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted">
                                            <i class="fas fa-desktop"></i>
                                        </span>
                                        <input type="text"
                                               name="placa_id"
                                               id="placa_id"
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
                                <div class="col-12 col-md-5" data-error-group="num_traslado">
                                    <label for="num_traslado" class="form-label fw-semibold small mb-1">
                                        Número de Traslado <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted">
                                            <i class="fas fa-truck-loading"></i>
                                        </span>
                                        <input type="text"
                                               name="num_traslado"
                                               id="num_traslado"
                                               class="form-control"
                                               placeholder="Ej: 123456"
                                               autocomplete="off"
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
                        <div class="mb-4" data-error-group="tipo_gestion">
                            <div class="form-section-title">
                                <i class="fas fa-tasks me-1 text-primary"></i> Tipo de Gestión <span class="text-danger">*</span>
                            </div>

                            @php
                                $gestiones = [
                                    ['id' => 'gestion_diagnostico',  'val' => 'Diagnostico',  'label' => 'Diagnóstico',  'icon' => 'fa-stethoscope',          'style' => 'btn-outline-sky-soft'],
                                    ['id' => 'gestion_intervencion', 'val' => 'Intervencion', 'label' => 'Intervención', 'icon' => 'fa-tools',                'style' => 'btn-outline-sky-soft'],
                                    ['id' => 'gestion_novedad',      'val' => 'Novedad',      'label' => 'Novedad',      'icon' => 'fa-exclamation-triangle', 'style' => 'btn-outline-warning-soft'],
                                    ['id' => 'gestion_baja',         'val' => 'Baja',         'label' => 'Baja',         'icon' => 'fa-trash-alt',            'style' => 'btn-outline-danger-soft'],
                                    ['id' => 'gestion_it',           'val' => 'IT',           'label' => 'IT',           'icon' => 'fa-laptop-code',          'style' => 'btn-outline-dark-soft'],
                                ];
                            @endphp

                            <div class="row g-2 segmented-group">
                                @foreach($gestiones as $g)
                                    <div class="{{ $loop->last ? 'col-12 col-sm' : 'col-6 col-sm' }}">
                                        <input type="radio"
                                               class="btn-check"
                                               name="tipo_gestion"
                                               id="{{ $g['id'] }}"
                                               value="{{ $g['val'] }}"
                                               onchange="evaluarGestion(true)"
                                               autocomplete="off">
                                        <label class="btn {{ $g['style'] }} w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-2" for="{{ $g['id'] }}">
                                            <i class="fas {{ $g['icon'] }}"></i>
                                            <span class="small fw-semibold">{{ $g['label'] }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- SECCIÓN 3: PRUEBAS BÁSICAS Y ESTADO DEL EQUIPO --}}
                        <div class="mb-4">
                            <div class="form-section-title">
                                <i class="fas fa-clipboard-check me-1 text-primary"></i> Pruebas Básicas y Estado del Equipo
                            </div>

                            <div class="row g-3">
                                {{-- ¿Energiza? --}}
                                <div class="col-12 col-sm-6" data-error-group="energiza">
                                    <div class="p-3 border rounded-3 bg-light bg-opacity-50">
                                        <label class="form-label fw-semibold mb-2 small text-dark">
                                            <i class="fas fa-bolt text-muted me-1"></i> ¿Energiza? <span class="text-danger">*</span>
                                        </label>
                                        <div class="btn-group w-100 segmented-group" role="group">
                                            <input type="radio" class="btn-check" name="energiza" id="energiza_si" value="Si" autocomplete="off">
                                            <label class="btn btn-outline-success-soft" for="energiza_si"><i class="fas fa-check me-1 small"></i> Sí</label>

                                            <input type="radio" class="btn-check" name="energiza" id="energiza_no" value="No" autocomplete="off">
                                            <label class="btn btn-outline-danger-soft" for="energiza_no"><i class="fas fa-times me-1 small"></i> No</label>
                                        </div>
                                    </div>
                                </div>

                                {{-- ¿Da Video? --}}
                                <div class="col-12 col-sm-6" data-error-group="da_video">
                                    <div class="p-3 border rounded-3 bg-light bg-opacity-50">
                                        <label class="form-label fw-semibold mb-2 small text-dark">
                                            <i class="fas fa-tv text-muted me-1"></i> ¿Da Video? <span class="text-danger">*</span>
                                        </label>
                                        <div class="btn-group w-100 segmented-group" role="group">
                                            <input type="radio" class="btn-check" name="da_video" id="da_video_si" value="Si" autocomplete="off">
                                            <label class="btn btn-outline-success-soft" for="da_video_si"><i class="fas fa-check me-1 small"></i> Sí</label>

                                            <input type="radio" class="btn-check" name="da_video" id="da_video_no" value="No" autocomplete="off">
                                            <label class="btn btn-outline-danger-soft" for="da_video_no"><i class="fas fa-times me-1 small"></i> No</label>
                                        </div>
                                    </div>
                                </div>

                                {{-- ¿Limpieza interna? --}}
                                <div class="col-12 col-sm-6" data-error-group="estado_limpieza">
                                    <div class="p-3 border rounded-3 bg-light bg-opacity-50">
                                        <label class="form-label fw-semibold mb-2 small text-dark">
                                            <i class="fas fa-broom text-muted me-1"></i> ¿Limpieza interna? <span class="text-danger">*</span>
                                        </label>
                                        <div class="btn-group w-100 segmented-group" role="group">
                                            <input type="radio" class="btn-check" name="estado_limpieza" id="limpieza_limpia" value="Limpia" autocomplete="off">
                                            <label class="btn btn-outline-success-soft" for="limpieza_limpia"><i class="fas fa-check me-1 small"></i> Limpia</label>

                                            <input type="radio" class="btn-check" name="estado_limpieza" id="limpieza_sucia" value="Sucia" autocomplete="off">
                                            <label class="btn btn-outline-warning-soft" for="limpieza_sucia"><i class="fas fa-wind me-1 small"></i> Sucia</label>
                                        </div>
                                    </div>
                                </div>

                                {{-- ¿Cambio de pasta térmica? --}}
                                <div class="col-12 col-sm-6" data-error-group="requiere_pasta_termica">
                                    <div class="p-3 border rounded-3 bg-light bg-opacity-50">
                                        <label class="form-label fw-semibold mb-2 small text-dark">
                                            <i class="fas fa-temperature-high text-muted me-1"></i> ¿Cambio de pasta térmica? <span class="text-danger">*</span>
                                        </label>
                                        <div class="btn-group w-100 segmented-group" role="group">
                                            <input type="radio" class="btn-check" name="requiere_pasta_termica" id="pasta_si" value="Si" autocomplete="off">
                                            <label class="btn btn-outline-warning-soft" for="pasta_si"><i class="fas fa-check me-1 small"></i> Sí</label>

                                            <input type="radio" class="btn-check" name="requiere_pasta_termica" id="pasta_no" value="No" autocomplete="off">
                                            <label class="btn btn-outline-success-soft" for="pasta_no"><i class="fas fa-times me-1 small"></i> No</label>
                                        </div>
                                    </div>
                                </div>

                                {{-- Estado Actual del Equipo --}}
                                <div class="col-12" data-error-group="estado_actual">
                                    <label class="form-label fw-semibold mb-2 small text-dark">
                                        Estado Actual del Equipo <span class="text-danger">*</span>
                                    </label>
                                    @php
                                        $estados = [
                                            ['id' => 'estado_funcional', 'val' => 'Funcional',          'label' => 'Funcional',          'icon' => 'fa-check-circle', 'style' => 'btn-outline-success-soft'],
                                            ['id' => 'estado_garantia',  'val' => 'Garantia',           'label' => 'Garantía',           'icon' => 'fa-shield-alt',   'style' => 'btn-outline-warning-soft'],
                                            ['id' => 'estado_pendiente', 'val' => 'Pendiente Repuesto', 'label' => 'Pendiente Repuesto', 'icon' => 'fa-clock',        'style' => 'btn-outline-warning-soft'],
                                            ['id' => 'estado_baja',      'val' => 'Baja',               'label' => 'Baja',               'icon' => 'fa-trash-alt',    'style' => 'btn-outline-danger-soft'],
                                        ];
                                    @endphp
                                    <div class="row g-2 segmented-group">
                                        @foreach($estados as $est)
                                            <div class="col-6 col-sm-3">
                                                <input type="radio"
                                                       class="btn-check"
                                                       name="estado_actual"
                                                       id="{{ $est['id'] }}"
                                                       value="{{ $est['val'] }}"
                                                       onchange="evaluarEstado('{{ $est['val'] }}', true)"
                                                       autocomplete="off">
                                                <label class="btn {{ $est['style'] }} w-100 h-100 d-flex align-items-center justify-content-center gap-1" for="{{ $est['id'] }}">
                                                    <i class="fas {{ $est['icon'] }} small"></i>
                                                    <span class="small">{{ $est['label'] }}</span>
                                                </label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- SECCIÓN 4: UBICACIÓN DESTINO (INDEPENDIENTE) --}}
                        <div class="mb-4" data-error-group="ubicacion_destino">
                            <div class="form-section-title">
                                <i class="fas fa-map-marker-alt me-1 text-primary"></i> Ubicación Destino <span class="text-danger">*</span>
                            </div>

                            @php
                                $destinos = [
                                    ['id' => 'destino_dban',      'val' => 'Sala Dban',      'label' => 'Sala Dban',      'icon' => 'fa-hdd',        'style' => 'btn-outline-sky-soft'],
                                    ['id' => 'destino_garantias', 'val' => 'Sala Garantias', 'label' => 'Sala Garantías', 'icon' => 'fa-shield-alt', 'style' => 'btn-outline-warning-soft'],
                                    ['id' => 'destino_almacen',   'val' => 'Almacen',        'label' => 'Almacén',        'icon' => 'fa-warehouse',  'style' => 'btn-outline-success-soft'],
                                    ['id' => 'destino_bajas',     'val' => 'Sala Bajas',     'label' => 'Sala Bajas',     'icon' => 'fa-dumpster',   'style' => 'btn-outline-danger-soft'],
                                ];
                            @endphp
                            <div class="row g-2 segmented-group">
                                @foreach($destinos as $dest)
                                    <div class="col-6 col-sm-3">
                                        <input type="radio"
                                               class="btn-check"
                                               name="ubicacion_destino"
                                               id="{{ $dest['id'] }}"
                                               value="{{ $dest['val'] }}"
                                               autocomplete="off">
                                        <label class="btn {{ $dest['style'] }} w-100 h-100 d-flex align-items-center justify-content-center gap-2 py-2" for="{{ $dest['id'] }}">
                                            <i class="fas {{ $dest['icon'] }} small"></i>
                                            <span class="small">{{ $dest['label'] }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- SECCIÓN CONDICIONAL: DETALLE TÉCNICO (#bloque_detalle_tecnico) --}}
                        <div id="bloque_detalle_tecnico" class="d-none mb-4 p-3 rounded-3 border bg-light bg-opacity-75">
                            <div class="form-section-title">
                                <i class="fas fa-sliders-h me-1 text-primary"></i> Detalle Técnico de la Gestión
                            </div>

                            {{-- A. Garantía --}}
                            <div id="seccion_garantia" class="d-none mb-3" data-error-group="solucion_garantias">
                                <label for="solucion_garantias" class="form-label fw-semibold small">
                                    Observación / Solución de Garantía <span class="text-muted fw-normal">(Opcional)</span>
                                </label>
                                <textarea name="solucion_garantias" id="solucion_garantias" rows="2" class="form-control" placeholder="Describe el detalle para envío o gestión de garantía..." disabled></textarea>
                            </div>

                            {{-- B. Intervención --}}
                            <div id="seccion_intervencion" class="d-none mb-3" data-error-group="que_va_intervenir">
                                <input type="hidden" name="que_va_intervenir" id="que_va_intervenir" value="" disabled>
                                <input type="hidden" name="origen_pieza" id="origen_pieza" value="" disabled>

                                <label class="form-label fw-semibold small mb-2">
                                    Componentes intervenidos <span class="text-danger">*</span>
                                </label>

                                <div class="d-flex flex-wrap gap-2 mb-3 segmented-group">
                                    <input type="checkbox" class="btn-check" id="chk_pieza_disco" onchange="actualizarSubpanelesIntervencion()">
                                    <label class="btn btn-outline-sky-soft" for="chk_pieza_disco"><i class="fas fa-hdd me-1"></i> Disco</label>

                                    <input type="checkbox" class="btn-check" id="chk_pieza_ram" onchange="actualizarSubpanelesIntervencion()">
                                    <label class="btn btn-outline-sky-soft" for="chk_pieza_ram"><i class="fas fa-memory me-1"></i> Memoria RAM</label>

                                    <input type="checkbox" class="btn-check" id="chk_pieza_pila" onchange="actualizarSubpanelesIntervencion()">
                                    <label class="btn btn-outline-sky-soft" for="chk_pieza_pila"><i class="fas fa-battery-full me-1"></i> Pila de BIOS</label>
                                </div>

                                {{-- Subpanel Disco --}}
                                <div id="subpanel_disco" class="d-none p-3 bg-white border rounded-3 mb-2">
                                    <div class="small fw-bold text-primary mb-2">Configuración de Disco</div>
                                    <div class="row g-2">
                                        <div class="col-12 col-md-8">
                                            <div class="d-flex flex-wrap gap-1 segmented-group">
                                                @foreach(['120 GB', '240 GB', '256 GB', '480 GB', '500 GB', '512 GB', '1 TB'] as $idx => $cap)
                                                    <input type="radio" class="btn-check" name="aux_disco_cap" id="disco_cap_{{ $idx }}" value="{{ $cap }}" onchange="serializarIntervencion()" disabled>
                                                    <label class="btn btn-outline-sky-soft py-1 px-2 small" for="disco_cap_{{ $idx }}">{{ $cap }}</label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <div class="btn-group w-100 segmented-group">
                                                <input type="radio" class="btn-check" name="aux_disco_cond" id="disco_cond_nueva" value="Nueva" onchange="serializarIntervencion()" disabled>
                                                <label class="btn btn-outline-success-soft py-1 small" for="disco_cond_nueva">Nueva</label>

                                                <input type="radio" class="btn-check" name="aux_disco_cond" id="disco_cond_reac" value="Reacondicionada" onchange="serializarIntervencion()" disabled>
                                                <label class="btn btn-outline-warning-soft py-1 small" for="disco_cond_reac">Reacond.</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Subpanel RAM --}}
                                <div id="subpanel_ram" class="d-none p-3 bg-white border rounded-3 mb-2">
                                    <div class="small fw-bold text-primary mb-2">Configuración de Memoria RAM</div>
                                    <div class="row g-2">
                                        <div class="col-12 col-md-6">
                                            <div class="d-flex flex-wrap gap-1 segmented-group">
                                                @foreach(['8 GB', '16 GB', '32 GB'] as $idx => $cap)
                                                    <input type="radio" class="btn-check" name="aux_ram_cap" id="ram_cap_{{ $idx }}" value="{{ $cap }}" onchange="serializarIntervencion()" disabled>
                                                    <label class="btn btn-outline-sky-soft py-1 px-3 small" for="ram_cap_{{ $idx }}">{{ $cap }}</label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <div class="btn-group w-100 segmented-group">
                                                <input type="radio" class="btn-check" name="aux_ram_cond" id="ram_cond_nueva" value="Nueva" onchange="serializarIntervencion()" disabled>
                                                <label class="btn btn-outline-success-soft py-1 small" for="ram_cond_nueva">Nueva</label>

                                                <input type="radio" class="btn-check" name="aux_ram_cond" id="ram_cond_reac" value="Reacondicionada" onchange="serializarIntervencion()" disabled>
                                                <label class="btn btn-outline-warning-soft py-1 small" for="ram_cond_reac">Reacond.</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Subpanel Pila --}}
                                <div id="subpanel_pila" class="d-none p-3 bg-white border rounded-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <span class="small fw-bold text-primary">Condición Pila de BIOS</span>
                                        <div class="btn-group segmented-group" style="min-width: 200px;">
                                            <input type="radio" class="btn-check" name="aux_pila_cond" id="pila_cond_nueva" value="Nueva" onchange="serializarIntervencion()" disabled>
                                            <label class="btn btn-outline-success-soft py-1 small" for="pila_cond_nueva">Nueva</label>

                                            <input type="radio" class="btn-check" name="aux_pila_cond" id="pila_cond_reac" value="Reacondicionada" onchange="serializarIntervencion()" disabled>
                                            <label class="btn btn-outline-warning-soft py-1 small" for="pila_cond_reac">Reacond.</label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- C. Novedad --}}
                            <div id="seccion_novedad" class="d-none mb-3" data-error-group="descripcion_novedad">
                                <label for="descripcion_novedad" class="form-label fw-semibold small">
                                    Descripción de la Novedad <span class="text-danger">*</span>
                                </label>
                                <textarea name="descripcion_novedad" id="descripcion_novedad" rows="2" class="form-control" placeholder="Detalla la novedad encontrada en el equipo..." disabled></textarea>
                            </div>

                            {{-- D. Baja --}}
                            <div id="seccion_baja" class="d-none mb-3" data-error-group="motivo_baja">
                                <label class="form-label fw-semibold small mb-2">
                                    Motivo de Baja <span class="text-danger">*</span>
                                </label>
                                @php
                                    $motivosBaja = ['Daño en Board', 'Cortocircuito', 'Daño Físico Severo', 'Obsolescencia', 'Otro'];
                                @endphp
                                <div class="d-flex flex-wrap gap-2 segmented-group">
                                    @foreach($motivosBaja as $idx => $motivo)
                                        <input type="radio" class="btn-check" name="motivo_baja" id="motivo_baja_{{ $idx }}" value="{{ $motivo }}" disabled>
                                        <label class="btn btn-outline-danger-soft small" for="motivo_baja_{{ $idx }}">{{ $motivo }}</label>
                                    @endforeach
                                </div>
                            </div>

                            {{-- E. Gestión IT --}}
                            <div id="seccion_it" class="d-none" data-error-group="novedad_it">
                                <label for="novedad_it" class="form-label fw-semibold small">
                                    Detalle de Gestión IT <span class="text-danger">*</span>
                                </label>
                                <textarea name="novedad_it" id="novedad_it" rows="2" class="form-control" placeholder="Describe el requerimiento o soporte IT..." disabled></textarea>
                            </div>
                        </div>

                        {{-- SECCIÓN 5: EVIDENCIA FOTOGRÁFICA SUTIL (#seccion_evidencia_foto) --}}
                        <div id="seccion_evidencia_foto" class="mb-4" data-error-group="evidencia">
                            <div class="form-section-title d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-camera me-1 text-primary"></i> Evidencia Fotográfica</span>
                                <span id="badge_evidencia_estado" class="badge bg-light text-secondary fw-normal">Obligatoria</span>
                            </div>

                            <div id="zona_evidencia_drop" class="upload-dropzone-subtle p-3 text-center position-relative">
                                <input type="file"
                                       name="evidencia"
                                       id="foto_equipo"
                                       class="position-absolute top-0 start-0 w-100 h-100 opacity-0"
                                       style="cursor: pointer; z-index: 2;"
                                       accept="image/*"
                                       onchange="manejarSeleccionFoto(this)">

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
                                            title="Quitar foto"
                                            style="width: 26px; height: 26px; padding: 0; line-height: 1;">
                                        &times;
                                    </button>
                                </div>
                            </div>
                            <div id="evidencia_error" class="text-danger small mt-1 d-none"></div>
                        </div>

                        {{-- BOTÓN PRINCIPAL ÚNICO DE GUARDADO --}}
                        <div class="d-grid pt-2">
                            <button type="button" id="btnGuardar" onclick="enviarFormulario()" class="btn btn-primary fw-bold py-2 shadow-sm">
                                <i class="fas fa-save me-2"></i> Guardar Registro de Diagnóstico
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<x-modal-emergente id="modalEmergente" />
@endsection

@section('scripts')
<script>
    window.AppUrls = {
        buscarEquipo: "{{ route('inventario.buscar') }}",
        guardarEquipo: "{{ route('equipos.store') }}",
        refreshCsrf: "{{ route('csrf.refresh') }}"
    };
</script>
<script src="{{ asset('assets/js/csrf_helper.js') }}"></script>
<script src="{{ asset('assets/js/equipos_formulario.js') }}?v={{ filemtime(public_path('assets/js/equipos_formulario.js')) }}"></script>
@endsection
