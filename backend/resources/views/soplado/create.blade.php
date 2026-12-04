@extends('layouts.app')

@section('title', 'Soplado de CPUs')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-10 col-lg-8">
        <div class="card shadow-sm border-0">
            {{-- Header limpio sin repetición del nombre del analista --}}
            <div class="card-header bg-primary text-white py-3 px-4 d-flex align-items-center gap-2">
                <div class="bg-white bg-opacity-25 rounded-2 p-2 d-flex align-items-center justify-content-center">
                    <i class="fas fa-wind fa-lg"></i>
                </div>
                <div>
                    <h1 class="h5 mb-0 fw-bold">Soplado de CPUs</h1>
                    <small class="text-white-50">Registro de limpieza preventiva y estado básico</small>
                </div>
            </div>

            <div class="card-body p-3 p-md-4 bg-white">
                <form id="formSoplado" enctype="multipart/form-data" onsubmit="event.preventDefault(); return false;">
                    @csrf
                    <input type="hidden" name="serial" id="serial" value="{{ old('serial') }}">

                    {{-- Analista: oculto automático para rol analista; selector solo para otros roles --}}
                    @if(auth()->user() && auth()->user()->rol === 'analista')
                        <input type="hidden" name="nombre_analista" id="nombre_analista" value="{{ auth()->user()->nombre }}">
                    @else
                        <div class="mb-4 p-3 bg-light rounded-3 border">
                            <label for="nombre_analista" class="form-label fw-semibold small text-uppercase text-muted mb-1">
                                Analista Responsable <span class="text-danger">*</span>
                            </label>
                            <select name="nombre_analista" id="nombre_analista" class="form-select" required>
                                <option value="">-- Seleccione un analista --</option>
                                @foreach($analistas ?? [] as $a)
                                    <option value="{{ $a->nombre }}" {{ (old('nombre_analista', auth()->user()->nombre ?? '') === $a->nombre) ? 'selected' : '' }}>
                                        {{ $a->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    {{-- SECCIÓN 1: IDENTIFICACIÓN Y TRASLADO --}}
                    <div class="mb-4">
                        <div class="form-section-title">
                            <i class="fas fa-id-card me-1 text-primary"></i> 1. Datos de Registro y Equipo
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="placa_id" class="form-label fw-bold">Placa ID o Serial del equipo <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="text" name="placa_id" id="placa_id" class="form-control" value="{{ old('placa_id') }}" placeholder="Ej: B123456 o Serial" required autocomplete="off">
                                    <span class="input-group-text d-none" id="spinner_placa">
                                        <i class="fa-solid fa-spinner fa-spin text-primary"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="num_traslado" class="form-label fw-bold">Número de Traslado <span class="text-danger">*</span></label>
                                <input type="text" name="num_traslado" id="num_traslado" class="form-control" value="{{ old('num_traslado') }}" placeholder="Ej: 123456" required>
                            </div>
                            <div class="col-12">
                                <div id="inventario_feedback"></div>
                            </div>
                        </div>
                    </div>

                    {{-- SECCIÓN 2: VERIFICACIÓN TÉCNICA (Controles segmentados 1 clic) --}}
                    <div class="mb-4">
                        <div class="form-section-title">
                            <i class="fas fa-sliders me-1 text-primary"></i> 2. Verificación Técnica
                        </div>

                        @php
                            $preguntasTecnicas = [
                                ['name' => 'energiza', 'label' => '¿Energiza?'],
                                ['name' => 'da_video', 'label' => '¿Da video?'],
                                ['name' => 'detecta_disco', 'label' => '¿Detecta disco?'],
                                ['name' => 'ingreso_bios', 'label' => '¿Ingresó a la BIOS?'],
                                ['name' => 'pasta_termica', 'label' => '¿Se aplicó pasta térmica?'],
                            ];
                        @endphp

                        <div class="row g-3">
                            @foreach ($preguntasTecnicas as $p)
                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3 border bg-light bg-opacity-50 gap-2">
                                        <label class="form-label fw-semibold mb-0 small text-dark">
                                            {{ $p['label'] }} <span class="text-danger">*</span>
                                        </label>
                                        <div class="btn-group segmented-group bg-white rounded-2" style="min-width: 136px;" role="group" aria-label="{{ $p['label'] }}">
                                            <input type="radio"
                                                   class="btn-check"
                                                   name="{{ $p['name'] }}"
                                                   id="{{ $p['name'] }}_si"
                                                   value="Si"
                                                   autocomplete="off"
                                                   {{ old($p['name']) === 'Si' ? 'checked' : '' }}
                                                   required>
                                            <label class="btn btn-outline-success-soft" for="{{ $p['name'] }}_si">Sí</label>

                                            <input type="radio"
                                                   class="btn-check"
                                                   name="{{ $p['name'] }}"
                                                   id="{{ $p['name'] }}_no"
                                                   value="No"
                                                   autocomplete="off"
                                                   {{ old($p['name']) === 'No' ? 'checked' : '' }}
                                                   required>
                                            <label class="btn btn-outline-danger-soft" for="{{ $p['name'] }}_no">No</label>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- SECCIÓN 3: HALLAZGOS DE LIMPIEZA (4 opciones simétricas) --}}
                    <div class="mb-4">
                        <div class="form-section-title">
                            <i class="fas fa-broom me-1 text-primary"></i> 3. Hallazgos Internos
                        </div>

                        <label class="form-label fw-semibold mb-2">
                            La máquina contenía: <span class="text-danger">*</span>
                        </label>

                        @php
                            $hallazgos = [
                                ['val' => 'Polvo', 'icon' => 'fa-smog', 'id' => 'cont_polvo'],
                                ['val' => 'Cucaracha', 'icon' => 'fa-bug', 'id' => 'cont_cucaracha'],
                                ['val' => 'Papeles de comida', 'icon' => 'fa-cookie-bite', 'id' => 'cont_papeles'],
                                ['val' => 'Humedad / Líquidos', 'icon' => 'fa-tint', 'id' => 'cont_humedad'],
                            ];
                        @endphp

                        <div class="row g-2 segmented-group">
                            @foreach($hallazgos as $h)
                                <div class="col-6 col-sm-3">
                                    <input type="radio"
                                           class="btn-check"
                                           name="maquina_contenia"
                                           id="{{ $h['id'] }}"
                                           value="{{ $h['val'] }}"
                                           autocomplete="off"
                                           {{ old('maquina_contenia') === $h['val'] ? 'checked' : '' }}
                                           required>
                                    <label class="btn btn-outline-sky-soft w-100 h-100 d-flex align-items-center justify-content-center gap-2 py-2" for="{{ $h['id'] }}">
                                        <i class="fas {{ $h['icon'] }}"></i>
                                        <span class="small fw-semibold">{{ $h['val'] }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>

                        {{-- Campo condicional para Cucaracha --}}
                        <div id="contenedor_gel_cucarachas" class="d-none mt-3 p-3 rounded-3 border border-warning bg-warning bg-opacity-10">
                            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                                <div>
                                    <label class="form-label fw-bold text-dark mb-0">
                                        <i class="fas fa-shield-virus text-warning me-1"></i> ¿Se aplicó gel para cucarachas? <span class="text-danger">*</span>
                                    </label>
                                    <div class="small text-muted">Requerido al reportar presencia de insectos.</div>
                                </div>
                                <div class="btn-group segmented-group bg-white rounded-2" style="min-width: 170px;" role="group">
                                    <input type="radio" class="btn-check" name="gel_cucarachas" id="gel_si" value="Si" autocomplete="off" {{ old('gel_cucarachas') === 'Si' ? 'checked' : '' }}>
                                    <label class="btn btn-outline-success-soft" for="gel_si">Sí</label>

                                    <input type="radio" class="btn-check" name="gel_cucarachas" id="gel_no" value="No" autocomplete="off" {{ old('gel_cucarachas') === 'No' ? 'checked' : '' }}>
                                    <label class="btn btn-outline-danger-soft" for="gel_no">No</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- SECCIÓN 4: EVIDENCIA FOTOGRÁFICA SUTIL --}}
                    <div class="mb-4">
                        <div class="form-section-title">
                            <i class="fas fa-camera me-1 text-primary"></i> 4. Evidencia Fotográfica
                        </div>

                        <div class="border border-2 border-dashed rounded-3 p-3 text-center bg-light bg-opacity-50 position-relative">
                            <input type="file"
                                   name="foto_equipo"
                                   id="foto_equipo"
                                   accept="image/*"
                                   class="position-absolute top-0 start-0 w-100 h-100 opacity-0"
                                   style="cursor: pointer; z-index: 2;"
                                   onchange="manejarSeleccionFotoSoplado(this)"
                                   required>

                            <div id="upload-placeholder" class="py-1 text-muted">
                                <i class="fas fa-paperclip me-1 text-primary"></i>
                                <span id="upload-label" class="small fw-medium">Adjuntar evidencia <span class="text-danger">*</span></span>
                            </div>

                            <div id="preview-container" class="d-none mt-2 position-relative d-inline-block" style="z-index: 3;">
                                <img id="preview" src="" alt="Vista previa" class="img-thumbnail shadow-sm" style="max-height: 150px;">
                                <button type="button"
                                        onclick="limpiarPrevisualizacion()"
                                        class="btn btn-danger btn-sm rounded-circle position-absolute top-0 end-0 translate-middle shadow"
                                        title="Quitar foto"
                                        style="width: 24px; height: 24px; padding: 0; line-height: 1;">
                                    &times;
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="button" class="btn btn-primary w-100 py-2 fs-6 fw-bold" id="btnGuardar" onclick="enviarFormulario()">
                            <i class="fa-solid fa-floppy-disk me-1"></i> Guardar Registro de Soplado
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>

<x-modal-emergente id="modalEmergente" />
@endsection

@section('scripts')
<script>
    window.AppUrls = {
        buscarEquipo: '{{ route("inventario.buscar") }}',
        guardarSoplado: '{{ route("soplado.store") }}',
        refreshCsrf: '{{ route("csrf.refresh") }}'
    };
</script>
<script src="{{ asset('assets/js/csrf_helper.js') }}?v={{ time() }}"></script>
<script src="{{ asset('assets/js/soplado_formulario.js') }}?v={{ time() }}"></script>
@endsection
